# 0.7.0

* Geschäftsereignisse: Kundenregistrierung, Entscheidungen über Kundengruppen, Newsletter-Anmeldung, -Bestätigung und -Abmeldung, aufgegebene Bestellungen sowie Änderungen des Bestell-, Zahlungs- und Lieferstatus reihen die betroffenen Datensätze sofort und ohne doppelte Nachrichten in die Live-Spur ein, jedes Ereignis lässt sich pro Verbindung ausschalten, und die ActiveCampaign-IDs gelöschter Datensätze werden vor dem Löschen erfasst

# 0.6.0

* Entity-Indexer für Kontakte, Bestellungen und Produkte: geänderte Datensätze werden mit einer Nachricht pro tatsächlicher Änderung eingereiht, unveränderte Speichervorgänge, Entwürfe und deaktivierte Kanäle erzeugen keine, Importe und die Sync-API werden gebündelt über die Bulk-Spur indexiert, vollständige historische Synchronisierung mit `dal:refresh:index` und aus der Administration, Bestellstatistiken der Kunden für Payloads
* Datumswerte des Sync-Status werden unabhängig von der Zeitzone von PHP und Datenbank in UTC gespeichert

# 0.5.0

* Warteschlange und Sync-Engine: eigene Messenger-Transporte für Live- und Massen-Synchronisation, entprellte und zusammengefasste Änderungen, Payload-Builder und Writer pro Datensatztyp mit einem Event zum Ändern der Payloads, Wiederholungen mit Backoff per geplanter Aufgabe, Bulk-Import-Spur, Aufgaben zum Aktualisieren der Metadaten und zum Aufräumen sowie Entfernen wartender Nachrichten bei der Deinstallation

# 0.4.0

* Datenmodell der Synchronisation: Sync-Status pro Datensatz, Verbindung und ActiveCampaign-Objekt mit Änderungserkennung per Payload-Hash, Feld-, Listen- und Tag-Zuordnungen pro Verbindung sowie der Sync-Status von Kunden, Newsletter-Empfängern, Bestellungen und Produkten in der Admin-API

# 0.3.0

* ActiveCampaign-Verbindungen pro Verkaufskanal: mehrere Konten, verschlüsselte API-Schlüssel, Verbindungstest beim Speichern, DeepData-Verbindung, Modul-Schalter und Entfernen der ActiveCampaign-Daten beim Löschen

# 0.2.0

* ActiveCampaign-API-Client: v3 REST und Ecom GraphQL, gemeinsamer Rate Limiter, Wiederholungen, typisierte Fehler, maskiertes Logging und Verbindungstest

# 0.1.0

* Erstes Plugin-Grundgerüst: Lebenszyklus mit vollständiger Bereinigung bei der Deinstallation, Modul-Schalter, Statusseite und CI
