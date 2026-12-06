<?php

declare(strict_types=1);

namespace dev\winterframework\saml;

use RuntimeException;
use dev\winterframework\exception\code\CodedException;
use dev\winterframework\exception\code\CodedExceptionTrait;
use dev\winterframework\saml\error\SamlError;

/**
 * A SAML message the service provider refuses. The message says why, for the
 * log; show users a generic sign-in failure instead.
 */
final class SamlException extends RuntimeException implements CodedException {
    use CodedExceptionTrait;

    protected const DEFAULT_ERROR_CODE = SamlError::UNCLASSIFIED;
}
