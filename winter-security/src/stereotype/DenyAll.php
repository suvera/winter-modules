<?php
declare(strict_types=1);

namespace dev\winterframework\security\stereotype;

use Attribute;
use dev\winterframework\stereotype\aop\OrderedAopStereoType;
use dev\winterframework\stereotype\aop\RequiresBeanStereoType;
use dev\winterframework\stereotype\RequiresModuleStereoType;
use dev\winterframework\stereotype\StereoTyped;

/** Nobody may call: 401 for anonymous callers, 403 otherwise. */
#[StereoTyped]
#[Attribute(Attribute::TARGET_METHOD | Attribute::TARGET_CLASS)]
final class DenyAll implements OrderedAopStereoType, RequiresBeanStereoType, RequiresModuleStereoType {
    use SecurityAttribute;
}
