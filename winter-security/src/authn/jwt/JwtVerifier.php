<?php
declare(strict_types=1);

namespace dev\winterframework\security\authn\jwt;

use dev\winterframework\security\core\Credential;
use dev\winterframework\security\core\exception\InvalidCredentialsException;
use dev\winterframework\security\core\SecurityContext;
use dev\winterframework\util\Clock;
use dev\winterframework\util\log\Wlf4p;
use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Throwable;

/**
 * JWT validation in the exact order of section 6.5. Every failure is a 401
 * invalid_token with one generic description; the failed check is DEBUG-
 * logged by name only. The signature is checked by firebase/php-jwt with
 * one Key bound to one algorithm, after our own header checks.
 */
final class JwtVerifier {
    use Wlf4p;

    private const FORBIDDEN_HEADERS = ['jku', 'x5u', 'jwk', 'x5c'];
    private const MAX_HEADER_MEMBERS = 16;

    /** @var array<string, int> issuer => index */
    private array $byIssuer = [];

    /** @param list<IssuerSettings> $issuers */
    public function __construct(
        private readonly array $issuers,
        private readonly ?JwksCache $jwks,
        private readonly Clock $clock,
        private readonly int $maxTokenBytes = 8192,
        private readonly int $leewaySeconds = 30,
    ) {
        foreach ($issuers as $i => $s) {
            $this->byIssuer[$s->issuer] = $i;
        }
    }

    /**
     * Cheap recognition (no crypto, no I/O): a three-segment base64url token
     * whose unverified payload names a configured issuer. Returns its index.
     */
    public function issuerOf(string $token): ?int {
        if (strlen($token) > $this->maxTokenBytes || substr_count($token, '.') !== 2) {
            return null;
        }
        $parts = explode('.', $token);
        foreach ($parts as $p) {
            if ($p === '' || !preg_match('/^[A-Za-z0-9_-]+$/', $p)) {
                return null;
            }
        }
        $payload = self::json($parts[1], 16);
        $iss = $payload['iss'] ?? null;
        return is_string($iss) ? ($this->byIssuer[$iss] ?? null) : null;
    }

