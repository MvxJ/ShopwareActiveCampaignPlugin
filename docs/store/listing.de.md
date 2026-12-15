# Store-Listing (Deutsch)

Texte für die Felder der Erweiterung im Shopware Account. Die Feldlängen prüft der Account beim
Speichern; die Kurzbeschreibung hat 150 bis 185 Zeichen (wie die Beschreibung in `composer.json`, die
`shopware-cli extension validate` prüft).

## Name

ActiveCampaign-Integration

## Kurzbeschreibung

Verbindet Shopware direkt mit ActiveCampaign: Kontakte mit Einwilligung, Listen, Tags,
DeepData-Bestellungen, Produktkatalog, Tracking, Formulare, Flow und Rule Builder sowie CRM.

## Beschreibung

**Die umfassendste ActiveCampaign-Integration für Shopware 6.**

Verbinden Sie Ihren Shop direkt mit Ihrem ActiveCampaign-Konto, ohne Middleware und ohne Abo bei
einem externen Sync-Dienst. Kunden, Bestellungen und Produkte werden von Ihrem eigenen Server
synchronisiert, im Hintergrund und nur, wenn sich wirklich etwas geändert hat.

**E-Mail-Marketing mit sauberer Einwilligung.** Kunden und Newsletter-Empfänger werden
ActiveCampaign-Kontakte auf den richtigen Listen. Die Einwilligung stammt aus dem Double-Opt-In von
Shopware, Abmeldungen in ActiveCampaign kommen zurück in den Shop, und Kunden wählen ihre
Newsletter-Themen selbst im Kundenkonto.

**E-Commerce-Automatisierung.** Bestellungen und Kunden werden als ActiveCampaign DeepData übertragen,
inklusive eines historischen Imports, der keine Automationen auslöst. Abgebrochene Warenkörbe starten
Ihre Automation „Abandons cart" mit einem Wiederherstellungslink. Der Produktkatalog speist
Produktblöcke und Empfehlungen in E-Mails.

**Formulare in Erlebniswelten.** Ziehen Sie native oder eingebettete ActiveCampaign-Formulare in jedes
Layout, mit Einwilligungstext, Double-Opt-In und Spamschutz. Native Formulare funktionieren auch
headless.

**Flow Builder, Rule Builder und CRM.** Kontakte taggen, in Listen eintragen oder Automationen starten
direkt aus Shopware-Flows; auf ActiveCampaign-Tags und Abmeldungen in Flows reagieren; Aktionen für
Kunden mit einem ActiveCampaign-Tag. B2B-Bestellungen werden Deals in Ihrer Pipeline mit Accounts,
Notizen und Aufgaben.

**Datenschutz eingebaut.** Tracking und eingebettete Formulare erst nach Cookie-Zustimmung,
Datenminimierung, DSGVO-Export und -Löschung sowie Aufbewahrungsfristen.

**Für den Betrieb gemacht.** Sync-Dashboard, Sync-Einträge mit Wiederholung, Ereignisprotokoll,
Berichte zu Kampagnen, Automationen und Umsatz, Ausfallwarnungen, Health-Check und Konsolenbefehle.
Mehrere ActiveCampaign-Konten pro Shop. Administration auf Deutsch, Englisch und Polnisch.

## Funktionen

- Kontakte und Listen mit Einwilligung aus dem Double-Opt-In von Shopware, Listenzuordnungen pro
  Verkaufskanal, Sprache und Kundengruppe
- Newsletter-Themen: Kunden verwalten ihre Listen im Kundenkonto und bei der Registrierung
- Telefonnummern in E.164 und getrennte SMS-/WhatsApp-Einwilligungen (Registrierung, Checkout, Kundenkonto, Formulare) als ActiveCampaign-Kontaktfelder, Widerrufe sofort synchronisiert
- Zuordnung eigener Felder mit Transformationen, Vorschau und Feldanlage
- Migrationsassistent für Shops, die von einer anderen Integration wechseln (Mothership, Automation People, …): Probelauf mit Bericht, Kontakte, Bestellungen und Felder ohne Duplikate verknüpft, in ActiveCampaign wird nichts gelöscht
- Tags aus Rule-Builder-Regeln und Ereignissen, manuell gesetzte Tags bleiben unberührt
- E-Commerce DeepData: Kunden, Bestellungen, Erstattungen und Stornos, historischer Import
- Abgebrochene Warenkörbe mit signiertem Wiederherstellungslink
- Produktkatalog für Produktblöcke und Empfehlungen
- Site-Tracking und serverseitiges Event-Tracking nach Cookie-Zustimmung, Anbindung von Consent-Tools
- Zwei-Wege-Synchronisation per Webhooks: Abmeldungen, Anmeldungen, Felder, Tags und Bounces
- Native und eingebettete ActiveCampaign-Formulare in Erlebniswelten, auch headless (Store API)
- Flow-Builder-Aktionen und -Auslöser, Rule-Builder-Bedingungen
- CRM-Deals mit Phasenregeln, Accounts, Notizen und Aufgaben
- Custom Objects für Merkzettel und Produktbewertungen
- Berichte: Kampagnen, Automationen, Ziele, E-Commerce-Umsatz und Kampagnenzuordnung
- Dashboard, Sync-Einträge, Ereignisprotokoll, Ausfallwarnungen, Health-Check, Konsolenbefehle
- DSGVO: Export, Löschung oder Anonymisierung, Aufbewahrungsfristen

