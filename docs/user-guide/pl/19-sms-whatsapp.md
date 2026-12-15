# Numery telefonów i zgody SMS/WhatsApp

> **Ścieżka w panelu**: połączenie > zakładka *Kontakty i listy* > *Zgody SMS i WhatsApp*
> **Plan ActiveCampaign**: każdy plan (pola niestandardowe); wysyłka SMS wymaga dodatku SMS w ActiveCampaign
> **Moduł**: część modułu *Kontakty i listy* (zgody są domyślnie wyłączone)

Wtyczka wysyła numer telefonu kontaktów w formacie międzynarodowym (E.164, np. `+48600123456`) i
zbiera **osobne** zgody na SMS i WhatsApp przy rejestracji, w checkoucie, na koncie klienta i w
formularzach CMS. Zgoda trafia do ActiveCampaign jako pola kontaktu, więc automatyzacje wysyłają SMS
lub WhatsApp tylko do osób, które się zgodziły. Zgoda SMS jest zawsze niezależna od zgody e-mail
(newslettera).

## Numery w formacie E.164

Numer każdego kontaktu (domyślny adres rozliczeniowy) jest przekształcany przed wysłaniem:

| Wpisany w sklepie | Kraj adresu | Wysłany do ActiveCampaign |
|---|---|---|
| `600 123 456` | Polska | `+48600123456` |
| `0048 600 123 456` lub `+48 600-123-456` | dowolny | `+48600123456` |
| `0151 2345678` | Niemcy | `+491512345678` (bez początkowego 0) |
| `06 1234 5678` | Włochy | `+390612345678` (Włochy zachowują 0) |
| `48600123456` | Polska | `+48600123456` (kierunkowy nie jest dodawany drugi raz) |
| `call me`, `12345`, numer nieznanego kraju | | nic (numer zostaje w Shopware) |

Kraj pochodzi z adresu rozliczeniowego, w drugiej kolejności z kanału sprzedaży, a na końcu z
ustawienia *Domyślny kraj numerów telefonów* połączenia. Obsługiwanych jest około 60 krajów (UE/EOG,
Szwajcaria, Wielka Brytania, Ameryka Północna, Australia i inne). Jeśli projekt ma zainstalowaną
bibliotekę `giggsey/libphonenumber-for-php`, używana jest jej pełna walidacja. Numer, którego nie da się
przekształcić, nie jest wysyłany, dzięki czemu dane w ActiveCampaign są czyste.

Jeśli w połączeniu w sekcji *Dane osobowe wysyłane do ActiveCampaign* wyłączysz *Numer telefonu*,
żaden numer nie jest wysyłany, a zgód SMS/WhatsApp nie da się włączyć.

## Konfiguracja zgód

1. W połączeniu otwórz zakładkę *Kontakty i listy*, kartę *Zgody SMS i WhatsApp*.
2. Włącz **Zbieraj zgody SMS/WhatsApp**, wybierz kanały (SMS, WhatsApp) i miejsca wyświetlania pól
   zgody (rejestracja, checkout, konto klienta). Zapisz.
3. Zapis tworzy pola ActiveCampaign `SW_SMS_CONSENT`, `SW_SMS_CONSENT_DATE`, `SW_WHATSAPP_CONSENT`
   i `SW_WHATSAPP_CONSENT_DATE` (albo użyj przycisku **Utwórz pola**).
4. Opcjonalnie zmień teksty zgód. Puste pole oznacza tekst domyślny ze snippetów sklepu
   (`mvx-active-campaign.channelConsent.sms.label`) z informacją o wycofaniu zgody.
5. W ActiveCampaign uruchamiaj automatyzacje SMS z warunkiem `SW_SMS_CONSENT` *równa się* `granted`
   (WhatsApp: `SW_WHATSAPP_CONSENT`).

| Ustawienie | Domyślnie | Znaczenie |
|---|---|---|
| Kanały | SMS | Które pola zgody są oferowane |
| Pola zgody pokazuj przy | rejestracji, checkoucie, na koncie klienta | Miejsca zbierania zgód (formularze CMS ustawiasz w każdym formularzu) |
| Taguj kontakty ze zgodą | wł. | Tag `sw-sms-consent` / `sw-whatsapp-consent`, dopóki zgoda obowiązuje |
| Domyślny kraj numerów telefonów | brak | Dla numerów krajowych, gdy adres nie ma kraju |
| Lista SMS w ActiveCampaign | brak | Opcjonalna i **eksperymentalna**, patrz niżej |

