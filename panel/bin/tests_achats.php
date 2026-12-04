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
 * arrondi au colis, les lignes d'une commande, d'une conversion, d'une demande, la réception, l'inventaire, les codes-barres,
 * la livraison libre ; puis les écritures, avec un TF Buddy en doublure (le compte du magasin : ce qui est envoyé, et à quel
 * chemin) et sans ce compte (refus, rien n'est envoyé).
 * Reprise de l'audit D (04/12/2026), sur les formes de réponse du Swagger de test : les frais de port par tranches
 * (`fee_amount`, `max_order_value`), le minimum qui bloque, l'inventaire comme le panel (non compté : 0 ; au scanner une
 * ligne par code), le prix du colis à la réception et la réponse de TF Buddy, la livraison libre ligne par ligne, le suivi
 * chez le fournisseur sans téléphone, l'adresse d'une pièce jointe, l'issue incertaine jamais renvoyée, le compte du
 * magasin seul et le bon pour toute écriture.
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
// La forme d'order-config (Swagger de test) : `tiers` {tier_order, min_order_value, max_order_value, fee_amount} ; son
// `delivery_terms` est celui d'un autre magasin : les jours et le délai viennent de delivery-terms du magasin.
$c = achConditions(['min_order_value' => '150', 'currency_code' => 'EUR', 'delivery_terms' => ['delivery_days' => '1', 'lead_time_hours' => 2], 'tiers' => [
    ['tier_order' => 2, 'min_order_value' => 150, 'max_order_value' => 300, 'fee_amount' => '8.00'],
    ['tier_order' => 1, 'min_order_value' => 0, 'max_order_value' => 150, 'fee_amount' => '15.00']]], ['delivery_days' => '2,5', 'lead_time_hours' => 48]);
verifie('conditions : jours et délai du magasin, pas ceux d’order-config', $c['jours'] === [2, 5] && $c['delai'] === 48 && $c['minimum'] === 150.0);
verifie('E1 : les tranches lues sous fee_amount et max_order_value, rangées', $c['paliers'] === [['des' => 0.0, 'jusque' => 150.0, 'frais' => 15.0], ['des' => 150.0, 'jusque' => 300.0, 'frais' => 8.0]], json_encode($c['paliers']));
verifie('freight_cost (new_by_supplier) lu aussi', achConditions(['tiers' => [['min_order_value' => 0, 'freight_cost' => '12.5']]], null)['paliers'][0]['frais'] === 12.5);
verifie('frais de port : la tranche du sous-total', achFraisPort($c, 100) === 15.0 && achFraisPort($c, 150) === 8.0 && achFraisPort($c, 299.99) === 8.0);
verifie('frais de port : au-delà des tranches offerts ; rien commandé ou rien dit : null', achFraisPort($c, 300) === 0.0 && achFraisPort($c, 0) === null && achFraisPort(achConditions(null, null), 50) === null);
verifie('sous le minimum : ce qui manque', achManqueMinimum($c, 120) === 30.0 && achManqueMinimum($c, 150) === 0.0 && achManqueMinimum(achConditions(null, null), 5) === 0.0);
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
$Mx = [1 => ['source' => 'libre', 'prixConseille' => 0.0085], 2 => ['source' => 'centrale', 'prixConseille' => 1.0]];
verifie('prix géré : prix conseillé × colis, × 1000 en kg', achPrixGere($Mx[1], 5, 'kg') === 42.5 && achPrixGere($Mx[1], 500, 'g') === 4.25 && achPrixGere($Mx[2], 5, 'kg') === null && achPrixGere(null, 5, 'kg') === null);
$LP = achLignesPrix(['shipment_revision' => 0], [array_merge($L[0], ['unite' => 'kg']), $L[1]], $Mx);
verifie('§7 : prix géré imposé, sinon modifiable avant révision', $LP[0]['prixGere'] === 42.5 && $LP[0]['prixColis'] === 42.5 && !$LP[0]['prixModifiable'] && $LP[1]['prixModifiable'], json_encode($LP));
verifie('§7 : envoi révisé, rien ne se modifie', !achLignesPrix(['shipment_revision' => 2], [$L[1]], [])[0]['prixModifiable']);
$RP = achReceptionCorps(['id' => 501, 'shipment_revision' => 0], $LP, [], 'x', false, ['L1' => 1, 'm2' => 7.5]);
verifie('§7 : le prix saisi part seulement sur une ligne modifiable', $RP['materials'][0]['pack_price'] === 42.5 && $RP['materials'][1]['pack_price'] === 7.5, json_encode($RP['materials']));
$rep = achReceptionReponse(['data' => ['success_insert_delivery' => true, 'success_recalculate_costs' => false, 'excluded_unmapped_products' => [['supplier_sku' => 'S1', 'name' => 'Vanille']]]]);
verifie('§8 : la réponse de TF Buddy (recalcul, produits laissés de côté)', $rep === ['recalcul' => false, 'exclus' => ['Vanille']], json_encode($rep));
verifie('§8 : une réponse muette ne dit rien', achReceptionReponse(null) === ['recalcul' => null, 'exclus' => []]);

