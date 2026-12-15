# Store API (headless)

Every storefront function of the plugin is also available through the Store API. The routes are
documented in [`src/Resources/Schema/StoreApi/openapi.json`](../../src/Resources/Schema/StoreApi/openapi.json),
which Shopware merges into `/store-api/_info/openapi3.json`. All routes need the sales channel access
key (`sw-access-key`); customer routes also need a logged-in context (`sw-context-token`).

| Function | Route | Notes |
|---|---|---|
| Newsletter topics (preferences) | `GET`, `PATCH /store-api/mvx-active-campaign/preferences` | Logged-in customers only (no guests); 20 changes per 10 minutes; 400 for a list the customer cannot manage, 403 without a customer, 404 without manageable lists |
| Consent at registration and checkout | body field `mvxActiveCampaign: {consent, lists}` of `/store-api/account/register` and `/store-api/checkout/order` | Only the chosen lists are stored |
| CMS form submit | `POST /store-api/mvx-active-campaign/form/{slotId}` | `{fields, consent, hp}`, optional `entity`, `entityId`, `storefrontUrl`; 200 `pending_confirmation` or `accepted`, 400 with `source.pointer`, 404, 429 |
| CMS form confirmation | `POST /store-api/mvx-active-campaign/form/confirm` | `{id, token}` from the double opt-in link; set *Form confirmation URL* in the plugin configuration |
| Tracking consent | `GET`, `POST /store-api/mvx-active-campaign/tracking-consent` | Stored in the context token; without it Store API requests are never tracked |
| Custom tracking events | `POST /store-api/mvx-active-campaign/track-event` | `{name, data?}`; allowlist of the connection, consent required, 30 per minute |
| Site tracking identity | `GET /store-api/mvx-active-campaign/tracking/identity` | `{siteTracking, trackingAccountId, email}` for the `setEmail` call of the site tracking script |

Examples with `curl` are in [reference.md](reference.md#customer-preferences-and-headless) (preferences)
and [reference.md](reference.md#cms-forms) (forms). The consent model for headless frontends is
described in [docs/privacy.md](../privacy.md).

The webhook endpoint `POST /api/mvx-active-campaign/webhook/<connection id>/<token>` is an API route
without authentication for ActiveCampaign only, see [reference.md](reference.md#two-way-sync-webhooks).
