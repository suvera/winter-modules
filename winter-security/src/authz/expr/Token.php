<?php
declare(strict_types=1);

namespace dev\winterframework\security\authz\expr;

final readonly class Token {
    public const IDENT = 'ident';
    public const STRING = 'string';
    public const INT = 'int';
    public const ARGREF = 'argref';
    public const OP = 'op';
    public const PUNCT = 'punct';
    public const EOF = 'eof';

    public function __construct(
        public string $type,
        public string|int $value,
        /** 1-based column in the expression. */
        public int $column,
        /** For ARGREF: the validated inline code of the reference. */
        public string $code = '',
        /** For ARGREF: the first segment (parameter name or "target"). */
        public string $root = '',
    ) {
    }
}