echo "Inventaire\n";
$E = achInventaireElements($S['lignes'], [1 => 4, 2 => 0, 6 => 2, 7 => 0]);
$q = array_column($E, 'counted_quantity_in_base_unit', 'id_material');
verifie('compté : la quantité saisie ; un 0 compté met à zéro', $q[1] === 4.0 && $q[2] === 0.0);
verifie('E4 : pas compté, mis à 0 comme le panel', $q[3] === 0.0 && $q[4] === 0.0 && $q[5] === 0.0 && count($E) === 5, json_encode($q));
$E2 = array_column(achInventaireElements($S['lignes'], [1 => 4, 6 => 2, 7 => 0, 8 => 1], [6, 7]), 'counted_quantity_in_base_unit', 'id_material');
verifie('§12 : hors stock compté au-dessus de 0 s’ajoute ; à 0 ou inconnu, non', ($E2[6] ?? null) === 2.0 && !isset($E2[7]) && !isset($E2[8]), json_encode($E2));
verifie('les non comptées se comptent', achNonComptees($S['lignes'], [1 => 4, 2 => 0]) === 3);
verifie('les comptés : nombres seulement, formes liste ou objet', achComptes(['1' => '2.5', '2' => 'x', '3' => -1, ['id' => 4, 'qte' => 0]]) === [1 => 2.5, 4 => 0.0]);
// La forme de verify-codes (Swagger de test) : un code une fois, `quantity` le nombre de colis lus.
$VC = [['id_package' => 8211, 'id_material' => 1, 'package_size_in_base_unit' => 5, 'id_unit' => 2, 'quantity' => 2, 'code' => '541', 'group_key' => '1|5', 'material_name' => 'Beurre'],
    ['id_package' => 8212, 'id_material' => 1, 'package_size_in_base_unit' => 1, 'id_unit' => 2, 'quantity' => 1, 'code' => '542', 'group_key' => '1|1', 'material_name' => 'Beurre'],
    ['id_material' => 0, 'code' => 'x']];
$C = achCodes($VC);
verifie('codes-barres réunis par matière (nom, colis × taille)', count($C) === 1 && $C[0]['nom'] === 'Beurre' && $C[0]['colis'] === 3.0 && $C[0]['quantite'] === 11.0 && $C[0]['codes'] === ['541', '542'], json_encode($C));
$SE = achScannerElements($VC);
verifie('E3 : au scanner, une ligne par code, au format du panel', count($SE) === 2 && $SE[0] === ['code' => '541', 'id_package' => 8211, 'id_material' => 1, 'name' => 'Beurre', 'package_size_in_base_unit' => 5.0,
    'id_unit' => 2, 'quantity' => 2.0, 'total_quantity_in_base_unit' => 10.0], json_encode($SE));

echo "Livraison libre\n";
$M = [['id' => 1, 'nom' => 'Beurre', 'source' => 'libre', 'idUnite' => 2, 'unite' => 'kg', 'prixConseille' => null], ['id' => 2, 'nom' => 'Farine', 'source' => 'centrale', 'idUnite' => 2, 'unite' => 'kg'],
    ['id' => 3, 'nom' => 'Lait', 'source' => 'libre', 'idUnite' => 4, 'unite' => 'l', 'prixConseille' => 0.001]];
