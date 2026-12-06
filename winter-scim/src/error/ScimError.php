<?php
declare(strict_types=1);

namespace dev\winterframework\scim\error;

use dev\winterframework\exception\code\ErrorCode;
use dev\winterframework\exception\code\ErrorCodeDefaults;

/**
 * Error codes of winter-scim, area SCIM (winter-boot 2.4+ error codes).
 * Numbers are never reused or renumbered. Templates never carry request
 * data: the throw-site messages keep the details for the log.
 */
enum ScimError: string implements ErrorCode {
    use ErrorCodeDefaults;

    case UNCLASSIFIED                 = 'WINTER-SCIM-0000';
    case RESOURCE_NOT_FOUND           = 'WINTER-SCIM-0001';
    case INVALID_ATTRIBUTE_PATH       = 'WINTER-SCIM-0002';
    case ATTRIBUTE_PATH_TOO_DEEP      = 'WINTER-SCIM-0003';
    case INVALID_FILTER_VALUE         = 'WINTER-SCIM-0004';
    case UNSUPPORTED_FILTER           = 'WINTER-SCIM-0005';
    case UNKNOWN_ATTRIBUTE            = 'WINTER-SCIM-0006';
    case COMPLEX_ATTRIBUTE_NEEDS_SUB  = 'WINTER-SCIM-0007';
    case FILTER_ATTRIBUTE_UNSUPPORTED = 'WINTER-SCIM-0008';
    case UNKNOWN_SUB_ATTRIBUTE        = 'WINTER-SCIM-0009';
    case NESTED_VALUE_FILTER          = 'WINTER-SCIM-0010';
    case FILTER_SYNTAX                = 'WINTER-SCIM-0011';
    case SEARCH_SCHEMA_MISSING        = 'WINTER-SCIM-0012';
    case FILTER_NOT_STRING            = 'WINTER-SCIM-0013';
    case NOT_AN_INTEGER               = 'WINTER-SCIM-0014';
    case VALUE_NOT_OBJECT             = 'WINTER-SCIM-0015';
    case INVALID_PATCH_PATH           = 'WINTER-SCIM-0016';
    case READ_ONLY_ATTRIBUTE          = 'WINTER-SCIM-0017';
    case NOT_MULTI_VALUED_COMPLEX     = 'WINTER-SCIM-0018';
    case NO_FILTER_MATCH              = 'WINTER-SCIM-0019';
    case PATCH_SCHEMA_MISSING         = 'WINTER-SCIM-0020';
    case PATCH_OPERATIONS_INVALID     = 'WINTER-SCIM-0021';
    case PATCH_OPERATION_NOT_OBJECT   = 'WINTER-SCIM-0022';
    case PATCH_OP_INVALID             = 'WINTER-SCIM-0023';
    case PATCH_PATH_INVALID           = 'WINTER-SCIM-0024';
    case PATCH_REMOVE_NEEDS_PATH      = 'WINTER-SCIM-0025';
    case PATCH_VALUE_MISSING          = 'WINTER-SCIM-0026';
    case PATCH_VALUE_NOT_ATTRIBUTES   = 'WINTER-SCIM-0027';
    case RESOURCE_NOT_OBJECT          = 'WINTER-SCIM-0028';
    case RESOURCE_SCHEMA_MISSING      = 'WINTER-SCIM-0029';
    case EXTENSION_NOT_OBJECT         = 'WINTER-SCIM-0030';
    case EXTENSION_REQUIRED           = 'WINTER-SCIM-0031';
    case IMMUTABLE_ATTRIBUTE          = 'WINTER-SCIM-0032';
    case REQUIRED_ATTRIBUTE           = 'WINTER-SCIM-0033';
    case INVALID_ATTRIBUTE_VALUE      = 'WINTER-SCIM-0034';
    case UNKNOWN_SCHEMA               = 'WINTER-SCIM-0035';
    case ME_NOT_SUPPORTED             = 'WINTER-SCIM-0036';
    case UNKNOWN_RESOURCE_TYPE        = 'WINTER-SCIM-0037';
    case INTERNAL                     = 'WINTER-SCIM-0038';
    case BODY_INVALID_JSON            = 'WINTER-SCIM-0039';
    case BODY_NOT_OBJECT              = 'WINTER-SCIM-0040';

