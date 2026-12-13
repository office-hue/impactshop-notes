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
    private const RUN_PATH = '/guest-navigation/sw-ca41c8ae3b74fe57';
    private const SCOPE = '/impactshop-staging/wp-json/sharity-test/v1' . self::RUN_PATH . '/';
    private const PREFIX = 'https://app.sharity.hu' . self::SCOPE;
    private const FLAGS_LOG = '/home/sharityh/tmp/sharity-guest-navigation-flags-20261212/request-flags.log';
    private const CHALLENGE_DIGEST = 'c5353503dbe1be5ff715069c65760b2030de2298f67e7368b126371851cecbe1';

    public static function register(): void
    {
        register_rest_route('sharity-test/v1', self::RUN_PATH . '/(?P<hop>setup|worker|source|start|finish)/(?P<key>[a-f0-9]{32,64})', [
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
        if (!in_array($hop, ['setup', 'worker', 'source', 'start', 'finish'], true)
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
        if ($hop === 'setup') {
            return self::launcher($key);
        }
        if ($hop === 'worker') {
            $worker = "self.addEventListener('install', event => event.waitUntil(self.skipWaiting()));\n"
                . "self.addEventListener('activate', event => event.waitUntil(self.clients.claim()));\n";
            return self::raw($worker, 'text/javascript; charset=utf-8', ['Service-Worker-Allowed' => self::SCOPE]);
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

        $result = htmlspecialchars(json_encode($seen, JSON_THROW_ON_ERROR), ENT_QUOTES, 'UTF-8');
        return self::raw('<!doctype html><meta charset="utf-8"><title>Fiktív bolt</title>'
            . '<h1>Fiktív bolt</h1><pre id="second-hop">' . $result . '</pre>', 'text/html; charset=utf-8');
    }

    private static ?WP_REST_Response $rawResponse = null;

    public static function serveRaw(bool $served, WP_REST_Response $response): bool
    {
        if ($served || $response !== self::$rawResponse) {
            return $served;
        }
        echo $response->get_data();
        return true;
    }

    private static function raw(string $body, string $mime, array $extra = []): WP_REST_Response
    {
        $response = self::response(200);
        $response->set_data($body);
        $response->header('Content-Type', $mime);
        $response->header('X-Content-Type-Options', 'nosniff');
        if (str_starts_with($mime, 'text/html')) {
            $response->header('Content-Security-Policy', "default-src 'none'; script-src 'unsafe-inline'; worker-src 'self'; base-uri 'none'; frame-ancestors 'none'");
        }
        foreach ($extra as $name => $value) {
            $response->header($name, $value);
        }
        self::$rawResponse = $response;
        return $response;
    }

    private static function launcher(string $key): WP_REST_Response
    {
        $settings = json_encode([
            'scope' => self::PREFIX,
            'worker' => self::PREFIX . 'worker/' . $key,
            'start' => self::PREFIX . 'start/' . $key,
        ], JSON_THROW_ON_ERROR | JSON_HEX_TAG);
        $page = <<<'HTML'
<!doctype html>
<html lang="hu"><meta charset="utf-8"><title>Sharity staging navigációs próba</title>
<h1>Sharity staging navigációs próba</h1>
<p>Gyökér worker regisztrálva <output id="root"></output></p>
<p>Gyökér worker vezérli ezt a lapot <output id="root-controlled"></output></p>
<p>Saját tesztworker regisztrálva <output id="own"></output></p>
<p>Saját tesztworker vezérli ezt a lapot <output id="controlled"></output></p>
<p id="error" role="status"></p>
<button id="install" disabled>Indítsd a tesztworkert</button>
<a id="control" target="_blank" rel="noopener" hidden>Közvetlen HTTPS kontroll</a>
<button id="remove" disabled>Távolítsd el a tesztworkert</button>
<script>
const settings = __SETTINGS__;
const byId = id => document.getElementById(id);
const service = navigator.serviceWorker;
const install = byId('install');
const remove = byId('remove');
const control = byId('control');
const show = (id, value) => { byId(id).value = value ? 'igen' : 'nem'; };
const isRootScript = worker => worker !== null && worker !== undefined
    && new URL(worker.scriptURL).origin === location.origin && new URL(worker.scriptURL).pathname === '/sw.js';
const isOwned = registration => {
    const workers = [registration.installing, registration.waiting, registration.active].filter(Boolean);
    return workers.length > 0 && workers.every(worker => worker.scriptURL === settings.worker);
};

async function readState() {
    const registrations = await service.getRegistrations();
    const exact = registrations.find(item => item.scope === settings.scope);
    const owned = exact !== undefined && isOwned(exact);
    const controlled = owned && service.controller?.scriptURL === settings.worker;
    show('root', registrations.some(item => item.scope === location.origin + '/' && isRootScript(item.active)));
    show('root-controlled', isRootScript(service.controller));
    show('own', owned);
    show('controlled', controlled);
    install.disabled = exact !== undefined;
    remove.disabled = !owned;
    control.hidden = !controlled;
    return {exact, owned};
}

function reportFailure() {
    byId('error').textContent = 'A tesztworker állapota nem igazolható.';
}

if (service) {
    control.href = settings.start;
    service.addEventListener('controllerchange', () => { readState().catch(reportFailure); });
    install.addEventListener('click', async () => {
        try {
            if ((await readState()).exact !== undefined) return;
            install.disabled = true;
            await service.register(settings.worker, {scope: settings.scope, updateViaCache: 'none'});
            await readState();
        } catch {
            reportFailure();
        }
    });
    remove.addEventListener('click', async () => {
        try {
            const {exact, owned} = await readState();
            if (!owned || !await exact.unregister()) return;
            await readState();
        } catch {
            reportFailure();
        }
    });
    readState().catch(reportFailure);
} else {
    reportFailure();
}
</script>
</html>
HTML;
        return self::raw(str_replace('__SETTINGS__', $settings, $page), 'text/html; charset=utf-8');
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
    add_filter('rest_pre_serve_request', [ImpactShop_Sharity_Guest_Navigation_Probe::class, 'serveRaw'], 10, 2);
}
