#!/usr/bin/env php
<?php
declare(strict_types=1);
ob_start(); // http_response_code() des écritures, sans en-têtes déjà partis

/**
 * Tests des Factures (panel/src/factures.php, 03/12/2026) — sans base, sans réseau.
 *
 *   php panel/bin/tests_factures.php
 *
 * Les clients et les tickets à facturer, les factures (payée, en retard, différée, Peppol, notes de crédit) et leur résumé,
 * la période, le mois de la facture et la date proposée, le bon de commande commun, les lignes d'une note de crédit (de 0
 * à la quantité facturée, la remise qui suit) ; puis les écritures (établir, payée, e-mail, Peppol, note de crédit,
 * relance ; les impayés d'un client, lus et comptés une fois pour Factures et pour sa fiche dans Clients), avec un TF Buddy en doublure (le compte du magasin : ce qui est envoyé, et à quel chemin) et sans ce compte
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
    public static function requete(string $m, string $p, ?array $b = null, int $t = 20): array { return ['code' => 403, 'data' => ['description' => 'SHOP_TOKEN_REQUIRED'], 'erreur' => null]; }
    public static function getParallele(array $c, int $n = 4, int $t = 25): array { $o = []; foreach ($c as $k => $p) { $r = tfbmAppel('GET', $p); $o[$k] = $r !== null && $r['code'] === 200 ? $r['corps'] : null; } return $o; }
    public static function binaire(string $p): array { return [404, '', 'text/plain']; }
}
/** Le compte du magasin (tfb_magasin.php) : des réponses toutes faites par « méthode chemin » ; les envois, dans l'ordre. */
$GLOBALS['jeton'] = 'j'; $GLOBALS['rep'] = []; $GLOBALS['envois'] = []; $GLOBALS['corpsTest'] = [];
function tfbmJeton(): ?string { return $GLOBALS['jeton']; }
function tfbmCharge(string $j): ?array { return ['id_owner' => 57, 'shop' => $GLOBALS['shopJeton'] ?? 3]; }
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
require __DIR__ . '/../src/factures.php';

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
    $r = facRoute('POST', '/dashboard/factures/' . $action);
    return [$r, http_response_code(), $GLOBALS['envois']];
}

echo "Clients et tickets\n";
$c = facClient(['id' => 800, 'company_name' => 'Hainaut Assurances', 'tax_number' => 'BE0412338901', 'city' => 'Charleroi', 'payment_terms' => 30,
    'personal_discount_percent' => '5', 'can_deferral' => 1, 'peppol_identifier' => '0208:0412338901', 'email' => 'a@b.test']);
verifie('client : nom, TVA, délai, remise', $c['nom'] === 'Hainaut Assurances' && $c['tva'] === 'BE0412338901' && $c['delai'] === 30 && $c['remisePerso'] == 5.0);
verifie('client : Peppol, e-mail, différé', $c['peppol'] && $c['email'] && $c['differe']);
$c2 = facClient(['id' => 9, 'name' => 'Léa', 'surname' => 'Martin', 'payment_terms' => 0]);
verifie('client particulier : prénom et nom, pas de délai', $c2['nom'] === 'Léa Martin' && $c2['delai'] === null && !$c2['peppol']);
verifie('client sans nom', facClient(['id' => 5])['nom'] === 'client n° 5');
$t = facTicket(['id' => 920001, 'ticket_key' => 'k1', 'insert_time' => '2026-11-24 12:55:00', 'total_gross_amount_after_discount' => '55.6', 'po_hash' => 'BC-1',
    'order_transaction' => 1, 'remark' => 'réunion', 'products' => [['item_discount_value' => 1.2, 'personal_discount_value' => 0.3]]]);
verifie('ticket : jour, heure, total', $t['jour'] === '2026-11-24' && $t['h'] === '12:55' && $t['total'] === 55.6);
verifie('ticket : bon, commande, remarque, remise', $t['po'] === 'BC-1' && $t['commande'] && $t['remarque'] === 'réunion' && $t['remise'] === 1.5);
verifie('ticket du webshop', facTicket(['id' => 1, 'webshop_invoice_request' => 1])['webshop']);

