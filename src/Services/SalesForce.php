<?php
/**
 * SalesForce Connector File
 *
 * @package RTahina_SalesForce_Connector
 */

namespace RTahina\SalesforceConnector\Services;

use GuzzleHttp\Client;
use GuzzleHttp\HandlerStack;
use GuzzleRetry\GuzzleRetryMiddleware;
use RTahina\SalesforceConnector\DTOs\SalesForceConfig;
use RTahina\SalesforceConnector\DTOs\SalesForceToken;

/**
 * SalesForce class
 *
 * All the class's properties and methods
 *
 * @since 1.0.0
 */
class SalesForce {

    protected const RTSC_TOKEN_OPTION             = '_rtsc_salesforce_token';
    protected const RTSC_CONFIG_OPTION            = '_rtsc_salesforce_config';
    protected const RTSC_SALESFORCE_AUTH_ENDPOINT = 'https://login.salesforce.com/services/oauth2';
    protected const MAX_RETRY_ATTEMPTS            = 3;
    public const RTSC_SALESFORCE_API_VERSION      = 'v57.0';

    /**
     * Saves the data from Salesforce
     *
     * @param Obj $data JSon format string
     * @return void
     */
    public function save_token( SalesForceToken $data ): void {
        update_option( $this::RTSC_TOKEN_OPTION, $data );
    }

    /**
     * Get token
     *
     * @param string $code Authorization code from Salesforce
     * @return mixed $response Json format response on success or false on failure
     */
    public static function get_token( string $code = '' ): mixed {

        if ( '' !== $code ) { // get initial token.
            return ( new self() )->get_initial_token( $code );
        } else {
            return get_option( self::RTSC_TOKEN_OPTION );
        }
    }

    /**
     * Get inital token
     *
     * @param string $code Authorization code from Salesforce
     * @return string $response Json format response on success or false on failure
     */
    protected function get_initial_token( string $code ): string {
        $config = $this->get_config();
        $params = array(
            'grant_type'    => 'authorization_code',
            'code'          => $code,
            'client_id'     => $config->client_id,
            'client_secret' => $config->client_secret,
            'redirect_uri'  => RTSC_SALESFORCE_CALLBACK,
            'code_verifier' => $config->code_verifier,
        );

        $headers = array(
            'Content-Type' => 'application/x-www-form-urlencoded',
            'Accept'       => 'application/json',
        );

        $stack = HandlerStack::create();
        $stack->push( GuzzleRetryMiddleware::factory() );

        $client = new Client( array( 'handler' => $stack ) );

        $response = $client->request(
            'POST',
            $this::RTSC_SALESFORCE_AUTH_ENDPOINT . '/token',
            array(
                'http_errors'        => false,
                'max_retry_attempts' => self::MAX_RETRY_ATTEMPTS,
                'retry_on_status'    => array( 500, 503, 504, 429 ),
                'headers'            => $headers,
                'form_params'        => $params,
            ),
        );

        $body     = (string) $response->getBody();
        $response = json_decode( $body );

        if ( isset( $response->access_token ) ) {

            $token_data = new SalesForceToken(
                $response->access_token,
                $response->refresh_token,
                $response->signature,
                $response->scope,
                $response->instance_url,
                $response->id,
                $response->token_type,
                $response->issued_at
            );

            $this->save_token( $token_data );
        }

        return $body;
    }

    public function login_url(): string {
        $config = $this->get_config();
        $arr    = array();
        $params = array(
            'response_type'         => 'code',
            'state'                 => RTSC_SALESFORCE_CALLBACK,
            'client_id'             => $config->client_id,
            'redirect_uri'          => RTSC_SALESFORCE_CALLBACK,
            'scope'                 => 'api+refresh_token',
            'code_challenge_method' => 'S256',
            'code_challenge'        => $config->code_challenge,
        );

        foreach ( $params as $key => $val ) {
            $arr[] = $key . '=' . $val;
        }

        $params = '?' . join( '&', $arr );

        $url = $this::RTSC_SALESFORCE_AUTH_ENDPOINT . '/authorize' . $params;

        return $url;
    }

