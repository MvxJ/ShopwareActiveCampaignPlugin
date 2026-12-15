# 0.30.0

* Migration von einer anderen Integration (Verbindungs-Tab *Synchronisation*, *Migration von einer anderen Integration*; Befehle `mvx-active-campaign:migration:*`): erkennt DeepData-Verbindungen, Kontakte und Kontaktfelder, die Mothership, Automation People oder eine andere Integration in ActiveCampaign hinterlassen hat
* Probelauf mit Bericht vor jeder Änderung: zugeordnete, neue und widersprüchliche Datensätze sowie Datensätze nur in ActiveCampaign für Kontakte und Bestellungen (über E-Mail-Adresse, Bestell-ID oder Bestellnummer), filterbar und als CSV oder JSON exportierbar; er läuft seitenweise in der Bulk-Queue und setzt dort fort, wo er angehalten wurde
* Anwenden nach Bestätigung (nur für einen Probelauf jünger als 24 Stunden): alte DeepData-Verbindung mit ihrer Historie übernehmen, oder beide behalten und Bestellungen der alten überspringen, oder nur Kontakte und Felder; die nächste Synchronisation aktualisiert die verknüpften Kontakte und Bestellungen statt Duplikate anzulegen, Bestellungen behalten ihre alte externe ID
* Felder der bisherigen Integration (z. B. letztes Bestelldatum, Gesamtumsatz) bleiben erhalten und werden vom Plugin befüllt, darauf basierende Automationen funktionieren weiter
* Die Migration löscht oder ändert nichts in ActiveCampaign; eine übernommene DeepData-Verbindung und ihre Bestellungen werden vom Plugin nie gelöscht; der Assistent warnt, wenn die bisherige Integration noch schreibt

# 0.29.0

* Telefonnummern gehen im internationalen Format (E.164, z. B. `+48600123456`) an ActiveCampaign: nationale Nummern erhalten die Ländervorwahl des Landes der Adresse (rund 60 Länder; libphonenumber, wenn installiert), nicht umwandelbare Nummern werden nicht mehr gesendet
* SMS- und WhatsApp-Einwilligungen, getrennt von der E-Mail-Einwilligung (standardmäßig aus; Verbindungs-Tab *Kontakte und Listen*): Checkboxen mit Telefonfeld bei Registrierung, Checkout, im Kundenkonto *Newsletter-Themen*, in CMS-Formularen und über die Store API (`/store-api/mvx-active-campaign/channel-consents`)
* Die Einwilligung geht als Kontaktfelder `SW_SMS_CONSENT` / `SW_WHATSAPP_CONSENT` (`granted` und Datum) und Tags `sw-sms-consent` / `sw-whatsapp-consent` an ActiveCampaign; Kontakte ohne Einwilligung erhalten nie das Kennzeichen; optionale, experimentelle SMS-Liste
* Widerrufe im Kundenkonto, über die Store API oder in ActiveCampaign (Austragen aus der SMS-Liste, geleertes Feld) werden sofort übertragen; eine in ActiveCampaign erteilte Einwilligung wird nie übernommen
* Nachweis je Verkaufskanal und Adresse (Zeitpunkt, Quelle, Text und dessen Hash, Telefonnummer, IP-Hash, Verlauf), bleibt nach dem Löschen des Kunden erhalten, wird mit der Person gelöscht und exportiert; die Einwilligungen setzen das Senden von Telefonnummern voraus (Datenminimierung)

# 0.28.0

* Produktbenachrichtigungen (Modul `productAlerts`): „Benachrichtigen“ auf Produktseiten (unter dem Kaufen-Button), als CMS-Element *Produktbenachrichtigung (Benachrichtigen)* und über die Store API; Kunden lassen sich benachrichtigen, wenn ein Produkt wieder verfügbar ist oder sein Preis sinkt
* Shopware erkennt die Änderung (Bestellungen, Administration, Importe und APIs) und ActiveCampaign sendet die E-Mail: Der Kontakt erhält die Felder `SW_ALERT_*` (Produktname, URL, Bild, Preise, Währung, Typ, Abmeldelink) und danach das Event `back_in_stock` oder `price_drop`, das Ihre Automatisierung startet
* Kein Spam bei einem Bestand, der zwischen 0 und 1 wechselt: Wartezeit (10 Minuten) und Sperrzeit (24 Stunden); jede Benachrichtigung wird einmal gesendet; eine zweite Benachrichtigung desselben Kontakts wartet 30 Minuten; große Mengen laufen über die Bulk-Warteschlange
* Preissenkungen ab einer Schwelle (10 %) unter dem Preis bei der Anmeldung oder unter einem Wunschpreis; optional für Merklisten von Kunden mit Newsletter-Einwilligung, wobei sich kleine Senkungen summieren
* Einwilligung je Verbindung: nur Benachrichtigung (Standard; der Kontakt kommt auf eine eigene Benachrichtigungsliste, keine Marketingliste), optionales oder erforderliches Newsletter-Kontrollkästchen; Gäste bestätigen per E-Mail (neue E-Mail-Vorlage und Flow), Honeypot, Captcha und Ratenbegrenzung
* Einstellungen je Verbindung im neuen Tab *Benachrichtigungen*, eine Liste der Benachrichtigungen mit Filtern und die meistgewünschten Produkte in der Administration; Kunden verwalten ihre Benachrichtigungen im Konto
* Datenschutz: Benachrichtigungen laufen nach 90 Tagen ab, werden mit der Person gelöscht und exportiert; das Anonymisieren eines Kontakts leert auch die Benachrichtigungsfelder

