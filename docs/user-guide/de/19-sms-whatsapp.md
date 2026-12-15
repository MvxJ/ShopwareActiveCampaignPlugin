# Telefonnummern und SMS-/WhatsApp-Einwilligungen

> **Admin-Pfad**: Verbindung > Tab *Kontakte und Listen* > *SMS- & WhatsApp-Einwilligungen*
> **ActiveCampaign-Tarif**: jeder Tarif (benutzerdefinierte Felder); für den SMS-Versand ist das SMS-Add-on von ActiveCampaign nötig
> **Modul**: Teil von *Kontakte und Listen* (die Einwilligungen sind standardmäßig aus)

Das Plugin überträgt die Telefonnummer Ihrer Kontakte im internationalen Format (E.164, z. B.
`+48600123456`) und erfasst **getrennte** Einwilligungen für SMS und WhatsApp bei Registrierung,
Checkout, im Kundenkonto und in CMS-Formularen. Die Einwilligung geht als Kontaktfeld an
ActiveCampaign, sodass Ihre Automationen SMS oder WhatsApp nur an Personen senden, die zugestimmt
haben. Die SMS-Einwilligung ist immer unabhängig von der E-Mail-Einwilligung (Newsletter).

## Telefonnummern in E.164

Die Telefonnummer jedes Kontakts (Standard-Rechnungsadresse) wird vor dem Senden umgewandelt:

| Im Shop eingegeben | Land der Adresse | An ActiveCampaign |
|---|---|---|
| `600 123 456` | Polen | `+48600123456` |
| `0048 600 123 456` oder `+48 600-123-456` | beliebig | `+48600123456` |
| `0151 2345678` | Deutschland | `+491512345678` (führende 0 entfernt) |
| `06 1234 5678` | Italien | `+390612345678` (Italien behält die 0) |
| `48600123456` | Polen | `+48600123456` (Ländervorwahl nicht doppelt) |
| `call me`, `12345`, Nummer eines unbekannten Landes | | nichts (die Nummer bleibt in Shopware) |

Das Land stammt aus der Rechnungsadresse, sonst aus dem Verkaufskanal, sonst aus dem *Standardland
für Telefonnummern* der Verbindung. Rund 60 Länder sind bekannt (EU/EWR, Schweiz, Großbritannien,
Nordamerika, Australien und weitere). Installiert Ihr Projekt `giggsey/libphonenumber-for-php`, wird
dessen vollständige Prüfung verwendet. Eine Nummer, die nicht umgewandelt werden kann, wird nicht
gesendet; so bleiben die Daten in ActiveCampaign sauber.

Schalten Sie an der Verbindung unter *An ActiveCampaign gesendete personenbezogene Daten* die
*Telefonnummer* aus, wird keine Nummer gesendet und die SMS-/WhatsApp-Einwilligungen lassen sich
nicht einschalten.

## Einwilligungen einrichten

1. Öffnen Sie an der Verbindung den Tab *Kontakte und Listen*, Karte *SMS- & WhatsApp-Einwilligungen*.
2. Schalten Sie **SMS-/WhatsApp-Einwilligungen erfassen** ein, wählen Sie die Kanäle (SMS, WhatsApp)
   und wo die Checkboxen erscheinen (Registrierung, Checkout, Kundenkonto). Speichern.
3. Beim Speichern werden die ActiveCampaign-Felder `SW_SMS_CONSENT`, `SW_SMS_CONSENT_DATE`,
   `SW_WHATSAPP_CONSENT` und `SW_WHATSAPP_CONSENT_DATE` angelegt (oder **Felder anlegen**).
4. Optional: Texte der Checkboxen ändern. Leer bedeutet den Standardtext der Storefront-Textbausteine
   (`mvx-active-campaign.channelConsent.sms.label`) mit Hinweis auf den Widerruf.
5. Starten Sie Ihre SMS-Automationen in ActiveCampaign mit der Bedingung `SW_SMS_CONSENT` *ist*
   `granted` (WhatsApp: `SW_WHATSAPP_CONSENT`).

| Einstellung | Standard | Bedeutung |
|---|---|---|
| Kanäle | SMS | Welche Checkboxen angeboten werden |
| Checkboxen anzeigen bei | Registrierung, Checkout, Kundenkonto | Erfassungsorte (CMS-Formulare je Formular) |
| Kontakte mit Einwilligung taggen | an | Tag `sw-sms-consent` / `sw-whatsapp-consent`, solange die Einwilligung besteht |
| Standardland für Telefonnummern | keins | Für nationale Nummern, wenn die Adresse kein Land hat |
| SMS-Liste in ActiveCampaign | keine | Optional und **experimentell**, siehe unten |

