<?php
declare(strict_types=1);

namespace dev\winterframework\security\authz\expr;

use dev\winterframework\exception\WinterException;
use dev\winterframework\security\core\exception\SecError;

/** A #[PreAuthorize] expression that does not parse; a boot error. */
class ExpressionSyntaxException extends WinterException {
    protected const DEFAULT_ERROR_CODE = SecError::EXPRESSION_SYNTAX;
}
