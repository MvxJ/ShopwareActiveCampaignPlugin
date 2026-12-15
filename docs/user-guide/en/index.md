# ActiveCampaign Integration for Shopware 6: user guide

This guide is for merchants and shop administrators. It explains how to install the plugin, connect
an ActiveCampaign account and set up each module. Technical details for developers are in the
[developer documentation](../../developer/index.md).

Other languages: [Deutsch](../de/index.md) · [Polski](../pl/index.md)

## Contents

1. [Installation and requirements](01-installation.md)
2. [Connecting ActiveCampaign](02-connection.md)
3. [Contacts, lists and consent](03-contacts-lists.md)
4. [Field mapping and tags](04-field-mapping-tags.md)
5. [E-commerce (DeepData) and product catalog](05-ecommerce-catalog.md)
6. [Site and event tracking](06-tracking.md)
7. [Two-way sync (webhooks)](07-webhooks.md)
8. [CMS forms (Shopping Experiences)](08-cms-forms.md)
9. [Flow Builder and Rule Builder](09-flow-rule-builder.md)
10. [CRM and custom objects](10-crm-custom-objects.md)
11. [Reports and dashboard](11-reports-dashboard.md)
12. [Privacy (GDPR)](12-privacy.md)
13. [Monitoring](13-monitoring.md)
14. [Troubleshooting](14-troubleshooting.md)
15. [FAQ](15-faq.md)
16. [Uninstalling](16-uninstall.md)
17. [Coupon codes for automations](17-coupons.md)
18. [Product alerts: back in stock and price drop](18-product-alerts.md)
19. [Phone numbers and SMS/WhatsApp consents](19-sms-whatsapp.md)
20. [Migration from another integration](20-migration.md)

## How the plugin works in one minute

- An **ActiveCampaign connection** links one ActiveCampaign account (API URL and API key) with one
  or more sales channels. Several connections, also to different accounts, can exist side by side.
- Every feature is a **module**. A module runs for a sales channel only when it is switched on in the
  plugin configuration **and** on the connection, and when your ActiveCampaign plan offers it. Only
  *Contacts and lists* is on by default.
- **Nothing is sent during a page view or checkout.** Changes are queued and sent in the background
  by a message worker. Unchanged records are never sent twice.
- Contacts are only subscribed to lists with **consent** (Shopware's newsletter double opt-in), and
  tracking runs only after the visitor accepts the cookie.

## Modules at a glance

| Module | What it does | ActiveCampaign plan | Default |
|---|---|---|---|
| Contacts and lists | Customers and newsletter recipients become contacts on your lists, with consent | every plan | on |
| Field mapping and tags | Shopware data in custom fields, tags from Rule Builder rules | every plan | with contacts |
| E-commerce (DeepData) | Customers and orders, historical import, abandoned carts with recovery link | plan with e-commerce (DeepData) | off |
| Product catalog | Products for product blocks and recommendations in e-mails | plan with e-commerce | off |
| Site and event tracking | Site tracking script and server-side events, only after cookie consent | site tracking: every plan; event tracking: plan with event tracking | off |
| Webhooks | Unsubscribes, subscribes, field and tag changes come back to Shopware | every plan | off |
| CMS forms | Native and embedded ActiveCampaign forms in Shopping Experiences | every plan | off |
| Flow Builder | ActiveCampaign actions and triggers in Shopware flows | every plan (automations: plan with automations) | off |
| Rule Builder | Rule conditions on tags, lists, bounces and scores | every plan (scores: plan with lead scoring) | off |
| CRM | Deals, pipelines, accounts, notes and tasks from orders | plan with deals (CRM) | off |
| Custom objects | Wishlists and product reviews as custom object records | Enterprise (custom objects) | off |
| Reports | Campaign, automation, goal and e-commerce reports in the administration | every plan (parts depend on the plan) | always |
| Coupon codes | Unique Shopware promotion codes per contact in an ActiveCampaign field, refilled automatically | every plan | off |
| Product alerts | "Notify me" for back in stock and price drop (also for wishlists), sent by ActiveCampaign automations | every plan (event tracking) | off |
| SMS & WhatsApp consents | Phone numbers in E.164, separate SMS/WhatsApp consents as contact fields, withdrawals sent at once | every plan (sending SMS: SMS add-on) | off |
| Migration | Switch from another integration without duplicates: detect, dry run report, link contacts, orders and fields | every plan (DeepData modes: e-commerce) | on demand |
