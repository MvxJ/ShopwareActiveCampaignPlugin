<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Mapping\Field\Defaults;

use Mvx\ActiveCampaign\Sync\Queue\AbstractOperationMessage;

/**
 * Creates the default field mappings of a new connection (DefaultFieldMappingCreator).
 */
final readonly class CreateDefaultFieldMappingsMessage extends AbstractOperationMessage
{
    public function withAttempt(int $attempt): static
    {
        return new static($this->connectionId, $attempt);
    }
}
