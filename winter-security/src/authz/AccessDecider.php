<?php
declare(strict_types=1);

namespace dev\winterframework\security\authz;

use dev\winterframework\security\core\SecurityContext;

/**
 * Pure route access decision (section 6.2): both the rule layer and the
 * attribute layer must permit. A matching rule is always enforced; when no
 * rule matches, defaultAccess applies unless the attribute verdict is
 * ANONYMOUS_OK; the attribute's own requirement is enforced on top.
 */
final class AccessDecider {

    public static function decide(
        SecurityContext $ctx,
        AttributeSecurity $attr,
        PathRuleSet $rules,
        string $httpMethod,
        string $routingPath
    ): Decision {
        /** @var list<array{0: Requirement, 1: string}> $reqs */
        $reqs = [];
        $rule = $rules->firstMatch($httpMethod, $routingPath);
        if ($rule !== null) {
            $reqs[] = [$rule->requirement, 'rule#' . ($rule->index + 1)];
        } else if ($attr->verdict !== Verdict::ANONYMOUS_OK) {
            $reqs[] = [$rules->defaultAccess, 'default'];
        }
        if ($attr->requirement !== null
            && in_array($attr->verdict, [Verdict::DENY, Verdict::AUTHENTICATED, Verdict::REQUIRE], true)) {
            $reqs[] = [$attr->requirement, 'attribute'];
        }
        return self::check($ctx, $reqs);
    }

    /** @param list<array{0: Requirement, 1: string}> $reqs */
    public static function check(SecurityContext $ctx, array $reqs): Decision {
        $principal = $ctx->principal;
        $scopeFail = null;
        $forbidden = null;
        foreach ($reqs as [$req, $source]) {
            if ($req->satisfiedBy($principal)) {
                continue;
            }
            if ($principal === null) {
                // Anonymous and something needs more than permitAll: 401,
                // also for denyAll, so a disabled path is not revealed.
                return new Decision(Decision::UNAUTHENTICATED, $source);
            }
            if ($req->isScopeOnly()) {
                $scopeFail ??= new Decision(Decision::INSUFFICIENT_SCOPE, $source, $req->scopes);
            } else {
                $forbidden ??= new Decision(Decision::FORBIDDEN, $source);
            }
        }
        return $forbidden ?? $scopeFail ?? Decision::permit();
    }
}
