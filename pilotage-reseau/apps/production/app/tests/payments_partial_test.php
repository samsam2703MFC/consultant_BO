<?php
declare(strict_types=1);
/*
 * Płatności dnia : jedna wpłata = jeden wiersz (migracja 302), proforma opłacona dopiero, gdy wpłaty pokrywają jej kwotę ;
 * saldo w przypomnieniach, Płynności, potwierdzeniach wpłat i na liście zamówień ; jedna reguła « po terminie ».
 *   php -d auto_prepend_file=<autoload> tests/payments_partial_test.php
 * Baza jednorazowa (struktura z TFB_TEST_SOURCE_DB) ; żaden e-mail ani SMS nie wychodzi.
 */
require_once __DIR__ . '/../public/vendor/autoload.php';
defined('ROOT') || define('ROOT', 'https://erp.test');

use App\Exceptions\CustomException;
use App\Repositories\Finances\LiquidityCheckRepository;
use App\Repositories\Document\Proforma\ProformaRepository;
use App\Services\Client\Order\OrderPaymentService;
use App\Services\Communication\ProformaEmailContextService;
use App\Services\Document\ProformaPaidService;
use App\Services\Finances\PaymentsDayService;
use App\Services\Finances\PaymentTerms;

$fail = 0;
$check = function (bool $ok, string $label) use (&$fail): void { echo ($ok ? 'ok   ' : 'FAIL ') . $label . "\n"; if (!$ok) $fail++; };
$refused = function (callable $f, int $code, string $label) use ($check): void {
    try { $f(); $check(false, $label . ' : nie odmówiono'); } catch (CustomException $e) { $check($e->getCode() === $code, $label . ' → ' . $e->getMessage()); }
};

