<?php

final class Sharity_NGO_Advice_Download extends WP_REST_Response
{
    public function __construct(public readonly string $bytes, string $mime, int $slot)
    {
        parent::__construct(null, 200);
        $this->header('Content-Type', $mime);
        $this->header('Content-Disposition', 'attachment; filename="attachment-' . $slot . '.' . SHARITY_ADVICE_FILE_TYPES[$mime] . '"');
        $this->header('X-Content-Type-Options', 'nosniff');
        $this->header('Cache-Control', 'private, no-store');
    }
}

function sharity_ngo_admin_advice_config(): ?array
{
    $isolated = (defined('DB_NAME') && DB_NAME === 'sharityh_ngo_preview')
        || (function_exists('sharity_ngo_preview_isolated_request') && sharity_ngo_preview_isolated_request());
    $config = sharity_ngo_admin_advice_normalize_config(
        get_option('sharity_ngo_admin_advice', []), get_option('sharity_ngo_admin_representation_enabled'),
        $isolated ? 'synthetic_read_only' : 'intake'
    );
    if (!$isolated || $config === null) {
        return $config;
    }
    $preview = function_exists('sharity_ngo_preview_isolated_read_config') ? sharity_ngo_preview_isolated_read_config() : null;
    return $preview === null ? null : $config + ['owners' => $preview['owners'], 'database' => $preview['database']];
}

function sharity_ngo_admin_advice_normalize_config(mixed $config, mixed $representationMode, string $allowedMode = 'intake'): ?array
{
    if (!is_array($config)) {
        return null;
    }
    $mode = $config['mode'] ?? null;
    $pairs = $config['participants'] ?? null;
    if (!in_array($representationMode, ['1', 'pilot'], true)
        || ($allowedMode === 'synthetic_read_only' && $representationMode !== 'pilot')
        || $mode !== $allowedMode
        || !is_array($pairs) || !array_is_list($pairs) || count($pairs) !== 2) {
        return null;
    }
    foreach ($pairs as $pair) {
        if (!is_array($pair) || !array_is_list($pair) || count($pair) !== 2
            || !is_int($pair[0]) || !is_int($pair[1]) || min($pair) < 1) {
            return null;
        }
    }
    if ($pairs[0][0] === $pairs[1][0] || $pairs[0][1] === $pairs[1][1]) {
        return null;
    }
    return ['mode' => $mode, 'participants' => $pairs];
}

