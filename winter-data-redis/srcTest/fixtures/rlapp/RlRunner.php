<?php
declare(strict_types=1);

namespace test\winterframework\data\redis\fixtures\rlapp;

use dev\winterframework\core\app\WinterWebApplication;
use dev\winterframework\io\stream\BufferedHttpOutputStream;
use dev\winterframework\web\http\HttpHeaders;
use dev\winterframework\web\http\HttpRequest;
use dev\winterframework\web\http\InternalHttpRequest;
use dev\winterframework\web\http\ResponseEntity;

/** Boots like WinterWebApplication, then dispatches $count GET /rl requests in-process. */
class RlRunner extends WinterWebApplication {
    public static int $count = 0;
    public static array $results = [];

    protected function serveRequest(): void {
        $outer = new class extends HttpRequest {
            /** @noinspection PhpMissingParentConstructorInspection */
            public function __construct() {
                $this->headers = new HttpHeaders();
                $this->method = 'GET';
                $this->uri = '/';
                $this->body = '';
                $this->queryParams = [];
                $this->postParams = [];
                $this->cookies = [];
                $this->files = [];
            }

            public function exitsAfterResponse(): bool {
                return false;
            }
        };
        for ($i = 0; $i < self::$count; $i++) {
            $req = new InternalHttpRequest($outer, 'GET', '/rl', [], [], '', '', new HttpHeaders());
            $res = new ResponseEntity();
            $res->setOutputStream(new BufferedHttpOutputStream());
            $this->webContext->getDispatcher()->dispatch($req, $res);
            self::$results[] = [
                'status' => $res->getStatus()->getValue(),
                'policy' => $res->getHeaders()->getFirst('RateLimit-Policy'),
            ];
        }
    }
}
