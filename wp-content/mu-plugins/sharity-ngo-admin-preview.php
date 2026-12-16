<?php
/**
 * Plugin Name: Sharity NGO Admin Preview Sign-In
 * Description: Staging-only handoff for two synthetic Civil Admin owners.
 */

if (!defined('ABSPATH')) {
    return;
}

const SHARITY_NGO_PREVIEW_WP_ROOT = 'https://app.sharity.hu/impactshop-staging';
const SHARITY_NGO_PREVIEW_ROUTE = '/ngo-admin/preview-handoff/';
const SHARITY_NGO_PREVIEW_CALLBACK = '/api/sharity/ngo-admin/session/callback';
const SHARITY_NGO_PREVIEW_INTENT = 'ngo-admin-preview';
const SHARITY_NGO_PREVIEW_ISOLATED_HOST = 'ngo-preview.sharity.hu';
const SHARITY_NGO_PREVIEW_ISOLATED_DB = 'sharityh_ngo_preview';

function sharity_ngo_preview_config(): ?array
{
    global $wpdb;
    if (!defined('DB_NAME')) {
        return null;
    }

    $target = match (DB_NAME) {
        'sharityh_ngo_stage' => ['stg_', SHARITY_NGO_PREVIEW_WP_ROOT, 'https://app.sharity.hu'],
        SHARITY_NGO_PREVIEW_ISOLATED_DB => ['ngoprv_', 'https://' . SHARITY_NGO_PREVIEW_ISOLATED_HOST, 'https://' . SHARITY_NGO_PREVIEW_ISOLATED_HOST],
        default => null,
    };
    if ($target === null) {
        return null;
    }
    [$prefix, $wordpressRoot, $wordpressOrigin] = $target;
    if ($wpdb->prefix !== $prefix || rtrim((string) get_option('siteurl'), '/') !== $wordpressRoot) {
        return null;
    }
    if (DB_NAME === SHARITY_NGO_PREVIEW_ISOLATED_DB && (wp_get_environment_type() !== 'staging'
        || rtrim((string) get_option('home'), '/') !== $wordpressRoot)) {
        return null;
    }

    $settings = get_option('sharity_ngo_admin_preview_auth', []);
    if (!is_array($settings)) {
        return null;
    }
    $origin = $settings['origin'] ?? null;
    $key = $settings['key'] ?? null;
    $owners = $settings['owners'] ?? null;
    if (!is_string($origin) || preg_match('~^https://[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.vercel\.app$~D', $origin) !== 1
        || !is_string($key) || preg_match('/^[A-Za-z0-9_-]{43}$/D', $key) !== 1
        || !is_array($owners) || !array_is_list($owners) || count($owners) !== 2
        || !is_string($owners[0]) || !is_string($owners[1]) || $owners[0] === $owners[1]
        || preg_match('/^[a-z0-9]{10,12}$/D', $owners[0]) !== 1 || preg_match('/^[a-z0-9]{10,12}$/D', $owners[1]) !== 1) {
        return null;
    }

    return [
        'origin' => $origin, 'key' => $key, 'owners' => $owners,
        'wordpress_root' => $wordpressRoot, 'wordpress_origin' => $wordpressOrigin, 'database' => DB_NAME,
    ];
}

function sharity_ngo_preview_isolated_request(): bool
{
    return (defined('DB_NAME') && DB_NAME === SHARITY_NGO_PREVIEW_ISOLATED_DB)
        || ($_SERVER['HTTP_HOST'] ?? '') === SHARITY_NGO_PREVIEW_ISOLATED_HOST;
}

function sharity_ngo_preview_isolated_read_config(): ?array
{
    if (($_SERVER['HTTP_HOST'] ?? '') !== SHARITY_NGO_PREVIEW_ISOLATED_HOST || !is_ssl()) {
        return null;
    }
    $config = sharity_ngo_preview_config();
    return ($config['database'] ?? null) === SHARITY_NGO_PREVIEW_ISOLATED_DB ? $config : null;
}

function sharity_ngo_preview_rest_gate($result, $server, WP_REST_Request $request)
{
    if (!sharity_ngo_preview_isolated_request()) {
        return $result;
    }
    $method = $request->get_method();
    if (sharity_ngo_preview_isolated_read_config() === null || ($_SERVER['REQUEST_METHOD'] ?? '') !== $method) {
        return sharity_ngo_preview_error(404);
    }
    $route = $request->get_route();
    $handoff = '/sharity/v1' . SHARITY_NGO_PREVIEW_ROUTE;
    if ($method === 'GET' && ($route === $handoff . 'prepare'
        || preg_match('~\A/sharity/v1/ngo-admin/advice(?:/[1-9][0-9]*/cases(?:/[a-f0-9]{32})?)?\z~', $route) === 1)) {
        return $result;
    }
    if ($method === 'POST' && in_array($route, [$handoff . 'start', $handoff . 'exchange'], true)) {
        return $result;
    }
    return sharity_ngo_preview_error(404);
}

