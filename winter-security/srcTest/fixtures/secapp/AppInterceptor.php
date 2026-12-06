<?php
declare(strict_types=1);

namespace test\winterframework\security\fixtures\secapp;

use dev\winterframework\core\web\HandlerInterceptor;
use dev\winterframework\security\core\SecurityContextHolder;
use dev\winterframework\web\http\HttpRequest;
use dev\winterframework\web\http\ResponseEntity;
use Throwable;

/** An application interceptor: records whether security already ran. */
final class AppInterceptor implements HandlerInterceptor {
    public function preHandle(HttpRequest $request, ResponseEntity $response): bool {
        Trace::$log[] = 'app:' . ($request->getAttribute(SecurityContextHolder::ATTRIBUTE) !== null ? 'after-security' : 'before-security');
        return true;
    }

    public function postHandle(HttpRequest $request, ResponseEntity $response): void {
    }

    public function afterCompletion(HttpRequest $request, ResponseEntity $response, ?Throwable $ex = null): void {
    }
}
