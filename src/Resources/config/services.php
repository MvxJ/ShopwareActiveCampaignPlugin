<?php

declare(strict_types=1);

use Mvx\ActiveCampaign\Api\ActiveCampaignClientFactory;
use Mvx\ActiveCampaign\Api\ConnectionTest\ConnectionTester;
use Mvx\ActiveCampaign\Api\EventTracking\EventTrackingClient;
use Mvx\ActiveCampaign\Api\Logging\ApiLogger;
use Mvx\ActiveCampaign\Api\Logging\Redactor;
use Mvx\ActiveCampaign\Api\RateLimit\AccountRateLimiter;
use Mvx\ActiveCampaign\Api\RateLimit\CooldownRegistry;
use Mvx\ActiveCampaign\Cms\Resolver\EmbedFormCmsElementResolver;
use Mvx\ActiveCampaign\Cms\Resolver\NativeFormCmsElementResolver;
use Mvx\ActiveCampaign\Cms\Resolver\NewsletterFormCmsElementResolver;
use Mvx\ActiveCampaign\Cms\Resolver\ProductAlertCmsElementResolver;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionDefinition;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionSalesChannelDefinition;
use Mvx\ActiveCampaign\Connection\Secret\SecretKey;
use Mvx\ActiveCampaign\Contact\Request\ContactRequestFactory;
use Mvx\ActiveCampaign\Contact\Tag\Change\TagRecheckTask;
use Mvx\ActiveCampaign\Contact\Tag\Remote\RemoteTagStore;
use Mvx\ActiveCampaign\Contact\Tag\Remote\TagIdStoreInterface;
use Mvx\ActiveCampaign\Coupon\Pool\CouponPoolTask;
use Mvx\ActiveCampaign\Ecom\Cart\CartScanTask;
use Mvx\ActiveCampaign\Flow\Action\AddAutomationAction;
use Mvx\ActiveCampaign\Flow\Action\AddNoteAction;
use Mvx\ActiveCampaign\Flow\Action\AddTagAction;
use Mvx\ActiveCampaign\Flow\Action\CreateDealAction;
use Mvx\ActiveCampaign\Flow\Action\CreateTaskAction;
use Mvx\ActiveCampaign\Flow\Action\IssueCouponAction;
use Mvx\ActiveCampaign\Flow\Action\RemoveAutomationAction;
use Mvx\ActiveCampaign\Flow\Action\RemoveTagAction;
use Mvx\ActiveCampaign\Flow\Action\SubscribeListAction;
use Mvx\ActiveCampaign\Flow\Action\TrackEventAction;
use Mvx\ActiveCampaign\Flow\Action\UnsubscribeListAction;
use Mvx\ActiveCampaign\Flow\Action\UpdateFieldAction;
use Mvx\ActiveCampaign\Health\HealthCheckTask;
use Mvx\ActiveCampaign\Indexer\ActiveCampaignContactIndexer;
use Mvx\ActiveCampaign\Indexer\ActiveCampaignCustomObjectIndexer;
use Mvx\ActiveCampaign\Indexer\ActiveCampaignOrderIndexer;
use Mvx\ActiveCampaign\Indexer\ActiveCampaignProductIndexer;
use Mvx\ActiveCampaign\Log\Entity\LogDefinition;
use Mvx\ActiveCampaign\Mapping\Field\Entity\FieldMappingDefinition;
use Mvx\ActiveCampaign\Mapping\MailingList\Entity\ListMappingDefinition;
use Mvx\ActiveCampaign\Mapping\Tag\Entity\TagRuleDefinition;
use Mvx\ActiveCampaign\Report\ReportSnapshotTask;
use Mvx\ActiveCampaign\Rule\Condition\CustomerBouncedRule;
use Mvx\ActiveCampaign\Rule\Condition\CustomerLeadScoreRule;
use Mvx\ActiveCampaign\Rule\Condition\CustomerListRule;
use Mvx\ActiveCampaign\Rule\Condition\CustomerTagRule;
use Mvx\ActiveCampaign\Rule\Data\ContactDataContextFactory;
use Mvx\ActiveCampaign\Rule\Refresh\RuleDataRefreshTask;
use Mvx\ActiveCampaign\StoreApi\Route\AbstractChannelConsentRoute;
use Mvx\ActiveCampaign\StoreApi\Route\AbstractCustomerPreferencesRoute;
use Mvx\ActiveCampaign\StoreApi\Route\AbstractFormConfirmRoute;
use Mvx\ActiveCampaign\StoreApi\Route\AbstractFormSubmitRoute;
use Mvx\ActiveCampaign\StoreApi\Route\AbstractProductAlertRoute;
use Mvx\ActiveCampaign\StoreApi\Route\AbstractTrackingConsentRoute;
use Mvx\ActiveCampaign\StoreApi\Route\AbstractTrackingRoute;
use Mvx\ActiveCampaign\StoreApi\Route\ChannelConsentRoute;
use Mvx\ActiveCampaign\StoreApi\Route\CustomerPreferencesRoute;
use Mvx\ActiveCampaign\StoreApi\Route\FormConfirmRoute;
use Mvx\ActiveCampaign\StoreApi\Route\FormSubmitRoute;
use Mvx\ActiveCampaign\StoreApi\Route\ProductAlertRoute;
use Mvx\ActiveCampaign\StoreApi\Route\TrackingConsentRoute;
use Mvx\ActiveCampaign\StoreApi\Route\TrackingRoute;
use Mvx\ActiveCampaign\Storefront\Account\ChannelConsentTwigExtension;
use Mvx\ActiveCampaign\Storefront\Account\PreferencesController;
use Mvx\ActiveCampaign\Storefront\Account\PreferencesPageLoader;
use Mvx\ActiveCampaign\Storefront\Account\PreferencesTwigExtension;
use Mvx\ActiveCampaign\Storefront\Cart\CartRecoveryController;
use Mvx\ActiveCampaign\Storefront\Cookie\TrackingCookieAvailability;
use Mvx\ActiveCampaign\Storefront\Cookie\TrackingCookieListener;
use Mvx\ActiveCampaign\Storefront\Cookie\TrackingCookieProvider;
use Mvx\ActiveCampaign\Storefront\Form\FormController as StorefrontFormController;
use Mvx\ActiveCampaign\Storefront\ProductAlert\ProductAlertController;
use Mvx\ActiveCampaign\Storefront\ProductAlert\ProductAlertTwigExtension;
use Mvx\ActiveCampaign\Storefront\Tracking\TrackingController;
use Mvx\ActiveCampaign\Storefront\Tracking\TrackingPageSubscriber;
use Mvx\ActiveCampaign\Sync\State\Entity\SyncStateDefinition;
use Mvx\ActiveCampaign\Sync\Task\MetadataRefreshTask;
use Mvx\ActiveCampaign\Sync\Task\SyncPruneTask;
use Mvx\ActiveCampaign\Sync\Task\SyncRetryTask;
use Mvx\ActiveCampaign\Tracking\Consent\ContextTrackingConsent;
use Mvx\ActiveCampaign\Tracking\Consent\TrackingConsentInterface;
use Mvx\ActiveCampaign\Webhook\Entity\RemoteContactDefinition;
use Shopware\Core\Content\Cookie\Event\CookieGroupCollectEvent;
use Shopware\Core\System\SalesChannel\Context\SalesChannelContextFactory;
use Shopware\Storefront\Framework\Cookie\CookieProviderInterface;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\param;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

