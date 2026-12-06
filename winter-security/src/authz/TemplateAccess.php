<?php
declare(strict_types=1);

namespace dev\winterframework\security\authz;

/** The rule layer evaluated on a route template (section 5.14), for documentation. */
enum TemplateAccess {
    case PERMIT_ALL_BY_RULE;
    case SECURED_BY_RULE;
    case PERMIT_ALL_BY_DEFAULT;
    case SECURED_BY_DEFAULT;
    case UNDECIDABLE;
}
