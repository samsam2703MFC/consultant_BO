#!/usr/bin/env php
<?php
declare(strict_types=1);
ob_start(); // http_response_code() sans en-têtes déjà partis

/**
 * Tests de la fiche technique de la modale produit (panel/src/fiche_technique_tfb.php, 12/12/2026) — sans base, sans
 * réseau. La fiche brute de TF Buddy (`/products/{id}/technical-sheet/raw`, la forme que lit l'application cuisine) :
 * les repères, les allergènes (codes et noms, sous-recettes comprises), l'ordre du travail (chaque sous-recette avant ce
 * qui l'emploie), les quantités pour une pièce (le lot de base ramené à ce qu'il faut), la même sous-recette employée
 * deux fois, une boucle dans les données, la photo (https de TF Buddy seulement), la fiche d'une sous-recette ; puis la
 * route, avec un TF Buddy en doublure (les chemins lus, une fiche illisible, sans identifiant).
 *
 *   php panel/bin/tests_fiche_technique.php
 */
// --- doublures -----------------------------------------------------------------------
final class Db
{
    public static function rows(string $sql, array $a = []): array { return []; }
    public static function row(string $sql, array $a = []): ?array { return null; }
    public static function exec(string $sql, array $a = []): int { return 1; }
}
/** Le compte consultant : il ne lit rien ici (tout passe par le compte du magasin), il refuse. */
final class PanelApi
{
    public static ?string $jetonImpose = null;
    public static function config(): array { return ['base' => 'https://tfb.test/api/v1']; }
    public static function configured(): bool { return true; }
    public static function sondeGet(string $p, int $t = 12): array { return ['code' => 403, 'corps' => ['description' => 'SHOP_TOKEN_REQUIRED'], 'erreur' => null]; }
    public static function requete(string $m, string $p, ?array $b = null, int $t = 20): array { return ['code' => 403, 'data' => ['description' => 'SHOP_TOKEN_REQUIRED'], 'erreur' => null]; }
    public static function getParallele(array $c, int $n = 4, int $t = 25): array { $o = []; foreach ($c as $k => $p) { $r = tfbmAppel('GET', $p); $o[$k] = $r !== null && $r['code'] === 200 ? $r['corps'] : null; } return $o; }
    public static function binaire(string $p): array { return [404, '', 'text/plain']; }
}
/** Le compte du magasin (tfb_magasin.php) : des réponses toutes faites par « méthode chemin » ; les envois, dans l'ordre. */
$GLOBALS['jeton'] = 'j'; $GLOBALS['rep'] = []; $GLOBALS['envois'] = []; $GLOBALS['corpsTest'] = [];
function tfbmJeton(): ?string { return $GLOBALS['jeton']; }
function tfbmCharge(string $j): ?array { return ['sub' => 57, 'id_shop' => $GLOBALS['shopJeton'] ?? 3]; }
function tfbmAppel(string $m, string $p, ?array $b = null, int $t = 25): ?array
{
    if ($GLOBALS['jeton'] === null) { return null; }
    if ($m !== 'GET') { $GLOBALS['envois'][] = [$m . ' ' . $p, $b]; }
    $r = $GLOBALS['rep'][$m . ' ' . $p] ?? ($m === 'GET' ? [404, ['description' => 'NOT_FOUND_TEST']] : [200, ['success' => true]]);
    return ['code' => $r[0], 'corps' => $r[1], 'erreur' => null, 'compte' => 'magasin'];
}
function setting(string $k, mixed $d = null): mixed { return $d; }
function body(): array { return $GLOBALS['corpsTest']; }
function journalAdd(string $a, string $k, ?string $p, string $m): void {}

require __DIR__ . '/../src/clients_panel.php';
require __DIR__ . '/../src/achats.php';
require __DIR__ . '/../src/caisse.php';
require __DIR__ . '/../src/produits_tfb.php';
require __DIR__ . '/../src/prix_produit.php';
require __DIR__ . '/../src/boutique_tfb.php';


