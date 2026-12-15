# Store review checklist

Requirements of the Shopware Store review (quality guidelines, code quality, installation and
cleanup, cookies and privacy, content and translations) and how this repository verifies each one.
"CI" means it runs on every push (`.github/workflows/ci.yml`).

| # | Requirement | How it is verified | Result |
|---|---|---|---|
| 1 | `shopware-cli extension validate --full` passes against the lowest and highest supported Shopware version | CI job *shopware-cli validate*; the release workflow additionally runs `--store-compliance` | passes (local run with `--store-compliance`, 0.14.3, highest and lowest) |
| 2 | Store compliance checks of shopware-cli | `shopware-cli extension validate --full --store-compliance .` in `release.yml` | passes |
| 3 | `composer.json`: label and description in en-GB and de-DE, description 150–185 characters, manufacturer and support link, icon, licence | `validate` (composer checks); icon `src/Resources/config/plugin.png` 112 × 112 | passes; manufacturer and support links are an owner decision ([release-checklist.md](release-checklist.md)) |
| 4 | No network request on install, update, activate and deactivate | `tests/Unit/Lifecycle/NoNetworkOnLifecycleTest.php` (no lifecycle hooks in the plugin class, no lifecycle event listeners, no HTTP or socket use in migrations); E2E `blank-install.spec.js` asserts that the fake ActiveCampaign received no request | CI |
| 5 | Installed but not configured: storefront, registration, checkout and administration work | E2E `tests/E2E/specs/blank-install.spec.js` (no connection, default configuration: register, add to cart, place an order, open every plugin page; no 5xx, no ActiveCampaign script) | CI (E2E on 6.7, nightly on 6.6) |
| 6 | Full uninstall removes tables, configuration, scheduled tasks, queued messages, mail templates and flows; "keep user data" keeps them | `bin/lifecycle-smoke.sh` (CI, 6.6 and 6.7), `tests/Integration/Lifecycle/*`, `tests/Unit/Lifecycle/Uninstall/PluginTablesTest.php` | CI |
| 7 | Uninstall removes what the plugin created remotely where possible | Webhooks of the plugin are deleted on every uninstall (`WebhookUninstallCleaner`); contacts and orders stay (merchant data), documented in the user guide *Uninstalling* | CI (integration) |
| 8 | No ActiveCampaign script, pixel or request in the storefront before cookie consent, including embedded forms | E2E `storefront-consent.spec.js` (site tracking: nothing before consent, accept starts, revoke removes cookies); `tests/js/embed-consent.test.mjs` and `ac-cookies.test.mjs` (embedded forms load only with the forms cookie); server side: no event without the consent cookie (integration tests in `tests/Integration/Tracking`) | CI |
| 9 | The plugin's cookies are listed in the cookie configuration | Cookie group *ActiveCampaign* with `mvx-active-campaign-tracking` and `mvx-active-campaign-forms`, only where tracking or embedded forms run (integration tests in `tests/Integration/Tracking`) | CI |
| 10 | Personal data: privacy information, export, erasure, retention | [docs/privacy.md](../privacy.md); `PersonalDataCoverageTest` (every table has an eraser or is listed as without personal data) | CI |
| 11 | Snippets complete in every shipped language, no hard-coded texts | `tests/js/snippets.test.mjs` (same keys and no empty texts in en-GB, de-DE, pl-PL for administration and storefront); templates use snippets only (manual grep, no text nodes outside `{{ }}`) | CI |
| 12 | No `console.log` or debug output in the administration and storefront sources | ESLint (`no-console`), manual grep | CI |
| 13 | ACL: every administration route checks privileges, a viewer cannot write | `AdministrationApiTest::testViewerGetsForbiddenOnEveryWriteRoute`; roles viewer, editor, creator, deleter and the privacy permission | CI |
| 14 | Built assets in the zip, no `.git`, `vendor`, `node_modules`, tests or docs, zip size | `shopware-cli extension zip --release` with the excludes of `.shopware-extension.yml`; the release workflow checks size, excluded paths and built administration assets | release dry run |
| 15 | Works with Shopware 6.6 and 6.7, PHP 8.2 to 8.4 | CI matrix (unit, integration, lifecycle), nightly on the newest patch releases | CI |
| 16 | Changelog in en-GB and de-DE for the released version | Release workflow fails without a `# X.Y.Z` entry in both files | release workflow |
| 17 | Listing texts in English and German, requirements (self-hosted/PaaS only) clearly stated | [listing.en.md](listing.en.md), [listing.de.md](listing.de.md) | manual |
| 18 | At least six screenshots | [screenshots.md](screenshots.md) (11) | manual |

## Validation ignores

`.shopware-extension.yml` ignores three PHPStan deprecation findings for
`src/Storefront/Cookie/TrackingCookieProvider.php` and its service registration. The decorator of
the deprecated `CookieProviderInterface` is registered only on Shopware 6.6 to 6.7.2, which have no
`CookieGroupCollectEvent`; 6.7.3 and newer use `TrackingCookieListener`. Explain this in the review
notes if the reviewer asks.

## Manual checks before every Store upload

- Install the release zip in a clean shop of the lowest and highest supported version, open the
  storefront and administration without configuration, then uninstall with and without user data.
- Accept and reject cookies in the storefront with tracking and an embedded form switched on, and
  check the network tab: no request to `*.activecampaign.com`, `*.activehosted.com`, `trackcmp.net`
  or `prism.app-us1.com` before consent.
