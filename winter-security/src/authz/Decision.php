<?php
declare(strict_types=1);

namespace dev\winterframework\security\authz;

/** The outcome of an access decision. */
final readonly class Decision {
    public const PERMIT = 'permit';
    public const UNAUTHENTICATED = 'unauthenticated';
    public const FORBIDDEN = 'forbidden';
    public const INSUFFICIENT_SCOPE = 'insufficient_scope';

    /**
     * @param string $source attribute | rule#n | default | preauthorize (logged, never sent)
     * @param list<string> $requiredScopes for INSUFFICIENT_SCOPE (public route metadata)
     */
    public function __construct(
        public string $outcome,
        public string $source = '',
        public array $requiredScopes = [],
    ) {
    }

    public static function permit(): self {
        return new self(self::PERMIT);
    }

    public function isPermit(): bool {
        return $this->outcome === self::PERMIT;
    }
}
