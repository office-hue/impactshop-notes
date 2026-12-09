<?php
/**
 * Plugin Name: ImpactShop Profile Nickname Write Fence
 * Description: Keep nickname writes paused independently of the profile layout release.
 */

if (!defined('ABSPATH')) {
    exit;
}

// WordPress has already run authentication, owner policy and route permissions.
// The registered route (not the raw URL or a particular callback) defines scope.
add_filter('rest_dispatch_request', static function ($result, WP_REST_Request $request, string $route) {
    if ($route !== '/impact/v1/identity/profile' || $request->get_method() !== 'POST') {
        return $result;
    }

    $response = new WP_REST_Response([
        'code' => 'impactshop_profile_nickname_paused',
        'message' => 'A becenév módosítása átmenetileg nem elérhető.',
    ], 503);
    $response->header('Cache-Control', 'private, no-store, max-age=0');
    $response->header('Vary', 'Cookie');
    return $response;
}, PHP_INT_MAX, 3);
