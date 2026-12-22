<?php
declare(strict_types=1);

require __DIR__ . '/report-stage-contract.test.php';

$environment = 'staging';
if (!defined('SHARITY_NGO_REPORT_W1_SYNTHETIC')) {
    define('SHARITY_NGO_REPORT_W1_SYNTHETIC', true);
}
check_report_stage(!sharity_ngo_report_w2_enabled(), 'W2 defaults off');
define('SHARITY_NGO_REPORT_W2_SYNTHETIC', true);
$environment = 'production';
check_report_stage(!sharity_ngo_report_w2_enabled(), 'Production refuses W2');
$environment = 'staging';
$routes = [];
foreach ($register as $cb) {
    $cb();
}
check_report_stage(count($routes) === 20, 'Exact W2 route additions');
foreach ([
    '/ngo-card/impact' => ['GET'],
    $detail . '/publication' => ['GET'],
    $detail . '/publication/approve' => ['POST'],
    $detail . '/publication/withdraw' => ['POST'],
] as $path => $methods) {
    $registered = $routes[$path] ?? [];
    $actual = isset($registered['methods']) ? [$registered['methods']] : array_column($registered, 'methods');
    check_report_stage($actual === $methods, 'Exact W2 method ' . $path);
}

$now = strtotime('2026-12-22 07:00:00 UTC');
$item = ['publication_id' => str_repeat('a', 32), 'period' => '2026-10', 'state' => 'published',
    'classification' => 'ngo_reported', 'summary' => 'A szervezet 12 illusztrációs készlet átadásáról számolt be.',
    'issued_at' => '2026-12-22 06:00:00', 'expires_at' => '2026-12-23 06:00:00',
    'publication_version' => '3', 'report_id' => 'private id', 'evidence' => 'private receipt'];
$public = sharity_ngo_report_w2_public_item($item, $now);
check_report_stage(array_keys($public) === ['publication_id', 'period', 'audience', 'status', 'classification', 'summary',
    'issued_at', 'expires_at', 'revision'], 'Exact public allowlist');
check_report_stage($public['revision'] === 3 && $public['status'] === 'published'
    && $public['issued_at'] === '2026-12-22T06:00:00Z' && $public['audience'] === 'public', 'Public item types');
foreach ([['state' => 'held'], ['state' => 'ready'], ['state' => 'withdrawn'],
    ['expires_at' => '2026-12-22 07:00:00'], ['issued_at' => '2026-12-22 07:00:01']] as $change) {
    check_report_stage(sharity_ngo_report_w2_public_item($change + $item, $now) === null, 'Non-current item is hidden');
}
foreach ([['summary' => '<a>html</a>'], ['summary' => "\xff"], ['summary' => "text\nsource"],
    ['summary' => str_repeat('á', 601)], ['issued_at' => '2026-02-31 06:00:00'],
    ['publication_version' => '4294967295'], ['publication_version' => '03'], ['classification' => 'unknown']] as $change) {
    try {
        sharity_ngo_report_w2_public_item($change + $item, $now);
        throw new LogicException('Invalid row was exposed.');
    } catch (RuntimeException $expected) {
        check_report_stage(true, 'Invalid row fails closed');
    }
}
$approval = ['request_id' => str_repeat('a', 32), 'report_version' => 2,
    'publication_version' => 2, 'preview_digest' => str_repeat('b', 64)];
check_report_stage(sharity_ngo_report_w2_input(json_encode($approval), 'application/json; charset=utf-8', 'approve') !== null,
    'Approval accepts JSON object key order');
foreach ([['report_version' => '2'], ['publication_version' => 4294967295], ['summary' => 'injected'],
    ['preview_digest' => str_repeat('B', 64)], ['request_id' => 'invalid']] as $change) {
    check_report_stage(sharity_ngo_report_w2_input(json_encode($change + $approval), 'application/json', 'approve') === null,
        'Invalid approval denied');
}
$withdraw = ['publication_id' => str_repeat('a', 32), 'publication_version' => 3, 'request_id' => str_repeat('b', 32)];
check_report_stage(sharity_ngo_report_w2_input(json_encode($withdraw), 'application/json', 'withdraw') !== null, 'Exact withdrawal input');
check_report_stage(sharity_ngo_report_w2_input(json_encode($withdraw + ['audience' => 'company:a']), 'application/json', 'withdraw') === null,
    'Withdrawal accepts no audience override');

$reviewRow = [
    'report_version' => '2', 'publication_version' => '2', 'publication_id' => str_repeat('a', 32),
    'slug' => 'fixture', 'period' => '2026-10', 'classification' => 'ngo_reported', 'summary' => 'Fiktív kivonat.',
    'expires_at' => '2026-12-23 06:00:00', 'reviewed_by' => '1',
];
$operatorKeys = ['42', 101, str_repeat('b', 64), str_repeat('c', 32)];
$ownerKeys = [42, 101, str_repeat('b', 64), str_repeat('c', 32)];
$operatorDigest = sharity_ngo_report_w2_preview_digest($operatorKeys, $reviewRow);
check_report_stage($operatorDigest === sharity_ngo_report_w2_preview_digest($ownerKeys, $reviewRow),
    'CLI and REST agree on numeric scope IDs');
