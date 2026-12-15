<?php

declare(strict_types=1);

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Connection\Write\ConnectionTestRunner;
use Mvx\ActiveCampaign\Contact\Settings\ContactSettingsProvider;
use Mvx\ActiveCampaign\Ecom\Cart\CartScanner;
use Mvx\ActiveCampaign\Ecom\Cart\CartStore;
use Mvx\ActiveCampaign\Ecom\Product\CatalogSettingsProvider;
use Mvx\ActiveCampaign\Ecom\Settings\EcomSettingsProvider;
use Mvx\ActiveCampaign\Indexer\ChannelConnectionMap;
use Mvx\ActiveCampaign\Indexer\RecordChangeProcessor;
use Mvx\ActiveCampaign\Log\LogPruner;
use Mvx\ActiveCampaign\Log\LogStore;
use Mvx\ActiveCampaign\Mapping\Field\FieldMappingProvider;
use Mvx\ActiveCampaign\Mapping\MailingList\ListMappingResolver;
use Mvx\ActiveCampaign\Mapping\Tag\TagRuleProvider;
use Mvx\ActiveCampaign\Report\RefreshReportHandler;
use Mvx\ActiveCampaign\Report\ReportRefresher;
use Mvx\ActiveCampaign\Report\ReportSnapshotStore;
use Mvx\ActiveCampaign\Sync\Aggregate\CustomerAggregateLoader;
use Mvx\ActiveCampaign\Sync\Engine\FailedSyncRetrier;
use Mvx\ActiveCampaign\Sync\Engine\FailureClassifier;
use Mvx\ActiveCampaign\Sync\Engine\FailureRecorder;
use Mvx\ActiveCampaign\Sync\Engine\RecordLock;
use Mvx\ActiveCampaign\Sync\Engine\SyncGate;
use Mvx\ActiveCampaign\Sync\Engine\SyncRetryPolicy;
use Mvx\ActiveCampaign\Sync\Payload\PayloadFactory;
use Mvx\ActiveCampaign\Sync\Queue\SyncDispatcher;
use Mvx\ActiveCampaign\Sync\Resync\ConnectionResyncHandler;
use Mvx\ActiveCampaign\Sync\State\PayloadHasher;
use Mvx\ActiveCampaign\Sync\State\SyncStateStore;
use Mvx\ActiveCampaign\Tests\Integration\Indexer\TestPayloadBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpClient\MockHttpClient;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

/*
 * Test environment only: ActiveCampaign is never called. Tests program the responses with
 * $container->get('mvx_active_campaign.http_client')->setResponseFactory(...), and the rate limiter
 * does not space requests unless MVX_TEST_RATE_LIMIT_*_MS are set (performance suite). Services
 * of the sync data model that have no consumer yet are kept public so that tests can fetch them,
 * and so are the engine services: tests build the handlers with fake payload builders and writers.
 *
 * The indexer tests need payload builders inside the container (most production builders come with
 * later tasks): the test builders of tests/Integration/Indexer are registered when the test classes
 * can be loaded (tests/bootstrap.php registers them before the kernel is built). They are disabled
 * until a test enables them; they decorate the production builders and delegate to them while
 * disabled.
 */
return static function (ContainerConfigurator $configurator): void {
    // No spacing by default. The performance suite sets the production intervals (250, 600, 3000).
    $configurator->parameters()
        ->set('env(MVX_TEST_RATE_LIMIT_DEFAULT_MS)', '0')
        ->set('env(MVX_TEST_RATE_LIMIT_BULK_MULTI_MS)', '0')
        ->set('env(MVX_TEST_RATE_LIMIT_BULK_SINGLE_MS)', '0')
        ->set('mvx_active_campaign.rate_limit.intervals_ms', [
            'default' => '%env(int:MVX_TEST_RATE_LIMIT_DEFAULT_MS)%',
            'bulk_import_multi' => '%env(int:MVX_TEST_RATE_LIMIT_BULK_MULTI_MS)%',
            'bulk_import_single' => '%env(int:MVX_TEST_RATE_LIMIT_BULK_SINGLE_MS)%',
        ]);

    $services = $configurator->services();

    $services->set('mvx_active_campaign.http_client', MockHttpClient::class)
        ->public();

    foreach ([
        SyncStateStore::class, PayloadHasher::class, FieldMappingProvider::class, ListMappingResolver::class, TagRuleProvider::class,
        SyncDispatcher::class, FailedSyncRetrier::class, FailureClassifier::class, FailureRecorder::class, SyncGate::class,
        SyncRetryPolicy::class, RecordLock::class, RecordChangeProcessor::class, ChannelConnectionMap::class,
        CustomerAggregateLoader::class, ContactSettingsProvider::class, EcomSettingsProvider::class, CartStore::class, CartScanner::class,
        PayloadFactory::class, CatalogSettingsProvider::class, LogStore::class, LogPruner::class, ConnectionResyncHandler::class,
        ConnectionTestRunner::class, ReportRefresher::class, RefreshReportHandler::class, ReportSnapshotStore::class,
    ] as $id) {
        $services->get($id)->public();
    }

    if (class_exists(TestPayloadBuilder::class)) {
        foreach (TestPayloadBuilder::DEFINITIONS as $suffix => [$entity, $remoteType]) {
            $definition = $services->set('mvx_active_campaign.test.payload_builder.' . $suffix, TestPayloadBuilder::class)
                ->public();
            // The test builder decorates the production builder (and takes over its tag) and
            // delegates to it while it is disabled.
            $definition->decorate(TestPayloadBuilder::PRODUCTION_BUILDERS[$suffix])
                ->args([$entity, $remoteType, service(Connection::class), service(CustomerAggregateLoader::class), service('.inner')]);
        }
    }
};
