<?php
declare(strict_types=1);

namespace dev\winterframework\security\authz;

/** What a rule, the default or an attribute asks of the caller. */
enum Access: string {
    case PERMIT_ALL = 'permitAll';
    case DENY_ALL = 'denyAll';
    case AUTHENTICATED = 'authenticated';
    /** Roles/scopes/authorities: see Requirement. */
    case REQUIRE = 'require';
}
