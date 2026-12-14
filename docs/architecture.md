# Architecture

The integration is a Shopware 6 **plugin** (not an app). Only a plugin can use the DAL, entity
indexers, event subscribers, Flow Builder and Rule Builder extensions and the message queue inside
the shop process, which lets data flow directly from the shop to ActiveCampaign without a
middleware server. Target platforms are self-hosted and PaaS shops; Shopware SaaS is not supported.

All calls to ActiveCampaign are asynchronous (message queue).

## Layers

Root namespace `Mvx\ActiveCampaign\` maps to `src/`; the namespace always equals the directory.
Only layers that contain code exist as directories. Planned layers:

| Namespace     | Responsibility                                                              |
|---------------|-----------------------------------------------------------------------------|
| `Api`         | HTTP client for the ActiveCampaign API v3, request/response objects, errors |
| `Sync`        | Synchronisation use cases and message handlers (queue)                       |
| `Mapping`     | Mapping of Shopware entities to ActiveCampaign payloads                     |
| `Indexer`     | Entity indexers that detect changes and dispatch sync messages              |
| `Subscriber`  | Event subscribers that dispatch sync messages                                |
| `Flow`        | Flow Builder actions                                                         |
| `Rule`        | Rule Builder conditions                                                      |
| `Cms`         | CMS elements (forms)                                                         |
| `Admin`       | Administration API controllers                                               |
| `Storefront`  | Storefront controllers, page extensions and tracking                        |
| `StoreApi`    | Store API routes                                                             |
| `Command`     | Console commands                                                             |
| `Config`      | Module flags and plugin configuration access                                |
| `Connection`  | ActiveCampaign connections: entity, encrypted secrets, resolver, use cases  |
| `Lifecycle`   | Install, update and uninstall logic                                         |
| `Migration`   | Database migrations                                                          |

Present in 0.5.0: `Admin`, `Api`, `Command`, `Config`, `Connection`, `Lifecycle`, `Mapping`, `Migration`,
`Sync`.

### Dependency direction

```
Subscriber, Indexer, Flow, Rule, Cms ──► Sync ──► Connection ──► Api
                                          └────► Mapping
Admin, Storefront, StoreApi, Command ──► Sync, Connection, Config
```

- `Api` depends on nothing else in the plugin; `Mapping` depends only on Shopware entities and the
  connection entity (mappings belong to a connection).
- Nothing depends on `Admin`, `Storefront` or `StoreApi`; they are entry points only.
- Every layer may read `Config`.

## API layer

```
ActiveCampaignClientFactory::create(ConnectionCredentials) -> ActiveCampaignClient
    contacts(), lists(), tags(), ...   typed resource clients and DTOs (Api\Resource\<Name>)
    resource(CrudResourceType)          generic access to the other v3 resources
    graphQl()                           Ecom GraphQL API
        -> RestClient -> Transport      rate limit, send, map errors, retry, log
