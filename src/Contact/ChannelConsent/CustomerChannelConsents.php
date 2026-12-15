<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\ChannelConsent;

use Mvx\ActiveCampaign\Contact\Phone\PhoneNormalizer;
use Mvx\ActiveCampaign\Contact\Source\ContactRecord;
use Mvx\ActiveCampaign\Contact\Source\ContactRecordLoader;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Shopware\Core\System\SalesChannel\SalesChannelContext;

/**
 * SMS/WhatsApp consents of the logged-in customer (account page and Store API): local data only.
 */
final readonly class CustomerChannelConsents
{
    public function __construct(
        private ChannelConsentSettingsProvider $settings,
        private ChannelConsentStore $store,
        private ChannelConsentUpdater $updater,
        private ChannelConsentTexts $texts,
        private ContactRecordLoader $records,
        private PhoneNormalizer $normalizer,
    ) {
    }

    /**
     * @return array{available: bool, phone: ?string, channels: list<array{channel: string, label: string, status: string, phone: ?string, grantedAt: ?string, withdrawnAt: ?string}>}
     */
    public function read(SalesChannelContext $context): array
    {
        $subject = $this->subject($context);
        if ($subject === null) {
            return ['available' => false, 'phone' => null, 'channels' => []];
        }
        [$record, $settings] = $subject;
        $consents = $this->store->forAddress($record->salesChannelId, $record->email);
        $channels = [];
        $phone = null;
        foreach ($settings->channels as $channel) {
            $consent = $consents[$channel->value] ?? null;
            $phone ??= $consent !== null && $consent->isGranted() ? $consent->phone : null;
            $channels[] = [
                'channel' => $channel->value,
                'label' => $this->texts->text($settings, $channel),
                'status' => $consent?->status->value ?? 'none',
                'phone' => $consent?->phone,
                'grantedAt' => $consent?->grantedAt,
                'withdrawnAt' => $consent?->withdrawnAt,
            ];
        }

        return [
            'available' => true,
            'phone' => $phone ?? $this->normalizer->normalize($record->phone, $record->countryIso ?? $settings->defaultPhoneCountry) ?? $record->phone,
            'channels' => $channels,
        ];
    }

    /**
     * Grants the channels set to true (with the phone, else the current or billing number) and
     * withdraws those set to false. Channels that are not offered are refused.
     *
     * @param array<string, bool> $changes keyed by channel value
     */
    public function update(SalesChannelContext $context, array $changes, ?string $phone, string $source, ?string $ip): void
    {
        $subject = $this->subject($context);
        if ($subject === null) {
            throw ChannelConsentException::notAvailable();
        }
        [$record, $settings] = $subject;
        $grant = [];
        $withdraw = [];
        foreach ($changes as $value => $granted) {
            $channel = ConsentChannel::tryFrom($value);
            if ($channel === null || !$settings->offers($channel)) {
                throw ChannelConsentException::invalidBody(\sprintf('The channel "%s" is not offered.', $value));
            }
            if ($granted) {
                $grant[] = $channel;
            } else {
                $withdraw[] = $channel;
            }
        }

        if ($withdraw !== []) {
            $this->updater->withdraw($record->salesChannelId, $record->email, $record->entityId, $withdraw, $source, $ip, $context->getContext());
        }
        if ($grant === []) {
            return;
        }
        $current = null;
        foreach ($this->store->forAddress($record->salesChannelId, $record->email) as $consent) {
            $current ??= $consent->isGranted() ? $consent->phone : null;
        }
        $normalized = $this->normalizer->normalize($phone ?? $current ?? $record->phone, $record->countryIso ?? $settings->defaultPhoneCountry);
        if ($normalized === null) {
            throw ChannelConsentException::phoneInvalid();
        }
        $texts = [];
        foreach ($grant as $channel) {
            $texts[$channel->value] = $this->texts->text($settings, $channel);
        }
        $this->updater->grant($record->salesChannelId, $record->email, $record->entityId, $grant, $normalized, $source, $texts, $ip, $context->getContext());
    }

    /**
     * @return array{0: ContactRecord, 1: ChannelConsentSettings}|null
     */
    private function subject(SalesChannelContext $context): ?array
    {
        $customer = $context->getCustomer();
        if ($customer === null || $customer->getGuest()) {
            return null;
        }
        $active = $this->settings->forSalesChannel($context->getSalesChannelId(), $context->getContext());
        if ($active === null || !$active['settings']->captures('account')) {
            return null;
        }
        $record = $this->records->load(SyncEntity::Customer, [$customer->getId()])[$customer->getId()] ?? null;

        return $record === null || $record->email === '' ? null : [$record, $active['settings']];
    }
}
