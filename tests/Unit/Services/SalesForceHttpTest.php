<?php
/**
 * SalesForceHttp unit tests.
 *
 * @package RTahina_SalesForce_Connector
 */

namespace RTahina\SalesforceConnector\Tests\Unit\Services;

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use RTahina\SalesforceConnector\Services\SalesForceHttp;
use RTahina\SalesforceConnector\Tests\Unit\TestCase;

/**
 * Request sending, retries and SalesForce error mapping.
 *
 * @covers \RTahina\SalesforceConnector\Services\SalesForceHttp
 */
final class SalesForceHttpTest extends TestCase {

    private const URL = 'https://acme.my.salesforce.com/services/data/v57.0/test';

    /**
     * No wait between retries, so retry tests stay fast.
     */
    private const NO_DELAY = array( 'default_retry_multiplier' => 0 );

    /**
     * A 2xx JSON body is decoded to an array.
     */
    public function test_send_returns_status_data_and_headers_on_success(): void {
        $this->fake_responses( array( self::json_response( 200, array( 'totalSize' => 1 ) ) ) );

        $result = SalesForceHttp::send( 'GET', self::URL );

        $this->assertIsArray( $result );
        $this->assertSame( 200, $result['status'] );
        $this->assertSame( array( 'totalSize' => 1 ), $result['data'] );
        $this->assertSame( array( 'application/json' ), $result['headers']['Content-Type'] );
    }

    /**
     * PATCH success is "204 No Content": the empty body is not an error.
     */
    public function test_send_accepts_empty_body_on_204(): void {
        $this->fake_responses( array( new Response( 204 ) ) );

        $result = SalesForceHttp::send( 'PATCH', self::URL );

        $this->assertIsArray( $result );
        $this->assertSame( 204, $result['status'] );
        $this->assertNull( $result['data'] );
    }

    /**
     * A 2xx body that is not JSON becomes an error instead of null data.
     */
    public function test_send_rejects_invalid_json_on_success(): void {
        $this->fake_responses( array( new Response( 200, array(), '<html>Maintenance</html>' ) ) );

        $result = SalesForceHttp::send( 'GET', self::URL );

        $this->assertWPError( $result, 'rtsc_sf_invalid_json', 200 );
    }

    /**
     * OAuth endpoint error format.
     */
    public function test_send_maps_oauth_errors(): void {
        $this->fake_responses(
            array(
                self::json_response(
                    400,
                    array(
                        'error'             => 'invalid_grant',
                        'error_description' => 'expired access/refresh token',
                    )
                ),
            )
        );

        $result = SalesForceHttp::send( 'POST', self::URL );

        $this->assertWPError( $result, 'rtsc_sf_invalid_grant', 400 );
        $this->assertSame( 'expired access/refresh token', $result->get_error_message() );
    }

    /**
     * REST API error format.
     */
    public function test_send_maps_rest_errors(): void {
        $this->fake_responses( array( self::rest_error( 401, 'INVALID_SESSION_ID', 'Session expired or invalid' ) ) );

        $result = SalesForceHttp::send( 'GET', self::URL );

        $this->assertWPError( $result, 'rtsc_sf_invalid_session_id', 401 );
        $this->assertSame( 'Session expired or invalid', $result->get_error_message() );
        $this->assertSame( 'INVALID_SESSION_ID', $result->get_error_data()['sf_errors'][0]['errorCode'] );
    }

    /**
     * Bodies in neither format (HTML error page, empty body) still give a usable error.
     *
     * @dataProvider unknown_error_bodies
     *
     * @param string $body Response body.
     */
    public function test_send_maps_unknown_error_bodies( string $body ): void {
        $this->fake_responses( array( new Response( 404, array(), $body ) ) );

        $result = SalesForceHttp::send( 'GET', self::URL );

        $this->assertWPError( $result, 'rtsc_sf_unexpected_response', 404 );
        $this->assertStringContainsString( '404', $result->get_error_message() );
    }

    /**
     * Error bodies in no known format.
     *
     * @return array<string, array{string}>
     */
    public static function unknown_error_bodies(): array {
        return array(
            'empty body'       => array( '' ),
            'html page'        => array( '<html>Not found</html>' ),
            'unknown json'     => array( '{"foo":"bar"}' ),
            'non-string error' => array( '{"error":{"nested":true}}' ),
        );
    }

