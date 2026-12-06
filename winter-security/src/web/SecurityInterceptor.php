<?php
declare(strict_types=1);

namespace dev\winterframework\security\web;

use dev\winterframework\core\web\DispatcherServlet;
use dev\winterframework\core\web\HandlerInterceptor;
use dev\winterframework\core\web\MatchedRequestMapping;
use dev\winterframework\io\metrics\prometheus\PrometheusMetricRegistry;
use dev\winterframework\security\authn\AuthenticationPipeline;
use dev\winterframework\security\authz\AccessDecider;
use dev\winterframework\security\authz\AttributeResolver;
use dev\winterframework\security\authz\AttributeSecurity;
use dev\winterframework\security\authz\Decision;
use dev\winterframework\security\authz\expr\Evaluator;
use dev\winterframework\security\authz\PermissionEvaluator;
use dev\winterframework\security\core\exception\InvalidCredentialsException;
use dev\winterframework\security\core\exception\SecError;
use dev\winterframework\security\core\exception\SecurityUnavailableException;
use dev\winterframework\security\core\SecurityContext;
use dev\winterframework\security\core\SecurityContextHolder;
use dev\winterframework\security\SecurityBootView;
use dev\winterframework\util\log\Wlf4p;
use dev\winterframework\web\http\HttpRequest;
use dev\winterframework\web\http\ResponseEntity;
use ReflectionClass;
use ReflectionMethod;
use Throwable;

/**
 * The single security interceptor, registered in SecurityModule::init() so
 * it runs before every application interceptor. UNCONFIGURED (init() only)
 * answers 503 to everything; activate() in begin() switches it, once, to
 * the full pipeline of section 6.1. Holds only boot-time config and a cache
 * bounded by the number of routes; per-request state lives on the request.
 */
final class SecurityInterceptor implements HandlerInterceptor {
    use Wlf4p;

    public const STATE_UNCONFIGURED = 'unconfigured';
    public const STATE_ACTIVE = 'active';

    private string $state = self::STATE_UNCONFIGURED;
    private ?SecurityBootView $view = null;
    private ?AuthenticationPipeline $pipeline = null;
    private string $contextPath = '';
    private bool $problem = false;
    private ?PermissionEvaluator $permissions = null;
    private ?PrometheusMetricRegistry $metrics = null;
    /** @var array<string, AttributeSecurity> route id => attribute layer (bounded by the route count) */
    private array $routeCache = [];

    public function activate(
        SecurityBootView $view,
        AuthenticationPipeline $pipeline,
        string $contextPath,
        bool $problem = false,
        ?PermissionEvaluator $permissions = null,
        ?PrometheusMetricRegistry $metrics = null
    ): void {
        if ($this->state === self::STATE_ACTIVE) {
            return;
        }
        $this->view = $view;
        $this->pipeline = $pipeline;
        $this->contextPath = $contextPath;
        $this->problem = $problem;
        $this->permissions = $permissions;
        $this->metrics = $metrics;
        $this->state = self::STATE_ACTIVE;
    }

    /** True when active and security.mcp.filterTools is on. */
    public function isMcpFilterActive(): bool {
        return $this->state === self::STATE_ACTIVE && $this->view !== null && $this->view->mcpFilterTools;
    }

    /** The boot view once active (rules, default access), else null. */
    public function getView(): ?SecurityBootView {
        return $this->state === self::STATE_ACTIVE ? $this->view : null;
    }

    public function getState(): string {
        return $this->state;
    }

