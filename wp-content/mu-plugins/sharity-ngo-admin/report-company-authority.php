<?php

function sharity_ngo_report_company_authority_enabled(): bool
{
    return defined('SHARITY_NGO_REPORT_W3_AUTHORITY_SYNTHETIC')
        && SHARITY_NGO_REPORT_W3_AUTHORITY_SYNTHETIC === true
        && sharity_ngo_report_w3_enabled()
        && preg_match('/\Atest_sharity_ngo_report(?:_[a-z0-9]+)*\z/', DB_NAME) === 1;
}

function sharity_ngo_report_company_grants_table(): string
{
    global $wpdb;
    return $wpdb->prefix . 'sharity_ngo_report_company_grants';
}

function sharity_ngo_report_company_decisions_table(): string
{
    global $wpdb;
    return $wpdb->prefix . 'sharity_ngo_report_company_decisions';
}

function sharity_ngo_report_company_grants_schema(string $database): void
{
    if (!sharity_ngo_report_company_authority_enabled() || $database !== DB_NAME) {
        throw new RuntimeException('Synthetic company designation storage is disabled.');
    }
    $db = sharity_ngo_admin_advice_db();
    sharity_ngo_report_require_stage_database($db, $database);
    $table = sharity_ngo_report_company_grants_table();
    if (!$db->query("CREATE TABLE IF NOT EXISTS {$table} (
        grant_revision bigint unsigned NOT NULL AUTO_INCREMENT,
        previous_revision bigint unsigned NOT NULL,
        subject_ref char(76) NOT NULL,
        owner_grant_hash char(64) NOT NULL,
        company_id char(32) NOT NULL,
        report_year smallint unsigned NOT NULL,
        ngo_ids json NOT NULL,
        expires_at datetime NULL,
        revoked tinyint unsigned NOT NULL,
        created_at datetime NOT NULL,
        PRIMARY KEY (grant_revision),
        UNIQUE KEY predecessor (subject_ref, report_year, previous_revision),
        KEY current_designation (subject_ref, report_year, grant_revision)
    ) ENGINE=InnoDB DEFAULT CHARSET=ascii COLLATE=ascii_bin")) {
        throw new RuntimeException('Synthetic company designation schema unavailable.');
    }
    $decisions = sharity_ngo_report_company_decisions_table();
    if (!$db->query("CREATE TABLE IF NOT EXISTS {$decisions} (
        decision_id char(36) NOT NULL,
        decision_digest char(64) NOT NULL,
        grant_revision bigint unsigned NOT NULL,
        action enum('issue','revoke') NOT NULL,
        decided_at datetime NOT NULL,
        applied_at datetime NOT NULL,
        PRIMARY KEY (decision_id),
        UNIQUE KEY revision_decision (grant_revision)
    ) ENGINE=InnoDB DEFAULT CHARSET=ascii COLLATE=ascii_bin")) {
        throw new RuntimeException('Synthetic company decision schema unavailable.');
    }
    sharity_ngo_admin_advice_check_engines($db, [$table, $decisions]);
    $indexes = sharity_ngo_admin_advice_rows($db, "SHOW INDEX FROM {$table} WHERE Key_name IN ('PRIMARY', 'predecessor')");
    $unique = [];
    foreach ($indexes as $index) {
        if ((int) $index['Non_unique'] !== 0 || $index['Sub_part'] !== null) {
            throw new RuntimeException('Invalid synthetic company designation key.');
        }
        $unique[$index['Key_name']][(int) $index['Seq_in_index']] = $index['Column_name'];
    }
    foreach ($unique as &$columns) {
        ksort($columns);
        $columns = array_values($columns);
    }
    unset($columns);
    if (($unique['PRIMARY'] ?? null) !== ['grant_revision']
        || ($unique['predecessor'] ?? null) !== ['subject_ref', 'report_year', 'previous_revision']) {
        throw new RuntimeException('Synthetic company designation key unavailable.');
    }
    $decisionIndexes = sharity_ngo_admin_advice_rows($db,
        "SHOW INDEX FROM {$decisions} WHERE Key_name IN ('PRIMARY', 'revision_decision')");
    $decisionKeys = [];
    foreach ($decisionIndexes as $index) {
        if ((int) $index['Non_unique'] !== 0 || (int) $index['Seq_in_index'] !== 1 || $index['Sub_part'] !== null) {
            throw new RuntimeException('Invalid synthetic company decision key.');
        }
        $decisionKeys[$index['Key_name']] = $index['Column_name'];
    }
    if (($decisionKeys['PRIMARY'] ?? null) !== 'decision_id'
        || ($decisionKeys['revision_decision'] ?? null) !== 'grant_revision') {
        throw new RuntimeException('Synthetic company decision key unavailable.');
    }
}

