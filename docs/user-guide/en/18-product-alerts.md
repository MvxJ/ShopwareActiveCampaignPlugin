# Product alerts: back in stock and price drop

> **Admin path**: connection > *Notifications* tab > *Product alerts*
> **ActiveCampaign plan**: every plan; needs event tracking (tracking account id and event key on the connection)
> **Module**: *Product alerts* (off by default)

Shoppers click **Notify me** on a product page. When the product is back in stock or cheaper, the plugin
writes the product into the contact's fields and sends the event `back_in_stock` or `price_drop` to
ActiveCampaign. Your automation starts on the event and sends the e-mail. Shopware sends no alert
e-mail itself.

## Set up

1. Switch on the module *Product alerts* in the plugin configuration and on the connection. Event
   tracking of the connection must be set up (see [Site and event tracking](06-tracking.md#setup)).
2. In ActiveCampaign, create a list for alert contacts, e.g. "Product alerts". It is a **notification
   list**, not a marketing list.
3. On the connection, open the tab *Notifications*, choose this list under *Notification list*, check
   the other settings (table below) and save. Click **Create fields** once (or let the first alert do
   it).
4. Build the automations (recipe below).

| Setting | Default | Meaning |
|---|---|---|
| Back in stock alerts, price drop alerts | on | Which alerts shoppers can ask for |
| Price drop threshold | 10 % | A price drop counts from this percentage below the price at subscription. Small cuts add up |
| Notify wishlists about price drops | off | Customers with the product on their wishlist **and** a newsletter subscription get the price drop too |
| Double opt-in | Guests only | Guests confirm by e-mail first; logged-in customers are known |
| Marketing consent | Notification only | Optional or required newsletter checkbox in the form (see below) |
| Settle time | 10 minutes | The product must stay available this long before "back in stock" is sent |
| Cooldown | 24 hours | At most one "back in stock" per product and sales channel within this time |
| Gap between alerts of one contact | 30 minutes | A second alert of the same person waits, so the e-mail of the first one shows the right product |
| Lifetime of an alert | 90 days | Alerts that were not sent within this time expire |

## Where shoppers subscribe

- **Product page**: below the buy button. "Back in stock" is offered for products that cannot be bought
  (closeout products without stock), "price drop" for every product when switched on. Logged-in
  customers only click the button; guests enter their e-mail address.
- **CMS element** *Product alert (notify me)* (category ActiveCampaign): on product page layouts it uses
  the page's product, elsewhere the product you choose in the element.
- **Headless**: Store API, see the [developer documentation](../../developer/store-api.md#product-alerts).

Customers see and cancel their alerts in their account under *Product alerts*. Every alert e-mail can
contain an unsubscribe link for that alert.

## Automation recipe

1. Automation trigger: **Event occurs** → `back_in_stock` (the plugin registers the event names when the
   module is on; otherwise create them under *Website > Event tracking*).
2. Action: **Send an e-mail**. Use the personalization tags:

| Tag | Content |
|---|---|
| `%SW_ALERT_PRODUCT_NAME%` | Product name in the shopper's language |
| `%SW_ALERT_URL%` | Link to the product |
| `%SW_ALERT_IMAGE%` | Image URL (use it as the image source) |
| `%SW_ALERT_PRICE%`, `%SW_ALERT_OLD_PRICE%`, `%SW_ALERT_CURRENCY%` | New price, previous price (price drop), currency code |
| `%SW_ALERT_TYPE%` | `back_in_stock` or `price_drop` |
| `%SW_ALERT_UNSUBSCRIBE_URL%` | Cancels this alert |

3. Repeat with the event `price_drop`. Allow contacts to enter the automation more than once.

The contact gets the tag `sw-alert-back-in-stock` or `sw-alert-price-drop` when the alert is confirmed,
for segments.

## When alerts are sent

- **Back in stock**: when the product can be bought again and still can after the settle time. Stock
  that jumps between 0 and 1 sends one alert. Each alert is sent once; afterwards the shopper subscribes
  again if they want.
- **Price drop**: when the price (as an anonymous visitor sees it, default customer group) is at least
  the threshold below the price at subscription, or below the shopper's target price (Store API).
  Wishlists: at least the threshold below the last reported price.
- Changes made in the administration, by imports and APIs and by orders count. Prices of advanced price
  rules are not used.

## Consent and privacy

An alert is the shopper's consent to **this notification**, not to marketing. With *Notification only*
there is no checkbox and the contact only joins the notification list. With *Optional newsletter
checkbox* a ticked box also subscribes the newsletter (with Shopware's newsletter double opt-in);
unticked, the alert stays a notification. With *Newsletter checkbox required* the form cannot be sent
without it. Wishlist price drops go only to customers who subscribed to the newsletter.

Erasing a person deletes their alerts; the export lists them; anonymising a contact empties the
`SW_ALERT_*` fields. Sent, expired and cancelled alerts are deleted after 30 days. See
[Privacy](12-privacy.md).

## Alerts in the administration

*Show alerts* lists the alerts with filters (type, status, product, sales channel), the most wanted
products and a *Cancel* button for open alerts.

Back to the [contents](index.md)
