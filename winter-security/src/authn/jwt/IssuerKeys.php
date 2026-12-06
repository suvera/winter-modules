<?php
declare(strict_types=1);

namespace dev\winterframework\security\authn\jwt;

/** The usable keys of one issuer at one point in time; immutable. */
final readonly class IssuerKeys {
    /**
     * @param array<string, array> $keys kid => filtered public JWK ('' kid allowed once)
     * @param int $fetchedAt unix seconds
     * @param int $jitter seconds added to this worker's expiry
     */
    public function __construct(
        public array $keys,
        public int $fetchedAt,
        public int $jitter = 0,
    ) {
    }
}
