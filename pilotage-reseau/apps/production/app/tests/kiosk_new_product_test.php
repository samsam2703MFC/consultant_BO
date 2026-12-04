<?php
declare(strict_types=1);
/*
 * [465] B2 « Nowy produkt » sur la tablette : migration 277 rejouable (colonnes des étapes, instruction du produit de test,
 * blachy semées une fois, brouillon) ; droit « recipe_instructions » du poste (401 / 403) ; fil Receptura → Produkt →
 * Kontrola jakości → Pakowanie enregistré par écran et repris (étape, liste à reprendre) ; validations ; pièces par plaque
 * (deux orientations) et sachets qui tombent juste (PHP et le même calcul en JS) ; « Wyślij do biura » (incomplet : 422,
 * puis étape Wprowadzenie, cloche ERP) ; onglet de la tablette (new_product.allowed) ; préremplissage de l'assistant de
 * lancement (poids, sachet, carton, ingrédients du zarób) ; lancement (instruction rattachée à la recette, photo principale
 * en vignette, fil fermé) ; photos servies seulement pour ce produit ; noyau de l'API ; routes, OpenAPI, libellés.
 *
 *   php tests/kiosk_new_product_test.php
 *
 * Base : TFB_TEST_DSN (défaut mysql:unix_socket=/run/mysqld/mysqld.sock), TFB_TEST_USER (root), TFB_TEST_PASS (vide).
 * Base erp_kiosk_new_product_test recréée puis supprimée (NP_KEEP=1 : gardée, pour les captures). Aucun appel réseau.
 */
require_once __DIR__ . '/../public/vendor/autoload.php';
require_once __DIR__ . '/../App/Core/functions.php';

use App\Core\Api\Workshop\{ApiContext, ApiException, Jwt, Translator, WorkshopApiKernel, WorkshopConfig};
use App\Core\Routes\Api\WorkshopApiRoutes;
use App\Services\Workshop\Execution\{DevProductService, KioskAuthService, NewProductService as NP};
use Symfony\Component\HttpFoundation\Request;

$fail = 0;
$pass = 0;
$check = function (bool $ok, string $label) use (&$fail, &$pass) { echo ($ok ? 'ok   ' : 'FAIL ') . $label . "\n"; $ok ? $pass++ : $fail++; };
$code = function (callable $f): string { try { $f(); return 'none'; } catch (ApiException $e) { return $e->errorCode() . ':' . $e->httpStatus(); } };

// --- Calculs (sans base) : pièces par plaque, deux orientations ; sachets qui tombent juste
$a = NP::trayFit(600, 400, 130, 90, 10);
$check($a['count'] === 16 && $a['cols'] === 4 && $a['rows'] === 4 && $a['rotated'] === false, 'plaque 60 × 40, pièce 13 × 9 cm, écart 1 cm : 4 × 4 = 16 (sens donné)');
$b = NP::trayFit(600, 400, 90, 130, 10);
$check($b['count'] === 16 && $b['rotated'] === true, 'même pièce donnée dans l\'autre sens : la tablette la tourne (16, pas 12)');
$c = NP::trayFit(400, 300, 90, 130, 30);
$check($c['count'] === 6 && $c['cols'] === 3 && $c['rows'] === 2, 'plaque 40 × 30, écart 3 cm : 6 (⌊(L + écart) / (pièce + écart)⌋, sans écart au bord)');
$check(NP::trayFit(600, 400, 700, 90, 10)['count'] === 0 && NP::trayFit(600, 400, 0, 90, 10)['options'] === [], 'pièce plus grande que la plaque / sans taille : 0, aucune proposition');
$p24 = NP::packOptions(24);
$check(array_column($p24['options'], 'ppb') === [24, 12, 8, 6, 4, 3, 2] && array_column($p24['options'], 'packs') === [1, 2, 3, 4, 6, 8, 12] && $p24['recommended'] === 12,
    '24 par plaque : sachets de 24, 12, 8, 6, 4, 3, 2 (diviseurs) ; recommandé 12 (1 plaque = 2 sachets)');
$check(NP::packOptions(7) === ['options' => [['ppb' => 7, 'packs' => 1]], 'recommended' => 7] && NP::packOptions(1)['options'] === [['ppb' => 1, 'packs' => 1]]
    && NP::packOptions(2)['recommended'] === 2 && NP::packOptions(0)['options'] === [], 'nombre premier, 1, 2, 0 : propositions sans sachet d\'une pièce');
// Le même calcul côté tablette (kiosk-newproduct.js), si node est là.
$node = trim((string) shell_exec('command -v node 2>/dev/null'));
if ($node !== '') {
    $js = escapeshellarg(__DIR__ . '/../public/assets/js/workshop/kiosk-newproduct.js');
    $out = shell_exec($node . ' -e ' . escapeshellarg('global.window = {}; global.document = {currentScript: null}; require(' . $js . ');'
        . ' const n = window.tfbNewProduct; console.log(JSON.stringify([n.trayFit(600, 400, 130, 90, 10), n.trayFit(600, 400, 90, 130, 10), n.trayFit(400, 300, 90, 130, 30), n.packOptions(24), n.packOptions(7)]));') . ' 2>&1');
    $j = json_decode((string) $out, true);
    $strip = fn(array $x) => array_intersect_key($x, array_flip(['count', 'cols', 'rows', 'rotated']));
    $check(is_array($j) && $strip($j[0]) === $strip($a) && $strip($j[1]) === $strip($b) && $strip($j[2]) === $strip($c) && $j[3] === $p24 && $j[4] === NP::packOptions(7),
        'tablette (JS) : mêmes pièces par plaque et mêmes sachets que le serveur');
} else {
    echo "skip JS : node absent\n";
}

