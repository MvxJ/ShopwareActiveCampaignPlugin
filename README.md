# ActiveCampaign integration for Shopware 6

Shopware 6 plugin that connects a shop directly with ActiveCampaign: contacts and lists,
custom fields, tags, e-commerce DeepData, product catalog, site and event tracking,
webhooks, CMS forms, Flow Builder and Rule Builder integration.

Status: in development. See [docs/architecture.md](docs/architecture.md) for the structure.

## Requirements

- Shopware 6.6 or 6.7 (self-hosted or PaaS)
- PHP 8.2 or newer
- For development: Composer 2, Node.js 22+, Docker, [shopware-cli](https://developer.shopware.com/docs/products/tools/cli/)

## Installation

Copy or clone the plugin to `custom/plugins/MvxActiveCampaign` of the shop, then:

```bash
bin/console plugin:refresh
bin/console plugin:install --activate MvxActiveCampaign
bin/console cache:clear
```

Configuration: *Extensions > My extensions > ActiveCampaign Integration > Configure*.
The module is under *Marketing > ActiveCampaign* (also linked from *Settings > Extensions*), see
[Administration](#administration); on the command line see [Command line](#command-line):

```bash
bin/console mvx-active-campaign:status [--sales-channel=<id>] [--connection=<id>] [--format=json]
```

## Module flags

Each module can be switched on and off in the plugin configuration (globally or per sales channel).
A disabled module does nothing.

| Module            | Config key                                  | Default |
|-------------------|---------------------------------------------|---------|
| Contacts and lists| `MvxActiveCampaign.config.contacts`         | on      |
| DeepData          | `MvxActiveCampaign.config.deepData`         | off     |
| Product catalog   | `MvxActiveCampaign.config.productCatalog`   | off     |
| Abandoned carts   | `MvxActiveCampaign.config.abandonedCart`    | off     |
| CRM deals         | `MvxActiveCampaign.config.crm`              | off     |
| Custom objects    | `MvxActiveCampaign.config.customObjects`    | off     |
| Webhooks          | `MvxActiveCampaign.config.webhooks`         | off     |
| CMS forms         | `MvxActiveCampaign.config.cmsForms`         | off     |
| Flow Builder      | `MvxActiveCampaign.config.flowBuilder`      | off     |
| Rule Builder      | `MvxActiveCampaign.config.ruleBuilder`      | off     |
| Site tracking     | `MvxActiveCampaign.config.siteTracking`     | off     |
| Event tracking    | `MvxActiveCampaign.config.eventTracking`    | off     |

Diagnostics: `debugLogging`, `logPayloads` (payloads may contain personal data) and
`healthAlertMinutes` (default 30, 0 = off; see [Logging and monitoring](#logging-and-monitoring)).

## Connections

An ActiveCampaign *connection* is one account (API URL and API key) assigned to one or more sales
channels: *Marketing > ActiveCampaign > Connections*. Several connections, also
to different accounts, can exist side by side.

- **One account per sales channel**: a sales channel belongs to at most one connection. A channel
  without an (active) connection sends nothing; there is no default or fallback account.
- **Saving credentials** (new connection, new API key or changed API URL) runs the connection test
  first; an invalid key or an unreachable account blocks the save with an error message. Other
  fields (name, active, sales channels, defaults, module switches) are saved without calling
  ActiveCampaign. Leave the key field empty to keep the stored key.
- **Module switches**: a module runs for a sales channel only when it is enabled in the plugin
  configuration (globally or for the channel), switched on in the connection and offered by the
  account plan (DeepData, custom objects).
- **Event switches**: every business event (see below) can be switched off per connection in the
  *Events* card; all are on by default.
- **DeepData**: with the DeepData module switched on, saving creates the e-commerce connection in
  ActiveCampaign (external id = connection id, name and link = domain of the first sales channel).
  A failure is shown as a warning and retried on the next save.
- **Deleting** in the administration removes the DeepData connection (and with it its e-commerce
  customers and orders) and the connection's webhooks in ActiveCampaign first; if that fails, the
  connection is kept unless "delete in the shop only" is chosen. Deleting through the plain Admin API removes it locally only.

### Encryption of API keys

API keys and event keys are encrypted (XChaCha20-Poly1305, libsodium) in columns that the Admin API
does not map at all; responses only contain the last four characters. The key is taken from the
environment variable `MVX_ACTIVE_CAMPAIGN_SECRET_KEY` (32 random bytes, base64) or, when it is not
set, derived from `APP_SECRET`:

```bash
MVX_ACTIVE_CAMPAIGN_SECRET_KEY=$(openssl rand -base64 32)   # add to .env.local
```

**Set the variable in production.** When the encryption key changes (`APP_SECRET` rotated, database
restored into another environment), stored keys can no longer be read: the connection shows the
status "API key unreadable", stops syncing, and the API key has to be entered again. Keep the
variable identical across all servers and when restoring backups.

## Sync state and mappings

The plugin remembers which ActiveCampaign object belongs to which Shopware record and what was sent
last, so unchanged records are never sent again.

- **Sync state** (`activecampaign_sync_state`): one row per Shopware record (customer, newsletter
  recipient, order, product), connection and kind of remote object (`contact`, `ecom_customer`,
  `ecom_order`, `product`, `account`, `deal`); the database enforces this uniqueness. The row holds the
  remote id, auxiliary remote ids (`remoteRefs`, e.g. list memberships), the status, the number of
  attempts and the last (masked) error. Rows are removed by foreign keys together with the record or
  the connection. Orders and products always reference their live version; drafts created while an
  order is edited in the administration never get sync state.
- **Status**: `pending` (change queued) → `synced`, or `failed` (retried while `nextAttemptAt` is
  set, given up when it is empty). `skipped` means deliberately not sent (no consent, module off). A
  changed payload makes the row `pending` again.
- **Change detection**: payload builders compute `PayloadHasher::hash()` (sha256 of canonical JSON:
  object keys sorted, list order kept, money as integer cents). `SyncStateStore::markPending()`
  returns `Unchanged` when the hash equals the last payload sent, `AlreadyQueued` when the same hash
  is already queued, `Coalesced` when another change is queued and its message has not run yet
  (younger than 15 minutes; the message reads the latest data), and `Enqueue` otherwise; only then a
  message is dispatched. Handlers call
  `markSynced()` with the hash they sent, or `markFailed()`. `resetForConnection()` forces a full
  resend (e.g. after a mapping change).
- **Before deleting**: the foreign keys remove sync state together with the record, so code that
  needs the remote ids (to delete remote objects) must read them with `findForEntities()` before the
  delete, i.e. in an `EntityDeleteEvent` listener.
- **Admin API**: customers, newsletter recipients, orders and products have the association
  `activeCampaignSyncStates`, e.g. `POST /api/search/customer` with
  `{"associations": {"activeCampaignSyncStates": {}}}`. Sync state is read only in the Admin API.
- **Mappings** (per connection, removed with it):
  - `activecampaign_field_mapping`: Shopware source (`field`, `custom_field`, `aggregate`, `context`,
    `constant` with a source path) → ActiveCampaign target (`contact`, `account`, `deal`,
    `ecom_customer`, `ecom_order` and a field key such as `firstName` or `field:<id>`), an ordered list
    of transformations and a direction (`out`, `in`, `both`). One target field has one source.
  - `activecampaign_list_mapping`: audience (`newsletter`, `customer`, `any`), sales channel, language
    and customer group (empty = any) → list. Mappings are additive: a contact goes on every list whose
    mapping matches; when none matches, the connection's default list is used.
  - `activecampaign_tag_rule`: Rule Builder rule → tag, action `add` or `remove`.

## Queue and workers

Nothing talks to ActiveCampaign during a storefront or administration request: changes are queued
and sent by a Messenger worker.

- **Transports**: `activecampaign` (live changes) and `activecampaign_bulk` (reindex, historical and
  bulk imports), so a long bulk run never delays the core `async` queue or live changes. Both are
  persistent by default (doctrine, table `messenger_messages`); a stopped or restarted worker loses
  nothing. Other transports through environment variables, e.g. Redis:

  ```bash
  MVX_ACTIVE_CAMPAIGN_MESSENGER_DSN=redis://localhost:6379/activecampaign
  MVX_ACTIVE_CAMPAIGN_MESSENGER_BULK_DSN=redis://localhost:6379/activecampaign_bulk
  ```

- **Workers**: consume the plugin transports in addition to the core ones, live before bulk (the
  order of the receivers is their priority):

  ```bash
  bin/console messenger:consume async low_priority activecampaign activecampaign_bulk --time-limit=3600 --memory-limit=512M
  ```

  or as a separate supervisor program `bin/console messenger:consume activecampaign
  activecampaign_bulk --time-limit=3600 --memory-limit=512M`. Several workers may run in parallel; on
  more than one host they need a shared cache and lock store (see *Rate limit* below). Without a CLI
  worker the administration worker also processes both transports (development and small shops
  only). Scheduled tasks need `bin/console scheduled-task:run` (or the admin worker).
- **Batches and debounce**: messages carry up to 50 record ids, never payloads; the handler always
  builds the payload from the current data. Live messages wait 5 seconds, so that a burst of changes
  is sent once (`mvx_active_campaign.sync.debounce_seconds`). An unchanged payload is never sent.
- **Errors**: a 429 requeues the remaining records after `Retry-After` (attempts unchanged). Temporary
  errors (5xx, network, unreadable credentials) mark the record `failed` with a retry time after
  1 min, 5 min, 30 min, 2 h and 12 h (+-10 %, `mvx_active_campaign.sync.retry_delays_seconds`); the
  sixth failure gives up. 401/403 and 402 stop the whole batch. Validation errors (4xx) give up at
  once, since the same payload would fail again. A new change of the record starts again.
- **Scheduled tasks**: `mvx_active_campaign.sync_retry` (every 5 minutes: requeues due failed records
  and pending changes whose message was lost for an hour), `mvx_active_campaign.sync_prune` (daily:
  removes skipped rows older than 30 days), `mvx_active_campaign.metadata_refresh` (hourly) and
  `mvx_active_campaign.health_check` (every 5 minutes: outage alerts, see
  [Logging and monitoring](#logging-and-monitoring)).
- **Logging**: channel `activecampaign`, one line per message with ids and counts, a warning per
  failed record and an error when a record is given up; payloads are never logged here.
- **Extending payloads**: listen to `Mvx\ActiveCampaign\Sync\Payload\ActiveCampaignPayloadBuiltEvent`
  to change a payload (`setPayload()`) or skip the record (`skip()`); the change is part of the
  payload hash, so it is sent when it changes.
- **Uninstall**: a full uninstall deletes the messages of both transports and the plugin's messages
  in the `failed` transport from `messenger_messages`. Messages on Redis or AMQP are not reachable;
  workers drop them after the uninstall.

## Record synchronisation (indexers)

Shopware entity indexers detect changes of contacts, orders and products and queue them; they never
call ActiveCampaign. Every write through the DAL counts: administration, Admin and Store API, Sync
API, imports and state transitions (order, payment and delivery states are part of the order).

| Indexer                  | Records                                                | Watched changes |
|--------------------------|--------------------------------------------------------|-----------------|
| `activecampaign.contact` | customers, newsletter recipients without customer account | customer, address, tags, newsletter recipient, customer group (all its customers), orders (order statistics) |
| `activecampaign.order`   | orders (live version)                                  | order, line items, transactions, deliveries, addresses, order customer |
| `activecampaign.product` | products visible in a connected sales channel (and products sent before, to hide them) | product, translations, prices, media, categories, visibilities (also removed ones), SEO URLs, stock changes of orders; a parent change includes its variants |
| `activecampaign.custom-object` | wishlist items and product reviews of registered customers | wishlist item, product review (product renames and price changes are refreshed by a full reindex only) |

- **Only real changes are sent**: the indexer builds the payload of the changed records, compares its
  hash with the sync state and queues only changed ones. Saving a record without changes, changing a
  field that is not mapped, logging in or changing the password queues nothing.
- **Drafts**: changes of an order (or product) in a draft version, e.g. while an order is edited in
  the administration, are ignored until the version is merged.
- **Sales channels**: a customer goes to the connection of the sales channel it registered in; a
  product to the connection of every sales channel it is visible in. Records of channels without an
  active connection or with the module switched off get no sync state and no message.
- **Imports**: writes of more than 50 records, Store API writes (checkout, registration) and writes
  with the header `indexing-behavior: use-queue-indexing` are indexed by the worker (core `async`
  transport); more than 500
  records in one write go to the bulk lane (`mvx_active_campaign.indexer.bulk_threshold`).
  The header `indexing-skip` of the Sync API also accepts our indexer and option names. Writes with
  `indexing-behavior: disable-indexing` are not seen at all: run a reindex afterwards.
- **Full (historical) synchronisation**: queues all records of the connected sales channels, including
  orders placed before the installation, on the bulk lane. Records already sent unchanged are skipped,
  so a repeated run is cheap.

  ```bash
  bin/console dal:refresh:index --only=activecampaign.contact,activecampaign.order,activecampaign.product
  bin/console dal:refresh:index --only=activecampaign.product --use-queue       # products only, on the queue
  bin/console dal:refresh:index --skip=activecampaign.contact                  # everything except contacts
  bin/console dal:refresh:index --only=activecampaign.contact --skip=activecampaign.contact.ecom-customer
  ```

  `--only` takes a comma-separated list of indexer names (no wildcards). Options of the contact
  indexer: `activecampaign.contact.contact`, `activecampaign.contact.ecom-customer` and
  `activecampaign.contact.order-aggregates` (re-hash customers when their orders change). In the
  administration: *Marketing > ActiveCampaign > Maintenance > Full synchronisation* (needs the
  connection editor permission), or `POST /api/_action/mvx-active-campaign/reindex` with
  `{"types": ["contact", "order", "product"]}` (no types: all). Both run on the message queue.
- **Not automatic**: changing a mapping or a module switch does not resend existing records; start a
  full synchronisation afterwards. Renaming a category or a media file does not re-send its products:
  run the product reindex.
- **Customer statistics** for payloads (`aggregate.*` sources: `orderCount`, `lifetimeValue`,
  `averageOrderValue`, `lastOrderDate`, `favouriteCategoryId`, `favouriteCategoryName`) count the
  orders of the connection's sales channels in the default currency, without cancelled orders.

## Business events (subscribers)

Event subscribers react to things that *happen* in the shop, as opposed to the indexers, which follow
the *state* of records. They only queue messages and never call ActiveCampaign, and an error in them
is logged (channel `activecampaign`) without breaking registration, checkout or the administration.

| Event (switch)                 | Shopware event                                                    | Reaction in this release |
|--------------------------------|-------------------------------------------------------------------|--------------------------|
| `customer_registered`          | `CustomerRegisterEvent`, `GuestCustomerRegisterEvent` in the storefront or Store API (also after the double opt-in confirmation; customers created in the administration or imported are synced by the indexer only) | contact and e-commerce customer |
| `customer_group_decided`       | `CustomerGroupRegistrationAccepted` / `...Declined`               | contact and e-commerce customer |
| `newsletter_registered`        | `NewsletterRegisterEvent`                                         | contact of the recipient (or of its customer account) |
| `newsletter_confirmed`         | `NewsletterConfirmEvent`                                          | same |
| `newsletter_unsubscribed`      | `NewsletterUnsubscribeEvent`                                      | same |
| `order_placed`                 | `CheckoutOrderPlacedEvent`                                        | e-commerce order and its customer |
| `order_state_changed`          | state transition of the order (`open`, `in_progress`, `completed`, `cancelled`) | e-commerce order |
| `order_payment_state_changed`  | state transition of a transaction (`paid`, `refunded`, ...)        | e-commerce order |
| `order_delivery_state_changed` | state transition of a delivery (`shipped`, `returned`, ...)        | e-commerce order |

- **Switches**: *Events* card of the connection. Switching an event off stops its reactions only:
  the records themselves keep syncing through the indexers while their module is on (a shipped order
  still updates its e-commerce order).
- **Why both**: Shopware indexes Store API writes (checkout, registration, newsletter) and imports
  later on the core queue. The subscriber queues the affected records right away on the live lane,
  so an order marked as shipped reaches ActiveCampaign within the debounce time (5 seconds) plus the
  worker's delay. Whichever of both comes second finds the change already queued: one message, one
  API call.
- Events in a draft version (order edited in the administration), of sales channels without an
  active connection or with the target module off send nothing.
- **Deletes**: before a customer, newsletter recipient, order or product is deleted, the plugin reads
  its ActiveCampaign ids (the sync state is removed together with the record) and passes them on
  after a successful delete. What happens to the contact is a contact option (see *Contacts and
  lists*); it is not an event switch.
- Behavioural storefront events (product viewed, cart, search, ...) belong to event tracking, are
  off by default and require the visitor's tracking consent (see *Site and event tracking*).

## Contacts and lists

Module `contacts` (on by default). Customers and newsletter recipients become ActiveCampaign
contacts; the e-mail address (lowercased) is the key, the contact id is kept in the sync state.

- **One contact per address**: a newsletter recipient with a customer account (same address, same
  sales channel, not a guest) is the customer's contact; the recipient itself is never sent.
  Customers go to the connection of the sales channel they registered in.
- **Fields**: e-mail, first and last name, phone of the default billing address. Custom field values
  come from `Contact\Field\ContactFieldContributorInterface` services, see *Field mapping*.
- **Consent** comes from Shopware's `newsletter_recipient.status`: `direct` and `optIn` are consent,
  `optOut` is withdrawn, `notSet` (double opt-in mail sent, not confirmed) and no subscription are
  no consent. A newsletter recipient without consent is not sent at all.
- **Lists** (list mappings of the connection, additive): newsletter mappings for recipients and
  customers with consent, customer mappings for registered customers. Every mapping needs newsletter
  consent unless a customer mapping is explicitly saved with `requiresConsent = false` (the merchant is
  legally responsible for that choice). Without a matching newsletter mapping the connection's default
  list is used. Consent lists are active with consent and unsubscribed (status 2) when it is withdrawn,
  including every list the contact was subscribed to before; without consent they are not sent. A
  contact that no longer matches a mapping keeps its membership.
- **Double opt-in**: Shopware sends the confirmation e-mail (connection mode `shopware`, default) or
  nobody does (`none`; the connection page warns when Shopware's double opt-in is still on). The
  plugin never sends an opt-in request, so there is never a second confirmation mail. Double opt-in
  sent by ActiveCampaign (`activecampaign`) is reserved for a later release and cannot be selected.
- **E-mail change**: the known contact is updated (`PUT contacts/{id}`) instead of creating a second
  one. When another contact already owns the new address, ours is merged into it
  (`POST contact/merge`, logged; not reversible).
- **Guests**: option *Synchronise guest customers* (off by default). Guests become contacts without any
  list and without a note; their newsletter subscription, if any, is synced as its own record.
- **Note**: option *Add a note with the customer link* (on): one note per customer contact with the
  link to the customer in the administration (`APP_URL`).
- **Deletes**: option *When a customer or recipient is deleted*: `delete` (default) deletes the contact
  in ActiveCampaign (`DeleteContactMessage`, a 404 counts as done), `keep` leaves it. The contact is kept
  and the remaining record synced again when another record still belongs to it (another guest account
  with the address, or the newsletter subscription of a deleted customer). Anonymising follows with the
  privacy module.
- **Historical import**: a full synchronisation (*Full synchronisation* card or
  `bin/console dal:refresh:index --only=activecampaign.contact`) sends contacts through
  `import/bulk_import` (250 per request, automations excluded: parameter
  `mvx_active_campaign.contacts.bulk_exclude_automations`). Imported contacts get their list statuses
  and note with their next live change. The *Contact import* card of the connection shows the rows per
  status and the failed rows (with *Retry failed contacts*), also through
  `GET /api/_action/mvx-active-campaign/sync-report/{connectionId}?remoteType=contact` and
  `POST .../sync-report/{connectionId}/retry`.
- Not verified on a live account (`@todo sandbox`): the error of `PUT contacts/{id}` with a taken
  address, the merge errors and the answer of `import/info`.

## Customer preferences and headless

Customers choose the ActiveCampaign lists ("newsletter topics") they want on top of the one
newsletter consent; headless shops get the same through the Store API.

- **Setup** (connection > *Contacts and lists* > *Edit list mapping*): *Customer can manage* lists
  appear in the preferences, *Offer at signup* lists (manageable only) at registration and checkout;
  *Position* sorts them and *Labels* sets a label and description per language (fallback: system
  default language, then the list name). Lists that are not manageable (including the default list)
  are never shown.
- **Rules**: the newsletter recipient stays the consent record and the only double opt-in. A list
  preference is stored per connection, sales channel and address (`activecampaign_list_preference`,
  with source, label shown and IP hash). *Unsubscribed* always wins for that list. *Subscribed* is
  active on a list without consent requirement or with consent; without consent Shopware's newsletter
  subscribe runs (double opt-in mail per *Settings > Newsletter*, or a direct subscription) and the
  list shows *Waiting for confirmation*. *Unsubscribe from all* opts the recipient out. Lists without a
  preference behave as before. Changes are synced through the queue (live lane).
- **Account page** *Newsletter topics* (`/account/mvx-active-campaign/preferences`, entry in the
  account sidebar and header menu when a manageable list exists): reads local data only; webhooks and
  the login refresh keep it current, a list whose change has not reached ActiveCampaign yet shows
  *Being updated*.
- **Signup**: the consent checkbox (with a choice when several lists are offered; none chosen = all
  offered lists) is shown in the registration form and on the checkout confirm page, without lists a
  logged-in customer already receives. Only the chosen lists are stored; unticked lists get no
  preference. Guests are offered newsletter lists only (their newsletter recipient carries the lists).
- **Webhooks**: an unsubscribe or subscribe in ActiveCampaign on a manageable list records the list
  preference (source `activecampaign`) and leaves the newsletter consent unchanged.

Store API (every storefront function, documented in `src/Resources/Schema/StoreApi/openapi.json`,
merged into `/store-api/_info/openapi3.json`):

| Storefront function | Store API |
|---------------------|-----------|
| Preferences page | `GET`/`PATCH /store-api/mvx-active-campaign/preferences` (logged-in customer, no guests; 20 changes per 10 minutes) |
| Consent checkbox at registration / checkout | body field `mvxActiveCampaign: {consent, lists}` of `/store-api/account/register` and `/store-api/checkout/order` |
| CMS form submit / confirm | `POST /store-api/mvx-active-campaign/form/{slotId}`, `POST /store-api/mvx-active-campaign/form/confirm` |
| Tracking consent | `GET`/`POST /store-api/mvx-active-campaign/tracking-consent` |
| Custom tracking events | `POST /store-api/mvx-active-campaign/track-event` `{name, data?}` (allowlist, consent, 30 per minute) |
| Site tracking identification | `GET /store-api/mvx-active-campaign/tracking/identity` → `{siteTracking, trackingAccountId, email}` for prism's `setEmail` |

```bash
# log in, then read and change the preferences with the context token
curl -s -X POST "$SHOP/store-api/account/login" -H "sw-access-key: $KEY" -H 'Content-Type: application/json' \
  -d '{"email":"anna@example.com","password":"secret"}' -D - | grep -i sw-context-token
curl -s "$SHOP/store-api/mvx-active-campaign/preferences" -H "sw-access-key: $KEY" -H "sw-context-token: $TOKEN"
# {"lists":[{"listId":"11","label":"Offers","description":null,"status":"subscribed","syncing":false}],"newsletter":{"status":"optIn"},"doubleOptIn":false}
curl -s -X PATCH "$SHOP/store-api/mvx-active-campaign/preferences" -H "sw-access-key: $KEY" -H "sw-context-token: $TOKEN" \
  -H 'Content-Type: application/json' -d '{"lists":[{"listId":"11","subscribed":false}]}'
# 400 for a list the customer cannot manage, 403 without a logged-in customer, 404 without manageable lists
```

The signup field is read from the main request (`Contact\Preference\SignupConsentRecorder`), so a
project that decorates the core register or order route and builds its own request must pass it on.
Not verified on a live account (`@todo sandbox`): that a list status 2 sent for a list the contact
was never on is shown as "unsubscribed" in ActiveCampaign.

## Field mapping

Connection page → *Field mapping* (`#/mvx/active/campaign/connection/detail/<id>/fields`). Each
mapping writes one Shopware value into one ActiveCampaign custom contact field (`field:<id>`); the
standard fields (e-mail, names, phone) stay with the contact sync. Only the contact target is
available; with the CRM module mappings can also write custom fields of accounts and deals (see *CRM*).

- **Sources** (`GET /api/_action/mvx-active-campaign/field-mapping/{connectionId}/sources`):
  `customer.*` (customer number, salutation key, title, company, birthday, account type, VAT ids,
  created / first login, active, guest, tags, group name and id), `billingAddress.*` and
  `shippingAddress.*` of the default addresses (street, zip code, city, country ISO and name, state,
  company, department, phone, additional lines), custom fields of customers and addresses
  (`customer.customFields.<name>`, `billingAddress.customFields.<name>`), order statistics
  (`aggregate.orderCount`, `lifetimeValue`, `averageOrderValue`, `lastOrderDate`,
  `favouriteCategoryName`), `context.*` (sales channel id and name, language locale and name,
  currency, storefront, cart and account URL) and constants. Newsletter recipients without an account
  have e-mail, names, salutation, title, zip code, city, street and `context.*`. Translated values use
  the record's language (then the sales channel's, then the system language).
- **Transformations** (in order): `dateFormat {format}` (UTC), `lowercase`, `uppercase`, `trim`,
  `truncate {length}`, `valueMap {map, default?}`, `boolean {true, false}`, `fallback {value}`,
  `join {separator}`. Then the value is written in the format of the field type: text 255 characters
  (text area 65,535), number and currency as decimal (money `12.34`, integer math), date `Y-m-d`,
  date and time ATOM in UTC, dropdown and radio the option value, multi select and checkbox
  `||a||b||`. A Shopware bool fills a checkbox field with the single option `Yes`; unchecked clears it.
- **Empty values are not sent** (they never clear data in ActiveCampaign); `fallback` with `""` is the
  explicit way to clear a field.
- **Creating fields**: *Create ActiveCampaign field* proposes title, type and options from the chosen
  source and saves the mapping in the same step (`POST .../field-mapping/{connectionId}/fields`
  `{title, type, perstag?, options?, listIds?}`; no lists = all lists). A field with the same
  personalization tag is reused, so repeating a create never makes a duplicate. *Add missing options*
  (`POST .../fields/{fieldId}/options/sync {sourcePath}`) adds the options of a Shopware select that the
  ActiveCampaign field lacks; options are never removed or renamed.
- **Field cache** (`activecampaign_remote_field`): fields with options and list relations, refreshed
  hourly by the metadata task, with *Refresh ActiveCampaign fields* and after a create. The type of a
  mapped field is stored on the mapping (`targetFieldType`), so a refresh never changes payloads.
- **Preview** (`POST .../field-mapping/{connectionId}/preview {customerId | newsletterRecipientId}`):
  the request body of `contact/sync` built exactly like the sync (saved mappings), list statuses,
  whether it would be sent (hash differs from the last sent one) and warnings (field or option not in
  the cache).
- **Default mappings** (created for every new connection in the queue and with *Create default
  mappings*): sales channel, language, customer group, customer number, birthday, order count,
  lifetime and average order value (number), last order date, storefront and cart URL, in fields with
  the tags `SW_*` (reused when they exist). Targets that are already mapped are skipped.
- **Resync prompt**: every mapping change stores `fieldMappingChangedAt` on the connection; the
  mapping page and the connection page then offer *Synchronise contacts*
  (`POST .../field-mapping/{connectionId}/resync`, a full contact reindex on the bulk lane in which
  only contacts whose payload changed are sent) or *Later* (`{dismiss: true}`). Without a resync each
  contact gets the new values with its next change.
- Not verified on a live account (`@todo sandbox`): the sideloaded `fieldOptions` / `fieldRels` of
  `GET /fields`, and the value formats of multi select, date and time and currency fields in
  `contact/sync` and `bulk_import`.

## Tags

Connection page → *Tags* (`#/mvx/active/campaign/connection/detail/<id>/tags`). Tags travel with the
contact sync (module contacts): the desired tags are part of the contact payload, so a change of
the rule result changes the hash and a contact without changes costs no request.

- **Tag rules** (`activecampaign_tag_rule`): Rule Builder rule + action (add or remove) + tag name.
  The rule is chosen with the core rule select (create a rule in place); the rule's *Assignments*
  tab lists its tag rules, and deleting a rule deletes them.
- **Evaluation**: per customer, outside of a cart, on a clone of an anonymous sales channel context
  of the customer's sales channel and language with the customer, its group and its default
  addresses (one customer search per batch of 200, contexts created once per process). Customer
  conditions (group, addresses, country, tags, order count, days since last order, age, e-mail,
  guest, ...), sales channel, language and date conditions work; cart, line item, promotion and
  order conditions never match and are flagged on the tags page (`POST
  /api/_action/mvx-active-campaign/tags/{connectionId}/rule-check {ruleIds}`). Measured: ~0.2 ms per
  customer and ~3 queries per 200 customers with three tag rules.
- **Result**: per tag name, a matching remove rule wins; otherwise default tags, event tags and
  matching add rules add the tag. An **unknown result** (invalid rule, a condition that throws, no
  context for the channel) keeps the tag as it is: never added, never removed.
- **Prefix** (`tagPrefix`, default `shopware:`, may be empty): put in front of tag rule and event tag
  names; the connection's default tags are sent as they are.
- **Manual tags are never removed**: the sync state of a contact records the tags the plugin applied
  (`remoteRefs.tags`, with `own`). A tag that was already on the contact (checked with
  `GET contacts/{id}/contactTags` before every tag change) is recorded as not owned and only
  forgotten when it is no longer wanted. Only owned tags are removed (`DELETE contactTags/{id}`),
  regardless of the prefix.
- **Event tags**: `registered` (customer registration), `first-order` (order placed and it is the
  customer's only non-cancelled order in the connection's sales channels), `newsletter` (newsletter
  confirmation, or registration without double opt-in). Each can be switched off and renamed
  (`eventTags`); earned tags stay (also when switched off). There is no backfill for events before
  the installation; use a rule instead (e.g. order count ≥ 1). Newsletter recipients without an
  account get default and event tags only.
- **ActiveCampaign tags**: list with search and creation (`GET|POST
  /api/_action/mvx-active-campaign/tags/{connectionId}`). Tag ids are cached per connection
  (`activecampaign_remote_tag`); a new tag is created under a lock per connection and name, so
  parallel workers never create a duplicate.
- **Re-check**: a change of tag rules, of a rule or condition used by a tag rule, of the prefix,
  default tags or event tag options stores `tagRulesChangedAt`; the tags page and the connection page
  then offer *Re-check tags* (`POST .../tags/{connectionId}/recheck`, a contact reindex in which only
  contacts whose tags or data changed are sent) or *Later* (`{dismiss: true}`). The scheduled task
  `mvx_active_campaign.tag_recheck` re-checks daily, only when an active tag rule uses a time-based
  condition (days since, age, birthday, date or time range, day of week).
- **Bulk import** adds tags (`bulk_import` `tags`). It cannot remove tags, so contacts with applied
  tags are written one by one on the bulk lane. After a bulk import the plugin cannot know whether a
  tag was already on the contact: tags with the (non-empty) prefix count as its own, others are never
  removed.
- Not in this release: "purchased product / category" conditions, tags of DeepData customers,
  importing ActiveCampaign tags into Shopware.
- Not verified on a live account (`@todo sandbox`): whether `POST /tags` accepts a duplicate name,
  `POST contactTags` for an existing pair, and whether `bulk_import` creates unknown tags by name.

## E-commerce (DeepData)

Module `deepData` (customers and orders) and `abandonedCart` (carts); both need an ActiveCampaign plan
with e-commerce. The connection page shows a warning when the plan has no DeepData or when the
DeepData connection is missing (assign a sales channel with a domain and save). Options are in the
*E-commerce (DeepData)* card of the connection.

- **Customers**: every Shopware customer (also the guest customer of a guest checkout) becomes an
  e-commerce customer of the connection's DeepData connection; external id = customer id,
  `acceptsMarketing` = newsletter consent of the address in the customer's sales channel. Two guest
  records with one address share one e-commerce customer.
- **Orders** (external id = order id): amounts in the order's currency times 100 (`totalPrice` gross
  incl. shipping, `taxAmount`, `shippingAmount`, `discountAmount` and `orderDiscounts` of the
  promotions), `orderNumber`, `orderUrl` (the guest-safe order link of the storefront domain of the
  order's language and currency), `shippingMethod` and the top-level product lines (external id =
  product id of the variant, name, SKU, unit price, quantity, category, image and product URL).
  The update date is the last state change of the order, its payments and deliveries.
- **States**: ActiveCampaign has no order status. Paid, shipped and completed orders keep their
  amounts; a cancelled order or a refunded, cancelled or failed payment sends amounts 0 with the
  products kept (option *Cancelled and refunded orders* = keep, default) or deletes the order
  (delete); a partially refunded payment subtracts the completed refunds.
- **Historical import**: *Import historical orders* (or `dal:refresh:index --only=activecampaign.order`)
  sends all orders of the connected sales channels on the bulk lane. Orders placed before the start
  of the live sync (`deepDataSince`, set when the DeepData connection is created) are sent with
  `source` 0, so they start no automations and are not shown on the dashboard; orders older than the
  import window (default 24 months before that date, 0 = all) are skipped.
- **Abandoned carts**: the cart of a customer with an e-mail address (logged in, or a guest after
  the checkout registration) is stored on every change (database or Redis cart storage), without
  calling ActiveCampaign. The scheduled task `mvx_active_campaign.abandoned_cart_scan` (every 5
  minutes) sends carts that did not change for the delay (default 60 minutes, 15 to 1440) and are
  younger than the maximum age (default 7 days) as e-commerce orders with `externalcheckoutid` and a
  past `abandonedDate` (source 1), which starts the "Abandons cart" automation trigger. By default
  only carts of customers with marketing consent are sent; *All customers with an e-mail address*
  is the merchant's legal responsibility. A later change sends the cart again; an emptied cart is
  deleted in ActiveCampaign.
- **Conversion**: the order placed from a sent cart converts that cart (same ActiveCampaign object,
  state recovered). A new cart of the same visitor gets a new checkout id, so it never overwrites an
  earlier order.
- **Recovery link** (the cart's `orderUrl`, used by the cart blocks of ActiveCampaign e-mails):
  `/mvx-active-campaign/cart/recover/{cartId}/{signature}` on the cart's storefront domain, signed with
  a key derived from `APP_SECRET` and valid for 30 days (option). It adds the products to the
  visitor's current cart in the cart's language and currency and opens the cart page; it never logs
  anybody in. An invalid or expired link is a 404.
- **Deletes**: deleted orders and customers are deleted in ActiveCampaign (an e-commerce customer
  shared by another Shopware customer is kept).
- Not in this release: browse abandonment, bundle and container children, restoring addresses.
- Not verified on a live account (`@todo sandbox`): the "Abandons cart" automation, the recovered
  state after the conversion, `orderUrl` as the link of the cart blocks, the 422 of a taken
  e-commerce customer address, the unit of zero-decimal currencies (JPY), whether deleting an
  e-commerce customer deletes its orders and carts.

## Product catalog

Module `productCatalog` (needs an ActiveCampaign plan with e-commerce and the connection's DeepData
connection). Products go to ActiveCampaign's Ecommerce product catalog (GraphQL
`bulkUpsertProducts`), which feeds the product blocks and recommendations of e-mails. Options are in
the *Product catalog* card of the connection.

- **What is sent**: one ActiveCampaign product per buyable product: simple products and variants
  (`storePrimaryId` = product id, the same id as the products of e-commerce orders; parents with
  variants are not sent, the variants carry the parent as base product). Name (variants with their
  option names), description (plain text, at most 2,000 characters), SKU, EAN, brand, categories of
  the sales channel's navigation (main category first, at most 20), tags, cover image (a thumbnail
  at least 600 px wide when there is one) and up to 10 images of the base product, canonical SEO URL
  (else `/detail/{id}`), price, currency, sale flag (a list price above the price) and stock status
  (in stock; backorder when it may be sold without stock; out of stock for a closeout without stock).
- **Catalog sales channel**: one ActiveCampaign product per connection, so language, currency, price
  (unit price for one piece of the channel's default customer group, gross or net as the group
  displays it) and URL (the domain of the channel's language and currency) come from one channel:
  the configured catalog channel when the product is visible there, else the first assigned sales
  channel it is visible in. Prices in other currencies, customer group and rule prices (advanced
  prices with a rule) are not sent.
- **Filters**: categories (with their subcategories; empty: all), *Only available products* (off by
  default: out-of-stock products are sent with their stock status).
- **Changes**: product writes (administration, API, imports) go through the indexer; stock changes of
  orders through Shopware's stock event. Only the changed products are sent, in requests of up to 50
  products (`mvx_active_campaign.catalog.upsert_batch_size`, at most 100, split before 400 KB). After
  a change of the catalog options the card offers *Synchronise catalog* (the product reindex). A
  changed list price that starts on a date, a rule price or a renamed category or media file is not
  detected: run the product reindex.
- **Hidden products**: a deactivated product, one no longer visible in a sales channel of the
  connection, outside the category filter, unavailable while only available products are sent, or
  deleted (with its variants) is sent with `isDeleted: true` and `isVisible: false`. A product that
  was never sent costs no request; a reactivated product comes back.
- **Errors**: a product the API rejects is isolated by splitting the request and given up with the
  message; rate limits requeue the products after `Retry-After`. A full sync of 50,000 products takes
  about 1,000 requests (4 per second per account).
- Not verified on a live account (`@todo sandbox`): the response of `bulkUpsertProducts` (product ids,
  partial errors), the maximum products per request, whether `isDeleted` hides a product from product
  blocks, the price as a decimal amount, image lists of the base product and the description length.

## Site and event tracking

Modules `siteTracking` and `eventTracking` (both off by default; switch them on in the plugin
configuration and on the connection). Enter the **tracking account id** (`actid`, ActiveCampaign:
Settings > Tracking) and the **event key** (Settings > Tracking > Event tracking) on the
connection; without both no event is sent. The site tracking script uses the entered id, or the id
read from the account's tracking code during the setup.

- **Consent first**: the cookie group *ActiveCampaign* (cookie `mvx-active-campaign-tracking`, 30
  days) is listed in Shopware's cookie manager only for sales channels where one of the modules runs.
  Without it the storefront loads no ActiveCampaign script, sends no request and the server publishes
  no behavioural event and no tracked `order_placed`. Consent given in the cookie manager starts
  tracking without a reload; a revoke stops all further calls (an already loaded script can not be
  unloaded until the next page; it is switched to "track nothing" and its cookies are deleted).
  Headless frontends store the consent in the context token through the Store API route
  `/store-api/mvx-active-campaign/tracking-consent` (see [docs/privacy.md](docs/privacy.md)); Store
  API requests without it are never tracked.
- **Other consent tools (CMP)**: dispatch `window.dispatchEvent(new CustomEvent('mvx-active-campaign:consent', {detail: {granted: true}}))`
  (or `false`; add `forms: true|false` for the embedded forms entry); the plugin stores the decision
  in the same cookie, so the server agrees. Cookiebot:
  `window.addEventListener('CookiebotOnConsentReady', () => window.dispatchEvent(new CustomEvent('mvx-active-campaign:consent', {detail: {granted: Cookiebot.consent.marketing}})));`
  Usercentrics: listen to `ucEvent` and pass the consent of your ActiveCampaign service the same way.
- **Site tracking**: after consent the ActiveCampaign script (`prism.js`) is loaded with the account
  id; logged-in customers are identified with their e-mail address (unless the connection option
  "Identify logged-in visitors" is off), which comes from a beacon answer
  that is never cached (the page HTML holds no personal data and stays cacheable).
- **Server-side events** (resistant to ad blockers), switches in the connection's *Events* card
  (group *Tracking*): `product_viewed`, `category_viewed`, `search` (from the storefront beacon,
  because cached pages run no page events), `added_to_cart`, `wishlist_added`, `review_submitted`,
  `checkout_started` (once per cart), `customer_logged_in` and `order_placed`. Only customers and
  guests are tracked (ActiveCampaign needs an existing contact; anonymous visitors are not tracked).
  Event data holds product numbers and names, category names, the search term, quantities, the order
  number and total, never personal data. The beacon accepts at most 30 events per minute and session,
  the same page once per 10 minutes. Events are queued (`TrackEventMessage`) and sent to
  `https://trackcmp.net/event`; events older than a day are dropped.
- **Custom events**: allowlist per connection (*Site and event tracking* card, `a-z0-9_`, at most 32
  characters, at most 20). Storefront: `window.MvxActiveCampaign.track('size_guide_opened', 'Runner')`
  or an element with `data-mvx-active-campaign-event="size_guide_opened"` (optional
  `data-mvx-active-campaign-event-data`). Names of the event catalog are reserved.
- **Account setup** (with the metadata refresh: hourly, after changes of the tracking options,
  sales channels or domains, and from *Run tracking setup*): site and event tracking switched on,
  the hosts of all sales channel domains of the connection whitelisted, the names of the switched-on
  events and the custom events registered. It only adds: domains and event names are never removed
  (also not on delete or uninstall), because the account may serve other sites. A forbidden answer
  (plan, permission) is shown in the card; add the domains by hand then.
- **DeepData stays the source of orders and revenue**: tracked events only add timeline entries.

### Conversions (one manual step)

ActiveCampaign has no documented API to create a conversion trigger or to record a conversion for a
contact, so the plugin does not create conversions. Set it up once per account:

1. ActiveCampaign: *Settings > Conversions > Add a conversion*, e.g. "Shopware purchase", value and
   currency as you like.
2. Trigger: *Event is tracked* > `order_placed` (the name is registered by the tracking setup).
3. Save. Every order of a customer who accepted the tracking cookie now records the conversion and
   ActiveCampaign attributes it to the campaign or automation.

Orders without tracking consent send no `order_placed` event and record no conversion; their
DeepData order (and the "Makes a purchase" condition) is not affected.

Not verified on a live account (`@todo sandbox`): the event tracking answers for unknown contacts or
keys, the response shapes of the tracking code, domain and event name lists, the answer to a
duplicate event name, whether the `setAccount` id equals the event `actid` (therefore the event
`actid` is never derived), the names of the prism cookies (not listed in the cookie group), and
whether a `setEmail` before `process` identifies the visitor.

## Two-way sync (webhooks)

With the module *Webhooks* on (plugin configuration and connection switch), every connection
registers one webhook in ActiveCampaign, and changes made there come back to Shopware: above all
unsubscribes (GDPR).

- **Endpoint**: `POST <base URL>/api/mvx-active-campaign/webhook/<connection id>/<token>` (API
  route without authentication, works without a storefront). The token is random per connection
  and stored encrypted; *Rotate token* in the connection's *Webhooks* card replaces it and updates
  the webhook at once (the old URL stops working). Deliveries are also signed (header
  `X-Mvx-Signature`, HMAC-SHA256 with a secret derived from the token); a wrong token or signature
  gets 403 and a warning in the `activecampaign` log (without token or body), more than 30 failures
  per minute and IP get 429. Valid deliveries are never throttled.
- **Base URL**: the plugin setting *Webhook base URL*, else `APP_URL`. ActiveCampaign calls only
  public https URLs on port 443; the card warns about http or local addresses. For local testing
  use a tunnel (e.g. `cloudflared tunnel --url http://localhost:8067`) and enter its https URL as
  base URL. Reverse proxies must let `POST /api/mvx-active-campaign/webhook/*` through.
- **Fast answer, work in the queue**: the endpoint stores the delivery in an inbox
  (`activecampaign_webhook_event`) and answers 202; a queue message on the live lane applies it (a
  running worker needs well under a minute). A delivery repeated by ActiveCampaign is stored once and
  applied once. ActiveCampaign never retries a delivery: while the shop is down, events are lost; the
  retry task requeues stored events whose message was lost. Inbox rows are deleted after 7 days
  (failed ones after 30).
- **What comes back**:
  - *unsubscribe* from a consent list (a newsletter mapping matches the recipient, else the default
    list, or a customer mapping that requires consent; "all lists"): the newsletter recipients of
    the address become `optOut`. An unsubscribe from a list that does not require consent changes
    no Shopware consent, but the contact sync no longer sets that list active, until the customer
    gives newsletter consent again in Shopware or subscribes again in ActiveCampaign.
  - *subscribe* to a consent list: `optOut`/`notSet` recipients become `optIn` only when the source
    is in *Subscribes that grant newsletter consent* (default: the contact itself on an
    ActiveCampaign form). Recipients are never created.
  - *subscribe* / *unsubscribe* on a list the customer can manage (list mapping *Customer can
    manage*, see *Customer preferences and headless*): only the list preference of the address
    changes; the newsletter consent stays (changed in 0.23.0).
  - *update*: contact field mappings with the direction *ActiveCampaign → Shopware* or *Both*
    write first name, last name, title, birthday and customer custom fields (only reversible
    transformations: trim, yes/no, value map with distinct values, date format). E-mail changes
    are ignored.
  - *contact_tag_added/removed* and the tags of *update*: stored per contact
    (`customer.activeCampaignRemoteContacts`, read only, for Rule Builder conditions); customer tags
    are not changed.
  - *bounce*: stored per contact; the connection option *Bounces* can unsubscribe the newsletter on
    a hard bounce.
  - *deal_update* (with the CRM module): only `ActiveCampaignWebhookReceivedEvent` is dispatched,
    as for every processed event; the Flow Builder module turns it into the trigger *Deal / Updated*.
  - Contacts unknown in Shopware are ignored; events older than the recorded list status are
    ignored as stale.
- **No loop**: the webhook never subscribes the source `api`, so the plugin's own API writes are
  not reported (changes of other API integrations are not reported either). Webhook changes are
  written with the plugin's indexer skipped and recorded as already sent in the sync state, so
  nothing is sent back. When the contact had other unsent changes, those are synchronised normally
  without the webhook's list status. With several consent lists, the other lists follow on the next
  change of the record.
- **Registration**: created, updated (URL, events) or removed with the hourly metadata refresh,
  after changes of the connection, its sales channels or the webhook settings, with *Register now*
  in the card, or `bin/console mvx-active-campaign:webhooks:refresh [--connection=<id>]`. A webhook
  deactivated by ActiveCampaign is created again. Deleting the connection and uninstalling the
  plugin (also with *keep user data*; a reinstall registers it again) delete the webhooks of the
  connection; webhooks of other tools are never touched. Deactivating the plugin does not remove
  them (events are lost while it is inactive).
- **Cleanup command**: `bin/console mvx-active-campaign:cleanup-remote [--connection=<id>]
  [--only=webhooks|deepData|all] [--orphans] [--dry-run]` removes the data of connections in
  ActiveCampaign without deleting them; `--orphans` also removes webhooks of connections that no
  longer exist. While the module is on, the next refresh registers the webhook again.

Not verified on a live account (`@todo sandbox`): the field names of the deliveries (field id or
personalization tag in `contact[fields]`, the tag of tag events, `bounce[type]`), the time zone of
`date_time` (read as UTC without an offset), the encoding of the signature (hex and base64 are
accepted) and the shape of the signature header in the webhook request.

## Flow Builder

Module `flowBuilder` (off by default; switch it on in the plugin configuration and on the
connection). It adds an action group *ActiveCampaign* and webhook triggers to Shopware's Flow
Builder (6.6 and 6.7).

**Actions** (on every trigger with a customer or an order, guests included, and on the
ActiveCampaign triggers):

| Action | Config | ActiveCampaign call |
|---|---|---|
| Add tags / remove tags | tag names (1-20) | tags created on demand; removing never creates a tag |
| Subscribe to list / unsubscribe from list | connection, list | `contactLists` status 1 / 2 |
| Add to automation / remove from automation | connection, automation | `contactAutomations` add / every run of the automation deleted |
| Track event | event name (`a-z0-9_`, 32), optional static event data | event tracking (`trackcmp.net`) |
| Set contact field | connection, standard or custom field, static value | `contact/sync` with only that field |

- **Asynchronous**: an action only queues a message (live lane) and never throws, so an
  ActiveCampaign problem never stops the other actions of a flow. Messages wait 15 seconds
  (`mvx_active_campaign.flow.dispatch_delay_seconds`) so that the debounced contact sync creates or
  refreshes the contact first; the worker then finds the contact by e-mail (`contact/sync` with the
  e-mail only, nothing else changes) or uses the contact id of an ActiveCampaign trigger. Temporary
  errors are retried with the sync backoff, permanent ones (unknown list or automation, inactive
  automation) are logged once and dropped. Track event messages go directly to event tracking
  (event tracking must be set up for the connection); their names are registered by the tracking
  setup.
- **Connections**: the action runs with the connection of the order's or customer's sales channel
  (the ActiveCampaign triggers carry theirs). Lists, automations and custom fields belong to one
  account: their actions store the connection and are skipped with a warning on other connections
  (add one action per connection, e.g. behind a sales channel condition). Tag and event names work
  on every connection.
- **Consent**: *Subscribe to list* and *Track event* run only when the e-mail has a newsletter
  consent (recipient status `optIn` or `direct`) in the sales channel, because a flow runs on the
  server without the visitor's cookie choice. The action option *The shop has another legal basis*
  removes that check; the merchant is responsible for the legal basis.
- **Ownership**: tags and lists set by flows are not owned by the plugin. Tag rules never remove a
  tag that a flow added first (it is seen as already present), and a flow that removes a rule's tag
  does not change the rule's record (the rule adds it again only after its result changes). The
  record sync neither repeats nor reverts a flow's list change. *Set contact field* on a field with
  a field mapping is overwritten by the next sync (the modal warns).
- **Modals**: lists, automations and fields come from a cache per connection (table
  `activecampaign_remote_metadata`, refreshed hourly and with *Refresh from ActiveCampaign*);
  inactive automations are marked. Configs are validated in the modal and on every write of
  `flow_sequence` (Admin API too): required keys, tag and event names, an existing connection.

**Triggers** (from webhooks, so the `webhooks` module must run; one flow per sales channel that
has a customer with the contact's e-mail, registered customers first):

| Trigger | Webhook | Variables |
|---|---|---|
| ActiveCampaign / Contact / Unsubscribed | unsubscribe | `listId`, `source` |
| ActiveCampaign / Contact / Subscribed | subscribe | `listId`, `source` |
| ActiveCampaign / Contact / Tag added, Tag removed | contact_tag_added/removed | `tagName`, `source` |
| ActiveCampaign / Deal / Updated | deal_update (CRM module) | `dealId`, `dealTitle`, `stageId`, `previousStageId`, `pipelineId`, `status`, `orderId` (deals created by the plugin) |

Every trigger also has `customer`, `email` and `activeCampaignContactId`, can send mails to the
customer and use every customer action. *Deal / Updated* fires on every deal change; narrow it
with a condition on the stage. Contacts that are only newsletter recipients (no customer) start no
flow. Changes made by the plugin itself are never delivered (source `api`), so a flow that adds the
tag it was triggered by does not loop.

Uninstalling without *keep user data* deletes flows on the ActiveCampaign triggers and the
ActiveCampaign actions of other flows.

Not verified on a live account (`@todo sandbox`): the answer for a contact that is already in an
automation (422 assumed), the shape and status values of `contacts/{id}/contactAutomations`, and
the deal keys of `deal_update` (`deal[stage]`, `deal[pipeline]`, `deal[status]`; a previous stage
only when delivered).

## CRM (deals, pipelines, accounts, notes, tasks)

Module `crm` (off by default; switch it on in the plugin configuration and on the connection). It
needs an ActiveCampaign plan with deals: the connection test probes `GET dealGroups` and the module
gate stops everything when the plan has no CRM (`@todo sandbox` the status codes).

- **CRM card** on the connection page: pipeline (or *Create pipeline "Shopware Orders"*, which
  reuses a pipeline with that title, adds the stages New, Paid, Shipped and Completed and stores the
  default stage rules), stage of new deals, the ordered stage rules, deal scope, minimum amount,
  deal owner, follow-up task and accounts. Pipelines, stages, users, task types and the custom
  fields of deals and accounts are cached hourly and on *Refresh*.
- **Deal scope**: by default only B2B orders (customer company, order customer company or billing
  address company set); option *All orders*; an optional minimum net amount in the default currency
  (`amountNet / currencyFactor`). One deal per order (quotes of Shopware B2B Components are not
  supported). Old orders are only sent by a manual reindex of orders (the scope applies).
- **Deal**: title `Order #<number>`, value in cents of the order total, currency of the order (lower
  case), the connection's pipeline, the owner (else ActiveCampaign's default, `@todo sandbox`), the
  customer's contact (the contact sync's id, else found or created by e-mail, so guests work too)
  and the company's account. Custom deal fields come from field mappings with the target *Deal*
  (customer values and the order values `order.*`).
- **Stage rules**: `[{machine: order|payment|delivery, state, stage, status: won|lost}]`; the first
  rule whose state matches the order's current state wins; no match keeps the deal as it is. A new
  deal gets the matched stage, else the default stage. Defaults of the created pipeline: order
  completed → Completed + won, order cancelled → lost, delivery shipped → Shipped, payment paid →
  Paid, order open → New.
- **Update policy**: stage and status are only sent when the *matched* stage or status changes, so
  a deal a sales rep moved by hand stays where it is until the order reaches another rule; the value
  is updated when the order amount changes; title and owner are set on creation only. A deal deleted
  in ActiveCampaign is not created again. Deals are never deleted by the plugin (not when an order,
  a customer or the connection is deleted): they are sales history.
- **Accounts**: the company of a B2B customer (customer company, else the default billing address
  company; the first VAT id) becomes one ActiveCampaign account per company and connection, keyed by
  the VAT id, else the normalized name; an account with exactly that name is reused, creation runs
  under a lock. Every customer of the company is linked as a contact (`accountContacts`). Custom
  account fields come from field mappings with the target *Account*. Switch *Accounts for companies*
  off to send deals without accounts.
- **Notes**: the customer comment of the order becomes one deal note when the deal is created (or
  when a comment appears later); no automatic notes on state changes.
- **Tasks**: an order at or above *Task from net amount* (default currency) gets one task
  "Follow up order #…" due after *Due in days* (default 2) for the assignee (else the deal owner),
  type: the chosen one, else the first task type of the account.
- **Flow Builder actions** (triggers with an order, modules flowBuilder and crm): *create deal*
  (also outside the deal scope, optional pipeline and stage; later state changes keep the deal in
  sync), *add deal note* (static text; on the contact when the order has no deal, `@todo sandbox`),
  *create deal task* (title, due days, assignee, type; retried while the deal is still being
  created).
- **Webhook `deal_update`**: dispatches `Mvx\ActiveCampaign\Crm\Event\ActiveCampaignDealUpdatedEvent`
  (connection, deal, order of a deal the plugin created, stage, pipeline, status) and the flow
  trigger *Deal / Updated* gets `orderId`; no order state is changed.

Not verified on a live account (`@todo sandbox`): default stages of a new pipeline, an omitted
`owner`, the error for an already linked contact (422 assumed), the semantics of
`accounts?search=`, `ownerType: deal` and the due date format of tasks, the singular keys of the
custom field meta resources, note `reltype: Subscriber` for contacts, the CRM plan probe and the
`deal_update` keys.

## Custom objects (wishlists, reviews)

Module `customObjects` (off by default; switch it on in the plugin configuration and on the
connection, then switch the types on in the connection's tab *Custom objects* and save). It sends
Shopware data that is neither a contact nor an order as ActiveCampaign custom object records, each
related to the customer's contact:

| Type | Schema slug | One record per | Fields |
|------|-------------|----------------|--------|
| `wishlist_item` | `shopware-wishlist-item` | product on a customer's wishlist | product id, number, name, storefront URL, gross price (number) and currency (ISO code) of the default currency, added at, sales channel |
| `product_review` | `shopware-product-review` | review of a registered customer | product id, number, name, title, content (max. 5 000 characters), rating, approved (`yes`/`no`), created at, locale |

- **Plan**: records written through the API need an ActiveCampaign plan with custom objects
  (Enterprise). The connection test probes `GET customObjects/schemas`; because that probe may pass on
  lower plans, a 402 or 403 answer of a custom objects request also marks the feature as
  *unavailable* at runtime. The module then pauses (no sync state, no messages, no failed rows), the
  tab shows a notice, and the connection keeps its status: these answers never mark the API key as
  invalid. The next successful connection test probes the plan again.
- **Schemas**: the plugin creates one private schema per type (relation `primary-contact` to
  contacts) when a type is switched on, the module is switched on or the connection is saved, and on
  *Create or update schemas*. A schema with the same slug is adopted (several shops on one account
  share it). Schemas are versioned in code; a newer version only **adds** fields: fields are never
  removed or retyped, a field removed in ActiveCampaign is added again, a field with the same id and
  another type stops the type with a readable error. The plugin never deletes schemas or records it
  did not create, and never deletes a schema at all (that would delete every record).
- **Records**: upsert by `externalId` = the Shopware id (`POST customObjects/records/{schemaId}`),
  only real changes are sent. Records whose schema is not ready yet are skipped
  (`custom_object_schema_missing`) and sent by the re-index that follows a successful provisioning
  (back-fill of existing wishlists and reviews). Guest and imported reviews without a customer are
  skipped (`no_customer`), so no contacts are created for them.
- **Deletes**: removing a product from a wishlist, deleting a wishlist, a product (also its variants'
  items) or a customer, or deleting a review deletes the record by external id
  (`DELETE customObjects/records/{schemaId}/external/{externalId}`; 404 counts as deleted). Reviews
  stay in Shopware when their customer is deleted, their records are deleted anyway. This does not
  depend on the contact delete mode: the records mirror the shop's data.
- Switching a type or the module off, or removing the connection, stops the sync; schemas and records
  stay in ActiveCampaign.

**Extension point**: `Mvx\ActiveCampaign\CustomObject\Type\CustomObjectTypeInterface` (tagged) defines
a type's schema and version. To send more data, decorate a type, add fields, raise `version()` and fill
the values with an `ActiveCampaignPayloadBuiltEvent` listener:

```php
#[AsDecorator(WishlistItemType::class)]
final readonly class WishlistItemTypeWithBrand implements CustomObjectTypeInterface
{
    public function __construct(#[AutowireDecorated] private CustomObjectTypeInterface $inner) {}

    public function key(): string { return $this->inner->key(); }
    public function syncEntity(): SyncEntity { return $this->inner->syncEntity(); }
    public function version(): int { return $this->inner->version() + 100; }

    public function schema(): SchemaDefinition
    {
        $schema = $this->inner->schema();

        return new SchemaDefinition($schema->slug, $schema->singularLabel, $schema->pluralLabel, $schema->description,
            [...$schema->fields, new FieldDefinition('brand', 'Brand')]);
    }
}

// listener of ActiveCampaignPayloadBuiltEvent for RemoteType::CustomObjectRecord:
// $payload['fields'][] = ['id' => 'brand', 'value' => $brand]; $event->setPayload($payload);
```

New Shopware entities need a sync state column (`SyncEntity`) and are therefore a plugin change; a
generic mapper for any DAL entity is not part of this release.

Not verified on a live account (`@todo sandbox`): the status code of plans without custom objects
(402/403 assumed), records by external id on the API host (the reference shows the
`activehosted.com` host), whether PUT accepts the fields as returned by GET, schema and record limits,
and whether deleting a contact deletes its records.

## Rule Builder conditions

Module `ruleBuilder` (off by default; switch it on in the plugin configuration and on the
connection). It adds a condition group *ActiveCampaign* to Shopware's Rule Builder (6.6 and 6.7),
usable wherever rules are (promotions, prices, shipping and payment availability, flows):

| Condition | Config | Data source |
|---|---|---|
| ActiveCampaign tag | is one of / is none of tag names (case-insensitive, any connection), or has no tags | webhooks `contact_tag_added/removed` + hourly pull + login refresh |
| ActiveCampaign list | connection, is one of / is none of lists, status active or unsubscribed | webhooks `subscribe`/`unsubscribe` + hourly pull (gap fill) + login refresh (gap fill) |
| ActiveCampaign bounce | bounced yes / no, any, hard or soft bounce | webhook `bounce` |
| ActiveCampaign score | connection, score (an account can have several), number comparison | login refresh |

Example: a promotion with the condition *ActiveCampaign tag is one of `vip`* applies only to
customers with the tag `vip` in ActiveCampaign.

- **No request during the evaluation**: conditions only read data stored in
  `activecampaign_remote_contact`. When a sales channel context with a customer is created
  (storefront, Store API, order based flows, logins), one indexed query adds the customer's data as
  the extension `mvxActiveCampaignContact`, and only when some rule uses an ActiveCampaign condition
  (cached flag, cleared on rule condition writes). Rule evaluation never calls ActiveCampaign.
- **Customers and guests**: the row is found by the customer or, for guests and duplicate
  customers, by the e-mail address within the connection. Anonymous visitors never match. A
  customer without stored data matches only negative conditions (is none of, not bounced, ...).
  Lists and scores belong to the connection chosen in the condition; on another connection the
  condition does not match.
- **Freshness**: webhooks reach the data in seconds as long as a worker consumes the live queue
  (`messenger:consume activecampaign activecampaign_bulk`; the administration worker only runs while
  the administration is open). The next cart request uses the new data, no new login is needed.
  The scheduled task `mvx_active_campaign.rule_data_refresh` (every 60 minutes, change the interval
  in the scheduled tasks) pulls the members of the tags and lists that conditions reference
  (`GET /contacts?tagid=` / `?listid=&status=1`, only contacts with a customer in the connection's
  channels, at most 100 pages of 100 per tag or list and run): tags the plugin writes itself (tag
  rules, flows) never come back as webhooks, and nothing else seeds the state from before the
  webhooks. A tag is removed from non-members unless a webhook arrived after the pull started;
  list statuses from webhooks are never overwritten (the pull only fills gaps). Shops without
  ActiveCampaign conditions make no requests.
- **Login refresh**: after a login or registration (guests too) a message on the bulk lane reads
  the contact's tags, list statuses and score values (3 requests, at most every 6 hours per
  contact). It is the only source of scores. Login and checkout never wait for it.
- **Tag rules**: rules with ActiveCampaign conditions cannot be used for ActiveCampaign tag rules
  ("has tag X → add tag X" would flap): the rule selection marks them, the evaluator ignores them
  (tags are kept) and saving such a tag rule or adding such a condition to a rule used by a tag rule
  is rejected (Admin API too).
- **Flows**: a flow on *Tag added* with the condition *has tag X* and the action *add tag X* does not
  loop (the plugin's own changes are not delivered back).
- **Custom field values**: there is no ActiveCampaign field condition; map the field inbound
  (direction *in* or *both*, see Field mapping) and use Shopware's customer custom field condition.
- Selects in the conditions come from the metadata cache (lists, contact scores; refreshed hourly
  and with the refresh in the condition component via `POST /api/_action/mvx-active-campaign/rule/{connectionId}/refresh`).

Not included: segment and automation conditions (the `segmentid`/`seriesid` filters of
`GET /contacts` could not be verified without a sandbox; follow-up), newsletter-only recipients and
anonymous visitors.

Not verified on a live account (`@todo sandbox`): the filters `tagid`, `listid` and `status` of
`GET /contacts`, the response shapes of `contacts/{id}/contactLists` and `contacts/{id}/scoreValues`,
and the `reltype` values of `GET /scores`.

## CMS forms

Module `cmsForms` (off by default; switch it on in the plugin configuration and on the connection).
The Shopping Experiences get a block category **ActiveCampaign** with these blocks and elements:

| Block / element                         | What it does                                                        |
|-----------------------------------------|---------------------------------------------------------------------|
| ActiveCampaign form (`mvx-ac-form`)     | Native form: fields, list, tags, automation, consent, texts          |
| ActiveCampaign newsletter sign-up (`mvx-ac-newsletter`) | Native preset: e-mail, optional first name, a list   |
| ActiveCampaign form (embed) (`mvx-ac-form-embed`) | A form designed in ActiveCampaign, loaded after cookie consent |
| Text, image and ActiveCampaign form     | Three columns (one on small screens) with a newsletter element      |

A marketer drags a block onto a layout, picks a list and saves; the layout is then assigned to a
category as usual. Every element stores its connection: it renders only in sales channels of that
connection (a layout may be shared by channels of different accounts) and when the module is on.

**Native or embed?** The native elements are rendered by Shopware: no ActiveCampaign script, no
cookie needed, they work in headless shops and use the shop's double opt-in. The embed element shows
a form designed in ActiveCampaign (its lists, tags, double opt-in and styling apply); it loads
ActiveCampaign's script only after the visitor allows the cookie *ActiveCampaign forms*
(`mvx-active-campaign-forms`, in the cookie group *ActiveCampaign*), shows a placeholder with a
button to the cookie settings before, and does not work headless. Enter the form host
(`<account>.activehosted.com`, see the form's embed code; suggested from the API URL). A revoke takes
effect on the next page load.

**Native forms**

- Fields: e-mail (always first and required), first name, last name, phone and the ActiveCampaign
  custom fields (cached in the field mapping; the input type and options come from the field type:
  text, text area, date, dropdown, radio, checkboxes). Label, placeholder, required and width per field.
  Importing fields from an ActiveCampaign form is not offered (the API does not document the fields
  of a form).
- List, tags (created on demand) and automation are read from the element on the server; a request
  can not change them. The values, the list, the tags and the automation are copied into the
  submission, so later edits of the element do not change a given consent.
- A list always needs the consent checkbox (default text with a link to the privacy page, or your
  own text). The consent text is stored with the submission.
- Validation per field (required, e-mail, length, options, date) with the errors at the fields;
  Shopware's captchas (honeypot, basic captcha, Google reCAPTCHA) apply to the storefront route; a
  hidden honeypot field `hp`; at most 5 submits per 10 minutes per client IP and element and 3 per
  hour per e-mail address (`429` with `Retry-After`).
- Double opt-in follows the connection's mode: with *Shopware* and a list or consent, the submit is
  stored as `pending_confirmation` and the flow *ActiveCampaign form double opt-in* sends the mail
  template *ActiveCampaign form: double opt-in* (variables `url`, `formTitle`, `email`; both editable
  in Flow Builder and the mail templates). Nothing reaches ActiveCampaign before the click; the link
  is valid for 7 days, a second click shows the same success. With mode *none* (or no list and no
  consent) the submit is queued at once.
- The queue sends the contact (only filled values, so existing ActiveCampaign data is never blanked),
  the list subscription, the tags and the automation; every step is repeatable and a retry continues
  after the last finished step. Form tags are not managed by the tag rules and never removed.
- Prefill and visibility: logged-in customers get e-mail and name prefilled and the visibility
  (*everyone*, *visitors who are not logged in*, *visitors who are not subscribed*) is applied from a
  private, uncached request, so cached pages hold no customer data. "Not subscribed" uses the shop's
  knowledge (confirmed form sign-ups to the element's list, else the newsletter status).
- Retention: submissions are the consent proof. After *Keep form values (days)* (default 30) the
  e-mail address and the values of sent, failed and expired submissions are blanked; the time, the
  e-mail hash, the IP hash (HMAC, never the IP), the consent text, the element and the connection
  stay until the customer or newsletter recipient with that address is deleted in the shop.

**Headless (Store API)**

```bash
curl -X POST https://shop.example.com/store-api/mvx-active-campaign/form/<slot id> \
  -H 'sw-access-key: <sales channel access key>' -H 'Content-Type: application/json' \
  -d '{"fields": {"email": "ann@example.com", "firstName": "Ann"}, "consent": true, "hp": ""}'
# 200 {"status": "pending_confirmation" | "accepted", "message": "..."}
# 400 errors with source.pointer /fields/<target> or /consent, 404 unknown element, 429 rate limit

curl -X POST https://shop.example.com/store-api/mvx-active-campaign/form/confirm \
  -H 'sw-access-key: <sales channel access key>' -H 'Content-Type: application/json' \
  -d '{"id": "<submission id>", "token": "<token>"}'
# 200 {"status": "confirmed"}, 404 for a wrong or expired link
```

The field definitions are part of the element's `data` in `/store-api/cms/<id>` (and category
pages). Optional body values: `entity` and `entityId` (category, landing page or product whose slot
config overrides the layout), `storefrontUrl` (one of the channel's domains, used for the
confirmation link). Headless shops set *Form confirmation URL* in the plugin configuration (e.g.
`https://pwa.example.com/form-confirm?id={id}&token={token}`) and call the confirm route from there.
The Store API is not protected by Shopware's captcha; the honeypot and the rate limits apply.

**Shopware contact form**: the connection's *Forms* card has a switch (off by default) that sends
contact form requests (core form and CMS contact element) to ActiveCampaign: e-mail, name and phone
as a contact with a tag (default `shopware-contact-form`), without a list (a contact request is no
marketing consent). Subject and message are not sent.

Not verified on a live account (`@todo sandbox`): the answer of `POST /contactAutomations` for a
contact already in the automation (taken as done on 422), the form host and embed code of
floating and modal forms, and whether `GET /forms` reports the form type (the element lets you
choose it).

## Administration

*Marketing > ActiveCampaign* (route `mvx.active.campaign.dashboard`; *Settings > Extensions* links to it):

- **Dashboard**: per connection the status, synced/pending/failed/given-up/skipped counts and the last
  sync per type, the last five errors, the rate limit pause and the 429 answers of the last 24 hours
  (event log), webhook and tracking setup, pending resync prompts (mappings, tag rules, catalog) and
  the latest resync run; the depth of the `activecampaign`, `activecampaign_bulk` and `failed`
  transports (n/a when a transport cannot count). Quick actions: retry failed, resync. Refreshes every
  30 seconds while the tab is visible. *Maintenance* holds the module flags, the plugin version and
  the global full synchronisation.
- **Connection page** with tabs: General, Contacts and lists (list mapping editor, field mapping,
  tags, import report), E-commerce and CRM, Custom objects, Tracking and webhooks, Forms and events, Sync. The Sync tab
  starts a resync of the connection per type and sales channel, optionally sending everything again
  (forgets the sent payload hashes), and shows the progress of the latest runs
  (`activecampaign_sync_run`).
- **Automatic resync**: switching a connection on, switching a module on, assigning a sales channel
  or a successful test after invalid credentials starts a run for that scope (unchanged records send
  nothing; no second run while one of the same scope is queued or running). Mapping, tag rule and
  catalog changes keep their prompts, because they resend many contacts.
- **Sync records**: the sync state rows with filters (connection, type, record, status, given up,
  error code, date range), retry and "send again" for selected rows (at most 500 per call) and a
  detail with error, attempts, ActiveCampaign references and the **current payload**: built now from
  the current data, so it may differ from the payload that was sent. Sent payloads are not stored
  (no additional personal data).
- **Event log** (`activecampaign_log`): warnings and errors of the `activecampaign` log channel and
  audited actions (retries, resends, resyncs, "sync now"); context redacted, request and response
  bodies never stored; deleted after `logRetentionDays` days (default 30) by the task `sync_prune`.
- **Customer detail > ActiveCampaign**: contact (link to ActiveCampaign), tags, lists with status,
  automations, lead scores and the last ten activities, live from ActiveCampaign (cached 60 seconds;
  on an API error the stored sync state is shown with the error code), the sync state per type and
  "Sync now" (forgets the sent payload and queues the customer on the live lane).
- **Order detail > ActiveCampaign**: e-commerce order and deal state, links to the deal and contact
  (stored data only) and "Sync now".
- **Customer and order lists**: an *ActiveCampaign* column with the worst sync status of the record.
- A rejected API key during sync (HTTP 401/403) marks the connection `invalid_credentials` once and
  logs it (category `auth`); the next successful connection test sets it back.

Privileges (*Settings > Users & permissions*, group Marketing, key `activecampaign`):

| Role    | Can                                                                                    |
|---------|----------------------------------------------------------------------------------------|
| viewer  | read everything above (dashboard, connections, mappings, sync records, log)            |
| editor  | change connections and mappings, retry, resend, resync, "sync now" (`activecampaign_connection:update`) |
| creator | create connections                                                                    |
| deleter | delete connections                                                                    |

The additional permission **ActiveCampaign privacy** adds the privacy card of the customer tab
(consents, export, erasure). Customer, order and product viewers can read the sync state of their records (tab and column). The
admin routes check the entity privileges; every write route returns 403 for a viewer. Roles of 0.18
and earlier (`mvx_active_campaign*` keys) are migrated by `Migration1798588800MigrateAclKeys`.

Admin API (`/api/_action/mvx-active-campaign/...`): `GET dashboard`, `GET sync-state/{id}`,
`POST sync-state/retry|reset {ids}`, `POST resync {connectionId, salesChannelId?, types?, force?}`,
`GET resync/{connectionId}`, `GET customer/{id}`, `POST customer/{id}/sync`, `GET order/{id}`,
`POST order/{id}/sync`, `GET privacy/overview|export`, `POST privacy/erase`, `GET health`. Sync records and log entries are read through the DAL
(`activecampaign_sync_state`, `activecampaign_log`).

Not verified on a live account (`@todo sandbox`): the shapes of `contacts/{id}/contactLists`,
`scoreValues` and `activities` used by the customer tab, and the application URL
`https://<account>.activehosted.com/app/contacts/<id>` (derived from the API host).

## Reports

*Marketing > ActiveCampaign > Reports* (route `mvx.active.campaign.reports`, linked from the dashboard)
shows ActiveCampaign results per connection. **Opening a report never calls ActiveCampaign**: every
number comes from a local snapshot (`activecampaign_report_snapshot`, `activecampaign_report_state`)
or from the shop orders.

| Tab | Numbers | Range |
|-----|---------|-------|
| Campaigns | recipients (`send_amt`), open rate (unique opens / recipients), click rate (unique clicks / recipients), unsubscribe rate, hard + soft bounces | campaigns *sent* in the range; the counts are lifetime totals of each campaign |
| Automations | status, entered, exited, still in the automation (entered − exited) | lifetime |
| Goals & conversions | goal completed / entered and rate, with the automation; conversion totals and the last 30 days | lifetime; conversions show "not available" on plans without them |
| E-commerce | revenue recorded in ActiveCampaign (closest of 7/30/90/365 days), attributed revenue, orders, average order value, revenue per day (chart), revenue per campaign, top 10 products of attributed orders | the range (ActiveCampaign revenue: the closest preset) |

**Refresh**: the task `mvx_active_campaign.report_snapshot` (every six hours) and the "Refresh data"
button (editor; not again within ten minutes or while one is queued) queue `RefreshReportMessage` on
the **bulk lane**, so it never delays live changes. One run makes at most
`mvx_active_campaign.report.max_requests` (25) requests per connection: campaigns 2 pages (latest 200,
sent within a year), automations 5 pages, goals 2 pages, conversions 1 page, revenue 4 calls. A run is
skipped (the snapshot stays) while the account is in a 429 pause or the bulk queue holds more than
`mvx_active_campaign.report.max_bulk_backlog` (1000) messages. Each kind is replaced on its own:
HTTP 402/403/404 marks it *unavailable* (shown as a hint), other errors keep the previous rows and are
logged (category `report`).

**Revenue recorded in ActiveCampaign** comes from `GET /ai/ecom/revenueSummary` for the DeepData
connection of the connection. ActiveCampaign does not attribute it to campaigns or automations, so it
is labelled "not attributed".

**Attribution by campaign code** (computed from the shop orders, no ActiveCampaign call): orders of the
connection's sales channels, not cancelled, whose campaign code or affiliate code starts with the
setting *Attribution code prefix* (`reportAttributionPrefix`, default `ac`). Shopware stores these
codes from the landing parameters `?campaignCode=` / `?affiliateCode=`. Add
`?campaignCode=ac-<campaign id>` (optionally with a suffix, e.g. `ac-123_footer`) to the shop links of
your ActiveCampaign campaigns to see the revenue per campaign. Amounts are converted to the default
currency. An empty prefix switches attribution off.

**Dashboard card** (Shopware dashboard): per active connection the revenue recorded in ActiveCampaign
in the last 30 days (hidden with a hint when the account does not offer it) and, when orders match,
the attributed revenue and order count.

**Privileges**: the `activecampaign` viewer reads the reports; the e-commerce tab, its route and the
dashboard card also need `order:read` (part of the viewer role, but checked separately); "Refresh
data" needs `activecampaign_connection:update` (editor).

Admin API: `GET report/{connectionId}/summary`, `GET report/{connectionId}/campaign?from&to`,
`GET report/{connectionId}/automation|goal|conversion`, `GET report/{connectionId}/ecommerce?from&to`,
`GET report/widget`, `POST report/{connectionId}/refresh`.

Not verified on a live account (`@todo sandbox`): the response shape of `/ai/ecom/revenueSummary`,
the conversions list path and its `with_counts` fields, and the campaign status and type codes.

## Privacy (GDPR)

Full description for merchants and data protection officers, including the data flows, the
sub-processor, cookies, retention and the record of processing template: **[docs/privacy.md](docs/privacy.md)**.

- **Direct flow**: data goes from the shop's queue worker straight to the ActiveCampaign API; no
  middleware of the vendor.
- **Delete modes** (connection, *Contacts and lists*): when a customer or newsletter recipient is
  deleted, the contact is deleted (`delete`, default; e-commerce customer and orders too), anonymised
  (`anonymize`: placeholder address `erased-<hash>@anonymized.invalid`, names, phone and mapped
  fields emptied, lists unsubscribed, orders kept) or kept (`keep`). Deleted and anonymised addresses
  go on the **erasure list** (`activecampaign_erasure`, keyed HMAC of the address): later payloads of
  that address are skipped with the code `erased` unless the record or a newsletter consent is newer
  than the erasure.
- **Forget me**: customer detail > *ActiveCampaign* > *Privacy* > *Erase ActiveCampaign data*, the
  console command `mvx-active-campaign:privacy:erase --email= --mode=` or
  `POST /api/_action/mvx-active-campaign/privacy/erase {customerId|email, mode}`. Queues the remote
  steps, removes the local data from every plugin table (form submissions keep a reduced consent
  proof) and lists the address. The customer stays in Shopware. Custom object records of the person
  (wishlist items, reviews) are deleted in the `delete` and `anonymize` modes.
- **Export**: *Export data* in the same card or `GET /api/_action/mvx-active-campaign/privacy/export?customerId=|email=&remote=1`
  (JSON with consents, every local row and the live ActiveCampaign data; partial on API errors).
- **Data minimisation** (connection, *Contacts and lists*): switch off names, phone and the
  identification of logged-in visitors in site tracking.
- **Retention** (plugin configuration, card *Privacy and retention*): event log (`logRetentionDays`,
  30), form values (`formRetentionDays`, 30), failed webhook events (`webhookRetentionDays`, 30), cart
  history (`cartHistoryDays`, 30), sync error messages (`syncErrorRetentionDays`, 90) and unlinked
  remote contacts (`remoteContactRetentionDays`, 180), cleaned daily by `sync_prune`.
- **Log masking**: every record of the `activecampaign` channel is masked (e-mail, phone, names,
  addresses, secrets) before any handler writes it.
- **Permission**: the additional permission *ActiveCampaign privacy* (`activecampaign_privacy.manage`)
  is needed for the privacy card, the export and the erasure.
- Extension points: `Privacy\Erasure\LocalDataEraserInterface` (erase a person from your tables),
  `Privacy\Erasure\RemoteErasureStepInterface` (queue further remote erasure steps),
  `Privacy\Export\SubjectDataProviderInterface` (export) and `Privacy\Retention\RetentionPrunerInterface`
  (daily cleanup). `PersonalDataCoverageTest` fails when a plugin table has no eraser and is not listed in
  `Privacy\NoPersonalData`.

Not verified on a live account (`@todo sandbox`): the placeholder domain `.invalid` (a rejection
deletes the contact instead), the partial `PUT ecomCustomers/{id}`, the cookie names of `prism.js` and
the effect of `setTrackByDefault(false)` on an already loaded script.

## ActiveCampaign API client

`Mvx\ActiveCampaign\Api` is the only code that talks to ActiveCampaign. A client is created per
connection (several accounts per shop are possible):

```php
$client = $clientFactory->create(ConnectionCredentials::fromStrings($apiUrl, $apiToken));
$contact = $client->contacts()->sync(new ContactPayload('john@example.com', 'John'));
```

- **API URL**: the address from *Settings > Developer* in ActiveCampaign, e.g.
  `https://<account>.api-us1.com`. The application address `*.activehosted.com` is rejected.
- **Errors**: every failure is an `ActiveCampaignApiException`. `isRetryable()` is true for 429,
  5xx/408 and network errors (`RateLimitedException`, `ServerErrorException`, `TransportException`);
  `retryAfterSeconds()` gives the delay for the queue. 4xx errors are permanent.
- **Retries**: 5xx and network errors are retried in-process up to 3 attempts (500 ms, 1 s backoff with
  jitter) for idempotent requests only (GET, PUT, DELETE and upserts such as `contact/sync`). A 429
  with `Retry-After` of at most 5 s is retried once; longer waits throw so the message goes back to
  the queue.
- **Rate limit**: ActiveCampaign allows 5 requests per second per account. The plugin keeps at least
  250 ms between two requests of one account (4 req/s, never more than 5 in a rolling second),
  across all workers that share `cache.app` and the lock store. A 429 pauses the account for all
  workers until `Retry-After`. Bulk imports additionally keep 600 ms (several contacts) or 3 s (one
  contact) between requests. Tunable with the container parameters `mvx_active_campaign.rate_limit.*`.
  **Several hosts** (more than one server running workers) must use a shared cache and lock store,
  e.g. Redis for `cache.app` and `LOCK_DSN`; otherwise each host has its own budget and the account
  limit can be exceeded.
- **Logging**: Monolog channel `activecampaign` (method, path, status, duration, attempt). Request and
  response bodies are logged only when both `debugLogging` and `logPayloads` are on. E-mail addresses,
  phone numbers, names, addresses and the API token are masked; headers are never logged.
- **Resources**: typed clients for contacts, lists, tags, fields, field values, e-commerce connections,
  customers and orders, bulk import, webhooks, custom object schemas, users and account information;
  deals, pipelines, stages, CRM accounts, notes, tasks, automations, forms, campaigns, segments,
  scores, goals and conversions through the generic `CrudResource` (arrays). The Ecom GraphQL API is
  available through `graphQl()->execute()`.

Test a connection from the command line (the token is read from `AC_API_TOKEN` or asked for):

```bash
bin/console mvx-active-campaign:api:test --url=https://<account>.api-us1.com
```

## Command line

Every command has `--help` with examples and works without interaction (`--no-interaction`, cron,
CI/CD). Commands that work per connection take `--connection=<id>` (default: every active
connection). `--format=json` prints only JSON on stdout (errors go to stderr). Exit codes: `0`
success, `1` failure (a connection failed, a run failed, a confirmation was declined), `2` invalid
options; `health` uses monitoring exit codes (below).

The commands keep the plugin's vendor prefix `mvx-active-campaign:` (no bare `activecampaign:*` names,
which other ActiveCampaign plugins may use). Names of the specification:

| Specification                         | Command                                                                  |
|---------------------------------------|--------------------------------------------------------------------------|
| `activecampaign:connection:test`      | `mvx-active-campaign:connection:test` (alias of `api:test`)              |
| `activecampaign:sync:full`            | `mvx-active-campaign:sync:full`                                          |
| `activecampaign:sync:retry-failed`    | `mvx-active-campaign:sync:retry-failed`                                  |
| `activecampaign:webhooks:register`    | `mvx-active-campaign:webhooks:register` (alias of `webhooks:refresh`)    |
| `activecampaign:metadata:refresh`     | `mvx-active-campaign:metadata:refresh`                                   |
| `activecampaign:status`               | `mvx-active-campaign:status`                                             |
| (health check)                        | `mvx-active-campaign:health`                                             |

```bash
# connection test: entered credentials (nothing stored) or the stored ones (result recorded)
AC_API_TOKEN=... bin/console mvx-active-campaign:connection:test --url=https://acme.api-us1.com
bin/console mvx-active-campaign:connection:test --all [--format=json]
bin/console mvx-active-campaign:connection:test --connection=<id>

# full synchronisation (the resync run of the Sync tab, processed by a bulk worker)
bin/console mvx-active-campaign:sync:full [--connection=<id>] [--sales-channel=<id>] [--type=contact --type=ecom_order]
bin/console mvx-active-campaign:sync:full --dry-run            # what would run, queues nothing
bin/console mvx-active-campaign:sync:full --force -n           # send everything again (asks without -n)
bin/console mvx-active-campaign:sync:full --wait --timeout=7200  # progress bar, exit 1 on a failed run or timeout

# failed records: queue them now, optionally also the given-up ones
bin/console mvx-active-campaign:sync:retry-failed [--entity=customer] [--include-given-up] [--dry-run]

# webhooks, metadata (lists, tags, fields, pipelines, schemas), status
bin/console mvx-active-campaign:webhooks:register [--connection=<id>]
bin/console mvx-active-campaign:metadata:refresh [--queue]
bin/console mvx-active-campaign:status [--format=json]
```

`--type` values: `contact`, `ecom_customer`, `ecom_order`, `product`, `account`, `deal`,
`custom_object`. `metadata:refresh` runs now (so its exit code tells whether ActiveCampaign answered);
`--queue` hands it to a worker like the hourly task. `status` reads the database only: the module
flags, per connection the status, the last test and its error, since when it fails, the synced,
pending, failed (retrying), given-up and skipped records and the last sync per type and the latest
resync run, and per transport the messages and the age of the oldest one.

Other commands: `mvx-active-campaign:cleanup-remote` (see [Two-way sync](#two-way-sync-webhooks)),
`mvx-active-campaign:privacy:erase` (see [Privacy](#privacy-gdpr)). Both, and `sync:full --force`,
ask for confirmation in interactive mode; `--no-interaction` (and `--force` for the first two) skips
it. A full reindex is `bin/console dal:refresh:index --only=activecampaign.contact,...` (see
[Record synchronisation](#record-synchronisation-indexers)).

## Logging and monitoring

- **Log channel** `activecampaign`: every layer logs there (masked: e-mail, phone, names, secrets).
  Warnings, errors, critical entries and audited actions also go to the event log
  (`activecampaign_log`, *Marketing > ActiveCampaign > Event log*), kept `logRetentionDays` days
  (default 30). The plugin adds no file handler; the shop's Monolog configuration decides where the
  channel goes. Example `config/packages/monolog.yaml` for a rotating file and e-mail alerts:

  ```yaml
  monolog:
      handlers:
          activecampaign_file:
              type: rotating_file
              path: '%kernel.logs_dir%/activecampaign_%kernel.environment%.log'
              level: info
              max_files: 14
              channels: ['activecampaign']
          activecampaign_mail:
              type: fingers_crossed
              action_level: critical
              handler: activecampaign_mailer
              channels: ['activecampaign']
          activecampaign_mailer:
              type: symfony_mailer
              from_email: 'shop@example.com'
              to_email: 'ops@example.com'
              subject: 'ActiveCampaign: %%message%%'
              level: critical
              formatter: monolog.formatter.html
              content_type: text/html
  ```

- **Outage alerts**: the task `mvx_active_campaign.health_check` (every 5 minutes) probes a
  connection with the connection test (one `users/me` request) only when it looks unhealthy: status
  not `ok`, or sync attempts failed with a network, 5xx or credential error after its last test;
  accounts in a rate limit pause are skipped. A connection failing longer than `healthAlertMinutes`
  (plugin configuration, *Diagnostics*, default 30, 0 = off) creates **one** notification in the
  administration's notification center (users with *ActiveCampaign* read permission, text in the
  shop's system language: English, German or Polish) and a `critical` log entry (code
  `connection_outage`), which the `fingers_crossed` example above sends by e-mail. When it works
  again (also after a test in the administration) a "works again" notification and an audited log
  entry (`connection_recovered`) follow. The plugin sends no e-mails itself. `status` shows since
  when a connection fails (`unhealthySince` in the dashboard data).
- **Health check** `bin/console mvx-active-campaign:health [--max-failed=100] [--max-age=60]
  [--connection=<id>] [--format=json]`: database only, first line a summary
  (`ACTIVECAMPAIGN WARNING - Shop DE: 140 failed records retrying (max 100)`), exit codes of monitoring
  plugins: `0` OK, `1` WARNING, `2` CRITICAL, `3` UNKNOWN (also for invalid options).

  | Level    | When                                                                                       |
  |----------|--------------------------------------------------------------------------------------------|
  | CRITICAL | invalid or unreadable credentials; unreachable longer than `healthAlertMinutes`; oldest queued message older than 4 × `--max-age` |
  | WARNING  | unreachable; more retryable failed records than `--max-failed`; given-up records; oldest queued message older than `--max-age` minutes |
  | UNKNOWN  | the database cannot be read                                                                |

  The message age is known for doctrine transports (the default) only; Redis/AMQP report `n/a`.
  Nagios/Icinga (NRPE or `check_by_ssh`) and cron:

  ```bash
  # nrpe.cfg
  command[check_activecampaign]=/usr/bin/php /var/www/shop/bin/console mvx-active-campaign:health --max-failed=200 -n
  # crontab: mail only when something is wrong
  */10 * * * * php /var/www/shop/bin/console mvx-active-campaign:health -n > /tmp/ac-health || mail -s "$(head -1 /tmp/ac-health)" ops@example.com < /tmp/ac-health
  ```

- **HTTP health check** for uptime monitors: `GET /api/_action/mvx-active-campaign/health
  [?maxFailed=100&maxAge=60&connectionId=<id>]` with an integration that has the *ActiveCampaign*
  viewer role (`activecampaign_connection:read`); same JSON as `--format=json`, HTTP `503` when
  CRITICAL, `200` otherwise.

## Development

### Standalone quality checks

```bash
composer install
composer qa          # ECS, PHPStan (level max), unit tests
composer ecs:fix     # fix coding style
npm ci && npm run lint && npm test   # npm test: storefront helpers (node --test)
```

Check against Shopware 6.6 locally by pinning the packages first:

```bash
composer require --no-update "shopware/core:~6.6.0" "shopware/administration:~6.6.0" "shopware/storefront:~6.6.0"
composer update
```

(Do not commit that change; `composer.lock` is not versioned.)

### Docker shops (Shopware 6.6 and 6.7)

`compose.yaml` starts a [dockware](https://dockware.io/) shop with this repository mounted as
`custom/plugins/MvxActiveCampaign`. Both versions can run side by side:

```bash
SHOPWARE_VERSION=6.6.10.32 HTTP_PORT=8066 docker compose -p ac66 up -d
SHOPWARE_VERSION=6.7.17.0  HTTP_PORT=8067 docker compose -p ac67 up -d
```

The plugin's `vendor/` and `node_modules/` are hidden from the container so the shop never loads a
second copy of Shopware. Shop: `http://localhost:8067`, administration: `/admin` (`admin` / `shopware`).

```bash
docker compose -p ac67 exec shop bash -c 'cd /var/www/html && bin/console plugin:refresh && bin/console plugin:install --activate MvxActiveCampaign && bin/console cache:clear'
```

Administration and storefront assets: run `shopware-cli extension build .` on the host (one build
serves both 6.6 and 6.7), then `bin/console assets:install` and `bin/console theme:compile` in the
container. The dockware storefront domain is `http://localhost`; change it to
`http://localhost:8067` (or `8066`) to open the storefront.

Stop and remove: `docker compose -p ac67 down -v`. A devenv setup is not provided.

### Tests

| Suite | Purpose | Command | Runs |
|---|---|---|---|
| Unit | API client, payload builders, mappings, rules; contract shapes of fixtures and fake | `composer test:unit` | every PR (6.6/6.7 x PHP 8.2/8.3, 6.7/8.4) |
| Integration | DAL, indexers, subscribers, handlers against the fake ActiveCampaign | `phpunit --testsuite Integration` (in a shop) | every PR, same matrix; nightly on the newest patch releases |
| JS | storefront and administration helpers (`node --test`, at least 80 % lines, branches, functions) | `npm test` | every PR |
| E2E | Playwright: connection wizard, list mapping, dashboard, CMS form, cookie consent, account topics | `bin/e2e-up.sh`, then `npx playwright test` in `tests/E2E` | every PR on 6.7, nightly on 6.6 |
| Lifecycle | install, update, uninstall with and without user data | `bin/lifecycle-smoke.sh` | every PR |
| Performance | full contact sync at volume against the fake in strict rate limit mode | `phpunit --testsuite Performance` with `MVX_PERF_CONTACTS` | nightly (100,000 contacts) and manual |
| Contract | response shapes of the real ActiveCampaign API (sandbox account) | `phpunit --testsuite Contract` with `AC_SANDBOX_URL`, `AC_SANDBOX_KEY` | nightly, only with the secrets |

The default `phpunit` run covers Unit and Integration; Contract and Performance are skipped
without their environment variables.

**Integration tests.** In the test environment (`services_test.php`) the HTTP client of the API
layer is a `MockHttpClient` (service `mvx_active_campaign.http_client`) answered by
`tests/Integration/Connection/FakeActiveCampaign.php`, so tests never reach ActiveCampaign, and the
plugin transports are in-memory (`Resources/config/packages/test`). They need a shop; run them
inside the container. The test bootstrapper installs a separate `shopware_test` database on first run.

```bash
docker compose -p ac67 exec shop bash -c \
  'cd /var/www/html/custom/plugins/MvxActiveCampaign && APP_SECRET=$(openssl rand -hex 32) /var/www/html/vendor/bin/phpunit'
```

(`APP_SECRET` must be at least 256 bits long for the admin API token; the dockware default is shorter.)

`RateLimitConcurrencyTest` (group `timing`) starts five worker processes and takes about 10 seconds;
it does not need a shop and also runs standalone:
`vendor/bin/phpunit tests/Integration/Api/RateLimitConcurrencyTest.php`. It allows for scheduler
delays of a loaded machine (one late request per window); a limiter that shares slots still fails.

**Coverage.** CI measures unit and integration tests together (Shopware 6.7, PHP 8.3, pcov) and
`bin/coverage-gate.php` fails below 80 % line coverage for `src/Api`, `src/Sync` and `src/Mapping`;
other directories and the total are reported in the job summary. The HTML report is the `coverage`
artifact. The gate counts every line the suites execute: the coverage job removes the `#[Covers*]`
attributes from its checkout first, because with them PHPUnit attributes lines only to the listed
classes (December 2026: Api 97.5 %, Sync 85.7 %, Mapping 86.1 %, total 85.0 %; attributed only:
79 %, 46 %, 69 %). Locally, in the shop (pcov or Xdebug), on a scratch copy of the attributes removal:
`phpunit --coverage-clover build/coverage/clover.xml`, then
`php bin/coverage-gate.php build/coverage/clover.xml src/Api=80 src/Sync=80 src/Mapping=80`.

**E2E.** `bin/e2e-up.sh` starts a throwaway dockware shop (`tests/E2E/compose.yaml`, project
`mvxe2e`) with the plugin built by `shopware-cli` (the zip, as shipped), the test-only support
plugin `tests/E2E/support/MvxActiveCampaignE2e` and the fake ActiveCampaign as an HTTP server
(`tests/E2E/fake-ac/router.php`, the same fake as the integration tests). The support plugin sends
every request for `*.api-us1.com`, `*.activehosted.com` and `trackcmp.net` to the fake; it must never
be installed in a real shop. The browser's ActiveCampaign scripts are stubbed by Playwright.

```bash
bin/e2e-up.sh                                   # 6.7 on http://localhost:8167, fake on :8168
(cd tests/E2E && npm ci && npx playwright install chromium && npx playwright test)
bin/e2e-down.sh                                 # removes the containers and volumes
SHOPWARE_VERSION=6.6.10.32 bin/e2e-up.sh        # the same on 6.6
```

The script also sets a 64-character `APP_SECRET` and `APP_ENV=prod`, points the storefront domain at
the port and starts a message worker. In CI, failures keep the Playwright trace, video and screenshot
(artifact `playwright-<version>`); a test is retried once.

**Performance.** `tests/Performance/ContactSyncLoadTest.php` seeds customers with SQL, reindexes and
runs the plugin queues with the production rate limiter intervals against the fake in strict mode (a
sixth request within one second counts as a violation and is answered with 429). It asserts no
violation and every contact synced, writes the metrics to `build/perf.json` and fails at more than
1.5 times a budget of `tests/Performance/Budgets.php` (per 1,000 contacts):

```bash
MVX_PERF_CONTACTS=10000 MVX_TEST_RATE_LIMIT_DEFAULT_MS=250 MVX_TEST_RATE_LIMIT_BULK_MULTI_MS=600 \
  MVX_TEST_RATE_LIMIT_BULK_SINGLE_MS=3000 /var/www/html/vendor/bin/phpunit --testsuite Performance
```

The time is dominated by the rate limiter: 250 contacts per bulk import, imports 600 ms apart, so
100,000 contacts take about 7 minutes (10,001 contacts: 43 s, 102 requests, 0 violations). `IndexerPerformanceTest` (`MVX_PERF_CUSTOMERS`)
and the 5,000-product `ProductCatalogLoadTest` remain in the Integration suite.

**Contract.** `tests/Contract/Shapes.php` lists the keys and types the plugin reads from each
endpoint. The nightly job checks them against a sandbox account (repository secrets `AC_SANDBOX_URL`
and `AC_SANDBOX_KEY`; without them the job is skipped), and `ContractShapesTest` checks the recorded
fixtures and the fake against the same shapes on every PR. Test objects are named
`mvx-contract-<run id>` and deleted; leftovers older than a day are swept. A failing run opens (or
comments on) one issue labelled `contract-regression`; a green run closes it. With
`AC_CONTRACT_RECORD=1` the responses are written to `build/contract/`.

### Lifecycle smoke test

Installs, updates, uninstalls with and without "keep user data" and asserts that a full uninstall
leaves no configuration, scheduled tasks, migrations, queued messages or tables behind:

```bash
docker compose -p ac67 exec shop bash -c 'cd /var/www/html && custom/plugins/MvxActiveCampaign/bin/lifecycle-smoke.sh'
```

### Validate, build and zip

```bash
shopware-cli extension validate --full .                        # highest supported Shopware version
shopware-cli extension validate --full --check-against lowest .
shopware-cli extension build .
shopware-cli extension zip . --git-commit HEAD --output-directory build
```

Built assets (`src/Resources/public`, `src/Resources/app/*/dist`) are not committed; CI builds them.

### Adding database tables

1. Create the table in a migration under `src/Migration` with the prefix `activecampaign_`.
2. Add the table name to `Lifecycle\Uninstall\PluginTables::ALL` (child tables first).
3. Add a `Privacy\Erasure\LocalDataEraserInterface` (and a `Privacy\Export\SubjectDataProviderInterface`)
   for tables with personal data, or list the table in `Privacy\NoPersonalData`.

`PluginTablesTest` fails when a table created by a migration is missing from that list.

### Adding uninstall cleanup

Implement `Lifecycle\Uninstall\UninstallCleanerInterface` and register the cleaner in
`UninstallCleanerFactory::create()`. Cleaners must only use public core services, because the plugin
is already deactivated during uninstall. Remote cleaners (ActiveCampaign API) use a priority of at
least `UninstallCleanerInterface::REMOTE_PRIORITY`, fail softly and also run with "keep user data"
(`UninstallCleanerFactory::remote()`); local cleaners use 0 or lower.

### CI

GitHub Actions:

- `ci.yml` (every push and PR): ECS, PHPStan and unit tests and the integration tests with the
  lifecycle smoke test on Shopware 6.6 and 6.7 with PHP 8.2 and 8.3 (plus 6.7 with PHP 8.4), the
  coverage gate, ESLint/Stylelint and JS tests, `shopware-cli extension validate --full` against the
  lowest and highest supported version, E2E on 6.7 (`e2e.yml`) and a zip artifact. Make these jobs
  required checks of the main branch (branch protection).
- `nightly.yml` (02:00 UTC and on demand): integration tests on the newest 6.6 and 6.7 patch
  releases, E2E on 6.6, the performance suite with 100,000 contacts and the contract test.
- `release.yml`: pushing a tag `v*` publishes a release zip.

### Commit messages

Short imperative English sentences ("Add status command"), no prefixes and no trailers.
