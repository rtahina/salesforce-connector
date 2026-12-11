<?php
/**
 * Settings storage feature tests.
 *
 * @package RTahina_SalesForce_Connector
 */

namespace RTahina\SalesforceConnector\Tests\Integration;

use RTahina\SalesforceConnector\DTOs\SalesForceConfig;
use RTahina\SalesforceConnector\Hooks\SalesForceLoginHook;
use RTahina\SalesforceConnector\Hooks\SaveSalesForceConfigHook;
use RTahina\SalesforceConnector\Services\SalesForce;

/**
 * How the settings are stored, migrated from earlier versions, validated and used.
 *
 * @covers \RTahina\SalesforceConnector\Services\SalesForce
 * @covers \RTahina\SalesforceConnector\Hooks\SaveSalesForceConfigHook
 */
final class ConfigStorageTest extends \WP_UnitTestCase {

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
     * Reads the autoload flag of an option.
     *
     * @param string $name Option name.
     * @return string|null
     */
    private static function autoload_of( string $name ): ?string {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Checking the stored autoload flag requires reading the options table.
        return $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", $name ) );
    }

    /**
     * Writes a raw option value, as an earlier plugin version left it in the database.
     *
     * @param string $raw Serialized value.
     * @return void
     */
    private static function store_legacy_config( string $raw ): void {
        global $wpdb;

        delete_option( SalesForce::RTSC_CONFIG_OPTION );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- update_option() would serialize the string again.
        $wpdb->insert(
            $wpdb->options,
            array(
                'option_name'  => SalesForce::RTSC_LEGACY_CONFIG_OPTION,
                'option_value' => $raw,
                'autoload'     => 'yes',
            )
        );
        wp_cache_delete( 'alloptions', 'options' );
        wp_cache_delete( 'notoptions', 'options' );
    }

    /**
     * Serialized SalesForceConfig object as saved by version 0.2.0.
     *
     * @return string
     */
    private static function legacy_object(): string {
        $class = 'RTahina\\SalesforceConnector\\DTOs\\SalesForceConfig';

        return 'O:' . strlen( $class ) . ':"' . $class . '":4:{s:9:"client_id";s:9:"legacy-id";s:13:"client_secret";s:13:"legacy-secret";s:14:"code_challenge";s:9:"challenge";s:13:"code_verifier";s:8:"verifier";}';
    }

    /*
     * Storage.
     */

    /**
     * Settings are a plain array, not autoloaded (the client secret is only loaded when needed).
     */
    public function test_settings_are_stored_as_a_non_autoloaded_array(): void {
        $this->assertSame(
            array(
                'client_id'          => 'client-id',
                'client_secret'      => 'client-secret',
                'login_url'          => 'https://login.salesforce.com',
                'contact_form_field' => 'Website_Contact_Form__c',
            ),
            get_option( SalesForce::RTSC_CONFIG_OPTION )
        );
        $this->assertContains( self::autoload_of( SalesForce::RTSC_CONFIG_OPTION ), array( 'off', 'no' ) );
    }

    /**
     * Saving unchanged settings writes nothing.
     */
    public function test_saving_unchanged_settings_does_not_write(): void {
        $writes = 0;
        add_action(
            'pre_update_option_' . SalesForce::RTSC_CONFIG_OPTION,
            static function ( $value ) use ( &$writes ) {
                ++$writes;
                return $value;
            }
        );

        $this->assertTrue( ( new SalesForce() )->save_config( new SalesForceConfig( 'client-id', 'client-secret' ) ) );
        $this->assertSame( 0, $writes );

        ( new SalesForce() )->save_config( new SalesForceConfig( 'other-id', 'client-secret' ) );
        $this->assertSame( 1, $writes );
    }

    /**
     * Nothing saved: defaults, nothing written.
     */
    public function test_defaults_when_nothing_is_saved(): void {
        delete_option( SalesForce::RTSC_CONFIG_OPTION );

        $config = ( new SalesForce() )->get_config();

        $this->assertEquals( new SalesForceConfig(), $config );
        $this->assertFalse( get_option( SalesForce::RTSC_CONFIG_OPTION ) );
    }

    /*
     * Migration from 0.2.0.
     */

