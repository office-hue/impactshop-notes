<?php

$port = filter_var(getenv('SHARITY_NGO_ADMIN_TEST_PORT'), FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1024, 'max_range' => 65535],
]);
if ($port === false || $port === 3306) {
    fwrite(STDERR, "An isolated loopback MySQL/MariaDB fixture port is required.\n");
    exit(2);
}

define('ABSPATH', __DIR__ . '/');
define('ARRAY_A', 'ARRAY_A');
$reportProduct = ($argv[1] ?? '') === '--report-product';
$profilePilot = $reportProduct || ($argv[1] ?? '') === '--profile-pilot';
$profileDb = $profilePilot ? 'ngo_profile_test_' . bin2hex(random_bytes(6)) : null;
define('DB_NAME', $reportProduct ? $profileDb : ($profilePilot ? 'sharityh_wp1' : 'sharityh_ngo_stage'));
function wp_get_environment_type(): string { return 'production'; }
define('WP_CLI', PHP_SAPI === 'cli');

class WP_REST_Request
{
    public function __construct(private array $data = [], private array $headers = [], private int|string $ngo = 0, private string $method = 'GET', private string $report = '') {}
    public function get_query_params(): array { return $this->data; }
    public function get_body_params(): array { return $this->data; }
    public function get_json_params(): array { return $this->data; }
    public function get_header(string $name): string { return $this->headers[$name] ?? ''; }
    public function get_url_params(): array { return ['ngo_id' => $this->ngo] + ($this->report === '' ? [] : ['report_id' => $this->report]); }
    public function get_method(): string { return $this->method; }
    public function get_body(): string { return json_encode($this->data, JSON_THROW_ON_ERROR); }
}

class WP_REST_Response
{
    public array $headers = [];
    public function __construct(public mixed $data, private int $status) {}
    public function get_status(): int { return $this->status; }
    public function get_data(): mixed { return $this->data; }
    public function header(string $name, string $value): void { $this->headers[$name] = $value; }
}

final class PreviewFixtureWpdb
{
    public string $prefix = 'stg_';
    public function __construct(public mysqli $dbh) {}

    public string $last_error = '';
    public function query(string $sql): int { $this->dbh->query($sql); return $this->dbh->affected_rows; }
    public function get_row(string $sql, string $mode): ?array { return $this->dbh->query($sql)->fetch_assoc(); }
    public function get_var(string $sql): mixed { return $this->dbh->query($sql)->fetch_row()[0] ?? null; }
    public function get_results(string $sql, string $mode): array { return $this->dbh->query($sql)->fetch_all(MYSQLI_ASSOC); }

    public function prepare(string $sql, ...$values): string
    {
        $cursor = 0;
        return preg_replace_callback('/%[sd]/', function (array $match) use (&$cursor, $values): string {
            $value = $values[$cursor++];
            // WordPress replaces percent signs in escaped values until its query filter restores them.
            return $match[0] === '%d' ? (string) (int) $value
                : "'" . str_replace('%', '{fixture-wpdb-placeholder}', $this->dbh->real_escape_string($value)) . "'";
        }, $sql);
    }
}

class ImpactShop_Sharity_Web_Session
{
    public static function authenticate_request(WP_REST_Request $request): array|WP_REST_Response
    {
        $pseudo = $request->get_header('test-pseudo');
        return $pseudo === '' ? new WP_REST_Response([], 401) : [
            'pseudo_id' => $pseudo, 'subject_ref' => self::subject_ref_for_pseudo($pseudo), 'owner_grant_hash' => hash('sha256', $pseudo),
            'session_hash' => hash('sha256', 'session-' . $pseudo), 'expires_at_utc' => gmdate('Y-m-d H:i:s', time() + 600),
        ];
    }

    public static function owner_grant_active(string $grant, string $owner, bool $lock = false): ?bool
    {
        global $wpdb;
        return (bool) $wpdb->dbh->query($wpdb->prepare(
            'SELECT grant_hash FROM stg_grants WHERE grant_hash = %s AND pseudo_id = %s AND active = 1' . ($lock ? ' FOR UPDATE' : ''),
            $grant, $owner
        ))->fetch_assoc();
    }

    public static function subject_ref_for_pseudo(string $owner): string
    {
        return 'hmac-sha256:' . hash_hmac('sha256', $owner, 'fixture-subject');
    }
}

function maybe_serialize(mixed $value): mixed { return is_array($value) ? serialize($value) : $value; }
function get_option(string $name, mixed $default = null): mixed { return $GLOBALS['options'][$name] ?? $default; }
class WP_CLI
{
    public static array $commands = [];
    public static function add_command(string $name, callable $command, array $metadata): void { self::$commands[$name] = $command; }
    public static function error(string $message): void { throw new RuntimeException($message); }
    public static function line(string $message): void { $GLOBALS['fixture_cli_result'] = $message; }
    public static function success(string $message): void { self::line($message); }
}

class ImpactShop_NGO_Card_API
{
    public static function get_approved_slug_records(): array { return $GLOBALS['fixture_approved_slugs'] ?? []; }
}

function get_current_user_id(): int { return $GLOBALS['fixture_operator'] ?? 0; }
function current_user_can(string $capability): bool { return $capability === 'manage_options' && ($GLOBALS['fixture_manage_options'] ?? false); }
function add_action(string $name, callable $callback): void { $GLOBALS['fixture_hooks'][$name][] = $callback; }
function add_filter(...$ignored): void {}
function apply_filters(string $name, $value, ...$args) { return in_array($args[0] ?? null, $GLOBALS['fixture_hidden_slugs'] ?? [], true) ? false : $value; }
function register_rest_route(string $namespace, string $route, array $definition): void
{
    $GLOBALS['fixture_routes'][$namespace . $route] = $definition;
}
function esc_attr(string $value): string { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }
function impactshop_identity_owner_grant_table(): string { return 'stg_grants'; }
function impactshop_identity_owner_current_valid_grant_hash(): ?string { return $GLOBALS['fixture_grant'] ?? null; }

require __DIR__ . '/../wp-content/mu-plugins/sharity-ngo-admin-preview.php';
$package = __DIR__ . '/../wp-content/mu-plugins/sharity-ngo-admin.php';
if ($reportProduct) {
    // Replace only the target database literal in a disposable copy. The real target is never opened.
    $source = str_replace("'sharityh_wp1'", var_export($profileDb, true), file_get_contents($package), $replacements);
    check($replacements === 1, 'Expected exactly one production database check.');
    $copy = tempnam(sys_get_temp_dir(), 'ngo-report-test-');
    try {
        check(file_put_contents($copy, $source) === strlen($source), 'Incomplete test package.');
        require $copy;
    } finally {
        unlink($copy);
    }
} else {
    require $package;
}

function check(bool $valid, string $label): void
{
    if (!$valid) {
        throw new RuntimeException($label);
    }
}

function publicationCli(string $operation, array $args = [], array $options = []): string
{
    $GLOBALS['fixture_cli_result'] = '';
    try {
        WP_CLI::$commands['sharity ngo-admin profile-' . $operation]($args, $options);
    } catch (RuntimeException $error) {
        return $error->getMessage();
    }
    return $GLOBALS['fixture_cli_result'];
}

function assertSyntheticPublicProfileContract(callable $get, callable $check): array
{
    $a = '820235401';
    $b = '820235402';
    $slugA = 'ngo-profil-proba-a';
    $slugB = 'ngo-profil-proba-b';
    $expected = [
        'ngo_id' => $a, 'slug' => $slugA, 'revision' => 1, 'introduction' => 'Teszt szöveg 100%',
        'logo_url' => null, 'cover_url' => null, 'links' => ['https://example.invalid/a%20b'],
    ];
    $active = $get($a, $slugA);
    $check($active['status'] === 200 && $active['headers']['cache-control'] === 'no-store'
        && $active['body'] === $expected, 'A must contain exactly the seven published fields.');
    foreach ([[$b, $slugB], [$a, $slugB], [$b, $slugA], ['999999999', $slugA], ['0' . $a, $slugA]] as [$id, $slug]) {
        $response = $get($id, $slug);
        $check($response['status'] === 404 && $response['headers']['cache-control'] === 'no-store'
            && $response['body'] === ['ok' => false, 'error' => 'profile_not_found'], 'A non-published binding exposed data.');
    }
    return $active;
}