// Transaction callers read the latest row before matching any owner, status or company attribute.
function sharity_ngo_report_company_latest(mysqli $db, string $subject, int $year): ?array
{
    $table = sharity_ngo_report_company_grants_table();
    $rows = sharity_ngo_admin_advice_rows($db, "SELECT *, (revoked = 0 AND expires_at > UTC_TIMESTAMP()) AS is_current
        FROM {$table} WHERE subject_ref = ? AND report_year = ? ORDER BY grant_revision DESC LIMIT 1 FOR UPDATE",
        [$subject, $year]);
    return $rows[0] ?? null;
}

function sharity_ngo_report_company_scope(mysqli $db, array $session, int $year): ?array
{
    $row = sharity_ngo_report_company_latest($db, $session['subject_ref'], $year);
    if ($row === null || (int) $row['is_current'] !== 1 || $row['owner_grant_hash'] !== $session['owner_grant_hash']) {
        return null;
    }
    return sharity_ngo_report_w3_scope([[
        'subject_ref' => $row['subject_ref'], 'owner_grant_hash' => $row['owner_grant_hash'], 'year' => (int) $row['report_year'],
        'company_id' => $row['company_id'], 'active' => true, 'grant_revision' => (int) $row['grant_revision'],
        'ngo_ids' => json_decode($row['ngo_ids'], true, 4, JSON_THROW_ON_ERROR),
    ]], $session, $year);
}

function sharity_ngo_report_company_utc_datetime(?string $value): bool
{
    $time = $value === null ? false : DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value, new DateTimeZone('UTC'));
    return $time !== false && $time->format('Y-m-d H:i:s') === $value;
}

function sharity_ngo_report_company_change_input(
    array $session, int $year, string $company, int $expected, array $ngoIds, ?string $expiresAt
): array {
    $subject = $session['subject_ref'] ?? '';
    $grant = $session['owner_grant_hash'] ?? '';
    $revoking = $expiresAt === null;
    if (!sharity_ngo_report_company_authority_enabled() || $expected < 0 || $expected >= 9007199254740991
        || $year < 1000 || $year > 9999 || !is_string($subject) || !is_string($grant)
        || preg_match('/\Ahmac-sha256:[a-f0-9]{64}\z/', $subject) !== 1
        || preg_match('/\A[a-f0-9]{64}\z/', $grant) !== 1 || preg_match('/\A[a-f0-9]{32}\z/', $company) !== 1
        || !array_is_list($ngoIds) || count($ngoIds) > 250
        || ($revoking ? $ngoIds !== [] : !sharity_ngo_report_company_utc_datetime($expiresAt))
        || array_filter($ngoIds, static fn($id) => !is_string($id) || !preg_match('/\A[1-9][0-9]{0,19}\z/', $id))
        || count(array_unique($ngoIds, SORT_STRING)) !== count($ngoIds)) {
        throw new InvalidArgumentException('Invalid synthetic company designation.');
    }
    sort($ngoIds, SORT_STRING);
    return [
        'subject_ref' => $subject, 'owner_grant_hash' => $grant, 'report_year' => $year,
        'company_id' => $company, 'expected_revision' => $expected, 'ngo_ids' => $ngoIds, 'expires_at' => $expiresAt,
    ];
}

