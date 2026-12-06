<?php
declare(strict_types=1);

namespace test\winterframework\security\support;

use Firebase\JWT\JWT;

/** Keys generated per test run (no committed key material) and token minting. */
final class KeyFactory {
    private static array $cache = [];

    /** @return array{private: string, jwk: array} */
    public static function rsa(string $kid = 'rsa1', int $bits = 2048): array {
        $k = 'rsa' . $bits . $kid;
        if (!isset(self::$cache[$k])) {
            $res = openssl_pkey_new(['private_key_bits' => $bits, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
            openssl_pkey_export($res, $pem);
            $d = openssl_pkey_get_details($res);
            self::$cache[$k] = ['private' => $pem, 'jwk' => [
                'kty' => 'RSA', 'kid' => $kid, 'use' => 'sig',
                'n' => self::b64($d['rsa']['n']), 'e' => self::b64($d['rsa']['e']),
            ]];
        }
        return self::$cache[$k];
    }

    /** @return array{private: string, jwk: array} */
    public static function ec(string $kid = 'ec1', string $curve = 'prime256v1', string $crv = 'P-256'): array {
        $k = 'ec' . $curve . $kid;
        if (!isset(self::$cache[$k])) {
            $res = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => $curve]);
            openssl_pkey_export($res, $pem);
            $d = openssl_pkey_get_details($res);
            $len = $crv === 'P-256' ? 32 : 48;
            self::$cache[$k] = ['private' => $pem, 'jwk' => [
                'kty' => 'EC', 'kid' => $kid, 'crv' => $crv,
                'x' => self::b64(str_pad($d['ec']['x'], $len, "\0", STR_PAD_LEFT)),
                'y' => self::b64(str_pad($d['ec']['y'], $len, "\0", STR_PAD_LEFT)),
            ]];
        }
        return self::$cache[$k];
    }

    public static function b64(string $raw): string {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    public static function token(array $claims, string $privateKey, string $alg = 'RS256', ?string $kid = 'rsa1', array $head = []): string {
        return JWT::encode($claims, $privateKey, $alg, $kid, $head);
    }

    /** Re-encodes a header and payload without a valid signature (for alg/none style tampering). */
    public static function raw(array $header, array $payload, string $sig = 'c2ln'): string {
        return self::b64(json_encode($header)) . '.' . self::b64(json_encode($payload)) . '.' . $sig;
    }
}
