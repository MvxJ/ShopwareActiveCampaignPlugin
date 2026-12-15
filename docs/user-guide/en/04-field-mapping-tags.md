# Field mapping and tags

> **Admin path**: connection > *Contacts and lists* > *Field mapping* / *Tags*
> **ActiveCampaign plan**: every plan
> **Module**: *Contacts and lists*

![field mapping](../img/02-field-mapping.png)

## Field mapping

Each mapping writes one Shopware value into one ActiveCampaign custom contact field.

- **Sources**: customer data (customer number, salutation, title, company, birthday, group, tags, VAT
  id, ...), the default billing and shipping address, custom fields of customers and addresses, order
  statistics (order count, lifetime value, average order value, last order date, favourite
  category), context (sales channel, language, currency, storefront and cart URL) and constants.
- **Transformations** (in order): date format, lowercase, uppercase, trim, truncate, value map,
  yes/no, fallback and join. The value is then written in the format of the field type.
- **Create ActiveCampaign field**: proposes title, type and options from the chosen source and creates
  the field. *Add missing options* adds the options of a Shopware select field that the ActiveCampaign
  field lacks (options are never removed).
- **Preview**: choose a customer to see exactly what would be sent and whether it would be sent.
- **Default mappings**: every new connection gets mappings for sales channel, language, customer group,
  customer number, birthday, order statistics, storefront and cart URL (fields with the tag `SW_*`).
- **Direction**: *Shopware → ActiveCampaign* (default), *ActiveCampaign → Shopware* or *Both*; the
  inbound directions need the [webhooks](07-webhooks.md).

Empty values are not sent, so they never delete data in ActiveCampaign. After a change the page
offers **Synchronise contacts**; otherwise each contact gets the new values with its next change.

## Tags

- **Tag rules**: a Rule Builder rule + *add* or *remove* + tag name. Customer conditions (group,
  address, country, tags, order count, days since last order, age, ...), sales channel, language and
  date conditions work; cart and order conditions never match and are marked on the page.
- **Event tags**: `registered`, `first-order` and `newsletter`, each can be switched off or renamed.
- **Default tags** of the connection are added to every contact.
- **Prefix** (default `shopware:`) is put in front of rule and event tags.
- **Manual tags are safe**: the plugin removes only tags it added itself, never tags that were on the
  contact before.

After a rule change the page offers **Re-check tags**. Rules with time-based conditions (days since,
age, birthday, date range) are re-checked daily.

Next: [E-commerce (DeepData) and product catalog](05-ecommerce-catalog.md)
