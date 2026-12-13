<?php
declare(strict_types=1);

namespace Sharity\GuestRestIssuerProof;

if (!defined('ABSPATH')) {
    return;
}

const HOST = 'app.sharity.hu';
const WP_ROOT = '/home/sharityh/app';
const OFFER = '/sharity/v1/shopping/guest-visionexpress/offer/';
const GUEST_SHA = '918027a8a66a5586bc863845f262c9ddd6661c9ffca55072efcffa21791ca38f';
const RECEIPT_DIR = '/home/sharityh/tmp/sharity-guest-rest-issuer-proof-20261213';
const A_ID = '9000000137';
const B_ID = '9000000138';
const B_NAME = 'Képzeletbeli Holdvitorla Egyesület';

function isExactRequest(\WP_REST_Request $request, string $route): bool
{
    if (!defined('REST_REQUEST') || !REST_REQUEST || !is_ssl() || ($_SERVER['HTTP_HOST'] ?? '') !== HOST
        || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET' || $request->get_method() !== 'GET'
        || ($_SERVER['REQUEST_URI'] ?? '') !== '/wp-json' . $route || $request->get_body() !== ''
        || $_COOKIE !== [] || ($_SERVER['HTTP_COOKIE'] ?? '') !== ''
        || ($_SERVER['HTTP_AUTHORIZATION'] ?? '') !== '' || ($_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '') !== ''
        || ($request->get_header('authorization') ?? '') !== '') {
        return false;
    }

    foreach (['purpose', 'sec-purpose', 'x-purpose', 'x-wp-nonce', 'x-http-method-override'] as $header) {
        if ($request->get_header($header) !== null) {
            return false;
        }
    }

    $raw = $_SERVER['QUERY_STRING'] ?? '';
    if ($raw !== '' && (!str_starts_with($raw, 'rest_route=') || strpbrk($raw, '&;') !== false
        || rawurldecode(substr($raw, strlen('rest_route='))) !== $route)) {
        return false;
    }

    $query = $request->get_query_params();
    return ($raw === '' && $query === []) || $query === ['rest_route' => $route];
}

/** Append a bounded logical record to an already-created off-webroot sink. */
function record(string $phase, array $fields, int $now): bool
{
    $path = RECEIPT_DIR . '/proof.jsonl';
    clearstatcache(true);
    $parent = @lstat(RECEIPT_DIR);
    $file = @lstat($path);
    if (realpath($path) !== $path || !is_array($parent) || !is_array($file)
        || ($parent['mode'] & 0170777) !== 0040700 || ($file['mode'] & 0170777) !== 0100600
        || $parent['uid'] !== $file['uid'] || $file['nlink'] !== 1) {
        throw new \RuntimeException('Unavailable synthetic receipt');
    }
    $stream = @fopen($path, 'r+b');
    if ($stream === false) {
        throw new \RuntimeException('Unavailable synthetic receipt');
    }
    try {
        $opened = fstat($stream);
        if (!is_array($opened) || $opened['dev'] !== $file['dev'] || $opened['ino'] !== $file['ino']
            || !flock($stream, LOCK_EX | LOCK_NB)) {
            throw new \RuntimeException('Unavailable synthetic receipt lock');
        }
        $existing = stream_get_contents($stream, 4097);
        if ($existing === false || strlen($existing) > 4096
            || ($existing !== '' && !str_ends_with($existing, "\n"))) {
            throw new \RuntimeException('Invalid synthetic receipt');
        }

        $rows = [];
        foreach (explode("\n", rtrim($existing, "\n")) as $line) {
            if ($line !== '') {
                $rows[] = json_decode($line, true, 8, JSON_THROW_ON_ERROR);
            }
        }
        $phases = array_column($rows, 'phase');
        if ($phase === 'catalogue' && $rows !== []) {
            return false;
        }
        if ($phase === 'issue') {
            if ($phases !== ['catalogue', 'permit'] || count($rows) !== 2) {
                return false;
            }
            $permit = $rows[1]['permittedAt'] ?? null;
            if (!is_int($permit) || $permit > $now || $permit < $now - 90) {
                return false;
            }
        }

        $line = json_encode(['phase' => $phase] + $fields, JSON_THROW_ON_ERROR) . "\n";
        if (fwrite($stream, $line) !== strlen($line) || !fflush($stream)) {
            throw new \RuntimeException('Synthetic receipt not recorded');
        }
        return true;
    } finally {
        fclose($stream);
    }
}