function sharity_ngo_admin_advice_create(mysqli $db, array $scope, WP_REST_Request $request): WP_REST_Response
{
    $key = $request->get_header('idempotency-key');
    if (!is_string($key) || preg_match('/\A[A-Za-z0-9_-]{16,80}\z/', $key) !== 1 || $request->get_body() !== '') {
        return sharity_ngo_admin_error('invalid_intake_key', 400);
    }
    $cases = sharity_ngo_admin_advice_tables()['cases'];
    $binding = [$scope['representation_id'], hash('sha256', $key)];
    $existing = sharity_ngo_admin_advice_rows($db, "SELECT id, grant_hash,
        (state <> 'draft' OR created_at > UTC_TIMESTAMP() - INTERVAL 1 DAY) AS draft_is_current
        FROM {$cases} WHERE representation_id = ? AND request_key = ? FOR UPDATE", $binding)[0] ?? null;
    if ($existing !== null) {
        if (!hash_equals($existing['grant_hash'], $scope['grant_hash'])) {
            return sharity_ngo_admin_error('case_not_found', 404);
        }
        if (!(int) $existing['draft_is_current']) {
            return sharity_ngo_admin_error('draft_expired', 409);
        }
        return sharity_ngo_admin_response(['ok' => true, 'case_id' => $existing['id']]);
    }
    $id = bin2hex(random_bytes(16));
    sharity_ngo_admin_advice_query($db, "INSERT INTO {$cases}
        (id, ngo_id, representation_id, grant_hash, request_key, created_at) VALUES (?, ?, ?, ?, ?, UTC_TIMESTAMP())",
        [$id, $scope['ngo_id'], $binding[0], $scope['grant_hash'], $binding[1]]);
    return sharity_ngo_admin_response(['ok' => true, 'case_id' => $id], 201);
}

function sharity_ngo_admin_advice_attachment(mysqli $db, array $case, int $slot, WP_REST_Request $request): WP_REST_Response
{
    $id = $case['id'];
    $files = sharity_ngo_admin_advice_tables()['files'];
    $current = sharity_ngo_admin_advice_rows($db, "SELECT mime, size_bytes, sha256 FROM {$files} WHERE case_id = ? AND slot = ?",
        [$id, $slot])[0] ?? null;
    if ($request->get_method() === 'GET') {
        if ($current === null) {
            return sharity_ngo_admin_error('attachment_not_found', 404);
        }
        if (!isset(SHARITY_ADVICE_FILE_TYPES[$current['mime']])) {
            throw new RuntimeException('Invalid stored attachment MIME.');
        }
        $path = sharity_ngo_admin_advice_file_path(sharity_ngo_admin_advice_file_root(), $id, $slot);
        return new Sharity_NGO_Advice_Download(
            sharity_ngo_admin_advice_file_read($path, (int) $current['size_bytes'], $current['sha256']), $current['mime'], $slot
        );
    }
    if ($case['state'] !== 'draft') {
        return sharity_ngo_admin_error('case_already_submitted', 409);
    }
    $bytes = $request->get_body();
    if (strlen($bytes) > SHARITY_ADVICE_MAX_BYTES) {
        return sharity_ngo_admin_error('attachment_too_large', 413);
    }
    if ($request->get_header('content-type') !== 'application/octet-stream'
        || ($mime = sharity_ngo_admin_advice_file_type($bytes)) === null) {
        return sharity_ngo_admin_error('attachment_type_not_allowed', 415);
    }
    $hash = hash('sha256', $bytes);
    if ($current !== null && !hash_equals($current['sha256'], $hash)) {
        return sharity_ngo_admin_error('attachment_slot_conflict', 409);
    }
    $path = sharity_ngo_admin_advice_file_path(sharity_ngo_admin_advice_file_root(), $id, $slot);
    if ($current === null) {
        sharity_ngo_admin_advice_file_put($path, $bytes);
        sharity_ngo_admin_advice_query($db, "INSERT INTO {$files} (case_id, slot, mime, size_bytes, sha256) VALUES (?, ?, ?, ?, ?)",
            [$id, $slot, $mime, strlen($bytes), $hash]);
    } else {
        sharity_ngo_admin_advice_file_read($path, (int) $current['size_bytes'], $current['sha256']);
    }
    return sharity_ngo_admin_response(['ok' => true, 'slot' => $slot, 'sha256' => $hash, 'size_bytes' => strlen($bytes)], $current === null ? 201 : 200);
}

function sharity_ngo_admin_advice_submit(mysqli $db, array $case, WP_REST_Request $request): WP_REST_Response
{
    $data = strlen($request->get_body()) <= 16384 ? $request->get_json_params() : null;
    $question = $data['question'] ?? null;
    $category = $data['category'] ?? null;
    $manifest = $data['attachments'] ?? null;
    if (!is_array($data) || count($data) !== 3 || !is_string($question) || trim($question) === ''
        || strlen($question) > 12000 || preg_match('//u', $question) !== 1 || str_contains($question, "\0")
        || !in_array($category, ['legal', 'finance', 'sales', 'marketing'], true)
        || !is_array($manifest) || !array_is_list($manifest) || count($manifest) > 3) {
        return sharity_ngo_admin_error('invalid_submission', 400);
    }
    $expected = [];
    foreach ($manifest as $entry) {
        $slot = $entry['slot'] ?? null;
        $hash = $entry['sha256'] ?? null;
        if (!is_array($entry) || count($entry) !== 2 || !is_int($slot) || $slot < 1 || $slot > 3 || isset($expected[$slot])
            || !is_string($hash) || preg_match('/\A[0-9a-f]{64}\z/', $hash) !== 1) {
            return sharity_ngo_admin_error('invalid_attachment_manifest', 400);
        }
        $expected[$slot] = $hash;
    }
    ksort($expected);
    $submitHash = hash('sha256', json_encode([$category, $question, $expected], JSON_THROW_ON_ERROR));
    $id = $case['id'];
    if ($case['state'] !== 'draft') {
        return hash_equals($case['submit_hash'] ?? '', $submitHash)
            ? sharity_ngo_admin_response(['ok' => true, 'case_id' => $id, 'submitted_at' => $case['submitted_at']])
            : sharity_ngo_admin_error('case_already_submitted', 409);
    }
    $files = sharity_ngo_admin_advice_files($db, $id);
    if (array_column($files, 'sha256', 'slot') !== $expected) {
        return sharity_ngo_admin_error('attachment_manifest_conflict', 409);
    }
    if ($files !== []) {
        $root = sharity_ngo_admin_advice_file_root();
        foreach ($files as $file) {
            $path = sharity_ngo_admin_advice_file_path($root, $id, (int) $file['slot']);
            sharity_ngo_admin_advice_file_read($path, (int) $file['size_bytes'], $file['sha256']);
        }
    }
    $cases = sharity_ngo_admin_advice_tables()['cases'];
    $submitted = sharity_ngo_admin_advice_rows($db, 'SELECT UTC_TIMESTAMP() AS submitted_at')[0]['submitted_at'];
    sharity_ngo_admin_advice_query($db, "UPDATE {$cases} SET state = 'submitted', category = ?, question = ?, submit_hash = ?,
        submitted_at = ? WHERE id = ?", [$category, $question, $submitHash, $submitted, $id]);
    return sharity_ngo_admin_response(['ok' => true, 'case_id' => $id, 'submitted_at' => $submitted]);
}

function sharity_ngo_admin_advice_route(WP_REST_Request $request, string $operation): WP_REST_Response
{
    $config = sharity_ngo_admin_advice_config();
    if ($config === null) {
        return sharity_ngo_admin_error('advice_not_available', 404);
    }
    $readOnly = $config['mode'] === 'synthetic_read_only';
    if ($readOnly && ($request->get_method() !== 'GET' || !in_array($operation, ['scope', 'list', 'read'], true))) {
        return sharity_ngo_admin_error('case_not_found', 404);
    }
    if (!in_array($request->get_method(), ['GET', 'POST'], true)) {
        return sharity_ngo_admin_error('method_not_allowed', 405);
    }
    $session = sharity_ngo_admin_owner_session($request);
    if ($session instanceof WP_REST_Response) {
        return $session;
    }
    if ($readOnly && !in_array($session['pseudo_id'] ?? null, $config['owners'], true)) {
        return sharity_ngo_admin_error('case_not_found', 404);
    }
    if (!is_string($session['pseudo_id'] ?? null) || !is_callable(['ImpactShop_Sharity_Web_Session', 'owner_grant_active'])
        || !function_exists('impactshop_identity_owner_grant_table')) {
        return sharity_ngo_admin_error('advice_unavailable', 503);
    }
    try {
        $db = sharity_ngo_admin_advice_db();
        if ($readOnly && $db->query('SELECT DATABASE()')->fetch_row()[0] !== $config['database']) {
            return sharity_ngo_admin_error('advice_unavailable', 503);
        }
        $tables = sharity_ngo_admin_advice_tables();
        sharity_ngo_admin_advice_check_engines($db, [...array_values($tables), impactshop_identity_owner_grant_table()]);
        return sharity_ngo_admin_advice_transaction($db, static function (mysqli $db) use ($request, $operation, $config, $session, $tables): WP_REST_Response {
            global $wpdb;
            $thread = $db->thread_id;
            $active = ImpactShop_Sharity_Web_Session::owner_grant_active($session['owner_grant_hash'], $session['pseudo_id'], true);
            if ($active === null || $db !== $wpdb->dbh || $thread !== $db->thread_id) {
                throw new RuntimeException('Advice grant cannot be verified in this transaction.');
            }
            if (!$active) {
                return sharity_ngo_admin_error('representation_required', 403);
            }
            $params = $request->get_url_params();
            $scope = sharity_ngo_admin_advice_scope($db, $config['participants'], $session);
            if ($scope === null || ($operation !== 'scope' && (string) $scope['ngo_id'] !== ($params['ngo_id'] ?? null))) {
                return sharity_ngo_admin_error('case_not_found', 404);
            }
            if ($operation === 'scope') {
                return sharity_ngo_admin_response(['ok' => true, 'ngo_id' => $scope['ngo_id'], 'mode' => $config['mode']]
                    + ($config['mode'] === 'synthetic_read_only' ? ['can_write' => false] : []));
            }
            if ($operation === 'create') {
                return sharity_ngo_admin_advice_create($db, $scope, $request);
            }
            if ($operation === 'list') {
                $cases = sharity_ngo_admin_advice_rows($db, "SELECT id AS case_id, category, state, created_at, submitted_at
                    FROM {$tables['cases']} WHERE ngo_id = ? AND representation_id = ? AND grant_hash = ?
                      AND (state <> 'draft' OR created_at > UTC_TIMESTAMP() - INTERVAL 1 DAY)
                    ORDER BY created_at DESC, id DESC",
                    [$scope['ngo_id'], $scope['representation_id'], $scope['grant_hash']]);
                return sharity_ngo_admin_response(['ok' => true, 'cases' => $cases]);
            }
            $case = sharity_ngo_admin_advice_case($db, $params['case_id'], $scope);
            if ($case === null) {
                return sharity_ngo_admin_error('case_not_found', 404);
            }
            return match ($operation) {
                'submit' => sharity_ngo_admin_advice_submit($db, $case, $request),
                'attachment' => sharity_ngo_admin_advice_attachment($db, $case, (int) $params['slot'], $request),
                'read' => sharity_ngo_admin_response([
                    'ok' => true, 'case_id' => $case['id'], 'state' => $case['state'], 'category' => $case['category'],
                    'question' => $case['question'], 'submitted_at' => $case['submitted_at'],
                    'attachments' => sharity_ngo_admin_advice_files($db, $case['id']),
                ] + ($case['state'] === 'delivered'
                    ? ['answer' => sharity_ngo_admin_advice_delivered_answer($db, $case['id'])]
                    : [])),
            };
        });
    } catch (Throwable $failure) {
        return sharity_ngo_admin_error('advice_unavailable', 503);
    }
}

add_filter('rest_pre_serve_request', static function ($served, $response) {
    if (!$served && $response instanceof Sharity_NGO_Advice_Download) {
        echo $response->bytes;
        return true;
    }
    return $served;
}, 10, 2);

add_action('rest_api_init', static function (): void {
    $base = '/ngo-admin/advice';
    $cases = $base . '/(?P<ngo_id>[1-9][0-9]*)/cases';
    $case = $cases . '/(?P<case_id>[a-f0-9]{32})';
    foreach ([
        $base => ['GET' => 'scope'],
        $cases => ['POST' => 'create', 'GET' => 'list'],
        $case => ['GET' => 'read'],
        $case . '/submit' => ['POST' => 'submit'],
        $case . '/files/(?P<slot>[1-3])' => ['GET, POST' => 'attachment'],
    ] as $route => $methods) {
        $handlers = [];
        foreach ($methods as $method => $operation) {
            $handlers[] = [
                'methods' => $method,
                'permission_callback' => '__return_true',
                'callback' => static fn(WP_REST_Request $request) => sharity_ngo_admin_advice_route($request, $operation),
            ];
        }
        register_rest_route('sharity/v1', $route, $handlers);
    }
});

if (defined('WP_CLI') && WP_CLI) {
    WP_CLI::add_command('sharity ngo-admin advice-schema', static function (array $args, array $options): void {
        if ($args !== [] || !isset($options['apply'])) {
            WP_CLI::error('Add meg a --apply kapcsolót.');
        }
        sharity_ngo_admin_advice_schema_apply();
        WP_CLI::success('Az ügytár sémája ellenőrizve.');
    }, ['synopsis' => '[--apply]']);
    WP_CLI::add_command('sharity ngo-admin advice-purge-drafts', static function (array $args, array $options): void {
        if ($args !== [] || !isset($options['apply'])) {
            WP_CLI::error('Add meg a --apply kapcsolót.');
        }
        WP_CLI::success(sprintf('Törölt előkészítések: %d.', sharity_ngo_admin_advice_purge_drafts()));
    }, ['synopsis' => '[--apply]']);
}
