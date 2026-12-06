<?php
declare(strict_types=1);

namespace dev\winterframework\security\authn;

use dev\winterframework\security\core\exception\InvalidCredentialsException;
use dev\winterframework\security\core\SecurityContext;
use dev\winterframework\web\http\HttpRequest;

/**
 * The configured authenticators in security.authentication.order: the first
 * that recognizes the request decides. A bearer nobody recognizes is an
 * invalid token (401), never anonymous.
 */
final readonly class AuthenticationPipeline {
    /** @param list<Authenticator> $authenticators */
    public function __construct(private array $authenticators) {
    }

    public function authenticate(HttpRequest $request): AuthenticationResult {
        $bearer = BearerTokenExtractor::extract($request);
        foreach ($this->authenticators as $a) {
            if ($a->recognizes($request, $bearer)) {
                return new AuthenticationResult($a->authenticate($request, $bearer), $a->name());
            }
        }
        if ($bearer !== null) {
            throw new InvalidCredentialsException('invalid_token');
        }
        return new AuthenticationResult(SecurityContext::anonymous(), '');
    }

    /** @return list<string> */
    public function names(): array {
        return array_map(fn(Authenticator $a) => $a->name(), $this->authenticators);
    }
}
