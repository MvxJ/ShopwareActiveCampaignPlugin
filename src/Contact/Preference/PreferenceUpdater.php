<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\Preference;

use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Connection\ConnectionModuleGate;
use Mvx\ActiveCampaign\Contact\Consent\NewsletterConsent;
use Mvx\ActiveCampaign\Contact\Source\ContactRecord;
use Mvx\ActiveCampaign\Contact\Source\ContactRecordLoader;
use Mvx\ActiveCampaign\Ecom\Url\StorefrontUrlResolver;
use Mvx\ActiveCampaign\Indexer\RecordChangeProcessor;
use Mvx\ActiveCampaign\Sync\Queue\Lane;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Shopware\Core\Content\Newsletter\Aggregate\NewsletterRecipient\NewsletterRecipientCollection;
use Shopware\Core\Content\Newsletter\Event\NewsletterUnsubscribeEvent;
use Shopware\Core\Content\Newsletter\SalesChannel\NewsletterSubscribeRoute;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsAnyFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\Validation\DataBag\RequestDataBag;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Stores list preferences of the logged-in customer (account page, Store API) and of new customers
 * (signup), then queues the contact sync. The newsletter recipient stays the consent record and the
 * only double opt-in: subscribing to a consent list without granted consent calls Shopware's
 * newsletter subscribe route (DOI mail per the shop's newsletter settings, or a direct
 * subscription); "unsubscribe from all" opts the recipient out and stores "unsubscribed" for every
 * manageable list.
 */
