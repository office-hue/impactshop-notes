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
    private const RUN_PATH = '/guest-navigation/guest332-425fce239a598eeb';
    private const SCOPE = '/impactshop-staging/wp-json/sharity-test/v1' . self::RUN_PATH . '/';
    private const PREFIX = 'https://app.sharity.hu' . self::SCOPE;
    private const FLAGS_LOG = '/home/sharityh/tmp/sharity-guest-navigation-flags-20261212/request-flags.log';
    private const DATABASE = '/home/sharityh/tmp/guest332-425fce239a598eeb/receipt.sqlite';
    private const PRODUCT_ROUTE = 'sharity/v1/shopping/guest-visionexpress';
    private const PRODUCT_SHA = '67c30d7c323d8ee13ed2b0207dff8b81467f1d13dcda53a340496e65f27bacf8';
    private const NGO = '101';
    private const NGO_NAME = 'Fiktív Fényhíd Alapítvány';
    private const REVISION = 'fixture-guest332-425fce239a598eeb';
    private const CHALLENGE_DIGEST = '9b28c1b9b83d36ecffead420b0e9aa9d97c4de0cbecf064a7e66782d91c303bc';

    public static function register(): void
    {
        register_rest_route('sharity-test/v1', self::RUN_PATH . '/(?P<hop>setup|worker|source|finish)/(?P<key>[a-f0-9]{32,64})', [
            'methods' => 'GET, HEAD',
            'callback' => [self::class, 'observe'],
            'permission_callback' => '__return_true',
        ]);
        register_rest_route('sharity-test/v1', self::RUN_PATH . '/' . self::PRODUCT_ROUTE
            . '/(?P<phase>start|continue)/(?P<choice>[A-Za-z0-9_-]{80,256})', [
                'methods' => 'GET, HEAD',
                'callback' => [self::class, 'observeProduct'],
                'permission_callback' => '__return_true',
            ]);
    }

    private static function installTime(WP_REST_Request $request): ?int
    {
        $installed = filemtime(__FILE__);
        $now = time();
        if (!is_ssl() || strtolower($_SERVER['HTTP_HOST'] ?? '') !== 'app.sharity.hu'
            || $installed === false || $now < $installed || $now >= $installed + 600
            || ($_SERVER['QUERY_STRING'] ?? '') !== '' || $request->get_query_params() !== []
            || $request->get_body() !== '' || $request->get_header('x-http-method-override') !== null
            || !self::configuredAuthentication() || is_user_logged_in()) {
            return null;
        }
        return $installed;
    }

    private static function configuredAuthentication(): bool
    {
        $seen = ['put your unique phrase here', __('put your unique phrase here')];
        foreach (['AUTH', 'SECURE_AUTH', 'LOGGED_IN', 'NONCE', 'SECRET'] as $scheme) {
            foreach (['KEY', 'SALT'] as $part) {
                $constant = $scheme . '_' . $part;
                if ($scheme === 'SECRET' && !defined($constant)) {
                    continue;
                }
                $value = defined($constant) ? constant($constant) : null;
                if (!is_string($value) || strlen($value) < 32 || in_array($value, $seen, true)) {
                    return false;
                }
                $seen[] = $value;
            }
        }
        return true;
    }

    public static function observe(WP_REST_Request $request): WP_REST_Response
    {
        $installed = self::installTime($request);
        if ($installed === null) {
            return self::response(404);
        }
        $params = $request->get_url_params();
        $hop = (string) ($params['hop'] ?? '');
        $key = (string) ($params['key'] ?? '');
        $finish = self::finishKey($installed);
        if (!in_array($hop, ['setup', 'worker', 'source', 'finish'], true)
            || ($_SERVER['REQUEST_URI'] ?? '') !== parse_url(self::PREFIX, PHP_URL_PATH) . $hop . '/' . $key
            || !hash_equals($hop === 'finish' ? $finish : self::CHALLENGE_DIGEST, $hop === 'finish' ? $key : hash('sha256', $key))) {
            return self::response(404);
        }

        $seen = self::flags($request);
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
            return self::offer($request, $installed);
        }
        $result = htmlspecialchars(json_encode($seen, JSON_THROW_ON_ERROR), ENT_QUOTES, 'UTF-8');
        return self::raw('<!doctype html><meta charset="utf-8"><title>Fiktív bolt</title>'
            . '<h1>Fiktív bolt</h1><p>Szintetikus staging próba</p><pre id="mock-navigation">' . $result . '</pre>',
            'text/html; charset=utf-8');
    }

    private static function flags(WP_REST_Request $request): array
    {
        return [
            'get' => ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && $request->get_method() === 'GET',
            'navigate' => $request->get_header('sec-fetch-mode') === 'navigate',
            'document' => $request->get_header('sec-fetch-dest') === 'document',
            'activation' => $request->get_header('sec-fetch-user') === '?1',
            'prefetch' => $request->get_header('purpose') !== null
                || $request->get_header('sec-purpose') !== null || $request->get_header('x-purpose') !== null,
        ];
    }

    private static function finishKey(int $installed): string
    {
        return hash_hmac('sha256', "guest-navigation-v1\0" . self::CHALLENGE_DIGEST . "\0" . $installed, AUTH_KEY);
    }

    private static function productBase(): string
    {
        return self::PREFIX . self::PRODUCT_ROUTE;
    }

    private static function offer(WP_REST_Request $request, int $installed): WP_REST_Response
    {
        $params = $request->get_url_params();
        $request->set_url_params(['ngoId' => self::NGO]);
        try {
            return self::withFixture($installed, static function () use ($request): WP_REST_Response {
                $offer = ImpactShop_Sharity_Guest_Link::offer($request);
                $data = $offer->get_data();
                if ($offer->get_status() !== 200 || !is_array($data)
                    || ($data['ngoId'] ?? null) !== self::NGO || ($data['ngoName'] ?? null) !== self::NGO_NAME
                    || !self::productHandoff($data['issuedUrl'] ?? null, 'start')) {
                    return self::response(503);
                }
                return self::response(200, [
                    'ngoId' => self::NGO,
                    'ngoName' => self::NGO_NAME,
                    'label' => 'Fiktív bolt',
                    'issuedUrl' => $data['issuedUrl'],
                ]);
            });
        } finally {
            $request->set_url_params($params);
        }
    }

    public static function observeProduct(WP_REST_Request $request): WP_REST_Response
    {
        $installed = self::installTime($request);
        $params = $request->get_url_params();
        $phase = $params['phase'] ?? '';
        $choice = $params['choice'] ?? '';
        if ($installed === null || !in_array($phase, ['start', 'continue'], true)
            || !preg_match('/^[A-Za-z0-9_-]{80,256}$/D', $choice)
            || ($_SERVER['REQUEST_URI'] ?? '') !== self::SCOPE . self::PRODUCT_ROUTE . '/' . $phase . '/' . $choice) {
            return self::response(404);
        }
        $seen = self::flags($request);
        if ($seen['get']) {
            self::recordHop($request, $seen, $phase);
        }
        return self::withFixture($installed, static function (ImpactShop_Guest_Stage_Storage $fixture) use ($request, $phase, $installed): WP_REST_Response {
            $result = $phase === 'start'
                ? ImpactShop_Sharity_Guest_Link::start($request)
                : ImpactShop_Sharity_Guest_Link::complete($request);
            if ($result->get_status() === 204) {
                return self::response(204);
            }
            $location = $result->get_headers()['Location'] ?? null;
            if ($phase === 'start' && $result->get_status() === 303 && self::productHandoff($location, 'continue')) {
                return self::response(303, null, $location);
            }
            if ($phase === 'continue' && $result->get_status() === 302
                && self::bindingMatches($fixture, $location)) {
                return self::response(302, null, self::PREFIX . 'finish/' . self::finishKey($installed));
            }
            return self::response(503);
        });
    }

    private static function productHandoff($url, string $phase): bool
    {
        $prefix = self::productBase() . '/' . $phase . '/';
        return is_string($url) && str_starts_with($url, $prefix)
            && preg_match('/^[A-Za-z0-9_-]{80,256}$/D', substr($url, strlen($prefix))) === 1;
    }

    private static function bindingMatches(ImpactShop_Guest_Stage_Storage $fixture, $location): bool
    {
        $prefix = 'https://go.dognet.com/?';
        if (!is_string($location) || !str_starts_with($location, $prefix)) {
            return false;
        }
        parse_str(substr($location, strlen($prefix)), $params);
        $token = $params['d1'] ?? null;
        if (count($params) !== 5 || !is_string($token) || !preg_match('/^sat1_[A-Za-z0-9_-]{43}$/D', $token)
            || ($params['cid'] ?? null) !== '223' || ($params['chid'] ?? null) !== '26081'
            || ($params['refid'] ?? null) !== 'fixture_only' || ($params['url'] ?? null) !== 'https://www.visionexpress.hu/') {
            return false;
        }
        return $fixture->bindingMatches(self::NGO, self::REVISION, hash('sha256', $token));
    }

    private static function withFixture(int $installed, callable $call): WP_REST_Response
    {
        global $wpdb;
        $module = __DIR__ . '/impactshop-sharity-guest-link.php';
        if (!class_exists('ImpactShop_Sharity_Guest_Link', false) || !is_file($module) || is_link($module)
            || hash_file('sha256', $module) !== self::PRODUCT_SHA || !class_exists(SQLite3::class)
            || get_option('impactshop_sharity_guest_visionexpress_v1', null) !== null) {
            return self::response(503);
        }
        $directory = dirname(self::DATABASE);
        if (realpath($directory) !== $directory || (@fileperms($directory) & 0777) !== 0700
            || !is_file(self::DATABASE) || is_link(self::DATABASE) || (@fileperms(self::DATABASE) & 0777) !== 0600) {
            return self::response(503);
        }
        $original = $wpdb;
        $filters = [];
        try {
            // Prime WordPress' request-local salt and URL options on its original connection.
            wp_salt('auth');
            $options = [
                'home' => get_option('home'),
                'siteurl' => get_option('siteurl'),
                'permalink_structure' => get_option('permalink_structure'),
                'impactshop_sharity_guest_visionexpress_v1' => [
                    'dognetBase' => 'https://go.dognet.com/?cid=223&chid=26081&refid=fixture_only',
                    'revision' => self::REVISION,
                    'expiresAt' => $installed + 600,
                ],
                'impactshop_sharity_affiliate_runtime_enabled' => '1',
                'impactshop_sharity_affiliate_binding_schema' => '1',
            ];
            foreach ($options as $name => $value) {
                $filters['pre_option_' . $name] = static fn () => $value;
            }
            $filters['rest_url'] = static fn ($url, $path) => ltrim((string) $path, '/') === self::PRODUCT_ROUTE
                ? self::productBase() : $url;
            $filters['pre_http_request'] = static fn () => new WP_Error('synthetic_fixture_egress_denied');
            $fixture = new ImpactShop_Guest_Stage_Storage(self::DATABASE);
            foreach ($filters as $name => $filter) {
                add_filter($name, $filter, PHP_INT_MAX, 2);
            }
            $wpdb = $fixture;
            return $call($fixture);
        } catch (Throwable $error) {
            return self::response(503);
        } finally {
            $wpdb = $original;
            foreach ($filters as $name => $filter) {
                remove_filter($name, $filter, PHP_INT_MAX);
            }
        }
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
<button id="remove" disabled>Távolítsd el a tesztworkert</button>
<script>
const settings = __SETTINGS__;
const byId = id => document.getElementById(id);
const service = navigator.serviceWorker;
const install = byId('install');
const remove = byId('remove');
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
    return {exact, owned};
}

