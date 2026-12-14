<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Ecom\Cart;

use Doctrine\DBAL\Exception as DbalException;
use Mvx\ActiveCampaign\Api\ActiveCampaignClient;
use Mvx\ActiveCampaign\Api\Exception\NotFoundException;
use Mvx\ActiveCampaign\Api\Query\ListQuery;
use Mvx\ActiveCampaign\Connection\ConnectionClientProvider;
use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Connection\Entity\AbandonedCartConsent;
use Mvx\ActiveCampaign\Ecom\Customer\EcomCustomerResolver;
use Mvx\ActiveCampaign\Ecom\Order\EcomOrderRequest;
use Mvx\ActiveCampaign\Ecom\Product\ProductLineEnricher;
use Mvx\ActiveCampaign\Ecom\RowValue;
use Mvx\ActiveCampaign\Ecom\Settings\EcomSettings;
use Mvx\ActiveCampaign\Ecom\Settings\EcomSettingsProvider;
use Mvx\ActiveCampaign\Ecom\Url\StorefrontUrlResolver;
use Mvx\ActiveCampaign\Sync\Engine\FailureClassifier;
use Mvx\ActiveCampaign\Sync\Engine\FailureOutcome;
use Mvx\ActiveCampaign\Sync\Engine\SyncRetryPolicy;
use Mvx\ActiveCampaign\Sync\Payload\BuiltPayload;
use Mvx\ActiveCampaign\Sync\Queue\SyncDispatcher;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Context;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Sends queued carts as abandoned carts: e-commerce orders with `externalcheckoutid` (the cart id),
 * a past `abandonedDate` (last change) and source 1, so that ActiveCampaign's "Abandons cart"
 * trigger starts. The recovery link is the cart's `orderUrl`, which the cart blocks of
 * ActiveCampaign e-mails link to.
 *
 * Per cart, under the cart's lock: skipped when it changed, was converted or is no longer queued;
 * the consent option (newsletter consent by default) is checked; the e-commerce customer is
 * resolved; POST, or PUT on the known remote cart. Errors: 429 requeues the rest, temporary errors
 * reopen the cart for the next scan (given up after 5 attempts), permanent errors give up.
 *
 * @todo sandbox: orderUrl as the link of the cart blocks, the abandonedDate format, the filter on
 *       externalcheckoutid
 */
