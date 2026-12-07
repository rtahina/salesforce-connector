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
 * @since 1.0.0
 */
final readonly class SalesForceToken {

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
}
