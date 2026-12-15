# Architecture

The integration is a Shopware 6 **plugin** (not an app). Only a plugin can use the DAL, entity
indexers, event subscribers, Flow Builder and Rule Builder extensions and the message queue inside
the shop process, which lets data flow directly from the shop to ActiveCampaign without a
middleware server. Target platforms are self-hosted and PaaS shops; Shopware SaaS is not supported.
An App variant for SaaS is assessed in [app-variant-spike.md](app-variant-spike.md).

All calls to ActiveCampaign are asynchronous (message queue).

## Layers

Root namespace `Mvx\ActiveCampaign\` maps to `src/`; the namespace always equals the directory.
Only layers that contain code exist as directories. Planned layers:

| Namespace     | Responsibility                                                              |
|---------------|-----------------------------------------------------------------------------|
| `Api`         | HTTP client for the ActiveCampaign API v3, request/response objects, errors |
| `Sync`        | Synchronisation use cases and message handlers (queue)                       |
| `Contact`     | Contact payloads, writers, bulk import and delete reaction (module contacts) |
| `Ecom`        | DeepData customers, orders, abandoned carts and the product catalog (modules deepData, abandonedCart, productCatalog) |
| `Mapping`     | Mapping of Shopware entities to ActiveCampaign payloads                     |
| `Crm`         | CRM accounts and deals, stage rules, settings, metadata, default pipeline (module crm) |
| `CustomObject`| Custom object types, schema provisioning, record builders, writers and deletes (module customObjects) |
| `Tracking`    | Tracking consent, tracked events and the ActiveCampaign tracking setup (modules siteTracking, eventTracking) |
| `Webhook`     | Webhooks from ActiveCampaign: endpoint, inbox, handlers, loop prevention, registration (module webhooks) |
| `Indexer`     | Entity indexers that detect changes and dispatch sync messages              |
| `Subscriber`  | Event subscribers that dispatch sync messages                                |
| `Flow`        | Flow Builder actions, triggers from webhooks, action queue (module flowBuilder) |
| `Rule`        | Rule Builder conditions                                                      |
| `Cms`         | CMS element data resolvers and structs (forms)                               |
| `Form`        | CMS form use cases: slot config, validation, submissions, double opt-in, queue, contact form (module cmsForms) |
| `Coupon`      | Coupon campaigns: unique promotion codes per contact, pool refill, automation endpoint, redemption (module coupons) |
| `ProductAlert` | Back in stock and price drop alerts: subscriptions, double opt-in, detection, fan-out, delivery (module productAlerts) |
| `Admin`       | Administration API controllers and the dashboard reader                      |
| `Log`         | Event log: Monolog handler and masking processor, table access, pruning       |
| `Privacy`     | GDPR: consents, erasure (delete modes, forget me, erasure list), export, retention |
| `Storefront`  | Storefront controllers, page extensions and tracking                        |
| `StoreApi`    | Store API routes                                                             |
| `Command`     | Console commands                                                             |
| `Health`      | Connection state, health check (levels, thresholds), outage monitor and notifications |
| `Config`      | Module flags and plugin configuration access                                |
| `Connection`  | ActiveCampaign connections: entity, encrypted secrets, resolver, use cases  |
| `Lifecycle`   | Install, update and uninstall logic                                         |
| `Migration`   | Database migrations                                                          |

Present in 0.28.0: `Admin`, `Api`, `Cms`, `Command`, `Config`, `Connection`, `Contact`, `Coupon`, `Crm`, `CustomObject`, `Ecom`, `Flow`, `Form`,
`Health`, `Indexer`, `Lifecycle`, `Log`, `Mapping`, `Migration`, `Privacy`, `ProductAlert`, `Report`, `Rule`, `Storefront`, `StoreApi`, `Subscriber`, `Sync`, `Tracking`, `Webhook`.

### Dependency direction

```
Subscriber, Indexer, Flow, Rule, Cms ──► Sync ──► Connection ──► Api
                                          └────► Mapping
Contact (builders, writers, reactions) ──► Sync, Mapping, Connection, Api, Indexer\RecordChangeProcessor
Ecom (builders, writers, carts, reactions) ──► Sync, Connection, Api, Contact\Consent
Tracking (consent, reaction, handler, setup) ──► Sync, Connection, Api, Subscriber\BusinessEvent
Webhook (endpoint, inbox, handlers, setup) ──► Sync, Connection, Mapping, Api, Indexer\RecordChangeProcessor
Flow (actions, queue, triggers) ──► Sync, Connection, Contact\Tag\Remote, Tracking\Event, Webhook (event, finder), Api
Form (config, submissions, queue) ──► Sync, Connection, Mapping\Field\Remote, Contact\Tag\Remote, Ecom\Url, Api
Cms (resolvers) ──► Form, Connection, Mapping\Field\Remote
Rule (conditions, data, refresh) ──► Sync, Connection, Contact\Tag\Remote, Webhook\Inbound (RemoteContactStore), Api
Crm (builders, writers, metadata, setup, deal event) ──► Sync, Mapping, Contact\Source, Connection, Ecom (amounts), Webhook\Event, Api
Flow\Execution\CrmActionExecutor ──► Crm, Indexer\RecordChangeProcessor; Connection\Write ──► Crm\Settings, CustomObject\Settings (value objects)
CustomObject (types, schemas, builders, writers, deletes, privacy) ──► Sync, Connection (incl. Write\FeatureAvailabilityRecorder), Contact\Remote, Indexer\Reindexer, Ecom (URLs), Privacy (interfaces), Api
Crm\Contact\CrmContactResolver ──► Contact\Remote\ContactIdResolver
Contact\Tag\Rule ──► Rule\Condition (the evaluator ignores rules with ActiveCampaign conditions)
Admin, Storefront, StoreApi, Command ──► Sync, Connection, Config (Admin\Dashboard also reads Log and Webhook\Inbox; Storefront and StoreApi also Contact\Preference, Tracking\Event)
Health ──► Sync (Queue\QueueInspector, Resync\SyncRunStore, State), Connection (Write\ConnectionTestRunner), Api (BaseUrl, CooldownRegistry), Config, Log (category); Admin, Command ──► Health
Contact\Preference ──► Contact (consent, source), Indexer\RecordChangeProcessor, Ecom\Url, core newsletter routes; Webhook\Handler ──► Contact\Preference
Privacy (consent, erasure, export, retention) ──► Sync, Connection, Api, Contact (settings, field mapping, insight cache), Ecom\Delete, Form\Submission, Webhook\Inbox, Log
Contact\Delete, Ecom\Delete ──► Privacy\Erasure (planner, anonymise message, erasure list); Log, Form, Ecom\Cart ──► Privacy\Retention (pruner interface, settings)
Form\Submission ──► Privacy\Erasure\EmailHasher; Admin\Controller\PrivacyController, Command\PrivacyEraseCommand ──► Privacy
Sync\Engine (FailureRecorder, OperationRetrier) ──► Connection\Write\ConnectionStatusRecorder ──► Log (category only)
Sync\Resync ──► Indexer\RecordChangeProcessor; Contact\Insight ──► Sync, Connection, Api
Coupon (campaigns, issuer, pool, endpoint, redemption) ──► Sync, Connection, Webhook (inbox, InboundGuard, handler interface), Mapping\Field\Remote, Contact\Tag\Remote, Tracking (consent, EventTracker), Privacy (interfaces, EmailHasher), Health (contributor interface), Api
Form\Queue, Flow (FlowActionConfig) ──► Coupon; Tracking\Setup ──► Coupon\Redemption (event name), Connection\Cache
ProductAlert ──► Sync (queue, OperationRetrier), Connection, Ecom (product lines, URLs), Mapping\Field\Remote, Contact\Tag\Remote, Tracking\Event (message), Form (honeypot, confirm token), Privacy (interfaces, EmailHasher); Tracking (setup, custom event names) ──► ProductAlert\Alert\AlertType
Log depends on Api\Logging\Redactor only; every layer logs through the channel `activecampaign`
```

- `Subscriber` may use `Indexer\RecordChangeProcessor` (the one way to queue a record change).
- `Api` depends on nothing else in the plugin; `Mapping` depends on Shopware entities, the
  connection entity (mappings belong to a connection), the field types and clients of `Api` and the
  customer aggregates of `Sync` (field mapping).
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
  so a webhook cleanup can find exactly the connection's webhooks (`Removal\WebhookCleanup`).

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
- Mappings reference sales channels, languages and customer groups as plain foreign keys
  (database cascade) without associations, so these core definitions are not extended. Rules are
  the exception: `rule.activeCampaignTagRules` (see *Tags*).
- `sales_channel` has the association `activeCampaignConnections` (reverse of
  `activecampaign_connection.salesChannels`).

## Sync engine (queue)

```
Indexer\*Indexer ─► Indexer\RecordChangeProcessor ─ PayloadFactory + SyncStateStore::markPendingMany ─┐
07 subscribers (record re-sync), 19 admin, 24 CLI ─► RecordChangeProcessor                           │
retry task, operation messages ──────────────────────────────────────────────────────────────────────┴► Queue\SyncDispatcher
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
  day. Without a bulk writer the bulk lane sends record messages. Contacts have bulk writers (see *Contacts*).
- `Sync\Metadata\MetadataRefresherInterface` (auto-tagged) is run hourly per active connection.
  `Sync\Metadata\Remote` caches named objects per connection and kind (`activecampaign_remote_metadata`:
  lists, automations, scores; CRM kinds with a parent id in `CrmMetadataRefresher`); read by
  the administration only.

Configuration of the transports is bundle configuration in
`Resources/config/packages/mvx_active_campaign_messenger.php`; `MvxActiveCampaign::build()` loads the
plugin's `packages` directory, which Shopware does not do for plugins by itself.

## Indexers

