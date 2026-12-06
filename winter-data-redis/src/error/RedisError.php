<?php
declare(strict_types=1);

namespace dev\winterframework\data\redis\error;

use dev\winterframework\exception\code\ErrorCode;
use dev\winterframework\exception\code\ErrorCodeDefaults;

/**
 * Error codes of winter-data-redis, area REDIS (winter-boot 2.4+ error codes).
 * Numbers are never reused or renumbered. Templates never carry request
 * data: the throw-site messages keep the details for the log.
 */
enum RedisError: string implements ErrorCode {
    use ErrorCodeDefaults;

    case UNCLASSIFIED                = 'WINTER-REDIS-0000';
    case EXTENSION_MISSING           = 'WINTER-REDIS-0001';
    case BEAN_NAME_CONFLICT          = 'WINTER-REDIS-0002';
    case QUEUE_SEND_FAILED           = 'WINTER-REDIS-0003';
    case QUEUE_REDIS_BEAN_MISSING    = 'WINTER-REDIS-0004';
    case CACHE_VALUE_PROVIDER_FAILED = 'WINTER-REDIS-0005';
    case CACHE_VALUE_TYPE_MISMATCH   = 'WINTER-REDIS-0006';
    case INVALID_PORT                = 'WINTER-REDIS-0007';
    case STORE_UNAVAILABLE           = 'WINTER-REDIS-0008';

    public function template(): string {
        return match ($this) {
            self::UNCLASSIFIED => 'Unclassified winter-data-redis error',
            self::EXTENSION_MISSING => 'The {extension} extension is required',
            self::BEAN_NAME_CONFLICT => 'A bean already exists with the configured Redis name',
            self::QUEUE_SEND_FAILED => 'Could not send the message to the Redis stream',
            self::QUEUE_REDIS_BEAN_MISSING => 'No Redis bean found for the queue consumer',
            self::CACHE_VALUE_PROVIDER_FAILED => 'The cache value provider failed',
            self::CACHE_VALUE_TYPE_MISMATCH => 'The cached value is not of the expected type',
            self::INVALID_PORT => 'Invalid Redis port',
            self::STORE_UNAVAILABLE => 'The Redis store could not answer',
        };
    }
}
