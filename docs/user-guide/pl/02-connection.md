# Połączenie z ActiveCampaign

> **Ścieżka w panelu**: *Marketing > ActiveCampaign > Połączenia > Dodaj połączenie*
> **Plan ActiveCampaign**: każdy plan

![connection](../img/01-connection.png)

## Tworzenie połączenia

1. W ActiveCampaign otwórz *Settings > Developer* i skopiuj **API URL** (na przykład
   `https://youraccount.api-us1.com`) oraz **API key**. Adres aplikacji
   `youraccount.activehosted.com` nie jest adresem URL API.
2. W Shopware wybierz *Dodaj połączenie*, wpisz nazwę, adres URL API i klucz API, a następnie wybierz
   **Testuj połączenie**. Test sprawdza klucz i odczytuje funkcje konta (e-commerce, deale, obiekty
   niestandardowe).
3. Przypisz **kanały sprzedaży**, które mają korzystać z tego konta, i zapisz.

Kanał sprzedaży należy do co najwyżej jednego połączenia. Kanał sprzedaży bez połączenia niczego nie
wysyła; nie ma konta zapasowego. Kilka połączeń może korzystać z różnych kont (na przykład po jednym
na kraj) albo z tego samego konta (wtedy dzielą jego limit zapytań; strona ostrzega o tym).

Klucz API jest przechowywany w postaci zaszyfrowanej i nigdy więcej nie jest wyświetlany: widoczne są
tylko jego cztery ostatnie znaki. Pozostaw pole klucza puste, aby zachować zapisany klucz. Zapisanie
nowego klucza lub nowego adresu URL API najpierw uruchamia test; nieprawidłowy klucz blokuje zapis.

## Zakładki połączenia

| Zakładka | Co konfigurujesz |
|---|---|
| Ogólne | Nazwa, aktywność, kanały sprzedaży, przełączniki modułów tego połączenia, domyślna lista i tagi |
| Kontakty i listy | [Mapowania list, zgody, tryb usuwania, mapowanie pól, tagi, raport importu](03-contacts-lists.md) |
| E-commerce i CRM | [DeepData, porzucone koszyki, katalog produktów](05-ecommerce-catalog.md), [CRM](10-crm-custom-objects.md) |
| Obiekty niestandardowe | [Listy życzeń i opinie](10-crm-custom-objects.md#obiekty-niestandardowe) |
| Śledzenie i webhooki | [Śledzenie witryny i zdarzeń](06-tracking.md), [webhooki](07-webhooks.md) |
| Formularze i zdarzenia | [Formularze CMS i formularz kontaktowy](08-cms-forms.md), przełączniki wszystkich zdarzeń biznesowych |
| Synchronizacja | Ponowna synchronizacja według typu i kanału sprzedaży, postęp ostatnich uruchomień |

## Włączanie modułów

Moduł działa dla kanału sprzedaży tylko wtedy, gdy jest

1. włączony w konfiguracji wtyczki (globalnie lub dla kanału sprzedaży),
2. włączony w zakładce *Ogólne* połączenia oraz
3. dostępny w Twoim planie ActiveCampaign (sprawdza to test połączenia).

Włączenie połączenia lub modułu albo przypisanie kanału sprzedaży automatycznie uruchamia
synchronizację tego zakresu. Rekordy, które są już aktualne, niczego nie wysyłają.

## Zdarzenia

Każde zdarzenie biznesowe (rejestracja klienta, potwierdzenie newslettera, złożenie zamówienia, zmiana
statusu płatności lub dostawy, ...) można wyłączyć dla danego połączenia w zakładce *Formularze i
zdarzenia*. Wyłączenie zdarzenia zatrzymuje tylko natychmiastową reakcję na nie; same rekordy nadal
się synchronizują, dopóki ich moduł jest włączony.

## Usuwanie połączenia

Usunięcie połączenia w panelu administracyjnym najpierw usuwa w ActiveCampaign połączenie DeepData (z
jego klientami i zamówieniami e-commerce) oraz webhooki tego połączenia. Kontakty, listy, tagi, deale
i rekordy obiektów niestandardowych pozostają w ActiveCampaign. Jeśli ActiveCampaign jest
nieosiągalny, połączenie zostaje zachowane, chyba że wybierzesz *Usuń tylko w sklepie*.

Dalej: [Kontakty, listy i zgody](03-contacts-lists.md)
