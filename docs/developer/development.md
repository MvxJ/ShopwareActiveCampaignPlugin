# Development

## Standalone quality checks

```bash
composer install
composer qa          # ECS, PHPStan (level max), unit tests
composer ecs:fix     # fix coding style
npm ci && npm run lint && npm test   # npm test: storefront helpers (node --test)
```

Check against Shopware 6.6 locally by pinning the packages first:

```bash
composer require --no-update "shopware/core:~6.6.0" "shopware/administration:~6.6.0" "shopware/storefront:~6.6.0"
composer update
```

(Do not commit that change; `composer.lock` is not versioned.)

## Docker shops (Shopware 6.6 and 6.7)

`compose.yaml` starts a [dockware](https://dockware.io/) shop with this repository mounted as
`custom/plugins/MvxActiveCampaign`. Both versions can run side by side:

```bash
SHOPWARE_VERSION=6.6.10.32 HTTP_PORT=8066 docker compose -p ac66 up -d
SHOPWARE_VERSION=6.7.17.0  HTTP_PORT=8067 docker compose -p ac67 up -d
```

The plugin's `vendor/` and `node_modules/` are hidden from the container so the shop never loads a
second copy of Shopware. Shop: `http://localhost:8067`, administration: `/admin` (`admin` / `shopware`).

```bash
docker compose -p ac67 exec shop bash -c 'cd /var/www/html && bin/console plugin:refresh && bin/console plugin:install --activate MvxActiveCampaign && bin/console cache:clear'
```

Administration and storefront assets: run `shopware-cli extension build .` on the host (one build
serves both 6.6 and 6.7), then `bin/console assets:install` and `bin/console theme:compile` in the
container. The dockware storefront domain is `http://localhost`; change it to
`http://localhost:8067` (or `8066`) to open the storefront.

Stop and remove: `docker compose -p ac67 down -v`. A devenv setup is not provided.

## Tests

| Suite | Purpose | Command | Runs |
|---|---|---|---|
| Unit | API client, payload builders, mappings, rules; contract shapes of fixtures and fake | `composer test:unit` | every PR (6.6/6.7 x PHP 8.2/8.3, 6.7/8.4) |
| Integration | DAL, indexers, subscribers, handlers against the fake ActiveCampaign | `phpunit --testsuite Integration` (in a shop) | every PR, same matrix; nightly on the newest patch releases |
| JS | storefront and administration helpers (`node --test`, at least 80 % lines, branches, functions) | `npm test` | every PR |
| E2E | Playwright: connection wizard, list mapping, dashboard, CMS form, cookie consent, account topics, blank install (no connection) | `bin/e2e-up.sh`, then `npx playwright test` in `tests/E2E` | every PR on 6.7, nightly on 6.6 |
| Lifecycle | install, update, uninstall with and without user data | `bin/lifecycle-smoke.sh` | every PR |
| Performance | full contact sync at volume against the fake in strict rate limit mode | `phpunit --testsuite Performance` with `MVX_PERF_CONTACTS` | nightly (100,000 contacts) and manual |
| Contract | response shapes of the real ActiveCampaign API (sandbox account) | `phpunit --testsuite Contract` with `AC_SANDBOX_URL`, `AC_SANDBOX_KEY` | nightly, only with the secrets |

The default `phpunit` run covers Unit and Integration; Contract and Performance are skipped
without their environment variables.

**Integration tests.** In the test environment (`services_test.php`) the HTTP client of the API
layer is a `MockHttpClient` (service `mvx_active_campaign.http_client`) answered by
`tests/Integration/Connection/FakeActiveCampaign.php`, so tests never reach ActiveCampaign, and the
plugin transports are in-memory (`Resources/config/packages/test`). They need a shop; run them
inside the container. The test bootstrapper installs a separate `shopware_test` database on first run.

```bash
docker compose -p ac67 exec shop bash -c \
  'cd /var/www/html/custom/plugins/MvxActiveCampaign && APP_SECRET=$(openssl rand -hex 32) /var/www/html/vendor/bin/phpunit'
```

(`APP_SECRET` must be at least 256 bits long for the admin API token; the dockware default is shorter.)

`RateLimitConcurrencyTest` (group `timing`) starts five worker processes and takes about 10 seconds;
it does not need a shop and also runs standalone:
`vendor/bin/phpunit tests/Integration/Api/RateLimitConcurrencyTest.php`. It allows for scheduler
delays of a loaded machine (one late request per window); a limiter that shares slots still fails.

**Coverage.** CI measures unit and integration tests together (Shopware 6.7, PHP 8.3, pcov) and
`bin/coverage-gate.php` fails below 80 % line coverage for `src/Api`, `src/Sync` and `src/Mapping`;
other directories and the total are reported in the job summary. The HTML report is the `coverage`
artifact. The gate counts every line the suites execute: the coverage job removes the `#[Covers*]`
attributes from its checkout first, because with them PHPUnit attributes lines only to the listed
classes (December 2026: Api 97.5 %, Sync 85.7 %, Mapping 86.1 %, total 85.0 %; attributed only:
79 %, 46 %, 69 %). Locally, in the shop (pcov or Xdebug), on a scratch copy of the attributes removal:
`phpunit --coverage-clover build/coverage/clover.xml`, then
`php bin/coverage-gate.php build/coverage/clover.xml src/Api=80 src/Sync=80 src/Mapping=80`.

**E2E.** `bin/e2e-up.sh` starts a throwaway dockware shop (`tests/E2E/compose.yaml`, project
`mvxe2e`) with the plugin built by `shopware-cli` (the zip, as shipped), the test-only support
plugin `tests/E2E/support/MvxActiveCampaignE2e` and the fake ActiveCampaign as an HTTP server
(`tests/E2E/fake-ac/router.php`, the same fake as the integration tests). The support plugin sends
every request for `*.api-us1.com`, `*.activehosted.com` and `trackcmp.net` to the fake; it must never
be installed in a real shop. The browser's ActiveCampaign scripts are stubbed by Playwright.

```bash
bin/e2e-up.sh                                   # 6.7 on http://localhost:8167, fake on :8168
(cd tests/E2E && npm ci && npx playwright install chromium && npx playwright test)
bin/e2e-down.sh                                 # removes the containers and volumes
SHOPWARE_VERSION=6.6.10.32 bin/e2e-up.sh        # the same on 6.6
```

The script also sets a 64-character `APP_SECRET` and `APP_ENV=prod`, points the storefront domain at
the port and starts a message worker. In CI, failures keep the Playwright trace, video and screenshot
(artifact `playwright-<version>`); a test is retried once.

**Performance.** `tests/Performance/ContactSyncLoadTest.php` seeds customers with SQL, reindexes and
runs the plugin queues with the production rate limiter intervals against the fake in strict mode (a
sixth request within one second counts as a violation and is answered with 429). It asserts no
violation and every contact synced, writes the metrics to `build/perf.json` and fails at more than
1.5 times a budget of `tests/Performance/Budgets.php` (per 1,000 contacts):

```bash
MVX_PERF_CONTACTS=10000 MVX_TEST_RATE_LIMIT_DEFAULT_MS=250 MVX_TEST_RATE_LIMIT_BULK_MULTI_MS=600 \
  MVX_TEST_RATE_LIMIT_BULK_SINGLE_MS=3000 /var/www/html/vendor/bin/phpunit --testsuite Performance
```

The time is dominated by the rate limiter: 250 contacts per bulk import, imports 600 ms apart, so
100,000 contacts take about 7 minutes (10,001 contacts: 43 s, 102 requests, 0 violations). `IndexerPerformanceTest` (`MVX_PERF_CUSTOMERS`)
and the 5,000-product `ProductCatalogLoadTest` remain in the Integration suite.

**Contract.** `tests/Contract/Shapes.php` lists the keys and types the plugin reads from each
endpoint. The nightly job checks them against a sandbox account (repository secrets `AC_SANDBOX_URL`
and `AC_SANDBOX_KEY`; without them the job is skipped), and `ContractShapesTest` checks the recorded
fixtures and the fake against the same shapes on every PR. Test objects are named
`mvx-contract-<run id>` and deleted; leftovers older than a day are swept. A failing run opens (or
comments on) one issue labelled `contract-regression`; a green run closes it. With
`AC_CONTRACT_RECORD=1` the responses are written to `build/contract/`.

## Lifecycle smoke test

Installs, updates, uninstalls with and without "keep user data" and asserts that a full uninstall
leaves no configuration, scheduled tasks, migrations, queued messages or tables behind:

```bash
docker compose -p ac67 exec shop bash -c 'cd /var/www/html && custom/plugins/MvxActiveCampaign/bin/lifecycle-smoke.sh'
```

## Validate, build and zip

```bash
shopware-cli extension validate --full .                        # highest supported Shopware version
shopware-cli extension validate --full --check-against lowest .
shopware-cli extension build .
shopware-cli extension zip . --git-commit HEAD --output-directory build
```

Built assets (`src/Resources/public`, `src/Resources/app/*/dist`) are not committed; CI builds them.

## Adding database tables

1. Create the table in a migration under `src/Migration` with the prefix `activecampaign_`.
2. Add the table name to `Lifecycle\Uninstall\PluginTables::ALL` (child tables first).
3. Add a `Privacy\Erasure\LocalDataEraserInterface` (and a `Privacy\Export\SubjectDataProviderInterface`)
   for tables with personal data, or list the table in `Privacy\NoPersonalData`.

`PluginTablesTest` fails when a table created by a migration is missing from that list.

## Adding uninstall cleanup

Implement `Lifecycle\Uninstall\UninstallCleanerInterface` and register the cleaner in
`UninstallCleanerFactory::create()`. Cleaners must only use public core services, because the plugin
is already deactivated during uninstall. Remote cleaners (ActiveCampaign API) use a priority of at
least `UninstallCleanerInterface::REMOTE_PRIORITY`, fail softly and also run with "keep user data"
(`UninstallCleanerFactory::remote()`); local cleaners use 0 or lower.

## CI

GitHub Actions:

- `ci.yml` (every push and PR): ECS, PHPStan and unit tests and the integration tests with the
  lifecycle smoke test on Shopware 6.6 and 6.7 with PHP 8.2 and 8.3 (plus 6.7 with PHP 8.4), the
  coverage gate, ESLint/Stylelint and JS tests, `shopware-cli extension validate --full` against the
  lowest and highest supported version, E2E on 6.7 (`e2e.yml`) and a zip artifact. Make these jobs
  required checks of the main branch (branch protection).
- `nightly.yml` (02:00 UTC and on demand): integration tests on the newest 6.6 and 6.7 patch
  releases, E2E on 6.6, the performance suite with 100,000 contacts and the contract test.
- `release.yml`: pushing a tag `v*` publishes a release zip; a manual run is a dry run (see
  [Versioning and release](#versioning-and-release)).

## Versioning and release

The plugin follows [semantic versioning](https://semver.org/). Until the first Shopware Store release
it stays on `0.x` (one minor version per finished feature). From `1.0.0` on:

- **patch** (`1.0.1`): bug fixes, no new configuration and no behaviour change for merchants;
- **minor** (`1.1.0`): new features or ActiveCampaign modules, new configuration with backwards
  compatible defaults, new Shopware minor versions;
- **major** (`2.0.0`): dropping a Shopware minor line or PHP version, removing or changing an
  extension point ([extension-points.md](extension-points.md)), removing configuration.

The version lives in `composer.json` (`version`) and every release has a `# X.Y.Z` entry in
`CHANGELOG_en-GB.md` and `CHANGELOG_de-DE.md` (the Shopware Store reads these two; short
merchant-facing bullets). The prepared `1.0.0` entry and the release checklist are in
[docs/store](../store/release-checklist.md).

Release steps:

1. Bump `composer.json` `version` and add the changelog entries in one commit on `main`.
2. Run the release workflow manually (*Actions > Release > Run workflow*, `dry_run` on): it checks the
   version and the changelog, validates the extension, builds the zip and uploads it as a workflow
   artifact without publishing anything.
3. Push the tag `vX.Y.Z`. The workflow fails when the tag does not match the `composer.json` version
   or a changelog has no `# X.Y.Z` entry; otherwise it creates the GitHub release with the zip.
4. Upload the zip in the Shopware Account (see [docs/store/release-checklist.md](../store/release-checklist.md)).

Store screenshots are produced by a Playwright script against the E2E shop, see
[docs/store/screenshots.md](../store/screenshots.md).

## Documentation

The user guide (`docs/user-guide/{en,de,pl}`, English is the source, German and Polish have the same
file names and headings), these developer documents and the Store texts (`docs/store`) are plain
Markdown and are not part of the zip. `npm run lint:docs` checks every relative link and anchor of the
Markdown files (also in CI).

## Commit messages

Short imperative English sentences ("Add status command"), no prefixes and no trailers.
