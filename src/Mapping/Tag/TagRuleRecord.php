<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Mapping\Tag;

/**
 * Active tag rule. Ids are hex; tagId caches the ActiveCampaign tag id once known.
 */
final readonly class TagRuleRecord
{
    public function __construct(
        public string $id,
        public string $ruleId,
        public string $tagName,
        public ?string $tagId,
        public TagAction $action,
        public int $position,
    ) {
    }
}
