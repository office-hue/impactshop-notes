<?php
/**
 * Plugin Name: ImpactShop one-run staging navigation probe
 * Description: Inert same-origin HTTPS click observation, staging only.
 */

if (!defined('ABSPATH')) {
    exit;
}

final class ImpactShop_Sharity_Guest_Navigation_Probe
{
    private const PREFIX = 'https://app.sharity.hu/impactshop-staging/wp-json/sharity-test/v1/guest-navigation/';
    private const FLAGS_LOG = '/home/sharityh/tmp/sharity-guest-navigation-flags-20261212/request-flags.log';
    private const CHALLENGE_DIGEST = '8d79cccc6828bb42a1abd1c9579561d52eed9d685db187ff410e7175b2c66076';

    public static function register(): void
    {
        register_rest_route('sharity-test/v1', '/guest-navigation/(?P<hop>source|start|finish)/(?P<key>[a-f0-9]{32,64})', [
            'methods' => 'GET, HEAD',
            'callback' => [self::class, 'observe'],
            'permission_callback' => '__return_true',
        ]);
    }

    public static function observe(WP_REST_Request $request): WP_REST_Response
    {
        $installed = filemtime(__FILE__);
        $now = time();
        if (!is_ssl() || strtolower($_SERVER['HTTP_HOST'] ?? '') !== 'app.sharity.hu'
            || $installed === false || $now < $installed || $now >= $installed + 600
            || ($_SERVER['QUERY_STRING'] ?? '') !== '' || $request->get_query_params() !== []
            || $request->get_body() !== '' || $request->get_header('x-http-method-override') !== null
            || !defined('AUTH_KEY') || !is_string(AUTH_KEY) || strlen(AUTH_KEY) < 32) {
            return self::response(404);
        }

        $params = $request->get_url_params();
        $hop = (string) ($params['hop'] ?? '');
        $key = (string) ($params['key'] ?? '');
        $finish = hash_hmac('sha256', "guest-navigation-v1\0" . self::CHALLENGE_DIGEST . "\0" . $installed, AUTH_KEY);
        if (!in_array($hop, ['source', 'start', 'finish'], true)
            || ($_SERVER['REQUEST_URI'] ?? '') !== parse_url(self::PREFIX, PHP_URL_PATH) . $hop . '/' . $key
            || !hash_equals($hop === 'finish' ? $finish : self::CHALLENGE_DIGEST, $hop === 'finish' ? $key : hash('sha256', $key))) {
            return self::response(404);
        }

        $seen = [
            'get' => ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && $request->get_method() === 'GET',
            'navigate' => $request->get_header('sec-fetch-mode') === 'navigate',
            'document' => $request->get_header('sec-fetch-dest') === 'document',
            'activation' => $request->get_header('sec-fetch-user') === '?1',
            'prefetch' => $request->get_header('purpose') !== null
                || $request->get_header('sec-purpose') !== null || $request->get_header('x-purpose') !== null,
        ];
        if ($hop === 'start' && $seen['get']) {
            self::recordStart($request, $seen);
        }
        if (!$seen['get'] || $seen['prefetch']) {
            return self::response(204);
        }
        if ($hop === 'source') {
            return self::response(200, ['label' => 'Fiktív HTTPS navigációs próba', 'url' => self::PREFIX . 'start/' . $key]);
        }
        if (!$seen['navigate'] || !$seen['document']) {
            return self::response(204);
        }
        if ($hop === 'start') {
            return $seen['activation']
                ? self::response(303, null, self::PREFIX . 'finish/' . $finish)
                : self::response(200, ['first' => $seen]);
        }

        return self::response(200, [
            'first' => ['get' => true, 'navigate' => true, 'document' => true, 'activation' => true, 'prefetch' => false],
            'second' => $seen,
        ]);
    }

    private static function recordStart(WP_REST_Request $request, array $seen): void
    {
        if (is_link(self::FLAGS_LOG) || !is_file(self::FLAGS_LOG) || (@fileperms(self::FLAGS_LOG) & 0777) !== 0600) {
            return;
        }
        $entry = sprintf(
            "SHARITY_NAV_START get=%d navigate=%d document=%d activation=%d prefetch=%d"
            . " php_mode=%d php_dest=%d php_user=%d php_prefetch=%d rest_mode=%d rest_dest=%d rest_user=%d\n",
            $seen['get'],
            $seen['navigate'],
            $seen['document'],
            $seen['activation'],
            $seen['prefetch'],
            self::headerState($_SERVER['HTTP_SEC_FETCH_MODE'] ?? null, 'navigate'),
            self::headerState($_SERVER['HTTP_SEC_FETCH_DEST'] ?? null, 'document'),
            self::headerState($_SERVER['HTTP_SEC_FETCH_USER'] ?? null, '?1'),
            isset($_SERVER['HTTP_PURPOSE']) || isset($_SERVER['HTTP_SEC_PURPOSE']) || isset($_SERVER['HTTP_X_PURPOSE']),
            self::headerState($request->get_header('sec-fetch-mode'), 'navigate'),
            self::headerState($request->get_header('sec-fetch-dest'), 'document'),
            self::headerState($request->get_header('sec-fetch-user'), '?1')
        );
        $stream = @fopen(self::FLAGS_LOG, 'r+b');
        if ($stream === false) {
            return;
        }
        try {
            if (@flock($stream, LOCK_EX) && fseek($stream, 0, SEEK_END) === 0 && ftell($stream) < 32 * strlen($entry)) {
                @fwrite($stream, $entry);
            }
        } finally {
            fclose($stream);
        }
    }

    private static function headerState($value, string $expected): int
    {
        if ($value === null) {
            return 0;
        }
        if ($value === $expected) {
            return 1;
        }
        return $expected === 'document' && $value === 'empty' ? 3 : 2;
    }

    private static function response(int $code, ?array $data = null, ?string $location = null): WP_REST_Response
    {
        $headers = ['Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer', 'X-Robots-Tag' => 'noindex, nofollow'];
        if ($location !== null) {
            $headers['Location'] = $location;
        }
        return new WP_REST_Response($data, $code, $headers);
    }
}

if (realpath(ABSPATH) === '/home/sharityh/app-staging') {
    add_action('rest_api_init', [ImpactShop_Sharity_Guest_Navigation_Probe::class, 'register']);
}
