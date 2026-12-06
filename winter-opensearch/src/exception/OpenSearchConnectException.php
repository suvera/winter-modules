<?php
declare(strict_types=1);

namespace dev\winterframework\opensearch\exception;

use dev\winterframework\exception\code\CodedException;
use dev\winterframework\exception\code\CodedExceptionTrait;
use dev\winterframework\opensearch\error\OpenSearchError;
use GuzzleHttp\Ring\Exception\ConnectException;

/**
 * The Ring ConnectException that SwooleHttpHandler reports when it cannot
 * reach OpenSearch, coded (winter-boot 2.4+). The OpenSearch client still
 * sees a ConnectException (instanceof), so its retry logic is unchanged.
 */
class OpenSearchConnectException extends ConnectException implements CodedException {
    use CodedExceptionTrait;

    protected const DEFAULT_ERROR_CODE = OpenSearchError::CONNECT_FAILED;
}
