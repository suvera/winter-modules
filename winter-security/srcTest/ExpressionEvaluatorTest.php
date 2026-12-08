<?php
declare(strict_types=1);

namespace test\winterframework\security;

use dev\winterframework\security\authz\expr\Evaluator;
use dev\winterframework\security\authz\expr\Parser;
use dev\winterframework\security\authz\PermissionEvaluator;
use dev\winterframework\security\core\AuthenticatedPrincipal;
use dev\winterframework\security\core\AuthenticationMethod;
use dev\winterframework\security\core\Principal;
use PHPUnit\Framework\TestCase;

class ExpressionEvaluatorTest extends TestCase {

    private static function p(string $name = 'alice', array $roles = [], ?string $tenant = 't1'): Principal {
        return new AuthenticatedPrincipal($name, AuthenticationMethod::JWT, $roles, ['docs.read'], ['orders:refund'],
            ['dept' => ['id' => 'ops']], 'iss', null, $tenant);
    }

    private static function allows(string $expr, ?Principal $p, array $args = [], ?PermissionEvaluator $pe = null): bool {
        return Evaluator::allows(Parser::parse($expr), $p, $args, $pe, 'Test::m');
    }

    public function testOwnerCheck(): void {
        $order = new OrderFixture('alice');
        $e = "hasRole('admin') or #{order.getOwnerId()} == principal.name";
        $this->assertTrue(self::allows($e, self::p('alice'), ['order' => $order]));
        $this->assertFalse(self::allows($e, self::p('bob'), ['order' => $order]));
        $this->assertTrue(self::allows($e, self::p('bob', ['admin']), ['order' => $order]));
        $this->assertFalse(self::allows($e, null, ['order' => new OrderFixture(null)]), 'null owner never matches anonymous');
        $this->assertFalse(self::allows("principal.name != 'bob'", null), 'anonymous fails != too');
    }

    public function testNegatedPrincipalChecksDenyAnonymous(): void {
        foreach (["not hasRole('suspended')", "not principal.tenant == 'blocked'", "not isAuthenticated()",
                     "not (hasRole('a') and false)", "not hasPermission(#{d}, 'x')"] as $e) {
            $this->assertFalse(self::allows($e, null, ['d' => 'd1']), $e);
        }
        // With a principal the negation works as written.
        $this->assertTrue(self::allows("not hasRole('suspended')", self::p('alice', ['user'])));
        $this->assertFalse(self::allows("not hasRole('suspended')", self::p('alice', ['suspended'])));
        $this->assertTrue(self::allows("not principal.tenant == 'blocked'", self::p()));
        $this->assertTrue(self::allows("isAnonymous() or not hasRole('x')", null), 'the isAnonymous() branch');
    }

    public function testInListLiteral(): void {
        $this->assertTrue(self::allows("principal.tenant in ['t1', 't2']", self::p()));
        $this->assertFalse(self::allows("principal.tenant in ['t2']", self::p()));
        $this->assertTrue(self::allows("principal.claim('dept.id') == 'ops'", self::p()));
        $this->assertTrue(self::allows("hasAuthority('orders:refund') and hasScope('docs.read')", self::p()));
        $this->assertTrue(self::allows("hasAllRoles('a', 'b')", self::p('x', ['a', 'b'])));
        $this->assertFalse(self::allows("hasAllRoles('a', 'b')", self::p('x', ['a'])));
    }

    public function testHasPermissionWithoutEvaluatorDenies(): void {
        $this->assertFalse(self::allows("hasPermission(#{doc}, 'documents:share')", self::p(), ['doc' => 'd1']));
        $pe = new class implements PermissionEvaluator {
            public function hasPermission(Principal $principal, mixed $target, string $permission): bool {
                return $target === 'd1' && $permission === 'documents:share' && $principal->getName() === 'alice';
            }
        };
        $this->assertTrue(self::allows("hasPermission(#{doc}, 'documents:share')", self::p(), ['doc' => 'd1'], $pe));
        $this->assertFalse(self::allows("hasPermission(#{doc}, 'documents:share')", null, ['doc' => 'd1'], $pe));
    }

    public function testEvaluatorExceptionDenies(): void {
        $pe = new class implements PermissionEvaluator {
            public function hasPermission(Principal $principal, mixed $target, string $permission): bool {
                throw new \RuntimeException('db down');
            }
        };
        $this->assertFalse(self::allows("hasPermission(#{doc}, 'x')", self::p(), ['doc' => 1], $pe));
        $this->assertFalse(self::allows("#{order.explode()} == 'a'", self::p(), ['order' => new OrderFixture('a')]));
        $this->assertFalse(self::allows("#{missing.getId()} == 'a'", self::p(), []));
        $this->assertFalse(self::allows("#{missing} == null", self::p(), []), 'an unknown parameter is an error, not null');
    }

    public function testArrayComparisonDenies(): void {
        $this->assertFalse(self::allows("#{list} == 'a'", self::p(), ['list' => ['a']]));
        $this->assertFalse(self::allows("#{obj} == 'a'", self::p(), ['obj' => new \stdClass()]));
        $this->assertFalse(self::allows("1 == '1'", self::p()), 'strict comparison');
    }

    public function testTargetRefersToTheBean(): void {
        $this->assertTrue(self::allows("#{target.getOwnerId()} == principal.name", self::p(),
            ['target' => new OrderFixture('alice')]));
    }
}

class OrderFixture {
    public function __construct(private ?string $owner) {
    }

    public function getOwnerId(): ?string {
        return $this->owner;
    }

    public function explode(): string {
        throw new \LogicException('boom');
    }
}
