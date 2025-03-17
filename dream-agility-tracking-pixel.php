<?php
/*
Plugin Name: Dream Agility Tracking Pixel
Description: A plugin to add the Dream Agility tracking pixel to your WordPress site.
Version: 1.0.11
Author: Dream Agility
*/

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
}

// Include the main class and scripts
require_once plugin_dir_path( __FILE__ ) . 'includes/dreamagility-tracking-pixel-class.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/dreamagility-tracking-pixel-scripts.php';

// Register settings
function dreamagility_register_settings() {
    register_setting('dreamagility_settings_group', 'dreamagility_settings');

    add_settings_section(
        'dreamagility_settings_section',
        'Dream Agility Settings',
        'dreamagility_settings_section_callback',
        'dreamagility'
    );

    add_settings_field(
        'license_key',
        'License Key',
        'dreamagility_license_key_callback',
        'dreamagility',
        'dreamagility_settings_section'
    );

    add_settings_field(
        'alignment',
        'Alignment',
        'dreamagility_alignment_callback',
        'dreamagility',
        'dreamagility_settings_section'
    );

    add_settings_field(
        'font_size',
        'Font Size',
        'dreamagility_font_size_callback',
        'dreamagility',
        'dreamagility_settings_section'
    );

    add_settings_field(
        'background_color',
        'Background Color',
        'dreamagility_background_color_callback',
        'dreamagility',
        'dreamagility_settings_section'
    );

    add_settings_field(
        'font_color',
        'Font Color',
        'dreamagility_font_color_callback',
        'dreamagility',
        'dreamagility_settings_section'
    );

    add_settings_field(
        'display_widget',
        'Display Widget',
        'dreamagility_display_widget_callback',
        'dreamagility',
        'dreamagility_settings_section'
    );

    add_settings_field(
        'label',
        'Label',
        'dreamagility_label_callback',
        'dreamagility',
        'dreamagility_settings_section'
    );

    add_settings_field(
        'enable_beta',
        'Enable Beta Features',
        'dreamagility_enable_beta_callback',
        'dreamagility',
        'dreamagility_settings_section'
    );
}
add_action('admin_init', 'dreamagility_register_settings');

// Settings section callback
function dreamagility_settings_section_callback() {
    echo 'Configure your Dream Agility settings below:';
}

// License key callback
function dreamagility_license_key_callback() {
    $options = get_option('dreamagility_settings');
    echo '<input type="text" name="dreamagility_settings[license_key]" value="' . esc_attr($options['license_key'] ?? '') . '">';
}

// Alignment callback
function dreamagility_alignment_callback() {
    $options = get_option('dreamagility_settings');
    $alignment = esc_attr($options['alignment'] ?? 'right');
    ?>
    <select name="dreamagility_settings[alignment]">
        <option value="left" <?php selected($alignment, 'left'); ?>>Left</option>
        <option value="center" <?php selected($alignment, 'center'); ?>>Center</option>
        <option value="right" <?php selected($alignment, 'right'); ?>>Right</option>
    </select>
    <?php
}

// Font size callback
function dreamagility_font_size_callback() {
    $options = get_option('dreamagility_settings');
    $font_size = esc_attr($options['font_size'] ?? '12');
    echo '<input type="number" name="dreamagility_settings[font_size]" value="' . $font_size . '"> px';
}

// Background color callback
function dreamagility_background_color_callback() {
    $options = get_option('dreamagility_settings');
    $background_color = esc_attr($options['background_color'] ?? '#00627D');
    echo '<input type="color" name="dreamagility_settings[background_color]" value="' . $background_color . '">';
}

// Font color callback
function dreamagility_font_color_callback() {
    $options = get_option('dreamagility_settings');
    $font_color = esc_attr($options['font_color'] ?? '#ffffff');
    echo '<input type="color" name="dreamagility_settings[font_color]" value="' . $font_color . '">';
}

// Display widget callback
function dreamagility_display_widget_callback() {
    $options = get_option('dreamagility_settings');
    $value = $options['display_widget'] ?? 'yes'; // Default to 'yes'
    // Hidden field ensures a value is always submitted.
    echo '<input type="hidden" name="dreamagility_settings[display_widget]" value="no">';
    echo '<input type="checkbox" name="dreamagility_settings[display_widget]" value="yes" ' . checked( $value, 'yes', false ) . '> Display Widget';
}

// Label callback
function dreamagility_label_callback() {
    $options = get_option('dreamagility_settings');
    $label = esc_attr($options['label'] ?? 'Ref Code:');
    echo '<input type="text" name="dreamagility_settings[label]" value="' . $label . '">';
}

// Enable beta callback
function dreamagility_enable_beta_callback() {
    $options = get_option('dreamagility_settings');
    $checked = isset($options['enable_beta']) && $options['enable_beta'] ? 'checked' : '';
    echo '<input type="checkbox" name="dreamagility_settings[enable_beta]" value="1" ' . $checked . '> Enable Beta Features';
}

// Add settings page to menu
function dreamagility_settings_page() {
    add_options_page(
        'Dream Agility Settings',
        'Dream Agility',
        'manage_options',
        'dreamagility',
        'dreamagility_settings_page_html'
    );
}
add_action('admin_menu', 'dreamagility_settings_page');

// Settings page HTML
function dreamagility_settings_page_html() {
    ?>
    <div class="wrap">
        <h1>Dream Agility Settings</h1>
        <form action="options.php" method="post">
            <?php
            settings_fields('dreamagility_settings_group');
            do_settings_sections('dreamagility');
            submit_button('Save Settings');
            ?>
        </form>
    </div>
    <?php
}
?>