# 0.27.0

* Gutscheincodes (Modul `coupons`): Gutscheinkampagnen verbinden eine Shopware-Aktion mit individuellen Codes mit einem ActiveCampaign-Feld (`SW_COUPON_<KEY>`); jeder Kontakt erhält je Kampagne einen eigenen Code, der für E-Mails von Automatisierungen in das Feld geschrieben wird (`%SW_COUPON_<KEY>%`)
* Codes vergeben CMS-Formulare (bevor der Kontakt in die Automatisierung des Formulars kommt), die Flow-Builder-Aktion "ActiveCampaign: Gutscheincode vergeben", die Webhook-Aktion einer ActiveCampaign-Automatisierung (neuer Endpunkt `/api/mvx-active-campaign/coupon/...`) und `mvx-active-campaign:coupons:issue`; ein Kontakt behält seinen Code und erhält nur dann einen neuen, wenn der alte eingelöst, gelöscht oder abgelaufen ist
* Code-Vorräte werden unter einem Mindestvorrat automatisch aufgefüllt (Aufgabe alle 15 Minuten, optionale Höchstzahl); aufgebrauchte oder gestörte Kampagnen erscheinen in der Administration und im Health-Check; optionale Gültigkeit je Code in Tagen
* Ein eingelöster Code markiert die Zuordnung als eingelöst, versieht den Kontakt mit einem Tag (`coupon-redeemed-<key>`) und kann das getrackte Ereignis `coupon_redeemed` senden; in der Administration angelegte Bestellungen zählen nicht
* Datenschutz: Zuordnungen speichern nur einen geschlüsselten E-Mail-Hash und werden mit der Person gelöscht und exportiert; das Anonymisieren eines Kontakts leert auch die Gutscheinfelder
* Befehle `mvx-active-campaign:coupons:issue`, `coupons:refill` und `coupons:status`
* Fehlerbehebung: Ein eingereihtes Anlegen der Standard-Feldzuordnungen einer inzwischen gelöschten Verbindung wird übersprungen statt wiederholt
* Fehlerbehebung: Eine Änderung einer Verbindung, ihrer Verkaufskanäle oder der Plugin-Konfiguration entfernt die Storefront-Seiten des Plugins aus dem HTTP-Cache, sodass Tracking- und Formulareinstellungen sofort gelten

# 0.26.0

* Dokumentation: Benutzerhandbuch auf Englisch, Deutsch und Polnisch (Installation, Verbindung, alle Module, Datenschutz, Monitoring, Fehlerbehebung, FAQ, Deinstallation) unter `docs/user-guide`; Entwicklerdokumentation (Architektur, Modulreferenz, Erweiterungspunkte, Store API, Befehle, Entwicklung und Release) unter `docs/developer`; die README ist jetzt eine kurze Übersicht
* Vorbereitung für den Shopware Store unter `docs/store`: Listing-Texte auf Englisch und Deutsch mit Funktionstabelle, Screenshot-Liste, Storyboard für das Video, Review-Checkliste, Entwurf des Changelogs 1.0.0 und Release-Checkliste
* Store-Screenshots werden von einem Playwright-Skript gegen den E2E-Shop erzeugt (`npm run screenshots` in `tests/E2E`)
* Tests: Installation und Aktivierung rufen keinen externen Dienst auf; ohne Verbindung funktionieren Storefront, Registrierung, Checkout und Administration, und nichts erreicht ActiveCampaign
* Release-Workflow: manueller Probelauf (Zip als Workflow-Artefakt, nichts wird veröffentlicht), Prüfung, dass Tag und Version übereinstimmen und beide Changelogs den Eintrag haben, Store-Compliance-Validierung und Prüfung des Zip-Inhalts
* Der Hinweis zu Konversionen in der Administration verweist auf das Benutzerhandbuch

# 0.24.0

