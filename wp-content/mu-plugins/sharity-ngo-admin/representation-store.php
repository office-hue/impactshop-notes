<?php

const SHARITY_NGO_ADMIN_REPRESENTATION_TABLE = 'sharity_ngo_representation';

/** Install only from the explicit WP-CLI schema command. */
function sharity_ngo_admin_store_schema_apply(): bool
{
    global $wpdb;
    $table = $wpdb->prefix . SHARITY_NGO_ADMIN_REPRESENTATION_TABLE;
    if ($wpdb->query("CREATE TABLE IF NOT EXISTS {$table} (
        id bigint unsigned NOT NULL AUTO_INCREMENT,
        ngo_id bigint unsigned NOT NULL,
        subject_ref char(76) NOT NULL,
        state varchar(8) NOT NULL,
        open_slot tinyint unsigned NULL,
        requested_at datetime NOT NULL,
        approved_by bigint unsigned NULL,
        approved_at datetime NULL,
        revoked_by bigint unsigned NULL,
        revoked_at datetime NULL,
        PRIMARY KEY (id),
        UNIQUE KEY open_pair (ngo_id, subject_ref, open_slot)
    ) ENGINE=InnoDB DEFAULT CHARSET=ascii COLLATE=ascii_bin") === false || $wpdb->last_error !== '') {
        return false;
    }

    $engine = $wpdb->get_var($wpdb->prepare(
        'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s',
        $table
    ));
    if ($engine !== 'InnoDB' || $wpdb->last_error !== '') {
        return false;
    }

    $columns = $wpdb->get_results("SHOW FULL COLUMNS FROM {$table}", ARRAY_A);
    if (!is_array($columns) || $wpdb->last_error !== '') {
        return false;
    }
    $expected = [
        'id' => ['bigint unsigned', 'NO'],
        'ngo_id' => ['bigint unsigned', 'NO'],
        'subject_ref' => ['char(76)', 'NO'],
        'state' => ['varchar(8)', 'NO'],
        'open_slot' => ['tinyint unsigned', 'YES'],
        'requested_at' => ['datetime', 'NO'],
        'approved_by' => ['bigint unsigned', 'YES'],
        'approved_at' => ['datetime', 'YES'],
        'revoked_by' => ['bigint unsigned', 'YES'],
        'revoked_at' => ['datetime', 'YES'],
    ];
    $actual = [];
    foreach ($columns as $column) {
        $type = preg_replace('/^(bigint|tinyint)\(\d+\)/', '$1', $column['Type']);
        $actual[$column['Field']] = [$type, $column['Null']];
    }
    if ($actual !== $expected || ($columns[0]['Extra'] ?? '') !== 'auto_increment'
        || ($columns[2]['Collation'] ?? '') !== 'ascii_bin' || ($columns[3]['Collation'] ?? '') !== 'ascii_bin') {
        return false;
    }

    $indexes = $wpdb->get_results("SHOW INDEX FROM {$table} WHERE Non_unique = 0", ARRAY_A);
    if (!is_array($indexes) || $wpdb->last_error !== '') {
        return false;
    }
    $unique = [];
    foreach ($indexes as $index) {
        if ($index['Sub_part'] !== null) {
            return false;
        }
        $unique[$index['Key_name']][(int) $index['Seq_in_index']] = $index['Column_name'];
    }
    ksort($unique);
    foreach ($unique as &$parts) {
        ksort($parts);
    }
    unset($parts);
    return $unique === [
        'PRIMARY' => [1 => 'id'],
        'open_pair' => [1 => 'ngo_id', 2 => 'subject_ref', 3 => 'open_slot'],
    ];
}

function sharity_ngo_admin_store_open(int $ngoId, string $subject): ?array
{
    global $wpdb;
    $table = $wpdb->prefix . SHARITY_NGO_ADMIN_REPRESENTATION_TABLE;
    $catalog = $wpdb->prefix . 'sharity_ngo_catalog';

    $row = $wpdb->get_row($wpdb->prepare(
        "SELECT r.id AS request_id, r.ngo_id, r.state
         FROM {$table} r JOIN {$catalog} c ON c.sharity_ngo_id = r.ngo_id
         WHERE r.ngo_id = %d AND r.subject_ref = %s AND r.open_slot = 1
           AND r.state IN ('pending', 'active') AND c.is_active = 1",
        $ngoId,
        $subject
    ), ARRAY_A);
    if ($wpdb->last_error !== '') {
        throw new RuntimeException('Unable to read representation.');
    }
    return $row === null ? null : [
        'request_id' => (int) $row['request_id'],
        'ngo_id' => (int) $row['ngo_id'],
        'state' => $row['state'],
    ];
}

