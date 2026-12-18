#!/usr/bin/env php
<?php
declare(strict_types=1);
ob_start(); // http_response_code() des écritures, sans en-têtes déjà partis

/**
 * Tests de la Caisse (panel/src/caisse.php, 03/12/2026) — sans base, sans réseau.
 *
 *   php panel/bin/tests_caisse.php
 *
 * Les tickets (paiement, différé, client, facture, corrigé), leur rang dans la journée et le résumé du jour ; ce qui reste
 * à rendre d'un ticket et ce qui le bloque (facturé, à facturer, différé, tout rendu) ; les lignes d'une correction
 * (entières, pas plus que ce qui reste, les unités payées d'abord) ; les corrections et leur détail ; les paires du
 * Contrôle (l'explication en texte JSON, la comparaison des deux tickets, le paiement différent) ; les périodes ; puis les
 * écritures, avec un TF Buddy en doublure (le compte du magasin : ce qui est envoyé, et à quel chemin) et sans ce compte
 * (refus, rien n'est envoyé).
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
    public static function requete(string $m, string $p, ?array $b = null, int $t = 20): array { $GLOBALS['cockpit'][] = $m . ' ' . $p; return ['code' => 403, 'data' => ['description' => 'SHOP_TOKEN_REQUIRED'], 'erreur' => null]; }
    public static function getParallele(array $c, int $n = 4, int $t = 25): array { $o = []; foreach ($c as $k => $p) { $r = tfbmAppel('GET', $p); $o[$k] = $r !== null && $r['code'] === 200 ? $r['corps'] : null; } return $o; }
    public static function binaire(string $p): array { return [404, '', 'text/plain']; }
}
/** Le compte du magasin (tfb_magasin.php) : des réponses toutes faites par « méthode chemin » ; les envois, dans l'ordre. */
$GLOBALS['jeton'] = 'j'; $GLOBALS['rep'] = []; $GLOBALS['suite'] = []; $GLOBALS['envois'] = []; $GLOBALS['corpsTest'] = []; $GLOBALS['cockpit'] = []; $GLOBALS['lus'] = [];
$GLOBALS['charge'] = ['sub' => 57, 'id_shop' => 3];
function tfbmJeton(): ?string { return $GLOBALS['jeton']; }
function tfbmCharge(string $j): ?array { return $GLOBALS['charge']; }
function tfbmAppel(string $m, string $p, ?array $b = null, int $t = 25): ?array
{
    if ($GLOBALS['jeton'] === null) { return null; }
    if ($m !== 'GET') { $GLOBALS['envois'][] = [$m . ' ' . $p, $b]; } else { $GLOBALS['lus'][] = $p; }
    $r = !empty($GLOBALS['suite'][$m . ' ' . $p]) ? array_shift($GLOBALS['suite'][$m . ' ' . $p])
        : ($GLOBALS['rep'][$m . ' ' . $p] ?? ($m === 'GET' ? [404, ['description' => 'NOT_FOUND_TEST']] : [200, ['success' => true]]));
    return ['code' => $r[0], 'corps' => $r[1], 'erreur' => null, 'compte' => 'magasin'];
}
function setting(string $k, mixed $d = null): mixed { return $d; }
function body(): array { return $GLOBALS['corpsTest']; }
function journalAdd(string $a, string $k, ?string $p, string $m): void {}

require __DIR__ . '/../src/clients_panel.php';
require __DIR__ . '/../src/achats.php';
require __DIR__ . '/../src/caisse.php';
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
    $r = caiRoute('POST', '/dashboard/caisse/' . $action);
    return [$r, http_response_code(), $GLOBALS['envois']];
}

echo "Tickets\n";
$brut = [
    ['id' => 12, 'ticket_key' => '3202612020000012', 'insert_time' => '2026-12-02 13:05:10', 'total_gross_amount_after_discount' => 36.4, 'id_payment_type' => 0, 'deferral_payment' => 1,
        'id_client' => 800, 'client_name' => 'Bureau Delta SRL', 'is_client_b2b' => 1, 'will_be_invoiced' => 1, 'id_invoice' => null, 'discount_total_value' => 1.6, 'id_serving_method' => 2],
    ['id' => 10, 'ticket_key' => 'k10', 'insert_time' => '2026-12-02 07:02:00', 'total_gross_amount_after_discount' => '4.10', 'id_payment_type' => 1, 'id_serving_method' => 0,
        'correction_flags' => ['is_fully_corrected' => false], 'active_corrections_count' => 1],
    ['id' => 11, 'ticket_key' => 'k11', 'insert_time' => '2026-12-02 07:02:00', 'total_gross_amount_after_discount' => 9.5, 'id_payment_type' => 2, 'correction_flags' => ['is_fully_corrected' => true]],
    ['id' => 13, 'ticket_key' => 'k13', 'insert_time' => '2026-12-02 18:40:00', 'total_gross_amount_after_discount' => 20, 'id_payment_type' => 15, 'id_invoice' => 77, 'id_client' => 5, 'will_be_invoiced' => 1],
];
$T = caiRanger(array_map('caiTicket', $brut));
verifie('rangés par heure, numérotés dans la journée', array_column($T, 'id') === [10, 11, 12, 13] && array_column($T, 'n') === [1, 2, 3, 4]);
verifie('l’heure HH:MM', $T[0]['h'] === '07:02' && $T[0]['jour'] === '2026-12-02');
verifie('un différé est « différé », quel que soit son mode', $T[2]['paiement'] === 'différé' && $T[2]['differe']);
verifie('espèces, carte, webshop', $T[0]['paiement'] === 'espèces' && $T[1]['paiement'] === 'carte' && $T[3]['paiement'] === 'webshop');
verifie('client pro, facture requise', $T[2]['client'] === ['id' => 800, 'nom' => 'Bureau Delta SRL', 'pro' => true] && $T[2]['facture'] && $T[2]['facturee'] === null);
verifie('un client sans nom garde son numéro', $T[3]['client']['nom'] === 'client n° 5');
verifie('corrigé en partie, tout rendu', $T[0]['corrige'] === 'partie' && $T[1]['corrige'] === 'tout' && $T[2]['corrige'] === null);
verifie('sur place, à emporter, inconnu', $T[0]['surPlace'] === true && $T[2]['surPlace'] === false && $T[1]['surPlace'] === null);
$S = caiResume($T);
verifie('résumé : nombre, chiffre, panier', $S['n'] === 4 && abs($S['total'] - 70.0) < 0.001 && abs($S['panier'] - 17.5) < 0.001);
verifie('résumé : les paiements', $S['paiements']['espèces'] === 4.1 && $S['paiements']['carte'] === 9.5 && $S['paiements']['différé'] === 36.4 && $S['paiements']['webshop'] === 20.0);
verifie('résumé : à facturer ne compte pas le facturé', $S['aFacturer'] === 1 && $S['clients'] === 2 && $S['differes'] === 1 && $S['remises'] === 1 && $S['corriges'] === 2);
verifie('résumé d’un jour vide', caiResume([])['n'] === 0 && caiResume([])['panier'] === null);
verifie('un mode de paiement inconnu', caiPaiement(9) === 'autre (9)' && caiPaiement(null) === '—');
// Décision 20 de l'audit fonctionnel du 04/12/2026 : le n° 7 est Payonic (le rapport du jour de TF Buddy, payment_type_name),
// sur la ligne et au résumé, sa part à lui ; « autre (7) » avant.
$Tp = caiRanger(array_map('caiTicket', [['id' => 20, 'insert_time' => '2026-12-02 09:53:00', 'total_gross_amount_after_discount' => 3.7, 'id_payment_type' => 7],
    ['id' => 21, 'insert_time' => '2026-12-02 09:56:00', 'total_gross_amount_after_discount' => 11, 'id_payment_type' => 7], ['id' => 22, 'insert_time' => '2026-12-02 10:01:00', 'total_gross_amount_after_discount' => 2, 'id_payment_type' => 9]]));
$Sp = caiResume($Tp);
verifie('décision 20 : Payonic (n° 7) nommé, compté à part ; un n° inconnu reste « autre »', $Tp[0]['paiement'] === 'payonic' && $Tp[0]['idPaiement'] === 7
    && $Sp['paiements']['payonic'] === 14.7 && $Sp['paiements']['autre'] === 2.0 && array_keys($Sp['paiements']) === ['espèces', 'carte', 'webshop', 'payonic', 'différé', 'autre'], json_encode($Sp['paiements'], JSON_UNESCAPED_UNICODE));
$l = caiLigne(['product_name' => 'Club', 'product_portion_label' => 'grand', 'unit_gross_price' => 6.2, 'quantity' => 2, 'item_discount_value' => 0.4, 'total_gross_value_after_discount' => 12]);
verifie('une ligne de ticket, sa portion', $l === ['nom' => 'Club · grand', 'q' => 2.0, 'pu' => 6.2, 'remise' => 0.4, 'total' => 12.0]);

