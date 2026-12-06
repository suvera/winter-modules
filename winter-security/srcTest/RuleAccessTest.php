<?php
declare(strict_types=1);

namespace test\winterframework\security;

use dev\winterframework\security\authz\RuleAccess;
use dev\winterframework\security\authz\TemplateAccess;
use dev\winterframework\security\SecurityBootView;
use PHPUnit\Framework\TestCase;

class RuleAccessTest extends TestCase {

    private static function view(array $rules, string $default = 'authenticated', string $pattern = '.*'): SecurityBootView {
        return SecurityBootView::fromArray(['security' => ['web' => ['defaultAccess' => $default, 'rules' => $rules,
            'interceptorPattern' => $pattern]]]);
    }

    public function testPermitAllRule(): void {
        $v = self::view([['pattern' => '^/actuator/health$', 'access' => 'permitAll']]);
        $this->assertSame(TemplateAccess::PERMIT_ALL_BY_RULE, RuleAccess::ruleAccess($v, 'GET', '/actuator/health'));
    }

    public function testRoleRuleIsSecuredByRule(): void {
        $v = self::view([['pattern' => '^/admin(/|$)', 'roles' => ['admin']]]);
        $this->assertSame(TemplateAccess::SECURED_BY_RULE, RuleAccess::ruleAccess($v, 'GET', '/admin/{id}'));
    }

    public function testDenyAllRuleIsSecuredByRule(): void {
        $v = self::view([['pattern' => '^/internal', 'access' => 'denyAll']], 'permitAll');
        $this->assertSame(TemplateAccess::SECURED_BY_RULE, RuleAccess::ruleAccess($v, 'GET', '/internal/x'));
    }

    public function testDefaultAuthenticatedAndPermitAll(): void {
        $this->assertSame(TemplateAccess::SECURED_BY_DEFAULT, RuleAccess::ruleAccess(self::view([]), 'GET', '/x'));
        $this->assertSame(TemplateAccess::PERMIT_ALL_BY_DEFAULT, RuleAccess::ruleAccess(self::view([], 'permitAll'), 'GET', '/x'));
    }

    public function testMethodsFilterApplied(): void {
        $v = self::view([['pattern' => '^/w', 'methods' => ['POST'], 'roles' => ['w']]], 'permitAll');
        $this->assertSame(TemplateAccess::PERMIT_ALL_BY_DEFAULT, RuleAccess::ruleAccess($v, 'GET', '/w'));
        $this->assertSame(TemplateAccess::SECURED_BY_RULE, RuleAccess::ruleAccess($v, 'post', '/w'));
    }

    public function testFirstMatchWins(): void {
        $v = self::view([['pattern' => '^/a/pub', 'access' => 'permitAll'], ['pattern' => '^/a', 'roles' => ['x']]]);
        $this->assertSame(TemplateAccess::PERMIT_ALL_BY_RULE, RuleAccess::ruleAccess($v, 'GET', '/a/pub'));
    }

    public function testPartialVarMatchIsUndecidable(): void {
        $v = self::view([['pattern' => '^/users/x$', 'roles' => ['x']]]);
        $this->assertSame(TemplateAccess::UNDECIDABLE, RuleAccess::ruleAccess($v, 'GET', '/users/{id}'));
        $one = self::view([['pattern' => '^/users/42$', 'roles' => ['x']]]);
        $this->assertSame(TemplateAccess::SECURED_BY_DEFAULT, RuleAccess::ruleAccess($one, 'GET', '/users/{id}'),
            'a single concrete value none of the samples hit counts as not matching');
    }

    public function testOutsideInterceptorPatternIsPermitByDefault(): void {
        $v = self::view([], 'authenticated', '^/api(/|$)');
        $this->assertSame(TemplateAccess::PERMIT_ALL_BY_DEFAULT, RuleAccess::ruleAccess($v, 'GET', '/public'));
        $this->assertSame(TemplateAccess::SECURED_BY_DEFAULT, RuleAccess::ruleAccess($v, 'GET', '/api/x'));
    }

    public function testUsesTheEnforcedPathRuleSet(): void {
        $v = self::view([['pattern' => '^/a', 'roles' => ['x']]]);
        $this->assertSame($v->rules->rules[0]->regex, '~^/a~');
    }

    public function testCollapsesSlashesLikeRouting(): void {
        $v = self::view([['pattern' => '^/admin/x$', 'roles' => ['admin']]]);
        $this->assertSame(TemplateAccess::SECURED_BY_RULE, RuleAccess::ruleAccess($v, 'GET', '//admin//x/'));
    }
}