    public function get_token_info(): SalesForceToken|false {
        $token_data = ( new self() )->get_token();

        if ( false === $token_data || '' === $token_data ) {
            return false;
        }
        return $token_data;
    }

    public static function refresh_token(): mixed {

        $token_info = ( new self() )->get_token();

        if ( false === $token_info ) {
            return false;
        }
        $config = ( new self() )->get_config();

        $stack = HandlerStack::create();
        $stack->push( GuzzleRetryMiddleware::factory() );

        $client = new Client( array( 'handler' => $stack ) );

        $headers = array(
            'Content-Type' => 'application/x-www-form-urlencoded',
            'Accept'       => 'application/json',
        );

        $params = array(
            'client_id'     => $config->client_id,
            'client_secret' => $config->client_secret,
            'redirect_uri'  => RTSC_SALESFORCE_CALLBACK,
            'grant_type'    => 'refresh_token',
            'refresh_token' => $token_info->refresh_token,
        );

        $response = $client->request(
            'POST',
            self::RTSC_SALESFORCE_AUTH_ENDPOINT . '/token',
            array(
                'http_errors'        => false,
                'max_retry_attempts' => self::MAX_RETRY_ATTEMPTS,
                'retry_on_status'    => array( 500, 503, 504, 429 ),
                'headers'            => $headers,
                'form_params'        => $params,
            ),
        );

        $body        = (string) $response->getBody();
        $status_code = $response->getStatusCode();
        $json_info   = json_decode( $body );

        if ( 200 !== $status_code ) {
            return new \WP_Error( $json_info->error, $json_info->error_description );
        }

        $token_data = new SalesForceToken(
            $response->access_token,
            $response->refresh_token,
            $response->signature,
            $response->scope,
            $response->instance_url,
            $response->id,
            $response->token_type,
            $response->issued_at
        );

        ( new self() )->save_token( $token_data );

        return $json_info;
    }

    public static function revoke(): bool {

        $token_info = ( new self() )->get_token();

        if ( false === $token_info ) {
            return false;
        }

        $stack = HandlerStack::create();
        $stack->push( GuzzleRetryMiddleware::factory() );

        $client = new Client( array( 'handler' => $stack ) );

        $params = array(
            'token' => $token_info->refresh_token,
        );

        $headers = array(
            'Content-Type' => 'application/x-www-form-urlencoded',
            'Accept'       => 'application/json',
        );

        $endpoint = $token_info->instance_url . '/services/oauth2/revoke';

        $response = $client->request(
            'POST',
            $endpoint,
            array(
                'http_errors'        => false,
                'max_retry_attempts' => self::MAX_RETRY_ATTEMPTS,
                'retry_on_status'    => array( 500, 503, 504, 429 ),
                'headers'            => $headers,
                'form_params'        => $params,
            ),
        );

        $status_code = $response->getStatusCode();

        if ( 200 === $status_code ) {
            ( new self() )->save_token( new SalesForceToken( '' ) );
            return true;
        }

        return false;
    }

    public static function isJSON( string $string ) {
        return is_string( $string ) && is_array( json_decode( $string, true ) ) ? true : false;
    }

    public static function isValidTokenInfo( $token ): bool {
        if ( is_array( $token ) ) {
            if ( isset( $token['access_token'] ) ) {
                if ( trim( $token['access_token'] ) !== '' ) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Saves the salesforce config
     *
     * @param SalesForceConfig $config SalesForce configuration object
     * @return bool
     */
    public function save_config( SalesForceConfig $config ): bool {
        return update_option( $this::RTSC_CONFIG_OPTION, $config );
    }

    /**
     * Gets the salesforce config
     *
     * @return SalesForceConfig|bool
     */
    public function get_config(): SalesForceConfig|bool {
        $config = get_option( $this::RTSC_CONFIG_OPTION );

        if ( false === $config ) {
            return new SalesForceConfig();
        }

        return $config;
    }
}
