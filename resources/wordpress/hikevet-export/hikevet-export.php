<?php
/**
 * Plugin Name: HiKeVet – mutarea datelor pe hikevet.ro
 * Description: Pune la dispoziția platformei noi HiKeVet (hikevet.ro) datele acestui site: conturi, animale, contracte de abonament, Wallet, tratamente, consimțăminte și arhiva campaniei de sterilizare, plus PDF-urile și fotografiile lor. Accesul se face doar cu cheia afișată în Instrumente → Mutare HiKeVet. După mutare, dezactivează și șterge modulul.
 * Version: 1.0.0
 * Requires PHP: 7.4
 * Author: HiKeVet
 */

if (! defined('ABSPATH')) {
    exit;
}

final class HiKeVet_Export
{
    const VERSION = '1.0.0';
    const OPTION_KEY = 'hikevet_export_key';
    const OPTION_LOG = 'hikevet_export_log';
    const PAGE_LIMIT = 500;
    /** Un raspuns nu depaseste ~8 MB (consimtamintele au semnaturi mari); restul vine in pagina urmatoare. */
    const PAGE_BYTES = 8388608;
    /** Doar aceste tipuri de fisiere pleaca din uploads; niciodata PHP, scripturi sau arhive. */
    const EXTENSIONS = array('pdf', 'jpg', 'jpeg', 'png', 'webp', 'gif', 'heic', 'heif');

    public static function boot()
    {
        register_activation_hook(__FILE__, array(__CLASS__, 'activate'));
        register_deactivation_hook(__FILE__, array(__CLASS__, 'deactivate'));
        add_action('admin_menu', array(__CLASS__, 'menu'));
        add_action('admin_post_hikevet_export_key', array(__CLASS__, 'regenerate'));
        add_action('wp_ajax_nopriv_hikevet_export', array(__CLASS__, 'handle'));
        add_action('wp_ajax_hikevet_export', array(__CLASS__, 'handle'));
    }

    public static function activate()
    {
        if (! get_option(self::OPTION_KEY)) {
            update_option(self::OPTION_KEY, self::newKey(), false);
        }
    }

    /** La dezactivare cheia dispare: nimeni nu mai poate citi datele, nici cu cheia veche. */
    public static function deactivate()
    {
        delete_option(self::OPTION_KEY);
    }

    public static function newKey()
    {
        return 'hv_'.bin2hex(random_bytes(24));
    }

    // ------------------------------------------------------------------ pagina din admin

    public static function menu()
    {
        add_management_page('Mutare HiKeVet', 'Mutare HiKeVet', 'manage_options', 'hikevet-export', array(__CLASS__, 'page'));
    }

    public static function regenerate()
    {
        if (! current_user_can('manage_options') || ! check_admin_referer('hikevet_export_key')) {
            wp_die('Acces interzis.');
        }
        update_option(self::OPTION_KEY, self::newKey(), false);
        wp_safe_redirect(admin_url('tools.php?page=hikevet-export&nou=1'));
        exit;
    }

    public static function page()
    {
        if (! current_user_can('manage_options')) {
            return;
        }
        $key = get_option(self::OPTION_KEY);
        if (! $key) {
            $key = self::newKey();
            update_option(self::OPTION_KEY, $key, false);
        }
        $log = array_reverse((array) get_option(self::OPTION_LOG, array()));
        echo '<div class="wrap"><h1>Mutarea datelor pe hikevet.ro</h1>';
        if (isset($_GET['nou'])) {
            echo '<div class="notice notice-success"><p>Cheia a fost schimbată. Cheia veche nu mai funcționează.</p></div>';
        }
        echo '<p>Copiază cele două valori de mai jos în <strong>adminul hikevet.ro → Sistem → Migrare date</strong>. Platforma nouă citește singură datele și fișierele (doar PDF-uri și imagini).</p>';
        echo '<table class="form-table"><tr><th>Adresa acestui site</th><td><input type="text" class="regular-text code" readonly onclick="this.select()" value="'.esc_attr(home_url('/')).'"></td></tr>';
        echo '<tr><th>Cheie de acces</th><td><input type="text" class="large-text code" readonly onclick="this.select()" value="'.esc_attr($key).'"><p class="description">Cine are cheia poate citi toate datele clienților (inclusiv CNP-uri și semnături). Nu o trimite pe email sau în chat; lipește-o direct în adminul hikevet.ro.</p></td></tr></table>';
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
        wp_nonce_field('hikevet_export_key');
        echo '<input type="hidden" name="action" value="hikevet_export_key"><p><button class="button">Generează o cheie nouă</button> <span class="description">Cheia veche încetează imediat să funcționeze.</span></p></form>';
        echo '<h2>După mutare</h2><p>Dezactivează și șterge acest modul din <em>Module</em>. La dezactivare cheia se șterge automat.</p>';
        echo '<h2>Ultimele accesări</h2>';
        if (! $log) {
            echo '<p>Nicio accesare încă.</p>';
        } else {
            echo '<table class="widefat striped"><thead><tr><th>Data</th><th>IP</th><th>Ce s-a cerut</th><th>Rezultat</th></tr></thead><tbody>';
            foreach (array_slice($log, 0, 30) as $row) {
                echo '<tr><td>'.esc_html($row['at']).'</td><td>'.esc_html($row['ip']).'</td><td>'.esc_html($row['what']).'</td><td>'.esc_html($row['ok'] ? 'permis' : 'refuzat').'</td></tr>';
            }
            echo '</tbody></table>';
        }
        echo '</div>';
    }

