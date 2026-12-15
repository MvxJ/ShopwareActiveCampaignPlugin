<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\Preference;

use Mvx\ActiveCampaign\Api\Resource\Contact\ListStatus;
use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Connection\ConnectionModuleGate;
use Mvx\ActiveCampaign\Contact\Consent\ListStatusPlanner;
use Mvx\ActiveCampaign\Contact\Consent\NewsletterConsent;
use Mvx\ActiveCampaign\Contact\Consent\RemoteOptOutGuard;
use Mvx\ActiveCampaign\Contact\Source\ContactRecord;
use Mvx\ActiveCampaign\Contact\Source\ContactRecordLoader;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Mvx\ActiveCampaign\Sync\State\SyncStateKey;
use Mvx\ActiveCampaign\Sync\State\SyncStateStore;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Core\System\SystemConfig\SystemConfigService;

/**
 * Preferences of the logged-in customer from local data only (no ActiveCampaign call on render:
 * webhooks and the login refresh keep the remote data fresh). A list is "syncing" when its planned
 * status differs from the status last sent (remoteRefs.lists of the contact's sync state).
 */
final readonly class PreferenceReader
{
    public function __construct(
        private ConnectionModuleGate $gate,
        private ContactRecordLoader $records,
        private ManageableListProvider $lists,
        private ListPreferenceStore $store,
        private ListStatusPlanner $planner,
        private RemoteOptOutGuard $optOutGuard,
        private SyncStateStore $states,
        private SystemConfigService $config,
    ) {
    }

    public function read(SalesChannelContext $context): CustomerPreferences
    {
        $customer = $context->getCustomer();
        $connection = $customer === null || $customer->getGuest()
            ? null
            : $this->gate->connectionFor(Module::Contacts, $context->getSalesChannelId(), $context->getContext());
        $record = $customer === null ? null : ($this->records->load(SyncEntity::Customer, [$customer->getId()])[$customer->getId()] ?? null);
        if ($connection === null || $record === null) {
            return CustomerPreferences::empty();
        }

        $connectionId = $connection->getId();
        $lists = $this->manageableLists($connectionId, $record, $context);
        if ($lists === []) {
            return new CustomerPreferences([], $record->newsletterStatus, $this->doubleOptIn($record));
        }

        $preferences = $this->store->forAddress($connectionId, $record->salesChannelId, $record->email);
        $blocked = $this->optOutGuard->blockedLists($connectionId, [$record->entityId])[$record->entityId] ?? [];
        $planned = $this->planner->plan($record, $connectionId, $blocked, $preferences);
        $sent = $this->states->find(new SyncStateKey(SyncEntity::Customer, $record->entityId, $connectionId, RemoteType::Contact))?->remoteRefs['lists'] ?? [];
        $sent = \is_array($sent) ? $sent : [];

        $result = [];
        foreach ($lists as $listId => $list) {
            $listId = (string) $listId;
            $status = $planned[$listId] ?? null;
            $sentStatus = $sent[$listId] ?? null;
            $result[] = [
                'listId' => $listId,
                'label' => $list->label,
                'description' => $list->description,
                'status' => match (true) {
                    $status === ListStatus::Active => CustomerPreferences::STATUS_SUBSCRIBED,
                    $status === null && ($preferences[$listId] ?? null) === ListPreferenceStatus::Subscribed => CustomerPreferences::STATUS_PENDING,
                    default => CustomerPreferences::STATUS_UNSUBSCRIBED,
                },
                'syncing' => $status !== null && (is_numeric($sentStatus) ? (int) $sentStatus : null) !== $status->value,
            ];
        }

        return new CustomerPreferences($result, $record->newsletterStatus, $this->doubleOptIn($record));
    }

    /**
     * @return array<array-key, ManageableList>
     */
    public function manageableLists(string $connectionId, ContactRecord $record, SalesChannelContext $context): array
    {
        return $this->lists->lists($connectionId, $record->salesChannelId, $record->languageId, $record->customerGroupId, true, $context->getLanguageId());
    }

    /**
     * Whether subscribing to a consent list sends Shopware's double opt-in mail to this customer.
     */
    public function doubleOptIn(ContactRecord $record): bool
    {
        return NewsletterConsent::fromStatus($record->newsletterStatus) !== NewsletterConsent::Granted
            && $this->config->getBool('core.newsletter.doubleOptInRegistered', $record->salesChannelId);
    }
}