    public function template(): string {
        return match ($this) {
            self::UNCLASSIFIED => 'Unclassified winter-scim error',
            self::RESOURCE_NOT_FOUND => 'Resource not found',
            self::INVALID_ATTRIBUTE_PATH => 'Invalid attribute path',
            self::ATTRIBUTE_PATH_TOO_DEEP => 'The attribute path is nested too deeply',
            self::INVALID_FILTER_VALUE => 'Invalid filter value',
            self::UNSUPPORTED_FILTER => 'Unsupported filter',
            self::UNKNOWN_ATTRIBUTE => 'Unknown attribute',
            self::COMPLEX_ATTRIBUTE_NEEDS_SUB => 'A complex attribute needs one of its sub-attributes',
            self::FILTER_ATTRIBUTE_UNSUPPORTED => 'Filtering on this attribute is not supported',
            self::UNKNOWN_SUB_ATTRIBUTE => 'Unknown sub-attribute',
            self::NESTED_VALUE_FILTER => 'Value filters cannot be nested',
            self::FILTER_SYNTAX => 'Invalid filter or path syntax',
            self::SEARCH_SCHEMA_MISSING => 'A search request must carry the SearchRequest schema',
            self::FILTER_NOT_STRING => 'The filter must be a string',
            self::NOT_AN_INTEGER => 'The parameter must be an integer',
            self::VALUE_NOT_OBJECT => 'The value must be an object',
            self::INVALID_PATCH_PATH => 'Invalid patch path',
            self::READ_ONLY_ATTRIBUTE => 'The attribute is read-only',
            self::NOT_MULTI_VALUED_COMPLEX => 'The attribute is not a multi-valued complex attribute',
            self::NO_FILTER_MATCH => 'No value matches the filter',
            self::PATCH_SCHEMA_MISSING => 'A PATCH request must carry the PatchOp schema',
            self::PATCH_OPERATIONS_INVALID => 'Operations must be a non-empty list',
            self::PATCH_OPERATION_NOT_OBJECT => 'A patch operation must be an object',
            self::PATCH_OP_INVALID => 'A patch op must be add, remove or replace',
            self::PATCH_PATH_INVALID => 'A patch path must be a string',
            self::PATCH_REMOVE_NEEDS_PATH => 'A remove operation needs a path',
            self::PATCH_VALUE_MISSING => 'The patch operation needs a value',
            self::PATCH_VALUE_NOT_ATTRIBUTES => 'Without a path, the value must be an object of attributes',
            self::RESOURCE_NOT_OBJECT => 'The resource must be a JSON object',
            self::RESOURCE_SCHEMA_MISSING => 'The resource schemas must include its core schema',
            self::EXTENSION_NOT_OBJECT => 'A schema extension must be an object',
            self::EXTENSION_REQUIRED => 'A required schema extension is missing',
            self::IMMUTABLE_ATTRIBUTE => 'The attribute is immutable',
            self::REQUIRED_ATTRIBUTE => 'A required attribute is missing',
            self::INVALID_ATTRIBUTE_VALUE => 'Invalid attribute value',
            self::UNKNOWN_SCHEMA => 'Unknown schema',
            self::ME_NOT_SUPPORTED => '/Me is not supported',
            self::UNKNOWN_RESOURCE_TYPE => 'Unknown resource type',
            self::INTERNAL => 'Internal error',
            self::BODY_INVALID_JSON => 'The body is not valid JSON',
            self::BODY_NOT_OBJECT => 'The body must be a JSON object',
        };
    }
}
