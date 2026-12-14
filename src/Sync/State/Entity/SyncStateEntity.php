<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\State\Entity;

use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Mvx\ActiveCampaign\Sync\State\SyncStatus;
use Shopware\Core\Checkout\Customer\Aggregate\CustomerWishlistProduct\CustomerWishlistProductEntity;
use Shopware\Core\Checkout\Customer\CustomerEntity;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Content\Newsletter\Aggregate\NewsletterRecipient\NewsletterRecipientEntity;
use Shopware\Core\Content\Product\Aggregate\ProductReview\ProductReviewEntity;
use Shopware\Core\Content\Product\ProductEntity;
use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityIdTrait;

final class SyncStateEntity extends Entity
{
    use EntityIdTrait;

    protected string $connectionId = '';

    protected string $entityName = '';

    protected string $entityId = '';

    protected ?string $customerId = null;

    protected ?string $newsletterRecipientId = null;

    protected ?string $orderId = null;

    protected ?string $orderVersionId = null;

    protected ?string $productId = null;

    protected ?string $productVersionId = null;

    protected ?string $customerWishlistProductId = null;

    protected ?string $productReviewId = null;

    protected string $remoteType = '';

    protected ?string $remoteId = null;

    /** @var array<string, mixed>|null */
    protected ?array $remoteRefs = null;

    protected ?string $payloadHash = null;

    protected ?string $pendingHash = null;

    protected string $status = 'pending';

    protected int $attempts = 0;

    protected ?string $lastErrorCode = null;

    protected ?string $lastError = null;

    protected ?\DateTimeInterface $nextAttemptAt = null;

    protected ?\DateTimeInterface $queuedAt = null;

    protected ?\DateTimeInterface $syncedAt = null;

    protected ?ConnectionEntity $connection = null;

    protected ?CustomerEntity $customer = null;

    protected ?NewsletterRecipientEntity $newsletterRecipient = null;

    protected ?OrderEntity $order = null;

    protected ?ProductEntity $product = null;

    protected ?CustomerWishlistProductEntity $customerWishlistProduct = null;

    protected ?ProductReviewEntity $productReview = null;

    public function getConnectionId(): string
    {
        return $this->connectionId;
    }

    public function getEntity(): SyncEntity
    {
        return SyncEntity::from($this->entityName);
    }

    public function getEntityName(): string
    {
        return $this->entityName;
    }

    public function getEntityId(): string
    {
        return $this->entityId;
    }

    public function getCustomerId(): ?string
    {
        return $this->customerId;
    }

    public function getNewsletterRecipientId(): ?string
    {
        return $this->newsletterRecipientId;
    }

    public function getOrderId(): ?string
    {
        return $this->orderId;
    }

    public function getOrderVersionId(): ?string
    {
        return $this->orderVersionId;
    }

    public function getProductId(): ?string
    {
        return $this->productId;
    }

    public function getProductVersionId(): ?string
    {
        return $this->productVersionId;
    }

    public function getCustomerWishlistProductId(): ?string
    {
        return $this->customerWishlistProductId;
    }

    public function getProductReviewId(): ?string
    {
        return $this->productReviewId;
    }

    public function getRemoteType(): RemoteType
    {
        return RemoteType::from($this->remoteType);
    }

    public function getRemoteId(): ?string
    {
        return $this->remoteId;
    }

    /**
     * @return array<string, mixed>
     */
    public function getRemoteRefs(): array
    {
        return $this->remoteRefs ?? [];
    }

    public function getPayloadHash(): ?string
    {
        return $this->payloadHash;
    }

    public function getPendingHash(): ?string
    {
        return $this->pendingHash;
    }

    public function getStatus(): SyncStatus
    {
        return SyncStatus::from($this->status);
    }

    public function getAttempts(): int
    {
        return $this->attempts;
    }

    public function getLastErrorCode(): ?string
    {
        return $this->lastErrorCode;
    }

    public function getLastError(): ?string
    {
        return $this->lastError;
    }

    public function getNextAttemptAt(): ?\DateTimeInterface
    {
        return $this->nextAttemptAt;
    }

    public function getQueuedAt(): ?\DateTimeInterface
    {
        return $this->queuedAt;
    }

    public function getSyncedAt(): ?\DateTimeInterface
    {
        return $this->syncedAt;
    }

    public function getConnection(): ?ConnectionEntity
    {
        return $this->connection;
    }

    public function getCustomer(): ?CustomerEntity
    {
        return $this->customer;
    }

    public function getNewsletterRecipient(): ?NewsletterRecipientEntity
    {
        return $this->newsletterRecipient;
    }

    public function getOrder(): ?OrderEntity
    {
        return $this->order;
    }

    public function getProduct(): ?ProductEntity
    {
        return $this->product;
    }
}
