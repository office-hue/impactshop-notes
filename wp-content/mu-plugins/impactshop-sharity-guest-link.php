<?php
/**
 * Plugin Name: ImpactShop Sharity guest purchase link
 * Description: Default-off Vision Express purchase links for the Sharity Business Agent.
 */

if (!defined('ABSPATH')) {
    exit;
}

final class ImpactShop_Sharity_Guest_Link
{
    private const ROUTE = 'sharity/v1/shopping/guest-visionexpress';
    private const HOST = 'app.sharity.hu';
    private const PATH = '/wp-json/' . self::ROUTE;
    private const OPTION = 'impactshop_sharity_guest_visionexpress_v1';
    private const MERCHANT_DOMAIN = 'www.visionexpress.hu';
    private const MERCHANT = 'https://www.visionexpress.hu/';
    private const PLACEMENT = 'sharity-business-agent-guest-v1';
    private const CIPHER = 'aes-256-gcm';
    private const LINK_SECONDS = 900;
    private const HANDOFF_SECONDS = 60;
    private const PILOT_SECONDS = 172800;
    private const PILOT_LIMIT = 25;
    private const APPROVED_EXTENDED_RETENTION_DAYS = 112;

    private static bool $bootScoped = false;

    public static function restrictGuestRequest(): void
    {
        self::$bootScoped = false;
        $rawPath = explode('?', $_SERVER['REQUEST_URI'] ?? '', 2)[0];
        if (!self::canonicalHost() || !preg_match(
            '~^' . self::PATH . '/(?:(?:offer|buy)/[1-9][0-9]{0,9}|(?:start|continue)/[A-Za-z0-9_-]{80,320})$~D',
            $rawPath
        )) {
            return;
        }
        self::$bootScoped = true;
        remove_action('init', 'impactshop_identity_maybe_install_owner_grants', 0);
        remove_action('init', 'impactshop_identity_ensure_pseudo_cookie', 1);
        remove_action('init', 'sharity_points_capture_referral_click', 1);
        remove_action('init', 'sharity_points_link_referral_to_pseudo', 5);
        remove_action('init', 'sharity_points_award_daily_login', 15);
        remove_action('init', 'impactshop_sharity_affiliate_schedule', 3);
        remove_action('init', 'impactshop_identity_handle_password_manager_save', 10);

        // Other init hooks may schedule work or repair a missing schema without a cookie.
        // On these routes the WordPress connection stays read-only. Only the
        // pilot's native, pinned transaction below can write its single intent.
        add_filter('query', [self::class, 'readOnlyQuery'], PHP_INT_MAX);
        add_filter('pre_http_request', static function () {
            return new WP_Error('guest_outbound_unavailable', 'Outbound HTTP is disabled for this request.');
        }, PHP_INT_MAX);
    }

    public static function readOnlyQuery(string $sql): string
    {
        if (!preg_match('/^\s*(?:SELECT|SHOW)\s/i', $sql)
            || preg_match('/\b(?:INTO|GET_LOCK|RELEASE_LOCK)\b/i', $sql)) {
            return '';
        }
        return $sql;
    }

    public static function register(): void
    {
        foreach (['offer', 'buy'] as $phase) {
            register_rest_route('sharity/v1', '/shopping/guest-visionexpress/' . $phase . '/(?P<ngoId>[1-9][0-9]{0,9})', [
                'methods' => 'GET, HEAD',
                'callback' => [self::class, $phase],
                'permission_callback' => '__return_true',
            ]);
        }
        foreach (['start', 'continue'] as $phase) {
            register_rest_route('sharity/v1', '/shopping/guest-visionexpress/' . $phase . '/(?P<choice>[A-Za-z0-9_-]{80,320})', [
                'methods' => 'GET, HEAD',
                'callback' => $phase === 'start' ? [self::class, 'start'] : [self::class, 'complete'],
                'permission_callback' => '__return_true',
            ]);
        }
    }

    /** Public first-party offer lookup. Issuing the URL does not activate or record a click. */
    public static function offer(WP_REST_Request $request): WP_REST_Response
    {
        if (!self::querylessGet($request, 'offer', 'ngoId')) {
            return self::response(204);
        }
        $offer = self::issue((string) ($request->get_url_params()['ngoId'] ?? ''));
        return $offer === null ? self::response(204) : self::response(200, null, $offer);
    }

