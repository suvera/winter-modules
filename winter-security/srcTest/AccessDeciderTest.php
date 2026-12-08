<?php
declare(strict_types=1);

namespace test\winterframework\security;

use dev\winterframework\security\authz\AccessDecider;
use dev\winterframework\security\authz\AttributeResolver;
use dev\winterframework\security\authz\AttributeSecurity;
use dev\winterframework\security\authz\Decision;
use dev\winterframework\security\core\AuthenticatedPrincipal;
use dev\winterframework\security\core\AuthenticationMethod;
use dev\winterframework\security\core\SecurityContext;
use dev\winterframework\security\SecurityBootView;
use dev\winterframework\security\stereotype\PermitAll;
use dev\winterframework\security\stereotype\PreAuthorize;
use dev\winterframework\security\stereotype\Secured;
use PHPUnit\Framework\TestCase;

class AccessDeciderTest extends TestCase {

    private static function view(array $rules, string $default = 'authenticated'): SecurityBootView {
        return SecurityBootView::fromArray(['security' => ['web' => ['defaultAccess' => $default, 'rules' => $rules]]]);
    }

    private static function user(array $roles = [], array $scopes = []): SecurityContext {
        return new SecurityContext(new AuthenticatedPrincipal('u', AuthenticationMethod::JWT, $roles, $scopes));
    }

    private static function attr(string $method): AttributeSecurity {
        $cls = $method === 'free' ? DeciderPlain::class : DeciderController::class;
        return AttributeResolver::forRoute(new \ReflectionMethod($cls, $method));
    }

    private static function decide(SecurityContext $c, string $method, SecurityBootView $v, string $path, string $http = 'GET'): string {
        return AccessDecider::decide($c, self::attr($method), $v->rules, $http, $path)->outcome;
    }

    public function testMethodPermitAllBeatsClassSecured(): void {
        $v = self::view([]);
        $this->assertSame(Decision::PERMIT, self::decide(SecurityContext::anonymous(), 'open', $v, '/x'));
        $this->assertSame(Decision::FORBIDDEN, self::decide(self::user(), 'plain', $v, '/x'), 'class #[Secured(roles: staff)]');
        $this->assertSame(Decision::PERMIT, self::decide(self::user(['staff']), 'plain', $v, '/x'));
    }

    public function testPermitAllDoesNotOverrideMatchingRoleRule(): void {
        $v = self::view([['pattern' => '^/admin(/|$)', 'roles' => ['admin']]]);
        $this->assertSame(Decision::UNAUTHENTICATED, self::decide(SecurityContext::anonymous(), 'open', $v, '/admin/x'));
        $this->assertSame(Decision::FORBIDDEN, self::decide(self::user(), 'open', $v, '/admin/x'));
        $this->assertSame(Decision::PERMIT, self::decide(self::user(['admin']), 'open', $v, '/admin/x'));
    }

    public function testPermitAllOverridesDefaultAccess(): void {
        $this->assertSame(Decision::PERMIT, self::decide(SecurityContext::anonymous(), 'open', self::view([]), '/p'));
        $this->assertSame(Decision::UNAUTHENTICATED,
            self::decide(SecurityContext::anonymous(), 'free', self::view([]), '/p'), 'no attribute: default applies');
    }

    public function testRuleAndAttributeBothRequired(): void {
        $v = self::view([['pattern' => '^/reports', 'scopes' => ['reports.read']]]);
        $this->assertSame(Decision::FORBIDDEN, self::decide(self::user([], ['reports.read']), 'analyst', $v, '/reports'));
        $this->assertSame(Decision::INSUFFICIENT_SCOPE, self::decide(self::user(['analyst']), 'analyst', $v, '/reports'));
        $this->assertSame(Decision::PERMIT, self::decide(self::user(['analyst'], ['reports.read']), 'analyst', $v, '/reports'));
    }

    public function testPreAuthorizeStaticGateAnonymousAllowed(): void {
        $this->assertSame(Decision::PERMIT, self::decide(SecurityContext::anonymous(), 'anonOrAdmin', self::view([]), '/p'));
    }

    public function testPreAuthorizeStaticGateRequiresAuth(): void {
        $this->assertSame(Decision::UNAUTHENTICATED, self::decide(SecurityContext::anonymous(), 'adminExpr', self::view([]), '/p'));
        $this->assertSame(Decision::PERMIT, self::decide(self::user(), 'adminExpr', self::view([]), '/p'), 'AOP decides the rest');
    }

