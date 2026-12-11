<?php
/**
 * Base class for unit tests.
 *
 * @package RTahina_SalesForce_Connector
 */

namespace RTahina\SalesforceConnector\Tests\Unit;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use RTahina\SalesforceConnector\Tests\Support\FakesSalesForceHttp;
use Yoast\PHPUnitPolyfills\TestCases\TestCase as PolyfillTestCase;

/**
 * Sets up Brain Monkey, stubs the WordPress functions the services use and keeps
 * options in memory so tests can read what the code saved.
 */
abstract class TestCase extends PolyfillTestCase {

    use MockeryPHPUnitIntegration;
    use FakesSalesForceHttp;

    /**
     * In-memory options store.
     *
     * @var array<string, mixed>
     */
    protected array $options = array();

    /**
     * Autoload flag passed to update_option(), by option name.
     *
     * @var array<string, mixed>
     */
    protected array $autoload = array();

    /**
     * Sets up the WordPress stubs.
     *
     * @return void
     */
    protected function set_up(): void {
        parent::set_up();
        Monkey\setUp();

        $this->options  = array(
            '_rtsc_salesforce_settings' => array(
                'client_id'          => 'client-id',
                'client_secret'      => 'client-secret',
                'login_url'          => 'https://login.salesforce.com',
                'contact_form_field' => 'Website_Contact_Form__c',
            ),
        );
        $this->autoload = array();

        Functions\stubTranslationFunctions();
        Functions\stubs(
            array(
                'is_wp_error'   => static fn( $thing ) => $thing instanceof \WP_Error,
                'sanitize_key'  => static fn( $key ) => preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) ),
                'is_email'      => static fn( $email ) => false !== filter_var( $email, FILTER_VALIDATE_EMAIL ) ? $email : false,
                // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Stub of wp_parse_url().
                'wp_parse_url'  => static fn( $url, $component = -1 ) => parse_url( $url, $component ),
                'get_option'    => fn( $name, $fallback = false ) => array_key_exists( $name, $this->options ) ? $this->options[ $name ] : $fallback,
                'update_option' => function ( $name, $value, $autoload = null ) {
                    $this->options[ $name ]  = $value;
                    $this->autoload[ $name ] = $autoload;
                    return true;
                },
                'delete_option' => function ( $name ) {
                    unset( $this->options[ $name ] );
                    return true;
                },
            )
        );
    }

    /**
     * Restores the HTTP handler and tears Brain Monkey down.
     *
     * @return void
     */
    protected function tear_down(): void {
        $this->restore_http();
        Monkey\tearDown();
        parent::tear_down();
    }

    /**
     * Stores a connected token.
     *
     * @param array<string, string> $overrides Token fields to replace.
     * @return void
     */
    protected function given_connected( array $overrides = array() ): void {
        $this->options['_rtsc_salesforce_token'] = $overrides + array(
            'access_token'  => 'stored-access-token',
            'refresh_token' => 'stored-refresh-token',
            'instance_url'  => 'https://acme.my.salesforce.com',
        );
    }
}
