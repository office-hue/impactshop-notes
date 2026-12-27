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

// Only independently verified, local evidence can contribute to the two read-only rows.
function sharity_ngo_report_support_rows(array $facts, array $binding): ?array
{
    $sources = ['shop', 'ad_network'];
    $totals = $flags = $seen = $latest = $conflicts = [];
    foreach ($sources as $source) {
        $ledger = $facts[$source] ?? null;
        if (!is_array($ledger) || !is_int($ledger['revision'] ?? null)
            || $ledger['revision'] < 1 || $ledger['revision'] > $facts['revision']
            || !is_array($ledger['items'] ?? null) || !array_is_list($ledger['items'])) {
            return null;
        }
        $totals[$source] = null;
        $flags[$source] = $ledger['items'] ? 0 : 1;
        foreach ($ledger['items'] as $item) {
            if (!is_array($item) || !sharity_report_id($item['receipt'] ?? null)
                || ($item['source'] ?? null) !== $source || ($item['currency'] ?? null) !== 'HUF'
                || !is_int($item['revision'] ?? null) || $item['revision'] < 1
                || $item['revision'] > $ledger['revision'] || ($item['verified'] ?? null) !== true
                || !in_array($item['status'] ?? null, ['credited', 'pending', 'disputed'], true)) {
                return null;
            }
            foreach ($binding as $field => $value) {
                if (($item[$field] ?? null) !== $value) {
                    return null;
                }
            }
            $id = $item['receipt'];
            $rev = $item['revision'];
            ksort($item);
            if (isset($seen[$id][$rev]) && $seen[$id][$rev] !== $item) {
                $conflicts[$id] = true;
            }
            $seen[$id][$rev] = $item;
            if ($rev > ($latest[$id][$source]['revision'] ?? 0)) {
                $latest[$id][$source] = $item;
            }
        }
    }
    // A replacement supersedes the older amount. An ambiguous physical receipt counts nowhere.
    foreach ($latest as $id => $items) {
        foreach ($items as $source => $item) {
            if (count($items) > 1 || isset($conflicts[$id]) || $item['status'] === 'disputed') {
                $flags[$source] = 2;
                continue;
            }
            $shop = $source === 'shop';
            $proven = $shop ? ($item['partner_approved'] ?? null) === true
                : (($item['gross_settled'] ?? null) === true && ($item['allocated'] ?? null) === true);
            if (!$proven || $item['status'] !== 'credited' || ($item['beneficiary_credited'] ?? null) !== true) {
                $flags[$source] = max(1, $flags[$source]);
                continue;
            }
            $amount = $item[$shop ? 'donation_amount_huf' : 'civil_minor'] ?? null;
            $factor = $shop ? 100 : 1;
            if (!is_int($amount) || $amount < 0 || $amount > intdiv(9007199254740991 - ($totals[$source] ?? 0), $factor)) {
                return null;
            }
            $totals[$source] = ($totals[$source] ?? 0) + $amount * $factor;
        }
    }
    $rows = [];
    foreach ($sources as $source) {
        $rows[] = ['source' => $source, 'status' => ['credited', 'pending', 'disputed'][$flags[$source]],
            'coverage' => $flags[$source] ? 'partial' : 'complete', 'revision' => $facts[$source]['revision'],
            'amount_minor' => $totals[$source] === null ? null : (string) $totals[$source]];
    }
    $total = max($flags) === 0 ? array_sum($totals) : null;
    if ($total !== null && $total > 9007199254740991) {
        return null;
    }
    return ['version' => 1, 'report_version' => $binding['report_version'], 'revision' => $facts['revision'],
        'period' => $binding['period'], 'currency' => 'HUF', 'scale' => 2, 'rows' => $rows,
        'total_minor' => $total === null ? null : (string) $total];
}
