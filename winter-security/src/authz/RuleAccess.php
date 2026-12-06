<?php
declare(strict_types=1);

namespace dev\winterframework\security\authz;

use dev\winterframework\core\web\DispatcherServlet;
use dev\winterframework\security\SecurityBootView;
use dev\winterframework\util\log\Wlf4p;

/**
 * Pure rule-layer analysis of route templates: ruleAccess() for API
 * documentation (section 5.14) and the boot conflict WARNs (section 6.2).
 * Each {var} is tried as "x", "0" and "_"; a pattern matching only one
 * other concrete value counts as not matching (documented limit).
 */
final class RuleAccess {
    use Wlf4p;

    private const SAMPLES = ['x', '0', '_'];

    /** @return list<string> */
    public static function samples(string $template): array {
        $path = DispatcherServlet::routingPath($template, '');
        if (!str_contains($path, '{')) {
            return [$path];
        }
        $out = [];
        foreach (self::SAMPLES as $s) {
            $out[] = (string)preg_replace('/\{[^}\/]*\}/', $s, $path);
        }
        return array_values(array_unique($out));
    }

    public static function ruleAccess(SecurityBootView $view, string $httpMethod, string $template): TemplateAccess {
        $samples = self::samples($template);
        $inPattern = self::countMatches($view->interceptorRegex, $samples);
        if ($inPattern === 0) {
            return TemplateAccess::PERMIT_ALL_BY_DEFAULT;
        }
        if ($inPattern < count($samples)) {
            return TemplateAccess::UNDECIDABLE;
        }
        foreach ($view->rules->rules as $rule) {
            if (!empty($rule->methods) && !in_array(strtoupper($httpMethod), $rule->methods, true)) {
                continue;
            }
            $n = self::countMatches($rule->regex, $samples);
            if ($n === 0) {
                continue;
            }
            if ($n < count($samples)) {
                return TemplateAccess::UNDECIDABLE;
            }
            return $rule->requirement->access === Access::PERMIT_ALL
                ? TemplateAccess::PERMIT_ALL_BY_RULE : TemplateAccess::SECURED_BY_RULE;
        }
        return $view->rules->defaultAccess->access === Access::PERMIT_ALL
            ? TemplateAccess::PERMIT_ALL_BY_DEFAULT : TemplateAccess::SECURED_BY_DEFAULT;
    }

    /**
     * Boot WARNs for rule/attribute conflicts (the stricter result is enforced
     * either way). One line per route and conflict.
     *
     * @param list<array{method: string, template: string, attr: AttributeSecurity}> $routes
     * @return list<string> the warnings, also logged
     */
    public static function conflicts(PathRuleSet $rules, array $routes): array {
        $warnings = [];
        foreach ($routes as $r) {
            $samples = self::samples($r['template']);
            $route = $r['method'] . ' ' . DispatcherServlet::routingPath($r['template'], '');
            foreach ($rules->rules as $rule) {
                if (!empty($rule->methods) && !in_array(strtoupper($r['method']), $rule->methods, true)) {
                    continue;
                }
                if (self::countMatches($rule->regex, $samples) !== count($samples)) {
                    continue;
                }
                $attr = $r['attr'];
                $access = $rule->requirement->access;
                if ($access === Access::DENY_ALL && $attr->verdict !== Verdict::ABSTAIN) {
                    $warnings[] = 'Security: ' . $rule->label() . ' (denyAll) shadows the security attribute on ' . $route;
                } else if ($access !== Access::PERMIT_ALL && $attr->verdict === Verdict::ANONYMOUS_OK) {
                    $warnings[] = 'Security: ' . $rule->label() . ' (' . $access->value . ') overrides #[PermitAll] on ' . $route;
                } else if ($access === Access::PERMIT_ALL
                    && in_array($attr->verdict, [Verdict::AUTHENTICATED, Verdict::REQUIRE, Verdict::DENY], true)) {
                    $warnings[] = 'Security: ' . $rule->label() . ' (permitAll) matches ' . $route
                        . ', whose security attribute still requires more';
                }
                break;
            }
        }
        foreach ($warnings as $w) {
            self::logWarning($w);
        }
        return $warnings;
    }

    /** @param list<string> $samples */
    private static function countMatches(string $regex, array $samples): int {
        $n = 0;
        foreach ($samples as $s) {
            if (preg_match($regex, $s) === 1) {
                $n++;
            }
        }
        return $n;
    }
}