$dsn = getenv('TFB_TEST_DSN') ?: 'mysql:unix_socket=/run/mysqld/mysqld.sock';
try {
    $pdo = new PDO($dsn . ';charset=utf8mb4', getenv('TFB_TEST_USER') ?: 'root', getenv('TFB_TEST_PASS') ?: '',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
} catch (PDOException $e) {
    echo "kiosk_new_product_test: PARTIAL (bez bazy : {$e->getMessage()}) — {$pass} ok, {$fail} FAIL\n";
    exit($fail ? 1 : 0);
}
$dbName = 'erp_kiosk_new_product_test';
$pdo->exec("DROP DATABASE IF EXISTS {$dbName}");
$pdo->exec("CREATE DATABASE {$dbName} CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
$pdo->exec("USE {$dbName}");
$pdo->exec("SET time_zone = '" . date('P') . "'");

foreach ([
    'CREATE TABLE user (id INT PRIMARY KEY, login VARCHAR(40), displayed_name VARCHAR(80) NULL, email VARCHAR(120) NULL)',
    "CREATE TABLE n_prod_group (id INT PRIMARY KEY, code VARCHAR(32), name_pl VARCHAR(100), name_fr VARCHAR(100), color CHAR(7) NOT NULL DEFAULT '#8D1D2C', id_section INT NULL, sort_order INT DEFAULT 0, active TINYINT DEFAULT 1)",
    'CREATE TABLE production_employee (id INT PRIMARY KEY, name VARCHAR(50), surname VARCHAR(50), id_section INT NULL)',
    "CREATE TABLE n_position (id INT PRIMARY KEY, code VARCHAR(40), name_pl VARCHAR(80), kind VARCHAR(20) DEFAULT 'erp', sort_order INT DEFAULT 0, active TINYINT DEFAULT 1)",
    'CREATE TABLE n_page_access (id_position INT, page_key VARCHAR(40), PRIMARY KEY (id_position, page_key))',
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
    'CREATE TABLE raw_material (id INT PRIMARY KEY, name VARCHAR(100), name_fr VARCHAR(100) NULL, id_unit INT NULL)',
    'CREATE TABLE product_recipe (id INT PRIMARY KEY, name VARCHAR(120), id_type INT, id_unit INT NULL)',
    'CREATE TABLE final_product (id INT PRIMARY KEY, name VARCHAR(120), id_recipe INT NULL, id_category INT NULL)',
    'CREATE TABLE category_product (id INT PRIMARY KEY, name VARCHAR(80))',
    'CREATE TABLE production_sections (id INT PRIMARY KEY, name VARCHAR(80))',
    'CREATE TABLE test_product_status (id INT PRIMARY KEY, name VARCHAR(40))',
    'CREATE TABLE test_product_type (id INT PRIMARY KEY, name VARCHAR(40))',
    'CREATE TABLE test_product (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(255), id_section INT NULL, id_category INT NULL, id_status INT NULL, id_type INT NULL, label_type INT NULL,
        id_recipe INT NULL, create_timestamp DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP)',
    'CREATE TABLE test_product_stage (id INT PRIMARY KEY, name VARCHAR(80), priority INT NULL)',
    'CREATE TABLE test_product_changelog (id INT AUTO_INCREMENT PRIMARY KEY, id_test_product INT, id_stage INT NULL, description TEXT NULL, deadline DATE NULL, create_timestamp DATETIME DEFAULT CURRENT_TIMESTAMP)',
    "CREATE TABLE n_dev_product (id_test_product INT PRIMARY KEY, on_tablet TINYINT NOT NULL DEFAULT 0, id_group INT NULL,
        stage ENUM('idea','test1','test2','recipe','launch','launched','stopped') NOT NULL DEFAULT 'idea', stage_changed_at DATETIME NULL, target_date DATE NULL,
        recipe_confirmed_at DATETIME NULL, recipe_confirmed_by INT NULL, id_final_product INT NULL, video_url VARCHAR(500) NULL, notes TEXT NULL, weekly_sales INT NULL,
        season_quarters VARCHAR(16) NULL, updated_by INT NULL, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP)",
    'CREATE TABLE n_dev_product_photo (id INT AUTO_INCREMENT PRIMARY KEY, id_test_product INT)',
    'CREATE TABLE n_dev_card (id INT AUTO_INCREMENT PRIMARY KEY, id_test_product INT, card_json JSON NULL)',
    "CREATE TABLE n_dev_trial (id INT AUTO_INCREMENT PRIMARY KEY, id_test_product INT, trial_no INT, status ENUM('planned','done') DEFAULT 'planned', planned_date DATE NULL,
        result ENUM('ok','fix','ko') NULL, done_at DATETIME NULL)",
    'CREATE TABLE n_product_media (id_final_product INT NOT NULL, slot TINYINT UNSIGNED NOT NULL, mime VARCHAR(32) NULL, bytes INT NULL, image MEDIUMBLOB NULL,
        caption VARCHAR(300) NULL, caption_fr VARCHAR(300) NULL, updated_by INT NULL, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (id_final_product, slot))',
    "CREATE TABLE n_qc_control (id INT AUTO_INCREMENT PRIMARY KEY, appearance ENUM('good','bad') NOT NULL, result ENUM('ok','warn','nc') NOT NULL)",
    'CREATE TABLE product_recipe_preparation_step (id INT AUTO_INCREMENT PRIMARY KEY, recipe_id INT, step_number INT, step_description TEXT)',
    'CREATE TABLE product_recipe_prepare_instruction_connection (id INT AUTO_INCREMENT PRIMARY KEY, id_recipe INT, prepare_step_num INT, prepare_step_desc TEXT)',
] as $sql) $pdo->exec($sql);
$pdo->exec((string) file_get_contents(__DIR__ . '/../migrations/034_app_notifications.sql'));

