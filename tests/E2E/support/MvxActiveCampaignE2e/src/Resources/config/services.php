<?php

declare(strict_types=1);

use Mvx\ActiveCampaign\Tests\E2E\Support\MvxActiveCampaignE2e\Http\FakeActiveCampaignHttpClient;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\env;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

return static function (ContainerConfigurator $configurator): void {
    $configurator->parameters()->set('env(MVX_E2E_FAKE_AC_URL)', 'http://127.0.0.1:8080');

    $configurator->services()
        ->set(FakeActiveCampaignHttpClient::class)
        ->decorate('mvx_active_campaign.http_client')
        ->args([service('.inner'), env('MVX_E2E_FAKE_AC_URL')]);
};
