<?php

declare(strict_types=1);

use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

/*
 * Rate limits of the CMS form submits (Shopware's rate limiter, merged into shopware.api.rate_limiter;
 * checked on 6.6.10 and 6.7.17). Per IP and form element: 5 submits in 10 minutes; per e-mail
 * address: 3 per hour.
 */
return static function (ContainerConfigurator $configurator): void {
    $configurator->extension('shopware', [
        'api' => [
            'rate_limiter' => [
                'mvx_active_campaign_form' => [
                    'enabled' => true,
                    'policy' => 'fixed_window',
                    'limit' => 5,
                    'interval' => '10 minutes',
                ],
                'mvx_active_campaign_form_email' => [
                    'enabled' => true,
                    'policy' => 'fixed_window',
                    'limit' => 3,
                    'interval' => '60 minutes',
                ],
            ],
        ],
    ]);
};