$FL = [13 => 'Métro', 14 => 'Primeurs']; $UN = [2 => 'kg', 3 => 'g', 4 => 'l', 5 => 'pcs'];
[$LL, $refus] = achLivraisonLibreItems([
    ['matiere' => 1, 'colis' => 2, 'taille' => 5, 'prix' => 3.2, 'commentaire' => ' ok ', 'unite' => 3, 'date' => '2026-12-01'],
    ['matiere' => 2, 'colis' => 1, 'taille' => 1, 'prix' => 1],
    ['matiere' => 1, 'colis' => 0, 'taille' => 1, 'prix' => 1],
    ['matiere' => 3, 'colis' => 1, 'taille' => 2, 'prix' => 99, 'fournisseur' => 14],
    ['matiere' => 1, 'colis' => 1, 'taille' => 1, 'prix' => 1, 'unite' => 5],
    ['matiere' => 1, 'colis' => 1, 'taille' => 1, 'prix' => 1, 'fournisseur' => 99],
    ['matiere' => 1, 'colis' => 1, 'taille' => 1, 'prix' => 1, 'date' => '2099-01-01']], $M, $FL, $UN, '2026-12-03', 13);
verifie('E5 : commentaire, fournisseur, date et unité par ligne', count($LL) === 2 && $LL[0]['comment'] === 'ok' && $LL[0]['id_supplier'] === 13 && $LL[0]['supplier_name'] === 'Métro'
    && $LL[0]['delivery_date'] === '2026-12-01' && $LL[0]['id_unit'] === 3 && $LL[0]['unit_name'] === 'g' && $LL[0]['material_name'] === 'Beurre' && $LL[0]['source_price'] === 3.2, json_encode($LL));
verifie('§9 : le prix géré est imposé (le prix saisi est ignoré)', $LL[1]['id_supplier'] === 14 && $LL[1]['source_price'] === 2.0 && $LL[1]['delivery_date'] === '2026-12-03', json_encode($LL[1]));
verifie('refusées : centrale, unité d’une autre famille, fournisseur pas libre, date à venir', count($refus) === 4 && str_contains($refus[0], 'ligne 2') && str_contains($refus[1], 'unité')
    && str_contains($refus[2], 'fournisseur') && str_contains($refus[3], 'à venir'), json_encode($refus));
verifie('§10 : la TVA lue comme VIES l’attend', achTva('be 0123.456.789') === 'BE0123456789' && achTva('123456789') === 'BE0123456789' && achTva('xx') === null);

echo "Suivi chez le fournisseur, pièces jointes
";
$X = achExecution(['supplier_fulfillment_status' => 'REJECTED', 'reason' => 'Rupture', 'dates' => ['rejected_at' => '2026-12-02 10:00:00'],
    'comparison' => ['items' => [['material_name' => 'Beurre', 'supplier_sku' => 'B1', 'final_pack_quantity' => 2, 'difference' => -1, 'reason' => 'stock']], 'totals' => ['ordered_net' => 120, 'final_net' => 80, 'difference_net' => -40]],
    'transport' => ['carrier_name' => 'Trans', 'carrier_driver_name' => 'Luc', 'carrier_driver_phone' => '+32 470 00 00 00', 'contact_phone' => '+32 2', 'contact_name' => 'Ana', 'vehicle_registration_number' => '1-ABC-123', 'planned_delivery_date' => '2026-12-05']],
    ['data' => [['id' => 7, 'type' => 'invoice', 'number' => 'F-1', 'created_at' => '2026-12-02', 'url' => 'https://x.example/f.pdf']]], ['status' => 'missing', 'missing' => ['signature']]);
$xj = json_encode($X);
verifie('§5 : l’état, le motif, la comparaison, les totaux', $X['statut'] === 'REJECTED' && $X['motif'] === 'Rupture' && $X['refusee'] === '2026-12-02 10:00' && $X['changements'][0]['ecart'] === -1.0 && $X['totaux']['ecart'] === -40.0, $xj);
verifie('§5 : le transport sans téléphone ni contact', $X['transport']['chauffeur'] === 'Luc' && !str_contains($xj, '+32') && !str_contains($xj, 'Ana'), $xj);
verifie('§6 : les documents sans leur adresse, le CMR et ce qui manque', $X['documents'] === [['id' => 7, 'type' => 'invoice', 'numero' => 'F-1', 'le' => '2026-12-02']] && $X['cmr'] === ['statut' => 'MISSING', 'manque' => ['signature']], $xj);
verifie('§16 : une adresse de pièce jointe : https et un hôte nommé seulement', achUrlSure('https://s3.example.com/a?sig=1') !== null && achUrlSure('http://s3.example.com/a') === null
    && achUrlSure('https://127.0.0.1/a') === null && achUrlSure('https://localhost/a') === null && achUrlSure('https://u:p@s3.example.com/a') === null && achUrlSure('javascript:alert(1)') === null);