    /**
     * @throws InvalidCredentialsException
     * @throws \dev\winterframework\security\core\exception\SecurityUnavailableException no usable keys
     */
    public function verify(#[\SensitiveParameter] string $token): SecurityContext {
        // 1. Size and shape before any decoding.
        if (strlen($token) > $this->maxTokenBytes) {
            throw self::reject('malformed');
        }
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            throw self::reject('malformed');
        }
        foreach ($parts as $p) {
            if ($p === '' || !preg_match('/^[A-Za-z0-9_-]+$/', $p)) {
                throw self::reject('malformed');
            }
        }
        // 2. Header.
        $header = self::json($parts[0], 4);
        if ($header === null || count($header) > self::MAX_HEADER_MEMBERS) {
            throw self::reject('malformed');
        }
        foreach (self::FORBIDDEN_HEADERS as $h) {
            if (array_key_exists($h, $header)) {
                throw self::reject('malformed');
            }
        }
        if (array_key_exists('crit', $header) && $header['crit'] !== []) {
            throw self::reject('malformed');
        }
        $payload = self::json($parts[1], 16);
        if ($payload === null) {
            throw self::reject('malformed');
        }
        $iss = $payload['iss'] ?? null;
        $index = is_string($iss) ? ($this->byIssuer[$iss] ?? null) : null;
        if ($index === null) {
            throw self::reject('iss');
        }
        $s = $this->issuers[$index];
        // 3./4. Algorithm allow-list of this issuer; none never.
        $alg = $header['alg'] ?? null;
        if (!is_string($alg) || strcasecmp($alg, 'none') === 0 || !in_array($alg, $s->algorithms, true)) {
            throw self::reject('alg_not_allowed');
        }
        // 5. Key bound to the algorithm.
        $kid = $header['kid'] ?? '';
        if (!is_string($kid)) {
            throw self::reject('malformed');
        }
        $key = $this->keyFor($s, $alg, $kid);
        // 6. Signature (and php-jwt's own time checks on our clock).
        $now = intdiv($this->clock->nowMs(), 1000);
        $prevTs = JWT::$timestamp;
        $prevLeeway = JWT::$leeway;
        JWT::$timestamp = $now;
        JWT::$leeway = $this->leewaySeconds;
        try {
            JWT::decode($token, $key);
        } catch (\Firebase\JWT\ExpiredException) {
            throw self::reject('exp');
        } catch (\Firebase\JWT\BeforeValidException) {
            throw self::reject('nbf');
        } catch (Throwable) {
            throw self::reject('signature');
        } finally {
            // No yield happens inside decode(): restoring keeps php-jwt's
            // statics untouched for any other caller in this worker.
            JWT::$timestamp = $prevTs;
            JWT::$leeway = $prevLeeway;
        }
        // 7. Claims.
        $this->checkClaims($payload, $header, $s, $now);
        // 8. Principal.
        $principal = ClaimMapper::map($payload, $s);
        if ($principal === null) {
            throw self::reject('claim_missing');
        }
        // 9.
        return new SecurityContext($principal, new Credential($token, 'Bearer'));
    }

    private function keyFor(IssuerSettings $s, string $alg, string $kid): Key {
        if ($s->isSharedSecret()) {
            return new Key($s->secret, $alg);
        }
        if ($this->jwks === null) {
            throw self::reject('kid_unknown');
        }
        if ($kid !== '') {
            $jwk = $this->jwks->key($s->index, $kid);
            if ($jwk === null) {
                throw self::reject('kid_unknown');
            }
            if (!self::fits($jwk, $alg)) {
                throw self::reject('alg_not_allowed');
            }
        } else {
            $fitting = array_values(array_filter($this->jwks->all($s->index), fn(array $j) => self::fits($j, $alg)));
            if (count($fitting) !== 1) {
                throw self::reject('kid_unknown');
            }
            $jwk = $fitting[0];
        }
        try {
            unset($jwk['alg']);
            $key = JWK::parseKey($jwk, $alg);
        } catch (Throwable) {
            $key = null;
        }
        if (!$key instanceof Key) {
            throw self::reject('kid_unknown');
        }
        return $key;
    }

    /** Does this JWK fit the header alg (kty/crv, and the JWK's own alg when present)? */
    public static function fits(array $jwk, string $alg): bool {
        $need = AlgorithmSupport::KEY_TYPES[$alg] ?? null;
        if ($need === null) {
            return false;
        }
        if (($jwk['kty'] ?? null) !== $need[0]) {
            return false;
        }
        if ($need[1] !== null && ($jwk['crv'] ?? null) !== $need[1]) {
            return false;
        }
        return !isset($jwk['alg']) || $jwk['alg'] === $alg;
    }

    private function checkClaims(array $p, array $header, IssuerSettings $s, int $now): void {
        if (($p['iss'] ?? null) !== $s->issuer) {
            throw self::reject('iss');
        }
        $aud = $p['aud'] ?? null;
        $auds = is_string($aud) ? [$aud] : (is_array($aud) && array_is_list($aud) ? $aud : []);
        if (empty(array_intersect($s->audiences, array_filter($auds, 'is_string')))) {
            throw self::reject('aud');
        }
        $exp = $p['exp'] ?? null;
        if (!is_int($exp) && !is_float($exp)) {
            throw self::reject('exp');
        }
        if (!($now < $exp + $this->leewaySeconds)) {
            throw self::reject('exp');
        }
        if (isset($p['nbf'])) {
            if ((!is_int($p['nbf']) && !is_float($p['nbf'])) || $now < $p['nbf'] - $this->leewaySeconds) {
                throw self::reject('nbf');
            }
        }
        if (isset($p['iat'])) {
            if ((!is_int($p['iat']) && !is_float($p['iat'])) || $p['iat'] > $now + $this->leewaySeconds) {
                throw self::reject('iat');
            }
        }
        foreach ($s->requiredClaims as $c) {
            if (!array_key_exists($c, $p) || $p[$c] === null) {
                throw self::reject('claim_missing');
            }
        }
        if ($s->typ !== '' && (!is_string($header['typ'] ?? null) || strcasecmp($header['typ'], $s->typ) !== 0)) {
            throw self::reject('typ');
        }
    }

    private static function json(string $segment, int $depth): ?array {
        $raw = base64_decode(strtr($segment, '-_', '+/'), true);
        if ($raw === false) {
            return null;
        }
        try {
            $v = json_decode($raw, true, $depth, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        } catch (Throwable) {
            return null;
        }
        return is_array($v) && !array_is_list($v) ? $v : null;
    }

    private static function reject(string $check): InvalidCredentialsException {
        self::logDebug('JWT rejected: ' . $check);
        return new InvalidCredentialsException('invalid_token');
    }
}
