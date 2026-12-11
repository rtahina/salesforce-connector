<?php
/**
 * REST API feature tests: session refresh and error handling end to end.
 *
 * @package RTahina_SalesForce_Connector
 */

namespace RTahina\SalesforceConnector\Tests\Integration;

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use RTahina\SalesforceConnector\Services\SalesForce;
use RTahina\SalesforceConnector\Services\SalesForceApi;
use RTahina\SalesforceConnector\Services\SalesForceHttp;

/**
 * REST API calls end to end: session refresh, retries and error handling.
 *
 * @covers \RTahina\SalesforceConnector\Services\SalesForceApi
 * @covers \RTahina\SalesforceConnector\Services\SalesForce
 */
final class SalesForceApiFlowTest extends \WP_UnitTestCase {

    use ConnectsToSalesForce;

    /**
     * Search response with one Lead.
     *
     * @return Response
     */
    private static function lead_found(): Response {
        return self::json_response(
            200,
            array(
                'searchRecords' => array(
                    array(
                        'attributes' => array( 'type' => 'Lead' ),
                        'Id'         => '00Q5g00000AbCdEEAZ',
                    ),
                ),
            )
        );
    }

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
     * Expired session: refresh the token, retry once with the new token, save it.
     */
    public function test_expired_session_is_refreshed_and_retried_once(): void {
        $this->fake_responses(
            array(
                self::rest_error( 401, 'INVALID_SESSION_ID', 'Session expired or invalid' ),
                self::token_response( array( 'access_token' => 'refreshed-access-token' ) ),
                self::lead_found(),
            )
        );

        $result = SalesForceApi::find_user_by_email( 'john@acme.com' );

        $this->assertSame( 'Lead', $result[0]['type'] );
        $this->assertCount( 3, $this->sent_requests );
        $this->assertSame( 'Bearer stored-access-token', $this->sent_requests[0]->getHeaderLine( 'Authorization' ) );
        $this->assertSame( '/services/oauth2/token', $this->sent_requests[1]->getUri()->getPath() );
        $this->assertSame( 'Bearer refreshed-access-token', $this->sent_requests[2]->getHeaderLine( 'Authorization' ) );
        $this->assertSame( 'refreshed-access-token', SalesForce::get_token()->access_token );
    }

    /**
     * A second 401 after refreshing is returned: no endless loop.
     */
    public function test_repeated_401_stops_after_one_retry(): void {
        $this->fake_responses(
            array(
                self::rest_error( 401, 'INVALID_SESSION_ID' ),
                self::token_response(),
                self::rest_error( 401, 'INVALID_SESSION_ID' ),
            )
        );

        $result = SalesForceApi::find_user_by_email( 'john@acme.com' );

        $this->assertSame( 'rtsc_sf_invalid_session_id', $result->get_error_code() );
        $this->assertCount( 3, $this->sent_requests );
    }

    /**
     * Refresh token revoked in SalesForce: the API call fails and the site is disconnected.
     */
    public function test_revoked_refresh_token_disconnects_during_api_call(): void {
        $this->fake_responses(
            array(
                self::rest_error( 401, 'INVALID_SESSION_ID' ),
                self::json_response(
                    400,
                    array(
                        'error'             => 'invalid_grant',
                        'error_description' => 'expired access/refresh token',
                    )
                ),
            )
        );

        $result = SalesForceApi::find_user_by_email( 'john@acme.com' );

        $this->assertSame( 'rtsc_sf_invalid_grant', $result->get_error_code() );
        $this->assertFalse( SalesForce::get_token() );
    }

    /**
     * API limit reached: returned as is, not retried, token untouched.
     */
    public function test_request_limit_exceeded_is_not_retried(): void {
        $this->fake_responses( array( self::rest_error( 403, 'REQUEST_LIMIT_EXCEEDED', 'TotalRequests Limit exceeded.' ) ) );

        $result = SalesForceApi::find_user_by_email( 'john@acme.com' );

        $this->assertSame( 'rtsc_sf_request_limit_exceeded', $result->get_error_code() );
        $this->assertSame( 403, SalesForceHttp::status_of( $result ) );
        $this->assertCount( 1, $this->sent_requests );
        $this->assertSame( 'stored-access-token', SalesForce::get_token()->access_token );
    }

    /**
     * Malformed query error is returned, not a fatal error.
     */
    public function test_rest_errors_are_returned(): void {
        $this->fake_responses( array( self::rest_error( 400, 'MALFORMED_QUERY', 'unexpected token' ) ) );

        $result = SalesForceApi::find_user_by_email( 'john@acme.com' );

        $this->assertSame( 'rtsc_sf_malformed_query', $result->get_error_code() );
        $this->assertSame( 'unexpected token', $result->get_error_message() );
    }

    /**
     * Network down: an error, never an uncaught exception.
     */
    public function test_network_failure_is_returned_as_error(): void {
        $failure = new ConnectException( 'cURL error 7: Failed to connect', new Request( 'GET', 'https://acme.my.salesforce.com' ) );
        $this->fake_responses( array_fill( 0, SalesForceHttp::MAX_RETRY_ATTEMPTS + 1, $failure ) );

        $result = SalesForceApi::update_contact_by_id( '0035g00000AbCdEAAZ', 'Contact', );

        $this->assertSame( 'rtsc_sf_http_failure', $result->get_error_code() );
    }

    /**
     * Search then update a Lead: the update goes to the Lead endpoint.
     */
    public function test_found_lead_is_updated_as_lead(): void {
        $this->fake_responses( array( self::lead_found(), new Response( 204 ) ) );

        $records = SalesForceApi::find_user_by_email( 'john@acme.com' );
        $result  = SalesForceApi::update_contact_by_id( $records[0]['id'], $records[0]['type'] );

        $this->assertSame( 204, $result['status'] );
        $this->assertSame( '/services/data/v57.0/sobjects/Lead/00Q5g00000AbCdEEAZ', $this->sent_requests[1]->getUri()->getPath() );
    }

    /**
     * Updates also refresh an expired session.
     */
    public function test_update_refreshes_an_expired_session(): void {
        $this->fake_responses(
            array(
                self::rest_error( 401, 'INVALID_SESSION_ID' ),
                self::token_response( array( 'access_token' => 'refreshed-access-token' ) ),
                new Response( 204 ),
            )
        );

        $result = SalesForceApi::update_contact_by_id( '0035g00000AbCdEAAZ' );

        $this->assertSame( 204, $result['status'] );
        $this->assertSame( 'PATCH', $this->sent_requests[2]->getMethod() );
    }

    /**
     * Not connected: no HTTP call.
     */
    public function test_not_connected_makes_no_http_call(): void {
        SalesForce::clear_token();
        $this->fake_responses( array() );

        $this->assertSame( 'rtsc_sf_not_connected', SalesForceApi::find_user_by_email( 'john@acme.com' )->get_error_code() );
        $this->assertCount( 0, $this->sent_requests );
    }
}
