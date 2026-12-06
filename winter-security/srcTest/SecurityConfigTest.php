<?php
declare(strict_types=1);

namespace test\winterframework\security;

use dev\winterframework\exception\ModuleException;
use dev\winterframework\security\SecurityBootView;
use dev\winterframework\security\SecurityConfig;
use PHPUnit\Framework\TestCase;

class SecurityConfigTest extends TestCase {
    private const ISSUER = ['issuer' => 'https://idp', 'jwksUri' => 'https://idp/certs', 'audiences' => ['a'], 'algorithms' => ['RS256']];

    private static function full(array $sec, ?string $profile = null): SecurityConfig {
        $raw = ['security' => $sec];
        return SecurityConfig::fromArray($raw, SecurityBootView::fromArray($raw), $profile);
    }

    private function fails(array $sec, string $needle, ?string $profile = null): void {
        try {
            self::full($sec, $profile);
            $this->fail('accepted: ' . json_encode($sec));
        } catch (ModuleException $e) {
            $this->assertStringContainsString($needle, $e->getMessage());
            $this->assertSame('WINTER-SEC-0011', $e->getWinterErrorCode()->value);
        }
    }

    public function testDefaults(): void {
        $c = self::full([]);
        $this->assertSame('api', $c->view->realm);
        $this->assertSame('authenticated', $c->view->defaultAccess);
        $this->assertSame([], $c->view->authenticators);
        $this->assertSame(30, $c->leewaySeconds);
        $this->assertTrue($c->view->mcpFilterTools);
    }

    public function testFlattenedKeysFromPropertyLoader(): void {
        $raw = ['security.web.defaultAccess' => 'permitAll', 'security.jwt.issuers' => [[
            'issuer' => 'https://idp', 'jwksUri' => 'https://idp/certs', 'audiences' => ['a'], 'jwks.ttlSeconds' => 60,
        ]]];
        $c = SecurityConfig::fromArray($raw, SecurityBootView::fromArray($raw), null);
        $this->assertSame('permitAll', $c->view->defaultAccess);
        $this->assertSame(60, $c->issuers[0]->ttlSeconds);
        $this->assertSame(['jwt'], $c->view->authenticators);
    }

    public function testIssuerMissingFields(): void {
        $this->fails(['jwt' => ['issuers' => [['jwksUri' => 'https://idp/c', 'audiences' => ['a']]]]], 'issuer is required');
        $this->fails(['jwt' => ['issuers' => [['issuer' => 'https://idp', 'audiences' => ['a']]]]], 'jwksUri is required');
        $this->fails(['jwt' => ['issuers' => [['issuer' => 'https://idp', 'jwksUri' => 'https://idp/c']]]], 'audiences');
        $this->fails(['jwt' => ['issuers' => [array_merge(self::ISSUER, ['algorithms' => []])]]], 'algorithms');
        $this->fails(['jwt' => ['issuers' => [array_merge(self::ISSUER, ['algorithms' => ['none']])]]], 'never accepted');
    }

    public function testSharedSecretRules(): void {
        $this->fails(['jwt' => ['sharedSecretIssuers' => [['issuer' => 'b', 'secret' => 'short', 'audiences' => ['a']]]]], '32 bytes');
        $this->fails(['jwt' => ['sharedSecretIssuers' => [['issuer' => 'b', 'secret' => str_repeat('s', 32),
            'audiences' => ['a'], 'algorithms' => ['RS256']]]]], 'shared-secret issuer');
        $c = self::full(['jwt' => ['sharedSecretIssuers' => [['issuer' => 'b', 'secret' => str_repeat('s', 32), 'audiences' => ['a']]]]]);
        $this->assertSame(['HS256'], $c->issuers[0]->algorithms);
        $this->assertStringNotContainsString('ssss', print_r($c->issuers[0], true));
    }

    public function testIssuerConfiguredTwice(): void {
        $this->fails(['jwt' => ['issuers' => [self::ISSUER, self::ISSUER]]], 'configured twice');
    }

