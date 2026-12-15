# Installation und Voraussetzungen

## Voraussetzungen

- Shopware 6.6 oder 6.7, **selbst gehostet oder Shopware PaaS**. Shopware SaaS (Cloud) wird nicht
  unterstützt, da das Plugin einen eigenen Nachrichten-Worker, geplante Aufgaben und eigene
  Datenbanktabellen benötigt.
- PHP 8.2 oder neuer mit der Erweiterung `sodium` (in PHP standardmäßig enthalten).
- Ein laufender **Nachrichten-Worker** und **geplante Aufgaben** (siehe unten). Ohne sie erreicht
  nichts ActiveCampaign.
- Ein ActiveCampaign-Konto. Einige Module erfordern einen höheren Tarif, siehe die
  [Modultabelle](index.md#module-im-überblick).

## Installation

**Aus dem Shopware Store**: *Erweiterungen > Store*, nach „ActiveCampaign Integration“ suchen,
installieren und aktivieren.

**Aus einer ZIP-Datei**: *Erweiterungen > Meine Erweiterungen > Erweiterung hochladen*, die ZIP-Datei
auswählen, dann *Installieren* und *Aktivieren*.

**Über die Kommandozeile** (ZIP entpackt nach `custom/plugins/MvxActiveCampaign`):

```bash
bin/console plugin:refresh
bin/console plugin:install --activate MvxActiveCampaign
bin/console cache:clear
```

Das Installieren und Aktivieren des Plugins ändert nichts in Ihrem Shop und nimmt keinen Kontakt zu
ActiveCampaign auf. Das Plugin beginnt zu arbeiten, sobald Sie eine Verbindung anlegen.

## Nachrichten-Worker und geplante Aufgaben

Das Plugin sendet alles über die Message Queue von Shopware. Ihr Hoster oder Ihre Agentur richtet
einen Worker ein, der auch die beiden Warteschlangen des Plugins verarbeitet, zum Beispiel mit
supervisor:

```bash
bin/console messenger:consume async low_priority activecampaign activecampaign_bulk --time-limit=3600 --memory-limit=512M
bin/console scheduled-task:run
```

`activecampaign` transportiert die laufenden Änderungen, `activecampaign_bulk` die großen Importe,
sodass ein historischer Import nie eine neue Bestellung verzögert. Ohne Kommandozeilen-Worker
verarbeitet der Administrations-Worker die Warteschlangen, solange jemand die Administration geöffnet
hat. Das eignet sich nur für Tests.

Empfehlung für den Produktivbetrieb: Setzen Sie die Variable `MVX_ACTIVE_CAMPAIGN_SECRET_KEY` in
`.env.local` (`openssl rand -base64 32`) und halten Sie sie auf allen Servern und in Backups
identisch. Sie verschlüsselt die gespeicherten API-Schlüssel. Ohne sie wird der Schlüssel aus
`APP_SECRET` abgeleitet; ändert sich dieser Wert, müssen die API-Schlüssel neu eingegeben werden.

## Wo Sie das Plugin finden

- **Plugin-Konfiguration**: *Erweiterungen > Meine Erweiterungen > ActiveCampaign Integration >
  Konfigurieren*. Schaltet die Module ein und aus (global oder je Verkaufskanal) und enthält die
  Einstellungen für Aufbewahrung und Diagnose.
- **ActiveCampaign-Modul**: *Marketing > ActiveCampaign* (auch verlinkt unter *Einstellungen >
  Erweiterungen*): Dashboard, Verbindungen, Berichte, Synchronisationseinträge, Ereignisprotokoll und
  Wartung.
- **Kunden- und Bestelldetail**: Tab *ActiveCampaign* mit dem Kontakt, seinen Listen und Tags sowie
  *Jetzt synchronisieren*.

## Berechtigungen

*Einstellungen > Benutzer & Rechte*, Gruppe *Marketing*, Eintrag *ActiveCampaign*:

| Rolle | Darf |
|---|---|
| Betrachter | Dashboard, Verbindungen, Zuordnungen, Berichte, Synchronisationseinträge und das Ereignisprotokoll ansehen |
| Bearbeiter | Verbindungen und Zuordnungen ändern, wiederholen, erneut senden, neu synchronisieren, „Jetzt synchronisieren“, Berichte aktualisieren |
| Ersteller | Verbindungen anlegen |
| Löscher | Verbindungen löschen |

Für die Datenschutz-Karte eines Kunden (Einwilligungen, Datenexport, Löschung) ist zusätzlich die
Berechtigung **ActiveCampaign-Datenschutz** erforderlich. Der E-Commerce-Bericht benötigt außerdem die
Berechtigung zum Lesen von Bestellungen.

Weiter: [ActiveCampaign verbinden](02-connection.md)
