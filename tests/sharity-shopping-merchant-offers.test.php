<?php

define('ABSPATH', __DIR__ . '/');

function add_action(string $hook, callable $callback): void
{
    if ($hook === 'rest_api_init') {
        $GLOBALS['register'] = $callback;
    }
}

function register_rest_route(string $namespace, string $route, array $settings): void
{
    $GLOBALS['routes'][$namespace . $route] = $settings;
}

function __return_true(): bool
{
    return true;
}

function get_option(string $name, mixed $default): mixed
{
    $GLOBALS['optionReads'][] = $name;
    if ($GLOBALS['optionReadFails'] ?? false) {
        throw new RuntimeException('fixture database error');
    }
    return $GLOBALS['snapshot'] ?? $default;
}

final class WP_REST_Response
{
    public array $headers = [];

    public function __construct(public array $body, public int $status)
    {
    }

    public function header(string $name, string $value): void
    {
        $this->headers[$name] = $value;
    }
}

require __DIR__ . '/../wp-content/mu-plugins/sharity-shopping-merchant-offers.php';

function check_offer(bool $condition, string $label): void
{
    if (!$condition) {
        throw new RuntimeException($label);
    }
    $GLOBALS['checks'] = ($GLOBALS['checks'] ?? 0) + 1;
}

$now = strtotime('2030-01-03T12:00:00Z');
$source = [
    'merchantKey' => 'dognet:fixture-shop',
    'merchantName' => 'Minta Áruház',
    'merchantHost' => 'fixture.example',
    'sourceUrl' => 'https://fixture.example/deals',
];
$offer = [
    'id' => 'offer-fixture-1',
    'merchantKey' => $source['merchantKey'],
    'merchantName' => $source['merchantName'],
    'kind' => 'sale',
    'benefitText' => '10% kedvezmény',
    'conditionsText' => 'Csak kijelölt termékekre.',
    'startsAt' => '2030-01-03T12:00:00Z',
    'endsAt' => '2030-01-03T13:00:00Z',
    'sourceUrl' => $source['sourceUrl'],
];
$base = [
    'schemaVersion' => 1,
    'complete' => true,
    'checkedAt' => '2030-01-03T11:00:00Z',
    'validUntil' => '2030-01-04T00:00:00Z',
    'authorityExpiresAt' => '2030-01-05T00:00:00Z',
    'approvedSources' => [$source],
    'offers' => [$offer],
];
$unavailable = [
    'schemaVersion' => 1, 'status' => 'unavailable', 'checkedAt' => null, 'validUntil' => null, 'offers' => [],
];
$project = 'sharity_shopping_merchant_offers_project';

check_offer($project($base, $now)['offers'] === [$offer], 'start inclusive and exact public fields');
$plainSource = array_replace($source, ['merchantKey' => 'fixture-shop']);
$plainOffer = array_replace($offer, ['merchantKey' => 'fixture-shop']);
$plain = array_replace($base, ['approvedSources' => [$plainSource], 'offers' => [$plainOffer]]);
check_offer($project($plain, $now)['offers'] === [$plainOffer], 'plain signed key is not rewritten');
check_offer($project(array_replace($plain, ['offers' => [$offer]]), $now) === $unavailable, 'provider prefix must not be synthesized');
foreach (['.', '_', '-', ':'] as $punctuation) {
    $key = $punctuation . 'fixture-shop';
    $snapshot = array_replace($plain, [
        'approvedSources' => [array_replace($plainSource, ['merchantKey' => $key])],
        'offers' => [array_replace($plainOffer, ['merchantKey' => $key])],
    ]);
    check_offer($project($snapshot, $now) === $unavailable, 'merchant key starts with ASCII punctuation');
}
foreach ([160 => 'available', 161 => 'unavailable'] as $length => $expected) {
    $boundaryOffer = array_replace($offer, ['benefitText' => str_repeat('a', $length)]);
    $snapshot = array_replace($base, ['offers' => [$boundaryOffer]]);
    check_offer($project($snapshot, $now)['status'] === $expected, 'consumer benefitText boundary ' . $length);
}


