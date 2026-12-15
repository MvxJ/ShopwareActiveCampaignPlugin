# Kontakty, listy i zgody

> **Ścieżka w panelu**: połączenie > *Kontakty i listy*
> **Plan ActiveCampaign**: każdy plan
> **Moduł**: *Kontakty i listy* (domyślnie włączony)

![list mappings](../img/03-list-mappings.png)

![storefront newsletter topics](../img/04-storefront-newsletter-topics.png)

## Kto staje się kontaktem

- **Klienci** kanałów sprzedaży połączenia oraz **odbiorcy newslettera**. Kluczem jest adres e-mail:
  odbiorca newslettera z kontem klienta to ten sam kontakt.
- **Goście** tylko wtedy, gdy włączona jest opcja *Synchronizuj klientów-gości* (domyślnie
  wyłączona). Goście nigdy nie trafiają na listę, chyba że zapisali się do newslettera.
- Pola standardowe: e-mail, imię i nazwisko oraz numer telefonu z domyślnego adresu rozliczeniowego.
  Imię i nazwisko oraz telefon można wyłączyć (*Dane osobowe wysyłane do ActiveCampaign*). Kolejne
  wartości pochodzą z [mapowania pól](04-field-mapping-tags.md).
- Notatka z linkiem do klienta w panelu administracyjnym (opcja, domyślnie włączona).

## Model zgód

Zgodą jest subskrypcja newslettera w Shopware:

| Status newslettera w Shopware | Znaczenie | Listy wymagające zgody |
|---|---|---|
| Zapisany i potwierdzony (double opt-in) lub zapisany bezpośrednio | zgoda | zapisany (aktywny) |
| Wypisany | zgoda wycofana | wypisany |
| Wysłano e-mail double opt-in, niepotwierdzony | brak zgody | nie jest wysyłany |
| Brak subskrypcji | brak zgody | nie jest wysyłany |

Odbiorca newslettera bez zgody w ogóle nie jest wysyłany. E-mail potwierdzający double opt-in wysyła
Shopware (*Ustawienia > Newsletter*); wtyczka nigdy nie wysyła drugiego.

## Mapowania list

Mapowanie listy decyduje, na którą listę trafia kontakt: grupa odbiorców (*odbiorcy newslettera*,
*klienci* lub *dowolni*), kanał sprzedaży, język i grupa klientów (puste = dowolne) → lista
ActiveCampaign. Mapowania się sumują: kontakt trafia na każdą listę, której mapowanie pasuje. Gdy
żadne mapowanie newslettera nie pasuje, używana jest **lista domyślna** połączenia.

Każde mapowanie wymaga zgody na newsletter. Tylko mapowanie *klienci* można zapisać bez wymogu zgody
(na przykład dla transakcyjnej listy „klienci”); za ten wybór odpowiadasz prawnie.

## Tematy newslettera (preferencje klienta)

Klienci mogą wybrać, które listy („tematy”) chcą otrzymywać w ramach jednej zgody na newsletter:

1. Edytuj mapowanie listy i włącz **Klient może zarządzać**. Opcjonalnie włącz **Oferuj przy
   rejestracji**, ustaw **pozycję** oraz **etykietę i opis** dla każdego języka.
2. Konto klienta w sklepie otrzymuje stronę **Tematy newslettera** (pozycja w menu konta). Klient
   zapisuje się i wypisuje z poszczególnych list; *Wypisz mnie ze wszystkich* wycofuje zgodę na
   newsletter.
3. Rejestracja i składanie zamówienia wyświetlają pole wyboru zgody z wyborem list oferowanych przy
   rejestracji.

Wypisanie z jednej listy zawsze ma pierwszeństwo dla tej listy. Zapisanie się na listę wymagającą
zgody uruchamia double opt-in newslettera w Shopware, jeśli klient jeszcze nie wyraził zgody; lista
pokazuje wtedy *Czeka na potwierdzenie*. Zmiana, która jeszcze nie dotarła do ActiveCampaign,
wyświetla się jako *W trakcie aktualizacji*.

## Zmiany adresu e-mail i usuwanie

- Zmieniony adres e-mail aktualizuje istniejący kontakt. Jeśli inny kontakt ma już nowy adres, oba są
  scalane w ActiveCampaign.
- *Po usunięciu klienta lub odbiorcy*: **usuń** kontakt (domyślnie), **zanonimizuj** go lub
  **zachowaj**. Patrz [Prywatność](12-privacy.md).

## Import historyczny

Istniejący klienci i subskrybenci są wysyłani przy pełnej synchronizacji: połączenie >
*Synchronizacja* (lub *Marketing > ActiveCampaign > Konserwacja > Pełna synchronizacja*). Import
korzysta z importu zbiorczego ActiveCampaign (250 kontaktów na zapytanie) w kolejce importów
zbiorczych i nie uruchamia automatyzacji. Karta *Import kontaktów* pokazuje wynik i pozwala ponowić
import kontaktów, który się nie powiódł.

Dalej: [Mapowanie pól i tagi](04-field-mapping-tags.md)
