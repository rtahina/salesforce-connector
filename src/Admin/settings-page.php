<?php
/**
 * The admin page file
 *
 * @package RTahina_SalesForce_Connector
 */

namespace RTahina\SalesforceConnector;

use RTahina\SalesforceConnector\Hooks\SalesForceLoginHook;
use RTahina\SalesforceConnector\Services\SalesForce;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
$rtsc_code       = '';
$rtsc_state      = '';
$rtsc_salesforce = new SalesForce();
$rtsc_config     = $rtsc_salesforce->get_config();
$rtsc_token_info = $rtsc_salesforce->get_token_info();

$rtsc_tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'connect';

// Revoke a tocken.
if ( isset( $_POST['revoke'] ) ) {
    if ( ! wp_verify_nonce( $_POST['rtsc_revoke-salesforce-token-nonce'], 'rtsc_revoke-salesforce-token' ) ) {
        die( __( 'Security check', 'rtahina-salesforce-connector' ) );
    }

    $revoke = $rtsc_salesforce->revoke();

    if ( false === $revoke ) {
        die( __( 'There was an issue. The token was not revoked.', 'rtahina-salesforce-connector' ) );
    }
}
?>

<div class="wrap">
    <h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
    
    <nav class="nav-tab-wrapper">  
        <a 
            href="<?php echo esc_url( RTSC_SALESFORCE_ADMIN_PAGE ); ?>&tab=connect" 
            class="nav-tab 
            <?php
            if ( 'connect' === $rtsc_tab ) :
                ?>
                nav-tab-active<?php endif; ?>"
        >
            <?php _e( 'Connect', 'rtahina-salesforce-connector' ); ?>
        </a>  
        <a 
            href="<?php echo esc_url( RTSC_SALESFORCE_ADMIN_PAGE ); ?>&tab=keys" 
            class="nav-tab 
            <?php
            if ( 'keys' === $rtsc_tab ) :
                ?>
                nav-tab-active<?php endif; ?>">
            <?php esc_html_e( 'Settings', 'rtahina-salesforce-connector' ); ?>
        </a>  
    </nav> 
    
    <div class="rtsc_tab-content">
        <?php if ( 'connect' === $rtsc_tab ) { ?>
            <?php if ( ! $rtsc_config->has_credentials() ) : ?>
                <p>
                    <?php esc_html_e( 'The SalesForce configuration is missing. Fill in the required fields in the', 'rtahina-salesforce-connector' ); ?>
                    <a href="<?php echo esc_url( add_query_arg( 'tab', 'keys', RTSC_SALESFORCE_ADMIN_PAGE ) ); ?>"><?php esc_html_e( 'Settings', 'rtahina-salesforce-connector' ); ?></a>
                    <?php esc_html_e( 'tab.', 'rtahina-salesforce-connector' ); ?>
                </p>
            <?php endif; ?>    
            <?php if ( false === $rtsc_token_info || '' === $rtsc_token_info->refresh_token ) : ?>
                <p><?php _e( 'Connect to SalesForce to be able to use the plugin', 'rtahina-salesforce-connector' ); ?></p>
                <p>
                    <a href="<?php echo esc_url( SalesForceLoginHook::url() ); ?>"><?php esc_html_e( 'Login to SalesForce', 'rtahina-salesforce-connector' ); ?></a>
                </p>
            <?php else : ?>
                <?php
                $rtsc_token_created_at = (int) $rtsc_token_info->issued_at;
                $rtsc_created_at       = ( new \DateTime() )
                    ->setTimestamp( (int) ( $rtsc_token_created_at / 1000 ) )
                    ->format( 'Y-m-d H:i:s' );
                ?>
                <p><?php _e( 'Currently connected on: ', 'rtahina-salesforce-connector' ); ?> 
                    <pre><?php _e( 'Instance URL: ', 'rtahina-salesforce-connector' ); ?><?php echo esc_html( $rtsc_token_info->instance_url ); ?></pre>
                    <pre><?php _e( 'Issued at: ', 'rtahina-salesforce-connector' ); ?><?php echo esc_html( $rtsc_created_at ); ?></pre>
                    <pre><?php _e( 'Token: ', 'rtahina-salesforce-connector' ); ?> <?php echo esc_html( $rtsc_token_info->access_token ); ?></pre>
                </p>
                <p>
                    <form action="" method="post">
                        <?php wp_nonce_field( 'rtsc_revoke-salesforce-token', 'rtsc_revoke-salesforce-token-nonce' ); ?>
                        <input type="submit" name="revoke" class="button button-primary" value="Revoke connection" />
                    </form>
                </p>
            <?php endif; ?>
        <?php } elseif ( 'keys' === $rtsc_tab ) { ?>
            <p><?php esc_html_e( 'Enter the Consumer Key (Client ID) and Consumer Secret of your SalesForce connected app.', 'rtahina-salesforce-connector' ); ?></p>
            <form action="<?php echo esc_url( admin_url( RTSC_SALESFORCE_ADMIN_PAGE ) ); ?>&tab=keys" method="POST">
                <?php wp_nonce_field( 'rtsc_save-salesfoce-config', 'rtsc_save-salesfoce-config-nonce' ); ?>
                <div class="row">
                    <label for="rtsc-sf-client-id">
                        <?php _e( 'SalesForce Client ID', 'rtahina-salesforce-connector' ); ?>
                        <textarea id="rtsc-sf-client-id" name="rtsc-sf-client-id"><?php echo esc_html( $rtsc_config->client_id ); ?></textarea>
                    </label>
                </div>
                <div class="row">
                    <label for="rtsc-sf-client-secret">
                        <?php esc_html_e( 'SalesForce Client Secret', 'rtahina-salesforce-connector' ); ?>
                        <input type="password" id="rtsc-sf-client-secret" name="rtsc-sf-client-secret" class="regular-text" autocomplete="new-password" value=""
                            <?php if ( '' !== $rtsc_config->client_secret ) : ?>
                                placeholder="<?php esc_attr_e( 'Saved. Leave empty to keep it.', 'rtahina-salesforce-connector' ); ?>"
                            <?php endif; ?>
                        />
                    </label>
                </div>
                <div class="row">
                    <label for="rtsc-sf-login-url">
                        <?php esc_html_e( 'SalesForce Login URL', 'rtahina-salesforce-connector' ); ?>
                        <input type="url" id="rtsc-sf-login-url" name="rtsc-sf-login-url" class="regular-text" value="<?php echo esc_attr( $rtsc_config->login_url ); ?>" />
                    </label>
                    <p class="description"><?php esc_html_e( 'https://login.salesforce.com for production, https://test.salesforce.com for a sandbox, or your My Domain URL.', 'rtahina-salesforce-connector' ); ?></p>
                </div>
                <div class="row">
                    <label for="rtsc-sf-contact-form-field">
                        <?php esc_html_e( 'Contact form field', 'rtahina-salesforce-connector' ); ?>
                        <input type="text" id="rtsc-sf-contact-form-field" name="rtsc-sf-contact-form-field" class="regular-text" value="<?php echo esc_attr( $rtsc_config->contact_form_field ); ?>" />
                    </label>
                    <p class="description"><?php esc_html_e( 'API name of a Date/Time custom field, set to the submission date when a visitor sends the contact form. Create it with the same API name on both Contact and Lead.', 'rtahina-salesforce-connector' ); ?></p>
                </div>
                <input type="submit" name="rtsc-sf-save-keys" class="button button-primary" value="<?php esc_attr_e( 'Save Configuration', 'rtahina-salesforce-connector' ); ?>">
            </form>
        <?php } ?>
    </div>
</div>
