<?php
/**
 * Admin settings page feature tests.
 *
 * @package RTahina_SalesForce_Connector
 */

namespace RTahina\SalesforceConnector\Tests\Integration;

use GuzzleHttp\Psr7\Response;
use RTahina\SalesforceConnector\Hooks\AdminMenuHooks;
use RTahina\SalesforceConnector\Hooks\AdminNoticesHook;
use RTahina\SalesforceConnector\Hooks\RevokeSalesForceHook;
use RTahina\SalesforceConnector\Hooks\SaveSalesForceConfigHook;
use RTahina\SalesforceConnector\Services\SalesForce;

/**
 * Settings page rendering, form wiring, revoke and admin notices.
 *
 * @covers \RTahina\SalesforceConnector\Hooks\AdminMenuHooks
 * @covers \RTahina\SalesforceConnector\Hooks\AdminNoticesHook
 * @covers \RTahina\SalesforceConnector\Hooks\RevokeSalesForceHook
 */
final class AdminPageTest extends \WP_UnitTestCase {

    use ConnectsToSalesForce;

    /**
     * Set up.
     */
    public function set_up(): void {
        parent::set_up();
        $this->set_up_salesforce();
        wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
        $GLOBALS['title'] = 'SalesForce Connector';
    }

    /**
     * Tear down.
     */
    public function tear_down(): void {
        $this->tear_down_salesforce();
        unset( $GLOBALS['title'], $GLOBALS['current_screen'] );
        $_GET = array();
        parent::tear_down();
    }

    /**
     * Renders a tab of the settings page.
     *
     * @param string $tab Tab.
     * @return string
     */
    private function render( string $tab = 'connect' ): string {
        $_GET = array( 'tab' => $tab );

        ob_start();
        try {
            AdminMenuHooks::render_page();
        } finally {
            $html = (string) ob_get_clean();
        }

        return $html;
    }

    /**
     * Extracts the hidden "action" and nonce of the form posting to admin-post.php.
     *
     * @param string $html Page HTML.
     * @return array{action: string, nonce: string}
     */
    private function admin_post_form( string $html ): array {
        $this->assertMatchesRegularExpression( '#<form action="' . preg_quote( esc_url( admin_url( 'admin-post.php' ) ), '#' ) . '" method="post">#', $html );
        preg_match( '#name="action" value="([^"]+)"#', $html, $action );
        preg_match( '#name="_wpnonce" value="([^"]+)"#', $html, $nonce );

        return array(
            'action' => $action[1] ?? '',
            'nonce'  => $nonce[1] ?? '',
        );
    }

    /*
     * Rendering.
     */

    /**
     * Connected: shows the instance, never the access token, and a nonce-protected revoke form.
     */
    public function test_connected_page_hides_the_token_and_posts_revoke_to_admin_post(): void {
        $this->connect( array( 'issued_at' => '1765450245000' ) );

        $html = $this->render();
        $form = $this->admin_post_form( $html );

        $this->assertStringContainsString( 'https://acme.my.salesforce.com', $html );
        $this->assertStringNotContainsString( 'stored-access-token', $html );
        $this->assertStringNotContainsString( 'stored-refresh-token', $html );
        $this->assertSame( RevokeSalesForceHook::ACTION, $form['action'] );
        $this->assertSame( 1, wp_verify_nonce( $form['nonce'], RevokeSalesForceHook::ACTION ) );
    }

    /**
     * Not connected: login link, no revoke form.
     */
    public function test_disconnected_page_shows_the_login_link(): void {
        $html = $this->render();

        $this->assertStringContainsString( 'action=rtsc_salesforce_login', $html );
        $this->assertStringNotContainsString( RevokeSalesForceHook::ACTION, $html );
    }

