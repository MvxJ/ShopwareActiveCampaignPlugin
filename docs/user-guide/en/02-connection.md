# Connecting ActiveCampaign

> **Admin path**: *Marketing > ActiveCampaign > Connections > Add connection*
> **ActiveCampaign plan**: every plan

![connection](../img/01-connection.png)

## Create a connection

1. In ActiveCampaign open *Settings > Developer* and copy the **API URL** (for example
   `https://youraccount.api-us1.com`) and the **API key**. The application address
   `youraccount.activehosted.com` is not the API URL.
2. In Shopware choose *Add connection*, enter a name, the API URL and the API key and choose
   **Test connection**. The test checks the key and reads the account's features (e-commerce, deals,
   custom objects).
3. Assign the **sales channels** that should use this account and save.

A sales channel belongs to at most one connection. A sales channel without a connection sends
nothing; there is no fallback account. Several connections can use different accounts (for example
one per country) or the same account (they then share its rate limit; the page warns about it).

The API key is stored encrypted and is never shown again: only its last four characters are visible.
Leave the key field empty to keep the stored key. Saving a new key or a new API URL runs the test
first; an invalid key blocks the save.

## Connection tabs

| Tab | What you set up |
|---|---|
| General | Name, active, sales channels, module switches of this connection, default list and tags |
| Contacts and lists | [List mappings, consent, delete mode, field mapping, tags, import report](03-contacts-lists.md) |
| E-commerce and CRM | [DeepData, abandoned carts, product catalog](05-ecommerce-catalog.md), [CRM](10-crm-custom-objects.md) |
| Custom objects | [Wishlists and reviews](10-crm-custom-objects.md#custom-objects) |
| Tracking and webhooks | [Site and event tracking](06-tracking.md), [webhooks](07-webhooks.md) |
| Forms and events | [CMS forms and contact form](08-cms-forms.md), the switches of every business event |
| Sync | Resync per type and sales channel, progress of the latest runs |

## Switching modules on

A module runs for a sales channel only when it is

1. switched on in the plugin configuration (globally or for the sales channel),
2. switched on in the connection's *General* tab, and
3. offered by your ActiveCampaign plan (the connection test checks this).

Switching a connection or a module on, or assigning a sales channel, starts a synchronisation of that
scope automatically. Records that are already up to date send nothing.

## Events

Every business event (customer registered, newsletter confirmed, order placed, payment or delivery
status changed, ...) can be switched off per connection in *Forms and events*. Switching an event off
stops its immediate reaction only; the records themselves still synchronise while their module is on.

## Deleting a connection

Deleting a connection in the administration first removes the DeepData connection (with its
e-commerce customers and orders) and the webhooks of this connection in ActiveCampaign. Contacts,
lists, tags, deals and custom object records stay in ActiveCampaign. If ActiveCampaign cannot be
reached, the connection is kept unless you choose *Delete in the shop only*.

Next: [Contacts, lists and consent](03-contacts-lists.md)