echo "Factures\n";
$brut = ['id' => 6008, 'id_shop' => 3, 'invoice_number' => 'F-3-2026-0108', 'id_client' => 805, 'consignee_tax_number' => 'BE0789114256', 'invoiced_date' => '2026-11-15 10:00:00',
    'due_date' => '2026-11-29', 'invoice_value' => 152.4, 'was_paid' => 0, 'total_net' => 143.77, 'total_tax' => 8.63];
$f = facFacture($brut, [805 => 'Centre de formation Horizon'], '2026-12-03');
verifie('facture : numéro, client (nom donné à part), B2B', $f['numero'] === 'F-3-2026-0108' && $f['client']['nom'] === 'Centre de formation Horizon' && $f['b2b']);
verifie('facture : en retard, à payer', !$f['payee'] && $f['retard'] && $f['echeance'] === '2026-11-29');
verifie('facture : Peppol pas envoyée', $f['peppol'] === 'non');
verifie('facture : HT et TVA', $f['ht'] === 143.77 && $f['tva'] === 8.63);
$f2 = facFacture(['id' => 1, 'invoice_number' => 'F1', 'consignee_name' => 'Atelier', 'invoiced_date' => '2026-11-01', 'due_date' => '2026-11-15', 'invoice_value' => 96,
    'invoice_value_after_corrections' => 89.2, 'was_paid' => 1, 'date_of_payment' => '2026-11-10', 'was_sent_peppol' => 1, 'is_b2b_client' => 1, 'deferral_invoice' => 1,
    'corrections' => [['id' => 7001, 'correction_number' => 'NC-1', 'invoiced_date' => '2026-11-12', 'total_gross' => -6.8]]], [], '2026-12-03');
verifie('facture payée : pas en retard', $f2['payee'] && !$f2['retard'] && $f2['payeeLe'] === '2026-11-10');
verifie('facture corrigée : montant après la note, montant avant', $f2['montant'] === 89.2 && $f2['avant'] === 96.0);
verifie('facture : différée, envoyée par Peppol', $f2['differee'] && $f2['peppol'] === 'envoyee');
verifie('note de crédit : numéro, montant, Peppol', $f2['corrections'][0]['numero'] === 'NC-1' && $f2['corrections'][0]['montant'] === -6.8 && $f2['corrections'][0]['peppol'] === 'non');
$f3 = facFacture(['id' => 2, 'consignee_tax_number' => 'BE1', 'peppol_error' => 'pas inscrit', 'due_date' => '2026-12-30'], [], '2026-12-03');
verifie('Peppol refusé : l’erreur dite', $f3['peppol'] === 'erreur' && $f3['peppolErreur'] === 'pas inscrit' && !$f3['retard']);
verifie('particulier : pas de Peppol', facFacture(['id' => 3])['peppol'] === null);
verifie('was_paid absent : non payée', !facFacture(['id' => 4])['payee']);
$R = facResume([$f, $f2, $f3]);
verifie('résumé : nombre, payées, à payer', $R['n'] === 3 && $R['payees'] === 1 && $R['aPayer'] === 2);
verifie('résumé : en retard, différées, Peppol', $R['enRetard'] === 1 && $R['montantEnRetard'] === 152.4 && $R['differees'] === 1 && $R['peppolNon'] === 1 && $R['peppolErreur'] === 1);

echo "Période, mois, date proposée, bon de commande\n";
verifie('période : un mois', facPeriode('2026-11', '2026-12-03') === ['2026-11', '2026-11-01', '2026-11-30']);
verifie('période : une année', facPeriode('2026', '2026-12-03') === ['2026', '2026-01-01', '2026-12-31']);
verifie('période : année future refusée', facPeriode('2031', '2026-12-03')[0] !== '2031');
$T = [['id' => 1, 'jour' => '2026-11-26'], ['id' => 2, 'jour' => '2026-12-01']];
verifie('hors du mois de la facture', array_column(facHorsMois($T, '2026-12-03'), 'id') === [1]);
verifie('date proposée : mois mêlés → aujourd’hui', facDatePropose($T, '2026-12-03') === '2026-12-03');
verifie('date proposée : un seul mois → le dernier ticket', facDatePropose([['jour' => '2026-11-20'], ['jour' => '2026-11-26']], '2026-12-03') === '2026-11-26');
verifie('date proposée : sans ticket', facDatePropose([], '2026-12-03') === '2026-12-03');
verifie('bon commun', facPo([['po' => 'A'], ['po' => 'A']]) === ['A', null]);
verifie('sans bon', facPo([['po' => null], ['po' => null]]) === [null, null]);
verifie('bons différents refusés', facPo([['po' => 'A'], ['po' => null]])[1] !== null);