/** A missing active catalogue row is distinct from an active NGO with no request. */
function sharity_ngo_admin_store_pilot_read(int $ngoId, string $subject): ?array
{
    global $wpdb;
    $table = $wpdb->prefix . SHARITY_NGO_ADMIN_REPRESENTATION_TABLE;
    $catalog = $wpdb->prefix . 'sharity_ngo_catalog';
    $row = $wpdb->get_row($wpdb->prepare(
        "SELECT r.id AS request_id, r.state, EXISTS (
            SELECT 1 FROM {$table} h WHERE h.ngo_id = c.sharity_ngo_id
              AND h.subject_ref = %s AND h.state = 'revoked'
         ) AS revoked
         FROM {$catalog} c LEFT JOIN {$table} r ON r.ngo_id = c.sharity_ngo_id
           AND r.subject_ref = %s AND r.open_slot = 1 AND r.state IN ('pending', 'active')
         WHERE c.sharity_ngo_id = %d AND c.is_active = 1",
        $subject,
        $subject,
        $ngoId
    ), ARRAY_A);
    if ($wpdb->last_error !== '') {
        throw new RuntimeException('Unable to read pilot representation.');
    }
    return $row === null ? null : [
        'request_id' => $row['request_id'] === null ? null : (int) $row['request_id'],
        'state' => $row['state'] ?? 'none',
        'revoked' => (bool) $row['revoked'],
    ];
}

function sharity_ngo_admin_store_request(int $ngoId, string $subject, bool $pilot = false): ?array
{
    global $wpdb;
    $table = $wpdb->prefix . SHARITY_NGO_ADMIN_REPRESENTATION_TABLE;
    $catalog = $wpdb->prefix . 'sharity_ngo_catalog';

    // Check revocation in the same statement as the insert. The legacy path permits reapplication.
    $history = $pilot
        ? "LEFT JOIN {$table} h ON h.ngo_id = c.sharity_ngo_id AND h.subject_ref = %s AND h.state = 'revoked'"
        : '';
    $condition = $pilot ? 'AND h.id IS NULL' : '';
    $parameters = $pilot ? [$subject, $subject, $ngoId] : [$subject, $ngoId];
    $written = $wpdb->query($wpdb->prepare(
        "INSERT INTO {$table} (ngo_id, subject_ref, state, open_slot, requested_at)
         SELECT c.sharity_ngo_id, %s, 'pending', 1, UTC_TIMESTAMP()
         FROM {$catalog} c {$history}
         WHERE c.sharity_ngo_id = %d AND c.is_active = 1 {$condition}
         ON DUPLICATE KEY UPDATE id = {$table}.id",
        ...$parameters
    ));
    if ($written === false || $wpdb->last_error !== '') {
        throw new RuntimeException('Unable to record representation request.');
    }
    return sharity_ngo_admin_store_open($ngoId, $subject);
}

function sharity_ngo_admin_store_decide(int $id, int $ngoId, int $operatorId, string $action): bool
{
    global $wpdb;
    $table = $wpdb->prefix . SHARITY_NGO_ADMIN_REPRESENTATION_TABLE;
    $catalog = $wpdb->prefix . 'sharity_ngo_catalog';

    if ($action === 'approve') {
        $sql = "UPDATE {$table} r JOIN {$catalog} c ON c.sharity_ngo_id = r.ngo_id
                SET r.state = 'active', r.approved_by = %d, r.approved_at = UTC_TIMESTAMP()
                WHERE r.id = %d AND r.ngo_id = %d AND r.open_slot = 1
                  AND r.state = 'pending' AND c.is_active = 1";
    } elseif ($action === 'revoke') {
        $sql = "UPDATE {$table}
                SET state = 'revoked', open_slot = NULL, revoked_by = %d, revoked_at = UTC_TIMESTAMP()
                WHERE id = %d AND ngo_id = %d AND open_slot = 1 AND state IN ('pending', 'active')";
    } else {
        return false;
    }

    $changed = $wpdb->query($wpdb->prepare($sql, $operatorId, $id, $ngoId));
    if ($changed === false || $wpdb->last_error !== '') {
        throw new RuntimeException('Unable to apply representation decision.');
    }
    return $changed === 1;
}
