# Integracja ActiveCampaign dla Shopware 6: instrukcja obsługi

Ta instrukcja jest przeznaczona dla sprzedawców i administratorów sklepu. Wyjaśnia, jak zainstalować
wtyczkę, połączyć konto ActiveCampaign i skonfigurować poszczególne moduły. Szczegóły techniczne dla
programistów znajdziesz w [dokumentacji dla programistów](../../developer/index.md) (po angielsku).

Inne języki: [English](../en/index.md) · [Deutsch](../de/index.md)

## Spis treści

1. [Instalacja i wymagania](01-installation.md)
2. [Połączenie z ActiveCampaign](02-connection.md)
3. [Kontakty, listy i zgody](03-contacts-lists.md)
4. [Mapowanie pól i tagi](04-field-mapping-tags.md)
5. [E-commerce (DeepData) i katalog produktów](05-ecommerce-catalog.md)
6. [Śledzenie witryny i zdarzeń](06-tracking.md)
7. [Synchronizacja dwukierunkowa (webhooki)](07-webhooks.md)
8. [Formularze CMS (Shopping Experiences)](08-cms-forms.md)
9. [Flow Builder i Rule Builder](09-flow-rule-builder.md)
10. [CRM i obiekty niestandardowe](10-crm-custom-objects.md)
11. [Raporty i pulpit](11-reports-dashboard.md)
12. [Prywatność (RODO)](12-privacy.md)
13. [Monitorowanie](13-monitoring.md)
14. [Rozwiązywanie problemów](14-troubleshooting.md)
15. [FAQ](15-faq.md)
16. [Odinstalowanie](16-uninstall.md)
17. [Kody rabatowe dla automatyzacji](17-coupons.md)
18. [Powiadomienia o produktach: ponownie dostępny i spadek ceny](18-product-alerts.md)
19. [Numery telefonów i zgody SMS/WhatsApp](19-sms-whatsapp.md)
20. [Migracja z innej integracji](20-migration.md)

## Jak działa wtyczka – w minutę

- **Połączenie ActiveCampaign** łączy jedno konto ActiveCampaign (adres URL API i klucz API) z jednym
  lub kilkoma kanałami sprzedaży. Może istnieć kilka połączeń jednocześnie, także z różnymi kontami.
- Każda funkcja to **moduł**. Moduł działa dla kanału sprzedaży tylko wtedy, gdy jest włączony w
  konfiguracji wtyczki **oraz** w połączeniu, a Twój plan ActiveCampaign go obejmuje. Domyślnie
  włączony jest tylko moduł *Kontakty i listy*.
- **Podczas wyświetlania strony ani składania zamówienia nic nie jest wysyłane.** Zmiany trafiają do
  kolejki i są wysyłane w tle przez worker kolejki. Niezmienione rekordy nigdy nie są wysyłane
  ponownie.
- Kontakty są zapisywane na listy tylko za **zgodą** (double opt-in newslettera w Shopware), a
  śledzenie działa dopiero po zaakceptowaniu cookie przez odwiedzającego.

## Moduły w skrócie

| Moduł | Co robi | Plan ActiveCampaign | Domyślnie |
|---|---|---|---|
| Kontakty i listy | Klienci i odbiorcy newslettera stają się kontaktami na Twoich listach, za zgodą | każdy plan | włączony |
| Mapowanie pól i tagi | Dane z Shopware w polach niestandardowych, tagi z reguł Rule Buildera | każdy plan | razem z kontaktami |
| E-commerce (DeepData) | Klienci i zamówienia, import historyczny, porzucone koszyki z linkiem przywracającym | plan z e-commerce (DeepData) | wyłączony |
| Katalog produktów | Produkty do bloków produktowych i rekomendacji w e-mailach | plan z e-commerce | wyłączony |
| Śledzenie witryny i zdarzeń | Skrypt śledzenia witryny i zdarzenia po stronie serwera, tylko po zgodzie na cookie | śledzenie witryny: każdy plan; śledzenie zdarzeń: plan ze śledzeniem zdarzeń | wyłączony |
| Webhooki | Wypisania, zapisy, zmiany pól i tagów wracają do Shopware | każdy plan | wyłączony |
| Formularze CMS | Natywne i osadzone formularze ActiveCampaign w Shopping Experiences | każdy plan | wyłączony |
| Flow Builder | Akcje i wyzwalacze ActiveCampaign w flow Shopware | każdy plan (automatyzacje: plan z automatyzacjami) | wyłączony |
| Rule Builder | Warunki reguł dotyczące tagów, list, odbić i scoringu | każdy plan (scoring: plan z lead scoringiem) | wyłączony |
| CRM | Deale, pipeline'y, konta firmowe, notatki i zadania z zamówień | plan z dealami (CRM) | wyłączony |
| Obiekty niestandardowe | Listy życzeń i opinie o produktach jako rekordy obiektów niestandardowych | Enterprise (obiekty niestandardowe) | wyłączony |
| Raporty | Raporty kampanii, automatyzacji, celów i e-commerce w panelu administracyjnym | każdy plan (część zależy od planu) | zawsze |
| Kody rabatowe | Unikalne kody promocji Shopware dla każdego kontaktu w polu ActiveCampaign, uzupełniane automatycznie | każdy plan | wyłączony |
| Powiadomienia o produktach | „Powiadom mnie” o dostępności i spadku ceny (także dla list życzeń), wysyłane przez automatyzacje ActiveCampaign | każdy plan (śledzenie zdarzeń) | wyłączony |
| Zgody SMS i WhatsApp | Numery w formacie E.164, osobne zgody SMS/WhatsApp jako pola kontaktu, wycofanie zgody wysyłane od razu | każdy plan (wysyłka SMS: dodatek SMS) | wyłączony |
| Migracja | Przejście z innej integracji bez duplikatów: wykrycie, raport z próbnego przebiegu, połączenie kontaktów, zamówień i pól | każdy plan (tryby DeepData: e-commerce) | na żądanie |
