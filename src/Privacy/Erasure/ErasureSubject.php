<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Privacy\Erasure;

/**
 * The person whose data is erased or exported: the normalised e-mail addresses and the hex ids of the
 * Shopware records that belong to them (customers, newsletter recipients, orders).
 */
final readonly class ErasureSubject
{
    /**
     * @param list<string> $emails
     * @param list<string> $customerIds
     * @param list<string> $recipientIds
     * @param list<string> $orderIds
     */
    public function __construct(
        public array $emails,
        public array $customerIds = [],
        public array $recipientIds = [],
        public array $orderIds = [],
    ) {
    }

    public function isEmpty(): bool
    {
        return $this->emails === [] && $this->customerIds === [] && $this->recipientIds === [] && $this->orderIds === [];
    }

    /**
     * Hex ids of all records, for tables keyed by entity id.
     *
     * @return list<string>
     */
    public function entityIds(): array
    {
        return array_values(array_unique([...$this->customerIds, ...$this->recipientIds, ...$this->orderIds]));
    }
}
