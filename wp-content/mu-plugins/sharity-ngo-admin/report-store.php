<?php

function sharity_ngo_report_table(): string
{
    global $wpdb;
    return $wpdb->prefix . 'sharity_ngo_report_cases';
}

function sharity_ngo_report_stage_database(mixed $value): bool
{
    return is_string($value)
        && preg_match('/\A(?:test_sharity_ngo_report|sharityh_ngo_report_stage)(?:_[a-z0-9]+)*\z/', $value) === 1;
}

function sharity_ngo_report_require_stage_database(mysqli $db, string $database): void
{
    if (!sharity_ngo_report_stage_database($database)
        || ($db->query('SELECT DATABASE()')->fetch_row()[0] ?? null) !== $database) {
        throw new RuntimeException('Report stage database mismatch.');
    }
}

function sharity_ngo_report_schema(string $database): void
{
    $db = sharity_ngo_admin_advice_db();
    sharity_ngo_report_require_stage_database($db, $database);
    sharity_ngo_report_check_table($db, true);
}

function sharity_ngo_report_check_table(mysqli $db, bool $apply): bool
{
    $table = sharity_ngo_report_table();
    $exists = sharity_ngo_admin_advice_rows($db,
        'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$table]);
    if (!$exists) {
        if (!$apply) {
            return false;
        }
        if (!$db->query("CREATE TABLE {$table} (
            ngo_id bigint unsigned NOT NULL,
            representation_id bigint unsigned NOT NULL,
            grant_hash char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
            report_id char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
            create_digest char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
            period char(7) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
            narrative text NOT NULL,
            version int unsigned NOT NULL,
            state enum('draft','submitted') NOT NULL,
            created_at datetime NOT NULL,
            submitted_at datetime NULL,
            PRIMARY KEY (ngo_id, representation_id, grant_hash, report_id),
            KEY recent (ngo_id, representation_id, grant_hash, created_at, report_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4")) {
            throw new RuntimeException('Report schema unavailable.');
        }
    }
    sharity_ngo_admin_advice_check_engines($db, [$table]);
    $columns = sharity_ngo_admin_advice_rows($db, "SHOW FULL COLUMNS FROM {$table}");
    $expected = [
        'ngo_id' => ['bigint unsigned', 'NO'], 'representation_id' => ['bigint unsigned', 'NO'],
        'grant_hash' => ['char(64)', 'NO'], 'report_id' => ['char(32)', 'NO'],
        'create_digest' => ['char(64)', 'NO'], 'period' => ['char(7)', 'NO'], 'narrative' => ['text', 'NO'],
        'version' => ['int unsigned', 'NO'], 'state' => ["enum('draft','submitted')", 'NO'],
        'created_at' => ['datetime', 'NO'], 'submitted_at' => ['datetime', 'YES'],
    ];
    $actual = [];
    foreach ($columns as $column) {
        $type = preg_replace('/^(bigint|int)\(\d+\)/', '$1', $column['Type']);
        $actual[$column['Field']] = [$type, $column['Null']];
        if (in_array($column['Field'], ['grant_hash', 'report_id', 'create_digest', 'period'], true)
            && $column['Collation'] !== 'ascii_bin') {
            throw new RuntimeException('Unexpected report identifier collation.');
        }
    }
    if ($actual !== $expected) {
        throw new RuntimeException('Unexpected report columns.');
    }
    $keys = sharity_ngo_admin_advice_rows($db, "SHOW INDEX FROM {$table} WHERE Non_unique = 0");
    usort($keys, static fn(array $a, array $b) => (int) $a['Seq_in_index'] <=> (int) $b['Seq_in_index']);
    if (array_column($keys, 'Key_name') !== array_fill(0, 4, 'PRIMARY')
        || array_column($keys, 'Column_name') !== ['ngo_id', 'representation_id', 'grant_hash', 'report_id']
        || array_filter($keys, static fn(array $row) => $row['Sub_part'] !== null)) {
        throw new RuntimeException('Report schema does not enforce the scope key.');
    }
    $recent = sharity_ngo_admin_advice_rows($db, "SHOW INDEX FROM {$table} WHERE Key_name = 'recent'");
    usort($recent, static fn(array $a, array $b) => (int) $a['Seq_in_index'] <=> (int) $b['Seq_in_index']);
    if (array_column($recent, 'Column_name') !== ['ngo_id', 'representation_id', 'grant_hash', 'created_at', 'report_id']
        || array_filter($recent, static fn(array $row) => $row['Sub_part'] !== null)) {
        throw new RuntimeException('Unexpected report recent index.');
    }
    return true;
}

function sharity_ngo_report_read_row(mysqli $db, array $scope, string $id): ?array
{
    $table = sharity_ngo_report_table();
    return sharity_ngo_admin_advice_rows($db,
        "SELECT report_id, create_digest, period, narrative, version, state, created_at, submitted_at
         FROM {$table} WHERE ngo_id = ? AND representation_id = ? AND grant_hash = ? AND report_id = ? FOR UPDATE",
        [...$scope, $id])[0] ?? null;
}

function sharity_ngo_report_project(array $row, bool $detail): array
{
    $fields = ['report_id', 'period', 'version', 'state', 'created_at', 'submitted_at'];
    if ($detail) {
        $fields[] = 'narrative';
    }
    $view = array_intersect_key($row, array_flip($fields));
    $view['version'] = (int) $view['version'];
    return $view;
}

// The two source owners have not authorized a live reader. Only the isolated CLI fixture supplies inputs.
function sharity_ngo_report_support_read(mysqli $db, array $scope, array $report): ?array
{
    if (PHP_SAPI !== 'cli' || !defined('SHARITY_NGO_REPORT_SUPPORT_SYNTHETIC')
        || SHARITY_NGO_REPORT_SUPPORT_SYNTHETIC !== true || !preg_match('/\Ango_profile_test_[a-f0-9]{12}\z/', DB_NAME)) {
        return null;
    }
    global $wpdb;
    $name = 'report_support_' . $scope['ngo_id'] . '_' . $report['report_id'];
    $rows = sharity_ngo_admin_advice_rows($db,
        "SELECT option_name, option_value FROM {$wpdb->prefix}options WHERE option_name IN (?, ?) ORDER BY option_name FOR UPDATE",
        [$name . '_grant', $name . '_facts']);
    $locked = array_column($rows, 'option_value', 'option_name');
    $raw = $locked[$name . '_facts'] ?? '';
    $permission = $locked[$name . '_grant'] ?? '';
    if (!$raw || !$permission || strlen($raw) > 262144 || strlen($permission) > 4096) {
        return null;
    }
    $grant = json_decode($permission, true, 8);
    $facts = json_decode($raw, true, 12);
    if (!is_array($grant) || !is_array($facts) || ($grant['right'] ?? null) !== 'support_read'
        || ($grant['sources'] ?? null) !== ['shop', 'ad_network'] || ($grant['active'] ?? null) !== true
        || !is_int($grant['expires'] ?? null) || $grant['expires'] <= time()
        || ($grant['representation_id'] ?? null) !== $scope['representation_id']
        || ($grant['grant_hash'] ?? null) !== $scope['grant_hash']
        || !sharity_report_id($grant['campaign'] ?? null) || !sharity_report_id($grant['program'] ?? null)
        || !is_int($grant['revision'] ?? null) || $grant['revision'] < 1 || $grant['revision'] > 9007199254740991
        || ($facts['revision'] ?? null) !== $grant['revision']
        || ($grant['snapshot_sha256'] ?? null) !== hash('sha256', $raw)) {
        return null;
    }
    $binding = ['ngo_id' => $scope['ngo_id'], 'report_id' => $report['report_id'],
        'report_version' => $report['version'], 'period' => $report['period'],
        'campaign' => $grant['campaign'], 'program' => $grant['program']];
    foreach ($binding as $field => $value) {
        if (($grant[$field] ?? null) !== $value || ($facts[$field] ?? null) !== $value) {
            return null;
        }
    }
    return sharity_ngo_report_support_rows($facts, $binding);
}

function sharity_ngo_report_list(mysqli $db, array $scope): array
{
    $table = sharity_ngo_report_table();
    $rows = sharity_ngo_admin_advice_rows($db,
        "SELECT report_id, period, version, state, created_at, submitted_at FROM {$table}
         WHERE ngo_id = ? AND representation_id = ? AND grant_hash = ?
         ORDER BY created_at DESC, report_id DESC LIMIT 51", $scope);
    return ['reports' => array_map(static fn(array $row) => sharity_ngo_report_project($row, false), array_slice($rows, 0, 50)),
        'has_more' => count($rows) > 50];
}

function sharity_ngo_report_create_row(mysqli $db, array $scope, array $draft, int $expires): WP_REST_Response
{
    $id = $draft['report_id'];
    $digest = hash('sha256', json_encode([$draft['period'], $draft['narrative']], JSON_THROW_ON_ERROR));
    $row = sharity_ngo_report_read_row($db, $scope, $id);
    if ($expires <= time()) {
        return sharity_ngo_admin_error('unauthorized', 401);
    }
    if ($row !== null) {
        return hash_equals($row['create_digest'], $digest)
            ? sharity_ngo_admin_response(['ok' => true, 'report' => sharity_ngo_report_project($row, true)])
            : sharity_ngo_admin_error('request_conflict', 409);
    }
    $table = sharity_ngo_report_table();
    sharity_ngo_admin_advice_query($db,
        "INSERT INTO {$table} (ngo_id, representation_id, grant_hash, report_id, create_digest, period,
            narrative, version, state, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, 1, 'draft', UTC_TIMESTAMP())",
        [...$scope, $id, $digest, $draft['period'], $draft['narrative']]);
    $row = sharity_ngo_report_read_row($db, $scope, $id);
    if ($row === null) {
        throw new RuntimeException('Inserted report unavailable.');
    }
    return sharity_ngo_admin_response(['ok' => true, 'report' => sharity_ngo_report_project($row, true)], 201);
}

function sharity_ngo_report_change(mysqli $db, array $scope, array $current, string $operation, array $input): WP_REST_Response
{
    if ($current['state'] !== 'draft' || (int) $current['version'] !== $input['version']) {
        return sharity_ngo_admin_error('report_conflict', 409);
    }
    if ($operation === 'submit' && trim($current['narrative']) === '') {
        return sharity_ngo_admin_error('report_incomplete', 422);
    }
    $table = sharity_ngo_report_table();
    $keys = [...$scope, $current['report_id'], $input['version']];
    $condition = "WHERE ngo_id = ? AND representation_id = ? AND grant_hash = ? AND report_id = ?
        AND version = ? AND state = 'draft'";
    $update = $operation === 'submit'
        ? sharity_ngo_admin_advice_query($db, "UPDATE {$table} SET state = 'submitted', version = version + 1,
            submitted_at = UTC_TIMESTAMP() {$condition}", $keys)
        : sharity_ngo_admin_advice_query($db, "UPDATE {$table} SET period = ?, narrative = ?, version = version + 1
            {$condition}", [$input['period'], $input['narrative'], ...$keys]);
    if ($update->affected_rows !== 1) {
        return sharity_ngo_admin_error('report_conflict', 409);
    }
    $updated = sharity_ngo_report_read_row($db, $scope, $current['report_id']);
    if ($updated === null) {
        throw new RuntimeException('Updated report unavailable.');
    }
    return sharity_ngo_admin_response(['ok' => true, 'report' => sharity_ngo_report_project($updated, true)]);
}
