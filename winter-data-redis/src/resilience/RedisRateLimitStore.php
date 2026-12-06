<?php
declare(strict_types=1);

namespace dev\winterframework\data\redis\resilience;

use dev\winterframework\core\context\ApplicationContext;
use dev\winterframework\data\redis\error\RedisError;
use dev\winterframework\data\redis\phpredis\PhpRedisTemplate;
use dev\winterframework\exception\WinterException;
use dev\winterframework\resilience\ratelimit\RateLimitAlgorithm;
use dev\winterframework\resilience\ratelimit\RateLimitDecision;
use dev\winterframework\resilience\ratelimit\RateLimitMath;
use dev\winterframework\resilience\ratelimit\RateLimitSpec;
use dev\winterframework\resilience\ratelimit\RateLimitStore;
use dev\winterframework\resilience\StoreScope;

/**
 * Cluster-wide rate-limit counts in Redis (winter-boot 2.4+), the store
 * named "redis" in winter.resilience.ratelimit.store.
 *
 * One EVAL per check touches exactly one key, passed in KEYS[1]: a hash
 * per (limit, client) named prefix + "{hash}" (the braces keep it on one
 * Redis Cluster slot). Scripts use the Redis server's clock, so pod clocks
 * do not matter. The template is looked up on first use, in the worker,
 * never in the master; a connection error or script failure throws, and
 * the limit's onStoreFailure policy decides.
 */
final class RedisRateLimitStore implements RateLimitStore {
    public const BEAN = 'redisRateLimitStore';
    public const DEFAULT_PREFIX = 'wb:rl:';

    /** KEYS[1] hash with slots w0,c0,w1,c1; ARGV limit, windowMs, cost. Returns allowed, prev, currAfter, nowMs. */
    private const SLIDING = <<<'LUA'
local t = redis.call('TIME')
local now = tonumber(t[1]) * 1000 + math.floor(tonumber(t[2]) / 1000)
local limit = tonumber(ARGV[1]); local win = tonumber(ARGV[2]); local cost = tonumber(ARGV[3])
local w = math.floor(now / win)
local s = w % 2; local p = 1 - s
local f = redis.call('HMGET', KEYS[1], 'w' .. s, 'w' .. p, 'c' .. p)
if tonumber(f[1] or '-1') ~= w then
  redis.call('HSET', KEYS[1], 'w' .. s, w, 'c' .. s, 0)
end
local prev = 0
if tonumber(f[2] or '-1') == w - 1 then prev = tonumber(f[3] or '0') end
local curr = redis.call('HINCRBY', KEYS[1], 'c' .. s, cost)
redis.call('PEXPIRE', KEYS[1], 2 * win)
local elapsed = now - w * win
local est = prev * (1 - elapsed / win) + curr
local allowed = 1
if est > limit then
  redis.call('HINCRBY', KEYS[1], 'c' .. s, -cost)
  allowed = 0
end
return {allowed, prev, curr, now}
LUA;

    /** KEYS[1] hash with tokens (milli-tokens), ts; ARGV capacity, limit, windowMs, cost. Returns allowed, milliTokens, nowMs. */
    private const BUCKET = <<<'LUA'
local t = redis.call('TIME')
local now = tonumber(t[1]) * 1000 + math.floor(tonumber(t[2]) / 1000)
local cap = tonumber(ARGV[1]); local limit = tonumber(ARGV[2]); local win = tonumber(ARGV[3]); local cost = tonumber(ARGV[4])
local f = redis.call('HMGET', KEYS[1], 'tokens', 'ts')
local tokens = cap * 1000
if f[1] then tokens = tonumber(f[1]) end
local ts = tonumber(f[2] or now)
tokens = math.min(cap * 1000, tokens + math.max(0, now - ts) * limit * 1000 / win)
local allowed = 0
if tokens >= cost * 1000 then
  tokens = tokens - cost * 1000
  allowed = 1
end
-- Keep the fraction: a slow refill polled every few ms must still add up.
redis.call('HSET', KEYS[1], 'tokens', string.format('%.6f', tokens), 'ts', now)
redis.call('PEXPIRE', KEYS[1], math.ceil(cap * win / limit))
return {allowed, math.floor(tokens), now}
LUA;

