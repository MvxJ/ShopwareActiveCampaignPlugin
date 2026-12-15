# Kontakte, Listen und Einwilligung

> **Pfad in der Administration**: Verbindung > *Kontakte und Listen*
> **ActiveCampaign-Tarif**: jeder Tarif
> **Modul**: *Kontakte und Listen* (standardmäßig eingeschaltet)

![list mappings](../img/03-list-mappings.png)

![storefront newsletter topics](../img/04-storefront-newsletter-topics.png)

## Wer zum Kontakt wird

- **Kunden** der Verkaufskanäle der Verbindung und **Newsletter-Empfänger**. Die E-Mail-Adresse ist
  der Schlüssel: Ein Newsletter-Empfänger mit Kundenkonto ist derselbe Kontakt.
- **Gäste** nur, wenn *Gastkunden synchronisieren* eingeschaltet ist (standardmäßig aus). Gäste
  werden nie in eine Liste eingetragen, es sei denn, sie haben den Newsletter abonniert.
- Standardfelder: E-Mail, Vor- und Nachname sowie die Telefonnummer der Standard-Rechnungsadresse.
  Namen und Telefon lassen sich abschalten (*An ActiveCampaign gesendete personenbezogene Daten*).
  Weitere Werte stammen aus der [Feldzuordnung](04-field-mapping-tags.md).
- Eine Notiz mit einem Link zum Kunden in der Administration (Option, standardmäßig eingeschaltet).

## Einwilligungsmodell

Die Einwilligung ist das Newsletter-Abonnement von Shopware:

| Newsletter-Status in Shopware | Bedeutung | Listen, die eine Einwilligung erfordern |
|---|---|---|
| Angemeldet und bestätigt (Double-Opt-In) oder direkt angemeldet | Einwilligung | angemeldet (aktiv) |
| Abgemeldet | widerrufen | abgemeldet |
| Double-Opt-In-Mail gesendet, nicht bestätigt | keine Einwilligung | nicht gesendet |
| Kein Abonnement | keine Einwilligung | nicht gesendet |

Ein Newsletter-Empfänger ohne Einwilligung wird überhaupt nicht gesendet. Shopware versendet die
Double-Opt-In-Bestätigungsmail (*Einstellungen > Newsletter*); das Plugin sendet nie eine zweite.

## Listenzuordnungen

Eine Listenzuordnung legt fest, in welche Liste ein Kontakt kommt: Zielgruppe
(*Newsletter-Empfänger*, *Kunden* oder *alle*), Verkaufskanal, Sprache und Kundengruppe (leer =
beliebig) → ActiveCampaign-Liste. Zuordnungen addieren sich: Ein Kontakt kommt in jede Liste, deren
Zuordnung passt. Passt keine Newsletter-Zuordnung, wird die **Standardliste** der Verbindung
verwendet.

Jede Zuordnung erfordert die Newsletter-Einwilligung. Nur eine *Kunden*-Zuordnung kann ohne
Einwilligungspflicht gespeichert werden (zum Beispiel für eine transaktionale Liste „Kunden“); für
diese Entscheidung sind Sie rechtlich verantwortlich.

## Newsletter-Themen (Kundenpräferenzen)

Kunden können zusätzlich zur einen Newsletter-Einwilligung wählen, welche Listen („Themen“) sie
erhalten:

1. Bearbeiten Sie eine Listenzuordnung und schalten Sie **Vom Kunden verwaltbar** ein. Optional
   schalten Sie **Bei Anmeldung anbieten** ein und legen eine **Position** sowie eine **Bezeichnung
   und Beschreibung** je Sprache fest.
2. Das Kundenkonto im Storefront erhält die Seite **Newsletter-Themen** (Eintrag im Kontomenü). Der
   Kunde meldet sich je Liste an und ab; *Von allen abmelden* widerruft die Newsletter-Einwilligung.
3. Registrierung und Checkout zeigen die Einwilligungs-Checkbox mit einer Auswahl der Listen, die bei
   der Anmeldung angeboten werden.

Die Abmeldung von einer Liste hat für diese Liste immer Vorrang. Die Anmeldung zu einer Liste, die
eine Einwilligung erfordert, startet das Newsletter-Double-Opt-In von Shopware, wenn der Kunde noch
nicht eingewilligt hat; die Liste zeigt dann *Wartet auf Bestätigung*. Eine Änderung, die
ActiveCampaign noch nicht erreicht hat, zeigt *Wird aktualisiert…*.

## E-Mail-Änderungen und Löschungen

- Eine geänderte E-Mail-Adresse aktualisiert den bestehenden Kontakt. Hat bereits ein anderer Kontakt
  die neue Adresse, werden beide in ActiveCampaign zusammengeführt.
- *Wenn ein Kunde oder Empfänger gelöscht wird*: den Kontakt **löschen** (Standard),
  **anonymisieren** oder **behalten**. Siehe [Datenschutz](12-privacy.md).

## Historischer Import

Bestehende Kunden und Abonnenten werden mit einer vollständigen Synchronisierung gesendet:
Verbindung > *Synchronisation* (oder *Marketing > ActiveCampaign > Wartung > Vollständige
Synchronisierung*). Der Import nutzt den Massenimport von ActiveCampaign (250 Kontakte pro Anfrage) über die
Bulk-Warteschlange und startet keine Automationen. Die Karte *Kontaktimport* zeigt das Ergebnis und
ermöglicht es, fehlgeschlagene Kontakte erneut zu senden.

Weiter: [Feldzuordnung und Tags](04-field-mapping-tags.md)