* Befehle: `mvx-active-campaign:sync:full` (Resync-Läufe je Verbindung, Verkaufskanal und Typ; `--force`, `--dry-run`, `--wait`), `mvx-active-campaign:sync:retry-failed`, `mvx-active-campaign:metadata:refresh` (läuft sofort, `--queue` für einen Worker) und `mvx-active-campaign:health`; Aliasse `mvx-active-campaign:connection:test` (testet jetzt auch gespeicherte Zugangsdaten mit `--connection` oder `--all`) und `mvx-active-campaign:webhooks:register`; jeder Befehl hat eine Hilfe mit Beispielen und Exit-Codes, die meisten `--format=json`
* `mvx-active-campaign:status` zeigt je Verbindung Status, letzten Test, Fehler seit, Sync-Zahlen je Typ (ausstehend, synchronisiert, fehlgeschlagen, aufgegeben, übersprungen), den letzten Resync-Lauf, die Queues mit dem Alter der ältesten Nachricht und eine Health-Zeile
* Health-Check (Befehl und `GET /api/_action/mvx-active-campaign/health`, 503 bei kritischem Zustand): ungültige Zugangsdaten, nicht erreichbare Konten, fehlgeschlagene und aufgegebene Datensätze, Alter der ältesten Nachricht in der Queue; Monitoring-Exit-Codes 0–3 für Nagios, Icinga und Cron
* Ausfallbenachrichtigungen: eine Verbindung, die länger als `healthAlertMinutes` (Standard 30) fehlschlägt, erzeugt einmalig eine Benachrichtigung in der Administration und einen kritischen Logeintrag; eine weitere Benachrichtigung, sobald sie wieder funktioniert (Task `health_check`, alle 5 Minuten)
* `privacy:erase`, `cleanup-remote` und `sync:full --force` fragen im interaktiven Modus nach einer Bestätigung; `--no-interaction` (oder `--force`) überspringt sie
* README: Befehlsreferenz, Monolog-Routing (rotierende Datei, E-Mail bei kritischen Einträgen) und Monitoring-Beispiele

# 0.23.0

* Kundenpräferenzen: Listenzuordnungen erhalten „Vom Kunden verwaltbar“, „Bei Anmeldung anbieten“, eine Position sowie Bezeichnung und Beschreibung je Sprache; Kunden wählen ihre Newsletter-Themen auf der neuen Kontoseite *Newsletter-Themen* (Eintrag in der Kontonavigation und im Kontomenü im Header), Headless-Shops über `GET`/`PATCH /store-api/mvx-active-campaign/preferences`
* Die Abmeldung von einer Liste hat für diese Liste immer Vorrang; die Anmeldung zu einer einwilligungspflichtigen Liste startet das Newsletter-Double-Opt-in von Shopware, wenn noch keine Einwilligung vorliegt; „Von allen abmelden“ widerruft die Newsletter-Einwilligung; die Seite liest nur lokale Daten (kein Aufruf von ActiveCampaign)
* Einwilligungs-Checkbox mit Listenauswahl bei Registrierung und Checkout (bei der Anmeldung angebotene Listen); Headless-Shops senden `mvxActiveCampaign: {consent, lists}` mit `/store-api/account/register` und `/store-api/checkout/order`; nur die gewählten Listen werden gespeichert
* Geändertes Webhook-Verhalten: eine Abmeldung in ActiveCampaign von einer vom Kunden verwaltbaren Liste speichert eine Listenpräferenz und widerruft nicht mehr die gesamte Newsletter-Einwilligung; andere Listen verhalten sich wie bisher
* Store API: `POST /store-api/mvx-active-campaign/track-event` (eigene Events) und `GET /store-api/mvx-active-campaign/tracking/identity` (Identität für das Site-Tracking) für Headless-Shops; `src/Resources/Schema/StoreApi/openapi.json` dokumentiert alle Store-API-Routen des Plugins in `/store-api/_info/openapi3.json`
* Datenschutz: Listenpräferenzen (`activecampaign_list_preference`) werden mit der Person gelöscht und exportiert; neuer Einwilligungstyp `list_preference`

# 0.22.0

* Custom Objects (Modul `customObjects`, Enterprise-Tarife): Merkzettel-Einträge und Produktbewertungen registrierter Kunden werden zu ActiveCampaign-Custom-Object-Datensätzen, verknüpft mit dem Kontakt des Kunden und per externer ID (= Shopware-ID) aktualisiert; die Typen werden im neuen Verbindungs-Tab „Custom Objects“ aktiviert
* Das Plugin legt pro Typ ein privates Schema an (`shopware-wishlist-item`, `shopware-product-review`), übernimmt ein vorhandenes Schema mit gleichem Slug und erweitert Schemas nur um Felder; es löscht nie Schemas oder Datensätze, die es nicht angelegt hat; „Schemas anlegen oder aktualisieren“ im Tab; bestehende Merkzettel und Bewertungen werden gesendet, sobald das Schema bereit ist
* Das Löschen eines Merkzettel-Eintrags, Merkzettels, Produkts, Kunden oder einer Bewertung löscht den Datensatz per externer ID
* Ein Tarif ohne Custom Objects (HTTP 402/403) wird im Tab angezeigt und pausiert das Modul ohne Fehler in der Warteschlange; der API-Schlüssel wird nicht als ungültig markiert
* Datenschutz: „Daten löschen“ entfernt die Custom-Object-Datensätze der Person (Modi delete und anonymize), der Export listet sie; neuer Erweiterungspunkt `Privacy\Erasure\RemoteErasureStepInterface`
* Erweiterungspunkt `CustomObject\Type\CustomObjectTypeInterface`, um einem Typ Felder hinzuzufügen
* Abonnements, Reservierungen und ein generischer Mapper für beliebige Entitäten sind nicht Teil dieses Release

# 0.21.0

