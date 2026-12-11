<?php
/**
 * Test helper: fake SalesForce HTTP responses.
 *
 * @package RTahina_SalesForce_Connector
 */

namespace RTahina\SalesforceConnector\Tests\Support;

use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\RequestInterface;
use RTahina\SalesforceConnector\Services\SalesForceHttp;

/**
 * Replaces the Guzzle handler used by SalesForceHttp with a queue of fake responses.
 *
 * The plugin's real client (retry middleware, timeouts, headers) still runs: only the
 * network layer is replaced. Every request that reaches the network layer is recorded,
 * retries included. A request with no queued response throws OutOfBoundsException,
 * so unexpected extra calls fail the test.
 */
trait FakesSalesForceHttp {

    /**
     * Requests sent, in order.
     *
     * @var RequestInterface[]
     */
    protected array $sent_requests = array();

    /**
     * Queues fake responses (or exceptions) for the next requests.
     *
     * @param array<int, Response|\Throwable> $queue Responses in the order they are returned.
     * @return void
     */
    protected function fake_responses( array $queue ): void {
        $this->sent_requests = array();
        $mock                = new MockHandler( $queue );

        SalesForceHttp::use_handler(
            function ( RequestInterface $request, array $options ) use ( $mock ) {
                $this->sent_requests[] = $request;
                return $mock( $request, $options );
            }
        );
    }

    /**
     * Restores the real handler.
     *
     * @return void
     */
    protected function restore_http(): void {
        SalesForceHttp::use_handler( null );
        $this->sent_requests = array();
    }

    /**
     * Builds a JSON response.
     *
     * @param int   $status HTTP status.
     * @param mixed $body   Data to encode.
     * @return Response
     */
    protected static function json_response( int $status, mixed $body ): Response {
        // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- WordPress is not loaded in unit tests.
        return new Response( $status, array( 'Content-Type' => 'application/json' ), (string) json_encode( $body ) );
    }

    /**
     * Token endpoint success response.
     *
     * @param array<string, string> $overrides Fields to add or replace.
     * @return Response
     */
    protected static function token_response( array $overrides = array() ): Response {
        return self::json_response(
            200,
            $overrides + array(
                'access_token' => 'new-access-token',
                'instance_url' => 'https://acme.my.salesforce.com',
                'id'           => 'https://login.salesforce.com/id/00D/005',
                'token_type'   => 'Bearer',
                'issued_at'    => '1765000000000',
                'signature'    => 'sig',
                'scope'        => 'api refresh_token',
            )
        );
    }

    /**
     * REST API error response.
     *
     * @param int    $status     HTTP status.
     * @param string $error_code SalesForce errorCode.
     * @param string $message    SalesForce message.
     * @return Response
     */
    protected static function rest_error( int $status, string $error_code, string $message = 'SalesForce says no' ): Response {
        return self::json_response(
            $status,
            array(
                array(
                    'errorCode' => $error_code,
                    'message'   => $message,
                ),
            )
        );
    }

    /**
     * Parses the query string of a recorded request.
     *
     * @param int $index Request index.
     * @return array<string, mixed>
     */
    protected function query_of( int $index ): array {
        parse_str( $this->sent_requests[ $index ]->getUri()->getQuery(), $query );
        return $query;
    }

    /**
     * Parses the form body of a recorded request.
     *
     * @param int $index Request index.
     * @return array<string, mixed>
     */
    protected function form_of( int $index ): array {
        parse_str( (string) $this->sent_requests[ $index ]->getBody(), $form );
        return $form;
    }
}
