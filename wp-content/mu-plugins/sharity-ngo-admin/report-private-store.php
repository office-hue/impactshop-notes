<?php

const SHARITY_NGO_REPORT_W1_SCOPE = 'ngo_id = ? AND representation_id = ? AND grant_hash = ? AND report_id = ?';

function sharity_ngo_report_w1_tables(): array
{
    global $wpdb;
    return [
        'evidence' => $wpdb->prefix . 'sharity_ngo_report_evidence',
        'drafts' => $wpdb->prefix . 'sharity_ngo_report_drafts',
    ];
}

function sharity_ngo_report_w1_root(): string
{
    $configured = defined('SHARITY_NGO_REPORT_W1_FILE_ROOT') ? SHARITY_NGO_REPORT_W1_FILE_ROOT : null;
    $root = is_string($configured) && str_starts_with($configured, '/') ? realpath($configured) : false;
    $wpRoot = realpath(ABSPATH);
    $docRoot = empty($_SERVER['DOCUMENT_ROOT']) ? $wpRoot : realpath($_SERVER['DOCUMENT_ROOT']);
    if ($root === false || $wpRoot === false || $docRoot === false || $root === '/'
        || $root !== rtrim($configured, '/') || !is_dir($root) || !is_writable($root)
        || (fileperms($root) & 0777) !== 0700) {
        throw new RuntimeException('Invalid private report storage.');
    }
    foreach ([$wpRoot, $docRoot] as $webRoot) {
        if (str_starts_with($root . '/', rtrim($webRoot, '/') . '/')) {
            throw new RuntimeException('Report storage must be outside the web root.');
        }
    }
    if (defined('SHARITY_NGO_ADVICE_FILE_ROOT')) {
        $adviceRoot = realpath(SHARITY_NGO_ADVICE_FILE_ROOT);
        if ($adviceRoot !== false && (str_starts_with($root . '/', rtrim($adviceRoot, '/') . '/')
            || str_starts_with($adviceRoot . '/', $root . '/'))) {
            throw new RuntimeException('Report storage must be separate from Advice.');
        }
    }
    return $root;
}

