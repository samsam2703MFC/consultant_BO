#!/usr/bin/env php
<?php
declare(strict_types=1);
ob_start(); // http_response_code() des écritures, sans en-têtes déjà partis

/**
 * Tests de la Préparation et de la Nouvelle commande reprises de TF Buddy (panel/src/preparation_tfb.php, 03/12/2026,
 * module 6 du transfert) — sans base, sans réseau.
 *
 *   php panel/bin/tests_preparation.php
 *
 * Les formes (quantité saisie, retrait saisi, une ligne, une commande et son état, le paiement en attente, le résumé),
 * la journée lue, le catalogue du jour (les portions, les produits sans prix), les lignes saisies (une ligne gardée, une
 * nouvelle, un prix changé) ; puis les écritures (l'état, une commande créée, modifiée, son client, son bon, supprimée,
 * l'heure limite) avec un TF Buddy en doublure (le compte du magasin : ce qui est envoyé, et à quel chemin), les gardes
 * (webshop, prête, payée, conflit) et sans ce compte (refus, rien n'est envoyé).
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
    public static function config(): array { return ['base' => 'https://tfb.test/api/v1']; }
    public static function configured(): bool { return true; }
    public static function sondeGet(string $p, int $t = 12): array { return ['code' => 403, 'corps' => ['description' => 'SHOP_TOKEN_REQUIRED'], 'erreur' => null]; }
    public static function requete(string $m, string $p, ?array $b = null, int $t = 20): array { $GLOBALS['cockpit'][] = $m . ' ' . $p; return ['code' => 403, 'data' => ['description' => 'SHOP_TOKEN_REQUIRED'], 'erreur' => null]; }
    public static function getParallele(array $c, int $n = 4, int $t = 25): array { $o = []; foreach ($c as $k => $p) { $r = tfbmAppel('GET', $p); $o[$k] = $r !== null && $r['code'] === 200 ? $r['corps'] : null; } return $o; }
    public static function binaire(string $p): array { return [404, '', 'text/plain']; }
}
/** Le compte du magasin (tfb_magasin.php) : des réponses toutes faites par « méthode chemin » ; les envois, dans l'ordre. */
$GLOBALS['jeton'] = 'j'; $GLOBALS['rep'] = []; $GLOBALS['envois'] = []; $GLOBALS['corpsTest'] = []; $GLOBALS['cockpit'] = [];
$GLOBALS['charge'] = ['sub' => 57, 'id_shop' => 3];
function tfbmJeton(): ?string { return $GLOBALS['jeton']; }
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
require __DIR__ . '/../src/caisse.php';
require __DIR__ . '/../src/preparation_tfb.php';
require __DIR__ . '/../src/boutique_tfb.php';   // btqBonMagasin : le compte du magasin, et le bon (chargé après, comme au routeur)

