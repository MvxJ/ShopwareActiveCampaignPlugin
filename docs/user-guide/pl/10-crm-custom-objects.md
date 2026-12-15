# CRM i obiekty niestandardowe

## CRM (deale, konta firmowe, notatki, zadania)

> **Ścieżka w panelu**: połączenie > *E-commerce i CRM* > *CRM*
> **Plan ActiveCampaign**: plan z dealami (CRM)
> **Moduł**: *CRM* (domyślnie wyłączony)

- **Pipeline**: wybierz istniejący lub *Utwórz pipeline "Shopware Orders"* z etapami New, Paid,
  Shipped i Completed oraz pasującymi regułami etapów.
- **Deale**: jeden deal na zamówienie („Order #10001”, suma zamówienia, waluta, kontakt, konto
  firmowe). Domyślnie tylko zamówienia B2B (z firmą); opcja *Wszystkie zamówienia* i kwota minimalna.
- **Reguły etapów**: przesuwają deal, gdy zmienia się status zamówienia, płatności lub dostawy (na
  przykład dostawa wysłana → etap Shipped; zamówienie zrealizowane → wygrany). Deal przesunięty
  ręcznie pozostaje na swoim miejscu, dopóki zamówienie nie osiągnie kolejnej reguły. Wtyczka nigdy nie
  usuwa deali.
- **Konta firmowe**: firma klienta B2B staje się kontem (account) ActiveCampaign wraz z jej kontaktami.
- **Notatki i zadania**: komentarz klienta do zamówienia staje się notatką deala; zamówienia powyżej
  określonej kwoty otrzymują zadanie follow-up.
- Akcje Flow Buildera *Utwórz deal*, *Dodaj notatkę do deala* i *Utwórz zadanie deala*.

## Obiekty niestandardowe

> **Ścieżka w panelu**: połączenie > *Obiekty niestandardowe*
> **Plan ActiveCampaign**: Enterprise (obiekty niestandardowe)
> **Moduł**: *Obiekty niestandardowe* (domyślnie wyłączony)

Włącz wybrane typy i zapisz:

| Typ | Jeden rekord na | Pola |
|---|---|---|
| Pozycja listy życzeń | produkt na liście życzeń klienta | produkt, numer, nazwa, adres URL, cena, waluta, data dodania, kanał sprzedaży |
| Opinia o produkcie | opinię zarejestrowanego klienta | produkt, tytuł, treść, ocena, zatwierdzona, data utworzenia, język |

Wtyczka tworzy schematy w ActiveCampaign i synchronizuje rekordy ze sklepem. Gdy plan nie obejmuje
obiektów niestandardowych, moduł zostaje wstrzymany, a zakładka wyświetla komunikat; połączenie działa
dalej. Wtyczka nigdy nie usuwa schematów.

Dalej: [Raporty i pulpit](11-reports-dashboard.md)
