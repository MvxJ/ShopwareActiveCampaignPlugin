<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\Queue;

/**
 * Stateless operation of a connection without a sync state row (tracking events, carts, deletes,
 * metadata refresh). Failures are retried by Engine\OperationRetrier with a new message that carries
 * the next attempt number. Concrete messages are added by the modules that own them.
 */
abstract readonly class AbstractOperationMessage implements ActiveCampaignMessageInterface
{
    public function __construct(
        public string $connectionId,
        public int $attempt = 0,
    ) {
    }

    abstract public function withAttempt(int $attempt): static;
}
