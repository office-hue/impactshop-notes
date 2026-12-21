<?php

declare(strict_types=1);

// Test the production PHP lifecycle with scripted wpdb responses. No HTTP or DB connection.
define('ABSPATH', __DIR__ . '/');
define('DAY_IN_SECONDS', 86400);
function add_action(...$args): void {}
function add_filter(...$args): void {}
function add_shortcode(...$args): void {}
function wp_unslash($value) { return $value; }
function wp_salt(string $scheme): string { return 'local-renewal-fixture:' . $scheme; }
function get_option(string $key, $default = false) { return $GLOBALS['fixture_options'][$key] ?? $default; }
function update_option(string $key, $value, bool $autoload = false): bool
{
    $previous = get_option($key);
    $GLOBALS['fixture_option_writes'][] = [$key, $value];
    $GLOBALS['fixture_options'][$key] = $value;
    return (string) $previous !== (string) $value;
}

require dirname(__DIR__) . '/wp-content/mu-plugins/000-impactshop-owner-policy.php';
require dirname(__DIR__) . '/wp-content/mu-plugins/impactshop-identity-panel.php';

function check(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

final class RenewalFixtureDB
{
    public string $prefix = 'fixture_';
    public string $last_error = '';
    public array $steps = [];

    public function __construct(private string $mode) {}

    public function prepare(string $sql, ...$args): string { return vsprintf($sql, $args); }

    public function get_row(string $sql, $format = null): ?array
    {
        $this->last_error = '';
        if (str_starts_with($sql, 'SHOW TABLE STATUS')) {
            return ['Engine' => 'InnoDB'];
        }
        if (str_starts_with($sql, 'SELECT grant_hash, last_seen_at, state, created_at')) {
            $this->steps[] = 'authorize';
            if ($this->mode === 'unauthorized') {
                return null;
            }
            return ['grant_hash' => impactshop_identity_owner_hash(str_repeat('a', 64)), 'last_seen_at' => impactshop_identity_utc_sql(impactshop_identity_utc_now() - 301)];
        }
        check(str_starts_with($sql, 'SELECT last_seen_at, expires_at'), 'unexpected row query');
        $old = ['last_seen_at' => impactshop_identity_utc_sql(impactshop_identity_utc_now() - 301), 'expires_at' => impactshop_identity_utc_sql(impactshop_identity_utc_now() + DAY_IN_SECONDS)];
        if (!str_ends_with($sql, 'FOR UPDATE')) {
            $this->steps[] = 'prior';
            return $old;
        }
        $this->steps[] = 'lock';
        if ($this->mode === 'lock-missing') {
            return null;
        }
        if ($this->mode === 'zero-mismatch') {
            $old['last_seen_at'] = impactshop_identity_utc_sql(); // matching one column is insufficient
            return $old;
        }
        if (in_array($this->mode, ['normal', 'sql-error'], true)) {
            return $old;
        }
        return ['last_seen_at' => impactshop_identity_utc_sql(), 'expires_at' => impactshop_identity_utc_sql(impactshop_identity_utc_now() + (365 * DAY_IN_SECONDS))];
    }

    public function query(string $sql): int|false
    {
        $this->last_error = '';
        if (in_array($sql, ['START TRANSACTION', 'COMMIT', 'ROLLBACK'], true)) {
            $this->steps[] = $sql;
            return $sql === 'COMMIT' && $this->mode === 'commit-error' ? false : 0;
        }
        check(str_starts_with($sql, 'UPDATE '), 'unexpected SQL write');
        $this->steps[] = 'update';
        if (in_array($this->mode, ['sql-error', 'zero-with-error'], true)) {
            $this->last_error = 'fictional driver error';
            return $this->mode === 'sql-error' ? false : 0;
        }
        return $this->mode === 'normal' ? 1 : 0;
    }

    public function get_var(string $sql): string
    {
        check(str_starts_with($sql, 'SELECT COUNT(*)'), 'unexpected readback query');
        $this->steps[] = 'verify';
        return $this->mode === 'readback-mismatch' ? '0' : '1';
    }
}

define('ARRAY_A', 'ARRAY_A');
$_COOKIE['__Host-impactshop_owner'] = str_repeat('a', 64);
$log = tmpfile();
check(is_resource($log) && ini_set('error_log', stream_get_meta_data($log)['uri']) !== false, 'capture fixture log');

$authorized = ['authorize', 'prior', 'START TRANSACTION', 'lock'];
$verified = [...$authorized, 'update', 'verify'];
foreach ([
    'normal' => [true, false, [...$verified, 'COMMIT']],
    'same-second-race' => [true, false, [...$verified, 'COMMIT']],
    'zero-mismatch' => [false, true, [...$authorized, 'update', 'ROLLBACK']],
    'sql-error' => [false, true, [...$authorized, 'update', 'ROLLBACK']],
    'zero-with-error' => [false, true, [...$authorized, 'update', 'ROLLBACK']],
    'lock-missing' => [false, true, [...$authorized, 'ROLLBACK']],
    'readback-mismatch' => [false, true, [...$verified, 'ROLLBACK']],
    'commit-error' => [false, true, [...$verified, 'COMMIT', 'ROLLBACK']],
    'unauthorized' => [false, false, ['authorize']],
    'manual-lock' => [false, true, []],
] as $mode => [$allowed, $latched, $steps]) {
    $fixture_options = [IMPACTSHOP_OWNER_POLICY_SAFE_DISABLE_OPTION => (int) ($mode === 'manual-lock')];
    $fixture_option_writes = [];
    $wpdb = new RenewalFixtureDB($mode);
    check(impactshop_identity_owner_authorized('abc123def456') === $allowed, "$mode: owner decision");
    check(impactshop_owner_policy_safe_disabled() === $latched, "$mode: latch decision");
    check($wpdb->steps === $steps, "$mode: transactional trace");
    check(count($fixture_option_writes) === (int) ($latched && $mode !== 'manual-lock'), "$mode: option write count");
}

echo "Profile owner renewal and fail-closed controls: PASS\n";
