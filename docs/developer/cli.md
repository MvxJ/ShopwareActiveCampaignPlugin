# Command line, logging and monitoring

## Command line

Every command has `--help` with examples and works without interaction (`--no-interaction`, cron,
CI/CD). Commands that work per connection take `--connection=<id>` (default: every active
connection). `--format=json` prints only JSON on stdout (errors go to stderr). Exit codes: `0`
success, `1` failure (a connection failed, a run failed, a confirmation was declined), `2` invalid
options; `health` uses monitoring exit codes (below).

The commands keep the plugin's vendor prefix `mvx-active-campaign:` (no bare `activecampaign:*` names,
which other ActiveCampaign plugins may use). Names of the specification:

| Specification                         | Command                                                                  |
|---------------------------------------|--------------------------------------------------------------------------|
| `activecampaign:connection:test`      | `mvx-active-campaign:connection:test` (alias of `api:test`)              |
| `activecampaign:sync:full`            | `mvx-active-campaign:sync:full`                                          |
| `activecampaign:sync:retry-failed`    | `mvx-active-campaign:sync:retry-failed`                                  |
| `activecampaign:webhooks:register`    | `mvx-active-campaign:webhooks:register` (alias of `webhooks:refresh`)    |
| `activecampaign:metadata:refresh`     | `mvx-active-campaign:metadata:refresh`                                   |
| `activecampaign:status`               | `mvx-active-campaign:status`                                             |
| (health check)                        | `mvx-active-campaign:health`                                             |

```bash
# connection test: entered credentials (nothing stored) or the stored ones (result recorded)
AC_API_TOKEN=... bin/console mvx-active-campaign:connection:test --url=https://acme.api-us1.com
bin/console mvx-active-campaign:connection:test --all [--format=json]
bin/console mvx-active-campaign:connection:test --connection=<id>

# full synchronisation (the resync run of the Sync tab, processed by a bulk worker)
bin/console mvx-active-campaign:sync:full [--connection=<id>] [--sales-channel=<id>] [--type=contact --type=ecom_order]
bin/console mvx-active-campaign:sync:full --dry-run            # what would run, queues nothing
bin/console mvx-active-campaign:sync:full --force -n           # send everything again (asks without -n)
bin/console mvx-active-campaign:sync:full --wait --timeout=7200  # progress bar, exit 1 on a failed run or timeout

# failed records: queue them now, optionally also the given-up ones
bin/console mvx-active-campaign:sync:retry-failed [--entity=customer] [--include-given-up] [--dry-run]

# webhooks, metadata (lists, tags, fields, pipelines, schemas), status
bin/console mvx-active-campaign:webhooks:register [--connection=<id>]
bin/console mvx-active-campaign:metadata:refresh [--queue]
bin/console mvx-active-campaign:status [--format=json]

# migration from another integration: detect, dry run (report), apply after review, export
bin/console mvx-active-campaign:migration:detect [--connection=<id>] [--format=json]
bin/console mvx-active-campaign:migration:dry-run --mode=adopt --deep-data-connection=3 [--field=12 --field=13] [--no-sync] [--run-now]
bin/console mvx-active-campaign:migration:report [--run=<id>] [--format=table|json|csv] [> report.csv]
bin/console mvx-active-campaign:migration:apply --run=<id> [--no-sync] [--run-now]   # asks without -n
bin/console mvx-active-campaign:migration:apply --run=<id> --resume                   # continue a stopped run

# coupon codes: give a contact a code (same code when it has one), top up pools, show pools
bin/console mvx-active-campaign:coupons:issue welcome anna@example.com [--dry-run] [--connection=<id>]
bin/console mvx-active-campaign:coupons:refill [welcome] [--force] [--format=json]
bin/console mvx-active-campaign:coupons:status [--connection=<id>] [--format=json]
```

`--type` values: `contact`, `ecom_customer`, `ecom_order`, `product`, `account`, `deal`,
`custom_object`. `metadata:refresh` runs now (so its exit code tells whether ActiveCampaign answered);
`--queue` hands it to a worker like the hourly task. `status` reads the database only: the module
flags, per connection the status, the last test and its error, since when it fails, the synced,
pending, failed (retrying), given-up and skipped records and the last sync per type and the latest
resync run, and per transport the messages and the age of the oldest one. `coupons:status` and
`coupons:refill` exit with `1` when an active campaign is exhausted or broken.