function response(int $status, ?array $body = null): \WP_REST_Response
{
    return new \WP_REST_Response($body, $status, ['Cache-Control' => 'private, no-store, max-age=0',
        'Referrer-Policy' => 'no-referrer', 'X-Content-Type-Options' => 'nosniff']);
}

function intercept($result, \WP_REST_Server $server, \WP_REST_Request $request)
{
    $route = $request->get_route();
    if ($result !== null || !in_array($route, [OFFER . A_ID, OFFER . B_ID], true)
        || !isExactRequest($request, $route)) {
        return $result;
    }

    $installed = filemtime(__FILE__);
    $now = time();
    if (realpath(ABSPATH) !== WP_ROOT || realpath(__DIR__) !== WP_ROOT . '/wp-content/mu-plugins'
        || $installed === false || $installed > $now || $now >= $installed + 600
        || has_filter('query', [\ImpactShop_Sharity_Guest_Link::class, 'readOnlyQuery']) !== PHP_INT_MAX
        || @hash_file('sha256', __DIR__ . '/impactshop-sharity-guest-link.php') !== GUEST_SHA
        || get_option('impactshop_sharity_guest_visionexpress_v1', null) !== null) {
        return $result;
    }

    try {
        if ($route === OFFER . A_ID) {
            $catalogue = [
                ['ngoId' => A_ID, 'ngoName' => 'Képzeletbeli Szélcsengő Alapítvány'],
                ['ngoId' => B_ID, 'ngoName' => B_NAME, 'issuerUrl' => 'https://' . HOST . '/wp-json' . OFFER . B_ID],
            ];
            return record('catalogue', ['readAt' => gmdate('Y-m-d\TH:i:s\Z', $now)], $now)
                ? response(200, $catalogue) : response(409);
        }

        $until = min($now + 180, $installed + 600);
        // Same inert test envelope as the isolated stage fixture. No production key, URL or redemption path.
        $choice = ['ngo' => B_ID, 'nonce' => bin2hex(random_bytes(16)), 'until' => $until];
        $iv = random_bytes(12);
        $ciphertext = openssl_encrypt(json_encode($choice, JSON_THROW_ON_ERROR), 'aes-256-gcm',
            random_bytes(32), OPENSSL_RAW_DATA, $iv, $tag, 'start');
        if ($ciphertext === false) {
            return response(503);
        }
        $fragment = rtrim(strtr(base64_encode($iv . $tag . $ciphertext), '+/', '-_'), '=');
        $href = 'https://' . HOST . '/robots.txt?preview=true#dynamic-rest-fixture-' . $fragment;
        $expires = gmdate('Y-m-d\TH:i:s\Z', $until);
        if (!record('issue', ['mintedAt' => gmdate('Y-m-d\TH:i:s\Z', $now), 'expiresAt' => $expires,
            'issuedUrlSha256' => hash('sha256', $href)], $now)) {
            return response(409);
        }
        return response(200, ['ngoId' => B_ID, 'ngoName' => B_NAME, 'merchantDomain' => HOST,
            'issuedUrl' => $href, 'expiresAt' => $expires]);
    } catch (\Throwable) {
        return response(503);
    }
}

add_filter('rest_pre_dispatch', __NAMESPACE__ . '\intercept', PHP_INT_MAX, 3);
