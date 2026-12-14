<?php

declare(strict_types=1);

use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

return static function (RoutingConfigurator $routes): void {
    $routes->import('../../Admin/Controller/', 'attribute');
    $routes->import('../../Storefront/Cart/', 'attribute');
    $routes->import('../../Storefront/Tracking/', 'attribute');
    $routes->import('../../Webhook/Controller/', 'attribute');
};
