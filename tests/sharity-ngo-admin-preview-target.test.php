<?php

const LEGACY_ROOT = 'https://app.sharity.hu/impactshop-staging';
const ISOLATED_ROOT = 'https://ngo-preview.sharity.hu';
const PREVIEW_ORIGIN = 'https://ngo-fixture.vercel.app';

$cases = [
    'legacy' => ['sharityh_ngo_stage', 'stg_', LEGACY_ROOT, LEGACY_ROOT, 'production', 'https://app.sharity.hu'],
    'isolated' => ['sharityh_ngo_preview', 'ngoprv_', ISOLATED_ROOT, ISOLATED_ROOT, 'staging', ISOLATED_ROOT],
    'production' => ['sharityh_ngo_preview', 'ngoprv_', ISOLATED_ROOT, ISOLATED_ROOT, 'production', null],
    'other-database' => ['sharityh_app', 'ngoprv_', ISOLATED_ROOT, ISOLATED_ROOT, 'staging', null],
    'other-prefix' => ['sharityh_ngo_preview', 'stg_', ISOLATED_ROOT, ISOLATED_ROOT, 'staging', null],
    'other-siteurl' => ['sharityh_ngo_preview', 'ngoprv_', LEGACY_ROOT, ISOLATED_ROOT, 'staging', null],
    'other-home' => ['sharityh_ngo_preview', 'ngoprv_', ISOLATED_ROOT, LEGACY_ROOT, 'staging', null],
];

$case = $argv[1] ?? null;
if ($case === null) {
    foreach (array_keys($cases) as $name) {
        $command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' ' . escapeshellarg($name);
        passthru($command, $status);
        if ($status !== 0) {
            exit($status);
        }
    }
    printf("Preview target checks passed (%d cases).\n", count($cases));
    exit(0);
}

[$database, $prefix, $siteRoot, $homeUrl, $environment, $wordpressOrigin] = $cases[$case];
define('ABSPATH', __DIR__ . '/');
define('DB_NAME', $database);

$wpdb = (object) ['prefix' => $prefix];
$key = str_repeat('k', 43);
$options = [
    'siteurl' => $siteRoot . '/',
    'home' => $homeUrl . '/',
    'sharity_ngo_admin_preview_auth' => [
        'origin' => PREVIEW_ORIGIN, 'key' => $key, 'owners' => ['fixtureaaa', 'fixturebbb'],
    ],
];
$ownerReads = 0;

function get_option(string $name, mixed $default = null): mixed { return $GLOBALS['options'][$name] ?? $default; }
function wp_get_environment_type(): string { return $GLOBALS['environment']; }
function is_ssl(): bool { return true; }
function add_action(...$ignored): void {}
function add_filter(...$ignored): void {}
function esc_attr(string $value): string { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }

class WP_REST_Request
{
    public function __construct(
        private array $fields, private string $origin = '', private string $method = 'GET', private string $route = ''
    ) {}
    public function get_method(): string { return $this->method; }
    public function get_route(): string { return $this->route; }
    public function get_query_params(): array { return $this->fields; }
    public function get_body_params(): array { return $this->fields; }
    public function get_header(string $name): string { return $name === 'origin' ? $this->origin : ''; }
}

class WP_REST_Response
{
    public function __construct(public mixed $body, public int $status) {}
    public function header(...$ignored): void {}
}

class ImpactShop_Sharity_Web_Session
{
    public static function owner_grant_active(): bool { return false; }
}

function impactshop_identity_owner_current_valid_grant_hash(): ?string
{
    ++$GLOBALS['ownerReads'];
    return null;
}

function check_preview_target(bool $result, string $label): void
{
    if (!$result) {
        throw new RuntimeException($GLOBALS['case'] . ': ' . $label);
    }
}

require __DIR__ . '/../wp-content/mu-plugins/sharity-ngo-admin-preview.php';

