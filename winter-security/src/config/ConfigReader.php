<?php
declare(strict_types=1);

namespace dev\winterframework\security\config;

use dev\winterframework\exception\ModuleException;
use dev\winterframework\security\core\exception\SecError;

/**
 * Typed reads of one config block. Every failure is a boot error naming the
 * key path, never the value (values may be secrets).
 */
final readonly class ConfigReader {
    public function __construct(
        private array $data,
        private string $path,
    ) {
    }

    /**
     * Rebuilds nested maps from the dotted keys winter-boot's PropertyLoader
     * produces ("security.web.rules", "jwks.ttlSeconds" inside list items).
     */
    public static function unflatten(array $data): array {
        if (array_is_list($data)) {
            return array_map(fn($v) => is_array($v) ? self::unflatten($v) : $v, $data);
        }
        $out = [];
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $value = self::unflatten($value);
            }
            $parts = is_string($key) ? explode('.', $key) : [$key];
            $ref = &$out;
            foreach ($parts as $i => $p) {
                if ($i === count($parts) - 1) {
                    if (isset($ref[$p]) && is_array($ref[$p]) && is_array($value)) {
                        $ref[$p] = array_replace_recursive($ref[$p], $value);
                    } else {
                        $ref[$p] = $value;
                    }
                } else {
                    if (!isset($ref[$p]) || !is_array($ref[$p])) {
                        $ref[$p] = [];
                    }
                    $ref = &$ref[$p];
                }
            }
            unset($ref);
        }
        return $out;
    }

    public static function fail(string $message): never {
        throw new ModuleException('security config: ' . $message)->withWinterErrorCode(SecError::CONFIG_INVALID);
    }

    public function key(string $k): string {
        return $this->path === '' ? $k : $this->path . '.' . $k;
    }

    public function raw(string $k, mixed $default = null): mixed {
        return $this->data[$k] ?? $default;
    }

    public function has(string $k): bool {
        return array_key_exists($k, $this->data) && $this->data[$k] !== null;
    }

    /** @param list<string> $allowed */
    public function onlyKeys(array $allowed, array $notYet = []): void {
        foreach (array_keys($this->data) as $k) {
            if (in_array($k, $notYet, true)) {
                self::fail($this->key((string)$k) . ' is not available in this winter-security release (coming in 2.4.x)');
            }
            if (!in_array($k, $allowed, true)) {
                self::fail('unknown key ' . $this->key((string)$k));
            }
        }
    }

    public function block(string $k): self {
        $v = $this->data[$k] ?? [];
        if (!is_array($v)) {
            self::fail($this->key($k) . ' must be a map');
        }
        return new self($v, $this->key($k));
    }

    /** @return list<self> */
    public function blocks(string $k): array {
        $out = [];
        foreach ($this->list($k) as $i => $v) {
            if (!is_array($v) || array_is_list($v) && $v !== []) {
                self::fail($this->key($k) . '[' . $i . '] must be a map');
            }
            $out[] = new self($v, $this->key($k) . '[' . $i . ']');
        }
        return $out;
    }

    public function string(string $k, ?string $default = null): string {
        $v = $this->data[$k] ?? $default;
        if (!is_string($v)) {
            self::fail($this->key($k) . ($v === null ? ' is required' : ' must be a string'));
        }
        return $v;
    }

    public function bool(string $k, bool $default): bool {
        $v = $this->data[$k] ?? $default;
        if (!is_bool($v)) {
            self::fail($this->key($k) . ' must be true or false');
        }
        return $v;
    }

    public function int(string $k, int $default, int $min, int $max): int {
        $v = $this->data[$k] ?? $default;
        if (is_string($v) && preg_match('/^-?\d{1,18}$/', $v)) {
            $v = (int)$v;
        }
        if (!is_int($v) || $v < $min || $v > $max) {
            self::fail($this->key($k) . ' must be an integer from ' . $min . ' to ' . $max);
        }
        return $v;
    }

    public function float(string $k, float $default, float $min, float $max): float {
        $v = $this->data[$k] ?? $default;
        if (is_int($v) || (is_string($v) && is_numeric($v))) {
            $v = (float)$v;
        }
        if (!is_float($v) || $v < $min || $v > $max) {
            self::fail($this->key($k) . ' must be a number from ' . $min . ' to ' . $max);
        }
        return $v;
    }

    public function list(string $k, array $default = []): array {
        $v = $this->data[$k] ?? $default;
        if (!is_array($v) || !array_is_list($v)) {
            self::fail($this->key($k) . ' must be a list');
        }
        return $v;
    }

    /** @return list<string> */
    public function strings(string $k, array $default = []): array {
        $out = [];
        foreach ($this->list($k, $default) as $i => $v) {
            if (!is_string($v) || $v === '') {
                self::fail($this->key($k) . '[' . $i . '] must be a non-empty string');
            }
            $out[] = $v;
        }
        return $out;
    }
}
