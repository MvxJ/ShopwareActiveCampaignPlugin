# Raporty i pulpit

## Pulpit

> **Ścieżka w panelu**: *Marketing > ActiveCampaign*

![dashboard](../img/05-dashboard.png)

Dla każdego połączenia: status, liczba rekordów zsynchronizowanych, oczekujących, błędnych,
porzuconych i pominiętych według typu, ostatnie błędy, przerwa z powodu limitu zapytań, konfiguracja
webhooków i śledzenia, otwarte prośby o ponowną synchronizację i ostatnie jej uruchomienie oraz
wielkość kolejek wtyczki. Szybkie akcje: *Ponów błędne* i *Synchronizuj ponownie*. Strona odświeża
się co 30 sekund.

- **Rekordy synchronizacji**: każdy rekord z jego statusem, filtry, *Ponów* i *Wyślij ponownie* oraz
  szczegóły z błędem i danymi, które zostałyby wysłane teraz.
- **Dziennik zdarzeń**: ostrzeżenia, błędy i audytowane działania (domyślnie przechowywane 30 dni).
- **Konserwacja**: przełączniki modułów, wersja wtyczki, pełna synchronizacja.
- **Szczegóły klienta i zamówienia > ActiveCampaign**: kontakt z linkiem, tagi, listy, automatyzacje,
  scoring i ostatnie aktywności, status synchronizacji i **Synchronizuj teraz**. Listy klientów i
  zamówień mają kolumnę *ActiveCampaign* ze statusem synchronizacji.

## Raporty

> **Ścieżka w panelu**: *Marketing > ActiveCampaign > Raporty*
> **Plan ActiveCampaign**: każdy plan; cele, konwersje i przychody zależą od planu

![reports](../img/07-reports.png)

| Zakładka | Liczby |
|---|---|
| Kampanie | Odbiorcy, wskaźnik otwarć, wskaźnik kliknięć, wskaźnik wypisań, odbicia kampanii wysłanych w wybranym okresie |
| Automatyzacje | Status, liczba wejść, wyjść i kontaktów nadal w automatyzacji |
| Cele i konwersje | Osiągnięte cele i sumy konwersji |
| E-commerce | Przychód zarejestrowany w ActiveCampaign, przychód przypisany do kampanii, zamówienia, średnia wartość zamówienia, przychód dziennie i według kampanii, najlepsze produkty |

Otwarcie raportu nigdy nie odpytuje ActiveCampaign: liczby pochodzą z migawki odświeżanej co sześć
godzin oraz po wybraniu **Odśwież dane**.

**Przychód według kampanii**: dodaj `?campaignCode=ac-<campaign id>` do linków do sklepu w swoich
kampaniach ActiveCampaign. Zamówienia, których kod kampanii zaczyna się od prefiksu (konfiguracja
wtyczki *Raporty*, domyślnie `ac`), są przypisywane do tej kampanii.

Pulpit Shopware otrzymuje kartę z przychodem ActiveCampaign z ostatnich 30 dni.

Dalej: [Prywatność](12-privacy.md)
