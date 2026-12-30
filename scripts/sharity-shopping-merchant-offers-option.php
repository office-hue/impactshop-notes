<?php
declare(strict_types=1);

define('SHARITY_MERCHANT_OFFERS_OPERATOR', true);
require_once __DIR__ . '/../wp-content/mu-plugins/sharity-shopping-merchant-offers.php';

const SHARITY_MERCHANT_OFFERS_AFFILIATE_KEYS = [
    'schemaVersion', 'complete', 'checkedAt', 'validUntil', 'authorityExpiresAt', 'approvedSources', 'offers',
];

function sharity_merchant_catalog_json(array $payload): string
{
    $sort = static function (mixed $value) use (&$sort): mixed {
        if (!is_array($value)) { return $value; }
        if (!array_is_list($value)) { ksort($value, SORT_STRING); }
        return array_map($sort, $value);
    };
    return json_encode($sort($payload), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
}

function sharity_merchant_catalog_keys(array $row, array $fields): void
{
    if (count($row) !== count($fields) || array_diff($fields, array_keys($row))) {
        throw new RuntimeException('catalog_fields');
    }
}

/** The approval is provisioned by the WP operator, independently of the Sales file. */
function sharity_merchant_approval_file(string $path): array
{
    $parent = dirname($path);
    if ($path === '' || realpath($path) !== $path || !is_file($path) || is_link($path)
        || (fileperms($parent) & 0777) !== 0700 || (fileperms($path) & 0777) !== 0600
        || !function_exists('posix_geteuid') || fileowner($path) !== posix_geteuid()
        || fileowner($parent) !== posix_geteuid() || stat($path)['nlink'] !== 1) {
        throw new RuntimeException('catalog_approval_unavailable');
    }
    $bytes = file_get_contents($path, false, null, 0, 262145);
    if (!is_string($bytes) || strlen($bytes) > 262144) { throw new RuntimeException('catalog_approval_unavailable'); }
    $approval = json_decode($bytes, true, 32, JSON_THROW_ON_ERROR);
    if (!is_array($approval) || sharity_merchant_catalog_json($approval) !== $bytes) {
        throw new RuntimeException('catalog_approval_invalid');
    }
    return $approval;
}

function sharity_merchant_catalog_approval(string $path, array $package, int $now): array
{
    $approval = sharity_merchant_approval_file($path);
    $limit = sharity_shopping_merchant_offers_date($approval['approvedUntil'] ?? null);
    if ($limit === null || $limit <= $now || ($approval['mode'] ?? null) !== ($package['mode'] ?? null)
        || ($approval['sourceVersion'] ?? null) !== ($package['sourceVersion'] ?? null)
        || ($approval['periodEnd'] ?? null) !== ($package['periodEnd'] ?? null)
        || ($approval['sha256'] ?? null) !== hash('sha256', sharity_merchant_catalog_json($package))) {
        throw new RuntimeException('catalog_approval_mismatch');
    }
    if ($package['mode'] === 'snapshot' && (!is_string($approval['authorityVersion'] ?? null)
        || !preg_match('/\A[a-f0-9]{64}\z/', $approval['authorityVersion']))) {
        throw new RuntimeException('catalog_approval_invalid');
    }
    return $approval;
}

/** Partner authorisations must come from the operator, outside the Sales payload. */
function sharity_merchant_catalog_snapshot(array $input, ?array $prior, array $blocked, ?array $approval, int $now): array
{
    $expires = sharity_shopping_merchant_offers_date($approval['authorityExpiresAt'] ?? null);
    if ($expires === null || $expires <= $now || !is_array($approval['bindings'] ?? null)
        || !is_array($input['expectedSources']) || !array_is_list($input['expectedSources'])
        || !$input['expectedSources'] || $input['expectedSources'] !== ($approval['expectedSources'] ?? null)
        || !is_array($input['sources']) || !array_is_list($input['sources'])
        || !is_array($input['offers']) || !array_is_list($input['offers'])
        || !in_array($input['coverage'], ['complete', 'partial'], true)) {
        throw new RuntimeException('catalog_authority');
    }
    $sources = [];
    foreach ($input['sources'] as $row) {
        if (!is_array($row)) { throw new RuntimeException('catalog_source'); }
        sharity_merchant_catalog_keys($row, ['sourceKey','type','version','status','checkedAt','validUntil','count']);
        $key = $row['sourceKey'];
        $status = $row['status'];
        $old = is_string($key) ? ($prior['sources'][$key] ?? null) : null;
        if (!sharity_shopping_merchant_offers_key($key) || isset($sources[$key])
            || !in_array($row['type'], ['snapshot','newsletter'], true)
            || !in_array($status, ['complete','temporary','invalid','missing','revoked'], true)
            || !is_int($row['count']) || $row['count'] < 0
            || ($old !== null && $old['type'] !== $row['type'])
            || ($input['coverage'] === 'complete' && $status !== 'complete')) {
            throw new RuntimeException('catalog_source');
        }
        if ($row['checkedAt'] !== null) {
            $checked = sharity_shopping_merchant_offers_date($row['checkedAt']);
            $valid = sharity_shopping_merchant_offers_date($row['validUntil']);
            if ($checked === null || $valid === null || $row['checkedAt'] > $input['periodEnd']
                || $row['validUntil'] <= $input['periodEnd'] || !sharity_shopping_merchant_offers_key($row['version'])
                || !in_array($status, ['complete','temporary'], true)) {
                throw new RuntimeException('catalog_source_window');
            }
            if ($status === 'temporary' && (!$old || !in_array($old['status'], ['complete','temporary'], true)
                || $row['checkedAt'] !== $old['checkedAt'] || $row['version'] !== $old['version']
                || $row['validUntil'] !== $old['validUntil'] || $row['count'] > $old['count'])) {
                throw new RuntimeException('catalog_invalid_fallback');
            }
        } elseif ($status === 'complete' || $row['validUntil'] !== null || $row['version'] !== null || $row['count'] !== 0) {
            throw new RuntimeException('catalog_missing_source');
        }
        $sources[$key] = $row;
    }
    if (array_keys($sources) !== $input['expectedSources']) { throw new RuntimeException('catalog_inventory'); }
    $offers = [];
    $seen = [];
    $counts = [];
    foreach ($input['offers'] as $row) {
        if (!is_array($row)) { throw new RuntimeException('catalog_offer'); }
        $fields = ['id','merchantKey','merchantName','kind','benefitText','conditionsText','startsAt','endsAt',
            'sourceUrl','market','campaignId','bindingRef','redeemMode','sourceKeys'];
        if (($row['redeemMode'] ?? null) === 'code') { $fields[] = 'code'; }
        sharity_merchant_catalog_keys($row, $fields);
        foreach (['id','bindingRef','campaignId','merchantKey'] as $field) {
            if (!sharity_shopping_merchant_offers_key($row[$field])) { throw new RuntimeException('catalog_offer_key'); }
        }
        $binding = $approval['bindings'][$row['bindingRef']] ?? null;
        $host = $binding['host'] ?? null;
        if (!is_array($binding) || $row['merchantKey'] !== ($binding['merchantKey'] ?? null)
            || $row['merchantName'] !== ($binding['merchantName'] ?? null)
            || !sharity_shopping_merchant_offers_source_valid($row['sourceUrl'], $host)
            || !sharity_shopping_merchant_offers_text($row['merchantName'], 160)
            || !sharity_shopping_merchant_offers_text($row['benefitText'], 160)
            || !sharity_shopping_merchant_offers_text($row['conditionsText'], 600)
            || $row['market'] !== 'HU' || !in_array($row['kind'], ['coupon','sale','free_shipping'], true)
            || !in_array($row['redeemMode'], ['automatic','code'], true)
            || ($row['redeemMode'] === 'code' && (!sharity_shopping_merchant_offers_text($row['code'], 128)
                || ($binding['publicCode'] ?? false) !== true))
            || !is_array($row['sourceKeys']) || !array_is_list($row['sourceKeys']) || !$row['sourceKeys']
            || isset($seen[$row['id']]) || isset($blocked[sharity_merchant_catalog_campaign($row)])) {
            throw new RuntimeException('catalog_offer');
        }
        $start = sharity_shopping_merchant_offers_date($row['startsAt']);
        $end = sharity_shopping_merchant_offers_date($row['endsAt']);
        if ($start === null || $row['startsAt'] > $input['periodEnd']
            || ($row['endsAt'] !== null && ($end === null || $row['endsAt'] <= $input['periodEnd']))) {
            throw new RuntimeException('catalog_offer_window');
        }
        $seen[$row['id']] = true;
        $used = [];
        foreach ($row['sourceKeys'] as $key) {
            if (!is_string($key) || !isset($sources[$key]['checkedAt']) || isset($used[$key])
                || !in_array($key, $binding['sourceKeys'] ?? [], true)) { throw new RuntimeException('catalog_offer_source'); }
            $used[$key] = true;
            $counts[$key] = ($counts[$key] ?? 0) + 1;
            if ($counts[$key] > $sources[$key]['count']) { throw new RuntimeException('catalog_offer_count'); }
            if ($sources[$key]['status'] === 'temporary') {
                $match = false;
                foreach ($prior['offers'] as $previous) {
                    if ($previous['id'] !== $row['id'] || !in_array($key, $previous['sourceKeys'], true)) { continue; }
                    unset($previous['sourceKeys']);
                    $match = $previous === array_diff_key($row, ['sourceKeys'=>1]);
                    break;
                }
                if (!$match) { throw new RuntimeException('catalog_fallback_offer'); }
            }
        }
        $offers[] = $row;
    }
    return ['schemaVersion'=>2, 'periodEnd'=>$input['periodEnd'], 'coverage'=>$input['coverage'],
        'authorityExpiresAt'=>$approval['authorityExpiresAt'], 'authorityVersion'=>$approval['authorityVersion'] ?? null,
        'sources'=>$sources, 'offers'=>$offers];
}

function sharity_merchant_catalog_legacy(array $catalog, int $now): array
{
    $legacy = ['schemaVersion'=>1, 'complete'=>false, 'checkedAt'=>null, 'validUntil'=>null,
        'authorityExpiresAt'=>null, 'approvedSources'=>[], 'offers'=>[]];
    if (sharity_merchant_catalog_coverage($catalog, $now) !== 'complete' || count($catalog['offers']) > 50) {
        return $legacy;
    }
    $until = $catalog['authorityExpiresAt'];
    foreach ($catalog['sources'] as $source) {
        if ($source['status'] !== 'complete') { return $legacy; }
        $until = min($until, $source['validUntil']);
    }
    $offers = [];
    $approvals = [];
    foreach ($catalog['offers'] as $row) {
        if ($row['redeemMode'] !== 'automatic' || $row['endsAt'] === null) { return $legacy; }
        $offers[] = array_intersect_key($row, array_flip(['id','merchantKey','merchantName','kind','benefitText',
            'conditionsText','startsAt','endsAt','sourceUrl']));
        $approvals[$row['sourceUrl']] = ['merchantKey'=>$row['merchantKey'], 'merchantName'=>$row['merchantName'],
            'merchantHost'=>parse_url($row['sourceUrl'], PHP_URL_HOST), 'sourceUrl'=>$row['sourceUrl']];
    }
    $snapshot = ['schemaVersion'=>1, 'complete'=>true, 'checkedAt'=>$catalog['periodEnd'], 'validUntil'=>$until,
        'authorityExpiresAt'=>$catalog['authorityExpiresAt'], 'approvedSources'=>array_values($approvals), 'offers'=>$offers];
    return sharity_shopping_merchant_offers_project($snapshot, $now)['status'] === 'unavailable' ? $legacy : $snapshot;
}

function sharity_merchant_catalog_receive(array $before, array $input, int $now, ?array $approval): array
{
    $mode = $input['mode'] ?? null;
    $fields = ['schemaVersion', 'mode', 'sourceVersion', 'previousVersion', 'periodEnd', 'revocations'];
    if ($mode === 'snapshot') { $fields = array_merge($fields, ['coverage', 'expectedSources', 'sources', 'offers']); }
    sharity_merchant_catalog_keys($input, $fields);
    if (array_key_exists('catalog', $before) && !sharity_merchant_catalog_matches($before)) {
        throw new RuntimeException('catalog_invalid_preimage');
    }
    $prior = $before['catalog'] ?? null;
    $period = sharity_shopping_merchant_offers_date($input['periodEnd']);
    $version = $input['sourceVersion'];
    $sha = hash('sha256', sharity_merchant_catalog_json($input));
    unset($input['sourceVersion']);
    if ($input['schemaVersion'] !== 2 || !in_array($mode, ['snapshot', 'revoke'], true)
        || $period === null || $period > $now || $version !== hash('sha256', sharity_merchant_catalog_json($input))
        || !is_array($input['revocations']) || !array_is_list($input['revocations'])) {
        throw new RuntimeException('invalid_catalog');
    }
    if ($version === ($prior['sourceVersion'] ?? null) && $sha === ($prior['sha256'] ?? null)) {
        return $before;
    }
    if ($input['previousVersion'] !== ($prior['sourceVersion'] ?? null)
        || ($prior !== null && ($input['periodEnd'] < $prior['receivedThrough']
            || ($mode !== 'revoke' && $input['periodEnd'] === $prior['receivedThrough'])))) {
        throw new RuntimeException('catalog_predecessor');
    }
    $blocked = $prior['revocations'] ?? [];
    foreach ($input['revocations'] as $row) {
        if (!is_array($row)) { throw new RuntimeException('catalog_revocation'); }
        sharity_merchant_catalog_keys($row, ['merchantKey', 'market', 'campaignId', 'revokedAt']);
        $revoked = sharity_shopping_merchant_offers_date($row['revokedAt']);
        if ($revoked === null || $revoked > $period || $row['market'] !== 'HU'
            || !sharity_shopping_merchant_offers_key($row['merchantKey']) || !sharity_shopping_merchant_offers_key($row['campaignId'])) {
            throw new RuntimeException('catalog_revocation');
        }
        $key = sharity_merchant_catalog_campaign($row);
        if (!isset($blocked[$key]) || $row['revokedAt'] > $blocked[$key]) { $blocked[$key] = $row['revokedAt']; }
    }
    if ($mode === 'revoke') {
        if ($prior === null || !$input['revocations']) { throw new RuntimeException('catalog_missing_predecessor'); }
        // A withdrawal does not count as a new completed Sales round.
        $catalog = $prior;
        $catalog['offers'] = array_values(array_filter($prior['offers'], static fn($offer) =>
            !isset($blocked[sharity_merchant_catalog_campaign($offer)])));
    } else {
        $catalog = sharity_merchant_catalog_snapshot($input, $prior, $blocked, $approval, $now);
    }
    $catalog['revocations'] = $blocked;
    $catalog['sourceVersion'] = $version;
    $catalog['sha256'] = $sha;
    $catalog['receivedThrough'] = $input['periodEnd'];
    $legacy = sharity_merchant_catalog_legacy($catalog, $now);
    // Only the independently approved v1 predecessor may survive the first partial handoff.
    $carry = $prior === null && $mode === 'snapshot' && $catalog['coverage'] === 'partial'
        && ($approval['legacySha256'] ?? null) === hash('sha256', serialize($before));
    if ($prior === null && $mode === 'snapshot' && $catalog['coverage'] === 'partial' && !$carry
        && sharity_shopping_merchant_offers_project($before, $now)['status'] !== 'unavailable') {
        throw new RuntimeException('catalog_legacy_approval_required');
    }
    if ($carry || ($mode === 'revoke' && ($prior['legacyRetained'] ?? false) === true)) {
        $legacy = array_intersect_key($before, array_flip(SHARITY_MERCHANT_OFFERS_AFFILIATE_KEYS));
        if (sharity_shopping_merchant_offers_project($legacy, $now)['status'] !== 'unavailable') {
            $revokedMerchants = array_column($input['revocations'], 'merchantKey');
            $legacy['offers'] = array_values(array_filter($legacy['offers'],
                static fn($offer) => !in_array($offer['merchantKey'], $revokedMerchants, true)));
            $catalog['legacyRetained'] = true;
        } else {
            unset($catalog['legacyRetained']);
        }
    }
    unset($catalog['legacyDigest']);
    $catalog['legacyDigest'] = hash('sha256', serialize([$legacy, $catalog]));
    $after = $legacy + ['catalog' => $catalog];
    if (array_key_exists('editorialOffer', $before)) { $after['editorialOffer'] = $before['editorialOffer']; }
    return $after;
}

/** Renew only the independently approved v1 slice retained by a partial v2 import. */
function sharity_merchant_renew_v1(array $before, array $replacement, int $now, ?array $approval): array
{
    $catalog = $before['catalog'] ?? null;
    if (!sharity_merchant_catalog_matches($before) || ($catalog['legacyRetained'] ?? null) !== true
        || ($catalog['coverage'] ?? null) !== 'partial' || !is_array($catalog['revocations'] ?? null)) {
        throw new RuntimeException('renewal_predecessor_invalid');
    }
    $limit = sharity_shopping_merchant_offers_date($approval['approvedUntil'] ?? null);
    if (($approval['mode'] ?? null) !== 'renew-v1' || $limit === null || $limit <= $now
        || ($approval['beforeSha256'] ?? null) !== hash('sha256', serialize($before))
        || ($approval['sha256'] ?? null) !== hash('sha256', sharity_merchant_catalog_json($replacement))
        || !is_string($approval['authorityVersion'] ?? null)
        || !preg_match('/\A[a-f0-9]{64}\z/', $approval['authorityVersion'])) {
        throw new RuntimeException('renewal_approval_mismatch');
    }
    sharity_merchant_catalog_keys($replacement, SHARITY_MERCHANT_OFFERS_AFFILIATE_KEYS);
    $projected = sharity_shopping_merchant_offers_project($replacement, $now);
    if ($projected['status'] !== 'available' || count($projected['offers']) !== count($replacement['offers'])
        || $replacement['validUntil'] !== $projected['validUntil']
        || sharity_shopping_merchant_offers_date($before['checkedAt'] ?? null) === null
        || $replacement['checkedAt'] <= $before['checkedAt']) {
        throw new RuntimeException('renewal_snapshot_invalid');
    }
    $blocked = [];
    foreach ($catalog['revocations'] as $key => $revokedAt) {
        $parts = json_decode($key, true, 4, JSON_THROW_ON_ERROR);
        if (!is_array($parts) || !array_is_list($parts) || count($parts) !== 3
            || !sharity_shopping_merchant_offers_key($parts[0]) || $parts[1] !== 'HU'
            || !sharity_shopping_merchant_offers_key($parts[2])
            || sharity_shopping_merchant_offers_date($revokedAt) === null) {
            throw new RuntimeException('renewal_predecessor_invalid');
        }
        $blocked[$parts[0]] = true;
    }
    foreach ($replacement['offers'] as $offer) {
        if (isset($blocked[$offer['merchantKey']])) {
            throw new RuntimeException('renewal_revoked_merchant');
        }
    }
    $after = array_replace($before, $replacement);
    unset($catalog['legacyDigest']);
    $legacy = array_diff_key($after, ['catalog'=>1, 'editorialOffer'=>1]);
    $catalog['legacyDigest'] = hash('sha256', serialize([$legacy, $catalog]));
    $after['catalog'] = $catalog;
    if (!sharity_merchant_catalog_matches($after)) {
        throw new RuntimeException('catalog_readback_mismatch');
    }
    return $after;
}

function sharity_merchant_offers_option_compose(array $before, string $slice, ?array $replacement, int $now, ?array $approval = null): array
{
    if (($before['schemaVersion'] ?? null) !== 1) {
        throw new RuntimeException('unexpected_option_schema');
    }

    switch ($slice) {
        case 'catalog':
            if ($replacement === null) { throw new RuntimeException('invalid_catalog'); }
            return sharity_merchant_catalog_receive($before, $replacement, $now, $approval);
        case 'renew-v1':
            if ($replacement === null) { throw new RuntimeException('renewal_snapshot_invalid'); }
            return sharity_merchant_renew_v1($before, $replacement, $now, $approval);
        case 'affiliate':
            if (array_key_exists('catalog', $before)) { throw new RuntimeException('catalog_managed'); }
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
    ?string $expectedPlan = null,
    ?array $approval = null
): array {
    $before = @unserialize($row['option_value'], ['allowed_classes' => false]);
    if (!is_array($before) || serialize($before) !== $row['option_value']) {
        throw new RuntimeException('invalid_serialized_preimage');
    }
    $after = serialize(sharity_merchant_offers_option_compose($before, $slice, $replacement, $now, $approval));
    $receipt = [
        'optionId' => (int) $row['option_id'],
        'beforeSha256' => hash('sha256', $row['option_value']),
        'afterSha256' => hash('sha256', $after),
    ];
    if ($slice === 'renew-v1') {
        $receipt['approvalSha256'] = hash('sha256', sharity_merchant_catalog_json($approval));
        $receipt['sha256'] = hash('sha256', sharity_merchant_catalog_json($replacement));
    }
    if ($slice === 'catalog') {
        $state = unserialize($after, ['allowed_classes'=>false]);
        if (!sharity_merchant_catalog_matches($state) || $state['catalog']['sourceVersion'] !== $replacement['sourceVersion']
            || $state['catalog']['receivedThrough'] !== $replacement['periodEnd']
            || $state['catalog']['sha256'] !== hash('sha256', sharity_merchant_catalog_json($replacement))) {
            throw new RuntimeException('catalog_readback_mismatch');
        }
        $receipt['sourceVersion'] = $replacement['sourceVersion'];
        $receipt['periodEnd'] = $replacement['periodEnd'];
        $receipt['sha256'] = hash('sha256', sharity_merchant_catalog_json($replacement));
    }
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
    ?string $backupPath = null,
    ?array $approval = null
): array {
    $row = sharity_merchant_offers_option_read($db, $table);
    [$receipt, $after] = sharity_merchant_offers_option_plan($row, $target, $table, $slice, $replacement, $now, $expectedPlan, $approval);
    if ($receipt['beforeSha256'] === $receipt['afterSha256']) { return ['status' => 'unchanged'] + $receipt; }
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

/**
 * Only the trusted WP operator supplies the independently verified registry,
 * approval digest, target and private work directory. Sales supplies only the
 * canonical snapshot. No REST, schedule, approval issuance or other write mode.
 */
function sharity_merchant_renewal_check(
    array $row, array $snapshot, array $approval, array $registry, int $now
): bool {
    sharity_merchant_catalog_keys($approval, ['mode', 'approvedUntil', 'authorityVersion', 'beforeSha256', 'sha256']);
    sharity_merchant_catalog_keys($snapshot, SHARITY_MERCHANT_OFFERS_AFFILIATE_KEYS);
    $until = sharity_shopping_merchant_offers_date($approval['approvedUntil']);
    $checked = sharity_shopping_merchant_offers_date($snapshot['checkedAt']);
    $expires = sharity_shopping_merchant_offers_date($snapshot['validUntil']);
    $authorityEnd = sharity_shopping_merchant_offers_date($registry['authorityExpiresAt'] ?? null);
    if ($approval['mode'] !== 'renew-v1' || $until === null || $until <= $now
        || $checked === null || $checked > $now || $expires === null || $expires <= $now
        || $authorityEnd === null || $expires > $authorityEnd || $until > $expires
        || $snapshot['authorityExpiresAt'] !== $registry['authorityExpiresAt']
        || $approval['authorityVersion'] !== ($registry['authorityVersion'] ?? null)
        || !is_string($approval['authorityVersion']) || !preg_match('/\A[a-f0-9]{64}\z/', $approval['authorityVersion'])
        || $approval['sha256'] !== hash('sha256', sharity_merchant_catalog_json($snapshot))
        || !is_string($approval['beforeSha256']) || !preg_match('/\A[a-f0-9]{64}\z/', $approval['beforeSha256'])) {
        throw new RuntimeException('renewal_authority_invalid');
    }
    $before = @unserialize($row['option_value'], ['allowed_classes' => false]);
    if (!is_array($before) || serialize($before) !== $row['option_value']
        || !sharity_merchant_catalog_matches($before)
        || ($before['catalog']['legacyRetained'] ?? null) !== true || ($before['catalog']['coverage'] ?? null) !== 'partial') {
        throw new RuntimeException('renewal_predecessor_invalid');
    }
    $legacy = array_intersect_key($before, array_flip(SHARITY_MERCHANT_OFFERS_AFFILIATE_KEYS));
    $times = ['checkedAt' => true, 'validUntil' => true];
    if (sharity_merchant_catalog_json(array_diff_key($legacy, $times)) !== sharity_merchant_catalog_json(array_diff_key($snapshot, $times))
        || sharity_merchant_catalog_json($snapshot['approvedSources']) !== sharity_merchant_catalog_json($registry['approvedSources'] ?? [])
        || count($snapshot['approvedSources']) !== 2 || count($snapshot['offers']) !== 2
        || count(array_unique(array_column($snapshot['offers'], 'merchantKey'))) !== 2
        || array_column($snapshot['offers'], 'kind') !== ['sale', 'sale']) {
        throw new RuntimeException('renewal_scope_mismatch');
    }
    $projected = sharity_shopping_merchant_offers_project($snapshot, $now);
    if ($projected['status'] !== 'available' || count($projected['offers']) !== 2
        || $projected['validUntil'] !== $snapshot['validUntil']) {
        throw new RuntimeException('renewal_snapshot_invalid');
    }
    if (sharity_merchant_catalog_json($legacy) === sharity_merchant_catalog_json($snapshot)) {
        if (sharity_shopping_merchant_offers_public_projection($before, $now)['offers'] !== $projected['offers']) {
            throw new RuntimeException('renewal_replay_invalid');
        }
        return false;
    }
    if ($snapshot['checkedAt'] <= $before['checkedAt']) {
        throw new RuntimeException('renewal_snapshot_invalid');
    }
    if ($approval['beforeSha256'] !== hash('sha256', $row['option_value'])) {
        throw new RuntimeException('renewal_predecessor_changed');
    }
    return true;
}

/** One call per approved handoff, under the existing exclusive operator lock. */
function sharity_merchant_run_renewal(
    mysqli $db, string $target, string $inputPath, string $approvalPath, string $approvalSha256,
    array $registry, string $backupDirectory, int $now
): array {
    if (dirname($inputPath) === dirname($approvalPath) || dirname($inputPath) === $backupDirectory
        || dirname($approvalPath) === $backupDirectory
        || realpath($backupDirectory) !== $backupDirectory || !is_dir($backupDirectory)
        || fileowner($backupDirectory) !== posix_geteuid() || (fileperms($backupDirectory) & 0777) !== 0700) {
        throw new RuntimeException('renewal_private_paths');
    }
    $snapshot = sharity_merchant_approval_file($inputPath);
    $approval = sharity_merchant_approval_file($approvalPath);
    if (!hash_equals($approvalSha256, hash('sha256', sharity_merchant_catalog_json($approval)))) {
        throw new RuntimeException('renewal_approval_pin');
    }
    $row = sharity_merchant_offers_option_read($db, 'wp_options');
    if (!sharity_merchant_renewal_check($row, $snapshot, $approval, $registry, $now)) {
        return ['status' => 'unchanged', 'sha256' => $approval['sha256'], 'afterSha256' => hash('sha256', $row['option_value'])];
    }
    [$plan, $after] = sharity_merchant_offers_option_plan($row, $target, 'wp_options', 'renew-v1', $snapshot, $now, null, $approval);
    $backup = $backupDirectory . '/' . $plan['planSha256'] . '.prior';
    $receipt = sharity_merchant_offers_option_operation(
        $db, $target, 'wp_options', 'renew-v1', $snapshot, $now, $plan['planSha256'], $backup, $approval
    );
    $current = sharity_merchant_offers_option_read($db, 'wp_options');
    if ($receipt['status'] !== 'applied' || $current['option_value'] !== $after || $current['option_id'] !== $row['option_id']) {
        throw new RuntimeException('option_write_uncertain_readback_required');
    }
    return $receipt;
}

/** Operator-only recovery. Reject a newer publication, withdrawal or changed backup. */
function sharity_merchant_restore_renewal(mysqli $db, string $backupDirectory, array $receipt): void
{
    $plan = $receipt['planSha256'] ?? null;
    if (($receipt['status'] ?? null) !== 'applied' || !is_string($plan) || !preg_match('/\A[a-f0-9]{64}\z/', $plan)
        || realpath($backupDirectory) !== $backupDirectory || !is_dir($backupDirectory)
        || fileowner($backupDirectory) !== posix_geteuid() || (fileperms($backupDirectory) & 0777) !== 0700) {
        throw new RuntimeException('renewal_restore_scope');
    }
    $file = $backupDirectory . '/' . $plan . '.prior';
    if (!is_file($file) || is_link($file) || fileowner($file) !== posix_geteuid()
        || (fileperms($file) & 0777) !== 0600 || stat($file)['nlink'] !== 1) {
        throw new RuntimeException('renewal_restore_backup');
    }
    $prior = file_get_contents($file, false, null, 0, 262145);
    $current = sharity_merchant_offers_option_read($db, 'wp_options');
    if (!is_string($prior) || strlen($prior) > 262144 || hash('sha256', $prior) !== ($receipt['beforeSha256'] ?? null)
        || (int) $current['option_id'] !== ($receipt['optionId'] ?? null)
        || hash('sha256', $current['option_value']) !== ($receipt['afterSha256'] ?? null)) {
        throw new RuntimeException('renewal_restore_drift');
    }
    $db->execute_query("UPDATE wp_options SET option_value = ? WHERE option_id = ?
        AND BINARY option_name = BINARY ? AND BINARY autoload = 'off' AND BINARY option_value = BINARY ?",
        [$prior, $current['option_id'], SHARITY_SHOPPING_MERCHANT_OFFERS_OPTION, $current['option_value']]);
    if ($db->affected_rows !== 1 || sharity_merchant_offers_option_read($db, 'wp_options')['option_value'] !== $prior) {
        throw new RuntimeException('renewal_restore_unverified');
    }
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
        if (in_array($argv[2], ['catalog','renew-v1'], true) && (!is_array($replacement) || sharity_merchant_catalog_json($replacement) !== $input)) {
            throw new RuntimeException('invalid_catalog_bytes');
        }
        if ($replacement !== null && !is_array($replacement)) {
            throw new RuntimeException('invalid_replacement_input');
        }

        $now = time();
        $approval = match ($argv[2]) {
            'catalog' => sharity_merchant_catalog_approval((string) getenv('SHARITY_OFFERS_CATALOG_APPROVAL_FILE'), $replacement, $now),
            'renew-v1' => sharity_merchant_approval_file((string) getenv('SHARITY_OFFERS_RENEWAL_APPROVAL_FILE')),
            default => null,
        };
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
            $db, $host . ':' . $port . '/' . $database, $prefix . 'options', $argv[2], $replacement, $now,
            $argv[4] ?? null, $argv[5] ?? null, $approval
        ), JSON_THROW_ON_ERROR), "\n";
    } catch (Throwable $e) {
        $reason = $e instanceof RuntimeException && preg_match('/\A[a-z0-9_]+\z/', $e->getMessage())
            ? $e->getMessage() : 'option_operation_failed';
        fwrite(STDERR, json_encode(['status' => 'blocked', 'reason' => $reason]) . "\n");
        exit(1);
    }
}
