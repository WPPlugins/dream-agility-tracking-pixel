<?php
/** Opt-in WordPress.org development builds; independent of optional integrations. */
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

function dreamagility_channel_plugin_file() {
    return plugin_basename( dirname( __DIR__ ) . '/dream-agility-tracking-pixel.php' );
}

function dreamagility_channel_installed_version() {
    $data = get_file_data( dirname( __DIR__ ) . '/dream-agility-tracking-pixel.php', array( 'Version' => 'Version' ) );
    return $data['Version'];
}

function dreamagility_channel_is_enrolled() {
    return ! is_multisite() && (bool) get_option( 'dreamagility_beta_enrolled', false );
}

function dreamagility_channel_supported() {
    global $wp_version;
    return ! is_multisite() && version_compare( $wp_version, '6.3', '>=' );
}

/** No server-provided URL is trusted: packages are restricted to this plugin on WordPress.org. */
function dreamagility_channel_validate_release( $data, $channel ) {
    if ( ! in_array( $channel, array( 'beta', 'stable' ), true ) || ! is_array( $data ) ||
        ! isset( $data['schema'], $data['version'], $data['package'] ) || 1 !== $data['schema'] ||
        ! is_string( $data['version'] ) || ! is_string( $data['package'] ) ) {
        return new WP_Error( 'da_release_invalid', 'The release information is invalid.' );
    }
    $pattern = 'beta' === $channel ? '/^\d+\.\d+\.\d+-beta\.[1-9]\d*\z/' : '/^\d+(?:\.\d+){1,3}\z/';
    $package = 'https://downloads.wordpress.org/plugin/dream-agility-tracking-pixel' .
        ( 'beta' === $channel ? '' : '.' . $data['version'] ) . '.zip';
    if ( ! preg_match( $pattern, $data['version'] ) || $package !== $data['package'] ) {
        return new WP_Error( 'da_release_invalid', 'The release version or package URL is invalid.' );
    }
    foreach ( array( 'requires', 'requires_php' ) as $key ) {
        if ( ! isset( $data[ $key ] ) ) {
            $data[ $key ] = '';
        }
        if ( ! is_string( $data[ $key ] ) || ( '' !== $data[ $key ] && ! preg_match( '/^\d+(?:\.\d+){0,3}\z/', $data[ $key ] ) ) ) {
            return new WP_Error( 'da_release_invalid', 'The release requirements are invalid.' );
        }
    }
    return $data;
}

function dreamagility_channel_compatible( $release ) {
    global $wp_version;
    return ( empty( $release['requires'] ) || version_compare( $wp_version, $release['requires'], '>=' ) ) &&
        ( empty( $release['requires_php'] ) || version_compare( PHP_VERSION, $release['requires_php'], '>=' ) );
}

/** Fetches public release metadata only. No settings, licenses or site URL are sent. */
function dreamagility_channel_release( $channel, $refresh = false ) {
    if ( ! in_array( $channel, array( 'beta', 'stable' ), true ) ) {
        return new WP_Error( 'da_release_invalid', 'Unknown release channel.' );
    }
    $key = 'dreamagility_release_' . $channel;
    $cached = get_transient( $key );
    if ( ! $refresh && false !== $cached ) {
        return $cached;
    }
    $url = 'beta' === $channel
        ? 'https://plugins.svn.wordpress.org/dream-agility-tracking-pixel/trunk/beta-channel.json'
        : 'https://api.wordpress.org/plugins/info/1.2/?action=plugin_information&request%5Bslug%5D=dream-agility-tracking-pixel';
    $response = wp_safe_remote_get( $url, array(
        'timeout' => 10, 'redirection' => 0, 'limit_response_size' => 262144,
        'user-agent' => 'DreamAgility-Beta-Channel/1',
    ) );
    $release = new WP_Error( 'da_release_unavailable', 'Release information is unavailable. Try checking again later.' );
    if ( ! is_wp_error( $response ) && 200 === wp_remote_retrieve_response_code( $response ) ) {
        $data = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( 'stable' === $channel && is_array( $data ) && isset( $data['version'], $data['download_link'] ) ) {
            $data = array(
                'schema' => 1, 'version' => $data['version'], 'package' => $data['download_link'],
                'requires' => isset( $data['requires'] ) ? $data['requires'] : '',
                'requires_php' => isset( $data['requires_php'] ) ? $data['requires_php'] : '',
            );
        }
        $release = dreamagility_channel_validate_release( $data, $channel );
    } elseif ( ! is_wp_error( $response ) && 'beta' === $channel && 404 === wp_remote_retrieve_response_code( $response ) ) {
        $release = new WP_Error( 'da_no_beta', 'No beta release is currently published.' );
    }
    set_transient( $key, $release, is_wp_error( $release ) ? 60 : 300 );
    return $release;
}

