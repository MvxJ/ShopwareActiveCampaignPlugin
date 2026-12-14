<?php

declare(strict_types=1);

use Mvx\ActiveCampaign\Log\DatabaseLogHandler;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

/*
 * Event log of the administration: the "activecampaign" channel additionally writes warnings, errors
 * and audited records to activecampaign_log (Log\DatabaseLogHandler). The handler has its own name,
 * so it is merged with the shop's monolog configuration instead of replacing it.
 */
return static function (ContainerConfigurator $configurator): void {
    $configurator->extension('monolog', [
        'handlers' => [
            'mvx_active_campaign_database' => [
                'type' => 'service',
                'id' => DatabaseLogHandler::class,
                'channels' => ['activecampaign'],
            ],
        ],
    ]);
};