add_filter('rest_pre_dispatch', 'sharity_ngo_preview_rest_gate', 0, 3);

function sharity_ngo_preview_response($body, int $status): WP_REST_Response
{
    $response = new WP_REST_Response($body, $status);
    $response->header('Cache-Control', 'private, no-store');
    $response->header('Referrer-Policy', 'no-referrer');
    $response->header('X-Robots-Tag', 'noindex, nofollow');
    return $response;
}

function sharity_ngo_preview_error(int $status): WP_REST_Response
{
    return sharity_ngo_preview_response(['ok' => false], $status);
}

function sharity_ngo_preview_b64(string $bytes): string
{
    return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
}

function sharity_ngo_preview_ticket(array $fields, array $config): ?array
{
    $state = $fields['state'] ?? null;
    $challenge = $fields['challenge'] ?? null;
    $expires = $fields['expires'] ?? null;
    $ticket = $fields['ticket'] ?? null;
    if (!is_string($state) || preg_match('/^[A-Za-z0-9_-]{43}$/D', $state) !== 1
        || !is_string($challenge) || preg_match('/^[A-Za-z0-9_-]{43}$/D', $challenge) !== 1
        || !is_string($expires) || preg_match('/^[0-9]{10}$/D', $expires) !== 1
        || !is_string($ticket) || preg_match('/^[a-f0-9]{64}$/D', $ticket) !== 1) {
        return null;
    }

    $now = time();
    $binding = implode("\n", ['ngo-admin-preview-start-v1', $config['origin'] . SHARITY_NGO_PREVIEW_CALLBACK, $expires, $state, $challenge]);
    if ((int) $expires <= $now || (int) $expires > $now + 125
        || !hash_equals(hash_hmac('sha256', $binding, $config['key']), $ticket)) {
        return null;
    }
    return compact('state', 'challenge', 'expires', 'ticket');
}

function sharity_ngo_preview_prepare(WP_REST_Request $request): WP_REST_Response
{
    $config = sharity_ngo_preview_config();
    if ($config === null) {
        return sharity_ngo_preview_error(404);
    }
    $fields = sharity_ngo_preview_ticket($request->get_query_params(), $config);
    if ($fields === null) {
        return sharity_ngo_preview_error(403);
    }

    $action = $config['wordpress_root'] . '/wp-json/sharity/v1' . SHARITY_NGO_PREVIEW_ROUTE . 'start';
    $html = '<!doctype html><html lang="hu"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>Civil Admin tesztbelépés</title><h1>Civil Admin tesztbelépés</h1>'
        . '<form method="post" action="' . esc_attr($action) . '">';
    foreach ($fields as $name => $value) {
        $html .= '<input type="hidden" name="' . esc_attr($name) . '" value="' . esc_attr($value) . '">';
    }
    $html .= '<button type="submit">Folytatás a Civil Adminba</button></form></html>';
    $response = sharity_ngo_preview_response($html, 200);
    $response->header('Content-Type', 'text/html; charset=utf-8');
    // Keep the staging Origin on the form POST without sending the signed URL as the Referer.
    $response->header('Referrer-Policy', 'strict-origin');
    // Chromium also checks form-action on the 303 response to this form.
    $callback = $config['origin'] . SHARITY_NGO_PREVIEW_CALLBACK;
    $response->header('Content-Security-Policy', "default-src 'none'; form-action 'self' {$callback}; base-uri 'none'; frame-ancestors 'none'");
    $response->header('X-Content-Type-Options', 'nosniff');
    return $response;
}

function sharity_ngo_preview_serve_html(bool $served, $response, WP_REST_Request $request): bool
{
    if (!$served && $request->get_route() === '/sharity/v1' . SHARITY_NGO_PREVIEW_ROUTE . 'prepare'
        && $response instanceof WP_REST_Response && $response->get_status() === 200 && is_string($response->get_data())) {
        echo $response->get_data();
        return true;
    }
    return $served;
}

