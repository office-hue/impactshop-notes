<?php
/** Isolated Card regression for cached retirement and unknown support data. */
declare(strict_types=1);
define('ABSPATH', __DIR__ . '/');
define('ARRAY_A', 'ARRAY_A');

function is_admin(): bool { return false; }
function add_action(...$args): void {}
function add_filter(...$args): void {}
function add_shortcode(...$args): void {}
function home_url(string $path): string { return 'https://example.test' . $path; }
function add_query_arg(array $query, string $url): string { return $url . '?' . http_build_query($query); }
function sanitize_title(string $slug): string { return trim($slug); }
function wp_json_encode($value): string { return json_encode($value, JSON_THROW_ON_ERROR); }
function get_transient(string $key): array { return $GLOBALS['cached_card_fixture']; }
function set_transient(...$args): void { throw new RuntimeException('unavailable sources cannot overwrite the shared cache'); }
function get_option(string $key, $default = false) { return $default; }
function apply_filters(string $tag, $value, ...$args) { return $value; }
function impactshop_get_huf_rate(): float { return 390; }
function impactshop_vb2026_registered_card_identities(): ?array { return $GLOBALS['catalog_card_fixture']; }

require dirname(__DIR__) . '/wp-content/mu-plugins/impactshop-ngo-card.php';

function expect_card_registration(bool $ok, string $description): void
{
    if (!$ok) {
        throw new RuntimeException($description);
    }
}

$manualSlug = 'synthetic-new-club';
$existingSlug = 'other-organization';
$publicItem = ['slug'=>$manualSlug, 'name'=>'Synthetic New Club', 'catalog_registration'=>true,
    'catalog_identity_only'=>true, 'amount'=>null, 'last_updated'=>'2026-12-21T00:00:00Z'];
$existingItem = ['slug'=>$existingSlug,'name'=>'Other Organization','amount'=>['huf'=>100]];
$GLOBALS['cached_card_fixture'] = ['generated_at'=>time(),'stale_at'=>time()+60,'expires_at'=>time()+120,
    'items'=>[$manualSlug=>$publicItem,$existingSlug=>$existingItem],'hash'=>'fixture'];
$GLOBALS['catalog_card_fixture'] = [$manualSlug=>['slug'=>$manualSlug,'name'=>'Synthetic New Club','visible'=>1]];
expect_card_registration(ImpactShop_NGO_Card_API::get_dataset_items()[$manualSlug] === $publicItem, 'active catalog identity');
$finance = new ReflectionMethod(ImpactShop_NGO_Card_API::class, 'apply_challenge_data');
$identity = $finance->invoke(null, $publicItem);
expect_card_registration($identity['amount'] === null && $identity['challenge_amount'] === null && $identity['total_donation'] === null,
    'missing financial data remains unavailable');
$GLOBALS['catalog_card_fixture'][$manualSlug]['visible'] = 0;
expect_card_registration(ImpactShop_NGO_Card_API::get_dataset_items() === [$existingSlug=>$existingItem],
    'retirement excludes cached historical Card, while peers remain available');
$GLOBALS['catalog_card_fixture'] = null;
expect_card_registration(ImpactShop_NGO_Card_API::get_dataset_items() === [$existingSlug=>$existingItem],
    'unreadable registration catalog fails closed only for registered cached Cards');
$GLOBALS['cached_card_fixture']['stale_at'] = time() - 10;
$GLOBALS['cached_card_fixture']['expires_at'] = time() - 5;
expect_card_registration(ImpactShop_NGO_Card_API::get_dataset_items(false) === [],
    'unreadable registration catalog never rebuilds an expired Card');

$GLOBALS['catalog_card_fixture'] = [$manualSlug=>['slug'=>$manualSlug,'name'=>'Synthetic New Club','visible'=>1]];
$GLOBALS['wpdb'] = new class {
    public string $prefix = 'fixture_';
    public function prepare(string $sql, ...$args): string { return $sql; }
    public function get_results(string $sql, $format): ?array { return null; }
};
expect_card_registration(ImpactShop_NGO_Card_API::get_dataset_items(true) === [$manualSlug=>$publicItem,$existingSlug=>$existingItem]
    && ImpactShop_NGO_Card_API::get_dataset_items(false) === [],
    'unavailable amount sources preserve stale peers without inventing a fresh financial snapshot');
echo "NGO Card registration fixture PASS (6 checks)\n";
