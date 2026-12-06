<?php
declare(strict_types=1);

namespace test\winterframework\security;

use dev\winterframework\reflection\ClassResourceScanner;
use dev\winterframework\security\stereotype\DenyAll;
use dev\winterframework\security\stereotype\PermitAll;
use dev\winterframework\security\stereotype\PreAuthorize;
use dev\winterframework\security\stereotype\Secured;
use dev\winterframework\stereotype\RestController;
use dev\winterframework\stereotype\Service;
use dev\winterframework\stereotype\web\WebSocketController;
use dev\winterframework\stereotype\web\GetMapping;
use dev\winterframework\stereotype\web\PathVariable;
use dev\winterframework\type\StringSet;
use dev\winterframework\web\http\HttpRequest;
use dev\winterframework\web\websocket\WebSocketHandler;
use dev\winterframework\web\websocket\WebSocketMessage;
use dev\winterframework\web\websocket\WebSocketSession;
use PHPUnit\Framework\TestCase;

/** Placement checks run where boot runs them: the scanner instantiates each attribute and calls init(). */
class PlacementTest extends TestCase {

    private static function scan(string $class): void {
        $attrs = StringSet::ofArray([Secured::class, PreAuthorize::class, PermitAll::class, DenyAll::class,
            RestController::class, Service::class, WebSocketController::class, GetMapping::class, PathVariable::class]);
        ClassResourceScanner::getDefaultScanner()->scanClass($class, $attrs);
    }

    private function refused(string $class, string $needle): void {
        try {
            self::scan($class);
            $this->fail($class . ' accepted');
        } catch (\TypeError|\LogicException|\UnexpectedValueException $e) {
            $this->assertSame('WINTER-SEC-0012', $e->getWinterErrorCode()->value, $e->getMessage());
            $this->assertStringContainsString($needle, $e->getMessage());
        }
    }

    public function testClassLevelSecuredOnServiceFailsBoot(): void {
        $this->refused(PlacedOnServiceClass::class, 'only supported on controllers');
    }

    public function testSecuredOnWebSocketControllerFailsBoot(): void {
        $this->refused(PlacedOnWebSocket::class, 'WebSocket handlers have no route');
    }

    public function testPermitAllCombinedRefused(): void {
        $this->refused(PlacedCombined::class, 'cannot be combined');
    }

    public function testSecuredOnPrivateMethodFailsBoot(): void {
        $this->refused(PlacedPrivate::class, 'Private');
    }

    public function testSecuredOnStaticMethodFailsBoot(): void {
        $this->refused(PlacedStatic::class, 'Static');
    }

    public function testSecuredOnFinalMethodFailsBoot(): void {
        $this->refused(PlacedFinal::class, 'Final');
    }

    public function testSecuredOnUnmappedControllerMethodFailsBoot(): void {
        // The core guard (RequiresBeanStereoType): AOP never runs on an unmapped controller method.
        try {
            self::scan(PlacedUnmapped::class);
            $this->fail('accepted');
        } catch (\Throwable $e) {
            $this->assertSame('WINTER-ATTR-0091', $e->getWinterErrorCode()->value, $e->getMessage());
            $this->assertStringContainsString('PlacedUnmapped::helper()', $e->getMessage());
        }
    }

    public function testClassLevelPreAuthorizeWithArgumentsRefused(): void {
        $this->refused(PlacedClassExprArgs::class, 'cannot reference arguments');
    }

    public function testPreAuthorizeUnknownParameterRefused(): void {
        try {
            self::scan(PlacedUnknownParam::class);
            $this->fail('accepted');
        } catch (\Throwable $e) {
            $this->assertSame('WINTER-SEC-0010', $e->getWinterErrorCode()->value, $e->getMessage());
            $this->assertStringContainsString('PlacedUnknownParam::run', $e->getMessage());
        }
    }

    public function testClassLevelSecuredOnControllerAccepted(): void {
        self::scan(PlacedValid::class);
        $this->addToAssertionCount(1);
    }
}

#[Service]
#[Secured(roles: ['x'])]
class PlacedOnServiceClass {
    public function run(): void {
    }
}

#[WebSocketController(path: '/ws/p')]
class PlacedOnWebSocket implements WebSocketHandler {
    public function onOpen(WebSocketSession $session, HttpRequest $handshake): void {
    }

    #[Secured(roles: ['x'])]
    public function onMessage(WebSocketSession $session, WebSocketMessage $message): void {
    }

    public function onClose(WebSocketSession $session, int $code, string $reason): void {
    }
}

#[Service]
class PlacedCombined {
    #[PermitAll]
    #[Secured(roles: ['x'])]
    public function run(): void {
    }
}

#[Service]
class PlacedPrivate {
    #[Secured(roles: ['x'])]
    private function run(): void {
    }
}

#[Service]
class PlacedStatic {
    #[Secured(roles: ['x'])]
    public static function run(): void {
    }
}

#[Service]
class PlacedFinal {
    #[Secured(roles: ['x'])]
    final public function run(): void {
    }
}

#[RestController]
class PlacedUnmapped {
    #[Secured(roles: ['x'])]
    public function helper(): void {
    }
}

#[RestController]
#[PreAuthorize("#{id} == principal.name")]
class PlacedClassExprArgs {
    public function run(string $id): void {
    }
}

#[Service]
class PlacedUnknownParam {
    #[PreAuthorize("#{order.getOwnerId()} == principal.name")]
    public function run(string $id): void {
    }
}

#[RestController]
#[Secured(roles: ['staff'])]
class PlacedValid {
    #[GetMapping(path: '/p/open')]
    #[PermitAll]
    public function open(): void {
    }

    #[GetMapping(path: '/p/{id}')]
    #[PreAuthorize("hasRole('a') or #{id} == principal.name")]
    public function run(#[PathVariable] string $id): void {
    }
}
