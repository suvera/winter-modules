<?php
declare(strict_types=1);

namespace test\winterframework\security\fixtures\secapp;

use dev\winterframework\security\core\Principal;
use dev\winterframework\security\core\SecurityContextHolder;
use dev\winterframework\security\stereotype\DenyAll;
use dev\winterframework\security\stereotype\PermitAll;
use dev\winterframework\security\stereotype\PreAuthorize;
use dev\winterframework\security\stereotype\Secured;
use dev\winterframework\stereotype\Autowired;
use dev\winterframework\stereotype\mcp\McpTool;
use dev\winterframework\stereotype\RestController;
use dev\winterframework\stereotype\web\GetMapping;
use dev\winterframework\stereotype\web\PathVariable;
use dev\winterframework\stereotype\web\PostMapping;

#[RestController]
class OrderController {
    #[Autowired]
    private OrderService $orders;

    #[Autowired]
    private SecurityContextHolder $holder;

    #[GetMapping(path: '/orders/{id}')]
    #[Secured(roles: ['customer', 'support'])]
    public function get(#[PathVariable] int $id, Principal $principal): array {
        return ['id' => $id, 'user' => $principal->getName()];
    }

    /** One call per logged-in user per minute: the key is the user, from SecurityPrincipalKeySource. */
    #[GetMapping(path: '/orders/quota')]
    #[Secured(roles: ['customer'])]
    #[\dev\winterframework\resilience\stereotype\RateLimited(name: 'per-user', limit: 1, windowSeconds: 60,
        key: \dev\winterframework\resilience\ratelimit\KeySource::PRINCIPAL, store: 'local')]
    public function quota(Principal $principal): array {
        return ['user' => $principal->getName()];
    }

    #[GetMapping(path: '/public/stats')]
    #[PermitAll]
    public function stats(?Principal $principal): array {
        return ['user' => $principal?->getName()];
    }

    #[GetMapping(path: '/plain')]
    public function plain(): array {
        return ['holder' => $this->holder->getPrincipal()?->getName()];
    }

    #[GetMapping(path: '/admin/x')]
    #[McpTool(description: 'Admin area (rule-protected).', name: 'admin_rest')]
    #[PermitAll]
    public function admin(): array {
        return ['admin' => true];
    }

    #[GetMapping(path: '/reports')]
    #[Secured(roles: ['analyst'])]
    public function reports(): array {
        return ['reports' => true];
    }

    #[PostMapping(path: '/orders/{id}/cancel')]
    #[PreAuthorize("hasRole('admin') or (isAuthenticated() and #{id} == 7)")]
    public function cancel(#[PathVariable] int $id): array {
        return ['cancelled' => $id];
    }

    #[GetMapping(path: '/staffonly')]
    #[McpTool(description: 'Secured REST tool.', name: 'secured_rest')]
    #[Secured(roles: ['ops'])]
    public function staffOnly(Principal $principal): array {
        return ['ops' => $principal->getName()];
    }

    #[GetMapping(path: '/closed')]
    #[DenyAll]
    public function closed(): array {
        return ['closed' => true];
    }

    #[GetMapping(path: '/svc')]
    public function svc(): array {
        return ['svc' => $this->orders->secret()];
    }

    #[GetMapping(path: '/owned/{owner}')]
    public function owned(#[PathVariable] string $owner): array {
        return ['owned' => $this->orders->ownedBy($owner)];
    }
}