function dreamagility_channel_update_offer( $release ) {
    return (object) array(
        'slug' => 'dream-agility-tracking-pixel', 'plugin' => dreamagility_channel_plugin_file(),
        'new_version' => $release['version'], 'package' => $release['package'],
        'url' => 'https://wordpress.org/plugins/dream-agility-tracking-pixel/',
        'requires' => $release['requires'], 'requires_php' => $release['requires_php'],
        'dreamagility_beta' => false !== strpos( $release['version'], '-beta.' ),
    );
}

/** Plugin enrollment is independent of the tracking script preference. */
function dreamagility_channel_filter_updates( $transient ) {
    if ( ! is_object( $transient ) || empty( $transient->checked ) || ! dreamagility_channel_supported() ||
        ! dreamagility_channel_is_enrolled() ) {
        return $transient;
    }
    $plugin = dreamagility_channel_plugin_file();
    $release = dreamagility_channel_release( 'beta' );
    if ( is_wp_error( $release ) || ! dreamagility_channel_compatible( $release ) ||
        ! version_compare( $release['version'], dreamagility_channel_installed_version(), '>' ) ) {
        return $transient;
    }
    // A newer stable release takes precedence over an older beta.
    if ( isset( $transient->response[ $plugin ] ) && empty( $transient->response[ $plugin ]->dreamagility_beta ) &&
        version_compare( $transient->response[ $plugin ]->new_version, $release['version'], '>=' ) ) {
        return $transient;
    }
    $transient->response[ $plugin ] = dreamagility_channel_update_offer( $release );
    unset( $transient->no_update[ $plugin ] );
    return $transient;
}
add_filter( 'pre_set_site_transient_update_plugins', 'dreamagility_channel_filter_updates' );

/** Remove stale beta offers immediately after opt-out, without contacting a server. */
function dreamagility_channel_filter_cached_updates( $transient ) {
    $plugin = dreamagility_channel_plugin_file();
    if ( is_object( $transient ) && isset( $transient->response[ $plugin ] ) &&
        ! empty( $transient->response[ $plugin ]->dreamagility_beta ) &&
        ( ! dreamagility_channel_supported() || ! dreamagility_channel_is_enrolled() ) ) {
        $transient = clone $transient;
        unset( $transient->response[ $plugin ] );
    }
    return $transient;
}
add_filter( 'site_transient_update_plugins', 'dreamagility_channel_filter_cached_updates' );

/** Beta installs always require an administrator's update action, even if auto-updates are enabled. */
function dreamagility_channel_auto_update( $update, $item ) {
    if ( isset( $item->plugin ) && dreamagility_channel_plugin_file() === $item->plugin && ! empty( $item->dreamagility_beta ) ) {
        return false;
    }
    return $update;
}
add_filter( 'auto_update_plugin', 'dreamagility_channel_auto_update', 10, 2 );

