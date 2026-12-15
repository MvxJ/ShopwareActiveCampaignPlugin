# CMS-Formulare (Erlebniswelten)

> **Pfad in der Administration**: *Inhalte > Erlebniswelten*, Block-Kategorie **ActiveCampaign**; Einstellungen unter
> Verbindung > *Formulare und Ereignisse*
> **ActiveCampaign-Tarif**: jeder Tarif
> **Modul**: *CMS-Formulare* (standardmäßig aus)

![cms form element](../img/11-cms-form-element.png)

![storefront cms form](../img/09-storefront-cms-form.png)

## Blöcke

| Block | Verwenden Sie ihn für |
|---|---|
| ActiveCampaign-Formular | Ein natives Formular mit Ihren Feldern, Liste, Tags, Automation, Einwilligungstext und Meldungen |
| ActiveCampaign-Newsletter-Anmeldung | Ein fertiges Newsletter-Formular: E-Mail, optional Vorname, eine Liste |
| ActiveCampaign-Formular (Einbettung) | Ein in ActiveCampaign gestaltetes Formular, das erst nach der Cookie-Einwilligung geladen wird |
| Text, Bild und ActiveCampaign-Formular | Drei Spalten mit einem Newsletter-Element |

Ziehen Sie den Block in ein Layout, wählen Sie die Verbindung und die Liste, speichern Sie und weisen
Sie das Layout wie gewohnt einer Kategorie oder Landingpage zu. Ein Formularelement erscheint nur in
den Verkaufskanälen seiner Verbindung.

## Nativ oder eingebettet?

**Native Formulare** (empfohlen) werden von Shopware gerendert: Es sind weder ein
ActiveCampaign-Skript noch ein Cookie nötig, sie nutzen das Double-Opt-In und das Design Ihres Shops
und funktionieren in Headless-Shops.

- Felder: E-Mail (immer), Vorname, Nachname, Telefon und Ihre benutzerdefinierten
  ActiveCampaign-Felder, mit Bezeichnung, Platzhalter, Pflichtfeld und Breite je Feld.
- Ein Formular mit Liste zeigt immer die Einwilligungs-Checkbox (Standardtext mit Link zur
  Datenschutzseite oder Ihr eigener Text). Der Einwilligungstext wird als Nachweis mit der Übermittlung
  gespeichert.
- Spamschutz: die Captchas von Shopware, ein verstecktes Honeypot-Feld und Rate Limits.
- **Double-Opt-In**: Mit dem Verbindungsmodus *Shopware* erhält der Besucher die Mail *ActiveCampaign-Formular:
  Double-Opt-in* (bearbeitbar unter *Einstellungen > E-Mail-Templates*, gesendet vom Flow
  *ActiveCampaign form double opt-in*). Vor dem Klick erreicht nichts ActiveCampaign.
- Bei angemeldeten Kunden sind E-Mail und Name vorausgefüllt. *Anzeigen für* blendet das Formular für
  angemeldete Kunden oder Besucher aus, die bereits abonniert haben.

**Eingebettete Formulare** zeigen ein in ActiveCampaign erstelltes Formular (mit dessen Listen, Tags,
Double-Opt-In und Design). Sein Skript wird erst geladen, nachdem der Besucher das Cookie
*ActiveCampaign-Formulare* erlaubt hat; vorher wird ein Platzhalter mit einem Button zu den
Cookie-Einstellungen angezeigt. Geben Sie den Formular-Host ein (`youraccount.activehosted.com`, siehe
den Einbettungscode des Formulars). Eingebettete Formulare funktionieren nicht headless.

## Shopware-Kontaktformular

Ein Schalter unter *Formulare und Ereignisse* (standardmäßig aus) sendet Anfragen über das
Kontaktformular als Kontakt mit einem Tag (Standard `shopware-contact-form`) ohne Liste an
ActiveCampaign. Betreff und Nachricht werden nicht gesendet.

Weiter: [Flow Builder und Rule Builder](09-flow-rule-builder.md)
