# Formularze CMS (Shopping Experiences)

> **Ścieżka w panelu**: *Treści > Shopping Experiences*, kategoria bloków **ActiveCampaign**; ustawienia w
> połączenie > *Formularze i zdarzenia*
> **Plan ActiveCampaign**: każdy plan
> **Moduł**: *Formularze CMS* (domyślnie wyłączony)

![cms form element](../img/11-cms-form-element.png)

![storefront cms form](../img/09-storefront-cms-form.png)

## Bloki

| Blok | Zastosowanie |
|---|---|
| Formularz ActiveCampaign | Natywny formularz z Twoimi polami, listą, tagami, automatyzacją, treścią zgody i komunikatami |
| Zapis do newslettera ActiveCampaign | Gotowy formularz newslettera: e-mail, opcjonalnie imię, lista |
| Formularz ActiveCampaign (embed) | Formularz zaprojektowany w ActiveCampaign, ładowany dopiero po zgodzie na cookie |
| Tekst, obraz i formularz ActiveCampaign | Trzy kolumny z elementem newslettera |

Przeciągnij blok do układu, wybierz połączenie i listę, zapisz i przypisz układ do kategorii lub
strony docelowej jak zwykle. Element formularza pojawia się tylko w kanałach sprzedaży swojego
połączenia.

## Natywny czy osadzony?

**Formularze natywne** (zalecane) są renderowane przez Shopware: nie wymagają skryptu ActiveCampaign
ani cookie, korzystają z double opt-in i wyglądu Twojego sklepu oraz działają w sklepach headless.

- Pola: e-mail (zawsze), imię, nazwisko, telefon i Twoje pola niestandardowe ActiveCampaign, z
  etykietą, tekstem zastępczym, wymagalnością i szerokością dla każdego pola.
- Formularz z listą zawsze wyświetla pole wyboru zgody (domyślny tekst z linkiem do strony
  prywatności lub Twój własny tekst). Treść zgody jest zapisywana razem ze zgłoszeniem jako dowód.
- Ochrona przed spamem: captcha Shopware, ukryte pole honeypot i limity zapytań.
- **Double opt-in**: w trybie połączenia *Shopware* odwiedzający otrzymuje e-mail *ActiveCampaign
  form: double opt-in* (do edycji w *Ustawienia > Szablony e-mail*, wysyłany przez flow
  *ActiveCampaign form double opt-in*). Przed kliknięciem nic nie trafia do ActiveCampaign.
- Zalogowani klienci mają wstępnie wypełniony e-mail oraz imię i nazwisko. *Widoczność* ukrywa
  formularz dla zalogowanych lub już zapisanych odwiedzających.

**Formularze osadzone** wyświetlają formularz zbudowany w ActiveCampaign (z jego listami, tagami,
double opt-in i wyglądem). Jego skrypt jest ładowany dopiero, gdy odwiedzający zezwoli na cookie
*Formularze ActiveCampaign*; wcześniej wyświetlany jest symbol zastępczy z przyciskiem do ustawień
cookie. Wpisz host formularza (`youraccount.activehosted.com`, patrz kod osadzenia formularza).
Formularze osadzone nie działają w trybie headless.

## Formularz kontaktowy Shopware

Przełącznik w *Formularze i zdarzenia* (domyślnie wyłączony) wysyła zapytania z formularza
kontaktowego do ActiveCampaign jako kontakt z tagiem (domyślnie `shopware-contact-form`), bez listy.
Temat i treść wiadomości nie są wysyłane.

Dalej: [Flow Builder i Rule Builder](09-flow-rule-builder.md)