* Datenschutz (DSGVO): neuer Löschmodus `anonymize` neben `delete` (Standard) und `keep`: Kontakt und E-Commerce-Kunde erhalten eine Platzhalteradresse (`erased-<hash>@anonymized.invalid`), Namen, Telefon und zugeordnete Felder werden geleert und Listen abgemeldet, Bestellungen bleiben für die Statistik; mit `delete` werden auch die E-Commerce-Bestellungen eines gelöschten Kunden gelöscht
* Löschliste: gelöschte und anonymisierte Adressen werden als verschlüsselter Hash pro Verbindung gespeichert (`activecampaign_erasure`), damit spätere Bestelländerungen, Gastdatensätze oder Neusynchronisationen die Person nie wieder anlegen (Code `erased`); ein neues Konto oder eine neue Newsletter-Einwilligung nach der Löschung beginnt eine neue Beziehung
* „ActiveCampaign-Daten löschen“ für einen Kunden, der in Shopware bleibt (Datenschutz-Karte im ActiveCampaign-Tab des Kunden, Konsolenbefehl `mvx-active-campaign:privacy:erase`, Admin-API): reiht die Schritte des gewählten Modus ein, entfernt die Person aus allen Plugin-Tabellen und reduziert Formulareinsendungen auf den Einwilligungsnachweis
* Datenexport (Auskunftsrecht): eine JSON-Datei mit den Einwilligungen, allen lokalen Zeilen und den aktuellen ActiveCampaign-Daten des Kunden (bei API-Fehlern teilweise)
* Datenminimierung pro Verbindung: Vor-/Nachname, Telefon und die Identifizierung angemeldeter Besucher im Site-Tracking abschaltbar
* Karte „Datenschutz und Aufbewahrung“ in der Plugin-Konfiguration: Ereignisprotokoll, Formularwerte, fehlgeschlagene Webhook-Ereignisse (neu), Warenkorbverlauf (neu), Synchronisationsfehler (neu, 90 Tage) und nicht verknüpfte Remote-Kontakte (neu, 180 Tage), täglich bereinigt
* Jeder Eintrag des Log-Kanals `activecampaign` wird maskiert (E-Mail, Telefon, Namen, Adressen, Geheimnisse), auch in den Logdateien des Shops
* Der Widerruf der Tracking-Einwilligung schaltet ein bereits geladenes Tracking-Skript ab und löscht die ActiveCampaign-Cookies; das CMP-Bridge-Ereignis akzeptiert `forms` für eingebettete Formulare
* Headless-Einwilligung: die Store-API-Route `/store-api/mvx-active-campaign/tracking-consent` speichert die Entscheidung des Besuchers im Kontext-Token
* Zusätzliche Berechtigung „ActiveCampaign-Datenschutz“ für Datenschutz-Karte, Export und Löschung; neue Protokollkategorie „Datenschutz“ für protokollierte Löschungen und Exporte
* Neues Dokument `docs/privacy.md` (Englisch): Datenflüsse, Unterauftragsverarbeiter, Einwilligungen, Cookies, Aufbewahrung, Abläufe und eine Vorlage für das Verarbeitungsverzeichnis

# 0.20.0

* ActiveCampaign-Berichte unter *Marketing > ActiveCampaign > Berichte* (verlinkt im Dashboard): im Zeitraum versendete Kampagnen (Empfänger, Öffnungs-, Klick- und Abmelderate, Bounces; Gesamtwerte pro Kampagne), Automationen (Status, eingetreten, ausgetreten, noch in der Automation), Ziele mit ihrer Automation und Conversions (in Tarifen ohne Conversions als nicht verfügbar angezeigt) sowie ein E-Commerce-Tab mit dem in ActiveCampaign erfassten Umsatz (7/30/90/365 Tage, nicht zugeordnet), dem per Kampagnencode zugeordneten Umsatz, Bestellungen, durchschnittlichem Bestellwert, Umsatz pro Tag, Umsatz pro Kampagne und den Top-Produkten zugeordneter Bestellungen
* Berichte lesen nur einen lokalen Schnappschuss: eine geplante Aufgabe (alle sechs Stunden) und die Schaltfläche „Daten aktualisieren“ reihen eine Aktualisierung in die Massen-Warteschlange ein, mit höchstens 25 ActiveCampaign-Anfragen pro Verbindung; ein Lauf wird während einer Rate-Limit-Pause oder bei mehr als 1 000 Nachrichten in der Massen-Warteschlange übersprungen
* Zuordnung per Kampagnencode: Bestellungen, deren Kampagnen- oder Affiliate-Code mit der neuen Einstellung `reportAttributionPrefix` (Standard `ac`) beginnt, gelten als zugeordnet; `ac-<Kampagnen-ID>` verknüpft eine Bestellung mit einer Kampagne
* Karte im Shopware-Dashboard mit dem in ActiveCampaign erfassten Umsatz der letzten 30 Tage und, wenn Bestellungen passen, dem zugeordneten Umsatz; sichtbar für Benutzer mit der ActiveCampaign-Rolle Betrachter und `order:read`
* Berichte nutzen die bestehenden `activecampaign`-Rollen: Betrachter lesen die Berichte, der E-Commerce-Tab und die Dashboard-Karte benötigen zusätzlich `order:read`, die Aktualisierung die Rolle Bearbeiter

# 0.19.0

