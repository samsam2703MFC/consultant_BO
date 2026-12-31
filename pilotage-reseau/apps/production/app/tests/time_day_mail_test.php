<?php
declare(strict_types=1);
/*
 * Heures du jour par e-mail après validation (Czas pracy › Dzień), fiche du mois à la clôture, pied du rail :
 *   - rien ne part avant la validation, ni si la case n'est pas cochée ;
 *   - chacun reçoit ses heures à lui, jamais celles d'un autre ; motif de maladie jamais écrit ;
 *   - mêmes heures : pas de deuxième e-mail ; heures corrigées puis revalidées : seule la personne concernée ; envoi échoué : renvoyable ;
 *   - un envoi impossible n'annule pas la validation, et le message le dit ;
 *   - droit « Czas pracy » exigé ; pied du rail : opérateur, adresse, état de la boîte.
 * Aucun e-mail réel : file d'attente seulement (communication_message), MAIL_DELIVERY_MODE=log_only.
 *
 *   php tests/time_day_mail_test.php
 */
require_once __DIR__ . '/../public/vendor/autoload.php';
require_once __DIR__ . '/support/http_erp.php';

use App\Core\Api\Workshop\WorkshopConfig;
use App\Services\Communication\EmailAccountService;
use App\Services\Workshop\Migration\MigrationRunner;
use App\Services\Workshop\Time\StaffContactCipher;

$fail = 0;
$check = function (string $label, bool $ok, mixed $got = null) use (&$fail): void {
    if (!$ok) $fail++;
    echo ($ok ? 'ok   ' : 'FAIL ') . $label . ($ok ? '' : '  → ' . mb_substr(is_string($got) ? $got : (string) json_encode($got, JSON_UNESCAPED_UNICODE), 0, 700)) . "\n";
};

$erp = new HttpErp('erp_time_day_mail_test');
$db = $erp->db;
foreach (MigrationRunner::splitStatements((string) file_get_contents(__DIR__ . '/../migrations/tfb/311_time_day_mail.sql')) as $s) $db->exec($s);
$check('migration 311 rejouable, cases cochées d\'avance', $db->query("SELECT GROUP_CONCAT(value) FROM n_prod_param WHERE code IN ('time.mail_day', 'time.mail_month')")->fetchColumn() === '1,1');
$check('expéditeur : adresse de la production, pas la comptabilité', EmailAccountService::purposeOf('time_day') === 'production' && EmailAccountService::purposeOf('time_sheet') === 'production');

// Dernier jour ouvré du mois passé ; personne d'autre n'a de plan (base vide).
$ts = strtotime('last day of previous month');
while ((int) date('N', $ts) > 5 || App\Domain\Logistics\Holidays::between(date('Y-m-d', $ts), date('Y-m-d', $ts), ['PL'])) $ts -= 86400;
$day = date('Y-m-d', $ts);
$db->exec("INSERT INTO n_prod_group (id, code, name_pl, name_fr, color, sort_order, active) VALUES (901, 'T1', 'Piekarnia', 'Boulangerie', '#C17A2A', 1, 1)");
$names = [901 => ['Ania', 'Pierwsza'], 902 => ['Bartek', 'Drugi'], 903 => ['Celina', 'Trzecia'], 904 => ['Darek', 'Czwarty']];
foreach ($names as $id => [$n, $s]) {
    $db->exec("INSERT INTO production_employee (id, name, surname, cost, id_section) VALUES ({$id}, '{$n}', '{$s}', 0, 1)");
    $db->exec("INSERT INTO n_prod_employee (id, id_production_employee, active, id_primary_group, created_at) VALUES ({$id}, {$id}, 1, 901, '2020-01-01')");
}
$db->exec("INSERT INTO n_prod_clock (id, id_employee, clock_in, clock_out) VALUES (1, 901, '{$day} 06:00:00', '{$day} 14:00:00'), (2, 902, '{$day} 07:00:00', '{$day} 15:00:00'), (4, 904, '{$day} 06:30:00', '{$day} 14:30:00')");
$db->exec("INSERT INTO n_time_absence (id_employee, type, date_from, date_to) VALUES (903, 'l4', '{$day}', '{$day}')");
$env = is_file(__DIR__ . '/../.env') ? parse_ini_file(__DIR__ . '/../.env', false, INI_SCANNER_RAW) : [];
$cipher = new StaffContactCipher(new WorkshopConfig(['PRODUCTION_JWT_SECRET' => (string) ($env['PRODUCTION_JWT_SECRET'] ?? '')]));
foreach ([901 => 'ania@example.invalid', 902 => 'bartek@example.invalid', 903 => 'celina@example.invalid'] as $id => $mail) $db->prepare('INSERT INTO n_time_contact (id_employee, email_enc) VALUES (?, ?)')->execute([$id, $cipher->encrypt($mail)]);

