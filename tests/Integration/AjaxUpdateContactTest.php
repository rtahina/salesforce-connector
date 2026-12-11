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
     * The HTTP status codes (422, 404, 502) cannot be asserted here: wp_send_json() only sends
     * headers when none were sent yet, which is never the case under PHPUnit.
     */
    private const INVALID_EMAIL = 'Please enter a valid email address.';
    private const NOT_FOUND     = 'No contact was found with this email address.';
    private const GENERIC_ERROR = 'We could not save your details. Please try again later.';

    /**
     * Set up.
     */
    public function set_up(): void {
        parent::set_up();
        $this->set_up_salesforce();
        $this->connect();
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
     * No matching record: 404.
     */
    public function test_returns_404_when_no_record_matches(): void {
        $this->fake_responses( array( self::json_response( 200, array( 'searchRecords' => array() ) ) ) );

        $response = $this->submit( self::form() );

        $this->assertFalse( $response['success'] );
        $this->assertSame( self::NOT_FOUND, $response['data']['message'] );
        $this->assertCount( 1, $this->sent_requests );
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
