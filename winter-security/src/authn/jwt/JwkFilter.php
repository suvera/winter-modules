<?php
declare(strict_types=1);

namespace dev\winterframework\security\authn\jwt;

use dev\winterframework\util\log\Wlf4p;

/**
 * Keeps only the public signing keys of a JWKS that this module can use:
 * kty RSA (≥ 2048-bit modulus), EC P-256/P-384 or OKP Ed25519; no private
 * parts; use = sig when present; at most maxKeys. Never logs key material.
 */
final class JwkFilter {
    use Wlf4p;

    public const MIN_RSA_BITS = 2048;

    /** Prefix of the internal slot of a key without a kid; a token kid with a NUL never names one. */
    public const NO_KID = "\0";

    /** @return array<string, array> kid => jwk; keys without a kid under NO_KID . n */
    public static function filter(array $doc, IssuerSettings $s): array {
        $keys = $doc['keys'] ?? null;
        if (!is_array($keys) || !array_is_list($keys)) {
            throw new JwksFetchException('invalid', 'keys is not an array');
        }
        $out = [];
        $dropped = 0;
        $noKid = 0;
        foreach ($keys as $jwk) {
            if (!is_array($jwk)) {
                continue;
            }
            $kid = is_string($jwk['kid'] ?? null) ? $jwk['kid'] : '';
            $reason = self::problem($jwk);
            if ($reason !== null) {
                self::logWarning('JWK skipped issuer=' . $s->issuer . ' kid=' . self::safeKid($kid) . ' reason=' . $reason);
                continue;
            }
            if ($kid === '') {
                // Several kid-less keys (RSA and EC, or old and new during rotation) are all kept:
                // a token without a kid picks the one key that fits its alg.
                $kid = self::NO_KID . $noKid++;
            } elseif (isset($out[$kid])) {
                self::logWarning('JWK skipped issuer=' . $s->issuer . ' kid=' . self::safeKid($kid) . ' reason=duplicate_kid');
                continue;
            }
            if (count($out) >= $s->maxKeys) {
                $dropped++;
                continue;
            }
            $out[$kid] = self::publicPart($jwk);
        }
        if ($dropped > 0) {
            self::logWarning('JWKS issuer=' . $s->issuer . ' has more than maxKeys=' . $s->maxKeys . ' keys; '
                . $dropped . ' dropped');
        }
        return $out;
    }

    private static function problem(array $jwk): ?string {
        $kty = $jwk['kty'] ?? null;
        if (isset($jwk['d']) || isset($jwk['k'])) {
            return 'kty_mismatch';
        }
        if (isset($jwk['use']) && $jwk['use'] !== 'sig') {
            return 'kty_mismatch';
        }
        if (isset($jwk['alg']) && !is_string($jwk['alg'])) {
            return 'unparseable';
        }
        switch ($kty) {
            case 'RSA':
                if (!is_string($jwk['n'] ?? null) || !is_string($jwk['e'] ?? null)) {
                    return 'unparseable';
                }
                $n = self::b64url($jwk['n']);
                if ($n === null || self::b64url($jwk['e']) === null) {
                    return 'unparseable';
                }
                return strlen(ltrim($n, "\0")) * 8 < self::MIN_RSA_BITS ? 'weak_rsa' : null;
            case 'EC':
                if (!in_array($jwk['crv'] ?? null, ['P-256', 'P-384'], true)
                    || !is_string($jwk['x'] ?? null) || !is_string($jwk['y'] ?? null)
                    || self::b64url($jwk['x']) === null || self::b64url($jwk['y']) === null) {
                    return 'unparseable';
                }
                return null;
            case 'OKP':
                if (($jwk['crv'] ?? null) !== 'Ed25519' || !is_string($jwk['x'] ?? null)
                    || strlen((string)self::b64url($jwk['x'])) !== 32) {
                    return 'unparseable';
                }
                return null;
            default:
                return 'kty_mismatch';
        }
    }

    /** Only the members needed to build the public key. */
    private static function publicPart(array $jwk): array {
        $keep = ['kty', 'kid', 'alg', 'crv', 'n', 'e', 'x', 'y'];
        return array_intersect_key($jwk, array_flip($keep));
    }

    public static function b64url(string $s): ?string {
        if ($s === '' || !preg_match('/^[A-Za-z0-9_-]+$/', $s)) {
            return null;
        }
        $d = base64_decode(strtr($s, '-_', '+/'), true);
        return $d === false ? null : $d;
    }

    public static function safeKid(string $kid): string {
        return substr((string)preg_replace('/[\x00-\x1F\x7F]/', '', $kid), 0, 64);
    }
}
