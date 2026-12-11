<?php
/**
 * AJAX "update_sf_contact" feature tests.
 *
 * @package RTahina_SalesForce_Connector
 */

namespace RTahina\SalesforceConnector\Tests\Integration;

use GuzzleHttp\Psr7\Response;

/**
 * Runs the real AJAX handler registered by the plugin, with faked SalesForce responses.
 *
 * @covers \RTahina\SalesforceConnector\Hooks\AjaxHook
 */
final class AjaxUpdateContactTest extends \WP_Ajax_UnitTestCase {

    use ConnectsToSalesForce;

    /*
     * Messages sent to the visitor. Each identifies the branch taken.
     *
     * The HTTP status codes (422, 502) cannot be asserted here: wp_send_json() only sends
     * headers when none were sent yet, which is never the case under PHPUnit.
     */
    private const INVALID_EMAIL = 'Please enter a valid email address.';
    private const GENERIC_ERROR = 'We could not save your details. Please try again later.';

    /**
     * Set up.
     */
    public function set_up(): void {
        parent::set_up();
        $this->set_up_salesforce();
        $this->connect();

        // AJAX requests run admin_init, where WordPress checks wordpress.org for updates once its
        // cache expires: without network access that warning fails a random test. The WP test
        // case restores the hooks after each test.
        remove_action( 'admin_init', '_maybe_update_core' );
        remove_action( 'admin_init', '_maybe_update_plugins' );
        remove_action( 'admin_init', '_maybe_update_themes' );
    }

    /**
     * Tear down.
     */
    public function tear_down(): void {
        $this->tear_down_salesforce();
        parent::tear_down();
    }

    /**
     * Sends the AJAX request and returns the decoded JSON response.
     *
     * @param array<string, string> $post POST data.
     * @return array<string, mixed>
     */
    private function submit( array $post ): array {
        $_POST    = $post;
        $_REQUEST = $post;

        try {
            $this->_handleAjax( 'update_sf_contact' );
        } catch ( \WPAjaxDieContinueException $e ) {
            unset( $e ); // wp_send_json_*() ends the request this way.
        }

        return json_decode( $this->_last_response, true );
    }

    /**
     * Valid POST data.
     *
     * @param string $email Email.
     * @return array<string, string>
     */
    private static function form( string $email = 'john@acme.com' ): array {
        return array(
            'nonce' => wp_create_nonce( 'rtsc-nonce' ),
            'email' => $email,
        );
    }

    /**
     * Requests without a valid nonce are refused before anything else.
     */
    public function test_rejects_requests_without_valid_nonce(): void {
        $this->fake_responses( array() );
        $_POST    = array(
            'nonce' => 'forged',
            'email' => 'john@acme.com',
        );
        $_REQUEST = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Test fixture; the handler under test verifies the nonce.

        $this->expectException( \WPAjaxDieStopException::class );
        $this->expectExceptionMessage( '-1' );

        try {
            $this->_handleAjax( 'update_sf_contact' );
        } finally {
            $this->assertCount( 0, $this->sent_requests );
        }
    }

    /**
     * Invalid email: 422, no SalesForce call.
     */
    public function test_rejects_invalid_email(): void {
        $this->fake_responses( array() );

        $response = $this->submit( self::form( 'not-an-email' ) );

        $this->assertFalse( $response['success'] );
        $this->assertSame( self::INVALID_EMAIL, $response['data']['message'] );
        $this->assertCount( 0, $this->sent_requests );
    }

    /**
     * Missing email field: handled, no PHP warning.
     */
    public function test_rejects_missing_email(): void {
        $this->fake_responses( array() );
        $post = self::form();
        unset( $post['email'] );

        $response = $this->submit( $post );

        $this->assertFalse( $response['success'] );
        $this->assertSame( self::INVALID_EMAIL, $response['data']['message'] );
    }

