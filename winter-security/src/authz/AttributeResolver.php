<?php
declare(strict_types=1);

namespace dev\winterframework\security\authz;

use dev\winterframework\security\stereotype\DenyAll;
use dev\winterframework\security\stereotype\PermitAll;
use dev\winterframework\security\stereotype\PreAuthorize;
use dev\winterframework\security\stereotype\Secured;
use ReflectionAttribute;
use ReflectionClass;
use ReflectionMethod;

/**
 * Classifies the attribute layer of a route (section 6.2): the method's own
 * security attribute, else the controller class's. Pure; callers cache the
 * result per route id (bounded by the number of routes).
 */
final class AttributeResolver {

    public static function forRoute(ReflectionMethod $method, ?ReflectionClass $controller = null): AttributeSecurity {
        $own = self::forElement($method->getAttributes(), 'method');
        if ($own !== null) {
            return $own;
        }
        $controller ??= $method->getDeclaringClass();
        return self::forElement($controller->getAttributes(), 'class') ?? AttributeSecurity::abstain();
    }

    /** @param ReflectionAttribute[] $attrs */
    public static function forElement(array $attrs, string $level): ?AttributeSecurity {
        $secured = null;
        $pre = null;
        foreach ($attrs as $a) {
            switch ($a->getName()) {
                case DenyAll::class:
                    return new AttributeSecurity(Verdict::DENY, Requirement::of(Access::DENY_ALL), $level);
                case PermitAll::class:
                    return new AttributeSecurity(Verdict::ANONYMOUS_OK, null, $level);
                case Secured::class:
                    $secured = $a->newInstance();
                    break;
                case PreAuthorize::class:
                    $pre = $a->newInstance();
                    break;
            }
        }
        if ($secured instanceof Secured) {
            $req = $secured->requirement();
            $verdict = $req->access === Access::AUTHENTICATED ? Verdict::AUTHENTICATED : Verdict::REQUIRE;
            return new AttributeSecurity($verdict, $req, $level, $pre instanceof PreAuthorize ? $pre->expression() : null);
        }
        if ($pre instanceof PreAuthorize) {
            $expr = $pre->expression();
            $verdict = $expr->staticVerdict();
            $req = match ($verdict) {
                Verdict::DENY => Requirement::of(Access::DENY_ALL),
                Verdict::AUTHENTICATED => Requirement::of(Access::AUTHENTICATED),
                default => null,
            };
            return new AttributeSecurity($verdict, $req, $level, $expr);
        }
        return null;
    }
}