## Was Kunden sehen

- **Registrierung und Checkout**: unter der Newsletter-Checkbox je Kanal eine Checkbox und ein
  Telefonfeld (mit der Rechnungsnummer vorbelegt). Die Checkbox ist nie vorausgewählt. Ist eine Box
  angehakt und kann die Nummer nicht umgewandelt werden, zeigt das Formular einen Fehler und nichts
  wird gespeichert.
- **Kundenkonto** *Newsletter-Themen*: Die Karte *SMS & WhatsApp* zeigt die Einwilligungen und die
  Nummer; Kunden widerrufen (Haken entfernen und speichern) oder willigen erneut ein. Der Menüeintrag
  erscheint auch, wenn keine Newsletter-Themen verwaltet werden können.
- **CMS-Formulare**: Wählen Sie im Formularelement *SMS-/WhatsApp-Checkboxen* (SMS oder SMS und
  WhatsApp) und fügen Sie ein Telefonfeld hinzu. Die Einwilligung wird gespeichert, wenn die Eingabe
  verarbeitet wird, also nach dem E-Mail-Double-Opt-in, falls dieses genutzt wird.

## Was ActiveCampaign erhält

| Situation | `SW_SMS_CONSENT` | `SW_SMS_CONSENT_DATE` | Tag | SMS-Liste (optional) |
|---|---|---|---|---|
| nie eingewilligt | nicht gesendet | nicht gesendet | keiner | nicht gesendet |
| eingewilligt | `granted` | Datum der Einwilligung | `sw-sms-consent` | eingetragen |
| widerrufen | leer | Datum des Widerrufs | entfernt | ausgetragen |

Ein Kontakt ohne SMS-Einwilligung erhält das Kennzeichen nie, auch nicht mit Newsletter-Einwilligung.
Einen Wert, den Sie selbst in ActiveCampaign setzen, ändert das Plugin erst, wenn der Kunde im Shop
einwilligt oder widerruft. Die Nummer einer erteilten Einwilligung hat Vorrang vor der Rechnungsnummer.

**Widerrufe** im Kundenkonto, über die Store API oder in ActiveCampaign werden sofort übertragen. In
ActiveCampaign widerruft das Austragen aus der konfigurierten SMS-Liste (z. B. eine STOP-Antwort) oder
das Leeren von `SW_SMS_CONSENT` / `SW_WHATSAPP_CONSENT` die Einwilligung in Shopware (Webhooks
*unsubscribe* und *update* müssen aktiv sein). Eine in ActiveCampaign **erteilte** Einwilligung wird
nie übernommen: Einwilligungen kommen nur aus den Checkboxen des Shops.

## SMS-Liste (experimentell)

SMS-Einwilligungen können in ActiveCampaign auch an einer SMS-Liste hängen. Wählen Sie eine
*SMS-Liste in ActiveCampaign*, werden Kontakte mit SMS-Einwilligung eingetragen und bei Widerruf
ausgetragen. Standardmäßig ist das aus: Das Eintragen über die API kann die SMS-Bestätigung von
ActiveCampaign umgehen, und ActiveCampaign kann trotzdem eine eigene Bestätigungs-SMS senden. Prüfen
Sie das Verhalten in Ihrem ActiveCampaign-Konto, bevor Sie es nutzen. Für WhatsApp gibt es in der
ActiveCampaign-API keine Liste, nur Feld und Tag.

## Nachweis und Datenschutz

Jede Einwilligung wird je Verkaufskanal und E-Mail-Adresse in Shopware gespeichert: Zeitpunkt, Quelle
(Registrierung, Checkout, Kundenkonto, Store API, Formular, ActiveCampaign), angezeigter Text und
dessen Hash, Telefonnummer und ein verschlüsselter Hash der IP-Adresse. Frühere Einwilligungen und
Widerrufe bleiben in einem Verlauf (die letzten 20). Die Einwilligungen bleiben als Nachweis erhalten,
solange die Daten der Person bestehen, auch nach dem Löschen des Kundenkontos; eine Löschung nach
DSGVO entfernt sie, der Export listet sie auf. Shopware sendet selbst keine SMS und hat kein
SMS-Double-Opt-in. Siehe [Datenschutz und DSGVO](12-privacy.md).
