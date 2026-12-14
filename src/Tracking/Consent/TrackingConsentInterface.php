<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tracking\Consent;

/**
 * The visitor's consent to tracking (site tracking script and behavioural events). Owned by event
 * tracking; consent management (CMP options) extends it by decorating this service, so there is only
 * one decision in the plugin.
 *
 * Contract: answer for the current main request only; without a request (CLI, queue workers) or in
 * Store API / headless requests the consent is denied.
 */
interface TrackingConsentInterface
{
    public function isGranted(): bool;
}
