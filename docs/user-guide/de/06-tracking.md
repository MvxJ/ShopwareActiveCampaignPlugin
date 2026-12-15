# Site- und Event-Tracking

> **Pfad in der Administration**: Verbindung > *Tracking und Webhooks*; Ereignisse unter *Formulare und Ereignisse*
> **ActiveCampaign-Tarif**: Site-Tracking in jedem Tarif; Event-Tracking erfordert einen Tarif mit Event-Tracking
> **Module**: *Site-Tracking*, *Event-Tracking* (standardmäßig aus)

## Einrichtung

1. Schalten Sie die Module in der Plugin-Konfiguration (*Tracking*) und in der Verbindung ein.
2. Geben Sie die **Site-Tracking-Konto-ID** (ActiveCampaign: *Settings > Tracking*) und den
   **Event-Tracking-Schlüssel** (*Settings > Tracking > Event tracking*) ein.
3. Wählen Sie **Tracking-Einrichtung ausführen**. Das Plugin schaltet Site- und Event-Tracking in
   ActiveCampaign ein, fügt die Domains Ihrer Verkaufskanäle der Tracking-Whitelist hinzu und
   registriert die Ereignisnamen. Es entfernt nie Domains oder Ereignisnamen. Erlauben Ihr Tarif oder
   Ihre Berechtigungen dies nicht, zeigt die Karte den Grund an; fügen Sie die Domains dann manuell in
   ActiveCampaign hinzu.

## Cookie-Einwilligung

Die Cookie-Gruppe **ActiveCampaign** erscheint im Cookie-Manager von Shopware für Verkaufskanäle, in
denen das Tracking läuft. **Bevor der Besucher sie akzeptiert, wird kein ActiveCampaign-Skript geladen
und kein Ereignis gesendet**, auch nicht vom Server. Das Akzeptieren startet das Tracking ohne
Neuladen der Seite; der Widerruf stoppt es und löscht die ActiveCampaign-Cookies.

Wenn Sie ein anderes Consent-Tool (CMP) wie Cookiebot oder Usercentrics verwenden, übergeben Sie die
Entscheidung mit einer Zeile JavaScript an das Plugin, siehe
[Entwicklerreferenz (Englisch)](../../developer/reference.md#site-and-event-tracking).

## Was erfasst wird

- **Site-Tracking**: Das Skript von ActiveCampaign erfasst Seitenbesuche; angemeldete Kunden werden
  anhand ihrer E-Mail-Adresse identifiziert (Option *Angemeldete Besucher im Site-Tracking
  identifizieren*).
- **Serverseitige Ereignisse** (werden nicht von Werbeblockern blockiert): Produkt angesehen,
  Kategorie angesehen, Suche, in den Warenkorb gelegt, auf den Merkzettel gesetzt, Bewertung
  abgegeben, Checkout begonnen, Kunde angemeldet und Bestellung aufgegeben. Jedes kann unter
  *Formulare und Ereignisse* ausgeschaltet werden. Erfasst werden nur Kunden und Gäste mit
  E-Mail-Adresse; Ereignisdaten enthalten nie personenbezogene Daten.
- **Eigene Ereignisse**: Erlauben Sie bis zu 20 Namen in der Karte *Site- und Event-Tracking* und
  erfassen Sie sie im Storefront, zum Beispiel mit `data-mvx-active-campaign-event="size_guide_opened"`
  an einem Button.

## Conversions: ein manueller Schritt

ActiveCampaign bietet keine API zum Anlegen einer Conversion; richten Sie sie daher einmal pro Konto
ein:

1. ActiveCampaign: *Settings > Conversions > Add a conversion*, zum Beispiel „Shopware purchase“.
2. Auslöser: *Event is tracked* > `order_placed`.
3. Speichern. Bestellungen von Kunden, die das Tracking-Cookie akzeptiert haben, erfassen nun die
   Conversion.

Umsatz und Bestellungen stammen immer aus [DeepData](05-ecommerce-catalog.md); erfasste Ereignisse
fügen der Zeitleiste des Kontakts nur Einträge hinzu.

Weiter: [Zwei-Wege-Synchronisation (Webhooks)](07-webhooks.md)
