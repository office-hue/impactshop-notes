<?php

define('ABSPATH', __DIR__ . '/');
define('WP_CLI', true);

class WP_REST_Request
{
    public function __construct(
        private string $method,
        private array $url,
        public array $untrusted = []
    ) {
    }

    public function get_method(): string { return $this->method; }
    public function get_url_params(): array { return $this->url; }
}

class WP_REST_Response
{
    public array $headers = [];

    public function __construct(public array $body, private int $status) {}
    public function get_status(): int { return $this->status; }
    public function header(string $name, string $value): void { $this->headers[$name] = $value; }
}

class ImpactShop_Sharity_Web_Session
{
    public static mixed $session;

    public static function authenticate_request(WP_REST_Request $request): mixed
    {
        if (self::$session instanceof Throwable) {
            throw self::$session;
        }
        return self::$session;
    }
}

class WP_CLI
{
    public static array $commands = [];

    public static function add_command(string $name, callable $callback): void { self::$commands[$name] = $callback; }
    public static function error(string $message): void { throw new DomainException($message); }
    public static function success(string $message): void {}
}

function get_option(string $name): mixed { return $GLOBALS['options'][$name] ?? false; }
function add_action(string $name, callable $callback): void { $GLOBALS['hooks'][$name][] = $callback; }
function register_rest_route(string $namespace, string $path, array $route): void
{
    $GLOBALS['routes'][$namespace . $path] = $route;
}
function get_current_user_id(): int { return $GLOBALS['operator']['id']; }
function current_user_can(string $capability): bool
{
    return $capability === 'manage_options' && $GLOBALS['operator']['allowed'];
}

function sharity_ngo_admin_store_open(int $ngoId, string $subject): ?array
{
    $GLOBALS['reads'][] = [$ngoId, $subject];
    if ($GLOBALS['storeFailure']) {
        throw new RuntimeException('fixture database error');
    }
    return $GLOBALS['store'][$ngoId][$subject] ?? null;
}

function sharity_ngo_admin_store_pilot_read(int $ngoId, string $subject): ?array
{
    if (!in_array($ngoId, $GLOBALS['activePilot'], true)) {
        return null;
    }
    $row = sharity_ngo_admin_store_open($ngoId, $subject);
    $revoked = ($row['state'] ?? null) === 'revoked';
    return ($revoked ? [] : ($row ?? [])) + ['revoked' => $revoked];
}

function sharity_ngo_admin_store_request(int $ngoId, string $subject, bool $pilot = false): ?array
{
    if ($pilot && (!in_array($ngoId, $GLOBALS['activePilot'], true)
        || ($GLOBALS['store'][$ngoId][$subject]['state'] ?? null) === 'revoked')) {
        return null;
    }
    $GLOBALS['writes'][] = [$ngoId, $subject];
    if (!in_array($ngoId, [42, 43, 102, 28], true)) {
        return null;
    }
    return $GLOBALS['store'][$ngoId][$subject] ??= ['request_id' => 7, 'ngo_id' => $ngoId, 'state' => 'pending'];
}

function sharity_ngo_admin_store_decide(int $id, int $ngoId, int $operatorId, string $action): bool
{
    $GLOBALS['decisions'][] = [$id, $ngoId, $operatorId, $action];
    if ($id !== 7 || $ngoId !== 42) {
        return false;
    }
    $subject = $GLOBALS['subject'];
    $GLOBALS['store'][42][$subject]['state'] = $action === 'approve' ? 'active' : 'revoked';
    return true;
}

function sharity_ngo_admin_store_schema_apply(): bool
{
    ++$GLOBALS['schemaCalls'];
    return true;
}

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function expect_response($response, int $status, ?string $code = null): void
{
    check($response instanceof WP_REST_Response && $response->get_status() === $status, 'Unexpected HTTP status.');
    check($response->headers['Cache-Control'] === 'private, no-store', 'Missing private cache policy.');
    check($code === null || ($response->body['error'] ?? null) === $code, 'Unexpected API error.');
}

function expect_cli_error(callable $run, array $args, array $options): void
{
    try {
        $run($args, $options);
    } catch (DomainException $error) {
        return;
    }
    throw new RuntimeException('CLI accepted an invalid invocation.');
}

$options = $hooks = $routes = $store = $reads = $writes = $decisions = [];
$operator = ['id' => 30, 'allowed' => false];
$storeFailure = false;
$schemaCalls = 0;
$subject = 'hmac-sha256:' . str_repeat('a', 64);
$otherSubject = 'hmac-sha256:' . str_repeat('b', 64);
$verified = ['subject_ref' => $subject, 'owner_grant_hash' => str_repeat('c', 64)];
ImpactShop_Sharity_Web_Session::$session = $verified;

