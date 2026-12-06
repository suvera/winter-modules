<?php
declare(strict_types=1);

namespace dev\winterframework\s3\error;

use dev\winterframework\exception\code\ErrorCode;
use dev\winterframework\exception\code\ErrorCodeDefaults;

/**
 * Error codes of winter-s3, area S3 (winter-boot 2.4+ error codes).
 * Numbers are never reused or renumbered. Templates never carry request
 * data: the throw-site messages keep the details for the log.
 */
enum S3Error: string implements ErrorCode {
    use ErrorCodeDefaults;

    case UNCLASSIFIED        = 'WINTER-S3-0000';
    case BEAN_NAME_CONFLICT  = 'WINTER-S3-0001';
    case INVALID_HTTP_CONFIG = 'WINTER-S3-0002';
    case HTTP_CONNECT_FAILED = 'WINTER-S3-0003';

    public function template(): string {
        return match ($this) {
            self::UNCLASSIFIED => 'Unclassified winter-s3 error',
            self::BEAN_NAME_CONFLICT => 'A bean already exists with the configured S3 name',
            self::INVALID_HTTP_CONFIG => 's3-config has a misconfigured http section',
            self::HTTP_CONNECT_FAILED => 'Could not connect to S3',
        };
    }
}