    private static function issue(string $ngoId): ?array
    {
        $review = self::review();
        if ($review === null) {
            return null;
        }
        $base = self::baseUrl();
        $key = self::key($base);
        $ngo = $key === null ? null : self::activeNgo($ngoId);
        $expires = min(time() + self::LINK_SECONDS, $review['expiresAt']);
        if ($ngo === null || $expires <= time()) {
            return null;
        }
        $choice = self::seal([
            'ngo' => $ngoId,
            'nonce' => bin2hex(random_bytes(16)),
            'pilot' => $review['pilotId'],
            'binding' => self::fingerprint($review),
            'until' => $expires,
        ], 'start', $key);
        return $choice === null ? null : $ngo + [
            'merchantDomain' => self::MERCHANT_DOMAIN,
            'issuedUrl' => $base . '/start/' . $choice,
            'expiresAt' => gmdate('Y-m-d\TH:i:s\Z', $expires),
        ];
    }

    public static function buy(WP_REST_Request $request): WP_REST_Response
    {
        if (!self::activatedNavigation($request, 'buy', 'ngoId')) {
            return self::response(204);
        }
        $review = self::review();
        if ($review === null) {
            return self::response(204);
        }
        $base = self::baseUrl();
        $key = self::key($base);
        $ngoId = (string) ($request->get_url_params()['ngoId'] ?? '');
        if ($key === null || self::activeNgo($ngoId) === null) {
            return self::response(204);
        }

        return self::handoff([
            'ngo' => $ngoId,
            'nonce' => bin2hex(random_bytes(16)),
            'pilot' => $review['pilotId'],
            'binding' => self::fingerprint($review),
            'until' => $review['expiresAt'],
        ], $base, $key);
    }

    public static function start(WP_REST_Request $request): WP_REST_Response
    {
        return self::navigate($request, 'start');
    }

    public static function complete(WP_REST_Request $request): WP_REST_Response
    {
        return self::navigate($request, 'continue');
    }

    private static function navigate(WP_REST_Request $request, string $phase): WP_REST_Response
    {
        if (!self::activatedNavigation($request, $phase)) {
            return self::response(204);
        }
        $review = self::review();
        if ($review === null) {
            return self::response(204);
        }
        $base = self::baseUrl();
        $key = self::key($base);
        $token = (string) ($request->get_url_params()['choice'] ?? '');
        $choice = $key === null ? null : self::open($token, $phase, $key);
        if ($choice === null || $choice['pilot'] !== $review['pilotId']
            || $choice['binding'] !== self::fingerprint($review) || $choice['until'] > $review['expiresAt']) {
            return self::response(204);
        }
        if ($phase === 'start') {
            if (self::activeNgo($choice['ngo']) === null) {
                return self::response(204);
            }
            return self::handoff($choice, $base, $key);
        }
        $affiliate = self::persist($choice, $review, $key);
        if ($affiliate === null || $affiliate === '') {
            return self::response($affiliate === '' ? 204 : 503);
        }
        return self::response(302, $affiliate);
    }

    private static function handoff(array $choice, string $base, string $key): WP_REST_Response
    {
        $choice['until'] = min($choice['until'], time() + self::HANDOFF_SECONDS);
        $handoff = self::seal($choice, 'continue', $key);
        return $handoff === null || $choice['until'] <= time()
            ? self::response(204) : self::response(303, $base . '/continue/' . $handoff);
    }

    private static function canonicalHost(): bool
    {
        return is_ssl() && ($_SERVER['HTTP_HOST'] ?? '') === self::HOST;
    }

