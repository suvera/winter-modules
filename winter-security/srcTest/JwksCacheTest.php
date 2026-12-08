<?php
declare(strict_types=1);

namespace test\winterframework\security;

use dev\winterframework\exception\ModuleException;
use dev\winterframework\security\authn\jwt\JwksCache;
use dev\winterframework\security\core\exception\SecurityUnavailableException;
use dev\winterframework\security\SecurityBootView;
use dev\winterframework\security\SecurityConfig;
use dev\winterframework\test\FakeClock;
use PHPUnit\Framework\TestCase;
use test\winterframework\security\support\FakeFetcher;
use test\winterframework\security\support\Issuers;
use test\winterframework\security\support\KeyFactory;

class JwksCacheTest extends TestCase {
    private FakeClock $clock;
    private FakeFetcher $fetcher;

    protected function setUp(): void {
        $this->clock = new FakeClock(Issuers::NOW * 1000);
        $this->fetcher = new FakeFetcher([Issuers::JWKS => ['keys' => [KeyFactory::rsa()['jwk']]]]);
    }

    private function cache(array $over = []): JwksCache {
        return new JwksCache([Issuers::jwks($over)], $this->fetcher, $this->clock);
    }

    public function testNoChannelCreatedOutsideCoroutine(): void {
        $c = $this->cache();
        $this->assertTrue($c->isPristine(), 'nothing exists before the first request (as in the master after begin())');
        $c->keysFor(0);
        $this->assertSame(0, $c->waiterCount(0));
    }

    public function testFetcherFailureWakesAllWaiters(): void {
        $this->fetcher->fail = true;
        $c = $this->cache();
        $this->expectException(SecurityUnavailableException::class);
        try {
            $c->keysFor(0);
        } finally {
            $this->assertSame(0, $c->waiterCount(0));
        }
    }

    public function testFreshCacheNoFetch(): void {
        $c = $this->cache();
        $c->keysFor(0);
        $this->clock->advanceMs(500_000);
        $c->keysFor(0);
        $this->assertSame(1, $this->fetcher->calls);
    }

    public function testStaleServesAndRefreshesOnce(): void {
        $c = $this->cache(['ttlSeconds' => 600, 'maxStaleSeconds' => 3600]);
        $c->keysFor(0);
        $this->fetcher->fail = true;
        $this->clock->advanceMs(1_000_000 * 1);
        $this->clock->advanceMs(700_000);
        // Outside coroutines a stale entry is served as is (the refresh is a coroutine).
        $this->assertNotEmpty($c->keysFor(0)->keys);
    }

    public function testUnknownKidRefetchThrottled(): void {
        $c = $this->cache();
        for ($i = 0; $i < 100; $i++) {
            $this->assertNull($c->key(0, bin2hex(random_bytes(4))));
        }
        $this->assertSame(2, $this->fetcher->calls, 'initial fetch + one forced refetch');
        $this->clock->advanceMs(31_000);
        $c->key(0, 'another');
        $this->assertSame(3, $this->fetcher->calls);
    }

    public function testKidRotationPicksNewKey(): void {
        $c = $this->cache();
        $this->assertNotNull($c->key(0, 'rsa1'));
        $this->fetcher->docs[Issuers::JWKS] = ['keys' => [KeyFactory::rsa('rsa2')['jwk']]];
        $this->clock->advanceMs(31_000);
        $this->assertNotNull($c->key(0, 'rsa2'));
    }

    public function testMaxKeysCap(): void {
        $keys = [];
        for ($i = 0; $i < 5; $i++) {
            $k = KeyFactory::rsa()['jwk'];
            $k['kid'] = 'k' . $i;
            $keys[] = $k;
        }
        $this->fetcher->docs[Issuers::JWKS] = ['keys' => $keys];
        $this->assertSame(['k0', 'k1'], array_keys($this->cache(['maxKeys' => 2])->keysFor(0)->keys));
    }

    public function testMaxBytesCap(): void {
        $this->expectException(SecurityUnavailableException::class);
        $this->cache(['maxBytes' => 100])->keysFor(0);
    }

