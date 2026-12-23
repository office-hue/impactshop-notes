<?php

function sharity_ngo_report_w2_enabled(): bool
{
    return defined('SHARITY_NGO_REPORT_W2_SYNTHETIC') && SHARITY_NGO_REPORT_W2_SYNTHETIC === true
        && sharity_ngo_report_w1_enabled() && sharity_ngo_report_stage_config() !== null;
}

function sharity_ngo_report_w2_table(): string
{
    global $wpdb;
    return $wpdb->prefix . 'sharity_ngo_report_publications';
}

function sharity_ngo_report_w2_schema(string $database): void
{
    if (!sharity_ngo_report_w2_enabled()) {
        throw new RuntimeException('Synthetic report publication is disabled.');
    }
    $db = sharity_ngo_admin_advice_db();
    sharity_ngo_report_require_stage_database($db, $database);
    $table = sharity_ngo_report_w2_table();
    if (!$db->query("CREATE TABLE IF NOT EXISTS {$table} (
        ngo_id bigint unsigned NOT NULL,
        representation_id bigint unsigned NOT NULL,
        grant_hash char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        report_id char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        publication_version int unsigned NOT NULL,
        report_version int unsigned NOT NULL,
        request_id char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        request_digest char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        publication_id char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        preview_digest char(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
        slug varchar(191) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        period char(7) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        state enum('held','ready','published','withdrawn') NOT NULL,
        summary varchar(600) NULL,
        classification enum('ngo_reported','confirmed_support','calculated') NULL,
        reviewed_by bigint unsigned NOT NULL,
        changed_at datetime NOT NULL,
        issued_at datetime NULL,
        expires_at datetime NULL,
        PRIMARY KEY (ngo_id, representation_id, grant_hash, report_id, publication_version),
        UNIQUE KEY request_replay (ngo_id, representation_id, grant_hash, report_id, request_id),
        KEY public_ngo (ngo_id, state, issued_at, publication_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4")) {
        throw new RuntimeException('Public impact fixture schema unavailable.');
    }
    sharity_ngo_admin_advice_check_engines($db, [$table]);
    $indexes = sharity_ngo_admin_advice_rows($db,
        "SHOW INDEX FROM {$table} WHERE Key_name IN ('PRIMARY', 'request_replay')");
    $expected = [
        'PRIMARY' => ['ngo_id', 'representation_id', 'grant_hash', 'report_id', 'publication_version'],
        'request_replay' => ['ngo_id', 'representation_id', 'grant_hash', 'report_id', 'request_id'],
    ];
    $actual = [];
    foreach ($indexes as $index) {
        if ((int) $index['Non_unique'] !== 0 || $index['Sub_part'] !== null) {
            throw new RuntimeException('Invalid publication authority index.');
        }
        $actual[$index['Key_name']][(int) $index['Seq_in_index'] - 1] = $index['Column_name'];
    }
    foreach ($expected as $name => $columns) {
        if (($actual[$name] ?? null) !== $columns) {
            throw new RuntimeException('Publication scope or replay index unavailable.');
        }
    }
}

function sharity_ngo_report_w2_catalog_slug(mysqli $db, string $ngoId): ?string
{
    $catalog = sharity_ngo_admin_advice_tables()['catalog'];
    $rows = sharity_ngo_admin_advice_rows($db, "SELECT slug FROM {$catalog}
        WHERE sharity_ngo_id = ? AND is_active = 1 LIMIT 2", [$ngoId]);
    return count($rows) === 1 && sharity_ngo_admin_publication_slug($rows[0]['slug']) ? $rows[0]['slug'] : null;
}

function sharity_ngo_report_w2_current(mysqli $db, array $keys): ?array
{
    $table = sharity_ngo_report_w2_table();
    $scope = SHARITY_NGO_REPORT_W1_SCOPE;
    return sharity_ngo_admin_advice_rows($db, "SELECT * FROM {$table}
        WHERE {$scope} ORDER BY publication_version DESC LIMIT 1 FOR UPDATE", $keys)[0] ?? null;
}

function sharity_ngo_report_w2_preview_digest(array $keys, array $row): string
{
    return hash('sha256', json_encode([1, 'public', array_map('strval', $keys), (int) $row['report_version'],
        (int) $row['publication_version'], $row['publication_id'], $row['slug'], $row['period'],
        $row['classification'], $row['summary'], $row['expires_at'], (int) $row['reviewed_by']], JSON_THROW_ON_ERROR));
}

function sharity_ngo_report_w2_view(array $report, ?array $row): array
{
    $view = ['report_version' => (int) $report['version'],
        'publication_version' => (int) ($row['publication_version'] ?? 1), 'state' => $row['state'] ?? 'pending_review'];
    if ($row !== null && ($report['state'] !== 'submitted' || (int) $row['report_version'] !== $view['report_version'])) {
        $view['state'] = 'pending_review';
    }
    if (isset($row['expires_at']) && sharity_ngo_report_w2_utc($row['expires_at']) <= time()
        && in_array($view['state'], ['ready', 'published'], true)) {
        $view['state'] = 'expired';
    }
    if ($view['state'] === 'ready') {
        $view += ['audience' => 'public', 'preview_digest' => $row['preview_digest'], 'period' => $row['period'],
            'classification' => $row['classification'], 'summary' => $row['summary'],
            'expires_at' => gmdate('Y-m-d\TH:i:s\Z', sharity_ngo_report_w2_utc($row['expires_at']))];
    }
    if (in_array($view['state'], ['published', 'withdrawn', 'expired'], true)) {
        $view['publication_id'] = $row['publication_id'];
    }
    return $view;
}

function sharity_ngo_report_w2_store(mysqli $db, array $keys, array $row): void
{
    $table = sharity_ngo_report_w2_table();
    $write = sharity_ngo_admin_advice_query($db, "INSERT INTO {$table}
        (ngo_id, representation_id, grant_hash, report_id, publication_version, report_version,
         request_id, request_digest, publication_id, preview_digest, slug, period, state, summary, classification,
         reviewed_by, changed_at, issued_at, expires_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?, ?)", [
        ...$keys, $row['publication_version'], $row['report_version'], $row['request_id'], $row['request_digest'],
        $row['publication_id'], $row['preview_digest'], $row['slug'], $row['period'], $row['state'],
        $row['summary'], $row['classification'], $row['reviewed_by'], $row['issued_at'], $row['expires_at'],
    ]);
    if ($write->affected_rows !== 1) {
        throw new RuntimeException('Publication transition could not be verified.');
    }
}

function sharity_ngo_report_w2_replay(mysqli $db, array $keys, array $input): ?array
{
    $table = sharity_ngo_report_w2_table();
    $scope = SHARITY_NGO_REPORT_W1_SCOPE;
    return sharity_ngo_admin_advice_rows($db, "SELECT publication_version, request_digest FROM {$table}
        WHERE {$scope} AND request_id = ?", [...$keys, $input['request_id']])[0] ?? null;
}

function sharity_ngo_report_w2_writer(
    mysqli $db, array $keys, array $report, WP_REST_Request $request, string $operation, int $expires
): WP_REST_Response {
    $row = sharity_ngo_report_w2_current($db, $keys);
    if ($operation === 'publication_read') {
        return sharity_ngo_admin_response(['ok' => true, 'publication' => sharity_ngo_report_w2_view($report, $row)]);
    }
    $action = $operation === 'publication_approve' ? 'approve' : 'withdraw';
    $input = sharity_ngo_report_w2_input($request->get_body(), (string) $request->get_header('content-type'), $action);
    if ($input === null) {
        return sharity_ngo_admin_error('invalid_publication', 422);
    }
    $digest = hash('sha256', json_encode([$action, $input], JSON_THROW_ON_ERROR));
    $replay = sharity_ngo_report_w2_replay($db, $keys, $input);
    if ($replay !== null) {
        return $row !== null && (int) $row['publication_version'] === (int) $replay['publication_version']
            && hash_equals($replay['request_digest'], $digest)
            ? sharity_ngo_admin_response(['ok' => true, 'publication' => sharity_ngo_report_w2_view($report, $row)])
            : sharity_ngo_admin_error('publication_conflict', 409);
    }
    if ($row === null || (int) $row['publication_version'] !== $input['publication_version']
        || $input['publication_version'] >= 4294967294) {
        return sharity_ngo_admin_error('publication_conflict', 409);
    }
    if ($action === 'approve') {
        $slug = sharity_ngo_report_w2_catalog_slug($db, (string) $keys[0]);
        if ($report['state'] !== 'submitted' || $row['state'] !== 'ready'
            || (int) $report['version'] !== $input['report_version']
            || (int) $row['report_version'] !== $input['report_version']
            || $slug === null || $row['slug'] !== $slug
            || sharity_ngo_report_w2_utc($row['expires_at']) <= time()
            || !is_string($row['preview_digest']) || !hash_equals($row['preview_digest'], $input['preview_digest'])
            || !hash_equals(sharity_ngo_report_w2_preview_digest($keys, $row), $input['preview_digest'])) {
            return sharity_ngo_admin_error('preview_changed', 409);
        }
        $row['state'] = 'published';
        $row['issued_at'] = gmdate('Y-m-d H:i:s');
    } else {
        if ($row['state'] !== 'published' || $row['publication_id'] !== $input['publication_id']) {
            return sharity_ngo_admin_error('publication_conflict', 409);
        }
        $row['state'] = 'withdrawn';
        $row['summary'] = $row['classification'] = $row['preview_digest'] = null;
    }
    if ($expires <= time()) {
        return sharity_ngo_admin_error('unauthorized', 401);
    }
    $row['publication_version'] = $input['publication_version'] + 1;
    $row['request_id'] = $input['request_id'];
    $row['request_digest'] = $digest;
    sharity_ngo_report_w2_store($db, $keys, $row);
    return sharity_ngo_admin_response(['ok' => true, 'publication' => sharity_ngo_report_w2_view($report, $row)]);
}

function sharity_ngo_report_w2_review(mysqli $db, array $config, array $input, int $operator): array
{
    $cases = sharity_ngo_report_table();
    $representation = null;
    foreach ($config['participants'] as [$ngoId, $candidate]) {
        if ((string) $ngoId === $input['ngo_id']) {
            $representation = $candidate;
            break;
        }
    }
    if ($representation === null) {
        throw new DomainException('report_not_found');
    }
    $matches = sharity_ngo_admin_advice_rows($db, "SELECT report_id, grant_hash, period, narrative, state, version
        FROM {$cases} WHERE ngo_id = ? AND representation_id = ? AND report_id = ? LIMIT 2 FOR UPDATE",
        [$input['ngo_id'], $representation, $input['report_id']]);
    if (count($matches) !== 1 || $matches[0]['state'] !== 'submitted' || (int) $matches[0]['version'] !== $input['report_version']) {
        throw new DomainException('review_report_conflict');
    }
    $report = $matches[0];
    $keys = [$input['ngo_id'], $representation, $report['grant_hash'], $report['report_id']];
    $current = sharity_ngo_report_w2_current($db, $keys);
    $digest = hash('sha256', json_encode(['review', $operator, $input], JSON_THROW_ON_ERROR));
    $replay = sharity_ngo_report_w2_replay($db, $keys, $input);
    if ($replay !== null) {
        if ((int) ($current['publication_version'] ?? 0) === (int) $replay['publication_version']
            && hash_equals($replay['request_digest'], $digest)) {
            return sharity_ngo_report_w2_view($report, $current);
        }
        throw new DomainException('review_publication_conflict');
    }
    $version = (int) ($current['publication_version'] ?? 1);
    $slug = sharity_ngo_report_w2_catalog_slug($db, $input['ngo_id']);
    if ($version !== $input['publication_version'] || $version >= 4294967294 || $slug === null) {
        throw new DomainException('review_publication_conflict');
    }

    $summary = null;
    if ($input['decision'] === 'clear') {
        $summary = $report['period'] === '2026-10' ? match ($report['narrative']) {
            SHARITY_NGO_REPORT_W1_FIXTURE_STATEMENT => 'A szervezet 2026 októberében átadásról számolt be.',
            SHARITY_NGO_REPORT_W1_FIXTURE_DRAFT_TEXT => 'A szervezet 12 illusztrációs készlet átadásáról számolt be.',
            default => null,
        } : null;
    }
    if ($input['decision'] === 'clear' && $summary === null) {
        throw new DomainException('review_fixture_not_supported');
    }
    $row = ['publication_version' => $version + 1, 'report_version' => $input['report_version'],
        'request_id' => $input['request_id'], 'request_digest' => $digest, 'slug' => $slug,
        'publication_id' => $current['publication_id'] ?? bin2hex(random_bytes(16)), 'period' => $report['period'],
        'state' => $summary === null ? 'held' : 'ready', 'summary' => $summary,
        'classification' => $summary === null ? null : 'ngo_reported',
        'reviewed_by' => $operator, 'issued_at' => null, 'preview_digest' => null,
        'expires_at' => $summary === null ? null : gmdate('Y-m-d H:i:s', time() + DAY_IN_SECONDS)];
    if ($summary !== null) {
        $row['preview_digest'] = sharity_ngo_report_w2_preview_digest($keys, $row);
    }
    sharity_ngo_report_w2_store($db, $keys, $row);
    return sharity_ngo_report_w2_view($report, $row);
}

function sharity_ngo_report_w2_reader(WP_REST_Request $request): WP_REST_Response
{
    $query = $request->get_query_params();
    $id = $query['ngo_id'] ?? null;
    $slug = $query['slug'] ?? null;
    $notFound = ['ok' => false, 'error' => 'impact_not_found'];
    if (!sharity_ngo_report_w2_enabled() || count($query) !== 2 || !is_string($id)
        || !preg_match('/\A[1-9][0-9]{0,19}\z/', $id) || !sharity_ngo_admin_publication_slug($slug)) {
        return sharity_ngo_admin_public_profile_response($notFound, 404);
    }
    $config = sharity_ngo_report_stage_config();
    $participants = array_map('strval', array_column($config['participants'], 0));
    if (!in_array($id, $participants, true)) {
        return sharity_ngo_admin_public_profile_response($notFound, 404);
    }
    try {
        $db = sharity_ngo_admin_advice_db();
        sharity_ngo_report_require_stage_database($db, $config['database']);
        $table = sharity_ngo_report_w2_table();
        $cases = sharity_ngo_report_table();
        ['representation' => $representation, 'catalog' => $catalog] = sharity_ngo_admin_advice_tables();
        $grants = impactshop_identity_owner_grant_table();
        sharity_ngo_admin_advice_check_engines($db, [$table, $cases, $representation, $catalog, $grants]);
        if (sharity_ngo_report_w2_catalog_slug($db, $id) !== $slug) {
            return sharity_ngo_admin_public_profile_response($notFound, 404);
        }
        $rows = sharity_ngo_admin_advice_rows($db, "SELECT p.publication_id, p.period, p.classification, p.summary,
                p.issued_at, p.expires_at, p.publication_version, p.state
            FROM {$table} p
            JOIN {$catalog} c ON c.sharity_ngo_id = p.ngo_id AND c.is_active = 1 AND c.slug = p.slug
            JOIN {$representation} r ON r.id = p.representation_id AND r.ngo_id = p.ngo_id
                AND r.state = 'active' AND r.open_slot = 1
            JOIN {$grants} g ON g.grant_hash = p.grant_hash AND g.state = 'active' AND g.revoked_at IS NULL
                AND g.expires_at > UTC_TIMESTAMP()
            JOIN {$cases} s ON s.ngo_id = p.ngo_id AND s.representation_id = p.representation_id
                AND s.grant_hash = p.grant_hash AND s.report_id = p.report_id
                AND s.state = 'submitted' AND s.version = p.report_version
            WHERE p.ngo_id = ? AND p.slug = ? AND p.state = 'published'
              AND p.issued_at <= UTC_TIMESTAMP() AND p.expires_at > UTC_TIMESTAMP()
              AND NOT EXISTS (SELECT 1 FROM {$table} newer
                WHERE newer.ngo_id = p.ngo_id AND newer.representation_id = p.representation_id
                    AND newer.grant_hash = p.grant_hash AND newer.report_id = p.report_id
                    AND newer.publication_version > p.publication_version)
            ORDER BY p.issued_at DESC, p.publication_id ASC LIMIT 10", [$id, $slug]);
        $now = time();
        $items = array_values(array_filter(array_map(static fn(array $row) => sharity_ngo_report_w2_public_item($row, $now), $rows)));
        return sharity_ngo_admin_public_profile_response(['ok' => true, 'version' => 1,
            'ngo_id' => $id, 'slug' => $slug, 'items' => $items], 200);
    } catch (Throwable $failure) {
        return sharity_ngo_admin_public_profile_response(['ok' => false, 'error' => 'impact_unavailable'], 503);
    }
}

add_action('rest_api_init', static function (): void {
    if (sharity_ngo_report_w2_enabled()) {
        register_rest_route('sharity/v1', '/ngo-card/impact', ['methods' => 'GET',
            'callback' => 'sharity_ngo_report_w2_reader', 'permission_callback' => '__return_true']);
    }
});

if (defined('WP_CLI') && WP_CLI) {
    WP_CLI::add_command('sharity ngo-admin report-w2-stage-schema', static function (array $args, array $options): void {
        if (count($args) !== 1 || !isset($options['apply']) || !sharity_ngo_report_stage_database($args[0])) {
            WP_CLI::error('Synthetic report publication database and --apply required.');
        }
        sharity_ngo_report_w2_schema($args[0]);
        WP_CLI::success('Synthetic report publication schema verified.');
    }, ['synopsis' => '<database> [--apply]']);
    WP_CLI::add_command('sharity ngo-admin report-w2-review', static function (array $args): void {
        $operator = get_current_user_id();
        if (!sharity_ngo_report_w2_enabled() || !defined('SHARITY_NGO_REPORT_W2_REVIEWER_ID')
            || $operator < 1 || $operator !== SHARITY_NGO_REPORT_W2_REVIEWER_ID || !current_user_can('manage_options')) {
            WP_CLI::error('Synthetic report reviewer required.');
        }
        if (count($args) !== 6) {
            WP_CLI::error('Synthetic report review arguments required.');
        }
        [$ngo, $reportId, $reportVersion, $publicationVersion, $decision, $requestId] = $args;
        foreach ([$ngo, $reportVersion, $publicationVersion] as $number) {
            if (!preg_match('/\A[1-9][0-9]{0,9}\z/', $number)) {
                WP_CLI::error('Invalid synthetic report review arguments.');
            }
        }
        if (!preg_match('/\A[a-f0-9]{32}\z/', $reportId) || !preg_match('/\A[a-f0-9]{32}\z/', $requestId)
            || !in_array($decision, ['clear', 'hold'], true)
            || !sharity_ngo_report_w1_version((int) $reportVersion) || !sharity_ngo_report_w1_version((int) $publicationVersion)) {
            WP_CLI::error('Invalid synthetic report review arguments.');
        }
        $config = sharity_ngo_report_stage_config();
        $db = sharity_ngo_admin_advice_db();
        sharity_ngo_report_require_stage_database($db, $config['database']);
        sharity_ngo_admin_advice_check_engines($db, [sharity_ngo_report_table(), sharity_ngo_report_w2_table(),
            sharity_ngo_admin_advice_tables()['catalog']]);
        try {
            $view = sharity_ngo_admin_advice_transaction($db, static fn(mysqli $db) => sharity_ngo_report_w2_review($db, $config, [
                'ngo_id' => $ngo, 'report_id' => $reportId, 'report_version' => (int) $reportVersion,
                'publication_version' => (int) $publicationVersion, 'decision' => $decision, 'request_id' => $requestId,
            ], $operator));
        } catch (DomainException $error) {
            WP_CLI::error($error->getMessage());
        }
        WP_CLI::log(wp_json_encode(['state' => $view['state'], 'publication_version' => $view['publication_version']]));
    }, ['synopsis' => '<ngo-id> <report-id> <report-version> <publication-version> <clear-or-hold> <request-id>']);
}
