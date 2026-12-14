<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\CustomObject\Schema;

use Mvx\ActiveCampaign\Sync\Queue\AbstractOperationMessage;

/**
 * Creates or upgrades the ActiveCampaign schemas of the connection's enabled custom object types
 * (all enabled types when no keys are given).
 */
final readonly class ProvisionCustomObjectSchemaMessage extends AbstractOperationMessage
{
    /**
     * @param list<string> $typeKeys
     */
    public function __construct(
        string $connectionId,
        public array $typeKeys = [],
        int $attempt = 0,
    ) {
        parent::__construct($connectionId, $attempt);
    }

    public function withAttempt(int $attempt): static
    {
        return new static($this->connectionId, $this->typeKeys, $attempt);
    }
}
