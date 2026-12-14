<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Webhook\Inbound;

/**
 * Shopware records of an ActiveCampaign contact within the sales channels of a connection. Ids are
 * hex.
 */
final readonly class InboundContact
{
    /**
     * @param list<string>                                                                                                $customerIds
     * @param list<array{id: string, salesChannelId: string, languageId: ?string, status: ?string, customerGroupId: ?string}> $recipients
     */
    public function __construct(
        public string $email,
        public array $customerIds,
        public array $recipients,
    ) {
    }

    /**
     * @return list<string>
     */
    public function recipientIds(): array
    {
        return array_column($this->recipients, 'id');
    }

    public function isEmpty(): bool
    {
        return $this->customerIds === [] && $this->recipients === [];
    }
}
