# Flow Builder und Rule Builder

## Flow Builder

> **Pfad in der Administration**: *Automation > Flow Builder* (Shopware 6.6: *Einstellungen > Flow Builder*), Aktionsgruppe und Auslöser **ActiveCampaign**
> **ActiveCampaign-Tarif**: jeder Tarif; Automations-Aktionen erfordern einen Tarif mit Automationen
> **Modul**: *Flow Builder* (standardmäßig aus)

![flow builder](../img/08-flow-builder.png)

**Aktionen** (bei jedem Auslöser mit einem Kunden oder einer Bestellung sowie bei den
ActiveCampaign-Auslösern):

| Aktion | Auswirkung in ActiveCampaign |
|---|---|
| Tags hinzufügen / Tags entfernen | Tags am Kontakt (werden bei Bedarf angelegt) |
| In Liste eintragen / aus Liste austragen | Listenstatus des Kontakts |
| Zu Automatisierung hinzufügen / aus Automatisierung entfernen | Startet oder beendet eine Automation für den Kontakt |
| Event senden | Ein Ereignis im Event-Tracking |
| Kontaktfeld setzen | Ein Standard- oder benutzerdefiniertes Feld |

Aktionen laufen im Hintergrund und halten die anderen Aktionen eines Flows nie an. Listen,
Automationen und Felder gehören zu einem Konto: Wählen Sie die Verbindung in der Aktion. *In Liste
eintragen* und *Event senden* laufen nur mit Newsletter-Einwilligung, es sei denn, Sie wählen *Der
Shop hat eine andere Rechtsgrundlage*.

**Auslöser** (benötigen die [Webhooks](07-webhooks.md)): *Kontakt angemeldet*, *Kontakt abgemeldet*,
*Tag hinzugefügt*, *Tag entfernt* und, mit CRM, *Deal geändert*. Sie können Mails an den Kunden senden
und jede Kundenaktion verwenden. Beispiel: Tag `vip` in ActiveCampaign hinzugefügt → dem Kunden die
Kundengruppe „VIP“ zuweisen.

## Rule Builder

> **Pfad in der Administration**: *Automation > Rule Builder* (Shopware 6.6: *Einstellungen > Rule Builder*), Bedingungsgruppe **ActiveCampaign**
> **ActiveCampaign-Tarif**: jeder Tarif; Scores erfordern Lead Scoring
> **Modul**: *Rule Builder* (standardmäßig aus)

![rule builder](../img/10-rule-builder.png)

| Bedingung | Beispiel |
|---|---|
| ActiveCampaign-Tag | Kunde hat den Tag `vip` |
| ActiveCampaign-Liste | Kunde ist in „Angebote“ eingetragen |
| ActiveCampaign-Bounce | E-Mail ist gebounct (Hard oder Soft Bounce) |
| ActiveCampaign-Score | Lead Score beträgt mindestens 50 |

Verwenden Sie sie überall, wo Regeln funktionieren: Promotions, Preise, Versand- und Zahlungsarten,
Flows. Beispiel: eine Promotion für Kunden mit dem Tag `vip`.

Regeln rufen ActiveCampaign nie auf, während ein Kunde einkauft: Sie lesen Daten, die das Plugin aus
Webhooks, einer stündlichen Aktualisierung und einer Aktualisierung nach jeder Anmeldung speichert.
Anonyme Besucher treffen nie zu.

Weiter: [CRM und Custom Objects](10-crm-custom-objects.md)
