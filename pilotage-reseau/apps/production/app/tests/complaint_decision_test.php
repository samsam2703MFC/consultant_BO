<?php
/**
 * Décision d'une réclamation (C1, C2 ; repris de ProductionApp, legacy_complaint_replacement_test) : une décision répétée ne
 * remet pas les produits à envoyer, la quantité est contrôlée ici aussi, et la date réelle de l'acceptation est écrite.
 *
 *   php tests/complaint_decision_test.php
 *
 * Vraies transactions sur une base jetable (erp_reclamations_decision_test) ; la migration 285 y passe deux fois.
 */
declare(strict_types=1);
require __DIR__ . '/../public/vendor/autoload.php';

use App\Core\TransactionManager;
use App\Repositories\Complaint\ComplaintRepository;
use App\Repositories\Complaint\ComplaintShopSyncRepository;
use App\Repositories\Complaint\Product\ComplaintProductPendingRepository;
use App\Services\Client\Complaint\ComplaintService;
use App\Services\Workshop\Migration\MigrationRunner;

try {
    $pdo = new PDO((getenv('TFB_TEST_DSN') ?: 'mysql:unix_socket=/run/mysqld/mysqld.sock') . ';charset=utf8mb4', getenv('TFB_TEST_USER') ?: 'root',
        getenv('TFB_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
} catch (PDOException $e) {
    echo "complaint_decision_test: SKIPPED (no database: {$e->getMessage()})\n";
    exit(0);
}
$db = 'erp_reclamations_decision_test';
$pdo->exec("DROP DATABASE IF EXISTS {$db}");
$pdo->exec("CREATE DATABASE {$db} CHARACTER SET utf8mb4");
$pdo->exec("USE {$db}");
register_shutdown_function(fn() => $pdo->exec("DROP DATABASE IF EXISTS {$db}"));

$n = 0; $fail = 0;
$check = function (bool $ok, string $label) use (&$n, &$fail) { $n++; if (!$ok) $fail++; echo ($ok ? 'ok   ' : 'FAIL ') . $label . "\n"; };
$err = function (callable $f): string { try { $f(); return ''; } catch (Throwable $e) { return $e->getMessage() . '/' . $e->getCode(); } };

$pdo->exec("CREATE TABLE complaint (id INT AUTO_INCREMENT PRIMARY KEY, id_customer INT, id_product INT NULL, complaint_type ENUM('PRODUCT','NON_PRODUCT') NOT NULL DEFAULT 'PRODUCT',
    acceptance_status ENUM('NEW','IN_REVIEW','ACCEPTED','REJECTED') NULL, accepted_quantity INT NULL, product_quantity INT NULL, compensation_method ENUM('REFUND','REPLACEMENT','CREDIT') NULL,
    production_response TEXT NULL, reported_at DATETIME NULL, acceptance_timestamp DATETIME DEFAULT CURRENT_TIMESTAMP, closed_on DATETIME NULL, delivery_withdrawn_at DATETIME NULL) ENGINE=InnoDB");
$pdo->exec('CREATE TABLE complaint_product_pending (id INT AUTO_INCREMENT PRIMARY KEY, id_customer INT, id_final_product INT, pending_product_qty INT, UNIQUE KEY (id_customer, id_final_product)) ENGINE=InnoDB');
$pdo->exec("CREATE TABLE n_prod_param (code VARCHAR(64) PRIMARY KEY, value TEXT NOT NULL, default_value TEXT NOT NULL, value_type ENUM('int','decimal','string','bool','time','json') NOT NULL,
    unit VARCHAR(16) NULL, description_pl VARCHAR(255) NOT NULL, description_fr VARCHAR(255) NOT NULL)");
$pdo->exec("INSERT INTO complaint (id, id_customer, id_product, complaint_type, acceptance_status, accepted_quantity, product_quantity, reported_at, acceptance_timestamp, delivery_withdrawn_at) VALUES
    (7, 9, 42, 'PRODUCT', 'NEW', NULL, 10, '2026-11-01 08:00:00', '2026-11-02 08:00:00', NULL), (8, 9, NULL, 'NON_PRODUCT', 'NEW', NULL, NULL, NULL, NOW(), NULL),
    (9, 9, 43, 'PRODUCT', NULL, NULL, 10, NULL, NOW(), NULL), (10, 9, NULL, 'NON_PRODUCT', 'ACCEPTED', NULL, NULL, '2026-10-01 08:00:00', '2026-10-02 08:00:00', NULL),
    (11, 9, 44, 'PRODUCT', 'IN_REVIEW', NULL, 4, NULL, NOW(), NULL), (12, 9, NULL, 'NON_PRODUCT', 'IN_REVIEW', NULL, NULL, NULL, NOW(), '2026-11-05 08:00:00')");

$migration = MigrationRunner::splitStatements((string) file_get_contents(__DIR__ . '/../migrations/tfb/285_complaint_decision_date.sql'));
for ($k = 0; $k < 2; $k++) foreach ($migration as $sql) $pdo->exec($sql);
$row = fn(int $id) => $pdo->query("SELECT * FROM complaint WHERE id = {$id}")->fetch();
$pending = fn(int $product = 42) => (int) $pdo->query("SELECT SUM(pending_product_qty) FROM complaint_product_pending WHERE id_final_product = {$product}")->fetchColumn();
$check($row(10)['accepted_at'] === null, 'migration 285, two passes : an older acceptance keeps an unknown date');
$sync = new ComplaintShopSyncRepository($pdo);
$check($sync->strictContract() === false && (int) $pdo->query("SELECT COUNT(*) FROM n_prod_param WHERE code = 'complaints.shop_strict'")->fetchColumn() === 1, 'new shop message off by default');
$pdo->exec("UPDATE n_prod_param SET value = '1' WHERE code = 'complaints.shop_strict'");
$check($sync->strictContract() === true, 'and on when the setting says so');

$pendingRepo = new class($pdo) extends ComplaintProductPendingRepository {
    public bool $fail = false;
    public function insertProduct($data) { return $this->fail ? false : parent::insertProduct($data); }
};
$service = (new ReflectionClass(ComplaintService::class))->newInstanceWithoutConstructor();
foreach (['transactionManager' => new TransactionManager($pdo), 'complaintRepository' => new ComplaintRepository($pdo), 'complaintProductPendingRepository' => $pendingRepo] as $p => $v) {
    (new ReflectionProperty(ComplaintService::class, $p))->setValue($service, $v);
}

// Décision répétée : double clic, réponse perdue.
$input = ['acceptance_status' => 'ACCEPTED', 'accepted_quantity' => 5, 'compensation_method' => 'REPLACEMENT', 'production_response' => 'Uznano'];
$service->update(7, $input);
$check($pending() === 5 && $row(7)['accepted_at'] !== null && abs(strtotime($row(7)['accepted_at']) - time()) < 5, 'acceptance : 5 pieces to send, real date written');
$check($row(7)['acceptance_timestamp'] === '2026-11-02 08:00:00', 'date of arrival in the ERP unchanged');
$pdo->exec("UPDATE complaint SET accepted_at = '2020-01-02 03:04:05' WHERE id = 7");
$service->update(7, $input); $service->update(7, $input);
$check($pending() === 5, 'the same decision again : nothing more to send');
$service->update(7, ['production_response' => 'Doprecyzowanie']);
$check($pending() === 5, 'comment only : nothing more to send');
$service->update(7, ['accepted_quantity' => '7']);
$check($pending() === 7 && (int) $row(7)['accepted_quantity'] === 7, 'quantity raised to 7 : only the 2 extra pieces');
$check($row(7)['accepted_at'] === '2020-01-02 03:04:05', 'repeat, comment and quantity keep the acceptance date');
foreach ([['accepted_quantity' => 3], ['acceptance_status' => 'REJECTED'], ['compensation_method' => 'REFUND'], ['acceptance_status' => 'IN_REVIEW']] as $c) {
    $check($err(fn() => $service->update(7, $c)) === 'REPLACEMENT_CORRECTION_REQUIRES_REVIEW/409', 'accepted replacement not lowered : ' . json_encode($c));
}
$check($pending() === 7 && $row(7)['acceptance_status'] === 'ACCEPTED', 'refused correction : decision and quantity unchanged');

// Contrôles côté serveur.
foreach ([-1, 1.5, 11, true, 'bad', null] as $q) {
    $check($err(fn() => $service->update(7, ['accepted_quantity' => $q])) === 'INVALID_COMPLAINT_ACCEPTED_QUANTITY/400', 'quantity refused : ' . json_encode($q));
}
$check($err(fn() => $service->update(11, ['acceptance_status' => 'ACCEPTED'])) === 'INVALID_COMPLAINT_ACCEPTED_QUANTITY/400', 'acceptance without quantity refused');
foreach ([[], ['closed_on' => '2026-01-01'], ['id_customer' => 1], ['acceptance_status' => 'DONE'], ['acceptance_status' => null], ['production_response' => ['x']]] as $bad) {
    $check($err(fn() => $service->update(7, $bad)) === 'INVALID_COMPLAINT_UPDATE/400', 'refused : ' . json_encode($bad));
}
$check($err(fn() => $service->update(7, ['compensation_method' => 'OTHER'])) === 'INVALID_COMPLAINT_COMPENSATION/400', 'unknown compensation refused');
$check($err(fn() => $service->update(8, ['accepted_quantity' => 1])) === 'INVALID_COMPLAINT_UPDATE/400', 'no quantity on a complaint without product');
$check($err(fn() => $service->update(12, ['acceptance_status' => 'ACCEPTED'])) === 'PALLET_ALREADY_FOUND/409', 'pallet found by the shop : still refused');
$check($err(fn() => $service->update(999, $input)) === 'COMPLAINT_NOT_FOUND/404', 'unknown complaint');

// Échec de l'inscription « à envoyer » : rien n'est enregistré.
$pendingRepo->fail = true;
$check(str_starts_with($err(fn() => $service->update(9, $input)), 'UPDATE_COMPLAINT_ERROR') && $row(9)['acceptance_status'] === null && $row(9)['accepted_at'] === null, 'failed allocation : status and date rolled back');
$pendingRepo->fail = false;

// Refus, réclamation sans produit, ancienne acceptation.
$service->update(11, ['acceptance_status' => 'REJECTED', 'accepted_quantity' => 3, 'production_response' => 'Brak zdjęć']);
$check((int) $row(11)['accepted_quantity'] === 0 && $row(11)['closed_on'] !== null && $row(11)['accepted_at'] === null, 'rejection : 0 accepted, closing date, no acceptance date');
$pdo->exec("UPDATE complaint SET closed_on = '2020-01-02 03:04:05' WHERE id = 11");
$service->update(11, ['acceptance_status' => 'REJECTED', 'production_response' => 'Brak zdjęć.']);
$check($row(11)['closed_on'] === '2020-01-02 03:04:05', 'rejection repeated : first closing date kept');
$service->update(8, ['acceptance_status' => 'ACCEPTED', 'production_response' => 'Rozpatrzono']);
$check($row(8)['accepted_at'] !== null && $pending() === 7, 'complaint without product : date, nothing to send');
$service->update(10, ['acceptance_status' => 'ACCEPTED', 'production_response' => 'Uzupełniony komentarz']);
$check($row(10)['accepted_at'] === null, 'older acceptance repeated : no invented date');

// Date de décision lue par le graphique, le détail et le rapport du mois.
$at = $pdo->query('SELECT id, ' . ComplaintRepository::decidedAtSql('c') . ' AS d FROM complaint c')->fetchAll(PDO::FETCH_KEY_PAIR);
$check($at[7] === '2020-01-02 03:04:05' && $at[11] === '2020-01-02 03:04:05' && $at[10] === null && $at[9] === null, 'decision date : accepted_at, closed_on, or unknown — never the arrival date');

echo $fail ? "{$fail} FAIL\n" : "all ok ({$n})\n";
exit($fail ? 1 : 0);
