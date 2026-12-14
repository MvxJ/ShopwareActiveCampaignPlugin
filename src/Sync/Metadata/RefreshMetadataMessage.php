<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\Metadata;

use Mvx\ActiveCampaign\Sync\Queue\AbstractOperationMessage;

final readonly class RefreshMetadataMessage extends AbstractOperationMessage
{
    public function withAttempt(int $attempt): static
    {
        return new static($this->connectionId, $attempt);
    }
}
