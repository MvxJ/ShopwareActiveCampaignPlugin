<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Connection\Entity;

/**
 * Who sends the double opt-in e-mail for newsletter subscriptions of a connection.
 */
enum DoubleOptInMode: string
{
    case Shopware = 'shopware';
    case ActiveCampaign = 'activecampaign';
    case None = 'none';
}
