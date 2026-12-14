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

// Project installation (vendor/shopware/core) or a shopware/shopware checkout (src/Core), as used in CI
$testBootstrapper = array_values(array_filter(
    [$shopRoot . '/vendor/shopware/core/TestBootstrapper.php', $shopRoot . '/src/Core/TestBootstrapper.php'],
    'is_file',
))[0] ?? null;

if (!$standalone && $testBootstrapper !== null) {
    require_once $testBootstrapper;

    $bootstrapper = (new TestBootstrapper())
        ->setProjectDir($shopRoot)
        ->addCallingPlugin(dirname(__DIR__) . '/composer.json')
        ->addActivePlugins('MvxActiveCampaign')
        ->setForceInstallPlugins(true);

    // Test classes must be loadable before the kernel is built: services_test.php registers the
    // test payload builders of the indexer tests.
    $bootstrapper->getClassLoader()->addPsr4('Mvx\\ActiveCampaign\\Tests\\', __DIR__);
    $bootstrapper->bootstrap();

    return;
}

require dirname(__DIR__) . '/vendor/autoload.php';
