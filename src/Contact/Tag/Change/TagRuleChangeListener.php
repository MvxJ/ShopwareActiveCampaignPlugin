<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\Tag\Change;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionDefinition;
use Mvx\ActiveCampaign\Mapping\Tag\Entity\TagRuleDefinition;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Command\InsertCommand;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Validation\PreWriteValidationEvent;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Stores the time of a tag configuration change on its connection (`tag_rules_changed_at`): tag
 * rules, rules and rule conditions used by tag rules, and the tag prefix, default tags and event tag
 * options. The administration then offers to re-check the tags of all contacts (records changed
 * later are re-checked by themselves). Connections are read before the write (deletes lose them)
 * and marked after it.
 */
final class TagRuleChangeListener implements EventSubscriberInterface, ResetInterface
{
    private const CONNECTION_COLUMNS = ['tag_prefix', 'default_tags', 'event_tags'];

    /** @var array<string, string> binary connection id => binary */
    private array $pending = [];

    public function __construct(
        private readonly Connection $connection,
        private readonly ClockInterface $clock,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        $events = [PreWriteValidationEvent::class => 'collect'];
        foreach ([TagRuleDefinition::ENTITY_NAME, 'rule', 'rule_condition', ConnectionDefinition::ENTITY_NAME] as $entity) {
            $events[$entity . '.written'] = 'flush';
            $events[$entity . '.deleted'] = 'flush';
        }

        return $events;
    }

    public function collect(PreWriteValidationEvent $event): void
    {
        $tagRuleIds = [];
        foreach ($event->getCommandsForEntity(TagRuleDefinition::ENTITY_NAME) as $command) {
            $connectionId = $command->getPayload()['connection_id'] ?? null;
            if (\is_string($connectionId)) {
                $this->pending[$connectionId] = $connectionId;
            } elseif (\is_string($command->getPrimaryKey()['id'] ?? null)) {
                $tagRuleIds[] = $command->getPrimaryKey()['id'];
            }
        }
        $this->add('SELECT DISTINCT `connection_id` FROM `activecampaign_tag_rule` WHERE `id` IN (:ids)', $tagRuleIds);

        $ruleIds = [];
        foreach ($event->getCommandsForEntity('rule') as $command) {
            if (!$command instanceof InsertCommand && \is_string($command->getPrimaryKey()['id'] ?? null)) {
                $ruleIds[] = $command->getPrimaryKey()['id'];
            }
        }
        $conditionIds = [];
        foreach ($event->getCommandsForEntity('rule_condition') as $command) {
            $ruleId = $command->getPayload()['rule_id'] ?? null;
            if (\is_string($ruleId)) {
                $ruleIds[] = $ruleId;
            } elseif (\is_string($command->getPrimaryKey()['id'] ?? null)) {
                $conditionIds[] = $command->getPrimaryKey()['id'];
            }
        }
        $this->add(
            'SELECT DISTINCT tr.`connection_id` FROM `activecampaign_tag_rule` tr
             LEFT JOIN `rule_condition` rc ON rc.`rule_id` = tr.`rule_id`
             WHERE tr.`rule_id` IN (:ids) OR rc.`id` IN (:conditionIds)',
            $ruleIds,
            $conditionIds,
        );

        foreach ($event->getCommandsForEntity(ConnectionDefinition::ENTITY_NAME) as $command) {
            $id = $command->getPrimaryKey()['id'] ?? null;
            $changes = array_intersect_key($command->getPayload(), array_flip(self::CONNECTION_COLUMNS));
            if ($command instanceof InsertCommand || !\is_string($id) || $changes === []) {
                continue;
            }
            $stored = $this->connection->fetchAssociative(
                'SELECT `tag_prefix`, `default_tags`, `event_tags` FROM `activecampaign_connection` WHERE `id` = ?',
                [$id],
            );
            foreach ($changes as $column => $value) {
                if ($stored !== false && self::normalize($stored[$column] ?? null) !== self::normalize($value)) {
                    $this->pending[$id] = $id;
                }
            }
        }
    }

    public function flush(): void
    {
        if ($this->pending === []) {
            return;
        }
        $ids = array_values($this->pending);
        $this->pending = [];
        $this->connection->executeStatement(
            'UPDATE `activecampaign_connection` SET `tag_rules_changed_at` = :now WHERE `id` IN (:ids)',
            [
                'now' => $this->clock->now()->setTimezone(new \DateTimeZone('UTC'))->format(Defaults::STORAGE_DATE_TIME_FORMAT),
                'ids' => $ids,
            ],
            ['ids' => ArrayParameterType::BINARY],
        );
    }

    public function clear(string $connectionId): void
    {
        $this->connection->executeStatement(
            'UPDATE `activecampaign_connection` SET `tag_rules_changed_at` = NULL WHERE `id` = ?',
            [hex2bin($connectionId)],
        );
    }

    public function reset(): void
    {
        $this->pending = [];
    }

    /**
     * @param list<string> $ids
     * @param list<string> $conditionIds
     */
    private function add(string $sql, array $ids, array $conditionIds = []): void
    {
        if ($ids === [] && $conditionIds === []) {
            return;
        }
        $parameters = ['ids' => $ids === [] ? [''] : $ids];
        $types = ['ids' => ArrayParameterType::BINARY];
        if (str_contains($sql, ':conditionIds')) {
            $parameters['conditionIds'] = $conditionIds === [] ? [''] : $conditionIds;
            $types['conditionIds'] = ArrayParameterType::BINARY;
        }
        foreach ($this->connection->fetchFirstColumn($sql, $parameters, $types) as $connectionId) {
            if (\is_string($connectionId)) {
                $this->pending[$connectionId] = $connectionId;
            }
        }
    }

    private static function normalize(mixed $value): mixed
    {
        if (\is_string($value)) {
            $decoded = json_decode($value, true);
            if (\is_array($decoded)) {
                return json_encode($decoded);
            }
        }

        return $value;
    }
}
