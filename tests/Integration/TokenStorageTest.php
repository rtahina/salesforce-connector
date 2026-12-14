<?php
/**
 * Token storage feature tests.
 *
 * @package RTahina_SalesForce_Connector
 */

namespace RTahina\SalesforceConnector\Tests\Integration;

use RTahina\SalesforceConnector\DTOs\SalesForceToken;
use RTahina\SalesforceConnector\Services\SalesForce;

/**
 * How the token is stored and read back.
 *
 * @covers \RTahina\SalesforceConnector\Services\SalesForce
 */
final class TokenStorageTest extends \WP_UnitTestCase {

    use ConnectsToSalesForce;

    /**
     * Set up.
     */
    public function set_up(): void {
        parent::set_up();
        $this->set_up_salesforce();
    }

    /**
     * Tear down.
     */
    public function tear_down(): void {
        $this->tear_down_salesforce();
        parent::tear_down();
    }

    /**
     * Tokens are stored as plain arrays (no serialized PHP object) and are not autoloaded.
     */
    public function test_token_is_stored_as_a_non_autoloaded_array(): void {
        global $wpdb;

        $this->connect();

        $this->assertIsArray( get_option( '_rtsc_salesforce_token' ) );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Checking the stored autoload flag requires reading the options table.
        $autoload = $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", '_rtsc_salesforce_token' ) );
        $this->assertContains( $autoload, array( 'off', 'no' ) );
    }

    /**
     * Saved tokens are read back unchanged.
     */
    public function test_get_token_reads_the_saved_token(): void {
        $this->connect( array( 'scope' => 'api refresh_token' ) );

        $token = SalesForce::get_token();

        $this->assertInstanceOf( SalesForceToken::class, $token );
        $this->assertSame( 'stored-access-token', $token->access_token );
        $this->assertSame( 'api refresh_token', $token->scope );
    }

    /**
     * Tokens saved as objects by earlier plugin versions are still read.
     */
    public function test_get_token_reads_tokens_saved_by_earlier_versions(): void {
        update_option( '_rtsc_salesforce_token', new SalesForceToken( 'legacy-access', 'legacy-refresh', '', '', 'https://acme.my.salesforce.com' ) );

        $this->assertSame( 'legacy-access', SalesForce::get_token()->access_token );
    }

    /**
     * Not connected in all these cases.
     *
     * @dataProvider not_connected_values
     *
     * @param mixed $stored Stored option value, null to delete it.
     */
    public function test_get_token_returns_false_when_not_connected( mixed $stored ): void {
        if ( null === $stored ) {
            delete_option( '_rtsc_salesforce_token' );
        } else {
            update_option( '_rtsc_salesforce_token', $stored );
        }

        $this->assertFalse( SalesForce::get_token() );
        $this->assertFalse( ( new SalesForce() )->get_token_info() );
    }

    /**
     * Option values meaning "not connected".
     *
     * @return array<string, array{mixed}>
     */
    public static function not_connected_values(): array {
        return array(
            'no option'                  => array( null ),
            'revoked by earlier version' => array( new SalesForceToken( '' ) ),
            'empty array'                => array( array() ),
            'no instance url'            => array( array( 'access_token' => 'a' ) ),
            'garbage'                    => array( 'not a token' ),
        );
    }

    /**
     * Clearing the token disconnects the site.
     */
    public function test_clear_token_disconnects(): void {
        $this->connect();

        SalesForce::clear_token();

        $this->assertFalse( SalesForce::get_token() );
    }
}
