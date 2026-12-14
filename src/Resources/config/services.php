<?php

declare(strict_types=1);

use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

/*
 * All classes below src/ are autowired and autoconfigured. Console commands register through
 * #[AsCommand] and message handlers through #[AsMessageHandler]. Shopware specific tags such as
 * entity definitions (shopware.entity.definition), entity indexers and scheduled tasks are added
 * explicitly by the tasks that introduce them.
 *
 * Lifecycle classes are excluded: they run while the plugin is inactive and are built by hand,
 * see Lifecycle\Uninstall\UninstallCleanerFactory.
 */
return static function (ContainerConfigurator $configurator): void {
    $services = $configurator->services()
        ->defaults()
        ->autowire()
        ->autoconfigure();

    $services->load('Mvx\\ActiveCampaign\\', '../../')
        ->exclude([
            '../../Resources/',
            '../../Migration/',
            '../../Lifecycle/',
            '../../MvxActiveCampaign.php',
        ]);

    $services->load('Mvx\\ActiveCampaign\\Admin\\Controller\\', '../../Admin/Controller/')
        ->public();
};
