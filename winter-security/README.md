# Winter Boot Module - Security

Authentication and authorization for Winter Boot 2.4 applications: bearer JWTs
verified against your identity provider's JWKS (or a shared secret), path rules
in configuration, and `#[Secured]`, `#[PreAuthorize]`, `#[PermitAll]`,
`#[DenyAll]` on controllers and service methods. Full guide:
https://suvera.github.io/winter-boot (Modules → Security).

## Setup

```bash
composer require suvera/winter-modules firebase/php-jwt:^7.2
```

List the module **first** in `application.yml`, so its interceptor runs before
the others:

```yaml
modules:
    - module: 'dev\winterframework\security\SecurityModule'
      enabled: true
      configFile: security-config.yml
```

See [`config/security-config.yml`](config/security-config.yml) for every key.
The minimum is one issuer:

```yaml
security:
    jwt:
        issuers:
            - issuer: 'https://idp.example.com/realms/main'
              jwksUri: 'https://idp.example.com/realms/main/protocol/openid-connect/certs'
              audiences: [ orders-api ]
              rolesClaim: realm_access.roles
```

## Use

```php
#[RestController]
class OrderController {
    #[GetMapping(path: '/orders/{id}')]
    #[Secured(roles: ['customer', 'support'])]
    public function get(#[PathVariable] int $id, Principal $principal): array { ... }

    #[PostMapping(path: '/orders/{id}/cancel')]
    #[PreAuthorize("hasRole('admin') or #{order.getOwnerId()} == principal.name")]
    public function cancel(#[RequestBody] Order $order): array { ... }

    #[GetMapping(path: '/public/stats')]
    #[PermitAll]
    public function stats(?Principal $principal): array { ... }
}
```

- `Principal` and `SecurityContext` parameters are injected (also in MCP tools,
  where they are not tool input). Autowire `SecurityContextHolder` anywhere else;
  `runAs()` runs code as a `SystemPrincipal` (jobs, consumers).
- Missing or invalid token: 401 with `WWW-Authenticate: Bearer`; authenticated
  but not allowed: 403 (`error="insufficient_scope"` for missing scopes); the
  identity provider unreachable with no cached keys: 503 with `Retry-After`.
- Rules and attributes both apply: a path rule cannot be loosened by
  `#[PermitAll]`, and the boot log warns when they conflict.
- `PasswordHasher` (argon2id, bcrypt fallback) is available as a bean.

Error codes are `WINTER-SEC-0000`..`0015`. Not in this release (configuring them
fails startup): token introspection, API keys, sessions, token relay and
WebSocket message security.

## Tests

```bash
WINTER_BOOT_SRC=/path/to/winter-boot/src vendor/bin/phpunit --testsuite security
```
