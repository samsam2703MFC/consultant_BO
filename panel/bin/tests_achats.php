#!/usr/bin/env php
<?php
declare(strict_types=1);
ob_start(); // http_response_code() des écritures, sans en-têtes déjà partis

/**
 * Tests d'Achats (panel/src/achats.php, 03/12/2026) — sans base, sans réseau.
 *
 *   php panel/bin/tests_achats.php
 *
 * Le stock et ses états (dont le minimum de remplissage, 999/jour : « à corriger »), les jours et dates de livraison, les
 * conditions d'un fournisseur, les tarifs (en vigueur, à venir, précédent), les demandes de plus d'un mois, le besoin
 * arrondi au colis, les lignes d'une commande, d'une conversion, d'une demande, la réception, l'inventaire (rien ne tombe
 * à zéro faute d'avoir été compté), les codes-barres, la livraison libre ; puis les écritures, avec un TF Buddy en doublure
 * (le compte du magasin : ce qui est envoyé, et à quel chemin) et sans ce compte (refus, rien n'est envoyé).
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
/* La forme du vrai jeton du panel TF Buddy : l'employé dans `sub`, le magasin dans `id_shop` (core/JwtService.php). */
$GLOBALS['charge'] = ['sub' => 57, 'id_shop' => 3, 'panel_session_id' => 'x', 'exp' => 2000000000, 'owner_name' => 'Test', 'owner_role' => 'OWNER', 'owner_lang_code' => 'fr', 'permissions' => []];
function tfbmCharge(string $j): ?array { return $GLOBALS['charge']; }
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
    $r = achRoute('POST', '/dashboard/achats/' . $action);
    return [$r, http_response_code(), $GLOBALS['envois']];
}

echo "Stock\n";
$inv = [
    ['id_material' => 1, 'material_name' => 'Beurre', 'category_name' => 'Laitier', 'current_quantity' => 2, 'minimum_quantity_per_day' => 5, 'unit_name' => 'kg', 'exist_in_inventory' => 1],
    ['id_material' => 2, 'material_name' => 'Crème', 'category_name' => 'Laitier', 'current_quantity' => 0, 'minimum_quantity_per_day' => 3, 'unit_name' => 'l'],
    ['id_material' => 3, 'material_name' => 'Sucre', 'category_name' => 'Sucres', 'current_quantity' => -1.5, 'minimum_quantity_per_day' => 2, 'unit_name' => 'kg'],
    ['id_material' => 4, 'material_name' => 'Farine', 'category_name' => 'Farines', 'current_quantity' => 40, 'minimum_quantity_per_day' => 999, 'unit_name' => 'kg'],
    ['id_material' => 5, 'material_name' => 'Sel', 'category_name' => 'Sucres', 'current_quantity' => 3, 'minimum_quantity_per_day' => 0, 'unit_name' => 'kg'],
    ['id_material' => 6, 'material_name' => 'Hors stock', 'current_quantity' => 9, 'exist_in_inventory' => 0],
];
$S = achStock($inv);
$etats = array_column($S['lignes'], 'etat', 'id');
verifie('sous le minimum', $etats[1] === 'sous');
verifie('à zéro avec un minimum', $etats[2] === 'zero');
verifie('négatif', $etats[3] === 'negatif');
verifie('minimum de remplissage (999/jour) : à corriger', $etats[4] === 'faux');
verifie('sans minimum : ok', $etats[5] === 'ok');
verifie('une matière hors stock (exist_in_inventory = 0) est laissée', !isset($etats[6]));
verifie('négatif en tête, ok en dernier', $S['lignes'][0]['id'] === 3 && end($S['lignes'])['id'] === 5);
verifie('les comptes', $S['compte'] === ['tout' => 5, 'sous' => 3, 'zero' => 2, 'faux' => 1], json_encode($S['compte']));
verifie('sans catégorie', achStockLigne(['id_material' => 9])['cat'] === 'Sans catégorie');

