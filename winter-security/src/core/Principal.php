<?php
declare(strict_types=1);

namespace dev\winterframework\security\core;

/** The authenticated caller. Immutable; never carries the credential. */
interface Principal {
    /** Subject, username or API key id. */
    public function getName(): string;

    public function getMethod(): AuthenticationMethod;

    /** @return list<string> */
    public function getRoles(): array;

    /** @return list<string> */
    public function getScopes(): array;

    /** @return list<string> fine-grained permissions such as "orders:refund" */
    public function getAuthorities(): array;

    public function hasRole(string $role): bool;

    public function hasScope(string $scope): bool;

    public function hasAuthority(string $authority): bool;

    /** A claim by dot path ("realm_access.roles"), or $default. */
    public function getClaim(string $name, mixed $default = null): mixed;

    /** @return array<string, mixed> */
    public function getClaims(): array;

    public function getIssuer(): ?string;

    /** Unix seconds; null = no expiry. */
    public function getExpiresAt(): ?int;

    public function getTenant(): ?string;

    /** Plain-array form (no objects), for sessions and #[Async] snapshots. */
    public function toArray(): array;
}
