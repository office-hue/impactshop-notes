<?php

function sharity_ngo_report_stage_config(): ?array
{
    $raw = get_option('sharity_ngo_report_stage', []);
    if (!is_array($raw) || !sharity_ngo_report_stage_database($raw['database'] ?? null)
        || !defined('DB_NAME') || DB_NAME !== $raw['database']
        || get_option('sharity_ngo_admin_representation_enabled') !== 'pilot') {
        return null;
    }
    $config = sharity_ngo_admin_advice_normalize_config($raw, 'pilot', 'report_stage');
    return $config === null ? null : $config + ['database' => $raw['database']];
}

function sharity_ngo_report_payload(WP_REST_Request $request, string $operation): ?array
{
    if (!in_array($operation, ['create', 'edit', 'submit'], true)) {
        return [];
    }
    if (strlen($request->get_body()) > 8192
        || preg_match('/\Aapplication\/json(?:\s*;|\z)/i', (string) $request->get_header('content-type')) !== 1) {
        return null;
    }
    $input = json_decode($request->get_body(), true, 4);
    if (!is_array($input)) {
        return null;
    }
    $keys = match ($operation) {
        'create' => ['narrative', 'period', 'report_id'],
        'edit' => ['narrative', 'period', 'version'],
        'submit' => ['version'],
    };
    ksort($input);
    if (array_keys($input) !== $keys) {
        return null;
    }
    if ($operation === 'create'
        && (!is_string($input['report_id']) || preg_match('/\A[a-f0-9]{32}\z/', $input['report_id']) !== 1)) {
        return null;
    }
    if ($operation !== 'create' && (!is_int($input['version']) || $input['version'] < 1 || $input['version'] >= 4294967295)) {
        return null;
    }
    if ($operation !== 'submit') {
        if (!sharity_report_period($input['period']) || !is_string($input['narrative']) || strlen($input['narrative']) > 4000
            || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/', $input['narrative']) !== 0) {
            return null;
        }
        $input['narrative'] = trim(str_replace(["\r\n", "\r"], "\n", $input['narrative']));
    }
    return $input;
}

function sharity_ngo_report_lock_session(mysqli $db, array $session): bool
{
    global $wpdb;
    if ($db !== $wpdb->dbh || !is_string($session['pseudo_id'] ?? null)
        || !is_string($session['session_hash'] ?? null) || !is_string($session['expires_at_utc'] ?? null)
        || !is_callable(['ImpactShop_Sharity_Web_Session', 'owner_grant_active'])) {
        throw new RuntimeException('Report session cannot be verified in this transaction.');
    }
    $authTable = $wpdb->prefix . 'impact_sharity_web_sessions';
    $thread = $db->thread_id;
    $active = ImpactShop_Sharity_Web_Session::owner_grant_active($session['owner_grant_hash'], $session['pseudo_id'], true);
    if ($active === null || $db !== $wpdb->dbh || $thread !== $db->thread_id) {
        throw new RuntimeException('Report grant cannot be verified in this transaction.');
    }
    return $active && sharity_ngo_admin_advice_rows($db,
        "SELECT session_hash FROM {$authTable} WHERE session_hash = ? AND subject_ref = ? AND owner_grant_hash = ?
         AND status = 'active' AND expires_at_utc > UTC_TIMESTAMP() AND ? > UTC_TIMESTAMP() FOR UPDATE",
        [$session['session_hash'], $session['subject_ref'], $session['owner_grant_hash'], $session['expires_at_utc']]) !== [];
}

