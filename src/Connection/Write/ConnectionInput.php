<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Connection\Write;

use Mvx\ActiveCampaign\Config\BusinessEvent;
use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Config\TagName;
use Mvx\ActiveCampaign\Connection\Entity\AbandonedCartConsent;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionDefinition;
use Mvx\ActiveCampaign\Connection\Entity\ContactDeleteMode;
use Mvx\ActiveCampaign\Connection\Entity\DoubleOptInMode;
use Mvx\ActiveCampaign\Connection\Entity\EcomCancelledMode;
use Mvx\ActiveCampaign\Connection\Entity\PersonalDataOptions;
use Mvx\ActiveCampaign\Connection\Entity\WebhookBounceAction;
use Mvx\ActiveCampaign\Connection\Exception\ConnectionException;
use Mvx\ActiveCampaign\Crm\Settings\CrmSettings;
use Mvx\ActiveCampaign\CustomObject\Settings\CustomObjectSettings;
use Mvx\ActiveCampaign\Tracking\Event\CustomEventName;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Data of the "save connection" action. A null API key or event key keeps the stored value.
 */
final readonly class ConnectionInput
{
    public const MAX_CATALOG_CATEGORIES = 100;

    /** Webhook sources of ActiveCampaign that may grant newsletter consent with a subscribe event. */
    public const WEBHOOK_SUBSCRIBE_SOURCES = ['public', 'admin', 'system'];

    /**
     * @param list<string> $salesChannelIds
     * @param list<string> $defaultTags
     * @param array<string, bool> $moduleToggles
     * @param array<string, bool> $eventToggles
     * @param list<string> $catalogCategoryIds
     * @param list<string> $customTrackingEvents
     * @param list<string> $webhookSubscribeSources
     */
    public function __construct(
        public ?string $id,
        public string $name,
        public bool $active,
        public string $apiUrl,
        #[\SensitiveParameter]
        public ?string $apiKey = null,
        #[\SensitiveParameter]
        public ?string $eventKey = null,
        public ?string $trackingAccountId = null,
        public array $salesChannelIds = [],
        public ?string $defaultListId = null,
        public array $defaultTags = [],
        public DoubleOptInMode $doubleOptInMode = DoubleOptInMode::Shopware,
        public array $moduleToggles = [],
        public ?string $logoUrl = null,
        public array $eventToggles = [],
        public bool $syncGuests = false,
        public bool $contactNote = true,
        public ContactDeleteMode $contactDeleteMode = ContactDeleteMode::Delete,
        public PersonalDataOptions $personalData = new PersonalDataOptions(),
        public EcomCancelledMode $ecomCancelledMode = EcomCancelledMode::Zero,
        public int $ecomImportMonths = ConnectionDefinition::DEFAULT_IMPORT_MONTHS,
        public int $abandonedCartDelayMinutes = ConnectionDefinition::DEFAULT_CART_DELAY_MINUTES,
        public int $abandonedCartMaxAgeDays = ConnectionDefinition::DEFAULT_CART_MAX_AGE_DAYS,
        public int $abandonedCartLinkDays = ConnectionDefinition::DEFAULT_CART_LINK_DAYS,
        public AbandonedCartConsent $abandonedCartConsent = AbandonedCartConsent::Newsletter,
        public ?string $catalogSalesChannelId = null,
        public array $catalogCategoryIds = [],
        public bool $catalogOnlyAvailable = false,
        public array $customTrackingEvents = [],
        public array $webhookSubscribeSources = ['public'],
        public WebhookBounceAction $webhookBounceAction = WebhookBounceAction::Record,
        public bool $contactFormSync = false,
        public ?string $contactFormTag = null,
        public ?CrmSettings $crmSettings = null,
        public ?CustomObjectSettings $customObjectSettings = null,
    ) {
    }

    /**
     * Options whose change needs a resync of the product catalog.
     *
     * @return array{catalogSalesChannelId: ?string, catalogCategoryIds: list<string>, catalogOnlyAvailable: bool}
     */
    public function catalogSettings(): array
    {
        $categoryIds = $this->catalogCategoryIds;
        sort($categoryIds);

        return [
            'catalogSalesChannelId' => $this->catalogSalesChannelId,
            'catalogCategoryIds' => $categoryIds,
            'catalogOnlyAvailable' => $this->catalogOnlyAvailable,
        ];
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $id = self::optionalString($data, 'id');
        $id = $id === null ? null : strtolower($id);
        if ($id !== null && !Uuid::isValid($id)) {
            throw ConnectionException::invalidInput('id', 'not a valid id');
        }

        $name = self::optionalString($data, 'name');
        if ($name === null) {
            throw ConnectionException::invalidInput('name', 'must not be empty');
        }

        $salesChannelIds = array_map(strtolower(...), self::stringList($data, 'salesChannelIds'));
        foreach ($salesChannelIds as $salesChannelId) {
            if (!Uuid::isValid($salesChannelId)) {
                throw ConnectionException::invalidInput('salesChannelIds', 'contains an invalid id');
            }
        }

        $mode = DoubleOptInMode::tryFrom(self::optionalString($data, 'doubleOptInMode') ?? DoubleOptInMode::Shopware->value)
            ?? throw ConnectionException::invalidInput('doubleOptInMode', 'unknown mode');
        if ($mode === DoubleOptInMode::ActiveCampaign) {
            // reserved: double opt-in sent by ActiveCampaign is not available yet
            throw ConnectionException::invalidInput('doubleOptInMode', 'not available');
        }
        $deleteMode = ContactDeleteMode::tryFrom(self::optionalString($data, 'contactDeleteMode') ?? ContactDeleteMode::Delete->value)
            ?? throw ConnectionException::invalidInput('contactDeleteMode', 'unknown mode');

        $cancelledMode = EcomCancelledMode::tryFrom(self::optionalString($data, 'ecomCancelledMode') ?? EcomCancelledMode::Zero->value)
            ?? throw ConnectionException::invalidInput('ecomCancelledMode', 'unknown mode');
        $cartConsent = AbandonedCartConsent::tryFrom(self::optionalString($data, 'abandonedCartConsent') ?? AbandonedCartConsent::Newsletter->value)
            ?? throw ConnectionException::invalidInput('abandonedCartConsent', 'unknown option');

        $catalogChannel = self::optionalString($data, 'catalogSalesChannelId');
        $catalogChannel = $catalogChannel === null ? null : strtolower($catalogChannel);
        if ($catalogChannel !== null && !\in_array($catalogChannel, $salesChannelIds, true)) {
            throw ConnectionException::invalidInput('catalogSalesChannelId', 'must be one of the assigned sales channels');
        }
        $categoryIds = array_values(array_unique(array_map(strtolower(...), self::stringList($data, 'catalogCategoryIds'))));
        foreach ($categoryIds as $categoryId) {
            if (!Uuid::isValid($categoryId)) {
                throw ConnectionException::invalidInput('catalogCategoryIds', 'contains an invalid id');
            }
        }
        if (\count($categoryIds) > self::MAX_CATALOG_CATEGORIES) {
            throw ConnectionException::invalidInput('catalogCategoryIds', \sprintf('at most %d categories', self::MAX_CATALOG_CATEGORIES));
        }

        $customEvents = [];
        foreach (self::stringList($data, 'customTrackingEvents') as $name) {
            $customEvents[] = CustomEventName::normalize($name)
                ?? throw ConnectionException::invalidInput('customTrackingEvents', 'names may only contain a-z, 0-9 and _ (at most 32 characters) and must not be a name of the event catalog');
        }
        $customEvents = array_values(array_unique($customEvents));
        if (\count($customEvents) > CustomEventName::MAX_EVENTS) {
            throw ConnectionException::invalidInput('customTrackingEvents', \sprintf('at most %d events', CustomEventName::MAX_EVENTS));
        }

        $subscribeSources = \array_key_exists('webhookSubscribeSources', $data) && $data['webhookSubscribeSources'] !== null
            ? array_values(array_unique(self::stringList($data, 'webhookSubscribeSources')))
            : ['public'];
        if (array_diff($subscribeSources, self::WEBHOOK_SUBSCRIBE_SOURCES) !== []) {
            throw ConnectionException::invalidInput('webhookSubscribeSources', 'allowed sources: ' . implode(', ', self::WEBHOOK_SUBSCRIBE_SOURCES));
        }
        $bounceAction = WebhookBounceAction::tryFrom(self::optionalString($data, 'webhookBounceAction') ?? WebhookBounceAction::Record->value)
            ?? throw ConnectionException::invalidInput('webhookBounceAction', 'unknown action');

        $contactFormTag = self::optionalString($data, 'contactFormTag');
        if ($contactFormTag !== null && TagName::error($contactFormTag) !== null) {
            throw ConnectionException::invalidInput('contactFormTag', (string) TagName::error($contactFormTag));
        }

        $crmSettings = null;
        if (\is_array($data['crmSettings'] ?? null)) {
            ['settings' => $crmSettings, 'errors' => $crmErrors] = CrmSettings::fromArray($data['crmSettings']);
            if ($crmErrors !== []) {
                throw ConnectionException::invalidInput('crmSettings', implode(' ', $crmErrors));
            }
        }
        $customObjectSettings = null;
        if (\is_array($data['customObjectSettings'] ?? null)) {
            ['settings' => $customObjectSettings, 'errors' => $customObjectErrors] = CustomObjectSettings::fromArray($data['customObjectSettings']);
            if ($customObjectErrors !== []) {
                throw ConnectionException::invalidInput('customObjectSettings', implode(' ', $customObjectErrors));
            }
        }
        $logoUrl = self::optionalString($data, 'logoUrl');
        if ($logoUrl !== null && (filter_var($logoUrl, \FILTER_VALIDATE_URL) === false || !str_starts_with($logoUrl, 'https://'))) {
            throw ConnectionException::invalidInput('logoUrl', 'must be an https URL');
        }

        return new self(
            $id,
            mb_substr($name, 0, 255),
            !\array_key_exists('active', $data) || filter_var($data['active'], \FILTER_VALIDATE_BOOL),
            self::optionalString($data, 'apiUrl') ?? '',
            self::optionalString($data, 'apiKey'),
            self::optionalString($data, 'eventKey'),
            self::optionalString($data, 'trackingAccountId'),
            array_values(array_unique($salesChannelIds)),
            self::optionalString($data, 'defaultListId'),
            array_values(array_unique(self::stringList($data, 'defaultTags'))),
            $mode,
            self::toggles($data, 'moduleToggles', static fn (string $name): bool => Module::tryFrom($name) !== null),
            $logoUrl,
            self::toggles($data, 'eventToggles', static fn (string $name): bool => BusinessEvent::tryFrom($name) !== null),
            self::bool($data, 'syncGuests', false),
            self::bool($data, 'contactNote', true),
            $deleteMode,
            PersonalDataOptions::fromArray(\is_array($data['personalData'] ?? null) ? $data['personalData'] : null),
            $cancelledMode,
            self::int($data, 'ecomImportMonths', ConnectionDefinition::DEFAULT_IMPORT_MONTHS),
            self::int($data, 'abandonedCartDelayMinutes', ConnectionDefinition::DEFAULT_CART_DELAY_MINUTES),
            self::int($data, 'abandonedCartMaxAgeDays', ConnectionDefinition::DEFAULT_CART_MAX_AGE_DAYS),
            self::int($data, 'abandonedCartLinkDays', ConnectionDefinition::DEFAULT_CART_LINK_DAYS),
            $cartConsent,
            $catalogChannel,
            $categoryIds,
            self::bool($data, 'catalogOnlyAvailable', false),
            $customEvents,
            $subscribeSources,
            $bounceAction,
            self::bool($data, 'contactFormSync', false),
            $contactFormTag,
            $crmSettings,
            $customObjectSettings,
        );
    }

    /**
     * @param array<mixed> $data
     */
    private static function int(array $data, string $key, int $default): int
    {
        $value = $data[$key] ?? null;
        if ($value === null || $value === '') {
            return $default;
        }
        [$min, $max] = ConnectionDefinition::LIMITS[$key];
        $int = filter_var($value, \FILTER_VALIDATE_INT);
        if ($int === false || $int < $min || $int > $max) {
            throw ConnectionException::invalidInput($key, \sprintf('must be a number from %d to %d', $min, $max));
        }

        return $int;
    }

    /**
     * @param array<mixed> $data
     */
    private static function bool(array $data, string $key, bool $default): bool
    {
        if (!\array_key_exists($key, $data) || $data[$key] === null) {
            return $default;
        }

        return filter_var($data[$key], \FILTER_VALIDATE_BOOL);
    }

    /**
     * @param array<mixed> $data
     */
    private static function optionalString(array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;
        if ($value === null) {
            return null;
        }

        if (!\is_string($value) && !\is_int($value)) {
            throw ConnectionException::invalidInput($key, 'must be a string');
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    /**
     * @param array<mixed> $data
     *
     * @return list<string>
     */
    private static function stringList(array $data, string $key): array
    {
        $value = $data[$key] ?? [];
        if (!\is_array($value)) {
            throw ConnectionException::invalidInput($key, 'must be a list');
        }

        $list = [];
        foreach ($value as $item) {
            if (!\is_string($item) || trim($item) === '') {
                throw ConnectionException::invalidInput($key, 'must contain strings only');
            }
            $list[] = trim($item);
        }

        return $list;
    }

    /**
     * @param array<mixed>           $data
     * @param \Closure(string): bool $known
     *
     * @return array<string, bool>
     */
    private static function toggles(array $data, string $key, \Closure $known): array
    {
        $value = $data[$key] ?? [];
        if (!\is_array($value)) {
            throw ConnectionException::invalidInput($key, 'must be an object');
        }

        $toggles = [];
        foreach ($value as $name => $enabled) {
            if (!\is_string($name) || !$known($name) || !\is_bool($enabled)) {
                throw ConnectionException::invalidInput($key, 'unknown name or non-boolean value');
            }
            $toggles[$name] = $enabled;
        }

        return $toggles;
    }
}
