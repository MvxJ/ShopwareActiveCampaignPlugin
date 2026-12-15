# ActiveCampaign Integration for Shopware 6

Shopware 6 plugin that connects a shop directly with ActiveCampaign: contacts and lists with
two-way consent, custom fields and tags, e-commerce DeepData with historical import and abandoned
carts, the product catalog, site and event tracking, CMS forms, Flow Builder and Rule Builder, CRM
deals and custom objects, unique coupon codes for automations, back in stock and price drop alerts,
phone numbers in E.164 with separate SMS/WhatsApp consents, reports in the administration, and a
migration wizard for shops that switch from another integration.

Data goes from the shop's queue worker straight to the merchant's ActiveCampaign account; there is no
middleware in between.

## Features

| Module | What it does | ActiveCampaign plan | Default |
|---|---|---|---|
| Contacts and lists | Customers and newsletter recipients as contacts, list mappings, newsletter topics, consent from Shopware's double opt-in | every plan | on |
| SMS & WhatsApp consents | Phone numbers in E.164, separate SMS/WhatsApp checkboxes (signup, checkout, account, CMS forms) as contact fields `SW_SMS_CONSENT` / `SW_WHATSAPP_CONSENT`, withdrawals synced at once | every plan (SMS add-on to send) | off |
| Field mapping and tags | Shopware data in custom fields with transformations and preview, tags from Rule Builder rules | every plan | with contacts |
| E-commerce (DeepData) | Customers and orders, historical import without automations, abandoned carts with recovery link | plan with e-commerce | off |
| Product catalog | Products for product blocks and recommendations | plan with e-commerce | off |
| Site and event tracking | Site tracking and server-side events, only after cookie consent, CMP bridge | event tracking: plan with event tracking | off |
| Webhooks | Unsubscribes, subscribes, fields, tags and bounces back to Shopware | every plan | off |
| CMS forms | Native and embedded ActiveCampaign forms in Shopping Experiences, headless | every plan | off |
| Flow Builder | ActiveCampaign actions and webhook triggers | every plan | off |
| Rule Builder | Conditions on tags, lists, bounces and scores | every plan | off |
| CRM | Deals with stage rules, accounts, notes and tasks from orders | plan with deals | off |
| Custom objects | Wishlists and reviews as custom object records | Enterprise | off |
| Coupon codes | Unique Shopware promotion codes per contact in an ActiveCampaign field for automations, refilled automatically | every plan | off |
| Product alerts | "Notify me" when a product is back in stock or cheaper (also for wishlists); events `back_in_stock` and `price_drop` start the automation e-mail | every plan (event tracking) | off |
| Reports | Campaigns, automations, goals, e-commerce revenue and attribution | every plan | always |
| Migration | Switch from another integration (Mothership, Automation People, …): detect, dry run report (matched/new/conflict, CSV/JSON), link contacts, orders and fields without duplicates, nothing deleted in ActiveCampaign | every plan | on demand |

Also: several ActiveCampaign accounts per shop (one per sales channel), sync dashboard and records,
GDPR export and erasure, outage alerts, health check and console commands. Administration in English,
German and Polish.

## Requirements

- Shopware 6.6 or 6.7, **self-hosted or Shopware PaaS** (not Shopware SaaS)
- PHP 8.2 or newer with `ext-sodium`
- A running message worker for the queues `activecampaign` and `activecampaign_bulk`, and scheduled
  tasks
- An ActiveCampaign account (some modules need a higher plan, see the table)
- For development: Composer 2, Node.js 22+, Docker, [shopware-cli](https://developer.shopware.com/docs/products/tools/cli/)

## Installation

From the Shopware Store or as a zip (*Extensions > My extensions > Upload extension*), or copy the
plugin to `custom/plugins/MvxActiveCampaign` and run:

```bash
bin/console plugin:refresh
bin/console plugin:install --activate MvxActiveCampaign
bin/console cache:clear
```

Then run a worker that also consumes the plugin queues:

```bash
bin/console messenger:consume async low_priority activecampaign activecampaign_bulk --time-limit=3600 --memory-limit=512M
```

Configuration: *Extensions > My extensions > ActiveCampaign Integration > Configure* (module
switches). Connections, dashboard and reports: *Marketing > ActiveCampaign*. Status on the command
line:

```bash
bin/console mvx-active-campaign:status [--sales-channel=<id>] [--connection=<id>] [--format=json]
```

## Documentation

**User guide** (installation, connection, every module, privacy, monitoring, troubleshooting, FAQ):
[English](docs/user-guide/en/index.md) · [Deutsch](docs/user-guide/de/index.md) ·
[Polski](docs/user-guide/pl/index.md)

**Developers** ([docs/developer](docs/developer/index.md)):

- [Architecture](docs/developer/architecture.md)
- [Module reference](docs/developer/reference.md): configuration keys, data model, queue, routes
- [Extension points](docs/developer/extension-points.md): events, interfaces, decorators
- [Store API](docs/developer/store-api.md) for headless shops
- [Command line, logging and monitoring](docs/developer/cli.md)
- [Development](docs/developer/development.md): local shops, tests, CI, versioning and release

**Privacy**: [docs/privacy.md](docs/privacy.md) (data flows, sub-processor, cookies, retention).

**Shopware Store**: listing texts, screenshots and the release checklist in [docs/store](docs/store/README.md).

## Changelog

[CHANGELOG_en-GB.md](CHANGELOG_en-GB.md) · [CHANGELOG_de-DE.md](CHANGELOG_de-DE.md)

## Licence

Proprietary. See `composer.json`.
