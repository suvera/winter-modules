<?php
declare(strict_types=1);

namespace test\winterframework\security;

use PHPUnit\Framework\TestCase;
use test\winterframework\security\support\KeyFactory;

/**
 * Boots the secapp fixture through the real runner (init → the app's
 * WebMvcConfigurer → begin) in a subprocess and dispatches requests
 * in-process: interceptor order, route rules, controller and service
 * attributes, the Principal resolver and MCP tools, end to end.
 */
class SecurityBootTest extends TestCase {
    private const SEC_CONFIG = <<<'YML'
security:
    web:
        defaultAccess: authenticated
        rules:
            - pattern: '^/admin(/|$)'
              roles: [admin]
            - pattern: '^/reports(/|$)'
              scopes: [reports.read]
    jwt:
        issuers:
            - issuer: 'https://idp.test'
              jwksUri: 'https://idp.test/certs'
              audiences: [orders-api]
              algorithms: [RS256]
              rolesClaim: roles
YML;

    private static function token(array $roles = [], array $over = []): string {
        return KeyFactory::token(array_merge([
            'iss' => 'https://idp.test', 'aud' => 'orders-api', 'sub' => 'alice',
            'exp' => time() + 300, 'iat' => time() - 5, 'roles' => $roles, 'scope' => '',
        ], $over), KeyFactory::rsa()['private'], 'RS256', 'rsa1');
    }

    private static function bearer(array $roles = [], array $over = []): array {
        return ['Authorization' => 'Bearer ' . self::token($roles, $over)];
    }

    /** Boots secapp in a subprocess; returns its raw output (the config dir is removed). */
    public static function bootApp(array $requests, string $secConfig = self::SEC_CONFIG, array $env = [], string $appExtra = '',
                                   string $serverExtra = ''): string {
        $dir = sys_get_temp_dir() . '/wb-secapp-' . getmypid() . '-' . bin2hex(random_bytes(4));
        mkdir($dir, 0700);
        file_put_contents($dir . '/application.yml', <<<YML
server:
    port: 0
$serverExtra
winter:
    application:
        name: secapp
        id: secapp
        version: 1.0.0
$appExtra
modules:
    - module: 'dev\\winterframework\\security\\SecurityModule'
      enabled: true
      configFile: security-config.yml
YML);
        file_put_contents($dir . '/security-config.yml', $secConfig);
        if (($env['SECAPP_NO_JWKS'] ?? '') !== '1') {
            file_put_contents($dir . '/jwks.json', json_encode(['keys' => [KeyFactory::rsa()['jwk']]]));
        }
        file_put_contents($dir . '/logger.yml', "loggers:\n    sec:\n        handlers: [ nul ]\nhandlers:\n    nul:\n"
            . "        class: Monolog\\Handler\\NullHandler\n");
        file_put_contents($dir . '/requests.json', json_encode($requests));
        try {
            $envs = 'SECAPP_DIR=' . escapeshellarg($dir);
            foreach ($env as $k => $v) {
                $envs .= ' ' . $k . '=' . escapeshellarg($v);
            }
            $src = getenv('WINTER_BOOT_SRC');
            if ($src) {
                $envs .= ' WINTER_BOOT_SRC=' . escapeshellarg($src);
            }
            $cmd = $envs . ' ' . escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/boot-secapp.php')
                . ' -c ' . escapeshellarg($dir) . ' ' . escapeshellarg($dir . '/requests.json') . ' 2>&1';
            return (string)shell_exec($cmd);
        } finally {
            foreach (glob($dir . '/*') ?: [] as $f) {
                unlink($f);
            }
            rmdir($dir);
        }
    }

    private static function results(array $requests, array $env = [], string $secConfig = self::SEC_CONFIG,
                                    string $appExtra = '', string $serverExtra = ''): array {
        $out = self::bootApp($requests, $secConfig, $env, $appExtra, $serverExtra);
        if (!preg_match('/^RESULT (.*)$/m', $out, $m)) {
            self::fail('boot failed: ' . substr($out, -3000));
        }
        return json_decode($m[1], true);
    }

    public function testSecurityInterceptorRunsBeforeAppInterceptor(): void {
        [$r] = self::results([['GET', '/plain', self::bearer(), '']]);
        $this->assertSame(200, $r['status']);
        $this->assertSame(['app:after-security'], $r['trace']);
        $this->assertSame('alice', $r['body']['holder'], 'SecurityContextHolder reads the request context');
    }

    public function testAnonymousGets401WithChallenge(): void {
        [$r] = self::results([['GET', '/plain', [], '']]);
        $this->assertSame(401, $r['status']);
        $this->assertSame('Bearer realm="api"', $r['www']);
        $this->assertSame([], $r['trace'], 'vetoed before any application interceptor');
    }

