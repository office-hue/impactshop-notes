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


// Sales transport fixtures and an independent, explicitly synthetic operator approval.
$catalogFixture = json_decode('[{"coverage":"complete","expectedSources":["deals"],"mode":"snapshot","offers":[{"benefitText":"Summer sale","bindingRef":"demo-binding","campaignId":"c1","conditionsText":"All visitors","endsAt":"2030-01-05T00:00:00Z","id":"one","kind":"sale","market":"HU","merchantKey":"demo","merchantName":"Demo","redeemMode":"automatic","sourceKeys":["deals"],"sourceUrl":"https://demo.example/item","startsAt":"2030-01-01T00:00:00Z"}],"periodEnd":"2030-01-03T08:00:00Z","previousVersion":null,"revocations":[],"schemaVersion":2,"sourceVersion":"10cc7f9ca23b661988b6ad27280a8302cd35a62f2f4e727cd03b39158e568be3","sources":[{"checkedAt":"2030-01-03T08:00:00Z","count":1,"sourceKey":"deals","status":"complete","type":"snapshot","validUntil":"2030-01-04T08:00:00Z","version":"a1"}]},{"mode":"revoke","periodEnd":"2030-01-03T08:10:00Z","previousVersion":"10cc7f9ca23b661988b6ad27280a8302cd35a62f2f4e727cd03b39158e568be3","revocations":[{"campaignId":"c1","market":"HU","merchantKey":"demo","revokedAt":"2030-01-03T08:09:00Z"}],"schemaVersion":2,"sourceVersion":"a4456aa0bbe4d6428ed39fa91a563a4b50b5356b9ce7f7b8f66bab683066e943"}]', true, 32, JSON_THROW_ON_ERROR);
[$catalogSnapshot, $catalogWithdrawal] = $catalogFixture;
$catalogNow = strtotime('2030-01-03T08:10:00Z');
$approval = [
    'authorityExpiresAt' => '2030-01-04T08:00:00Z',
    'authorityVersion' => str_repeat('a',64),
    'expectedSources' => ['deals'],
    'bindings' => ['demo-binding' => ['merchantKey'=>'demo', 'merchantName'=>'Demo',
        'host'=>'demo.example', 'sourceKeys'=>['deals'], 'publicCode'=>true]],
];
$approvalFolder = sys_get_temp_dir().'/coupon-approval-'.bin2hex(random_bytes(8));
check_offer(mkdir($approvalFolder,0700), 'temporary operator directory');
$approvalFile = realpath($approvalFolder).'/approval.json';
try {
    foreach ([$catalogSnapshot, $catalogWithdrawal] as $package) {
        $proof = $approval + ['mode'=>$package['mode'], 'periodEnd'=>$package['periodEnd'],
            'sourceVersion'=>$package['sourceVersion'], 'sha256'=>hash('sha256',sharity_merchant_catalog_json($package)),
            'approvedUntil'=>'2030-01-03T08:20:00Z'];
        $umask = umask(0077);
        file_put_contents($approvalFile,sharity_merchant_catalog_json($proof));
        umask($umask);
        $verified = sharity_merchant_catalog_approval($approvalFile,$package,$catalogNow);
        check_offer($verified['sha256']===$proof['sha256'],'separate approval matches exact bytes');
        foreach ([array_replace($package,['periodEnd'=>'2030-01-03T08:12:00Z']),array_replace($package,['mode'=>'other'])] as $other) {
            try {
                sharity_merchant_catalog_approval($approvalFile,$other,$catalogNow);
                throw new LogicException('approval reused for another package');
            } catch (RuntimeException $error) { check_offer($error->getMessage()==='catalog_approval_mismatch','reject unrelated package'); }
        }
        try {
            sharity_merchant_catalog_approval($approvalFile,$package,$catalogNow+600);
            throw new LogicException('expired approval accepted');
        } catch (RuntimeException $error) { check_offer($error->getMessage()==='catalog_approval_mismatch','expired approval denied'); }
    }
} finally {
    if (is_file($approvalFile)) { unlink($approvalFile); }
    rmdir($approvalFolder);
}
$catalogBefore = ['schemaVersion'=>1, 'editorialOffer'=>['marker'=>'retain']];
$planRow = ['option_id'=>7, 'option_value'=>serialize($catalogBefore)];
$catalogPlan = static fn($row, $package, $at, $approved = null) =>
    sharity_merchant_offers_option_plan($row, 'fixture', 'wp_options', 'catalog', $package, $at, null, $approved);
