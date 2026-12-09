<?php

declare(strict_types=1);

// Exact source functions, with in-memory WordPress boundary stubs.
$plugins = dirname(__DIR__) . '/wp-content/mu-plugins/';
$profile = file_get_contents($plugins . 'impactshop-identity-panel.php');
$offers = file_get_contents($plugins . 'impactshop-saved-offers.php');

function import_function(string $source, string $name): void
{
    $start = strpos($source, "\nfunction " . $name . '(');
    if ($start === false) {
        throw new RuntimeException('Fixture missing ' . $name);
    }
    $following = strpos($source, "\nfunction ", $start + 1);
    $block = $following === false ? substr($source, $start) : substr($source, $start, $following - $start);
    $end = strrpos($block, "\n}");
    if ($end === false) {
        throw new RuntimeException('Fixture missing function end ' . $name);
    }
    eval(substr($block, 0, $end + 2));
}

function check(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

final class WP_REST_Request
{
    public function __construct(private string $nonce, private string $actor)
    {
    }
    public function get_header(string $key): string { return $this->nonce; }
    public function get_json_params(): array { return ['pseudo_id' => $this->actor, 'nickname' => 'Új név']; }
}
final class WP_REST_Response
{
    public array $headers = [];
    public function __construct(public array $body, public int $status) {}
    public function header(string $name, string $value): void { $this->headers[$name] = $value; }
}
function untrailingslashit(string $v): string { return rtrim($v, '/'); }
function home_url(string $path): string { return 'https://app.example.test/impactshop-staging' . $path; }
function wp_parse_url(string $url, int $component) { return parse_url($url, $component); }
function impactshop_identity_request_same_origin(): bool { return $GLOBALS['sameOrigin']; }
function impactshop_identity_profile_cookie(): string { return 'testpseudo01'; }
function impactshop_identity_profile_valid_pseudo(string $v): bool { return (bool) preg_match('/^[a-z0-9]{12}$/', $v); }
function impactshop_identity_owner_authorized(string $v): bool { return $GLOBALS['isOwner']; }
function wp_verify_nonce(string $v, string $action): bool { return $v === 'fixture'; }
function sanitize_text_field(string $v): string { return $v; }
function wp_salt(string $v): string { return 'fixture-salt'; }
function get_option(string $key, $default) { return $GLOBALS['options'][$key] ?? $default; }
function update_option(...$args): void { throw new RuntimeException('Unexpected option write'); }
function add_option(...$args): void { throw new RuntimeException('Unexpected option add'); }
function do_action(...$args): void { throw new RuntimeException('Unexpected hook'); }
function impact_update_herowall(...$args): void { throw new RuntimeException('Unexpected HeroWall update'); }
function is_admin(): bool { return false; }
function plugins_url(...$args): string { return 'https://app.example.test/asset.js'; }
function wp_register_script(...$args): void {}
function wp_register_style(...$args): void {}
function wp_add_inline_style(...$args): void {}
function rest_url(string $p): string { return 'https://app.example.test/wp-json/' . $p; }
function esc_url_raw(string $v): string { return $v; }
function apply_filters(string $hook, string $value): string { return $value; }
function site_url(string $path): string { return home_url($path); }
function wp_create_nonce(string $v): string { return 'fixture'; }
function wp_localize_script(...$args): void {}
function wp_enqueue_script(string $handle): void { $GLOBALS['assets'][] = $handle; }
function wp_enqueue_style(string $handle): void { $GLOBALS['assets'][] = $handle; }

foreach ([
    'impactshop_identity_profile_update', 'impactshop_identity_profile_valid_nickname',
    'impactshop_identity_profile_load', 'impactshop_identity_profile_option_key',
    'impactshop_identity_profile_route_path', 'impactshop_identity_profile_home_path',
    'impactshop_identity_is_profile_route',
] as $fn) {
    import_function($profile, $fn);
}
import_function($offers, 'impactshop_saved_offers_enqueue_assets');

$key = impactshop_identity_profile_option_key('testpseudo01');
$options = [$key => ['nickname' => 'Meglévő név', 'recovery_hash' => 'fixture-hash']];
$before = $options;
$sameOrigin = $isOwner = true;
$response = impactshop_identity_profile_update(new WP_REST_Request('fixture', 'testpseudo01'));
check($response->status === 503 && $response->headers['Vary'] === 'Cookie', 'Old client sees unavailable, not success');
check(str_contains($response->headers['Cache-Control'], 'no-store'), 'Paused response is not shared');
check($options === $before && impactshop_identity_profile_load('testpseudo01') === 'Meglévő név', 'Existing profile untouched');
check(impactshop_identity_profile_update(new WP_REST_Request('bad', 'testpseudo01'))->status === 403, 'Nonce still required');
check(impactshop_identity_profile_update(new WP_REST_Request('fixture', 'testpseudo02'))->status === 403, 'Other actor still blocked');
$isOwner = false;
check(impactshop_identity_profile_update(new WP_REST_Request('fixture', 'testpseudo01'))->status === 403, 'Owner grant still required');
$sameOrigin = false;
$isOwner = true;
check(impactshop_identity_profile_update(new WP_REST_Request('fixture', 'testpseudo01'))->status === 403, 'Same origin still required');

foreach (['/impactshop-staging/profil', '/impactshop-staging/profil/?ui_lang=fr', '/impactshop-staging/profil/belepesi-kod/'] as $path) {
    $_SERVER['REQUEST_URI'] = $path;
    $assets = [];
    impactshop_saved_offers_enqueue_assets();
    check($assets === [], 'No saved-offers loading on ' . $path);
}
$_SERVER['REQUEST_URI'] = '/impactshop-staging/ads-watch/';
impactshop_saved_offers_enqueue_assets();
check($assets === ['impactshop-saved-offers', 'impactshop-saved-offers'], 'Ads-watch retains style and JS');
echo "profile clarity write fence and saved-offers scope: PASS\n";
