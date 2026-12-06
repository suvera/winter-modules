<?php
declare(strict_types=1);
namespace dev\winterframework\kafka\exception;

use RuntimeException;
use dev\winterframework\exception\code\CodedException;
use dev\winterframework\exception\code\CodedExceptionTrait;
use dev\winterframework\kafka\error\KafkaError;

class KafkaException extends RuntimeException implements CodedException {
    use CodedExceptionTrait;

    protected const DEFAULT_ERROR_CODE = KafkaError::UNCLASSIFIED;
}