<?php
declare(strict_types=1);

namespace dev\winterframework\security\stereotype;

/** Aspect order of the security attributes (README P1a): before every other aspect. */
final class SecurityOrder {
    public const AUTHORIZATION = -1000;
}
