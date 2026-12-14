<?php
/**
 * Unit tests bootstrap: no WordPress, WordPress functions are stubbed with Brain Monkey.
 *
 * @package RTahina_SalesForce_Connector
 */

// Composer autoload, WP_Error double and the plugin constants the services read.
require_once dirname( __DIR__, 2 ) . '/vendor/autoload.php';
require_once __DIR__ . '/Doubles/WP_Error.php';

if ( ! defined( 'RTSC_SALESFORCE_CALLBACK' ) ) {
    define( 'RTSC_SALESFORCE_CALLBACK', 'https://example.test/rtsc-salesforce-callback/' );
}