    private static function querylessGet(WP_REST_Request $request, string $phase, string $parameter): bool
    {
        // Apache can propagate an empty Authorization value through the rewrite.
        $path = '/' . self::ROUTE . '/' . $phase . '/' . ($request->get_url_params()[$parameter] ?? '');
        if (!self::$bootScoped || !self::canonicalHost() || ($_SERVER['REQUEST_URI'] ?? '') !== '/wp-json' . $path
            || $request->get_route() !== $path || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET'
            || $request->get_method() !== 'GET' || $request->get_body() !== ''
            || $request->get_header('x-http-method-override') !== null
            || ($request->get_header('authorization') ?? '') !== '' || $request->get_header('x-wp-nonce') !== null
            || $request->get_header('purpose') !== null || $request->get_header('sec-purpose') !== null
            || $request->get_header('x-purpose') !== null
            || ($_SERVER['HTTP_AUTHORIZATION'] ?? '') !== ''
            || ($_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '') !== '') {
            return false;
        }
        foreach (['AUTH_COOKIE', 'SECURE_AUTH_COOKIE', 'LOGGED_IN_COOKIE'] as $constant) {
            if (defined($constant) && array_key_exists(constant($constant), $_COOKIE)) {
                return false;
            }
        }
        foreach (array_keys($_COOKIE) as $name) {
            if (in_array($name, ['impactshop_pseudo_id', 'impact_pseudo_id', 'impact_pseudo', '__Host-impactshop_owner'], true)
                || str_starts_with($name, '__Host-sharity-')
                || preg_match('/^wordpress(?:_logged_in|_sec)?_[a-f0-9]{32}$/D', $name)) {
                return false;
            }
        }
        $query = $request->get_query_params();
        $rawQuery = $_SERVER['QUERY_STRING'] ?? '';
        if ($rawQuery !== ''
            && (!str_starts_with($rawQuery, 'rest_route=') || strpbrk($rawQuery, '&;') !== false
                || rawurldecode(substr($rawQuery, strlen('rest_route='))) !== $path)) {
            return false;
        }
        // Apache may inject rest_route after the browser sent the exact queryless URI.
        return ($rawQuery === '' && $query === []) || $query === ['rest_route' => $path];
    }

    private static function activatedNavigation(WP_REST_Request $request, string $phase, string $parameter = 'choice'): bool
    {
        return self::querylessGet($request, $phase, $parameter)
            && $request->get_header('sec-fetch-mode') === 'navigate'
            && $request->get_header('sec-fetch-dest') === 'document'
            && $request->get_header('sec-fetch-user') === '?1';
    }

    private static function response(int $status, ?string $location = null, ?array $data = null): WP_REST_Response
    {
        $headers = ['Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer'];
        if ($location !== null) {
            $headers['Location'] = $location;
        }
        return new WP_REST_Response($data, $status, $headers);
    }

    private static function baseUrl(): ?string
    {
        $url = get_rest_url(null, self::ROUTE, 'https');
        return $url === 'https://' . self::HOST . self::PATH ? $url : null;
    }

    /** The default is OFF. The complete request reads this option again under lock. */
    private static function review(): ?array
    {
        return function_exists('impactshop_sharity_affiliate_enabled') && impactshop_sharity_affiliate_enabled()
            ? self::validateReview(get_option(self::OPTION, null)) : null;
    }

    private static function validateReview($review): ?array
    {
        $now = time();
        if (!is_array($review) || count($review) !== (array_key_exists('retentionDays', $review) ? 6 : 5)
            || (array_key_exists('retentionDays', $review) && $review['retentionDays'] !== self::APPROVED_EXTENDED_RETENTION_DAYS)
            || !is_string($review['dognetBase'] ?? null)
            || !is_string($review['revision'] ?? null) || !preg_match('/^[A-Za-z0-9][A-Za-z0-9._:-]{0,95}$/D', $review['revision'])
            || !is_string($review['pilotId'] ?? null) || !preg_match('/^[a-f0-9]{32}$/D', $review['pilotId'])
            || !is_int($review['startedAt'] ?? null) || $review['startedAt'] <= 0 || $review['startedAt'] > $now
            || hexdec(substr($review['pilotId'], 0, 8)) !== $review['startedAt']
            || !is_int($review['expiresAt'] ?? null) || $review['expiresAt'] <= $now
            || $review['expiresAt'] - $review['startedAt'] > self::PILOT_SECONDS) {
            return null;
        }
        $binding = impactshop_shopping_dognet_binding(
            ['dognet_base' => $review['dognetBase'], 'site' => self::MERCHANT],
            self::MERCHANT
        );
        return ($binding['cid'] ?? null) === '223' && $binding['chid'] === '26081'
            ? ['binding' => $binding, 'revision' => $review['revision'], 'pilotId' => $review['pilotId'],
                'startedAt' => $review['startedAt'], 'expiresAt' => $review['expiresAt'],
                'retentionSeconds' => isset($review['retentionDays'])
                    ? $review['retentionDays'] * 86400 : IMPACTSHOP_SHARITY_AFFILIATE_RETENTION]
            : null;
    }

