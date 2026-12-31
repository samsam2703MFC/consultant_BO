# Wysyłka i przyjęcie dostawy przez sklep : kontrakt

Jak ten ERP przekazuje dostawy systemowi sklepów (franczyza) i odczytuje przyjęcia. Dokument opisuje obecny kod ;
powstał na podstawie dokumentów ProductionApp (`shipment-wdt-sync.md`, `shipment-pallets.md`), dopasowany do naszego obiegu.
Schemat : migracje 280 (wersje i dostawy zbiorcze) oraz 284 (historia synchronizacji).

## Skąd wychodzi dostawa

| Miejsce | Co się dzieje |
| --- | --- |
| Wyślij dzień | WZ, CMR, WDT i różnice powstają razem ; zamówienia dnia przechodzą na „W transporcie”, a sklep dostaje jedną dostawę na WDT. Przy kilku zamówieniach tego dnia można odznaczyć te, które nie jadą : zostają otwarte, bez WDT, i pojadą z następnym. Dokumenty obejmują wszystko, co jest na paletach klienta. |
| Zamówienia › „Oznacz jako wysłane” lub „Archiwizuj… › Tak, wysłano” | Zamówienie sklepu musi mieć WDT : wychodzi cała dostawa tego WDT. Bez WDT zmiana jest odrzucana z wyjaśnieniem. Zamówienie klienta spoza sieci zmienia tylko status. |
| Zamówienia › „Wyślij z fakturą (bez WDT)…” | Jedno zamówienie i jedna wybrana zwykła faktura tego klienta. Faktura służy tylko jednej dostawie. Nie powstaje WZ, CMR ani WDT. |
| Archiwum zamówień › „Wyślij ponownie całą dostawę” | Czyta dokument jeszcze raz i zapisuje kolejną wersję tej samej dostawy, z tym samym składem zamówień. Możliwe do pierwszego przyjęcia. |
| Zamówienia › „Archiwizuj… › Nie” | Zamyka zamówienie u nas ; sklep nic nie dostaje. |

Status i wiadomość zapisują się w jednej transakcji. Nic nie wychodzi w trakcie zapisu : wiadomość czeka w kolejce
`webhook_outbox_shipments` (Stan wysyłek › Sklepy franczyzy (wysyłki)).

## Wiadomość o dostawie

`POST {adres sklepu}/webhooks/material-orders/shipment/sent`

Nagłówki : `X-Event-ID`, `X-Event-Type: shipment.sent`, `X-Shop-Uid`, `X-Signature` (HMAC-SHA256 z dokładnej treści,
kluczem sklepu zapisanym w danych klienta). Adres i klucz pochodzą z karty klienta, nigdy z kodu.

```json
{
  "shipment_key": "500",
  "wdt_number": "WDT/1/2026",
  "order_keys": ["ORD-1", "ORD-2"],
  "order_key": "ORD-1",
  "revision": 1,
  "sent_at": "2026-12-20T08:00:00+01:00",
  "expected_date": "2026-12-20",
  "carrier": {"name": "", "phone": "", "driver_phone": "", "regis_num": ""},
  "products": [
    {"line_key": "0", "pallet_id": "12", "sku": "42", "name": "Croissant", "quantity": 3, "pack_size": 8, "id_unit": 5, "price_net": "12.50"}
  ]
}
```

- `shipment_key` : numer wpisu wysyłki (`shipment_log.id`). Dostawa z fakturą : cyfra 9 i numer faktury uzupełniony zerami
  do 20 cyfr, `"document_type": "INVOICE"`, `pallet_id` puste, `wdt_number` = numer faktury.
- `order_keys` : zamówienia w dostawie (najwyżej 100) ; `order_key` to pierwsze z nich.
- `products` : wszystkie wiersze dokumentu, bez łączenia tego samego produktu. `quantity` w kartonach, `pack_size` w sztukach
  na karton, `price_net` za karton. Każdy wiersz WDT musi mieć numer palety.
- `expected_date` : przewidywana data wysyłki zamówienia. Brak CMR lub przewoźnika nie zatrzymuje dostawy (`carrier.name` = „Produkcja”).
- `revision` rośnie o 1 przy każdym świadomym ponowieniu. Ponowienie automatyczne wysyła dokładnie zapisaną treść, z tym samym
  `X-Event-ID`. Sklep ma pominąć wersję niższą od już zastosowanej.
