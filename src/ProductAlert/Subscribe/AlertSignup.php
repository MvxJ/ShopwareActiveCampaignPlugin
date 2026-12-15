<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\ProductAlert\Subscribe;

use Mvx\ActiveCampaign\Form\Submission\ConfirmToken;
use Mvx\ActiveCampaign\ProductAlert\Alert\AlertStatus;
use Mvx\ActiveCampaign\ProductAlert\Alert\AlertType;
use Mvx\ActiveCampaign\ProductAlert\Alert\NewAlert;
use Mvx\ActiveCampaign\ProductAlert\Alert\ProductAlertStore;
use Mvx\ActiveCampaign\ProductAlert\Delivery\AlertContentBuilder;
use Mvx\ActiveCampaign\ProductAlert\Delivery\RegisterAlertMessage;
use Mvx\ActiveCampaign\ProductAlert\Detection\AlertStateStore;
use Mvx\ActiveCampaign\ProductAlert\Detection\Observation;
use Mvx\ActiveCampaign\ProductAlert\Detection\ObservationLoader;
use Mvx\ActiveCampaign\ProductAlert\Detection\Transition;
use Mvx\ActiveCampaign\ProductAlert\ProductAlertException;
use Mvx\ActiveCampaign\ProductAlert\ProductAlertModule;
use Mvx\ActiveCampaign\ProductAlert\Settings\AlertSettings;
use Mvx\ActiveCampaign\ProductAlert\Settings\AlertSettingsProvider;
use Mvx\ActiveCampaign\Sync\Queue\SyncDispatcher;
use Psr\Log\LoggerInterface;
use Shopware\Core\Content\Newsletter\SalesChannel\NewsletterSubscribeRoute;
use Shopware\Core\Framework\Validation\DataBag\RequestDataBag;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

/**
 * Validates and stores a subscription. Logged-in customers subscribe with their account e-mail;
 * guests confirm by e-mail first (double opt-in per the connection's settings). Nothing reaches
 * ActiveCampaign in the request: an active alert queues its registration (contact, notification
 * list, tag). The product's current price and availability are stored as the baseline in the request,
 * so a change right after the subscribe counts. With the marketing checkbox ticked (when offered) the
 * person also subscribes to the newsletter (Shopware's consent and double opt-in).
 */
