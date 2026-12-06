<?php
declare(strict_types=1);

namespace dev\winterframework\security\core;

use dev\winterframework\exception\builtin\WinterInvalidArgumentException;
use dev\winterframework\security\core\exception\SecError;

final readonly class AuthenticatedPrincipal implements Principal {
    /**
     * @param list<string> $roles
     * @param list<string> $scopes
     * @param list<string> $authorities
     * @param array<string, mixed> $claims
     */
    public function __construct(
        public string $name,
        public AuthenticationMethod $method,
        public array $roles = [],
        public array $scopes = [],
        public array $authorities = [],
        public array $claims = [],
        public ?string $issuer = null,
        public ?int $expiresAt = null,
        public ?string $tenant = null,
    ) {
    }

    public function getName(): string {
        return $this->name;
    }

    public function getMethod(): AuthenticationMethod {
        return $this->method;
    }

    public function getRoles(): array {
        return $this->roles;
    }

    public function getScopes(): array {
        return $this->scopes;
    }

    public function getAuthorities(): array {
        return $this->authorities;
    }

    public function hasRole(string $role): bool {
        return in_array($role, $this->roles, true);
    }

    public function hasScope(string $scope): bool {
        return in_array($scope, $this->scopes, true);
    }

    public function hasAuthority(string $authority): bool {
        return in_array($authority, $this->authorities, true);
    }

    public function getClaim(string $name, mixed $default = null): mixed {
        return self::dotPath($this->claims, $name, $default);
    }

    public function getClaims(): array {
        return $this->claims;
    }

    public function getIssuer(): ?string {
        return $this->issuer;
    }

    public function getExpiresAt(): ?int {
        return $this->expiresAt;
    }

    public function getTenant(): ?string {
        return $this->tenant;
    }

    public function toArray(): array {
        return [
            'name' => $this->name,
            'method' => $this->method->value,
            'roles' => $this->roles,
            'scopes' => $this->scopes,
            'authorities' => $this->authorities,
            'claims' => $this->claims,
            'issuer' => $this->issuer,
            'expiresAt' => $this->expiresAt,
            'tenant' => $this->tenant,
        ];
    }

    /** Rebuilds a principal from toArray(); rejects anything that is not that shape. */
    public static function fromArray(array $data): self {
        $name = $data['name'] ?? null;
        $method = is_string($data['method'] ?? null) ? AuthenticationMethod::tryFrom($data['method']) : null;
        if (!is_string($name) || $name === '' || $method === null) {
            throw new WinterInvalidArgumentException('Not a principal snapshot')
                ->withWinterErrorCode(SecError::INVALID_SNAPSHOT);
        }
        return new self(
            $name,
            $method,
            self::strings($data['roles'] ?? []),
            self::strings($data['scopes'] ?? []),
            self::strings($data['authorities'] ?? []),
            is_array($data['claims'] ?? null) ? $data['claims'] : [],
            is_string($data['issuer'] ?? null) ? $data['issuer'] : null,
            is_int($data['expiresAt'] ?? null) ? $data['expiresAt'] : null,
            is_string($data['tenant'] ?? null) ? $data['tenant'] : null,
        );
    }

    /** @return list<string> */
    private static function strings(mixed $list): array {
        if (!is_array($list)) {
            return [];
        }
        return array_values(array_filter($list, 'is_string'));
    }

    public static function dotPath(array $data, string $path, mixed $default = null): mixed {
        if (array_key_exists($path, $data)) {
            return $data[$path];
        }
        $cur = $data;
        foreach (explode('.', $path) as $part) {
            if (!is_array($cur) || !array_key_exists($part, $cur)) {
                return $default;
            }
            $cur = $cur[$part];
        }
        return $cur;
    }
}
