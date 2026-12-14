<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Rule\Data;

use Shopware\Core\Framework\Struct\Struct;

/**
 * ActiveCampaign data of the context's customer for Rule Builder conditions, as stored locally by
 * webhooks, the scheduled pull and the login refresh. Added to the customer as the extension
 * EXTENSION when the sales channel context is created; conditions only read it.
 */
final class ActiveCampaignContactData extends Struct
{
    public const EXTENSION = 'mvxActiveCampaignContact';

    /** @var array<string, true> lower-case tag names */
    private array $tagKeys = [];

    /**
     * @param list<string>          $tags         tag names as ActiveCampaign sends them
     * @param array<array-key, string> $listStatuses list id => active|unsubscribed
     * @param array<array-key, float>  $scores       score id => value
     */
    public function __construct(
        private readonly string $connectionId,
        private readonly array $tags = [],
        private readonly array $listStatuses = [],
        private readonly ?string $bounceType = null,
        private readonly array $scores = [],
        private readonly ?\DateTimeImmutable $refreshedAt = null,
    ) {
        foreach ($tags as $tag) {
            $this->tagKeys[mb_strtolower(trim($tag))] = true;
        }
    }

    public static function empty(string $connectionId): self
    {
        return new self($connectionId);
    }

    public function getConnectionId(): string
    {
        return $this->connectionId;
    }

    /**
     * @return list<string>
     */
    public function getTags(): array
    {
        return $this->tags;
    }

    public function hasTag(string $name): bool
    {
        return isset($this->tagKeys[mb_strtolower(trim($name))]);
    }

    public function hasTags(): bool
    {
        return $this->tagKeys !== [];
    }

    /**
     * @return array<array-key, string>
     */
    public function getListStatuses(): array
    {
        return $this->listStatuses;
    }

    public function listStatus(string $listId): ?string
    {
        return $this->listStatuses[$listId] ?? null;
    }

    public function getBounceType(): ?string
    {
        return $this->bounceType;
    }

    /**
     * @return array<array-key, float>
     */
    public function getScores(): array
    {
        return $this->scores;
    }

    public function score(string $scoreId): ?float
    {
        return $this->scores[$scoreId] ?? null;
    }

    public function getRefreshedAt(): ?\DateTimeImmutable
    {
        return $this->refreshedAt;
    }

    public function getApiAlias(): string
    {
        return 'mvx_active_campaign_contact_data';
    }
}
