<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Storefront\Tracking;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Config\BusinessEvent;
use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Connection\ConnectionModuleGate;
use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Subscriber\BusinessEvent\BusinessEventPublisher;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Mvx\ActiveCampaign\Tracking\Consent\TrackingConsentInterface;
use Mvx\ActiveCampaign\Tracking\Event\CustomEventName;
use Mvx\ActiveCampaign\Tracking\Event\EventDataBuilder;
use Mvx\ActiveCampaign\Tracking\Event\EventTracker;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Storefront\Controller\StorefrontController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Beacon of the storefront tracking plugin, called only after the visitor's consent.
 *
 * Page views, category views and searches are tracked here and not from the page events, because
 * the HTTP cache serves cached pages without running them. The answer carries the e-mail of a
 * logged-in customer for site tracking and is never cached. Anonymous visitors only get
 * {email: null}: nothing is tracked for them.
 */
#[Route(defaults: ['_routeScope' => ['storefront']])]
final class TrackingController extends StorefrontController
{
    public function __construct(
        private readonly TrackingConsentInterface $consent,
        private readonly ConnectionModuleGate $gate,
        private readonly BusinessEventPublisher $publisher,
        private readonly EventTracker $tracker,
        private readonly Connection $connection,
        private readonly ConnectionResolver $resolver,
    ) {
    }

    #[Route(
        path: '/mvx-active-campaign/tracking/page',
        name: 'frontend.mvx-active-campaign.tracking.page',
        defaults: ['XmlHttpRequest' => true],
        methods: ['POST'],
    )]
    public function page(Request $request, SalesChannelContext $context): JsonResponse
    {
        $customer = $context->getCustomer();
        if ($customer === null || !$this->consent->isGranted()) {
            return self::answer(null);
        }

        $page = self::body($request)['page'] ?? null;
        $event = \is_array($page) ? $this->pageEvent($page) : null;
        if ($event !== null && $request->hasSession() && BeaconThrottle::allow($request->getSession(), $event[0]->value . ':' . json_encode($event[1]), time())) {
            $this->publisher->publish($event[0], $context->getSalesChannelId(), SyncEntity::Customer, $customer->getId(), $event[1], $context->getContext());
        }

        $site = $this->gate->isEnabled(Module::SiteTracking, $context->getSalesChannelId(), $context->getContext());
        // data minimisation: without identifyVisitors site tracking stays anonymous (setEmail is never called)
        $identify = $site && ($this->resolver->forSalesChannel($context->getSalesChannelId(), $context->getContext())?->getPersonalData()->identifyVisitors ?? true);

        return self::answer($identify ? $customer->getEmail() : null);
    }

    #[Route(
        path: '/mvx-active-campaign/tracking/event',
        name: 'frontend.mvx-active-campaign.tracking.event',
        defaults: ['XmlHttpRequest' => true],
        methods: ['POST'],
    )]
    public function event(Request $request, SalesChannelContext $context): JsonResponse
    {
        $customer = $context->getCustomer();
        $body = self::body($request);
        $name = \is_string($body['name'] ?? null) ? CustomEventName::normalize($body['name']) : null;
        if ($customer === null || $name === null || !$this->consent->isGranted() || !$request->hasSession()) {
            return self::answer(null, false);
        }

        $connection = $this->tracker->connectionFor($context->getSalesChannelId(), $context->getContext());
        if ($connection === null || !\in_array($name, $connection->getCustomTrackingEvents(), true)) {
            return self::answer(null, false);
        }

        $data = \is_string($body['data'] ?? null) ? EventDataBuilder::truncate($body['data']) : null;
        $tracked = BeaconThrottle::allow($request->getSession(), 'custom:' . $name . ':' . $data, time())
            && $this->tracker->track($context->getSalesChannelId(), $connection->getId(), $name, $customer->getEmail(), $data, $context->getContext());

        return self::answer(null, $tracked);
    }

    /**
     * @param array<mixed> $page
     *
     * @return array{BusinessEvent, array<string, scalar|null>}|null
     */
    private function pageEvent(array $page): ?array
    {
        $type = $page['type'] ?? null;
        if ($type === 'search') {
            $term = \is_string($page['term'] ?? null) ? EventDataBuilder::truncate($page['term']) : null;

            return $term === null ? null : [BusinessEvent::Search, ['term' => $term]];
        }

        $id = \is_string($page['id'] ?? null) ? strtolower($page['id']) : '';
        if (!Uuid::isValid($id)) {
            return null;
        }

        return match ($type) {
            'product' => $this->exists('product', $id) ? [BusinessEvent::ProductViewed, ['productId' => $id]] : null,
            'category' => $this->exists('category', $id) ? [BusinessEvent::CategoryViewed, ['categoryId' => $id]] : null,
            default => null,
        };
    }

    private function exists(string $table, string $id): bool
    {
        return $this->connection->fetchOne(
            \sprintf('SELECT 1 FROM `%s` WHERE `id` = :id AND `version_id` = :version', $table),
            ['id' => Uuid::fromHexToBytes($id), 'version' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)],
        ) !== false;
    }

    /**
     * @return array<mixed>
     */
    private static function body(Request $request): array
    {
        $body = json_decode((string) $request->getContent(), true);

        return \is_array($body) ? $body : [];
    }

    private static function answer(?string $email, ?bool $tracked = null): JsonResponse
    {
        $response = new JsonResponse($tracked === null ? ['email' => $email] : ['tracked' => $tracked]);
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }
}