    public function testInvalidTokenOnPermitAllRouteIs401(): void {
        [$bad, $forged] = self::results([
            ['GET', '/public/stats', ['Authorization' => 'Bearer not-a-jwt'], ''],
            ['GET', '/public/stats', ['Authorization' => 'Bearer ' . self::token([], ['exp' => time() - 600])], ''],
        ]);
        $this->assertSame(401, $bad['status']);
        $this->assertStringContainsString('error="invalid_token"', $bad['www']);
        $this->assertSame(401, $forged['status']);
    }

    public function testAnonymousOnPermitAllPassesAndPrincipalIsNull(): void {
        [$anon, $user] = self::results([['GET', '/public/stats', [], ''], ['GET', '/public/stats', self::bearer(), '']]);
        $this->assertSame(200, $anon['status']);
        $this->assertSame(['user' => null], $anon['body']);
        $this->assertSame(['user' => 'alice'], $user['body']);
    }

    public function testRouteAttributeAndPrincipalInjection(): void {
        [$ok, $no] = self::results([
            ['GET', '/orders/5', self::bearer(['customer']), ''],
            ['GET', '/orders/5', self::bearer(['guest']), ''],
        ]);
        $this->assertSame(['id' => 5, 'user' => 'alice'], $ok['body']);
        $this->assertSame(403, $no['status']);
        $this->assertNull($no['www']);
    }

    public function testRateLimitCountsPerLoggedInUser(): void {
        $r = self::results([
            ['GET', '/orders/quota', self::bearer(['customer']), ''],
            ['GET', '/orders/quota', self::bearer(['customer']), ''],
            ['GET', '/orders/quota', self::bearer(['customer'], ['sub' => 'bob']), ''],
        ]);
        $this->assertSame([200, 429, 200], array_column($r, 'status'), json_encode($r));
        $this->assertSame('bob', $r[2]['body']['user']);
    }

    public function testClassLevelSecuredOnController(): void {
        [$a, $b, $open] = self::results([
            ['GET', '/staff/a', self::bearer(['customer']), ''],
            ['GET', '/staff/a', self::bearer(['staff']), ''],
            ['GET', '/staff/open', [], ''],
        ]);
        $this->assertSame(403, $a['status']);
        $this->assertSame(200, $b['status']);
        $this->assertSame(200, $open['status'], 'method #[PermitAll] overrides the class #[Secured]');
    }

    public function testRuleBeatsPermitAllAndPathTricks(): void {
        [$anon, $user, $admin, $double] = self::results([
            ['GET', '/admin/x', [], ''],
            ['GET', '/admin/x', self::bearer(['customer']), ''],
            ['GET', '/admin/x', self::bearer(['admin']), ''],
            ['GET', '//admin//x', self::bearer(['customer']), ''],
        ]);
        $this->assertSame(401, $anon['status']);
        $this->assertSame(403, $user['status']);
        $this->assertSame(200, $admin['status']);
        $this->assertSame(403, $double['status'], '//admin//x matches the ^/admin rule');
    }

    public function testRulePathParityWithRouter(): void {
        $user = self::bearer(['customer']);
        $rs = self::results([
            ['GET', '/adm%69n/x', $user, ''],
            ['GET', '/ADMIN/x', $user, ''],
            ['GET', '/admin/x/', $user, ''],
            ['GET', '/admin/nope', $user, ''],
            ['GET', '/admin/x?a=1', $user, ''],
        ]);
        foreach ($rs as $i => $r) {
            $this->assertNotSame(200, $r['status'], 'request #' . $i . ' bypassed the ^/admin rule: ' . json_encode($r));
        }
    }

    public function testRestMcpToolsEnforceRulesAndAttributes(): void {
        $mcp = ['Accept' => 'application/json, text/event-stream'];
        $call = fn(int $id, string $tool, array $auth) => ['POST', '/mcp', $mcp + $auth,
            json_encode(['jsonrpc' => '2.0', 'id' => $id, 'method' => 'tools/call', 'params' => ['name' => $tool,
                'arguments' => new \stdClass()]])];
        [$ruleDenied, $ruleOk, $attrDenied, $attrOk] = self::results([
            $call(1, 'admin_rest', self::bearer(['customer'])),
            $call(2, 'admin_rest', self::bearer(['admin'])),
            $call(3, 'secured_rest', self::bearer(['customer'])),
            $call(4, 'secured_rest', self::bearer(['ops'])),
        ]);
        $text = fn(array $r) => json_decode($r['body']['result']['content'][0]['text'] ?? 'null', true);
        $this->assertNotSame(['admin' => true], $text($ruleDenied), 'rule bypassed through MCP: ' . json_encode($ruleDenied));
        $this->assertTrue(($ruleDenied['body']['result']['isError'] ?? false) || isset($ruleDenied['body']['error']),
            json_encode($ruleDenied));
        $this->assertSame(['admin' => true], $text($ruleOk), json_encode($ruleOk));
        $this->assertNotSame(['ops' => 'alice'], $text($attrDenied), json_encode($attrDenied));
        $this->assertSame(['ops' => 'alice'], $text($attrOk), json_encode($attrOk));
    }

