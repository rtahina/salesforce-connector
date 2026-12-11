<?php
/**
 * Configuration for the WordPress test suite (integration tests).
 *
 * WARNING: the test suite drops and recreates its tables on every run. DB_NAME must be a
 * database used only for tests, never the database of a real site.
 *
 * Every value can be overridden with an environment variable (e.g. in CI).
 *
 * @package RTahina_SalesForce_Connector
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Constants and globals required by the WP test suite.

$rtsc_core_dir = getenv( 'WP_CORE_DIR' ) ? getenv( 'WP_CORE_DIR' ) : dirname( __DIR__, 4 ); // .../wordpress when the plugin sits in wp-content/plugins.

define( 'ABSPATH', rtrim( str_replace( '\\', '/', $rtsc_core_dir ), '/' ) . '/' );

define( 'DB_NAME', getenv( 'WP_TESTS_DB_NAME' ) ? getenv( 'WP_TESTS_DB_NAME' ) : 'wordpress_test' );
define( 'DB_USER', getenv( 'WP_TESTS_DB_USER' ) ? getenv( 'WP_TESTS_DB_USER' ) : 'root' );
define( 'DB_PASSWORD', getenv( 'WP_TESTS_DB_PASSWORD' ) ? getenv( 'WP_TESTS_DB_PASSWORD' ) : '' );
define( 'DB_HOST', getenv( 'WP_TESTS_DB_HOST' ) ? getenv( 'WP_TESTS_DB_HOST' ) : 'localhost' );
define( 'DB_CHARSET', 'utf8mb4' );
define( 'DB_COLLATE', '' );

if ( 'wordpress' === DB_NAME ) { // phpcs:ignore WordPress.WP.CapitalPDangit.MisspelledInText -- Database name.
    echo 'Refusing to run: DB_NAME points at the site database. Use a dedicated test database.' . PHP_EOL;
    exit( 1 );
}

$table_prefix = 'wptests_'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

define( 'WP_DEBUG', true );
define( 'WP_TESTS_DOMAIN', 'example.org' );
define( 'WP_TESTS_EMAIL', 'admin@example.org' );
define( 'WP_TESTS_TITLE', 'Test Blog' );
define( 'WP_PHP_BINARY', 'php' );
define( 'WPLANG', '' );
define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', dirname( __DIR__ ) . '/vendor/yoast/phpunit-polyfills' );

// Dummy salts: only used by the test site.
define( 'AUTH_KEY', 'rtsc-tests' );
define( 'SECURE_AUTH_KEY', 'rtsc-tests' );
define( 'LOGGED_IN_KEY', 'rtsc-tests' );
define( 'NONCE_KEY', 'rtsc-tests' );
define( 'AUTH_SALT', 'rtsc-tests' );
define( 'SECURE_AUTH_SALT', 'rtsc-tests' );
define( 'LOGGED_IN_SALT', 'rtsc-tests' );
define( 'NONCE_SALT', 'rtsc-tests' );
