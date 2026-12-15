# Installation and requirements

## Requirements

- Shopware 6.6 or 6.7, **self-hosted or Shopware PaaS**. Shopware SaaS (cloud) is not supported,
  because the plugin needs its own message worker, scheduled tasks and database tables.
- PHP 8.2 or newer with the `sodium` extension (standard in PHP).
- A running **message worker** and **scheduled tasks** (see below). Without them nothing reaches
  ActiveCampaign.
- An ActiveCampaign account. Some modules need a higher plan, see the
  [module table](index.md#modules-at-a-glance).

## Installing

**From the Shopware Store**: *Extensions > Store*, search for "ActiveCampaign Integration", install and
activate.

**From a zip file**: *Extensions > My extensions > Upload extension*, choose the zip, then *Install*
and *Activate*.

**On the command line** (zip unpacked to `custom/plugins/MvxActiveCampaign`):

```bash
bin/console plugin:refresh
bin/console plugin:install --activate MvxActiveCampaign
bin/console cache:clear
```

Installing and activating the plugin changes nothing in your shop and does not contact
ActiveCampaign. The plugin starts working when you create a connection.

## Message worker and scheduled tasks

The plugin sends everything through Shopware's message queue. Your host or agency sets up a worker
that also consumes the two plugin queues, for example with supervisor:

```bash
bin/console messenger:consume async low_priority activecampaign activecampaign_bulk --time-limit=3600 --memory-limit=512M
bin/console scheduled-task:run
```

`activecampaign` carries live changes, `activecampaign_bulk` the large imports, so a historical import
never delays a new order. Without a command line worker the administration worker processes the
queues while somebody has the administration open, which is only suitable for testing.

Recommended for production: set the variable `MVX_ACTIVE_CAMPAIGN_SECRET_KEY` in `.env.local`
(`openssl rand -base64 32`) and keep it identical on every server and in backups. It encrypts the
stored API keys. Without it the key is derived from `APP_SECRET`; if that changes, the API keys must
be entered again.

## Where to find the plugin

- **Plugin configuration**: *Extensions > My extensions > ActiveCampaign Integration > Configure*.
  Switches the modules on and off (globally or per sales channel) and holds the retention and
  diagnostics settings.
- **ActiveCampaign module**: *Marketing > ActiveCampaign* (also linked from *Settings > Extensions*):
  dashboard, connections, reports, sync records, event log and maintenance.
- **Customer and order detail**: tab *ActiveCampaign* with the contact, its lists and tags, and
  *Sync now*.

## Permissions

*Settings > Users & permissions*, group *Marketing*, entry *ActiveCampaign*:

| Role | Can |
|---|---|
| Viewer | See the dashboard, connections, mappings, reports, sync records and the event log |
| Editor | Change connections and mappings, retry, resend, resync, "Sync now", refresh reports |
| Creator | Create connections |
| Deleter | Delete connections |

The additional permission **ActiveCampaign privacy** is needed for the privacy card of a customer
(consents, data export, erasure). The e-commerce report also needs the permission to read orders.

Next: [Connecting ActiveCampaign](02-connection.md)