check_offer($project($base, $now - 1)['status'] === 'none', 'starts in the future');
check_offer($project($base, strtotime($offer['endsAt']))['status'] === 'none', 'end exclusive');
check_offer($project($base, strtotime($base['validUntil'])) === $unavailable, 'snapshot expiry exclusive');
check_offer($project($base, strtotime($base['checkedAt']) - 1) === $unavailable, 'snapshot checked in the future');
check_offer($project($base, strtotime($base['checkedAt']))['status'] === 'none', 'snapshot check time inclusive');
check_offer($project(null, $now) === $unavailable, 'missing option');
check_offer($project(array_replace($base, ['complete' => false]), $now) === $unavailable, 'incomplete option');
check_offer($project(array_replace($base, ['schemaVersion' => '1']), $now) === $unavailable, 'noncanonical schema');
check_offer($project(array_replace($base, ['approvedSources' => [], 'offers' => []]), $now)['status'] === 'none', 'fresh complete empty option');
check_offer($project(array_replace($base, ['approvedSources' => []]), $now) === $unavailable, 'no approval for nonempty option');

$authorityExpiresAt = '2030-01-03T12:30:00Z';
$authorityCutoff = strtotime($authorityExpiresAt);
$shortAuthority = array_replace($base, ['authorityExpiresAt' => $authorityExpiresAt]);
$emptyShortAuthority = array_replace($shortAuthority, ['approvedSources' => [], 'offers' => []]);
foreach ([[$shortAuthority, 'available', [$offer]], [$emptyShortAuthority, 'none', []]] as [$snapshot, $status, $offers]) {
    check_offer($project($snapshot, $authorityCutoff - 1) === [
        'schemaVersion' => 1,
        'status' => $status,
        'checkedAt' => $snapshot['checkedAt'],
        'validUntil' => $authorityExpiresAt,
        'offers' => $offers,
    ], $status . ' projects only the effective expiry one second before authority expiry');
    check_offer($project($snapshot, $authorityCutoff) === $unavailable, $status . ' expires at the authority boundary');
}
check_offer($project($base, $now)['validUntil'] === $base['validUntil'], 'later authority cannot extend the review expiry');
unset($emptyShortAuthority['authorityExpiresAt']);
check_offer($project($emptyShortAuthority, $now) === $unavailable, 'empty snapshot without authority expiry is unavailable');
check_offer($project($emptyShortAuthority + ['authorityExpiresAt' => 'not-a-date'], $now) === $unavailable, 'invalid authority expiry');

foreach ([
    'private field' => $offer + ['mailInternalId' => 'private-fixture'],
    'nonmatching URL' => array_replace($offer, ['sourceUrl' => 'https://fixture.example/other']),
    'merchant alias' => array_replace($offer, ['merchantKey' => 'fixture-shop']),
    'other signed identity' => array_replace($offer, ['merchantKey' => 'cj:fixture-shop']),
    'changed merchant display name' => array_replace($offer, ['merchantName' => 'Other Store']),
    'invalid date' => array_replace($offer, ['startsAt' => '2030-02-31T12:00:00Z']),
    'offset date' => array_replace($offer, ['startsAt' => '2030-01-03T12:00:00+00:00']),
    'wrong order' => array_replace($offer, ['endsAt' => $offer['startsAt']]),
    'not plain text' => array_replace($offer, ['benefitText' => '<b>Offer</b>']),
    'line separator' => array_replace($offer, ['conditionsText' => "Some\u{2028}restrictions"]),
    'tracking in text' => array_replace($offer, ['conditionsText' => 'See https://fixture.example/track']),
    'too much text' => array_replace($offer, ['conditionsText' => str_repeat('a', 601)]),
] as $label => $variant) {
    $result = $project(array_replace($base, ['offers' => [$variant]]), $now);
    check_offer($label === 'private field' ? $result['offers'] === [$offer] : $result === $unavailable, $label);
}
foreach ([
    'http://fixture.example/deals',
    'https://fixture.example.evil.example/deals',
    'https://fixture.example/deals?track',
    'https://fixture.example/deals?',
    'https://fixture.example/deals#',
    'https://user@fixture.example/deals',
    'https://fixture.example:443/deals',
    'https://fixture.example/deals%0a',
    'https://fixture.example/deals%5c',
] as $url) {
    $snapshot = array_replace($base, [
        'approvedSources' => [array_replace($source, ['sourceUrl' => $url])],
        'offers' => [array_replace($offer, ['sourceUrl' => $url])],
    ]);
    check_offer($project($snapshot, $now) === $unavailable, 'unsafe URL even when stored as approved: ' . $url);
}
$conflict = array_replace($source, ['merchantName' => 'Conflicting Name']);
check_offer($project(array_replace($base, ['approvedSources' => [$source, $conflict]]), $now) === $unavailable, 'ambiguous authority hold');
$otherKey = array_replace($source, ['merchantKey' => 'cj:fixture-shop']);
check_offer($project(array_replace($base, ['approvedSources' => [$source, $otherKey]]), $now) === $unavailable, 'same host cannot resolve to two keys');