function assertPublishWaitsForWrite(mysqli $connection, string $sql, array $params, int $id, array $decision): void
{
    $connection->begin_transaction();
    try {
        $statement = $connection->prepare($sql);
        check($statement->execute($params), 'Conflicting fixture write did not take its lock.');
        $worker = proc_open([PHP_BINARY, __FILE__, '--publication-worker'], [['pipe', 'r'], ['pipe', 'w'], STDERR], $pipes);
        check(is_resource($worker), 'Concurrent publication worker could not start.');
        fwrite($pipes[0], json_encode([
            'options' => $GLOBALS['options'], 'approved' => $GLOBALS['fixture_approved_slugs'], 'id' => $id, 'decision' => $decision,
        ], JSON_THROW_ON_ERROR));
        fclose($pipes[0]);
        check(fgets($pipes[1]) === "ready\n", 'Concurrent publication worker was not ready.');
        $read = [$pipes[1]];
        $write = $except = [];
        check(stream_select($read, $write, $except, 0, 300000) === 0, 'Approval finished before the concurrent write committed.');
    } finally {
        $connection->commit();
    }
    $result = trim(stream_get_contents($pipes[1]));
    fclose($pipes[1]);
    check(proc_close($worker) === 0 && $result === 'publication_conflict', 'Approval accepted a revoked or outdated draft.');
}

/** @return array{resource, string} */
function publicationHttpServer(): array
{
    $socket = stream_socket_server('tcp://127.0.0.1:0');
    check(is_resource($socket), 'Could not reserve a fixture-only HTTP address.');
    $address = stream_socket_get_name($socket, false);
    fclose($socket);
    $server = proc_open([PHP_BINARY, '-S', $address, __FILE__],
        [['file', '/dev/null', 'r'], ['file', '/dev/null', 'a'], ['file', '/dev/null', 'a']], $pipes);
    check(is_resource($server), 'Fixture HTTP server could not start.');
    for ($attempt = 0; $attempt < 50; $attempt++) {
        $ready = @stream_socket_client('tcp://' . $address, $code, $error, 0.1);
        if (is_resource($ready)) {
            fclose($ready);
            return [$server, 'http://' . $address . '/wp-json/sharity/v1/ngo-public-profile/'];
        }
        usleep(20000);
    }
    proc_terminate($server);
    proc_close($server);
    throw new RuntimeException('Fixture HTTP server did not become ready.');
}

