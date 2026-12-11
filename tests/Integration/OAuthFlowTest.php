<?php
/**
 * OAuth flow feature tests: code exchange, refresh and revoke.
 *
 * @package RTahina_SalesForce_Connector
 */

namespace RTahina\SalesforceConnector\Tests\Integration;

use GuzzleHttp\Psr7\Response;
use RTahina\SalesforceConnector\DTOs\SalesForceToken;
use RTahina\SalesforceConnector\Services\SalesForce;

/**
 * Authorization code exchange, token refresh, revoke and login URL.
 *
 * @covers \RTahina\SalesforceConnector\Services\SalesForce
 */
final class OAuthFlowTest extends \WP_UnitTestCase {

    use ConnectsToSalesForce;

    /**
     * Set up.
     */
    public function set_up(): void {
        parent::set_up();
        $this->set_up_salesforce();
    }

    /**
     * Tear down.
     */
    public function tear_down(): void {
        $this->tear_down_salesforce();
        parent::tear_down();
    }

    /*
     * Authorization code exchange.
     */

    /**
     * A successful exchange saves the token and sends the PKCE verifier.
     */
    public function test_request_token_saves_the_token(): void {
        $this->fake_responses( array( self::token_response( array( 'refresh_token' => 'first-refresh-token' ) ) ) );

        $token = SalesForce::request_token( 'auth-code', 'verifier' );

        $this->assertInstanceOf( SalesForceToken::class, $token );
        $this->assertSame( 'first-refresh-token', SalesForce::get_token()->refresh_token );

        $request = $this->sent_requests[0];
        $this->assertSame( 'https://login.salesforce.com/services/oauth2/token', (string) $request->getUri() );
        $this->assertSame(
            array(
                'grant_type'    => 'authorization_code',
                'code'          => 'auth-code',
                'client_id'     => 'client-id',
                'client_secret' => 'client-secret',
                'redirect_uri'  => RTSC_SALESFORCE_CALLBACK,
                'code_verifier' => 'verifier',
            ),
            $this->form_of( 0 )
        );
    }

    /**
     * Without the refresh_token scope SalesForce sends no refresh token: no TypeError.
     */
    public function test_request_token_accepts_a_response_without_refresh_token(): void {
        $this->fake_responses( array( self::token_response() ) );

        $token = SalesForce::request_token( 'auth-code', 'verifier' );

        $this->assertInstanceOf( SalesForceToken::class, $token );
        $this->assertSame( '', $token->refresh_token );
    }

    /**
     * An authorization code can only be used once: a failed exchange is not replayed.
     */
    public function test_request_token_is_never_retried(): void {
        $this->fake_responses( array( new Response( 503 ) ) );

        $result = SalesForce::request_token( 'auth-code', 'verifier' );

        $this->assertWPError( $result );
        $this->assertCount( 1, $this->sent_requests );
        $this->assertFalse( SalesForce::get_token() );
    }

    /**
     * OAuth errors are returned and nothing is saved.
     */
    public function test_request_token_returns_oauth_errors(): void {
        $this->fake_responses(
            array(
                self::json_response(
                    400,
                    array(
                        'error'             => 'invalid_grant',
                        'error_description' => 'authentication failure',
                    )
                ),
            )
        );

        $result = SalesForce::request_token( 'used-code', 'verifier' );

        $this->assertSame( 'rtsc_sf_invalid_grant', $result->get_error_code() );
        $this->assertSame( 'authentication failure', $result->get_error_message() );
        $this->assertFalse( SalesForce::get_token() );
    }

    /**
     * A 200 without access token is rejected.
     */
    public function test_request_token_rejects_responses_without_access_token(): void {
        $this->fake_responses( array( self::json_response( 200, array( 'instance_url' => 'https://acme.my.salesforce.com' ) ) ) );

        $this->assertSame( 'rtsc_sf_invalid_token_response', SalesForce::request_token( 'auth-code', 'verifier' )->get_error_code() );
        $this->assertFalse( SalesForce::get_token() );
    }

    /**
     * No client ID/secret: no HTTP call.
     */
    public function test_request_token_requires_client_credentials(): void {
        delete_option( SalesForce::RTSC_CONFIG_OPTION );
        $this->fake_responses( array() );

        $this->assertSame( 'rtsc_sf_missing_config', SalesForce::request_token( 'auth-code', 'verifier' )->get_error_code() );
        $this->assertCount( 0, $this->sent_requests );
    }

    /*
     * Refresh.
     */

    /**
     * SalesForce does not return a refresh token on refresh (unless rotation is on): keep the stored one.
     */
    public function test_refresh_token_keeps_the_stored_refresh_token(): void {
        $this->connect();
        $this->fake_responses( array( self::token_response( array( 'access_token' => 'refreshed-access-token' ) ) ) );

        $token = SalesForce::refresh_token();

        $this->assertSame( 'refreshed-access-token', $token->access_token );
        $this->assertSame( 'stored-refresh-token', $token->refresh_token );
        $this->assertSame( 'refreshed-access-token', SalesForce::get_token()->access_token );
        $this->assertSame( 'stored-refresh-token', SalesForce::get_token()->refresh_token );
        $this->assertSame(
            array(
                'grant_type'    => 'refresh_token',
                'refresh_token' => 'stored-refresh-token',
                'client_id'     => 'client-id',
                'client_secret' => 'client-secret',
            ),
            $this->form_of( 0 )
        );
    }