echo "Jours et dates de livraison\n";
verifie('jours en texte', achJours('2, 4,5') === [2, 4, 5]);
verifie('jours en {id}, 0 = dimanche, doublons et hors plage', achJours([['id' => 1], 0, 4, 4, 9]) === [1, 4, 7]);
$jeudi = new DateTimeImmutable('2026-12-03 15:00');
verifie('délai de 24 h, livraisons lundi et jeudi', achDatesLivraison([1, 4], 24, $jeudi, 3) === ['2026-12-07', '2026-12-10', '2026-12-14']);
verifie('sans jours connus : tous les jours', achDatesLivraison([], 0, $jeudi, 2) === ['2026-12-03', '2026-12-04']);
$c = achConditions(['min_order_value' => '150', 'tiers' => [['min_order_value' => 0, 'delivery_cost' => 25], ['min_order_value' => 300, 'delivery_cost' => 0]]], ['delivery_days' => '2,5', 'lead_time_hours' => 48]);
verifie('conditions : jours, délai, minimum, paliers', $c['jours'] === [2, 5] && $c['delai'] === 48 && $c['minimum'] === 150.0 && count($c['paliers']) === 2 && $c['paliers'][1]['frais'] === 0.0);
verifie('conditions vides : le fournisseur', achConditions(null, null, ['delivery_day_numbers' => [3], 'lead_time_hours' => 12])['jours'] === [3]);

echo "Tarifs\n";
$T = achTarifs([
    ['product_id' => 7, 'name' => 'Beurre AOP', 'sku' => 'B1', 'valid_from' => '2026-01-01', 'price_net' => '10'],
    ['product_id' => 7, 'name' => 'Beurre AOP', 'sku' => 'B1', 'valid_from' => '2026-09-01', 'price_net' => '11.5'],
    ['product_id' => 7, 'name' => 'Beurre AOP', 'sku' => 'B1', 'valid_from' => '2027-01-01', 'price_net' => '12'],
    ['product_id' => 8, 'name' => 'Amandes', 'valid_from' => '2027-02-01', 'price_net' => '20'],
    ['name' => 'sans clé'],
], '2026-12-03');
verifie('triés par nom, sans la ligne sans clé', array_column($T, 'nom') === ['Amandes', 'Beurre AOP']);
verifie('le prix en vigueur', $T[1]['actuel']['prix'] === 11.5 && $T[1]['actuel']['le'] === '2026-09-01');
verifie('le prix précédent', $T[1]['precedent']['prix'] === 10.0);
verifie('à venir', count($T[1]['avenir']) === 1 && $T[1]['avenir'][0]['prix'] === 12.0);
verifie('rien en vigueur encore', $T[0]['actuel'] === null && $T[0]['precedent'] === null && count($T[0]['avenir']) === 1);

echo "Demandes d'achat\n";
$dem = [['id' => 1, 'created_at' => '2026-10-01 08:00', 'status' => 'PENDING'], ['id' => 2, 'created_at' => '2026-11-20', 'status' => 'PENDING'],
    ['id' => 3, 'created_at' => '2026-09-01', 'status' => 'REALISED'], ['id' => 4, 'le' => '2026-10-15', 'statut' => 'pending']];
verifie('plus d’un mois, en attente', achVieilles($dem, $jeudi) === [1, 4]);
verifie('une demande lue', achDemande(['id' => 5, 'employee' => ['name' => 'Ana', 'surname' => 'B'], 'status' => 'pending', 'materials' => [1, 2]])['par'] === 'Ana B');

