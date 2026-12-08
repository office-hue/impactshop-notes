<?php

// Service-authenticated handoff of a persisted human decision. No worker or mail authority.
function sharity_ngo_admin_advice_mini(WP_REST_Request $request): WP_REST_Response
{
    $key = defined('SHARITY_NGO_ADVICE_MINI_KEY') ? SHARITY_NGO_ADVICE_MINI_KEY : '';
    $audience = defined('SHARITY_NGO_ADVICE_MINI_SITE') ? SHARITY_NGO_ADVICE_MINI_SITE : '';
    if (!is_string($key) || !preg_match('/\A[a-f0-9]{64}\z/', $key)
        || !is_string($audience) || !preg_match('/\A[a-z0-9-]{1,63}\z/', $audience)) {
        return sharity_ngo_admin_response(['status' => 'not_found'], 404);
    }

    $method = $request->get_method();
    $body = $request->get_body();
    $stamp = $request->get_header('x-sharity-advice-time');
    $signature = $request->get_header('x-sharity-advice-signature');
    if (!in_array($method, ['GET', 'POST'], true) || strlen($body) > 256
        || !is_string($stamp) || !preg_match('/\A[0-9]{10}\z/', $stamp) || abs(time() - (int) $stamp) > 60
        || !is_string($signature) || !preg_match('/\A[a-f0-9]{64}\z/', $signature)) {
        return sharity_ngo_admin_response(['status' => 'unauthorized'], 401);
    }
    $message = implode("\n", ['ngo-advice-mini-v1', $audience, $method, $request->get_route(), $stamp, hash('sha256', $body)]);
    if (!hash_equals(hash_hmac('sha256', $message, $key), $signature)) {
        return sharity_ngo_admin_response(['status' => 'unauthorized'], 401);
    }

    $params = $request->get_url_params();
    $ngoId = sharity_ngo_admin_positive_id($params['ngo_id'] ?? null);
    $id = $params['case_id'] ?? '';
    if ($ngoId === null || !is_string($id) || !preg_match('/\A[a-f0-9]{32}\z/', $id)) {
        return sharity_ngo_admin_response(['status' => 'not_found'], 404);
    }
    try {
        if ($method === 'GET') {
            if ($body !== '') {
                return sharity_ngo_admin_response(['status' => 'invalid'], 400);
            }
            $result = sharity_ngo_admin_advice_decision_readback($id, $ngoId);
        } else {
            $input = json_decode($body, true, 4);
            if (!is_array($input) || count($input) !== 2 || !is_int($input['revision'] ?? null)
                || $input['revision'] < 1 || $input['revision'] > 2147483647
                || !is_string($input['digest'] ?? null) || !preg_match('/\A[a-f0-9]{64}\z/', $input['digest'])) {
                return sharity_ngo_admin_response(['status' => 'invalid'], 400);
            }
            $result = sharity_ngo_admin_advice_publish($id, $input['revision'], $input['digest'], $ngoId);
        }
    } catch (Throwable $failure) {
        $result = ['status' => 'unavailable'];
    }
    $status = match ($result['status']) {
        'pending', 'approved', 'rework', 'rejected', 'delivered' => 200,
        'not_found', 'disabled' => 404,
        'expired', 'conflict' => 409,
        default => 503,
    };
    if ($result['status'] === 'disabled') {
        $result = ['status' => 'not_found'];
    }
    return sharity_ngo_admin_response($result, $status);
}

add_action('rest_api_init', static function (): void {
    $path = '/ngo-admin/advice-mini/(?P<ngo_id>[0-9]{1,16})/(?P<case_id>[a-f0-9]{32})';
    foreach (['/decision' => 'GET', '/publish' => 'POST'] as $suffix => $method) {
        register_rest_route('sharity/v1', $path . $suffix, [[
            'methods' => $method,
            'permission_callback' => '__return_true',
            'callback' => 'sharity_ngo_admin_advice_mini',
        ]]);
    }
});
