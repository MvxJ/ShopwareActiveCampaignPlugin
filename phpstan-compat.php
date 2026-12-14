<?php

declare(strict_types=1);

/*
 * PHPStan settings that depend on the installed Shopware version (CI analyses 6.6 and 6.7).
 * Shopware 6.6 has no CookieGroupCollectEvent, so the cookie listener for 6.7.3+ is not analysed
 * there (services.php registers it only when the event exists).
 */
$analyseExcludes = [];
if (!is_file(__DIR__ . '/vendor/shopware/core/Content/Cookie/Event/CookieGroupCollectEvent.php')) {
    $analyseExcludes[] = __DIR__ . '/src/Storefront/Cookie/TrackingCookieListener.php';
}

return ['parameters' => ['excludePaths' => ['analyse' => $analyseExcludes]]];
