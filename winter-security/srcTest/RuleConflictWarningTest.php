<?php
declare(strict_types=1);

namespace test\winterframework\security;

use dev\winterframework\security\authz\AttributeResolver;
use dev\winterframework\security\authz\RuleAccess;
use dev\winterframework\security\SecurityBootView;
use dev\winterframework\security\stereotype\PermitAll;
use dev\winterframework\security\stereotype\Secured;
use PHPUnit\Framework\TestCase;

class RuleConflictWarningTest extends TestCase {

    private static function route(string $method, string $template, string $fn): array {
        return ['method' => $method, 'template' => $template,
            'attr' => AttributeResolver::forRoute(new \ReflectionMethod(ConflictController::class, $fn))];
    }

    private static function rules(array $rules) {
        return SecurityBootView::fromArray(['security' => ['web' => ['rules' => $rules]]])->rules;
    }

    public function testWarnWhenRuleStricterThanPermitAll(): void {
        $w = RuleAccess::conflicts(self::rules([['pattern' => '^/admin', 'roles' => ['admin']]]),
            [self::route('GET', '/admin/x', 'open')]);
        $this->assertSame(['Security: rule #1 (require) overrides #[PermitAll] on GET /admin/x'], $w);
    }

    public function testWarnWhenDenyAllRuleShadowsAttribute(): void {
        $w = RuleAccess::conflicts(self::rules([['pattern' => '^/x', 'access' => 'denyAll']]),
            [self::route('GET', '/x', 'secured'), self::route('GET', '/x/y', 'free')]);
        $this->assertSame(['Security: rule #1 (denyAll) shadows the security attribute on GET /x'], $w);
    }

    public function testWarnWhenPermitAllRuleMatchesSecuredRoute(): void {
        $w = RuleAccess::conflicts(self::rules([['pattern' => '^/public', 'access' => 'permitAll']]),
            [self::route('GET', '/public/{id}', 'secured')]);
        $this->assertCount(1, $w);
        $this->assertStringContainsString('still requires more', $w[0]);
    }

    public function testNoWarnForParametrisedPatternMismatch(): void {
        $w = RuleAccess::conflicts(self::rules([['pattern' => '^/users/42$', 'access' => 'denyAll']]),
            [self::route('GET', '/users/{id}', 'secured')]);
        $this->assertSame([], $w);
    }
}

class ConflictController {
    #[PermitAll]
    public function open(): void {
    }

    #[Secured(roles: ['x'])]
    public function secured(): void {
    }

    public function free(): void {
    }
}
