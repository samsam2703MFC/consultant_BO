<?php
// Un faux ERP (TFBuddy) pour les tests de l'accès (29/11/2026) : trois réalms, trois comptes, leurs magasins.
// php -S 127.0.0.1:18941 trooper/tests/faux_erp.php — journal des appels dans FAUX_ERP_JOURNAL.
declare(strict_types=1);
$m = $_SERVER['REQUEST_METHOD']; $u = (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$corps = json_decode((string) file_get_contents('php://input'), true) ?: [];
$auth = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? '');
if ($j = getenv('FAUX_ERP_JOURNAL')) file_put_contents($j, json_encode(['m' => $m, 'u' => $_SERVER['REQUEST_URI'], 'auth' => $auth]) . "\n", FILE_APPEND);
header('Content-Type: application/json');
$rep = function (int $c, array $b) { http_response_code($c); echo json_encode($b); exit; };
const COMPTES = ['+32470000001' => ['admin', 'pdg-secret'], '+32470000002' => ['consultant', 'conseil-secret'], '+32470000003' => ['owner', 'franchise-secret'],
    '+32470000004' => ['admin', 'adjoint-secret']];
if ($m === 'POST' && preg_match('#^/api/v1/(admin|consultant|owner)/auth/login$#', $u, $r)) {
    $c = COMPTES[(string) ($corps['phone'] ?? '')] ?? null;
    if (!$c || $c[1] !== ($corps['password'] ?? '')) $rep(401, ['error' => 'invalid credentials']);
    if ($c[0] !== $r[1]) $rep(403, ['error' => 'no membership']);
    $rep(200, ['data' => ['access_token' => "tok-{$r[1]}-" . substr((string) $corps['phone'], -1), 'refresh_token' => "ref-{$r[1]}", 'expires_in' => 900]]);
}
if ($m === 'POST' && preg_match('#^/api/v1/(admin|consultant|owner)/auth/refresh$#', $u, $r))
    $rep(200, ['data' => ['access_token' => "tok-{$r[1]}-neuf", 'refresh_token' => "ref-{$r[1]}-2", 'expires_in' => 900]]);
$realm = preg_match('#^Bearer tok-(admin|consultant|owner)-#', $auth, $t) ? $t[1] : '';
if ($m === 'GET' && $u === '/api/v1/owner/shops') { if ($realm !== 'owner') $rep(401, []); $rep(200, ['data' => [['id' => 4, 'name' => 'Halle'], ['id' => 7, 'name' => 'Corbais']]]); }
if ($m === 'GET' && $u === '/api/v1/consultant/shops') { if ($realm !== 'consultant') $rep(401, []); $rep(200, ['data' => [['id' => 4, 'name' => 'Halle'], ['id' => 9, 'name' => 'Gosselies']]]); }
if ($m === 'GET' && $u === '/api/v1/owner/network/dashboard/today') { if ($realm !== 'owner') $rep(401, []); $rep(200, ['data' => ['revenue' => 1234.5, 'target' => 1100]]); }
if ($m === 'GET' && preg_match('#^/api/v1/consultant/shops/(\d+)/pnl$#', $u, $r)) { if ($realm !== 'consultant') $rep(401, []); $rep(200, ['data' => ['shop' => (int) $r[1], 'margin' => 0.31]]); }
// La Médiathèque (03/12/2026) : la liste et l'aperçu signé des matériaux actifs, pour tout jeton ; l'image signée.
if ($m === 'GET' && $u === '/api/v1/media-library') { if ($realm === '') $rep(401, ['code' => 'INVALID_TOKEN']);
    $rep(200, ['data' => ['items' => [['id' => 12, 'name' => 'Façade Halle', 'type' => 'image', 'tags' => ['halle']], ['id' => 13, 'name' => 'Croissants', 'type' => 'image', 'tags' => []]],
        'tags' => [['id' => 1, 'name' => 'halle']], 'filtre' => $_GET]]); }
if ($m === 'GET' && preg_match('#^/api/v1/media-library/(\d+)/preview$#', $u, $r)) { if ($realm === '') $rep(401, ['code' => 'INVALID_TOKEN']);
    if ($r[1] !== '12') $rep(404, ['error' => 'not found']);
    $rep(200, ['data' => ['signedUrl' => 'http://127.0.0.1:' . $_SERVER['SERVER_PORT'] . '/signe/12.png?sig=abc', 'expiresIn' => 300]]); }