check_offer($project(array_replace($base, ['offers' => [$offer, $offer]]), $now) === $unavailable, 'duplicate offer ID');
$futureInvalid = array_replace($offer, ['startsAt' => '2030-01-04T00:00:00Z', 'sourceUrl' => 'https://fixture.example/unapproved']);
check_offer($project(array_replace($base, ['offers' => [$futureInvalid]]), $now) === $unavailable, 'invalid inactive offer is not an empty feed');
$large = [];
for ($i = 0; $i < 50; $i++) {
    $large[] = array_replace($offer, ['id' => 'offer-fixture-' . $i, 'conditionsText' => str_repeat('á', 300)]);
}
check_offer($project(array_replace($base, ['offers' => $large]), $now) === $unavailable, 'wire-size limit');
check_offer($project(array_replace($base, ['offers' => array_fill(0, 51, $offer)]), $now) === $unavailable, 'count limit');

($GLOBALS['register'])();
check_offer(array_keys($GLOBALS['routes']) === ['sharity/v1/shopping/merchant-offers'], 'exact single route');
$route = $GLOBALS['routes']['sharity/v1/shopping/merchant-offers'];
check_offer($route['methods'] === 'GET' && $route['permission_callback']() === true, 'anonymous GET only');
$GLOBALS['optionReadFails'] = true;
$response = $route['callback']();
check_offer($response->status === 200 && $response->body === $unavailable, 'option failure envelope');
check_offer($response->headers === ['Cache-Control' => 'private, no-store'], 'unavailable also no-store');
check_offer($GLOBALS['optionReads'] === ['sharity_shopping_merchant_offers_snapshot_v1'], 'one own option read');
$GLOBALS['optionReadFails'] = false;
$GLOBALS['optionReads'] = [];
$actual = time();
$stamp = static fn(int $value): string => gmdate('Y-m-d\TH:i:s\Z', $value);
$activeOffer = array_replace($plainOffer, ['startsAt' => $stamp($actual - 60), 'endsAt' => $stamp($actual + 60)]);
$GLOBALS['snapshot'] = array_replace($plain, [
    'checkedAt' => $stamp($actual - 120),
    'validUntil' => $stamp($actual + 120),
    'offers' => [$activeOffer],
]);
$response = $route['callback']();
check_offer($response->status === 200 && $response->body['status'] === 'available' && $response->body['offers'] === [$activeOffer], 'published route reads exact active offer');
check_offer($response->headers === ['Cache-Control' => 'private, no-store'], 'available also no-store');
check_offer($GLOBALS['optionReads'] === ['sharity_shopping_merchant_offers_snapshot_v1'], 'active request reads one option');

$editorial = [
    'offerId' => '19150', 'sourceKind' => 'editorial', 'publicationAllowed' => true,
    'merchant' => 'MaiUtazás', 'kind' => 'sale', 'code' => null,
    'sourceUrl' => 'https://www.maiutazas.hu/ajanlat/videki-kikapcsolodas-az-orseg-labanal-7',
    'benefitText' => 'Szintetikus kedvezmény',
    'conditionsText' => 'Szintetikus beváltási időszak és felárak.',
    'observedAt' => $stamp($now), 'validUntil' => $stamp($now + 300),
];
$publicProject = 'sharity_shopping_merchant_offers_public_projection';
$expiredAffiliate = array_replace($plain, ['authorityExpiresAt' => $stamp($now)]);
foreach ([$plain, array_replace($plain, ['offers' => []]), $expiredAffiliate] as $affiliate) {
    $snapshot = $affiliate + ['editorialOffer' => $editorial];
    check_offer($publicProject($snapshot, $now) === $project($affiliate, $now) + ['editorialOffer' => $editorial],
        'editorial offer keeps every affiliate status and field intact');
}
foreach ([
    ['offerId' => '19151'], ['sourceKind' => 'affiliate'], ['publicationAllowed' => false],
    ['merchant' => 'Másik kereskedő'], ['kind' => 'coupon'], ['code' => 'SAMPLE'],
    ['sourceUrl' => $editorial['sourceUrl'] . '?partner=1'], ['sourceUrl' => 'https://example.test/akcio'],
    ['conditionsText' => '<i>feltétel</i>'], ['conditionsText' => ' '],
    ['observedAt' => $stamp($now + 1)], ['validUntil' => $stamp($now)],
    ['validUntil' => '2030-01-03T12:05:00'], ['endsAt' => $stamp($now + 500)],
    ['donationEstimate' => '100'],
] as $change) {
    check_offer($publicProject($plain + ['editorialOffer' => array_replace($editorial, $change)], $now)
        === $project($plain, $now), 'invalid editorial isolated from affiliate');
}
$snapshot = $expiredAffiliate + ['editorialOffer' => $editorial];
check_offer(isset($publicProject($snapshot, $now + 299)['editorialOffer']), 'editorial present before technical expiry');
check_offer($publicProject($snapshot, $now + 300) === $unavailable, 'editorial expires exactly at technical expiry');

