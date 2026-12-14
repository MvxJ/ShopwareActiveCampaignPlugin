<?php

declare(strict_types=1);

use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpClient\MockHttpClient;

/*
 * Test environment only: ActiveCampaign is never called. Tests program the responses with
 * $container->get('mvx_active_campaign.http_client')->setResponseFactory(...), and the rate limiter
 * does not space requests.
 */
return static function (ContainerConfigurator $configurator): void {
    $configurator->parameters()->set('mvx_active_campaign.rate_limit.intervals_ms', [
        'default' => 0,
        'bulk_import_multi' => 0,
        'bulk_import_single' => 0,
    ]);

    $configurator->services()
        ->set('mvx_active_campaign.http_client', MockHttpClient::class)
        ->public();
};
