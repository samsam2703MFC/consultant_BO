#!/usr/bin/env php
<?php
declare(strict_types=1);
ob_start(); // http_response_code() des écritures, sans en-têtes déjà partis

/**
 * Tests de la Production repris de TF Buddy (panel/src/production_tfb.php, 03/12/2026, module 5 du transfert) — sans
 * base, sans réseau.
 *
 *   php panel/bin/tests_production.php
 *
 * Les formes (quantité saisie, envoyée, la semaine, l'heure du magasin, le déballage), un produit du modèle (vide,
 * obligatoire, exceptions), le résumé, une ligne du rapprochement et son état, le rapprochement lu (un autre magasin :
 * rien), une vente à reprendre ; puis les écritures (modèle, validation du rapprochement, retour physique), avec un TF
 * Buddy en doublure (le compte du magasin : ce qui est envoyé, et à quel chemin) et sans ce compte (refus, rien n'est
 * envoyé).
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
    // Une écriture essayée avec le compte du cockpit est notée : elle ne doit jamais arriver (bloquant 3 de l'audit fonctionnel).
    public static function requete(string $m, string $p, ?array $b = null, int $t = 20): array { $GLOBALS['cockpit'][] = $m . ' ' . $p; return ['code' => 403, 'data' => ['description' => 'SHOP_TOKEN_REQUIRED'], 'erreur' => null]; }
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
/** La Clôture du cockpit (production_plan.php) : gardée ici, sans base. */
function gpEcrire(string $cle, array $v): void { $GLOBALS['gp'][$cle] = $v; }
$GLOBALS['cockpit'] = []; $GLOBALS['gp'] = [];

require __DIR__ . '/../src/clients_panel.php';
require __DIR__ . '/../src/achats.php';
require __DIR__ . '/../src/caisse.php';
require __DIR__ . '/../src/boutique_tfb.php';   // btqBonMagasin : le bon magasin, lu dans la charge du jeton
require __DIR__ . '/../src/production_tfb.php';
require __DIR__ . '/../src/production_flux.php';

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
    $r = ptfRoute('POST', '/dashboard/production/' . $action);
    return [$r, http_response_code(), $GLOBALS['envois']];
}
function lit(string $quoi, array $get): array
{
    $_GET = $get + ['shop' => '3']; http_response_code(200);
    return ptfRoute('GET', '/dashboard/production/' . $quoi);
}

echo "Les formes\n";
verifie('saisie : virgule acceptée', ptfSaisie('2,5') === [2.5, null]);
verifie('saisie : vide refusé', ptfSaisie('')[0] === null && ptfSaisie('')[1] === 'quantité manquante');
verifie('saisie : négatif refusé', ptfSaisie('-1')[0] === null);
verifie('saisie : cinq décimales refusées', ptfSaisie('1.23456')[0] === null);
verifie('saisie entière : décimale refusée', ptfSaisie('1.5', true)[0] === null && ptfSaisie('12', true) === [12.0, null]);
verifie('saisie : au-dessus du maximum', ptfSaisie('100000000', true, PTF_MAX)[1] === 'quantité trop grande');
verifie('envoi : sans zéros inutiles', ptfEnvoi(12.0) === '12' && ptfEnvoi(0.5) === '0.5' && ptfEnvoi(0.0) === '0' && ptfEnvoi(1.23456) === '1.2346');
verifie('semaine : du lundi au dimanche', ptfSemaine('2026-12-03') === ['2026-11-30', '2026-12-01', '2026-12-02', '2026-12-03', '2026-12-04', '2026-12-05', '2026-12-06']);
verifie('semaine : un dimanche reste dans sa semaine', ptfSemaine('2026-12-06')[0] === '2026-11-30');
verifie('heure du magasin : hiver UTC+1', ptfLocal('2026-12-03T13:32:00Z') === '14:32' && ptfLocal('2026-12-03 13:32:00', true) === '03/12/2026 à 14:32');
verifie('heure du magasin : été UTC+2', ptfLocal('2026-07-01T10:00:00Z') === '12:00');
verifie('heure illisible : null', ptfLocal('hier') === null && ptfLocal(null) === null);
verifie('déballage : deux fois', ptfObjet(['success' => true, 'data' => ['data' => ['lines' => []]]], 'lines') === ['lines' => []]);
verifie('déballage : une liste n’est pas un objet', ptfObjet(['data' => [['lines' => 1]]], 'lines') === null);

echo "Le modèle\n";
$evts = [['date' => '2026-12-06', 'nom' => 'Saint-Nicolas']];
$p = ptfProduit(['id_product' => 11, 'name' => 'Croissant', 'category_name' => 'Viennoiserie', 'weekdays' => [10, 12, null, 12, 14, 20, 22],
    'overrides' => ['2026-12-06' => 40, 'pas-une-date' => 3], 'revision' => 4, 'shelf_life_category' => 'ssl'], $evts);
verifie('jours, case vide : à compléter', $p['jours'] === [10, 12, null, 12, 14, 20, 22] && $p['aCompleter'] === true);
verifie('exception d’une date seulement', $p['exceptions'] === ['2026-12-06' => 40]);
verifie('révision, durée', $p['revision'] === 4 && $p['duree'] === 'SSL');
verifie('quantité d’un jour : l’exception l’emporte', ptfQuantiteDu($p, '2026-12-06', 6) === 40 && ptfQuantiteDu($p, '2026-12-05', 5) === 20);
$o = ptfProduit(['id_product' => 12, 'name' => 'Pain', 'weekdays' => [1, 1, 1, 1, 1, 1, 0], 'is_mandatory_assortment' => 1], []);
verifie('obligatoire à 0 un jour : à compléter', $o['obligatoire'] && $o['aCompleter'] && $o['categorie'] === 'sans catégorie');
$s = ptfProduit(['id_product' => 13, 'name' => 'Bûche', 'weekdays' => [0, 0, 0, 0, 0, 2, 2], 'is_seasonal' => true, 'shelf_life_category' => 'XXL'], []);
verifie('saisonnier complet, durée inconnue : null', $s['saison'] && !$s['aCompleter'] && $s['duree'] === null);
$sansJours = ptfProduit(['id_product' => 14, 'name' => 'Neuf'], []);
verifie('sans jours : tout vide, à compléter', $sansJours['jours'] === array_fill(0, 7, null) && $sansJours['aCompleter']);
$R = ptfResumeModele(['semaine' => ptfSemaine('2026-12-03'), 'produits' => [$p, $o, $s]]);
verifie('résumé : pièces par jour, exceptions comprises', $R['pieces'] === [11, 13, 1, 13, 15, 23, 42], json_encode($R['pieces']));
verifie('résumé : à compléter, obligatoires, saisonniers', $R['n'] === 3 && $R['aCompleter'] === 2 && $R['obligatoires'] === 1 && $R['saison'] === 1);
$m = ptfMesure(['average' => '11.5', 'suggested' => 11.6, 'observed_days' => 5, 'samples' => [['date' => '2026-11-26', 'quantity' => '12'], ['date' => 'x']]]);
verifie('mesure des six semaines', $m['moyenne'] === 11.5 && $m['propose'] === 12 && $m['vus'] === 5 && $m['attendus'] === 6 && count($m['echantillons']) === 1);

$GLOBALS['rep']['GET /panel/shops/3/production/weekly-template?date=2026-12-03'] = [200, ['data' => ['shop_id' => 3, 'batch_size' => 500,
    'events' => [['event_date' => '2026-12-06', 'name' => 'Saint-Nicolas', 'comparison_date' => '2025-12-06']],
    'products' => [['id_product' => 11, 'name' => 'Croissant', 'category_name' => 'Viennoiserie', 'weekdays' => [10, 12, null, 12, 14, 20, 22], 'revision' => 4],
        ['id_product' => 12, 'name' => 'Pain gris', 'category_name' => 'Boulangerie', 'weekdays' => [5, 5, 5, 5, 5, 5, 5], 'is_mandatory_assortment' => true, 'revision' => 1],
        ['id_product' => 0, 'name' => 'sans id']]]]];
$r = lit('modele', ['date' => '2026-12-03']);
verifie('modèle lu : deux produits, triés par catégorie', ($r['ok'] ?? false) && count($r['produits']) === 2 && $r['produits'][0]['nom'] === 'Pain gris', json_encode($r));
verifie('modèle lu : l’événement et son jour, le lot borné', $r['evenements'][0]['jour'] === 6 && $r['evenements'][0]['comparaison'] === '2025-12-06' && $r['lot'] === 50);
$GLOBALS['rep']['GET /panel/shops/3/production/weekly-template?date=2026-12-10'] = [200, ['data' => ['shop_id' => 9, 'products' => []]]];
$r = lit('modele', ['date' => '2026-12-10']);
verifie('modèle d’un autre magasin : rien', ($r['ok'] ?? null) === false && !isset($r['produits']));
$r = lit('suggestions', ['date' => '2026-12-03']);
verifie('propositions sans produit : 400', http_response_code() === 400);
$GLOBALS['rep']['GET /panel/shops/3/production/weekly-template/statistics?date=2026-12-03&products=11%2C12&mode=product'] = [200, ['products' => [
    ['id_product' => 11, 'weekdays' => ['1' => ['average' => 10, 'suggested' => 10], '7' => ['average' => 21.4, 'suggested' => 21.4]], 'events' => ['2026-12-06' => ['average' => 38, 'suggested' => 38]]],
    ['id_product' => 99, 'weekdays' => []]]]];