    /**
     * Network failures never throw, and the logged reason never contains the query string.
     */
    public function test_send_turns_network_failures_into_errors_without_query_string(): void {
        $failure = new ConnectException(
            'cURL error 6: Could not resolve host for https://acme.my.salesforce.com/search/?q=john%40acme.com',
            new Request( 'GET', self::URL )
        );
        // Connection failures are retried: fail every attempt.
        $this->fake_responses( array_fill( 0, SalesForceHttp::MAX_RETRY_ATTEMPTS + 1, $failure ) );

        $result = SalesForceHttp::send( 'GET', self::URL, self::NO_DELAY );

        $this->assertWPError( $result, 'rtsc_sf_http_failure', 503 );
        $this->assertCount( SalesForceHttp::MAX_RETRY_ATTEMPTS + 1, $this->sent_requests );
        $this->assertStringNotContainsString( 'john', $result->get_error_data()['reason'] );
    }

    /**
     * Server errors are retried.
     */
    public function test_send_retries_server_errors(): void {
        $this->fake_responses( array( new Response( 503 ), new Response( 502 ), self::json_response( 200, array() ) ) );

        $result = SalesForceHttp::send( 'GET', self::URL, self::NO_DELAY );

        $this->assertIsArray( $result );
        $this->assertCount( 3, $this->sent_requests );
    }

    /**
     * Timeouts are retried.
     */
    public function test_send_retries_timeouts(): void {
        $this->fake_responses(
            array(
                new ConnectException( 'cURL error 28: timed out', new Request( 'GET', self::URL ) ),
                self::json_response( 200, array() ),
            )
        );

        $this->assertIsArray( SalesForceHttp::send( 'GET', self::URL, self::NO_DELAY ) );
        $this->assertCount( 2, $this->sent_requests );
    }

    /**
     * Retries stop after MAX_RETRY_ATTEMPTS.
     */
    public function test_send_gives_up_after_max_retry_attempts(): void {
        $this->fake_responses( array_fill( 0, SalesForceHttp::MAX_RETRY_ATTEMPTS + 1, new Response( 503 ) ) );

        $result = SalesForceHttp::send( 'GET', self::URL, self::NO_DELAY );

        $this->assertWPError( $result, 'rtsc_sf_unexpected_response', 503 );
        $this->assertCount( SalesForceHttp::MAX_RETRY_ATTEMPTS + 1, $this->sent_requests );
    }

    /**
     * Client errors are never retried; this includes the API limit (403) and expired sessions (401).
     *
     * @dataProvider non_retryable_statuses
     *
     * @param int $status HTTP status.
     */
    public function test_send_does_not_retry_client_errors( int $status ): void {
        $this->fake_responses( array( self::rest_error( $status, 'ANY' ) ) );

        SalesForceHttp::send( 'GET', self::URL, self::NO_DELAY );

        $this->assertCount( 1, $this->sent_requests );
    }

    /**
     * Statuses that must not be retried.
     *
     * @return array<string, array{int}>
     */
    public static function non_retryable_statuses(): array {
        return array(
            '400 bad request'            => array( 400 ),
            '401 expired session'        => array( 401 ),
            '403 REQUEST_LIMIT_EXCEEDED' => array( 403 ),
            '404 not found'              => array( 404 ),
            '429 too many requests'      => array( 429 ),
        );
    }

    /**
     * Calls that must not be replayed (authorization code exchange) can opt out.
     */
    public function test_send_does_not_retry_when_retry_is_disabled(): void {
        $this->fake_responses( array( new Response( 503 ) ) );

        $result = SalesForceHttp::send( 'POST', self::URL, array( 'retry_enabled' => false ) + self::NO_DELAY );

        $this->assertWPError( $result, 'rtsc_sf_unexpected_response', 503 );
        $this->assertCount( 1, $this->sent_requests );
    }

    /**
     * Every request asks for JSON.
     */
    public function test_send_asks_for_json(): void {
        $this->fake_responses( array( self::json_response( 200, array() ) ) );

        SalesForceHttp::send( 'GET', self::URL );

        $this->assertSame( 'application/json', $this->sent_requests[0]->getHeaderLine( 'Accept' ) );
    }

    /**
     * Reading the status from errors.
     */
    public function test_status_of(): void {
        $this->assertSame( 401, SalesForceHttp::status_of( new \WP_Error( 'x', 'x', array( 'status' => 401 ) ) ) );
        $this->assertSame( 0, SalesForceHttp::status_of( new \WP_Error( 'x', 'x' ) ) );
        $this->assertSame( 0, SalesForceHttp::status_of( new \WP_Error( 'x', 'x', 'not an array' ) ) );
    }

    /**
     * Asserts a WP_Error with the given code and status.
     *
     * @param mixed  $actual Value to check.
     * @param string $code   Expected error code.
     * @param int    $status Expected HTTP status.
     */
    private function assertWPError( mixed $actual, string $code, int $status ): void { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- PHPUnit naming.
        $this->assertInstanceOf( \WP_Error::class, $actual );
        $this->assertSame( $code, $actual->get_error_code() );
        $this->assertSame( $status, SalesForceHttp::status_of( $actual ) );
    }
}
