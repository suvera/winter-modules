<?php
declare(strict_types=1);

namespace dev\winterframework\security\crypto;

use dev\winterframework\util\log\Wlf4p;

/**
 * Password hashing with PHP's password_* API: argon2id (OWASP 2024 baseline)
 * or bcrypt; argon2id falls back to bcrypt with a WARN when PHP lacks it.
 * CPU-bound: it holds the worker while it runs, so rate-limit logins.
 * Never logs passwords or hashes.
 */
final class PasswordHasher {
    use Wlf4p;

    private string $algo;
    private array $options;
    private ?string $dummy = null;

    public function __construct(
        string $algorithm = 'argon2id',
        array $argon2 = ['memory_cost' => 19456, 'time_cost' => 2, 'threads' => 1],
        int $bcryptCost = 11,
        ?bool $argon2Available = null
    ) {
        $argon2Available ??= defined('PASSWORD_ARGON2ID');
        if ($algorithm === 'argon2id' && $argon2Available) {
            $this->algo = PASSWORD_ARGON2ID;
            $this->options = $argon2;
        } else {
            if ($algorithm === 'argon2id') {
                self::logWarning('Security: argon2id is not available in this PHP build; hashing passwords with bcrypt');
            }
            $this->algo = PASSWORD_BCRYPT;
            $this->options = ['cost' => $bcryptCost];
        }
    }

    public function algorithm(): string {
        return $this->algo === PASSWORD_BCRYPT ? 'bcrypt' : 'argon2id';
    }

    public function hash(#[\SensitiveParameter] string $password): string {
        return password_hash($password, $this->algo, $this->options);
    }

    /**
     * Verifies $password. With $hash null (unknown user) it verifies against a
     * dummy hash and returns false, so an unknown username costs the same time.
     */
    public function verify(#[\SensitiveParameter] string $password, #[\SensitiveParameter] ?string $hash): bool {
        if ($hash === null || $hash === '') {
            password_verify($password, $this->dummyHash());
            return false;
        }
        return password_verify($password, $hash);
    }

    public function needsRehash(#[\SensitiveParameter] string $hash): bool {
        return password_needs_rehash($hash, $this->algo, $this->options);
    }

    /** A hash of a random secret with the current settings, for timing-equal unknown-user checks. */
    public function dummyHash(): string {
        return $this->dummy ??= password_hash(bin2hex(random_bytes(16)), $this->algo, $this->options);
    }
}
