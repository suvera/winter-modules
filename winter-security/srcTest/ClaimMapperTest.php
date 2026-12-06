<?php
declare(strict_types=1);

namespace test\winterframework\security;

use dev\winterframework\security\authn\jwt\ClaimMapper;
use PHPUnit\Framework\TestCase;
use test\winterframework\security\support\Issuers;

class ClaimMapperTest extends TestCase {

    public function testRolesFromDotPath(): void {
        $p = ClaimMapper::map(Issuers::claims(['realm_access' => ['roles' => ['a', 'b']]]), Issuers::jwks());
        $this->assertSame(['a', 'b'], $p->getRoles());
        $this->assertTrue($p->hasRole('a'));
    }

    public function testScopeStringSplit(): void {
        $this->assertSame(['x', 'y'], ClaimMapper::values(['scope' => " x  y "], 'scope'));
    }

    public function testScpArray(): void {
        $this->assertSame(['x', 'y'], ClaimMapper::values(['scp' => ['x', 'y']], 'scp'));
    }

    public function testOversizedValuesDropped(): void {
        $v = ClaimMapper::values(['r' => array_merge([str_repeat('a', 200), 7, ['n']], array_map(fn($i) => 'r' . $i, range(1, 300)))], 'r');
        $this->assertSame(256, count($v));
        $this->assertSame('r1', $v[0]);
        $this->assertNull(ClaimMapper::map(Issuers::claims(['sub' => str_repeat('s', 300)]), Issuers::jwks()));
        $this->assertNull(ClaimMapper::map(Issuers::claims(['sub' => '']), Issuers::jwks()));
    }

    public function testTenantClaim(): void {
        $p = ClaimMapper::map(Issuers::claims(['org' => ['id' => 'acme']]), Issuers::jwks(['tenantClaim' => 'org.id']));
        $this->assertSame('acme', $p->getTenant());
    }
}
