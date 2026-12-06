<?php
declare(strict_types=1);

namespace dev\winterframework\security\authn;

use dev\winterframework\security\core\exception\InvalidCredentialsException;
use dev\winterframework\web\http\HttpRequest;

/**
 * Reads the bearer token from the Authorization header only (RFC 6750 2.1);
 * query-string and form tokens are never accepted.
 */
final class BearerTokenExtractor {

    /**
     * The token, or null when there is no Authorization header or it uses
     * another scheme (left for other interceptors).
     *
     * @throws InvalidCredentialsException invalid_request: several headers, or a malformed Bearer value
     */
    public static function extract(HttpRequest $request): ?string {
        $values = $request->getHeader('Authorization') ?? [];
        if (count($values) > 1) {
            throw new InvalidCredentialsException('invalid_request');
        }
        if (count($values) === 0) {
            return null;
        }
        $value = (string)reset($values);
        if (trim($value) === '') {
            throw new InvalidCredentialsException('invalid_request');
        }
        if (!preg_match('/^\s*([A-Za-z][A-Za-z0-9._~+\-]*)(?:\s+(.*))?$/s', $value, $m)) {
            throw new InvalidCredentialsException('invalid_request');
        }
        if (strcasecmp($m[1], 'Bearer') !== 0) {
            return null;
        }
        $token = trim($m[2] ?? '');
        if (!preg_match('/^[A-Za-z0-9\-._~+\/]+=*$/', $token)) {
            throw new InvalidCredentialsException('invalid_request');
        }
        return $token;
    }
}
