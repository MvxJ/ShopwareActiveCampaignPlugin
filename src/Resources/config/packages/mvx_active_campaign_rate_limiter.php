<?php

declare(strict_types=1);

use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

/*
 * Rate limits on Shopware's rate limiter (merged into shopware.api.rate_limiter; checked on 6.6.10
 * and 6.7.17). CMS form submits per IP and form element: 5 in 10 minutes; per e-mail address: 3 per
 * hour. Preference changes (Store API, account page) per customer: 20 in 10 minutes. Custom events
 * of the Store API per customer: 30 per minute. Product alert subscribes per IP: 5 in 10 minutes; per
 * e-mail address: 3 per hour.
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
                'mvx_active_campaign_preferences' => [
                    'enabled' => true,
                    'policy' => 'fixed_window',
                    'limit' => 20,
                    'interval' => '10 minutes',
                ],
                'mvx_active_campaign_alert' => [
                    'enabled' => true,
                    'policy' => 'fixed_window',
                    'limit' => 5,
                    'interval' => '10 minutes',
                ],
                'mvx_active_campaign_alert_email' => [
                    'enabled' => true,
                    'policy' => 'fixed_window',
                    'limit' => 3,
                    'interval' => '60 minutes',
                ],
                'mvx_active_campaign_track_event' => [
                    'enabled' => true,
                    'policy' => 'fixed_window',
                    'limit' => 30,
                    'interval' => '1 minute',
                ],
            ],
        ],
    ]);
};