$pdo->exec("INSERT INTO user (id, login, displayed_name) VALUES (1, 'biuro', 'Biuro')");
$pdo->exec("INSERT INTO n_position (id, code, name_pl, sort_order) VALUES (1, 'KIEROWNIK_PRODUKCJI', 'Kierownik produkcji', 1), (2, 'JAKOSC', 'Jakość', 2), (3, 'PIEKARZ', 'Piekarz', 3)");
$pdo->exec("INSERT INTO production_employee (id, name, surname) VALUES (10, 'Anna', 'Kowalska'), (12, 'Jan', 'Piekarz')");
$pdo->exec('INSERT INTO n_prod_employee (id, id_production_employee, id_primary_group, id_position) VALUES (10, 10, 1, 1), (12, 12, 1, 3)');
$pdo->exec("INSERT INTO production_sections VALUES (4, 'Wiennoiserie')");
$pdo->exec("INSERT INTO n_prod_group (id, code, name_pl, name_fr, id_section) VALUES (1, 'WIEN', 'Wiennoiserie', 'Viennoiserie', 4)");
$pdo->exec("INSERT INTO n_prod_device (id, name, id_group, active, token_hash, mode) VALUES (1, 'Tablet grupy', 1, 1, '" . hash('sha256', 'dev-np-token') . "', 'atelier')");
$pdo->exec("INSERT INTO unit VALUES (1, 'g'), (2, 'kg'), (3, 'szt')");
$pdo->exec("INSERT INTO raw_material (id, name, name_fr, id_unit) VALUES (100, 'Pistacje siekane', 'Pistaches hachées', 1), (101, 'Jajko do smarowania', NULL, 1), (102, 'Mąka T45', NULL, 1)");
$pdo->exec("INSERT INTO product_recipe (id, name, id_type, id_unit) VALUES (50, 'Ciasto croissant', 2, 1), (51, 'Krem pistacjowy', 2, 1), (30, 'Croissant pistacjowy — receptura', 3, NULL)");
$pdo->exec("INSERT INTO category_product VALUES (7, 'Wiennoiserie'), (8, 'Pieczywo')");
$pdo->exec("INSERT INTO test_product_status VALUES (1, 'Propozycja'), (2, 'W produkcji'), (3, 'Zakończony')");
$pdo->exec("INSERT INTO test_product_type VALUES (1, 'Produkt')");

$runFile = function (string $file) use ($pdo) {
    $sql = preg_replace('/^\s*--.*$/m', '', (string) file_get_contents(__DIR__ . '/../migrations/tfb/' . $file));
    foreach (array_filter(array_map('trim', explode(';', $sql))) as $q) $pdo->exec($q);
};
$q = fn(string $sql) => $pdo->query($sql)->fetchColumn();

// --- NewProductRepository::ready() avant 277 : l'ERP ignore « Nowy produkt »
$runFile('276_recipe_instruction.sql');
$b0 = new DI\ContainerBuilder();
$b0->addDefinitions([PDO::class => $pdo]);
$check($b0->build()->get(App\Repositories\Workshop\NewProductRepository::class)->ready() === false, 'avant la migration 277 : « Nowy produkt » absent (ready = false)');

// --- Migration 277 (deux passages)
$runFile('277_new_product_tablet.sql');
$runFile('277_new_product_tablet.sql');
$cols = fn(string $t) => array_column($pdo->query("SHOW COLUMNS FROM {$t}")->fetchAll(), null, 'Field');
$ri = $cols('n_recipe_instruction');
$rs = $cols('n_recipe_instruction_step');
$check($ri['id_recipe']['Null'] === 'YES' && isset($ri['id_test_product']) && isset($rs['temp_c'], $rs['humidity_pct'], $rs['phase']) && str_contains($rs['phase']['Type'], "'finish'"),
    'migration 277 ×2 : instruction d\'un produit de test (id_recipe NULL), étapes avec °C, wilgotność, phase');
$check($pdo->query("SELECT GROUP_CONCAT(CONCAT(name, '=', width_mm, 'x', depth_mm) ORDER BY sort) FROM n_store_tray")->fetchColumn() === 'Blacha 60 × 40 cm=600x400,Blacha 40 × 30 cm=400x300',
    'migration 277 ×2 : blachy 60 × 40 et 40 × 30 cm semées une fois');
$check((int) $q("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('n_dev_draft', 'n_dev_draft_line', 'n_store_tray')") === 3
    && (int) $q("SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'n_recipe_instruction' AND INDEX_NAME = 'uq_recipe_instruction_test'") === 1,
    'migration 277 ×2 : brouillon, lignes, plaques ; une instruction par produit de test (index unique, une fois)');

// --- Conteneur
$b = new DI\ContainerBuilder();
$b->addDefinitions([PDO::class => $pdo, WorkshopConfig::class => new WorkshopConfig(['PRODUCTION_JWT_SECRET' => str_repeat('n', 48)])]);
$di = $b->build();
/** @var NP $np */
$np = $di->get(NP::class);
$tr = new Translator('pl');
$ctx = fn(?int $emp, string $lang = 'pl') => new ApiContext('test', new Translator($lang), null, [], ['prod.kiosk' => true], [], deviceId: 1, employeeId: $emp, deviceGroupId: 1);
$kp = $ctx(10);

$img = function (int $w, int $h): string {
    $im = imagecreatetruecolor($w, $h);
    imagefill($im, 0, 0, imagecolorallocate($im, 214, 160, 80));
    ob_start();
    imagejpeg($im, null, 85);
    return 'data:image/jpeg;base64,' . base64_encode((string) ob_get_clean());
};
$jpg = $img(64, 48);

// --- Droit « recipe_instructions » du poste
$check($code(fn() => $np->home($ctx(null))) === 'EMPLOYEE_UNAUTHENTICATED:401' && $code(fn() => $np->home($ctx(12))) === 'NEW_PRODUCT_RIGHT:403'
    && $code(fn() => $np->create(['name' => 'X'], $ctx(12))) === 'NEW_PRODUCT_RIGHT:403', 'sans personne : 401 ; boulanger (poste sans le droit) : 403 NEW_PRODUCT_RIGHT');
