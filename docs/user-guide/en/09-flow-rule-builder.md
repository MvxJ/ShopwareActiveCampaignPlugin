# Flow Builder and Rule Builder

## Flow Builder

> **Admin path**: *Automation > Flow Builder* (Shopware 6.6: *Settings > Flow Builder*), action group and triggers **ActiveCampaign**
> **ActiveCampaign plan**: every plan; automation actions need a plan with automations
> **Module**: *Flow Builder* (off by default)

![flow builder](../img/08-flow-builder.png)

**Actions** (on every trigger with a customer or an order, and on the ActiveCampaign triggers):

| Action | Effect in ActiveCampaign |
|---|---|
| Add tags / remove tags | Tags on the contact (created when needed) |
| Subscribe to list / unsubscribe from list | List status of the contact |
| Add to automation / remove from automation | Starts or ends an automation for the contact |
| Track event | An event in event tracking |
| Set contact field | One standard or custom field |

Actions run in the background and never stop the other actions of a flow. Lists, automations and
fields belong to one account: choose the connection in the action. *Subscribe to list* and *Track
event* run only with newsletter consent, unless you choose *The shop has another legal basis*.

**Triggers** (need the [webhooks](07-webhooks.md)): *Contact subscribed*, *Contact unsubscribed*,
*Tag added*, *Tag removed* and, with CRM, *Deal updated*. They can send mails to the customer and use
every customer action. Example: tag `vip` added in ActiveCampaign → assign the customer group "VIP".

## Rule Builder

> **Admin path**: *Automation > Rule Builder* (Shopware 6.6: *Settings > Rule Builder*), condition group **ActiveCampaign**
> **ActiveCampaign plan**: every plan; scores need lead scoring
> **Module**: *Rule Builder* (off by default)

![rule builder](../img/10-rule-builder.png)

| Condition | Example |
|---|---|
| ActiveCampaign tag | Customer has the tag `vip` |
| ActiveCampaign list | Customer is subscribed to "Offers" |
| ActiveCampaign bounce | E-mail bounced (hard or soft) |
| ActiveCampaign score | Lead score is at least 50 |

Use them wherever rules work: promotions, prices, shipping and payment methods, flows. Example: a
promotion for customers with the tag `vip`.

Rules never call ActiveCampaign while a customer shops: they read data the plugin stores from
webhooks, an hourly update and a refresh after each login. Anonymous visitors never match.

Next: [CRM and custom objects](10-crm-custom-objects.md)
