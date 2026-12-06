<?php
declare(strict_types=1);

namespace dev\winterframework\security\core\exception;

use dev\winterframework\exception\code\ErrorCode;
use dev\winterframework\exception\code\ErrorCodeDefaults;

/**
 * Error codes of winter-security, area SEC (winter-boot 2.4+ error codes).
 * Registered with the catalog in SecurityModule::init(). Numbers are never
 * reused or renumbered. Templates never carry request data, tokens or claims.
 */
enum SecError: string implements ErrorCode {
    use ErrorCodeDefaults;

    case UNCLASSIFIED                = 'WINTER-SEC-0000';
    case AUTHENTICATION_REQUIRED     = 'WINTER-SEC-0001';
    case INVALID_CREDENTIALS         = 'WINTER-SEC-0002';
    case ACCESS_DENIED               = 'WINTER-SEC-0003';
    case CSRF_REJECTED               = 'WINTER-SEC-0004';
    case UNAVAILABLE                 = 'WINTER-SEC-0005';
    case CREDENTIAL_NOT_SERIALIZABLE = 'WINTER-SEC-0006';
    case MCP_TOOL_DENIED             = 'WINTER-SEC-0007';
    case INSUFFICIENT_SCOPE          = 'WINTER-SEC-0008';
    case NOT_INITIALISED             = 'WINTER-SEC-0009';
    case EXPRESSION_SYNTAX           = 'WINTER-SEC-0010';
    case CONFIG_INVALID              = 'WINTER-SEC-0011';
    case ATTRIBUTE_PLACEMENT         = 'WINTER-SEC-0012';
    case THROTTLE_UNAVAILABLE        = 'WINTER-SEC-0013';
    case INVALID_SNAPSHOT            = 'WINTER-SEC-0014';
    case EXPRESSION_EVALUATION       = 'WINTER-SEC-0015';

    public function template(): string {
        return match ($this) {
            self::UNCLASSIFIED => 'Unclassified winter-security error',
            self::AUTHENTICATION_REQUIRED => 'Authentication required',
            self::INVALID_CREDENTIALS => 'The access token is invalid',
            self::ACCESS_DENIED => 'Access denied',
            self::CSRF_REJECTED => 'CSRF check failed',
            self::UNAVAILABLE => 'Authentication temporarily unavailable',
            self::CREDENTIAL_NOT_SERIALIZABLE => 'Credential is not serializable',
            self::MCP_TOOL_DENIED => 'Tool call not permitted',
            self::INSUFFICIENT_SCOPE => 'Insufficient scope',
            self::NOT_INITIALISED => 'Security not initialised',
            self::EXPRESSION_SYNTAX => 'Invalid #[PreAuthorize] expression',
            self::CONFIG_INVALID => 'Invalid security configuration',
            self::ATTRIBUTE_PLACEMENT => 'Security attribute in a place where it cannot be enforced',
            self::THROTTLE_UNAVAILABLE => 'Login/API-key throttling needs winter-boot rate limiting',
            self::INVALID_SNAPSHOT => 'Not a principal snapshot',
            self::EXPRESSION_EVALUATION => '#[PreAuthorize] expression could not be evaluated',
        };
    }

    /** Only the JWKS-outage 503 keeps its code and message in the response. */
    public function isClientVisible(): bool {
        return $this === self::UNAVAILABLE;
    }
}