final readonly class AlertSignup
{
    public function __construct(
        private ProductAlertModule $module,
        private AlertSettingsProvider $settings,
        private ProductAlertStore $alerts,
        private ObservationLoader $loader,
        private AlertStateStore $states,
        private AlertContentBuilder $content,
        private AlertUrlBuilder $urls,
        private SyncDispatcher $dispatcher,
        private EventDispatcherInterface $events,
        /** core newsletter subscribe route: subscribeWithResponse() from 6.7, subscribe() on 6.6 */
        #[Autowire(service: NewsletterSubscribeRoute::class)]
        private object $newsletter,
        private ClockInterface $clock,
        #[Autowire(service: 'monolog.logger.activecampaign')]
        private LoggerInterface $logger,
    ) {
    }

    /**
     * Settings of the sales channel's connection, or null when alerts are off there.
     */
    public function settingsFor(SalesChannelContext $context): ?AlertSettings
    {
        $connection = $this->module->connectionFor($context->getSalesChannelId(), $context->getContext());

        return $connection === null ? null : $this->settings->forConnection($connection->getId());
    }

    public function signup(AlertRequest $request, SalesChannelContext $context): SignupResult
    {
        $connection = $this->module->connectionFor($context->getSalesChannelId(), $context->getContext()) ?? throw ProductAlertException::unavailable();
        $settings = $this->settings->forConnection($connection->getId());
        if (!$settings->isTypeEnabled($request->type)) {
            throw ProductAlertException::typeDisabled($request->type->value);
        }
        if (!$settings->consentMode->accepts($request->marketingConsent)) {
            throw ProductAlertException::consentRequired();
        }

        $customer = $context->getCustomer();
        $loggedIn = $customer !== null && !$customer->getGuest();
        $email = $loggedIn ? $customer->getEmail() : trim((string) $request->email);
        if (filter_var($email, \FILTER_VALIDATE_EMAIL) === false) {
            throw ProductAlertException::invalidEmail();
        }

        $anonymous = $this->loader->context($context->getSalesChannelId(), $context->getCurrencyId(), $context->getLanguageId());
        $product = $this->loader->load($anonymous, [$request->productId])[$request->productId] ?? throw ProductAlertException::productNotFound($request->productId);
        $observation = ObservationLoader::observation($product);
        if ($request->type === AlertType::BackInStock && $observation->inStock) {
            throw ProductAlertException::alreadyAvailable();
        }
        if ($request->targetPrice !== null && ($request->targetPrice <= 0 || ($observation->price !== null && $request->targetPrice >= $observation->price))) {
            throw ProductAlertException::invalidTargetPrice();
        }
        if ($loggedIn && $this->alerts->countOpenOfCustomer($customer->getId()) >= AlertSettings::MAX_ALERTS_PER_CUSTOMER) {
            throw ProductAlertException::tooManyAlerts(AlertSettings::MAX_ALERTS_PER_CUSTOMER);
        }

        $confirm = $settings->doubleOptIn->required($loggedIn);
        $baseUrl = $confirm || $settings->consentMode->subscribesNewsletter($request->marketingConsent) ? $this->urls->baseUrl($context, $request->storefrontUrl) : null;
        $token = $confirm ? ConfirmToken::generate() : null;
        $now = $this->clock->now();
        ['alert' => $alert, 'created' => $created] = $this->alerts->insert(new NewAlert(
            $connection->getId(),
            $context->getSalesChannelId(),
            $request->productId,
            $request->type,
            $email,
            $loggedIn ? $customer->getId() : null,
            $context->getLanguageId(),
            $context->getCurrencyId(),
            $observation->price,
            $request->type === AlertType::PriceDrop ? $request->targetPrice : null,
            $confirm ? AlertStatus::Pending : AlertStatus::Active,
            $token === null ? null : ConfirmToken::hash($token),
            $settings->consentMode->subscribesNewsletter($request->marketingConsent),
            $request->source,
            $now->modify('+' . $settings->ttlDays . ' days'),
        ), $now);

        $this->baseline($request->productId, $context, $observation, $now);

        if ($settings->consentMode->subscribesNewsletter($request->marketingConsent) && $baseUrl !== null) {
            $this->subscribeNewsletter($email, $baseUrl, $context);
        }

        if ($alert->status === AlertStatus::Pending) {
            if ($token !== null && $baseUrl !== null) {
                $this->events->dispatch(new ProductAlertDoubleOptInEvent(
                    $context->getContext(),
                    $context->getSalesChannelId(),
                    $email,
                    $this->urls->confirmUrl($baseUrl, $alert->id, $token),
                    $this->content->name($request->productId, $context->getLanguageId()),
                    $request->type->value,
                ), ProductAlertDoubleOptInEvent::EVENT_NAME);
            }

            return new SignupResult(SignupResult::PENDING, $alert);
        }

        if ($created) {
            $this->dispatcher->dispatch(new RegisterAlertMessage($connection->getId(), $alert->id));
        }

        return new SignupResult(SignupResult::ACTIVE, $alert);
    }

    /**
     * The product's state when the person subscribed (request and default currency); an existing state
     * is kept.
     */
    private function baseline(string $productId, SalesChannelContext $context, Observation $observation, \DateTimeImmutable $now): void
    {
        $channelId = $context->getSalesChannelId();
        $this->states->saveBaseline(Transition::evaluate(null, $productId, $channelId, $context->getCurrencyId(), $observation, 0.0, $now)->state, $now);
        $default = $this->loader->context($channelId);
        if ($default->getCurrencyId() !== $context->getCurrencyId()) {
            $current = $this->loader->observe($default, [$productId])[$productId];
            $this->states->saveBaseline(Transition::evaluate(null, $productId, $channelId, $default->getCurrencyId(), $current, 0.0, $now)->state, $now);
        }
    }

    private function subscribeNewsletter(string $email, string $baseUrl, SalesChannelContext $context): void
    {
        try {
            $data = new RequestDataBag(['email' => $email, 'option' => 'subscribe', 'storefrontUrl' => $baseUrl]);
            $route = $this->newsletter;
            if (method_exists($route, 'subscribeWithResponse')) {
                $route->subscribeWithResponse($data, $context, false);
            } elseif (method_exists($route, 'subscribe')) {
                $route->subscribe($data, $context, false);
            }
        } catch (\Throwable $error) {
            $this->logger->warning('Newsletter subscription of a product alert failed: {message}', ['message' => $error->getMessage()]);
        }
    }
}
