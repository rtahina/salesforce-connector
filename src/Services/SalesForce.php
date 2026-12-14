<?php
/**
 * SalesForce Connector File
 *
 * @package RTahina_SalesForce_Connector
 */

namespace RTahina\SalesforceConnector\Services;

use RTahina\SalesforceConnector\DTOs\SalesForceConfig;
use RTahina\SalesforceConnector\DTOs\SalesForceToken;
use WP_Error;

/**
 * SalesForce class
 *
 * OAuth connection to SalesForce: login URL, token exchange, refresh and revoke.
 *
 * @since 1.0.0
 */
class SalesForce {

    protected const RTSC_TOKEN_OPTION        = '_rtsc_salesforce_token';
    public const RTSC_SALESFORCE_API_VERSION = 'v57.0';

    /**
     * Settings option: a plain array, not autoloaded.
     */
    public const RTSC_CONFIG_OPTION = '_rtsc_salesforce_settings';

    /**
     * Settings saved by versions up to 0.2.0, as a serialized SalesForceConfig
     * object that the current class can no longer unserialize. Only read raw,
     * by migrate_legacy_config(), then deleted.
     */
    public const RTSC_LEGACY_CONFIG_OPTION = '_rtsc_salesforce_config';

    /**
     * Saves the token.
     *
     * Stored as an array (not a serialized object) and not autoloaded, so the
     * secrets are only loaded when needed.
     *
     * @param SalesForceToken $token The token to save.
     * @return void
     */
    public static function save_token( SalesForceToken $token ): void {
        update_option( self::RTSC_TOKEN_OPTION, $token->to_array(), false );
    }

    /**
     * Deletes the stored token, which disconnects the site from SalesForce.
     *
     * @return void
     */
    public static function clear_token(): void {
        delete_option( self::RTSC_TOKEN_OPTION );
    }

    /**
     * Gets the stored token.
     *
     * @return SalesForceToken|false The token, or false when the site is not connected.
     */
    public static function get_token(): SalesForceToken|false {
        $stored = get_option( self::RTSC_TOKEN_OPTION );

        if ( $stored instanceof SalesForceToken ) { // Stored by earlier versions as an object.
            $token = $stored;
        } elseif ( is_array( $stored ) ) {
            $token = SalesForceToken::from_array( $stored );
        } else {
            return false;
        }

        if ( '' === $token->access_token || '' === $token->instance_url ) {
            return false;
        }

        return $token;
    }

    /**
     * Gets the stored token (used by the settings page).
     *
     * @return SalesForceToken|false
     */
    public function get_token_info(): SalesForceToken|false {
        return self::get_token();
    }

    /**
     * Exchanges an authorization code for a token and saves it.
     *
     * @param string $code          Authorization code received on the callback URL.
     * @param string $code_verifier PKCE verifier of the login attempt, from SalesForceLoginSession::consume().
     * @return SalesForceToken|WP_Error
     */
    public static function request_token( string $code, string $code_verifier ): SalesForceToken|WP_Error {
        $config = ( new self() )->get_config();

        if ( ! $config->has_credentials() ) {
            return self::missing_config_error();
        }

        $result = SalesForceHttp::send(
            'POST',
            $config->oauth_url( 'token' ),
            array(
                // An authorization code can only be used once: never replay this call.
                'retry_enabled' => false,
                'form_params'   => array(
                    'grant_type'    => 'authorization_code',
                    'code'          => $code,
                    'client_id'     => $config->client_id,
                    'client_secret' => $config->client_secret,
                    'redirect_uri'  => RTSC_SALESFORCE_CALLBACK,
                    'code_verifier' => $code_verifier,
                ),
            )
        );

        if ( is_wp_error( $result ) ) {
            return $result;
        }

        $token = self::token_from_response( $result['data'] );

        if ( is_wp_error( $token ) ) {
            return $token;
        }

        self::save_token( $token );

        return $token;
    }

    /**
     * Gets a new access token with the stored refresh token.
     *
     * When SalesForce rejects the refresh token (invalid_grant: expired, revoked
     * or the user lost access) the stored token is deleted, so the settings page
     * asks the admin to log in again.
     *
     * @return SalesForceToken|WP_Error
     */
    public static function refresh_token(): SalesForceToken|WP_Error {
        $current = self::get_token();

        if ( false === $current || '' === $current->refresh_token ) {
            return self::not_connected_error();
        }

        $config = ( new self() )->get_config();

        if ( ! $config->has_credentials() ) {
            return self::missing_config_error();
        }

        $result = SalesForceHttp::send(
            'POST',
            $config->oauth_url( 'token' ),
            array(
                'form_params' => array(
                    'grant_type'    => 'refresh_token',
                    'refresh_token' => $current->refresh_token,
                    'client_id'     => $config->client_id,
                    'client_secret' => $config->client_secret,
                ),
            )
        );

        if ( is_wp_error( $result ) ) {
            if ( 'rtsc_sf_invalid_grant' === $result->get_error_code() ) {
                self::clear_token();
            }
            return $result;
        }

        $data = is_array( $result['data'] ) ? $result['data'] : array();

        // SalesForce only sends a refresh token when rotation is enabled: keep the current one otherwise.
        $data += array(
            'refresh_token' => $current->refresh_token,
            'instance_url'  => $current->instance_url,
        );

        $token = self::token_from_response( $data );

        if ( is_wp_error( $token ) ) {
            return $token;
        }

        self::save_token( $token );

        return $token;
    }

