<?php
declare(strict_types=1);

namespace test\winterframework\security;

use dev\winterframework\security\authz\expr\ExpressionSyntaxException;
use dev\winterframework\security\authz\expr\Node;
use dev\winterframework\security\authz\expr\Parser;
use dev\winterframework\security\authz\Verdict;
use dev\winterframework\security\stereotype\PreAuthorize;
use PHPUnit\Framework\TestCase;

class ExpressionParserTest extends TestCase {

    private function syntaxError(string $src): void {
        try {
            Parser::parse($src);
            $this->fail('parsed: ' . $src);
        } catch (ExpressionSyntaxException $e) {
            $this->assertSame('WINTER-SEC-0010', $e->getWinterErrorCode()->value);
        }
    }

    public function testPrecedenceAndOrNot(): void {
        $e = Parser::parse("hasRole('a') or hasRole('b') and not hasRole('c')");
        $this->assertSame(Node::OR, $e->root->kind);
        $this->assertSame(Node::AND, $e->root->children[1]->kind);
        $this->assertSame(Node::NOT, $e->root->children[1]->children[1]->kind);
        $p = Parser::parse("(hasRole('a') or hasRole('b')) and isAuthenticated()");
        $this->assertSame(Node::AND, $p->root->kind);
    }

    public function testHasRoleCall(): void {
        $e = Parser::parse("hasRole('admin')");
        $this->assertSame(Node::CALL, $e->root->kind);
        $this->assertSame('hasRole', $e->root->value);
        $this->syntaxError("hasRole()");
        $this->syntaxError("hasRole('a', 'b')");
        $this->syntaxError("hasRole(1)");
    }

    public function testArgRefUsesComponentNameSyntax(): void {
        $e = Parser::parse("#{order.getOwnerId()} == principal.name");
        $this->assertSame(['order'], $e->argRoots);
        $this->assertSame(Node::ARG, $e->root->children[0]->kind);
        $this->assertSame('return $order->getOwnerId();', $e->root->children[0]->value);
        $this->syntaxError("#{order.\$x} == 'a'");
        $this->syntaxError("#{order;exit()} == 'a'");
        $this->syntaxError("#{order.ownerId} == 'a'");
    }

    public function testUnknownFunctionFailsAtParse(): void {
        $this->syntaxError("hasGroup('a')");
        $this->syntaxError("system('ls')");
        $this->syntaxError("principal.password == 'x'");
    }

    public function testReservedParamNameFails(): void {
        $m = new \ReflectionMethod(ReservedFixture::class, 'run');
        $attr = new PreAuthorize("isAuthenticated()");
        $this->expectException(ExpressionSyntaxException::class);
        $attr->init(\dev\winterframework\reflection\ref\RefMethod::getInstance($m));
    }

    public function testNoPhpInjection(): void {
        $this->syntaxError("hasRole('a') ; system('x')");
        $this->syntaxError("hasRole('a') || 1");
        $this->syntaxError("hasRole('a') and `id`");
        $this->syntaxError("\$x == 1");
    }

    public function testStringEscapes(): void {
        $e = Parser::parse("principal.name == 'o\\'brien'");
        $this->assertSame("o'brien", $e->root->children[1]->value);
        $this->syntaxError("principal.name == 'open");
    }

    public function testListsAndLiterals(): void {
        $e = Parser::parse("principal.tenant in ['a', 'b'] and true != false and 1 == 1 and null == null");
        $this->assertSame(Node::AND, $e->root->kind);
        $this->syntaxError("principal.tenant in [['a']]");
    }

    public function testStaticVerdicts(): void {
        $this->assertSame(Verdict::DENY, Parser::parse('denyAll()')->staticVerdict());
        $this->assertSame(Verdict::ANONYMOUS_OK, Parser::parse("isAnonymous() or hasRole('x')")->staticVerdict());
        $this->assertSame(Verdict::ANONYMOUS_OK, Parser::parse("permitAll()")->staticVerdict());
        $this->assertSame(Verdict::AUTHENTICATED, Parser::parse("hasRole('x')")->staticVerdict());
        $this->assertSame(Verdict::AUTHENTICATED, Parser::parse("#{o.getId()} == principal.name")->staticVerdict(),
            'a principal reference never matches an anonymous caller');
        $this->assertSame(Verdict::ANONYMOUS_OK, Parser::parse("#{o.isPublic()} == true")->staticVerdict());
        $this->assertSame(Verdict::AUTHENTICATED, Parser::parse("hasPermission(#{d}, 'x')")->staticVerdict());
    }

    public function testNegatedPrincipalChecksNeedAPrincipal(): void {
        // Design 06 section 6.2: a branch using a role/scope/authority function, isAuthenticated(),
        // principal.* or hasPermission is never anonymous-satisfiable, negated or not.
        foreach (["not hasRole('suspended')", "not principal.tenant == 'blocked'", "not hasScope('x')",
                     "not hasAuthority('x')", "not isAuthenticated()", "not hasPermission(#{d}, 'x')",
                     "not (hasRole('a') and false)", "not (hasRole('a') or false)",
                     "#{o.isPublic()} == true and not hasRole('x')"] as $src) {
            $this->assertSame(Verdict::AUTHENTICATED, Parser::parse($src)->staticVerdict(), $src);
        }
        $this->assertSame(Verdict::ANONYMOUS_OK, Parser::parse("isAnonymous() or not hasRole('x')")->staticVerdict(),
            'another branch may still let an anonymous caller in');
        $this->assertSame(Verdict::ANONYMOUS_OK, Parser::parse("not denyAll()")->staticVerdict());
    }

    public function testDepthAndLengthCapped(): void {
        $this->syntaxError(str_repeat('(', 40) . 'permitAll()' . str_repeat(')', 40));
        $this->syntaxError(str_repeat('not ', 40) . 'permitAll()');
        $this->syntaxError("hasRole('" . str_repeat('a', 3000) . "')");
    }
}

class ReservedFixture {
    public function run(string $principal): void {
    }
}
