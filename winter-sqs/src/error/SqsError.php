<?php
declare(strict_types=1);

namespace dev\winterframework\sqs\error;

use dev\winterframework\exception\code\ErrorCode;
use dev\winterframework\exception\code\ErrorCodeDefaults;

/**
 * Error codes of winter-sqs, area SQS (winter-boot 2.4+ error codes).
 * Numbers are never reused or renumbered; specific cases are added as the
 * module's throw sites are classified.
 */
enum SqsError: string implements ErrorCode {
    use ErrorCodeDefaults;

    case UNCLASSIFIED = 'WINTER-SQS-0000';

    public function template(): string {
        return 'Unclassified winter-sqs error';
    }
}