    public function testNegatedRoleCheckStillRequiresAuth(): void {
        // "any logged-in user who is not suspended": an anonymous caller gets 401, not the handler.
        $this->assertSame(Decision::UNAUTHENTICATED, self::decide(SecurityContext::anonymous(), 'notSuspended', self::view([]), '/p'));
        $this->assertSame(Decision::PERMIT, self::decide(self::user(), 'notSuspended', self::view([]), '/p'));
    }

    public function testDenyAllRuleBeatsPermitAll(): void {
        $v = self::view([['pattern' => '^/internal', 'access' => 'denyAll']]);
        $this->assertSame(Decision::UNAUTHENTICATED, self::decide(SecurityContext::anonymous(), 'open', $v, '/internal'));
        $this->assertSame(Decision::FORBIDDEN, self::decide(self::user(['admin']), 'open', $v, '/internal'));
    }

    public function testFirstRuleWins(): void {
        $v = self::view([['pattern' => '^/a/public', 'access' => 'permitAll'], ['pattern' => '^/a', 'roles' => ['x']]]);
        $this->assertSame(Decision::PERMIT, self::decide(SecurityContext::anonymous(), 'free', $v, '/a/public'));
        $this->assertSame(Decision::UNAUTHENTICATED, self::decide(SecurityContext::anonymous(), 'free', $v, '/a/other'));
        $m = self::view([['pattern' => '^/w', 'methods' => ['POST'], 'roles' => ['w']]], 'permitAll');
        $this->assertSame(Decision::PERMIT, self::decide(SecurityContext::anonymous(), 'free', $m, '/w', 'GET'));
        $this->assertSame(Decision::UNAUTHENTICATED, self::decide(SecurityContext::anonymous(), 'free', $m, '/w', 'POST'));
    }

    public function testDefaultAuthenticated(): void {
        $this->assertSame(Decision::UNAUTHENTICATED, self::decide(SecurityContext::anonymous(), 'free', self::view([]), '/x'));
        $this->assertSame(Decision::PERMIT, self::decide(self::user(), 'free', self::view([]), '/x'));
        $this->assertSame(Decision::FORBIDDEN, self::decide(self::user(), 'free', self::view([], 'denyAll'), '/x'));
    }

    public function testAnonymousGets401AuthenticatedGets403(): void {
        $v = self::view([['pattern' => '^/s', 'roles' => ['r']]]);
        $this->assertSame(Decision::UNAUTHENTICATED, self::decide(SecurityContext::anonymous(), 'free', $v, '/s'));
        $this->assertSame(Decision::FORBIDDEN, self::decide(self::user(), 'free', $v, '/s'));
    }

    public function testInsufficientScopeDecision(): void {
        $v = self::view([['pattern' => '^/r', 'scopes' => ['a', 'b']]]);
        $d = AccessDecider::decide(self::user(), self::attr('free'), $v->rules, 'GET', '/r');
        $this->assertSame(Decision::INSUFFICIENT_SCOPE, $d->outcome);
        $this->assertSame(['a', 'b'], $d->requiredScopes);
    }

    public function testPathRuleMatchesDoubleSlash(): void {
        $v = self::view([['pattern' => '^/admin(/|$)', 'roles' => ['admin']]]);
        $path = \dev\winterframework\core\web\DispatcherServlet::routingPath('//admin//x?y=1', '');
        $this->assertSame(Decision::FORBIDDEN, self::decide(self::user(), 'free', $v, $path));
    }

    public function testPathRuleMatchesWithContextPath(): void {
        $v = self::view([['pattern' => '^/admin(/|$)', 'roles' => ['admin']]]);
        $path = \dev\winterframework\core\web\DispatcherServlet::routingPath('/ctx/admin/x', '/ctx');
        $this->assertSame('/admin/x', $path);
        $this->assertSame(Decision::FORBIDDEN, self::decide(self::user(), 'free', $v, $path));
    }

    public function testPercentEncodedPathDoesNotMatchRule(): void {
        // Routing does not decode %69 either, so /adm%69n never reaches the admin route.
        $v = self::view([['pattern' => '^/admin(/|$)', 'roles' => ['admin']]], 'permitAll');
        $this->assertSame(Decision::PERMIT, self::decide(self::user(), 'free', $v, '/adm%69n'));
    }
}

#[Secured(roles: ['staff'])]
class DeciderController {
    #[PermitAll]
    public function open(): void {
    }

    public function plain(): void {
    }

    #[Secured(roles: ['analyst'])]
    public function analyst(): void {
    }

    #[PreAuthorize("isAnonymous() or hasRole('admin')")]
    public function anonOrAdmin(): void {
    }

    #[PreAuthorize("not hasRole('suspended')")]
    public function notSuspended(): void {
    }

    #[PreAuthorize("hasRole('admin')")]
    public function adminExpr(): void {
    }
}

class DeciderPlain {
    public function free(): void {
    }
}
