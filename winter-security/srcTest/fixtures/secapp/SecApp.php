<?php
declare(strict_types=1);

namespace test\winterframework\security\fixtures\secapp;

use dev\winterframework\stereotype\WinterBootApplication;

/**
 * Fixture app for SecurityBootTest; booted by srcTest/boot-secapp.php in a
 * subprocess. The module namespace (dev\winterframework\security) is not in
 * scanNamespaces: SecurityModule adds it.
 */
#[WinterBootApplication(
    configDirectory: [__DIR__],
    scanNamespaces: [['test\\winterframework\\security\\fixtures\\secapp', __DIR__]]
)]
class SecApp {
}