$check($np->allowed($kp) === true && $np->allowed($ctx(12)) === false, 'Kierownik produkcji (droit semé par 276) : « Nowy produkt » visible ; boulanger : non');
$h = $np->home($kp);
$check($h['drafts'] === [] && array_column($h['options']['trays'], 'width_mm') === [600, 400] && count($h['options']['reasons']) === 8
    && array_column($h['options']['bake_states'], 'label') === ['surowy mrożony', 'podpieczony', 'upieczony'] && array_column($h['options']['pack_types'], 'code') === ['bag_pe', 'carton', 'tray']
    && $h['options']['steps'] === ['Receptura', 'Produkt', 'Kontrola jakości', 'Pakowanie'], 'accueil : rien à reprendre, plaques, raisons, cuisson, emballages, 4 écrans');

// --- Création
$check($code(fn() => $np->create(['name' => 'X'], $kp)) === 'VALIDATION_FAILED:422' && $code(fn() => $np->create([], $kp)) === 'VALIDATION_FAILED:422', 'nom trop court ou absent : 422');
$c = $np->create(['name' => '  Croissant pistacjowy '], $kp);
$id = $c['id'];
$tp = $pdo->query("SELECT * FROM test_product WHERE id = {$id}")->fetch();
$dv = $pdo->query("SELECT * FROM n_dev_product WHERE id_test_product = {$id}")->fetch();
$check($c['name'] === 'Croissant pistacjowy' && $c['status'] === 'draft' && $c['step'] === 1 && $c['stage'] === 'idea' && $c['created_by'] === 'Anna Kowalska'
    && (int) $tp['id_status'] === 1 && (int) $tp['id_section'] === 4 && (int) $dv['on_tablet'] === 0 && (int) $dv['id_group'] === 1,
    'création : produit de test (Propozycja, section du groupe), circuit « Pomysł », hors des tablettes de groupe, brouillon');
$check(count($c['missing']) === 9 && $c['done'] === ['recipe' => false, 'product' => false, 'quality' => false, 'packaging' => false], 'nouveau fil : 9 manques, aucun écran fini');
$check($code(fn() => $np->search('pi', $ctx(12))) === 'NEW_PRODUCT_RIGHT:403', 'recherche : même droit');
$found = $np->search('kr', $kp);
$check(count($found) === 1 && $found[0]['kind'] === 'semi' && $found[0]['id'] === 51 && $np->search('p', $kp) === [], 'recherche : półprodukty compris (Krem pistacjowy), 2 lettres au moins');
$check(array_column($np->search('pista', $ctx(10, 'fr')), 'name') === ['Krem pistacjowy', 'Pistaches hachées'], 'recherche en français : nom FR de la matière quand il existe');

// --- 1. Receptura
$lines = [['kind' => 'semi', 'id' => 50, 'quantity' => 3360], ['kind' => 'semi', 'id' => 51, 'quantity' => 960], ['kind' => 'material', 'id' => 100, 'quantity' => 120], ['kind' => 'material', 'id' => 101, 'quantity' => 150]];
$check($code(fn() => $np->save($id, ['recipe' => ['lines' => [['kind' => 'material', 'id' => 999, 'quantity' => 1]]]], $kp)) === 'VALIDATION_FAILED:422'
    && $code(fn() => $np->save($id, ['recipe' => ['lines' => [['kind' => 'semi', 'id' => 30, 'quantity' => 1]]]], $kp)) === 'VALIDATION_FAILED:422'
    && $code(fn() => $np->save($id, ['recipe' => ['lines' => [$lines[0], $lines[0]]]], $kp)) === 'VALIDATION_FAILED:422'
    && $code(fn() => $np->save($id, ['recipe' => ['lines' => [['kind' => 'material', 'id' => 100, 'quantity' => 0]]]], $kp)) === 'VALIDATION_FAILED:422'
    && $code(fn() => $np->save($id, ['recipe' => ['yield_pcs' => 0]], $kp)) === 'VALIDATION_FAILED:422',
    'ingrédients : inconnu, recette finie (pas un półprodukt), doublon, quantité 0, rendement 0 → 422');
try { $np->save($id, ['recipe' => ['lines' => [['kind' => 'material', 'id' => 999, 'quantity' => 1]]]], $kp); } catch (ApiException $e) { $fe = $e->fieldErrors(); }
$check(($fe[0]['field'] ?? '') === 'recipe.lines.0.id' && ($fe[0]['code'] ?? '') === 'REFERENCE_NOT_FOUND', 'erreur rattachée au champ (recipe.lines.0.id)');
$c = $np->save($id, ['step' => 1, 'recipe' => ['yield_pcs' => 48, 'lines' => $lines]], $kp);
$check(array_column($c['recipe']['lines'], 'name') === ['Ciasto croissant', 'Krem pistacjowy', 'Pistacje siekane', 'Jajko do smarowania'] && $c['recipe']['yield_pcs'] === 48.0
    && $c['recipe']['lines'][0]['kind'] === 'semi' && $c['recipe']['lines'][2]['unit'] === 'g' && $c['recipe']['lines'][0]['quantity'] === 3360.0,
    'receptura enregistrée : 4 ingrédients (2 półprodukty) dans l\'ordre, unité, quantités du zarób, rendement 48');
$check($c['done']['recipe'] === true && $c['summary']['recipe'] === '4 składniki, 0 etapów', 'écran Receptura fini (ingrédients + rendement) ; sous-titre « 4 składniki, 0 etapów »');
$check($code(fn() => $np->addStep($id, ['title' => '', 'photo' => $jpg], $kp)) === 'NEW_PRODUCT_REFUSED:422'
    && $code(fn() => $np->addStep($id, ['title' => 'Pieczenie', 'temp_c' => 400], $kp)) === 'NEW_PRODUCT_REFUSED:422'
    && $code(fn() => $np->addStep($id, ['title' => 'Garowanie', 'humidity_pct' => 120], $kp)) === 'NEW_PRODUCT_REFUSED:422', 'étape sans titre, 400 °C, 120 % : refusées (message polonais du service)');
