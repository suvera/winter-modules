<?php
declare(strict_types=1);

namespace dev\winterframework\security\authn\jwt;

use dev\winterframework\security\core\exception\SecurityUnavailableException;
use dev\winterframework\util\Clock;
use dev\winterframework\util\log\Wlf4p;
use Swoole\Coroutine\Channel;
use Throwable;

/**
 * Per-worker JWKS cache (sections 6.6, 8.3). One entry per configured issuer
 * (bounded by config); at most maxKeys keys each. Fresh → used; stale →
 * used while one background refresh runs; expired/empty → refreshed
 * synchronously, single-flight: one fetching coroutine per issuer, the
 * others wait on their own capacity-1 Channel (at most 1024). An unknown
 * kid forces at most one refetch per refetchMinIntervalSeconds, and after a
 * failed fetch the next one waits as long (no fetch per request while the
 * IdP is down; stale keys are served meanwhile when allowed). Nothing is
 * created in begin(): the master forks with an empty cache.
 */
final class JwksCache {
    use Wlf4p;

    public const MAX_WAITERS_PER_ISSUER = 1024;
    private const WARN_INTERVAL = 60;

    /** @var array<int, IssuerKeys> */
    private array $entries = [];
    /** @var array<int, bool> */
    private array $fetching = [];
    /** @var array<int, list<Channel>> */
    private array $waiters = [];
    /** @var array<int, int> */
    private array $lastForcedAt = [];
    /** @var array<int, bool> */
    private array $refreshing = [];
    /** @var array<int, int> */
    private array $lastWarnAt = [];
    /** @var array<int, int> time of the last failed fetch */
    private array $failedAt = [];
    /** @var array<int, string> resolved jwks_uri of discovery issuers */
    private array $jwksUris = [];
    /** @var array<int, int> */
    private array $discoveredAt = [];

    /** @param list<IssuerSettings> $issuers */
    public function __construct(
        private readonly array $issuers,
        private readonly JwksFetcher $fetcher,
        private readonly Clock $clock,
    ) {
    }

    private function now(): int {
        return intdiv($this->clock->nowMs(), 1000);
    }

    /**
     * The JWK for $kid of issuer $i ('' = no kid in the token), or null when
     * the issuer does not have it (after at most one throttled refetch).
     *
     * @throws SecurityUnavailableException no usable keys at all
     */
    public function key(int $i, string $kid): ?array {
        if (str_contains($kid, JwkFilter::NO_KID)) {
            return null;   // an internal slot of a kid-less key, never a real kid
        }
        $keys = $this->keysFor($i);
        if (isset($keys->keys[$kid])) {
            return $keys->keys[$kid];
        }
        $now = $this->now();
        if ($kid !== '' && $now - ($this->lastForcedAt[$i] ?? PHP_INT_MIN) >= $this->issuers[$i]->refetchMinIntervalSeconds) {
            $this->lastForcedAt[$i] = $now;
            $keys = $this->refreshSingleFlight($i, true);
            return $keys->keys[$kid] ?? null;
        }
        return null;
    }

    /** @return array<string, array> all keys of issuer $i (for a token without kid) */
    public function all(int $i): array {
        return $this->keysFor($i)->keys;
    }

    public function keysFor(int $i): IssuerKeys {
        $s = $this->issuers[$i];
        $e = $this->entries[$i] ?? null;
        $now = $this->now();
        if ($e !== null) {
            $age = $now - $e->fetchedAt;
            if ($age < $s->ttlSeconds + $e->jitter) {
                return $e;
            }
            if ($age < $s->ttlSeconds + $e->jitter + $s->maxStaleSeconds) {
                $this->backgroundRefresh($i);
                return $e;
            }
        }
        return $this->refreshSingleFlight($i, false);
    }

    /** Refreshes every issuer once (worker warm-up). Failures are WARNed, never thrown. */
    public function refreshAll(): void {
        foreach (array_keys($this->issuers) as $i) {
            if ($this->issuers[$i]->isSharedSecret()) {
                continue;
            }
            try {
                $this->refreshSingleFlight($i, true);
            } catch (Throwable) {
                // already logged by refresh()
            }
        }
    }

    private function backgroundRefresh(int $i): void {
        if (($this->refreshing[$i] ?? false) || ($this->fetching[$i] ?? false)) {
            return;
        }
        if (!self::inCoroutine()) {
            return;
        }
        $this->refreshing[$i] = true;
        \Swoole\Coroutine::create(function () use ($i): void {
            try {
                $this->refreshSingleFlight($i, true);
            } catch (Throwable) {
            } finally {
                $this->refreshing[$i] = false;
            }
        });
    }

    private static function inCoroutine(): bool {
        return class_exists(\Swoole\Coroutine::class, false) && \Swoole\Coroutine::getCid() > 0;
    }

