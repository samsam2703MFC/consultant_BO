<?php
/**
 * [465] Instrukcje receptur sur les tablettes (lot B1, maquettes 3, 4, 5) :
 *  - tablette du groupe : GET /kiosk/recipe-instructions/{id} (version APPROUVÉE seulement, brouillon et raisons pour qui a
 *    le droit), POST …/steps et …/quality (droit « recipe_instructions » vérifié par le poste de la personne badgée, 403
 *    RECIPE_INSTRUCTION_RIGHT avec un message polonais sinon ; étape et référence dans le brouillon avec la personne,
 *    photo « tablet » ; raison obligatoire pour « Niedobry »), photos en data URL ;
 *  - tablette jakości : références Dobry / Niedobry de la recette approuvée dans la partie, raisons du produit (sinon
 *    liste active), « Niedobry » sans raison refusé, raison enregistrée dans n_qc_control.reason_code ;
 *  - routes, OpenAPI, traductions (API et écrans), écran de la tablette (module, crochets, pas de pastille ni cercle).
 *
 *   php tests/recipe_instruction_kiosk_test.php
 *
 * Base : TFB_TEST_DSN (défaut mysql:unix_socket=/run/mysqld/mysqld.sock), TFB_TEST_USER (root), TFB_TEST_PASS (vide).
 * Base erp_recipe_instruction_kiosk_test recréée puis supprimée (RIK_KEEP=1 : gardée). Aucun appel réseau.
 */
declare(strict_types=1);
require_once __DIR__ . '/../public/vendor/autoload.php';
require_once __DIR__ . '/../App/Core/functions.php';

use App\Core\Api\Workshop\{ApiContext, ApiException, Jwt, Translator, WorkshopApiKernel, WorkshopConfig};
use App\Core\Routes\Api\WorkshopApiRoutes;
use App\Services\Recipe\RecipeInstructionService;
use App\Services\Workshop\Execution\{KioskAuthService, KioskInstructionService};
use App\Services\Workshop\Migration\MigrationRunner;
use App\Services\Workshop\Quality\QualityRoundService;
use Symfony\Component\HttpFoundation\Request;

