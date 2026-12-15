<?php

declare(strict_types=1);

use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

return static function (RoutingConfigurator $routes): void {
    $routes->import('../../Admin/Controller/', 'attribute');
    $routes->import('../../StoreApi/Route/', 'attribute');
    $routes->import('../../Storefront/Account/', 'attribute');
    $routes->import('../../Storefront/Cart/', 'attribute');
    $routes->import('../../Storefront/Form/', 'attribute');
    $routes->import('../../Storefront/ProductAlert/', 'attribute');
    $routes->import('../../Storefront/Tracking/', 'attribute');
    $routes->import('../../Webhook/Controller/', 'attribute');
    $routes->import('../../Coupon/Controller/', 'attribute');
};