    public function testRuleErrors(): void {
        $this->fails(['web' => ['rules' => [['pattern' => '^/(a']]]], 'not a valid regular expression');
        $this->fails(['web' => ['rules' => [['pattern' => '^/a', 'access' => 'maybe']]]], 'access must be');
        $this->fails(['web' => ['rules' => [['pattern' => '^/a', 'methods' => ['FETCH']]]]], 'HTTP methods');
        $this->fails(['web' => ['rules' => [['pattern' => '^/a', 'access' => 'permitAll', 'roles' => ['x']]]]], 'cannot be combined');
        $this->fails(['web' => ['defaultAccess' => 'open']], 'defaultAccess');
        $this->fails(['web' => ['interceptorPattern' => '(']], 'interceptorPattern');
    }

    public function testUnknownAndNotYetKeysFailBoot(): void {
        $this->fails(['jwtt' => []], 'unknown key security.jwtt');
        $this->fails(['web' => ['rulez' => []]], 'unknown key security.web.rulez');
        $this->fails(['jwt' => ['issuers' => [array_merge(self::ISSUER, ['audience' => 'x'])]]], 'unknown key');
        foreach (['introspection', 'apiKeys', 'session', 'store', 'relay', 'websocket'] as $k) {
            $this->fails([$k => ['x' => 1]], 'not available in this winter-security release');
        }
        $this->fails(['web' => ['unauthorizedHtmlRedirect' => '/login']], 'session');
    }

    public function testThrottleLoginValues(): void {
        $this->fails(['throttle' => ['login' => 'sometimes']], 'throttle.login');
        $this->assertSame('false', self::full(['throttle' => ['login' => false]])->view->throttleLogin);
    }

    public function testLeewayCapped(): void {
        $this->fails(['jwt' => ['leewaySeconds' => 301]], 'leewaySeconds');
    }

    public function testJwtConfiguredButNotInOrder(): void {
        $this->fails(['authentication' => ['order' => ['session']], 'jwt' => ['issuers' => [self::ISSUER]]], 'not in security.authentication.order');
        $this->fails(['authentication' => ['order' => ['magic']]], 'unknown authenticator');
    }

    public function testNullProfileIsStrict(): void {
        $this->fails(['jwt' => ['issuers' => [array_merge(self::ISSUER, ['issuer' => 'http://localhost/x',
            'jwksUri' => 'http://localhost/certs'])]]], 'not set (strict)');
    }

    public function testRelaxationAllowedInDevProfile(): void {
        $c = self::full(['jwt' => ['issuers' => [array_merge(self::ISSUER, ['jwksUri' => 'http://127.0.0.1:9/certs'])]]], 'dev');
        $this->assertSame('http://127.0.0.1:9/certs', $c->issuers[0]->jwksUri);
    }

    public function testCustomRelaxedProfiles(): void {
        $sec = ['relaxedProfiles' => ['local'], 'jwt' => ['issuers' => [array_merge(self::ISSUER, ['jwksUri' => 'http://localhost/certs'])]]];
        $this->assertNotNull(self::full($sec, 'local'));
        $this->fails($sec, 'relaxed profile', 'dev');
    }

    public function testShippedSampleConfigIsValid(): void {
        $raw = \Symfony\Component\Yaml\Yaml::parseFile(dirname(__DIR__) . '/config/security-config.yml');
        $c = SecurityConfig::fromArray($raw, SecurityBootView::fromArray($raw), null);
        $this->assertSame(['jwt'], $c->view->authenticators);
        $this->assertCount(3, $c->view->rules->rules);
        $this->assertSame(['RS256'], $c->issuers[0]->algorithms);
    }

    public function testUrlWithCredentialsRejected(): void {
        $this->fails(['jwt' => ['issuers' => [array_merge(self::ISSUER, ['jwksUri' => 'https://u:p@idp/certs'])]]], 'without credentials');
    }
}