$K = achComplement(['id' => 31, 'reference' => 'SUP-1', 'supplier_name' => 'SLFood', 'status' => 'new', 'id_shop' => 3, 'products' => [['name' => 'Gobelets', 'sku' => 'G1', 'quantity' => 2, 'pack_quantity' => 2, 'pack_price_net' => 4.5]]]);
verifie('§4 : une commande complémentaire lue', $K['id'] === 31 && $K['cle'] === 'SUP-1' && $K['statut'] === 'NEW' && $K['valeur'] === 9.0 && $K['lignes'][0]['nom'] === 'Gobelets', json_encode($K));

echo "Écritures sans le compte du magasin\n";
$GLOBALS['jeton'] = null;
foreach (['commander' => ['fournisseur' => 11, 'lignes' => [1 => 2], 'livraison' => '2099-01-01'], 'receptionner' => ['id' => 501], 'inventaire' => ['comptes' => [1 => 2]],
    'livraison-libre' => ['fournisseur' => 13], 'inventaire-annuler' => [], 'archiver' => ['id' => 501], 'complement-archiver' => ['id' => 31], 'fournisseur-libre' => ['nom' => 'X', 'tva' => 'BE0123456789'],
    'fournisseur-tva' => ['tva' => 'BE0123456789'], 'minimum' => ['matiere' => 4, 'minimum' => 3], 'codes' => ['codes' => ['541']], 'inventaire-modifier' => ['id' => 3, 'type' => 'SCANNER', 'codes' => ['541']],
    'hors-produit' => ['fournisseur' => 11, 'motif' => 'late_delivery'], 'demande-cloturer' => ['id' => 1]] as $a => $corps) {
    [$r, $code, $env] = ecrit($a, $corps);
    verifie($a . ' : refusé (403), rien n’est envoyé', $code === 403 && ($r['magasin'] ?? null) === false && $env === [], json_encode([$code, $r]));
}
$GLOBALS['jeton'] = 'j';
$GLOBALS['charge'] = ['sub' => 57, 'id_shop' => 4];
[$r, $code, $env] = ecrit('minimum', ['matiere' => 4, 'minimum' => 3]);
verifie('le compte d’un autre magasin : refusé avant l’appel', $code === 403 && $env === [] && str_contains((string) ($r['error'] ?? $r['texte'] ?? ''), 'autre magasin'), json_encode([$code, $r]));
$GLOBALS['charge'] = ['sub' => 57, 'id_shop' => 3];

echo "Écritures avec le compte du magasin\n";
$GLOBALS['rep'] = [
    'GET /shops/3/material-inventory' => [200, ['data' => $inv]],
    'GET /shops/3/suppliers/11/stock-minimum-items?period_days=7&beginning_of_period=2026-12-03&sales_forecast=0' => [200, ['data' => []]],
    'GET /shops/3/material-requisitions?status=PENDING' => [200, ['data' => array_merge($dem, [['id' => 9, 'created_at' => '2026-01-01', 'status' => 'PENDING', 'id_shop' => 4]])]],
    'GET /orders/77' => [200, ['data' => ['id' => 77, 'id_shop' => 4]]],
    'POST /shops/3/material-requisitions' => [200, ['success' => false, 'code' => 422]],
];
$GLOBALS['rep']['GET /shops/3/materials'] = [200, ['data' => [['id' => 1, 'name' => 'Beurre', 'unit_name' => 'kg'], ['id' => 6, 'name' => 'Pistaches', 'unit_name' => 'kg', 'id_unit' => 2]]]];
$GLOBALS['rep']['POST /shops/3/materials/stocktakings'] = [201, ['status' => 'success', 'message' => 'ok', 'inserted_id' => 88]];
[$r, $code, $env] = ecrit('inventaire', ['comptes' => [1 => 4, 2 => 0, 6 => 1.5]]);
$el = array_column($env[0][1]['elements'] ?? [], 'counted_quantity_in_base_unit', 'id_material');
verifie('inventaire : avec l’employé, toutes les matières du stock, les non comptées à 0, la hors stock comptée', $code === 200 && $r['ok'] && $env[0][0] === 'POST /shops/3/materials/stocktakings'
    && $env[0][1]['id_employee'] === 57 && $env[0][1]['type'] === 'MANUAL' && count($el) === 6 && $el[3] === 0.0 && $el[6] === 1.5 && $r['id'] === 88 && $r['aZero'] === 3, json_encode([$code, $r, $el]));
