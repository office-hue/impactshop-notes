<?php

function sharity_ngo_admin_enabled(): bool
{
    return get_option('sharity_ngo_admin_representation_enabled') === '1';
}

function sharity_ngo_admin_response(array $body, int $status = 200): WP_REST_Response
{
    $response = new WP_REST_Response($body, $status);
    $response->header('Cache-Control', 'private, no-store');
    return $response;
}

function sharity_ngo_admin_error(string $code, int $status): WP_REST_Response
{
    return sharity_ngo_admin_response(['ok' => false, 'error' => $code], $status);
}

/** @return string|WP_REST_Response A verified web subject, or a private HTTP error. */
function sharity_ngo_admin_subject(WP_REST_Request $request)
{
    if (!sharity_ngo_admin_enabled()) {
        return sharity_ngo_admin_error('representation_disabled', 503);
    }
    $session = sharity_ngo_admin_owner_session($request);
    return is_array($session) ? $session['subject_ref'] : $session;
}

/** @return array|WP_REST_Response Authenticated Sharity session with an owner grant. */
function sharity_ngo_admin_owner_session(WP_REST_Request $request)
{
    if (!is_callable(['ImpactShop_Sharity_Web_Session', 'authenticate_request'])) {
        return sharity_ngo_admin_error('representation_unavailable', 503);
    }

    try {
        $session = ImpactShop_Sharity_Web_Session::authenticate_request($request);
    } catch (Throwable $error) {
        return sharity_ngo_admin_error('representation_unavailable', 503);
    }
    if ($session instanceof WP_REST_Response && $session->get_status() === 401) {
        return sharity_ngo_admin_error('unauthorized', 401);
    }
    if (!is_array($session)) {
        return sharity_ngo_admin_error('representation_unavailable', 503);
    }

    // The bridge accepts legacy unbound sessions. Representation requires a live owner grant.
    $ownerGrant = $session['owner_grant_hash'] ?? null;
    $subject = $session['subject_ref'] ?? null;
    if (!is_string($ownerGrant) || preg_match('/^[a-f0-9]{64}$/D', $ownerGrant) !== 1) {
        return sharity_ngo_admin_error('owner_proof_required', 403);
    }
    if (!is_string($subject) || preg_match('/^hmac-sha256:[a-f0-9]{64}$/D', $subject) !== 1) {
        return sharity_ngo_admin_error('representation_unavailable', 503);
    }
    return $session;
}

/** @return int|null */
function sharity_ngo_admin_positive_id($value): ?int
{
    if (!is_string($value) && !is_int($value)) {
        return null;
    }
    $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    return $id === false ? null : $id;
}

function sharity_ngo_admin_pilot_mode(mixed $mode): ?array
{
    if (!is_array($mode) || count($mode) !== 2
        || !in_array($mode['phase'] ?? null, ['read', 'request'], true)
        || !is_array($mode['pairs'] ?? null) || count($mode['pairs']) !== 2) {
        return null;
    }
    foreach ([102, 28] as $id) {
        $subject = $mode['pairs'][$id] ?? null;
        if (!is_string($subject) || preg_match('/^hmac-sha256:[a-f0-9]{64}$/D', $subject) !== 1) {
            return null;
        }
    }
    return $mode['pairs'][102] === $mode['pairs'][28] ? null : $mode;
}

