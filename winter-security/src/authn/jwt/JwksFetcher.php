<?php
declare(strict_types=1);

namespace dev\winterframework\security\authn\jwt;

/** Fetches a JSON document (JWKS or OIDC discovery). Throws JwksFetchException on any failure. */
interface JwksFetcher {
    /** @return array the decoded JSON object */
    public function fetchJson(string $url, int $maxBytes, float $timeoutSeconds): array;
}
