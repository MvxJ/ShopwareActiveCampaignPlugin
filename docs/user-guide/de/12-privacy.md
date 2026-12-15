# Datenschutz (DSGVO)

Diese Seite ist die Zusammenfassung für Händler. Die vollständige Beschreibung für
Datenschutzbeauftragte (Datenflüsse, Unterauftragsverarbeiter, Cookies, Aufbewahrung, eine Vorlage für
das Verzeichnis von Verarbeitungstätigkeiten) finden Sie in [docs/privacy.md](../../privacy.md)
(Englisch).

- **Direkte Verbindung**: Die Daten gehen vom Server Ihres Shops direkt an Ihr ActiveCampaign-Konto.
  Dazwischen gibt es keinen Dienst des Plugin-Herstellers. ActiveCampaign ist Ihr Auftragsverarbeiter;
  schließen Sie dessen Auftragsverarbeitungsvertrag ab.
- **Einwilligung zuerst**: Kontakte kommen nur mit Newsletter-Einwilligung in Listen
  ([Kontakte](03-contacts-lists.md)), Tracking und eingebettete Formulare laufen nur nach
  Cookie-Einwilligung ([Tracking](06-tracking.md)), abgebrochene Warenkörbe standardmäßig nur mit
  Marketing-Einwilligung.
- **Datenminimierung**: Namen, Telefon und die Identifizierung angemeldeter Besucher lassen sich je
  Verbindung abschalten; Feldzuordnungen sind optional (Opt-in).
- **Löschen eines Kunden**: Der Kontakt wird je Verbindung gelöscht (Standard), anonymisiert oder
  behalten. Gelöschte Adressen werden als schlüsselbasierter Hash gespeichert, damit sie nicht
  versehentlich erneut gesendet werden.
- **Recht auf Auskunft und Löschung**: Kundendetail > *ActiveCampaign* > *Datenschutz*: **Daten
  exportieren** (Einwilligungen, lokale Daten und die aktuellen ActiveCampaign-Daten als JSON) und
  **ActiveCampaign-Daten löschen**. Erfordert die Berechtigung *ActiveCampaign-Datenschutz*.
- **Aufbewahrung** (Plugin-Konfiguration, *Datenschutz und Aufbewahrung*): Ereignisprotokoll,
  Formularwerte, fehlgeschlagene Webhook-Ereignisse, Warenkorbverlauf, Synchronisationsfehler und nicht
  verknüpfte Remote-Kontakte werden nach der konfigurierten Anzahl Tage automatisch gelöscht.
- **Logs** maskieren E-Mail-Adressen, Telefonnummern, Namen, Adressen und Schlüssel.

Weiter: [Überwachung](13-monitoring.md)
