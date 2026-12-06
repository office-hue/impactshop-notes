<?php

const SHARITY_NGO_ADMIN_PUBLICATION_TABLE = 'sharity_ngo_profile_publication';

function sharity_ngo_admin_publication_stage(): bool
{
    global $wpdb;
    return defined('SHARITY_NGO_PREVIEW_WP_ROOT') && defined('DB_NAME') && DB_NAME === 'sharityh_ngo_stage'
        && $wpdb->prefix === 'stg_' && rtrim((string) get_option('siteurl'), '/') === SHARITY_NGO_PREVIEW_WP_ROOT;
}

function sharity_ngo_admin_publication_ids(): array
{
    return sharity_ngo_admin_publication_stage()
        ? sharity_ngo_admin_profile_ids(get_option('sharity_ngo_admin_profile_publication_ngo_ids')) : [];
}

function sharity_ngo_admin_publication_enabled(): bool
{
    return get_option('sharity_ngo_admin_profile_publication_enabled') === '1';
}

function sharity_ngo_admin_publication_slug($slug): bool
{
    return is_string($slug) && strlen($slug) <= 191
        && preg_match('/^(?:[a-z0-9]|%[0-9a-f]{2})+(?:-(?:[a-z0-9]|%[0-9a-f]{2})+)*$/D', $slug) === 1;
}

function sharity_ngo_admin_publication_approved_slug(string $slug): bool
{
    if (!is_callable(['ImpactShop_NGO_Card_API', 'get_approved_slug_records'])) {
        throw new RuntimeException('Approved NGO card registry unavailable.');
    }
    return isset(ImpactShop_NGO_Card_API::get_approved_slug_records()[$slug])
        && (bool) apply_filters('impactshop_ngo_card_allow_slug', true, $slug);
}

function sharity_ngo_admin_publication_tables(): array
{
    global $wpdb;
    return [
        'catalog' => $wpdb->prefix . 'sharity_ngo_catalog',
        'representation' => $wpdb->prefix . SHARITY_NGO_ADMIN_REPRESENTATION_TABLE,
        'draft' => $wpdb->prefix . SHARITY_NGO_ADMIN_PROFILE_TABLE,
        'publication' => $wpdb->prefix . SHARITY_NGO_ADMIN_PUBLICATION_TABLE,
    ];
}

function sharity_ngo_admin_publication_db(): mysqli
{
    global $wpdb;
    $db = $wpdb->dbh;
    if (!$db instanceof mysqli) {
        throw new RuntimeException('Publication database connection unavailable.');
    }
    return $db;
}

function sharity_ngo_admin_publication_query(mysqli $db, string $sql, array $params = []): mysqli_stmt
{
    $statement = $db->prepare($sql);
    if (!$statement || !$statement->execute($params)) {
        throw new RuntimeException('Publication statement failed.');
    }
    return $statement;
}

function sharity_ngo_admin_publication_row(mysqli $db, string $sql, array $params): ?array
{
    $result = sharity_ngo_admin_publication_query($db, $sql, $params)->get_result();
    if (!$result instanceof mysqli_result) {
        throw new RuntimeException('Publication result unavailable.');
    }
    return $result->fetch_assoc();
}

