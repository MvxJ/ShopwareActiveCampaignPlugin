<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Ecom\Product;

use Mvx\ActiveCampaign\Sync\Queue\AbstractOperationMessage;

/**
 * Hides deleted products in the catalog of a connection (isDeleted, isVisible false). Carries the
 * product ids (storePrimaryId) and the DeepData connection id read before the delete.
 */
final readonly class DeleteProductsMessage extends AbstractOperationMessage
{
    public const MAX_IDS = 50;

    /**
     * @param list<string> $productIds
     */
    public function __construct(
        string $connectionId,
        public array $productIds,
        public int $legacyConnectionId,
        int $attempt = 0,
    ) {
        parent::__construct($connectionId, $attempt);
    }

    public function withAttempt(int $attempt): static
    {
        return new static($this->connectionId, $this->productIds, $this->legacyConnectionId, $attempt);
    }
}
