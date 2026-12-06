<?php
declare(strict_types=1);

namespace test\winterframework\security;

use dev\winterframework\security\crypto\PasswordHasher;
use PHPUnit\Framework\TestCase;

class PasswordHasherTest extends TestCase {
    private const ARGON = ['memory_cost' => 8192, 'time_cost' => 1, 'threads' => 1];

    public function testArgon2idWhenAvailable(): void {
        if (!defined('PASSWORD_ARGON2ID')) {
            $this->markTestSkipped('argon2id not built into PHP');
        }
        $h = new PasswordHasher('argon2id', self::ARGON);
        $hash = $h->hash('s3cret');
        $this->assertStringStartsWith('$argon2id$', $hash);
        $this->assertTrue($h->verify('s3cret', $hash));
        $this->assertFalse($h->verify('wrong', $hash));
    }

    public function testBcryptFallback(): void {
        $h = new PasswordHasher('argon2id', self::ARGON, 10, false);
        $this->assertSame('bcrypt', $h->algorithm());
        $this->assertStringStartsWith('$2y$10$', $h->hash('x'));
    }

    public function testNeedsRehash(): void {
        $old = new PasswordHasher('bcrypt', self::ARGON, 10);
        $new = new PasswordHasher('bcrypt', self::ARGON, 11);
        $hash = $old->hash('p');
        $this->assertFalse($old->needsRehash($hash));
        $this->assertTrue($new->needsRehash($hash));
    }

    public function testDummyHashVerifiesFalse(): void {
        $h = new PasswordHasher('bcrypt', self::ARGON, 10);
        $this->assertFalse($h->verify('anything', null));
        $this->assertFalse($h->verify('', ''));
        $this->assertSame($h->dummyHash(), $h->dummyHash());
    }
}
