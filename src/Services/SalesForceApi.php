<?php
/**
 * SalesForce Connector File
 *
 * @package RTahina_SalesForce_Connector
 */

namespace RTahina\SalesforceConnector\Services;
use WP_Error;

use GuzzleHttp\Client;
use GuzzleHttp\HandlerStack;
use GuzzleRetry\GuzzleRetryMiddleware;
use RTahina\SalesforceConnector\Services\SalesForce as SalesForceService;

/**
 * SalesForce class
 *
 * All the class's properties and methods
 *
 * @since 1.0.0
 */
class SalesForceApi {

    public const API_RETRY_LIMIT = 3;
    public const RETRYABLE_CODES = array( 408, 429, 500, 502, 503, 504 );

    /**
     * Search SalesForce contacts/leads by email.
     *
     * @param string $email Contact/Lead email address
     * @return array|WP_Error User's SalesForce ID or WP_Error
     */
    public static function find_user_by_email( string $email, int $retry = 0 ): array|WP_Error {
        if ( self::API_RETRY_LIMIT <= $retry ) {
            return new \WP_Error( 'max_retries_reached', __( 'Maximum retires reached', 'rtahina-salesforce-connector' ), array( 'status' => 500 ) );
        }

        if ( ! filter_var( $email, FILTER_VALIDATE_EMAIL ) ) {
            return new \WP_Error( 'invalide_email', __( 'Invalide email address', 'rtahina-salesforce-connector' ), array( 'status' => 422 ) );
        }

        $token_info = SalesForceService::get_token();

        if ( false === $token_info ) {
            return new \WP_Error( 'invalide_json_format', __( 'Invalide JSON format response', 'rtahina-salesforce-connector' ), array( 'status' => 500 ) );
        }

        $headers = array(
            'Content-Type'  => 'application/x-www-form-urlencoded',
            'Accept'        => 'application/json',
            'Authorization' => 'Bearer ' . $token_info->access_token,
        );

        $path = '/services/data/' . SalesForceService::RTSC_SALESFORCE_API_VERSION . '/search/?q=FIND {"' . $email . '"} IN EMAIL FIELDS RETURNING Lead(Id WHERE IsConverted = FALSE LIMIT 1),Contact(Id LIMIT 1)';

        $stack = HandlerStack::create();
        $stack->push( GuzzleRetryMiddleware::factory() );
        $client = new Client( array( 'handler' => $stack ) );

        $response = $client->request(
            'GET',
            $token_info->instance_url . $path,
            array(
                'http_errors'        => false,
                'max_retry_attempts' => self::API_RETRY_LIMIT,
                'retry_on_status'    => array( 500, 503, 504, 429 ),
                'headers'            => $headers,
            ),
        );

        $body        = (string) $response->getBody();
        $status_code = $response->getStatusCode();
        $response    = json_decode( $body );

        if ( 401 === $status_code ) {
            $refreshed = SalesForceService::refresh_token();
            if ( $refreshed instanceof \WP_Error ) {
                return $refreshed;
            }
            return self::find_user_by_email( $email, $retry++ );
        }

        return $response->searchRecords;
    }

    public static function update_contact_by_id( string $contact_id ): mixed {
        $token_info = SalesForceService::get_token();

        if ( false === $token_info ) {
            return new \WP_Error( 'token_unfound', __( 'The token is not found or your WP website is not yet connected to your SalesForce instance.', 'rtahina-salesforce-connector' ), array( 'status' => 500 ) );
        }

        $params = array(
            'FirstName' => 'Tahx',
            'LastName'  => 'Rax.',
        );

        $headers = array(
            'Accept'        => 'application/json',
            'Authorization' => 'Bearer ' . $token_info->access_token,
        );

        $path = '/services/data/' . SalesForceService::RTSC_SALESFORCE_API_VERSION . '/sobjects/Contact/' . $contact_id;

        $stack = HandlerStack::create();
        $stack->push( GuzzleRetryMiddleware::factory() );
        $client = new Client( array( 'handler' => $stack ) );

        $response = $client->request(
            'PATCH',
            $token_info->instance_url . $path,
            array(
                'http_errors'        => false,
                'max_retry_attempts' => self::API_RETRY_LIMIT,
                'retry_on_status'    => array( 500, 503, 504, 429 ),
                'headers'            => $headers,
                'json'               => $params,
            ),
        );

        $body        = (string) $response->getBody();
        $status_code = $response->getStatusCode();
        $response    = json_decode( $body );

        return array(
            'data' => $response,
            'code' => $status_code,
        );
    }
}
