<?php

function sharity_ngo_admin_advice_db(): mysqli
{
    global $wpdb;
    if (!$wpdb->dbh instanceof mysqli || preg_match('/\A[A-Za-z0-9_]+\z/', $wpdb->prefix) !== 1) {
        throw new RuntimeException('Advice database unavailable.');
    }
    return $wpdb->dbh;
}

function sharity_ngo_admin_advice_tables(): array
{
    global $wpdb;
    return [
        'cases' => $wpdb->prefix . 'sharity_ngo_advice_cases',
        'files' => $wpdb->prefix . 'sharity_ngo_advice_files',
        'representation' => $wpdb->prefix . SHARITY_NGO_ADMIN_REPRESENTATION_TABLE,
        'catalog' => $wpdb->prefix . 'sharity_ngo_catalog',
    ];
}

function sharity_ngo_admin_advice_query(mysqli $db, string $sql, array $parameters = []): mysqli_stmt
{
    $statement = $db->prepare($sql);
    if (!$statement instanceof mysqli_stmt || !$statement->execute($parameters)) {
        throw new RuntimeException('Advice query failed.');
    }
    return $statement;
}

function sharity_ngo_admin_advice_rows(mysqli $db, string $sql, array $parameters = []): array
{
    $result = sharity_ngo_admin_advice_query($db, $sql, $parameters)->get_result();
    if (!$result instanceof mysqli_result) {
        throw new RuntimeException('Advice result unavailable.');
    }
    return $result->fetch_all(MYSQLI_ASSOC);
}

