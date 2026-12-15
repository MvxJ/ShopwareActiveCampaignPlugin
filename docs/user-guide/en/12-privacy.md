# Privacy (GDPR)

This page is the merchant's summary. The full description for data protection officers (data flows,
sub-processor, cookies, retention, a record of processing template) is in
[docs/privacy.md](../../privacy.md) (English).

- **Direct connection**: data goes from your shop's server straight to your ActiveCampaign account.
  There is no service of the plugin vendor in between. ActiveCampaign is your processor; conclude its
  data processing agreement.
- **Consent first**: contacts go on lists only with newsletter consent ([Contacts](03-contacts-lists.md)),
  tracking and embedded forms run only after cookie consent ([Tracking](06-tracking.md)), abandoned
  carts by default only with marketing consent.
- **Data minimisation**: names, phone and the identification of logged-in visitors can be switched off
  per connection; field mappings are opt-in.
- **Deleting a customer**: the contact is deleted (default), anonymised or kept, per connection.
  Deleted addresses are remembered as a keyed hash so they are not sent again by accident.
- **Right of access and erasure**: customer detail > *ActiveCampaign* > *Privacy*: **Export data**
  (consents, local data and the live ActiveCampaign data as JSON) and **Erase ActiveCampaign data**.
  Needs the permission *ActiveCampaign privacy*.
- **Retention** (plugin configuration, *Privacy and retention*): event log, form values, failed webhook
  events, cart history, sync errors and unlinked remote contacts are deleted automatically after the
  configured days.
- **Logs** mask e-mail addresses, phone numbers, names, addresses and keys.

Next: [Monitoring](13-monitoring.md)
