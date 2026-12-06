<?php
declare(strict_types=1);

namespace dev\winterframework\security\web;

use dev\winterframework\resilience\ratelimit\PrincipalKeySource;
use dev\winterframework\security\core\SecurityContext;
use dev\winterframework\security\core\SecurityContextHolder;
use dev\winterframework\web\http\HttpRequest;

/**
 * The rate-limit key of #[RateLimited(key: KeySource::PRINCIPAL)] (winter-boot
 * 2.4+): the logged-in user that the security interceptor put on this request,
 * as tenant + name, or null for an anonymous caller (the limit then counts per
 * IP). Read from the request itself, never from a shared field. winter-boot
 * hashes the key before storing it.
 */
final class SecurityPrincipalKeySource implements PrincipalKeySource {

    public function principalKey(HttpRequest $request): ?string {
        $ctx = $request->getAttribute(SecurityContextHolder::ATTRIBUTE);
        $principal = $ctx instanceof SecurityContext ? $ctx->principal : null;
        if ($principal === null || $principal->getName() === '') {
            return null;
        }
        return ($principal->getTenant() ?? '') . "\0" . $principal->getName();
    }
}
