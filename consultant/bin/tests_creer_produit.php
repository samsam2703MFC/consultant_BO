#!/usr/bin/env php
<?php
declare(strict_types=1);
/**
 * Tests de la création de produits (consultant/bin/creer_produit.php, 11/12/2026) : le plan livré, le corps de
 * POST /products bâti sur le produit modèle (Granola n° 6700134 tel que lu le 11/12/2026) et les relectures.
 * Rien n'est lu ni écrit.
 *
 *   php consultant/bin/tests_creer_produit.php
 */
const CPR_TEST = true;
require __DIR__ . '/creer_produit.php';

$echecs = 0;
$v = static function (bool $ok, string $m) use (&$echecs): void {
    if (!$ok) { $echecs++; fwrite(STDERR, 'ÉCHEC : ' . $m . "\n"); }
};

$plan = json_decode((string) file_get_contents(dirname(__DIR__) . '/docs/produits/croutons-thym.json'), true);
$v(cprPlanErreur($plan) === null, 'le plan livré est complet : ' . (cprPlanErreur($plan) ?? ''));
$v(array_column($plan['produits'], 'prix', 'poids') === [100 => '1.90', 200 => '3.50'], 'petit 100 g à 1,90 €, grand 200 g à 3,50 €');
$v($plan['categorie'] === 31000 && $plan['magasins'] === [2, 3, 4, 5], 'Épicerie, les quatre magasins');
$v(str_contains($plan['champs']['information_1'], 'pain (farine, eau, levure, sel), huile d\'olive, thym'), 'la composition donnée par Sam');

// Le plan refusé.
$v($plan['champs']['allergene'] === 'Céréales contenant du gluten' && str_ends_with($plan['champs']['information_1'], 'Allergène : gluten.') && str_ends_with($plan['champs']['information_2'], 'Allergeen: gluten.'), 'le gluten, dans le champ et dans les fiches');
$v(cprAMettreAJour($plan, ['allergene' => '', 'information_1' => $plan['champs']['information_1'], 'information_2' => 'ancien']) === ['information_2' => $plan['champs']['information_2'], 'allergene' => 'Céréales contenant du gluten'], 'un produit existant : seuls les textes qui diffèrent');
$v(cprAMettreAJour($plan, $plan['champs']) === [] && cprAMettreAJour($plan, null) === [], 'à jour, ou illisible : rien');
$v(cprPlanErreur(null) !== null, 'pas de plan');
$v(cprPlanErreur(['modele' => 1, 'categorie' => 1, 'magasins' => [2], 'produits' => [['nom' => 'A', 'poids' => 100, 'prix' => '0']]]) !== null, 'un prix nul');
$v(cprPlanErreur(['modele' => 1, 'categorie' => 1, 'magasins' => [2], 'champs' => ['max_portion_price' => 1], 'produits' => [['nom' => 'A', 'poids' => 1, 'prix' => '1']]]) !== null, 'un champ non permis');
$v(cprPlanErreur(['modele' => 1, 'categorie' => 1, 'magasins' => [2], 'produits' => [['nom' => 'A b', 'poids' => 1, 'prix' => '1'], ['nom' => 'a-B', 'poids' => 2, 'prix' => '2']]]) !== null, 'deux fois le même nom');

// Les prix.
$v(cprPrix('1.9') === '1.90' && cprPrix('3,5') === '3.50' && cprPrix(2) === '2.00', 'prix en texte à deux décimales');
$v(cprPrix('abc') === null && cprPrix('-1') === null && cprPrix(null) === null, 'prix illisibles');

// Le corps, sur le modèle lu.
$modele = ['id' => 6700134, 'id_brand' => 1, 'name' => 'Granola - Noisette & Miel', 'id_category' => 31000, 'tax_val_perc' => 6,
    'is_divisible' => 0, 'single_weight' => 350, 'is_vegetarian' => 1, 'id_recipe' => 460, 'id_storage' => '30', 'id_positioning' => 4,
    'is_prepared_before_sales' => 0, 'suggested_sale_price' => '9.90', 'quantity_per_label' => 1, 'shelf_life_minutes' => 43200,
    'label_size' => 'large', 'storage_temperature' => 20, 'shelf_life_category' => 'LSL', 'webshop_active' => 1,
    'click_and_collect' => 1, 'office_delivery' => 0, 'is_piece_based' => 1, 'information_1' => 'texte du granola'];
