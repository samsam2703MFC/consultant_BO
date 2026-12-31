<?php
declare(strict_types=1);
/*
 * Envoi des WDT à KSeF, de bout en bout contre un faux KSeF en mémoire (tests/support/fake_ksef.php, aucun appel réel) :
 * issue inconnue, double envoi, doublon 440 (même facture ou autre facture), rejet corrigé puis renvoyé, test et production
 * séparés, date future, préfixe de TVA, clé publique, UPO, verrou des prix, e-mail automatique et AUTO-02.
 *   php tests/ksef_submission_test.php
 * Structures recopiées depuis TFB_TEST_SOURCE_DB (défaut erp) ; la base fx_ksef_submission_test est recréée puis supprimée.
 */
require_once __DIR__ . '/../public/vendor/autoload.php';
require_once __DIR__ . '/support/fake_ksef.php';

use App\Repositories\Client\ClientRepository;
use App\Repositories\Document\Wdt\WDTProductRepository;
use App\Repositories\Document\Wdt\WDTRepository;
use App\Repositories\Ksef\KsefEventLogRepository;
use App\Repositories\Ksef\KsefIntegrationSettingsRepository;
use App\Repositories\Ksef\KsefSubmissionRepository;
use App\Repositories\Ksef\KsefWdtInvoiceSourceRepository;
use App\Services\Communication\MailEventSource;
use App\Services\Document\WDTService;
use App\Services\Ksef\KsefEventLogService;
use App\Services\Ksef\KsefInvoiceSender;
use App\Services\Ksef\KsefQrCodeService;
use App\Services\Ksef\KsefSubmissionService;
use App\Services\Ksef\KsefTokenCipher;
use App\Services\Ksef\KsefTooEarlyException;
use App\Services\Ksef\KsefWdtInvoiceXmlMapper;
use App\Services\Workshop\Migration\MigrationRunner;

$n = 0;
function check(bool $ok, string $label): void
{
    global $n;
    $n++;
    if (!$ok) throw new RuntimeException('FAILED: ' . $label);
    echo "ok {$n} {$label}\n";
}
function refused(callable $f, string $needle): bool
{
    try { $f(); } catch (Throwable $e) {
        if (mb_stripos($e->getMessage(), $needle) !== false) return true;
        echo 'message : ' . $e->getMessage() . "\n";
    }
    return false;
}

