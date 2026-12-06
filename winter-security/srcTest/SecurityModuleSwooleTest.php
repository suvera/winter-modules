<?php
declare(strict_types=1);

namespace test\winterframework\security;

use dev\winterframework\core\context\ApplicationContext;
use dev\winterframework\security\authn\jwt\JwksCache;
use dev\winterframework\security\core\exception\SecurityUnavailableException;
use dev\winterframework\security\core\SecurityContext;
use dev\winterframework\security\core\SecurityContextHolder;
use dev\winterframework\security\core\SystemPrincipal;
use dev\winterframework\test\FakeClock;
use PHPUnit\Framework\TestCase;
use test\winterframework\security\support\FakeFetcher;
use test\winterframework\security\support\Issuers;
use test\winterframework\security\support\TestRequest;

/** Caller isolation and JWKS limits under real Swoole coroutines. */
class SecurityModuleSwooleTest extends TestCase {

    protected function setUp(): void {
        if (!function_exists('Swoole\Coroutine\run')) {
            $this->markTestSkipped('needs the swoole extension');
        }
    }

    /** A holder whose "current request" is the one bound in the running coroutine, as the dispatcher does. */
    private function holder(): SecurityContextHolder {
        $app = $this->createStub(ApplicationContext::class);
        $app->method('getCurrentHttpRequest')->willReturnCallback(
            fn() => \Swoole\Coroutine::getContext()['req'] ?? null);
        return SecurityContextHolder::of($app);
    }

    private static function bind(string $name): void {
        $req = new TestRequest();
        $req->setAttribute(SecurityContextHolder::ATTRIBUTE, new SecurityContext(SystemPrincipal::named($name)));
        \Swoole\Coroutine::getContext()['req'] = $req;
    }

    public function testConcurrentRequestsSeeOwnPrincipal(): void {
        $h = $this->holder();
        $seen = [];
        \Swoole\Coroutine\run(function () use ($h, &$seen): void {
            foreach (['alice', 'bob'] as $who) {
                \Swoole\Coroutine::create(function () use ($h, $who, &$seen): void {
                    self::bind($who);
                    for ($i = 0; $i < 3; $i++) {
                        \Swoole\Coroutine::sleep(0.01);   // interleave the two requests
                        $seen[$who][] = $h->getPrincipal()?->getName();
                        $seen[$who][] = $h->runAs(SystemPrincipal::named($who . '-job'),
                            fn() => (\Swoole\Coroutine::sleep(0.005) ?: true) ? $h->getPrincipal()->getName() : null);
                    }
                });
            }
        });
        $this->assertSame(array_merge(...array_fill(0, 3, ['alice', 'alice-job'])), $seen['alice']);
        $this->assertSame(array_merge(...array_fill(0, 3, ['bob', 'bob-job'])), $seen['bob']);
    }

    public function testChildCoroutineIsAnonymous(): void {
        $h = $this->holder();
        $child = 'unset';
        $childInRunAs = 'unset';
        \Swoole\Coroutine\run(function () use ($h, &$child, &$childInRunAs): void {
            self::bind('alice');
            $wg = new \Swoole\Coroutine\WaitGroup(2);
            \Swoole\Coroutine::create(function () use ($h, &$child, $wg): void {
                $child = $h->getPrincipal()?->getName();
                $wg->done();
            });
            $h->runAs(SystemPrincipal::named('batch'), function () use ($h, &$childInRunAs, $wg): void {
                \Swoole\Coroutine::create(function () use ($h, &$childInRunAs, $wg): void {
                    $childInRunAs = $h->getPrincipal()?->getName();
                    $wg->done();
                });
            });
            $wg->wait(5);
        });
        $this->assertNull($child, 'a child coroutine has no request, so no caller');
        $this->assertNull($childInRunAs, 'runAs does not leak into child coroutines');
    }

    public function testWaiterCapReturns503(): void {
        $f = new FakeFetcher([Issuers::JWKS => ['keys' => [\test\winterframework\security\support\KeyFactory::rsa()['jwk']]]]);
        $f->yield = 0.2;
        $c = new JwksCache([Issuers::jwks()], $f, new FakeClock(Issuers::NOW * 1000));
        $n = JwksCache::MAX_WAITERS_PER_ISSUER + 6;
        $out = [];
        \Swoole\Coroutine\run(function () use ($c, $n, &$out): void {
            $wg = new \Swoole\Coroutine\WaitGroup($n);
            for ($i = 0; $i < $n; $i++) {
                \Swoole\Coroutine::create(function () use ($c, &$out, $wg): void {
                    try {
                        $c->keysFor(0);
                        $out[] = 'keys';
                    } catch (SecurityUnavailableException) {
                        $out[] = '503';
                    } finally {
                        $wg->done();
                    }
                });
            }
            $wg->wait(10);
        });
        $counts = array_count_values($out);
        $this->assertSame(JwksCache::MAX_WAITERS_PER_ISSUER + 1, $counts['keys'] ?? 0, 'the fetcher plus every admitted waiter');
        $this->assertSame(5, $counts['503'] ?? 0, 'waiters beyond the cap fail fast');
        $this->assertSame(1, $f->calls);
        $this->assertSame(0, $c->waiterCount(0));
    }
}
