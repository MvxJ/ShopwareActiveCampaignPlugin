<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Webhook\Entity;

use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Shopware\Core\Checkout\Customer\CustomerEntity;
use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityIdTrait;

final class RemoteContactEntity extends Entity
{
    use EntityIdTrait;

    protected string $connectionId = '';

    protected string $remoteId = '';

    protected ?string $email = null;

    protected ?string $customerId = null;

    protected ?string $newsletterRecipientId = null;

    /** @var list<string>|null */
    protected ?array $tags = null;

    /** @var array<string, array{status: string, at: ?string, source: ?string}>|null */
    protected ?array $listStatuses = null;

    protected ?string $bounceType = null;

    protected ?\DateTimeInterface $bouncedAt = null;

    protected ?\DateTimeInterface $lastEventAt = null;

    protected ?ConnectionEntity $connection = null;

    protected ?CustomerEntity $customer = null;

    public function getConnectionId(): string
    {
        return $this->connectionId;
    }

    public function getRemoteId(): string
    {
        return $this->remoteId;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function getCustomerId(): ?string
    {
        return $this->customerId;
    }

    public function getNewsletterRecipientId(): ?string
    {
        return $this->newsletterRecipientId;
    }

    /**
     * @return list<string> tag names of the contact in ActiveCampaign
     */
    public function getTags(): array
    {
        return array_values(array_filter($this->tags ?? [], 'is_string'));
    }

    /**
     * @return array<string, array{status: string, at: ?string, source: ?string}> keyed by list id
     */
    public function getListStatuses(): array
    {
        return $this->listStatuses ?? [];
    }

    public function getBounceType(): ?string
    {
        return $this->bounceType;
    }

    public function getBouncedAt(): ?\DateTimeInterface
    {
        return $this->bouncedAt;
    }

    public function getLastEventAt(): ?\DateTimeInterface
    {
        return $this->lastEventAt;
    }

    public function getConnection(): ?ConnectionEntity
    {
        return $this->connection;
    }

    public function getCustomer(): ?CustomerEntity
    {
        return $this->customer;
    }
}