$GLOBALS['rep']['POST /shops/3/materials/stocktakings/verify-codes'] = [200, ['data' => $VC]];
[$r, $code, $env] = ecrit('inventaire', ['type' => 'SCANNER', 'codes' => ['541', '541', '542'], 'comptes' => [1 => 999]]);
verifie('E3 : au scanner, les codes relus par TF Buddy, une ligne par code, rien de l’écran que les codes', $code === 200 && array_column($env, 0) === ['POST /shops/3/materials/stocktakings/verify-codes', 'POST /shops/3/materials/stocktakings']
    && $env[0][1] === ['541', '541', '542'] && $env[1][1]['type'] === 'SCANNER' && $env[1][1]['elements'] === $SE, json_encode($env));
[$r, $code, $env] = ecrit('codes', ['codes' => ['541', '999']]);
verifie('codes : les matières, les lignes, les inconnus', $r['ok'] && count($r['lignes']) === 2 && $r['inconnus'] === ['999'] && $r['matieres'][0]['quantite'] === 11.0, json_encode($r));
$GLOBALS['rep']['GET /shops/3/materials/stocktakings'] = [200, ['data' => [['id' => 90, 'created_at' => '2026-12-04 08:00:00', 'id_shop' => 3, 'type' => 'SCANNER'], ['id' => 88, 'created_at' => '2026-12-01 08:00:00', 'id_shop' => 3]]]];
[$r, $code, $env] = ecrit('inventaire-modifier', ['id' => 90, 'type' => 'MANUAL', 'comptes' => [1 => 2]]);
verifie('§13 : modifier un inventaire saisi : refusé (TF Buddy ne le garde pas)', $code === 422 && $env === []);
[$r, $code, $env] = ecrit('inventaire-modifier', ['id' => 88, 'type' => 'SCANNER', 'codes' => ['541']]);
verifie('§13 : seul le dernier se modifie', $code === 409 && $env === []);
[$r, $code, $env] = ecrit('inventaire-modifier', ['id' => 90, 'type' => 'SCANNER', 'codes' => ['541']]);
verifie('§13 : le dernier, au scanner : PATCH avec override_inventory', $code === 200 && ($env[1][0] ?? '') === 'PATCH /stocktakings/90' && $env[1][1]['override_inventory'] === true && $env[1][1]['type'] === 'SCANNER', json_encode($env));
[$r, $code] = ecrit('inventaire', ['comptes' => []]);
verifie('inventaire vide : refusé', $code === 400);
[$r, $code, $env] = ecrit('demandes-cloturer', []);
verifie('clôturer celles de plus d’un mois : REALISED, pas celle d’un autre magasin', $r['cloturees'] === 2 && array_column($env, 0) === ['PATCH /material-requisitions/1', 'PATCH /material-requisitions/4']
    && $env[0][1] === ['status' => 'REALISED'], json_encode($env));
