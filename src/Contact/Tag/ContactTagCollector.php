<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\Tag;

use Mvx\ActiveCampaign\Contact\Settings\ContactSettingsProvider;
use Mvx\ActiveCampaign\Contact\Source\ContactRecord;
use Mvx\ActiveCampaign\Contact\Tag\Event\EventTagStore;
use Mvx\ActiveCampaign\Contact\Tag\Rule\CustomerRuleEvaluator;
use Mvx\ActiveCampaign\Mapping\Tag\TagRuleProvider;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Shopware\Core\Framework\Context;

/**
 * Tag plans of a batch of contact records, read by record ids and the connection id only (they are
 * part of the payload hash). Queries per batch: settings and tag rules per connection (memoized),
 * event tags 1, and the rule evaluation (rules memoized, customers 1 search) only for customers of
 * connections with active tag rules. Newsletter recipients without a customer account get default
 * and event tags only.
 */
final readonly class ContactTagCollector
{
    public function __construct(
        private ContactSettingsProvider $settings,
        private TagRuleProvider $rules,
        private EventTagStore $eventTags,
        private CustomerRuleEvaluator $evaluator,
    ) {
    }

    /**
     * @param array<string, ContactRecord> $records keyed by entity id, all of one entity
     *
     * @return array<string, TagPlan> keyed by entity id; records without tags are absent
     */
    public function collect(array $records, string $connectionId, Context $context): array
    {
        if ($records === []) {
            return [];
        }

        $settings = $this->settings->forConnection($connectionId);
        $rules = $this->rules->forConnection($connectionId);
        $entity = reset($records)->entity;
        $ids = array_map('strval', array_keys($records));

        $events = $this->eventTags->forRecords($entity, $ids, $connectionId);
        $results = $entity === SyncEntity::Customer && $rules !== []
            ? $this->evaluator->evaluate($ids, array_values(array_unique(array_map(static fn ($rule): string => $rule->ruleId, $rules))), $context)
            : [];

        $plans = [];
        foreach ($ids as $entityId) {
            $eventNames = [];
            foreach ($events[$entityId] ?? [] as $tag) {
                // also when switched off meanwhile: earned tags stay
                $eventNames[] = $tag->nameIn($settings->eventTags);
            }
            $plan = TagPlanner::plan(
                $settings->tagPrefix,
                $settings->defaultTags,
                $eventNames,
                $entity === SyncEntity::Customer ? $rules : [],
                $results[$entityId] ?? [],
            );
            if (!$plan->isEmpty()) {
                $plans[$entityId] = $plan;
            }
        }

        return $plans;
    }

    public function prefix(string $connectionId): string
    {
        return $this->settings->forConnection($connectionId)->tagPrefix;
    }
}