$r = lit('suggestions', ['date' => '2026-12-03', 'ids' => '11,12,abc']);
verifie('propositions : le produit demandé seulement, lundi → dimanche, l’événement', ($r['ok'] ?? false) && array_keys($r['produits']) === [11]
    && $r['produits']['11']['jours'][0]['propose'] === 10 && $r['produits']['11']['jours'][6]['propose'] === 21 && $r['produits']['11']['jours'][1] === null
    && $r['produits']['11']['evenements']['2026-12-06']['propose'] === 38, json_encode($r));

echo "Le rapprochement\n";
$L = ptfLigne(['product_id' => 21, 'name' => 'Croissant', 'opening_quantity' => '4', 'production_quantity' => '30', 'sold_quantity' => '28', 'expected_quantity' => '6',
    'counted_quantity' => '4', 'current_quantity' => '3', 'subsequent_quantity' => '-1', 'counted_at_utc' => '2026-12-03T18:05:00Z'], null);
verifie('écart : compté − attendu', $L['ecart'] === -2.0 && $L['etat'] === 'ecart' && $L['compteA'] === '19:05' && $L['apres'] === -1.0);
$L = ptfLigne(['product_id' => 22, 'expected_quantity' => '6', 'counted_quantity' => '6', 'current_quantity' => '6', 'difference' => '0'], null);
verifie('juste : ok, nom de repli', $L['etat'] === 'ok' && $L['nom'] === 'produit n° 22');
$L = ptfLigne(['product_id' => 23, 'expected_quantity' => '6', 'counted_quantity' => null, 'current_quantity' => '6'], null);
verifie('pas compté : données manquantes', $L['etat'] === 'manque');
$L = ptfLigne(['product_id' => 24, 'expected_quantity' => '6', 'counted_quantity' => '6', 'current_quantity' => '6', 'warnings' => ['unmapped_sale', ['code' => 'unmapped_sale'], 'zzz']], null);
verifie('vente non reliée : données manquantes, alertes dites une fois', $L['etat'] === 'manque' && count($L['alertes']) === 2 && in_array('vérification requise', $L['alertes'], true));
$L = ptfLigne(['product_id' => 25, 'expected_quantity' => '6', 'counted_quantity' => '2', 'current_quantity' => '2', 'requires_recount' => true, 'can_recount_now' => true],
    ['confirmed_quantity' => '5', 'reason' => 'plaque oubliée', 'adjustment_quantity' => '3']);
verifie('à recompter l’emporte, ce qui a été validé avant', $L['etat'] === 'recompter' && $L['peutRecompter'] && $L['confirmeAvant'] === 5.0 && $L['raisonAvant'] === 'plaque oubliée' && $L['ajustementAvant'] === 3.0);

$brut = ['success' => true, 'data' => ['data' => ['shop_id' => 3, 'date' => '2026-12-03', 'version' => 'v-41', 'status' => 'open', 'can_approve' => true,
    'today' => '2026-12-03', 'warnings' => ['empty_day', 'missing_opening'],
    'lines' => [['product_id' => 22, 'name' => 'Pain', 'expected_quantity' => '6', 'counted_quantity' => '6', 'current_quantity' => '6'],
        ['product_id' => 21, 'name' => 'Croissant', 'expected_quantity' => '6', 'counted_quantity' => '4', 'current_quantity' => '3', 'subsequent_quantity' => '-1'],
        ['product_id' => 25, 'name' => 'Ballon', 'expected_quantity' => '6', 'counted_quantity' => '2', 'current_quantity' => '2', 'requires_recount' => true, 'can_recount_now' => true]]]]];
[$R] = ptfRapprochementLu(3, '2026-12-03', $brut, ['code' => 200]);
verifie('déballé deux fois, version, validable', $R !== null && $R['version'] === 'v-41' && $R['peutValider'] && $R['statutTexte'] === 'à rapprocher');
verifie('trié : à recompter, écart, ok', array_column($R['lignes'], 'id') === [25, 21, 22], json_encode(array_column($R['lignes'], 'id')));
verifie('résumé', $R['resume'] === ['n' => 3, 'ecarts' => 1, 'manques' => 0, 'recompter' => 1, 'ok' => 1, 'actifs' => 0], json_encode($R['resume']));
verifie('alertes du jour sans « journée vide »', count($R['alertes']) === 1);
[$X] = ptfRapprochementLu(9, '2026-12-03', $brut, ['code' => 200]);
verifie('un autre magasin : rien', $X === null);
$hp = $brut; $hp['data']['data']['pilot_enabled'] = false;
[$X] = ptfRapprochementLu(3, '2026-12-03', $hp, ['code' => 200]);
verifie('hors pilote : ne se valide pas', $X['statut'] === 'disabled' && !$X['peutValider'] && $X['statutTexte'] === 'hors pilote');
$ap = $brut; $ap['data']['data']['status'] = 'approved'; $ap['data']['data']['approval'] = ['approved_by' => ['name' => 'Alex Martin'], 'approved_at' => '2026-12-03T19:10:00Z',
    'lines' => [['product_id' => 21, 'confirmed_quantity' => '4']]];
[$X] = ptfRapprochementLu(3, '2026-12-03', $ap, ['code' => 200]);
verifie('validé : par qui, quand, à l’heure du magasin', $X['statutTexte'] === 'validé' && $X['validation'] === ['par' => 'Alex Martin', 'le' => '03/12/2026 à 20:10']);

echo "Les ventes à reprendre\n";
$v = ptfVente(['sale_movement_id' => 88001, 'id_product' => 21, 'occurred_at' => '2026-12-03T10:15:00Z', 'issued_quantity' => '3', 'returned_quantity' => '1', 'remaining_quantity' => '2'], [21 => 'Croissant']);
verifie('une vente : id en texte, nom, heure, reste', $v === ['id' => '88001', 'produit' => 21, 'nom' => 'Croissant', 'heure' => '11:15', 'vendu' => 3.0, 'repris' => 1.0, 'reste' => 2.0], json_encode($v));
verifie('une vente sans id : rien', ptfVente(['sale_movement_id' => '0'], []) === null && ptfVente(['sale_movement_id' => 'x1'], []) === null);
$GLOBALS['rep']['GET /shops/3/production-reconciliation?date=2026-12-03'] = [200, $brut];
$GLOBALS['rep']['GET /panel/shops/3/production/physical-returns/sales?date=2026-12-03&limit=100'] = [200, ['data' => ['shop_id' => 3, 'next_cursor' => 'c2',
    'sales' => [['sale_movement_id' => '88001', 'id_product' => 21, 'remaining_quantity' => '2'], ['sale_movement_id' => '88002', 'id_product' => 11, 'remaining_quantity' => '1']]]]];
$r = lit('retours', ['date' => '2026-12-03']);
verifie('retours : le rapprochement et les ventes, la suite', ($r['ok'] ?? false) && count($r['lignes']) === 3 && count($r['ventes']) === 2 && $r['ventesSuite'] === 'c2', json_encode($r));
verifie('retours : un produit hors rapprochement prend le nom du modèle', $r['ventes'][1]['nom'] === 'Croissant' && $r['ventes'][0]['nom'] === 'Croissant');

echo "Lot 4 : le confort du rapprochement (04/12/2026)\n";
$L = ptfLigne(['product_id' => 21, 'name' => 'Croissant', 'sku' => 'CRO-01', 'expected_quantity' => '6', 'counted_quantity' => '6', 'current_quantity' => '6', 'sold_quantity' => '28',
    'counted_at_utc' => '2026-12-03T18:05:00Z', 'kitchen_counted_at_utc' => '2026-12-03T17:31:00Z'], null);
verifie('le sku, l’activité, l’heure du comptage en cuisine d’abord', $L['sku'] === 'CRO-01' && $L['activite'] === true && $L['compteA'] === '18:31', json_encode([$L['sku'], $L['activite'], $L['compteA']]));
$L = ptfLigne(['product_id' => 22, 'expected_quantity' => '0', 'counted_quantity' => '0', 'current_quantity' => '0', 'production_quantity' => '0', 'sold_quantity' => '0.00001', 'sku' => ''], null);
verifie('sans production ni vente : pas d’activité, pas de sku', $L['activite'] === false && $L['sku'] === null);
$L = ptfLigne(['product_id' => 23, 'expected_quantity' => '0', 'counted_quantity' => '0', 'current_quantity' => '0', 'warnings' => ['unmapped_portion']], null);
verifie('une portion non reliée : de l’activité', $L['activite'] === true);
$L = ptfLigne(['product_id' => 24, 'expected_quantity' => '0', 'counted_quantity' => '0', 'refunded_quantity' => '-1', 'sku' => str_repeat('x', 60)], null);
verifie('un remboursement : de l’activité ; le sku coupé à 40', $L['activite'] === true && mb_strlen($L['sku']) === 40);
$GLOBALS['rep']['GET /panel/shops/3/production/physical-returns/sales?date=2026-12-03&limit=100&cursor=c2'] = [200, ['data' => ['shop_id' => 3, 'next_cursor' => 'c3/+=',
    'sales' => [['sale_movement_id' => '88101', 'id_product' => 21, 'remaining_quantity' => '1']]]]];