* Administrationsmodul unter *Marketing > ActiveCampaign* (weiterhin über *Einstellungen > Erweiterungen* erreichbar): ein Dashboard pro Verbindung mit Status, Synchronisationszahlen und letzter Synchronisation pro Typ, wiederholten und aufgegebenen Fehlern, den letzten Fehlern, Rate-Limit-Pause und 429-Antworten der letzten 24 Stunden, Webhook- und Tracking-Einrichtung, offenen Hinweisen zur Neusynchronisation und dem letzten Lauf, der Länge der Live-, Massen- und Fehler-Warteschlange, Schnellaktionen (Fehlgeschlagene wiederholen, neu synchronisieren) und Aktualisierung alle 30 Sekunden; die bisherige Übersicht ist die Seite „Wartung“
* Seite der synchronisierten Datensätze: alle Synchronisationszeilen mit Filtern (Verbindung, Typ, Datensatz, Status, aufgegeben, Fehlercode, Zeitraum), Wiederholen und erneutes Senden ausgewählter Zeilen und eine Detailansicht mit Fehler, Versuchen, Referenzen und den Daten, wie sie jetzt erstellt würden (gesendete Daten werden nicht gespeichert)
* Neusynchronisation pro Verbindung, Typ und Verkaufskanal (optional alles erneut senden) mit Fortschritt; startet automatisch, wenn eine Verbindung oder ein Modul aktiviert, ein Verkaufskanal zugewiesen wird oder die Zugangsdaten wieder funktionieren; Änderungen an Zuordnungen, Tag-Regeln und Katalog fragen weiterhin zuerst
* Ereignisprotokoll: Warnungen, Fehler und protokollierte Aktionen des Log-Kanals `activecampaign` (ohne Nutzdaten, maskiert) mit Filtern und Suche, gelöscht nach `logRetentionDays` (Standard 30)
* Eine Verbindung, deren API-Schlüssel ActiveCampaign bei der Synchronisation ablehnt (401/403), wird bis zum nächsten erfolgreichen Test als „Ungültiger API-Schlüssel“ markiert
* Verbindungsseite in Tabs aufgeteilt (Allgemein, Kontakte und Listen, E-Commerce und CRM, Tracking und Webhooks, Formulare und Ereignisse, Synchronisation) und ein Editor für Listenzuordnungen
* Tab „ActiveCampaign“ im Kundendetail (Kontakt, Tags, Listen, Automatisierungen, Lead-Score, letzte Aktivitäten, Link zu ActiveCampaign, „Jetzt synchronisieren“) und im Bestelldetail (Status von E-Commerce-Bestellung und Deal, Links, „Jetzt synchronisieren“); eine Spalte mit dem Synchronisationsstatus in den Kunden- und Bestelllisten
* Berechtigungen: ein Schlüssel `activecampaign` unter Marketing mit den Rollen Betrachter, Bearbeiter, Ersteller und Löscher; bestehende Rollen werden von den bisherigen Einstellungsschlüsseln übernommen

# 0.18.0

* CRM (Modul `crm`, standardmäßig aus, erfordert einen Tarif mit Deals): B2B-Bestellungen (Firma gesetzt; Option alle Bestellungen, optionaler Mindestnettobetrag in der Standardwährung) werden zu Deals in einer gewählten Pipeline mit Wert, Währung, Inhaber, Kontakt und Account; geordnete Phasenregeln ordnen Bestell-, Zahlungs- und Versandstatus Phasen sowie gewonnen/verloren zu, und ein Deal wird nur verschoben, wenn sich die ermittelte Phase ändert, sodass manuelle Verschiebungen in ActiveCampaign bleiben; die Firma eines B2B-Kunden wird zu einem Account pro Firma (USt-IdNr. oder Name, einmal angelegt), jeder Kunde wird als Kontakt verknüpft; der Bestellkommentar wird zu einer Deal-Notiz; Bestellungen ab einem Nettobetrag erhalten eine Folgeaufgabe für einen gewählten Benutzer; benutzerdefinierte Felder von Accounts und Deals über Feldzuordnungen (für Deals mit Bestellwerten); eine CRM-Karte auf der Verbindungsseite mit „Pipeline 'Shopware Orders' anlegen“; Flow-Builder-Aktionen Deal anlegen, Deal-Notiz hinzufügen und Deal-Aufgabe anlegen; der Deal-Webhook löst ein Event mit der Bestellung aus; Deals werden vom Plugin nie gelöscht

# 0.17.0

* Rule-Builder-Bedingungen auf ActiveCampaign-Daten (Modul `ruleBuilder`): „ActiveCampaign-Tag“ (ist einer von / ist keiner von Tag-Namen, hat keine Tags), „ActiveCampaign-Liste“ (aktiv oder abgemeldet auf Listen einer Verbindung), „ActiveCampaign-Bounce“ (beliebig, hart oder weich) und „ActiveCampaign-Score“ (ein gewählter Score einer Verbindung im Vergleich mit einer Zahl), für Kunden und Gäste in Promotions, Preisen, Versand, Zahlung und Flows; die Bedingungen lesen nur Daten, die Webhooks, ein stündlicher Abgleich der verwendeten Tags und Listen und eine Aktualisierung nach jedem Login speichern, rufen ActiveCampaign bei der Auswertung nie auf und laden die Daten mit einer Abfrage nur, wenn eine Regel sie verwendet; ein Tag-Webhook ändert das Ergebnis bei der nächsten Warenkorbanfrage ohne neuen Login; Regeln mit ActiveCampaign-Bedingungen sind für Tag-Regeln nicht verwendbar

