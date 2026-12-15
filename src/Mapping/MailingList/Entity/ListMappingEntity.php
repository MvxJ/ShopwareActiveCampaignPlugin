<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Mapping\MailingList\Entity;

use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Mvx\ActiveCampaign\Mapping\MailingList\ListAudience;
use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityIdTrait;

final class ListMappingEntity extends Entity
{
    use EntityIdTrait;

    protected string $connectionId = '';

    protected string $audience = 'any';

    protected ?string $salesChannelId = null;

    protected ?string $languageId = null;

    protected ?string $customerGroupId = null;

    protected string $listId = '';

    protected ?string $listName = null;

    protected bool $requiresConsent = true;

    protected bool $active = true;

    protected bool $customerManageable = false;

    protected bool $offerAtSignup = false;

    protected int $position = 0;

    /** @var array<string, array{label?: string, description?: string}>|null */
    protected ?array $labels = null;

    protected ?ConnectionEntity $connection = null;

    public function getConnectionId(): string
    {
        return $this->connectionId;
    }

    public function getAudience(): ListAudience
    {
        return ListAudience::from($this->audience);
    }

    public function getSalesChannelId(): ?string
    {
        return $this->salesChannelId;
    }

    public function getLanguageId(): ?string
    {
        return $this->languageId;
    }

    public function getCustomerGroupId(): ?string
    {
        return $this->customerGroupId;
    }

    public function getListId(): string
    {
        return $this->listId;
    }

    public function getListName(): ?string
    {
        return $this->listName;
    }

    /**
     * False only when the merchant explicitly allows customers without newsletter consent on the
     * list (customer audience); newsletter lists always need consent.
     */
    public function requiresConsent(): bool
    {
        return $this->requiresConsent;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function isCustomerManageable(): bool
    {
        return $this->customerManageable;
    }

    public function isOfferAtSignup(): bool
    {
        return $this->offerAtSignup;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    /**
     * @return array<string, array{label?: string, description?: string}>|null keyed by language id
     */
    public function getLabels(): ?array
    {
        return $this->labels;
    }

    public function getConnection(): ?ConnectionEntity
    {
        return $this->connection;
    }
}
