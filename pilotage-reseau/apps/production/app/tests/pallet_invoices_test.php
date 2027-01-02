<?php
/**
 * Palety i faktury (/shipments/pallets) : faktura liczona raz, podwójna (ten sam klient, inny klient), kartony przeniesione na inną
 * paletę i policzone na obu, karton zeskanowany dwa razy, paleta podzielona na dwie faktury (nie podwójna), WDT zastąpiona (także
 * gdy jest w KSeF), bez faktury, inny klient, inna liczba i inne produkty, paleta usunięta, na fakturze a niewysłana, dzień minął,
 * pusta i przyszła paleta, pozycje bez palety (0) ; kafelki, filtry, szukanie w innych miesiącach, strony, CSV, daty w tekście
 * (cohabitation), migracja 312 dwa razy, strona i CSV przez kontroler.
 *
 * Baza erp_pallet_invoices_test : struktura z TFB_TEST_SOURCE_DB (erp), dane wymyślone, usuwana na końcu (PF_KEEP=1 : zostaje).
 */
declare(strict_types=1);
require_once __DIR__ . '/../public/vendor/autoload.php';
require_once __DIR__ . '/../App/Core/functions.php';

use App\Repositories\Shipping\PalletInvoiceRepository;
use App\Services\Shipping\PalletInvoiceCheck as Check;
use App\Services\Shipping\PalletInvoiceService;
use App\Services\Workshop\Migration\MigrationRunner;

