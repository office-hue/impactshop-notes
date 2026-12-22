<?php

const SHARITY_NGO_REPORT_W1_FIXTURE_STATEMENT = 'Az átadás 2026 októberében történt.';
const SHARITY_NGO_REPORT_W1_FIXTURE_DRAFT_TEXT = 'Az NGO közlése szerint az átadás 2026 októberében történt. '
    . 'A bizonylat összesen 12 illusztrációs készlet átadását rögzíti.';
const SHARITY_NGO_REPORT_W1_PDF_SHA256 = '32f7e177092adfaf4b8472557c13a8ad31c617f1f34bafc4d6c79a9c33d5c118';

function sharity_ngo_report_w1_enabled(): bool
{
    return defined('SHARITY_NGO_REPORT_W1_SYNTHETIC') && SHARITY_NGO_REPORT_W1_SYNTHETIC === true
        && in_array(wp_get_environment_type(), ['local', 'staging'], true);
}

function sharity_ngo_report_w1_version(mixed $value): bool
{
    return is_int($value) && $value >= 1 && $value < 4294967295;
}

function sharity_ngo_report_w1_upload(WP_REST_Request $request): array|WP_REST_Response
{
    $bytes = $request->get_body();
    if (strlen($bytes) > SHARITY_ADVICE_MAX_BYTES) {
        return sharity_ngo_admin_error('file_too_large', 413);
    }
    if (strtolower(trim((string) $request->get_header('content-type'))) !== 'application/octet-stream') {
        return sharity_ngo_admin_error('unsupported_media', 415);
    }
    if (!preg_match('/\A"([1-9][0-9]{0,9})"\z/', trim((string) $request->get_header('if-match')), $match)
        || !sharity_ngo_report_w1_version((int) $match[1])) {
        return sharity_ngo_admin_error('invalid_report', 422);
    }
    if (sharity_ngo_admin_advice_file_type($bytes) !== 'application/pdf'
        || !preg_match('/\A%PDF-[12]\.[0-9](?:\r\n|\r|\n)/', $bytes)
        || !str_ends_with(rtrim($bytes, " \t\r\n\f"), '%%EOF')) {
        return sharity_ngo_admin_error('invalid_report', 422);
    }
    return ['version' => (int) $match[1], 'bytes' => $bytes, 'sha256' => hash('sha256', $bytes)];
}

function sharity_ngo_report_w1_payload(WP_REST_Request $request, bool $approve): ?array
{
    if (strlen($request->get_body()) > 8192
        || preg_match('/\Aapplication\/json(?:\s*;|\z)/i', (string) $request->get_header('content-type')) !== 1) {
        return null;
    }
    $input = json_decode($request->get_body(), true, 4);
    if (!is_array($input) || !sharity_ngo_report_w1_version($input['version'] ?? null)) {
        return null;
    }
    ksort($input);
    $keys = $approve ? ['draft_id', 'review_digest', 'version'] : ['request_id', 'version'];
    if (array_keys($input) !== $keys) {
        return null;
    }
    $id = $input[$approve ? 'draft_id' : 'request_id'];
    if (!is_string($id) || !preg_match('/\A[a-f0-9]{32}\z/', $id)
        || ($approve && (!is_string($input['review_digest']) || !preg_match('/\A[a-f0-9]{64}\z/', $input['review_digest'])))) {
        return null;
    }
    return $input;
}

function sharity_ngo_report_w1_draft(string $draftId, array $report, array $evidence, array $caseScope): ?array
{
    $source = $evidence[1] ?? null;
    if ($report['period'] !== '2026-10' || $report['narrative'] !== SHARITY_NGO_REPORT_W1_FIXTURE_STATEMENT
        || $source === null || !hash_equals(SHARITY_NGO_REPORT_W1_PDF_SHA256, $source['sha256'])) {
        return null;
    }
    $draft = [
        'draft_id' => $draftId,
        'report_version' => (int) $report['version'],
        'narrative' => SHARITY_NGO_REPORT_W1_FIXTURE_DRAFT_TEXT,
        'evidence' => [['slot' => 1, 'revision' => (int) $source['revision']]],
        'sources' => [['label' => 'E1', 'location' => '1. oldal, 3. sor']],
        'uncertainty' => ['A tényleges felhasználás, a kedvezményezettek létszáma és a teljes költség nem ismert.'],
        'missing' => [],
    ];
    $versions = array_values(array_map(static fn(array $row) => [(int) $row['slot'], (int) $row['revision'], $row['sha256']], $evidence));
    $draft['review_digest'] = hash('sha256', json_encode([1, $caseScope, $report['period'], $report['narrative'], $draft, $versions], JSON_THROW_ON_ERROR));
    return $draft;
}
