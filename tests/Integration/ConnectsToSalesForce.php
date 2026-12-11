<?php
/**
 * Integration test helper: plugin config and stored token.
 *
 * @package RTahina_SalesForce_Connector
 */

namespace RTahina\SalesforceConnector\Tests\Integration;

use RTahina\SalesforceConnector\DTOs\SalesForceConfig;
use RTahina\SalesforceConnector\DTOs\SalesForceToken;
use RTahina\SalesforceConnector\Services\SalesForce;
use RTahina\SalesforceConnector\Tests\Support\FakesSalesForceHttp;

/**
 * Shared set-up for integration tests: real options in the test database, faked HTTP.
 *
 * Used by test classes extending WP_UnitTestCase or WP_Ajax_UnitTestCase, which call
 * set_up_salesforce() and tear_down_salesforce().
 */
trait ConnectsToSalesForce {

    use FakesSalesForceHttp;

    /**
     * Saves a client ID and secret.
     *
     * @return void
     */
    protected function set_up_salesforce(): void {
        update_option( '_rtsc_salesforce_config', new SalesForceConfig( 'client-id', 'client-secret', 'challenge', 'verifier' ) );
    }

    /**
     * Restores the HTTP handler. Options are rolled back by the WP test suite.
     *
     * @return void
     */
    protected function tear_down_salesforce(): void {
        $this->restore_http();
    }

    /**
     * Stores a connected token.
     *
     * @param array<string, string> $overrides Token fields to replace.
     * @return void
     */
    protected function connect( array $overrides = array() ): void {
        SalesForce::save_token(
            SalesForceToken::from_array(
                $overrides + array(
                    'access_token'  => 'stored-access-token',
                    'refresh_token' => 'stored-refresh-token',
                    'instance_url'  => 'https://acme.my.salesforce.com',
                )
            )
        );
    }
}
