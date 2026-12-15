# Privacy (GDPR) and data flows

This document is meant for merchants and their data protection officer. It describes which personal
data the plugin sends to ActiveCampaign, when, on which legal basis, where it is stored in the shop
and how long, and how access and erasure requests are handled. Use it as input for the record of
processing activities (Art. 30 GDPR). It describes the plugin; your ActiveCampaign account
configuration (forms, automations, integrations of other tools) is your own processing.

## Data flow: shop → ActiveCampaign, no middleware

```
Shopware (your server)                                   ActiveCampaign (sub-processor)
┌──────────────────────────────┐   HTTPS, API key   ┌──────────────────────────────────────┐
│ DAL changes, events, queue   │ ─────────────────► │ <account>.api-us1.com  (API v3)      │
│ worker (messenger)           │ ─────────────────► │ trackcmp.net           (event API)   │
│ webhook endpoint             │ ◄───────────────── │ webhooks (contact, list, deal events)│
└──────────────────────────────┘                    └──────────────────────────────────────┘
Visitor's browser (after consent only) ───────────► prism.app-us1.com (site tracking script)
                                        ───────────► <account>.activehosted.com (embedded forms)
```

There is no server of the plugin vendor between the shop and ActiveCampaign: data goes straight from
your Shopware server (queue worker) to the ActiveCampaign API of your account. The vendor of the
plugin receives no data.

## Sub-processor

**ActiveCampaign, LLC**, Chicago, USA (and its sub-processors). Conclude ActiveCampaign's Data
Processing Agreement (DPA) in your account. Transfers to the USA are covered by the EU-US Data Privacy
Framework (ActiveCampaign is certified) and the Standard Contractual Clauses in the DPA. ActiveCampaign
offers EU data hosting on some plans; ask ActiveCampaign. List ActiveCampaign as a recipient in your
privacy policy.

## What is sent, when and why