require __DIR__ . '/../wp-content/mu-plugins/sharity-ngo-admin/representation.php';
foreach ($hooks['rest_api_init'] as $hook) {
    $hook();
}

$route = $routes['sharity/v1/ngo-admin/representation/(?P<ngo_id>[1-9][0-9]*)'];
check($route['methods'] === ['GET', 'POST'], 'Wrong REST methods.');
$handler = $route['callback'];
$post = new WP_REST_Request('POST', ['ngo_id' => '42'], ['ngo_id' => 99, 'subject_ref' => $otherSubject]);
$get = new WP_REST_Request('GET', ['ngo_id' => '42']);
expect_response($handler($post), 503, 'representation_disabled');
check($writes === [], 'Disabled route performed a write.');
$key = 'sharity_ngo_admin_representation_enabled';
$activePilot = [102, 28];
$pairs = [102 => $subject, 28 => $otherSubject];
$pilot = ['phase' => 'read', 'pairs' => $pairs];
foreach (['pilot', [102, 28], ['phase' => 'request', 'pairs' => [102 => $subject]],
          ['phase' => 'read', 'pairs' => [102 => $subject, 28 => $subject]],
          ['phase' => 'request', 'pairs' => [102 => $subject, 99 => $otherSubject]],
          ['phase' => 'read', 'pairs' => [102 => $subject, 28 => 'bad']],
          ['phase' => 'request', 'pairs' => $pairs + [99 => $otherSubject]],
          ['phase' => 'invalid', 'pairs' => $pairs], $pilot + ['extra' => true]] as $invalidMode) {
    $options[$key] = $invalidMode;
    expect_response($handler($post), 503, 'representation_disabled');
}
$options[$key] = $pilot;
ImpactShop_Sharity_Web_Session::$session = new WP_REST_Response([], 401);
expect_response($handler($get), 401, 'unauthorized');
ImpactShop_Sharity_Web_Session::$session = ['subject_ref' => $subject, 'owner_grant_hash' => null];
expect_response($handler($post), 403, 'owner_proof_required');
ImpactShop_Sharity_Web_Session::$session = $verified;
expect_response(sharity_ngo_admin_require_representation($get, 102), 503, 'representation_disabled');
foreach (['read', 'request'] as $phase) {
    $options[$key]['phase'] = $phase;
    foreach ($pairs as $ngo => $ref) {
        ImpactShop_Sharity_Web_Session::$session = ['subject_ref' => $ref] + $verified;
        $before = [count($reads), count($writes)];
        foreach (['GET', 'POST'] as $method) {
            foreach ([$ngo === 102 ? 28 : 102, 99] as $wrong) {
                expect_response($handler(new WP_REST_Request($method, ['ngo_id' => $wrong])), 404, 'ngo_unavailable');
            }
        }
        check([count($reads), count($writes)] === $before, 'Wrong pair reached the representation store.');
        $read = new WP_REST_Request('GET', ['ngo_id' => $ngo]);
        $request = new WP_REST_Request('POST', ['ngo_id' => $ngo], ['subject_ref' => $otherSubject]);
        $storeFailure = true;
        expect_response($handler($read), 503, 'representation_unavailable');
        $storeFailure = false;
        $result = $handler($read);
        expect_response($result, 200);
        check($result->body['state'] === 'none' && $result->body['can_request'] === ($phase === 'request'), 'Wrong pilot visibility.');
        if ($phase === 'read') {
            expect_response($handler($request), 403, 'read_only');
            check($writes === [], 'Read phase performed a write.');
            continue;
        }
        $receipt = $handler($request);
        expect_response($receipt, 200);
        check($receipt->body['state'] === 'pending' && $receipt->body['ngo_id'] === $ngo, 'Incorrect pilot receipt.');
        check($handler($request)->body === $receipt->body, 'Pilot replay changed the receipt.');
        check($handler($read)->body === $receipt->body + ['can_request' => false], 'Pilot status differs from receipt.');
        check(end($writes) === [$ngo, $ref], 'Pilot trust boundary crossed.');
    }
}
ImpactShop_Sharity_Web_Session::$session = ['subject_ref' => 'hmac-sha256:' . str_repeat('d', 64)] + $verified;
foreach (['GET', 'POST'] as $method) {
    expect_response($handler(new WP_REST_Request($method, ['ngo_id' => 102])), 404, 'ngo_unavailable');
}
ImpactShop_Sharity_Web_Session::$session = $verified;
$store[102][$subject]['state'] = 'revoked';
check($handler(new WP_REST_Request('GET', ['ngo_id' => 102]))->body['can_request'] === false, 'Revoked pilot can reapply.');
expect_response($handler(new WP_REST_Request('POST', ['ngo_id' => 102])), 404, 'ngo_unavailable');
$activePilot = [28];
foreach (['GET', 'POST'] as $method) {
    expect_response($handler(new WP_REST_Request($method, ['ngo_id' => 102])), 404, 'ngo_unavailable');
}
check(count($writes) === 4, 'Denied pilot request performed a write.');
$store = $reads = $writes = [];
$options['sharity_ngo_admin_representation_enabled'] = '1';
ImpactShop_Sharity_Web_Session::$session = new WP_REST_Response(['private' => 'not forwarded'], 401);
expect_response($handler($post), 401, 'unauthorized');
ImpactShop_Sharity_Web_Session::$session = new RuntimeException('private upstream details');
expect_response($handler($post), 503, 'representation_unavailable');
ImpactShop_Sharity_Web_Session::$session = ['subject_ref' => $subject, 'owner_grant_hash' => null];
expect_response($handler($post), 403, 'owner_proof_required');
ImpactShop_Sharity_Web_Session::$session = ['subject_ref' => 'invalid', 'owner_grant_hash' => str_repeat('c', 64)];
expect_response($handler($post), 503, 'representation_unavailable');
check($writes === [] && $reads === [], 'Invalid session accessed the representation store.');