echo "Besoin et commande\n";
$B = achBesoin([
    ['id_material' => 1, 'material_name' => 'Beurre', 'category_name' => 'Laitier', 'qty_to_order' => 11, 'default_pack' => ['package_size_in_base_unit' => 5, 'pack_price_net' => 40], 'supplier_sku' => 'B1', 'catalog_position_id' => 77, 'id_unit' => 2, 'vat_rate' => 6, 'base_unit_price_net' => 8, 'minimum_quantity' => 7, 'in_stock_quantity' => 2],
    ['id_material' => 2, 'material_name' => 'Farine', 'category_name' => 'Farines', 'qty_to_order' => 900, 'minimum_quantity' => 6993],
    ['id_material' => 3, 'material_name' => 'Œufs', 'qty_to_order' => 0, 'pack' => ['pack_size' => 30]],
    ['id_material' => 4, 'material_name' => 'Sel', 'category_name' => 'Laitier', 'qty_to_order' => 2.5, 'base_unit_price_net' => 1.2],
    ['material_name' => 'sans id'],
], [], 7);
$par = array_column($B, null, 'id');
verifie('arrondi au colis (11 kg en colis de 5 → 3)', $par[1]['propose'] === 3 && $par[1]['prixColis'] === 40.0);
verifie('minimum de remplissage écarté (6 993 / 7 jours ≥ 500)', $par[2]['faux'] && $par[2]['propose'] === 0);
verifie('le minimum par jour fourni prime', !achBesoin([['id_material' => 2, 'qty_to_order' => 5, 'minimum_quantity' => 6993]], [2 => 3])[0]['faux']);
verifie('sans colis : à l’unité, prix du colis = prix unitaire', $par[4]['sansColis'] && $par[4]['propose'] === 3 && $par[4]['prixColis'] === 1.2);
verifie('sans catégorie en dernier, la ligne sans id laissée', count($B) === 4 && end($B)['id'] === 3);
[$items, $inc] = achCommandeItems($B, [1 => 2, 4 => 0, 99 => 1]);
verifie('commande : une ligne, l’inconnue signalée', count($items) === 1 && $inc === [99]);
verifie('commande : colis, prix, SKU, position, unité relus', $items[0] === ['id_material' => 1, 'supplier_sku' => 'B1', 'catalog_product_id' => 77, 'material_name' => 'Beurre',
    'pack_quantity' => 2, 'pack_size_in_base_unit' => 5.0, 'id_unit' => 2, 'pack_price_net' => 40.0], json_encode($items[0]));
[$conv] = achConversionItems($B, [1 => 2]);
verifie('conversion : position du catalogue et TVA', $conv[0]['catalog_position_id'] === 77 && $conv[0]['vat_rate'] === 6.0);
$D = achDemandeItems($B, [1 => 2, 99 => 4]);
verifie('demande : quantité en unité de base, TTC', count($D) === 1 && $D[0]['qty_to_order'] === 10.0 && $D[0]['base_unit_price_gross'] === 8.48 && $D[0]['total_value_gross'] === 84.8, json_encode($D));

echo "Réception\n";
$L = [achLigneEnRoute(['line_key' => 'L1', 'id_material' => 1, 'material_name' => 'Beurre', 'ordered_qty' => 4, 'in_transit_qty' => 4, 'pack_size_in_base_unit' => 5, 'pack_price_net' => 40]),
    achLigneEnRoute(['id_material' => 2, 'material_name' => 'Crème', 'pack_quantity' => 3, 'in_transit_qty' => 2])];
$R = achReceptionCorps(['id' => 501, 'shipment_revision' => 2], $L, ['L1' => 3], '2026-12-03T09:30', false);
verifie('livré saisi, écart compté', $R['materials'][0]['delivered_pack_qty'] === 3 && $R['materials'][0]['pack_diff_qty'] === -1);
verifie('non saisi : ce qui est en route', $R['materials'][1]['delivered_pack_qty'] === 2 && $R['materials'][1]['line_key'] === null && $R['materials'][1]['pack_diff_qty'] === -1);
verifie('révision de l’envoi et date', $R['shipment_revision'] === 2 && $R['delivered_on'] === '2026-12-03T09:30' && $R['confirm_exclude_unmapped_products'] === false);
verifie('clé m{id} sans clé de ligne', achReceptionCorps(['id' => 1], [$L[1]], ['m2' => 3], 'x', true)['materials'][0]['delivered_pack_qty'] === 3);

