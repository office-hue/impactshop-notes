<?php

$port = filter_var(getenv('SHARITY_NGO_ADMIN_TEST_PORT'), FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1024, 'max_range' => 65535],
]);
if ($port === false || $port === 3306) {
    fwrite(STDERR, "An isolated loopback MySQL/MariaDB fixture port is required.\n");
    exit(2);
}

define('ABSPATH', dirname(__DIR__) . '/');
$root = sys_get_temp_dir() . '/ngo_advice_' . bin2hex(random_bytes(6));
if (!mkdir($root, 0700)) {
    throw new RuntimeException('Cannot initialize private test storage.');
}
define('SHARITY_NGO_ADVICE_FILE_ROOT', realpath($root));

class WP_REST_Response
{
    public array $headers = [];

    public function __construct(public mixed $data = null, private int $status = 200) {}
    public function get_status(): int { return $this->status; }
    public function header(string $name, string $value): void { $this->headers[$name] = $value; }
}

class WP_REST_Request
{
    public function __construct(private string $method, private array $params, private array $headers, private string $body) {}
    public function get_method(): string { return $this->method; }
    public function get_header(string $name): ?string { return $this->headers[$name] ?? null; }
    public function get_url_params(): array { return $this->params; }
    public function get_body(): string { return $this->body; }
    public function get_json_params(): mixed { return json_decode($this->body, true); }
}

class ImpactShop_Sharity_Web_Session
{
    public static array $sessions = [];

    public static function authenticate_request(WP_REST_Request $request): array|WP_REST_Response
    {
        return self::$sessions[$request->get_header('authorization')] ?? new WP_REST_Response(null, 401);
    }

    public static function owner_grant_active(string $grant, string $pseudoId, bool $forUpdate): ?bool
    {
        global $wpdb;
        check($forUpdate, 'Grant checked without locking.');
        return $wpdb->dbh->execute_query('SELECT grant_hash FROM fixture_grants WHERE grant_hash = ? AND pseudo = ? AND active = 1 FOR UPDATE',
            [$grant, $pseudoId])->num_rows === 1;
    }
}

$options = [];
$actions = [];
$routes = [];
$filters = [];
function get_option(string $key, mixed $default = false): mixed { return $GLOBALS['options'][$key] ?? $default; }
function add_action(string $name, callable $action): void { $GLOBALS['actions'][$name][] = $action; }
function add_filter(string $name, callable $filter): void { $GLOBALS['filters'][$name][] = $filter; }
function register_rest_route(string $namespace, string $route, array $handlers): void { $GLOBALS['routes'][$route] = $handlers; }
function impactshop_identity_owner_grant_table(): string { return 'fixture_grants'; }

require ABSPATH . 'wp-content/mu-plugins/sharity-ngo-admin.php';

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function call_advice(string $method, string $path, string $actor, string $body = '', array $headers = []): WP_REST_Response
{
    foreach ($GLOBALS['routes'] as $pattern => $handlers) {
        if (preg_match('~^' . $pattern . '$~D', '/ngo-admin/advice' . $path, $params) !== 1) {
            continue;
        }
        foreach ($handlers as $handler) {
            if (in_array($method, explode(', ', $handler['methods']), true)) {
                $request = new WP_REST_Request($method, $params, $headers + ['authorization' => $actor], $body);
                return $handler['callback']($request);
            }
        }
    }
    throw new RuntimeException('Missing registered fixture route.');
}

