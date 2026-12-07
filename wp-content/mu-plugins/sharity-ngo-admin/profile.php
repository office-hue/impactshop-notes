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

/** @return array{int, string}|WP_REST_Response Verified staging NGO and authenticated owner subject. */
function sharity_ngo_admin_profile_scope(WP_REST_Request $request)
{
    $config = function_exists('sharity_ngo_preview_config') ? sharity_ngo_preview_config() : null;
    if ($config === null) {
        return sharity_ngo_admin_error('profile_unavailable', 404);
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
    if (function_exists('sharity_ngo_preview_config') && sharity_ngo_preview_config() !== null) {
        register_rest_route('sharity/v1', '/ngo-admin/profile/(?P<ngo_id>[1-9][0-9]*)', [
            'methods' => ['GET', 'POST'],
            'callback' => 'sharity_ngo_admin_profile_route',
            'permission_callback' => '__return_true',
        ]);
    }
});

if (defined('WP_CLI') && WP_CLI) {
    WP_CLI::add_command('sharity ngo-admin profile-schema', static function (array $args, array $options): void {
        global $wpdb;
        if ($args !== [] || !isset($options['apply']) || !defined('SHARITY_NGO_PREVIEW_WP_ROOT')
            || !defined('DB_NAME') || DB_NAME !== 'sharityh_ngo_stage' || $wpdb->prefix !== 'stg_'
            || rtrim((string) get_option('siteurl'), '/') !== SHARITY_NGO_PREVIEW_WP_ROOT) {
            WP_CLI::error('A profil sémája csak a dedikált stagingen és --apply kapcsolóval hozható létre.');
            return;
        }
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
            WP_CLI::error('A staging profil séma nem ellenőrizhető.');
            return;
        }
        WP_CLI::success('A staging profil séma ellenőrizve.');
    }, ['synopsis' => '[--apply]']);
}
