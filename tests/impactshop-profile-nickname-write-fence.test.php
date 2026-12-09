<?php

declare(strict_types=1);

// Local, synthetic dispatch boundary: no WordPress server, DB or HTTP.
define('ABSPATH', __DIR__);

final class WP_REST_Request
{
    private $method;

    public function __construct(string $method)
    {
        $this->method = $method;
    }

    public function get_method(): string
    {
        return $this->method;
    }
}

final class WP_REST_Response
{
    public $body;
    public $status;
    public $headers = [];

    public function __construct(array $body, int $status)
    {
        $this->body = $body;
        $this->status = $status;
    }

    public function header(string $name, string $value): void
    {
        $this->headers[$name] = $value;
    }
}

function add_filter(string $hook, callable $callback, int $priority, int $acceptedArgs): void
{
    $GLOBALS['nickname_fixture_filters'][] = [$hook, $callback, $priority, $acceptedArgs];
}

function add_action(string $hook, callable $callback, int $priority): void
{
    $GLOBALS['nickname_fixture_actions'][] = [$hook, $callback, $priority];
}

function is_ssl(): bool
{
    return ($_SERVER['HTTPS'] ?? '') === 'on';
}

function check_nickname_fence(bool $passed, string $case): void
{
    if (!$passed) {
        throw new RuntimeException($case);
    }
}

require dirname(__DIR__) . '/wp-content/mu-plugins/impactshop-profile-nickname-write-fence.php';

check_nickname_fence(empty($GLOBALS['nickname_fixture_actions']), 'Normal request has no probe action');
$filters = $GLOBALS['nickname_fixture_filters'] ?? [];
check_nickname_fence(count($filters) === 1, 'Registers one filter, no other hooks');
[$hook, $fence, $priority, $acceptedArgs] = $filters[0];
check_nickname_fence($hook === 'rest_dispatch_request' && $priority === PHP_INT_MAX && $acceptedArgs === 3, 'Runs at the final dispatch hook');
$profile = '/impact/v1/identity/profile';

// Historical, #326 and rebuilt layouts are all prevented from reaching the writer.
$writes = 0;
foreach (['legacy writer', '#326 writer', 'fallback writer', 'different callback'] as $name) {
    $callback = static function () use (&$writes) {
        $writes++;
    };
    $result = $fence(null, new WP_REST_Request('POST'), $profile);
    if ($result === null) {
        $callback();
    }
    check_nickname_fence($result instanceof WP_REST_Response && $result->status === 503, $name . ' blocked');
    check_nickname_fence($result->body['code'] === 'impactshop_profile_nickname_paused', 'Stable, non-personal error code');
    check_nickname_fence(str_contains($result->headers['Cache-Control'], 'no-store'), 'Uncacheable response');
    check_nickname_fence($result->headers['Vary'] === 'Cookie', 'Cookie variance');
}
check_nickname_fence($writes === 0, 'No writer called');

$prior = new stdClass();
foreach ([
    ['GET', $profile],
    ['HEAD', $profile],
    ['OPTIONS', $profile],
    ['PATCH', $profile],
    ['POST', $profile . '/extra'],
    ['POST', '/impact/v1/identity/restore'],
    ['POST', '/impact/v1/identity/code/generate'],
    ['GET', '/impact/v1/identity/refresh-nonce'],
    ['POST', '/sharity/v1/pseudo/vacation'],
    ['POST', '/sharity/v1/pseudo/vacation/end'],
] as [$method, $route]) {
    check_nickname_fence($fence($prior, new WP_REST_Request($method), $route) === $prior, $method . ' ' . $route . ' left alone');
}

// Even when a marker is supplied, non-AJAX paths do not set up a probe.
$_SERVER['HTTP_X_IMPACTSHOP_NICKNAME_FENCE_CHALLENGE'] = str_repeat('a', 32);
$_SERVER['REQUEST_METHOD'] = 'HEAD';
$_SERVER['REQUEST_URI'] = '/wp-json/impact/v1/identity/profile';
require dirname(__DIR__) . '/wp-content/mu-plugins/impactshop-profile-nickname-write-fence.php';
check_nickname_fence(empty($GLOBALS['nickname_fixture_actions']), 'Marker on the Profile REST path never sets up the probe');

// Separate process: run the real plugin proof action (which exits).
$fixtureRoot = sys_get_temp_dir() . '/profile-fence-probe-' . bin2hex(random_bytes(8));
$fixtureAjax = $fixtureRoot . '/wp-admin/admin-ajax.php';
mkdir($fixtureRoot, 0700);
try {
    mkdir(dirname($fixtureAjax), 0700);
    touch($fixtureAjax);
    $probeFixture = <<<'PHP'
define('ABSPATH', $argv[1] . '/');
define('DOING_AJAX', true);
define('WP_ADMIN', true);
$_GET = $_POST = $_COOKIE = [];
$_SERVER = [
    'REQUEST_METHOD' => 'HEAD',
    'HTTP_HOST' => 'app.sharity.hu',
    'REQUEST_URI' => '/wp-admin/admin-ajax.php',
    'SCRIPT_FILENAME' => ABSPATH . 'wp-admin/admin-ajax.php',
    'HTTP_X_IMPACTSHOP_NICKNAME_FENCE_CHALLENGE' => str_repeat('a', 32),
];
function is_ssl(): bool { return true; }
function add_filter(string $hook, callable $cb, int $priority, int $args): void {
    $GLOBALS['fakeFilter'] = [$hook, $cb, $priority];
}
function add_action(string $hook, callable $cb, int $priority): void {
    $GLOBALS['fakeAction'] = [$hook, $cb, $priority];
}
function has_filter(string $hook, callable $cb) {
    $filter = $GLOBALS['fakeFilter'] ?? null;
    return ($filter && $filter[0] === $hook && $filter[1] === $cb) ? $filter[2] : false;
}
require $argv[2];
[$hook, $action, $priority] = $GLOBALS['fakeAction'];
if ($hook !== 'muplugins_loaded' || $priority !== PHP_INT_MIN) {
    throw new RuntimeException('Unexpected bootstrap hook');
}
if ($argv[3] === 'wrong') {
    $GLOBALS['fakeFilter'][1] = static function (): void {};
}
register_shutdown_function(static function (): void { echo http_response_code(); });
$action();
throw new RuntimeException('Probe continued to regular application bootstrap');
PHP;
    $fixturePlugin = dirname(__DIR__) . '/wp-content/mu-plugins/impactshop-profile-nickname-write-fence.php';
    foreach (['registered' => '204', 'wrong' => '503'] as $probeCase => $expected) {
        $command = implode(' ', array_map('escapeshellarg', [
            PHP_BINARY, '-r', $probeFixture, '--', $fixtureRoot, $fixturePlugin, $probeCase,
        ]));
        $output = [];
        exec($command, $output, $exit);
        check_nickname_fence($exit === 0 && $output === [$expected], 'Probe closure check: ' . $probeCase);
    }
} finally {
    if (is_file($fixtureAjax)) {
        unlink($fixtureAjax);
    }
    if (is_dir(dirname($fixtureAjax))) {
        rmdir(dirname($fixtureAjax));
    }
    rmdir($fixtureRoot);
}
echo "profile nickname write fence: PASS\n";
