<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\Tag\Rule;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Reads the condition types of rules (plain SQL) and tells which of them cannot be evaluated for a
 * customer outside of a cart (cart, line item, promotion, order, shipping and payment conditions,
 * and the plugin's own ActiveCampaign conditions)
 * and which depend on the current time (re-checked daily).
 */
final readonly class RuleConditionInspector
{
    public const TIME_BASED = [
        'customerDaysSinceLastOrder',
        'customerDaysSinceFirstLogin',
        'customerDaysSinceLastLogin',
        'customerAge',
        'customerBirthday',
        'dateRange',
        'timeRange',
        'dayOfWeek',
    ];

    /** mvxAc: ActiveCampaign conditions are not allowed in tag rules (loops, see AcConditionUsageValidator) */
    private const INCOMPATIBLE_PREFIXES = ['cart', 'promotion', 'lineItem', 'order', 'shipping', 'payment', 'allLineItems', 'goods', 'mvxAc'];

    public function __construct(
        private Connection $connection,
    ) {
    }

    /**
     * @param list<string> $ruleIds hex
     *
     * @return array<string, list<string>> rule id => condition types (unique, sorted)
     */
    public function types(array $ruleIds): array
    {
        if ($ruleIds === []) {
            return [];
        }

        $types = array_fill_keys($ruleIds, []);
        foreach ($this->connection->fetchAllAssociative(
            'SELECT DISTINCT LOWER(HEX(`rule_id`)) AS `rule_id`, `type` FROM `rule_condition` WHERE `rule_id` IN (:ids)',
            ['ids' => Uuid::fromHexToBytesList($ruleIds)],
            ['ids' => ArrayParameterType::BINARY],
        ) as $row) {
            if (\is_string($row['rule_id']) && \is_string($row['type'])) {
                $types[$row['rule_id']][] = $row['type'];
            }
        }
        foreach ($types as &$list) {
            sort($list);
        }

        return $types;
    }

    /**
     * @param list<string> $types
     *
     * @return list<string>
     */
    public static function incompatible(array $types): array
    {
        return array_values(array_filter($types, static function (string $type): bool {
            foreach (self::INCOMPATIBLE_PREFIXES as $prefix) {
                if (str_starts_with($type, $prefix)) {
                    return true;
                }
            }

            return false;
        }));
    }

    /**
     * @param list<string> $types
     */
    public static function isTimeBased(array $types): bool
    {
        return array_intersect($types, self::TIME_BASED) !== [];
    }
}
