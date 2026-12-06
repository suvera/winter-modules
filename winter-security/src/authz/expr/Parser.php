<?php
declare(strict_types=1);

namespace dev\winterframework\security\authz\expr;

/**
 * Recursive-descent parser for the closed grammar of section 5.5:
 *   expr := orExpr; orExpr := andExpr ('or' andExpr)*; andExpr := notExpr ('and' notExpr)*
 *   notExpr := 'not' notExpr | cmpExpr; cmpExpr := operand (('=='|'!='|'in') operand)?
 *   operand := call | ref | literal | '(' expr ')'
 */
final class Parser {
    /** Function name => [min args, max args]. */
    public const FUNCTIONS = [
        'isAuthenticated' => [0, 0], 'isAnonymous' => [0, 0], 'permitAll' => [0, 0], 'denyAll' => [0, 0],
        'hasRole' => [1, 1], 'hasScope' => [1, 1], 'hasAuthority' => [1, 1],
        'hasAnyRole' => [1, 64], 'hasAllRoles' => [1, 64], 'hasAnyScope' => [1, 64], 'hasAnyAuthority' => [1, 64],
        'hasPermission' => [2, 2],
    ];
    private const MAX_DEPTH = 32;
    private const MAX_LIST = 64;

    /** @var list<Token> */
    private array $tokens;
    private int $pos = 0;
    private int $depth = 0;
    /** @var array<string, true> */
    private array $argRoots = [];

    private function __construct(string $src) {
        $this->tokens = Lexer::tokenize($src);
    }

    public static function parse(string $src): Expression {
        $p = new self($src);
        $node = $p->expr();
        $t = $p->peek();
        if ($t->type !== Token::EOF) {
            throw new ExpressionSyntaxException('unexpected token at column ' . $t->column);
        }
        return new Expression($src, $node, array_keys($p->argRoots));
    }

    private function peek(): Token {
        return $this->tokens[$this->pos];
    }

    private function next(): Token {
        return $this->tokens[$this->pos++];
    }

    private function isIdent(string $word): bool {
        $t = $this->peek();
        return $t->type === Token::IDENT && $t->value === $word;
    }

    private function isPunct(string $c): bool {
        $t = $this->peek();
        return $t->type === Token::PUNCT && $t->value === $c;
    }

    private function expect(string $c): void {
        if (!$this->isPunct($c)) {
            throw new ExpressionSyntaxException('expected "' . $c . '" at column ' . $this->peek()->column);
        }
        $this->pos++;
    }

    private function expr(): Node {
        if (++$this->depth > self::MAX_DEPTH) {
            throw new ExpressionSyntaxException('expression nested too deeply');
        }
        try {
            $left = $this->andExpr();
            while ($this->isIdent('or')) {
                $this->pos++;
                $left = new Node(Node::OR, null, [$left, $this->andExpr()]);
            }
            return $left;
        } finally {
            $this->depth--;
        }
    }

    private function andExpr(): Node {
        $left = $this->notExpr();
        while ($this->isIdent('and')) {
            $this->pos++;
            $left = new Node(Node::AND, null, [$left, $this->notExpr()]);
        }
        return $left;
    }

    private function notExpr(): Node {
        if ($this->isIdent('not')) {
            $this->pos++;
            if (++$this->depth > self::MAX_DEPTH) {
                throw new ExpressionSyntaxException('expression nested too deeply');
            }
            try {
                return new Node(Node::NOT, null, [$this->notExpr()]);
            } finally {
                $this->depth--;
            }
        }
        return $this->cmpExpr();
    }

    private function cmpExpr(): Node {
        $left = $this->operand();
        $t = $this->peek();
        if ($t->type === Token::OP) {
            $this->pos++;
            return new Node(Node::CMP, $t->value, [$left, $this->operand()]);
        }
        if ($this->isIdent('in')) {
            $this->pos++;
            return new Node(Node::CMP, 'in', [$left, $this->operand()]);
        }
        return $left;
    }