$c = cprCorps($modele, $plan, $plan['produits'][0]);
$requis = ['id_brand', 'name', 'id_category', 'tax_val_perc', 'is_divisible', 'single_weight', 'is_vegetarian', 'id_storage',
    'id_positioning', 'is_prepared_before_sales', 'suggested_sale_price', 'quantity_per_label', 'shelf_life_minutes', 'label_size',
    'storage_temperature', 'shelf_life_category'];
$v(array_diff($requis, array_keys($c)) === [], 'les 16 champs requis du contrat : ' . implode(', ', array_diff($requis, array_keys($c))));
$v($c['name'] === 'Croutons au Thym (petit)' && $c['id_category'] === 31000 && $c['single_weight'] === 100 && $c['suggested_sale_price'] === '1.90', 'nom, catégorie, poids, prix du plan');
$v($c['id_recipe'] === null && $c['is_vegetarian'] === 0 && $c['webshop_active'] === 0, 'ni la recette ni le végétarien ni le webshop du granola');
$v($c['id_storage'] === 30 && $c['tax_val_perc'] === 6 && $c['label_size'] === 'large', 'stockage, TVA et étiquette du modèle');
$v($c['information_1'] === $plan['champs']['information_1'] && str_starts_with($c['information_2'], 'Broodcroutons'), 'les textes du plan, pas ceux du granola');
$v(!array_key_exists('max_portion_price', $c) && !array_key_exists('id', $c), 'ni prix pour tous ni numéro');
$v($c['nutriscore'] === '' && $c['allergene'] === 'Céréales contenant du gluten' && $c['expected_margin'] === '0.00' && $c['production_planning_enabled'] === 0 && array_key_exists('id_package', $c), 'les colonnes que l\'insertion veut voir');
$v(cprCorps(['allergene' => 'Lait'] + $modele, ['champs' => []] + $plan, $plan['produits'][0])['allergene'] === '', 'jamais les allergènes du modèle');
$c2 = cprCorps(array_diff_key($modele, ['id_brand' => 1]), $plan, $plan['produits'][1]);
$v($c2['id_brand'] === 1 && $c2['single_weight'] === 200 && $c2['suggested_sale_price'] === '3.50', 'le grand format ; la marque par défaut');

// Les relectures.
$relu = ['id' => 7, 'name' => 'Croutons au Thym (petit)', 'id_category' => '31000', 'single_weight' => '100', 'suggested_sale_price' => '1.90',
    'information_1' => $c['information_1'], 'information_2' => $c['information_2'], 'allergene' => $c['allergene']];
$v(cprEcarts($c, $relu) === [], 'relu pareil');
$v(cprEcarts($c, ['suggested_sale_price' => '2.00'] + $relu) === ['suggested_sale_price'], 'un prix relu différent');
$v(cprEcarts($c, null) === ['fiche illisible'], 'une fiche illisible');
$v(cprFiche(['data' => [$relu]])['id'] === 7 && cprFiche([]) === null && cprFiche(['ok' => 1]) === null, 'les enveloppes de fiche');
$v(cprPrixMagasin(['data' => ['id' => 7, 'portion_price' => '1.90']]) === 1.9 && cprPrixMagasin([]) === null, 'le prix d\'un magasin');
$v(count(cprListe(['data' => [['id' => 1], ['x' => 2], ['id' => 3]]])) === 2 && cprListe('x') === [], 'les listes');
$v(cprNorm(' Croûtons au  Thym (Petit) ') === 'croutons au thym petit', 'les noms comparés');

if ($echecs > 0) { fwrite(STDERR, $echecs . " échec(s)\n"); exit(1); }
echo "tests_creer_produit : tout passe\n";
