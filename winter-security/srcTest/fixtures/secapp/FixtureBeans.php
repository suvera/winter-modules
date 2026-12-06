<?php
declare(strict_types=1);

namespace test\winterframework\security\fixtures\secapp;

use dev\winterframework\security\authn\jwt\JwksFetcher;
use dev\winterframework\security\authn\jwt\JwksFetchException;
use dev\winterframework\stereotype\Bean;
use dev\winterframework\stereotype\Configuration;

#[Configuration]
class FixtureBeans {
    /** Serves the JWKS the test wrote next to application.yml; no network. */
    #[Bean]
    public function jwksFetcher(): JwksFetcher {
        return new class implements JwksFetcher {
            public function fetchJson(string $url, int $maxBytes, float $timeoutSeconds): array {
                $file = getenv('SECAPP_DIR') . '/jwks.json';
                if ($url !== 'https://idp.test/certs' || !is_file($file)) {
                    throw new JwksFetchException('404');
                }
                return json_decode((string)file_get_contents($file), true);
            }
        };
    }
}
