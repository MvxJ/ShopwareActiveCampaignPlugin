# E-Commerce (DeepData) und Produktkatalog

> **Pfad in der Administration**: Verbindung > *E-Commerce und CRM*
> **ActiveCampaign-Tarif**: ein Tarif mit E-Commerce (DeepData)
> **Module**: *DeepData*, *Abgebrochene Warenkörbe*, *Produktkatalog* (standardmäßig aus)

## DeepData: Kunden und Bestellungen

Wenn Sie die Verbindung mit eingeschaltetem DeepData speichern, wird die E-Commerce-Verbindung in
ActiveCampaign angelegt (Name und Link: die Domain des ersten Verkaufskanals). Danach

- wird jeder Kunde (auch Gastkunden eines Checkouts) zum E-Commerce-Kunden; *accepts marketing*
  entspricht der Newsletter-Einwilligung;
- wird jede Bestellung mit ihren Beträgen, Produkten (Name, Produktnummer, Preis, Menge, Kategorie,
  Bild, URL), Versandart, Bestellnummer und einem gastsicheren Bestelllink gesendet und bei Zahlungs-
  und Versandänderungen aktualisiert;
- wird eine stornierte Bestellung oder eine erstattete Zahlung mit dem Betrag 0 gesendet (Standard)
  oder gelöscht (Option).

Die Verbindungsseite warnt, wenn der Tarif kein DeepData enthält oder die E-Commerce-Verbindung fehlt
(weisen Sie einen Verkaufskanal mit Domain zu und speichern Sie erneut).

## Historische Bestellungen

*Historische Bestellungen importieren* sendet alle Bestellungen der verbundenen Verkaufskanäle über
die Bulk-Warteschlange. Bestellungen, die vor dem Start der laufenden Synchronisation aufgegeben
wurden, werden als historisch markiert; sie **starten daher keine Automationen** und erscheinen im
Dashboard nicht als neuer Umsatz. Bestellungen, die älter als das Importfenster sind (Standard 24
Monate, 0 = alle), werden übersprungen.

## Abgebrochene Warenkörbe

Ist *Abgebrochene Warenkörbe* eingeschaltet, wird der Warenkorb eines Kunden mit E-Mail-Adresse
gesendet, nachdem er sich während der Verzögerung nicht geändert hat (Standard 60 Minuten, 15–1440)
und solange er jünger als das Höchstalter ist (Standard 7 Tage). Er startet den
Automations-Auslöser *Abandons cart* von ActiveCampaign.

- Standardmäßig werden nur Warenkörbe von Kunden mit Marketing-Einwilligung gesendet. Für *Alle
  Kunden mit E-Mail-Adresse* sind Sie rechtlich verantwortlich.
- Der **Wiederherstellungslink** in der E-Mail legt die Produkte wieder in den Warenkorb des
  Besuchers (signiert, standardmäßig 30 Tage gültig). Er meldet nie jemanden an.
- Eine aus dem Warenkorb aufgegebene Bestellung konvertiert ihn in ActiveCampaign.

## Produktkatalog

Ist *Produktkatalog* eingeschaltet, werden Produkte an den E-Commerce-Katalog von ActiveCampaign
gesendet, der die Produktblöcke und Empfehlungen in E-Mails speist: Name, Beschreibung,
Produktnummer, EAN, Hersteller, Kategorien, Tags, Bilder, URL, Preis, Angebotskennzeichen und
Lagerstatus. Einfache Produkte und Varianten werden gesendet, Hauptprodukte mit Varianten nicht.

- **Verkaufskanal des Katalogs**: Sprache, Währung, Preis und URL stammen aus einem Verkaufskanal.
- **Filter**: Kategorien und *Nur verfügbare Produkte*.
- Deaktivierte, ausgeblendete oder gelöschte Produkte werden in ActiveCampaign ausgeblendet.
- Wählen Sie nach dem Ändern der Katalogoptionen **Katalog synchronisieren**.

Ein vollständiger Katalog mit 50.000 Produkten benötigt etwa 1.000 Anfragen (4 pro Sekunde und
Konto).

Weiter: [Site- und Event-Tracking](06-tracking.md)
