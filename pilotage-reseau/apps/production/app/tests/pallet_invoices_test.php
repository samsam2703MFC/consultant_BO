<?php
/**
 * Palety i faktury (/shipments/pallets) : faktura liczona raz, podwójna (ten sam klient, inny klient), kartony przeniesione na inną
 * paletę i policzone na obu, karton zeskanowany dwa razy, ten sam produkt na dwóch fakturach bez nadmiaru (do sprawdzenia), różne produkty na dwóch fakturach (dobrze), numer KSeF innej faktury, KSeF « do sprawdzenia »,
 * łańcuch zastąpień, karton na trzeciej palecie, WDT zastąpiona (także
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
// Stan « uncertain » z migracji 298 (baza źródłowa może jej jeszcze nie mieć).
$pdo->exec("ALTER TABLE ksef_submission MODIFY status ENUM('ready','submitted','processing','accepted','rejected','failed','uncertain') NOT NULL DEFAULT 'ready'");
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
$pallet(108, '2026-12-28', [1 => 5, 2 => 1]);                 // ten sam produkt na dwóch WDT, razem tyle co na palecie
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
$is(105, ['check'], 'W KSeF jest stara faktura', 'zastąpiona WDT jest w KSeF, więc to ona się liczy');
$check(count($row(105)['docs']) === 2 && $row(105)['docs'][0]['active'] && !$row(105)['docs'][1]['active'] && preg_match('/W KSeF jest stara faktura, a tej, która ją zastąpiła, tam nie ma : WDT \d+/u', implode(' ', $row(105)['notes'])) === 1 && $row(105)['docs'][1]['ksef_bad'], 'P-105 : liczy się stara WDT z KSeF, uwaga wskazuje nową, nowa odrzucona na czerwono');
$is(106, ['double'], 'Te same kartony na dwóch paletach', 'kartony policzone też na P-107');
$check(str_contains(implode(' ', $row(106)['notes']), 'na fakturze palety P-107 : 2 kartony'), 'P-106 : wskazuje P-107 i 2 kartony');
$is(107, [], 'Zafakturowana raz', 'paleta, na której kartony są teraz');
$is(108, ['check'], 'Ta sama paleta na dwóch fakturach', 'ten sam produkt na dwóch fakturach, bez nadmiaru');
$is(109, ['count'], 'Inna liczba kartonów', 'na fakturze 4 z 10');
$check(str_contains(implode(' ', $row(109)['notes']), 'za mało o 6 kartonów'), 'P-109 : za mało o 6 kartonów');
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
$check($c['all'] === count($d['rows']) && $c['all'] === 20 && $c['double'] === 4 && $c['none'] === 1 && $c['client'] === 2 && $c['count'] === 3 && $c['check'] === 5, 'kafelki : ' . json_encode($c));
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

// --- Uwagi z relecture : KSeF, łańcuchy, trzecia paleta, filtry
foreach (['document_wdt', 'document_wdt_product', 'ksef_submission', 'n_wdt_superseded', 'shipment_log', 'palets_delivery', 'carton_pallet_connection', 'carton_stock'] as $t) $pdo->exec("DELETE FROM {$t}");
$day = '2026-12-10';
$number = fn(int $id, string $n) => $pdo->exec("UPDATE ksef_submission SET ksef_number = '{$n}' WHERE id_document_wdt = {$id}");
// Ten sam numer KSeF : zastąpiona para (301) i dwa wyjazdy tygodnia (302, 303)
$pallet(301, $day, [1 => 4]); $pallet(302, $day, [1 => 4]); $pallet(303, $day, [1 => 4]);
$wdt(31, $day, [301 => [1 => 4]], 1, $ok); $wdt(32, $day, [301 => [1 => 4]], 1, $ok); $number(31, 'N-1'); $number(32, 'N-1');
$insert('n_wdt_superseded', ['id_document_wdt' => 31, 'superseded_by' => 32, 'reason' => 'test']);
$wdt(33, $day, [302 => [1 => 4]], 1, $ok); $wdt(34, $day, [303 => [1 => 4]], 1, $ok); $number(33, 'N-2'); $number(34, 'N-2');
// « Do sprawdzenia » w KSeF : zastąpiona (304), nowa bez palety (305), zwykła podwójna (306)
$unsure = ['uncertain', 'production'];
foreach ([304, 305, 306, 307, 308] as $p) $pallet($p, $day, [1 => 4]);
$wdt(35, $day, [304 => [1 => 4], 305 => [1 => 4]], 1, $unsure); $wdt(36, $day, [304 => [1 => 4]], 1, $ok);
$insert('n_wdt_superseded', ['id_document_wdt' => 35, 'superseded_by' => 36, 'reason' => 'test']);
$wdt(37, $day, [306 => [1 => 4]], 1, $unsure); $wdt(38, $day, [306 => [1 => 4]], 1, $ok);
// Łańcuch A → B → C : A i C w KSeF (307) ; jedna w KSeF, druga nie wysłana (308)
$wdt(39, $day, [307 => [1 => 4]], 1, $ok); $wdt(40, $day, [307 => [1 => 4]], 1, ['rejected', 'production']); $wdt(41, $day, [307 => [1 => 4]], 1, $ok);
foreach ([[39, 40], [40, 41]] as [$old, $new]) $insert('n_wdt_superseded', ['id_document_wdt' => $old, 'superseded_by' => $new, 'reason' => 'test']);
$wdt(42, $day, [308 => [1 => 4]], 1, $ok); $wdt(43, $day, [308 => [1 => 4]]);
// Kartony na trzeciej palecie (309, 310, 311) ; dwa produkty, każdy na swojej fakturze (312)
$two = array_slice($pallet(309, $day, [1 => 5]), 0, 2);
$pallet(310, $day, [1 => 5]); $pallet(311, '2027-01-20', [1 => 1], 1, 1);
foreach ([310, 311] as $p) foreach ($two as $x) $link($p, $x);
$wdt(44, $day, [309 => [1 => 5]], 1, $ok); $wdt(45, $day, [310 => [1 => 7]], 1, $ok);
$pallet(312, $day, [1 => 2, 2 => 3]); $wdt(46, $day, [312 => [1 => 2]], 1, $ok); $wdt(47, $day, [312 => [2 => 3]], 1, $ok);
$service = new PalletInvoiceService(new PalletInvoiceRepository($pdo));
$d = $service->overview(['period' => '2026-12'], $today);
$note = fn(int $id): string => implode(' ', $row($id)['notes'] ?? []);
$is(301, ['check'], 'W KSeF jest stara faktura', 'zastąpiona para z tym samym numerem KSeF : jedna faktura, nie dwie');
$check(!str_contains($note(301), 'korygująca') && str_contains($note(301), 'nosi numer KSeF innej faktury (WDT 202631 z 10.12.2026)'), 'P-301 : bez faktury korygującej, wskazuje właściciela numeru');
$is(302, [], 'Zafakturowana raz', 'pierwsza z tym numerem KSeF');
$is(303, ['check'], 'Faktury nie ma w KSeF', 'druga z tym samym numerem KSeF');
$check($row(303)['docs'][0]['ksef'] === 'nie ma jej w KSeF' && $row(303)['docs'][0]['ksef_bad'], 'P-303 : KSeF na czerwono');
$is(304, ['double'], 'Zafakturowana podwójnie', 'zastąpiona « do sprawdzenia » i nowa przyjęta');
$is(305, [], 'Zafakturowana raz', 'tylko na WDT « do sprawdzenia » : nie « bez faktury »');
$check(str_contains($note(305), 'Nie wiadomo, czy KSeF przyjął'), 'P-305 : uwaga « nie wiadomo »');
$check($row(306)['flags'] === ['double'] && str_contains($note(306), 'Nie wiadomo, czy KSeF przyjął : WDT 202637') && str_contains($note(306), 'Jeśli KSeF przyjmie więcej niż jedną') && !str_contains($note(306), 'Nie wysyłaj'), 'P-306 : najpierw sprawdzić w KSeF');
$is(307, ['double'], 'Zafakturowana podwójnie', 'łańcuch zastąpień, pierwsza i ostatnia w KSeF');
$check(str_contains($note(308), 'Już w KSeF : WDT 202642') && str_contains($note(308), 'Nie wysyłaj do KSeF : WDT 202643'), 'P-308 : która zostaje, której nie wysyłać');
foreach ([309 => 310, 310 => 309] as $a => $b) $check($row($a)['flags'] === ['double'] && str_contains($note($a), "palety P-{$b} : 2 kartony"), "P-{$a} : te same kartony na fakturze P-{$b}, choć są już na trzeciej palecie");
$is(312, [], 'Na kilku fakturach, bez powtórzeń', 'każdy produkt na swojej fakturze');
$f = $service->overview(['q' => 'P-302', 'show' => 'double', 'period' => '2026-12'], $today);
$check($f['rows'] === [] && $f['hidden'] === 1, 'szukana paleta ukryta filtrem : strona to mówi');
$pallet(2638, $day, [1 => 1]);
$check(array_column($service->overview(['q' => 'P-2638'], $today)['rows'], 'id') === [2638] && array_column($service->overview(['q' => '2638'], $today)['rows'], 'id') === [2638, 306], '« P-2638 » tylko paleta ; « 2638 » paleta na początku, potem faktura');
$check($service->overview(['q' => 'P-311', 'period' => '2027-01'], $today)['elsewhere'] === 0 && $service->overview(['q' => 'P-302', 'period' => '2027-01'], $today)['elsewhere'] === 1, '« z innych miesięcy » tylko dla innych miesięcy');
$insert('customer', ['id' => 4, 'company' => 'Łódź Przykład']); $insert('customer', ['id' => 5, 'company' => 'Zebra Przykład']); $insert('customer', ['id' => 6, 'company' => 'lis Przykład']);
foreach ([5, 4, 6] as $x) $pallet(320 + $x, '2026-08-03', [1 => 1], $x);
$f = $service->overview(['period' => '2026-08'], $today);
$check(array_values($f['customers']) === ['lis Przykład', 'Łódź Przykład', 'Zebra Przykład'], 'klienci po polsku : ' . implode(', ', $f['customers']));
$f = $service->overview(['period' => '2026-12', 'customer' => '4'], $today);
$check($f['customer'] === 4 && $f['customers'][4] === 'Łódź Przykład' && $f['rows'] === [] && $f['hidden'] === 0 && $service->overview(['customer' => '999'], $today)['customer'] === 0, 'wybrany klient zostaje na liście bez palet w miesiącu ; nieznany klient pominięty');

// --- Druga relecture : łańcuchy, trzy faktury, bliźniacze numery, kartony przeniesione po fakturze
$chain = function (array $pairs) use ($insert) { foreach ($pairs as [$old, $new]) $insert('n_wdt_superseded', ['id_document_wdt' => $old, 'superseded_by' => $new, 'reason' => 'test']); };
$no = ['rejected', 'production'];
foreach ([401, 402, 403, 404, 405, 406, 407] as $p) $pallet($p, $day, [1 => 4]);
$wdt(51, $day, [401 => [1 => 4]], 1, $ok); $wdt(52, $day, [401 => [1 => 4]], 1, $ok); $wdt(53, $day, [401 => [1 => 4]]); $chain([[51, 52], [52, 53]]);
$wdt(54, $day, [402 => [1 => 4]], 1, $ok); $wdt(55, $day, [402 => [1 => 4]], 1, $no); $wdt(56, $day, [1 => [1 => 1]]); $chain([[54, 55], [55, 56]]);
$wdt(57, $day, [403 => [1 => 4]], 1, $ok); $wdt(58, $day, [403 => [1 => 4]], 1, $ok); $wdt(59, $day, [403 => [1 => 4]]);
$wdt(60, $day, [404 => [1 => 4]], 1, $ok); $wdt(61, $day, [404 => [1 => 4]]); $wdt(62, $day, [404 => [1 => 4]]); $chain([[60, 61]]);
$wdt(63, $day, [405 => [1 => 4]], 1, $ok); $wdt(64, $day, [405 => [1 => 4]]); $pdo->exec("UPDATE document_wdt SET doc_num = '20269999' WHERE id IN (63, 64)");
$wdt(65, $day, [406 => [1 => 4]], 1, ['submitted', 'production']); $wdt(66, $day, [406 => [1 => 4]]); $chain([[65, 66]]);
$wdt(67, $day, [407 => [1 => 4]], 1, $ok); $wdt(68, $day, [407 => [1 => 4]], 1, ['processing', 'production']);
$pallet(408, $day, [1 => 2, 2 => 2]); $wdt(69, $day, [408 => [1 => 2]], 1, $ok); $wdt(70, $day, [408 => [2 => 2]], 1, $ok); $wdt(71, $day, [408 => [1 => 2, 2 => 2]]);
$late = array_slice($pallet(409, $day, [1 => 10]), 0, 2); $pallet(410, $day, [1 => 10]); foreach ($late as $x) $link(410, $x);
$wdt(72, $day, [409 => [1 => 10], 410 => [1 => 10]], 1, $ok);
$service = new PalletInvoiceService(new PalletInvoiceRepository($pdo));
$d = $service->overview(['period' => '2026-12'], $today);
$active = fn(int $id): array => array_column(array_filter($row($id)['docs'], fn($x) => $x['active']), 'id');
$check($row(401)['flags'] === ['double', 'check'] && $active(401) === [51, 52] && str_contains($note(401), 'Nie wysyłaj do KSeF : WDT 202653') && str_contains($note(401), 'nie można usunąć'), 'P-401 : łańcuch, dwie pierwsze w KSeF → korekta, trzeciej nie wysyłać');
$check($row(402)['flags'] === [] && $active(402) === [54], 'P-402 : jedyna prawdziwa faktura to pierwsza z łańcucha, nie « bez faktury »');
$check($active(403) === [57, 58, 59] && str_contains($note(403), 'Już w KSeF : WDT 202657') && str_contains($note(403), 'Nie wysyłaj do KSeF : WDT 202659'), 'P-403 : trzy faktury, trzeciej nie wysyłać');
$check($active(404) === [60, 62] && preg_match('/Nie wysyłaj do KSeF : WDT 202661 .*WDT 202662/', $note(404)) === 1, 'P-404 : zastąpiona w KSeF i osobna faktura, obu nowych nie wysyłać');
$check(str_contains($note(405), 'Już w KSeF : WDT 20269999 z 10.12.2026 (ERP 63)') && str_contains($note(405), '(ERP 64)') && $row(405)['docs'][0]['title'] === 'WDT 20269999 (ERP 63)', 'P-405 : ten sam numer i dzień, nazwy się różnią');
$is(406, ['check'], 'Stara faktura może być w KSeF', 'stara czeka na odpowiedź KSeF');
$check(str_contains($note(407), 'Czeka na odpowiedź KSeF : WDT 202668') && str_contains($note(407), 'Jeśli KSeF przyjmie więcej niż jedną'), 'P-407 : korekta dopiero po odpowiedzi KSeF');
$check($row(408)['flags'] === ['double'] && !str_contains($note(408), 'nie można usunąć') && str_contains($note(408), 'Nie wysyłaj do KSeF : WDT 202671'), 'P-408 : w KSeF nic nie jest podwójne, wystarczy nie wysyłać trzeciej');
$check($row(409)['flags'] === ['count'] && $row(410)['flags'] === ['count'], 'P-409, P-410 : kartony przeniesione po fakturze to nie podwójna faktura');
$pallet(264, $day, [1 => 1], 2); $f = $service->overview(['q' => '264', 'customer' => '1'], $today); $g = $service->overview(['q' => '264'], $today);
$check($f['exact_hidden'] && !$f['hidden'] === (bool) $f['rows'] && !$g['exact_hidden'] && $g['rows'][0]['id'] === 264, 'szukana paleta ukryta filtrem, choć pasują inne');

// --- Reguła sama
$v = Check::verdict(['status' => 3, 'date' => '2026-12-01', 'customer_id' => 1], [], [1 => 2], [], $today);
$check($v['flags'] === ['none'] && Check::inKsef('accepted', 'test') === false && Check::inKsef('processing', 'production'), 'reguła : bez faktury, KSeF');

if (!getenv('PF_KEEP')) $pdo->exec("DROP DATABASE {$db}");
echo $fail ? "FAILED: {$fail}\n" : "ALL OK\n";
exit($fail ? 1 : 0);
