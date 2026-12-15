# Rozwiązywanie problemów

| Objaw | Przyczyna | Rozwiązanie |
|---|---|---|
| „ActiveCampaign odrzucił klucz API” przy zapisie | Błędny klucz lub klucz innego użytkownika został unieważniony | Skopiuj klucz ponownie z *Settings > Developer* w ActiveCampaign |
| „Nieprawidłowy adres URL API” | Wpisano adres aplikacji (`*.activehosted.com`) | Użyj adresu URL API z *Settings > Developer* (`https://<account>.api-us1.com`) |
| Status połączenia *Nieprawidłowe dane uwierzytelniające* | ActiveCampaign odrzucił klucz podczas synchronizacji (401/403) | Wpisz prawidłowy klucz i przetestuj połączenie; synchronizacja wznowi się automatycznie |
| Status połączenia *Klucz API nieczytelny* | Zmieniono `APP_SECRET` lub `MVX_ACTIVE_CAMPAIGN_SECRET_KEY` (przeniesienie serwera, przywrócona kopia zapasowa) | Wpisz klucz API ponownie; zachowaj identyczną zmienną na wszystkich serwerach |
| Nic nie trafia do ActiveCampaign, rekordy pozostają *oczekujące* | Żaden worker kolejki nie obsługuje kolejek wtyczki | Uruchom `messenger:consume ... activecampaign activecampaign_bulk` oraz `scheduled-task:run` ([Instalacja](01-installation.md#worker-kolejki-i-zadania-cykliczne)) |
| Pulpit pokazuje *przerwę z powodu limitu zapytań* | ActiveCampaign odpowiedział kodem 429 (5 zapytań na sekundę na konto) | Nic nie trzeba robić: wtyczka czeka i kontynuuje. Duże importy po prostu trwają dłużej |
| Rekordy *pominięte* z `no_consent` | Kontakt nie ma zgody na newsletter dla listy wymagającej zgody | To oczekiwane zachowanie. Klient musi się zapisać (double opt-in) |
| Rekordy *pominięte* z `erased` | Adres został wcześniej usunięty | To oczekiwane zachowanie. Zostanie wysłany ponownie po nowej rejestracji lub zgodzie |
| Rekordy *błędne* z kodem 402 lub 403 dla DeepData, CRM lub obiektów niestandardowych | Plan ActiveCampaign nie obejmuje tej funkcji | Zmień plan na wyższy lub wyłącz moduł; następnie uruchom test połączenia |
| Karta webhooków ostrzega o adresie URL | Sklep nie jest dostępny przez https na porcie 443 | Ustaw *Bazowy adres URL webhooków* na publiczny adres https |
| Dostarczenia webhooków są odrzucane (403 w logu) | Token wygenerowano ponownie lub proxy zmieniło adres URL | Wybierz *Zarejestruj teraz*; przepuść `POST /api/mvx-active-campaign/webhook/*` przez proxy |
| Logowanie do panelu nie działa w sklepie testowym po instalacji | `APP_SECRET` obrazu testowego jest za krótki dla Shopware 6.7 | Ustaw 64-znakowy `APP_SECRET` w `.env.local` (`openssl rand -hex 32`) |
| Śledzenie się nie uruchamia | Nie zaakceptowano cookie *ActiveCampaign*, brak identyfikatora konta śledzenia lub klucza zdarzeń, moduł wyłączony w połączeniu | Zaakceptuj cookie w sklepie, sprawdź kartę *Śledzenie witryny i zdarzeń*, uruchom konfigurację śledzenia |
| Formularz osadzony pokazuje symbol zastępczy | Odwiedzający nie zezwolił na cookie *Formularze ActiveCampaign* | To oczekiwane zachowanie. Użyj formularza natywnego, jeśli musi być zawsze widoczny |
| Zmienione mapowania nie wpływają na istniejące kontakty | Kontakty są wysyłane tylko wtedy, gdy się zmieniają | Wybierz *Synchronizuj kontakty* na stronie mapowania |
| Warunek Rule Buildera nie jest spełniony | Brak jeszcze zapisanych danych ActiveCampaign dla klienta lub webhooki są wyłączone | Włącz webhooki; dane pojawią się po następnym logowaniu lub w ciągu godziny |
| Śledzenie lub element formularza nie pojawia się zaraz po konfiguracji | Reverse proxy lub CDN przed sklepem wciąż serwuje stare strony (własny cache HTTP Shopware jest czyszczony automatycznie po zmianie konfiguracji wtyczki lub połączenia) | Wyczyść cache proxy lub CDN; jeśli to nie pomoże, wyczyść cache w *Ustawienia > Cache i indeksy* |

Nadal masz problem? Sprawdź *Marketing > ActiveCampaign > Dziennik zdarzeń*, uruchom `bin/console
mvx-active-campaign:status` i skontaktuj się z pomocą techniczną, przesyłając wynik (nie zawiera on
danych osobowych).

Dalej: [FAQ](15-faq.md)
