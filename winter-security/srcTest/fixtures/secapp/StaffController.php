<?php
declare(strict_types=1);

namespace test\winterframework\security\fixtures\secapp;

use dev\winterframework\security\stereotype\PermitAll;
use dev\winterframework\security\stereotype\Secured;
use dev\winterframework\stereotype\RestController;
use dev\winterframework\stereotype\web\GetMapping;

#[RestController]
#[Secured(roles: ['staff'])]
class StaffController {
    #[GetMapping(path: '/staff/a')]
    public function a(): array {
        return ['staff' => 'a'];
    }

    #[GetMapping(path: '/staff/open')]
    #[PermitAll]
    public function open(): array {
        return ['staff' => 'open'];
    }
}
