<?php
/**
 * SalesForce Token
 *
 * @package RTahina_SalesForce_Connector
 */

namespace RTahina\SalesforceConnector\DTOs;

/**
 * SalesForceToken class
 *
 * DTO for the SalesForce OAuth token.
 *
 * @since 1.0.0
 */
final readonly class SalesForceToken {

    public const FIELDS = array( 'access_token', 'refresh_token', 'signature', 'scope', 'instance_url', 'id', 'token_type', 'issued_at' );

    // phpcs:disable Squiz.Commenting.FunctionComment.Missing
    public function __construct(
        public string $access_token = '',
        public string $refresh_token = '',
        public string $signature = '',
        public string $scope = '',
        public string $instance_url = '',
        public string $id = '',
        public string $token_type = '',
        public string $issued_at = ''
    ) {}
    // phpcs:enable

    /**
     * Builds a token from an array, such as a decoded SalesForce token response.
     *
     * Missing fields become empty strings, so an absent refresh_token never
     * causes a TypeError.
     *
     * @param array<string, mixed> $data Token data.
     * @return self
     */
    public static function from_array( array $data ): self {
        $values = array();
        foreach ( self::FIELDS as $field ) {
            $values[ $field ] = isset( $data[ $field ] ) && is_scalar( $data[ $field ] ) ? (string) $data[ $field ] : '';
        }

        return new self( ...$values );
    }

    /**
     * Converts the token to an array for storage.
     *
     * @return array<string, string>
     */
    public function to_array(): array {
        return get_object_vars( $this );
    }
}