function sharity_ngo_report_route(WP_REST_Request $request, string $operation): WP_REST_Response
{
    $config = sharity_ngo_report_stage_config();
    $privateOperation = str_starts_with($operation, 'evidence_') || str_starts_with($operation, 'draft_');
    $publicationOperation = str_starts_with($operation, 'publication_');
    $privateEnabled = $config !== null && sharity_ngo_report_w1_enabled();
    if ($config === null || ($privateOperation && !$privateEnabled)
        || ($publicationOperation && !sharity_ngo_report_w2_enabled())) {
        return sharity_ngo_admin_error('report_not_found', 404);
    }
    try {
        $db = sharity_ngo_admin_advice_db();
        sharity_ngo_report_require_stage_database($db, $config['database']);
    } catch (Throwable $failure) {
        return sharity_ngo_admin_error('report_unavailable', 503);
    }
    $session = sharity_ngo_admin_owner_session($request);
    if ($session instanceof WP_REST_Response) {
        return $session;
    }
    if (!is_string($session['pseudo_id'] ?? null)
        || !is_string($session['session_hash'] ?? null)
        || !is_string($session['expires_at_utc'] ?? null)
        || !is_callable(['ImpactShop_Sharity_Web_Session', 'owner_grant_active'])
        || !function_exists('impactshop_identity_owner_grant_table')) {
        return sharity_ngo_admin_error('report_unavailable', 503);
    }
    try {
        global $wpdb;
        if ($db !== $wpdb->dbh) {
            throw new RuntimeException('Report database connection changed during authentication.');
        }
        $authTable = $wpdb->prefix . 'impact_sharity_web_sessions';
        $tables = sharity_ngo_admin_advice_tables();
        sharity_ngo_admin_advice_check_engines($db, [
            sharity_ngo_report_table(), $tables['representation'], $tables['catalog'],
            impactshop_identity_owner_grant_table(), $authTable,
            ...($privateEnabled && ($privateOperation || $operation === 'read')
                ? array_values(sharity_ngo_report_w1_tables()) : []),
            ...($publicationOperation ? [sharity_ngo_report_w2_table()] : []),
        ]);
        return sharity_ngo_admin_advice_transaction($db, static function (mysqli $db) use ($request, $operation, $config, $session, $privateOperation, $privateEnabled, $publicationOperation): WP_REST_Response {
            if (!sharity_ngo_report_lock_session($db, $session)) {
                return sharity_ngo_admin_error('unauthorized', 401);
            }
            $params = $request->get_url_params();
            $scope = sharity_ngo_admin_advice_scope($db, $config['participants'], $session);
            if ($scope === null || ($operation !== 'scope' && (string) $scope['ngo_id'] !== ($params['ngo_id'] ?? null))) {
                return sharity_ngo_admin_error('report_not_found', 404);
            }
            $expires = strtotime($session['expires_at_utc'] . ' UTC');
            if ($expires === false || $expires <= time()) {
                return sharity_ngo_admin_error('unauthorized', 401);
            }
            if ($operation === 'scope') {
                return sharity_ngo_admin_response(['ok' => true, 'ngo_id' => $scope['ngo_id'], 'mode' => 'report_stage']);
            }
            $keys = [$scope['ngo_id'], $scope['representation_id'], $scope['grant_hash']];
            if ($operation === 'list') {
                return sharity_ngo_admin_response(['ok' => true] + sharity_ngo_report_list($db, $keys));
            }
            $input = sharity_ngo_report_payload($request, $operation);
            if ($input === null) {
                return sharity_ngo_admin_error('invalid_report', 422);
            }
            if ($operation === 'create') {
                return sharity_ngo_report_create_row($db, $keys, $input, $expires);
            }
            $row = sharity_ngo_report_read_row($db, $keys, $params['report_id']);
            if ($row === null) {
                return sharity_ngo_admin_error('report_not_found', 404);
            }
            if ($expires <= time()) {
                return sharity_ngo_admin_error('unauthorized', 401);
            }
            $caseKeys = [...$keys, $row['report_id']];
            if ($publicationOperation) {
                return sharity_ngo_report_w2_writer($db, $caseKeys, $row, $request, $operation, $expires);
            }
            if ($privateOperation) {
                return str_starts_with($operation, 'evidence_')
                    ? sharity_ngo_report_w1_evidence_route($db, $caseKeys, $row, $request, $operation, $expires)
                    : sharity_ngo_report_w1_draft_route($db, $caseKeys, $row, $request, $operation, $expires);
            }
            if ($operation === 'read') {
                $detail = $privateEnabled ? sharity_ngo_report_w1_detail($db, $caseKeys, $row)
                    : sharity_ngo_report_project($row, true);
                return sharity_ngo_admin_response(['ok' => true, 'report' => $detail]);
            }
            return sharity_ngo_report_change($db, $keys, $row, $operation, $input);
        });
    } catch (Throwable $failure) {
        return sharity_ngo_admin_error('report_unavailable', 503);
    }
}

add_action('rest_api_init', static function (): void {
    if (sharity_ngo_report_stage_config() === null) {
        return;
    }
    $base = '/ngo-admin/reports';
    $collection = $base . '/(?P<ngo_id>[1-9][0-9]*)/cases';
    $detail = $collection . '/(?P<report_id>[a-f0-9]{32})';
    $reportRoutes = [
        $base => ['GET' => 'scope'],
        $collection => ['GET' => 'list', 'POST' => 'create'],
        $detail => ['GET' => 'read', 'PATCH' => 'edit'],
        $detail . '/submit' => ['POST' => 'submit'],
    ];
    if (sharity_ngo_report_w1_enabled()) {
        $reportRoutes += [
            $detail . '/evidence' => ['GET' => 'evidence_list'],
            $detail . '/evidence/(?P<slot>[1-3])' => ['PUT' => 'evidence_put', 'GET' => 'evidence_get'],
            $detail . '/draft' => ['POST' => 'draft_create', 'GET' => 'draft_get'],
            $detail . '/draft/approve' => ['POST' => 'draft_approve'],
        ];
    }
    if (sharity_ngo_report_w2_enabled()) {
        $reportRoutes += [
            $detail . '/publication' => ['GET' => 'publication_read'],
            $detail . '/publication/approve' => ['POST' => 'publication_approve'],
            $detail . '/publication/withdraw' => ['POST' => 'publication_withdraw'],
        ];
    }
    foreach ($reportRoutes as $route => $methods) {
        $handlers = [];
        foreach ($methods as $method => $operation) {
            $handlers[] = ['methods' => $method, 'permission_callback' => '__return_true',
                'callback' => static fn(WP_REST_Request $request) => sharity_ngo_report_route($request, $operation)];
        }
        register_rest_route('sharity/v1', $route, $handlers);
    }
});

if (defined('WP_CLI') && WP_CLI) {
    WP_CLI::add_command('sharity ngo-admin report-stage-schema', static function (array $args, array $options): void {
        if (count($args) !== 1 || !isset($options['apply']) || !sharity_ngo_report_stage_database($args[0])) {
            WP_CLI::error('Add meg az elkülönített riport tesztadatbázis nevét és a --apply kapcsolót.');
        }
        sharity_ngo_report_schema($args[0]);
        WP_CLI::success('Az elkülönített beszámolótár sémája ellenőrizve.');
    }, ['synopsis' => '<database> [--apply]']);
    WP_CLI::add_command('sharity ngo-admin report-w1-stage-schema', static function (array $args, array $options): void {
        if (count($args) !== 1 || !isset($options['apply']) || !sharity_ngo_report_stage_database($args[0])) {
            WP_CLI::error('Add meg az elkülönített W1 tesztadatbázis nevét és a --apply kapcsolót.');
        }
        sharity_ngo_report_w1_schema($args[0]);
        WP_CLI::success('Az elkülönített W1 beszámolótár sémája ellenőrizve.');
    }, ['synopsis' => '<database> [--apply]']);
}