[$receipt, $value] = $catalogPlan($planRow, $catalogSnapshot, $catalogNow, $approval);
check_offer($receipt['sha256'] === '5b10398d02304adb57ab1d86500e61930c774964a184db52f78a0219a989aeae', 'canonical snapshot bytes');
$accepted = unserialize($value, ['allowed_classes'=>false]);
check_offer($accepted['editorialOffer'] === $catalogBefore['editorialOffer'], 'editorial retained');
check_offer(sharity_shopping_merchant_offers_public_projection($accepted, $catalogNow)['status']==='available', 'v1 projection');
$planRow['option_value'] = $value;
[, $replay] = $catalogPlan($planRow, $catalogSnapshot, $catalogNow, $approval);
check_offer($replay === $value, 'same package no change');
[$receipt, $value] = $catalogPlan($planRow, $catalogWithdrawal, $catalogNow);
check_offer($receipt['sha256'] === 'ca5368c31c33e42c67a0e75b1af305c6cc6e3db063adaf1c50d574c6a249b073', 'canonical revocation bytes');
$withdrawn = unserialize($value, ['allowed_classes'=>false]);
check_offer($withdrawn['catalog']['offers'] === [] && $withdrawn['offers'] === [], 'revoked from both readers');
check_offer($withdrawn['validUntil'] === $accepted['validUntil'] && $withdrawn['catalog']['periodEnd'] === $accepted['catalog']['periodEnd'], 'withdrawal cannot extend validity');
$planRow['option_value'] = $value;
[, $repeatedWithdrawal] = $catalogPlan($planRow, $catalogWithdrawal, $catalogNow);
check_offer($repeatedWithdrawal === $value, 'withdrawal replay preserves the accepted state');
foreach ([$catalogSnapshot, array_replace($catalogWithdrawal,['periodEnd'=>'2030-01-03T08:11:00Z'])] as $late) {
    try {
        $catalogPlan($planRow, $late, $catalogNow+120, $approval);
        throw new LogicException('old packet accepted');
    } catch (RuntimeException $e) { check_offer(true, 'late or changed packet denied'); }
}
foreach (['2030-01-03T15:14:59Z'=>'complete','2030-01-03T15:15:00Z'=>'partial',
    '2030-01-04T08:15:00Z'=>'partial'] as $date=>$coverage) {
    check_offer(sharity_merchant_catalog_coverage($accepted['catalog'],strtotime($date)) === $coverage,'Budapest scheduled round');
}
check_offer(sharity_shopping_merchant_offers_public_projection($accepted, strtotime('2030-01-03T15:15:00Z'))['status']==='unavailable','missing round does not show false zero');
$altered = $accepted;
$altered['catalog']['offers'] = [];
check_offer(sharity_shopping_merchant_offers_public_projection($altered, $catalogNow)['status']==='unavailable',
    'inconsistent catalog cannot revive the old view');
try {
    $catalogPlan(['option_id'=>7,'option_value'=>serialize($altered)], $catalogWithdrawal, $catalogNow);
    throw new LogicException('invalid catalog predecessor accepted');
} catch (RuntimeException $error) {
    check_offer($error->getMessage()==='catalog_invalid_preimage','invalid catalog predecessor rejected');
}
$partial = $catalogSnapshot;
$partial['periodEnd'] = '2030-01-03T08:11:00Z';
$partial['previousVersion'] = $catalogSnapshot['sourceVersion'];
$partial['coverage'] = 'partial';
$partial['sources'][0]['status'] = 'temporary';
unset($partial['sourceVersion']);
$partial['sourceVersion'] = hash('sha256', sharity_merchant_catalog_json($partial));
$planRow['option_value'] = serialize($accepted);
[, $partialValue] = $catalogPlan($planRow, $partial, $catalogNow+120, $approval);
$partialAccepted = unserialize($partialValue, ['allowed_classes'=>false]);
check_offer($partialAccepted['catalog']['offers'] === $accepted['catalog']['offers'] && !$partialAccepted['complete'], 'temporary previous data retained for v2 only');
foreach (['startsAt','benefitText'] as $field) {
    $changed = $partial;
    $changed['offers'][0][$field] = $field === 'startsAt' ? '2030-01-02T00:00:00Z' : 'different';
    unset($changed['sourceVersion']);
    $changed['sourceVersion'] = hash('sha256', sharity_merchant_catalog_json($changed));
    try {
        $catalogPlan($planRow, $changed, $catalogNow+120, $approval);
        throw new LogicException('changed fallback accepted');
    } catch (RuntimeException $e) { check_offer($e->getMessage()==='catalog_fallback_offer', 'fallback must match'); }
}
$legacyFour = $plain;
$legacyFour['offers'] = [];
for ($i=0; $i<4; $i++) {
    $legacyFour['offers'][] = array_replace($plainOffer, ['id'=>'legacy-'.$i]);
}
$firstPartial = $catalogSnapshot;
$firstPartial['coverage'] = 'partial';
$firstPartial['expectedSources'][] = 'missing';
$firstPartial['sources'][] = ['sourceKey'=>'missing','type'=>'newsletter','version'=>null,'status'=>'missing',
    'checkedAt'=>null,'validUntil'=>null,'count'=>0];