    /**
     * Revokes the token on SalesForce and deletes it locally.
     *
     * @return bool True when the site is disconnected.
     */
    public static function revoke(): bool {
        $token = self::get_token();

        if ( false === $token ) {
            self::clear_token();
            return true;
        }

        // Revoking the refresh token also revokes the access tokens issued with it.
        $result = SalesForceHttp::send(
            'POST',
            $token->instance_url . '/services/oauth2/revoke',
            array(
                'form_params' => array(
                    'token' => '' !== $token->refresh_token ? $token->refresh_token : $token->access_token,
                ),
            )
        );

        // A 400 means SalesForce no longer knows the token: it is already invalid.
        if ( ! is_wp_error( $result ) || 400 === SalesForceHttp::status_of( $result ) ) {
            self::clear_token();
            return true;
        }

        return false;
    }

    /**
     * Builds the SalesForce login URL for one login attempt.
     *
     * @param string $state          Random state from SalesForceLoginSession::start().
     * @param string $code_challenge PKCE challenge from SalesForceLoginSession::start().
     * @return string
     */
    public function login_url( string $state, string $code_challenge ): string {
        $config = $this->get_config();

        $params = array(
            'response_type'         => 'code',
            'state'                 => $state,
            'client_id'             => $config->client_id,
            'redirect_uri'          => RTSC_SALESFORCE_CALLBACK,
            'scope'                 => 'api refresh_token',
            'code_challenge_method' => 'S256',
            'code_challenge'        => $code_challenge,
        );

        return $config->oauth_url( 'authorize' ) . '?' . http_build_query( $params, '', '&', PHP_QUERY_RFC3986 );
    }

    /**
     * Checks whether a string is a JSON object or array.
     *
     * @param string $str_json The string to check.
     * @return bool
     */
    public static function isJSON( string $str_json ): bool {
        return is_array( json_decode( $str_json, true ) );
    }

    /**
     * Saves the SalesForce settings.
     *
     * Stored as an array and not autoloaded: the client secret is only loaded
     * when needed. Nothing is written when the settings did not change.
     *
     * @param SalesForceConfig $config SalesForce settings.
     * @return bool True when the stored settings match $config.
     */
    public function save_config( SalesForceConfig $config ): bool {
        $value = $config->to_array();

        if ( get_option( self::RTSC_CONFIG_OPTION ) === $value ) {
            return true;
        }

        return update_option( self::RTSC_CONFIG_OPTION, $value, false );
    }

    /**
     * Gets the SalesForce settings, with defaults when none are saved.
     *
     * @return SalesForceConfig
     */
    public function get_config(): SalesForceConfig {
        $stored = get_option( self::RTSC_CONFIG_OPTION );

        if ( is_array( $stored ) ) {
            return SalesForceConfig::from_array( $stored );
        }

        return self::migrate_legacy_config() ?? new SalesForceConfig();
    }

    /**
     * Moves settings saved by earlier versions to the current option.
     *
     * The legacy value is a serialized object of an older SalesForceConfig
     * shape: get_option() would fail to unserialize it. It is read raw and
     * unserialized without allowing any class, then deleted.
     *
     * @return SalesForceConfig|null The migrated settings, or null when there are none.
     */
    private static function migrate_legacy_config(): ?SalesForceConfig {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- get_option() cannot read this value safely; runs once.
        $raw = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", self::RTSC_LEGACY_CONFIG_OPTION ) );

        if ( ! is_string( $raw ) ) {
            return null;
        }

        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize, WordPress.PHP.NoSilencedErrors.Discouraged -- No class allowed: legacy objects become __PHP_Incomplete_Class.
        $legacy = is_serialized( $raw ) ? @unserialize( $raw, array( 'allowed_classes' => false ) ) : false;
        $data   = is_object( $legacy ) || is_array( $legacy ) ? (array) $legacy : array();
        $config = SalesForceConfig::from_array(
            array(
                'client_id'     => $data['client_id'] ?? '',
                'client_secret' => $data['client_secret'] ?? '',
            )
        );

        ( new self() )->save_config( $config );
        delete_option( self::RTSC_LEGACY_CONFIG_OPTION );

        return $config;
    }

    /**
     * Validates a token endpoint response and builds the token.
     *
     * @param mixed $data Decoded token response.
     * @return SalesForceToken|WP_Error
     */
    private static function token_from_response( mixed $data ): SalesForceToken|WP_Error {
        if ( ! is_array( $data ) || empty( $data['access_token'] ) || empty( $data['instance_url'] ) ) {
            $error = new WP_Error(
                'rtsc_sf_invalid_token_response',
                __( 'SalesForce did not return a usable access token.', 'rtahina-salesforce-connector' ),
                array( 'status' => 502 )
            );
            SalesForceHttp::log( $error );
            return $error;
        }

        return SalesForceToken::from_array( $data );
    }

    /**
     * Error returned when the site is not connected to SalesForce.
     *
     * @return WP_Error
     */
    private static function not_connected_error(): WP_Error {
        return new WP_Error(
            'rtsc_sf_not_connected',
            __( 'This website is not connected to SalesForce. Log in to SalesForce from the plugin settings.', 'rtahina-salesforce-connector' ),
            array( 'status' => 503 )
        );
    }

    /**
     * Error returned when the client ID or secret is missing.
     *
     * @return WP_Error
     */
    private static function missing_config_error(): WP_Error {
        return new WP_Error(
            'rtsc_sf_missing_config',
            __( 'The SalesForce client ID and secret are not set.', 'rtahina-salesforce-connector' ),
            array( 'status' => 503 )
        );
    }
}