# 0.16.0

* Flow Builder: eine Aktionsgruppe „ActiveCampaign“ mit den Aktionen Tags hinzufügen, Tags entfernen, in Liste eintragen, aus Liste austragen, zu Automatisierung hinzufügen, aus Automatisierung entfernen, Event senden und Kontaktfeld setzen, nutzbar bei jedem Auslöser mit Kunde oder Bestellung (auch Gäste); ein Dialog pro Aktion mit den Listen, Automatisierungen und Feldern der gewählten Verbindung (zwischengespeichert, mit Aktualisieren-Button und markierten inaktiven Automatisierungen) und Prüfung im Dialog und bei jedem Speichern; Aktionen stellen nur eine Nachricht in die Warteschlange und halten die übrigen Aktionen eines Flows nie an, der Worker führt den Aufruf nach kurzer Verzögerung (damit zuerst die Kontaktsynchronisation läuft) mit Wiederholungen aus; Listenanmeldungen und gesendete Events erfordern die Newsletter-Einwilligung des Kunden, außer der Händler erklärt in der Aktion eine andere Rechtsgrundlage; von Flows gesetzte Tags und Listen werden nicht von Tag-Regeln oder Listenzuordnungen verwaltet
* Flow-Builder-Auslöser aus ActiveCampaign-Webhooks: Kontakt abgemeldet, Kontakt angemeldet, Tag hinzugefügt, Tag entfernt und Deal geändert (mit dem CRM-Modul), jeweils mit dem Kunden, den Listen-, Tag- oder Deal-Werten, E-Mails an den Kunden und dem ActiveCampaign-Kontakt für die Aktionen des Plugins

# 0.15.0

* CMS-Formulare: eine Block-Kategorie „ActiveCampaign" in den Erlebniswelten mit den Elementen „ActiveCampaign-Formular" (nativ: Felder aus den Standard-Kontaktfeldern und den benutzerdefinierten ActiveCampaign-Feldern mit ihren Optionen, eine Liste, bei Bedarf angelegte Tags, eine Automatisierung, eine Einwilligungs-Checkbox, übersetzbare Titel-, Button- und Erfolgstexte, Anzeige für alle, Gäste oder nicht angemeldete Besucher), „ActiveCampaign-Newsletter-Anmeldung" (E-Mail, optionaler Vorname und eine Liste) und „ActiveCampaign-Formular (Einbettung)" (ein in ActiveCampaign gestaltetes Formular, das erst geladen wird, wenn der Besucher das neue Cookie „ActiveCampaign-Formulare" erlaubt, vorher mit Platzhalter), dazu fertige Blöcke, auch mit Text, Bild und Formular; native Formulare funktionieren ohne das Skript von ActiveCampaign und in Headless-Shops über die Store-API-Route `POST /store-api/mvx-active-campaign/form/{slotId}`, lesen Listen, Tags und Automatisierung nur serverseitig aus dem Element, prüfen jedes Feld (Fehler am Feld), nutzen das Captcha von Shopware, ein Honeypot-Feld und Ratenlimits, speichern die Einsendung und senden sie über die Warteschlange; mit Double-Opt-in (Verbindungsmodus „Shopware") versenden eine neue, bearbeitbare E-Mail-Vorlage und ein Flow einen Bestätigungslink, und vor der Bestätigung erreicht nichts ActiveCampaign; angemeldete Kunden erhalten Name und E-Mail vorausgefüllt, ohne Kundendaten in gecachten Seiten; Einsendungen behalten den Einwilligungsnachweis und leeren die personenbezogenen Werte nach einer einstellbaren Zahl von Tagen (Standard 30)
* Shopware-Kontaktformular: ein neuer Verbindungsschalter (standardmäßig aus) sendet Kontaktanfragen als Kontakt mit einem Tag an ActiveCampaign, ohne Listenanmeldung

# 0.14.0

* Webhooks (Zwei-Wege-Synchronisation): jede Verbindung registriert einen ActiveCampaign-Webhook (Quellen Kontakt, ActiveCampaign-Benutzer und Automatisierungen, nie API, damit die eigenen Schreibvorgänge des Plugins nicht zurückkommen), dessen URL ein zufälliges Token pro Verbindung enthält und dessen Zustellungen signiert sind; der öffentliche Endpunkt antwortet in Millisekunden (202) und speichert jede Zustellung einmal in einem Posteingang (eine wiederholte Zustellung wird ignoriert), die Warteschlange wendet sie dann an: Abmeldungen von Einwilligungslisten melden die Newsletter-Empfänger ab, Anmeldungen durch den Kontakt selbst (einstellbar) melden sie wieder an, eine Abmeldung von einer Liste ohne Einwilligungspflicht hält die Liste inaktiv, bis die Einwilligung erneut erteilt wird, Kontakt-Zuordnungen mit den neuen Richtungen „ein“ und „beide“ schreiben Vorname, Nachname, Titel, Geburtstag und Kunden-Zusatzfelder zurück, Tags und Bounces werden pro Kontakt gespeichert (Kunden-Erweiterung für den Rule Builder), und nichts wird an ActiveCampaign zurückgesendet; falsche Tokens erhalten 403 und werden protokolliert; der Webhook wird mit der Verbindung, ihren Modulen und der Basis-URL angelegt, aktualisiert und entfernt, beim Löschen der Verbindung oder bei der Deinstallation des Plugins gelöscht (auch mit „Benutzerdaten behalten“) und kann mit den Befehlen `mvx-active-campaign:webhooks:refresh` und `mvx-active-campaign:cleanup-remote` aktualisiert oder entfernt werden; die Verbindungsseite hat eine Webhook-Karte mit Status, Ereignissen der letzten 24 Stunden, Token-Erneuerung und den Einwilligungsoptionen