echo "Note de crédit\n";
$base = ['lines' => [['group_key' => 'g1', 'id_product' => 11, 'product_name' => 'Salade du chef', 'vat_rate' => 6, 'unit_gross_price' => 9.5, 'quantity' => 4, 'gross' => 36],
    ['group_key' => 'g2', 'id_product' => 12, 'product_name' => 'Club', 'product_portion_label' => 'grand', 'vat_rate' => 6, 'unit_gross_price' => 6.2, 'quantity' => 4, 'gross' => 24.8]]];
$L = facLignesAvoir($base);
verifie('lignes : remise déduite du brut', $L[0]['remise'] === 2.0 && $L[0]['total'] === 36.0);
verifie('lignes : portion dans le nom affiché, pas dans celui de TF Buddy', $L[1]['nom'] === 'Club · grand' && $L[1]['nomTfb'] === 'Club');
[$D, $err, $m] = facAvoirLignes($L, ['g1' => 2]);
verifie('deux salades retirées : la remise suit', $err === null && $D[0]['quantity'] == 2 && $D[0]['item_discount_value'] === 1.0 && $D[0]['total_gross_value_after_discount'] === 18.0);
verifie('montant de la note', $m === 18.0, (string) $m);
verifie('l’état final complet (ligne inchangée comprise)', count($D) === 2 && $D[1]['product_name'] === 'Club');
[$D] = facAvoirLignes($L, ['g2' => 0]);
verifie('ligne mise à 0 : absente', count($D) === 1 && $D[0]['group_key'] === 'g1');
verifie('pas plus que la facture', facAvoirLignes($L, ['g1' => 5])[1] !== null);
verifie('quantité négative refusée', facAvoirLignes($L, ['g1' => -1])[1] !== null);
verifie('rien ne change : refusé', facAvoirLignes($L, ['g1' => 4])[1] !== null);
verifie('ligne d’une autre facture', facAvoirLignes($L, ['g9' => 1])[1] !== null);

