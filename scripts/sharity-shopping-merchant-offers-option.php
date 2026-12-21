<?php
declare(strict_types=1);

define('SHARITY_MERCHANT_OFFERS_OPERATOR', true);
require_once __DIR__ . '/../wp-content/mu-plugins/sharity-shopping-merchant-offers.php';

const SHARITY_MERCHANT_OFFERS_AFFILIATE_KEYS = [
    'schemaVersion', 'complete', 'checkedAt', 'validUntil', 'authorityExpiresAt', 'approvedSources', 'offers',
];

function sharity_merchant_offers_option_compose(array $before, string $slice, ?array $replacement, int $now): array
{
    if (($before['schemaVersion'] ?? null) !== 1) {
        throw new RuntimeException('unexpected_option_schema');
    }

    switch ($slice) {
        case 'affiliate':
            if ($replacement === null
                || count($replacement) !== count(SHARITY_MERCHANT_OFFERS_AFFILIATE_KEYS)
                || array_diff(SHARITY_MERCHANT_OFFERS_AFFILIATE_KEYS, array_keys($replacement))
                || sharity_shopping_merchant_offers_project($replacement, $now)['status'] === 'unavailable') {
                throw new RuntimeException('invalid_affiliate_snapshot');
            }
            return array_replace($before, $replacement);
        case 'editorial':
            if ($replacement === null) {
                unset($before['editorialOffer']);
                return $before;
            }
            $editorial = sharity_shopping_merchant_offers_editorial($replacement, $now);
            if ($editorial === null) {
                throw new RuntimeException('invalid_editorial_offer');
            }
            $before['editorialOffer'] = $editorial;
            return $before;
        default:
            throw new RuntimeException('invalid_slice');
    }
}

function sharity_merchant_offers_option_read(mysqli $db, string $table): array
{
    if (!preg_match('/\A[a-zA-Z0-9_]+_options\z/', $table)) {
        throw new RuntimeException('invalid_options_table');
    }
    $result = $db->execute_query("SELECT option_id, option_name, option_value, autoload FROM `{$table}` WHERE option_name = ?", [
        SHARITY_SHOPPING_MERCHANT_OFFERS_OPTION,
    ]);
    $row = $result->fetch_assoc();
    if ($result->num_rows !== 1 || $row['option_name'] !== SHARITY_SHOPPING_MERCHANT_OFFERS_OPTION
        || $row['autoload'] !== 'off') {
        throw new RuntimeException('unexpected_option_preimage');
    }
    return $row;
}

function sharity_merchant_offers_option_plan(
    array $row,
    string $target,
    string $table,
    string $slice,
    ?array $replacement,
    int $now,
    ?string $expectedPlan = null
): array {
    $before = @unserialize($row['option_value'], ['allowed_classes' => false]);
    if (!is_array($before) || serialize($before) !== $row['option_value']) {
        throw new RuntimeException('invalid_serialized_preimage');
    }
    $after = serialize(sharity_merchant_offers_option_compose($before, $slice, $replacement, $now));
    $receipt = [
        'optionId' => (int) $row['option_id'],
        'beforeSha256' => hash('sha256', $row['option_value']),
        'afterSha256' => hash('sha256', $after),
    ];
    $receipt['planSha256'] = hash('sha256', json_encode([$target, $table, $slice, $receipt], JSON_THROW_ON_ERROR));
    if ($expectedPlan !== null && !hash_equals($receipt['planSha256'], $expectedPlan)) {
        throw new RuntimeException('option_plan_drift');
    }
    return [$receipt, $after];
}