final readonly class PreferenceUpdater
{
    /**
     * @param EntityRepository<NewsletterRecipientCollection> $newsletterRecipientRepository
     */
    public function __construct(
        private ConnectionModuleGate $gate,
        private ContactRecordLoader $records,
        private PreferenceReader $reader,
        private ManageableListProvider $lists,
        private ListPreferenceStore $store,
        /** core newsletter subscribe route: subscribeWithResponse() from 6.7, subscribe() on 6.6 */
        #[Autowire(service: NewsletterSubscribeRoute::class)]
        private object $subscribeRoute,
        private EntityRepository $newsletterRecipientRepository,
        private RecordChangeProcessor $processor,
        private StorefrontUrlResolver $domains,
        private EventDispatcherInterface $dispatcher,
        #[Autowire(param: 'kernel.secret')]
        #[\SensitiveParameter]
        private string $secret,
    ) {
    }

    /**
     * @param array<string, bool> $changes subscribed flag keyed by list id
     *
     * @return bool true when a subscription waits for the double opt-in confirmation
     */
    public function update(
        SalesChannelContext $context,
        array $changes,
        bool $unsubscribeAll,
        PreferenceSource $source,
        ?string $storefrontUrl = null,
        ?string $ip = null,
    ): bool {
        $customer = $context->getCustomer();
        $connection = $customer === null || $customer->getGuest()
            ? null
            : $this->gate->connectionFor(Module::Contacts, $context->getSalesChannelId(), $context->getContext());
        $record = $customer === null ? null : ($this->records->load(SyncEntity::Customer, [$customer->getId()])[$customer->getId()] ?? null);
        if ($connection === null || $record === null) {
            throw PreferenceException::notAvailable();
        }
        $lists = $this->reader->manageableLists($connection->getId(), $record, $context);
        if ($lists === []) {
            throw PreferenceException::notAvailable();
        }
        foreach (array_keys($changes) as $listId) {
            if (!isset($lists[(string) $listId])) {
                throw PreferenceException::unknownList((string) $listId);
            }
        }

        $statuses = [];
        if ($unsubscribeAll) {
            foreach (array_keys($lists) as $listId) {
                $statuses[(string) $listId] = ListPreferenceStatus::Unsubscribed;
            }
        } else {
            foreach ($changes as $listId => $subscribed) {
                $statuses[(string) $listId] = $subscribed ? ListPreferenceStatus::Subscribed : ListPreferenceStatus::Unsubscribed;
            }
        }

        $pending = $this->apply($connection->getId(), $record, $lists, $statuses, $source, $context, $storefrontUrl, $ip);
        if ($unsubscribeAll) {
            $this->optOut($record, $context);
        }
        $this->processor->process(SyncEntity::Customer, [$record->entityId], Lane::Live, [RemoteType::Contact]);

        return $pending;
    }

    /**
     * Signup (registration, checkout): stores "subscribed" for the chosen offered lists and asks
     * for newsletter consent. Lists that were offered but not chosen are not stored.
     *
     * @param list<string> $listIds chosen lists; empty = every offered list (single checkbox)
     *
     * @return bool true when the subscription waits for the double opt-in confirmation
     */
    public function signup(SalesChannelContext $context, ContactRecord $record, array $listIds, PreferenceSource $source, ?string $ip = null): bool
    {
        $connection = $this->gate->connectionFor(Module::Contacts, $record->salesChannelId, $context->getContext());
        if ($connection === null) {
            return false;
        }
        $offered = array_filter(
            $this->lists->lists($connection->getId(), $record->salesChannelId, $record->languageId, $record->customerGroupId, !$record->guest, $context->getLanguageId()),
            static fn (ManageableList $list): bool => $list->offerAtSignup,
        );
        $chosen = $listIds === [] ? array_map('strval', array_keys($offered)) : array_values(array_filter($listIds, static fn (string $id): bool => isset($offered[$id])));
        if ($chosen === []) {
            return false;
        }

        $statuses = array_fill_keys($chosen, ListPreferenceStatus::Subscribed);
        $pending = $this->apply($connection->getId(), $record, $offered, $statuses, $source, $context, null, $ip, true);
        $this->processor->process($record->entity, [$record->entityId], Lane::Live, [RemoteType::Contact]);

        return $pending;
    }

    /**
     * @param array<array-key, ManageableList>     $lists
     * @param array<string, ListPreferenceStatus> $statuses
     */
    private function apply(
        string $connectionId,
        ContactRecord $record,
        array $lists,
        array $statuses,
        PreferenceSource $source,
        SalesChannelContext $context,
        ?string $storefrontUrl,
        ?string $ip,
        bool $alwaysSubscribe = false,
    ): bool {
        $texts = [];
        $needsConsent = $alwaysSubscribe;
        foreach ($statuses as $listId => $status) {
            $list = $lists[$listId];
            $texts[(string) $listId] = $list->label;
            $needsConsent = $needsConsent || ($status === ListPreferenceStatus::Subscribed && $list->needsConsent);
        }
        $customerId = $record->isCustomer() ? $record->entityId : null;
        $this->store->save($connectionId, $record->salesChannelId, $record->email, $customerId, $statuses, $source, $texts, $this->ipHash($ip));
        $this->dispatcher->dispatch(new ListPreferencesUpdatedEvent($connectionId, $record->salesChannelId, $record->email, $customerId, $statuses, $source, $context->getContext()));

        if (!$needsConsent || NewsletterConsent::fromStatus($record->newsletterStatus) === NewsletterConsent::Granted) {
            return false;
        }
        $this->subscribe($record, $context, $storefrontUrl);
        $status = $this->records->load($record->entity, [$record->entityId])[$record->entityId]->newsletterStatus ?? null;

        return NewsletterConsent::fromStatus($status) !== NewsletterConsent::Granted;
    }

    private function subscribe(ContactRecord $record, SalesChannelContext $context, ?string $storefrontUrl): void
    {
        $data = new RequestDataBag(array_filter([
            'email' => $record->email,
            'option' => 'subscribe',
            'firstName' => $record->firstName,
            'lastName' => $record->lastName,
            'storefrontUrl' => $storefrontUrl ?? $this->domains->load([$record->salesChannelId])->match($record->salesChannelId, $context->getLanguageId())['url'] ?? null,
        ], static fn (?string $value): bool => $value !== null));

        $route = $this->subscribeRoute;
        if (method_exists($route, 'subscribeWithResponse')) {
            $route->subscribeWithResponse($data, $context, true);
        } elseif (method_exists($route, 'subscribe')) {
            $route->subscribe($data, $context, true);
        }
    }

    private function optOut(ContactRecord $record, SalesChannelContext $context): void
    {
        $criteria = (new Criteria())
            ->addFilter(new EqualsFilter('email', $record->email))
            ->addFilter(new EqualsFilter('salesChannelId', $record->salesChannelId))
            ->addFilter(new EqualsAnyFilter('status', ['direct', 'optIn', 'notSet']));
        $recipients = $this->newsletterRecipientRepository->search($criteria, $context->getContext())->getEntities();
        if ($recipients->count() === 0) {
            return;
        }
        $this->newsletterRecipientRepository->update(
            array_values(array_map(static fn (string $id): array => ['id' => $id, 'status' => 'optOut'], $recipients->getIds())),
            $context->getContext(),
        );
        foreach ($recipients as $recipient) {
            $recipient->setStatus('optOut');
            $this->dispatcher->dispatch(new NewsletterUnsubscribeEvent($context->getContext(), $recipient, $record->salesChannelId));
        }
    }

    private function ipHash(?string $ip): ?string
    {
        return $ip === null || $ip === '' ? null : hash_hmac('sha256', $ip, $this->secret);
    }
}
