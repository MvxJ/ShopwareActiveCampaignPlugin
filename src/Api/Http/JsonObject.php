<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\Http;

use Mvx\ActiveCampaign\Api\Exception\InvalidResponseException;

/**
 * Typed read access to a decoded JSON object. ActiveCampaign returns most numbers as strings, so
 * the getters convert numeric strings.
 */
final readonly class JsonObject
{
    /**
     * @param array<mixed> $data
     */
    public function __construct(
        private array $data,
    ) {
    }

    /**
     * @return array<mixed>
     */
    public function raw(): array
    {
        return $this->data;
    }

    public function has(string $key): bool
    {
        return isset($this->data[$key]);
    }

    public function int(string $key): int
    {
        return $this->nullableInt($key) ?? throw new InvalidResponseException(\sprintf('Response field "%s" is missing or not an integer.', $key));
    }

    public function nullableInt(string $key): ?int
    {
        $value = $this->data[$key] ?? null;
        if (\is_int($value)) {
            return $value;
        }

        if (\is_string($value) && preg_match('/^-?\d+$/', $value) === 1) {
            return (int) $value;
        }

        if (\is_float($value) && floor($value) === $value) {
            return (int) $value;
        }

        return null;
    }

    public function string(string $key, string $default = ''): string
    {
        return $this->nullableString($key) ?? $default;
    }

    public function nullableString(string $key): ?string
    {
        $value = $this->data[$key] ?? null;

        return match (true) {
            \is_string($value) => $value,
            \is_int($value), \is_float($value) => (string) $value,
            default => null,
        };
    }

    public function bool(string $key, bool $default = false): bool
    {
        $value = $this->data[$key] ?? null;

        return match (true) {
            \is_bool($value) => $value,
            \is_int($value) => $value !== 0,
            \is_string($value) => \in_array(strtolower($value), ['1', 'true', 'yes'], true),
            default => $default,
        };
    }

    public function object(string $key): self
    {
        $value = $this->data[$key] ?? null;

        return new self(\is_array($value) ? $value : []);
    }

    /**
     * Object at $key, or an exception when the key is missing.
     */
    public function requiredObject(string $key): self
    {
        $value = $this->data[$key] ?? null;
        if (!\is_array($value)) {
            throw new InvalidResponseException(\sprintf('Response field "%s" is missing.', $key));
        }

        return new self($value);
    }

    /**
     * @return list<self> the array elements at $key that are objects
     */
    public function objects(string $key): array
    {
        $value = $this->data[$key] ?? null;
        if (!\is_array($value)) {
            return [];
        }

        $objects = [];
        foreach ($value as $item) {
            if (\is_array($item)) {
                $objects[] = new self($item);
            }
        }

        return $objects;
    }

    /**
     * @return list<string>
     */
    public function strings(string $key): array
    {
        $value = $this->data[$key] ?? null;
        if (!\is_array($value)) {
            return [];
        }

        $strings = [];
        foreach ($value as $item) {
            if (\is_string($item) || \is_int($item)) {
                $strings[] = (string) $item;
            }
        }

        return $strings;
    }
}
