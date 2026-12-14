<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Ecom\Cart;

use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Connection\ConnectionModuleGate;
use Mvx\ActiveCampaign\Ecom\Delete\DeleteEcomRecordMessage;
use Mvx\ActiveCampaign\Sync\Queue\SyncDispatcher;
use Psr\Log\LoggerInterface;
use Shopware\Core\Checkout\Cart\Event\CartSavedEvent;
use Shopware\Core\Checkout\Cart\Event\CartVerifyPersistEvent;
use Shopware\Core\Checkout\Cart\Order\CartConvertedEvent;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Api\Context\AdminSalesChannelApiSource;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Captures carts of customers with an e-mail address (logged in, or guests after the checkout
 * registration) in activecampaign_cart, one SQL statement per save, without calling ActiveCampaign:
 *
 *  - CartSavedEvent (database and Redis cart persisters, 6.6 and 6.7): the open cart of the token;
 *  - CartVerifyPersistEvent of an emptied cart: the cart expires, a sent one is deleted remotely;
 *  - CartConvertedEvent (checkout): the cart is linked to the new order and becomes history, so a
 *    later cart of the same token gets a new external checkout id.
 *
 * Carts of the administration (orders created for a customer) are never captured. An error is
 * logged and never breaks the storefront.
 */
final readonly class CartCaptureSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private ConnectionModuleGate $gate,
        private CartStore $store,
        private SyncDispatcher $dispatcher,
        #[Autowire(service: 'monolog.logger.activecampaign')]
        private LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            CartSavedEvent::class => ['onSaved', -100],
            CartVerifyPersistEvent::class => ['onVerifyPersist', -1000],
            CartConvertedEvent::class => ['onConverted', -1000],
        ];
    }

    public function onSaved(CartSavedEvent $event): void
    {
        $this->safely(function () use ($event): void {
            $context = $event->getSalesChannelContext();
            $customerId = self::customerId($context);
            if ($customerId === null) {
                return;
            }
            $connection = $this->gate->connectionFor(Module::AbandonedCart, $context->getSalesChannelId(), $context->getContext());
            if ($connection === null) {
                return;
            }
            $snapshot = CartSnapshot::fromCart($event->getCart(), $context->getCurrency()->getIsoCode());
            if ($snapshot === null) {
                $this->expire($event->getCart()->getToken());

                return;
            }
            $this->store->capture(
                $connection->getId(),
                $context->getSalesChannelId(),
                $context->getDomainId(),
                $context->getLanguageId(),
                $context->getCurrencyId(),
                $customerId,
                $event->getCart()->getToken(),
                $snapshot,
                new \DateTimeImmutable(),
            );
        });
    }

    public function onVerifyPersist(CartVerifyPersistEvent $event): void
    {
        if ($event->shouldBePersisted() || self::customerId($event->getSalesChannelContext()) === null) {
            return;
        }
        $this->safely(function () use ($event): void {
            if (CartSnapshot::fromCart($event->getCart(), '') === null) {
                $this->expire($event->getCart()->getToken());
            }
        });
    }

    public function onConverted(CartConvertedEvent $event): void
    {
        $orderId = $event->getConvertedCart()['id'] ?? null;
        if (!\is_string($orderId) || self::customerId($event->getSalesChannelContext()) === null) {
            return;
        }
        $this->safely(fn () => $this->store->convert($event->getCart()->getToken(), $orderId, new \DateTimeImmutable()));
    }

    private function expire(string $token): void
    {
        $sent = $this->store->expireToken($token, new \DateTimeImmutable());
        if ($sent !== null && $sent->remoteId !== null) {
            $this->dispatcher->dispatch(new DeleteEcomRecordMessage($sent->connectionId, DeleteEcomRecordMessage::ORDER, $sent->remoteId));
        }
    }

    private static function customerId(SalesChannelContext $context): ?string
    {
        $customer = $context->getCustomer();
        if ($customer === null || trim($customer->getEmail()) === '' || $context->getContext()->getVersionId() !== Defaults::LIVE_VERSION
            || $context->getContext()->getSource() instanceof AdminSalesChannelApiSource) {
            return null;
        }

        return $customer->getId();
    }

    private function safely(callable $capture): void
    {
        try {
            $capture();
        } catch (\Throwable $error) {
            $this->logger->error('Capturing a cart failed: {message}', ['message' => $error->getMessage(), 'exception' => $error]);
        }
    }
}
