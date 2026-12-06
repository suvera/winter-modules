<?php
declare(strict_types=1);

namespace test\winterframework\security\fixtures\secapp;

use dev\winterframework\security\core\Principal;
use dev\winterframework\security\stereotype\Secured;
use dev\winterframework\stereotype\mcp\McpTool;
use dev\winterframework\stereotype\Service;

#[Service]
class SecTools {
    #[McpTool(description: 'Who is calling.', name: 'whoami')]
    public function whoami(Principal $principal): string {
        return $principal->getName();
    }

    #[McpTool(description: 'Admins only.', name: 'admin_tool')]
    #[Secured(roles: ['admin'])]
    public function adminTool(): string {
        return 'admin';
    }
}
