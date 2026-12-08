<?php
declare(strict_types=1);

/**
 * Boots an app with RedisModule and `winter.resilience.ratelimit.store: redis`:
 * the module registers the store, winter-boot finds it, the limit counts in
 * Redis, and a wrong template name stops startup. Needs a disposable Redis;
 * skipped unless REDIS_TEST_PORT is set (see RedisLockTest.php), and a
 * winter-boot with rate limiting (2.4+, WINTER_BOOT_SRC).
 */

require __DIR__ . '/../../srcTestBootstrap.php';

$port = intval(getenv('REDIS_TEST_PORT') ?: 0);
if ($port <= 0) {
    echo "RedisRateLimitBootTest skipped (set REDIS_TEST_PORT)\n";
    exit(0);
}

/** @return array{0: string, 1: ?array} raw output and the decoded RESULT */
function bootRl(int $port, string $prefix, string $template, int $count, bool $perLimitStore = false): array {
    // $perLimitStore: the default store stays local and only the boot-rl limit picks redis
    // itself, and no redis.template is set and no phpredis.singles template exists.
    $store = $perLimitStore ? "local\n            limits:\n                boot-rl:\n                    store: redis" : 'redis';
    $templateLine = $perLimitStore ? '' : "\n                template: '$template'";
    $redisYml = $perLimitStore ? "phpredis: {}\n" : "phpredis:\n    singles:\n        -   name: rlRedis\n"
        . "            host: 127.0.0.1\n            port: $port\n";
    $dir = sys_get_temp_dir() . '/wb-rlapp-' . getmypid() . '-' . bin2hex(random_bytes(4));
    mkdir($dir, 0700);
    file_put_contents($dir . '/application.yml', <<<YML
server:
    port: 0
winter:
    application:
        name: rlapp
        id: rlapp
        version: 1.0.0
    resilience:
        ratelimit:
            store: $store
            redis:{$templateLine}
                prefix: '$prefix'
modules:
    - module: 'dev\\winterframework\\data\\redis\\RedisModule'
      enabled: true
      configFile: redis-config.yml
YML);
    file_put_contents($dir . '/redis-config.yml', $redisYml);
    file_put_contents($dir . '/logger.yml', "loggers:\n    rl:\n        handlers: [ nul ]\nhandlers:\n    nul:\n"
        . "        class: Monolog\\Handler\\NullHandler\n");
    try {
        $env = '';
        if ($src = getenv('WINTER_BOOT_SRC')) {
            $env = 'WINTER_BOOT_SRC=' . escapeshellarg($src) . ' ';
        }
        $out = (string)shell_exec($env . escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/boot-rlapp.php')
            . ' -c ' . escapeshellarg($dir) . ' ' . $count . ' 2>&1');
    } finally {
        foreach (glob($dir . '/*') ?: [] as $f) {
            unlink($f);
        }
        rmdir($dir);
    }
    return [$out, preg_match('/^RESULT (.*)$/m', $out, $m) ? json_decode($m[1], true) : null];
}

echo "RedisRateLimitBootTest\n";

T::test('store: redis counts in Redis through the module', function () use ($port) {
    $prefix = 'test:rlboot:' . bin2hex(random_bytes(3)) . ':';
    [$out, $r] = bootRl($port, $prefix, 'rlRedis', 3);
    T::true($r !== null, 'boot failed: ' . substr($out, -1500));
    T::eq([200, 200, 429], array_column($r, 'status'));
    T::eq('"boot-rl";q=2;w=60', $r[0]['policy']);
    $redis = new Redis();
    $redis->connect('127.0.0.1', $port);
    T::eq(1, count($redis->keys($prefix . '*')), 'the count lives in Redis');
    // A second boot (another pod) shares the count: already full.
    [, $again] = bootRl($port, $prefix, '', 1);
    T::eq([429], array_column($again ?? [], 'status'), 'the default template, same cluster count');
});

T::test('a wrong redis.template stops startup', function () use ($port) {
    [$out] = bootRl($port, 'test:rlboot:x:', 'noSuchTemplate', 1);
    T::true(str_contains($out, 'BOOTFAIL') && str_contains($out, 'WINTER-REDIS-0008')
        && str_contains($out, "'noSuchTemplate'"), substr($out, -1500));
});

T::test('a limit choosing store redis itself without a template stops startup', function () use ($port) {
    [$out] = bootRl($port, 'test:rlboot:y:', '', 1, true);
    T::true(str_contains($out, 'BOOTFAIL') && str_contains($out, 'WINTER-REDIS-0008'), substr($out, -1500));
});

T::done();