$np->addStep($id, ['title' => 'Wałkowanie do 3,5 mm, cięcie trójkątów 9 × 22 cm', 'photo' => $jpg, 'phase' => 'prep'], $kp);
$np->addStep($id, ['title' => 'Garowanie 2 h', 'minutes' => 120, 'temp_c' => 26, 'humidity_pct' => 75, 'photo' => $jpg], $kp);
$c = $np->addStep($id, ['title' => 'Pieczenie', 'minutes' => 18, 'temp_c' => 165, 'photo' => $jpg], $kp);
$s2 = $c['recipe']['steps'][1];
$check(count($c['recipe']['steps']) === 3 && $s2['temp_c'] === 26.0 && $s2['humidity_pct'] === 75 && $s2['minutes'] === 120 && $s2['phase'] === 'prep' && $s2['photo_id'] > 0
    && $c['summary']['recipe'] === '4 składniki, 3 etapy', 'étapes de la recette avec photo, °C, wilgotność, minutes ; « 4 składniki, 3 etapy »');
$instr = $pdo->query("SELECT * FROM n_recipe_instruction WHERE id_test_product = {$id}")->fetch();
$check($instr && $instr['id_recipe'] === null && (int) $q("SELECT COUNT(*) FROM n_recipe_instruction_step WHERE id_instruction = {$instr['id']}") === 3,
    'étapes dans l\'instruction du lot A rattachée au produit de test (pas encore de recette ERP)');

// --- 2. Produkt
$check($code(fn() => $np->save($id, ['product' => ['id_category' => 99]], $kp)) === 'VALIDATION_FAILED:422'
    && $code(fn() => $np->save($id, ['product' => ['bake_state' => 'frozen']], $kp)) === 'VALIDATION_FAILED:422'
    && $code(fn() => $np->save($id, ['product' => ['name' => 'A']], $kp)) === 'VALIDATION_FAILED:422'
    && $code(fn() => $np->save($id, ['product' => ['price' => 3]], $kp)) === 'VALIDATION_FAILED:422', 'produit : catégorie inconnue, cuisson inconnue, nom trop court, prix (bureau) → 422');
$c = $np->save($id, ['step' => 2, 'product' => ['name' => 'Croissant pistacjowy', 'name_fr' => 'Croissant pistache', 'id_category' => 7, 'weight_g' => 85, 'weight_raw_g' => 95, 'bake_state' => 'none']], $kp);
$check($c['product']['category']['name'] === 'Wiennoiserie' && $c['name_fr'] === 'Croissant pistache' && $c['product']['bake_state_label'] === 'surowy mrożony'
    && (int) $q("SELECT id_category FROM test_product WHERE id = {$id}") === 7 && $c['done']['product'] === false && $c['step'] === 2,
    'produit : nom FR, catégorie (sur le produit de test), poids, livré « surowy mrożony » ; pas fini sans photo');
$np->addStep($id, ['title' => 'Smarowanie jajkiem przed pieczeniem', 'phase' => 'finish', 'photo' => $jpg], $kp);
$c = $np->setPhoto($id, ['kind' => 'main', 'photo' => $jpg], $kp);
$check($code(fn() => $np->setPhoto($id, ['kind' => 'side', 'photo' => $jpg], $kp)) === 'VALIDATION_FAILED:422'
    && $code(fn() => $np->setPhoto($id, ['kind' => 'cut', 'photo' => 'data:text/plain;base64,AAAA'], $kp)) === 'NEW_PRODUCT_REFUSED:422', 'photo : sorte inconnue / pas une image → refus');
$check(count($c['product']['finishing']) === 1 && $c['product']['finishing'][0]['phase'] === 'finish' && count($c['recipe']['steps']) === 3 && $c['product']['main_photo_id'] > 0
    && $c['done']['product'] === true && $c['summary']['product'] === 'surowy mrożony · 95 g', 'finition à part (phase finish), photo principale ; « surowy mrożony · 95 g » (poids avant cuisson pour un cru)');

// --- 3. Kontrola jakości
$check($code(fn() => $np->save($id, ['quality' => ['target_g' => 95, 'tolerance_g' => 95]], $kp)) === 'VALIDATION_FAILED:422', 'tolérance ≥ poids cible : 422');
$np->save($id, ['step' => 3, 'quality' => ['target_g' => 95, 'tolerance_g' => 5]], $kp);
$check($code(fn() => $np->addQuality($id, ['kind' => 'bad', 'photo' => $jpg], $kp)) === 'NEW_PRODUCT_REFUSED:422', '« Niedobry » sans raison : refusé');
$np->addQuality($id, ['kind' => 'good', 'photo' => $jpg, 'caption' => 'Równe zwinięcie'], $kp);
$np->addQuality($id, ['kind' => 'good', 'photo' => $jpg], $kp);
$c = $np->addQuality($id, ['kind' => 'bad', 'photo' => $jpg, 'reason_code' => 'bake'], $kp);
$check(count($c['quality']['good']) === 2 && $c['quality']['bad'][0]['reason_label'] === 'Wypiek / kolor' && $c['quality']['target_g'] === 95.0 && $c['done']['quality'] === true
    && $c['summary']['quality'] === '2 Dobry · 1 Niedobry' && $c['quality']['reasons'] === ['bake'], 'qualité : 2 Dobry, 1 Niedobry (raison du lot A), poids cible ± 5 g');
