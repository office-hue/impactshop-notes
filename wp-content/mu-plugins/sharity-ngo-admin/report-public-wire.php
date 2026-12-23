<?php

function sharity_ngo_report_w2_input(string $body, string $mime, string $action): ?array
{
    if (strlen($body) > 8192 || !preg_match('/\Aapplication\/json(?:\s*;|\z)/i', $mime)) {
        return null;
    }
    $expected = match ($action) {
        'approve' => ['preview_digest', 'publication_version', 'report_version', 'request_id'],
        'withdraw' => ['publication_id', 'publication_version', 'request_id'],
        default => [],
    };
    $data = json_decode($body, true, 4);
    if (!is_array($data) || $expected === []) {
        return null;
    }
    ksort($data);
    if (array_keys($data) !== $expected) {
        return null;
    }
    foreach ($data as $key => $value) {
        $valid = match ($key) {
            'publication_version', 'report_version' => sharity_ngo_report_w1_version($value),
            'preview_digest' => is_string($value) && preg_match('/\A[a-f0-9]{64}\z/', $value),
            default => is_string($value) && preg_match('/\A[a-f0-9]{32}\z/', $value),
        };
        if (!$valid) {
            return null;
        }
    }
    return $data;
}

function sharity_ngo_report_w2_public_item(array $row, int $now): ?array
{
    if (($row['state'] ?? null) !== 'published') {
        return null;
    }
    $id = $row['publication_id'] ?? null;
    $period = $row['period'] ?? null;
    $summary = $row['summary'] ?? null;
    $classification = $row['classification'] ?? null;
    $revision = $row['publication_version'] ?? null;
    if (is_string($revision) && preg_match('/\A[1-9][0-9]{0,9}\z/', $revision)) {
        $revision = (int) $revision;
    }
    if (!is_string($id) || !preg_match('/\A[a-f0-9]{32}\z/', $id) || !sharity_report_period($period)
        || !in_array($classification, ['ngo_reported', 'confirmed_support', 'calculated'], true)
        || !is_string($summary) || preg_match('/\A[^<>\p{C}]{1,600}\z/u', $summary) !== 1
        || trim($summary) === '' || !sharity_ngo_report_w1_version($revision)) {
        throw new RuntimeException('Invalid public impact row.');
    }
    $issued = sharity_ngo_report_w2_utc($row['issued_at'] ?? null);
    $expires = sharity_ngo_report_w2_utc($row['expires_at'] ?? null);
    if ($expires <= $issued) {
        throw new RuntimeException('Invalid public impact validity window.');
    }
    if ($issued > $now || $expires <= $now) {
        return null;
    }
    return [
        'publication_id' => $id,
        'period' => $period,
        'audience' => 'public',
        'status' => 'published',
        'classification' => $classification,
        'summary' => $summary,
        'issued_at' => gmdate('Y-m-d\TH:i:s\Z', $issued),
        'expires_at' => gmdate('Y-m-d\TH:i:s\Z', $expires),
        'revision' => $revision,
    ];
}

function sharity_ngo_report_w2_utc(mixed $value): int
{
    $time = is_string($value) ? DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value, new DateTimeZone('UTC')) : false;
    if (!$time || $time->format('Y-m-d H:i:s') !== $value) {
        throw new RuntimeException('Invalid public impact timestamp.');
    }
    return $time->getTimestamp();
}
