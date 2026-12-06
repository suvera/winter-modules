<?php
declare(strict_types=1);

namespace test\winterframework\security\support;

use dev\winterframework\security\authn\jwt\IssuerSettings;

final class Issuers {
    public const ISS = 'https://login.example.com/realms/acme';
    public const JWKS = 'https://login.example.com/certs';
    public const NOW = 1_800_000_000;

    public static function jwks(array $over = []): IssuerSettings {
        return new IssuerSettings(...array_merge([
            'index' => 0,
            'issuer' => self::ISS,
            'audiences' => ['orders-api'],
            'algorithms' => ['RS256', 'ES256'],
            'requiredClaims' => ['sub', 'exp'],
            'principalClaim' => 'sub',
            'rolesClaim' => 'realm_access.roles',
            'scopesClaim' => 'scope',
            'authoritiesClaim' => '',
            'tenantClaim' => '',
            'typ' => '',
            'jwksUri' => self::JWKS,
        ], $over));
    }

    public static function claims(array $over = []): array {
        return array_merge([
            'iss' => self::ISS, 'aud' => 'orders-api', 'sub' => 'alice',
            'exp' => self::NOW + 300, 'iat' => self::NOW - 10,
            'realm_access' => ['roles' => ['customer']], 'scope' => 'orders.read orders.write',
        ], $over);
    }
}