$bad = $c['quality']['bad'][0]['id'];
$c = $np->removeItem($id, 'quality', $bad, $kp);
$check(count($c['quality']['bad']) === 0 && $code(fn() => $np->removeItem($id, 'quality', $bad, $kp)) === 'NOT_FOUND:404', 'référence retirée ; deuxième fois : 404');
$c = $np->addQuality($id, ['kind' => 'bad', 'photo' => $jpg, 'reason_code' => 'shape', 'caption' => 'Krzywy'], $kp);

// --- Envoi trop tôt
try { $np->send($id, $kp); $miss = 'none'; } catch (ApiException $e) { $miss = $e->errorCode() . ' ' . ($e->params()['missing'] ?? ''); }
$check($miss === 'NEW_PRODUCT_INCOMPLETE sztuk w opakowaniu, opakowań w kartonie, opakowanie', '« Wyślij do biura » trop tôt : 422 avec ce qui manque (pakowanie)');

// --- 4. Pakowanie
$trays = array_column($np->trays(), 'id', 'width_mm');
$check($code(fn() => $np->save($id, ['packaging' => ['id_tray' => 99]], $kp)) === 'VALIDATION_FAILED:422' && $code(fn() => $np->save($id, ['packaging' => ['ppb' => 0]], $kp)) === 'VALIDATION_FAILED:422'
    && $code(fn() => $np->save($id, ['packaging' => ['pack_type' => 'box']], $kp)) === 'VALIDATION_FAILED:422', 'emballage : plaque inconnue, 0 pièce, emballage inconnu → 422');
$c = $np->save($id, ['step' => 4, 'packaging' => ['id_tray' => $trays[600], 'piece_w_mm' => 90, 'piece_d_mm' => 130, 'gap_mm' => 10]], $kp);
$check($c['packaging']['per_tray'] === 16 && $c['packaging']['calc']['rotated'] === true && $c['packaging']['calc']['recommended'] === 8
    && array_column($c['packaging']['calc']['options'], 'ppb') === [16, 8, 4, 2] && $c['packaging']['tray']['name'] === 'Blacha 60 × 40 cm', 'pièces par plaque recalculées au serveur : 16 (tournées), propositions 16 / 8 / 4 / 2, recommandé 8');
$c = $np->save($id, ['packaging' => ['ppb' => 8, 'bpc' => 6, 'pack_type' => 'bag_pe']], $kp);
$check($c['packaging']['ppc'] === 48 && $c['packaging']['packs_per_tray'] === 2 && $c['packaging']['pack_type_label'] === 'worek PE' && $c['missing'] === [] && $c['done']['packaging'] === true
    && $c['summary']['packaging'] === '8 szt. · worek PE · × 6', '8 par sachet (2 sachets = 1 plaque), 6 sachets par carton = 48 ; plus rien ne manque');
$c = $np->save($id, ['packaging' => ['gap_mm' => 30]], $kp);
$check($c['packaging']['per_tray'] === 10 && $c['packaging']['packs_per_tray'] === null && $c['packaging']['ppb'] === 8, 'écart 3 cm : 10 par plaque (5 × 2), 8 ne tombe plus juste (signalé), rien d\'autre ne bouge');
$c = $np->save($id, ['packaging' => ['gap_mm' => 10]], $kp);

// --- Reprise
$again = $np->show($id, $kp);
$tiles = $np->home($kp)['drafts'];
$check($again['step'] === 4 && $again['packaging']['ppb'] === 8 && count($again['recipe']['steps']) === 3 && $tiles[0]['id'] === $id && $tiles[0]['step_label'] === 'Pakowanie'
    && $tiles[0]['status'] === 'draft' && $tiles[0]['main_photo_id'] === $again['product']['main_photo_id'], 'reprise : même fil, à l\'écran Pakowanie ; liste « à reprendre » de la tablette');
$fr = $np->show($id, $ctx(10, 'fr'));
$check($fr['summary']['recipe'] === '4 ingrédients, 3 étapes' && $fr['product']['bake_state_label'] === 'cru surgelé' && $fr['recipe']['lines'][2]['name'] === 'Pistaches hachées', 'en français : sous-titres, cuisson, noms FR');

// --- Photos : seulement celles de ce produit
$other = $di->get(App\Services\Recipe\RecipeInstructionService::class)->addPhoto($jpg, 'desk', 1, null);
$ph = $np->photo($id, $again['product']['main_photo_id'], $kp);
$check(str_starts_with($ph['src'], 'data:image/jpeg;base64,') && $code(fn() => $np->photo($id, $other, $kp)) === 'NOT_FOUND:404'
    && $np->deskPhoto($id, $s2['photo_id']) !== null && $np->deskPhoto($id, $other) === null, 'photos servies (tablette, bureau) seulement pour ce produit');

// --- Onglet de la tablette (DevProductService::list)
$dev = $di->get(DevProductService::class);
$l10 = $dev->list($kp);
$l12 = $dev->list($ctx(12));
$check($l10['new_product'] === ['allowed' => true, 'drafts' => 1] && $l12['new_product']['allowed'] === false && $l10['products'] === [],
    'onglet « Nowe produkty » : « Nowy produkt » pour le kierownik (1 en cours), pas pour le boulanger ; brouillon invisible des tablettes de groupe');

// --- « Wyślij do biura »
$c = $np->send($id, $kp);
$dv = $pdo->query("SELECT * FROM n_dev_product WHERE id_test_product = {$id}")->fetch();
$n = $pdo->query('SELECT * FROM app_notification')->fetch();
$check($c['status'] === 'sent' && $c['stage'] === 'launch' && $dv['stage'] === 'launch' && (int) $dv['on_tablet'] === 1 && (int) $dv['recipe_confirmed_by'] === 10
    && (int) $q("SELECT id_status FROM test_product WHERE id = {$id}") === 2 && $c['sent_by'] === 'Anna Kowalska', 'envoyé : étape « Wprowadzenie », recette confirmée par la personne, montré au groupe, statut « W produkcji »');