    /**
     * With refresh token rotation, the new refresh token replaces the old one.
     */
    public function test_refresh_token_saves_a_rotated_refresh_token(): void {
        $this->connect();
        $this->fake_responses( array( self::token_response( array( 'refresh_token' => 'rotated-refresh-token' ) ) ) );

        SalesForce::refresh_token();

        $this->assertSame( 'rotated-refresh-token', SalesForce::get_token()->refresh_token );
    }

    /**
     * An invalid_grant error (refresh token expired or revoked) disconnects the site.
     */
    public function test_refresh_token_disconnects_on_invalid_grant(): void {
        $this->connect();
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

        $result = SalesForce::refresh_token();

        $this->assertSame( 'rtsc_sf_invalid_grant', $result->get_error_code() );
        $this->assertFalse( SalesForce::get_token() );
    }

    /**
     * Other failures (e.g. wrong client secret) keep the token: the admin can fix the config.
     */
    public function test_refresh_token_keeps_the_token_on_other_errors(): void {
        $this->connect();
        $this->fake_responses(
            array(
                self::json_response(
                    400,
                    array(
                        'error'             => 'invalid_client',
                        'error_description' => 'invalid client credentials',
                    )
                ),
            )
        );

        $this->assertSame( 'rtsc_sf_invalid_client', SalesForce::refresh_token()->get_error_code() );
        $this->assertSame( 'stored-access-token', SalesForce::get_token()->access_token );
    }

    /**
     * Nothing to refresh: no HTTP call.
     *
     * @dataProvider unrefreshable_states
     *
     * @param array<string, string>|null $token Stored token, null when not connected.
     */
    public function test_refresh_token_requires_a_refresh_token( ?array $token ): void {
        if ( null !== $token ) {
            $this->connect( $token );
        }
        $this->fake_responses( array() );

        $this->assertSame( 'rtsc_sf_not_connected', SalesForce::refresh_token()->get_error_code() );
        $this->assertCount( 0, $this->sent_requests );
    }

    /**
     * States where refreshing is impossible.
     *
     * @return array<string, array{array<string, string>|null}>
     */
    public static function unrefreshable_states(): array {
        return array(
            'not connected'    => array( null ),
            'no refresh token' => array( array( 'refresh_token' => '' ) ),
        );
    }

    /*
     * Revoke.
     */

    /**
     * Revoking sends the refresh token to the instance and disconnects.
     */
    public function test_revoke_disconnects(): void {
        $this->connect();
        $this->fake_responses( array( new Response( 200 ) ) );

        $this->assertTrue( SalesForce::revoke() );
        $this->assertFalse( SalesForce::get_token() );
        $this->assertSame( 'https://acme.my.salesforce.com/services/oauth2/revoke', (string) $this->sent_requests[0]->getUri() );
        $this->assertSame( array( 'token' => 'stored-refresh-token' ), $this->form_of( 0 ) );
    }

    /**
     * A token SalesForce no longer knows (400) is cleared too.
     */
    public function test_revoke_disconnects_when_the_token_is_already_invalid(): void {
        $this->connect();
        $this->fake_responses( array( self::json_response( 400, array( 'error' => 'invalid_token' ) ) ) );

        $this->assertTrue( SalesForce::revoke() );
        $this->assertFalse( SalesForce::get_token() );
    }

    /**
     * Other failures keep the token so the admin can try again.
     */
    public function test_revoke_keeps_the_token_on_failure(): void {
        $this->connect();
        $this->fake_responses( array( self::json_response( 401, array( 'error' => 'unauthorized' ) ) ) );

        $this->assertFalse( SalesForce::revoke() );
        $this->assertSame( 'stored-access-token', SalesForce::get_token()->access_token );
    }

    /**
     * Without a refresh token, the access token is revoked.
     */
    public function test_revoke_falls_back_to_the_access_token(): void {
        $this->connect( array( 'refresh_token' => '' ) );
        $this->fake_responses( array( new Response( 200 ) ) );

        SalesForce::revoke();

        $this->assertSame( array( 'token' => 'stored-access-token' ), $this->form_of( 0 ) );
    }

    /**
     * Nothing stored: nothing to call, already disconnected.
     */
    public function test_revoke_without_token_succeeds_without_http_call(): void {
        $this->fake_responses( array() );

        $this->assertTrue( SalesForce::revoke() );
        $this->assertCount( 0, $this->sent_requests );
    }

    /*
     * Login URL.
     */

    /**
     * The login URL is properly encoded.
     */
    public function test_login_url_is_encoded(): void {
        $url = ( new SalesForce() )->login_url( 'the/state+', 'challenge' );

        $this->assertStringStartsWith( 'https://login.salesforce.com/services/oauth2/authorize?', $url );

        parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
        $this->assertSame( 'api refresh_token', $query['scope'] );
        $this->assertSame( RTSC_SALESFORCE_CALLBACK, $query['redirect_uri'] );
        $this->assertSame( 'client-id', $query['client_id'] );
        $this->assertSame( 'challenge', $query['code_challenge'] );
        $this->assertSame( 'S256', $query['code_challenge_method'] );
        $this->assertSame( 'the/state+', $query['state'] );
    }
}
