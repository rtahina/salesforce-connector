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
     * Search contacts/leads by email.
     *
     * @return array|WP_Error
     */
    public static function update_sf_contact(): array|\WP_Error {
        $email = wp_unslash( $_POST['email'] ) ?? '';

        $user_ids = SalesForceApi::find_user_by_email( $email );

        if ( $user_ids instanceof \WP_Error ) {
            wp_send_json( $user_ids, 500 );
        }

        $user_id         = $user_ids[0]->Id;
        $update_response = SalesForceApi::update_contact_by_id( $user_id );

        wp_send_json( $update_response, 201 );

        die();
    }
}