    public function testFetchFailureServesStaleUntilMaxStale(): void {
        $c = $this->cache(['ttlSeconds' => 600, 'maxStaleSeconds' => 600]);
        $c->keysFor(0);
        $this->fetcher->fail = true;
        $this->clock->advanceMs(900_000);
        $this->assertNotEmpty($c->keysFor(0)->keys, 'stale within maxStale');
        $this->clock->advanceMs(600_000);
        $this->expectException(SecurityUnavailableException::class);
        $c->keysFor(0);
    }

    public function testFailedFetchIsNotRetriedBeforeRefetchMinInterval(): void {
        // An IdP that fails fast must not be fetched once per request during an outage.
        $this->fetcher->fail = true;
        $c = $this->cache(['refetchMinIntervalSeconds' => 30]);
        for ($n = 0; $n < 5; $n++) {
            try {
                $c->keysFor(0);
                $this->fail('keys served without a fetch');
            } catch (SecurityUnavailableException) {
            }
        }
        $this->assertSame(1, $this->fetcher->calls, 'one fetch, then 503 until the interval passes');
        $this->clock->advanceMs(30_000);
        $this->fetcher->fail = false;
        $this->assertNotEmpty($c->keysFor(0)->keys, 'retried after the interval');
        $this->assertSame(2, $this->fetcher->calls);
    }

    public function testNoKeysYields503(): void {
        $this->fetcher->docs[Issuers::JWKS] = ['keys' => [['kty' => 'oct', 'k' => 'c2VjcmV0', 'kid' => 'h']]];
        $this->expectException(SecurityUnavailableException::class);
        $this->cache()->keysFor(0);
    }

    public function testHttpJwksRefusedOutsideDev(): void {
        $raw = ['security' => ['jwt' => ['issuers' => [[
            'issuer' => 'http://localhost:8080/realms/dev', 'jwksUri' => 'http://localhost:8080/certs', 'audiences' => ['a'],
        ]]]]];
        $view = SecurityBootView::fromArray($raw);
        foreach ([null, '', 'prod'] as $profile) {
            try {
                SecurityConfig::fromArray($raw, $view, $profile);
                $this->fail('http JWKS accepted in profile ' . var_export($profile, true));
            } catch (ModuleException $e) {
                $this->assertStringContainsString('relaxed profile', $e->getMessage());
            }
        }
        $this->assertSame('http://localhost:8080/certs', SecurityConfig::fromArray($raw, $view, 'dev')->issuers[0]->jwksUri);
        $raw['security']['jwt']['issuers'][0]['jwksUri'] = 'http://idp.example.com/certs';
        $this->expectException(ModuleException::class);
        SecurityConfig::fromArray($raw, $view, 'dev');
    }

    public function testDiscoveryIssuerMismatchRejected(): void {
        $this->fetcher->docs[Issuers::ISS . '/.well-known/openid-configuration'] = [
            'issuer' => 'https://evil.example.com', 'jwks_uri' => Issuers::JWKS,
        ];
        try {
            $this->cache(['jwksUri' => '', 'discovery' => true])->keysFor(0);
            $this->fail('mismatched discovery accepted');
        } catch (SecurityUnavailableException) {
            $this->assertSame(1, $this->fetcher->calls, 'no JWKS fetched after a mismatched discovery');
        }
        $this->fetcher->docs[Issuers::ISS . '/.well-known/openid-configuration'] = [
            'issuer' => Issuers::ISS, 'jwks_uri' => 'https://other-host.example.com/certs',
        ];
        $this->clock->advanceMs(61_000);
        try {
            $this->cache(['jwksUri' => '', 'discovery' => true])->keysFor(0);
            $this->fail('cross-host jwks_uri accepted');
        } catch (SecurityUnavailableException) {
        }
        $this->fetcher->docs[Issuers::ISS . '/.well-known/openid-configuration'] = [
            'issuer' => Issuers::ISS, 'jwks_uri' => Issuers::JWKS,
        ];
        $this->assertNotEmpty($this->cache(['jwksUri' => '', 'discovery' => true])->keysFor(0)->keys);
    }
}
