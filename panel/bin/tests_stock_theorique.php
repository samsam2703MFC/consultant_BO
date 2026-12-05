#!/usr/bin/env php
<?php
declare(strict_types=1);
ob_start();

/**
 * Tests du stock théorique (panel/src/stock_theorique.php, 04/12/2026) — sans base, sans réseau.
 *
 *   php panel/bin/tests_stock_theorique.php
 *
 * Les unités, la recherche par mots, une recette dépliée (sous-recette, quantité brute, rendement), l'instant de
 * l'inventaire (UTC ramené à Bruxelles, calé sur sa trace dans le stock), les portions, les ventes depuis l'heure du
 * comptage, la prévision (les mêmes jours ouverts), le calcul (théorique, reste, jour de rupture, arrivage, commande à
 * réceptionner, stock négatif, unité à vérifier) ; puis la lecture entière avec un TF Buddy en doublure (les recettes
 * gardées, ce qui n'est pas encore lu est dit, la fiche du magasin que la route des pertes renvoie ne sort jamais),
 * la route, l'outil de l'assistant et l'à-faire de l'acheteur.
 */

// --- doublures -----------------------------------------------------------------------
final class Db
{
    public static function rows(string $sql, array $a = []): array { return []; }
    public static function row(string $sql, array $a = []): ?array { return null; }
    public static function exec(string $sql, array $a = []): int { return 1; }
}
final class PanelApi
{
    public static ?string $jetonImpose = null;
    public static function config(): array { return ['base' => 'https://tfb.test/api/v1']; }
    public static function configured(): bool { return true; }
    public static function sondeGet(string $p, int $t = 12): array { return ['code' => 403, 'corps' => ['description' => 'SHOP_TOKEN_REQUIRED'], 'erreur' => null]; }
    public static function requete(string $m, string $p, ?array $b = null, int $t = 20): array { return ['code' => 403, 'data' => ['description' => 'SHOP_TOKEN_REQUIRED'], 'erreur' => null]; }
    public static function getParallele(array $c, int $n = 4, int $t = 25): array { $o = []; foreach ($c as $k => $p) { $r = tfbmAppel('GET', $p); $o[$k] = $r !== null && $r['code'] === 200 ? $r['corps'] : null; } return $o; }
}
$GLOBALS['jeton'] = 'j'; $GLOBALS['rep'] = []; $GLOBALS['lus'] = []; $GLOBALS['reglages'] = []; $GLOBALS['tickets'] = []; $GLOBALS['muets'] = [];
function tfbmJeton(): ?string { return $GLOBALS['jeton']; }
$GLOBALS['charge'] = ['sub' => 57, 'id_shop' => 3, 'panel_session_id' => 'x', 'exp' => 2000000000, 'owner_name' => 'Test', 'owner_role' => 'OWNER', 'owner_lang_code' => 'fr', 'permissions' => []];
function tfbmCharge(string $j): ?array { return $GLOBALS['charge']; }
function tfbmAppel(string $m, string $p, ?array $b = null, int $t = 25): ?array
{
    if ($GLOBALS['jeton'] === null) { return null; }
    $GLOBALS['lus'][] = $m . ' ' . $p;
    $r = $GLOBALS['rep'][$m . ' ' . $p] ?? [404, ['description' => 'NOT_FOUND_TEST']];
    return ['code' => $r[0], 'corps' => $r[1], 'erreur' => null, 'compte' => 'magasin'];
}
function setting(string $k, mixed $d = null): mixed { return $GLOBALS['reglages'][$k] ?? $d; }
/** Les tickets gardés (stats_ventes.php) : un jour sans ticket est un jour fermé ; un jour « muet » n'est pas encore lu. */
function svProduitsJour(int $sid, string $j, int &$cout, int $budget, bool $detail = false, int $attendu = 0): ?array
{
    return in_array($j, $GLOBALS['muets'], true) ? null : ($GLOBALS['tickets'][$j] ?? []);
}
function svGrave(string $cle, array $v): void { $GLOBALS['reglages'][$cle] = $v; }
function body(): array { return []; }
function journalAdd(string $a, string $k, ?string $p, string $m): void {}

require __DIR__ . '/../src/clients_panel.php';
require __DIR__ . '/../src/stock_theorique.php';