```

- `Transport` is the only class that sends HTTP requests (Symfony HttpClient).
- `RateLimit\AccountRateLimiter` reserves a time slot per account (API host) under a lock, stored
  in the cache pool `cache.mvx_active_campaign.rate_limiter` (child of `cache.app`).
  `RateLimit\CooldownRegistry` stores the pause after a 429 in the same pool.
- Exceptions (`Api\Exception`) decide about retries; the API layer does not depend on Messenger.
  The sync engine maps them to outcomes, see *Sync engine*.
- `ConnectionTest\ConnectionTester` checks a token (`/users/me`), reads `/settings/account` and
  probes DeepData (`/connections`) and Custom Objects (`/customObjects/schemas`).

The Api classes are not loaded automatically by `services.php`: most of them are per-connection
objects or DTOs. Only the factory, connection tester, rate limiter, cooldown registry, logger and
redactor are services.

### Not verified against a live account

No ActiveCampaign account was available while writing the client. These assumptions are marked
`@todo sandbox` in the code and must be checked with `mvx-active-campaign:api:test` on a sandbox:
the GraphQL error format (HTTP 200 with `errors[]`, `extensions.code`), the answer of the feature
probes on plans without DeepData or Custom Objects (assumed 402/403/404), the account name field of
`/settings/account`, the response of `/import/info`, the paths of goals and conversions, and API
hosts other than `api-us1`.

## Connection layer

- `activecampaign_connection` (DAL entity) holds one account; `activecampaign_connection_sales_channel`
  assigns sales channels to it. `sales_channel_id` is unique there: a channel has at most one
  connection, which makes leaking data into another account structurally impossible.
- `Connection\ConnectionResolver::forSalesChannel()` returns the channel's connection only when it
  is active, has an API key and usable credentials; there is no fallback.
- `Connection\ConnectionClientProvider` builds API clients: `forConnection(id)` for queue messages
  (they carry the connection id), `forSalesChannel()` for request code.
- `Connection\ConnectionModuleGate` is the single place that decides whether a module runs for a
  sales channel (configuration flag AND connection switch AND plan feature). Sync code must use it
  instead of `ModuleConfig`.
- Secrets: the API key and event key columns are not mapped in the DAL definition; only
  `Secret\ConnectionSecretStore` reads and writes them, encrypted with `Secret\SecretCipher`
  (format `v1:<key id>:<base64>`, bound to row and field). A changed key is detected by the key id
  and marks the connection `credentials_unreadable`.
- Writes of credentials go through `Write\ConnectionWriter` (action route
  `POST /api/_action/mvx-active-campaign/connection`), which tests new credentials before saving.
  Status fields (`apiUrl`, hints, `status`, `features`, ...) are write protected in the DAL.
- Deleting (`DELETE /api/_action/mvx-active-campaign/connection/{id}`) runs every
  `Removal\ConnectionRemoteCleanupInterface` (auto-tagged) before the local delete. Contract for
  webhooks: URLs registered for a connection contain `/mvx-active-campaign/webhook/<connection id>`,
  so a webhook cleanup can find exactly the connection's webhooks.

## Sync data model

- `Sync\State`: `activecampaign_sync_state` and its DAL definition (read model, write protected:
  only system scope writes), the extensions `activeCampaignSyncStates` on customer,
  newsletter_recipient, order and product, `PayloadHasher` and `SyncStateStore` (plain SQL, batched,
  used by indexers and handlers). Unique key: entity name, entity id, connection, remote type.
- The generic `entity_name` / `entity_id` pair is mirrored in one typed foreign key column per
  entity (`customer_id`, `newsletter_recipient_id`, `order_id` + `order_version_id`, `product_id` +
  `product_version_id`) with `ON DELETE CASCADE`; `SyncStateStore` and `SyncStateWriteValidator` keep
  both consistent. No core table is altered.
- Versioned entities: rows reference the live version only. The order and product extensions have
  no `CascadeDelete` flag, so the `VersionManager` does not clone sync state into draft versions;
  the composite foreign key removes the rows when the live record is deleted. Indexers must ignore
  writes in a non-live version.
- `Mapping\Field`, `Mapping\MailingList`, `Mapping\Tag`: mapping entities per connection and their
  providers (`FieldMappingProvider`, `ListMappingResolver` with the pure `ListMappingMatcher`,
  `TagRuleProvider`). Providers read with plain SQL, keep the result per connection until the
  container is reset (`kernel.reset`, i.e. per request / message) or a mapping is written.
- Mappings reference sales channels, languages, customer groups and rules as plain foreign keys
  (database cascade) without associations, so these core definitions are not extended.
- `sales_channel` has the association `activeCampaignConnections` (reverse of
  `activecampaign_connection.salesChannels`).

## Sync engine (queue)

```
06 indexers ─ PayloadFactory + SyncStateStore::markPending ─┐
07 subscribers, 19 admin, 24 CLI, retry task ───────────────┴► Queue\SyncDispatcher
   ─► Messenger (routing overwrite) ─► activecampaign | activecampaign_bulk
   ─► Engine\SyncRecordsHandler ─ PayloadFactory ─ SyncGate ─ RecordLock ─ RemoteWriterInterface ─► Api
