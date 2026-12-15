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


echo $GLOBALS['checks'] . " merchant-offers checks passed\n";
