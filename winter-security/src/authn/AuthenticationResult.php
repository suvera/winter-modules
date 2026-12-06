<?php
declare(strict_types=1);

namespace dev\winterframework\security\authn;

use dev\winterframework\security\core\SecurityContext;

final readonly class AuthenticationResult {
    public function __construct(
        public SecurityContext $context,
        /** The deciding authenticator; '' when anonymous. */
        public string $method,
    ) {
    }
}
