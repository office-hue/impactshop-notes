<?php

$port = filter_var(getenv('SHARITY_NGO_ADMIN_TEST_PORT'), FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1024, 'max_range' => 65535],
]);
if ($port === false || $port === 3306) {
    fwrite(STDERR, "An isolated loopback MySQL/MariaDB fixture port is required.\n");
    exit(2);
}

define('ABSPATH', dirname(__DIR__) . '/');
$isolatedPreview = ($argv[1] ?? '') === '--isolated-preview';
if ($isolatedPreview) {
    define('DB_NAME', 'sharityh_ngo_preview');
    $_SERVER['HTTP_HOST'] = 'ngo-preview.sharity.hu';
}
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
    public function __construct(private string $method, private array $params, private array $headers, private string $body, private string $route = '') {}
    public function get_method(): string { return $this->method; }
    public function get_route(): string { return $this->route; }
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
        return $wpdb->dbh->execute_query("SELECT grant_hash FROM fixture_grants WHERE grant_hash = ? AND pseudo = ?
            AND state = 'active' AND revoked_at IS NULL AND expires_at > UTC_TIMESTAMP() FOR UPDATE",
            [$grant, $pseudoId])->num_rows === 1;
    }
}

$options = [];
$actions = [];
$routes = [];
$filters = [];
function get_option(string $key, mixed $default = false): mixed { return $GLOBALS['options'][$key] ?? $default; }
function wp_get_environment_type(): string { return 'staging'; }
function is_ssl(): bool { return true; }
function add_action(string $name, callable $action): void { $GLOBALS['actions'][$name][] = $action; }
function add_filter(string $name, callable $filter): void { $GLOBALS['filters'][$name][] = $filter; }
function register_rest_route(string $namespace, string $route, array $handlers): void { $GLOBALS['routes'][$route] = $handlers; }
function impactshop_identity_owner_grant_table(): string { return 'fixture_grants'; }
function impactshop_identity_grant_storage_ready(): bool
{
    if (isset($GLOBALS['before_delivery_transaction'])) {
        ($GLOBALS['before_delivery_transaction'])();
    }
    return true;
}
function save_fixture_option(string $name, mixed $value): void
{
    $GLOBALS['options'][$name] = $value;
    $serialized = is_array($value) ? serialize($value) : $value;
    $GLOBALS['wpdb']->dbh->execute_query('REPLACE INTO fixture_options VALUES (?, ?)', [$name, $serialized]);
}
function get_current_user_id(): int { return $GLOBALS['operator'] ?? 0; }
function current_user_can(string $capability): bool { return $capability === 'sharity_ngo_advice_decide' && ($GLOBALS['has_advice_cap'] ?? false); }
function wp_get_session_token(): string { return $GLOBALS['operator_session'] ?? ''; }
function apply_filters(string $filter, mixed $default, mixed ...$unused): mixed
{
    return $filter === 'sharity_ngo_advice_recent_auth' ? ($GLOBALS['auth_proof'] ?? $default) : $default;
}
function wp_verify_nonce(string $nonce, string $action): bool
{
    return hash_equals(hash('sha256', wp_get_session_token() . $action), $nonce);
}

function decision_token(string $caseId, array $review, string $decision, string $stamp = ''): string
{
    return hash('sha256', wp_get_session_token()
        . sharity_ngo_admin_advice_decision_nonce($caseId, $review['revision'], $review['digest'], $decision, $stamp));
}

function call_mini(string $method, int $ngo, string $id, string $body = '', int $skew = 0, ?string $signedBody = null, ?string $key = null, string $audience = 'fixture-site'): WP_REST_Response
{
    $suffix = $method === 'GET' ? '/decision' : '/publish';
    $path = '/ngo-admin/advice-mini/' . $ngo . '/' . $id . $suffix;
    $route = '/sharity/v1' . $path;
    $time = (string) (time() + $skew);
    $message = implode("\n", ['ngo-advice-mini-v1', $audience, $method, $route, $time, hash('sha256', $signedBody ?? $body)]);
    $signature = hash_hmac('sha256', $message, $key ?? (defined('SHARITY_NGO_ADVICE_MINI_KEY') ? SHARITY_NGO_ADVICE_MINI_KEY : ''));
    foreach ($GLOBALS['routes'] as $pattern => $handlers) {
        if (preg_match('~^' . $pattern . '$~D', $path, $params) === 1 && $handlers[0]['methods'] === $method) {
            return $handlers[0]['callback'](new WP_REST_Request($method, $params, [
                'x-sharity-advice-time' => $time, 'x-sharity-advice-signature' => $signature,
            ], $body, $route));
        }
    }
    throw new RuntimeException('Mini route not registered.');
}

