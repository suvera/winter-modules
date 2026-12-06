<?php
declare(strict_types=1);

namespace dev\winterframework\security\authn\jwt;

use dev\winterframework\exception\WinterException;
use dev\winterframework\security\core\exception\SecError;

/** A JWKS or discovery fetch failed; $status is the HTTP status or "transport"/"invalid". Never sent to clients. */
class JwksFetchException extends WinterException {
    protected const DEFAULT_ERROR_CODE = SecError::UNAVAILABLE;

    public function __construct(public readonly string $status, string $message = '') {
        parent::__construct('JWKS fetch failed: ' . ($message !== '' ? $message : $status));
    }
}
