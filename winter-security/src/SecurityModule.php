<?php
declare(strict_types=1);

namespace dev\winterframework\security;

use dev\winterframework\core\app\WinterModule;
use dev\winterframework\core\context\ApplicationContext;
use dev\winterframework\core\context\ApplicationContextData;
use dev\winterframework\core\web\error\ErrorController;
use dev\winterframework\core\web\error\ProblemDetailErrorController;
use dev\winterframework\exception\code\ErrorCodeCatalog;
use dev\winterframework\io\metrics\prometheus\PrometheusMetricRegistry;
use dev\winterframework\security\authn\AuthenticationPipeline;
use dev\winterframework\security\authn\jwt\HttpJwksFetcher;
use dev\winterframework\security\authn\jwt\JwksCache;
use dev\winterframework\security\authn\jwt\JwksFetcher;
use dev\winterframework\security\authn\jwt\JwtAuthenticator;
use dev\winterframework\security\authn\jwt\JwtVerifier;
use dev\winterframework\security\authz\AttributeResolver;
use dev\winterframework\security\authz\PermissionEvaluator;
use dev\winterframework\security\authz\RuleAccess;
use dev\winterframework\security\authz\SecurityAspect;
use dev\winterframework\security\core\exception\SecError;
use dev\winterframework\security\crypto\PasswordHasher;
use dev\winterframework\security\stereotype\PreAuthorize;
use dev\winterframework\resilience\ratelimit\PrincipalKeySource;
use dev\winterframework\security\web\PrincipalArgumentResolver;
use dev\winterframework\security\web\SecurityPrincipalKeySource;
use dev\winterframework\security\web\SecurityInterceptor;
use dev\winterframework\stereotype\Module;
use dev\winterframework\stereotype\RestController;
use dev\winterframework\stereotype\web\RequestMapping;
use dev\winterframework\util\Clock;
use dev\winterframework\util\log\Wlf4p;
use dev\winterframework\util\ModuleTrait;
use dev\winterframework\util\SystemClock;
use dev\winterframework\web\problem\ProblemDetailsConfig;
use Throwable;

/**
 * winter-security (2.4). init() registers the error codes, builds the
 * secret-free SecurityBootView, and registers the security interceptor
 * (UNCONFIGURED: 503 for everything) and the Principal argument resolver
 * before the application's WebMvcConfigurer runs, so security goes first.
 * begin() validates the full config, builds the authenticators and
 * activates the interceptor; it does no I/O (it runs in the master).
 */
#[Module]
class SecurityModule implements WinterModule {
    use ModuleTrait;
    use Wlf4p;

    private ?SecurityInterceptor $interceptor = null;
    private ?SecurityBootView $view = null;
    private array $raw = [];

    public function init(ApplicationContext $ctx, ApplicationContextData $ctxData): void {
        $ctx->beanByClass(ErrorCodeCatalog::class)->register(SecError::class, ['SEC']);

        $this->raw = $this->retrieveConfiguration($ctx, $ctxData, $ctx->getModule(static::class));
        $this->view = SecurityBootView::fromArray($this->raw);

        $this->interceptor = new SecurityInterceptor();
        $registry = $ctxData->getInterceptorRegistry();
        $registry->addInterceptor($this->interceptor, '.*');
        // Registered here, not in begin(): MCP tools are derived after the
        // application's WebMvcConfigurer, and must see this resolver.
        $registry->addArgumentResolver(new PrincipalArgumentResolver());
        // KeySource::PRINCIPAL for rate limits; registered in init() so winter-boot finds it at startup.
        if (interface_exists(PrincipalKeySource::class) && !$ctx->hasBeanByClass(PrincipalKeySource::class)) {
            $ctxData->getBeanProvider()->registerInternalBean(new SecurityPrincipalKeySource(),
                PrincipalKeySource::class, false);
        }

        if (!$this->view->throttleEnabled) {
            self::logWarning('Security: login and API-key throttling disabled (security.throttle.enabled=false)');
        }
        // Slice A has no password login and no API keys: no limiter to declare.
    }

