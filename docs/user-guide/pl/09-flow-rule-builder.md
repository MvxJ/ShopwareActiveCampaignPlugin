# Flow Builder i Rule Builder

## Flow Builder

> **Ścieżka w panelu**: *Automatyzacja > Flow Builder* (Shopware 6.6: *Ustawienia > Flow Builder*), grupa akcji i wyzwalacze **ActiveCampaign**
> **Plan ActiveCampaign**: każdy plan; akcje automatyzacji wymagają planu z automatyzacjami
> **Moduł**: *Flow Builder* (domyślnie wyłączony)

![flow builder](../img/08-flow-builder.png)

**Akcje** (przy każdym wyzwalaczu z klientem lub zamówieniem oraz przy wyzwalaczach ActiveCampaign):

| Akcja | Efekt w ActiveCampaign |
|---|---|
| Dodaj tagi / usuń tagi | Tagi kontaktu (tworzone w razie potrzeby) |
| Zapisz na listę / wypisz z listy | Status kontaktu na liście |
| Dodaj do automatyzacji / usuń z automatyzacji | Uruchamia lub kończy automatyzację dla kontaktu |
| Wyślij zdarzenie | Zdarzenie w śledzeniu zdarzeń |
| Ustaw pole kontaktu | Jedno pole standardowe lub niestandardowe |

Akcje działają w tle i nigdy nie zatrzymują pozostałych akcji flow. Listy, automatyzacje i pola
należą do jednego konta: wybierz połączenie w akcji. *Zapisz na listę* i *Wyślij zdarzenie* działają
tylko przy zgodzie na newsletter, chyba że wybierzesz *Sklep ma inną podstawę prawną*.

**Wyzwalacze** (wymagają [webhooków](07-webhooks.md)): *Kontakt zapisany*, *Kontakt wypisany*,
*Dodano tag*, *Usunięto tag* oraz, z CRM, *Zmieniono deal*. Mogą wysyłać e-maile do klienta i
korzystać z każdej akcji dotyczącej klienta. Przykład: tag `vip` dodany w ActiveCampaign → przypisz
grupę klientów „VIP”.

## Rule Builder

> **Ścieżka w panelu**: *Automatyzacja > Rule Builder* (Shopware 6.6: *Ustawienia > Rule Builder*), grupa warunków **ActiveCampaign**
> **Plan ActiveCampaign**: każdy plan; scoring wymaga lead scoringu
> **Moduł**: *Rule Builder* (domyślnie wyłączony)

![rule builder](../img/10-rule-builder.png)

| Warunek | Przykład |
|---|---|
| Tag ActiveCampaign | Klient ma tag `vip` |
| Lista ActiveCampaign | Klient jest zapisany na listę „Oferty” |
| Odbicie ActiveCampaign | E-mail został odbity (twarde lub miękkie odbicie) |
| Scoring ActiveCampaign | Lead score wynosi co najmniej 50 |

Używaj ich wszędzie tam, gdzie działają reguły: promocje, ceny, metody dostawy i płatności, flow.
Przykład: promocja dla klientów z tagiem `vip`.

Reguły nigdy nie odpytują ActiveCampaign podczas zakupów klienta: odczytują dane, które wtyczka
zapisuje z webhooków, z cogodzinnej aktualizacji i z odświeżenia po każdym logowaniu. Anonimowi
odwiedzający nigdy nie spełniają tych warunków.

Dalej: [CRM i obiekty niestandardowe](10-crm-custom-objects.md)
