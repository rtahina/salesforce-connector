<?php
/**
 * The admin page file
 *
 * Display only: the forms are handled by admin-post.php actions
 * (SaveSalesForceConfigHook, SalesForceLoginHook, RevokeSalesForceHook).
 *
 * @package RTahina_SalesForce_Connector
 */

namespace RTahina\SalesforceConnector;

use RTahina\SalesforceConnector\Hooks\AdminMenuHooks;
use RTahina\SalesforceConnector\Hooks\RevokeSalesForceHook;
use RTahina\SalesforceConnector\Hooks\SalesForceLoginHook;
use RTahina\SalesforceConnector\Hooks\SaveSalesForceConfigHook;
use RTahina\SalesforceConnector\Services\SalesForce;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$rtsc_salesforce = new SalesForce();
$rtsc_config     = $rtsc_salesforce->get_config();
$rtsc_token      = SalesForce::get_token();
$rtsc_connected  = false !== $rtsc_token && '' !== $rtsc_token->refresh_token;

// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only selects the tab to display.
$rtsc_tab = isset( $_GET['tab'] ) && 'keys' === sanitize_key( wp_unslash( $_GET['tab'] ) ) ? 'keys' : 'connect';
?>

<div class="wrap">
    <h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

    <nav class="nav-tab-wrapper">
        <a href="<?php echo esc_url( AdminMenuHooks::url( 'connect' ) ); ?>" class="nav-tab<?php echo 'connect' === $rtsc_tab ? ' nav-tab-active' : ''; ?>">
            <?php esc_html_e( 'Connect', 'rtahina-salesforce-connector' ); ?>
        </a>
        <a href="<?php echo esc_url( AdminMenuHooks::url( 'keys' ) ); ?>" class="nav-tab<?php echo 'keys' === $rtsc_tab ? ' nav-tab-active' : ''; ?>">
            <?php esc_html_e( 'Settings', 'rtahina-salesforce-connector' ); ?>
        </a>
    </nav>

    <div class="rtsc_tab-content">
        <?php if ( 'connect' === $rtsc_tab ) : ?>

            <?php if ( ! $rtsc_config->has_credentials() ) : ?>
                <p>
                    <?php esc_html_e( 'The SalesForce configuration is missing. Fill in the required fields in the', 'rtahina-salesforce-connector' ); ?>
                    <a href="<?php echo esc_url( AdminMenuHooks::url( 'keys' ) ); ?>"><?php esc_html_e( 'Settings', 'rtahina-salesforce-connector' ); ?></a>
                    <?php esc_html_e( 'tab.', 'rtahina-salesforce-connector' ); ?>
                </p>
            <?php endif; ?>

            <?php if ( ! $rtsc_connected ) : ?>
                <p><?php esc_html_e( 'Connect to SalesForce to be able to use the plugin.', 'rtahina-salesforce-connector' ); ?></p>
                <p>
                    <a class="button button-primary" href="<?php echo esc_url( SalesForceLoginHook::url() ); ?>"><?php esc_html_e( 'Login to SalesForce', 'rtahina-salesforce-connector' ); ?></a>
                </p>
            <?php else : ?>
                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row"><?php esc_html_e( 'Instance URL', 'rtahina-salesforce-connector' ); ?></th>
                        <td><code><?php echo esc_html( $rtsc_token->instance_url ); ?></code></td>
                    </tr>
                    <?php if ( '' !== $rtsc_token->issued_at ) : ?>
                        <tr>
                            <th scope="row"><?php esc_html_e( 'Token issued at', 'rtahina-salesforce-connector' ); ?></th>
                            <td>
                                <?php
                                // SalesForce sends issued_at in milliseconds.
                                echo esc_html( (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), intdiv( (int) $rtsc_token->issued_at, 1000 ) ) );
                                ?>
                            </td>
                        </tr>
                    <?php endif; ?>
                </table>
                <form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
                    <input type="hidden" name="action" value="<?php echo esc_attr( RevokeSalesForceHook::ACTION ); ?>" />
                    <?php wp_nonce_field( RevokeSalesForceHook::ACTION ); ?>
                    <?php submit_button( __( 'Revoke connection', 'rtahina-salesforce-connector' ), 'secondary', 'submit', false ); ?>
                </form>
            <?php endif; ?>

        <?php else : ?>

            <p><?php esc_html_e( 'Enter the Consumer Key (Client ID) and Consumer Secret of your SalesForce connected app.', 'rtahina-salesforce-connector' ); ?></p>
            <form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
                <input type="hidden" name="action" value="<?php echo esc_attr( SaveSalesForceConfigHook::ACTION ); ?>" />
                <?php wp_nonce_field( SaveSalesForceConfigHook::ACTION ); ?>
                <div class="row">
                    <label for="rtsc-sf-client-id">
                        <?php esc_html_e( 'SalesForce Client ID', 'rtahina-salesforce-connector' ); ?>
                        <input type="text" id="rtsc-sf-client-id" name="rtsc-sf-client-id" class="regular-text" autocomplete="off" value="<?php echo esc_attr( $rtsc_config->client_id ); ?>" />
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
                <?php submit_button( __( 'Save Configuration', 'rtahina-salesforce-connector' ) ); ?>
            </form>

        <?php endif; ?>
    </div>
</div>
