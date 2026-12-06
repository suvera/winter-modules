<?php
declare(strict_types=1);

namespace dev\winterframework\security\authn\jwt;

/** One validated issuer block (JWKS-backed or shared-secret). Immutable after begin(). */
final readonly class IssuerSettings {
    /**
     * @param list<string> $audiences
     * @param list<string> $algorithms
     * @param list<string> $requiredClaims
     */
    public function __construct(
        public int $index,
        public string $issuer,
        public array $audiences,
        public array $algorithms,
        public array $requiredClaims,
        public string $principalClaim,
        public string $rolesClaim,
        public string $scopesClaim,
        public string $authoritiesClaim,
        public string $tenantClaim,
        public string $typ,
        /** JWKS-backed issuers only. */
        public string $jwksUri = '',
        public bool $discovery = false,
        public int $ttlSeconds = 600,
        public int $maxStaleSeconds = 3600,
        public int $refetchMinIntervalSeconds = 30,
        public int $maxKeys = 32,
        public int $maxBytes = 524288,
        public float $timeoutSeconds = 5.0,
        /** Shared-secret issuers only. */
        #[\SensitiveParameter] public string $secret = '',
    ) {
    }

    public function isSharedSecret(): bool {
        return $this->secret !== '';
    }

    public function __debugInfo(): array {
        $v = get_object_vars($this);
        $v['secret'] = $this->secret === '' ? '' : '***';
        return $v;
    }
}