    /**
     * The serialized object saved by 0.2.0 is migrated without a fatal error, then deleted.
     */
    public function test_settings_saved_by_earlier_versions_are_migrated(): void {
        self::store_legacy_config( self::legacy_object() );

        $config = ( new SalesForce() )->get_config();

        $this->assertSame( 'legacy-id', $config->client_id );
        $this->assertSame( 'legacy-secret', $config->client_secret );
        $this->assertSame( SalesForceConfig::DEFAULT_LOGIN_URL, $config->login_url );
        $this->assertSame( SalesForceConfig::DEFAULT_CONTACT_FORM_FIELD, $config->contact_form_field );

        $this->assertSame( $config->to_array(), get_option( SalesForce::RTSC_CONFIG_OPTION ) );
        $this->assertContains( self::autoload_of( SalesForce::RTSC_CONFIG_OPTION ), array( 'off', 'no' ) );
        $this->assertNull( self::autoload_of( SalesForce::RTSC_LEGACY_CONFIG_OPTION ), 'The legacy option is deleted.' );
    }

    /**
     * A corrupt legacy value gives empty settings and is deleted.
     */
    public function test_corrupt_legacy_settings_are_dropped(): void {
        self::store_legacy_config( 'O:99:"broken' );

        $config = ( new SalesForce() )->get_config();

        $this->assertFalse( $config->has_credentials() );
        $this->assertNull( self::autoload_of( SalesForce::RTSC_LEGACY_CONFIG_OPTION ) );
    }

    /*
     * Login URL.
     */

    /**
     * A sandbox login URL is used for the login, the code exchange and the refresh.
     */
    public function test_configured_login_url_is_used_for_every_oauth_call(): void {
        ( new SalesForce() )->save_config( new SalesForceConfig( 'client-id', 'client-secret', 'https://test.salesforce.com' ) );
        wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

        $this->assertStringStartsWith( 'https://test.salesforce.com/services/oauth2/authorize?', SalesForceLoginHook::prepare_login() );

        $this->fake_responses( array( self::token_response( array( 'refresh_token' => 'r' ) ), self::token_response() ) );
        SalesForce::request_token( 'auth-code', 'verifier' );
        SalesForce::refresh_token();

        $this->assertSame( 'https://test.salesforce.com/services/oauth2/token', (string) $this->sent_requests[0]->getUri() );
        $this->assertSame( 'https://test.salesforce.com/services/oauth2/token', (string) $this->sent_requests[1]->getUri() );
    }

    /*
     * Settings form.
     */

    /**
     * A valid form gives normalized settings.
     */
    public function test_form_builds_the_settings(): void {
        $config = SaveSalesForceConfigHook::build_config(
            array(
                'rtsc-sf-client-id'          => ' new-id ',
                'rtsc-sf-client-secret'      => 'new-secret',
                'rtsc-sf-login-url'          => 'https://Acme.my.salesforce.com/',
                'rtsc-sf-contact-form-field' => 'Last_Web_Contact__c',
            ),
            new SalesForceConfig()
        );

        $this->assertEquals( new SalesForceConfig( 'new-id', 'new-secret', 'https://acme.my.salesforce.com', 'Last_Web_Contact__c' ), $config );
    }

    /**
     * An empty secret keeps the saved one; empty optional fields use the defaults.
     */
    public function test_form_keeps_the_saved_secret(): void {
        $config = SaveSalesForceConfigHook::build_config(
            array(
                'rtsc-sf-client-id'     => 'client-id',
                'rtsc-sf-client-secret' => '',
            ),
            new SalesForceConfig( 'client-id', 'saved-secret', 'https://test.salesforce.com' )
        );

        $this->assertEquals( new SalesForceConfig( 'client-id', 'saved-secret' ), $config );
    }

    /**
     * Invalid fields are reported by field.
     */
    public function test_form_reports_invalid_fields(): void {
        $errors = SaveSalesForceConfigHook::build_config(
            array(
                'rtsc-sf-client-id'          => '',
                'rtsc-sf-client-secret'      => '',
                'rtsc-sf-login-url'          => 'https://attacker.example.com',
                'rtsc-sf-contact-form-field' => 'FirstName',
            ),
            new SalesForceConfig()
        );

        $this->assertIsArray( $errors );
        $this->assertSame(
            array( 'rtsc-sf-client-id', 'rtsc-sf-client-secret', 'rtsc-sf-login-url', 'rtsc-sf-contact-form-field' ),
            array_keys( $errors )
        );
    }
}
