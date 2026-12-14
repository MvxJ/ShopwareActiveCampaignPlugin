<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\CustomObject\Settings;

/**
 * Per-connection switches of the custom object types (column custom_object_settings):
 * `{"wishlist_item": {"enabled": true}, ...}`. Every type is off by default.
 */
final readonly class CustomObjectSettings
{
    /**
     * @param array<string, bool> $enabled keyed by type key
     */
    public function __construct(
        public array $enabled = [],
    ) {
    }

    public function isEnabled(string $typeKey): bool
    {
        return $this->enabled[$typeKey] ?? false;
    }

    /**
     * @param array<mixed>      $data
     * @param list<string>|null $knownKeys null accepts every well-formed type key
     *
     * @return array{settings: self, errors: list<string>}
     */
    public static function fromArray(array $data, ?array $knownKeys = null): array
    {
        $enabled = [];
        $errors = [];
        foreach ($data as $key => $value) {
            if (!\is_string($key) || preg_match('/^[a-z0-9_]{1,64}$/', $key) !== 1 || ($knownKeys !== null && !\in_array($key, $knownKeys, true))) {
                $errors[] = \sprintf('Unknown custom object type "%s".', $key);

                continue;
            }
            $flag = \is_array($value) ? ($value['enabled'] ?? false) : $value;
            if (!\is_bool($flag)) {
                $errors[] = \sprintf('The switch of the custom object type "%s" must be a boolean.', $key);

                continue;
            }
            $enabled[$key] = $flag;
        }
        ksort($enabled);

        return ['settings' => new self($enabled), 'errors' => $errors];
    }

    /**
     * @return array<string, array{enabled: bool}>
     */
    public function toArray(): array
    {
        return array_map(static fn (bool $enabled): array => ['enabled' => $enabled], $this->enabled);
    }
}
