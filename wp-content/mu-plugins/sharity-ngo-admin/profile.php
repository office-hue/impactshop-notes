<?php

const SHARITY_NGO_ADMIN_PROFILE_TABLE = 'sharity_ngo_profile_draft';
const SHARITY_NGO_ADMIN_PROFILE_MAX_VERSION = 9007199254740991;

function sharity_ngo_admin_profile_fields($fields): ?array
{
    if (!is_array($fields) || count($fields) !== 4
        || !is_string($fields['introduction'] ?? null)
        || preg_match('/^.{0,2000}$/usD', $fields['introduction']) !== 1
        || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/', $fields['introduction']) !== 0
        || !is_array($fields['links'] ?? null) || !array_is_list($fields['links']) || count($fields['links']) > 3) {
        return null;
    }
    $https = static function ($value): bool {
        return is_string($value) && strlen($value) <= 500 && filter_var($value, FILTER_VALIDATE_URL) !== false
            && strtolower((string) parse_url($value, PHP_URL_SCHEME)) === 'https'
            && parse_url($value, PHP_URL_USER) === null && parse_url($value, PHP_URL_PASS) === null;
    };
    foreach (['logo_url', 'cover_url'] as $name) {
        if (($fields[$name] ?? null) !== '' && !$https($fields[$name] ?? null)) {
            return null;
        }
    }
    foreach ($fields['links'] as $link) {
        if (!$https($link)) {
            return null;
        }
    }
    return [
        'introduction' => $fields['introduction'], 'logo_url' => $fields['logo_url'],
        'cover_url' => $fields['cover_url'], 'links' => $fields['links'],
    ];
}

function sharity_ngo_admin_profile_production_target(): bool
{
    global $wpdb;
    return defined('DB_NAME') && DB_NAME === 'sharityh_wp1' && $wpdb->prefix === 'wp_'
        && wp_get_environment_type() === 'production'
        && rtrim((string) get_option('siteurl'), '/') === 'https://app.sharity.hu'
        && rtrim((string) get_option('home'), '/') === 'https://app.sharity.hu';
}

function sharity_ngo_admin_profile_pilot(): ?array
{
    if (get_option('sharity_ngo_admin_profile_pilot') !== '1' || !sharity_ngo_admin_profile_production_target()) {
        return null;
    }
    $pilot = sharity_ngo_admin_pilot_mode(get_option('sharity_ngo_admin_representation_enabled'));
    return ($pilot['phase'] ?? null) === 'request' ? $pilot['pairs'] : null;
}

/** @return array{int, string, 2?: array}|WP_REST_Response */
function sharity_ngo_admin_profile_scope(WP_REST_Request $request)
{
    $config = function_exists('sharity_ngo_preview_config') ? sharity_ngo_preview_config() : null;
    if ($config === null) {
        $pairs = sharity_ngo_admin_profile_pilot();
        if ($pairs === null) {
            return sharity_ngo_admin_error('profile_unavailable', 404);
        }
        $session = sharity_ngo_admin_owner_session($request);
        if ($session instanceof WP_REST_Response) {
            return $session;
        }
        $ngoId = sharity_ngo_admin_positive_id($request->get_url_params()['ngo_id'] ?? null);
        if ($ngoId === null) {
            return sharity_ngo_admin_error('invalid_ngo', 400);
        }
        if (!isset($pairs[$ngoId]) || !hash_equals($pairs[$ngoId], $session['subject_ref'])) {
            return sharity_ngo_admin_error('profile_unavailable', 404);
        }
        return [$ngoId, $session['subject_ref'], $session];
    }
    $subject = sharity_ngo_admin_subject($request);
    if ($subject instanceof WP_REST_Response) {
        return $subject;
    }
    if (!is_callable(['ImpactShop_Sharity_Web_Session', 'subject_ref_for_pseudo'])
        || !in_array($subject, array_map(['ImpactShop_Sharity_Web_Session', 'subject_ref_for_pseudo'], $config['owners']), true)) {
        return sharity_ngo_admin_error('representation_required', 403);
    }
    $ngoId = sharity_ngo_admin_positive_id($request->get_url_params()['ngo_id'] ?? null);
    if ($ngoId === null) {
        return sharity_ngo_admin_error('invalid_ngo', 400);
    }
    if (!in_array($ngoId, sharity_ngo_admin_profile_preview_ids(), true)) {
        return sharity_ngo_admin_error('profile_unavailable', 404);
    }
    return [$ngoId, $subject];
}

function sharity_ngo_admin_profile_ids($ids): array
{
    return is_array($ids) && array_is_list($ids) && count($ids) === 2 && is_int($ids[0]) && is_int($ids[1])
        && $ids[0] > 0 && $ids[1] > 0 && $ids[0] !== $ids[1] ? $ids : [];
}

function sharity_ngo_admin_profile_preview_ids(): array
{
    $settings = get_option('sharity_ngo_admin_preview_auth', []);
    return is_array($settings) ? sharity_ngo_admin_profile_ids($settings['ngo_ids'] ?? null) : [];
}

