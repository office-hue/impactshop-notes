<?php

// WP-CLI eval-file against the approved isolated database with synthetic owner sessions.
if (!defined('WP_CLI') || !WP_CLI || !function_exists('sharity_ngo_report_stage_config')) {
    exit(77);
}

$stageConfig = sharity_ngo_report_stage_config();
$stageDatabase = getenv('SHARITY_REPORT_SMOKE_DATABASE');
if ($stageConfig === null || !is_string($stageDatabase) || $stageConfig['database'] !== $stageDatabase
    || getenv('SHARITY_REPORT_SMOKE_SYNTHETIC') !== 'YES') {
    WP_CLI::error('Elkülönített szintetikus riportkörnyezet szükséges.');
}
sharity_ngo_report_require_stage_database(sharity_ngo_admin_advice_db(), $stageDatabase);
if (!current_user_can('manage_options')) {
    WP_CLI::error('A WordPress-admin önálló jogosultságának negatív próbájához jelölj ki helyi tesztadmint.');
}
$stageOwnerA = getenv('SHARITY_REPORT_SMOKE_OWNER_A');
$stageOwnerB = getenv('SHARITY_REPORT_SMOKE_OWNER_B');
$stageRevoked = getenv('SHARITY_REPORT_SMOKE_REVOKED');
foreach ([$stageOwnerA, $stageOwnerB, $stageRevoked] as $stageToken) {
    if (!is_string($stageToken) || strlen($stageToken) > 160 || !str_starts_with($stageToken, 'sw_session_')) {
        WP_CLI::error('Három szintetikus munkamenet szükséges privát környezeti változóban.');
    }
}
if (count(array_unique([$stageOwnerA, $stageOwnerB, $stageRevoked])) !== 3) {
    WP_CLI::error('A munkamenetek nem különböznek.');
}

$stageCount = 0;
$stageCall = static function (string $label, string $method, string $path, ?string $token, int $status, ?array $body = null) use (&$stageCount): array {
    $req = new WP_REST_Request($method, '/sharity/v1/ngo-admin/reports' . $path);
    if ($token !== null) {
        $req->set_header('Authorization', 'Bearer ' . $token);
    }
    if ($body !== null) {
        $req->set_header('Content-Type', 'application/json');
        $req->set_body(wp_json_encode($body));
    }
    $response = rest_do_request($req);
    $headers = array_change_key_case($response->get_headers(), CASE_LOWER);
    if ($response->get_status() !== $status || ($headers['cache-control'] ?? null) !== 'private, no-store') {
        WP_CLI::error(sprintf('%s: HTTP %d, várt %d, vagy hiányzó privát fejléc.',
            $label, $response->get_status(), $status));
    }
    $stageCount++;
    return $response->get_data();
};
$stageRequire = static function (bool $ok, string $label) use (&$stageCount): void {
    if (!$ok) WP_CLI::error($label);
    $stageCount++;
};

[$stageA, $stageB] = array_column($stageConfig['participants'], 0);
$stageRequire($stageCall('A scope', 'GET', '', $stageOwnerA, 200)['ngo_id'] === $stageA, 'Téves A képviselet.');
$stageRequire($stageCall('B scope', 'GET', '', $stageOwnerB, 200)['ngo_id'] === $stageB, 'Téves B képviselet.');
$stageCall('WP admin bearer nélkül', 'GET', '', null, 401);
$stageCall('Visszavont munkamenet', 'GET', '', $stageRevoked, 401);
$stageReportId = bin2hex(random_bytes(16));
$stageCollection = '/' . $stageA . '/cases';
$stageReport = $stageCollection . '/' . $stageReportId;
$stageDraft = ['report_id' => $stageReportId, 'period' => '2026-10', 'narrative' => 'Kitalált beszámoló a helyi próbához.'];
$stageCreated = $stageCall('Létrehozás', 'POST', $stageCollection, $stageOwnerA, 201, $stageDraft)['report'];
$stageRequire($stageCreated['version'] === 1 && $stageCreated['state'] === 'draft', 'Váratlan induló állapot.');
$stageCall('Azonos létrehozás', 'POST', $stageCollection, $stageOwnerA, 200, $stageDraft);
$stageCall('Ugyanaz a kulcs más tartalommal', 'POST', $stageCollection, $stageOwnerA, 409, ['narrative' => 'Másik szöveg'] + $stageDraft);
$stageCall('A saját beszámolója', 'GET', $stageReport, $stageOwnerA, 200);
$stageCall('B nem olvashat A scopesoron', 'GET', $stageReport, $stageOwnerB, 404);
$stageCall('B nem találja saját scopesoron sem', 'GET', '/' . $stageB . '/cases/' . $stageReportId, $stageOwnerB, 404);
$stageCall('B nem írhat A scopesoron', 'PATCH', $stageReport, $stageOwnerB, 404, ['version'=>1,'period'=>'2026-10','narrative'=>'Másik civil']);
$stageList = $stageCall('A privát listája', 'GET', $stageCollection, $stageOwnerA, 200)['reports'];
$stageRow = array_values(array_filter($stageList, static fn(array $row) => $row['report_id'] === $stageReportId));
$stageRequire(count($stageRow) === 1 && !array_key_exists('narrative', $stageRow[0])
    && !array_key_exists('grant_hash', $stageRow[0]), 'A lista kivetítése vagy egyedisége hibás.');
$stageCall('Saját szerkesztés', 'PATCH', $stageReport, $stageOwnerA, 200, ['version'=>1,'period'=>'2026-10','narrative'=>'Javított szintetikus szöveg.']);
$stageCall('Elavult változat', 'PATCH', $stageReport, $stageOwnerA, 409, ['version'=>1,'period'=>'2026-10','narrative'=>'Elavult szöveg']);
$stageSubmitted = $stageCall('Beküldés', 'POST', $stageReport . '/submit', $stageOwnerA, 200, ['version'=>2])['report'];
$stageRequire($stageSubmitted['state'] === 'submitted' && $stageSubmitted['version'] === 3, 'Beküldési állapot.');
$stageCall('Beküldés után zárt piszkozat', 'PATCH', $stageReport, $stageOwnerA, 409, ['version'=>3,'period'=>'2026-10','narrative'=>'További szöveg']);
WP_CLI::success(sprintf('A #2524 natív WordPress-próba %d ellenőrzése teljesült.', $stageCount));
