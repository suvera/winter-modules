<?php
declare(strict_types=1);

namespace dev\winterframework\opensearch\exception;

use dev\winterframework\exception\code\CodedException;
use dev\winterframework\exception\code\CodedExceptionTrait;
use dev\winterframework\opensearch\error\OpenSearchError;
use GuzzleHttp\Ring\Exception\RingException;

/**
 * The Ring RingException that SwooleHttpHandler reports when an OpenSearch
 * request fails, coded (winter-boot 2.4+). The OpenSearch client still sees
 * a RingException (instanceof), so its error handling is unchanged.
 */
class OpenSearchTransportException extends RingException implements CodedException {
    use CodedExceptionTrait;

    protected const DEFAULT_ERROR_CODE = OpenSearchError::TRANSPORT_FAILED;
}
