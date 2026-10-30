<?php
/**
 * Optional Forminator booking integration.
 *
 * Fills a Forminator form's class, date and time options from the client's Dream Agility timetable
 * and sends completed bookings to the Dream Agility booking manager. Off by default.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
}

// Named classes saved in Forminator's field settings, keyed by booking role.
function dreamagility_booking_field_classes() {
    return array(
        'class'    => 'da-booking-class',
        'date'     => 'da-booking-date',
        'time'     => 'da-booking-time',
        'name'     => 'da-booking-name',
        'email'    => 'da-booking-email',
        'phone'    => 'da-booking-phone',
        'ref_code' => 'da-booking-reference',
        'message'  => 'da-booking-message',
        'location' => 'da-booking-location',
    );
}

function dreamagility_booking_settings() {
    $options = get_option('dreamagility_settings');

    return array(
        'enabled'  => !empty($options['booking_enabled']),
        'version'  => 'v2' === ($options['booking_version'] ?? '') ? 'v2' : 'v1',
        'form_ids' => dreamagility_booking_parse_form_ids($options['booking_form_ids'] ?? ''),
    );
}

/**
 * Resolve roles from saved field definitions, never from submitted browser mappings.
 * Forminator returns field models; to_array() includes custom-class and element_id.
 */
function dreamagility_booking_resolve_form($form_id) {
    $result = array('fields' => array(), 'definitions' => array(), 'mode' => 'booking', 'errors' => array(), 'warnings' => array());
    if (!is_callable(array('Forminator_API', 'get_form_fields'))) {
        $result['errors'][] = 'Forminator must be active to read the field classes.';
        return $result;
    }

    $models = Forminator_API::get_form_fields($form_id);
    if (is_wp_error($models) || !is_array($models) || empty($models)) {
        $result['errors'][] = 'The configured form could not be read. Check its form ID.';
        return $result;
    }

    $classes = dreamagility_booking_field_classes();
    $types = array(
        'class' => array('select'), 'date' => array('date'), 'time' => array('select'),
        'name' => array('name', 'text'), 'email' => array('email'), 'phone' => array('phone', 'text'),
        'ref_code' => array('hidden', 'text'), 'message' => array('textarea'),
        'location' => array('select'),
    );
    $tracking = array('da-tp-1' => array(), 'da-tp-2' => array());
    foreach ($models as $model) {
        $field = is_object($model) && is_callable(array($model, 'to_array')) ? $model->to_array() : $model;
        if (!is_array($field) || empty($field['element_id'])) {
            continue;
        }
        $id = (string) $field['element_id'];
        $tokens = preg_split('/\s+/', trim((string) ($field['custom-class'] ?? '')));
        foreach ($tracking as $class => $ids) {
            if (in_array($class, $tokens, true)) {
                $tracking[$class][] = $id;
            }
        }
        foreach ($classes as $role => $class) {
            if (!in_array($class, $tokens, true)) {
                continue;
            }
            if (isset($result['fields'][$role])) {
                $result['errors'][] = $class . ' must be used on only one field in this form.';
            }
            if (in_array($id, $result['fields'], true)) {
                $result['errors'][] = 'Each booking class must identify a separate field.';
            }
            if (!in_array($field['type'] ?? '', $types[$role], true)) {
                $result['errors'][] = $class . ' is on an unsupported field type.';
            }
            if (in_array($role, array('class', 'time', 'location'), true) &&
                (('multiselect' === ($field['value_type'] ?? 'single')) || 'enable' === ($field['limit_status'] ?? ''))) {
                $result['errors'][] = $class . ' needs a single-select dropdown without option limits.';
            }
            $result['fields'][$role] = $id;
            $result['definitions'][$role] = $field;
        }
    }

    $has_booking_fields = array_intersect(array('class', 'date', 'time'), array_keys($result['fields']));
    $result['mode'] = empty($has_booking_fields) ? 'enquiry' : 'booking';
    $required = empty($has_booking_fields) ? array('name', 'email', 'message') : array('class', 'date', 'time', 'name', 'email');
    foreach ($required as $role) {
        if (empty($result['fields'][$role])) {
            $result['errors'][] = 'Add ' . $classes[$role] . ' to the corresponding field.';
        }
    }

    // Tracking is optional for booking; report mistakes without disabling the booking form.
    if (!empty($tracking['da-tp-1']) || !empty($tracking['da-tp-2'])) {
        if (count($tracking['da-tp-1']) !== 1 || $tracking['da-tp-1'][0] !== ($result['fields']['name'] ?? '')) {
            $result['warnings'][] = 'Place da-tp-1 on the name field only, alongside da-booking-name.';
        }
        if (count($tracking['da-tp-2']) !== 1 || !in_array($tracking['da-tp-2'][0], array_filter(array($result['fields']['email'] ?? '', $result['fields']['phone'] ?? '')), true)) {
            $result['warnings'][] = 'Place da-tp-2 on exactly one field: email OR phone, never both.';
        }
    }
    return $result;
}

// Turn a comma-separated list of form IDs into unique positive integers.
function dreamagility_booking_parse_form_ids($value) {
    return array_values(array_unique(array_filter(array_map('absint', explode(',', (string) $value)))));
}