if ($m === 'GET' && $u === '/signe/12.png') { $im = imagecreatetruecolor(400, 300); imagefill($im, 0, 0, imagecolorallocate($im, 200, 160, 120));
    header('Content-Type: image/png'); imagepng($im); exit; }
// Les recettes (04/12/2026, outil recette_produit) : les formes relevées sur l'ERP — une liste nue pour les magasins et les
// produits, un objet nu pour la recette chiffrée (/cost : rendement, lignes, sous-recettes déjà ramenées à la recette) et
// pour la recette (ses étapes). Le réalm consultant n'ouvre pas les recettes (403) : le refus de l'ERP se dit.
const PRODUITS = [
    4 => [['id' => 6700172, 'name' => 'Pain au chocolat nappé & crème', 'base_name' => 'Pain au chocolat nappé & crème', 'category_name' => 'Viennoiserie', 'id_recipe' => 501, 'is_active' => 1,
            'grouped_allergens' => 'Céréales contenant du gluten, Œufs, Lait', 'recipe_cost_net' => '1.61', 'portion_price' => '2.90'],
        ['id' => 1610006, 'name' => 'Croissant', 'base_name' => 'Croissant', 'category_name' => 'Viennoiserie Ind.', 'id_recipe' => 151, 'is_active' => 1, 'grouped_allergens' => ''],
        ['id' => 1610001, 'name' => 'Croissant Amandes', 'base_name' => 'Croissant Amandes', 'category_name' => 'Viennoiserie Ind.', 'id_recipe' => 146, 'is_active' => 1, 'grouped_allergens' => ''],
        ['id' => 1620005, 'name' => 'Mini croissant', 'base_name' => 'Mini croissant', 'category_name' => 'Mini-Viennoiserie', 'id_recipe' => 157, 'is_active' => 1, 'grouped_allergens' => ''],
        ['id' => 4940001, 'name' => 'Plateau Brunch Déjeuner – Sucré', 'base_name' => 'Plateau Brunch Déjeuner – Sucré', 'category_name' => 'Plateaux', 'id_recipe' => 494, 'is_active' => 1, 'grouped_allergens' => ''],
        ['id' => 3000001, 'name' => 'Tarte aux pommes', 'base_name' => 'Tarte aux pommes', 'category_name' => 'Tartes', 'id_recipe' => 300, 'is_active' => 1, 'grouped_allergens' => ''],
        ['id' => 7770001, 'name' => 'Baguette tradition', 'base_name' => 'Baguette tradition', 'category_name' => 'Pains', 'id_recipe' => null, 'is_active' => 1, 'grouped_allergens' => '']],
    7 => [['id' => 8800001, 'name' => 'Cougnou', 'base_name' => 'Cougnou', 'category_name' => 'Fêtes', 'id_recipe' => 610, 'is_active' => 1, 'grouped_allergens' => '']],
];
const COUTS = [
    501 => ['id' => 501, 'name' => 'Pain au chocolat nappé & crème', 'yield_quantity' => '1.00', 'cost_net' => 1.61, 'cost_complete' => true, 'allergens' => ['eggs', 'milk', 'cereals_gluten'], 'elements' => [
        ['recipe_id' => 469, 'name' => 'Crème pâtissière', 'type' => 'sub-recipe', 'recipe_quantity' => 100, 'yield_quantity' => '1000.00', 'unit_name' => 'g', 'elements' => [
            ['material_id' => 467, 'name' => 'Crème pâtissière (Poche)', 'type' => 'ingredient', 'recipe_quantity' => 1000, 'required_quantity' => 100, 'unit_name' => 'g']]],
        ['material_id' => 412, 'name' => 'Fondant chocolat', 'type' => 'ingredient', 'recipe_quantity' => 40, 'required_quantity' => 40, 'unit_name' => 'g'],
        ['material_id' => 148, 'name' => 'Pain au Chocolat', 'type' => 'ingredient', 'recipe_quantity' => 1, 'required_quantity' => 1, 'unit_name' => 'pcs']]],
    151 => ['id' => 151, 'name' => 'Croissant', 'yield_quantity' => '1.00', 'cost_net' => 0.38, 'cost_complete' => true, 'allergens' => ['cereals_gluten', 'milk'], 'elements' => [
        ['material_id' => 150, 'name' => 'Croissant', 'type' => 'ingredient', 'required_quantity' => 1, 'unit_name' => 'pcs']]],
    494 => ['id' => 494, 'name' => 'Plateau Brunch Déjeuner – Sucré', 'yield_quantity' => '1.00', 'cost_net' => 0, 'cost_complete' => false, 'allergens' => [], 'elements' => [
        ['material_id' => 1, 'name' => 'Confiture de Framboises', 'type' => 'ingredient', 'required_quantity' => 25, 'unit_name' => 'g'],
        ['material_id' => 2, 'name' => 'Granola - Noisette & Chocolat', 'type' => 'ingredient', 'required_quantity' => 0.05, 'unit_name' => 'pcs'],
        ['material_id' => 3, 'name' => 'Lait entier', 'type' => 'ingredient', 'required_quantity' => 200, 'unit_name' => 'ml']]],
    300 => ['id' => 300, 'name' => 'Tarte aux pommes', 'yield_quantity' => '8.00', 'cost_net' => 12.0, 'cost_complete' => true, 'allergens' => ['cereals_gluten'], 'elements' => [
        ['material_id' => 10, 'name' => 'Pâte brisée', 'type' => 'ingredient', 'required_quantity' => 500, 'unit_name' => 'g'],
        ['material_id' => 11, 'name' => 'Pommes Jonagold', 'type' => 'ingredient', 'required_quantity' => 1200, 'unit_name' => 'g']]],
    610 => ['id' => 610, 'name' => 'Cougnou', 'yield_quantity' => '1.00', 'cost_net' => 0.9, 'cost_complete' => true, 'allergens' => [], 'elements' => [
        ['material_id' => 20, 'name' => 'Cougnou cru', 'type' => 'ingredient', 'required_quantity' => 1, 'unit_name' => 'pcs']]],
];
const ETAPES = [494 => [['step_number' => 2, 'step_description' => "Laver soigneusement tous les fruits.\r\n"], ['step_number' => 1, 'step_description' => 'Préparation des bases boulangères']]];
if ($m === 'GET' && $u === '/api/v1/shops') { if ($realm === '') $rep(401, ['code' => 'INVALID_TOKEN']);
    $rep(200, [['id' => 4, 'name' => 'Neutralles SRL', 'representative_name' => 'Atelier by - Halle', 'city' => 'Halle'], ['id' => 7, 'name' => 'Berdiff s.a.', 'representative_name' => 'Atelier by - Corbais', 'city' => 'Corbais']]); }