[$r, $code, $env] = ecrit('archiver', ['id' => 77]);
verifie('archiver la commande d’un autre magasin : refusé, rien n’est envoyé', $code === 400 && $env === []);
$GLOBALS['rep']['GET /orders/503'] = [200, ['data' => ['id' => 503, 'id_shop' => 3, 'integrated_supplier' => 0, 'status' => 'NEW']]];
$GLOBALS['rep']['GET /orders/501'] = [200, ['data' => ['id' => 501, 'id_shop' => 3, 'integrated_supplier' => 1, 'status' => 'IN_TRANSIT']]];
[$r, $code, $env] = ecrit('archiver', ['id' => 503]);
verifie('E6 : une commande à un fournisseur libre ne s’archive pas', $code === 422 && $env === []);
[$r, $code, $env] = ecrit('archiver', ['id' => 501]);
verifie('E6 : une commande intégrée s’archive', $r['ok'] && $env[0] === ['PATCH /orders/501', ['status' => 'ARCHIVED']]);
[$r, $code, $env] = ecrit('minimum', ['matiere' => 4, 'minimum' => 3]);
verifie('E7 : le minimum porte la matière', $r['ok'] && $env[0] === ['PATCH /shops/3/material-inventory/4', ['id_material' => 4, 'minimum_quantity_per_day' => 3.0]], json_encode($env));
$GLOBALS['rep']['GET /shops/3/supplement-orders'] = [200, ['data' => [['id' => 31, 'status' => 'NEW', 'id_shop' => 3], ['id' => 32, 'status' => 'NEW', 'id_shop' => 4]]]];
[$r, $code, $env] = ecrit('complement-archiver', ['id' => 32]);
verifie('§4 : la complémentaire d’un autre magasin : refusée', $code === 404 && $env === []);
[$r, $code, $env] = ecrit('complement-archiver', ['id' => 31]);
verifie('§4 : archiver une complémentaire du magasin', $r['ok'] && $env[0][0] === 'PATCH /supplement-orders/31/archive?id_shop=3', json_encode($env));
$GLOBALS['rep']['GET /shops/3/material-suppliers/11/stock-minimum-items?requisition_period_days=7&beginning_of_period=2026-12-03&sales_forecast=100'] = [200, ['data' => [
    ['id_material' => 1, 'material_name' => 'Beurre', 'qty_to_order' => 11, 'default_pack' => ['package_size_in_base_unit' => 5, 'pack_price_net' => 40], 'supplier_sku' => 'B1', 'catalog_position_id' => 77, 'id_unit' => 2]]]];
