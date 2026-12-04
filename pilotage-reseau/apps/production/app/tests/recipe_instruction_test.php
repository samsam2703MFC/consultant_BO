<?php
declare(strict_types=1);
/*
 * [465] Instrukcje receptur (lot A) : migration 276 (rejouable : tables, raisons, colonne n_qc_control.reason_code,
 * droit « recipe_instructions » au Kierownik produkcji et à Jakość) ; brouillon créé à la première ouverture depuis les
 * anciennes étapes texte et, pour un produit fini, depuis les photos 1–4 de la fiche produit (octets copiés, rien
 * supprimé) ; enregistrement (validations en polonais) ; approbation (version, instantané pour la tablette) ; modification
 * après approbation (« zmieniona od vN », l'instantané reste) ; ajouts depuis la tablette (recordStep, addQualityRef) ;
 * limites des photos ; droit déclaré dans PageAccess.
 *
 *   php tests/recipe_instruction_test.php
 *
 * Base : TFB_TEST_DSN (défaut mysql:unix_socket=/run/mysqld/mysqld.sock), TFB_TEST_USER (root), TFB_TEST_PASS (vide).
 * Base erp_recipe_instruction_test recréée puis supprimée. Aucun appel réseau.
 */
require_once __DIR__ . '/../public/vendor/autoload.php';

use App\Core\TransactionManager;
use App\Core\Web\PageAccess;
use App\Exceptions\CustomException;
use App\Repositories\Workshop\RecipeInstructionRepository;
use App\Services\Recipe\RecipeInstructionService as S;

$fail = 0;
$pass = 0;
$check = function (bool $ok, string $label) use (&$fail, &$pass) { echo ($ok ? 'ok   ' : 'FAIL ') . $label . "\n"; $ok ? $pass++ : $fail++; };
$refused = function (callable $fn, string $needle, string $label) use ($check) {
    try {
        $fn();
        $check(false, $label . ' (brak wyjątku)');
    } catch (CustomException $e) {
        $check(str_contains($e->getMessage(), $needle), $label . ' — « ' . $e->getMessage() . ' »');
    }
};

// Bez bazy : droit déclaré, découpe des anciennes étapes texte.
$check(PageAccess::keyFor('/recipe-instructions/12') === 'recipe_instructions' && PageAccess::keyFor('/ajax/recipe-instructions/12/approve') === 'recipe_instructions'
    && PageAccess::keyFor('/recipe-instructions/photo/3') === 'recipe_instructions' && !PageAccess::adminOnly('recipe_instructions')
    && in_array('recipe_instructions', PageAccess::grantable(), true), 'droit « recipe_instructions » : pages, ajax et photos ; attribuable à un poste');
$check(S::splitText('Odważ mąkę.') === ['Odważ mąkę.', null], 'étape texte courte : titre seul');
[$t, $b] = S::splitText("Wyrób ciasto 4 minuty\nCiasto ma być gładkie.");
$check($t === 'Wyrób ciasto 4 minuty' && $b === "Wyrób ciasto 4 minuty\nCiasto ma być gładkie.", 'étape texte sur plusieurs lignes : 1re ligne en titre, texte entier en description');
[$t, $b] = S::splitText(str_repeat('Długie zdanie o cieście. ', 15));
$check(mb_strlen($t) <= 200 && $b !== null, 'étape texte longue : titre ≤ 200 caractères, texte entier gardé');

