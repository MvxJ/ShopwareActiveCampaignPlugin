# Śledzenie witryny i zdarzeń

> **Ścieżka w panelu**: połączenie > *Śledzenie i webhooki*; zdarzenia w *Formularze i zdarzenia*
> **Plan ActiveCampaign**: śledzenie witryny w każdym planie; śledzenie zdarzeń wymaga planu ze śledzeniem zdarzeń
> **Moduły**: *Śledzenie witryny*, *Śledzenie zdarzeń* (domyślnie wyłączone)

## Konfiguracja

1. Włącz moduły w konfiguracji wtyczki (*Śledzenie*) i w połączeniu.
2. Wpisz **identyfikator konta śledzenia** (w ActiveCampaign: *Settings > Tracking*) i **klucz
   zdarzeń** (*Settings > Tracking > Event tracking*).
3. Wybierz **Uruchom konfigurację śledzenia**. Wtyczka włącza w ActiveCampaign śledzenie witryny i
   zdarzeń, dodaje domeny Twoich kanałów sprzedaży do białej listy śledzenia i rejestruje nazwy
   zdarzeń. Nigdy nie usuwa domen ani nazw zdarzeń. Jeśli Twój plan lub uprawnienia na to nie
   pozwalają, karta pokazuje przyczynę; wtedy dodaj domeny w ActiveCampaign ręcznie.

## Zgoda na cookie

Grupa cookie **ActiveCampaign** pojawia się w menedżerze cookie Shopware w kanałach sprzedaży, w
których działa śledzenie. **Dopóki odwiedzający jej nie zaakceptuje, żaden skrypt ActiveCampaign nie
jest ładowany i żadne zdarzenie nie jest wysyłane**, także z serwera. Akceptacja uruchamia śledzenie
bez przeładowania strony; cofnięcie zgody je zatrzymuje i usuwa cookie ActiveCampaign.

Jeśli używasz innego narzędzia do zarządzania zgodami (CMP), takiego jak Cookiebot lub Usercentrics,
przekaż decyzję do wtyczki jedną linią JavaScriptu, patrz
[dokumentacja dla programistów](../../developer/reference.md#site-and-event-tracking) (po angielsku).

## Co jest śledzone

- **Śledzenie witryny**: skrypt ActiveCampaign rejestruje odwiedziny stron; zalogowani klienci są
  identyfikowani po adresie e-mail (opcja *Identyfikuj zalogowanych odwiedzających*).
- **Zdarzenia po stronie serwera** (nieblokowane przez blokery reklam): wyświetlenie produktu,
  wyświetlenie kategorii, wyszukiwanie, dodanie do koszyka, dodanie do listy życzeń, dodanie opinii,
  rozpoczęcie składania zamówienia, zalogowanie klienta i złożenie zamówienia. Każde z nich można
  wyłączyć w *Formularze i zdarzenia*. Śledzeni są tylko klienci i goście z adresem e-mail; dane
  zdarzeń nigdy nie zawierają danych osobowych.
- **Zdarzenia niestandardowe**: dopuść do 20 nazw na karcie *Śledzenie witryny i zdarzeń* i śledź je
  w sklepie, na przykład `data-mvx-active-campaign-event="size_guide_opened"` na przycisku.

## Konwersje: jeden krok ręczny

ActiveCampaign nie ma API do tworzenia konwersji, dlatego skonfiguruj ją raz dla każdego konta:

1. ActiveCampaign: *Settings > Conversions > Add a conversion*, na przykład „Zakup w Shopware”.
2. Wyzwalacz: *Event is tracked* > `order_placed`.
3. Zapisz. Zamówienia klientów, którzy zaakceptowali cookie śledzenia, rejestrują teraz konwersję.

Przychody i zamówienia zawsze pochodzą z [DeepData](05-ecommerce-catalog.md); śledzone zdarzenia
dodają jedynie wpisy na osi czasu kontaktu.

Dalej: [Synchronizacja dwukierunkowa (webhooki)](07-webhooks.md)