/** The caller owns the transaction and has locked the latest row. */
function sharity_ngo_report_company_insert(mysqli $db, array $change, ?array $current): int
{
    $subject = $change['subject_ref'];
    $grant = $change['owner_grant_hash'];
    $year = $change['report_year'];
    $company = $change['company_id'];
    $expected = $change['expected_revision'];
    $expiresAt = $change['expires_at'];
    $revoking = $expiresAt === null;
    if ((int) ($current['grant_revision'] ?? 0) !== $expected
        || ($revoking && ($current === null || (int) $current['revoked'] !== 0
            || $current['company_id'] !== $company || $current['owner_grant_hash'] !== $grant))) {
        throw new DomainException('Synthetic company designation has changed.');
    }

    $table = sharity_ngo_report_company_grants_table();
    $encoded = json_encode($change['ngo_ids'], JSON_THROW_ON_ERROR);
    $write = sharity_ngo_admin_advice_query($db, "INSERT INTO {$table}
        (previous_revision, subject_ref, owner_grant_hash, company_id, report_year, ngo_ids, expires_at, revoked, created_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())",
        [$expected, $subject, $grant, $company, $year, $encoded, $expiresAt, (int) $revoking]);
    $revision = (int) $write->insert_id;
    $row = sharity_ngo_report_company_latest($db, $subject, $year);
    if ($write->affected_rows !== 1 || $revision <= $expected || $revision > 9007199254740991 || $row === null
        || (int) $row['grant_revision'] !== $revision || (int) $row['previous_revision'] !== $expected
        || $row['owner_grant_hash'] !== $grant || $row['company_id'] !== $company
        || (int) $row['revoked'] !== (int) $revoking || $row['expires_at'] !== $expiresAt
        || json_encode(json_decode($row['ngo_ids'], true, 4, JSON_THROW_ON_ERROR), JSON_THROW_ON_ERROR) !== $encoded) {
        throw new RuntimeException('Synthetic company designation write could not be verified.');
    }
    return $revision;
}

// Legacy isolated fixture setup. No REST or scheduler binding.
function sharity_ngo_report_company_change(
    array $session, int $year, string $company, int $expected, array $ngoIds, ?string $expiresAt
): int {
    $change = sharity_ngo_report_company_change_input($session, $year, $company, $expected, $ngoIds, $expiresAt);
    $db = sharity_ngo_admin_advice_db();
    sharity_ngo_report_require_stage_database($db, DB_NAME);
    sharity_ngo_admin_advice_check_engines($db, [sharity_ngo_report_company_grants_table()]);

    return sharity_ngo_admin_advice_transaction($db, static function (mysqli $db) use ($change): int {
        $current = sharity_ngo_report_company_latest($db, $change['subject_ref'], $change['report_year']);
        return sharity_ngo_report_company_insert($db, $change, $current);
    });
}

/**
 * The isolated server harness supplies a trusted resolver, never request JSON.
 * Its only non-null result is a verified approval for this exact decision ID.
 */