```

- `Sync\Queue`: messages and `SyncDispatcher`. Every message implements
  `ActiveCampaignMessageInterface` (extends `AsyncMessageInterface`, so a message is never handled in
  the request even if the routing is missing). `shopware.messenger.routing_overwrite` sends it to
  `activecampaign` by interface; Shopware's `RoutingOverwriteMiddleware` stamps the transport, which
  replaces the core `async` route, so a message is sent once. `BulkSyncMessage`,
  `BulkImportStatusMessage` and record messages of `Lane::Bulk` go to `activecampaign_bulk`.
- Record messages (`SyncContactMessage`, `SyncEcomCustomerMessage`, `SyncOrderMessage`,
  `SyncProductMessage`, base `AbstractSyncRecordsMessage`) carry the connection, the entity and up to
  50 ids, never payloads. Stateless operations extend `AbstractOperationMessage` (connection, attempt)
  and run through `Engine\OperationRetrier`; `Metadata\RefreshMetadataMessage` is the first one. The
  owning modules add theirs: `TrackEventMessage` (13), `SyncCartMessage` (11) and
  `DeleteContactMessage` (08, carries the remote ids read before the delete cascade).
- `Sync\Payload`: `PayloadBuilderInterface` per (entity, remote type), auto-tagged; `PayloadFactory`
  runs the builder, dispatches `ActiveCampaignPayloadBuiltEvent` per record and hashes the result.
  Indexers and handlers must both use the factory so that listener changes are part of the hash.
- `Sync\Engine\SyncRecordsHandler` per message: connection (inactive: skipped), state, payloads,
  gate (module enabled for the record's sales channel and the channel still assigned to this
  connection), unchanged hash (no call; a queued change is resolved), per-record lock (busy: deferred
  5 s), `RemoteWriterInterface::write()` (must be safe to repeat), `markSynced()` (a newer queued
  change gets a follow-up message). One record's error never fails the others.
- Errors (`FailureClassifier`): 429 stops the batch and requeues the rest after Retry-After (at most
  20 times per message); 5xx, network, unreadable credentials and unexpected errors: failed with
  backoff (`SyncRetryPolicy`); 401/403/402: the whole batch failed with backoff; other 4xx: given up.
  Only database errors reach the Messenger retry (3 times, then the `failed` transport).
- Failed records are retried only by the scheduled task `sync_retry` (`FailedSyncRetrier::run()`), not
  by the handler. It also requeues pending changes whose message was lost (on the bulk lane, so a
  long backlog does not crowd out live changes). `FailedSyncRetrier::retry()` is the manual retry for
  the administration and the command line.
- Coalescing: while a change is queued, further changes only update `pending_hash`
  (`ChangeDecision::Coalesced`), the debounce delay lets a burst settle, and the handler builds from
  the current data: ten quick changes give one call.
- Bulk lane: with a `BulkWriterInterface` for the type, `Lane::Bulk` dispatches `BulkSyncMessage`s
  (500 ids), submits them and polls the batch with `BulkImportStatusMessage` every minute for up to a
  day. Without a bulk writer the bulk lane sends record messages. The contact bulk writer comes with 08.
- `Sync\Metadata\MetadataRefresherInterface` (auto-tagged) is run hourly per active connection.

Configuration of the transports is bundle configuration in
`Resources/config/packages/mvx_active_campaign_messenger.php`; `MvxActiveCampaign::build()` loads the
plugin's `packages` directory, which Shopware does not do for plugins by itself.

## Module flags

Every feature module (`Config\Module`) has a global boolean flag in the plugin configuration
(`MvxActiveCampaign.config.<module>`). The flag is a kill switch: when it is off, the module does
nothing. Values can be overridden per sales channel. `ConnectionModuleGate` combines the flag with
the module switch of the sales channel's connection and the features of the account plan. Only `contacts` is enabled by default.

## Service configuration

`src/Resources/config/services.php` autowires and autoconfigures every class under `src/` except
`Resources`, `Migration`, `Lifecycle`, `Api`, the `Entity` directories and the plugin class (entity
definitions and the API services are registered explicitly). Entity extensions are tagged by
Shopware's autoconfiguration. Commands register via `#[AsCommand]`,
message handlers via `#[AsMessageHandler]`. Shopware tags (entity definitions, entity indexers,
scheduled tasks) are added explicitly by the code that introduces them. Routes are imported from
controller attributes in `src/Resources/config/routes.php`. No XML service or route files are used.
Bundle configuration (Messenger) lives in `src/Resources/config/packages/*.php` (per environment in
`packages/<env>/`).

## Lifecycle

- **Install / update**: Shopware writes the defaults from `config.xml`; migrations run automatically.
- **Uninstall with "keep user data"**: nothing is removed.
- **Full uninstall**: Shopware removes the plugin migrations and the configuration keys from
  `config.xml`; the plugin then runs its uninstall cleaner chain.

### Uninstall cleaners

During uninstall the plugin is already deactivated, so its own services are not in the container.
`Lifecycle\Uninstall\UninstallCleanerFactory` therefore builds all cleaners by hand from public core
services; it is the single place to register a new cleaner.

Cleaners run by descending priority:

| Priority | Kind   | Behaviour on failure            | Examples                                         |
|----------|--------|---------------------------------|--------------------------------------------------|
| >= 100   | remote | logged, uninstall continues     | remove webhooks registered in ActiveCampaign     |
| <= 0     | local  | uninstall aborts                | scheduled tasks, system config, message queue, tables |

Remote cleaners run first, while credentials and local data still exist.

Remote cleanup of connections at uninstall (DeepData connections, webhooks) is not implemented yet;
it will be added as a remote cleaner together with the webhook registration.

Current local cleaners: `ScheduledTaskCleaner` (`scheduled_task` rows in the plugin namespace),
`SystemConfigCleaner` (every key `MvxActiveCampaign.%`, also keys written by code),
`MessengerQueueCleaner` (rows of the plugin transports and the plugin's messages in the `failed`
transport in `messenger_messages`; other transport types cannot be purged) and `DropTablesCleaner`
(tables in `PluginTables::ALL`).

### Tables

Plugin tables use the prefix `activecampaign_`. Every table created by a migration must be listed
explicitly in `Lifecycle\Uninstall\PluginTables::ALL`, child tables first; there is no wildcard
drop. A unit test fails if a migration creates a table that is missing from the list.
