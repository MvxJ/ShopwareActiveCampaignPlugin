# Store screenshots

The Store listing needs at least six screenshots. They are produced by a Playwright script against the
throwaway E2E shop, so they always show the current version with realistic demo data and no real
customer data.

## Generate

```bash
bin/e2e-up.sh                                  # throwaway Shopware 6.7 shop with the fake ActiveCampaign
(cd tests/E2E && npm ci && npx playwright install chromium && npm run screenshots)
bin/e2e-down.sh                                # removes the containers and volumes
```

The script (`tests/E2E/store/screenshots.spec.js`) seeds a connection "Demo Store" with list mappings,
cached lists, report data, a flow, a rule and a landing page with a form, registers a demo customer,
and writes 1920 × 1080 PNGs (device scale 1) to `build/store-screenshots/en/` and
`build/store-screenshots/de/` (administration in English and German; the storefront shots are English
only). It is not part of CI. Never run it against a real shop: it deletes every ActiveCampaign
connection and writes into the database.

The English set is copied to `docs/user-guide/img/` (about 100 KB each) after a visual check. The
German set is generated on demand for the German listing. Check the current size recommendation in the
Shopware Account before uploading.

## List and captions

| File | Caption (en) | Caption (de) |
|---|---|---|
| `01-connection.png` | Connect one or more ActiveCampaign accounts and assign your sales channels | Ein oder mehrere ActiveCampaign-Konten verbinden und Verkaufskanälen zuordnen |
| `02-field-mapping.png` | Map Shopware data to ActiveCampaign custom fields, with transformations and preview | Shopware-Daten auf eigene ActiveCampaign-Felder abbilden, mit Transformationen und Vorschau |
| `03-list-mappings.png` | List mappings per audience, sales channel, language and customer group | Listenzuordnungen pro Zielgruppe, Verkaufskanal, Sprache und Kundengruppe |
| `04-storefront-newsletter-topics.png` | Customers choose their newsletter topics in their account | Kunden wählen ihre Newsletter-Themen im Kundenkonto |
| `05-dashboard.png` | Sync dashboard: status, counts and queues per connection | Sync-Dashboard: Status, Zahlen und Queues pro Verbindung |
| `06-sync-records.png` | Every synchronised record with status, retry and details | Jeder synchronisierte Datensatz mit Status, Wiederholung und Details |
| `07-reports.png` | Campaign, automation and e-commerce reports in the administration | Kampagnen-, Automations- und E-Commerce-Berichte in der Administration |
| `08-flow-builder.png` | ActiveCampaign actions in Shopware's Flow Builder | ActiveCampaign-Aktionen im Flow Builder von Shopware |
| `09-storefront-cms-form.png` | Native ActiveCampaign form with consent on a landing page | Natives ActiveCampaign-Formular mit Einwilligung auf einer Landingpage |
| `10-rule-builder.png` | Rule Builder conditions on ActiveCampaign tags, lists, bounces and scores | Rule-Builder-Bedingungen zu ActiveCampaign-Tags, -Listen, -Bounces und -Scores |
| `11-cms-form-element.png` | Drag ActiveCampaign forms into Shopping Experiences | ActiveCampaign-Formulare in Erlebniswelten ziehen |

Recommended order for the listing: 05, 01, 03, 04, 02, 11, 09, 08, 10, 07 (06 optional).
