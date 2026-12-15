# ActiveCampaign verbinden

> **Pfad in der Administration**: *Marketing > ActiveCampaign > Verbindungen > Verbindung hinzufügen*
> **ActiveCampaign-Tarif**: jeder Tarif

![connection](../img/01-connection.png)

## Verbindung anlegen

1. Öffnen Sie in ActiveCampaign *Settings > Developer* und kopieren Sie die **API-URL** (zum Beispiel
   `https://youraccount.api-us1.com`) und den **API-Schlüssel**. Die Anwendungsadresse
   `youraccount.activehosted.com` ist nicht die API-URL.
2. Wählen Sie in Shopware *Verbindung hinzufügen*, geben Sie einen Namen, die API-URL und den
   API-Schlüssel ein und wählen Sie **Verbindung testen**. Der Test prüft den Schlüssel und liest die
   Funktionen des Kontos aus (E-Commerce, Deals, Custom Objects).
3. Weisen Sie die **Verkaufskanäle** zu, die dieses Konto verwenden sollen, und speichern Sie.

Ein Verkaufskanal gehört zu höchstens einer Verbindung. Ein Verkaufskanal ohne Verbindung sendet
nichts; es gibt kein Ersatzkonto. Mehrere Verbindungen können verschiedene Konten (zum Beispiel eines
pro Land) oder dasselbe Konto verwenden (sie teilen sich dann dessen Rate Limit; die Seite weist
darauf hin).

Der API-Schlüssel wird verschlüsselt gespeichert und nie wieder angezeigt: Sichtbar sind nur seine
letzten vier Zeichen. Lassen Sie das Schlüsselfeld leer, um den gespeicherten Schlüssel zu behalten.
Beim Speichern eines neuen Schlüssels oder einer neuen API-URL wird zuerst der Test ausgeführt; ein
ungültiger Schlüssel verhindert das Speichern.

## Tabs der Verbindung

| Tab | Was Sie einrichten |
|---|---|
| Allgemein | Name, aktiv, Verkaufskanäle, Modulschalter dieser Verbindung, Standardliste und Tags |
| Kontakte und Listen | [Listenzuordnungen, Einwilligung, Löschmodus, Feldzuordnung, Tags, Importbericht](03-contacts-lists.md) |
| E-Commerce und CRM | [DeepData, abgebrochene Warenkörbe, Produktkatalog](05-ecommerce-catalog.md), [CRM](10-crm-custom-objects.md) |
| Custom Objects | [Merkzettel und Bewertungen](10-crm-custom-objects.md#custom-objects) |
| Tracking und Webhooks | [Site- und Event-Tracking](06-tracking.md), [Webhooks](07-webhooks.md) |
| Formulare und Ereignisse | [CMS-Formulare und Kontaktformular](08-cms-forms.md), die Schalter aller Geschäftsereignisse |
| Synchronisation | Neusynchronisation je Typ und Verkaufskanal, Fortschritt der letzten Durchläufe |

## Module einschalten

Ein Modul läuft für einen Verkaufskanal nur, wenn es

1. in der Plugin-Konfiguration eingeschaltet ist (global oder für den Verkaufskanal),
2. im Tab *Allgemein* der Verbindung eingeschaltet ist und
3. von Ihrem ActiveCampaign-Tarif angeboten wird (der Verbindungstest prüft das).

Wenn Sie eine Verbindung oder ein Modul einschalten oder einen Verkaufskanal zuweisen, startet
automatisch eine Synchronisation dieses Bereichs. Datensätze, die bereits aktuell sind, senden nichts.

## Ereignisse

Jedes Geschäftsereignis (Kunde registriert, Newsletter bestätigt, Bestellung aufgegeben, Zahlungs-
oder Versandstatus geändert, ...) kann je Verbindung unter *Formulare und Ereignisse* ausgeschaltet
werden. Das Ausschalten eines Ereignisses stoppt nur die sofortige Reaktion darauf; die Datensätze
selbst werden weiter synchronisiert, solange ihr Modul eingeschaltet ist.

## Verbindung löschen

Beim Löschen einer Verbindung in der Administration werden zuerst die DeepData-Verbindung (mit ihren
E-Commerce-Kunden und -Bestellungen) und die Webhooks dieser Verbindung in ActiveCampaign entfernt.
Kontakte, Listen, Tags, Deals und Custom-Object-Datensätze bleiben in ActiveCampaign erhalten. Ist
ActiveCampaign nicht erreichbar, bleibt die Verbindung bestehen, es sei denn, Sie wählen *Nur im Shop
löschen*.

Weiter: [Kontakte, Listen und Einwilligung](03-contacts-lists.md)
