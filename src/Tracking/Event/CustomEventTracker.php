<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tracking\Event;

use Mvx\ActiveCampaign\Tracking\Consent\TrackingConsentInterface;
use Shopware\Core\System\SalesChannel\SalesChannelContext;

/**
 * Custom events of the storefront beacon and the Store API: logged-in customer, visitor consent
 * (TrackingConsentInterface: cookie or context token), the connection's allowlist, then the
 * caller's throttle and EventTracker.
 */
final readonly class CustomEventTracker
{
    public function __construct(
        private EventTracker $tracker,
        private TrackingConsentInterface $consent,
    ) {
    }

    /**
     * @param callable(string): bool $allow throttle of the caller, gets a key of the event
     */
    public function track(SalesChannelContext $context, mixed $name, mixed $data, callable $allow): bool
    {
        $customer = $context->getCustomer();
        $name = \is_string($name) ? CustomEventName::normalize($name) : null;
        if ($customer === null || $name === null || !$this->consent->isGranted()) {
            return false;
        }

        $connection = $this->tracker->connectionFor($context->getSalesChannelId(), $context->getContext());
        if ($connection === null || !\in_array($name, $connection->getCustomTrackingEvents(), true)) {
            return false;
        }

        $data = \is_string($data) ? EventDataBuilder::truncate($data) : null;

        return $allow('custom:' . $name . ':' . $data)
            && $this->tracker->track($context->getSalesChannelId(), $connection->getId(), $name, $customer->getEmail(), $data, $context->getContext());
    }
}