echo "Ce qui reste à rendre\n";
$etatBrut = ['transaction' => ['ticket_key' => 'k', 'insert_timestamp' => '2026-12-02 12:58:00', 'employee' => ['name' => 'Nadia'], 'payment' => ['id' => 2, 'name' => 'Carte'], 'totals' => ['gross' => 18.3]],
    'flags' => ['has_invoice' => false, 'will_be_invoiced' => false, 'is_deferred_payment' => false, 'is_fully_corrected' => false],
    'items' => [
        ['id_transaction_product' => 501, 'product_name_snapshot' => 'Club', 'unit_gross_price_snapshot' => 6.2, 'quantity_sold' => 2, 'quantity_corrected' => 0, 'quantity_available' => 2, 'gross_available' => 11.6],
        ['id_transaction_product' => 502, 'product_name_snapshot' => 'Café', 'unit_gross_price_snapshot' => 2.3, 'quantity_sold' => 3, 'quantity_corrected' => 1, 'quantity_available' => 2, 'gross_available' => 2.3,
            'return_allocation' => ['paid_available' => 1, 'gift_available' => 1]],
    ]];
$E = caiEtat($etatBrut);
verifie('l’en-tête : la personne, le paiement', $E['employe'] === 'Nadia' && $E['paiement'] === 'carte' && $E['idPaiement'] === 2 && $E['bloque'] === null);
verifie('ce que rend une unité (la remise comprise)', $E['lignes'][0]['parUnite'] === 5.8 && $E['lignes'][0]['reste'] === 2.0);
verifie('une unité offerte rend 0 € : la valeur sur les unités payées', $E['lignes'][1]['parUnite'] === 2.3 && $E['lignes'][1]['repartition'] && $E['lignes'][1]['offert'] === 1.0);
foreach ([['has_invoice', 'facturé'], ['will_be_invoiced', 'à facturer'], ['is_deferred_payment', 'paiement différé'], ['is_fully_corrected', 'tout le ticket']] as [$k, $mot]) {
    verifie('bloqué : ' . $k, str_contains((string) caiBloque([$k => true]), $mot));
}
[$I, $err] = caiCorrectionItems($E, [501 => 1, 502 => 2]);
verifie('les lignes d’une correction, les unités payées d’abord', $err === null && $I === [['id_transaction_product' => 501, 'quantity' => 1], ['id_transaction_product' => 502, 'quantity' => 2, 'return_allocation' => ['paid' => 1, 'gift' => 1]]], json_encode([$I, $err]));
verifie('ce qu’elle rendra (l’offerte : 0 €)', caiValeur($E, $I) === 8.1);
verifie('pas plus qu’il n’en reste', caiCorrectionItems($E, [501 => 3])[1] !== null);
// Une quantité décimale (un produit au poids), au gramme près (04/12/2026, E13, audit A bloquant 1 / erreur 8).
[$I, $err] = caiCorrectionItems($E, [501 => '1.5', 502 => 1.25]);
verifie('une quantité décimale passe telle quelle (pas de 0,001)', $err === null && $I[0]['quantity'] === 1.5 && $I[1]['quantity'] === 1.25 && $I[1]['return_allocation'] === ['paid' => 1, 'gift' => 0.25], json_encode([$I, $err]));
verifie('un entier part en entier (comme avant)', caiCorrectionItems($E, [501 => '2.000'])[0][0]['quantity'] === 2);
verifie('plus de trois décimales : refusé', str_contains((string) caiCorrectionItems($E, [501 => 1.0005])[1], '0,001'));
verifie('une décimale de plus qu’il n’en reste : refusée', caiCorrectionItems($E, [501 => 2.001])[1] !== null);
verifie('une ligne d’un autre ticket', caiCorrectionItems($E, [999 => 1])[1] !== null);
verifie('rien à rendre', caiCorrectionItems($E, [501 => 0])[1] !== null);
// Payé ou offert, au choix du magasin (04/12/2026, lot 4, audit A confort 15).
[$I, $err] = caiCorrectionItems($E, [502 => 1], [502 => 1]);
verifie('lot 4 : l’unité offerte rendue (0 €), à la demande', $err === null && $I[0]['return_allocation'] === ['paid' => 0, 'gift' => 1] && caiValeur($E, $I) === 0.0, json_encode([$I, $err]));
[$I, $err] = caiCorrectionItems($E, [502 => 2], [502 => 0]);
verifie('lot 4 : zéro offerte, deux payées : plus qu’il n’en reste de payées, refusé', $err !== null && str_contains($err, 'payé'), (string) $err);
[$I, $err] = caiCorrectionItems($E, [502 => 1], [502 => 5]);
verifie('lot 4 : les offertes bornées à la quantité rendue', $err === null && $I[0]['return_allocation'] === ['paid' => 0, 'gift' => 1]);
[$I, $err] = caiCorrectionItems($E, [502 => 2], []);
verifie('lot 4 : sans choix, les payées d’abord (comme avant)', $err === null && $I[0]['return_allocation'] === ['paid' => 1, 'gift' => 1]);

echo "Corrections\n";
$c = caiCorrection(['id' => 4, 'correction_number' => 'COR-3-2026-0014', 'created_at' => '2026-12-02 13:22:05', 'original_ticket_key' => 'k', 'original_insert_timestamp' => '2026-12-02 12:58:00',
    'employee_name' => 'Nadia', 'gross_delta' => -5.2, 'id_refund_payment_type' => 2, 'status' => 'SETTLED']);
verifie('une correction de la liste', $c['montant'] === 5.2 && $c['rendu'] === 'carte' && $c['statut'] === 'reglee' && $c['le'] === '2026-12-02 13:22');
$R = caiResumeCorrections([$c, array_merge($c, ['statut' => 'annulee', 'montant' => 9.0]), array_merge($c, ['rendu' => 'espèces', 'montant' => 2.9])]);
verifie('le résumé ne compte que les réglées', $R['reglees'] === 2 && $R['annulees'] === 1 && $R['rendu'] === 8.1 && $R['parMode'] === ['carte' => 5.2, 'espèces' => 2.9]);
$d = caiCorrectionDetail(['header' => ['id' => 4, 'correction_number' => 'COR', 'status' => 'CANCELLED', 'created_at' => '2026-12-02 13:22:05'], 'original_sale_snapshot' => ['id_original_transaction' => 12],
    'payment_snapshot' => ['original' => ['name' => 'Carte'], 'refund' => ['name' => 'Espèces']], 'totals' => ['gross_delta' => -5.2],
    'items' => [['product_name_snapshot' => 'Club', 'unit_gross_price_snapshot' => 6.2, 'original_quantity' => 2, 'quantity_corrected' => 1, 'gross_delta' => -5.2, 'return_allocation' => ['paid' => 1, 'gift' => 0]]],
    'events' => [['event_type' => 'CREATED', 'reason' => 'Sandwich tombé', 'created_at' => '2026-12-02 13:22:05'], ['event_type' => 'CANCELLED', 'reason' => 'Erreur', 'created_at' => '2026-12-02 14:00:00']]]);
$d2 = caiCorrectionDetail(['header' => ['id' => 5, 'status' => 'CANCELLED', 'created_at' => '2026-12-02 13:22:05'], 'reason' => 'Mauvais produit', 'author' => ['name' => 'Nadia', 'email' => 'nadia@exemple.test'],
    'disposition' => 'RETURN_TO_STOCK', 'totals' => ['gross_delta' => -5.2, 'tax_delta' => -0.29, 'net_delta' => -4.91, 'discount_delta' => -0.4],
    'items' => [['product_name_snapshot' => 'Club', 'unit_gross_price_snapshot' => 6.2, 'item_tax_perc_snapshot' => 6, 'net_delta' => -4.91, 'rounding_adjustment' => 0.01, 'original_quantity' => 2, 'quantity_corrected' => 1, 'gross_delta' => -5.2]],
    'cancellation' => ['cancelled_at' => '2026-12-02 14:00:00', 'cancelled_by_employee_name' => 'Sam', 'cancel_reason' => 'Erreur']]);
verifie('lot 4 : le détail dit qui, le produit, HT, TVA, remise, arrondi et l’annulation', $d2['par'] === 'Nadia' && $d2['produit'] === 'RETURN_TO_STOCK' && $d2['net'] === 4.91 && $d2['remise'] === 0.4 && $d2['motif'] === 'Mauvais produit'
    && $d2['lignes'][0]['tva'] === 6.0 && $d2['lignes'][0]['net'] === 4.91 && $d2['lignes'][0]['arrondi'] === 0.01 && $d2['annulee'] === ['le' => '2026-12-02 14:00', 'par' => 'Sam', 'motif' => 'Erreur'], json_encode($d2, JSON_UNESCAPED_UNICODE));
verifie('lot 4 : l’e-mail de l’auteur ne sort pas', !str_contains(json_encode($d2), 'exemple.test'));
verifie('lot 4 : une période libre, selon la vente', caiPeriodeCorrections(['du' => '2026-10-03', 'au' => '2026-11-20', 'selon' => 'vente'], '2026-12-04') === [null, '2026-10-03', '2026-11-20', 'vente']);
verifie('lot 4 : un mois reste un mois', caiPeriodeCorrections(['mois' => '2026-11'], '2026-12-04') === ['2026-11', '2026-11-01', '2026-11-30', 'correction']);
verifie('lot 4 : plus d’un an : refusé', caiPeriodeCorrections(['du' => '2025-01-01', 'au' => '2026-12-01'], '2026-12-04') === null);
verifie('le détail : le motif est celui de la création', $d['motif'] === 'Sandwich tombé' && $d['statut'] === 'annulee' && $d['transaction'] === 12 && count($d['historique']) === 2 && $d['rendu'] === 'espèces');

