<?php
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

    // Set script source based on beta feature toggle
    $script_src = $enable_beta ? 'https://dreamagilitypixel.s3.eu-west-1.amazonaws.com/da_tracking_pixel.beta.js' : 'https://dreamagilitypixel.s3.eu-west-1.amazonaws.com/da_tracking_pixel.min.js';

    // Add random parameter to avoid caching
    $script_src .= '?rand=' . rand();

    // Output the script tag with attributes
    echo sprintf(
        '<script src="%s" type="text/javascript" license="%s" alignment="%s" font-size="%s" background-color="%s" font-color="%s" display-widget="%s" label="%s" defer></script>',
        esc_url($script_src),
        esc_attr($license),
        esc_attr($alignment),
        esc_attr($font_size),
        esc_attr($background_color),
        esc_attr($font_color),
        esc_attr($display_widget),
        esc_attr($label)
    );
}
add_action('wp_head', 'dreamagility_enqueue_scripts');
?>
