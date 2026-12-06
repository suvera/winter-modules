<?php
declare(strict_types=1);

namespace test\winterframework\security\support;

use dev\winterframework\web\http\HttpHeaders;
use dev\winterframework\web\http\HttpRequest;

final class TestRequest extends HttpRequest {
    /** @param array<string, string|list<string>> $headers */
    public function __construct(string $method = 'GET', string $uri = '/', array $headers = [], array $query = []) {
        $this->method = strtoupper($method);
        $this->uri = $uri;
        $this->queryParams = $query;
        $this->postParams = [];
        $this->cookies = [];
        $this->files = [];
        $this->body = '';
        $this->headers = new HttpHeaders();
        foreach ($headers as $name => $values) {
            foreach ((array)$values as $v) {
                $this->headers->add($name, $v);
            }
        }
    }
}
