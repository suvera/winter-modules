<?php
declare(strict_types=1);

namespace test\winterframework\security\fixtures\secapp;

/** Per-request trace written by the fixture interceptor and controllers. */
final class Trace {
    public static array $log = [];
}