echo "Écritures\n";
$auj = date('Y-m-d'); $hier = date('Y-m-d', strtotime('-1 day'));
$moisAvant = date('Y-m-d', strtotime(date('Y-m-01') . ' -5 days'));
$GLOBALS['rep'] = [
    'GET /shops/3/clients/invoice-pending' => [200, ['data' => [['id' => 802, 'company_name' => 'Fiduciaire test', 'tax_number' => 'BE1']]]],
    'GET /shops/3/clients/802/transactions/invoice-pending' => [200, ['data' => [
        ['id' => 1, 'insert_time' => $moisAvant . ' 10:00:00', 'total_gross_amount_after_discount' => 10],
        ['id' => 2, 'insert_time' => $auj . ' 10:00:00', 'total_gross_amount_after_discount' => 20],
        ['id' => 3, 'insert_time' => $auj . ' 11:00:00', 'total_gross_amount_after_discount' => 5, 'webshop_invoice_request' => 1]]]],
    'POST /shops/3/clients/802/transactions/generate-invoice' => [201, ['status' => 'success', 'inserted_id' => 6100]],
    'GET /invoices/6100' => [200, ['data' => ['invoice' => ['id' => 6100, 'id_shop' => 3, 'invoice_number' => 'F-3-2026-0200']]]],
    'GET /shops/3/clients/deferral-pending' => [200, ['data' => [['id' => 800, 'company_name' => 'Hainaut test', 'payment_terms' => 30, 'personal_discount_percent' => 5]]]],
    'GET /shops/3/clients/800/transactions/deferral-pending?include=products' => [200, ['data' => [
        ['id' => 11, 'insert_time' => $auj . ' 10:00:00', 'total_gross_amount_after_discount' => 50, 'po_hash' => 'BC-9'],
        ['id' => 12, 'insert_time' => $auj . ' 11:00:00', 'total_gross_amount_after_discount' => 40, 'po_hash' => 'BC-9'],
        ['id' => 13, 'insert_time' => $auj . ' 12:00:00', 'total_gross_amount_after_discount' => 30]]]],
    'POST /shops/3/clients/800/transactions/generate-deferral' => [201, ['inserted_id' => 6101]],
    'GET /invoices/6101' => [200, ['data' => ['id' => 6101, 'id_shop' => 3, 'invoice_number' => 'F-3-2026-0201']]],
    'GET /invoices/6008' => [200, ['data' => ['invoice' => $brut]]],
    'GET /invoices/6008?with_corrections=1' => [200, ['data' => ['invoice' => $brut + ['corrections' => [['id' => 7009, 'correction_number' => 'NC-9', 'was_sent_peppol' => 1]]]]]],
    'GET /invoices/6009' => [200, ['data' => ['id' => 6009, 'id_shop' => 3, 'invoice_number' => 'F9', 'was_paid' => 1]]],
    'GET /invoices/6010' => [200, ['data' => ['id' => 6010, 'id_shop' => 4, 'invoice_number' => 'F-4']]],
    'GET /invoices/6011' => [200, ['data' => ['id' => 6011, 'id_shop' => 3, 'invoice_number' => 'F11', 'invoiced_date' => $auj]]],
    'GET /invoices/6008?target=credit_note' => [200, ['data' => $base]],
    'POST /invoices/6008/send/peppol' => [422, ['description' => 'PEPPOL_PARTICIPANT_NOT_FOUND']],
    'GET /shops/3/clients/805/unpaid-invoices' => [200, ['data' => [$brut]]],
];
[$r, $code, $E] = ecrit('etablir', ['type' => 'facture', 'client' => 802, 'tickets' => [1, 2], 'date' => $auj]);
verifie('un ticket d’un autre mois : confirmation demandée', $code === 409 && !empty($r['mois']) && $r['hors'] === [1] && $E === []);
[$r, $code, $E] = ecrit('etablir', ['type' => 'facture', 'client' => 802, 'tickets' => [1, 2], 'date' => $auj, 'confirmeMois' => 1]);
verifie('confirmé : facture établie', $code === 200 && $r['facture'] === ['id' => 6100, 'numero' => 'F-3-2026-0200'] && $r['montant'] === 30.0, json_encode($r));
verifie('envoi : generate-invoice, tickets, date', $E[0][0] === 'POST /shops/3/clients/802/transactions/generate-invoice' && $E[0][1]['transactions'] === [1, 2] && $E[0][1]['invoiced_date'] === $auj);
[$r, $code, $E] = ecrit('etablir', ['type' => 'facture', 'client' => 802, 'tickets' => [2, 3], 'date' => $auj]);
verifie('webshop mêlé : refusé', $code === 400 && $E === []);
[$r, $code] = ecrit('etablir', ['type' => 'facture', 'client' => 802, 'tickets' => [99], 'date' => $auj]);
verifie('ticket plus à facturer : relire', $code === 409 && !empty($r['relire']));
[$r, $code] = ecrit('etablir', ['type' => 'facture', 'client' => 802, 'tickets' => [2], 'date' => date('Y-m-d', strtotime('+2 days'))]);
verifie('date future refusée', $code === 400);
[$r, $code] = ecrit('etablir', ['type' => 'facture', 'client' => 999, 'tickets' => [2], 'date' => $auj]);
verifie('client sans ticket : relire', $code === 409);
[$r, $code, $E] = ecrit('etablir', ['type' => 'differe', 'client' => 800, 'tickets' => [11, 12], 'date' => $auj, 'remisePerso' => 1]);
verifie('différé : délai du client, remise, bon commun', $code === 200 && $E[0][1]['term_payment'] === 30 && $E[0][1]['include_personal_discount'] === 1 && $E[0][1]['po_hash'] === 'BC-9', json_encode($E));
[$r, $code, $E] = ecrit('etablir', ['type' => 'differe', 'client' => 800, 'tickets' => [11, 13], 'date' => $auj]);
verifie('différé : deux bons, refusé', $code === 400 && $E === []);
[$r, $code] = ecrit('etablir', ['type' => 'differe', 'client' => 800, 'tickets' => [13], 'date' => $auj, 'delai' => 500]);
verifie('différé : délai hors bornes', $code === 400);