    public function testInsufficientScope(): void {
        [$r] = self::results([['GET', '/reports', self::bearer(['analyst']), '']]);
        $this->assertSame(403, $r['status']);
        $this->assertStringContainsString('error="insufficient_scope", scope="reports.read"', $r['www']);
    }

    public function testPreAuthorizeWithArguments(): void {
        [$seven, $eight, $anon, $admin] = self::results([
            ['POST', '/orders/7/cancel', self::bearer(), ''],
            ['POST', '/orders/8/cancel', self::bearer(), ''],
            ['POST', '/orders/7/cancel', [], ''],
            ['POST', '/orders/8/cancel', self::bearer(['admin']), ''],
        ]);
        $this->assertSame(['cancelled' => 7], $seven['body']);
        $this->assertSame(403, $eight['status']);
        $this->assertSame(401, $anon['status']);
        $this->assertSame(200, $admin['status']);
    }

    public function testDenyAll(): void {
        [$anon, $admin] = self::results([['GET', '/closed', [], ''], ['GET', '/closed', self::bearer(['admin']), '']]);
        $this->assertSame(401, $anon['status']);
        $this->assertSame(403, $admin['status']);
    }

    public function testModuleStereotypesEnforcedOnServices(): void {
        [$no, $ok, $own, $other] = self::results([
            ['GET', '/svc', self::bearer(['customer']), ''],
            ['GET', '/svc', self::bearer(['ops']), ''],
            ['GET', '/owned/alice', self::bearer(), ''],
            ['GET', '/owned/bob', self::bearer(), ''],
        ]);
        $this->assertSame(403, $no['status'], '#[Secured] on a #[Service] method (module namespace not in scanNamespaces)');
        $this->assertSame(['svc' => 'ops-only'], $ok['body']);
        $this->assertSame(['owned' => 'owned:alice'], $own['body']);
        $this->assertSame(403, $other['status']);
    }

    public function testMultipleAuthorizationHeaders401(): void {
        [$r] = self::results([['GET', '/public/stats', ['Authorization' => ['Bearer a', 'Bearer b']], '']]);
        $this->assertSame(401, $r['status']);
        $this->assertStringContainsString('error="invalid_request"', $r['www']);
    }

    public function testQueryAccessTokenIgnored(): void {
        [$r] = self::results([['GET', '/plain?access_token=' . self::token(), [], '']]);
        $this->assertSame(401, $r['status']);
        $this->assertSame('Bearer realm="api"', $r['www']);
    }

    public function testUnconfiguredInterceptorAnswers503(): void {
        [$r] = self::results([['GET', '/public/stats', self::bearer(), '']], ['SECAPP_NO_BEGIN' => '1']);
        $this->assertSame(503, $r['status']);
        $this->assertIsArray($r['body'], json_encode($r));
        $this->assertSame(503, $r['body']['status'] ?? null, json_encode($r));
        $this->assertSame([], $r['trace']);
    }

