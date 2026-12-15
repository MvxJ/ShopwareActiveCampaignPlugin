# Release 1.0.0 checklist

The plugin stays on `0.x` until everything below is done. 1.0.0 is the first Shopware Store release.
Nothing in this repository publishes anything: the owner performs the Store and release steps.

## 1. Verify against a real ActiveCampaign account (`@todo sandbox`)

The plugin was built against the documented API and a fake server. These assumptions are marked
`@todo sandbox` in the code and must be checked with a sandbox account (the nightly contract test
covers the response shapes once the secrets `AC_SANDBOX_URL` and `AC_SANDBOX_KEY` are set, see
[development.md](../developer/development.md#tests)). List them with `grep -rn "@todo sandbox" src`.

- [ ] **Connection test and plans**: status codes of plans without CRM (deals) and without custom
      objects (402/403 assumed); account info shape
- [ ] **Contacts**: error of `PUT contacts/{id}` with an address another contact owns (422 assumed), merge
      errors, `GET /import/info` status values, error answers for unknown contacts
- [ ] **Lists**: a status 2 sent for a list the contact was never on shows as "unsubscribed"
- [ ] **Fields**: sideloaded `fieldOptions`/`fieldRels` of `GET /fields`; value formats of multi select,
      date and time and currency fields in `contact/sync` and `bulk_import`
- [ ] **Tags**: `POST /tags` with a duplicate name, `POST contactTags` for an existing pair, whether
      `bulk_import` creates unknown tags
- [ ] **DeepData**: "already exists" error of the e-commerce connection, 422 of a duplicate customer
      address, zero-decimal currencies (JPY), whether deleting an e-commerce customer deletes its orders
- [ ] **Abandoned carts**: the "Abandons cart" automation, recovered state after conversion, `orderUrl` as
      cart block link, `abandonedDate` format
- [ ] **Product catalog**: `bulkUpsertProducts` response and partial errors, maximum products per
      request, `isDeleted` hides products from blocks, price format, images, description length
- [ ] **Tracking**: event tracking answers (unknown contact, unknown event, wrong key), tracking code,
      domain and event name responses, `setAccount` id vs event `actid`, prism cookie names,
      `setEmail` before `process`, `setTrackByDefault(false)` on a loaded script
- [ ] **Webhooks**: field keys of deliveries (`contact[fields]`, tag key, `bounce[type]`), `date_time`
      time zone, signature encoding and header
- [ ] **Flow Builder**: a contact already in an automation (422 assumed), `contactAutomations` shape and
      status values, `deal_update` keys
- [ ] **CRM**: default stages of a new pipeline, omitted `owner`, already linked contact error,
      `accounts?search=` semantics, `ownerType: deal` and task due date format, singular keys of the
      custom field meta resources, note `reltype: Subscriber`, CRM plan probe
- [ ] **Custom objects**: records by external id on the API host, PUT with the fields of GET, limits,
      deleting a contact deletes its records
- [ ] **Rule Builder**: `GET /contacts` filters `tagid`, `listid`, `status`; shapes of
      `contacts/{id}/contactLists` and `scoreValues`; `reltype` values of `GET /scores`
- [ ] **CMS forms**: `POST /contactAutomations` answer for a contact already in the automation, embed
      code and host of floating and modal forms, form type in `GET /forms`
- [ ] **Administration**: shapes of `contactLists`, `scoreValues` and `activities` in the customer tab,
      application URL of a contact
- [ ] **Reports**: `/ai/ecom/revenueSummary` shape, conversions list path and `with_counts` fields,
      campaign status and type codes
- [ ] **Privacy**: placeholder domain `.invalid` for anonymised contacts, partial `PUT ecomCustomers/{id}`
- [ ] **Coupon codes**: payload of the automation *Webhook* action (form-encoded `contact[id]`,
      `contact[email]`, with or without `type`; log one request), whether ActiveCampaign retries a non-2xx
      answer, `POST /fieldValues` on a text field followed by "Wait until SW_COUPON_<KEY> is not blank" in
      a real automation (time from entering the automation to the e-mail with `%SW_COUPON_<KEY>%`), the
      event `coupon_redeemed` and the tag on the contact after a storefront order with the code

- [ ] **Product alerts**: event tracking records `back_in_stock` / `price_drop` for a contact created
      by `contact/sync` a moment before; an automation "event occurs" sends its e-mail to a contact that is
      only on the notification list; the e-mail shows the `SW_ALERT_*` fields written right before the
      event (and a second alert after `contactGapMinutes` shows the new values); the README recipe works
      as written

- [ ] **SMS/WhatsApp consents**: whether `contact/sync` + `contactLists` (status 1) on an SMS list skips
      ActiveCampaign's SMS confirmation text (keep the SMS list off by default and the admin warning
      otherwise); whether `update` webhooks deliver the values of `SW_SMS_CONSENT` /
      `SW_WHATSAPP_CONSENT` in `contact[fields]` and whether an SMS STOP reply arrives as `unsubscribe` of
      the SMS list; that an automation condition `SW_SMS_CONSENT is granted` and the E.164 phone work for
      a real SMS send

- [ ] **Migration from another integration**: `service`, connection names and field personalization tags
      of Mothership, Automation People and the ActiveCampaign app for Shopware (update
      `KnownIntegrations`); `GET /contacts` with `id_greater` + `orders[id]=ASC` and with `listid` +
      `status=2`; `orders[updated_date]=DESC` and the date attribute of `GET /ecomOrders`; that
      `PUT /ecomOrders/{id}` and `PUT /ecomCustomers/{id}` of the plugin in an adopted DeepData connection
      keep the external ids and the automations of the previous integration; a dry run and apply on an
      account with real Mothership data and a full sync afterwards without new contacts or orders

Fix what differs, remove the `@todo sandbox` markers and the "Not verified" notes in
[reference.md](../developer/reference.md).

## 2. Owner decisions

- [ ] **Developer prefix**: register or confirm the prefix `Mvx` in the Shopware Account; it must match
      the technical name `MvxActiveCampaign` (the composer vendor `mvxj` may differ)
- [ ] **Manufacturer**: name in `composer.json` `authors` (currently a person) and in the Account
- [ ] **Manufacturer and support links**: `extra.manufacturerLink` and `extra.supportLink` point to the
      GitHub repository; replace them with the final website and support address
- [ ] **Price and licence model** (rent with trial, one-time purchase, free) in the Account
- [ ] **Translations**: native review of the German listing, user guide and administration snippets
      (Store reviewers read German), and of the Polish texts
- [ ] **Changelog**: move the 0.x history from `CHANGELOG_*.md` to `docs/developer/changelog-0.x.md` at
      1.0.0, or keep it
- [ ] **Video**: record it from [video-script.md](video-script.md), or publish without one

## 3. Release

- [ ] Bump `composer.json` to `1.0.0`; put [changelog-1.0.0.en.md](changelog-1.0.0.en.md) and
      [changelog-1.0.0.de.md](changelog-1.0.0.de.md) at the top of the changelogs
- [ ] CI green; run *Actions > Release > Run workflow* with `dry_run` and check the zip artifact
- [ ] Install the zip in clean 6.6 and 6.7 shops ([review-checklist.md](review-checklist.md#manual-checks-before-every-store-upload))
- [ ] Generate the screenshots ([screenshots.md](screenshots.md))
- [ ] Push the tag `v1.0.0` (the release workflow creates the GitHub release with the zip)

## 4. Shopware Account

- [ ] Create the extension (technical name `MvxActiveCampaign`), category, languages en and de
- [ ] Fill in the listing from [listing.en.md](listing.en.md) and [listing.de.md](listing.de.md):
      descriptions, feature table, requirements ("not for Shopware SaaS"), installation manual
- [ ] Upload icon, screenshots with captions, video, banner
- [ ] Set price and licence
- [ ] Upload the zip of the GitHub release, submit for review, answer the reviewer's notes
