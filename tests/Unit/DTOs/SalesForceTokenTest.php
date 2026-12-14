<?php
/**
 * SalesForceToken unit tests.
 *
 * @package RTahina_SalesForce_Connector
 */

namespace RTahina\SalesforceConnector\Tests\Unit\DTOs;

use RTahina\SalesforceConnector\DTOs\SalesForceToken;
use RTahina\SalesforceConnector\Tests\Unit\TestCase;

/**
 * Building and exporting the token DTO.
 *
 * @covers \RTahina\SalesforceConnector\DTOs\SalesForceToken
 */
final class SalesForceTokenTest extends TestCase {

    /**
     * A full token response maps to every field.
     */
    public function test_from_array_maps_all_fields(): void {
        $data = array(
            'access_token'  => 'a',
            'refresh_token' => 'r',
            'signature'     => 's',
            'scope'         => 'api refresh_token',
            'instance_url'  => 'https://acme.my.salesforce.com',
            'id'            => 'https://login.salesforce.com/id/00D/005',
            'token_type'    => 'Bearer',
            'issued_at'     => '1765000000000',
        );

        $this->assertSame( $data, SalesForceToken::from_array( $data )->to_array() );
    }

    /**
     * SalesForce omits refresh_token on refresh and without the refresh_token scope:
     * this must not throw a TypeError.
     */
    public function test_from_array_turns_missing_fields_into_empty_strings(): void {
        $token = SalesForceToken::from_array( array( 'access_token' => 'a' ) );

        $this->assertSame( 'a', $token->access_token );
        $this->assertSame( '', $token->refresh_token );
        $this->assertSame( '', $token->instance_url );
    }

    /**
     * Scalars are cast to strings, non-scalars are ignored, unknown keys are dropped.
     */
    public function test_from_array_casts_scalars_and_ignores_invalid_values(): void {
        $token = SalesForceToken::from_array(
            array(
                'issued_at'    => 1765000000000,
                'scope'        => array( 'api' ),
                'unknown_key'  => 'x',
                'access_token' => null,
            )
        );

        $this->assertSame( '1765000000000', $token->issued_at );
        $this->assertSame( '', $token->scope );
        $this->assertSame( '', $token->access_token );
        $this->assertArrayNotHasKey( 'unknown_key', $token->to_array() );
    }

    /**
     * The stored array has exactly the token fields.
     */
    public function test_to_array_has_exactly_the_token_fields(): void {
        $this->assertSame( SalesForceToken::FIELDS, array_keys( ( new SalesForceToken() )->to_array() ) );
    }
}
