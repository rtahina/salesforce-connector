<?php
/**
 * Hook class File
 *
 * @package RTahina_SalesForce_Connector
 */

namespace RTahina\SalesforceConnector\Hooks;

use RTahina\SalesforceConnector\Contracts\HookContract;
use RTahina\SalesforceConnector\Services\SalesForce;
use RTahina\SalesforceConnector\Services\SalesForceLoginSession;
use WP_Error;

/**
 * Hook class
 *
 * OAuth callback: SalesForce sends the admin back to /rtsc-salesforce-callback/
 * with an authorization code, which is exchanged for a token.
 *
 * @since 1.0.0
 */
final class SalesForceCallbackHook implements HookContract {

    /**
     * Capability needed to connect the site to SalesForce.
     */
    public const CAPABILITY = 'manage_options';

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
            'init',
            function () {
                add_rewrite_rule(
                    '^rtsc-salesforce-callback/?$',
                    'index.php?rtsc_salesforce_callback=1',
                    'top'
                );
            }
        );

        add_filter(
            'query_vars',
            function ( $vars ) {
                $vars[] = 'rtsc_salesforce_callback';
                return $vars;
            }
        );

        add_action( 'template_redirect', array( self::class, 'handle_callback' ) );
    }

    /**
     * Handles a request to the callback URL, then redirects to the settings page.
     *
     * @return void
     */
    public static function handle_callback(): void {
        if ( ! get_query_var( 'rtsc_salesforce_callback' ) ) {
            return;
        }

        // The admin's session may have expired while on SalesForce: log in, then come back here.
        if ( ! is_user_logged_in() ) {
            auth_redirect();
        }

        if ( ! current_user_can( self::CAPABILITY ) ) {
            wp_die(
                esc_html__( 'Sorry, you are not allowed to connect this website to SalesForce.', 'rtahina-salesforce-connector' ),
                '',
                array( 'response' => 403 )
            );
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The OAuth state, checked in process_callback(), protects this request.
        $result = self::process_callback( wp_unslash( $_GET ) );

        if ( is_wp_error( $result ) ) {
            AdminNoticesHook::add_errors( array( $result->get_error_message() ) );
        }

        nocache_headers();
        wp_safe_redirect(
            add_query_arg(
                array(
                    'page' => 'rtahina-salesforce-connector',
                    'tab'  => 'connect',
                ),
                admin_url( 'admin.php' )
            )
        );
        exit;
    }

    /**
     * Validates the callback parameters and exchanges the code for a token.
     *
     * The state is checked before anything else, so a forged link can neither
     * connect the site to another SalesForce org nor show a message to the admin.
     *
     * @param array<string, mixed> $params Unslashed query parameters sent by SalesForce.
     * @return true|WP_Error
     */
    public static function process_callback( array $params ): true|WP_Error {
        if ( ! current_user_can( self::CAPABILITY ) ) {
            return new WP_Error(
                'rtsc_sf_forbidden',
                __( 'Sorry, you are not allowed to connect this website to SalesForce.', 'rtahina-salesforce-connector' ),
                array( 'status' => 403 )
            );
        }

        $state         = isset( $params['state'] ) && is_string( $params['state'] ) ? sanitize_text_field( $params['state'] ) : '';
        $code_verifier = SalesForceLoginSession::consume( get_current_user_id(), $state );

        if ( is_wp_error( $code_verifier ) ) {
            return $code_verifier;
        }

        // The admin refused access, or SalesForce rejected the request.
        if ( isset( $params['error'] ) ) {
            $error_code = is_string( $params['error'] ) ? sanitize_key( $params['error'] ) : '';
            return new WP_Error(
                'rtsc_sf_login_refused',
                sprintf(
                    /* translators: %s: OAuth error code sent by SalesForce, such as access_denied. */
                    __( 'SalesForce did not authorize the connection (%s).', 'rtahina-salesforce-connector' ),
                    $error_code
                ),
                array( 'status' => 403 )
            );
        }

        $code = isset( $params['code'] ) && is_string( $params['code'] ) ? sanitize_text_field( $params['code'] ) : '';

        if ( '' === $code ) {
            return new WP_Error(
                'rtsc_sf_missing_code',
                __( 'SalesForce did not send an authorization code. Please log in again.', 'rtahina-salesforce-connector' ),
                array( 'status' => 400 )
            );
        }

        $token = SalesForce::request_token( $code, $code_verifier );

        return is_wp_error( $token ) ? $token : true;
    }
}
