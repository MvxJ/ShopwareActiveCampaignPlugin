<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Coupon\Campaign;

/**
 * A coupon campaign of a connection: a Shopware promotion with individual codes whose codes are
 * given to ActiveCampaign contacts and written into one ActiveCampaign field.
 */
final readonly class CouponCampaign
{
    public function __construct(
        public string $id,
        public string $connectionId,
        public string $key,
        public string $name,
        public ?string $promotionId,
        public ?int $fieldId,
        public ?string $fieldPerstag,
        public int $lowWatermark,
        public int $refillBatch,
        public ?int $maxCodes,
        public ?int $codeTtlDays,
        public ?string $redeemedTag,
        public bool $trackRedeemed,
        public bool $active,
        public CampaignStatus $status,
        public ?string $statusReason,
        public ?\DateTimeImmutable $checkedAt,
    ) {
    }

    /**
     * Tag added to the contact when its code is used in an order (the configured one or the default).
     */
    public function redeemedTag(): string
    {
        return $this->redeemedTag ?? CampaignKey::defaultRedeemedTag($this->key);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'connectionId' => $this->connectionId,
            'key' => $this->key,
            'name' => $this->name,
            'promotionId' => $this->promotionId,
            'fieldId' => $this->fieldId,
            'fieldPerstag' => $this->fieldPerstag,
            'lowWatermark' => $this->lowWatermark,
            'refillBatch' => $this->refillBatch,
            'maxCodes' => $this->maxCodes,
            'codeTtlDays' => $this->codeTtlDays,
            'redeemedTag' => $this->redeemedTag,
            'effectiveRedeemedTag' => $this->redeemedTag(),
            'trackRedeemed' => $this->trackRedeemed,
            'active' => $this->active,
            'status' => $this->status->value,
            'statusReason' => $this->statusReason,
            'checkedAt' => $this->checkedAt?->format(\DATE_ATOM),
        ];
    }
}
