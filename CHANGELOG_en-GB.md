# 0.30.0

* Migration from another integration (connection tab *Sync*, *Migration from another integration*; commands `mvx-active-campaign:migration:*`): detects the DeepData connections, contacts and contact fields that Mothership, Automation People or another integration left in ActiveCampaign
* Dry run report before any change: matched, new, conflicting records and records only in ActiveCampaign for contacts and orders (by e-mail address, order id or order number), filterable and exported as CSV or JSON; it runs in pages on the bulk queue and continues where it stopped
* Apply after confirmation (only a dry run younger than 24 hours): take over the old DeepData connection with its history, or keep both and skip the orders already in the old one, or contacts and fields only; the next synchronisation updates the linked contacts and orders instead of creating duplicates, orders keep their old external id
* Fields of the previous integration (e.g. last order date, total spent) are kept and fed by the plugin, so automations based on them keep working
* Nothing is deleted or changed in ActiveCampaign by the migration; an adopted DeepData connection and its orders are never deleted by the plugin; the wizard warns when the previous integration still writes

# 0.29.0

* Phone numbers go to ActiveCampaign in international format (E.164, e.g. `+48600123456`): national numbers get the calling code of the address's country (about 60 countries; libphonenumber when installed), numbers that cannot be converted are no longer sent
* SMS and WhatsApp consents, separate from the e-mail consent (off by default; connection tab *Contacts and lists*): checkboxes with phone field at registration, checkout, on the account page *Newsletter topics*, in CMS forms and through the Store API (`/store-api/mvx-active-campaign/channel-consents`)
* The consent goes to ActiveCampaign as contact fields `SW_SMS_CONSENT` / `SW_WHATSAPP_CONSENT` (`granted` and date) and tags `sw-sms-consent` / `sw-whatsapp-consent`; contacts without consent never get the flag; optional, experimental SMS list
* Withdrawals in the account, the Store API or ActiveCampaign (SMS list unsubscribe, emptied field) are synced at once; a consent given in ActiveCampaign is never taken over
* Proof per sales channel and address (time, source, text and its hash, phone, IP hash, history), kept after the customer is deleted, erased and exported with the person; the consents need phone numbers to be sent (data minimisation)

# 0.28.0

* Product alerts (module `productAlerts`): "Notify me" on product pages (below the buy button), as CMS element *Product alert (notify me)* and through the Store API; shoppers ask to be told when a product is back in stock or its price drops
* Shopware detects the change (orders, administration, imports and APIs) and ActiveCampaign sends the e-mail: the contact gets the fields `SW_ALERT_*` (product name, URL, image, prices, currency, type, unsubscribe link) and then the event `back_in_stock` or `price_drop`, which starts your automation
* No spam on stock that flips between 0 and 1: a settle time (10 minutes) and a cooldown (24 hours); every alert is sent once; a second alert of the same contact waits 30 minutes; large fan-outs use the bulk lane
* Price drops from a threshold (10 %) below the price at subscription or below a target price; optionally wishlists of customers with newsletter consent, where small cuts add up
* Consent per connection: notification only (default; the contact joins a dedicated notification list, no marketing list), optional or required newsletter checkbox; guests confirm by e-mail (new mail template and flow), honeypot, captcha and rate limits
* Settings per connection in the new tab *Notifications*, an alert list with filters and the most wanted products in the administration; customers manage their alerts in the account
* Privacy: alerts expire after 90 days, are erased and exported with the person; anonymising a contact also empties the alert fields

# 0.27.0