/** Pin the expected version before download; never trust a changed/missing cached offer afterward. */
function dreamagility_channel_pre_download( $reply, $package, $upgrader, $hook_extra ) {
    global $dreamagility_channel_target;
    if ( empty( $hook_extra['plugin'] ) || dreamagility_channel_plugin_file() !== $hook_extra['plugin'] ||
        'https://downloads.wordpress.org/plugin/dream-agility-tracking-pixel.zip' !== $package ) {
        return $reply;
    }
    if ( isset( $dreamagility_channel_target ) ) {
        return $reply;
    }
    $updates = get_site_transient( 'update_plugins' );
    $plugin = dreamagility_channel_plugin_file();
    if ( ! dreamagility_channel_supported() || ! dreamagility_channel_is_enrolled() || empty( $updates->response[ $plugin ]->dreamagility_beta ) ) {
        return new WP_Error( 'da_consent', 'Install Beta Version must be used to opt into beta plugin code first.' );
    }
    $offer = $updates->response[ $plugin ];
    $target = dreamagility_channel_validate_release( array(
        'schema' => 1, 'version' => $offer->new_version, 'package' => $offer->package,
        'requires' => isset( $offer->requires ) ? $offer->requires : '',
        'requires_php' => isset( $offer->requires_php ) ? $offer->requires_php : '',
    ), 'beta' );
    if ( is_wp_error( $target ) ) {
        return $target;
    }
    $dreamagility_channel_target = $target;
    return $reply;
}
add_filter( 'upgrader_pre_download', 'dreamagility_channel_pre_download', 10, 4 );

/** Verify mutable development downloads before WordPress clears the installed directory. */
function dreamagility_channel_validate_source( $source, $remote_source, $upgrader, $hook_extra ) {
    global $wp_filesystem, $dreamagility_channel_target;
    if ( is_wp_error( $source ) || empty( $hook_extra['plugin'] ) || dreamagility_channel_plugin_file() !== $hook_extra['plugin'] ) {
        return $source;
    }
    $target = isset( $dreamagility_channel_target ) ? $dreamagility_channel_target : null;
    if ( ! $target ) {
        $updates = get_site_transient( 'update_plugins' );
        $plugin = dreamagility_channel_plugin_file();
        if ( empty( $updates->response[ $plugin ]->dreamagility_beta ) ) {
            return $source;
        }
        $offer = $updates->response[ $plugin ];
        $target = array(
            'schema' => 1, 'version' => $offer->new_version, 'package' => $offer->package,
            'requires' => isset( $offer->requires ) ? $offer->requires : '',
            'requires_php' => isset( $offer->requires_php ) ? $offer->requires_php : '',
        );
    }
    $channel = false !== strpos( $target['version'], '-beta.' ) ? 'beta' : 'stable';
    $target = dreamagility_channel_validate_release( $target, $channel );
    if ( is_wp_error( $target ) ) {
        return $target;
    }
    $contents = $wp_filesystem->get_contents( trailingslashit( $source ) . 'dream-agility-tracking-pixel.php' );
    if ( basename( untrailingslashit( $source ) ) !== dirname( dreamagility_channel_plugin_file() ) || ! is_string( $contents ) ||
        ! preg_match( '/^[ \t\/*#@]*Version:\s*([^\r\n]+)/mi', $contents, $match ) || trim( $match[1] ) !== $target['version'] ||
        ! $wp_filesystem->exists( trailingslashit( $source ) . 'includes/dreamagility-beta-channel.php' ) ) {
        return new WP_Error( 'da_package_mismatch', 'The downloaded package does not match this release or lacks the version switcher. WordPress.org may still be building the ZIP; check again later.' );
    }
    foreach ( array( 'Requires at least' => 'requires', 'Requires PHP' => 'requires_php' ) as $header => $key ) {
        if ( preg_match( '/^[ \t\/*#@]*' . preg_quote( $header, '/' ) . ':\s*([^\r\n]+)/mi', $contents, $match ) ) {
            $target[ $key ] = trim( $match[1] );
        }
    }
    if ( ! dreamagility_channel_compatible( $target ) ) {
        return new WP_Error( 'da_incompatible', 'This release requires a newer WordPress or PHP version.' );
    }
    return $source;
}
add_filter( 'upgrader_source_selection', 'dreamagility_channel_validate_source', 10, 4 );

