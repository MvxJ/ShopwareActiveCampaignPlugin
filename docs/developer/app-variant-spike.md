# Spike: App variant for Shopware Cloud (SaaS)

Decision document for the question whether the integration should also ship as a Shopware **App**,
which is the only extension type Shopware Cloud (SaaS) runs. It lists what an App can and cannot do
compared with the plugin, what it costs to build and run, and a go/no-go recommendation.

- **Status**: research done, proof of concept built and run once (see [Proof of concept](#proof-of-concept)).
- **Pinned to**: Shopware 6.7 (proof of concept on 6.7.17.0), as of **2026-12-15**. App capabilities change
  with every minor release (for example the webhook outbox, see [Platform constraints](#app-platform-constraints));
  check the linked pages again before acting on this document.
- **Sources**: every feasibility claim links an official page (developer.shopware.com, docs.shopware.com,
  github.com/shopware). Claims that no official page states explicitly are marked **(unverified)**.

## Summary and recommendation

- **Feasibility**: an App can reach most of the plugin's features, but almost none of them run inside
  the shop. 20 of 25 capabilities need an external app server that we host (class B), 2 work with the
  App alone (class A), and 3 are not feasible or only in a reduced form (class C): abandoned carts of
  the full cart lifecycle, CMS forms with server-side data, and tags from Rule Builder rules.
- **Cost**: about 3 to 4 months of development for near parity (Phase 0 to 3), or about 5 to 7 weeks for
  an MVP that matches what the two competing Apps offer today. Running it adds hosting (estimated
  EUR 80 to 300 a month at the start), monitoring, on-call and our role as a data processor.
- **Recommendation: conditional GO for Phase 0 and the MVP, otherwise NO-GO now.** Build it only if
  the owner confirms the business inputs in [Owner decisions](#owner-decisions) (demand from Cloud
  merchants, a price that covers hosting, someone who owns hosting and on-call, the processor role).
  Without them the plugin stays self-hosted/PaaS only and this document is the reference for a later
  decision. Reuse: a shared Composer library with the `Api` layer first, not a fork
  ([Reuse strategy](#reuse-strategy)).

## App platform constraints

| Constraint | Consequence for us | Source |
|---|---|---|
| Shopware Cloud runs only Apps; Apps do not run inside the Shopware process and cannot ship PHP | No DAL, entity indexers, subscribers, Messenger handlers, scheduled tasks, decorators or controllers in the shop. Every use case that does more than templating moves to our server | [Extensions concept](https://developer.shopware.com/docs/concepts/extensions/), [Apps concept](https://developer.shopware.com/docs/concepts/extensions/apps-concept.html), [SaaS](https://developer.shopware.com/docs/products/saas.html) |
| Communication is HTTP only: registration handshake with HMAC signatures, a per-shop secret and Admin API credentials (OAuth client credentials) | The server stores one secret and one API client per shop (tenant) | [App registration](https://developer.shopware.com/docs/guides/plugins/apps/lifecycle/app-registration-setup.html) |
| Webhooks are asynchronous and carry the entity IDs; three retries, then the error count rises; after 10 errors the webhook is disabled until the merchant re-enables it. With the admin worker delivery is fire and forget | We cannot rely on every change arriving. A periodic reconciliation (paging the Admin API) is required, not optional | [Webhooks](https://developer.shopware.com/docs/guides/plugins/apps/webhook.html) |
| An outbox with ordered retries (5 s to 4 h) is planned behind the feature flag `WEBHOOKS_REWORK`, off by default | Would remove much of the reconciliation work once it is on in Cloud | [ADR webhook outbox](https://developer.shopware.com/docs/resources/references/adr/2026-04-14-webhook-outbox-transport.html) |
| Webhook events: app lifecycle, `checkout.order.placed`, customer register/login/logout/deleted, double opt-in events, `{entity}.written`/`.deleted`. **No cart event** | Abandoned carts (especially of guests) are not visible to the server | [Webhook events reference](https://developer.shopware.com/docs/resources/references/app-reference/webhook-events-reference.html) |
| Permissions per entity in the manifest, accepted by the merchant at install | Admin API calls and webhook payloads are limited to what we declare; the PoC confirmed a 403 on an undeclared entity | [Manifest reference](https://developer.shopware.com/docs/resources/references/app-reference/manifest-reference.html) |
| Administration: iframe modules, action buttons, tabs, cards, notifications and data repositories through the Meteor Admin SDK | The Vue module and `sw-*` overrides are rewritten as an iframe app served by our server | [Custom modules](https://developer.shopware.com/docs/guides/plugins/apps/administration/add-custom-modules.html), [Action buttons](https://developer.shopware.com/docs/guides/plugins/apps/administration/add-custom-action-button.html), [Admin Extension SDK](https://developer.shopware.com/resources/admin-extension-sdk/) |
| App Scripts: sandboxed Twig for cart, rule conditions, page-loaded hooks and custom endpoints (`api-*`, `store-api-*`, `storefront-*`, cacheable) | In-shop logic is possible, but scripts cannot call external HTTP services **(unverified: no service for it is documented)** | [App Scripts](https://developer.shopware.com/docs/guides/plugins/apps/app-scripts/), [Script hooks reference](https://developer.shopware.com/docs/resources/references/app-reference/script-reference/script-hooks-reference.html), [Custom endpoints](https://developer.shopware.com/docs/guides/plugins/apps/app-scripts/custom-endpoints.html) |
| Rule Builder: custom conditions as App Scripts returning a boolean | Conditions can only read data stored in the shop (custom fields, custom entities) | [Custom rule conditions](https://developer.shopware.com/docs/guides/plugins/apps/rule-builder/add-custom-rule-conditions.html) |
| Flow Builder: flow actions call our URL with a templated body; custom flow triggers fired by `POST /api/_action/trigger-event/{eventName}` | Actions and webhook triggers are portable, executed on our server | [Flow actions](https://developer.shopware.com/docs/guides/plugins/apps/flow-builder/add-custom-flow-actions-from-app-system.html), [Flow triggers](https://developer.shopware.com/docs/guides/plugins/apps/flow-builder/add-custom-flow-triggers-from-app-system.html) |
| CMS: `cms.xml` blocks can only use the elements shipped by Shopware; custom elements through the Admin SDK with a storefront template that reads the element config; no server-side data resolver for apps **(unverified as an explicit statement)** | CMS forms lose their resolver (remote field metadata, form definitions) | [CMS blocks](https://developer.shopware.com/docs/guides/plugins/apps/content/cms/add-custom-cms-blocks.html), [CMS element via Admin SDK](https://developer.shopware.com/docs/guides/plugins/apps/administration/add-cms-element-via-admin-sdk.html) |
| Custom entities (`custom_entity_`/`ce_`), Admin API and script access, optional Store API fields; no indexers or DAL events into code | Rule data and form state can live in the shop, written by our server | [Custom entities](https://developer.shopware.com/docs/guides/plugins/apps/custom-data/custom-entities.html) |
| Storefront: Twig, JS, SCSS, assets; cookies in the manifest (`<cookies>`, standard groups reusable) | Tracking and consent port well | [Storefront in apps](https://developer.shopware.com/docs/guides/plugins/apps/storefront/), [Cookies with apps](https://developer.shopware.com/docs/guides/plugins/apps/storefront/cookies-with-apps.html) |
| In-app purchases (6.6.9.0+) | Paid add-ons (CRM, custom objects) can be sold inside the App | [In-app purchases](https://developer.shopware.com/docs/guides/plugins/apps/in-app-purchases.html) |
| SaaS rate limits: `POST /api/oauth/token` 10 per minute per IP (plus a few others); no general Admin API limit published | One server serving many shops from one IP must cache tokens per shop | [SaaS rate limits](https://docs.shopware.com/en/en/shopware-6-en/saas/rate-limits) |
| SDKs: `shopware/app-php-sdk` (lifecycle, shop resolver, request contexts, response signer, OAuth client) and `shopware/app-bundle` for Symfony (lifecycle routes, webhook events, shop storage) | The server is a Symfony app on these packages, not a framework of our own. Whether the SDKs verify every incoming signature is **unverified** (likely) | [PHP SDK](https://developer.shopware.com/docs/guides/plugins/apps/app-sdks/php/), [Request context](https://developer.shopware.com/docs/guides/plugins/apps/app-sdks/php/03-context.html), [Symfony bundle](https://developer.shopware.com/docs/guides/plugins/apps/app-sdks/symfony-bundle/) |
| Store quality guidelines for apps: configuration per sales channel, failed external requests handled, tested on the oldest and newest supported version | Same bar as the plugin review, plus availability of our server | [App quality guidelines](https://developer.shopware.com/docs/resources/guidelines/testing/store/quality-guidelines-apps/) |
| `shopware-cli extension validate` covers apps (metadata, development secret, no PHP or Twig files outside allowed paths) | The PoC manifest validates with `--store-compliance` | [Validation](https://developer.shopware.com/docs/products/tools/cli/validation.html) |

Whether Cloud merchants can install only Store apps or also upload private apps is **unverified**
(assumed: Store only). The ActiveCampaign rate limit (5 requests per second per account) applies
unchanged: [ActiveCampaign rate limits](https://developers.activecampaign.com/reference/rate-limits).

## Feasibility matrix

Classes: **A** = App alone (manifest, App Scripts, storefront files, custom entities); **B** = needs
our app server (webhooks, Admin API, workers); **C** = not feasible or only in a reduced form.
Effort: S ≤ 2 days, M 3 to 7 days, L 8 to 15 days, for one developer who knows the plugin, on top of
the server foundation (Phase 0/1). Module names follow the [README](../../README.md#features) and
[architecture.md](architecture.md#layers).

| # | Module / capability | Plugin mechanism today | App mechanism | Class | Reuse | Effort |
|---|---|---|---|---|---|---|
| 1 | Connections, encrypted credentials, one account per sales channel | DAL entity `connection`, sodium secrets, resolver | Credentials encrypted on our server per shop and sales channel; settings UI in an iframe module | B | `Api` client, connection test | M |
| 2 | Contacts and lists, newsletter topics, double opt-in consent | Subscribers, indexers, queue lanes, payload hash state | Webhooks `customer.*`, `newsletter_recipient.*`, double opt-in events; payload hash state on our server; reconciliation job pages the Admin API | B | `Api`, payload builders after refactoring | L |
| 3 | SMS and WhatsApp consents (signup, checkout, account, CMS forms) | Storefront Twig, Store API, consent entity | Storefront Twig/JS checkboxes posting to a `store-api-*` script that writes customer custom fields; server syncs on `customer.written` | B | Consent rules, E.164 formatter | M |
| 4 | Field mapping, transformations and preview | Mapping layer on DAL criteria | Mapping config on our server, values read from Admin API JSON; preview in the iframe | B | Transformers (pure functions) after refactoring | L |
| 5 | Tags from Rule Builder rules | Rules evaluated against the customer in the shop | The server cannot evaluate shop rules; only customer tags, groups and fields can be mapped | C | none | n/a |
| 6 | DeepData customers and orders, historical import | Indexers, queue, bulk lane | Webhooks `checkout.order.placed`, `order.written`; import as a paging job on our server | B | `Api` (GraphQL and REST ecom), builders after refactoring | L |
| 7 | Abandoned carts with recovery link (also guests) | Cart events, `cart` table, recovery token | No cart webhook. Only a storefront JS beacon or a `cart` script hook writing to a custom entity, pulled by our server; guest e-mail capture and the recovery link need custom storefront code; timing less precise | C | Cart payload builder | L, risky |
| 8 | Product catalog | Indexer on products | Webhooks `product.written`/`.deleted` plus reconciliation | B | Builders after refactoring | M |
| 9 | Site tracking with cookie consent and CMP bridge | Storefront JS plugin, cookie provider | Storefront JS and Twig, manifest `<cookies>` | A | Storefront JS almost as is | S |
| 10 | Event tracking (cart, wishlist, review, checkout, login events) | Subscribers, server-side event client | Order and login events from webhooks; cart and wishlist events from a storefront beacon to our server | B | `EventTrackingClient` | M |
| 11 | Webhooks from ActiveCampaign (unsubscribes, fields, tags, bounces) | Controller, inbox table, handlers | Endpoint on our server, writes back through the Admin API (needs write permissions) | B | Handlers after refactoring | M |
| 12 | Flow Builder actions | Flow actions in PHP, action queue | `flow.xml` actions calling our server | B | Action logic | M |
| 13 | Flow Builder triggers from ActiveCampaign webhooks | Flow events dispatched in PHP | `flow-events` fired with `trigger-event` from our server | B | Event mapping | S |
| 14 | Rule Builder conditions (tags, lists, bounces, scores) | Conditions reading a customer extension loaded in the context | Rule-condition scripts reading a custom entity or custom fields that our server keeps fresh; no live lookup | B (evaluation in A) | Condition semantics | M |
| 15 | CMS forms (native and embedded) and the newsletter form element | CMS resolvers, form submissions, double opt-in | Embedded ActiveCampaign forms: Admin SDK element plus storefront template (works). Native forms: no resolver, so field metadata is copied into the element config; submissions go to a `storefront-*`/`store-api-*` script or straight to our server | C (reduced) | Validation rules | L |
| 16 | CRM deals, accounts, notes, tasks with stage rules | Subscribers on orders, CRM services | Order webhooks, logic on our server | B | `Api` CRM resources | L |
| 17 | Custom objects (wishlists, reviews) | Indexers, schema provisioning | Webhooks on `customer_wishlist`/`product_review` entities **(unverified: the reference lists a subset of entities)**, records built on our server | B | Schema definitions | L |
| 18 | Coupon codes (unique promotion codes in a contact field) | Promotion individual codes, pool refill task | Admin API writes promotion codes; refill job on our server | B | Pool logic | M |
| 19 | Product alerts (back in stock, price drop) | Storefront form, detection in indexers, fan-out queue | Storefront form posting to our server, detection on `product.written`, events to ActiveCampaign | B | Detection rules | L |
| 20 | Reports and dashboard, health, logs, outage alerts | Admin Vue module, log table, scheduled checks | Iframe module served by our server; alerts by e-mail from the server | B | Report queries on `Api` | M |
| 21 | Migration wizard from another integration | Admin module, DAL reads | Same flow in the iframe; reads the shop through the Admin API | B | Matching logic | M |
| 22 | GDPR export, erasure, retention | Privacy services, subscribers on customer deletion | `customer.deleted` webhook, export from our own store; retention jobs on our server; we hold personal data ourselves | B | Erasure rules | M |
| 23 | Store API routes for headless shops | `src/StoreApi` routes | `store-api-*` script endpoints reading custom entities; anything that calls ActiveCampaign goes through our server | A (reads) / B (writes) | Contracts | M |
| 24 | Console commands, scheduled tasks, two queue lanes | Symfony console, Messenger | Workers and cron on our server; no merchant-side worker needed | B | none | in Phase 0/1 |
| 25 | Install, update, uninstall cleaners | Plugin lifecycle | App lifecycle webhooks (`app.installed`, `app.deleted`, ...) | B | none | S |

Counts: **A: 2** (9, 23 for reads), **B: 20**, **C: 3** (5, 7, 15). Row 14 is counted as B because the
condition data depends on our server.

## Architecture sketch

```
                   manifest, permissions, webhooks (signed), action buttons,
 Shopware Cloud    flow actions, iframe modules (signed query)                App server (ours, EU)
 ┌───────────────┐ ─────────────────────────────────────────────────────►  ┌──────────────────────────────┐
 │ Storefront    │                                                         │ Symfony + shopware/app-bundle │
 │  Twig, JS     │ ◄──────── Admin API (OAuth client per shop) ─────────── │ tenants: shop id, shop secret │
 │  App Scripts  │           reads, custom entities, promotion codes,      │ queue + workers (live, bulk)  │
 │  custom       │           trigger-event                                 │ DB: hash state, mappings, log │
 │  entities     │                                                         │ mvx/activecampaign-core (Api) │
 └──────┬────────┘                                                         └───────────────┬──────────────┘
        │ beacon (tracking, carts, forms) ─────────────────────────────────────────────────►│
                                                                                          ▼
                                                            ActiveCampaign API v3, event tracking,
                                                            webhooks back to the app server
```

The plugin's principle "data goes from the shop straight to ActiveCampaign, no middleware"
([architecture.md](architecture.md#architecture), [privacy.md](../privacy.md#data-flow-shop--activecampaign-no-middleware))
does not hold for the App: our server becomes the middleware.

## Hosting, operations and GDPR

- **Multi-tenancy**: one tenant per shop (shop id and shop secret from the registration), one or more
  ActiveCampaign connections per tenant. Shop secrets and ActiveCampaign API keys encrypted at rest.
- **Queues**: the plugin's two lanes (live, bulk) become queues on our server. The ActiveCampaign limit
  of 5 requests per second applies per ActiveCampaign account, so the limiter is keyed by account, not
  by shop: two shops sharing one account share the budget.
- **Admin API**: tokens cached per shop because of the 10 token requests per minute per IP limit in
  Cloud; reconciliation jobs page the Admin API because webhooks can be lost or disabled after 10
  failures.
- **Operations**: monitoring, alerting and on-call for our server. An outage of our server stops the
  sync for every Cloud customer at once, while a plugin outage affects one shop.
- **GDPR**: we become a processor of the merchants' customer data (today the merchant's shop sends it
  directly; we are not involved). Needed: a data processing agreement, our sub-processor list (hosting,
  database, e-mail), EU hosting, a retention concept for the personal data we store (payload hashes,
  logs, webhook inbox), backups with the same retention, and an App variant of [privacy.md](../privacy.md).
- **Hosting cost (estimate, not quoted)**: at the start (up to ~50 shops) a small EU setup with two
  application/worker instances, a managed MySQL or PostgreSQL and Redis, backups and monitoring:
  about **EUR 80 to 300 a month**. It grows mainly with the number of webhooks and historical imports;
  a few hundred shops are expected to need EUR 300 to 1,000 a month. The larger cost is people:
  on-call and support for a service, which the plugin does not need.

## Reuse strategy

| Option | Pros | Cons |
|---|---|---|
| (a) Shared Composer library `mvx/activecampaign-core` used by the plugin and the app server | One ActiveCampaign client, error model, retry and rate-limit logic; fixes reach both | Library needs its own versioning and release; plugin zip must bundle it (composer is off in the zip build today) |
| (b) Separate product, code copied once | No coupling, fastest start | Two clients drift apart; every ActiveCampaign API fix done twice |

Recommendation: **(a), starting with the `Api` layer only.** `src/Api` (87 files: REST and GraphQL
clients, `Http`, `RateLimit`, `Query`, `Resource`, `EventTracking`, `ConnectionTest`, `Exception`,
`Logging`) imports only Symfony HttpClient, Cache, Lock and PSR interfaces, no Shopware class, so it
can move as is. `Mapping`, `Ecom`, `Sync` and `Contact` depend on the DAL and DBAL; only their payload
builders, transformers and hashing can be shared, after they are put behind ports that take plain
arrays (Admin API JSON on the server, entities in the plugin). That refactoring is done per module in
Phases 2 and 3, not upfront. No extraction is done in this spike.

## Effort and phasing

| Phase | Scope | Effort (one developer) |
|---|---|---|
| 0 | Extract `Api` into the library, plugin uses it, zip still self-contained | 3 to 5 days |
| 1 (MVP) | App server on app-bundle (tenants, queue, reconciliation, CI, deployment), connection, contacts and lists, DeepData orders and customers with historical import, site tracking, basic ActiveCampaign webhooks (unsubscribe, bounce), iframe settings and status page, privacy and DPA | 4 to 6 weeks |
| 2 | Flow actions and triggers, Rule Builder conditions, embedded forms, product catalog, event tracking, field mapping | 3 to 4 weeks |
| 3 | CRM, custom objects, coupon codes, product alerts, reports, migration wizard, abandoned carts (reduced) | 4 to 6 weeks |

Near parity is about 3 to 4 months. The MVP already matches the feature lists of both competitors
(newsletter sync, DeepData customers and orders, tracking, abandoned carts) except abandoned carts.
For comparison, the plugin has about 900 PHP files and 150 administration and storefront sources
built over 30 tasks; the App reuses the ActiveCampaign side and the domain rules but rewrites every
Shopware-facing layer.

**Competitors** (Shopware Store, December 2026; both listed as Cloud compatible, 6.4.0 to 6.7.17):
Mothership, about EUR 40 a month: newsletter sync, DeepData customers and orders, site tracking,
abandoned carts, hosted in Germany
([listing](https://store.shopware.com/en/mothe68888351588m/activecampaign-newsletter-integration.html)).
Automation People, EUR 39 a month or EUR 359 a year: customers, orders and carts for automations
(abandoned cart, win-back), paid add-ons inside the App
([listing](https://store.shopware.com/en/index.php/detail/af566ddbb9467ece844c9f64c842dcd9)).

## Proof of concept

[`spike/app`](../../spike/app/README.md), built in about 2 hours, excluded from the plugin zip and from the
plugin's validation, PHPStan, ECS and autoload.

- `manifest.xml`: registration, permissions (read customer, order, newsletter recipient), webhooks
  `customer.written`, `checkout.order.placed`, `app.deleted`, an action button on the customer detail
  page, an admin module. `shopware-cli extension validate --store-compliance spike/app/MvxActiveCampaignApp`:
  0 problems (the development secret is ignored for the spike).
- `server/index.php`: plain PHP, no dependencies: registration with proof and shop secret, confirmation,
  signature checks for webhooks, the action button (signed response) and the iframe request.
- Run once against a throwaway `dockware/shopware:6.7.17.0` container, removed afterwards:
  registration and confirmation succeeded with verified signatures; the app's Admin API client got a
  token and read customers, and got 403 on an undeclared entity (promotion); a customer change
  produced a signed `customer.written` webhook about 10 seconds later through the message queue.
  Not observed: `app.deleted` on uninstall (no delivery logged), the action button and the iframe
  (need a browser session). The production server would use `shopware/app-bundle` instead.

## Owner decisions

The recommendation turns into GO only with these inputs:

1. **Demand**: how many Cloud merchants asked for it, or would sign a letter of intent? Suggested bar:
   at least 10 qualified leads before Phase 1.
2. **Pricing**: a monthly price for the App (competitors: about EUR 40) that covers hosting, support
   and the development cost over an agreed payback period.
3. **Operations**: who runs hosting, monitoring and on-call, with which availability target.
4. **Legal**: accepting the processor role (DPA, sub-processors, EU hosting, retention of personal data
   on our servers).
5. **Scope**: is an MVP without abandoned carts acceptable, given that both competitors list them?

## Open risks and questions

- Webhook reliability until the outbox (`WEBHOOKS_REWORK`) is on in Cloud; reconciliation is required.
- Abandoned carts and guest e-mail capture in an App (row 7) need a small prototype before they are promised.
- Whether App Scripts can call external services (assumed no) and whether Cloud allows private apps
  (assumed Store only).
- Rate-limit fairness when several shops share one ActiveCampaign account.
- App capabilities change per release: re-check this document against the Shopware version current
  at the time of the decision.