    public function preHandle(HttpRequest $request, ResponseEntity $response): bool {
        if ($this->state !== self::STATE_ACTIVE || $this->view === null || $this->pipeline === null) {
            self::logError('Security not initialised (' . SecError::NOT_INITIALISED->value
                . '): SecurityModule::begin() did not run; answering 503');
            ChallengeWriter::notInitialised($response, $this->problem);
            return false;
        }
        $view = $this->view;
        $path = DispatcherServlet::routingPathOf($request, $this->contextPath);
        if (!$view->appliesTo($path)) {
            self::store($request, SecurityContext::anonymous());
            return true;
        }

        try {
            $result = $this->pipeline->authenticate($request);
        } catch (InvalidCredentialsException $e) {
            self::store($request, SecurityContext::anonymous());
            $this->metric('security_authentications_total', ['method' => 'bearer', 'outcome' => 'invalid']);
            self::logInfo('Security: 401 ' . $this->describe($request, $path) . ' reason=' . $e->reason);
            ChallengeWriter::unauthenticated($response, $view->realm, $e->reason, $this->problem);
            return false;
        } catch (SecurityUnavailableException) {
            self::store($request, SecurityContext::anonymous());
            ChallengeWriter::unavailable($response, $this->problem);
            return false;
        }
        $ctx = $result->context;
        self::store($request, $ctx);
        $this->metric('security_authentications_total', [
            'method' => $result->method === '' ? 'none' : $result->method,
            'outcome' => $ctx->isAuthenticated() ? 'success' : 'missing',
        ]);

        $attr = $this->attributeLayer($request);
        $decision = AccessDecider::decide($ctx, $attr, $view->rules, $request->getMethod(), $path);
        if ($decision->isPermit() && $attr->evaluateAtRoute()
            && !Evaluator::allows($attr->expression, $ctx->principal, [], $this->permissions, 'class')) {
            $decision = new Decision($ctx->isAuthenticated() ? Decision::FORBIDDEN : Decision::UNAUTHENTICATED,
                'preauthorize');
        }
        if ($decision->isPermit()) {
            return true;
        }
        if ($decision->outcome === Decision::UNAUTHENTICATED) {
            $this->metric('security_access_denied_total', ['status' => '401', 'source' => self::sourceLabel($decision)]);
            self::logInfo('Security: 401 ' . $this->describe($request, $path) . ' reason=missing');
            ChallengeWriter::unauthenticated($response, $view->realm, ChallengeWriter::REASON_MISSING, $this->problem);
            return false;
        }
        $this->metric('security_access_denied_total', ['status' => '403', 'source' => self::sourceLabel($decision)]);
        self::logInfo('Security: 403 ' . $this->describe($request, $path) . ' source=' . $decision->source);
        ChallengeWriter::denied($response, $decision, $view->realm, $this->problem);
        return false;
    }

    public function postHandle(HttpRequest $request, ResponseEntity $response): void {
    }

    public function afterCompletion(HttpRequest $request, ResponseEntity $response, ?Throwable $ex = null): void {
    }

    public static function store(HttpRequest $request, SecurityContext $ctx): void {
        $request->setAttribute(SecurityContextHolder::ATTRIBUTE, $ctx);
        $request->setAttribute(SecurityContextHolder::PRINCIPAL_ATTRIBUTE, $ctx->principal);
    }

    /** The route's attribute layer; no route (handshake, framework route) abstains: rules and default decide. */
    private function attributeLayer(HttpRequest $request): AttributeSecurity {
        $route = $request->getAttribute(DispatcherServlet::ATTR_ROUTE);
        if (!$route instanceof MatchedRequestMapping) {
            return AttributeSecurity::abstain();
        }
        $mapping = $route->getMapping();
        $id = $mapping->getId();
        if (isset($this->routeCache[$id])) {
            return $this->routeCache[$id];
        }
        $owner = $mapping->getRefOwner()->getDelegate();
        if (!$owner instanceof ReflectionMethod) {
            return $this->routeCache[$id] = AttributeSecurity::abstain();
        }
        $controller = null;
        $beanClass = $mapping->getBeanClass();
        if ($beanClass !== '' && class_exists($beanClass)) {
            $controller = new ReflectionClass($beanClass);
        }
        return $this->routeCache[$id] = AttributeResolver::forRoute($owner, $controller);
    }

    private function describe(HttpRequest $request, string $path): string {
        $route = $request->getAttribute(DispatcherServlet::ATTR_ROUTE);
        $label = $route instanceof MatchedRequestMapping
            ? DispatcherServlet::routeLabel($route)
            : DispatcherServlet::sanitizeUriForError($path);
        return preg_replace('/[^A-Z]/', '', strtoupper($request->getMethod())) . ' ' . $label;
    }

    private static function sourceLabel(Decision $d): string {
        return str_starts_with($d->source, 'rule#') ? 'rule' : ($d->source === '' ? 'default' : $d->source);
    }

    private function metric(string $name, array $labels): void {
        if ($this->metrics === null) {
            return;
        }
        try {
            $this->metrics->incr($name, $labels);
        } catch (Throwable $e) {
            self::logDebug('Could not record ' . $name . ': ' . $e::class);
        }
    }
}