    public function testMcpServiceToolGetsPrincipalAndToolsFiltered(): void {
        $mcp = ['Accept' => 'application/json, text/event-stream'];
        [$list, $call, $adminList, $denied] = self::results([
            ['POST', '/mcp', $mcp + self::bearer(), json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])],
            ['POST', '/mcp', $mcp + self::bearer(), json_encode(['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/call',
                'params' => ['name' => 'whoami', 'arguments' => new \stdClass()]])],
            ['POST', '/mcp', $mcp + self::bearer(['admin']), json_encode(['jsonrpc' => '2.0', 'id' => 3, 'method' => 'tools/list'])],
            ['POST', '/mcp', $mcp + self::bearer(), json_encode(['jsonrpc' => '2.0', 'id' => 4, 'method' => 'tools/call',
                'params' => ['name' => 'admin_tool', 'arguments' => new \stdClass()]])],
        ]);
        $names = fn(array $r) => array_column($r['body']['result']['tools'] ?? [], 'name');
        $this->assertSame(['whoami'], $names($list), json_encode($list));
        $whoami = array_values(array_filter($list['body']['result']['tools'], fn($t) => $t['name'] === 'whoami'))[0];
        $this->assertSame([], array_keys($whoami['inputSchema']['properties'] ?? []), 'Principal is not tool input');
        $this->assertSame('alice', json_decode($call['body']['result']['content'][0]['text'] ?? 'null', true), json_encode($call));
        $this->assertContains('admin_tool', $names($adminList));
        $this->assertContains('admin_rest', $names($adminList), 'the ^/admin rule permits admins');
        // A filtered tool does not exist for this caller: no hint that it is there.
        $this->assertSame('unknown tool: admin_tool', $denied['body']['error']['message'] ?? null, json_encode($denied));
        $this->assertArrayNotHasKey('result', $denied['body']);
    }

    public function testUnfilteredMcpToolStillEnforcedByAspect(): void {
        $mcp = ['Accept' => 'application/json, text/event-stream'];
        [$list, $denied] = self::results([
            ['POST', '/mcp', $mcp + self::bearer(), json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])],
            ['POST', '/mcp', $mcp + self::bearer(), json_encode(['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/call',
                'params' => ['name' => 'admin_tool', 'arguments' => new \stdClass()]])],
        ], [], self::SEC_CONFIG . "\n    mcp:\n        filterTools: false\n");
        $this->assertContains('admin_tool', array_column($list['body']['result']['tools'] ?? [], 'name'));
        $this->assertTrue($denied['body']['result']['isError'] ?? false, json_encode($denied));
        $this->assertStringNotContainsString('"admin"', json_encode($denied['body']['result']['content'] ?? []),
            'the tool body never ran');
    }

    public function test503JwksDownBodyAndRetryAfter(): void {
        [$r, $open] = self::results([['GET', '/plain', self::bearer(), ''], ['GET', '/public/stats', [], '']],
            ['SECAPP_NO_JWKS' => '1']);
        $this->assertSame(503, $r['status'], json_encode($r));
        $this->assertSame('5', $r['retry']);
        $this->assertSame('Authentication temporarily unavailable', $r['body']['error'] ?? null);
        $this->assertSame(200, $open['status'], 'anonymous on #[PermitAll] needs no keys');
    }

    public function testProblemDetailsBodies(): void {
        $extra = "    web:\n        problemdetails:\n            enabled: true";
        [$anon, $denied] = self::results([['GET', '/plain', [], ''], ['GET', '/reports', self::bearer(), '']],
            [], self::SEC_CONFIG, $extra);
        $this->assertSame(401, $anon['status']);
        $this->assertSame(401, $anon['body']['status'] ?? null, json_encode($anon));
        $this->assertArrayHasKey('title', $anon['body']);
        $this->assertSame('Bearer realm="api"', $anon['www']);
        $this->assertSame(403, $denied['body']['status'] ?? null, json_encode($denied));
        $this->assertStringNotContainsString('rule', json_encode($denied['body']));
    }

    public function testContextPathStrippedBeforeRules(): void {
        [$user, $admin, $open] = self::results([
            ['GET', '/ctx/admin/x', self::bearer(['customer']), ''],
            ['GET', '/ctx/admin/x', self::bearer(['admin']), ''],
            ['GET', '/ctx/public/stats', [], ''],
        ], [], self::SEC_CONFIG, '', "    context-path: /ctx");
        $this->assertSame(403, $user['status'], json_encode($user));
        $this->assertSame(200, $admin['status'], json_encode($admin));
        $this->assertSame(200, $open['status'], json_encode($open));
    }

    /** SecurityModuleScanTest (design 6.x): boot facts printed by the fixture runner. */
    public function testModuleScanRegistersWarmupMcpInterceptorAndCatalog(): void {
        foreach (['0', '1'] as $noBegin) {
            $out = self::bootApp([], self::SEC_CONFIG, ['SECAPP_NO_BEGIN' => $noBegin]);
            $this->assertSame(1, preg_match('/^PROBE (.*)$/m', $out, $m), substr($out, -2000));
            $p = json_decode($m[1], true);
            $this->assertContains(\dev\winterframework\security\authn\jwt\JwksWarmup::class, $p['workerStart']);
            $this->assertTrue($p['mcpInterceptor']);
            $this->assertTrue($p['secCatalog'], 'SEC codes registered in init(), before begin()');
        }
    }

    public function testMcpEndpointNeedsAToken(): void {
        [$r] = self::results([['POST', '/mcp', ['Accept' => 'application/json, text/event-stream'],
            json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])]]);
        $this->assertSame(401, $r['status']);
    }
}
