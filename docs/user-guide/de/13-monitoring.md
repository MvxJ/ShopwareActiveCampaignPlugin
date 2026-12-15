# Überwachung

> **Pfad in der Administration**: *Marketing > ActiveCampaign* (Dashboard, *Synchronisationseinträge*, *Ereignisprotokoll*)

![sync records](../img/06-sync-records.png)

## Synchronisationsstatus

Jeder Datensatz hat einen Status: **ausstehend** (in der Warteschlange), **synchronisiert**,
**fehlgeschlagen** (erneuter Versuch nach 1 min, 5 min, 30 min, 2 h und 12 h), **aufgegeben** (nach
sechs Fehlschlägen oder einem Validierungsfehler) oder **übersprungen** (absichtlich, zum Beispiel
ohne Einwilligung oder bei ausgeschaltetem Modul). Fehlgeschlagene und aufgegebene Datensätze können
im Dashboard oder unter *Synchronisationseinträge* erneut versucht werden.

## Ausfallwarnungen

Wenn eine Verbindung länger als *healthAlertMinutes* fehlschlägt (Plugin-Konfiguration *Diagnose*,
Standard 30 Minuten, 0 = aus), zeigt die Administration eine Benachrichtigung an und es wird ein
kritischer Log-Eintrag geschrieben; eine zweite Benachrichtigung folgt, sobald sie wieder
funktioniert. Ihr Hoster kann den kritischen Log-Eintrag per E-Mail weiterleiten, siehe
[Entwicklerdokumentation (Englisch)](../../developer/cli.md#logging-and-monitoring).

## Kommandozeile und Monitoring-Tools

```bash
bin/console mvx-active-campaign:status        # connections, sync counts, queues
bin/console mvx-active-campaign:health        # exit code 0 OK, 1 WARNING, 2 CRITICAL, 3 UNKNOWN
bin/console mvx-active-campaign:sync:retry-failed
bin/console mvx-active-campaign:sync:full --connection=<id>
```

`health` funktioniert mit Nagios, Icinga oder Cron; Uptime-Monitore können
`GET /api/_action/mvx-active-campaign/health` aufrufen (HTTP 503 im kritischen Zustand). Alle Befehle
sind in der [Befehlsreferenz (Englisch)](../../developer/cli.md) beschrieben.

Weiter: [Fehlerbehebung](14-troubleshooting.md)
