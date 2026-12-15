<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\Builder;

use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Mvx\ActiveCampaign\Contact\ChannelConsent\ChannelConsentPlanner;
use Mvx\ActiveCampaign\Contact\Consent\ListStatusPlanner;
use Mvx\ActiveCampaign\Contact\Consent\NewsletterConsent;
use Mvx\ActiveCampaign\Contact\Consent\RemoteOptOutGuard;
use Mvx\ActiveCampaign\Contact\Field\ContactFieldValues;
use Mvx\ActiveCampaign\Contact\Preference\ListPreferenceStore;
use Mvx\ActiveCampaign\Contact\Request\ContactRequestFactory;
use Mvx\ActiveCampaign\Contact\Settings\ContactSettings;
use Mvx\ActiveCampaign\Contact\Settings\ContactSettingsProvider;
use Mvx\ActiveCampaign\Contact\Source\ContactRecord;
use Mvx\ActiveCampaign\Contact\Source\ContactRecordLoader;
use Mvx\ActiveCampaign\Contact\Tag\ContactTagCollector;
use Mvx\ActiveCampaign\Contact\Tag\TagPlan;
use Mvx\ActiveCampaign\Sync\Payload\PayloadBuilderInterface;
use Mvx\ActiveCampaign\Sync\Payload\PayloadDraft;
use Mvx\ActiveCampaign\Sync\Payload\SkipReason;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Shopware\Core\Framework\Context;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Contact payloads of customers and newsletter recipients: standard fields, field values of the
 * contributors, list statuses (ListStatusPlanner), consent, the note link and the tags
 * (ContactTagCollector), the phone number in E.164 and the SMS/WhatsApp consent fields, list and tags
 * (ChannelConsentPlanner). Queries per batch are constant: records 1, settings 1 and mappings 2 per
 * connection (memoized), remote opt-outs 1, list preferences 1, channel consents 1, plus the
 * contributors' and the tag collector's.
 */
abstract class AbstractContactBuilder implements PayloadBuilderInterface
{
    public function __construct(
        private readonly ContactRecordLoader $loader,
        private readonly ContactSettingsProvider $settings,
        private readonly ListStatusPlanner $planner,
        private readonly ContactFieldValues $fieldValues,
        private readonly ContactRequestFactory $requests,
        private readonly ContactTagCollector $tags,
        private readonly RemoteOptOutGuard $optOutGuard,
        private readonly ListPreferenceStore $preferences,
        #[Autowire('%env(default::APP_URL)%')]
        private readonly ?string $appUrl = null,
        private readonly ?ChannelConsentPlanner $channelConsents = null,
    ) {
    }

    public function remoteType(): RemoteType
    {
        return RemoteType::Contact;
    }

    public function module(): Module
    {
        return Module::Contacts;
    }

    public function build(array $entityIds, ConnectionEntity $connection, Context $context): array
    {
        $connectionId = $connection->getId();
        $settings = $this->settings->forConnection($connectionId);

        $results = [];
        $eligible = [];
        foreach ($this->loader->load($this->entity(), $entityIds) as $entityId => $record) {
            $skip = $this->skipReason($record, $settings);
            if ($skip !== null) {
                $results[$entityId] = new SkipReason($skip);
            } else {
                $eligible[$entityId] = $record;
            }
        }

        $fieldValues = $this->fieldValues->collect($eligible, $connectionId, $context);
        $tags = $this->tags->collect($eligible, $connectionId, $context);
        $customerIds = [];
        foreach ($eligible as $entityId => $record) {
            if ($record->isCustomer()) {
                $customerIds[] = (string) $entityId;
            }
        }
        $blocked = $this->optOutGuard->blockedLists($connectionId, $customerIds);
        $preferences = $this->preferences->forRecords($connectionId, $eligible);
        // data minimisation: without phone numbers there is no phone and no SMS/WhatsApp consent either
        $channels = $settings->personalData->phone ? ($this->channelConsents?->plan($eligible, $connectionId) ?? []) : [];
        foreach ($eligible as $entityId => $record) {
            $channel = $channels[$entityId] ?? null;
            $lists = $this->planner->plan($record, $connectionId, $blocked[$entityId] ?? [], $preferences[$entityId] ?? []);
            $tagPlan = $tags[$entityId] ?? null;
            if ($channel !== null) {
                $lists = $channel->lists + $lists;
                if ($channel->tags !== []) {
                    $tagPlan = TagPlan::fromArray(['add' => [...($tagPlan->add ?? []), ...$channel->tags], 'keep' => $tagPlan->keep ?? []]);
                }
            }
            $results[$entityId] = new PayloadDraft($record->salesChannelId, $this->requests->payload(
                $record->email,
                $settings->personalData->names ? $record->firstName : null,
                $settings->personalData->names ? $record->lastName : null,
                !$settings->personalData->phone ? null : ($this->channelConsents === null ? $record->phone : $channel?->phone),
                ($channel->fieldValues ?? []) + ($fieldValues[$entityId] ?? []),
                $lists,
                NewsletterConsent::fromStatus($record->newsletterStatus),
                $this->noteUrl($record, $settings),
                $tagPlan,
            ));
        }

        return $results;
    }

    private function skipReason(ContactRecord $record, ContactSettings $settings): ?string
    {
        return match (true) {
            $record->email === '' => SkipReason::NO_EMAIL,
            // the customer with the same e-mail address in the same sales channel owns the contact
            $record->ownedByCustomer => SkipReason::OWNED_BY_CUSTOMER,
            $record->guest && !$settings->syncGuests => SkipReason::GUEST_DISABLED,
            !$record->isCustomer() && NewsletterConsent::fromStatus($record->newsletterStatus) === NewsletterConsent::None => SkipReason::NEWSLETTER_UNCONFIRMED,
            default => null,
        };
    }

    private function noteUrl(ContactRecord $record, ContactSettings $settings): ?string
    {
        if (!$record->isCustomer() || $record->guest || !$settings->contactNote || $this->appUrl === null || $this->appUrl === '') {
            return null;
        }

        return rtrim($this->appUrl, '/') . '/admin#/sw/customer/detail/' . $record->entityId;
    }
}
