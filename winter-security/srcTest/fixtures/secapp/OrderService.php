<?php
declare(strict_types=1);

namespace test\winterframework\security\fixtures\secapp;

use dev\winterframework\security\stereotype\PreAuthorize;
use dev\winterframework\security\stereotype\Secured;
use dev\winterframework\stereotype\Service;

#[Service]
class OrderService {
    #[Secured(roles: ['ops'])]
    public function secret(): string {
        return 'ops-only';
    }

    #[PreAuthorize("hasRole('admin') or #{owner} == principal.name")]
    public function ownedBy(string $owner): string {
        return 'owned:' . $owner;
    }
}
