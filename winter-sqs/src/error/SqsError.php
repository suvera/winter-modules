<?php
declare(strict_types=1);

namespace dev\winterframework\sqs\error;

use dev\winterframework\exception\code\ErrorCode;
use dev\winterframework\exception\code\ErrorCodeDefaults;

/**
 * Error codes of winter-sqs, area SQS (winter-boot 2.4+ error codes).
 * Numbers are never reused or renumbered. Templates never carry request
 * data: the throw-site messages keep the details for the log.
 */
enum SqsError: string implements ErrorCode {
    use ErrorCodeDefaults;

    case UNCLASSIFIED         = 'WINTER-SQS-0000';
    case BEAN_NAME_CONFLICT   = 'WINTER-SQS-0001';
    case CONNECTION_NOT_FOUND = 'WINTER-SQS-0002';
    case SEND_FAILED          = 'WINTER-SQS-0003';
    case HTTP_CONNECT_FAILED  = 'WINTER-SQS-0004';

    public function template(): string {
        return match ($this) {
            self::UNCLASSIFIED => 'Unclassified winter-sqs error',
            self::BEAN_NAME_CONFLICT => 'A bean already exists with the configured SQS connection name',
            self::CONNECTION_NOT_FOUND => 'No SQS connection is configured with that name',
            self::SEND_FAILED => 'Could not send the SQS message',
            self::HTTP_CONNECT_FAILED => 'Could not connect to SQS',
        };
    }
}
