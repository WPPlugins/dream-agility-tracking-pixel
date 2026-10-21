<?php
/*
Plugin Name: Dream Agility Tracking Pixel
Description: A plugin to add the Dream Agility tracking pixel to your WordPress site.
Version: 1.0.16
Author: Dream Agility
Requires at least: 5.3.2
Requires PHP: 7.0
*/

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
}

// Include the main class and scripts
require_once plugin_dir_path( __FILE__ ) . 'includes/dreamagility-tracking-pixel-class.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/dreamagility-tracking-pixel-scripts.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/dreamagility-beta-channel.php';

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
        'subdomain_licenses_enabled',
        'Enable Subdomain Licenses',
        'dreamagility_subdomain_licenses_callback',
        'dreamagility',
        'dreamagility_settings_section'
    );

    add_settings_field(
        'license_key',
        'License Key / Map',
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
        'Use Beta Tracking Script',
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

// Subdomain licenses toggle callback
function dreamagility_subdomain_licenses_callback() {
    $options = get_option('dreamagility_settings');
    $checked = isset($options['subdomain_licenses_enabled']) && $options['subdomain_licenses_enabled'] ? 'checked' : '';
    echo '<input type="checkbox" id="subdomain_licenses_toggle" name="dreamagility_settings[subdomain_licenses_enabled]" value="1" ' . $checked . '>';
}

// License key callback
function dreamagility_license_key_callback() {
    $options = get_option('dreamagility_settings');
    $license_key = esc_attr($options['license_key'] ?? '');
    $license_map_json = esc_attr($options['license_map'] ?? '[]');
    $subdomain_enabled = isset($options['subdomain_licenses_enabled']) && $options['subdomain_licenses_enabled'];
    ?>
    <div id="single_license_container" style="<?php echo $subdomain_enabled ? 'display:none;' : ''; ?>">
        <input type="text" name="dreamagility_settings[license_key]" value="<?php echo $license_key; ?>">
    </div>

    <div id="subdomain_licenses_container" style="<?php echo !$subdomain_enabled ? 'display:none;' : ''; ?>">
        <table id="subdomain_licenses_table" class="wp-list-table widefat striped" style="width: 50%">
            <thead>
                <tr>
                    <th style="width: 40%;text-align: center;">Subdomain</th>
                    <th style="width: 40%;text-align: center;">License</th>
                    <th style="width: 20%;"></th>
                </tr>
            </thead>
            <tbody>
                <!-- Rows will be added here by JavaScript -->
            </tbody>
        </table>
        <button type="button" id="add_subdomain_license_row" class="button button-secondary" style="margin-top: 10px;">Add Row</button>
        <input type="hidden" id="license_map_input" name="dreamagility_settings[license_map]" value='<?php echo $license_map_json; ?>'>
    </div>

    <script>
    document.addEventListener('DOMContentLoaded', function() {
        const toggle = document.getElementById('subdomain_licenses_toggle');
        const singleContainer = document.getElementById('single_license_container');
        const subdomainContainer = document.getElementById('subdomain_licenses_container');
        const tableBody = document.querySelector('#subdomain_licenses_table tbody');
        const addRowButton = document.getElementById('add_subdomain_license_row');
        const licenseMapInput = document.getElementById('license_map_input');

        function renderTable() {
            tableBody.innerHTML = '';
            let licenseMap = [];
            try {
                licenseMap = JSON.parse(licenseMapInput.value || '[]');
            } catch (e) {
                licenseMap = [];
            }
            
            // Handle both array of objects and object of key-value pairs
            let licenseData = [];
            if (Array.isArray(licenseMap)) {
                licenseData = licenseMap;
            } else if (typeof licenseMap === 'object' && licenseMap !== null) {
                for (const subdomain in licenseMap) {
                    licenseData.push({ subdomain, license: licenseMap[subdomain] });
                }
            }

            licenseData.forEach(item => {
                const row = tableBody.insertRow();
                row.innerHTML = `
                    <td><input type="text" class="subdomain-input widefat" value="${item.subdomain || ''}"></td>
                    <td><input type="text" class="license-input widefat" value="${item.license || ''}"></td>
                    <td><button type="button" class="button button-link-delete remove-row">Remove</button></td>
                `;
            });
        }

        function updateLicenseMapInput() {
            const rows = tableBody.querySelectorAll('tr');
            const licenseMap = {};
            rows.forEach(row => {
                const subdomain = row.querySelector('.subdomain-input').value.trim();
                const license = row.querySelector('.license-input').value.trim();
                if (subdomain && license) {
                    licenseMap[subdomain] = license;
                }
            });
            licenseMapInput.value = JSON.stringify(licenseMap);
        }

        toggle.addEventListener('change', function() {
            singleContainer.style.display = this.checked ? 'none' : 'block';
            subdomainContainer.style.display = this.checked ? 'block' : 'none';
        });

        addRowButton.addEventListener('click', function() {
            const row = tableBody.insertRow();
            row.innerHTML = `
                <td><input type="text" class="subdomain-input widefat"></td>
                <td><input type="text" class="license-input widefat"></td>
                <td><button type="button" class="button button-link-delete remove-row">Remove</button></td>
            `;
        });

        tableBody.addEventListener('click', function(e) {
            if (e.target.classList.contains('remove-row')) {
                e.target.closest('tr').remove();
                updateLicenseMapInput();
            }
        });

        tableBody.addEventListener('input', function(e) {
            if (e.target.classList.contains('subdomain-input') || e.target.classList.contains('license-input')) {
                updateLicenseMapInput();
            }
        });

        const form = document.querySelector('form[action="options.php"]');
        if (form) {
            form.addEventListener('submit', function() {
                if (toggle.checked) {
                     updateLicenseMapInput();
                } else {
                    // Clear the license map if subdomain licenses are disabled
                    licenseMapInput.value = '{}';
                }
            });
        }

        renderTable();
    });
    </script>
    <?php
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
    echo '<input type="checkbox" name="dreamagility_settings[enable_beta]" value="1" ' . $checked . '> Use Beta Tracking Script';
    echo '<p class="description">Changes the external tracking script only. Install beta plugin code separately under Plugin versions below.</p>';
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
        <?php do_action( 'dreamagility_after_settings_form' ); ?>
    </div>
    <?php
}
?>