`Indexer` holds three Shopware entity indexers (tag `shopware.entity_indexer`, priority -100, after
the core indexers). They extend `EntityIndexer` directly (required by Shopware's extension checks) and
share their code through the trait `SyncIndexerBehaviour`:

| Indexer (name)                                     | Root records (kinds)                     | Remote types |
|----------------------------------------------------|------------------------------------------|--------------|
| `ActiveCampaignContactIndexer` (`activecampaign.contact`) | customer, newsletter recipient without customer, customer group (fan-out), order customer (aggregates) | contact, ecom_customer |
| `ActiveCampaignOrderIndexer` (`activecampaign.order`)     | order (live)                             | ecom_order |
| `ActiveCampaignProductIndexer` (`activecampaign.product`) | product (live, with variants of written parents) | product |

- **Boundary to subscribers (07)**: indexers sync the *state* of records; subscribers dispatch
  *events in time* (tracking, deletes, carts, automations) as operation messages. Deletes of root
  records are not handled by indexers. Code that needs a record re-synced calls
  `RecordChangeProcessor::process(SyncEntity, ids, Lane, ?remoteTypes)` (public service, returns an
  `IndexingOutcome`), never `SyncDispatcher::dispatchRecords()` for record data.
- **update()**: `WrittenIds` reads ids of insert/update results (live version only; whole event
  dropped for a draft context; updates of noise fields such as `lastLogin`, `password`, `updatedAt`
  dropped; deletes only for children with the parent in the key), `RootIdResolver` maps children to
  roots with one query per child entity. Returns `null` when no target has a payload builder or no sales
  channel is assigned to a connection (the module gate is asked in handle() only, so a write of a
  connection never memoizes its half-written state), or when the Sync API header `indexing-skip` names the indexer (Shopware itself
  filters only options by it). The message is queued (`forceQueue`) for more than 50 ids and Store
  API writes. Message data are `kind:id` strings.
- **handle()**: checks `$message->allow()` for the indexer name and the options
  (`activecampaign.contact.{contact,ecom-customer,order-aggregates}`), chooses the lane (bulk for full
  indexing and more than `mvx_active_campaign.indexer.bulk_threshold` = 500 ids) and logs one line
  with counts (channel `activecampaign`, no payloads).
- **RecordChangeProcessor**, per chunk of `mvx_active_campaign.indexer.batch_size` (200) and remote
  type: sales channels of the records (`ChannelConnectionMap`, one query: customer, newsletter
  recipient and order by their channel; product by its and its parent's visibilities), connection per
  (module, channel) through `ConnectionModuleGate` (memoized, reset on connection writes), payloads
  through `PayloadFactory` with `Context::createCLIContext()` (the queue handler uses the same, so the
  hashes are equal), `markPendingMany()`, then `dispatchRecords()` for `Enqueue` only. Gated records
  and remote types without a builder leave no state and no message. Queries per chunk are constant:
  channels 1, per target builder queries, state read 1 and write <= 2 per 500 records.
- **iterate()**: own keyset query per kind (ordered by id, `batch_size` rows) over the sales channels
  where one of the indexer's modules is enabled; `null` when there is none (and `getTotal()` 0).
  Offsets are `{kind, lastId}`. Messages carry `isFullIndexing`, so they use the bulk lane.
  `Reindexer::reindex(types)` (admin route `POST /api/_action/mvx-active-campaign/reindex`, ACL
  `activecampaign_connection:update`) dispatches core `IterateEntityIndexerMessage`s.
- **Payload builders** must build only from the record ids and the connection id: the indexer and
  the handler may pass differently loaded connection entities (the handler loads the sales channels,
  the indexer does not).
- **Customer aggregates** (`Sync\Aggregate\CustomerAggregateLoader`, two queries per batch): order
  count, lifetime and average value (integer cents, default currency), last order date (UTC) and
  favourite category, for orders of the connection's channels, live version, not cancelled. Contact field
  contributors (field mapping) and the DeepData customer builder (11) expose them as `aggregate.*`
  sources, so they are part of the hash; that is why order writes re-hash their customers (the 0.8.0
  contact payload has no aggregates, so its hash does not change).
- Verified on 6.6 and 6.7: `EntityIndexer` and `EntityIndexingMessage` (`forceQueue`,
  `isFullIndexing`) have the same API; `dal:refresh:index --only/--skip` take comma-separated names
  (no wildcards); `IterateEntityIndexerMessage(name, offset, skip)`.

## Business events (subscribers)

Indexer = record state, subscriber = event in time. Every DAL write (including state transitions,
which write the state field through the DAL) is seen by the indexers; subscribers add what a write
cannot tell: that something happened, when, and with which details.

```
Shopware event ─► Subscriber\{Customer,Newsletter,Order}\*Subscriber (thin: map ids and data)
   ─► BusinessEvent\BusinessEventPublisher ─ BusinessEventGate ─► BusinessEventOccurred (in process)
        ─► BusinessEvent\RecordRefreshReaction ─► Indexer\RecordChangeProcessor (Lane::Live)
        ─► reactions of later modules (tracked events, tags, double opt-in, automations)
EntityDeleteEvent ─► Delete\SyncedRecordDeleteSubscriber ─(after the delete)─► SyncedRecordsDeletedEvent
```

- **Catalog**: `Config\BusinessEvent` (string enum, snake_case values = switch keys, `group()`,
  `isEnabledByDefault()`, `requiresTrackingConsent()`). A case is added only together with a
  reaction. Per-connection switches are stored in `activecampaign_connection.event_toggles` (JSON,
  missing key = default) and read with `ConnectionEntity::isEventToggled()`; the status endpoint lists
  the catalog (`businessEvents`) for the administration.
- **Gate** (`BusinessEventGate`): usable connection of the sales channel (`ConnectionResolver`), event
  switched on, live version. Module checks belong to the reaction (one event feeds several modules).
  Behavioural cases (`requiresTrackingConsent()`, group `tracking`) additionally need
  `Tracking\Consent\TrackingConsentInterface::isGranted()`; without consent nothing is dispatched.
- **Contract for reactions** (listeners of `BusinessEventOccurred` and `SyncedRecordsDeletedEvent`):
  dispatch queue messages only, never call ActiveCampaign, keep the work per event constant. The
  publisher catches every error and logs it; it rethrows only when the shop's transaction is already
  rollback-only.
- **Record refresh**: events that imply a changed record call `RecordChangeProcessor::process()` for
  it on the live lane. When Shopware indexes synchronously (administration), the indexer has already
  marked the record pending (`StateMachineTransitionEvent` comes after the written event in 6.6 and
  6.7), so the reaction finds it coalesced and sends nothing; with queued indexing (Store API,
  imports, `use-queue-indexing`) the reaction queues first and the indexer later finds it queued.
  Either way one message and at most one API call.
- **Order transitions**: one `StateMachineTransitionEvent` listener for `order`, `order_transaction`
  and `order_delivery` (same class in 6.6 and 6.7, from/to technical names); the order and its sales
  channel are read with one query (`Order\OrderReferenceResolver`, live version).
- **6.6 / 6.7**: `CheckoutOrderPlacedEvent` takes `(SalesChannelContext, OrderEntity)` in both (6.6
  also accepts a `Context` plus channel id); the subscriber uses only `getOrderId()`,
  `getSalesChannelId()`, `getContext()`. `GuestCustomerRegisterEvent` extends
  `CustomerRegisterEvent` but is dispatched under its own class, so both are subscribed. Shopware
  also dispatches `CustomerRegisterEvent` for every customer created through the DAL outside the
  Store API (administration, imports, Sync API), with a restored sales channel context. The
  subscriber remembers customers inserted with another source on `customer.written` (before the core
  listener) and ignores their registration event, so an import stays on the indexer's bulk lane.
- **Deletes**: `CustomerDeletedEvent` comes after the delete, when the foreign keys have already
  removed the sync state. `SyncedRecordDeleteSubscriber` therefore reads `SyncStateStore::findForEntities()`
  on `EntityDeleteEvent` (before the delete, live version only; `getIds()` drops the version, so
  the delete commands are read) and dispatches `SyncedRecordsDeletedEvent` (list of
  `DeletedSyncRecord` with remote id and refs) in `addSuccess()`, i.e. after the delete inside its
  transaction; a failed delete dispatches nothing. Deletion is not an event switch; the consumer
  decides (privacy settings).

## Contacts

`Contact` implements the sync engine's extension points for `(customer, contact)` and
`(newsletter_recipient, contact)`; the engine finds them by their tags.

```
Builder\{Customer,NewsletterRecipient}ContactBuilder (AbstractContactBuilder)
   Source\ContactRecordLoader (1 query) + Settings\ContactSettingsProvider (by connection id)
   + Field\ContactFieldValues (ContactFieldContributorInterface chain)
   + Consent\ListStatusPlanner (ListMappingResolver rules, NewsletterConsent)
   ─► Request\ContactRequestFactory::payload()            (hashed array)
Writer\{...}ContactWriter (AbstractContactWriter) ─ ContactRequestFactory::fromPayload() ─► Api contacts
Bulk\{...}ContactBulkWriter ─► import/bulk_import, import/info
Delete\ContactDeleteReaction (SyncedRecordsDeletedEvent) ─► DeleteContactMessage ─► DeleteContactHandler
```

- **Payload**: `{contact: {email, firstName, lastName, phone, fieldValues}, lists: [{id, status}],
  consent, note: {url}|null}`, sorted, so that list mappings, consent, contributor values and the note
  option are part of the hash. Builders read everything by record ids and the connection id. Skip
  codes: `no_email`, `owned_by_customer`, `guest_disabled`, `newsletter_unconfirmed`.
- **Extension point for field mapping**: tagged `ContactFieldContributorInterface` services return
  field values per record (batched); `ContactRequestFactory` (public service) is the one reader of the
  payload, for writers, bulk writers and previews.
- **Writer steps** (repeatable; remote refs `email`, `lists`, `noteId` are patched only after all
  steps): `contact/sync`, or `PUT contacts/{id}` when the e-mail changed (404: `contact/sync`; taken
  address: find the owner, `contact/merge` into it, `contact/sync`); `contactLists` only for statuses
  that differ from `remoteRefs.lists`, withdrawn consent also unsubscribes every list stored as
  active; one note. A contact imported in bulk (no id) is found by its last sent address when that
  changed.
- **Bulk**: one request per chunk of `BulkImportClient::chunks()`, so every batch id has its exact
  records. `import/info` reports failures by e-mail only: failed addresses are given up
  (`bulk_row_error`, visible in the report), the other records of a completed batch are synced with
  `remoteRefs.email` and no contact id; records of failed or interrupted batches are retried.
- **Delete reaction**: other sync rows with the same contact id, or a consenting newsletter recipient
  of a deleted customer, keep the contact (they are re-processed); otherwise the connection option
  `contact_delete_mode` decides.
- **Report**: `Sync\Report\SyncReportReader` (rows per status and failed rows with the record's
  address, error messages redacted) behind `Admin\Controller\SyncReportController`.
- Connection columns `sync_guests`, `contact_note`, `contact_delete_mode` and list mapping column
  `requires_consent` (migration 1797465600). `DoubleOptInMode::ActiveCampaign` is reserved: the
  action route rejects it and the contact sync treats a stored value like `shopware`.

## Customer preferences

```
Storefront\Account\PreferencesController ─► PreferencesPageLoader ─► StoreApi\Route\CustomerPreferencesRoute ◄─ headless clients
   GET  ─► Contact\Preference\PreferenceReader (ContactRecordLoader, ManageableListProvider, ListPreferenceStore,
            ListStatusPlanner, RemoteOptOutGuard, SyncStateStore; no ActiveCampaign call)
   PATCH ─► PreferenceUpdater ─► ListPreferenceStore::save ─ ListPreferencesUpdatedEvent
            ─► core NewsletterSubscribeRoute (consent missing) | recipients optOut (unsubscribe from all)
            ─► RecordChangeProcessor (customer, live lane)
CustomerRegisterEvent | GuestCustomerRegisterEvent | CheckoutOrderPlacedEvent ─► SignupConsentRecorder (main request field mvxActiveCampaign)
   ─► PreferenceUpdater::signup
AbstractContactBuilder ─► ListPreferenceStore::forRecords (1 query) ─► ListStatusPlanner::plan(record, connection, blocked, preferences)
Webhook\Handler\SubscriptionEventHandler ─ ListMappingResolver::isCustomerManageable ─► ListPreferenceStore (source activecampaign)
Storefront\Account\PreferencesTwigExtension: mvx_active_campaign_preferences_available(), mvx_active_campaign_signup_lists()
StoreApi\Route\TrackingRoute (track-event, tracking/identity) ─► Tracking\Event\CustomEventTracker ◄─ Storefront\Tracking\TrackingController
```

- **Planner**: `ListStatusPlanner::candidates()` returns the lists of a contact (`ListCandidate`:
  consent list, free list, manageable, matching rules); a preference applies to manageable lists only:
  `unsubscribed` → 2; `subscribed` → 1 on a free list or with consent, 2 on withdrawn consent, not
  sent while consent is missing. Lists are part of the payload hash, so a change resyncs once.
- **Keys**: preferences belong to connection + sales channel + address (lower case); the customer id
  is optional (customer e-mail changes move the rows, `CustomerEmailListener`), so the customer record
  and the newsletter recipient of one address plan the same lists and guests work through their
  recipient.
- **Webhooks** (change of 14): subscribe/unsubscribe on a manageable list writes the preference inside
  the `EchoSuppressor` write (the new hash is adopted, nothing is sent back); recipients keep their
  status. Other lists keep the consent behaviour.
- **Store API**: routes are abstract + decoratable (`AbstractCustomerPreferencesRoute`,
  `AbstractTrackingRoute`), answers `private, no-store`; `_loginRequired` without guests; rate limits
  `mvx_active_campaign_preferences` (20/10 min per customer) and `mvx_active_campaign_track_event`
  (30/min per customer). `Resources/Schema/StoreApi/openapi.json` is merged by Shopware into the Store
  API schema; the extra body field of the core routes is a schema component only (the core path
  definitions are not overwritten).
- **Templates** (block names checked on 6.6.10 and 6.7.17): `page_account_sidebar_link_orders`
  (menu entry, also in the header account menu), `component_account_register_privacy`,
  `page_checkout_confirm_tos_control` (inputs with `form="confirmOrderForm"`). Plain Bootstrap markup,
  no JS plugin.
- List mapping columns `customer_manageable`, `offer_at_signup`, `position`, `labels` (JSON
  `{languageId: {label, description}}`, validated by `MappingWriteValidator`) and table
  `activecampaign_list_preference` (migration 1798934400).

## Field mapping

```
Contact\Field\MappedFieldValueContributor (ContactFieldContributorInterface)
   Mapping\Field\FieldMappingProvider (active contact mappings out/both, target field:<id>)
   Mapping\Field\Source\ContactSourceLoader (only the sections the mappings read)
   Mapping\Field\FieldValueResolver ─ Transform\TransformationType (ordered) ─ Transform\TargetValueFormatter
Admin\Controller\FieldMappingController ─ Source\SourceCatalog (+ CustomFieldCatalog)
   ─ Remote\{RemoteFieldStore, FieldMetadataRefresher, RemoteFieldCreator, FieldOptionSynchronizer}
   ─ Contact\Field\ContactPayloadPreview ─ Defaults\DefaultFieldMappingCreator ─ Indexer\Reindexer
```

- **One write path**: values travel in the contact payload (`contact.fieldValues`), so they reach
  `contact/sync` and `bulk_import` (`BulkContact::fields`) and are part of the hash; a mapping or
  value change changes the hash by itself. `fieldValues` endpoints are not used.
- **Hash stability**: the contributor reads only by record ids and the connection id. The
  ActiveCampaign type is stored on the mapping (`target_field_type`), never read from the field
  cache, so the hourly refresh cannot change payloads. Translated values come from the record's
  language. Money is `Source\Cents` and formatted with integer math.
- **Queries** per batch: custom field types 1, customers or recipients 1, tags 1, addresses 1
  (UNION of billing and shipping), aggregates 3 (channels + `CustomerAggregateLoader`), context 4 — each
  only when a mapping reads the section.
- **Transformations** are a closed set (`TransformationType` enum with `validate()` and `apply()`);
  `MappingWriteValidator` rejects unknown types and options, source paths that do not belong to the
  source type, contact targets other than standard keys or `field:<id>`, and unknown field types.
- **Field cache** `activecampaign_remote_field` (plain SQL, PK connection + field id, FK cascade):
  replaced per connection by `FieldMetadataRefresher` (a `MetadataRefresherInterface`, hourly, and
  on demand). `RemoteFieldCreator` reuses fields by normalised personalization tag (`Remote\Perstag`),
  cache first, then a fresh read.
- **Preview** builds through `PayloadFactory` with `Context::createCLIContext()` and reads the payload
  with `ContactRequestFactory`, like the writer; the body is `ContactPayload::toArray()`.
- **Defaults**: `Defaults\DefaultFieldMappingSubscriber` queues `CreateDefaultFieldMappingsMessage`
  (operation message) for every inserted connection; the handler creates the `SW_*` fields and the
  mappings (`is_default`), skipping mapped targets and existing defaults.
- **Resync prompt**: `FieldMappingChangeListener` reads the connections of mapping writes and deletes
  in `PreWriteValidationEvent` and sets `activecampaign_connection.field_mapping_changed_at` (write
  protected) after the write. The resync route starts `Reindexer::reindex(['contact'], [ecom-customer
  skipped])` and clears it; it covers every connection, but unchanged hashes send nothing.
- Account and deal targets reuse `FieldValueResolver` when the CRM module adds their contributors.
- The directions `in` and `both` are used by webhooks (see *Webhooks*): `MappingWriteValidator`
  allows them only for contact targets other than the e-mail address, writable sources
  (`SourceCatalog::isInboundWritable()`: customer first and last name, title, birthday, customer
  custom fields; the catalog entry carries `inbound` for the administration) and reversible
  transformations (`Transform\InboundValueConverter`).

## Tags

```
Contact\Builder ─► Tag\ContactTagCollector ─ Settings\ContactSettingsProvider (prefix, default and event tag options)
                                           ─ Mapping\Tag\TagRuleProvider ─ Tag\Rule\CustomerRuleEvaluator (BaseContextProvider)
                                           ─ Tag\Event\EventTagStore ─► Tag\TagPlanner (pure) ─► payload.tags {add, keep}
Contact\Writer ─► Tag\ContactTagWriter ─ Tag\Remote\TagResolver (TagIdStoreInterface = RemoteTagStore, lock) ─► Api contactTags
BusinessEventOccurred ─► Tag\Event\EventTagReaction (priority 10, before RecordRefreshReaction)
Tag\Change\TagRuleChangeListener (tag_rules_changed_at) · Tag\Change\TagRecheckTask (daily, time-based rules only)
Admin\Controller\TagController (tags list/create, rule-check, recheck)
```

- **Tags are a payload section, not a remote type**: `tags: {add, keep}` is only present when it is
  not empty, so contacts without tags keep their 0.9.0 hash. The writer removes every owned tag
  that is neither in `add` nor in `keep`.
- **Ownership**: `remoteRefs.tags = [{n, id, ct, own}]` (a JSON list, so the merge patch replaces
  it). A write with differences reads the contact's tags first; a tag found there is `own: false`. A
  failure half way saves the record of what was done (`SyncStateStore::patchRemoteRefs()`) before
  the error is rethrown, so a retry does not adopt the plugin's own tags as manual ones.
- **Rule evaluation spike (6.6.10 and 6.7.17)**: `SalesChannelContext` is a `Struct` in both;
  `assign(['customer', 'currentCustomerGroup'])` on a clone works. 6.7 conditions read
  `CheckoutRuleScope::getCustomer()` (customer or prospective customer), 6.6 the context's customer;
  the clone serves both. Core `RulePayloadSubscriber` builds a missing payload on load; an invalid
  rule has none (unknown). The per-condition matrix in `TagSyncTest::testRuleEvaluationPerCondition`
  runs on both versions in CI.
- **Bulk**: `BulkEligibilityInterface` (optional for bulk writers) sends records the bulk API cannot
  write completely as record messages on the bulk lane (`SyncDispatcher::dispatchRecordMessages()`).
  `BulkWriterInterface::resolve()` receives the connection id (tag refs are planned again there).
- Administration: `rule.activeCampaignTagRules` (`Mapping\Tag\Extension\RuleTagRuleExtension`,
  CascadeDelete) for the rule awareness (`activeCampaignTagRules` with `notEquals` of cart, item,
  promotion and flow conditions) and the rule's assignments tab; the tag rule has a `rule`
  association.

## E-commerce

```
Ecom\Customer\EcomCustomerBuilder (customer, ecom_customer) ─ EcomCustomerWriter (PUT known id │ find by external id │ create │ 422: adopt by e-mail)
Ecom\Order\EcomOrderBuilder (order, ecom_order) ─ OrderAmounts, OrderStateMapper (pure), Product\ProductLineEnricher, Url\StorefrontUrlResolver
Ecom\Order\EcomOrderWriter ─ Customer\EcomCustomerResolver (customer lock) ─ Cart\CartStore (converted cart) ─► Api ecomOrders
Ecom\Delete\EcomDeleteReaction (SyncedRecordsDeletedEvent) ─► DeleteEcomRecordMessage ─► DeleteEcomRecordHandler
Ecom\Product\ProductPayloadBuilder (product, product) ─ CatalogSettingsProvider, ProductRecordLoader (sales_channel.product), ProductPayloadMapper (pure), ProductUrlResolver
Ecom\Product\ProductBatchWriter (BatchWriterInterface) ─► ProductMutation ─► Api ecom/graphql bulkUpsertProducts
Ecom\Product\ProductDeleteReaction (SyncedRecordsDeletedEvent) ─► DeleteProductsMessage ─► DeleteProductsHandler (hidden upsert)
ProductStockAlteredEvent / product_visibility delete ─► Subscriber\Product\ProductChangeSubscriber ─► Indexer\ProductChangesMessage ─► ProductChangesHandler ─► RecordChangeProcessor
CartSavedEvent / CartVerifyPersistEvent / CartConvertedEvent ─► Cart\CartCaptureSubscriber ─► activecampaign_cart (one statement)
Cart\CartScanTask (5 min) ─► CartScanner ─► SyncCartMessage ─► SyncCartHandler ─► Api ecomOrders (externalcheckoutid)
Storefront\Cart\CartRecoveryController ─ Cart\CartRecoverySigner ─► CartService (no login)
```

- **Payloads** read everything by record ids and the connection id; options come from
  `Settings\EcomSettingsProvider` (plain SQL by connection id). The order payload is
  `{order: {ecomOrder attributes without customerid}, customerId, delete}`; no clock is read, so the
  hash changes only with the data: the update date is the newest `state_machine_history` entry of
  the order, its transactions and deliveries; `source` and the import window are relative to the
  fixed `deep_data_since` of the connection. Queries per batch: orders, lines, payments, deliveries,
  refunds, history and domains one each, plus three per sales channel and language (enricher).
- **Contract with the product catalog**: the external id of an e-commerce order product is the
  product id of the variant (`order_line_item.product_id`, for carts the line's referenced id); the
  catalog uses the same id as `storePrimaryId`. Both build product URLs with `ProductUrlResolver`.
- **Amounts**: value × 100, rounded, in the order's currency (no conversion), for every currency
  (`@todo sandbox` zero-decimal currencies).
- **E-commerce customer on demand**: `EcomCustomerResolver::ensure()` builds the customer through
  `PayloadFactory`, takes the customer's `RecordLock` (blocking: `acquireBlocking()`), writes it when
  its hash differs and records it with `markSynced()` and that hash, so the customer's own message
  finds it unchanged. A customer that cannot be built throws `Sync\Engine\PermanentSyncException`
  (given up with its code).
- **States**: `OrderStateMapper` decides (latest transaction wins); mode `delete` deletes the order
  and records `remoteRefs.deleted`, so a delete reaction does not delete it twice.
- **Carts** (`activecampaign_cart`, FK cascade on connection, sales channel and customer): one active
  row (open, queued, abandoned) per context token, enforced by a unique key on the generated column
  `active_token`. Capture is an `INSERT ... ON DUPLICATE KEY UPDATE`; a changed snapshot opens a sent
  cart again. `CartConvertedEvent` (inside `OrderConverter`, before the order is written) sets
  `order_id` and makes the row history, so the next cart of the token is a new row with a new
  `externalcheckoutid`. The scan expires carts past their maximum age, reopens queued carts whose
  message was lost and conversions whose order was never written (1 hour to 1 day), removes history
  after 30 days, then queues due carts (keyset pages of 500, `SyncCartMessage` of 50 ids). The
  handler skips carts that are no longer queued, checks the consent option, resolves the customer,
  POSTs or PUTs and keeps the remote id even when the cart changed meanwhile; temporary errors reopen
  the cart for the next scan (5 attempts), 429 requeues the rest. The order writer converts a sent
  cart with a PUT on its id under the cart's lock.
- **Spike (6.6.10 and 6.7.17)**: `CartSavedEvent` and `CartVerifyPersistEvent` are dispatched by the
  database and the Redis cart persister in both versions (checked with Redis cart storage in both
  shops: the cart tests pass, the carts are in Redis); `CartConvertedEvent` carries the converted
  order data with its `id`. Administration carts (`AdminSalesChannelApiSource`) are ignored.
- **Recovery link**: HMAC-SHA256 (key derived from `kernel.secret`) over `cart|id|connection|created_at`,
  base64url, compared with `hash_equals`; valid while the row exists and for `abandoned_cart_link_days`.
  The controller (storefront route scope, registered explicitly with the container like Shopware's
  own controllers) redirects to the cart's domain, switches the currency with `ContextSwitchRoute`,
  adds the missing products with `LineItemFactoryRegistry` and `CartService` and never touches the
  customer of the context.
- **Catalog payload** (`ProductPayloadBuilder`): settings by connection id (`CatalogSettingsProvider`:
  DeepData id, assigned channels ordered by sales channel creation, catalog channel, categories, only
  available), two pre-queries (`ProductRecordLoader::records()`: parent, children, inherited active,
  available, visibilities of the product or its parent, inherited category tree), then per effective
  channel (`CatalogSettings::channelFor()`) one `sales_channel.product` search with an anonymous
  `SalesChannelContext` created per call (a context knows only the taxes of its creation time; it has
  no rules, so rule prices are not applied), domains and SEO paths. The draft's sales channel is that
  channel, so `SyncGate` checks module and ownership for it. Parents with variants: `variant_parent`;
  inactive, invisible, filtered or unavailable (option) products and products the channel search
  does not return: the hidden payload `{storePrimaryId, legacyConnectionId, isDeleted: true,
  isVisible: false, _hide}` (keys starting with `_` are internal and never sent). Queries per
  batch are constant (checked by `ProductCatalogLoadTest`).
- **Batch writer** (`Sync\Engine\BatchWriterInterface`, optional per type instead of a
  `RemoteWriterInterface`): `SyncRecordsHandler` runs gate, change detection and lock for every
  record as before, then one `writeMany()` with the locked records; each record gets a `WriteResult`
  or its error (recorded as usual, a `RateLimitedException` requeues only those records with the
  Retry-After delay). `ProductBatchWriter` chunks by count and body size, bisects a chunk on a
  GraphQL error until the failing product is isolated, gives the rest of the call to the error of a
  rate limit or server error, skips hidden payloads of products that were never sent (remote ref
  `sent`) and takes the ActiveCampaign id from the response (matched by `storePrimaryId`).
- **Hiding**: `ChannelConnectionMap` maps products also to the connections that already have a sync
  state for them, and the full reindex includes them, so a product that lost all visibilities is
  still built for that connection and hidden. Deletes: `SyncedRecordDeleteSubscriber` adds the
  variants of deleted parents (the database cascade deletes them without delete commands), and
  `ProductDeleteReaction` sends one `DeleteProductsMessage` per connection and 50 products (hidden
  upsert by key; `deleteProduct` is not used).
- **Stock and visibility deletes** are not visible in the indexer's write event (stock is plain SQL in
  `StockStorage`, which dispatches `ProductStockAlteredEvent` after updating `stock` and `available`
  in 6.6 and 6.7; a visibility delete has no product id). `ProductChangeSubscriber` queues the
  products with a `ProductChangesMessage` (activecampaign transport; the handler runs
  `RecordChangeProcessor` on the live lane), so the checkout builds no catalog payloads.
- **Catalog options** (`catalog_sales_channel_id` FK set null, `catalog_category_ids`,
  `catalog_only_available`): `ConnectionWriter` sets `catalog_settings_changed_at` when they change;
  the reindex route with `connectionId` and type product clears it.

## Tracking

```
Storefront\Cookie\TrackingCookieListener (6.7.3+, CookieGroupCollectEvent) | TrackingCookieProvider (6.6-6.7.2, decorator)
   ─ TrackingCookieAvailability (siteTracking or eventTracking on for the channel)
Storefront\Tracking\TrackingPageSubscriber (page extension, no personal data) ─► views/storefront/base.html.twig
   ─► storefront JS plugin (consent, beacon, prism.js) ─► Storefront\Tracking\TrackingController (beacon, custom events, BeaconThrottle)
Subscriber\Tracking\StorefrontTrackingSubscriber (cart, wishlist, review, checkout, login) ─► BusinessEventPublisher
BusinessEventOccurred ─► Tracking\Event\TrackEventReaction ─ TrackingEmailResolver, EventDataBuilder ─► EventTracker
   ─► TrackEventMessage (live lane) ─► TrackEventHandler ─ OperationRetrier ─► Api\EventTracking\EventTrackingClient (trackcmp.net)
Sync\Metadata (hourly, TrackingSetupTrigger on writes, admin route) ─► Tracking\Setup\TrackingSetupRefresher
   ─ Api\Resource\Tracking\TrackingSetupClient, DomainWhitelister, EventNameRegistrar, TrackingCodeParser ─► tracking_setup
```

- **Consent contract** (consent management builds on it): `TrackingConsentInterface::isGranted()`
  answers for the current main request. The service is `ContextTrackingConsent`: Store API requests
  read the decision stored in the context token payload (`mvxActiveCampaignTrackingConsent`, written by
  `StoreApi\Route\TrackingConsentRoute`), every other request goes to `CookieTrackingConsent`, which
  reads the cookie `mvx-active-campaign-tracking` = `1` (`Tracking\Consent\TrackingCookie`) and denies
  without a request (CLI, workers). The cookie group "ActiveCampaign" and the
  cookie are owned here; consent management must not add a second group or cookie. It extends the
  decision by decorating the interface service (e.g. CMP options, a header for headless shops) and
  may use the storefront bridge event `mvx-active-campaign:consent` (`{detail: {granted, forms?}}`),
  which writes the same cookies. A revoke calls `pgo('setTrackByDefault', false)` on a loaded script
  and expires the ActiveCampaign cookies (`helper/ac-cookies.js`) on the host and its parent domains. Every consumer asks the interface, never the cookie.
- **Where consent is checked**: `BusinessEventGate` (behavioural cases), `TrackEventReaction`
  (`order_placed`, which also drives the order sync), `TrackingController` (beacon, custom events),
  the storefront plugin (no script, no request before consent).
- **Cookie registration**: `services.php` registers exactly one of listener and decorator by
  `class_exists(CookieGroupCollectEvent::class)`, so 6.7.3+ never lists the group twice. The 6.6
  interface has no request argument; the decorator reads the sales channel from the main request.
  PHPStan excludes the listener on 6.6 (`phpstan-compat.php`).
- **One storefront build** (webpack through shopware-cli) runs on 6.6 and 6.7: it uses only
  `window.PluginBaseClass`, `window.PluginManager` and `document.$emitter` (event
  `CookieConfiguration_Update`, detail `{cookie: bool}`), no imports of Shopware sources.
- **Beacon instead of page events** for views and searches: the HTTP cache serves pages without
  running `*PageLoadedEvent`. The beacon answer (`{email}`) is `private, no-store`.
- **Events**: subject = customer (or order for `order_placed`); without an e-mail nothing is queued.
  `EventTracker` checks the module gate, the tracking account id and the event key (hint) and queues
  `TrackEventMessage(connection, event, email, eventData, occurredAt)`; the e-mail is personal data
  in `messenger_messages` for the seconds until delivery. The handler drops events older than a day,
  reads the event key, and spaces requests per actid with the account rate limiter (key
  `trackcmp:<actid>`). `success: 0` and 4xx are permanent, 429/5xx/network retried by the queue.
- **Setup** is add-only and idempotent; a permanent error of a step is recorded in `tracking_setup`
  (`{checkedAt, siteTracking, accountId, domains: [{host, status}], eventTracking, eventNames: [{name,
  status}], errors}`) and the next step runs. The derived account id is used for the site script only;
  the event `actid` is always the entered `tracking_account_id`.
- **Conversions** are not created (no API for triggers); the user guide documents the manual trigger on the
  tracked `order_placed` event.
- Columns `custom_tracking_events` and `tracking_setup` (write protected), migration 1797897600.

## Webhooks

```
ActiveCampaign ─POST form─► Webhook\Controller\WebhookController (api scope, auth_required false)
   size 413 · FailedAuthThrottle 429 · WebhookTokenStore (hash_equals) 403 · WebhookSignatureVerifier 403
   · connection/module off 202 "ignored" · Inbox\WebhookEventStore::insert (INSERT IGNORE, dedupe) ─► 202
   ─► ProcessWebhookEventMessage (live lane) ─► Queue\ProcessWebhookEventHandler
        ─► Handler\{Subscription,Update,Tag,Bounce,Deal}EventHandler (tagged, by type)
             Inbound\ContactRecordFinder (sync state remote id, else e-mail; channels of the connection)
             Inbound\RemoteContactStore (activecampaign_remote_contact, row lock)
             Inbound\NewsletterStatusApplier · Inbound\CustomerFieldApplier (mappings in/both)
             Inbound\EchoSuppressor ─► SyncStateStore::adoptRemoteChange | RecordChangeProcessor
        ─► Event\ActiveCampaignWebhookReceivedEvent (after the writes, processed events)
Sync\Metadata (hourly, WebhookSetupTrigger on writes, admin, CLI) ─► Setup\WebhookRegistrar ─► webhook_setup
Connection\Removal\WebhookCleanup · Lifecycle\Uninstall\WebhookUninstallCleaner · Command\CleanupRemoteCommand
```

- **URL contract**: `<base>/api/mvx-active-campaign/webhook/<connection id>/<token>`
  (`Setup\WebhookUrlBuilder`; base = setting `webhookBaseUrl`, else `APP_URL`). The task text's
  `/activecampaign/webhook/...` is superseded by the contract of the connection removal. An API
  route with `auth_required: false` (checked on 6.6.10 and 6.7.17: `ApiRouteScope` accepts the
  `SystemSource` of unauthenticated requests) needs no storefront, sales channel domain or CSRF
  token.
- **Token and signature**: 32 random bytes, base64url, `SecretField::WebhookToken` (encrypted like
  the API key). The webhook carries a signature header (`X-Mvx-Signature`, secret =
  HMAC-SHA256("signature", token)); a request with the header must match it (hex or base64, `@todo
  sandbox`), a request without relies on the token. GET responses blank the secret, so the registrar
  compares URL, name, events, sources and list only; a new token changes the URL.
- **Answers**: never 410 (ActiveCampaign would disable the webhook for good); an inactive connection
  or module gets 202 `ignored`. Only failed authentications are throttled (30/min/IP in the rate
  limiter pool): ActiveCampaign does not retry, a refused valid delivery is lost.
- **Inbox** `activecampaign_webhook_event` (FK cascade on the connection): dedupe hash = sha256 of
  the form data with sorted keys, UNIQUE (connection, hash); status `received|processed|ignored|failed`
  with a reason (`unknown_contact`, `stale`, `connection_inactive`, ...). The row is committed before
  the 202. The `sync_retry` task requeues `received` rows older than 2 minutes
  (`WebhookEventRequeuer`), `sync_prune` deletes finished rows after 7 days, failed after 30.
- **Remote contact** `activecampaign_remote_contact` (FK cascade on connection, customer, recipient;
  UNIQUE connection + remote id): `list_statuses` `{list id: {status, at, source}}`, `tags` (names),
  `bounce_type`, `bounced_at`. DAL definition read only; `customer.activeCampaignRemoteContacts`.
  List events older than the recorded `at` of their list are ignored (`stale`).
- **Consent lists** (`NewsletterStatusApplier`): matching newsletter mappings, else the default
  list, plus customer mappings with `requiresConsent`; list 0 / none = all lists. Lists the customer
  can manage are not consent lists here: their events write the list preference (see *Customer
  preferences*). Unsubscribe:
  recipients `optOut`. Subscribe: `optOut|notSet` → `optIn` (confirmedAt = event time) only for
  sources in `webhook_subscribe_sources` (default `["public"]`). Free lists only record the remote
  status; `Contact\Consent\RemoteOptOutGuard` (one query per batch) makes `ListStatusPlanner` omit a
  free list the customer unsubscribed from until a newsletter consent newer than the opt-out exists
  (or a subscribe event sets the list active again).
- **Loop prevention**: sources never include `api`. `EchoSuppressor` builds the contact payloads
  of the found records, runs the writes in system scope with the indexer skip
  `activecampaign.contact` (core indexers still run), builds them again and calls
  `SyncStateStore::adoptRemoteChange(key, oldHash, newHash, refsPatch)`: a conditional update
  (`payload_hash = old AND status = synced`) that stores the new hash and patches `remoteRefs.lists`
  with the webhook's list status. Records that were not in sync get the patch and go through
  `RecordChangeProcessor`, so the writer does not send the webhook's list status back. DeepData
  customers (marketing flag) are processed normally. A DAL write dispatches no
  `NewsletterUnsubscribeEvent`, so business event reactions do not run.
- **Registration** (`WebhookRegistrar`, a `MetadataRefresherInterface`): on = connection switch and
  the plugin setting for one of the connection's channels. Events: subscribe, unsubscribe, update,
  bounce, contact_tag_added/removed, plus deal_update with the CRM module; sources public, admin,
  system; list 0. Missing → POST, different → PUT, duplicates and off → DELETE (404 = done). The
  result (`{checkedAt, enabled, baseUrlWarning, webhookId, url (masked), events, sources, error}`) is
  stored in `webhook_setup` (write protected). `WebhookSetupTrigger` queues the refresh after writes
  of name, active, modules, channels and of the settings `webhooks`, `crm`, `webhookBaseUrl`. Inactive
  connections are not refreshed (their endpoint answers `ignored`).
- **Removal**: `Connection\Removal\WebhookCleanup` (step `webhooks` of the delete). Uninstall:
  `WebhookUninstallCleaner` (remote priority, built by hand: secret key from the environment or
  `kernel.secret`, in-memory rate limiter, no API logging, the plugin's HTTP client when it still
  exists), also with *keep user data* (`UninstallCleanerFactory::remote()`).
- Connection columns `webhook_token_ciphertext`/`_hint` (unmapped), `webhook_setup`,
  `webhook_subscribe_sources`, `webhook_bounce_action` (`record|unsubscribe`); migration 1797984000.
- **Not handled** (scope): sent/open/click/forward/reply, creating records, e-mail changes, writing
  customer tags, deal mapping, removal on plugin deactivation, the `api` source and a
  periodic reconciliation of list statuses.

## Flow Builder

```
Flow\Action\*Action (FlowAction, tag flow.action + key) ─► Dispatch\FlowActionDispatcher
   FlowTargetResolver (store ids only: order customer, else customer) · connection (trigger's, else ConnectionModuleGate flowBuilder)
   · Config\FlowActionConfig · connection-bound ids · FlowConsentChecker (subscribe, track event)
   ─► Queue\FlowActionMessage (live lane, 15 s delay) | Tracking\Event\TrackEventMessage (track event)
Queue\FlowActionHandler ─ contact id (trigger) or contact/sync(e-mail) ─ OperationRetrier ─► Execution\*ActionExecutor (tagged) ─► Api
Webhook\Event\ActiveCampaignWebhookReceivedEvent ─► Trigger\WebhookFlowBridge ─ ContactRecordFinder ─► Trigger\Event\* (FlowEventAware)
   ─► Shopware FlowDispatcher (in the worker) · Aware\ActiveCampaignContactStorer (contact + connection id in the flow store)
Trigger\FlowTriggerCollector (BusinessEventCollectorEvent) · Validation\FlowSequenceConfigValidator (PreWriteValidationEvent)
Admin\Controller\FlowMetadataController (connections, cached options, refresh) · Lifecycle\Uninstall\FlowCleaner
```

- **Actions** extend `FlowAction` (6.6 and 6.7 share the contract); `services.php` tags them
  `flow.action` with the action name as `key` (both versions look actions up by that key). They
  require `CustomerAware`, `OrderAware` or `ActiveCampaignContactAware` (OR in the administration),
  read only ids from the flow store and are not `TransactionalAction`s (no database writes). The
  base class catches every `Throwable`, so an action never stops the flow.
- **Execution timing**: Shopware runs flows right after the event; with the feature flag
  `FLOW_EXECUTION_AFTER_BUSINESS_PROCESS` (6.8 default) after the request, console command or
  worker message (`WorkerMessageHandledEvent`), so the webhook triggers also run in the worker. The
  15 s delay of the message is a heuristic for the debounced contact sync; without it the handler
  still finds or creates the contact by e-mail.
- **Config** (`flow_sequence.config`): names (tags, event) are portable; list, automation and field
  ids carry `connectionId` and are skipped with a warning on another connection. Consent actions
  have `otherLegalBasis` (default false). The validator checks keys, names and that the connection
  exists, never remote ids (the handler drops unknown ids as permanent errors).
- **Ownership**: executors never touch `remoteRefs.tags` or `remoteRefs.lists`, so the tag planner
  and `ListStatusPlanner` neither remove nor revert flow changes (a flow tag that a rule meets is
  recorded `own: false`).
- **Idempotency**: add tag tolerates 422; list status is idempotent; add automation checks the
  contact's automations only on a retry (`attempt > 0`), so a legitimate re-entry still works;
  removals tolerate 404.
- **Triggers**: one event class per webhook type (unsubscribe, subscribe, contact_tag_added/removed,
  deal_update), each `FlowEventAware`, `CustomerAware`, `MailAware`, `ScalarValuesAware` and
  `ActiveCampaignContactAware` (custom aware interface with `#[IsFlowEventAware]`). Dispatched once
  per sales channel of the connection with a customer of the contact (registered before guests);
  newsletter-only contacts are not bridged. Context: sales channel source of the customer's channel.
  Dedupe comes from the webhook inbox; the `api` source is never registered, so no loops.
- **Administration**: one modal `mvx-ac-flow-action-modal` for all actions (override of
  `sw-flow-sequence-action.modalName`); labels, icons, the group and descriptions through
  `flowBuilderService` (`addLabels`, `addIcons`, `addGroups`, `addActionGroupMapping`,
  `addDescriptionCallbacks`, present in 6.6 and 6.7). Text fields in the modal carry no help-text
  tooltip: on 6.7 the `mt-*` tooltip of a field inside the flow modal breaks the sequence rendering
  when the modal closes; hints are plain text instead. Trigger labels: `sw-flow.triggers.*`.

## Rule Builder

```
Rule\Condition\{CustomerTag,CustomerList,CustomerBounced,CustomerLeadScore}Rule (extends ActiveCampaignContactRule, tag shopware.rule.definition, no dependencies)
   └─ read customer extension mvxActiveCampaignContact = Rule\Data\ActiveCampaignContactData
Rule\Data\ContactDataContextFactory (decorates SalesChannelContextFactory) ─ RuleUsageFlag (cache.object) ─ ConnectionModuleGate ruleBuilder
   ─► RemoteContactDataLoader (one query: customer_id, else e-mail; index connection_id + email)
Webhook handlers (14) ─► RemoteContactStore::change (tags, list statuses, bounce)
Rule\Refresh\RuleDataRefreshTask (60 min) ─► RuleDataPullMessage (bulk lane) ─► RuleDataPullHandler ─► RuleDataPuller
   ─ ConditionReferenceCollector (tag names, list ids in rule_condition.value) ─ GET /contacts?tagid|listid ─► RemoteContactStore::merge
Rule\Refresh\ContactDataRefreshTrigger (login, registration, guest) ─► RefreshContactDataMessage (bulk lane, 20 s delay)
   ─► RefreshContactDataHandler ─► ContactDataRefresher (contactTags, contactLists, scoreValues; 6 h debounce)
Rule\Validation\AcConditionUsageValidator (PreWriteValidationEvent) · Admin\Controller\RuleMetadataController (connections, lists, scores)
Sync\Metadata\Remote kind score (GET /scores, contact scores, only for connections with ruleBuilder)
```

- **Pure conditions**: `match()` reads only the extension (`CheckoutRuleScope::getSalesChannelContext()->getCustomer()`,
  the same on 6.6 and 6.7; flow scopes on 6.7 extend it). No customer or no extension (module off,
  no rule with an ActiveCampaign condition) → false; an empty extension (no row) lets negative
  conditions match. Connection-bound conditions compare `connectionId` with the extension's.
- **Context decorator**: the service id `Shopware\Core\System\SalesChannel\Context\SalesChannelContextFactory`
  is the same on 6.6 and 6.7; the decorator sits inside the core `CachedSalesChannelContextFactory`,
  which never caches contexts with a customer. Contexts are rebuilt per request and `CartRuleLoader`
  matches again on every cart load, so a webhook changes promotions on the next cart request; no rule
  cache needs invalidation. Errors while loading are logged and leave the extension out.
- **Pull merge rules** (`RemoteContactStore::merge`, row locks per chunk of 200, does not touch
  `last_event_at` but stamps `refreshed_at`): tag members get the name; non-members lose it unless
  `last_event_at` ≥ pull start or the member list was cut by the page budget (100 × 100). Lists:
  gap fill with `{active, at, source: pull}`. Members are filtered to customers of the connection's
  channels (one query per page) and linked (`customer_id`), so the customer FK cascade covers deletes.
  Tags are never created by the pull (unknown tag = no members).
- **Login refresh** replaces tags and scores and gap-fills list statuses; the contact id comes from
  the row, the sync state or `GET /contacts?email=`; unknown tag ids are resolved with `GET tags/{id}`
  and cached in `activecampaign_remote_tag`.
- **Loops**: AC conditions are not allowed in tag rules: `RuleConditionInspector` (prefix `mvxAc`),
  `CustomerRuleEvaluator` (rule unusable = tags kept), `rule-awareness.js` (`notEquals`) and
  `AcConditionUsageValidator` (tag rule with such a rule, such a condition in a rule of a tag rule).
- Migration 1798329600: `scores` JSON, `refreshed_at`, index `(connection_id, email)`; e-mails are
  stored in lower case from now on (the column collation compares case-insensitively anyway).
- Administration: group `mvxActiveCampaign` and four conditions through
  `ruleConditionDataProviderService` (`upsertGroup`, `addCondition`, scope `checkout`); tag and bounce
  use `sw-condition-generic` (RuleConfig), list and score the components `mvx-ac-condition-list` and
  `mvx-ac-condition-score` (extend `sw-condition-base`).
- Cut: segment and automation conditions (unverified API filters), custom field values (use inbound
  field mappings and the core customer custom field condition).

## Forms

```
Admin sw-cms elements/blocks (category "mvx-active-campaign") ─► cms_slot.config (connection, fields, list, tags, automation, texts)
Cms\Resolver\{NativeForm,NewsletterForm,EmbedForm}CmsElementResolver ─ ConnectionModuleGate (cmsForms, same connection)
   ─ Form\Definition\FormConfigParser + RemoteFieldStore ─► Cms\Struct\{NativeForm,EmbedForm}Struct (slot.data, no visitor data)
storefront JS (form.plugin: state, prefill, visibility, submit; embed.plugin: consent gate) ─► Storefront\Form\FormController
   submit (_captcha) ─► StoreApi\Route\FormSubmitRoute ◄─ headless clients
      SlotFormConfigLoader (slot + entity slotConfig, live version, context language) · Honeypot · FormRateLimiter
      · DataValidator(FormValidationFactory) · FormSubmitter ─► Submission\SubmissionStore (activecampaign_form_submission)
         DOI: FormDoubleOptInEvent ─► flow "send mail" (migration) ─► confirm link ─► Confirm\FormConfirmer
         no DOI / confirmed ─► Queue\SubmitFormMessage (live lane) ─► SubmitFormHandler ─ OperationRetrier ─► Api
ContactForm\ContactFormSubscriber (ContactFormEvent, connection switch) ─► SubmissionStore ─► SubmitFormMessage
sync_retry ─► Queue\SubmissionRequeuer · sync_prune ─► Submission\SubmissionPruner · Submission\SubmissionErasure (EntityDeleteEvent)
```

- **Native first, embed optional**: native elements are rendered by Shopware and submitted through
  the Store API route; the embed element only places ActiveCampaign's script after consent (entry
  `mvx-active-campaign-forms` in the cookie group of tracking: `TrackingCookieAvailability::forms()`;
  the group is listed when tracking or CMS forms run, each entry only when its module runs).
- **Server-side config only**: the submit route loads the slot (live version, context language),
  applies the slot config override of the given category, landing page or product (direct override
  only; the 6.7 inheritance of parent overrides is not resolved) and never takes list, tags or
  automation from the request. A slot of another type, another connection than the channel's or a
  disabled module answers 404.
- **Abuse**: honeypot `hp` (fake success, nothing stored); Shopware's rate limiter with the plugin's
  limits `mvx_active_campaign_form` (5 per 10 minutes per IP hash and slot) and
  `mvx_active_campaign_form_email` (3 per hour), configured in `packages/mvx_active_campaign_rate_limiter.php`
  (merged into `shopware.api.rate_limiter` on 6.6.10 and 6.7.17). 429 carries `seconds`; 6.7 adds the
  `Retry-After` header for Store API answers, the storefront route sets it on both versions. The
  storefront route has `_captcha: true` (Shopware answers a failed captcha with its alert list).
- **Submissions** (`activecampaign_form_submission`, FK cascade on the connection, plain SQL): status
  `pending_confirmation|queued|sent|failed|expired`, payload `{fields, listId, tags, automationId,
  done, contactId}`, `confirm_hash` (SHA-256 of the 32-byte token that only the mail contains),
  `email_hash`, `ip_hash` (HMAC with the kernel secret), `consent_text`, `next_attempt_at` (retry
  backoff, so the requeuer only picks lost messages). Prune: pending older than 7 days expire;
  finished rows are blanked after `formRetentionDays` (email, payload, confirm hash, error); the
  proof stays until a customer or newsletter recipient with the address is deleted.
- **Double opt-in**: connection mode `shopware` with a list or a required consent. The flow event
  `mvx_active_campaign.form.double_opt_in` (MailAware, ScalarValuesAware: `url`, `formTitle`,
  `email`) is registered in the business event collector; migration 1798156800 adds the mail template
  type, its default template (en-GB, de-DE, plain SQL that runs on 6.6 and 6.7) and the flow
  (idempotent, flow indexer registered); `Lifecycle\Uninstall\FormMailCleaner` removes them. The
  confirmation URL is the plugin setting `formConfirmUrl` (headless) or the storefront route on the
  requested or best matching domain.
- **Queue steps** (`SubmitFormHandler`): `contact/sync` (non-empty values only; checkbox fields as
  `||a||b||`), `contactLists` status 1, tags through `TagResolver` (not in `remoteRefs.tags`, so the
  record sync never removes them), `contactAutomations` (`Api\Resource\ContactAutomation`, 422 =
  already in). Finished steps are saved in the payload; `OperationRetrier` got optional give-up and
  retry callbacks for the row status. The record sync only unsubscribes lists stored in its own
  `remoteRefs.lists`, so a form list is never unsubscribed by a later customer sync.
- **Contact form**: connection columns `contact_form_sync` (default off) and `contact_form_tag`
  (migration 1798070400); gated by the `contacts` module; no list, no subject or message.
- **Administration**: `Admin\Controller\FormController` (`/api/_action/mvx-active-campaign/forms/{id}/options`:
  lists, automations and forms cached five minutes, cached custom fields, embed host suggestion;
  `/submissions`: counts). CMS viewers get `activecampaign_connection:read`. The block category label
  is the snippet `apps.sw-cms.detail.label.blockCategory.mvx-active-campaign`, which the CMS sidebar
  of 6.6.10 and 6.7.17 reads for categories of registered blocks (checked in both admin sources).

## CRM

```
Crm\Account\AccountPayloadBuilder (customer, account) ─ CrmSettingsProvider, Crm\Field\CrmFieldValues (account mappings)
Crm\Account\AccountWriter ─ AccountResolver (activecampaign_crm_account, lock per company key) ─ CrmContactResolver ─► Api accounts, accountContacts
Crm\Deal\DealPayloadBuilder (order, deal) ─ StageMapper (pure), CrmFieldValues (deal mappings + order.*), sync state (forced, existing)
Crm\Deal\DealWriter ─ CrmContactResolver, AccountResolver ─► Api deals, notes, dealTasks
Crm\Metadata\CrmMetadataRefresher (hourly with the module) ─► RemoteMetadataStore kinds pipeline, stage (parent), user, task_type, deal_field, account_field
Crm\Setup\DefaultPipelineCreator ─ Admin\Controller\CrmController (/crm/{id}/metadata|refresh|create-pipeline)
Flow\Execution\CrmActionExecutor (create_deal, add_note, create_task)
ActiveCampaignWebhookReceivedEvent (deal_update) ─► Crm\Event\DealWebhookSubscriber ─► ActiveCampaignDealUpdatedEvent
```

- **Remote types** `account` (customer) and `deal` (order) are normal sync pairs: messages
  `SyncAccountMessage`/`SyncDealMessage`, the contact indexer adds `account` to the contact option,
  the order indexer and the order record refresh (07) add `deal`, so every state transition re-hashes
  the deal. Builders read by ids and the connection id; settings come from `crm_settings` (JSON,
  `CrmSettingsProvider`, validated by `CrmSettings::fromArray()` in the save action).
- **Change detection**: the payload carries the *mapped* stage and status; the writer compares them
  with `remoteRefs.sentStage`/`sentStatus` and sends only changes (manual moves in ActiveCampaign
  stay until the mapping changes). Note and task are created once (`noteId`, `taskId`); steps done
  before an error are saved with `patchRemoteRefs()`, so a retry never duplicates a deal, note or task.
- **Accounts** are shared per company key (`vat:` or `name:`), resolved through the table first,
  then under a blocking lock a re-read, an exact name match from `accounts?search=` or a new account.
  The deal writer uses the same resolver, so deals of guests and of customers whose account sync has
  not run yet still get the account. The contact comes from the contact sync state, else
  `contact/sync` with the e-mail only.
- **Scope**: B2B (company) or all, optional minimum net amount in the default currency; the
  `create_deal` flow action records `remoteRefs.forced` (creating a skipped row when needed) and runs
  `RecordChangeProcessor`; forced and existing deals ignore the scope.
- **Plan feature** `AccountFeature::Crm` (probe `dealGroups`) is required by `Module::Crm` in
  `ConnectionModuleGate`.
- **Field mapping**: targets `account` and `deal` accept `field:<id>` only, outbound only; `order.*`
  sources only for deals (`MappingWriteValidator`). A mapping change re-syncs accounts with the
  contact resync; deals pick it up with their next order change.
- Migration 1798416000: `crm_settings`, `activecampaign_crm_account`, `activecampaign_remote_metadata.parent_remote_id`.
- Cut: Shopware B2B Components (quotes, employees), inbound account/deal mappings, deletes of
  accounts and deals, automatic notes on state changes, several pipelines per connection.

## Custom objects

```
CustomObject\Type\CustomObjectTypeInterface (tagged: WishlistItemType, ProductReviewType) ─ CustomObjectTypeRegistry
CustomObject\Schema\SchemaProvisioningTrigger (activecampaign_connection.written) ─► ProvisionCustomObjectSchemaMessage
  ─► ProvisionCustomObjectSchemaHandler (OperationRetrier) ─ CustomObjectSchemaSync ─ SchemaProvisioner ─► Api customObjects/schemas
     └─ schema became ready ─► Indexer\Reindexer('custom-object') (back-fill on the bulk lane)
Indexer\ActiveCampaignCustomObjectIndexer (customer_wishlist_product, product_review) ─► RecordChangeProcessor ─► SyncCustomObjectMessage
Wishlist\WishlistItemPayloadBuilder, Review\ProductReviewPayloadBuilder (AbstractCustomObjectPayloadBuilder) ─ settings, SchemaStateStore
Writer\WishlistItemRecordWriter, ProductReviewRecordWriter (AbstractCustomObjectRecordWriter) ─ Contact\Remote\ContactIdResolver ─► Api customObjects/records
SyncedRecordDeleteSubscriber (RootIdResolver::cascadedChildren) ─► SyncedRecordsDeletedEvent ─► Delete\CustomObjectDeleteReaction
  ─► DeleteCustomObjectRecordsMessage (≤ 50 external ids per schema) ─► DeleteCustomObjectRecordsHandler
Privacy\CustomObjectRecordStates: RemoteErasureStepInterface, LocalDataEraserInterface, SubjectDataProviderInterface
Admin\Controller\CustomObjectController (/connection/{id}/custom-objects[/provision])
```

- **Entities** `customer_wishlist_product` and `product_review` are sync entities with unversioned
  foreign key columns (`customer_wishlist_product_id`, `product_review_id`, cascade); remote type
  `custom_object`. Their sales channel is the wishlist's or the review's. externalId = Shopware id.
- **Payload** `{schemaId, externalId, customerId, email, fields: [{id, value}]}`; the schema id is part
  of the hash, so a re-created schema re-sends every record. Skips: `custom_object_disabled`,
  `custom_object_schema_missing`, `no_customer`, `no_email`, `erased` (ErasureGuard, by the record's
  created_at).
- **Schema state** `activecampaign_custom_object_schema` (connection, type key → schema id, slug,
  version, status `ready|pending|error|unavailable`, last error). The provisioner adopts by slug,
  upgrades add-only (PUT with the remote fields plus the missing ones), stops on a field type conflict
  and never deletes. Type switches: `custom_object_settings` JSON on the connection
  (`CustomObjectSettings::fromArray()` in the save action, `CustomObjectSettingsProvider`).
- **Plan**: `CustomObjectClient` maps 402 and 403 to `Api\Exception\FeatureUnavailableException`
  (permanent, failure code `feature_unavailable`), never to `AuthenticationException`, so
  `FailureRecorder`/`OperationRetrier` do not mark the connection `invalid_credentials`.
  `Connection\Write\FeatureAvailabilityRecorder` sets the feature to `unavailable` (the module gate stops
  it), deletes unsent `custom_object` state rows and logs one warning; the writer then reports the record
  as skipped (`Sync\Engine\SkipRecordException`, code `module_disabled`). The next connection test
  probes again.
- **Writes**: no batch endpoint; one upsert per record. The contact id comes from the record's last write,
  else the contact sync state, else `contact/sync` with the e-mail only. 404 on the records path: the
  schema is marked pending, provisioning queued, the record skipped (`custom_object_schema_missing`).
- **Deletes** are captured before the cascade: direct deletes of items and reviews, and through
  `RootIdResolver::cascadedChildren()` the items of deleted wishlists, customers and products and the
  reviews of deleted customers (FK `SET NULL`) and products. The handler deletes by external id
  (404 = done) and removes leftover state rows. Independent of `contact_delete_mode`.
- Migration 1798848000: sync state columns, `custom_object_settings`, `activecampaign_custom_object_schema`.
- Cut: subscriptions and reservations (no core entity), generic DAL mapper, product change fan-out to
  wishlist items, `hasMany` and non-contact relations, sync from ActiveCampaign.

## Coupons

Module `coupons`, see [reference.md](reference.md#coupon-codes). `Coupon\Campaign` (plain SQL store,
value objects, input checks), `Coupon\Assignment` (reservations with `FOR UPDATE SKIP LOCKED`, the
generated column `active_subject` = keyed e-mail hash while reserved or sent, unique per campaign),
`Coupon\Issue` (issuer, reissue rule, queue message), `Coupon\Pool` (refill with the core
`PromotionCodeService`, scheduled task, maintenance), `Coupon\Controller` + `Coupon\Webhook` (automation
endpoint through the webhook inbox; `ModuleBoundWebhookEventHandlerInterface` lets the inbox process
the event with the coupons module instead of the webhooks module), `Coupon\Redemption`,
`Coupon\Privacy` (eraser, export, `AnonymizedFieldSourceInterface` for the anonymisation) and
`Coupon\Health` (`HealthCheckContributorInterface`). Shopware's own code tables are only read, except
the payload of expired codes. Campaigns are not DAL entities: the administration uses the action
routes of `Admin\Controller\CouponController`.

## Product alerts

Module `productAlerts`, see [reference.md](reference.md#product-alerts-back-in-stock-price-drop).
`ProductAlert\Alert` (plain SQL store; status changes that must happen once are conditional updates),
`ProductAlert\Settings` (per-connection JSON settings), `ProductAlert\Subscribe` (signup, double opt-in
event and confirmation, rate limits), `ProductAlert\Detection` (change subscriber, state store, pure
transition and price rules, checker, settle handler), `ProductAlert\Delivery` (fan-out, registration,
delivery with the `SW_ALERT_*` fields, contact gap, signed unsubscribe link) and `ProductAlert\Privacy`.
Alerts are not DAL entities: the administration uses `Admin\Controller\ProductAlertController`, the
storefront `Storefront\ProductAlert` and headless clients `StoreApi\Route\ProductAlertRoute`.

```
order stock / product write / price / wishlist entry
   └─► ProductAlertChangeSubscriber ─(products of interest)─► ProductAlertCheckMessage
          └─► AlertStateChecker ─ compare with activecampaign_product_alert_state
                 ├─ 0 → >0 ─► BackInStockSettleMessage (delay settleMinutes) ─► settle handler (still available, cooldown)
                 ├─ price changed ─► price drop alerts due
                 └─ drop ≥ threshold vs. reference ─► wishlists with newsletter consent
                         └─► AlertFanOut (alert marked notified once; > 50 people: bulk lane)
                                └─► DeliverAlertMessage ─► contact/sync with SW_ALERT_* ─► TrackEventMessage (back_in_stock | price_drop)
```

## Migration from another integration

See [reference.md](reference.md#migration-from-another-integration). `IntegrationMigration\Detect`
(detection, data driven signatures), `Reconcile` (pure matchers and the Shopware lookups), `Run` (run and
report stores, privacy and retention), `Step` (dry run and apply pages, bulk lane handler), `Export`
(CSV/JSON) and `MigrationManager` (entry point of `Admin\Controller\MigrationController` and the
`migration:*` commands). The migration only writes local state; the existing sync engine does the
remote writes afterwards.

```
detect (GET connections, ecomOrders/ecomCustomers totals, contacts total, fields, tags)
   └─► dry run (MigrationStepMessage, one page per message, cursor in activecampaign_migration_run)
          contacts ─► opt-outs per mapped list ─► e-commerce customers ─► orders ─► fields ─► summary
          └─► activecampaign_migration_item (matched | conflict | ac_only | unmapped)
   └─► apply (reviewed < 24 h): adopt DeepData connection ─► SyncStateStore::seedRemote() per matched line
          ─► field mappings ─► resync run (trigger migration): PUT instead of POST
```

## Storefront HTTP cache

Every storefront page dispatches `AddCacheTagEvent('mvx-active-campaign-storefront')`
(`Storefront\Tracking\TrackingPageSubscriber`). `Connection\Cache\StorefrontCacheInvalidator`
invalidates that tag when a connection or its sales channels are written or deleted, when a key of the
plugin configuration changes and when the tracking setup finds a new site tracking account id, so
tracking and form settings never wait for the cache to expire.

## Administration

```
Admin\Controller\DashboardController ─ Admin\Dashboard\DashboardReader (SQL per connection, CooldownRegistry, Log\LogStore, WebhookEventStore, SyncRunStore, messenger.receiver_locator)
Admin\Controller\SyncStateController ─ SyncStateStore::findByIds|resetEntities, FailedSyncRetrier::retryIds, PayloadFactory (current payload), RecordChangeProcessor
Admin\Controller\ResyncController ─ Sync\Resync\ConnectionResyncer ─► ConnectionResyncMessage (bulk lane) ─► ConnectionResyncHandler ─► RecordChangeProcessor (Lane::Bulk)
Sync\Resync\AutoResyncSubscriber (connection active/modules, assignment insert, ConnectionRecoveredEvent) ─► ConnectionResyncer (trigger auto, debounced)
Admin\Controller\RecordInsightController ─ Contact\Insight\ContactInsightReader (live, cache.app 60 s) · order: sync state only
monolog channel activecampaign ─► Log\DatabaseLogHandler (≥ notice or context audit) ─► activecampaign_log · sync_prune ─► Log\LogPruner
```

- **Resync runs** (`activecampaign_sync_run`): one row per run (connection, optional sales channel,
  remote types, force, trigger manual/auto/setup, total, processed). The handler walks root ids per
  entity (customer, newsletter recipient, order live version, product by visibility of itself or its
  parent) in id order over the channels of the connection, at most 1 000 per message, and queues the
  next step; with `force` it forgets the sent hashes of each page first (`resetEntities`). Automatic
  runs are skipped while a run of the same scope is queued or running.
- **Current payload**: the sync record detail builds the payload now with `PayloadFactory` (same
  context as the handler) and redacts it; sent payloads are not stored by design.
- **Event log**: `packages/mvx_active_campaign_monolog.php` adds a `service` handler with its own
  name for the channel `activecampaign`, so it merges with the shop's monolog configuration. The
  handler keeps notices and above plus records with the context flag `audit`, drops `request`,
  `response`, `payload` and `exception` (class only), redacts the rest, derives category and code
  from the context (`category`, `code`, `errorCode`, `status`) and never throws. The dashboard counts
  `http_429` entries per account (`context.account`).
- **Credentials**: `Connection\Write\ConnectionStatusRecorder` sets `invalid_credentials` on the first
  `authentication` failure (conditional update, logged once); `ConnectionTestRunner` resets it and
  dispatches `ConnectionRecoveredEvent` when a test succeeds after a failure status.
- **ACL**: key `activecampaign` (parent `marketing`); routes check entity privileges, writes need
  `activecampaign_connection:update` (customer/order data: `customer:read`/`order:read` plus
  `activecampaign_sync_state:read`). `AdministrationApiTest` collects every write route of the plugin
  from the router and expects 403 for a viewer; read-only POST routes are listed there explicitly.
- **Administration code**: pure helpers `sync-status.js` and `sync-filters.js` (tested with
  `node --test`), shared `mvx-ac-status-badge`, `mvx-ac-record-tab` for the customer and order tabs
  (child routes through `routeMiddleware`, tab items in `sw_customer_detail_content_tab_after` and
  `sw_order_detail_content_tabs_extension`, both present in 6.6.10 and 6.7.17), list columns through
  `getCustomerColumns`/`getOrderColumns` and the `defaultCriteria`/`orderCriteria` computed properties.
  The reports route (`mvx.active.campaign.reports`, see *Reports*) is linked from the dashboard.

## Command line and monitoring

```
Command\ApiTestCommand (api:test = connection:test) ─ --url: Api\ConnectionTester · --connection/--all: Connection\Write\ConnectionTestRunner (records status)
Command\SyncFullCommand ─ Sync\Resync\ConnectionResyncer::resolveTypes|start (trigger manual) · --wait polls SyncRunStore::find
Command\SyncRetryFailedCommand ─ Sync\Engine\FailedSyncRetrier::retry · --dry-run SyncStateStore::countFailed
Command\MetadataRefreshCommand ─ Sync\Metadata\RefreshMetadataHandler::refresh (now, throws) · --queue RefreshMetadataMessage
Command\WebhookRefreshCommand (webhooks:refresh = webhooks:register) ─ Webhook\Setup\WebhookRegistrar
Command\StatusCommand ─ Health\ConnectionStateReader, Sync\Queue\QueueInspector, Health\HealthChecker
Command\HealthCommand, Admin\Controller\HealthController ─ Health\HealthChecker ─ ConnectionStateReader + QueueInspector ─► HealthEvaluator (pure) ─► HealthReport
Health\HealthCheckTask (300 s) ─► ConnectionHealthMonitor ─ ConnectionTestRunner (probe) ─► unhealthy_since / health_alerted_at ─► OutageNotifier ─► notification + log critical
```

- **Exit codes**: `Command::SUCCESS` 0, `FAILURE` 1, `INVALID` 2; `health` uses `HealthLevel::exitCode()`
  (0 OK, 1 WARNING, 2 CRITICAL, 3 UNKNOWN; invalid options are UNKNOWN). `--format=json`
  (`Command\OutputFormat`) writes only JSON to stdout, errors use the error style (stderr).
  `Command\Confirmation` asks only in interactive mode (`privacy:erase`, `cleanup-remote` without
  `--dry-run`, `sync:full --force`).
- **Queue age**: `QueueInspector` counts messages through `MessageCountAwareInterface` and reads the
  oldest available, undelivered row of `messenger_messages` for doctrine transports whose queue name is
  the transport name (the defaults); other transports report null. `DashboardReader` uses its depths.
- **Health levels**: `HealthEvaluator` is pure (unit tested); thresholds `--max-failed` (retryable
  failed rows per connection), `--max-age` (minutes; CRITICAL from 4×) and `healthAlertMinutes`
  (unreachable turns CRITICAL). A database error gives UNKNOWN.
- **Outage monitor**: probes only connections that look unhealthy (status not ok, or failed sync rows
  with `transport`, `connection_unavailable`, `authentication` or `http_5xx` updated after
  `last_tested_at`), skips accounts in a rate limit pause and `rate_limited` test results.
  `unhealthy_since` is set on the first failing run, the alert is sent once when it is older than
  `healthAlertMinutes` (`health_alerted_at`), both are cleared on recovery (a "recovered" notice only
  after an alert). Notifications are written through the `notification` repository (plain text in
  the system language en/de/pl, `requiredPrivileges` `activecampaign_connection:read`); the log entry
  is `critical`, code `connection_outage`, so shops route it with their own Monolog handlers.

## Reports

```
Report\ReportSnapshotTask (6 h) ─► RefreshReportMessage per active connection (BulkLaneMessageInterface → bulk lane)
Admin\Controller\ReportController POST refresh ─► Report\ReportOverview::requestRefresh (debounced, run state "queued") ─► RefreshReportMessage
RefreshReportHandler ─ skip on CooldownRegistry::remaining() > 0 or bulk depth > report.max_bulk_backlog
                     ─► ReportRefresher (RequestBudget report.max_requests) ─► ReportFetcher per ReportKind ─► ReportSnapshotStore::replace / setState
ReportController GET ─ ReportReader (snapshot) · AttributionReader (order SQL) · ReportOverview (summary, e-commerce, widget)
```

- **Tables**: `activecampaign_report_snapshot` (connection, kind, remote id, period; name, status,
  parent id, sent_at, metrics JSON, fetched_at) and `activecampaign_report_state` (connection, kind
  incl. `run`; status ok/unavailable/error/skipped/queued, message, fetched_at). Plain SQL, no DAL
  definitions; rates are computed in the administration (`report-metrics.js`).
- **Failures**: per kind; 402/403/404 → `unavailable`, other API errors → `error` + warning (category
  `report`), 429 → the remaining kinds are `skipped`, 401 aborts the run (run state `error`). No retry:
  the next scheduled run refreshes again.
- **Attribution**: `AttributionReader` filters live-version orders by sales channel, `order_date_time`,
  state ≠ cancelled and `campaign_code`/`affiliate_code LIKE prefix%`; amounts `amount_total /
  currency_factor`; `campaignId()` parses `<prefix>[-_]<id>`.
- **ACL**: report GET routes need `activecampaign_connection:read`, e-commerce and widget also
  `order:read`, refresh `activecampaign_connection:update`.
- **Administration**: page `mvx-active-campaign-reports` (`sw-data-grid`, `sw-tabs`, one `sw-chart` line
  chart; same props in 6.6.10 and 6.7.17), card `mvx-ac-dashboard-widget` in the
  `sw_dashboard_index_content_info_grid` block of `sw-dashboard-index` (present in both versions).

## Privacy

```
EntityDeleteEvent ─► SyncedRecordDeleteSubscriber ─► SyncedRecordsDeletedEvent
   ─► Contact\Delete\ContactDeleteReaction ─ ContactDeleteMode ─► RemoteErasurePlanner ─► DeleteContactMessage | AnonymizeRemoteDataMessage
         └► Privacy\Erasure\DeletedContactEraser ─► LocalDataEraser (tagged erasers) + ErasureStore::record (source customer_delete)
   ─► Ecom\Delete\EcomDeleteReaction ─► DeleteEcomRecordMessage | AnonymizeRemoteDataMessage (e-commerce customer)
EntityDeleteEvent (customer) ─► Privacy\Erasure\CustomerOrderCollector ─► DeleteEcomRecordMessage(order) (mode delete), remoteRefs.deleted
Admin PrivacyController POST erase | Command privacy:erase ─► SubjectResolver ─► CustomerEraser
   ─► RemoteErasurePlanner per connection (queue) ─► LocalDataEraser ─► ErasureStore::record (every connection) ─► audit log (privacy)
ActiveCampaignPayloadBuiltEvent (priority -1000) ─► ErasureGuard ─ ErasureStore (cached per connection) ─► skip "erased"
Admin PrivacyController GET export|overview ─► SubjectDataExporter ─ SubjectDataProviderInterface (tagged), ConsentReader, RemoteSubjectReader
SyncPruneTaskHandler (daily) ─► RetentionPrunerInterface (tagged): LogPruner, SubmissionPruner, WebhookEventPruner, SyncErrorPruner, RemoteContactPruner, SkippedStatePruner
Monolog channel activecampaign ─► Log\RedactingProcessor (every handler)
```

- **Erasure list** `activecampaign_erasure` (id, connection, `email_hash` = HMAC-SHA256 with the
  kernel secret, unique per connection, mode, source, erased_at). `ErasureGuard` reads the address of
  every built payload (`email` at the top or in one nested object), and skips the record when the
  address is listed, the record (customer, recipient, order) was created before the erasure and no
  newsletter consent (`newsletter_recipient`, `direct`/`optIn`, `COALESCE(confirmed_at, created_at)`)
  is newer. One extra query per listed address only. Carts are covered through the e-commerce
  customer payload, CRM through the deal/account payloads.
- **Anonymise**: `AnonymizeRemoteDataHandler` derives `erased-<hmac16(seed)>@anonymized.invalid`
  (seed: the deleted record id in the delete reactions, the address in forget me, so the contact and
  the e-commerce customer get the same placeholder), `PUT contacts/{id}` with empty names, phone and
  mapped custom fields, list status 2 for the lists in `remoteRefs.lists`, `DELETE notes/{noteId}`,
  `PUT ecomCustomers/{id}` with the placeholder and `acceptsMarketing` 0. A 422 on the contact deletes
  it instead (warning `anonymize_rejected`). 404 counts as done; retries through `OperationRetrier`.
- **Local cleanup**: one `LocalDataEraserInterface` per table owner (`Privacy\Data\*`), each also a
  `SubjectDataProviderInterface` (export): sync state (by record id), remote contacts (address,
  customer, recipient), event tags, carts (customer), form submissions (reduced to the consent proof:
  address, values, IP hash, tokens removed, `email_hash` replaced by the keyed hash, open submissions
  expire), webhook events (address in the payload, case-insensitive `LIKE`), log entries (record id), list preferences (address, customer).
  `Privacy\NoPersonalData` lists the tables without personal data and the erasure list;
  `PersonalDataCoverageTest` checks that every table of `PluginTables::ALL` is covered.
  `messenger_messages` is not cleaned (serialized; seconds until delivery).
- **Subject**: `SubjectResolver` collects every customer and newsletter recipient with the address
  (all sales channels) and the live orders of those customers or with that order address.
- **Export**: `{formatVersion, generatedAt, subject, consents, local, remote}`; `remote` reads per
  connection the contact (`contacts/{id}` or by e-mail), `fieldValues`, `contactLists` and tags; an
  API error sets `error` for that connection only. Audited (`code export`).
- **Retention**: `RetentionSettings` reads the six day values of the card *Privacy and retention*
  (invalid or 0 → default). `CartStore::housekeeping` and `WebhookEventStore::prune` take the days as
  arguments; skipped sync rows stay at 30 days.
- **Data minimisation**: connection column `personal_data` JSON `{names, phone, identifyVisitors}`
  (`Connection\Entity\PersonalDataOptions`, missing key = on). `AbstractContactBuilder` passes `null`
  for switched-off values, which `ContactPayload` leaves out (not blanked); the change is part of the
  payload hash, so contacts are sent once more. `TrackingController` answers `{email: null}` without
  `identifyVisitors`.
- **ACL**: additional permission `activecampaign_privacy.manage` (`mvx_active_campaign:privacy`,
  `Privacy\PrivacyPrivilege`) on the three privacy routes, together with `customer:read`.
- Migration 1798761600 (table `activecampaign_erasure`, column `personal_data`).

## Dates

All dates the plugin writes with plain SQL are UTC, like DAL dates: `SyncStateStore` converts every
`DateTimeImmutable` to UTC before formatting and `SyncStateRecord` reads stored values as UTC. SQL
`NOW()` is not used (MySQL may run in local time, e.g. Europe/Berlin in the dockware shops).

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
- **Uninstall with "keep user data"**: only the remote cleaners run (the webhooks are removed).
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

Remote cleaners also run on an uninstall with "keep user data" (`UninstallCleanerFactory::remote()`).
Current remote cleaner: `WebhookUninstallCleaner` (webhooks of every connection). DeepData
connections are not removed on uninstall (use `mvx-active-campaign:cleanup-remote --only=all`).

Current local cleaners: `ScheduledTaskCleaner` (`scheduled_task` rows in the plugin namespace),
`FormMailCleaner` (flows on the double opt-in events of forms and product alerts, their mail templates and types),
`FlowCleaner` (flows on the ActiveCampaign triggers, sequences of the ActiveCampaign actions),
`SystemConfigCleaner` (every key `MvxActiveCampaign.%`, also keys written by code),
`MessengerQueueCleaner` (rows of the plugin transports and the plugin's messages in the `failed`
transport in `messenger_messages`; other transport types cannot be purged) and `DropTablesCleaner`
(tables in `PluginTables::ALL`).

### Tables

Plugin tables use the prefix `activecampaign_`. Every table created by a migration must be listed
explicitly in `Lifecycle\Uninstall\PluginTables::ALL`, child tables first; there is no wildcard
drop. A unit test fails if a migration creates a table that is missing from the list, and
`PersonalDataCoverageTest` fails if a table has neither a `LocalDataEraserInterface` nor an entry in
`Privacy\NoPersonalData`.