$GLOBALS['optionReads'] = [];
$GLOBALS['snapshot'] = $expiredAffiliate + ['editorialOffer' => array_replace($editorial, [
    'observedAt' => $stamp($actual - 1), 'validUntil' => $stamp($actual + 60),
])];
$response = $route['callback']();
check_offer($response->status === 200 && $response->headers === ['Cache-Control' => 'private, no-store']
    && $response->body === $unavailable + ['editorialOffer' => $GLOBALS['snapshot']['editorialOffer']],
    'anonymous GET returns exact editorial wire alongside unavailable affiliate');
check_offer($GLOBALS['optionReads'] === ['sharity_shopping_merchant_offers_snapshot_v1'], 'combined GET reads one option');

require __DIR__ . '/../scripts/sharity-shopping-merchant-offers-option.php';
$input = $plain + ['futureKey' => ['a' => 'érték']];
$updatedAffiliate = array_replace($plain, ['validUntil' => $stamp($now + 600)]);
$target = 'localhost:3306/synthetic';
$table = 'wp_options';
$row = static fn(array $option): array => ['option_id' => 17, 'option_value' => serialize($option)];
foreach (['editorial', 'affiliate'] as $first) {
    $second = $first === 'editorial' ? 'affiliate' : 'editorial';
    $inputFor = ['editorial' => $editorial, 'affiliate' => $updatedAffiliate];
    [$firstPlan, $firstValue] = sharity_merchant_offers_option_plan($row($input), $target, $table, $first, $inputFor[$first], $now);
    [$oldSecondPlan] = sharity_merchant_offers_option_plan($row($input), $target, $table, $second, $inputFor[$second], $now);
    $fresh = unserialize($firstValue, ['allowed_classes' => false]);
    $replans = false;
    try {
        sharity_merchant_offers_option_plan($row($fresh), $target, $table, $second, $inputFor[$second], $now, $oldSecondPlan['planSha256']);
    } catch (RuntimeException $error) {
        $replans = $error->getMessage() === 'option_plan_drift';
    }
    check_offer($replans, 'second writer must replan on the updated complete option');
    [$freshPlan, $secondValue] = sharity_merchant_offers_option_plan($row($fresh), $target, $table, $second, $inputFor[$second], $now);
    [$same, $confirmed] = sharity_merchant_offers_option_plan($row($fresh), $target, $table, $second, $inputFor[$second], $now, $freshPlan['planSha256']);
    check_offer($same === $freshPlan && $confirmed === $secondValue
        && unserialize($secondValue, ['allowed_classes' => false]) === $updatedAffiliate + [
            'futureKey' => $input['futureKey'], 'editorialOffer' => $editorial,
        ], 'both writers preserve the other slice and unknown preimage fields');
}
$retired = sharity_merchant_offers_option_compose($input + ['editorialOffer' => $editorial], 'editorial', null, $now);
check_offer($retired === $input, 'retire only removes editorial');
try {
    sharity_merchant_offers_option_compose($input, 'affiliate', $plain + ['editorialOffer' => $editorial], $now);
    throw new LogicException('affiliate must not write editorial');
} catch (RuntimeException $error) {
    check_offer($error->getMessage() === 'invalid_affiliate_snapshot', 'affiliate writer rejects editorial key');
}

echo $GLOBALS['checks'] . " merchant-offers checks passed\n";
