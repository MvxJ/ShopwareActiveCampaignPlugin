<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Flow\Dispatch;

/**
 * The contact a flow action works on: e-mail and sales channel of the order or customer, the
 * ActiveCampaign contact and connection when the trigger carried them. Ids are hex.
 */
final readonly class FlowTarget
{
    public function __construct(
        public string $email,
        public string $salesChannelId,
        public ?int $contactId = null,
        public ?string $connectionId = null,
    ) {
    }
}
