<?php
/** Explicit local-only SQL integration: actual wpdb/managers, synthetic rows only.
 * IMPACTSHOP_MYSQL_CONFIG points at the private configuration of the disposable container.
 * IMPACTSHOP_WPDB_FILE points at the read-only, hash-verified wpdb source from the target.
 * No production clock, profile, hook registration or credentials are changed.
 */
declare(strict_types=1);

$configFile = getenv('IMPACTSHOP_MYSQL_CONFIG') ?: '';
$wpdbFile = getenv('IMPACTSHOP_WPDB_FILE') ?: '';
$bindingOnly = in_array('--binding-only', $argv ?? [], true);
$dognetOnly = in_array('--dognet-lifecycle-only', $argv ?? [], true);
if ($bindingOnly && $dognetOnly) {
    throw new RuntimeException('Choose one focused fixture');
}
if (getenv('IMPACTSHOP_MYSQL_SANDBOX_CONFIRM') !== 'LOCAL_IMPACTSHOP_ONLY'
    || !is_file($configFile) || is_link($configFile) || (fileperms($configFile) & 0777) !== 0600) {
    throw new RuntimeException('Explicit private local sandbox configuration required');
}
$cfg = json_decode(file_get_contents($configFile), true, 16, JSON_THROW_ON_ERROR);
if (($cfg['database'] ?? '') !== 'impactshop_sandbox' || ($cfg['user'] ?? '') !== 'impactshop_test'
    || !is_file($wpdbFile) || is_link($wpdbFile)
    || hash_file('sha256', $wpdbFile) !== ($cfg['wpdbSha256'] ?? '')) {
    throw new RuntimeException('Refusing nonlocal or unverified database input');
}
$fixtureSocket = null;
if ($dognetOnly && array_key_exists('socket', $cfg)) {
    $providedSocket = $cfg['socket'];
    $socket = is_string($providedSocket) && str_starts_with($providedSocket, '/') ? realpath($providedSocket) : false;
    $directory = $socket === false ? '' : dirname($socket);
    if (($cfg['host'] ?? '') !== 'localhost' || isset($cfg['port']) || $socket === false
        || is_link($providedSocket) || filetype($socket) !== 'socket'
        || !preg_match('~^/(?:private/)?(?:tmp|var/folders)/.+$~D', $directory)
        || (fileperms($directory) & 0777) !== 0700
        || fileowner($directory) !== fileowner($configFile) || fileowner($socket) !== fileowner($directory)) {
        throw new RuntimeException('Refusing socket outside a private disposable directory');
    }
    $fixtureSocket = $socket;
    $dbHost = 'localhost:' . $socket;
} else {
    if (($cfg['host'] ?? '') !== '127.0.0.1' || !is_int($cfg['port'] ?? null)
        || $cfg['port'] < 1024 || $cfg['port'] > 65535) {
        throw new RuntimeException('Refusing nonlocal or unverified database input');
    }
    $dbHost = '127.0.0.1:' . $cfg['port'];
}
define('ABSPATH', __DIR__ . '/');
define('WP_CONTENT_DIR', __DIR__ . '/fixtures/no-wordpress-dropin');
define('WP_DEBUG', false);
define('WP_DEBUG_DISPLAY', false);
define('DB_CHARSET', 'utf8mb4');
define('DB_COLLATE', '');
$filters = []; $actions = []; $fault = null; $checks = 0;
function check(bool $ok, string $message): void {
    global $checks; $checks++;
    if (!$ok) { throw new RuntimeException('FAIL: ' . $message); }
}
function add_filter($name, $callback, $priority = 10, ...$rest): void { $GLOBALS['filters'][$name][$priority][] = $callback; }
function has_filter($name, $callback) {
    foreach ($GLOBALS['filters'][$name] ?? [] as $priority => $callbacks) {
        if (in_array($callback, $callbacks, true)) { return $priority; }
    }
    return false;
}
function add_action(...$args): void {}
function did_action($name): int { return $name === 'template_redirect' ? 1 : 0; }
function apply_filters($name, $value, ...$rest) {
    foreach ($GLOBALS['filters'][$name] ?? [] as $callbacks) {
        foreach ($callbacks as $cb) { $value = $cb($value, ...$rest); }
    }
    if ($name === 'query' && is_callable($GLOBALS['fault'])) { $value = ($GLOBALS['fault'])($value); }
    return $value;
}
function wp_json_encode($value, $flags = 0) { return json_encode($value, $flags); }
function sanitize_text_field($value) { return strip_tags($value); }
function wp_strip_all_tags($value) { return strip_tags($value); }
function current_time($format) { return $format === 'timestamp' ? time() : gmdate($format === 'mysql' ? 'Y-m-d H:i:s' : $format); }
function wp_load_translations_early(): void {}
function __($text) { return $text; }
function _doing_it_wrong($function, $message, $version): void { throw new RuntimeException($function . ': ' . strip_tags($message)); }
function wp_debug_backtrace_summary(...$args) { return 'isolated-local-impactshop-test'; }
function mbstring_binary_safe_encoding(): void {}
function reset_mbstring_encoding(): void {}
function is_wp_error($value): bool { return $value instanceof WP_Error; }
function absint($value): int { return abs((int) $value); }
function is_multisite(): bool { return false; }
function do_action($name, ...$args): void {
    global $wpdb, $actions;
    $row = mysqli_fetch_row(mysqli_query($wpdb->dbh, 'SELECT @@in_transaction'));
    check($row[0] === '0', 'reward action is outside the transaction');
    $actions[] = $name;
}
require $wpdbFile;
require __DIR__ . '/../wp-content/mu-plugins/sharity-level-manager.php';
require __DIR__ . '/../wp-content/mu-plugins/sharity-points-manager.php';
require __DIR__ . '/../wp-content/mu-plugins/sharity-points-impactshop-manager.php';
function connection(): wpdb {
    global $cfg, $dbHost, $fixtureSocket;
    $db = new wpdb($cfg['user'], $cfg['password'], $cfg['database'], $dbHost);
    $db->suppress_errors(true); $db->set_prefix('impactshop_test_');
    if (!$db->ready) { throw new RuntimeException('Local database unavailable'); }
    if ($fixtureSocket !== null) {
        $identity = $db->get_row('SELECT @@socket AS socket, @@skip_networking AS fixture_skip_networking, DATABASE() AS db', ARRAY_A);
        if (!is_array($identity) || (string) $identity['fixture_skip_networking'] !== '1' || $identity['db'] !== $cfg['database']
            || realpath($identity['socket']) !== $fixtureSocket) {
            $db->close();
            throw new RuntimeException('Unexpected server on disposable socket');
        }
    }
    return $db;
}
function sql(wpdb $db, string $query) {
    $answer = $db->query($query);
    if ($answer === false || $db->last_error !== '') { throw new RuntimeException('Sandbox SQL failed: ' . $db->last_error); }
    return $answer;
}
$options = ['sharity_points_impactshop_schema' => '2026-10-29-simple1',
    'sharity_points_legacy_consumer_enabled' => '0', 'sharity_points_impactshop_producer_enabled' => '1',
    'sharity_points_impactshop_consumer_enabled' => '1', 'sharity_points_impactshop_cutover_utc' => '2026-10-29 00:00:00',
    'sharity_points_impactshop_lanes' => ['impactshop:partner:test']];
