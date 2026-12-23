<?php
declare(strict_types=1);

require __DIR__ . '/report-w2-fixture.test.php';

check_report_stage(!sharity_ngo_report_w3_enabled() && !sharity_ngo_report_company_authority_enabled(),
    'Company reader and writer default closed');
check_report_stage(!function_exists('sharity_ngo_report_messages_bridge_enabled')
    && !function_exists('sharity_ngo_report_cancel_messages'), 'Company package has no Messages bridge');
check_report_stage(sharity_ngo_report_w3_route(new WP_REST_Request(), false)->status === 404,
    'Default-off direct scope handler');

$environment = 'production';
define('SHARITY_NGO_REPORT_W3_SYNTHETIC', true);
define('SHARITY_NGO_REPORT_W3_AUTHORITY_SYNTHETIC', true);
check_report_stage(!sharity_ngo_report_w3_enabled() && !sharity_ngo_report_company_authority_enabled(),
    'Production rejects both synthetic gates');
check_report_stage(sharity_ngo_report_w3_route(new WP_REST_Request(), true)->status === 404,
    'Production direct annual handler remains closed');

$environment = 'staging';
$routes = [];
foreach ($register as $callback) {
    $callback();
}
check_report_stage(count($routes) === 22, 'Company scope and annual add exactly two route patterns');
foreach (['scope', 'annual'] as $operation) {
    check_report_stage(($routes['/company-reports/' . $operation]['methods'] ?? null) === 'GET',
        'Company report route only accepts GET');
}
check_report_stage(sharity_ngo_report_company_authority_enabled(), 'Exact synthetic authority can open in its fixture');
check_report_stage(sharity_ngo_report_w3_year(['year' => '2026']) === 2026
    && sharity_ngo_report_w3_year(['year' => '2026', 'company_id' => 'ignored']) === null,
    'The caller can select only the year');

$company = str_repeat('a', 32);
$subject = ['subject_ref' => 'fixture-owner-a', 'owner_grant_hash' => str_repeat('e', 64)];
$grant = $subject + ['active' => true, 'company_id' => $company, 'year' => 2026,
    'grant_revision' => 2, 'ngo_ids' => ['42']];
$scope = sharity_ngo_report_w3_scope([$grant], $subject, 2026);
check_report_stage($scope === ['ok' => true, 'company_id' => $company, 'year' => 2026,
    'designated' => true, 'grant_revision' => 2, 'ngo_ids' => ['42']], 'Exact scope DTO');
check_report_stage(sharity_ngo_report_w3_scope([$grant, $grant], $subject, 2026) === null
    && sharity_ngo_report_w3_scope([['active' => false] + $grant], $subject, 2026) === null
    && sharity_ngo_report_w3_scope([$grant], ['owner_grant_hash' => 'other'] + $subject, 2026) === null,
    'Scope rejects ambiguous, revoked and foreign grants');

$snapshot = ['company_id' => $company, 'year' => 2026, 'grant_revision' => 2,
    'snapshot_id' => str_repeat('f', 32), 'generated_at' => '2026-12-22T08:00:00Z', 'jobs' => []];
check_report_stage(sharity_ngo_report_w3_annual($scope, [$snapshot]) === [
    'ok' => true, 'company_id' => $company, 'grant_revision' => 2,
    'report' => ['ok' => true, 'version' => 1, 'year' => 2026, 'snapshot_id' => str_repeat('f', 32),
        'generated_at' => '2026-12-22T08:00:00Z', 'rows' => []],
], 'Exact annual DTO');
foreach ([[['grant_revision' => 1] + $snapshot], [$snapshot, $snapshot],
    [['generated_at' => '2026-02-31T08:00:00Z'] + $snapshot]] as $fixture) {
    $rejected = false;
    try {
        sharity_ngo_report_w3_annual($scope, $fixture);
    } catch (RuntimeException) {
        $rejected = true;
    }
    check_report_stage($rejected, 'Annual never falls back to stale, ambiguous or malformed data');
}

printf("Packaged closed W2/W3 contract: %d checks OK\n", $checks);