function sharity_ngo_admin_representation_route(WP_REST_Request $request): WP_REST_Response
{
    $mode = get_option('sharity_ngo_admin_representation_enabled');
    $pilot = sharity_ngo_admin_pilot_mode($mode);
    if ($mode !== '1' && $pilot === null) {
        return sharity_ngo_admin_error('representation_disabled', 503);
    }
    $session = sharity_ngo_admin_owner_session($request);
    if ($session instanceof WP_REST_Response) {
        return $session;
    }
    $subject = $session['subject_ref'];
    $ngoId = sharity_ngo_admin_positive_id($request->get_url_params()['ngo_id'] ?? null);
    if ($ngoId === null) {
        return sharity_ngo_admin_error('invalid_ngo', 400);
    }
    if ($pilot !== null) {
        if (!isset($pilot['pairs'][$ngoId]) || !hash_equals($pilot['pairs'][$ngoId], $subject)) {
            return sharity_ngo_admin_error('ngo_unavailable', 404);
        }
        if ($request->get_method() === 'POST' && $pilot['phase'] !== 'request') {
            return sharity_ngo_admin_error('read_only', 403);
        }
    }

    // URL scope and the session are authoritative. Body and query parameters never select the subject.
    try {
        if ($request->get_method() === 'POST') {
            $record = sharity_ngo_admin_store_request($ngoId, $subject, $pilot !== null);
            if ($record === null) {
                return sharity_ngo_admin_error('ngo_unavailable', 404);
            }
        } elseif ($pilot !== null) {
            $record = sharity_ngo_admin_store_pilot_read($ngoId, $subject);
            if ($record === null) {
                return sharity_ngo_admin_error('ngo_unavailable', 404);
            }
        } else {
            $record = sharity_ngo_admin_store_open($ngoId, $subject);
        }
    } catch (RuntimeException $error) {
        return sharity_ngo_admin_error('representation_unavailable', 503);
    }
    $body = [
        'ok' => true,
        'ngo_id' => $ngoId,
        'request_id' => $record['request_id'] ?? null,
        'state' => $record['state'] ?? 'none',
    ];
    if ($pilot !== null && $request->get_method() === 'GET') {
        $body['can_request'] = $pilot['phase'] === 'request' && $body['state'] === 'none'
            && !$record['revoked'];
    }
    return sharity_ngo_admin_response($body);
}

/**
 * Live representation decision for future server-side consumers.
 * An operational failure is distinct from a recorded denial.
 *
 * @return true|WP_REST_Response
 */
function sharity_ngo_admin_require_representation(WP_REST_Request $request, int $ngoId)
{
    $subject = sharity_ngo_admin_subject($request);
    if ($subject instanceof WP_REST_Response) {
        return $subject;
    }
    if ($ngoId < 1) {
        return sharity_ngo_admin_error('invalid_ngo', 400);
    }
    try {
        $record = sharity_ngo_admin_store_open($ngoId, $subject);
    } catch (RuntimeException $error) {
        return sharity_ngo_admin_error('representation_unavailable', 503);
    }
    if (($record['state'] ?? null) !== 'active') {
        return sharity_ngo_admin_error('representation_required', 403);
    }
    return true;
}

add_action('rest_api_init', static function (): void {
    register_rest_route('sharity/v1', '/ngo-admin/representation/(?P<ngo_id>[1-9][0-9]*)', [
        // The shared handler authenticates the bearer and binds the subject for both methods.
        'methods' => ['GET', 'POST'],
        'callback' => 'sharity_ngo_admin_representation_route',
        'permission_callback' => '__return_true',
    ]);
});

if (defined('WP_CLI') && WP_CLI) {
    WP_CLI::add_command('sharity ngo-admin representation-schema', static function (array $args, array $options): void {
        if (!isset($options['apply']) || $args !== []) {
            WP_CLI::error('Add meg a --apply kapcsolót.');
            return;
        }
        if (!sharity_ngo_admin_store_schema_apply()) {
            WP_CLI::error('A képviseleti séma nem ellenőrizhető.');
            return;
        }
        WP_CLI::success('A képviseleti séma ellenőrizve.');
    }, ['synopsis' => '[--apply]']);

    foreach (['approve', 'revoke'] as $action) {
        WP_CLI::add_command('sharity ngo-admin representation-' . $action,
            static function (array $args, array $options) use ($action): void {
                $operator = get_current_user_id();
                $id = sharity_ngo_admin_positive_id($args[0] ?? null);
                $ngoId = sharity_ngo_admin_positive_id($options['ngo'] ?? null);
                if ($operator < 1 || !current_user_can('manage_options')) {
                    WP_CLI::error('A művelethez jogosult WordPress-operátor szükséges.');
                    return;
                }
                if (count($args) !== 1 || $id === null || $ngoId === null || !isset($options['apply'])) {
                    WP_CLI::error('Add meg a kérelem azonosítóját, az NGO azonosítóját és a --apply kapcsolót.');
                    return;
                }
                // Revocation also works while the public feature is off.
                try {
                    $changed = sharity_ngo_admin_store_decide($id, $ngoId, $operator, $action);
                } catch (RuntimeException $error) {
                    WP_CLI::error('A képviseleti döntés nem rögzíthető.');
                    return;
                }
                if (!$changed) {
                    WP_CLI::error('A kérelem jelenlegi állapotában a döntés nem alkalmazható.');
                    return;
                }
                WP_CLI::success('A képviseleti döntés rögzítve.');
            },
            ['synopsis' => '<request-id> --ngo=<ngo-id> [--apply]']
        );
    }
    unset($action);
}
