# Prywatność (RODO)

Ta strona to podsumowanie dla sprzedawcy. Pełny opis dla inspektorów ochrony danych (przepływy danych,
podmiot przetwarzający, cookie, okresy przechowywania, wzór rejestru czynności przetwarzania) znajduje
się w [docs/privacy.md](../../privacy.md) (po angielsku).

- **Bezpośrednie połączenie**: dane trafiają z serwera Twojego sklepu prosto na Twoje konto
  ActiveCampaign. Po drodze nie ma żadnej usługi dostawcy wtyczki. ActiveCampaign jest Twoim
  podmiotem przetwarzającym; zawrzyj z nim umowę powierzenia przetwarzania danych.
- **Najpierw zgoda**: kontakty trafiają na listy tylko za zgodą na newsletter
  ([Kontakty](03-contacts-lists.md)), śledzenie i formularze osadzone działają dopiero po zgodzie na
  cookie ([Śledzenie](06-tracking.md)), a porzucone koszyki domyślnie tylko przy zgodzie
  marketingowej.
- **Minimalizacja danych**: imię i nazwisko, telefon oraz identyfikację zalogowanych odwiedzających
  można wyłączyć dla każdego połączenia; mapowania pól trzeba włączyć świadomie.
- **Usunięcie klienta**: kontakt jest usuwany (domyślnie), anonimizowany lub zachowywany, zależnie od
  ustawień połączenia. Usunięte adresy są zapamiętywane jako hash z kluczem, aby nie zostały
  przypadkowo wysłane ponownie.
- **Prawo dostępu i prawo do usunięcia danych**: szczegóły klienta > *ActiveCampaign* > *Prywatność*:
  **Eksportuj dane** (zgody, dane lokalne i bieżące dane z ActiveCampaign w formacie JSON) oraz
  **Usuń dane ActiveCampaign**. Wymaga uprawnienia *Prywatność ActiveCampaign*.
- **Przechowywanie danych** (konfiguracja wtyczki, *Prywatność i retencja*): dziennik
  zdarzeń, wartości formularzy, nieudane zdarzenia webhooków, historia koszyków, błędy synchronizacji
  i niepowiązane kontakty zdalne są automatycznie usuwane po skonfigurowanej liczbie dni.
- **Logi** maskują adresy e-mail, numery telefonów, imiona i nazwiska, adresy oraz klucze.

Dalej: [Monitorowanie](13-monitoring.md)