echo "Contrôle\n";
$alerte = ['id' => 7, 'match_type' => 'EXACT_PRODUCTS_AND_QUANTITIES', 'business_date' => '2026-12-02', 'transaction_id_1' => 10, 'transaction_id_2' => 11,
    'transaction_1_payment_name' => 'Espèces', 'transaction_1_payment_type_id' => 1, 'transaction_2_payment_name' => 'Carte', 'transaction_2_payment_type_id' => 2,
    'explanation_json' => json_encode(['time_difference_seconds' => 70, 'common_products' => [['id_product' => 1, 'product_name' => 'Club', 'transaction_1_quantity' => 1, 'transaction_2_quantity' => 1]],
        'quantity_differences' => [['id_product' => 2, 'product_name' => 'Café', 'transaction_1_quantity' => 1, 'transaction_2_quantity' => 2]],
        'different_products' => [['id_product' => 3, 'product_name' => 'Au chocolat', 'transaction_1_quantity' => 0, 'transaction_2_quantity' => 1], ['id_product' => 4, 'product_name' => 'Brioche', 'transaction_1_quantity' => 1, 'transaction_2_quantity' => 0]]]),
    'employee_display_name' => 'Nadia', 'device_name' => 'Caisse 1', 'status' => 'NEW', 'severity_score' => 92];
$a = caiAlerte($alerte);
verifie('une paire : le type, le jour, l’écart', $a['type'] === 'exact' && $a['jour'] === '2026-12-02' && $a['ecart'] === 70 && $a['statut'] === 'NEW' && $a['score'] === 92);
verifie('payée autrement (espèces, puis carte)', $a['paiementDifferent'] && $a['t1']['paiement'] === 'espèces' && $a['t2']['paiement'] === 'carte');
verifie('la comparaison des deux tickets', array_map(static fn ($l) => $l['nom'] . ':' . $l['diff'], $a['lignes']) === ['Au chocolat:plus', 'Brioche:moins', 'Café:autre', 'Club:pareil']);
verifie('le même paiement n’est pas « différent »', !caiAlerte(array_merge($alerte, ['transaction_2_payment_type_id' => 1]))['paiementDifferent']);
verifie('le drapeau mismatch de TF Buddy l’emporte', caiAlerte(array_merge($alerte, ['explanation' => ['payment' => ['mismatch' => false]]]))['paiementDifferent'] === false);
$a2 = caiAlerte(array_merge($alerte, ['id_employee' => 57, 'detected_at' => '2026-12-02 18:04:11', 'explanation' => ['payment' => ['both_cash' => true, 'mismatch' => false]]]));
verifie('lot 4 : le vendeur, la détection, les deux en espèces', $a2['idPar'] === 57 && $a2['detecteLe'] === '2026-12-02 18:04' && $a2['especes'] === true && $a['especes'] === false);
verifie('lot 4 : le statut Ignorée est gardé', caiAlerte(array_merge($alerte, ['status' => 'ignored']))['statut'] === 'IGNORED');
verifie('un statut inconnu : à vérifier', caiAlerte(array_merge($alerte, ['status' => 'X']))['statut'] === 'NEW');
verifie('l’enveloppe data.data.alerts', count(caiAlertes(['success' => true, 'data' => ['data' => ['alerts' => [$alerte, $alerte]]]])) === 2 && count(caiAlertes(['data' => [$alerte]])) === 1);
verifie('une période : par défaut aujourd’hui, remise dans l’ordre', caiPeriode('', '', '2026-12-03') === ['2026-12-03', '2026-12-03', 1] && caiPeriode('2026-12-03', '2026-12-01', '2026-12-03') === ['2026-12-01', '2026-12-03', 3]);
verifie('une période de plus de 31 jours : refusée', caiPeriode('2026-10-01', '2026-12-01', '2026-12-03') === null);
verifie('un mois : ses bornes', caiMois('2026-02', '2026-12-03') === ['2026-02', '2026-02-01', '2026-02-28'] && caiMois('n’importe', '2026-12-03')[0] === '2026-12');
verifie('la clé d’idempotence de l’écran est gardée', caiCle('0B8F6F1E-2F0C-4C6E-9A51-3B2D1F0A9C11') === '0b8f6f1e-2f0c-4c6e-9a51-3b2d1f0a9c11' && caiCle('x') !== 'x');

echo "Écritures\n";
$GLOBALS['rep'] = [
    'GET /transactions/12' => [200, ['id' => 12, 'id_shop' => 3, 'id_client' => 800, 'id_invoice' => null]],
    'GET /transactions/13' => [200, ['id' => 13, 'id_shop' => 3, 'id_client' => 5, 'id_invoice' => 77]],
    'GET /transactions/40' => [200, ['id' => 40, 'id_shop' => 4]],
    'GET /transactions/12/correction-state' => [200, ['success' => true, 'data' => $etatBrut]],
    'POST /transactions/12/corrections' => [201, ['success' => true, 'data' => ['header' => ['id' => 9, 'correction_number' => 'COR-3-2026-0015']]]],
    'GET /shops/3/clients?type=b2b' => [200, [['id' => 800, 'is_b2b' => 1, 'company_name' => 'Bureau Delta SRL', 'tax_number' => 'BE0712345678']]],
    'GET /shops/3/clients?type=b2c' => [200, [['id' => 1001, 'is_b2b' => 0, 'name' => 'Julie', 'surname' => 'Martin']]],
    'GET /sales-corrections/9' => [200, ['success' => true, 'data' => ['header' => ['id' => 9, 'correction_number' => 'COR-9', 'status' => 'SETTLED'], 'original_sale_snapshot' => ['id_original_transaction' => 12]]]],
    'GET /sales-corrections/8' => [200, ['success' => true, 'data' => ['header' => ['id' => 8, 'status' => 'CANCELLED'], 'original_sale_snapshot' => ['id_original_transaction' => 12]]]],
    'GET /sales-corrections/7' => [200, ['success' => true, 'data' => ['header' => ['id' => 7, 'status' => 'SETTLED'], 'original_sale_snapshot' => ['id_original_transaction' => 40]]]],
];
[$r, $code, $env] = ecrit('rattacher', ['id' => 12, 'client' => 800, 'facture' => true]);
verifie('rattacher : id_client seul, puis facture requise (comme le panel)', $r['ok'] && $env === [['PATCH /transactions/12', ['id_client' => 800]], ['PATCH /transactions/12', ['will_be_invoiced' => 1]]], json_encode($env));
[$r, $code, $env] = ecrit('rattacher', ['id' => 12, 'client' => 4242]);
verifie('rattacher un client d’ailleurs : refusé, rien n’est envoyé', $code === 400 && $env === []);
[$r, $code, $env] = ecrit('rattacher', ['id' => 12, 'client' => 0, 'facture' => true]);
verifie('retirer le client (pas de facture requise) : id_client seul', $env === [['PATCH /transactions/12', ['id_client' => null]]], json_encode($env));
[$r, $code, $env] = ecrit('rattacher', ['id' => 13, 'client' => 800]);
verifie('un ticket facturé ne change plus de client', $code === 409 && $env === []);
[$r, $code, $env] = ecrit('rattacher', ['id' => 40, 'client' => 800]);
verifie('le ticket d’un autre magasin : ni lu ni changé', $code === 404 && $env === []);
[$r, $code, $env] = ecrit('facture', ['id' => 12, 'facture' => false]);
verifie('facture requise : non', $env[0] === ['PATCH /transactions/12', ['will_be_invoiced' => 0]]);
[$r, $code, $env] = ecrit('remarque', ['id' => 13, 'remarque' => str_repeat('a', 300)]);
verifie('une remarque, même sur un ticket facturé, coupée à 255', $r['ok'] && mb_strlen($env[0][1]['remark']) === 255);
$cor = ['id' => 12, 'motif' => 'Sandwich tombé', 'rembourse' => 2, 'produit' => 'waste', 'lignes' => [501 => 1], 'cle' => '0b8f6f1e-2f0c-4c6e-9a51-3b2d1f0a9c11'];
[$r, $code, $env] = ecrit('corriger', $cor);
verifie('corriger : ce qui part chez TF Buddy', $r['ok'] && $env[0][0] === 'POST /transactions/12/corrections'
    && $env[0][1] === ['reason' => 'Sandwich tombé', 'id_refund_payment_type' => 2, 'disposition' => 'WASTE', 'idempotency_key' => '0b8f6f1e-2f0c-4c6e-9a51-3b2d1f0a9c11', 'items' => [['id_transaction_product' => 501, 'quantity' => 1]]], json_encode($env));
