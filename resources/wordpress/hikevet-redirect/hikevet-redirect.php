<?php
/**
 * Plugin Name: HiKeVet – redirecționare către hikevet.ro
 * Description: Trimite permanent (301) toți vizitatorii site-ului public către aceeași pagină de pe https://hikevet.ro. Adminul WordPress, autentificarea, cron-ul WordPress, API-ul și verificările certificatului SSL rămân aici, neatinse. Emailurile domeniului nu sunt afectate. Pentru a opri redirecționarea, dezactivează modulul.
 * Version: 1.0.0
 * Requires PHP: 7.4
 * Author: HiKeVet
 */

if (! defined('ABSPATH')) {
    exit;
}

if (! defined('HIKEVET_REDIRECT_TARGET')) {
    define('HIKEVET_REDIRECT_TARGET', 'https://hikevet.ro');
}

/**
 * Adresa catre care se trimite cererea, sau null daca cererea ramane pe site-ul vechi.
 * Ramane aici tot ce tine de administrare: wp-admin (inclusiv admin-ajax, prin care merge modulul de mutare
 * a datelor), autentificarea, cron-ul, REST API (folosit de editorul din admin), XML-RPC si .well-known (SSL).
 */
function hikevet_redirect_target($uri)
{
    $uri = is_string($uri) && $uri !== '' ? $uri : '/';
    if ($uri[0] !== '/') {
        $uri = '/'.$uri;
    }
    // „//evil.example” ar putea fi citit ca alta gazda: se reduce la o singura bara.
    $uri = '/'.ltrim($uri, '/');
    $path = strtolower((string) parse_url($uri, PHP_URL_PATH));

    foreach (array('/wp-admin', '/wp-login.php', '/wp-cron.php', '/wp-json', '/xmlrpc.php', '/.well-known/', '/wp-signup.php', '/wp-activate.php') as $keep) {
        if (strpos($path, $keep) === 0) {
            return null;
        }
    }
    if (isset($_GET['rest_route'])) {
        return null;
    }

    return rtrim(HIKEVET_REDIRECT_TARGET, '/').$uri;
}

function hikevet_redirect_run()
{
    if ((defined('WP_CLI') && WP_CLI) || (function_exists('wp_doing_cron') && wp_doing_cron()) || (function_exists('wp_doing_ajax') && wp_doing_ajax())) {
        return;
    }
    $target = hikevet_redirect_target(isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '/');
    if ($target === null) {
        return;
    }
    // Redirectionarea nu se pune in cache-ul LiteSpeed (altfel ar ramane si dupa dezactivarea modulului).
    if (! headers_sent()) {
        header('X-LiteSpeed-Cache-Control: no-cache');
        header('Cache-Control: no-store, max-age=0');
    }
    wp_redirect($target, 301, 'HiKeVet');
    exit;
}
add_action('plugins_loaded', 'hikevet_redirect_run', 0);

/** La activare si dezactivare se goleste cache-ul LiteSpeed, ca paginile vechi sa nu mai fie servite din cache. */
function hikevet_redirect_purge()
{
    do_action('litespeed_purge_all');
    if (function_exists('wp_cache_flush')) {
        wp_cache_flush();
    }
}
register_activation_hook(__FILE__, 'hikevet_redirect_purge');
register_deactivation_hook(__FILE__, 'hikevet_redirect_purge');

/** Un mesaj in admin, ca nimeni sa nu se mire ca site-ul public duce in alta parte. */
add_action('admin_notices', function () {
    if (current_user_can('manage_options')) {
        echo '<div class="notice notice-info"><p><strong>Redirecționare activă:</strong> vizitatorii site-ului ajung pe <a href="'.esc_url(HIKEVET_REDIRECT_TARGET).'" target="_blank" rel="noopener">'.esc_html(preg_replace('#^https?://#', '', HIKEVET_REDIRECT_TARGET)).'</a>, la aceeași pagină. Adminul rămâne aici. Pentru a o opri, dezactivează modulul „HiKeVet – redirecționare”.</p></div>';
    }
});
