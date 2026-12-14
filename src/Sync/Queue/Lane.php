<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\Queue;

enum Lane: string
{
    case Live = 'live';
    case Bulk = 'bulk';

    public function transport(): string
    {
        return match ($this) {
            self::Live => QueueName::LIVE,
            self::Bulk => QueueName::BULK,
        };
    }
}