/** Installs the displayed version, including an explicitly requested downgrade to stable. */
function dreamagility_channel_install( $channel, $version, $consent = false ) {
    global $dreamagility_channel_target;
    if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'update_plugins' ) || ! dreamagility_channel_supported() ) {
        return new WP_Error( 'da_forbidden', 'Plugin switching requires an administrator on a single-site installation running WordPress 6.3 or newer.' );
    }
    if ( 'beta' === $channel && ! dreamagility_channel_is_enrolled() && ! $consent ) {
        return new WP_Error( 'da_consent', 'Explicitly opt in before installing a beta plugin.' );
    }
    $release = dreamagility_channel_release( $channel, true );
    if ( is_wp_error( $release ) ) {
        return $release;
    }
    if ( $version !== $release['version'] ) {
        return new WP_Error( 'da_release_changed', 'The available release changed. Review the current version and try again.' );
    }
    if ( ! dreamagility_channel_compatible( $release ) ) {
        return new WP_Error( 'da_incompatible', 'This release requires a newer WordPress or PHP version.' );
    }
    if ( 'beta' === $channel && version_compare( $version, dreamagility_channel_installed_version(), '<' ) ) {
        return new WP_Error( 'da_older_beta', 'The published beta is older than your installed version.' );
    }
    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/plugin.php';
    require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
    if ( ! WP_Upgrader::create_lock( 'dreamagility_channel', 300 ) ) {
        return new WP_Error( 'da_locked', 'Another plugin version switch is running. Try again later.' );
    }
    $plugin = dreamagility_channel_plugin_file();
    $offer = dreamagility_channel_update_offer( $release );
    $override = function ( $updates ) use ( $plugin, $offer ) {
        $updates = is_object( $updates ) ? clone $updates : new stdClass();
        $updates->response[ $plugin ] = $offer;
        return $updates;
    };
    $dreamagility_channel_target = $release;
    add_filter( 'site_transient_update_plugins', $override, 1000 );
    try {
        $skin = new Automatic_Upgrader_Skin();
        $upgrader = new Plugin_Upgrader( $skin );
        // Bulk upgrade preserves activation and uses core maintenance/backup handling.
        $results = $upgrader->bulk_upgrade( array( $plugin ) );
        $result = is_array( $results ) && isset( $results[ $plugin ] ) ? $results[ $plugin ] : false;
    } finally {
        remove_filter( 'site_transient_update_plugins', $override, 1000 );
        unset( $GLOBALS['dreamagility_channel_target'] );
        WP_Upgrader::release_lock( 'dreamagility_channel' );
    }
    if ( is_wp_error( $result ) ) {
        return $result;
    }
    if ( ! $result ) {
        return new WP_Error( 'da_install_failed', 'WordPress could not install the release. Check filesystem permissions and try again.' );
    }
    update_option( 'dreamagility_beta_enrolled', 'beta' === $channel ? 1 : 0, false );
    delete_site_transient( 'update_plugins' );
    return true;
}

function dreamagility_channel_handle_action() {
    if ( 'POST' !== ( isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : '' ) ||
        ! current_user_can( 'manage_options' ) || ! current_user_can( 'update_plugins' ) || ! dreamagility_channel_supported() ) {
        wp_die( 'You cannot switch plugin versions on this installation.', '', array( 'response' => 403 ) );
    }
    check_admin_referer( 'dreamagility_switch_channel' );
    $channel = isset( $_POST['channel'] ) && is_string( $_POST['channel'] ) ? sanitize_key( wp_unslash( $_POST['channel'] ) ) : '';
    if ( 'check' === $channel ) {
        delete_transient( 'dreamagility_release_beta' );
        delete_transient( 'dreamagility_release_stable' );
        delete_site_transient( 'update_plugins' );
        $result = true;
    } else {
        $version = isset( $_POST['version'] ) && is_string( $_POST['version'] ) ? sanitize_text_field( wp_unslash( $_POST['version'] ) ) : '';
        $result = dreamagility_channel_install( $channel, $version, isset( $_POST['beta_consent'] ) && '1' === $_POST['beta_consent'] );
    }
    if ( is_wp_error( $result ) ) {
        wp_die( esc_html( $result->get_error_message() ), 'Plugin version switch failed', array( 'back_link' => true ) );
    }
    wp_safe_redirect( admin_url( 'options-general.php?page=dreamagility&da_channel=' . ( 'check' === $channel ? 'checked' : 'updated' ) ) );
    exit;
}
add_action( 'admin_post_dreamagility_switch_channel', 'dreamagility_channel_handle_action' );

