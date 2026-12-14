<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Privacy\Data;

use Shopware\Core\Framework\Uuid\Uuid;

/**
 * WHERE clause "any of these columns matches the subject" for the erasers and export providers.
 */
final class SubjectQuery
{
    /**
     * Placeholders are expanded here (one parameter per value), so the query needs no array
     * parameter types, which differ between DBAL 3 and 4.
     *
     * @param array<string, list<string>> $binaryColumns column => hex ids
     * @param array<string, list<string>> $stringColumns column => values
     *
     * @return array{0: string, 1: array<string, string>}|null null when nothing can match
     */
    public static function where(array $binaryColumns, array $stringColumns = []): ?array
    {
        $columns = [];
        foreach ($binaryColumns as $column => $ids) {
            $columns[] = [$column, array_values(array_map(Uuid::fromHexToBytes(...), array_filter($ids, Uuid::isValid(...))))];
        }
        foreach ($stringColumns as $column => $values) {
            $columns[] = [$column, $values];
        }

        $conditions = [];
        $params = [];
        foreach ($columns as [$column, $values]) {
            $names = [];
            foreach ($values as $value) {
                $name = 'p' . \count($params);
                $params[$name] = $value;
                $names[] = ':' . $name;
            }
            if ($names !== []) {
                $conditions[] = '`' . $column . '` IN (' . implode(', ', $names) . ')';
            }
        }

        return $conditions === [] ? null : ['(' . implode(' OR ', $conditions) . ')', $params];
    }

    public static function date(mixed $value): ?string
    {
        return \is_string($value) ? (new \DateTimeImmutable($value, new \DateTimeZone('UTC')))->format(\DATE_ATOM) : null;
    }

    public static function json(mixed $value): mixed
    {
        return \is_string($value) ? json_decode($value, true) : null;
    }

    private function __construct()
    {
    }
}
