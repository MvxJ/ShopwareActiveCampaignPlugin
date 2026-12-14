<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Mapping\Tag;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Mapping\Tag\Entity\TagRuleDefinition;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Active tag rules of a connection, ordered by position. Loaded once per connection and request /
 * message; written or deleted rules clear the memory.
 */
final class TagRuleProvider implements EventSubscriberInterface, ResetInterface
{
    /** @var array<string, list<TagRuleRecord>> */
    private array $byConnection = [];

    public function __construct(private readonly Connection $connection)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            TagRuleDefinition::ENTITY_NAME . '.written' => 'reset',
            TagRuleDefinition::ENTITY_NAME . '.deleted' => 'reset',
        ];
    }

    /**
     * @return list<TagRuleRecord>
     */
    public function forConnection(string $connectionId): array
    {
        if (isset($this->byConnection[$connectionId])) {
            return $this->byConnection[$connectionId];
        }

        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(`id`)) AS `id`, LOWER(HEX(`rule_id`)) AS `rule_id`, `tag_name`, `tag_id`, `action`, `position`
             FROM `' . TagRuleDefinition::ENTITY_NAME . '`
             WHERE `connection_id` = :connectionId AND `active` = 1
             ORDER BY `position`, `tag_name`',
            ['connectionId' => Uuid::fromHexToBytes($connectionId)],
        );

        $rules = [];
        foreach ($rows as $row) {
            $action = TagAction::tryFrom(self::string($row['action']));
            if ($action === null) {
                continue;
            }

            $rules[] = new TagRuleRecord(
                self::string($row['id']),
                self::string($row['rule_id']),
                self::string($row['tag_name']),
                \is_string($row['tag_id']) ? $row['tag_id'] : null,
                $action,
                is_numeric($row['position']) ? (int) $row['position'] : 0,
            );
        }

        return $this->byConnection[$connectionId] = $rules;
    }

    public function reset(): void
    {
        $this->byConnection = [];
    }

    private static function string(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }
}
