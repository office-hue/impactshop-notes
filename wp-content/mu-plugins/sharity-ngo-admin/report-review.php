<?php

// Pure case transitions. An adapter, never a request body, supplies the authenticated actor
// and the current revision, risk check, finance data and allowed recipient list.
function sharity_report_actor(array $case, array $actor, string $role): bool
{
    return ($actor['active'] ?? null) === true && ($actor['role'] ?? null) === $role
        && sharity_report_id($actor['id'] ?? null) && ($actor['ngo'] ?? null) === $case['report']['ngo'];
}

function sharity_report_start(array $report, array $actor, array $companies): array
{
    sharity_report_validate($report);
    $case = ['report'=>$report, 'companies'=>$companies, 'state'=>'draft', 'version'=>1,
        'history'=>[], 'approvals'=>[], 'calculation'=>null];
    if (!sharity_report_actor($case, $actor, 'ngo') || $report['revision'] !== 1) {
        throw new InvalidArgumentException('forbidden');
    }
    foreach ($companies as $id) {
        if (!sharity_report_id($id)) throw new InvalidArgumentException('company');
    }
    return $case;
}

function sharity_report_step(array $case, array $actor, int $expected, string $action, array $input=[]): array
{
    $role = match ($action) {
        'submit','approve','withdraw','correct' => 'ngo',
        'screen' => 'check',
        'resolve' => 'reviewer',
        'calculate' => 'calculator',
        default => throw new InvalidArgumentException('unknown_action'),
    };
    if (!sharity_report_actor($case, $actor, $role)) throw new InvalidArgumentException('forbidden');
    if ($case['version'] !== $expected) throw new InvalidArgumentException('stale_case');
    $r = $case['report'];
    $state = $case['state'];
    $audience = is_string($input['audience'] ?? null) ? $input['audience'] : '';
    $reason = null;
    switch ($action) {
        case 'submit':
            if ($state !== 'draft') throw new InvalidArgumentException('not_draft');
            $case['state'] = 'submitted';
            break;
        case 'screen':
            if ($state !== 'submitted') throw new InvalidArgumentException('not_submitted');
            $reason = $input['decision'] ?? null;
            $case['state'] = match ($reason) {
                'clear' => 'ready',
                'privacy', 'inconsistent', 'rights' => 'review',
                default => throw new InvalidArgumentException('incomplete_check'),
            };
            break;
        case 'resolve':
            if ($state !== 'review') throw new InvalidArgumentException('not_in_review');
            $reason = $input['decision'] ?? null;
            $case['state'] = match ($reason) {
                'false_alarm' => 'ready',
                'needs_correction' => 'changes_requested',
                default => throw new InvalidArgumentException('review_decision'),
            };
            break;
        case 'calculate':
            if ($state !== 'ready') throw new InvalidArgumentException('not_ready');
            $calc = sharity_report_calculate($r, $input['basis'] ?? [], 'demo.delivery', 1);
            $case['calculation'] = $calc;
            break;
        case 'approve':
            if ($state !== 'ready') throw new InvalidArgumentException('not_ready');
            if ($audience !== 'public' && (!is_string($audience) || !str_starts_with($audience, 'company:')
                || !in_array(substr($audience, 8), $case['companies'], true))) {
                throw new InvalidArgumentException('audience');
            }
            $digest = sharity_report_fingerprint($r, $audience);
            if (($input['reviewed_digest'] ?? null) !== $digest) throw new InvalidArgumentException('preview_changed');
            $case['approvals'][$audience] = ['active'=>true, 'review'=>'clear', 'ngo'=>$r['ngo'],
                'audience'=>$audience, 'digest'=>$digest];
            break;
        case 'withdraw':
            if (!isset($case['approvals'][$audience])) throw new InvalidArgumentException('unknown_release');
            $case['approvals'][$audience]['active'] = false;
            break;
        case 'correct':
            $next = $input['report'] ?? [];
            sharity_report_validate($next);
            foreach (['id','ngo','program','period','observation'] as $binding) {
                if ($r[$binding] !== $next[$binding]) throw new InvalidArgumentException('binding_changed');
            }
            if ($next['revision'] !== $r['revision'] + 1) throw new InvalidArgumentException('revision');
            $case['report'] = $next;
            $case['state'] = 'draft';
            $case['approvals'] = [];
            $case['calculation'] = null;
            break;
    }
    $case['version']++;
    $case['history'][] = ['version'=>$case['version'], 'revision'=>$case['report']['revision'],
        'actor'=>$actor['id'], 'role'=>$role, 'action'=>$action, 'decision'=>$reason,
        'audience'=>in_array($action, ['approve','withdraw'], true) ? $audience : null,
        'state'=>$case['state'], 'calculation_id'=>$case['calculation']['calculation_id'] ?? null,
        'digest'=>$case['approvals'][$audience]['digest'] ?? null];
    return $case;
}

function sharity_report_view(array $case, array $actor): ?array
{
    $r = $case['report'];
    if (sharity_report_actor($case, $actor, 'reviewer')) {
        return ['state'=>$case['state'], 'history'=>$case['history'], 'calculation'=>$case['calculation']];
    }
    if (sharity_report_actor($case, $actor, 'ngo')) {
        return ['state'=>$case['state'], 'version'=>$case['version'], 'facts'=>$r['facts']];
    }
    if ($case['state'] !== 'ready') return null;
    if ($actor === []) {
        $audience = 'public';
    } elseif (sharity_report_actor($case, $actor, 'company') && ($actor['designated'] ?? null) === true
        && in_array($actor['company'] ?? null, $case['companies'], true)
        && ($actor['period'] ?? null) === $r['period'] && ($actor['program'] ?? null) === $r['program']) {
        $audience = 'company:' . $actor['company'];
    } else {
        return null;
    }
    return sharity_report_release($r, $audience, $case['approvals'][$audience] ?? []);
}
