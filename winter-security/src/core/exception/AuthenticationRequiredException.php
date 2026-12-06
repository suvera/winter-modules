<?php
declare(strict_types=1);

namespace dev\winterframework\security\core\exception;

use dev\winterframework\exception\HttpRestException;
use dev\winterframework\web\http\HttpStatus;

/** 401: no authenticated caller where one is required. */
class AuthenticationRequiredException extends HttpRestException {
    protected const DEFAULT_ERROR_CODE = SecError::AUTHENTICATION_REQUIRED;

    public function __construct(string $message = 'Authentication required', ?\Throwable $previous = null) {
        if (!isset(HttpStatus::$UNAUTHORIZED)) {
            HttpStatus::init();
        }
        parent::__construct(HttpStatus::$UNAUTHORIZED, $message, $previous);
    }
}