ImpactShop_Sharity_Web_Session::$session = $verified;
expect_response($handler(new WP_REST_Request('POST', ['ngo_id' => str_repeat('9', 24)])), 400, 'invalid_ngo');
expect_response($handler(new WP_REST_Request('POST', ['ngo_id' => '99'])), 404, 'ngo_unavailable');
$response = $handler($post);
expect_response($response, 200);
check($response->body === ['ok' => true, 'ngo_id' => 42, 'request_id' => 7, 'state' => 'pending'], 'Unexpected request receipt.');
check(end($writes) === [42, $subject], 'Caller-provided subject or NGO crossed the authority boundary.');
check($handler($post)->body === $response->body, 'Duplicate request did not return the existing receipt.');
expect_response(sharity_ngo_admin_require_representation($get, 42), 403, 'representation_required');

$approve = WP_CLI::$commands['sharity ngo-admin representation-approve'];
$revoke = WP_CLI::$commands['sharity ngo-admin representation-revoke'];
$schema = WP_CLI::$commands['sharity ngo-admin representation-schema'];
expect_cli_error($approve, ['7'], ['ngo' => '42', 'apply' => true]);
$operator['allowed'] = true;
expect_cli_error($approve, ['7'], []);
expect_cli_error($approve, ['7'], ['ngo' => '99', 'apply' => true]);
expect_cli_error($schema, [], []);
check($schemaCalls === 0, 'Schema applied without explicit approval.');
$schema([], ['apply' => true]);
check($schemaCalls === 1, 'Schema entry did not call the store.');
$approve(['7'], ['ngo' => '42', 'apply' => true]);
check(end($decisions) === [7, 42, 30, 'approve'], 'Wrong CLI actor or request ID.');
check(sharity_ngo_admin_require_representation($get, 42) === true, 'Active representative was denied.');
expect_response(sharity_ngo_admin_require_representation($get, 99), 403, 'representation_required');

ImpactShop_Sharity_Web_Session::$session = ['subject_ref' => $otherSubject] + $verified;
expect_response(sharity_ngo_admin_require_representation($get, 42), 403, 'representation_required');
check($handler($get)->body === ['ok' => true, 'ngo_id' => 42, 'request_id' => null, 'state' => 'none'], 'Another subject saw the request.');
ImpactShop_Sharity_Web_Session::$session = $verified;

$options = [];
$revoke(['7'], ['ngo' => '42', 'apply' => true]);
check(end($decisions) === [7, 42, 30, 'revoke'], 'Revocation was not available while off.');
$options['sharity_ngo_admin_representation_enabled'] = '1';
expect_response(sharity_ngo_admin_require_representation($get, 42), 403, 'representation_required');

$storeFailure = true;
expect_response($handler($get), 503, 'representation_unavailable');
expect_response(sharity_ngo_admin_require_representation($get, 42), 503, 'representation_unavailable');

echo "NGO representation entry points OK\n";
