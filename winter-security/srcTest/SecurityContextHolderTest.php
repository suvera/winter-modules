<?php
declare(strict_types=1);

namespace test\winterframework\security;

use dev\winterframework\security\core\AuthenticatedPrincipal;
use dev\winterframework\security\core\AuthenticationMethod;
use dev\winterframework\security\core\Credential;
use dev\winterframework\security\core\SecurityContext;
use dev\winterframework\security\core\SecurityContextHolder;
use dev\winterframework\security\core\SystemPrincipal;
use PHPUnit\Framework\TestCase;

class SecurityContextHolderTest extends TestCase {

    public function testAnonymousOutsideRequest(): void {
        $h = new SecurityContextHolder();
        $this->assertFalse($h->getContext()->isAuthenticated());
        $this->assertNull($h->getPrincipal());
        $this->expectException(\dev\winterframework\security\core\exception\AuthenticationRequiredException::class);
        $h->requirePrincipal();
    }

    public function testRunAsNestsAndRestores(): void {
        $h = new SecurityContextHolder();
        $out = $h->runAs(SystemPrincipal::named('batch', ['ops']), function () use ($h) {
            $outer = $h->getPrincipal()->getName();
            $inner = $h->runAs(SystemPrincipal::named('inner'), fn() => $h->getPrincipal()->getName());
            return [$outer, $inner, $h->getPrincipal()->getName()];
        });
        $this->assertSame(['batch', 'inner', 'batch'], $out);
        $this->assertNull($h->getPrincipal());
    }

    public function testRunAsRestoresOnThrow(): void {
        $h = new SecurityContextHolder();
        try {
            $h->runAs(SystemPrincipal::named('x'), fn() => throw new \RuntimeException('boom'));
        } catch (\RuntimeException) {
        }
        $this->assertNull($h->getPrincipal());
    }

    public function testSnapshotHasNoCredential(): void {
        $h = new SecurityContextHolder();
        $p = new AuthenticatedPrincipal('alice', AuthenticationMethod::JWT, ['r'], ['s'], [], ['sub' => 'alice'], 'iss', 123, 't');
        $snap = $h->runAs($p, fn() => $h->snapshot());
        $this->assertSame('alice', $snap['name']);
        $this->assertStringNotContainsString('Bearer', json_encode($snap));
        $back = AuthenticatedPrincipal::fromArray($snap);
        $this->assertEquals($p, $back);
        $this->assertSame([], array_filter($snap, 'is_object'));
    }

    public function testFromArrayRejectsGarbage(): void {
        $this->expectException(\InvalidArgumentException::class);
        AuthenticatedPrincipal::fromArray(['name' => 'x', 'method' => 'nope']);
    }

    public function testContextFromRequestAttribute(): void {
        $ctx = new SecurityContext(SystemPrincipal::named('req'), new Credential('t', 'Bearer'));
        $this->assertSame('req', $ctx->principal->getName());
    }
}
