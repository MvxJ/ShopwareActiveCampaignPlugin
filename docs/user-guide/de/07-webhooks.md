# Zwei-Wege-Synchronisation (Webhooks)

> **Pfad in der Administration**: Verbindung > *Tracking und Webhooks* > *Webhooks*
> **ActiveCampaign-Tarif**: jeder Tarif
> **Modul**: *Webhooks* (standardmäßig aus)

Mit Webhooks gelangen Änderungen aus ActiveCampaign zurück zu Shopware, vor allem **Abmeldungen**
(DSGVO). Das Plugin registriert automatisch einen Webhook pro Verbindung.

## Voraussetzungen

- Der Shop muss aus dem Internet über **https auf Port 443** erreichbar sein. ActiveCampaign ruft
  keine http- oder lokalen Adressen auf; die Karte warnt davor.
- Die Adresse ist die Plugin-Einstellung *Basis-URL für Webhooks*, sonst die `APP_URL` des Shops.
- Ein Reverse Proxy oder eine Firewall muss `POST /api/mvx-active-campaign/webhook/*` durchlassen.

## Was zurückkommt

| Änderung in ActiveCampaign | Auswirkung in Shopware |
|---|---|
| Abmeldung von einer Liste, die eine Einwilligung erfordert | Das Newsletter-Abonnement der Adresse wird widerrufen |
| Anmeldung zu einer Liste, die eine Einwilligung erfordert | Newsletter-Einwilligung nur, wenn die Quelle erlaubt ist (Standard: der Kontakt über ein ActiveCampaign-Formular) |
| An-/Abmeldung bei einer Liste, die der Kunde verwalten kann | Nur das Newsletter-Thema ändert sich |
| Kontakt aktualisiert | Felder, die mit der Richtung *ActiveCampaign → Shopware* oder *Beide* zugeordnet sind (Namen, Titel, Geburtstag, Zusatzfelder) |
| Tag hinzugefügt oder entfernt | Gespeichert für [Rule-Builder](09-flow-rule-builder.md)-Bedingungen und Flow-Auslöser |
| Bounce | Gespeichert; die Option *Bounces* kann den Newsletter bei einem Hard Bounce abmelden |

Die eigenen Änderungen des Plugins werden nie zurückgemeldet, daher entstehen keine Schleifen.
Zustellungen werden mit einem geheimen Token und einer Signatur geprüft; *Token erneuern* ersetzt das
Token. ActiveCampaign wiederholt eine fehlgeschlagene Zustellung nicht, halten Sie den Shop also
erreichbar.

## Registrierung

Der Webhook wird stündlich und nach jeder Änderung der Verbindung angelegt, aktualisiert oder
entfernt, oder mit **Jetzt registrieren**. Webhooks anderer Tools werden nie angetastet. Das Löschen
der Verbindung oder die Deinstallation des Plugins entfernt die Webhooks des Plugins.

Weiter: [CMS-Formulare](08-cms-forms.md)