function expect_status(WP_REST_Response $response, int $status, string $description): WP_REST_Response
{
    check($response->get_status() === $status,
        $description . ': expected ' . $status . ', observed ' . $response->get_status() . ' ' . ($response->data['error'] ?? ''));
    check(($response->headers['Cache-Control'] ?? '') === 'private, no-store', 'Advice response can be cached.');
    return $response;
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$db = new mysqli('127.0.0.1', 'root', 'isolated-donation-test-only', '', $port);
$schema = 'ngo_advice_test_' . bin2hex(random_bytes(6));
$db->query("CREATE DATABASE {$schema}");
try {
    $db->select_db($schema);
    $wpdb = (object) ['dbh' => $db, 'prefix' => 'fixture_'];
    $db->query("CREATE TABLE fixture_sharity_ngo_catalog (sharity_ngo_id bigint unsigned PRIMARY KEY, is_active tinyint NOT NULL) ENGINE=InnoDB");
    $db->query("CREATE TABLE fixture_sharity_ngo_representation (
        id bigint unsigned PRIMARY KEY, ngo_id bigint unsigned NOT NULL, subject_ref char(76) NOT NULL,
        state varchar(8) NOT NULL, open_slot tinyint NULL
    ) ENGINE=InnoDB");
    $db->query("CREATE TABLE fixture_grants (grant_hash char(64) PRIMARY KEY, pseudo varchar(32) NOT NULL, active tinyint NOT NULL) ENGINE=InnoDB");
    $db->query("INSERT INTO fixture_sharity_ngo_catalog VALUES (42,1),(99,1)");
    foreach (['a' => [42, 101], 'b' => [99, 202]] as $actor => [$ngo, $representation]) {
        $subject = 'hmac-sha256:' . str_repeat($actor, 64);
        $grant = str_repeat($actor, 64);
        $db->execute_query("INSERT INTO fixture_sharity_ngo_representation VALUES (?, ?, ?, 'active', 1)", [$representation, $ngo, $subject]);
        $db->execute_query('INSERT INTO fixture_grants VALUES (?, ?, 1)', [$grant, $actor]);
        ImpactShop_Sharity_Web_Session::$sessions[$actor] = ['pseudo_id' => $actor, 'subject_ref' => $subject, 'owner_grant_hash' => $grant];
    }
    foreach ($actions['rest_api_init'] as $register) {
        $register();
    }
    sharity_ngo_admin_advice_schema_apply();
    sharity_ngo_admin_advice_schema_apply();
    expect_status(call_advice('GET', '', 'a'), 404, 'Off by default');
    $options['sharity_ngo_admin_representation_enabled'] = 'pilot';
    $options['sharity_ngo_admin_advice'] = ['mode' => 'synthetic_read_only', 'participants' => [[42, 101], [99, 202]]];
    expect_status(call_advice('GET', '', 'a'), 404, 'Reserved mode remains closed');
    $options['sharity_ngo_admin_advice']['mode'] = 'intake';
    check(sharity_ngo_admin_subject(new WP_REST_Request('GET', [], ['authorization' => 'a'], ''))->get_status() === 503,
        'Pilot enabled the legacy route.');
    expect_status(call_advice('GET', '', 'missing'), 401, 'No authenticated session');
    check(expect_status(call_advice('GET', '', 'a'), 200, 'A scope')->data['ngo_id'] === 42, 'Wrong scope A.');
    check(expect_status(call_advice('GET', '', 'b'), 200, 'B scope')->data['ngo_id'] === 99, 'Wrong scope B.');

    $key = ['idempotency-key' => 'synthetic-key-0001'];
    $fileHeader = ['content-type' => 'application/octet-stream'];
    $path = '/42/cases';
    $aId = expect_status(call_advice('POST', $path, 'a', '', $key), 201, 'Create A')->data['case_id'];
    $bId = expect_status(call_advice('POST', '/99/cases', 'b', '', $key), 201, 'Create B')->data['case_id'];
    check($aId !== $bId, 'Both NGOs share a case.');
    check(expect_status(call_advice('POST', $path, 'a', '', $key), 200, 'Replay create')->data['case_id'] === $aId, 'Create replay changed case.');
    $aPath = $path . '/' . $aId;
    $bPath = '/99/cases/' . $bId;
    expect_status(call_advice('GET', $aPath, 'b'), 404, 'Foreign NGO case');
    expect_status(call_advice('GET', '/99/cases/' . $aId, 'b'), 404, 'Foreign case under own NGO');
    expect_status(call_advice('POST', $aPath . '/files/1', 'b', 'foreign', $fileHeader), 404, 'Foreign write');

    $attachment = "Fiktiv NGO A: private attachment.\n";
    $hash = hash('sha256', $attachment);
    $filePath = $aPath . '/files/1';
    $diskPath = sharity_ngo_admin_advice_file_path(SHARITY_NGO_ADVICE_FILE_ROOT, $aId, 1);
    file_put_contents($diskPath . '.partial', 'interrupted fake payload');
    expect_status(call_advice('GET', $filePath, 'a'), 404, 'Interrupted upload stays private');
    expect_status(call_advice('POST', $filePath, 'a', str_repeat('x', SHARITY_ADVICE_MAX_BYTES + 1), $fileHeader), 413, 'Byte limit');
    expect_status(call_advice('POST', $filePath, 'a', '<html><body>test</body></html>', $fileHeader), 415, 'Unsupported format');
    $db->query("CREATE TRIGGER fixture_failed_file_row BEFORE INSERT ON fixture_sharity_ngo_advice_files
        FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Synthetic file metadata failure'");
    expect_status(call_advice('POST', $filePath, 'a', $attachment, $fileHeader), 503, 'SQL fails after file rename');
    check(is_file($diskPath), 'Fixture did not reach the post-rename failure.');
    expect_status(call_advice('GET', $filePath, 'a'), 404, 'Uncommitted file stays private');
    $db->query('DROP TRIGGER fixture_failed_file_row');
    expect_status(call_advice('POST', $filePath, 'a', $attachment, $fileHeader), 201, 'Retry after file rename and SQL rollback');
    check((fileperms($diskPath) & 0777) === 0600 && !file_exists($diskPath . '.partial'), 'Unsafe file mode or leftover partial.');
    expect_status(call_advice('POST', $filePath, 'a', $attachment, $fileHeader), 200, 'Replay attachment');
    expect_status(call_advice('POST', $filePath, 'a', 'Something different', $fileHeader), 409, 'Slot immutable');
    expect_status(call_advice('GET', '/99/cases/' . $aId . '/files/1', 'b'), 404, 'Cross-NGO attachment');
    $response = expect_status(call_advice('GET', $filePath, 'a'), 200, 'Download A');
    check($response->data === null && str_starts_with($response->headers['Content-Disposition'], 'attachment;'), 'Binary body could be serialized inline.');
    ob_start();
    $served = $filters['rest_pre_serve_request'][0](false, $response);
    check(ob_get_clean() === $attachment && $served, 'Wrong private response bytes.');

    $submit = ['category' => 'finance', 'question' => 'Fiktív NGO A kérdése', 'attachments' => [['slot' => 1, 'sha256' => $hash]]];
    expect_status(call_advice('POST', $aPath . '/submit', 'a', json_encode(array_replace($submit, ['attachments' => []]))), 409, 'Manifest changed');
    $receipt = expect_status(call_advice('POST', $aPath . '/submit', 'a', json_encode($submit)), 200, 'Submit A')->data;
    check($receipt === expect_status(call_advice('POST', $aPath . '/submit', 'a', json_encode($submit)), 200, 'Replay submit')->data, 'Submission clock changed.');
    expect_status(call_advice('POST', $aPath . '/submit', 'a', json_encode(array_replace($submit, ['question' => 'changed']))), 409, 'Submitted text immutable');
    check(expect_status(call_advice('GET', $bPath, 'b'), 200, 'B own draft')->data['question'] === null, 'A question leaked to B.');
    check(count(expect_status(call_advice('GET', $path, 'a'), 200, 'A list')->data['cases']) === 1, 'Wrong list scope.');

    $db->query("UPDATE fixture_sharity_ngo_representation SET state='revoked', open_slot=NULL WHERE id=101");
    expect_status(call_advice('GET', $filePath, 'a'), 404, 'Revoked representative');
    $db->execute_query("INSERT INTO fixture_sharity_ngo_representation VALUES (303,42,?,'active',1)",
        [ImpactShop_Sharity_Web_Session::$sessions['a']['subject_ref']]);
    $options['sharity_ngo_admin_advice']['participants'][0] = [42, 303];
    expect_status(call_advice('GET', $filePath, 'a'), 404, 'Regrant cannot bring back old file');
    expect_status(call_advice('GET', $bPath, 'b'), 200, 'B unaffected by A revocation');
    $db->query("UPDATE fixture_grants SET active=0 WHERE pseudo='b'");
    expect_status(call_advice('GET', $bPath, 'b'), 403, 'Owner grant revoked');
    $db->query("UPDATE fixture_grants SET active=1 WHERE pseudo='b'");

    $bDiskPath = sharity_ngo_admin_advice_file_path(SHARITY_NGO_ADVICE_FILE_ROOT, $bId, 2);
    file_put_contents($bDiskPath . '.partial', 'abandoned temp bytes');
    $db->execute_query('UPDATE fixture_sharity_ngo_advice_cases SET created_at=UTC_TIMESTAMP() - INTERVAL 25 HOUR WHERE id=?', [$bId]);
    expect_status(call_advice('POST', '/99/cases', 'b', '', $key), 409, 'Expired key awaits cleanup');
    expect_status(call_advice('GET', $bPath, 'b'), 404, 'Expired draft already inaccessible');
    check(sharity_ngo_admin_advice_purge_drafts() === 1 && !file_exists($bDiskPath . '.partial')
        && is_file($diskPath), 'Cleanup removed the wrong file or left abandoned bytes.');
    check(sharity_ngo_admin_advice_purge_drafts() === 0, 'Draft cleanup was not idempotent.');
    check(expect_status(call_advice('POST', '/99/cases', 'b', '', $key), 201, 'Reuse key after cleanup')->data['case_id'] !== $bId,
        'Expired case was restored.');
    echo "NGO advice MySQL intake OK (two NGOs, duplicate receipts, attachments, revocation, cleanup)\n";
} finally {
    $db->query("DROP DATABASE {$schema}");
    foreach (glob($root . '/*') as $file) {
        unlink($file);
    }
    rmdir($root);
}