    public function begin(ApplicationContext $ctx, ApplicationContextData $ctxData): void {
        if ($this->interceptor === null || $this->view === null) {
            $this->init($ctx, $ctxData);
        }
        $profile = $ctxData->getBootConfig()->profile ?? null;
        $config = SecurityConfig::fromArray($this->raw, $this->view, is_string($profile) ? $profile : null);

        $modules = $ctx->getModules();
        if (($modules[0] ?? null) !== static::class) {
            self::logWarning('Security: list SecurityModule first in modules:, so its interceptor runs before'
                . ' interceptors other modules add');
        }

        $beans = $ctxData->getBeanProvider();
        // An application (or test) bean of these types replaces the default.
        $clock = self::beanOr($ctx, Clock::class, fn() => new SystemClock());
        $fetcher = self::beanOr($ctx, JwksFetcher::class, fn() => new HttpJwksFetcher());
        $jwks = null;
        $jwksIssuers = array_filter($config->issuers, fn($i) => !$i->isSharedSecret());
        if (!empty($jwksIssuers)) {
            $jwks = new JwksCache($config->issuers, $fetcher, $clock);
            $beans->registerInternalBean($jwks, JwksCache::class, false);
        }
        $authenticators = [];
        foreach ($this->view->authenticators as $name) {
            if ($name === 'jwt') {
                $verifier = new JwtVerifier($config->issuers, $jwks, $clock, $config->maxTokenBytes, $config->leewaySeconds);
                $beans->registerInternalBean($verifier, JwtVerifier::class, false);
                $authenticators[] = new JwtAuthenticator($verifier);
            }
        }
        $beans->registerInternalBean(
            new PasswordHasher($config->passwordAlgorithm, $config->argon2, $config->bcryptCost),
            PasswordHasher::class,
            false
        );
        $beans->registerInternalBean($this->interceptor, SecurityInterceptor::class, false);

        $permissions = SecurityAspect::permissions($ctx);
        $this->interceptor->activate(
            $this->view,
            new AuthenticationPipeline($authenticators),
            (string)$ctxData->getPropertyContext()->get('server.context-path', '/'),
            self::problemMode($ctx),
            $permissions,
            self::metrics($ctx)
        );
        if ($permissions === null) {
            $this->warnHasPermission($ctxData);
        }
        RuleAccess::conflicts($this->view->rules, self::routes($ctxData));

        self::logInfo('Security: authenticators [' . implode(', ', $this->view->authenticators) . '], defaultAccess='
            . $this->view->defaultAccess . ', rules=' . count($this->view->rules->rules)
            . ', issuers=' . count($config->issuers));
    }

    public function getBootView(): ?SecurityBootView {
        return $this->view;
    }

    public function getInterceptor(): ?SecurityInterceptor {
        return $this->interceptor;
    }

    private static function beanOr(ApplicationContext $ctx, string $class, callable $default): object {
        try {
            if ($ctx->hasBeanByClass($class)) {
                $b = $ctx->beanByClass($class);
                if ($b instanceof $class) {
                    return $b;
                }
            }
        } catch (Throwable) {
        }
        return $default();
    }

    private static function problemMode(ApplicationContext $ctx): bool {
        try {
            if (!ProblemDetailsConfig::fromApplicationContext($ctx)->enabled) {
                return false;
            }
            $controller = $ctx->hasBeanByName('errorController') ? $ctx->beanByName('errorController')
                : ($ctx->hasBeanByClass(ErrorController::class) ? $ctx->beanByClass(ErrorController::class) : null);
            return $controller instanceof ProblemDetailErrorController;
        } catch (Throwable) {
            return false;
        }
    }

    private static function metrics(ApplicationContext $ctx): ?PrometheusMetricRegistry {
        try {
            return $ctx->hasBeanByClass(PrometheusMetricRegistry::class)
                ? $ctx->beanByClass(PrometheusMetricRegistry::class) : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Controller route templates with their attribute layer (boot only).
     *
     * @return list<array{method: string, template: string, attr: \dev\winterframework\security\authz\AttributeSecurity}>
     */
    private static function routes(ApplicationContextData $ctxData): array {
        $out = [];
        try {
            foreach ($ctxData->getResources() as $res) {
                if ($res->getAttribute(RestController::class) === null) {
                    continue;
                }
                $cls = $res->getClass()->getDelegate();
                foreach ($res->getMethods() as $m) {
                    foreach ($m->getAttributes() as $a) {
                        if (!$a instanceof RequestMapping) {
                            continue;
                        }
                        $attr = AttributeResolver::forRoute($m->getMethod()->getDelegate(), $cls);
                        foreach ($a->getUriPaths() as $uri) {
                            foreach ($a->method as $httpMethod) {
                                $out[] = ['method' => (string)$httpMethod, 'template' => '/' . trim($uri->getRaw(), '/'),
                                    'attr' => $attr];
                            }
                        }
                    }
                }
            }
        } catch (Throwable $e) {
            self::logDebug('Could not list routes for rule checks: ' . $e::class);
        }
        return $out;
    }

    /** One WARN per #[PreAuthorize] that uses hasPermission() while no PermissionEvaluator bean exists. */
    private function warnHasPermission(ApplicationContextData $ctxData): void {
        try {
            foreach ($ctxData->getResources() as $res) {
                foreach ($res->getMethods() as $m) {
                    foreach ($m->getAttributes() as $a) {
                        if ($a instanceof PreAuthorize && $a->expression()->usesHasPermission()) {
                            self::logWarning('Security: #[PreAuthorize] on ' . $res->getClass()->getName() . '::'
                                . $m->getMethod()->getShortName() . '() uses hasPermission() but no '
                                . PermissionEvaluator::class . ' bean exists; it evaluates to false');
                        }
                    }
                }
            }
        } catch (Throwable $e) {
            self::logDebug('Could not check hasPermission() use: ' . $e::class);
        }
    }
}