# 0.13.0

* Site- und Event-Tracking: eine Cookie-Gruppe „ActiveCampaign" (nur dort angezeigt, wo Tracking aktiv ist) steuert alles; ohne Zustimmung wird kein ActiveCampaign-Skript geladen und kein Ereignis gesendet, eine Zustimmung im Cookie-Manager von Shopware oder über ein CMP-Bridge-Ereignis startet das Tracking ohne Neuladen; das Site-Tracking-Skript von ActiveCampaign erkennt angemeldete Kunden; Produkt- und Kategorieaufrufe, Suchen, Warenkorb, Merkzettel, Bewertungen, Checkout-Beginn, Anmeldung und Bestellung werden serverseitig an das Event-Tracking gesendet (nur für Kunden und Gäste mit E-Mail-Adresse, pro Ereignis schaltbar, keine personenbezogenen Daten in den Ereignisdaten), eigene Ereignisse aus einer Positivliste pro Verbindung können aus der Storefront getrackt werden, und die Konto-Einrichtung schaltet Site- und Event-Tracking ein, gibt die Domains aller Verkaufskanäle frei (entfernt nie welche) und registriert die Ereignisnamen; Konversionen erfordern einen manuellen Auslöser in ActiveCampaign (siehe README)

# 0.12.0

* Produktkatalog: aktive, sichtbare Produkte der verbundenen Verkaufskanäle (Varianten als eigene Produkte) werden in den E-Commerce-Produktkatalog von ActiveCampaign übertragen, mit Name, Beschreibung, Artikelnummer, EAN, Hersteller, Kategorien, Tags, Bildern, SEO-URL, Preis und Währung eines einstellbaren Katalog-Verkaufskanals, Angebotskennzeichen und Lagerstatus; Preis-, Bestands- und Sichtbarkeitsänderungen aktualisieren nur die geänderten Produkte, deaktivierte, nicht mehr sichtbare, durch den Kategoriefilter ausgeschlossene oder gelöschte Produkte werden ausgeblendet, Produkte werden in Paketen von 50 pro Anfrage gesendet (ein fehlerhaftes Produkt wird isoliert, Ratenlimits werden erneut eingeplant), und die Verbindungsseite hat eine Katalog-Karte mit Verkaufskanal, Kategoriefilter, „Nur verfügbare Produkte", Synchronisationszahlen und einer Schaltfläche zur Neusynchronisation

# 0.11.0

* E-Commerce (DeepData): Kunden und Bestellungen werden pro Verbindung an die E-Commerce-API von ActiveCampaign gesendet, mit Beträgen in der Währung der Bestellung (Steuer, Versand, Rabatte mit ihren Aktionen), Produkten mit Artikelnummer, Kategorie, Bild, URL, Preis und Menge, Versandart, Bestellnummer und Bestelllink; Zahlungen, Versand, Stornierungen und Erstattungen aktualisieren die Bestellung (stornierte und erstattete Bestellungen behalten ihre Produkte mit Beträgen 0 oder werden gelöscht), historische Bestellungen werden aus der Administration innerhalb eines einstellbaren Zeitraums importiert, ohne Automationen zu starten, und gelöschte Bestellungen und Kunden werden in ActiveCampaign gelöscht
* Abgebrochene Warenkörbe: Warenkörbe von Kunden mit E-Mail-Adresse werden ohne Aufruf von ActiveCampaign erfasst, nach einer einstellbaren Wartezeit als abgebrochene Warenkörbe gesendet (standardmäßig nur mit Marketing-Einwilligung), bei der Bestellung in die Bestellung umgewandelt (ein späterer Warenkorb erhält eine eigene Checkout-ID) und mit einem signierten Wiederherstellungslink versehen, der die Produkte in Sprache und Währung des Warenkorbs wiederherstellt, ohne jemanden anzumelden

# 0.10.0

* Tags und Tag-Regeln: Regeln des Rule Builders fügen pro Verbindung ActiveCampaign-Tags hinzu oder entfernen sie, geprüft pro Kunde ohne Warenkorb (Warenkorb-Bedingungen werden markiert), mit einstellbarem Präfix (Standard `shopware:`, darf leer sein), Ereignis-Tags für Registrierung, erste Bestellung und Newsletter-Anmeldung, Standard-Tags, unbekannte Regelergebnisse, die die Tags unverändert lassen, von Hand in ActiveCampaign gesetzte Tags, die nie entfernt werden, Anlegen von Tags ohne Duplikate, eine Tag-Seite mit den ActiveCampaign-Tags, die Tag-Regeln in den Zuweisungen der Regel, ein Hinweis zur Neuprüfung nach Änderungen und eine tägliche Neuprüfung zeitabhängiger Regeln

