# ActiveCampaign-Integration für Shopware 6: Benutzerhandbuch

Dieses Handbuch richtet sich an Händler und Shop-Administratoren. Es erklärt, wie Sie das Plugin
installieren, ein ActiveCampaign-Konto verbinden und die einzelnen Module einrichten. Technische
Details für Entwickler finden Sie in der [Entwicklerdokumentation (Englisch)](../../developer/index.md).

Andere Sprachen: [English](../en/index.md) · [Polski](../pl/index.md)

## Inhalt

1. [Installation und Voraussetzungen](01-installation.md)
2. [ActiveCampaign verbinden](02-connection.md)
3. [Kontakte, Listen und Einwilligung](03-contacts-lists.md)
4. [Feldzuordnung und Tags](04-field-mapping-tags.md)
5. [E-Commerce (DeepData) und Produktkatalog](05-ecommerce-catalog.md)
6. [Site- und Event-Tracking](06-tracking.md)
7. [Zwei-Wege-Synchronisation (Webhooks)](07-webhooks.md)
8. [CMS-Formulare (Erlebniswelten)](08-cms-forms.md)
9. [Flow Builder und Rule Builder](09-flow-rule-builder.md)
10. [CRM und Custom Objects](10-crm-custom-objects.md)
11. [Berichte und Dashboard](11-reports-dashboard.md)
12. [Datenschutz (DSGVO)](12-privacy.md)
13. [Überwachung](13-monitoring.md)
14. [Fehlerbehebung](14-troubleshooting.md)
15. [Häufige Fragen](15-faq.md)
16. [Deinstallation](16-uninstall.md)
17. [Gutscheincodes für Automatisierungen](17-coupons.md)
18. [Produktbenachrichtigungen: wieder verfügbar und Preissenkung](18-product-alerts.md)
19. [Telefonnummern und SMS-/WhatsApp-Einwilligungen](19-sms-whatsapp.md)
20. [Migration von einer anderen Integration](20-migration.md)

## So funktioniert das Plugin in einer Minute

- Eine **ActiveCampaign-Verbindung** verknüpft ein ActiveCampaign-Konto (API-URL und API-Schlüssel)
  mit einem oder mehreren Verkaufskanälen. Mehrere Verbindungen, auch zu verschiedenen Konten, können
  nebeneinander bestehen.
- Jede Funktion ist ein **Modul**. Ein Modul läuft für einen Verkaufskanal nur, wenn es in der
  Plugin-Konfiguration **und** in der Verbindung eingeschaltet ist und Ihr ActiveCampaign-Tarif es
  anbietet. Standardmäßig ist nur *Kontakte und Listen* eingeschaltet.
- **Während eines Seitenaufrufs oder des Checkouts wird nichts gesendet.** Änderungen werden in eine
  Warteschlange gestellt und im Hintergrund von einem Nachrichten-Worker gesendet. Unveränderte
  Datensätze werden nie zweimal gesendet.
- Kontakte werden nur mit **Einwilligung** (Double-Opt-In des Shopware-Newsletters) in Listen
  eingetragen, und das Tracking läuft erst, nachdem der Besucher das Cookie akzeptiert hat.

## Module im Überblick

| Modul | Was es tut | ActiveCampaign-Tarif | Standard |
|---|---|---|---|
| Kontakte und Listen | Kunden und Newsletter-Empfänger werden mit Einwilligung zu Kontakten in Ihren Listen | jeder Tarif | ein |
| Feldzuordnung und Tags | Shopware-Daten in benutzerdefinierten Feldern, Tags aus Rule-Builder-Regeln | jeder Tarif | mit Kontakten |
| E-Commerce (DeepData) | Kunden und Bestellungen, historischer Import, abgebrochene Warenkörbe mit Wiederherstellungslink | Tarif mit E-Commerce (DeepData) | aus |
| Produktkatalog | Produkte für Produktblöcke und Empfehlungen in E-Mails | Tarif mit E-Commerce | aus |
| Site- und Event-Tracking | Site-Tracking-Skript und serverseitige Ereignisse, erst nach Cookie-Einwilligung | Site-Tracking: jeder Tarif; Event-Tracking: Tarif mit Event-Tracking | aus |
| Webhooks | Abmeldungen, Anmeldungen, Feld- und Tag-Änderungen kommen zurück zu Shopware | jeder Tarif | aus |
| CMS-Formulare | Native und eingebettete ActiveCampaign-Formulare in Erlebniswelten | jeder Tarif | aus |
| Flow Builder | ActiveCampaign-Aktionen und -Auslöser in Shopware-Flows | jeder Tarif (Automationen: Tarif mit Automationen) | aus |
| Rule Builder | Regelbedingungen zu Tags, Listen, Bounces und Scores | jeder Tarif (Scores: Tarif mit Lead Scoring) | aus |
| CRM | Deals, Pipelines, Accounts, Notizen und Aufgaben aus Bestellungen | Tarif mit Deals (CRM) | aus |
| Custom Objects | Merkzettel und Produktbewertungen als Custom-Object-Datensätze | Enterprise (Custom Objects) | aus |
| Berichte | Kampagnen-, Automations-, Ziel- und E-Commerce-Berichte in der Administration | jeder Tarif (Teile hängen vom Tarif ab) | immer |
| Gutscheincodes | Eigene Shopware-Aktionscodes je Kontakt in einem ActiveCampaign-Feld, automatisch aufgefüllt | jeder Tarif | aus |
| Produktbenachrichtigungen | „Benachrichtigen“ bei Verfügbarkeit und Preissenkung (auch für Merklisten), versendet von ActiveCampaign-Automatisierungen | jeder Tarif (Event-Tracking) | aus |
| SMS- & WhatsApp-Einwilligungen | Telefonnummern in E.164, getrennte SMS-/WhatsApp-Einwilligungen als Kontaktfelder, Widerrufe sofort übertragen | jeder Tarif (SMS-Versand: SMS-Add-on) | aus |
| Migration | Wechsel von einer anderen Integration ohne Duplikate: erkennen, Probelauf mit Bericht, Kontakte, Bestellungen und Felder verknüpfen | jeder Tarif (DeepData-Modi: E-Commerce) | bei Bedarf |
