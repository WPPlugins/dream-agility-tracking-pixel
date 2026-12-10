<?php
/** Email confirmation for SalesSignal check-in. No Forminator submission is made. */
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

function dreamagility_check_in_default_api_origin() {
    return 'https://api.dreamagility-coreservices.co.uk';
}

/** Only a site administrator's saved origin can choose the destination. */
function dreamagility_check_in_valid_api_origin($value) {
    if (!is_string($value) || !filter_var(trim($value), FILTER_VALIDATE_URL)) { return false; }
    $parts = wp_parse_url(trim($value));
    if (!is_array($parts) || empty($parts['host']) || empty($parts['scheme'])
        || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])
        || (!empty($parts['path']) && '/' !== $parts['path'])) {
        return false;
    }
    if ('https' === strtolower($parts['scheme'])) { return true; }
    return 'http' === strtolower($parts['scheme'])
        && in_array(strtolower($parts['host']), array('localhost', '127.0.0.1', '[::1]'), true);
}

function dreamagility_check_in_sanitize_settings($input) {
    if (!array_key_exists('reception_api_origin', $input)) { return $input; }
    $value = is_string($input['reception_api_origin']) ? trim($input['reception_api_origin']) : '';
    if ('' === $value) {
        $input['reception_api_origin'] = dreamagility_check_in_default_api_origin();
    } elseif (dreamagility_check_in_valid_api_origin($value)) {
        $input['reception_api_origin'] = rtrim(esc_url_raw($value), '/');
    } else {
        $previous = get_option('dreamagility_settings');
        $previous = is_array($previous) ? ($previous['reception_api_origin'] ?? '') : '';
        $input['reception_api_origin'] = dreamagility_check_in_valid_api_origin($previous)
            ? rtrim($previous, '/') : dreamagility_check_in_default_api_origin();
        add_settings_error('dreamagility_settings', 'reception_api_origin', 'Enter an HTTPS API origin without a path, query, or credentials. HTTP is allowed only for localhost development.');
    }
    return $input;
}

function dreamagility_check_in_api_origin() {
    $options = get_option('dreamagility_settings');
    $origin = is_array($options) ? ($options['reception_api_origin'] ?? '') : '';
    return dreamagility_check_in_valid_api_origin($origin)
        ? rtrim($origin, '/') : dreamagility_check_in_default_api_origin();
}

function dreamagility_check_in_register_settings() {
    add_settings_section('dreamagility_reception_section', 'SalesSignal confirmation', 'dreamagility_check_in_settings_description', 'dreamagility');
    add_settings_field('reception_api_origin', 'SalesSignal API origin', 'dreamagility_check_in_api_origin_field', 'dreamagility', 'dreamagility_reception_section');
}
add_action('admin_init', 'dreamagility_check_in_register_settings');

function dreamagility_check_in_settings_description() {
    echo '<p>Place <code>[salessignal_confirmation]</code> on a dedicated confirmation page, then configure that page URL in SalesSignal settings &amp; families in the Dream Agility platform. This module is independent of Forminator booking.</p>';
}

function dreamagility_check_in_api_origin_field() {
    echo '<input type="url" class="regular-text" name="dreamagility_settings[reception_api_origin]" value="' . esc_attr(dreamagility_check_in_api_origin()) . '">';
    echo '<p class="description">The default is the Dream Agility API. Change it only when testing against a trusted staging API.</p>';
}

function dreamagility_check_in_is_page() {
    if (!is_singular()) { return false; }
    $post = get_post();
    return $post && (has_shortcode($post->post_content, 'salessignal_confirmation')
        || has_shortcode($post->post_content, 'dreamagility_check_in_confirmation'));
}

/** Visibility protection requires an exact, attribute-free shortcode in saved page content. */
function dreamagility_check_in_shortcode_marker() {
    return '[salessignal_confirmation]';
}

function dreamagility_check_in_shortcode_markers() {
    return array(dreamagility_check_in_shortcode_marker(), '[dreamagility_check_in_confirmation]');
}

/** Keep the PHP listing predicate aligned with the canonical-literal SQL predicate below. */
function dreamagility_check_in_is_confirmation_post($post) {
    if (!is_object($post) || !isset($post->post_type, $post->post_content) || 'page' !== $post->post_type) { return false; }
    foreach (dreamagility_check_in_shortcode_markers() as $marker) {
        if (false !== strpos($post->post_content, $marker)) { return true; }
    }
    return false;
}

function dreamagility_check_in_robots($robots) {
    if (!is_singular() || !dreamagility_check_in_is_confirmation_post(get_post())) { return $robots; }
    unset($robots['index'], $robots['follow']);
    $robots['noindex'] = true;
    $robots['nofollow'] = true;
    $robots['noarchive'] = true;
    return $robots;
}
add_filter('wp_robots', 'dreamagility_check_in_robots', 99);

/** Leave editor, REST, CLI and scheduled maintenance listings unchanged. */
function dreamagility_check_in_is_public_listing_request() {
    return !is_admin()
        && !(defined('REST_REQUEST') && REST_REQUEST)
        && !(defined('WP_CLI') && WP_CLI)
        && !(defined('DOING_CRON') && DOING_CRON);
}

/** Core reuses these arguments for both sitemap URLs and its pagination count. */
function dreamagility_check_in_sitemap_query_args($args, $post_type) {
    if ('page' === $post_type) {
        $args['dreamagility_check_in_exclude_pages'] = true;
        $args['suppress_filters'] = false;
    }
    return $args;
}
add_filter('wp_sitemaps_posts_query_args', 'dreamagility_check_in_sitemap_query_args', 10, 2);

