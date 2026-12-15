# Fehlerbehebung

| Symptom | Ursache | Lösung |
|---|---|---|
| „ActiveCampaign hat den API-Schlüssel abgelehnt“ beim Speichern | Falscher Schlüssel, oder der Schlüssel eines anderen Benutzers wurde widerrufen | Kopieren Sie den Schlüssel erneut aus *Settings > Developer* in ActiveCampaign |
| „Ungültige API-URL“ | Die Anwendungsadresse (`*.activehosted.com`) wurde eingegeben | Verwenden Sie die API-URL aus *Settings > Developer* (`https://<account>.api-us1.com`) |
| Verbindungsstatus *Ungültige Zugangsdaten* | ActiveCampaign hat den Schlüssel während der Synchronisation abgelehnt (401/403) | Geben Sie einen gültigen Schlüssel ein und testen Sie; die Synchronisation läuft automatisch weiter |
| Verbindungsstatus *API-Schlüssel nicht lesbar* | `APP_SECRET` oder `MVX_ACTIVE_CAMPAIGN_SECRET_KEY` hat sich geändert (Serverumzug, wiederhergestelltes Backup) | Geben Sie den API-Schlüssel erneut ein; halten Sie die Variable auf allen Servern identisch |
| Nichts erreicht ActiveCampaign, Datensätze bleiben *ausstehend* | Kein Nachrichten-Worker verarbeitet die Plugin-Warteschlangen | Starten Sie `messenger:consume ... activecampaign activecampaign_bulk` und `scheduled-task:run` ([Installation](01-installation.md#nachrichten-worker-und-geplante-aufgaben)) |
| Dashboard zeigt eine *Rate-Limit-Pause* | ActiveCampaign hat mit 429 geantwortet (5 Anfragen pro Sekunde und Konto) | Nichts zu tun: Das Plugin wartet und macht weiter. Große Importe dauern einfach länger |
| Datensätze *übersprungen* mit `no_consent` | Der Kontakt hat keine Newsletter-Einwilligung für eine Einwilligungsliste | Erwartet. Der Kunde muss sich anmelden (Double-Opt-In) |
| Datensätze *übersprungen* mit `erased` | Die Adresse wurde zuvor gelöscht | Erwartet. Sie wird nach einer neuen Registrierung oder Einwilligung wieder gesendet |
| Datensätze *fehlgeschlagen* mit 402 oder 403 bei DeepData, CRM oder Custom Objects | Der ActiveCampaign-Tarif enthält die Funktion nicht | Tarif upgraden oder Modul ausschalten; danach den Verbindungstest ausführen |
| Webhook-Karte warnt wegen der URL | Der Shop ist nicht über https auf Port 443 erreichbar | Setzen Sie *Basis-URL für Webhooks* auf die öffentliche https-Adresse |
| Webhook-Zustellungen werden abgelehnt (403 im Log) | Token erneuert oder URL durch einen Proxy geändert | Wählen Sie *Jetzt registrieren*; lassen Sie `POST /api/mvx-active-campaign/webhook/*` durch den Proxy |
| Admin-Login schlägt in einem Testshop nach der Installation fehl | Das `APP_SECRET` des Test-Images ist für Shopware 6.7 zu kurz | Setzen Sie ein 64 Zeichen langes `APP_SECRET` in `.env.local` (`openssl rand -hex 32`) |
| Tracking startet nicht | Cookie *ActiveCampaign* nicht akzeptiert, Site-Tracking-Konto-ID oder Event-Tracking-Schlüssel fehlt, Modul in der Verbindung aus | Akzeptieren Sie das Cookie im Storefront, prüfen Sie die Karte *Site- und Event-Tracking*, führen Sie die Tracking-Einrichtung aus |
| Eingebettetes Formular zeigt einen Platzhalter | Der Besucher hat das Cookie *ActiveCampaign-Formulare* nicht erlaubt | Erwartet. Verwenden Sie ein natives Formular, wenn es immer sichtbar sein muss |
| Geänderte Zuordnungen wirken sich nicht auf bestehende Kontakte aus | Kontakte werden nur gesendet, wenn sie sich ändern | Wählen Sie *Kontakte synchronisieren* auf der Zuordnungsseite |
| Rule-Builder-Bedingung trifft nicht zu | Noch keine gespeicherten ActiveCampaign-Daten für den Kunden, oder Webhooks aus | Schalten Sie die Webhooks ein; die Daten kommen nach der nächsten Anmeldung oder innerhalb einer Stunde |
| Tracking oder ein Formular-Element erscheint direkt nach der Einrichtung nicht | Ein Reverse Proxy oder CDN vor dem Shop liefert noch alte Seiten (den eigenen HTTP-Cache leert Shopware automatisch, wenn Sie die Plugin-Konfiguration oder eine Verbindung ändern) | Cache des Proxys oder CDN leeren; bleibt es so, den Cache unter *Einstellungen > Caches & Indizes* leeren |

Kommen Sie nicht weiter? Sehen Sie sich *Marketing > ActiveCampaign > Ereignisprotokoll* an, führen
Sie `bin/console mvx-active-campaign:status` aus und wenden Sie sich mit der Ausgabe an den Support
(sie enthält keine personenbezogenen Daten).

Weiter: [Häufige Fragen](15-faq.md)
