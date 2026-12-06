<?php
declare(strict_types=1);

namespace test\winterframework\data\redis\fixtures\rlapp;

use dev\winterframework\stereotype\WinterBootApplication;

/** Fixture app for RedisRateLimitBootTest; booted by srcTest/boot-rlapp.php in a subprocess. */
#[WinterBootApplication(
    configDirectory: [__DIR__],
    scanNamespaces: [['test\\winterframework\\data\\redis\\fixtures\\rlapp', __DIR__]]
)]
class RlApp {
}