verifie('corriger : le numéro et le montant', $r['correction'] === ['id' => 9, 'numero' => 'COR-3-2026-0015'] && $r['montant'] === 5.8);
[$r, $code, $env] = ecrit('corriger', array_merge($cor, ['motif' => ' ']));
verifie('corriger sans motif : refusé', $code === 400 && $env === []);
[$r, $code, $env] = ecrit('corriger', array_merge($cor, ['rembourse' => 0]));
verifie('rembourser en « non payé » : refusé', $code === 400 && $env === []);
[$r, $code, $env] = ecrit('corriger', array_merge($cor, ['lignes' => [501 => 5]]));
verifie('rendre plus qu’il n’en reste : refusé', $code === 400 && $env === []);
$GLOBALS['rep']['GET /transactions/12/correction-state'] = [200, ['data' => array_merge($etatBrut, ['flags' => ['will_be_invoiced' => true]])]];
[$r, $code, $env] = ecrit('corriger', $cor);
verifie('un ticket à facturer ne se corrige pas ici', $code === 409 && $env === [] && str_contains($r['error'], 'note de crédit'));
$GLOBALS['rep']['GET /transactions/12/correction-state'] = [200, ['data' => $etatBrut]];
$GLOBALS['rep']['POST /transactions/12/corrections'] = [409, ['status' => 'error', 'description' => 'IDEMPOTENCY_KEY_REUSED']];
[$r, $code] = ecrit('corriger', $cor);
verifie('un second envoi de la même correction : dit au magasin', $code === 409 && str_contains($r['error'], 'déjà été enregistrée'));
[$r, $code, $env] = ecrit('annuler', ['id' => 9, 'motif' => 'Erreur de ticket']);
verifie('annuler une correction, avec son motif', $r['ok'] && $env[0] === ['POST /sales-corrections/9/cancel', ['reason' => 'Erreur de ticket']]);
[$r, $code, $env] = ecrit('annuler', ['id' => 8, 'motif' => 'Erreur de ticket']);
verifie('une correction déjà annulée', $code === 409 && $env === []);
[$r, $code, $env] = ecrit('annuler', ['id' => 7, 'motif' => 'Erreur de ticket']);
verifie('la correction d’un autre magasin', $code === 404 && $env === []);
[$r, $code, $env] = ecrit('annuler', ['id' => 9, 'motif' => '']);
verifie('annuler sans motif : refusé', $code === 400 && $env === []);
$GLOBALS['rep']['POST /panel/sales-anomalies/detect'] = [200, ['success' => true, 'data' => ['data' => ['summary' => ['detected' => 20, 'created' => 7, 'duplicates_skipped' => 13, 'pairs_evaluated' => 900]]]]];
[$r, $code, $env] = ecrit('analyser', ['du' => '2026-12-01', 'au' => '2026-12-03', 'fenetre' => 3]);
verifie('analyser : la période et la fenêtre', $env[0] === ['POST /panel/sales-anomalies/detect', ['date_from' => '2026-12-01', 'date_to' => '2026-12-03', 'window_minutes' => 3, 'dry_run' => false]]);
verifie('analyser : le résumé', $r['trouvees'] === 20 && $r['nouvelles'] === 7 && $r['dejaVues'] === 13 && $r['comparees'] === 900);
[$r, $code] = ecrit('analyser', ['du' => '2026-09-01', 'au' => '2026-12-03']);
verifie('analyser plus de 31 jours : refusé', $code === 400);
[$r, $code, $env] = ecrit('analyser', ['du' => '2026-12-01', 'au' => '2026-12-03', 'fenetre' => 60]);
verifie('lot 4 : une fenêtre de 60 minutes passe', $env[0][1]['window_minutes'] === 60, json_encode($env));
[$r, $code, $env] = ecrit('analyser', ['du' => '2026-12-01', 'au' => '2026-12-03', 'fenetre' => 600]);
verifie('lot 4 : au-delà de 60 minutes : 60', ($env[0][1]['window_minutes'] ?? null) === 60 || $code === 400, json_encode([$code, $env]));
[$r, $code, $env] = ecrit('statut', ['id' => 7, 'statut' => 'false_positive']);
verifie('classer une paire', $env[0] === ['PATCH /panel/sales-anomalies/7/status', ['status' => 'FALSE_POSITIVE']]);
[$r, $code] = ecrit('statut', ['id' => 7, 'statut' => 'PEUT-ETRE']);
verifie('un statut inconnu : refusé', $code === 400);

echo "Ventes, caisse, commandes (04/12/2026, audit fonctionnel, part 3)\n";
// Confort 2 : la portion n'est pas répétée quand le nom la porte déjà.
verifie('confort 2 : « — 1/2 » dans le nom, pas de « · 1/2 » en plus', caiNomPortion('Pommes Parisienne — 1/2', '1/2') === 'Pommes Parisienne — 1/2');
verifie('confort 2 : un nom sans sa portion la reçoit', caiNomPortion('Club', '1/2') === 'Club · 1/2' && caiNomPortion('Club', '') === 'Club');
$Ep = caiEtat(['items' => [['id_transaction_product' => 1, 'product_name_snapshot' => 'Cougnou — 1/4', 'product_portion_label' => '1/4', 'quantity_available' => 1, 'gross_available' => 2]]]);
verifie('confort 2 : dans ce qui reste à rendre aussi', $Ep['lignes'][0]['nom'] === 'Cougnou — 1/4', $Ep['lignes'][0]['nom']);
// Différent 3 : le paiement dans les mots de la liste, par son numéro ou son code ; un autre garde son nom.
verifie('différent 3 : CASH, CARD, WEBSHOP en mots', caiPaiementDe(['name' => 'CASH']) === [1, 'espèces'] && caiPaiementDe(['name' => 'CARD']) === [2, 'carte'] && caiPaiementDe(['code' => 'WEBSHOP', 'name' => 'Webshop']) === [15, 'webshop']);
verifie('différent 3 : le numéro donné l’emporte sur le nom', caiPaiementDe(['name' => 'CARD'], 1) === [1, 'espèces'] && caiPaiementDe(null, 2) === [2, 'carte']);
verifie('différent 3 : un mode inconnu garde son nom, en minuscules ; PAYONIC est le n° 7 (décision 20)', caiPaiementDe(['name' => 'SUMUP']) === [null, 'sumup'] && caiPaiementDe(['name' => 'PAYONIC']) === [7, 'payonic'] && caiPaiementDe(null) === [null, '']);
$d3 = caiCorrectionDetail(['header' => ['id' => 6, 'status' => 'SETTLED'], 'id_refund_payment_type' => 1, 'payment_snapshot' => ['original' => ['name' => 'CARD'], 'refund' => ['name' => 'CASH']]]);
verifie('différent 3 : le détail dit « carte » et « espèces »', $d3['payeEn'] === 'carte' && $d3['rendu'] === 'espèces', json_encode($d3, JSON_UNESCAPED_UNICODE));
// Différent 3 : le PDF composé porte l'employé, ce que devient le produit, la TVA et le HT de chaque ligne.
$doc = caiDocCorrection(array_merge($d2, ['statut' => 'reglee', 'numero' => 'COR-3-2026-0014', 'payeEn' => 'carte', 'rendu' => 'espèces', 'venteLe' => '2026-12-02 12:58', 'ticket' => 'k']), ['nom' => 'Magasin test']);
verifie('différent 3 : le PDF composé dit qui, le produit, la TVA et le HT', str_contains($doc['html'], 'Faite par') && str_contains($doc['html'], 'Nadia') && str_contains($doc['html'], 'remis en stock')
    && str_contains($doc['html'], '6' . "\u{00A0}" . '%') && str_contains($doc['html'], '4,91') && str_contains($doc['html'], 'payée en carte') && !str_contains($doc['html'], 'Offert'));
// Confort 3 : la valeur rendue sur la valeur qui reste, sans arrondir l'unité d'abord.
$Ev = caiEtat(['items' => [['id_transaction_product' => 7, 'product_name_snapshot' => 'Tarte', 'quantity_available' => 3, 'gross_available' => 9.5]]]);
verifie('confort 3 : 3 unités sur 9,50 € rendent 9,50 € (pas 3 × 3,17)', caiValeur($Ev, [['id_transaction_product' => 7, 'quantity' => 3]]) === 9.5 && caiValeur($Ev, [['id_transaction_product' => 7, 'quantity' => 2]]) === 6.33);
// Différent 2 : les filtres du Contrôle, pour l'original (les mots de TF Buddy) et pour le composé (les mêmes paires que l'écran).
$f = caiFiltresControle(['cf' => 'pm', 'statut' => 'new', 'ressemblance' => 'exact', 'par' => ' Nadia ', 'idPar' => '12', 'score' => '70']);
verifie('différent 2 : les filtres lus', $f === ['cf' => 'pm', 'statut' => 'NEW', 'type' => 'exact', 'par' => 'Nadia', 'idPar' => 12, 'score' => 70], json_encode($f));
verifie('différent 2 : des filtres inconnus sont ignorés', caiFiltresControle(['cf' => 'x', 'statut' => 'PEUT-ETRE', 'ressemblance' => 'EXACT', 'idPar' => '1; DROP', 'score' => '55']) === ['cf' => 'tout', 'statut' => '', 'type' => '', 'par' => '', 'idPar' => null, 'score' => 0]);
verifie('différent 2 : passés à report.pdf comme le panel', caiFiltresTfb($f) === ['status' => 'NEW', 'match_type' => 'EXACT_PRODUCTS_AND_QUANTITIES', 'payment_mismatch' => 'same_products_quantities_different_payment', 'id_employee' => 12, 'min_severity_score' => 70]);
verifie('différent 2 : « à vérifier » seul : status NEW', caiFiltresTfb(caiFiltresControle(['cf' => 'nv'])) === ['status' => 'NEW'] && caiFiltresTfb(caiFiltresControle([])) === []);
$Pz = [['statut' => 'NEW', 'type' => 'exact', 'par' => 'Nadia', 'score' => 80, 'paiementDifferent' => true], ['statut' => 'NEW', 'type' => 'qte', 'par' => 'Nadia', 'score' => 95, 'paiementDifferent' => true],
    ['statut' => 'REVIEWED', 'type' => 'exact', 'par' => 'Zoé', 'score' => 90, 'paiementDifferent' => false], ['statut' => 'NEW', 'type' => 'exact', 'par' => 'Nadia', 'score' => 40, 'paiementDifferent' => true]];