    // ------------------------------------------------------------------ cererile platformei noi

    public static function handle()
    {
        $what = isset($_POST['what']) ? sanitize_key(wp_unslash($_POST['what'])) : '';
        $key = isset($_POST['key']) ? (string) wp_unslash($_POST['key']) : '';
        $expected = (string) get_option(self::OPTION_KEY);
        $ok = $_SERVER['REQUEST_METHOD'] === 'POST' && $expected !== '' && strlen($key) === strlen($expected) && hash_equals($expected, $key);

        // Prea multe incercari gresite de pe acelasi IP: blocat 15 minute.
        $ip = isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : '';
        $failKey = 'hikevet_export_fail_'.md5($ip);
        if ((int) get_transient($failKey) >= 10) {
            self::fail(429, 'Prea multe încercări. Încearcă peste 15 minute.');
        }
        if (! $ok) {
            set_transient($failKey, (int) get_transient($failKey) + 1, 15 * MINUTE_IN_SECONDS);
            self::log($what, $ip, false);
            self::fail(403, 'Cheie greșită sau lipsă.');
        }
        if (in_array($what, array('manifest', 'files'), true)) {
            self::log($what, $ip, true);
        }

        @set_time_limit(300);
        nocache_headers();
        header('X-Robots-Tag: noindex');

        switch ($what) {
            case 'manifest':
                self::json(self::manifest());
            case 'table':
                $table = isset($_POST['table']) ? (string) wp_unslash($_POST['table']) : '';
                $offset = isset($_POST['offset']) ? max(0, (int) $_POST['offset']) : 0;
                $limit = isset($_POST['limit']) ? min(self::PAGE_LIMIT, max(1, (int) $_POST['limit'])) : self::PAGE_LIMIT;
                self::json(self::tablePage($table, $offset, $limit));
            case 'files':
                self::json(array('files' => self::files()));
            case 'file':
                self::sendFile(isset($_POST['path']) ? (string) wp_unslash($_POST['path']) : '');
            default:
                self::fail(400, 'Cerere necunoscută.');
        }
    }

    /** Ce contine site-ul: versiuni, prefixul tabelelor, tabelele cu numarul de randuri. */
    public static function manifest()
    {
        global $wpdb;
        $tables = array();
        foreach (self::tableNames() as $name) {
            $tables[] = array('name' => $name, 'rows' => (int) $wpdb->get_var('SELECT COUNT(*) FROM `'.esc_sql($name).'`'));
        }
        $plugins = array();
        foreach ((array) get_option('active_plugins', array()) as $plugin) {
            $plugins[] = dirname((string) $plugin);
        }

        return array(
            'plugin' => self::VERSION,
            'wordpress' => get_bloginfo('version'),
            'php' => PHP_VERSION,
            'site' => home_url('/'),
            'prefix' => $wpdb->prefix,
            'charset' => $wpdb->charset,
            'tables' => $tables,
            'active_plugins' => $plugins,
            'generated_at' => gmdate('c'),
        );
    }

    /** Doar tabelele acestui site (cu prefixul lui), nu si alte baze sau alte instalari din aceeasi baza. */
    public static function tableNames()
    {
        global $wpdb;
        $like = $wpdb->esc_like($wpdb->prefix).'%';
        $names = $wpdb->get_col($wpdb->prepare('SHOW TABLES LIKE %s', $like));

        return array_values(array_filter((array) $names, function ($name) use ($wpdb) {
            return strpos($name, $wpdb->prefix) === 0;
        }));
    }

