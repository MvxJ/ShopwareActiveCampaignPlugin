# Produktbenachrichtigungen: wieder verfügbar und Preissenkung

> **Admin-Pfad**: Verbindung > Tab *Benachrichtigungen* > *Produktbenachrichtigungen*
> **ActiveCampaign-Tarif**: jeder Tarif; benötigt Event-Tracking (Tracking-Account-ID und Event-Key an der Verbindung)
> **Modul**: *Produktbenachrichtigungen* (standardmäßig aus)

Kunden klicken auf einer Produktseite auf **Benachrichtigen**. Ist das Produkt wieder verfügbar oder
günstiger, schreibt das Plugin das Produkt in die Felder des Kontakts und sendet das Event
`back_in_stock` oder `price_drop` an ActiveCampaign. Ihre Automatisierung startet auf das Event und
sendet die E-Mail. Shopware selbst sendet keine Benachrichtigungs-E-Mail.

## Einrichtung

1. Schalten Sie das Modul *Produktbenachrichtigungen* in der Plugin-Konfiguration und an der Verbindung
   ein. Das Event-Tracking der Verbindung muss eingerichtet sein (siehe
   [Site- und Event-Tracking](06-tracking.md#einrichtung)).
2. Legen Sie in ActiveCampaign eine Liste für diese Kontakte an, z. B. „Produktbenachrichtigungen“. Sie
   ist eine **Benachrichtigungsliste**, keine Marketingliste.
3. Öffnen Sie an der Verbindung den Tab *Benachrichtigungen*, wählen Sie die Liste unter
   *Benachrichtigungsliste*, prüfen Sie die übrigen Einstellungen (Tabelle unten) und speichern Sie.
   Klicken Sie einmal auf **Felder anlegen** (oder überlassen Sie das der ersten Benachrichtigung).
4. Bauen Sie die Automatisierungen (Rezept unten).

| Einstellung | Standard | Bedeutung |
|---|---|---|
| Benachrichtigung bei Verfügbarkeit, bei Preissenkung | an | Welche Benachrichtigungen Kunden anfordern können |
| Schwelle der Preissenkung | 10 % | Eine Preissenkung zählt ab diesem Prozentsatz unter dem Preis bei der Anmeldung. Kleine Senkungen summieren sich |
| Merklisten über Preissenkungen benachrichtigen | aus | Kunden mit dem Produkt auf der Merkliste **und** einem Newsletter-Abonnement erhalten die Preissenkung ebenfalls |
| Double-Opt-in | Nur Gäste | Gäste bestätigen zuerst per E-Mail; angemeldete Kunden sind bekannt |
| Marketing-Einwilligung | Nur Benachrichtigung | Optionales oder erforderliches Newsletter-Kontrollkästchen im Formular (siehe unten) |
| Wartezeit | 10 Minuten | So lange muss das Produkt verfügbar bleiben, bevor „wieder verfügbar“ gesendet wird |
| Sperrzeit | 24 Stunden | Höchstens ein „wieder verfügbar“ je Produkt und Verkaufskanal in dieser Zeit |
| Abstand zwischen Benachrichtigungen eines Kontakts | 30 Minuten | Eine zweite Benachrichtigung derselben Person wartet, damit die E-Mail der ersten das richtige Produkt zeigt |
| Laufzeit einer Benachrichtigung | 90 Tage | Nicht gesendete Benachrichtigungen laufen danach ab |

## Wo Kunden sich anmelden

- **Produktseite**: unter dem Kaufen-Button. „Wieder verfügbar“ wird für Produkte angeboten, die nicht
  gekauft werden können (Abverkaufsprodukte ohne Bestand), „Preissenkung“ für jedes Produkt, wenn
  eingeschaltet. Angemeldete Kunden klicken nur auf den Button; Gäste geben ihre E-Mail-Adresse ein.
- **CMS-Element** *Produktbenachrichtigung (Benachrichtigen)* (Kategorie ActiveCampaign): in
  Produktseiten-Layouts das Produkt der Seite, sonst das im Element gewählte Produkt.
- **Headless**: Store API, siehe die [Entwicklerdokumentation](../../developer/store-api.md#product-alerts).

Kunden sehen und beenden ihre Benachrichtigungen in ihrem Konto unter *Produktbenachrichtigungen*.
Jede Benachrichtigungs-E-Mail kann einen Abmeldelink für diese Benachrichtigung enthalten.

## Rezept für die Automatisierung

1. Auslöser: **Event tritt ein** → `back_in_stock` (das Plugin registriert die Event-Namen, wenn das
   Modul an ist; sonst legen Sie sie unter *Website > Event-Tracking* an).
2. Aktion: **E-Mail senden**. Verwenden Sie die Personalisierungs-Tags:

| Tag | Inhalt |
|---|---|
| `%SW_ALERT_PRODUCT_NAME%` | Produktname in der Sprache des Kunden |
| `%SW_ALERT_URL%` | Link zum Produkt |
| `%SW_ALERT_IMAGE%` | Bild-URL (als Bildquelle verwenden) |
| `%SW_ALERT_PRICE%`, `%SW_ALERT_OLD_PRICE%`, `%SW_ALERT_CURRENCY%` | Neuer Preis, bisheriger Preis (Preissenkung), Währungscode |
| `%SW_ALERT_TYPE%` | `back_in_stock` oder `price_drop` |
| `%SW_ALERT_UNSUBSCRIBE_URL%` | Beendet diese Benachrichtigung |

3. Wiederholen Sie das mit dem Event `price_drop`. Erlauben Sie, dass Kontakte die Automatisierung
   mehrfach durchlaufen.

Der Kontakt erhält das Tag `sw-alert-back-in-stock` oder `sw-alert-price-drop`, sobald die
Benachrichtigung bestätigt ist, für Segmente.

## Wann Benachrichtigungen gesendet werden

- **Wieder verfügbar**: wenn das Produkt wieder gekauft werden kann und das nach der Wartezeit noch
  gilt. Ein Bestand, der zwischen 0 und 1 springt, sendet eine Benachrichtigung. Jede Benachrichtigung
  wird einmal gesendet; danach meldet sich der Kunde bei Bedarf erneut an.
- **Preissenkung**: wenn der Preis (wie ihn ein anonymer Besucher sieht, Standard-Kundengruppe) um
  mindestens die Schwelle unter dem Preis bei der Anmeldung liegt oder unter dem Wunschpreis des Kunden
  (Store API). Merklisten: mindestens die Schwelle unter dem zuletzt gemeldeten Preis.
- Änderungen in der Administration, durch Importe und APIs und durch Bestellungen zählen. Preise aus
  erweiterten Preisregeln werden nicht verwendet.

## Einwilligung und Datenschutz

Eine Benachrichtigung ist die Einwilligung des Kunden in **diese Benachrichtigung**, nicht in Marketing.
Bei *Nur Benachrichtigung* gibt es kein Kontrollkästchen und der Kontakt kommt nur auf die
Benachrichtigungsliste. Bei *Optionales Newsletter-Kontrollkästchen* abonniert ein angehaktes Kästchen
zusätzlich den Newsletter (mit dem Double-Opt-in des Shopware-Newsletters); ohne Haken bleibt es eine
Benachrichtigung. Bei *Newsletter-Kontrollkästchen erforderlich* kann das Formular ohne Haken nicht
gesendet werden. Preissenkungen für Merklisten gehen nur an Kunden mit Newsletter-Abonnement.

Das Löschen einer Person löscht ihre Benachrichtigungen; der Export listet sie; das Anonymisieren eines
Kontakts leert die Felder `SW_ALERT_*`. Gesendete, abgelaufene und beendete Benachrichtigungen werden
nach 30 Tagen gelöscht. Siehe [Datenschutz](12-privacy.md).

## Benachrichtigungen in der Administration

*Benachrichtigungen anzeigen* listet die Benachrichtigungen mit Filtern (Typ, Status, Produkt,
Verkaufskanal), die meistgewünschten Produkte und einen Button *Beenden* für offene Benachrichtigungen.

Zurück zum [Inhaltsverzeichnis](index.md)
