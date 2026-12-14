<?php
/**
 * SalesForceApi unit tests.
 *
 * @package RTahina_SalesForce_Connector
 */

namespace RTahina\SalesforceConnector\Tests\Unit\Services;

use GuzzleHttp\Psr7\Response;
use RTahina\SalesforceConnector\Services\SalesForceApi;
use RTahina\SalesforceConnector\Tests\Unit\TestCase;

/**
 * Request building and input validation of the REST API calls.
 *
 * @covers \RTahina\SalesforceConnector\Services\SalesForceApi
 */
final class SalesForceApiTest extends TestCase {

    /**
     * Invalid emails are rejected before any HTTP call.
     *
     * @dataProvider invalid_emails
     *
     * @param string $email Email.
     */
    public function test_find_user_by_email_rejects_invalid_emails( string $email ): void {
        $this->given_connected();
        $this->fake_responses( array() );

        $result = SalesForceApi::find_user_by_email( $email );

        $this->assertInstanceOf( \WP_Error::class, $result );
        $this->assertSame( 'rtsc_invalid_email', $result->get_error_code() );
        $this->assertCount( 0, $this->sent_requests );
    }

    /**
     * Invalid emails.
     *
     * @return array<string, array{string}>
     */
    public static function invalid_emails(): array {
        return array(
            'empty'          => array( '' ),
            'no domain'      => array( 'john@' ),
            'sosl injection' => array( 'x"} IN ALL FIELDS RETURNING User(Id) //' ),
        );
    }

    /**
     * Not connected: no HTTP call, explicit error.
     */
    public function test_find_user_by_email_requires_a_connection(): void {
        $this->fake_responses( array() );

        $result = SalesForceApi::find_user_by_email( 'john@acme.com' );

        $this->assertSame( 'rtsc_sf_not_connected', $result->get_error_code() );
        $this->assertCount( 0, $this->sent_requests );
    }

    /**
     * The search request: URL, method, token and an encoded, escaped SOSL query.
     */
    public function test_find_user_by_email_builds_the_search_request(): void {
        $this->given_connected();
        $this->fake_responses( array( self::json_response( 200, array( 'searchRecords' => array() ) ) ) );

        SalesForceApi::find_user_by_email( 'john+news@acme.com' );

        $request = $this->sent_requests[0];
        $this->assertSame( 'GET', $request->getMethod() );
        $this->assertSame( 'https://acme.my.salesforce.com/services/data/v57.0/search/', (string) $request->getUri()->withQuery( '' ) );
        $this->assertSame( 'Bearer stored-access-token', $request->getHeaderLine( 'Authorization' ) );
        $this->assertStringContainsString( '%2B', $request->getUri()->getQuery(), 'The "+" must be URL-encoded, not sent as a space.' );
        $this->assertStringStartsWith( 'FIND {"john\+news@acme.com"} IN EMAIL FIELDS', $this->query_of( 0 )['q'] );
    }

    /**
     * Search results are returned as id/type pairs, Leads included.
     */
    public function test_find_user_by_email_returns_ids_and_types(): void {
        $this->given_connected();
        $this->fake_responses(
            array(
                self::json_response(
                    200,
                    array(
                        'searchRecords' => array(
                            array(
                                'attributes' => array( 'type' => 'Lead' ),
                                'Id'         => '00Q5g00000AbCdEEAZ',
                            ),
                            array(
                                'attributes' => array( 'type' => 'Contact' ),
                                'Id'         => '0035g00000AbCdEAAZ',
                            ),
                            array( 'unexpected' => 'shape' ),
                        ),
                    )
                ),
            )
        );

        $this->assertSame(
            array(
                array(
                    'id'   => '00Q5g00000AbCdEEAZ',
                    'type' => 'Lead',
                ),
                array(
                    'id'   => '0035g00000AbCdEAAZ',
                    'type' => 'Contact',
                ),
            ),
            SalesForceApi::find_user_by_email( 'john@acme.com' )
        );
    }

    /**
     * No match is an empty array, not an error.
     */
    public function test_find_user_by_email_returns_empty_array_when_nothing_matches(): void {
        $this->given_connected();
        $this->fake_responses( array( self::json_response( 200, array( 'searchRecords' => array() ) ) ) );

        $this->assertSame( array(), SalesForceApi::find_user_by_email( 'john@acme.com' ) );
    }

    /**
     * A 200 without searchRecords is reported instead of crashing.
     */
    public function test_find_user_by_email_reports_unexpected_payloads(): void {
        $this->given_connected();
        $this->fake_responses( array( self::json_response( 200, array( 'something' => 'else' ) ) ) );

        $this->assertSame( 'rtsc_sf_unexpected_response', SalesForceApi::find_user_by_email( 'john@acme.com' )->get_error_code() );
    }

    /**
     * SOSL reserved characters are escaped with a backslash.
     *
     * @dataProvider sosl_terms
     *
     * @param string $term     Raw term.
     * @param string $expected Escaped term.
     */
    public function test_escape_sosl( string $term, string $expected ): void {
        $method = new \ReflectionMethod( SalesForceApi::class, 'escape_sosl' );
        $method->setAccessible( true );

        $this->assertSame( $expected, $method->invoke( null, $term ) );
    }