if ($m === 'GET' && preg_match('#^/api/v1/shops/(\d+)/products/available$#', $u, $r)) { if ($realm === '') $rep(401, ['code' => 'INVALID_TOKEN']);
    if (!isset(PRODUITS[(int) $r[1]])) $rep(404, ['error' => 'shop not found']);
    // Le magasin 4 suit la pagination (la page 2 est vide) ; le 7 l'ignore et rend toujours la même page.
    $rep(200, (int) $r[1] === 4 && (int) ($_GET['page'] ?? 1) > 1 ? [] : PRODUITS[(int) $r[1]]); }
if ($m === 'GET' && preg_match('#^/api/v1/shops/(\d+)/recipes/(\d+)/cost$#', $u, $r)) { if ($realm === '') $rep(401, ['code' => 'INVALID_TOKEN']);
    if ($realm === 'consultant') $rep(403, ['code' => 'FORBIDDEN']);
    if (!isset(COUTS[(int) $r[2]])) $rep(404, ['error' => 'recipe not found']);
    $rep(200, COUTS[(int) $r[2]]); }
if ($m === 'GET' && preg_match('#^/api/v1/recipes/(\d+)$#', $u, $r)) { if ($realm === '') $rep(401, ['code' => 'INVALID_TOKEN']);
    if ($realm === 'consultant') $rep(403, ['code' => 'FORBIDDEN']);
    if (!isset(COUTS[(int) $r[1]])) $rep(404, ['error' => 'recipe not found']);
    $rep(200, ['id' => (int) $r[1], 'name' => COUTS[(int) $r[1]]['name'], 'materials' => [], 'subrecipes' => [], 'preparation_types' => [], 'preparation_steps' => ETAPES[(int) $r[1]] ?? []]); }
$rep(404, ['error' => 'not found']);