verifie('différent 2 : le composé garde les paires de l’écran', caiFiltrerPaires($Pz, $f) === [$Pz[0]] && count(caiFiltrerPaires($Pz, caiFiltresControle(['cf' => 'pm']))) === 3
    && caiFiltrerPaires($Pz, caiFiltresControle(['cf' => 'mp'])) === [$Pz[2]] && count(caiFiltrerPaires($Pz, caiFiltresControle([]))) === 4);
verifie('différent 2 : les filtres en mots, pour l’en-tête', caiFiltresTexte($f) === 'paiement différent · à vérifier · mêmes produits, mêmes quantités · Nadia · score 70 et plus' && caiFiltresTexte(caiFiltresControle([])) === '', caiFiltresTexte($f));
// Différent 7 : les refus nommés du panel, dits au magasin.
$GLOBALS['rep']['GET /transactions/12/correction-state'] = [200, ['data' => $etatBrut]];
foreach (['CORRECTION_QTY_EXCEEDED' => 'dépasse', 'TRANSACTION_WILL_BE_INVOICED' => 'factur', 'LOYALTY_CORRECTION_ALLOCATION_REQUIRED' => 'offert'] as $codeT => $mot) {
    $GLOBALS['rep']['POST /transactions/12/corrections'] = [422, ['status' => 'error', 'description' => $codeT]];
    [$r, $code] = ecrit('corriger', $cor);
    verifie('différent 7 : ' . $codeT . ' : 409, en clair, à relire', $code === 409 && !empty($r['relire']) && str_contains(mb_strtolower($r['error']), $mot) && !str_contains($r['error'], $codeT), json_encode([$code, $r], JSON_UNESCAPED_UNICODE));
}
$GLOBALS['rep']['POST /transactions/12/corrections'] = [201, ['success' => true, 'data' => ['header' => ['id' => 9, 'correction_number' => 'COR-3-2026-0015']]]];
// Confort 4 : rattacher comme le panel, « facture requise » à part et seulement s'il change ; sans client, elle tombe d'abord.
$GLOBALS['rep']['GET /transactions/14'] = [200, ['id' => 14, 'id_shop' => 3, 'id_client' => 800, 'will_be_invoiced' => 1, 'id_invoice' => null]];
[$r, $code, $env] = ecrit('rattacher', ['id' => 14, 'client' => 800, 'facture' => true]);
verifie('confort 4 : facture requise déjà là : le client seul', $r['ok'] && $env === [['PATCH /transactions/14', ['id_client' => 800]]], json_encode($env));
[$r, $code, $env] = ecrit('rattacher', ['id' => 14, 'client' => 0, 'facture' => false]);
verifie('confort 4 : retirer le client : facture requise tombe d’abord', $r['ok'] && $env === [['PATCH /transactions/14', ['will_be_invoiced' => 0]], ['PATCH /transactions/14', ['id_client' => null]]], json_encode($env));
$GLOBALS['suite']['PATCH /transactions/12'] = [[200, ['success' => true]], [422, ['status' => 'error', 'description' => 'VALIDATION_ERROR']]];
[$r, $code, $env] = ecrit('rattacher', ['id' => 12, 'client' => 800, 'facture' => true]);
verifie('confort 4 : la seconde écriture refusée : dit, à relire, rien de rejoué', $code !== 200 && empty($r['ok']) && !empty($r['relire']) && str_starts_with($r['error'], 'Le ticket est rattaché à son client') && count($env) === 2, json_encode([$code, $r, $env], JSON_UNESCAPED_UNICODE));
$GLOBALS['suite'] = [];
$GLOBALS['suite']['PATCH /transactions/12'] = [[200, ['success' => true]], [0, null]];
[$r, $code, $env] = ecrit('rattacher', ['id' => 12, 'client' => 800, 'facture' => true]);
verifie('confort 4 : la seconde sans réponse : issue incertaine, un envoi chacune', $code === 504 && !empty($r['incertain']) && str_contains($r['error'], 'issue incertaine') && count($env) === 2, json_encode([$code, $r, $env], JSON_UNESCAPED_UNICODE));
$GLOBALS['suite'] = [];
$GLOBALS['envois'] = []; http_response_code(200);

echo "La reprise du 04/12/2026 (audit A)\n";
// Erreur 10 : le n° de ticket se cherche dans TF Buddy, tous mois confondus.
$GLOBALS['jeton'] = 'j';
$GLOBALS['rep']['GET /shops/3/sales-corrections?' . http_build_query(['per_page' => 100, 'ticket_key' => '3202612020000012', 'page' => 1])] = [200, ['success' => true, 'data' => ['items' => [], 'pagination' => ['total_pages' => 1]]]];
$_GET = ['shop' => 3, 'mois' => '2026-12', 'ticket' => '3202-6120 2000 0012'];
$r = caiRoute('GET', '/dashboard/caisse/corrections');
verifie('un n° de ticket : cherché dans TF Buddy (ticket_key), sans borne de mois', ($r['ok'] ?? false) && $r['ticket'] === '3202612020000012', json_encode($r));
// Gênant 14 : sur place, à emporter, livraison.
verifie('sur place, à emporter, livraison : sommés heure par heure', caiServiceDe([['eat_in_qty' => 3, 'take_away_qty' => '10', 'delivery_qty' => 1], ['eat_in_qty' => 2, 'take_away_qty' => 4], 'x']) === ['surPlace' => 5, 'emporter' => 14, 'livraison' => 1]);
verifie('aucune heure lisible : rien', caiServiceDe([]) === null && caiServiceDe(null) === null && caiServiceDe([['income' => 4]]) === null);
// Gênant 13 : le coût incomplet et ses raisons (le contrat du panel : PartialSalesCostTest).
verifie('un coût complet (ou une API plus ancienne) : complet', caiCoutDe(['cost_complete' => true]) === ['complet' => true] && caiCoutDe(['material_cost' => 0]) === ['complet' => true]);
$K = caiCoutDe(['cost_complete' => false, 'cost_details' => ['line_count' => 3, 'known_line_count' => 2, 'unknown_line_count' => 1, 'issues' => [
    ['product_id' => 7, 'product_name' => '<img src=x onerror=alert(1)>Club', 'portion_type' => 'ONE_HALF', 'line_count' => 1, 'quantity' => 2, 'reason' => 'INCOMPLETE_SNAPSHOT',
     'configuration_errors' => ['RECIPE_NOT_CONFIGURED: recette 12'], 'missing_materials' => [['material_id' => 592, 'name' => 'Box']]]]]]);
verifie('un coût incomplet : les lignes, chaque produit et ses raisons en clair', $K['complet'] === false && $K['lignes'] === 3 && $K['connues'] === 2 && $K['manquantes'] === 1 && $K['produits'][0]['portion'] === '1/2'
    && $K['produits'][0]['raisons'] === ['le coût enregistré à la vente est incomplet', 'la recette n’est pas configurée', 'la valeur de « Box » manque'], json_encode($K, JSON_UNESCAPED_UNICODE));
verifie('lot 4 : les portions en clair', caiPortion('THREE_QUARTERS') === '3/4' && caiPortion('WHOLE') === 'entier' && caiPortion('WEIGHT') === 'au poids' && caiPortion('') === null && caiPortion('AUTRE') === 'AUTRE');
verifie('lot 4 : vendeurs, première et dernière vente', caiVendeursDe([['display_name' => 'Zoé', 'first_sale_time' => '2026-12-02 09:12:00', 'last_sale_time' => '2026-12-02 15:40:00', 'total_receipt_value' => 900],
    ['display_name' => 'Nadia', 'first_sale_time' => '07:31', 'last_sale_time' => '13:02']]) === [['nom' => 'Nadia', 'de' => '07:31', 'a' => '13:02'], ['nom' => 'Zoé', 'de' => '09:12', 'a' => '15:40']], json_encode(caiVendeursDe([['display_name' => 'Zoé', 'first_sale_time' => '2026-12-02 09:12:00', 'last_sale_time' => '2026-12-02 15:40:00'], ['display_name' => 'Nadia', 'first_sale_time' => '07:31', 'last_sale_time' => '13:02']]), JSON_UNESCAPED_UNICODE));