echo "Inventaire\n";
$E = achInventaireElements($S['lignes'], [1 => 4, 2 => 0, 6 => 2, 7 => 0]);
$q = array_column($E, 'counted_quantity_in_base_unit', 'id_material');
verifie('compté : la quantité saisie ; un 0 compté met à zéro', $q[1] === 4.0 && $q[2] === 0.0);
verifie('pas compté : garde son stock', $q[3] === -1.5 && $q[4] === 40.0 && $q[5] === 3.0);
verifie('hors stock compté au-dessus de 0 s’ajoute ; à 0, non', isset($q[6]) && !isset($q[7]) && count($E) === 6);
verifie('les comptés : nombres seulement, formes liste ou objet', achComptes(['1' => '2.5', '2' => 'x', '3' => -1, ['id' => 4, 'qte' => 0]]) === [1 => 2.5, 4 => 0.0]);
$C = achCodes([['id_material' => 1, 'name' => 'Beurre', 'quantity' => 1, 'total_quantity' => 5, 'code' => '541'], ['id_material' => 1, 'quantity' => 2, 'total_quantity' => 10, 'code' => '541'], ['id_material' => 0]]);
verifie('codes-barres réunis par matière', count($C) === 1 && $C[0]['colis'] === 3.0 && $C[0]['quantite'] === 15.0 && $C[0]['codes'] === ['541']);

echo "Livraison libre\n";
$M = [['id' => 1, 'source' => 'libre', 'idUnite' => 2], ['id' => 2, 'source' => 'centrale']];
[$LL, $refus] = achLivraisonLibreItems([['matiere' => 1, 'colis' => 2, 'taille' => 5, 'prix' => 3.2, 'commentaire' => ' ok '], ['matiere' => 2, 'colis' => 1, 'taille' => 1, 'prix' => 1], ['matiere' => 1, 'colis' => 0, 'taille' => 1, 'prix' => 1]], $M, 13, '2026-12-03');
verifie('matière libre reçue, centrale refusée, incomplète laissée', count($LL) === 1 && $refus === [2] && $LL[0]['id_supplier'] === 13 && $LL[0]['comment'] === 'ok' && $LL[0]['id_unit'] === 2);

echo "Écritures sans le compte du magasin\n";
$GLOBALS['jeton'] = null;
foreach (['commander' => ['fournisseur' => 11, 'lignes' => [1 => 2], 'livraison' => '2099-01-01'], 'receptionner' => ['id' => 501], 'inventaire' => ['comptes' => [1 => 2]],
    'livraison-libre' => ['fournisseur' => 13], 'inventaire-annuler' => []] as $a => $corps) {
    [$r, $code, $env] = ecrit($a, $corps);
    verifie($a . ' : refusé (403), rien n’est envoyé', $code === 403 && ($r['magasin'] ?? null) === false && $env === [], json_encode([$code, $r]));
}
$GLOBALS['jeton'] = 'j';

echo "Écritures avec le compte du magasin\n";
$GLOBALS['rep'] = [
    'GET /shops/3/material-inventory' => [200, ['data' => $inv]],
    'GET /shops/3/suppliers/11/stock-minimum-items?period_days=7&beginning_of_period=2026-12-03&sales_forecast=0' => [200, ['data' => []]],
    'GET /shops/3/material-requisitions?status=PENDING' => [200, ['data' => array_merge($dem, [['id' => 9, 'created_at' => '2026-01-01', 'status' => 'PENDING', 'id_shop' => 4]])]],
    'GET /orders/77' => [200, ['data' => ['id' => 77, 'id_shop' => 4]]],
    'POST /shops/3/material-requisitions' => [200, ['success' => false, 'code' => 422]],
];
[$r, $code, $env] = ecrit('inventaire', ['comptes' => [1 => 4, 2 => 0]]);
verifie('inventaire : envoyé avec l’employé, toutes les matières du stock', $code === 200 && $r['ok'] && $env[0][0] === 'POST /shops/3/materials/stocktakings'
    && $env[0][1]['id_employee'] === 57 && $env[0][1]['type'] === 'MANUAL' && count($env[0][1]['elements']) === 5, json_encode([$code, $r]));
