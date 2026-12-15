# Monitorowanie

> **Ścieżka w panelu**: *Marketing > ActiveCampaign* (pulpit, *Rekordy synchronizacji*, *Dziennik zdarzeń*)

![sync records](../img/06-sync-records.png)

## Status synchronizacji

Każdy rekord ma status: **oczekujące** (w kolejce), **zsynchronizowane**, **błędne** (ponawiane po
1 min, 5 min, 30 min, 2 h i 12 h), **porzucone** (po sześciu błędach lub błędzie walidacji) albo
**pominięte** (celowo, na przykład brak zgody lub wyłączony moduł). Rekordy błędne i porzucone można
ponowić z pulpitu lub z *Rekordy synchronizacji*.

## Alerty o awariach

Gdy połączenie nie działa dłużej niż *healthAlertMinutes* (konfiguracja wtyczki *Diagnostyka*,
domyślnie 30 minut, 0 = wyłączone), panel administracyjny wyświetla powiadomienie i zapisywany jest
krytyczny wpis w logu; drugie powiadomienie pojawia się, gdy połączenie znów działa. Twój hosting może
przekierować krytyczny wpis w logu na e-mail, patrz
[dokumentacja dla programistów](../../developer/cli.md#logging-and-monitoring) (po angielsku).

## Wiersz poleceń i narzędzia do monitorowania

```bash
bin/console mvx-active-campaign:status        # connections, sync counts, queues
bin/console mvx-active-campaign:health        # exit code 0 OK, 1 WARNING, 2 CRITICAL, 3 UNKNOWN
bin/console mvx-active-campaign:sync:retry-failed
bin/console mvx-active-campaign:sync:full --connection=<id>
```

`health` współpracuje z Nagiosem, Icingą lub cronem; monitory dostępności mogą wywoływać
`GET /api/_action/mvx-active-campaign/health` (HTTP 503 w stanie krytycznym). Wszystkie polecenia są
opisane w [dokumentacji poleceń](../../developer/cli.md) (po angielsku).

Dalej: [Rozwiązywanie problemów](14-troubleshooting.md)
