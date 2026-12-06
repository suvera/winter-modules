<?php
declare(strict_types=1);

namespace dev\winterframework\security\authz;

use dev\winterframework\security\core\Principal;

/** ABAC hook for hasPermission(target, 'perm'); the single bean of this type is used. */
interface PermissionEvaluator {
    public function hasPermission(Principal $principal, mixed $target, string $permission): bool;
}
