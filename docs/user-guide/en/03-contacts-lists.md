# Contacts, lists and consent

> **Admin path**: connection > *Contacts and lists*
> **ActiveCampaign plan**: every plan
> **Module**: *Contacts and lists* (on by default)

![list mappings](../img/03-list-mappings.png)

![storefront newsletter topics](../img/04-storefront-newsletter-topics.png)

## Who becomes a contact

- **Customers** of the connection's sales channels and **newsletter recipients**. The e-mail address
  is the key: a newsletter recipient with a customer account is the same contact.
- **Guests** only when *Synchronise guest customers* is on (off by default). Guests are never put on a
  list unless they subscribed to the newsletter.
- Standard fields: e-mail, first and last name and the phone number of the default billing address.
  Names and phone can be switched off (*Personal data sent to ActiveCampaign*). Further values come
  from the [field mapping](04-field-mapping-tags.md).
- A note with a link to the customer in the administration (option, on by default).

## Consent model

The consent is Shopware's newsletter subscription:

| Newsletter status in Shopware | Meaning | Lists that need consent |
|---|---|---|
| Subscribed and confirmed (double opt-in), or subscribed directly | consent | subscribed (active) |
| Unsubscribed | withdrawn | unsubscribed |
| Double opt-in mail sent, not confirmed | no consent | not sent |
| No subscription | no consent | not sent |

A newsletter recipient without consent is not sent at all. Shopware sends the double opt-in
confirmation mail (*Settings > Newsletter*); the plugin never sends a second one.

## List mappings

A list mapping decides which list a contact goes to: audience (*newsletter recipients*, *customers*
or *any*), sales channel, language and customer group (empty = any) → ActiveCampaign list. Mappings
add up: a contact goes on every list whose mapping matches. When no newsletter mapping matches, the
connection's **default list** is used.

Every mapping needs newsletter consent. Only a *customer* mapping can be saved without the consent
requirement (for example for a transactional "customers" list); you are legally responsible for that
choice.

## Newsletter topics (customer preferences)

Customers can choose which lists ("topics") they receive on top of the one newsletter consent:

1. Edit a list mapping and switch on **Customer can manage**. Optionally switch on **Offer at
   signup**, set a **position** and a **label and description** per language.
2. The storefront account gets the page **Newsletter topics** (entry in the account menu). The
   customer subscribes and unsubscribes per list; *Unsubscribe from all* withdraws the newsletter
   consent.
3. Registration and checkout show the consent checkbox with a choice of the lists offered at signup.

Unsubscribing from one list always wins for that list. Subscribing to a list that needs consent
starts Shopware's newsletter double opt-in when the customer has not consented yet; the list then
shows *Waiting for confirmation*. A change that has not reached ActiveCampaign yet shows *Being
updated*.

## E-mail changes and deletes

- A changed e-mail address updates the existing contact. When another contact already has the new
  address, both are merged in ActiveCampaign.
- *When a customer or recipient is deleted*: **delete** the contact (default), **anonymise** it or
  **keep** it. See [Privacy](12-privacy.md).

## Historical import

Existing customers and subscribers are sent with a full synchronisation: connection > *Sync* (or
*Marketing > ActiveCampaign > Maintenance > Full synchronisation*). The import uses ActiveCampaign's
bulk import (250 contacts per request) on the bulk queue and does not start automations. The card
*Contact import* shows the result and lets you retry failed contacts.

Next: [Field mapping and tags](04-field-mapping-tags.md)