$dsn = getenv('TFB_TEST_DSN') ?: 'mysql:unix_socket=/run/mysqld/mysqld.sock';
$dbName = 'erp_recipe_instruction_kiosk_test';
$pdo = new PDO($dsn . ';charset=utf8mb4', getenv('TFB_TEST_USER') ?: 'root', getenv('TFB_TEST_PASS') ?: '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$pdo->exec("DROP DATABASE IF EXISTS {$dbName}");
$pdo->exec("CREATE DATABASE {$dbName} CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
$pdo->exec("USE {$dbName}");
$pdo->exec("SET time_zone = '" . date('P') . "'");

// Schéma de la tablette jakości (comme tests/quality_tablet_test.php), puis ce que lit l'instruction de la recette.
foreach ([
    'CREATE TABLE user (id INT PRIMARY KEY, login VARCHAR(40), displayed_name VARCHAR(80) NULL, email VARCHAR(120) NULL)',
    "CREATE TABLE n_prod_group (id INT PRIMARY KEY, code VARCHAR(32), name_pl VARCHAR(100), name_fr VARCHAR(100), color CHAR(7) NOT NULL DEFAULT '#8D1D2C', sort_order INT DEFAULT 0, active TINYINT DEFAULT 1)",
    'CREATE TABLE production_employee (id INT PRIMARY KEY, name VARCHAR(50), surname VARCHAR(50), id_section INT NULL)',
    'CREATE TABLE n_position (id INT PRIMARY KEY, code VARCHAR(40), name_pl VARCHAR(80), sort_order INT DEFAULT 0, active TINYINT DEFAULT 1)',
    'CREATE TABLE n_prod_employee (id INT PRIMARY KEY, id_production_employee INT NOT NULL, id_primary_group INT NULL, active TINYINT DEFAULT 1, id_position INT NULL)',
    'CREATE TABLE n_prod_employee_credential (id_employee INT PRIMARY KEY, badge_hash CHAR(64) NULL, pin_hash VARCHAR(255) NULL, pin_lookup CHAR(64) NULL, pin_conflict TINYINT NOT NULL DEFAULT 0,
        failed_attempts INT DEFAULT 0, locked_until DATETIME NULL, biometric_consent TINYINT DEFAULT 0)',
    'CREATE TABLE n_prod_clock (id INT AUTO_INCREMENT PRIMARY KEY, id_employee INT, clock_in DATETIME, clock_out DATETIME NULL)',
    'CREATE TABLE n_prod_phone (id INT AUTO_INCREMENT PRIMARY KEY, id_employee INT, revoked_at DATETIME NULL)',
    'CREATE TABLE n_prod_team (id INT PRIMARY KEY, id_group INT, active TINYINT DEFAULT 1)',
    'CREATE TABLE n_prod_team_member (id INT AUTO_INCREMENT PRIMARY KEY, id_team INT, id_employee INT, valid_from DATE NULL, valid_to DATE NULL)',
    "CREATE TABLE n_prod_device (id INT PRIMARY KEY, name VARCHAR(100), id_group INT NULL, active TINYINT, token_hash VARCHAR(64) NULL, mode VARCHAR(16) NULL, id_carrier_vehicle INT NULL,
        last_seen_at DATETIME NULL, pin_failed SMALLINT NOT NULL DEFAULT 0, pin_locked_until DATETIME NULL)",
    "CREATE TABLE n_prod_param (code VARCHAR(64) PRIMARY KEY, value TEXT NOT NULL, default_value TEXT NOT NULL, value_type ENUM('int','decimal','string','bool','time','json') NOT NULL,
        unit VARCHAR(16) NULL, description_pl VARCHAR(255) NOT NULL, description_fr VARCHAR(255) NOT NULL, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_by INT NULL)",
    'CREATE TABLE n_prod_audit_log (id INT AUTO_INCREMENT PRIMARY KEY, id_user INT NULL, action VARCHAR(64), entity VARCHAR(64), entity_id VARCHAR(64) NULL,
        before_json TEXT NULL, after_json TEXT NULL, request_id VARCHAR(64) NULL, created_at DATETIME DEFAULT CURRENT_TIMESTAMP)',
    'CREATE TABLE unit (id INT PRIMARY KEY, name VARCHAR(20))',
    'CREATE TABLE category_material (id INT PRIMARY KEY, id_group INT NULL)',
    'CREATE TABLE raw_material (id INT PRIMARY KEY, name VARCHAR(100), name_fr VARCHAR(100) NULL, id_unit INT NULL, id_category INT NULL)',
    'CREATE TABLE supplier (id INT PRIMARY KEY, name VARCHAR(100))',
    'CREATE TABLE category_product (id INT PRIMARY KEY, name VARCHAR(100))',
    'CREATE TABLE product_recipe (id INT PRIMARY KEY, name VARCHAR(100), yield_quantity DECIMAL(12,3) DEFAULT 1, id_unit INT NULL)',
    'CREATE TABLE final_product (id INT PRIMARY KEY, name VARCHAR(100), id_recipe INT NULL, id_category INT NULL, ppc INT NULL, weight DECIMAL(10,2) NULL, shelf_life INT NULL, active TINYINT DEFAULT 1)',
    'CREATE TABLE flattened_recipe_ingredient (recipe_id INT, material_id INT, quantity DECIMAL(14,3))',
    'CREATE TABLE product_recipe_connection (id INT AUTO_INCREMENT PRIMARY KEY, parent_recipe_id INT, child_recipe_id INT NULL, child_ingredient_id INT NULL, quantity DECIMAL(14,3))',
    'CREATE TABLE n_recipe_producer (id_recipe INT PRIMARY KEY, id_group INT NOT NULL, lead_days TINYINT NULL)',
    "CREATE TABLE n_prod_item (id INT PRIMARY KEY, item_type ENUM('product','semi') NOT NULL, id_final_product INT NULL, id_recipe INT NULL, base_unit VARCHAR(8) NOT NULL DEFAULT 'szt')",
    'CREATE TABLE n_prod_product_settings (id_item INT PRIMARY KEY, id_primary_group INT NULL, batch_multiple DECIMAL(12,3) NULL)',
    "CREATE TABLE n_prod_output (id BIGINT AUTO_INCREMENT PRIMARY KEY, work_date DATE NOT NULL, id_group INT NOT NULL, id_item INT NOT NULL, quantity DECIMAL(12,3) NOT NULL, lot_code VARCHAR(32) NOT NULL,
        id_employee INT NULL, id_device INT NULL, client_uuid CHAR(36) NULL, note VARCHAR(255) NULL, qc_status ENUM('ok','nc') NULL, qc_at DATETIME NULL, qc_employee INT NULL, qc_note VARCHAR(255) NULL,
        id_nc INT NULL, cancelled_at DATETIME NULL, cancelled_by INT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY (lot_code))",
    'CREATE TABLE n_prod_output_lot (id BIGINT AUTO_INCREMENT PRIMARY KEY, id_output BIGINT NOT NULL, id_material INT NOT NULL, quantity DECIMAL(14,3) NULL, lot_number VARCHAR(64) NULL, best_before DATE NULL,
        id_photo BIGINT NULL, ocr_text TEXT NULL, id_employee INT NULL, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY (id_output, id_material))',
    'CREATE TABLE n_prod_output_component (id BIGINT AUTO_INCREMENT PRIMARY KEY, id_output BIGINT NOT NULL, id_recipe INT NOT NULL, id_source_output BIGINT NULL, quantity DECIMAL(14,3) NULL, unit VARCHAR(8) NULL,
        id_employee INT NULL, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY (id_output, id_recipe))',
    'CREATE TABLE n_prod_lot_photo (id BIGINT AUTO_INCREMENT PRIMARY KEY, mime VARCHAR(32) NOT NULL, bytes INT NOT NULL, sha256 CHAR(64) NOT NULL, image MEDIUMBLOB NOT NULL, id_device INT NULL,
        id_employee INT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP)',
    "CREATE TABLE n_inv (id INT AUTO_INCREMENT PRIMARY KEY, source ENUM('ksef','pdf') DEFAULT 'ksef', id_supplier INT NULL, number VARCHAR(80), issue_date DATE NULL,
        status VARCHAR(20) DEFAULT 'open', kind VARCHAR(20) DEFAULT 'goods', created_at DATETIME DEFAULT CURRENT_TIMESTAMP)",
    'CREATE TABLE n_inv_line (id INT AUTO_INCREMENT PRIMARY KEY, id_inv INT, line_no SMALLINT, name VARCHAR(200), quantity DECIMAL(14,3), unit VARCHAR(20), id_raw_material INT NULL, factor DECIMAL(14,6) NULL)',
    'CREATE TABLE n_po (id INT AUTO_INCREMENT PRIMARY KEY, id_supplier INT)',
    'CREATE TABLE n_po_line (id INT AUTO_INCREMENT PRIMARY KEY, id_po INT, id_raw_material INT)',
    'CREATE TABLE n_po_receipt (id INT AUTO_INCREMENT PRIMARY KEY, id_po_line INT, received_on DATE, quantity DECIMAL(14,3), lot_number VARCHAR(64) NULL, best_before DATE NULL)',
    "CREATE TABLE n_wizard_done (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, code VARCHAR(40) NOT NULL, day DATE NOT NULL, summary VARCHAR(255) NULL, done_by INT NULL, done_at DATETIME NOT NULL, UNIQUE KEY (code, day))",
    "CREATE TABLE n_nc (id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, number VARCHAR(20) NOT NULL, reported_at DATE NOT NULL, source ENUM('supplier_delivery','production','customer','internal') NOT NULL,
        id_supplier INT NULL, id_raw_material INT NULL, id_final_product INT NULL, id_prod_group INT NULL, description TEXT NOT NULL, severity ENUM('minor','major','critical') NOT NULL DEFAULT 'minor',
        quantity DECIMAL(12,3) NULL, unit VARCHAR(16) NULL, immediate_action TEXT NULL, root_cause TEXT NULL, corrective_action TEXT NULL, cost_impact DECIMAL(12,2) NULL,
        status ENUM('open','in_progress','closed') NOT NULL DEFAULT 'open', owner_user INT NULL, due_date DATE NULL, closed_at DATETIME NULL, created_by INT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY (number))",
    'CREATE TABLE customer (id INT PRIMARY KEY, company VARCHAR(120))',
    "CREATE TABLE carton_stock (id_carton INT AUTO_INCREMENT PRIMARY KEY, id_product INT, status TINYINT, date_add DATE, date_pallet DATETIME NULL, expiration_date DATE DEFAULT '2000-01-01', batch_number VARCHAR(20) NULL)",
    'CREATE TABLE carton_pallet_connection (id_key INT AUTO_INCREMENT PRIMARY KEY, id_carton INT, id_palet INT)',
    'CREATE TABLE palets_delivery (id_palet INT AUTO_INCREMENT PRIMARY KEY, id_customer INT, delivery_date DATE, status INT, last_update_date DATETIME NULL)',
    'CREATE TABLE document_wdt (id INT PRIMARY KEY, doc_num VARCHAR(40), id_customer INT, established_date DATE)',
    'CREATE TABLE document_wdt_product (id INT AUTO_INCREMENT PRIMARY KEY, id_document_wdt INT, id_product INT)',
    'CREATE TABLE customer_order (id INT PRIMARY KEY, id_customer INT, expected_shipping_date DATETIME, status INT, is_freebie TINYINT NULL)',
    'CREATE TABLE customer_order_product (id INT AUTO_INCREMENT PRIMARY KEY, id_order INT, id_product INT, quantity_carton DECIMAL(10,2))',
] as $sql) $pdo->exec($sql);
$migrate = function (string $file) use ($pdo) { foreach (MigrationRunner::splitStatements((string) file_get_contents(__DIR__ . '/../migrations/tfb/' . $file)) as $sql) $pdo->exec($sql); };
// 209 : ses tables et colonnes seulement (registre des lots, échantillons) — pas la tâche du poste.
foreach (MigrationRunner::splitStatements((string) file_get_contents(__DIR__ . '/../migrations/tfb/209_material_lots_samples.sql')) as $sql) {
    if (preg_match('/^\s*(CREATE TABLE|SET @|PREPARE|EXECUTE|DEALLOCATE)/', $sql)) $pdo->exec($sql);
}
$migrate('150_team_tasks_reminders.sql');
for ($k = 0; $k < 2; $k++) { $migrate('250_quality_round.sql'); $migrate('251_lot_hold.sql'); }
foreach ([
    'ALTER TABLE product_recipe ADD COLUMN id_type INT NOT NULL DEFAULT 2',
    'CREATE TABLE n_page_access (id_position INT, page_key VARCHAR(40), PRIMARY KEY (id_position, page_key))',
    'CREATE TABLE product_recipe_preparation_step (id INT AUTO_INCREMENT PRIMARY KEY, recipe_id INT, step_number INT, step_description TEXT)',
    'CREATE TABLE product_recipe_prepare_instruction_connection (id INT AUTO_INCREMENT PRIMARY KEY, id_recipe INT, prepare_step_num INT, prepare_step_desc TEXT)',
    'CREATE TABLE n_product_media (id_final_product INT NOT NULL, slot TINYINT UNSIGNED NOT NULL, mime VARCHAR(32) NULL, bytes INT NULL, image MEDIUMBLOB NULL,
        caption VARCHAR(300) NULL, caption_fr VARCHAR(300) NULL, updated_by INT NULL, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (id_final_product, slot))',
] as $sql) $pdo->exec($sql);
for ($k = 0; $k < 2; $k++) $migrate('276_recipe_instruction.sql');