    private ?object $redis = null;

    /**
     * @param string $template bean name of a PhpRedisTemplate (or Sentinel / Cluster template); '' = the default PhpRedisTemplate
     * @param object|null $redis a template or \Redis to use directly (tests)
     */
    public function __construct(
        private readonly ?ApplicationContext $ctx = null,
        private readonly string $template = '',
        private readonly string $prefix = self::DEFAULT_PREFIX,
        ?object $redis = null,
    ) {
        $this->redis = $redis;
    }

    public function scope(): StoreScope {
        return StoreScope::CLUSTER;
    }

    public function supports(RateLimitAlgorithm $a): bool {
        return true;
    }

    public function keyOf(string $hashedKey): string {
        return $this->prefix . '{' . $hashedKey . '}';
    }

    public function acquire(RateLimitSpec $spec, string $hashedKey, int $cost): RateLimitDecision {
        $winMs = $spec->windowSeconds * 1000;
        if ($spec->algorithm === RateLimitAlgorithm::TOKEN_BUCKET) {
            [$ok, $milli, $now] = $this->eval(self::BUCKET, $hashedKey,
                [$spec->capacity(), $spec->limit, $winMs, $cost], 3);
            $tokens = $milli / 1000;
            $retry = $ok ? 0 : max(1, (int)ceil(($cost - $tokens) / ($spec->limit / $winMs) / 1000));
            $reset = max(1, (int)ceil(($spec->capacity() - $tokens) / ($spec->limit / $winMs) / 1000));
            return new RateLimitDecision($ok === 1, $spec->capacity(), max(0, (int)floor($tokens)), $reset, $retry, 'redis');
        }
        [$ok, $prev, $currAfter, $now] = $this->eval(self::SLIDING, $hashedKey, [$spec->limit, $winMs, $cost], 4);
        [, $remaining, $reset, $retry] = RateLimitMath::slidingWindow($spec->limit, $winMs, $now, $prev, $currAfter, $cost);
        // Redis decided; the shared math only describes the decision.
        return new RateLimitDecision($ok === 1, $spec->limit, $ok === 1 ? $remaining : 0, $reset,
            $ok === 1 ? 0 : max(1, $retry), 'redis');
    }

    /** @return int[] */
    private function eval(string $script, string $hashedKey, array $args, int $n): array {
        $result = $this->redis()->eval($script, array_merge([$this->keyOf($hashedKey)], array_map('strval', $args)), 1);
        if (!is_array($result) || count($result) < $n) {
            throw new WinterException('Rate-limit script failed in Redis')
                ->withWinterErrorCode(RedisError::STORE_UNAVAILABLE);
        }
        return array_map('intval', $result);
    }

    /**
     * Startup check (RedisModule::begin(), master): the configured template
     * exists. Resolves it without keeping it, so workers look it up again.
     *
     * @throws WinterException
     */
    public function checkTemplate(): void {
        if ($this->redis === null) {
            $this->lookup();
        }
    }

    private function redis(): object {
        return $this->redis ??= $this->lookup();
    }

    private function lookup(): object {
        $ctx = $this->ctx ?? throw new WinterException('RedisRateLimitStore has no template')
            ->withWinterErrorCode(RedisError::STORE_UNAVAILABLE);
        $bean = $this->template !== '' ? ($ctx->hasBeanByName($this->template) ? $ctx->beanByName($this->template) : null)
            : ($ctx->hasBeanByClass(PhpRedisTemplate::class) ? $ctx->beanByClass(PhpRedisTemplate::class) : null);
        if (!is_object($bean)) {
            throw new WinterException('No Redis template ' . ($this->template !== '' ? "'" . $this->template . "'" : '(phpredis.singles)')
                . ' for winter.resilience.ratelimit.redis.template')
                ->withWinterErrorCode(RedisError::STORE_UNAVAILABLE);
        }
        return $bean;
    }
}
