<?php
declare(strict_types=1);

namespace dev\winterframework\security\core\exception;

use dev\winterframework\exception\HttpRestException;
use dev\winterframework\web\http\HttpStatus;

/** 403: the caller is authenticated but not allowed. */
class AccessDeniedException extends HttpRestException {
    protected const DEFAULT_ERROR_CODE = SecError::ACCESS_DENIED;

    public function __construct(string $message = 'Access denied', ?\Throwable $previous = null) {
        if (!isset(HttpStatus::$FORBIDDEN)) {
            HttpStatus::init();
        }
        parent::__construct(HttpStatus::$FORBIDDEN, $message, $previous);
    }
}
