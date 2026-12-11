<?php
/**
 * Hook class File
 *
 * @package RTahina_SalesForce_Connector
 */

namespace RTahina\SalesforceConnector\Hooks;

use RTahina\SalesforceConnector\Contracts\HookContract;

/**
 * Hook class
 *
 * Registers the settings page under Tools. The page only displays: its forms
 * are handled by admin-post.php actions (SaveSalesForceConfigHook,
 * SalesForceLoginHook, RevokeSalesForceHook).
 *
 * @since 1.0.0
 */
final class AdminMenuHooks implements HookContract {

    /**
     * Settings page slug.
     */
    public const PAGE_SLUG = 'rtahina-salesforce-connector';

    // phpcs:disable Squiz.Commenting.FunctionComment.Missing
    private function __construct() {
        // phpcs:enable
    }

    /**
     * The action function.
     *
     * Fires hook
     *
     * @return void
     */
    public static function action(): void {
        add_action(
            'admin_menu',
            function () {
                add_submenu_page(
                    'tools.php',
                    __( 'SalesForce Connector', 'rtahina-salesforce-connector' ),
                    __( 'SalesForce connection', 'rtahina-salesforce-connector' ),
                    SalesForceCallbackHook::CAPABILITY,
                    self::PAGE_SLUG,
                    array( self::class, 'render_page' )
                );
            }
        );
    }

    /**
     * URL of a tab of the settings page. Not escaped: use esc_url() to print it.
     *
     * @param string $tab Tab: "connect" or "keys".
     * @return string
     */
    public static function url( string $tab = 'connect' ): string {
        return add_query_arg(
            array(
                'page' => self::PAGE_SLUG,
                'tab'  => $tab,
            ),
            admin_url( 'admin.php' )
        );
    }

    /**
     * Displays the settings page.
     *
     * @return void
     */
    public static function render_page(): void {
        if ( ! current_user_can( SalesForceCallbackHook::CAPABILITY ) ) {
            wp_die( esc_html__( 'You do not have permission to access this page.', 'rtahina-salesforce-connector' ), '', array( 'response' => 403 ) );
        }

        $template = RTSC_PLUGIN_PATH . 'src/Admin/settings-page.php';

        if ( file_exists( $template ) ) {
            include $template;
            return;
        }

        printf(
            '<div class="notice notice-error"><p>%s <code>%s</code></p></div>',
            esc_html__( 'Admin template not found:', 'rtahina-salesforce-connector' ),
            esc_html( $template )
        );
    }
}