function sharity_ngo_admin_advice_schema_apply(): void
{
    $db = sharity_ngo_admin_advice_db();
    ['cases' => $cases, 'files' => $files] = sharity_ngo_admin_advice_tables();
    if (!$db->query("CREATE TABLE IF NOT EXISTS {$cases} (
        id char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
        ngo_id bigint unsigned NOT NULL,
        representation_id bigint unsigned NOT NULL,
        grant_hash char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        request_key char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        state varchar(12) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'draft',
        category varchar(12) CHARACTER SET ascii COLLATE ascii_bin NULL,
        question text NULL,
        submit_hash char(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
        created_at datetime NOT NULL,
        submitted_at datetime NULL,
        UNIQUE KEY intake_key (representation_id, request_key),
        KEY draft_expiry (state, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4")
        || !$db->query("CREATE TABLE IF NOT EXISTS {$files} (
        case_id char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        slot tinyint unsigned NOT NULL,
        mime varchar(24) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        size_bytes int unsigned NOT NULL,
        sha256 char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        PRIMARY KEY (case_id, slot)
    ) ENGINE=InnoDB DEFAULT CHARSET=ascii COLLATE=ascii_bin")) {
        throw new RuntimeException('Advice schema unavailable.');
    }
    sharity_ngo_admin_advice_check_engines($db, [$cases, $files]);
    $indexes = sharity_ngo_admin_advice_rows($db, "SHOW INDEX FROM {$cases} WHERE Key_name = 'intake_key'");
    if (count($indexes) !== 2 || array_column($indexes, 'Column_name') !== ['representation_id', 'request_key']
        || array_sum(array_column($indexes, 'Non_unique')) !== 0) {
        throw new RuntimeException('Advice intake key could not be verified.');
    }
}

function sharity_ngo_admin_advice_check_engines(mysqli $db, array $tables): void
{
    $placeholders = implode(', ', array_fill(0, count($tables), '?'));
    $result = sharity_ngo_admin_advice_rows($db, "SELECT COUNT(*) AS found FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = DATABASE() AND ENGINE = 'InnoDB' AND TABLE_NAME IN ({$placeholders})", $tables);
    if ((int) $result[0]['found'] !== count($tables)) {
        throw new RuntimeException('Transactional advice storage unavailable.');
    }
}

function sharity_ngo_admin_advice_transaction(mysqli $db, callable $action): mixed
{
    if (!$db->begin_transaction()) {
        throw new RuntimeException('Advice transaction unavailable.');
    }
    try {
        $result = $action($db);
        if (!$db->commit()) {
            throw new RuntimeException('Advice commit could not be verified.');
        }
        return $result;
    } catch (Throwable $failure) {
        $db->rollback();
        throw $failure;
    }
}

function sharity_ngo_admin_advice_scope(mysqli $db, array $pairs, array $session): ?array
{
    ['representation' => $representation, 'catalog' => $catalog] = sharity_ngo_admin_advice_tables();
    $rows = sharity_ngo_admin_advice_rows($db, "SELECT r.id, r.ngo_id
        FROM {$representation} r JOIN {$catalog} c ON c.sharity_ngo_id = r.ngo_id AND c.is_active = 1
        WHERE ((r.ngo_id = ? AND r.id = ?) OR (r.ngo_id = ? AND r.id = ?))
          AND r.subject_ref = ? AND r.state = 'active' AND r.open_slot = 1
        FOR UPDATE", [$pairs[0][0], $pairs[0][1], $pairs[1][0], $pairs[1][1], $session['subject_ref']]);
    if (count($rows) !== 1) {
        return null;
    }
    return ['ngo_id' => (int) $rows[0]['ngo_id'], 'representation_id' => (int) $rows[0]['id'], 'grant_hash' => $session['owner_grant_hash']];
}

function sharity_ngo_admin_advice_case(mysqli $db, string $id, array $scope): ?array
{
    $cases = sharity_ngo_admin_advice_tables()['cases'];
    return sharity_ngo_admin_advice_rows($db, "SELECT * FROM {$cases}
        WHERE id = ? AND ngo_id = ? AND representation_id = ? AND grant_hash = ?
          AND (state <> 'draft' OR created_at > UTC_TIMESTAMP() - INTERVAL 1 DAY)
        FOR UPDATE", [$id, $scope['ngo_id'], $scope['representation_id'], $scope['grant_hash']])[0] ?? null;
}

function sharity_ngo_admin_advice_files(mysqli $db, string $caseId): array
{
    $files = sharity_ngo_admin_advice_tables()['files'];
    return sharity_ngo_admin_advice_rows($db, "SELECT slot, mime, size_bytes, sha256 FROM {$files}
        WHERE case_id = ? ORDER BY slot", [$caseId]);
}

function sharity_ngo_admin_advice_purge_drafts(): int
{
    $root = sharity_ngo_admin_advice_file_root();
    $db = sharity_ngo_admin_advice_db();
    ['cases' => $cases, 'files' => $files] = sharity_ngo_admin_advice_tables();
    sharity_ngo_admin_advice_check_engines($db, [$cases, $files]);
    $expired = sharity_ngo_admin_advice_rows($db, "SELECT id FROM {$cases}
        WHERE state = 'draft' AND created_at <= UTC_TIMESTAMP() - INTERVAL 1 DAY ORDER BY created_at LIMIT 50");
    $count = 0;
    $failed = 0;
    foreach ($expired as ['id' => $id]) {
        try {
            $count += sharity_ngo_admin_advice_transaction($db, static function (mysqli $db) use ($cases, $files, $root, $id): int {
                if (!sharity_ngo_admin_advice_rows($db, "SELECT id FROM {$cases} WHERE id = ? AND state = 'draft'
                    AND created_at <= UTC_TIMESTAMP() - INTERVAL 1 DAY FOR UPDATE", [$id])) {
                    return 0;
                }
                // Expired drafts are already inaccessible. Keep the row until physical cleanup finishes
                // so that a later run can finish deleting the case after a partial cleanup.
                foreach ([1, 2, 3] as $slot) {
                    $path = sharity_ngo_admin_advice_file_path($root, $id, $slot);
                    foreach ([$path, $path . '.partial'] as $candidate) {
                        if ((file_exists($candidate) || is_link($candidate)) && !@unlink($candidate)) {
                            throw new RuntimeException('Expired advice attachment could not be removed.');
                        }
                    }
                }
                sharity_ngo_admin_advice_sync_directory($root);
                sharity_ngo_admin_advice_query($db, "DELETE FROM {$files} WHERE case_id = ?", [$id]);
                sharity_ngo_admin_advice_query($db, "DELETE FROM {$cases} WHERE id = ?", [$id]);
                return 1;
            });
        } catch (Throwable $failure) {
            $failed++;
        }
    }
    if ($failed > 0) {
        throw new RuntimeException(sprintf('Advice draft cleanup incomplete: %d removed, %d pending.', $count, $failed));
    }
    return $count;
}