[$r, $code, $E] = ecrit('payee', ['id' => 6008, 'date' => $auj]);
verifie('payée : PATCH avec la date', $code === 200 && $E[0] === ['PATCH /invoices/6008', ['id' => 6008, 'date_of_payment' => $auj]]);
[$r, $code, $E] = ecrit('payee', ['id' => 6009, 'date' => $auj]);
verifie('déjà payée : refus, rien envoyé', $code === 409 && $E === []);
[$r, $code, $E] = ecrit('payee', ['id' => 6010, 'date' => $auj]);
verifie('facture d’un autre magasin : 404', $code === 404 && $E === []);
[$r, $code] = ecrit('payee', ['id' => 6011, 'date' => $hier]);
verifie('payée avant la facture : refusé', $code === 400);

[$r, $code, $E] = ecrit('email', ['id' => 6008]);
verifie('e-mail : au nom de l’employé', $code === 200 && $E[0] === ['POST /invoices/6008/email', ['id_shop' => 3, 'id_employee' => 57]]);
[$r, $code, $E] = ecrit('peppol', ['id' => 6008]);
verifie('Peppol refusé : dit en clair', $code === 409 && str_contains($r['error'], 'pas inscrite sur Peppol') && $E[0][0] === 'POST /invoices/6008/send/peppol');
[$r, $code, $E] = ecrit('peppol', ['id' => 6008, 'correction' => 7009]);
verifie('note déjà envoyée par Peppol : refus', $code === 409 && $E === []);
[$r, $code, $E] = ecrit('peppol', ['id' => 6011]);
verifie('Peppol : pas pour un particulier', $code === 400 && $E === []);

[$r, $code, $E] = ecrit('avoir', ['id' => 6008, 'motif' => 'Deux salades non livrées.', 'lignes' => ['g1' => 2]]);
verifie('note de crédit : l’état final envoyé', $code === 200 && $E[0][0] === 'POST /invoices/6008/corrections' && count($E[0][1]['desired_lines']) === 2 && $r['montant'] === 18.0);
[$r, $code, $E] = ecrit('avoir', ['id' => 6008, 'motif' => 'x', 'lignes' => ['g1' => 2]]);
verifie('note de crédit sans motif : refusée', $code === 400 && $E === []);
[$r, $code, $E] = ecrit('avoir', ['id' => 6008, 'motif' => 'trop', 'lignes' => ['g1' => 9]]);
verifie('note de crédit au-delà de la facture : refusée', $code === 400 && $E === []);

[$r, $code, $E] = ecrit('relance', ['client' => 805, 'factures' => [6008], 'ton' => 'ferme']);
verifie('relance ferme : reminders/hard', $code === 200 && $E[0][0] === 'POST /client/805/invoices/reminders/hard' && $E[0][1]['invoice_ids'] === [6008] && $r['ton'] === 'ferme');
[$r, $code, $E] = ecrit('relance', ['client' => 805, 'factures' => [6009]]);
verifie('relance d’une facture plus à payer : relire', $code === 409 && $E === []);
[$r, $code] = ecrit('relance', ['client' => 805, 'factures' => []]);
verifie('relance sans facture : refusée', $code === 400);

echo "Les impayés d’un client : Factures et sa fiche (doublon 8)\n";
$fi = fn (int $id, string $ech, float $m, bool $payee = false) => facFacture(['id' => $id, 'id_shop' => 3, 'id_client' => 805, 'due_date' => $ech, 'invoice_value' => $m, 'was_paid' => $payee ? 1 : 0], [], '2026-12-03');
$Rs = facImpayesResume([$fi(1, '2026-11-13', 94.4), $fi(2, '2026-12-03', 204.8), $fi(3, '2026-12-25', 110.0), $fi(4, '2026-10-01', 50.0, true), $fi(5, '', 12.5)]);
verifie('résumé : l’échu et l’à échoir à part, le jour de l’échéance à échoir, une payée ignorée, sans échéance à échoir',
    $Rs === ['n' => 4, 'montant' => 421.7, 'echu' => ['n' => 1, 'montant' => 94.4], 'aEchoir' => ['n' => 3, 'montant' => 327.3]], json_encode($Rs));
