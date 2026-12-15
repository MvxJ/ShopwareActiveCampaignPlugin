# Berichte und Dashboard

## Dashboard

> **Pfad in der Administration**: *Marketing > ActiveCampaign*

![dashboard](../img/05-dashboard.png)

Je Verbindung: Status, synchronisierte, ausstehende, fehlgeschlagene, aufgegebene und übersprungene
Datensätze je Typ, die letzten Fehler, eine Rate-Limit-Pause, die Einrichtung von Webhooks und
Tracking, offene Hinweise zur Neusynchronisation und der letzte Neusynchronisationslauf sowie die
Größe der Plugin-Warteschlangen. Schnellaktionen: *Fehlgeschlagene wiederholen* und *Neu
synchronisieren*. Die Seite aktualisiert sich alle 30 Sekunden.

- **Synchronisationseinträge**: jeder Datensatz mit seinem Status, Filtern, *Wiederholen* und *Erneut
  senden* sowie eine Detailansicht mit dem Fehler und den Daten, die jetzt gesendet würden.
- **Ereignisprotokoll**: Warnungen, Fehler und protokollierte Aktionen (standardmäßig 30 Tage
  aufbewahrt).
- **Wartung**: Modulschalter, Plugin-Version, vollständige Synchronisierung.
- **Kunden- und Bestelldetail > ActiveCampaign**: Kontakt mit Link, Tags, Listen, Automationen, Scores
  und letzte Aktivitäten, Synchronisationsstatus und **Jetzt synchronisieren**. Kunden- und
  Bestelllisten zeigen eine Spalte *ActiveCampaign* mit dem Synchronisationsstatus.

## Berichte

> **Pfad in der Administration**: *Marketing > ActiveCampaign > Berichte*
> **ActiveCampaign-Tarif**: jeder Tarif; Ziele, Conversions und Umsatz hängen vom Tarif ab

![reports](../img/07-reports.png)

| Tab | Kennzahlen |
|---|---|
| Kampagnen | Empfänger, Öffnungsrate, Klickrate, Abmelderate, Bounces der im Zeitraum gesendeten Kampagnen |
| Automationen | Status, eingetreten, ausgetreten, noch in der Automation |
| Ziele & Conversions | Erreichte Ziele und Conversion-Summen |
| E-Commerce | In ActiveCampaign erfasster Umsatz, Kampagnen zugeordneter Umsatz, Bestellungen, durchschnittlicher Bestellwert, Umsatz pro Tag und pro Kampagne, Top-Produkte |

Das Öffnen eines Berichts ruft ActiveCampaign nie auf: Die Zahlen stammen aus einem Snapshot, der alle
sechs Stunden und mit **Daten aktualisieren** erneuert wird.

**Umsatz pro Kampagne**: Ergänzen Sie die Shop-Links in Ihren ActiveCampaign-Kampagnen um
`?campaignCode=ac-<campaign id>`. Bestellungen, deren Kampagnencode mit dem Präfix beginnt
(Plugin-Konfiguration *Berichte*, Standard `ac`), werden dieser Kampagne zugeordnet.

Das Shopware-Dashboard erhält eine Karte mit dem ActiveCampaign-Umsatz der letzten 30 Tage.

Weiter: [Datenschutz](12-privacy.md)