| Module | Personal data | Endpoint | Trigger | Legal basis (hint) |
|--------|---------------|----------|---------|--------------------|
| Contacts and lists (`contacts`) | e-mail, first and last name¹, phone¹, mapped custom fields², list status, tags, link to the customer in the administration (note, optional) | `contact/sync`, `contactLists`, `contactTags`, `notes` | customer or newsletter recipient created/changed, business events | newsletter: consent (Art. 6(1)(a)); customer lists without consent: legitimate interest / contract, the merchant's decision per list mapping (logged) |
| E-commerce (`deepData`) | e-mail, customer id, `acceptsMarketing` (= newsletter consent), orders (number, amounts, products, dates, status) | `ecomCustomers`, `ecomOrders` | order placed or changed | contract / legitimate interest (customer analytics); marketing use only with `acceptsMarketing` |
| Abandoned carts (`abandonedCart`) | e-mail, cart content, recovery link | `ecomOrders` (abandoned) | cart idle for the configured delay | newsletter consent by default; "all customers" is the merchant's decision (logged) |
| Site tracking (`siteTracking`) | page views, visitor cookie; e-mail of logged-in customers³ | `prism.app-us1.com` from the browser | page load, only after tracking consent | consent (cookie group "ActiveCampaign", Art. 6(1)(a), § 25 TTDSG / ePrivacy) |
| Event tracking (`eventTracking`) | e-mail, event name and non-personal event data | `trackcmp.net` | business events, only with tracking consent | consent |
| CMS forms (`cmsForms`) | form values, consent text and time | `contact/sync`, lists, tags | form submit (double opt-in optional) | consent given in the form |
| Embedded forms | whatever the visitor enters in the ActiveCampaign form | `<account>.activehosted.com` | only after the forms consent | consent |
| CRM (`crm`) | e-mail, company (name, VAT id), order value | `deals`, `accounts`, `accountContacts`, `notes`, `dealTasks` | B2B orders | contract / legitimate interest (B2B sales) |
| Custom objects (`customObjects`, per type) | e-mail (to find the contact); wishlist items (product, price, date, sales channel); product reviews of registered customers (title, text, rating, approval, date, locale) | `customObjects/records` | wishlist item or review created/changed/deleted | legitimate interest (marketing based on the customer's own wishlist or review); the merchant's decision per type, off by default |
| Flow Builder (`flowBuilder`) | e-mail, the values of the configured actions | per action | merchant-defined flows | consent for list and tracking actions unless the merchant declares another legal basis in the action |
| Product alerts (`productAlerts`) | e-mail, product name, URL, image, prices and currency of the last alert (contact fields `SW_ALERT_*`), notification list, tag of the alert type, event name with the product number | `contact/sync`, `contactLists`, `contactTags`, `trackcmp.net` | alert confirmed (registration) and product back in stock or cheaper (delivery) | consent to the notification (Art. 6(1)(a)), not a marketing consent; wishlist price drops only for customers with newsletter consent |
| SMS/WhatsApp consents (part of `contacts`, off by default) | phone in E.164¹, fields `SW_SMS_CONSENT`, `SW_WHATSAPP_CONSENT` (`granted` or empty) and their dates, tags `sw-sms-consent` / `sw-whatsapp-consent`, optional SMS list | `contact/sync`, `contactLists`, `contactTags` | consent granted or withdrawn (registration, checkout, account, Store API, CMS form, ActiveCampaign withdrawal) | consent per channel (Art. 6(1)(a), separate from the e-mail consent); nothing is sent for contacts without a consent row |
| Webhooks (`webhooks`) | e-mail, list status, tags, bounces sent back by ActiveCampaign | inbound | changes in ActiveCampaign | as for the contact |

¹ Can be switched off per connection (*Contacts and lists > Personal data sent to ActiveCampaign*).
Values already in ActiveCampaign stay; switching off only stops further sending.
² Field mappings are opt-in: nothing besides the standard fields is sent unless the merchant maps it.
³ Can be switched off per connection ("Identify logged-in visitors"): visits then stay anonymous.

Nothing is sent from the storefront before consent: without the tracking consent no ActiveCampaign
script is loaded, no request is made and the server publishes no behavioural event. Consent given in
Shopware's cookie manager (or a CMP through the bridge event) takes effect without a reload.

## Consents

Every consent is read from its source of truth (`Privacy\Consent\ConsentType`):

| Consent type | Source of truth | ActiveCampaign side |
|--------------|-----------------|---------------------|
| `newsletter` | Shopware newsletter recipient (status, `confirmedAt`) | list status (active/unsubscribed), `acceptsMarketing`; unsubscribes in ActiveCampaign are written back (webhooks) |
| `tracking` | cookie `mvx-active-campaign-tracking` (cookie group "ActiveCampaign"), or the context token for headless frontends (Store API) | site tracking script, tracked events |
| `forms_embed` | cookie `mvx-active-campaign-forms` | embedded forms |
| `list_preference` | per-list choice of a customer on top of the newsletter consent (account page, Store API, signup checkbox, unsubscribes in ActiveCampaign from manageable lists); proof in `activecampaign_list_preference` (time, source, label shown, IP hash) | list status of that list; an unsubscribe always wins |
| `form` | consent checkbox of a CMS form; proof in `activecampaign_form_submission` (time, consent text, form element, keyed e-mail hash) | list subscription |
| `sms`, `whatsapp` | separate checkbox per channel at registration, checkout, on the account page, in CMS forms and through the Store API; proof in `activecampaign_channel_consent` (time, source, consent text and its SHA-256, E.164 phone, IP hash, history of earlier grants and withdrawals); withdrawals also from ActiveCampaign (SMS list unsubscribe, emptied field); a grant from ActiveCampaign is never taken over | fields `SW_*_CONSENT`, tag, optional SMS list |
| `product_alert` | the person's request for one product alert (storefront, CMS element, Store API); proof in `activecampaign_product_alert` (time, confirmation time with double opt-in, source); a ticked newsletter checkbox is a separate newsletter consent | notification list, tag `sw-alert-*`, fields `SW_ALERT_*` |
| `other_legal_basis` | merchant configuration: list mappings without consent, flow actions with "other legal basis", carts for all customers (changes are written to the event log) | as configured |

Tracking consent is decided in the visitor's browser and is not stored per visitor on the server.

### Withdrawal

- **Newsletter**: unsubscribing in Shopware unsubscribes all mapped lists, sets `acceptsMarketing`
  to false and stops abandoned cart mails; unsubscribing in ActiveCampaign is written back.
- **Tracking**: revoking in the cookie manager (or the CMP bridge) stops every further call without a
  reload, switches an already loaded tracking script to "track nothing" (`setTrackByDefault(false)`)
  and deletes its cookies.
- **Embedded forms**: an already loaded form script stays until the next page load.
- **List preferences**: unsubscribing from one topic (account page, Store API, the unsubscribe link of
  a manageable list in ActiveCampaign) unsubscribes that list only and keeps the newsletter consent;
  *Unsubscribe from all* withdraws the newsletter consent.

### Headless frontends (Store API)

`GET /store-api/mvx-active-campaign/tracking-consent` returns `{granted, offered, cookies}` (the
cookie entries to offer in your consent banner); `POST` with `{"granted": true|false}` stores the
decision in the context token. Server-side events of Store API requests need this consent
(`POST /store-api/mvx-active-campaign/track-event`; `GET .../tracking/identity` returns the e-mail
for site tracking only with it). List preferences: `GET`/`PATCH /store-api/mvx-active-campaign/preferences`;
the signup consent is the body field `mvxActiveCampaign` of the core register and order routes. A request
header is not used because Shopware's CORS configuration drops unknown headers.

### Consent management tools (CMP)

```js
window.dispatchEvent(new CustomEvent('mvx-active-campaign:consent', { detail: { granted: true, forms: true } }));
```

`granted` controls tracking, `forms` (optional) the embedded forms entry.

## Cookies

| Cookie | Set by | Purpose | Lifetime |
|--------|--------|---------|----------|
| `mvx-active-campaign-tracking` | Shopware cookie manager / plugin | stores the tracking consent | 30 days |
| `mvx-active-campaign-forms` | Shopware cookie manager / plugin | stores the consent to embedded forms | 30 days |
| `prism_<account id>`, `ac_enable_tracking` | ActiveCampaign site tracking (`prism.js`) | visitor recognition | set by ActiveCampaign, removed on revoke |
| cookies of `*.activehosted.com` | embedded ActiveCampaign forms | form operation | set by ActiveCampaign |

The cookie names of ActiveCampaign are taken from its public tracking code and must be checked on
your account (`@todo sandbox`). List them in your cookie policy.

## Data stored in the shop and retention

| Table | Personal data | Retention (plugin configuration *Privacy and retention*) |
|-------|---------------|-----------------------------------------------------------|
| `activecampaign_sync_state` | record ids, ActiveCampaign ids, references (e-mail, list statuses), errors | while the record exists; error messages blanked after `syncErrorRetentionDays` (90), skipped rows deleted after 30 days |
| `activecampaign_remote_contact` | e-mail, tags, list statuses, bounces, scores (from webhooks) | while the customer exists; rows without customer deleted after `remoteContactRetentionDays` (180) without events |
| `activecampaign_contact_event_tag` | which business event happened when | while the record exists |
| `activecampaign_cart` | cart snapshot of a customer | converted/expired after `cartHistoryDays` (30), abandoned at least until the recovery link expires |
| `activecampaign_form_submission` | e-mail, form values, IP hash, consent text | values blanked after `formRetentionDays` (30); the consent proof stays |
| `activecampaign_list_preference` | e-mail, customer id, chosen lists, source, label shown, IP hash | while the person's data exists (erased and exported with the person) |
| `activecampaign_coupon_assignment` | keyed e-mail hash, ActiveCampaign contact id, customer id, code, order number | while the person's data exists; erasure removes the link to the person and keeps the code (never given again); exported with the person |
| `activecampaign_channel_consent` | e-mail, customer id, channel, status, phone, source, consent text, IP hash, history | kept as proof while the person's data exists, also after the customer is deleted (customer id set to null); erased and exported with the person |
| `activecampaign_product_alert` | e-mail, keyed e-mail hash, customer id, product, prices, status, source, dates | active alerts expire after `ttlDays` (90, per connection); unconfirmed alerts deleted after 7 days; sent, expired and cancelled alerts after 30 days; erased and exported with the person |
| `activecampaign_migration_item` | e-mail, customer/order id, ActiveCampaign ids of the migration report | deleted with the run 30 days after it ended; erased and exported with the person |
| `activecampaign_webhook_event` | payload of ActiveCampaign webhooks | processed/ignored after 7 days, failed after `webhookRetentionDays` (30) |
| `activecampaign_log` | masked messages, record ids | `logRetentionDays` (30) |
| `activecampaign_erasure` | keyed hash of erased addresses | kept (see below) |
| `messenger_messages` | queued messages (ids, for deletes also ActiveCampaign ids) | seconds to minutes until the worker handles them; purge the `failed` transport yourself |

Sync state rows of custom object records (wishlist items, reviews) are erased and exported with the
customer (`CustomObject\Privacy\CustomObjectRecordStates`). Tables of configuration, ActiveCampaign
metadata, custom object schemas, coupon campaigns, product alert states (availability and price per product), reports (aggregated) and CRM accounts (companies) hold no personal data (`Privacy\NoPersonalData`). The cleanup runs daily (scheduled task
`mvx_active_campaign.sync_prune`).

**Coupon codes**: anonymising a contact in ActiveCampaign also blanks the coupon fields
(`SW_COUPON_*`) of the connection's campaigns. Shopware writes the customer's name into the payload of
a used promotion code; that is order data of the core, not of the plugin.

**Phone numbers and SMS/WhatsApp**: phones are sent in E.164; a number that cannot be converted is
not sent. The SMS/WhatsApp consent is never bundled with the e-mail consent and the checkbox is never
pre-ticked; the default texts tell the person how to withdraw. Shopware sends no SMS and has no SMS
double opt-in: the proof is the stored time, source, text (and its hash), phone and IP hash. With the
optional ActiveCampaign SMS list, ActiveCampaign may send its own confirmation text (`@todo sandbox`).
Switching off *Phone number* in the data minimisation also switches the consents off. Anonymising a
contact also blanks the `SW_*_CONSENT` fields.

**Product alerts**: the alert is a consent to one notification, not to marketing. Without a ticked
newsletter checkbox the contact only joins the connection's notification list (choose a dedicated list,
not a marketing list); guests confirm by e-mail first (default). Wishlist price drops are sent only to
customers with a newsletter consent (`optIn` or `direct`) in the sales channel. Every alert e-mail
carries a signed unsubscribe link (`SW_ALERT_UNSUBSCRIBE_URL`); logged-in customers cancel alerts on the
account page *Product alerts*. Anonymising a contact also blanks the `SW_ALERT_*` fields.