    private static function fingerprint(array $review): string
    {
        return hash('sha256', json_encode([$review, self::MERCHANT], JSON_UNESCAPED_SLASHES));
    }

    private static function key(?string $base): ?string
    {
        if ($base === null || !function_exists('openssl_encrypt') || !function_exists('openssl_decrypt')
            || !defined('AUTH_KEY') || !is_string(AUTH_KEY) || strlen(AUTH_KEY) < 32
            || !defined('AUTH_SALT') || !is_string(AUTH_SALT) || strlen(AUTH_SALT) < 32
            || AUTH_KEY === AUTH_SALT || AUTH_KEY === 'put your unique phrase here' || AUTH_SALT === 'put your unique phrase here') {
            return null;
        }
        foreach (['SECRET_KEY', 'SECRET_SALT', 'SECURE_AUTH_KEY', 'SECURE_AUTH_SALT', 'LOGGED_IN_KEY',
            'LOGGED_IN_SALT', 'NONCE_KEY', 'NONCE_SALT'] as $constant) {
            if (defined($constant) && in_array(constant($constant), [AUTH_KEY, AUTH_SALT], true)) {
                return null;
            }
        }
        // Core wp_salt() can create a site option when configured values collide.
        return hash_hmac('sha256', self::PLACEMENT . "\0" . $base . "\0" . AUTH_SALT, AUTH_KEY, true);
    }

    private static function seal(array $choice, string $phase, string $key): ?string
    {
        $iv = random_bytes(12);
        $ciphertext = openssl_encrypt(json_encode($choice), self::CIPHER, $key, OPENSSL_RAW_DATA, $iv, $tag, $phase);
        return $ciphertext === false ? null : impactshop_sharity_affiliate_b64url($iv . $tag . $ciphertext);
    }

    private static function open(string $token, string $phase, string $key): ?array
    {
        if (!preg_match('/^[A-Za-z0-9_-]{80,320}$/D', $token)) {
            return null;
        }
        $bytes = base64_decode(strtr($token, '-_', '+/'), true);
        if ($bytes === false || impactshop_sharity_affiliate_b64url($bytes) !== $token) {
            return null;
        }
        $plaintext = openssl_decrypt(substr($bytes, 28), self::CIPHER, $key, OPENSSL_RAW_DATA, substr($bytes, 0, 12), substr($bytes, 12, 16), $phase);
        $choice = $plaintext === false ? null : json_decode($plaintext, true);
        if (!is_array($choice) || !is_string($choice['ngo'] ?? null) || !is_string($choice['binding'] ?? null)
            || !preg_match('/^[1-9][0-9]{0,9}$/D', $choice['ngo'])
            || !is_string($choice['pilot'] ?? null) || !preg_match('/^[a-f0-9]{32}$/D', $choice['pilot'])
            || !is_string($choice['nonce'] ?? null) || !preg_match('/^[a-f0-9]{32}$/D', $choice['nonce'])
            || !is_int($choice['until'] ?? null) || $choice['until'] <= time()) {
            return null;
        }
        return $choice;
    }

