<?php

// Largest remainders. The uncovered cost participates but loses ties to real IDs.
function sharity_report_split(mixed $units, mixed $total, array $parts): array
{
    if (!is_int($units) || $units < 0 || !is_int($total) || $total <= 0 || !$parts) {
        throw new InvalidArgumentException('invalid_basis');
    }
    $uncovered = $total;
    foreach ($parts as $id => $cost) {
        if (!sharity_report_id($id) || !is_int($cost) || $cost < 0 || $cost > $uncovered) {
            throw new InvalidArgumentException('invalid_cost_or_overfunding');
        }
        $uncovered -= $cost;
    }
    ksort($parts, SORT_STRING);
    $parts['~'] = $uncovered;
    $left = $units;
    $shares = $remainders = [];
    foreach ($parts as $id => $cost) {
        if ($cost && $units > intdiv(PHP_INT_MAX, $cost)) {
            throw new OverflowException('quantity_cost_product');
        }
        $product = $units * $cost;
        $shares[$id] = intdiv($product, $total);
        $left -= $shares[$id];
        $remainders[$id] = $product % $total;
    }
    // PHP 8 stable sort keeps the lexical order above for equal remainders.
    arsort($remainders, SORT_REGULAR);
    foreach ($remainders as $id => $unused) {
        if (!$left) {
            break;
        }
        $shares[$id]++;
        $left--;
    }
    $unassigned = $shares['~'];
    unset($shares['~']);
    return ['shares' => $shares, 'unassigned' => $unassigned];
}

// Revision-aware synthetic ledger. A correction is a replacement amount, never an extra payment.
function sharity_report_costs(array $report, array $basis): array
{
    if (($basis['verified'] ?? null) !== true || !is_int($basis['total'] ?? null) || $basis['total'] <= 0
        || !sharity_report_id($basis['scope'] ?? null) || !is_int($basis['revision'] ?? null) || $basis['revision'] < 1
        || !is_array($basis['events'] ?? null) || !$basis['events']) {
        throw new InvalidArgumentException('missing_verified_cost');
    }
    foreach (['ngo', 'program', 'period', 'observation'] as $field) {
        if (($basis[$field] ?? null) !== $report[$field]) {
            throw new InvalidArgumentException('basis_mismatch');
        }
    }
    if (($basis['currency'] ?? null) !== 'HUF' || ($basis['policy'] ?? null) !== 'demo-v1'
        || ($basis['fx'] ?? null) !== 'same-currency') {
        throw new InvalidArgumentException('unsupported_finance_policy');
    }
    $seen = $events = $owners = [];
    foreach ($basis['events'] as $e) {
        if (!is_array($e) || !sharity_report_id($e['id'] ?? null) || !sharity_report_id($e['funder'] ?? null)
            || !is_int($e['revision'] ?? null) || $e['revision'] < 1 || !is_int($e['amount'] ?? null)
            || $e['amount'] < 0 || ($e['verified'] ?? null) !== true
            || !in_array($e['kind'] ?? null, ['cash', 'in_kind'], true)
            || ($e['kind'] === 'in_kind' && ($e['valued'] ?? null) !== true)) {
            throw new InvalidArgumentException('unverified_event');
        }
        foreach (['ngo','program','observation','scope','period','currency','policy','fx'] as $field) {
            if (($e[$field] ?? null) !== $basis[$field]) {
                throw new InvalidArgumentException('event_mismatch');
            }
        }
        $id = $e['id'];
        $rev = $e['revision'];
        $owner = [$e['funder'], $e['kind']];
        if (isset($owners[$id]) && $owners[$id] !== $owner) {
            throw new InvalidArgumentException('changed_attribution');
        }
        $owners[$id] = $owner;
        ksort($e);
        if (isset($seen[$id][$rev]) && $seen[$id][$rev] !== $e) {
            throw new InvalidArgumentException('event_revision_conflict');
        }
        $seen[$id][$rev] = $e;
        if ($rev > ($events[$id]['revision'] ?? 0)) {
            $events[$id] = $e;
        }
    }
    ksort($events);
    $parts = $revisions = $inputs = [];
    $remaining = $basis['total'];
    foreach ($events as $id => $e) {
        if ($e['amount'] > $remaining) {
            throw new InvalidArgumentException('overfunded');
        }
        $remaining -= $e['amount'];
        $parts[$e['funder']] = ($parts[$e['funder']] ?? 0) + $e['amount'];
        $revisions[$id] = $e['revision'];
        $inputs[$id] = [$e['revision'], $e['funder'], $e['kind'], $e['amount'], $e['valued'] ?? null];
    }
    ksort($parts);
    return ['total' => $basis['total'], 'parts' => $parts, 'events' => $revisions,
        'events_digest' => hash('sha256', json_encode($inputs, JSON_THROW_ON_ERROR)),
        'scope' => $basis['scope'], 'revision' => $basis['revision'],
        'policy' => $basis['policy'], 'currency' => $basis['currency'], 'fx' => $basis['fx']];
}