function sharity_ngo_admin_profile_route(WP_REST_Request $request): WP_REST_Response
{
    $scope = sharity_ngo_admin_profile_scope($request);
    if ($scope instanceof WP_REST_Response) {
        return $scope;
    }
    [$ngoId, $subject] = $scope;
    $session = $scope[2] ?? null;
    $writing = $request->get_method() === 'POST';
    if ($writing) {
        $input = strlen($request->get_body()) <= 16000 ? $request->get_json_params() : null;
        $expected = $input['version'] ?? null;
        $draft = sharity_ngo_admin_profile_fields($input['draft'] ?? null);
        if (!is_array($input) || count($input) !== 2 || !is_int($expected) || $expected < 0
            || $expected >= SHARITY_NGO_ADMIN_PROFILE_MAX_VERSION || $draft === null) {
            return sharity_ngo_admin_error('invalid_draft', 400);
        }
    }

    global $wpdb;
    $db = $wpdb->dbh;
    $profile = $wpdb->prefix . SHARITY_NGO_ADMIN_PROFILE_TABLE;
    $representation = $wpdb->prefix . SHARITY_NGO_ADMIN_REPRESENTATION_TABLE;
    $catalog = $wpdb->prefix . 'sharity_ngo_catalog';
    $inTransaction = false;
    try {
        if (!$db instanceof mysqli) {
            return sharity_ngo_admin_error('profile_unavailable', 503);
        }
        if ($writing) {
            $engines = $db->query($wpdb->prepare(
                "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()
                 AND TABLE_NAME IN (%s, %s, %s) AND ENGINE = 'InnoDB'", $profile, $representation, $catalog
            ));
            if (!$engines instanceof mysqli_result || (int) $engines->fetch_row()[0] !== 3 || !$db->begin_transaction()) {
                return sharity_ngo_admin_error('profile_unavailable', 503);
            }
            $inTransaction = true;
            if ($session !== null) {
                if (!is_string($session['pseudo_id'] ?? null)
                    || !is_callable(['ImpactShop_Sharity_Web_Session', 'owner_grant_active'])) {
                    return sharity_ngo_admin_error('profile_unavailable', 503);
                }
                $active = ImpactShop_Sharity_Web_Session::owner_grant_active(
                    $session['owner_grant_hash'], $session['pseudo_id'], true
                );
                if ($active === null || $db !== $wpdb->dbh) {
                    return sharity_ngo_admin_error('profile_unavailable', 503);
                }
                if (!$active) {
                    return sharity_ngo_admin_error('representation_required', 403);
                }
            }
        }

        // A locking read shares the same representation row as revoke and serializes
        // first-time saves for different representatives through the catalogue row.
        $lock = $writing ? ' FOR UPDATE' : '';
        $result = $db->query($wpdb->prepare(
            "SELECT d.version, d.payload FROM {$representation} r
             JOIN {$catalog} c ON c.sharity_ngo_id = r.ngo_id AND c.is_active = 1
             LEFT JOIN {$profile} d ON d.ngo_id = r.ngo_id
             WHERE r.ngo_id = %d AND r.subject_ref = %s AND r.open_slot = 1 AND r.state = 'active'" . $lock,
            $ngoId, $subject
        ));
        if (!$result instanceof mysqli_result) {
            return sharity_ngo_admin_error('profile_unavailable', 503);
        }
        $row = $result->fetch_assoc();
        if ($row === null) {
            return sharity_ngo_admin_error('representation_required', 403);
        }

        $version = (int) ($row['version'] ?? 0);
        $current = $version === 0
            ? ['introduction' => '', 'logo_url' => '', 'cover_url' => '', 'links' => []]
            : sharity_ngo_admin_profile_fields(json_decode($row['payload'], true, 16, JSON_THROW_ON_ERROR));
        if ($current === null || $version < 0 || $version > SHARITY_NGO_ADMIN_PROFILE_MAX_VERSION) {
            return sharity_ngo_admin_error('profile_unavailable', 503);
        }
        if (!$writing) {
            return sharity_ngo_admin_response(['ok' => true, 'ngo_id' => $ngoId, 'version' => $version, 'draft' => $current]);
        }
        if ($expected !== $version) {
            return sharity_ngo_admin_response([
                'ok' => false, 'error' => 'version_conflict', 'ngo_id' => $ngoId, 'version' => $version, 'draft' => $current,
            ], 409);
        }

        $payload = json_encode($draft, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        // Bind the payload on this connection without WordPress query filtering or reconnecting.
        if ($version === 0) {
            $statement = $db->prepare("INSERT INTO {$profile} (ngo_id, version, payload) VALUES (?, 1, ?)");
            $params = [$ngoId, $payload];
        } else {
            $statement = $db->prepare("UPDATE {$profile} SET version = version + 1, payload = ? WHERE ngo_id = ? AND version = ?");
            $params = [$payload, $ngoId, $version];
        }
        if (!$statement || !$statement->execute($params) || $statement->affected_rows !== 1 || !$db->commit()) {
            return sharity_ngo_admin_error('profile_unavailable', 503);
        }
        $inTransaction = false;
        return sharity_ngo_admin_response(['ok' => true, 'ngo_id' => $ngoId, 'version' => $version + 1, 'draft' => $draft]);
    } catch (Throwable $error) {
        return sharity_ngo_admin_error('profile_unavailable', 503);
    } finally {
        if ($inTransaction) {
            try {
                if (!$db->rollback()) {
                    error_log('ngo_admin_profile_rollback_unverified');
                }
            } catch (Throwable $error) {
                error_log('ngo_admin_profile_rollback_unverified');
            }
        }
    }
}

add_action('rest_api_init', static function (): void {
    if ((function_exists('sharity_ngo_preview_config') && sharity_ngo_preview_config() !== null)
        || sharity_ngo_admin_profile_pilot() !== null) {
        register_rest_route('sharity/v1', '/ngo-admin/profile/(?P<ngo_id>[1-9][0-9]*)', [
            'methods' => ['GET', 'POST'],
            'callback' => 'sharity_ngo_admin_profile_route',
            'permission_callback' => '__return_true',
        ]);
    }
});

function sharity_ngo_admin_profile_schema(): bool
{
    global $wpdb;
    $table = $wpdb->prefix . SHARITY_NGO_ADMIN_PROFILE_TABLE;
    $created = $wpdb->query("CREATE TABLE IF NOT EXISTS {$table} (
        ngo_id bigint unsigned NOT NULL PRIMARY KEY,
        version bigint unsigned NOT NULL,
        payload text NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $engine = $wpdb->get_var($wpdb->prepare(
        'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s', $table
    ));
    $columns = $wpdb->get_results("SHOW COLUMNS FROM {$table}", ARRAY_A);
    $signature = array_map(static function (array $column): array {
        return [$column['Field'], preg_replace('/^bigint\(\d+\)/', 'bigint', $column['Type']), $column['Null'], $column['Key']];
    }, $columns ?? []);
    if ($created === false || $engine !== 'InnoDB' || $wpdb->last_error !== '' || $signature !== [
        ['ngo_id', 'bigint unsigned', 'NO', 'PRI'], ['version', 'bigint unsigned', 'NO', ''], ['payload', 'text', 'NO', ''],
    ]) {
        return false;
    }
    return true;
}

if (defined('WP_CLI') && WP_CLI) {
    WP_CLI::add_command('sharity ngo-admin profile-schema', static function (array $args, array $options): void {
        global $wpdb;
        if ($args !== [] || !isset($options['apply']) || !defined('SHARITY_NGO_PREVIEW_WP_ROOT')
            || !defined('DB_NAME') || DB_NAME !== 'sharityh_ngo_stage' || $wpdb->prefix !== 'stg_'
            || rtrim((string) get_option('siteurl'), '/') !== SHARITY_NGO_PREVIEW_WP_ROOT) {
            WP_CLI::error('A profil sémája csak a dedikált stagingen és --apply kapcsolóval hozható létre.');
            return;
        }
        if (!sharity_ngo_admin_profile_schema()) {
            WP_CLI::error('A staging profil séma nem ellenőrizhető.');
            return;
        }
        WP_CLI::success('A staging profil séma ellenőrizve.');
    }, ['synopsis' => '[--apply]']);

    WP_CLI::add_command('sharity ngo-admin profile-pilot-schema', static function (array $args, array $options): void {
        if ($args !== [] || !isset($options['apply']) || get_current_user_id() < 1
            || !current_user_can('manage_options') || !sharity_ngo_admin_profile_production_target()
            || get_option('sharity_ngo_admin_profile_pilot', null) !== null
            || get_option('sharity_ngo_admin_preview_auth', null) !== null
            || get_option('sharity_ngo_admin_profile_publication_enabled') === '1') {
            WP_CLI::error('A privát profilséma csak a zárt éles piloton, jogosult operátorral készíthető elő.');
            return;
        }
        $pilot = sharity_ngo_admin_pilot_mode(get_option('sharity_ngo_admin_representation_enabled'));
        if (($pilot['phase'] ?? null) !== 'request') {
            WP_CLI::error('A két képviseleti kötés hiányzik.');
            return;
        }
        foreach ($pilot['pairs'] as $ngoId => $subject) {
            if ((sharity_ngo_admin_store_open($ngoId, $subject)['state'] ?? null) !== 'active') {
                WP_CLI::error('Mindkét képviseletnek aktívnak kell lennie.');
                return;
            }
        }
        if (!sharity_ngo_admin_profile_schema()) {
            WP_CLI::error('A privát profilséma nem ellenőrizhető.');
            return;
        }
        WP_CLI::success('A privát profilséma ellenőrizve. A szerkesztő zárva maradt.');
    }, ['synopsis' => '[--apply]']);
}
