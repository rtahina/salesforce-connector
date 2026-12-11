<?php
/**
 * SalesForce HTTP client File
 *
 * @package RTahina_SalesForce_Connector
 */

namespace RTahina\SalesforceConnector\Services;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\HandlerStack;
use GuzzleRetry\GuzzleRetryMiddleware;
use WP_Error;

/**
 * SalesForceHttp class
 *
 * Single entry point for every HTTP call made to SalesForce. It never throws:
 * it returns either the decoded response or a WP_Error describing what went
 * wrong (network failure, OAuth error, REST API error or unexpected payload).
 *
 * @since 1.0.0
 */
final class SalesForceHttp {

    public const TIMEOUT            = 15;
    public const CONNECT_TIMEOUT    = 5;
    public const MAX_RETRY_ATTEMPTS = 3;

    /**
     * Status codes worth retrying. SalesForce reports API limits with a 403
     * (REQUEST_LIMIT_EXCEEDED), which must not be retried, so it is not listed.
     */
    public const RETRYABLE_CODES = array( 500, 502, 503, 504 );

    /**
     * Guzzle client, built once per request lifecycle.
     *
     * @var Client|null
     */
    private static ?Client $client = null;

    /**
     * Guzzle handler override, null for the default (cURL) handler.
     *
     * @var callable|null
     */
    private static $handler = null;

    /**
     * Replaces the Guzzle handler, e.g. with a GuzzleHttp\Handler\MockHandler in tests.
     *
     * The retry middleware, timeouts and default headers still apply. Pass null
     * to restore the default handler.
     *
     * @internal Meant for tests.
     *
     * @param callable|null $handler Guzzle handler.
     * @return void
     */
    public static function use_handler( ?callable $handler ): void {
        self::$handler = $handler;
        self::$client  = null;
    }

    /**
     * Sends a request to SalesForce.
     *
     * Pass `'retry_enabled' => false` in $options for calls that must never be
     * replayed, such as the authorization code exchange.
     *
     * @param string               $method  HTTP method.
     * @param string               $url     Absolute URL.
     * @param array<string, mixed> $options Guzzle request options.
     * @return array{status: int, data: mixed, headers: array<string, string[]>}|WP_Error
     */
    public static function send( string $method, string $url, array $options = array() ): array|WP_Error {
        try {
            $response = self::client()->request( $method, $url, $options );
        } catch ( GuzzleException $e ) {
            $error = new WP_Error(
                'rtsc_sf_http_failure',
                __( 'Could not reach SalesForce. Please try again later.', 'rtahina-salesforce-connector' ),
                array(
                    'status' => 503,
                    // Strip the query string: it can hold personal data such as an email address.
                    'reason' => (string) preg_replace( '/\?\S*/', '?…', $e->getMessage() ),
                )
            );
            self::log( $error );
            return $error;
        }

        $status = $response->getStatusCode();
        $body   = (string) $response->getBody();
        $data   = '' === trim( $body ) ? null : json_decode( $body, true );

        if ( $status >= 200 && $status < 300 ) {
            if ( '' !== trim( $body ) && JSON_ERROR_NONE !== json_last_error() ) {
                $error = new WP_Error(
                    'rtsc_sf_invalid_json',
                    __( 'SalesForce returned a response that could not be read.', 'rtahina-salesforce-connector' ),
                    array( 'status' => $status )
                );
                self::log( $error );
                return $error;
            }

            return array(
                'status'  => $status,
                'data'    => $data,
                'headers' => $response->getHeaders(),
            );
        }

        $error = self::to_wp_error( $status, $data );
        self::log( $error );

        return $error;
    }

    /**
     * Converts a SalesForce error response into a WP_Error.
     *
     * SalesForce uses two formats:
     * - OAuth endpoints: {"error": "invalid_grant", "error_description": "..."}
     * - REST endpoints:  [{"errorCode": "INVALID_SESSION_ID", "message": "...", "fields": []}]
     *
     * The resulting error code is `rtsc_sf_` followed by the lowercased
     * SalesForce code, e.g. `rtsc_sf_invalid_grant` or `rtsc_sf_invalid_session_id`.
     * Messages come from SalesForce and are meant for admins and logs, not visitors.
     *
     * @param int   $status HTTP status code.
     * @param mixed $data   Decoded response body.
     * @return WP_Error
     */
    public static function to_wp_error( int $status, mixed $data ): WP_Error {
        $error_data = array(
            'status'    => $status,
            'sf_errors' => is_array( $data ) ? $data : null,
        );

        if ( is_array( $data ) && isset( $data['error'] ) && is_string( $data['error'] ) ) {
            $message = isset( $data['error_description'] ) && is_string( $data['error_description'] ) ? $data['error_description'] : $data['error'];
            return new WP_Error( 'rtsc_sf_' . sanitize_key( $data['error'] ), $message, $error_data );
        }

        if ( is_array( $data ) && isset( $data[0]['errorCode'] ) && is_string( $data[0]['errorCode'] ) ) {
            $message = isset( $data[0]['message'] ) && is_string( $data[0]['message'] ) ? $data[0]['message'] : $data[0]['errorCode'];
            return new WP_Error( 'rtsc_sf_' . sanitize_key( $data[0]['errorCode'] ), $message, $error_data );
        }

        return new WP_Error(
            'rtsc_sf_unexpected_response',
            sprintf(
                /* translators: %d: HTTP status code. */
                __( 'Unexpected response from SalesForce (HTTP %d).', 'rtahina-salesforce-connector' ),
                $status
            ),
            $error_data
        );
    }

    /**
     * Gets the HTTP status code stored in a WP_Error, or 0 if there is none.
     *
     * @param WP_Error $error The error.
     * @return int
     */
    public static function status_of( WP_Error $error ): int {
        $data = $error->get_error_data();
        return is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 0;
    }

    /**
     * Writes an error to the debug log when WP_DEBUG_LOG is enabled.
     *
     * Never pass tokens or secrets in the error message.
     *
     * @param WP_Error $error The error to log.
     * @return void
     */
    public static function log( WP_Error $error ): void {
        if ( ! defined( 'WP_DEBUG_LOG' ) || ! WP_DEBUG_LOG ) {
            return;
        }

        $data   = $error->get_error_data();
        $reason = is_array( $data ) && isset( $data['reason'] ) ? ' ' . $data['reason'] : '';

        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Only runs when WP_DEBUG_LOG is enabled.
        error_log(
            sprintf(
                '[SalesForce Connector] %s (HTTP %d): %s%s',
                $error->get_error_code(),
                self::status_of( $error ),
                $error->get_error_message(),
                $reason
            )
        );
    }

    /**
     * Builds the shared Guzzle client with timeouts and retries.
     *
     * @return Client
     */
    private static function client(): Client {
        if ( null === self::$client ) {
            $stack = HandlerStack::create( self::$handler );
            $stack->push(
                GuzzleRetryMiddleware::factory(
                    array(
                        'max_retry_attempts' => self::MAX_RETRY_ATTEMPTS,
                        'retry_on_status'    => self::RETRYABLE_CODES,
                        'retry_on_timeout'   => true,
                        'give_up_after_secs' => 30,
                    )
                )
            );

            self::$client = new Client(
                array(
                    'handler'         => $stack,
                    'http_errors'     => false,
                    'timeout'         => self::TIMEOUT,
                    'connect_timeout' => self::CONNECT_TIMEOUT,
                    'headers'         => array( 'Accept' => 'application/json' ),
                )
            );
        }

        return self::$client;
    }
}