verifie('lot 4 : sans vendeur lisible : rien', caiVendeursDe(null) === null && caiVendeursDe([]) === null);
verifie('le nom d’un produit en texte (le HTML de TF Buddy ne passe pas tel quel)', !str_contains(json_encode($K), '<img'), json_encode($K['produits'][0]['produit']));
$GLOBALS['rep']['GET /shops/3/statistics/sales/hourly-distribution/2026-12-02'] = [200, ['success' => true, 'data' => [['eat_in_qty' => 4, 'take_away_qty' => 9, 'delivery_qty' => 2]]]];
$GLOBALS['rep']['GET /shops/3/statistics/daily-summary?date=2026-12-02'] = [200, ['success' => true, 'data' => ['income' => 400, 'cost_complete' => false, 'cost_details' => ['line_count' => 40, 'known_line_count' => 39, 'unknown_line_count' => 1, 'issues' => []]]]];
$GLOBALS['rep']['GET /shops/3/statistics/sales/employees/2026-12-02'] = [200, ['success' => true, 'data' => [['display_name' => 'Nadia', 'first_sale_time' => '07:31:00', 'last_sale_time' => '13:02:00', 'money_per_hour' => 15]]]];
$_GET = ['shop' => 3, 'date' => '2026-12-02'];
$r = caiRoute('GET', '/dashboard/caisse/resume-jour');
verifie('le résumé du jour : la route lit le service et les vendeurs, n’écrit rien', $r['ok'] && $r['vendeurs'] === [['nom' => 'Nadia', 'de' => '07:31', 'a' => '13:02']] && !str_contains(json_encode($r), 'money_per_hour') && $r['service'] === ['surPlace' => 4, 'emporter' => 9, 'livraison' => 2] && $GLOBALS['envois'] === [], json_encode($r));
// 18/12/2026 : le pourquoi du coût incomplet est au cockpit (Coût incomplet · TF Buddy) ; le magasin ne le lit plus.
verifie('le résumé du jour ne dit plus le coût incomplet au magasin', !array_key_exists('cout', $r) && !str_contains(json_encode($r), 'cost_details'), json_encode($r));
$_GET = ['shop' => 3, 'date' => '2026-11-30'];
$r = caiRoute('GET', '/dashboard/caisse/resume-jour');
verifie('TF Buddy muet : ok false, sans erreur', $r['ok'] === false && $r['service'] === null && $r['vendeurs'] === null);

echo "Le compte du magasin seul, et le bon (04/12/2026, audit fonctionnel, bloquant 1.1)\n";
$GLOBALS['jeton'] = 'j';
$ecritures = [['rattacher', ['id' => 12, 'client' => 800]], ['facture', ['id' => 12, 'facture' => false]], ['remarque', ['id' => 12, 'remarque' => 'à revoir']],
    ['corriger', $cor], ['annuler', ['id' => 9, 'motif' => 'Erreur de ticket']], ['analyser', ['du' => '2026-12-01', 'au' => '2026-12-03']], ['statut', ['id' => 7, 'statut' => 'REVIEWED']]];
$GLOBALS['rep']['POST /transactions/12/corrections'] = [201, ['success' => true, 'data' => ['header' => ['id' => 9, 'correction_number' => 'COR-3-2026-0015']]]];
// Le jeton d'un autre magasin : 403, son texte tel quel, rien n'est lu ni envoyé.
$GLOBALS['charge'] = ['sub' => 58, 'id_shop' => 4];
foreach ($ecritures as [$act, $corps]) {
    [$r, $code, $env] = ecrit($act, $corps);
    verifie($act . ' avec le jeton d’un autre magasin : 403, rien n’est envoyé', $code === 403 && str_contains((string) ($r['error'] ?? ''), 'autre magasin') && $env === [] && $GLOBALS['cockpit'] === [], json_encode([$code, $r, $env], JSON_UNESCAPED_UNICODE));
}
$GLOBALS['charge'] = ['sub' => 57, 'id_shop' => 3];
// Le compte du magasin refusé (session expirée, 401) : le cockpit n'est jamais essayé à sa place.
$refuse = ['PATCH /transactions/12', 'POST /transactions/12/corrections', 'POST /sales-corrections/9/cancel', 'POST /panel/sales-anomalies/detect', 'PATCH /panel/sales-anomalies/7/status'];
$avant = $GLOBALS['rep'];
foreach ($refuse as $k) { $GLOBALS['rep'][$k] = [401, ['description' => 'INVALID_TOKEN']]; }
foreach ($ecritures as [$act, $corps]) {
    [$r, $code, $env] = ecrit($act, $corps);
    verifie($act . ' refusé au magasin (401) : 403, dit expiré, le cockpit n’est pas essayé', $code === 403 && !empty($r['refus']) && !empty($r['magasinExpire']) && str_contains($r['error'], 'expiré') && count($env) === 1 && $GLOBALS['cockpit'] === [], json_encode([$code, $r, $env, $GLOBALS['cockpit']], JSON_UNESCAPED_UNICODE));
}
// Sans réponse : issue incertaine, rien n'est rejoué (ni par le magasin, ni par le cockpit).
foreach ($refuse as $k) { $GLOBALS['rep'][$k] = [0, null]; }
foreach ($ecritures as [$act, $corps]) {
    [$r, $code, $env] = ecrit($act, $corps);
    verifie($act . ' sans réponse : 504, issue incertaine, un seul envoi', $code === 504 && !empty($r['incertain']) && str_contains($r['error'], 'issue incertaine') && count($env) === 1 && $GLOBALS['cockpit'] === [], json_encode([$code, $r, $env], JSON_UNESCAPED_UNICODE));
}
$GLOBALS['rep'] = $avant;
// Le cas normal passe toujours, avec le compte du magasin seul.
foreach ($ecritures as [$act, $corps]) {
    [$r, $code, $env] = ecrit($act, $corps);
    verifie($act . ' avec le bon compte : enregistré par le magasin', !empty($r['ok']) && count($env) === 1 && $GLOBALS['cockpit'] === [], json_encode([$code, $r, $env], JSON_UNESCAPED_UNICODE));
}

echo "Sans le compte du magasin\n";
$GLOBALS['jeton'] = null;
foreach ([['rattacher', ['id' => 12, 'client' => 800]], ['corriger', $cor], ['annuler', ['id' => 9, 'motif' => 'Erreur']], ['analyser', []], ['statut', ['id' => 7, 'statut' => 'REVIEWED']]] as [$act, $corps]) {
    [$r, $code, $env] = ecrit($act, $corps);
    verifie($act . ' : refusé, rien n’est envoyé', $code === 403 && !empty($r['refus']) && $env === [] && $GLOBALS['cockpit'] === []);
}
$_GET = ['shop' => 3];
http_response_code(200);
$r = caiRoute('GET', '/dashboard/caisse/controle');
verifie('le Contrôle : « connectez le compte du magasin »', $r['ok'] === false && $r['refus'] === true);
$r = caiRoute('GET', '/dashboard/caisse/compte');
verifie('le rail : pas de compte, pas de nombre', $r === ['ok' => true, 'aVerifier' => null]);
[$r, $code] = ecrit('n-importe', []);
verifie('route inconnue', $code === 404);

