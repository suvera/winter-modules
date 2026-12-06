<?php
declare(strict_types=1);

namespace dev\winterframework\security\core;

use dev\winterframework\exception\builtin\WinterLogicException;
use dev\winterframework\security\core\exception\SecError;

/** The bearer credential, kept apart from the principal so it is never serialized with it. */
final class Credential {
    public function __construct(
        #[\SensitiveParameter] private readonly string $value,
        public readonly string $scheme,
    ) {
    }

    public function reveal(): string {
        return $this->value;
    }

    public function __debugInfo(): array {
        return ['scheme' => $this->scheme, 'value' => '***'];
    }

    public function __serialize(): array {
        throw new WinterLogicException('Credential is not serializable')
            ->withWinterErrorCode(SecError::CREDENTIAL_NOT_SERIALIZABLE);
    }

    public function __unserialize(array $data): void {
        throw new WinterLogicException('Credential is not serializable')
            ->withWinterErrorCode(SecError::CREDENTIAL_NOT_SERIALIZABLE);
    }
}
