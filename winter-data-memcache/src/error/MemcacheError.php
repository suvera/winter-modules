<?php
declare(strict_types=1);

namespace dev\winterframework\data\memcache\error;

use dev\winterframework\exception\code\ErrorCode;
use dev\winterframework\exception\code\ErrorCodeDefaults;

/**
 * Error codes of winter-data-memcache, area MEMC (winter-boot 2.4+ error codes).
 * Numbers are never reused or renumbered; specific cases are added as the
 * module's throw sites are classified.
 */
enum MemcacheError: string implements ErrorCode {
    use ErrorCodeDefaults;

    case UNCLASSIFIED = 'WINTER-MEMC-0000';

    public function template(): string {
        return 'Unclassified winter-data-memcache error';
    }
}
