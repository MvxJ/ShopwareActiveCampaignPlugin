# Uninstalling

*Extensions > My extensions > ActiveCampaign Integration > Uninstall*.

| | Keep user data | Remove all data |
|---|---|---|
| Plugin tables (connections, mappings, sync state, log, form submissions, ...) | kept | deleted |
| Plugin configuration | kept | deleted |
| Queued plugin messages, scheduled tasks | kept | deleted |
| Mail template and flow of the form double opt-in, flows with ActiveCampaign triggers, ActiveCampaign actions in other flows | kept | deleted |
| Webhooks of the plugin in ActiveCampaign | deleted | deleted |

A reinstall with kept data continues where it stopped and registers the webhooks again.

**What stays in ActiveCampaign**: contacts, lists, tags, custom fields, DeepData customers and orders,
products, deals, accounts, custom object schemas and records, tracking domains and event names.
Before uninstalling you can remove the DeepData connection and webhooks with
`bin/console mvx-active-campaign:cleanup-remote --only=all`, or delete each connection in the
administration.

**Deactivating** the plugin stops all syncing, but the webhooks stay registered; changes in
ActiveCampaign during that time are lost.

Back to the [contents](index.md).