function sharity_ngo_report_w1_schema(string $database): void
{
    $db = sharity_ngo_admin_advice_db();
    sharity_ngo_report_require_stage_database($db, $database);
    if (!sharity_ngo_report_w1_enabled() || (sharity_ngo_report_stage_config()['database'] ?? null) !== $database) {
        throw new RuntimeException('Synthetic report stage is disabled.');
    }
    sharity_ngo_report_w1_root();
    ['evidence' => $evidence, 'drafts' => $drafts] = sharity_ngo_report_w1_tables();
    $scope = 'ngo_id bigint unsigned NOT NULL, representation_id bigint unsigned NOT NULL,
        grant_hash char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        report_id char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL';
    if (!$db->query("CREATE TABLE IF NOT EXISTS {$evidence} (
        {$scope},
        slot tinyint unsigned NOT NULL,
        revision int unsigned NOT NULL,
        input_version int unsigned NOT NULL,
        file_key char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        sha256 char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        size_bytes int unsigned NOT NULL,
        PRIMARY KEY (ngo_id, representation_id, grant_hash, report_id, slot)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4")
        || !$db->query("CREATE TABLE IF NOT EXISTS {$drafts} (
        {$scope},
        draft_id char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        sequence_id bigint unsigned NOT NULL AUTO_INCREMENT,
        report_version int unsigned NOT NULL,
        payload text NOT NULL,
        approved_version int unsigned NULL,
        approved_at datetime NULL,
        PRIMARY KEY (ngo_id, representation_id, grant_hash, report_id, draft_id),
        UNIQUE KEY sequence_id (sequence_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4")) {
        throw new RuntimeException('Private report schema unavailable.');
    }
    sharity_ngo_admin_advice_check_engines($db, [$evidence, $drafts]);
    foreach ([$evidence => 'slot', $drafts => 'draft_id'] as $table => $lastColumn) {
        $key = sharity_ngo_admin_advice_rows($db, "SHOW INDEX FROM {$table} WHERE Key_name = 'PRIMARY'");
        usort($key, static fn(array $left, array $right) => (int) $left['Seq_in_index'] <=> (int) $right['Seq_in_index']);
        if (array_column($key, 'Column_name') !== ['ngo_id', 'representation_id', 'grant_hash', 'report_id', $lastColumn]
            || array_filter($key, static fn(array $part) => $part['Sub_part'] !== null)) {
            throw new RuntimeException('Unexpected private report scope key.');
        }
    }
}

function sharity_ngo_report_w1_evidence(mysqli $db, array $keys): array
{
    $table = sharity_ngo_report_w1_tables()['evidence'];
    $where = SHARITY_NGO_REPORT_W1_SCOPE;
    $rows = sharity_ngo_admin_advice_rows($db,
        "SELECT slot, revision, input_version, file_key, sha256, size_bytes FROM {$table} WHERE {$where} ORDER BY slot",
        $keys);
    return array_column($rows, null, 'slot');
}

function sharity_ngo_report_w1_evidence_view(array $row): array
{
    return ['slot' => (int) $row['slot'], 'revision' => (int) $row['revision'],
        'mime' => 'application/pdf', 'size_bytes' => (int) $row['size_bytes']];
}

function sharity_ngo_report_w1_bytes(array $row): string
{
    if (!preg_match('/\A[a-f0-9]{32}\z/', $row['file_key'])) {
        throw new RuntimeException('Invalid private report attachment address.');
    }
    return sharity_ngo_admin_advice_file_read(sharity_ngo_report_w1_root() . '/' . $row['file_key'] . '.pdf',
        (int) $row['size_bytes'], $row['sha256']);
}

function sharity_ngo_report_w1_detail(mysqli $db, array $keys, array $report): array
{
    $table = sharity_ngo_report_w1_tables()['drafts'];
    $where = SHARITY_NGO_REPORT_W1_SCOPE;
    $detail = sharity_ngo_report_project($report, true);
    $approval = sharity_ngo_admin_advice_rows($db,
        "SELECT draft_id FROM {$table} WHERE {$where} AND approved_version = ? LIMIT 2", [...$keys, $detail['version']]);
    if (count($approval) > 1) {
        throw new RuntimeException('Ambiguous report approval.');
    }
    if ($approval !== []) {
        $detail['approval'] = ['draft_id' => $approval[0]['draft_id'], 'report_version' => $detail['version']];
    }
    return $detail;
}

function sharity_ngo_report_w1_evidence_route(
    mysqli $db, array $keys, array $report, WP_REST_Request $request, string $operation, int $expires
): WP_REST_Response {
    $rows = sharity_ngo_report_w1_evidence($db, $keys);
    $version = (int) $report['version'];
    if ($operation === 'evidence_list') {
        return sharity_ngo_admin_response(['ok' => true, 'version' => $version,
            'evidence' => array_values(array_map('sharity_ngo_report_w1_evidence_view', $rows))]);
    }
    $slot = (int) ($request->get_url_params()['slot'] ?? 0);
    $existing = $rows[$slot] ?? null;
    if ($operation === 'evidence_get') {
        return $existing === null ? sharity_ngo_admin_error('report_not_found', 404)
            : new Sharity_NGO_Advice_Download(sharity_ngo_report_w1_bytes($existing), 'application/pdf', $slot);
    }
    if ($slot < 1 || $slot > 3) {
        return sharity_ngo_admin_error('report_not_found', 404);
    }
    $input = sharity_ngo_report_w1_upload($request);
    if ($input instanceof WP_REST_Response) {
        return $input;
    }
    if ($report['state'] !== 'draft') {
        return sharity_ngo_admin_error('report_conflict', 409);
    }
    $same = $existing !== null && hash_equals($existing['sha256'], $input['sha256']);
    if ($same && ($version === $input['version']
        || ($version === $input['version'] + 1 && (int) $existing['input_version'] === $input['version']))) {
        sharity_ngo_report_w1_bytes($existing);
        return sharity_ngo_admin_response(['ok' => true, 'version' => $version,
            'evidence' => sharity_ngo_report_w1_evidence_view($existing)]);
    }
    if ($version !== $input['version']) {
        return sharity_ngo_admin_error('report_conflict', 409);
    }

    $fileKey = bin2hex(random_bytes(16));
    $revision = $existing === null ? 1 : (int) $existing['revision'] + 1;
    $size = strlen($input['bytes']);
    $path = sharity_ngo_report_w1_root() . '/' . $fileKey . '.pdf';
    sharity_ngo_admin_advice_file_put($path, $input['bytes']);
    sharity_ngo_admin_advice_file_read($path, $size, $input['sha256']);
    // Keep an unreferenced private file on uncertain commit. Fixture teardown owns cleanup.
    if ($expires <= time()) {
        return sharity_ngo_admin_error('unauthorized', 401);
    }
    $evidence = sharity_ngo_report_w1_tables()['evidence'];
    $where = SHARITY_NGO_REPORT_W1_SCOPE;
    $write = $existing === null
        ? sharity_ngo_admin_advice_query($db, "INSERT INTO {$evidence}
            (ngo_id, representation_id, grant_hash, report_id, slot, revision, input_version, file_key, sha256, size_bytes)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [...$keys, $slot, $revision, $version, $fileKey, $input['sha256'], $size])
        : sharity_ngo_admin_advice_query($db, "UPDATE {$evidence}
            SET revision = ?, input_version = ?, file_key = ?, sha256 = ?, size_bytes = ?
            WHERE {$where} AND slot = ? AND revision = ?",
            [$revision, $version, $fileKey, $input['sha256'], $size, ...$keys, $slot, $existing['revision']]);
    $table = sharity_ngo_report_table();
    $update = sharity_ngo_admin_advice_query($db, "UPDATE {$table} SET version = version + 1
        WHERE {$where} AND version = ? AND state = 'draft'", [...$keys, $version]);
    if ($write->affected_rows !== 1 || $update->affected_rows !== 1) {
        throw new RuntimeException('Private report attachment update could not be verified.');
    }
    return sharity_ngo_admin_response(['ok' => true, 'version' => $version + 1,
        'evidence' => sharity_ngo_report_w1_evidence_view(['slot' => $slot, 'revision' => $revision, 'size_bytes' => $size])],
        $existing === null ? 201 : 200);
}

function sharity_ngo_report_w1_draft_route(
    mysqli $db, array $keys, array $report, WP_REST_Request $request, string $operation, int $expires
): WP_REST_Response {
    $version = (int) $report['version'];
    $read = $operation === 'draft_get';
    $approve = $operation === 'draft_approve';
    $input = $read ? [] : sharity_ngo_report_w1_payload($request, $approve);
    if ($input === null) {
        return sharity_ngo_admin_error('invalid_report', 422);
    }
    $table = sharity_ngo_report_w1_tables()['drafts'];
    $where = SHARITY_NGO_REPORT_W1_SCOPE;
    $stored = $read ? null : (sharity_ngo_admin_advice_rows($db,
        "SELECT draft_id, report_version, payload, approved_version FROM {$table} WHERE {$where} AND draft_id = ?",
        [...$keys, $input[$approve ? 'draft_id' : 'request_id']])[0] ?? null);
    $active = $report['state'] === 'draft' ? (sharity_ngo_admin_advice_rows($db,
        "SELECT draft_id, payload FROM {$table} WHERE {$where} AND report_version = ? ORDER BY sequence_id DESC LIMIT 1",
        [...$keys, $version])[0] ?? null) : null;

    if ($read) {
        return $active === null ? sharity_ngo_admin_error('report_not_found', 404)
            : sharity_ngo_admin_response(['ok' => true, 'draft' => json_decode($active['payload'], true, 8, JSON_THROW_ON_ERROR)]);
    }
    if ($stored !== null && (int) $stored['report_version'] === $input['version']) {
        $savedDraft = json_decode($stored['payload'], true, 8, JSON_THROW_ON_ERROR);
        if (!$approve) {
            return sharity_ngo_admin_response(['ok' => true, 'draft' => $savedDraft]);
        }
        if ($report['state'] === 'draft' && (int) $stored['approved_version'] === $version
            && hash_equals($savedDraft['review_digest'], $input['review_digest'])) {
            return sharity_ngo_admin_response(['ok' => true, 'report' => sharity_ngo_report_w1_detail($db, $keys, $report)]);
        }
    }
    if ($report['state'] !== 'draft' || $input['version'] !== $version || (!$approve && $stored !== null)) {
        return sharity_ngo_admin_error('report_conflict', 409);
    }
    if ($approve && ($stored === null || $active === null || $active['draft_id'] !== $stored['draft_id'])) {
        return sharity_ngo_admin_error('preview_changed', 409);
    }
    $evidence = sharity_ngo_report_w1_evidence($db, $keys);
    $draft = sharity_ngo_report_w1_draft($input[$approve ? 'draft_id' : 'request_id'], $report, $evidence, $keys);
    if ($draft === null) {
        return $approve ? sharity_ngo_admin_error('preview_changed', 409) : sharity_ngo_admin_error('report_unavailable', 503);
    }
    // Only the pinned synthetic evidence is supplied to the offline replay.
    sharity_ngo_report_w1_bytes($evidence[1]);
    if ($expires <= time()) {
        return sharity_ngo_admin_error('unauthorized', 401);
    }
    if (!$approve) {
        sharity_ngo_admin_advice_query($db, "INSERT INTO {$table}
            (ngo_id, representation_id, grant_hash, report_id, draft_id, report_version, payload)
            VALUES (?, ?, ?, ?, ?, ?, ?)",
            [...$keys, $draft['draft_id'], $version, json_encode($draft, JSON_THROW_ON_ERROR)]);
        return sharity_ngo_admin_response(['ok' => true, 'draft' => $draft], 201);
    }
    if (!isset($savedDraft) || $savedDraft !== $draft || !hash_equals($draft['review_digest'], $input['review_digest'])) {
        return sharity_ngo_admin_error('preview_changed', 409);
    }
    $result = sharity_ngo_report_change($db, array_slice($keys, 0, 3), $report, 'edit',
        ['version' => $version, 'period' => $report['period'], 'narrative' => $draft['narrative']]);
    if ($result->get_status() !== 200) {
        return $result;
    }
    $audit = sharity_ngo_admin_advice_query($db, "UPDATE {$table}
        SET approved_version = ?, approved_at = UTC_TIMESTAMP()
        WHERE {$where} AND draft_id = ? AND approved_version IS NULL", [$version + 1, ...$keys, $draft['draft_id']]);
    if ($audit->affected_rows !== 1) {
        throw new RuntimeException('Private report approval could not be verified.');
    }
    $updated = $result->get_data()['report'];
    return sharity_ngo_admin_response(['ok' => true, 'report' => sharity_ngo_report_w1_detail($db, $keys, $updated)]);
}