    /**
     * Single-flight (section 8.3): check-then-set of $fetching has no yield in
     * between, so it is atomic within the worker. A waiter never fetches.
     */
    private function refreshSingleFlight(int $i, bool $force): IssuerKeys {
        if (!($this->fetching[$i] ?? false)) {
            if ($this->now() - ($this->failedAt[$i] ?? PHP_INT_MIN) < $this->issuers[$i]->refetchMinIntervalSeconds) {
                return $this->usableOrFail($i);   // backing off after a failed fetch
            }
            $this->fetching[$i] = true;
            try {
                $this->refresh($i);
            } catch (Throwable $e) {
                // keep serving stale when allowed
            } finally {
                $this->fetching[$i] = false;
                foreach ($this->waiters[$i] ?? [] as $ch) {
                    $ch->push(true, 0.001);
                }
                $this->waiters[$i] = [];
            }
            return $this->usableOrFail($i);
        }
        if (!self::inCoroutine()) {
            // re-entry without concurrency cannot happen; fail closed.
            return $this->usableOrFail($i);
        }
        if (count($this->waiters[$i] ?? []) >= self::MAX_WAITERS_PER_ISSUER) {
            throw new SecurityUnavailableException();
        }
        $ch = new Channel(1);
        $this->waiters[$i][] = $ch;
        $ch->pop($this->issuers[$i]->timeoutSeconds);
        return $this->usableOrFail($i);
    }

    /** Current keys if still within ttl + maxStale, else 503. */
    private function usableOrFail(int $i): IssuerKeys {
        $e = $this->entries[$i] ?? null;
        $s = $this->issuers[$i];
        if ($e !== null && !empty($e->keys)
            && $this->now() - $e->fetchedAt < $s->ttlSeconds + $e->jitter + $s->maxStaleSeconds) {
            return $e;
        }
        throw new SecurityUnavailableException();
    }

    private function refresh(int $i): void {
        $s = $this->issuers[$i];
        $start = microtime(true);
        try {
            $doc = $this->fetcher->fetchJson($this->jwksUri($i), $s->maxBytes, $s->timeoutSeconds);
            $keys = JwkFilter::filter($doc, $s);
            $this->entries[$i] = new IssuerKeys($keys, $this->now(), random_int(0, intdiv($s->ttlSeconds, 10)));
            unset($this->failedAt[$i]);
            self::logInfo('JWKS refreshed issuer=' . $s->issuer . ' keys=' . count($keys)
                . ' ms=' . (int)round((microtime(true) - $start) * 1000));
        } catch (Throwable $e) {
            $now = $this->now();
            $this->failedAt[$i] = $now;
            if ($now - ($this->lastWarnAt[$i] ?? PHP_INT_MIN) >= self::WARN_INTERVAL) {
                $this->lastWarnAt[$i] = $now;
                $status = $e instanceof JwksFetchException ? $e->status : 'invalid';
                $stale = isset($this->entries[$i]) && !empty($this->entries[$i]->keys);
                self::logWarning('JWKS fetch failed issuer=' . $s->issuer . ' status=' . $status
                    . ' serving=' . ($stale ? 'stale' : 'none'));
            }
            throw $e;
        }
    }

    /** The JWKS URL: configured, or from discovery (cached per ttl). */
    private function jwksUri(int $i): string {
        $s = $this->issuers[$i];
        if ($s->jwksUri !== '') {
            return $s->jwksUri;
        }
        $now = $this->now();
        if (isset($this->jwksUris[$i]) && $now - ($this->discoveredAt[$i] ?? 0) < $s->ttlSeconds) {
            return $this->jwksUris[$i];
        }
        $doc = $this->fetcher->fetchJson(rtrim($s->issuer, '/') . '/.well-known/openid-configuration',
            $s->maxBytes, $s->timeoutSeconds);
        if (($doc['issuer'] ?? null) !== $s->issuer) {
            throw new JwksFetchException('invalid', 'discovery issuer mismatch');
        }
        $uri = $doc['jwks_uri'] ?? null;
        if (!is_string($uri) || !self::sameHttpsHost($uri, $s->issuer)) {
            throw new JwksFetchException('invalid', 'discovery jwks_uri must be https on the issuer host');
        }
        $this->jwksUris[$i] = $uri;
        $this->discoveredAt[$i] = $now;
        return $uri;
    }

    private static function sameHttpsHost(string $uri, string $issuer): bool {
        $u = parse_url($uri);
        $iss = parse_url($issuer);
        if (!is_array($u) || !is_array($iss) || isset($u['user'])) {
            return false;
        }
        $uHost = strtolower((string)($u['host'] ?? ''));
        $issHost = strtolower((string)($iss['host'] ?? ''));
        $issScheme = strtolower((string)($iss['scheme'] ?? ''));
        // http is only possible for a localhost issuer in a relaxed profile (boot check).
        return $uHost !== '' && $uHost === $issHost && strtolower((string)($u['scheme'] ?? '')) === $issScheme
            && ($u['port'] ?? null) === ($iss['port'] ?? null);
    }

    /** Test hook: number of coroutines waiting on issuer $i. */
    public function waiterCount(int $i): int {
        return count($this->waiters[$i] ?? []);
    }

    /** Test hook: true when no refresh state exists (as after begin()). */
    public function isPristine(): bool {
        return empty($this->fetching) && empty($this->waiters) && empty($this->entries);
    }
}
