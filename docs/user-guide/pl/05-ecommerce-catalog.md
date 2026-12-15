# E-commerce (DeepData) i katalog produktów

> **Ścieżka w panelu**: połączenie > *E-commerce i CRM*
> **Plan ActiveCampaign**: plan z e-commerce (DeepData)
> **Moduły**: *DeepData*, *Porzucone koszyki*, *Katalog produktów* (domyślnie wyłączone)

## DeepData: klienci i zamówienia

Zapisanie połączenia z włączonym DeepData tworzy połączenie e-commerce w ActiveCampaign (nazwa i link:
domena pierwszego kanału sprzedaży). Następnie

- każdy klient (także klient-gość, który złożył zamówienie) staje się klientem e-commerce; *accepts
  marketing* oznacza zgodę na newsletter;
- każde zamówienie jest wysyłane z kwotami, produktami (nazwa, SKU, cena, ilość, kategoria, zdjęcie,
  adres URL), metodą dostawy, numerem zamówienia i bezpiecznym dla gości linkiem do zamówienia, a
  następnie aktualizowane przy zmianach płatności i dostawy;
- anulowane zamówienie lub zwrócona płatność są wysyłane z kwotą 0 (domyślnie) albo usuwane (opcja).

Strona połączenia ostrzega, gdy plan nie obejmuje DeepData lub gdy brakuje połączenia e-commerce
(przypisz kanał sprzedaży z domeną i zapisz ponownie).

## Zamówienia historyczne

*Importuj zamówienia historyczne* wysyła wszystkie zamówienia połączonych kanałów sprzedaży w kolejce
importów zbiorczych. Zamówienia złożone przed uruchomieniem bieżącej synchronizacji są oznaczane jako
historyczne, dlatego **nie uruchamiają automatyzacji** i nie pojawiają się na pulpicie jako nowy
przychód. Zamówienia starsze niż okno importu (domyślnie 24 miesiące, 0 = wszystkie) są pomijane.

## Porzucone koszyki

Gdy moduł *Porzucone koszyki* jest włączony, koszyk klienta z adresem e-mail jest wysyłany, gdy nie
zmienił się przez czas opóźnienia (domyślnie 60 minut, 15–1440) i dopóki jest młodszy niż maksymalny
wiek (domyślnie 7 dni). Uruchamia on wyzwalacz automatyzacji ActiveCampaign *Abandons cart*.

- Domyślnie wysyłane są tylko koszyki klientów ze zgodą marketingową. Za wybór opcji *Wszystkich
  klientów z adresem e-mail* odpowiadasz prawnie.
- **Link przywracający** w e-mailu przywraca produkty do koszyka odwiedzającego (podpisany, domyślnie
  ważny 30 dni). Nigdy nikogo nie loguje.
- Zamówienie złożone z koszyka oznacza go w ActiveCampaign jako skonwertowany.

## Katalog produktów

Gdy moduł *Katalog produktów* jest włączony, produkty są wysyłane do katalogu e-commerce
ActiveCampaign, który zasila bloki produktowe i rekomendacje w e-mailach: nazwa, opis, SKU, EAN,
producent, kategorie, tagi, zdjęcia, adres URL, cena, oznaczenie promocji i stan magazynowy. Wysyłane
są produkty proste i warianty; produkty nadrzędne z wariantami nie są wysyłane.

- **Kanał sprzedaży katalogu**: język, waluta, cena i adres URL pochodzą z jednego kanału sprzedaży.
- **Filtry**: kategorie i *Tylko dostępne produkty*.
- Produkty dezaktywowane, ukryte lub usunięte są ukrywane w ActiveCampaign.
- Po zmianie opcji katalogu wybierz **Synchronizuj katalog**.

Pełny katalog 50 000 produktów wymaga około 1000 zapytań (4 na sekundę na konto).

Dalej: [Śledzenie witryny i zdarzeń](06-tracking.md)