## Co widzi klient

- **Rejestracja i checkout**: pod polem newslettera jedno pole zgody na każdy kanał i pole telefonu
  (wypełnione numerem z adresu rozliczeniowego). Pole zgody nigdy nie jest zaznaczone z góry. Gdy pole
  jest zaznaczone, a numeru nie da się przekształcić, formularz pokazuje błąd i nic nie jest zapisywane.
- **Konto klienta**, strona *Tematy newslettera*: karta *SMS i WhatsApp* pokazuje zgody i numer;
  klient wycofuje zgodę (odznacza i zapisuje) albo udziela jej ponownie. Pozycja menu pojawia się także
  wtedy, gdy nie ma tematów newslettera do zarządzania.
- **Formularze CMS**: w elemencie formularza wybierz *Pola zgody SMS/WhatsApp* (SMS albo SMS i WhatsApp)
  i dodaj pole telefonu. Zgoda zapisuje się, gdy zgłoszenie jest przetwarzane, czyli po potwierdzeniu
  e-mail (double opt-in), jeśli jest używane.

## Co trafia do ActiveCampaign

| Sytuacja | `SW_SMS_CONSENT` | `SW_SMS_CONSENT_DATE` | Tag | Lista SMS (opcjonalnie) |
|---|---|---|---|---|
| nigdy nie udzielono zgody | nie wysyłane | nie wysyłane | brak | nie wysyłane |
| zgoda udzielona | `granted` | data udzielenia | `sw-sms-consent` | zapisany |
| zgoda wycofana | puste | data wycofania | usunięty | wypisany |

Kontakt bez zgody SMS nigdy nie dostaje flagi, także gdy ma zgodę na newsletter. Wartości ustawionej
ręcznie w ActiveCampaign wtyczka nie zmienia, dopóki klient nie udzieli lub nie wycofa zgody w sklepie.
Numer z udzielonej zgody ma pierwszeństwo przed numerem z adresu rozliczeniowego.

**Wycofanie zgody** na koncie, przez Store API lub w ActiveCampaign jest wysyłane od razu. W
ActiveCampaign wypisanie z ustawionej listy SMS (np. odpowiedź STOP) albo wyczyszczenie
`SW_SMS_CONSENT` / `SW_WHATSAPP_CONSENT` wycofuje zgodę w Shopware (webhooki *unsubscribe* i *update*
muszą być włączone). Zgoda **udzielona** w ActiveCampaign nigdy nie jest przejmowana: zgody pochodzą
wyłącznie z pól zgody w sklepie.

## Lista SMS (eksperymentalnie)

Zgoda SMS w ActiveCampaign może być też powiązana z listą SMS. Po wybraniu *Listy SMS w ActiveCampaign*
kontakty ze zgodą SMS są do niej zapisywane, a wycofanie zgody je wypisuje. Domyślnie jest to wyłączone:
zapis przez API może pominąć potwierdzenie SMS wysyłane przez ActiveCampaign, a ActiveCampaign może mimo
to wysłać własny SMS potwierdzający. Sprawdź to na swoim koncie ActiveCampaign przed użyciem. WhatsApp
nie ma listy w API ActiveCampaign, tylko pole i tag.

## Dowód zgody i prywatność

Każda zgoda jest zapisywana w Shopware dla kanału sprzedaży i adresu e-mail: czas, źródło (rejestracja,
checkout, konto, Store API, formularz, ActiveCampaign), wyświetlony tekst i jego skrót, numer telefonu
oraz kluczowany skrót adresu IP. Wcześniejsze udzielenia i wycofania zostają w historii (ostatnie 20).
Zgody są przechowywane jako dowód, dopóki istnieją dane osoby, także po usunięciu konta klienta; żądanie
usunięcia danych je usuwa, a eksport je zawiera. Shopware sam nie wysyła SMS-ów i nie ma podwójnego
potwierdzenia SMS. Zobacz [Prywatność i RODO](12-privacy.md).