    private static function activeNgo(string $ngoId): ?array
    {
        global $wpdb;
        if (!preg_match('/^[1-9][0-9]{0,9}$/D', $ngoId)) {
            return null;
        }
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT sharity_ngo_id, name FROM {$wpdb->prefix}sharity_ngo_catalog WHERE sharity_ngo_id=%s AND is_active=1 LIMIT 2",
            $ngoId
        ), ARRAY_A);
        if ($wpdb->last_error !== '' || !is_array($rows) || count($rows) !== 1
            || (string) ($rows[0]['sharity_ngo_id'] ?? '') !== $ngoId) {
            return null;
        }
        $name = trim((string) ($rows[0]['name'] ?? ''));
        return $name === '' ? null : ['ngoId' => $ngoId, 'ngoName' => $name];
    }

    private static function persist(array $choice, array $review, string $key): ?string
    {
        global $wpdb;
        if ((string) get_option('impactshop_sharity_affiliate_binding_schema', '') !== '1'
            || !impactshop_shopping_purchase_schema_ready()) {
            return null;
        }
        $table = impactshop_sharity_affiliate_table();
        $index = $wpdb->get_results("SHOW INDEX FROM {$table} WHERE Key_name='request_key_hash'", ARRAY_A);
        if ($wpdb->last_error !== '' || !is_array($index) || count($index) !== 1
            || ($index[0]['Column_name'] ?? null) !== 'request_key_hash'
            || (string) ($index[0]['Non_unique'] ?? '') !== '0' || ($index[0]['Sub_part'] ?? null) !== null) {
            return null;
        }
        $binding = $review['binding'];
        $expected = [
            'request_key_hash' => hash_hmac('sha256', "request\0" . $choice['nonce'], $key),
            'request_payload_hash' => hash('sha256', $choice['binding'] . "\0" . $choice['ngo']),
            'subject_ref' => 'hmac-sha256:' . hash_hmac('sha256', "guest\0" . $choice['nonce'], $key),
            'ngo_ref' => $choice['ngo'],
            'partner_key' => 'visionexpress',
            'provider_key' => 'dognet',
            'provider_program_ref' => 'dognet:' . $binding['cid'],
            'provider_scope_ref' => $binding['chid'],
            'authority_snapshot_ref' => $review['revision'],
            'disclosure_version' => 'shopping-affiliate-v1',
            'source_placement' => self::PLACEMENT . ':' . $review['pilotId'],
            'status' => 'redirected',
        ];
        $now = time();
        if ($choice['until'] <= $now) {
            return null;
        }
        $id = 'act1_' . bin2hex(random_bytes(16));
        // Core auth salt must already be configured. Never create an option on this route.
        $providerToken = impactshop_sharity_affiliate_provider_token($id);
        if ($providerToken === '') {
            return null;
        }
        $record = $expected + [
            'activation_id' => $id,
            'provider_token_hash' => hash('sha256', $providerToken),
            'created_at' => gmdate('Y-m-d H:i:s', $now),
            'redirected_at' => gmdate('Y-m-d H:i:s', $now),
            'intent_expires_at' => gmdate('Y-m-d H:i:s', $now + IMPACTSHOP_SHARITY_AFFILIATE_TTL),
            'delete_after' => gmdate('Y-m-d H:i:s', $now + $review['retentionSeconds']),
        ];

        $decision = self::commitIntent($record, $review, $choice['until']);
        if ($decision !== true) {
            return $decision === false ? '' : null;
        }
        return 'https://go.dognet.com/?' . http_build_query(
            $binding + ['url' => self::MERCHANT, 'd1' => $providerToken], '', '&', PHP_QUERY_RFC3986
        );
    }

    /** True is an acknowledged new commit, false a closed gate, null a storage failure. */
    private static function commitIntent(array $record, array $review, int $until): ?bool
    {
        global $wpdb;
        $db = $wpdb->dbh ?? null;
        $table = impactshop_sharity_affiliate_table();
        $options = $wpdb->options ?? '';
        $catalog = $wpdb->prefix . 'sharity_ngo_catalog';

        // Use the existing primary handle, but not wpdb::query: that method can retry
        // a lost statement on a new connection. mysqlnd has no automatic reconnect.
        if (!$db instanceof mysqli || !str_starts_with(mysqli_get_client_info(), 'mysqlnd')
            || array_filter([$table, $options, $catalog], static fn ($name) => !preg_match('/^[A-Za-z0-9_]+$/D', $name))) {
            return null;
        }

        $transaction = false;
        try {
            $tables = self::rows($db, $wpdb->prepare(
                'SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES'
                    . ' WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN (%s, %s, %s)',
                $table, $options, $catalog
            ));
            $engines = array_column($tables, 'ENGINE', 'TABLE_NAME');
            foreach ([$table, $options, $catalog] as $name) {
                if (($engines[$name] ?? null) !== 'InnoDB') {
                    return null;
                }
            }

            $session = self::rows($db, 'SELECT CONNECTION_ID() AS connection_id, @@in_transaction AS in_tx')[0] ?? [];
            if ((int) ($session['connection_id'] ?? 0) <= 0 || (string) ($session['in_tx'] ?? '') !== '0'
                || !$db->begin_transaction()) {
                return null;
            }
            $transaction = true;

            $rows = self::rows($db, $wpdb->prepare(
                "SELECT option_value FROM {$options} WHERE option_name=%s FOR UPDATE",
                self::OPTION
            ));
            $value = count($rows) === 1 ? ($rows[0]['option_value'] ?? '') : '';
            $locked = self::validateReview(@unserialize($value, ['allowed_classes' => false]));
            if ($locked !== $review || $until <= time()) {
                return false;
            }
            $runtime = self::rows($db, $wpdb->prepare(
                "SELECT option_value FROM {$options} WHERE option_name=%s LOCK IN SHARE MODE",
                'impactshop_sharity_affiliate_runtime_enabled'
            ));
            if (count($runtime) !== 1 || ($runtime[0]['option_value'] ?? null) !== '1') {
                return false;
            }
            $ngos = self::rows($db, $wpdb->prepare(
                "SELECT sharity_ngo_id, name, is_active FROM {$catalog} WHERE sharity_ngo_id=%s LIMIT 2 FOR UPDATE",
                $record['ngo_ref']
            ));
            if (count($ngos) !== 1 || (string) ($ngos[0]['sharity_ngo_id'] ?? '') !== $record['ngo_ref']
                || (string) ($ngos[0]['is_active'] ?? '') !== '1' || trim((string) ($ngos[0]['name'] ?? '')) === '') {
                return false;
            }

            $counts = self::rows($db, $wpdb->prepare(
                "SELECT COUNT(*) AS used FROM {$table} WHERE source_placement=%s",
                $record['source_placement']
            ));
            if (!isset($counts[0]['used']) || !ctype_digit((string) $counts[0]['used'])) {
                return null;
            }
            if ((int) $counts[0]['used'] >= self::PILOT_LIMIT || $until <= time()) {
                return false;
            }
            $duplicate = self::rows($db, $wpdb->prepare(
                "SELECT request_key_hash FROM {$table} WHERE request_key_hash=%s",
                $record['request_key_hash']
            ));
            if ($duplicate !== []) {
                return false;
            }

            $columns = implode(', ', array_keys($record));
            $placeholders = implode(', ', array_fill(0, count($record), '%s'));
            $insert = $wpdb->prepare("INSERT INTO {$table} ({$columns}) VALUES ({$placeholders})", ...array_values($record));
            if ($db->query($insert) !== true || $db->affected_rows !== 1) {
                return null;
            }
            $landed = self::rows($db, $wpdb->prepare(
                "SELECT * FROM {$table} WHERE request_key_hash=%s",
                $record['request_key_hash']
            ));
            if (count($landed) !== 1 || !array_key_exists('handoff_token_hash', $landed[0])
                || $landed[0]['handoff_token_hash'] !== null) {
                return null;
            }
            foreach ($record as $field => $expected) {
                if (($landed[0][$field] ?? null) !== $expected) {
                    return null;
                }
            }
            $current = self::rows($db, 'SELECT CONNECTION_ID() AS connection_id, @@in_transaction AS in_tx')[0] ?? [];
            if ((string) ($current['connection_id'] ?? '') !== (string) $session['connection_id']
                || (string) ($current['in_tx'] ?? '') !== '1' || $until <= time() || $locked['expiresAt'] <= time()) {
                return null;
            }
            if (!$db->commit()) {
                return null;
            }
            $transaction = false;
            return $until > time() && $locked['expiresAt'] > time();
        } catch (Throwable $error) {
            // An indeterminate COMMIT consumes the nonce if it landed. Even a later
            // readback of that row cannot authorize a redirect for this request.
            return null;
        } finally {
            if ($transaction) {
                try {
                    $db->rollback();
                } catch (Throwable $ignored) {
                    // A broken connection can no longer issue a redirect.
                }
            }
        }
    }

    private static function rows(mysqli $db, string $sql): array
    {
        $result = $db->query($sql);
        if (!$result instanceof mysqli_result) {
            throw new RuntimeException('Guest pilot storage unavailable');
        }
        return $result->fetch_all(MYSQLI_ASSOC);
    }
}

add_action('muplugins_loaded', [ImpactShop_Sharity_Guest_Link::class, 'restrictGuestRequest'], PHP_INT_MIN);
add_action('rest_api_init', [ImpactShop_Sharity_Guest_Link::class, 'register']);