$r = lit('ventes', ['date' => '2026-12-03', 'curseur' => 'c2']);
verifie('ventes suivantes : la page du curseur, la suite', ($r['ok'] ?? false) && count($r['ventes']) === 1 && $r['ventes'][0]['id'] === '88101' && $r['ventes'][0]['nom'] === 'Croissant' && $r['suite'] === 'c3/+=', json_encode($r));
$r = lit('ventes', ['date' => '2026-12-03', 'curseur' => 'c2&shop=4']);
verifie('ventes suivantes : un curseur douteux est refusé avant l’appel', http_response_code() === 400 && empty($r['ok']));
$r = lit('ventes', ['date' => '2026-12-03']);
verifie('ventes suivantes : sans curseur, 400', http_response_code() === 400);
$GLOBALS['rep']['GET /panel/shops/3/production/physical-returns/sales?date=2026-12-03&limit=100&cursor=c9'] = [200, ['data' => ['shop_id' => 4, 'next_cursor' => null, 'sales' => [['sale_movement_id' => '1', 'id_product' => 21]]]]];
$r = lit('ventes', ['date' => '2026-12-03', 'curseur' => 'c9']);
verifie('ventes suivantes d’un autre magasin : rien', empty($r['ok']) && !str_contains(json_encode($r), '"1"'), json_encode($r));
$GLOBALS['rep']['GET /panel/shops/3/production/physical-returns/sales?date=2026-12-03&limit=100&cursor=c8'] = [200, ['data' => ['shop_id' => 3, 'next_cursor' => 'a b', 'sales' => []]]];
$r = lit('ventes', ['date' => '2026-12-03', 'curseur' => 'c8']);
verifie('ventes suivantes : un curseur de TF Buddy douteux n’est pas rendu', ($r['ok'] ?? false) && $r['suite'] === null);

echo "Écrire le modèle\n";
$sept = [10, 12, 12, 12, 14, 20, 22];
$GLOBALS['rep']['PUT /panel/shops/3/production/weekly-template/products/11'] = [200, ['success' => true, 'data' => ['revision' => 5]]];
[$r, $code, $env] = ecrit('modele', ['date' => '2026-12-03', 'id' => 11, 'revision' => 4, 'jours' => $sept, 'exceptions' => ['2026-12-06' => '40']]);
verifie('enregistré : la révision suivante', $code === 200 && ($r['ok'] ?? false) && $r['revision'] === 5, json_encode([$code, $r]));
verifie('envoyé : la révision lue, les sept jours, l’exception', $env === [['PUT /panel/shops/3/production/weekly-template/products/11',
    ['expected_revision' => 4, 'weekdays' => $sept, 'overrides' => [['date' => '2026-12-06', 'quantity' => 40]]]]], json_encode($env));
// E16 (audit du 04/12/2026) : un jour vide n'est jamais envoyé à null ; il prend la proposition de TF Buddy
// (weekly-template/statistics, weekdays[1..7].suggested), au moins 1 pour un obligatoire ; sans proposition, 422.
$GLOBALS['rep']['GET /panel/shops/3/production/weekly-template/statistics?date=2026-12-03&products=11&mode=product'] = [200, ['success' => true, 'data' => ['products' => [
    ['id_product' => 11, 'weekdays' => ['1' => ['average' => 9, 'suggested' => 9], '2' => ['average' => 11.4, 'suggested' => 11.4], '3' => ['average' => 13, 'suggested' => 13]]]]]]];
[$r, $code, $env] = ecrit('modele', ['date' => '2026-12-03', 'id' => 11, 'revision' => 4, 'jours' => [10, '', null, 12, 14, 20, 22]]);
verifie('E16 : une case vide prend la proposition de TF Buddy, jamais null', $code === 200 && $env[0][1]['weekdays'] === [10, 11, 13, 12, 14, 20, 22] && $env[0][1]['overrides'] === [], json_encode([$code, $r, $env]));
[$r, $code, $env] = ecrit('modele', ['date' => '2026-12-03', 'id' => 11, 'revision' => 4, 'jours' => [10, 12, 12, 12, 14, 20, null]]);
verifie('E16 : sans proposition pour un jour, 422 qui le nomme, rien n’est envoyé', $code === 422 && $env === [] && ($r['jours'] ?? null) === ['dimanche'], json_encode([$code, $r]));
$GLOBALS['rep']['GET /panel/shops/3/production/weekly-template/statistics?date=2026-12-03&products=12&mode=product'] = [200, ['products' => [
    ['id_product' => 12, 'weekdays' => ['1' => ['suggested' => 0]]]]]];
$GLOBALS['rep']['PUT /panel/shops/3/production/weekly-template/products/12'] = [200, ['success' => true, 'data' => ['revision' => 2]]];
[$r, $code, $env] = ecrit('modele', ['date' => '2026-12-03', 'id' => 12, 'revision' => 1, 'jours' => [null, 5, 5, 5, 5, 5, 5]]);
verifie('E16 : un obligatoire prend au moins 1 pièce de la proposition', $code === 200 && $env[0][1]['weekdays'] === [1, 5, 5, 5, 5, 5, 5], json_encode([$code, $r, $env]));
unset($GLOBALS['rep']['GET /panel/shops/3/production/weekly-template/statistics?date=2026-12-03&products=11&mode=product']);
[$r, $code, $env] = ecrit('modele', ['date' => '2026-12-03', 'id' => 11, 'revision' => 4, 'jours' => [10, null, 12, 12, 14, 20, 22]]);
verifie('E16 : la proposition illisible, rien n’est envoyé', $code >= 400 && $env === [], json_encode([$code, $r]));
[$r, $code, $env] = ecrit('modele', ['date' => '2026-12-03', 'id' => 11, 'revision' => 4, 'jours' => $sept, 'exceptions' => ['2026-12-05' => '30']]);
verifie('exception hors des jours d’événement : refusée', $code === 400 && $env === []);
[$r, $code, $env] = ecrit('modele', ['date' => '2026-12-03', 'id' => 11, 'revision' => 4, 'jours' => [1, 2, 3]]);
verifie('pas sept jours : refusé', $code === 400 && $env === []);
[$r, $code, $env] = ecrit('modele', ['date' => '2026-12-03', 'id' => 11, 'revision' => 4, 'jours' => [1, 2, 3, 4, 5, 6, '1.5']]);
verifie('une demi-pièce : refusée, le jour dit', $code === 400 && $env === [] && str_starts_with($r['error'], 'dimanche'));
[$r, $code, $env] = ecrit('modele', ['date' => '2026-12-03', 'id' => 11, 'jours' => $sept]);
verifie('sans révision : refusé', $code === 400 && $env === []);
[$r, $code, $env] = ecrit('modele', ['date' => '2026-12-03', 'id' => 12, 'revision' => 1, 'jours' => [5, 5, 5, 5, 5, 5, 0]]);
verifie('obligatoire à 0 : refusé avant TF Buddy', $code === 400 && $env === [] && str_contains($r['error'], 'obligatoire'));
[$r, $code, $env] = ecrit('modele', ['date' => '2026-12-03', 'id' => 12, 'revision' => 1, 'jours' => [5, 5, 5, 5, 5, 5, 5], 'exceptions' => ['2026-12-06' => '0']]);
verifie('obligatoire à 0 un jour d’événement : refusé', $code === 400 && $env === []);
[$r, $code, $env] = ecrit('modele', ['date' => '2026-12-03', 'id' => 77, 'revision' => 1, 'jours' => $sept]);
verifie('produit hors du modèle : 404, rien n’est envoyé', $code === 404 && $env === []);
$GLOBALS['rep']['PUT /panel/shops/3/production/weekly-template/products/11'] = [409, ['description' => 'REVISION_CONFLICT']];
[$r, $code, $env] = ecrit('modele', ['date' => '2026-12-03', 'id' => 11, 'revision' => 3, 'jours' => $sept]);
verifie('changé depuis la lecture : 409, à relire', $code === 409 && !empty($r['relire']) && count($env) === 1, json_encode([$code, $r]));
$GLOBALS['rep']['PUT /panel/shops/3/production/weekly-template/products/11'] = [422, ['description' => 'PRODUCTION_MANDATORY_MINIMUM']];
[$r, $code] = ecrit('modele', ['date' => '2026-12-03', 'id' => 11, 'revision' => 4, 'jours' => $sept]);
verifie('minimum obligatoire de TF Buddy : 422, dit en français', $code === 422 && str_contains($r['error'], 'au moins 1 pièce'));
[$r, $code, $env] = ecrit('modele', ['id' => 11, 'revision' => 4, 'jours' => $sept]);
verifie('sans date : refusé', $code === 400 && $env === []);

echo "Valider le rapprochement\n";
$cle = 'prod-2026-12-03-abcdef';
$tout = [['id' => 21, 'confirme' => '4'], ['id' => 22, 'confirme' => '6'], ['id' => 25, 'confirme' => '5', 'recompte' => 1, 'raison' => 'plaque oubliée en chambre froide']];
[$r, $code, $env] = ecrit('approuver', ['date' => '2026-12-03', 'cle' => $cle, 'version' => 'v-41', 'lignes' => $tout]);
verifie('validé', $code === 200 && ($r['ok'] ?? false) && $r['n'] === 3, json_encode([$code, $r]));
verifie('envoyé : la date, la version lue, la clé, chaque ligne', $env === [['POST /shops/3/production-reconciliation/approve', ['date' => '2026-12-03', 'version' => 'v-41', 'request_id' => $cle,
    'lines' => [['product_id' => 25, 'confirmed_quantity' => '5', 'reason' => 'plaque oubliée en chambre froide', 'recounted_now' => true],
        ['product_id' => 21, 'confirmed_quantity' => '4'], ['product_id' => 22, 'confirmed_quantity' => '6']]]]], json_encode($env));