verifie('résumé vide : zéro partout', facImpayesResume([]) === ['n' => 0, 'montant' => 0.0, 'echu' => ['n' => 0, 'montant' => 0.0], 'aEchoir' => ['n' => 0, 'montant' => 0.0]]);
$_GET = ['shop' => '3', 'client' => '805']; http_response_code(200);
$ri = facRoute('GET', '/dashboard/factures/impayees');
verifie('GET /dashboard/factures/impayees : les factures et leur résumé', ($ri['ok'] ?? false) && count($ri['factures']) === 1 && $ri['resume']['echu'] === ['n' => 1, 'montant' => 152.4] && !isset($ri['montant']), json_encode($ri));
$GLOBALS['rep']['GET /shops/3/clients/805'] = [200, ['client' => ['id' => 805, 'is_b2b' => 1, 'company_name' => 'Centre de formation Horizon', 'tax_number' => 'BE0789114256'],
    'profile' => ['credit_enabled' => 1, 'credit_limit' => '1000']]];
$_GET = ['shop' => '3', 'id' => '805']; http_response_code(200);
$fc = ep_clients_fiche();
verifie('la fiche : les impayés de Factures, même lecture, même calcul', ($fc['impayes']['resume'] ?? null) === $ri['resume'] && ($fc['impayes']['factures'] ?? null) === $ri['factures'], json_encode($fc['impayes'] ?? $fc));
verifie('la fiche : le crédit utilisé = le total des impayés', ($fc['credit']['utilise'] ?? null) === 152.4 && ($fc['credit']['pct'] ?? null) === 15.2, json_encode($fc['credit'] ?? null));
verifie('la fiche ne lit plus /clients/{id}/invoices', !array_key_exists('factures', $fc) && !isset($GLOBALS['rep']['GET /shops/3/clients/805/invoices']));
$GLOBALS['rep']['GET /shops/3/clients/805/unpaid-invoices'] = [500, ['description' => 'BOOM']];
$fc = ep_clients_fiche();
verifie('impayés illisibles : la fiche le dit, sans crédit inventé', $fc['impayes'] === null && str_contains((string) $fc['impayesMotif'], 'ne rend pas') && !isset($fc['credit']), json_encode([$fc['impayesMotif'] ?? null, $fc['credit'] ?? 'absent']));
$GLOBALS['rep']['GET /shops/3/clients/805/unpaid-invoices'] = [200, ['data' => [$brut]]];

echo "Sans le compte du magasin\n";
$GLOBALS['jeton'] = null;
foreach ([['etablir', ['type' => 'facture', 'client' => 802, 'tickets' => [2], 'date' => $auj]], ['payee', ['id' => 6008, 'date' => $auj]], ['email', ['id' => 6008]],
    ['peppol', ['id' => 6008]], ['avoir', ['id' => 6008, 'motif' => 'abc', 'lignes' => ['g1' => 1]]], ['relance', ['client' => 805, 'factures' => [6008]]]] as [$a, $corps]) {
    [$r, $code, $E] = ecrit($a, $corps);
    verifie($a . ' : refusé, rien envoyé', $code === 403 && $E === [], $code . ' ' . json_encode($r));
}
[$r, $code] = ecrit('inconnue', []);
verifie('action inconnue : 404', $code === 404);
$GLOBALS['jeton'] = 'j'; $GLOBALS['shopJeton'] = 9;
[$r, $code, $env] = ecrit('peppol', ['id' => 501]);
verifie('le compte d’un autre magasin : Peppol refusé, rien n’est envoyé', $code === 403 && $env === [], json_encode([$code, $r]));
[$r, $code, $env] = ecrit('relance', ['client' => 4, 'factures' => [501], 'ton' => 'aimable']);
verifie('le compte d’un autre magasin : relance refusée', $code === 403 && $env === []);
unset($GLOBALS['shopJeton']);

ob_end_flush();
echo "\n$ok ok, $ko KO\n";
exit($ko > 0 ? 1 : 0);
