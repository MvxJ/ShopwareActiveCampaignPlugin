<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\Tag;

use Mvx\ActiveCampaign\Mapping\Tag\TagAction;
use Mvx\ActiveCampaign\Mapping\Tag\TagRuleRecord;

/**
 * Desired tags of one contact (pure): default tags, event tags and tags of matching add rules,
 * minus tags of matching remove rules. Per tag name:
 *
 *  - a matching remove rule wins: the tag is not asked for (removed when the plugin applied it);
 *  - a remove rule with an unknown result keeps the tag's current state;
 *  - otherwise a default or event tag or a matching add rule adds it;
 *  - an add rule with an unknown result keeps the current state.
 *
 * The prefix is prepended to rule and event tag names, not to default tags. Remove rules only
 * suppress tags the plugin manages; the writer never removes a tag it did not add.
 */
final class TagPlanner
{
    /**
     * @param list<string>              $defaultTags
     * @param list<string>              $eventTags  names without prefix
     * @param list<TagRuleRecord>       $rules
     * @param array<string, bool|null>  $results    rule id => matched, null when unknown; a missing rule counts as not matched
     */
    public static function plan(string $prefix, array $defaultTags, array $eventTags, array $rules, array $results): TagPlan
    {
        /** @var array<string, string> $names lower-case key => name */
        $names = [];
        /** @var array<string, array<string, true>> $flags lower-case key => add|keepAdd|remove|keepRemove */
        $flags = [];

        foreach ($defaultTags as $name) {
            self::flag($names, $flags, $name, 'add');
        }
        foreach ($eventTags as $name) {
            if (trim($name) !== '') {
                self::flag($names, $flags, $prefix . trim($name), 'add');
            }
        }
        foreach ($rules as $rule) {
            if (trim($rule->tagName) === '') {
                continue;
            }
            $result = \array_key_exists($rule->ruleId, $results) ? $results[$rule->ruleId] : false;
            $flag = match (true) {
                $result === null && $rule->action === TagAction::Add => 'keepAdd',
                $result === null => 'keepRemove',
                !$result => null,
                $rule->action === TagAction::Add => 'add',
                default => 'remove',
            };
            self::flag($names, $flags, $prefix . trim($rule->tagName), $flag);
        }

        $add = [];
        $keep = [];
        foreach ($names as $key => $name) {
            $tag = $flags[$key] ?? [];
            if (isset($tag['remove'])) {
                continue;
            }
            if (isset($tag['keepRemove'])) {
                $keep[] = $name;
            } elseif (isset($tag['add'])) {
                $add[] = $name;
            } elseif (isset($tag['keepAdd'])) {
                $keep[] = $name;
            }
        }

        return TagPlan::fromArray(['add' => $add, 'keep' => $keep]);
    }

    /**
     * @param array<string, string>              $names
     * @param array<string, array<string, true>> $flags
     */
    private static function flag(array &$names, array &$flags, string $name, ?string $flag): void
    {
        if (trim($name) === '') {
            return;
        }
        $key = TagPlan::key($name);
        $names[$key] ??= trim($name);
        if ($flag !== null) {
            $flags[$key][$flag] = true;
        }
    }
}
