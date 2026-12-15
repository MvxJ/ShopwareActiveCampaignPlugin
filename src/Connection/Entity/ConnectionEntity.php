<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Connection\Entity;

use Mvx\ActiveCampaign\Api\ConnectionTest\AccountFeature;
use Mvx\ActiveCampaign\Api\ConnectionTest\FeatureAvailability;
use Mvx\ActiveCampaign\Config\BusinessEvent;
use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Mapping\Field\Entity\FieldMappingCollection;
use Mvx\ActiveCampaign\Mapping\MailingList\Entity\ListMappingCollection;
use Mvx\ActiveCampaign\Mapping\Tag\Entity\TagRuleCollection;
use Mvx\ActiveCampaign\Sync\State\Entity\SyncStateCollection;
use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityIdTrait;
use Shopware\Core\System\SalesChannel\SalesChannelCollection;

final class ConnectionEntity extends Entity
{
    use EntityIdTrait;

    protected string $name = '';

    protected bool $active = true;

    protected string $apiUrl = '';

    protected ?string $apiKeyHint = null;

    protected ?string $eventKeyHint = null;

    protected ?string $trackingAccountId = null;

    protected ?string $deepDataConnectionId = null;

    protected ?string $logoUrl = null;

    protected ?string $accountName = null;

    protected string $status = 'untested';

    protected ?\DateTimeInterface $lastTestedAt = null;

    protected ?string $lastTestError = null;

    /** @var array<string, string>|null */
    protected ?array $features = null;

    protected ?string $defaultListId = null;

    /** @var list<string>|null */
    protected ?array $defaultTags = null;

    protected string $doubleOptInMode = 'shopware';

    /** @var array<string, bool>|null */
    protected ?array $moduleToggles = null;

    /** @var array<string, bool>|null */
    protected ?array $eventToggles = null;

    protected bool $syncGuests = false;

    protected bool $contactNote = true;

    protected string $contactDeleteMode = 'delete';

    /** @var array<string, bool>|null */
    protected ?array $personalData = null;

    protected ?\DateTimeInterface $deepDataSince = null;

    protected bool $deepDataAdopted = false;

    protected ?\DateTimeInterface $unhealthySince = null;

    protected ?\DateTimeInterface $healthAlertedAt = null;

    protected string $ecomCancelledMode = 'zero';

    protected int $ecomImportMonths = ConnectionDefinition::DEFAULT_IMPORT_MONTHS;

    protected int $abandonedCartDelayMinutes = ConnectionDefinition::DEFAULT_CART_DELAY_MINUTES;

    protected int $abandonedCartMaxAgeDays = ConnectionDefinition::DEFAULT_CART_MAX_AGE_DAYS;

    protected int $abandonedCartLinkDays = ConnectionDefinition::DEFAULT_CART_LINK_DAYS;

    protected string $abandonedCartConsent = 'newsletter';

    protected ?\DateTimeInterface $fieldMappingChangedAt = null;

    protected ?\DateTimeInterface $tagRulesChangedAt = null;

    protected ?string $catalogSalesChannelId = null;

    /** @var list<string>|null */
    protected ?array $catalogCategoryIds = null;

    protected bool $catalogOnlyAvailable = false;

    protected ?\DateTimeInterface $catalogSettingsChangedAt = null;

    /** @var list<string>|null */
    protected ?array $customTrackingEvents = null;

    /** @var array<string, mixed>|null */
    protected ?array $trackingSetup = null;

    /** @var array<string, mixed>|null */
    protected ?array $webhookSetup = null;

    /** @var list<string>|null */
    protected ?array $webhookSubscribeSources = null;

    protected ?string $webhookBounceAction = null;

    protected ?bool $contactFormSync = null;

    protected ?string $contactFormTag = null;

    /** @var array<string, mixed>|null */
    protected ?array $crmSettings = null;

    /** @var array<string, mixed>|null */
    protected ?array $customObjectSettings = null;

    protected ?string $tagPrefix = null;

    /**
     * @var array<string, mixed>|null
     */
    protected ?array $eventTags = null;

    protected ?SalesChannelCollection $salesChannels = null;

    protected ?FieldMappingCollection $fieldMappings = null;

    protected ?ListMappingCollection $listMappings = null;

    protected ?TagRuleCollection $tagRules = null;

    protected ?SyncStateCollection $syncStates = null;

