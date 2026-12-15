# Odinstalowanie

*Rozszerzenia > Moje rozszerzenia > ActiveCampaign Integration > Odinstaluj*.

| | Zachowaj dane użytkownika | Usuń wszystkie dane |
|---|---|---|
| Tabele wtyczki (połączenia, mapowania, stan synchronizacji, log, zgłoszenia formularzy, ...) | zachowane | usunięte |
| Konfiguracja wtyczki | zachowana | usunięta |
| Wiadomości wtyczki w kolejce, zadania cykliczne | zachowane | usunięte |
| Szablon e-mail i flow double opt-in formularza, flow z wyzwalaczami ActiveCampaign, akcje ActiveCampaign w innych flow | zachowane | usunięte |
| Webhooki wtyczki w ActiveCampaign | usunięte | usunięte |

Ponowna instalacja z zachowanymi danymi kontynuuje pracę od miejsca, w którym się zatrzymała, i
ponownie rejestruje webhooki.

**Co pozostaje w ActiveCampaign**: kontakty, listy, tagi, pola niestandardowe, klienci i zamówienia
DeepData, produkty, deale, konta firmowe, schematy i rekordy obiektów niestandardowych, domeny
śledzenia i nazwy zdarzeń. Przed odinstalowaniem możesz usunąć połączenie DeepData i webhooki za
pomocą `bin/console mvx-active-campaign:cleanup-remote --only=all` lub usunąć każde połączenie w
panelu administracyjnym.

**Dezaktywacja** wtyczki zatrzymuje całą synchronizację, ale webhooki pozostają zarejestrowane;
zmiany wprowadzone w ActiveCampaign w tym czasie zostaną utracone.

Powrót do [spisu treści](index.md).