$db = 'erp_pallet_invoices_test';
$source = preg_replace('/\W/', '', getenv('TFB_TEST_SOURCE_DB') ?: 'erp');
$pdo = new PDO(getenv('TFB_TEST_DSN') ?: 'mysql:unix_socket=/run/mysqld/mysqld.sock', getenv('TFB_TEST_USER') ?: 'root', getenv('TFB_TEST_PASS') ?: '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$pdo->exec("SET SESSION sql_mode = 'ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_DATE,NO_ZERO_IN_DATE'");
$pdo->exec("DROP DATABASE IF EXISTS {$db}"); $pdo->exec("CREATE DATABASE {$db} CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci"); $pdo->exec("USE {$db}");
foreach (['customer', 'palets_delivery', 'carton_pallet_connection', 'carton_stock', 'final_product', 'document_wdt', 'document_wdt_product', 'ksef_submission', 'n_wdt_superseded', 'shipment_log'] as $t) {
    $pdo->exec("CREATE TABLE {$t} LIKE {$source}.{$t}");
}
$fail = 0;
$check = function (bool $ok, string $label) use (&$fail) { echo ($ok ? 'ok   ' : 'FAIL ') . $label . "\n"; if (!$ok) $fail++; };

/** Wiersz z wartościami domyślnymi dla pozostałych kolumn obowiązkowych. */
$insert = function (string $table, array $row) use ($pdo) {
    static $cols = [];
    $cols[$table] ??= $pdo->query("SHOW COLUMNS FROM {$table}")->fetchAll();
    foreach ($cols[$table] as $c) {
        if (array_key_exists($c['Field'], $row) || $c['Null'] === 'YES' || $c['Default'] !== null || str_contains($c['Extra'], 'auto_increment')) continue;
        $row[$c['Field']] = preg_match('/int|decimal|double|float/', $c['Type']) ? 0 : (preg_match('/^(date|timestamp)/', $c['Type']) ? '2026-01-01' : (preg_match("/^enum\\('([^']*)/", $c['Type'], $m) ? $m[1] : ''));
    }
    $pdo->prepare("INSERT INTO {$table} (`" . implode('`,`', array_keys($row)) . '`) VALUES (' . implode(',', array_fill(0, count($row), '?')) . ')')->execute(array_values($row));
};
foreach ([1 => 'Sklep Przykład Namur', 2 => 'Sklep Przykład Gent', 3 => '=Hurtownia Przykład'] as $id => $name) $insert('customer', ['id' => $id, 'company' => $name]);
foreach ([1 => 'Croissant Przykład', 2 => 'Bagietka Przykład'] as $id => $name) $insert('final_product', ['id' => $id, 'name' => $name]);
$carton = 0;
$link = fn(int $pallet, int $id) => $insert('carton_pallet_connection', ['id_palet' => $pallet, 'id_carton' => $id]);
/** Paleta z kartonami (produkt → liczba) ; zwraca numery kartonów. */
$pallet = function (int $id, string $date, array $products, int $customer = 1, int $status = 3) use ($insert, $link, &$carton): array {
    $insert('palets_delivery', ['id_palet' => $id, 'delivery_date' => $date, 'status' => $status, 'id_customer' => $customer]);
    $ids = [];
    foreach ($products as $p => $n) for ($i = 0; $i < $n; $i++) { $insert('carton_stock', ['id_carton' => ++$carton, 'id_product' => $p]); $link($id, $carton); $ids[] = $carton; }
    return $ids;
};
/** WDT : paleta → produkt → kartony. */
$wdt = function (int $id, string $date, array $pallets, int $customer = 1, ?array $ksef = null) use ($insert) {
    $insert('document_wdt', ['id' => $id, 'doc_num' => '2026' . $id, 'id_customer' => $customer, 'consignee_name' => [1 => 'Sklep Przykład Namur', 2 => 'Sklep Przykład Gent', 3 => '=Hurtownia Przykład'][$customer],
        'established_date' => $date, 'shipping_date' => $date, 'invoiced_date' => $date]);
    $insert('shipment_log', ['shipment_date' => $date, 'id_customer' => $customer, 'id_wdt' => $id, 'insert_timestamp' => $date . ' 09:12:00']);
    foreach ($pallets as $p => $products) foreach ($products as $product => $n) {
        $insert('document_wdt_product', ['id_document_wdt' => $id, 'id_palette' => $p, 'id_product' => $product, 'name' => [1 => 'Croissant Przykład', 2 => 'Bagietka Przykład'][$product], 'quantity' => $n]);
    }
    if ($ksef) $insert('ksef_submission', ['id_document_wdt' => $id, 'id_shipment_log' => $id, 'status' => $ksef[0], 'environment' => $ksef[1]]);
};
$ok = ['accepted', 'production'];
$pallet(101, '2026-12-28', [1 => 3, 2 => 2]);                 // raz
$pallet(102, '2026-12-28', [1 => 4]);                         // dwie faktury, obie w KSeF
$pallet(103, '2026-12-28', [1 => 4], 1);                      // faktura na innego klienta
$pallet(104, '2026-12-28', [1 => 4]);                         // bez faktury
$pallet(105, '2026-12-28', [1 => 4]);                         // WDT zastąpiona i nowa
$moved = $pallet(106, '2026-12-28', [1 => 5]);                // 2 kartony przeniesione na 107, policzone na obu
$pallet(107, '2026-12-28', [1 => 1], 2);
foreach (array_slice($moved, 0, 2) as $c) $link(107, $c);
$pallet(108, '2026-12-28', [1 => 5, 2 => 1]);                 // 20 + 12 : podzielona, nie podwójna
$pallet(109, '2026-12-28', [1 => 10]);                        // na fakturze mniej
$pallet(110, '2026-12-28', [1 => 4]);                         // inny produkt, ta sama liczba
$pallet(111, '2026-12-28', []);                               // pusta
$pallet(112, '2026-12-28', [1 => 4], 1, 2);                   // na fakturze, a « gotowa »
$pallet(113, '2026-12-28', [1 => 4], 1, 2);                   // dzień minął, brak dokumentów
$pallet(114, '2027-01-20', [1 => 4], 1, 2);                   // przyszła
$twice = $pallet(115, '2026-12-28', [1 => 5]);                // jeden karton zeskanowany dwa razy na tej samej palecie
$link(115, $twice[0]);
$pallet(116, '2026-12-28', [1 => 4]);                         // zastąpiona i nowa, obie w prawdziwym KSeF
$pallet(117, '2026-12-28', [1 => 4]);                         // tylko na WDT zastąpionej (nowa jej nie ma)
$pallet(118, '2026-12-28', [1 => 4], 1);                      // podwójnie i na innego klienta
$pallet(119, '2026-11-10', [1 => 4]);                         // inny miesiąc, podwójnie
$moved = $pallet(120, '2026-12-28', [1 => 3]);                // karton przeniesiony, ale faktura 120 już go nie liczy
$pallet(121, '2026-12-28', [1 => 1]);
$link(121, $moved[0]);
$wdt(1, '2026-12-28', [101 => [1 => 3, 2 => 2], 102 => [1 => 4], 105 => [1 => 4], 106 => [1 => 5], 108 => [1 => 3, 2 => 1], 109 => [1 => 4], 110 => [2 => 4], 112 => [1 => 4],
    115 => [1 => 6], 118 => [1 => 4], 0 => [1 => 7], 999 => [1 => 2], 120 => [1 => 2], 121 => [1 => 2]], 1, $ok);
$wdt(2, '2026-12-29', [102 => [1 => 4], 108 => [1 => 2], 0 => [1 => 7]], 1, $ok);
$wdt(3, '2026-12-28', [103 => [1 => 4], 107 => [1 => 3], 118 => [1 => 4]], 2, ['accepted', 'test']);
$wdt(4, '2026-12-28', [105 => [1 => 4]], 1, $ok);
$pdo->exec('DELETE FROM document_wdt_product WHERE id_document_wdt = 1 AND id_palette = 105');
$wdt(5, '2026-12-28', [105 => [1 => 4]], 1, ['rejected', 'production']);
$wdt(6, '2026-12-28', [116 => [1 => 4], 117 => [1 => 4]], 1, $ok);
$wdt(7, '2026-12-28', [116 => [1 => 4]], 1, $ok);
$wdt(8, '2026-11-10', [119 => [1 => 4]]);
$wdt(9, '2026-11-11', [119 => [1 => 4]]);
foreach ([[4, 5], [6, 7]] as [$old, $new]) $insert('n_wdt_superseded', ['id_document_wdt' => $old, 'superseded_by' => $new, 'reason' => 'test']);

// --- Migracja 312, dwa przebiegi
$m = MigrationRunner::splitStatements((string) file_get_contents(__DIR__ . '/../migrations/tfb/312_wdt_product_pallet_index.sql'));
for ($k = 0; $k < 2; $k++) foreach ($m as $sql) $pdo->exec($sql);
$check((int) $pdo->query("SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = '{$db}' AND TABLE_NAME = 'document_wdt_product' AND COLUMN_NAME = 'id_palette'")->fetchColumn() === 1, 'migration 312 : un seul index, rejouable');

$service = new PalletInvoiceService(new PalletInvoiceRepository($pdo));
$today = '2027-01-02';
$d = $service->overview([], $today);
$row = function (int $id, ?array $from = null) use (&$d): ?array { foreach (($from ?? $d)['rows'] as $r) if ($r['id'] === $id) return $r; return null; };
$is = fn(int $id, array $flags, string $label, string $what) => $check(($r = $row($id)) !== null && $r['flags'] === $flags && $r['labels'][0]['text'] === $label, "P-{$id} {$what}" . ($r ? ' [' . implode(',', $r['flags']) . ' ' . $r['labels'][0]['text'] . ']' : ' [brak]'));

$check($d['period'] === '2026-12', 'otwiera się miesiąc ostatniej wysłanej palety');
$is(101, [], 'Zafakturowana raz', 'na jednej fakturze');
$is(102, ['double'], 'Zafakturowana podwójnie', 'na dwóch fakturach');
$check(str_contains(implode(' ', $row(102)['notes']), '4 kartony') && str_contains(implode(' ', $row(102)['notes']), 'faktura korygująca'), 'P-102 : 4 kartony za dużo, obie w KSeF → faktura korygująca');
$is(103, ['client'], 'Faktura na innego klienta', 'inny klient');
$check($row(103)['docs'][0]['ksef'] === 'przyjęta (test)' && !$row(103)['docs'][0]['in_ksef'], 'P-103 : KSeF testowy nie jest prawdziwą fakturą');
$is(104, ['none'], 'Bez faktury', 'wysłana bez faktury');
$is(105, [], 'Zafakturowana raz', 'WDT zastąpiona nie liczy się');
$check(count($row(105)['docs']) === 2 && str_contains(implode(' ', $row(105)['notes']), 'zastąpiona') && str_contains(implode(' ', $row(105)['notes']), 'to ona jest w KSeF') && $row(105)['docs'][1]['ksef_bad'], 'P-105 : stara WDT pokazana, uwaga o KSeF, nowa odrzucona na czerwono');
$is(106, ['double'], 'Te same kartony na dwóch paletach', 'kartony policzone też na P-107');
$check(str_contains(implode(' ', $row(106)['notes']), 'P-107, która ma swoją fakturę : 2 kartony'), 'P-106 : wskazuje P-107 i 2 kartony');
$is(107, [], 'Zafakturowana raz', 'paleta, na której kartony są teraz');
$is(108, [], 'Na kilku fakturach, bez powtórzeń', 'podzielona na dwie faktury');
$is(109, ['count'], 'Inna liczba kartonów', 'na fakturze 4 z 10');
$check(str_contains(implode(' ', $row(109)['notes']), 'brakuje 6 kartonów'), 'P-109 : brakuje 6 kartonów');
$is(110, ['count'], 'Inne produkty na fakturze', 'inny produkt');
$is(111, [], 'Pusta paleta', 'pusta nie jest błędem');
$is(112, ['check'], 'Na fakturze, a nie oznaczona jako wysłana', 'gotowa, a zafakturowana');
$is(113, ['check'], 'Dzień minął, brak dokumentów', 'dzień minął');
$is(115, ['count'], 'Inna liczba kartonów', 'karton zeskanowany dwa razy');
$is(116, ['double'], 'Zafakturowana podwójnie', 'zastąpiona i nowa, obie w KSeF');
$is(117, [], 'Zafakturowana raz', 'WDT zastąpiona w KSeF, nowa nie ma tej palety');
$is(118, ['double', 'client'], 'Zafakturowana podwójnie', 'podwójnie i inny klient');
$is(999, ['check'], 'Palety nie ma już w ERP', 'usunięta paleta na fakturze');
$is(120, [], 'Zafakturowana raz', 'karton przeniesiony przed fakturą');
$check($row(0) === null && $row(114) === null && $row(119) === null, 'bez palety 0, palety przyszłej i innego miesiąca');
$pdo->exec("UPDATE n_wdt_superseded SET superseded_by = 99 WHERE id_document_wdt = 6"); $pdo->exec("DELETE FROM ksef_submission WHERE id_document_wdt = 6");
$r = $row(117, $service->overview([], $today));
$check($r['flags'] === ['none'], 'P-117 : WDT zastąpiona poza KSeF, nowa bez palety → bez faktury');
$insert('ksef_submission', ['id_document_wdt' => 6, 'id_shipment_log' => 6, 'status' => 'accepted', 'environment' => 'production']); $pdo->exec("UPDATE n_wdt_superseded SET superseded_by = 7 WHERE id_document_wdt = 6");

// --- Kafelki, filtry, kolejność
$c = $d['counts'];
$check($c['all'] === count($d['rows']) && $c['all'] === 20 && $c['double'] === 4 && $c['none'] === 1 && $c['client'] === 2 && $c['count'] === 3 && $c['check'] === 3, 'kafelki : ' . json_encode($c));
$check($c['ok'] === count(array_filter($d['rows'], fn($r) => !$r['flags'])), 'kafelek « Bez uwag »');
$check(array_slice(array_column($d['rows'], 'rank'), 0, 4) === [0, 0, 0, 0] && array_column($d['rows'], 'rank') === (function ($x) { sort($x); return $x; })(array_column($d['rows'], 'rank')), 'najpierw podwójne');
foreach (['double' => 4, 'client' => 2, 'ok' => $c['ok']] as $k => $n) {
    $f = $service->overview(['show' => $k], $today);
    $check(count($f['rows']) === $n && $f['counts'] === $c, "filtr {$k} : {$n}, kafelki bez zmian");
}
$f = $service->overview(['customer' => '2'], $today);
$check(array_column($f['rows'], 'id') === [118, 103, 107], 'klient 2 : jego palety i palety na jego fakturach ' . json_encode(array_column($f['rows'], 'id')));
foreach (['P-119', '119', 'p 119', '20268'] as $q) {
    $f = $service->overview(['q' => $q], $today);
    $check(array_column($f['rows'], 'id') === [119] && $f['elsewhere'] === 1 && $f['counts']['double'] === 1, "szukanie « {$q} » : inny miesiąc");
}
$check(array_column($service->overview(['q' => '101'], $today)['rows'], 'id') === [101] && array_column($service->overview(['q' => 'P-114'], $today)['rows'], 'id') === [114], 'szukanie palety bez uwag i przyszłej');
$check(count($service->overview(['q' => 'gent'], $today)['rows']) === 3 && $service->overview(['q' => '%'], $today)['rows'] === [] && $service->overview(['q' => 'P-55555'], $today)['rows'] === [], 'szukanie klienta, znak %, nieznana paleta');
$check($service->overview(['period' => '2026'], $today)['counts']['double'] === 5, 'cały rok : pięć podwójnych');
$f = $service->overview(['period' => ['x'], 'customer' => ['y'], 'q' => ['z'], 'page' => '-4', 'show' => 'zzz'], $today);
$check($f['period'] === '2026-12' && $f['page'] === 1 && $f['show'] === 'all', 'błędne parametry bez skutku');

$check($service->overview(['q' => '2026'], $today)['rows'] === [] && count($service->overview(['q' => 'WDT 20267'], $today)['rows']) === 1 && count($service->overview(['q' => '0269'], $today)['rows']) === 1, 'numer faktury : cały albo jego końcówka, « 2026 » nie zwraca całego roku');

// --- CSV : wszystkie wiersze, formuły unieszkodliwione
for ($i = 0; $i < 230; $i++) $pallet(2000 + $i, '2026-10-05', [1 => 1], 3);
$f = $service->overview(['period' => '2026-10'], $today);
$last = $service->overview(['period' => '2026-10', 'page' => '9'], $today);
$check(count($f['rows']) === 100 && $f['total'] === 230 && $f['pages'] === 3 && count($last['rows']) === 30 && $last['page'] === 3, 'strony po 100');
$csv = $service->csv(['period' => '2026-10'], $today);
$lines = explode("\n", trim($csv['content']));
$check(count($lines) === 231 && str_starts_with($csv['content'], "\xEF\xBB\xBFPaleta;") && str_contains($lines[1], ";\"'=Hurtownia Przykład\";") && $csv['name'] === 'palety_i_faktury_2026-10.csv', 'CSV : 230 palet, BOM, bez formuły');

// --- Daty w tekście (cohabitation, przed 077)
$pdo->exec('ALTER TABLE document_wdt MODIFY established_date TEXT NULL, MODIFY shipping_date TEXT NULL');
$pdo->exec("UPDATE document_wdt SET shipping_date = '' WHERE id = 2"); $pdo->exec("UPDATE document_wdt SET established_date = CONCAT(established_date, ' 00:00:00')");
$t = $service->overview([], $today);
$check($t['counts'] === $c && $row(999, $t)['date'] === '2026-12-28', 'daty WDT w tekście : te same wyniki');

// --- Błąd bazy nie wygląda jak « zero podwójnych »
$pdo->exec('RENAME TABLE ksef_submission TO ksef_x');
try { $service->overview([], $today); $thrown = false; } catch (\PDOException) { $thrown = true; }
$check($thrown, 'błąd bazy jest błędem strony');
$pdo->exec('RENAME TABLE ksef_x TO ksef_submission');

// --- Reguła sama
$v = Check::verdict(['status' => 3, 'date' => '2026-12-01', 'customer_id' => 1], [], [1 => 2], [], [], $today);
$check($v['flags'] === ['none'] && Check::inKsef('accepted', 'test') === false && Check::inKsef('processing', 'production'), 'reguła : bez faktury, KSeF');

if (!getenv('PF_KEEP')) $pdo->exec("DROP DATABASE {$db}");
echo $fail ? "FAILED: {$fail}\n" : "ALL OK\n";
exit($fail ? 1 : 0);
