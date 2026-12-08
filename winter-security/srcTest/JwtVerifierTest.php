<?php
declare(strict_types=1);

namespace test\winterframework\security;

use dev\winterframework\security\authn\jwt\IssuerSettings;
use dev\winterframework\security\authn\jwt\JwksCache;
use dev\winterframework\security\authn\jwt\JwtVerifier;
use dev\winterframework\security\core\AuthenticationMethod;
use dev\winterframework\security\core\exception\InvalidCredentialsException;
use dev\winterframework\test\FakeClock;
use PHPUnit\Framework\TestCase;
use test\winterframework\security\support\FakeFetcher;
use test\winterframework\security\support\Issuers;
use test\winterframework\security\support\KeyFactory;

class JwtVerifierTest extends TestCase {
    private FakeClock $clock;
    private FakeFetcher $fetcher;

    protected function setUp(): void {
        $this->clock = new FakeClock(Issuers::NOW * 1000);
        $this->fetcher = new FakeFetcher([Issuers::JWKS => ['keys' => [
            KeyFactory::rsa()['jwk'], KeyFactory::ec()['jwk'],
        ]]]);
    }

    private function verifier(?IssuerSettings $s = null, int $leeway = 30): JwtVerifier {
        $issuers = [$s ?? Issuers::jwks()];
        return new JwtVerifier($issuers, new JwksCache($issuers, $this->fetcher, $this->clock), $this->clock, 8192, $leeway);
    }

    private function rs(array $claims = [], ?string $kid = 'rsa1', array $head = []): string {
        return KeyFactory::token(Issuers::claims($claims), KeyFactory::rsa()['private'], 'RS256', $kid, $head);
    }

    private function rejects(string $token, ?JwtVerifier $v = null): void {
        try {
            ($v ?? $this->verifier())->verify($token);
            $this->fail('token accepted');
        } catch (InvalidCredentialsException $e) {
            $this->assertSame(401, $e->getCode());
            $this->assertSame('The access token is invalid', $e->getMessage());
        }
    }

    public function testValidRs256TokenAccepted(): void {
        $ctx = $this->verifier()->verify($this->rs());
        $this->assertSame('alice', $ctx->principal->getName());
        $this->assertSame(AuthenticationMethod::JWT, $ctx->principal->getMethod());
        $this->assertSame(['customer'], $ctx->principal->getRoles());
        $this->assertSame(['orders.read', 'orders.write'], $ctx->principal->getScopes());
        $this->assertSame('Bearer', $ctx->credential->scheme);
    }

    public function testValidEs256TokenAccepted(): void {
        $t = KeyFactory::token(Issuers::claims(), KeyFactory::ec()['private'], 'ES256', 'ec1');
        $this->assertSame('alice', $this->verifier()->verify($t)->principal->getName());
    }

    public function testAlgNoneRejected(): void {
        $this->rejects(KeyFactory::raw(['alg' => 'none', 'typ' => 'JWT'], Issuers::claims()));
    }

    public function testAlgNoneUppercaseRejected(): void {
        $this->rejects(KeyFactory::raw(['alg' => 'NONE', 'kid' => 'rsa1'], Issuers::claims()));
    }

    public function testAlgNotInAllowListRejected(): void {
        $t = KeyFactory::token(Issuers::claims(), KeyFactory::rsa()['private'], 'RS384', 'rsa1');
        $this->rejects($t);
    }

    public function testHs256SignedWithRsaPublicKeyRejected(): void {
        $pub = openssl_pkey_get_details(openssl_pkey_get_private(KeyFactory::rsa()['private']))['key'];
        $t = KeyFactory::token(Issuers::claims(), $pub, 'HS256', 'rsa1');
        $this->rejects($t, $this->verifier(Issuers::jwks(['algorithms' => ['RS256', 'HS256']])));
    }

    public function testExpiredRejected(): void {
        $this->rejects($this->rs(['exp' => Issuers::NOW - 60]));
    }

    public function testExpiredWithinLeewayAccepted(): void {
        $this->assertNotNull($this->verifier()->verify($this->rs(['exp' => Issuers::NOW - 10]))->principal);
    }

    public function testNbfInFutureRejected(): void {
        $this->rejects($this->rs(['nbf' => Issuers::NOW + 120]));
    }

    public function testIatInFutureRejected(): void {
        $this->rejects($this->rs(['iat' => Issuers::NOW + 120]));
    }

    public function testMissingExpRejected(): void {
        $c = Issuers::claims();
        unset($c['exp']);
        $this->rejects(KeyFactory::token($c, KeyFactory::rsa()['private'], 'RS256', 'rsa1'));
    }

    public function testWrongAudRejected(): void {
        $this->rejects($this->rs(['aud' => 'billing-api']));
    }

    public function testAudArrayContainingConfiguredAccepted(): void {
        $this->assertNotNull($this->verifier()->verify($this->rs(['aud' => ['x', 'orders-api']]))->principal);
    }

    public function testWrongIssRejected(): void {
        $this->rejects($this->rs(['iss' => 'https://evil.example.com']));
    }

    public function testUnknownKidRejectedAfterThrottledRefetch(): void {
        $v = $this->verifier();
        $v->verify($this->rs());
        $this->assertSame(1, $this->fetcher->calls);
        $this->rejects($this->rs([], 'nope'), $v);
        $this->assertSame(2, $this->fetcher->calls, 'one forced refetch');
        $this->rejects($this->rs([], 'nope2'), $v);
        $this->assertSame(2, $this->fetcher->calls, 'throttled');
    }

