<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Connection\Entity;

/**
 * What a bounce webhook does in Shopware: only record it on the remote contact, or additionally
 * unsubscribe the newsletter recipients of the address on a hard bounce.
 */
enum WebhookBounceAction: string
{
    case Record = 'record';
    case Unsubscribe = 'unsubscribe';
}
