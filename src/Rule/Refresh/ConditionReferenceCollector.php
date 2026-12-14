<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Rule\Refresh;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Rule\Condition\CustomerListRule;
use Mvx\ActiveCampaign\Rule\Condition\CustomerTagRule;

/**
 * Tag names and list ids that ActiveCampaign conditions of rules actually reference; only these are
 * pulled. Tag names apply to every connection, list ids to the condition's connection.
 */
final readonly class ConditionReferenceCollector
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    /**
     * @return array{tags: list<string>, lists: list<string>} tag names (unique case-insensitively) and list ids of the connection
     */
    public function collect(string $connectionId): array
    {
        $tags = [];
        $lists = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT `type`, `value` FROM `rule_condition` WHERE `type` IN (:types)',
            ['types' => [CustomerTagRule::RULE_NAME, CustomerListRule::RULE_NAME]],
            ['types' => ArrayParameterType::STRING],
        ) as $row) {
            $value = \is_string($row['value']) ? json_decode($row['value'], true) : null;
            if (!\is_array($value)) {
                continue;
            }
            if ($row['type'] === CustomerTagRule::RULE_NAME) {
                foreach (\is_array($value['tagNames'] ?? null) ? $value['tagNames'] : [] as $name) {
                    if (\is_string($name) && trim($name) !== '') {
                        $tags[mb_strtolower(trim($name))] ??= trim($name);
                    }
                }

                continue;
            }
            if (!\is_string($value['connectionId'] ?? null) || strtolower($value['connectionId']) !== $connectionId) {
                continue;
            }
            foreach (\is_array($value['listIds'] ?? null) ? $value['listIds'] : [] as $listId) {
                if (is_numeric($listId)) {
                    $lists[(string) $listId] = true;
                }
            }
        }

        return ['tags' => array_values($tags), 'lists' => array_map('strval', array_keys($lists))];
    }
}
