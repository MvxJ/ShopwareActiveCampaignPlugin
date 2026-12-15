# Deinstallation

*Erweiterungen > Meine Erweiterungen > ActiveCampaign Integration > Deinstallieren*.

| | Benutzerdaten behalten | Alle Daten entfernen |
|---|---|---|
| Plugin-Tabellen (Verbindungen, Zuordnungen, Synchronisationsstatus, Log, Formularübermittlungen, ...) | behalten | gelöscht |
| Plugin-Konfiguration | behalten | gelöscht |
| Plugin-Nachrichten in der Warteschlange, geplante Aufgaben | behalten | gelöscht |
| E-Mail-Template und Flow des Formular-Double-Opt-Ins, Flows mit ActiveCampaign-Auslösern, ActiveCampaign-Aktionen in anderen Flows | behalten | gelöscht |
| Webhooks des Plugins in ActiveCampaign | gelöscht | gelöscht |

Eine Neuinstallation mit behaltenen Daten macht dort weiter, wo sie aufgehört hat, und registriert die
Webhooks erneut.

**Was in ActiveCampaign bleibt**: Kontakte, Listen, Tags, benutzerdefinierte Felder,
DeepData-Kunden und -Bestellungen, Produkte, Deals, Accounts, Custom-Object-Schemas und -Datensätze,
Tracking-Domains und Ereignisnamen. Vor der Deinstallation können Sie die DeepData-Verbindung und die
Webhooks mit `bin/console mvx-active-campaign:cleanup-remote --only=all` entfernen oder jede
Verbindung in der Administration löschen.

Das **Deaktivieren** des Plugins stoppt jede Synchronisation, die Webhooks bleiben jedoch registriert;
Änderungen in ActiveCampaign während dieser Zeit gehen verloren.

Zurück zum [Inhaltsverzeichnis](index.md).