$fail = 0;
$pass = 0;
$check = function (bool $ok, string $label) use (&$fail, &$pass) { echo ($ok ? 'ok   ' : 'FAIL ') . $label . "\n"; $ok ? $pass++ : $fail++; };
$code = function (callable $f): string { try { $f(); return 'none'; } catch (ApiException $e) { return $e->errorCode() . ':' . $e->httpStatus(); } };
$detail = function (callable $f): string { try { $f(); return ''; } catch (ApiException $e) { return (string) ($e->params()['detail'] ?? ''); } };
$q = fn(string $sql) => $pdo->query($sql)->fetchColumn();
$img = function (int $w, int $h, int $r = 200): string {
    $im = imagecreatetruecolor($w, $h);
    imagefill($im, 0, 0, imagecolorallocate($im, $r, 160, 90));
    ob_start();
    imagejpeg($im, null, 85);
    return 'data:image/jpeg;base64,' . base64_encode((string) ob_get_clean());
};

// --- Données : postes, personnes, tablette, recettes
$today = date('Y-m-d');
$d6 = date('ymd');
$pdo->exec("INSERT INTO user (id, login, displayed_name) VALUES (5, 'anna', 'Anna Biuro')");
$pdo->exec("INSERT INTO n_prod_group (id, code, name_pl, name_fr, sort_order) VALUES (1, 'PIEK', 'Piekarnia', 'Boulangerie', 1), (3, 'ROGA', 'Rogal', 'Viennoiserie', 3)");
$pdo->exec("INSERT INTO n_position (id, code, name_pl) VALUES (1, 'KIEROWNIK_PRODUKCJI', 'Kierownik produkcji'), (2, 'JAKOSC', 'Jakość'), (3, 'PIEKARZ', 'Piekarz'), (4, 'BRYGADZISTA', 'Brygadzista')");
// Le droit vient de la migration 276 (Kierownik produkcji, Jakość : rejouée une fois les postes là) ; le brygadzista le reçoit
// ici comme depuis « Stanowiska ».
$migrate('276_recipe_instruction.sql');
$pdo->exec("INSERT INTO n_page_access (id_position, page_key) VALUES (4, 'recipe_instructions')");
$pdo->exec("INSERT INTO production_employee (id, name, surname) VALUES (10, 'Anna', 'Kowalska'), (11, 'Ewa', 'Jakość'), (12, 'Jan', 'Piekarz'), (13, 'Ola', 'Brygadzistka')");
$pdo->exec('INSERT INTO n_prod_employee (id, id_production_employee, id_primary_group, id_position) VALUES (10, 10, NULL, 1), (11, 11, NULL, 2), (12, 12, 3, 3), (13, 13, 3, 4)');
$pdo->exec("INSERT INTO n_prod_device (id, name, id_group, active, token_hash, mode) VALUES (1, 'Tablet', NULL, 1, '" . hash('sha256', 'dev-instr-token') . "', 'atelier')");
$pdo->exec("INSERT INTO n_prod_param (code, value, default_value, value_type, description_pl, description_fr) VALUES ('trace.label_days', '1', '1', 'int', 'x', 'x')");
$pdo->exec("INSERT INTO unit VALUES (1, 'kg')");
$pdo->exec("INSERT INTO raw_material (id, name, id_unit) VALUES (100, 'Mąka T65', 1), (104, 'Masło', 1)");
$pdo->exec("INSERT INTO category_product VALUES (2, 'Wiennoiserie')");
$pdo->exec("INSERT INTO n_sample_rule (id_category, frequency) VALUES (2, 'none')");
$pdo->exec("INSERT INTO product_recipe (id, name, id_type) VALUES (501, 'Baguette', 3), (503, 'Croissant — receptura', 3), (510, 'Ciasto francuskie', 2)");
$pdo->exec("INSERT INTO final_product (id, name, id_recipe, id_category, ppc, weight, shelf_life) VALUES (20, 'Baguette Tradition', 501, 2, 18, 500, 3), (22, 'Croissant maślany 60 g', 503, 2, 40, 60, 2)");
$pdo->exec('INSERT INTO flattened_recipe_ingredient VALUES (501, 100, 9), (503, 100, 2), (503, 104, 1)');
$pdo->exec("INSERT INTO product_recipe_preparation_step (recipe_id, step_number, step_description) VALUES (510, 1, 'Odważ mąkę, wodę i sól'), (510, 2, 'Wyrób ciasto 4 minuty')");
$pdo->exec("INSERT INTO n_prod_item (id, item_type, id_final_product, id_recipe, base_unit) VALUES (1, 'product', 20, NULL, 'szt'), (3, 'product', 22, NULL, 'szt')");
$pdo->prepare('INSERT INTO n_prod_output (id, work_date, id_group, id_item, quantity, lot_code, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)')->execute([31, $today, 3, 3, 800, "{$d6}-ROGA-03", "{$today} 09:00:00"]);
$pdo->prepare('INSERT INTO n_prod_output (id, work_date, id_group, id_item, quantity, lot_code, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)')->execute([32, $today, 1, 1, 400, "{$d6}-PIEK-03", "{$today} 08:00:00"]);
$pdo->exec("INSERT INTO n_prod_output_lot (id_output, id_material, lot_number) VALUES (31, 100, 'M-1'), (31, 104, 'B-1'), (32, 100, 'M-2')");

