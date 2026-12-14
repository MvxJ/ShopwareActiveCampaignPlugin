<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Privacy\Data;

use Doctrine\DBAL\ArrayParameterType;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * WHERE clause "any of these columns matches the subject" for the erasers and export providers.
 */
final class SubjectQuery
{
    /**
     * @param array<string, list<string>> $binaryColumns column => hex ids
     * @param array<string, list<string>> $stringColumns column => values
     *
     * @return array{0: string, 1: array<string, list<string>>, 2: array<string, ArrayParameterType>}|null null when nothing can match
     */
    public static function where(array $binaryColumns, array $stringColumns = []): ?array
    {
        $conditions = [];
        $params = [];
        $types = [];
        $index = 0;
        foreach ($binaryColumns as $column => $ids) {
            $ids = array_values(array_filter($ids, Uuid::isValid(...)));
            if ($ids !== []) {
                $conditions[] = '`' . $column . '` IN (:p' . $index . ')';
                $params['p' . $index] = array_map(Uuid::fromHexToBytes(...), $ids);
                $types['p' . $index++] = ArrayParameterType::BINARY;
            }
        }
        foreach ($stringColumns as $column => $values) {
            if ($values !== []) {
                $conditions[] = '`' . $column . '` IN (:p' . $index . ')';
                $params['p' . $index] = $values;
                $types['p' . $index++] = ArrayParameterType::STRING;
            }
        }

        return $conditions === [] ? null : ['(' . implode(' OR ', $conditions) . ')', $params, $types];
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
