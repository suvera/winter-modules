<?php
declare(strict_types=1);

namespace test\winterframework\security;

use dev\winterframework\security\core\Credential;
use dev\winterframework\security\core\SecurityContext;
use PHPUnit\Framework\TestCase;

class CredentialTest extends TestCase {

    public function testSerializeThrows(): void {
        try {
            serialize(new SecurityContext(null, new Credential('secret-token', 'Bearer')));
            $this->fail('credential serialized');
        } catch (\LogicException $e) {
            $this->assertSame('WINTER-SEC-0006', $e->getWinterErrorCode()->value);
            $this->assertStringNotContainsString('secret-token', $e->getMessage());
        }
    }

    public function testDebugInfoMasked(): void {
        $c = new Credential('secret-token', 'Bearer');
        $this->assertStringNotContainsString('secret-token', print_r($c, true));
        $this->assertStringNotContainsString('secret-token', var_export($c->__debugInfo(), true));
        $this->assertSame('secret-token', $c->reveal());
    }
}