function reportFailure() {
    byId('error').textContent = 'A tesztworker állapota nem igazolható.';
}

if (service) {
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

    private static function recordHop(WP_REST_Request $request, array $seen, string $phase): void
    {
        if (is_link(self::FLAGS_LOG) || !is_file(self::FLAGS_LOG) || (@fileperms(self::FLAGS_LOG) & 0777) !== 0600) {
            return;
        }
        $entry = sprintf(
            "SHARITY_FIXTURE_HOP phase=%d anonymous=1 get=%d navigate=%d document=%d activation=%d prefetch=%d"
            . " php_mode=%d php_dest=%d php_user=%d php_prefetch=%d rest_mode=%d rest_dest=%d rest_user=%d\n",
            $phase === 'start' ? 0 : 1,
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

// Only the query shapes used by the exact guest module are supported in this fixture.
final class ImpactShop_Guest_Stage_Storage
{
    private const TABLE = 'fixture_impactshop_affiliate_intents';
    private const FIELDS = [
        'request_key_hash', 'request_payload_hash', 'subject_ref', 'ngo_ref', 'partner_key', 'provider_key',
        'provider_program_ref', 'provider_scope_ref', 'authority_snapshot_ref', 'disclosure_version',
        'source_placement', 'status', 'activation_id', 'provider_token_hash', 'created_at', 'redirected_at',
        'intent_expires_at', 'delete_after',
    ];

    public string $prefix = 'fixture_';
    public string $last_error = '';
    private bool $suppressed = false;
    private SQLite3 $db;

    public function __construct(string $filename)
    {
        $this->db = new SQLite3($filename, SQLITE3_OPEN_READWRITE);
        $this->db->enableExceptions(true);
        $this->db->busyTimeout(1500);
    }

    public function prepare(string $sql, string $value): array
    {
        return [$sql, $value];
    }

    public function suppress_errors(bool $value): bool
    {
        $previous = $this->suppressed;
        $this->suppressed = $value;
        return $previous;
    }

    public function get_results(array|string $query, $format = null): array
    {
        if (is_array($query)
            && $query[0] === 'SELECT sharity_ngo_id, name FROM fixture_sharity_ngo_catalog WHERE sharity_ngo_id=%s AND is_active=1 LIMIT 2') {
            return $this->read('SELECT sharity_ngo_id, name FROM ngos WHERE sharity_ngo_id=? AND is_active=1 LIMIT 2', [$query[1]]);
        }
        if ($query === "SHOW INDEX FROM fixture_impactshop_affiliate_intents WHERE Key_name='request_key_hash'") {
            $index = $this->read("SELECT name FROM pragma_index_list('intents') WHERE name='request_key_hash' AND [unique]=1 AND partial=0", []);
            $columns = $this->read("SELECT name FROM pragma_index_info('request_key_hash')", []);
            return $index !== [] && $columns === [['name' => 'request_key_hash']]
                ? [['Column_name' => 'request_key_hash', 'Non_unique' => '0', 'Sub_part' => null]] : [];
        }
        throw new RuntimeException('Unexpected fixture query');
    }

    public function get_row(array $query, $format = null): ?array
    {
        [$sql, $value] = $query;
        if ($sql === 'SHOW COLUMNS FROM fixture_impactshop_affiliate_intents LIKE %s'
            && in_array($value, ['request_payload_hash', 'provider_scope_ref'], true)) {
            $column = $this->read("SELECT name, type, [notnull] FROM pragma_table_info('intents') WHERE name=?", [$value])[0] ?? null;
            return $column === null ? null : [
                'Field' => $column['name'],
                'Type' => $column['type'],
                'Null' => $column['notnull'] === 0 ? 'YES' : 'NO',
            ];
        }
        if ($sql === 'SELECT * FROM fixture_impactshop_affiliate_intents WHERE request_key_hash=%s') {
            return $this->read('SELECT * FROM intents WHERE request_key_hash=?', [$value])[0] ?? null;
        }
        throw new RuntimeException('Unexpected fixture query');
    }

    public function insert(string $table, array $record): int
    {
        if ($table !== self::TABLE || array_keys($record) !== self::FIELDS) {
            throw new RuntimeException('Unexpected fixture insert');
        }
        $this->read('INSERT INTO intents (' . implode(', ', self::FIELDS) . ') SELECT '
            . implode(',', array_fill(0, count(self::FIELDS), '?'))
            . ' WHERE NOT EXISTS (SELECT 1 FROM intents) ON CONFLICT(request_key_hash) DO NOTHING',
            array_values($record));
        if ($this->db->changes() === 0) {
            throw new mysqli_sql_exception('Fixture duplicate', 1062);
        }
        return $this->db->changes();
    }

    public function bindingMatches(string $ngo, string $revision, string $tokenHash): bool
    {
        $rows = $this->read('SELECT ngo_ref, provider_key, provider_program_ref, provider_scope_ref, authority_snapshot_ref, provider_token_hash FROM intents LIMIT 2', []);
        return $rows === [[
            'ngo_ref' => $ngo,
            'provider_key' => 'dognet',
            'provider_program_ref' => 'dognet:223',
            'provider_scope_ref' => '26081',
            'authority_snapshot_ref' => $revision,
            'provider_token_hash' => $tokenHash,
        ]];
    }

    private function read(string $sql, array $values): array
    {
        $statement = $this->db->prepare($sql);
        foreach ($values as $index => $value) {
            $statement->bindValue($index + 1, (string) $value, SQLITE3_TEXT);
        }
        $result = $statement->execute();
        $rows = [];
        if ($result->numColumns() !== 0) {
            while (($row = $result->fetchArray(SQLITE3_ASSOC)) !== false) {
                $rows[] = $row;
            }
        }
        $result->finalize();
        $statement->close();
        return $rows;
    }
}

if (realpath(ABSPATH) === '/home/sharityh/app-staging') {
    add_action('rest_api_init', [ImpactShop_Sharity_Guest_Navigation_Probe::class, 'register']);
    add_filter('rest_pre_serve_request', [ImpactShop_Sharity_Guest_Navigation_Probe::class, 'serveRaw'], 10, 2);
}