function dreamagility_channel_button( $channel, $label, $version = '', $consent = false ) {
    echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin:12px 0">';
    wp_nonce_field( 'dreamagility_switch_channel' );
    echo '<input type="hidden" name="action" value="dreamagility_switch_channel">';
    echo '<input type="hidden" name="channel" value="' . esc_attr( $channel ) . '">';
    echo '<input type="hidden" name="version" value="' . esc_attr( $version ) . '">';
    if ( $consent ) {
        echo '<p><label><input type="checkbox" name="beta_consent" value="1" required> I agree to install beta plugin code on this site.</label></p>';
    }
    submit_button( $label, 'secondary', 'submit', false );
    echo '</form>';
}

function dreamagility_channel_render() {
    if ( ! current_user_can( 'update_plugins' ) ) {
        return;
    }
    echo '<hr><h2>Plugin versions</h2>';
    echo '<p>Installed version: <strong>' . esc_html( dreamagility_channel_installed_version() ) . '</strong>.</p>';
    if ( ! dreamagility_channel_supported() ) {
        echo '<p>Plugin version switching is available on single-site WordPress 6.3 or newer. Multisite shares plugin files across all sites; use network-managed installations instead. Use Beta Tracking Script still controls the tracking script.</p>';
        return;
    }
    echo '<p>Install Beta Version replaces the plugin files on this site. Use Beta Tracking Script above is a separate preference and is unchanged by installing either version.</p>';
    if ( isset( $_GET['da_channel'] ) && 'updated' === $_GET['da_channel'] ) {
        echo '<div class="notice notice-success inline"><p>The plugin version has been updated. Your tracking script preference is unchanged.</p></div>';
    }
    $enrolled = dreamagility_channel_is_enrolled();
    $beta = dreamagility_channel_release( 'beta' );
    if ( is_wp_error( $beta ) ) {
        echo '<p>' . esc_html( $beta->get_error_message() ) . '</p>';
    } elseif ( ! dreamagility_channel_compatible( $beta ) ) {
        echo '<p>The available beta requires a newer WordPress or PHP version.</p>';
    } elseif ( version_compare( $beta['version'], dreamagility_channel_installed_version(), '>=' ) ) {
        dreamagility_channel_button( 'beta', 'Install Beta Version ' . $beta['version'], $beta['version'], ! $enrolled );
    } else {
        echo '<p>The published beta is older than your installed version.</p>';
    }
    if ( $enrolled || false !== strpos( dreamagility_channel_installed_version(), '-beta.' ) ) {
        echo '<p>Beta plugin updates are installed manually. Use Return to stable to reinstall the public release and leave the beta plugin channel. Settings and the tracking script preference are retained; beta-only features may become unavailable.</p>';
        $stable = dreamagility_channel_release( 'stable' );
        if ( is_wp_error( $stable ) ) {
            echo '<p>' . esc_html( $stable->get_error_message() ) . '</p>';
        } else {
            dreamagility_channel_button( 'stable', 'Return to stable ' . $stable['version'], $stable['version'] );
        }
    }
    dreamagility_channel_button( 'check', 'Check for releases' );
}
add_action( 'dreamagility_after_settings_form', 'dreamagility_channel_render' );