// Décision 01 de l'audit du 04/12/2026 (`docs/maquettes/decisions-audit/01-…`) : Rapports › Mois ouvre les ventes du mois
// corrigées plus tard. Le vrai caisse.js, joué par node avec un TF Buddy simulé (window, document, le client de
// tfb-magasin.js) : l'intention garde `selon: 'vente'` (la lecture part avec selon=vente) et, avec `tard`, ne montre que
// les corrections faites un autre jour que la vente ; une intention « un jour » remet toujours le filtre à vide.
echo "Les ventes du mois corrigées plus tard (décision 01)\n";
$node = trim((string) shell_exec('command -v node 2>/dev/null'));
verifie('node est là', $node !== '');
if ($node !== '') {
    $js = __DIR__ . '/../public/dashboard/caisse.js';
    $h = tempnam(sys_get_temp_dir(), 'cai01') . '.cjs';
    file_put_contents($h, <<<'JS'
const fs = require('fs'), vm = require('vm');
const lus = [];
const C = [
  { id: 1, numero: 'COR-JOUR-MEME', le: '2026-11-03 16:05:00', venteLe: '2026-11-03 15:40:00', ticket: '111', par: 'Julie', montant: 3.1, rendu: 'espèces', statut: 'reglee' },
  { id: 2, numero: 'COR-PLUS-TARD', le: '2026-11-05 09:12:00', venteLe: '2026-11-02 10:31:00', ticket: '222', par: 'Julie', montant: 5.5, rendu: 'carte', statut: 'reglee' },
];
const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const el = () => ({ className: '', innerHTML: '', addEventListener() {}, contains() { return false; }, querySelector() { return null; }, querySelectorAll() { return []; } });
const window = { DashTfb: { esc, client: () => ({
  entetes: () => Promise.resolve({}), LIEN: '', BOUTON: '',
  attente: t => `<div class="cai-vide card">${esc(t)}</div>`, refus: t => `<p>${esc(t)}</p>`,
  get: (p, prm) => { lus.push([p, Object.assign({}, prm)]); return Promise.resolve(p === '/dashboard/caisse/corrections'
    ? { ok: true, mois: prm.mois, du: prm.mois + '-01', au: prm.mois + '-30', selon: prm.selon === 'vente' ? 'vente' : 'correction', corrections: C, resume: { reglees: 2, rendu: 8.6, parMode: {}, annulees: 0 } }
    : { ok: true, aVerifier: 0 }); },
  post: () => Promise.resolve({ ok: true }) }) } };
const ctx = { window, document: { createElement: el, activeElement: null }, URLSearchParams, setTimeout, clearTimeout, Promise, Date, Intl, console };
ctx.globalThis = ctx;
vm.runInNewContext(fs.readFileSync(process.argv[2], 'utf8'), ctx);
const attendre = () => new Promise(r => setTimeout(r, 30));
(async () => {
  const out = {};
  const r1 = window.DashCaisse.racine('3', { apiBase: '/api', intention: { onglet: 'corrections', mois: '2026-11', selon: 'vente', tard: true } });
  await attendre();
  out.lecture = lus.filter(x => x[0] === '/dashboard/caisse/corrections').map(x => x[1]);
  out.tard = r1.innerHTML;
  lus.length = 0;
  const r2 = window.DashCaisse.racine('3', { apiBase: '/api', intention: { onglet: 'corrections', mois: '2026-11', jour: '2026-11-03' } });
  await attendre();
  out.jourLecture = lus.filter(x => x[0] === '/dashboard/caisse/corrections').map(x => x[1]);
  out.jour = r2.innerHTML;
  process.stdout.write(JSON.stringify(out));
})();
JS);
    $r = json_decode((string) shell_exec(escapeshellarg($node) . ' ' . escapeshellarg($h) . ' ' . escapeshellarg($js) . ' 2>&1'), true);
    @unlink($h);
    verifie('le harnais a tourné', is_array($r), 'node n’a pas rendu de JSON');
    $r = is_array($r) ? $r : ['lecture' => [], 'tard' => '', 'jourLecture' => [], 'jour' => ''];
    verifie('intention selon=vente : la lecture part avec selon=vente sur le mois', ($r['lecture'][0]['selon'] ?? null) === 'vente' && ($r['lecture'][0]['mois'] ?? null) === '2026-11', json_encode($r['lecture']));
    verifie('tard : seule la correction faite un autre jour que la vente', str_contains($r['tard'], 'COR-PLUS-TARD') && !str_contains($r['tard'], 'COR-JOUR-MEME'));
    verifie('tard : la ligne « Les ventes de novembre 2026 corrigées plus tard : 1 » et le retour à toutes',
        str_contains($r['tard'], 'Les ventes de novembre 2026 corrigées plus tard : <b>1</b>') && str_contains($r['tard'], 'data-act="c-tout"'));
    verifie('une intention « un jour » : le filtre de date remis à vide (pas de selon)', $r['jourLecture'] !== [] && !isset($r['jourLecture'][0]['selon'])
        && str_contains($r['jour'], 'Les corrections faites le 03/11/2026') && !str_contains($r['jour'], 'corrigées plus tard'), json_encode($r['jourLecture']));
}

// --- L'audit complet du 05/12/2026, part 4 (Caisse et Factures) ------------------------------------------------------
echo "Audit complet du 05/12/2026, part 4\n";
$GLOBALS['jeton'] = 'j';
// B5 : `/panel/sales-anomalies` ne porte pas le magasin, TF Buddy prend celui du jeton. Le jeton d'un autre magasin : refusé
// avant toute lecture (le Contrôle), pas de nombre (le rail).
$GLOBALS['charge'] = ['sub' => 58, 'id_shop' => 4];
$_GET = ['shop' => 3, 'du' => '2026-12-01', 'au' => '2026-12-03']; $GLOBALS['lus'] = []; http_response_code(200);
$r = caiRoute('GET', '/dashboard/caisse/controle');
verifie('B5 : le Contrôle avec le jeton d’un autre magasin : 403, rien n’est lu', http_response_code() === 403 && str_contains((string) ($r['error'] ?? ''), 'autre magasin')
    && $GLOBALS['lus'] === [], json_encode([http_response_code(), $r, $GLOBALS['lus']], JSON_UNESCAPED_UNICODE));
$_GET = ['shop' => 3]; $GLOBALS['lus'] = []; http_response_code(200);
$r = caiRoute('GET', '/dashboard/caisse/compte');
verifie('B5 : le rail avec le jeton d’un autre magasin : 200, pas de nombre, rien n’est lu', $r === ['ok' => true, 'aVerifier' => null] && http_response_code() === 200 && $GLOBALS['lus'] === [],
    json_encode([http_response_code(), $r, $GLOBALS['lus']], JSON_UNESCAPED_UNICODE));
$GLOBALS['charge'] = ['sub' => 57, 'id_shop' => 3];
$GLOBALS['rep']['GET /panel/sales-anomalies?date_from=2026-12-01&date_to=2026-12-03'] = [200, ['data' => [$alerte]]];
$_GET = ['shop' => 3, 'du' => '2026-12-01', 'au' => '2026-12-03']; http_response_code(200);
$r = caiRoute('GET', '/dashboard/caisse/controle');
verifie('B5 : le jeton du magasin : le Contrôle est lu', !empty($r['ok']) && count($r['paires']) === 1 && ($r['joursSansDetail'] ?? null) === 0, json_encode($r, JSON_UNESCAPED_UNICODE));
// Le document du Contrôle (ep_caisse_document sort par exit) : le même refus, avant l'original et avant le composé.
$src = (string) file_get_contents(__DIR__ . '/../src/caisse.php');
$docSrc = substr($src, (int) strpos($src, 'function ep_caisse_document'), 9000);
$pBon = strpos($docSrc, "tfaBonMagasin(\$shop, 'le Contrôle')"); $pOrig = strpos($docSrc, "dmOriginal('/panel/sales-anomalies/report.pdf"); $pComp = strpos($docSrc, '$R = ep_caisse_controle($shop);');
verifie('B5 : le document du Contrôle refuse le jeton d’un autre magasin avant l’original et le composé', $pBon !== false && $pOrig !== false && $pComp !== false && $pBon < $pOrig && $pBon < $pComp);

// B13 : 16 jours portent des paires ; les tickets des 14 plus récents sont lus, les 2 autres comptés.
$al = [];
for ($i = 0; $i < 16; $i++) { $al[] = array_merge($alerte, ['id' => 100 + $i, 'business_date' => date('Y-m-d', strtotime('2026-11-15 +' . $i . ' days'))]); }
$GLOBALS['rep']['GET /panel/sales-anomalies?date_from=2026-11-10&date_to=2026-12-03'] = [200, ['data' => $al]];
$_GET = ['shop' => 3, 'du' => '2026-11-10', 'au' => '2026-12-03']; $GLOBALS['lus'] = []; http_response_code(200);
$r = caiRoute('GET', '/dashboard/caisse/controle');
$jl = array_values(array_unique(array_filter(array_map(static fn ($p) => preg_match('#^/shops/3/transactions\?date=(\d{4}-\d{2}-\d{2})$#', $p, $x) ? $x[1] : null, $GLOBALS['lus']))));
sort($jl);
verifie('B13 : 16 jours de paires : les tickets des 14 plus récents lus (17 → 30/11), 2 jours comptés sans détail',
    ($r['joursSansDetail'] ?? null) === 2 && count($r['paires'] ?? []) === 16 && $jl === array_map(static fn ($i) => date('Y-m-d', strtotime('2026-11-17 +' . $i . ' days')), range(0, 13)),
    json_encode([$r['joursSansDetail'] ?? null, $jl]));
$mc = dmMagasinDe(['name' => 'Atelier By Exemple - Gosselies', 'billing_name' => 'SRL Boulangerie Exemple', 'street' => 'rue de l’Exemple', 'street_num' => '12', 'zip' => '6041', 'city' => 'Gosselies']);
$dc = caiDocControle($r, $mc);
$tdc = html_entity_decode(strip_tags($dc['html']), ENT_QUOTES, 'UTF-8');
verifie('B13 : le rapport du Contrôle le dit (« 2 jours plus anciens restent sans ce détail »)', str_contains($tdc, '2 jours plus anciens restent sans ce détail'), $tdc);
verifie('D2 : la période du Contrôle « du 10/11/2026 au 03/12/2026 », sans « → »', str_contains($tdc, 'du 10/11/2026 au 03/12/2026') && !str_contains($dc['html'], '→')
    && str_contains($dc['pied'], 'Contrôle du 10/11/2026 au 03/12/2026'), $dc['pied']);
$dc1 = caiDocControle(['du' => '2026-12-03', 'au' => '2026-12-03', 'joursSansDetail' => 1] + $r, $mc);
verifie('B13 : un seul jour sans détail, au singulier ; D2 : un jour seul, « du 03/12/2026 »', str_contains(html_entity_decode(strip_tags($dc1['html']), ENT_QUOTES, 'UTF-8'), '1 jour plus ancien reste sans ce détail')
    && str_contains($dc1['pied'], 'Contrôle du 03/12/2026') && !str_contains($dc1['pied'], ' au '), $dc1['pied']);