$chief = $erp->user(951, null);
$none = $erp->user(952, '');
$mails = fn() => $db->query("SELECT recipient_email, subject_text, body_text, status, created_by FROM communication_message WHERE message_type = 'time_day' ORDER BY id")->fetchAll();
$u = "/ajax/time/days/{$day}";

$r = $erp->request('GET', "/ajax/time/day?date={$day}", $chief);
$check('le jour est prêt à valider', ($r['json']['data']['can_validate'] ?? null) === true, $r['json']['data']['counts'] ?? $r['body']);
$r = $erp->request('GET', $u . '/mail', $chief);
$check('fenêtre : 3 personnes, 1 sans adresse, case cochée', ($r['json']['data'] ?? null) == ['checked' => true, 'to_send' => 3, 'changed' => 0, 'already' => 0, 'missing' => ['Darek Czwarty']], $r['body']);
$check('jour non validé : envoi refusé', $erp->request('POST', $u . '/mail', $chief)['status'] === 409 && $mails() === []);
$check('sans droit : ni état ni envoi', $erp->request('GET', $u . '/mail', $none)['status'] === 403 && $erp->request('POST', $u . '/mail', $none)['status'] === 403 && $erp->request('POST', $u . '/validate', $none, ['mail' => true])['status'] === 403);

$r = $erp->request('POST', $u . '/validate', $chief, ['mail' => false]);
$check('case décochée : validé, aucun e-mail', $r['status'] === 200 && $r['json']['data']['validated'] !== null && $mails() === [], $r['body']);
$erp->request('DELETE', $u . '/validate', $chief);
$r = $erp->request('POST', $u . '/validate', $chief, ['mail' => true]);
$m = array_column($mails(), null, 'recipient_email');
$check('case cochée : 3 e-mails en file, le message nomme la personne sans adresse', $r['status'] === 200 && count($m) === 3 && str_contains($r['json']['message'], 'w kolejce : 3') && str_contains($r['json']['message'], 'Darek Czwarty'), $r['json']['message'] ?? $r['body']);
$a = $m['ania@example.invalid'] ?? ['body_text' => '', 'subject_text' => ''];
$check('chacun ses heures', str_contains($a['body_text'], 'Dzień dobry Ania') && str_contains($a['body_text'], 'Wejście 06:00 — wyjście 14:00') && str_contains($a['body_text'], '8:00') && str_contains($a['subject_text'], date('d.m.Y', $ts)), $a);
$check('jamais celles d\'un autre', !preg_match('/Bartek|Drugi|07:00|15:00|Celina|Darek/', $a['body_text']) && !str_contains($m['bartek@example.invalid']['body_text'], 'Ania'));
$c = $m['celina@example.invalid']['body_text'] ?? '';
$check('maladie : « Nieobecność zapisana », sans motif', str_contains($c, 'Nieobecność zapisana') && !preg_match('/L4|chorob/i', $c), $c);
$check('auteur noté, adresse absente du journal', $a['created_by'] === 'time_day:951' && !str_contains((string) $db->query("SELECT GROUP_CONCAT(COALESCE(after_json, '')) FROM n_prod_audit_log")->fetchColumn(), 'example.invalid'));

