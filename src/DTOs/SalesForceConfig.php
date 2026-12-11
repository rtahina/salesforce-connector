<?php
/**
 * SalesForce Configuration
 *
 * @package RTahina_SalesForce_Connector
 */

namespace RTahina\SalesforceConnector\DTOs;

/**
 * SalesForceConfig class
 *
 * DTO for the SalesForce settings: connected app credentials, login URL and
 * the custom field stamped when a visitor submits the contact form.
 *
 * Stored as an array (see SalesForce::save_config()), never as a serialized object.
 *
 * @since 1.0.0
 */
final readonly class SalesForceConfig {

    /**
     * Production login URL, used when none is set.
     */
    public const DEFAULT_LOGIN_URL = 'https://login.salesforce.com';

    /**
     * Custom field updated by the contact form, used when none is set.
     */
    public const DEFAULT_CONTACT_FORM_FIELD = 'Website_Contact_Form__c';

    public const FIELDS = array( 'client_id', 'client_secret', 'login_url', 'contact_form_field' );

    // phpcs:disable Squiz.Commenting.FunctionComment.Missing
    public function __construct(
        public string $client_id = '',
        public string $client_secret = '',
        public string $login_url = self::DEFAULT_LOGIN_URL,
        public string $contact_form_field = self::DEFAULT_CONTACT_FORM_FIELD
    ) {}
    // phpcs:enable

    /**
     * Builds a config from stored data.
     *
     * Missing or invalid values fall back to the defaults, so a broken option
     * never sends credentials to an unexpected host.
     *
     * @param array<string, mixed> $data Stored config.
     * @return self
     */
    public static function from_array( array $data ): self {
        $string = static fn( string $key ): string => isset( $data[ $key ] ) && is_string( $data[ $key ] ) ? $data[ $key ] : '';

        $login_url = self::normalize_login_url( $string( 'login_url' ) );
        $field     = $string( 'contact_form_field' );

        return new self(
            $string( 'client_id' ),
            $string( 'client_secret' ),
            false !== $login_url ? $login_url : self::DEFAULT_LOGIN_URL,
            self::is_valid_field_name( $field ) ? $field : self::DEFAULT_CONTACT_FORM_FIELD
        );
    }

    /**
     * Converts the config to an array for storage.
     *
     * @return array<string, string>
     */
    public function to_array(): array {
        return get_object_vars( $this );
    }

    /**
     * Whether the client ID and secret are both set.
     *
     * @return bool
     */
    public function has_credentials(): bool {
        return '' !== $this->client_id && '' !== $this->client_secret;
    }

    /**
     * OAuth endpoint URL, e.g. "token" or "authorize".
     *
     * @param string $endpoint Endpoint name.
     * @return string
     */
    public function oauth_url( string $endpoint ): string {
        return $this->login_url . '/services/oauth2/' . $endpoint;
    }

    /**
     * Validates and normalizes a SalesForce login URL.
     *
     * Only HTTPS URLs on a SalesForce domain are accepted (login.salesforce.com,
     * test.salesforce.com, or a My Domain such as acme.my.salesforce.com),
     * because the client secret is sent there.
     *
     * @param string $url URL entered by the admin.
     * @return string|false The URL as "https://host", or false when invalid.
     */
    public static function normalize_login_url( string $url ): string|false {
        $url   = trim( $url );
        $parts = wp_parse_url( $url );

        if (
            ! is_array( $parts )
            || 'https' !== strtolower( $parts['scheme'] ?? '' )
            || empty( $parts['host'] )
            || isset( $parts['port'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['query'] ) || isset( $parts['fragment'] )
            || ! in_array( $parts['path'] ?? '/', array( '', '/' ), true )
        ) {
            return false;
        }

        $host = strtolower( $parts['host'] );

        if ( ! preg_match( '/^(?:[a-z0-9](?:[a-z0-9\-]*[a-z0-9])?\.)+(?:salesforce\.com|force\.com)$/', $host ) ) {
            return false;
        }

        return 'https://' . $host;
    }

    /**
     * Whether a string is a custom field API name, e.g. Website_Contact_Form__c
     * or, with a managed package namespace, ns__Website_Contact_Form__c.
     *
     * @param string $name Field API name.
     * @return bool
     */
    public static function is_valid_field_name( string $name ): bool {
        $part = '[A-Za-z][A-Za-z0-9]*(?:_[A-Za-z0-9]+)*';

        return 1 === preg_match( '/^(?:' . $part . '__)?' . $part . '__c$/', $name );
    }
}
