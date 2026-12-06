<?php
declare(strict_types=1);

namespace dev\winterframework\security\authz;

/** One security.web.rules[] entry, compiled at boot. */
final readonly class PathRule {
    /**
     * @param list<string> $methods upper-case; empty = all methods
     */
    public function __construct(
        public int $index,
        public string $pattern,
        public string $regex,
        public array $methods,
        public Requirement $requirement,
    ) {
    }

    public function matches(string $httpMethod, string $routingPath): bool {
        if (!empty($this->methods) && !in_array(strtoupper($httpMethod), $this->methods, true)) {
            return false;
        }
        return preg_match($this->regex, $routingPath) === 1;
    }

    /** "rule #n" as logged (1-based, config order). */
    public function label(): string {
        return 'rule #' . ($this->index + 1);
    }
}