$b = new DI\ContainerBuilder();
$b->addDefinitions([PDO::class => $pdo, WorkshopConfig::class => new WorkshopConfig(['PRODUCTION_JWT_SECRET' => str_repeat('q', 48)])]);
$di = $b->build();
$svc = $di->get(RecipeInstructionService::class);
$ks = $di->get(KioskInstructionService::class);
$round = $di->get(QualityRoundService::class);
$tr = new Translator('pl');
$ctx = fn(int $emp, ?Translator $t = null) => new ApiContext('test', $t ?? $tr, null, [], ['prod.kiosk' => true], [], deviceId: 1, employeeId: $emp, deviceGroupId: null);

// Croissant : instruction approuvée au bureau (2 étapes, Dobry + Niedobry « Wypiek / kolor », raisons bake + shape).
$p1 = $svc->addPhoto($img(32, 24), 'desk', 5, null);
$p2 = $svc->addPhoto($img(32, 24, 120), 'desk', 5, null);
$svc->save(503, ['steps' => [
    ['title' => 'Laminowanie : 3 składania', 'body' => 'Między składaniami 20 min w chłodni.', 'minutes' => 20, 'control' => 'photo', 'photo_id' => $p1],
    ['title' => 'Pieczenie', 'control' => 'value', 'value_min' => 92, 'value_max' => 96, 'value_unit' => '°C'],
], 'quality' => [['kind' => 'good', 'photo_id' => $p1, 'caption' => 'Złoty, równy kolor'], ['kind' => 'bad', 'photo_id' => $p2, 'caption' => 'Za ciemny', 'reason_code' => 'bake']],
    'reasons' => ['shape']], 5);