    /**
     * No matching record: the visitor gets exactly the reply of a match (no email enumeration)
     * and nothing is updated.
     */
    public function test_unknown_email_gets_the_same_reply_as_a_match(): void {
        $this->fake_responses(
            array(
                self::json_response(
                    200,
                    array(
                        'searchRecords' => array(
                            array(
                                'attributes' => array( 'type' => 'Contact' ),
                                'Id'         => '0035g00000AbCdEAAZ',
                            ),
                        ),
                    )
                ),
                new Response( 204 ),
            )
        );
        $found_reply          = $this->submit( self::form() );
        $this->_last_response = '';

        $this->fake_responses( array( self::json_response( 200, array( 'searchRecords' => array() ) ) ) );

        $not_found_reply = $this->submit( self::form( 'nobody@acme.com' ) );

        $this->assertSame( $found_reply, $not_found_reply );
        $this->assertTrue( $not_found_reply['success'] );
        $this->assertCount( 1, $this->sent_requests, 'Search only: nothing is updated.' );
    }

    /**
     * Matching Contact: updated, success response.
     */
    public function test_updates_the_matching_contact(): void {
        $this->fake_responses(
            array(
                self::json_response(
                    200,
                    array(
                        'searchRecords' => array(
                            array(
                                'attributes' => array( 'type' => 'Contact' ),
                                'Id'         => '0035g00000AbCdEAAZ',
                            ),
                        ),
                    )
                ),
                new Response( 204 ),
            )
        );

        $response = $this->submit( self::form() );

        $this->assertTrue( $response['success'] );
        $this->assertSame( 'Your details have been saved.', $response['data']['message'] );
        $this->assertSame( 'PATCH', $this->sent_requests[1]->getMethod() );
        $this->assertSame( '/services/data/v57.0/sobjects/Contact/0035g00000AbCdEAAZ', $this->sent_requests[1]->getUri()->getPath() );

        $body = json_decode( (string) $this->sent_requests[1]->getBody(), true );
        $this->assertSame( array( 'Website_Contact_Form__c' ), array_keys( $body ) );
        $this->assertMatchesRegularExpression( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $body['Website_Contact_Form__c'] );
        $this->assertEqualsWithDelta( time(), strtotime( $body['Website_Contact_Form__c'] ), 5 );
    }

    /**
     * SalesForce errors are not leaked to visitors: generic message only.
     */
    public function test_hides_salesforce_errors_from_visitors(): void {
        $this->fake_responses( array( self::rest_error( 403, 'REQUEST_LIMIT_EXCEEDED', 'TotalRequests Limit exceeded. Org 00D5g000004XyZ' ) ) );

        $response = $this->submit( self::form() );

        $this->assertFalse( $response['success'] );
        $this->assertSame( self::GENERIC_ERROR, $response['data']['message'] );
        $this->assertStringNotContainsString( 'Limit', $this->_last_response );
        $this->assertStringNotContainsString( '00D5g', $this->_last_response );
    }

    /**
     * Failed update after a successful search: generic error too.
     */
    public function test_hides_update_errors_from_visitors(): void {
        $this->fake_responses(
            array(
                self::json_response(
                    200,
                    array(
                        'searchRecords' => array(
                            array(
                                'attributes' => array( 'type' => 'Contact' ),
                                'Id'         => '0035g00000AbCdEAAZ',
                            ),
                        ),
                    )
                ),
                self::rest_error( 400, 'FIELD_CUSTOM_VALIDATION_EXCEPTION', 'Phone is required for VIP contacts' ),
            )
        );

        $response = $this->submit( self::form() );

        $this->assertFalse( $response['success'] );
        $this->assertSame( self::GENERIC_ERROR, $response['data']['message'] );
        $this->assertStringNotContainsString( 'VIP', $this->_last_response );
    }

    /**
     * Site disconnected: generic error, no SalesForce call.
     */
    public function test_handles_a_disconnected_site(): void {
        delete_option( '_rtsc_salesforce_token' );
        $this->fake_responses( array() );

        $response = $this->submit( self::form() );

        $this->assertFalse( $response['success'] );
        $this->assertSame( self::GENERIC_ERROR, $response['data']['message'] );
        $this->assertCount( 0, $this->sent_requests );
    }
}