$check($n && $n['type'] === 'dev_trial' && str_contains($n['title'], 'Nowy produkt z tabletu') && $n['link_url'] === '/test-products/' . $id . '/tablet', 'cloche ERP : lien vers la carte du produit de test');
$check(count($dev->list($kp)['products']) === 1 && $np->save($id, ['quality' => ['tolerance_g' => 4]], $kp)['quality']['tolerance_g'] === 4.0, 'après l\'envoi : visible sur la tablette du groupe, encore corrigeable');

// --- Assistant de lancement (bureau)
$pre = $dev->launchPrefill($id);
$t = $pre['tablet'];
$check($pre['name'] === 'Croissant pistacjowy' && $pre['id_category'] === 7 && $pre['id_section'] === 4 && $t['weight'] === 95 && $t['ppb'] === 8 && $t['bpc'] === 6 && $t['ppc'] === 48
    && $t['bake_state'] === 'none' && $t['name_fr'] === 'Croissant pistache', 'préremplissage : nom, catégorie, section, poids (avant cuisson : livré cru), 8 × 6 = 48 par carton');
$check($t['card']['source'] === 'tablet' && $t['card']['yield_pcs'] === 48.0 && $t['card']['materials'] === [['id' => 100, 'quantity' => 120.0, 'name' => 'Pistacje siekane'], ['id' => 101, 'quantity' => 150.0, 'name' => 'Jajko do smarowania']]
    && array_column($t['card']['semi_products'], 'id') === [50, 51], 'ingrédients du zarób (48 pièces) pour l\'assistant : surowce et półprodukty, comme une karta technologiczna');
$wiz = (string) file_get_contents(__DIR__ . '/../App/Views/product/product/wizard.twig');
$ctl = (string) file_get_contents(__DIR__ . '/../App/Controllers/Web/Product/ProductRecipeWizardController.php');
$check(str_contains($ctl, "\$prefill['tablet']['card']") && str_contains($wiz, "c.source === 'tablet'") && str_contains($wiz, "['ppb', T.ppb]"), 'assistant : brouillon de la tablette avant la karta, poids / sachet / carton préremplis');
$desk = $np->forDesk($id);
$check($desk['recipe']['steps'][1]['temp_c'] === 26.0 && count($desk['product']['finishing']) === 1 && $desk['packaging']['per_tray'] === 16 && $np->forDesk(9999) === null, 'carte du bureau : tout le fil en lecture');

// --- Lancement : produit ERP créé par l'assistant (recette 30), puis DevProductService::launch → NewProductService::onLaunch
$pdo->exec("INSERT INTO final_product (id, name, id_recipe, id_category) VALUES (900, 'Croissant pistacjowy', 30, 7)");
$r = $np->onLaunch($id, 900, 30, 1);
$ins = $pdo->query("SELECT * FROM n_recipe_instruction WHERE id_recipe = 30")->fetch();
$check($r === ['steps' => 4, 'photo' => true] && $ins && $ins['id_test_product'] === null && (int) $q("SELECT COUNT(*) FROM n_recipe_instruction_step WHERE id_instruction = {$ins['id']}") === 4
    && (int) $q("SELECT COUNT(*) FROM n_recipe_quality_ref WHERE id_instruction = {$ins['id']}") === 3, 'lancement : étapes (3 + 1 finition) et références qualité rattachées à la recette du produit (brouillon à approuver)');
$check((int) $q('SELECT COUNT(*) FROM n_product_media WHERE id_final_product = 900 AND slot = 0 AND image IS NOT NULL') === 1, 'photo principale = vignette du produit (emplacement 0)');
$pdo->exec("UPDATE n_dev_product SET stage = 'launched', id_final_product = 900 WHERE id_test_product = {$id}");
$check($code(fn() => $np->save($id, ['quality' => ['tolerance_g' => 3]], $kp)) === 'NEW_PRODUCT_CLOSED:409' && $np->home($kp)['drafts'] === [] && $dev->launchPrefill($id) === null,
    'produit lancé : fil fermé (409), plus dans la liste à reprendre, plus de préremplissage');
$check($np->forDesk($id)['launched'] === true && $np->forDesk($id)['final_product_id'] === 900, 'carte du bureau après lancement : « wprowadzony », produit lié');

// --- Plaques (bureau)
$saved = $np->saveTrays([['id' => $trays[600], 'name' => 'Blacha 60 × 40 cm', 'width_mm' => 400, 'depth_mm' => 600, 'active' => true], ['name' => 'Blacha 58 × 38', 'width_mm' => 580, 'depth_mm' => 380]], 1);
$check(count($saved) === 3 && $saved[0]['width_mm'] === 600 && $saved[0]['depth_mm'] === 400 && $saved[2]['active'] === false && array_column($np->home($ctx(10))['options']['trays'], 'width_mm') === [600, 580],
    'plaques : longueur = grand côté, ajout ; plaque retirée désactivée (pas supprimée), plus proposée');
try { $np->saveTrays([['name' => 'Za mała', 'width_mm' => 50, 'depth_mm' => 300]], 1); $tm = ''; } catch (App\Exceptions\CustomException $e) { $tm = $e->getMessage(); }
$check(str_contains($tm, '100 do 2000 mm'), 'plaques : dimensions hors limites refusées — « ' . $tm . ' »');

