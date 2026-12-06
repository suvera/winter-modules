<?php
declare(strict_types=1);

namespace test\winterframework\security;

use dev\winterframework\security\authn\jwt\JwksCache;
use dev\winterframework\security\core\exception\SecurityUnavailableException;
use dev\winterframework\test\FakeClock;
use PHPUnit\Framework\TestCase;
use test\winterframework\security\support\FakeFetcher;
use test\winterframework\security\support\Issuers;
use test\winterframework\security\support\KeyFactory;

/** Single-flight under real Swoole coroutines (section 8.3): one fetch, every waiter woken. */
class JwksCacheCoroutineTest extends TestCase {
    private const N = 20;

    protected function setUp(): void {
        if (!function_exists('Swoole\Coroutine\run')) {
            $this->markTestSkipped('needs the swoole extension');
        }
    }

    private static function fetcher(): FakeFetcher {
        $f = new FakeFetcher([Issuers::JWKS => ['keys' => [KeyFactory::rsa()['jwk']]]]);
        $f->yield = 0.05;
        return $f;
    }

    /** @return list<string> one outcome per coroutine: 'keys', or the exception class */
    private static function concurrently(JwksCache $c): array {
        $out = [];
        \Swoole\Coroutine\run(function () use ($c, &$out): void {
            $wg = new \Swoole\Coroutine\WaitGroup();
            for ($n = 0; $n < self::N; $n++) {
                $wg->add();
                \Swoole\Coroutine::create(function () use ($c, &$out, $wg): void {
                    try {
                        $out[] = count($c->keysFor(0)->keys) > 0 ? 'keys' : 'empty';
                    } catch (\Throwable $e) {
                        $out[] = $e::class;
                    } finally {
                        $wg->done();
                    }
                });
            }
            $wg->wait(10);
        });
        return $out;
    }

    public function testConcurrentColdStartFetchesOnce(): void {
        $f = self::fetcher();
        $c = new JwksCache([Issuers::jwks()], $f, new FakeClock(Issuers::NOW * 1000));
        $out = self::concurrently($c);
        $this->assertSame(array_fill(0, self::N, 'keys'), $out);
        $this->assertSame(1, $f->calls, 'single flight: waiters never fetch');
        $this->assertSame(0, $c->waiterCount(0));
    }

    public function testFetchFailureWakesAllWaiters(): void {
        $f = self::fetcher();
        $f->fail = true;
        $c = new JwksCache([Issuers::jwks()], $f, new FakeClock(Issuers::NOW * 1000));
        $start = microtime(true);
        $out = self::concurrently($c);
        $this->assertSame(array_fill(0, self::N, SecurityUnavailableException::class), $out);
        $this->assertSame(1, $f->calls);
        $this->assertSame(0, $c->waiterCount(0));
        $this->assertLessThan(2.0, microtime(true) - $start, 'waiters were woken, not timed out');
    }

    public function testStaleEntryRefreshedOnceInBackground(): void {
        $f = self::fetcher();
        $clock = new FakeClock(Issuers::NOW * 1000);
        $c = new JwksCache([Issuers::jwks(['ttlSeconds' => 600, 'maxStaleSeconds' => 3600])], $f, $clock);
        $c->keysFor(0);
        $this->assertSame(1, $f->calls);
        $clock->advanceMs(700_000);
        $out = self::concurrently($c);
        $this->assertSame(array_fill(0, self::N, 'keys'), $out, 'stale keys served without waiting');
        $this->assertSame(2, $f->calls, 'exactly one background refetch');
    }
}
