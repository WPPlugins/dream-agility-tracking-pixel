<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

function dreamagility_enqueue_scripts() {
    // Get plugin settings
    $options = get_option('dreamagility_settings');
    $license = $options['license_key'] ?? '';
    $alignment = $options['alignment'] ?? 'right';
    $font_size = isset($options['font_size']) ? $options['font_size'] . 'px' : '12px';
    $background_color = $options['background_color'] ?? '#00627D';
    $font_color = $options['font_color'] ?? '#ffffff';
    $display_widget = $options['display_widget'] ?? 'yes';
    $label = $options['label'] ?? 'Ref Code:';
    $enable_beta = $options['enable_beta'] ?? false;
    $subdomain_enabled = $options['subdomain_licenses_enabled'] ?? false;
    $license_map = $options['license_map'] ?? '{}';

    // Set script source based on beta feature toggle
    $script_src = $enable_beta ? 'https://dreamagilitypixel.s3.eu-west-1.amazonaws.com/da_tracking_pixel.beta.js' : 'https://dreamagilitypixel.s3.eu-west-1.amazonaws.com/da_tracking_pixel.min.js';

    // Add random parameter to avoid caching
    $script_src .= '?rand=' . rand();

    // Build script attributes
    $attributes = [
        'src' => esc_url($script_src),
        'type' => 'text/javascript',
        'alignment' => esc_attr($alignment),
        'font-size' => esc_attr($font_size),
        'background-color' => esc_attr($background_color),
        'font-color' => esc_attr($font_color),
        'display-widget' => esc_attr($display_widget),
        'label' => esc_attr($label)
    ];

    if ($subdomain_enabled) {
        $attributes['license-map'] = esc_attr($license_map);
    } else {
        $attributes['license'] = esc_attr($license);
    }

    $attribute_string = '';
    foreach ($attributes as $key => $value) {
        if ($key === 'license-map') {
            // Use single quotes for license-map to handle the JSON string correctly.
            $attribute_string .= sprintf("%s='%s' ", $key, $value);
        } else {
            $attribute_string .= sprintf('%s="%s" ', $key, $value);
        }
    }

    // Output the script tag with attributes
    echo sprintf('<script %s defer></script>', trim($attribute_string));
}
add_action('wp_head', 'dreamagility_enqueue_scripts');
?>
