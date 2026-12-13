<?php
declare(strict_types=1);

namespace Sharity\StageGuestSource;

const HOST = 'app.sharity.hu';
const DIRECTORY = '/home/sharityh/app-staging/wp-content/plugins/sharity-impact-mini';
const PATH = '/impactshop-staging/wp-content/plugins/sharity-impact-mini/sharity-agent-dynamic-source-d08c41.php';
const RECEIPT_DIR = '/home/sharityh/tmp/sharity-agent-dynamic-source-d08c41';
const B_ID = '9100000217';
const B_NAME = 'Képzeletbeli Holdvitorla Egyesület';

function fail(int $status): never
{
    http_response_code($status);
    exit;
}

/** One bounded record per phase. No raw target, request metadata or identifier. */
function record(string $phase, array $fields): void
{
    $path = RECEIPT_DIR . '/proof.jsonl';
    clearstatcache(true);
    $parent = @lstat(RECEIPT_DIR);
    $file = @lstat($path);
    if (realpath($path) !== $path || !is_array($parent) || !is_array($file)
        || ($parent['mode'] & 0170777) !== 0040700 || ($file['mode'] & 0170777) !== 0100600
        || $parent['uid'] !== $file['uid'] || $file['nlink'] !== 1) {
        fail(503);
    }
    $stream = @fopen($path, 'r+b');
    if ($stream === false) {
        fail(503);
    }
    try {
        $opened = fstat($stream);
        if (!is_array($opened) || $opened['dev'] !== $file['dev'] || $opened['ino'] !== $file['ino']
            || !flock($stream, LOCK_EX | LOCK_NB)) {
            fail(503);
        }
        $existing = stream_get_contents($stream, 4097);
        if ($existing === false || strlen($existing) > 4096) {
            fail(503);
        }
        $phases = [];
        foreach (explode("\n", rtrim($existing, "\n")) as $line) {
            if ($line !== '') {
                $row = json_decode($line, true);
                if (!is_array($row) || !in_array($row['phase'] ?? '', ['control', 'catalogue', 'issue'], true)) {
                    fail(503);
                }
                $phases[] = $row['phase'];
            }
        }
        if (in_array($phase, $phases, true) || ($phase === 'issue' && $phases !== ['control', 'catalogue'])) {
            fail(409);
        }
        $line = json_encode(['phase' => $phase] + $fields, JSON_THROW_ON_ERROR) . "\n";
        if (!str_ends_with($existing, "\n") && $existing !== '') {
            fail(503);
        }
        if (fwrite($stream, $line) !== strlen($line) || !fflush($stream)) {
            fail(503);
        }
    } finally {
        fclose($stream);
    }
}

header('Cache-Control: private, no-store, max-age=0');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');

$now = time();
$installed = filemtime(__FILE__);
if (realpath(__DIR__) !== DIRECTORY || ($_SERVER['HTTP_HOST'] ?? '') !== HOST
    || (!in_array(strtolower($_SERVER['HTTPS'] ?? ''), ['1', 'on'], true) && ($_SERVER['SERVER_PORT'] ?? '') !== '443')
    || $installed === false || $installed > $now || $now >= $installed + 600) {
    fail(404);
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    fail(405);
}
foreach (['HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION', 'HTTP_COOKIE', 'HTTP_PURPOSE',
    'HTTP_SEC_PURPOSE', 'HTTP_X_PURPOSE', 'HTTP_X_WP_NONCE', 'HTTP_X_HTTP_METHOD_OVERRIDE'] as $name) {
    if (($_SERVER[$name] ?? '') !== '') {
        fail(400);
    }
}
$query = $_SERVER['QUERY_STRING'] ?? '';
if (!in_array($query, ['', 'preview=true', 'ngoId=' . B_ID], true)
    || ($_SERVER['REQUEST_URI'] ?? '') !== PATH . ($query === '' ? '' : '?' . $query)) {
    fail(404);
}

try {
    if ($query === 'ngoId=' . B_ID) {
        $until = min($now + 180, $installed + 600);
        // Same AES-256-GCM envelope as the #339 issuer, using a disposable
        // per-request key and a fragment on a fixed, non-merchant static URL.
        $choice = ['ngo' => B_ID, 'nonce' => bin2hex(random_bytes(16)), 'until' => $until];
        $iv = random_bytes(12);
        $ciphertext = openssl_encrypt(json_encode($choice, JSON_THROW_ON_ERROR), 'aes-256-gcm',
            random_bytes(32), OPENSSL_RAW_DATA, $iv, $tag, 'start');
        if ($ciphertext === false) {
            fail(503);
        }
        $fragment = rtrim(strtr(base64_encode($iv . $tag . $ciphertext), '+/', '-_'), '=');
        $href = 'https://' . HOST . '/robots.txt?preview=true#dynamic-fixture-' . $fragment;
        $expires = gmdate('Y-m-d\TH:i:s\Z', $until);
        $body = json_encode(['ngoId' => B_ID, 'ngoName' => B_NAME, 'merchantDomain' => HOST,
            'issuedUrl' => $href, 'expiresAt' => $expires], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        record('issue', ['mintedAt' => gmdate('Y-m-d\TH:i:s\Z', $now), 'expiresAt' => $expires,
            'issuedUrlSha256' => hash('sha256', $href)]);
    } else {
        $body = json_encode([
            ['ngoId' => '9100000216', 'ngoName' => 'Képzeletbeli Tükörsziget Alapítvány'],
            ['ngoId' => B_ID, 'ngoName' => B_NAME, 'issuerUrl' => 'https://' . HOST . PATH . '?ngoId=' . B_ID],
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        record($query === 'preview=true' ? 'control' : 'catalogue', ['readAt' => gmdate('Y-m-d\TH:i:s\Z', $now)]);
    }
} catch (\Throwable) {
    fail(503);
}
header('Content-Type: application/json; charset=utf-8');
echo $body;
