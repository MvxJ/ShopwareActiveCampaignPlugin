<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Ecom\Cart;

use Mvx\ActiveCampaign\Sync\Queue\AbstractOperationMessage;

/**
 * Sends abandoned carts (up to 50 cart ids of one connection) as e-commerce orders with
 * externalcheckoutid and abandonedDate. Queued by the cart scan; the cart rows carry the state.
 */
final readonly class SyncCartMessage extends AbstractOperationMessage
{
    public const MAX_IDS = 50;

    /**
     * @param list<string> $cartIds hex ids
     */
    public function __construct(
        string $connectionId,
        public array $cartIds,
        int $attempt = 0,
    ) {
        parent::__construct($connectionId, $attempt);
    }

    public function withAttempt(int $attempt): static
    {
        return new static($this->connectionId, $this->cartIds, $attempt);
    }
}
