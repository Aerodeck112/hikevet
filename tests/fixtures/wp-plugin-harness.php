<?php
// Un „WordPress” minim, doar cat sa poata rula modulul hikevet-export in teste. Fara date reale.
// Utilizare: php wp-plugin-harness.php <plugin.php> <uploads_dir> <json cerere POST>
define('ABSPATH', __DIR__);
define('ARRAY_A', 'ARRAY_A');
define('ARRAY_N', 'ARRAY_N');
define('MINUTE_IN_SECONDS', 60);
$GLOBALS['hv_options'] = ['hikevet_export_key' => 'hv_cheie_corecta', 'active_plugins' => ['hikevet-export/hikevet-export.php']];
$GLOBALS['hv_status'] = 200;
function add_action() {}
function register_activation_hook() {}
function register_deactivation_hook() {}
function get_option($k, $d = false) { return $GLOBALS['hv_options'][$k] ?? $d; }
function update_option($k, $v) { $GLOBALS['hv_options'][$k] = $v; return true; }
function delete_option($k) { unset($GLOBALS['hv_options'][$k]); }
function get_transient($k) { return $GLOBALS['hv_options']['_t_'.$k] ?? false; }
function set_transient($k, $v) { $GLOBALS['hv_options']['_t_'.$k] = $v; }
function sanitize_key($k) { return preg_replace('/[^a-z0-9_\-]/', '', strtolower($k)); }
function wp_unslash($v) { return $v; }
function current_time() { return '2026-11-28 10:00:00'; }
function status_header($s) { $GLOBALS['hv_status'] = $s; }
function nocache_headers() {}
function wp_json_encode($d, $f = 0) { return json_encode($d, $f); }
function home_url($p = '') { return 'https://vechi.example.test'.$p; }
function get_bloginfo() { return '6.8'; }
function esc_sql($s) { return addslashes($s); }
function wp_upload_dir() { return ['basedir' => $GLOBALS['argv'][2]]; }

class FakeWpdb
{
    public $prefix = 'wpx_';
    public $charset = 'utf8mb4';
    private PDO $pdo;
    public function __construct()
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->exec('CREATE TABLE wpx_users (ID INTEGER PRIMARY KEY, user_email TEXT)');
        $this->pdo->exec('CREATE TABLE altsite_users (ID INTEGER PRIMARY KEY, user_email TEXT)');
        for ($i = 1; $i <= 5; $i++) {
            $this->pdo->exec("INSERT INTO wpx_users VALUES ($i, 'client$i@example.test')");
        }
        $this->pdo->exec("INSERT INTO wpx_users VALUES (6, X'FF00FE')");
    }
    public function esc_like($s) { return addcslashes($s, '_%\\'); }
    public function prepare($q, ...$args) { foreach ($args as $a) { $q = preg_replace('/%[sd]/', is_int($a) ? (string) $a : "'".addslashes($a)."'", $q, 1); } return $q; }
    public function get_col($q)
    {
        if (preg_match("/SHOW TABLES LIKE '(.*)'/", $q, $m)) {
            $like = str_replace(['\\\\_', '\\_'], '_', $m[1]);
            return array_values(array_filter(['wpx_users', 'altsite_users'], fn ($t) => str_starts_with($t, rtrim($like, '%'))));
        }
        return [];
    }
    public function get_var($q) { return $this->pdo->query(str_replace('`', '"', $q))->fetchColumn(); }
    public function get_results($q, $mode)
    {
        if (preg_match('/SHOW COLUMNS FROM `(.+)`/', $q, $m)) {
            return array_map(fn ($c) => ['Field' => $c['name'], 'Type' => $c['type'] === 'INTEGER' ? 'bigint(20) unsigned' : 'varchar(100)', 'Null' => 'YES', 'Key' => $c['pk'] ? 'PRI' : ''],
                $this->pdo->query('PRAGMA table_info("'.$m[1].'")')->fetchAll(PDO::FETCH_ASSOC));
        }
        return $this->pdo->query(str_replace('`', '"', $q))->fetchAll(PDO::FETCH_NUM);
    }
}
$GLOBALS['wpdb'] = new FakeWpdb;
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['REMOTE_ADDR'] = '203.0.113.9';
$_POST = json_decode($argv[3], true);
register_shutdown_function(function () { fwrite(STDERR, (string) $GLOBALS['hv_status']); });
require $argv[1];
HiKeVet_Export::handle();
