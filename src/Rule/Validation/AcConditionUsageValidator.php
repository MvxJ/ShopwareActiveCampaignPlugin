<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Rule\Validation;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Mapping\Tag\Entity\TagRuleDefinition;
use Mvx\ActiveCampaign\Rule\Condition\ActiveCampaignContactRule;
use Shopware\Core\Content\Rule\Aggregate\RuleCondition\RuleConditionDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Command\DeleteCommand;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Command\WriteCommand;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Validation\PreWriteValidationEvent;
use Shopware\Core\Framework\Validation\WriteConstraintViolationException;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;

/**
 * Tag rules must not use ActiveCampaign conditions ("has tag X → add tag X" would flap on every
 * re-check, and tags the plugin writes only come back through the pull). Rejects a tag rule whose
 * rule has such a condition (nested ones included) and such a condition in a rule that a tag rule
 * uses, on every write (administration, Admin API, imports).
 */
final readonly class AcConditionUsageValidator implements EventSubscriberInterface
{
    public const MESSAGE_TAG_RULE = 'Rules with ActiveCampaign conditions cannot be used for ActiveCampaign tag rules.';
    public const MESSAGE_CONDITION = 'ActiveCampaign conditions cannot be used in a rule that ActiveCampaign tag rules use.';

    public function __construct(
        private Connection $connection,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [PreWriteValidationEvent::class => 'validate'];
    }

    public function validate(PreWriteValidationEvent $event): void
    {
        foreach ($event->getCommandsForEntity(TagRuleDefinition::ENTITY_NAME) as $command) {
            $ruleId = $this->value($command, 'rule_id', TagRuleDefinition::ENTITY_NAME);
            if (\is_string($ruleId) && $this->ruleUsesAcConditions($ruleId)) {
                $this->reject($event, $command, self::MESSAGE_TAG_RULE, '/ruleId');
            }
        }
        foreach ($event->getCommandsForEntity(RuleConditionDefinition::ENTITY_NAME) as $command) {
            $type = $this->value($command, 'type', RuleConditionDefinition::ENTITY_NAME);
            if (!\is_string($type) || !str_starts_with($type, ActiveCampaignContactRule::PREFIX)) {
                continue;
            }
            $ruleId = $this->value($command, 'rule_id', RuleConditionDefinition::ENTITY_NAME);
            if (\is_string($ruleId) && $this->usedByTagRules($ruleId)) {
                $this->reject($event, $command, self::MESSAGE_CONDITION, '/type');
            }
        }
    }

    private function value(WriteCommand $command, string $column, string $table): mixed
    {
        if ($command instanceof DeleteCommand) {
            return null;
        }
        $payload = $command->getPayload();
        if (\array_key_exists($column, $payload)) {
            return $payload[$column];
        }
        $id = $command->getPrimaryKey()['id'] ?? null;
        if (!\is_string($id) || !$command->getPayload()) {
            return null;
        }
        $value = $this->connection->fetchOne('SELECT `' . $column . '` FROM `' . $table . '` WHERE `id` = ?', [$id]);

        return $value === false ? null : $value;
    }

    private function ruleUsesAcConditions(string $ruleId): bool
    {
        return $this->connection->fetchOne(
            'SELECT 1 FROM `rule_condition` WHERE `rule_id` = ? AND `type` LIKE ? LIMIT 1',
            [$ruleId, ActiveCampaignContactRule::PREFIX . '%'],
        ) !== false;
    }

    private function usedByTagRules(string $ruleId): bool
    {
        return $this->connection->fetchOne('SELECT 1 FROM `activecampaign_tag_rule` WHERE `rule_id` = ? LIMIT 1', [$ruleId]) !== false;
    }

    private function reject(PreWriteValidationEvent $event, WriteCommand $command, string $message, string $path): void
    {
        $violations = new ConstraintViolationList([new ConstraintViolation($message, $message, [], null, $path, null)]);
        $event->getExceptions()->add(new WriteConstraintViolationException($violations, $command->getPath()));
    }
}
