# Store listing (English)

Texts for the fields of the extension in the Shopware Account. Field limits are checked by the
Account when saving; the short description is kept between 150 and 185 characters (same as the
`composer.json` description that `shopware-cli extension validate` checks).

## Name

ActiveCampaign Integration

## Short description

Connect Shopware directly with ActiveCampaign: contacts with consent, lists, tags, DeepData orders,
product catalog, tracking, forms, Flow and Rule Builder and CRM.

## Long description

**The most complete ActiveCampaign integration for Shopware 6.**

Connect your shop directly with your ActiveCampaign account, without middleware and without a
subscription to a third-party sync service. Every customer, order and product is synchronised
from your own server, in the background and only when something really changed.

**Email marketing with clean consent.** Customers and newsletter recipients become ActiveCampaign
contacts on the right lists. Consent comes from Shopware's own double opt-in, unsubscribes in
ActiveCampaign come back to Shopware, and customers choose their newsletter topics in their account.

**E-commerce automation.** Orders and customers are sent as ActiveCampaign DeepData, including a
historical import that starts no automations. Abandoned carts trigger your "Abandons cart"
automation with a recovery link. The product catalog feeds product blocks and recommendations.

**Forms in Shopping Experiences.** Drag native ActiveCampaign forms or embedded forms into any layout,
with consent text, double opt-in and spam protection. Native forms work in headless shops.

**Flow Builder, Rule Builder and CRM.** Tag contacts, subscribe them to lists or start automations
from Shopware flows; react to ActiveCampaign tags and unsubscribes in flows; give promotions to
customers with an ActiveCampaign tag. B2B orders become deals in your pipeline with accounts,
notes and tasks.

**Privacy built in.** Tracking and embedded forms only after cookie consent, data minimisation,
GDPR export and erasure, and retention settings.

**Made for operations.** Sync dashboard, records with retry, event log, reports for campaigns,
automations and revenue, outage alerts, health check and console commands. Several ActiveCampaign
accounts per shop. Administration in English, German and Polish.

## Features

- Contacts and lists with consent from Shopware's double opt-in, list mappings per sales channel,
  language and customer group
- Newsletter topics: customers manage their lists in the account and at signup
- Phone numbers in E.164 and separate SMS/WhatsApp consents (signup, checkout, account, forms) as ActiveCampaign contact fields, withdrawals synced at once
- Custom field mapping with transformations, preview and field creation
- Migration wizard for shops coming from another integration (Mothership, Automation People, …): dry run report, contacts, orders and fields linked without duplicates, nothing deleted in ActiveCampaign
- Tags from Rule Builder rules and events, manually added tags stay untouched
- E-commerce DeepData: customers, orders, refunds and cancellations, historical import
- Abandoned carts with a signed recovery link
- Product catalog for product blocks and recommendations
- Site tracking and server-side event tracking after cookie consent, bridge for consent tools
- Two-way sync with webhooks: unsubscribes, subscribes, fields, tags and bounces
- Native and embedded ActiveCampaign forms in Shopping Experiences, also headless (Store API)
- Flow Builder actions and triggers, Rule Builder conditions
- CRM deals with stage rules, accounts, notes and tasks
- Custom objects for wishlists and product reviews
- Reports: campaigns, automations, goals, e-commerce revenue and campaign attribution
- Dashboard, sync records, event log, outage alerts, health check, console commands
- GDPR: export, erasure with delete or anonymise, retention settings

## Feature table

| Module | What it does | ActiveCampaign plan | Default |
|---|---|---|---|
| Contacts and lists | Contacts with consent, list mappings, newsletter topics | every plan | on |
| SMS & WhatsApp consents | E.164 phone numbers, separate SMS/WhatsApp consents as contact fields | every plan (SMS add-on to send) | off |
| Field mapping and tags | Custom fields, tag rules, event tags | every plan | with contacts |
| E-commerce (DeepData) | Customers, orders, historical import, abandoned carts | plan with e-commerce | off |
| Product catalog | Products for e-mail product blocks | plan with e-commerce | off |
| Site and event tracking | Tracking after cookie consent | event tracking: plan with event tracking | off |
| Webhooks | Changes in ActiveCampaign back to Shopware | every plan | off |
| CMS forms | Native and embedded forms in Shopping Experiences | every plan | off |
| Flow Builder | Actions and triggers | every plan | off |
| Rule Builder | Conditions on tags, lists, bounces, scores | every plan | off |
| CRM | Deals, accounts, notes, tasks | plan with deals | off |
| Custom objects | Wishlists and reviews | Enterprise | off |
| Reports | Campaigns, automations, goals, revenue | every plan | always |

## Requirements

- Shopware 6.6 or 6.7, **self-hosted or Shopware PaaS. Not available for Shopware SaaS.**
- PHP 8.2 or newer
- A running message worker for the plugin queues and scheduled tasks (cron)
- An ActiveCampaign account; some modules need a higher plan (see the feature table)

## Installation manual

1. Install and activate the extension.
2. Make sure a message worker consumes the queues `activecampaign` and `activecampaign_bulk` and that
   scheduled tasks run (`bin/console messenger:consume async low_priority activecampaign
   activecampaign_bulk` and `bin/console scheduled-task:run`).
3. Open *Marketing > ActiveCampaign > Connections*, add a connection with the API URL and API key from
   ActiveCampaign (*Settings > Developer*), test it and assign your sales channels.
4. Switch further modules on in the plugin configuration and on the connection.
5. Optional: start a full synchronisation in the *Sync* tab to import existing customers and orders.

The full user guide in English, German and Polish is linked from the extension's documentation.

## Data processing and privacy

The extension sends personal data (e-mail address, names, phone, order data and, after consent,
browsing events) from your shop directly to your ActiveCampaign account. ActiveCampaign acts as your
processor; please conclude its data processing agreement. The extension vendor receives no data.
Contacts are only subscribed with newsletter consent, tracking and embedded forms run only after cookie
consent. Export and erasure of a person's ActiveCampaign data are available in the customer detail.

## Support and FAQ

**Does it work with Shopware SaaS?** No, it needs a message worker and its own database tables.

**Does it slow down my shop?** No. Nothing is sent during a page view or checkout; a background worker
sends the changes.

**Can I connect several ActiveCampaign accounts?** Yes, one per sales channel.

**Are existing customers imported?** Yes, with a full synchronisation; historical orders start no
automations.

**What remains in ActiveCampaign after uninstalling?** Contacts, lists, tags, orders and deals stay;
the extension removes its webhooks.
