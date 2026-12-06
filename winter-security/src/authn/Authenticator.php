<?php
declare(strict_types=1);

namespace dev\winterframework\security\authn;

use dev\winterframework\security\core\exception\InvalidCredentialsException;
use dev\winterframework\security\core\SecurityContext;
use dev\winterframework\web\http\HttpRequest;

interface Authenticator {
    /** The name used in security.authentication.order (jwt, introspection, apikey, session). */
    public function name(): string;

    /** Does the request carry a credential this authenticator owns? Cheap, no I/O. */
    public function recognizes(HttpRequest $request, ?string $bearer): bool;

    /** @throws InvalidCredentialsException credential present but invalid */
    public function authenticate(HttpRequest $request, ?string $bearer): SecurityContext;
}
