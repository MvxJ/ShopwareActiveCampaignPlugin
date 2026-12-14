<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Ecom\Settings;

use Mvx\ActiveCampaign\Connection\Entity\AbandonedCartConsent;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionDefinition;
use Mvx\ActiveCampaign\Connection\Entity\EcomCancelledMode;

/**
 * E-commerce options of one connection, read by its id.
 */
final readonly class EcomSettings
{
    public function __construct(
        public ?int $deepDataConnectionId = null,
        public ?\DateTimeImmutable $deepDataSince = null,
        public EcomCancelledMode $cancelledMode = EcomCancelledMode::Zero,
        public int $importMonths = ConnectionDefinition::DEFAULT_IMPORT_MONTHS,
        public int $cartDelayMinutes = ConnectionDefinition::DEFAULT_CART_DELAY_MINUTES,
        public int $cartMaxAgeDays = ConnectionDefinition::DEFAULT_CART_MAX_AGE_DAYS,
        public int $cartLinkDays = ConnectionDefinition::DEFAULT_CART_LINK_DAYS,
        public AbandonedCartConsent $cartConsent = AbandonedCartConsent::Newsletter,
    ) {
    }

    /**
     * Orders placed before the start of the live sync are historical (source 0, no automations).
     */
    public function isHistorical(\DateTimeImmutable $orderDate): bool
    {
        return $this->deepDataSince !== null && $orderDate < $this->deepDataSince;
    }

    /**
     * Historical orders older than the import window (months before the start of the live sync) are
     * not sent. The window is relative to a fixed date, so a payload never changes with time.
     */
    public function isBeforeImportWindow(\DateTimeImmutable $orderDate): bool
    {
        if ($this->importMonths === 0 || $this->deepDataSince === null) {
            return false;
        }

        return $orderDate < $this->deepDataSince->modify('-' . $this->importMonths . ' months');
    }
}
