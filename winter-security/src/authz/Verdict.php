<?php
declare(strict_types=1);

namespace dev\winterframework\security\authz;

/** The attribute layer of a route or method, classified at boot (section 6.2). */
enum Verdict {
    case DENY;
    case ANONYMOUS_OK;
    case AUTHENTICATED;
    case REQUIRE;
    case ABSTAIN;
}