function get_option($key, $default = false) { return $GLOBALS['options'][$key] ?? $default; }
function update_option($key, $value, $autoload = false) { $GLOBALS['options'][$key] = $value; return true; }
function add_option($key, $value, ...$args) { if (isset($GLOBALS['options'][$key])) return false; $GLOBALS['options'][$key]=$value; return true; }
function delete_option($key) { unset($GLOBALS['options'][$key]); return true; }
function wp_salt($scheme) { return str_repeat('s', 64); }
function impactshop_sharity_affiliate_subject_ref($pseudo) { return 'hmac-sha256:' . hash_hmac('sha256', 'impactshop-subject-v1' . "\0" . strtoupper($pseudo), wp_salt('auth')); }
require __DIR__ . '/../wp-content/mu-plugins/sharity-points-money.php';
require __DIR__ . '/../wp-content/mu-plugins/sharity-points-impactshop-attribution.php';
require __DIR__ . '/../wp-content/mu-plugins/sharity-points-ledger-sync.php';
require __DIR__ . '/../wp-content/mu-plugins/sharity-decay-manager.php';
require __DIR__ . '/../wp-content/mu-plugins/sharity-vacation-manager.php';
require __DIR__ . '/../wp-content/mu-plugins/sharity-points-cron.php';
$wpdb = connection();
$source = file_get_contents(__DIR__ . '/../wp-content/mu-plugins/sharity-points.php');
eval(substr($source, strpos($source, 'function sharity_points_migrate_impactshop(')));
$existing = $wpdb->get_col('SHOW TABLES');
if ($dognetOnly && ($wpdb->last_error !== '' || $existing !== [])) {
    throw new RuntimeException('Focused fixture requires a fresh empty database');
}
$owned=['user_points','point_transactions','level_history','decay_logs','user_referrals','impactshop_point_settlements','impactshop_point_changes','impactshop_affiliate_intents','impact_partner_tx','impact_partner_config'];
check(array_diff($existing,array_map(fn($t)=>'impactshop_test_'.$t,$owned))===[], 'own database contains no foreign tables');
foreach($owned as $t){sql($wpdb,'DROP TABLE IF EXISTS impactshop_test_'.$t);}
foreach (['user_points','point_transactions','level_history','decay_logs','user_referrals'] as $table) {
    check(preg_match('/\$tables\[\] = "(CREATE TABLE \{\$wpdb->prefix\}' . $table . '.*?) \{\$charset\};";/s', $source, $m) === 1, 'extract exact schema ' . $table);
    sql($wpdb, str_replace('{$wpdb->prefix}', 'impactshop_test_', $m[1]) . ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
}
check(sharity_points_migrate_impactshop(true)['success'], 'read-only preflight');
check(!isset($options['sharity_points_impactshop_migration_lock']), 'preflight does not acquire mutable migration lock');
if ($bindingOnly) {
    // Existing production-shaped tables, before the additive receipt column existed.
    foreach (sharity_points_impactshop_schema_sql($wpdb->get_charset_collate()) as $statement) {
        sql($wpdb, str_replace("            attribution_binding_json TEXT NULL,\n", '', $statement));
    }
    check($wpdb->get_row("SHOW COLUMNS FROM impactshop_test_impactshop_point_settlements LIKE 'attribution_binding_json'", ARRAY_A) === null,
        'legacy settlement table really lacks binding column');
    $bindingAlters = 0;
    $fault = static function ($query) use (&$bindingAlters) {
        if (str_contains($query, 'ALTER TABLE impactshop_test_impactshop_point_settlements ADD COLUMN attribution_binding_json')) { ++$bindingAlters; }
        return $query;
    };
}
check(sharity_points_migrate_impactshop()['success'], 'explicit additive migration');
check(sharity_points_migrate_impactshop()['success'], 'migration idempotent');
if ($bindingOnly) {
    $fault = null;
    $column = $wpdb->get_row("SHOW COLUMNS FROM impactshop_test_impactshop_point_settlements LIKE 'attribution_binding_json'", ARRAY_A);
    check($bindingAlters === 1 && strtolower($column['Type']) === 'text' && $column['Null'] === 'YES', 'one real ALTER, nullable TEXT verified after rerun');
    check(get_option('sharity_points_impactshop_binding_schema') === '1'
        && get_option('sharity_points_impactshop_schema') === '2026-10-29-simple1', 'separate points binding readiness, legacy marker preserved');
}
sql($wpdb, "CREATE TABLE impactshop_test_impactshop_affiliate_intents(provider_token_hash char(64) PRIMARY KEY, subject_ref varchar(80),provider_key varchar(16),partner_key varchar(128),status varchar(24),delete_after datetime,activation_id varchar(64),ngo_ref varchar(128),provider_program_ref varchar(160),source_placement varchar(64),redirected_at datetime) ENGINE=InnoDB");
$manager = new Sharity_Impactshop_Points_Manager();
$pseudo='abcdef123456';
check($manager && sharity_points_impactshop_bind_subject($pseudo)['success'], 'server subject bound');
$token='sat1_' . str_repeat('a',43);
$wpdb->insert('impactshop_test_impactshop_affiliate_intents', ['provider_token_hash'=>hash('sha256',$token), 'subject_ref'=>impactshop_sharity_affiliate_subject_ref($pseudo),'provider_key'=>'partner','partner_key'=>'test','status'=>'redirected','delete_after'=>gmdate('Y-m-d H:i:s',time()+3600)]);
function input(string $purchase, string $event, string $kind='award', string $amount='100'): array {
    global $token;
    return ['authority'=>true,'provider'=>'partner','namespace'=>'impactshop:partner:test','purchase_id'=>$purchase,'event_id'=>$event,'revision'=>'1','merchant'=>'test',
        'original_purchase_at'=>'2026-10-29T10:00:00Z','kind'=>$kind,'donation_amount_huf'=>$amount,'authority_ref'=>'signed-contract-v1','provider_token'=>$token];
}
function captured(array $event): int {
    $r=sharity_points_impactshop_capture($event);check($r['success'],'capture');return $r['event_id'];
}
function total(): int { global $wpdb; return (int)$wpdb->get_var("SELECT points_total FROM impactshop_test_user_points WHERE pseudo_id='abcdef123456'"); }
function eventRow(int $id): array { global $wpdb; return $wpdb->get_row($wpdb->prepare('SELECT * FROM impactshop_test_impactshop_point_changes WHERE id=%d',$id),ARRAY_A); }
$run=str_repeat('1',32);

function impactshop_sharity_affiliate_table() { global $wpdb; return $wpdb->prefix.'impactshop_affiliate_intents'; }
function loadDognetFixture(): void
{
    require_once __DIR__ . '/../wp-content/mu-plugins/impactshop-dognet-points.php';
    $affiliateSource=file_get_contents(__DIR__.'/../wp-content/mu-plugins/impactshop-sharity-affiliate-runtime.php');
    $start=strpos($affiliateSource,'function impactshop_sharity_affiliate_correlate(');
    $end=strpos($affiliateSource,'function impactshop_sharity_affiliate_retention_cleanup(', $start);
    eval(substr($affiliateSource,$start,$end-$start));
}

function checkDognetHistoricalIntent(array $row, Sharity_Impactshop_Points_Manager $manager, string $run): void
{
    global $wpdb, $options, $pseudo;
    if (!in_array('impactshop:dognet:26081', $options['sharity_points_impactshop_lanes'], true)) {
        $options['sharity_points_impactshop_lanes'][] = 'impactshop:dognet:26081';
    }
    $options['sharity_points_impactshop_cutover_utc'] = '2026-10-26 00:00:00';
    // A new purchase first reported after departure keeps the durable civil and publisher scope.
    sql($wpdb, "ALTER TABLE impactshop_test_impactshop_affiliate_intents
        ADD COLUMN provider_scope_ref VARCHAR(96) NULL, ADD COLUMN authority_snapshot_ref VARCHAR(160) NOT NULL DEFAULT ''");
    $options['impactshop_sharity_affiliate_binding_schema'] = '1';
    $historicalToken = 'sat1_' . str_repeat('H', 43);
    $historicalDigest = hash('sha256', $historicalToken);
    check($wpdb->insert('impactshop_test_impactshop_affiliate_intents', [
        'activation_id'=>'act1_' . str_repeat('a',32), 'provider_token_hash'=>$historicalDigest,
        'subject_ref'=>impactshop_sharity_affiliate_subject_ref($pseudo), 'provider_key'=>'dognet',
        'partner_key'=>'departed-dognet-shop', 'provider_program_ref'=>'dognet:971', 'provider_scope_ref'=>'26081',
        'ngo_ref'=>'17', 'authority_snapshot_ref'=>'dognet-verified-ngo-v1', 'source_placement'=>'dognet-verified-ngo-v1',
        'status'=>'redirected', 'delete_after'=>'2030-01-01', 'redirected_at'=>'2026-10-28 08:00:00',
    ]) === 1, 'Retained original Dognet intent inserted');
    $late = array_replace($row, [
        'campaign_id'=>'971','ad_channel_id'=>'26081','id'=>'799','order_id'=>'departed-first-approved',
        'data1'=>$historicalToken,'rstatus'=>'A',
    ]);
    $beforeLate = total();
    $countTransactions = static fn() => (int) $wpdb->get_var('SELECT COUNT(*) FROM impactshop_test_point_transactions');
    $beforeTransactions = $countTransactions();
    $firstLateEvent = impactshop_dognet_points_event($late, '26081');
    check($firstLateEvent['kind'] === 'award', 'First approved report can use real historical SQL scope after departure');
    $firstLateId = captured($firstLateEvent);
    $lateRoot = eventRow($firstLateId)['root_id'];
    $readReceipt = static fn() => $wpdb->get_var($wpdb->prepare(
        'SELECT attribution_binding_json FROM impactshop_test_impactshop_point_settlements WHERE root_id=%s', $lateRoot
    ));
    $lateReceipt = $readReceipt();
    $binding = json_decode($lateReceipt, true);
    check($binding['programRef']==='dognet:971' && $binding['scopeRef']==='26081'
        && $binding['ngoRef']==='17' && $binding['tokenDigest']===$historicalDigest
        && $binding['subjectDigest']===hash('sha256', impactshop_sharity_affiliate_subject_ref($pseudo)),
        'Native purchase root retains the original campaign, channel, civil and owner');
    $r = $manager->apply_impactshop_event($firstLateId, $run);
    check($r['success'] && $r['actual_delta']===2000 && total()===$beforeLate+2000
        && $countTransactions()===$beforeTransactions+1, 'First late approval applies once');
    $observer = connection();
    try {
        $visibleBalance = $observer->get_var("SELECT points_total FROM impactshop_test_user_points WHERE pseudo_id='abcdef123456'");
        $visibleReceipt = $observer->get_var($observer->prepare(
            'SELECT attribution_binding_json FROM impactshop_test_impactshop_point_settlements WHERE root_id=%s', $lateRoot
        ));
        check($observer->last_error==='' && (int) $visibleBalance===$beforeLate+2000 && $visibleReceipt===$lateReceipt,
            'Second connection can see the committed balance and immutable purchase binding');
    } finally {
        $observer->close();
    }
    sql($wpdb, "UPDATE impactshop_test_impactshop_affiliate_intents SET provider_scope_ref='26082' WHERE partner_key='departed-dognet-shop'");
    $wrongChannel = array_replace($late, ['id'=>'800', 'order_id'=>'wrong-channel']);
    $wrongEvent = impactshop_dognet_points_event($wrongChannel, '26081');
    check($wrongEvent['kind']==='adjustment' && $wrongEvent['manual_reason']==='dognet_verified_intent_mismatch',
        'A different retained channel cannot produce an award');
    $wrongId = captured($wrongEvent);
    $r = $manager->apply_impactshop_event($wrongId, $run);
    check($r['success'] && eventRow($wrongId)['status']==='manual' && total()===$beforeLate+2000,
        'Wrong-channel case writes no points');
    sql($wpdb, "UPDATE impactshop_test_impactshop_affiliate_intents SET delete_after='2020-01-01', provider_scope_ref='26081' WHERE partner_key='departed-dognet-shop'");
    check(captured(impactshop_dognet_points_event($late,'26081'))===$firstLateId
        && $manager->apply_impactshop_event($firstLateId,$run)['duplicate']
        && total()===$beforeLate+2000 && $countTransactions()===$beforeTransactions+1 && $readReceipt()===$lateReceipt,
        'Repeated late approval after intent expiry keeps the exact civil binding and adds zero points');

}

if ($dognetOnly) {
    loadDognetFixture();
    $dognet_fx_reads = 0;
    $row = ['created_at'=>'2026-10-28 10:00:00', 'commission'=>'10', 'total_cost'=>'100',
        'date_approved'=>'2026-10-28 14:00:00', 'rtype'=>'S'];
    try {
        checkDognetHistoricalIntent($row, $manager, $run);
    } finally {
        foreach ($owned as $table) {
            sql($wpdb, 'DROP TABLE IF EXISTS impactshop_test_' . $table);
        }
    }
    check($wpdb->get_col('SHOW TABLES')===[], 'Focused Dognet fixture leaves the disposable database empty');
    echo "Impact Shop historical Dognet SQL integration passed ({$checks} checks)\n";
    exit;
}
if ($bindingOnly) {
    // Load only the actual existing shopping migration functions; no routes or runtime hooks.
    $affiliateSource = file_get_contents(__DIR__ . '/../wp-content/mu-plugins/impactshop-sharity-affiliate-runtime.php');
    $migrationStart = strpos($affiliateSource, 'function impactshop_shopping_purchase_schema_ready()');
    $migrationEnd = strpos($affiliateSource, 'function impactshop_shopping_purchase_session(', $migrationStart);
    eval(substr($affiliateSource, $migrationStart, $migrationEnd - $migrationStart));
    sql($wpdb, "ALTER TABLE impactshop_test_impactshop_affiliate_intents ADD COLUMN authority_snapshot_ref VARCHAR(160) NOT NULL DEFAULT ''");
    check(impactshop_shopping_purchase_migrate(), 'actual affiliate migration adds missing scope and request hash');
    check(impactshop_shopping_purchase_migrate(), 'actual affiliate migration rerun idempotent');
    $scopeColumn = $wpdb->get_row("SHOW COLUMNS FROM impactshop_test_impactshop_affiliate_intents LIKE 'provider_scope_ref'", ARRAY_A);
    check(strtolower($scopeColumn['Type']) === 'varchar(96)' && $scopeColumn['Null'] === 'YES'
        && get_option('impactshop_sharity_affiliate_binding_schema') === '1', 'actual scope type/nullability and readiness verified');
    sql($wpdb, "UPDATE impactshop_test_impactshop_affiliate_intents SET provider_scope_ref='test',provider_program_ref='partner:test',ngo_ref='ngo-one',authority_snapshot_ref='snapshot-one'");
    $boundInput = input('binding-order', 'binding-sale');
    $before = sharity_points_impactshop_prepare($boundInput);
    $rootId = $before['event']['root_id'];
    $observer = connection();
    $transactionalInserts = 0;
    $fault = static function ($query) use (&$transactionalInserts, $observer, $rootId) {
        global $wpdb;
        if (preg_match('/INSERT INTO impactshop_test_impactshop_point_(settlements|changes)/', $query)) {
            $active = mysqli_fetch_row(mysqli_query($wpdb->dbh, 'SELECT @@in_transaction'));
            check($active[0] === '1', 'binding root and event INSERT both run inside real transaction');
            ++$transactionalInserts;
            if (str_contains($query, 'impactshop_point_changes')) {
                check((int) $observer->get_var($observer->prepare('SELECT COUNT(*) FROM impactshop_test_impactshop_point_settlements WHERE root_id=%s', $rootId)) === 0,
                    'other connection cannot see uncommitted first binding');
            }
        }
        return $query;
    };
    $boundId = captured($boundInput);
    $fault = null;
    $root = $observer->get_row($observer->prepare('SELECT * FROM impactshop_test_impactshop_point_settlements WHERE root_id=%s', $rootId), ARRAY_A);
    $receipt = $root['attribution_binding_json'];
    $expected = ['v'=>1,'provider'=>'partner','scopeRef'=>'test','programRef'=>'partner:test','merchant'=>'test',
        'ngoRef'=>'ngo-one','subjectDigest'=>hash('sha256',impactshop_sharity_affiliate_subject_ref($pseudo)),
        'tokenDigest'=>hash('sha256',$token),'snapshotRef'=>'snapshot-one'];
    check($transactionalInserts === 2 && json_decode($receipt,true) === $expected && strlen($receipt) <= 2048,
        'first committed root has complete bounded canonical receipt');
    check((int) $observer->get_var($observer->prepare('SELECT COUNT(*) FROM impactshop_test_impactshop_point_changes WHERE root_id=%s', $rootId)) === 1,
        'root and event become visible after same commit');
    $observer->close();
    check(captured($boundInput) === $boundId, 'duplicate binding report selects original event');
    $applied = $manager->apply_impactshop_event($boundId,$run);
    check($applied['success'] && $applied['actual_delta'] === 100 && total() === 100, 'bound first award applies exactly once');
    $intent = $wpdb->get_row($wpdb->prepare('SELECT * FROM impactshop_test_impactshop_affiliate_intents WHERE provider_token_hash=%s',hash('sha256',$token)), ARRAY_A);
    sql($wpdb,"UPDATE impactshop_test_impactshop_affiliate_intents SET delete_after='2020-01-01'");
    sql($wpdb,"DELETE FROM impactshop_test_impactshop_affiliate_intents WHERE status='redirected' AND delete_after<=UTC_TIMESTAMP()");
    check((int)$wpdb->get_var('SELECT COUNT(*) FROM impactshop_test_impactshop_affiliate_intents') === 0, 'retention cleanup really removes correlation row');
    $after = sharity_points_impactshop_prepare($boundInput);
    check($after['binding'] === null && $after['event']['subject_digest'] === null
        && $after['event']['payload_digest'] === $before['event']['payload_digest'], 'real cleanup leaves economic digest unchanged');
    check(captured($boundInput) === $boundId && $manager->apply_impactshop_event($boundId,$run)['duplicate'] && total() === 100,
        'cleanup reimport adds zero points and reuses original event');
    check($wpdb->get_var($wpdb->prepare('SELECT attribution_binding_json FROM impactshop_test_impactshop_point_settlements WHERE root_id=%s',$rootId)) === $receipt,
        'cleanup cannot replace original receipt');
    $nextToken = 'sat1_'.str_repeat('B',43);
    $intent['provider_token_hash'] = hash('sha256',$nextToken);
    check($wpdb->insert('impactshop_test_impactshop_affiliate_intents',$intent) === 1, 'new scoped synthetic intent inserted');
    $rejected = input('marker-order','marker-sale'); $rejected['provider_token']=$nextToken;
    $counts = static fn() => [(int)$wpdb->get_var('SELECT COUNT(*) FROM impactshop_test_impactshop_point_settlements'),
        (int)$wpdb->get_var('SELECT COUNT(*) FROM impactshop_test_impactshop_point_changes'),
        (int)$wpdb->get_var('SELECT COUNT(*) FROM impactshop_test_point_transactions'), total()];
    $beforeCounts = $counts();
    foreach ([['0','1'],['0','0'],['1','0']] as [$affiliateReady,$pointsReady]) {
        $options['impactshop_sharity_affiliate_binding_schema']=$affiliateReady;
        $options['sharity_points_impactshop_binding_schema']=$pointsReady;
        $result=sharity_points_impactshop_capture($rejected);
        check(!$result['success'] && $result['error']==='binding_schema_unavailable' && $counts()===$beforeCounts,
            'partial migration markers '.$affiliateReady.'/'.$pointsReady.' write no root/event/points');
    }
    check(impactshop_shopping_purchase_migrate() && sharity_points_migrate_impactshop()['success'], 'both actual migrations recover verified readiness');
    $rollback=input('binding-rollback','binding-rollback-event'); $rollback['provider_token']=$nextToken;
    $fault=static fn($query) => str_contains($query,'INSERT INTO impactshop_test_impactshop_point_changes') ? 'INVALID_BINDING_FIXTURE_SQL' : $query;
    $failed=sharity_points_impactshop_capture($rollback); $fault=null;
    check(!$failed['success'] && $counts()===$beforeCounts, 'event INSERT failure rolls back first binding root and all points');
    sql($wpdb,'ALTER TABLE impactshop_test_impactshop_affiliate_intents MODIFY provider_scope_ref VARCHAR(32) NULL');
    check(!impactshop_shopping_purchase_migrate() && get_option('impactshop_sharity_affiliate_binding_schema')==='0', 'real wrong scope type cannot assert readiness');
    sql($wpdb,'ALTER TABLE impactshop_test_impactshop_affiliate_intents MODIFY provider_scope_ref VARCHAR(96) NULL');
    check(impactshop_shopping_purchase_migrate(), 'corrected disposable schema re-verifies readiness');
    foreach ($owned as $table) { sql($wpdb,'DROP TABLE IF EXISTS impactshop_test_'.$table); }
    check($wpdb->get_col('SHOW TABLES')===[], 'focused binding fixture leaves disposable database empty');
    echo "Impact Shop binding SQL integration passed ({$checks} checks); real wpdb/SQL, no live/provider writes\n";
    exit;
}
$award=captured(input('order1','award1'));
check(captured(input('order1','award1'))===$award,'duplicate capture same row');
$r=$manager->apply_impactshop_event($award,$run);
check($r['success'] && $r['actual_delta']===100 && total()===100,'atomic award');
check($manager->apply_impactshop_event($award,$run)['duplicate'] && total()===100,'award replay no movement');
// Original subject survives expiry of the bearer correlation.
sql($wpdb,"UPDATE impactshop_test_impactshop_affiliate_intents SET delete_after='2020-01-01'");
sql($wpdb,"UPDATE impactshop_test_user_points SET points_total=20");
$refund=captured(input('order1','refund1','refund',''));
$r=$manager->apply_impactshop_event($refund,$run);
check($r['success'] && $r['actual_delta']===-20 && $r['forgiven_points']===80 && total()===0,'refund uses durable subject after token expiry');
sql($wpdb,"UPDATE impactshop_test_user_points SET points_total=50");
check($manager->apply_impactshop_event($refund,$run)['duplicate'] && total()===50,'no later debt collection');
$again=captured(input('order1','refund2','refund',''));
$r=$manager->apply_impactshop_event($again,$run);
check($r['status']==='manual' && total()===50,'second correction manual');
$resolved=$manager->resolve_impactshop_event($again,$r['root_version'],0,'No additional reversal',7);
check($resolved['success'] && $resolved['actual_delta']===0,'zero resolution accepted');
check($manager->resolve_impactshop_event($again,$r['root_version'],0,'No additional reversal',7)['duplicate'],'manual replay original outcome');
check($manager->resolve_impactshop_event($again,$r['root_version'],1,'changed',7)['error']==='resolution_conflict','changed resolution409');
check(json_decode(eventRow($again)['outcome_json'],true)['resolution']['admin_id']===7,'zero adjustment retains admin audit');
// A conflict must be retained rather than overwritten by the unique event key.
sql($wpdb,"UPDATE impactshop_test_impactshop_affiliate_intents SET delete_after='2030-01-01'");
$a=captured(input('order2','conflict','award','100.10'));
$b=captured(input('order2','conflict','award','100.20'));
check($a!==$b,'same rounded amount different original payload retained');
check($manager->apply_impactshop_event($a,$run)['status']==='manual','conflict no award');
check($manager->apply_impactshop_event($b,$run)['status']==='manual' && total()===50,'conflict second no award');
$unknown=input('order3','unbound');$unknown['provider_token']='';
$uid=captured($unknown);$u=$manager->apply_impactshop_event($uid,$run);
check($u['status']==='manual','unbound held manually');
check($manager->resolve_impactshop_event($uid,$u['root_version'],10,'cannot guess subject',7)['error']==='unbound_subject','nonzero unbound cannot resolve');
check($manager->resolve_impactshop_event($uid,$u['root_version'],0,'No verified subject',7)['success'],'unbound zero resolution');
// Lost commit ACK: storage committed, caller gets unknown, replay reads the durable result.
$lost=captured(input('order4','lost'));
$hit=false;$fault=function($query)use(&$hit){ global $wpdb;if($query==='COMMIT'&&!$hit){$hit=true;check(mysqli_query($wpdb->dbh,'COMMIT')===true,'server actually committed');return 'SELECT * FROM impactshop_lost_ack';}return $query;};
$r=$manager->apply_impactshop_event($lost,$run);$fault=null;
check(!$r['success'] && total()===150,'unknown ACK not success though commit present');
check($manager->apply_impactshop_event($lost,$run)['duplicate'] && total()===150,'readback duplicate after uncertain commit');
// A root cap remains held; restarting a batch does not spend it under another run.
$held=captured(input('order5','cap','award','100001'));
check($manager->apply_impactshop_event($held,$run)['status']==='held','root cap hold');
check($manager->apply_impactshop_event($held,str_repeat('2',32))['duplicate'],'held no automatic new run');
check(eventRow($held)['run_id']===$run && total()===150,'held original run retained');
// Two processes contend on the same event and balance; only one writes history.
check(function_exists('pcntl_fork'),'pcntl required for actual concurrent transaction test');
$parallel=captured(input('order6','parallel','award','100'));
$wpdb->close();$children=[];
for($i=0;$i<2;$i++){
    $pid=pcntl_fork();check($pid!==-1,'fork worker');
    if($pid===0){$wpdb=connection();$r=(new Sharity_Impactshop_Points_Manager())->apply_impactshop_event($parallel,$run);exit($r['success']?0:1);}
    $children[]=$pid;
}
foreach($children as $pid){pcntl_waitpid($pid,$status);check(pcntl_wexitstatus($status)===0,'concurrent worker success');}
$wpdb=connection();
check(total()===250,'concurrent duplicate exactly once');
check((int)$wpdb->get_var("SELECT COUNT(*) FROM impactshop_test_point_transactions WHERE dedupe_key='impactshop:event:{$parallel}'")===1,'single concurrent history row');
// Existing point writer still operates against the extended schema.
$r=(new Sharity_Points_Manager())->award_points_for_pseudo($pseudo,5,'bonus','existing',['source_type'=>'existing_reward'],'existing:1');
check($r['success'] && total()===255,'existing writer compatibility: '.json_encode($r));
// SQL failure rolls back history, root and balance together.
$rolled=captured(input('order7','rollback','award','20'));
$hit=false;$fault=function($q)use(&$hit){if(str_starts_with($q,'UPDATE impactshop_test_user_points SET points_total=points_total+')&&!$hit){$hit=true;return 'SELECT * FROM impactshop_injected_failure';}return $q;};
$r=$manager->apply_impactshop_event($rolled,$run);$fault=null;
check(!$r['success'] && total()===255 && eventRow($rolled)['status']==='queued','SQL failure fully rolled back');
check($manager->apply_impactshop_event($rolled,$run)['actual_delta']===20 && total()===275,'confirmed later retry only once');
// The existing vacation earning filter also applies to the new positive path.
sql($wpdb,"UPDATE impactshop_test_user_points SET freeze_until='2030-01-01'");
$frozen=captured(input('order8','frozen','award','100'));
$r=$manager->apply_impactshop_event($frozen,$run);
check($r['status']==='held' && total()===275 && eventRow($frozen)['reason']==='earning_blocked','freeze prevents automatic positive award');
$allowedRefund=captured(input('order7','frozen-refund','refund',''));
check($manager->apply_impactshop_event($allowedRefund,$run)['actual_delta']===-20 && total()===255,'freeze never blocks refund');
sql($wpdb,'UPDATE impactshop_test_user_points SET freeze_until=NULL');
// Refund and the existing decay writer overlap on the same balance row.
$before=captured(input('order9','before-decay','award','200'));
check($manager->apply_impactshop_event($before,$run)['actual_delta']===200,'seed concurrent refund');
sql($wpdb,"UPDATE impactshop_test_user_points SET points_total=1000,last_activity_at=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 45 DAY),last_decay_check_at=NULL,level_locked_until=NULL");
$decayRefund=captured(input('order9','concurrent-refund','refund',''));
$prior=(int)$wpdb->get_var('SELECT COALESCE(MAX(id),0) FROM impactshop_test_point_transactions');
$wpdb->close();$children=[];
for($i=0;$i<2;$i++){
    $pid=pcntl_fork();check($pid!==-1,'fork refund/decay worker');
    if($pid===0){$wpdb=connection();if($i===0){$r=(new Sharity_Impactshop_Points_Manager())->apply_impactshop_event($decayRefund,$run);exit($r['success']?0:1);}(new Sharity_Decay_Manager())->calculate_and_apply_decay_for_pseudo($pseudo);exit(0);}
    $children[]=$pid;
}
foreach($children as $pid){pcntl_waitpid($pid,$status);check(pcntl_wexitstatus($status)===0,'refund/decay worker successful');}
$wpdb=connection();
$movement=(int)$wpdb->get_var('SELECT COALESCE(SUM(points),0) FROM impactshop_test_point_transactions WHERE id>'.$prior);
check(total()===1000+$movement && total()>=700 && total()<800,'concurrent refund/decay balance equals committed history with an actual deduction');
// Losing the consumer connection releases GET_LOCK. Never continue this batch after reconnect.
$c1=captured(input('order10','connection-first','award','10'));
$c2=captured(input('order11','connection-second','award','10'));
$beforeTotal=total();$hit=false;
$fault=function($q)use(&$hit){
    global $wpdb;
    if($q==='COMMIT'&&!$hit){
        $hit=true;check(mysqli_query($wpdb->dbh,'COMMIT')===true,'commit before killed connection');
        $id=mysqli_fetch_row(mysqli_query($wpdb->dbh,'SELECT CONNECTION_ID()'))[0];
        $other=connection();check(mysqli_query($other->dbh,'KILL CONNECTION '.(int)$id)===true,'kill own consumer connection');$other->close();
        return 'SELECT CONNECTION_ID()';
    }
    return $q;
};
sharity_points_impactshop_consume();$fault=null;
check($hit && total()===$beforeTotal+10,'only first committed before connection loss');
check(eventRow($c1)['status']==='applied' && eventRow($c2)['status']==='queued','consumer stops before second event after lost lock');
$previousRun=$options['sharity_points_impactshop_run']['id'];
sharity_points_impactshop_consume();
check(total()===$beforeTotal+20 && eventRow($c2)['status']==='applied','next cron safely resumes durable run');
check($options['sharity_points_impactshop_run']['id']===$previousRun,'reconnect did not reset run budget');
// Pending attribution is durable; an expired token cannot replace the canonical merchant.
sql($wpdb,"UPDATE impactshop_test_impactshop_affiliate_intents SET delete_after='2030-01-01'");
$pending=input('order12','pending12','pending','');$pending['authority_ref']='';
$pendingId=captured($pending);
check($manager->apply_impactshop_event($pendingId,$run)['status']==='applied','pending root captured before expiry');
sql($wpdb,"UPDATE impactshop_test_impactshop_affiliate_intents SET delete_after='2020-01-01'");
$final=input('order12','final12','award','100');$final['merchant']='';
$finalId=captured($final);$beforeTotal=total();
check($manager->apply_impactshop_event($finalId,$run)['actual_delta']===100 && total()===$beforeTotal+100,'final after expiry uses immutable subject and merchant');
// A known partial/complex event in the same fetched page must stop an earlier queued award.
sql($wpdb,"UPDATE impactshop_test_impactshop_affiliate_intents SET delete_after='2030-01-01'");
$queued=captured(input('order13','queued-before-correction','award','100'));
$partial=input('order13','partial-before-consume','adjustment','');$partial['manual_reason']='partial_correction';
$partialId=captured($partial);$unchanged=total();
check($manager->apply_impactshop_event($queued,$run)['status']==='manual' && total()===$unchanged,'complex capture latches manual before earlier award is consumed');
check($manager->apply_impactshop_event($partialId,$run)['status']==='manual','complex event remains separately reviewable');
// The live shared level manager reports SQL failure as success=false; roll back all economic writes.
sql($wpdb,"UPDATE impactshop_test_user_points SET current_level='bronze' WHERE pseudo_id='abcdef123456'");
$levelFailure=captured(input('order14','level-failure','award','10'));
$beforeTotal=total();$beforeTx=(int)$wpdb->get_var('SELECT COUNT(*) FROM impactshop_test_point_transactions');
$beforeLevels=(int)$wpdb->get_var('SELECT COUNT(*) FROM impactshop_test_level_history');
sql($wpdb,"CREATE TRIGGER impactshop_test_reject_level BEFORE INSERT ON impactshop_test_level_history FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='isolated level failure'");
try {
    $r=$manager->apply_impactshop_event($levelFailure,$run);
    check(!$r['success'] && total()===$beforeTotal,'explicit shared-level failure rolls back balance');
    check((int)$wpdb->get_var('SELECT COUNT(*) FROM impactshop_test_point_transactions')===$beforeTx
        && (int)$wpdb->get_var('SELECT COUNT(*) FROM impactshop_test_level_history')===$beforeLevels
        && $wpdb->get_var("SELECT current_level FROM impactshop_test_user_points WHERE pseudo_id='abcdef123456'")==='bronze'
        && eventRow($levelFailure)['status']==='queued','level failure rolls back history, level and event');
} finally { sql($wpdb,'DROP TRIGGER impactshop_test_reject_level'); }
check($manager->apply_impactshop_event($levelFailure,$run)['actual_delta']===10,'same event resumes after level failure');
// Two purchases share the first-purchase/shop entitlement, even with the live strict content port.
sql($wpdb,'UPDATE impactshop_test_impactshop_point_settlements SET needs_reconciliation=0');
$bonus1=captured(input('order15','bonus-root-one','award','10'));
$bonus2=captured(input('order16','bonus-root-two','award','10'));
$beforeTotal=total();
check($manager->apply_impactshop_event($bonus1,$run)['actual_delta']===10
    && $manager->apply_impactshop_event($bonus2,$run)['actual_delta']===10,'different roots awarded before reconciliation');
sharity_points_impactshop_reconcile();
check(total()===$beforeTotal+20+125,'first purchase and shop bonus paid once across roots');
check((int)$wpdb->get_var("SELECT COUNT(*) FROM impactshop_test_point_transactions WHERE type IN ('first_purchase','shop_discovery')")===2
    && (int)$wpdb->get_var('SELECT COUNT(*) FROM impactshop_test_impactshop_point_settlements WHERE needs_reconciliation=1')===0,
    'both roots reconciled without loosening shared content dedupe');
$afterBonus=total();sharity_points_impactshop_reconcile();
check(total()===$afterBonus,'reconciliation replay awards no bonus');
// A partial referral on root A resumes on root B with the unchanged strict shared port.
sql($wpdb,"INSERT INTO impactshop_test_user_referrals(referrer_pseudo_id,referred_pseudo_id,referral_code,status) VALUES('fedcba654321','abcdef123456','isolated-code','pending')");
sql($wpdb,"CREATE TRIGGER impactshop_test_reject_referral BEFORE INSERT ON impactshop_test_point_transactions FOR EACH ROW BEGIN IF NEW.type='referral_bonus' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='isolated referred failure'; END IF; END");
try {
    check(!sharity_points_handle_referral($pseudo,0,['source_type'=>'impactshop_bonus','root_id'=>'root-A'],true),'partial referral does not mark completed');
    check((int)$wpdb->get_var("SELECT COUNT(*) FROM impactshop_test_point_transactions WHERE type='referral'")===1
        && (int)$wpdb->get_var("SELECT COUNT(*) FROM impactshop_test_point_transactions WHERE type='referral_bonus'")===0,'first side committed, second side failed');
} finally { sql($wpdb,'DROP TRIGGER impactshop_test_reject_referral'); }
check(sharity_points_handle_referral($pseudo,0,['source_type'=>'impactshop_bonus','root_id'=>'root-B'],true),'different root resumes partial referral');
check($wpdb->get_var('SELECT status FROM impactshop_test_user_referrals')==='completed'
    && (int)$wpdb->get_var("SELECT COUNT(*) FROM impactshop_test_point_transactions WHERE type IN ('referral','referral_bonus')")===2,
    'exactly two referral entries and terminal completion');
// A malformed existing entitlement remains visible for reconciliation instead of being silently accepted.
$bonus3=captured(input('order17','bonus-conflict','award','10'));
check($manager->apply_impactshop_event($bonus3,$run)['actual_delta']===10,'third root awarded');
sql($wpdb,"UPDATE impactshop_test_point_transactions SET points=99 WHERE dedupe_key='first_purchase:abcdef123456'");
sharity_points_impactshop_reconcile();
check((int)$wpdb->get_var('SELECT COUNT(*) FROM impactshop_test_impactshop_point_settlements WHERE needs_reconciliation=1')===1,
    'wrong bonus amount cannot mark entitlement fulfilled');
// Existing decay runs on a real timestamp; daily replay and the existing 100-point floor hold.
$decayPseudo='123456abcdef';
sql($wpdb,"INSERT INTO impactshop_test_user_points(pseudo_id,points_total,points_lifetime,current_level,last_activity_at) VALUES('{$decayPseudo}',101,101,'basic',DATE_SUB(UTC_TIMESTAMP(),INTERVAL 45 DAY))");
$decay=new Sharity_Decay_Manager();
check($decay->calculate_and_apply_decay_for_pseudo($decayPseudo)===1
    && (int)$wpdb->get_var("SELECT points_total FROM impactshop_test_user_points WHERE pseudo_id='{$decayPseudo}'")===100,'real native decay preserves 100-point floor');
check($decay->calculate_and_apply_decay_for_pseudo($decayPseudo)===0
    && (int)$wpdb->get_var("SELECT COUNT(*) FROM impactshop_test_point_transactions WHERE pseudo_id='{$decayPseudo}' AND type='decay'")===1,'same-day decay is not repeated');
// JYSK's existing canonical award signature, actual native port and shared level boundary.
sql($wpdb,"UPDATE impactshop_test_user_points SET points_total=1995,points_lifetime=1995,current_level='basic' WHERE pseudo_id='{$decayPseudo}'");
$jyskAward=static fn($meta=['source_type'=>'jysk_campaign'])=>(new Sharity_Points_Manager())->award_points_for_pseudo($decayPseudo,5,'bonus','jysk-fixture',$meta,'jysk:canonical-sql');
sql($wpdb,"CREATE TRIGGER impactshop_test_reject_level BEFORE INSERT ON impactshop_test_level_history FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='isolated JYSK level failure'");
try {
    check(!$jyskAward()['success'] && (int)$wpdb->get_var("SELECT points_total FROM impactshop_test_user_points WHERE pseudo_id='{$decayPseudo}'")===1995
        && (int)$wpdb->get_var("SELECT COUNT(*) FROM impactshop_test_point_transactions WHERE dedupe_key='jysk:canonical-sql'")===0,'JYSK shared port rolls back level SQL failure');
} finally { sql($wpdb,'DROP TRIGGER impactshop_test_reject_level'); }
check($jyskAward()['success'] && $wpdb->get_var("SELECT current_level FROM impactshop_test_user_points WHERE pseudo_id='{$decayPseudo}'")==='bronze','JYSK award commits ledger, total and level');
check($jyskAward()['duplicate'] && (int)$wpdb->get_var("SELECT COUNT(*) FROM impactshop_test_point_transactions WHERE dedupe_key='jysk:canonical-sql'")===1,'JYSK canonical replay writes once');
check($jyskAward(['source_type'=>'jysk_campaign','changed'=>true])['error']==='dedupe_conflict','JYSK same-key changed payload remains conflict');
// Simulate a lost ACK after a real COMMIT on the native mysqli path; verify actual durable readback.
$oldConnection=$wpdb->dbh;
$wpdb->dbh=new class($cfg['host'],$cfg['user'],$cfg['password'],$cfg['database'],$cfg['port']) extends mysqli {
    public bool $loseCommitAck=true;
    public function query(string $query, int $result_mode=MYSQLI_STORE_RESULT): mysqli_result|bool {
        $result=parent::query($query,$result_mode);
        if ($query==='COMMIT' && $this->loseCommitAck) { $this->loseCommitAck=false; return false; }
        return $result;
    }
};
$oldConnection->close();$actionsBefore=count($actions);
$r=(new Sharity_Points_Manager())->award_points_for_pseudo($decayPseudo,5,'bonus','ack-fixture',['source_type'=>'jysk_campaign'],'jysk:lost-ack');
check($r['success'] && $r['recovered_commit'] && count($actions)===$actionsBefore
    && (int)$wpdb->get_var("SELECT points_total FROM impactshop_test_user_points WHERE pseudo_id='{$decayPseudo}'")===2005,'shared port lost ACK uses durable readback and emits no unconfirmed hook');
check((new Sharity_Points_Manager())->award_points_for_pseudo($decayPseudo,5,'bonus','ack-fixture',['source_type'=>'jysk_campaign'],'jysk:lost-ack')['duplicate']
    && (int)$wpdb->get_var("SELECT COUNT(*) FROM impactshop_test_point_transactions WHERE dedupe_key='jysk:lost-ack'")===1,'readback then replay cannot double-credit JYSK');
// Real Dognet adapter -> immutable SQL capture -> existing economic transaction.
loadDognetFixture();
function impactshop_get_shops() { return [['shop_slug'=>'dognet-test','dognet_base'=>'https://go.dognet.com/?cid=357']]; }
function dognet_extract_campaign_id_from_base($base) { parse_str(parse_url($base,PHP_URL_QUERY),$q);return $q['cid']??0; }
function get_transient($key) { return $GLOBALS['dognet_quotes'][$key]??false; }
function set_transient($key,$value,$ttl) { $GLOBALS['dognet_quotes'][$key]=$value; }
function wp_remote_get($url,$args) { ++$GLOBALS['dognet_fx_reads'];return ['body'=>file_get_contents(__DIR__.'/fixtures/impactshop-mnb-eur-20261029.html')]; }
function wp_remote_retrieve_response_code($response) { return 200; }
function wp_remote_retrieve_body($response) { return $response['body']; }
$dognet_fx_reads=0;
$options['sharity_points_impactshop_cutover_utc']='2026-10-26 00:00:00';
$options['sharity_points_impactshop_lanes'][]='impactshop:dognet:26081';
$dognetToken='sat1_'.str_repeat('d',43);
$wpdb->insert('impactshop_test_impactshop_affiliate_intents',['provider_token_hash'=>hash('sha256',$dognetToken),
    'subject_ref'=>impactshop_sharity_affiliate_subject_ref($pseudo),'provider_key'=>'dognet','partner_key'=>'dognet-test',
    'status'=>'redirected','delete_after'=>'2030-01-01','redirected_at'=>'2026-10-28 08:00:00']);
$dn=['id'=>'500','campaign_id'=>'357','ad_channel_id'=>'26081','order_id'=>'dognet-order-1','data1'=>$dognetToken,
    'rstatus'=>'P','rtype'=>'S','created_at'=>'2026-10-28 10:00:00','commission'=>'10','total_cost'=>'100','date_approved'=>'2026-10-28 14:00:00'];
$beforeDognet=total();$pendingEvent=impactshop_dognet_points_event($dn,'26081');$pendingId=captured($pendingEvent);
$r=$manager->apply_impactshop_event($pendingId,$run);
check($r['success'] && total()===$beforeDognet && eventRow($pendingId)['status']==='applied','Dognet real P persists binding without points');
$estimated=$dn;$estimated['commission']='19';
check(captured(impactshop_dognet_points_event($estimated,'26081'))===$pendingId,'Dognet provisional commission changes remain same pending SQL event');
sql($wpdb,"UPDATE impactshop_test_impactshop_affiliate_intents SET delete_after='2020-01-01' WHERE provider_key='dognet'");
$dn['rstatus']='A';$finalEvent=impactshop_dognet_points_event($dn,'26081');$finalId=captured($finalEvent);
$r=$manager->apply_impactshop_event($finalId,$run);
check($r['success'] && $r['actual_delta']===2000 && total()===$beforeDognet+2000,'Dognet expired real intent still credits frozen owner once');
$reads=$dognet_fx_reads;
$dn['updated_at']='changed';$dn['commission']='10.0000';
check(captured(impactshop_dognet_points_event($dn,'26081'))===$finalId && $dognet_fx_reads===$reads,'Dognet replay same durable SQL event and quote');
check($manager->apply_impactshop_event($finalId,$run)['duplicate'] && total()===$beforeDognet+2000,'Dognet replay no double balance/history movement');
$dn['commission']='11';$conflict=captured(impactshop_dognet_points_event($dn,'26081'));
$r=$manager->apply_impactshop_event($conflict,$run);
check($r['success'] && eventRow($conflict)['status']==='manual' && total()===$beforeDognet+2000,'Dognet changed final stays manual with existing award preserved');
$dn['commission']='10';$dn['rstatus']='D';$decline=captured(impactshop_dognet_points_event($dn,'26081'));$manager->apply_impactshop_event($decline,$run);
check(eventRow($decline)['status']==='manual' && total()===$beforeDognet+2000,'Dognet ambiguous D cannot create automatic reversal');
// First-seen A has its own new order and fresh authenticated binding.
sql($wpdb,"UPDATE impactshop_test_impactshop_affiliate_intents SET delete_after='2030-01-01' WHERE provider_key='dognet'");
$dn['id']='501';$dn['order_id']='dognet-order-2';$dn['rstatus']='A';
$firstA=captured(impactshop_dognet_points_event($dn,'26081'));$r=$manager->apply_impactshop_event($firstA,$run);
check($r['success'] && $r['actual_delta']===2000 && total()===$beforeDognet+4000,'Dognet first A real attribution and atomic balance');
$dn['id']='502';$dn['order_id']='';$dn['rstatus']='P';
$badPending=captured(impactshop_dognet_points_event($dn,'26081'));$manager->apply_impactshop_event($badPending,$run);
$dn['order_id']='new-order-after-manual';$dn['rstatus']='A';
$blocked=captured(impactshop_dognet_points_event($dn,'26081'));$manager->apply_impactshop_event($blocked,$run);
check(eventRow($blocked)['root_id']===eventRow($badPending)['root_id'] && eventRow($blocked)['status']==='manual' && total()===$beforeDognet+4000,'Raw ID cannot escape manual unresolved P by changing order on A');
$dn['id']='503';$dn['rstatus']='P';$dn['order_id']='pending-original';
$validPending=captured(impactshop_dognet_points_event($dn,'26081'));$manager->apply_impactshop_event($validPending,$run);
$dn['rstatus']='A';$dn['order_id']='pending-corrected';
$blocked=captured(impactshop_dognet_points_event($dn,'26081'));$manager->apply_impactshop_event($blocked,$run);
check(eventRow($blocked)['root_id']===eventRow($validPending)['root_id'] && eventRow($blocked)['status']==='manual' && total()===$beforeDognet+4000,'Raw ID changing order P to A quarantines original root');

// Reproduce the REGIO field shape with synthetic identifiers and a fixed FX fixture.
$regio = array_replace($dn, ['id'=>'504','order_id'=>'regio-fixture','data1'=>null,'last_click_data1'=>$dognetToken,
    'rstatus'=>'P','commission'=>'2.39','total_cost'=>'29.91']);
$beforeRegio = total();
$regioPending = captured(impactshop_dognet_points_event($regio, '26081'));
$r = $manager->apply_impactshop_event($regioPending, $run);
check($r['success'] && eventRow($regioPending)['status'] === 'applied' && total() === $beforeRegio,
    'REGIO-shaped pending row binds the profile and posts zero points');
check(captured(impactshop_dognet_points_event($regio, '26081')) === $regioPending, 'REGIO-shaped pending replay keeps one event');
$regio['rstatus'] = 'A';
$regioFinal = captured(impactshop_dognet_points_event($regio, '26081'));
$r = $manager->apply_impactshop_event($regioFinal, $run);
check($r['success'] && $r['actual_delta'] === 478 && total() === $beforeRegio + 478, 'Synthetic REGIO approval records its award once');
check(captured(impactshop_dognet_points_event($regio, '26081')) === $regioFinal
    && $manager->apply_impactshop_event($regioFinal, $run)['duplicate'] && total() === $beforeRegio + 478,
    'Same last-click approval cannot duplicate the points');

$regio['id'] = '505';
$regio['order_id'] = 'regio-existing-manual-fixture';
$regio['rstatus'] = 'P';
$beforeRecovery = total();
$oldRegio = $regio;
unset($oldRegio['last_click_data1']);
$oldRegioId = captured(impactshop_dognet_points_event($oldRegio, '26081'));
$manager->apply_impactshop_event($oldRegioId, $run);
check(eventRow($oldRegioId)['reason'] === 'attribution_missing', 'Original REGIO-shaped capture reproduces the manual reason');
$regio['rstatus'] = 'A';
$newRegioId = captured(impactshop_dognet_points_event($regio, '26081'));
$manager->apply_impactshop_event($newRegioId, $run);
check(eventRow($newRegioId)['root_id'] === eventRow($oldRegioId)['root_id']
    && eventRow($newRegioId)['status'] === 'manual' && total() === $beforeRecovery,
    'Fallback leaves the already-manual settlement under review and cannot post points');

checkDognetHistoricalIntent($dn, $manager, $run);

// Full signed partner receiver -> durable capture -> real SQL settlement.
// Only this disposable database enables the synthetic partner lane.
class WP_Error {
    public function __construct(private string $code, private string $message, private array $data = []) {}
    public function get_error_code() { return $this->code; }
    public function get_error_message() { return $this->message; }
    public function get_error_data() { return $this->data; }
}
class WP_REST_Request {
    public function __construct(private string $body, private array $headers) {}
    public function get_body() { return $this->body; }
    public function get_header($key) { return $this->headers[strtolower($key)] ?? ''; }
}
class WP_REST_Response {
    public function __construct(public array $data, public int $status = 200) {}
}
function rest_ensure_response($data) { return new WP_REST_Response($data); }
function wp_generate_uuid4() { return bin2hex(random_bytes(16)); }
function wp_upload_dir() { return []; }
function sanitize_key($key) { return preg_replace('/[^a-z0-9_-]/', '', strtolower($key)); }
require __DIR__ . '/../wp-content/mu-plugins/impactshop-partner-api.php';
$partnerSource=file_get_contents(__DIR__.'/../wp-content/mu-plugins/impactshop-partner-api.php');
foreach (['tx','config'] as $table) {
    check(preg_match('/\$sql_'.$table.' = "(CREATE TABLE \{\$'.$table.'_table\}.*?) \{\$charset\};";/s', $partnerSource, $m)===1, 'extract exact partner '.$table.' schema');
    sql($wpdb,str_replace('{$'.$table.'_table}', $wpdb->prefix.'impact_partner_'.$table,$m[1]).' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
}
putenv('IMPACT_PARTNER_SECRETS='.json_encode(['test'=>['api_key'=>'synthetic-key','hmac_secret'=>'synthetic-hmac']]));
$wpdb->insert($wpdb->prefix.'impact_partner_config',['partner_code'=>'test','status'=>'active','allowed_event_types'=>'purchase','idempotency_ttl_sec'=>86400]);
sql($wpdb,"UPDATE impactshop_test_impactshop_affiliate_intents SET delete_after='2030-01-01' WHERE provider_key='partner'");
$options['sharity_points_impactshop_lanes']=['impactshop:partner:test'];
function partnerRequest(array $payload, string $key, array $headers=[]): WP_REST_Response {
    $body=json_encode($payload, JSON_UNESCAPED_SLASHES);
    return impactshop_partner_transaction(new WP_REST_Request($body,array_replace([
        'authorization'=>'Bearer synthetic-key', 'x-impact-timestamp'=>(string)(int)(microtime(true)*1000),
        'x-impact-signature'=>'sha256='.hash_hmac('sha256',$body,'synthetic-hmac'), 'idempotency-key'=>$key,
    ],$headers)));
}
function partnerEventId(array $payload): int {
    global $wpdb;
    // Read only: calling capture here would hide a callback that failed to persist.
    $event=impactshop_partner_points_event($payload,'test');
    $logical=hash('sha256',wp_json_encode([$event['provider'],$event['namespace'],$event['event_id'],$event['revision']]));
    $id=(int)$wpdb->get_var($wpdb->prepare('SELECT id FROM impactshop_test_impactshop_point_changes WHERE logical_id=%s ORDER BY id DESC LIMIT 1',$logical));
    check($id>0,'partner callback event readback');
    return $id;
}
$partner=['partner_code'=>'test','event_id'=>'contract-order-1','event_type'=>'purchase','pseudo_id'=>'000000000000',
    'ngo_code'=>'synthetic-ngo','amount_gross'=>10000,'currency'=>'HUF','timestamp'=>'2026-10-29T10:01:00Z',
    'payment_status'=>'unpaid','original_purchase_id'=>'contract-order-1','original_purchase_at'=>'2026-10-29T10:00:00Z',
    'discount_tier'=>'gold','partner_max_discount'=>0.2,'discount_rate'=>0.16,'discount_amount'=>1600,
    'donation_amount_huf'=>'0','donation_policy_version'=>'synthetic-contract-v1','revision'=>'1','attribution_token'=>$token];
$beforePartner=total();$beforeEvents=(int)$wpdb->get_var('SELECT COUNT(*) FROM impactshop_test_impactshop_point_changes');
check(partnerRequest($partner,'auth-bad',['x-impact-signature'=>'sha256=bad'])->status===401,'full receiver rejects bad signature');
check(partnerRequest($partner,'auth-old',['x-impact-timestamp'=>'1'])->status===401,'full receiver rejects expired timestamp');
check((int)$wpdb->get_var('SELECT COUNT(*) FROM impactshop_test_impactshop_point_changes')===$beforeEvents,'rejected auth cannot capture events');
check(partnerRequest($partner,'contract-pending')->status===200,'signed pending receiver ACK');
$pendingPartner=partnerEventId($partner);$manager->apply_impactshop_event($pendingPartner,$run);
check(eventRow($pendingPartner)['status']==='applied' && total()===$beforePartner,'pending binds server subject without award');
$stored=$wpdb->get_var("SELECT payload_json FROM impactshop_test_impact_partner_tx WHERE event_id='contract-order-1'");
check(!str_contains($stored,$token),'legacy payload excludes bearer attribution');
$storedFields=$wpdb->get_row("SELECT idempotency_key,partner_max_discount,discount_rate,discount_amount FROM impactshop_test_impact_partner_tx WHERE event_id='contract-order-1'",ARRAY_A);
check($storedFields['idempotency_key']==='contract-pending' && $storedFields['partner_max_discount']==='0.2000' && $storedFields['discount_rate']==='0.1600' && (int)$storedFields['discount_amount']===1600,'insert formats preserve exact key and discount columns');
sql($wpdb,"UPDATE impactshop_test_impactshop_affiliate_intents SET delete_after='2020-01-01' WHERE provider_key='partner'");
$partner['payment_status']='paid';$partner['revision']='2';$partner['donation_amount_huf']='100.50';
check(partnerRequest($partner,'contract-paid')->status===200,'signed paid receiver ACK after pending');
$paidPartner=partnerEventId($partner);$r=$manager->apply_impactshop_event($paidPartner,$run);
check($r['success'] && $r['actual_delta']===101 && total()===$beforePartner+101,'exact half-up award to durable subject despite different raw pseudo and expired token');
check(partnerRequest($partner,'contract-paid')->status===200 && partnerEventId($partner)===$paidPartner,'signed paid replay reuses event');
check($manager->apply_impactshop_event($paidPartner,$run)['duplicate'] && total()===$beforePartner+101,'paid replay no additional points');
// Same original transport key with a changed body is rejected before capture.
$conflicting=$partner;$conflicting['donation_amount_huf']='200';
$count=(int)$wpdb->get_var('SELECT COUNT(*) FROM impactshop_test_impactshop_point_changes');
$conflictResponse=partnerRequest($conflicting,'contract-pending');

check($conflictResponse->status===409,'changed original idempotency body rejected');
check((int)$wpdb->get_var('SELECT COUNT(*) FROM impactshop_test_impactshop_point_changes')===$count,'transport conflict adds no event');
// A full reversal is capped at the actual balance and never collects later debt.
sql($wpdb,"UPDATE impactshop_test_user_points SET points_total=20 WHERE pseudo_id='abcdef123456'");
$partner['payment_status']='refunded';$partner['revision']='3';$partner['refund_scope']='full';
check(partnerRequest($partner,'contract-refund')->status===200,'signed full refund receiver ACK');
$refundPartner=partnerEventId($partner);$r=$manager->apply_impactshop_event($refundPartner,$run);
check($r['actual_delta']===-20 && $r['forgiven_points']===81 && total()===0,'full receiver refund caps debit and forgives rest');
sql($wpdb,"UPDATE impactshop_test_user_points SET points_total=50 WHERE pseudo_id='abcdef123456'");
check(partnerRequest($partner,'contract-refund')->status===200 && $manager->apply_impactshop_event($refundPartner,$run)['duplicate'] && total()===50,'refund replay preserves later earnings');
$partner['revision']='4';$partner['refund_scope']='partial';
check(partnerRequest($partner,'contract-partial')->status===200,'complex correction retained by receiver');
$partialPartner=partnerEventId($partner);$manager->apply_impactshop_event($partialPartner,$run);
check(eventRow($partialPartner)['status']==='manual' && total()===50,'partial correction requires manual review');
$changed=$partner;$changed['payment_status']='paid';$changed['revision']='2';$changed['donation_amount_huf']='200';unset($changed['refund_scope']);
check(partnerRequest($changed,'contract-changed-final')->status===200,'changed final content durably retained');
$changedId=partnerEventId($changed);$manager->apply_impactshop_event($changedId,$run);
check($changedId!==$paidPartner && eventRow($changedId)['status']==='manual' && total()===50,'changed final event cannot credit again');
// A different root proves OFF capture/processing independently of manual history.
sql($wpdb,"UPDATE impactshop_test_impactshop_affiliate_intents SET delete_after='2030-01-01' WHERE provider_key='partner'");
$options['sharity_points_impactshop_lanes']=[];
$partner['event_id']=$partner['original_purchase_id']='contract-off';$partner['payment_status']='unpaid';$partner['revision']='1';unset($partner['refund_scope']);
check(partnerRequest($partner,'contract-off-pending')->status===200,'lane OFF still durably receives pending');
$partner['payment_status']='paid';$partner['revision']='2';
check(partnerRequest($partner,'contract-off-paid')->status===200,'lane OFF still durably receives final');
$offPartner=partnerEventId($partner);$manager->apply_impactshop_event($offPartner,$run);
check(eventRow($offPartner)['status']==='manual' && eventRow($offPartner)['reason']==='lane_not_ready' && total()===50,'lane OFF retains exception without award');
putenv('IMPACT_PARTNER_SECRETS');

echo "Impact Shop SQL integration passed ({$checks} checks); no live/provider writes\n";
