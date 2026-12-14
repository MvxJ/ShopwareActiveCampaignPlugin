<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Mapping\MailingList;

/**
 * Whom a list mapping applies to: newsletter recipients, customers or both.
 */
enum ListAudience: string
{
    case Newsletter = 'newsletter';
    case Customer = 'customer';
    case Any = 'any';

    public function matches(self $requested): bool
    {
        return $this === self::Any || $this === $requested;
    }
}
