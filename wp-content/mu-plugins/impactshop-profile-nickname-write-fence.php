<?php
/**
 * Plugin Name: ImpactShop Profile Nickname Write Fence
 * Description: Keep nickname writes paused independently of the profile layout release.
 */

if (!defined('ABSPATH')) {
    exit;
}

// WordPress has already run authentication, owner policy and route permissions.
// The registered route (not the raw URL or a particular callback) defines scope.
$impactshop_nickname_fence = static function ($result, WP_REST_Request $request, string $route) {
    if ($route !== '/impact/v1/identity/profile' || $request->get_method() !== 'POST') {
        return $result;
    }

    $response = new WP_REST_Response([
        'code' => 'impactshop_profile_nickname_paused',
        'message' => 'A becenév módosítása átmenetileg nem elérhető.',
    ], 503);
    $response->header('Cache-Control', 'private, no-store, max-age=0');
    $response->header('Vary', 'Cookie');
    return $response;
};
add_filter('rest_dispatch_request', $impactshop_nickname_fence, PHP_INT_MAX, 3);

// Use the native action-less AJAX entry, never the Profile API: without this
// probe the core rejects the missing action instead of dispatching a profile GET.
$impactshop_fence_challenge = $_SERVER['HTTP_X_IMPACTSHOP_NICKNAME_FENCE_CHALLENGE'] ?? '';
if (defined('DOING_AJAX') && DOING_AJAX === true && defined('WP_ADMIN') && WP_ADMIN === true
    && ($_SERVER['REQUEST_METHOD'] ?? '') === 'HEAD'
    && ($_SERVER['HTTP_HOST'] ?? '') === 'app.sharity.hu'
    && in_array($_SERVER['REQUEST_URI'] ?? '', [
        '/wp-admin/admin-ajax.php',
        '/impactshop-staging/wp-admin/admin-ajax.php',
    ], true)
    && is_ssl()
    && ($_SERVER['QUERY_STRING'] ?? '') === ''
    && ($_SERVER['HTTP_COOKIE'] ?? '') === '' && empty($_COOKIE)
    && ($_SERVER['HTTP_AUTHORIZATION'] ?? '') === ''
    && ($_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '') === ''
    && !isset($_SERVER['PHP_AUTH_USER']) && !isset($_SERVER['PHP_AUTH_PW']) && !isset($_SERVER['PHP_AUTH_DIGEST'])
    && ($_SERVER['HTTP_X_WP_NONCE'] ?? '') === ''
    && in_array($_SERVER['CONTENT_LENGTH'] ?? '', ['', '0'], true)
    && ($_SERVER['HTTP_TRANSFER_ENCODING'] ?? '') === ''
    && empty($_GET) && empty($_POST)
    && is_string($impactshop_fence_challenge) && preg_match('/\A[0-9a-f]{32}\z/', $impactshop_fence_challenge) === 1
    && is_readable(ABSPATH . 'wp-admin/admin-ajax.php')
    && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(ABSPATH . 'wp-admin/admin-ajax.php')
    && file_get_contents('php://input', false, null, 0, 1) === ''
) {
    add_action('muplugins_loaded', static function () use ($impactshop_nickname_fence, $impactshop_fence_challenge): void {
        if (!headers_sent()) {
            header('Cache-Control: private, no-store, max-age=0');
            if (has_filter('rest_dispatch_request', $impactshop_nickname_fence) === PHP_INT_MAX) {
                http_response_code(204);
                header('X-ImpactShop-Nickname-Fence-Proof: ' .
                    hash('sha256', 'impactshop-nickname-fence-v1:' . $impactshop_fence_challenge));
            } else {
                http_response_code(503);
            }
        }
        exit;
    }, PHP_INT_MIN);
}
unset($impactshop_nickname_fence, $impactshop_fence_challenge);