**Log masking**: every record of the `activecampaign` log channel is masked before any handler sees
it (e-mail addresses, phone numbers, names, addresses, secrets), so the shop's log files and the
event log hold no clear personal data. Exception objects are kept for the stack trace. The optional
payload logging (`logPayloads`) is masked too; switch it on only temporarily.

## Right of access (export)

Customer detail > *ActiveCampaign* > *Privacy* > **Export data** downloads one JSON file:

- `subject`: addresses and the ids of customers, newsletter recipients and orders;
- `consents`: newsletter consents per sales channel, ActiveCampaign list statuses, form consents;
- `local`: everything the plugin stores (sync states without hashes, custom object records of the
  customer's wishlist items and reviews, remote contact copies, event tags, carts, form submissions,
  webhook events, log entries, earlier erasures);
- `remote`: read live from ActiveCampaign per connection (contact, custom field values, lists, tags,
  e-commerce ids); an API error marks only that part (`error`).

API: `GET /api/_action/mvx-active-campaign/privacy/export?customerId=<id>|email=<address>&remote=0|1`.

## Right to erasure

### Deleting a customer in Shopware

The connection option *When a customer or recipient is deleted* decides (only when no other Shopware
record, e.g. a newsletter subscription, still belongs to the contact):

| Mode | Contact | E-commerce customer | E-commerce orders |
|------|---------|---------------------|-------------------|
| `delete` (default) | deleted | deleted | deleted |
| `anonymize` | e-mail replaced by `erased-<hash>@anonymized.invalid`, names, phone and mapped fields emptied, lists unsubscribed, the Shopware note deleted | same placeholder address, `acceptsMarketing` off | kept (revenue statistics) |
| `keep` | kept | deleted (unless shared) | kept |

