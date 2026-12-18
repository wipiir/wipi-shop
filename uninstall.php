<?php
if (! defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

wp_clear_scheduled_hook('wipishop_tickets_autoclose');
wp_clear_scheduled_hook('wipishop_extras_hourly');

$wipishop_opts = get_option('wipishop_settings', []);
if (empty($wipishop_opts['advanced']['remove_data'])) {
    return; // Keep everything unless the admin explicitly asked to wipe the data.
}

define('WIPISHOP_DIR', plugin_dir_path(__FILE__));
require_once WIPISHOP_DIR . 'includes/core/class-wipishop-install.php';
WIPIShop_Install::purge();