## Funktionstabelle

| Modul | Funktion | ActiveCampaign-Tarif | Standard |
|---|---|---|---|
| Kontakte und Listen | Kontakte mit Einwilligung, Listenzuordnungen, Newsletter-Themen | jeder Tarif | an |
| SMS- & WhatsApp-Einwilligungen | Telefonnummern in E.164, getrennte SMS-/WhatsApp-Einwilligungen als Kontaktfelder | jeder Tarif (Versand: SMS-Add-on) | aus |
| Feldzuordnung und Tags | Eigene Felder, Tag-Regeln, Ereignis-Tags | jeder Tarif | mit Kontakten |
| E-Commerce (DeepData) | Kunden, Bestellungen, historischer Import, abgebrochene Warenkörbe | Tarif mit E-Commerce | aus |
| Produktkatalog | Produkte für Produktblöcke in E-Mails | Tarif mit E-Commerce | aus |
| Site- und Event-Tracking | Tracking nach Cookie-Zustimmung | Event-Tracking: Tarif mit Event-Tracking | aus |
| Webhooks | Änderungen aus ActiveCampaign zurück in Shopware | jeder Tarif | aus |
| CMS-Formulare | Native und eingebettete Formulare in Erlebniswelten | jeder Tarif | aus |
| Flow Builder | Aktionen und Auslöser | jeder Tarif | aus |
| Rule Builder | Bedingungen zu Tags, Listen, Bounces, Scores | jeder Tarif | aus |
| CRM | Deals, Accounts, Notizen, Aufgaben | Tarif mit Deals | aus |
| Custom Objects | Merkzettel und Bewertungen | Enterprise | aus |
| Berichte | Kampagnen, Automationen, Ziele, Umsatz | jeder Tarif | immer |

## Voraussetzungen

- Shopware 6.6 oder 6.7, **selbst gehostet oder Shopware PaaS. Nicht verfügbar für Shopware SaaS.**
- PHP 8.2 oder neuer
- Ein laufender Message-Worker für die Queues des Plugins und geplante Aufgaben (Cron)
- Ein ActiveCampaign-Konto; einige Module setzen einen höheren Tarif voraus (siehe Funktionstabelle)

## Installationsanleitung

1. Erweiterung installieren und aktivieren.
2. Sicherstellen, dass ein Message-Worker die Queues `activecampaign` und `activecampaign_bulk`
   verarbeitet und geplante Aufgaben laufen (`bin/console messenger:consume async low_priority
   activecampaign activecampaign_bulk` und `bin/console scheduled-task:run`).
3. *Marketing > ActiveCampaign > Verbindungen* öffnen, eine Verbindung mit API-URL und API-Schlüssel
   aus ActiveCampaign (*Settings > Developer*) anlegen, testen und die Verkaufskanäle zuordnen.
4. Weitere Module in der Plugin-Konfiguration und an der Verbindung einschalten.
5. Optional: im Tab *Sync* eine vollständige Synchronisation starten, um bestehende Kunden und
   Bestellungen zu importieren.

Das vollständige Benutzerhandbuch auf Deutsch, Englisch und Polnisch ist in der Dokumentation der
Erweiterung verlinkt.

## Datenverarbeitung und Datenschutz

Die Erweiterung überträgt personenbezogene Daten (E-Mail-Adresse, Namen, Telefon, Bestelldaten und
nach Zustimmung Nutzungsereignisse) direkt von Ihrem Shop an Ihr ActiveCampaign-Konto. ActiveCampaign
ist Ihr Auftragsverarbeiter; bitte schließen Sie dessen Auftragsverarbeitungsvertrag ab. Der Hersteller
der Erweiterung erhält keine Daten. Kontakte werden nur mit Newsletter-Einwilligung in Listen
eingetragen, Tracking und eingebettete Formulare laufen erst nach Cookie-Zustimmung. Export und
Löschung der ActiveCampaign-Daten einer Person sind in der Kundendetailseite verfügbar.

## Support und FAQ

**Funktioniert die Erweiterung mit Shopware SaaS?** Nein, sie benötigt einen Message-Worker und eigene
Datenbanktabellen.

**Wird der Shop langsamer?** Nein. Während eines Seitenaufrufs oder Checkouts wird nichts gesendet; ein
Worker überträgt die Änderungen im Hintergrund.

**Kann ich mehrere ActiveCampaign-Konten verbinden?** Ja, eines pro Verkaufskanal.

**Werden bestehende Kunden importiert?** Ja, mit einer vollständigen Synchronisation; historische
Bestellungen lösen keine Automationen aus.

**Was bleibt nach der Deinstallation in ActiveCampaign?** Kontakte, Listen, Tags, Bestellungen und
Deals bleiben erhalten; die Erweiterung entfernt ihre Webhooks.
