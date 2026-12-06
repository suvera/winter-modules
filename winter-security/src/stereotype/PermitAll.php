<?php
declare(strict_types=1);

namespace dev\winterframework\security\stereotype;

use Attribute;
use dev\winterframework\stereotype\aop\OrderedAopStereoType;
use dev\winterframework\stereotype\aop\RequiresBeanStereoType;
use dev\winterframework\stereotype\RequiresModuleStereoType;
use dev\winterframework\stereotype\StereoTyped;

/** Anyone may call, anonymous included; overrides only defaultAccess, never a matching rule. */
#[StereoTyped]
#[Attribute(Attribute::TARGET_METHOD | Attribute::TARGET_CLASS)]
final class PermitAll implements OrderedAopStereoType, RequiresBeanStereoType, RequiresModuleStereoType {
    use SecurityAttribute;
}