    public function testTamperedPayloadRejected(): void {
        [$h, , $s] = explode('.', $this->rs());
        $p = KeyFactory::b64(json_encode(Issuers::claims(['sub' => 'admin'])));
        $this->rejects($h . '.' . $p . '.' . $s);
    }

    public function testTamperedSignatureRejected(): void {
        $t = $this->rs();
        $t[strlen($t) - 5] = $t[strlen($t) - 5] === 'A' ? 'B' : 'A';
        $this->rejects($t);
    }

    public function testJkuHeaderRejected(): void {
        $this->rejects($this->rs([], 'rsa1', ['jku' => 'https://evil.example.com/jwks']));
    }

    public function testJwkHeaderRejected(): void {
        $this->rejects($this->rs([], 'rsa1', ['jwk' => KeyFactory::rsa()['jwk']]));
    }

    public function testCritHeaderRejected(): void {
        $this->rejects($this->rs([], 'rsa1', ['crit' => ['exp']]));
    }

    public function testOversizedTokenRejected(): void {
        $t = $this->rs(['pad' => str_repeat('x', 9000)]);
        $this->rejects($t);
        $this->assertSame(0, $this->fetcher->calls, 'no key fetched for an oversized token');
    }

    public function testNonBase64UrlRejected(): void {
        $t = $this->rs();
        $this->rejects(str_replace('-', '+', $t) . '+/=');
        $this->rejects('a.b');
        $this->rejects('a..c');
    }

    public function testKeyAlgMismatchRejected(): void {
        // RS256 header naming the EC key's kid.
        $t = KeyFactory::token(Issuers::claims(), KeyFactory::rsa()['private'], 'RS256', 'ec1');
        $this->rejects($t);
    }

    public function testWeakRsaKeyDropped(): void {
        $weak = KeyFactory::rsa('weak', 1024);
        $this->fetcher->docs[Issuers::JWKS] = ['keys' => [$weak['jwk']]];
        $input = KeyFactory::b64(json_encode(['alg' => 'RS256', 'kid' => 'weak'])) . '.'
            . KeyFactory::b64(json_encode(Issuers::claims()));
        openssl_sign($input, $sig, $weak['private'], OPENSSL_ALGO_SHA256);
        $t = $input . '.' . KeyFactory::b64($sig);
        try {
            $this->verifier()->verify($t);
            $this->fail('weak key accepted');
        } catch (\dev\winterframework\security\core\exception\SecurityUnavailableException) {
            $this->assertTrue(true, 'no usable key left: 503');
        }
    }

    public function testTypEnforcedWhenConfigured(): void {
        $v = $this->verifier(Issuers::jwks(['typ' => 'at+jwt']));
        $this->rejects($this->rs(), $v);
        $ok = $this->rs([], 'rsa1', ['typ' => 'at+jwt']);
        $this->assertSame('alice', $v->verify($ok)->principal->getName());
    }

    public function testTokenWithoutKidUsesSingleFittingKey(): void {
        $this->assertSame('alice', $this->verifier()->verify($this->rs([], null))->principal->getName());
    }

    public function testSeveralKeysWithoutKidAreAllKept(): void {
        // An IdP publishing kid-less RSA and EC keys: each token picks its one fitting key.
        $rsa = KeyFactory::rsa()['jwk'];
        $ec = KeyFactory::ec()['jwk'];
        unset($rsa['kid'], $ec['kid']);
        $this->fetcher = new FakeFetcher([Issuers::JWKS => ['keys' => [$rsa, $ec]]]);
        $this->assertSame('alice', $this->verifier()->verify($this->rs([], null))->principal->getName());
        $es = KeyFactory::token(Issuers::claims(), KeyFactory::ec()['private'], 'ES256', null);
        $this->assertSame('alice', $this->verifier()->verify($es)->principal->getName());
        // The internal slot of a kid-less key is not a kid a token can name.
        $this->rejects($this->rs([], "\0" . '0'));
    }

    public function testSharedSecretIssuer(): void {
        $secret = str_repeat('k', 32);
        $s = new IssuerSettings(0, 'internal-batch', ['orders-api'], ['HS256'], ['sub', 'exp'], 'sub', '', 'scope', '',
            '', '', secret: $secret);
        $v = new JwtVerifier([$s], null, $this->clock);
        $t = KeyFactory::token(Issuers::claims(['iss' => 'internal-batch']), $secret, 'HS256', null);
        $this->assertSame('alice', $v->verify($t)->principal->getName());
        $this->rejects(KeyFactory::token(Issuers::claims(['iss' => 'internal-batch']), str_repeat('z', 32), 'HS256', null), $v);
    }

    public function testPhpJwtStaticsRestored(): void {
        $before = [\Firebase\JWT\JWT::$timestamp, \Firebase\JWT\JWT::$leeway];
        $this->verifier()->verify($this->rs());
        $this->assertSame($before, [\Firebase\JWT\JWT::$timestamp, \Firebase\JWT\JWT::$leeway]);
    }

    public function testIssuerOfRecognizesOnlyConfiguredIssuers(): void {
        $v = $this->verifier();
        $this->assertSame(0, $v->issuerOf($this->rs()));
        $this->assertNull($v->issuerOf($this->rs(['iss' => 'other'])));
        $this->assertNull($v->issuerOf('opaque-token'));
        $this->assertSame(0, $this->fetcher->calls, 'recognition does no I/O');
    }
}
