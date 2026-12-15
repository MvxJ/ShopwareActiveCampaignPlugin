# Reports and dashboard

## Dashboard

> **Admin path**: *Marketing > ActiveCampaign*

![dashboard](../img/05-dashboard.png)

Per connection: status, synced, pending, failed, given-up and skipped records per type, the last
errors, a rate limit pause, webhook and tracking setup, open resync prompts and the latest resync run,
and the size of the plugin queues. Quick actions: *Retry failed* and *Resync*. The page refreshes every
30 seconds.

- **Sync records**: every record with its status, filters, *Retry* and *Send again*, and a detail with
  the error and the data that would be sent now.
- **Event log**: warnings, errors and audited actions (kept 30 days by default).
- **Maintenance**: module switches, plugin version, full synchronisation.
- **Customer and order detail > ActiveCampaign**: contact with link, tags, lists, automations, scores
  and recent activities, sync status and **Sync now**. Customer and order lists show an
  *ActiveCampaign* column with the sync status.

## Reports

> **Admin path**: *Marketing > ActiveCampaign > Reports*
> **ActiveCampaign plan**: every plan; goals, conversions and revenue depend on the plan

![reports](../img/07-reports.png)

| Tab | Numbers |
|---|---|
| Campaigns | Recipients, open rate, click rate, unsubscribe rate, bounces of campaigns sent in the range |
| Automations | Status, entered, exited, still in the automation |
| Goals & conversions | Goals reached and conversion totals |
| E-commerce | Revenue recorded in ActiveCampaign, revenue attributed to campaigns, orders, average order value, revenue per day and per campaign, top products |

Opening a report never calls ActiveCampaign: numbers come from a snapshot that is refreshed every six
hours and with **Refresh data**.

**Revenue per campaign**: add `?campaignCode=ac-<campaign id>` to the shop links in your ActiveCampaign
campaigns. Orders whose campaign code starts with the prefix (plugin configuration *Reports*, default
`ac`) are attributed to that campaign.

The Shopware dashboard gets a card with the ActiveCampaign revenue of the last 30 days.

Next: [Privacy](12-privacy.md)
