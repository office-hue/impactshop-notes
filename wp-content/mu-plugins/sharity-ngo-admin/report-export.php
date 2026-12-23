<?php

// Positive rational arithmetic. Stop rather than silently round or overflow.
function sharity_report_gcd(int $a, int $b): int
{
    while ($b > 0) {
        [$a, $b] = [$b, $a % $b];
    }
    return $a;
}

function sharity_report_add_fraction(array $sum, int $quantity, int $part, int $total): array
{
    [$n, $d] = $sum;
    $common = sharity_report_gcd($d, $total);
    $left = intdiv($total, $common);
    $right = intdiv($d, $common);
    // Product was already checked by the allocation function.
    $term = $quantity * $part;
    if (!is_int($term) || $d > intdiv(PHP_INT_MAX, $left) || $n > intdiv(PHP_INT_MAX, $left)
        || $term > intdiv(PHP_INT_MAX - $n * $left, $right)) {
        throw new OverflowException('annual_overflow');
    }
    $numerator = $n * $left + $term * $right;
    $denominator = $d * $left;
    $factor = sharity_report_gcd($numerator, $denominator);
    return [intdiv($numerator, $factor), intdiv($denominator, $factor)];
}

// A fresh complete authorized snapshot, grouped by NGO and performance year.
// All access, mapping and publication arguments are synthetic trusted server inputs.
// This function returns no source links, full multi-funder records or identifiable counts.
function sharity_report_annual(array $jobs, array $access, int $year): array
{
    if (($access['active'] ?? null) !== true || ($access['year'] ?? null) !== $year
        || $year < 1000 || $year > 9999 || !sharity_report_id($access['company'] ?? null)
        || !is_array($access['ngos'] ?? null)) {
        throw new InvalidArgumentException('company_access');
    }
    $company = $access['company'];
    $audience = 'company:' . $company;
    // Validate the whole active ledger before applying recipient, year or visibility filters.
    // The adapter must supply all co-funders and active observation bindings.
    $snapshot = sharity_report_snapshot($jobs);
    $visible = $selected = [];
    foreach ($jobs as $job) {
        $r = $job['report'];
        if (!in_array($r['ngo'] ?? null, $access['ngos'], true)
            || !str_starts_with($r['period'] ?? '', $year . '-') || $job['definition'] !== 'demo.delivery') {
            continue;
        }
        // Duplicate rows must agree even if one of them is currently withdrawn.
        $obs = $r['observation'];
        if (isset($selected[$obs]) && $selected[$obs] !== $job) {
            throw new InvalidArgumentException('ambiguous_active_row');
        }
        $selected[$obs] = $job;
    }
    foreach ($selected as $obs => $job) {
        $view = sharity_report_release($job['report'], $audience, $job['approval'] ?? []);
        if ($view === null || !isset($view['delivered_kg'])) continue;
        $visible[$obs] = $job;
    }
    $result = [];
    foreach ($visible as $obs => $job) {
        $row = $snapshot[$obs . '/demo.delivery'];
        $ngo = $row['ngo'];
        $result[$ngo] ??= ['rows'=>[], 'reported_kg'=>0, 'weighted_kg'=>null, 'pending'=>0];
        $line = [
            'program'=>$row['program'], 'period'=>$row['period'], 'revision'=>$row['revision'],
            'reported_kg'=>$row['value'], 'source'=>$row['checked_receipt'] ? 'receipt_checked' : 'ngo',
            'method'=>$row['definition'], 'version'=>$row['version'],
            'own_used_huf'=>null, 'weighted_kg'=>null, 'status'=>'pending',
        ];
        if ($line['reported_kg'] > PHP_INT_MAX - $result[$ngo]['reported_kg']) {
            throw new OverflowException('annual_overflow');
        }
        $result[$ngo]['reported_kg'] += $line['reported_kg'];
        $finance = $row['finance'];
        // Financial scope must be separately released for this company and exact calculation.
        $release = $job['finance_release'] ?? [];
        if (($release['company'] ?? null) === $company && ($release['active'] ?? null) === true
            && ($release['calculation_id'] ?? null) === $row['calculation_id']
            && isset($finance['parts'][$company])) {
            $part = $finance['parts'][$company];
            $line['own_used_huf'] = $part;
            if ($row['allocation'] !== null) {
                $line['weighted_kg'] = sharity_report_add_fraction([0,1], $row['value'], $part, $finance['total']);
                $result[$ngo]['weighted_kg'] = sharity_report_add_fraction(
                    $result[$ngo]['weighted_kg'] ?? [0,1], $row['value'], $part, $finance['total']);
                $line['status'] = 'calculated';
            }
        }
        if ($line['status'] === 'pending') $result[$ngo]['pending']++;
        $result[$ngo]['rows'][] = $line;
    }
    ksort($result);
    return $result;
}