[$r, $code, $env] = ecrit('approuver', ['date' => '2026-12-03', 'cle' => $cle, 'version' => 'v-40', 'lignes' => $tout]);
verifie('une autre version : 409, rien n’est envoyé', $code === 409 && !empty($r['relire']) && $env === []);
[$r, $code, $env] = ecrit('approuver', ['date' => '2026-12-03', 'cle' => $cle, 'version' => 'v-41', 'lignes' => array_slice($tout, 0, 2)]);
verifie('une ligne manque : refusé', $code === 400 && $env === [] && str_contains($r['error'], 'Ballon'));
[$r, $code, $env] = ecrit('approuver', ['date' => '2026-12-03', 'cle' => $cle, 'version' => 'v-41', 'lignes' => [$tout[0], $tout[1], ['id' => 25, 'confirme' => '5']]]);
verifie('à recompter sans la case : refusé', $code === 400 && $env === []);
[$r, $code, $env] = ecrit('approuver', ['date' => '2026-12-03', 'cle' => $cle, 'version' => 'v-41', 'lignes' => [$tout[0], $tout[1], ['id' => 25, 'confirme' => '5', 'recompte' => 1, 'raison' => ' ']]]);
verifie('recompté sans raison : refusé', $code === 400 && $env === []);
[$r, $code, $env] = ecrit('approuver', ['date' => '2026-12-03', 'cle' => $cle, 'version' => 'v-41', 'lignes' => [['id' => 21, 'confirme' => '0'], $tout[1], $tout[2]]]);
verifie('un stock qui deviendrait négatif : refusé', $code === 400 && $env === [] && str_contains($r['error'], 'négatif'));
[$r, $code, $env] = ecrit('approuver', ['date' => '2026-12-03', 'cle' => $cle, 'version' => 'v-41', 'lignes' => array_merge($tout, [['id' => 99, 'confirme' => '1']])]);
verifie('un produit d’ailleurs : 404, rien n’est envoyé', $code === 404 && $env === []);
[$r, $code, $env] = ecrit('approuver', ['date' => '2026-12-03', 'cle' => 'court', 'version' => 'v-41', 'lignes' => $tout]);
verifie('sans clé : refusé', $code === 400 && $env === []);
$GLOBALS['rep']['GET /shops/3/production-reconciliation?date=2026-12-02'] = [200, ['data' => array_merge($brut['data']['data'], ['date' => '2026-12-02', 'can_approve' => false])]];
[$r, $code, $env] = ecrit('approuver', ['date' => '2026-12-02', 'cle' => $cle, 'version' => 'v-41', 'lignes' => $tout]);
verifie('TF Buddy ne laisse pas valider : 403, rien n’est envoyé', $code === 403 && $env === []);
$GLOBALS['rep']['POST /shops/3/production-reconciliation/approve'] = [409, ['description' => 'VERSION_CONFLICT']];
[$r, $code, $env] = ecrit('approuver', ['date' => '2026-12-03', 'cle' => $cle, 'version' => 'v-41', 'lignes' => $tout]);
verifie('refusé par TF Buddy (409) : à relire', $code === 409 && !empty($r['relire']) && count($env) === 1);

echo "Reprendre un retour\n";
$GLOBALS['rep']['GET /panel/shops/3/production/tracking/workspace?date=2026-12-03'] = [200, ['data' => ['shop_id' => 3,
    'tracking' => ['day_revision' => 17, 'lines' => [['id_product' => 21, 'name' => 'Croissant', 'initialized' => true, 'current_stock' => '3.0000', 'last_movement_id' => 9041],
        ['id_product' => 11, 'name' => 'Brioche', 'initialized' => false, 'current_stock' => null]]],
    'physical_return_sales' => ['sales' => [['sale_movement_id' => '88001', 'id_product' => 21, 'remaining_quantity' => '2'], ['sale_movement_id' => '88002', 'id_product' => 11, 'remaining_quantity' => '1']]]]]];
$GLOBALS['rep']['POST /panel/shops/3/production/physical-returns'] = [200, ['success' => true, 'data' => ['inventory' => ['stock_after' => '5.0000']]]];
$ret = ['date' => '2026-12-03', 'cle' => $cle, 'vente' => '88001', 'quantite' => '2', 'sort' => 'revendable', 'raison' => 'emballage intact'];
[$r, $code, $env] = ecrit('retour', $ret);
verifie('repris : le stock après', $code === 200 && ($r['ok'] ?? false) && $r['stock'] === 5.0 && $r['nom'] === 'Croissant', json_encode([$code, $r]));
verifie('envoyé : la révision du jour, le stock et le dernier mouvement lus', $env === [['POST /panel/shops/3/production/physical-returns', ['request_id' => $cle, 'date' => '2026-12-03',
    'expected_day_revision' => 17, 'sale_movement_id' => '88001', 'quantity' => '2', 'disposition' => 'resalable', 'reason' => 'emballage intact',
    'expected_stock' => '3.0000', 'expected_last_movement_id' => 9041]]], json_encode($env));
[$r, $code, $env] = ecrit('retour', ['sort' => 'jete', 'quantite' => '1,5'] + $ret);
verifie('jeté, une demi-quantité : discarded', $code === 200 && $env[0][1]['disposition'] === 'discarded' && $env[0][1]['quantity'] === '1.5');
[$r, $code, $env] = ecrit('retour', ['quantite' => '3'] + $ret);
verifie('plus que le reste de la vente : refusé', $code === 400 && $env === [] && str_contains($r['error'], 'au plus 2'));
[$r, $code, $env] = ecrit('retour', ['quantite' => '0'] + $ret);
verifie('zéro : refusé', $code === 400 && $env === []);
[$r, $code, $env] = ecrit('retour', ['raison' => ''] + $ret);
verifie('sans raison : refusé', $code === 400 && $env === []);
[$r, $code, $env] = ecrit('retour', ['sort' => 'perdu'] + $ret);
verifie('ni revendable ni jeté : refusé', $code === 400 && $env === []);
[$r, $code, $env] = ecrit('retour', ['vente' => '88002', 'quantite' => '1'] + $ret);
verifie('stock pas encore compté : 409, rien n’est envoyé', $code === 409 && $env === []);
[$r, $code, $env] = ecrit('retour', ['vente' => '88999'] + $ret);
verifie('une vente qui n’est pas à reprendre : 404', $code === 404 && $env === []);
// Lot 4 : une vente au-delà de la première page, relue au curseur de TF Buddy.
$GLOBALS['rep']['GET /panel/shops/3/production/tracking/workspace?date=2026-12-03'][1]['data']['physical_return_sales']['next_cursor'] = 'p2';
$GLOBALS['rep']['GET /panel/shops/3/production/physical-returns/sales?date=2026-12-03&limit=100&cursor=p2'] = [200, ['data' => ['shop_id' => 3, 'next_cursor' => null,
    'sales' => [['sale_movement_id' => '88150', 'id_product' => 21, 'remaining_quantity' => '1']]]]];
[$r, $code, $env] = ecrit('retour', ['vente' => '88150', 'quantite' => '1'] + $ret);
verifie('une vente de la page 2 : trouvée, reprise', $code === 200 && ($r['ok'] ?? false) && $env[0][1]['sale_movement_id'] === '88150', json_encode([$code, $r]));
$GLOBALS['rep']['GET /panel/shops/3/production/physical-returns/sales?date=2026-12-03&limit=100&cursor=p2'][1]['data']['shop_id'] = 4;
[$r, $code, $env] = ecrit('retour', ['vente' => '88150', 'quantite' => '1'] + $ret);
verifie('la page 2 d’un autre magasin : la vente n’est pas reprise', $code === 404 && $env === []);
unset($GLOBALS['rep']['GET /panel/shops/3/production/tracking/workspace?date=2026-12-03'][1]['data']['physical_return_sales']['next_cursor']);

echo "Sans le compte du magasin\n";
$GLOBALS['jeton'] = null;
[$r, $code, $env] = ecrit('modele', ['date' => '2026-12-03', 'id' => 11, 'revision' => 4, 'jours' => $sept]);
verifie('modèle : refusé, rien n’est envoyé', $code === 403 && $env === [], json_encode([$code, $r]));
[$r, $code, $env] = ecrit('approuver', ['date' => '2026-12-03', 'cle' => $cle, 'version' => 'v-41', 'lignes' => $tout]);
verifie('validation : refusée', $code === 403 && $env === []);
[$r, $code, $env] = ecrit('retour', $ret);
verifie('retour : refusé', $code === 403 && $env === []);
$GLOBALS['jeton'] = 'j';
[$r, $code] = ecrit('inconnue', ['date' => '2026-12-03']);
verifie('action inconnue : 404', $code === 404);
verifie('hors de la production : rien', ptfRoute('GET', '/dashboard/produits/tarifs') === null);