$source = getenv('TFB_TEST_SOURCE_DB') ?: 'erp';
$db = 'fx_ksef_submission_test';
try {
    $pdo = new PDO((getenv('TFB_TEST_DSN') ?: 'mysql:unix_socket=/run/mysqld/mysqld.sock') . ';charset=utf8mb4', getenv('TFB_TEST_USER') ?: 'root', getenv('TFB_TEST_PASS') ?: '',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
} catch (PDOException $e) {
    echo "ksef_submission_test: SKIPPED (no database: {$e->getMessage()})\n";
    exit(0);
}
$pdo->exec("DROP DATABASE IF EXISTS {$db}");
$pdo->exec("CREATE DATABASE {$db} CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
$migrations = sys_get_temp_dir() . '/ksef_submission_test_' . getmypid();
try {
    foreach (['ksef_submission', 'ksef_integration_settings', 'ksef_event_log', 'document_wdt', 'document_wdt_product', 'shipment_log', 'customer', 'erp_company_data', 'final_product', 'final_product_customer_price',
                 'customer_order', 'n_mail_rule', 'n_mail_dispatch', 'n_price_list_state', 'n_wdt_snapshot', 'webhook_outbox_shipments'] as $t) {
        if ($pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = '{$source}' AND TABLE_NAME = '{$t}'")->fetchColumn()) $pdo->exec("CREATE TABLE {$db}.{$t} LIKE {$source}.{$t}");
    }
    $pdo->exec("USE {$db}");
    $pdo->exec("SET SESSION sql_mode = ''");
    mkdir($migrations);
    foreach (['298_ksef_submission_attempts.sql', '299_ksef_purchase_sync.sql'] as $f) copy(__DIR__ . '/../migrations/tfb/' . $f, $migrations . '/' . $f);
    (new MigrationRunner($pdo, $migrations))->apply();

    $fake = new FakeKsef();
    $cipher = new KsefTokenCipher();
    $settings = new KsefIntegrationSettingsRepository($pdo);
    $pdo->prepare("INSERT INTO ksef_integration_settings (id, environment, token_encrypted) VALUES (1, 'production', ?)")->execute([$cipher->encrypt('fake-token')]);
    $repo = new KsefSubmissionRepository($pdo);
    $service = new KsefSubmissionService($repo, new KsefWdtInvoiceSourceRepository($pdo), new KsefWdtInvoiceXmlMapper(), new KsefInvoiceSender($fake, $cipher, $settings), new KsefEventLogService(new KsefEventLogRepository($pdo)));
    $wdts = new WDTService(new WDTRepository($pdo), new WDTProductRepository($pdo), $repo, new KsefQrCodeService(), new ClientRepository($pdo), new App\Repositories\Workshop\ParamRepository($pdo),
        (new ReflectionClass(App\Services\Document\DifferenceRebuildService::class))->newInstanceWithoutConstructor());   // żadna wysyłka testu nie ma dokumentu różnic

    $today = date('Y-m-d');
    $pdo->exec("INSERT INTO erp_company_data (id, wdt_company_name, wdt_company_address_1, wdt_company_address_2, wdt_company_nip, wdt_company_bank_1) VALUES (1, 'Testowy sprzedawca', 'Testowa 1', '00-001 Warszawa', '1234567890', 'PL61109010140000071219812874')");
    $pdo->exec("INSERT INTO customer (id, company, fac_street, fac_street_num, fac_zip, fac_town, fac_country, tax_number, active) VALUES (51, 'Klient testowy', 'Rue de Test', '1', '1000', 'Bruxelles', 'BE', 'BE0123456789', 1)");
    /** Une expédition avec sa WDT (une ligne : 2 cartons). */
    $wdt = function (int $id, string $number, float $price = 10.0, ?string $date = null, string $vat = 'BE0123456789') use ($pdo, $today): int {
        $date ??= $today;
        $pdo->prepare("INSERT INTO document_wdt (id, doc_num, id_customer, consignor_name, consignor_address_1, consignor_address_2, consignor_nip, consignor_bank, consignee_name, consignee_address_1, consignee_address_2, consignee_nip, invoiced_date, established_date, shipping_date, currency)
            VALUES (?, ?, 51, 'Testowy sprzedawca', 'Testowa 1', '00-001 Warszawa', '1234567890', 'PL61109010140000071219812874', 'Klient testowy', 'Rue de Test, 1', '1000 Bruxelles, BE', ?, ?, ?, ?, 'EUR')")->execute([$id, $number, $vat, $date, $date, $date]);
        $pdo->prepare("INSERT INTO document_wdt_product (id, id_document_wdt, id_product, name, code, quantity, price_carton, total_net) VALUES (?, ?, 900, 'Croissant', '19059090', 2, ?, ?)")->execute([$id, $id, $price, 2 * $price]);
        $pdo->prepare('INSERT INTO shipment_log (id, id_customer, id_wdt, shipment_date) VALUES (?, 51, ?, ?)')->execute([$id, $id, $date]);
        return $id;
    };
    $row = fn(int $id): array => $repo->findByShipmentId($id);
    $sends = fn(): int => count(array_filter($fake->calls, static fn($c) => str_contains($c, '/sessions/online/') && str_ends_with($c, '/invoices')));
    $older = fn(int $id, int $seconds) => $pdo->prepare('UPDATE ksef_submission SET submitted_at = ? WHERE id_shipment_log = ?')->execute([date('Y-m-d H:i:s', time() - $seconds), $id]);

    // --- Envoi normal, double envoi ---
    $wdt(1, 'WDT/1');
    check($service->sendForShipment(1, 7)['status'] === 'processing' && (int) $row(1)['submitted_by'] === 7, 'an invoice is sent and waits for the answer, with who sent it');
    check(refused(fn() => $service->sendForShipment(1), 'czeka na odpowiedź') && $sends() === 1, 'an invoice being processed is never sent twice');
    check(refused(fn() => $wdts->updateProduct(1, 900, ['price_carton' => 1]), 'czeka na odpowiedź KSeF'), 'its prices are locked meanwhile');
    $r = $service->refreshPendingStatuses();
    check($r['accepted'] === 1 && $row(1)['status'] === 'accepted' && str_starts_with((string) $row(1)['ksef_number'], '1234567890-') && $row(1)['upo_xml'] === '<UPO/>', 'accepted : KSeF number and UPO stored');
    check($service->sendForShipment(1)['status'] === 'accepted' && $sends() === 1 && refused(fn() => $wdts->updateProduct(1, 900, ['price_carton' => 1]), 'korygująca'), 'an accepted invoice is neither resent nor changed');

    // --- Issue inconnue (ksef-06) ---
    $wdt(2, 'WDT/2');
    $fake->fail['after:#^POST /sessions/online/[^/]+/invoices$#'] = FakeKsef::networkCut();
    $x = $service->sendForShipment(2);
    check($x['status'] === 'uncertain' && $x['session_reference_number'] !== null && str_contains((string) $x['error_message'], 'nie wiadomo'), 'connection lost after sending : « do sprawdzenia », KSeF session kept');
    check(refused(fn() => $service->sendForShipment(2), 'nie wystawiaj jej drugi raz') && $wdts->isLockedForEditing(2) && $sends() === 2, 'uncertain : no blind resend, prices locked');
    $r = $service->refreshPendingStatuses();
    check($row(2)['status'] === 'accepted' && $r['accepted'] === 1 && $r['updates'][0]['shipmentId'] === 2, 'uncertain : the next check finds the invoice in its session and accepts it');
    $wdt(3, 'WDT/3');
    $fake->fail['#^POST /sessions/online/[^/]+/invoices$#'] = FakeKsef::networkCut();
    $service->sendForShipment(3);
    $service->refreshPendingStatuses();
    check($row(3)['status'] === 'uncertain', 'uncertain : not found yet, still to check');
    $older(3, 700);
    $service->refreshPendingStatuses();
    check($row(3)['status'] === 'uncertain' && array_filter($fake->calls, static fn($c) => str_ends_with($c, '/close')) !== [], 'uncertain : the open session is closed first');
    $service->refreshPendingStatuses();
    check($row(3)['status'] === 'failed' && str_contains((string) $row(3)['error_message'], 'nie dotarła'), 'uncertain : closed session without the invoice = it never arrived, can be sent again');
    $fake->fail['#/close$#'] = $fake->error(500);
    check($service->sendForShipment(3)['status'] === 'processing' && (int) $row(3)['attempt'] === 2, 'an error while closing the session does not turn a delivered invoice into a failure');
    $service->refreshPendingStatuses();
    check($row(3)['status'] === 'accepted', 'second attempt accepted');
    $wdt(4, 'WDT/4');
    $fake->fail['#^POST /sessions/online/[^/]+/invoices$#'] = $fake->error(400, 'zły format');
    check(refused(fn() => $service->sendForShipment(4), 'zły format') && $row(4)['status'] === 'failed' && !$wdts->isLockedForEditing(4), 'refused by KSeF at reception : failed, prices free');
    $pdo->exec("UPDATE ksef_submission SET status = 'submitted', session_reference_number = NULL, submitted_at = NOW() - INTERVAL 1 HOUR WHERE id_shipment_log = 4");
    $service->refreshPendingStatuses();
    check($row(4)['status'] === 'failed' && str_contains((string) $row(4)['error_message'], 'nic nie dostał'), 'a send cut before the session is a failure, not a pending invoice for ever');

    // --- Doublon 440 (ksef-01) ---
    $other = $fake->seed('production', 'WDT/5', $today, 999.0);
    $wdt(5, 'WDT/5');
    $service->sendForShipment(5);
    $r = $service->refreshPendingStatuses();
    check($row(5)['status'] === 'rejected' && $row(5)['ksef_number'] === null && $row(5)['error_code'] === '440' && str_contains((string) $row(5)['error_message'], 'już użyty w KSeF') && str_contains((string) $row(5)['error_message'], $other) && $r['rejected'] === 1,
        '440 for another invoice of the same number : rejected, its KSeF number is not copied');
    $same = $fake->seed('production', 'WDT/6', $today, 20.0, 'EUR', null, '0123456789');
    $wdt(6, 'WDT/6');
    $service->sendForShipment(6);
    $service->refreshPendingStatuses();
    check($row(6)['status'] === 'accepted' && $row(6)['ksef_number'] === $same && $row(6)['remote_invoice_hash'] !== null && $row(6)['original_session_reference'] !== null, '440 for this very invoice (number, date, amount, buyer) : accepted with its KSeF number');
    $url = (new ReflectionMethod($wdts, 'ksefQrUrl'))->invoke($wdts, $pdo->query('SELECT * FROM document_wdt WHERE id = 6')->fetch(), $row(6));
    check(str_ends_with((string) $url, '/' . rtrim(strtr((string) $row(6)['remote_invoice_hash'], '+/', '-_'), '=')), 'QR code of that invoice points to the document KSeF holds');
    $wdt(7, 'WDT/7');
    $xml = (new KsefWdtInvoiceXmlMapper())->build($pdo->query('SELECT * FROM document_wdt WHERE id = 7')->fetch(), $pdo->query('SELECT * FROM document_wdt_product WHERE id_document_wdt = 7')->fetchAll());
    $fake->duplicateExtensions = false;
    $service->sendForShipment(7);
    $sent = (string) $row(7)['invoice_xml'];
    $fake->seed('production', 'WDT/7', $today, 0.0, 'EUR', $sent);
    $service->refreshPendingStatuses();
    check($row(7)['status'] === 'accepted', '440 with the same SHA-256 hash (older answers without extensions) : accepted');
    $fake->duplicateExtensions = true;
    $wdt(8, 'WDT/8');
    $hidden = $fake->seed('production', 'WDT/8', $today, 20.0);
    $service->sendForShipment(8);
    $fake->fail['#^POST /invoices/query/metadata#'] = $fake->error(403);
    $service->refreshPendingStatuses();
    check($row(8)['status'] === 'rejected' && str_contains((string) $row(8)['error_message'], 'InvoiceRead'), '440 that cannot be verified is never accepted');

    // --- Rejet, correction, nouvelle tentative (ksef-04) ---
    $wdt(9, 'WDT/9', 10.0, null, 'BE0123456789');
    $fake->reject = [450, 'Błąd weryfikacji semantyki dokumentu faktury'];
    $service->sendForShipment(9);
    $service->refreshPendingStatuses();
    $fake->reject = null;
    check($row(9)['status'] === 'rejected' && str_contains((string) $row(9)['error_message'], 'semantyki') && !$wdts->isLockedForEditing(9) && $wdts->lockReason(9) === null, 'rejected : reason kept, prices can be corrected');
    $old = $row(9)['invoice_xml'];
    $pdo->exec("UPDATE customer SET tax_number = 'BE0987654321' WHERE id = 51");
    check($wdts->updateProduct(9, 900, ['price_carton' => '11,00', 'old_price' => 10])['total_net'] === '22.00', 'rejected : the price is corrected on the price page');
    $x = $service->sendForShipment(9);
    check($x['status'] === 'processing' && (int) $x['attempt'] === 2 && str_contains((string) $x['invoice_xml'], '0987654321') && str_contains((string) $x['invoice_xml'], '22.00')
        && $pdo->query('SELECT consignee_nip FROM document_wdt WHERE id = 9')->fetchColumn() === 'BE0987654321' && $pdo->query('SELECT doc_num FROM document_wdt WHERE id = 9')->fetchColumn() === 'WDT/9', 'resent with the corrected client card and prices, same document number');
    $archive = $pdo->query('SELECT * FROM n_ksef_attempt WHERE id_shipment_log = 9')->fetchAll();
    check(count($archive) === 1 && $archive[0]['status'] === 'rejected' && $archive[0]['invoice_xml'] === $old && $archive[0]['error_code'] === '450', 'the rejected attempt is archived as it was');
    $service->refreshPendingStatuses();
    check($row(9)['status'] === 'accepted', 'corrected invoice accepted');
    $pdo->exec("UPDATE customer SET tax_number = 'BE0123456789' WHERE id = 51");

    // --- Test et production séparés (ksef-07, ksef-08) ---
    $pdo->exec("UPDATE ksef_integration_settings SET environment = 'test'");
    $wdt(10, 'WDT/10');
    $service->sendForShipment(10);
    $service->refreshPendingStatuses();
    check($row(10)['status'] === 'accepted' && $row(10)['environment'] === 'test' && !$wdts->isLockedForEditing(10), 'accepted by the test environment : labelled test, prices free');
    check(refused(fn() => $service->sendForShipment(1), 'już w prawdziwym KSeF'), 'an invoice of the real KSeF is not sent to the test one');
    $events = (new ReflectionClass(MailEventSource::class))->newInstanceWithoutConstructor();
    (new ReflectionProperty($events, 'db'))->setValue($events, $pdo);
    $rule = ['id' => 1, 'event' => 'wdt_ksef_accepted', 'enabled_at' => date('Y-m-d H:i:s', time() - 60)];
    $ids = array_map(static fn($c) => $c['ref']['id'], $events->candidates($rule, 100));
    check(!in_array(10, $ids, true) && in_array(9, $ids, true), 'only an acceptance by the real KSeF triggers the client e-mail');
    $pdo->exec("UPDATE ksef_integration_settings SET environment = 'production'");
    $x = $service->sendForShipment(10);
    check($x['environment'] === 'production' && $x['status'] === 'processing' && $x['ksef_number'] === null && (int) $x['attempt'] === 2, 'the same invoice can then be sent to the real KSeF');
    $service->refreshPendingStatuses();
    check($row(10)['status'] === 'accepted' && $wdts->isLockedForEditing(10), 'and is accepted there');

    // --- AUTO-02 : rien d'antérieur à l'activation ---
    $pdo->exec('UPDATE ksef_submission SET submitted_at = NOW() - INTERVAL 1 DAY WHERE id_shipment_log = 10');
    check(!in_array(10, array_map(static fn($c) => $c['ref']['id'], $events->candidates($rule, 100)), true), 'sent before the activation and accepted after : no e-mail');
    $pdo->exec("INSERT INTO final_product (id, name, active) VALUES (900, 'Croissant', 1)");
    $pdo->exec('INSERT INTO final_product_customer_price (id_final_product, id_customer, price, available) VALUES (900, 51, 20, 1)');
    $price = ['id' => 2, 'event' => 'price_list_changed', 'enabled_at' => null];
    $events->candidates($price, 100);
    $pdo->exec('UPDATE final_product_customer_price SET price = 21');
    check(count($events->candidates($price, 100)) === 1, 'a price change is a case to send');
    $pdo->exec("INSERT INTO n_mail_rule (id, code, event, enabled, enabled_at) VALUES (1, 'T_KSEF', 'wdt_ksef_accepted', 1, '2020-01-01'), (2, 'T_PRICE', 'price_list_changed', 1, '2020-01-01')");
    $auto = (new ReflectionClass(App\Services\Communication\MailAutomationService::class))->newInstanceWithoutConstructor();
    (new ReflectionProperty($auto, 'events'))->setValue($auto, $events);
    (new ReflectionProperty($auto, 'rules'))->setValue($auto, new App\Repositories\Communication\MailRuleRepository($pdo));
    $auto->fastForward();
    $rules = $pdo->query('SELECT * FROM n_mail_rule ORDER BY id')->fetchAll();
    check(strtotime($rules[0]['enabled_at']) >= time() - 5, 'automatic sending off : the KSeF rule restarts from now');
    check($events->candidates($rules[1], 100) === [], 'automatic sending off : an old price change is not mailed when it is switched on');

    // --- Date future, TVA, clés, login ---
    $wdt(11, 'WDT/11', 10.0, date('Y-m-d', strtotime('+2 days')));
    $before = count($fake->calls);
    try { $service->sendForShipment(11); $early = false; } catch (KsefTooEarlyException $e) { $early = str_contains($e->getMessage(), date('d.m.Y', strtotime('+2 days'))); }
    check($early && $row(11) === [] && count($fake->calls) === $before, 'future invoice date : refused before any call, with the day it becomes possible');
    foreach (['be 0123.456.789' => null, 'EL123456789' => null, 'XI123456789' => null, 'GB123456789' => 'GB', 'GR123456789' => 'GR', '0123456789' => 'prefiks'] as $vat => $bad) {
        $problem = KsefWdtInvoiceXmlMapper::euVatProblem((string) $vat);
        check($bad === null ? $problem === null : $problem !== null, "VAT prefix {$vat} : " . ($bad === null ? 'valid' : 'refused before sending'));
    }
    $wdt(12, 'WDT/12', 10.0, null, '0123456789');
    check($service->sendForShipment(12)['status'] === 'processing' && $pdo->query('SELECT consignee_nip FROM document_wdt WHERE id = 12')->fetchColumn() === 'BE0123456789', 'VAT number without prefix, corrected on the client card since : read again and sent');
    $good = $fake->certificates[0];
    $fake->certificates = [['publicKeyId' => 'old', 'validTo' => gmdate(DATE_ATOM, time() - 60)] + $good, ['publicKeyId' => 'next', 'validFrom' => gmdate(DATE_ATOM, time() + 3600)] + $good, $good];
    $wdt(13, 'WDT/13');
    $fake->loginDelay = 8;
    check($service->sendForShipment(13)['status'] === 'processing', 'the public key valid now is used ; a slow login (8 checks) is waited for');
    $fake->certificates = [$good];
    $fake->loginDelay = 100;
    $wdt(14, 'WDT/14');
    $fake->paused = 0;
    check(refused(fn() => $service->sendForShipment(14), 'nie potwierdził logowania') && $fake->paused >= 15000 && $fake->paused <= 25000 && $row(14)['status'] === 'failed', 'login never confirmed : about 20 seconds, clear message, nothing sent');
    $fake->loginDelay = 0;

    // --- UPO absent (ksef-14) ---
    $service->refreshPendingStatuses();
    $fake->upoReady = false;
    $service->sendForShipment(14);
    for ($i = 0; $i < 60; $i++) { $service->refreshPendingStatuses(); $pdo->exec("UPDATE ksef_submission SET last_check_at = NOW() - INTERVAL 2 HOUR WHERE id_shipment_log = 14"); }
    $resolved = $row(14)['resolved_at'];
    check($row(14)['status'] === 'accepted' && (int) $row(14)['check_count'] === KsefSubmissionRepository::UPO_CHECKS && KsefSubmissionService::upoGivenUp($row(14)) && $repo->pendingForStatusRefresh('production') === [], 'UPO never available : polling stops, the screen can say so');

    // --- Anciennes lignes : même numéro KSeF sur deux factures ---
    // Deux expéditions de la semaine avec le même numéro, le même jour et le même montant : la seconde n'est pas dans KSeF.
    $wdt(17, 'WDT/1');
    $service->sendForShipment(17);
    $service->refreshPendingStatuses();
    check($row(17)['status'] === 'rejected' && $row(17)['ksef_number'] === null && str_contains((string) $row(17)['error_message'], 'innej wysyłki (WDT/1'), '440 : the original belongs to another shipment of the ERP, even with the same day and amount : rejected');
    check($repo->sharedKsefNumbers() === [], 'no KSeF number shared');
    $pdo->exec("UPDATE ksef_submission a JOIN ksef_submission b ON b.id_shipment_log = 1 SET a.ksef_number = b.ksef_number, a.status = 'accepted', a.environment = 'production' WHERE a.id_shipment_log = 2");
    $shared = $repo->sharedKsefNumbers();
    check(count($shared) === 1 && str_contains($shared[0]['documents'], 'WDT/1') && str_contains($shared[0]['documents'], 'WDT/2'), 'two invoices with one KSeF number are listed for the office');

    // --- PDF : pas encore dans KSeF (ksef-20) ---
    $wdt(15, 'WDT/15');
    $wdt(16, 'WDT/16', 10.0, date('Y-m-d', strtotime('-30 days')));
    check(str_contains((string) $wdts->ksefEmailWarning(15), 'nie przyjął jeszcze') && $wdts->ksefEmailWarning(1) === null && $wdts->ksefEmailWarning(16) === null, 'warning before e-mailing a WDT not yet accepted ; nothing for accepted or pre-KSeF ones');
    echo "ksef_submission_test: OK ({$n})\n";
} finally {
    $pdo->exec("DROP DATABASE IF EXISTS {$db}");
    array_map('unlink', glob($migrations . '/*') ?: []);
    @rmdir($migrations);
}
