<?php
declare(strict_types=1);

namespace dev\winterframework\security\authz\expr;

use dev\winterframework\stereotype\util\ComponentName;
use Throwable;

/** Tokenizer for the closed #[PreAuthorize] grammar; anything else is a syntax error. */
final class Lexer {
    public const MAX_LENGTH = 2048;

    /** @return list<Token> */
    public static function tokenize(string $src): array {
        if (strlen($src) > self::MAX_LENGTH) {
            throw new ExpressionSyntaxException('expression longer than ' . self::MAX_LENGTH . ' bytes');
        }
        $tokens = [];
        $n = strlen($src);
        $i = 0;
        while ($i < $n) {
            $c = $src[$i];
            $col = $i + 1;
            if ($c === ' ' || $c === "\t" || $c === "\n" || $c === "\r") {
                $i++;
                continue;
            }
            if (ctype_alpha($c) || $c === '_') {
                $j = $i;
                while ($j < $n && (ctype_alnum($src[$j]) || $src[$j] === '_')) {
                    $j++;
                }
                $tokens[] = new Token(Token::IDENT, substr($src, $i, $j - $i), $col);
                $i = $j;
                continue;
            }
            if (ctype_digit($c) || ($c === '-' && $i + 1 < $n && ctype_digit($src[$i + 1]))) {
                $j = $i + 1;
                while ($j < $n && ctype_digit($src[$j])) {
                    $j++;
                }
                $text = substr($src, $i, $j - $i);
                if (strlen(ltrim($text, '-')) > 18) {
                    throw new ExpressionSyntaxException('integer too long at column ' . $col);
                }
                $tokens[] = new Token(Token::INT, (int)$text, $col);
                $i = $j;
                continue;
            }
            if ($c === "'") {
                $j = $i + 1;
                $buf = '';
                $closed = false;
                while ($j < $n) {
                    if ($src[$j] === '\\' && $j + 1 < $n && $src[$j + 1] === "'") {
                        $buf .= "'";
                        $j += 2;
                        continue;
                    }
                    if ($src[$j] === "'") {
                        $closed = true;
                        break;
                    }
                    $buf .= $src[$j];
                    $j++;
                }
                if (!$closed) {
                    throw new ExpressionSyntaxException('unterminated string at column ' . $col);
                }
                $tokens[] = new Token(Token::STRING, $buf, $col);
                $i = $j + 1;
                continue;
            }
            if ($c === '#' && $i + 1 < $n && $src[$i + 1] === '{') {
                $end = strpos($src, '}', $i);
                if ($end === false) {
                    throw new ExpressionSyntaxException('unterminated #{...} at column ' . $col);
                }
                $ref = substr($src, $i, $end - $i + 1);
                try {
                    $args = (new ComponentName($ref))->getArguments();
                } catch (Throwable $e) {
                    throw new ExpressionSyntaxException('invalid argument reference at column ' . $col, 0, $e);
                }
                if (count($args) !== 1 || !isset($args[$ref])) {
                    throw new ExpressionSyntaxException('invalid argument reference at column ' . $col);
                }
                $segments = explode('.', (string)preg_replace('/\s+/', '', substr($ref, 2, -1)));
                $root = $segments[0];
                if (!preg_match('/^[a-zA-Z_]\w*$/', $root)) {
                    throw new ExpressionSyntaxException('argument reference must start with a parameter name at column ' . $col);
                }
                foreach (array_slice($segments, 1) as $seg) {
                    // ComponentName reads a bare name as a variable ($order->$id): only getters are allowed.
                    if (!preg_match('/^[a-zA-Z_]\w*\(\)$/', $seg)) {
                        throw new ExpressionSyntaxException('argument reference may only call getters (#{order.getOwnerId()}) at column ' . $col);
                    }
                }
                $tokens[] = new Token(Token::ARGREF, $ref, $col, $args[$ref], $root);
                $i = $end + 1;
                continue;
            }
            $two = substr($src, $i, 2);
            if ($two === '==' || $two === '!=') {
                $tokens[] = new Token(Token::OP, $two, $col);
                $i += 2;
                continue;
            }
            if (str_contains('().,[]', $c)) {
                $tokens[] = new Token(Token::PUNCT, $c, $col);
                $i++;
                continue;
            }
            throw new ExpressionSyntaxException('unexpected character at column ' . $col);
        }
        $tokens[] = new Token(Token::EOF, '', $n + 1);
        return $tokens;
    }
}
