<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Mapping\Field;

enum MappingDirection: string
{
    /** Shopware to ActiveCampaign */
    case Out = 'out';
    /** ActiveCampaign to Shopware (webhooks) */
    case In = 'in';
    case Both = 'both';

    public function includesOut(): bool
    {
        return $this !== self::In;
    }

    public function includesIn(): bool
    {
        return $this !== self::Out;
    }

    public function includes(self $direction): bool
    {
        return match ($direction) {
            self::Out => $this->includesOut(),
            self::In => $this->includesIn(),
            self::Both => $this === self::Both,
        };
    }
}
