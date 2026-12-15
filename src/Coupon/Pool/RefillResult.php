<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Coupon\Pool;

use Mvx\ActiveCampaign\Coupon\Campaign\CampaignStatus;

final readonly class RefillResult
{
    public function __construct(
        public CampaignStatus $status,
        public ?string $reason,
        public int $added,
        public int $free,
        public int $total,
    ) {
    }

    /**
     * @return array{status: string, reason: ?string, added: int, free: int, total: int}
     */
    public function toArray(): array
    {
        return ['status' => $this->status->value, 'reason' => $this->reason, 'added' => $this->added, 'free' => $this->free, 'total' => $this->total];
    }
}
