#!/usr/bin/env php
<?php
declare(strict_types=1);
ob_start(); // http_response_code() des écritures, sans en-têtes déjà partis

/**
 * Tests des Produits (panel/src/produits_tfb.php, 03/12/2026) — sans base, sans réseau.
 *
 *   php panel/bin/tests_produits.php
 *
 * Le coût (complet, partiel, manquant, arrondi à zéro), le coefficient face à la catégorie, un produit des tarifs et ses
 * portions, le résumé, le nouveau prix (format, arrondi aux 5 centimes, maximum du réseau, un prix déjà au-dessus : le
 * seul écrivain du prix, panel/src/prix_produit.php, 03/12/2026), les contrôles de la caisse, les périodes (une fois,
 * chaque année, par-dessus le Nouvel An, toute l'année), le stock, les mouvements, les pertes (la fiche du magasin ne
 * sort jamais), la période de dates ; puis les écritures (prix, portion, comptage), avec un TF Buddy en doublure (le
 * compte du magasin : ce qui est envoyé, et à quel chemin) et sans ce compte (refus, rien n'est envoyé).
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
function ecrit(string $action, array $corps): array
{
    $GLOBALS['corpsTest'] = $corps + ['shop' => 3]; $GLOBALS['envois'] = [];
    http_response_code(200);
    $r = pdtRoute('POST', '/dashboard/produits/' . $action);
    return [$r, http_response_code(), $GLOBALS['envois']];
}
function lit(string $quoi, array $get): array
{
    $_GET = $get + ['shop' => '3']; http_response_code(200);
    return pdtRoute('GET', '/dashboard/produits/' . $quoi);
}

echo "Coût et coefficient\n";
verifie('coût complet', pdtCout(['cost_status' => 'COMPLETE_LOCAL', 'manufacturing_cost' => ['gross' => '0.794']]) === [0.79, 'complet']);
verifie('coût partiel', pdtCout(['cost_status' => 'PARTIAL', 'manufacturing_cost' => ['gross' => 1.2]])[1] === 'partiel');
verifie('coût absent : le repli', pdtCout(null, '0.5') === [0.5, 'complet']);
verifie('coût arrondi à zéro : manquant', pdtCout(['cost_status' => 'COMPLETE', 'manufacturing_cost' => ['gross' => 0.002]]) === [null, 'manquant']);
verifie('coût inconnu : manquant', pdtCout(['cost_status' => 'MISSING', 'manufacturing_cost' => ['gross' => 1]])[1] === 'manquant');
verifie('coefficient au-dessus : ok', pdtCoefEtat(2.2, 1.0, 'complet', 2.15) === [2.2, 'ok']);
verifie('coefficient à 70 % au moins : att', pdtCoefEtat(1.6, 1.0, 'complet', 2.15) === [1.6, 'att']);
verifie('coefficient en dessous : ko', pdtCoefEtat(1.2, 1.0, 'complet', 2.15) === [1.2, 'ko']);
verifie('coefficient sans coût sûr : rien', pdtCoefEtat(2.0, 1.0, 'partiel', 2.15) === [null, null] && pdtCoefEtat(2.0, 0.0, 'complet', 2.15) === [null, null]);
verifie('coefficient sans prix : rien', pdtCoefEtat(0.0, 1.0, 'complet', 2.15) === [null, null]);

echo "Un produit des tarifs\n";
$p = pdtProduit(['id' => 11, 'name' => 'Croissant', 'id_category' => 4, 'category_name' => 'Viennoiserie', 'tax_val_perc' => '6.00', 'portion_price_gross' => '1.70',
    'max_portion_price' => '2.20', 'manufacturing' => ['cost_status' => 'COMPLETE_LOCAL', 'manufacturing_cost' => ['gross' => 0.5]], 'economics' => ['margin_percent' => 66.4],
    'availability_periods' => [['name' => 'Gamme Standard', 'is_active' => 1], ['name' => 'Vieille', 'is_active' => 0]],
    'portions' => [['id' => 7, 'label' => 'demi', 'shop_price_gross' => '0.9', 'has_shop_price' => 1, 'is_ready_for_sale' => 1, 'manufacturing' => ['cost_status' => 'COMPLETE', 'manufacturing_cost' => ['gross' => 0.3]]],
        ['id' => 8, 'label' => 'éteinte', 'is_active' => 0]]], [4 => 3.0], [11 => true]);
verifie('nom, catégorie, TVA', $p['nom'] === 'Croissant' && $p['categorie'] === 'Viennoiserie' && $p['tva'] === 6);
verifie('prix, maximum, coût', $p['prix'] === 1.7 && $p['max'] === 2.2 && $p['cout'] === 0.5 && $p['coutEtat'] === 'complet');
verifie('coefficient de la catégorie (3) : 3,4 ok', $p['coefCible'] === 3.0 && $p['coef'] === 3.4 && $p['coefEtat'] === 'ok');
verifie('prix conseillé : coût × coefficient', $p['conseille'] === 1.5);
verifie('marge, caisse', $p['marge'] === 66.4 && $p['caisse'] === true);
verifie('périodes actives seulement', $p['periodes'] === ['Gamme Standard']);
verifie('portions actives seulement, avec leur coefficient', count($p['portions']) === 1 && $p['portions'][0]['coef'] === 3.0 && $p['portions'][0]['pret']);
$p2 = pdtProduit(['id' => 12, 'name' => 'Coca', 'portion_price' => '0.00', 'max_portion_price' => 0, 'manufacturing' => ['cost_status' => 'COMPLETE', 'manufacturing_cost' => ['gross' => 0.75]], 'economics' => ['margin_percent' => -100]], [], []);
verifie('sans prix : pas de marge ni de coefficient, le coefficient du réseau', $p2['prix'] === 0.0 && $p2['marge'] === null && $p2['coef'] === null && $p2['coefCible'] === 2.15 && $p2['max'] === null);
verifie('caisse inconnue : null', $p2['caisse'] === null);
$p3 = pdtProduit(['id' => 13, 'name' => 'Soupe', 'portion_price_gross' => '2', 'manufacturing' => ['cost_status' => 'COMPLETE', 'manufacturing_cost' => ['gross' => 2.5]], 'economics' => ['margin_percent' => -25]], [], [13 => false]);
$R = pdtResumeTarifs([$p, $p2, $p3]);
verifie('résumé : sans prix, sous le coefficient, marge négative, pas en caisse', $R === ['n' => 3, 'sansPrix' => 1, 'sousCoef' => 1, 'coutManquant' => 0, 'pasEnCaisse' => 1, 'margeNegative' => 1, 'horsMax' => 0, 'sousAttendue' => 0], json_encode($R));
verifie('un prix dans le maximum : rien à signaler', $p['horsMax'] === null && $p['portions'][0]['horsMax'] === null);
$sp = pdtProduit(['id' => 15, 'name' => 'Spaghetti Bolognaise', 'portion_price_gross' => '12.90', 'max_portion_price' => '9.90',
    'portions' => [['id' => 8, 'label' => 'enfant', 'shop_price_gross' => '7.5', 'max_shop_price_gross' => '6.9', 'has_shop_price' => 1, 'is_ready_for_sale' => 1]]], [], []);
verifie('un prix porté au-dessus du maximum : la phrase du serveur', $sp['horsMax'] === 'Le prix en caisse (12,90 €) est au-dessus du maximum du réseau (9,90 €).', (string) $sp['horsMax']);
verifie('une portion au-dessus de son maximum : signalée aussi', str_contains((string) $sp['portions'][0]['horsMax'], '6,90 €'));
verifie('résumé : au-dessus du maximum compté une fois par produit', pdtResumeTarifs([$p, $sp])['horsMax'] === 1);

echo "Nouveau prix\n";
verifie('virgule acceptée', pxpPrixTape('1,90') === [1.9, null]);
verifie('trois décimales refusées', pxpPrixTape('1.999')[0] === null);
verifie('texte refusé', pxpPrixTape('gratuit')[0] === null && pxpPrixTape('-1')[0] === null);
$cr = pxpCible(['id' => 11, 'name' => 'Croissant', 'tax_val_perc' => '6.00', 'portion_price_gross' => '1.70', 'max_portion_price' => '2.20']);
verifie('zéro : trop bas, rien ne s’écrit', pxpPlanTtc($cr, 0.0)['bloque'] === 'bas');
verifie('au-dessus du maximum : refusé, le maximum dit', pxpPlanTtc($cr, 2.5)['bloque'] === 'max' && str_contains((string) pxpPlanTtc($cr, 2.5)['erreur'], '2,20 € TTC au plus'));
verifie('au maximum : accepté', pxpPlanTtc($cr, 2.2)['erreur'] === null);
verifie('arrondi aux 5 centimes, dit avant d’écrire', pxpPlanTtc($cr, 1.93)['ecrit'] === 1.95 && pxpPlanTtc($cr, 1.93)['arrondi'] === true && str_contains(pxpPlanTtc($cr, 1.93)['texte'], '(1,93 € arrondi aux 5 centimes)'));

echo "En caisse\n";
$d = pdtDiag(['id' => 5, 'name' => 'Frais', 'available' => 0, 'reasons' => [['code' => 'PRICE_CONFIGURED'], 'INCONNU_X']]);
verifie('pas vendable, raisons dites', !$d['dispo'] && count($d['raisons']) === 2 && $d['raisons'][1] === 'inconnu x');
verifie('un code connu a son texte', $d['raisons'][0] === 'il a un prix');

echo "Périodes\n";
$a = pdtPeriode(['id' => 1, 'name' => 'Noël', 'start_date' => '2026-12-01', 'end_date' => '2026-12-31', 'is_recurring' => 0], '2026-12-03');
verifie('une fois : en cours', $a['enCours'] && !$a['recurrente'] && $a['du'] === '2026-12-01');
$b = pdtPeriode(['id' => 2, 'name' => 'Hiver', 'is_recurring' => 1, 'from_md' => 1018, 'to_md' => 115, 'start_date' => '2019-10-18'], '2026-01-10');
verifie('chaque année, par-dessus le Nouvel An : en cours le 10/01', $b['enCours'] && $b['du'] === '10-18' && $b['au'] === '01-15' && !$b['toujours']);
verifie('… pas le 01/06', !pdtPeriode(['is_recurring' => 1, 'from_md' => 1018, 'to_md' => 115], '2026-06-01')['enCours']);
verifie('toute l’année : 0101 → 1231', pdtPeriode(['is_recurring' => 1, 'from_md' => 101, 'to_md' => 1231], '2026-06-01')['toujours']);
verifie('toute l’année : du 01/04 au 31/03', pdtPeriode(['is_recurring' => 1, 'from_md' => 401, 'to_md' => 400], '2026-06-01')['toujours']);
verifie('un seul jour n’est pas toute l’année', !pdtPeriode(['is_recurring' => 1, 'from_md' => 101, 'to_md' => 101], '2026-06-01')['toujours']);
verifie('inactive : jamais en cours', !pdtPeriode(['is_recurring' => 1, 'from_md' => 101, 'to_md' => 1231, 'is_active' => 0], '2026-06-01')['enCours']);

echo "Stock, mouvements, pertes\n";
$s = pdtStock(['id_product' => 11, 'name' => 'Croissant', 'in_stock' => '12', 'reserved_quantity' => '2', 'inventory_initialized_at' => '2026-11-22 06:00:00', 'last_movement_id' => 501]);
verifie('stock, réservé, disponible', $s['stock'] === 12.0 && $s['reserve'] === 2.0 && $s['dispo'] === 10.0 && $s['piece'] && $s['mouvement'] === '501');
$s2 = pdtStock(['id_product' => 12, 'in_stock' => null, 'is_divisible' => 1]);
verifie('jamais compté, au poids', $s2['stock'] === null && $s2['dispo'] === null && $s2['initialise'] === null && !$s2['piece'] && $s2['mouvement'] === '0');
$m = pdtMouvement(['id' => 9, 'product_name' => 'Brioche', 'source' => 'WASTE', 'stock_quantity_delta' => -3, 'reason' => 'expiration', 'employee_name' => 'Julie']);
verifie('mouvement : perte, date dépassée', $m['type'] === 'perte' && $m['q'] === -3.0 && $m['raison'] === 'date dépassée' && $m['qui'] === 'Julie');
$W = pdtPertes(['shop' => ['email_password' => 'SECRET', 'iban' => 'BE00'], 'period_summary' => ['net_turnover' => 1000, 'total_ca_waste_net' => 50, 'total_waste_qty' => 12, 'total_recipe_waste_gross' => 15],
    'grouped_products' => [['category_name' => 'Pains', 'products' => [['id_product' => 1, 'product_name' => 'Baguette', 'waste_qty' => 10, 'sold_qty' => 100, 'pct_waste_to_sold' => 10, 'ca_waste_net' => 40, 'recipe_waste_gross' => 12, 'top_reason' => 'expiration', 'top_reason_count' => 8]]],
        ['category_name' => 'Tartes', 'products' => [['id_product' => 2, 'product_name' => 'Tarte', 'waste_qty' => 2, 'ca_waste_net' => 10, 'top_reason' => 'damage', 'top_reason_count' => 2]]]]]);
verifie('pertes : résumé, part du CA', $W['resume']['valeur'] === 50.0 && $W['resume']['pctCa'] === 5.0 && $W['resume']['jetes'] === 12.0 && $W['resume']['produits'] === 2);
verifie('pertes : la raison la plus fréquente', $W['resume']['raison'] === 'date dépassée');
verifie('pertes : catégories par valeur', $W['categories'][0]['nom'] === 'Pains' && $W['categories'][1]['produits'][0]['raison'] === 'abîmé');
verifie('pertes : la fiche du magasin ne sort jamais', !str_contains(json_encode($W), 'SECRET') && !str_contains(json_encode($W), 'BE00'));
verifie('dates : dans l’ordre', pdtDuAu('2026-11-30', '2026-11-01', '2026-12-03') === ['2026-11-01', '2026-11-30']);
verifie('dates : pas après aujourd’hui', pdtDuAu('2026-12-01', '2027-01-01', '2026-12-03')[1] === '2026-12-03');
verifie('dates : 366 jours au plus', pdtDuAu('2020-01-01', '2026-12-03', '2026-12-03')[0] === '2025-12-02');
verifie('dates : par défaut le mois en cours', pdtDuAu(null, null, '2026-12-03') === ['2026-12-01', '2026-12-03']);

echo "Lectures\n";
$GLOBALS['rep']['GET /shops/3/products/waste?date_from=2026-11-01&date_to=2026-11-30'] = [200, ['data' => ['shop' => ['email_password' => 'SECRET'], 'grouped_products' => [], 'period_summary' => []]]];
$r = lit('pertes', ['du' => '2026-11-01', 'au' => '2026-11-30']);
verifie('pertes lues, sans la fiche du magasin', ($r['ok'] ?? false) && !str_contains(json_encode($r), 'SECRET'), json_encode($r));
$GLOBALS['rep']['GET /panel/shops/3/inventory'] = [200, ['data' => [['id_product' => 11, 'name' => 'Croissant', 'in_stock' => '12', 'reserved_quantity' => 0, 'inventory_initialized_at' => '2026-11-22', 'last_movement_id' => 501],
    ['id_product' => 12, 'name' => 'Pain au poids', 'in_stock' => '3', 'is_divisible' => 1, 'inventory_initialized_at' => '2026-11-22', 'last_movement_id' => 7],
    ['id_product' => 13, 'name' => 'Neuf', 'in_stock' => null]]]];
$r = lit('stock', []);
verifie('stock lu : un jamais compté', ($r['ok'] ?? false) && $r['resume']['jamais'] === 1 && $r['resume']['n'] === 3, json_encode($r['resume'] ?? $r));

echo "Écritures\n";
$GLOBALS['rep']['GET /shops/3/products/available?include=portions,economics'] = [200, ['data' => [
    ['id' => 11, 'name' => 'Croissant', 'portion_price_gross' => '1.70', 'max_portion_price' => '2.20', 'portions' => [['id' => 7, 'label' => 'demi', 'max_shop_price_gross' => 1.2]]],
    ['id' => 14, 'name' => 'Club', 'portion_price_gross' => '4.90']]]];
$GLOBALS['rep']['GET /shops/3/products/11?include=economics'] = [200, ['data' => ['economics' => ['margin_percent' => 61.0]]]];
[$r, $code, $env] = ecrit('prix', ['id' => 11, 'prix' => '1,90']);
verifie('prix : envoyé à TF Buddy', ($r['ok'] ?? false) && $env === [['PATCH /shops/3/products/11/price', ['id_product' => 11, 'portion_price' => '1.90']]], json_encode([$r, $env]));
verifie('prix : avant, après, marge', $r['avant'] === 1.7 && $r['prix'] === 1.9 && $r['marge'] === 61.0);
verifie('prix : le message du seul écrivain', str_starts_with($r['message'], 'Prix de Croissant enregistré dans TF Buddy : 1,90 € TTC au lieu de 1,70 €, marge 61,0 %.'), (string) $r['message']);
[$r, $code, $env] = ecrit('prix', ['id' => 11, 'prix' => '1,93', 'apercu' => 1]);
verifie('aperçu : l’arrondi dit, rien n’est envoyé', $code === 200 && $r['apercu'] === true && $r['ecrit'] === 1.95 && $env === [] && $r['magasin'] === true, json_encode($r));
[$r, $code, $env] = ecrit('prix', ['id' => 11, 'prix' => '1,93']);
verifie('prix tapé 1,93 : 1,95 écrit', $env === [['PATCH /shops/3/products/11/price', ['id_product' => 11, 'portion_price' => '1.95']]], json_encode($env));
[$r, $code, $env] = ecrit('prix', ['id' => 11, 'prix' => '2.50']);
verifie('prix au-dessus du maximum : 422, rien n’est envoyé', $code === 422 && $env === [] && str_contains($r['error'], '2,20'));
[$r, $code, $env] = ecrit('prix', ['id' => 99, 'prix' => '1']);
verifie('produit hors du magasin : refusé, rien n’est envoyé', $code >= 400 && $env === []);
$GLOBALS['rep']['PATCH /shops/3/products/14/price'] = [422, ['description' => 'PRODUCT_PRICE_CONFLICTS_WITH_PROMOTION']];
[$r, $code, $env] = ecrit('prix', ['id' => 14, 'prix' => '5']);
verifie('promotion en cours : 409, à relire', $code === 409 && !empty($r['relire']) && str_contains($r['error'], 'promotion'), json_encode([$code, $r]));
[$r, $code, $env] = ecrit('portion', ['id' => 7, 'produit' => 11, 'prix' => '1.10']);
verifie('portion : envoyée', ($r['ok'] ?? false) && $env === [['PATCH /shops/3/product-portions/7/price', ['price' => '1.10']]], json_encode([$r, $env]));
[$r, $code, $env] = ecrit('portion', ['id' => 7, 'produit' => 11, 'prix' => '1.50']);
verifie('portion au-dessus de son maximum : refusée', $code === 422 && $env === []);
[$r, $code, $env] = ecrit('portion', ['id' => 7, 'produit' => 14, 'prix' => '1']);
verifie('portion d’un autre produit : refusée', $code >= 400 && $env === []);
$cle = str_repeat('a', 20);
[$r, $code, $env] = ecrit('stock', ['id' => 11, 'compte' => '18', 'confirme' => 1, 'cle' => $cle, 'attendu' => 12, 'attenduInit' => '2026-11-22', 'attenduMouvement' => '501']);
verifie('comptage : envoyé avec ce que l’écran a lu', ($r['ok'] ?? false) && $env === [['POST /panel/shops/3/inventory/11', ['in_stock' => '18', 'expected_in_stock' => '12', 'expected_initialized_at' => '2026-11-22', 'expected_movement_id' => '501', 'idempotency_key' => $cle]]], json_encode([$r, $env]));
[$r, $code, $env] = ecrit('stock', ['id' => 11, 'compte' => '18', 'cle' => $cle]);
verifie('comptage sans confirmation : refusé', $code === 400 && $env === []);
[$r, $code, $env] = ecrit('stock', ['id' => 11, 'compte' => '3', 'confirme' => 1, 'cle' => 'court']);
verifie('comptage sans clé : refusé', $code === 400 && $env === []);
[$r, $code, $env] = ecrit('stock', ['id' => 12, 'compte' => '3', 'confirme' => 1, 'cle' => $cle]);
verifie('produit au poids : ne se compte pas ici', $code === 400 && $env === [] && str_contains($r['error'], 'poids'));
$GLOBALS['rep']['POST /panel/shops/3/inventory/11'] = [409, ['description' => 'INVENTORY_CONFLICT']];
[$r, $code, $env] = ecrit('stock', ['id' => 11, 'compte' => '18', 'confirme' => 1, 'cle' => $cle, 'attendu' => 9]);
verifie('le stock a bougé : 409, à relire', $code === 409 && !empty($r['relire']) && count($env) === 1, json_encode([$code, $r]));
$GLOBALS['shopJeton'] = 4;
[$r, $code, $env] = ecrit('prix', ['id' => 11, 'prix' => '1.80']);
verifie('le compte d’un autre magasin : refusé, rien n’est envoyé', $code === 403 && $env === [] && !empty($r['refus']), json_encode([$code, $r]));
[$r, $code, $env] = ecrit('prix', ['id' => 11, 'prix' => '1.80', 'apercu' => 1]);
verifie('aperçu avec le compte d’un autre magasin : lu, « magasin » faux, le compte dit', $code === 200 && $r['magasin'] === false && str_contains((string) $r['compte'], 'autre magasin') && $env === []);
unset($GLOBALS['shopJeton']);
$GLOBALS['jeton'] = null;
[$r, $code, $env] = ecrit('prix', ['id' => 11, 'prix' => '1.80']);
verifie('sans le compte du magasin : refusé, rien n’est envoyé', $code === 403 && $env === [], json_encode([$code, $r]));
[$r, $code, $env] = ecrit('stock', ['id' => 11, 'compte' => '3', 'confirme' => 1, 'cle' => $cle]);
verifie('comptage sans le compte du magasin : refusé', $code === 403 && $env === []);
$GLOBALS['jeton'] = 'j';

echo "Reprise du 04/12/2026 (audit C)\n";
// E2 : le détail En caisse, forme réelle (SaleDiagnosticController::detail) — tout dans products[0].
$GLOBALS['rep']['GET /shops/3/products/11/sale-diagnostics'] = [200, ['success' => true, 'data' => ['shop' => ['id' => 3], 'date' => '2026-12-03', 'timezone' => 'Europe/Brussels',
    'generated_at' => '2026-12-03T09:00:00+01:00', 'products' => [['id' => 11, 'name' => 'Croissant', 'available' => false, 'reasons' => ['PRICE_CONFIGURED'],
        'checks' => [['code' => 'PRICE_CONFIGURED', 'passed' => false, 'owner' => 'shop'], ['code' => 'X_RESEAU', 'passed' => true, 'owner' => 'network']],
        'inventory' => ['initialized' => true, 'in_stock' => '7'], 'variants' => [['portion_type' => 'ONE_HALF', 'price' => '0.9', 'ready' => true]],
        'periods' => [['name' => 'Hiver', 'is_recurring' => 1, 'from_md' => 1018, 'to_md' => 115, 'matches_today' => true]]]]]]];
$r = lit('caisse-detail', ['id' => 11]);
verifie('E2 : le détail En caisse se lit dans products[0]', ($r['ok'] ?? false) && count($r['controles']) === 2 && !$r['controles'][0]['ok'] && $r['controles'][0]['qui'] === 'magasin'
    && $r['stock'] === ['compte' => true, 'q' => 7.0] && $r['portions'][0]['nom'] === '1/2' && $r['periodes'][0]['aujourdhui'] && $r['lu'] !== null && $r['raisons'] === ['il a un prix'], json_encode($r));
$GLOBALS['rep']['GET /shops/3/products/12/sale-diagnostics'] = [200, ['data' => ['products' => [['id' => 99, 'checks' => []]]]]];
$r = lit('caisse-detail', ['id' => 12]);
verifie('E2 : le détail d’un autre produit : rien', ($r['ok'] ?? null) !== true && !isset($r['controles']));

// E15 : le type d'un mouvement (movement_type, puis la raison), son signe (direction), un delta absent.
$m = pdtMouvement(['id' => 9, 'product_name' => 'Brioche', 'product_code' => 'B12', 'movement_type' => 'WASTE', 'source' => 'production_ledger', 'direction' => 'out',
    'stock_quantity_delta' => null, 'quantity' => '3', 'reason' => 'expiration', 'device_name' => 'Caisse 1', 'source_reference' => 'W-77', 'stock_state_recorded' => false, 'stock_before' => '9', 'stock_after' => '6']);
verifie('E15 : type par movement_type, pas la source', $m['type'] === 'perte' && $m['source'] === 'production_ledger' && $m['document'] === 'W-77' && $m['code'] === 'B12', json_encode($m));
verifie('E15 : une sortie sans delta reste négative, dite « historique »', $m['q'] === -3.0 && $m['sens'] === 'out' && $m['historique'] === true);
verifie('E15 : avant / après seulement si l’état a été relevé', $m['avant'] === null && $m['apres'] === null && $m['qui'] === 'Caisse 1');
$m = pdtMouvement(['id' => 10, 'reason' => 'production', 'stock_quantity_delta' => '12', 'stock_state_recorded' => true, 'stock_before' => '1', 'stock_after' => '13']);
verifie('E15 : sans type, la raison le donne ; une entrée', $m['q'] === 12.0 && $m['sens'] === 'in' && $m['historique'] === false && $m['avant'] === 1.0 && $m['apres'] === 13.0, json_encode($m));
$F = pdtFiltresMvt(['sens' => 'out', 'q' => ' croissant ', 'type' => 'waste', 'raison' => 'expiration', 'produit' => '11'], '2026-12-01', '2026-12-03');
verifie('filtres des mouvements : ceux du panel', $F === ['from' => '2026-12-01', 'to' => '2026-12-03', 'direction' => 'out', 'q' => 'croissant', 'type' => 'WASTE', 'reason' => 'expiration', 'product_id' => 11], json_encode($F));
verifie('filtres des mouvements : rien d’inconnu ne passe', pdtFiltresMvt(['sens' => 'x', 'type' => 'DROP', 'raison' => 'a;b', 'produit' => '-1'], '2026-12-01', '2026-12-03') === ['from' => '2026-12-01', 'to' => '2026-12-03', 'direction' => 'all']);
$GLOBALS['rep']['GET /panel/shops/3/inventory/movements?from=2026-12-01&to=2026-12-03&direction=all&reason=expiration&cursor=20'] = [200, ['data' => ['items' => [['id' => 1, 'reason' => 'expiration', 'direction' => 'out', 'quantity' => 2]],
    'summary' => ['incomplete_count' => 1], 'reasons' => ['expiration', 'damage'], 'next_cursor' => '40']]];
$r = lit('mouvements', ['du' => '2026-12-01', 'au' => '2026-12-03', 'raison' => 'expiration', 'curseur' => '20']);
verifie('mouvements : la page suivante, les raisons, les incomplets', ($r['ok'] ?? false) && $r['suite'] === '40' && $r['resume']['incomplets'] === 1 && array_keys($r['raisons']) === ['expiration', 'damage'] && $r['mouvements'][0]['q'] === -2.0, json_encode($r));

echo "Comptage à quatre décimales\n";
$GLOBALS['rep']['POST /panel/shops/3/inventory/11'] = [200, ['success' => true]];
[$r, $code, $env] = ecrit('stock', ['id' => 11, 'compte' => '1,25', 'confirme' => 1, 'cle' => $cle, 'attendu' => 12]);
verifie('comptage décimal : envoyé (une pièce entamée)', $code === 200 && ($env[0][1]['in_stock'] ?? null) === '1.25', json_encode([$code, $r, $env]));
[$r, $code, $env] = ecrit('stock', ['id' => 11, 'compte' => '1.23456', 'confirme' => 1, 'cle' => $cle]);
verifie('comptage à cinq décimales : refusé', $code === 400 && $env === []);
$GLOBALS['rep']['POST /panel/shops/3/inventory/11'] = [0, null];
[$r, $code, $env] = ecrit('stock', ['id' => 11, 'compte' => '4', 'confirme' => 1, 'cle' => $cle]);
verifie('comptage sans réponse : 504, issue incertaine, envoyé une fois', $code === 504 && !empty($r['incertain']) && count($env) === 1 && str_contains($r['error'], 'incertaine'), json_encode([$code, $r]));
unset($GLOBALS['rep']['POST /panel/shops/3/inventory/11']);

echo "Déclarer une perte (registre de production de TF Buddy)\n";
$auj = date('Y-m-d');
$GLOBALS['rep']['GET /panel/shops/3/production/tracking/workspace?date=' . $auj] = [200, ['success' => true, 'data' => ['shop_id' => 3,
    'readiness' => ['state' => 'ACTIVE', 'ledger_active' => true], 'tracking' => ['today' => $auj, 'day_status' => 'open', 'day_revision' => 7, 'lines' => [
        ['id_product' => 21, 'name' => 'Croissant', 'initialized' => true, 'current_stock' => '6.0000', 'last_movement_id' => 901],
        ['id_product' => 23, 'name' => 'Cramique', 'initialized' => false, 'current_stock' => null]]]]]];
$r = lit('perte-produits', []);
verifie('les produits qu’on peut déclarer : comptés seulement, sans le dernier mouvement', ($r['ok'] ?? false) && $r['possible'] && $r['produits'] === [['id' => 21, 'nom' => 'Croissant', 'stock' => 6.0]] && isset($r['raisons']['other_waste']), json_encode($r));
$cp = 'perte-' . str_repeat('c', 16);
[$r, $code, $env] = ecrit('perte', ['id' => 21, 'quantite' => '2,5', 'raison' => 'damage', 'commentaire' => '', 'cle' => $cp]);
verifie('perte : production/waste, la révision du jour et le stock relus', $code === 200 && ($r['ok'] ?? false) && $env === [['POST /panel/shops/3/production/waste', ['request_id' => $cp, 'date' => $auj, 'expected_day_revision' => 7, 'comment' => null,
    'lines' => [['id_product' => 21, 'quantity' => '2.5', 'reason' => 'damage', 'expected_stock' => '6', 'expected_last_movement_id' => '901']]]]], json_encode([$code, $r, $env]));
[$r, $code, $env] = ecrit('perte', ['id' => 21, 'quantite' => '1', 'raison' => 'other_waste', 'commentaire' => '', 'cle' => $cp]);
verifie('perte « autre » sans commentaire : refusée', $code === 400 && $env === []);
[$r, $code, $env] = ecrit('perte', ['id' => 21, 'quantite' => '7', 'raison' => 'expiration', 'cle' => $cp]);
verifie('perte au-dessus du stock lu : refusée', $code === 400 && $env === [] && str_contains($r['error'], 'au plus 6'));
[$r, $code, $env] = ecrit('perte', ['id' => 23, 'quantite' => '1', 'raison' => 'expiration', 'cle' => $cp]);
verifie('perte d’un produit jamais compté : 409, rien n’est envoyé', $code === 409 && $env === []);
[$r, $code, $env] = ecrit('perte', ['id' => 21, 'quantite' => '1', 'raison' => 'vol', 'cle' => $cp]);
verifie('perte : une raison inconnue est refusée', $code === 400 && $env === []);
[$r, $code, $env] = ecrit('perte', ['id' => 21, 'quantite' => '1', 'raison' => 'expiration', 'cle' => 'court']);
verifie('perte sans clé d’opération : refusée', $code === 400 && $env === []);
$GLOBALS['rep']['POST /panel/shops/3/production/waste'] = [0, null];
[$r, $code, $env] = ecrit('perte', ['id' => 21, 'quantite' => '1', 'raison' => 'expiration', 'cle' => $cp]);
verifie('perte sans réponse : 504, issue incertaine, jamais rejouée', $code === 504 && !empty($r['incertain']) && count($env) === 1);
unset($GLOBALS['rep']['POST /panel/shops/3/production/waste']);
$GLOBALS['shopJeton'] = 4;
[$r, $code, $env] = ecrit('perte', ['id' => 21, 'quantite' => '1', 'raison' => 'expiration', 'cle' => $cp]);
verifie('perte avec le compte d’un autre magasin : refusée, rien n’est lu ni envoyé', $code === 403 && $env === []);
unset($GLOBALS['shopJeton']);
$GLOBALS['rep']['GET /panel/shops/3/production/tracking/workspace?date=' . $auj][1]['data']['tracking']['day_status'] = 'closed';
[$r, $code, $env] = ecrit('perte', ['id' => 21, 'quantite' => '1', 'raison' => 'expiration', 'cle' => $cp]);
verifie('journée close dans TF Buddy : 409, rien n’est envoyé', $code === 409 && $env === [] && str_contains($r['error'], 'clôturée'));

echo "Lot 4 : le confort (04/12/2026)\n";
// La marge attendue du réseau (`expected_margin`) : comptée sous l'attendue, rien quand le réseau dit 0.
$pa = pdtProduit(['id' => 31, 'name' => 'Croissant', 'portion_price_gross' => '1.70', 'expected_margin' => '65.00', 'manufacturing' => ['cost_status' => 'COMPLETE', 'manufacturing_cost' => ['gross' => 0.5]], 'economics' => ['margin_percent' => 61.2]], [], []);
verifie('marge attendue : lue, l’écart dit', $pa['margeAttendue'] === 65.0 && $pa['margeEcart'] === -3.8, json_encode([$pa['margeAttendue'], $pa['margeEcart']]));
$pb = pdtProduit(['id' => 32, 'name' => 'Coca', 'portion_price_gross' => '2', 'expected_margin' => '0.00', 'economics' => ['margin_percent' => 40]], [], []);
verifie('marge attendue à 0 : rien (le réseau ne l’a pas fixée)', $pb['margeAttendue'] === null && $pb['margeEcart'] === null);
verifie('résumé : un produit sous la marge attendue', pdtResumeTarifs([$pa, $pb])['sousAttendue'] === 1);
// Les concurrents (`/shops/{s}/benchmarks/analysis/my-products/competitors`, data.breakdown[]).
$K = pdtConcurrents(['success' => true, 'data' => ['breakdown' => [
    ['my_product_id' => 31, 'competitor_id' => 71, 'competitor_name' => 'Boulangerie du Centre', 'last_seen' => '2026-11-20 10:20:00', 'competitor_price_used' => '1.25', 'my_price' => 1.7, 'gap_amount' => 0.45, 'gap_percent' => 36, 'notes' => 'interne'],
    ['my_product_id' => 31, 'competitor_id' => 72, 'competitor_name' => 'Supermarché <b>X</b>', 'last_seen' => '2026-11-21', 'competitor_price_used' => 0.89],
    ['my_product_id' => 31, 'competitor_id' => 73, 'competitor_name' => 'Sans prix', 'competitor_price_used' => null],
    ['my_product_id' => 0, 'competitor_name' => 'Sans produit', 'competitor_price_used' => 2]]]]);
verifie('concurrents : min, max, nombre', array_keys($K) === [31] && $K[31]['min'] === 0.89 && $K[31]['max'] === 1.25 && $K[31]['n'] === 2, json_encode($K));
verifie('concurrents : triés du moins cher, la date du relevé', $K[31]['releves'][0]['prix'] === 0.89 && $K[31]['releves'][1]['vu'] === '2026-11-20');
verifie('concurrents : en liste blanche (ni écart, ni note)', !str_contains(json_encode($K), 'interne') && !str_contains(json_encode($K), 'gap'));
verifie('concurrents : réponse illisible → rien', pdtConcurrents(null) === [] && pdtConcurrents(['data' => ['breakdown' => 'x']]) === []);
$pc = pdtProduit(['id' => 31, 'name' => 'Croissant', 'portion_price_gross' => '1.70'], [], [], $K);
verifie('concurrents : portés par le produit', $pc['concurrents']['n'] === 2);
// Les photos : https, l'hôte de TF Buddy seulement.
verifie('photo : un chemin relatif, sur l’hôte de TF Buddy', pdtPhotoUrl('recettes/1/a.jpg') === 'https://tfb.test/recettes/1/a.jpg', (string) pdtPhotoUrl('recettes/1/a.jpg'));
verifie('photo : une adresse complète sur l’hôte de TF Buddy', pdtPhotoUrl('https://tfb.test/p/a.jpg') === 'https://tfb.test/p/a.jpg');
verifie('photo : http refusé', pdtPhotoUrl('http://tfb.test/p/a.jpg') === null);
verifie('photo : un autre hôte refusé', pdtPhotoUrl('https://ailleurs.example/p.jpg') === null && pdtPhotoUrl('https://tfb.test.ailleurs.example/p.jpg') === null);
verifie('photo : guillemets, chevrons, espaces refusés', pdtPhotoUrl('a".jpg') === null && pdtPhotoUrl('a<b>.jpg') === null && pdtPhotoUrl('a b.jpg') === null && pdtPhotoUrl(['x']) === null);
verifie('durée de vie : jours, heures, minutes', pdtDuree(2880) === '2 jours' && pdtDuree(120) === '2 h' && pdtDuree(45) === '45 min' && pdtDuree(0) === null);
// La fiche d'un produit (forme de TF Buddy : produit `?include=manufacturing_cost`, `/recipes/{id}`, `/shops/{s}/recipes/{id}/cost`).
$prodF = ['id' => 11, 'name' => 'Croissant', 'tax_val_perc' => '6.00', 'single_weight' => '0.085', 'storage_name' => 'Température ambiante', 'shelf_life_minutes' => 1440,
    'positioning_name' => 'Vitrine', 'is_active' => 1, 'is_vegetarian' => 0, 'is_prepared_before_sales' => 1, 'suggested_sale_price' => '1.80', 'quantity_per_label' => 1,
    'id_recipe' => 501, 'required_competences' => [['id' => 1, 'name' => 'Façonnage'], ['id' => 2, 'name' => 'Cuisson']], 'login' => 'x', 'money_per_hour' => 14,
    'manufacturing' => ['cost_status' => 'COMPLETE_LOCAL', 'cost_context' => 'SHOP', 'missing_materials' => [],
        'display_cost' => ['recipe_cost' => ['net' => 0.4, 'gross' => 0.424], 'packaging_cost' => ['net' => 0.05, 'gross' => 0.053], 'manufacturing_cost' => ['net' => 0.45, 'gross' => 0.477]]]];
$recF = ['id' => 501, 'main_photo_path' => 'recettes/501/a.jpg', 'photo_1_path' => 'http://tfb.test/b.jpg', 'photo_2_path' => 'https://ailleurs.example/c.jpg', 'photo_3_path' => 'recettes/501/a.jpg'];
$coutF = ['elements' => [['type' => 'material', 'name' => 'Farine', 'allergens' => [['name' => 'Gluten']]], ['type' => 'material', 'name' => 'Beurre', 'allergens' => [['name' => 'Lait']]],
    ['type' => 'sub-recipe', 'recipe_id' => 902, 'name' => 'Crème pâtissière', 'elements' => [['type' => 'material', 'name' => 'Œufs', 'allergens' => [['name' => 'Œufs'], ['name' => 'lait']]]]]]];
$F = pdtFiche($prodF, $recF, $coutF);
$attr = array_column($F['attributs'], 1, 0);
verifie('fiche : les attributs présents', $attr['TVA'] === '6 %' && $attr['Conservation'] === 'Température ambiante' && $attr['Durée de vie'] === '1 jour' && $attr['Végétarien'] === 'non'
    && $attr['Prix conseillé par le réseau'] === '1,80 €' && $attr['Poids d’une pièce'] === '0,085', json_encode($attr, JSON_UNESCAPED_UNICODE));
verifie('fiche : un attribut absent n’est pas dit', !isset($attr['Vendu au poids ou à la découpe']));
verifie('fiche : les compétences', $F['competences'] === ['Façonnage', 'Cuisson']);
verifie('fiche : photos en https sur l’hôte de TF Buddy, sans doublon', $F['photos'] === ['https://tfb.test/recettes/501/a.jpg'], json_encode($F['photos']));
verifie('fiche : les allergènes, sous-recettes comprises, une fois chacun', $F['allergenes'] === ['Gluten', 'Lait', 'Œufs'] && $F['allergenesLus'], json_encode($F['allergenes'], JSON_UNESCAPED_UNICODE));
verifie('fiche : la sous-recette, pour sa fiche technique', $F['sousRecettes'] === [['id' => 902, 'nom' => 'Crème pâtissière']]);
verifie('fiche : coût HT et TTC (recette, emballage, total)', $F['cout']['total'] === ['ht' => 0.45, 'ttc' => 0.48] && $F['cout']['recette']['ht'] === 0.4 && $F['cout']['emballage']['ttc'] === 0.05);
verifie('fiche : complet, aux tarifs du magasin', $F['cout']['etat'] === 'complet' && $F['cout']['source'] === 'tarifs du magasin');
verifie('fiche : en liste blanche (ni login ni taux)', !str_contains(json_encode($F), 'login') && !str_contains(json_encode($F), 'money_per_hour') && !str_contains(json_encode($F), '"x"'));
$F2 = pdtFiche(['id' => 12, 'manufacturing' => ['cost_status' => 'PARTIAL', 'cost_context' => 'ADMIN_REFERENCE', 'missing_materials' => [['name' => 'Sel']]]], null, null);
verifie('fiche : partiel, au prix de référence, ce qui manque', $F2['cout']['etat'] === 'partiel' && $F2['cout']['source'] === 'prix de référence du réseau' && $F2['cout']['manquants'] === ['Sel'] && !$F2['allergenesLus']);
$GLOBALS['rep']['GET /shops/3/products/11?include=manufacturing_cost'] = [200, ['data' => $prodF]];
$GLOBALS['rep']['GET /recipes/501'] = [200, ['data' => $recF]];
$GLOBALS['rep']['GET /shops/3/recipes/501/cost'] = [200, ['data' => $coutF]];
$r = lit('fiche', ['id' => 11]);
verifie('fiche lue : le produit, sa recette, son coût', ($r['ok'] ?? false) && $r['recette'] === 501 && $r['allergenes'] === ['Gluten', 'Lait', 'Œufs'] && count($r['photos']) === 1, json_encode($r));
$GLOBALS['rep']['GET /recipes/501'] = [200, ['data' => ['id' => 777, 'main_photo_path' => 'recettes/777/a.jpg']]];
$r = lit('fiche', ['id' => 11]);
verifie('fiche : une recette qui n’est pas la sienne est écartée', ($r['ok'] ?? false) && $r['photos'] === []);
$GLOBALS['rep']['GET /shops/3/products/12?include=manufacturing_cost'] = [200, ['data' => ['id' => 99]]];
$r = lit('fiche', ['id' => 12]);
verifie('fiche : un autre produit répondu → illisible', empty($r['ok']));
$r = lit('fiche', []);
verifie('fiche sans produit : 400', http_response_code() === 400);
// Les périodes : la photo du webshop. Les pertes : le total vendu et la part de TF Buddy.
verifie('période : avec une photo', pdtPeriode(['id' => 1, 'name' => 'A', 'is_recurring' => 1, 'from_md' => 101, 'to_md' => 1231, 'photo' => ['a.jpg']], '2026-06-01')['photo'] === true);
verifie('période : sans photo', pdtPeriode(['id' => 1, 'name' => 'A', 'is_recurring' => 1, 'from_md' => 101, 'to_md' => 1231, 'photo' => []], '2026-06-01')['photo'] === false);
$W = pdtPertes(['period_summary' => ['net_turnover' => 1000, 'total_ca_waste_net' => 50, 'total_waste_qty' => 12, 'total_sold_quantity' => '19139.5', 'total_sold_products_qty' => 1722555, 'pct_window_ca_over_recipe' => '4.567'], 'grouped_products' => []]);
verifie('pertes : le total vendu (pas total_sold_products_qty), la part de TF Buddy', $W['resume']['vendus'] === 19139.5 && $W['resume']['pctRecette'] === 4.57, json_encode($W['resume']));
// Le recalcul des coûts : le compte du magasin seul, confirmé, jamais rejoué.
[$r, $code, $env] = ecrit('recalculer', []);
verifie('recalcul sans confirmation : refusé, rien n’est envoyé', $code === 400 && $env === []);
$GLOBALS['rep']['POST /shops/3/recipes/recalculate'] = [200, ['success' => true, 'data' => ['recalculated' => 45]]];
[$r, $code, $env] = ecrit('recalculer', ['confirme' => 1]);
verifie('recalcul : envoyé à TF Buddy, le nombre dit', ($r['ok'] ?? false) && $r['n'] === 45 && $env === [['POST /shops/3/recipes/recalculate', []]], json_encode([$r, $env]));
$GLOBALS['rep']['POST /shops/3/recipes/recalculate'] = [0, null];
[$r, $code, $env] = ecrit('recalculer', ['confirme' => 1]);
verifie('recalcul sans réponse : 504, issue incertaine, envoyé une fois', $code === 504 && !empty($r['incertain']) && count($env) === 1);
unset($GLOBALS['rep']['POST /shops/3/recipes/recalculate']);
$GLOBALS['shopJeton'] = 4;
[$r, $code, $env] = ecrit('recalculer', ['confirme' => 1]);
verifie('recalcul avec le compte d’un autre magasin : refusé, rien n’est envoyé', $code === 403 && $env === []);
unset($GLOBALS['shopJeton']);
$GLOBALS['jeton'] = null;
[$r, $code, $env] = ecrit('recalculer', ['confirme' => 1]);
verifie('recalcul sans le compte du magasin : refusé, rien n’est envoyé', $code >= 400 && empty($r['ok']) && $env === []);
$GLOBALS['jeton'] = 'j';

[$r, $code] = ecrit('inconnue', []);
verifie('action inconnue : 404', $code === 404);

echo "La liste des prix (audit fonctionnel du 04/12/2026, part 5, bloquants 1 et 2)\n";
// 1. TF Buddy rend 404 à `category_ids=` vide : toutes cochées (le défaut), l'original, IT, PL et « sans date » ne venaient
// jamais. Les numéros partent toujours, comme au panel ; un appel sans eux prend toutes les catégories du panel.
verifie('les catégories demandées : des numéros, sans doublon ; vide : aucune', pdtCatsDemandees('14100,13000,,x,14100') === [14100, 13000] && pdtCatsDemandees('') === []);
verifie('la requête de TF Buddy porte les numéros (ProductRepository::getPriceList)', pdtRequeteListePrix('it', null, true, [14100, 13000]) === 'lang_code=it&type=b2b&category_ids=14100%2C13000'
    && pdtRequeteListePrix('fr', '2026-12-04', false, [7]) === 'lang_code=fr&date=2026-12-04&type=shop&category_ids=7');
$GLOBALS['rep']['GET /product-categories/used'] = [200, [['id' => 14100, 'name' => 'Quiches'], ['id' => 13000, 'name' => 'Petite Boulangerie'], ['id' => 51000, 'name' => 'Anti-Gaspi'], ['id' => 14100, 'name' => 'Quiches']]];
verifie('les catégories de la fenêtre : celles du panel, par nom, sans doublon', pdtCategoriesListe(achListe($GLOBALS['rep']['GET /product-categories/used'][1]))
    === [['id' => 51000, 'nom' => 'Anti-Gaspi'], ['id' => 13000, 'nom' => 'Petite Boulangerie'], ['id' => 14100, 'nom' => 'Quiches']]);
verifie('un appel sans numéros : toutes celles du panel, jamais une liste vide', pdtCatsListePrix(3, [], '2026-12-04') === [51000, 13000, 14100]);
verifie('les cochées partent telles quelles', pdtCatsListePrix(3, [14100], null) === [14100]);
unset($GLOBALS['rep']['GET /product-categories/used']);
$GLOBALS['rep']['GET /shops/3/products/available?date=2026-12-04'] = [200, ['data' => [['id' => 1, 'id_category' => 14100], ['id' => 2, 'id_category' => 14100], ['id' => 3, 'id_category' => 22000]]]];
verifie('sans les catégories du panel : celles des produits du jour', pdtCatsListePrix(3, [], '2026-12-04') === [14100, 22000]);
unset($GLOBALS['rep']['GET /shops/3/products/available?date=2026-12-04']);
verifie('ni les unes ni les autres : rien (la demande n’est pas faite)', pdtCatsListePrix(3, [], '2026-12-04') === []);
$GLOBALS['rep']['GET /product-categories/used'] = [200, ['data' => [['id' => 14100, 'name' => 'Quiches']]]];
$GLOBALS['rep']['GET /shops/3/products/available?include=availability_periods,portions,economics&date=2026-12-04'] = [200, ['data' => [['id' => 7, 'name' => 'Quiche Lorraine', 'id_category' => 14100, 'category_name' => 'Quiches', 'portion_price_gross' => '24.90']]]];
$r = lit('tarifs', ['date' => '2026-12-04']);
verifie('les tarifs donnent à la fenêtre les catégories du panel', ($r['ok'] ?? false) && $r['categories'] === [['id' => 14100, 'nom' => 'Quiches']], json_encode($r['categories'] ?? null));
unset($GLOBALS['rep']['GET /product-categories/used'], $GLOBALS['rep']['GET /shops/3/products/available?include=availability_periods,portions,economics&date=2026-12-04']);

// 2. Un produit vendu en portions : le prix entier, comme l'original (« Quiche Lorraine 24,90 € »), puis ses portions.
$lignesDoc = static function (string $h): array {
    preg_match_all('#<tr(?: class="grp")?>(.*?)</tr>#s', $h, $m);
    return array_map(static fn ($x) => trim(preg_replace('/[\s\x{00A0}\x{202F}]+/u', ' ', html_entity_decode(strip_tags(str_replace('</td>', ' | ', $x)), ENT_QUOTES, 'UTF-8'))), $m[1]);
};
$quiche = ['id' => 7, 'name' => 'Quiche Lorraine', 'id_category' => 14100, 'category_name' => 'Quiches', 'tax_val_perc' => '6.00', 'portion_price_gross' => '24.90',
    'portions' => [['id' => 1, 'label' => '1/2', 'is_active' => 1, 'shop_price_gross' => '13.90'], ['id' => 2, 'label' => '1/4', 'is_active' => 1, 'shop_price_gross' => '7.10']]];
$flan = ['id' => 8, 'name' => 'Flan Breton', 'id_category' => 14100, 'category_name' => 'Quiches', 'tax_val_perc' => '6.00', 'portion_price_gross' => '0.00',
    'portions' => [['id' => 3, 'label' => '1/8', 'is_active' => 1, 'shop_price_gross' => '3.20']]];
$pain = ['id' => 9, 'name' => 'Pain gris', 'id_category' => 13000, 'category_name' => 'Petite Boulangerie', 'tax_val_perc' => '6.00', 'portion_price_gross' => '3.10', 'portions' => []];
$L = $lignesDoc(pdtDocTarifs([$quiche, $flan, $pain], ['nom' => 'Atelier - Banc'], 'fr', '2026-12-04', false));
$i = array_search('Quiche Lorraine | | 24,90 € |', $L, true);
verifie('composée : le prix entier d’un produit à portions, puis ses portions', $i !== false && ($L[$i + 1] ?? '') === '| 1/2 | 13,90 € |' && ($L[$i + 2] ?? '') === '| 1/4 | 7,10 € |', json_encode($L, JSON_UNESCAPED_UNICODE));
verifie('composée : sans prix entier, les portions seules', in_array('Flan Breton | 1/8 | 3,20 € |', $L, true));
verifie('composée : sans portion, comme avant', in_array('Pain gris | | 3,10 € |', $L, true));
$L = $lignesDoc(pdtDocTarifs([$quiche], ['nom' => 'Atelier - Banc'], 'fr', '2026-12-04', true));
verifie('composée B2B : le prix entier HT, TVA, TTC, puis les portions', in_array('Quiche Lorraine | | 23,49 € | 6 % | 24,90 € |', $L, true) && in_array('| 1/2 | 13,11 € | 6 % | 13,90 € |', $L, true), json_encode($L, JSON_UNESCAPED_UNICODE));

echo "Les autres points de la part 5 (audit fonctionnel du 04/12/2026 : différent, confort)\n";
$texteDoc = static fn (string $h): string => trim(preg_replace('/[\s\x{00A0}\x{202F}]+/u', ' ', html_entity_decode(preg_replace(['#<(style|script|head)\b.*?</\1>#s', '/<[^>]+>/'], ['', ' '], $h), ENT_QUOTES, 'UTF-8')));
// Différents 4 et 7 : la liste composée dit qu'elle ne prend que les produits du jour, et sa validité, dans sa langue.
$t = $texteDoc(pdtDocTarifs([$pain], ['nom' => 'Atelier - Banc'], 'fr', '2026-12-04', false));
verifie('liste composée : les produits du jour seulement, et la validité (FR)', str_contains($t, 'Seulement les produits en vente le 04/12/2026.')
    && str_contains($t, 'Liste de prix valide au 04/12/2026. Les prix sont susceptibles de changer sans préavis.'), $t);
$t = $texteDoc(pdtDocTarifs([$pain], ['nom' => 'Atelier - Banc'], 'nl', '2026-12-04', true));
verifie('liste composée : la même mention en néerlandais', str_contains($t, 'Prijslijst geldig op 04/12/2026.') && !str_contains($t, 'préavis'), $t);
// Différent 5 : les allergènes de TF Buddy sont des codes ; la fiche les dit par le nom du panel.
verifie('allergène : un code de TF Buddy par son nom', pdtAllergene('cereals_gluten') === 'Gluten' && pdtAllergene('sulphur_dioxide_sulphites') === 'Sulfites' && pdtAllergene('SESAME_SEEDS') === 'Sésame');
verifie('allergène : un objet {code, name}, un nom déjà écrit, un code inconnu', pdtAllergene(['id' => 7, 'code' => 'milk', 'name' => 'milk']) === 'Lait'
    && pdtAllergene(['name' => 'Œufs']) === 'Œufs' && pdtAllergene('traces_unknown') === 'traces unknown' && pdtAllergene('') === '');
$F = pdtFiche($prodF, null, ['elements' => [['type' => 'material', 'name' => 'Farine', 'allergens' => ['cereals_gluten']], ['type' => 'material', 'name' => 'Beurre', 'allergens' => ['milk']],
    ['type' => 'sub-recipe', 'recipe_id' => 902, 'name' => 'Crème', 'elements' => [['type' => 'material', 'name' => 'Œufs', 'allergens' => ['eggs', 'milk']]]]]]);
verifie('fiche : les codes réels (cereals_gluten, milk, eggs) nommés, une fois chacun', $F['allergenes'] === ['Gluten', 'Lait', 'Œufs'], json_encode($F['allergenes'], JSON_UNESCAPED_UNICODE));
// Confort 2 : un produit divisible, sans `economics`, prend la marge du panel (calcMarge : sur le coût de la recette, sans décimale).
$div = ['id' => 3200006, 'name' => 'Pain au poids', 'category_name' => 'Pain', 'id_category' => 1, 'tax_val_perc' => '6.00', 'is_divisible' => 1, 'portion_price' => '4.90',
    'portion_price_gross' => '4.90', 'recipe_cost_gross' => '1.83998298', 'economics' => ['margin_percent' => null], 'portions' => []];
$pd = pdtProduit($div, []);
verifie('divisible : la marge du panel, (prix − coût de la recette) / prix', $pd['marge'] === 62.0 && $pd['cout'] === 1.84, json_encode([$pd['marge'], $pd['cout']]));
verifie('divisible au coût nul : pas de marge (le coût manque)', pdtProduit(['recipe_cost_gross' => '0.003'] + $div, [])['marge'] === null);
verifie('non divisible : la marge de TF Buddy, comme avant', pdtProduit(['is_divisible' => 0, 'economics' => ['margin_percent' => '40.25']] + $div, [])['marge'] === 40.3);
// Différent 2 : la synthèse des pertes dit le CA net, ventes perdues / CA, coût de production / CA (TF Buddy), par catégorie aussi.
$Wb = ['shop' => ['email_password' => 'SECRET'], 'period_summary' => ['net_turnover' => '59973.69', 'total_waste_qty' => 1061, 'total_ca_waste_net' => 3271.72, 'total_recipe_waste_gross' => 1015.88, 'pct_window_ca_over_recipe' => 1.69],
    'grouped_products' => [['category_name' => 'Viennoiserie Ind.', 'waste_qty' => 125, 'ca_waste_net' => 300, 'recipe_waste_gross' => 253.30, 'pct_window_ca_over_recipe' => 0.42, 'products' => [
        ['product_name' => 'Huit', 'id_product' => 2, 'waste_qty' => 41, 'ca_waste_net' => '100', 'recipe_waste_gross' => '80', 'sold_qty' => '500', 'pct_waste_to_sold' => '8.2', 'top_reason' => 'expiration', 'top_reason_count' => '41'],
        ['product_name' => 'Croissant', 'id_product' => 3, 'waste_qty' => 41, 'ca_waste_net' => '90', 'recipe_waste_gross' => '70', 'sold_qty' => '900', 'pct_waste_to_sold' => '4.5', 'top_reason' => 'expiration', 'top_reason_count' => '41'],
        ['product_name' => 'Couque', 'id_product' => 4, 'waste_qty' => 84, 'ca_waste_net' => '110', 'recipe_waste_gross' => '103.3', 'sold_qty' => '800', 'pct_waste_to_sold' => '10.5', 'top_reason' => 'damage', 'top_reason_count' => '84']]],
        ['category_name' => 'Sandwiches garnis', 'waste_qty' => 146, 'ca_waste_net' => 263.32, 'recipe_waste_gross' => 0, 'pct_window_ca_over_recipe' => 0, 'products' => [
        ['product_name' => 'Sandwich', 'id_product' => 5, 'waste_qty' => 146, 'ca_waste_net' => '263.32', 'recipe_waste_gross' => '0', 'sold_qty' => '1000', 'pct_waste_to_sold' => '14.6', 'top_reason' => 'expiration', 'top_reason_count' => '140']]]]];
$Wb['products'] = array_merge(...array_map(static fn ($g) => array_map(static fn ($x) => $x + ['category_name' => $g['category_name']], $g['products']), $Wb['grouped_products']));
$W = pdtPertes($Wb);
verifie('pertes : la part du CA de TF Buddy par catégorie', array_column($W['categories'], 'pctRecette', 'nom') === ['Viennoiserie Ind.' => 0.42, 'Sandwiches garnis' => 0.0], json_encode(array_column($W['categories'], 'pctRecette', 'nom')));
verifie('pertes : le top 5 en pièces, à égalité le premier de la liste de TF Buddy', array_column($W['top'], 'nom') === ['Sandwich', 'Couque', 'Huit', 'Croissant']
    && $W['top'][0] === ['nom' => 'Sandwich', 'categorie' => 'Sandwiches garnis', 'jetes' => 146.0], json_encode($W['top'], JSON_UNESCAPED_UNICODE));
$t = $texteDoc(pdtDocPertes($W, ['nom' => 'Atelier - Banc'], '2026-11-01', '2026-11-30', false));
verifie('synthèse : CA net, ventes perdues / CA, coût de production / CA de TF Buddy', str_contains($t, 'Chiffre d’affaires net 59 973,69') && str_contains($t, 'Ventes perdues / CA 5,46 %')
    && str_contains($t, 'Coût de production / CA 1,69 %') && !str_contains($t, 'Part du chiffre d’affaires'), $t);
verifie('synthèse : la colonne « Coût / CA » des catégories (0,42 %), plus la part des pertes', str_contains($t, 'Coût / CA') && str_contains($t, '0,42 %') && !preg_match('/\bPart\b/', $t), $t);
verifie('synthèse : ni la fiche du magasin ni ses secrets', !str_contains($t, 'SECRET'));
$t = $texteDoc(pdtDocPertes($W, ['nom' => 'Atelier - Banc'], '2026-11-01', '2026-11-30', true));
verifie('détail : les cinq produits les plus jetés, puis tous, et ce qui reste à l’original', str_contains($t, 'Les cinq produits les plus jetés') && strpos($t, 'Sandwich') < strpos($t, 'Tous les produits')
    && str_contains($t, 'dans l’original TF Buddy'), $t);
// Confort 3 : le PDF d'une période ne prend que les produits qui ont un prix, comme l'original.
$P = pdtPeriode(['id' => 8, 'name' => 'Fêtes', 'is_recurring' => 1, 'from_md' => 1201, 'to_md' => 1231], '2026-12-04');
$t = $texteDoc(pdtCorpsPeriode($P, [$quiche, $pain, ['name' => 'Bouteille 50 cl', 'category_name' => 'Boissons', 'portion_price_gross' => '0.00', 'portions' => []]], true));
verifie('période : sans les produits sans prix, et leur nombre', !str_contains($t, 'Bouteille') && !str_contains($t, 'sans prix') && str_contains($t, 'Produits du magasin 2') && str_contains($t, 'Pain gris'), $t);
verifie('période : aucune ligne à un prix, dit comme tel', str_contains($texteDoc(pdtCorpsPeriode($P, [], false)), 'Aucun produit du magasin avec un prix'));
// Vu en passant (décisions de l'audit, 12) : un produit à portions a son prix entier d'abord, puis ses portions actives
// (l'original de la période ne donne que « Quiche Lorraine 24,90 € ») ; sans prix entier, ses portions seules.
$quicheX = $quiche; $quicheX['portions'][] = ['id' => 9, 'label' => '1/8', 'is_active' => 0, 'shop_price_gross' => '3.60'];
$t = $texteDoc(pdtCorpsPeriode($P, [$quicheX, $flan], false));
verifie('période : le prix entier d’une quiche, puis 1/2 et 1/4 (la portion inactive non)', str_contains($t, 'Quiche Lorraine 24,90 € · 1/2 13,90 € · 1/4 7,10 €') && !str_contains($t, '3,60'), $t);
verifie('période : sans prix entier, les portions seules', str_contains($t, 'Flan Breton 1/8 3,20 €'), $t);

echo "Audit complet du 05/12/2026, part 5 (B4, A3, D2)\n";
$pj = (string) file_get_contents(__DIR__ . '/../public/dashboard/produits.js');
verifie('B4 : Échap ferme la fiche ou la Liste des prix même quand le focus a quitté le module', str_contains($pj, "document.addEventListener('keydown', ev => {")
    && str_contains($pj, "if (ev.key !== 'Escape' || !st.mo || !st.el || !st.el.isConnected || st.el.contains(ev.target) || document.querySelector('.doc-modale')) { return; }"));
verifie('A3 : la perte bornée au stock lu, « Au plus N : le stock lu. », Enregistrer éteint', str_contains($pj, '> p.stock + 0.00005') && str_contains($pj, '&& !trop && d.raison') && str_contains($pj, 'Au plus ${fQ(Math.max(0, p.stock))} : le stock lu.'));
$pc = (string) file_get_contents(__DIR__ . '/../public/dashboard/produits.css');
verifie('D2 : la ligne de catégorie et le total de la fiche en 400, le total sur --total-line', (bool) preg_match('/\.pdt tr\.pdt-cat td \{[^}]*font-weight: 400/', $pc)
    && (bool) preg_match('/\.pdt-fiche \.pdt-total td \{ font-weight: 400; background: var\(--total-line\); \}/', $pc));

echo "Décision 12 de l'audit complet (05/12/2026) : l'original sous le nom du composé, sans « TF Buddy »\n";
$mG = ['nom' => 'Atelier by Exemple - Gosselies'];
$noms = [
    'tarifs FR' => pdtNomFichier('tarifs', $mG, ['lang' => 'fr', 'date' => '2026-12-05']),
    'b2b FR' => pdtNomFichier('tarifs', $mG, ['lang' => 'fr', 'date' => '2026-12-05', 'b2b' => true]),
    'b2b NL' => pdtNomFichier('tarifs', $mG, ['lang' => 'nl', 'date' => '2026-12-05', 'b2b' => true]),
    'periode' => pdtNomFichier('periode', $mG, ['nom' => 'Gamme Standard']),
    'pertes' => pdtNomFichier('pertes', $mG, ['du' => '2026-11-06', 'au' => '2026-12-05']),
    'pertes-detail' => pdtNomFichier('pertes-detail', $mG, ['du' => '2026-11-06', 'au' => '2026-12-05']),
    'mouvements' => pdtNomFichier('mouvements', $mG, ['du' => '2026-11-06', 'au' => '2026-12-05']),
];
verifie('12 : les noms du composé, un par document', $noms === ['tarifs FR' => 'Liste-des-prix_Gosselies_2026-12-05_FR', 'b2b FR' => 'Prix-entreprises_Gosselies_2026-12-05_FR',
    'b2b NL' => 'Bedrijfsprijzen_Gosselies_2026-12-05_NL', 'periode' => 'Periode_Gamme-Standard_Gosselies', 'pertes' => 'Pertes_Gosselies_2026-11-06_2026-12-05',
    'pertes-detail' => 'Pertes-detail_Gosselies_2026-11-06_2026-12-05', 'mouvements' => 'Mouvements-de-stock_Gosselies_2026-11-06_2026-12-05'], json_encode($noms));
verifie('12 : sans composé (italien, polonais, liste générale sans date), pas de nom de composé : l’original garde le sien',
    pdtNomFichier('tarifs', $mG, ['lang' => 'it', 'date' => '2026-12-05']) === null && pdtNomFichier('tarifs', $mG, ['lang' => 'pl', 'date' => '2026-12-05']) === null
    && pdtNomFichier('tarifs', $mG, ['lang' => 'fr', 'date' => null]) === null && pdtNomFichier('allergenes', $mG, []) === null);
verifie('12 : la fiche du magasin illisible : le nom sans le magasin, jamais vide', pdtNomFichier('pertes', [], ['du' => '2026-11-06', 'au' => '2026-12-05']) === 'Pertes_2026-11-06_2026-12-05'
    && pdtNomFichier('periode', [], ['nom' => '14']) === 'Periode_14');
$GLOBALS['rep']['GET /product-availability-periods'] = [200, ['data' => [['id' => 13, 'name' => 'Fêtes'], ['id' => 14, 'name' => 'Gamme Standard', 'is_recurring' => 0]]]];
$nP = pdtNomPeriode(14, '2026-12-05');
unset($GLOBALS['rep']['GET /product-availability-periods']);
verifie('12 : le nom d’une période lu dans la liste du réseau ; illisible, son numéro', $nP === 'Gamme Standard' && pdtNomPeriode(14, '2026-12-05') === '14', $nP);
// Les routes sortent par exit : lues dans le source. Le composé et l'original sortent de la même fonction.
$srcP = (string) file_get_contents(__DIR__ . '/../src/produits_tfb.php');
$orig = substr($srcP, (int) strpos($srcP, 'function pdtDocumentOriginal('), 4000);
$orig = substr($orig, 0, (int) strpos($orig, "\n}\n"));
$comp = substr($srcP, (int) strpos($srcP, 'function ep_produits_document('), (int) strpos($srcP, 'function pdtNomFichier(') - (int) strpos($srcP, 'function ep_produits_document('));
verifie('12 : composé et original nommés par pdtNomFichier (liste des prix, période, pertes, mouvements)', substr_count($comp, 'pdtNomFichier(') === 4 && substr_count($orig, 'pdtNomFichier(') === 5
    && str_contains($orig, "pdtNomFichier('periode', dmMagasin(\$shop), ['nom' => pdtNomPeriode(\$id, \$auj)])"));
verifie('12 : plus de « Periode_ » . $id, de « Pertes_ », de « Mouvements_ » ni de « TF-Buddy » ; « Tarifs_ » pour la seule liste sans composé',
    !str_contains($orig, "'Periode_' . \$id") && !str_contains($orig, "'Pertes_'") && !str_contains($orig, "'Mouvements_'") && !str_contains($srcP, 'TF-Buddy')
    && substr_count($orig, "'Tarifs_'") === 1 && str_contains($orig, "pdtNomFichier('tarifs', [], ['lang' => \$lang, 'date' => \$date]) === null ? 'Tarifs_'"));

echo "Décision 18 de l'audit complet (05/12/2026) : un comptage hors d'échelle, la case dit le nombre et l'écart\n";
// Une règle d'écran (le serveur ne change pas) : compteDit et saisieCompte sont pris tels quels dans produits.js et joués
// par node. Avec un stock attendu : au-delà de dix fois, strictement ; sans repère (jamais compté, 0, négatif) : dès 100.
$okQ = preg_match('/^  const QTE = [^\n]+;$/m', $pj, $mq) === 1;
$okR = preg_match('/^  const COMPTE_FOIS = .*?^  function saisieCompte\(val\) \{.*?^  \}$/ms', $pj, $mr) === 1;
$node = trim((string) shell_exec('command -v node 2>/dev/null'));
verifie('18 : la règle (compteDit, saisieCompte), QTE et node trouvés', $okQ && $okR && $node !== '');
if ($okQ && $okR && $node !== '') {
    $f = tempnam(sys_get_temp_dir(), 'pdtjs') . '.cjs';
    file_put_contents($f, "let rendus = 0; const rendre = () => { rendus++; };\nconst st = { s: { edit: null }, D: { stock: { produits: [] } } };\n" . $mq[0] . "\n" . $mr[0] . "\n" . <<<'JS'
const trois = { id: 1, stock: 3, initialise: '2026-11-14' }, jamais = { id: 2, stock: null, initialise: null }, zero = { id: 3, stock: 0, initialise: '2026-11-14' },
  moins = { id: 4, stock: -2, initialise: '2026-11-14' }, quart = { id: 5, stock: 0.25, initialise: '2026-11-14' }, jamais0 = { id: 6, stock: 0, initialise: null };
st.D.stock.produits = [trois, jamais, zero];
const tape = (s, depart, conf, val) => { st.s.edit = { id: s.id, val: depart, conf }; rendus = 0; saisieCompte(val); return { conf: st.s.edit.conf, val: st.s.edit.val, rendus }; };
console.log(JSON.stringify({
  t30: compteDit(trois, '30'), t31: compteDit(trois, '31'), t125: compteDit(trois, '12,5'), t305: compteDit(trois, '30,5'), t30p: compteDit(trois, '30.0001'), tGrand: compteDit(trois, '99999999'),
  j99: compteDit(jamais, '99'), j100: compteDit(jamais, '100'), j250: compteDit(jamais, '250'), j0: compteDit(jamais0, '100'),
  z99: compteDit(zero, '99'), z100: compteDit(zero, '100'), m100: compteDit(moins, '100'), m99: compteDit(moins, '99,99'),
  q2: compteDit(quart, '2,5'), q3: compteDit(quart, '3'),
  vide: compteDit(trois, ''), lettres: compteDit(trois, 'abc'), neufChiffres: compteDit(trois, '999999999'), sansProduit: compteDit(undefined, '500'),
  seuils: [COMPTE_FOIS, COMPTE_SANS_REPERE],
  decoche: tape(trois, '99999999', true, '9999999'),          // le libellé change (le nombre) : la case se décoche
  apparait: tape(trois, '30', true, '300'),                  // le libellé apparaît : décochée
  disparait: tape(trois, '31', true, '3'),                   // le libellé disparaît : décochée aussi (elle confirmait 31)
  garde: tape(trois, '5', true, '7'),                        // sous le seuil avant et après : la case reste, pas de rendu
  gardeJamais: tape(jamais, '9', true, '99'),
  invalide: tape(trois, '7', true, '7,'),                    // le nombre devient illisible : un rendu (Enregistrer s'éteint), la case reste
  seuilJamais: tape(jamais, '99', true, '100'),
}));
JS);
    $out = json_decode((string) shell_exec(escapeshellarg($node) . ' ' . escapeshellarg($f) . ' 2>&1'), true);
    @unlink($f);
    $nb = "\u{a0}";
    verifie('18 : stock 3 : 30 et 12,5 ne changent rien (dix fois au plus) ; 31, 30,5 et 30,0001 disent le nombre et l’écart', is_array($out) && $out['t30'] === '' && $out['t125'] === ''
        && $out['t31'] === "31, soit plus de dix fois<br>le stock attendu{$nb}(3)" && $out['t305'] === "30,5, soit plus de dix fois<br>le stock attendu{$nb}(3)" && $out['t30p'] !== '', json_encode($out, JSON_UNESCAPED_UNICODE));
    verifie('18 : 99 999 999 au format français, espaces insécables', ($out['tGrand'] ?? null) === "99{$nb}999{$nb}999, soit plus de dix fois<br>le stock attendu{$nb}(3)", (string) ($out['tGrand'] ?? ''));
    verifie('18 : jamais compté : rien à 99, le nombre dès 100, sans parler d’écart', ($out['j99'] ?? null) === '' && ($out['j100'] ?? null) === '100, pour un produit<br>jamais compté'
        && ($out['j250'] ?? null) === '250, pour un produit<br>jamais compté' && ($out['j0'] ?? null) === '100, pour un produit<br>jamais compté', json_encode($out, JSON_UNESCAPED_UNICODE));
    verifie('18 : stock attendu 0 ou négatif : le seuil de 100, « pour un stock attendu de … »', ($out['z99'] ?? null) === '' && ($out['z100'] ?? null) === "100, pour un stock<br>attendu de{$nb}0"
        && ($out['m99'] ?? null) === '' && ($out['m100'] ?? null) === "100, pour un stock<br>attendu de{$nb}-2", json_encode($out, JSON_UNESCAPED_UNICODE));
    verifie('18 : une pièce entamée (0,25) : dix fois, strictement (2,5 non, 3 oui)', ($out['q2'] ?? null) === '' && ($out['q3'] ?? null) === "3, soit plus de dix fois<br>le stock attendu{$nb}(0,25)");
    verifie('18 : un nombre illisible, vide ou de neuf chiffres, un produit absent : le libellé d’avant', ($out['vide'] ?? 1) === '' && ($out['lettres'] ?? 1) === '' && ($out['neufChiffres'] ?? 1) === '' && ($out['sansProduit'] ?? 1) === '');
    verifie('18 : les deux seuils : 10 fois, 100 pièces', ($out['seuils'] ?? null) === [10, 100]);
    verifie('18 : le libellé change après la case cochée : elle se décoche, l’écran est rendu', ($out['decoche'] ?? null) === ['conf' => false, 'val' => '9999999', 'rendus' => 1]
        && ($out['apparait']['conf'] ?? null) === false && ($out['disparait']['conf'] ?? null) === false && ($out['seuilJamais']['conf'] ?? null) === false, json_encode($out));
    verifie('18 : sous le seuil avant et après : la case reste cochée, comme avant', ($out['garde'] ?? null) === ['conf' => true, 'val' => '7', 'rendus' => 0] && ($out['gardeJamais']['conf'] ?? null) === true
        && ($out['invalide'] ?? null) === ['conf' => true, 'val' => '7,', 'rendus' => 1], json_encode($out));
}
verifie('18 : la case de pageStock porte le libellé (ocre, .cai-att) ; la saisie passe par saisieCompte ; « Enregistrer » attend toujours la case',
    str_contains($pj, '<label class="cai-case${dit ? \' cai-att\' : \'\'}"><input type="checkbox" data-champ="sconf"${e.conf ? \' checked\' : \'\'}> ${dit ? `<span>${dit}</span>` : \'c’est le nombre compté\'}</label>')
    && str_contains($pj, "if (t.id === 'pdt-compte' && st.s.edit) { saisieCompte(val); return; }") && str_contains($pj, 'data-act="compte-ok"${e.conf && QTE.test(String(e.val).trim()) && !st.busy && magasinConnecte() ? \'\' : \' disabled\'}')
    && (bool) preg_match('/\.pdt \.pdt-compte \.cai-case\.cai-att \{ color: var\(--prize-ink\);/', $pc));
[$r, $code, $env] = ecrit('stock', ['id' => 11, 'compte' => '99999999', 'cle' => str_repeat('b', 20), 'attendu' => 12, 'attenduInit' => '2026-11-22', 'attenduMouvement' => '501']);
verifie('18 : le serveur ne change pas : sans `confirme`, rien n’est envoyé', $code === 400 && $env === [] && str_contains((string) ($r['error'] ?? ''), 'nombre compté'), json_encode([$code, $r, $env]));

echo "\n$ok ok, $ko KO\n";
exit($ko > 0 ? 1 : 0);