    /**
     * SOSL terms.
     *
     * @return array<string, array{string, string}>
     */
    public static function sosl_terms(): array {
        return array(
            'plain email'   => array( 'john.doe@acme.com', 'john.doe@acme.com' ),
            'plus and dash' => array( 'john+a-b@acme.com', 'john\+a\-b@acme.com' ),
            'quotes'        => array( "o'neil\"x", "o\\'neil\\\"x" ),
            'braces'        => array( 'a{b}c', 'a\{b\}c' ),
            'backslash'     => array( 'a\b', 'a\\\\b' ),
            'all others'    => array( '?&|!()[]^~*:', '\?\&\|\!\(\)\[\]\^\~\*\:' ),
        );
    }

    /**
     * Updates go to the right SObject with a JSON body.
     */
    public function test_update_contact_by_id_patches_the_given_sobject(): void {
        $this->given_connected();
        $this->fake_responses( array( new Response( 204 ) ) );

        $result = SalesForceApi::update_contact_by_id( '00Q5g00000AbCdEEAZ', 'Lead' );

        $this->assertSame( 204, $result['status'] );
        $request = $this->sent_requests[0];
        $this->assertSame( 'PATCH', $request->getMethod() );
        $this->assertSame( '/services/data/v57.0/sobjects/Lead/00Q5g00000AbCdEEAZ', $request->getUri()->getPath() );
        $this->assertSame( 'application/json', $request->getHeaderLine( 'Content-Type' ) );
        $this->assertIsArray( json_decode( (string) $request->getBody(), true ) );
    }

    /**
     * Only the contact form field is sent, set to the submission time in UTC (ISO 8601).
     */
    public function test_update_contact_by_id_sets_the_contact_form_field_to_the_submission_time(): void {
        $this->given_connected();
        $this->fake_responses( array( new Response( 204 ) ) );

        SalesForceApi::update_contact_by_id( '0035g00000AbCdEAAZ', 'Contact', 1765450245 );

        $this->assertSame(
            array( 'Website_Contact_Form__c' => '2025-12-11T10:50:45Z' ),
            json_decode( (string) $this->sent_requests[0]->getBody(), true )
        );
    }

    /**
     * The field configured in the settings is used.
     */
    public function test_update_contact_by_id_uses_the_configured_field(): void {
        $this->given_connected();
        $this->options['_rtsc_salesforce_settings']['contact_form_field'] = 'acme__Last_Web_Contact__c';
        $this->fake_responses( array( new Response( 204 ) ) );

        SalesForceApi::update_contact_by_id( '0035g00000AbCdEAAZ' );

        $body = json_decode( (string) $this->sent_requests[0]->getBody(), true );
        $this->assertSame( array( 'acme__Last_Web_Contact__c' ), array_keys( $body ) );
        $this->assertEqualsWithDelta( time(), strtotime( $body['acme__Last_Web_Contact__c'] ), 5, 'Defaults to now.' );
    }

    /**
     * Name fields are never overwritten anymore.
     */
    public function test_update_contact_by_id_does_not_touch_names(): void {
        $this->given_connected();
        $this->fake_responses( array( new Response( 204 ) ) );

        SalesForceApi::update_contact_by_id( '0035g00000AbCdEAAZ' );

        $body = (string) $this->sent_requests[0]->getBody();
        $this->assertStringNotContainsString( 'FirstName', $body );
        $this->assertStringNotContainsString( 'LastName', $body );
    }

    /**
     * Contact is the default SObject.
     */
    public function test_update_contact_by_id_defaults_to_contact(): void {
        $this->given_connected();
        $this->fake_responses( array( new Response( 204 ) ) );

        SalesForceApi::update_contact_by_id( '0035g00000AbCdE' ); // 15-character ID.

        $this->assertStringContainsString( '/sobjects/Contact/', $this->sent_requests[0]->getUri()->getPath() );
    }

    /**
     * Invalid IDs and SObjects never reach SalesForce.
     *
     * @dataProvider invalid_updates
     *
     * @param string $id       Record ID.
     * @param string $sobject  SObject.
     * @param string $expected Expected error code.
     */
    public function test_update_contact_by_id_rejects_invalid_input( string $id, string $sobject, string $expected ): void {
        $this->given_connected();
        $this->fake_responses( array() );

        $result = SalesForceApi::update_contact_by_id( $id, $sobject );

        $this->assertSame( $expected, $result->get_error_code() );
        $this->assertCount( 0, $this->sent_requests );
    }

    /**
     * Invalid update inputs.
     *
     * @return array<string, array{string, string, string}>
     */
    public static function invalid_updates(): array {
        return array(
            'path traversal'  => array( '../../sobjects/User/005', 'Contact', 'rtsc_invalid_record_id' ),
            'too short'       => array( '0035g00000', 'Contact', 'rtsc_invalid_record_id' ),
            '16 chars'        => array( '0035g00000AbCdEA', 'Contact', 'rtsc_invalid_record_id' ),
            'other sobject'   => array( '0055g00000AbCdEAAZ', 'User', 'rtsc_invalid_sobject' ),
            'lowercase class' => array( '0035g00000AbCdEAAZ', 'contact', 'rtsc_invalid_sobject' ),
        );
    }
}
