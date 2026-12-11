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

/**
 * Hook class
 *
 * Saves the settings form of the "Settings" tab.
 *
 * @since 1.0.0
 */
final class SaveSalesForceConfigHook implements HookContract {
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
        add_action( 'admin_init', array( self::class, 'handle_save' ) );
    }

    /**
     * Handles the settings form submission.
     *
     * @return void
     */
    public static function handle_save(): void {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- Only detects the form; the nonce is checked below.
        $page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Only detects the form; the nonce is checked below.
        if ( ! isset( $_POST['rtsc-sf-save-keys'] ) || 'rtahina-salesforce-connector' !== $page ) {
            return;
        }

        check_admin_referer( 'rtsc_save-salesfoce-config', 'rtsc_save-salesfoce-config-nonce' );

        if ( ! current_user_can( SalesForceCallbackHook::CAPABILITY ) ) {
            wp_die( esc_html__( 'Insufficient permissions.', 'rtahina-salesforce-connector' ), '', array( 'response' => 403 ) );
        }

        $salesforce = new SalesForce();
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each field is sanitized in build_config().
        $config = self::build_config( wp_unslash( $_POST ), $salesforce->get_config() );

        if ( is_array( $config ) ) {
            AdminNoticesHook::add_errors( $config );
        } else {
            $salesforce->save_config( $config );
            AdminNoticesHook::add_success();
        }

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

    /**
     * Validates the submitted settings.
     *
     * An empty client secret keeps the saved one, so the secret never has to
     * be printed back in the form.
     *
     * @param array<string, mixed> $input   Unslashed form data.
     * @param SalesForceConfig     $current Settings saved so far.
     * @return SalesForceConfig|array<string, string> The new settings, or error messages by field.
     */
    public static function build_config( array $input, SalesForceConfig $current ): SalesForceConfig|array {
        $text = static fn( string $key ): string => isset( $input[ $key ] ) && is_string( $input[ $key ] ) ? trim( sanitize_text_field( $input[ $key ] ) ) : '';

        $errors        = array();
        $client_id     = $text( 'rtsc-sf-client-id' );
        $client_secret = $text( 'rtsc-sf-client-secret' );
        $login_url     = $text( 'rtsc-sf-login-url' );
        $field         = $text( 'rtsc-sf-contact-form-field' );

        if ( '' === $client_id ) {
            $errors['rtsc-sf-client-id'] = __( 'Client ID field is required.', 'rtahina-salesforce-connector' );
        }

        if ( '' === $client_secret ) {
            $client_secret = $current->client_secret;
        }

        if ( '' === $client_secret ) {
            $errors['rtsc-sf-client-secret'] = __( 'Client Secret field is required.', 'rtahina-salesforce-connector' );
        }

        $normalized_login_url = SalesForceConfig::normalize_login_url( '' === $login_url ? SalesForceConfig::DEFAULT_LOGIN_URL : $login_url );

        if ( false === $normalized_login_url ) {
            $errors['rtsc-sf-login-url'] = __( 'The login URL must be an HTTPS SalesForce address, such as https://login.salesforce.com, https://test.salesforce.com or https://yourdomain.my.salesforce.com.', 'rtahina-salesforce-connector' );
        }

        if ( '' === $field ) {
            $field = SalesForceConfig::DEFAULT_CONTACT_FORM_FIELD;
        }

        if ( ! SalesForceConfig::is_valid_field_name( $field ) ) {
            $errors['rtsc-sf-contact-form-field'] = __( 'The contact form field must be the API name of a custom field, ending with __c, such as Website_Contact_Form__c.', 'rtahina-salesforce-connector' );
        }

        if ( ! empty( $errors ) || false === $normalized_login_url ) {
            return $errors;
        }

        return new SalesForceConfig( $client_id, $client_secret, $normalized_login_url, $field );
    }
}