$dsn = getenv('TFB_TEST_DSN') ?: 'mysql:unix_socket=/run/mysqld/mysqld.sock';
try {
    $pdo = new PDO($dsn . ';charset=utf8mb4', getenv('TFB_TEST_USER') ?: 'root', getenv('TFB_TEST_PASS') ?: '',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
} catch (PDOException $e) {
    echo "recipe_instruction_test: PARTIAL (bez bazy : {$e->getMessage()}) — {$pass} ok, {$fail} FAIL\n";
    exit($fail ? 1 : 0);
}
$db = 'erp_recipe_instruction_test';
$pdo->exec("DROP DATABASE IF EXISTS {$db}");
$pdo->exec("CREATE DATABASE {$db} CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
$pdo->exec("USE {$db}");
foreach ([
    'CREATE TABLE user (id INT PRIMARY KEY, login VARCHAR(50), displayed_name VARCHAR(100))',
    'CREATE TABLE n_position (id INT PRIMARY KEY, code VARCHAR(40))',
    'CREATE TABLE n_page_access (id_position INT, page_key VARCHAR(40), PRIMARY KEY (id_position, page_key))',
    'CREATE TABLE product_recipe (id INT PRIMARY KEY, name VARCHAR(120), id_type INT)',
    'CREATE TABLE final_product (id INT PRIMARY KEY, name VARCHAR(120), id_recipe INT NULL)',
    'CREATE TABLE product_recipe_preparation_step (id INT AUTO_INCREMENT PRIMARY KEY, recipe_id INT, step_number INT, step_description TEXT)',
    'CREATE TABLE product_recipe_prepare_instruction_connection (id INT AUTO_INCREMENT PRIMARY KEY, id_recipe INT, prepare_step_num INT, prepare_step_desc TEXT)',
    'CREATE TABLE n_product_media (id_final_product INT NOT NULL, slot TINYINT UNSIGNED NOT NULL, mime VARCHAR(32) NULL, bytes INT NULL, image MEDIUMBLOB NULL,
        caption VARCHAR(300) NULL, caption_fr VARCHAR(300) NULL, updated_by INT NULL, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (id_final_product, slot))',
    'CREATE TABLE production_employee (id INT PRIMARY KEY, name VARCHAR(60), surname VARCHAR(60))',
    'CREATE TABLE n_prod_employee (id INT PRIMARY KEY, id_production_employee INT)',
    "CREATE TABLE n_qc_control (id INT AUTO_INCREMENT PRIMARY KEY, appearance ENUM('good','bad') NOT NULL, result ENUM('ok','warn','nc') NOT NULL)",
] as $sql) $pdo->exec($sql);
$pdo->exec("INSERT INTO user VALUES (5, 'anna', 'Anna Kierownik')");
$pdo->exec("INSERT INTO n_position VALUES (3, 'KIEROWNIK_PRODUKCJI'), (4, 'JAKOSC'), (6, 'LOGISTYKA')");
$pdo->exec("INSERT INTO production_employee VALUES (20, 'Anna', 'Kowalska')");
$pdo->exec("INSERT INTO n_prod_employee VALUES (80, 20)");
// Półprodukt avec étapes du formulaire ; półprodukt avec seulement les anciennes instructions ; produit fini avec photos de fiche.
$pdo->exec("INSERT INTO product_recipe VALUES (10, 'Ciasto francuskie', 2), (11, 'Krem', 2), (30, 'Croissant — receptura', 3), (40, 'Pusta', 2)");
$pdo->exec("INSERT INTO final_product VALUES (300, 'Croissant maślany 60 g', 30), (301, 'Croissant mini', 30)");
$pdo->exec("INSERT INTO product_recipe_preparation_step (recipe_id, step_number, step_description) VALUES
    (10, 2, 'Wyrób ciasto 4 minuty na wolnych obrotach'), (10, 1, 'Odważ mąkę, wodę, sól i masło'), (30, 1, 'Zawiń croissanta')");
$pdo->exec("INSERT INTO product_recipe_prepare_instruction_connection (id_recipe, prepare_step_num, prepare_step_desc) VALUES (11, 1, 'Zagotuj mleko'), (11, 2, 'Dodaj żółtka')");

$img = function (int $w, int $h, string $type = 'jpeg'): string {
    $im = imagecreatetruecolor($w, $h);
    imagefill($im, 0, 0, imagecolorallocate($im, 210, 160, 90));
    ob_start();
    $type === 'png' ? imagepng($im) : imagejpeg($im, null, 90);
    return (string) ob_get_clean();
};
$jpeg = $img(40, 30);
$st = $pdo->prepare('INSERT INTO n_product_media (id_final_product, slot, mime, bytes, image, caption) VALUES (?, ?, ?, ?, ?, ?)');
$st->execute([300, 0, 'image/jpeg', strlen($jpeg), $jpeg, 'Zdjęcie produktu']);
$st->execute([300, 1, 'image/jpeg', strlen($jpeg), $jpeg, 'Rozwałkuj ciasto na 4 mm']);
$st->execute([300, 3, null, null, null, 'Piecz 18 min w 175 °C']);
$st->execute([301, 2, 'image/jpeg', strlen($jpeg), $jpeg, null]);

$run = function () use ($pdo) {
    $sql = preg_replace('/^\s*--.*$/m', '', (string) file_get_contents(__DIR__ . '/../migrations/tfb/276_recipe_instruction.sql'));
    foreach (array_filter(array_map('trim', explode(';', $sql))) as $q) $pdo->exec($q);
};
$run();
$run();
$tables = array_column($pdo->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = '{$db}' AND TABLE_NAME LIKE 'n_%'")->fetchAll(), 'TABLE_NAME');
$check(!array_diff(['n_recipe_instruction', 'n_recipe_instruction_step', 'n_recipe_instruction_photo', 'n_recipe_quality_ref', 'n_quality_reason', 'n_recipe_instruction_reason'], $tables),
    'migration 276 jouée deux fois : 6 tables');
$check(in_array('reason_code', array_column($pdo->query('SHOW COLUMNS FROM n_qc_control')->fetchAll(), 'Field'), true), 'migration 276 : n_qc_control.reason_code ajoutée (une fois)');
$reasons = $pdo->query('SELECT code, label_pl, label_fr FROM n_quality_reason ORDER BY sort')->fetchAll();
$check(count($reasons) === 8 && $reasons[0] === ['code' => 'bake', 'label_pl' => 'Wypiek / kolor', 'label_fr' => 'Cuisson / couleur'] && end($reasons)['code'] === 'other',
    'raisons communes semées une fois : 8, de « Wypiek / kolor » à « Inne »');
$rights = array_map('intval', array_column($pdo->query("SELECT id_position FROM n_page_access WHERE page_key = 'recipe_instructions' ORDER BY id_position")->fetchAll(), 'id_position'));
$check($rights === [3, 4], 'droit « recipe_instructions » semé : Kierownik produkcji et Jakość seulement');

$svc = new S(new RecipeInstructionRepository($pdo), new TransactionManager($pdo));

// Brouillon depuis les étapes texte.
$e = $svc->forEditor(10, 5);
$check($e['state'] === 'draft' && $e['state_label'] === 'szkic' && $e['version'] === 0 && $e['recipe']['type'] === 'semi'
    && array_column($e['steps'], 'title') === ['Odważ mąkę, wodę, sól i masło', 'Wyrób ciasto 4 minuty na wolnych obrotach'],
    'première ouverture (półprodukt) : brouillon avec les étapes du formulaire, dans l\'ordre');
$e2 = $svc->forEditor(10, 5);
$check($e2['id'] === $e['id'] && count($e2['steps']) === 2, 'deuxième ouverture : même brouillon, rien en double');
$e = $svc->forEditor(11, 5);
$check(array_column($e['steps'], 'title') === ['Zagotuj mleko', 'Dodaj żółtka'], 'repli : anciennes instructions (product_recipe_prepare_instruction_connection)');

// Brouillon d'un produit fini : étape texte puis emplacements 1–4 des fiches (photo copiée, légende), fiche intacte.
$e = $svc->forEditor(30, 5);
$titles = array_column($e['steps'], 'title');
$check($e['recipe']['name'] === 'Croissant maślany 60 g' && $e['recipe']['type'] === 'product' && count($e['recipe']['products']) === 2
    && $titles === ['Zawiń croissanta', 'Rozwałkuj ciasto na 4 mm', 'Piecz 18 min w 175 °C', 'Etap 2 (zdjęcie z karty produktu)'],
    'produit fini : étape texte, puis slots 1–4 des deux fiches (légende en titre ; slot 0 ignoré)');
$check($e['steps'][1]['photo_id'] !== null && $e['steps'][1]['photo_id'] === $e['steps'][3]['photo_id'] && $e['steps'][2]['photo_id'] === null
    && $svc->photo($e['steps'][1]['photo_id'])['bytes'] === $jpeg, 'photos copiées (octets identiques, même image = une seule copie), slot sans image : étape sans photo');
$check((int) $pdo->query('SELECT COUNT(*) FROM n_product_media')->fetchColumn() === 4, 'fiche produit : rien supprimé dans n_product_media');

// Photos : limites.
$pngUrl = 'data:image/png;base64,' . base64_encode($img(20, 20, 'png'));
$p1 = $svc->addPhoto('data:image/jpeg;base64,' . base64_encode($jpeg), 'desk', 5, null);
$p2 = $svc->addPhoto($pngUrl, 'desk', 5, null);
$check($p2 > $p1 && $svc->photo($p2)['mime'] === 'image/png', 'photo JPEG et PNG acceptées (data URL)');
$refused(fn() => $svc->addPhoto('data:image/jpeg;base64,' . base64_encode(str_repeat('x', 2_600_000)), 'desk', 5, null), '2,5 MB', 'photo > 2,5 MB refusée');
$refused(fn() => $svc->addPhoto('data:image/gif;base64,R0lGODlhAQABAAAAACw=', 'desk', 5, null), 'JPEG, PNG albo WebP', 'GIF refusé');
$refused(fn() => $svc->addPhoto('data:image/jpeg;base64,' . base64_encode('pas une image du tout, juste du texte'), 'desk', 5, null), 'obraz', 'faux JPEG refusé');
$refused(fn() => $svc->addPhoto($pngUrl, 'usb', 5, null), 'źródło', 'source inconnue refusée');

// Enregistrement : validations en polonais.
$step = fn(array $o = []) => $o + ['title' => 'Odważ mąkę', 'body' => '', 'tag' => '', 'minutes' => '10', 'control' => 'none', 'value_min' => '', 'value_max' => '', 'value_unit' => '', 'photo_id' => null];
$refused(fn() => $svc->save(10, ['steps' => [$step(), $step(['title' => ' '])]], 5), 'Etap 2 : wpisz tytuł', 'titre vide refusé (Etap 2)');
$refused(fn() => $svc->save(10, ['steps' => [$step(['title' => str_repeat('a', 201)])]], 5), '200', 'titre > 200 refusé');
$refused(fn() => $svc->save(10, ['steps' => [$step(['minutes' => '1441'])]], 5), '0–1440', 'durée > 1440 min refusée');
$refused(fn() => $svc->save(10, ['steps' => [$step(['minutes' => '-3'])]], 5), '0–1440', 'durée négative refusée');
$refused(fn() => $svc->save(10, ['steps' => [$step(['control' => 'value', 'value_min' => '18', 'value_max' => '16', 'value_unit' => '°C'])]], 5), 'min. większe od maks.', 'min > max refusé');
$refused(fn() => $svc->save(10, ['steps' => [$step(['control' => 'value', 'value_max' => '8'])]], 5), 'jednostkę', 'valeur sans unité refusée');
$refused(fn() => $svc->save(10, ['steps' => [$step(['tag' => 'xxx'])]], 5), 'oznaczenie', 'marquage inconnu refusé');
$refused(fn() => $svc->save(10, ['steps' => [$step(['photo_id' => 999999])]], 5), 'zdjęcia', 'photo inexistante refusée');
$refused(fn() => $svc->save(10, ['steps' => [$step()], 'quality' => [['kind' => 'bad', 'photo_id' => $p1, 'caption' => 'Za ciemny']]], 5), 'Niedobry 1 : wybierz powód', '« Niedobry » sans raison refusé');
$refused(fn() => $svc->save(10, ['steps' => [$step()], 'quality' => [['kind' => 'good', 'photo_id' => null]]], 5), 'Dobry 1 : dodaj zdjęcie', 'référence sans photo refusée');
$refused(fn() => $svc->save(10, ['steps' => [$step()], 'quality' => array_fill(0, 7, ['kind' => 'good', 'photo_id' => $p1])], 5), 'najwyżej 6', '7 photos « Dobry » refusées');
$refused(fn() => $svc->save(10, ['steps' => [$step()], 'reasons' => ['nope']], 5), 'nieznany powód', 'raison inconnue refusée');
$check(count($svc->forEditor(10, 5)['steps']) === 2, 'refus : brouillon inchangé (transaction)');

$e = $svc->save(10, ['steps' => [
        $step(['title' => 'Odważ mąkę, wodę, sól i masło', 'tag' => 'haccp', 'control' => 'value', 'value_max' => '8', 'value_unit' => '°C', 'photo_id' => $p1]),
        $step(['title' => 'Wyrób ciasto', 'body' => 'Ciasto gładkie.', 'tag' => 'quality', 'minutes' => '4', 'control' => 'photo']),
    ], 'quality' => [
        ['kind' => 'good', 'photo_id' => $p1, 'caption' => 'Złoty, równy kolor.'],
        ['kind' => 'bad', 'photo_id' => $p2, 'caption' => 'Za ciemny.', 'reason_code' => 'bake'],
        ['kind' => 'bad', 'photo_id' => $p2, 'caption' => 'Płaski.', 'reason_code' => 'rise'],
    ], 'reasons' => ['shape']], 5);
$check(count($e['steps']) === 2 && $e['steps'][0]['value_max'] === 8.0 && $e['steps'][0]['value_unit'] === '°C' && $e['steps'][0]['photo_id'] === $p1
    && $e['steps'][1]['minutes'] === 4 && $e['state'] === 'draft', 'enregistrement : étapes, contrôle de valeur, photo ; toujours brouillon');
$check(count($e['quality']) === 3 && $e['reasons'] === ['bake', 'rise', 'shape'], 'références qualité 1 + 2 ; raisons du produit = cochées + celles des « Niedobry » (ordre de la liste)');
$check($svc->published(10) === null, 'jamais approuvée : rien pour la tablette');

// Approbation.
$refused(fn() => $svc->approve(40, 5), 'bez etapów', 'approbation sans étape refusée');
$e = $svc->approve(10, 5);
$pub = $svc->published(10);
$check($e['version'] === 1 && $e['state'] === 'approved' && $e['state_label'] === 'zatwierdzona v1' && $e['approved_by'] === 'Anna Kierownik',
    'approbation : v1, « zatwierdzona v1 », par Anna');
$check($pub['version'] === 1 && count($pub['steps']) === 2 && $pub['steps'][0]['title'] === 'Odważ mąkę, wodę, sól i masło' && $pub['steps'][0]['photo_id'] === $p1
    && count($pub['quality']['good']) === 1 && $pub['quality']['bad'][0]['reason_pl'] === 'Wypiek / kolor' && $pub['quality']['bad'][0]['reason_fr'] === 'Cuisson / couleur'
    && array_column($pub['reasons'], 'code') === ['bake', 'rise', 'shape'], 'instantané publié : étapes, photos, références avec raisons PL / FR, raisons proposées');
$refused(fn() => $svc->approve(10, 5), 'Brak zmian od wersji v1', 'deuxième approbation sans changement refusée');

// Enregistrer la même chose : pas de changement ; modifier : « zmieniona od v1 », l'instantané reste.
$same = ['steps' => array_map(fn($s) => $s, $e['steps']), 'quality' => $e['quality'], 'reasons' => $e['reasons']];
$e = $svc->save(10, $same, 5);
$check($e['state'] === 'approved' && !$e['changed'], 'enregistrement sans changement : reste « zatwierdzona v1 »');
$same['steps'][1]['title'] = 'Wyrób ciasto 4 minuty';
$e = $svc->save(10, $same, 5);
$check($e['changed'] && $e['state'] === 'changed' && $e['state_label'] === 'zmieniona od v1' && (int) $pdo->query('SELECT changed FROM n_recipe_instruction WHERE id_recipe = 10')->fetchColumn() === 1,
    'modification après approbation : changed = 1, « zmieniona od v1 »');
$check($svc->published(10)['steps'][1]['title'] === 'Wyrób ciasto' && $svc->published(10)['version'] === 1, 'la tablette garde la version approuvée v1');

// Tablette (lot B) : étape et références ajoutées au brouillon.
$tabletPhoto = 'data:image/jpeg;base64,' . base64_encode($img(60, 40));
$s = $svc->recordStep(10, ['title' => 'Laminowanie : 3 składania', 'minutes' => 75, 'control' => 'photo', 'photo' => $tabletPhoto], 80);
$check($s['no'] === 3 && $s['title'] === 'Laminowanie : 3 składania' && $s['photo']['source'] === 'tablet' && $s['photo']['by'] === 'Anna K.' && $s['photo']['at'] !== null,
    'recordStep : étape 3 ajoutée avec la photo de la tablette (source, « Anna K. », heure)');
$refused(fn() => $svc->recordStep(10, ['title' => ''], 80), 'Etap 4 : wpisz tytuł', 'recordStep : titre vide refusé');
$q = $svc->addQualityRef(10, ['kind' => 'bad', 'photo' => $tabletPhoto, 'caption' => 'Rozwinięty', 'reason_code' => 'shape'], 80);
$q2 = $svc->addQualityRef(10, ['kind' => 'good', 'photo_id' => $p1, 'caption' => 'Przekrój : plaster miodu.'], 80);
$refused(fn() => $svc->addQualityRef(10, ['kind' => 'bad', 'photo_id' => $p1], 80), 'wybierz powód', 'addQualityRef : « Niedobry » sans raison refusé');
$e = $svc->forEditor(10, 5);
$check(count($e['steps']) === 3 && $e['steps'][2]['photo']['source'] === 'tablet' && count($e['quality']) === 5 && $q['photo']['by'] === 'Anna K.' && $q2['kind'] === 'good'
    && $e['updated_by'] === 'tablet · Anna K.', 'ajouts de la tablette visibles dans l\'assistant (brouillon), dernière modification « tablet · Anna K. »');
for ($i = 0; $i < 3; $i++) $svc->addQualityRef(10, ['kind' => 'bad', 'photo_id' => $p2, 'reason_code' => 'other'], 80);
$refused(fn() => $svc->addQualityRef(10, ['kind' => 'bad', 'photo_id' => $p2, 'reason_code' => 'other'], 80), 'najwyżej 6', 'addQualityRef : 7e « Niedobry » refusé');
$check($svc->published(10)['version'] === 1 && count($svc->published(10)['steps']) === 2, 'tablette : toujours la v1 tant que le brouillon n\'est pas approuvé');
$e = $svc->approve(10, 5);
$check($e['version'] === 2 && !$e['changed'] && count($svc->published(10)['steps']) === 3 && count($svc->published(10)['quality']['bad']) === 6, 'nouvelle approbation : v2 publiée avec les ajouts de la tablette');

// Fiche produit (lecture) et recette inconnue.
$card = $svc->forProductCard(300);
$check($card['recipe_id'] === 30 && $card['exists'] && $card['state'] === 'draft' && count($card['steps']) === 4 && $card['url'] === '/recipe-instructions/30',
    'fiche produit : étapes de l\'instruction de la recette, état, lien vers l\'assistant');
$refused(fn() => $svc->forEditor(999, 5), 'Nie znaleziono receptury', 'recette inconnue : 404');

$pdo->exec("DROP DATABASE IF EXISTS {$db}");
echo "recipe_instruction_test: {$pass} ok, {$fail} FAIL\n";
exit($fail ? 1 : 0);
