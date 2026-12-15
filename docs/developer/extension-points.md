# Extension points

Other plugins extend the integration through Symfony events and tagged interfaces. Interfaces marked
*auto-tagged* only need a service that implements them (autoconfiguration). Namespaces are relative
to `Mvx\ActiveCampaign\`. The behaviour of the modules is described in [reference.md](reference.md).

## Events

| Event | When | Typical use |
|---|---|---|
| `Sync\Payload\ActiveCampaignPayloadBuiltEvent` | For every record after its payload is built, before it is hashed and sent (queue worker and indexers) | Change the payload (`setPayload()`) or skip the record (`skip()`); the change is part of the payload hash |
| `Webhook\Event\ActiveCampaignWebhookReceivedEvent` | In the queue worker after a webhook delivery was applied, also for events without a state change (`deal_update`) | React to changes made in ActiveCampaign; `$data` holds personal data |
| `Crm\Event\ActiveCampaignDealUpdatedEvent` | Webhook `deal_update` (CRM module) | Connection, deal, the Shopware order of a deal the plugin created, stage, pipeline, status |
| `Contact\Preference\ListPreferencesUpdatedEvent` | After the list preferences of an address were stored (account page, Store API, signup) | Mirror newsletter topics elsewhere |
| `Contact\ChannelConsent\ChannelConsentChangedEvent` | After an SMS or WhatsApp consent was granted or withdrawn (any source), before the contact sync is queued | Send the consent to an SMS gateway or CRM |
| `Storefront\Account\PreferencesPageLoadedEvent` | The storefront page *Newsletter topics* is loaded | Add page extensions |
| `Form\Event\FormDoubleOptInEvent` (flow event) | A CMS form submit needs the visitor's confirmation | Flow Builder: change the default mail flow |
| `ProductAlert\Subscribe\ProductAlertDoubleOptInEvent` (flow event) | A product alert needs the person's confirmation (variables `url`, `productName`, `alertType`, `email`) | Flow Builder: change the default mail flow |
| `Flow\Trigger\Event\Contact*Event`, `DealUpdatedEvent` (flow events) | Webhook triggers *Contact subscribed / unsubscribed / tag added / tag removed*, *Deal updated* | Flow Builder triggers (see [reference.md](reference.md#flow-builder)) |

## Tagged interfaces

| Interface | Auto-tagged | Purpose |
|---|---|---|
| `Contact\Field\ContactFieldContributorInterface` | yes | Add custom field values to contact payloads (by descending tag priority; must be deterministic, batched) |
| `CustomObject\Type\CustomObjectTypeInterface` | yes | Define a custom object type (schema, version, source entity); decorate an existing type to add fields, see [reference.md](reference.md#custom-objects-wishlists-reviews) |
| `Webhook\Handler\WebhookEventHandlerInterface` | yes | Apply one kind of webhook event in Shopware (idempotent) |
| `Webhook\Handler\ModuleBoundWebhookEventHandlerInterface` | yes | A webhook event handler of another module than `webhooks` (processed when that module is on) |
| `Privacy\Erasure\AnonymizedFieldSourceInterface` | yes | Further ActiveCampaign fields blanked when a contact is anonymised |
| `Health\HealthCheckContributorInterface` | yes | Further checks of the health report (database only) |
| `Sync\Metadata\MetadataRefresherInterface` | yes | Refresh a cache of ActiveCampaign metadata hourly |
| `Connection\Removal\ConnectionRemoteCleanupInterface` | yes | Remove remote data a connection created, before it is deleted |
| `Privacy\Erasure\LocalDataEraserInterface` | yes | Erase a person from your own tables ("forget me") |
| `Privacy\Erasure\RemoteErasureStepInterface` | yes | Queue further remote erasure steps for a person |
| `Privacy\Export\SubjectDataProviderInterface` | yes | Add your tables to the data export |
| `Privacy\Retention\RetentionPrunerInterface` | yes | Daily cleanup of your own tables (task `sync_prune`) |
| `Lifecycle\Uninstall\UninstallCleanerInterface` | no, see [development.md](development.md#adding-uninstall-cleanup) | Uninstall cleanup |

## Decorators

- `Tracking\Consent\TrackingConsentInterface`: the visitor's tracking consent. Consent management
  tools decorate this service so that the plugin keeps one decision (answer for the current main
  request only; deny without a request). Frontend CMPs can use the browser event instead, see
  [reference.md](reference.md#site-and-event-tracking).
- The custom object types (`CustomObject\Type\*Type`) are meant to be decorated to add fields.
- The Store API routes (`StoreApi\Route\Abstract*Route`, e.g. `AbstractProductAlertRoute` for product
  alerts, `AbstractChannelConsentRoute` for SMS/WhatsApp consents) follow Shopware's route pattern: decorate them to change the behaviour.
- Projects that decorate the core register or order route and build their own request must pass the
  `mvxActiveCampaign` body field on (`Contact\Preference\SignupConsentRecorder` and
  `Contact\ChannelConsent\ChannelConsentRecorder` read it from the main request).

## Rules for extensions

- Never call ActiveCampaign during a storefront or administration request: queue a message
  (`Sync\Queue\ActiveCampaignMessageInterface` for the live lane, `BulkLaneMessageInterface` for bulk
  work) and use the client of `Api\ActiveCampaignClientFactory` in the handler. The API client handles the account rate limit for all
  workers.
- New plugin tables need an eraser or an entry in `Privacy\NoPersonalData`, and an entry in
  `Lifecycle\Uninstall\PluginTables::ALL` (unit tests fail otherwise).
