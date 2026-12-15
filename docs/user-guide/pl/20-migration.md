# Migracja z innej integracji

> **Ścieżka w panelu**: połączenie > zakładka *Synchronizacja* > *Migracja z innej integracji*
> **Plan ActiveCampaign**: każdy plan (tryby DeepData: plan z e-commerce)
> **Wiersz poleceń**: `mvx-active-campaign:migration:*` (zob. [dokumentacja dla programistów](../../developer/cli.md#command-line))

Jeśli sklep korzystał wcześniej z innej integracji ActiveCampaign (np. Mothership, Automation People
albo aplikacji ActiveCampaign), konto zawiera już kontakty, klientów e-commerce, zamówienia i pola.
Migracja łączy je z rekordami Shopware, dzięki czemu wtyczka je **aktualizuje** zamiast tworzyć duplikaty,
a automatyzacje oparte na starych polach działają dalej.

Migracja **sama niczego w ActiveCampaign nie usuwa ani nie zmienia**. Najpierw tworzy raport (próbny
przebieg), a rekordy łączy dopiero po Twoim potwierdzeniu.

## Zanim zaczniesz

1. Połącz konto i przypisz kanały sprzedaży jak zwykle ([Połączenie z ActiveCampaign](02-connection.md)).
   Jeśli to możliwe, uruchom migrację **przed** pierwszą pełną synchronizacją.
2. **Wyłącz poprzednią integrację** (wtyczkę, aplikację lub konektor), zanim zastosujesz migrację. Jeśli
   obie działają jednocześnie, kontakty i zamówienia są zapisywane podwójnie. Kreator ostrzega, gdy stara
   integracja zapisała zamówienie w ciągu ostatniej godziny, ale nie blokuje.

## Krok 1: wykrywanie

Otwórz połączenie, zakładka *Synchronizacja*, karta *Migracja z innej integracji*, i kliknij **Wykryj**.
Wtyczka odczytuje (niczego nie zapisuje):

- **połączenia DeepData** innych integracji z liczbą zamówień i klientów oraz datą ostatniego zamówienia;
- liczbę **kontaktów** na koncie;
- **pola kontaktu** integracji sklepowych (data ostatniego zamówienia, suma zakupów, liczba zamówień,
  link do koszyka …) z wartością Shopware, którą wtyczka może je zasilać;
- tagi z nazwą wykrytej integracji (tylko w raporcie).

Wykrywanie to przypuszczenie. Sprawdź nazwę i liczbę zamówień i **sam wybierz połączenie DeepData**.

## Krok 2: tryb i pola

| Tryb | Co się dzieje | Kiedy wybrać |
|---|---|---|
| **Przejmij połączenie DeepData** (domyślnie) | Wtyczka od teraz zapisuje do starego połączenia DeepData. Klienci, zamówienia, przychód i porzucone koszyki starej integracji zostają; stare zamówienia są aktualizowane, nigdy tworzone drugi raz. Wtyczka nigdy nie usuwa starego połączenia, nawet przy usuwaniu połączenia wtyczki. | Przechodzisz całkowicie na tę wtyczkę. |
| **Zachowaj oba połączenia DeepData** | Wtyczka zachowuje własne połączenie DeepData i nie zmienia starego. Zamówienia, które już są w starym połączeniu, **nie** są wysyłane ponownie (brak podwójnego przychodu); ich późniejsze zmiany także nie. | Chcesz trzymać starą historię osobno. |
| **Tylko kontakty i pola** | Bez zmian w DeepData. | Stara integracja nie miała danych e-commerce albo nie używasz DeepData. |

Pola: każde wykryte pole ze źródłem w Shopware jest zaznaczone. Zaznaczone pola będą od teraz zasilane
przez wtyczkę (nowe mapowanie na **istniejące** pole, zob. [Mapowanie pól](04-field-mapping-tags.md));
samo pole, jego tag personalizacji i automatyzacje zostają. Pola bez źródła (np. produkt porzuconego
koszyka) zostają bez zmian.

Zostaw włączone *Uruchom synchronizację po migracji*, aby połączone rekordy zostały od razu zaktualizowane.

## Krok 3: próbny przebieg i raport

**Uruchom próbny przebieg.** Przebieg odczytuje kontakty, klientów e-commerce i zamówienia poprzedniej
integracji strona po stronie w tle (kolejka bulk, najwyżej ok. połowa limitu zapytań konta, więc bieżące
zmiany nadal płyną). Około 100 rekordów na zapytanie: 100 000 kontaktów to mniej więcej dziesięć minut.
Strona odświeża się sama; jeśli worker się zatrzymał, **Wznów** kontynuuje od zapisanego miejsca.

Raport pokazuje cztery liczby dla kontaktów i zamówień:

| Wynik | Znaczenie | Co zrobi synchronizacja |
|---|---|---|
| **Dopasowane** | Jest w Shopware i w ActiveCampaign (kontakty po adresie e-mail, zamówienia po id lub numerze zamówienia) | aktualizuje istniejący rekord |
| **Nowe** | Tylko w Shopware | tworzy go |
| **Konflikty** | Wymaga Twojej uwagi: numer zamówienia użyty przez kilka zamówień lub inny adres e-mail albo kontakt wypisany w ActiveCampaign, a zapisany w Shopware | zamówienia z konfliktem nie są łączone; wypisanie w ActiveCampaign zostaje |
| **Tylko w ActiveCampaign** | Nie ma go w Shopware | nic, zostaje bez zmian |

Filtruj pozycje po rodzaju i wyniku i eksportuj je jako **CSV** (do arkusza kalkulacyjnego) lub **JSON**.

## Krok 4: zastosowanie

**Zastosuj migrację** wymaga potwierdzenia i działa tylko dla zakończonego próbnego przebiegu młodszego
niż 24 godziny (w przeciwnym razie uruchom nowy) i gdy nie trwa pełna synchronizacja połączenia. Wtedy:

- przejmuje stare połączenie DeepData (pierwszy tryb); Twoje własne, puste połączenie DeepData zostaje i
  jest wymienione w wyniku;
- łączy dopasowane kontakty, klientów e-commerce i zamówienia, więc następna synchronizacja je
  aktualizuje. Zamówienia zachowują zewnętrzny identyfikator poprzedniej integracji;
- tworzy mapowania wybranych pól;
- uruchamia synchronizację (jeśli zaznaczono).

Wynik pokazuje, ile rekordów połączono i ile było już połączonych.

## Warto wiedzieć

- Kontakty w ActiveCampaign są zawsze dopasowywane po adresie e-mail, więc wtyczka nigdy nie tworzy
  drugiego kontaktu dla adresu. Migracja pokazuje raport i połączenia.
- Porzucone koszyki i produkty poprzedniej integracji nie są łączone; ich historia zostaje w starym
  połączeniu DeepData. Tagi są tylko raportowane.
- Zamówienie lub klient e-commerce przejęty z poprzedniej integracji nigdy nie jest usuwany przez wtyczkę
  w ActiveCampaign (także gdy zamówienie zostanie usunięte w Shopware). Usunięcie danych na żądanie (RODO)
  nadal anonimizuje dane osoby ([Prywatność](12-privacy.md)).
- Raport zawiera adresy e-mail; jest usuwany 30 dni po przebiegu oraz przy usunięciu danych osoby.