    public function getName(): string
    {
        return $this->name;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function getApiUrl(): string
    {
        return $this->apiUrl;
    }

    public function getApiKeyHint(): ?string
    {
        return $this->apiKeyHint;
    }

    public function hasApiKey(): bool
    {
        return $this->apiKeyHint !== null;
    }

    public function getEventKeyHint(): ?string
    {
        return $this->eventKeyHint;
    }

    public function getTrackingAccountId(): ?string
    {
        return $this->trackingAccountId;
    }

    public function getDeepDataConnectionId(): ?string
    {
        return $this->deepDataConnectionId;
    }

    public function getLogoUrl(): ?string
    {
        return $this->logoUrl;
    }

    public function getAccountName(): ?string
    {
        return $this->accountName;
    }

    public function getStatus(): ConnectionStatus
    {
        return ConnectionStatus::tryFrom($this->status) ?? ConnectionStatus::Untested;
    }

    public function getLastTestedAt(): ?\DateTimeInterface
    {
        return $this->lastTestedAt;
    }

    public function getLastTestError(): ?string
    {
        return $this->lastTestError;
    }

    public function feature(AccountFeature $feature): FeatureAvailability
    {
        return FeatureAvailability::tryFrom($this->features[$feature->value] ?? '') ?? FeatureAvailability::Unknown;
    }

    public function getDefaultListId(): ?string
    {
        return $this->defaultListId;
    }

    /**
     * @return list<string>
     */
    public function getDefaultTags(): array
    {
        return $this->defaultTags ?? [];
    }

    public function getDoubleOptInMode(): DoubleOptInMode
    {
        return DoubleOptInMode::tryFrom($this->doubleOptInMode) ?? DoubleOptInMode::Shopware;
    }

    /**
     * Per-connection switch of a module; a module without a stored value uses its default.
     */
    public function isModuleToggled(Module $module): bool
    {
        $value = $this->moduleToggles[$module->value] ?? null;

        return \is_bool($value) ? $value : $module->isEnabledByDefault();
    }

    /**
     * @return array<string, bool>
     */
    public function getModuleToggles(): array
    {
        return $this->moduleToggles ?? [];
    }

    /**
     * Per-connection switch of a business event; an event without a stored value uses its default.
     */
    public function isEventToggled(BusinessEvent $event): bool
    {
        $value = $this->eventToggles[$event->value] ?? null;

        return \is_bool($value) ? $value : $event->isEnabledByDefault();
    }

    /**
     * @return array<string, bool>
     */
    public function getEventToggles(): array
    {
        return $this->eventToggles ?? [];
    }

    public function isSyncGuests(): bool
    {
        return $this->syncGuests;
    }

    public function isContactNote(): bool
    {
        return $this->contactNote;
    }

    public function getContactDeleteMode(): ContactDeleteMode
    {
        return ContactDeleteMode::tryFrom($this->contactDeleteMode) ?? ContactDeleteMode::Delete;
    }

    public function getPersonalData(): PersonalDataOptions
    {
        return PersonalDataOptions::fromArray($this->personalData);
    }

    /**
     * Start of the live DeepData sync: orders placed before are historical (source 0).
     */
    public function getDeepDataSince(): ?\DateTimeInterface
    {
        return $this->deepDataSince;
    }

    /**
     * The DeepData connection was created by another integration and adopted by a migration
     * (IntegrationMigration): the plugin never deletes it.
     */
    public function isDeepDataAdopted(): bool
    {
        return $this->deepDataAdopted;
    }

    /**
     * Since when the connection has been failing (connection test or sync), see Health\ConnectionHealthMonitor.
     */
    public function getUnhealthySince(): ?\DateTimeInterface
    {
        return $this->unhealthySince;
    }

    public function getHealthAlertedAt(): ?\DateTimeInterface
    {
        return $this->healthAlertedAt;
    }

    public function getEcomCancelledMode(): EcomCancelledMode
    {
        return EcomCancelledMode::tryFrom($this->ecomCancelledMode) ?? EcomCancelledMode::Zero;
    }

    public function getEcomImportMonths(): int
    {
        return $this->ecomImportMonths;
    }

    public function getAbandonedCartDelayMinutes(): int
    {
        return $this->abandonedCartDelayMinutes;
    }

    public function getAbandonedCartMaxAgeDays(): int
    {
        return $this->abandonedCartMaxAgeDays;
    }

    public function getAbandonedCartLinkDays(): int
    {
        return $this->abandonedCartLinkDays;
    }

    public function getAbandonedCartConsent(): AbandonedCartConsent
    {
        return AbandonedCartConsent::tryFrom($this->abandonedCartConsent) ?? AbandonedCartConsent::Newsletter;
    }

    public function getSalesChannels(): ?SalesChannelCollection
    {
        return $this->salesChannels;
    }

    /**
     * Last change of the field mappings that has not been resynchronised or dismissed yet.
     */
    public function getFieldMappingChangedAt(): ?\DateTimeInterface
    {
        return $this->fieldMappingChangedAt;
    }

    public function getTagPrefix(): string
    {
        return $this->tagPrefix ?? '';
    }

    /**
     * @return array<string, mixed>
     */
    public function getEventTags(): array
    {
        return $this->eventTags ?? [];
    }

    /**
     * Last change of the tag rules or tag options that has not been re-checked or dismissed yet.
     */
    public function getTagRulesChangedAt(): ?\DateTimeInterface
    {
        return $this->tagRulesChangedAt;
    }

    /**
     * Sales channel whose language, currency, prices and URLs the product catalog uses; null: the
     * first assigned channel the product is visible in.
     */
    public function getCatalogSalesChannelId(): ?string
    {
        return $this->catalogSalesChannelId;
    }

    /**
     * @return list<string> categories (with their subcategories) the catalog is limited to; empty: all
     */
    public function getCatalogCategoryIds(): array
    {
        return array_values(array_filter($this->catalogCategoryIds ?? [], 'is_string'));
    }

    public function isCatalogOnlyAvailable(): bool
    {
        return $this->catalogOnlyAvailable;
    }

    /**
     * Last change of the catalog options that has not been resynchronised yet.
     */
    public function getCatalogSettingsChangedAt(): ?\DateTimeInterface
    {
        return $this->catalogSettingsChangedAt;
    }

    /**
     * @return list<string> custom event names the storefront may track (allowlist)
     */
    public function getCustomTrackingEvents(): array
    {
        return array_values(array_filter($this->customTrackingEvents ?? [], 'is_string'));
    }

    /**
     * Result of the last ActiveCampaign tracking setup (Tracking\Setup\TrackingSetupRefresher).
     *
     * @return array<string, mixed>
     */
    public function getTrackingSetup(): array
    {
        return $this->trackingSetup ?? [];
    }

    /**
     * CRM options as stored (read them through Crm\Settings\CrmSettingsProvider).
     *
     * @return array<string, mixed>
     */
    public function getCrmSettings(): array
    {
        return $this->crmSettings ?? [];
    }

    /**
     * Custom object type switches as stored (read them through CustomObject\Settings\CustomObjectSettingsProvider).
     *
     * @return array<string, mixed>
     */
    public function getCustomObjectSettings(): array
    {
        return $this->customObjectSettings ?? [];
    }

    /**
     * Result of the last webhook registration (Webhook\Setup\WebhookRegistrar).
     *
     * @return array<string, mixed>
     */
    public function getWebhookSetup(): array
    {
        return $this->webhookSetup ?? [];
    }

    /**
     * Webhook sources whose subscribe events grant newsletter consent in Shopware (default: public,
     * i.e. the contact subscribed on an ActiveCampaign form).
     *
     * @return list<string>
     */
    public function getWebhookSubscribeSources(): array
    {
        return $this->webhookSubscribeSources === null
            ? ['public']
            : array_values(array_filter($this->webhookSubscribeSources, 'is_string'));
    }

    public function getWebhookBounceAction(): WebhookBounceAction
    {
        return WebhookBounceAction::tryFrom((string) $this->webhookBounceAction) ?? WebhookBounceAction::Record;
    }

    /**
     * Whether the Shopware contact form is sent to ActiveCampaign (off by default).
     */
    public function isContactFormSync(): bool
    {
        return $this->contactFormSync === true;
    }

    /**
     * Tag of contacts from the Shopware contact form; null: the default tag.
     */
    public function getContactFormTag(): ?string
    {
        return $this->contactFormTag === null || trim($this->contactFormTag) === '' ? null : trim($this->contactFormTag);
    }

    /**
     * Account id for the site tracking script: the entered value, else the one read from the
     * tracking code of the account during the setup.
     */
    public function getSiteTrackingAccountId(): ?string
    {
        if ($this->trackingAccountId !== null && $this->trackingAccountId !== '') {
            return $this->trackingAccountId;
        }
        $derived = $this->trackingSetup['accountId'] ?? null;

        return \is_string($derived) && $derived !== '' ? $derived : null;
    }

    public function getFieldMappings(): ?FieldMappingCollection
    {
        return $this->fieldMappings;
    }

    public function getListMappings(): ?ListMappingCollection
    {
        return $this->listMappings;
    }

    public function getTagRules(): ?TagRuleCollection
    {
        return $this->tagRules;
    }

    public function getSyncStates(): ?SyncStateCollection
    {
        return $this->syncStates;
    }

    /**
     * Shopware requires a setter for associations that are not API aware.
     */
    public function setSyncStates(SyncStateCollection $syncStates): void
    {
        $this->syncStates = $syncStates;
    }
}