unset($firstPartial['sourceVersion']);
$firstPartial['sourceVersion'] = hash('sha256',sharity_merchant_catalog_json($firstPartial));
$auth = array_replace($approval,['expectedSources'=>$firstPartial['expectedSources'],
    'legacySha256'=>hash('sha256',serialize($legacyFour))]);
$prepared = sharity_merchant_catalog_receive($legacyFour,$firstPartial,$now,$auth);
check_offer(sharity_shopping_merchant_offers_public_projection($prepared,$now) === $project($legacyFour,$now),
    'partial first handoff retains the exact four approved v1 offers');
check_offer(sharity_shopping_merchant_offers_public_projection($prepared,strtotime($legacyFour['validUntil'])) === $unavailable,
    'approval cannot extend the v1 deadline');
$auth['legacySha256'] = str_repeat('0',64);
try {
    sharity_merchant_catalog_receive($legacyFour,$firstPartial,$now,$auth);
    throw new LogicException('incorrect predecessor accepted');
} catch (RuntimeException $error) {
    check_offer($error->getMessage()==='catalog_legacy_approval_required','different predecessor denied');
}
$revoke = $catalogWithdrawal;
$revoke['periodEnd'] = '2030-01-03T12:00:00Z';
$revoke['previousVersion'] = $firstPartial['sourceVersion'];
$revoke['revocations'][0]['merchantKey'] = $plainOffer['merchantKey'];
unset($revoke['sourceVersion']);
$revoke['sourceVersion'] = hash('sha256',sharity_merchant_catalog_json($revoke));
$removed = sharity_merchant_catalog_receive($prepared,$revoke,$now,null);
check_offer(sharity_shopping_merchant_offers_public_projection($removed,$now)['offers']===[],'revoked merchant excluded from retained legacy');
// A fresh, independently approved list can replace an expired v1 without touching v2.
$renewAt = strtotime('2030-01-04T00:01:00Z');
$priorOption = $prepared + ['editorialOffer'=>$editorial];
$replacement = array_replace($plain, [
    'checkedAt'=>'2030-01-04T00:00:30Z','validUntil'=>'2030-01-04T12:00:00Z',
    'offers'=>[array_replace($plainOffer,['endsAt'=>'2030-01-04T14:00:00Z'])],
]);
$renewProof = static fn(array $prior, array $list): array => [
    'mode'=>'renew-v1','approvedUntil'=>'2030-01-04T00:05:00Z','authorityVersion'=>str_repeat('b',64),
    'beforeSha256'=>hash('sha256',serialize($prior)), 'sha256'=>hash('sha256',sharity_merchant_catalog_json($list)),
];
$renew = static fn(array $prior, array $list, ?array $proof, ?string $expected = null) =>
    sharity_merchant_offers_option_plan($row($prior),$target,$table,'renew-v1',$list,$renewAt,$expected,$proof);
$permit = $renewProof($priorOption,$replacement);
[$plan,$bytes] = $renew($priorOption,$replacement,$permit);
$renewed = unserialize($bytes,['allowed_classes'=>false]);
check_offer($renew($priorOption,$replacement,$permit,$plan['planSha256'])===[$plan,$bytes],'repeat exact renewal plan');
check_offer($plan['beforeSha256']===$permit['beforeSha256'] && $plan['sha256']===$permit['sha256']
    && $plan['afterSha256']===hash('sha256',$bytes),'renewal binds both input and output');
