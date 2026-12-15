# Feldzuordnung und Tags

> **Pfad in der Administration**: Verbindung > *Kontakte und Listen* > *Feldzuordnung* / *Tags*
> **ActiveCampaign-Tarif**: jeder Tarif
> **Modul**: *Kontakte und Listen*

![field mapping](../img/02-field-mapping.png)

## Feldzuordnung

Jede Zuordnung schreibt einen Shopware-Wert in ein benutzerdefiniertes Kontaktfeld von ActiveCampaign.

- **Quellen**: Kundendaten (Kundennummer, Anrede, Titel, Firma, Geburtstag, Kundengruppe, Tags,
  USt-IdNr., ...), die Standard-Rechnungs- und -Lieferadresse, Zusatzfelder von Kunden und Adressen,
  Bestellstatistiken (Anzahl Bestellungen, Customer Lifetime Value, durchschnittlicher Bestellwert,
  Datum der letzten Bestellung, Lieblingskategorie), Kontext (Verkaufskanal, Sprache, Währung,
  Storefront- und Warenkorb-URL) und Konstanten.
- **Transformationen** (in dieser Reihenfolge): Datumsformat, Kleinschreibung, Großschreibung,
  Leerzeichen entfernen, Kürzen, Wertezuordnung, Ja/Nein, Ersatzwert und Verketten. Der Wert wird
  anschließend im Format des Feldtyps geschrieben.
- **ActiveCampaign-Feld anlegen**: schlägt Titel, Typ und Optionen aus der gewählten Quelle vor und
  legt das Feld an. *Fehlende Optionen hinzufügen* ergänzt die Optionen eines Shopware-Auswahlfelds,
  die dem ActiveCampaign-Feld fehlen (Optionen werden nie entfernt).
- **Vorschau**: Wählen Sie einen Kunden, um genau zu sehen, was gesendet würde und ob es gesendet
  würde.
- **Standardzuordnungen**: Jede neue Verbindung erhält Zuordnungen für Verkaufskanal, Sprache,
  Kundengruppe, Kundennummer, Geburtstag, Bestellstatistiken, Storefront- und Warenkorb-URL (Felder
  mit dem Tag `SW_*`).
- **Richtung**: *Shopware → ActiveCampaign* (Standard), *ActiveCampaign → Shopware* oder *Beide*;
  die eingehenden Richtungen benötigen die [Webhooks](07-webhooks.md).

Leere Werte werden nicht gesendet und löschen daher nie Daten in ActiveCampaign. Nach einer Änderung
bietet die Seite **Kontakte synchronisieren** an; andernfalls erhält jeder Kontakt die neuen Werte bei
seiner nächsten Änderung.

## Tags

- **Tag-Regeln**: eine Rule-Builder-Regel + *hinzufügen* oder *entfernen* + Tag-Name.
  Kundenbedingungen (Kundengruppe, Adresse, Land, Tags, Anzahl Bestellungen, Tage seit der letzten
  Bestellung, Alter, ...), Verkaufskanal-, Sprach- und Datumsbedingungen funktionieren; Warenkorb- und
  Bestellbedingungen treffen nie zu und sind auf der Seite gekennzeichnet.
- **Ereignis-Tags**: `registered`, `first-order` und `newsletter`; jedes kann ausgeschaltet oder
  umbenannt werden.
- **Standard-Tags** der Verbindung werden jedem Kontakt hinzugefügt.
- **Präfix** (Standard `shopware:`) wird Regel- und Ereignis-Tags vorangestellt.
- **Manuelle Tags sind sicher**: Das Plugin entfernt nur Tags, die es selbst hinzugefügt hat, nie Tags,
  die der Kontakt schon vorher hatte.

Nach einer Regeländerung bietet die Seite **Tags neu prüfen** an. Regeln mit zeitabhängigen
Bedingungen (Tage seit, Alter, Geburtstag, Datumsbereich) werden täglich neu geprüft.

Weiter: [E-Commerce (DeepData) und Produktkatalog](05-ecommerce-catalog.md)
