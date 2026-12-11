<?php
/**
 * Minimal WP_Error for unit tests, with the same public API as the core methods the plugin uses.
 *
 * Integration tests use the real class.
 *
 * @package RTahina_SalesForce_Connector
 */

// phpcs:disable WordPress.Files.FileName, WordPress.NamingConventions.PrefixAllGlobals -- Must be named exactly like the core class.

if ( ! class_exists( 'WP_Error' ) ) {
    /**
     * WP_Error test double.
     */
    class WP_Error {

        /**
         * Messages by code.
         *
         * @var array<string, string[]>
         */
        public $errors = array();

        /**
         * Data by code.
         *
         * @var array<string, mixed>
         */
        public $error_data = array();

        /**
         * Constructor.
         *
         * @param string|int $code    Error code.
         * @param string     $message Error message.
         * @param mixed      $data    Error data.
         */
        public function __construct( $code = '', $message = '', $data = '' ) {
            if ( '' === $code ) {
                return;
            }
            $this->errors[ $code ][] = $message;
            if ( '' !== $data ) {
                $this->error_data[ $code ] = $data;
            }
        }

        /**
         * First error code.
         *
         * @return string|int
         */
        public function get_error_code() {
            $codes = array_keys( $this->errors );
            return $codes[0] ?? '';
        }

        /**
         * Message for a code (first code by default).
         *
         * @param string|int $code Error code.
         * @return string
         */
        public function get_error_message( $code = '' ) {
            $code = '' === $code ? $this->get_error_code() : $code;
            return $this->errors[ $code ][0] ?? '';
        }

        /**
         * Data for a code (first code by default).
         *
         * @param string|int $code Error code.
         * @return mixed
         */
        public function get_error_data( $code = '' ) {
            $code = '' === $code ? $this->get_error_code() : $code;
            return $this->error_data[ $code ] ?? null;
        }
    }
}
