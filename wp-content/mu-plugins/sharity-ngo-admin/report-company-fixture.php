<?php

function sharity_ngo_report_w3_enabled(): bool
{
    return defined('SHARITY_NGO_REPORT_W3_SYNTHETIC') && SHARITY_NGO_REPORT_W3_SYNTHETIC === true
        && defined('DB_NAME') && sharity_ngo_report_stage_database(DB_NAME)
        && in_array(wp_get_environment_type(), ['local', 'staging'], true);
}

function sharity_ngo_report_w3_year(array $query): ?int
{
    $year = $query['year'] ?? null;
    return array_keys($query) === ['year'] && is_string($year) && preg_match('/\A[1-9][0-9]{3}\z/', $year)
        ? (int) $year : null;
}

function sharity_ngo_report_w3_fixture(mysqli $db): array
{
    global $wpdb;
    $table = $wpdb->prefix . 'options';
    $raw = sharity_ngo_admin_advice_rows($db,
        "SELECT option_value FROM {$table} WHERE option_name = 'sharity_ngo_report_w3_fixture' FOR UPDATE");
    $value = $raw[0]['option_value'] ?? '';
    if (!is_string($value) || strlen($value) > 262144) {
        throw new RuntimeException('Invalid company report fixture.');
    }
    $fixture = json_decode($value, true, 32, JSON_THROW_ON_ERROR);
    if (!is_array($fixture) || ($fixture['database'] ?? null) !== DB_NAME
        || !is_array($fixture['grants'] ?? null) || !array_is_list($fixture['grants'])
        || !is_array($fixture['snapshots'] ?? null) || !array_is_list($fixture['snapshots'])) {
        throw new RuntimeException('Invalid company report fixture.');
    }
    return $fixture;
}

function sharity_ngo_report_w3_scope(array $grants, array $session, int $year): ?array
{
    $current = null;
    foreach ($grants as $grant) {
        if (!is_array($grant) || ($grant['subject_ref'] ?? null) !== $session['subject_ref']
            || ($grant['owner_grant_hash'] ?? null) !== $session['owner_grant_hash']
            || ($grant['year'] ?? null) !== $year || ($grant['active'] ?? null) !== true) {
            continue;
        }
        if ($current !== null) {
            return null;
        }
        $company = $grant['company_id'] ?? null;
        $ids = $grant['ngo_ids'] ?? null;
        $revision = $grant['grant_revision'] ?? null;
        if (!is_string($company) || !preg_match('/\A[a-f0-9]{32}\z/', $company)
            || !is_int($revision) || $revision < 1 || $revision > 9007199254740991
            || !is_array($ids) || !array_is_list($ids)
            || array_filter($ids, static fn($id) => !is_string($id) || !preg_match('/\A[1-9][0-9]{0,19}\z/', $id))
            || count(array_unique($ids)) !== count($ids)) {
            throw new RuntimeException('Invalid company report authority.');
        }
        sort($ids, SORT_STRING);
        $current = ['ok' => true, 'company_id' => $company, 'year' => $year,
            'designated' => true, 'grant_revision' => $revision, 'ngo_ids' => $ids];
    }
    return $current;
}