$ok = 0; $ko = 0;
function verifie(string $nom, bool $cond, string $detail = ''): void
{
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok  $nom\n"; }
    else { $ko++; echo "  KO  $nom" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}
function ecrit(string $action, array $corps): array
{
    $GLOBALS['corpsTest'] = $corps + ['shop' => 3]; $GLOBALS['envois'] = []; $GLOBALS['cockpit'] = [];
    http_response_code(200);
    $r = prpRoute('POST', '/dashboard/preparation/' . $action);
    return [$r, http_response_code(), $GLOBALS['envois']];
}
function lit(string $quoi, array $get): array
{
    $_GET = $get + ['shop' => '3']; http_response_code(200);
    return prpRoute('GET', '/dashboard/preparation/' . $quoi);
}
/** Une commande FICTIVE au format de TF Buddy. */
function cmd(int $id, int $st, array $o = []): array
{
    return $o + ['id' => $id, 'id_shop' => 3, 'id_client' => 805, 'client_name' => 'Client Test', 'pick_up_datetime' => '2026-12-03 11:30:00', 'id_order_status' => $st, 'channel' => 'internal',
        'id_transaction' => null, 'comment' => null, 'po_hash' => null,
        'products' => [['id' => $id * 10, 'id_product' => 11, 'name' => 'Croissant', 'quantity' => '4.0000', 'unit_gross_price' => '1.90', 'item_tax_perc' => '6', 'item_discount_value' => '0.00',
            'total_gross_value_after_discount' => '7.60', 'id_product_portion' => null, 'is_piece_based' => true, 'options' => []]],
        'order_details' => ['customer' => ['name' => 'Client Test', 'phone' => '+32 470 00 00 00'], 'payment' => ['method' => 'shop'], 'fulfilment' => ['mode' => 'collect']]];
}

echo "Les formes\n";
verifie('saisie pièce : entière', prpSaisie('12', true) === [12.0, null] && prpSaisie('1.5', true)[0] === null);
verifie('saisie au poids : décimale, virgule', prpSaisie('1,25', false) === [1.25, null]);
verifie('saisie : 0 et vide refusés', prpSaisie('0', true)[0] === null && prpSaisie('', true)[0] === null);
// Trop grand se dit pour lui-même (05/12/2026, audit complet, part 1, B4).
verifie('saisie : trop grand, « 9 999 au plus »', prpSaisie('12000', true) === [null, '9 999 pièces au plus'] && prpSaisie('99999', false) === [null, 'une quantité de 9 999 au plus'] && prpSaisie('9999', true) === [9999.0, null] && prpSaisie('1.5', true)[1] === 'un nombre entier de pièces');
verifie('retrait passé : refusé s’il change, gardé s’il ne change pas (B3)', prpRetraitPasse('2026-12-03 10:00:00', '2026-12-03 11:30', '2026-12-05 12:00') && !prpRetraitPasse('2026-12-03 11:30:00', '2026-12-03 11:30', '2026-12-05 12:00') && !prpRetraitPasse('2026-12-06 10:00:00', '2026-12-03 11:30', '2026-12-05 12:00'));
verifie('retrait saisi : jour et heure', prpRetraitSaisi('2026-12-04 10:30') === '2026-12-04 10:30:00');
verifie('retrait saisi : illisible refusé', prpRetraitSaisi('demain') === null && prpRetraitSaisi('2026-02-30 10:00') === null && prpRetraitSaisi('2026-12-04 25:00') === null);
verifie('portion : en français', prpPortion('ONE_HALF') === '1/2' && prpPortion('one_quarter') === '1/4' && prpPortion('AUTRE') === 'AUTRE');
$l = prpLigne(['id' => 7, 'id_product' => 11, 'name' => 'Brioche', 'quantity' => '2.0000', 'unit_gross_price' => '4.50', 'product_portion_type' => 'ONE_HALF', 'options' => [['name' => 'Pain', 'value' => 'gris']], 'total_gross_value_after_discount' => '9.00']);
verifie('ligne : portion, options, montant', $l['portion'] === '1/2' && $l['options'] === ['Pain : gris'] && $l['quantite'] === 2.0 && $l['montant'] === 9.0 && $l['piece']);
$c = prpCommande(cmd(101, 5), 3);
verifie('commande : en production, du magasin, modifiable', $c['etat'] === 'production' && $c['canal'] === 'magasin' && $c['modifiable'] && $c['heure'] === '11:30' && $c['montant'] === 7.6 && $c['paiement'] === 'au retrait');
verifie('commande : d’un autre magasin, rien', prpCommande(cmd(102, 1, ['id_shop' => 9]), 3) === null);
$w = prpCommande(cmd(103, 1, ['channel' => 'webshop', 'webshop_payment_method' => 'stripe', 'webshop_payment_status' => 'pending', 'order_details' => ['payment' => ['method' => 'stripe', 'status' => 'pending']]]), 3);
verifie('webshop en attente de paiement : « attente », pas modifiable', $w['etat'] === 'attente' && $w['attente'] && !$w['modifiable']);
verifie('commande payée : un ticket', prpCommande(cmd(104, 1, ['id_transaction' => 900]), 3)['payee'] === true);
// Le détail du panel (04/12/2026, lot 4, audit A confort 22) : payeur, source, n° du ticket, totaux, remise, TVA des lignes.
$det = prpCommande(cmd(110, 1, ['id_transaction' => 51, 'products' => [['id' => 1, 'id_product' => 4, 'name' => 'Club', 'quantity' => '1', 'unit_gross_price' => '2.50', 'item_tax_perc' => '6.00',
    'total_tax_value_after_discount' => '0.11', 'total_gross_value_after_discount' => '2.00', 'weight_grams' => 180]],
    'order_details' => ['customer' => ['name' => 'Julie', 'address' => ['street' => 'Rue', 'street_number' => '1', 'postal_code' => '6041', 'city' => 'Gosselies']],
    'payer' => ['mode' => 'company', 'name' => 'Delta SRL', 'tax_number' => 'BE0712345678', 'email' => 'factures@exemple.test', 'address' => ['street' => 'Avenue', 'street_number' => '3', 'postal_code' => '6041', 'city' => 'Gosselies'], 'login' => 'x', 'password' => 'y'],
    'shopping_context' => ['mode' => 'office_offer', 'office_id' => 13, 'office_name' => 'Centrale', 'offer_id' => 1, 'offer_name' => 'Réunion'],
    'transaction' => ['id' => 51, 'ticket_key' => '1020002609180001'],
    'discount' => ['source' => 'OFFICE_OFFER', 'amount' => '0.50', 'voucher_code' => 'NOEL'], 'totals' => ['gross' => '2.00', 'net' => '1.89', 'tax' => '0.11', 'discount' => '0.50']]]), 3);
verifie('lot 4 : le payeur, la source, le ticket, les totaux, la remise', $det['payeurContact'] === ['email' => 'factures@exemple.test', 'adresse' => 'Avenue 3 6041 Gosselies'] && $det['source'] === 'offre du bureau'
    && $det['ticketN'] === '1020002609180001' && $det['totaux'] === ['net' => 1.89, 'tva' => 0.11, 'remise' => 0.5, 'remiseSource' => 'offre du bureau', 'bonAchat' => 'NOEL']
    && $det['contact']['adresse'] === 'Rue 1 6041 Gosselies' && $det['lignes'][0]['tvaMontant'] === 0.11 && $det['lignes'][0]['tva'] === 6.0 && $det['lignes'][0]['poids'] === 180, json_encode($det, JSON_UNESCAPED_UNICODE));
verifie('lot 4 : ni login ni mot de passe du payeur', !str_contains(json_encode($det), '"login"') && !str_contains(json_encode($det), 'password'));
verifie('lot 4 : sans payeur entreprise, pas de contact du payeur', prpCommande(cmd(111, 1), 3)['payeurContact'] === null);
verifie('lot 4 : les portions 3/4 et 2/3', prpPortion('THREE_QUARTERS') === '3/4' && prpPortion('TWO_THIRDS') === '2/3');
$R = prpResume([$c, $w, prpCommande(cmd(105, 2), 3), prpCommande(cmd(106, 1), 3)]);
verifie('résumé : l’attente ne compte pas', $R['commandes'] === 3 && $R['attente'] === 1 && $R['aPreparer'] === 2 && $R['prete'] === 1 && $R['montant'] === 22.8, json_encode($R));

echo "Un état, un calcul : la Liste et la Préparation (03/12/2026, audit des doublons, point 5)\n";
$now = '2026-12-03 12:00';
// La même commande, telle que la rendent les deux routes : client-orders (la Liste) et franchise/dashboard (la Préparation).
$liste = static fn (array $o) => $o + ['id' => 1, 'pick_up_datetime' => '2026-12-03 11:00:00', 'id_order_status' => 1, 'order_status' => 'new', 'is_webshop' => false,
    'id_transaction' => null, 'payment_status' => null, 'issuing_timestamp' => null, 'completion_timestamp' => null, 'non_collection_id_reason' => null];
$prepa = static fn (array $o) => $o + ['id' => 1, 'pick_up_datetime' => '2026-12-03 11:00:00', 'id_order_status' => 1, 'channel' => 'internal', 'order_details' => ['payment' => ['method' => 'shop']]];
$meme = static fn (array $a, array $b) => array_intersect_key($a, array_flip(['etat', 'texte', 'aPreparer', 'retard'])) === array_intersect_key($b, array_flip(['etat', 'texte', 'aPreparer', 'retard']));
foreach ([
    'nouvelle, l’heure passée' => [[], []],
    'en production' => [['id_order_status' => 5, 'order_status' => 'in_production'], ['id_order_status' => 5]],
    'prête' => [['id_order_status' => 2, 'order_status' => 'completed'], ['id_order_status' => 2]],
    'encaissée, l’heure passée' => [['id_transaction' => 55], ['order_details' => ['transaction' => ['id' => 55], 'payment' => ['method' => 'shop']]]],
    'encaissée d’avance, pour plus tard' => [['id_transaction' => 55, 'pick_up_datetime' => '2026-12-03 16:00:00'], ['id_transaction' => 55, 'pick_up_datetime' => '2026-12-03 16:00:00']],
    'webshop, paiement en ligne pas confirmé' => [['is_webshop' => true, 'payment_status' => 'pending'], ['channel' => 'webshop', 'order_details' => ['payment' => ['method' => 'stripe', 'status' => 'pending']]]],
    'pas retirée' => [['id_order_status' => 4, 'order_status' => 'unpicked'], ['id_order_status' => 4]],
] as $nom => [$a, $b]) {
    $A = $liste($a); $B = $prepa($b);
    $ea = cmdEtat($A, substr($A['pick_up_datetime'], 0, 16), $now); $eb = cmdEtat($B, substr($B['pick_up_datetime'], 0, 16), $now);
    verifie('même état des deux routes : ' . $nom . ' (' . $ea['texte'] . ')', $meme($ea, $eb), json_encode([$ea, $eb], JSON_UNESCAPED_UNICODE));
}
$e = cmdEtat($liste([]), '2026-12-03 11:00', $now);
verifie('nouvelle, l’heure passée : « à préparer », en retard', $e['etat'] === 'nouvelle' && $e['texte'] === 'à préparer' && $e['aPreparer'] && $e['retard']);
$e = cmdEtat($liste(['id_transaction' => 55]), '2026-12-03 11:00', $now);
verifie('encaissée l’heure passée : remise, hors de « à préparer »', $e['etat'] === 'remise' && !$e['aPreparer'] && !$e['retard']);
verifie('remise d’une livraison : « livrée »', cmdEtat($liste(['id_order_status' => 3]), '2026-12-03 11:00', $now, true)['texte'] === 'livrée');
verifie('paiement en attente : hors de « à préparer » ; commencée quand même : en production', !cmdEtat($liste(['is_webshop' => true, 'payment_status' => 'pending']), '2026-12-03 13:00', $now)['aPreparer']
    && cmdEtat($liste(['is_webshop' => true, 'payment_status' => 'pending', 'id_order_status' => 5]), '2026-12-03 13:00', $now)['etat'] === 'production');
verifie('payée au retrait, en attente : pas « paiement en attente »', cmdEtat($prepa(['channel' => 'webshop', 'order_details' => ['payment' => ['method' => 'pay_at_pickup', 'status' => 'pending']]]), '2026-12-03 13:00', $now)['etat'] === 'nouvelle');
verifie('annulée : à part', cmdEtat($liste(['non_collection_id_reason' => 2]), '2026-12-03 11:00', $now)['etat'] === 'annulee');
$t = prpCommande(cmd(107, 1, ['pick_up_datetime' => '2026-12-03 09:00:00', 'id_transaction' => 901]), 3, $now);
verifie('Préparation : encaissée l’heure passée, remise comme dans la Liste, plus modifiable ici', $t['etat'] === 'remise' && $t['etatTexte'] === 'remise' && !$t['aPreparer'] && !$t['modifiable']);
$n = prpCommande(cmd(108, 1, ['pick_up_datetime' => '2026-12-03 09:00:00']), 3, $now);
verifie('Préparation : nouvelle, l’heure passée : à préparer, en retard', $n['etat'] === 'nouvelle' && $n['etatTexte'] === 'à préparer' && $n['retard'] && $n['modifiable']);
$C3 = [$c, $w, $t, $n, prpCommande(cmd(109, 2), 3, $now)];
$R = prpResume($C3);
verifie('« à préparer » : le calcul commun (en production + nouvelle ; ni attente, ni remise, ni prête)', $R['aPreparer'] === 2 && $R['aPreparer'] === cmdEtatAPreparer($C3) && $R['remise'] === 1, json_encode($R));
$P = prpAProduireDe($C3);
verifie('« À produire » : les lignes des seules commandes à préparer, additionnées', count($P) === 1 && $P[0]['nom'] === 'Croissant' && $P[0]['quantite'] === 8.0, json_encode($P, JSON_UNESCAPED_UNICODE));

echo "La journée et le catalogue\n";
$GLOBALS['rep']['GET /panel/shops/3/franchise/dashboard?date=2026-12-03'] = [200, ['success' => true, 'data' => ['date' => '2026-12-03',
    'orders' => [cmd(101, 5), cmd(105, 2), cmd(106, 1, ['pick_up_datetime' => '2026-12-03 09:00:00'])], 'preparation_orders' => [['id' => 101], ['id' => 106]],
    'summary' => [], 'production' => [['id_product' => 11, 'name' => 'Croissant', 'quantity' => '8.0000', 'is_piece_based' => true, 'options' => []]],
    'settings' => ['configured' => true, 'cutoff_time' => '16:00:00', 'timezone' => 'Europe/Brussels', 'version' => 3, 'cutoff_passed' => false],
    'delivery' => ['routes' => [['id' => 7, 'name' => 'Tournée matin', 'start_time' => '09:30:00', 'order_count' => 1, 'sites' => [['id' => 71, 'offices' => [['id' => 42, 'site_id' => 71, 'name' => 'Bureau Test', 'orders' => [['id' => 101]]]]]]]], 'unassigned' => [['id' => 1]], 'invalid_assignments' => 2]]]];
$J = lit('jour', ['date' => '2026-12-03']);
verifie('jour : les commandes dans l’ordre du retrait', ($J['ok'] ?? false) && array_column($J['commandes'], 'id') === [106, 101, 105], json_encode(array_column($J['commandes'] ?? [], 'id')));
verifie('jour : à préparer, production, réglages', $J['aPreparerIds'] === [106, 101] && $J['production'][0]['quantite'] === 8.0 && $J['reglages']['heure'] === '16:00' && $J['reglages']['version'] === 3);
verifie('jour : la tournée et ses bureaux', $J['tournees'][0]['nom'] === 'Tournée matin' && $J['tournees'][0]['depart'] === '09:30' && $J['tournees'][0]['bureaux'][0]['nom'] === 'Bureau Test');
verifie('jour : à placer, affectations à revoir', $J['aPlacer'] === 1 && $J['invalides'] === 2);
$GLOBALS['jeton'] = null;
$J2 = lit('jour', ['date' => '2026-12-03']);
verifie('jour sans le compte du magasin : refus dit', empty($J2['ok']) && !empty($J2['refus']), json_encode($J2));
$GLOBALS['jeton'] = 'j';
// Part 3 de l'audit fonctionnel (04/12/2026), confort 7 : la fiche refusée dit de connecter le compte du magasin, pas le code de TF Buddy.
$GLOBALS['jeton'] = null;
[$Jn, $rn] = prpJourLu(3, '2026-12-03');
$tx = $Jn === null && !empty($rn['refus']) ? pclRefusDit($rn, 'les commandes du jour')['texte'] : '';
verifie('part 3, confort 7 : un refus de droit dit « connectez le compte TF Buddy du magasin »', str_contains($tx, 'Connectez le compte TF Buddy du magasin') && !str_contains($tx, 'HTTP'), $tx);
$GLOBALS['jeton'] = 'j';
// Confort 8 : la fiche de production dit qu'une commande payée dont l'heure est passée n'y est pas.
[$Jf] = prpJourLu(3, '2026-12-03');
$hf = is_array($Jf) ? prpDocProduction($Jf, ['nom' => 'Magasin test']) : '';
verifie('part 3, confort 8 : la fiche dit la règle des commandes payées passées', str_contains($hf, 'compte comme remise') && str_contains($hf, 'Croissant'));

$cat = [['id' => 11, 'name' => 'Croissant', 'category_name' => 'Viennoiserie', 'tax_val_perc' => '6', 'portion_price' => '1.90', 'is_piece_based' => 1, 'portions' => []],
    ['id' => 12, 'name' => 'Tarte Abricot', 'category_name' => 'Tartes', 'tax_val_perc' => '6', 'portion_price' => '23.80', 'portions' => [
        ['id' => 1, 'portion_type' => 'ONE_HALF', 'shop_price' => '11.90', 'is_ready_for_sale' => 1], ['id' => 2, 'portion_type' => 'ONE_QUARTER', 'shop_price' => '6.90', 'is_ready_for_sale' => 0]]],
    ['id' => 13, 'name' => 'Sans prix', 'tax_val_perc' => '6', 'portion_price' => null, 'portions' => []],
    ['id' => 14, 'name' => 'Fromage au poids', 'tax_val_perc' => '6', 'portion_price' => '24.00', 'is_piece_based' => 0, 'portions' => []]];
foreach (['2026-12-03', '2030-06-04'] as $d) { $GLOBALS['rep']['GET /shops/3/products/available?include=portions&date=' . $d] = [200, ['data' => $cat]]; }
$V = prpCatalogue(3, '2026-12-03');
verifie('catalogue : produit, portion en vente, pas de prix = absent', array_map('strval', array_keys($V)) === ['11', '14', '12:1'], json_encode(array_keys($V ?? [])));
verifie('catalogue : la portion garde son prix, au poids n’est pas à la pièce', $V['12:1']['prix'] === 11.9 && $V['12:1']['portion'] === '1/2' && $V['14']['piece'] === false);
$P = lit('produits', ['date' => '2026-12-03']);
verifie('produits : la liste', ($P['ok'] ?? false) && count($P['produits']) === 3);

echo "Les lignes saisies\n";
$avant = [prpLigne(['id' => 1010, 'id_product' => 11, 'name' => 'Croissant', 'quantity' => '4', 'unit_gross_price' => '1.90', 'item_tax_perc' => '6', 'is_piece_based' => true])];
[$L, $e] = prpLignesSaisies([['id' => 1010, 'quantite' => '6'], ['cle' => '12:1', 'quantite' => '1', 'prix' => '10,50']], $V, $avant);
verifie('ligne gardée : son produit, sa nouvelle quantité', $e === null && $L[0]['id'] === 1010 && $L[0]['id_product'] === 11 && $L[0]['quantity'] === 6.0 && $L[0]['total_gross_value_after_discount'] === 11.4, json_encode([$L, $e]));
verifie('ligne nouvelle : le catalogue, le prix changé', $L[1]['id_product'] === 12 && $L[1]['id_product_portion'] === 1 && $L[1]['product_portion_type'] === 'ONE_HALF' && $L[1]['unit_gross_price'] === 10.5 && !isset($L[1]['id']));
verifie('ligne d’une autre commande : refusée', prpLignesSaisies([['id' => 999, 'quantite' => '1']], $V, $avant)[0] === null);
verifie('produit pas en vente : refusé', prpLignesSaisies([['cle' => '13', 'quantite' => '1']], $V, [])[0] === null);
verifie('prix illisible : refusé', prpLignesSaisies([['cle' => '11', 'quantite' => '1', 'prix' => '-2']], $V, [])[0] === null);
verifie('aucune ligne : refusé', prpLignesSaisies([], $V, [])[1] === 'au moins un produit');
verifie('pièce décimale : refusée', prpLignesSaisies([['cle' => '11', 'quantite' => '1.5']], $V, [])[0] === null && prpLignesSaisies([['cle' => '14', 'quantite' => '0.350']], $V, [])[1] === null);

echo "Les écritures\n";
[$r, $code, $env] = ecrit('statut', ['id' => 101, 'de' => 5, 'vers' => 2]);
verifie('état : 5 → 2, l’état lu envoyé', ($r['ok'] ?? false) && $env === [['POST /panel/shops/3/franchise/orders/101/preparation-status', ['expected_status' => 5, 'target_status' => 2]]], json_encode([$r, $env]));
[$r, $code, $env] = ecrit('statut', ['id' => 101, 'de' => 1, 'vers' => 2]);
verifie('état : un saut refusé, rien n’est envoyé', $code === 400 && $env === []);
$GLOBALS['rep']['POST /panel/shops/3/franchise/orders/101/preparation-status'] = [409, ['description' => 'PREPARATION_STATUS_CONFLICT']];
[$r, $code] = ecrit('statut', ['id' => 101, 'de' => 5, 'vers' => 2]);
verifie('état : conflit → relire', $code === 409 && !empty($r['relire']), json_encode([$code, $r]));
unset($GLOBALS['rep']['POST /panel/shops/3/franchise/orders/101/preparation-status']);

$GLOBALS['rep']['GET /shops/3/clients?type=b2c'] = [200, ['data' => [['id' => 805, 'name' => 'Léa', 'surname' => 'Test', 'city' => 'Gosselies', 'phone' => '+32 470 11 22 33']]]];
$GLOBALS['rep']['GET /shops/3/clients?type=b2b'] = [200, ['data' => [['id' => 900, 'is_b2b' => 1, 'company_name' => 'Société Fictive']]]];
$GLOBALS['rep']['POST /client-orders'] = [201, ['data' => ['id' => 7001]]];
$cree = ['client' => 805, 'retrait' => '2030-06-04 10:30', 'commentaire' => 'emballer', 'bon' => 'PO-1', 'lignes' => [['cle' => '11', 'quantite' => '12'], ['cle' => '12:1', 'quantite' => '1', 'prix' => '10']]];
[$r, $code, $env] = ecrit('creer', $cree);
$b = $env[0][1] ?? [];
verifie('créer : la commande envoyée', ($r['ok'] ?? false) && $r['id'] === 7001 && $r['montant'] === 32.8 && ($env[0][0] ?? '') === 'POST /client-orders', json_encode([$code, $r]));
verifie('créer : le client, l’employé, le retrait, le bon', $b['id_client'] === 805 && $b['id_accepting_employee'] === 57 && $b['pick_up_datetime'] === '2030-06-04 10:30:00' && $b['po_hash'] === 'PO-1' && $b['comment'] === 'emballer' && count($b['products']) === 2);
[$r, $code, $env] = ecrit('creer', ['retrait' => '2020-01-01 10:00'] + $cree);
verifie('créer : retrait passé refusé', $code === 400 && $env === []);
[$r, $code, $env] = ecrit('creer', ['client' => 4242] + $cree);
verifie('créer : client d’ailleurs refusé', $code === 400 && $env === []);
[$r, $code, $env] = ecrit('creer', ['client' => 900] + $cree);
verifie('créer : une entreprise du magasin', ($r['ok'] ?? false) && $r['client'] === 'Société Fictive', json_encode($r));

// Les gardes d'une commande à changer : relue dans le hub, puis dans l'éditeur.
$GLOBALS['rep']['GET /panel/shops/3/franchise/orders/106'] = [200, ['data' => cmd(106, 1)]];
$GLOBALS['rep']['GET /client-orders/106?include=products'] = [200, ['data' => cmd(106, 1)]];
$GLOBALS['rep']['GET /panel/shops/3/franchise/orders/104'] = [200, ['data' => cmd(104, 5, ['id_transaction' => 900])]];
$GLOBALS['rep']['GET /client-orders/104?include=products'] = [200, ['data' => cmd(104, 5, ['id_transaction' => 900])]];
$GLOBALS['rep']['GET /panel/shops/3/franchise/orders/103'] = [200, ['data' => cmd(103, 1, ['channel' => 'webshop'])]];
$GLOBALS['rep']['GET /panel/shops/3/franchise/orders/105'] = [200, ['data' => cmd(105, 2)]];
$C = lit('commande', ['id' => '106']);
verifie('lire une commande : ses lignes, pas payée', ($C['ok'] ?? false) && $C['lignes'][0]['id'] === 1060 && $C['payee'] === false && $C['retrait'] === '2026-12-03 11:30');
verifie('commande du webshop : refusée', lit('commande', ['id' => '103'])['error'] !== null && http_response_code() === 409);
verifie('commande prête : refusée, relire', !empty(lit('commande', ['id' => '105'])['relire']));
verifie('commande inconnue : 404', isset(lit('commande', ['id' => '77'])['error']) && http_response_code() === 404);
[$r, $code, $env] = ecrit('modifier', ['id' => 106, 'retrait' => '2030-06-04 11:00', 'commentaire' => 'x', 'lignes' => [['id' => 1060, 'quantite' => '5'], ['cle' => '11', 'quantite' => '2']]]);
verifie('modifier : PATCH, la ligne gardée et la nouvelle', ($r['ok'] ?? false) && $env[0][0] === 'PATCH /client-orders/106' && $env[0][1]['products'][0]['id'] === 1060 && $env[0][1]['products'][0]['quantity'] === 5.0 && count($env[0][1]['products']) === 2, json_encode([$r, $env]));
[$r, $code, $env] = ecrit('modifier', ['id' => 106, 'retrait' => '2030-06-04 11:00']);
verifie('modifier sans lignes : la date et le commentaire seulement', ($r['ok'] ?? false) && !isset($env[0][1]['products']) && $env[0][1]['pick_up_datetime'] === '2030-06-04 11:00:00');
// Un retrait déplacé dans le passé est refusé, comme à la création ; inchangé, la commande d'hier se corrige encore (05/12/2026, audit complet, part 1, B3).
[$r, $code, $env] = ecrit('modifier', ['id' => 106, 'retrait' => '2026-12-03 10:00']);
verifie('modifier : retrait déplacé dans le passé, refusé, rien n’est envoyé', $code === 400 && $env === [] && str_contains((string) ($r['error'] ?? ''), 'déjà passé'), json_encode([$code, $r, $env], JSON_UNESCAPED_UNICODE));
[$r, $code, $env] = ecrit('modifier', ['id' => 106, 'retrait' => '2026-12-03 11:30', 'commentaire' => 'corrigé']);
verifie('modifier : retrait passé mais inchangé, envoyé', ($r['ok'] ?? false) && ($env[0][1]['pick_up_datetime'] ?? '') === '2026-12-03 11:30:00', json_encode([$code, $r, $env], JSON_UNESCAPED_UNICODE));
[$r, $code, $env] = ecrit('modifier', ['id' => 104, 'retrait' => '2030-06-04 11:00', 'lignes' => [['id' => 1040, 'quantite' => '9']]]);
verifie('payée : ses lignes ne changent pas', $code === 409 && $env === []);
[$r, $code, $env] = ecrit('supprimer', ['id' => 104]);
verifie('payée : ne se supprime pas', $code === 409 && $env === []);
[$r, $code, $env] = ecrit('supprimer', ['id' => 106]);
verifie('supprimer : DELETE', ($r['ok'] ?? false) && $env[0][0] === 'DELETE /client-orders/106');
[$r, $code, $env] = ecrit('supprimer', ['id' => 103]);
verifie('webshop : ne se supprime pas', $code === 409 && $env === []);
[$r, $code, $env] = ecrit('client', ['id' => 106, 'client' => 900]);
verifie('client : PATCH id_client', ($r['ok'] ?? false) && $env[0][1] === ['id_client' => 900]);
[$r, $code, $env] = ecrit('client', ['id' => 106, 'client' => 4242]);
verifie('client d’ailleurs : refusé', $code === 400 && $env === []);
[$r, $code, $env] = ecrit('bon', ['id' => 106, 'bon' => '']);
verifie('bon vide : retiré (null)', ($r['ok'] ?? false) && $env[0][1] === ['po_hash' => null]);

[$r, $code, $env] = ecrit('reglages', ['heure' => '15:00', 'fuseau' => 'Europe/Brussels', 'version' => 3]);
verifie('heure limite : avec la version lue', ($r['ok'] ?? false) && $env[0] === ['POST /panel/shops/3/franchise/preparation-settings', ['cutoff_time' => '15:00', 'timezone' => 'Europe/Brussels', 'version' => 3]]);
[$r, $code, $env] = ecrit('reglages', ['heure' => '15:00', 'fuseau' => 'Europe/Warsaw', 'version' => 3]);
verifie('lot 4 : un autre fuseau part tel quel', ($r['ok'] ?? false) && $env[0][1]['timezone'] === 'Europe/Warsaw' && $r['fuseau'] === 'Europe/Warsaw', json_encode([$r, $env]));
verifie('heure limite : illisible ou fuseau inconnu', ecrit('reglages', ['heure' => '25:00', 'version' => 3])[1] === 400 && ecrit('reglages', ['heure' => '15:00', 'fuseau' => 'Mars/Olympus', 'version' => 3])[1] === 400);
$GLOBALS['rep']['POST /panel/shops/3/franchise/preparation-settings'] = [409, ['description' => 'SETTINGS_VERSION_CONFLICT']];
[$r, $code] = ecrit('reglages', ['heure' => '15:00', 'version' => 2]);
verifie('heure limite : conflit → relire', $code === 409 && !empty($r['relire']));

echo "Le compte du magasin seul, et le bon (04/12/2026, audit fonctionnel, bloquant 1.1)\n";
$ecritures = [
    ['statut', ['id' => 101, 'de' => 5, 'vers' => 2], 'POST /panel/shops/3/franchise/orders/101/preparation-status'],
    ['creer', $cree, 'POST /client-orders'],
    ['modifier', ['id' => 106, 'retrait' => '2030-06-04 11:00'], 'PATCH /client-orders/106'],
    ['client', ['id' => 106, 'client' => 900], 'PATCH /client-orders/106'],
    ['bon', ['id' => 106, 'bon' => 'PO-2'], 'PATCH /client-orders/106'],
    ['supprimer', ['id' => 106], 'DELETE /client-orders/106'],
    ['reglages', ['heure' => '15:00', 'version' => 3], 'POST /panel/shops/3/franchise/preparation-settings'],
];
unset($GLOBALS['rep']['POST /panel/shops/3/franchise/preparation-settings']);
// Le jeton d'un autre magasin : 403, son texte tel quel, rien n'est lu ni envoyé.
$GLOBALS['charge'] = ['sub' => 58, 'id_shop' => 4];
foreach ($ecritures as [$a, $c, $k]) {
    [$r, $code, $env] = ecrit($a, $c);
    verifie($a . ' avec le jeton d’un autre magasin : 403, rien n’est envoyé', $code === 403 && str_contains((string) ($r['error'] ?? ''), 'autre magasin') && $env === [] && $GLOBALS['cockpit'] === [], json_encode([$code, $r, $env], JSON_UNESCAPED_UNICODE));
}
$GLOBALS['charge'] = ['sub' => 57, 'id_shop' => 3];
// Le compte du magasin refusé (session expirée, 401) : le cockpit n'est jamais essayé à sa place.
$avant = $GLOBALS['rep'];
foreach ($ecritures as [$a, $c, $k]) {
    $GLOBALS['rep'] = $avant; $GLOBALS['rep'][$k] = [401, ['description' => 'INVALID_TOKEN']];
    [$r, $code, $env] = ecrit($a, $c);
    verifie($a . ' refusé au magasin (401) : 403, dit expiré, le cockpit n’est pas essayé', $code === 403 && !empty($r['magasinExpire']) && str_contains($r['error'], 'expiré') && count($env) === 1 && $GLOBALS['cockpit'] === [], json_encode([$code, $r, $env, $GLOBALS['cockpit']], JSON_UNESCAPED_UNICODE));
}
// Sans réponse : issue incertaine, rien n'est rejoué.
foreach ($ecritures as [$a, $c, $k]) {
    $GLOBALS['rep'] = $avant; $GLOBALS['rep'][$k] = [0, null];
    [$r, $code, $env] = ecrit($a, $c);
    verifie($a . ' sans réponse : 504, issue incertaine, un seul envoi', $code === 504 && !empty($r['incertain']) && str_contains($r['error'], 'issue incertaine') && count($env) === 1 && $GLOBALS['cockpit'] === [], json_encode([$code, $r, $env], JSON_UNESCAPED_UNICODE));
}
$GLOBALS['rep'] = $avant;
// Le cas normal passe toujours, avec le compte du magasin seul.
foreach ($ecritures as [$a, $c, $k]) {
    [$r, $code, $env] = ecrit($a, $c);
    verifie($a . ' avec le bon compte : envoyé par le magasin', !empty($r['ok']) && ($env[0][0] ?? '') === $k && count($env) === 1 && $GLOBALS['cockpit'] === [], json_encode([$code, $r, $env], JSON_UNESCAPED_UNICODE));
}

echo "Sans le compte du magasin\n";
$GLOBALS['jeton'] = null;
foreach ([['statut', ['id' => 101, 'de' => 1, 'vers' => 5]], ['creer', $cree], ['modifier', ['id' => 106, 'retrait' => '2030-06-04 11:00']], ['client', ['id' => 106, 'client' => 900]],
    ['bon', ['id' => 106, 'bon' => 'PO-2']], ['supprimer', ['id' => 106]], ['reglages', ['heure' => '15:00', 'version' => 3]]] as [$a, $c]) {
    [$r, $code, $env] = ecrit($a, $c);
    verifie($a . ' : refusé, rien n’est envoyé', $code === 403 && $env === [] && $GLOBALS['cockpit'] === [] && !empty($r['refus']), json_encode([$code, $r]));
}
$GLOBALS['jeton'] = 'j';
[$r, $code] = ecrit('inconnue', []);
verifie('action inconnue : 404', $code === 404);
verifie('hors de la préparation : rien', prpRoute('GET', '/dashboard/commandes/jour') === null);

echo "Le code de la page (05/12/2026, audit complet, part 1)\n";
$js = (string) file_get_contents(__DIR__ . '/../public/dashboard/preparation.js');
verifie('A7 : une heure limite inchangée ne s’écrit pas', (bool) preg_match("/case 'coup-ok':.*?h === G\.heure && z === \(G\.fuseau \|\| 'Europe\/Brussels'\)\) \{ st\.coupure = null; rendre\(\); break; \}\s*ecrire\('reglages'/s", $js));
verifie('A8 : le jour et l’heure de Bruxelles (aujourd’hui, l’heure du retrait proposée)', str_contains($js, "timeZone: 'Europe/Brussels'") && str_contains($js, 'const AUJ = () => BXL().j;') && str_contains($js, 'BXL(new Date(Date.now() + 60 * 60000))') && !str_contains($js, 'd.getHours()).padStart(2, \'0\') + \':\' + String(d.getMinutes()).padStart(2, \'0\'); };'));
verifie('B5 retiré (18/12/2026, Sam : plus de phrase de résumé au-dessus des tableaux) : ni total ni commande en attente au-dessus de la liste, l’heure limite reste', !str_contains($js, '(sans ${R.attente}') && str_contains($js, '<span class="prp-coupure">${coup}'));
$css = (string) file_get_contents(__DIR__ . '/../public/dashboard/preparation.css') . file_get_contents(__DIR__ . '/../public/dashboard/production-tfb.css');
verifie('D4 : ni 500 ni 600 dans la Préparation et la Production', !preg_match('/font-weight:\s*[56]00/', $css));

echo "\n$ok ok, $ko KO\n";
exit($ko > 0 ? 1 : 0);
