<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Storefront\Form;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Contact\ChannelConsent\ChannelConsentException;
use Mvx\ActiveCampaign\Form\FormException;
use Mvx\ActiveCampaign\Form\Submission\SubmissionStore;
use Mvx\ActiveCampaign\StoreApi\Route\AbstractFormConfirmRoute;
use Mvx\ActiveCampaign\StoreApi\Route\AbstractFormSubmitRoute;
use Shopware\Core\Content\Newsletter\SalesChannel\NewsletterSubscribeRoute;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\Framework\Validation\DataBag\RequestDataBag;
use Shopware\Core\Framework\Validation\Exception\ConstraintViolationException;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Storefront\Controller\StorefrontController;
use Shopware\Storefront\Framework\Routing\RequestTransformer;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Validator\Constraints\Email;
use Symfony\Component\Validator\Constraints\IsTrue;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\ConstraintViolationInterface;

/**
 * Storefront side of the native form elements: the submit (captcha first, then the Store API
 * route), the double opt-in link and the private form state (prefill and visibility), which keeps
 * customer data out of cached pages.
 */
#[Route(defaults: ['_routeScope' => ['storefront']])]
final class FormController extends StorefrontController
{
    public function __construct(
        private readonly AbstractFormSubmitRoute $submitRoute,
        private readonly AbstractFormConfirmRoute $confirmRoute,
        private readonly SubmissionStore $submissions,
        private readonly Connection $connection,
    ) {
    }

    #[Route(
        path: '/mvx-active-campaign/form/state',
        name: 'frontend.mvx-active-campaign.form.state',
        defaults: ['XmlHttpRequest' => true],
        methods: ['GET'],
    )]
    public function state(SalesChannelContext $context): JsonResponse
    {
        $customer = $context->getCustomer();
        $state = ['loggedIn' => false, 'prefill' => (object) [], 'subscribedLists' => [], 'newsletter' => false];
        if ($customer !== null && !$customer->getGuest()) {
            $state = [
                'loggedIn' => true,
                'prefill' => ['email' => $customer->getEmail(), 'firstName' => $customer->getFirstName(), 'lastName' => $customer->getLastName()],
                'subscribedLists' => $this->submissions->subscribedLists($customer->getEmail(), $context->getSalesChannelId()),
                'newsletter' => $this->isNewsletterSubscriber($customer->getEmail(), $context->getSalesChannelId()),
            ];
        }

        $response = new JsonResponse($state);
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }

    #[Route(
        path: '/mvx-active-campaign/form/{slotId}',
        name: 'frontend.mvx-active-campaign.form.submit',
        requirements: ['slotId' => '[0-9a-fA-F]{32}'],
        defaults: ['XmlHttpRequest' => true, '_captcha' => true],
        methods: ['POST'],
    )]
    public function submit(string $slotId, RequestDataBag $data, SalesChannelContext $context, Request $request): JsonResponse
    {
        $storefrontUrl = $request->attributes->get(RequestTransformer::STOREFRONT_URL);
        $data->set('storefrontUrl', \is_string($storefrontUrl) ? $storefrontUrl : null);

        try {
            $result = $this->submitRoute->submit($slotId, $data, $context, $request);
        } catch (ConstraintViolationException $e) {
            $errors = [];
            foreach ($e->getViolations() as $violation) {
                $errors[] = ['pointer' => $violation->getPropertyPath(), 'message' => $this->violationMessage($violation)];
            }

            return new JsonResponse(['status' => 'invalid', 'errors' => $errors], Response::HTTP_BAD_REQUEST);
        } catch (FormException $e) {
            $tooMany = $e->getStatusCode() === Response::HTTP_TOO_MANY_REQUESTS;
            $response = new JsonResponse([
                'status' => 'error',
                'message' => $this->trans($tooMany ? 'mvx-active-campaign.form.error.tooManyRequests' : 'mvx-active-campaign.form.error.unavailable'),
            ], $e->getStatusCode());
            if ($tooMany && $e->retryAfter() !== null) {
                $response->headers->set('Retry-After', (string) $e->retryAfter());
            }

            return $response;
        }

        return new JsonResponse(['status' => $result->getStatus(), 'message' => $result->getMessage()]);
    }

    #[Route(
        path: '/mvx-active-campaign/form/confirm/{id}/{token}',
        name: 'frontend.mvx-active-campaign.form.confirm',
        requirements: ['id' => '[0-9a-fA-F]{32}', 'token' => '[A-Za-z0-9_-]{16,128}'],
        methods: ['GET'],
    )]
    public function confirm(string $id, string $token, SalesChannelContext $context): RedirectResponse
    {
        try {
            $result = $this->confirmRoute->confirm(new RequestDataBag(['id' => $id, 'token' => $token]), $context);
            $this->addFlash(self::SUCCESS, $result->getMessage());
        } catch (FormException) {
            $this->addFlash(self::DANGER, $this->trans('mvx-active-campaign.form.error.invalidConfirmation'));
        }

        return $this->redirectToRoute('frontend.home.page');
    }

    /**
     * Shopware rewrites violation codes to "VIOLATION::<error name>"; plain Symfony codes are accepted too.
     */
    private function violationMessage(ConstraintViolationInterface $violation): string
    {
        $code = str_replace('VIOLATION::', '', (string) $violation->getCode());

        return $this->trans(match ($code) {
            NotBlank::IS_BLANK_ERROR, 'IS_BLANK_ERROR' => 'mvx-active-campaign.form.error.required',
            IsTrue::NOT_TRUE_ERROR, 'NOT_TRUE_ERROR' => 'mvx-active-campaign.form.error.consent',
            Email::INVALID_FORMAT_ERROR, 'INVALID_FORMAT_ERROR' => 'mvx-active-campaign.form.error.email',
            ChannelConsentException::PHONE_INVALID => 'mvx-active-campaign.channelConsent.error.phone',
            default => 'mvx-active-campaign.form.error.invalid',
        });
    }

    private function isNewsletterSubscriber(string $email, string $salesChannelId): bool
    {
        return $this->connection->fetchOne(
            'SELECT 1 FROM `newsletter_recipient` WHERE `email` = :email AND `sales_channel_id` = :channel AND `status` IN (:statuses) LIMIT 1',
            [
                'email' => $email,
                'channel' => Uuid::fromHexToBytes($salesChannelId),
                'statuses' => [NewsletterSubscribeRoute::STATUS_OPT_IN, NewsletterSubscribeRoute::STATUS_DIRECT],
            ],
            ['statuses' => ArrayParameterType::STRING],
        ) !== false;
    }
}