function sharity_ngo_admin_publication_write(callable $change): array
{
    $db = sharity_ngo_admin_publication_db();
    $tables = sharity_ngo_admin_publication_tables();
    $engines = sharity_ngo_admin_publication_row($db,
        "SELECT COUNT(*) AS count FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()
         AND TABLE_NAME IN (?, ?, ?, ?) AND ENGINE = 'InnoDB'", array_values($tables));
    if ((int) ($engines['count'] ?? 0) !== count($tables) || !$db->begin_transaction()) {
        throw new RuntimeException('Publication transaction unavailable.');
    }
    $committed = false;
    try {
        $result = $change($db, $tables);
        $committed = $db->commit();
        if (!$committed) {
            throw new RuntimeException('Publication commit unverified.');
        }
        return $result;
    } finally {
        if (!$committed) {
            try {
                if (!$db->rollback()) {
                    error_log('ngo_admin_publication_rollback_unverified');
                }
            } catch (Throwable $error) {
                error_log('ngo_admin_publication_rollback_unverified');
            }
        }
    }
}

/** Lock the same representation, catalogue and draft rows as a profile save, before the publication row. */
function sharity_ngo_admin_publication_draft(mysqli $db, array $tables, int $ngoId, $owner, bool $lock): ?array
{
    $ownerColumn = is_int($owner) ? 'r.id' : 'r.subject_ref';
    return sharity_ngo_admin_publication_row($db,
        "SELECT r.id AS representation_id, c.slug, d.version, d.payload FROM {$tables['representation']} r
         JOIN {$tables['catalog']} c ON c.sharity_ngo_id = r.ngo_id AND c.is_active = 1
         LEFT JOIN {$tables['draft']} d ON d.ngo_id = r.ngo_id
         WHERE r.ngo_id = ? AND {$ownerColumn} = ? AND r.open_slot = 1 AND r.state = 'active'"
        . ($lock ? ' FOR UPDATE' : ''), [$ngoId, $owner]);
}

function sharity_ngo_admin_publication_submit(WP_REST_Request $request): WP_REST_Response
{
    $scope = sharity_ngo_admin_profile_scope($request);
    if ($scope instanceof WP_REST_Response) {
        return $scope;
    }
    [$ngoId, $subject] = $scope;
    $ids = sharity_ngo_admin_publication_ids();
    if (!sharity_ngo_admin_publication_enabled() || !in_array($ngoId, $ids, true)
        || array_diff($ids, sharity_ngo_admin_profile_preview_ids()) !== []) {
        return sharity_ngo_admin_error('profile_not_found', 404);
    }
    $input = strlen($request->get_body()) <= 100 ? $request->get_json_params() : null;
    $version = $input['version'] ?? null;
    if (!is_array($input) || count($input) !== 1 || !is_int($version) || $version < 1
        || $version > SHARITY_NGO_ADMIN_PROFILE_MAX_VERSION) {
        return sharity_ngo_admin_error('invalid_version', 400);
    }
    try {
        $submitted = sharity_ngo_admin_publication_write(static function (mysqli $db, array $tables) use ($ngoId, $subject, $version): array {
            $draft = sharity_ngo_admin_publication_draft($db, $tables, $ngoId, $subject, true);
            if ($draft === null) {
                throw new DomainException('representation_required', 403);
            }
            if ((int) ($draft['version'] ?? 0) !== $version) {
                throw new DomainException('version_conflict', 409);
            }
            $slug = $draft['slug'];
            if (!sharity_ngo_admin_publication_slug($slug) || !sharity_ngo_admin_publication_approved_slug($slug)) {
                throw new DomainException('profile_not_found', 404);
            }
            $candidate = [$version, (int) $draft['representation_id'], $slug];
            sharity_ngo_admin_publication_query($db,
                "INSERT INTO {$tables['publication']} (ngo_id, pending_version, pending_representation_id, pending_slug)
                 VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE pending_version = ?, pending_representation_id = ?, pending_slug = ?",
                array_merge([$ngoId], $candidate, $candidate));
            return ['ok' => true, 'ngo_id' => $ngoId, 'version' => $version, 'state' => 'pending'];
        });
        return sharity_ngo_admin_response($submitted);
    } catch (DomainException $error) {
        return sharity_ngo_admin_error($error->getMessage(), $error->getCode());
    } catch (Throwable $error) {
        return sharity_ngo_admin_error('publication_unavailable', 503);
    }
}

/** Only an explicitly reviewed draft revision may become the canonical publication. */
function sharity_ngo_admin_publication_candidate(?array $draft, array $expected): array
{
    if ($draft === null || (int) $draft['version'] !== $expected['version'] || $draft['slug'] !== $expected['slug']
        || (int) $draft['representation_id'] !== $expected['representation']
        || !sharity_ngo_admin_publication_approved_slug($expected['slug'])) {
        throw new DomainException('publication_conflict', 409);
    }
    $fields = sharity_ngo_admin_profile_fields(json_decode($draft['payload'], true, 16, JSON_THROW_ON_ERROR));
    if ($fields === null) {
        throw new RuntimeException('Stored draft invalid.');
    }
    return $fields;
}

function sharity_ngo_admin_publication_review(int $ngoId): array
{
    $db = sharity_ngo_admin_publication_db();
    $tables = sharity_ngo_admin_publication_tables();
    $pending = sharity_ngo_admin_publication_row($db,
        "SELECT revision, pending_version, pending_representation_id, pending_slug FROM {$tables['publication']} WHERE ngo_id = ?", [$ngoId]);
    if ($pending === null || $pending['pending_version'] === null) {
        throw new DomainException('publication_conflict', 409);
    }
    $binding = [
        'version' => (int) $pending['pending_version'], 'representation' => (int) $pending['pending_representation_id'],
        'slug' => (string) $pending['pending_slug'], 'revision' => (int) $pending['revision'],
    ];
    $draft = sharity_ngo_admin_publication_draft($db, $tables, $ngoId, $binding['representation'], false);
    return ['ngo_id' => $ngoId] + $binding + ['draft' => sharity_ngo_admin_publication_candidate($draft, $binding)];
}

function sharity_ngo_admin_publication_decide(int $ngoId, int $operator, array $expected, bool $publish): array
{
    return sharity_ngo_admin_publication_write(static function (mysqli $db, array $tables) use ($ngoId, $operator, $expected, $publish): array {
        // For publish, bind the reviewed representation before locking the publication row.
        $draft = $publish ? sharity_ngo_admin_publication_draft($db, $tables, $ngoId, $expected['representation'], true) : null;
        $pending = sharity_ngo_admin_publication_row($db,
            "SELECT revision, published_slug, pending_version, pending_representation_id, pending_slug
             FROM {$tables['publication']} WHERE ngo_id = ? FOR UPDATE", [$ngoId]);
        $revision = $expected['revision'];
        if ($pending === null || (int) $pending['revision'] !== $revision || $revision >= SHARITY_NGO_ADMIN_PROFILE_MAX_VERSION) {
            throw new DomainException('publication_conflict', 409);
        }
        $slug = null;
        $payload = null;
        if ($publish) {
            if ((int) $pending['pending_version'] !== $expected['version']
                || (int) $pending['pending_representation_id'] !== $expected['representation']
                || $pending['pending_slug'] !== $expected['slug']) {
                throw new DomainException('publication_conflict', 409);
            }
            $fields = sharity_ngo_admin_publication_candidate($draft, $expected);
            // Image URLs may remain in private drafts until a versioned, revocable media source is verified.
            if ($fields['logo_url'] !== '' || $fields['cover_url'] !== '') {
                throw new DomainException('profile_media_not_approved', 409);
            }
            $payload = json_encode($fields, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            $slug = $expected['slug'];
        } elseif ($pending['published_slug'] === null && $pending['pending_version'] === null) {
            return ['ngo_id' => $ngoId, 'revision' => $revision, 'state' => 'withdrawn'];
        }

        $statement = sharity_ngo_admin_publication_query($db,
            "UPDATE {$tables['publication']} SET revision = revision + 1, published_slug = ?, published_payload = ?,
             pending_version = NULL, pending_representation_id = NULL, pending_slug = NULL, decided_by = ?, decided_at = UTC_TIMESTAMP()
             WHERE ngo_id = ? AND revision = ?", [$slug, $payload, $operator, $ngoId, $revision]);
        if ($statement->affected_rows !== 1) {
            throw new RuntimeException('Publication update unverified.');
        }
        return ['ngo_id' => $ngoId, 'revision' => $revision + 1, 'state' => $publish ? 'published' : 'withdrawn'];
    });
}

function sharity_ngo_admin_public_profile_response(array $body, int $status): WP_REST_Response
{
    $response = new WP_REST_Response($body, $status);
    $response->header('Cache-Control', 'no-store');
    return $response;
}

function sharity_ngo_admin_public_profile_route(WP_REST_Request $request): WP_REST_Response
{
    $notFound = ['ok' => false, 'error' => 'profile_not_found'];
    $input = $request->get_url_params()['ngo_id'] ?? null;
    $id = sharity_ngo_admin_positive_id($input);
    $slug = $request->get_query_params()['slug'] ?? null;
    if ($id === null || (string) $id !== (string) $input || !sharity_ngo_admin_publication_slug($slug)
        || !sharity_ngo_admin_publication_enabled() || !in_array($id, sharity_ngo_admin_publication_ids(), true)) {
        return sharity_ngo_admin_public_profile_response($notFound, 404);
    }
    try {
        $tables = sharity_ngo_admin_publication_tables();
        $row = sharity_ngo_admin_publication_row(sharity_ngo_admin_publication_db(),
            "SELECT c.slug, p.published_slug, p.revision, p.published_payload FROM {$tables['publication']} p
             JOIN {$tables['catalog']} c ON c.sharity_ngo_id = p.ngo_id AND c.is_active = 1
             WHERE p.ngo_id = ? AND p.published_payload IS NOT NULL", [$id]);
        if ($row === null || $row['slug'] !== $slug || $row['published_slug'] !== $slug
            || !sharity_ngo_admin_publication_approved_slug($slug)) {
            return sharity_ngo_admin_public_profile_response($notFound, 404);
        }
        $revision = (int) $row['revision'];
        $fields = sharity_ngo_admin_profile_fields(json_decode($row['published_payload'], true, 16, JSON_THROW_ON_ERROR));
        if ($fields === null || $revision < 1 || $revision > SHARITY_NGO_ADMIN_PROFILE_MAX_VERSION) {
            throw new RuntimeException('Published profile invalid.');
        }
        $fields['logo_url'] = null;
        $fields['cover_url'] = null;
        $fields['introduction'] = $fields['introduction'] === '' ? null : $fields['introduction'];
        return sharity_ngo_admin_public_profile_response(['ngo_id' => (string) $id, 'slug' => $slug, 'revision' => $revision] + $fields, 200);
    } catch (Throwable $error) {
        return sharity_ngo_admin_public_profile_response(['ok' => false, 'error' => 'publication_unavailable'], 503);
    }
}

function sharity_ngo_admin_publication_schema(): bool
{
    $db = sharity_ngo_admin_publication_db();
    $table = sharity_ngo_admin_publication_tables()['publication'];
    $schema = [
        'ngo_id' => ['bigint unsigned', 'NO', 'PRI'], 'revision' => ['bigint unsigned', 'NO', ''],
        'pending_version' => ['bigint unsigned', 'YES', ''], 'pending_representation_id' => ['bigint unsigned', 'YES', ''],
        'pending_slug' => ['varchar(191)', 'YES', ''], 'published_slug' => ['varchar(191)', 'YES', ''],
        'published_payload' => ['text', 'YES', ''], 'decided_by' => ['bigint unsigned', 'YES', ''], 'decided_at' => ['datetime', 'YES', ''],
    ];
    if (!$db->query("CREATE TABLE IF NOT EXISTS {$table} (
            ngo_id bigint unsigned NOT NULL PRIMARY KEY, revision bigint unsigned NOT NULL DEFAULT 0,
            pending_version bigint unsigned NULL, pending_representation_id bigint unsigned NULL, pending_slug varchar(191) NULL,
            published_slug varchar(191) NULL, published_payload text NULL, decided_by bigint unsigned NULL, decided_at datetime NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4")) {
        return false;
    }
    $engine = sharity_ngo_admin_publication_row($db,
        'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$table]);
    $columns = $db->query("SHOW COLUMNS FROM {$table}");
    if (($engine['ENGINE'] ?? null) !== 'InnoDB' || !$columns instanceof mysqli_result) {
        return false;
    }
    $actual = [];
    foreach ($columns->fetch_all(MYSQLI_ASSOC) as $column) {
        $actual[$column['Field']] = [preg_replace('/^bigint\(\d+\)/', 'bigint', $column['Type']), $column['Null'], $column['Key']];
        if ($column['Field'] === 'revision' && (string) $column['Default'] !== '0') {
            return false;
        }
    }
    return $actual === $schema;
}

function sharity_ngo_admin_publication_revision($value): ?int
{
    if (!is_string($value) && !is_int($value)) {
        return null;
    }
    $revision = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => SHARITY_NGO_ADMIN_PROFILE_MAX_VERSION]]);
    return $revision !== false && (string) $revision === (string) $value ? $revision : null;
}

function sharity_ngo_admin_publication_cli(string $action, array $args, array $options): void
{
    $ngoId = sharity_ngo_admin_positive_id($args[0] ?? null);
    $operator = get_current_user_id();
    $allowed = in_array($ngoId, sharity_ngo_admin_publication_ids(), true);
    if (!sharity_ngo_admin_publication_stage() || $operator < 1 || !current_user_can('manage_options')) {
        WP_CLI::error('A művelethez jogosult staging WordPress-operátor szükséges.');
        return;
    }
    if (count($args) !== 1 || $ngoId === null || !$allowed) {
        WP_CLI::error('A kijelölt staging NGO azonosítója szükséges.');
        return;
    }
    if ($action === 'publish' && !sharity_ngo_admin_publication_enabled()) {
        WP_CLI::error('A profilközzététel ki van kapcsolva.');
        return;
    }

    if ($action === 'review') {
        try {
            WP_CLI::line(json_encode(sharity_ngo_admin_publication_review($ngoId), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        } catch (DomainException $error) {
            WP_CLI::error($error->getMessage());
        } catch (Throwable $error) {
            WP_CLI::error('A profilközzétételi kérelem nem ellenőrizhető.');
        }
        return;
    }

    $revision = sharity_ngo_admin_publication_revision($options['revision'] ?? null);
    $version = sharity_ngo_admin_publication_revision($options['version'] ?? null);
    $representation = sharity_ngo_admin_positive_id($options['representation'] ?? null);
    $slug = $options['slug'] ?? null;
    $publish = $action === 'publish';
    if (!isset($options['apply']) || $revision === null || ($publish && (($version ?? 0) < 1 || $representation === null
        || !sharity_ngo_admin_publication_slug($slug)))) {
        WP_CLI::error('A felülvizsgált kötés, revízió és --apply szükséges.');
        return;
    }
    try {
        $result = sharity_ngo_admin_publication_decide($ngoId, $operator, compact('revision', 'version', 'representation', 'slug'), $publish);
        WP_CLI::line(json_encode($result, JSON_THROW_ON_ERROR));
    } catch (DomainException $error) {
        WP_CLI::error($error->getMessage());
    } catch (Throwable $error) {
        WP_CLI::error('A profilközzététel eredménye nem ellenőrizhető.');
    }
}

add_action('rest_api_init', static function (): void {
    if (!sharity_ngo_admin_publication_stage()) {
        return;
    }
    register_rest_route('sharity/v1', '/ngo-public-profile/(?P<ngo_id>[0-9]{1,20})', [
        'methods' => 'GET', 'callback' => 'sharity_ngo_admin_public_profile_route', 'permission_callback' => '__return_true',
    ]);
    if (sharity_ngo_admin_publication_ids() !== []) {
        register_rest_route('sharity/v1', '/ngo-admin/profile/(?P<ngo_id>[1-9][0-9]*)/submit', [
            'methods' => 'POST', 'callback' => 'sharity_ngo_admin_publication_submit', 'permission_callback' => '__return_true',
        ]);
    }
});

if (defined('WP_CLI') && WP_CLI) {
    WP_CLI::add_command('sharity ngo-admin profile-publication-schema', static function (array $args, array $options): void {
        try {
            if ($args === [] && isset($options['apply']) && sharity_ngo_admin_publication_stage()
                && sharity_ngo_admin_publication_schema()) {
                WP_CLI::success('A staging profilközzétételi séma ellenőrizve.');
                return;
            }
        } catch (Throwable $error) {
            // The operator sees only the bounded command error.
        }
        WP_CLI::error('A profilközzétételi séma dedikált stagingen és --apply kapcsolóval készíthető elő.');
    }, ['synopsis' => '[--apply]']);

    foreach ([
        'review' => '<ngo-id>',
        'publish' => '<ngo-id> --slug=<slug> --version=<version> --representation=<representation> --revision=<revision> [--apply]',
        'unpublish' => '<ngo-id> --revision=<revision> [--apply]',
    ] as $action => $synopsis) {
        WP_CLI::add_command('sharity ngo-admin profile-' . $action,
            static fn (array $args, array $options) => sharity_ngo_admin_publication_cli($action, $args, $options),
            ['synopsis' => $synopsis]);
    }
}