- Zamówienia wysłane przed wprowadzeniem dostaw zbiorczych nie mają `shipment_key` : ich ponowienie niesie jedno `order_key` i `revision`.

Odpowiedź sklepu :

| Odpowiedź | Znaczenie |
| --- | --- |
| 2xx i `{"status":"acknowledged"}` albo `{"ok":true,"dup":true}` | przyjęte ; samo 2xx nie wystarcza |
| 409 i `"description": "ORDER_ALREADY_DELIVERED"` lub `"DELIVERY_LOCKED"` | sklep już przyjmuje towar : koniec prób, dostawa zablokowana także u nas |
| wszystko inne, brak połączenia | następna próba po 1 min, 5 min, 15 min, 1 h, 6 h ; po 6 próbach błąd widoczny w Stanie wysyłek |

## Etap zamówienia przed wysyłką

`POST {adres sklepu}/webhooks/material-orders/progress` z `{"order_key": "ORD-1", "status": "PREPARING"}` ; sklep odsyła
`{"ok": true}` z tym samym `order_key` i `status`. Etapy : `NEW`, `PREPARING`, `READY`.

„W przygotowaniu” wychodzi samo, gdy zamówienie jest na liście kompletacji. Etap można też wybrać ręcznie przy zamówieniu ;
wybór ręczny ma pierwszeństwo. U nas zapisuje się dopiero po potwierdzeniu sklepu.

## Odczyt przyjęcia

`POST {adres sklepu}/webhooks/material-orders/status` z `{"order_keys": [...]}` (najwyżej 50). Odpowiedź :
`{"ok": true, "orders": [{"order_key", "status", "status_at", "delivered_on", "delivery"}]}` ; statusy : `NEW`, `PREPARING`,
`READY`, `IN_TRANSIT`, `DELIVERED`, `CANCELLED`, `ARCHIVED`. Pytamy o pierwsze zamówienie dostawy, odpowiedź dotyczy całej grupy.

`delivery` (dostawa zbiorcza) : `shipment_key`, `wdt_number`, `status` (`IN_TRANSIT`, `PARTIALLY_RECEIVED`, `RECEIVED`,
`RECEIVED_WITH_ISSUES`), `received` i `total` w paletach, `locked`, `updated_at`, `notes` (między innymi `MISSING` i
`MISSING_RESOLVED` z numerem palety). Sprzeczne liczby lub starsze dane są odrzucane.

- Pierwsza przyjęta paleta blokuje dostawę : bez nowej wersji, edycji i usuwania zamówienia ani zmiany WDT.
- `DELIVERED` : status „Przyjęte przez sklep” i data przyjęcia. Zamówienia zakończone lub zarchiwizowane zachowują swój status.
- Paleta zgłoszona jako brakująca jest odczytywana do wyjaśnienia.

Między przyjęciem a odczytem ERP może jeszcze pokazywać „W transporcie” ; ostatnie słowo ma odpowiedź 409 sklepu.

## Uruchamianie

| Polecenie | Kiedy | Historia |
| --- | --- | --- |
| `php Bin/mail_dispatch.php` (e-maile i kolejka sklepów) | co 5 minut | `shipments_export` |
| `php Bin/shipments_retry.php` (sama kolejka sklepów) | ręcznie | `shipments_export` |
| `php Bin/shipments_retry.php --statuses` | co godzinę | `delivery_status_import` |
| `php Bin/shipments_retry.php --inspect` | ręcznie, tylko odczyt | — |
| `php Bin/shipments_retry.php --recover-reviewed-id=N` | ręcznie, po sprawdzeniu u sklepu | — |

Ostatnie przebiegi widać w Archiwum zamówień. Przy wyłączonym parametrze `system.auto_send` nic nie wychodzi i nic nie jest
odczytywane. Dwa procesy naraz nie wyślą tego samego wiersza : każdy jest wypożyczany na czas wysyłki. Kopia testowa bez kluczy
sklepów niczego nie wysyła. Nie zmieniaj ręcznie w bazie `shipment_revision`, `shipment_key`, dat przyjęcia ani kolejki.

## Testy

`tests/shipment_version_flow_test.php`, `tests/shipment_lease_test.php`, `tests/shipment_retry_test.php`,
`tests/order_list_shipping_test.php`, `tests/shipment_status_pull_test.php`, `tests/shipment_sync_runs_test.php`,
`tests/shipment_mail_test.php`. Bez połączenia ze sklepem ; blokady sprawdzane na lokalnej bazie MariaDB.