With `delete` and `anonymize` the remaining local data of the address is removed and the address goes
on the erasure list. If ActiveCampaign rejects the placeholder address, the contact is deleted
instead and a warning is logged (`@todo sandbox`).

### "Forget me" (the customer stays in Shopware)

Customer detail > *ActiveCampaign* > *Privacy* > **Erase ActiveCampaign data** (confirm by typing the
address), or `bin/console mvx-active-campaign:privacy:erase --email=<address> --mode=delete|anonymize|keep`,
or `POST /api/_action/mvx-active-campaign/privacy/erase {customerId|email, mode}`:

1. per connection the remote steps of the chosen mode are queued (`keep`: none); custom object records
   of the person (wishlist items, reviews) are deleted in the `delete` and `anonymize` modes;
2. the plugin's local data of every customer, newsletter recipient and order with the address is
   removed; form submissions are reduced to the consent proof (time, consent text, form element,
   connection, keyed e-mail hash);
3. the address goes on the erasure list of every connection;
4. the action is written to the event log (category *Privacy*, without the address).

### Erasure list (suppression)

`activecampaign_erasure` stores an HMAC-SHA256 hash of the address (keyed with the shop's kernel
secret, not reversible without it), the connection, the mode, the source and the time. Every later
payload with that address (contact, e-commerce customer, order, cart, CRM) is skipped with the code
`erased`, so a later order change, a guest record or a resync never re-creates the person. A new
relationship starts again: a record created after the erasure or a newsletter consent given after it.
Legal basis for keeping the hash: legitimate interest in honouring the erasure (Art. 17 and 6(1)(f));
confirm with your data protection officer.

