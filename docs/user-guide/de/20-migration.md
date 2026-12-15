# Migration von einer anderen Integration

> **Admin-Pfad**: Verbindung > Tab *Synchronisation* > *Migration von einer anderen Integration*
> **ActiveCampaign-Tarif**: jeder Tarif (DeepData-Modi: Tarif mit E-Commerce)
> **Kommandozeile**: `mvx-active-campaign:migration:*` (siehe [Entwicklerdokumentation](../../developer/cli.md#command-line))

Hat Ihr Shop vorher eine andere ActiveCampaign-Integration genutzt (zum Beispiel Mothership, Automation
People oder die App von ActiveCampaign), enthält das Konto bereits Kontakte, E-Commerce-Kunden,
Bestellungen und Felder. Die Migration verknüpft sie mit Ihren Shopware-Datensätzen, sodass das Plugin
sie **aktualisiert**, statt Duplikate anzulegen, und Automationen mit den alten Feldern weiter funktionieren.

Die Migration **löscht oder ändert selbst nichts in ActiveCampaign**. Sie schreibt zuerst einen Bericht
(Probelauf) und verknüpft Datensätze erst nach Ihrer Bestätigung.

## Bevor Sie beginnen

1. Verbinden Sie das Konto und ordnen Sie die Verkaufskanäle wie gewohnt zu ([ActiveCampaign verbinden](02-connection.md)).
   Führen Sie die Migration möglichst **vor** der ersten vollständigen Synchronisation aus.
2. **Schalten Sie die bisherige Integration ab** (Plugin, App oder Connector), bevor Sie die Migration
   anwenden. Laufen beide gleichzeitig, werden Kontakte und Bestellungen doppelt geschrieben. Der
   Assistent warnt, wenn die alte Integration in der letzten Stunde eine Bestellung geschrieben hat,
   blockiert aber nicht.

## Schritt 1: erkennen

Öffnen Sie die Verbindung, Tab *Synchronisation*, Karte *Migration von einer anderen Integration*, und
klicken Sie auf **Erkennen**. Das Plugin liest (es wird nichts geschrieben):

- die **DeepData-Verbindungen** anderer Integrationen mit Anzahl der Bestellungen und Kunden und dem
  Datum der letzten Bestellung;
- die Anzahl der **Kontakte** im Konto;
- **Kontaktfelder** von Shop-Integrationen (letztes Bestelldatum, Gesamtumsatz, Anzahl Bestellungen,
  Warenkorb-Link …) mit dem Shopware-Wert, mit dem das Plugin sie befüllen kann;
- Tags mit dem Namen der erkannten Integration (nur im Bericht).

Die Erkennung ist eine Vermutung. Prüfen Sie Name und Anzahl der Bestellungen und **wählen Sie die
DeepData-Verbindung selbst**.

## Schritt 2: Modus und Felder wählen

| Modus | Was passiert | Wann verwenden |
|---|---|---|
| **DeepData-Verbindung übernehmen** (Standard) | Das Plugin schreibt ab jetzt in die alte DeepData-Verbindung. Kunden, Bestellungen, Umsatz und abgebrochene Warenkörbe der alten Integration bleiben; alte Bestellungen werden aktualisiert, nie doppelt angelegt. Die alte Verbindung wird vom Plugin nie gelöscht, auch nicht beim Löschen der Plugin-Verbindung. | Sie wechseln vollständig zu diesem Plugin. |
| **Beide DeepData-Verbindungen behalten** | Das Plugin behält seine eigene DeepData-Verbindung und lässt die alte unverändert. Bestellungen, die bereits in der alten Verbindung sind, werden **nicht** erneut gesendet (kein doppelter Umsatz); spätere Änderungen dieser Bestellungen auch nicht. | Die alte Historie soll getrennt bleiben. |
| **Nur Kontakte und Felder** | Keine Änderung an DeepData. | Die alte Integration hatte keine E-Commerce-Daten oder Sie nutzen DeepData nicht. |

Felder: Jedes erkannte Feld mit einer Shopware-Quelle ist ausgewählt. Ausgewählte Felder werden ab jetzt
vom Plugin befüllt (eine neue Feldzuordnung auf das **bestehende** Feld, siehe
[Feldzuordnung](04-field-mapping-tags.md)); das Feld, sein Personalisierungs-Tag und die Automationen
bleiben erhalten. Felder ohne Quelle (z. B. das Produkt eines abgebrochenen Warenkorbs) bleiben unverändert.

Lassen Sie *Nach der Migration eine Synchronisation starten* eingeschaltet, damit die verknüpften
Datensätze sofort aktualisiert werden.

## Schritt 3: Probelauf und Bericht

**Probelauf starten.** Der Lauf liest Kontakte, E-Commerce-Kunden und Bestellungen der bisherigen
Integration seitenweise im Hintergrund (Bulk-Queue, höchstens etwa die Hälfte der Anfragerate des Kontos,
damit Live-Änderungen weiterlaufen). Etwa 100 Datensätze je Anfrage: 100.000 Kontakte dauern rund zehn
Minuten. Die Seite aktualisiert sich selbst; wurde ein Worker angehalten, setzt **Fortsetzen** den Lauf
an der gespeicherten Stelle fort.

Der Bericht zeigt vier Zahlen für Kontakte und Bestellungen:

| Ergebnis | Bedeutung | Was die Synchronisation tut |
|---|---|---|
| **Zugeordnet** | In Shopware und in ActiveCampaign gefunden (Kontakte über die E-Mail-Adresse, Bestellungen über Bestell-ID oder Bestellnummer) | aktualisiert den vorhandenen Datensatz |
| **Neu** | Nur in Shopware | legt ihn an |
| **Konflikte** | Braucht Ihre Prüfung: eine Bestellnummer mehrerer Bestellungen oder einer anderen E-Mail-Adresse, oder ein Kontakt, der in ActiveCampaign abgemeldet, in Shopware aber angemeldet ist | Bestellungen mit Konflikt werden nicht verknüpft; die Abmeldung in ActiveCampaign bleibt |
| **Nur in ActiveCampaign** | In Shopware nicht gefunden | nichts, bleibt unverändert |

Filtern Sie die Zeilen nach Art und Ergebnis und exportieren Sie sie als **CSV** (für Tabellenkalkulationen)
oder **JSON**.

## Schritt 4: anwenden

**Migration anwenden** fragt nach einer Bestätigung und ist nur für einen abgeschlossenen Probelauf
möglich, der jünger als 24 Stunden ist (sonst starten Sie einen neuen), und solange keine vollständige
Synchronisation der Verbindung läuft. Es:

- übernimmt die alte DeepData-Verbindung (erster Modus); Ihre eigene leere DeepData-Verbindung bleibt
  bestehen und wird im Ergebnis aufgeführt;
- verknüpft die zugeordneten Kontakte, E-Commerce-Kunden und Bestellungen, sodass die nächste
  Synchronisation sie aktualisiert. Bestellungen behalten die externe ID der bisherigen Integration;
- legt die Feldzuordnungen der ausgewählten Felder an;
- startet eine Synchronisation (wenn ausgewählt).

Das Ergebnis zeigt, wie viele Datensätze verknüpft wurden und wie viele es schon waren.

## Gut zu wissen

- Kontakte in ActiveCampaign werden immer über die E-Mail-Adresse zugeordnet, das Plugin legt also nie
  einen zweiten Kontakt für eine Adresse an. Die Migration macht Bericht und Verknüpfung sichtbar.
- Abgebrochene Warenkörbe und Produkte der bisherigen Integration werden nicht verknüpft; ihre Historie
  bleibt in der alten DeepData-Verbindung. Tags werden nur aufgeführt.
- Eine von der bisherigen Integration übernommene Bestellung oder ein E-Commerce-Kunde wird vom Plugin in
  ActiveCampaign nie gelöscht (auch nicht, wenn die Bestellung in Shopware gelöscht wird). Eine Löschung
  nach DSGVO anonymisiert die Daten der Person trotzdem ([Datenschutz](12-privacy.md)).
- Der Bericht enthält E-Mail-Adressen; er wird 30 Tage nach dem Lauf und bei einer Löschung entfernt.
