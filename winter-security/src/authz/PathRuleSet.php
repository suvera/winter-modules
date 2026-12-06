<?php
declare(strict_types=1);

namespace dev\winterframework\security\authz;

/** The ordered, immutable rules; the first matching rule decides. */
final readonly class PathRuleSet {
    /** @param list<PathRule> $rules */
    public function __construct(
        public array $rules,
        public Requirement $defaultAccess,
    ) {
    }

    public function firstMatch(string $httpMethod, string $routingPath): ?PathRule {
        foreach ($this->rules as $rule) {
            if ($rule->matches($httpMethod, $routingPath)) {
                return $rule;
            }
        }
        return null;
    }

    /** A user pattern as a PCRE; '~' is the delimiter so '/' needs no escaping. Null when invalid. */
    public static function compile(string $pattern): ?string {
        $regex = '~' . str_replace('~', '\~', $pattern) . '~';
        set_error_handler(static fn() => true);
        try {
            $ok = preg_match($regex, '');
        } finally {
            restore_error_handler();
        }
        return $ok === false ? null : $regex;
    }
}
