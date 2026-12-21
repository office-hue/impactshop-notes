<?php
/** Isolated Card regression for cached registrations, retirement and unknown support data. */
declare(strict_types=1);
define('ABSPATH', __DIR__ . '/');
define('ARRAY_A', 'ARRAY_A');

function is_admin(): bool { return false; }
function add_action(...$args): void {}
function add_filter(...$args): void {}
function add_shortcode(...$args): void {}
function home_url(string $path): string { return 'https://example.test' . $path; }
function add_query_arg(array $query, string $url): string { return $url . '?' . http_build_query($query); }
function sanitize_title(string $name): string {
    return str_replace(' ', '-', strtolower(strtr(trim($name), ['í'=>'i','ő'=>'o'])));
}
function wp_json_encode($value): string { return json_encode($value, JSON_THROW_ON_ERROR); }
function get_transient(string $key): array { return $GLOBALS['cached_card_fixture']; }
function set_transient(string $key, array $value, int $ttl): void {
    if (!isset($GLOBALS['totals_fixture'])) {
        throw new RuntimeException('cache reads and unavailable sources cannot overwrite the shared cache');
    }
    $GLOBALS['rebuilt_card_fixture'] = $value;
}
function get_option(string $key, $default = false) { return $GLOBALS['option_fixture'][$key] ?? $default; }
function apply_filters(string $tag, $value, ...$args) { return $value; }
function __(string $value, string $domain): string { return $value; }
function wp_upload_dir(): array { return []; }
function is_wp_error($value): bool { return false; }
function impactshop_totals_collect(...$args): ?array { return $GLOBALS['totals_fixture'] ?? null; }
function impactshop_resolve_ngo_name(string $slug): string { return 'Legacy ' . $slug; }
function impactshop_get_huf_rate(): float { return 390; }
function impactshop_vb2026_registered_card_identities(): ?array { return $GLOBALS['catalog_card_fixture']; }

require dirname(__DIR__) . '/wp-content/mu-plugins/impactshop-ngo-card.php';

function expect_card_registration(bool $ok, string $description): void
{
    if (!$ok) {
        throw new RuntimeException($description);
    }
}

$manualSlug = 'fiktiv-koszikla-egylet';
$manualName = 'Fiktív Kőszikla Egylet';
$existingSlug = 'other-organization';
$publicItem = ['slug'=>$manualSlug, 'name'=>$manualName, 'catalog_registration'=>true,
    'catalog_identity_only'=>true, 'amount'=>null, 'last_updated'=>'2026-12-21T00:00:00Z'];
$existingItem = ['slug'=>$existingSlug,'name'=>'Other Organization','amount'=>['huf'=>100]];
$GLOBALS['cached_card_fixture'] = ['generated_at'=>time(),'stale_at'=>time()+60,'expires_at'=>time()+120,
    'items'=>[$manualSlug=>$publicItem,$existingSlug=>$existingItem],'hash'=>'fixture','stale'=>false];
$GLOBALS['catalog_card_fixture'] = [$manualSlug=>['slug'=>$manualSlug,'name'=>$manualName,'visible'=>1]];
expect_card_registration(ImpactShop_NGO_Card_API::get_dataset_items()[$manualSlug] === $publicItem, 'active catalog identity');
$datasetMethod = new ReflectionMethod(ImpactShop_NGO_Card_API::class, 'get_dataset');
expect_card_registration($datasetMethod->invoke(null, true) === $GLOBALS['cached_card_fixture'],
    'already canonical cached record keeps original hash and timestamps');
$GLOBALS['cached_card_fixture']['items'][$manualSlug]['name'] = 'Legacy ' . $manualSlug;
$oldCache = $GLOBALS['cached_card_fixture'];
$expectedItems = [$manualSlug => $publicItem, $existingSlug => $existingItem];
$projected = $datasetMethod->invoke(null, true);
expect_card_registration($projected === array_replace($oldCache, [
    'items' => $expectedItems, 'hash' => sha1(wp_json_encode($expectedItems)), 'stale' => false,
]), 'stale registered name is repaired in the read projection with corresponding hash');
expect_card_registration($GLOBALS['cached_card_fixture'] === $oldCache, 'name projection does not rewrite the stored cache');

$valued = $publicItem;
unset($valued['catalog_identity_only']);
$valued['amount'] = ['huf'=>13579];
$GLOBALS['cached_card_fixture']['items'][$manualSlug] = array_replace($valued, ['name'=>'Legacy ' . $manualSlug]);
expect_card_registration(ImpactShop_NGO_Card_API::get_dataset_items()[$manualSlug] === $valued,
    'name projection preserves a registered Card with a recorded amount');
$GLOBALS['cached_card_fixture'] = $oldCache;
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

$GLOBALS['catalog_card_fixture'] = [$manualSlug=>['slug'=>$manualSlug,'name'=>$manualName,'visible'=>1]];
$GLOBALS['wpdb'] = new class {
    public string $prefix = 'fixture_';
    public function prepare(string $sql, ...$args): string { return $sql; }
    public function get_var(string $sql): ?string { return null; }
    public function get_results(string $sql, $format): ?array { return null; }
};
expect_card_registration(ImpactShop_NGO_Card_API::get_dataset_items(true) === [$manualSlug=>$publicItem,$existingSlug=>$existingItem]
    && ImpactShop_NGO_Card_API::get_dataset_items(false) === [],
    'unavailable amount sources preserve stale peers without inventing a fresh financial snapshot');

$GLOBALS['option_fixture']['impactshop_ngo_card_approved_slugs'] = [
    $existingSlug => ['name'=>'Other Organization'],
    $manualSlug => ['name'=>$manualName],
];
$GLOBALS['totals_fixture'] = ['rows'=>[['ngo_slug'=>$existingSlug,'ngo'=>'Other Organization','donation_converted'=>100]]];
expect_card_registration(sanitize_title($manualName) === $manualSlug, 'fixture reproduces the name normalizing to the exact slug');
$rebuild = new ReflectionMethod(ImpactShop_NGO_Card_API::class, 'rebuild_dataset');
$fresh = $rebuild->invoke(null, $GLOBALS['catalog_card_fixture']);
expect_card_registration($fresh['items'][$manualSlug]['name'] === $manualName
    && $fresh['items'][$manualSlug]['amount'] === null && $fresh['items'][$manualSlug]['rank'] === null,
    'natural rebuild uses catalog spelling for an identity-only Card');
expect_card_registration($fresh['items'][$existingSlug]['name'] === 'Legacy ' . $existingSlug,
    'legacy Card keeps its existing name-resolution behavior');
expect_card_registration($GLOBALS['rebuilt_card_fixture'] === $fresh, 'natural fixture rebuild stores the same canonical dataset');

$GLOBALS['totals_fixture']['rows'][] = ['ngo_slug'=>$manualSlug,'ngo'=>'Historical totals label','donation_converted'=>13579];
$fresh = $rebuild->invoke(null, $GLOBALS['catalog_card_fixture']);
expect_card_registration($fresh['items'][$manualSlug]['name'] === $manualName
    && $fresh['items'][$manualSlug]['amount']['huf'] === 13579
    && $fresh['items'][$manualSlug]['catalog_registration'] === true,
    'natural rebuild uses catalog spelling and preserves available financial data');
echo "NGO Card registration fixture PASS\n";
