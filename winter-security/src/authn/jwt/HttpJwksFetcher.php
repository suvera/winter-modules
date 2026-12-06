<?php
declare(strict_types=1);

namespace dev\winterframework\security\authn\jwt;

use dev\winterframework\web\client\DefaultRestClientTransport;
use dev\winterframework\web\client\StreamingRestClientTransport;
use dev\winterframework\web\client\StreamRequest;
use Throwable;

/**
 * Fetches over the framework transport: the coroutine socket inside a Swoole
 * coroutine (never blocks the worker, whatever hook_flags is), PHP streams
 * elsewhere. Redirects are not followed; the body is cut off at $maxBytes
 * and the whole exchange at $timeoutSeconds.
 */
final class HttpJwksFetcher implements JwksFetcher {

    public function __construct(
        private readonly StreamingRestClientTransport $transport = new DefaultRestClientTransport(),
    ) {
    }

    public function fetchJson(string $url, int $maxBytes, float $timeoutSeconds): array {
        $status = 0;
        $contentType = '';
        $body = '';
        $tooBig = false;
        $deadline = microtime(true) + $timeoutSeconds;
        try {
            $this->transport->stream(
                new StreamRequest('GET', $url, ['Accept' => 'application/json'], null, $timeoutSeconds, $timeoutSeconds),
                function (int $s, array $headers) use (&$status, &$contentType): void {
                    $status = $s;
                    foreach ($headers as $name => $values) {
                        if (strcasecmp((string)$name, 'content-type') === 0) {
                            $contentType = strtolower((string)(is_array($values) ? ($values[0] ?? '') : $values));
                        }
                    }
                },
                function (string $chunk) use (&$body, &$tooBig, $maxBytes, $deadline, &$status): bool {
                    if ($status !== 200) {
                        return false;
                    }
                    $body .= $chunk;
                    if (strlen($body) > $maxBytes) {
                        $tooBig = true;
                        return false;
                    }
                    return microtime(true) < $deadline;
                }
            );
        } catch (Throwable $e) {
            throw new JwksFetchException('transport', $e::class);
        }
        if ($status !== 200) {
            throw new JwksFetchException((string)$status);
        }
        if ($tooBig) {
            throw new JwksFetchException('invalid', 'response larger than ' . $maxBytes . ' bytes');
        }
        if (microtime(true) >= $deadline) {
            throw new JwksFetchException('transport', 'timeout');
        }
        if ($contentType !== '' && !str_contains($contentType, 'json')) {
            throw new JwksFetchException('invalid', 'not a JSON response');
        }
        try {
            $data = json_decode($body, true, 16, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            throw new JwksFetchException('invalid', 'unparseable JSON');
        }
        if (!is_array($data) || array_is_list($data)) {
            throw new JwksFetchException('invalid', 'not a JSON object');
        }
        return $data;
    }
}
