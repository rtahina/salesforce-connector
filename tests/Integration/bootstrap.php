<?php
/**
 * Integration tests bootstrap: loads WordPress through the official test suite, then the plugin.
 *
 * @package RTahina_SalesForce_Connector
 */

$rtsc_root = dirname( __DIR__, 2 );

require_once $rtsc_root . '/vendor/autoload.php'; // Also sets WP_PHPUNIT__DIR (wp-phpunit/wp-phpunit).

putenv( 'WP_PHPUNIT__TESTS_CONFIG=' . $rtsc_root . '/tests/wp-tests-config.php' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv -- Read by the WP test suite bootstrap.

$rtsc_tests_dir = getenv( 'WP_PHPUNIT__DIR' );

require_once $rtsc_tests_dir . '/includes/functions.php';

tests_add_filter(
    'muplugins_loaded',
    static function () use ( $rtsc_root ) {
        require $rtsc_root . '/salesforce-connector.php';
    }
);

require $rtsc_tests_dir . '/includes/bootstrap.php';
