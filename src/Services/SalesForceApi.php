<?php
/**
 * SalesForce Connector File
 *
 * @package RTahina_SalesForce_Connector
 */

namespace RTahina\SalesforceConnector\Services;

use RTahina\SalesforceConnector\Services\SalesForce as SalesForceService;
use WP_Error;

/**
 * SalesForceApi class
 *
 * Calls to the SalesForce REST API.
 *
 * @since 1.0.0
 */
class SalesForceApi {

    /**
     * SObjects this plugin is allowed to update.
     */
    public const UPDATABLE_SOBJECTS = array( 'Contact', 'Lead' );

    /**
     * Search SalesForce contacts/leads by email.
     *
     * @param string $email Contact/Lead email address.
     * @return array<int, array{id: string, type: string}>|WP_Error Matching records (possibly empty) or WP_Error.
     */
    public static function find_user_by_email( string $email ): array|WP_Error {
        if ( ! is_email( $email ) ) {
            return new WP_Error( 'rtsc_invalid_email', __( 'Invalid email address.', 'rtahina-salesforce-connector' ), array( 'status' => 422 ) );
        }

        $sosl = sprintf(
            'FIND {"%s"} IN EMAIL FIELDS RETURNING Lead(Id WHERE IsConverted = false LIMIT 1), Contact(Id LIMIT 1)',
            self::escape_sosl( $email )
        );

        // Guzzle URL-encodes the query, so characters such as "+" in an email survive.
        $result = self::request( 'GET', '/search/', array( 'query' => array( 'q' => $sosl ) ) );

        if ( is_wp_error( $result ) ) {
            return $result;
        }

        $records = is_array( $result['data'] ) ? ( $result['data']['searchRecords'] ?? null ) : null;

        if ( ! is_array( $records ) ) {
            $error = SalesForceHttp::to_wp_error( $result['status'], $result['data'] );
            SalesForceHttp::log( $error );
            return $error;
        }

        $found = array();
        foreach ( $records as $record ) {
            if ( isset( $record['Id'], $record['attributes']['type'] ) ) {
                $found[] = array(
                    'id'   => (string) $record['Id'],
                    'type' => (string) $record['attributes']['type'],
                );
            }
        }

        return $found;
    }

    /**
     * Records a contact form submission on a Contact or Lead.
     *
     * Sets the custom Date/Time field chosen in the settings (by default
     * Website_Contact_Form__c) to the submission time, in UTC. The field must
     * exist on the SObject in SalesForce: otherwise SalesForce answers with an
     * INVALID_FIELD error, which is returned and logged.
     *
     * @param string   $record_id SalesForce record ID.
     * @param string   $sobject   SObject type: Contact or Lead.
     * @param int|null $timestamp Submission time as a Unix timestamp, null for now.
     * @return array{status: int, data: mixed, headers: array<string, string[]>}|WP_Error
     */
    public static function update_contact_by_id( string $record_id, string $sobject = 'Contact', ?int $timestamp = null ): array|WP_Error {
        if ( ! in_array( $sobject, self::UPDATABLE_SOBJECTS, true ) ) {
            return new WP_Error( 'rtsc_invalid_sobject', __( 'This SalesForce record type cannot be updated.', 'rtahina-salesforce-connector' ), array( 'status' => 422 ) );
        }

        // SalesForce IDs are 15 or 18 alphanumeric characters; this also keeps the URL path safe.
        if ( ! preg_match( '/^[a-zA-Z0-9]{15}(?:[a-zA-Z0-9]{3})?$/', $record_id ) ) {
            return new WP_Error( 'rtsc_invalid_record_id', __( 'Invalid SalesForce record ID.', 'rtahina-salesforce-connector' ), array( 'status' => 422 ) );
        }

        $field = ( new SalesForceService() )->get_config()->contact_form_field;

        $params = array(
            // ISO 8601 in UTC, the format of SalesForce Date/Time fields.
            $field => gmdate( 'Y-m-d\TH:i:s\Z', $timestamp ?? time() ),
        );

        // Success is "204 No Content": check the status, not the body.
        return self::request( 'PATCH', '/sobjects/' . $sobject . '/' . $record_id, array( 'json' => $params ) );
    }

    /**
     * Sends an authenticated request to the REST API.
     *
     * On a 401 (expired session) the token is refreshed and the request is
     * retried exactly once.
     *
     * @param string               $method  HTTP method.
     * @param string               $path    Path after /services/data/{version}, starting with "/".
     * @param array<string, mixed> $options Guzzle request options.
     * @return array{status: int, data: mixed, headers: array<string, string[]>}|WP_Error
     */
    private static function request( string $method, string $path, array $options = array() ): array|WP_Error {
        $token = SalesForceService::get_token();

        if ( false === $token ) {
            $token = SalesForceService::refresh_token(); // Returns a "not connected" error when there is nothing to refresh.
            if ( is_wp_error( $token ) ) {
                return $token;
            }
        }

        $result = self::send_with_token( $token->instance_url, $token->access_token, $method, $path, $options );

        if ( ! is_wp_error( $result ) || 401 !== SalesForceHttp::status_of( $result ) ) {
            return $result;
        }

        $token = SalesForceService::refresh_token();

        if ( is_wp_error( $token ) ) {
            return $token;
        }

        return self::send_with_token( $token->instance_url, $token->access_token, $method, $path, $options );
    }

    /**
     * Sends a request with the given access token.
     *
     * @param string               $instance_url SalesForce instance URL.
     * @param string               $access_token Access token.
     * @param string               $method       HTTP method.
     * @param string               $path         Path after /services/data/{version}.
     * @param array<string, mixed> $options      Guzzle request options.
     * @return array{status: int, data: mixed, headers: array<string, string[]>}|WP_Error
     */
    private static function send_with_token( string $instance_url, string $access_token, string $method, string $path, array $options ): array|WP_Error {
        $options['headers'] = array_merge(
            $options['headers'] ?? array(),
            array( 'Authorization' => 'Bearer ' . $access_token )
        );

        $url = $instance_url . '/services/data/' . SalesForceService::RTSC_SALESFORCE_API_VERSION . $path;

        return SalesForceHttp::send( $method, $url, $options );
    }

    /**
     * Escapes SOSL reserved characters in a search term.
     *
     * @param string $term Search term.
     * @return string
     */
    private static function escape_sosl( string $term ): string {
        return (string) preg_replace( '/([?&|!{}\[\]()^~*:\\\\"\'+\-])/', '\\\\$1', $term );
    }
}