function sharity_ngo_preview_connection(string $database): ?mysqli
{
    global $wpdb;
    $db = $wpdb->dbh;
    if (!$db instanceof mysqli || !function_exists('impactshop_identity_owner_grant_table')) {
        return null;
    }
    $check = $db->query($wpdb->prepare(
        'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()
         AND TABLE_SCHEMA = %s AND ENGINE = %s AND TABLE_NAME IN (%s, %s, %s)',
        $database,
        'InnoDB',
        $wpdb->prefix . 'impact_sharity_web_handoffs',
        $wpdb->prefix . 'impact_sharity_web_sessions',
        impactshop_identity_owner_grant_table()
    ));
    return $check instanceof mysqli_result && (int) $check->fetch_row()[0] === 3 ? $db : null;
}

function sharity_ngo_preview_state_hash(string $origin, string $state): string
{
    return hash('sha256', "ngo-admin-preview\n" . $origin . "\n" . $state);
}

function sharity_ngo_preview_start(WP_REST_Request $request): WP_REST_Response
{
    $config = sharity_ngo_preview_config();
    if ($config === null) {
        return sharity_ngo_preview_error(404);
    }
    $fields = sharity_ngo_preview_ticket($request->get_body_params(), $config);
    $owner = $_COOKIE['impactshop_pseudo_id'] ?? '';
    if ($request->get_header('origin') !== $config['wordpress_origin'] || $fields === null
        || !is_string($owner) || !in_array($owner, $config['owners'], true)
        || !is_callable(['ImpactShop_Sharity_Web_Session', 'owner_grant_active'])
        || !function_exists('impactshop_identity_owner_current_valid_grant_hash')) {
        return sharity_ngo_preview_error(403);
    }

    try {
        $grant = impactshop_identity_owner_current_valid_grant_hash();
        if (!is_string($grant) || ImpactShop_Sharity_Web_Session::owner_grant_active($grant, $owner) !== true) {
            return sharity_ngo_preview_error(403);
        }
        global $wpdb;
        $db = sharity_ngo_preview_connection($config['database']);
        if ($db === null) {
            return sharity_ngo_preview_error(503);
        }
        $state = $fields['state'];
        $code = 'ngo_preview_code_' . sharity_ngo_preview_b64(hash_hmac('sha256', "ngo-admin-preview-code-v1\n" . $config['origin'] . "\n" . $state, $config['key'], true));
        $table = $wpdb->prefix . 'impact_sharity_web_handoffs';
        $inserted = $db->query($wpdb->prepare(
            "INSERT INTO {$table} (code_hash, pseudo_id, owner_grant_hash, state_hash, code_challenge, return_intent, status, issued_at_utc, expires_at_utc)
             VALUES (%s, %s, %s, %s, %s, %s, 'issued', UTC_TIMESTAMP(), %s)",
            hash('sha256', $code),
            $owner,
            $grant,
            sharity_ngo_preview_state_hash($config['origin'], $state),
            $fields['challenge'],
            SHARITY_NGO_PREVIEW_INTENT,
            gmdate('Y-m-d H:i:s', (int) $fields['expires'])
        ));
        if ($inserted !== true || $db->affected_rows !== 1) {
            return sharity_ngo_preview_error(503);
        }
        $response = sharity_ngo_preview_response(null, 303);
        $response->header('Location', $config['origin'] . SHARITY_NGO_PREVIEW_CALLBACK . '?' . http_build_query(compact('code', 'state'), '', '&', PHP_QUERY_RFC3986));
        return $response;
    } catch (mysqli_sql_exception $error) {
        return sharity_ngo_preview_error($error->getCode() === 1062 ? 409 : 503);
    } catch (Throwable $error) {
        return sharity_ngo_preview_error(503);
    }
}

