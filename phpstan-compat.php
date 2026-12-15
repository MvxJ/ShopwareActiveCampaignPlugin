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

/*
 * StoreApiResponse is generic from Shopware 6.7 on; the @extends tag of the plugin's responses is
 * unknown to 6.6.
 */
$ignoreErrors = [];
$storeApiResponse = __DIR__ . '/vendor/shopware/core/System/SalesChannel/StoreApiResponse.php';
if (is_file($storeApiResponse) && !str_contains((string) file_get_contents($storeApiResponse), '@template')) {
    $ignoreErrors[] = ['identifier' => 'generics.notGeneric', 'path' => __DIR__ . '/src/StoreApi/Route/FormSubmitResponse.php'];
    $ignoreErrors[] = ['identifier' => 'generics.notGeneric', 'path' => __DIR__ . '/src/StoreApi/Route/TrackingConsentResponse.php'];
    $ignoreErrors[] = ['identifier' => 'generics.notGeneric', 'path' => __DIR__ . '/src/StoreApi/Route/CustomerPreferencesResponse.php'];
    $ignoreErrors[] = ['identifier' => 'generics.notGeneric', 'path' => __DIR__ . '/src/StoreApi/Route/TrackingResponse.php'];
    $ignoreErrors[] = ['identifier' => 'generics.notGeneric', 'path' => __DIR__ . '/src/StoreApi/Route/ProductAlertResponse.php'];
    $ignoreErrors[] = ['identifier' => 'generics.notGeneric', 'path' => __DIR__ . '/src/StoreApi/Route/ChannelConsentResponse.php'];
}

return ['parameters' => ['excludePaths' => ['analyse' => $analyseExcludes], 'ignoreErrors' => $ignoreErrors]];
