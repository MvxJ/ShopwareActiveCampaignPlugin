<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Contract;

/**
 * Response shapes of the ActiveCampaign endpoints the plugin reads: the keys and types its code
 * relies on, nothing more. The same shapes are checked against the live sandbox account (nightly
 * ContractTest), the recorded fixtures and the fake ActiveCampaign (ContractShapesTest on every
 * PR), so the three cannot drift apart unnoticed.
 *
 * Paths are dotted; "*" stands for every element of a list (an empty list passes). Types: string,
 * int, bool, array, list, id (numeric string or int, as ActiveCampaign returns ids as strings).
 */
final class Shapes
{
    public const SHAPES = [
        'users/me' => ['user' => 'array', 'user.id' => 'id', 'user.email' => 'string'],
        'settings/account' => ['account' => 'array', 'account.account' => 'string', 'account.name' => 'string'],
        'contact' => ['contact' => 'array', 'contact.id' => 'id', 'contact.email' => 'string'],
        'contacts' => ['contacts' => 'list', 'contacts.*.id' => 'id', 'contacts.*.email' => 'string', 'meta.total' => 'id'],
        'bulk_import' => ['success' => 'int', 'batchId' => 'string'],
        'tag' => ['tag' => 'array', 'tag.id' => 'id', 'tag.tag' => 'string'],
        'tags' => ['tags' => 'list', 'tags.*.id' => 'id', 'tags.*.tag' => 'string'],
        'contactTag' => ['contactTag' => 'array', 'contactTag.id' => 'id'],
        'lists' => ['lists' => 'list', 'lists.*.id' => 'id', 'lists.*.name' => 'string'],
        'fields' => ['fields' => 'list', 'fields.*.id' => 'id', 'fields.*.title' => 'string', 'fields.*.type' => 'string'],
        'connections' => ['connections' => 'list', 'connections.*.id' => 'id'],
        'connection' => ['connection' => 'array', 'connection.id' => 'id'],
        'ecomCustomer' => ['ecomCustomer' => 'array', 'ecomCustomer.id' => 'id'],
        'webhooks' => ['webhooks' => 'list', 'webhooks.*.id' => 'id', 'webhooks.*.url' => 'string'],
        'error_422' => ['errors' => 'list', 'errors.*.title' => 'string'],
    ];

    /**
     * @return list<string> violations, empty when the data has the shape
     */
    public static function violations(string $shape, mixed $data): array
    {
        $violations = [];
        foreach (self::SHAPES[$shape] ?? throw new \InvalidArgumentException('Unknown shape ' . $shape) as $path => $type) {
            foreach (self::values($data, explode('.', $path), '') as $at => $value) {
                if (!self::is($value, $type)) {
                    $violations[] = \sprintf('%s: %s is %s, expected %s', $shape, $at, get_debug_type($value), $type);
                }
            }
        }

        return $violations;
    }

    /**
     * @param list<string> $keys
     *
     * @return \Generator<string, mixed>
     */
    private static function values(mixed $data, array $keys, string $at): \Generator
    {
        if ($keys === []) {
            yield $at => $data;

            return;
        }
        $key = array_shift($keys);
        if ($key === '*') {
            foreach (\is_array($data) ? $data : [] as $index => $item) {
                yield from self::values($item, $keys, $at . '.' . $index);
            }

            return;
        }
        $missing = !\is_array($data) || !\array_key_exists($key, $data);
        yield from self::values($missing ? new Missing() : $data[$key], $keys, ltrim($at . '.' . $key, '.'));
    }

    private static function is(mixed $value, string $type): bool
    {
        return match ($type) {
            'string' => \is_string($value),
            'int' => \is_int($value),
            'bool' => \is_bool($value),
            'array' => \is_array($value),
            'list' => \is_array($value) && array_is_list($value),
            'id' => \is_int($value) || (\is_string($value) && ctype_digit($value)),
            default => throw new \InvalidArgumentException('Unknown type ' . $type),
        };
    }
}
