<?php
declare(strict_types=1);

namespace dev\winterframework\security\authn\jwt;

use dev\winterframework\security\core\AuthenticatedPrincipal;
use dev\winterframework\security\core\AuthenticationMethod;
use dev\winterframework\util\log\Wlf4p;

/** Maps verified claims to a principal (section 6.5 step 8). */
final class ClaimMapper {
    use Wlf4p;

    public const MAX_NAME_BYTES = 255;
    public const MAX_VALUE_BYTES = 128;
    public const MAX_VALUES = 256;

    /** Null when the principal claim is missing, empty or too long. */
    public static function map(array $claims, IssuerSettings $s): ?AuthenticatedPrincipal {
        $name = AuthenticatedPrincipal::dotPath($claims, $s->principalClaim);
        if (!is_string($name) || $name === '' || strlen($name) > self::MAX_NAME_BYTES) {
            return null;
        }
        $tenant = $s->tenantClaim === '' ? null : AuthenticatedPrincipal::dotPath($claims, $s->tenantClaim);
        return new AuthenticatedPrincipal(
            $name,
            AuthenticationMethod::JWT,
            self::values($claims, $s->rolesClaim),
            self::values($claims, $s->scopesClaim),
            self::values($claims, $s->authoritiesClaim),
            $claims,
            $s->issuer,
            is_int($claims['exp'] ?? null) ? $claims['exp'] : (is_float($claims['exp'] ?? null) ? (int)$claims['exp'] : null),
            is_string($tenant) && $tenant !== '' ? $tenant : null,
        );
    }

    /**
     * A dot-path claim as a string list: an array, or a space-separated
     * string ("scope"). Oversized values and lists are cut (DEBUG count only).
     *
     * @return list<string>
     */
    public static function values(array $claims, string $path): array {
        if ($path === '') {
            return [];
        }
        $v = AuthenticatedPrincipal::dotPath($claims, $path);
        if (is_string($v)) {
            $v = preg_split('/\s+/', trim($v), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        }
        if (!is_array($v)) {
            return [];
        }
        $out = [];
        $dropped = 0;
        foreach ($v as $item) {
            if (!is_string($item) || $item === '' || strlen($item) > self::MAX_VALUE_BYTES || count($out) >= self::MAX_VALUES) {
                $dropped++;
                continue;
            }
            $out[] = $item;
        }
        if ($dropped > 0) {
            self::logDebug('Claim ' . $path . ': ' . $dropped . ' value(s) dropped');
        }
        return array_values(array_unique($out));
    }
}
