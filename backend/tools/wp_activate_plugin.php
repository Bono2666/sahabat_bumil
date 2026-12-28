<?php
// Activates the Sahabat Bumil plugin from the CLI: ssh aqiqahon php < tools/wp_activate_plugin.php
$_SERVER['HTTP_HOST'] = 'sahabataqiqah.co.id';
$_SERVER['REQUEST_URI'] = '/';
define('WP_USE_THEMES', false);
require '/home/sahaba89/public_html/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
$plugin = 'sahabat-bumil-articles/sahabat-bumil-articles.php';
$r = activate_plugin($plugin);
echo is_wp_error($r) ? 'error: ' . $r->get_error_message() : 'active: ' . (is_plugin_active($plugin) ? 'yes' : 'no');
echo "\n";
