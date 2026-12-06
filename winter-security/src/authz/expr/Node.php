<?php
declare(strict_types=1);

namespace dev\winterframework\security\authz\expr;

/** An expression tree node; immutable. */
final readonly class Node {
    public const OR = 'or';
    public const AND = 'and';
    public const NOT = 'not';
    public const CMP = 'cmp';
    public const CALL = 'call';
    public const PRINCIPAL = 'principal';
    public const ARG = 'arg';
    public const LITERAL = 'literal';

    /**
     * @param list<Node> $children
     * @param mixed $value OR/AND/NOT: unused; CMP: operator; CALL: function name;
     *        PRINCIPAL: 'name'|'tenant'|claim path; ARG: inline code; LITERAL: the value
     */
    public function __construct(
        public string $kind,
        public mixed $value = null,
        public array $children = [],
        /** PRINCIPAL: true for principal.claim('...'). */
        public bool $claim = false,
    ) {
    }
}
