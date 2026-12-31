<?php
declare(strict_types=1);
/*
 * Zakupy i zadania stanowisk : test na bazie jednorazowej (tests/support/test_erp_database.php), nigdy na tej z .env.
 * Analiza kosztów, oferta (walidacja, przeliczenie jednostek), zapytanie ofertowe od utworzenia
 * do rozstrzygnięcia (e-maile tylko w kolejce, z załącznikiem CSV), rejestr NC, okresy i statusy
 * zadań stanowisk.
 *
 *   php tests/purchasing_test.php
 */
require_once __DIR__ . '/../public/vendor/autoload.php';
require_once __DIR__ . '/support/test_erp_database.php';
if (testErpServer() === null) { echo "purchasing_test: SKIPPED (no database server)\n"; exit(0); }
testErpDatabase('erp_purchasing_test', 'testErpSampleData'); // avant init.php et bootstrap.php : base jetable, jamais celle du .env
require_once __DIR__ . '/../App/Core/init.php';

use App\Core\Api\Workshop\ApiException;
use App\Exceptions\CustomException;
use App\Services\Organization\PositionTaskService;
use App\Services\Purchasing\CostOptimizationService;
use App\Services\Purchasing\NcService;
use App\Services\Purchasing\OfferService;
use App\Services\Purchasing\TenderService;
use App\Services\Recipe\RecipeCostRecalculationService;

function expectPurch(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException('FAILED: ' . $message);
}

function apiFields(callable $fn): array
{
    try { $fn(); } catch (ApiException $e) { return array_column($e->fieldErrors(), 'field'); }
    return [];
}

