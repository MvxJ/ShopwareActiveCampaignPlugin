<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\ProductAlert\Detection;

use Mvx\ActiveCampaign\ProductAlert\Delivery\AlertFanOut;
use Mvx\ActiveCampaign\ProductAlert\ProductAlertModule;
use Mvx\ActiveCampaign\ProductAlert\Settings\AlertSettingsProvider;
use Shopware\Core\Framework\Context;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Reports a product back in stock when it is still available without a break since the message was
 * sent, and at most once per cooldown (the state row is claimed with a conditional update). Each
 * active alert is then used once.
 */
#[AsMessageHandler]
final readonly class BackInStockSettleHandler
{
    public function __construct(
        private AlertStateStore $states,
        private ObservationLoader $loader,
        private ProductAlertModule $module,
        private AlertSettingsProvider $settings,
        private AlertFanOut $fanOut,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(BackInStockSettleMessage $message): void
    {
        $connection = $this->module->connectionFor($message->salesChannelId, Context::createCLIContext());
        if ($connection === null) {
            return;
        }
        $settings = $this->settings->forConnection($connection->getId());
        $state = $this->states->find($message->productId, $message->salesChannelId, $message->currencyId);
        $since = new \DateTimeImmutable($message->availableSince, new \DateTimeZone('UTC'));
        if (!$settings->backInStock || $state === null || !$state->available || $state->availableSince?->format('Y-m-d H:i:s.v') !== $since->format('Y-m-d H:i:s.v')) {
            return;
        }

        $context = $this->loader->context($message->salesChannelId, $message->currencyId);
        $observation = $this->loader->observe($context, [$message->productId])[$message->productId];
        if (!$observation->inStock) {
            return;
        }

        $now = $this->clock->now();
        if (!$this->states->claimBackInStock($message->productId, $message->salesChannelId, $message->currencyId, $since, $now->modify('-' . $settings->cooldownHours . ' hours'), $now)) {
            return;
        }
        $this->fanOut->backInStock($connection->getId(), $message->productId, $message->salesChannelId, $message->currencyId, $observation->price);
    }
}