$svc->approve(503, 5);

// --- 1. Lecture sur la tablette du groupe
$s = $ks->show(503, $ctx(12));
$check($s['instruction'] !== null && $s['instruction']['version'] === 1 && count($s['instruction']['steps']) === 2 && $s['instruction']['steps'][0]['minutes'] === 20
    && $s['instruction']['steps'][0]['control'] === 'photo' && $s['instruction']['steps'][0]['photo_id'] === $p1 && $s['instruction']['steps'][1]['value_unit'] === '°C',
    'tablet: approved instruction step by step (minutes, control, photo)');
$check(count($s['instruction']['quality']['good']) === 1 && $s['instruction']['quality']['bad'][0]['reason'] === 'Wypiek / kolor' && $s['name'] === 'Croissant maślany 60 g',
    'tablet: Dobry / Niedobry references with the reason label, product name');
$check($s['can_record'] === false && $s['draft'] === null && $s['reasons'] === [], 'baker: no recording right, no draft, no reasons');
$s10 = $ks->show(503, $ctx(10));
$check($s10['can_record'] === true && $s10['draft']['exists'] === true && $s10['draft']['next_no'] === 3 && count($s10['reasons']) === 8, 'Kierownik produkcji: may record, draft and the 8 active reasons');
$check($ks->show(503, $ctx(11))['can_record'] === true && $ks->show(503, $ctx(13))['can_record'] === true, 'Jakość (migration 276) and Brygadzista (right given to the position) may record');
$fr = $ks->show(503, $ctx(12, new Translator('fr')));
$check($fr['instruction']['quality']['bad'][0]['reason'] === 'Cuisson / couleur', 'French tablet: reason label in French');
$s510 = $ks->show(510, $ctx(10));
$check($s510['instruction'] === null && $s510['draft']['exists'] === false && $s510['draft']['next_no'] === 3, 'never approved: nothing to follow, next step after the 2 old text steps');
$check($code(fn() => $ks->show(999, $ctx(10))) === 'NOT_FOUND:404', 'unknown recipe: 404');

