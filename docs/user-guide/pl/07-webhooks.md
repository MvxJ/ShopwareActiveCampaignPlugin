# Synchronizacja dwukierunkowa (webhooki)

> **Ścieżka w panelu**: połączenie > *Śledzenie i webhooki* > *Webhooki*
> **Plan ActiveCampaign**: każdy plan
> **Moduł**: *Webhooki* (domyślnie wyłączony)

Dzięki webhookom zmiany wprowadzone w ActiveCampaign wracają do Shopware, przede wszystkim
**wypisania** (RODO). Wtyczka automatycznie rejestruje jeden webhook na połączenie.

## Wymagania

- Sklep musi być dostępny z internetu przez **https na porcie 443**. ActiveCampaign nie wywołuje
  adresów http ani lokalnych; karta ostrzega przed nimi.
- Adresem jest ustawienie wtyczki *Bazowy adres URL webhooków*, a w przeciwnym razie `APP_URL` sklepu.
- Reverse proxy lub zapora sieciowa muszą przepuszczać `POST /api/mvx-active-campaign/webhook/*`.

## Co wraca do sklepu

| Zmiana w ActiveCampaign | Efekt w Shopware |
|---|---|
| Wypisanie z listy wymagającej zgody | Subskrypcja newslettera dla tego adresu zostaje wycofana |
| Zapis na listę wymagającą zgody | Zgoda na newsletter tylko wtedy, gdy źródło jest dozwolone (domyślnie: kontakt w formularzu ActiveCampaign) |
| Zapis / wypisanie z listy, którą klient może zarządzać | Zmienia się tylko temat newslettera |
| Aktualizacja kontaktu | Pola zmapowane z kierunkiem *ActiveCampaign → Shopware* lub *Oba* (imię i nazwisko, tytuł, data urodzenia, pola niestandardowe) |
| Dodanie lub usunięcie tagu | Zapisywane na potrzeby warunków [Rule Buildera](09-flow-rule-builder.md) i wyzwalaczy flow |
| Odbicie (bounce) | Zapisywane; opcja *Odbicia* może wypisać z newslettera przy twardym odbiciu |

Własne zmiany wtyczki nigdy nie są odsyłane z powrotem, więc nic się nie zapętla. Dostarczenia są
weryfikowane tajnym tokenem i podpisem; *Wygeneruj nowy token* zastępuje token. ActiveCampaign nie
ponawia nieudanego dostarczenia, dlatego dbaj o to, aby sklep był dostępny.

## Rejestracja

Webhook jest tworzony, aktualizowany lub usuwany co godzinę i po każdej zmianie połączenia albo po
wybraniu **Zarejestruj teraz**. Webhooki innych narzędzi nigdy nie są zmieniane. Usunięcie połączenia
lub odinstalowanie wtyczki usuwa webhooki wtyczki.

Dalej: [Formularze CMS](08-cms-forms.md)
