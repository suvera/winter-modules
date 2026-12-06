<?php
declare(strict_types=1);

namespace dev\winterframework\security\core;

use dev\winterframework\core\context\ApplicationContext;
use dev\winterframework\security\core\exception\AuthenticationRequiredException;
use dev\winterframework\stereotype\Autowired;
use dev\winterframework\stereotype\Component;

/**
 * The current caller. A bean, never a static: the principal of a request
 * lives on the request object, and runAs() keeps its stack in the coroutine
 * context, so concurrent requests in one worker never see each other.
 */
#[Component]
final class SecurityContextHolder {
    public const ATTRIBUTE = 'winter.security.context';
    public const PRINCIPAL_ATTRIBUTE = 'winter.security.principal';
    public const RUN_AS_KEY = 'winter.security.runAs';

    #[Autowired]
    private ApplicationContext $appCtx;

    /** runAs stack outside coroutines (CLI, tests): no concurrency there. */
    private array $plainStack = [];

    public static function of(ApplicationContext $appCtx): self {
        $h = new self();
        $h->appCtx = $appCtx;
        return $h;
    }

    /** run-as > the current request's context > anonymous. */
    public function getContext(): SecurityContext {
        $stack = $this->stack();
        if (!empty($stack)) {
            return new SecurityContext($stack[count($stack) - 1]);
        }
        $request = isset($this->appCtx) ? $this->appCtx->getCurrentHttpRequest() : null;
        $ctx = $request?->getAttribute(self::ATTRIBUTE);
        return $ctx instanceof SecurityContext ? $ctx : SecurityContext::anonymous();
    }

    public function getPrincipal(): ?Principal {
        return $this->getContext()->principal;
    }

    public function requirePrincipal(): Principal {
        return $this->getPrincipal() ?? throw new AuthenticationRequiredException();
    }

    /** Runs $fn as $principal in the current coroutine; restores after, also on throw. */
    public function runAs(Principal $principal, callable $fn): mixed {
        $this->push($principal);
        try {
            return $fn();
        } finally {
            $this->pop();
        }
    }

    /** Array snapshot (no credential) for #[Async] jobs; rebuild with AuthenticatedPrincipal::fromArray(). */
    public function snapshot(): ?array {
        return $this->getPrincipal()?->toArray();
    }

    private static function coroutineContext(): ?\ArrayObject {
        if (!class_exists(\Swoole\Coroutine::class, false) || \Swoole\Coroutine::getCid() <= 0) {
            return null;
        }
        return \Swoole\Coroutine::getContext();
    }

    private function stack(): array {
        $co = self::coroutineContext();
        if ($co !== null) {
            return $co[self::RUN_AS_KEY] ?? [];
        }
        return $this->plainStack;
    }

    private function push(Principal $p): void {
        $co = self::coroutineContext();
        if ($co !== null) {
            $s = $co[self::RUN_AS_KEY] ?? [];
            $s[] = $p;
            $co[self::RUN_AS_KEY] = $s;
            return;
        }
        $this->plainStack[] = $p;
    }

    private function pop(): void {
        $co = self::coroutineContext();
        if ($co !== null) {
            $s = $co[self::RUN_AS_KEY] ?? [];
            array_pop($s);
            $co[self::RUN_AS_KEY] = $s;
            return;
        }
        array_pop($this->plainStack);
    }
}