$container = require __DIR__ . '/../App/Core/bootstrap.php';
$pdo = $container->get(PDO::class);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// Surowiec w gramach używany w recepturach, z dostawcą : ceny są przywracane na końcu.
$material = $pdo->query("SELECT rm.* FROM raw_material rm JOIN unit u ON u.id = rm.id_unit AND u.name = 'g'
    WHERE rm.price_per_unit > 0 AND rm.id_current_supplier IS NOT NULL AND rm.package_size_in_base_unit > 0
      AND EXISTS (SELECT 1 FROM flattened_recipe_ingredient f WHERE f.material_id = rm.id) ORDER BY rm.id LIMIT 1")->fetch(PDO::FETCH_ASSOC);
expectPurch((bool) $material, 'a material in grams is available');
$materialId = (int) $material['id'];
$maxMessage = (int) $pdo->query('SELECT COALESCE(MAX(id), 0) FROM communication_message')->fetchColumn();
$maxOccurrence = (int) $pdo->query('SELECT COALESCE(MAX(id), 0) FROM n_task_occurrence')->fetchColumn();
// Wystąpienia, które już są (stanowisko kierownika produkcji ma historię) : stan przywracany w finally.
$savedOccurrences = $pdo->query('SELECT id, status, done_by, done_at, note FROM n_task_occurrence')->fetchAll(PDO::FETCH_ASSOC);
$userId = (int) $pdo->query('SELECT MIN(id) FROM user')->fetchColumn();
$userPosition = $pdo->query("SELECT * FROM n_user_position WHERE id_user = {$userId}")->fetch(PDO::FETCH_ASSOC) ?: null;
// [262] Zadania kierownika produkcji wstrzymane (migracja 162, tylko Czas pracy) : na czas testu aktywne, potem stan przywrócony.
$taskActive = $pdo->query('SELECT id, active FROM n_position_task')->fetchAll(PDO::FETCH_KEY_PAIR);
$pdo->exec("UPDATE n_position_task t JOIN n_position p ON p.id = t.id_position SET t.active = 1
    WHERE p.code = 'KIEROWNIK_PRODUKCJI' AND t.link_path IN ('/workshop/buy', '/workshop/supply#tab=invoices&inv=wizard', '/finances/price-wizard', '/finances/price-wizard#step=2', '/purchasing/cost-review', '/purchasing/supplier-review')");
$supplierIds = [];
$tenderId = null;

try {
    // --- Analiza kosztów
    $costs = $container->get(CostOptimizationService::class);
    $overview = $costs->overview();
    expectPurch($overview['totals']['spend'] > 0, 'annual spend computed from orders × recipes');
    $spends = array_column($overview['rows'], 'spend');
    $sorted = $spends;
    rsort($sorted);
    expectPurch($spends == $sorted, 'rows sorted by spend');
    $detail = $costs->material($materialId);
    expectPurch($detail['unit'] === 'kg' && abs($detail['price'] - $material['price_per_unit'] * 1000) < 0.001, 'grams shown per kg');
    $sim = $costs->simulate($materialId, $detail['price'] * 1.1);
    expectPurch($detail['qty'] <= 0 || $sim['annual_delta'] > 0, 'a 10 % rise increases annual cost');

    // --- Dostawcy testowi z adresem e-mail
    foreach (['A', 'B'] as $suffix) {
        $pdo->prepare("INSERT INTO supplier (name, phone, email, is_active) VALUES (?, '0', ?, 1)")->execute(["TEST dostawca {$suffix}", "dostawca{$suffix}@example.test"]);
        $supplierIds[] = (int) $pdo->lastInsertId();
    }
    $pdo->exec("INSERT INTO supplier (name, phone, email, is_active) VALUES ('TEST bez maila', '0', '', 1)");
    $supplierIds[] = $noMail = (int) $pdo->lastInsertId();

    // --- Oferta : walidacja i jednostki (cena za opakowanie 25 kg)
    $offers = $container->get(OfferService::class);
    $missing = apiFields(fn() => $offers->add(['pack_price' => 'abc'], $userId));
    expectPurch(in_array('supplier_id', $missing, true) && in_array('material_id', $missing, true) && in_array('pack_price', $missing, true) && in_array('pack_size', $missing, true), 'offer: all errors at once');
    $offerId = $offers->add(['supplier_id' => $supplierIds[0], 'material_id' => $materialId, 'pack_price' => '250', 'pack_size' => '25'], $userId);
    $offer = $pdo->query("SELECT * FROM n_mp_offer WHERE id = {$offerId}")->fetch(PDO::FETCH_ASSOC);
    expectPurch((float) $offer['pack_size_base'] === 25000.0 && abs((float) $offer['price_per_base'] - 0.01) < 1e-9, '25 kg pack stored as 25 000 g, 10 zł/kg');
    expectPurch($offer['valid_to'] > $offer['valid_from'], 'default validity applied');
    $offers->reject($offerId);

    // --- Zapytanie ofertowe
    $tenders = $container->get(TenderService::class);
    $errors = apiFields(fn() => $tenders->create(['title' => 'X', 'material_ids' => [$materialId], 'supplier_ids' => [$noMail]], $userId));
    expectPurch($errors === ['supplier_ids'], 'a supplier without e-mail is refused');
    $tenderId = $tenders->create(['title' => 'TEST zapytanie', 'language' => 'pl', 'intro' => 'Dostawy co tydzień.',
        'material_ids' => [$materialId], 'supplier_ids' => array_slice($supplierIds, 0, 2)], $userId);
    $preview = $tenders->preview($tenderId);
    expectPurch(str_contains($preview['body'], $material['name']) && str_contains($preview['body'], 'Dostawy co tydzień.') && str_contains($preview['subject'], 'AO-'), 'preview lists the material and the note');
    expectPurch($tenders->send($tenderId) === 2, 'one e-mail per supplier');
    expectPurch($tenders->send($tenderId) === 0, 'a second send does not repeat invitations');
    $queued = $pdo->query("SELECT m.recipient_email, m.status, a.filename, a.mime_type FROM communication_message m
        JOIN communication_message_attachment a ON a.id_message = m.id WHERE m.id > {$maxMessage} AND m.message_type = 'tender_request' ORDER BY m.id")->fetchAll(PDO::FETCH_ASSOC);
    expectPurch(count($queued) === 2 && $queued[0]['status'] === 'queued' && $queued[0]['mime_type'] === 'text/csv' && str_ends_with($queued[0]['filename'], '.csv'), 'queued with the CSV to fill in');

    // Odpowiedzi : dostawca A tańszy, B droższy niż obecna cena
    $currentKg = (float) $material['price_per_unit'] * 1000;
    expectPurch($tenders->recordReply($tenderId, $supplierIds[0], [['material_id' => $materialId, 'pack_price' => (string) round($currentKg * 0.9 * 10, 2), 'pack_size' => '10']], $userId) === 1, 'reply A saved');
    expectPurch($tenders->recordReply($tenderId, $supplierIds[1], [['material_id' => $materialId, 'pack_price' => (string) round($currentKg * 1.2 * 10, 2), 'pack_size' => '10'], ['material_id' => 999999, 'pack_price' => '1']], $userId) === 1, 'reply B saved, unknown material ignored');
    $refused = false;
    try { $tenders->recordReply($tenderId, $noMail, [['material_id' => $materialId, 'pack_price' => '1', 'pack_size' => '1']], $userId); } catch (CustomException) { $refused = true; }
    expectPurch($refused, 'a supplier not invited cannot reply');
    $matrix = $tenders->detail($tenderId);
    $item = $matrix['items'][0];
    $best = $item['cells'][$supplierIds[0]];
    expectPurch($item['best_offer_id'] === (int) $best['id'] && $item['saving'] >= 0, 'cheapest reply is the best offer');

    // Rozstrzygnięcie : cena A staje się aktualna, B odrzucona, wynik e-mailem
    $result = $tenders->award($tenderId, [$item['id'] => $best['id']], true);
    expectPurch($result['applied'] === [$material['name']] && $result['notified'] === 2, 'award applied and result e-mails queued');
    $after = $pdo->query("SELECT price_per_unit, id_current_supplier FROM raw_material WHERE id = {$materialId}")->fetch(PDO::FETCH_ASSOC);
    // Koszt receptur po najwyższej zatwierdzonej cenie (27/10/2026) : tańsza oferta nie obniża ceny bazowej, zwycięzca zostaje bieżącym dostawcą.
    expectPurch((int) $after['id_current_supplier'] === $supplierIds[0] && abs((float) $after['price_per_unit'] * 1000 - $currentKg) < 0.05, 'winner becomes the current supplier, base price kept (highest validated)');
    $statuses = $pdo->query("SELECT id_supplier, status FROM n_mp_offer WHERE id_tender = {$tenderId}")->fetchAll(PDO::FETCH_KEY_PAIR);
    expectPurch($statuses[$supplierIds[0]] === 'accepted' && $statuses[$supplierIds[1]] === 'rejected', 'winner accepted, other refused');
    expectPurch($pdo->query("SELECT status FROM n_tender WHERE id = {$tenderId}")->fetchColumn() === 'awarded', 'tender closed');
    $awardMails = $pdo->query("SELECT body_text FROM communication_message WHERE id > {$maxMessage} AND message_type = 'tender_award' ORDER BY id")->fetchAll(PDO::FETCH_COLUMN);
    expectPurch(count($awardMails) === 2 && str_contains(implode("\n", $awardMails), 'Wybraliśmy Państwa ofertę') && str_contains(implode("\n", $awardMails), 'nie wybraliśmy'), 'winner and loser get their own result');

    // --- NC
    $nc = $container->get(NcService::class);
    $errors = apiFields(fn() => $nc->save(['severity' => 'huge'], null, $userId));
    expectPurch(in_array('source', $errors, true) && in_array('description', $errors, true) && in_array('severity', $errors, true), 'NC: required fields and choices checked');
    $ncId = $nc->save(['source' => 'supplier_delivery', 'supplier_id' => $supplierIds[0], 'material_id' => $materialId, 'description' => 'TEST: uszkodzone worki', 'quantity' => '12.5', 'unit' => 'kg'], null, $userId);
    $row = $pdo->query("SELECT number, status, closed_at FROM n_nc WHERE id = {$ncId}")->fetch(PDO::FETCH_ASSOC);
    expectPurch(preg_match('/^NC-\d{4}-\d{3}$/', $row['number']) === 1 && $row['status'] === 'open' && $row['closed_at'] === null, 'NC numbered and open');
    $nc->save(['status' => 'closed', 'root_cause' => 'Transport', 'corrective_action' => 'Palety foliowane'], $ncId, $userId);
    expectPurch($pdo->query("SELECT closed_at FROM n_nc WHERE id = {$ncId}")->fetchColumn() !== null, 'closing sets the date');
    $nc->save(['status' => 'in_progress'], $ncId, $userId);
    expectPurch($pdo->query("SELECT closed_at FROM n_nc WHERE id = {$ncId}")->fetchColumn() === null, 'reopening clears it');

    // --- Zadania stanowisk : okresy
    $tasks = $container->get(PositionTaskService::class);
    $wed = new DateTimeImmutable('2026-10-21');
    expectPurch($tasks->period('daily', $wed) === ['key' => '2026-10-21', 'due' => '2026-10-21'], 'daily on a workday');
    expectPurch($tasks->period('daily', new DateTimeImmutable('2026-10-24')) === null, 'no daily task on Saturday (default workdays)');
    expectPurch($tasks->period('weekly', $wed) === ['key' => '2026-W43', 'due' => '2026-10-23'], 'weekly: ISO week, due Friday');
    expectPurch($tasks->period('weekly', new DateTimeImmutable('2027-01-01')) === ['key' => '2026-W53', 'due' => '2027-01-01'], 'ISO week year at new year');
    expectPurch($tasks->period('monthly', $wed) === ['key' => '2026-10', 'due' => '2026-10-31'], 'monthly: end of month');
    expectPurch($tasks->period('quarterly', $wed) === ['key' => '2026-Q4', 'due' => '2026-12-31'], 'quarterly: end of quarter');
    expectPurch($tasks->period('quarterly', new DateTimeImmutable('2026-02-10')) === ['key' => '2026-Q1', 'due' => '2026-03-31'], 'Q1 ends 31.03');

    // Moje zadania : stanowisko z zadaniami zakupów (od migracji 140 kierownik produkcji ; od 147 « Zakupy tygodnia » obejmuje
    // oferty i dostawców pozycji), wtorek → środa (zaległe), zrobione, pominięte z powodem.
    $buyer = $pdo->query("SELECT p.id, p.name_pl FROM n_position p JOIN n_position_task t ON t.id_position = p.id AND t.active = 1
        WHERE t.link_path = '/workshop/buy' ORDER BY p.active DESC, p.id LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    $positionId = (int) $buyer['id'];
    $tasks->assign($userId, ['position_id' => $positionId]);
    $tue = $tasks->myTasks($userId, new DateTimeImmutable('2026-10-20'));
    expectPurch($tasks->period('weekly', $wed, 1) === ['key' => '2026-W43', 'due' => '2026-10-19'], 'weekly with a due weekday (Monday)');
    // 147 : « Wgrać faktury » (UPLOAD) w zadaniu kreatora faktur (CENY) ; w UPLOAD tylko zadania miesięczne (PPWR, stany magazynowe).
    expectPurch(array_values(array_intersect(array_keys($tue['groups']), ['CENY', 'MARZE', 'UPLOAD', 'JAKOSC'])) === ['CENY', 'MARZE', 'UPLOAD', 'JAKOSC'], 'tasks grouped by category (category order)');
    expectPurch(array_unique(array_column(array_column($tue['groups']['UPLOAD']['items'], 'task'), 'frequency')) === ['monthly'], 'no weekly « upload invoices » task next to the invoice wizard');
    $items = array_merge(...array_map(fn($g) => $g['items'], array_values($tue['groups'])));
    $first = fn(array $items, string $frequency) => array_values(array_filter($items, fn($it) => $it['task']['frequency'] === $frequency))[0];
    expectPurch($first($items, 'daily')['frequency'] === 'Codziennie' && $tue['groups']['CENY']['icon'] === 'bi-tag', 'item shows its frequency, group its icon');
    $daily = $first($items, 'daily')['occurrence'];
    expectPurch($daily['period_key'] === '2026-10-20' && $daily['status'] === 'open', 'daily occurrence created on first view');
    // 149 [230] : « Kontrola przyjęć dnia » zalicza się sama w dzień bez dostaw (kreator) — nie jest zaległa.
    $dailyTue = array_values(array_filter($items, fn($it) => $it['task']['frequency'] === 'daily' && ($it['task']['auto_code'] ?? null) !== 'receiving_checked'));
    $wedBoard = $tasks->myTasks($userId, $wed);
    // [287] Bez powtórzeń : zaległe terminy przy zadaniu (item['late']), nie w osobnej liście.
    $lateOf = fn(array $board) => array_merge(...array_map(fn($it) => $it['late'] ?? [], array_merge(...array_map(fn($g) => $g['items'], array_values($board['groups'])))));
    $wedLate = $lateOf($wedBoard);
    expectPurch($wedBoard['overdue'] === [] && $wedBoard['counts']['overdue'] === count($dailyTue) && count($wedLate) === count($dailyTue)
        && array_unique(array_column($wedLate, 'period_key')) === ['2026-10-20'], "yesterday's open tasks are overdue (shown on the task)");
    foreach ($dailyTue as $it) $tasks->setStatus((int) $it['occurrence']['id'], ['status' => 'done'], $userId);
    expectPurch($lateOf($tasks->myTasks($userId, $wed)) === [], 'done → no longer overdue');
    $weekly = $first(array_merge(...array_map(fn($g) => $g['items'], array_values($wedBoard['groups']))), 'weekly')['occurrence'];
    $needsNote = false;
    try { $tasks->setStatus((int) $weekly['id'], ['status' => 'skipped'], $userId); } catch (CustomException) { $needsNote = true; }
    expectPurch($needsNote, 'skipping needs a reason');
    $tasks->setStatus((int) $weekly['id'], ['status' => 'skipped', 'note' => 'Brak ofert w tym tygodniu'], $userId);
    $sheet = $tasks->userSheet($userId, $wed);
    expectPurch(count($sheet['history']) >= 2 && $sheet['user']['position_name'] === $buyer['name_pl'], 'user sheet shows position and history');

    echo "purchasing_test: OK\n";
} finally {
    $restoreActive = $pdo->prepare('UPDATE n_position_task SET active = ? WHERE id = ?');
    foreach ($taskActive as $tid => $act) $restoreActive->execute([$act, $tid]);
    // Przywrócenie : ceny, historia, koszty receptur, dane testowe, wiadomości w kolejce.
    $pdo->prepare('UPDATE raw_material SET price_per_unit = ?, id_current_supplier = ?, package_size_in_base_unit = ? WHERE id = ?')
        ->execute([$material['price_per_unit'], $material['id_current_supplier'], $material['package_size_in_base_unit'], $materialId]);
    $container->get(RecipeCostRecalculationService::class)->recalculateForMaterial($materialId);
    if ($tenderId) $pdo->exec("DELETE FROM n_tender WHERE id = {$tenderId}");
    if ($supplierIds) {
        $in = implode(',', $supplierIds);
        $pdo->exec("DELETE FROM raw_material_price_changelog WHERE id_supplier IN ({$in})");
        $pdo->exec("DELETE FROM n_mp_offer WHERE id_supplier IN ({$in})");
        $pdo->exec("DELETE FROM n_nc WHERE id_supplier IN ({$in})");
        $pdo->exec("DELETE FROM supplier WHERE id IN ({$in})");
    }
    foreach (['communication_message_attachment', 'communication_message_attempt'] as $table) {
        $pdo->exec("DELETE FROM {$table} WHERE id_message > {$maxMessage}");
    }
    $pdo->exec("DELETE FROM communication_message WHERE id > {$maxMessage}");
    $pdo->exec("DELETE FROM n_task_occurrence WHERE id > {$maxOccurrence}");
    $restore = $pdo->prepare('UPDATE n_task_occurrence SET status = ?, done_by = ?, done_at = ?, note = ? WHERE id = ?');
    foreach ($savedOccurrences as $o) $restore->execute([$o['status'], $o['done_by'], $o['done_at'], $o['note'], $o['id']]);
    $pdo->exec("DELETE FROM n_user_position WHERE id_user = {$userId}");
    if ($userPosition) {
        $pdo->prepare('INSERT INTO n_user_position (id_user, id_position, since) VALUES (?, ?, ?)')->execute([$userId, $userPosition['id_position'], $userPosition['since']]);
    }
}
