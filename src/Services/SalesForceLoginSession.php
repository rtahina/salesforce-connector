<?php
/**
 * SalesForce login session File
 *
 * @package RTahina_SalesForce_Connector
 */

namespace RTahina\SalesforceConnector\Services;

use WP_Error;

/**
 * SalesForceLoginSession class
 *
 * One OAuth login attempt: a random `state` (CSRF protection) and a PKCE code
 * verifier, both generated per login and stored for the user who started it.
 * The callback consumes them once: a second use, another user's state or an
 * expired attempt is rejected.
 *
 * @since 1.0.0
 */
final class SalesForceLoginSession {

    /**
     * Transient prefix, followed by the user ID.
     */
    public const TRANSIENT_PREFIX = 'rtsc_sf_login_';

    /**
     * How long the admin has to log in on SalesForce, in seconds.
     */
    public const TTL = 10 * MINUTE_IN_SECONDS;

    /**
     * Starts a login attempt for a user, replacing any unfinished one.
     *
     * @param int $user_id The user who starts the login.
     * @return array{state: string, code_challenge: string}
     */
    public static function start( int $user_id ): array {
        $state    = self::random_string( 32 );
        $verifier = self::random_string( 64 ); // Encoded to 86 characters: PKCE allows 43 to 128.

        set_transient(
            self::TRANSIENT_PREFIX . $user_id,
            array(
                'state'         => $state,
                'code_verifier' => $verifier,
            ),
            self::TTL
        );

        return array(
            'state'          => $state,
            'code_challenge' => self::code_challenge( $verifier ),
        );
    }

    /**
     * Checks the state returned by SalesForce and returns the code verifier.
     *
     * The attempt is deleted whatever the result, so a state is never accepted twice.
     *
     * @param int    $user_id The user who receives the callback.
     * @param string $state   The state returned by SalesForce.
     * @return string|WP_Error The code verifier, or an error when the state does not match.
     */
    public static function consume( int $user_id, string $state ): string|WP_Error {
        $stored = get_transient( self::TRANSIENT_PREFIX . $user_id );
        delete_transient( self::TRANSIENT_PREFIX . $user_id );

        if (
            ! is_array( $stored )
            || ! isset( $stored['state'], $stored['code_verifier'] )
            || ! is_string( $stored['state'] )
            || ! is_string( $stored['code_verifier'] )
            || '' === $state
            || ! hash_equals( $stored['state'], $state )
        ) {
            return new WP_Error(
                'rtsc_sf_invalid_state',
                __( 'The SalesForce login could not be verified or has expired. Please log in again.', 'rtahina-salesforce-connector' ),
                array( 'status' => 403 )
            );
        }

        return $stored['code_verifier'];
    }

    /**
     * Builds the S256 PKCE code challenge of a verifier.
     *
     * @param string $verifier Code verifier.
     * @return string
     */
    public static function code_challenge( string $verifier ): string {
        return self::base64url( hash( 'sha256', $verifier, true ) );
    }

    /**
     * Generates a URL-safe random string from cryptographically secure bytes.
     *
     * @param int $bytes Number of random bytes.
     * @return string
     */
    private static function random_string( int $bytes ): string {
        return self::base64url( random_bytes( $bytes ) );
    }

    /**
     * Base64url encoding without padding (RFC 7636).
     *
     * @param string $data Raw data.
     * @return string
     */
    private static function base64url( string $data ): string {
        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- PKCE requires base64url.
        return rtrim( strtr( base64_encode( $data ), '+/', '-_' ), '=' );
    }
}
