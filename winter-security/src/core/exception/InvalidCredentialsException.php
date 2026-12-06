<?php
declare(strict_types=1);

namespace dev\winterframework\security\core\exception;

use dev\winterframework\exception\HttpRestException;
use dev\winterframework\web\http\HttpStatus;

/**
 * 401: a credential was presented but is invalid, expired or malformed.
 * $reason (invalid_token | invalid_request) is the RFC 6750 error code; the
 * message stays generic, the failed check is only DEBUG-logged.
 */
class InvalidCredentialsException extends HttpRestException {
    protected const DEFAULT_ERROR_CODE = SecError::INVALID_CREDENTIALS;

    public function __construct(
        public readonly string $reason = 'invalid_token',
        ?\Throwable $previous = null
    ) {
        if (!isset(HttpStatus::$UNAUTHORIZED)) {
            HttpStatus::init();
        }
        parent::__construct(HttpStatus::$UNAUTHORIZED, 'The access token is invalid', $previous);
    }
}
