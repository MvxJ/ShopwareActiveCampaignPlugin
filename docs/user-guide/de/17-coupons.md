# Gutscheincodes für Automatisierungen

> **Admin-Pfad**: Verbindung > Tab *Kontakte* > *Gutscheincodes* > *Gutscheinkampagnen verwalten*
> **ActiveCampaign-Tarif**: jeder Tarif (das getrackte Ereignis braucht Event-Tracking)
> **Modul**: *Gutscheincodes* (standardmäßig aus)

Eine Gutscheinkampagne gibt jedem ActiveCampaign-Kontakt **einen eigenen, einmal nutzbaren
Shopware-Code** und schreibt ihn in ein Kontaktfeld. Ihre Automatisierungen (Willkommen,
Rückgewinnung, Warenkorbabbruch, Geburtstag) verwenden den Personalisierungs-Tag des Felds, z. B.
`%SW_COUPON_WELCOME%`, in ihren E-Mails. Niemand kopiert Codes von Hand.

## Kampagne einrichten

1. Legen Sie in Shopware unter *Marketing > Aktionen* eine Aktion mit eingeschalteten Optionen
   **Codes verwenden** und **Individuelle Codes** und einem Code-Muster an (z. B.
   `WELCOME-%s%s%s%s%s%d`). Ihre Rabatte, Bedingungen und Gültigkeit gelten für jeden Code. Codes
   müssen Sie nicht erzeugen: Das erledigt das Plugin.
2. Schalten Sie das Modul *Gutscheincodes* in der Plugin-Konfiguration und in der Verbindung ein.
3. Öffnen Sie *Gutscheinkampagnen verwalten*, klicken Sie auf **Kampagne hinzufügen** und geben Sie
   einen Namen, einen **Schlüssel** (z. B. `welcome`; später nicht änderbar) und die Aktion an.
4. Wählen Sie ein Textfeld von ActiveCampaign oder speichern Sie und klicken Sie auf **Feld
   SW_COUPON_WELCOME anlegen**.
5. Optional: Mindestvorrat und Codes pro Auffüllung, eine Höchstzahl an Codes, eine Gültigkeit je Code
   in Tagen, der Tag bei Einlösung und das getrackte Ereignis `coupon_redeemed`.

## So erhalten Kontakte ihren Code

| Auslöser | Einrichtung | Zeitpunkt |
|---|---|---|
| CMS-Formular | Im Formular-Element die *Gutscheinkampagne* wählen | Der Code steht im Feld, **bevor** der Kontakt in die Automatisierung des Formulars kommt, meist binnen Sekunden |
| Flow Builder | Aktion *ActiveCampaign: Gutscheincode vergeben* mit der Kampagne | In der Warteschlange wie die anderen Flow-Aktionen (etwa 15 Sekunden) |
| ActiveCampaign-Automatisierung | Siehe unten | Wenige Sekunden, nachdem der Kontakt in die Automatisierung kommt |
| Kommandozeile | `bin/console mvx-active-campaign:coupons:issue welcome anna@example.com` | Sofort |

**Ein Kontakt, ein Code je Kampagne.** Ein Kontakt, der erneut anfragt, erhält denselben Code. Einen
neuen Code gibt es nur, wenn der alte nicht mehr nutzbar ist: Er wurde in einer Bestellung verwendet,
in Shopware gelöscht, seine eigene Gültigkeit ist abgelaufen oder die Kampagne nutzt jetzt eine andere
Aktion.

### Aus einer ActiveCampaign-Automatisierung

1. Klicken Sie bei der Kampagne auf **URL für Automatisierungen anzeigen** und kopieren Sie die URL
   (nur Bearbeiter; sie enthält das geheime Webhook-Token der Verbindung).
2. Fügen Sie in der Automatisierung die Aktion **Webhook** mit dieser URL hinzu.
3. Fügen Sie als nächsten Schritt **Warten bis** mit der Bedingung *SW_COUPON_WELCOME ist nicht leer*
   hinzu, danach die E-Mail mit `%SW_COUPON_WELCOME%`.

Der Shop muss per https erreichbar sein (dieselben Voraussetzungen wie bei [Webhooks](07-webhooks.md#voraussetzungen)).
Ein neues Webhook-Token ändert auch diese URL: Passen Sie danach die Automatisierungen an.

## Vorrat und Warnungen

Das Plugin hält genug freie Codes vor: Alle 15 Minuten und nach jeder Vergabe erhält ein Vorrat unter
dem Mindestvorrat neue Codes (nie mehr als die Höchstzahl). **Jetzt auffüllen** erledigt das sofort.

| Status | Bedeutung |
|---|---|
| OK | Genug freie Codes |
| Wird knapp | Weniger freie Codes als der Mindestvorrat, z. B. weil die Höchstzahl erreicht ist |
| Aufgebraucht | Kein freier Code: Kontakte warten (die Anfrage wird wiederholt), bis der Vorrat aufgefüllt ist |
| Gestört | Die Aktion fehlt, ist inaktiv, abgelaufen oder ohne individuelle Codes, oder ihr Muster erlaubt keine weiteren Codes |

Aufgebrauchte und gestörte Kampagnen erscheinen auf der Kampagnenseite, auf der Karte der Verbindung,
im Health-Check (`mvx-active-campaign:health`) und im Protokoll.

## Wenn ein Code eingelöst wird

Löst ein Kunde einen Code im Storefront- oder Headless-Checkout ein, markiert das Plugin ihn als
eingelöst und fügt dem Kontakt, der den Code erhalten hat, den Tag hinzu (Standard
`coupon-redeemed-<key>`), auch wenn die Bestellung mit einer anderen E-Mail-Adresse aufgegeben wurde.
Mit *Ereignis coupon_redeemed tracken*, Event-Tracking der Verbindung und der Tracking-Einwilligung des
Kunden wird auch das Ereignis `coupon_redeemed` gesendet. In der Administration angelegte Bestellungen
zählen nicht.

## Gültigkeit je Code

Mit *Code gültig (Tage)* läuft ein Code so viele Tage nach der Vergabe ab: Das Plugin sperrt ihn in
Shopware (der Checkout lehnt ihn wie einen benutzten Code ab) beim nächsten Lauf der 15-Minuten-Aufgabe.
Ohne diese Einstellung gilt nur die Gültigkeit der Aktion.

## Datenschutz

Das Plugin speichert zu einem Code keine E-Mail-Adresse, nur einen geschlüsselten Hash. Das Löschen
einer Person entfernt die Verbindung zwischen Person und Code (der Code wird niemand anderem gegeben);
der Export listet die Codes der Person. Das Anonymisieren eines Kontakts in ActiveCampaign leert auch die
Gutscheinfelder. Den Kundennamen, den Shopware zu einem benutzten Code schreibt, verwaltet Shopware als
Teil der Bestelldaten.

Zurück zum [Inhalt](index.md)
