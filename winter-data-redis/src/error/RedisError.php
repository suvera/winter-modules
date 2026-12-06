<?php
declare(strict_types=1);

namespace dev\winterframework\data\redis\error;

use dev\winterframework\exception\code\ErrorCode;
use dev\winterframework\exception\code\ErrorCodeDefaults;

/**
 * Error codes of winter-data-redis, area REDIS (winter-boot 2.4+ error codes).
 * Numbers are never reused or renumbered; specific cases are added as the
 * module's throw sites are classified.
 */
enum RedisError: string implements ErrorCode {
    use ErrorCodeDefaults;

    case UNCLASSIFIED = 'WINTER-REDIS-0000';

    public function template(): string {
        return 'Unclassified winter-data-redis error';
    }
}
