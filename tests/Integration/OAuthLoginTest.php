<?php
/**
 * OAuth login feature tests: login start, state (CSRF) and PKCE checks on the callback.
 *
 * @package RTahina_SalesForce_Connector
 */

namespace RTahina\SalesforceConnector\Tests\Integration;

use RTahina\SalesforceConnector\Hooks\SalesForceCallbackHook;
use RTahina\SalesforceConnector\Hooks\SalesForceLoginHook;
use RTahina\SalesforceConnector\Services\SalesForce;
use RTahina\SalesforceConnector\Services\SalesForceLoginSession;

/**
 * From the "Login to SalesForce" link to the saved token.
 *
 * @covers \RTahina\SalesforceConnector\Hooks\SalesForceLoginHook
 * @covers \RTahina\SalesforceConnector\Hooks\SalesForceCallbackHook
 * @covers \RTahina\SalesforceConnector\Services\SalesForceLoginSession
 */
final class OAuthLoginTest extends \WP_UnitTestCase {

    use ConnectsToSalesForce;

    /**
     * Administrator ID.
     *
     * @var int
     */
    private int $admin_id;

    /**
     * Set up.
     */
    public function set_up(): void {
        parent::set_up();
        $this->set_up_salesforce();
        $this->admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
        wp_set_current_user( $this->admin_id );
    }

    /**
     * Tear down.
     */
    public function tear_down(): void {
        $this->tear_down_salesforce();
        parent::tear_down();
    }

    /**
     * Starts a login as the current user and returns the parameters sent to SalesForce.
     *
     * @return array<string, string>
     */
    private function start_login(): array {
        $url = SalesForceLoginHook::prepare_login();
        $this->assertIsString( $url );

        parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
        return $query;
    }

    /*
     * Login start.
     */

    /**
     * Each login gets a random state and a PKCE challenge derived from a stored verifier.
     */
    public function test_login_url_carries_a_random_state_and_pkce_challenge(): void {
        $first  = $this->start_login();
        $stored = get_transient( SalesForceLoginSession::TRANSIENT_PREFIX . $this->admin_id );
        $second = $this->start_login();

        $this->assertNotSame( RTSC_SALESFORCE_CALLBACK, $first['state'] );
        $this->assertGreaterThanOrEqual( 32, strlen( $first['state'] ) );
        $this->assertNotSame( $first['state'], $second['state'] );
        $this->assertNotSame( $first['code_challenge'], $second['code_challenge'] );

        $this->assertSame( $first['state'], $stored['state'] );
        $this->assertSame( SalesForceLoginSession::code_challenge( $stored['code_verifier'] ), $first['code_challenge'] );
        $this->assertMatchesRegularExpression( '/^[A-Za-z0-9\-_]{43,128}$/', $stored['code_verifier'] );
        $this->assertSame( 'S256', $first['code_challenge_method'] );
    }

    /**
     * S256 challenge (RFC 7636): unpadded base64url of the verifier's raw SHA-256.
     */
    public function test_code_challenge_is_base64url_sha256(): void {
        $verifier  = 'a-verifier_with~chars.0123456789abcdefghijklmnop';
        $challenge = SalesForceLoginSession::code_challenge( $verifier );

        $this->assertMatchesRegularExpression( '/^[A-Za-z0-9\-_]{43}$/', $challenge );
        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decoding the challenge.
        $this->assertSame( hash( 'sha256', $verifier, true ), base64_decode( strtr( $challenge, '-_', '+/' ) . '=' ) );
    }

    /**
     * Only administrators can start a login.
     */
    public function test_login_requires_capability(): void {
        wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

        $this->assertSame( 'rtsc_sf_forbidden', SalesForceLoginHook::prepare_login()->get_error_code() );
    }

    /**
     * No client ID/secret: no login attempt.
     */
    public function test_login_requires_client_credentials(): void {
        delete_option( SalesForce::RTSC_CONFIG_OPTION );

        $this->assertSame( 'rtsc_sf_missing_config', SalesForceLoginHook::prepare_login()->get_error_code() );
        $this->assertFalse( get_transient( SalesForceLoginSession::TRANSIENT_PREFIX . $this->admin_id ) );
    }

    /**
     * The link is nonce-protected and points to admin-post.php.
     */
    public function test_login_link_has_a_nonce(): void {
        parse_str( (string) wp_parse_url( SalesForceLoginHook::url(), PHP_URL_QUERY ), $query );

        $this->assertSame( SalesForceLoginHook::ACTION, $query['action'] );
        $this->assertSame( 1, wp_verify_nonce( $query['_wpnonce'], SalesForceLoginHook::ACTION ) );
    }

    /*
     * Callback.
     */

    /**
     * A valid callback sends the stored verifier and saves the token.
     */
    public function test_callback_exchanges_the_code_with_the_stored_verifier(): void {
        $login  = $this->start_login();
        $stored = get_transient( SalesForceLoginSession::TRANSIENT_PREFIX . $this->admin_id );
        $this->fake_responses( array( self::token_response() ) );

        $result = SalesForceCallbackHook::process_callback(
            array(
                'code'  => 'auth-code',
                'state' => $login['state'],
            )
        );

        $this->assertTrue( $result );
        $this->assertSame( 'new-access-token', SalesForce::get_token()->access_token );
        $this->assertSame( $stored['code_verifier'], $this->form_of( 0 )['code_verifier'] );
        $this->assertSame( 'auth-code', $this->form_of( 0 )['code'] );
    }

