<?php

function sharity_ngo_admin_advice_delivery_tables(): array
{
    global $wpdb;
    return [
        'reviews' => $wpdb->prefix . 'sharity_ngo_advice_reviews',
        'outbox' => $wpdb->prefix . 'sharity_ngo_advice_outbox',
    ];
}

function sharity_ngo_admin_advice_delivery_schema_apply(): void
{
    $db = sharity_ngo_admin_advice_db();
    ['reviews' => $reviews, 'outbox' => $outbox] = sharity_ngo_admin_advice_delivery_tables();
    if (!$db->query("CREATE TABLE IF NOT EXISTS {$reviews} (
        case_id char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        revision int unsigned NOT NULL,
        digest char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        payload mediumtext NOT NULL,
        state varchar(12) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        reviewer_id bigint unsigned NULL,
        decided_at datetime NULL,
        PRIMARY KEY (case_id, revision)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4")
        || !$db->query("CREATE TABLE IF NOT EXISTS {$outbox} (
        case_id char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
        revision int unsigned NOT NULL,
        contact_binding char(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
        state varchar(12) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        delivered_at datetime NOT NULL,
        attempted_at datetime NULL,
        KEY pending_mail (state, delivered_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=ascii COLLATE=ascii_bin")) {
        throw new RuntimeException('Advice delivery schema unavailable.');
    }
    sharity_ngo_admin_advice_check_engines($db, [$reviews, $outbox]);
    foreach ([$reviews => ['case_id', 'revision'], $outbox => ['case_id']] as $table => $columns) {
        $index = sharity_ngo_admin_advice_rows($db, "SHOW INDEX FROM {$table} WHERE Key_name = 'PRIMARY'");
        if (array_column($index, 'Column_name') !== $columns) {
            throw new RuntimeException('Advice delivery key could not be verified.');
        }
    }
}

function sharity_ngo_admin_advice_delivery_transaction(string $id, callable $action, ?int $ngoId = null): array
{
    $config = sharity_ngo_admin_advice_config();
    if ($config === null || get_option('sharity_ngo_admin_advice_review_enabled') !== '1') {
        return ['status' => 'disabled'];
    }
    if (!preg_match('/\A[a-f0-9]{32}\z/', $id)) {
        return ['status' => 'not_found'];
    }
    if (!function_exists('impactshop_identity_grant_storage_ready') || !impactshop_identity_grant_storage_ready()) {
        return ['status' => 'unavailable'];
    }
    $db = sharity_ngo_admin_advice_db();
    $tables = sharity_ngo_admin_advice_tables() + sharity_ngo_admin_advice_delivery_tables();
    $grants = impactshop_identity_owner_grant_table();
    global $wpdb;
    $options = $wpdb->options;
    foreach ([$grants, $options] as $table) {
        if (!is_string($table) || preg_match('/\A[A-Za-z0-9_]+\z/', $table) !== 1) {
            throw new RuntimeException('Invalid advice authority table.');
        }
    }
    sharity_ngo_admin_advice_check_engines($db, [...array_values($tables), $grants, $options]);
    return sharity_ngo_admin_advice_transaction($db, static function (mysqli $db) use ($id, $tables, $grants, $options, $config, $action, $ngoId): array {
        // Acquire locks in the same order as intake: owner grant, representation, case.
        $binding = sharity_ngo_admin_advice_rows($db, "SELECT ngo_id, representation_id, grant_hash FROM {$tables['cases']} WHERE id = ?", [$id])[0] ?? null;
        if ($binding === null || ($ngoId !== null && (int) $binding['ngo_id'] !== $ngoId)
            || !in_array([(int) $binding['ngo_id'], (int) $binding['representation_id']], $config['participants'], true)) {
            return ['status' => 'not_found'];
        }
        $grant = sharity_ngo_admin_advice_rows($db, "SELECT grant_hash, expires_at FROM {$grants}
            WHERE grant_hash = ? AND state = 'active' AND revoked_at IS NULL AND expires_at > UTC_TIMESTAMP() FOR UPDATE",
            [$binding['grant_hash']]);
        $representation = sharity_ngo_admin_advice_rows($db, "SELECT r.id FROM {$tables['representation']} r
            JOIN {$tables['catalog']} c ON c.sharity_ngo_id = r.ngo_id AND c.is_active = 1
            WHERE r.id = ? AND r.ngo_id = ? AND r.state = 'active' AND r.open_slot = 1 FOR UPDATE",
            [$binding['representation_id'], $binding['ngo_id']]);
        if (count($grant) !== 1 || count($representation) !== 1) {
            return ['status' => 'not_found'];
        }
        $case = sharity_ngo_admin_advice_rows($db, "SELECT id, ngo_id, representation_id, state, grant_hash
            FROM {$tables['cases']} WHERE id = ? FOR UPDATE", [$id])[0] ?? null;
        if ($case === null || $case['state'] === 'draft' || (int) $case['ngo_id'] !== (int) $binding['ngo_id']
            || (int) $case['representation_id'] !== (int) $binding['representation_id']
            || !hash_equals($binding['grant_hash'], $case['grant_hash'])) {
            return ['status' => 'not_found'];
        }
        $lockedConfig = sharity_ngo_admin_advice_normalize_config(
            sharity_ngo_admin_advice_persisted_option($db, $options, 'sharity_ngo_admin_advice'),
            sharity_ngo_admin_advice_persisted_option($db, $options, 'sharity_ngo_admin_representation_enabled')
        );
        if ($lockedConfig === null || sharity_ngo_admin_advice_persisted_option($db, $options, 'sharity_ngo_admin_advice_review_enabled') !== '1') {
            return ['status' => 'disabled'];
        }
        if (!in_array([(int) $case['ngo_id'], (int) $case['representation_id']], $lockedConfig['participants'], true)) {
            return ['status' => 'not_found'];
        }
        $case['grant_expires_at'] = $grant[0]['expires_at'];
        return $action($db, $tables, $case, $options);
    });
}

function sharity_ngo_admin_advice_persisted_option(mysqli $db, string $table, string $name): mixed
{
    // Lock the persisted setting on the transaction's connection, not the WP option cache.
    $row = sharity_ngo_admin_advice_rows($db, "SELECT option_value FROM {$table}
        WHERE option_name = ? FOR UPDATE", [$name])[0] ?? null;
    $value = $row['option_value'] ?? null;
    return is_string($value) && str_starts_with($value, 'a:') ? @unserialize($value, ['allowed_classes' => false]) : $value;
}

function sharity_ngo_admin_advice_contact(mysqli $db, string $table, int $representation): ?array
{
    $contacts = sharity_ngo_admin_advice_persisted_option($db, $table, 'sharity_ngo_admin_advice_contacts');
    $entry = is_array($contacts) ? ($contacts[$representation] ?? null) : null;
    $address = is_array($entry) ? ($entry['email'] ?? null) : null;
    $version = is_array($entry) ? ($entry['version'] ?? null) : null;
    if (!is_string($address) || strlen($address) > 254 || !filter_var($address, FILTER_VALIDATE_EMAIL)
        || !is_int($version) || $version < 1 || !is_int($entry['verified_by'] ?? null) || $entry['verified_by'] < 1
        || !is_int($entry['verified_at'] ?? null) || $entry['verified_at'] <= 0 || $entry['verified_at'] > time()) {
        return null;
    }
    return ['email' => $address, 'binding' => hash('sha256', $representation . ':' . $version . ':' . $address)];
}

/** Trusted coordinator call. The approval digest and revision come from the persisted decision. */
function sharity_ngo_admin_advice_publish(string $id, int $revision, string $digest, ?int $ngoId = null): array
{
    return sharity_ngo_admin_advice_delivery_transaction($id, static function (mysqli $db, array $tables, array $case, string $options) use ($id, $revision, $digest): array {
        $review = sharity_ngo_admin_advice_latest_review($db, $tables['reviews'], $id);
        if ($review === null || (int) $review['revision'] !== $revision || !hash_equals($review['digest'], $digest)
            || !hash_equals($digest, hash('sha256', $review['payload']))) {
            return ['status' => 'conflict'];
        }
        if ($case['state'] === 'delivered' && $review['state'] === 'delivered') {
            return ['status' => 'delivered'];
        }
        if ($case['state'] !== 'submitted' || $review['state'] !== 'approved') {
            return ['status' => 'conflict'];
        }
        $contact = sharity_ngo_admin_advice_contact($db, $options, (int) $case['representation_id']);
        if (!sharity_ngo_admin_advice_approval_fresh($db, $options, $review)) {
            return ['status' => 'expired'];
        }
        $insert = sharity_ngo_admin_advice_query($db, "INSERT INTO {$tables['outbox']}
            (case_id, revision, contact_binding, state, delivered_at)
            SELECT ?, ?, ?, ?, UTC_TIMESTAMP()
            WHERE ? BETWEEN UTC_TIMESTAMP() - INTERVAL 5 MINUTE AND UTC_TIMESTAMP() AND ? > UTC_TIMESTAMP()",
            [$id, $revision, $contact['binding'] ?? null, $contact === null ? 'suppressed' : 'pending',
                $review['decided_at'], $case['grant_expires_at']]);
        if ($insert->affected_rows !== 1) {
            return ['status' => 'expired'];
        }
        sharity_ngo_admin_advice_query($db, "UPDATE {$tables['reviews']} SET state = 'delivered' WHERE case_id = ? AND revision = ?", [$id, $revision]);
        sharity_ngo_admin_advice_query($db, "UPDATE {$tables['cases']} SET state = 'delivered' WHERE id = ?", [$id]);
        return ['status' => 'delivered'];
    }, $ngoId);
}

/** Only delivered responses are exposed to the already-authorized NGO reader. */
function sharity_ngo_admin_advice_delivered_answer(mysqli $db, string $id): array
{
    ['reviews' => $reviews, 'outbox' => $outbox] = sharity_ngo_admin_advice_delivery_tables();
    $row = sharity_ngo_admin_advice_rows($db, "SELECT r.payload, r.digest, o.delivered_at FROM {$outbox} o
        JOIN {$reviews} r ON r.case_id = o.case_id AND r.revision = o.revision AND r.state = 'delivered'
        WHERE o.case_id = ?", [$id])[0] ?? null;
    if ($row === null || !hash_equals($row['digest'], hash('sha256', $row['payload']))) {
        throw new RuntimeException('Delivered advice version unavailable.');
    }
    $payload = json_decode($row['payload'], true, 16, JSON_THROW_ON_ERROR);
    return ['text' => $payload['answer'], 'sources' => $payload['sources'], 'delivered_at' => $row['delivered_at']];
}

/** Attempt one pending notice. The injected transport is restricted to tests and trusted callers. */
function sharity_ngo_admin_advice_send_notice(string $id, ?callable $transport = null): string
{
    if (get_option('sharity_ngo_admin_advice_mail_enabled') !== '1') {
        return 'disabled';
    }
    $claim = sharity_ngo_admin_advice_delivery_transaction($id, static function (mysqli $db, array $tables, array $case, string $options) use ($id): array {
        if (sharity_ngo_admin_advice_persisted_option($db, $options, 'sharity_ngo_admin_advice_mail_enabled') !== '1') {
            return ['status' => 'disabled'];
        }
        $notice = sharity_ngo_admin_advice_rows($db, "SELECT state, revision, contact_binding FROM {$tables['outbox']} WHERE case_id = ? FOR UPDATE", [$id])[0] ?? null;
        if ($case['state'] !== 'delivered' || $notice === null || $notice['state'] !== 'pending') {
            return ['status' => $notice['state'] ?? 'not_found'];
        }
        $review = sharity_ngo_admin_advice_latest_review($db, $tables['reviews'], $id);
        if ($review === null || $review['state'] !== 'delivered' || (int) $review['revision'] !== (int) $notice['revision']
            || !hash_equals($review['digest'], hash('sha256', $review['payload']))) {
            return ['status' => 'conflict'];
        }
        $contact = sharity_ngo_admin_advice_contact($db, $options, (int) $case['representation_id']);
        if ($contact === null || !hash_equals($notice['contact_binding'] ?? '', $contact['binding'])) {
            sharity_ngo_admin_advice_query($db, "UPDATE {$tables['outbox']} SET state = 'suppressed' WHERE case_id = ?", [$id]);
            return ['status' => 'suppressed'];
        }
        // Once committed this slot is never automatically claimable again, including after process death.
        sharity_ngo_admin_advice_query($db, "UPDATE {$tables['outbox']} SET state = 'attempted', attempted_at = UTC_TIMESTAMP() WHERE case_id = ?", [$id]);
        return ['status' => 'claimed'];
    });
    if ($claim['status'] !== 'claimed') {
        return $claim['status'];
    }
    // Claim commits before the side effect, so a failed readback or crash can never
    // make an attempt pending again. The second transaction serializes the start
    // of transport with revocation, contact replacement and a mail OFF change.
    $result = sharity_ngo_admin_advice_delivery_transaction($id, static function (mysqli $db, array $tables, array $case, string $options) use ($id, $transport): array {
        $notice = sharity_ngo_admin_advice_rows($db, "SELECT state, contact_binding FROM {$tables['outbox']}
            WHERE case_id = ? FOR UPDATE", [$id])[0] ?? null;
        if ($case['state'] !== 'delivered' || ($notice['state'] ?? null) !== 'attempted') {
            return ['status' => 'conflict'];
        }
        $enabled = sharity_ngo_admin_advice_persisted_option($db, $options, 'sharity_ngo_admin_advice_mail_enabled') === '1';
        $contact = sharity_ngo_admin_advice_contact($db, $options, (int) $case['representation_id']);
        $state = 'suppressed';
        if ($enabled && $contact !== null && hash_equals($notice['contact_binding'] ?? '', $contact['binding'])) {
            $send = $transport ?? 'wp_mail';
            try {
                $accepted = $send($contact['email'], 'Válasz érkezett a Civil Adminban', "A válasz a bejelentkezést kérő Civil Admin felületen olvasható.\n\nhttps://sharity.hu/ngo-admin",
                    ['Content-Type: text/plain; charset=UTF-8', 'Auto-Submitted: auto-generated']) === true;
            } catch (Throwable $failure) {
                $accepted = false;
            }
            $state = $accepted ? 'accepted' : 'ambiguous';
        }
        sharity_ngo_admin_advice_query($db, "UPDATE {$tables['outbox']} SET state = ? WHERE case_id = ? AND state = 'attempted'", [$state, $id]);
        return ['status' => $state];
    });
    return $result['status'];
}

if (defined('WP_CLI') && WP_CLI) {
    WP_CLI::add_command('sharity ngo-admin advice-delivery-schema', static function (array $args, array $options): void {
        if ($args !== [] || !isset($options['apply'])) {
            WP_CLI::error('Add meg a --apply kapcsolót.');
        }
        sharity_ngo_admin_advice_delivery_schema_apply();
        WP_CLI::success('Az ügyátadási séma ellenőrizve.');
    }, ['synopsis' => '[--apply]']);
}
