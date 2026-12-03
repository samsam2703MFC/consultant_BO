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
    public static function requete(string $m, string $p, ?array $b = null, int $t = 20): array { return ['code' => 403, 'data' => ['description' => 'SHOP_TOKEN_REQUIRED'], 'erreur' => null]; }
    public static function getParallele(array $c, int $n = 4, int $t = 25): array { $o = []; foreach ($c as $k => $p) { $r = tfbmAppel('GET', $p); $o[$k] = $r !== null && $r['code'] === 200 ? $r['corps'] : null; } return $o; }
    public static function binaire(string $p): array { return [404, '', 'text/plain']; }
}
/** Le compte du magasin (tfb_magasin.php) : des réponses toutes faites par « méthode chemin » ; les envois, dans l'ordre. */
$GLOBALS['jeton'] = 'j'; $GLOBALS['rep'] = []; $GLOBALS['envois'] = []; $GLOBALS['corpsTest'] = [];
function tfbmJeton(): ?string { return $GLOBALS['jeton']; }
function tfbmCharge(string $j): ?array { return ['id_owner' => 57, 'shop' => 3]; }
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
require __DIR__ . '/../src/production_tfb.php';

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
verifie('résumé', $R['resume'] === ['n' => 3, 'ecarts' => 1, 'manques' => 0, 'recompter' => 1, 'ok' => 1], json_encode($R['resume']));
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
verifie('retours : le rapprochement et les ventes, la suite', ($r['ok'] ?? false) && count($r['lignes']) === 3 && count($r['ventes']) === 2 && $r['ventesSuite'] === true, json_encode($r));
verifie('retours : un produit hors rapprochement prend le nom du modèle', $r['ventes'][1]['nom'] === 'Croissant' && $r['ventes'][0]['nom'] === 'Croissant');

echo "Écrire le modèle\n";
$sept = [10, 12, 12, 12, 14, 20, 22];
$GLOBALS['rep']['PUT /panel/shops/3/production/weekly-template/products/11'] = [200, ['success' => true, 'data' => ['revision' => 5]]];
[$r, $code, $env] = ecrit('modele', ['date' => '2026-12-03', 'id' => 11, 'revision' => 4, 'jours' => $sept, 'exceptions' => ['2026-12-06' => '40']]);
verifie('enregistré : la révision suivante', $code === 200 && ($r['ok'] ?? false) && $r['revision'] === 5, json_encode([$code, $r]));
verifie('envoyé : la révision lue, les sept jours, l’exception', $env === [['PUT /panel/shops/3/production/weekly-template/products/11',
    ['expected_revision' => 4, 'weekdays' => $sept, 'overrides' => [['date' => '2026-12-06', 'quantity' => 40]]]]], json_encode($env));
[$r, $code, $env] = ecrit('modele', ['date' => '2026-12-03', 'id' => 11, 'revision' => 4, 'jours' => [10, '', null, 12, 14, 20, 22]]);
verifie('une case vidée part à null', $code === 200 && $env[0][1]['weekdays'] === [10, null, null, 12, 14, 20, 22] && $env[0][1]['overrides'] === []);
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

echo "\n$ok ok, $ko KO\n";
exit($ko > 0 ? 1 : 0);
