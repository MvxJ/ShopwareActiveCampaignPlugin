# Site and event tracking

> **Admin path**: connection > *Tracking and webhooks*; events in *Forms and events*
> **ActiveCampaign plan**: site tracking on every plan; event tracking needs a plan with event tracking
> **Modules**: *Site tracking*, *Event tracking* (off by default)

## Setup

1. Switch the modules on in the plugin configuration (*Tracking*) and on the connection.
2. Enter the **tracking account id** (ActiveCampaign: *Settings > Tracking*) and the **event key**
   (*Settings > Tracking > Event tracking*).
3. Choose **Run tracking setup**. The plugin switches site and event tracking on in ActiveCampaign,
   adds the domains of your sales channels to the tracking whitelist and registers the event names.
   It never removes domains or event names. If your plan or permissions do not allow it, the card
   shows the reason; then add the domains in ActiveCampaign by hand.

## Cookie consent

The cookie group **ActiveCampaign** appears in Shopware's cookie manager for sales channels where
tracking runs. **Before the visitor accepts it, no ActiveCampaign script is loaded and no event is
sent**, also not from the server. Accepting starts tracking without a reload; revoking stops it and
deletes the ActiveCampaign cookies.

Using another consent tool (CMP) such as Cookiebot or Usercentrics: pass the decision to the plugin
with one line of JavaScript, see [developer reference](../../developer/reference.md#site-and-event-tracking).

## What is tracked

- **Site tracking**: ActiveCampaign's script records page visits; logged-in customers are identified
  by their e-mail address (option *Identify logged-in visitors*).
- **Server-side events** (not blocked by ad blockers): product viewed, category viewed, search, added
  to cart, added to wishlist, review submitted, checkout started, customer logged in and order placed.
  Each can be switched off in *Forms and events*. Only customers and guests with an e-mail address
  are tracked; event data never contains personal data.
- **Custom events**: allow up to 20 names in the *Site and event tracking* card and track them from
  the storefront, for example `data-mvx-active-campaign-event="size_guide_opened"` on a button.

## Conversions: one manual step

ActiveCampaign has no API to create a conversion, so set it up once per account:

1. ActiveCampaign: *Settings > Conversions > Add a conversion*, for example "Shopware purchase".
2. Trigger: *Event is tracked* > `order_placed`.
3. Save. Orders of customers who accepted the tracking cookie now record the conversion.

Revenue and orders always come from [DeepData](05-ecommerce-catalog.md); tracked events only add
entries to the contact's timeline.

Next: [Two-way sync (webhooks)](07-webhooks.md)
