<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\StoreApi\Route;

use Mvx\ActiveCampaign\Form\Abuse\Honeypot;
use Mvx\ActiveCampaign\ProductAlert\Alert\AlertSource;
use Mvx\ActiveCampaign\ProductAlert\Alert\AlertStatus;
use Mvx\ActiveCampaign\ProductAlert\Alert\AlertType;
use Mvx\ActiveCampaign\ProductAlert\Alert\ProductAlert;
use Mvx\ActiveCampaign\ProductAlert\Alert\ProductAlertStore;
use Mvx\ActiveCampaign\ProductAlert\Delivery\UnsubscribeSigner;
use Mvx\ActiveCampaign\ProductAlert\ProductAlertException;
use Mvx\ActiveCampaign\ProductAlert\Subscribe\AlertConfirmer;
use Mvx\ActiveCampaign\ProductAlert\Subscribe\AlertRateLimiter;
use Mvx\ActiveCampaign\ProductAlert\Subscribe\AlertRequest;
use Mvx\ActiveCampaign\ProductAlert\Subscribe\AlertSignup;
use Mvx\ActiveCampaign\ProductAlert\Subscribe\SignupResult;
use Shopware\Core\Checkout\Customer\CustomerException;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\Framework\Validation\DataBag\RequestDataBag;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route(defaults: ['_routeScope' => ['store-api']])]
final class ProductAlertRoute extends AbstractProductAlertRoute
{
    public function __construct(
        private readonly AlertSignup $signup,
        private readonly AlertConfirmer $confirmer,
        private readonly AlertRateLimiter $rateLimiter,
        private readonly ProductAlertStore $alerts,
        private readonly UnsubscribeSigner $signer,
        private readonly TranslatorInterface $translator,
        private readonly ClockInterface $clock,
    ) {
    }

    public function getDecorated(): AbstractProductAlertRoute
    {
        throw new \BadMethodCallException('ProductAlertRoute is not decorated.');
    }

    /**
     * Body: {productId, type: back_in_stock|price_drop, email? (guests), targetPrice? (price_drop),
     * marketingConsent?: bool, storefrontUrl?, hp: ""}. A logged-in customer subscribes with the
     * account e-mail.
     */
    #[Route(path: '/store-api/mvx-active-campaign/product-alert', name: 'store-api.mvx-active-campaign.product-alert.subscribe', methods: ['POST'])]
    public function subscribe(RequestDataBag $data, SalesChannelContext $context, Request $request): ProductAlertResponse
    {
        $productId = strtolower($data->getString('productId'));
        $type = AlertType::tryFrom($data->getString('type', AlertType::BackInStock->value));
        if (!Uuid::isValid($productId)) {
            throw ProductAlertException::productNotFound($productId);
        }
        if ($type === null) {
            throw ProductAlertException::typeDisabled($data->getString('type'));
        }
        $settings = $this->signup->settingsFor($context) ?? throw ProductAlertException::unavailable();
        $pending = $settings->doubleOptIn->required($context->getCustomer() !== null && !$context->getCustomer()->getGuest());
        if (Honeypot::isTriggered($data->get(Honeypot::FIELD))) {
            // same answer as a real subscribe, nothing stored
            return $this->result(new SignupResult($pending ? SignupResult::PENDING : SignupResult::ACTIVE, null));
        }

        $this->rateLimiter->ensureIpAccepted($request->getClientIp());
        $email = $data->get('email');
        $email = \is_string($email) && trim($email) !== '' ? mb_strtolower(trim($email)) : null;
        $customer = $context->getCustomer();
        $this->rateLimiter->ensureEmailAccepted($customer !== null && !$customer->getGuest() ? $customer->getEmail() : (string) $email);

        $target = $data->get('targetPrice');
        $storefrontUrl = $data->get('storefrontUrl');
        $source = AlertSource::tryFrom($data->getString('source')) ?? AlertSource::StoreApi;

        return $this->result($this->signup->signup(new AlertRequest(
            $productId,
            $type,
            $email,
            is_numeric($target) ? (float) $target : null,
            filter_var($data->get('marketingConsent', false), \FILTER_VALIDATE_BOOL),
            \is_string($storefrontUrl) && $storefrontUrl !== '' ? $storefrontUrl : null,
            $source,
        ), $context));
    }

