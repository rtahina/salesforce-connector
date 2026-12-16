<?php
/**
 * Uninstall: deletes everything the plugin stored in the database.
 *
 * Runs only when the plugin is deleted from the Plugins screen, without the
 * plugin itself being loaded: option and transient names are written out here.
 *
 * Content made with the plugin's blocks belongs to the site and is kept.
 *
 * @package RTahina_SalesForce_Connector
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

( static function () {
    global $wpdb;

    // Options: SalesForce token, settings, and settings saved by versions up to 0.2.0.
    $options = array(
        '_rtsc_salesforce_token',
        '_rtsc_salesforce_settings',
        '_rtsc_salesforce_config',
    );

    // Transient prefixes, each followed by a user ID: admin notices and unfinished OAuth logins.
    $transient_prefixes = array(
        'rtsc_sf_admin_errors_',
        'rtsc_sf_admin_success_',
        'rtsc_sf_login_',
    );

    $cleanup = static function () use ( $wpdb, $options, $transient_prefixes ) {
        foreach ( $options as $option ) {
            delete_option( $option );
        }

        foreach ( $transient_prefixes as $prefix ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Transients are keyed by user ID: their names can only be found in the options table.
            $names = $wpdb->get_col(
                $wpdb->prepare(
                    "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
                    $wpdb->esc_like( '_transient_' . $prefix ) . '%'
                )
            );

            foreach ( $names as $name ) {
                delete_transient( substr( $name, strlen( '_transient_' ) ) );
            }
        }
    };

    if ( is_multisite() ) {
        $site_ids = get_sites(
            array(
                'fields' => 'ids',
                'number' => 0,
            )
        );

        foreach ( $site_ids as $site_id ) {
            switch_to_blog( (int) $site_id );
            $cleanup();
            restore_current_blog();
        }
    } else {
        $cleanup();
    }
} )();
