<?php
// WordPress minim pentru modulul hikevet-redirect. Utilizare: php wp-redirect-harness.php <plugin.php> <URI> [ajax|cron]
define('ABSPATH', __DIR__);
$GLOBALS['hv_actions'] = [];
function add_action($hook, $cb) { $GLOBALS['hv_actions'][$hook][] = $cb; }
function register_activation_hook() {}
function register_deactivation_hook() {}
function do_action() {}
function wp_doing_ajax() { return ($GLOBALS['argv'][3] ?? '') === 'ajax'; }
function wp_doing_cron() { return ($GLOBALS['argv'][3] ?? '') === 'cron'; }
function wp_redirect($to, $status) { echo json_encode(['to' => $to, 'status' => $status]); return true; }
$_SERVER['REQUEST_URI'] = $argv[2];
parse_str((string) parse_url($argv[2], PHP_URL_QUERY), $_GET);
require $argv[1];
foreach ($GLOBALS['hv_actions']['plugins_loaded'] ?? [] as $cb) { $cb(); }
echo json_encode(['to' => null]);