echo "Le Modèle alimente le Plan (doublon 3)\n";
$base = ['produits' => [
    11 => ['nom' => 'Croissant', 'catId' => 1, 'cat' => 'Viennoiserie', 'catCle' => 'c1', 'groupe' => '', 'h' => [7 => 6.0, 8 => 3.0, 9 => 1.0], 'moy' => []],
    12 => ['nom' => 'Pain gris', 'catId' => 2, 'cat' => 'Boulangerie', 'catCle' => 'c2', 'groupe' => '', 'h' => [8 => 2.0, 17 => 2.0], 'moy' => []],
    13 => ['nom' => 'Éclair', 'catId' => 3, 'cat' => 'Pâtisserie', 'catCle' => 'c3', 'groupe' => '', 'h' => [14 => 4.0], 'moy' => []],
    14 => ['nom' => 'Chausson', 'catId' => 1, 'cat' => 'Viennoiserie', 'catCle' => 'c1', 'groupe' => '', 'h' => [], 'moy' => []]]];
$cat = static fn (int $pid) => $pid === 15 ? ['nom' => 'Bûche', 'catId' => 3, 'cat' => 'Pâtisserie', 'catCle' => 'c3', 'groupe' => ''] : null;
$B = pfAvecModele($base, [11 => 20, 12 => 0, 14 => 10, 15 => 8, 16 => 5], 1.25, $cat);
verifie('modèle : sa quantité répartie comme le produit se vend, sécurité retirée', $B['produits'][11]['h'] === [7 => 9.6, 8 => 4.8, 9 => 1.6] && $B['produits'][11]['modele'] === 20, json_encode($B['produits'][11]['h']));
verifie('modèle à 0 : le produit n’est plus prévu ce jour', array_sum($B['produits'][12]['h']) == 0 && $B['produits'][12]['modele'] === 0);
verifie('sans vente propre : comme sa catégorie', abs(array_sum($B['produits'][14]['h']) - 8.0) < 0.01 && array_keys($B['produits'][14]['h']) === [7, 8, 9]);
verifie('absent de la base : ajouté du catalogue, comme sa catégorie', ($B['produits'][15]['nom'] ?? '') === 'Bûche' && array_keys($B['produits'][15]['h']) === [14] && $B['produits'][15]['modele'] === 8);
verifie('inconnu du catalogue : écarté', !isset($B['produits'][16]));
verifie('hors modèle : la moyenne reste', $B['produits'][13]['h'] === [14 => 4.0] && !isset($B['produits'][13]['modele']));
verifie('le nombre de produits du modèle', $B['modele'] === ['produits' => 4]);
verifie('unité : la pièce, pas le kilo', pfUnitePiece(null) && pfUnitePiece('pcs') && pfUnitePiece('Pièces') && !pfUnitePiece('kg'));

echo "La Clôture vers les Retours de TF Buddy (doublon 3)\n";
unset($GLOBALS['rep']['POST /shops/3/production-reconciliation/approve']);
$GLOBALS['rep']['GET /shops/3/production-reconciliation?date=2026-12-03'] = [200, $brut];
$clo = ['21' => ['compte' => 5], '22' => ['compte' => 6], '25' => ['compte' => 2]];
$GLOBALS['envois'] = [];
$t = pfVersRetours(3, '2026-12-03', $clo);
verifie('à recompter : rien n’est validé, c’est dit', $t['etat'] === 'incomplet' && $t['manque'] === ['Ballon'] && $GLOBALS['envois'] === [] && str_contains($t['texte'], 'Retours'), json_encode($t));
$sansRe = $brut; $sansRe['data']['data']['lines'][2]['requires_recount'] = false;
$GLOBALS['rep']['GET /shops/3/production-reconciliation?date=2026-12-03'] = [200, $sansRe];
$GLOBALS['envois'] = [];
$t = pfVersRetours(3, '2026-12-03', $clo);
$e = $GLOBALS['envois'][0] ?? null;
verifie('complet : validé une fois, avec la version lue', $t['etat'] === 'valide' && $t['n'] === 3 && count($GLOBALS['envois']) === 1 && $e[0] === 'POST /shops/3/production-reconciliation/approve' && $e[1]['version'] === 'v-41' && $e[1]['date'] === '2026-12-03', json_encode([$t, $GLOBALS['envois']]));
$q = array_column($e[1]['lines'] ?? [], 'confirmed_quantity', 'product_id');
verifie('le comptage de la clôture fait foi (Croissant 5, pas 4)', $q === [25 => '2', 21 => '5', 22 => '6'], json_encode($q));
verifie('clé d’opération stable pour une version', $e[1]['request_id'] === 'clot-3-20261203-' . substr(sha1('v-41'), 0, 12));
$GLOBALS['envois'] = [];
$t = pfVersRetours(3, '2026-12-03', ['21' => ['compte' => 0], '22' => ['compte' => 6], '25' => ['compte' => 2]]);
verifie('un stock qui deviendrait négatif : rien n’est validé', $t['etat'] === 'incomplet' && $t['manque'] === ['Croissant'] && $GLOBALS['envois'] === [], json_encode($t));
$GLOBALS['envois'] = [];
$t = pfVersRetours(3, '2026-12-03', []);
verifie('sans comptage de la clôture : ceux de TF Buddy', $t['etat'] === 'valide' && array_column($GLOBALS['envois'][0][1]['lines'], 'confirmed_quantity', 'product_id')[21] === '4');
$GLOBALS['rep']['POST /shops/3/production-reconciliation/approve'] = [409, ['description' => 'VERSION_CONFLICT']];
$t = pfVersRetours(3, '2026-12-03', $clo);
verifie('TF Buddy refuse : erreur dite, Retours', $t['etat'] === 'erreur' && str_contains($t['texte'], '409'));
// Bloquant 3 de l'audit fonctionnel (part 5) : le compte du magasin seul. Un refus du magasin (401, 403) n'est plus rejoué
// avec les comptes du cockpit, consultant puis admin ; sans réponse, l'issue est incertaine et rien n'est renvoyé.
foreach ([401 => ['status' => 401, 'error' => 'INVALID_TOKEN'], 403 => ['status' => 'error', 'description' => 'FORBIDDEN']] as $c => $corps) {
    $GLOBALS['rep']['POST /shops/3/production-reconciliation/approve'] = [$c, $corps];
    $GLOBALS['envois'] = []; $GLOBALS['cockpit'] = []; http_response_code(200);
    $t = pfVersRetours(3, '2026-12-03', $clo);
    verifie("refusé au compte du magasin ($c) : dit, jamais rejoué avec le compte du cockpit", $t['etat'] === 'refus' && count($GLOBALS['envois']) === 1 && $GLOBALS['cockpit'] === []
        && str_contains($t['texte'], 'pas validé') && http_response_code() === 200, json_encode([$t, $GLOBALS['envois'], $GLOBALS['cockpit']]));
}
$GLOBALS['rep']['POST /shops/3/production-reconciliation/approve'] = [401, ['status' => 401, 'error' => 'INVALID_TOKEN']];
verifie('la session du magasin expirée est dite', str_contains(pfVersRetours(3, '2026-12-03', $clo)['texte'], 'expiré'));
$GLOBALS['rep']['POST /shops/3/production-reconciliation/approve'] = [0, null];
$GLOBALS['envois'] = []; $GLOBALS['cockpit'] = [];
$t = pfVersRetours(3, '2026-12-03', $clo);
verifie('sans réponse : issue incertaine, envoyé une fois, rien de rejoué', $t['etat'] === 'incertain' && count($GLOBALS['envois']) === 1 && $GLOBALS['cockpit'] === [] && str_contains($t['texte'], 'incertaine'), json_encode($t));
$GLOBALS['shopJeton'] = 9; $GLOBALS['envois'] = []; http_response_code(200);
$t = pfVersRetours(3, '2026-12-03', $clo);
verifie('le compte d’un autre magasin : dit, et le 403 du contrôle ne reste pas', $t['etat'] === 'refus' && str_contains($t['texte'], 'autre magasin') && http_response_code() === 200 && $GLOBALS['envois'] === [], json_encode($t));
unset($GLOBALS['shopJeton']);
unset($GLOBALS['rep']['POST /shops/3/production-reconciliation/approve']);
$GLOBALS['rep']['GET /shops/3/production-reconciliation?date=2026-12-03'] = [200, $ap];
$GLOBALS['envois'] = [];
verifie('déjà validé : rien n’est renvoyé', pfVersRetours(3, '2026-12-03', $clo)['etat'] === 'deja' && $GLOBALS['envois'] === []);
$GLOBALS['rep']['GET /shops/3/production-reconciliation?date=2026-12-03'] = [200, $hp];
verifie('hors pilote : rien', pfVersRetours(3, '2026-12-03', $clo)['etat'] === 'hors' && $GLOBALS['envois'] === []);
$GLOBALS['shopJeton'] = 9;
$GLOBALS['rep']['GET /shops/3/production-reconciliation?date=2026-12-03'] = [200, $sansRe];
verifie('le compte d’un autre magasin : refusé, rien n’est lu ni envoyé', pfVersRetours(3, '2026-12-03', $clo)['etat'] === 'refus' && $GLOBALS['envois'] === []);
verifie('le compte d’un autre magasin : pas de Modèle', pfModele(3, '2026-12-02') === null);
unset($GLOBALS['shopJeton']);
$GLOBALS['jeton'] = null;
verifie('sans le compte du magasin : rien, c’est dit', pfVersRetours(3, '2026-12-03', $clo)['etat'] === 'sans' && $GLOBALS['envois'] === []);
verifie('sans le compte du magasin : pas de Modèle', pfModele(3, '2026-12-04') === null);
$GLOBALS['jeton'] = 'j';
$Mo = pfModele(3, '2026-12-03');
verifie('le Modèle du jour : les quantités du jeudi', $Mo !== null && $Mo['q'] == [11 => 12, 12 => 5] && $Mo['produits'] === 2, json_encode($Mo));


