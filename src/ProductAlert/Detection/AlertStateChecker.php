<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\ProductAlert\Detection;

use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Mvx\ActiveCampaign\ProductAlert\Alert\ProductAlertStore;
use Mvx\ActiveCampaign\ProductAlert\Delivery\AlertFanOut;
use Mvx\ActiveCampaign\ProductAlert\ProductAlertModule;
use Mvx\ActiveCampaign\ProductAlert\Settings\AlertSettingsProvider;
use Mvx\ActiveCampaign\Sync\Queue\SyncDispatcher;
use Mvx\ActiveCampaign\Tracking\Event\EventTracker;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Context;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Compares products somebody waits for with their stored state, per sales channel (of a connection
 * with the module on) and currency (the channel's default and those of price drop alerts):
 *
 *  - not available -> available: a BackInStockSettleMessage after the settle time decides;
 *  - price changed (available): subscribed price drop alerts whose condition holds are notified;
 *  - a drop of at least the threshold below the reference: wishlists (when switched on).
 *
 * The first sight of a product is its baseline and reports nothing.
 */
final readonly class AlertStateChecker
{
    public function __construct(
        private AlertInterest $interest,
        private AlertStateStore $states,
        private ProductAlertStore $alerts,
        private ObservationLoader $loader,
        private ProductAlertModule $module,
        private AlertSettingsProvider $settings,
        private AlertFanOut $fanOut,
        private SyncDispatcher $dispatcher,
        private ClockInterface $clock,
        #[Autowire(service: 'monolog.logger.activecampaign')]
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @param list<string> $productIds
     */
    public function check(array $productIds): void
    {
        if (!$this->module->isGloballyEnabled()) {
            return;
        }
        $wishlistConnections = $this->settings->wishlistConnections();
        $byChannel = [];
        foreach ($this->interest->pairs($productIds, $wishlistConnections !== []) as $pair) {
            $byChannel[$pair['salesChannelId']][] = $pair;
        }

        foreach ($byChannel as $salesChannelId => $pairs) {
            $connection = $this->module->connectionFor($salesChannelId, Context::createCLIContext());
            if ($connection === null) {
                continue;
            }
            $wishlistOn = \in_array($connection->getId(), $wishlistConnections, true);
            $products = [];
            foreach ($pairs as $pair) {
                if (!$pair['wishlist'] || $wishlistOn || $this->states->find($pair['productId'], $salesChannelId, $this->defaultCurrency($salesChannelId)) !== null) {
                    $products[] = $pair['productId'];
                }
            }
            $this->checkChannel($connection, $salesChannelId, array_values(array_unique($products)));
        }
    }

    /**
     * @param list<string> $productIds
     */
    private function checkChannel(ConnectionEntity $connection, string $salesChannelId, array $productIds): void
    {
        if ($productIds === []) {
            return;
        }
        $settings = $this->settings->forConnection($connection->getId());
        $default = $this->loader->context($salesChannelId);
        $defaultCurrency = $default->getCurrencyId();

        $byCurrency = [$defaultCurrency => $productIds];
        foreach ($productIds as $productId) {
            foreach ($this->alerts->currencies($productId, $salesChannelId) as $currencyId) {
                if ($currencyId !== $defaultCurrency) {
                    $byCurrency[$currencyId][] = $productId;
                }
            }
        }

        $deliverable = EventTracker::isConfigured($connection);
        if (!$deliverable) {
            $this->logger->warning('Product alerts are not sent: event tracking of the connection is not set up', ['connectionId' => $connection->getId()]);
        }

        foreach ($byCurrency as $currencyId => $ids) {
            $context = $currencyId === $defaultCurrency ? $default : $this->loader->context($salesChannelId, $currencyId);
            $now = $this->clock->now();
            foreach ($this->loader->observe($context, $ids) as $productId => $observation) {
                $previous = $this->states->find($productId, $salesChannelId, $currencyId);
                $transition = Transition::evaluate($previous, $productId, $salesChannelId, $currencyId, $observation, $settings->thresholdPercent, $now);
                $this->states->save($transition->state, $now);
                if ($previous === null || !$deliverable) {
                    continue;
                }

                if ($transition->backInStock && $currencyId === $defaultCurrency && $settings->backInStock && $transition->state->availableSince !== null) {
                    $this->dispatcher->dispatch(
                        new BackInStockSettleMessage($productId, $salesChannelId, $currencyId, ProductAlertStore::date($transition->state->availableSince)),
                        $settings->settleMinutes * 60 * 1000,
                    );
                }

                $price = $observation->price;
                if ($price === null || !$observation->inStock || !$settings->priceDrop) {
                    continue;
                }
                $notified = $transition->priceChanged
                    ? $this->fanOut->priceDropAlerts($connection->getId(), $productId, $salesChannelId, $currencyId, $price, $settings->thresholdPercent)
                    : [];
                if ($transition->wishlistReference !== null && $settings->wishlistPriceDrop && $currencyId === $defaultCurrency) {
                    $this->fanOut->wishlist($connection->getId(), $productId, $salesChannelId, $currencyId, $price, $transition->wishlistReference, $notified);
                }
            }
        }
    }

    private function defaultCurrency(string $salesChannelId): string
    {
        return $this->loader->context($salesChannelId)->getCurrencyId();
    }
}
