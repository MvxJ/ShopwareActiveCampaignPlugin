<?php

declare(strict_types=1);

use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

/*
 * Test environment: in-memory transports (serialized, so tests also cover the message format).
 */
return static function (ContainerConfigurator $configurator): void {
    $configurator->parameters()
        ->set('env(MVX_ACTIVE_CAMPAIGN_MESSENGER_DSN)', 'in-memory://?serialize=true')
        ->set('env(MVX_ACTIVE_CAMPAIGN_MESSENGER_BULK_DSN)', 'in-memory://?serialize=true');
};
