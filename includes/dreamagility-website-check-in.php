<?php
/** SalesSignal static QR destination: create a walk-in lead from the visitor's own browser. */
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

function dreamagility_website_check_in_is_page() {
    if (!is_singular()) { return false; }
    $post = get_post();
    return $post && (has_shortcode($post->post_content, 'salessignal')
        || has_shortcode($post->post_content, 'dreamagility_check_in'));
}

function dreamagility_website_check_in_register_settings() {
    add_settings_section('dreamagility_website_check_in_section', 'SalesSignal website check-in', 'dreamagility_website_check_in_description', 'dreamagility');
    add_settings_field('website_check_in_enabled', 'Custom SalesSignal forms', 'dreamagility_website_check_in_enabled_field', 'dreamagility', 'dreamagility_website_check_in_section');
}
add_action('admin_init', 'dreamagility_website_check_in_register_settings');

function dreamagility_website_check_in_description() {
    echo '<p>Place <code>[salessignal]</code> on the page opened by your static QR code, and save its URL in SalesSignal settings &amp; families in the Dream Agility platform. It collects name, email and phone and creates a walk-in lead using this visitor\'s tracking reference. It uses the SalesSignal API origin below and does not require Forminator.</p>';
    echo '<p>For an existing form, enable custom SalesSignal forms and add <code>check-in-form</code> to the form or its wrapper. Add <code>da-check-in-name</code>, <code>da-check-in-email</code> and <code>da-check-in-phone</code> to one input or field wrapper each. Use a single full-name input. The plugin handles submission directly; do not add booking classes or <code>da-submit</code>/<code>da-tp-*</code> tracking classes.</p>';
}

function dreamagility_website_check_in_enabled_field() {
    $options = get_option('dreamagility_settings');
    $checked = !empty($options['website_check_in_enabled']) ? ' checked' : '';
    echo '<input type="hidden" name="dreamagility_settings[website_check_in_enabled]" value="0">';
    echo '<label><input type="checkbox" name="dreamagility_settings[website_check_in_enabled]" value="1"' . $checked . '> Handle forms marked with check-in-form throughout this site</label>';
    echo '<p class="description">The shortcode works without this option. Keep the tracking pixel enabled. Use the platform\'s manual form for visitors without a device.</p>';
}

function dreamagility_website_check_in_enqueue_assets() {
    $options = get_option('dreamagility_settings');
    if (empty($options['website_check_in_enabled']) && !dreamagility_website_check_in_is_page()) { return; }
    $root = dirname(__DIR__);
    $url = plugin_dir_url($root . '/dream-agility-tracking-pixel.php');
    wp_enqueue_style('dreamagility-website-check-in', $url . 'assets/css/dreamagility-website-check-in.css', array(), (string) filemtime($root . '/assets/css/dreamagility-website-check-in.css'));
    // Register our capture listeners before the deferred pixel and page-builder scripts.
    wp_enqueue_script('dreamagility-website-check-in', $url . 'assets/js/dreamagility-website-check-in.js', array(), (string) filemtime($root . '/assets/js/dreamagility-website-check-in.js'), false);
    $config = array('endpoint' => dreamagility_check_in_api_origin() . '/api/reception/website-check-in');
    if (!empty($options['subdomain_licenses_enabled'])) {
        $config['licenseMap'] = $options['license_map'] ?? '{}';
    } else {
        $config['license'] = $options['license_key'] ?? '';
    }
    wp_add_inline_script('dreamagility-website-check-in', 'window.DreamAgilityWebsiteCheckInConfig = ' . wp_json_encode($config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';', 'before');
}
add_action('wp_enqueue_scripts', 'dreamagility_website_check_in_enqueue_assets');

function dreamagility_website_check_in_register_shortcode() {
    add_shortcode('salessignal', 'dreamagility_website_check_in_shortcode');
    // Keep existing visitor pages working.
    add_shortcode('dreamagility_check_in', 'dreamagility_website_check_in_shortcode');
}
add_action('init', 'dreamagility_website_check_in_register_shortcode');

function dreamagility_website_check_in_shortcode() {
    return '<section class="da-website-check-in" aria-label="Visitor check-in">'
        . '<div data-da-website-check-in-intro><h2>Welcome. Let\'s check you in.</h2><p>Enter your details to check in, then return to reception.</p></div>'
        . '<form class="check-in-form" method="post" data-da-check-in-shortcode>'
        . '<label>Full name<input class="da-check-in-name" name="fullName" autocomplete="name" maxlength="150" required></label>'
        . '<label>Email address<input class="da-check-in-email" name="email" type="email" autocomplete="email" maxlength="254" required></label>'
        . '<label>Phone number<input class="da-check-in-phone" name="phoneNumber" type="tel" autocomplete="tel" maxlength="80" required></label>'
        . '<button type="submit" data-da-website-check-in-submit disabled>Check in</button><p data-da-website-check-in-status role="status" aria-live="polite"></p>'
        . '</form><noscript><p>Enable JavaScript to check in, or ask reception for help.</p></noscript></section>';
}
