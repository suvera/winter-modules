<?php
declare(strict_types=1);

namespace dev\winterframework\security\stereotype;

use dev\winterframework\exception\builtin\WinterTypeError;
use dev\winterframework\reflection\ref\RefKlass;
use dev\winterframework\reflection\ref\RefMethod;
use dev\winterframework\reflection\support\StereoTypeValidations;
use dev\winterframework\security\authz\SecurityAspect;
use dev\winterframework\security\core\exception\SecError;
use dev\winterframework\security\SecurityModule;
use dev\winterframework\stereotype\aop\WinterAspect;
use dev\winterframework\stereotype\RestController;
use dev\winterframework\stereotype\web\WebSocketController;
use ReflectionClass;
use ReflectionMethod;

/**
 * Shared behaviour of #[Secured], #[PreAuthorize], #[PermitAll] and
 * #[DenyAll]: ordered first among aspects, refused where it could not be
 * enforced (section 5.5), and only valid with SecurityModule enabled.
 */
trait SecurityAttribute {
    use StereoTypeValidations;

    /** Every security attribute class; one element may carry PermitAll/DenyAll alone. */
    public const SECURITY_ATTRIBUTES = [Secured::class, PreAuthorize::class, PermitAll::class, DenyAll::class];

    private static ?SecurityAspect $sharedAspect = null;

    public function isPerInstance(): bool {
        return false;
    }

    public function getOrder(): int {
        return SecurityOrder::AUTHORIZATION;
    }

    public function getAspect(): WinterAspect {
        return self::$sharedAspect ??= new SecurityAspect();
    }

    public static function requiredModule(): string {
        return SecurityModule::class;
    }

    public function init(object $ref): void {
        $name = self::shortName();
        if ($ref instanceof RefKlass) {
            $cls = $ref->getDelegate();
            if (!self::hasAttribute($cls->getAttributes(), RestController::class)) {
                self::placement('#[' . $name . '] on class ' . $cls->getName()
                    . ': class-level security attributes are only supported on controllers; annotate the methods');
            }
            self::checkCombination($cls->getAttributes(), $cls->getName());
            $this->initClass($cls);
            return;
        }
        if (!$ref instanceof RefMethod) {
            self::placement('#[' . $name . '] is only allowed on methods and controller classes');
        }
        /** @var ReflectionMethod $m */
        $m = $ref->getDelegate();
        $where = $m->getDeclaringClass()->getName() . '::' . $m->getName() . '()';
        if (self::hasAttribute($m->getDeclaringClass()->getAttributes(), WebSocketController::class)) {
            self::placement('#[' . $name . '] on ' . $where . ': WebSocket handlers have no route;'
                . ' protect the handshake with a path rule and secure the service methods the handler calls');
        }
        try {
            $this->validateAopMethod($ref, $name);
        } catch (\TypeError $e) {
            throw new WinterTypeError($e->getMessage(), 0, $e)->withWinterErrorCode(SecError::ATTRIBUTE_PLACEMENT);
        }
        self::checkCombination($m->getAttributes(), $where);
        $this->initMethod($m, $where);
    }

    protected function initClass(ReflectionClass $cls): void {
    }

    protected function initMethod(ReflectionMethod $m, string $where): void {
    }

    private static function shortName(): string {
        $parts = explode('\\', static::class);
        return end($parts);
    }

    /** @param \ReflectionAttribute[] $attrs */
    private static function hasAttribute(array $attrs, string $class): bool {
        foreach ($attrs as $a) {
            if (is_a($a->getName(), $class, true)) {
                return true;
            }
        }
        return false;
    }

    /** @param \ReflectionAttribute[] $attrs */
    private static function checkCombination(array $attrs, string $where): void {
        $found = [];
        foreach ($attrs as $a) {
            if (in_array($a->getName(), self::SECURITY_ATTRIBUTES, true)) {
                $found[] = $a->getName();
            }
        }
        if (count($found) > 1 && (in_array(PermitAll::class, $found, true) || in_array(DenyAll::class, $found, true))) {
            self::placement('#[PermitAll] and #[DenyAll] cannot be combined with another security attribute on '
                . $where);
        }
    }

    private static function placement(string $message): never {
        throw new WinterTypeError($message)->withWinterErrorCode(SecError::ATTRIBUTE_PLACEMENT);
    }
}
