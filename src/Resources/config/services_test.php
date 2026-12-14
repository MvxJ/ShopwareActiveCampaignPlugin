<?php

declare(strict_types=1);

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Contact\Settings\ContactSettingsProvider;
use Mvx\ActiveCampaign\Ecom\Cart\CartScanner;
use Mvx\ActiveCampaign\Ecom\Cart\CartStore;
use Mvx\ActiveCampaign\Ecom\Settings\EcomSettingsProvider;
use Mvx\ActiveCampaign\Indexer\ChannelConnectionMap;
use Mvx\ActiveCampaign\Indexer\RecordChangeProcessor;
use Mvx\ActiveCampaign\Mapping\Field\FieldMappingProvider;
use Mvx\ActiveCampaign\Mapping\MailingList\ListMappingResolver;
use Mvx\ActiveCampaign\Mapping\Tag\TagRuleProvider;
use Mvx\ActiveCampaign\Sync\Aggregate\CustomerAggregateLoader;
use Mvx\ActiveCampaign\Sync\Engine\FailedSyncRetrier;
use Mvx\ActiveCampaign\Sync\Engine\FailureClassifier;
use Mvx\ActiveCampaign\Sync\Engine\FailureRecorder;
use Mvx\ActiveCampaign\Sync\Engine\RecordLock;
use Mvx\ActiveCampaign\Sync\Engine\SyncGate;
use Mvx\ActiveCampaign\Sync\Engine\SyncRetryPolicy;
use Mvx\ActiveCampaign\Sync\Payload\PayloadBuilderInterface;
use Mvx\ActiveCampaign\Sync\Payload\PayloadFactory;
use Mvx\ActiveCampaign\Sync\Queue\SyncDispatcher;
use Mvx\ActiveCampaign\Sync\State\PayloadHasher;
use Mvx\ActiveCampaign\Sync\State\SyncStateStore;
use Mvx\ActiveCampaign\Tests\Integration\Indexer\TestPayloadBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpClient\MockHttpClient;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

/*
 * Test environment only: ActiveCampaign is never called. Tests program the responses with
 * $container->get('mvx_active_campaign.http_client')->setResponseFactory(...), and the rate limiter
 * does not space requests. Services of the sync data model that have no consumer yet are kept public
 * so that tests can fetch them, and so are the engine services: tests build the handlers with fake
 * payload builders and writers.
 *
 * The indexer tests need payload builders inside the container (most production builders come with
 * later tasks): the test builders of tests/Integration/Indexer are registered when the test classes
 * can be loaded (tests/bootstrap.php registers them before the kernel is built). They are disabled
 * until a test enables them; the contact test builders decorate the production contact builders
 * and delegate to them while disabled.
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
        SyncRetryPolicy::class, RecordLock::class, RecordChangeProcessor::class, ChannelConnectionMap::class,
        CustomerAggregateLoader::class, ContactSettingsProvider::class, EcomSettingsProvider::class, CartStore::class, CartScanner::class,
        PayloadFactory::class,
    ] as $id) {
        $services->get($id)->public();
    }

    if (class_exists(TestPayloadBuilder::class)) {
        foreach (TestPayloadBuilder::DEFINITIONS as $suffix => [$entity, $remoteType]) {
            $definition = $services->set('mvx_active_campaign.test.payload_builder.' . $suffix, TestPayloadBuilder::class)
                ->public();
            $production = TestPayloadBuilder::PRODUCTION_BUILDERS[$suffix] ?? null;
            if ($production === null) {
                $definition->args([$entity, $remoteType, service(Connection::class), service(CustomerAggregateLoader::class)])
                    ->tag(PayloadBuilderInterface::TAG);

                continue;
            }
            // Production builders exist for contacts: the test builder decorates them (and takes over
            // their tag) and delegates to them while it is disabled.
            $definition->decorate($production)
                ->args([$entity, $remoteType, service(Connection::class), service(CustomerAggregateLoader::class), service('.inner')]);
        }
    }
};
