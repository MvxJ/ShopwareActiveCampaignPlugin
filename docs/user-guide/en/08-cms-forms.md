# CMS forms (Shopping Experiences)

> **Admin path**: *Content > Shopping Experiences*, block category **ActiveCampaign**; settings in
> connection > *Forms and events*
> **ActiveCampaign plan**: every plan
> **Module**: *CMS forms* (off by default)

![cms form element](../img/11-cms-form-element.png)

![storefront cms form](../img/09-storefront-cms-form.png)

## Blocks

| Block | Use it for |
|---|---|
| ActiveCampaign form | A native form with your fields, list, tags, automation, consent text and messages |
| ActiveCampaign newsletter sign-up | A ready newsletter form: e-mail, optional first name, a list |
| ActiveCampaign form (embed) | A form designed in ActiveCampaign, loaded only after cookie consent |
| Text, image and ActiveCampaign form | Three columns with a newsletter element |

Drag the block onto a layout, choose the connection and the list, save, and assign the layout to a
category or landing page as usual. A form element appears only in sales channels of its connection.

## Native or embedded?

**Native forms** (recommended) are rendered by Shopware: no ActiveCampaign script and no cookie are
needed, they use your shop's double opt-in and design, and they work in headless shops.

- Fields: e-mail (always), first name, last name, phone and your ActiveCampaign custom fields, with
  label, placeholder, required and width per field.
- A form with a list always shows the consent checkbox (default text with a link to the privacy page,
  or your own text). The consent text is stored with the submission as proof.
- Spam protection: Shopware's captchas, a hidden honeypot field and rate limits.
- **Double opt-in**: with the connection mode *Shopware*, the visitor gets the mail *ActiveCampaign
  form: double opt-in* (editable under *Settings > Email templates*, sent by the flow *ActiveCampaign
  form double opt-in*). Nothing reaches ActiveCampaign before the click.
- Logged-in customers get their e-mail and name prefilled. *Visibility* hides the form for logged-in
  or already subscribed visitors.

**Embedded forms** show a form built in ActiveCampaign (its lists, tags, double opt-in and design).
Its script is loaded only after the visitor allows the cookie *ActiveCampaign forms*; before, a
placeholder with a button to the cookie settings is shown. Enter the form host
(`youraccount.activehosted.com`, see the form's embed code). Embedded forms do not work headless.

## Shopware contact form

A switch in *Forms and events* (off by default) sends contact form requests to ActiveCampaign as a
contact with a tag (default `shopware-contact-form`), without a list. Subject and message are not sent.

Next: [Flow Builder and Rule Builder](09-flow-rule-builder.md)