$r = $erp->request('POST', $u . '/mail', $chief);
$check('mêmes heures : pas de deuxième e-mail', $r['status'] === 200 && $r['json']['data']['queued'] === 0 && $r['json']['data']['already'] === 3 && count($mails()) === 3, $r['body']);
$r = $erp->request('PATCH', '/ajax/time/clocks/2', $chief, ['clock_in' => "{$day} 07:00", 'clock_out' => "{$day} 15:10", 'note' => 'poprawka']);
$check('pointage corrigé : la validation tombe', $db->query("SELECT COUNT(*) FROM n_time_day WHERE day = '{$day}'")->fetchColumn() == 0, $r['body']);
$check('rien ne part avant la nouvelle validation', count($mails()) === 3);
$r = $erp->request('POST', $u . '/validate', $chief, ['mail' => true]);
$all = $mails();
$check('revalidé : seule la personne corrigée, « Poprawione »', count($all) === 4 && $all[3]['recipient_email'] === 'bartek@example.invalid' && str_contains($all[3]['subject_text'], 'Poprawione') && str_contains($all[3]['body_text'], '15:10'), array_column($all, 'subject_text'));
$db->exec("UPDATE communication_message SET status = 'failed' WHERE message_type = 'time_day' AND recipient_email = 'celina@example.invalid'");
// Droit « Komunikacja » sans « Czas pracy » : ni heures ni adresse privée ; l'envoi en erreur reste à traiter.
$office = $erp->user(953, 'ADMINISTRACJA');
$failed = (int) $db->query("SELECT id FROM communication_message WHERE status = 'failed' AND message_type = 'time_day'")->fetchColumn();
$db->exec("UPDATE communication_message SET error_message = 'celina@example.invalid odrzucona' WHERE id = {$failed}");
$seen = fn(string $b) => preg_match('/@example\.invalid|Wejście 0|godziny (pracy|z dnia)|Nieobecność zapisana/u', $b) === 1;
foreach (['/communication/messages' => 200, "/communication/messages?status=failed&period=all" => 200, "/communication/messages/{$failed}" => 404, '/communication/outbox?filter=all' => 200] as $path => $status) {
    $r = $erp->request('GET', $path, $office);
    $check("sans « Czas pracy » : {$path} sans heures ni adresse", $r['status'] === $status && !$seen($r['body']), $r['status']);
    $r = $erp->request('GET', $path, $chief);
    $check("avec « Czas pracy » : {$path} complet", $r['status'] === 200 && $seen($r['body']), $r['status']);
}
$check('envoi en erreur : signalé et renvoyable, sans détail', str_contains($erp->request('GET', '/communication/outbox?filter=all', $office)['body'], 'Wiadomość do pracownika'));
$check('« Wyślij teraz » refusé', $erp->request('POST', "/ajax/communication/messages/{$failed}/send-now", $office)['json']['message'] === 'Nie znaleziono wiadomości.');

$r = $erp->request('POST', $u . '/mail', $chief);
$check('envoi échoué : peut repartir', $r['json']['data']['queued'] === 1 && count($mails()) === 5, $r['body']);

$db->prepare('UPDATE n_time_contact SET email_enc = ? WHERE id_employee = 901')->execute([$cipher->encrypt('ania.nowa@example.invalid')]);
$r = $erp->request('POST', $u . '/mail', $chief);
$all = $mails();
$check('adresse corrigée : les heures repartent à la bonne, comme un premier envoi', $r['json']['data']['queued'] === 1 && end($all)['recipient_email'] === 'ania.nowa@example.invalid' && str_starts_with(end($all)['subject_text'], 'Twoje godziny'), end($all));
$check('personne sans adresse : le message reste à l\'écran', ($r['json']['warning'] ?? null) === true);

// Envoi impossible : la validation reste.
$erp->request('DELETE', $u . '/validate', $chief);
$db->exec('RENAME TABLE n_time_day_mail TO n_time_day_mail_x');
$r = $erp->request('POST', $u . '/validate', $chief, ['mail' => true]);
$check('envoi en panne : jour validé quand même, dit dans le message', $r['status'] === 200 && str_contains($r['json']['message'], 'nie wysłane') && $db->query("SELECT COUNT(*) FROM n_time_day WHERE day = '{$day}'")->fetchColumn() == 1 && count($mails()) === 6 && $r['json']['warning'] === true, $r['body']);
$db->exec('RENAME TABLE n_time_day_mail_x TO n_time_day_mail');

// Mois : page avec la case ; clôture avec envoi des fiches (PDF).
$month = substr($day, 0, 7);
$r = $erp->request('GET', "/ajax/time/month?month={$month}", $chief);
$check('mois : case « fiches » cochée d\'avance', ($r['json']['data']['mail_on_close'] ?? null) === true, $r['status']);
foreach ($r['json']['data']['pending'] ?? [] as $d) $db->exec("INSERT INTO n_time_day (day, validated_by, summary) VALUES ('{$d}', 951, 'test')");
$r = $erp->request('POST', "/ajax/time/months/{$month}/close", $chief, ['mail' => true]);
$sheets = $db->query("SELECT m.recipient_email, a.mime_type FROM communication_message m JOIN communication_message_attachment a ON a.id_message = m.id WHERE m.message_type = 'time_sheet' ORDER BY m.id")->fetchAll();
$check('clôture : une fiche PDF par personne avec adresse', $r['status'] === 200 && count($sheets) === 3 && array_unique(array_column($sheets, 'mime_type')) === ['application/pdf'] && !empty($r['json']['data']['closed']), [$r['json']['message'] ?? $r['body'], count($sheets)]);

