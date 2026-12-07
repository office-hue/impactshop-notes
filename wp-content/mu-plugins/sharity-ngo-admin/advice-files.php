<?php

const SHARITY_ADVICE_MAX_BYTES = 3 * 1024 * 1024;
const SHARITY_ADVICE_FILE_TYPES = [
    'text/plain' => 'txt',
    'application/pdf' => 'pdf',
    'image/jpeg' => 'jpg',
    'image/png' => 'png',
];

function sharity_ngo_admin_advice_file_type(string $bytes): ?string
{
    if ($bytes === '' || strlen($bytes) > SHARITY_ADVICE_MAX_BYTES) {
        return null;
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
    if ($mime === 'text/plain' && (preg_match('//u', $bytes) !== 1 || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $bytes))) {
        return null;
    }
    return isset(SHARITY_ADVICE_FILE_TYPES[$mime]) ? $mime : null;
}

function sharity_ngo_admin_advice_file_root(): string
{
    $configured = defined('SHARITY_NGO_ADVICE_FILE_ROOT') ? SHARITY_NGO_ADVICE_FILE_ROOT : '';
    $root = is_string($configured) && str_starts_with($configured, '/') ? realpath($configured) : false;
    $wpRoot = realpath(ABSPATH);
    $docRoot = empty($_SERVER['DOCUMENT_ROOT']) ? $wpRoot : realpath($_SERVER['DOCUMENT_ROOT']);
    if ($root === false || $wpRoot === false || $docRoot === false || $root === '/'
        || $root !== rtrim($configured, '/') || !is_dir($root) || !is_writable($root)
        || (fileperms($root) & 0777) !== 0700) {
        throw new RuntimeException('Invalid private advice storage.');
    }
    foreach ([$wpRoot, $docRoot] as $webRoot) {
        if ($root === $webRoot || str_starts_with($root . '/', rtrim($webRoot, '/') . '/')) {
            throw new RuntimeException('Advice storage must be outside the web root.');
        }
    }
    return $root;
}

function sharity_ngo_admin_advice_file_path(string $root, string $caseId, int $slot): string
{
    if (preg_match('/\A[0-9a-f]{32}\z/', $caseId) !== 1 || $slot < 1 || $slot > 3) {
        throw new InvalidArgumentException('Invalid advice attachment address.');
    }
    return $root . '/' . $caseId . '_' . $slot . '.bin';
}

function sharity_ngo_admin_advice_file_put(string $path, string $bytes): void
{
    // One writer holds the case row lock. A deterministic temporary file also
    // lets the draft cleanup remove an interrupted write after a process crash.
    $temporary = $path . '.partial';
    if (is_link($path) || is_link($temporary)
        || (file_exists($temporary) && !@unlink($temporary))) {
        throw new RuntimeException('Invalid partial advice attachment.');
    }
    $file = @fopen($temporary, 'xb');
    if ($file === false) {
        throw new RuntimeException('Cannot stage advice attachment.');
    }
    try {
        $size = strlen($bytes);
        if (!@chmod($temporary, 0600) || @fwrite($file, $bytes) !== $size || !@fsync($file)
            || !@rename($temporary, $path)) {
            throw new RuntimeException('Incomplete advice attachment write.');
        }
        sharity_ngo_admin_advice_sync_directory(dirname($path));
    } finally {
        fclose($file);
        if (is_file($temporary)) {
            @unlink($temporary);
        }
    }
}

function sharity_ngo_admin_advice_sync_directory(string $path): void
{
    $directory = @fopen($path, 'rb');
    if ($directory === false) {
        throw new RuntimeException('Advice directory could not be opened.');
    }
    try {
        if (!@fsync($directory)) {
            throw new RuntimeException('Advice directory could not be synchronized.');
        }
    } finally {
        fclose($directory);
    }
}

function sharity_ngo_admin_advice_file_read(string $path, int $size, string $hash): string
{
    $bytes = !is_link($path) && is_file($path) ? @file_get_contents($path, false, null, 0, SHARITY_ADVICE_MAX_BYTES + 1) : false;
    if ($bytes === false || strlen($bytes) !== $size || !hash_equals($hash, hash('sha256', $bytes))) {
        throw new RuntimeException('Advice attachment cannot be verified.');
    }
    return $bytes;
}