/*
 * All classes below src/ are autowired and autoconfigured. Console commands register through
 * #[AsCommand] and message handlers through #[AsMessageHandler]. Shopware specific tags such as
 * entity definitions (shopware.entity.definition), entity indexers (shopware.entity_indexer) and
 * scheduled tasks are added explicitly below. Entity extensions (Sync\State\Extension) are tagged
 * by Shopware's autoconfiguration.
 *
 * Lifecycle classes are excluded: they run while the plugin is inactive and are built by hand,
 * see Lifecycle\Uninstall\UninstallCleanerFactory.
 *
 * Queue transports and routing live in packages/mvx_active_campaign_messenger.php (bundle
 * configuration). Payload builders, writers, batch writers, bulk writers and metadata refreshers are tagged through
 * #[AutoconfigureTag] on their interfaces.
 *
 * The Api layer is excluded from the automatic loading because most of its classes are
 * per-connection objects or DTOs; its few services are registered below.
 *
 * services_test.php replaces the HTTP client of the API layer with a MockHttpClient in the test
 * environment.
 */
return static function (ContainerConfigurator $configurator): void {
    $parameters = $configurator->parameters();
    // Minimum distance between two requests of one ActiveCampaign account, per bucket (milliseconds).
    // 250 ms = 4 req/s steady, never more than 5 in a rolling second (limit: 5 req/s per account).
    $parameters->set('mvx_active_campaign.rate_limit.intervals_ms', [
        'default' => 250,
        'bulk_import_multi' => 600,
        'bulk_import_single' => 3000,
    ]);
    // Longer waits throw a RateLimitedException so that the message is retried later.
    $parameters->set('mvx_active_campaign.rate_limit.max_wait_seconds', 5.0);
    $parameters->set('mvx_active_campaign.api.timeout_seconds', 30.0);
    // Optional dedicated key for connection secrets (base64, 32 bytes); without it the key is
    // derived from APP_SECRET.
    $parameters->set('env(MVX_ACTIVE_CAMPAIGN_SECRET_KEY)', '');
    // Sync engine: delay of live messages so that a burst of changes is sent once, backoff of failed
    // records (the last failure gives up), coalesce window of queued changes and the age after which
    // a pending change counts as lost and is queued again.
    $parameters->set('mvx_active_campaign.sync.debounce_seconds', 5);
    $parameters->set('mvx_active_campaign.sync.retry_delays_seconds', [60, 300, 1800, 7200, 43200]);
    $parameters->set('mvx_active_campaign.sync.coalesce_window_seconds', 900);
    $parameters->set('mvx_active_campaign.sync.stale_pending_seconds', 3600);
    // Indexers: records per payload batch and per full reindex page, and the number of ids of one
    // write above which changes go to the bulk lane (imports, Sync API).
    $parameters->set('mvx_active_campaign.indexer.batch_size', 200);
    $parameters->set('mvx_active_campaign.indexer.bulk_threshold', 500);
    // Product catalog: products per bulkUpsertProducts request (at most 100; requests are also split
    // before 400 KB).
    $parameters->set('mvx_active_campaign.catalog.upsert_batch_size', 50);
    // Flow Builder: delay of queued flow actions, so that the debounced contact sync (5 s) creates or
    // refreshes the contact first.
    $parameters->set('mvx_active_campaign.flow.dispatch_delay_seconds', 15);
    // Historical contact imports (bulk_import) do not start automations in ActiveCampaign.
    $parameters->set('mvx_active_campaign.contacts.bulk_exclude_automations', true);
    // Reports: ActiveCampaign requests per connection and snapshot run (shares the account rate
    // limit with the sync), and the bulk lane depth above which a run is skipped.
    $parameters->set('mvx_active_campaign.report.max_requests', 25);
    $parameters->set('mvx_active_campaign.report.max_bulk_backlog', 1000);
    // Migration from another integration: pause between two pages of a run (one request per page),
    // so a run uses at most about half of the account's rate and live changes keep flowing.
    $parameters->set('mvx_active_campaign.migration.page_delay_ms', 500);

    $services = $configurator->services()
        ->defaults()
        ->autowire()
        ->autoconfigure();

    $services->load('Mvx\\ActiveCampaign\\', '../../')
        ->exclude([
            '../../Resources/',
            '../../Migration/',
            '../../Lifecycle/',
            '../../Api/',
            '../../Connection/Entity/',
            '../../Sync/State/Entity/',
            '../../Mapping/*/Entity/',
            '../../Webhook/Entity/',
            '../../Log/Entity/',
            '../../Connection/Secret/SecretKey.php',
            '../../Storefront/',
            '../../Rule/Condition/',
            '../../MvxActiveCampaign.php',
        ]);

    $services->load('Mvx\\ActiveCampaign\\Admin\\Controller\\', '../../Admin/Controller/')
        ->public();
    $services->load('Mvx\\ActiveCampaign\\Webhook\\Controller\\', '../../Webhook/Controller/')
        ->public();
    $services->load('Mvx\\ActiveCampaign\\Coupon\\Controller\\', '../../Coupon/Controller/')
        ->public();
    // Store API routes are controllers (public); the abstract routes are the extension points.
    $services->load('Mvx\\ActiveCampaign\\StoreApi\\Route\\', '../../StoreApi/Route/*Route.php')
        ->public();
    $services->alias(AbstractFormSubmitRoute::class, FormSubmitRoute::class);
    $services->alias(AbstractFormConfirmRoute::class, FormConfirmRoute::class);
    $services->alias(AbstractTrackingConsentRoute::class, TrackingConsentRoute::class);
    $services->alias(AbstractCustomerPreferencesRoute::class, CustomerPreferencesRoute::class);
    $services->alias(AbstractTrackingRoute::class, TrackingRoute::class);
    $services->alias(AbstractProductAlertRoute::class, ProductAlertRoute::class);
    $services->alias(AbstractChannelConsentRoute::class, ChannelConsentRoute::class);

    // Shared by all workers on hosts that share cache.app (and the lock store). Multi-host setups
    // need Redis for cache.app and LOCK_DSN.
    $services->set('cache.mvx_active_campaign.rate_limiter')
        ->parent('cache.app')
        ->private()
        ->tag('cache.pool');

    $services->set(Redactor::class);

    $services->set(ApiLogger::class)
        ->arg('$logger', service('monolog.logger.activecampaign'))
        ->tag('monolog.logger', ['channel' => 'activecampaign']);

    $services->set(CooldownRegistry::class)
        ->arg('$pool', service('cache.mvx_active_campaign.rate_limiter'));

    $services->set(AccountRateLimiter::class)
        ->arg('$pool', service('cache.mvx_active_campaign.rate_limiter'))
        ->arg('$bucketIntervalsMs', param('mvx_active_campaign.rate_limit.intervals_ms'))
        ->arg('$maxWaitSeconds', param('mvx_active_campaign.rate_limit.max_wait_seconds'));

    // public: the uninstall cleaners use it while the plugin's services still exist
    $services->alias('mvx_active_campaign.http_client', 'http_client')
        ->public();

    $services->set(ActiveCampaignClientFactory::class)
        ->arg('$httpClient', service('mvx_active_campaign.http_client'))
        ->arg('$timeoutSeconds', param('mvx_active_campaign.api.timeout_seconds'))
        ->public();

    $services->set(ConnectionTester::class)
        ->public();

    // Event tracking endpoint (trackcmp.net, not the v3 API); same HTTP client, so tests mock it too.
    $services->set(EventTrackingClient::class)
        ->arg('$httpClient', service('mvx_active_campaign.http_client'));

    // Shared by the contact writers and previews of later modules (field mapping).
    $services->get(ContactRequestFactory::class)
        ->public();

    $services->set(ConnectionDefinition::class)
        ->tag('shopware.entity.definition', ['entity' => ConnectionDefinition::ENTITY_NAME]);

    $services->set(ConnectionSalesChannelDefinition::class)
        ->tag('shopware.entity.definition', ['entity' => ConnectionSalesChannelDefinition::ENTITY_NAME]);

    foreach ([SyncStateDefinition::class, FieldMappingDefinition::class, ListMappingDefinition::class, TagRuleDefinition::class, RemoteContactDefinition::class, LogDefinition::class] as $definition) {
        $services->set($definition)
            ->tag('shopware.entity.definition', ['entity' => $definition::ENTITY_NAME]);
    }

    // Storefront controllers are wired like Shopware's own (container for the storefront helpers).
    foreach ([CartRecoveryController::class, TrackingController::class, StorefrontFormController::class, PreferencesController::class, ProductAlertController::class] as $controller) {
        $services->set($controller)
            ->autoconfigure(false)
            ->public()
            ->tag('controller.service_arguments')
            ->call('setContainer', [service('service_container')]);
    }

    // Tracking consent: the cookie for storefront requests, the context token for Store API requests.
    $services->alias(TrackingConsentInterface::class, ContextTrackingConsent::class);
    $services->set(TrackingPageSubscriber::class);
    // Account menu entry and signup checkbox (Twig functions, one cached query per request).
    $services->set(PreferencesTwigExtension::class);
    $services->set(ChannelConsentTwigExtension::class);
    $services->set(PreferencesPageLoader::class);
    $services->set(ProductAlertTwigExtension::class);
    $services->set(TrackingCookieAvailability::class);
    // Exactly one registration of the cookie group: the collect event from 6.7.3, else the
    // (deprecated) cookie provider decorator.
    if (class_exists(CookieGroupCollectEvent::class)) {
        $services->set(TrackingCookieListener::class);
    } else {
        $services->set(TrackingCookieProvider::class)
            ->decorate(CookieProviderInterface::class)
            ->arg('$inner', service('.inner'));
    }

    foreach ([SyncRetryTask::class, SyncPruneTask::class, HealthCheckTask::class, MetadataRefreshTask::class, TagRecheckTask::class, CartScanTask::class, RuleDataRefreshTask::class, ReportSnapshotTask::class, CouponPoolTask::class] as $task) {
        $services->set($task)->tag('shopware.scheduled.task');
    }

    // After the core indexers (priority 0), so inherited values and core aggregates are up to date.
    foreach ([ActiveCampaignContactIndexer::class, ActiveCampaignOrderIndexer::class, ActiveCampaignProductIndexer::class, ActiveCampaignCustomObjectIndexer::class] as $indexer) {
        $services->set($indexer)
            ->arg('$logger', service('monolog.logger.activecampaign'))
            ->arg('$batchSize', param('mvx_active_campaign.indexer.batch_size'))
            ->arg('$bulkThreshold', param('mvx_active_campaign.indexer.bulk_threshold'))
            ->tag('shopware.entity_indexer', ['priority' => -100]);
    }

    $services->alias(TagIdStoreInterface::class, RemoteTagStore::class);

    // Flow Builder actions: the core collects them by tag and looks them up by the key (6.6 and 6.7).
    foreach ([AddTagAction::class, RemoveTagAction::class, SubscribeListAction::class, UnsubscribeListAction::class, AddAutomationAction::class, RemoveAutomationAction::class, TrackEventAction::class, UpdateFieldAction::class, CreateDealAction::class, AddNoteAction::class, CreateTaskAction::class, IssueCouponAction::class] as $action) {
        $services->set($action)
            ->tag('flow.action', ['key' => $action::getName(), 'priority' => 500]);
    }

    foreach ([NativeFormCmsElementResolver::class, NewsletterFormCmsElementResolver::class, EmbedFormCmsElementResolver::class, ProductAlertCmsElementResolver::class] as $resolver) {
        $services->set($resolver)->tag('shopware.cms.data_resolver');
    }

    // Rule Builder conditions: plain rule classes without dependencies (6.6 and 6.7 collect them by tag).
    foreach ([CustomerTagRule::class, CustomerListRule::class, CustomerBouncedRule::class, CustomerLeadScoreRule::class] as $rule) {
        $services->set($rule)
            ->autowire(false)
            ->autoconfigure(false)
            ->tag('shopware.rule.definition');
    }

    // Adds the stored ActiveCampaign data of the customer to new sales channel contexts (same
    // service id in 6.6 and 6.7; inside the core cache decorator, which skips customer contexts).
    $services->set(ContactDataContextFactory::class)
        ->decorate(SalesChannelContextFactory::class)
        ->arg('$decorated', service('.inner'))
        ->arg('$logger', service('monolog.logger.activecampaign'));

    $services->set(SecretKey::class)
        ->factory([SecretKey::class, 'fromConfiguration'])
        ->args(['%env(MVX_ACTIVE_CAMPAIGN_SECRET_KEY)%', '%kernel.secret%']);
};