$_SERVER['HTTP_HOST'] = 'ngo-preview.sharity.hu';
$base = '/sharity/v1/ngo-admin/advice';
$handoff = '/sharity/v1/ngo-admin/preview-handoff/';
$checkRoute = static function (string $httpMethod, string $method, string $route, bool $allowed): void {
    $_SERVER['REQUEST_METHOD'] = $httpMethod;
    $result = sharity_ngo_preview_rest_gate(null, null, new WP_REST_Request([], '', $method, $route));
    check_preview_target($allowed ? $result === null : $result instanceof WP_REST_Response && $result->status === 404,
        "Unexpected REST gate result for {$httpMethod} {$method} {$route}");
};
if ($case === 'isolated') {
    foreach ([$base, $base . '/1/cases', $base . '/1/cases/' . str_repeat('a', 32), $handoff . 'prepare'] as $route) {
        $checkRoute('GET', 'GET', $route, true);
    }
    foreach ([$handoff . 'start', $handoff . 'exchange'] as $route) {
        $checkRoute('POST', 'POST', $route, true);
    }
    $checkRoute('POST', 'POST', $base . '/1/cases', false);
    $checkRoute('POST', 'GET', $base . '/1/cases', false);
    $checkRoute('GET', 'GET', $base . '/1/cases/' . str_repeat('a', 32) . '/files/1', false);
    $checkRoute('GET', 'GET', '/wp/v2/users', false);
    $_SERVER['HTTP_HOST'] = 'other.example';
    $checkRoute('GET', 'GET', $base, false);
} else {
    $checkRoute('GET', 'GET', $base, false);
    if ($case === 'legacy') {
        $_SERVER['HTTP_HOST'] = 'app.sharity.hu';
        $checkRoute('POST', 'POST', $base . '/1/cases', true);
    }
}

if ($wordpressOrigin === null) {
    check_preview_target(sharity_ngo_preview_config() === null, 'Invalid target was accepted.');
    check_preview_target(sharity_ngo_preview_prepare(new WP_REST_Request([]))->status === 404, 'Invalid target exposed the form.');
    exit(0);
}

$config = sharity_ngo_preview_config();
check_preview_target($config !== null && $config['database'] === $database, 'Wrong database binding.');
check_preview_target($config['wordpress_origin'] === $wordpressOrigin, 'Wrong WordPress origin.');
$fields = ['state' => str_repeat('s', 43), 'challenge' => str_repeat('c', 43), 'expires' => (string) (time() + 90)];
$fields['ticket'] = hash_hmac('sha256', implode("\n", [
    'ngo-admin-preview-start-v1', PREVIEW_ORIGIN . SHARITY_NGO_PREVIEW_CALLBACK,
    $fields['expires'], $fields['state'], $fields['challenge'],
]), $key);
$prepared = sharity_ngo_preview_prepare(new WP_REST_Request($fields));
$action = $siteRoot . '/wp-json/sharity/v1' . SHARITY_NGO_PREVIEW_ROUTE . 'start';
check_preview_target($prepared->status === 200 && str_contains($prepared->body, 'action="' . $action . '"'), 'Wrong form target.');

$_COOKIE['impactshop_pseudo_id'] = 'fixtureaaa';
$otherSiteOrigin = $wordpressOrigin === ISOLATED_ROOT ? 'https://app.sharity.hu' : ISOLATED_ROOT;
foreach ([$otherSiteOrigin, PREVIEW_ORIGIN, 'null'] as $origin) {
    $rejected = sharity_ngo_preview_start(new WP_REST_Request($fields, $origin));
    check_preview_target($rejected->status === 403 && $ownerReads === 0, 'Foreign origin reached the owner authorizer.');
}
$unproven = sharity_ngo_preview_start(new WP_REST_Request($fields, $wordpressOrigin));
check_preview_target($unproven->status === 403 && $ownerReads === 1, 'Expected origin did not require owner proof.');
