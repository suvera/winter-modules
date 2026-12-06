<?php
declare(strict_types=1);

namespace test\winterframework\data\redis\fixtures\rlapp;

use dev\winterframework\resilience\ratelimit\KeySource;
use dev\winterframework\resilience\stereotype\RateLimited;
use dev\winterframework\stereotype\RestController;
use dev\winterframework\stereotype\web\GetMapping;

#[RestController]
class RlController {
    #[GetMapping(path: '/rl')]
    #[RateLimited(name: 'boot-rl', limit: 2, windowSeconds: 60, key: KeySource::GLOBAL)]
    public function rl(): array {
        return ['ok' => true];
    }
}
