<?php
/**
 * Plugin Name: Sharity NGO Admin
 * Description: Verified organisational representation for the Sharity civil portal.
 */

if (!defined('ABSPATH')) {
    return;
}

$sharity_ngo_admin_dir = __DIR__ . '/sharity-ngo-admin/';
if (is_readable($sharity_ngo_admin_dir . 'representation-store.php')
    && is_readable($sharity_ngo_admin_dir . 'representation.php')) {
    require_once $sharity_ngo_admin_dir . 'representation-store.php';
    require_once $sharity_ngo_admin_dir . 'representation.php';
    if (is_readable($sharity_ngo_admin_dir . 'advice-store.php')
        && is_readable($sharity_ngo_admin_dir . 'advice-files.php')
        && is_readable($sharity_ngo_admin_dir . 'advice-cases.php')) {
        require_once $sharity_ngo_admin_dir . 'advice-store.php';
        require_once $sharity_ngo_admin_dir . 'advice-files.php';
        require_once $sharity_ngo_admin_dir . 'advice-cases.php';
        if (is_readable($sharity_ngo_admin_dir . 'advice-review.php')
            && is_readable($sharity_ngo_admin_dir . 'advice-jobs.php')) {
            require_once $sharity_ngo_admin_dir . 'advice-review.php';
            require_once $sharity_ngo_admin_dir . 'advice-jobs.php';
            if (is_readable($sharity_ngo_admin_dir . 'advice-mini.php')) {
                require_once $sharity_ngo_admin_dir . 'advice-mini.php';
            }
        }
    }
    if (is_readable($sharity_ngo_admin_dir . 'profile.php')) {
        require_once $sharity_ngo_admin_dir . 'profile.php';
        if (is_readable($sharity_ngo_admin_dir . 'profile-publication.php')) {
            require_once $sharity_ngo_admin_dir . 'profile-publication.php';
        }
    }
}
unset($sharity_ngo_admin_dir);
