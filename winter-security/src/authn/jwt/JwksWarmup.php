<?php
declare(strict_types=1);

namespace dev\winterframework\security\authn\jwt;

use dev\winterframework\core\app\WorkerStartEvent;
use dev\winterframework\core\context\ApplicationContext;
use dev\winterframework\stereotype\Autowired;
use dev\winterframework\stereotype\Component;
use dev\winterframework\stereotype\OnWorkerStart;
use Throwable;

/**
 * Warms each worker's JWKS cache in a coroutine after fork (section 8.4):
 * never in begin(), which runs in the master. A no-op without JWKS issuers;
 * a failed fetch is a WARN and requests refresh on demand.
 */
#[Component]
#[OnWorkerStart]
final class JwksWarmup implements WorkerStartEvent {

    #[Autowired]
    private ApplicationContext $appCtx;

    public function onWorkerStart(int $workerId): void {
        try {
            if (!$this->appCtx->hasBeanByClass(JwksCache::class)) {
                return;
            }
            $cache = $this->appCtx->beanByClass(JwksCache::class);
        } catch (Throwable) {
            return;
        }
        if (!$cache instanceof JwksCache) {
            return;
        }
        // workerStart runs in the worker's coroutine context: the fetch uses
        // the coroutine client and never blocks the worker.
        if (class_exists(\Swoole\Coroutine::class)) {
            \Swoole\Coroutine::create(fn() => $cache->refreshAll());
        }
    }
}
