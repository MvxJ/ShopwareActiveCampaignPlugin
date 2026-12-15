# Instalacja i wymagania

## Wymagania

- Shopware 6.6 lub 6.7, **self-hosted lub Shopware PaaS**. Shopware SaaS (chmura) nie jest
  obsługiwany, ponieważ wtyczka potrzebuje własnego workera kolejki, zadań cyklicznych i tabel w bazie
  danych.
- PHP 8.2 lub nowszy z rozszerzeniem `sodium` (standardowo dostępne w PHP).
- Działający **worker kolejki** i **zadania cykliczne** (patrz niżej). Bez nich nic nie trafi do
  ActiveCampaign.
- Konto ActiveCampaign. Niektóre moduły wymagają wyższego planu, patrz
  [tabela modułów](index.md#moduły-w-skrócie).

## Instalacja

**Ze Shopware Store**: *Rozszerzenia > Store*, wyszukaj „ActiveCampaign Integration”, zainstaluj i
aktywuj.

**Z pliku zip**: *Rozszerzenia > Moje rozszerzenia > Prześlij rozszerzenie*, wybierz plik zip, a
następnie *Zainstaluj* i *Aktywuj*.

**Z wiersza poleceń** (zip rozpakowany do `custom/plugins/MvxActiveCampaign`):

```bash
bin/console plugin:refresh
bin/console plugin:install --activate MvxActiveCampaign
bin/console cache:clear
```

Instalacja i aktywacja wtyczki niczego w sklepie nie zmieniają i nie łączą się z ActiveCampaign.
Wtyczka zaczyna działać, gdy utworzysz połączenie.

## Worker kolejki i zadania cykliczne

Wtyczka wysyła wszystko przez kolejkę wiadomości Shopware. Twój hosting lub agencja konfiguruje
worker, który obsługuje również dwie kolejki wtyczki, na przykład za pomocą supervisora:

```bash
bin/console messenger:consume async low_priority activecampaign activecampaign_bulk --time-limit=3600 --memory-limit=512M
bin/console scheduled-task:run
```

`activecampaign` obsługuje bieżące zmiany, a `activecampaign_bulk` duże importy, dzięki czemu import
historyczny nigdy nie opóźnia nowego zamówienia. Bez workera uruchomionego z wiersza poleceń kolejki
przetwarza worker panelu administracyjnego, tylko gdy ktoś ma otwarty panel – nadaje się to wyłącznie
do testów.

Zalecane na produkcji: ustaw zmienną `MVX_ACTIVE_CAMPAIGN_SECRET_KEY` w `.env.local`
(`openssl rand -base64 32`) i zachowaj ją identyczną na każdym serwerze i w kopiach zapasowych. Służy
do szyfrowania zapisanych kluczy API. Bez niej klucz jest wyprowadzany z `APP_SECRET`; jeśli ta
wartość się zmieni, klucze API trzeba wprowadzić ponownie.

## Gdzie znaleźć wtyczkę

- **Konfiguracja wtyczki**: *Rozszerzenia > Moje rozszerzenia > ActiveCampaign Integration >
  Konfiguruj*. Włącza i wyłącza moduły (globalnie lub dla kanału sprzedaży) oraz zawiera ustawienia
  przechowywania danych i diagnostyki.
- **Moduł ActiveCampaign**: *Marketing > ActiveCampaign* (link także w *Ustawienia > Rozszerzenia*):
  pulpit, połączenia, raporty, rekordy synchronizacji, dziennik zdarzeń i konserwacja.
- **Szczegóły klienta i zamówienia**: zakładka *ActiveCampaign* z kontaktem, jego listami i tagami
  oraz przyciskiem *Synchronizuj teraz*.

## Uprawnienia

*Ustawienia > Użytkownicy i uprawnienia*, grupa *Marketing*, pozycja *ActiveCampaign*:

| Rola | Może |
|---|---|
| Podgląd | Wyświetlać pulpit, połączenia, mapowania, raporty, rekordy synchronizacji i dziennik zdarzeń |
| Edycja | Zmieniać połączenia i mapowania, ponawiać, wysyłać ponownie, synchronizować ponownie, używać „Synchronizuj teraz”, odświeżać raporty |
| Tworzenie | Tworzyć połączenia |
| Usuwanie | Usuwać połączenia |

Dodatkowe uprawnienie **Prywatność ActiveCampaign** jest potrzebne do karty prywatności klienta
(zgody, eksport danych, usunięcie danych). Raport e-commerce wymaga też uprawnienia do odczytu
zamówień.

Dalej: [Połączenie z ActiveCampaign](02-connection.md)
