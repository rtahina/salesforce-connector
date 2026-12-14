<?php
/**
 * Hook class File
 *
 * @package RTahina_SalesForce_Connector
 */

namespace RTahina\SalesforceConnector\Hooks;

use RTahina\SalesforceConnector\Contracts\HookContract;

/**
 * Hook class
 *
 * Shows the plugin's one-time admin notices on its settings page. Any part of
 * the plugin can queue a notice for the current user before redirecting.
 *
 * @since 1.0.0
 */
final class AdminNoticesHook implements HookContract {

    /**
     * Transient prefix for queued error messages, followed by the user ID.
     */
    public const ERRORS_TRANSIENT = 'rtsc_sf_admin_errors_';

    /**
     * Transient prefix for the "settings saved" flag, followed by the user ID.
     */
    public const SUCCESS_TRANSIENT = 'rtsc_sf_admin_success_';

    /**
     * How long a queued notice waits to be shown, in seconds.
     */
    private const TTL = 45;

    // phpcs:disable Squiz.Commenting.FunctionComment.Missing
    private function __construct() {
        // phpcs:enable
    }

    /**
     * The action function.
     *
     * Fires hook
     *
     * @return void
     */
    public static function action(): void {
        add_action(
            'admin_notices',
            function () {
                $screen = get_current_screen();
                if ( ! $screen || ! str_contains( $screen->id, AdminMenuHooks::PAGE_SLUG ) ) {
                    return;
                }

                $user_id = get_current_user_id();

                $errors = get_transient( self::ERRORS_TRANSIENT . $user_id );
                if ( $errors && is_array( $errors ) ) {
                    foreach ( $errors as $error ) {
                        printf(
                            '<div class="notice notice-error is-dismissible"><p>%s</p></div>',
                            esc_html( $error )
                        );
                    }
                    delete_transient( self::ERRORS_TRANSIENT . $user_id );
                }

                $success = get_transient( self::SUCCESS_TRANSIENT . $user_id );
                if ( is_string( $success ) && '' !== $success ) {
                    printf(
                        '<div class="notice notice-success is-dismissible"><p>%s</p></div>',
                        esc_html( $success )
                    );
                    delete_transient( self::SUCCESS_TRANSIENT . $user_id );
                }
            }
        );
    }

    /**
     * Queues error messages for the current user's next visit to the settings page.
     *
     * @param array<string|int, string> $messages Plain-text messages, escaped when shown.
     * @return void
     */
    public static function add_errors( array $messages ): void {
        set_transient( self::ERRORS_TRANSIENT . get_current_user_id(), $messages, self::TTL );
    }

    /**
     * Queues a success notice for the current user's next visit to the settings page.
     *
     * @param string $message Plain-text message, escaped when shown.
     * @return void
     */
    public static function add_success( string $message ): void {
        set_transient( self::SUCCESS_TRANSIENT . get_current_user_id(), $message, self::TTL );
    }
}
