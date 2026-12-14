<?php

declare(strict_types=1);

use Mvx\ActiveCampaign\Mapping\Field\FieldMappingProvider;
use Mvx\ActiveCampaign\Mapping\MailingList\ListMappingResolver;
use Mvx\ActiveCampaign\Mapping\Tag\TagRuleProvider;
use Mvx\ActiveCampaign\Sync\Engine\FailedSyncRetrier;
use Mvx\ActiveCampaign\Sync\Engine\FailureClassifier;
use Mvx\ActiveCampaign\Sync\Engine\FailureRecorder;
use Mvx\ActiveCampaign\Sync\Engine\RecordLock;
use Mvx\ActiveCampaign\Sync\Engine\SyncGate;
use Mvx\ActiveCampaign\Sync\Engine\SyncRetryPolicy;
use Mvx\ActiveCampaign\Sync\Queue\SyncDispatcher;
use Mvx\ActiveCampaign\Sync\State\PayloadHasher;
use Mvx\ActiveCampaign\Sync\State\SyncStateStore;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpClient\MockHttpClient;

/*
 * Test environment only: ActiveCampaign is never called. Tests program the responses with
 * $container->get('mvx_active_campaign.http_client')->setResponseFactory(...), and the rate limiter
 * does not space requests. Services of the sync data model that have no consumer yet are kept public
 * so that tests can fetch them, and so are the engine services: tests build the handlers with fake
 * payload builders and writers.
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

    foreach ([
        SyncStateStore::class, PayloadHasher::class, FieldMappingProvider::class, ListMappingResolver::class, TagRuleProvider::class,
        SyncDispatcher::class, FailedSyncRetrier::class, FailureClassifier::class, FailureRecorder::class, SyncGate::class,
        SyncRetryPolicy::class, RecordLock::class,
    ] as $id) {
        $services->get($id)->public();
    }
};
