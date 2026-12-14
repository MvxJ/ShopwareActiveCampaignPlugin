<?php

declare(strict_types=1);

use Shopware\Core\TestBootstrapper;

/*
 * Inside a shop (plugin in custom/plugins/MvxActiveCampaign) the Shopware test bootstrapper is used,
 * which boots the shop kernel with this plugin installed and active. That is required for the
 * Integration suite. Standalone (plugin checkout with its own vendor/) only the Unit suite can run.
 */
$shopRoot = dirname(__DIR__, 4);
$standalone = ($_SERVER['MVX_TEST_STANDALONE'] ?? getenv('MVX_TEST_STANDALONE')) === '1';

if (!$standalone && is_file($shopRoot . '/vendor/shopware/core/TestBootstrapper.php')) {
    require_once $shopRoot . '/vendor/shopware/core/TestBootstrapper.php';

    $loader = (new TestBootstrapper())
        ->setProjectDir($shopRoot)
        ->addCallingPlugin(dirname(__DIR__) . '/composer.json')
        ->addActivePlugins('MvxActiveCampaign')
        ->setForceInstallPlugins(true)
        ->bootstrap()
        ->getClassLoader();

    $loader->addPsr4('Mvx\\ActiveCampaign\\Tests\\', __DIR__);

    return;
}

require dirname(__DIR__) . '/vendor/autoload.php';