function dreamagility_booking_enqueue_scripts() {
    $booking = dreamagility_booking_settings();

    if (!$booking['enabled'] || empty($booking['form_ids']) || !defined('FORMINATOR_VERSION')) {
        return;
    }

    $options = get_option('dreamagility_settings');
    $forms = array();
    foreach ($booking['form_ids'] as $form_id) {
        $resolved = dreamagility_booking_resolve_form($form_id);
        if (empty($resolved['errors'])) {
            $forms[$form_id] = array('fields' => $resolved['fields'], 'mode' => $resolved['mode']);
        }
    }
    if (empty($forms)) {
        return;
    }
    $script = 'assets/js/dreamagility-booking.js';
    $style = 'assets/css/dreamagility-booking.css';

    wp_enqueue_style(
        'dreamagility-booking',
        plugin_dir_url(__DIR__) . $style,
        array(),
        filemtime(plugin_dir_path(__DIR__) . $style)
    );

    wp_enqueue_script(
        'dreamagility-booking',
        plugin_dir_url(__DIR__) . $script,
        array('jquery'),
        filemtime(plugin_dir_path(__DIR__) . $script),
        true
    );

    $config = array(
        'version' => $booking['version'],
        'forms' => $forms,
        'classes' => dreamagility_booking_field_classes(),
    );

    // Pass the same license data the pixel tag gets, so both resolve the same license.
    if (!empty($options['subdomain_licenses_enabled'])) {
        $config['licenseMap'] = $options['license_map'] ?? '{}';
    } else {
        $config['license'] = $options['license_key'] ?? '';
    }

    wp_add_inline_script('dreamagility-booking', 'var dreamagilityBooking = ' . wp_json_encode($config) . ';', 'before');
}
add_action('wp_enqueue_scripts', 'dreamagility_booking_enqueue_scripts');

/**
 * Accept the class, time and SSA V2 location options built in the browser.
 *
 * Forminator rejects any select value that isn't in the form's saved option list, but the booking
 * script fills those lists per visitor. Waive that check for the dynamic fields when the
 * submitted value is well-formed, without writing anything to the form.
 */
function dreamagility_booking_accept_dynamic_options($submit_errors, $form_id, $field_data_array = array()) {
    $booking = dreamagility_booking_settings();

    if (!$booking['enabled'] || empty($submit_errors) || !in_array((int) $form_id, $booking['form_ids'], true)) {
        return $submit_errors;
    }
    $resolved = dreamagility_booking_resolve_form($form_id);
    if (!empty($resolved['errors']) || 'booking' !== $resolved['mode']) {
        return $submit_errors;
    }

    $submitted = array();
    foreach ((array) $field_data_array as $field) {
        if (isset($field['name'], $field['value']) && is_string($field['value'])) {
            $submitted[$field['name']] = trim($field['value']);
        }
    }

    $roles = array(
        $resolved['fields']['class'] => 'class',
        $resolved['fields']['time']  => 'time',
    );
    if ('v2' === $booking['version'] && isset($resolved['fields']['location'])) {
        $roles[$resolved['fields']['location']] = 'location';
    }

    // Remove only the missing-option error; preserve required, limits and custom validation.
    foreach ($submit_errors as $index => $error) {
        foreach ((array) $error as $field_id => $message) {
            $value = $submitted[$field_id] ?? '';
            if (isset($roles[$field_id]) && dreamagility_booking_is_well_formed($roles[$field_id], $value, $booking['version'])) {
                $missing_option = apply_filters(
                    'forminator_select_field_nonexistent_validation_message',
                    esc_html__('Selected value does not exist.', 'forminator'),
                    $field_id,
                    $resolved['definitions'][$roles[$field_id]]
                );
                if ($message === $missing_option) {
                    unset($submit_errors[$index][$field_id]);
                    if (empty($submit_errors[$index])) {
                        unset($submit_errors[$index]);
                    }
                }
            }
        }
    }

    return array_values($submit_errors);
}
add_filter('forminator_custom_form_submit_errors', 'dreamagility_booking_accept_dynamic_options', 10, 3);

function dreamagility_booking_is_well_formed($role, $value, $version = 'v1') {
    if (!is_string($value) || '' === trim($value)) {
        return false;
    }

    if ('v2' === $version) {
        if ('class' === $role) {
            // SSA V2 combines the API event ID and display name.
            return 1 === preg_match('/^[^\\s|]+-.+$/u', $value);
        }
        if ('location' === $role) {
            return true;
        }
        if ('time' === $role) {
            // SSA V2 keeps the displayed start time together with its schedule ID.
            $parts = explode('|', $value);
            return 2 === count($parts) && '' !== trim($parts[1]) &&
                1 === preg_match('/^(?:(?:[01]?\\d|2[0-3]):[0-5]\\d(?::[0-5]\\d)?|(?:0?[1-9]|1[0-2]):[0-5]\\d(?::[0-5]\\d)?\\s*[ap]m)$/i', trim($parts[0]));
        }
        return false;
    }

    if ('class' === $role) {
        return '' !== $value; // Class name from the timetable.
    }

    return 'time' === $role && 1 === preg_match('/^([01]?\d|2[0-3]):[0-5]\d$/', $value); // 24-hour time, e.g. 18:00.
}
