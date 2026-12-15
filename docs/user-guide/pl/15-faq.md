# FAQ

**Czy wtyczka działa z Shopware SaaS?**
Nie. Wymaga workera kolejki, zadań cyklicznych i własnych tabel w bazie danych, które oferują tylko
sklepy self-hosted i Shopware PaaS.

**Czy spowalnia mój sklep lub składanie zamówień?**
Nie. Podczas wyświetlania strony ani składania zamówienia nic nie jest wysyłane do ActiveCampaign;
zmiany trafiają do kolejki i wysyła je worker. Warunki Rule Buildera odczytują wyłącznie zapisane
dane.

**Czy mogę połączyć kilka kont ActiveCampaign?**
Tak. Utwórz jedno połączenie na konto i przypisz kanały sprzedaży. Kanał sprzedaży należy do jednego
połączenia.

**Czy istniejący klienci i zamówienia zostaną zaimportowani?**
Tak, przez pełną synchronizację (zakładka *Synchronizacja*) i *Importuj zamówienia historyczne*.
Zamówienia historyczne nie uruchamiają automatyzacji.

**Czy wtyczka wyśle e-maile double opt-in dwa razy?**
Nie. Shopware wysyła własny e-mail potwierdzający; wtyczka nigdy nie wysyła drugiego.

**Co dzieje się z tagami dodanymi ręcznie w ActiveCampaign?**
Pozostają. Wtyczka usuwa tylko tagi, które sama dodała.

**Czy wtyczka usuwa cokolwiek w ActiveCampaign?**
Tylko to, do czego została skonfigurowana: kontakty usuniętych klientów (tryb usuwania), zamówienia i
klientów DeepData usuniętych rekordów, swoje webhooki oraz połączenie DeepData, gdy usuwasz
połączenie. Listy, pola, deale, schematy i domeny śledzenia nigdy nie są usuwane.

**Czy dane osobowe są wysyłane do dostawcy wtyczki?**
Nie. Dane trafiają bezpośrednio z Twojego sklepu do ActiveCampaign.

**Jakie języki obsługuje panel administracyjny?**
Angielski, niemiecki i polski.

Dalej: [Odinstalowanie](16-uninstall.md)
