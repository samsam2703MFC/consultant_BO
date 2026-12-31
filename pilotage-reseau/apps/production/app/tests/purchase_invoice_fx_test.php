<?php
declare(strict_types=1);
/*
 * Faktury zakupowe w walucie i dostawa w dwóch częściach (lot « argent », migracja 303) :
 *  - faktura w EUR : cena surowca, przyjęcie na stan i porównania w zł po kursie NBP z dnia roboczego przed datą faktury ; kurs na
 *    fakturze i na ekranie ; suma linii w walucie dokumentu ; sumy osobno dla każdej waluty ;
 *  - brak kursu : ani ceny, ani stan (nigdy 1 : 1), komunikat ; po pojawieniu się kursu — zatwierdzenie działa ;
 *  - waluta odczytana z PDF / skanu do poprawienia, dopóki ceny i ilości nie zostały użyte ;
 *  - zamówienie 100 kg w dwóch dostawach po 50 kg : druga faktura też wchodzi na stan ; ilości przyjęte bez faktury (Dostawy) odjęte ;
 *  - zamówienie zamknięte : akceptacja dopiero po potwierdzeniu, wynik mówi, że nic nie weszło na stan ; podwójne kliknięcie : 409.
 *
 *   php tests/purchase_invoice_fx_test.php
 *
 * Baza fx_argent_purchase_test tworzona i usuwana ; KSeF i NBP symulowane, żadnego połączenia z siecią.
 */
require_once __DIR__ . '/../public/vendor/autoload.php';
require_once __DIR__ . '/../App/Core/functions.php';

use App\Core\Api\Workshop\ApiContext;
use App\Core\Api\Workshop\ApiException;
use App\Core\Api\Workshop\Translator;
use App\Repositories\Material\Price\MaterialPriceChangelogRepository;
use App\Services\Workshop\Migration\MigrationRunner;
use App\Services\Workshop\Supply\InvoiceService;

$checks = 0;
function ok(bool $condition, string $message): void
{
    global $checks;
    $checks++;
    if (!$condition) throw new RuntimeException('FAILED: ' . $message);
}
function refused(callable $fn, string $code, string $message): void
{
    try { $fn(); } catch (ApiException $e) { ok($e->errorCode() === $code, $message . ' (' . $e->errorCode() . ')'); return; }
    ok(false, $message . ' (brak błędu)');
}
$near = fn($a, float $b, float $tol = 0.001) => $a !== null && abs((float) $a - $b) < $tol;