    private function operand(): Node {
        $t = $this->peek();
        if ($this->isPunct('(')) {
            $this->pos++;
            $n = $this->expr();
            $this->expect(')');
            return $n;
        }
        if ($t->type === Token::IDENT && isset(self::FUNCTIONS[$t->value])) {
            return $this->call();
        }
        if ($t->type === Token::IDENT && $t->value === 'principal') {
            return $this->principalRef();
        }
        if ($t->type === Token::ARGREF) {
            $this->pos++;
            $this->argRoots[$t->root] = true;
            return new Node(Node::ARG, $t->code);
        }
        if ($t->type === Token::IDENT && !in_array($t->value, ['true', 'false', 'null'], true)) {
            throw new ExpressionSyntaxException('unknown function or name at column ' . $t->column);
        }
        return $this->literal();
    }

    private function call(): Node {
        $t = $this->next();
        $name = (string)$t->value;
        $this->expect('(');
        $args = [];
        if (!$this->isPunct(')')) {
            do {
                $args[] = $this->arg();
                if (count($args) > self::FUNCTIONS[$name][1]) {
                    break;
                }
                if (!$this->isPunct(',')) {
                    break;
                }
                $this->pos++;
            } while (true);
        }
        $this->expect(')');
        [$min, $max] = self::FUNCTIONS[$name];
        if (count($args) < $min || count($args) > $max) {
            throw new ExpressionSyntaxException($name . '() takes ' . ($min === $max ? $min : $min . '-' . $max)
                . ' argument(s) at column ' . $t->column);
        }
        if ($name === 'hasPermission' && !($args[1]->kind === Node::LITERAL && is_string($args[1]->value))) {
            throw new ExpressionSyntaxException('hasPermission() needs a string permission at column ' . $t->column);
        }
        if ($name !== 'hasPermission') {
            foreach ($args as $a) {
                if ($a->kind !== Node::LITERAL || !is_string($a->value)) {
                    throw new ExpressionSyntaxException($name . '() takes string literals at column ' . $t->column);
                }
            }
        }
        return new Node(Node::CALL, $name, $args);
    }

    private function arg(): Node {
        $t = $this->peek();
        if ($t->type === Token::ARGREF) {
            $this->pos++;
            $this->argRoots[$t->root] = true;
            return new Node(Node::ARG, $t->code);
        }
        if ($t->type === Token::IDENT && $t->value === 'principal') {
            return $this->principalRef();
        }
        return $this->literal();
    }

    private function principalRef(): Node {
        $t = $this->next();
        $this->expect('.');
        $f = $this->next();
        if ($f->type === Token::IDENT && ($f->value === 'name' || $f->value === 'tenant')) {
            return new Node(Node::PRINCIPAL, $f->value);
        }
        if ($f->type === Token::IDENT && $f->value === 'claim') {
            $this->expect('(');
            $s = $this->next();
            if ($s->type !== Token::STRING || $s->value === '') {
                throw new ExpressionSyntaxException('principal.claim() needs a claim name at column ' . $s->column);
            }
            $this->expect(')');
            return new Node(Node::PRINCIPAL, $s->value, [], true);
        }
        throw new ExpressionSyntaxException('principal has only name, tenant and claim(...) at column ' . $t->column);
    }

    private function literal(): Node {
        $t = $this->next();
        if ($t->type === Token::STRING || $t->type === Token::INT) {
            return new Node(Node::LITERAL, $t->value);
        }
        if ($t->type === Token::IDENT && in_array($t->value, ['true', 'false', 'null'], true)) {
            return new Node(Node::LITERAL, match ($t->value) { 'true' => true, 'false' => false, default => null });
        }
        if ($t->type === Token::PUNCT && $t->value === '[') {
            $items = [];
            do {
                $item = $this->literal();
                if (is_array($item->value)) {
                    throw new ExpressionSyntaxException('nested lists are not allowed at column ' . $t->column);
                }
                $items[] = $item->value;
                if (count($items) > self::MAX_LIST) {
                    throw new ExpressionSyntaxException('list longer than ' . self::MAX_LIST . ' at column ' . $t->column);
                }
                if (!$this->isPunct(',')) {
                    break;
                }
                $this->pos++;
            } while (true);
            $this->expect(']');
            return new Node(Node::LITERAL, $items);
        }
        throw new ExpressionSyntaxException('unexpected token at column ' . $t->column);
    }
}