echo "Le registre de production du jour (audit du 04/12/2026)\n";
// La forme du suivi de TF Buddy (shop-production-workspace.js : readiness, tracking, plans, events).
$suivi = static fn (array $plus = []) => [200, ['success' => true, 'data' => array_replace_recursive(['shop_id' => 3,
    'readiness' => ['state' => 'ACTIVE', 'ledger_active' => true, 'blockers' => []],
    'tracking' => ['today' => '2026-12-03', 'day_status' => 'open', 'day_revision' => 7, 'lines' => [
        ['id_product' => 21, 'name' => 'Croissant', 'initialized' => true, 'current_stock' => '6.0000', 'last_movement_id' => 901],
        ['id_product' => 22, 'name' => 'Pain gris', 'initialized' => true, 'current_stock' => '3', 'last_movement_id' => 902],
        ['id_product' => 23, 'name' => 'Cramique', 'initialized' => false, 'current_stock' => null]]],
    'plans' => ['id' => 'p1', 'revision' => 4, 'cycles' => [
        ['id_cycle' => 'c1', 'name' => 'Matin', 'start_at' => '2026-12-03T05:00:00Z', 'end_at' => '2026-12-03T07:00:00Z', 'lines' => [
            ['id_cycle_line' => 'l1', 'id_product' => 21, 'planned_quantity' => '20', 'produced_quantity' => '12', 'remaining_quantity' => '8'],
            ['id_cycle_line' => 'l2', 'id_product' => 22, 'planned_quantity' => '6', 'produced_quantity' => '6', 'remaining_quantity' => '0']]],
        ['id_cycle' => 'c2', 'name' => 'Midi', 'lines' => [['id_cycle_line' => 'l3', 'id_product' => 23, 'planned_quantity' => '4', 'produced_quantity' => '0', 'remaining_quantity' => '4']]]],
        'receipts' => [['id' => '61001', 'id_product' => 21, 'id_cycle_line' => 'l1', 'quantity' => '12', 'corrected_quantity' => null, 'received_at' => '2026-12-03T06:10:00Z',
            'later_count_boundary' => ['id_count' => null, 'count_movement_id' => 950, 'counted_at' => '2026-12-03T09:00:00Z']]],
        'unallocated_receipts' => [['id' => '61002', 'id_product' => 21, 'quantity' => '4', 'received_at' => '2026-12-03T08:00:00Z']]],
    'events' => ['events' => [['id' => 77001, 'id_product' => 21, 'source_type' => 'sale', 'state' => 'FAILED', 'quantity' => '2', 'occurred_at' => '2026-12-03T09:30:00Z'],
        ['id' => 77002, 'id_product' => 22, 'source_type' => 'refund', 'state' => 'RECONCILIATION_REQUIRED', 'quantity' => '1']], 'next_cursor' => '77002']], $plus)]];
$GLOBALS['rep']['GET /panel/shops/3/production/tracking/workspace?date=2026-12-03'] = $suivi();
$r = lit('registre', ['date' => '2026-12-03']);
verifie('registre lu : cuissons, réceptions, à affecter, journal', ($r['ok'] ?? false) && $r['actif'] && $r['peutEcrire'] && count($r['cuissons']) === 2 && $r['cuissons'][0]['reste'] === 8.0
    && $r['receptions'][0]['cuisson'] === 'Matin' && $r['aAffecter'][0]['choix'] === [['ligne' => 'l1', 'nom' => 'Matin']] && $r['evenements'][0]['aTraiter'] && $r['suite'] === '77002', json_encode($r));
verifie('registre lu : la borne d’un comptage (ancien : count_movement_id), le produit pas compté', $r['receptions'][0]['borne']['champ'] === 'count_movement_id' && $r['cuissons'][1]['lignes'][0]['compte'] === false);
verifie('registre lu : liste blanche (ni stock en direct ni dernier mouvement)', !str_contains(json_encode($r), 'last_movement') && !str_contains(json_encode($r), 'current_stock'));
$GLOBALS['rep']['GET /panel/shops/3/production/tracking/workspace?date=2026-12-02'] = $suivi();
$r = lit('registre', ['date' => '2026-12-02']);
verifie('un autre jour : lu, rien ne s’enregistre, c’est dit', ($r['ok'] ?? false) && !$r['peutEcrire'] && str_contains((string) $r['pourquoi'], 'aujourd’hui'));