check_report_stage($operatorDigest !== sharity_ngo_report_w2_preview_digest([99, ...array_slice($ownerKeys, 1)], $reviewRow),
    'Publication digest rejects a different NGO');
$report = ['version' => 2, 'state' => 'submitted'];
$private = sharity_ngo_report_w2_view($report, null);
check_report_stage($private === ['report_version' => 2, 'publication_version' => 1, 'state' => 'pending_review'], 'Initial review state');
$previous = ['report_version' => 2, 'publication_version' => 3, 'state' => 'published',
    'expires_at' => gmdate('Y-m-d H:i:s', time() + 60), 'publication_id' => str_repeat('d', 32)];
check_report_stage(sharity_ngo_report_w2_view(['version' => 3] + $report, $previous)['state'] === 'pending_review',
    'A newer case does not inherit the previous publication');

$held = ['state' => 'held', 'preview_digest' => $operatorDigest] + $reviewRow;
check_report_stage(sharity_ngo_report_w2_view($report, $held) === [
    'report_version' => 2, 'publication_version' => 2, 'state' => 'held',
], 'Held reports cannot expose approval fields');
foreach ([
    ['report_version' => '3'],
    ['publication_version' => '3'],
    ['summary' => 'Másik fiktív kivonat.'],
    ['classification' => 'confirmed_support'],
] as $change) {
    check_report_stage(sharity_ngo_report_w2_preview_digest($ownerKeys, $change + $reviewRow) !== $operatorDigest,
        'Approval digest changes with report, publication or excerpt');
}

$fixtureReport = [
    'id' => 'fixture-report',
    'ngo' => 'fixture-ngo',
    'program' => 'fixture-program',
    'period' => '2026-10',
    'observation' => 'fixture-observation',
    'revision' => 1,
    'note' => 'PRIVATE-FIXTURE',
    'facts' => [
        'delivered' => ['value' => 12, 'unit' => 'kg', 'period' => '2026-10',
            'observation' => 'fixture-observation', 'confirmed' => true],
    ],
];
$actor = static fn(string $role): array => [
    'id' => 'fixture-' . $role, 'role' => $role, 'ngo' => 'fixture-ngo', 'active' => true,
];
$deny = static function (callable $call, string $reason): void {
    try {
        $call();
    } catch (InvalidArgumentException $exception) {
        check_report_stage($exception->getMessage() === $reason, 'Review rejected: ' . $reason);
        return;
    }
    throw new LogicException('Review must reject: ' . $reason);
};
$ngo = $actor('ngo');
$draft = sharity_report_start($fixtureReport, $ngo, []);
$submitted = sharity_report_step($draft, $ngo, $draft['version'], 'submit');
$screen = static fn(string $decision): array => sharity_report_step(
    $submitted, $actor('check'), $submitted['version'], 'screen', ['decision' => $decision]
);
$approvePublic = [
    'audience' => 'public', 'reviewed_digest' => sharity_report_fingerprint($fixtureReport, 'public'),
];
$deny(fn() => $screen('incomplete'), 'incomplete_check');
$deny(fn() => sharity_report_step($submitted, $ngo, $submitted['version'], 'screen', ['decision' => 'clear']),
    'forbidden');
$ready = $screen('clear');
check_report_stage($ready['state'] === 'ready' && sharity_report_view($ready, []) === null,
    'A trusted clear reaches ready without staff but still requires NGO approval');
$deny(fn() => sharity_report_step($ready, $ngo, $submitted['version'], 'approve', $approvePublic), 'stale_case');
$deny(fn() => sharity_report_step($ready, $ngo, $ready['version'], 'approve',
    ['reviewed_digest' => str_repeat('0', 64)] + $approvePublic), 'preview_changed');
$released = sharity_report_step($ready, $ngo, $ready['version'], 'approve', $approvePublic);
$anonymous = sharity_report_view($released, []);
check_report_stage(($anonymous['delivered_kg'] ?? null) === 12 && !str_contains(json_encode($anonymous), 'PRIVATE-FIXTURE'),
    'Exact NGO approval enables the anonymous projection without a staff step');
$revoked = sharity_report_step($released, $ngo, $released['version'], 'withdraw', ['audience' => 'public']);
check_report_stage(sharity_report_view($revoked, []) === null, 'Automatic projection is removed by withdrawal');
foreach (['privacy', 'inconsistent', 'rights'] as $decision) {
    $exception = $screen($decision);
    check_report_stage($exception['state'] === 'review' && sharity_report_view($exception, []) === null,
        'Flagged reports stay private until resolved');
    $deny(fn() => sharity_report_step($exception, $ngo, $exception['version'], 'approve', $approvePublic), 'not_ready');
}
$deny(fn() => sharity_report_step($exception, $ngo, $exception['version'], 'resolve', ['decision' => 'false_alarm']),
    'forbidden');
$resolved = sharity_report_step($exception, $actor('reviewer'), $exception['version'], 'resolve',
    ['decision' => 'false_alarm']);
check_report_stage($resolved['state'] === 'ready' && sharity_report_view($resolved, []) === null,
    'A staff false-alarm decision still requires NGO approval');

printf("Packaged W2 fixture contract including W0/W1: %d checks OK\n", $checks);
