<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Subscriber\BusinessEvent;

use Mvx\ActiveCampaign\Config\BusinessEvent;
use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Mvx\ActiveCampaign\Tracking\Consent\TrackingConsentInterface;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;

/**
 * Decides whether a business event is passed on: the sales channel has a usable connection, the
 * event is switched on there and the event happened in the live version (admin order edits work
 * in a draft version until they are saved). Behavioural events additionally need the visitor's
 * tracking consent. Module checks are left to each reaction.
 */
final readonly class BusinessEventGate
{
    public function __construct(
        private ConnectionResolver $connectionResolver,
        private TrackingConsentInterface $consent,
    ) {
    }

    public function connectionFor(BusinessEvent $event, string $salesChannelId, Context $context): ?ConnectionEntity
    {
        if ($salesChannelId === '' || $context->getVersionId() !== Defaults::LIVE_VERSION) {
            return null;
        }

        if ($event->requiresTrackingConsent() && !$this->consent->isGranted()) {
            return null;
        }

        $connection = $this->connectionResolver->forSalesChannel(strtolower($salesChannelId), $context);

        return $connection !== null && $connection->isEventToggled($event) ? $connection : null;
    }
}
