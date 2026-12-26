<?php

$port = filter_var(getenv('SHARITY_NGO_ADMIN_TEST_PORT'), FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1024, 'max_range' => 65535],
]);
if ($port === false || $port === 3306) {
    fwrite(STDERR, "An isolated loopback MySQL/MariaDB fixture port is required.\n");
    exit(2);
}

define('ARRAY_A', 'ARRAY_A');
require __DIR__ . '/../wp-content/mu-plugins/sharity-ngo-admin/representation-store.php';

final class RepresentationTestWpdb
{
    public string $prefix = 'fixture_wp_';
    public string $last_error = '';

    public function __construct(private mysqli $db) {}

    public function prepare(string $sql, ...$args): string
    {
        $index = 0;
        return preg_replace_callback('/%[ds]/', function (array $match) use ($args, &$index): string {
            $arg = $args[$index++];
            return $match[0] === '%d' ? (string) (int) $arg : "'" . $this->db->real_escape_string($arg) . "'";
        }, $sql);
    }

    private function execute(string $sql): mysqli_result|bool
    {
        $this->last_error = '';
        try {
            return $this->db->query($sql);
        } catch (mysqli_sql_exception $error) {
            $this->last_error = $error->getMessage();
            return false;
        }
    }

    public function query(string $sql): int|false
    {
        return $this->execute($sql) === false ? false : $this->db->affected_rows;
    }

    public function get_results(string $sql, string $mode): ?array
    {
        $result = $this->execute($sql);
        return $result instanceof mysqli_result ? $result->fetch_all(MYSQLI_ASSOC) : null;
    }

    public function get_row(string $sql, string $mode): ?array
    {
        return $this->get_results($sql, $mode)[0] ?? null;
    }

