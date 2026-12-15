<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Coupon\Redemption;

use Mvx\ActiveCampaign\Coupon\Assignment\AssignmentStore;
use Mvx\ActiveCampaign\Coupon\Campaign\CouponCampaignStore;
use Mvx\ActiveCampaign\Sync\Queue\SyncDispatcher;
use Mvx\ActiveCampaign\Tracking\Consent\TrackingConsentInterface;
use Mvx\ActiveCampaign\Tracking\Event\EventTracker;
use Psr\Log\LoggerInterface;
use Shopware\Core\Checkout\Cart\Event\CheckoutOrderPlacedEvent;
use Shopware\Core\Checkout\Order\Aggregate\OrderLineItem\OrderLineItemEntity;
use Shopware\Core\Framework\Api\Context\AdminSalesChannelApiSource;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Marks codes of coupon campaigns used in a storefront or Store API order as redeemed (orders
 * created in the administration do not count) and queues the reactions: the "redeemed" tag on the
 * contact the code was given to and, when the campaign tracks it and the customer agreed to
 * tracking (same rule as order_placed), the tracked event coupon_redeemed. Constant work, no API
 * call; errors never break the checkout.
 */
final readonly class CouponRedemptionSubscriber implements EventSubscriberInterface
{
    public const EVENT_NAME = 'coupon_redeemed';

    public function __construct(
        private AssignmentStore $assignments,
        private CouponCampaignStore $campaigns,
        private SyncDispatcher $dispatcher,
        private EventTracker $tracker,
        private TrackingConsentInterface $consent,
        private ClockInterface $clock,
        #[Autowire(service: 'monolog.logger.activecampaign')]
        private LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [CheckoutOrderPlacedEvent::class => 'onOrderPlaced'];
    }

    public function onOrderPlaced(CheckoutOrderPlacedEvent $event): void
    {
        if ($event->getContext()->getSource() instanceof AdminSalesChannelApiSource) {
            return;
        }
        $codes = self::codes($event->getOrder()->getLineItems()?->getElements() ?? []);
        if ($codes === []) {
            return;
        }

        try {
            $this->redeem($event, $codes);
        } catch (\Throwable $error) {
            $this->logger->error('Coupon redemption could not be recorded', ['orderId' => $event->getOrderId(), 'exception' => $error]);
        }
    }

    /**
     * Codes of the order's promotion line items: code => promotion id.
     *
     * @param array<array-key, OrderLineItemEntity> $lineItems
     *
     * @return array<string, string>
     */
    public static function codes(array $lineItems): array
    {
        $codes = [];
        foreach ($lineItems as $lineItem) {
            $payload = $lineItem->getPayload() ?? [];
            $code = $payload['code'] ?? null;
            $promotionId = $payload['promotionId'] ?? null;
            if ($lineItem->getType() === 'promotion' && \is_string($code) && $code !== '' && \is_string($promotionId) && $promotionId !== '') {
                $codes[$code] = strtolower($promotionId);
            }
        }

        return $codes;
    }

    /**
     * @param array<string, string> $codes
     */
    private function redeem(CheckoutOrderPlacedEvent $event, array $codes): void
    {
        $order = $event->getOrder();
        $email = $order->getOrderCustomer()?->getEmail();
        $tracked = null;
        foreach ($this->assignments->findForRedemption($codes) as $match) {
            if (!$this->assignments->redeem($match['id'], $order->getId(), $order->getOrderNumber(), $this->clock->now())) {
                continue;
            }
            $campaign = $this->campaigns->find($match['campaignId']);
            if ($campaign === null) {
                continue;
            }
            if ($match['remoteContactId'] !== null && is_numeric($match['remoteContactId'])) {
                $this->dispatcher->dispatch(new CouponRedeemedMessage($campaign->connectionId, $campaign->id, (int) $match['remoteContactId']));
            }
            if ($campaign->trackRedeemed && $email !== null && ($tracked ??= $this->consent->isGranted())) {
                $this->tracker->track(
                    $event->getSalesChannelId(),
                    $campaign->connectionId,
                    self::EVENT_NAME,
                    $email,
                    \sprintf('%s %s %s', $campaign->key, $match['code'], (string) $order->getOrderNumber()),
                    $event->getContext(),
                );
            }
        }
    }
}
