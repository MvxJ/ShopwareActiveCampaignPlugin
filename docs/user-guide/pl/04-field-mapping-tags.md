# Mapowanie pól i tagi

> **Ścieżka w panelu**: połączenie > *Kontakty i listy* > *Mapowanie pól* / *Tagi*
> **Plan ActiveCampaign**: każdy plan
> **Moduł**: *Kontakty i listy*

![field mapping](../img/02-field-mapping.png)

## Mapowanie pól

Każde mapowanie zapisuje jedną wartość z Shopware w jednym niestandardowym polu kontaktu ActiveCampaign.

- **Źródła**: dane klienta (numer klienta, zwrot grzecznościowy, tytuł, firma, data urodzenia, grupa,
  tagi, NIP, ...), domyślny adres rozliczeniowy i adres dostawy, pola niestandardowe klientów i
  adresów, statystyki zamówień (liczba zamówień, wartość klienta w całym okresie, średnia wartość
  zamówienia, data ostatniego zamówienia, ulubiona kategoria), kontekst (kanał sprzedaży, język,
  waluta, adres URL sklepu i koszyka) oraz stałe.
- **Przekształcenia** (w tej kolejności): format daty, małe litery, wielkie litery, usunięcie spacji,
  skrócenie, mapa wartości, tak/nie, wartość zastępcza i łączenie. Następnie wartość jest zapisywana w
  formacie zgodnym z typem pola.
- **Utwórz pole ActiveCampaign**: proponuje tytuł, typ i opcje na podstawie wybranego źródła i tworzy
  pole. *Dodaj brakujące opcje* dodaje opcje pola wyboru Shopware, których brakuje w polu
  ActiveCampaign (opcje nigdy nie są usuwane).
- **Podgląd**: wybierz klienta, aby zobaczyć dokładnie, co zostałoby wysłane i czy w ogóle zostałoby
  wysłane.
- **Domyślne mapowania**: każde nowe połączenie otrzymuje mapowania kanału sprzedaży, języka, grupy
  klientów, numeru klienta, daty urodzenia, statystyk zamówień oraz adresu URL sklepu i koszyka (pola
  z tagiem `SW_*`).
- **Kierunek**: *Shopware → ActiveCampaign* (domyślnie), *ActiveCampaign → Shopware* lub *Oba*;
  kierunki przychodzące wymagają [webhooków](07-webhooks.md).

Puste wartości nie są wysyłane, więc nigdy nie usuwają danych w ActiveCampaign. Po zmianie strona
proponuje **Synchronizuj kontakty**; w przeciwnym razie każdy kontakt otrzyma nowe wartości przy swojej
następnej zmianie.

## Tagi

- **Reguły tagowania**: reguła Rule Buildera + *dodaj* lub *usuń* + nazwa tagu. Działają warunki
  dotyczące klienta (grupa, adres, kraj, tagi, liczba zamówień, dni od ostatniego zamówienia, wiek,
  ...), kanału sprzedaży, języka i daty; warunki dotyczące koszyka i zamówienia nigdy nie są spełnione
  i są oznaczone na stronie.
- **Tagi zdarzeń**: `registered`, `first-order` i `newsletter`; każdy można wyłączyć lub zmienić jego
  nazwę.
- **Domyślne tagi** połączenia są dodawane do każdego kontaktu.
- **Prefiks** (domyślnie `shopware:`) jest dodawany przed tagami reguł i zdarzeń.
- **Ręczne tagi są bezpieczne**: wtyczka usuwa tylko tagi, które sama dodała, nigdy tagi, które
  kontakt miał już wcześniej.

Po zmianie reguły strona proponuje **Sprawdź tagi**. Reguły z warunkami zależnymi od czasu (liczba
dni od, wiek, urodziny, zakres dat) są sprawdzane codziennie.

Dalej: [E-commerce (DeepData) i katalog produktów](05-ecommerce-catalog.md)