Not covered: CRM deals and accounts are not deleted or anonymised (delete them in ActiveCampaign if
needed); data that other tools write into ActiveCampaign.

## Permissions

The privacy card, the export and the erasure need the additional permission **ActiveCampaign privacy**
(*Settings > Users & permissions > Roles > Additional permissions*). The roles viewer and editor of
the ActiveCampaign module do not include it.

## Shopware Store: cookies & privacy checklist

| Requirement | How the plugin meets it |
|-------------|-------------------------|
| Cookies registered in the cookie manager | group "ActiveCampaign" with the tracking and forms entries, only for sales channels where a module uses them |
| No third-party request before consent | script and requests start only after consent; covered by tests |
| Consent change without reload | cookie manager event and CMP bridge |
| Revoke stops processing | no further calls, tracking switched off, ActiveCampaign cookies deleted |
| Personal data documented | this document |
| Data deleted with the customer | delete mode, local cleanup, erasure list |

## Record of processing activities (template fields)

- **Purpose**: e-mail marketing, marketing automation, customer analytics (DeepData), site and event
  tracking, CRM for B2B orders (only the modules you switch on).
- **Categories of data subjects**: customers, guests, newsletter subscribers, form submitters,
  website visitors (tracking, with consent).
- **Categories of data**: contact data (e-mail, name, phone), order and cart data, newsletter and
  consent status, behavioural data (with consent), company data (B2B).
- **Recipients**: ActiveCampaign, LLC (processor), its sub-processors.
- **Third-country transfer**: USA (EU-US Data Privacy Framework, SCC in the DPA).
- **Retention**: see the table above; in ActiveCampaign according to your account settings and the
  delete mode.
- **Technical and organisational measures**: TLS, API keys encrypted at rest (libsodium), no
  middleware, masked logs, role-based access in the administration, retention cleanup, erasure list.
