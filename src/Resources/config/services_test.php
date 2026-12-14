<?php

declare(strict_types=1);

use Mvx\ActiveCampaign\Mapping\Field\FieldMappingProvider;
use Mvx\ActiveCampaign\Mapping\MailingList\ListMappingResolver;
use Mvx\ActiveCampaign\Mapping\Tag\TagRuleProvider;
use Mvx\ActiveCampaign\Sync\State\PayloadHasher;
use Mvx\ActiveCampaign\Sync\State\SyncStateStore;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpClient\MockHttpClient;

/*
 * Test environment only: ActiveCampaign is never called. Tests program the responses with
 * $container->get('mvx_active_campaign.http_client')->setResponseFactory(...), and the rate limiter
 * does not space requests. Services of the sync data model that have no consumer yet are kept public
 * so that tests can fetch them.
 */
return static function (ContainerConfigurator $configurator): void {
    $configurator->parameters()->set('mvx_active_campaign.rate_limit.intervals_ms', [
        'default' => 0,
        'bulk_import_multi' => 0,
        'bulk_import_single' => 0,
    ]);

    $services = $configurator->services();

    $services->set('mvx_active_campaign.http_client', MockHttpClient::class)
        ->public();

    foreach ([SyncStateStore::class, PayloadHasher::class, FieldMappingProvider::class, ListMappingResolver::class, TagRuleProvider::class] as $id) {
        $services->get($id)->public();
    }
};
