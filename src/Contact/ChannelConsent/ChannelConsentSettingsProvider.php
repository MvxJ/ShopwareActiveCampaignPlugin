<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\ChannelConsent;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Connection\Cache\StorefrontCacheInvalidator;
use Mvx\ActiveCampaign\Connection\ConnectionModuleGate;
use Mvx\ActiveCampaign\Contact\Settings\ContactSettingsProvider;
use Mvx\ActiveCampaign\Form\Definition\FormConfig;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Reads and stores the SMS/WhatsApp consent settings of a connection (plain SQL). The feature is
 * active only while the connection sends phone numbers: with the data minimisation switch "phone"
 * off a consent without a number would be useless and misleading, so the feature is off too.
 */
final class ChannelConsentSettingsProvider implements ResetInterface
{
    /** @var array<string, ChannelConsentSettings> */
    private array $settings = [];

    public function __construct(
        private readonly Connection $connection,
        private readonly ContactSettingsProvider $contactSettings,
        private readonly ConnectionModuleGate $gate,
        private readonly ?StorefrontCacheInvalidator $storefrontCache = null,
    ) {
    }

    public function forConnection(string $connectionId): ChannelConsentSettings
    {
        if (isset($this->settings[$connectionId])) {
            return $this->settings[$connectionId];
        }
        $json = $this->connection->fetchOne('SELECT `channel_consent_settings` FROM `activecampaign_connection` WHERE `id` = ?', [Uuid::fromHexToBytes($connectionId)]);
        $data = \is_string($json) ? json_decode($json, true) : null;

        return $this->settings[$connectionId] = ChannelConsentSettings::fromArray(\is_array($data) ? $data : [])['settings'];
    }

    /**
     * Settings of an active feature, or null (switched off, or phone numbers are not sent).
     */
    public function active(string $connectionId): ?ChannelConsentSettings
    {
        $settings = $this->forConnection($connectionId);

        return $settings->enabled && $settings->channels !== [] && $this->phoneAllowed($connectionId) ? $settings : null;
    }

    /**
     * The contacts connection of the sales channel with active settings, or null.
     *
     * @return array{connectionId: string, settings: ChannelConsentSettings}|null
     */
    public function forSalesChannel(string $salesChannelId, Context $context): ?array
    {
        $connection = $this->gate->connectionFor(Module::Contacts, $salesChannelId, $context);
        $settings = $connection === null ? null : $this->active($connection->getId());

        return $connection === null || $settings === null ? null : ['connectionId' => $connection->getId(), 'settings' => $settings];
    }

    /**
     * SMS/WhatsApp channels a CMS form asks for and its connection offers.
     *
     * @return list<ConsentChannel>
     */
    public function formChannels(FormConfig $config): array
    {
        $channels = $config->consentChannels();
        $settings = $channels === [] ? null : $this->active($config->connectionId);

        return $settings === null ? [] : array_values(array_filter($channels, $settings->offers(...)));
    }

    public function phoneAllowed(string $connectionId): bool
    {
        return $this->contactSettings->forConnection($connectionId)->personalData->phone;
    }

    public function save(string $connectionId, ChannelConsentSettings $settings): void
    {
        $this->connection->executeStatement(
            'UPDATE `activecampaign_connection` SET `channel_consent_settings` = ? WHERE `id` = ?',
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