/** Exclude before LIMIT/counting, without loading an unbounded array of page IDs. */
function dreamagility_check_in_exclude_pages_where($where, $query) {
    $sitemap = true === $query->get('dreamagility_check_in_exclude_pages');
    $search = dreamagility_check_in_is_public_listing_request() && $query->is_search();
    if (!$sitemap && !$search) { return $where; }
    global $wpdb;
    // BINARY preserves the shortcode's case sensitivity; esc_like protects its underscores.
    $conditions = array();
    $markers = array();
    foreach (dreamagility_check_in_shortcode_markers() as $marker) {
        $conditions[] = "BINARY {$wpdb->posts}.post_content NOT LIKE %s";
        $markers[] = '%' . $wpdb->esc_like($marker) . '%';
    }
    return $where . $wpdb->prepare(
        " AND ({$wpdb->posts}.post_type <> 'page' OR (" . implode(' AND ', $conditions) . '))',
        ...$markers
    );
}
add_filter('posts_where', 'dreamagility_check_in_exclude_pages_where', 10, 2);

/** Covers wp_list_pages and the core Page List block without changing saved pages. */
function dreamagility_check_in_filter_page_list($pages) {
    if (!dreamagility_check_in_is_public_listing_request()) { return $pages; }
    return array_values(array_filter($pages, function ($page) {
        return !dreamagility_check_in_is_confirmation_post($page);
    }));
}
add_filter('get_pages', 'dreamagility_check_in_filter_page_list');

/** Hide page-object links in rendered classic menus; never rewrite menu records/options. */
function dreamagility_check_in_filter_menu_items($items) {
    if (!dreamagility_check_in_is_public_listing_request()) { return $items; }
    return array_values(array_filter($items, function ($item) {
        if (!isset($item->type, $item->object, $item->object_id)
            || 'post_type' !== $item->type || 'page' !== $item->object) {
            return true;
        }
        return !dreamagility_check_in_is_confirmation_post(get_post((int) $item->object_id));
    }));
}
add_filter('wp_nav_menu_objects', 'dreamagility_check_in_filter_menu_items');

function dreamagility_check_in_private_page() {
    if (!dreamagility_check_in_is_page()) { return; }
    if (!defined('DONOTCACHEPAGE')) { define('DONOTCACHEPAGE', true); }
    nocache_headers();
    if (!headers_sent()) {
        header('Referrer-Policy: no-referrer');
        if (dreamagility_check_in_is_confirmation_post(get_post())) {
            header('X-Robots-Tag: noindex, nofollow, noarchive', false);
        }
    }
}
add_action('template_redirect', 'dreamagility_check_in_private_page', 0);

/** Runs before the pixel and normal head scripts; never embeds a visitor token in HTML. */
function dreamagility_check_in_bootstrap() {
    if (!dreamagility_check_in_is_page()) { return; }
    echo '<meta name="referrer" content="no-referrer">';
    echo '<script id="dreamagility-check-in-bootstrap">';
    // Static, shipped source. No request or saved settings are interpolated into this script.
    readfile(dirname(__DIR__) . '/assets/js/dreamagility-check-in-bootstrap.js');
    echo '</script>';
}
add_action('wp_head', 'dreamagility_check_in_bootstrap', -1000);

function dreamagility_check_in_enqueue_assets() {
    if (!dreamagility_check_in_is_page()) { return; }
    $root = dirname(__DIR__);
    $url = plugin_dir_url($root . '/dream-agility-tracking-pixel.php');
    wp_enqueue_style('dreamagility-check-in', $url . 'assets/css/dreamagility-check-in.css', array(), (string) filemtime($root . '/assets/css/dreamagility-check-in.css'));
    wp_enqueue_script('dreamagility-check-in', $url . 'assets/js/dreamagility-check-in.js', array(), (string) filemtime($root . '/assets/js/dreamagility-check-in.js'), true);
    wp_add_inline_script('dreamagility-check-in', 'window.DreamAgilityCheckInConfig = ' . wp_json_encode(array(
        'endpoint' => dreamagility_check_in_api_origin() . '/api/reception/confirm',
    ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';', 'before');
}
add_action('wp_enqueue_scripts', 'dreamagility_check_in_enqueue_assets');

function dreamagility_check_in_register_shortcode() {
    add_shortcode('salessignal_confirmation', 'dreamagility_check_in_shortcode');
    // Keep existing confirmation pages working.
    add_shortcode('dreamagility_check_in_confirmation', 'dreamagility_check_in_shortcode');
}
add_action('init', 'dreamagility_check_in_register_shortcode');

function dreamagility_check_in_shortcode() {
    return '<section class="da-check-in" data-da-check-in aria-label="Email confirmation">'
        . '<div class="da-check-in__mark" aria-hidden="true"><svg viewBox="0 0 48 48" focusable="false"><circle cx="24" cy="24" r="21" fill="none" stroke="currentColor" stroke-width="3"/><path d="m14 24 7 7 14-15" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/></svg></div>'
        . '<h2 data-da-check-in-heading>Confirming your email</h2>'
        . '<p data-da-check-in-status role="status" aria-live="polite">Please keep this page open while we confirm your check-in.</p>'
        . '<button type="button" data-da-check-in-retry hidden>Try again</button>'
        . '<noscript><p>Enable JavaScript to confirm your email, or ask reception for help.</p></noscript>'
        . '</section>';
}