# 0.9.0

* Benutzerdefinierte Felder und Feldzuordnung: Shopware-Werte (Kunde, Standardadressen, Kundengruppe, Verkaufskanal, Sprache, Storefront- und Warenkorb-URL, Zusatzfelder von Kunden und Adressen, Bestellstatistiken) werden pro Verbindung ActiveCampaign-Kontaktfeldern zugeordnet, mit Umwandlungen (Datumsformat, Klein- und Großschreibung, Leerzeichen entfernen, Kürzen, Wertzuordnung, Ja/Nein-Text, Ersatzwert, Liste verbinden) und dem Format des Feldtyps; ActiveCampaign-Felder mit Optionen und Listenzuordnungen werden ohne Duplikate aus der Administration angelegt, fehlende Auswahloptionen ergänzt, eine Vorschau zeigt genau den gesendeten Payload, neue Verbindungen erhalten Standardzuordnungen, und eine geänderte Zuordnung bietet an, die Kontakte erneut zu synchronisieren

# 0.8.0

* Kontakte und Listen: Kunden und Newsletter-Empfänger werden als ActiveCampaign-Kontakte synchronisiert (ein Kontakt pro E-Mail-Adresse), mit Listenstatus aus den Listenzuordnungen pro Verkaufskanal, Sprache und Kundengruppe, Newsletter-Einwilligung aus dem Double-Opt-in von Shopware (keine Liste vor der Bestätigung, abgemeldet beim Opt-out), Listenzuordnungen, die Kunden ohne Einwilligung nur bei ausdrücklicher Freigabe eintragen, E-Mail-Änderungen, die den Kontakt aktualisieren oder ihn mit dem Inhaber der neuen Adresse zusammenführen, optionalen Gastkontakten ohne Listen, einer Notiz mit dem Link zum Kunden, dem Löschen des Kontakts mit seinem letzten Shopware-Datensatz, historischem Import über den Bulk-Import und einer Karte für den Kontaktimport mit fehlgeschlagenen Zeilen und erneutem Senden in der Administration

# 0.7.0

* Geschäftsereignisse: Kundenregistrierung, Entscheidungen über Kundengruppen, Newsletter-Anmeldung, -Bestätigung und -Abmeldung, aufgegebene Bestellungen sowie Änderungen des Bestell-, Zahlungs- und Lieferstatus reihen die betroffenen Datensätze sofort und ohne doppelte Nachrichten in die Live-Spur ein, jedes Ereignis lässt sich pro Verbindung ausschalten, und die ActiveCampaign-IDs gelöschter Datensätze werden vor dem Löschen erfasst

# 0.6.0

* Entity-Indexer für Kontakte, Bestellungen und Produkte: geänderte Datensätze werden mit einer Nachricht pro tatsächlicher Änderung eingereiht, unveränderte Speichervorgänge, Entwürfe und deaktivierte Kanäle erzeugen keine, Importe und die Sync-API werden gebündelt über die Bulk-Spur indexiert, vollständige historische Synchronisierung mit `dal:refresh:index` und aus der Administration, Bestellstatistiken der Kunden für Payloads
* Datumswerte des Sync-Status werden unabhängig von der Zeitzone von PHP und Datenbank in UTC gespeichert

# 0.5.0

* Warteschlange und Sync-Engine: eigene Messenger-Transporte für Live- und Massen-Synchronisation, entprellte und zusammengefasste Änderungen, Payload-Builder und Writer pro Datensatztyp mit einem Event zum Ändern der Payloads, Wiederholungen mit Backoff per geplanter Aufgabe, Bulk-Import-Spur, Aufgaben zum Aktualisieren der Metadaten und zum Aufräumen sowie Entfernen wartender Nachrichten bei der Deinstallation

# 0.4.0

* Datenmodell der Synchronisation: Sync-Status pro Datensatz, Verbindung und ActiveCampaign-Objekt mit Änderungserkennung per Payload-Hash, Feld-, Listen- und Tag-Zuordnungen pro Verbindung sowie der Sync-Status von Kunden, Newsletter-Empfängern, Bestellungen und Produkten in der Admin-API

# 0.3.0

* ActiveCampaign-Verbindungen pro Verkaufskanal: mehrere Konten, verschlüsselte API-Schlüssel, Verbindungstest beim Speichern, DeepData-Verbindung, Modul-Schalter und Entfernen der ActiveCampaign-Daten beim Löschen

# 0.2.0

* ActiveCampaign-API-Client: v3 REST und Ecom GraphQL, gemeinsamer Rate Limiter, Wiederholungen, typisierte Fehler, maskiertes Logging und Verbindungstest

# 0.1.0

* Erstes Plugin-Grundgerüst: Lebenszyklus mit vollständiger Bereinigung bei der Deinstallation, Modul-Schalter, Statusseite und CI