function attempt(string $marker, string $origin, string $key, ?int $expires = null): array
{
    $state = str_repeat($marker, 43);
    $verifier = str_repeat(strtoupper($marker), 43);
    $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
    $expires = (string) ($expires ?? time() + 100);
    $binding = implode("\n", ['ngo-admin-preview-start-v1', $origin . SHARITY_NGO_PREVIEW_CALLBACK, $expires, $state, $challenge]);
    $ticket = hash_hmac('sha256', $binding, $key);
    return [compact('state', 'challenge', 'expires', 'ticket'), $verifier];
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$connection = new mysqli('127.0.0.1', 'root', 'isolated-donation-test-only', '', $port);
if (PHP_SAPI === 'cli-server') {
    $connection->select_db('sharityh_ngo_stage');
    $wpdb = new PreviewFixtureWpdb($connection);
    $GLOBALS['options'] = [
        'siteurl' => SHARITY_NGO_PREVIEW_WP_ROOT, 'sharity_ngo_admin_profile_publication_enabled' => '1',
        'sharity_ngo_admin_profile_publication_ngo_ids' => [820235401, 820235402],
    ];
    $GLOBALS['fixture_approved_slugs'] = ['ngo-profil-proba-a' => [], 'ngo-profil-proba-b' => []];
    foreach ($GLOBALS['fixture_hooks']['rest_api_init'] as $register) {
        $register();
    }
    $path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    foreach ($GLOBALS['fixture_routes'] as $route => $definition) {
        if (preg_match('~^/wp-json/' . $route . '$~D', $path, $match) === 1
            && ($definition['methods'] ?? null) === $_SERVER['REQUEST_METHOD']) {
            $response = $definition['callback'](new WP_REST_Request($_GET, [], $match['ngo_id']));
            http_response_code($response->get_status());
            foreach ($response->headers as $name => $value) {
                header($name . ': ' . $value);
            }
            header('Content-Type: application/json');
            echo json_encode($response->get_data(), JSON_THROW_ON_ERROR);
            return;
        }
    }
    http_response_code(404);
    return;
}
if (($argv[1] ?? '') === '--publication-worker') {
    $connection->select_db('sharityh_ngo_stage');
    $wpdb = new PreviewFixtureWpdb($connection);
    $fixture = json_decode(stream_get_contents(STDIN), true, 16, JSON_THROW_ON_ERROR);
    $GLOBALS['options'] = $fixture['options'];
    $GLOBALS['fixture_approved_slugs'] = $fixture['approved'];
    $GLOBALS['fixture_operator'] = 7;
    $GLOBALS['fixture_manage_options'] = true;
    echo "ready\n";
    flush();
    echo publicationCli('publish', [$fixture['id']], $fixture['decision']), "\n";
    $connection->close();
    exit;
}
if (($argv[1] ?? '') === '--profile-worker') {
    $connection->select_db('sharityh_ngo_stage');
    $wpdb = new PreviewFixtureWpdb($connection);
    $fixture = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
    $GLOBALS['options'] = $fixture['options'];
    echo "ready\n";
    flush();
    $request = new WP_REST_Request($fixture['input'], ['test-pseudo' => $fixture['owner']], 71, 'POST');
    echo sharity_ngo_admin_profile_route($request)->get_status(), "\n";
    $connection->close();
    exit;
}
if (($argv[1] ?? '') === '--exchange-worker') {
    $connection->select_db('sharityh_ngo_stage');
    $wpdb = new PreviewFixtureWpdb($connection);
    $fixture = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
    $GLOBALS['options'] = $fixture['options'];
    echo "ready\n";
    flush();
    $result = sharity_ngo_preview_exchange(new WP_REST_Request($fixture['exchange'], $fixture['auth']));
    echo $result->get_status(), "\n";
    $connection->close();
    exit;
}

if ($profilePilot) {
    if ($reportProduct) {
        check((int) $connection->query('SELECT @@log_bin')->fetch_row()[0] === 0, 'Isolated fixture requires binlog OFF.');
    }
    $schema = $profileDb;
    $connection->query("CREATE DATABASE {$schema}");
    try {
        $connection->select_db($schema);
        $wpdb = new PreviewFixtureWpdb($connection);
        $wpdb->prefix = 'wp_';
        $connection->query('CREATE TABLE stg_grants (grant_hash CHAR(64) PRIMARY KEY, pseudo_id VARCHAR(32), active TINYINT NOT NULL) ENGINE=InnoDB');
        $connection->query('CREATE TABLE wp_sharity_ngo_catalog (sharity_ngo_id BIGINT UNSIGNED PRIMARY KEY, is_active TINYINT NOT NULL) ENGINE=InnoDB');
        $connection->query('CREATE TABLE wp_sharity_ngo_representation (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, ngo_id BIGINT UNSIGNED NOT NULL,
            subject_ref CHAR(76) NOT NULL, open_slot TINYINT NULL, state VARCHAR(8) NOT NULL,
            UNIQUE KEY open_pair (ngo_id, subject_ref, open_slot)
        ) ENGINE=InnoDB');
        $connection->query('INSERT INTO wp_sharity_ngo_catalog VALUES (102,1),(28,1),(99,1)');
        $owners = [102 => 'fakeowner111', 28 => 'fakeowner222'];
        $pairs = array_map([ImpactShop_Sharity_Web_Session::class, 'subject_ref_for_pseudo'], $owners);
        foreach ($owners as $id => $owner) {
            $connection->query($wpdb->prepare("INSERT INTO wp_sharity_ngo_representation (ngo_id,subject_ref,open_slot,state)
                VALUES (%d,%s,1,'active')", $id, $pairs[$id]));
            $connection->query($wpdb->prepare('INSERT INTO stg_grants VALUES (%s,%s,1)', hash('sha256', $owner), $owner));
        }
        $options = [
            'home' => 'https://app.sharity.hu', 'siteurl' => 'https://app.sharity.hu',
            'sharity_ngo_admin_representation_enabled' => ['phase' => 'request', 'pairs' => $pairs],
        ];
        $fixture_operator = 7;
        $fixture_manage_options = false;
        check(!str_contains(publicationCli('pilot-schema', [], ['apply' => true]), 'zárva maradt'), 'Unprivileged schema accepted.');
        $fixture_manage_options = true;
        check(!str_contains(publicationCli('pilot-schema'), 'zárva maradt'), 'Schema allowed without apply.');
        $schemaResult = publicationCli('pilot-schema', [], ['apply' => true]);
        check(str_contains($schemaResult, 'zárva maradt'), 'Pilot schema failed.');
        $profile = static fn (int $id, string $owner, ?array $input = null) => sharity_ngo_admin_profile_route(
            new WP_REST_Request($input ?? [], ['test-pseudo' => $owner], $id, $input === null ? 'GET' : 'POST')
        );
        check($profile(102, $owners[102])->get_status() === 404, 'Closed editor exposed a draft.');
        $options['sharity_ngo_admin_profile_pilot'] = '1';
        check($profile(102, '')->get_status() === 401, 'Anonymous editor allowed.');
        $options['home'] = 'https://other.invalid';
        check($profile(102, $owners[102])->get_status() === 404, 'Wrong site enabled the pilot.');
        $options['home'] = $options['siteurl'];
        foreach ($owners as $id => $owner) {
            $other = $id === 102 ? 28 : 102;
            $draft = ['introduction' => 'Saját piszkozat ' . $id, 'logo_url' => '', 'cover_url' => '', 'links' => []];
            $input = ['version' => 0, 'draft' => $draft];
            $initial = $profile($id, $owner);
            check($initial->get_status() === 200 && $initial->get_data()['version'] === 0
                && $initial->headers['Cache-Control'] === 'private, no-store', 'Initial draft was unavailable.');
            foreach ([$other, 99] as $wrong) {
                check($profile($wrong, $owner)->get_status() === 404
                    && $profile($wrong, $owner, $input)->get_status() === 404, 'Foreign profile access.');
            }
            $saved = $profile($id, $owner, $input);
            check($saved->get_status() === 200 && $saved->get_data()['version'] === 1
                && $profile($id, $owner)->get_data()['draft'] === $draft, 'Own save failed.');
            check($profile($id, $owner, $input)->get_status() === 409, 'Stale save accepted.');
        }
        if ($reportProduct) {
            $dto = [];
            $call = static function (string $label, string $op, int $status, string $owner, int $ngo = 0,
                string $case = '', array $payload = []) use (&$dto): array {
                $method = match ($op) { 'create', 'submit' => 'POST', 'edit' => 'PATCH', default => 'GET' };
                $response = sharity_ngo_report_route(new WP_REST_Request($payload, [
                    'test-pseudo' => $owner, 'content-type' => 'application/json',
                ], (string) $ngo, $method, $case), $op);
                $data = $response->get_data();
                check($response->get_status() === $status, $label . ' returned ' . $response->get_status());
                check(($response->headers['Cache-Control'] ?? '') === 'private, no-store', $label . ' cache');
                check($status < 400 ? $data['ok'] === true : array_keys($data) === ['ok', 'error'] && $data['ok'] === false,
                    $label . ' response');
                $dto[$label] = ['status' => $status, 'cache' => $response->headers['Cache-Control'], 'body' => $data];
                return $data;
            };
            $call('closed', 'scope', 404, $owners[102]);
            $schemaCommand = WP_CLI::$commands['sharity ngo-admin report-product-schema'];
            $fixture_manage_options = false;
            try {
                $schemaCommand([], ['apply' => true]);
                throw new LogicException('Unprivileged product install.');
            } catch (RuntimeException $error) {
                check(str_contains($error->getMessage(), 'jogosult kezelő'), 'Unexpected schema error.');
            }
            $fixture_manage_options = true;
            $schemaCommand([], []);
            check(str_contains($fixture_cli_result, 'hiányzik') && !sharity_ngo_report_check_table($connection, false),
                'Schema inspect performed DDL.');
            $schemaCommand([], ['apply' => true]);
            $schemaCommand([], ['apply' => true]);
            check(sharity_ngo_report_check_table($connection, false), 'Schema apply failed.');
            $connection->query('CREATE TABLE wp_options (option_name VARCHAR(191) PRIMARY KEY, option_value LONGTEXT NOT NULL) ENGINE=InnoDB');
            $connection->query('CREATE TABLE wp_impact_sharity_web_sessions (
                session_hash CHAR(64) PRIMARY KEY, subject_ref CHAR(76), owner_grant_hash CHAR(64),
                status VARCHAR(16), expires_at_utc DATETIME
            ) ENGINE=InnoDB');
            foreach ($owners as $id => $owner) {
                $connection->query($wpdb->prepare("INSERT INTO wp_impact_sharity_web_sessions VALUES
                    (%s,%s,%s,'active',UTC_TIMESTAMP() + INTERVAL 10 MINUTE)",
                    hash('sha256', 'session-' . $owner), $pairs[$id], hash('sha256', $owner)));
            }
            $options['sharity_ngo_report_product'] = ['mode' => 'report_product', 'participants' => [[102, 1], [28, 2]]];
            $validReportConfig = $options['sharity_ngo_report_product'];
            foreach ([[[102, 1], [28, 1]], [[102, 1], [102, 2]], [[102, 1], [99, 2]]] as $badPairs) {
                $options['sharity_ngo_report_product']['participants'] = $badPairs;
                check(sharity_ngo_report_config() === null, 'Invalid participants accepted.');
            }
            $options['sharity_ngo_report_product'] = $validReportConfig;
            foreach ($options as $name => $value) {
                $connection->query($wpdb->prepare('INSERT INTO wp_options VALUES (%s,%s)', $name, maybe_serialize($value)));
            }
            foreach (['sharity_ngo_report_stage', 'sharity_ngo_admin_preview_auth'] as $collision) {
                $options[$collision] = [];
                check(sharity_ngo_report_config() === null, 'Mixed modes accepted.');
                unset($options[$collision]);
            }
            foreach ($fixture_hooks['rest_api_init'] as $register) {
                $register();
            }
            $routes = array_filter($fixture_routes, static fn($route) => str_starts_with($route, 'sharity/v1/ngo-admin/reports'), ARRAY_FILTER_USE_KEY);
            check(count($routes) === 3 && array_column(array_merge(...array_values($routes)), 'methods')
                === ['GET', 'GET', 'POST', 'GET', 'PATCH'], 'Unexpected product routes.');
            $call('anonymous', 'scope', 401, '');
            $cases = [102 => str_repeat('a', 32), 28 => str_repeat('b', 32)];
            foreach ($owners as $id => $owner) {
                $label = $id === 102 ? 'A.' : 'B.';
                $other = $id === 102 ? 28 : 102;
                $before = $profile($id, $owner)->get_data();
                $case = $cases[$id];
                $scope = $call($label . 'scope', 'scope', 200, $owner);
                check($scope === ['ok' => true, 'ngo_id' => $id, 'mode' => 'report_product'], 'Bad report scope.');
                $create = ['report_id' => $case, 'period' => '2026-10', 'narrative' => 'Első változat ' . $id];
                $edit = ['version' => 1, 'period' => '2026-10', 'narrative' => 'Javított változat ' . $id];
                $call($label . 'foreignCreate', 'create', 404, $owners[$other], $id, '', $create);
                $call($label . 'third', 'list', 404, $owner, 99);
                $call($label . 'forged', 'create', 422, $owner, $id, '', $create + ['support' => []]);
                $first = $call($label . 'create', 'create', 201, $owner, $id, '', $create);
                check($first === $call($label . 'repeat', 'create', 200, $owner, $id, '', $create), 'Duplicate changed draft.');
                $call($label . 'conflict', 'create', 409, $owner, $id, '', ['narrative' => 'Más'] + $create);
                $updated = $call($label . 'edit', 'edit', 200, $owner, $id, $case, $edit);
                $call($label . 'stale', 'edit', 409, $owner, $id, $case, ['narrative' => 'Régi'] + $edit);
                $read = $call($label . 'read', 'read', 200, $owner, $id, $case);
                check($read === $updated && $read['report']['version'] === 2 && $read['report']['state'] === 'draft'
                    && $read['report']['narrative'] === $edit['narrative'], 'Stale content won.');
                $list = $call($label . 'list', 'list', 200, $owner, $id);
                check(count($list['reports']) === 1 && $list['reports'][0]['report_id'] === $case
                    && !isset($list['reports'][0]['narrative']) && !$list['has_more'], 'Wrong list.');
                $call($label . 'foreign', 'read', 404, $owners[$other], $id, $case);
                $call($label . 'wrongCase', 'read', 404, $owners[$other], $other, $case);
                $call($label . 'foreignEdit', 'edit', 404, $owners[$other], $id, $case, $edit);
                foreach (['submit', 'evidence_list', 'draft_get', 'publication_read'] as $blocked) {
                    $call($label . $blocked, $blocked, 404, $owner, $id, $case);
                }
                check($before === $profile($id, $owner)->get_data(), 'Profile changed with report.');
            }
            if (($argv[2] ?? '') === '--support') {
                define('SHARITY_NGO_REPORT_SUPPORT_SYNTHETIC', true);
                $textDto = $dto;
                $dto = array_intersect_key($textDto, array_flip(['A.foreign','A.wrongCase','B.foreign','B.wrongCase']));
                $put = static function (string $name, string $value) use ($connection, $wpdb): void {
                    $connection->query($wpdb->prepare('REPLACE INTO wp_options VALUES (%s,%s)', $name, $value));
                };
                foreach ($owners as $ngo => $who) {
                    $tag = $ngo === 102 ? 'A.' : 'B.';
                    $case = $cases[$ngo];
                    $key = 'report_support_' . $ngo . '_' . $case;
                    $own = static fn(string $label) => $call($tag . $label, 'read', 200, $who, $ngo, $case)['report'];
                    $plain = $textDto[$tag . 'read']['body']['report'];
                    check($own('noPermission') === $plain, 'Missing grant exposed amounts.');
                    $binding = ['ngo_id'=>$ngo, 'report_id'=>$case, 'report_version'=>2, 'period'=>'2026-10',
                        'campaign'=>'campaign-' . $ngo, 'program'=>'program-' . $ngo];
                    $grant = $binding + ['right'=>'support_read', 'sources'=>['shop','ad_network'], 'active'=>true,
                        'representation_id'=>$ngo === 102 ? 1 : 2, 'grant_hash'=>hash('sha256', $who), 'expires'=>time()+180];
                    $common = $binding + ['currency'=>'HUF','verified'=>true,'status'=>'credited',
                        'beneficiary_credited'=>true, 'revision'=>1];
                    $shop = $common + ['source'=>'shop','receipt'=>'s1','donation_amount_huf'=>300000,'partner_approved'=>true];
                    $ads = $common + ['source'=>'ad_network','receipt'=>'a1','civil_minor'=>12000000,
                        'allocated'=>true,'gross_settled'=>true];
                    $show = static function (string $name, int $rev, array $sales, array $network, ?string $expected,
                        array $override=[]) use ($put,$key,$own,$binding,$grant,$plain): array {
                        $ledger = static fn(array $items): array => ['items'=>$items,'revision'=>max([1,...array_column($items,'revision')])];
                        $facts = $binding + ['revision'=>$rev,'shop'=>$ledger($sales),'ad_network'=>$ledger($network)];
                        $raw = json_encode($facts, JSON_THROW_ON_ERROR);
                        $put($key . '_facts', $raw);
                        $put($key . '_grant', json_encode($override + $grant + [
                            'revision'=>$rev,'snapshot_sha256'=>hash('sha256',$raw)], JSON_THROW_ON_ERROR));
                        $view = $own($name);
                        if ($expected === 'hidden') {
                            check($view === $plain, $name . ' exposed support or lost own text.');
                            return [];
                        }
                        $support = $view['support'] ?? [];
                        unset($view['support']);
                        check($view === $plain && $support['total_minor'] === $expected
                            && $support['revision'] === $rev && $support['report_version'] === 2, $name . ' wrong detail.');
                        return $support['rows'];
                    };
                    if ($ngo === 28) {
                        $show('zero',1,[['donation_amount_huf'=>0]+$shop],[['civil_minor'=>0]+$ads],'0');
                        $show('complete',2,[['revision'=>2,'donation_amount_huf'=>20000]+$shop],
                            [['revision'=>2,'civil_minor'=>3000000]+$ads],'5000000');
                        continue;
                    }
                    $show('complete',1,[$shop,$shop],[$ads],'42000000');
                    $fix = ['revision'=>2,'civil_minor'=>9000000]+$ads;
                    $show('corrected',2,[$shop],[$fix,$ads],'39000000');
                    $show('sameAmountNewRevision',3,[$shop],[['revision'=>3]+$fix,$fix,$ads],'39000000');
                    $missing = $show('missing',4,[$shop],[['revision'=>4,'beneficiary_credited'=>false]+$fix],null);
                    check($missing[0]['amount_minor']==='30000000' && $missing[1]['amount_minor']===null,'Unknown turned into zero.');
                    $later = ['revision'=>2,'status'=>'pending','receipt'=>'s2','donation_amount_huf'=>50000]+$shop;
                    $mixed = $show('mixed',5,[$shop,$later],[['revision'=>5]+$ads],null);
                    check($mixed[0]['amount_minor']==='30000000' && $mixed[0]['status']==='pending','Pending included.');
                    $show('disputed',6,[$shop,['revision'=>3,'status'=>'disputed']+$later],[['revision'=>5]+$ads],null);
                    $both = $show('overlap',7,[['revision'=>4]+$shop],[['revision'=>6,'receipt'=>'s1']+$ads],null);
                    check(array_column($both,'amount_minor')===[null,null], 'Double claim survived.');
                    foreach (['otherGrant'=>['grant_hash'=>hash('sha256',$owners[28])], 'wrongCampaign'=>['campaign'=>'another'],
                        'wrongPeriod'=>['period'=>'2026-09'], 'staleCase'=>['report_version'=>1], 'expiredRevision'=>['revision'=>1],
                        'revokedPermission'=>['active'=>false], 'expiredGrant'=>['expires'=>time()-1],
                        'oneChannel'=>['sources'=>['shop']], 'changedFacts'=>['snapshot_sha256'=>str_repeat('0',64)]]
                        as $label=>$override) {
                        $show($label,8,[$shop],[$ads],'hidden',$override);
                    }
                    $show('foreignItem',8,[['ngo_id'=>28]+$shop],[$ads],'hidden');
                    $show('unsettled',8,[$shop],[['gross_settled'=>false]+$ads],null);
                    $show('unallocated',8,[$shop],[['allocated'=>false]+$ads],null);
                    $show('unapproved',8,[['partner_approved'=>false]+$shop],[$ads],null);
                    $show('conflict',8,[$shop],[$ads,['civil_minor'=>1]+$ads],null);
                    $show('wrongCurrency',8,[['currency'=>'EUR']+$shop],[$ads],'hidden');
                    $show('overflow',8,[['donation_amount_huf'=>PHP_INT_MAX]+$shop],[$ads],'hidden');
                    $show('validAgain',9,[$shop],[$ads],'42000000');
                    $call('foreignWithGrant','read',404,$owners[28],102,$case);
                    $call('forgedEdit','edit',422,$who,$ngo,$case,['version'=>2,'period'=>'2026-10',
                        'narrative'=>'unchanged','support'=>['total_minor'=>'1']]);
                    $connection->query($wpdb->prepare('DELETE FROM wp_options WHERE option_name=%s',$key . '_grant'));
                    check($own('removed')===$plain,'Removed right still exposed amounts.');
                }
                $supportDto = $dto;
                if (($argv[3] ?? '') === '--delete-case') {
                    check(DB_NAME === $schema && preg_match('/\\Ango_profile_test_[a-f0-9]{12}\\z/', $schema)
                        && $connection->query('SELECT DATABASE()')->fetch_row()[0] === $schema, 'Wrong isolated schema.');
                    $id = 102;
                    $owner = $owners[$id];
                    $case = $cases[$id];
                    $table = sharity_ngo_report_table();
                    $before = $profile($id, $owner)->get_data();
                    $new = str_repeat('c', 32);
                    $newKey = 'report_support_' . $id . '_' . $new;
                    $call('A.new', 'create', 201, $owner, $id, '', ['report_id'=>$new, 'period'=>'2026-10',
                        'narrative'=>'Fiktív közös ügy']);
                    $call('A.newEdit', 'edit', 200, $owner, $id, $new, ['period'=>'2026-10',
                        'version'=>1, 'narrative'=>'Fiktív közös ügy, ellenőrizve']);
                    $call('A.newNoRight', 'read', 200, $owner, $id, $new);
                    check(!isset($dto['A.newNoRight']['body']['report']['support']), 'Support before grant.');
                    $binding = ['ngo_id'=>$id, 'report_id'=>$new, 'report_version'=>2, 'period'=>'2026-10',
                        'campaign'=>'campaign-102', 'program'=>'program-102'];
                    $grant = $binding + ['right'=>'support_read', 'sources'=>['shop','ad_network'], 'active'=>true,
                        'representation_id'=>1, 'grant_hash'=>hash('sha256',$owner), 'expires'=>time()+180];
                    $common = $binding + ['currency'=>'HUF','verified'=>true,'status'=>'credited',
                        'beneficiary_credited'=>true, 'revision'=>1];
                    $shop = $common + ['source'=>'shop','receipt'=>'s1','donation_amount_huf'=>300000,'partner_approved'=>true];
                    $ads = $common + ['source'=>'ad_network','receipt'=>'a1','civil_minor'=>12000000,
                        'allocated'=>true,'gross_settled'=>true];
                    foreach ([1=>'complete', 2=>'corrected', 3=>'sameAmountNewRevision'] as $revision=>$label) {
                        $network = [$ads];
                        if ($revision > 1) {
                            $network[] = ['revision'=>2,'civil_minor'=>9000000] + $ads;
                        }
                        if ($revision === 3) {
                            $network[] = ['revision'=>3,'civil_minor'=>9000000] + $ads;
                        }
                        $facts = $binding + ['revision'=>$revision, 'shop'=>['revision'=>1,'items'=>[$shop]],
                            'ad_network'=>['revision'=>$revision,'items'=>$network]];
                        $raw = json_encode($facts, JSON_THROW_ON_ERROR);
                        $put($newKey . '_facts', $raw);
                        $put($newKey . '_grant',json_encode($grant + ['revision'=>$revision,
                            'snapshot_sha256'=>hash('sha256',$raw)], JSON_THROW_ON_ERROR));
                        $current = $call('A.new.' . $label, 'read', 200, $owner, $id, $new);
                        check($current['report']['support'] === $dto['A.' . $label]['body']['report']['support'],
                            'New synthetic binding differs from the accepted support view.');
                    }
                    $call('A.newForeign','read',404,$owners[28],$id,$new);
                    $connection->begin_transaction();
                    try {
                        $connection->query($wpdb->prepare("DELETE FROM {$table} WHERE ngo_id=%d AND representation_id=1
                            AND grant_hash=%s AND report_id=%s AND state='draft' AND version=2", $id, hash('sha256',$owner), $new));
                        check($connection->affected_rows===1,'Expected one new synthetic report.');
                        $connection->query($wpdb->prepare('DELETE FROM wp_options WHERE option_name IN (%s,%s)',
                            $newKey . '_facts',$newKey . '_grant'));
                        check($connection->affected_rows===2,'Expected two new synthetic options.');
                        $connection->commit();
                    } catch (Throwable $e) {
                        $connection->rollback();
                        throw $e;
                    }
                    $call('A.deleted','read',404,$owner,$id,$new);
                    $list = $call('A.afterDelete','list',200,$owner,$id);
                    check(count($list['reports'])===1 && $list['reports'][0]['report_id']===$case, 'Prior case changed.');
                    check($call('A.original','read',200,$owner,$id,$case)===$textDto['A.read']['body']
                        && $profile($id,$owner)->get_data()===$before,'Prior case or profile changed.');
                    check((int)$wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM wp_options WHERE option_name IN (%s,%s)',
                        $newKey . '_facts',$newKey . '_grant'))===0,'New options remain.');
                    $extra = array_diff_key($dto,$supportDto);
                    check(count($extra)===10, 'Unexpected deletion proof.');
                    echo 'REPORT_DELETION ',json_encode($extra, JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),PHP_EOL;
                    $dto = $supportDto;
                }
                $dto = $textDto;
            }
            $connection->query("DELETE FROM wp_options WHERE option_name='sharity_ngo_report_product'");
            $call('staleOption', 'edit', 404, $owners[28], 28, $cases[28], ['version' => 2] + $edit);
            $connection->query($wpdb->prepare('INSERT INTO wp_options VALUES (%s,%s)',
                'sharity_ngo_report_product', maybe_serialize($options['sharity_ngo_report_product'])));
            $connection->query("UPDATE wp_sharity_ngo_representation SET state='revoked' WHERE id=1");
            $call('revoked', 'read', 404, $owners[102], 102, $cases[102]);
            $call('revokedEdit', 'edit', 404, $owners[102], 102, $cases[102], ['version' => 2] + $edit);
            $connection->query("UPDATE wp_sharity_ngo_representation SET id=3,state='active' WHERE id=1");
            $call('replaced', 'read', 404, $owners[102], 102, $cases[102]);
            $options['sharity_ngo_report_product']['participants'][0][1] = 3;
            $connection->query($wpdb->prepare("UPDATE wp_options SET option_value=%s WHERE option_name='sharity_ngo_report_product'",
                maybe_serialize($options['sharity_ngo_report_product'])));
            $call('reissued', 'scope', 200, $owners[102]);
            $call('previousRepresentation', 'read', 404, $owners[102], 102, $cases[102]);
            $connection->query("UPDATE stg_grants SET active=0 WHERE pseudo_id='fakeowner111'");
            $call('inactiveGrant', 'scope', 401, $owners[102]);
            $connection->query("UPDATE wp_impact_sharity_web_sessions SET expires_at_utc=UTC_TIMESTAMP()");
            $call('expired', 'scope', 401, $owners[28]);
            $table = sharity_ngo_report_table();
            check((int) $wpdb->get_var("SELECT COUNT(*) FROM {$table} WHERE version=2 AND state='draft'") === 2,
                'Unexpected persisted versions.');
            $connection->query("ALTER TABLE {$table} DROP INDEX recent");
            $call('badSchema', 'scope', 503, $owners[28]);
            if (isset($supportDto)) {
                $supportDto += ['revoked'=>$dto['revoked'],'expired'=>$dto['expired']];
                echo 'REPORT_SUPPORT ', json_encode($supportDto, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), PHP_EOL;
            }
            echo 'REPORT_PRODUCT ', json_encode($dto, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), PHP_EOL;
        }
        $connection->query('UPDATE stg_grants SET active=0');
        check($profile(28, $owners[28], ['version' => 1, 'draft' => $draft])->get_status() === 403, 'Revoked grant saved.');
        $connection->query("UPDATE wp_sharity_ngo_representation SET state='revoked' WHERE ngo_id=102");
        check($profile(102, $owners[102])->get_status() === 403, 'Revoked representation read.');
        $options['sharity_ngo_admin_representation_enabled'] = '1';
        check($profile(28, $owners[28])->get_status() === 404, 'General flag enabled pilot.');
        echo "NGO private pilot draft checks passed.\n";
    } finally {
        $connection->query("DROP DATABASE {$schema}");
        $connection->close();
    }
    exit;
}

$connection->query('CREATE DATABASE sharityh_ngo_stage');
try {
    $connection->select_db('sharityh_ngo_stage');
    $wpdb = new PreviewFixtureWpdb($connection);
    $connection->query("CREATE TABLE stg_grants (grant_hash CHAR(64) PRIMARY KEY, pseudo_id VARCHAR(32), active TINYINT NOT NULL) ENGINE=InnoDB");
    $connection->query("CREATE TABLE stg_impact_sharity_web_handoffs (
        code_hash CHAR(64) PRIMARY KEY, pseudo_id VARCHAR(32) NOT NULL, owner_grant_hash CHAR(64) NULL,
        state_hash CHAR(64) NOT NULL, code_challenge VARCHAR(128) NOT NULL, return_intent VARCHAR(64) NOT NULL,
        status VARCHAR(16) NOT NULL, issued_at_utc DATETIME NOT NULL, expires_at_utc DATETIME NOT NULL, used_at_utc DATETIME NULL
    ) ENGINE=InnoDB");
    $connection->query("CREATE TABLE stg_impact_sharity_web_sessions (
        session_hash CHAR(64) PRIMARY KEY, pseudo_id VARCHAR(32) NOT NULL, owner_grant_hash CHAR(64) NULL,
        subject_ref VARCHAR(76) NOT NULL, status VARCHAR(16) NOT NULL, issued_at_utc DATETIME NOT NULL, expires_at_utc DATETIME NOT NULL
    ) ENGINE=InnoDB");
    $key = str_repeat('k', 43);
    $origin = 'https://ngo-pilot-fixture.vercel.app';
    $fakeA = 'fakeowner111';
    $fakeB = 'fakeowner222';
    $grantA = hash('sha256', $fakeA);
    $grantB = hash('sha256', $fakeB);
    $GLOBALS['options']['siteurl'] = SHARITY_NGO_PREVIEW_WP_ROOT;
    [$signed, $verifier] = attempt('a', $origin, $key);
    check(sharity_ngo_preview_prepare(new WP_REST_Request($signed))->get_status() === 404, 'Unconfigured stage exposed prepare.');
    $GLOBALS['options']['sharity_ngo_admin_preview_auth'] = ['origin' => $origin, 'key' => $key, 'owners' => [$fakeA, $fakeB]];
    $connection->query($wpdb->prepare('INSERT INTO stg_grants VALUES (%s, %s, 1), (%s, %s, 1)', $grantA, $fakeA, $grantB, $fakeB));
    $proof = sharity_ngo_preview_prepare(new WP_REST_Request($signed));
    check($proof->get_status() === 200 && strpos($proof->get_data(), 'method="post"') !== false, 'Signed prepare did not serve the form.');
    $callback = $origin . SHARITY_NGO_PREVIEW_CALLBACK;
    check($proof->headers['Content-Security-Policy'] === "default-src 'none'; form-action 'self' {$callback}; base-uri 'none'; frame-ancestors 'none'",
        'The browser must be able to submit to staging and follow only the configured Preview callback.');
    check($proof->headers['Referrer-Policy'] === 'strict-origin', 'Form POST must preserve its staging Origin and omit the signed URL from the Referer.');
    check(sharity_ngo_preview_prepare(new WP_REST_Request(array_replace($signed, ['ticket' => str_repeat('f', 64)])))->get_status() === 403, 'Forged ticket accepted.');
    [$stale] = attempt('z', $origin, $key, time() - 3);
    check(sharity_ngo_preview_prepare(new WP_REST_Request($stale))->get_status() === 403, 'Expired ticket accepted.');

    $_COOKIE['impactshop_pseudo_id'] = 'anotherfake9';
    $GLOBALS['fixture_grant'] = $grantA;
    $sameOrigin = ['origin' => 'https://app.sharity.hu'];
    check(sharity_ngo_preview_start(new WP_REST_Request($signed, $sameOrigin))->get_status() === 403, 'Unknown synthetic owner accepted.');
    $_COOKIE['impactshop_pseudo_id'] = $fakeA;
    check(sharity_ngo_preview_start(new WP_REST_Request($signed, ['origin' => $origin]))->get_status() === 403, 'Cross-origin start accepted.');
    check(sharity_ngo_preview_start(new WP_REST_Request($signed, ['origin' => 'null']))->get_status() === 403, 'Opaque-origin start accepted.');
    $started = sharity_ngo_preview_start(new WP_REST_Request($signed, $sameOrigin));
    check($started->get_status() === 303 && str_starts_with($started->headers['Location'], $origin . SHARITY_NGO_PREVIEW_CALLBACK . '?'), 'Wrong callback origin.');
    check($started->headers['Referrer-Policy'] === 'no-referrer', 'Preview redirect can disclose the staging URL as a Referer.');
    check(sharity_ngo_preview_start(new WP_REST_Request($signed, $sameOrigin))->get_status() === 409, 'Duplicate start issued another code.');
    parse_str(parse_url($started->headers['Location'], PHP_URL_QUERY), $flow);
    $exchange = $flow + ['verifier' => $verifier, 'preview_origin' => $origin];
    $auth = ['authorization' => 'Bearer ' . $key];
    check(sharity_ngo_preview_exchange(new WP_REST_Request($exchange))->get_status() === 401, 'Missing service auth accepted.');
    check(sharity_ngo_preview_exchange(new WP_REST_Request(array_replace($exchange, ['code' => 'sw_code_' . str_repeat('c', 43)]), $auth))->get_status() === 400, 'Legacy code accepted.');
    check(sharity_ngo_preview_exchange(new WP_REST_Request(array_replace($exchange, ['verifier' => str_repeat('x', 43)]), $auth))->get_status() === 403, 'Wrong PKCE accepted.');
    $connection->query("CREATE TRIGGER fixture_fail_session BEFORE INSERT ON stg_impact_sharity_web_sessions FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='fixture'");
    $failed = sharity_ngo_preview_exchange(new WP_REST_Request($exchange, $auth));
    check($failed->get_status() === 503 && $failed->get_data() === ['ok' => false], 'Insert error incorrectly released a token.');
    check($connection->query('SELECT status FROM stg_impact_sharity_web_handoffs')->fetch_row()[0] === 'issued', 'Failed insert consumed the handoff.');
    $connection->query('DROP TRIGGER fixture_fail_session');
    $session = sharity_ngo_preview_exchange(new WP_REST_Request($exchange, $auth));
    check($session->get_status() === 200 && preg_match('/^sw_session_[A-Za-z0-9_-]{43}$/D', $session->get_data()['session_token']) === 1, 'Valid exchange generated no native-format session.');
    check(sharity_ngo_preview_exchange(new WP_REST_Request($exchange, $auth))->get_status() === 403, 'Consumed code accepted.');
    $stored = $connection->query('SELECT session_hash, pseudo_id, owner_grant_hash FROM stg_impact_sharity_web_sessions')->fetch_assoc();
    check($stored['session_hash'] === hash('sha256', $session->get_data()['session_token'])
        && $stored['pseudo_id'] === $fakeA && $stored['owner_grant_hash'] === $grantA, 'Native grant binding or hashed storage failed.');

    [$race, $raceVerifier] = attempt('r', $origin, $key);
    $raceStart = sharity_ngo_preview_start(new WP_REST_Request($race, $sameOrigin));
    check($raceStart->get_status() === 303, 'Replay fixture could not start.');
    parse_str(parse_url($raceStart->headers['Location'], PHP_URL_QUERY), $raceFlow);
    $workerInput = json_encode([
        'options' => $GLOBALS['options'],
        'exchange' => $raceFlow + ['verifier' => $raceVerifier, 'preview_origin' => $origin],
        'auth' => $auth,
    ], JSON_THROW_ON_ERROR);
    $connection->begin_transaction();
    $connection->query($wpdb->prepare(
        'SELECT code_hash FROM stg_impact_sharity_web_handoffs WHERE code_hash = %s FOR UPDATE',
        hash('sha256', $raceFlow['code'])
    ));
    $workers = [];
    try {
        for ($i = 0; $i < 2; $i++) {
            $worker = proc_open([PHP_BINARY, __FILE__, '--exchange-worker'], [['pipe', 'r'], ['pipe', 'w'], STDERR], $pipes);
            check(is_resource($worker), 'Concurrent exchange worker could not start.');
            $workers[] = [$worker, $pipes[1]];
            fwrite($pipes[0], $workerInput);
            fclose($pipes[0]);
            check(fgets($pipes[1]) === "ready\n", 'Concurrent exchange worker was not ready.');
        }
    } finally {
        $connection->commit();
    }
    $statuses = [];
    foreach ($workers as [$worker, $output]) {
        $statuses[] = (int) stream_get_contents($output);
        fclose($output);
        check(proc_close($worker) === 0, 'Concurrent exchange worker failed.');
    }
    sort($statuses);
    check($statuses === [200, 403], 'Concurrent exchange did not produce exactly one success.');

    $_COOKIE['impactshop_pseudo_id'] = $fakeB;
    $GLOBALS['fixture_grant'] = $grantB;
    [$other, $otherVerifier] = attempt('b', $origin, $key);
    $next = sharity_ngo_preview_start(new WP_REST_Request($other, $sameOrigin));
    check($next->get_status() === 303, 'Second owner could not start.');
    parse_str(parse_url($next->headers['Location'], PHP_URL_QUERY), $otherFlow);
    $connection->query($wpdb->prepare('UPDATE stg_grants SET active = 0 WHERE grant_hash = %s', $grantB));
    $denied = sharity_ngo_preview_exchange(new WP_REST_Request($otherFlow + ['verifier' => $otherVerifier, 'preview_origin' => $origin], $auth));
    check($denied->get_status() === 403
        && (int) $connection->query('SELECT COUNT(*) FROM stg_impact_sharity_web_sessions')->fetch_row()[0] === 2, 'Revoked owner received a session.');
    echo "NGO Preview handoff and atomic session exchange OK\n";

    $connection->set_charset('utf8mb4');
    $connection->query('CREATE TABLE stg_sharity_ngo_catalog (
        sharity_ngo_id BIGINT UNSIGNED PRIMARY KEY, is_active TINYINT NOT NULL, slug VARCHAR(191) NOT NULL UNIQUE
    ) ENGINE=InnoDB');
    $connection->query('CREATE TABLE stg_sharity_ngo_representation (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        ngo_id BIGINT UNSIGNED NOT NULL, subject_ref CHAR(76) NOT NULL, open_slot TINYINT NULL, state VARCHAR(8) NOT NULL,
        UNIQUE KEY open_pair (ngo_id, subject_ref, open_slot)
    ) ENGINE=InnoDB');
    $connection->query('CREATE TABLE stg_sharity_ngo_profile_draft (
        ngo_id BIGINT UNSIGNED PRIMARY KEY, version BIGINT UNSIGNED NOT NULL, payload TEXT NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $connection->query("INSERT INTO stg_sharity_ngo_catalog VALUES (71, 1, 'draft-a'), (72, 1, 'draft-b'), (73, 1, 'draft-c')");
    $subjectA = ImpactShop_Sharity_Web_Session::subject_ref_for_pseudo($fakeA);
    $connection->query($wpdb->prepare("INSERT INTO stg_sharity_ngo_representation (ngo_id, subject_ref, open_slot, state)
        VALUES (71, %s, 1, 'active'), (72, %s, 1, 'active'), (73, %s, 1, 'active')",
        $subjectA, ImpactShop_Sharity_Web_Session::subject_ref_for_pseudo($fakeB), $subjectA));
    $profile = static fn (int $id, string $owner, ?array $input = null) => sharity_ngo_admin_profile_route(
        new WP_REST_Request($input ?? [], ['test-pseudo' => $owner], $id, $input === null ? 'GET' : 'POST')
    );
    $draft = [
        'introduction' => 'Árvíztűrő tükörfúrógép 100%',
        'logo_url' => 'https://example.org/logo%20civil.png',
        'cover_url' => '',
        'links' => ['https://example.org/?q=ny%C3%ADlt%20nap'],
    ];
    $GLOBALS['options']['sharity_ngo_admin_representation_enabled'] = '1';
    check($profile(71, $fakeA)->get_status() === 404, 'Draft access opened before the staging fixture IDs were configured.');
    $GLOBALS['options']['sharity_ngo_admin_preview_auth']['ngo_ids'] = [71, 72];
    check($profile(73, $fakeA)->get_status() === 404, 'An organisation outside the staging fixture list was accepted.');
    check($profile(71, '')->get_status() === 401, 'Anonymous draft access was accepted.');
    check($profile(71, $fakeA)->get_data()['version'] === 0, 'Initial draft version was not empty.');
    check($profile(71, $fakeA, ['version' => 0, 'draft' => $draft])->get_data()['version'] === 1, 'Initial draft save failed.');
    check($profile(71, $fakeA)->get_data()['draft'] === $draft, 'Saved draft did not round-trip.');
    check($profile(72, $fakeB)->get_data()['version'] === 0, 'A draft leaked to the second organisation.');
    check($profile(71, $fakeB)->get_status() === 403 && $profile(71, $fakeB, ['version' => 1, 'draft' => $draft])->get_status() === 403, 'An unrelated representative could access the draft.');
    $conflict = $profile(71, $fakeA, ['version' => 0, 'draft' => array_replace($draft, ['introduction' => 'Elavult változat'])]);
    check($conflict->get_status() === 409 && $conflict->get_data()['draft'] === $draft, 'A stale version overwrote the latest draft.');
    check($profile(71, $fakeA, ['version' => 1, 'draft' => array_replace($draft, ['logo_url' => 'http://example.org/'])])->get_status() === 400, 'A non-HTTPS URL was accepted.');
    $updated = array_replace($draft, ['introduction' => 'Támogatási cél 75%', 'links' => ['https://example.org/?q=75%25']]);
    check($profile(71, $fakeA, ['version' => 1, 'draft' => $updated])->get_data()['version'] === 2, 'A current version could not be saved.');
    check($profile(71, $fakeA)->get_data()['draft'] === $updated, 'Updated draft did not round-trip.');
    $connection->begin_transaction();
    try {
        $connection->query("UPDATE stg_sharity_ngo_representation SET state='revoked', open_slot=NULL WHERE ngo_id=71");
        $worker = proc_open([PHP_BINARY, __FILE__, '--profile-worker'], [['pipe', 'r'], ['pipe', 'w'], STDERR], $pipes);
        check(is_resource($worker), 'Concurrent draft save worker could not start.');
        fwrite($pipes[0], json_encode([
            'options' => $GLOBALS['options'], 'owner' => $fakeA, 'input' => ['version' => 2, 'draft' => $draft],
        ], JSON_THROW_ON_ERROR));
        fclose($pipes[0]);
        check(fgets($pipes[1]) === "ready\n", 'Concurrent draft save worker was not ready.');
        $read = [$pipes[1]];
        $write = $except = [];
        check(stream_select($read, $write, $except, 0, 300000) === 0, 'Draft save finished while revocation held the row.');
    } finally {
        $connection->commit();
    }
    $status = (int) stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    check(proc_close($worker) === 0 && $status === 403, 'A draft save racing with committed revocation was accepted.');
    check($profile(71, $fakeA)->get_status() === 403 && $profile(71, $fakeA, ['version' => 2, 'draft' => $draft])->get_status() === 403, 'Revoked ownership could access the draft.');
    check((int) $connection->query('SELECT version FROM stg_sharity_ngo_profile_draft WHERE ngo_id=71')->fetch_row()[0] === 2, 'Rejected access changed the draft.');
    unset($GLOBALS['options']['sharity_ngo_admin_preview_auth']);
    check($profile(72, $fakeB)->get_status() === 404, 'The draft route was exposed with staging auth disabled.');
    echo "NGO profile draft access, version and revocation OK\n";

    $a = 820235401;
    $b = 820235402;
    $slugA = 'ngo-profil-proba-a';
    $slugB = 'ngo-profil-proba-b';
    $GLOBALS['options']['sharity_ngo_admin_preview_auth'] = ['origin' => $origin, 'key' => $key, 'owners' => [$fakeA, $fakeB], 'ngo_ids' => [$a, $b]];
    $GLOBALS['options']['sharity_ngo_admin_profile_publication_ngo_ids'] = [$a, $b];
    $GLOBALS['options']['sharity_ngo_admin_profile_publication_enabled'] = '1';
    $GLOBALS['fixture_approved_slugs'] = [$slugA => [], $slugB => []];
    $GLOBALS['fixture_operator'] = 7;
    $GLOBALS['fixture_manage_options'] = true;
    check(publicationCli('publication-schema', [], ['apply' => true]) === 'A staging profilközzétételi séma ellenőrizve.'
        && publicationCli('publication-schema', [], ['apply' => true]) === 'A staging profilközzétételi séma ellenőrizve.', 'Additive publication schema is not repeatable.');
    $statement = $connection->prepare('INSERT INTO stg_sharity_ngo_catalog VALUES (?, 1, ?), (?, 1, ?)');
    $statement->execute([$a, $slugA, $b, $slugB]);
    $statement = $connection->prepare("INSERT INTO stg_sharity_ngo_representation (ngo_id, subject_ref, open_slot, state)
        VALUES (?, ?, 1, 'active'), (?, ?, 1, 'active')");
    $statement->execute([$a, $subjectA, $b, ImpactShop_Sharity_Web_Session::subject_ref_for_pseudo($fakeB)]);
    $submit = static fn (int $id, string $owner, int $version) => sharity_ngo_admin_publication_submit(
        new WP_REST_Request(['version' => $version], ['test-pseudo' => $owner], $id, 'POST')
    )->get_status();
    $direct = static fn (int $id, string $slug) => sharity_ngo_admin_public_profile_route(new WP_REST_Request(['slug' => $slug], [], $id));
    $draftA = ['introduction' => 'Teszt szöveg 100%', 'logo_url' => '', 'cover_url' => '', 'links' => ['https://example.invalid/a%20b']];
    $draftB = ['introduction' => 'Második fiktív NGO', 'logo_url' => '', 'cover_url' => '', 'links' => []];
    check($profile($a, $fakeA, ['version' => 0, 'draft' => $draftA])->get_status() === 200
        && $profile($b, $fakeB, ['version' => 0, 'draft' => $draftB])->get_status() === 200, 'Fixture drafts did not save.');
    check($submit($a, '', 1) === 401 && $submit($a, $fakeB, 1) === 403 && $submit($a, $fakeA, 2) === 409
        && $submit($a, $fakeA, 1) === 200, 'The representative submission boundary is incorrect.');
    check($direct($a, $slugA)->get_status() === 404, 'Pending approval was published.');
    $review = static function (int $id): array {
        $record = json_decode(publicationCli('review', [$id]), true, 16, JSON_THROW_ON_ERROR);
        return array_intersect_key($record, array_flip(['slug', 'version', 'representation', 'revision'])) + ['apply' => true];
    };
    $decisionA = $review($a);
    $GLOBALS['fixture_manage_options'] = false;
    check(str_contains(publicationCli('publish', [$a], $decisionA), 'jogosult'), 'A non-operator could publish.');
    $GLOBALS['fixture_manage_options'] = true;
    check(str_contains(publicationCli('publish', [$a], array_diff_key($decisionA, ['apply' => true])), '--apply'), 'Publication accepted without --apply.');
    check(publicationCli('publish', [$b], $decisionA) === 'publication_conflict', 'A decision was usable for another NGO.');
    check(json_decode(publicationCli('publish', [$a], $decisionA), true)['revision'] === 1, 'A did not publish.');
    check(publicationCli('publish', [$a], $decisionA) === 'publication_conflict', 'A reviewed decision was replayed.');

    [$server, $http] = publicationHttpServer();
    try {
        $get = static function (string $id, string $slug) use ($http): array {
            $context = stream_context_create(['http' => ['ignore_errors' => true, 'timeout' => 5]]);
            $body = file_get_contents($http . rawurlencode($id) . '?' . http_build_query(['slug' => $slug]), false, $context);
            check($body !== false, 'Local HTTP fixture returned no response.');
            preg_match('/^HTTP\/\S+ (\d{3})/', $http_response_header[0], $status);
            $headers = [];
            foreach ($http_response_header as $line) {
                if (str_contains($line, ':')) {
                    [$name, $value] = explode(':', $line, 2);
                    $headers[strtolower($name)] = trim($value);
                }
            }
            return ['status' => (int) $status[1], 'headers' => ['cache-control' => $headers['cache-control'] ?? null],
                'body' => json_decode($body, true, 16, JSON_THROW_ON_ERROR)];
        };
        $activeA = assertSyntheticPublicProfileContract($get, 'check');
        check($submit($b, $fakeB, 1) === 200, 'B could not submit.');
        $decisionB = $review($b);
        assertPublishWaitsForWrite($connection,
            "UPDATE stg_sharity_ngo_representation SET state='revoked', open_slot=NULL WHERE id = ?",
            [$decisionB['representation']], $b, $decisionB);
        check($get((string) $b, $slugB)['status'] === 404, 'A raced representation revocation published B.');
        $statement = $connection->prepare("UPDATE stg_sharity_ngo_representation SET state='active', open_slot=1 WHERE id = ?");
        $statement->execute([$decisionB['representation']]);
        assertPublishWaitsForWrite($connection, 'UPDATE stg_sharity_ngo_profile_draft SET version=version+1 WHERE ngo_id = ?', [$b], $b, $decisionB);
        check($submit($b, $fakeB, 2) === 200, 'B could not submit the latest draft.');
        check(json_decode(publicationCli('publish', [$b], $review($b)), true)['revision'] === 1, 'B did not publish.');
        $activeB = $get((string) $b, $slugB);
        check($activeB['body']['introduction'] === $draftB['introduction'] && $get((string) $a, $slugB)['status'] === 404
            && $get((string) $b, $slugA)['status'] === 404, 'Two active organisations were not isolated.');
        $catalog = $connection->prepare('UPDATE stg_sharity_ngo_catalog SET slug = ?, is_active = ? WHERE sharity_ngo_id = ?');
        $catalog->execute([$slugA, 0, $a]);
        check($get((string) $a, $slugA)['status'] === 404, 'An inactive catalogue record exposed the profile.');
        $catalog->execute(['ngo-profil-proba-moved', 1, $a]);
        $GLOBALS['fixture_approved_slugs']['ngo-profil-proba-moved'] = [];
        check($direct($a, $slugA)->get_status() === 404 && $direct($a, 'ngo-profil-proba-moved')->get_status() === 404,
            'A publication silently followed a catalogue slug change.');
        $catalog->execute([$slugA, 1, $a]);

        $newA = ['version' => 1, 'draft' => array_replace($draftA, ['logo_url' => 'https://other.invalid/private.png'])];
        check($profile($a, $fakeA, $newA)->get_status() === 200 && $submit($a, $fakeA, 2) === 200, 'A could not submit a replacement.');
        $pendingA = $review($a);
        check(publicationCli('publish', [$a], $pendingA) === 'profile_media_not_approved'
            && $get((string) $a, $slugA) === $activeA, 'Unapproved media or a pending version replaced public A.');
        $GLOBALS['fixture_hidden_slugs'] = [$slugA];
        check($direct($a, $slugA)->get_status() === 404, 'Card eligibility was bypassed.');
        unset($GLOBALS['fixture_hidden_slugs']);
        unset($GLOBALS['options']['sharity_ngo_admin_profile_publication_enabled']);
        check($direct($a, $slugA)->get_status() === 404, 'The publication switch did not close the reader.');
        $GLOBALS['options']['sharity_ngo_admin_profile_publication_ngo_ids'] = [];
        check(str_contains(publicationCli('unpublish', [$b], ['revision' => 1, 'apply' => true]), 'kijelölt'), 'Empty scope widened withdrawal access.');
        $GLOBALS['options']['sharity_ngo_admin_profile_publication_ngo_ids'] = [$a, $b];
        check(json_decode(publicationCli('unpublish', [$a], ['revision' => 1, 'apply' => true]), true)['revision'] === 2, 'Withdrawal while switched off failed.');
        $GLOBALS['options']['sharity_ngo_admin_profile_publication_enabled'] = '1';
        check(publicationCli('publish', [$a], $pendingA) === 'publication_conflict', 'Old approval resurrected withdrawn content.');
        $revokedA = $get((string) $a, $slugA);
        check($revokedA === ['status' => 404, 'headers' => ['cache-control' => 'no-store'], 'body' => ['ok' => false, 'error' => 'profile_not_found']]
            && $get((string) $b, $slugB) === $activeB, 'Withdrawal was not isolated or used a cached response.');
        check($profile($a, $fakeA)->get_data()['draft'] === $newA['draft'], 'Withdrawal mutated the private draft.');
        $connection->query('RENAME TABLE stg_sharity_ngo_profile_publication TO stg_publication_fixture_offline');
        try {
            $unavailable = $get((string) $b, $slugB);
            check($unavailable === ['status' => 503, 'headers' => ['cache-control' => 'no-store'],
                'body' => ['ok' => false, 'error' => 'publication_unavailable']], 'Source failure was not fail-closed.');
        } finally {
            $connection->query('RENAME TABLE stg_publication_fixture_offline TO stg_sharity_ngo_profile_publication');
        }
        check(json_decode(publicationCli('unpublish', [$b], ['revision' => 1, 'apply' => true]), true)['revision'] === 2,
            'B could not withdraw its own publication.');
        $revokedB = $get((string) $b, $slugB);
        check($revokedB === $revokedA, 'B did not return the same no-store withdrawal contract.');
        if (getenv('SHARITY_NGO_ADMIN_PUBLICATION_EVIDENCE') === '1') {
            echo 'PUBLIC_PROFILE_EVIDENCE ' . json_encode(compact('activeA', 'activeB', 'revokedA', 'revokedB', 'unavailable'), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n";
        }
    } finally {
        proc_terminate($server);
        proc_close($server);
    }
    echo "NGO profile publication CLI, concurrency and two-NGO loopback HTTP contract OK\n";
} finally {
    $connection->query('DROP DATABASE sharityh_ngo_stage');
    $connection->close();
}
