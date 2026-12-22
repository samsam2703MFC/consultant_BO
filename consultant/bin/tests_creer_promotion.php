#!/usr/bin/env php
<?php
declare(strict_types=1);
/**
 * Tests de la création de promotions (consultant/bin/creer_promotion.php, 22/12/2026) : le plan livré (plateaux de
 * fromage, pain offert), le corps envoyé, la relecture. Rien n'est lu ni écrit dans TF Buddy.
 *
 *   php consultant/bin/tests_creer_promotion.php
 */
const CPM_TEST = true;
require __DIR__ . '/creer_promotion.php';

$echecs = 0;
$v = static function (bool $ok, string $m) use (&$echecs): void {
    if (!$ok) { $echecs++; fwrite(STDERR, 'ÉCHEC : ' . $m . "\n"); }
};

$plan = json_decode((string) file_get_contents(dirname(__DIR__) . '/docs/promotions/plateau-fromage-pain.json'), true);
$v(cpmPlanErreur($plan) === null, 'le plan livré est complet : ' . (cpmPlanErreur($plan) ?? ''));
[$a, $b] = $plan['promotions'];
$v($a['trigger']['quantity'] === 2 && $a['is_repeatable'] && $a['max_applications_per_transaction'] === 10, 'A : par paire de plateaux, répétable, 10 fois (20 personnes)');
$v($b['trigger']['quantity'] === 1 && !$b['is_repeatable'] && $b['max_applications_per_transaction'] === 1, 'B : le plateau resté seul, une fois');
$v($a['priority'] > $b['priority'], 'A passe avant B');
foreach ([$a, $b] as $p) {
    $v(cpmIds($p['trigger']['product_ids']) === [2200001, 2200004], $p['name'] . ' : les deux plateaux de fromage');
    $v(!in_array(1210001, cpmIds($p['reward']['product_ids']), true), $p['name'] . ' : jamais le pain noix & sésame');
    $v(in_array(1300003, $p['reward']['product_ids'], true), $p['name'] . ' : la baguette tradition');
    $v($p['reward']['type'] === 'FREE' && $p['reward']['quantity'] === 1, $p['name'] . ' : 1 pain offert');
}

// Le nombre de pains attendu (si TF Buddy applique A puis B sur ce qui reste) : l'arrondi vers le haut de n ÷ 2.
foreach ([1 => 1, 2 => 1, 3 => 2, 4 => 2, 5 => 3, 19 => 10, 20 => 10] as $n => $pains) {
    $parA = min(intdiv($n, $a['trigger']['quantity']), $a['max_applications_per_transaction']);
    $reste = $n - $parA * $a['trigger']['quantity'];
    $parB = min(intdiv($reste, $b['trigger']['quantity']), $b['max_applications_per_transaction']);
    $v($parA + $parB === $pains, $n . ' plateau(x) : ' . $pains . ' pain(s), calcul ' . ($parA + $parB));
}

// Le plan refusé.
$v(cpmPlanErreur(null) !== null, 'pas de plan');
$mal = static function (array $chg) use ($plan): ?string { $p = $plan; $p['promotions'][0] = array_replace_recursive($p['promotions'][0], $chg); return cpmPlanErreur($p); };
$v($mal(['reward' => ['product_ids' => [1300003, 1210001]]]) !== null, 'le pain exclu offert');
$v($mal(['reward' => ['product_ids' => [1300003, 9999999]]]) !== null, 'un produit sans nom dans le plan');
$v($mal(['reward' => ['selection_strategy' => 'MOST_EXPENSIVE']]) !== null, 'une autre stratégie que CHEAPEST');
$v($mal(['reward' => ['type' => 'PERCENTAGE_DISCOUNT']]) !== null, 'pas gratuit');
$v($mal(['trigger' => ['quantity' => 0]]) !== null, 'quantité nulle');
$v($mal(['status' => 'PUBLIE']) !== null, 'statut inconnu');
$v($mal(['shop_scope_type' => 'SELECTED_SHOPS']) !== null, 'magasins choisis sans magasin');
$v($mal(['trigger' => ['product_ids' => [2200001, 1300003]]]) !== null, 'un produit acheté et offert');
$p2 = $plan; $p2['promotions'][1]['name'] = 'plateau FROMAGE : 1 pain offert pour 2 personnes';
$v(cpmPlanErreur($p2) !== null, 'deux fois le même nom');
$p3 = $plan; $p3['promotions'][0]['max_portion_price'] = 1;
$v(cpmPlanErreur($p3) !== null, 'un champ non permis');

// Le corps.
$c = cpmCorps($a, null);
$v($c['shop_scope_type'] === 'ALL_SHOPS' && $c['shop_ids'] === [], 'tous les magasins');
$c1 = cpmCorps($a, 2);
$v($c1['shop_scope_type'] === 'SELECTED_SHOPS' && $c1['shop_ids'] === [2], '--magasin=2 : Corbais seul');
$v(array_diff(array_keys($c), CPM_CHAMPS) === [] && $c['reward']['value'] === null, 'rien d\'autre que les champs permis');

// La relecture.
$lu = $c1;
$lu['id'] = 41; $lu['is_repeatable'] = 1; $lu['is_exclusive'] = 0; $lu['priority'] = '20'; $lu['shop_ids'] = [['id' => 2]];
$lu['trigger']['product_ids'] = [['id_product' => 2200004], ['id_product' => 2200001]];
$lu['reward']['product_ids'] = array_map(static fn ($i) => ['product_id' => $i], $c1['reward']['product_ids']);
$v(cpmEcarts($c1, $lu) === [], 'relue pareille (numéros en objets, booléens en 0/1) : ' . implode(', ', cpmEcarts($c1, $lu)));
$v(cpmEcarts($c1, ['status' => 'DRAFT'] + $lu) === ['status'], 'un statut relu différent');
$lu2 = $lu; $lu2['reward']['product_ids'][] = ['product_id' => 1210001];
$v(cpmEcarts($c1, $lu2) === ['reward.product_ids'], 'un pain de trop relu');
$v(cpmEcarts($c1, null) === ['fiche illisible'], 'une fiche illisible');
$v(cpmIdCree(['inserted_id' => 12]) === 12 && cpmIdCree(['data' => ['id' => 13]]) === 13 && cpmIdCree(['ok' => 1]) === 0, 'le numéro rendu par POST');
$v(count(cpmListe(['data' => [['id' => 1], ['x' => 2]]])) === 1 && cpmListe('x') === [], 'les listes');

if ($echecs > 0) { fwrite(STDERR, $echecs . " échec(s)\n"); exit(1); }
echo "tests_creer_promotion : tout passe\n";