// --- 2. Enregistrement : droit par poste
$jpeg = $img(64, 48);
$check($code(fn() => $ks->recordStep(510, ['title' => 'Wałkowanie', 'photo' => $jpeg], $ctx(12))) === 'RECIPE_INSTRUCTION_RIGHT:403', 'baker cannot record a step (403)');
$check($code(fn() => $ks->addQualityRef(510, ['kind' => 'good', 'photo' => $jpeg], $ctx(12))) === 'RECIPE_INSTRUCTION_RIGHT:403', 'baker cannot add a reference (403)');
$check((int) $q('SELECT COUNT(*) FROM n_recipe_instruction WHERE id_recipe = 510') === 0, 'refused: no draft created');
$r = $ks->recordStep(510, ['title' => 'Wałkowanie do 3,5 mm', 'note' => 'Wałkownica na 7', 'minutes' => 20, 'photo' => $jpeg], $ctx(10));
$step = $pdo->query('SELECT s.*, p.source, p.created_by_employee, p.mime FROM n_recipe_instruction_step s JOIN n_recipe_instruction i ON i.id = s.id_instruction
    LEFT JOIN n_recipe_instruction_photo p ON p.id = s.id_photo WHERE i.id_recipe = 510 ORDER BY s.sort DESC LIMIT 1')->fetch();
$check($r['step']['no'] === 3 && $step['title'] === 'Wałkowanie do 3,5 mm' && $step['body'] === 'Wałkownica na 7' && (int) $step['minutes'] === 20
    && $step['source'] === 'tablet' && (int) $step['created_by_employee'] === 10 && $step['mime'] === 'image/jpeg', 'step recorded at the end of the draft: photo « tablet » by the badged person');
$i510 = $pdo->query('SELECT * FROM n_recipe_instruction WHERE id_recipe = 510')->fetch();
$check((int) $i510['version'] === 0 && $i510['published_json'] === null && (int) $i510['updated_by_employee'] === 10 && $r['draft']['next_no'] === 4 && count($r['draft']['steps']) === 3,
    'draft only (not published), updated by the employee; next step 4');
$check($ks->show(510, $ctx(12))['instruction'] === null, 'tablet still shows nothing before approval');
$r13 = $ks->recordStep(510, ['title' => 'Chłodzenie', 'minutes' => '30'], $ctx(13));
$check($r13['step']['no'] === 4 && $r13['step']['photo_id'] === null && $r13['step']['minutes'] === 30, 'Brygadzista (right by position) records a step without photo');
$check($code(fn() => $ks->recordStep(510, ['title' => '  '], $ctx(10))) === 'VALIDATION_FAILED:422' && $code(fn() => $ks->recordStep(510, ['title' => 'X', 'minutes' => 2000], $ctx(10))) === 'VALIDATION_FAILED:422'
    && $code(fn() => $ks->recordStep(510, ['title' => 'X', 'extra' => 1], $ctx(10))) === 'VALIDATION_FAILED:422', 'title required, minutes 0–1440, unknown field refused');
$check($code(fn() => $ks->recordStep(510, ['title' => 'X', 'photo' => 'data:image/gif;base64,R0lGOD'], $ctx(10))) === 'RECIPE_INSTRUCTION_REFUSED:422'
    && str_contains($detail(fn() => $ks->recordStep(510, ['title' => 'X', 'photo' => 'data:image/gif;base64,R0lGOD'], $ctx(10))), 'JPEG'), 'bad photo: 422 with the Polish message of the service');

// --- 3. Références qualité
$check($code(fn() => $ks->addQualityRef(510, ['kind' => 'bad', 'photo' => $jpeg], $ctx(10))) === 'VALIDATION_FAILED:422', 'Niedobry without reason refused');
$check(str_contains($detail(fn() => $ks->addQualityRef(510, ['kind' => 'bad', 'photo' => $jpeg, 'reason_code' => 'zzz'], $ctx(10))), 'nieznany powód'), 'unknown reason refused (Polish)');
$g = $ks->addQualityRef(510, ['kind' => 'good', 'photo' => $jpeg, 'caption' => 'Gładkie, 3,5 mm'], $ctx(11));
$bad = $ks->addQualityRef(510, ['kind' => 'bad', 'photo' => $img(64, 48, 90), 'caption' => 'Masło przebiło ciasto', 'reason_code' => 'layers'], $ctx(10));
$ref = $pdo->query("SELECT q.*, p.source, p.created_by_employee FROM n_recipe_quality_ref q JOIN n_recipe_instruction_photo p ON p.id = q.id_photo WHERE q.id = {$bad['ref']['id']}")->fetch();
$check($g['ref']['kind'] === 'good' && $bad['draft']['good'] === 1 && $bad['draft']['bad'] === 1 && $ref['reason_code'] === 'layers' && $ref['caption'] === 'Masło przebiło ciasto'
    && $ref['source'] === 'tablet' && (int) $ref['created_by_employee'] === 10, 'Dobry and Niedobry references in the draft (reason, caption, employee)');
$check((int) $q("SELECT COUNT(*) FROM n_recipe_instruction_reason r JOIN n_recipe_instruction i ON i.id = r.id_instruction WHERE i.id_recipe = 510 AND r.reason_code = 'layers'") === 1,
    'the reason joins the reasons proposed for the product');
// Brouillon d'une recette approuvée : la version approuvée reste affichée (changed = 1).
$ks->recordStep(503, ['title' => 'Nowy etap z tabletu'], $ctx(10));
$check(count($ks->show(503, $ctx(12))['instruction']['steps']) === 2 && (int) $q('SELECT changed FROM n_recipe_instruction WHERE id_recipe = 503') === 1,
    'approved recipe: recording changes the draft, the tablet keeps showing v1');
$ph = $ks->photo($p1);
$check(str_starts_with($ph['src'], 'data:image/jpeg;base64,') && $code(fn() => $ks->photo(99999)) === 'NOT_FOUND:404', 'photo as data URL; unknown photo 404');

// --- 4. Tablette jakości : références, raison du produit, enregistrement
$bt = $round->batch(31, $ctx(10));
$gq = $bt['quality_guide'];
$check($gq !== null && $gq['version'] === 1 && count($gq['good']) === 1 && $gq['bad'][0]['reason'] === 'Wypiek / kolor' && $gq['product_reasons'] === true
    && array_column($gq['reasons'], 'code') === ['bake', 'shape'], 'quality batch: approved Dobry / Niedobry photos and the product reasons (bake, shape)');
$gb = $round->batch(32, $ctx(10))['quality_guide'];
$check($gb['good'] === [] && $gb['product_reasons'] === false && count($gb['reasons']) === 8, 'product without approved instruction: all active reasons');
$check($code(fn() => $round->saveControl(31, ['weights' => [60, 61, 59], 'appearance' => 'bad', 'nc' => ['create' => false]], $ctx(10))) === 'VALIDATION_FAILED:422', 'Niedobry without reason refused');
$check($code(fn() => $round->saveControl(31, ['weights' => [60, 61, 59], 'appearance' => 'bad', 'reason_code' => 'rise', 'nc' => ['create' => false]], $ctx(10))) === 'VALIDATION_FAILED:422',
    'reason outside the product reasons refused');
$check((int) $q('SELECT COUNT(*) FROM n_qc_control') === 0, 'refused: nothing saved');
$saved = $round->saveControl(31, ['weights' => [60, 61, 59], 'appearance' => 'bad', 'reason_code' => 'bake', 'nc' => ['create' => false]], $ctx(10));
$c = $pdo->query('SELECT * FROM n_qc_control WHERE id_output = 31')->fetch();
$check($saved['result'] === 'warn' && $c['appearance'] === 'bad' && $c['reason_code'] === 'bake', 'Niedobry + reason stored in n_qc_control.reason_code');
$check(str_contains((string) $q('SELECT qc_note FROM n_prod_output WHERE id = 31'), 'zły (Wypiek / kolor)'), 'reason label in the lot QC note');
$check($round->batch(31, $ctx(10))['last_control']['reason_code'] === 'bake', 'last control shows the reason');
$round->saveControl(32, ['weights' => [500, 501, 499], 'appearance' => 'bad', 'reason_code' => 'rise', 'nc' => ['create' => false]], $ctx(10));
$check($q('SELECT reason_code FROM n_qc_control WHERE id_output = 32') === 'rise', 'product without instruction: any active reason accepted');
$pdo->exec('DELETE FROM n_qc_control WHERE id_output = 32');
$pdo->exec('UPDATE n_prod_output SET qc_status = NULL WHERE id = 32');
$round->saveControl(32, ['weights' => [500, 501, 499], 'appearance' => 'good', 'reason_code' => 'rise'], $ctx(10));
$check($q('SELECT reason_code FROM n_qc_control WHERE id_output = 32') === null, 'Dobry: no reason stored');

// --- 5. Noyau de l'API (jetons de la tablette et de la personne)
$kernel = $di->get(WorkshopApiKernel::class);
$jwt = new Jwt(str_repeat('q', 48));
$token = fn(int $emp) => $jwt->encode(['iss' => KioskAuthService::AUDIENCE, 'aud' => KioskAuthService::AUDIENCE, 'sub' => (string) $emp, 'dev' => 1, 'iat' => time(), 'nbf' => time(), 'exp' => time() + 120, 'jti' => 'x']);
$call = function (string $method, string $path, ?int $emp, ?array $body = null) use ($kernel, $token) {
    $r = Request::create(WorkshopApiRoutes::PREFIX . $path, $method, [], [], [], $body !== null ? ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT_LANGUAGE' => 'pl'] : ['HTTP_ACCEPT_LANGUAGE' => 'pl'],
        $body !== null ? json_encode($body) : null);
    $r->headers->set('X-Device-Token', 'dev-instr-token');
    if ($emp !== null) $r->headers->set('X-Employee-Token', $token($emp));
    $res = $kernel->handle($r, WorkshopApiRoutes::PREFIX . parse_url($path, PHP_URL_PATH));
    return [$res->getStatusCode(), json_decode((string) $res->getContent(), true)];
};
[$st, $body] = $call('GET', '/kiosk/recipe-instructions/503', 12);
$check($st === 200 && $body['data']['instruction']['version'] === 1 && $body['data']['can_record'] === false, 'API: baker reads the approved instruction');
[$st, $body] = $call('POST', '/kiosk/recipe-instructions/510/steps', 12, ['title' => 'Test']);
$check($st === 403 && $body['description'] === 'RECIPE_INSTRUCTION_RIGHT' && str_contains($body['message'], 'Instrukcje receptur'), 'API: baker refused with a Polish message');
[$st, $body] = $call('POST', '/kiosk/recipe-instructions/510/steps', 10, ['title' => 'Rozkrawanie', 'note' => null, 'minutes' => 5, 'photo' => $jpeg]);
$check($st === 201 && $body['data']['step']['no'] === 5 && $body['data']['step']['photo_id'] > 0, 'API: manager records a step (201)');
[$st, $body] = $call('POST', '/kiosk/recipe-instructions/510/quality', 10, ['kind' => 'bad', 'photo' => $jpeg, 'caption' => 'Za blady', 'reason_code' => 'bake']);
$check($st === 201 && $body['data']['ref']['reason_code'] === 'bake', 'API: manager adds a Niedobry reference (201)');
[$st, $body] = $call('POST', '/kiosk/recipe-instructions/510/quality', 10, ['kind' => 'bad', 'photo' => 'data:image/jpeg;base64,AAAA', 'reason_code' => 'bake']);
$check($st === 422 && $body['description'] === 'RECIPE_INSTRUCTION_REFUSED' && $body['message'] === 'To nie jest obraz.', 'API: service message passed through');
[$st, $body] = $call('GET', '/kiosk/recipe-instructions/photos/' . $p2, null);
$check($st === 200 && str_starts_with($body['data']['src'], 'data:image/jpeg;base64,'), 'API: photo with the device token only');
[$st, $body] = $call('GET', '/kiosk/recipe-instructions/510', null);
$check($st === 401, 'API: reading needs the badged person');

// --- 6. Routes, OpenAPI, traductions, écrans
$routes = array_map(fn($r) => $r[0] . ' ' . $r[1] . ' ' . $r[4], WorkshopApiRoutes::routes());
$check(in_array('GET /kiosk/recipe-instructions/{id:\d+} kiosk_employee', $routes, true) && in_array('POST /kiosk/recipe-instructions/{id:\d+}/steps kiosk_employee', $routes, true)
    && in_array('POST /kiosk/recipe-instructions/{id:\d+}/quality kiosk_employee', $routes, true) && in_array('GET /kiosk/recipe-instructions/photos/{id:\d+} kiosk', $routes, true), '4 API routes');
$spec = App\Core\Api\Workshop\OpenApiSpec::build('https://erp.test');
$check(isset($spec['paths']['/kiosk/recipe-instructions/{id}/steps']['post'], $spec['paths']['/kiosk/recipe-instructions/photos/{id}']['get'], $spec['components']['schemas']['KioskRecipeInstruction']),
    'OpenAPI documents the endpoints');
foreach (['pl', 'fr'] as $lang) {
    $api = json_decode((string) file_get_contents(__DIR__ . "/../public/resources/lang/api/{$lang}/production.json"), true);
    $check(isset($api['errors']['RECIPE_INSTRUCTION_RIGHT'], $api['errors']['RECIPE_INSTRUCTION_REFUSED'], $api['entities']['recipe'], $api['fields']['reason_code']), "API messages ({$lang})");
}
$root = __DIR__ . '/..';
$ui = fn(string $lang, string $file) => json_decode((string) file_get_contents("{$root}/public/resources/lang/ui/{$lang}/{$file}.json"), true);
$check(is_array($ui('pl', 'instruction')) && array_keys($ui('pl', 'instruction')) === array_keys($ui('fr', 'instruction')), 'instruction.json: same keys PL / FR');
$js = (string) file_get_contents("{$root}/public/assets/js/workshop/kiosk-instruction.js");
preg_match_all("/\\bL\\('([a-z0-9_]+)'/", $js, $mk);
$missing = array_diff(array_unique($mk[1]), array_keys($ui('pl', 'instruction')));
$check($mk[1] && !$missing, 'every label used by kiosk-instruction.js exists (' . implode(', ', $missing) . ')');
$qjs = (string) file_get_contents("{$root}/public/assets/js/workshop/quality.js");
preg_match_all("/\\bt\\('([a-z_]+)'\\s*[,)]/", $qjs, $qk);
$check(!array_diff(array_unique($qk[1]), array_keys($ui('pl', 'quality'))) && array_keys($ui('pl', 'quality')) === array_keys($ui('fr', 'quality')), 'quality.json: labels of quality.js, PL / FR');
$check(str_contains($qjs, 'reason_code') && str_contains($qjs, 'quality_guide') && str_contains($qjs, '/kiosk/recipe-instructions/photos/'), 'quality.js: references, reason sent with the control');
$twig = (string) file_get_contents("{$root}/App/Views/workshop/kiosk.twig");
$kjs = (string) file_get_contents("{$root}/public/assets/js/workshop/kiosk.js");
$check(str_contains($twig, 'kiosk-instruction.js') && str_contains($twig, 'kiosk-instruction.css') && str_contains($kjs, 'tfbKioskInstruction'), 'kiosk.twig loads the module; kiosk.js hooks');
$check(str_contains($js, 'getUserMedia') && str_contains($js, "facingMode: {ideal: 'environment'}") && str_contains($js, 'capture="environment"') && str_contains($js, '1600')
    && str_contains($js, 'getTracks().forEach'), 'recording: live camera (environment, 1600 px), file fallback, stream released');
$css = (string) file_get_contents("{$root}/public/assets/css/kiosk-instruction.css");
$check($css !== '' && !preg_match('/border-radius:\s*(50%|999)/', $css) && !str_contains($js, 'border-radius: 50%') && str_contains($qjs, 'qref'),
    'no pill nor circle (border-radius 50 % / 999px) in the new styles');

if (getenv('RIK_KEEP') !== '1') $pdo->exec("DROP DATABASE IF EXISTS {$dbName}");
echo "\nrecipe_instruction_kiosk_test: {$pass} ok, {$fail} FAIL\n";
exit($fail ? 1 : 0);