#[AsMessageHandler]
final readonly class SyncCartHandler
{
    public const MAX_ATTEMPTS = 5;

    public const DEFER_MS = 5000;

    public function __construct(
        private ConnectionResolver $resolver,
        private ConnectionClientProvider $clientProvider,
        private EcomSettingsProvider $settings,
        private CartStore $store,
        private CartLock $lock,
        private CartRecoverySigner $signer,
        private EcomCustomerResolver $customers,
        private StorefrontUrlResolver $urls,
        private ProductLineEnricher $enricher,
        private FailureClassifier $classifier,
        private SyncRetryPolicy $policy,
        private SyncDispatcher $dispatcher,
        #[Autowire(service: 'monolog.logger.activecampaign')]
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(SyncCartMessage $message): void
    {
        $now = new \DateTimeImmutable();
        $connection = $this->resolver->get($message->connectionId, Context::createCLIContext());
        if ($connection === null) {
            return;
        }
        $settings = $this->settings->forConnection($message->connectionId);
        if (!ConnectionResolver::isUsable($connection) || $settings->deepDataConnectionId === null) {
            foreach ($message->cartIds as $cartId) {
                $this->store->markFailed($cartId, ConnectionResolver::isUsable($connection) ? 'no_deep_data_connection' : 'connection_inactive', false, $now);
            }

            return;
        }
        $client = $this->clientProvider->forConnection($message->connectionId);

        $counts = ['sent' => 0, 'skipped' => 0, 'failed' => 0, 'deferred' => 0];
        $deferred = [];
        foreach ($message->cartIds as $index => $cartId) {
            $lock = $this->lock->acquire($cartId);
            if ($lock === null) {
                $deferred[] = $cartId;
                ++$counts['deferred'];
                continue;
            }
            try {
                $counts[$this->send($client, $cartId, $settings, $now) ? 'sent' : 'skipped']++;
            } catch (DbalException $error) {
                throw $error;
            } catch (\Throwable $error) {
                $failure = $this->classifier->classify($error);
                if ($failure->outcome === FailureOutcome::RateLimited) {
                    $remaining = \array_slice($message->cartIds, $index);
                    $this->dispatcher->dispatch(new SyncCartMessage($message->connectionId, $remaining), $this->policy->rateLimitDelayMs($failure->retryAfterSeconds ?? 1));
                    $counts['deferred'] += \count($remaining);
                    break;
                }
                $cart = $this->store->find($cartId);
                $giveUp = $failure->outcome === FailureOutcome::GiveUp || ($cart !== null && $cart->attempts + 1 >= self::MAX_ATTEMPTS);
                $this->store->markFailed($cartId, $failure->code . ': ' . $failure->message, $giveUp, $now);
                ++$counts['failed'];
                $this->logger->warning('ActiveCampaign abandoned cart failed: {code}', ['code' => $failure->code, 'cartId' => $cartId, 'givenUp' => $giveUp]);
                if ($failure->outcome === FailureOutcome::AccountBlocked) {
                    foreach (\array_slice($message->cartIds, $index + 1) as $otherId) {
                        $this->store->markFailed($otherId, $failure->code, false, $now);
                    }
                    break;
                }
            } finally {
                $lock->release();
            }
        }
        if ($deferred !== []) {
            $this->dispatcher->dispatch(new SyncCartMessage($message->connectionId, $deferred), self::DEFER_MS);
        }

        $this->logger->info('ActiveCampaign cart message handled', ['connectionId' => $message->connectionId, 'ids' => $message->cartIds, 'counts' => $counts]);
    }

    /**
     * @return bool false when the cart was skipped
     */
    private function send(ActiveCampaignClient $client, string $cartId, EcomSettings $settings, \DateTimeImmutable $now): bool
    {
        $cart = $this->store->find($cartId);
        if ($cart === null || $cart->status !== CartStatus::Queued || $cart->orderId !== null) {
            return false;
        }

        $customer = $this->customers->payload($cart->connectionId, $cart->customerId);
        if (!$customer instanceof BuiltPayload) {
            $this->store->markFailed($cart->id, $customer, true, $now);

            return false;
        }
        if ($settings->cartConsent === AbandonedCartConsent::Newsletter && ($customer->payload['acceptsMarketing'] ?? false) !== true) {
            $this->store->markFailed($cart->id, 'no_consent', true, $now);

            return false;
        }
        $customerId = $this->customers->ensure($client, $cart->connectionId, $cart->customerId, $customer);

        $request = EcomOrderRequest::fromPayload($this->order($cart, $settings, RowValue::string($customer->payload['email'] ?? '')), $customerId);
        $orders = $client->ecomOrders();
        $remoteId = is_numeric($cart->remoteId) ? (int) $cart->remoteId : null;
        if ($remoteId === null && $cart->attempts > 0) {
            // a send may have reached ActiveCampaign before it failed
            $remoteId = $orders->list(new ListQuery(limit: 1, filters: ['connectionid' => $request->connectionId, 'externalcheckoutid' => $cart->id]))->items[0]->id ?? null;
        }
        $id = null;
        if ($remoteId !== null) {
            try {
                $id = $orders->update($remoteId, $request)->id;
            } catch (NotFoundException) {
                // deleted in ActiveCampaign meanwhile
            }
        }
        $id ??= $orders->create($request)->id;
        $this->store->markSent($cart->id, (string) $id, $now);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    private function order(CartRecord $cart, EcomSettings $settings, string $email): array
    {
        $domains = $this->urls->load([$cart->salesChannelId]);
        $domain = ($cart->domainId === null ? null : $domains->byId($cart->domainId)) ?? $domains->match($cart->salesChannelId, $cart->languageId, $cart->currencyId);
        $lines = $cart->lines();
        $enriched = $this->enricher->enrich(array_column($lines, 'productId'), $cart->salesChannelId, $cart->languageId, $domain['url'] ?? null);

        $products = [];
        foreach ($lines as $line) {
            $info = $enriched[$line['productId']] ?? null;
            $products[] = array_filter([
                'externalid' => $line['productId'],
                'name' => $line['label'],
                'price' => $line['unitPrice'],
                'quantity' => $line['quantity'],
                'sku' => $info?->productNumber,
                'category' => $info?->category,
                'imageUrl' => $info?->imageUrl,
                'productUrl' => $info?->productUrl,
            ], static fn (mixed $value): bool => $value !== null);
        }

        return array_filter([
            'externalcheckoutid' => $cart->id,
            'source' => 1,
            'email' => $email,
            'connectionid' => $settings->deepDataConnectionId,
            'totalPrice' => RowValue::int($cart->snapshot['totalPrice'] ?? 0),
            'currency' => RowValue::string($cart->snapshot['currency'] ?? ''),
            'externalCreatedDate' => $cart->createdAt->format(\DATE_ATOM),
            'externalUpdatedDate' => $cart->lastChangeAt->format(\DATE_ATOM),
            'abandonedDate' => $cart->lastChangeAt->format(\DATE_ATOM),
            'orderUrl' => $domain === null ? null : $this->signer->url($cart, $domain['url']),
            'orderProducts' => $products,
        ], static fn (mixed $value): bool => $value !== null);
    }
}
