<?php
declare(strict_types=1);

namespace test\winterframework\security;

use dev\winterframework\exception\code\ErrorCodes;
use dev\winterframework\security\authz\expr\ExpressionSyntaxException;
use dev\winterframework\security\core\exception\AccessDeniedException;
use dev\winterframework\security\core\exception\AuthenticationRequiredException;
use dev\winterframework\security\core\exception\InvalidCredentialsException;
use dev\winterframework\security\core\exception\SecError;
use dev\winterframework\security\core\exception\SecurityUnavailableException;
use dev\winterframework\test\error\ErrorCodeAssert;
use PHPUnit\Framework\TestCase;

class SecErrorCodeTest extends TestCase {

    public function testCatalogAndThrowSites(): void {
        ErrorCodeAssert::assertCatalog([SecError::class], ['SEC']);
        $baseline = tempnam(sys_get_temp_dir(), 'secbl');
        file_put_contents($baseline, "# empty\n");
        try {
            $this->assertSame([], ErrorCodeAssert::scanThrowSites(dirname(__DIR__) . '/src', [], $baseline, []));
        } finally {
            unlink($baseline);
        }
    }

    public function testEveryExceptionHasSpecificCode(): void {
        $this->assertSame(SecError::AUTHENTICATION_REQUIRED, ErrorCodes::of(new AuthenticationRequiredException()));
        $this->assertSame(SecError::INVALID_CREDENTIALS, ErrorCodes::of(new InvalidCredentialsException()));
        $this->assertSame(SecError::ACCESS_DENIED, ErrorCodes::of(new AccessDeniedException()));
        $this->assertSame(SecError::UNAVAILABLE, ErrorCodes::of(new SecurityUnavailableException()));
        $this->assertSame(SecError::EXPRESSION_SYNTAX, ErrorCodes::of(new ExpressionSyntaxException('x')));
        $this->assertSame(401, (new InvalidCredentialsException())->getCode());
        $this->assertSame(403, (new AccessDeniedException())->getCode());
        $this->assertSame(503, (new SecurityUnavailableException())->getCode());
    }

    public function testOnlyUnavailableIsClientVisible(): void {
        $visible = array_values(array_filter(SecError::cases(), fn(SecError $c) => $c->isClientVisible()));
        $this->assertSame([SecError::UNAVAILABLE], $visible);
    }

    public function testCodesAreNeverRenumbered(): void {
        $this->assertSame('WINTER-SEC-0007', SecError::MCP_TOOL_DENIED->value);
        $this->assertSame('WINTER-SEC-0013', SecError::THROTTLE_UNAVAILABLE->value);
        $this->assertSame(16, count(SecError::cases()));
    }
}
