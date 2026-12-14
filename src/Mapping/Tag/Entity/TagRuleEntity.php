<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Mapping\Tag\Entity;

use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Mvx\ActiveCampaign\Mapping\Tag\TagAction;
use Shopware\Core\Content\Rule\RuleEntity;
use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityIdTrait;

final class TagRuleEntity extends Entity
{
    use EntityIdTrait;

    protected string $connectionId = '';

    protected string $ruleId = '';

    protected string $tagName = '';

    protected ?string $tagId = null;

    protected string $action = 'add';

    protected bool $active = true;

    protected int $position = 0;

    protected ?ConnectionEntity $connection = null;

    protected ?RuleEntity $rule = null;

    public function getConnectionId(): string
    {
        return $this->connectionId;
    }

    public function getRuleId(): string
    {
        return $this->ruleId;
    }

    public function getTagName(): string
    {
        return $this->tagName;
    }

    public function getTagId(): ?string
    {
        return $this->tagId;
    }

    public function getAction(): TagAction
    {
        return TagAction::from($this->action);
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function getConnection(): ?ConnectionEntity
    {
        return $this->connection;
    }

    public function getRule(): ?RuleEntity
    {
        return $this->rule;
    }
}