$dsn = getenv('TFB_TEST_DSN') ?: 'mysql:unix_socket=/run/mysqld/mysqld.sock';
$source = getenv('TFB_TEST_SOURCE_DB') ?: 'erp';
$testDb = 'fx_argent_purchase_test';
try {
    $pdo = new PDO($dsn . ';charset=utf8mb4', getenv('TFB_TEST_USER') ?: 'root', getenv('TFB_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
} catch (PDOException $e) {
    echo "purchase_invoice_fx_test: SKIPPED (no database: {$e->getMessage()})\n";
    exit(0);
}
$pdo->exec("DROP DATABASE IF EXISTS {$testDb}");
$pdo->exec("CREATE DATABASE {$testDb} CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
try {
    // Struktury ERP (bez danych) ; tabele modułu atelier i n_fx_rate z migracji źródła testów.
    foreach ($pdo->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = '{$source}' AND TABLE_TYPE = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN) as $table) {
        $pdo->exec("CREATE TABLE {$testDb}.`{$table}` LIKE {$source}.`{$table}`");
    }
    $pdo->exec("USE {$testDb}");
    foreach ([1, 2] as $run) foreach (MigrationRunner::splitStatements(file_get_contents(__DIR__ . '/../migrations/tfb/303_purchase_invoice_fx.sql')) as $sql) $pdo->exec($sql);
    $pdo->exec("SET SESSION sql_mode = ''");
    $pdo->exec("INSERT INTO user (id, name, surname, displayed_name, email, phone, permission, login, password) VALUES (1, 'Ola', 'F', 'Ola F.', 'o@example.invalid', '1', 0, 'ola', 'x')");
    $pdo->exec("INSERT INTO unit (id, name) VALUES (1, 'g')");
    $pdo->exec("INSERT INTO supplier (id, name, email, is_active) VALUES (7, 'Beurrerie test', 'b@example.invalid', 1)");
    $pdo->exec("INSERT INTO raw_material (id, name, id_unit, price_per_unit, package_size_in_base_unit, id_current_supplier) VALUES
        (900, 'Masło 82 %', 1, 0, 1000, 7), (901, 'Mąka T-65', 1, 0.004, 1000, 7), (902, 'Masło suche', 1, 0.030, 1000, 7)");
    $pdo->exec("INSERT INTO n_prod_param (code, value) VALUES ('fx.nbp_api_url', 'https://nbp.example.invalid/api'), ('supply.invoice_auto_prices', '0')");
    $issue = date('Y-m-d', strtotime('-20 days'));
    $before = date('Y-m-d', strtotime('-21 days'));

    // NBP symulowany : tabela tylko w dniu $before (4,25) ; awaria na życzenie.
    $nbp = new class ($before) implements App\Services\Finances\Fx\NbpHttpClient {
        public bool $down = false;
        public int $calls = 0;
        public function __construct(private string $day) {}
        public function get(string $url): array
        {
            $this->calls++;
            if ($this->down) throw new RuntimeException('NBP niedostępny');
            [$to, $from] = [basename(explode('/?', $url)[0]), basename(dirname(explode('/?', $url)[0]))];
            if ($this->day < $from || $this->day > $to) return [404, 'Brak danych'];
            return [200, json_encode([['no' => '101/A/NBP/2026', 'effectiveDate' => $this->day, 'rates' => [['code' => 'EUR', 'mid' => 4.25]]]])];
        }
    };
    $docs = [];
    $builder = new DI\ContainerBuilder();
    $builder->addDefinitions([
        PDO::class => $pdo,
        App\Services\Finances\Fx\NbpHttpClient::class => $nbp,
        App\Services\Workshop\Supply\KsefInvoiceSource::class => new class ($docs) implements App\Services\Workshop\Supply\KsefInvoiceSource {
            public function __construct(private array &$docs) {}
            public function search(string $from, string $to): array { return []; }
            public function xml(string $ksefNumber): string { return $this->docs[$ksefNumber]; }
        },
        App\Services\Communication\SmtpTransport::class => new class implements App\Services\Communication\SmtpTransport {
            public function send(array $account, string $to, string $subject, string $body, string $messageId, array $attachments = [], ?string $footer = null): string { throw new RuntimeException('no e-mail in tests'); }
        },
    ]);
    $c = $builder->build();
    $svc = $c->get(InvoiceService::class);
    $ctx = new ApiContext('p1', new Translator('pl'), 1, [], ['prod.supply.write' => true, 'prod.supply.read' => true]);
    // Faktura KSeF : [numer, waluta, data, [[nazwa, jednostka, ilość, cena]]] ; każda linia przypisana (1 kg = 1000 g).
    $n = 0;
    $import = function (string $number, string $cur, string $date, array $lines, array $map) use (&$docs, &$n, $svc, $ctx) {
        $rows = '';
        $net = 0.0;
        foreach ($lines as $k => [$name, $q, $p]) {
            $net += $v = round($q * $p, 2);
            $rows .= '<FaWiersz><NrWierszaFa>' . ($k + 1) . "</NrWierszaFa><P_7>{$name}</P_7><P_8A>kg</P_8A><P_8B>{$q}</P_8B><P_9A>{$p}</P_9A><P_11>{$v}</P_11><P_12>0 WDT</P_12></FaWiersz>";
        }
        $ref = sprintf('KSEF-TEST-%04d', ++$n);
        $docs[$ref] = '<?xml version="1.0" encoding="UTF-8"?><Faktura xmlns="http://crd.gov.pl/wzor/2025/06/25/13775/">'
            . '<Podmiot1><DaneIdentyfikacyjne><NIP>5260250274</NIP><Nazwa>Beurrerie test</Nazwa></DaneIdentyfikacyjne></Podmiot1>'
            . '<Podmiot2><DaneIdentyfikacyjne><NIP>8971902620</NIP><Nazwa>ATELIER</Nazwa></DaneIdentyfikacyjne></Podmiot2>'
            . "<Fa><KodWaluty>{$cur}</KodWaluty><P_1>{$date}</P_1><P_2>{$number}</P_2><P_13_1>{$net}</P_13_1><P_15>{$net}</P_15>{$rows}</Fa></Faktura>";
        $res = $svc->ksefImport(['ksef_numbers' => [$ref]], $ctx);
        $id = (int) $res['imported'][0];
        $d = $svc->detail($id, $ctx);
        if (!$d['supplier']) $d = $svc->update($id, ['supplier_id' => 7], $ctx);
        foreach ($d['lines'] as $k => $l) if (!$l['material']) $d = $svc->mapLine($id, $l['id'], ['raw_material_id' => $map[$k], 'factor' => 1000], $ctx);
        return $d;
    };
    $receipts = fn(int $po) => $pdo->query("SELECT r.quantity, r.unit_price FROM n_po_receipt r JOIN n_po_line l ON l.id = r.id_po_line WHERE l.id_po = {$po} ORDER BY r.id")->fetchAll();
    $price = fn(int $id) => (float) $pdo->query("SELECT price_per_unit FROM raw_material WHERE id = {$id}")->fetchColumn();

    // --- MONEY-09 : 10 kg masła po 8 EUR, kurs 4,25 → 34 zł/kg ---------------------------------------------------------------
    $d = $import('EUR/1', 'EUR', $issue, [['BEURRE 82', 10, 8.0]], [900]);
    ok($near($d['fx']['rate'], 4.25) && $d['fx']['date'] === $before && $d['fx']['table'] === 'A 101/2026', 'kurs NBP z dnia przed datą faktury, z numerem tabeli');
    ok($near($d['lines'][0]['control']['price_base'], 0.034, 1e-6) && $d['lines'][0]['unit_price'] === 8.0 && $near($d['control']['lines_net'], 80.0) && !$d['control']['total_mismatch'], 'cena u nas 34 zł/kg ; dokument dalej w EUR');
    $res = $svc->process($d['id'], [], $ctx);
    ok($res['processed']['accepted'] && $res['processed']['stock'] && $near($price(900), 0.034, 1e-6), 'kartoteka : 34 zł/kg, nie 8');
    ok($near($receipts($res['order']['id'])[0]['unit_price'], 0.034, 1e-5), 'przyjęcie na stan po cenie w zł');
    $row = $pdo->query("SELECT fx_rate, fx_rate_date, stock_at FROM n_inv WHERE id = {$d['id']}")->fetch();
    ok($near($row['fx_rate'], 4.25) && $row['fx_rate_date'] === $before && $row['stock_at'] !== null, 'kurs i moment przyjęcia zapisane na fakturze');
    // Podwyżka w EUR ukryta wcześniej (8 < 30) : 34 zł/kg wobec 30 zł/kg = podwyżka do decyzji.
    $up = $import('EUR/2', 'EUR', $issue, [['BEURRE SEC', 10, 8.0]], [902]);
    ok($up['ready']['blockers'] === ['price_up'] && $near($up['price_ups'][0]['new_price'], 0.034, 1e-6), 'podwyżka w walucie widoczna');
    $val = $c->get(MaterialPriceChangelogRepository::class)->validatedPrices(900, date('Y-m-d', strtotime('-60 days')));
    ok(count($val) === 1 && $near($val[0]['price'], 0.034, 1e-6), 'zatwierdzone ceny w zł');
    ok($near($c->get(App\Repositories\Workshop\InvoicePriceImpactRepository::class)->lastInvoicePrice(900, 0)['price'], 0.034, 1e-6)
        && $near($c->get(App\Repositories\Workshop\PriceHistoryRepository::class)->invoicePoints([900], $issue)[0]['net'], 340.0), 'ostatnia faktura i historia cen w zł');

    // --- Brak kursu : nic nie zapisane ----------------------------------------------------------------------------------------
    $nbp->down = true;
    $old = date('Y-m-d', strtotime('-50 days'));
    $no = $import('EUR/3', 'EUR', $old, [['BEURRE 82', 5, 9.0]], [900]);
    ok($no['fx'] === null && $no['control']['no_fx_rate'] && in_array('no_fx_rate', $no['ready']['blockers'], true) && $no['lines'][0]['control']['price_base'] === null, 'brak kursu : blokada, bez ceny w zł');
    foreach (['process', 'importPrices'] as $m) refused(fn() => $svc->$m($no['id'], [], $ctx), 'INVOICE_NO_FX_RATE', $m . ' bez kursu');
    refused(fn() => $svc->receive($no['id'], $ctx), 'INVOICE_NO_FX_RATE', 'przyjęcie bez kursu');
    ok($near($price(900), 0.034, 1e-6) && $svc->detail($no['id'], $ctx)['status'] === 'open' && $svc->detail($no['id'], $ctx)['order'] === null, 'bez kursu : cena, stan i status bez zmian');
    $w = $svc->wizard($ctx);
    $wi = array_column($w['invoices'], null, 'id')[$no['id']];
    ok(!$wi['wizard_ready'] && $w['totals']['no_fx_rate'] === 1, 'kreator : faktura bez kursu nie jest gotowa');
    $k = $svc->list('open', $ctx)['kpi'];
    ok($k['open_net_by_currency'] === [['currency' => 'EUR', 'net' => 125.0]] && $k['open_net'] === 0.0, 'sumy osobno dla waluty');
    $pdo->exec("INSERT INTO n_fx_rate (currency, rate_date, mid, table_no, fetched_at) VALUES ('EUR', '" . date('Y-m-d', strtotime('-51 days')) . "', 4.0, '80/A/NBP/2026', NOW())");
    $pdo->exec("INSERT INTO n_fx_rate_day (day, has_table, table_no, checked_at) VALUES ('" . date('Y-m-d', strtotime('-51 days')) . "', 1, '80/A/NBP/2026', NOW())");
    $c2 = $builder->build();   // nowe żądanie
    $svc = $c2->get(InvoiceService::class);
    ok($near($svc->detail($no['id'], $ctx)['lines'][0]['control']['price_base'], 0.036, 1e-6), 'kurs się pojawił : cena w zł bez ponownego importu');

    // --- Waluta z PDF do poprawienia --------------------------------------------------------------------------------------------
    $pdo->exec("INSERT INTO n_inv (source, id_supplier, number, issue_date, currency, total_net, status, created_by) VALUES ('ocr', 7, 'SKAN/1', '{$issue}', 'PLN', 80, 'open', 1)");
    $scan = (int) $pdo->lastInsertId();
    $pdo->exec("INSERT INTO n_inv_line (id_inv, line_no, name, quantity, unit, unit_price, net_value, id_raw_material, factor) VALUES ({$scan}, 1, 'BEURRE 82', 10, 'kg', 8, 80, 900, 1000)");
    $s = $svc->update($scan, ['currency' => 'eur'], $ctx);
    ok($s['currency'] === 'EUR' && $near($s['fx']['rate'], 4.25) && $near($s['lines'][0]['control']['price_base'], 0.034, 1e-6), 'waluta skanu poprawiona : kurs i ceny przeliczone');
    refused(fn() => $svc->update($no['id'], ['currency' => 'PLN'], $ctx), 'INVOICE_LINES_READ_ONLY', 'waluta z KSeF nie do zmiany');
    $svc->process($scan, ['accept' => false, 'force' => true], $ctx);
    refused(fn() => $svc->update($scan, ['currency' => 'PLN'], $ctx), 'INVOICE_CURRENCY_USED', 'po zapisaniu cen waluta zostaje');
    refused(fn() => $svc->update($scan, ['po_id' => null], $ctx), 'INVOICE_STOCK_DONE', 'towar na stanie : zamówienia nie można odpiąć');
    ok($svc->process($scan, ['force' => true], $ctx)['processed']['stock_skipped'] === 'already_received' && count($receipts((int) $svc->detail($scan, $ctx)['order']['id'])) === 1, 'ponowne zatwierdzenie : bez drugiego przyjęcia');

    // --- MONEY-17 : zamówienie 100 kg, dwie dostawy po 50 kg -----------------------------------------------------------------
    $order = function (float $grams, string $status = 'sent') use ($pdo) {
        static $k = 0;
        $pdo->exec("INSERT INTO n_po (code, id_supplier, status, created_by) VALUES ('ZT-" . ++$k . "', 7, '{$status}', 1)");
        $po = (int) $pdo->lastInsertId();
        $pdo->exec("INSERT INTO n_po_line (id_po, id_raw_material, quantity, unit_price) VALUES ({$po}, 901, {$grams}, 0.004)");
        return $po;
    };
    $two = $order(100000);
    $line = (int) $pdo->query("SELECT id FROM n_po_line WHERE id_po = {$two}")->fetchColumn();
    $status = fn(int $po) => $pdo->query("SELECT status FROM n_po WHERE id = {$po}")->fetchColumn();
    $a = $import('M/1', 'PLN', $issue, [['FARINE T65', 50, 4.0]], [901]);
    $a = $svc->update($a['id'], ['po_id' => $two], $ctx);
    $ra = $svc->process($a['id'], ['force' => true], $ctx);
    ok($ra['processed']['stock'] && array_sum(array_column($receipts($two), 'quantity')) == 50000.0 && $status($two) === 'partial', 'pierwsza faktura : 50 kg');
    $b = $import('M/2', 'PLN', $issue, [['FARINE T65', 50, 4.0]], [901]);
    $b = $svc->update($b['id'], ['po_id' => $two], $ctx);
    ok($b['lines'][0]['control']['flags'] === [] && $near($b['lines'][0]['control']['invoiced_before'], 50000) && $b['ready']['ok'], 'druga faktura : zgodna z resztą zamówienia, bez uwag');
    $rb = $svc->process($b['id'], [], $ctx);
    ok($rb['processed']['stock'] && array_sum(array_column($receipts($two), 'quantity')) == 100000.0 && $status($two) === 'received', 'druga faktura : stan 100 kg, zamówienie przyjęte');
    refused(fn() => $svc->process($b['id'], ['force' => true], $ctx), 'INVOICE_CLOSED', 'drugie kliknięcie : nic nie dodane');
    ok(count($receipts($two)) === 2, 'dwa przyjęcia, nie trzy');
    // Trzecia faktura do pełnego zamówienia : uwaga, potwierdzenie, wynik mówi, że nic nie weszło na stan.
    $x = $import('M/3', 'PLN', $issue, [['FARINE T65', 20, 4.0]], [901]);
    $x = $svc->update($x['id'], ['po_id' => $two], $ctx);
    ok(in_array('order_closed', $x['ready']['warnings'], true) && in_array('qty_over_ordered', $x['lines'][0]['control']['flags'], true), 'zamówienie zamknięte : ostrzeżenie');
    refused(fn() => $svc->process($x['id'], [], $ctx), 'INVOICE_NEEDS_CONFIRMATION', 'bez potwierdzenia nie ma akceptacji');
    ok($svc->process($x['id'], ['force' => true], $ctx)['processed']['stock_skipped'] === 'order_closed', 'po potwierdzeniu : « nic nie weszło na stan »');
    // Dostawa przyjęta najpierw na hali (bez faktury) : faktura jej nie dolicza ; następna już tak.
    $hall = $order(100000);
    $hl = (int) $pdo->query("SELECT id FROM n_po_line WHERE id_po = {$hall}")->fetchColumn();
    $c2->get(App\Services\Workshop\Supply\SupplyService::class)->receive($hall, ['received_on' => $issue, 'lines' => [['id' => $hl, 'quantity' => 50000]]], $ctx);
    foreach ([['H/1', 'already_received', 50000.0], ['H/2', null, 100000.0]] as [$no2, $skip, $total]) {
        $h = $import($no2, 'PLN', $issue, [['FARINE T65', 50, 4.0]], [901]);
        $svc->update($h['id'], ['po_id' => $hall], $ctx);
        $r = $svc->process($h['id'], ['force' => true], $ctx)['processed'];
        ok($r['stock_skipped'] === $skip && $r['accepted'] && array_sum(array_column($receipts($hall), 'quantity')) == $total, $no2 . ' : stan ' . $total);
    }
} finally {
    $pdo->exec("DROP DATABASE IF EXISTS {$testDb}");
}
echo "purchase_invoice_fx_test: OK ({$checks} checks)\n";
