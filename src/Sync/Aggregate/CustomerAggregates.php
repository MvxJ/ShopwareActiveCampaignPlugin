<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\Aggregate;

/**
 * Order statistics of a customer (orders of the connection's sales channels, live version, not
 * cancelled). Money in integer cents of the default currency. Exposed to payload builders as the
 * `aggregate.*` sources of field mappings (SourceType::Aggregate), so they are part of the hash.
 */
final readonly class CustomerAggregates
{
    public function __construct(
        public int $orderCount = 0,
        public int $lifetimeValue = 0,
        public int $averageOrderValue = 0,
        public ?\DateTimeImmutable $lastOrderDate = null,
        public ?string $favouriteCategoryId = null,
        public ?string $favouriteCategoryName = null,
    ) {
    }

    /**
     * Values keyed by aggregate source path (`aggregate.<key>`); the date in ATOM format (UTC).
     *
     * @return array{orderCount: int, lifetimeValue: int, averageOrderValue: int, lastOrderDate: string|null, favouriteCategoryId: string|null, favouriteCategoryName: string|null}
     */
    public function toArray(): array
    {
        return [
            'orderCount' => $this->orderCount,
            'lifetimeValue' => $this->lifetimeValue,
            'averageOrderValue' => $this->averageOrderValue,
            'lastOrderDate' => $this->lastOrderDate?->setTimezone(new \DateTimeZone('UTC'))->format(\DateTimeInterface::ATOM),
            'favouriteCategoryId' => $this->favouriteCategoryId,
            'favouriteCategoryName' => $this->favouriteCategoryName,
        ];
    }
}
