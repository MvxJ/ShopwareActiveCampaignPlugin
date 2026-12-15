# Two-way sync (webhooks)

> **Admin path**: connection > *Tracking and webhooks* > *Webhooks*
> **ActiveCampaign plan**: every plan
> **Module**: *Webhooks* (off by default)

With webhooks, changes made in ActiveCampaign come back to Shopware, above all **unsubscribes**
(GDPR). The plugin registers one webhook per connection automatically.

## Requirements

- The shop must be reachable from the internet over **https on port 443**. ActiveCampaign does not call
  http or local addresses; the card warns about them.
- The address is the plugin setting *Webhook base URL*, else the shop's `APP_URL`.
- A reverse proxy or firewall must let `POST /api/mvx-active-campaign/webhook/*` through.

## What comes back

| Change in ActiveCampaign | Effect in Shopware |
|---|---|
| Unsubscribe from a list that needs consent | The newsletter subscription of the address is withdrawn |
| Subscribe to a list that needs consent | Newsletter consent only when the source is allowed (default: the contact on an ActiveCampaign form) |
| Subscribe / unsubscribe on a list the customer can manage | Only the newsletter topic changes |
| Contact updated | Fields mapped with direction *ActiveCampaign → Shopware* or *Both* (names, title, birthday, custom fields) |
| Tag added or removed | Stored for [Rule Builder](09-flow-rule-builder.md) conditions and flow triggers |
| Bounce | Stored; option *Bounces* can unsubscribe the newsletter on a hard bounce |

The plugin's own changes are never reported back, so nothing loops. Deliveries are checked with a
secret token and a signature; *Rotate token* replaces the token. ActiveCampaign does not repeat a
delivery that failed, so keep the shop reachable.

## Registration

The webhook is created, updated or removed hourly and after every change of the connection, or with
**Register now**. Webhooks of other tools are never touched. Deleting the connection or uninstalling
the plugin removes the plugin's webhooks.

Next: [CMS forms](08-cms-forms.md)
