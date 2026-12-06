<?php
declare(strict_types=1);

namespace dev\winterframework\security;

use dev\winterframework\security\authz\Access;
use dev\winterframework\security\authz\PathRule;
use dev\winterframework\security\authz\PathRuleSet;
use dev\winterframework\security\authz\Requirement;
use dev\winterframework\security\config\ConfigReader;
use dev\winterframework\util\log\Wlf4p;

/**
 * The secret-free part of the config, built and validated in init(): the
 * rules doc 03 documents and the rules the interceptor enforces are one
 * object. Immutable after boot.
 */
final readonly class SecurityBootView {
    use Wlf4p;

    public const TOP_KEYS = ['realm', 'web', 'authentication', 'jwt', 'throttle', 'relaxedProfiles', 'mcp', 'password'];
    /** Slice B keys: refused until their release, never silently ignored. */
    public const NOT_YET = ['introspection', 'apiKeys', 'session', 'store', 'relay', 'websocket', 'telemetry'];
    public const AUTHENTICATORS = ['jwt', 'introspection', 'apikey', 'session'];
    public const HTTP_METHODS = ['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS', 'TRACE'];

    /**
     * @param list<string> $authenticators configured authenticators, in order
     */
    public function __construct(
        public string $realm,
        public PathRuleSet $rules,
        public string $defaultAccess,
        public string $interceptorPattern,
        public string $interceptorRegex,
        public array $authenticators,
        public bool $mcpFilterTools,
        public bool $throttleEnabled,
        public string $throttleLogin,
    ) {
    }

    /** @param array $raw the module config file (root key "security") */
    public static function fromArray(array $raw): self {
        $root = new ConfigReader(ConfigReader::unflatten($raw), '');
        $root->onlyKeys(['security']);
        $sec = $root->block('security');
        $sec->onlyKeys(self::TOP_KEYS, self::NOT_YET);

        $realm = $sec->string('realm', 'api');
        if (!preg_match('/^[A-Za-z0-9 ._\-]{1,64}$/', $realm)) {
            ConfigReader::fail('security.realm must be 1-64 letters, digits, spaces, dots, dashes or underscores');
        }

        $web = $sec->block('web');
        $web->onlyKeys(['defaultAccess', 'interceptorPattern', 'rules', 'unauthorizedHtmlRedirect']);
        $defaultAccess = $web->string('defaultAccess', 'authenticated');
        $default = match ($defaultAccess) {
            'authenticated' => Requirement::of(Access::AUTHENTICATED),
            'permitAll' => Requirement::of(Access::PERMIT_ALL),
            'denyAll' => Requirement::of(Access::DENY_ALL),
            default => ConfigReader::fail('security.web.defaultAccess must be authenticated, permitAll or denyAll'),
        };
        if ($web->string('unauthorizedHtmlRedirect', '') !== '') {
            ConfigReader::fail('security.web.unauthorizedHtmlRedirect needs session authentication, which is not available in this winter-security release');
        }
        $pattern = $web->string('interceptorPattern', '.*');
        $patternRegex = PathRuleSet::compile($pattern)
            ?? ConfigReader::fail('security.web.interceptorPattern is not a valid regular expression');
        if ($pattern !== '.*') {
            self::logWarning('Security: interceptorPattern is not .*; paths outside it get an anonymous context and no rule checks');
        }

        $rules = [];
        foreach ($web->blocks('rules') as $i => $r) {
            $rules[] = self::rule($i, $r);
        }

        $auth = $sec->block('authentication');
        $auth->onlyKeys(['order']);
        $order = $auth->strings('order', self::AUTHENTICATORS);
        foreach ($order as $a) {
            if (!in_array($a, self::AUTHENTICATORS, true)) {
                ConfigReader::fail('security.authentication.order has unknown authenticator ' . $a);
            }
        }
        if (count(array_unique($order)) !== count($order)) {
            ConfigReader::fail('security.authentication.order lists an authenticator twice');
        }
        $jwt = $sec->block('jwt');
        $configured = [];
        if (!empty($jwt->list('issuers')) || !empty($jwt->list('sharedSecretIssuers'))) {
            $configured[] = 'jwt';
        }
        $authenticators = array_values(array_filter($order, fn($a) => in_array($a, $configured, true)));
        if (in_array('jwt', $configured, true) && !in_array('jwt', $order, true)) {
            ConfigReader::fail('security.jwt is configured but jwt is not in security.authentication.order');
        }

        $mcp = $sec->block('mcp');
        $mcp->onlyKeys(['filterTools']);
        $throttle = $sec->block('throttle');
        $throttle->onlyKeys(['enabled', 'login']);
        $login = $throttle->raw('login', 'auto');
        $login = match (true) {
            $login === true, $login === 'true' => 'true',
            $login === false, $login === 'false' => 'false',
            $login === 'auto' => 'auto',
            default => ConfigReader::fail('security.throttle.login must be auto, true or false'),
        };

        return new self(
            $realm,
            new PathRuleSet($rules, $default),
            $defaultAccess,
            $pattern,
            $patternRegex,
            $authenticators,
            $mcp->bool('filterTools', true),
            $throttle->bool('enabled', true),
            $login,
        );
    }

    private static function rule(int $i, ConfigReader $r): PathRule {
        $r->onlyKeys(['pattern', 'methods', 'access', 'roles', 'scopes', 'authorities', 'all']);
        $pattern = $r->string('pattern');
        $regex = PathRuleSet::compile($pattern)
            ?? ConfigReader::fail($r->key('pattern') . ' is not a valid regular expression');
        if (!str_starts_with($pattern, '^')) {
            self::logWarning('Security: rule #' . ($i + 1) . ' pattern is not anchored with ^');
        }
        $methods = [];
        foreach ($r->strings('methods') as $m) {
            $m = strtoupper($m);
            if (!in_array($m, self::HTTP_METHODS, true)) {
                ConfigReader::fail($r->key('methods') . ' must list HTTP methods');
            }
            $methods[] = $m;
        }
        $roles = $r->strings('roles');
        $scopes = $r->strings('scopes');
        $authorities = $r->strings('authorities');
        $hasLists = $roles || $scopes || $authorities;
        if ($r->has('access')) {
            if ($hasLists) {
                ConfigReader::fail($r->key('access') . ' cannot be combined with roles, scopes or authorities');
            }
            $req = match ($r->string('access')) {
                'permitAll' => Requirement::of(Access::PERMIT_ALL),
                'denyAll' => Requirement::of(Access::DENY_ALL),
                'authenticated' => Requirement::of(Access::AUTHENTICATED),
                default => ConfigReader::fail($r->key('access') . ' must be permitAll, denyAll or authenticated'),
            };
        } else {
            $req = Requirement::lists($roles, $scopes, $authorities, $r->bool('all', false));
        }
        return new PathRule($i, $pattern, $regex, $methods, $req);
    }

    public function appliesTo(string $routingPath): bool {
        return preg_match($this->interceptorRegex, $routingPath) === 1;
    }
}
