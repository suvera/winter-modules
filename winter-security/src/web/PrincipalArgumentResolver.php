<?php
declare(strict_types=1);

namespace dev\winterframework\security\web;

use dev\winterframework\core\web\HandlerArgumentResolver;
use dev\winterframework\security\core\exception\AuthenticationRequiredException;
use dev\winterframework\security\core\Principal;
use dev\winterframework\security\core\SecurityContext;
use dev\winterframework\security\core\SecurityContextHolder;
use dev\winterframework\web\http\HttpRequest;
use dev\winterframework\web\http\ResponseEntity;
use ReflectionNamedType;
use ReflectionParameter;

/**
 * Binds Principal, ?Principal and SecurityContext handler parameters (and MCP
 * service-tool parameters) from the context the security interceptor stored
 * on the request. A non-nullable Principal with no caller is a 401.
 */
final class PrincipalArgumentResolver implements HandlerArgumentResolver {

    public function supports(ReflectionNamedType $type): bool {
        $name = $type->getName();
        return $name === Principal::class || $name === SecurityContext::class;
    }

    public function resolve(HttpRequest $request, ResponseEntity $response, ReflectionParameter $parameter): mixed {
        $ctx = $request->getAttribute(SecurityContextHolder::ATTRIBUTE);
        if (!$ctx instanceof SecurityContext) {
            $ctx = SecurityContext::anonymous();
        }
        $type = $parameter->getType();
        if ($type instanceof ReflectionNamedType && $type->getName() === SecurityContext::class) {
            return $ctx;
        }
        if ($ctx->principal === null && !$parameter->allowsNull()) {
            throw new AuthenticationRequiredException();
        }
        return $ctx->principal;
    }
}