$m = $r['json']['data'];
$check('après la clôture : état des e-mails et case toujours là', isset($m['mail']) && ($m['mail_on_close'] ?? null) === true);
// Texte des PDF : L4 et remarques seulement sur la carte imprimée.
$text = function (string $pdf): string { $f = tempnam(sys_get_temp_dir(), 'k'); file_put_contents($f, $pdf); $t = (string) shell_exec('pdftotext -layout ' . escapeshellarg($f) . ' - 2>/dev/null'); unlink($f); return $t; };
$svc = (function () use ($db, $env) { $b = new DI\ContainerBuilder(); $b->addDefinitions([PDO::class => $db, WorkshopConfig::class => new WorkshopConfig(['PRODUCTION_JWT_SECRET' => (string) ($env['PRODUCTION_JWT_SECRET'] ?? '')])]); return $b->build(); })();
$pdf = $svc->get(App\Services\Workshop\Time\TimeSheetPdf::class);
$db->exec("INSERT INTO n_time_note (id_employee, day, kind, reason, note) VALUES (904, '" . date('Y-m-d', $ts - 86400 * ((int) date('N', $ts) === 1 ? 3 : 1)) . "', 'absence', 'inna', 'pobyt w szpitalu')");
$paper = $text($pdf->render([903, 904], $month)['content']);
$sent = $text($pdf->render([903, 904], $month, true)['content']);
$check('carte imprimée : L4 et motif écrits', str_contains($paper, 'Chorobowe') && str_contains($paper, 'szpitalu'), mb_substr($paper, 0, 300));
$check('carte par e-mail : ni L4 ni motif libre', str_contains($sent, 'Nieobecność zapisana') && !preg_match('/L4|horobow|szpital/', $sent), $sent);
$sheetCount = fn() => (int) $db->query("SELECT COUNT(*) FROM communication_message WHERE message_type = 'time_sheet'")->fetchColumn();
$check('mois déjà clôturé : 409, aucun envoi', $erp->request('POST', "/ajax/time/months/{$month}/close", $chief, ['mail' => true])['status'] === 409 && $sheetCount() === 3);
$r = $erp->request('DELETE', "/ajax/time/months/{$month}/close", $chief);
$check('rouvert : la fenêtre de clôture garde sa case', $r['status'] === 200 && ($r['json']['data']['mail_on_close'] ?? null) === true, $r['body']);
$db->exec("UPDATE n_prod_clock SET clock_out = '{$day} 15:20:00' WHERE id = 2");
$r = $erp->request('POST', "/ajax/time/months/{$month}/close", $chief, ['mail' => true]);
$check('reclôturé : seule la carte changée repart', $r['status'] === 200 && $sheetCount() === 4 && $db->query("SELECT recipient_email FROM communication_message WHERE message_type = 'time_sheet' ORDER BY id DESC LIMIT 1")->fetchColumn() === 'bartek@example.invalid', $r['json']['message'] ?? $r['body']);

// Pied du rail.
$page = $erp->request('GET', '/time', $chief)['body'];
$check('rail : opérateur et boîte à configurer', str_contains($page, 'class="at-rail-user"') && str_contains($page, 'Test 951') && str_contains($page, 'Ustaw swój e-mail') && str_contains($page, '/mail/settings'), substr($page, (int) strpos($page, 'at-rail-user"'), 900));
$db->exec("INSERT INTO n_user_mailbox (id_user, email, provider, imap_host, imap_port, imap_security, imap_username, imap_secret, smtp_host, smtp_port, smtp_security, smtp_username, smtp_secret, signature)
    VALUES (951, 'operator@example.invalid', 'other', 'imap.example.invalid', 993, 'ssl', 'o', 'SEKRET-IMAP', 'smtp.example.invalid', 465, 'ssl', 'o', 'SEKRET-SMTP', 'Jan Operator')");
$page = $erp->request('GET', '/time', $chief)['body'];
$check('rail : adresse de l\'opérateur, mode test annoncé, aucun secret', str_contains($page, 'operator@example.invalid') && str_contains($page, 'Tryb testowy — nic nie wychodzi') && !str_contains($page, 'SEKRET'));
$db->exec("UPDATE n_user_mailbox SET last_error = 'x' WHERE id_user = 951");
$check('rail : erreur de boîte visible', str_contains($erp->request('GET', '/time', $chief)['body'], 'Błąd skrzynki'));
$db->exec('RENAME TABLE n_user_mailbox TO n_user_mailbox_x');
$r = $erp->request('GET', '/time', $chief);
$check('rail : table absente, la page s\'ouvre', $r['status'] === 200 && str_contains($r['body'], 'at-rail-user') && !str_contains($r['body'], 'at-rail-mail'), $r['status']);
$check('journal PHP : ni adresse ni erreur fatale', !preg_match('/example\.invalid|Fatal|Uncaught/', $erp->log()), mb_substr($erp->log(), 0, 500));

echo $fail ? "time_day_mail_test: {$fail} FAIL\n" : "time_day_mail_test: OK\n";
exit($fail ? 1 : 0);
