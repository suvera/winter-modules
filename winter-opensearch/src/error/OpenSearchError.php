<?php
declare(strict_types=1);

namespace dev\winterframework\opensearch\error;

use dev\winterframework\exception\code\ErrorCode;
use dev\winterframework\exception\code\ErrorCodeDefaults;

/**
 * Error codes of winter-opensearch, area OSRCH (winter-boot 2.4+ error codes).
 * Numbers are never reused or renumbered. Templates never carry request
 * data: the throw-site messages keep the details for the log.
 */
enum OpenSearchError: string implements ErrorCode {
    use ErrorCodeDefaults;

    case UNCLASSIFIED              = 'WINTER-OSRCH-0000';
    case BEAN_NAME_CONFLICT        = 'WINTER-OSRCH-0001';
    case INVALID_CONNECTION_PARAMS = 'WINTER-OSRCH-0002';
    case INVALID_AWS_CONFIG        = 'WINTER-OSRCH-0003';
    case AWS_REGION_MISSING        = 'WINTER-OSRCH-0004';
    case CONNECT_FAILED            = 'WINTER-OSRCH-0005';
    case TRANSPORT_FAILED          = 'WINTER-OSRCH-0006';

    public function template(): string {
        return match ($this) {
            self::UNCLASSIFIED => 'Unclassified winter-opensearch error',
            self::BEAN_NAME_CONFLICT => 'A bean already exists with the configured OpenSearch name',
            self::INVALID_CONNECTION_PARAMS => 'opensearch-config has a misconfigured connection_params',
            self::INVALID_AWS_CONFIG => 'opensearch-config has a misconfigured aws section',
            self::AWS_REGION_MISSING => 'The opensearch-config aws section requires region',
            self::CONNECT_FAILED => 'Could not connect to OpenSearch',
            self::TRANSPORT_FAILED => 'The OpenSearch request failed',
        };
    }
}