    /**
     * Settings tab: the form posts to admin-post.php (not to a doubled admin URL) and never prints the secret.
     */
    public function test_settings_form_posts_to_admin_post_without_the_secret(): void {
        $html = $this->render( 'keys' );
        $form = $this->admin_post_form( $html );

        $this->assertSame( SaveSalesForceConfigHook::ACTION, $form['action'] );
        $this->assertSame( 1, wp_verify_nonce( $form['nonce'], SaveSalesForceConfigHook::ACTION ) );
        $this->assertStringContainsString( 'value="client-id"', $html );
        $this->assertStringNotContainsString( 'client-secret', str_replace( 'rtsc-sf-client-secret', '', $html ) );
        $this->assertStringNotContainsString( 'wp-admin/http', $html );
    }

    /**
     * Users without manage_options cannot see the page.
     */
    public function test_page_requires_capability(): void {
        wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

        $this->expectException( \WPDieException::class );
        $this->render();
    }

    /**
     * The forms are handled by admin-post.php actions only, not on every admin page load.
     */
    public function test_form_handlers_are_admin_post_actions(): void {
        $this->assertNotFalse( has_action( 'admin_post_' . SaveSalesForceConfigHook::ACTION, array( SaveSalesForceConfigHook::class, 'handle_save' ) ) );
        $this->assertNotFalse( has_action( 'admin_post_' . RevokeSalesForceHook::ACTION, array( RevokeSalesForceHook::class, 'handle_revoke' ) ) );
        $this->assertFalse( has_action( 'admin_init', array( SaveSalesForceConfigHook::class, 'handle_save' ) ) );
        $this->assertFalse( has_action( 'admin_post_nopriv_' . RevokeSalesForceHook::ACTION ) );
    }

    /*
     * Revoke.
     */

    /**
     * Revoking disconnects the website.
     */
    public function test_revoke_disconnects(): void {
        $this->connect();
        $this->fake_responses( array( new Response( 200 ) ) );

        $this->assertTrue( RevokeSalesForceHook::process_revoke() );
        $this->assertFalse( SalesForce::get_token() );
    }

    /**
     * A failed revoke keeps the connection and reports an error instead of dying.
     */
    public function test_failed_revoke_returns_an_error(): void {
        $this->connect();
        $this->fake_responses( array( self::json_response( 401, array( 'error' => 'unauthorized' ) ) ) );

        $this->assertSame( 'rtsc_sf_revoke_failed', RevokeSalesForceHook::process_revoke()->get_error_code() );
        $this->assertNotFalse( SalesForce::get_token() );
    }

    /**
     * Only administrators can revoke.
     */
    public function test_revoke_requires_capability(): void {
        $this->connect();
        wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
        $this->fake_responses( array() );

        $this->assertSame( 'rtsc_sf_forbidden', RevokeSalesForceHook::process_revoke()->get_error_code() );
        $this->assertCount( 0, $this->sent_requests );
        $this->assertNotFalse( SalesForce::get_token() );
    }

    /*
     * Notices.
     */

    /**
     * Queued notices are shown once, escaped, on the plugin page only.
     */
    public function test_notices_are_shown_once_and_escaped(): void {
        AdminNoticesHook::add_success( 'Saved <script>alert(1)</script>' );
        AdminNoticesHook::add_errors( array( 'Bad <b>input</b>' ) );

        set_current_screen( 'dashboard' );
        $this->assertSame( '', get_echo( 'do_action', array( 'admin_notices' ) ), 'Not shown on other screens.' );

        set_current_screen( 'tools_page_' . AdminMenuHooks::PAGE_SLUG );
        $html = get_echo( 'do_action', array( 'admin_notices' ) );

        $this->assertStringContainsString( 'notice-success', $html );
        $this->assertStringContainsString( 'Saved &lt;script&gt;', $html );
        $this->assertStringContainsString( 'Bad &lt;b&gt;input', $html );
        $this->assertStringNotContainsString( '<script>', $html );
        $this->assertSame( '', get_echo( 'do_action', array( 'admin_notices' ) ), 'Shown once.' );
    }
}