function sharity_ngo_report_company_apply_decision(string $decisionId, callable $verifiedDecision): int
{
    if (!sharity_ngo_report_company_authority_enabled()) {
        throw new RuntimeException('Synthetic company decision storage is disabled.');
    }
    if (preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/', $decisionId) !== 1) {
        throw new InvalidArgumentException('Invalid synthetic company decision ID.');
    }
    $decision = $verifiedDecision($decisionId);
    if ($decision === null) {
        throw new DomainException('Synthetic company decision has not been verified.');
    }
    $fields = ['decision_id', 'target_database', 'action', 'decided_at', 'apply_until', 'subject_ref', 'owner_grant_hash',
        'report_year', 'company_id', 'expected_revision', 'ngo_ids', 'expires_at'];
    if (!is_array($decision) || count($decision) !== count($fields) || array_diff($fields, array_keys($decision))
        || $decision['decision_id'] !== $decisionId || $decision['target_database'] !== DB_NAME
        || !in_array($decision['action'], ['issue', 'revoke'], true)
        || !is_string($decision['decided_at']) || !sharity_ngo_report_company_utc_datetime($decision['decided_at'])
        || !is_string($decision['apply_until']) || !sharity_ngo_report_company_utc_datetime($decision['apply_until'])
        || $decision['apply_until'] <= $decision['decided_at']
        || !is_int($decision['report_year']) || !is_int($decision['expected_revision'])
        || !is_string($decision['company_id']) || !is_array($decision['ngo_ids'])
        || ($decision['action'] === 'issue'
            ? !is_string($decision['expires_at']) || $decision['ngo_ids'] === []
            : $decision['expires_at'] !== null)) {
        throw new InvalidArgumentException('Invalid synthetic company decision.');
    }

    $change = sharity_ngo_report_company_change_input($decision, $decision['report_year'], $decision['company_id'],
        $decision['expected_revision'], $decision['ngo_ids'], $decision['expires_at']);
    $digest = hash('sha256', json_encode(['schema' => 1, 'decision_id' => $decisionId, 'target_database' => DB_NAME,
        'action' => $decision['action'],
        'decided_at' => $decision['decided_at'], 'apply_until' => $decision['apply_until']] + $change, JSON_THROW_ON_ERROR));
    $db = sharity_ngo_admin_advice_db();
    sharity_ngo_report_require_stage_database($db, DB_NAME);
    $table = sharity_ngo_report_company_decisions_table();
    sharity_ngo_admin_advice_check_engines($db, [sharity_ngo_report_company_grants_table(), $table]);

    return sharity_ngo_admin_advice_transaction($db, static function (mysqli $db) use (
        $decisionId, $decision, $change, $digest, $table
    ): int {
        $current = sharity_ngo_report_company_latest($db, $change['subject_ref'], $change['report_year']);
        $lookup = "SELECT decision_digest, grant_revision FROM {$table} WHERE decision_id = ? FOR UPDATE";
        $receipt = sharity_ngo_admin_advice_rows($db, $lookup, [$decisionId])[0] ?? null;
        if ($receipt !== null) {
            if (!hash_equals($digest, (string) $receipt['decision_digest'])) {
                throw new DomainException('Synthetic company decision ID is already bound.');
            }
            $revision = (int) $receipt['grant_revision'];
            if ($revision <= $change['expected_revision'] || $revision > 9007199254740991) {
                throw new RuntimeException('Synthetic company decision receipt is invalid.');
            }
            return $revision;
        }
        $now = sharity_ngo_admin_advice_rows($db, 'SELECT UTC_TIMESTAMP() AS current_utc')[0]['current_utc'] ?? null;
        if (!is_string($now) || !sharity_ngo_report_company_utc_datetime($now)) {
            throw new RuntimeException('Synthetic company decision clock is unavailable.');
        }
        if ($now < $decision['decided_at'] || $now >= $decision['apply_until']
            || ($change['expires_at'] !== null && $now >= $change['expires_at'])) {
            throw new DomainException('Synthetic company decision is outside its application window.');
        }

        $revision = sharity_ngo_report_company_insert($db, $change, $current);
        $write = sharity_ngo_admin_advice_query($db, "INSERT INTO {$table}
            (decision_id, decision_digest, grant_revision, action, decided_at, applied_at)
            VALUES (?, ?, ?, ?, ?, UTC_TIMESTAMP())",
            [$decisionId, $digest, $revision, $decision['action'], $decision['decided_at']]);
        $receipt = sharity_ngo_admin_advice_rows($db, $lookup, [$decisionId])[0] ?? null;
        if ($write->affected_rows !== 1 || $receipt === null || (int) $receipt['grant_revision'] !== $revision
            || !hash_equals($digest, (string) $receipt['decision_digest'])) {
            throw new RuntimeException('Synthetic company decision write could not be verified.');
        }
        return $revision;
    });
}
