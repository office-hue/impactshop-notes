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
    private const OPTION = 'impactshop_sharity_guest_visionexpress_v1';
    private const MERCHANT_DOMAIN = 'www.visionexpress.hu';
    private const MERCHANT = 'https://www.visionexpress.hu/';
    private const PLACEMENT = 'sharity-business-agent-guest-v1';
    private const CIPHER = 'aes-256-gcm';
    private const LINK_SECONDS = 900;
    private const HANDOFF_SECONDS = 60;

    public static function register(): void
    {
        register_rest_route('sharity/v1', '/shopping/guest-visionexpress/offer/(?P<ngoId>[1-9][0-9]{0,9})', [
            'methods' => 'GET, HEAD',
            'callback' => [self::class, 'offer'],
            'permission_callback' => '__return_true',
        ]);
        foreach (['start', 'continue'] as $phase) {
            register_rest_route('sharity/v1', '/shopping/guest-visionexpress/' . $phase . '/(?P<choice>[A-Za-z0-9_-]{80,256})', [
                'methods' => 'GET, HEAD',
                'callback' => $phase === 'start' ? [self::class, 'start'] : [self::class, 'complete'],
                'permission_callback' => '__return_true',
            ]);
        }
    }

    /** Public first-party offer lookup. Issuing the URL does not activate or record a click. */
    public static function offer(WP_REST_Request $request): WP_REST_Response
    {
        if (!self::querylessGet($request)) {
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
            'binding' => self::fingerprint($review),
            'until' => $expires,
        ], 'start', $key);
        return $choice === null ? null : $ngo + [
            'merchantDomain' => self::MERCHANT_DOMAIN,
            'issuedUrl' => $base . '/start/' . $choice,
            'expiresAt' => gmdate('Y-m-d\TH:i:s\Z', $expires),
        ];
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
        if (!self::activatedNavigation($request)) {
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
        if ($choice === null || $choice['binding'] !== self::fingerprint($review)
            || $choice['until'] > $review['expiresAt'] || self::activeNgo($choice['ngo']) === null) {
            return self::response(204);
        }
        if ($phase === 'start') {
            $choice['until'] = min($choice['until'], time() + self::HANDOFF_SECONDS);
            $choice['nonce'] = bin2hex(random_bytes(16));
            $handoff = self::seal($choice, 'continue', $key);
            return $handoff === null || $choice['until'] <= time()
                ? self::response(204) : self::response(303, $base . '/continue/' . $handoff);
        }
        $affiliate = self::persist($choice, $review, $key);
        return $affiliate === null ? self::response(503) : self::response(302, $affiliate);
    }

    private static function querylessGet(WP_REST_Request $request): bool
    {
        return is_ssl()
            && ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET'
            && ($_SERVER['QUERY_STRING'] ?? '') === ''
            && $request->get_method() === 'GET'
            && $request->get_query_params() === []
            && $request->get_body() === ''
            && $request->get_header('x-http-method-override') === null;
    }

    private static function activatedNavigation(WP_REST_Request $request): bool
    {
        return self::querylessGet($request)
            && $request->get_header('sec-fetch-mode') === 'navigate'
            && $request->get_header('sec-fetch-dest') === 'document'
            && $request->get_header('sec-fetch-user') === '?1'
            && $request->get_header('purpose') === null
            && $request->get_header('sec-purpose') === null
            && $request->get_header('x-purpose') === null;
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
        $parts = wp_parse_url($url);
        return ($parts['scheme'] ?? null) === 'https' && isset($parts['host'])
            && str_ends_with($parts['path'] ?? '', '/' . self::ROUTE)
            && !isset($parts['user']) && !isset($parts['pass'])
            && !isset($parts['query']) && !isset($parts['fragment']) ? $url : null;
    }

    /** This single option is populated with the reviewed canonical action binding only after approval. */
    private static function review(): ?array
    {
        $review = get_option(self::OPTION, null);
        if (!is_array($review) || count($review) !== 3 || !is_string($review['dognetBase'] ?? null)
            || !is_string($review['revision'] ?? null) || !preg_match('/^[A-Za-z0-9][A-Za-z0-9._:-]{0,95}$/D', $review['revision'])
            || !is_int($review['expiresAt'] ?? null) || $review['expiresAt'] <= time()
            || !function_exists('impactshop_sharity_affiliate_enabled')
            || !impactshop_sharity_affiliate_enabled()) {
            return null;
        }
        $binding = impactshop_shopping_dognet_binding(
            ['dognet_base' => $review['dognetBase'], 'site' => self::MERCHANT],
            self::MERCHANT
        );
        return ($binding['cid'] ?? null) === '223' && $binding['chid'] === '26081'
            ? ['binding' => $binding, 'revision' => $review['revision'], 'expiresAt' => $review['expiresAt']]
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
            || !defined('AUTH_SALT') || !is_string(AUTH_SALT) || strlen(AUTH_SALT) < 32 || AUTH_KEY === AUTH_SALT) {
            return null;
        }
        // Core wp_salt() can create a site option. The read-only offer uses configured material only.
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
        if (!preg_match('/^[A-Za-z0-9_-]{80,256}$/D', $token)) {
            return null;
        }
        $bytes = base64_decode(strtr($token, '-_', '+/'), true);
        if ($bytes === false || impactshop_sharity_affiliate_b64url($bytes) !== $token) {
            return null;
        }
        $plaintext = openssl_decrypt(substr($bytes, 28), self::CIPHER, $key, OPENSSL_RAW_DATA, substr($bytes, 0, 12), substr($bytes, 12, 16), $phase);
        $choice = $plaintext === false ? null : json_decode($plaintext, true);
        if (!is_array($choice) || !is_string($choice['ngo'] ?? null) || !is_string($choice['binding'] ?? null)
            || !is_int($choice['until'] ?? null) || $choice['until'] <= time()) {
            return null;
        }
        if ($phase === 'continue' && (!is_string($choice['nonce'] ?? null)
            || !preg_match('/^[a-f0-9]{32}$/D', $choice['nonce']))) {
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
            'source_placement' => self::PLACEMENT,
            'status' => 'redirected',
        ];
        $now = time();
        if ($choice['until'] <= $now) {
            return null;
        }
        $id = 'act1_' . bin2hex(random_bytes(16));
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
            'delete_after' => gmdate('Y-m-d H:i:s', $now + IMPACTSHOP_SHARITY_AFFILIATE_RETENTION),
        ];

        $suppressed = $wpdb->suppress_errors(true);
        try {
            try {
                $inserted = $wpdb->insert($table, $record);
                $db = $inserted === false ? $wpdb->dbh : null;
                $duplicate = $db instanceof mysqli && mysqli_errno($db) === 1062;
                if (($inserted !== 1 || $wpdb->last_error !== '') && !$duplicate) {
                    return null;
                }
            } catch (mysqli_sql_exception $error) {
                if ($error->getCode() !== 1062) {
                    return null;
                }
                $duplicate = true;
            }
            $row = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM {$table} WHERE request_key_hash=%s", $expected['request_key_hash']
            ), ARRAY_A);
            if ($wpdb->last_error !== '' || !is_array($row) || (!$duplicate && ($row['activation_id'] ?? null) !== $id)) {
                return null;
            }
        } finally {
            $wpdb->suppress_errors($suppressed);
        }

        foreach ($expected as $field => $value) {
            if (($row[$field] ?? null) !== $value) {
                return null;
            }
        }
        $landedToken = impactshop_sharity_affiliate_provider_token($row['activation_id'] ?? '');
        $created = strtotime(($row['created_at'] ?? '') . ' UTC');
        if ($landedToken === '' || !hash_equals(hash('sha256', $landedToken), (string) ($row['provider_token_hash'] ?? ''))
            || $created === false || $created > time() || ($row['created_at'] ?? '') !== gmdate('Y-m-d H:i:s', $created)
            || ($row['redirected_at'] ?? '') !== $row['created_at']
            || ($row['intent_expires_at'] ?? '') !== gmdate('Y-m-d H:i:s', $created + IMPACTSHOP_SHARITY_AFFILIATE_TTL)
            || ($row['delete_after'] ?? '') !== gmdate('Y-m-d H:i:s', $created + IMPACTSHOP_SHARITY_AFFILIATE_RETENTION)
            || ($row['handoff_token_hash'] ?? null) !== null || $choice['until'] <= time()
            || self::activeNgo($choice['ngo']) === null) {
            return null;
        }
        return 'https://go.dognet.com/?' . http_build_query(
            $binding + ['url' => self::MERCHANT, 'd1' => $landedToken], '', '&', PHP_QUERY_RFC3986
        );
    }
}

add_action('rest_api_init', [ImpactShop_Sharity_Guest_Link::class, 'register']);