[$r, $code] = ecrit('inventaire', ['comptes' => []]);
verifie('inventaire vide : refusé', $code === 400);
[$r, $code, $env] = ecrit('demandes-cloturer', []);
verifie('clôturer celles de plus d’un mois : REALISED, pas celle d’un autre magasin', $r['cloturees'] === 2 && array_column($env, 0) === ['PATCH /material-requisitions/1', 'PATCH /material-requisitions/4']
    && $env[0][1] === ['status' => 'REALISED'], json_encode($env));
[$r, $code, $env] = ecrit('archiver', ['id' => 77]);
verifie('archiver la commande d’un autre magasin : refusé, rien n’est envoyé', $code === 400 && $env === []);
[$r, $code, $env] = ecrit('minimum', ['matiere' => 4, 'minimum' => 3]);
verifie('corriger un minimum', $r['ok'] && $env[0] === ['PATCH /shops/3/material-inventory/4', ['minimum_quantity_per_day' => 3.0]]);
[$r, $code] = ecrit('minimum', ['matiere' => 4, 'minimum' => -1]);
verifie('minimum négatif : refusé', $code === 400);
[$r, $code] = ecrit('commander', ['fournisseur' => 11, 'lignes' => []]);
verifie('commande sans ligne : refusée', $code === 400);
[$r, $code, $env] = ecrit('codes', ['codes' => ['ab', "x\ny", 'ok-123']]);
verifie('codes-barres : seuls les lisibles partent', $env[0][1] === ['ok-123']);
[$r, $code] = ecrit('hors-produit', ['fournisseur' => 11, 'motif' => 'late_delivery', 'texte' => 'nul']);
verifie('hors produit trop court : refusé', $code === 400);
[$r, $code] = ecrit('n-importe', []);
verifie('route inconnue', $code === 404);

echo "Une écriture n'est jamais rejouée (audit des envois, 03/12/2026)\n";
$GLOBALS['jeton'] = 'j';
$GLOBALS['rep']['POST /invoices/77/send/peppol'] = [0, null]; $GLOBALS['envois'] = [];
$r = achTf('POST', '/invoices/77/send/peppol', []);
verifie('délai du compte du magasin : envoyé une fois, issue incertaine', count($GLOBALS['envois']) === 1 && ($r['incertain'] ?? false) && $r['code'] === 0, json_encode([$r, $GLOBALS['envois']]));
$GLOBALS['rep']['POST /invoices/77/send/peppol'] = [403, ['description' => 'FORBIDDEN']]; $GLOBALS['envois'] = [];
$r = achTf('POST', '/invoices/77/send/peppol', []);
verifie('refus du magasin : les comptes du cockpit, sans repasser par le magasin', count($GLOBALS['envois']) === 1 && $r['code'] === 403 && empty($r['incertain']), json_encode([$r, $GLOBALS['envois']]));
$GLOBALS['rep']['GET /invoices/77'] = [0, null]; $GLOBALS['envois'] = [];
$r = achTf('GET', '/invoices/77');
verifie('une lecture sans réponse : reprise ailleurs (rien d’envoyé)', $GLOBALS['envois'] === [] && empty($r['incertain']));
unset($GLOBALS['rep']['POST /invoices/77/send/peppol'], $GLOBALS['rep']['GET /invoices/77']);

echo "L'employé du jeton (04/12/2026 : TF Buddy le porte dans sub)\n";
verifie('le vrai jeton (sub) : l’employé est reconnu', achEmploye() === 57);
$GLOBALS['charge'] = ['id_owner' => 58, 'shop' => 3];
verifie('un ancien jeton (id_owner) : reconnu aussi', achEmploye() === 58);
$GLOBALS['charge'] = ['id_shop' => 3];
verifie('un jeton sans employé : aucun', achEmploye() === null);
$GLOBALS['charge'] = ['sub' => 57, 'id_shop' => 3];

ob_end_flush();
echo "\n$ok ok, $ko KO\n";
exit($ko > 0 ? 1 : 0);