The migration commands need exactly one connection (`--connection`, or the only active one).
`--mode` is `adopt`, `parallel` or `contacts_only`; `--run-now` processes the run in the command instead
of the bulk worker. `migration:apply` only applies a reviewed dry run younger than 24 hours (exit `1`
otherwise). See [Migration from another integration](reference.md#migration-from-another-integration).

Other commands: `mvx-active-campaign:cleanup-remote` (see [Two-way sync](reference.md#two-way-sync-webhooks)),
`mvx-active-campaign:privacy:erase` (see [Privacy](reference.md#privacy-gdpr)). Both, and `sync:full --force`,
ask for confirmation in interactive mode; `--no-interaction` (and `--force` for the first two) skips
it. A full reindex is `bin/console dal:refresh:index --only=activecampaign.contact,...` (see
[Record synchronisation](reference.md#record-synchronisation-indexers)).

## Logging and monitoring

- **Log channel** `activecampaign`: every layer logs there (masked: e-mail, phone, names, secrets).
  Warnings, errors, critical entries and audited actions also go to the event log
  (`activecampaign_log`, *Marketing > ActiveCampaign > Event log*), kept `logRetentionDays` days
  (default 30). The plugin adds no file handler; the shop's Monolog configuration decides where the
  channel goes. Example `config/packages/monolog.yaml` for a rotating file and e-mail alerts:

  ```yaml
  monolog:
      handlers:
          activecampaign_file:
              type: rotating_file
              path: '%kernel.logs_dir%/activecampaign_%kernel.environment%.log'
              level: info
              max_files: 14
              channels: ['activecampaign']
          activecampaign_mail:
              type: fingers_crossed
              action_level: critical
              handler: activecampaign_mailer
              channels: ['activecampaign']
          activecampaign_mailer:
              type: symfony_mailer
              from_email: 'shop@example.com'
              to_email: 'ops@example.com'
              subject: 'ActiveCampaign: %%message%%'
              level: critical
              formatter: monolog.formatter.html
              content_type: text/html
  ```

- **Outage alerts**: the task `mvx_active_campaign.health_check` (every 5 minutes) probes a
  connection with the connection test (one `users/me` request) only when it looks unhealthy: status
  not `ok`, or sync attempts failed with a network, 5xx or credential error after its last test;
  accounts in a rate limit pause are skipped. A connection failing longer than `healthAlertMinutes`
  (plugin configuration, *Diagnostics*, default 30, 0 = off) creates **one** notification in the
  administration's notification center (users with *ActiveCampaign* read permission, text in the
  shop's system language: English, German or Polish) and a `critical` log entry (code
  `connection_outage`), which the `fingers_crossed` example above sends by e-mail. When it works
  again (also after a test in the administration) a "works again" notification and an audited log
  entry (`connection_recovered`) follow. The plugin sends no e-mails itself. `status` shows since
  when a connection fails (`unhealthySince` in the dashboard data).
- **Health check** `bin/console mvx-active-campaign:health [--max-failed=100] [--max-age=60]
  [--connection=<id>] [--format=json]`: database only, first line a summary
  (`ACTIVECAMPAIGN WARNING - Shop DE: 140 failed records retrying (max 100)`), exit codes of monitoring
  plugins: `0` OK, `1` WARNING, `2` CRITICAL, `3` UNKNOWN (also for invalid options).

  | Level    | When                                                                                       |
  |----------|--------------------------------------------------------------------------------------------|
  | CRITICAL | invalid or unreadable credentials; unreachable longer than `healthAlertMinutes`; oldest queued message older than 4 × `--max-age` |
  | WARNING  | unreachable; more retryable failed records than `--max-failed`; given-up records; oldest queued message older than `--max-age` minutes |
  | UNKNOWN  | the database cannot be read                                                                |

  The message age is known for doctrine transports (the default) only; Redis/AMQP report `n/a`.
  Nagios/Icinga (NRPE or `check_by_ssh`) and cron:

  ```bash
  # nrpe.cfg
  command[check_activecampaign]=/usr/bin/php /var/www/shop/bin/console mvx-active-campaign:health --max-failed=200 -n
  # crontab: mail only when something is wrong
  */10 * * * * php /var/www/shop/bin/console mvx-active-campaign:health -n > /tmp/ac-health || mail -s "$(head -1 /tmp/ac-health)" ops@example.com < /tmp/ac-health
  ```

- **HTTP health check** for uptime monitors: `GET /api/_action/mvx-active-campaign/health
  [?maxFailed=100&maxAge=60&connectionId=<id>]` with an integration that has the *ActiveCampaign*
  viewer role (`activecampaign_connection:read`); same JSON as `--format=json`, HTTP `503` when
  CRITICAL, `200` otherwise.

