<?php
declare(strict_types=1);

namespace dev\winterframework\data\memcache\error;

use dev\winterframework\exception\code\ErrorCode;
use dev\winterframework\exception\code\ErrorCodeDefaults;

/**
 * Error codes of winter-data-memcache, area MEMC (winter-boot 2.4+ error codes).
 * Numbers are never reused or renumbered. Templates never carry request
 * data: the throw-site messages keep the details for the log.
 */
enum MemcacheError: string implements ErrorCode {
    use ErrorCodeDefaults;

    case UNCLASSIFIED                = 'WINTER-MEMC-0000';
    case BEAN_NAME_CONFLICT          = 'WINTER-MEMC-0001';
    case CACHE_VALUE_PROVIDER_FAILED = 'WINTER-MEMC-0002';
    case CACHE_VALUE_TYPE_MISMATCH   = 'WINTER-MEMC-0003';

    public function template(): string {
        return match ($this) {
            self::UNCLASSIFIED => 'Unclassified winter-data-memcache error',
            self::BEAN_NAME_CONFLICT => 'A bean already exists with the configured Memcache name',
            self::CACHE_VALUE_PROVIDER_FAILED => 'The cache value provider failed',
            self::CACHE_VALUE_TYPE_MISMATCH => 'The cached value is not of the expected type',
        };
    }
}
