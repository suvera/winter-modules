<?php
declare(strict_types=1);

namespace dev\winterframework\security\core\exception;

use dev\winterframework\exception\HttpRestException;
use dev\winterframework\web\http\HttpStatus;

/** 503: no usable signing keys (IdP down, waiter cap). The client's token may be fine. */
class SecurityUnavailableException extends HttpRestException {
    protected const DEFAULT_ERROR_CODE = SecError::UNAVAILABLE;

    public const RETRY_AFTER_SECONDS = 5;

    public function __construct(?\Throwable $previous = null) {
        if (!isset(HttpStatus::$SERVICE_UNAVAILABLE)) {
            HttpStatus::init();
        }
        parent::__construct(HttpStatus::$SERVICE_UNAVAILABLE, 'Authentication temporarily unavailable', $previous);
    }
}
