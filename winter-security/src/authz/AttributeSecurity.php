<?php
declare(strict_types=1);

namespace dev\winterframework\security\authz;

/**
 * The attribute layer of one method (its own attribute, else its class's),
 * resolved once at boot or on first use and cached per route.
 */
final readonly class AttributeSecurity {
    public function __construct(
        public Verdict $verdict,
        /** For AUTHENTICATED/REQUIRE/DENY: what must hold. */
        public ?Requirement $requirement = null,
        /** 'method' or 'class': where the deciding attribute sits. */
        public string $level = '',
        /** The #[PreAuthorize] expression of that element, if any. */
        public ?\dev\winterframework\security\authz\expr\Expression $expression = null,
    ) {
    }

    /**
     * A class-level expression is evaluated in full at the route stage:
     * no method AOP runs for it, and it never references arguments.
     */
    public function evaluateAtRoute(): bool {
        return $this->level === 'class' && $this->expression !== null;
    }

    public static function abstain(): self {
        return new self(Verdict::ABSTAIN);
    }
}