$ok = 0; $ko = 0;
function verifie(string $nom, bool $cond, string $detail = ''): void
{
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok  $nom\n"; }
    else { $ko++; echo "  KO  $nom" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}
function lit(array $get): array
{
    $_GET = $get + ['shop' => '3']; http_response_code(200);
    return pdtRoute('GET', '/dashboard/produits/fiche-technique');
}

// La fiche d'un produit, FICTIVE, dans la forme de TF Buddy.
$mayo = ['type' => 'sub-recipe', 'recipe_id' => 901, 'name' => 'Mayonnaise au thon', 'recipe_quantity' => '60', 'unit_name' => 'g', 'yield_quantity' => '1200',
    'elements' => [
        ['type' => 'ingredient', 'name' => 'Thon albacore', 'recipe_quantity' => '640', 'unit_name' => 'g', 'allergens' => ['fish']],
        ['type' => 'ingredient', 'name' => 'Mayonnaise', 'recipe_quantity' => '360', 'unit_name' => 'g', 'allergens' => ['eggs', 'mustard']],
        ['type' => 'ingredient', 'name' => 'Oignon rouge', 'recipe_quantity' => '200', 'unit_name' => 'g', 'allergens' => []]]];
$brut = ['object' => ['id' => 2300010, 'name' => 'FlipFlap - Thon', 'category_name' => 'FlipFlap', 'shelf_life_minutes' => 2880, 'shelf_life_category' => 'à partir du montage',
        'single_weight' => '185', 'storage_name' => 'Vitrine réfrigérée', 'storage_temperature' => '4', 'positioning_name' => 'Vitrine froide',
        'positioning_description' => 'étage du milieu', 'label_size' => '58x40', 'quantity_per_label' => 1, 'allergene' => 'cereals_gluten,milk',
        'reheating_time_minutes' => null],
    'recipe' => ['name' => 'FlipFlap - Thon', 'elements' => [
        ['type' => 'ingredient', 'name' => 'Pain FlipFlap', 'recipe_quantity' => '1', 'unit_name' => 'pce', 'allergens' => ['cereals_gluten']],
        $mayo,
        ['type' => 'ingredient', 'name' => 'Tomate', 'recipe_quantity' => '18', 'unit_name' => 'g', 'allergens' => []],
        ['type' => 'ingredient', 'name' => 'Sachet kraft', 'recipe_quantity' => '1', 'unit_name' => 'pce', 'is_part_of_package' => 1]]],
    'preparation' => ['types' => [['name' => 'Montage', 'duration_second' => 120]], 'steps' => [
        ['step_number' => 2, 'step_description' => "Garnir de salade,\npuis de tomate."], ['step_number' => 1, 'step_description' => 'Ouvrir la FlipFlap.'], ['step_number' => 3, 'step_description' => '  ']]],
    'package' => ['name' => 'Sachet FlipFlap', 'materials' => [['name' => 'Sachet kraft', 'quantity' => 1, 'unit_name' => 'pce'], ['name' => '']]],
    'competences' => [['name' => 'Montage froid'], ['name' => 'Hygiène HACCP'], ['name' => 'montage froid']],
    'photos' => ['main_photo' => 'https://tfb.test/storage/flipflap.jpg', 'photo_1' => 'javascript:alert(1)']];
$feuilleMayo = ['object' => ['name' => 'Mayonnaise au thon'], 'preparation' => ['types' => [['name' => 'Préparation', 'duration_second' => 720], ['name' => 'Repos', 'duration_second' => 1800]],
    'steps' => [['step_number' => 1, 'step_description' => 'Égoutter le thon.'], ['step_number' => 2, 'step_description' => 'Mélanger.']]]];

echo "La fiche d'un produit\n";
$F = fteFiche($brut, [901 => $feuilleMayo]);
verifie('ok, le nom, la catégorie', $F['ok'] === true && $F['nom'] === 'FlipFlap - Thon' && $F['categorie'] === 'FlipFlap' && $F['sous'] === false);
verifie('six repères, dans l’ordre de l’application cuisine', array_column($F['faits'], 'k') === ['Conservation', 'Poids unitaire', 'Stockage', 'Emplacement', 'Étiquette', 'Réchauffage'], json_encode(array_column($F['faits'], 'k')));
$f = array_column($F['faits'], null, 'k');
verifie('conservation en jours, avec sa catégorie', $f['Conservation']['v'] === '2 jours' && $f['Conservation']['s'] === 'à partir du montage', json_encode($f['Conservation']));
verifie('poids en grammes', $f['Poids unitaire']['v'] === '185 g');
verifie('stockage : la température, puis le lieu', $f['Stockage']['v'] === '4 °C' && $f['Stockage']['s'] === 'Vitrine réfrigérée', json_encode($f['Stockage']));
verifie('emplacement et sa description', $f['Emplacement']['v'] === 'Vitrine froide' && $f['Emplacement']['s'] === 'étage du milieu');
verifie('étiquette 58 × 40, une par étiquette', $f['Étiquette']['v'] === '58 × 40' && $f['Étiquette']['s'] === '1 par étiquette', json_encode($f['Étiquette']));
verifie('sans remise en température : aucun', $f['Réchauffage']['v'] === 'aucun');
verifie('allergènes : la fiche et les éléments, sous-recettes comprises, sans doublon, en noms', $F['allergenes'] === ['Gluten', 'Lait', 'Poisson', 'Œufs', 'Moutarde'], json_encode($F['allergenes'], JSON_UNESCAPED_UNICODE));
verifie('la photo : l’adresse https de TF Buddy', $F['photo'] === 'https://tfb.test/storage/flipflap.jpg', (string) $F['photo']);
verifie('compétences sans doublon', $F['competences'] === ['Montage froid', 'Hygiène HACCP'], json_encode($F['competences'], JSON_UNESCAPED_UNICODE));
verifie('emballage : le nom et ses matériaux nommés', $F['emballage']['nom'] === 'Sachet FlipFlap' && count($F['emballage']['materiaux']) === 1 && $F['emballage']['materiaux'][0]['q'] === 1.0);

echo "L'ordre du travail\n";
verifie('deux cartes : la sous-recette, puis le produit', count($F['cartes']) === 2 && $F['cartes'][0]['nom'] === 'Mayonnaise au thon' && $F['cartes'][1]['final'] === true, json_encode(array_column($F['cartes'], 'nom')));
$c1 = $F['cartes'][0]; $c2 = $F['cartes'][1];
verifie('la sous-recette : 60 g pour une pièce, lot de base 1200 g', $c1['pour'] === 60.0 && $c1['lot'] === 1200.0 && $c1['u'] === 'g' && $c1['id'] === 901);
verifie('ses quantités ramenées à une pièce (640 g pour 1200 g → 32 g)', abs($c1['lignes'][0]['q'] - 32.0) < 1e-9 && abs($c1['lignes'][1]['q'] - 18.0) < 1e-9, json_encode($c1['lignes']));
verifie('sa mise en œuvre vient de sa propre fiche', $c1['etapes'] === ['Égoutter le thon.', 'Mélanger.'] && $c1['temps'][0] === ['nom' => 'Préparation', 'min' => 12.0] && $c1['temps'][1]['min'] === 30.0);
verifie('elle est employée par la carte 2', $c1['utilisePar'] === 2);
verifie('la recette du produit renvoie à la carte 1', $c2['lignes'][1]['ref'] === 1 && $c2['lignes'][1]['q'] === 60.0 && $c2['lignes'][0]['ref'] === null);
verifie('étapes du produit : triées, retours à la ligne aplatis, vides retirées', $c2['etapes'] === ['Ouvrir la FlipFlap.', 'Garnir de salade, puis de tomate.'], json_encode($c2['etapes'], JSON_UNESCAPED_UNICODE));
verifie('une ligne d’emballage est marquée', !empty($c2['lignes'][3]['emballage']) && empty($c2['lignes'][0]['emballage']));
verifie('fiche de sous-recette absente : la carte reste, sans étapes', fteFiche($brut, [])['cartes'][0]['etapes'] === []);

$deux = $brut; $deux['recipe']['elements'][] = ['type' => 'sub-recipe', 'recipe_id' => 901, 'name' => 'Mayonnaise au thon', 'recipe_quantity' => '30', 'unit_name' => 'g', 'yield_quantity' => '1200', 'elements' => $mayo['elements']];
$D = fteFiche($deux, []);
verifie('la même sous-recette employée deux fois : une carte, 90 g, 48 g de thon', count($D['cartes']) === 2 && $D['cartes'][0]['pour'] === 90.0 && abs($D['cartes'][0]['lignes'][0]['q'] - 48.0) < 1e-9, json_encode($D['cartes'][0]));

$imb = ['recipe' => ['elements' => [['type' => 'sub-recipe', 'recipe_id' => 7, 'name' => 'Pâte', 'recipe_quantity' => 100, 'unit_name' => 'g', 'yield_quantity' => 1000, 'elements' => [
    ['type' => 'sub-recipe', 'recipe_id' => 8, 'name' => 'Levain', 'recipe_quantity' => 200, 'unit_name' => 'g', 'yield_quantity' => 400, 'elements' => [['type' => 'ingredient', 'name' => 'Farine', 'recipe_quantity' => 200, 'unit_name' => 'g']]]]]]],
    'object' => ['name' => 'Pain']];
$I = fteFiche($imb, [7 => ['preparation' => ['types' => [['name' => 'Long', 'duration_second' => 99999]]]]]);
verifie('imbriquées : le levain avant la pâte, même si la pâte est plus longue', array_column($I['cartes'], 'nom') === ['Levain', 'Pâte', 'Pain'], json_encode(array_column($I['cartes'], 'nom')));
verifie('imbriquées : 100 g de pâte ⇒ 20 g de levain ⇒ 10 g de farine', abs($I['cartes'][1]['lignes'][0]['q'] - 20.0) < 1e-9 && abs($I['cartes'][0]['lignes'][0]['q'] - 10.0) < 1e-9);
verifie('fteSousRecettes : à toute profondeur', fteSousRecettes($imb) === [7, 8]);

$sansLot = ['recipe' => ['elements' => [['type' => 'sub-recipe', 'recipe_id' => 5, 'name' => 'Sauce', 'recipe_quantity' => 50, 'unit_name' => 'g', 'elements' => [
    ['type' => 'ingredient', 'name' => 'A', 'recipe_quantity' => 60, 'unit_name' => 'g'], ['type' => 'ingredient', 'name' => 'B', 'recipe_quantity' => 40, 'unit_name' => 'g']]]]]];
$L = fteFiche($sansLot);
verifie('sans rendement : le lot est la somme des éléments de même unité (100 g ⇒ moitié)', $L['cartes'][0]['lot'] === 100.0 && $L['cartes'][0]['lignes'][0]['q'] === 30.0, json_encode($L['cartes'][0]));

echo "Les repères vides, la photo\n";
$V = fteFiche(['object' => ['name' => 'X', 'reheating_time_minutes' => 3, 'reheating_temperature_celsius' => 180], 'photos' => ['main_photo' => 'http://ailleurs.test/x.jpg']]);
$fv = array_column($V['faits'], null, 'k');
verifie('un repère vide le dit', $fv['Conservation']['v'] === '—' && !empty($fv['Conservation']['vide']) && $fv['Poids unitaire']['s'] === 'non renseigné dans TF Buddy');
verifie('réchauffage : 3 min à 180 °C', $fv['Réchauffage']['v'] === '3 min' && $fv['Réchauffage']['s'] === 'à 180 °C');
verifie('une photo hors de TF Buddy n’est pas rendue', $V['photo'] === null);
verifie('sans recette : une seule carte, vide', count($V['cartes']) === 1 && $V['cartes'][0]['lignes'] === []);
verifie('fteDit : 1,2 ; 640 ; 0,05', fteDit(1.2) === '1,2' && fteDit(640.0) === '640' && fteDit(0.05) === '0,05' && fteDit(1234.5) === '1 234,5');

echo "La fiche d'une sous-recette\n";
$S = fteFiche(['object' => ['name' => 'Mayonnaise au thon', 'shelf_life_minutes' => 2880], 'recipe' => ['name' => 'Mayonnaise au thon', 'yield_quantity' => '1.2', 'unit_name' => 'kg', 'elements' => $mayo['elements']],
    'preparation' => $feuilleMayo['preparation']], [], true);
verifie('quatre repères : rendement, conservation, stockage, emplacement', array_column($S['faits'], 'k') === ['Rendement', 'Conservation', 'Stockage', 'Emplacement'] && $S['faits'][0]['v'] === '1,2 kg', json_encode($S['faits'], JSON_UNESCAPED_UNICODE));
verifie('une carte, le lot de base, les quantités telles quelles', count($S['cartes']) === 1 && $S['cartes'][0]['lot'] === 1.2 && $S['cartes'][0]['lignes'][0]['q'] === 640.0 && $S['sous'] === true);
verifie('allergènes de ses éléments', $S['allergenes'] === ['Poisson', 'Œufs', 'Moutarde'], json_encode($S['allergenes'], JSON_UNESCAPED_UNICODE));

echo "La route\n";
$GLOBALS['rep'] = ['GET /products/2300010/technical-sheet/raw?lang_code=fr' => [200, ['success' => true, 'data' => $brut]],
    'GET /subrecipes/901/technical-sheet/raw?lang_code=fr' => [200, ['success' => true, 'data' => $feuilleMayo]]];
$R = lit(['id' => '2300010']);
verifie('la fiche du produit et la mise en œuvre de sa sous-recette', ($R['ok'] ?? false) === true && $R['id'] === 2300010 && $R['cartes'][0]['etapes'] === ['Égoutter le thon.', 'Mélanger.'] && $R['nSous'] === 1 && $R['nSousLues'] === 1, json_encode($R));
$R = lit(['sr' => '901']);
verifie('la fiche d’une sous-recette par `sr`', ($R['ok'] ?? false) === true && $R['sous'] === true && $R['id'] === 901, json_encode($R));
$R = lit(['id' => '5']);
verifie('une fiche que TF Buddy ne rend pas : le motif, pas d’erreur', ($R['ok'] ?? null) === false && str_contains((string) ($R['motif'] ?? ''), 'fiche technique de ce produit'), json_encode($R));
$R = lit([]);
verifie('sans identifiant : 400', http_response_code() === 400 && isset($R['error']));
$R = lit(['id' => '2300010', 'shop' => '0']);
verifie('sans magasin : refusé', ($R['ok'] ?? null) !== true);

echo "\n$ok ok, $ko KO\n";
exit($ko > 0 ? 1 : 0);
