# Powiadomienia o produktach: ponownie dostępny i spadek ceny

> **Ścieżka w panelu**: połączenie > zakładka *Powiadomienia* > *Powiadomienia o produktach*
> **Plan ActiveCampaign**: każdy plan; wymaga śledzenia zdarzeń (ID konta śledzenia i klucz zdarzeń w połączeniu)
> **Moduł**: *Powiadomienia o produktach* (domyślnie wyłączony)

Klienci klikają **Powiadom mnie** na stronie produktu. Gdy produkt wraca do magazynu lub tanieje,
wtyczka zapisuje produkt w polach kontaktu i wysyła do ActiveCampaign zdarzenie `back_in_stock` lub
`price_drop`. Twoja automatyzacja startuje na to zdarzenie i wysyła e-mail. Shopware sam nie wysyła
e-maila z powiadomieniem.

## Konfiguracja

1. Włącz moduł *Powiadomienia o produktach* w konfiguracji wtyczki i w połączeniu. Śledzenie zdarzeń
   połączenia musi być skonfigurowane (zob. [Śledzenie witryny i zdarzeń](06-tracking.md#konfiguracja)).
2. W ActiveCampaign utwórz listę dla tych kontaktów, np. „Powiadomienia o produktach”. To **lista
   powiadomień**, nie lista marketingowa.
3. W połączeniu otwórz zakładkę *Powiadomienia*, wybierz listę w polu *Lista powiadomień*, sprawdź
   pozostałe ustawienia (tabela poniżej) i zapisz. Kliknij raz **Utwórz pola** (albo zostaw to
   pierwszemu powiadomieniu).
4. Zbuduj automatyzacje (przepis poniżej).

| Ustawienie | Domyślnie | Znaczenie |
|---|---|---|
| Powiadomienia o dostępności, o spadku ceny | włączone | Jakie powiadomienia klienci mogą zamówić |
| Próg spadku ceny | 10 % | Spadek ceny liczy się od tego procentu poniżej ceny z chwili zapisu. Małe obniżki sumują się |
| Powiadamiaj listy życzeń o spadku ceny | wyłączone | Klienci z produktem na liście życzeń **i** zapisani do newslettera też dostają spadek ceny |
| Double opt-in | Tylko goście | Goście najpierw potwierdzają e-mailem; zalogowani klienci są znani |
| Zgoda marketingowa | Tylko powiadomienie | Opcjonalne lub wymagane pole newslettera w formularzu (zob. niżej) |
| Czas ustalenia | 10 minut | Tak długo produkt musi pozostać dostępny, zanim zostanie wysłane „ponownie dostępny” |
| Okres blokady | 24 godziny | Najwyżej jedno „ponownie dostępny” na produkt i kanał sprzedaży w tym czasie |
| Odstęp między powiadomieniami jednego kontaktu | 30 minut | Drugie powiadomienie tej samej osoby czeka, aby e-mail pierwszego pokazał właściwy produkt |
| Czas życia powiadomienia | 90 dni | Powiadomienia niewysłane w tym czasie wygasają |

## Gdzie klienci się zapisują

- **Strona produktu**: pod przyciskiem zakupu. „Ponownie dostępny” jest oferowane dla produktów, których
  nie można kupić (produkty wyprzedażowe bez stanu), „spadek ceny” dla każdego produktu, jeśli włączony.
  Zalogowani klienci tylko klikają przycisk; goście wpisują adres e-mail.
- **Element CMS** *Powiadomienie o produkcie (powiadom mnie)* (kategoria ActiveCampaign): w układach
  strony produktu produkt strony, w innych miejscach produkt wybrany w elemencie.
- **Headless**: Store API, zob. [dokumentację dla programistów](../../developer/store-api.md#product-alerts).

Klienci widzą i anulują swoje powiadomienia na koncie w sekcji *Powiadomienia o produktach*. Każdy
e-mail z powiadomieniem może zawierać link do rezygnacji z tego powiadomienia.

## Przepis na automatyzację

1. Wyzwalacz: **Wystąpiło zdarzenie** → `back_in_stock` (wtyczka rejestruje nazwy zdarzeń, gdy moduł
   jest włączony; w przeciwnym razie utwórz je w *Witryna > Śledzenie zdarzeń*).
2. Akcja: **Wyślij e-mail**. Użyj tagów personalizacji:

| Tag | Zawartość |
|---|---|
| `%SW_ALERT_PRODUCT_NAME%` | Nazwa produktu w języku klienta |
| `%SW_ALERT_URL%` | Link do produktu |
| `%SW_ALERT_IMAGE%` | Adres URL obrazka (użyj jako źródła obrazka) |
| `%SW_ALERT_PRICE%`, `%SW_ALERT_OLD_PRICE%`, `%SW_ALERT_CURRENCY%` | Nowa cena, poprzednia cena (spadek ceny), kod waluty |
| `%SW_ALERT_TYPE%` | `back_in_stock` lub `price_drop` |
| `%SW_ALERT_UNSUBSCRIBE_URL%` | Anuluje to powiadomienie |

3. Powtórz dla zdarzenia `price_drop`. Pozwól kontaktom wchodzić do automatyzacji wielokrotnie.

Kontakt dostaje tag `sw-alert-back-in-stock` lub `sw-alert-price-drop` po potwierdzeniu powiadomienia,
do segmentacji.

## Kiedy powiadomienia są wysyłane

- **Ponownie dostępny**: gdy produkt znów można kupić i nadal można po czasie ustalenia. Stan skaczący
  między 0 a 1 wysyła jedno powiadomienie. Każde powiadomienie jest wysyłane raz; potem klient w razie
  potrzeby zapisuje się ponownie.
- **Spadek ceny**: gdy cena (tak jak widzi ją anonimowy gość, domyślna grupa klientów) jest co najmniej
  o próg niższa od ceny z chwili zapisu albo niższa od ceny docelowej klienta (Store API). Listy życzeń:
  co najmniej o próg poniżej ostatnio zgłoszonej ceny.
- Liczą się zmiany w panelu, z importów i API oraz z zamówień. Ceny z zaawansowanych reguł cenowych nie
  są używane.

## Zgoda i prywatność

Powiadomienie to zgoda klienta na **to powiadomienie**, nie na marketing. Przy *Tylko powiadomienie*
nie ma pola wyboru i kontakt trafia tylko na listę powiadomień. Przy *Opcjonalne pole newslettera*
zaznaczone pole dodatkowo zapisuje do newslettera (z double opt-in newslettera Shopware); bez
zaznaczenia zostaje samo powiadomienie. Przy *Wymagane pole newslettera* formularza nie da się wysłać
bez zaznaczenia. Spadki cen z list życzeń trafiają tylko do klientów zapisanych do newslettera.

Usunięcie osoby usuwa jej powiadomienia; eksport je wymienia; anonimizacja kontaktu czyści pola
`SW_ALERT_*`. Wysłane, wygasłe i anulowane powiadomienia są usuwane po 30 dniach. Zob.
[Prywatność](12-privacy.md).

## Powiadomienia w panelu

*Pokaż powiadomienia* wyświetla powiadomienia z filtrami (typ, status, produkt, kanał sprzedaży),
najbardziej oczekiwane produkty i przycisk *Anuluj* dla otwartych powiadomień.

Powrót do [spisu treści](index.md)