$cle = 'reg-' . str_repeat('b', 20);
[$r, $code, $env] = ecrit('reception', ['date' => '2026-12-03', 'cle' => $cle, 'cuisson' => 'c1']);
$c = $env[0][1] ?? [];
verifie('réception d’une cuisson : receipts/cycle, le reste seulement, révisions et stock lus', $code === 200 && ($r['ok'] ?? false) && ($env[0][0] ?? '') === 'POST /panel/shops/3/production/receipts/cycle'
    && $c['request_id'] === $cle && $c['id_plan'] === 'p1' && $c['id_cycle'] === 'c1' && $c['expected_revision'] === 4 && $c['expected_day_revision'] === 7
    && $c['lines'] === [['id_cycle_line' => 'l1', 'id_product' => 21, 'quantity' => '8', 'expected_stock' => '6', 'expected_last_movement_id' => '901']]
    && preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/', $c['received_at']) === 1, json_encode([$code, $r, $env]));
[$r, $code, $env] = ecrit('reception', ['date' => '2026-12-03', 'cle' => $cle, 'cuisson' => 'c2']);
verifie('réception d’un produit jamais compté : 409, rien n’est envoyé', $code === 409 && $env === [] && str_contains($r['error'], 'Cramique'));
[$r, $code, $env] = ecrit('reception', ['date' => '2026-12-03', 'cle' => $cle, 'cuisson' => 'c9']);
verifie('une cuisson d’ailleurs : 404, rien n’est envoyé', $code === 404 && $env === []);
[$r, $code, $env] = ecrit('reception', ['date' => '2026-12-03', 'cle' => 'court', 'cuisson' => 'c1']);
verifie('sans clé d’opération : refusé', $code === 400 && $env === []);
[$r, $code, $env] = ecrit('reception', ['date' => '2026-12-02', 'cle' => $cle, 'cuisson' => 'c1']);
verifie('un autre jour : 409, à relire, rien n’est envoyé', $code === 409 && !empty($r['relire']) && $env === []);

[$r, $code, $env] = ecrit('correction', ['date' => '2026-12-03', 'cle' => $cle, 'reception' => '61001', 'quantite' => '10', 'raison' => 'plaque tombée']);
verifie('correction bornée par un comptage, sans réponse : refusée', $code === 400 && $env === [] && str_contains($r['error'], 'comptage'));
[$r, $code, $env] = ecrit('correction', ['date' => '2026-12-03', 'cle' => $cle, 'reception' => '61001', 'quantite' => '10,5', 'raison' => 'plaque tombée', 'comptageInclus' => false]);
verifie('correction : la quantité, la raison, le choix du comptage (count_movement_id)', $code === 200 && ($env[0][0] ?? '') === 'POST /panel/shops/3/production/receipts/61001/corrections'
    && $env[0][1]['corrected_quantity'] === '10.5' && $env[0][1]['reason'] === 'plaque tombée' && $env[0][1]['expected_stock'] === '6'
    && $env[0][1]['later_count_resolution'] === ['count_movement_id' => '950', 'count_included_change' => false], json_encode([$code, $r, $env]));
[$r, $code, $env] = ecrit('correction', ['date' => '2026-12-03', 'cle' => $cle, 'reception' => '61002', 'quantite' => '3', 'raison' => '']);
verifie('correction sans raison : refusée', $code === 400 && $env === []);

[$r, $code, $env] = ecrit('affectation', ['date' => '2026-12-03', 'cle' => $cle, 'reception' => '61002', 'ligne' => 'l3']);
verifie('affectation à une cuisson d’un autre produit : refusée', $code === 400 && $env === []);
[$r, $code, $env] = ecrit('affectation', ['date' => '2026-12-03', 'cle' => $cle, 'reception' => '61002', 'ligne' => 'l1']);
verifie('affectation : la ligne, les révisions lues', $code === 200 && $env === [['POST /panel/shops/3/production/receipts/61002/assignment', ['request_id' => $cle, 'expected_revision' => 4, 'expected_day_revision' => 7, 'id_cycle_line' => 'l1']]], json_encode($env));

$GLOBALS['rep']['POST /panel/shops/3/production/sales/retry'] = [200, ['success' => true, 'data' => ['applied' => 3, 'skipped' => [['id' => 1]], 'remaining' => 0]]];
[$r, $code, $env] = ecrit('ventes', ['date' => '2026-12-03', 'cle' => $cle]);
verifie('relancer les ventes : la révision du jour ; appliquées, écartées', $code === 200 && $r['appliquees'] === 3 && $r['ecartees'] === 1 && $env === [['POST /panel/shops/3/production/sales/retry', ['request_id' => $cle, 'date' => '2026-12-03', 'expected_day_revision' => 7]]], json_encode([$r, $env]));

// Sans réponse : issue incertaine, dite, jamais rejouée.
$GLOBALS['rep']['POST /panel/shops/3/production/receipts/cycle'] = [0, null];
[$r, $code, $env] = ecrit('reception', ['date' => '2026-12-03', 'cle' => $cle, 'cuisson' => 'c1']);
verifie('sans réponse : 504, « issue incertaine », envoyée une seule fois', $code === 504 && !empty($r['incertain']) && !empty($r['relire']) && count($env) === 1 && str_contains($r['error'], 'incertaine'), json_encode([$code, $r, $env]));
unset($GLOBALS['rep']['POST /panel/shops/3/production/receipts/cycle']);
$GLOBALS['shopJeton'] = 9;
[$r, $code, $env] = ecrit('ventes', ['date' => '2026-12-03', 'cle' => $cle]);
verifie('le compte d’un autre magasin : refusé, rien n’est envoyé', $code === 403 && $env === [], json_encode([$code, $r]));
unset($GLOBALS['shopJeton']);
$GLOBALS['jeton'] = null;
[$r, $code, $env] = ecrit('affectation', ['date' => '2026-12-03', 'cle' => $cle, 'reception' => '61002', 'ligne' => 'l1']);
verifie('sans le compte du magasin : refusé', $code === 403 && $env === []);
$GLOBALS['jeton'] = 'j';
$GLOBALS['rep']['GET /panel/shops/3/production/tracking/workspace?date=2026-12-03'] = $suivi(['readiness' => ['state' => 'SHADOW', 'ledger_active' => false]]);
[$r, $code, $env] = ecrit('ventes', ['date' => '2026-12-03', 'cle' => $cle]);
verifie('registre pas actif : rien n’est envoyé', $code === 409 && $env === []);

echo "La Clôture vers la clôture de TF Buddy (audit du 04/12/2026)\n";
$espace = static fn (array $plus = []) => [200, ['success' => true, 'data' => array_replace_recursive(['shop_id' => 3,
    'readiness' => ['state' => 'ACTIVE', 'ledger_active' => true],
    'closing' => ['today' => '2026-12-03', 'day_status' => 'open', 'day_revision' => 7, 'id_closing' => null, 'closing_revision' => null,
        'lines' => [['id_product' => 21, 'name' => 'Croissant', 'initialized' => true, 'current_stock' => '6', 'expected_last_movement_id' => 901, 'calculated_remaining' => '6', 'allow_carryover' => true],
            ['id_product' => 22, 'name' => 'Pain gris', 'initialized' => true, 'current_stock' => '3', 'expected_last_movement_id' => 902, 'calculated_remaining' => '3', 'allow_carryover' => false]],
        'execution_gaps' => [['id_cycle_line' => 'l1', 'id_product' => 21, 'remaining_quantity' => '2']], 'unallocated_receipts' => []],
    'events' => ['events' => [['id' => 'e1', 'id_product' => 22, 'state' => 'RECONCILIATION_REQUIRED', 'quantity' => '1', 'occurred_at' => '2026-12-03T10:00:00Z'],
        ['id' => 'e2', 'id_product' => 21, 'state' => 'APPLIED', 'quantity' => '1']]]], $plus)]];
$GLOBALS['rep']['GET /panel/shops/3/production/closing/workspace?date=2026-12-03'] = $espace();
$clo = ['21' => ['report' => 4, 'jete' => 1, 'compte' => 5]];
$i = pfClotureTfbLu(3, '2026-12-03')[1];
verifie('lue : prête, l’écart de cuisson et l’événement à rapprocher seulement', $i['etat'] === 'pret' && count($i['ecarts']) === 1 && $i['ecarts'][0]['nom'] === 'Croissant' && count($i['evenements']) === 1 && $i['evenements'][0]['id'] === 'e1', json_encode($i));
$GLOBALS['envois'] = [];
$t = pfVersCloture(3, '2026-12-03', $clo, []);
verifie('sans raison d’écart ni réponse à l’événement : rien n’est envoyé, c’est dit', $t['etat'] === 'incomplet' && $GLOBALS['envois'] === [] && str_contains($t['texte'], 'pourquoi') && str_contains($t['texte'], 'Pain gris'), json_encode($t));
$t = pfVersCloture(3, '2026-12-03', $clo, ['ecart' => 'four en panne', 'evenements' => ['e1' => true], 'commentaire' => 'ok']);
$e = $GLOBALS['envois'][0] ?? ['', []];
$L = array_column($e[1]['lines'] ?? [], null, 'id_product');
verifie('clôturée : closing, la révision du jour, une clé stable', $t['etat'] === 'cloturee' && count($GLOBALS['envois']) === 1 && $e[0] === 'POST /panel/shops/3/production/closing'
    && $e[1]['expected_day_revision'] === 7 && $e[1]['request_id'] === 'clot-3-20261203-7' && $e[1]['comment'] === 'ok', json_encode([$t, $e]));
verifie('clôturée : le compté du cockpit, gardé si le produit se garde, le reste en rebut (date dépassée)', $L[21]['counted_quantity'] === '5' && $L[21]['keep_quantity'] === '4' && $L[21]['new_waste_quantity'] === '1'
    && $L[21]['reason'] === 'expiration' && $L[21]['expected_stock'] === '6' && $L[21]['expected_last_movement_id'] === '901', json_encode($L));
verifie('clôturée : un produit absent de la clôture du cockpit prend le reste calculé de TF Buddy', $L[22]['counted_quantity'] === '3' && $L[22]['keep_quantity'] === '0' && $L[22]['new_waste_quantity'] === '3');
verifie('clôturée : la raison de l’écart, le choix pour l’événement', $e[1]['execution_exceptions'] === [['id_cycle_line' => 'l1', 'id_product' => 21, 'reason' => 'four en panne']]
    && $e[1]['event_resolutions'] === [['id_event' => 'e1', 'count_included_event' => true]]);
$GLOBALS['rep']['GET /panel/shops/3/production/closing/workspace?date=2026-12-03'] = $espace(['closing' => ['id_closing' => 55, 'closing_revision' => 2, 'day_status' => 'closed']]);
$GLOBALS['envois'] = [];
$t = pfVersCloture(3, '2026-12-03', $clo, ['evenements' => ['e1' => false]]);
verifie('déjà close, sans raison : rien n’est envoyé', $t['etat'] === 'incomplet' && $GLOBALS['envois'] === [] && str_contains($t['texte'], 'raison'));
$t = pfVersCloture(3, '2026-12-03', $clo, ['evenements' => ['e1' => false], 'raison' => 'recompté']);
$e = $GLOBALS['envois'][0] ?? ['', []];
verifie('déjà close : une correction, la révision de clôture, les champs corrigés', $t['etat'] === 'corrigee' && $e[0] === 'POST /panel/shops/3/production/closing/55/corrections'
    && $e[1]['expected_closing_revision'] === 2 && $e[1]['reason'] === 'recompté' && $e[1]['lines'][0]['corrected_counted_quantity'] === '5' && !isset($e[1]['lines'][0]['counted_quantity']), json_encode([$t, $e]));
$GLOBALS['rep']['GET /panel/shops/3/production/closing/workspace?date=2026-12-03'] = $espace(['closing' => ['unallocated_receipts' => [['id' => '61002']]]]);
$GLOBALS['envois'] = [];
$t = pfVersCloture(3, '2026-12-03', $clo, ['ecart' => 'x', 'evenements' => ['e1' => true]]);
verifie('une réception sans cuisson : la clôture attend, rien n’est envoyé', $t['etat'] === 'attente' && $GLOBALS['envois'] === [] && str_contains($t['texte'], 'Retours'));
$GLOBALS['rep']['GET /panel/shops/3/production/closing/workspace?date=2026-12-03'] = $espace();
$GLOBALS['rep']['POST /panel/shops/3/production/closing'] = [0, null];
$GLOBALS['envois'] = [];
$t = pfVersCloture(3, '2026-12-03', $clo, ['ecart' => 'x', 'evenements' => ['e1' => true]]);
verifie('sans réponse : incertaine, dite, envoyée une fois', $t['etat'] === 'incertain' && count($GLOBALS['envois']) === 1 && str_contains($t['texte'], 'incertaine'));
unset($GLOBALS['rep']['POST /panel/shops/3/production/closing']);
$GLOBALS['shopJeton'] = 9; $GLOBALS['envois'] = [];
verifie('le compte d’un autre magasin : refusé, rien n’est envoyé', pfVersCloture(3, '2026-12-03', $clo, [])['etat'] === 'refus' && $GLOBALS['envois'] === []);
unset($GLOBALS['shopJeton']);
$GLOBALS['jeton'] = null;
verifie('sans le compte du magasin : rien, c’est dit', pfVersCloture(3, '2026-12-03', $clo, [])['etat'] === 'sans');
$GLOBALS['jeton'] = 'j';

echo "La Clôture de /production sans le compte du magasin (bloquant 3)\n";
// L'application prend le jeton au dashboard (DashTfb.entetes) ; sans lui, la Clôture du cockpit s'enregistre quand même,
// et dit que TF Buddy n'a été ni rapproché ni clôturé : rien ne part, ni au nom du magasin ni au nom du cockpit.
$GLOBALS['jeton'] = null; $GLOBALS['envois'] = []; $GLOBALS['cockpit'] = []; $GLOBALS['gp'] = [];
$GLOBALS['corpsTest'] = ['shop' => 3, 'date' => '2026-12-03', 'lignes' => ['21' => ['report' => 1, 'jete' => 2, 'compte' => 3]]];
http_response_code(200);
$r = wr_production_flux_cloture();
verifie('la Clôture du cockpit est enregistrée (200)', ($r['ok'] ?? false) === true && http_response_code() === 200 && isset($GLOBALS['gp']['pfCloture:3:2026-12-03']), json_encode($r));
verifie('TF Buddy : ni rapprochement ni clôture, et c’est dit', ($r['tfbuddy']['etat'] ?? '') === 'sans' && ($r['tfbCloture']['etat'] ?? '') === 'sans'
    && str_contains($r['tfbuddy']['texte'], 'n’est pas envoyé') && str_contains($r['tfbCloture']['texte'], 'n’est pas envoyée'), json_encode($r));
verifie('rien n’est parti, ni par le magasin ni par le cockpit', $GLOBALS['envois'] === [] && $GLOBALS['cockpit'] === []);
$GLOBALS['jeton'] = 'j';
$GLOBALS['rep']['POST /shops/3/production-reconciliation/approve'] = [403, ['status' => 'error', 'description' => 'FORBIDDEN']];
$GLOBALS['envois'] = []; $GLOBALS['cockpit'] = []; http_response_code(200);
$r = wr_production_flux_cloture();
verifie('le magasin refusé par TF Buddy : la Clôture du cockpit reste enregistrée (200), le refus est dit, le cockpit n’écrit rien',
    ($r['ok'] ?? false) === true && http_response_code() === 200 && ($r['tfbuddy']['etat'] ?? '') === 'refus' && $GLOBALS['cockpit'] === [], json_encode([$r, $GLOBALS['cockpit']]));
unset($GLOBALS['rep']['POST /shops/3/production-reconciliation/approve']);

echo "Le code de la page /production (05/12/2026, audit complet, part 1)\n";
$css = (string) file_get_contents(__DIR__ . '/../public/production/production.css');
$js = (string) file_get_contents(__DIR__ . '/../public/production/production.js');
verifie('D1 : les étiquettes .pf-tag sans fond', !preg_match('/\.pf-tag[^{]*\{[^}]*background/', $css));
verifie('D3 : une sélection en liseré sur fond teinté, pas en aplat', !preg_match('/button\.on\{[^}]*color:#fff/', $css) && substr_count($css, 'background:rgba(141,29,44,.05)') === 2);
// Décision 27 de l'audit complet (05/12/2026) : la même règle pour tout filtre choisi (`.filter.is-on`), dans global.css
// et dans ses deux copies. Aucune règle d'un filtre choisi n'écrit en blanc ni ne remet l'aplat bordeaux, dans aucune
// feuille servie avec l'une des trois (texte blanc sur fond clair : illisible).
$racine = dirname(__DIR__, 2);
$feuilles = ['shared/public/assets/ds/global.css', 'formation/public/formation/ds.css', 'commercial/public/commercial/commercial.css'];
$lisere = '.filter.is-on { background: rgba(141, 29, 44, 0.05); border-color: var(--accent); color: var(--accent); }';
foreach ($feuilles as $f) {
    $t = (string) file_get_contents("$racine/$f");
    verifie("27 : $f : le filtre choisi en liseré (bordure bordeaux, fond à peine teinté, texte bordeaux), une seule fois", substr_count($t, $lisere) === 1);
}
$aplats = [];
foreach (array_merge(glob("$racine/shared/public/assets/{ds,css}/*.css", GLOB_BRACE) ?: [], glob("$racine/{formation,commercial,consultant,marketing,panel,trooper}/public/{*,*/*,*/*/*}.css", GLOB_BRACE) ?: []) as $f) {
    $t = (string) preg_replace('~/\*.*?\*/~s', '', (string) file_get_contents($f));
    preg_match_all('/([^{}]*\.filter[^{}]*\.is-on[^{}]*)\{([^}]*)\}/', $t, $m, PREG_SET_ORDER);
    foreach ($m as $x) {
        $regles = array_filter(array_map('trim', explode(',', $x[1])), static fn ($sel) => (bool) preg_match('/\.filter\b[^ >+~]*\.is-on|\.is-on[^ >+~]*\.filter\b/', $sel));
        if ($regles !== [] && preg_match('/(?<![-\w])color:\s*(#fff(fff)?\b|white)|background(-color)?:\s*(var\(--accent\)|#8D1D2C)/i', $x[2])) { $aplats[] = substr($f, strlen($racine) + 1) . ' : ' . trim($x[1]); }
    }
}
verifie('27 : aucune feuille ne remet un filtre choisi en blanc sur aplat bordeaux', $aplats === [], implode(' | ', $aplats));
verifie('A8 : aujourd’hui à Bruxelles', str_contains($js, "toLocaleDateString('sv-SE', { timeZone: 'Europe/Brussels' })"));

echo "/production ouverte sans magasin (décision 02 de l'audit complet, 05/12/2026)\n";
// Choix de Sam : le magasin ouvert dans le dashboard de ce navigateur (localStorage cockpit.shop), sinon la liste.
$garde = (string) file_get_contents(__DIR__ . '/../../shared/public/assets/js/garde.js');
$dash = (string) file_get_contents(__DIR__ . '/../public/dashboard/dashboard.js');
verifie('plus de magasin 4 écrit en dur', !preg_match("/q\\.get\\('shop'\\)\\s*\\|\\|\\s*'4'/", $js));
verifie('?shop= d’abord, sinon la mémoire du navigateur', str_contains($js, "const CLE_SHOP = 'cockpit.shop';") && str_contains($js, "shop: q.get('shop') || memoire(),"));
verifie('le dashboard écrit la même clé, hors du rail et de l’assistant des promotions',
    str_contains($dash, "if (!EMBED && !EMBED_PM) { try { localStorage.setItem('cockpit.shop', String(S.shop)); }"));
verifie('un choix dans /production (liste, sélecteur) écrit la clé', str_contains($js, "retenir(S.shop); urlMaj(); charger(false);")
    && str_contains($js, "on('#pf-shop', 'change', s => choisirShop(s.value));") && str_contains($js, "on('[data-choix]', 'click', b => choisirShop(b.dataset.choix));"));
verifie('dans le rail (?embed=1), la mémoire n’est ni lue ni écrite', str_contains($js, 'const memoire = () => { if (EMBED) { return null; }') && str_contains($js, 'const retenir = id => { if (EMBED) { return; }'));
verifie('sans magasin ou avant la session : aucune lecture, la liste « Choisissez un magasin »',
    str_contains($js, "if (!S.shop || !S.pret) { rendre(); return; }") && str_contains($js, 'Choisissez un magasin') && str_contains($js, "if (!S.shop) { \$.innerHTML = entete() + onglets() + message() + (S.pret ? barreMagasins() : attente(3));"));
verifie('un magasin retenu fermé depuis : oublié', str_contains($js, 'if (S.pret && S.deMemoire && S.stores.length && !S.stores.some('));
verifie('une session de magasin : garde.js met son magasin dans l’adresse de /production, la page l’attend (ACCES_PRET)',
    str_contains($garde, 'var pageMagasin = /\\/(dashboard|production)\\/(index\\.html)?$/') && str_contains($garde, 'window.ACCES_PRET = new Promise(')
    && str_contains($garde, "montrer();\n      pret(j);") && str_contains($js, 'const session = window.ACCES_PRET || Promise.resolve(window.ACCES || null);')
    && str_contains($js, "if (!siens.includes(String(S.shop))) { S.shop = siens[0] || null; }"));
verifie('un franchisé ne voit que ses magasins dans le sélecteur', str_contains($js, 'return S.stores.filter(s => siens.includes(String(s.id)));'));

echo "Décision 12 de l'audit complet (05/12/2026) : la liste de production, l'original sous le nom du composé\n";
verifie('12 : le nom de la liste : le magasin et le lundi de la semaine, sans « TF Buddy »', ptfNomListe(['nom' => 'Atelier by Exemple - Gosselies'], ptfSemaine('2026-12-05')[0]) === 'Liste-de-production_Gosselies_semaine-du-2026-11-30'
    && ptfNomListe([], '2026-11-30') === 'Liste-de-production_semaine-du-2026-11-30');
$srcPt = (string) file_get_contents(__DIR__ . '/../src/production_tfb.php');
verifie('12 : l’original (original=1) et le composé nommés par ptfNomListe ; plus de « TF-Buddy » (la route sort par exit : lue dans le source)',
    str_contains($srcPt, 'ptfNomListe(dmMagasin($shop), ptfSemaine($date)[0])') && str_contains($srcPt, '$fichier = ptfNomListe($m, $M[\'semaine\'][0]);') && !str_contains($srcPt, 'TF-Buddy'));

echo "\n$ok ok, $ko KO\n";
exit($ko > 0 ? 1 : 0);
