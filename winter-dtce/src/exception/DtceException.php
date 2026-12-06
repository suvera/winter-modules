<?php
declare(strict_types=1);

namespace dev\winterframework\dtce\exception;

use RuntimeException;
use dev\winterframework\exception\code\CodedException;
use dev\winterframework\exception\code\CodedExceptionTrait;
use dev\winterframework\dtce\error\DtceError;

class DtceException extends RuntimeException implements CodedException {
    use CodedExceptionTrait;

    protected const DEFAULT_ERROR_CODE = DtceError::UNCLASSIFIED;
}