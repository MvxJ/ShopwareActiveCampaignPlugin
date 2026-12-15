<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\ProductAlert\Delivery;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Ecom\RowValue;
use Mvx\ActiveCampaign\ProductAlert\Alert\AlertType;
use Mvx\ActiveCampaign\ProductAlert\Alert\ProductAlertStore;
use Mvx\ActiveCampaign\ProductAlert\Detection\PriceDropRule;
use Mvx\ActiveCampaign\Sync\Queue\SyncDispatcher;
use Shopware\Core\Content\Newsletter\SalesChannel\NewsletterSubscribeRoute;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\Clock\ClockInterface;

/**
 * Turns a back in stock or price drop into one delivery message per person. Every alert is marked
 * notified first (conditional update), so it is used exactly once even when two checks run at the
 * same time. More than BULK_THRESHOLD people go to the bulk lane; messages are sent in chunks.
 */
final readonly class AlertFanOut
{
    public const BULK_THRESHOLD = 50;
    public const CHUNK_SIZE = 100;

    public function __construct(
        private ProductAlertStore $alerts,
        private SyncDispatcher $dispatcher,
        private Connection $connection,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @return int people notified
     */
    public function backInStock(string $connectionId, string $productId, string $salesChannelId, string $currencyId, ?float $price): int
    {
        $now = $this->clock->now();
        $recipients = [];
        foreach ($this->alerts->active(AlertType::BackInStock, $productId, $salesChannelId) as $alert) {
            if ($alert->connectionId === $connectionId && $this->alerts->claim($alert->id, $now)) {
                $recipients[] = new Recipient($alert->email, $alert->languageId, $alert->id, null);
            }
        }

        return $this->dispatch($connectionId, AlertType::BackInStock, $productId, $salesChannelId, $currencyId, $price, $recipients);
    }

    /**
     * Subscribed price drop alerts of the currency whose condition holds.
     *
     * @return list<string> e-mail addresses notified
     */
    public function priceDropAlerts(string $connectionId, string $productId, string $salesChannelId, string $currencyId, float $price, float $thresholdPercent): array
    {
        $now = $this->clock->now();
        $recipients = [];
        foreach ($this->alerts->active(AlertType::PriceDrop, $productId, $salesChannelId, $currencyId) as $alert) {
            if ($alert->connectionId === $connectionId
                && PriceDropRule::alertDue($alert->priceAtSubscription, $alert->targetPrice, $price, $thresholdPercent)
                && $this->alerts->claim($alert->id, $now)) {
                $recipients[] = new Recipient($alert->email, $alert->languageId, $alert->id, $alert->priceAtSubscription);
            }
        }
        $this->dispatch($connectionId, AlertType::PriceDrop, $productId, $salesChannelId, $currencyId, $price, $recipients);

        return array_map(static fn (Recipient $recipient): string => $recipient->email, $recipients);
    }

    /**
     * Customers with the product on their wishlist in the sales channel who agreed to marketing
     * (newsletter opt-in or direct in the channel); they did not ask for the alert themselves.
     *
     * @param list<string> $exclude e-mail addresses notified by their own alert already
     *
     * @return int people notified
     */
    public function wishlist(string $connectionId, string $productId, string $salesChannelId, string $currencyId, float $price, float $reference, array $exclude): int
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT DISTINCT LOWER(c.`email`) AS `email`, LOWER(HEX(c.`language_id`)) AS `language_id`
             FROM `customer_wishlist_product` wp
             INNER JOIN `customer_wishlist` w ON w.`id` = wp.`customer_wishlist_id`
             INNER JOIN `customer` c ON c.`id` = w.`customer_id`
             INNER JOIN `newsletter_recipient` nr ON nr.`email` = c.`email` AND nr.`sales_channel_id` = w.`sales_channel_id`
             WHERE wp.`product_id` = :product AND w.`sales_channel_id` = :channel AND c.`active` = 1 AND c.`guest` = 0
                AND nr.`status` IN (:optIn, :direct)',
            [
                'product' => Uuid::fromHexToBytes($productId),
                'channel' => Uuid::fromHexToBytes($salesChannelId),
                'optIn' => NewsletterSubscribeRoute::STATUS_OPT_IN,
                'direct' => NewsletterSubscribeRoute::STATUS_DIRECT,
            ],
        );
        $exclude = array_flip(array_map(mb_strtolower(...), $exclude));
        $recipients = [];
        foreach ($rows as $row) {
            $email = RowValue::string($row['email']);
            if ($email !== '' && !isset($exclude[$email])) {
                $exclude[$email] = true;
                $recipients[] = new Recipient($email, RowValue::string($row['language_id']), null, $reference);
            }
        }

        return $this->dispatch($connectionId, AlertType::PriceDrop, $productId, $salesChannelId, $currencyId, $price, $recipients);
    }

    /**
     * @param list<Recipient> $recipients
     */
    private function dispatch(string $connectionId, AlertType $type, string $productId, string $salesChannelId, string $currencyId, ?float $price, array $recipients): int
    {
        $bulk = \count($recipients) > self::BULK_THRESHOLD;
        foreach (array_chunk($recipients, self::CHUNK_SIZE) as $chunk) {
            foreach ($chunk as $recipient) {
                $arguments = [$connectionId, $type->value, $productId, $salesChannelId, $recipient->languageId, $currencyId, $recipient->email, $recipient->alertId, $price, $recipient->oldPrice];
                $this->dispatcher->dispatch($bulk ? new BulkDeliverAlertMessage(...$arguments) : new DeliverAlertMessage(...$arguments));
            }
        }

        return \count($recipients);
    }
}
