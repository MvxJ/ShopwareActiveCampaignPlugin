<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\ProductAlert\Alert;

/**
 * pending: waits for the double opt-in; active: waits for the product; notified: the event was
 * sent (an alert is used once); expired: no event within the TTL; cancelled: by the person, the
 * merchant or an erasure.
 */
enum AlertStatus: string
{
    case Pending = 'pending';
    case Active = 'active';
    case Notified = 'notified';
    case Expired = 'expired';
    case Cancelled = 'cancelled';

    public function isOpen(): bool
    {
        return $this === self::Pending || $this === self::Active;
    }
}
