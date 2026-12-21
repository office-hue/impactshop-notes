<?php

// Pure local contract. IDs and attestation flags come from the trusted caller, never the browser.
function sharity_report_id(mixed $id): bool
{
    return is_string($id) && preg_match('/^[a-z][a-z0-9_-]{0,39}$/D', $id) === 1;
}

function sharity_report_period(mixed $period): bool
{
    return is_string($period) && preg_match('/^[1-9][0-9]{3}-(0[1-9]|1[0-2])$/D', $period) === 1;
}

function sharity_report_validate(array $report): void
{
    foreach (['id', 'ngo', 'program', 'observation'] as $key) {
        if (!sharity_report_id($report[$key] ?? null)) {
            throw new InvalidArgumentException('invalid_' . $key);
        }
    }
    if (!is_int($report['revision'] ?? null) || $report['revision'] < 1
        || !sharity_report_period($report['period'] ?? null)
        || !is_array($report['facts'] ?? null) || !$report['facts']) {
        throw new InvalidArgumentException('invalid_report');
    }
    foreach ($report['facts'] as $field => $fact) {
        if (!in_array($field, ['rescued', 'delivered', 'people'], true)
            || !is_int($fact['value'] ?? null) || $fact['value'] < 0
            || ($fact['unit'] ?? null) !== ($field === 'people' ? 'person' : 'kg')
            || ($fact['period'] ?? null) !== $report['period']
            || ($fact['observation'] ?? null) !== $report['observation']
            || ($fact['confirmed'] ?? null) !== true) {
            throw new InvalidArgumentException('invalid_fact');
        }
    }
    if (isset($report['facts']['rescued'], $report['facts']['delivered'])
        && $report['facts']['delivered']['value'] > $report['facts']['rescued']['value']) {
        throw new InvalidArgumentException('quantity_conflict');
    }
}

// Only evidence tied to this exact statement and revision can confirm delivery.
// A private accounting document cannot upgrade outcome evidence.
function sharity_report_receipt(array $report): ?array
{
    sharity_report_validate($report);
    $fact = $report['facts']['delivered'] ?? null;
    $sources = $report['sources'] ?? [];
    if (!is_array($sources)) {
        throw new InvalidArgumentException('invalid_sources');
    }
    $match = null;
    foreach ($sources as $s) {
        if (!is_array($s) || ($s['type'] ?? null) !== 'recipient_receipt'
            || ($s['checked'] ?? null) !== true || ($s['field'] ?? null) !== 'delivered'
            || ($s['report'] ?? null) !== $report['id'] || ($s['report_revision'] ?? null) !== $report['revision']
            || ($s['ngo'] ?? null) !== $report['ngo'] || ($s['program'] ?? null) !== $report['program']
            || ($s['observation'] ?? null) !== $report['observation'] || !$fact) {
            continue;
        }
        if (!sharity_report_id($s['id'] ?? null) || !is_int($s['revision'] ?? null) || $s['revision'] < 1
            || !is_string($s['locator'] ?? null) || trim($s['locator']) === '') {
            throw new InvalidArgumentException('invalid_source');
        }
        foreach (['period', 'unit', 'value'] as $key) {
            if (($s[$key] ?? null) !== $fact[$key]) {
                throw new InvalidArgumentException('receipt_conflict');
            }
        }
        $match = array_intersect_key($s, array_flip(['id', 'revision', 'locator']));
    }
    return $match;
}

// Only the approved aggregate and fixed labels may leave this module.
function sharity_report_excerpt(array $report, string $audience): array
{
    $receipt = sharity_report_receipt($report);
    if ($audience !== 'public' && !preg_match('/^company:[a-z][a-z0-9_-]{0,39}$/D', $audience)) {
        throw new InvalidArgumentException('invalid_audience');
    }
    $view = ['period' => $report['period']];
    if (isset($report['facts']['delivered'])) {
        $view += ['delivered_kg' => $report['facts']['delivered']['value'],
            'label' => $receipt ? 'Átvétellel egyeztetett adat' : 'Az NGO közlése'];
    } else {
        $view += ['label' => 'Az NGO közlése', 'update' => 'Beszámoló érkezett a programról.'];
    }
    return $view;
}

function sharity_report_fingerprint(array $report, string $audience): string
{
    $view = sharity_report_excerpt($report, $audience);
    return hash('sha256', json_encode([$report['id'], $report['ngo'], $report['program'],
        $report['observation'], $report['revision'], $audience, $view], JSON_THROW_ON_ERROR));
}

// Authorization and review are server-provided snapshots. No default publication on error.
function sharity_report_release(array $report, string $audience, array $approval): ?array
{
    if (($approval['active'] ?? null) !== true || ($approval['review'] ?? null) !== 'clear'
        || ($approval['audience'] ?? null) !== $audience || ($approval['ngo'] ?? null) !== ($report['ngo'] ?? null)
        || !is_string($approval['digest'] ?? null)) {
        return null;
    }
    try {
        if (!hash_equals(sharity_report_fingerprint($report, $audience), $approval['digest'])) {
            return null;
        }
        return sharity_report_excerpt($report, $audience);
    } catch (InvalidArgumentException $invalid) {
        return null;
    }
}
