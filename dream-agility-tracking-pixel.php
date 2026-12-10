<?php
/*
Plugin Name: Dream Agility Tracking Pixel
Description: A plugin to add the Dream Agility tracking pixel to your WordPress site.
Version: 1.1.3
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
require_once plugin_dir_path( __FILE__ ) . 'includes/dreamagility-booking.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/dreamagility-check-in.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/dreamagility-website-check-in.php';

// Register settings
function dreamagility_register_settings() {
    register_setting('dreamagility_settings_group', 'dreamagility_settings', array(
        'sanitize_callback' => 'dreamagility_sanitize_settings',
    ));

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

    add_settings_section(
        'dreamagility_booking_section',
        'Booking (Forminator)',
        'dreamagility_booking_section_callback',
        'dreamagility'
    );

    add_settings_field(
        'booking_enabled',
        'Enable Booking',
        'dreamagility_booking_enabled_callback',
        'dreamagility',
        'dreamagility_booking_section'
    );

    add_settings_section(
        'dreamagility_booking_configuration_section',
        'Booking form configuration',
        '__return_false',
        'dreamagility_booking_configuration'
    );

    add_settings_field(
        'booking_version',
        'Booking version',
        'dreamagility_booking_version_callback',
        'dreamagility_booking_configuration',
        'dreamagility_booking_configuration_section'
    );

    add_settings_field(
        'booking_form_ids',
        'Booking Form IDs',
        'dreamagility_booking_form_ids_callback',
        'dreamagility_booking_configuration',
        'dreamagility_booking_configuration_section'
    );

    add_settings_field(
        'booking_classes',
        'Booking field classes',
        'dreamagility_booking_classes_callback',
        'dreamagility_booking_configuration',
        'dreamagility_booking_configuration_section'
    );
}
add_action('admin_init', 'dreamagility_register_settings');

// Sanitize the booking settings. Other settings are stored as submitted.
function dreamagility_sanitize_settings($input) {
    if (!is_array($input)) {
        return array();
    }

    if (isset($input['booking_form_ids'])) {
        $input['booking_form_ids'] = implode(', ', dreamagility_booking_parse_form_ids($input['booking_form_ids']));
    }
    $input['booking_version'] = 'v2' === ($input['booking_version'] ?? '') ? 'v2' : 'v1';

    // Field IDs are now resolved from the classes saved in each Forminator form.
    unset($input['booking_fields']);

    return dreamagility_check_in_sanitize_settings($input);
}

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

// Booking section callback
function dreamagility_booking_section_callback() {
    echo 'Fill a Forminator booking form\'s class, date and time options from your Dream Agility timetable, and send completed bookings to Dream Agility.';

    if (!defined('FORMINATOR_VERSION')) {
        echo '<p><strong>Forminator is not active.</strong> Bookings need the Forminator plugin.</p>';
    }
}

// Enable booking callback
function dreamagility_booking_enabled_callback() {
    $options = get_option('dreamagility_settings');
    $checked = !empty($options['booking_enabled']) ? 'checked' : '';
    echo '<label><input type="checkbox" id="dreamagility_booking_enabled" name="dreamagility_settings[booking_enabled]" value="1" aria-controls="dreamagility_booking_configuration" aria-expanded="' . (!empty($options['booking_enabled']) ? 'true' : 'false') . '" ' . $checked . '> Enable Booking</label>';
}

// Booking version callback
function dreamagility_booking_version_callback() {
    $booking = dreamagility_booking_settings();
    echo '<select id="dreamagility_booking_version" name="dreamagility_settings[booking_version]">';
    echo '<option value="v1"' . ('v1' === $booking['version'] ? ' selected' : '') . '>SSA V1</option>';
    echo '<option value="v2"' . ('v2' === $booking['version'] ? ' selected' : '') . '>SSA V2</option>';
    echo '</select>';
    echo '<p class="description">Choose the version configured for your Dream Agility account. SSA V1 uses CSV timetables; SSA V2 uses the booking API and supports multiple locations.</p>';
}

// Booking form IDs callback
function dreamagility_booking_form_ids_callback() {
    $options = get_option('dreamagility_settings');
    $form_ids = esc_attr($options['booking_form_ids'] ?? '');
    echo '<input type="text" name="dreamagility_settings[booking_form_ids]" value="' . $form_ids . '">';
    echo '<p class="description">The ID in the form\'s shortcode, e.g. 123 for [forminator_form id="123"]. Separate multiple booking or enquiry forms with commas. Only these forms are handled.</p>';
}

// Class guide, shown only when booking is enabled.
function dreamagility_booking_classes_callback() {
    $labels = array(
        'class'    => 'Class/course — single-select dropdown',
        'date'     => 'Booking date — date picker',
        'time'     => 'Booking time — single-select dropdown',
        'name'     => 'Customer name — single name or text input',
        'email'    => 'Customer email — email input',
        'phone'    => 'Customer phone — phone input (optional)',
        'ref_code' => 'Reference code — hidden or text input (optional)',
        'message'  => 'Message — textarea for enquiry forms',
        'location' => 'SSA V2 location — single-select dropdown (needed for multiple locations)',
    );
    echo '<p>In the Forminator editor, open each field and go to <strong>Styling &gt; Additional CSS Classes</strong>. Add the matching class below without a leading dot, then save the form. Use each booking class on only one field per form. Existing classes can stay; separate them with spaces.</p>';
    echo '<table class="widefat striped" style="max-width: 760px"><thead><tr><th>Class name</th><th>Place on this field</th></tr></thead><tbody>';
    foreach (dreamagility_booking_field_classes() as $role => $class) {
        printf(
            '<tr><td><code>%s</code></td><td>%s</td></tr>',
            esc_html($class),
            esc_html($labels[$role])
        );
    }
    echo '</tbody></table>';
    echo '<p>Booking forms need class, date, time, name and email. An enquiry-only form needs name, email and message, with no class/date/time fields. The plugin finds each form\'s field IDs automatically from its saved classes. Previous field-ID settings are no longer used.</p>';
    echo '<p>For SSA V2 accounts with multiple locations, add <code>da-booking-location</code> to a location dropdown. A single-location account selects its location automatically. All booking dropdowns must be single-select without option limits.</p>';
    echo '<p><strong>For the tracking pixel:</strong> add <code>da-tp-1</code> to the name field alongside <code>da-booking-name</code>. Add <code>da-tp-2</code> to <strong>either the email field OR the phone field — exactly one, never both</strong>, alongside that field\'s booking class. For example: name <code>da-booking-name da-tp-1</code>, email <code>da-booking-email da-tp-2</code>, phone <code>da-booking-phone</code>.</p>';
    echo '<p>Add <code>da-submit</code> to the submit button for the pixel\'s existing lead tracking. Booking requests still wait for a successful Forminator submission.</p>';

    $booking = dreamagility_booking_settings();
    if (defined('FORMINATOR_VERSION')) {
        foreach ($booking['form_ids'] as $form_id) {
            $resolved = dreamagility_booking_resolve_form($form_id);
            foreach (array_merge($resolved['errors'], $resolved['warnings']) as $message) {
                printf('<p class="description"><strong>Form %d:</strong> %s</p>', $form_id, esc_html($message));
            }
        }
    }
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
    $booking = dreamagility_booking_settings();
    ?>
    <div class="wrap">
        <h1>Dream Agility Settings</h1>
        <form action="options.php" method="post">
            <?php
            settings_fields('dreamagility_settings_group');
            do_settings_sections('dreamagility');
            ?>
            <div id="dreamagility_booking_configuration" <?php echo $booking['enabled'] ? '' : 'hidden'; ?>>
                <?php do_settings_sections('dreamagility_booking_configuration'); ?>
            </div>
            <?php
            submit_button('Save Settings');
            ?>
        </form>
        <?php do_action( 'dreamagility_after_settings_form' ); ?>
    </div>
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        const toggle = document.getElementById('dreamagility_booking_enabled');
        const configuration = document.getElementById('dreamagility_booking_configuration');
        function updateBookingConfiguration() {
            configuration.hidden = !toggle.checked;
            toggle.setAttribute('aria-expanded', String(toggle.checked));
        }
        toggle.addEventListener('change', updateBookingConfiguration);
        updateBookingConfiguration();
    });
    </script>
    <?php
}
?>
