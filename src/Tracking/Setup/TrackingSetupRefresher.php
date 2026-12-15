<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tracking\Setup;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Api\ActiveCampaignClient;
use Mvx\ActiveCampaign\Api\Exception\PermanentApiException;
use Mvx\ActiveCampaign\Config\BusinessEvent;
use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Config\ModuleConfig;
use Mvx\ActiveCampaign\Connection\Cache\StorefrontCacheInvalidator;
use Mvx\ActiveCampaign\Connection\ConnectionModuleGate;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Mvx\ActiveCampaign\Coupon\Redemption\CouponRedemptionSubscriber;
use Mvx\ActiveCampaign\Flow\Setup\FlowEventNameCollector;
use Mvx\ActiveCampaign\ProductAlert\Alert\AlertType;
use Mvx\ActiveCampaign\Sync\Metadata\MetadataRefresherInterface;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Prepares the ActiveCampaign account for site and event tracking. Runs with the metadata refresh
 * (hourly, on connection, channel and domain changes, and from the administration). Every step is
 * idempotent and add-only; the result is stored in activecampaign_connection.tracking_setup for the
 * administration:
 *
 *  - site tracking: switched on, account id read from the tracking code, hosts of all sales
 *    channel domains whitelisted (a forbidden answer is recorded, never retried in a loop);
 *  - event tracking: switched on, names of the switched-on tracked events, of the custom events and
 *    of the track event flow actions registered.
 *
 * Conversions are not created: ActiveCampaign has no documented API for the conversion trigger,
 * see docs/user-guide/en/06-tracking.md for the manual step.
 */
final readonly class TrackingSetupRefresher implements MetadataRefresherInterface
{
    public function __construct(
        private Connection $connection,
        private ModuleConfig $moduleConfig,
        private TrackingHosts $hosts,
        private FlowEventNameCollector $flowEventNames,
        private ClockInterface $clock,
        #[Autowire(service: 'monolog.logger.activecampaign')]
        private LoggerInterface $logger,
        private ?StorefrontCacheInvalidator $storefrontCache = null,
    ) {
    }

    public function refresh(ActiveCampaignClient $client, ConnectionEntity $connection): void
    {
        $site = $this->isOn($connection, Module::SiteTracking);
        $events = $this->isOn($connection, Module::EventTracking);
        if (!$site && !$events) {
            return;
        }

        $tracking = $client->tracking();
        $previous = $connection->getTrackingSetup();
        $errors = [];
        $setup = ['checkedAt' => $this->clock->now()->format(\DATE_ATOM)];

        if ($site) {
            $setup['siteTracking'] = $this->step($errors, 'siteTracking', static fn () => $tracking->enableSiteTracking());
            $code = '';
            $this->step($errors, 'siteTrackingCode', static function () use ($tracking, &$code): void {
                $code = $tracking->siteTrackingCode();
            });
            $setup['accountId'] = TrackingCodeParser::accountId($code) ?? (\is_string($previous['accountId'] ?? null) ? $previous['accountId'] : null);
            $setup['domains'] = DomainWhitelister::whitelist($tracking, $this->hosts->forConnection($connection->getId()));
        }

        if ($events) {
            $setup['eventTracking'] = $this->step($errors, 'eventTracking', static fn () => $tracking->enableEventTracking());
            $names = [];
            $eventNames = array_values(array_unique([...self::eventNames($connection), ...$this->flowEventNames->names()]));
            $this->step($errors, 'eventNames', static function () use ($tracking, $eventNames, &$names): void {
                $names = EventNameRegistrar::register($tracking, $eventNames);
            });
            $setup['eventNames'] = $names;
        }

        $setup['errors'] = $errors;
        $this->connection->executeStatement(
            'UPDATE `activecampaign_connection` SET `tracking_setup` = :setup WHERE `id` = :id',
            ['setup' => json_encode($setup, \JSON_THROW_ON_ERROR), 'id' => Uuid::fromHexToBytes($connection->getId())],
        );
        if (($setup['accountId'] ?? null) !== ($previous['accountId'] ?? null)) {
            // the storefront pages carry the site tracking account id
            $this->storefrontCache?->invalidate();
        }
    }

    /**
     * @return list<string> names of the switched-on tracked events, coupon_redeemed (coupons module), back_in_stock and price_drop (product alerts) and the custom events
     */
    public static function eventNames(ConnectionEntity $connection): array
    {
        $names = [];
        foreach (BusinessEvent::cases() as $event) {
            if ($event->isTracked() && $connection->isEventToggled($event)) {
                $names[] = $event->value;
            }
        }

        if ($connection->isModuleToggled(Module::Coupons)) {
            $names[] = CouponRedemptionSubscriber::EVENT_NAME;
        }
        if ($connection->isModuleToggled(Module::ProductAlerts)) {
            array_push($names, ...AlertType::eventNames());
        }

        return array_values(array_unique([...$names, ...$connection->getCustomTrackingEvents()]));
    }

    /**
     * Runs one step; a permanent error (plan, permission, validation) is recorded and the next step
     * runs, a temporary error retries the whole refresh through the queue.
     *
     * @param list<array{step: string, status: ?int, message: string}> $errors
     * @param callable(): void                                           $step
     */
    private function step(array &$errors, string $name, callable $step): string
    {
        try {
            $step();

            return 'ok';
        } catch (PermanentApiException $e) {
            $errors[] = ['step' => $name, 'status' => $e->getStatusCode(), 'message' => mb_substr($e->getMessage(), 0, 255)];
            $this->logger->warning('ActiveCampaign tracking setup step failed: {step}', ['step' => $name, 'status' => $e->getStatusCode(), 'message' => $e->getMessage()]);

            return \in_array($e->getStatusCode(), [402, 403], true) ? 'forbidden' : 'failed';
        }
    }

    private function isOn(ConnectionEntity $connection, Module $module): bool
    {
        return $this->moduleConfig->isEnabled($module) && ConnectionModuleGate::allows($connection, $module);
    }
}
