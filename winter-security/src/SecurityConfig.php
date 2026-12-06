<?php
declare(strict_types=1);

namespace dev\winterframework\security;

use dev\winterframework\security\authn\jwt\AlgorithmSupport;
use dev\winterframework\security\authn\jwt\IssuerSettings;
use dev\winterframework\security\config\ConfigReader;

/**
 * The full, validated config, built in begin() (it resolves secrets). Reuses
 * the SecurityBootView built in init(). Every problem fails boot (6.12).
 */
final readonly class SecurityConfig {
    private const ISSUER_KEYS = ['issuer', 'audiences', 'algorithms', 'requiredClaims', 'principalClaim',
        'rolesClaim', 'scopesClaim', 'authoritiesClaim', 'tenantClaim', 'typ'];

    /**
     * @param list<IssuerSettings> $issuers JWKS-backed, then shared-secret (index = position)
     * @param list<string> $relaxedProfiles
     */
    public function __construct(
        public SecurityBootView $view,
        public array $issuers,
        public int $maxTokenBytes,
        public int $leewaySeconds,
        public array $relaxedProfiles,
        public ?string $profile,
        public string $passwordAlgorithm,
        public array $argon2,
        public int $bcryptCost,
    ) {
    }

    public static function fromArray(array $raw, SecurityBootView $view, ?string $profile,
                                     ?array $libraryAlgs = null, ?callable $hasPrerequisite = null): self {
        $sec = (new ConfigReader(ConfigReader::unflatten($raw), ''))->block('security');
        $relaxed = $sec->strings('relaxedProfiles', ['dev', 'test']);
        $isRelaxed = $profile !== null && $profile !== '' && in_array($profile, $relaxed, true);

        $jwt = $sec->block('jwt');
        $jwt->onlyKeys(['maxTokenBytes', 'leewaySeconds', 'issuers', 'sharedSecretIssuers']);
        $issuers = [];
        $seen = [];
        foreach ($jwt->blocks('issuers') as $b) {
            $b->onlyKeys([...self::ISSUER_KEYS, 'jwksUri', 'discovery', 'jwks']);
            $common = self::common($b, true, $libraryAlgs, $hasPrerequisite);
            $discovery = $b->bool('discovery', false);
            $jwksUri = $b->string('jwksUri', '');
            if ($jwksUri === '' && !$discovery) {
                ConfigReader::fail($b->key('jwksUri') . ' is required (or set discovery: true)');
            }
            if ($jwksUri !== '') {
                self::checkUrl($jwksUri, $b->key('jwksUri'), $isRelaxed, $profile);
            }
            if ($discovery) {
                self::checkUrl($common['issuer'], $b->key('issuer') . ' (discovery)', $isRelaxed, $profile);
            }
            $k = $b->block('jwks');
            $k->onlyKeys(['ttlSeconds', 'maxStaleSeconds', 'refetchMinIntervalSeconds', 'maxKeys', 'maxBytes', 'timeoutSeconds']);
            $issuers[] = new IssuerSettings(
                count($issuers), ...$common,
                jwksUri: $jwksUri,
                discovery: $discovery,
                ttlSeconds: $k->int('ttlSeconds', 600, 10, 86400),
                maxStaleSeconds: $k->int('maxStaleSeconds', 3600, 0, 604800),
                refetchMinIntervalSeconds: $k->int('refetchMinIntervalSeconds', 30, 1, 3600),
                maxKeys: $k->int('maxKeys', 32, 1, 256),
                maxBytes: $k->int('maxBytes', 524288, 1024, 8388608),
                timeoutSeconds: $k->float('timeoutSeconds', 5.0, 0.1, 60.0),
            );
            self::unique($seen, $common['issuer']);
        }
        foreach ($jwt->blocks('sharedSecretIssuers') as $b) {
            $b->onlyKeys([...self::ISSUER_KEYS, 'secret']);
            $common = self::common($b, false, $libraryAlgs, $hasPrerequisite);
            $secret = $b->string('secret');
            if (strlen($secret) < 32) {
                ConfigReader::fail($b->key('secret') . ' must be at least 32 bytes');
            }
            $issuers[] = new IssuerSettings(count($issuers), ...$common, secret: $secret);
            self::unique($seen, $common['issuer']);
        }
        if (!empty($issuers) && !class_exists(\Firebase\JWT\JWT::class)) {
            ConfigReader::fail('JWT issuers need firebase/php-jwt: composer require firebase/php-jwt');
        }

        $pw = $sec->block('password');
        $pw->onlyKeys(['algorithm', 'argon2', 'bcrypt']);
        $alg = $pw->string('algorithm', 'argon2id');
        if (!in_array($alg, ['argon2id', 'bcrypt'], true)) {
            ConfigReader::fail('security.password.algorithm must be argon2id or bcrypt');
        }
        $a2 = $pw->block('argon2');
        $a2->onlyKeys(['memoryCost', 'timeCost', 'threads']);
        $bc = $pw->block('bcrypt');
        $bc->onlyKeys(['cost']);

        return new self(
            $view,
            $issuers,
            $jwt->int('maxTokenBytes', 8192, 512, 65536),
            $jwt->int('leewaySeconds', 30, 0, 300),
            $relaxed,
            $profile,
            $alg,
            [
                'memory_cost' => $a2->int('memoryCost', 19456, 8192, 1048576),
                'time_cost' => $a2->int('timeCost', 2, 1, 10),
                'threads' => $a2->int('threads', 1, 1, 8),
            ],
            $bc->int('cost', 11, 10, 15),
        );
    }

    private static function common(ConfigReader $b, bool $jwks, ?array $libraryAlgs, ?callable $prereq): array {
        $issuer = $b->string('issuer');
        if ($issuer === '') {
            ConfigReader::fail($b->key('issuer') . ' must not be empty');
        }
        $audiences = $b->strings('audiences');
        if (empty($audiences)) {
            ConfigReader::fail($b->key('audiences') . ' must list at least one audience');
        }
        $algorithms = $b->strings('algorithms', $jwks ? ['RS256'] : ['HS256']);
        if (empty($algorithms)) {
            ConfigReader::fail($b->key('algorithms') . ' must not be empty');
        }
        foreach ($algorithms as $alg) {
            $problem = AlgorithmSupport::problem($alg, $jwks, $libraryAlgs, $prereq);
            if ($problem !== null) {
                ConfigReader::fail($b->key('algorithms') . ': ' . $problem);
            }
        }
        $required = $b->strings('requiredClaims', ['sub', 'exp']);
        if (!in_array('exp', $required, true)) {
            $required[] = 'exp';
        }
        $typ = $b->string('typ', '');
        return [
            'issuer' => $issuer,
            'audiences' => $audiences,
            'algorithms' => $algorithms,
            'requiredClaims' => $required,
            'principalClaim' => $b->string('principalClaim', 'sub') ?: ConfigReader::fail($b->key('principalClaim') . ' must not be empty'),
            'rolesClaim' => $b->string('rolesClaim', ''),
            'scopesClaim' => $b->string('scopesClaim', 'scope'),
            'authoritiesClaim' => $b->string('authoritiesClaim', ''),
            'tenantClaim' => $b->string('tenantClaim', ''),
            'typ' => $typ,
        ];
    }

    private static function checkUrl(string $url, string $key, bool $relaxed, ?string $profile): void {
        $parts = parse_url($url);
        $scheme = strtolower((string)($parts['scheme'] ?? ''));
        $host = strtolower(trim((string)($parts['host'] ?? ''), '[]'));
        if ($host === '' || isset($parts['user']) || isset($parts['pass'])) {
            ConfigReader::fail($key . ' must be an absolute https URL without credentials');
        }
        if ($scheme === 'https') {
            return;
        }
        if ($scheme === 'http' && in_array($host, ['localhost', '127.0.0.1', '::1'], true)) {
            if ($relaxed) {
                return;
            }
            ConfigReader::fail($key . ' uses http, allowed only in a relaxed profile (security.relaxedProfiles); profile is '
                . ($profile === null || $profile === '' ? 'not set (strict)' : $profile));
        }
        ConfigReader::fail($key . ' must use https');
    }

    private static function unique(array &$seen, string $issuer): void {
        if (isset($seen[$issuer])) {
            ConfigReader::fail('issuer ' . $issuer . ' is configured twice');
        }
        $seen[$issuer] = true;
    }

    public function issuerByName(string $iss): ?IssuerSettings {
        foreach ($this->issuers as $i) {
            if ($i->issuer === $iss) {
                return $i;
            }
        }
        return null;
    }
}