$ok = 0; $ko = 0;
function verifie(string $nom, bool $cond, string $detail = ''): void
{
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok  $nom\n"; }
    else { $ko++; echo "  KO  $nom" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}
$proche = static fn ($a, float $b): bool => is_numeric($a) && abs((float) $a - $b) < 0.01;

echo "Les unités et la recherche\n";
verifie('kg, g, l, cl, ml, pièces', stkUnite('kg') === ['masse', 1000.0] && stkUnite(' G ') === ['masse', 1.0] && stkUnite('l') === ['volume', 1000.0] && stkUnite('cl') === ['volume', 10.0]
    && stkUnite('ml') === ['volume', 1.0] && stkUnite('pcs') === ['piece', 1.0] && stkUnite('') === ['piece', 1.0]);
verifie('« Baguettes » et « baguette » se trouvent, accents et majuscules ôtés', stkMots('Baguettes Tradition') === ['baguette', 'tradition'] && stkTrouve(stkMots('baguette'), 'Baguettes (x2)')
    && stkTrouve(stkMots('crème'), 'CREME FRAICHE 35 %') && !stkTrouve(stkMots('beurre'), 'Baguette'), json_encode(stkMots('Baguettes Tradition')));
verifie('tous les mots cherchés doivent y être ; sans mot, tout passe', !stkTrouve(stkMots('salade verte'), 'Salade iceberg') && stkTrouve(stkMots('salade ice'), 'Salade iceberg') && stkTrouve([], 'x'));

echo "Une recette dépliée\n";
$sandwich = ['yield_quantity' => 2, 'elements' => [
    ['type' => 'ingredient', 'material_id' => 63, 'required_quantity' => 1, 'quantity_cost' => 1, 'unit_name' => 'pcs'],
    ['type' => 'ingredient', 'material_id' => 280, 'required_quantity' => 60, 'quantity_cost' => 66.66, 'recipe_quantity' => 60, 'unit_name' => 'g'],
    ['type' => 'sub-recipe', 'recipe_quantity' => 1000, 'required_quantity' => 40, 'elements' => [
        ['type' => 'ingredient', 'material_id' => 5, 'required_quantity' => 18, 'quantity_cost' => 20, 'recipe_quantity' => 500, 'unit_name' => 'g'],
        ['type' => 'ingredient', 'material_id' => 280, 'required_quantity' => 0.01, 'unit_name' => 'kg'],
    ]],
    ['type' => 'ingredient', 'material_id' => 0, 'quantity_cost' => 5, 'unit_name' => 'g'],
]];
$r = stkRecette($sandwich);
verifie('la quantité brute (perte de la recette comprise), ramenée à une pièce par le rendement', $r[63] === [0.5, 'piece'] && $proche($r[5][0], 10.0) && $r[5][1] === 'masse', json_encode($r));
verifie('une sous-recette est dépliée : ses lignes portent le besoin du produit, pas sa quantité entière ; une matière deux fois se cumule (kg ramené en g)', $proche($r[280][0], 38.33), json_encode($r[280]));
verifie('une ligne sans matière est laissée ; sans rendement, une pièce', count($r) === 3 && stkRecette(['elements' => [['material_id' => 1, 'required_quantity' => 3, 'unit_name' => 'ml']]]) === [1 => [3.0, 'volume']]);

echo "L'instant de l'inventaire\n";
$stockTrace = [];
for ($i = 1; $i <= 16; $i++) { $stockTrace[] = ['id_material' => 1000 + $i, 'last_modified' => '2026-12-01 06:02:15']; }
$stockTrace[] = ['id_material' => 2000, 'last_modified' => '2026-12-03 09:00:00'];
verifie('l’heure UTC de TF Buddy est ramenée à Bruxelles et calée sur la trace du comptage dans le stock', stkInstantInventaire('2026-12-01 05:02:11', $stockTrace) === ['at' => '2026-12-01 06:02:15', 'source' => 'stock']);
verifie('une date déjà locale (pas de décalage dans TF Buddy) se cale aussi', stkInstantInventaire('2026-12-01 06:02:11', $stockTrace)['at'] === '2026-12-01 06:02:15');
verifie('sans trace à moins de trois heures : l’heure UTC ramenée à Bruxelles (été : + 2 h)', stkInstantInventaire('2026-07-01T05:00:00Z', $stockTrace) === ['at' => '2026-07-01 07:00:00', 'source' => 'inventaire']
    && stkInstantInventaire('2026-12-01 05:02:11', array_slice($stockTrace, 0, 10))['at'] === '2026-12-01 06:02:11');
verifie('une date illisible : rien', stkInstantInventaire('', $stockTrace) === null && stkInstantInventaire('pas une date', []) === null);

echo "Les ventes pliées par pièce\n";
[$q, $noms] = stkPlier([8 => ['500' => ['Sandwich', 3, 12.0, 4.0], '500:1' => ['Sandwich — 1/2', 4, 8.0, 2.0], '7:2' => ['Tarte — 1/4', 2, 5.0, 1.0]], 9 => ['500' => ['Sandwich', 1, 4.0, 1.0]]]);
verifie('une portion compte pour sa fraction de la pièce', $q[500] === [8 => 5.0, 9 => 1.0] && $q[7] === [8 => 0.5], json_encode($q));
verifie('le nom est celui du produit, sans sa portion', $noms === [500 => 'Sandwich', 7 => 'Tarte'], json_encode($noms, JSON_UNESCAPED_UNICODE));
$V = stkVendu(['2026-11-30' => [1 => [9 => 50.0]], '2026-12-01' => [1 => [5 => 10.0, 6 => 4.0, 7 => 20.0]], '2026-12-02' => [1 => [8 => 30.0], 2 => [8 => 1.0]]], '2026-12-01 06:02:15');
verifie('les ventes comptent dès l’heure de l’inventaire ; avant, elles sont déjà dans le comptage', $V === [1 => 54.0, 2 => 1.0], json_encode($V));

echo "La prévision\n";
$histo = ['2026-11-27' => [1 => 20.0], '2026-11-20' => [1 => 30.0], '2026-11-13' => [], '2026-11-06' => [1 => 10.0, 2 => 3.0],
    '2026-11-28' => [], '2026-11-21' => [], '2026-11-14' => [], '2026-11-07' => []];
$P = stkPrevision($histo, ['2026-12-04', '2026-12-05', '2026-12-06', '2026-12-11'], '2026-12-04');
verifie('la moyenne des mêmes jours OUVERTS (un jour fermé n’abaisse pas la moyenne)', $P['2026-12-04']['base'] === 3 && $P['2026-12-04']['lus'] === 4 && $proche($P['2026-12-04']['pieces'][1], 20.0) && $proche($P['2026-12-04']['pieces'][2], 1.0), json_encode($P['2026-12-04']));
verifie('fermé d’habitude ce jour-là : rien de prévu, et c’est su', $P['2026-12-05'] === ['pieces' => [], 'base' => 0, 'lus' => 4]);
verifie('aucun jour lu : la prévision est inconnue', $P['2026-12-06']['lus'] === 0);
verifie('pour un jour de la semaine prochaine, aujourd’hui (pas fini) ne compte pas : les quatre vendredis d’avant', $P['2026-12-11']['base'] === 3 && $proche($P['2026-12-11']['pieces'][1], 20.0), json_encode($P['2026-12-11']));

echo "Le calcul\n";
$D = [
    'stock' => [
        ['id_material' => 63, 'material_name' => 'Baguette crue', 'category_name' => 'Pains', 'current_quantity' => 120, 'unit_name' => 'pcs', 'exist_in_inventory' => 1],
        ['id_material' => 5, 'material_name' => 'Beurre', 'current_quantity' => 10, 'unit_name' => 'kg'],
        ['id_material' => 77, 'material_name' => 'Œufs', 'current_quantity' => 30, 'unit_name' => 'pcs'],
        ['id_material' => 90, 'material_name' => 'Crème', 'current_quantity' => 1, 'unit_name' => 'l'],
        ['id_material' => 91, 'material_name' => 'Sel', 'current_quantity' => 0, 'unit_name' => 'kg'],
        ['id_material' => 92, 'material_name' => 'Hors stock', 'current_quantity' => 4, 'unit_name' => 'kg', 'exist_in_inventory' => 0],
    ],
    'depuis' => '2026-12-01 06:02:15',
    'ventes' => ['2026-12-01' => [1 => [5 => 10.0, 7 => 20.0], 3 => [7 => 10.0]], '2026-12-02' => [1 => [8 => 30.0], 2 => [8 => 5.0], 3 => [8 => 2.0], 4 => [8 => 2.0]],
        '2026-12-03' => [1 => [8 => 25.0], 5 => [8 => 10.0], 9 => [8 => 3.0]], '2026-12-04' => [1 => [8 => 6.0]]],
    'jetes' => [1 => 3.0, 9 => 1.0],
    'histo' => ['2026-11-27' => [1 => 20.0], '2026-11-20' => [1 => 20.0], '2026-11-13' => [1 => 20.0], '2026-11-06' => [1 => 20.0],
        '2026-11-28' => [1 => 30.0], '2026-11-21' => [1 => 30.0], '2026-11-14' => [], '2026-11-07' => [1 => 30.0],
        '2026-11-29' => [], '2026-11-22' => [], '2026-11-15' => [], '2026-11-08' => []],
    'recettes' => [1 => [63 => [1.0, 'piece']], 2 => [63 => [2.0, 'piece']], 3 => [63 => [0.5, 'piece'], 5 => [10.0, 'masse']], 4 => [77 => [50.0, 'masse']], 5 => [90 => [200.0, 'volume']]],
    'noms' => [1 => 'Baguette', 2 => 'Baguettes (x2)', 3 => 'Sandwich', 4 => 'Quiche', 5 => 'Éclair', 9 => 'Sachet'],
    'commandes' => [
        ['id' => 11, 'cle' => 'C-11', 'fournisseur' => 'Moulin', 'attendue' => '2026-12-03', 'lignes' => [[63, 100.0, 'pcs']]],
        ['id' => 12, 'cle' => 'C-12', 'fournisseur' => 'Laiterie', 'attendue' => '2026-12-05', 'lignes' => [[5, 5000.0, 'g']]],
        ['id' => 13, 'cle' => 'C-13', 'fournisseur' => 'Plus tard', 'attendue' => '2026-12-20', 'lignes' => [[63, 500.0, 'pcs']]],
    ],
];
$C = stkCalcul($D, '2026-12-04 10:30:00', '2026-12-06');
$L = array_column($C['lignes'], null, 'id');
$b = $L[63];
verifie('théorique = stock − ventes × recette − jeté × recette (120 − 97 − 3)', $proche($b['vendu'], 97.0) && $proche($b['jete'], 3.0) && $proche($b['theorique'], 20.0), json_encode($b));
verifie('les ventes prévues : ce qui reste à vendre aujourd’hui (20 − 6) et samedi (30) ; dimanche fermé', $proche($b['besoin'], 44.0) && $proche($b['reste'], -24.0), json_encode($b));
verifie('la matière manquera samedi : son état et son jour', $b['etat'] === 'manque' && $b['rupture'] === '2026-12-05');
verifie('la commande attendue hier et pas réceptionnée n’est pas dans le stock ; si elle est bien arrivée, il reste 76', $proche($b['aReceptionner'], 100.0) && $proche($b['resteSiRecu'], 76.0) && $proche($b['arrivages'], 0.0), json_encode($b));
verifie('les produits qui la consomment, le plus gros d’abord', $b['produits'] === ['Baguette', 'Baguettes (x2)', 'Sandwich'], json_encode($b['produits'], JSON_UNESCAPED_UNICODE));
verifie('des grammes de recette sur un stock en kilos ; la commande à venir (en grammes) compte dans le reste', $proche($L[5]['vendu'], 0.12) && $proche($L[5]['theorique'], 9.88) && $proche($L[5]['arrivages'], 5.0) && $proche($L[5]['reste'], 14.88) && $L[5]['etat'] === 'ok', json_encode($L[5]));
verifie('une recette en grammes sur une matière en pièces : pas de calcul, à vérifier', $L[77]['etat'] === 'aVerifier' && $L[77]['theorique'] === null && $L[77]['reste'] === null, json_encode($L[77]));
verifie('la caisse a vendu plus que le stock ne portait : négatif, pas « rupture »', $L[90]['etat'] === 'negatif' && $proche($L[90]['theorique'], -1.0), json_encode($L[90]));
verifie('une matière à zéro que rien ne consomme, une matière hors stock : laissées', !isset($L[91]) && !isset($L[92]));
verifie('ce qui manque d’abord, puis les négatifs, les unités à vérifier, le reste', array_column($C['lignes'], 'id') === [63, 90, 77, 5], json_encode(array_column($C['lignes'], 'id')));
verifie('les comptes', $C['compte'] === ['tout' => 4, 'manque' => 1, 'negatif' => 1, 'aVerifier' => 1, 'nonCompte' => 0], json_encode($C['compte']));
// Une matière que TF Buddy ne tient pas du tout (stock 0, rien en commande) alors que la caisse en consomme.
$Dn = $D; $Dn['stock'][0]['current_quantity'] = 0; $Dn['commandes'] = [];
$Cn = stkCalcul($Dn, '2026-12-04 10:30:00', '2026-12-06');
$bn = array_column($Cn['lignes'], null, 'id')[63];
verifie('aucun stock tenu alors que la caisse en vend : pas de « −100 », pas de rupture, mais ce que les ventes prévues demandent', $bn['etat'] === 'nonCompte' && $bn['theorique'] === null && $bn['reste'] === null && $bn['rupture'] === null
    && $proche($bn['vendu'], 97.0) && $proche($bn['besoin'], 44.0) && $Cn['compte']['nonCompte'] === 1 && $Cn['compte']['manque'] === 0, json_encode($bn));
$Dn['commandes'] = [['id' => 11, 'fournisseur' => 'Moulin', 'attendue' => '2026-12-03', 'lignes' => [[63, 100.0, 'pcs']]]];
$bn2 = array_column(stkCalcul($Dn, '2026-12-04 10:30:00', '2026-12-06')['lignes'], null, 'id')[63];
verifie('stock à zéro mais une commande à réceptionner : le calcul se fait, la réception l’explique', $bn2['etat'] === 'negatif' && $proche($bn2['theorique'], -100.0) && $proche($bn2['resteSiRecu'], -44.0), json_encode($bn2));
verifie('à réceptionner : la commande attendue hier, son retard ; les autres sont à venir', count($C['aReceptionner']) === 1 && $C['aReceptionner'][0]['id'] === 11 && $C['aReceptionner'][0]['retard'] === 1
    && array_column($C['aVenir'], 'id') === [12, 13], json_encode($C['aReceptionner']));
verifie('un produit vendu ou jeté sans recette est dit, il n’est pas décompté', $C['nSansRecette'] === 1 && $C['sansRecette'][0] === ['id' => 9, 'nom' => 'Sachet', 'pieces' => 4.0], json_encode($C['sansRecette'], JSON_UNESCAPED_UNICODE));
$C2 = stkCalcul(['commandes' => [['id' => 13, 'attendue' => '2026-12-05', 'lignes' => [[63, 100.0, 'pcs']]]]] + $D, '2026-12-04 10:30:00', '2026-12-06');
$b2 = array_column($C2['lignes'], null, 'id')[63];
verifie('une commande qui arrive samedi couvre samedi : plus de rupture', $b2['etat'] === 'ok' && $b2['rupture'] === null && $proche($b2['reste'], 76.0), json_encode($b2));
$C3 = stkCalcul($D, '2026-12-04 10:30:00', '2026-12-04');
verifie('jusqu’à ce soir seulement : il en reste assez', array_column($C3['lignes'], null, 'id')[63]['etat'] === 'ok' && $proche(array_column($C3['lignes'], null, 'id')[63]['reste'], 6.0));

echo "Les dates, la recherche, le rappel\n";
verifie('la date : entre aujourd’hui et quatorze jours ; sans elle, dans trois jours', stkJusque('2026-12-10', '2026-12-04') === '2026-12-10' && stkJusque('2026-11-01', '2026-12-04') === '2026-12-04'
    && stkJusque('2027-03-01', '2026-12-04') === '2026-12-18' && stkJusque('', '2026-12-04') === '2026-12-07' && stkJusque(['x'], '2026-12-04') === '2026-12-07');
verifie('un jour dit en clair', stkJour('2026-12-10') === 'jeudi 10/12');
verifie('la recherche : le nom de la matière d’abord, sinon les produits qui la consomment', array_column(stkFiltrer($C['lignes'], 'baguettes'), 'id') === [63] && array_column(stkFiltrer($C['lignes'], 'éclair'), 'id') === [90]
    && array_column(stkFiltrer($C['lignes'], 'sandwich'), 'id') === [63, 5] && stkFiltrer($C['lignes'], 'chocolat') === [] && count(stkFiltrer($C['lignes'], ' ')) === 4);
verifie('une commande arrivée : « Réceptionner la commande arrivée », le fournisseur et son retard', stkReceptionTexte($C['aReceptionner']) === ['Réceptionner la commande arrivée', 'Moulin, attendue hier'], json_encode(stkReceptionTexte($C['aReceptionner']), JSON_UNESCAPED_UNICODE));
$quatre = [['id' => 1, 'fournisseur' => 'A', 'retard' => 0], ['id' => 2, 'fournisseur' => '', 'retard' => 3], ['id' => 3, 'fournisseur' => 'C', 'retard' => 1], ['id' => 4, 'fournisseur' => 'D', 'retard' => 0]];
verifie('plusieurs : leur nombre, les trois premières, le reste compté', stkReceptionTexte($quatre) === ['Réceptionner les 4 commandes arrivées', 'A, attendue aujourd’hui · commande n° 2, attendue il y a 3 jours · C, attendue hier · et 1 autre'], json_encode(stkReceptionTexte($quatre), JSON_UNESCAPED_UNICODE));
verifie('aucune : rien à dire', stkReceptionTexte([]) === ['', '']);

echo "La lecture entière, TF Buddy en doublure\n";
$inv = [
    ['id_material' => 63, 'material_name' => 'Baguette crue', 'category_name' => 'Pains', 'current_quantity' => 120, 'unit_name' => 'pcs', 'exist_in_inventory' => 1, 'last_modified' => '2026-12-01 06:02:15'],
    ['id_material' => 280, 'material_name' => 'Salade iceberg', 'category_name' => 'Légumes', 'current_quantity' => 3000, 'unit_name' => 'g', 'exist_in_inventory' => 1, 'last_modified' => '2026-12-01 06:02:15'],
    ['id_material' => 5, 'material_name' => 'Beurre', 'category_name' => 'Laitier', 'current_quantity' => 10, 'unit_name' => 'kg', 'exist_in_inventory' => 1, 'last_modified' => '2026-12-01 06:02:15'],
];
for ($i = 1; $i <= 14; $i++) { $inv[] = ['id_material' => 1000 + $i, 'material_name' => 'Réserve ' . $i, 'current_quantity' => 0, 'unit_name' => 'kg', 'exist_in_inventory' => 1, 'last_modified' => '2026-12-01 06:02:15']; }
$ing = static fn (int $m, float $net, float $brut, string $u): array => ['type' => 'ingredient', 'material_id' => $m, 'required_quantity' => $net, 'quantity_cost' => $brut, 'unit_name' => $u];
$GLOBALS['rep'] = [
    'GET /shops/3/material-inventory' => [200, $inv],
    'GET /shops/3/materials/stocktakings' => [200, [['id' => 8, 'created_at' => '2026-11-20 05:00:00', 'type' => 'MANUAL'], ['id' => 9, 'created_at' => '2026-12-01 05:02:11', 'type' => 'MANUAL']]],
    'GET /shops/3/products/available' => [200, [['id' => 1300003, 'name' => 'Baguette Tradition', 'id_recipe' => 68], ['id' => 1300016, 'name' => 'Baguettes (x2)', 'id_recipe' => 198],
        ['id' => 500, 'name' => 'Sandwich club', 'id_recipe' => 300], ['id' => 900, 'name' => 'Sachet', 'id_recipe' => 0]]],
    'GET /shops/3/orders?status=NEW,IN_TRANSIT' => [200, [
        ['id' => 11, 'order_key' => 'C-11', 'supplier_name' => 'Moulin', 'planned_delivery_date' => '2026-12-03', 'status' => 'IN_TRANSIT', 'id_shop' => 3],
        ['id' => 12, 'order_key' => 'C-12', 'supplier_name' => 'Laiterie', 'planned_delivery_date' => '2026-12-05', 'status' => 'NEW', 'id_shop' => 3,
            'products' => [['id_material' => 5, 'unit_name' => 'kg', 'pack_size_in_base_unit' => 5, 'ordered_qty' => 1]]],
        ['id' => 14, 'order_key' => 'C-14', 'supplier_name' => 'Un autre magasin', 'planned_delivery_date' => '2026-12-02', 'status' => 'IN_TRANSIT', 'id_shop' => 9],
    ]],
    'GET /orders/11?include=products,in_transit' => [200, ['id' => 11, 'id_shop' => 3, 'products' => [['id_material' => 63, 'unit_name' => 'pcs', 'pack_size_in_base_unit' => 50, 'ordered_qty' => 3, 'in_transit_qty' => 2]]]],
    'GET /shops/3/products/waste?from=2026-12-01&date_from=2026-12-01&to=2026-12-04&date_to=2026-12-04' => [200, [
        'shop' => ['name' => 'Magasin 3', 'mail_password' => 'MOT-DE-PASSE-SECRET', 'iban' => 'BE00-IBAN-SECRET'],
        'products' => [['id_product' => 1300003, 'product_name' => 'Baguette Tradition', 'waste_qty' => 3]]]],
    'GET /shops/3/recipes/68/cost' => [200, ['yield_quantity' => 1, 'elements' => [$ing(63, 1, 1, 'pcs')]]],
    'GET /shops/3/recipes/198/cost' => [200, ['yield_quantity' => 1, 'elements' => [$ing(63, 2, 2, 'pcs')]]],
    'GET /shops/3/recipes/300/cost' => [200, ['yield_quantity' => 1, 'elements' => [$ing(63, 0.5, 0.5, 'pcs'), $ing(280, 30, 33.33, 'g'), $ing(5, 10, 10, 'g')]]],
];
$GLOBALS['tickets'] = [
    '2026-12-01' => [5 => ['1300003' => ['Baguette Tradition', 10, 0, 0]], 7 => ['1300003' => ['Baguette Tradition', 20, 0, 0], '500' => ['Sandwich club', 10, 0, 0]]],
    '2026-12-02' => [8 => ['1300003' => ['Baguette Tradition', 30, 0, 0], '1300016' => ['Baguettes (x2)', 5, 0, 0], '500:1' => ['Sandwich club — 1/2', 4, 0, 0]]],
    '2026-12-03' => [8 => ['1300003' => ['Baguette Tradition', 25, 0, 0], '900' => ['Sachet', 3, 0, 0]]],
    '2026-12-04' => [8 => ['1300003' => ['Baguette Tradition', 6, 0, 0]]],
];
foreach (['2026-11-27', '2026-11-20', '2026-11-13', '2026-11-06'] as $j) { $GLOBALS['tickets'][$j] = [9 => ['1300003' => ['Baguette Tradition', 20, 0, 0]]]; }
foreach (['2026-11-28', '2026-11-21', '2026-11-07'] as $j) { $GLOBALS['tickets'][$j] = [9 => ['1300003' => ['Baguette Tradition', 30, 0, 0]]]; }
$R = stkLire(3, '2026-12-06', '2026-12-04 10:30:00');
$L = array_column($R['lignes'] ?? [], null, 'id');
verifie('le stock est lu et le théorique calculé, en entier', ($R['ok'] ?? false) === true && $R['calcule'] === true && $R['complet'] === true && $R['notes'] === [], json_encode($R['notes'] ?? $R, JSON_UNESCAPED_UNICODE));
verifie('le dernier inventaire : le plus récent, à l’heure du magasin, trois jours', $R['inventaire'] === ['le' => '2026-12-01 06:02', 'jours' => 3, 'heureLue' => 'dans le stock'], json_encode($R['inventaire'], JSON_UNESCAPED_UNICODE));
verifie('les baguettes : 120 − 97 vendues − 3 jetées = 20 ; il en faut 44 d’ici dimanche ; rupture samedi', $proche($L[63]['theorique'], 20.0) && $proche($L[63]['besoin'], 44.0) && $L[63]['rupture'] === '2026-12-05' && $L[63]['etat'] === 'manque', json_encode($L[63]));
verifie('la commande du Moulin (2 colis de 50 en route) est à réceptionner ; celle d’un autre magasin n’est pas lue', $proche($L[63]['aReceptionner'], 100.0) && array_column($R['aReceptionner'], 'id') === [11] && array_column($R['aVenir'], 'id') === [12], json_encode([$R['aReceptionner'], $R['aVenir']]));
verifie('la salade en quantité brute (33,33 g par sandwich, 12 sandwichs)', $proche($L[280]['vendu'], 399.96) && $proche($L[280]['theorique'], 2600.04), json_encode($L[280]));
verifie('le beurre : la commande à venir, lue dans la liste (1 colis de 5 kg)', $proche($L[5]['theorique'], 9.88) && $proche($L[5]['arrivages'], 5.0), json_encode($L[5]));
verifie('les matières sans stock ni mouvement ne sont pas listées', count($R['lignes']) === 3);
verifie('le produit sans recette est nommé', $R['nSansRecette'] === 1 && $R['sansRecette'][0]['nom'] === 'Sachet');
$sortie = json_encode($R, JSON_UNESCAPED_UNICODE);
verifie('la fiche du magasin que la route des pertes renvoie (mot de passe, compte bancaire) ne sort jamais', !str_contains($sortie, 'SECRET') && !str_contains($sortie, 'mail_password') && !str_contains($sortie, 'iban'));
verifie('les recettes lues sont gardées, et rien d’autre de la fiche', array_keys($GLOBALS['reglages']) === ['stkRec:3'] && count($GLOBALS['reglages']['stkRec:3']['r']) === 3 && !str_contains(json_encode($GLOBALS['reglages']), 'SECRET'));
verifie('rien n’est écrit dans TF Buddy : que des lectures', !array_filter($GLOBALS['lus'], static fn ($l) => !str_starts_with($l, 'GET ')) && !array_filter($GLOBALS['lus'], static fn ($l) => str_contains($l, 'flatten')));
$GLOBALS['lus'] = [];
$R2 = stkLire(3, '2026-12-06', '2026-12-04 10:35:00');
verifie('au deuxième calcul, les recettes ne sont pas relues', !array_filter($GLOBALS['lus'], static fn ($l) => str_contains($l, '/recipes/')) && $proche(array_column($R2['lignes'], null, 'id')[63]['theorique'], 20.0), json_encode($GLOBALS['lus']));

echo "Ce qui n'est pas lu est dit\n";
$GLOBALS['muets'] = ['2026-12-02'];
$R3 = stkLire(3, '2026-12-06', '2026-12-04 10:30:00');
verifie('un jour de tickets pas encore lu : le calcul n’est pas complet, et la note dit que le stock est trop haut', $R3['complet'] === false && count($R3['notes']) === 1 && str_contains($R3['notes'][0], 'mercredi 02/12') && str_contains($R3['notes'][0], 'trop haut'), json_encode($R3['notes'], JSON_UNESCAPED_UNICODE));
$GLOBALS['muets'] = [];
$GLOBALS['reglages'] = []; $sauve = $GLOBALS['rep'];
unset($GLOBALS['rep']['GET /shops/3/recipes/300/cost']);
$R4 = stkLire(3, '2026-12-06', '2026-12-04 10:30:00');
verifie('une recette que TF Buddy ne rend pas : dite, pas inventée', $R4['complet'] === false && str_contains(implode(' ', $R4['notes']), '1 recette') && $proche(array_column($R4['lignes'], null, 'id')[280]['vendu'], 0.0) && $proche(array_column($R4['lignes'], null, 'id')[63]['vendu'], 91.0), json_encode($R4['notes'], JSON_UNESCAPED_UNICODE));
$GLOBALS['rep'] = $sauve; $GLOBALS['reglages'] = [];
unset($GLOBALS['rep']['GET /shops/3/orders?status=NEW,IN_TRANSIT']);
$R5 = stkLire(3, '2026-12-06', '2026-12-04 10:30:00');
verifie('les commandes illisibles : le théorique reste, la note le dit', $R5['calcule'] === true && $R5['commandesLues'] === false && $R5['aReceptionner'] === [] && str_contains(implode(' ', $R5['notes']), 'commandes en cours'), json_encode($R5['notes'], JSON_UNESCAPED_UNICODE));
$GLOBALS['rep'] = $sauve;

echo "Sans inventaire, ou trop ancien\n";
$GLOBALS['rep']['GET /shops/3/materials/stocktakings'] = [200, []];
$R6 = stkLire(3, '2026-12-06', '2026-12-04 10:30:00');
verifie('aucun inventaire : pas de théorique, mais la commande à réceptionner est dite', $R6['ok'] === true && $R6['calcule'] === false && str_contains($R6['motif'], 'Aucun inventaire') && array_column($R6['aReceptionner'], 'id') === [11] && $R6['lignes'] === [], json_encode($R6, JSON_UNESCAPED_UNICODE));
$GLOBALS['rep']['GET /shops/3/materials/stocktakings'] = [200, [['id' => 2, 'created_at' => '2026-11-01 05:00:00']]];
$R7 = stkLire(3, '2026-12-06', '2026-12-04 10:30:00');
verifie('un inventaire de 33 jours : trop ancien, un nouveau comptage est demandé', $R7['calcule'] === false && $R7['inventaire']['jours'] === 33 && str_contains($R7['motif'], '33 jours'), json_encode($R7['motif'], JSON_UNESCAPED_UNICODE));
unset($GLOBALS['rep']['GET /shops/3/materials/stocktakings']);
$R8 = stkLire(3, '2026-12-06', '2026-12-04 10:30:00');
verifie('les inventaires illisibles : dit comme tel, pas « aucun inventaire »', $R8['calcule'] === false && str_contains($R8['motif'], 'ne rend pas les inventaires'));
$GLOBALS['rep'] = $sauve;
unset($GLOBALS['rep']['GET /shops/3/material-inventory']);
$R9 = stkLire(3, '2026-12-06', '2026-12-04 10:30:00');
verifie('le stock illisible : rien n’est calculé', ($R9['ok'] ?? null) === false);
$GLOBALS['rep'] = $sauve;

echo "La route\n";
$_GET = ['shop' => '3', 'jusque' => '2026-12-06', 'q' => 'baguette'];
$r = ep_achats_stock_theorique(3, '2026-12-04 10:30:00');
verifie('la recherche ne garde que les baguettes', array_column($r['lignes'], 'id') === [63] && $r['recherche'] === 'baguette' && $r['jusque'] === '2026-12-06' && $r['jusqueDit'] === 'dimanche 06/12');
$r = achRoute('GET', '/dashboard/achats/stock-theorique');
verifie('GET /dashboard/achats/stock-theorique répond', is_array($r) && ($r['ok'] ?? false) === true && array_key_exists('calcule', $r), json_encode(array_keys((array) $r)));
$_GET = [];
verifie('sans magasin : refusé', (achRoute('GET', '/dashboard/achats/stock-theorique')['error'] ?? '') === 'shop manquant');
http_response_code(200);

echo "L'outil de l'assistant\n";
$o = stkOutils()[0];
verifie('un outil, ses deux paramètres facultatifs', $o['name'] === 'stock_theorique' && array_keys($o['input_schema']['properties']) === ['recherche', 'jusque'] && $o['input_schema']['required'] === []);
$T = stkOutil(3, ['recherche' => 'baguettes', 'jusque' => '2026-12-06'], '2026-12-04 10:30:00');
$l = $T['lignes'][0] ?? [];
verifie('« me reste-t-il assez de baguettes jusqu’à dimanche ? » : la ligne, ses chiffres, le jour où ça manque', count($T['lignes']) === 1 && $l['matiere'] === 'Baguette crue' && $proche($l['stockTheorique'], 20.0) && $proche($l['ventesPrevues'], 44.0)
    && $proche($l['resteALaDate'], -24.0) && $l['manqueDes'] === 'samedi 05/12' && $l['etat'] === 'manquera avant la date' && $proche($l['resteSiElleEstBienArrivee'], 76.0), json_encode($l, JSON_UNESCAPED_UNICODE));
verifie('l’inventaire est daté en clair, la méthode est dite, la commande à réceptionner est rappelée', $T['dernierInventaire'] === 'mardi 01/12 à 06:02 (il y a 3 jours)' && str_contains($T['methode'], 'estimation')
    && $T['commandesAReceptionner'] === [['fournisseur' => 'Moulin', 'attendue' => 'jeudi 03/12', 'joursDeRetard' => 1]] && str_contains((string) $T['rappel'], 'réceptionner'), json_encode($T, JSON_UNESCAPED_UNICODE));
$T2 = stkOutil(3, [], '2026-12-04 10:30:00');
verifie('sans mot : seulement ce qui manquera ou pose question, jusqu’à dans trois jours', $T2['jusque'] === 'lundi 07/12' && array_column($T2['lignes'], 'matiere') === ['Baguette crue'] && $T2['matieresSuivies'] === 3 && $T2['quiManqueront'] === 1, json_encode($T2, JSON_UNESCAPED_UNICODE));
$invSauve = $GLOBALS['rep']['GET /shops/3/material-inventory'];
$GLOBALS['rep']['GET /shops/3/material-inventory'][1][1]['current_quantity'] = 0;   // la salade : rien de compté
$Tn = stkOutil(3, [], '2026-12-04 10:30:00');
verifie('les matières sans stock tenu sont comptées et nommées à part, pas mêlées à ce qui manque', array_column($Tn['lignes'], 'matiere') === ['Baguette crue'] && $Tn['matieresSuivies'] === 2
    && $Tn['matieresSansStockTenu']['nombre'] === 1 && $Tn['matieresSansStockTenu']['lesPlusDemandees'] === ['Salade iceberg'], json_encode($Tn, JSON_UNESCAPED_UNICODE));
$Tn2 = stkOutil(3, ['recherche' => 'salade'], '2026-12-04 10:30:00');
verifie('cherchée par son nom, elle est dite « sans stock tenu »', count($Tn2['lignes']) === 1 && str_starts_with($Tn2['lignes'][0]['etat'], 'aucun stock tenu') && $Tn2['lignes'][0]['stockTheorique'] === null, json_encode($Tn2['lignes'], JSON_UNESCAPED_UNICODE));
$GLOBALS['rep']['GET /shops/3/material-inventory'] = $invSauve;
$T3 = stkOutil(3, ['recherche' => 'chocolat'], '2026-12-04 10:30:00');
verifie('un mot que rien ne porte : dit, sans ligne', $T3['lignes'] === [] && str_contains($T3['recherche'], 'chocolat'));
verifie('ni prix ni fiche du magasin dans ce que le modèle reçoit', !preg_match('/prix|price|SECRET|iban/i', json_encode([$T, $T2, $T3], JSON_UNESCAPED_UNICODE)));
$GLOBALS['rep']['GET /shops/3/materials/stocktakings'] = [200, []];
$T4 = stkOutil(3, ['recherche' => 'baguette'], '2026-12-04 10:30:00');
verifie('sans inventaire : « pas calculé », pourquoi, et le rappel des réceptions quand même', $T4['stockTheorique'] === 'pas calculé' && str_contains($T4['pourquoi'], 'Aucun inventaire') && count($T4['commandesAReceptionner']) === 1, json_encode($T4, JSON_UNESCAPED_UNICODE));
$GLOBALS['rep'] = $sauve;
unset($GLOBALS['rep']['GET /shops/3/material-inventory']);
verifie('TF Buddy muet : une erreur dite, rien d’inventé', isset(stkOutil(3, [], '2026-12-04 10:30:00')['erreur']));
$GLOBALS['rep'] = $sauve;

echo "L'à-faire de l'acheteur\n";
$GLOBALS['lus'] = [];
$f = stkAFaire(3, '2026-12-04 10:30:00');
verifie('la commande arrivée : à réceptionner, vers les commandes fournisseurs', $f === [['faire' => 'Réceptionner la commande arrivée', 'raison' => 'Moulin, attendue hier', 'vue' => 'cmdfour:cours', 'bouton' => 'Réceptionner les commandes']], json_encode($f, JSON_UNESCAPED_UNICODE));
verifie('une seule lecture, la liste des commandes', $GLOBALS['lus'] === ['GET /shops/3/orders?status=NEW,IN_TRANSIT'], json_encode($GLOBALS['lus']));
verifie('avant le jour de la livraison : rien', stkAFaire(3, '2026-12-02 10:30:00') === []);
verifie('le jour même : à réceptionner', (stkAFaire(3, '2026-12-03 07:00:00')[0]['raison'] ?? '') === 'Moulin, attendue aujourd’hui');
unset($GLOBALS['rep']['GET /shops/3/orders?status=NEW,IN_TRANSIT']);
verifie('TF Buddy muet : rien n’est proposé', stkAFaire(3, '2026-12-04 10:30:00') === []);

echo "L'objectif de la semaine\n";
$GLOBALS['rep'] = $sauve;
verifie('le chiffre d’un jour de tickets', stkCaJour([8 => ['1' => ['A', 2, 7.5, 0], '2' => ['B', 1, 2.5, 0]], 9 => ['1' => ['A', 1, 4, 0]]]) === 14.0 && stkCaJour(null) === 0.0);
$o = stkObjectif(1000.0, 400.0, 500.0);
verifie('le coefficient : ce qu’il reste à faire ÷ ce que l’habitude ferait', $o['facteur'] === 1.2 && $o['brut'] === 1.2 && $o['plafonne'] === false, json_encode($o));
verifie('jamais sous l’habitude, jamais au-dessus d’une fois et demie', stkObjectif(1000.0, 900.0, 500.0)['facteur'] === 1.0 && stkObjectif(2000.0, 0.0, 500.0)['facteur'] === 1.5 && stkObjectif(2000.0, 0.0, 500.0)['plafonne'] === true);
verifie('sans objectif ou sans prévision : l’habitude', stkObjectif(null, 0.0, 500.0)['facteur'] === 1.0 && stkObjectif(1000.0, 0.0, 0.0)['brut'] === null);
$semB = [['date' => '2026-11-30', 'ca' => null, 'objectif' => null], ['date' => '2026-12-01', 'ca' => 100.0, 'objectif' => 200.0], ['date' => '2026-12-02', 'ca' => 112.5, 'objectif' => 200.0],
    ['date' => '2026-12-03', 'ca' => 75.0, 'objectif' => 200.0], ['date' => '2026-12-04', 'ca' => null, 'objectif' => 200.0], ['date' => '2026-12-05', 'ca' => null, 'objectif' => 300.0], ['date' => '2026-12-06', 'ca' => null, 'objectif' => null]];
// Les tickets comptent ici 80 % du budget (une autre unité, hors TVA par exemple) : l'échelle 1,25 ramène la prévision à celle du budget.
$os = stkObjectifSemaine($semB, 15.0, ['2026-12-01' => 80.0, '2026-12-02' => 90.0, '2026-12-03' => 60.0, '2026-12-04' => 12.0], ['2026-12-04' => 40.0, '2026-12-05' => 100.0, '2026-12-06' => 0.0], '2026-12-04');
verifie('l’objectif de la semaine : la somme des jours ; le fait : les jours passés et aujourd’hui jusqu’ici', $os['objectif'] === 1100.0 && $os['fait'] === 302.5, json_encode($os));
verifie('les tickets ramenés à l’unité du budget, aujourd’hui pour ce qu’il en reste', $os['echelle'] === 1.25 && $os['prevu'] === 160.0, json_encode($os));
verifie('un rapport invraisemblable entre tickets et budget n’est pas appliqué', stkObjectifSemaine($semB, 15.0, ['2026-12-01' => 20.0, '2026-12-02' => 20.0, '2026-12-03' => 20.0], ['2026-12-05' => 100.0], '2026-12-04')['echelle'] === 1.0);
verifie('sans objectif cette semaine : rien', stkObjectifSemaine([['date' => '2026-12-04', 'ca' => null, 'objectif' => null]], null, [], [], '2026-12-04') === null);
verifie('une quantité dite : kg, g, litres, pièces', stkDit(8500.0, 'masse') === '8,5 kg' && stkDit(450.0, 'masse') === '450 g' && stkDit(3000.0, 'volume') === '3 litres' && stkDit(12.0, 'piece') === '12 pièces' && stkDit(1.0, 'piece') === '1 pièce', stkDit(8500.0, 'masse') . '|' . stkDit(450.0, 'masse') . '|' . stkDit(3000.0, 'volume') . '|' . stkDit(12.0, 'piece'));

echo "À commander\n";
$Dc = ['stock' => [['id_material' => 1, 'material_name' => 'Farine', 'current_quantity' => 10, 'unit_name' => 'kg', 'exist_in_inventory' => 1], ['id_material' => 2, 'material_name' => 'Levure', 'current_quantity' => 0, 'unit_name' => 'g', 'exist_in_inventory' => 1]],
    'depuis' => '2026-12-04 06:00:00', 'ventes' => [], 'jetes' => [], 'histo' => ['2026-11-28' => [7 => 40.0]], 'recettes' => [7 => [1 => [250.0, 'masse'], 2 => [5.0, 'masse']]], 'noms' => [7 => 'Pain'], 'commandes' => []];
$Lc = array_column(stkCalcul($Dc, '2026-12-04 10:00:00', '2026-12-05')['lignes'], null, 'id');
verifie('ce qui manque pour tenir : le besoin moins le stock théorique', $proche($Lc[1]['besoin'], 10.0) && $proche($Lc[1]['aCommander'], 0.0), json_encode($Lc[1]));
$Lc = array_column(stkCalcul($Dc + ['facteurs' => ['2026-12-05' => 1.5]], '2026-12-04 10:00:00', '2026-12-05')['lignes'], null, 'id');
verifie('la prévision relevée à l’objectif : 40 pains × 1,5 = 15 kg de farine, 5 kg à commander', $proche($Lc[1]['besoin'], 15.0) && $proche($Lc[1]['aCommander'], 5.0), json_encode($Lc[1]));
verifie('une matière sans stock tenu : tout le besoin, et pas de stock théorique', $Lc[2]['etat'] === 'nonCompte' && $proche($Lc[2]['aCommander'], 300.0) && $Lc[2]['theorique'] === null, json_encode($Lc[2]));
// La lecture entière : les tickets portent leur chiffre, les samedis vendent aussi des sandwichs, la salade est presque finie.
$ticketsSauve = $GLOBALS['tickets'];
foreach ($GLOBALS['tickets'] as $j => $heures) { foreach ($heures as $h => $prods) { foreach ($prods as $k => $x) { $GLOBALS['tickets'][$j][$h][$k][2] = $x[1] * 2.0; } } }
foreach (['2026-11-28', '2026-11-21', '2026-11-07'] as $j) { $GLOBALS['tickets'][$j][9]['500'] = ['Sandwich club', 8, 40.0, 0]; }
$GLOBALS['rep']['GET /shops/3/material-inventory'][1][1]['current_quantity'] = 500;
$caSem = ['2026-12-01' => 80.0, '2026-12-02' => 78.0, '2026-12-03' => 56.0];      // ce que les tickets de la semaine font ici
$budget = ['objectifJour' => 60.0, 'caJourJusquIci' => 12.0, 'semaineJourParJour' => [['date' => '2026-11-30', 'ca' => null, 'objectif' => null], ['date' => '2026-12-01', 'ca' => 80.0, 'objectif' => 80.0],
    ['date' => '2026-12-02', 'ca' => 78.0, 'objectif' => 80.0], ['date' => '2026-12-03', 'ca' => 56.0, 'objectif' => 80.0], ['date' => '2026-12-04', 'ca' => null, 'objectif' => 46.0], ['date' => '2026-12-05', 'ca' => null, 'objectif' => 100.0],
    ['date' => '2026-12-06', 'ca' => null, 'objectif' => null]]];
// Objectif 386 ; fait 80 + 78 + 56 + 12 = 226 ; l'habitude ferait (40 − 12) + 100 = 128 d'ici dimanche : 160 ÷ 128 = 1,25.
$Rb = stkLire(3, '2026-12-06', '2026-12-04 10:30:00', ['budget' => $budget]);
verifie('l’objectif de la semaine est lu face aux ventes habituelles', ($Rb['objectif']['facteur'] ?? null) === 1.25 && $Rb['objectif']['objectif'] === 386.0 && $Rb['objectif']['fait'] === 226.0 && $Rb['objectif']['prevu'] === 128.0, json_encode($Rb['objectif'] ?? null));
$Lb = array_column($Rb['lignes'], null, 'id');
verifie('la salade : 10 sandwichs prévus samedi × 33,33 g, moins les 100 g qui restent', $proche($Lb[280]['besoin'], 333.3) && $proche($Lb[280]['aCommander'], 233.26), json_encode($Lb[280]));
verifie('sans budget, le même calcul reste celui de l’habitude', stkLire(3, '2026-12-06', '2026-12-04 10:30:00')['objectif'] === null && $proche(array_column(stkLire(3, '2026-12-06', '2026-12-04 10:30:00')['lignes'], null, 'id')[280]['besoin'], 266.64));
$A = stkOutilCommander(3, [], '2026-12-04 10:30:00', $budget, [280 => ['nom' => 'Primeur Dupont'], 63 => ['nom' => 'Moulin']]);
verifie('l’outil dit l’objectif, le fait, le reste et le coefficient', $A['objectifDeLaSemaine']['objectif'] === 386 && $A['objectifDeLaSemaine']['dejaFait'] === 226 && $A['objectifDeLaSemaine']['resteAFaire'] === 160
    && $A['objectifDeLaSemaine']['coefficientApplique'] === 1.25 && str_contains($A['objectifDeLaSemaine']['aDire'], '25 % de plus'), json_encode($A['objectifDeLaSemaine'], JSON_UNESCAPED_UNICODE));
verifie('les volumes par fournisseur, dits dans leur unité', array_keys($A['aCommanderParFournisseur']) === ['Primeur Dupont'] && $A['aCommanderParFournisseur']['Primeur Dupont'][0]['matiere'] === 'Salade iceberg'
    && $A['aCommanderParFournisseur']['Primeur Dupont'][0]['aCommander'] === '233 g' && $A['aCommanderParFournisseur']['Primeur Dupont'][0]['stockTheorique'] === '100 g', json_encode($A['aCommanderParFournisseur'], JSON_UNESCAPED_UNICODE));
verifie('la baguette, couverte par la commande arrivée, n’est pas à commander ; la réception est rappelée', !str_contains(json_encode($A['aCommanderParFournisseur'], JSON_UNESCAPED_UNICODE), 'Baguette') && count($A['commandesAReceptionnerDAbord']) === 1 && str_contains($A['rappel'], 'réceptionner'));
verifie('jusqu’à dimanche par défaut ; l’arrondi au colis renvoyé à l’écran des commandes', $A['jusque'] === 'dimanche 06/12' && str_contains($A['aDire'], 'cmdfour'), $A['jusque']);
verifie('filtré par fournisseur : un autre n’a rien', stkOutilCommander(3, ['fournisseur' => 'moulin'], '2026-12-04 10:30:00', $budget, [280 => ['nom' => 'Primeur Dupont']])['aCommanderParFournisseur'] === []);
$A2 = stkOutilCommander(3, [], '2026-12-04 10:30:00', ['etat' => 'aucun budget saisi pour ce magasin ce mois-ci'], []);
verifie('sans budget : dit, et les volumes de l’habitude', is_string($A2['objectifDeLaSemaine']) && str_contains($A2['objectifDeLaSemaine'], 'aucun budget saisi') && $A2['aCommanderParFournisseur']['fournisseur non relié dans TF Buddy'][0]['aCommander'] === '167 g', json_encode($A2, JSON_UNESCAPED_UNICODE));
$A3 = stkOutilCommander(3, [], '2026-12-05 09:00:00', ['etat' => 'x'], []);
verifie('le samedi : jusqu’au dimanche suivant', $A3['jusque'] === 'dimanche 13/12', $A3['jusque']);
verifie('ni prix ni fiche du magasin dans ce que le modèle reçoit', !preg_match('/price|SECRET|iban/i', json_encode([$A, $A2], JSON_UNESCAPED_UNICODE)));
verifie('l’outil passe par l’aiguillage des outils du stock ; un autre nom : null', stkOutilDe('autre_outil', [], 3) === null && array_column(stkOutils(), 'name') === ['stock_theorique', 'a_commander', 'ecarts_inventaire']);
$Bs = stkBesoinSemaine(3, '2026-12-04 10:30:00');
verifie('le besoin de sept jours pleins, sans inventaire : chaque jour par ses mêmes jours passés (155 baguettes, 666,6 g de salade, 200 g de beurre)', $proche($Bs[63]['q'], 155.0) && $Bs[63]['fam'] === 'piece' && $proche($Bs[280]['q'], 666.6) && $Bs[280]['fam'] === 'masse' && $proche($Bs[5]['q'], 200.0), json_encode($Bs));
$GLOBALS['tickets'] = $ticketsSauve; $GLOBALS['rep'] = $sauve;

echo "Les écarts d'inventaire\n";
$liste = [['id' => 'r9', 'at' => '2026-12-01 06:02:15', 'n' => 40, 'source' => 'releve'], ['id' => 'r8', 'at' => '2026-11-28 06:00:00', 'n' => 4, 'source' => 'releve'], ['id' => 'c7', 'at' => '2026-11-25 06:00:00', 'n' => 42, 'source' => 'copie'],
    ['id' => 'r6', 'at' => '2026-11-24 06:10:00', 'n' => 38, 'source' => 'releve']];
$appele = [];
$calc = static function (int $sid, string $de, string $a) use (&$appele): array {
    $appele[] = [$sid, $de, $a];
    return ['de' => ['id' => $de, 'at' => '2026-11-24 06:10:00'], 'a' => ['id' => $a, 'at' => '2026-12-01 06:02:15'], 'jours' => 7.0, 'ventesCompletes' => false, 'notes' => [],
        'totaux' => ['sorties' => 900.0, 'explique' => 780.0, 'ecart' => 120.0, 'manquant' => 150.0, 'excedent' => 30.0, 'justesse' => 86.7],
        'matieres' => [
            ['id' => 5, 'nom' => 'Beurre', 'unite' => 'g', 'attendu' => 12000.0, 'explique' => 6000.0, 'fin' => 4500.0, 'ecart' => 1500.0, 'statut' => 'fiable', 'valeur' => ['ecart' => 12.0]],
            ['id' => 63, 'nom' => 'Baguette crue', 'unite' => 'pce', 'attendu' => 300.0, 'explique' => 280.0, 'fin' => 32.0, 'ecart' => -12.0, 'statut' => 'fiable', 'valeur' => ['ecart' => -6.0]],
            ['id' => 9, 'nom' => 'Sel', 'unite' => 'g', 'attendu' => 100.0, 'explique' => 0.0, 'fin' => 100.0, 'ecart' => 0.0, 'statut' => 'calme', 'valeur' => ['ecart' => 0.0]]]];
};
$E = stkOutilEcarts(3, [], $liste, $calc);
verifie('les deux derniers inventaires complets de la même source (le comptage partiel et l’autre source sont sautés)', $appele === [[3, 'r6', 'r9']], json_encode($appele));
verifie('la période et les totaux en euros', $E['periode'] === ['du' => 'mardi 24/11', 'au' => 'mardi 01/12', 'jours' => 7.0] && $E['enEurosAuPrixDAchat']['ecart'] === 120.0 && $E['matiereExpliqueePct'] === 86.7, json_encode($E, JSON_UNESCAPED_UNICODE));
verifie('le beurre : 6 kg théoriques, 4,5 comptés, il manque 1,5 kg', $E['matieres'][0] === ['matiere' => 'Beurre', 'theoriqueAuComptage' => '6 kg', 'compte' => '4,5 kg', 'manque' => '1,5 kg', 'valeurEuros' => 12.0, 'lecture' => 'écart mesuré'], json_encode($E['matieres'][0], JSON_UNESCAPED_UNICODE));
verifie('la baguette : 12 en trop ; ce qui ne bouge pas n’est pas listé', ($E['matieres'][1]['enTrop'] ?? '') === '12 pièces' && count($E['matieres']) === 2, json_encode($E['matieres'], JSON_UNESCAPED_UNICODE));
verifie('des tickets pas tous lus : l’écart est dit provisoire', str_contains(implode(' ', $E['limites'] ?? []), 'provisoire'));
verifie('cherchée par son nom', array_column(stkOutilEcarts(3, ['recherche' => 'baguette'], $liste, $calc)['matieres'], 'matiere') === ['Baguette crue']);
$E1 = stkOutilEcarts(3, [], [$liste[0]], $calc);
verifie('un seul inventaire : pas d’écart, et pourquoi', $E1['ecarts'] === 'pas calculés' && str_contains($E1['pourquoi'], 'Un seul inventaire'), json_encode($E1, JSON_UNESCAPED_UNICODE));
verifie('aucun inventaire : dit', str_contains(stkOutilEcarts(3, [], [], $calc)['pourquoi'], 'Aucun inventaire'));
verifie('le calcul muet : dit, rien d’inventé', stkOutilEcarts(3, [], $liste, static fn () => null)['ecarts'] === 'pas calculés');

ob_end_flush();
echo "\n$ok ok, $ko KO\n";
exit($ko > 0 ? 1 : 0);