require ABSPATH . 'wp-content/mu-plugins/sharity-ngo-admin.php';
if ($isolatedPreview) {
    require ABSPATH . 'wp-content/mu-plugins/sharity-ngo-admin-preview.php';
}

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
$schema = $isolatedPreview ? DB_NAME : 'ngo_advice_test_' . bin2hex(random_bytes(6));
$db->query("CREATE DATABASE {$schema}");
try {
    $db->select_db($schema);
    $prefix = $isolatedPreview ? 'ngoprv_' : 'fixture_';
    $wpdb = (object) ['dbh' => $db, 'prefix' => $prefix, 'options' => 'fixture_options'];
    $db->query("CREATE TABLE {$prefix}sharity_ngo_catalog (sharity_ngo_id bigint unsigned PRIMARY KEY, is_active tinyint NOT NULL) ENGINE=InnoDB");
    $db->query("CREATE TABLE {$prefix}sharity_ngo_representation (
        id bigint unsigned PRIMARY KEY, ngo_id bigint unsigned NOT NULL, subject_ref char(76) NOT NULL,
        state varchar(8) NOT NULL, open_slot tinyint NULL
    ) ENGINE=InnoDB");
    $db->query("CREATE TABLE fixture_grants (grant_hash char(64) PRIMARY KEY, pseudo varchar(32) NOT NULL,
        state varchar(10) NOT NULL, revoked_at datetime NULL, expires_at datetime NOT NULL) ENGINE=InnoDB");
    $db->query("CREATE TABLE fixture_options (option_name varchar(191) PRIMARY KEY, option_value longtext NOT NULL) ENGINE=InnoDB");
    $db->query("INSERT INTO {$prefix}sharity_ngo_catalog VALUES (42,1),(99,1)");
    foreach (['a' => [42, 101], 'b' => [99, 202]] as $actor => [$ngo, $representation]) {
        $subject = 'hmac-sha256:' . str_repeat($actor, 64);
        $grant = str_repeat($actor, 64);
        $pseudo = $isolatedPreview ? 'preview000' . $actor : $actor;
        $db->execute_query("INSERT INTO {$prefix}sharity_ngo_representation VALUES (?, ?, ?, 'active', 1)", [$representation, $ngo, $subject]);
        $db->execute_query("INSERT INTO fixture_grants VALUES (?, ?, 'active', NULL, UTC_TIMESTAMP() + INTERVAL 1 DAY)", [$grant, $pseudo]);
        ImpactShop_Sharity_Web_Session::$sessions[$actor] = ['pseudo_id' => $pseudo, 'subject_ref' => $subject, 'owner_grant_hash' => $grant];
    }
    foreach ($actions['rest_api_init'] as $register) {
        $register();
    }
    sharity_ngo_admin_advice_schema_apply();
    sharity_ngo_admin_advice_schema_apply();
    if ($isolatedPreview) {
        $options['home'] = $options['siteurl'] = 'https://ngo-preview.sharity.hu';
        $options['sharity_ngo_admin_preview_auth'] = [
            'origin' => 'https://ngo-fixture.vercel.app', 'key' => str_repeat('k', 43),
            'owners' => ['preview000a', 'preview000b'],
        ];
        $options['sharity_ngo_admin_representation_enabled'] = 'pilot';
        $pairs = [[42, 101], [99, 202]];
        $options['sharity_ngo_admin_advice'] = ['mode' => 'intake', 'participants' => $pairs];
        expect_status(call_advice('POST', '/42/cases', 'a', '', ['idempotency-key' => 'synthetic-key-0001']), 404, 'Intake cannot open on Preview');
        $options['sharity_ngo_admin_advice']['mode'] = 'synthetic_read_only';

        $cases = sharity_ngo_admin_advice_tables()['cases'];
        $aId = str_repeat('a', 32);
        $bId = str_repeat('b', 32);
        foreach ([$aId => [42, 101, 'a'], $bId => [99, 202, 'b']] as $id => [$ngo, $representation, $actor]) {
            $db->execute_query("INSERT INTO {$cases} (id, ngo_id, representation_id, grant_hash, request_key, created_at)
                VALUES (?, ?, ?, ?, ?, UTC_TIMESTAMP())", [$id, $ngo, $representation, str_repeat($actor, 64), hash('sha256', $id)]);
        }
        $snapshot = static fn(): array => $db->query("SELECT * FROM {$cases} ORDER BY id")->fetch_all(MYSQLI_ASSOC);
        $before = $snapshot();
        foreach (['a' => [42, $aId, 99, $bId], 'b' => [99, $bId, 42, $aId]] as $actor => [$ngo, $own, $otherNgo, $other]) {
            $ownPath = "/{$ngo}/cases/{$own}";
            $scope = expect_status(call_advice('GET', '', $actor), 200, 'Own Preview scope');
            check($scope->data['mode'] === 'synthetic_read_only' && $scope->data['can_write'] === false, 'Preview scope is writable');
            $list = expect_status(call_advice('GET', "/{$ngo}/cases", $actor), 200, 'Own list');
            check(array_column($list->data['cases'], 'case_id') === [$own], 'Foreign case leaked into list');
            check(expect_status(call_advice('GET', $ownPath, $actor), 200, 'Own detail')->data['case_id'] === $own, 'Wrong Preview detail');
            expect_status(call_advice('GET', "/{$otherNgo}/cases/{$other}", $actor), 404, 'Foreign NGO detail');
            expect_status(call_advice('GET', "/{$ngo}/cases/{$other}", $actor), 404, 'Foreign case under own NGO');
            foreach ([['POST', "/{$ngo}/cases"], ['POST', $ownPath . '/submit'], ['POST', $ownPath . '/files/1'], ['GET', $ownPath . '/files/1']] as [$method, $path]) {
                expect_status(call_advice($method, $path, $actor), 404, 'Preview business or attachment route');
            }
        }
        expect_status(call_advice('GET', '', 'missing'), 401, 'Anonymous Preview');
        $db->query("UPDATE fixture_grants SET state = 'revoked' WHERE pseudo = 'preview000b'");
        expect_status(call_advice('GET', "/99/cases/{$bId}", 'b'), 403, 'Revoked Preview owner');
        check($snapshot() === $before, 'Preview request wrote to case storage');
        echo "NGO advice synthetic read-only MySQL OK (two owners, own and cross scope, no case writes)\n";
        return;
    }
    expect_status(call_advice('GET', '', 'a'), 404, 'Off by default');
    save_fixture_option('sharity_ngo_admin_representation_enabled', 'pilot');
    save_fixture_option('sharity_ngo_admin_advice', ['mode' => 'synthetic_read_only', 'participants' => [[42, 101], [99, 202]]]);
    expect_status(call_advice('GET', '', 'a'), 404, 'Reserved mode remains closed');
    save_fixture_option('sharity_ngo_admin_advice', ['mode' => 'intake', 'participants' => [[42, 101], [99, 202]]]);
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

    sharity_ngo_admin_advice_delivery_schema_apply();
    sharity_ngo_admin_advice_delivery_schema_apply();
    save_fixture_option('sharity_ngo_admin_advice_operator', '17');
    $operator = 17;
    $has_advice_cap = true;
    $operator_session = 'synthetic-operator-session';
    $auth_proof = ['user_id' => 17, 'strong' => true, 'session_hash' => hash('sha256', $operator_session), 'auth_time' => time()];
    $contacts = [
        101 => ['email' => 'ngo-a@example.org', 'version' => 1, 'verified_by' => 17, 'verified_at' => time()],
        202 => ['email' => 'ngo-b@example.org', 'version' => 1, 'verified_by' => 17, 'verified_at' => time()],
    ];
    $db->execute_query("INSERT INTO fixture_options VALUES ('sharity_ngo_admin_advice_contacts', ?)", [serialize($contacts)]);
    $draft = ['answer' => 'Első, belső választervezet', 'sources' => [['title' => 'Fiktív forrás', 'url' => 'https://example.org/a']],
        'recommendation' => ['decision' => 'revise', 'reason' => 'Belső JARVIS megjegyzés']];
    check(sharity_ngo_admin_advice_record_review($aId, 0, $draft)['status'] === 'disabled', 'Review enabled by default.');
    save_fixture_option('sharity_ngo_admin_advice_review_enabled', '1');
    $invalid = array_replace($draft, ['sources' => [['title' => 'Forrás', 'url' => 'https://127.0.0.1/']]]);
    check(sharity_ngo_admin_advice_record_review($aId, 0, $invalid)['status'] === 'invalid', 'Invalid source accepted.');
    $first = sharity_ngo_admin_advice_record_review($aId, 0, $draft);
    check($first['status'] === 'recorded' && $first === sharity_ngo_admin_advice_record_review($aId, 0, $draft), 'Duplicate review version.');
    $decide = static fn(string $id, array $version, string $decision, string $stamp = '') => sharity_ngo_admin_advice_decide(
        $id, $version['revision'], $version['digest'], $decision, decision_token($id, $version, $decision, $stamp), $stamp
    );
    $operator = 18;
    check($decide($aId, $first, 'approve') === 'forbidden', 'Different operator accepted.');
    $operator = 17;
    $has_advice_cap = false;
    check($decide($aId, $first, 'approve') === 'forbidden', 'Operator without capability accepted.');
    $has_advice_cap = true;
    $auth_proof['auth_time'] = time() - 301;
    check($decide($aId, $first, 'approve') === 'forbidden', 'Stale strong authentication accepted.');
    $auth_proof['auth_time'] = time();
    $operator_session = 'another-synthetic-session';
    check($decide($aId, $first, 'approve') === 'forbidden', 'Proof from another session accepted.');
    $operator_session = 'synthetic-operator-session';
    check(sharity_ngo_admin_advice_decide($aId, 1, $first['digest'], 'approve', decision_token($aId, $first, 'revise')) === 'forbidden',
        'Nonce for another action accepted.');
    $before_delivery_transaction = static function () use (&$auth_proof): void {
        $auth_proof['auth_time'] = time() - 301;
    };
    check($decide($aId, $first, 'approve') === 'forbidden', 'Authentication expired before writing decision.');
    unset($before_delivery_transaction);
    $auth_proof['auth_time'] = time();
    $before_delivery_transaction = static function () use ($db): void {
        $db->query("UPDATE fixture_options SET option_value = '18' WHERE option_name = 'sharity_ngo_admin_advice_operator'");
    };
    check($decide($aId, $first, 'approve') === 'forbidden', 'Replaced operator still authorized by cached option.');
    unset($before_delivery_transaction);
    save_fixture_option('sharity_ngo_admin_advice_operator', '17');
    check($decide($aId, $first, 'revise') === 'rework', 'First answer could not be returned.');
    check(sharity_ngo_admin_advice_publish($aId, 1, $first['digest'])['status'] === 'conflict', 'Returned answer was released.');
    check(!isset(expect_status(call_advice('GET', $aPath, 'a'), 200, 'Returned case')->data['answer']), 'Returned answer exposed.');

    $approved = array_replace($draft, ['answer' => 'Jóváhagyott A-válasz', 'recommendation' => ['decision' => 'accept', 'reason' => 'Belső elfogadási javaslat']]);
    $second = sharity_ngo_admin_advice_record_review($aId, 1, $approved);
    check($second['revision'] === 2 && $decide($aId, $first, 'approve') === 'conflict', 'Stale revision accepted.');
    check($decide($aId, $second, 'approve') === 'approved' && $decide($aId, $second, 'approve') === 'conflict', 'Approval replay changed state.');
    check(sharity_ngo_admin_advice_decision_readback($aId) === ['status' => 'approved', 'revision' => 2, 'digest' => $second['digest']],
        'Persisted approval readback was wrong or included private material.');
    check(!isset(expect_status(call_advice('GET', $aPath, 'a'), 200, 'Approved before delivery')->data['answer']), 'Approval exposed an undelivered answer.');
    check(sharity_ngo_admin_advice_publish($aId, 2, $first['digest'])['status'] === 'conflict', 'Wrong digest published.');
    expect_status(call_mini('GET', 42, $aId), 404, 'Mini disabled without key');
    define('SHARITY_NGO_ADVICE_MINI_KEY', str_repeat('a', 64));
    define('SHARITY_NGO_ADVICE_MINI_SITE', 'fixture-site');
    expect_status(call_mini('GET', 42, $aId, audience: 'another-site'), 401, 'Foreign site signature');
    $aPayload = json_encode(['revision' => 2, 'digest' => $second['digest']], JSON_THROW_ON_ERROR);
    expect_status(call_mini('GET', 42, $aId, key: str_repeat('b', 64)), 401, 'Foreign service key');
    expect_status(call_mini('GET', 42, $aId, skew: -61), 401, 'Stale service authorization');
    expect_status(call_mini('POST', 42, $aId, $aPayload, signedBody: '{}'), 401, 'Payload changed after signing');
    expect_status(call_mini('GET', 99, $aId), 404, 'Cross-NGO Mini readback');
    expect_status(call_mini('POST', 99, $aId, $aPayload), 404, 'Cross-NGO Mini publish');
    $readback = expect_status(call_mini('GET', 42, $aId), 200, 'A fresh decision readback');
    check($readback->data === ['status' => 'approved', 'revision' => 2, 'digest' => $second['digest']]
        && str_contains($readback->headers['Cache-Control'], 'no-store'), 'Readback leaked content or was cacheable.');
    $db->execute_query('UPDATE fixture_sharity_ngo_advice_reviews SET decided_at = UTC_TIMESTAMP() - INTERVAL 6 MINUTE WHERE case_id=? AND revision=2', [$aId]);
    $expired = expect_status(call_mini('POST', 42, $aId, $aPayload), 409, 'Approval expired after readback');
    check($expired->data === ['status' => 'expired'], 'Expired approval unexpectedly delivered.');
    check(expect_status(call_mini('GET', 42, $aId), 409, 'Approval expired in readback')->data
        === ['status' => 'expired', 'revision' => 2, 'digest' => $second['digest']], 'Expired decision lost its version.');
    $oldStamp = $db->execute_query('SELECT decided_at FROM fixture_sharity_ngo_advice_reviews WHERE case_id=? AND revision=2', [$aId])->fetch_row()[0];
    $auth_proof['auth_time'] = time() - 301;
    check($decide($aId, $second, 'renew', $oldStamp) === 'forbidden', 'Renewal without fresh authentication.');
    $auth_proof['auth_time'] = time();
    check($decide($aId, $second, 'approve') === 'conflict'
        && $decide($aId, $second, 'renew', '2000-01-01 00:00:00') === 'conflict', 'An obsolete form renewed approval.');
    check($decide($aId, $second, 'renew', $oldStamp) === 'approved'
        && $decide($aId, $second, 'renew', $oldStamp) === 'conflict', 'Renewal did not bind the previous approval.');
    expect_status(call_mini('POST', 42, $aId, json_encode(['revision' => 1, 'digest' => $first['digest']])), 409, 'Old version after approval renewal');
    expect_status(call_mini('POST', 42, $aId, $aPayload), 200, 'A approved version delivered via the Mini');
    check(sharity_ngo_admin_advice_publish($aId, 2, $second['digest'])['status'] === 'delivered', 'Release readback was not idempotent.');
    $answer = expect_status(call_advice('GET', $aPath, 'a'), 200, 'A delivered answer')->data['answer'];
    check($answer['text'] === $approved['answer'] && $answer['sources'] === $approved['sources']
        && !array_key_exists('recommendation', $answer), 'Wrong answer or private recommendation exposed.');
    expect_status(call_advice('GET', '/99/cases/' . $aId, 'b'), 404, 'B cannot see A delivered answer');

    $sent = [];
    $transport = static function (...$mail) use (&$sent): bool {
        $sent[] = $mail;
        throw new RuntimeException('Fiktív levélkapcsolat megszakadt a feladásnál.');
    };
    check(sharity_ngo_admin_advice_send_notice($aId, $transport) === 'disabled', 'Mail enabled by default.');
    save_fixture_option('sharity_ngo_admin_advice_mail_enabled', '1');
    check(sharity_ngo_admin_advice_send_notice($aId, $transport) === 'ambiguous'
        && sharity_ngo_admin_advice_send_notice($aId, $transport) === 'ambiguous' && count($sent) === 1, 'Transport ambiguity caused repeat.');
    check($sent[0][0] === 'ngo-a@example.org' && !str_contains($sent[0][2], $approved['answer'])
        && !str_contains($sent[0][2], $aId), 'Notice leaked the answer or case identifier.');
    check(expect_status(call_advice('GET', $aPath, 'a'), 200, 'A answer remains after mail ambiguity')->data['answer'] === $answer, 'Mail reset portal delivery.');

    $otherKey = ['idempotency-key' => 'synthetic-key-0002'];
    $bDelivered = expect_status(call_advice('POST', '/99/cases', 'b', '', $otherKey), 201, 'B second case')->data['case_id'];
    expect_status(call_advice('POST', '/99/cases/' . $bDelivered . '/submit', 'b',
        json_encode(['category' => 'marketing', 'question' => 'Fiktív B ügy', 'attachments' => []])), 200, 'Submit B');
    $bReview = sharity_ngo_admin_advice_record_review($bDelivered, 0, array_replace($approved, ['answer' => 'B jóváhagyott válasz']));
    $bPayload = json_encode(['revision' => 1, 'digest' => $bReview['digest']], JSON_THROW_ON_ERROR);
    expect_status(call_mini('POST', 99, $bDelivered, $bPayload), 409, 'Pending B answer not delivered');
    check($decide($bDelivered, $bReview, 'approve') === 'approved', 'B answer not approved.');
    save_fixture_option('sharity_ngo_admin_advice_operator', '18');
    expect_status(call_mini('POST', 99, $bDelivered, $bPayload), 409, 'Previous operator approval rejected');
    save_fixture_option('sharity_ngo_admin_advice_operator', '17');
    expect_status(call_mini('POST', 99, $bDelivered, $bPayload), 200, 'B approved version delivered via the Mini');
    $transactions = 0;
    $before_delivery_transaction = static function () use (&$transactions, &$contacts): void {
        if (++$transactions === 2) {
            $contacts[202]['email'] = 'ngo-b-new@example.org';
            $contacts[202]['version']++;
            save_fixture_option('sharity_ngo_admin_advice_contacts', $contacts);
        }
    };
    check(sharity_ngo_admin_advice_send_notice($bDelivered, $transport) === 'suppressed' && count($sent) === 1, 'Changed contact still received a notice.');
    unset($before_delivery_transaction);
    check($transactions === 2, 'The fixture did not reach the post-claim verification.');
    $outboxCount = $db->query('SELECT COUNT(*) FROM fixture_sharity_ngo_advice_outbox')->fetch_row()[0];
    check((int) $outboxCount === 2, 'Multiple delivery intents for a single answer.');

    $db->query("UPDATE fixture_sharity_ngo_representation SET state='revoked', open_slot=NULL WHERE id=101");
    expect_status(call_advice('GET', $filePath, 'a'), 404, 'Revoked representative');
    $db->execute_query("INSERT INTO fixture_sharity_ngo_representation VALUES (303,42,?,'active',1)",
        [ImpactShop_Sharity_Web_Session::$sessions['a']['subject_ref']]);
    save_fixture_option('sharity_ngo_admin_advice', ['mode' => 'intake', 'participants' => [[42, 303], [99, 202]]]);
    expect_status(call_advice('GET', $filePath, 'a'), 404, 'Regrant cannot bring back old file');
    expect_status(call_advice('GET', $bPath, 'b'), 200, 'B unaffected by A revocation');
    $db->query("UPDATE fixture_grants SET state='revoked', revoked_at=UTC_TIMESTAMP() WHERE pseudo='b'");
    expect_status(call_advice('GET', $bPath, 'b'), 403, 'Owner grant revoked');
    check(sharity_ngo_admin_advice_send_notice($bDelivered, $transport) === 'not_found' && count($sent) === 1, 'Revoked owner reached transport.');
    $db->query("UPDATE fixture_grants SET state='active', revoked_at=NULL WHERE pseudo='b'");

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
    echo "NGO advice MySQL intake, review and delivery OK (two NGOs, exact revisions, revocation and no mail replay)\n";
} finally {
    $db->query("DROP DATABASE {$schema}");
    foreach (glob($root . '/*') as $file) {
        unlink($file);
    }
    rmdir($root);
}
