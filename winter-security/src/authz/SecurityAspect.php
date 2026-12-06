<?php
declare(strict_types=1);

namespace dev\winterframework\security\authz;

use dev\winterframework\core\aop\AopExecutionContext;
use dev\winterframework\core\context\ApplicationContext;
use dev\winterframework\security\authz\expr\Evaluator;
use dev\winterframework\security\core\exception\AccessDeniedException;
use dev\winterframework\security\core\exception\AuthenticationRequiredException;
use dev\winterframework\security\core\exception\SecError;
use dev\winterframework\security\core\Principal;
use dev\winterframework\security\core\SecurityContextHolder;
use dev\winterframework\security\stereotype\DenyAll;
use dev\winterframework\security\stereotype\PermitAll;
use dev\winterframework\security\stereotype\PreAuthorize;
use dev\winterframework\security\stereotype\Secured;
use dev\winterframework\stereotype\aop\AopContext;
use dev\winterframework\stereotype\aop\WinterAspect;
use dev\winterframework\util\log\Wlf4p;
use Throwable;

/**
 * Method-level enforcement of the security attributes, ordered before every
 * other aspect. Services rely on it; on controllers it re-checks what the
 * route stage already decided and evaluates #[PreAuthorize] with the bound
 * arguments. Holds no per-call state.
 */
final class SecurityAspect implements WinterAspect {
    use Wlf4p;

    public function begin(AopContext $ctx, AopExecutionContext $exCtx): void {
        $stereo = $ctx->getStereoType();
        if ($stereo instanceof PermitAll) {
            return;
        }
        $appCtx = $ctx->getApplicationContext();
        $context = self::holder($appCtx)->getContext();
        $principal = $context->principal;

        if ($stereo instanceof DenyAll) {
            throw self::deny($principal);
        }
        if ($stereo instanceof Secured) {
            $d = AccessDecider::check($context, [[$stereo->requirement(), 'attribute']]);
            if (!$d->isPermit()) {
                throw self::fromDecision($d);
            }
            return;
        }
        if ($stereo instanceof PreAuthorize) {
            $m = $ctx->getMethod();
            $where = $m->getDeclaringClass()->getName() . '::' . $m->getName();
            $args = ['target' => $exCtx->getObject()];
            $values = $exCtx->getArguments();
            foreach ($m->getParameters() as $p) {
                $args[$p->getName()] = $values[$p->getPosition()] ?? null;
            }
            if (!Evaluator::allows($stereo->expression($where), $principal, $args, self::permissions($appCtx), $where)) {
                throw self::deny($principal);
            }
        }
    }

    public static function holder(ApplicationContext $appCtx): SecurityContextHolder {
        if ($appCtx->hasBeanByClass(SecurityContextHolder::class)) {
            return $appCtx->beanByClass(SecurityContextHolder::class);
        }
        return SecurityContextHolder::of($appCtx);
    }

    public static function permissions(ApplicationContext $appCtx): ?PermissionEvaluator {
        try {
            if ($appCtx->hasBeanByClass(PermissionEvaluator::class)) {
                $b = $appCtx->beanByClass(PermissionEvaluator::class);
                return $b instanceof PermissionEvaluator ? $b : null;
            }
        } catch (Throwable $e) {
            self::logWarning('PermissionEvaluator lookup failed: ' . $e::class);
        }
        return null;
    }

    public static function deny(?Principal $principal): Throwable {
        return $principal === null ? new AuthenticationRequiredException() : new AccessDeniedException();
    }

    public static function fromDecision(Decision $d): Throwable {
        return match ($d->outcome) {
            Decision::UNAUTHENTICATED => new AuthenticationRequiredException(),
            Decision::INSUFFICIENT_SCOPE => new AccessDeniedException()
                ->withWinterErrorCode(SecError::INSUFFICIENT_SCOPE),
            default => new AccessDeniedException(),
        };
    }

    public function beginFailed(AopContext $ctx, AopExecutionContext $exCtx, Throwable $ex): void {
    }

    public function commit(AopContext $ctx, AopExecutionContext $exCtx, mixed $result): void {
    }

    public function commitFailed(AopContext $ctx, AopExecutionContext $exCtx, mixed $result, Throwable $ex): void {
    }

    public function failed(AopContext $ctx, AopExecutionContext $exCtx, Throwable $ex): void {
    }
}
