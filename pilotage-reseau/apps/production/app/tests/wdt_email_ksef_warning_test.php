<?php
/**
 * « Przygotuj e-mail z WDT » : la page dit si la facture n'est pas encore acceptée par KSeF (rejetée, en cours, jamais envoyée).
 *   TFB_TEST_SOURCE_DB=<base ERP> php tests/wdt_email_ksef_warning_test.php
 */
declare(strict_types=1);
require_once __DIR__ . '/../public/vendor/autoload.php';
require_once __DIR__ . '/support/http_erp.php';

$fail = 0;
$check = function (bool $ok, string $label) use (&$fail) { echo ($ok ? 'ok   ' : 'FAIL ') . $label . "\n"; if (!$ok) $fail++; };

$erp = new HttpErp('erp_wdt_email_ksef_test');
$sid = $erp->user(9001, null);
$erp->db->exec("SET SESSION sql_mode = '', FOREIGN_KEY_CHECKS = 0");
$erp->db->exec("INSERT INTO customer (id, company, email_head) VALUES (51, 'Sklep A', 'a@example.test')");
$erp->db->exec("INSERT INTO document_wdt (id, doc_num, id_customer, total_weight, palette_nums, total_net, invoiced_date) VALUES (7, 'WDT 7', 51, '1', '1', '10.00', '2026-12-01')");
$page = fn() => $erp->request('GET', '/communication/compose/wdt/7', $sid);

$never = $page();
$check($never['status'] === 200 && str_contains($never['body'], 'WDT 7') && str_contains($never['body'], 'nie została jeszcze przyjęta w KSeF'), 'never sent to KSeF : warning');
$erp->db->exec("INSERT INTO ksef_submission (id_document_wdt, id_shipment_log, status, environment, invoice_xml, invoice_hash) VALUES (7, 1, 'rejected', 'test', '<x/>', '')");
$check(str_contains($page()['body'], 'KSeF odrzucił tę fakturę'), 'rejected : warning');
$erp->db->exec("UPDATE ksef_submission SET status = 'processing'");
$check(str_contains($page()['body'], 'KSeF jeszcze sprawdza tę fakturę'), 'being checked : warning');
$erp->db->exec("UPDATE ksef_submission SET status = 'accepted'");
$ok = $page();
$check($ok['status'] === 200 && str_contains($ok['body'], 'WDT 7') && !str_contains($ok['body'], 'alert-warning'), 'accepted : no warning');

echo $fail ? "\n{$fail} FAIL\n" : "\nall ok\n";
exit($fail ? 1 : 0);
