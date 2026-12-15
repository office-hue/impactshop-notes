<?php

declare(strict_types=1);

define('ABSPATH', __DIR__ . '/');

class WP_REST_Request
{
    public function get_method(): string { return 'GET'; }
    public function get_url_params(): array { return ['ngo_id' => 42]; }
}

class WP_REST_Response
{
    public array $headers = [];

    public function __construct(public array $body, public int $status) {}
    public function header(string $name, string $value): void { $this->headers[$name] = $value; }
}

$rest_hooks = [];
$routes = [];

function get_option(string $name, mixed $default = false): mixed { return $default; }

function add_action(string $name, callable $action): void
{
    if ($name === 'rest_api_init') {
        $GLOBALS['rest_hooks'][] = $action;
    }
}

function add_filter(string $name, callable $callback): void {}

function register_rest_route(string $namespace, string $path, array $route): void
{
    $key = $namespace . $path;
    expect(!isset($GLOBALS['routes'][$key]), "Route registered twice: {$key}");
    $GLOBALS['routes'][$key] = $route;
}

function expect(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$package = $argv[1] ?? dirname(__DIR__) . '/wp-content/mu-plugins/sharity-ngo-admin.php';
require_once $package;
require_once $package;

foreach (get_included_files() as $file) {
    expect(!str_contains($file, '/sharity-ngo-admin/'), 'The package must not load a legacy component.');
}
foreach ($rest_hooks as $registration) {
    $registration();
}

expect(count($routes) === 8, 'The same eight routes must be registered once in the default configuration.');
$request = new WP_REST_Request();
$representation = $routes['sharity/v1/ngo-admin/representation/(?P<ngo_id>[1-9][0-9]*)'];
$response = $representation['callback']($request);
expect($response->status === 503 && $response->body['error'] === 'representation_disabled', 'Representation must remain OFF.');
expect($response->headers['Cache-Control'] === 'private, no-store', 'Representation errors must stay private.');

$decision = $routes['sharity/v1/ngo-admin/advice-mini/(?P<ngo_id>[0-9]{1,16})/(?P<case_id>[a-f0-9]{32})/decision'];
$response = $decision[0]['callback']($request);
expect($decision[0]['methods'] === 'GET' && $response->status === 404, 'The Mini decision route must stay closed without its configured service credentials.');
expect($response->headers['Cache-Control'] === 'private, no-store', 'Mini decision errors must stay private.');

echo "NGO Admin standalone package: PASS\n";
