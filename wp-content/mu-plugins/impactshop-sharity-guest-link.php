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
    private const MERCHANT = 'https://www.visionexpress.hu/';
    private const PLACEMENT = 'sharity-business-agent-guest-v1';
    private const CIPHER = 'aes-256-gcm';
    private const LINK_SECONDS = 900;
    private const HANDOFF_SECONDS = 60;

    public static function register(): void
    {
        foreach (['start', 'continue'] as $phase) {
            register_rest_route('sharity/v1', '/shopping/guest-visionexpress/' . $phase . '/(?P<choice>[A-Za-z0-9_-]{80,256})', [
                'methods' => 'GET, HEAD',
                'callback' => $phase === 'start' ? [self::class, 'start'] : [self::class, 'complete'],
                'permission_callback' => '__return_true',
            ]);
        }
    }

    /** Server-only issuer for the already confirmed, approved NGO. No public mint endpoint. */
    public static function issue(string $ngoId): ?string
    {
        $binding = self::binding();
        if ($binding === null) {
            return null;
        }
        $base = self::baseUrl();
        $key = self::key($base);
        if ($key === null || !self::activeNgo($ngoId)) {
            return null;
        }
        $choice = self::seal([
            'ngo' => $ngoId,
            'binding' => self::fingerprint($binding),
            'until' => time() + self::LINK_SECONDS,
        ], 'start', $key);
        return $choice === null ? null : $base . '/start/' . $choice;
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
        $binding = self::binding();
        if ($binding === null) {
            return self::response(204);
        }
        $base = self::baseUrl();
        $key = self::key($base);
        $token = (string) ($request->get_url_params()['choice'] ?? '');
        $choice = $key === null ? null : self::open($token, $phase, $key);
        if ($choice === null || $choice['binding'] !== self::fingerprint($binding)
            || !self::activeNgo($choice['ngo'])) {
            return self::response(204);
        }
        if ($phase === 'start') {
            $choice['until'] = min($choice['until'], time() + self::HANDOFF_SECONDS);
            $choice['nonce'] = bin2hex(random_bytes(16));
            $handoff = self::seal($choice, 'continue', $key);
            return $handoff === null ? self::response(503) : self::response(303, $base . '/continue/' . $handoff);
        }
        $affiliate = self::persist($choice, $binding, $key);
        return $affiliate === null ? self::response(503) : self::response(302, $affiliate);
    }

    private static function activatedNavigation(WP_REST_Request $request): bool
    {
        return is_ssl()
            && ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET'
            && ($_SERVER['QUERY_STRING'] ?? '') === ''
            && $request->get_method() === 'GET'
            && $request->get_query_params() === []
            && $request->get_body() === ''
            && $request->get_header('sec-fetch-mode') === 'navigate'
            && $request->get_header('sec-fetch-dest') === 'document'
            && $request->get_header('sec-fetch-user') === '?1'
            && $request->get_header('purpose') === null
            && $request->get_header('sec-purpose') === null
            && $request->get_header('x-purpose') === null
            && $request->get_header('x-http-method-override') === null;
    }

    private static function response(int $status, ?string $location = null): WP_REST_Response
    {
        $headers = ['Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer'];
        if ($location !== null) {
            $headers['Location'] = $location;
        }
        return new WP_REST_Response(null, $status, $headers);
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
    private static function binding(): ?array
    {
        $base = get_option(self::OPTION, '');
        if (!is_string($base) || $base === '' || !function_exists('impactshop_sharity_affiliate_enabled')
            || !impactshop_sharity_affiliate_enabled()) {
            return null;
        }
        $binding = impactshop_shopping_dognet_binding(['dognet_base' => $base, 'site' => self::MERCHANT], self::MERCHANT);
        return ($binding['cid'] ?? null) === '223' && $binding['chid'] === '26081' ? $binding : null;
    }

    private static function fingerprint(array $binding): string
    {
        return hash('sha256', http_build_query($binding + ['url' => self::MERCHANT], '', '&', PHP_QUERY_RFC3986));
    }

    private static function key(?string $base): ?string
    {
        if ($base === null || !function_exists('impactshop_sharity_affiliate_secret')
            || !function_exists('openssl_encrypt') || !function_exists('openssl_decrypt')) {
            return null;
        }
        $secret = impactshop_sharity_affiliate_secret();
        return $secret === '' ? null : hash_hmac('sha256', self::PLACEMENT . "\0" . $base, $secret, true);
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

    private static function activeNgo(string $ngoId): bool
    {
        global $wpdb;
        if (!preg_match('/^[1-9][0-9]{0,9}$/D', $ngoId)) {
            return false;
        }
        $rows = $wpdb->get_col($wpdb->prepare(
            "SELECT sharity_ngo_id FROM {$wpdb->prefix}sharity_ngo_catalog WHERE sharity_ngo_id=%s AND is_active=1 LIMIT 2",
            $ngoId
        ));
        return $wpdb->last_error === '' && is_array($rows) && count($rows) === 1 && (string) $rows[0] === $ngoId;
    }

    private static function persist(array $choice, array $binding, string $key): ?string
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
        $expected = [
            'request_key_hash' => hash_hmac('sha256', "request\0" . $choice['nonce'], $key),
            'request_payload_hash' => hash('sha256', $choice['binding'] . "\0" . $choice['ngo']),
            'subject_ref' => 'hmac-sha256:' . hash_hmac('sha256', "guest\0" . $choice['nonce'], $key),
            'ngo_ref' => $choice['ngo'],
            'partner_key' => 'visionexpress',
            'provider_key' => 'dognet',
            'provider_program_ref' => 'dognet:' . $binding['cid'],
            'provider_scope_ref' => $binding['chid'],
            'authority_snapshot_ref' => self::PLACEMENT,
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
            || !self::activeNgo($choice['ngo'])) {
            return null;
        }
        return 'https://go.dognet.com/?' . http_build_query(
            $binding + ['url' => self::MERCHANT, 'd1' => $landedToken], '', '&', PHP_QUERY_RFC3986
        );
    }
}

add_action('rest_api_init', [ImpactShop_Sharity_Guest_Link::class, 'register']);
