# Coupon codes for automations

> **Admin path**: connection > *Contacts* tab > *Coupon codes* > *Manage coupon campaigns*
> **ActiveCampaign plan**: every plan (the tracked event needs event tracking)
> **Module**: *Coupon codes* (off by default)

A coupon campaign gives every ActiveCampaign contact **one unique, single-use Shopware code** and
writes it into a contact field. Your automations (welcome, win-back, abandoned cart, birthday) use the
field's personalization tag, e.g. `%SW_COUPON_WELCOME%`, in their e-mails. Nobody copies codes by hand.

## Set up a campaign

1. In Shopware, create a promotion under *Marketing > Promotions* with **Use codes** and **Individual
   codes** switched on and a code pattern (e.g. `WELCOME-%s%s%s%s%s%d`). Its discounts, conditions and
   validity apply to every code. You do not need to generate codes: the plugin does that.
2. Switch on the module *Coupon codes* in the plugin configuration and on the connection.
3. Open *Manage coupon campaigns*, click **Add campaign** and enter a name, a **key** (e.g. `welcome`;
   it cannot be changed later) and the promotion.
4. Choose a text field of ActiveCampaign, or save and click **Create field SW_COUPON_WELCOME**.
5. Optional: low watermark and codes per refill, a maximum number of codes, a validity per code in days,
   the tag added when the code is used and the tracked event `coupon_redeemed`.

## How contacts get their code

| Trigger | Setup | Timing |
|---|---|---|
| CMS form | In the form element, choose the *Coupon campaign* | The code is in the field **before** the contact enters the form's automation, usually within seconds |
| Flow Builder | Action *ActiveCampaign: give coupon code* with the campaign | Queued like the other flow actions (about 15 seconds) |
| ActiveCampaign automation | See below | A few seconds after the contact enters the automation |
| Command line | `bin/console mvx-active-campaign:coupons:issue welcome anna@example.com` | At once |

**One contact, one code per campaign.** A contact who asks again gets the same code. A new code is
only given when the old one cannot be used any more: it was used in an order, deleted in Shopware,
its own validity ended or the campaign now uses another promotion.

### From an ActiveCampaign automation

1. On the campaign, click **Show URL for automations** and copy the URL (editors only; it contains the
   connection's secret webhook token).
2. In the automation, add the action **Webhook** with that URL.
3. Add the next step **Wait until** the condition *SW_COUPON_WELCOME is not blank* is met, then the
   e-mail with `%SW_COUPON_WELCOME%`.

The shop must be reachable over https (the same requirements as [webhooks](07-webhooks.md#requirements)).
Rotating the webhook token changes this URL too: update the automations afterwards.

## Pool and alerts

The plugin keeps enough free codes: every 15 minutes, and after a code was given, a pool below the low
watermark gets a new batch of codes (never more than the maximum). **Refill now** does it at once.

| Status | Meaning |
|---|---|
| OK | Enough free codes |
| Running low | Fewer free codes than the low watermark, e.g. because the maximum is reached |
| Exhausted | No free code: contacts wait (the request is retried) until the pool is refilled |
| Broken | The promotion is missing, inactive, expired or without individual codes, or its pattern allows no further codes |

Exhausted and broken campaigns are shown on the campaign page, on the connection card, in the health
check (`mvx-active-campaign:health`) and in the log.

## When a code is used

When a customer uses a code in a storefront or headless checkout, the plugin marks it as redeemed and
adds the tag (default `coupon-redeemed-<key>`) to the contact that received the code, also when the
order was placed with another e-mail address. With *Track the event coupon_redeemed*, event tracking
of the connection and the customer's tracking consent, the event `coupon_redeemed` is sent too.
Orders created in the administration do not count.

## Validity per code

With *Code valid for (days)*, a code expires that many days after it was given out: the plugin blocks
it in Shopware (the checkout refuses it like a used code) at the next run of the 15-minute task.
Without it, only the promotion's own validity applies.

## Privacy

The plugin stores no e-mail address with a code, only a keyed hash. Erasing a person removes the link
between the person and the code (the code is never given to anyone else); the export lists the person's
codes. Anonymising a contact in ActiveCampaign also empties the coupon fields. The customer name that
Shopware writes to a used code belongs to the order data of Shopware.

Back to the [contents](index.md)