// Internal result only. Every numerical ratio remains a fraction until display.
function sharity_report_calculate(array $report, array $basis, string $definition, int $version): array
{
    if ($version !== 1 || !in_array($definition, ['demo.delivery', 'demo.people'], true)) {
        throw new InvalidArgumentException('unknown_definition');
    }
    $receipt = sharity_report_receipt($report);
    $field = $definition === 'demo.delivery' ? 'delivered' : 'people';
    $fact = $report['facts'][$field] ?? null;
    $out = [
        'definition' => $definition, 'version' => $version, 'formula_revision' => 1,
        'ngo' => $report['ngo'], 'program' => $report['program'],
        'report' => $report['id'], 'revision' => $report['revision'], 'observation' => $report['observation'],
        'period' => $report['period'], 'value' => $fact['value'] ?? null, 'unit' => $fact['unit'] ?? null,
        'source_field' => $field, 'checked_receipt' => $field === 'delivered' ? $receipt : null,
        'transfer_rate' => null, 'rate_reason' => null, 'finance' => null, 'allocation' => null, 'reason' => null,
    ];
    $rescued = $report['facts']['rescued']['value'] ?? null;
    if ($field === 'delivered' && $fact !== null && $rescued > 0) {
        $out['transfer_rate'] = [$fact['value'], $rescued];
    } elseif ($field === 'delivered') {
        $out['rate_reason'] = $fact === null ? 'missing_delivery' : ($rescued === null ? 'missing_rescued' : 'zero_denominator');
    }
    try {
        $finance = sharity_report_costs($report, $basis);
        $out['finance'] = $finance;
        if (!$fact) {
            $out['reason'] = 'missing_observation';
        } elseif ($field === 'people') {
            $out['reason'] = 'not_divisible';
        } elseif (!$receipt) {
            $out['reason'] = 'missing_receipt';
        } else {
            $out['allocation'] = sharity_report_split($fact['value'], $finance['total'], $finance['parts']);
        }
    } catch (InvalidArgumentException $invalid) {
        $out['reason'] = $invalid->getMessage();
    } catch (OverflowException $overflow) {
        $out['reason'] = 'arithmetic_overflow';
    }
    $out['calculation_id'] = hash('sha256', json_encode($out, JSON_THROW_ON_ERROR));
    return $out;
}

// A batch is an entire active snapshot, not an incremental writer.
function sharity_report_snapshot(array $jobs): array
{
    $active = $assigned = $observations = [];
    foreach ($jobs as $job) {
        $row = sharity_report_calculate($job['report'], $job['basis'], $job['definition'], $job['version']);
        $obs = $row['observation'];
        $key = $obs . '/' . $row['definition'];
        if (isset($active[$key]) && $active[$key] !== $row) {
            throw new InvalidArgumentException('duplicate_observation');
        }
        $active[$key] = $row;
        $costs = $row['finance'];
        if (!$costs) {
            continue;
        }
        if (isset($observations[$obs]) && $observations[$obs] !== $costs) {
            throw new InvalidArgumentException('mixed_cost_scope');
        }
        $observations[$obs] = $costs;
        foreach ($costs['events'] as $id => $revision) {
            if (isset($assigned[$id]) && $assigned[$id] !== $obs) {
                throw new InvalidArgumentException('reused_economic_event');
            }
            $assigned[$id] = $obs;
        }
    }
    return $active;
}
