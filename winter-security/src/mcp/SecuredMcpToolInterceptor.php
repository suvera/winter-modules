<?php
declare(strict_types=1);

namespace dev\winterframework\security\mcp;

use dev\winterframework\core\context\ApplicationContext;
use dev\winterframework\mcp\exception\McpToolDeniedException;
use dev\winterframework\mcp\McpToolContext;
use dev\winterframework\mcp\McpToolDefinition;
use dev\winterframework\mcp\McpToolInterceptor;
use dev\winterframework\security\authz\AccessDecider;
use dev\winterframework\security\authz\AttributeResolver;
use dev\winterframework\security\authz\AttributeSecurity;
use dev\winterframework\security\authz\expr\Evaluator;
use dev\winterframework\security\authz\SecurityAspect;
use dev\winterframework\security\authz\Verdict;
use dev\winterframework\security\core\exception\SecError;
use dev\winterframework\security\core\SecurityContext;
use dev\winterframework\security\core\SecurityContextHolder;
use dev\winterframework\security\SecurityBootView;
use dev\winterframework\security\web\SecurityInterceptor;
use dev\winterframework\stereotype\Autowired;
use dev\winterframework\stereotype\Component;
use dev\winterframework\web\http\HttpRequest;
use ReflectionMethod;
use Throwable;

/**
 * Hides MCP tools the caller may not call (tools/list) and refuses their
 * calls (section 6.9), from the tool method's security attributes without
 * arguments and, for a REST tool on a concrete route, the path rules. A no-op unless security is active and security.mcp.filterTools
 * is on. The call itself is still enforced by the security aspect (service
 * tools) or by the re-dispatched request (REST tools).
 */
#[Component]
final class SecuredMcpToolInterceptor implements McpToolInterceptor {

    #[Autowired]
    private ApplicationContext $appCtx;

    /** @var array<string, AttributeSecurity> "Class::method" => layer; bounded by the tool count */
    private array $cache = [];

    public static function of(ApplicationContext $appCtx): self {
        $i = new self();
        $i->appCtx = $appCtx;
        return $i;
    }

    public function isVisible(McpToolDefinition $tool, HttpRequest $request): bool {
        $view = $this->activeView();
        if ($view === null) {
            return true;
        }
        return $this->allowed($tool, self::context($request), $view);
    }

    public function beforeCall(McpToolDefinition $tool, McpToolContext $ctx): void {
        $view = $this->activeView();
        if ($view === null) {
            return;
        }
        if (!$this->allowed($tool, self::context($ctx->getRequest()), $view)) {
            throw new McpToolDeniedException('Tool ' . $tool->name . ' denied by its security attributes')
                ->withWinterErrorCode(SecError::MCP_TOOL_DENIED);
        }
    }

    public function afterCall(McpToolDefinition $tool, McpToolContext $ctx, ?Throwable $error): void {
    }

    /** The boot view when security is active and filterTools is on, else null (no filtering). */
    private function activeView(): ?SecurityBootView {
        try {
            if (!$this->appCtx->hasBeanByClass(SecurityInterceptor::class)) {
                return null;
            }
            $i = $this->appCtx->beanByClass(SecurityInterceptor::class);
            return $i instanceof SecurityInterceptor && $i->isMcpFilterActive() ? $i->getView() : null;
        } catch (Throwable) {
            return null;
        }
    }

    private static function context(HttpRequest $request): SecurityContext {
        $c = $request->getAttribute(SecurityContextHolder::ATTRIBUTE);
        return $c instanceof SecurityContext ? $c : SecurityContext::anonymous();
    }

    private function allowed(McpToolDefinition $tool, SecurityContext $ctx, SecurityBootView $view): bool {
        $key = $tool->className . '::' . $tool->methodName;
        if (!isset($this->cache[$key])) {
            try {
                $this->cache[$key] = AttributeResolver::forRoute(new ReflectionMethod($tool->className, $tool->methodName));
            } catch (Throwable) {
                return false;
            }
        }
        $attr = $this->cache[$key];
        if ($attr->verdict === Verdict::DENY) {
            return false;
        }
        // A REST tool on a concrete route is judged like its request: rules and
        // attribute together. A templated route (/x/{id}) cannot be judged without
        // the arguments; its call is still enforced by the re-dispatched request.
        $template = $tool->isRest() && $tool->routeTemplate !== null ? '/' . ltrim($tool->routeTemplate, '/') : null;
        if ($template !== null && !str_contains($template, '{') && $view->appliesTo($template)
            && !AccessDecider::decide($ctx, $attr, $view->rules, (string)$tool->httpMethod, $template)->isPermit()) {
            return false;
        }
        if ($attr->requirement !== null
            && !AccessDecider::check($ctx, [[$attr->requirement, 'attribute']])->isPermit()) {
            return false;
        }
        if ($attr->expression !== null && $attr->expression->isArgumentFree()) {
            return Evaluator::allows($attr->expression, $ctx->principal, [], SecurityAspect::permissions($this->appCtx), $key);
        }
        return true;
    }
}