    /**
     * Body: {id, token}. 200 {status: confirmed} also for a repeated click; 404 for a wrong or expired link.
     */
    #[Route(path: '/store-api/mvx-active-campaign/product-alert/confirm', name: 'store-api.mvx-active-campaign.product-alert.confirm', methods: ['POST'])]
    public function confirm(RequestDataBag $data, SalesChannelContext $context): ProductAlertResponse
    {
        if (!$this->confirmer->confirm($data->getString('id'), $data->getString('token'))) {
            throw ProductAlertException::invalidConfirmation();
        }

        return new ProductAlertResponse(['status' => 'confirmed', 'message' => $this->translator->trans('mvx-active-campaign.productAlert.confirmed')]);
    }

    /**
     * Open alerts of the logged-in customer in the sales channel.
     */
    #[Route(path: '/store-api/mvx-active-campaign/product-alert', name: 'store-api.mvx-active-campaign.product-alert.list', defaults: ['_loginRequired' => true], methods: ['GET'])]
    public function list(SalesChannelContext $context): ProductAlertResponse
    {
        $customer = $context->getCustomer() ?? throw CustomerException::customerNotLoggedIn();
        $alerts = [];
        foreach ($this->alerts->ofCustomer($customer->getId(), $context->getSalesChannelId(), $context->getLanguageId()) as $row) {
            $alerts[] = self::describe($row['alert']) + ['productName' => $row['productName']];
        }

        return new ProductAlertResponse(['status' => 'list', 'alerts' => $alerts]);
    }

    /**
     * Cancels an open alert of the logged-in customer, or of anybody with the signed unsubscribe
     * link's signature (body {signature}).
     */
    #[Route(
        path: '/store-api/mvx-active-campaign/product-alert/{id}',
        name: 'store-api.mvx-active-campaign.product-alert.cancel',
        requirements: ['id' => '[0-9a-fA-F]{32}'],
        methods: ['DELETE'],
    )]
    public function cancel(string $id, RequestDataBag $data, SalesChannelContext $context): ProductAlertResponse
    {
        $id = strtolower($id);
        $signature = $data->getString('signature');
        $customer = $context->getCustomer();
        $now = $this->clock->now();
        if ($signature !== '') {
            $alert = $this->alerts->find($id);
            if ($alert === null || $alert->salesChannelId !== $context->getSalesChannelId() || !$this->signer->verify($id, $signature)) {
                throw ProductAlertException::notFound($id);
            }
            $this->alerts->cancel($id, $now);
        } elseif ($customer === null || $customer->getGuest() || !$this->alerts->cancel($id, $now, $customer->getId())) {
            throw ProductAlertException::notFound($id);
        }

        return new ProductAlertResponse(['status' => 'cancelled', 'message' => $this->translator->trans('mvx-active-campaign.productAlert.cancelled')]);
    }

    /**
     * @return array<string, mixed>
     */
    public static function describe(ProductAlert $alert): array
    {
        return [
            'id' => $alert->id,
            'productId' => $alert->productId,
            'type' => $alert->type->value,
            'status' => $alert->status->value,
            'targetPrice' => $alert->targetPrice,
            'priceAtSubscription' => $alert->priceAtSubscription,
            'createdAt' => $alert->createdAt->format(\DATE_ATOM),
            'expiresAt' => $alert->expiresAt->format(\DATE_ATOM),
        ];
    }

    private function result(SignupResult $result): ProductAlertResponse
    {
        $pending = $result->status === SignupResult::PENDING;

        return new ProductAlertResponse([
            'status' => $result->status,
            'message' => $this->translator->trans($pending ? 'mvx-active-campaign.productAlert.successPending' : 'mvx-active-campaign.productAlert.success'),
            'alert' => $result->alert === null || $result->alert->status === AlertStatus::Pending ? null : ['id' => $result->alert->id, 'type' => $result->alert->type->value],
        ]);
    }
}
