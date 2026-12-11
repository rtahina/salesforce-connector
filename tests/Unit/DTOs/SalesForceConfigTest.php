<?php
/**
 * SalesForceConfig unit tests.
 *
 * @package RTahina_SalesForce_Connector
 */

namespace RTahina\SalesforceConnector\Tests\Unit\DTOs;

use RTahina\SalesforceConnector\DTOs\SalesForceConfig;
use RTahina\SalesforceConnector\Tests\Unit\TestCase;

/**
 * Settings DTO: defaults, storage format and validation.
 *
 * @covers \RTahina\SalesforceConnector\DTOs\SalesForceConfig
 */
final class SalesForceConfigTest extends TestCase {

    /**
     * Defaults: production login and the Website_Contact_Form__c field.
     */
    public function test_defaults(): void {
        $config = SalesForceConfig::from_array( array() );

        $this->assertSame( '', $config->client_id );
        $this->assertFalse( $config->has_credentials() );
        $this->assertSame( 'https://login.salesforce.com/services/oauth2/token', $config->oauth_url( 'token' ) );
        $this->assertSame( 'Website_Contact_Form__c', $config->contact_form_field );
    }

    /**
     * Stored values round-trip through to_array() / from_array().
     */
    public function test_round_trip(): void {
        $config = new SalesForceConfig( 'id', 'secret', 'https://test.salesforce.com', 'Web_Form__c' );

        $this->assertEquals( $config, SalesForceConfig::from_array( $config->to_array() ) );
        $this->assertSame( array( 'client_id', 'client_secret', 'login_url', 'contact_form_field' ), array_keys( $config->to_array() ) );
        $this->assertTrue( $config->has_credentials() );
    }

    /**
     * Invalid stored values fall back to the defaults.
     */
    public function test_from_array_falls_back_on_invalid_values(): void {
        $config = SalesForceConfig::from_array(
            array(
                'client_id'          => array( 'not a string' ),
                'login_url'          => 'https://evil.example.com',
                'contact_form_field' => 'FirstName',
            )
        );

        $this->assertSame( '', $config->client_id );
        $this->assertSame( SalesForceConfig::DEFAULT_LOGIN_URL, $config->login_url );
        $this->assertSame( SalesForceConfig::DEFAULT_CONTACT_FORM_FIELD, $config->contact_form_field );
    }

    /**
     * Accepted login URLs, normalized to "https://host".
     *
     * @dataProvider valid_login_urls
     *
     * @param string $url      Entered URL.
     * @param string $expected Normalized URL.
     */
    public function test_normalize_login_url_accepts_salesforce_hosts( string $url, string $expected ): void {
        $this->assertSame( $expected, SalesForceConfig::normalize_login_url( $url ) );
    }

    /**
     * Valid login URLs.
     *
     * @return array<string, array{string, string}>
     */
    public static function valid_login_urls(): array {
        return array(
            'production'     => array( 'https://login.salesforce.com', 'https://login.salesforce.com' ),
            'sandbox'        => array( 'https://test.salesforce.com/', 'https://test.salesforce.com' ),
            'my domain'      => array( ' https://Acme.my.salesforce.com ', 'https://acme.my.salesforce.com' ),
            'sandbox domain' => array( 'https://acme--dev.sandbox.my.salesforce.com', 'https://acme--dev.sandbox.my.salesforce.com' ),
            'force.com'      => array( 'https://acme.my.site.force.com', 'https://acme.my.site.force.com' ),
        );
    }

    /**
     * Rejected login URLs: the client secret must only go to SalesForce, over HTTPS.
     *
     * @dataProvider invalid_login_urls
     *
     * @param string $url Entered URL.
     */
    public function test_normalize_login_url_rejects_other_urls( string $url ): void {
        $this->assertFalse( SalesForceConfig::normalize_login_url( $url ) );
    }

    /**
     * Invalid login URLs.
     *
     * @return array<string, array{string}>
     */
    public static function invalid_login_urls(): array {
        return array(
            'empty'            => array( '' ),
            'http'             => array( 'http://login.salesforce.com' ),
            'other domain'     => array( 'https://login.example.com' ),
            'lookalike suffix' => array( 'https://login.salesforce.com.evil.com' ),
            'lookalike prefix' => array( 'https://evilsalesforce.com' ),
            'credentials'      => array( 'https://user:pass@login.salesforce.com' ),
            'port'             => array( 'https://login.salesforce.com:8443' ),
            'path'             => array( 'https://login.salesforce.com/services/oauth2' ),
            'query'            => array( 'https://login.salesforce.com?x=1' ),
            'no scheme'        => array( 'login.salesforce.com' ),
        );
    }

    /**
     * Custom field API names.
     *
     * @dataProvider field_names
     *
     * @param string $name  Field name.
     * @param bool   $valid Expected result.
     */
    public function test_is_valid_field_name( string $name, bool $valid ): void {
        $this->assertSame( $valid, SalesForceConfig::is_valid_field_name( $name ) );
    }

    /**
     * Field names.
     *
     * @return array<string, array{string, bool}>
     */
    public static function field_names(): array {
        return array(
            'default'           => array( 'Website_Contact_Form__c', true ),
            'namespaced'        => array( 'acme__Website_Contact_Form__c', true ),
            'standard field'    => array( 'FirstName', false ),
            'relationship'      => array( 'Account__r', false ),
            'double underscore' => array( 'Website__Contact__Form__c', false ),
            'trailing undersc.' => array( 'Website___c', false ),
            'starts with digit' => array( '1Website__c', false ),
            'json injection'    => array( 'Website__c","OwnerId', false ),
            'empty'             => array( '', false ),
        );
    }
}