* Coupon codes (module `coupons`): coupon campaigns link a Shopware promotion with individual codes to an ActiveCampaign field (`SW_COUPON_<KEY>`); every contact gets one unique code per campaign, written into the field for automation e-mails (`%SW_COUPON_<KEY>%`)
* Codes are given by CMS forms (before the contact enters the form's automation), the Flow Builder action "ActiveCampaign: give coupon code", the webhook action of an ActiveCampaign automation (new endpoint `/api/mvx-active-campaign/coupon/...`) and `mvx-active-campaign:coupons:issue`; a contact keeps its code and only gets a new one when the old one was used, deleted or expired
* Code pools are refilled automatically below a low watermark (task every 15 minutes, optional maximum); exhausted or broken campaigns are shown in the administration and in the health check; optional validity per code in days
* A used code marks the assignment as redeemed, tags the contact (`coupon-redeemed-<key>`) and can send the tracked event `coupon_redeemed`; orders created in the administration do not count
* Privacy: assignments store only a keyed e-mail hash, are erased and exported with the person; anonymising a contact also blanks the coupon fields
* Commands `mvx-active-campaign:coupons:issue`, `coupons:refill` and `coupons:status`
* Fix: a queued creation of default field mappings for a connection deleted in the meantime is skipped instead of retried
* Fix: changing a connection, its sales channels or the plugin configuration clears the plugin's storefront pages from the HTTP cache, so tracking and form settings apply at once

# 0.26.0

* Documentation: user guide in English, German and Polish (installation, connection, every module, privacy, monitoring, troubleshooting, FAQ, uninstall) under `docs/user-guide`; developer documentation (architecture, module reference, extension points, Store API, commands, development and release) under `docs/developer`; the README is now a short overview
* Shopware Store preparation under `docs/store`: listing texts in English and German with a feature table, screenshot list, video storyboard, review checklist, draft 1.0.0 changelog and release checklist
* Store screenshots generated by a Playwright script against the E2E shop (`npm run screenshots` in `tests/E2E`)
* Tests: installing and activating the plugin calls no external service; with no connection the storefront, registration, checkout and administration work and nothing reaches ActiveCampaign
* Release workflow: manual dry run (zip as a workflow artifact, nothing published), checks that the tag matches the version and that both changelogs have the entry, Store compliance validation and a zip content check
* The conversion hint in the administration points to the user guide

# 0.24.0

* Commands: `mvx-active-campaign:sync:full` (resync runs per connection, sales channel and type; `--force`, `--dry-run`, `--wait`), `mvx-active-campaign:sync:retry-failed`, `mvx-active-campaign:metadata:refresh` (runs now, `--queue` for a worker) and `mvx-active-campaign:health`; aliases `mvx-active-campaign:connection:test` (now also tests stored credentials with `--connection` or `--all`) and `mvx-active-campaign:webhooks:register`; every command has help with examples and exit codes, most have `--format=json`
* `mvx-active-campaign:status` shows per connection the status, last test, failing since, sync counts per type (pending, synced, failed, given up, skipped), the latest resync run, the queues with the age of the oldest message and a health line
* Health check (command and `GET /api/_action/mvx-active-campaign/health`, 503 when critical): invalid credentials, unreachable accounts, failed and given-up records, age of the oldest queued message; monitoring exit codes 0–3 for Nagios, Icinga and cron
* Outage alerts: a connection failing longer than `healthAlertMinutes` (default 30) creates a notification in the administration and a critical log entry, once; another notification when it works again (task `health_check`, every 5 minutes)
* `privacy:erase`, `cleanup-remote` and `sync:full --force` ask for confirmation in interactive mode; `--no-interaction` (or `--force`) skips it
* README: command reference, Monolog routing (rotating file, e-mail on critical entries) and monitoring examples

# 0.23.0

* Customer preferences: list mappings get "Customer can manage", "Offer at signup", a position and a label and description per language; customers choose their newsletter topics on the new account page *Newsletter topics* (menu entry in the account sidebar and the header account menu), headless shops through `GET`/`PATCH /store-api/mvx-active-campaign/preferences`
* Unsubscribing from one list always wins for that list; subscribing to a list that needs consent starts Shopware's newsletter double opt-in when the customer has no consent yet; "Unsubscribe from all" withdraws the newsletter consent; the page reads local data only (no ActiveCampaign call)
* Consent checkbox with list choice at registration and checkout (lists offered at signup); headless shops send `mvxActiveCampaign: {consent, lists}` with `/store-api/account/register` and `/store-api/checkout/order`; only the chosen lists are stored
* Changed webhook behaviour: an unsubscribe in ActiveCampaign from a list the customer can manage records a list preference and no longer withdraws the whole newsletter consent; other lists behave as before
* Store API: `POST /store-api/mvx-active-campaign/track-event` (custom events) and `GET /store-api/mvx-active-campaign/tracking/identity` (site tracking identity) for headless shops; `src/Resources/Schema/StoreApi/openapi.json` documents every Store API route of the plugin in Shopware's `/store-api/_info/openapi3.json`
* Privacy: list preferences (`activecampaign_list_preference`) are erased and exported with the person; new consent type `list_preference`

# 0.22.0

* Custom objects (module `customObjects`, Enterprise plans): wishlist items and product reviews of registered customers become ActiveCampaign custom object records related to the customer's contact, upserted by external id (= Shopware id); switch the types on in the new connection tab "Custom objects"
* The plugin creates one private schema per type (`shopware-wishlist-item`, `shopware-product-review`), adopts an existing schema with the same slug and upgrades schemas add-only; it never deletes schemas or records it did not create; "Create or update schemas" in the tab; existing wishlists and reviews are sent once the schema is ready
* Deleting a wishlist item, wishlist, product, customer or review deletes the record by external id
* A plan without custom objects (HTTP 402/403) is shown in the tab and pauses the module without queue errors; the API key is not marked as invalid
* Privacy: "forget me" deletes the person's custom object records (modes delete and anonymize), the export lists them; new extension point `Privacy\Erasure\RemoteErasureStepInterface`
* Extension point `CustomObject\Type\CustomObjectTypeInterface` to add fields to a type
* Subscriptions, reservations and a generic mapper for any entity are not part of this release

# 0.21.0

* Privacy (GDPR): new delete mode `anonymize` next to `delete` (default) and `keep`: the contact and the e-commerce customer get a placeholder address (`erased-<hash>@anonymized.invalid`), names, phone and mapped fields are emptied and lists unsubscribed, orders stay for the statistics; with `delete` the e-commerce orders of a deleted customer are deleted too
* Erasure list: deleted and anonymised addresses are kept as a keyed hash per connection (`activecampaign_erasure`), so later order changes, guest records or resyncs never re-create the person (skip code `erased`); a new account or a new newsletter consent after the erasure starts a new relationship
* "Erase ActiveCampaign data" for a customer who stays in Shopware (privacy card in the customer's ActiveCampaign tab, console command `mvx-active-campaign:privacy:erase`, admin API): queues the remote steps of the chosen mode, removes the person from every plugin table and reduces form submissions to the consent proof
* Data export (right of access): one JSON file with the consents, every local row and the live ActiveCampaign data of the customer (partial on API errors)
* Data minimisation per connection: switch off first/last name, phone and the identification of logged-in visitors in site tracking
* Retention card "Privacy and retention" in the plugin configuration: event log, form values, failed webhook events (new), cart history (new), sync error messages (new, 90 days) and unlinked remote contacts (new, 180 days), cleaned daily
* Every record of the `activecampaign` log channel is masked (e-mail, phone, names, addresses, secrets), also in the shop's log files
* Revoking the tracking consent switches an already loaded tracking script off and deletes the ActiveCampaign cookies; the CMP bridge event accepts `forms` for embedded forms
* Headless consent: Store API route `/store-api/mvx-active-campaign/tracking-consent` stores the visitor's decision in the context token
* Additional permission "ActiveCampaign privacy" for the privacy card, export and erasure; new log category "Privacy" for audited erasures and exports
* New document `docs/privacy.md`: data flows, sub-processor, consents, cookies, retention, procedures and a record of processing template

# 0.20.0

* ActiveCampaign reports under *Marketing > ActiveCampaign > Reports* (linked from the dashboard): campaigns sent in a date range (recipients, open, click and unsubscribe rates, bounces; lifetime totals per campaign), automations (status, entered, exited, still in the automation), goals with their automation and conversions (shown as unavailable on plans without them), and an e-commerce tab with the revenue recorded in ActiveCampaign (7/30/90/365 days, not attributed), the revenue attributed by campaign code, orders, average order value, revenue per day, revenue per campaign and the top products of attributed orders
* Reports read only a local snapshot: a scheduled task (every six hours) and the "Refresh data" button queue a refresh on the bulk lane with at most 25 ActiveCampaign requests per connection; a run is skipped during a rate limit pause or when the bulk queue holds more than 1 000 messages
* Attribution by campaign code: orders whose campaign or affiliate code starts with the new setting `reportAttributionPrefix` (default `ac`) count as attributed; `ac-<campaign id>` links an order to a campaign
* Shopware dashboard card with the revenue recorded in ActiveCampaign in the last 30 days and, when orders match, the attributed revenue; shown to users with the ActiveCampaign viewer role and `order:read`
* Reports use the existing `activecampaign` roles: viewers read the reports, the e-commerce tab and the dashboard card also need `order:read`, the refresh needs the editor role

# 0.19.0

* Administration module under *Marketing > ActiveCampaign* (still reachable from *Settings > Extensions*): a dashboard per connection with status, sync counts and last sync per type, retrying and given-up failures, the last errors, rate limit pause and 429s of the last 24 hours, webhook and tracking setup, pending resync prompts and the latest resync run, the depth of the live, bulk and failed queues, quick actions (retry failed, resync) and a refresh every 30 seconds; the previous overview is the "Maintenance" page
* Sync records page: every sync state row with filters (connection, type, record, status, given up, error code, date range), retry and resend of selected rows and a detail with the error, attempts, references and the payload as it would be built now (sent payloads are not stored)
* Per-connection resync per type and sales channel (optionally sending everything again) with progress; started automatically when a connection is switched on, a module is switched on, a sales channel is assigned or the credentials work again; mapping, tag rule and catalog changes still ask first
* Event log page: warnings, errors and audited actions of the `activecampaign` log channel (without payloads, redacted) with filters and search, pruned after `logRetentionDays` (default 30)
* A connection whose API key ActiveCampaign rejects during sync (401/403) is marked "Invalid API key" until the next successful test
* Connection page split into tabs (General, Contacts and lists, E-commerce and CRM, Tracking and webhooks, Forms and events, Sync) and a list mapping editor
* ActiveCampaign tab in the customer detail (contact, tags, lists, automations, lead score, recent activity, link to ActiveCampaign, "Sync now") and in the order detail (e-commerce order and deal state, links, "Sync now"); a sync status column in the customer and order lists
* Privileges: one key `activecampaign` under Marketing with the roles viewer, editor, creator and deleter; existing roles are migrated from the previous settings keys

# 0.18.0

* CRM (module `crm`, off by default, needs a plan with deals): B2B orders (company set; option all orders, optional minimum net amount in the default currency) become deals in a chosen pipeline with value, currency, owner, contact and account; ordered stage rules map order, payment and delivery states to stages and won/lost, and a deal is only moved when the mapped stage changes, so manual moves in ActiveCampaign stay; the company of a B2B customer becomes one account per company (VAT id or name, created once) with every customer linked as a contact; the order comment becomes a deal note; orders at or above a net amount get one follow-up task for a chosen user; custom fields of accounts and deals through field mappings (with order values for deals); a CRM card on the connection page with "Create pipeline 'Shopware Orders'"; Flow Builder actions create deal, add deal note and create deal task; the deal update webhook dispatches an event with the order; deals are never deleted by the plugin

# 0.17.0

* Rule Builder conditions on ActiveCampaign data (module `ruleBuilder`): "ActiveCampaign tag" (is one of / is none of tag names, has no tags), "ActiveCampaign list" (active or unsubscribed on lists of a connection), "ActiveCampaign bounce" (any, hard or soft) and "ActiveCampaign score" (a chosen score of a connection compared with a number), for customers and guests in promotions, prices, shipping, payment and flows; conditions only read data stored by webhooks, an hourly pull of the referenced tags and lists and a refresh after each login, never call ActiveCampaign during the evaluation and load the data with one query only when a rule uses them; a tag webhook changes the result on the next cart request without a new login; rules with ActiveCampaign conditions cannot be used for tag rules

# 0.16.0

* Flow Builder: an action group "ActiveCampaign" with the actions add tags, remove tags, subscribe to list, unsubscribe from list, add to automation, remove from automation, track event and set contact field, usable on every trigger with a customer or an order (guests included); one modal per action with the lists, automations and fields of the chosen connection (cached, with a refresh button and inactive automations marked) and validation in the modal and on every write; actions only queue a message and never stop the other actions of a flow, the worker performs the call after a short delay (so the contact sync runs first) with retries; list subscriptions and tracked events need the customer's newsletter consent unless the merchant declares another legal basis in the action; tags and lists set by flows are not managed by tag rules or list mappings
* Flow Builder triggers from ActiveCampaign webhooks: contact unsubscribed, contact subscribed, tag added, tag removed and deal updated (with the CRM module), each with the customer, list, tag or deal values, mails to the customer and the ActiveCampaign contact for the plugin's actions

# 0.15.0

* CMS forms: a block category "ActiveCampaign" in the Shopping Experiences with the elements "ActiveCampaign form" (native: fields from the standard contact fields and the ActiveCampaign custom fields with their options, a list, tags created on demand, an automation, a consent checkbox, translatable title, button and success texts, visibility for everyone, guests or visitors who are not subscribed), "ActiveCampaign newsletter sign-up" (e-mail, optional first name and a list) and "ActiveCampaign form (embed)" (a form designed in ActiveCampaign, loaded only after the visitor allows the new cookie "ActiveCampaign forms", with a placeholder before), plus ready blocks including text, image and form; native forms work without ActiveCampaign's script and in headless shops through the Store API route `POST /store-api/mvx-active-campaign/form/{slotId}`, read lists, tags and the automation only from the element on the server, validate every field (errors at the fields), use Shopware's captcha, a honeypot and rate limits, store the submit and send it through the queue; with double opt-in (connection mode "Shopware") a new editable mail template and flow send a confirmation link and nothing reaches ActiveCampaign before the confirmation; logged-in customers get their name and e-mail prefilled without customer data in cached pages; submissions keep the consent proof and blank the personal values after a configurable number of days (default 30)
* Shopware contact form: a new connection switch (off by default) sends contact form requests to ActiveCampaign as a contact with a tag, without a list subscription

# 0.14.0

* Webhooks (two-way sync): every connection registers one ActiveCampaign webhook (sources contact, ActiveCampaign user and automations, never API, so the plugin's own writes do not come back) whose URL carries a random token per connection and whose deliveries are signed; the public endpoint answers within milliseconds (202) and stores every delivery once in an inbox (a repeated delivery is ignored), the queue then applies it: unsubscribes from consent lists unsubscribe the newsletter recipients, subscribes from the contact itself (configurable) subscribe them again, an unsubscribe from a list without consent requirement keeps the list inactive until consent is granted again, contact mappings with the new directions "in" and "both" write first name, last name, title, birthday and customer custom fields back, tags and bounces are recorded per contact (customer extension for Rule Builder), and nothing is sent back to ActiveCampaign; wrong tokens get 403 and are logged; the webhook is created, updated and removed with the connection, its modules and the base URL, deleted when the connection is deleted or the plugin is uninstalled (also with "keep user data"), and can be refreshed or removed with the commands `mvx-active-campaign:webhooks:refresh` and `mvx-active-campaign:cleanup-remote`; the connection page has a webhooks card with status, events of the last 24 hours, token rotation and the consent options

# 0.13.0

* Site and event tracking: a cookie group "ActiveCampaign" (only listed where tracking is on) gates everything; without consent no ActiveCampaign script is loaded and no event is sent, consent given in Shopware's cookie manager or through a CMP bridge event starts tracking without a reload; the ActiveCampaign site tracking script identifies logged-in customers; product and category views, searches, add to cart, wishlist, reviews, checkout started, login and order placed are sent server side to event tracking (only for customers and guests with an e-mail address, switchable per event, no personal data in the event data), custom events from an allowlist per connection can be tracked from the storefront, and the account setup switches site and event tracking on, whitelists the domains of all sales channels (never removes any) and registers the event names; conversions need one manual trigger in ActiveCampaign (see README)

# 0.12.0

* Product catalog: active, visible products of the connected sales channels (variants as separate products) are sent to ActiveCampaign's Ecommerce product catalog with name, description, SKU, EAN, brand, categories, tags, images, SEO URL, price and currency of a configurable catalog sales channel, sale flag and stock status; price, stock and visibility changes update only the changed products, products that are deactivated, no longer visible, outside the category filter or deleted are hidden, products are sent in batches of 50 per request (a failing product is isolated, rate limits are requeued), and the connection page has a catalog card with the channel, a category filter, "only available products", the sync counts and a resync button

# 0.11.0

* E-commerce (DeepData): customers and orders are sent to ActiveCampaign's e-commerce API per connection, with amounts in the order's currency (tax, shipping, discounts with their promotions), products with SKU, category, image, URL, price and quantity, shipping method, order number and order link; payments, shipments, cancellations and refunds update the order (cancelled and refunded orders keep their products with amounts 0, or are deleted), historical orders are imported from the administration within a configurable window without starting automations, and deleted orders and customers are deleted in ActiveCampaign
* Abandoned carts: carts of customers with an e-mail address are captured without calling ActiveCampaign, sent as abandoned carts after a configurable delay (by default only with marketing consent), converted into the order when it is placed (a later cart gets its own checkout id), and come with a signed recovery link that restores the products in the cart's language and currency without logging anybody in

# 0.10.0

* Tags and tagging rules: Rule Builder rules add or remove ActiveCampaign tags per connection, evaluated per customer without a cart (cart conditions are flagged), with a configurable prefix (default `shopware:`, may be empty), event tags for registration, first order and newsletter subscription, default tags, unknown rule results that keep the tags, manual tags in ActiveCampaign that are never removed, tag creation without duplicates, a tags page with the ActiveCampaign tags, the tag rules in the rule's assignments, a re-check prompt after changes and a daily re-check of time-based rules

# 0.9.0

* Custom fields and field mapping: Shopware values (customer, default addresses, customer group, sales channel, language, storefront and cart URLs, custom fields of customers and addresses, order statistics) are mapped to ActiveCampaign contact fields per connection with transformations (date format, lower and upper case, trim, truncate, value map, yes/no text, fallback, join) and the format of the field type, ActiveCampaign fields with options and list relations are created from the administration without duplicates, missing select options are added, a preview shows exactly the payload that is sent, default mappings are created for new connections, and a mapping change offers to synchronise the contacts again

# 0.8.0

* Contacts and lists: customers and newsletter recipients are synchronised as ActiveCampaign contacts (one contact per e-mail address) with their list statuses from the list mappings per sales channel, language and customer group, newsletter consent from Shopware's double opt-in (no list before the confirmation, unsubscribed on opt-out), list mappings that may add customers without consent only when explicitly allowed, e-mail changes that update the contact or merge it into the owner of the new address, optional guest contacts without lists, a note with the customer link, deletion of the contact when its last Shopware record is deleted, historical import through the bulk import and a contact import card with failed rows and retry in the administration

# 0.7.0

* Business events: customer registration, customer group decisions, newsletter subscription, confirmation and unsubscription, order placed and order, payment and delivery state changes queue the affected records right away on the live lane without duplicate messages, each event can be switched off per connection, and the ActiveCampaign ids of deleted records are captured before the delete

# 0.6.0

* Entity indexers for contacts, orders and products: changed records are queued with one message per real change and none for unchanged saves, drafts or disabled channels, imports and the Sync API are indexed in batches on the bulk lane, full historical synchronisation with `dal:refresh:index` and from the administration, customer order statistics for payloads
* Sync state dates are stored in UTC regardless of the PHP and database time zone

# 0.5.0

* Queue and sync engine: own Messenger transports for live and bulk syncs, debounced and coalesced changes, payload builders and writers per record type with an event to change payloads, retries with backoff by a scheduled task, bulk import lane, metadata refresh and pruning tasks, and removal of queued messages on uninstall

# 0.4.0

* Sync data model: sync state per record, connection and ActiveCampaign object with change detection by payload hash, field, list and tag mappings per connection, and the sync state of customers, newsletter recipients, orders and products in the Admin API

# 0.3.0

* ActiveCampaign connections per sales channel: several accounts, encrypted API keys, connection test on save, DeepData connection, module switches and removal of the ActiveCampaign data on delete

# 0.2.0

* ActiveCampaign API client: v3 REST and Ecom GraphQL, shared rate limiter, retries, typed errors, masked logging and connection test

# 0.1.0

* Initial plugin skeleton: lifecycle with full uninstall cleanup, module feature flags, status page and CI