function sharity_ngo_preview_exchange(WP_REST_Request $request): WP_REST_Response
{
    $config = sharity_ngo_preview_config();
    if ($config === null) {
        return sharity_ngo_preview_error(404);
    }
    if (!hash_equals('Bearer ' . $config['key'], (string) $request->get_header('authorization'))) {
        return sharity_ngo_preview_error(401);
    }
    $payload = $request->get_json_params();
    $code = $payload['code'] ?? null;
    $state = $payload['state'] ?? null;
    $verifier = $payload['verifier'] ?? null;
    if (($payload['preview_origin'] ?? null) !== $config['origin']
        || !is_string($code) || preg_match('/^ngo_preview_code_[A-Za-z0-9_-]{43}$/D', $code) !== 1
        || !is_string($state) || preg_match('/^[A-Za-z0-9_-]{43}$/D', $state) !== 1
        || !is_string($verifier) || preg_match('/^[A-Za-z0-9_-]{43}$/D', $verifier) !== 1) {
        return sharity_ngo_preview_error(400);
    }

    $db = null;
    $inTransaction = false;
    try {
        global $wpdb;
        $db = sharity_ngo_preview_connection($config['database']);
        if ($db === null || !is_callable(['ImpactShop_Sharity_Web_Session', 'owner_grant_active'])
            || !is_callable(['ImpactShop_Sharity_Web_Session', 'subject_ref_for_pseudo'])) {
            return sharity_ngo_preview_error(503);
        }
        $thread = $db->thread_id;
        if (!$db->begin_transaction()) {
            return sharity_ngo_preview_error(503);
        }
        $inTransaction = true;
        $handoffs = $wpdb->prefix . 'impact_sharity_web_handoffs';
        $sessions = $wpdb->prefix . 'impact_sharity_web_sessions';
        $codeHash = hash('sha256', $code);
        $result = $db->query($wpdb->prepare(
            "SELECT pseudo_id, owner_grant_hash, state_hash, code_challenge FROM {$handoffs}
             WHERE code_hash = %s AND return_intent = %s AND status = 'issued' AND expires_at_utc > UTC_TIMESTAMP() FOR UPDATE",
            $codeHash,
            SHARITY_NGO_PREVIEW_INTENT
        ));
        if (!$result instanceof mysqli_result) {
            return sharity_ngo_preview_error(503);
        }
        $handoff = $result->fetch_assoc();
        if (!is_array($handoff) || !in_array($handoff['pseudo_id'], $config['owners'], true)
            || !hash_equals($handoff['state_hash'], sharity_ngo_preview_state_hash($config['origin'], $state))
            || !hash_equals($handoff['code_challenge'], sharity_ngo_preview_b64(hash('sha256', $verifier, true)))) {
            return sharity_ngo_preview_error(403);
        }
        $pseudo = $handoff['pseudo_id'];
        $grant = (string) $handoff['owner_grant_hash'];
        $active = ImpactShop_Sharity_Web_Session::owner_grant_active($grant, $pseudo, true);
        if ($wpdb->dbh !== $db || $db->thread_id !== $thread || $active === null) {
            return sharity_ngo_preview_error(503);
        }
        if (!$active) {
            return sharity_ngo_preview_error(403);
        }
        $used = $db->query($wpdb->prepare(
            "UPDATE {$handoffs} SET status = 'used', used_at_utc = UTC_TIMESTAMP()
             WHERE code_hash = %s AND return_intent = %s AND status = 'issued' AND expires_at_utc > UTC_TIMESTAMP()",
            $codeHash,
            SHARITY_NGO_PREVIEW_INTENT
        ));
        if ($used !== true || $db->affected_rows !== 1) {
            return sharity_ngo_preview_error(409);
        }
        $token = 'sw_session_' . sharity_ngo_preview_b64(random_bytes(32));
        $expires = time() + 600;
        $written = $db->query($wpdb->prepare(
            "INSERT INTO {$sessions} (session_hash, pseudo_id, owner_grant_hash, subject_ref, status, issued_at_utc, expires_at_utc)
             VALUES (%s, %s, %s, %s, 'active', UTC_TIMESTAMP(), %s)",
            hash('sha256', $token),
            $pseudo,
            $grant,
            ImpactShop_Sharity_Web_Session::subject_ref_for_pseudo($pseudo),
            gmdate('Y-m-d H:i:s', $expires)
        ));
        if ($written !== true || $db->affected_rows !== 1 || !$db->commit()) {
            return sharity_ngo_preview_error(503);
        }
        $inTransaction = false;
        return sharity_ngo_preview_response([
            'ok' => true,
            'preview_origin' => $config['origin'],
            'session_token' => $token,
            'expires_at' => gmdate('Y-m-d\TH:i:s\Z', $expires),
        ], 200);
    } catch (Throwable $error) {
        return sharity_ngo_preview_error(503);
    } finally {
        if ($inTransaction) {
            try {
                if (!$db->rollback()) {
                    error_log('ngo_admin_preview_rollback_unverified');
                }
            } catch (Throwable $error) {
                error_log('ngo_admin_preview_rollback_unverified');
            }
        }
    }
}

add_action('rest_api_init', static function (): void {
    if (sharity_ngo_preview_config() === null) {
        return;
    }
    foreach (['prepare' => 'GET', 'start' => 'POST', 'exchange' => 'POST'] as $operation => $method) {
        register_rest_route('sharity/v1', SHARITY_NGO_PREVIEW_ROUTE . $operation, [
            'methods' => $method,
            'callback' => 'sharity_ngo_preview_' . $operation,
            'permission_callback' => '__return_true',
        ]);
    }
});
add_filter('rest_pre_serve_request', 'sharity_ngo_preview_serve_html', 10, 3);
