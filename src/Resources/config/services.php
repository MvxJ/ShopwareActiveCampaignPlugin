<?php

declare(strict_types=1);

use Mvx\ActiveCampaign\Api\ActiveCampaignClientFactory;
use Mvx\ActiveCampaign\Api\ConnectionTest\ConnectionTester;
use Mvx\ActiveCampaign\Api\Logging\ApiLogger;
use Mvx\ActiveCampaign\Api\Logging\Redactor;
use Mvx\ActiveCampaign\Api\RateLimit\AccountRateLimiter;
use Mvx\ActiveCampaign\Api\RateLimit\CooldownRegistry;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\param;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

/*
 * All classes below src/ are autowired and autoconfigured. Console commands register through
 * #[AsCommand] and message handlers through #[AsMessageHandler]. Shopware specific tags such as
 * entity definitions (shopware.entity.definition), entity indexers and scheduled tasks are added
 * explicitly by the tasks that introduce them.
 *
 * Lifecycle classes are excluded: they run while the plugin is inactive and are built by hand,
 * see Lifecycle\Uninstall\UninstallCleanerFactory.
 *
 * The Api layer is excluded from the automatic loading because most of its classes are
 * per-connection objects or DTOs; its few services are registered below.
 */
return static function (ContainerConfigurator $configurator): void {
    $parameters = $configurator->parameters();
    // Minimum distance between two requests of one ActiveCampaign account, per bucket (milliseconds).
    // 250 ms = 4 req/s steady, never more than 5 in a rolling second (limit: 5 req/s per account).
    $parameters->set('mvx_active_campaign.rate_limit.intervals_ms', [
        'default' => 250,
        'bulk_import_multi' => 600,
        'bulk_import_single' => 3000,
    ]);
    // Longer waits throw a RateLimitedException so that the message is retried later.
    $parameters->set('mvx_active_campaign.rate_limit.max_wait_seconds', 5.0);
    $parameters->set('mvx_active_campaign.api.timeout_seconds', 30.0);

    $services = $configurator->services()
        ->defaults()
        ->autowire()
        ->autoconfigure();

    $services->load('Mvx\\ActiveCampaign\\', '../../')
        ->exclude([
            '../../Resources/',
            '../../Migration/',
            '../../Lifecycle/',
            '../../Api/',
            '../../MvxActiveCampaign.php',
        ]);

    $services->load('Mvx\\ActiveCampaign\\Admin\\Controller\\', '../../Admin/Controller/')
        ->public();

    // Shared by all workers on hosts that share cache.app (and the lock store). Multi-host setups
    // need Redis for cache.app and LOCK_DSN.
    $services->set('cache.mvx_active_campaign.rate_limiter')
        ->parent('cache.app')
        ->private()
        ->tag('cache.pool');

    $services->set(Redactor::class);

    $services->set(ApiLogger::class)
        ->arg('$logger', service('monolog.logger.activecampaign'))
        ->tag('monolog.logger', ['channel' => 'activecampaign']);

    $services->set(CooldownRegistry::class)
        ->arg('$pool', service('cache.mvx_active_campaign.rate_limiter'));

    $services->set(AccountRateLimiter::class)
        ->arg('$pool', service('cache.mvx_active_campaign.rate_limiter'))
        ->arg('$bucketIntervalsMs', param('mvx_active_campaign.rate_limit.intervals_ms'))
        ->arg('$maxWaitSeconds', param('mvx_active_campaign.rate_limit.max_wait_seconds'));

    $services->set(ActiveCampaignClientFactory::class)
        ->arg('$timeoutSeconds', param('mvx_active_campaign.api.timeout_seconds'))
        ->public();

    $services->set(ConnectionTester::class)
        ->public();
};
