<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Storefront\ProductAlert;

use Mvx\ActiveCampaign\ProductAlert\Alert\AlertSource;
use Mvx\ActiveCampaign\ProductAlert\ProductAlertException;
use Mvx\ActiveCampaign\StoreApi\Route\AbstractProductAlertRoute;
use Shopware\Core\Framework\Validation\DataBag\RequestDataBag;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Storefront\Controller\StorefrontController;
use Shopware\Storefront\Framework\Routing\RequestTransformer;
use Shopware\Storefront\Page\GenericPageLoader;
use Shopware\Storefront\Page\GenericPageLoaderInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Storefront side of the product alerts: the "notify me" submit (captcha first, then the Store API
 * route), the double opt-in and unsubscribe links and the account page with the customer's alerts.
 */
#[Route(defaults: ['_routeScope' => ['storefront']])]
final class ProductAlertController extends StorefrontController
{
    public const ACCOUNT_ROUTE = 'frontend.account.mvx-active-campaign.product-alerts.page';

    public function __construct(
        private readonly AbstractProductAlertRoute $route,
        #[Autowire(service: GenericPageLoader::class)]
        private readonly GenericPageLoaderInterface $pageLoader,
    ) {
    }

    #[Route(
        path: '/mvx-active-campaign/product-alert',
        name: 'frontend.mvx-active-campaign.product-alert.subscribe',
        defaults: ['XmlHttpRequest' => true, '_captcha' => true],
        methods: ['POST'],
    )]
    public function subscribe(RequestDataBag $data, SalesChannelContext $context, Request $request): JsonResponse
    {
        $storefrontUrl = $request->attributes->get(RequestTransformer::STOREFRONT_URL);
        $data->set('storefrontUrl', \is_string($storefrontUrl) ? $storefrontUrl : null);
        if (!\in_array($data->getString('source'), [AlertSource::Storefront->value, AlertSource::Cms->value], true)) {
            $data->set('source', AlertSource::Storefront->value);
        }

        try {
            $result = $this->route->subscribe($data, $context, $request);
        } catch (ProductAlertException $e) {
            $response = new JsonResponse(['status' => 'error', 'code' => $e->getErrorCode(), 'message' => $this->trans(self::errorSnippet($e->getErrorCode()))], $e->getStatusCode());
            if ($e->getStatusCode() === Response::HTTP_TOO_MANY_REQUESTS && $e->retryAfter() !== null) {
                $response->headers->set('Retry-After', (string) $e->retryAfter());
            }

            return $response;
        }

        return new JsonResponse(['status' => $result->getStatus(), 'message' => $result->getMessage()]);
    }

    #[Route(
        path: '/mvx-active-campaign/product-alert/confirm/{id}/{token}',
        name: 'frontend.mvx-active-campaign.product-alert.confirm',
        requirements: ['id' => '[0-9a-fA-F]{32}', 'token' => '[A-Za-z0-9_-]{16,128}'],
        methods: ['GET'],
    )]
    public function confirm(string $id, string $token, SalesChannelContext $context): RedirectResponse
    {
        try {
            $this->addFlash(self::SUCCESS, $this->route->confirm(new RequestDataBag(['id' => $id, 'token' => $token]), $context)->getMessage());
        } catch (ProductAlertException) {
            $this->addFlash(self::DANGER, $this->trans('mvx-active-campaign.productAlert.error.invalidConfirmation'));
        }

        return $this->redirectToRoute('frontend.home.page');
    }

    #[Route(
        path: '/mvx-active-campaign/product-alert/unsubscribe/{id}/{signature}',
        name: 'frontend.mvx-active-campaign.product-alert.unsubscribe',
        requirements: ['id' => '[0-9a-fA-F]{32}', 'signature' => '[A-Za-z0-9_-]{16,128}'],
        methods: ['GET'],
    )]
    public function unsubscribe(string $id, string $signature, SalesChannelContext $context): RedirectResponse
    {
        try {
            $this->addFlash(self::SUCCESS, $this->route->cancel($id, new RequestDataBag(['signature' => $signature]), $context)->getMessage());
        } catch (ProductAlertException) {
            $this->addFlash(self::DANGER, $this->trans('mvx-active-campaign.productAlert.error.notFound'));
        }

        return $this->redirectToRoute('frontend.home.page');
    }

    #[Route(
        path: '/account/mvx-active-campaign/product-alerts',
        name: self::ACCOUNT_ROUTE,
        defaults: ['_loginRequired' => true, '_noStore' => true],
        methods: ['GET'],
    )]
    public function account(Request $request, SalesChannelContext $context): Response
    {
        $page = $this->pageLoader->load($request, $context);
        $page->getMetaInformation()?->setRobots('noindex,follow');
        $alerts = $this->route->list($context)->getData()['alerts'] ?? [];

        return $this->renderStorefront('@MvxActiveCampaign/storefront/page/account/mvx-active-campaign/product-alerts.html.twig', [
            'page' => $page,
            'mvxAlerts' => \is_array($alerts) ? $alerts : [],
        ]);
    }

    #[Route(
        path: '/account/mvx-active-campaign/product-alerts/{id}/cancel',
        name: 'frontend.account.mvx-active-campaign.product-alerts.cancel',
        requirements: ['id' => '[0-9a-fA-F]{32}'],
        defaults: ['_loginRequired' => true],
        methods: ['POST'],
    )]
    public function cancel(string $id, SalesChannelContext $context): RedirectResponse
    {
        try {
            $this->addFlash(self::SUCCESS, $this->route->cancel($id, new RequestDataBag(), $context)->getMessage());
        } catch (ProductAlertException) {
            $this->addFlash(self::DANGER, $this->trans('mvx-active-campaign.productAlert.error.notFound'));
        }

        return $this->redirectToRoute(self::ACCOUNT_ROUTE);
    }

    private static function errorSnippet(string $code): string
    {
        return 'mvx-active-campaign.productAlert.error.' . match ($code) {
            ProductAlertException::INVALID_EMAIL => 'email',
            ProductAlertException::CONSENT_REQUIRED => 'consent',
            ProductAlertException::ALREADY_AVAILABLE => 'alreadyAvailable',
            ProductAlertException::TOO_MANY_ALERTS => 'tooManyAlerts',
            ProductAlertException::TOO_MANY_REQUESTS => 'tooManyRequests',
            ProductAlertException::INVALID_TARGET_PRICE => 'targetPrice',
            default => 'unavailable',
        };
    }
}