    public function get_var(string $sql): mixed
    {
        $row = $this->get_row($sql, ARRAY_A);
        return $row === null ? null : array_values($row)[0];
    }
}

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$db = new mysqli('127.0.0.1', 'root', 'isolated-donation-test-only', '', $port);
$schema = 'ngo_admin_test_' . bin2hex(random_bytes(6));
$db->query("CREATE DATABASE {$schema}");
try {
    $db->select_db($schema);
    $wpdb = new RepresentationTestWpdb($db);
    $db->query('CREATE TABLE fixture_wp_sharity_ngo_catalog (
        id bigint unsigned AUTO_INCREMENT PRIMARY KEY, sharity_ngo_id bigint unsigned NOT NULL UNIQUE,
        is_active tinyint unsigned NOT NULL
    ) ENGINE=InnoDB');
    $db->query('INSERT INTO fixture_wp_sharity_ngo_catalog (sharity_ngo_id, is_active) VALUES (42,1),(99,1),(111,0)');

    check(sharity_ngo_admin_store_schema_apply(), 'Schema creation failed: ' . $wpdb->last_error);
    check(sharity_ngo_admin_store_schema_apply(), 'An exact schema did not revalidate.');
    $a = 'hmac-sha256:' . str_repeat('a', 64);
    $b = 'hmac-sha256:' . str_repeat('b', 64);
    check(sharity_ngo_admin_store_request(111, $a) === null, 'Inactive NGO accepted a request.');
    $first = sharity_ngo_admin_store_request(42, $a);
    check($first !== null && $first['state'] === 'pending', 'Pending request missing.');
    $id = $first['request_id'];
    check(sharity_ngo_admin_store_request(42, $a) === $first, 'Duplicate pending request.');
    check(sharity_ngo_admin_store_open(42, $b) === null, 'Different subject can see the request.');
    check(sharity_ngo_admin_store_open(99, $a) === null, 'Different organisation can see the request.');
    check(!sharity_ngo_admin_store_decide($id, 99, 30, 'approve'), 'Wrong organisation accepted.');
    $db->query('UPDATE fixture_wp_sharity_ngo_catalog SET is_active=0 WHERE sharity_ngo_id=42');
    check(!sharity_ngo_admin_store_decide($id, 42, 30, 'approve'), 'Inactive NGO was approved.');
    $db->query('UPDATE fixture_wp_sharity_ngo_catalog SET is_active=1 WHERE sharity_ngo_id=42');

    check(sharity_ngo_admin_store_decide($id, 42, 30, 'approve'), 'Approval not stored.');
    check(!sharity_ngo_admin_store_decide($id, 42, 31, 'approve'), 'Repeat approval changed actor.');
    check(sharity_ngo_admin_store_request(42, $a) === ['request_id' => $id, 'ngo_id' => 42, 'state' => 'active'], 'Active row was replaced.');
    check(sharity_ngo_admin_store_decide($id, 42, 31, 'revoke'), 'Revocation not stored.');
    check(sharity_ngo_admin_store_open(42, $a) === null, 'Revoked representative still active.');
    $next = sharity_ngo_admin_store_request(42, $a);
    check($next !== null && $next['request_id'] !== $id && $next['state'] === 'pending', 'Re-application lost the audit trail.');
    check(!sharity_ngo_admin_store_decide($id, 42, 30, 'approve'), 'A terminal decision was reopened.');
    check(sharity_ngo_admin_store_decide($next['request_id'], 42, 32, 'revoke'), 'Second revocation rejected.');
    $audit = $db->query("SELECT approved_by, revoked_by, open_slot FROM fixture_wp_sharity_ngo_representation WHERE id={$id}")->fetch_assoc();
    check((int) $audit['approved_by'] === 30 && (int) $audit['revoked_by'] === 31 && $audit['open_slot'] === null, 'Audit decision changed.');

    $db->query('INSERT INTO fixture_wp_sharity_ngo_catalog (sharity_ngo_id, is_active) VALUES (102,1),(28,1)');
    foreach ([102 => $a, 28 => $b] as $ngo => $subject) {
        $empty = ['request_id' => null, 'state' => 'none', 'revoked' => false];
        check(sharity_ngo_admin_store_pilot_read($ngo, $subject) === $empty, 'Missing initial pilot state.');
        $request = sharity_ngo_admin_store_request($ngo, $subject, true);
        check($request !== null && $request['state'] === 'pending', 'Pilot insert failed.');
        check(sharity_ngo_admin_store_request($ngo, $subject, true) === $request, 'Pilot replay changed receipt.');
        $expected = ['request_id' => $request['request_id'], 'state' => 'pending', 'revoked' => false];
        check(sharity_ngo_admin_store_pilot_read($ngo, $subject) === $expected, 'Wrong pilot receipt.');
        $other = $subject === $a ? $b : $a;
        check(sharity_ngo_admin_store_pilot_read($ngo, $other) === $empty, 'Pilot state leaked to another subject.');
        check(sharity_ngo_admin_store_decide($request['request_id'], $ngo, 30, 'revoke'), 'Pilot revoke failed.');
        $empty['revoked'] = true;
        check(sharity_ngo_admin_store_pilot_read($ngo, $subject) === $empty, 'Revocation disappeared.');
        check(sharity_ngo_admin_store_request($ngo, $subject, true) === null, 'Revoked pilot reopened.');
    }
    check(sharity_ngo_admin_store_pilot_read(111, $a) === null, 'Inactive pilot visible.');
    check(sharity_ngo_admin_store_request(111, $a, true) === null, 'Inactive pilot accepted.');
    check(sharity_ngo_admin_store_pilot_read(999, $a) === null, 'Unknown pilot visible.');

    $db->query('ALTER TABLE fixture_wp_sharity_ngo_representation DROP INDEX open_pair');
    check(!sharity_ngo_admin_store_schema_apply(), 'Schema accepted without the unique open slot.');
    echo "NGO representation MySQL state lifecycle OK\n";
} finally {
    $db->query("DROP DATABASE {$schema}");
}
