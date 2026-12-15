# CRM und Custom Objects

## CRM (Deals, Accounts, Notizen, Aufgaben)

> **Pfad in der Administration**: Verbindung > *E-Commerce und CRM* > *CRM*
> **ActiveCampaign-Tarif**: ein Tarif mit Deals (CRM)
> **Modul**: *CRM* (standardmäßig aus)

- **Pipeline**: Wählen Sie eine aus oder *Pipeline "Shopware Orders" anlegen* mit den Phasen New,
  Paid, Shipped und Completed und passenden Phasenregeln.
- **Deals**: ein Deal pro Bestellung („Order #10001“, Bestellsumme, Währung, Kontakt,
  Firmen-Account). Standardmäßig nur B2B-Bestellungen (mit Firma); Option *Alle Bestellungen* und ein
  Mindestbetrag.
- **Phasenregeln**: Verschieben den Deal, wenn sich der Bestell-, Zahlungs- oder Versandstatus ändert
  (zum Beispiel Versand verschickt → Phase Shipped; Bestellung abgeschlossen → gewonnen). Ein manuell
  verschobener Deal bleibt, wo er ist, bis die Bestellung die nächste Regel erreicht. Das Plugin
  löscht nie Deals.
- **Accounts**: Die Firma eines B2B-Kunden wird zu einem ActiveCampaign-Account mit ihren Kontakten.
- **Notizen und Aufgaben**: Der Bestellkommentar des Kunden wird zu einer Deal-Notiz; für
  Bestellungen über einem Betrag wird eine Folgeaufgabe angelegt.
- Flow-Builder-Aktionen *Deal anlegen*, *Deal-Notiz hinzufügen* und *Deal-Aufgabe anlegen*.

## Custom Objects

> **Pfad in der Administration**: Verbindung > *Custom Objects*
> **ActiveCampaign-Tarif**: Enterprise (Custom Objects)
> **Modul**: *Custom Objects* (standardmäßig aus)

Schalten Sie die Typen ein und speichern Sie:

| Typ | Ein Datensatz pro | Felder |
|---|---|---|
| Merkzettel-Eintrag | Produkt auf dem Merkzettel eines Kunden | Produkt, Nummer, Name, URL, Preis, Währung, hinzugefügt am, Verkaufskanal |
| Produktbewertung | Bewertung eines registrierten Kunden | Produkt, Titel, Inhalt, Bewertung, freigegeben, erstellt am, Sprache |

Das Plugin legt die Schemas in ActiveCampaign an und hält die Datensätze mit dem Shop synchron. Bietet
der Tarif keine Custom Objects, pausiert das Modul und der Tab zeigt einen Hinweis; die Verbindung
arbeitet weiter. Das Plugin löscht nie Schemas.

Weiter: [Berichte und Dashboard](11-reports-dashboard.md)
