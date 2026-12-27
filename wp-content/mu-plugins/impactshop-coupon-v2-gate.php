<?php
/**
 * Plugin Name: Impact Shop - Coupon catalog v2
 * Description: Install only for the approved v2 reader release.
 */

if (defined('ABSPATH') && function_exists('impactshop_coupon_v2_rest') && !defined('SHARITY_COUPON_V2_ENABLED')) {
    define('SHARITY_COUPON_V2_ENABLED', true);
}
