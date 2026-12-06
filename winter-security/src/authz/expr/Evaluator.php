<?php
declare(strict_types=1);

namespace dev\winterframework\security\authz\expr;

use dev\winterframework\exception\builtin\WinterUnexpectedValueException;
use dev\winterframework\security\authz\PermissionEvaluator;
use dev\winterframework\security\core\exception\SecError;
use dev\winterframework\security\core\Principal;
use dev\winterframework\util\log\Wlf4p;
use Throwable;

/**
 * Evaluates a parsed expression. Strict comparison of scalars only; a type
 * error, a failing argument reference or a missing PermissionEvaluator
 * evaluates to deny (fail closed). Principal references compare false for
 * an anonymous caller, so an owner check never matches a null owner.
 */
final class Evaluator {
    use Wlf4p;

    /** Static mode: an argument value nobody knows at boot. */
    private const UNKNOWN = "\0unknown";
    /** A principal reference of an anonymous caller. */
    private const ABSENT = "\0absent";

    private function __construct(
        private readonly ?Principal $principal,
        private readonly array $namedArgs,
        private readonly ?PermissionEvaluator $permissions,
        private readonly bool $static,
    ) {
    }

    /**
     * @param array<string, mixed> $namedArgs method arguments by parameter name, plus "target"
     */
    public static function allows(
        Expression $expr,
        ?Principal $principal,
        array $namedArgs,
        ?PermissionEvaluator $permissions,
        string $where = ''
    ): bool {
        try {
            return (new self($principal, $namedArgs, $permissions, false))->truth($expr->root) === true;
        } catch (Throwable $e) {
            self::logWarning('PreAuthorize error at ' . $where . ': ' . $e::class);
            return false;
        }
    }

    /** Can the expression be true for an anonymous caller (argument values unknown)? */
    public static function anonymousPossible(Expression $expr): bool {
        try {
            return (new self(null, [], null, true))->truth($expr->root) !== false;
        } catch (Throwable) {
            return false;
        }
    }

    /** @return bool|null null = unknown (static mode only) */
    private function truth(Node $n): ?bool {
        switch ($n->kind) {
            case Node::OR:
                $l = $this->truth($n->children[0]);
                if ($l === true) {
                    return true;
                }
                $r = $this->truth($n->children[1]);
                return $r === true ? true : (($l === null || $r === null) ? null : false);
            case Node::AND:
                $l = $this->truth($n->children[0]);
                if ($l === false) {
                    return false;
                }
                $r = $this->truth($n->children[1]);
                return $r === false ? false : (($l === null || $r === null) ? null : true);
            case Node::NOT:
                $v = $this->truth($n->children[0]);
                return $v === null ? null : !$v;
            case Node::CMP:
                return $this->compare((string)$n->value, $this->value($n->children[0]), $this->value($n->children[1]));
            case Node::CALL:
                return $this->call($n);
            default:
                $v = $this->value($n);
                if ($v === self::UNKNOWN) {
                    return null;
                }
                if (!is_bool($v)) {
                    throw self::evalError('not a boolean');
                }
                return $v;
        }
    }

    private function value(Node $n): mixed {
        switch ($n->kind) {
            case Node::LITERAL:
                return $n->value;
            case Node::ARG:
                if ($this->static) {
                    return self::UNKNOWN;
                }
                return self::argument((string)$n->value, $this->namedArgs);
            case Node::PRINCIPAL:
                if ($this->principal === null) {
                    return self::ABSENT;
                }
                if ($n->claim) {
                    return $this->principal->getClaim((string)$n->value);
                }
                return $n->value === 'name' ? $this->principal->getName() : $this->principal->getTenant();
            default:
                $t = $this->truth($n);
                return $t === null ? self::UNKNOWN : $t;
        }
    }

    private static function argument(string $code, array $namedArgs): mixed {
        // The validated ComponentName code ("return $order->getOwnerId();"),
        // run by the native extension exactly like #[Lockable] names. The
        // lexer allows only "$root" and getter calls, so the one PHP warning
        // possible (an undefined root) is ruled out here; a getter on null is
        // an \Error the caller turns into a deny. No error handler: one is
        // process-wide and a getter that yields would leak it to other coroutines.
        if (preg_match('/^return \$(\w+)/', $code, $m) !== 1 || !array_key_exists($m[1], $namedArgs)) {
            throw self::evalError('argument reference names no parameter');
        }
        return winter_boot_exec_inline($code, $namedArgs);
    }

    private static function evalError(string $why): \Throwable {
        return new WinterUnexpectedValueException($why)->withWinterErrorCode(SecError::EXPRESSION_EVALUATION);
    }

    private function compare(string $op, mixed $l, mixed $r): ?bool {
        if ($l === self::ABSENT || $r === self::ABSENT) {
            return false;
        }
        if ($l === self::UNKNOWN || $r === self::UNKNOWN) {
            return null;
        }
        if ($op === 'in') {
            if (!is_array($r) || !self::isScalar($l)) {
                throw self::evalError('in needs a scalar and a list');
            }
            foreach ($r as $item) {
                if (!self::isScalar($item)) {
                    throw self::evalError('in needs a list of scalars');
                }
            }
            return in_array($l, $r, true);
        }
        if (!self::isScalar($l) || !self::isScalar($r)) {
            throw self::evalError('only scalars compare');
        }
        return $op === '==' ? $l === $r : $l !== $r;
    }

    private static function isScalar(mixed $v): bool {
        return $v === null || is_scalar($v);
    }

    private function call(Node $n): ?bool {
        $p = $this->principal;
        $lits = array_map(fn(Node $a) => $a->value, $n->children);
        switch ($n->value) {
            case 'permitAll':
                return true;
            case 'denyAll':
                return false;
            case 'isAuthenticated':
                return $p !== null;
            case 'isAnonymous':
                return $p === null;
            case 'hasRole':
            case 'hasAnyRole':
                return $p !== null && self::any($lits, fn($v) => $p->hasRole($v));
            case 'hasAllRoles':
                return $p !== null && self::every($lits, fn($v) => $p->hasRole($v));
            case 'hasScope':
            case 'hasAnyScope':
                return $p !== null && self::any($lits, fn($v) => $p->hasScope($v));
            case 'hasAuthority':
            case 'hasAnyAuthority':
                return $p !== null && self::any($lits, fn($v) => $p->hasAuthority($v));
            case 'hasPermission':
                if ($p === null) {
                    return false;
                }
                $target = $this->value($n->children[0]);
                if ($target === self::UNKNOWN) {
                    return null;
                }
                if ($this->permissions === null || $target === self::ABSENT) {
                    return false;
                }
                return $this->permissions->hasPermission($p, $target, (string)$n->children[1]->value) === true;
        }
        return false;
    }

    private static function any(array $values, callable $f): bool {
        foreach ($values as $v) {
            if ($f($v)) {
                return true;
            }
        }
        return false;
    }

    private static function every(array $values, callable $f): bool {
        foreach ($values as $v) {
            if (!$f($v)) {
                return false;
            }
        }
        return true;
    }
}
