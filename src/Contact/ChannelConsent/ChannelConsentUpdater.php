<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\ChannelConsent;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Contact\Source\ContactRecordLoader;
use Mvx\ActiveCampaign\Indexer\RecordChangeProcessor;
use Mvx\ActiveCampaign\Sync\Queue\Lane;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Grants and withdraws SMS/WhatsApp consents of an address: stores the change with its proof,
 * dispatches ChannelConsentChangedEvent and queues the contact sync of the address's customer and
 * newsletter recipient records (live lane). A grant that repeats the current one (same phone and
 * text) and a withdrawal without a grant change nothing.
 */
final readonly class ChannelConsentUpdater
{
    public function __construct(
        private ChannelConsentStore $store,
        private RecordChangeProcessor $processor,
        private EventDispatcherInterface $dispatcher,
        private Connection $connection,
        private ClockInterface $clock,
        #[Autowire(param: 'kernel.secret')]
        #[\SensitiveParameter]
        private string $secret,
    ) {
    }

    /**
     * @param list<ConsentChannel>  $channels
     * @param array<string, string> $texts  consent text shown, keyed by channel value
     * @param ?string               $ipHash keyed hash of the IP address when the raw address is gone (forms)
     *
     * @return list<ConsentChannel> channels whose consent changed
     */
    public function grant(string $salesChannelId, string $email, ?string $customerId, array $channels, string $phone, string $source, array $texts, ?string $ip, Context $context, ?string $ipHash = null): array
    {
        $current = $this->store->forAddress($salesChannelId, $email);
        $changed = [];
        foreach ($channels as $channel) {
            $text = $texts[$channel->value] ?? null;
            $existing = $current[$channel->value] ?? null;
            if ($existing !== null && $existing->isGranted() && $existing->phone === $phone
                && $existing->textVersion === ($text === null ? null : ChannelConsentStore::textVersion(mb_substr($text, 0, 1024)))) {
                continue;
            }
            $this->store->change($salesChannelId, $email, $customerId, $channel, ChannelConsentStatus::Granted, $phone, $source, $text, $this->ipHash($ip) ?? $ipHash, $this->clock->now());
            $changed[] = $channel;
            $this->dispatcher->dispatch(new ChannelConsentChangedEvent($salesChannelId, ContactRecordLoader::normalizeEmail($email), $customerId, $channel, ChannelConsentStatus::Granted, $phone, $source, $context));
        }
        if ($changed !== []) {
            $this->queueSync($salesChannelId, $email);
        }

        return $changed;
    }

    /**
     * @param list<ConsentChannel> $channels
     *
     * @return list<ConsentChannel> channels whose consent changed
     */
    public function withdraw(string $salesChannelId, string $email, ?string $customerId, array $channels, string $source, ?string $ip, Context $context): array
    {
        $current = $this->store->forAddress($salesChannelId, $email);
        $changed = [];
        foreach ($channels as $channel) {
            $existing = $current[$channel->value] ?? null;
            if ($existing === null || !$existing->isGranted()) {
                continue;
            }
            $this->store->change($salesChannelId, $email, $customerId, $channel, ChannelConsentStatus::Withdrawn, null, $source, null, $this->ipHash($ip), $this->clock->now());
            $changed[] = $channel;
            $this->dispatcher->dispatch(new ChannelConsentChangedEvent($salesChannelId, ContactRecordLoader::normalizeEmail($email), $customerId, $channel, ChannelConsentStatus::Withdrawn, null, $source, $context));
        }
        if ($changed !== []) {
            $this->queueSync($salesChannelId, $email);
        }

        return $changed;
    }

    private function queueSync(string $salesChannelId, string $email): void
    {
        $params = ['channel' => Uuid::fromHexToBytes($salesChannelId), 'email' => ContactRecordLoader::normalizeEmail($email)];
        $customers = array_values(array_filter($this->connection->fetchFirstColumn(
            'SELECT LOWER(HEX(`id`)) FROM `customer` WHERE `sales_channel_id` = :channel AND `email` = :email',
            $params,
        ), \is_string(...)));
        $recipients = array_values(array_filter($this->connection->fetchFirstColumn(
            'SELECT LOWER(HEX(`id`)) FROM `newsletter_recipient` WHERE `sales_channel_id` = :channel AND `email` = :email',
            $params,
        ), \is_string(...)));
        if ($customers !== []) {
            $this->processor->process(SyncEntity::Customer, $customers, Lane::Live, [RemoteType::Contact]);
        }
        if ($recipients !== []) {
            $this->processor->process(SyncEntity::NewsletterRecipient, $recipients, Lane::Live, [RemoteType::Contact]);
        }
    }

    private function ipHash(?string $ip): ?string
    {
        return $ip === null || $ip === '' ? null : hash_hmac('sha256', $ip, $this->secret);
    }
}