    /**
     * A state can only be used once.
     */
    public function test_callback_state_is_single_use(): void {
        $login = $this->start_login();
        $this->fake_responses( array( self::token_response() ) );
        $params = array(
            'code'  => 'auth-code',
            'state' => $login['state'],
        );

        SalesForceCallbackHook::process_callback( $params );
        $replay = SalesForceCallbackHook::process_callback( $params );

        $this->assertSame( 'rtsc_sf_invalid_state', $replay->get_error_code() );
        $this->assertCount( 1, $this->sent_requests );
    }

    /**
     * Forged or missing states never reach SalesForce nor save a token.
     *
     * @dataProvider forged_states
     *
     * @param string|null $state State sent to the callback, null to omit it.
     */
    public function test_callback_rejects_forged_states( ?string $state ): void {
        $this->start_login();
        $this->fake_responses( array() );

        $params = array( 'code' => 'attacker-code' );
        if ( null !== $state ) {
            $params['state'] = $state;
        }

        $this->assertSame( 'rtsc_sf_invalid_state', SalesForceCallbackHook::process_callback( $params )->get_error_code() );
        $this->assertCount( 0, $this->sent_requests );
        $this->assertFalse( SalesForce::get_token() );
    }

    /**
     * States an attacker could send.
     *
     * @return array<string, array{string|null}>
     */
    public static function forged_states(): array {
        return array(
            'missing'               => array( null ),
            'empty'                 => array( '' ),
            'wrong'                 => array( 'not-the-state' ),
            'former constant state' => array( RTSC_SALESFORCE_CALLBACK ),
        );
    }

    /**
     * Without a login attempt (never started or expired), the callback is rejected.
     */
    public function test_callback_without_login_attempt_is_rejected(): void {
        $this->fake_responses( array() );

        $result = SalesForceCallbackHook::process_callback(
            array(
                'code'  => 'auth-code',
                'state' => 'anything',
            )
        );

        $this->assertSame( 'rtsc_sf_invalid_state', $result->get_error_code() );
        $this->assertCount( 0, $this->sent_requests );
    }

    /**
     * A state started by another admin cannot be used.
     */
    public function test_callback_rejects_another_users_state(): void {
        $login = $this->start_login();
        wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
        $this->fake_responses( array() );

        $result = SalesForceCallbackHook::process_callback(
            array(
                'code'  => 'auth-code',
                'state' => $login['state'],
            )
        );

        $this->assertSame( 'rtsc_sf_invalid_state', $result->get_error_code() );
        $this->assertCount( 0, $this->sent_requests );
    }

    /**
     * Users who cannot manage the plugin cannot connect the site.
     *
     * @dataProvider unprivileged_roles
     *
     * @param string $role Role of the visitor, empty for logged out.
     */
    public function test_callback_requires_capability( string $role ): void {
        $this->start_login();
        wp_set_current_user( '' === $role ? 0 : self::factory()->user->create( array( 'role' => $role ) ) );
        $this->fake_responses( array() );

        $result = SalesForceCallbackHook::process_callback( array( 'code' => 'attacker-code' ) );

        $this->assertSame( 'rtsc_sf_forbidden', $result->get_error_code() );
        $this->assertCount( 0, $this->sent_requests );
        $this->assertFalse( SalesForce::get_token() );
    }

    /**
     * Roles without manage_options.
     *
     * @return array<string, array{string}>
     */
    public static function unprivileged_roles(): array {
        return array(
            'logged out' => array( '' ),
            'subscriber' => array( 'subscriber' ),
            'editor'     => array( 'editor' ),
        );
    }

    /**
     * When the admin refuses access, SalesForce sends an error: no HTTP call, attempt consumed.
     */
    public function test_callback_reports_refused_access(): void {
        $login = $this->start_login();
        $this->fake_responses( array() );

        $result = SalesForceCallbackHook::process_callback(
            array(
                'error'             => 'access_denied',
                'error_description' => '<b>Injected text</b>',
                'state'             => $login['state'],
            )
        );

        $this->assertSame( 'rtsc_sf_login_refused', $result->get_error_code() );
        $this->assertStringContainsString( 'access_denied', $result->get_error_message() );
        $this->assertStringNotContainsString( 'Injected', $result->get_error_message() );
        $this->assertCount( 0, $this->sent_requests );
        $this->assertFalse( get_transient( SalesForceLoginSession::TRANSIENT_PREFIX . $this->admin_id ) );
    }

    /**
     * A forged error link cannot show a message: the state is checked first.
     */
    public function test_callback_error_requires_a_valid_state(): void {
        $this->start_login();

        $result = SalesForceCallbackHook::process_callback( array( 'error' => 'access_denied' ) );

        $this->assertSame( 'rtsc_sf_invalid_state', $result->get_error_code() );
    }

    /**
     * Valid state but no code.
     */
    public function test_callback_requires_a_code(): void {
        $login = $this->start_login();
        $this->fake_responses( array() );

        $result = SalesForceCallbackHook::process_callback( array( 'state' => $login['state'] ) );

        $this->assertSame( 'rtsc_sf_missing_code', $result->get_error_code() );
        $this->assertCount( 0, $this->sent_requests );
    }

    /**
     * SalesForce errors from the code exchange are returned.
     */
    public function test_callback_returns_token_errors(): void {
        $login = $this->start_login();
        $this->fake_responses(
            array(
                self::json_response(
                    400,
                    array(
                        'error'             => 'invalid_grant',
                        'error_description' => 'invalid code verifier',
                    )
                ),
            )
        );

        $result = SalesForceCallbackHook::process_callback(
            array(
                'code'  => 'auth-code',
                'state' => $login['state'],
            )
        );

        $this->assertSame( 'rtsc_sf_invalid_grant', $result->get_error_code() );
        $this->assertFalse( SalesForce::get_token() );
    }
}
