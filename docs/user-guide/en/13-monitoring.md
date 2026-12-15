# Monitoring

> **Admin path**: *Marketing > ActiveCampaign* (dashboard, *Sync records*, *Event log*)

![sync records](../img/06-sync-records.png)

## Sync status

Every record has a status: **pending** (queued), **synced**, **failed** (retried after 1 min, 5 min,
30 min, 2 h and 12 h), **given up** (after six failures or a validation error) or **skipped** (on
purpose, for example no consent or module off). Failed and given-up records can be retried from the
dashboard or *Sync records*.

## Outage alerts

When a connection fails for longer than *healthAlertMinutes* (plugin configuration *Diagnostics*,
default 30 minutes, 0 = off), the administration shows a notification and a critical log entry is
written; a second notification follows when it works again. Your host can route the critical log
entry to e-mail, see [developer docs](../../developer/cli.md#logging-and-monitoring).

## Command line and monitoring tools

```bash
bin/console mvx-active-campaign:status        # connections, sync counts, queues
bin/console mvx-active-campaign:health        # exit code 0 OK, 1 WARNING, 2 CRITICAL, 3 UNKNOWN
bin/console mvx-active-campaign:sync:retry-failed
bin/console mvx-active-campaign:sync:full --connection=<id>
```

`health` works with Nagios, Icinga or cron; uptime monitors can call
`GET /api/_action/mvx-active-campaign/health` (HTTP 503 when critical). All commands are described in
the [command reference](../../developer/cli.md).

Next: [Troubleshooting](14-troubleshooting.md)
