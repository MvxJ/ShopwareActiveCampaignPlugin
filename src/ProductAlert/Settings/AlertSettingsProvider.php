<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\ProductAlert\Settings;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Connection\Cache\StorefrontCacheInvalidator;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Reads and stores the alert settings of a connection (plain SQL; the storefront pages show the
 * alert form per these settings, so a save invalidates them).
 */
final class AlertSettingsProvider implements ResetInterface
{
    /** @var array<string, AlertSettings> */
    private array $settings = [];

    public function __construct(
        private readonly Connection $connection,
        private readonly ?StorefrontCacheInvalidator $storefrontCache = null,
    ) {
    }

    public function forConnection(string $connectionId): AlertSettings
    {
        if (isset($this->settings[$connectionId])) {
            return $this->settings[$connectionId];
        }
        $json = $this->connection->fetchOne('SELECT `product_alert_settings` FROM `activecampaign_connection` WHERE `id` = ?', [Uuid::fromHexToBytes($connectionId)]);
        $data = \is_string($json) ? json_decode($json, true) : null;

        return $this->settings[$connectionId] = AlertSettings::fromArray(\is_array($data) ? $data : [])['settings'];
    }

    /**
     * Connections that notify wishlists about price drops.
     *
     * @return list<string>
     */
    public function wishlistConnections(): array
    {
        $ids = [];
        foreach ($this->connection->fetchAllKeyValue('SELECT LOWER(HEX(`id`)), `product_alert_settings` FROM `activecampaign_connection` WHERE `product_alert_settings` IS NOT NULL') as $id => $json) {
            $data = \is_string($json) ? json_decode($json, true) : null;
            $settings = AlertSettings::fromArray(\is_array($data) ? $data : [])['settings'];
            if ($settings->wishlistPriceDrop && $settings->priceDrop) {
                $ids[] = (string) $id;
            }
        }

        return $ids;
    }

    public function save(string $connectionId, AlertSettings $settings): void
    {
        $this->connection->executeStatement(
            'UPDATE `activecampaign_connection` SET `product_alert_settings` = ? WHERE `id` = ?',
            [json_encode($settings->toArray(), \JSON_THROW_ON_ERROR), Uuid::fromHexToBytes($connectionId)],
        );
        $this->settings[$connectionId] = $settings;
        $this->storefrontCache?->invalidate();
    }

    public function reset(): void
    {
        $this->settings = [];
    }
}
