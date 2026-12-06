<?php
declare(strict_types=1);

namespace test\winterframework\security\fixtures\secapp;

use dev\winterframework\core\app\WinterWebApplication;
use dev\winterframework\io\stream\BufferedHttpOutputStream;
use dev\winterframework\web\http\HttpHeaders;
use dev\winterframework\web\http\HttpRequest;
use dev\winterframework\web\http\InternalHttpRequest;
use dev\winterframework\web\http\ResponseEntity;

/** Boots like WinterWebApplication (init → configurer → begin), then dispatches test requests in-process. */
class SecRunner extends WinterWebApplication {
    /** @var list<array{0: string, 1: string, 2: array, 3: string}> method, uri, headers, body */
    public static array $requests = [];
    public static array $results = [];
    /** Boot facts for SecurityModuleScanTest. */
    public static array $probe = [];

    protected function beginModules(): void {
        if (getenv('SECAPP_NO_BEGIN') !== '1') {
            parent::beginModules();
        }
    }

    protected function serveRequest(): void {
        $workerStart = [];
        foreach ($this->resources->getClassesByAttribute(\dev\winterframework\stereotype\OnWorkerStart::class) as $r) {
            $workerStart[] = $r->getClass()->getName();
        }
        $catalog = $this->applicationContext->beanByClass(\dev\winterframework\exception\code\ErrorCodeCatalog::class);
        self::$probe = [
            'workerStart' => $workerStart,
            'mcpInterceptor' => $this->applicationContext->hasBeanByClass(
                \dev\winterframework\security\mcp\SecuredMcpToolInterceptor::class),
            'secCatalog' => $catalog->has('WINTER-SEC-0005'),
        ];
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
        foreach (self::$requests as [$method, $uri, $headers, $body]) {
            Trace::$log = [];
            $h = new HttpHeaders();
            foreach ($headers as $k => $v) {
                foreach ((array)$v as $one) {
                    $h->add($k, $one);
                }
            }
            $query = [];
            $path = $uri;
            if (str_contains($uri, '?')) {
                [$path, $qs] = explode('?', $uri, 2);
                parse_str($qs, $query);
            }
            $req = new InternalHttpRequest($outer, $method, $path, $query, [], $body,
                $body === '' ? '' : 'application/json', $h);
            $res = new ResponseEntity();
            $res->setOutputStream(new BufferedHttpOutputStream());
            $this->webContext->getDispatcher()->dispatch($req, $res);
            self::$results[] = [
                'status' => $res->getStatus()->getValue(),
                'body' => json_decode($res->getOutputStream()->getContents(), true),
                'www' => $res->getHeaders()->getFirst('WWW-Authenticate'),
                'retry' => $res->getHeaders()->getFirst('Retry-After'),
                'trace' => Trace::$log,
            ];
        }
    }
}
