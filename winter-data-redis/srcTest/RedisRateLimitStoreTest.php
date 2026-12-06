<?php
declare(strict_types=1);

/**
 * Needs a disposable Redis; skipped unless REDIS_TEST_PORT is set:
 *
 *   docker run -d --rm --name winter-modules-test-redis -p 127.0.0.1:16379:6379 redis:7.4-alpine
 *   REDIS_TEST_PORT=16379 WINTER_BOOT_SRC=../winter-boot/src php winter-data-redis/srcTest/RedisRateLimitStoreTest.php
 *
 * Needs a winter-boot with rate limiting (2.4+).
 */

require __DIR__ . '/../../srcTestBootstrap.php';

use dev\winterframework\data\redis\phpredis\PhpRedisTemplate;
use dev\winterframework\data\redis\resilience\RedisRateLimitStore;
use dev\winterframework\resilience\ratelimit\RateLimitAlgorithm;
use dev\winterframework\resilience\ratelimit\RateLimitSpec;
use dev\winterframework\resilience\StoreScope;

$port = intval(getenv('REDIS_TEST_PORT') ?: 0);
if ($port <= 0) {
    echo "RedisRateLimitStoreTest skipped (set REDIS_TEST_PORT)\n";
    exit(0);
}

/** Two templates stand in for two pods. */
$pod1 = new PhpRedisTemplate(['name' => 'rl1', 'host' => '127.0.0.1', 'port' => $port]);
$pod2 = new PhpRedisTemplate(['name' => 'rl2', 'host' => '127.0.0.1', 'port' => $port]);
$prefix = 'test:rl:' . bin2hex(random_bytes(3)) . ':';
$s1 = new RedisRateLimitStore(null, '', $prefix, $pod1);
$s2 = new RedisRateLimitStore(null, '', $prefix, $pod2);

echo "RedisRateLimitStoreTest\n";

T::test('sliding window is shared by pods and denials are not counted', function () use ($s1, $s2) {
    $spec = new RateLimitSpec('api', 3, 60);
    $allowed = 0;
    for ($i = 0; $i < 10; $i++) {
        $allowed += (($i % 2 === 0 ? $s1 : $s2)->acquire($spec, 'k1', 1)->allowed) ? 1 : 0;
    }
    T::eq(3, $allowed, 'one count for the cluster');
    $d = $s1->acquire($spec, 'k1', 1);
    T::true(!$d->allowed);
    T::true($d->retryAfterSeconds >= 1);
    T::eq('redis', $d->source);
    T::true($s1->acquire($spec, 'k2', 1)->allowed, 'other keys are free');
});

T::test('a denied cost is taken back', function () use ($s1, $pod1, $prefix) {
    $spec = new RateLimitSpec('cost', 5, 60);
    T::true($s1->acquire($spec, 'c', 4)->allowed);
    T::true(!$s1->acquire($spec, 'c', 2)->allowed, '4 + 2 > 5');
    T::true($s1->acquire($spec, 'c', 1)->allowed, 'the refused 2 were not kept');
    $h = $pod1->hGetAll($prefix . '{c}');
    T::eq(5, (int)($h['c0'] ?? 0) + (int)($h['c1'] ?? 0));
});

T::test('only the declared key is written, with a TTL from the server clock', function () use ($s1, $pod1, $prefix) {
    $spec = new RateLimitSpec('ttl', 10, 2);
    $s1->acquire($spec, 'ttlkey', 1);
    // KEYS is fine on a disposable test Redis (the template's scan() cannot pass the cursor back).
    $keys = $pod1->keys($prefix . '*');
    T::true(in_array($prefix . '{ttlkey}', $keys, true), 'hash-tagged key');
    foreach ($keys as $k) {
        T::true(preg_match('/^' . preg_quote($prefix, '/') . '\{[a-z0-9]+\}$/', $k) === 1, 'unexpected key ' . $k);
    }
    $ttl = $pod1->pttl($prefix . '{ttlkey}');
    T::true($ttl > 0 && $ttl <= 4000, 'expires after two windows: ' . $ttl);
});

T::test('token bucket allows a burst, then the refill rate', function () use ($s1) {
    $spec = new RateLimitSpec('tb', 10, 1, 3, RateLimitAlgorithm::TOKEN_BUCKET);   // 10/s, burst 3
    $ok = 0;
    for ($i = 0; $i < 5; $i++) {
        $ok += $s1->acquire($spec, 'b', 1)->allowed ? 1 : 0;
    }
    T::eq(3, $ok, 'the burst');
    usleep(120000);
    T::true($s1->acquire($spec, 'b', 1)->allowed, 'about one token after 100 ms');
    $d = $s1->acquire($spec, 'b', 3);
    T::true(!$d->allowed);
    T::eq(1, $d->retryAfterSeconds);
});

T::test('a slow refill still adds up while a client keeps polling', function () use ($s1) {
    $spec = new RateLimitSpec('slow', 1, 2, 1, RateLimitAlgorithm::TOKEN_BUCKET);   // one token per 2 s
    T::true($s1->acquire($spec, 'poll', 1)->allowed, 'the first token');
    $end = microtime(true) + 2.5;
    $later = 0;
    while (microtime(true) < $end) {
        $later += $s1->acquire($spec, 'poll', 1)->allowed ? 1 : 0;
        usleep(1000);
    }
    T::eq(1, $later, 'one token refilled within 2.5 s of polling');
});

T::test('a connection error throws, for the onStoreFailure policy', function () use ($prefix) {
    $dead = new \Redis();   // never connected: every command fails
    $s = new RedisRateLimitStore(null, '', $prefix, $dead);
    T::eq(StoreScope::CLUSTER, $s->scope());
    T::throws(Throwable::class, fn() => $s->acquire(new RateLimitSpec('x', 1, 60), 'k', 1));
});

/** A RateLimiterRegistry with store: redis, resolved from the bean the module registers. */
function registryWith(object $store): \dev\winterframework\resilience\ratelimit\RateLimiterRegistry {
    $props = ['winter.resilience.ratelimit.store' => 'redis'];
    $reg = new \dev\winterframework\resilience\ratelimit\RateLimiterRegistry();
    $reg->configure(\dev\winterframework\reflection\ClassResources::ofValues(),
        T::stub(\dev\winterframework\core\context\PropertyContext::class, [
            'get' => fn(string $k, mixed $d = null) => $props[$k] ?? $d,
            'getAll' => fn() => $props,
            'has' => fn(string $k) => isset($props[$k]),
        ]));
    $reg->register('api', new RateLimitSpec('api', 2, 60));
    $reg->finish(T::stub(\dev\winterframework\core\context\ApplicationContext::class, [
        'hasBeanByName' => fn(string $n) => $n === RedisRateLimitStore::BEAN,
        'beanByName' => fn(string $n) => $store,
        'hasBeanByClass' => fn(string $c) => false,
    ]));
    return $reg;
}

T::test('store: redis uses the module bean, and a dead Redis falls back to this pod', function () use ($pod1, $prefix) {
    $l = registryWith(new RedisRateLimitStore(null, '', $prefix . 'reg:', $pod1))->get('api');
    $d = $l->tryAcquire('alice');
    T::eq('redis', $d->source);
    $l->tryAcquire('alice');
    T::true(!$l->tryAcquire('alice')->allowed, 'the third call is refused');

    $down = registryWith(new RedisRateLimitStore(null, '', $prefix . 'reg:', new \Redis()))->get('api');
    T::eq('fallback-local', $down->tryAcquire('bob')->source);
});

T::done();
