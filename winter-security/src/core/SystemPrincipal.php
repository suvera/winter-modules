<?php
declare(strict_types=1);

namespace dev\winterframework\security\core;

/** A principal for system jobs run with SecurityContextHolder::runAs(). */
final class SystemPrincipal {
    /**
     * @param list<string> $roles
     * @param list<string> $scopes
     * @param list<string> $authorities
     */
    public static function named(
        string $name,
        array $roles = [],
        array $scopes = [],
        array $authorities = [],
        ?string $tenant = null
    ): Principal {
        return new AuthenticatedPrincipal($name, AuthenticationMethod::RUN_AS, array_values($roles),
            array_values($scopes), array_values($authorities), [], null, null, $tenant);
    }
}
