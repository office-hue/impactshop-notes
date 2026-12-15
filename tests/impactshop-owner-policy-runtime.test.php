<?php

declare(strict_types=1);

define('ABSPATH', __DIR__ . '/');

$test_options = [];
$test_option_writes = 0;
$test_fail_option_write = false;
$debug_enabled = false;

class WP_REST_Request
{
    public function get_json_params(): array { return []; }
}
class WP_REST_Response
{
    public function header(string $name, string $value): void {}
}

function add_filter(...$args): void {}
function add_action(...$args): void {}
function current_user_can(string $capability): bool { return false; }
function get_option(string $key, $default = false) { global $test_options; return $test_options[$key] ?? $default; }
function update_option(string $key, $value, bool $autoload = false): bool
{
    global $test_options, $test_option_writes, $test_fail_option_write;
    ++$test_option_writes;
    if ($test_fail_option_write || (string) get_option($key) === (string) $value) {
        return false;
    }
    $test_options[$key] = $value;
    return true;
}
function impactshop_ads_watch_debug_enabled(): bool { global $debug_enabled; return $debug_enabled; }

require dirname(__DIR__) . '/wp-content/mu-plugins/000-impactshop-owner-policy.php';

function test_assert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

final class ImpactshopPolicyTestServer
{
    private array $routes;

    public function __construct(array $routes)
    {
        $this->routes = $routes;
    }

    public function get_routes(): array
    {
        return $this->routes;
    }
}

function build_routes(bool $include_debug): array
{
    $routes = [];
    foreach (impactshop_owner_policy_registry() as $pattern => $entry) {
        [$method, $route] = explode(' ', $pattern, 2);
        if (!$include_debug && $pattern === 'GET /impact/v1/ads-watch/debug-rotation') {
            continue;
        }
        $routes[$route][] = [
            // WordPress normalizes registered methods to an associative map
            // when exposing routes through get_routes().
            'methods' => [$method => true],
            'callback' => $entry['callback'],
        ];
    }
    return $routes;
}

test_assert(impactshop_owner_policy_registered_method(['POST' => true], 'POST') === true, 'associative method map must register exact method');
test_assert(impactshop_owner_policy_registered_method(['GET' => true, 'POST' => true], 'POST') === true, 'valid multi-method map must register exact method');
test_assert(impactshop_owner_policy_registered_method(['GET' => true, 'POST' => true], 'DELETE') === false, 'valid map must reject absent method');
test_assert(impactshop_owner_policy_registered_method([], 'POST') === false, 'empty method map must not register method');
test_assert(impactshop_owner_policy_registered_method(['POST' => false], 'POST') === false, 'false associative method value must not register method');
test_assert(impactshop_owner_policy_registered_method(['POST' => 1], 'POST') === false, 'non-boolean associative method value must not register method');
test_assert(impactshop_owner_policy_registered_method(['POST'], 'POST') === false, 'indexed method list must not register method');
test_assert(impactshop_owner_policy_registered_method(['POST' => true, 0 => 'POST'], 'POST') === false, 'mixed indexed map must not register method');
test_assert(impactshop_owner_policy_registered_method(['POST' => true, 'GET' => 'x'], 'POST') === false, 'mixed value map must not register method');
test_assert(impactshop_owner_policy_registered_method(['POST' => true, 'PATCH' => false], 'POST') === false, 'false secondary method must not register method');

$audit_log = tmpfile();
test_assert(is_resource($audit_log), 'temporary audit log must be available');
test_assert(ini_set('error_log', stream_get_meta_data($audit_log)['uri']) !== false, 'must capture native error log');
$safe_disable_option = IMPACTSHOP_OWNER_POLICY_SAFE_DISABLE_OPTION;

$wp_rest_server = null;
test_assert(impactshop_owner_policy_runtime_self_test() === false, 'missing server must fail self-test');
test_assert(impactshop_owner_policy_safe_disabled() === true, 'missing server must deny this request');
test_assert($test_option_writes === 0 && !isset($test_options[$safe_disable_option]), 'missing server must not touch the option');
$request = new WP_REST_Request();
foreach (['access_code_exchange', 'owner_required', 'owner_or_service_auth', 'pre_auth_intent'] as $policy) {
    test_assert(!impactshop_owner_policy_request_allowed($request, ['policy' => $policy]), "must deny {$policy}");
}
test_assert(impactshop_owner_policy_request_allowed($request, ['policy' => 'service_auth']), 'native service auth stays independent');
test_assert(!impactshop_owner_policy_request_allowed($request, ['policy' => 'admin_capability']), 'native admin capability still required');

