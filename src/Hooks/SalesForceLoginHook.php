<?php
/**
 * Hook class File
 *
 * @package RTahina_SalesForce_Connector
 */

namespace RTahina\SalesforceConnector\Hooks;

use RTahina\SalesforceConnector\Contracts\HookContract;
use RTahina\SalesforceConnector\DTOs\SalesForceConfig;
use RTahina\SalesforceConnector\Services\SalesForce;
use RTahina\SalesforceConnector\Services\SalesForceLoginSession;
use WP_Error;

/**
 * Hook class
 *
 * Starts the OAuth login: creates a login attempt (state and PKCE verifier)
 * and sends the admin to SalesForce.
 *
 * @since 1.0.0
 */
final class SalesForceLoginHook implements HookContract {

    /**
     * The admin-post.php action, also used as nonce action.
     */
    public const ACTION = 'rtsc_salesforce_login';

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
        add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle_login' ) );
    }

    /**
     * URL of the "Login to SalesForce" link, with its nonce. Not escaped: use esc_url() to print it.
     *
     * @return string
     */
    public static function url(): string {
        return add_query_arg(
            array(
                'action'   => self::ACTION,
                '_wpnonce' => wp_create_nonce( self::ACTION ),
            ),
            admin_url( 'admin-post.php' )
        );
    }

    /**
     * Handles the "Login to SalesForce" link.
     *
     * @return void
     */
    public static function handle_login(): void {
        check_admin_referer( self::ACTION );

        $url = self::prepare_login();

        if ( is_wp_error( $url ) ) {
            if ( 'rtsc_sf_forbidden' === $url->get_error_code() ) {
                wp_die( esc_html( $url->get_error_message() ), '', array( 'response' => 403 ) );
            }

            AdminNoticesHook::add_errors( array( $url->get_error_message() ) );
            wp_safe_redirect(
                add_query_arg(
                    array(
                        'page' => 'rtahina-salesforce-connector',
                        'tab'  => 'keys',
                    ),
                    admin_url( 'admin.php' )
                )
            );
            exit;
        }

        // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Fixed SalesForce login host, not user input.
        wp_redirect( $url );
        exit;
    }

    /**
     * Starts a login attempt for the current user and builds the SalesForce login URL.
     *
     * @return string|WP_Error
     */
    public static function prepare_login(): string|WP_Error {
        if ( ! current_user_can( SalesForceCallbackHook::CAPABILITY ) ) {
            return new WP_Error(
                'rtsc_sf_forbidden',
                __( 'Sorry, you are not allowed to connect this website to SalesForce.', 'rtahina-salesforce-connector' ),
                array( 'status' => 403 )
            );
        }

        $salesforce = new SalesForce();
        $config     = $salesforce->get_config();

        if ( ! $config instanceof SalesForceConfig || '' === $config->client_id || '' === $config->client_secret ) {
            return new WP_Error(
                'rtsc_sf_missing_config',
                __( 'The SalesForce client ID and secret are not set.', 'rtahina-salesforce-connector' ),
                array( 'status' => 503 )
            );
        }

        $session = SalesForceLoginSession::start( get_current_user_id() );

        return $salesforce->login_url( $session['state'], $session['code_challenge'] );
    }
}
