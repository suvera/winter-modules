<?php
declare(strict_types=1);

namespace dev\winterframework\saml\error;

use dev\winterframework\exception\code\ErrorCode;
use dev\winterframework\exception\code\ErrorCodeDefaults;

/**
 * Error codes of winter-saml, area SAML (winter-boot 2.4+ error codes).
 * Numbers are never reused or renumbered. Templates never carry request
 * data: the throw-site messages keep the details for the log.
 */
enum SamlError: string implements ErrorCode {
    use ErrorCodeDefaults;

    case UNCLASSIFIED              = 'WINTER-SAML-0000';
    case IDP_CERTIFICATE_MISSING   = 'WINTER-SAML-0001';
    case IDP_CERTIFICATE_INVALID   = 'WINTER-SAML-0002';
    case POST_BINDING_UNSUPPORTED  = 'WINTER-SAML-0003';
    case RELAY_STATE_TOO_LONG      = 'WINTER-SAML-0004';
    case RESPONSE_MISSING          = 'WINTER-SAML-0005';
    case RESPONSE_UNREADABLE       = 'WINTER-SAML-0006';
    case NOT_A_RESPONSE            = 'WINTER-SAML-0007';
    case RESPONSE_ISSUER_MISMATCH  = 'WINTER-SAML-0008';
    case IDP_INITIATED_NOT_ALLOWED = 'WINTER-SAML-0009';
    case IN_RESPONSE_TO_MISMATCH   = 'WINTER-SAML-0010';
    case RESPONSE_REJECTED         = 'WINTER-SAML-0011';
    case NO_ASSERTION              = 'WINTER-SAML-0012';
    case ASSERTION_ISSUER_MISMATCH = 'WINTER-SAML-0013';
    case NAME_ID_MISSING           = 'WINTER-SAML-0014';
    case ASSERTION_REPLAYED        = 'WINTER-SAML-0015';

    public function template(): string {
        return match ($this) {
            self::UNCLASSIFIED => 'Unclassified winter-saml error',
            self::IDP_CERTIFICATE_MISSING => 'The identity provider needs at least one signing certificate',
            self::IDP_CERTIFICATE_INVALID => 'An identity provider certificate is not a valid X.509 certificate',
            self::POST_BINDING_UNSUPPORTED => 'HTTP-POST sending is not supported',
            self::RELAY_STATE_TOO_LONG => 'RelayState is longer than 80 bytes',
            self::RESPONSE_MISSING => 'The POST carries no SAMLResponse',
            self::RESPONSE_UNREADABLE => 'Unreadable SAML response',
            self::NOT_A_RESPONSE => 'The message is not a SAML Response',
            self::RESPONSE_ISSUER_MISMATCH => 'The response does not come from the configured identity provider',
            self::IDP_INITIATED_NOT_ALLOWED => 'IdP-initiated sign-in is not allowed',
            self::IN_RESPONSE_TO_MISMATCH => 'The response does not answer this browser\'s sign-in request',
            self::RESPONSE_REJECTED => 'The SAML response was rejected',
            self::NO_ASSERTION => 'The response holds no usable assertion',
            self::ASSERTION_ISSUER_MISMATCH => 'The assertion does not come from the configured identity provider',
            self::NAME_ID_MISSING => 'The assertion has no NameID',
            self::ASSERTION_REPLAYED => 'The assertion was already used',
        };
    }
}
