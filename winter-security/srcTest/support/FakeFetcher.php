<?php
declare(strict_types=1);

namespace test\winterframework\security\support;

use dev\winterframework\security\authn\jwt\JwksFetcher;
use dev\winterframework\security\authn\jwt\JwksFetchException;

/** Serves fixed documents per URL and counts fetches; optional failure and yield. */
final class FakeFetcher implements JwksFetcher {
    public int $calls = 0;
    public bool $fail = false;
    /** Seconds to sleep in a coroutine per fetch (lets other coroutines run). */
    public float $yield = 0.0;

    /** @param array<string, array> $docs url => decoded document */
    public function __construct(public array $docs = []) {
    }

    public function fetchJson(string $url, int $maxBytes, float $timeoutSeconds): array {
        $this->calls++;
        if ($this->yield > 0 && class_exists(\Swoole\Coroutine::class, false) && \Swoole\Coroutine::getCid() > 0) {
            \Swoole\Coroutine::sleep($this->yield);
        }
        if ($this->fail || !isset($this->docs[$url])) {
            throw new JwksFetchException('503');
        }
        if (strlen(json_encode($this->docs[$url])) > $maxBytes) {
            throw new JwksFetchException('invalid', 'too large');
        }
        return $this->docs[$url];
    }
}