$wp_rest_server = new ImpactshopPolicyTestServer(build_routes(false));
test_assert(impactshop_owner_policy_runtime_self_test() === true, 'inventory may become available in the same request');
test_assert(impactshop_owner_policy_safe_disabled() === true, 'same-request denial must remain in force');
test_assert(stream_get_contents($audit_log) === '', 'request-local denial must not log a persisted transition');
unset($GLOBALS['impactshop_owner_policy_rest_check_unavailable']); // Simulate fresh request globals.

$debug_enabled = false;
test_assert(impactshop_owner_policy_runtime_self_test() === true, 'disabled debug route must be optional');
test_assert(impactshop_owner_policy_safe_disabled() === false, 'optional debug route must not safe-disable');
test_assert(impactshop_owner_policy_request_allowed($request, ['policy' => 'pre_auth_intent']), 'next request must admit normal intent');

$debug_enabled = true;
test_assert(impactshop_owner_policy_runtime_self_test() === false, 'enabled missing debug route must fail');
test_assert(impactshop_owner_policy_safe_disabled() === true, 'enabled missing debug route must safe-disable');

$wp_rest_server = new ImpactshopPolicyTestServer(build_routes(true));
test_assert(impactshop_owner_policy_runtime_self_test() === true, 'enabled registered debug route must pass');
test_assert(impactshop_owner_policy_safe_disabled() === true, 'healthy inventory must not clear a persisted stop');
impactshop_owner_policy_safe_disable_set(false);
test_assert(impactshop_owner_policy_safe_disabled() === false, 'valid debug route must remain enabled');
$inventory = impactshop_owner_policy_runtime_inventory();
foreach ($inventory['registered'] as $pattern => $route) {
    test_assert($route['route_registered'] === true, "inventory route must be registered: {$pattern}");
    test_assert($route['method_registered'] === true, "inventory method must be registered: {$pattern}");
    test_assert($route['callback_exact'] === true, "inventory callback must match exactly: {$pattern}");
}

$wp_rest_server = new stdClass();
test_assert(!impactshop_owner_policy_runtime_self_test(), 'non-null invalid server must fail');
test_assert(get_option($safe_disable_option) === 1, 'non-null invalid server must persist the stop');
test_assert(!impactshop_owner_policy_runtime_self_test(), 'repeated failure must continue to fail closed');
impactshop_owner_policy_safe_disable_set(false);

$wrong_handler = build_routes(true);
$wrong_handler['/impact/v1/identity/profile'][0]['callback'] = 'another_callback';
$wp_rest_server = new ImpactshopPolicyTestServer($wrong_handler);
test_assert(!impactshop_owner_policy_runtime_self_test(), 'mismatched callback must fail');
test_assert(get_option($safe_disable_option) === 1, 'mismatched callback must persist the stop');
impactshop_owner_policy_safe_disable_set(false);

$test_fail_option_write = true;
impactshop_owner_policy_safe_disable_set(true);
test_assert(get_option($safe_disable_option) === 0, 'failed option write must not be reported as a transition');
$test_fail_option_write = false;
impactshop_owner_policy_safe_disable_set(true, "arbitrary reason\nprivate value");
test_assert(impactshop_owner_policy_safe_disabled() === true, 'existing setter must still latch');
rewind($audit_log);
$audit_text = stream_get_contents($audit_log);
preg_match_all('/impactshop_owner_policy_safe_disable enabled reason=(\w+) at=\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/m', $audit_text, $audit_reasons);
test_assert($audit_reasons[1] === ['rest_route_missing', 'rest_server_invalid', 'rest_handler_mismatch', 'unclassified'], 'log must contain exactly one safe reason and UTC time per persisted activation');
test_assert(!str_contains($audit_text, 'private value'), 'unknown reason must not be copied to the audit log');

echo "impactshop owner-policy conditional runtime: PASS\n";