// B12 : au-delà de 5 pages de 100 (ou une page illisible), la liste des corrections s'arrête et le dit.
$pageCor = static function (int $p, int $tp): array {
    return [200, ['data' => ['items' => [['id' => 500 + $p, 'correction_number' => 'COR-' . $p, 'status' => 'SETTLED', 'created_at' => '2026-11-0' . $p . ' 10:00:00', 'gross_delta' => -1]],
        'pagination' => ['total_pages' => $tp]]]];
};
$cheminCor = static fn (int $p): string => 'GET /shops/3/sales-corrections?' . http_build_query(['created_from' => '2026-11-01', 'created_to' => '2026-11-30', 'per_page' => 100, 'page' => $p]);
for ($p = 1; $p <= 6; $p++) { $GLOBALS['rep'][$cheminCor($p)] = $pageCor($p, 7); }
$_GET = ['shop' => 3, 'mois' => '2026-11']; http_response_code(200);
$r = caiRoute('GET', '/dashboard/caisse/corrections');
verifie('B12 : 7 pages, 5 lues : `tronque`', ($r['tronque'] ?? null) === true && count($r['corrections']) === 5, json_encode([$r['tronque'] ?? null, count($r['corrections'] ?? [])]));
for ($p = 1; $p <= 6; $p++) { $GLOBALS['rep'][$cheminCor($p)] = $pageCor($p, 2); }
$r = caiRoute('GET', '/dashboard/caisse/corrections');
verifie('B12 : 2 pages, toutes lues : pas `tronque`', ($r['tronque'] ?? null) === false && count($r['corrections']) === 2);
$GLOBALS['rep'][$cheminCor(2)] = [500, null];
for ($p = 3; $p <= 6; $p++) { $GLOBALS['rep'][$cheminCor($p)] = $pageCor($p, 7); }
$GLOBALS['rep'][$cheminCor(1)] = $pageCor(1, 7);
$r = caiRoute('GET', '/dashboard/caisse/corrections');
verifie('B12 : la page 2 illisible : `tronque`, la page 1 gardée', ($r['tronque'] ?? null) === true && count($r['corrections']) === 1);
for ($p = 1; $p <= 6; $p++) { unset($GLOBALS['rep'][$cheminCor($p)]); }

// B6, A2 : le document d'un ticket facturé (ep_caisse_document sort par exit : lu dans le source).
verifie('B6 : la facture d’un ticket de Caisse lit ses tickets (/invoices/{id}/transactions) et les passe au composé',
    preg_match("#achLire\('/invoices/' \. \\\$fac \. '/transactions', 20\);\s*\\\$doc = facDocFacture\(\\\$f, dmMagasin\(\\\$shop\), 'fr', achListe\(\\\$dT\)\);#", $docSrc) === 1);
// 05/12/2026 (le reçu composé d'un ticket non facturé) : son original aussi, à côté et en repli : 6.
// Décision 12 (05/12/2026, Sam : « retire TF Buddy des noms de fichier ») : sous le nom du composé, sans suffixe.
verifie('12 : les originaux de la Caisse (ticket, facture, correction, Contrôle) sous le nom du composé, sans « _TF-Buddy »', !str_contains($docSrc, 'TF-Buddy')
    && substr_count($docSrc, "/receipt', \$nom)") === 2 && substr_count($docSrc, "/document?lang=fr', \$nom)") === 2
    && str_contains($docSrc, "/document', \$nom); }") && str_contains($docSrc, "caiFiltresTfb(\$f)), \$nom); }"));

// L'écran (caisse.js) : B2 (la recherche d'un n°), B3 (le rendu après le geste), B7 (le titre « Facture »), B12, B13, A1, A3.
$jsC = (string) file_get_contents(__DIR__ . '/../public/dashboard/caisse.js');
verifie('B3 : cq et coff attendent la fin du geste (rendreApres)', preg_match("/case 'cq': if \(change[^\n]*rendreApres\(\); \} \} break;/", $jsC) === 1
    && preg_match("/case 'coff': if \(change\)[^\n]*rendreApres\(\); \} break;/", $jsC) === 1 && str_contains($jsC, "st.el.addEventListener('pointerdown', () => { appui = true; }, true);"));
verifie('B7 : l’aperçu d’un ticket facturé s’intitule « Facture »', preg_match("/case 'recu':[^\n]*pdf\(\{ type: 'recu', id \}, t && t\.facturee \? 'Facture' : null\)/", $jsC) === 1
    && str_contains($jsC, "titre: titre ||"));
verifie('B12, B13 : l’écran dit la liste incomplète et les jours sans détail', str_contains($jsC, 'D.tronque') && str_contains($jsC, 'Liste incomplète') && str_contains($jsC, 'D.joursSansDetail'));
verifie('A1 : Échap ferme la fenêtre ouverte (pas pendant l’envoi, pas sous la visionneuse)', str_contains($jsC, "document.addEventListener('keydown', clavier)")
    && preg_match("/function clavier\(ev\) \{\s*if \(ev\.key !== 'Escape'[^\n]*st\.mo\.busy[^\n]*getElementById\('db-doc'\)/", $jsC) === 1);
verifie('A3 : sans le compte du magasin, le bouton de la fenêtre est désactivé', preg_match('/const pied = [^\n]*magasinConnecte\(\)/', $jsC) === 1);
$node = trim((string) shell_exec('command -v node 2>/dev/null'));
if ($node !== '') {
    $extrait = static function (string $src, string $debut, string $fin): string { $a = strpos($src, $debut); $b = $a === false ? false : strpos($src, $fin, $a); return $a === false || $b === false ? '' : substr($src, $a, $b - $a + strlen($fin)); };
    $norm = $extrait($jsC, 'const norm = ', ";\n");
    $trouve = $extrait($jsC, 'function trouveTicket(t) {', "\n  }\n");
    $geste = $extrait($jsC, 'let appui = false', "setTimeout(rendreAttendu, 0); } };\n");
    $h0 = tempnam(sys_get_temp_dir(), 'caip4'); $h = $h0 . '.cjs';
    file_put_contents($h, <<<'JS'
const vm = require('vm'), [norm, trouve, geste] = JSON.parse(require('fs').readFileSync(0, 'utf8'));
const T = [
  { n: 12, cle: '3202612050000412', total: 4.1, client: null, remarque: '' },
  { n: 3, cle: '3202612050000403', total: 12, client: null, remarque: '' },
  { n: 7, cle: '3202612050479270', total: 9.4, client: null, remarque: '' },
  { n: 5, cle: '3202612050000405', total: 6, client: { nom: 'Bureau 12' }, remarque: '' },
];
const ctx = { st: { q: '' }, out: {} };
vm.runInNewContext(norm + '\n' + trouve + '\nthis.cherche = q => { st.q = q; return T.filter(trouveTicket).map(t => t.n); };', Object.assign(ctx, { T }));
const o = { n12: ctx.cherche('n° 12'), nu12: ctx.cherche('N°12'), x12: ctx.cherche('12'), fin: ctx.cherche('479270'), cle: ctx.cherche('3202612050479270'), court: ctx.cherche('9270') };
// B3 : un « change » pendant un clic (bouton enfoncé) ne redessine qu'au relâchement ; sans clic, au tour suivant.
const g = { rendus: 0, setTimeout };
vm.runInNewContext('function rendre() { rendus++; }\n' + geste + '\nthis.appuyer = () => { appui = true; }; this.rendreApres = rendreApres; this.relache = relache;', g);
g.appuyer(); g.rendreApres();
setTimeout(() => {
  o.pendant = g.rendus; g.relache();
  setTimeout(() => {
    o.apres = g.rendus; g.rendreApres(); o.sync = g.rendus;
    setTimeout(() => { o.libre = g.rendus; process.stdout.write(JSON.stringify(o)); }, 10);
  }, 10);
}, 10);
JS);
    $e = $h . '.json'; file_put_contents($e, json_encode([$norm, $trouve, $geste]));
    $r = json_decode((string) shell_exec(escapeshellarg($node) . ' ' . escapeshellarg($h) . ' < ' . escapeshellarg($e) . ' 2>&1'), true);
    @unlink($h0); @unlink($h); @unlink($e);
    verifie('le harnais part 4 a tourné (les extraits de caisse.js trouvés)', is_array($r) && $norm !== '' && $trouve !== '' && $geste !== '', is_array($r) ? '' : 'node n’a pas rendu de JSON');
    $r = is_array($r) ? $r : [];
    verifie('B2 : « n° 12 » et « N°12 » : le ticket n° 12 seul', ($r['n12'] ?? null) === [12] && ($r['nu12'] ?? null) === [12], json_encode($r));
    verifie('B2 : « 12 » : le n°, le montant, le client ; pas la clé qui contient « 12 » (la date du jour)', ($r['x12'] ?? null) === [12, 3, 5], json_encode($r['x12'] ?? null));
    verifie('B2 : la clé entière, ou sa fin à partir de 6 chiffres ; « 9270 » ne la trouve plus', ($r['fin'] ?? null) === [7] && ($r['cle'] ?? null) === [7] && ($r['court'] ?? null) === [], json_encode($r));
    verifie('B3 : pendant le clic, rien n’est redessiné ; au relâchement, une fois ; sans clic, au tour suivant',
        ($r['pendant'] ?? null) === 0 && ($r['apres'] ?? null) === 1 && ($r['sync'] ?? null) === 1 && ($r['libre'] ?? null) === 2, json_encode($r));
}

ob_end_flush();
echo "\n$ok ok, $ko KO\n";
exit($ko > 0 ? 1 : 0);
