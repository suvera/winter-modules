<?php
declare(strict_types=1);

namespace dev\winterframework\security\authn\jwt;

use dev\winterframework\security\authn\Authenticator;
use dev\winterframework\security\core\exception\InvalidCredentialsException;
use dev\winterframework\security\core\SecurityContext;
use dev\winterframework\web\http\HttpRequest;

final readonly class JwtAuthenticator implements Authenticator {
    public function __construct(private JwtVerifier $verifier) {
    }

    public function name(): string {
        return 'jwt';
    }

    public function recognizes(HttpRequest $request, ?string $bearer): bool {
        return $bearer !== null && $this->verifier->issuerOf($bearer) !== null;
    }

    public function authenticate(HttpRequest $request, ?string $bearer): SecurityContext {
        if ($bearer === null) {
            throw new InvalidCredentialsException('invalid_token');
        }
        return $this->verifier->verify($bearer);
    }
}