function sharity_ngo_report_w3_annual(array $scope, array $snapshots): array
{
    $snapshot = null;
    foreach ($snapshots as $candidate) {
        if (is_array($candidate) && ($candidate['company_id'] ?? null) === $scope['company_id']
            && ($candidate['year'] ?? null) === $scope['year']
            && ($candidate['grant_revision'] ?? null) === $scope['grant_revision']) {
            if ($snapshot !== null) {
                throw new RuntimeException('Ambiguous company report fixture snapshot.');
            }
            $snapshot = $candidate;
        }
    }
    $id = $snapshot['snapshot_id'] ?? null;
    $timestamp = $snapshot['generated_at'] ?? null;
    $generated = is_string($timestamp) ? DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z', $timestamp, new DateTimeZone('UTC')) : false;
    if (!is_string($id) || !preg_match('/\A[a-f0-9]{32}\z/', $id)
        || !$generated || $generated->format('Y-m-d\TH:i:s\Z') !== $timestamp
        || !is_array($snapshot['jobs'] ?? null) || !array_is_list($snapshot['jobs'])) {
        throw new RuntimeException('Current company report fixture snapshot is unavailable.');
    }

    $keys = array_map(static fn(string $id) => 'n_' . $id, $scope['ngo_ids']);
    $annual = sharity_report_annual($snapshot['jobs'], [
        'active' => true, 'company' => 'c_' . $scope['company_id'], 'year' => $scope['year'], 'ngos' => $keys,
    ], $scope['year']);
    $rows = [];
    foreach ($annual as $key => $group) {
        $ngoId = substr($key, 2);
        if (!in_array($key, $keys, true)) {
            throw new RuntimeException('Company report row is outside the designation.');
        }
        foreach ($group['rows'] as $entry) {
            $numberFields = [$entry['reported_kg'], $entry['own_used_huf'] ?? 0,
                ...($entry['weighted_kg'] ?? []), $entry['version'], $entry['revision']];
            if (max($numberFields) > 9007199254740991) {
                throw new RuntimeException('Company report cannot be represented exactly.');
            }
            $rows[] = ['ngo_id' => $ngoId] + array_intersect_key($entry, array_flip([
                'period', 'revision', 'reported_kg', 'source', 'method', 'version', 'own_used_huf', 'weighted_kg', 'status',
            ]));
        }
    }
    return ['ok' => true, 'company_id' => $scope['company_id'], 'grant_revision' => $scope['grant_revision'],
        'report' => ['ok' => true, 'version' => 1, 'year' => $scope['year'],
            'snapshot_id' => $id, 'generated_at' => $timestamp, 'rows' => $rows]];
}

function sharity_ngo_report_w3_route(WP_REST_Request $request, bool $annual): WP_REST_Response
{
    if (!sharity_ngo_report_w3_enabled()) {
        return sharity_ngo_admin_error('company_report_not_found', 404);
    }
    $session = sharity_ngo_admin_owner_session($request);
    if ($session instanceof WP_REST_Response) {
        return $session;
    }
    $year = sharity_ngo_report_w3_year($request->get_query_params());
    if ($year === null) {
        return sharity_ngo_admin_error('invalid_year', 422);
    }
    try {
        $db = sharity_ngo_admin_advice_db();
        sharity_ngo_report_require_stage_database($db, DB_NAME);
        global $wpdb;
        $durable = sharity_ngo_report_company_authority_enabled();
        $tables = [$wpdb->prefix . 'impact_sharity_web_sessions', impactshop_identity_owner_grant_table()];
        if (!$durable || $annual) {
            $tables[] = $wpdb->prefix . 'options';
        }
        if ($durable) {
            $tables[] = sharity_ngo_report_company_grants_table();
        }
        sharity_ngo_admin_advice_check_engines($db, $tables);
        return sharity_ngo_admin_advice_transaction($db, static function (mysqli $db) use (
            $session, $year, $annual, $durable
        ): WP_REST_Response {
            if (!sharity_ngo_report_lock_session($db, $session)) {
                return sharity_ngo_admin_error('unauthorized', 401);
            }
            $fixture = $durable ? null : sharity_ngo_report_w3_fixture($db);
            $scope = $durable ? sharity_ngo_report_company_scope($db, $session, $year)
                : sharity_ngo_report_w3_scope($fixture['grants'], $session, $year);
            if ($scope === null) {
                return sharity_ngo_admin_error('company_access', 403);
            }
            if (!$annual) {
                return sharity_ngo_admin_response($scope);
            }
            $fixture ??= sharity_ngo_report_w3_fixture($db);
            return sharity_ngo_admin_response(sharity_ngo_report_w3_annual($scope, $fixture['snapshots']));
        });
    } catch (Throwable $failure) {
        return sharity_ngo_admin_error('company_report_unavailable', 503);
    }
}

add_action('rest_api_init', static function (): void {
    if (!sharity_ngo_report_w3_enabled()) {
        return;
    }
    foreach (['scope' => false, 'annual' => true] as $path => $annual) {
        register_rest_route('sharity/v1', '/company-reports/' . $path, [
            'methods' => 'GET', 'permission_callback' => '__return_true',
            'callback' => static fn(WP_REST_Request $request) => sharity_ngo_report_w3_route($request, $annual),
        ]);
    }
});
