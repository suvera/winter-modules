<?php
declare(strict_types=1);

namespace dev\winterframework\security\stereotype;

use Attribute;
use dev\winterframework\security\authz\expr\Expression;
use dev\winterframework\security\authz\expr\ExpressionSyntaxException;
use dev\winterframework\security\authz\expr\Parser;
use dev\winterframework\security\core\exception\SecError;
use dev\winterframework\exception\builtin\WinterTypeError;
use dev\winterframework\stereotype\aop\OrderedAopStereoType;
use dev\winterframework\stereotype\aop\RequiresBeanStereoType;
use dev\winterframework\stereotype\RequiresModuleStereoType;
use dev\winterframework\stereotype\StereoTyped;
use ReflectionClass;
use ReflectionMethod;

/**
 * An authorization expression (section 5.5 grammar), parsed once at boot.
 * Expressions come only from attribute constants, never from config or input.
 */
#[StereoTyped]
#[Attribute(Attribute::TARGET_METHOD | Attribute::TARGET_CLASS)]
final class PreAuthorize implements OrderedAopStereoType, RequiresBeanStereoType, RequiresModuleStereoType {
    use SecurityAttribute;

    public const RESERVED_NAMES = ['principal', 'target'];

    /** Parsed expressions by source; bounded by the expressions in the code. */
    private static array $parsed = [];

    private ?Expression $expression = null;

    public function __construct(public string $value) {
    }

    public function expression(string $where = ''): Expression {
        if ($this->expression !== null) {
            return $this->expression;
        }
        if (!isset(self::$parsed[$this->value])) {
            try {
                self::$parsed[$this->value] = Parser::parse($this->value);
            } catch (ExpressionSyntaxException $e) {
                throw new ExpressionSyntaxException('#[PreAuthorize] at ' . ($where ?: 'unknown') . ': '
                    . $e->getMessage(), 0, $e);
            }
        }
        return $this->expression = self::$parsed[$this->value];
    }

    protected function initClass(ReflectionClass $cls): void {
        $expr = $this->expression($cls->getName());
        if (!$expr->isArgumentFree()) {
            // A class-level expression is checked at the route stage, where no
            // method arguments exist yet.
            throw new WinterTypeError('#[PreAuthorize] on class ' . $cls->getName()
                . ' cannot reference arguments; put it on the methods')
                ->withWinterErrorCode(SecError::ATTRIBUTE_PLACEMENT);
        }
    }

    protected function initMethod(ReflectionMethod $m, string $where): void {
        $expr = $this->expression($where);
        $params = [];
        foreach ($m->getParameters() as $p) {
            if (in_array($p->getName(), self::RESERVED_NAMES, true)) {
                throw new ExpressionSyntaxException('#[PreAuthorize] at ' . $where . ': parameter $' . $p->getName()
                    . ' uses a reserved name (principal, target)');
            }
            $params[] = $p->getName();
        }
        foreach ($expr->argRoots as $root) {
            if ($root !== 'target' && !in_array($root, $params, true)) {
                throw new ExpressionSyntaxException('#[PreAuthorize] at ' . $where . ': #{' . $root
                    . '...} is not a parameter of the method');
            }
        }
    }
}
