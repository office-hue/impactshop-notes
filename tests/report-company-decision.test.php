<?php
declare(strict_types=1);

// The production SQL helpers are replaced by an in-memory transactional adapter.
// This executes the actual isolated writer and verifies PHP behavior and rollback.
class ReportDecisionTestConnection extends mysqli
{
    public PDO $sqlite;

    public function __construct()
    {
        $this->sqlite = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $this->sqlite->sqliteCreateFunction('UTC_TIMESTAMP', static fn(): string => $GLOBALS['reportDecisionTime'], 0);
        $this->sqlite->exec("
            CREATE TABLE test_sharity_ngo_report_company_grants (
                grant_revision INTEGER PRIMARY KEY AUTOINCREMENT, previous_revision INTEGER NOT NULL,
                subject_ref TEXT NOT NULL, owner_grant_hash TEXT NOT NULL, company_id TEXT NOT NULL,
                report_year INTEGER NOT NULL, ngo_ids TEXT NOT NULL, expires_at TEXT, revoked INTEGER NOT NULL,
                created_at TEXT NOT NULL, UNIQUE(subject_ref, report_year, previous_revision)
            );
            CREATE TABLE test_sharity_ngo_report_company_decisions (
                decision_id TEXT PRIMARY KEY NOT NULL, decision_digest TEXT NOT NULL, grant_revision INTEGER NOT NULL UNIQUE,
                action TEXT NOT NULL, decided_at TEXT NOT NULL, applied_at TEXT NOT NULL
            );
            CREATE TABLE delivery (
                subject_ref TEXT NOT NULL, report_year INTEGER NOT NULL,
                grant_revision INTEGER NOT NULL, state TEXT NOT NULL
            );
        ");
    }
}

define('DB_NAME', 'test_sharity_ngo_report_decision');
define('SHARITY_NGO_REPORT_W3_SYNTHETIC', true);
define('SHARITY_NGO_REPORT_W3_AUTHORITY_SYNTHETIC', true);

$wpdb = (object) ['prefix' => 'test_'];
$reportDecisionTime = '2026-12-22 12:00:00';
$reportDecisionEnvironment = 'production';
$reportDecisionChecks = 0;
$reportDecisionSqlReads = 0;

function wp_get_environment_type(): string { return $GLOBALS['reportDecisionEnvironment']; }
function add_action(string $name, callable $callback): void {}
function sharity_ngo_report_stage_database(string $database): bool { return $database === DB_NAME; }
function sharity_ngo_admin_advice_db(): mysqli
{
    return $GLOBALS['wpdb']->dbh ??= new ReportDecisionTestConnection();
}
function sharity_ngo_report_require_stage_database(mysqli $db, string $database): void
{
    if ($database !== DB_NAME || $db !== $GLOBALS['wpdb']->dbh) {
        throw new RuntimeException('Unexpected fixture connection.');
    }
}
function sharity_ngo_admin_advice_check_engines(mysqli $db, array $tables): void
{
    sharity_ngo_report_require_stage_database($db, DB_NAME);
}
function report_decision_sql(mysqli $db, string $sql, array $parameters): PDOStatement
{
    $statement = $db->sqlite->prepare(str_replace(' FOR UPDATE', '', $sql));
    foreach ($parameters as $key => $value) {
        $statement->bindValue($key + 1, $value, is_int($value) ? PDO::PARAM_INT : ($value === null ? PDO::PARAM_NULL : PDO::PARAM_STR));
    }
    $statement->execute();
    return $statement;
}
function sharity_ngo_admin_advice_rows(mysqli $db, string $sql, array $parameters = []): array
{
    $GLOBALS['reportDecisionSqlReads']++;
    return report_decision_sql($db, $sql, $parameters)->fetchAll(PDO::FETCH_ASSOC);
}
function sharity_ngo_admin_advice_query(mysqli $db, string $sql, array $parameters = []): object
{
    return (object) [
        'affected_rows' => report_decision_sql($db, $sql, $parameters)->rowCount(),
        'insert_id' => (int) $db->sqlite->lastInsertId(),
    ];
}
function sharity_ngo_admin_advice_transaction(mysqli $db, callable $operation): mixed
{
    // PDO rejects nested transactions, so the test also verifies who owns commit.
    $db->sqlite->beginTransaction();
    try {
        $result = $operation($db);
        $db->sqlite->commit();
        return $result;
    } catch (Throwable $failure) {
        $db->sqlite->rollBack();
        throw $failure;
    }
}
require __DIR__ . '/../wp-content/mu-plugins/sharity-ngo-admin/report-company-fixture.php';
require __DIR__ . '/../wp-content/mu-plugins/sharity-ngo-admin/report-company-authority.php';

function report_decision_check(bool $ok, string $label): void
{
    if (!$ok) throw new RuntimeException($label);
    $GLOBALS['reportDecisionChecks']++;
}
function report_decision_rejected(callable $run, string $expected, string $label): void
{
    try {
        $run();
    } catch (Throwable $error) {
        report_decision_check($error instanceof $expected, $label . ' (unexpected ' . $error::class . ')');
        return;
    }
    throw new RuntimeException($label . ' was accepted.');
}

$issueId = '842e6e75-11c3-4844-9a7a-89d25c950001';
$revokeId = '842e6e75-11c3-4844-9a7a-89d25c950002';
$lateId = '842e6e75-11c3-4844-9a7a-89d25c950003';
$failedId = '842e6e75-11c3-4844-9a7a-89d25c950004';
$ownerA = ['subject_ref' => 'hmac-sha256:' . str_repeat('a', 64), 'owner_grant_hash' => str_repeat('b', 64)];
$ownerB = ['subject_ref' => 'hmac-sha256:' . str_repeat('c', 64), 'owner_grant_hash' => str_repeat('d', 64)];
$issue = $ownerA + [
    'decision_id' => $issueId, 'target_database' => DB_NAME, 'action' => 'issue',
    'decided_at' => '2026-12-22 11:58:00', 'apply_until' => '2026-12-22 12:10:00',
    'report_year' => 2026, 'company_id' => str_repeat('e', 32), 'expected_revision' => 0,
    'ngo_ids' => ['9', '42'], 'expires_at' => '2027-01-01 00:00:00',
];
$apply = static fn(string $id, array $record): int =>
    sharity_ngo_report_company_apply_decision($id, static fn(string $requested): ?array =>
        $requested === $id ? $record : null);

report_decision_rejected(fn() => sharity_ngo_report_company_apply_decision($issueId, static function (): never {
    throw new LogicException('Disabled transport must not be invoked.');
}), RuntimeException::class, 'Writer remains off on production');
report_decision_check(!isset($wpdb->dbh), 'Disabled operation does not open DB');
$reportDecisionEnvironment = 'staging';
report_decision_rejected(fn() => sharity_ngo_report_company_apply_decision($issueId, static fn() => null),
    DomainException::class, 'Resolver denies an unverified decision');
foreach ([
    ['target_database' => 'another_synthetic_target'],
    ['decision_id' => $lateId],
    ['unexpected' => 'discarded_field'],
    ['expected_revision' => '0'],
    ['decided_at' => '2026-02-31 00:00:00'],
    ['action' => 'revoke', 'expires_at' => null],
    ['owner_grant_hash' => 'unsupported'],
    ['ngo_ids' => ['42', '42']],
] as $change) {
    report_decision_rejected(fn() => $apply($issueId, $change + $issue), InvalidArgumentException::class, 'Altered envelope');
}
report_decision_check(!isset($wpdb->dbh), 'Malformed operations do not open DB');

$revision = $apply($issueId, $issue);
$db = sharity_ngo_admin_advice_db();
$grants = sharity_ngo_report_company_grants_table();
$decisions = sharity_ngo_report_company_decisions_table();
$count = static fn(string $table): int => (int) $db->sqlite->query("SELECT COUNT(*) FROM {$table}")->fetchColumn();
report_decision_check($revision === 1 && $count($grants) === 1 && $count($decisions) === 1, 'Issue and journal commit together');
$scope = sharity_ngo_report_company_scope($db, $ownerA, 2026);
report_decision_check($scope['grant_revision'] === $revision && $scope['ngo_ids'] === ['42', '9'], 'A sees the canonical scope');
report_decision_check(sharity_ngo_report_company_scope($db, $ownerB, 2026) === null, 'B cannot see A');
report_decision_check(sharity_ngo_report_company_scope($db, ['owner_grant_hash' => $ownerB['owner_grant_hash']] + $ownerA, 2026) === null, 'Wrong owner grant is denied');
report_decision_check($apply($issueId, ['ngo_ids' => ['42', '9']] + $issue) === $revision
    && $count($grants) === 1 && $count($decisions) === 1, 'Same normalized decision replays without a write');
foreach ([
    ['company_id' => str_repeat('f', 32)],
    ['owner_grant_hash' => $ownerB['owner_grant_hash']],
    ['subject_ref' => $ownerB['subject_ref']],
    ['report_year' => 2027],
    ['ngo_ids' => ['42']],
    ['expires_at' => '2027-02-01 00:00:00'],
    ['apply_until' => '2026-12-22 12:11:00'],
] as $change) {
    report_decision_rejected(fn() => $apply($issueId, $change + $issue), DomainException::class, 'Decision ID binds the full payload');
}
report_decision_rejected(fn() => $apply($lateId, ['decision_id' => $lateId] + $issue),
    DomainException::class, 'A different decision with the old predecessor cannot write');
foreach ([
    ['apply_until' => $reportDecisionTime],
    ['decided_at' => '2026-12-22 12:01:00'],
    ['expires_at' => $reportDecisionTime],
] as $change) {
    report_decision_rejected(fn() => $apply($lateId, ['decision_id' => $lateId, 'expected_revision' => $revision] + $change + $issue),
        DomainException::class, 'The half-open approval and expiry windows are enforced');
}
sharity_ngo_admin_advice_query($db, "INSERT INTO delivery VALUES (?, ?, ?, 'pending')", [$ownerA['subject_ref'], 2026, $revision]);
$revoke = ['action' => 'revoke', 'expected_revision' => $revision, 'ngo_ids' => [], 'expires_at' => null] + $issue;
$db->sqlite->exec("CREATE TRIGGER reject_test_audit BEFORE INSERT ON {$decisions}
    WHEN NEW.decision_id = '{$failedId}' BEGIN SELECT RAISE(ABORT, 'fixture rollback'); END");
report_decision_rejected(fn() => $apply($failedId, ['decision_id' => $failedId] + $revoke), PDOException::class, 'Injected audit failure rolls back the SQL transaction');
report_decision_check($count($grants) === 1 && $count($decisions) === 1
    && $db->sqlite->query('SELECT state FROM delivery')->fetchColumn() === 'pending'
    && sharity_ngo_report_company_scope($db, $ownerA, 2026)['grant_revision'] === $revision,
    'Audit failure restores grant and leaves pending delivery untouched');

$revoked = $apply($revokeId, ['decision_id' => $revokeId] + $revoke);
report_decision_check($revoked > $revision && $count($grants) === 2 && $count($decisions) === 2
    && $db->sqlite->query('SELECT state FROM delivery')->fetchColumn() === 'pending',
    'Revoke atomically appends its tombstone without changing pending delivery');
report_decision_check(sharity_ngo_report_company_scope($db, $ownerA, 2026) === null
    && sharity_ngo_report_company_scope($db, $ownerB, 2026) === null, 'Tombstone denies both scopes');
$reportDecisionTime = '2026-12-22 13:01:00';
report_decision_check($apply($issueId, $issue) === $revision && $apply($revokeId, ['decision_id' => $revokeId] + $revoke) === $revoked
    && $count($grants) === 2 && $count($decisions) === 2 && sharity_ngo_report_company_scope($db, $ownerA, 2026) === null,
    'Historical replay after expiry and revocation cannot reopen scope');
report_decision_check(sharity_ngo_report_company_change($ownerB, 2026, $issue['company_id'], 0, ['7'], $issue['expires_at']) > $revoked
    && $count($decisions) === 2, 'Legacy isolated writer stays compatible without minting approvals');

echo "Company decision writer: {$reportDecisionChecks} local checks OK (SQLite adapter).\n";