// --- Noyau de l'API (appareil + jeton de la personne)
$kernel = $di->get(WorkshopApiKernel::class);
$jwt = new Jwt(str_repeat('n', 48));
$token = fn(int $emp) => $jwt->encode(['iss' => KioskAuthService::AUDIENCE, 'aud' => KioskAuthService::AUDIENCE, 'sub' => (string) $emp, 'dev' => 1, 'iat' => time(), 'nbf' => time(), 'exp' => time() + 120, 'jti' => 'x']);
$call = function (string $method, string $path, ?int $emp, ?array $body = null) use ($kernel, $token) {
    $r = Request::create(WorkshopApiRoutes::PREFIX . $path, $method, [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT_LANGUAGE' => 'pl'], $body !== null ? json_encode($body) : null);
    $r->headers->set('X-Device-Token', 'dev-np-token');
    if ($emp !== null) $r->headers->set('X-Employee-Token', $token($emp));
    $res = $kernel->handle($r, WorkshopApiRoutes::PREFIX . parse_url($path, PHP_URL_PATH));
    return [$res->getStatusCode(), json_decode((string) $res->getContent(), true)];
};
[$st, $body] = $call('GET', '/kiosk/new-products', 12);
$check($st === 403 && $body['description'] === 'NEW_PRODUCT_RIGHT' && str_contains($body['message'], 'Instrukcje receptur'), 'API : boulanger refusé (403, message polonais)');
[$st, $body] = $call('POST', '/kiosk/new-products', 10, ['name' => 'Drożdżówka z makiem']);
$id2 = $body['data']['id'] ?? 0;
$check($st === 201 && $body['data']['step'] === 1, 'API : création (201)');
[$st, $body] = $call('PUT', '/kiosk/new-products/' . $id2, 10, ['packaging' => ['ppb' => 0]]);
$check($st === 422 && $body['description'] === 'VALIDATION_FAILED' && $body['errors'][0]['field'] === 'packaging.ppb' && stripos($body['errors'][0]['message'], 'sztuk w opakowaniu') !== false,
    'API : erreur de champ avec son nom polonais (« sztuk w opakowaniu »)');
[$st, $body] = $call('GET', '/kiosk/new-products/items?q=mą', 10);
$check($st === 200 && $body['data'][0]['name'] === 'Mąka T45', 'API : recherche');
[$st, $body] = $call('POST', '/kiosk/new-products/' . $id2 . '/send', 10);
$check($st === 422 && $body['description'] === 'NEW_PRODUCT_INCOMPLETE' && str_starts_with($body['message'], 'Brakuje jeszcze : składniki'), 'API : envoi incomplet, liste de ce qui manque');
[$st, $body] = $call('GET', '/kiosk/new-products/' . $id2 . '/photos/' . $other, 10);
$check($st === 404, 'API : photo d\'un autre produit → 404');

// --- Enregistrement : routes, OpenAPI, libellés, gabarits
$routes = array_map(fn($r) => $r[0] . ' ' . $r[1] . ' ' . $r[4], WorkshopApiRoutes::routes());
$mine = array_filter($routes, fn($r) => str_contains($r, '/kiosk/new-products'));
$check(count($mine) === 12 && !array_filter($mine, fn($r) => !str_ends_with($r, ' kiosk_employee')), '12 routes de la tablette, toutes avec la personne identifiée');
$spec = App\Core\Api\Workshop\OpenApiSpec::build('https://erp.test');
$check(isset($spec['paths']['/kiosk/new-products/{id}']['put'], $spec['paths']['/kiosk/new-products/{id}/send']['post'], $spec['components']['schemas']['NewProduct']['properties']['packaging']),
    'OpenAPI : fil documenté');
foreach (['pl', 'fr'] as $lang) {
    $api = json_decode((string) file_get_contents(__DIR__ . "/../public/resources/lang/api/{$lang}/production.json"), true);
    $check(isset($api['errors']['NEW_PRODUCT_RIGHT'], $api['errors']['NEW_PRODUCT_INCOMPLETE'], $api['errors']['NEW_PRODUCT_CLOSED'], $api['errors']['NEW_PRODUCT_REFUSED'], $api['errors']['NEW_PRODUCT_NOT_READY'],
        $api['field_errors']['TOO_SHORT'], $api['fields']['packaging.ppb'], $api['entities']['new_product']), "messages de l'API ({$lang})");
}
$up = json_decode((string) file_get_contents(__DIR__ . '/../public/resources/lang/ui/pl/newproduct.json'), true);
$uf = json_decode((string) file_get_contents(__DIR__ . '/../public/resources/lang/ui/fr/newproduct.json'), true);
$js = (string) file_get_contents(__DIR__ . '/../public/assets/js/workshop/kiosk-newproduct.js');
preg_match_all("/\\bL\\('(np_[a-z0-9_]+)'[,)]/", $js, $mk);
$check(array_keys($up) === array_keys($uf) && !array_diff(array_unique($mk[1]), array_keys($up)), 'libellés de la tablette PL / FR : mêmes clés, toutes celles du script existent (' . count(array_unique($mk[1])) . ')');
$css = (string) file_get_contents(__DIR__ . '/../public/assets/css/kiosk-newproduct.css');
$check(!preg_match('/border-radius:\s*(50%|9{3,}px|[2-9]\d+px)/', $css) && !preg_match('/border-radius:\s*(50%|9{3,}px)/', (string) file_get_contents(__DIR__ . '/../App/Views/product/test_product/tablet.twig') . (string) file_get_contents(__DIR__ . '/../App/Views/recipe/trays.twig')),
    'règle 8 : ni pastille ni cercle (rayons ≤ 16 px) dans la tablette, la carte et les plaques');
$kt = (string) file_get_contents(__DIR__ . '/../App/Views/workshop/kiosk.twig');
$kj = (string) file_get_contents(__DIR__ . '/../public/assets/js/workshop/kiosk.js');
$check(strpos($kt, 'kiosk-newproduct.js') < strpos($kt, 'workshop/kiosk.js') && str_contains($kt, 'kiosk-newproduct.css') && str_contains($kj, 'window.tfbNewProduct.mount(npCore()'),
    'tablette : script chargé avant kiosk.js, branché dans l\'onglet « Nowe produkty »');

if (getenv('NP_KEEP') !== '1') $pdo->exec("DROP DATABASE IF EXISTS {$dbName}");
echo "\nkiosk_new_product_test: {$pass} ok, {$fail} FAIL\n";
exit($fail ? 1 : 0);
