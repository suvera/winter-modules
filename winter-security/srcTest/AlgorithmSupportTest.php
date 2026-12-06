<?php
declare(strict_types=1);

namespace test\winterframework\security;

use dev\winterframework\exception\ModuleException;
use dev\winterframework\security\authn\jwt\AlgorithmSupport;
use dev\winterframework\security\SecurityBootView;
use dev\winterframework\security\SecurityConfig;
use PHPUnit\Framework\TestCase;

class AlgorithmSupportTest extends TestCase {

    private static function boot(array $algs, ?array $lib = null, ?callable $prereq = null): SecurityConfig {
        $raw = ['security' => ['jwt' => ['issuers' => [[
            'issuer' => 'https://idp', 'jwksUri' => 'https://idp/certs', 'audiences' => ['a'], 'algorithms' => $algs,
        ]]]]];
        return SecurityConfig::fromArray($raw, SecurityBootView::fromArray($raw), null, $lib, $prereq);
    }

    private function bootFails(array $algs, string $needle, ?array $lib = null, ?callable $prereq = null): void {
        try {
            self::boot($algs, $lib, $prereq);
            $this->fail('boot accepted ' . implode(',', $algs));
        } catch (ModuleException $e) {
            $this->assertStringContainsString($needle, $e->getMessage());
            $this->assertSame('WINTER-SEC-0011', $e->getWinterErrorCode()->value);
        }
    }

    public function testUnsupportedAlgorithmFailsBoot(): void {
        $this->bootFails(['ES512'], 'not supported by winter-security');
    }

    public function testPsAlgorithmWithoutPhpseclibFailsBoot(): void {
        $this->bootFails(['PS256'], 'phpseclib', null, fn(string $p) => $p !== 'phpseclib');
    }

    public function testEdDsaWithoutSodiumFailsBoot(): void {
        $this->bootFails(['EdDSA'], 'sodium', null, fn(string $p) => $p !== 'sodium');
        $this->assertSame(['EdDSA'], self::boot(['EdDSA'], null, fn() => true)->issuers[0]->algorithms);
    }

    public function testAllowListCheckedAgainstSupportedAlgsMap(): void {
        // php-jwt 7.2 has PS256 but not PS384/PS512.
        $this->bootFails(['PS384'], 'installed firebase/php-jwt', null, fn() => true);
        $this->bootFails(['RS256'], 'installed firebase/php-jwt', ['ES256']);
    }

    public function testAlgorithmOutsideModuleListFailsEvenIfLibrarySupportsIt(): void {
        $this->assertContains('ES256K', array_keys(\Firebase\JWT\JWT::$supported_algs));
        $this->bootFails(['ES256K'], 'not supported by winter-security');
        $this->bootFails(['none'], 'never accepted');
        $this->bootFails(['NONE'], 'never accepted');
    }

    public function testHsInJwksIssuerFailsBoot(): void {
        $this->bootFails(['HS256'], 'sharedSecretIssuers');
        $this->assertNotNull(AlgorithmSupport::problem('RS256', false), 'RS* never in a shared-secret issuer');
    }
}