check_offer(sharity_merchant_catalog_matches($renewed) && $renewed['editorialOffer']===$editorial,
    'renewal keeps editorial slice and valid digest');
check_offer(array_diff_key($renewed['catalog'],['legacyDigest'=>1])===array_diff_key($prepared['catalog'],['legacyDigest'=>1]),
    'all v2 state except the dependent digest remains byte-identical');
check_offer(sharity_shopping_merchant_offers_public_projection($renewed,$renewAt)['offers']===$replacement['offers'],
    'only the renewed offer is visible');
check_offer(sharity_shopping_merchant_offers_public_projection($renewed,strtotime($replacement['validUntil']))['status']==='unavailable',
    'renewal expires at the new review deadline');
$rejectRenew = static function(callable $run, string $reason):void {
    try { $run(); } catch (RuntimeException $error) {
        check_offer($error->getMessage()===$reason,'renewal denies '.$reason);
        return;
    }
    throw new LogicException('unexpected renewal');
};
$rejectRenew(static fn()=>$renew($priorOption,$replacement,null),'renewal_approval_mismatch');
$rejectRenew(static fn()=>$renew($renewed,$replacement,$permit),'renewal_approval_mismatch');
$rejectRenew(static fn()=>$renew($priorOption,$replacement,array_replace($permit,['approvedUntil'=>'2030-01-04T00:01:00Z'])),
    'renewal_approval_mismatch');
$rejectRenew(static fn()=>$renew($priorOption,$replacement,array_replace($permit,['authorityVersion'=>null])),
    'renewal_approval_mismatch');
$rejectRenew(static fn()=>$renew($priorOption,$replacement,array_replace($permit,['sha256'=>str_repeat('0',64)])),
    'renewal_approval_mismatch');
$rejectRenew(static fn()=>$renew($priorOption,$replacement,array_replace($permit,['approvedUntil'=>'2030-01-04T00:06:00Z']),$plan['planSha256']),
    'option_plan_drift');
$rejectRenew(static fn()=>$renew($removed,$replacement,$renewProof($removed,$replacement)),'renewal_revoked_merchant');
$rejectRenew(static fn()=>$renew($accepted,$replacement,$renewProof($accepted,$replacement)),'renewal_predecessor_invalid');
$rejectRenew(static fn()=>$renew($altered,$replacement,$renewProof($altered,$replacement)),'renewal_predecessor_invalid');
$rejectRenew(static fn()=>sharity_merchant_offers_option_compose($prepared,'affiliate',$replacement,$renewAt),'catalog_managed');
foreach ([
    ['checkedAt'=>$plain['checkedAt']],['validUntil'=>'2030-01-06T00:00:00Z'],
    ['offers'=>[$plainOffer]],['offers'=>[]],['approvedSources'=>[]],['complete'=>false],
] as $change) {
    $bad = array_replace($replacement,$change);
    $rejectRenew(static fn()=>$renew($priorOption,$bad,$renewProof($priorOption,$bad)),'renewal_snapshot_invalid');
}
$bad = $replacement + ['catalog'=>[]];
$rejectRenew(static fn()=>$renew($priorOption,$bad,$renewProof($priorOption,$bad)),'catalog_fields');
// Two independent sources, neither of which can change during an automatic renewal.
$secondSource = array_replace($plainSource, [
    'merchantKey' => 'second-shop', 'merchantName' => 'Second shop',
    'merchantHost' => 'second.example', 'sourceUrl' => 'https://second.example/deals',
]);
$secondOffer = array_replace($replacement['offers'][0], [
    'id' => 'second-offer', 'merchantKey' => $secondSource['merchantKey'],
    'merchantName' => $secondSource['merchantName'], 'sourceUrl' => $secondSource['sourceUrl'],
]);
$two = array_replace($replacement, [
    'approvedSources' => [$plainSource, $secondSource],
    'offers' => [$replacement['offers'][0], $secondOffer],
]);
$oldTwo = array_replace($two, ['checkedAt' => $plain['checkedAt'], 'validUntil' => $plain['validUntil']]);
$twoApproval = array_replace($approval, [
    'expectedSources' => $firstPartial['expectedSources'], 'legacySha256' => hash('sha256', serialize($oldTwo)),
]);
$twoPrior = sharity_merchant_catalog_receive($oldTwo, $firstPartial, $now, $twoApproval) + ['editorialOffer' => $editorial];
$twoPermit = $renewProof($twoPrior, $two);
$registry = [
    'authorityVersion' => $twoPermit['authorityVersion'], 'authorityExpiresAt' => $two['authorityExpiresAt'],
    'approvedSources' => $two['approvedSources'],
];
$checkTwo = static fn(array $prior, array $list, array $permission, array $sourceList) =>
    sharity_merchant_renewal_check($row($prior), $list, $permission, $sourceList, $renewAt);