function sharity_merchant_offers_option_operation(
    mysqli $db,
    string $target,
    string $table,
    string $slice,
    ?array $replacement,
    int $now,
    ?string $expectedPlan = null,
    ?string $backupPath = null
): array {
    $row = sharity_merchant_offers_option_read($db, $table);
    [$receipt, $after] = sharity_merchant_offers_option_plan($row, $target, $table, $slice, $replacement, $now, $expectedPlan);
    if ($expectedPlan === null) {
        return ['status' => 'planned'] + $receipt;
    }
    if ($backupPath === null) {
        throw new RuntimeException('option_backup_unavailable');
    }
    if ($row['option_value'] === $after) {
        return ['status' => 'unchanged'] + $receipt;
    }

    $oldUmask = umask(0077);
    try {
        $backup = @fopen($backupPath, 'xb');
    } finally {
        umask($oldUmask);
    }
    if ($backup === false) {
        throw new RuntimeException('option_backup_unavailable');
    }
    $bytes = fwrite($backup, $row['option_value']);
    $closed = fclose($backup);
    if ($bytes !== strlen($row['option_value']) || !$closed
        || (fileperms($backupPath) & 0777) !== 0600 || hash_file('sha256', $backupPath) !== $receipt['beforeSha256']) {
        throw new RuntimeException('option_backup_unverified');
    }

    try {
        $db->execute_query(
            "UPDATE `{$table}` SET option_value = ? WHERE option_id = ?
                AND BINARY option_name = BINARY ? AND BINARY autoload = 'off' AND BINARY option_value = BINARY ?",
            [$after, $row['option_id'], SHARITY_SHOPPING_MERCHANT_OFFERS_OPTION, $row['option_value']]
        );
    } catch (mysqli_sql_exception $e) {
        throw new RuntimeException('option_write_uncertain_readback_required', 0, $e);
    }
    if ($db->affected_rows !== 1) {
        throw new RuntimeException('option_compare_and_swap_conflict');
    }
    try {
        $current = sharity_merchant_offers_option_read($db, $table);
    } catch (Throwable $e) {
        throw new RuntimeException('option_write_uncertain_readback_required', 0, $e);
    }
    if ($current['option_id'] !== $row['option_id'] || $current['option_value'] !== $after) {
        throw new RuntimeException('option_write_uncertain_readback_required');
    }
    return ['status' => 'applied'] + $receipt;
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    try {
        $mode = $argv[1] ?? '';
        if (!(($mode === 'plan' && $argc === 4) || ($mode === 'apply' && $argc === 6))) {
            throw new RuntimeException('invalid_command');
        }
        $input = @file_get_contents($argv[3], false, null, 0, 262145);
        if (!is_string($input) || strlen($input) > 262144) {
            throw new RuntimeException('invalid_replacement_input');
        }
        $replacement = json_decode($input, true, 32, JSON_THROW_ON_ERROR);
        if ($replacement !== null && !is_array($replacement)) {
            throw new RuntimeException('invalid_replacement_input');
        }

        $host = getenv('SHARITY_OFFERS_DB_HOST');
        $user = getenv('SHARITY_OFFERS_DB_USER');
        $password = getenv('SHARITY_OFFERS_DB_PASSWORD');
        $database = getenv('SHARITY_OFFERS_DB_NAME');
        $prefix = getenv('SHARITY_OFFERS_DB_PREFIX');
        $port = filter_var(getenv('SHARITY_OFFERS_DB_PORT'), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 65535],
        ]);
        if (!$host || !$user || $password === false || !$database || !$prefix || $port === false) {
            throw new RuntimeException('protected_connection_environment_required');
        }
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        $db = new mysqli($host, $user, $password, $database, $port);
        $db->set_charset('utf8mb4');
        echo json_encode(sharity_merchant_offers_option_operation(
            $db, $host . ':' . $port . '/' . $database, $prefix . 'options', $argv[2], $replacement, time(),
            $argv[4] ?? null, $argv[5] ?? null
        ), JSON_THROW_ON_ERROR), "\n";
    } catch (Throwable $e) {
        $reason = $e instanceof RuntimeException && preg_match('/\A[a-z0-9_]+\z/', $e->getMessage())
            ? $e->getMessage() : 'option_operation_failed';
        fwrite(STDERR, json_encode(['status' => 'blocked', 'reason' => $reason]) . "\n");
        exit(1);
    }
}
