<?php
/**
 * Hook class File
 *
 * @package RTahina_SalesForce_Connector
 */

namespace RTahina\SalesforceConnector\Hooks;

use RTahina\SalesforceConnector\Contracts\HookContract;
use RTahina\SalesforceConnector\Services\SalesForceApi;

/**
 * Hook class
 *
 * @since 1.0.0
 */
final class AjaxHook implements HookContract {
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
        add_action( 'wp_ajax_update_sf_contact', array( self::class, 'update_sf_contact' ) );
        add_action( 'wp_ajax_nopriv_update_sf_contact', array( self::class, 'update_sf_contact' ) );
    }

    /**
     * Finds the Contact/Lead matching the submitted email and updates it.
     *
     * @return void
     */
    public static function update_sf_contact(): void {
        check_ajax_referer( 'rtsc-nonce', 'nonce' );

        $email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';

        if ( ! is_email( $email ) ) {
            wp_send_json_error(
                array( 'message' => __( 'Please enter a valid email address.', 'rtahina-salesforce-connector' ) ),
                422
            );
        }

        $records = SalesForceApi::find_user_by_email( $email );

        if ( is_wp_error( $records ) ) {
            self::send_error();
        }

        // Same reply whether or not the email is in SalesForce, so the form cannot be used
        // to find out which email addresses are in the CRM.
        if ( empty( $records ) ) {
            self::send_success();
        }

        $result = SalesForceApi::update_contact_by_id( $records[0]['id'], $records[0]['type'] );

        if ( is_wp_error( $result ) ) {
            self::send_error();
        }

        self::send_success();
    }

    /**
     * Sends the success reply, also used when no record matches.
     *
     * @return never
     */
    private static function send_success(): never {
        wp_send_json_success(
            array( 'message' => __( 'Your details have been saved.', 'rtahina-salesforce-connector' ) )
        );
    }

    /**
     * Sends a generic error to the visitor.
     *
     * The SalesForce error itself is written to the debug log by SalesForceHttp
     * and is never sent to the browser.
     *
     * @return never
     */
    private static function send_error(): never {
        wp_send_json_error(
            array( 'message' => __( 'We could not save your details. Please try again later.', 'rtahina-salesforce-connector' ) ),
            502
        );
    }
}
