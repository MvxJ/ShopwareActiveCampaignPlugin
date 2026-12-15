# Kody rabatowe dla automatyzacji

> **Ścieżka w adminie**: połączenie > zakładka *Kontakty* > *Kody rabatowe* > *Zarządzaj kampaniami kuponów*
> **Plan ActiveCampaign**: każdy plan (śledzone zdarzenie wymaga śledzenia zdarzeń)
> **Moduł**: *Kody rabatowe* (domyślnie wyłączony)

Kampania kuponów przydziela każdemu kontaktowi ActiveCampaign **jeden unikalny, jednorazowy kod
Shopware** i zapisuje go w polu kontaktu. Twoje automatyzacje (powitanie, win-back, porzucony koszyk,
urodziny) używają w e-mailach tagu personalizacji pola, np. `%SW_COUPON_WELCOME%`. Nikt nie kopiuje kodów
ręcznie.

## Konfiguracja kampanii

1. W Shopware utwórz promocję w *Marketing > Promocje* z włączonymi opcjami **Używaj kodów** i **Kody
   indywidualne** oraz wzorcem kodu (np. `WELCOME-%s%s%s%s%s%d`). Jej rabaty, warunki i ważność
   obowiązują dla każdego kodu. Nie musisz generować kodów: robi to wtyczka.
2. Włącz moduł *Kody rabatowe* w konfiguracji wtyczki i w połączeniu.
3. Otwórz *Zarządzaj kampaniami kuponów*, kliknij **Dodaj kampanię** i podaj nazwę, **klucz** (np.
   `welcome`; nie można go później zmienić) oraz promocję.
4. Wybierz pole tekstowe ActiveCampaign albo zapisz i kliknij **Utwórz pole SW_COUPON_WELCOME**.
5. Opcjonalnie: próg uzupełniania i liczba kodów na uzupełnienie, maksymalna liczba kodów, ważność
   kodu w dniach, tag po użyciu kodu i śledzone zdarzenie `coupon_redeemed`.

## Jak kontakty dostają kod

| Wyzwalacz | Konfiguracja | Czas |
|---|---|---|
| Formularz CMS | W elemencie formularza wybierz *Kampanię kuponów* | Kod jest w polu **zanim** kontakt trafi do automatyzacji formularza, zwykle w ciągu kilku sekund |
| Flow Builder | Akcja *ActiveCampaign: przydziel kod rabatowy* z kampanią | W kolejce jak inne akcje flow (około 15 sekund) |
| Automatyzacja ActiveCampaign | Zobacz niżej | Kilka sekund po wejściu kontaktu do automatyzacji |
| Wiersz poleceń | `bin/console mvx-active-campaign:coupons:issue welcome anna@example.com` | Od razu |

**Jeden kontakt, jeden kod na kampanię.** Kontakt, który prosi ponownie, dostaje ten sam kod. Nowy kod
jest przydzielany tylko wtedy, gdy stary nie nadaje się już do użycia: został użyty w zamówieniu,
usunięty w Shopware, minęła jego własna ważność albo kampania używa teraz innej promocji.

### Z automatyzacji ActiveCampaign

1. W kampanii kliknij **Pokaż adres URL dla automatyzacji** i skopiuj adres (tylko edytorzy; zawiera
   tajny token webhooka połączenia).
2. W automatyzacji dodaj akcję **Webhook** z tym adresem.
3. Dodaj kolejny krok **Czekaj, aż** z warunkiem *SW_COUPON_WELCOME nie jest puste*, a potem e-mail z
   `%SW_COUPON_WELCOME%`.

Sklep musi być osiągalny przez https (te same wymagania co dla [webhooków](07-webhooks.md#wymagania)).
Nowy token webhooka zmienia też ten adres: zaktualizuj potem automatyzacje.

## Pula i alerty

Wtyczka dba o zapas wolnych kodów: co 15 minut i po przydzieleniu kodu pula poniżej progu dostaje nową
partię kodów (nigdy ponad maksimum). **Uzupełnij teraz** robi to od razu.

| Status | Znaczenie |
|---|---|
| OK | Wystarczająco wolnych kodów |
| Kończy się | Mniej wolnych kodów niż próg, np. bo osiągnięto maksimum |
| Wyczerpana | Brak wolnego kodu: kontakty czekają (żądanie jest ponawiane), aż pula zostanie uzupełniona |
| Błąd | Promocji brak, jest nieaktywna, wygasła lub nie ma kodów indywidualnych, albo jej wzorzec nie pozwala na kolejne kody |

Wyczerpane i błędne kampanie są widoczne na stronie kampanii, na karcie połączenia, w kontroli stanu
(`mvx-active-campaign:health`) i w dzienniku.

## Gdy kod zostanie użyty

Gdy klient użyje kodu w checkoucie storefrontu lub headless, wtyczka oznacza go jako użyty i dodaje tag
(domyślnie `coupon-redeemed-<key>`) do kontaktu, który dostał kod, także gdy zamówienie złożono z innego
adresu e-mail. Przy włączonej opcji *Śledź zdarzenie coupon_redeemed*, śledzeniu zdarzeń w połączeniu i
zgodzie klienta na śledzenie wysyłane jest też zdarzenie `coupon_redeemed`. Zamówienia utworzone w
panelu administracyjnym się nie liczą.

## Ważność kodu

Z opcją *Ważność kodu (dni)* kod wygasa tyle dni po przydzieleniu: wtyczka blokuje go w Shopware
(checkout odrzuca go jak użyty kod) przy następnym uruchomieniu zadania co 15 minut. Bez tej opcji
obowiązuje tylko ważność promocji.

## Prywatność

Wtyczka nie przechowuje przy kodzie adresu e-mail, tylko kluczowany hash. Usunięcie osoby usuwa
powiązanie osoby z kodem (kod nie trafi do nikogo innego); eksport zawiera kody osoby. Anonimizacja
kontaktu w ActiveCampaign czyści też pola kuponów. Imię i nazwisko klienta, które Shopware zapisuje przy
użytym kodzie, należy do danych zamówienia Shopware.

Powrót do [spisu treści](index.md)
