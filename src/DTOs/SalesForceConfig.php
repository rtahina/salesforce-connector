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
 * DTO for SalesForce config
 *
 * The code_challenge and code_verifier properties are no longer used (PKCE
 * values are generated for each login by SalesForceLoginSession). They stay
 * until the config is stored as an array, because unserializing an object
 * saved by earlier versions fails if they are removed.
 *
 * @since 1.0.0
 */
final readonly class SalesForceConfig {

// phpcs:disable Squiz.Commenting.FunctionComment.Missing
    public function __construct(
        public string $client_id = '',
        public string $client_secret = '',
        public string $code_challenge = '',
        public string $code_verifier = ''
    ) {}
}
