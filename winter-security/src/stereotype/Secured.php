<?php
declare(strict_types=1);

namespace dev\winterframework\security\stereotype;

use Attribute;
use dev\winterframework\security\authz\Requirement;
use dev\winterframework\stereotype\aop\OrderedAopStereoType;
use dev\winterframework\stereotype\aop\RequiresBeanStereoType;
use dev\winterframework\stereotype\RequiresModuleStereoType;
use dev\winterframework\stereotype\StereoTyped;

/**
 * Requires an authenticated caller with any listed role, scope or
 * authority (every one with all: true). No arguments = authenticated.
 */
#[StereoTyped]
#[Attribute(Attribute::TARGET_METHOD | Attribute::TARGET_CLASS)]
final class Secured implements OrderedAopStereoType, RequiresBeanStereoType, RequiresModuleStereoType {
    use SecurityAttribute;

    /**
     * @param list<string> $roles any-of
     * @param list<string> $scopes any-of
     * @param list<string> $authorities any-of
     */
    public function __construct(
        public array $roles = [],
        public array $scopes = [],
        public array $authorities = [],
        public bool $all = false,
    ) {
    }

    public function requirement(): Requirement {
        return Requirement::lists($this->roles, $this->scopes, $this->authorities, $this->all);
    }
}