    /** O pagina dintr-un tabel: coloanele (cu tipul MySQL) si randurile, in ordinea cheii primare. */
    public static function tablePage($table, $offset, $limit)
    {
        global $wpdb;
        if (! in_array($table, self::tableNames(), true)) {
            self::fail(404, 'Tabel necunoscut.');
        }
        $quoted = '`'.str_replace('`', '', $table).'`';
        $columns = array();
        $primary = array();
        foreach ((array) $wpdb->get_results('SHOW COLUMNS FROM '.$quoted, ARRAY_A) as $column) {
            $columns[] = array('name' => $column['Field'], 'type' => $column['Type'], 'null' => $column['Null'] === 'YES', 'key' => $column['Key']);
            if ($column['Key'] === 'PRI') {
                $primary[] = '`'.str_replace('`', '', $column['Field']).'`';
            }
        }
        $order = $primary ? ' ORDER BY '.implode(', ', $primary) : '';
        $fetched = (array) $wpdb->get_results($wpdb->prepare('SELECT * FROM '.$quoted.$order.' LIMIT %d OFFSET %d', $limit, $offset), ARRAY_N);
        $rows = array();
        $bytes = 0;
        foreach ($fetched as $row) {
            foreach ($row as $j => $value) {
                // Valorile binare (rare in WordPress) nu pot calatori in JSON: se trimit codate base64, marcate.
                if (is_string($value) && ! self::isUtf8($value)) {
                    $row[$j] = array('b64' => base64_encode($value));
                }
                $bytes += is_string($value) ? strlen($value) : 8;
            }
            $rows[] = $row;
            if ($bytes > self::PAGE_BYTES) {
                break;
            }
        }

        return array('table' => $table, 'offset' => $offset, 'columns' => $columns, 'rows' => $rows, 'done' => count($fetched) < $limit && count($rows) === count($fetched));
    }

    public static function isUtf8($value)
    {
        return function_exists('mb_check_encoding') ? mb_check_encoding($value, 'UTF-8') : (bool) preg_match('//u', $value);
    }

    /** Fisierele din uploads care pot fi cerute: doar PDF-uri si imagini, fara variantele redimensionate. */
    public static function files()
    {
        $base = self::uploadsDir();
        $out = array();
        if (! $base) {
            return $out;
        }
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if (! $file->isFile()) {
                continue;
            }
            $relative = ltrim(str_replace('\\', '/', substr($file->getPathname(), strlen($base))), '/');
            if (! self::allowed($relative)) {
                continue;
            }
            $out[] = array('path' => $relative, 'size' => $file->getSize());
        }

        return $out;
    }

    public static function allowed($relative)
    {
        $extension = strtolower(pathinfo($relative, PATHINFO_EXTENSION));
        if (! in_array($extension, self::EXTENSIONS, true)) {
            return false;
        }
        // Variantele „-300x200.jpg” generate de WordPress nu sunt originale.
        if (preg_match('/-\d+x\d+\.[a-z]+$/i', $relative)) {
            return false;
        }
        foreach (array('ai1wm-backups/', 'cache/', 'elementor/css/', 'wc-logs/', 'woocommerce_transient_files/') as $skip) {
            if (strpos($relative, $skip) === 0) {
                return false;
            }
        }

        return strpos($relative, '..') === false;
    }

    public static function uploadsDir()
    {
        $uploads = wp_upload_dir(null, false);
        $base = isset($uploads['basedir']) ? realpath($uploads['basedir']) : false;

        return $base ? rtrim(str_replace('\\', '/', $base), '/') : null;
    }

    /** Un singur fisier, verificat sa fie in uploads si de tip permis; amprenta SHA-256 in antet. */
    public static function sendFile($relative)
    {
        $base = self::uploadsDir();
        $relative = ltrim(str_replace('\\', '/', $relative), '/');
        $path = $base ? realpath($base.'/'.$relative) : false;
        if (! $path || ! self::allowed($relative) || strpos(str_replace('\\', '/', $path), $base.'/') !== 0 || ! is_file($path)) {
            self::fail(404, 'Fișier indisponibil.');
        }
        while (ob_get_level()) {
            ob_end_clean();
        }
        header('Content-Type: application/octet-stream');
        header('Content-Length: '.filesize($path));
        header('X-HV-Sha256: '.hash_file('sha256', $path));
        readfile($path);
        exit;
    }

    // ------------------------------------------------------------------ utilitare

    private static function json($data)
    {
        while (ob_get_level()) {
            ob_end_clean();
        }
        header('Content-Type: application/json; charset=utf-8');
        echo wp_json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    private static function fail($status, $message)
    {
        status_header($status);
        self::json(array('error' => $message));
    }

    private static function log($what, $ip, $ok)
    {
        $log = (array) get_option(self::OPTION_LOG, array());
        $log[] = array('at' => current_time('mysql'), 'ip' => $ip, 'what' => $what, 'ok' => $ok);
        update_option(self::OPTION_LOG, array_slice($log, -100), false);
    }
}

HiKeVet_Export::boot();
