<?php
/**
 * Uninstall feature tests.
 *
 * @package RTahina_SalesForce_Connector
 */

namespace RTahina\SalesforceConnector\Tests\Integration;

/**
 * What uninstall.php deletes, and what it keeps.
 *
 * @coversNothing
 */
final class UninstallTest extends \WP_UnitTestCase {

    /**
     * Runs uninstall.php as WordPress does.
     */
    private function uninstall(): void {
        if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
            define( 'WP_UNINSTALL_PLUGIN', 'salesforce-connector/salesforce-connector.php' );
        }

        require dirname( __DIR__, 2 ) . '/uninstall.php';
    }

    /**
     * The token, the settings and the legacy settings are deleted.
     */
    public function test_deletes_the_plugin_options(): void {
        update_option( '_rtsc_salesforce_token', array( 'access_token' => 'a' ), false );
        update_option( '_rtsc_salesforce_settings', array( 'client_id' => 'id' ), false );
        update_option( '_rtsc_salesforce_config', 'legacy', false );

        $this->uninstall();

        $this->assertFalse( get_option( '_rtsc_salesforce_token' ) );
        $this->assertFalse( get_option( '_rtsc_salesforce_settings' ) );
        $this->assertFalse( get_option( '_rtsc_salesforce_config' ) );
    }

    /**
     * Per-user transients are deleted for every user, other transients are kept.
     */
    public function test_deletes_the_plugin_transients_only(): void {
        set_transient( 'rtsc_sf_admin_errors_1', array( 'error' ), 45 );
        set_transient( 'rtsc_sf_admin_success_2', 'ok', 45 );
        set_transient( 'rtsc_sf_login_3', array( 'state' => 's' ), 600 );
        set_transient( 'rtscother', 'kept', 600 );

        $this->uninstall();

        $this->assertFalse( get_transient( 'rtsc_sf_admin_errors_1' ) );
        $this->assertFalse( get_transient( 'rtsc_sf_admin_success_2' ) );
        $this->assertFalse( get_transient( 'rtsc_sf_login_3' ) );
        $this->assertSame( 'kept', get_transient( 'rtscother' ) );
    }
}