$GLOBALS['rep']['GET /material-suppliers/11/order-config'] = [200, ['data' => ['min_order_value' => 150, 'tiers' => [['tier_order' => 1, 'min_order_value' => 0, 'max_order_value' => 200, 'fee_amount' => 12]]]]];
$GLOBALS['rep']['GET /shops/3/material-suppliers/11/delivery-terms'] = [200, ['data' => ['delivery_days' => '1,2,3,4,5', 'lead_time_hours' => 24]]];
$cmd = ['fournisseur' => 11, 'jours' => 7, 'debut' => '2026-12-03', 'ventes' => 100, 'livraison' => '2099-01-01'];
[$r, $code, $env] = ecrit('commander', $cmd + ['lignes' => [['matiere' => 1, 'colis' => 2]]]);
verifie('§15 : sous le minimum (80 € pour 150 €), la commande ne part pas', $code === 422 && $env === [] && $r['manque'] === 70.0, json_encode([$code, $r]));
[$r, $code, $env] = ecrit('commander', $cmd + ['lignes' => [['matiere' => 1, 'colis' => 4]]]);
verifie('§15 : au-dessus, elle part, avec ses frais de port', $code === 200 && $env[0][0] === 'POST /shops/3/suppliers/11/order' && $r['valeur'] === 160.0 && $r['port'] === 12.0, json_encode([$code, $r]));
[$r, $code, $env] = ecrit('demande', $cmd + ['lignes' => [['matiere' => 1, 'colis' => 1]]]);
verifie('§15 : sous le minimum, la demande d’achat se garde', $env[0][0] === 'POST /shops/3/material-requisitions', json_encode($env));
[$r, $code] = ecrit('minimum', ['matiere' => 4, 'minimum' => -1]);
verifie('minimum négatif : refusé', $code === 400);
[$r, $code] = ecrit('commander', ['fournisseur' => 11, 'lignes' => []]);
verifie('commande sans ligne : refusée', $code === 400);
[$r, $code, $env] = ecrit('codes', ['codes' => ['ab', "x\ny", 'ok-123']]);
verifie('codes-barres : seuls les lisibles partent', $env[0][1] === ['ok-123']);
$GLOBALS['rep']['POST /material-complaints/non-product'] = [201, ['data' => ['inserted_id' => 71]]];
[$r, $code, $env] = ecrit('hors-produit', ['fournisseur' => 11, 'motif' => 'late_delivery']);
verifie('§18 : hors produit sans texte ni photo : part, sans pièce jointe', $code === 200 && $r['id'] === 71 && $env[0][1]['contains_attachments'] === 0 && $env[0][1]['description'] === '' && $env[0][1]['id_employee'] === 57, json_encode([$code, $r, $env]));
$GLOBALS['rep']['GET /orders/486'] = [200, ['data' => ['id' => 486, 'id_shop' => 3, 'status' => 'DELIVERED', 'id_supplier' => 12]]];
[$r, $code, $env] = ecrit('hors-produit', ['fournisseur' => 11, 'motif' => 'late_delivery', 'commande' => 486]);
verifie('§18 : la commande liée doit être livrée et de ce fournisseur', $code === 422 && $env === []);
$GLOBALS['rep']['GET /shops/3/material-complaints'] = [200, ['data' => [['id' => 72, 'id_shop' => 3, 'complaint_key' => 'C-72', 'complaint_type' => 'PRODUCT']]]];
[$r, $code, $env] = ecrit('hors-produit', ['relance' => 72, 'photos' => ['data:image/jpeg;base64,AAAA']]);
verifie('§18 : renvoyer les photos d’une réclamation qui n’est pas hors produit : refusé', $code === 404 && $env === []);
[$r, $code, $env] = ecrit('livraison-libre', ['fournisseur' => 11, 'lignes' => [['matiere' => 1, 'colis' => 1, 'taille' => 1, 'prix' => 1]]]);
verifie('livraison libre : un fournisseur qui n’est pas libre, refusé', $code === 400 && $env === []);
[$r, $code, $env] = ecrit('fournisseur-libre', ['nom' => 'Primeurs', 'tva' => 'pas une tva']);
verifie('§10 : un fournisseur sans TVA lisible : refusé, rien n’est envoyé', $code === 422 && $env === []);
$GLOBALS['rep']['POST /shops/3/manual-open-suppliers'] = [409, ['description' => 'SUPPLIER_VAT_ALREADY_EXISTS']];
[$r, $code, $env] = ecrit('fournisseur-libre', ['nom' => 'Primeurs', 'tva' => 'BE0123456789', 'email' => 'a@b.example']);
verifie('§10 : TVA déjà connue : le dit (409)', $code === 409 && str_contains($r['error'], 'existe déjà') && $env[0][1]['tax_number'] === 'BE0123456789' && $env[0][1]['country_code'] === 'BE', json_encode([$code, $r, $env]));
$GLOBALS['rep']['POST /shops/3/manual-open-suppliers'] = [201, ['data' => ['id' => 15]]];
[$r, $code] = ecrit('fournisseur-libre', ['nom' => 'Primeurs', 'tva' => 'BE0123456789']);
verifie('§10 : fournisseur libre créé', $r['fournisseur'] === ['id' => 15, 'nom' => 'Primeurs', 'source' => 'libre'], json_encode($r));
$GLOBALS['rep']['POST /vies/lookup'] = [200, ['valid' => true, 'name' => 'PRIMEURS SRL', 'street' => 'rue X', 'zip' => '6041', 'city' => 'Gosselies', 'iban' => 'BE00']];
[$r, $code] = ecrit('fournisseur-tva', ['tva' => 'BE0123456789']);
verifie('§10 : VIES : le nom et l’adresse seulement', $r['valide'] && $r['societe']['nom'] === 'PRIMEURS SRL' && !str_contains(json_encode($r), 'BE00'), json_encode($r));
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
$GLOBALS['rep']['PATCH /shops/3/material-inventory/4'] = [0, null];
[$r, $code, $env] = ecrit('minimum', ['matiere' => 4, 'minimum' => 3]);
verifie('une écriture sans réponse : envoyée une fois, « issue incertaine, relisez » (504)', count($env) === 1 && $code === 504 && !empty($r['incertain']) && str_contains($r['error'], 'issue incertaine'), json_encode([$code, $r, $env]));
$GLOBALS['rep']['PATCH /shops/3/material-inventory/4'] = [403, ['description' => 'FORBIDDEN']];
[$r, $code, $env] = ecrit('minimum', ['matiere' => 4, 'minimum' => 3]);
verifie('refusée par le compte du magasin : jamais reprise par le cockpit', count($env) === 1 && $code === 403, json_encode([$code, $r, $env]));
unset($GLOBALS['rep']['PATCH /shops/3/material-inventory/4']);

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
