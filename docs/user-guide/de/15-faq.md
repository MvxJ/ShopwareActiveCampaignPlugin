# Häufige Fragen

**Funktioniert das Plugin mit Shopware SaaS?**
Nein. Es benötigt einen Nachrichten-Worker, geplante Aufgaben und eigene Datenbanktabellen, die nur
selbst gehostete Shops und Shopware PaaS bieten.

**Verlangsamt es mein Storefront oder den Checkout?**
Nein. Während eines Seitenaufrufs oder des Checkouts wird nichts an ActiveCampaign gesendet;
Änderungen werden in eine Warteschlange gestellt und vom Worker gesendet. Rule-Builder-Bedingungen
lesen nur gespeicherte Daten.

**Kann ich mehrere ActiveCampaign-Konten verbinden?**
Ja. Legen Sie pro Konto eine Verbindung an und weisen Sie die Verkaufskanäle zu. Ein Verkaufskanal
gehört zu einer Verbindung.

**Werden bestehende Kunden und Bestellungen importiert?**
Ja, mit einer vollständigen Synchronisierung (Tab *Synchronisation*) und *Historische Bestellungen
importieren*. Historische Bestellungen starten keine Automationen.

**Sendet das Plugin Double-Opt-In-Mails doppelt?**
Nein. Shopware sendet seine eigene Bestätigungsmail; das Plugin sendet nie eine zweite.

**Was passiert mit Tags, die ich in ActiveCampaign manuell hinzugefügt habe?**
Sie bleiben erhalten. Das Plugin entfernt nur Tags, die es selbst hinzugefügt hat.

**Löscht das Plugin etwas in ActiveCampaign?**
Nur das, wofür es eingerichtet ist: Kontakte gelöschter Kunden (Löschmodus), DeepData-Bestellungen
und -Kunden gelöschter Datensätze, seine Webhooks und die DeepData-Verbindung, wenn Sie eine
Verbindung löschen. Listen, Felder, Deals, Schemas und Tracking-Domains werden nie gelöscht.

**Werden personenbezogene Daten an den Plugin-Hersteller gesendet?**
Nein. Die Daten gehen direkt von Ihrem Shop an ActiveCampaign.

**Welche Sprachen unterstützt die Administration?**
Englisch, Deutsch und Polnisch.

Weiter: [Deinstallation](16-uninstall.md)
