<?php
declare(strict_types=1);

namespace dev\winterframework\security\core;

final readonly class SecurityContext {
    public function __construct(
        public ?Principal $principal,
        /** Set for bearer tokens; used by token relay only. */
        public ?Credential $credential = null,
    ) {
    }

    public function isAuthenticated(): bool {
        return $this->principal !== null;
    }

    public static function anonymous(): self {
        return new self(null);
    }
}