check_offer($checkTwo($twoPrior, $two, $twoPermit, $registry), 'independent renewal accepted');
[$twoPlan, $twoBytes] = $renew($twoPrior, $two, $twoPermit);
$twoAfter = unserialize($twoBytes, ['allowed_classes' => false]);
check_offer(!$checkTwo($twoAfter, $two, $twoPermit, $registry), 'duplicate is a no-op');
check_offer($twoAfter['editorialOffer'] === $editorial && sharity_merchant_catalog_matches($twoAfter)
    && array_diff_key($twoAfter['catalog'], ['legacyDigest' => true]) === array_diff_key($twoPrior['catalog'], ['legacyDigest' => true]),
    'retained catalog and editorial are preserved');

$invalidLists = [
    'incomplete' => ['complete' => false],
    'removed offer' => ['offers' => [$two['offers'][0]]],
    'repeated offer' => ['offers' => [$two['offers'][0], $two['offers'][0]]],
    'extra offer' => ['offers' => [...$two['offers'], $plainOffer]],
    'missing source' => ['approvedSources' => [$plainSource]],
    'different source on same host' => ['approvedSources' => [$plainSource, array_replace($secondSource, ['sourceUrl' => 'https://second.example/other'])]],
    'changed terms' => ['offers' => [$two['offers'][0], array_replace($secondOffer, ['kind' => 'coupon'])]],
    'future' => ['checkedAt' => '2030-01-04T00:01:01Z'],
    'expired at boundary' => ['validUntil' => '2030-01-04T00:01:00Z'],
    'past authority' => ['validUntil' => '2030-01-06T00:00:00Z'],
];
foreach ($invalidLists as $label => $delta) {
    $changed = array_replace($two, $delta);
    try {
        $checkTwo($twoPrior, $changed, $renewProof($twoPrior, $changed), $registry);
        throw new LogicException('unexpected automatic approval: ' . $label);
    } catch (RuntimeException $error) {
        check_offer(in_array($error->getMessage(), ['renewal_scope_mismatch', 'renewal_authority_invalid'], true), $label);
    }
}
$rejectRenew(static fn() => $checkTwo($twoPrior, $two, $twoPermit, array_replace($registry, ['authorityVersion' => str_repeat('c', 64)])),
    'renewal_authority_invalid');
$rejectRenew(static fn() => $checkTwo($twoPrior, $two, $twoPermit, array_replace($registry, ['approvedSources' => [$plainSource]])),
    'renewal_scope_mismatch');
$rejectRenew(static fn() => $checkTwo($twoPrior, $two, array_replace($twoPermit, ['beforeSha256' => str_repeat('0', 64)]), $registry),
    'renewal_predecessor_changed');
$rejectRenew(static fn() => $checkTwo($twoPrior, $two, array_replace($twoPermit, ['sha256' => str_repeat('0', 64)]), $registry),
    'renewal_authority_invalid');
$rejectRenew(static fn() => $checkTwo($twoPrior, $two, array_replace($twoPermit, ['approvedUntil' => $two['checkedAt']]), $registry),
    'renewal_authority_invalid');
foreach ([$oldTwo['checkedAt'], '2030-01-03T10:00:00Z'] as $timestamp) {
    $stale = array_replace($two, ['checkedAt' => $timestamp]);
    $rejectRenew(static fn() => $checkTwo($twoPrior, $stale, $renewProof($twoPrior, $stale), $registry),
        'renewal_snapshot_invalid');
}
$twoRevoked = sharity_merchant_catalog_receive($twoPrior, $revoke, $now, null);
$rejectRenew(static fn() => $renew($twoRevoked, $two, $renewProof($twoRevoked, $two)), 'renewal_revoked_merchant');
echo $GLOBALS['checks'] . " merchant-offers checks including v2 passed\n";
