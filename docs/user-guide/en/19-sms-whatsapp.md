# Phone numbers and SMS/WhatsApp consents

> **Admin path**: connection > *Contacts and lists* tab > *SMS & WhatsApp consents*
> **ActiveCampaign plan**: every plan (custom fields); sending SMS needs ActiveCampaign's SMS add-on
> **Module**: part of *Contacts and lists* (the consents are off by default)

The plugin sends the phone number of your contacts in international format (E.164, e.g.
`+48600123456`) and collects **separate** consents for SMS and WhatsApp at registration, checkout, on
the account page and in CMS forms. The consent goes to ActiveCampaign as contact fields, so your
automations can send SMS or WhatsApp messages only to people who agreed. The SMS consent is always
independent of the e-mail (newsletter) consent.

## Phone numbers in E.164

Every contact's phone (default billing address) is converted before it is sent:

| Typed in the shop | Country of the address | Sent to ActiveCampaign |
|---|---|---|
| `600 123 456` | Poland | `+48600123456` |
| `0048 600 123 456` or `+48 600-123-456` | any | `+48600123456` |
| `0151 2345678` | Germany | `+491512345678` (trunk 0 removed) |
| `06 1234 5678` | Italy | `+390612345678` (Italy keeps the 0) |
| `48600123456` | Poland | `+48600123456` (calling code not added twice) |
| `call me`, `12345`, number of an unknown country | | nothing (the number stays in Shopware) |

The country comes from the billing address, else from the sales channel, else from the *Default
country for phone numbers* of the connection. About 60 countries are known (EU/EEA, Switzerland, UK,
North America, Australia and more). When your project installs `giggsey/libphonenumber-for-php`, its
full validation is used instead. A number that cannot be converted is not sent, so ActiveCampaign
data stays clean.

If you switch off *Phone number* under *Personal data sent to ActiveCampaign* on the connection, no
phone is sent and the SMS/WhatsApp consents cannot be switched on.

## Set up the consents

1. On the connection, open the *Contacts and lists* tab, card *SMS & WhatsApp consents*.
2. Switch on **Collect SMS/WhatsApp consents**, choose the channels (SMS, WhatsApp) and where the
   checkboxes are shown (registration, checkout, account page). Save.
3. Saving creates the ActiveCampaign fields `SW_SMS_CONSENT`, `SW_SMS_CONSENT_DATE`,
   `SW_WHATSAPP_CONSENT` and `SW_WHATSAPP_CONSENT_DATE` (or use **Create fields**).
4. Optional: change the checkbox texts. Empty means the default text of the storefront snippets
   (`mvx-active-campaign.channelConsent.sms.label`), which tells the shopper how to withdraw.
5. In ActiveCampaign, start your SMS automations with the condition `SW_SMS_CONSENT` *is*
   `granted` (WhatsApp: `SW_WHATSAPP_CONSENT`).

| Setting | Default | Meaning |
|---|---|---|
| Channels | SMS | Which checkboxes are offered |
| Checkboxes shown at | registration, checkout, account page | Capture points (CMS forms are set per form) |
| Tag consenting contacts | on | Tag `sw-sms-consent` / `sw-whatsapp-consent` while the consent is granted |
| Default country for phone numbers | none | For national numbers when the address has no country |
| ActiveCampaign SMS list | none | Optional and **experimental**, see below |

## What the shopper sees

- **Registration and checkout**: below the newsletter checkbox, one checkbox per channel and a phone
  field (prefilled with the billing number). The checkbox is never ticked in advance. When a box is
  ticked and the number cannot be converted, the form shows an error and nothing is saved.
- **Account page** *Newsletter topics*: the card *SMS & WhatsApp* shows the consents, the phone and
  lets the customer withdraw (untick and save) or give a consent again. The menu entry also appears
  when no newsletter topic can be managed.
- **CMS forms**: in the form element, choose *SMS/WhatsApp checkboxes* (SMS, or SMS and WhatsApp) and
  add a phone field. The consent is stored when the submission is processed, i.e. after the e-mail
  double opt-in when that is used.

## What ActiveCampaign gets

| Situation | `SW_SMS_CONSENT` | `SW_SMS_CONSENT_DATE` | Tag | SMS list (optional) |
|---|---|---|---|---|
| no consent ever given | not sent | not sent | none | not sent |
| consent granted | `granted` | date of the grant | `sw-sms-consent` | subscribed |
| consent withdrawn | empty | date of the withdrawal | removed | unsubscribed |

A contact without SMS consent never gets the flag, also when it has a newsletter consent. A value
you set in ActiveCampaign yourself is not touched until the shopper gives or withdraws a consent in
the shop. The phone of a granted consent wins over the billing number.

**Withdrawals** in the account, through the Store API or in ActiveCampaign are sent at once. In
ActiveCampaign, an unsubscribe from the configured SMS list (e.g. a STOP reply) or emptying
`SW_SMS_CONSENT` / `SW_WHATSAPP_CONSENT` withdraws the consent in Shopware (webhooks *unsubscribe* and
*update* must be on). A consent **given** in ActiveCampaign is never taken over: consent comes only
from the shop's own checkboxes.

## SMS list (experimental)

SMS consent in ActiveCampaign can also live on an SMS list. When you choose an *ActiveCampaign SMS
list*, contacts with SMS consent are subscribed to it and withdrawals unsubscribe them. This is off by
default: subscribing through the API may skip ActiveCampaign's own SMS confirmation, and ActiveCampaign
may still send its own confirmation text. Check the behaviour in your ActiveCampaign account before you
use it. WhatsApp has no list in the ActiveCampaign API, only the field and the tag.

## Proof and privacy

Each consent is stored per sales channel and e-mail address in Shopware with time, source
(registration, checkout, account, Store API, form, ActiveCampaign), the text shown and its hash, the
phone number and a keyed hash of the IP address. Earlier grants and withdrawals stay in a history (the
last 20). Consents are kept as proof while the person's data exists, also after the customer account is
deleted; a data subject erasure deletes them and the export lists them. Shopware sends no SMS itself and
has no SMS double opt-in. See [Privacy and GDPR](12-privacy.md).
