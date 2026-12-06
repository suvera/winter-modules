<?php
declare(strict_types=1);

namespace dev\winterframework\security\authz\expr;

use dev\winterframework\security\authz\Verdict;

/** A parsed #[PreAuthorize] expression; immutable, built once at boot. */
final readonly class Expression {
    /** @param list<string> $argRoots parameter names (or "target") the #{...} references start with */
    public function __construct(
        public string $source,
        public Node $root,
        public array $argRoots,
    ) {
    }

    /**
     * The route-stage gate (section 6.2): DENY for denyAll() alone,
     * ANONYMOUS_OK when the expression can be true for a caller without a
     * principal (argument references unknown), else AUTHENTICATED.
     */
    public function staticVerdict(): Verdict {
        if ($this->root->kind === Node::CALL && $this->root->value === 'denyAll') {
            return Verdict::DENY;
        }
        return Evaluator::anonymousPossible($this) ? Verdict::ANONYMOUS_OK : Verdict::AUTHENTICATED;
    }

    public function usesHasPermission(): bool {
        return self::uses($this->root, 'hasPermission');
    }

    /** True when no #{...} reference is used: the value depends only on the caller. */
    public function isArgumentFree(): bool {
        return empty($this->argRoots);
    }

    private static function uses(Node $n, string $fn): bool {
        if ($n->kind === Node::CALL && $n->value === $fn) {
            return true;
        }
        foreach ($n->children as $c) {
            if (self::uses($c, $fn)) {
                return true;
            }
        }
        return false;
    }
}