$source = getenv('TFB_TEST_SOURCE_DB') ?: 'erp_tfb_test';
$db = 'fx_argent_payments_test';
try {
    $pdo = new PDO((getenv('TFB_TEST_DSN') ?: 'mysql:unix_socket=/run/mysqld/mysqld.sock') . ';charset=utf8mb4', getenv('TFB_TEST_USER') ?: 'root', getenv('TFB_TEST_PASS') ?: '',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
} catch (PDOException $e) {
    echo "payments_partial_test: PARTIAL (bez bazy : {$e->getMessage()})\n";
    exit(0);
}
$pdo->exec("DROP DATABASE IF EXISTS {$db}");
$pdo->exec("CREATE DATABASE {$db} CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
try {
    foreach ($pdo->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = " . $pdo->quote($source) . " AND TABLE_TYPE = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN) as $t) {
        $pdo->exec("CREATE TABLE {$db}.`{$t}` LIKE {$source}.`{$t}`");
    }
    $pdo->exec("USE {$db}");
    $pdo->exec("SET SESSION sql_mode = ''");
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');

    // --- Migracja 302 na tabeli sprzed zmiany : wiersze bez zmian, wiele wpłat na proformę, rejouable
    $pdo->exec('DROP TABLE n_proforma_payment');
    $old149 = (string) file_get_contents(__DIR__ . '/../migrations/tfb/149_lot4_wizards.sql');
    preg_match('/CREATE TABLE IF NOT EXISTS n_proforma_payment \(.*?;/s', $old149, $m);
    $pdo->exec($m[0]);
    $pdo->exec("INSERT INTO n_proforma_payment (id_proforma, paid_on, amount, recorded_by, recorded_at) VALUES (90, '2026-01-02', 50, 3, '2026-01-02 09:00:00')");
    $migration = (string) file_get_contents(__DIR__ . '/../migrations/tfb/302_proforma_payments_rows.sql');
    foreach ([1, 2] as $run) foreach (App\Services\Workshop\Migration\MigrationRunner::splitStatements($migration) as $sql) $pdo->exec($sql);
    $r = $pdo->query('SELECT * FROM n_proforma_payment')->fetchAll();
    $check(count($r) === 1 && $r[0]['amount'] === '50.00' && $r[0]['recorded_at'] === '2026-01-02 09:00:00' && $r[0]['cancelled_at'] === null, 'migracja 302 : istniejąca wpłata bez zmian, dwa przebiegi');

    $today = date('Y-m-d');
    $ago = fn(int $n) => date('Y-m-d', strtotime("-{$n} days"));
    $pdo->exec("INSERT INTO customer (id, company, payment_termin, default_currency, communication_lang, email_accountant, active) VALUES
        (1, 'Sklep A', 30, 'EUR', 'pl', 'a@example.invalid', 1), (2, 'Sklep B', NULL, 'EUR', 'fr', 'b@example.invalid', 1)");
    $pdo->exec("INSERT INTO document_proforma (id, doc_num, id_customer, established_date, status) VALUES (1, 'PF-1', 1, '{$ago(20)}', 'issued'), (2, 'PF-2', 2, '{$ago(20)}', 'issued'),
        (3, 'PF-3', 1, '{$ago(3)}', 'paid'), (4, 'PF-4', 1, '{$ago(3)}', 'issued'), (5, 'PF-5', 2, '{$ago(2)}', 'issued')");
    $pdo->exec("INSERT INTO document_proforma_product (id_proforma, id_product, product_name, quantity, total_price_net) VALUES (1, 1, 'A', 1, 60), (1, 1, 'B', 1, 40), (2, 1, 'A', 1, 200), (3, 1, 'A', 1, 10), (4, 1, 'A', 1, 80), (5, 1, 'A', 1, 30)");
    $pdo->exec("INSERT INTO customer_order (id, id_customer, id_proforma) VALUES (101, 1, 1), (102, 2, 2)");
    $pdo->exec("INSERT INTO n_prod_param (code, value) VALUES ('liquidity.client_terms_days', '14') ON DUPLICATE KEY UPDATE value = '14'");

    $b = new DI\ContainerBuilder();
    $b->addDefinitions([PDO::class => $pdo,
        App\Services\Communication\SmtpTransport::class => new class implements App\Services\Communication\SmtpTransport {
            public function send(array $account, string $to, string $subject, string $body, string $messageId, array $attachments = [], ?string $footer = null): string { throw new RuntimeException('Bez e-maili w teście.'); }
        },
        App\Services\Logistics\Sms\SmsTransport::class => new class implements App\Services\Logistics\Sms\SmsTransport {
            public array $sent = [];
            public function name(): string { return 'test'; }
            public function delivers(): bool { return false; }
            public function send(string $to, string $text, array $context = []): array { $this->sent[] = $text; return ['status' => 'logged', 'error' => null]; }
        }]);
    $c = $b->build();
    $pay = $c->get(PaymentsDayService::class);
    $status = fn(int $id) => $pdo->query("SELECT status FROM document_proforma WHERE id = {$id}")->fetchColumn();
    $rows = fn(int $id) => $pdo->query("SELECT id, amount, paid_on, cancelled_at FROM n_proforma_payment WHERE id_proforma = {$id} ORDER BY id")->fetchAll();
    $pf = function (array $data, int $id): ?array { foreach ($data['proformas'] as $p) if ($p['id'] === $id) return $p; return null; };

    // --- « Po terminie » : termin klienta (30 dni) albo parametr (14)
    $d = $pay->data($today);
    $check($pf($d, 1)['over'] === 0 && $pf($d, 2)['over'] === 6 && $d['totals']['overdue'] == 200.0, 'po terminie : data proformy + termin klienta, bez terminu parametr');
    $st = $c->get(OrderPaymentService::class)->paymentStates([1, 2], $today);
    $check($st[1]['days_over'] === 0 && $st[2]['days_over'] === 6, 'lista zamówień : ta sama reguła');
    $check(PaymentTerms::daysOver('2026-03-20', 10, 14, '2026-04-01') === 2 && PaymentTerms::dueDate('', 10, 14) === null, 'termin przez zmianę czasu i proforma bez daty');

    // --- Wpłata częściowa, potem reszta : dwa wiersze, opłacona dopiero na końcu
    $r = $pay->markPaid([['id' => 1, 'paid_on' => $ago(1), 'amount' => 40]], $today, 7, 'klucz-0001');
    $check($r['paid'] === 0 && $r['partial'] === [1 => 60.0] && $status(1) === 'issued', 'wpłata 40 z 100 : proforma dalej nieopłacona, zostaje 60');
    $r = $pay->markPaid([['id' => 1, 'paid_on' => $ago(1), 'amount' => 40]], $today, 7, 'klucz-0001');
    $check($r['repeated'] === [1] && count($rows(1)) === 1, 'to samo wysłanie drugi raz : bez drugiej wpłaty');
    $d = $pay->data($today);
    $p = $pf($d, 1);
    $check($p['amount'] == 100.0 && $p['paid'] == 40.0 && $p['balance'] == 60.0 && count($p['payments']) === 1 && $d['totals']['unpaid'] == 370.0, 'ekran : kwota 100, wpłacono 40, zostaje 60 ; należności = salda');
    $sum = $pay->finish($today, 7)['summary'];
    $check(str_starts_with($sum, '0 opłaconych · 1 wpłata częściowa'), 'wynik dnia : ' . $sum);

    $un = array_column($c->get(ProformaRepository::class)->getUnpaidForReminder(), null, 'id');
    $check($un[1]['balance'] == 60.0 && $un[1]['total_price_net'] == 100, 'przypomnienia : saldo');
    $mail = $c->get(ProformaEmailContextService::class);
    $check($mail->forProforma(1, true)['variables']['proforma']['amount'] === '60,00' && $mail->forProforma(1)['variables']['amount']['value'] === '100,00', 'e-mail : przypomnienie z saldem, wysyłka proformy z pełną kwotą');
    $li = array_column($c->get(LiquidityCheckRepository::class)->unpaidProformas(), null, 'id');
    $check($li[1]['amount'] == 60.0 && $li[2]['amount'] == 200.0, 'Płynność : saldo');
    $st = $c->get(OrderPaymentService::class)->paymentStates([1], $today);
    $check($st[1]['part_paid'] == 40.0 && $st[1]['balance'] == 60.0, 'lista zamówień : wpłacono 40, zostaje 60');
    $pdo->exec("UPDATE customer SET phone_head = '+32 470 00 00 01' WHERE id = 1");
    $c->get(OrderPaymentService::class)->remind(101, 'sms', 7);
    $check(str_contains(implode(' ', $c->get(App\Services\Logistics\Sms\SmsTransport::class)->sent), '60,00 EUR'), 'SMS : kwota do zapłaty');

    // Zamknięcie bez reszty : tylko po potwierdzeniu
    $paid = $c->get(ProformaPaidService::class);
    $refused(fn() => $paid->markOne(1, 7, 'client_orders'), 409, 'opłacona mimo brakującej kwoty : potwierdzenie');
    $check($paid->markPaid([1], 7, 'payment_reminders')['failed'] !== [] && $status(1) === 'issued', 'w pakiecie też');

    // Wpłata za duża : potwierdzenie
    $r = $pay->markPaid([['id' => 1, 'amount' => 75]], $today, 7);
    $check($r['failed'] === [1] && str_contains($r['errors'][1], '60,00') && count($rows(1)) === 1, 'więcej niż saldo : odmowa z kwotą — ' . ($r['errors'][1] ?? ''));
    $r = $pay->markPaid([['id' => 1, 'paid_on' => $today, 'amount' => 59.99]], $today, 7, 'klucz-0002');
    $check($r['paid'] === 1 && $status(1) === 'paid' && array_column($rows(1), 'amount') === ['40.00', '59.99'], 'reszta (różnica 0,01) : opłacona, dwie wpłaty zapisane osobno');
    $r = $pay->markPaid([['id' => 1, 'amount' => 5]], $today, 7);
    $check($r['failed'] === [1] && count($rows(1)) === 2, 'już opłacona : odmowa, bez zapisu');
    $check($pay->markPaid([['id' => 4]], $today, 7)['paid'] === 1 && $rows(4)[0]['amount'] === '80.00', 'bez kwoty : cała kwota do zapłaty');

    // Dokumenty klienta i Różnice kursowe : wiele wierszy na proformę nie psuje strony
    $docs = $c->get(App\Repositories\Client\ClientSpaceRepository::class)->documents(1, 'proforma', null, '', 20);
    $note = array_column($docs, 'note', 'number');
    $check(str_starts_with((string) $note['PF-1'], 'opłacona ' . date('d.m.Y')) && $note['PF-3'] === null, 'karta klienta : opłacona z datą ostatniej wpłaty');
    $fx = $c->get(App\Repositories\Finances\FxDifferenceRepository::class)->proformas([1]);
    $check($fx[1]['pd_amount'] == 99.99 && $fx[1]['pd_paid_on'] === $today, 'Różnice kursowe : suma wpłat');

    // --- Cofnij wpłatę
    $last = (int) $rows(1)[1]['id'];
    $pay->cancelPayment($last, 7);
    $check($status(1) === 'issued' && $rows(1)[1]['cancelled_at'] !== null && $pf($pay->data($today), 1)['balance'] == 60.0, 'cofnięta wpłata : proforma znów do zapłaty (60), wiersz zostaje');
    $refused(fn() => $pay->cancelPayment($last, 7), 409, 'cofnięcie drugi raz');
    $refused(fn() => $pay->cancelPayment(99999, 7), 404, 'nieznana wpłata');

    // Zamknięcie potwierdzone : dziennik pamięta brakującą kwotę
    $check($paid->markOne(1, 7, 'client_orders', true) === 'paid' && $status(1) === 'paid', 'zamknięta bez reszty po potwierdzeniu');
    $log = json_decode((string) $pdo->query("SELECT after_json FROM n_prod_audit_log WHERE entity = 'proforma' AND entity_id = '1' ORDER BY id DESC LIMIT 1")->fetchColumn(), true);
    $check(($log['missing'] ?? null) == 60, 'dziennik : brakująca kwota');

    // --- « Opłacona » cofnięta po pełnej wpłacie : jak dotąd cała kwota do zapłaty, nowa wpłata zastępuje starą
    $pay->markPaid([['id' => 2, 'amount' => 200]], $today, 7);
    $paid->unmark(2, 7, 'client_orders');
    $check($pf($pay->data($today), 2)['balance'] == 200.0, 'cofnięta « opłacona » : cała kwota wraca do należności');
    $r = $pay->markPaid([['id' => 2, 'amount' => 150]], $today, 7);
    $check($r['partial'] === [2 => 50.0] && $rows(2)[0]['cancelled_at'] !== null, 'nowa wpłata zastępuje poprzednią, nie dodaje się');

    // --- Nowa proforma w miejsce anulowanej : wpłata częściowa przechodzi
    $pdo->exec("INSERT INTO document_proforma (id, doc_num, id_customer, established_date, status) VALUES (6, 'PF-6', 2, '{$today}', 'issued')");
    $pdo->exec("INSERT INTO document_proforma_product (id_proforma, id_product, product_name, quantity, total_price_net) VALUES (6, 1, 'A', 1, 180)");
    $paid->movePayments(2, 6);
    $check($pf($pay->data($today), 6)['balance'] == 30.0 && $status(6) === 'issued', 'zmienione zamówienie : wpłata 150 przy nowej proformie, zostaje 30');

    $check($paid->replacedText(2, 6) === '', 'wpłaty przeniesione : nic do powiedzenia');
    // « Opłacona » cofnięta, potem nowa proforma : wpłata zostaje przy starej, operator to widzi
    $pay->markPaid([['id' => 6, 'amount' => 30]], $today, 7);
    $paid->unmark(6, 7, 'client_orders');
    $pdo->exec("INSERT INTO document_proforma (id, doc_num, id_customer, established_date, status) VALUES (7, 'PF-7', 2, '{$today}', 'issued')");
    $pdo->exec("INSERT INTO document_proforma_product (id_proforma, id_product, product_name, quantity, total_price_net) VALUES (7, 1, 'A', 1, 240)");
    $paid->movePayments(6, 7);
    $check($pf($pay->data($today), 7)['balance'] == 240.0 && str_contains($paid->replacedText(6, 7), '180,00 €'), 'cofnięta « opłacona » : wpłata zostaje przy anulowanej, zdanie o tym — ' . $paid->replacedText(6, 7));

    $check($status(3) === 'paid' && $rows(3) === [], 'proforma opłacona wcześniej : bez zmian');
    $refused(fn() => $pay->markPaid([['id' => 5, 'amount' => 3]], $today, 7, "x'"), 422, 'zły klucz');
} finally {
    $pdo->exec("DROP DATABASE IF EXISTS {$db}");
}
echo $fail ? "\n{$fail} FAIL\n" : "\nall ok\n";
exit($fail ? 1 : 0);
