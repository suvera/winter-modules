<?php
declare(strict_types=1);

namespace dev\winterframework\security\authn\jwt;

/**
 * The only algorithms this module ever accepts (section 6.5), checked at boot
 * against the installed php-jwt's JWT::$supported_algs and each prerequisite.
 */
final class AlgorithmSupport {
    /** Algorithm => [allowed for JWKS issuers, prerequisite]. */
    public const MODULE_ALGORITHMS = [
        'RS256' => [true, 'openssl'], 'RS384' => [true, 'openssl'], 'RS512' => [true, 'openssl'],
        'PS256' => [true, 'phpseclib'], 'PS384' => [true, 'phpseclib'], 'PS512' => [true, 'phpseclib'],
        'ES256' => [true, 'openssl'], 'ES384' => [true, 'openssl'],
        'EdDSA' => [true, 'sodium'],
        'HS256' => [false, ''], 'HS384' => [false, ''], 'HS512' => [false, ''],
    ];

    /** JWK key type (and curve) each algorithm needs. */
    public const KEY_TYPES = [
        'RS256' => ['RSA', null], 'RS384' => ['RSA', null], 'RS512' => ['RSA', null],
        'PS256' => ['RSA', null], 'PS384' => ['RSA', null], 'PS512' => ['RSA', null],
        'ES256' => ['EC', 'P-256'], 'ES384' => ['EC', 'P-384'],
        'EdDSA' => ['OKP', 'Ed25519'],
    ];

    /**
     * Why $alg cannot be used, or null when it can.
     *
     * @param callable(string): bool|null $hasPrerequisite test hook; default probes the runtime
     */
    public static function problem(string $alg, bool $jwksIssuer, ?array $libraryAlgs = null, ?callable $hasPrerequisite = null): ?string {
        if (strcasecmp($alg, 'none') === 0) {
            return 'alg none is never accepted';
        }
        if (!isset(self::MODULE_ALGORITHMS[$alg])) {
            return $alg . ' is not supported by winter-security';
        }
        [$asymmetric, $prereq] = self::MODULE_ALGORITHMS[$alg];
        if ($jwksIssuer && !$asymmetric) {
            return $alg . ' is a shared-secret algorithm; list it under jwt.sharedSecretIssuers';
        }
        if (!$jwksIssuer && $asymmetric) {
            return $alg . ' is not allowed for a shared-secret issuer (HS256/HS384/HS512 only)';
        }
        $libraryAlgs ??= class_exists(\Firebase\JWT\JWT::class) ? array_keys(\Firebase\JWT\JWT::$supported_algs) : [];
        if (!in_array($alg, $libraryAlgs, true)) {
            return $alg . ' is not supported by the installed firebase/php-jwt';
        }
        $hasPrerequisite ??= self::probe(...);
        if ($prereq !== '' && !$hasPrerequisite($prereq)) {
            return $alg . ' needs ' . match ($prereq) {
                'phpseclib' => 'phpseclib/phpseclib ^3',
                'sodium' => 'the sodium extension',
                default => 'the openssl extension',
            };
        }
        return null;
    }

    public static function probe(string $prereq): bool {
        return match ($prereq) {
            'openssl' => extension_loaded('openssl'),
            'sodium' => extension_loaded('sodium'),
            'phpseclib' => class_exists('\phpseclib3\Crypt\RSA'),
            default => false,
        };
    }
}
