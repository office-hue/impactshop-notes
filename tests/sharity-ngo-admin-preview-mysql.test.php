<?php

$port = filter_var(getenv('SHARITY_NGO_ADMIN_TEST_PORT'), FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1024, 'max_range' => 65535],
]);
if ($port === false || $port === 3306) {
    fwrite(STDERR, "An isolated loopback MySQL/MariaDB fixture port is required.\n");
    exit(2);
}

define('ABSPATH', __DIR__ . '/');
define('DB_NAME', 'sharityh_ngo_stage');

class WP_REST_Request
{
    public function __construct(private array $data = [], private array $headers = [], private int $ngo = 0, private string $method = 'GET') {}
    public function get_query_params(): array { return $this->data; }
    public function get_body_params(): array { return $this->data; }
    public function get_json_params(): array { return $this->data; }
    public function get_header(string $name): string { return $this->headers[$name] ?? ''; }
    public function get_url_params(): array { return ['ngo_id' => $this->ngo]; }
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
            'subject_ref' => self::subject_ref_for_pseudo($pseudo), 'owner_grant_hash' => hash('sha256', $pseudo),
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

function get_option(string $name, mixed $default = null): mixed { return $GLOBALS['options'][$name] ?? $default; }
function add_action(...$ignored): void {}
function add_filter(...$ignored): void {}
function esc_attr(string $value): string { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }
function impactshop_identity_owner_grant_table(): string { return 'stg_grants'; }
function impactshop_identity_owner_current_valid_grant_hash(): ?string { return $GLOBALS['fixture_grant'] ?? null; }

require __DIR__ . '/../wp-content/mu-plugins/sharity-ngo-admin-preview.php';
require __DIR__ . '/../wp-content/mu-plugins/sharity-ngo-admin.php';

function check(bool $valid, string $label): void
{
    if (!$valid) {
        throw new RuntimeException($label);
    }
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
    $connection->query('CREATE TABLE stg_sharity_ngo_catalog (sharity_ngo_id BIGINT UNSIGNED PRIMARY KEY, is_active TINYINT NOT NULL) ENGINE=InnoDB');
    $connection->query('CREATE TABLE stg_sharity_ngo_representation (
        ngo_id BIGINT UNSIGNED NOT NULL, subject_ref CHAR(76) NOT NULL, open_slot TINYINT NULL, state VARCHAR(8) NOT NULL,
        UNIQUE KEY open_pair (ngo_id, subject_ref, open_slot)
    ) ENGINE=InnoDB');
    $connection->query('CREATE TABLE stg_sharity_ngo_profile_draft (
        ngo_id BIGINT UNSIGNED PRIMARY KEY, version BIGINT UNSIGNED NOT NULL, payload TEXT NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $connection->query('INSERT INTO stg_sharity_ngo_catalog VALUES (71, 1), (72, 1), (73, 1)');
    $subjectA = ImpactShop_Sharity_Web_Session::subject_ref_for_pseudo($fakeA);
    $connection->query($wpdb->prepare("INSERT INTO stg_sharity_ngo_representation VALUES (71, %s, 1, 'active'), (72, %s, 1, 'active'), (73, %s, 1, 'active')",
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
} finally {
    $connection->query('DROP DATABASE sharityh_ngo_stage');
    $connection->close();
}
