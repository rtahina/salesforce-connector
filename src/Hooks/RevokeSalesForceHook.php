<?php
/**
 * Hook class File
 *
 * @package RTahina_SalesForce_Connector
 */

namespace RTahina\SalesforceConnector\Hooks;

use RTahina\SalesforceConnector\Contracts\HookContract;
use RTahina\SalesforceConnector\Services\SalesForce;
use WP_Error;

/**
 * Hook class
 *
 * Handles the "Revoke connection" form: revokes the token on SalesForce and
 * disconnects the website.
 *
 * @since 1.0.0
 */
final class RevokeSalesForceHook implements HookContract {

    /**
     * The admin-post.php action, also used as nonce action.
     */
    public const ACTION = 'rtsc_salesforce_revoke';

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
        add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle_revoke' ) );
    }

    /**
     * Handles the form submission, then redirects to the settings page.
     *
     * @return void
     */
    public static function handle_revoke(): void {
        check_admin_referer( self::ACTION );

        $result = self::process_revoke();

        if ( is_wp_error( $result ) ) {
            if ( 'rtsc_sf_forbidden' === $result->get_error_code() ) {
                wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 403 ) );
            }

            AdminNoticesHook::add_errors( array( $result->get_error_message() ) );
        } else {
            AdminNoticesHook::add_success( __( 'The website is disconnected from SalesForce.', 'rtahina-salesforce-connector' ) );
        }

        wp_safe_redirect( AdminMenuHooks::url( 'connect' ) );
        exit;
    }

    /**
     * Revokes the connection when the current user is allowed to.
     *
     * @return true|WP_Error
     */
    public static function process_revoke(): true|WP_Error {
        if ( ! current_user_can( SalesForceCallbackHook::CAPABILITY ) ) {
            return new WP_Error(
                'rtsc_sf_forbidden',
                __( 'Sorry, you are not allowed to disconnect this website from SalesForce.', 'rtahina-salesforce-connector' ),
                array( 'status' => 403 )
            );
        }

        if ( ! SalesForce::revoke() ) {
            return new WP_Error(
                'rtsc_sf_revoke_failed',
                __( 'SalesForce could not revoke the connection. The website is still connected; please try again later.', 'rtahina-salesforce-connector' ),
                array( 'status' => 502 )
            );
        }

        return true;
    }
}
