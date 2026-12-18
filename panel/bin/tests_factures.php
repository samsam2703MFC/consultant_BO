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
    public static function requete(string $m, string $p, ?array $b = null, int $t = 20): array { if ($m !== 'GET') { $GLOBALS['cockpit'][] = $m . ' ' . $p; } return ['code' => 403, 'data' => ['description' => 'SHOP_TOKEN_REQUIRED'], 'erreur' => null]; }
    public static function getParallele(array $c, int $n = 4, int $t = 25): array { $o = []; foreach ($c as $k => $p) { $r = tfbmAppel('GET', $p); $o[$k] = $r !== null && $r['code'] === 200 ? $r['corps'] : null; } return $o; }
    public static function binaire(string $p): array { return [404, '', 'text/plain']; }
    /** Le ZIP des factures (lot 4) : l'appel noté (chemin, corps, langue, jeton) ; la réponse posée par le test. */
    public static function binairePost(string $p, mixed $corps, int $t = 60, ?string $langue = null): array
    {
        $GLOBALS['zipAppels'][] = [$p, $corps, $langue, self::$jetonImpose];
        return $GLOBALS['zipRep'] ?? [200, "PK\x03\x04zip-de-tfbuddy", 'application/zip'];
    }
}
/** Le compte du magasin (tfb_magasin.php) : des réponses toutes faites par « méthode chemin » ; les envois, dans l'ordre. */
$GLOBALS['jeton'] = 'j'; $GLOBALS['rep'] = []; $GLOBALS['envois'] = []; $GLOBALS['corpsTest'] = []; $GLOBALS['cockpit'] = [];
function tfbmJeton(): ?string { return $GLOBALS['jeton']; }
function tfbmCharge(string $j): ?array { return ['sub' => 57, 'id_shop' => $GLOBALS['shopJeton'] ?? 3]; }
function tfbmAppel(string $m, string $p, ?array $b = null, int $t = 25): ?array
{
    if ($GLOBALS['jeton'] === null) { return null; }
    if ($m !== 'GET') { $GLOBALS['envois'][] = [$m . ' ' . $p, $b]; }
    $r = $GLOBALS['rep'][$m . ' ' . $p] ?? ($m === 'GET' ? [404, ['description' => 'NOT_FOUND_TEST']] : [200, ['success' => true]]);
    if ($r instanceof Closure) { $r = $r(); }   // une réponse qui change après un envoi (la facture relue)
    return ['code' => $r[0], 'corps' => $r[1], 'erreur' => null, 'compte' => 'magasin'];
}
function setting(string $k, mixed $d = null): mixed { return $d; }
function body(): array { return $GLOBALS['corpsTest']; }
function journalAdd(string $a, string $k, ?string $p, string $m): void {}

require __DIR__ . '/../src/clients_panel.php';
require __DIR__ . '/../src/achats.php';
require __DIR__ . '/../src/caisse.php';
require __DIR__ . '/../src/factures.php';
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
    'corrections' => [['id' => 7001, 'correction_number' => 'NC-1', 'invoiced_date' => '2026-11-12', 'total_gross' => 89.2]]], [], '2026-12-03');
verifie('facture payée : pas en retard', $f2['payee'] && !$f2['retard'] && $f2['payeeLe'] === '2026-11-10');
verifie('facture corrigée : montant après la note, montant avant', $f2['montant'] === 89.2 && $f2['avant'] === 96.0);
verifie('facture : différée, envoyée par Peppol', $f2['differee'] && $f2['peppol'] === 'envoyee');
verifie('note de crédit : numéro, montant retiré (la facture moins son total_gross), Peppol', $f2['corrections'][0]['numero'] === 'NC-1' && $f2['corrections'][0]['montant'] === -6.8 && $f2['corrections'][0]['peppol'] === 'non', json_encode($f2['corrections'][0]));
$f3 = facFacture(['id' => 2, 'consignee_tax_number' => 'BE1', 'peppol_error' => 'pas inscrit', 'due_date' => '2026-12-30', 'invoice_value' => 40], [], '2026-12-03');
verifie('Peppol refusé : l’erreur dite, traduite', $f3['peppol'] === 'erreur' && str_contains((string) $f3['peppolErreur'], 'n’est pas inscrit sur Peppol') && $f3['peppolFiche'] && !$f3['retard'], (string) $f3['peppolErreur']);
verifie('particulier : pas de Peppol', facFacture(['id' => 3])['peppol'] === null);
verifie('was_paid absent : non payée', !facFacture(['id' => 4])['payee']);
$R = facResume([$f, $f2, $f3]);
verifie('résumé : nombre, payées, à payer', $R['n'] === 3 && $R['payees'] === 1 && $R['aPayer'] === 2);
verifie('résumé : en retard, différées, Peppol', $R['enRetard'] === 1 && $R['montantEnRetard'] === 152.4 && $R['differees'] === 1 && $R['peppolNon'] === 1 && $R['peppolErreur'] === 1);
// Émises : les entreprises seules, comme la liste par date du panel ; les particuliers comptés à part (audit fonctionnel du
// 04/12/2026, part 2, D6).
$fp = facFacture(['id' => 5, 'invoice_number' => 'F5', 'invoice_value' => 12.8, 'was_paid' => 1], [], '2026-12-03');
$fq = facFacture(['id' => 6, 'invoice_number' => 'F6', 'invoice_value' => 20], [], '2026-12-03');
[$RE, $PA] = facEmisesEntreprises([$f, $fp, $f2, $fq, $f3]);
verifie('Émises (D6) : le résumé des seules entreprises, les particuliers à part (nombre, montant, à payer)', !$fp['b2b'] && !$fq['b2b'] && $RE === $R
    && $PA === ['n' => 2, 'total' => 32.8, 'aPayer' => 1], json_encode([$RE, $PA]));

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
    'GET /invoices/6011?with_corrections=1' => [200, ['data' => ['id' => 6011, 'id_shop' => 3, 'invoice_number' => 'F11', 'invoiced_date' => $auj]]],
    // La fiche de l'entreprise (`{client, profile}`, ClientModel du panel) et les participants Peppol du magasin
    // (PeppolParticipantModel : `{id, id_shop, identifier, is_active}`), lus avant l'envoi.
    'GET /shops/3/clients/805' => [200, ['client' => ['id' => 805, 'is_b2b' => 1, 'company_name' => 'Centre de formation Horizon', 'tax_number' => 'BE0789114256',
        'street' => 'Rue de la Station', 'street_number' => '12', 'zip' => '6000', 'city' => 'Charleroi', 'peppol_identifier' => '0208:0789114256', 'peppol_verified' => 1],
        'profile' => ['credit_enabled' => 0]]],
    'GET /shops/3/peppol-participants' => [200, ['data' => [['id' => 4, 'id_shop' => 3, 'identifier' => '0208:0700000003', 'is_active' => 1]]]],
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
// Confort 4 (audit du 04/12/2026) : un client aux conditions plus longues que 120 jours va jusqu'à son délai.
$GLOBALS['rep']['GET /shops/3/clients/deferral-pending'] = [200, ['data' => [['id' => 800, 'company_name' => 'Hainaut test', 'payment_terms' => 150, 'personal_discount_percent' => 5]]]];
[$r, $code, $E] = ecrit('etablir', ['type' => 'differe', 'client' => 800, 'tickets' => [13], 'date' => $auj, 'delai' => 150]);
verifie('différé : 150 jours pour un client à 150 jours', $code === 200 && ($E[0][1]['term_payment'] ?? null) === 150, json_encode([$code, $r]));
[$r, $code, $E] = ecrit('etablir', ['type' => 'differe', 'client' => 800, 'tickets' => [13], 'date' => $auj, 'delai' => 151]);
verifie('différé : au-delà du délai du client, refusé (1 à 150)', $code === 400 && $E === [] && str_contains((string) ($r['error'] ?? ''), '150'), json_encode($r));
$GLOBALS['rep']['GET /shops/3/clients/deferral-pending'] = [200, ['data' => [['id' => 800, 'company_name' => 'Hainaut test', 'payment_terms' => 30, 'personal_discount_percent' => 5]]]];
[$r, $code, $E] = ecrit('etablir', ['type' => 'differe', 'client' => 800, 'tickets' => [13], 'date' => $auj, 'delai' => 121]);
verifie('différé : client à 30 jours, 121 refusé (le plafond reste 120)', $code === 400 && $E === []);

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
verifie('Peppol refusé : dit en clair, la fiche à ouvrir', $code === 422 && str_contains($r['error'], 'pas inscrit sur Peppol') && ($r['fiche']['id'] ?? 0) === 805 && $E[0][0] === 'POST /invoices/6008/send/peppol', json_encode([$code, $r]));
[$r, $code, $E] = ecrit('peppol', ['id' => 6008, 'correction' => 7009]);
verifie('note déjà envoyée par Peppol : refus', $code === 409 && $E === []);
[$r, $code, $E] = ecrit('peppol', ['id' => 6011]);
verifie('Peppol : pas pour un particulier', $code === 400 && $E === []);

[$r, $code, $E] = ecrit('avoir', ['id' => 6008, 'motif' => 'Deux salades non livrées.', 'lignes' => ['g1' => 2]]);
verifie('note de crédit : l’état final envoyé', $code === 200 && $E[0][0] === 'POST /invoices/6008/corrections' && count($E[0][1]['desired_lines']) === 2 && $r['montant'] === 18.0);
verifie('note de crédit : sans id rendu, pas de note (le PDF de la facture s’ouvre)', array_key_exists('note', $r) && $r['note'] === null, json_encode($r));
// « Différent » 8 : l'id de la note établie (`inserted_id`, comme Établir) pour ouvrir son PDF.
$GLOBALS['rep']['POST /invoices/6008/corrections'] = [200, ['status' => 'success', 'inserted_id' => 7100]];
[$r, $code, $E] = ecrit('avoir', ['id' => 6008, 'motif' => 'Deux salades non livrées.', 'lignes' => ['g1' => 2]]);
verifie('note de crédit : son id rendu', $code === 200 && $r['note'] === 7100, json_encode($r));
unset($GLOBALS['rep']['POST /invoices/6008/corrections']);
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

echo "Peppol : l'état, le refus lisible (04/12/2026, lot 1)\n";
verifie('état : PENDING → en cours, sans bouton', facPeppolEtat(['peppol_status' => 'PENDING'], true) === 'encours');
verifie('état : un statut inconnu → en cours (pas de second envoi)', facPeppolEtat(['peppol_status' => 'IN_FLIGHT'], true) === 'encours');
verifie('état : ERROR l’emporte sur was_sent_peppol', facPeppolEtat(['peppol_status' => 'ERROR', 'was_sent_peppol' => 1], true) === 'erreur');
verifie('état : un ancien refus, puis un envoi réussi → envoyée', facPeppolEtat(['was_sent_peppol' => 1, 'peppol_error' => '{"errors":[{"rule":"PEPPOL-EN16931-R008"}]}'], true) === 'envoyee');
verifie('état : DELIVERED → envoyée', facPeppolEtat(['peppol_status' => 'DELIVERED'], true) === 'envoyee');
verifie('état : une entreprise jamais envoyée → non ; un particulier → rien', facPeppolEtat([], true) === 'non' && facPeppolEtat(['peppol_status' => 'NOT_SENT'], false) === null);
// Les refus vus en ligne (2026) : la forme du point d'accès, gardée en texte JSON dans `peppol_error`.
$r008 = json_encode(['status' => 'ERROR', 'errors' => [
    ['rule' => 'PEPPOL-EN16931-R008', 'message' => 'Document MUST not contain empty elements.', 'location' => '/Invoice/cac:AccountingCustomerParty/cac:Party/cac:PostalAddress/cbc:StreetName'],
    ['rule' => 'PEPPOL-EN16931-R008', 'message' => 'Document MUST not contain empty elements.', 'location' => '/Invoice/cac:AccountingCustomerParty/cac:Party/cac:PostalAddress/cbc:CityName'],
    ['rule' => 'PEPPOL-EN16931-R008', 'message' => 'Document MUST not contain empty elements.', 'location' => '/Invoice/cac:AccountingCustomerParty/cac:Party/cac:PostalAddress/cbc:PostalZone']]]);
$x = facPeppolRaison($r008);
verifie('R008 rue, ville, code postal : « l’adresse de l’entreprise est vide », la fiche', $x['code'] === 'adresse' && $x['fiche'] && str_contains($x['texte'], 'L’adresse de l’entreprise est vide (rue, ville, code postal) : complétez la fiche'), json_encode($x));
$x = facPeppolRaison(['errors' => [['rule' => 'PEPPOL-EN16931-R008', 'location' => '/Invoice/cac:AccountingCustomerParty/cac:Party/cac:PostalAddress/cbc:PostalZone']]]);
verifie('R008 code postal seul : incomplète', $x['code'] === 'adresse' && str_contains($x['texte'], 'code postal vide'));
$x = facPeppolRaison('{"errors":[{"rule":"PEPPOL-EN16931-R120","message":"Invoice line net amount MUST equal (Invoiced quantity * (Item net price/item price base quantity) + Sum of invoice line charge amount - sum of invoice line allowance amount","location":"/Invoice/cac:InvoiceLine[2]"}]}');
verifie('R120 : une ligne', $x['code'] === 'ligne' && !str_contains($x['texte'], '{'));
$x = facPeppolRaison('{"code":"RECIPIENT_NOT_IN_PEPPOL","message":"Receiver 0208:0412338901 not found in SML"}');
verifie('RECIPIENT_NOT_IN_PEPPOL : « le destinataire n’est pas inscrit sur Peppol »', $x['code'] === 'destinataire' && str_contains($x['texte'], 'Le destinataire n’est pas inscrit sur Peppol'));
$x = facPeppolRaison('{"errors":[{"rule":"PEPPOL-EN16931-R008","location":"/Invoice/cac:AdditionalDocumentReference/cac:Attachment/cbc:EmbeddedDocumentBinaryObject"}]}');
verifie('R008 sur le PDF joint', $x['code'] === 'pdf');
$x = facPeppolRaison('{"message":"Access point unavailable, try later"}');
verifie('autre : le message court de TF Buddy', $x['code'] === 'autre' && $x['texte'] === 'Access point unavailable, try later');
$x = facPeppolRaison('{"errors":[{"rule":"PEPPOL-COMMON-R043","flag":"fatal"}]}');
verifie('autre sans message : les codes, jamais le JSON', !str_contains($x['texte'], '{') && !str_contains($x['texte'], '"') && str_contains($x['texte'], 'PEPPOL-COMMON-R043'), $x['texte']);
verifie('sans refus : null', facPeppolRaison('') === null && facPeppolRaison(null) === null);
$f9 = facFacture(['id' => 9, 'consignee_tax_number' => 'BE1', 'peppol_status' => 'ERROR', 'peppol_error' => $r008], [], '2026-12-03');
verifie('facture refusée : le texte traduit, la fiche à compléter', $f9['peppolErreur'] === 'L’adresse de l’entreprise est vide (rue, ville, code postal) : complétez la fiche.' && $f9['peppolFiche']);
verifie('réponse 200 avec un refus dans le corps', facPeppolReponseEchec(['status' => 'FAILED', 'peppol_error' => $r008])['code'] === 'adresse' && facPeppolReponseEchec(['success' => true]) === null);

echo "Peppol : l'entreprise et le magasin, avant l'envoi\n";
$GLOBALS['rep']['GET /shops/3/clients/805'] = [200, ['client' => ['id' => 805, 'is_b2b' => 1, 'company_name' => 'Centre de formation Horizon', 'tax_number' => 'BE0789114256',
    'street' => 'Rue de la Station', 'street_number' => '12', 'zip' => '6000', 'city' => 'Charleroi', 'peppol_identifier' => '0208:0789114256', 'peppol_verified' => 1], 'profile' => []]];
verifie('identifiant : 0208 et 10 chiffres', facPeppolForme('0208:0412338901') && !facPeppolForme('0208:BE0412338901') && !facPeppolForme('BE0412338901') && facPeppolForme('9925:BE0412338901'));
$e = facClientPeppol(['id' => 808, 'company_name' => 'Garage test', 'street' => '', 'zip' => '6000', 'city' => '', 'peppol_identifier' => '0208:0123456789', 'peppol_verified' => 0]);
verifie('entreprise : rue et ville vides, identifiant non vérifié', $e['manques'] === ['rue', 'ville'] && $e['verifie'] === false && $e['texte'] === 'adresse incomplète (rue, ville vide)', json_encode($e));
$e = facClientPeppol(['id' => 1, 'company_name' => 'X', 'tax_number' => 'BE0000000196', 'invoice_address' => 'Rue 1', 'invoice_postal_code' => '1000', 'invoice_city' => 'Bruxelles']);
verifie('entreprise : l’adresse de facturation suffit ; sans identifiant, rien ne bloque, un avertissement', $e['manques'] === [] && $e['texte'] === null && $e['sansId']
    && str_contains((string) $e['avertissement'], 'cherchera l’entreprise par son numéro de TVA'), json_encode($e));
$e = facClientPeppol(['id' => 2, 'company_name' => 'Y', 'tax_number' => '', 'street' => 'Rue 1', 'zip' => '1000', 'city' => 'Bruxelles']);
verifie('entreprise : ni identifiant ni TVA → bloque', $e['manques'] === ['tva'] && str_contains((string) $e['texte'], 'pas de numéro de TVA') && $e['avertissement'] === null, json_encode($e));
$e = facClientPeppol(['id' => 3, 'company_name' => 'Z', 'tax_number' => '', 'street' => 'Rue 1', 'zip' => '1000', 'city' => 'Bruxelles', 'peppol_identifier' => '0208:0123456789']);
verifie('entreprise : un identifiant sans TVA suffit', $e['manques'] === [] && !$e['sansId'] && $e['avertissement'] === null);
$e = facClientPeppol(['id' => 4, 'company_name' => 'W', 'tax_number' => 'BE0123456789', 'street' => 'Rue 1', 'zip' => '1000', 'city' => 'Bruxelles', 'peppol_identifier' => 'BE0123456789']);
verifie('entreprise : un identifiant mal écrit bloque toujours', $e['manques'] === ['peppol_forme'] && str_contains((string) $e['texte'], 'mal écrit'));
verifie('participants : un inactif ne compte pas', facParticipants(['data' => [['identifier' => '0208:1', 'is_active' => 0]]])['actif'] === false
    && facParticipants([['identifier' => '0208:1']])['actif'] === true && facParticipants([])['participants'] === []);
verifie('fiche du magasin : l’identifiant Peppol actif (E19)', dmPeppolMagasin([['identifier' => '0208:9', 'is_active' => 0], ['identifier' => '0208:0700000003', 'is_active' => 1]]) === '0208:0700000003' && dmPeppolMagasin(null) === null);
$_GET = ['shop' => '3', 'clients' => '805,808']; http_response_code(200);
$GLOBALS['rep']['GET /shops/3/clients/808'] = [200, ['client' => ['id' => 808, 'company_name' => 'Garage test', 'street' => '', 'zip' => '', 'city' => '', 'peppol_identifier' => '0208:0123456789']]];
$rp = facRoute('GET', '/dashboard/factures/peppol');
verifie('GET peppol : le magasin inscrit, ce qui manque à chaque entreprise', $rp['magasinPeppol']['actif'] && $rp['entreprises']->{'805'}['manques'] === [] && $rp['entreprises']->{'808'}['manques'] === ['rue', 'cp', 'ville'], json_encode($rp));

echo "Peppol : l'envoi\n";
$GLOBALS['rep']['GET /invoices/6012?with_corrections=1'] = fn () => [200, ['data' => ['id' => 6012, 'id_shop' => 3, 'id_client' => 805, 'invoice_number' => 'F-3-2026-0112', 'consignee_tax_number' => 'BE0789114256']
    + ($GLOBALS['envois'] !== [] ? ['peppol_status' => 'PENDING'] : [])]];
$GLOBALS['cockpit'] = [];
[$r, $code, $E] = ecrit('peppol', ['id' => 6012]);
verifie('envoyé : la facture relue, « en cours »', $code === 200 && $r['etat'] === 'encours' && $E === [['POST /invoices/6012/send/peppol', []]], json_encode([$code, $r, $E]));
[$r, $code, $E] = ecrit('peppol', ['id' => 6013]);
$GLOBALS['rep']['GET /invoices/6013?with_corrections=1'] = [200, ['data' => ['id' => 6013, 'id_shop' => 3, 'id_client' => 805, 'invoice_number' => 'F13', 'consignee_tax_number' => 'BE1', 'peppol_status' => 'PENDING']]];
[$r, $code, $E] = ecrit('peppol', ['id' => 6013]);
verifie('déjà en cours : refus, rien envoyé', $code === 409 && str_contains($r['error'], 'en cours') && $E === []);
$GLOBALS['rep']['GET /invoices/6014?with_corrections=1'] = fn () => [200, ['data' => ['id' => 6014, 'id_shop' => 3, 'id_client' => 805, 'invoice_number' => 'F14', 'consignee_tax_number' => 'BE1']
    + ($GLOBALS['envois'] !== [] ? ['peppol_status' => 'ERROR', 'peppol_error' => $r008] : [])]];
$GLOBALS['rep']['POST /invoices/6014/send/peppol'] = [200, ['status' => 'ERROR', 'peppol_error' => $r008]];
[$r, $code] = ecrit('peppol', ['id' => 6014]);
verifie('refusé dans une réponse 200 : l’état relu, la raison en clair, la fiche', $code === 200 && $r['etat'] === 'erreur' && str_contains($r['raison'], 'adresse de l’entreprise est vide') && $r['fiche']['id'] === 805 && !str_contains($r['raison'], '{'), json_encode($r));
$GLOBALS['rep']['GET /invoices/6015?with_corrections=1'] = [200, ['data' => ['id' => 6015, 'id_shop' => 3, 'id_client' => 805, 'invoice_number' => 'F15', 'consignee_tax_number' => 'BE1']]];
$GLOBALS['rep']['POST /invoices/6015/send/peppol'] = [0, null];
[$r, $code, $E] = ecrit('peppol', ['id' => 6015]);
verifie('sans réponse : « issue incertaine, relisez », un seul envoi', $code === 202 && !empty($r['incertain']) && str_contains($r['texte'], 'Relisez dans un instant') && count($E) === 1, json_encode([$code, $r]));
$GLOBALS['rep']['POST /invoices/6015/send/peppol'] = [401, ['description' => 'TOKEN_EXPIRED']];
[$r, $code, $E] = ecrit('peppol', ['id' => 6015]);
verifie('session du magasin expirée : dit, jamais le compte du cockpit', $code === 403 && !empty($r['magasinExpire']) && $GLOBALS['cockpit'] === [], json_encode([$code, $r, $GLOBALS['cockpit']]));
$GLOBALS['rep']['POST /invoices/6015/send/peppol'] = [409, ['description' => 'PANEL_CONTEXT_CHANGED']];
[$r, $code] = ecrit('peppol', ['id' => 6015]);
verifie('session passée sur un autre magasin : dit', $code === 403 && str_contains($r['error'] ?? $r['texte'] ?? '', 'changé de magasin'), json_encode($r));
$GLOBALS['rep']['GET /shops/3/clients/805'][1]['client']['street'] = '';
$GLOBALS['rep']['GET /shops/3/clients/805'][1]['client']['city'] = '';
[$r, $code, $E] = ecrit('peppol', ['id' => 6015]);
verifie('adresse de l’entreprise incomplète : refus avant l’envoi, la fiche', $code === 422 && $r['manques'] === ['rue', 'ville'] && $r['fiche']['id'] === 805 && $E === [], json_encode([$code, $r]));
$GLOBALS['rep']['GET /shops/3/clients/805'][1]['client']['street'] = 'Rue de la Station';
$GLOBALS['rep']['GET /shops/3/clients/805'][1]['client']['city'] = 'Charleroi';
// Bloquant 1 (audit fonctionnel du 04/12/2026) : TF Buddy envoie sans identifiant, il cherche l'entreprise par sa TVA.
$GLOBALS['rep']['GET /shops/3/clients/805'][1]['client']['peppol_identifier'] = '';
$GLOBALS['rep']['GET /invoices/6019?with_corrections=1'] = fn () => [200, ['data' => ['id' => 6019, 'id_shop' => 3, 'id_client' => 805, 'invoice_number' => 'F19', 'consignee_tax_number' => 'BE0789114256']
    + ($GLOBALS['envois'] !== [] ? ['peppol_status' => 'PENDING'] : [])]];
[$r, $code, $E] = ecrit('peppol', ['id' => 6019]);
verifie('sans identifiant Peppol, avec la TVA : envoyé', $code === 200 && $r['etat'] === 'encours' && $E === [['POST /invoices/6019/send/peppol', []]], json_encode([$code, $r, $E]));
$GLOBALS['rep']['GET /shops/3/clients/805'][1]['client']['tax_number'] = '';
[$r, $code, $E] = ecrit('peppol', ['id' => 6019]);
verifie('ni identifiant ni TVA : refus avant l’envoi, la fiche', $code === 422 && $r['manques'] === ['tva'] && $r['fiche']['id'] === 805 && $E === [], json_encode([$code, $r]));
$GLOBALS['rep']['GET /shops/3/clients/805'][1]['client']['tax_number'] = 'BE0789114256';
$GLOBALS['rep']['GET /shops/3/clients/805'][1]['client']['peppol_identifier'] = '0208:BE0789114256';
[$r, $code, $E] = ecrit('peppol', ['id' => 6019]);
verifie('identifiant mal écrit : refus avant l’envoi', $code === 422 && $r['manques'] === ['peppol_forme'] && $E === [], json_encode([$code, $r]));
$GLOBALS['rep']['GET /shops/3/clients/805'][1]['client']['peppol_identifier'] = '0208:0789114256';
$_GET = ['shop' => '3', 'clients' => '805']; http_response_code(200);
$GLOBALS['rep']['GET /shops/3/clients/805'][1]['client']['peppol_identifier'] = '';
$rp = facRoute('GET', '/dashboard/factures/peppol');
verifie('onglet Peppol : sans identifiant, rien ne manque, l’avertissement', $rp['entreprises']->{'805'}['manques'] === [] && $rp['entreprises']->{'805'}['avertissement'] !== null, json_encode($rp['entreprises']));
$GLOBALS['rep']['GET /shops/3/clients/805'][1]['client']['peppol_identifier'] = '0208:0789114256';

echo "Peppol : renvoyer un document déjà remis\n";
$GLOBALS['rep']['GET /invoices/6016?with_corrections=1'] = [200, ['data' => ['id' => 6016, 'id_shop' => 3, 'id_client' => 805, 'invoice_number' => 'F16', 'consignee_tax_number' => 'BE1', 'was_sent_peppol' => 1,
    'corrections' => [['id' => 7016, 'correction_number' => 'NC-16', 'was_sent_peppol' => 1]]]]];
[$r, $code, $E] = ecrit('peppol', ['id' => 6016]);
verifie('déjà envoyée, sans confirmation : 409, rien envoyé', $code === 409 && !empty($r['confirmer']) && $E === [], json_encode([$code, $r]));
[$r, $code, $E] = ecrit('peppol', ['id' => 6016, 'confirme' => '1']);
verifie('une confirmation qui n’est pas true : refusée', $code === 409 && $E === []);
[$r, $code, $E] = ecrit('peppol', ['id' => 6016, 'confirme' => true]);
verifie('confirmé : renvoyée, un seul envoi, l’état relu', $code === 200 && $r['renvoi'] === true && $r['etat'] === 'envoyee' && $E === [['POST /invoices/6016/send/peppol', []]], json_encode([$code, $r, $E]));
[$r, $code, $E] = ecrit('peppol', ['id' => 6016, 'correction' => 7016, 'confirme' => true]);
verifie('note de crédit renvoyée : la route des corrections', $code === 200 && $r['renvoi'] && $E === [['POST /corrections/7016/send/peppol', []]], json_encode([$code, $r, $E]));
$GLOBALS['rep']['GET /shops/3/clients/805'][1]['client']['peppol_identifier'] = '';
[$r, $code, $E] = ecrit('peppol', ['id' => 6016, 'confirme' => true]);
verifie('renvoi à une entreprise sans identifiant Peppol : renvoyée (bloquant 1)', $code === 200 && $r['renvoi'] && $E === [['POST /invoices/6016/send/peppol', []]], json_encode([$code, $r, $E]));
$GLOBALS['rep']['GET /shops/3/clients/805'][1]['client']['peppol_identifier'] = '0208:0789114256';
$GLOBALS['rep']['POST /invoices/6016/send/peppol'] = [200, ['status' => 'ERROR', 'peppol_error' => $r008]];
[$r, $code, $E] = ecrit('peppol', ['id' => 6016, 'confirme' => true]);
verifie('renvoi refusé dans une réponse 200 : dit, l’état ne change pas', $code === 422 && str_contains($r['error'], 'refuse le renvoi') && count($E) === 1, json_encode([$code, $r]));
$GLOBALS['rep']['POST /invoices/6016/send/peppol'] = [0, null];
[$r, $code, $E] = ecrit('peppol', ['id' => 6016, 'confirme' => true]);
verifie('renvoi sans réponse : « issue incertaine », un seul envoi', $code === 202 && !empty($r['incertain']) && count($E) === 1, json_encode([$code, $r]));
$GLOBALS['rep']['GET /shops/3/peppol-participants'] = [200, ['data' => []]];
[$r, $code, $E] = ecrit('peppol', ['id' => 6015]);
verifie('magasin pas inscrit : refus clair, rien envoyé', $code === 422 && ($r['magasinPeppol'] ?? null) === false && str_contains($r['error'], 'Inscrire le magasin') && $E === []);
[$r, $code, $E] = ecrit('peppol-inscrire', []);
verifie('inscrire le magasin : POST [] sur ses participants', $code === 200 && $E === [['POST /shops/3/peppol-participants', []]], json_encode([$code, $r, $E]));
$GLOBALS['rep']['GET /shops/3/peppol-participants'] = [200, ['data' => [['id' => 4, 'id_shop' => 3, 'identifier' => '0208:0700000003', 'is_active' => 1]]]];
[$r, $code, $E] = ecrit('peppol-inscrire', []);
verifie('déjà inscrit : refus, rien envoyé', $code === 409 && $E === []);

echo "Destinataire, référence, tickets\n";
[$r, $code, $E] = ecrit('destinataire', ['id' => 6008, 'nom' => 'Centre Horizon asbl', 'adresse1' => 'Rue de la Station 12', 'adresse2' => '6000 Charleroi', 'tva' => 'be 0789.114.256']);
verifie('destinataire : PATCH consignee_*, la TVA normalisée', $code === 200 && $E === [['PATCH /invoices/6008', ['consignee_name' => 'Centre Horizon asbl', 'consignee_address_1' => 'Rue de la Station 12',
    'consignee_address_2' => '6000 Charleroi', 'consignee_tax_number' => 'BE0789114256']]], json_encode($E));
[$r, $code, $E] = ecrit('destinataire', ['id' => 6008, 'nom' => '']);
verifie('destinataire sans nom : refusé', $code === 400 && $E === []);
$GLOBALS['rep']['GET /invoices/6013'] = $GLOBALS['rep']['GET /invoices/6013?with_corrections=1'];
[$r, $code, $E] = ecrit('destinataire', ['id' => 6013, 'nom' => 'X']);
verifie('destinataire d’une facture en cours d’envoi Peppol : refusé', $code === 409 && $E === []);
[$r, $code, $E] = ecrit('reference', ['id' => 6008, 'reference' => 'BC-2026-118']);
verifie('référence : reference_comment', $code === 200 && $E === [['PATCH /invoices/6008', ['id' => 6008, 'reference_comment' => 'BC-2026-118']]]);
[$r, $code, $E] = ecrit('ticket', ['client' => 800, 'type' => 'differe', 'ticket' => 13, 'champ' => 'bon', 'valeur' => 'BC-9']);
verifie('bon de commande d’un ticket : order_ref', $code === 200 && $E === [['PATCH /transactions/13', ['order_ref' => 'BC-9']]], json_encode([$code, $r, $E]));
[$r, $code, $E] = ecrit('ticket', ['client' => 800, 'type' => 'differe', 'ticket' => 77, 'champ' => 'bon', 'valeur' => 'X']);
verifie('ticket d’un autre client : relire, rien envoyé', $code === 409 && $E === []);
$GLOBALS['rep']['GET /invoices/6008/transactions'] = [200, ['data' => [['id' => 920501]]]];
[$r, $code, $E] = ecrit('ticket', ['facture' => 6008, 'ticket' => 920501, 'champ' => 'remarque', 'valeur' => 'livré au 2e étage']);
verifie('remarque d’un ticket de la facture', $code === 200 && $E === [['PATCH /transactions/920501', ['id' => 920501, 'remark' => 'livré au 2e étage']]]);
[$r, $code, $E] = ecrit('ticket', ['facture' => 6008, 'ticket' => 920999, 'champ' => 'remarque', 'valeur' => 'x']);
verifie('remarque d’un ticket hors de la facture : refusée', $code === 404 && $E === []);
$GLOBALS['rep']['GET /shops/3/clients/800/transactions/deferral-pending?include=products'][1]['data'][2]['products'] = [
    ['id_product' => 21, 'product_name' => 'Lasagne', 'unit_gross_price' => 12.5, 'quantity' => 2, 'item_discount_value' => 0, 'personal_discount_value' => 0]];
[$r, $code, $E] = ecrit('ticket-remise', ['client' => 800, 'ticket' => 13, 'remises' => ['21' => '2,50']]);
verifie('remise par produit : PATCH /transactions/{t}/products', $code === 200 && $E === [['PATCH /transactions/13/products', [['id_product' => 21, 'item_discount_value' => 2.5]]]], json_encode([$code, $r, $E]));
[$r, $code, $E] = ecrit('ticket-remise', ['client' => 800, 'ticket' => 13, 'remises' => ['21' => 30]]);
verifie('remise au-delà de la ligne : refusée', $code === 400 && $E === []);
[$r, $code, $E] = ecrit('ticket-remise', ['client' => 800, 'ticket' => 13, 'remises' => ['99' => 1]]);
verifie('remise d’un produit hors du ticket : refusée', $code === 400 && $E === []);

echo "Note de crédit complète\n";
[$D, $err, $m] = facAvoirLignes($L, ['g1' => ['q' => 4, 'pu' => 9]]);
verifie('prix baissé : la remise garde son montant, la note = la différence', $err === null && $D[0]['unit_gross_price'] === 9.0 && $D[0]['item_discount_value'] === 2.0 && $m === 2.0, json_encode([$err, $m]));
[$D, $err, $m] = facAvoirLignes($L, ['g2' => ['q' => 4, 'remise' => 5]]);
verifie('remise ajoutée sur une ligne', $err === null && $D[1]['item_discount_value'] === 5.0 && $m === 5.0);
$P = facProduits(['data' => [['id' => 31, 'name' => 'Brownie', 'suggested_sale_price' => '3.2', 'tax_val_perc' => 6], ['id' => 11, 'name' => 'Salade du chef', 'suggested_sale_price' => 9.5, 'tax_val_perc' => 6]]]);
[$D, $err, $m] = facAvoirLignes($L, ['g1' => 2], [['produit' => 31, 'q' => 1]], $P);
verifie('un produit ajouté, sa clé id|prix|tva', $err === null && end($D)['group_key'] === '31|3.20|6' && $m === 14.8, json_encode([$err, $m, end($D)]));
verifie('un ajout qui augmente la facture : refusé', str_contains((string) facAvoirLignes($L, [], [['produit' => 31, 'q' => 1]], $P)[1], 'nouvelle facture'));
verifie('un produit hors de la vente : refusé', facAvoirLignes($L, ['g1' => 2], [['produit' => 77]], $P)[1] !== null);
$L2 = $L; $L2[0]['cle'] = '11|9.50|6';   // la clé réelle d'une ligne : id|prix|tva
verifie('un produit déjà sur la facture au même prix : refusé', str_contains((string) facAvoirLignes($L2, ['11|9.50|6' => 1], [['produit' => 11, 'pu' => 9.5]], $P)[1], 'déjà sur la facture'));
verifie('une remise au-delà de la ligne : refusée', facAvoirLignes($L, ['g1' => ['q' => 1, 'remise' => 20]])[1] !== null);
$GLOBALS['rep']['GET /shops/3/products/available'] = [200, ['data' => [['id' => 31, 'name' => 'Brownie', 'suggested_sale_price' => 3.2, 'tax_val_perc' => 6]]]];
[$r, $code, $E] = ecrit('avoir', ['id' => 6008, 'motif' => 'Salades remplacées par un dessert.', 'lignes' => ['g1' => ['q' => 2]], 'ajouts' => [['produit' => 31, 'q' => 2]]]);
verifie('note de crédit envoyée avec la ligne ajoutée', $code === 200 && count($E[0][1]['desired_lines']) === 3 && $r['montant'] === 11.6, json_encode([$code, $r]));

echo "Les entreprises aux impayés, toutes les factures d'un client\n";
$GLOBALS['rep']['GET /shops/3/unpaid-invoices/clients'] = [200, ['data' => [['id' => 805, 'is_b2b' => 1, 'company_name' => 'Centre de formation Horizon'], ['id' => 9, 'is_b2b' => 0, 'name' => 'Léa']]]];
$_GET = ['shop' => '3']; http_response_code(200);
$ru = facRoute('GET', '/dashboard/factures/impayes-clients');
verifie('impayés des entreprises : les particuliers écartés, l’échu compté', ($ru['ok'] ?? false) && count($ru['clients']) === 1 && $ru['clients'][0]['resume']['echu']['montant'] === 152.4 && $ru['total']['entreprises'] === 1, json_encode($ru));
$GLOBALS['rep']['GET /shops/3/clients/805/invoices'] = [200, ['data' => [$brut, ['id' => 6020, 'id_shop' => 3, 'id_client' => 805, 'was_paid' => 1, 'invoice_value' => 20], ['id' => 6021, 'id_shop' => 4, 'id_client' => 805]]]];
$_GET = ['shop' => '3', 'client' => '805']; http_response_code(200);
$rc = facRoute('GET', '/dashboard/factures/client');
verifie('toutes les factures d’un client : payées comprises, un autre magasin écarté', count($rc['factures']) === 2 && $rc['resume']['payees'] === 1, json_encode($rc));
unset($GLOBALS['rep']['GET /shops/3/clients/805/invoices']);

echo "Les factures d'une entreprise par son numéro de TVA (18/12/2026)\n";
$casTva = ['BE0412.338.901' => 'BE0412338901', 'be 0412 338 901' => 'BE0412338901', '0412338901' => 'BE0412338901', '412338901' => null, 'BE0412.338.90' => null,
    'BE 1012.345.678' => 'BE1012345678', '2412338901' => null, 'FR40303265045' => 'FR40303265045', 'nl 8530.32.198.B01' => 'NL853032198B01',
    'F-3-2026-0110' => null, 'NC-3-2026-0004' => null, '204,80' => null, 'Hainaut' => null, '0412' => null, 'XX12345678901' => null, '' => null];
$tvaKo = [];
foreach ($casTva as $q => $att) { if (facTvaForme((string) $q) !== $att) { $tvaKo[] = $q . ' → ' . var_export(facTvaForme((string) $q), true); } }
verifie('TVA : remise en forme (points, espaces, minuscules, autre pays ; pas 9 chiffres, lus pendant la frappe) ; un n° de facture, un montant, un nom : pas une TVA', $tvaKo === [], implode(' | ', $tvaKo));
$GLOBALS['rep']['GET /shops/3/clients?type=b2b'] = [200, [
    ['id' => 800, 'is_b2b' => 1, 'company_name' => 'Hainaut Assurances', 'tax_number' => 'BE 0412.338.901', 'city' => 'Charleroi', 'iban' => 'BE00SECRET', 'password_hash' => 'x', 'email' => 'compta@exemple.test'],
    ['id' => 801, 'is_b2b' => 1, 'company_name' => 'Techni-Sol SRL', 'tax_number' => 'BE0634551090', 'city' => 'Jumet'],
    ['id' => 802, 'is_b2b' => 1, 'company_name' => 'Ancienne fiche', 'tax_number' => 'BE0412338901', 'merged_into_id' => 800]]];
$_GET = ['shop' => '3', 'tva' => '0412.338.901']; http_response_code(200);
$rt = facRoute('GET', '/dashboard/factures/par-tva');
verifie('par TVA : l’entreprise du magasin trouvée, par liste blanche (ni IBAN, ni e-mail, ni mot de passe), une fiche fusionnée écartée',
    ($rt['ok'] ?? false) && $rt['tva'] === 'BE0412338901' && $rt['entreprises'] === [['id' => 800, 'nom' => 'Hainaut Assurances', 'tva' => 'BE0412338901', 'ville' => 'Charleroi']], json_encode($rt));
$_GET = ['shop' => '3', 'tva' => 'BE0999999999'];
$rt = facRoute('GET', '/dashboard/factures/par-tva');
verifie('par TVA : un numéro qu’aucune entreprise ne porte → liste vide', ($rt['ok'] ?? false) && $rt['entreprises'] === [], json_encode($rt));
$_GET = ['shop' => '3', 'tva' => 'Hainaut']; http_response_code(200);
$rt = facRoute('GET', '/dashboard/factures/par-tva');
verifie('par TVA : un texte qui n’est pas un numéro de TVA → 400, rien n’est lu', http_response_code() === 400 && ($rt['error'] ?? '') === 'numéro de TVA illisible', json_encode($rt));
http_response_code(200);
unset($GLOBALS['rep']['GET /shops/3/clients?type=b2b']); unset($GLOBALS['pclGarde']);
$_GET = ['shop' => '3', 'tva' => 'BE0412338901'];
$rt = facRoute('GET', '/dashboard/factures/par-tva');
verifie('par TVA : TF Buddy ne rend pas la liste → dit, sans inventer', ($rt['ok'] ?? true) === false && str_contains($rt['motif'] ?? '', 'entreprises du magasin'), json_encode($rt));

echo "Lot 4 : les langues du PDF, le ZIP des factures cochées\n";
verifie('langues : pl et it acceptées, une inconnue → fr', facLangue('pl') === 'pl' && facLangue('it') === 'it' && facLangue('de') === 'fr' && facLangue(null) === 'fr');
verifie('langues : fr, en recomposées ; nl (produits traduits par TF Buddy seul), pl, it à l’original', facLangueComposee('fr') && facLangueComposee('en')
    && !facLangueComposee('nl') && !facLangueComposee('pl') && !facLangueComposee('it'));
verifie('ZIP : « PK » tel quel, une enveloppe base64 ouverte, le reste refusé', facZipDe(200, "PK\x03\x04a") === "PK\x03\x04a"
    && facZipDe(200, json_encode(['data' => base64_encode("PK\x03\x04b")])) === "PK\x03\x04b" && facZipDe(200, '{"error":"x"}') === null && facZipDe(500, 'PK') === null && facZipDe(200, '%PDF') === null);
$GLOBALS['rep']['GET /shops/3/invoices?date=2026'] = [200, ['data' => [['id' => 6008, 'id_shop' => 3, 'consignee_name' => 'A'], ['id' => 6009, 'id_shop' => 3, 'consignee_name' => 'B'], ['id' => 7001, 'id_shop' => 4, 'consignee_name' => 'C']]]];
$GLOBALS['zipAppels'] = []; http_response_code(200);
$z = facZip(3, ['ids' => [6008, '6009', 6008], 'periode' => '2026', 'lang' => 'pl']);
$ap = $GLOBALS['zipAppels'][0] ?? null;
verifie('ZIP : POST /invoices/zip, la liste des ids en texte comme le panel, sans doublon', ($z['ok'] ?? false) && $ap !== null && $ap[0] === '/invoices/zip' && $ap[1] === ['6008', '6009'], json_encode([$z['ok'] ?? null, $ap]));
verifie('ZIP : la langue en Accept-Language, le compte du magasin d’abord', $ap !== null && $ap[2] === 'pl' && $ap[3] === 'j');
verifie('ZIP : le fichier de TF Buddy tel quel, nommé', ($z['octets'] ?? '') === "PK\x03\x04zip-de-tfbuddy" && $z['nom'] === 'Factures_2026_2-factures.zip' && $z['n'] === 2, (string) ($z['nom'] ?? ''));
$GLOBALS['zipAppels'] = []; http_response_code(200);
$z = facZip(3, ['ids' => [6008, 7001], 'periode' => '2026']);
verifie('ZIP : une facture d’un autre magasin cochée → refus, rien n’est demandé', http_response_code() === 404 && empty($z['ok']) && $GLOBALS['zipAppels'] === [], json_encode($z));
http_response_code(200);
$z = facZip(3, ['ids' => [], 'periode' => '2026']);
verifie('ZIP : aucune facture cochée → 400', http_response_code() === 400 && empty($z['ok']));
http_response_code(200);
$z = facZip(3, ['ids' => range(1, FAC_ZIP_MAX + 1), 'periode' => '2026']);
verifie('ZIP : au-delà de ' . FAC_ZIP_MAX . ' factures → 422, rien n’est demandé', http_response_code() === 422 && $GLOBALS['zipAppels'] === []);
$GLOBALS['zipRep'] = [200, '{"error":"PDF"}', 'application/json']; http_response_code(200);
$z = facZip(3, ['ids' => [6008], 'periode' => '2026']);
verifie('ZIP : TF Buddy ne rend pas un ZIP → 502, dit', http_response_code() === 502 && str_contains((string) ($z['error'] ?? ''), 'ne rend pas le ZIP'));
$GLOBALS['zipRep'] = [0, null, null]; http_response_code(200);
$z = facZip(3, ['ids' => [6008], 'periode' => '2026']);
verifie('ZIP : sans réponse → 504, moins de factures', http_response_code() === 504 && str_contains((string) ($z['error'] ?? ''), 'moins de factures'));
unset($GLOBALS['zipRep']);
$GLOBALS['rep']['GET /shops/3/clients/805/invoices'] = [200, ['data' => [['id' => 6008, 'id_shop' => 3, 'id_client' => 805, 'was_paid' => 1]]]];
$GLOBALS['zipAppels'] = []; http_response_code(200);
$z = facZip(3, ['ids' => [6008], 'client' => 805, 'lang' => 'xx']);
verifie('ZIP d’un client : contrôlé dans toutes ses factures (payées comprises), langue inconnue → fr', ($z['ok'] ?? false) && ($GLOBALS['zipAppels'][0][2] ?? null) === 'fr' && $z['nom'] === 'Factures_client-805_1-facture.zip', json_encode($z['nom'] ?? $z));
unset($GLOBALS['rep']['GET /shops/3/clients/805/invoices'], $GLOBALS['rep']['GET /shops/3/invoices?date=2026']);

echo "Les bloquants de l'audit fonctionnel (04/12/2026)\n";
$texte = static fn (string $h) => html_entity_decode(strip_tags(str_replace('<br>', "\n", $h)), ENT_QUOTES, 'UTF-8');
$mag = dmMagasinDe(['name' => 'Atelier By Exemple - Gosselies', 'billing_name' => 'SRL Boulangerie Exemple', 'street' => 'rue de l’Exemple', 'street_num' => '12',
    'zip' => '6041', 'city' => 'Gosselies', 'tax_number_prefixe' => 'BE', 'tax_number' => '0000000097', 'bank_iban' => 'BE00 0000 0000 0000', 'bank_swift' => 'gebabebb']);
$eur = static fn (string $t) => preg_replace('/\s/u', ' ', $t);
// Bloquant 2 : la caisse encaisse, la facture n'a ni `was_paid` (détail) ni date de paiement.
verifie('payée : non différée, sans was_paid ni date', facPayee(['deferral_invoice' => 0]) && facPayee(['deferral_invoice' => '0']));
verifie('payée : différée avec une date de paiement', facPayee(['deferral_invoice' => 1, 'date_of_payment' => '2026-11-20']));
verifie('à payer : différée sans date', !facPayee(['deferral_invoice' => 1, 'date_of_payment' => null]) && !facPayee([]));
verifie('was_paid de la liste fait foi', !facPayee(['was_paid' => 0, 'deferral_invoice' => 0]) && facPayee(['was_paid' => 1, 'deferral_invoice' => 1]));
$fc = facFacture(['id' => 6020, 'invoice_number' => 'F20', 'invoiced_date' => '2026-10-02', 'due_date' => null, 'deferral_invoice' => 0, 'invoice_value' => 12.4], [], '2026-12-03');
verifie('Émises : payée à la caisse, ni à payer ni en retard', $fc['payee'] && !$fc['retard'] && facResume([$fc])['aPayer'] === 0, json_encode($fc));
$GLOBALS['rep']['GET /invoices/6020'] = [200, ['data' => ['id' => 6020, 'id_shop' => 3, 'invoice_number' => 'F20', 'invoiced_date' => '2026-10-02', 'deferral_invoice' => 0]]];
[$r, $code, $E] = ecrit('payee', ['id' => 6020, 'date' => $auj]);
verifie('« Marquer payée » sur une facture payée à la caisse : 409, rien envoyé', $code === 409 && $E === [], json_encode([$code, $r]));
$caisse = ['id' => 6021, 'id_shop' => 3, 'invoice_number' => 'F-3-2026-0121', 'invoiced_date' => '2026-11-05', 'deferral_invoice' => 0, 'date_of_payment' => null,
    'consignee_name' => 'Société Fictive', 'consignee_address_1' => 'rue Fictive 1', 'consignee_address_2' => '1000 Bruxelles', 'consignee_tax_number' => 'BE0000000196',
    'invoice_value' => 24.8, 'total_gross' => 24.8, 'grouped_products' => [['product_name' => 'Club', 'unit_gross_price' => 6.2, 'item_tax_perc' => 6, 'quantity' => 4, 'total_gross_value_after_discount' => 24.8]]];
$P = facDocFacture($caisse, $mag, 'fr'); $tP = $P ? $texte($P['html']) : '';
verifie('PDF composé : « Échéance : Payée », ni « À payer » ni IBAN', $P !== null && preg_match('/Échéance\s*Payée/u', $tP) === 1 && !str_contains($tP, 'À payer') && !str_contains($tP, 'BE00 0000'), $tP);
$PN = facDocFacture($caisse, $mag, 'nl');
verifie('PDF composé en néerlandais : « Betaald »', $PN !== null && str_contains($PN['html'], 'Betaald') && !str_contains($PN['html'], 'Te betalen'));

// Bloquant 3 : HT et TVA de TF Buddy (arrondis ligne par ligne), pas un recalcul depuis le TTC.
$gros = ['id' => 6022, 'id_shop' => 3, 'invoice_number' => 'F-3-2026-0122', 'invoiced_date' => '2026-11-06', 'deferral_invoice' => 1, 'due_date' => '2026-11-20',
    'consignee_name' => 'Société Fictive', 'consignee_address_1' => 'rue Fictive 1', 'consignee_address_2' => '1000 Bruxelles', 'consignee_tax_number' => 'BE0000000196',
    'invoice_value' => 1288.0, 'total_gross' => 1288.0, 'total_net' => 1215.11, 'total_tax' => 72.89, 'vat_groups' => ['6.00' => ['net' => 1215.11, 'vat' => 72.89]],
    'grouped_products' => [['product_name' => 'Plateau', 'unit_gross_price' => 32.2, 'item_tax_perc' => 6, 'quantity' => 40, 'total_gross_value_after_discount' => 1288.0]]];
$G = facDocFacture($gros, $mag, 'fr'); $tG = $G ? $eur($texte($G['html'])) : '';
verifie('composé : HT 1 215,11 € et TVA 72,89 € de TF Buddy (le recalcul donnait 1 215,09 / 72,91)', $G !== null && str_contains($tG, '1 215,11 €') && str_contains($tG, '72,89 €')
    && !str_contains($tG, '1 215,09') && !str_contains($tG, '72,91'), $tG);
$sansV = $gros; unset($sansV['vat_groups']);
$G2 = facDocFacture($sansV, $mag, 'fr'); $tG2 = $G2 ? $eur($texte($G2['html'])) : '';
verifie('un seul taux sans vat_groups : total_net et total_tax', str_contains($tG2, '1 215,11 €') && str_contains($tG2, '72,89 €'), $tG2);
unset($sansV['total_net'], $sansV['total_tax']);
$G3 = facDocFacture($sansV, $mag, 'fr'); $tG3 = $G3 ? $eur($texte($G3['html'])) : '';
verifie('rien de TF Buddy : le recalcul depuis le TTC', str_contains($tG3, '1 215,09 €') && str_contains($tG3, '72,91 €'), $tG3);
$deuxT = facDocTvaTfb(['vat_groups' => ['21' => ['net' => 8.26, 'vat' => 1.74], '6.00' => ['net' => 9.43, 'vat' => 0.57]]], []);
verifie('deux taux : par taux, en ordre croissant', array_keys($deuxT) === [6, 21] && $deuxT['6'] === [9.43, 0.57] && $deuxT['21'] === [8.26, 1.74], json_encode($deuxT));
verifie('deux taux sans vat_groups : rien (le recalcul)', facDocTvaTfb(['total_net' => 17.69, 'total_tax' => 2.31], [['tva' => 6], ['tva' => 21]]) === null);
verifie('vat_groups illisible : rien', facDocTvaTfb(['vat_groups' => ['6.00' => ['net' => 'x']]], []) === null);

// Bloquant 4 : le récapitulatif sans colonnes vides, le bon total.
$R = facDocRecap([facFacture($caisse, [], '2026-12-03'), facFacture($gros, [], '2026-12-03')], $mag, '2026-11');
$tR = $eur($texte($R['html']));
verifie('récapitulatif : ni colonne HT ni TVA', !preg_match('/<th[^>]*>\s*(HT|TVA)\s*</u', $R['html']), $R['html']);
verifie('récapitulatif : pas de « — » ni de « 0,00 € » au total, le TTC des deux', !str_contains($tR, '0,00 €') && !str_contains($tR, '—') && str_contains($tR, '1 312,80 €'), $tR);

// Bloquant 5 : la note de crédit retire (facture − son total_gross, ou la somme de ses lignes), en négatif.
verifie('note : la somme de ses lignes (−87)', facAvoirCredite(['total_gross' => 147, 'products' => [['total_gross_value_after_discount' => -60], ['total_gross_value_after_discount' => -27]]], 234) === 87.0);
verifie('note sans lignes : facture − total_gross (234 − 147)', facAvoirCredite(['total_gross' => 147], 234) === 87.0);
verifie('note qui annule tout (total_gross 0) : 78', facAvoirCredite(['total_gross' => 0], 78) === 78.0);
verifie('note donnée en négatif : sa valeur', facAvoirCredite(['total_gross' => -6.8], 96) === 6.8);
$deuxNc = facFacture(['id' => 6023, 'invoice_value' => 234, 'invoice_value_after_corrections' => 120, 'corrections' => [
    ['id' => 7031, 'invoiced_date' => '2026-11-20', 'total_gross' => 120], ['id' => 7030, 'invoiced_date' => '2026-11-10', 'total_gross' => 147]]], [], '2026-12-03');
verifie('deux notes : chacune part du total laissé par la précédente (−87, −27)', $deuxNc['corrections'][0]['montant'] === -27.0 && $deuxNc['corrections'][1]['montant'] === -87.0, json_encode($deuxNc['corrections']));
$avoir = ['id' => 6024, 'id_shop' => 3, 'invoice_number' => 'F-3-2026-0124', 'invoiced_date' => '2026-11-03', 'deferral_invoice' => 1, 'due_date' => '2026-11-17',
    'consignee_name' => 'Société Fictive', 'consignee_address_1' => 'rue Fictive 1', 'consignee_address_2' => '1000 Bruxelles', 'consignee_tax_number' => 'BE0000000196',
    'invoice_value' => 234.0, 'total_gross' => 234.0,
    'corrections' => [['id' => 7032, 'correction_number' => 'NC-3-2026-0032', 'invoiced_date' => '2026-11-12', 'total_gross' => 147.0, 'products' => [
        ['product_name' => 'Buffet', 'unit_gross_price' => 29.0, 'item_tax_perc' => 6, 'quantity' => -3, 'total_gross_value_after_discount' => -87.0,
         'total_net_value_after_discount' => -82.08, 'total_tax_value_after_discount' => -4.92]]]],
    'after_corrections' => ['total_gross' => 147.0, 'grouped_products' => [
        ['product_name' => 'Plateau', 'unit_gross_price' => 29.4, 'item_tax_perc' => 6, 'quantity_original' => 5, 'quantity_after_corrections' => 5, 'total_gross_value_after_discount' => 147.0],
        ['product_name' => 'Buffet', 'unit_gross_price' => 29.0, 'item_tax_perc' => 6, 'quantity_original' => 3, 'quantity_after_corrections' => 0, 'total_gross_value_after_discount' => 0.0]]]];
$fa = facFacture($avoir, [], '2026-12-03');
verifie('détail : la note montre −87 (pas 147, le total d’après)', $fa['corrections'][0]['montant'] === -87.0, json_encode($fa['corrections']));
verifie('détail : le montant d’après les notes (after_corrections, 147), avant 234 (Confort 3)', $fa['montant'] === 147.0 && $fa['avant'] === 234.0, json_encode([$fa['montant'], $fa['avant']]));
$A = facDocAvoir($avoir, 7032, $mag, 'fr'); $tA = $A ? $eur($texte($A['html'])) : '';
verifie('note composée : 87,00 € à déduire, HT 82,08 €, TVA 4,92 € de TF Buddy', $A !== null && str_contains($tA, '87,00 €') && str_contains($tA, '82,08 €') && str_contains($tA, '4,92 €')
    && !str_contains($tA, '147,00'), $tA);

echo "Différent du panel et confort (audit fonctionnel du 04/12/2026, part 2)\n";
// Confort 2 : une facture différée entièrement créditée (0 €), échue : ni à payer ni en retard.
$zero = facFacture(['id' => 6040, 'invoice_number' => 'F40', 'invoiced_date' => '2026-11-14', 'due_date' => '2026-11-28', 'deferral_invoice' => 1, 'was_paid' => 0,
    'invoice_value' => 28.4, 'invoice_value_after_corrections' => 0], [], '2026-12-03');
verifie('créditée à 0 € : ni payée, ni à payer, ni en retard', $zero['credite'] && !$zero['payee'] && !$zero['retard'] && $zero['montant'] === 0.0, json_encode($zero));
$RZ = facResume([$zero, $f3]);
verifie('résumé : la créditée ne compte pas dans « à payer »', $RZ['n'] === 2 && $RZ['aPayer'] === 1 && $RZ['enRetard'] === 0 && $RZ['montantAPayer'] === 40.0, json_encode($RZ));
verifie('impayés d’un client : la créditée n’y est pas', facImpayesResume([$zero])['n'] === 0);
verifie('détail (/invoices/{id} avec ses notes) : after_corrections à 0 → créditée', facFacture(['id' => 6041, 'deferral_invoice' => 1, 'total_gross' => 50, 'due_date' => '2026-11-01',
    'after_corrections' => ['total_gross' => '0.00']], [], '2026-12-03')['credite']);
verifie('payée puis créditée : payée, pas « créditée »', !facFacture(['id' => 6042, 'was_paid' => 1, 'invoice_value' => 9, 'invoice_value_after_corrections' => 0])['credite']);
$GLOBALS['rep']['GET /shops/3/clients/806/unpaid-invoices'] = [200, ['data' => [['id' => 6040, 'id_shop' => 3, 'deferral_invoice' => 1, 'was_paid' => 0, 'invoice_value' => 28.4,
    'invoice_value_after_corrections' => 0, 'due_date' => '2026-11-28'], ['id' => 6043, 'id_shop' => 3, 'deferral_invoice' => 1, 'was_paid' => 0, 'invoice_value' => 12, 'due_date' => '2026-11-28']]]];
[$FI] = facImpayees(3, 806);
verifie('impayés lus : la créditée écartée, l’autre gardée', array_column($FI, 'id') === [6043], json_encode(array_column($FI, 'id')));
unset($GLOBALS['rep']['GET /shops/3/clients/806/unpaid-invoices']);

// « Différent » 1 : les notes de crédit, absentes de la liste, se lisent par facture (celles que leurs notes ont réduites).
$GLOBALS['rep']['GET /shops/3/invoices?date=2026-11'] = [200, ['data' => [
    ['id' => 6050, 'id_shop' => 3, 'invoice_number' => 'F50', 'consignee_name' => 'A', 'invoiced_date' => '2026-11-10', 'invoice_value' => 96, 'invoice_value_after_corrections' => 89.2, 'was_paid' => 1, 'is_b2b_client' => 1],
    ['id' => 6051, 'id_shop' => 3, 'invoice_number' => 'F51', 'consignee_name' => 'B', 'invoiced_date' => '2026-11-11', 'invoice_value' => 20, 'invoice_value_after_corrections' => 20, 'was_paid' => 1],
    ['id' => 6052, 'id_shop' => 3, 'invoice_number' => 'F52', 'consignee_name' => 'C', 'invoiced_date' => '2026-11-12', 'invoice_value' => 30, 'invoice_value_after_corrections' => 0, 'was_paid' => 0, 'deferral_invoice' => 1]]]];
$GLOBALS['rep']['GET /invoices/6050?with_corrections=1'] = [200, ['data' => ['invoice' => ['id' => 6050, 'id_shop' => 3], 'after_corrections' => ['total_gross' => 89.2],
    'corrections' => [['id' => 7050, 'id_shop' => 3, 'correction_number' => 'NC-50', 'invoiced_date' => '2026-11-20', 'total_gross' => 89.2, 'peppol_status' => 'DELIVERED', 'was_sent_peppol' => 1,
        'products' => [['total_gross_value_after_discount' => -6.8]]]]]]];
$GLOBALS['lus'] = [];
$_GET = ['shop' => '3', 'periode' => '2026-11']; http_response_code(200);
$em = facRoute('GET', '/dashboard/factures/emises');
$parId = array_column($em['factures'] ?? [], null, 'id');
verifie('Émises : la note de 6050 lue par sa facture, montant −6,80, Peppol', ($parId[6050]['corrections'][0]['numero'] ?? '') === 'NC-50' && $parId[6050]['corrections'][0]['montant'] === -6.8
    && $parId[6050]['corrections'][0]['peppol'] === 'envoyee', json_encode($parId[6050] ?? $em));
verifie('Émises : 6051 (non réduite) sans note, 6052 illisible comptée', ($parId[6051]['corrections'] ?? null) === [] && ($em['notesNonLues'] ?? null) === 1, json_encode([$em['notesNonLues'] ?? null]));
verifie('Émises : 6052 créditée (0 €), ni à payer ni en retard', $parId[6052]['credite'] && !$parId[6052]['retard'] && $em['resume']['aPayer'] === 0, json_encode($em['resume']));
verifie('Émises (D6) : toutes les factures pour Documents ; le résumé des entreprises seules ; les particuliers comptés à part',
    count($em['factures']) === 3 && $em['resume']['n'] === 3 && ($em['resumeEntreprises']['n'] ?? null) === 1 && $em['resumeEntreprises']['total'] === 89.2
    && ($em['particuliers'] ?? null) === ['n' => 2, 'total' => 20.0, 'aPayer' => 0], json_encode([$em['resumeEntreprises'] ?? null, $em['particuliers'] ?? null]));
$GLOBALS['rep']['GET /invoices/6050?with_corrections=1'] = [200, ['data' => ['invoice' => ['id' => 6050, 'id_shop' => 3], 'corrections' => [['id' => 7051, 'id_shop' => 4, 'correction_number' => 'NC-X']]]]];
$em = facRoute('GET', '/dashboard/factures/emises');
verifie('Émises : une note d’un autre magasin écartée', (array_column($em['factures'], null, 'id')[6050]['corrections'] ?? null) === []);
unset($GLOBALS['rep']['GET /shops/3/invoices?date=2026-11'], $GLOBALS['rep']['GET /invoices/6050?with_corrections=1']);

// Confort 3 : l'éditeur de note lit la facture avec ses notes ; son montant est celui d'après elles.
$GLOBALS['rep']['GET /invoices/6060?with_corrections=1'] = [200, ['data' => ['invoice' => ['id' => 6060, 'id_shop' => 3, 'invoice_number' => 'F60', 'total_gross' => 96, 'deferral_invoice' => 1],
    'after_corrections' => ['total_gross' => 89.2], 'corrections' => [['id' => 7060, 'total_gross' => 89.2]]]]];
$GLOBALS['rep']['GET /invoices/6060?target=credit_note'] = [200, ['data' => ['invoice' => ['id' => 6060], 'lines' => [['group_key' => 'g', 'product_name' => 'Club', 'unit_gross_price' => 6.2, 'quantity' => 10, 'gross' => 62]]]]];
$_GET = ['shop' => '3', 'id' => '6060']; http_response_code(200);
$av = facRoute('GET', '/dashboard/factures/avoir');
verifie('éditeur de note : 89,20 € (après la note précédente), pas 96', ($av['facture']['montant'] ?? null) === 89.2, json_encode($av['facture'] ?? $av));
unset($GLOBALS['rep']['GET /invoices/6060?with_corrections=1'], $GLOBALS['rep']['GET /invoices/6060?target=credit_note']);

// « Différent » 2 et 3 : la pièce composée — l'émetteur figé, la base par taux, le bon de commande, les tickets, le paiement.
$emis = $caisse + ['consignor_name' => 'Atelier by Exemple - Gosselies', 'consignor_address_1' => 'rue de l’Exemple 12', 'consignor_address_2' => '6041 Gosselies',
    'consignor_tax_number' => 'BE 0000 000 097', 'consignor_phone' => '+32 71 00 00 00', 'consignor_bank' => 'BE11000000000000', 'po_hash' => 'BC-2026-118',
    'products' => [['id_transaction' => 930021, 'sell_date' => '2026-11-05 12:31:00', 'ticket_key' => null], ['id_transaction' => 930021, 'sell_date' => '2026-11-05 12:31:00'],
        ['id_transaction' => 930020, 'sell_date' => '2026-11-04 08:12:00']]];
$fiche = dmMagasinDe(['representative_name' => 'Atelier by Exemple - Gosselies', 'name' => 'Prénom Exemple et Prénom Fictif', 'billing_name' => 'SRL Boulangerie Exemple',
    'billing_address' => 'rue de l’Exemple 12, 6041 Charleroi', 'street' => 'rue de l’Exemple', 'street_num' => '12', 'zip' => '6041', 'city' => 'Gosselies',
    'full_tax_number' => 'BE0000000097', 'bank_iban' => 'BE00000000000000', 'bank_swift' => 'GEBABEBB', 'email_password' => 'LEURRE-NE-DOIT-PAS-SORTIR', 'bank_account_number' => 'LEURRE-BANQUE']);
$PE = facDocFacture($emis, $fiche, 'fr', [['id' => 930020, 'ticket_key' => '3202611040930020', 'insert_timestamp' => '2026-11-04 08:12:00', 'id_payment_type' => 2],
    ['id' => 930021, 'ticket_key' => '3202611050930021', 'insert_timestamp' => '2026-11-05 12:31:00', 'id_payment_type' => 2]]);
$tE = $PE ? $eur($texte($PE['html'])) : '';
verifie('émetteur : le libellé figé, sa rue, « 6041 Gosselies », sa TVA', $PE !== null && str_contains($tE, 'Atelier by Exemple - Gosselies') && str_contains($tE, 'rue de l’Exemple 12')
    && str_contains($tE, '6041 Gosselies') && str_contains($tE, 'TVA BE0000000097'), $tE);
verifie('émetteur : ni le titulaire (`name`), ni une seconde commune, ni la raison de la fiche', !str_contains($tE, 'Prénom Exemple') && !str_contains($tE, 'Charleroi')
    && !str_contains($tE, 'LEURRE') && !str_contains($PE['html'] ?? '', 'LEURRE'), $tE);
verifie('bon de commande (po_hash)', preg_match('/Bon de commande\s*BC-2026-118/u', $tE) === 1, $tE);
verifie('tickets : numéro, date et heure, dans l’ordre des ventes', str_contains($tE, 'Tickets : 3202611040930020 (04/11/2026 08:12), 3202611050930021 (05/11/2026 12:31).'), $tE);
verifie('payée à la caisse : le type de paiement des tickets (carte)', preg_match('/Type de paiement\s*carte/u', $tE) === 1, $tE);
verifie('TVA par taux avec sa base HT', preg_match('/TVA 6\s%\ssur\s/u', $tE) === 1, $tE);
$PE2 = facDocFacture($emis, $fiche, 'fr');
verifie('tickets illisibles : ceux des lignes (id_transaction, sell_date), sans type de paiement', $PE2 !== null && str_contains($eur($texte($PE2['html'])), 'Tickets : 930020 (04/11/2026 08:12), 930021 (05/11/2026 12:31).')
    && !str_contains($texte($PE2['html']), 'Type de paiement'), $texte($PE2['html'] ?? ''));
$PD = facDocFacture(['deferral_invoice' => 1, 'due_date' => '2026-11-19'] + $emis, $fiche, 'fr');
$tD = $PD ? $eur($texte($PD['html'])) : '';
verifie('à payer : l’IBAN figé (consignor_bank), pas de « Communication » inventée', $PD !== null && str_contains($tD, 'BE11 0000 0000 0000') && !str_contains($tD, 'Communication'), $tD);
verifie('pièce sans émetteur figé : la fiche (libellé, raison, une commune)', ($PF = facDocFacture($caisse, $fiche, 'fr')) !== null
    && str_contains($texte($PF['html']), 'Atelier by Exemple - Gosselies') && str_contains($texte($PF['html']), 'SRL Boulangerie Exemple') && !str_contains($texte($PF['html']), '6041 Gosselies'));
verifie('facDocPaiement : codes inconnus ou « non payé » : rien', facDocPaiement([['id_payment_type' => 0], ['id_payment_type' => 99], []], 'fr') === ''
    && facDocPaiement([['id_payment_type' => 1], ['id_payment_type' => 2]], 'en') === 'cash, card');
verifie('facDocPaiement : Payonic (n° 7, décision 20) par son nom', facDocPaiement([['id_payment_type' => 7], ['id_payment_type' => 1]], 'nl') === 'Payonic, contant');

// « Différent » 9 : l'en-tête du récapitulatif, le libellé du magasin.
$RC = facDocRecap([facFacture($caisse, [], '2026-12-03'), $zero], $fiche, '2026-11');
$tRC = $texte($RC['html']);
verifie('récapitulatif : le libellé en tête, pas le titulaire', str_contains($RC['html'], 'Novembre 2026 · Atelier by Exemple - Gosselies') && !str_contains($tRC, 'Prénom Exemple'), $tRC);
verifie('récapitulatif : la créditée dite « créditée », pas « en retard »', str_contains($tRC, 'créditée') && !str_contains($tRC, 'en retard'), $tRC);

echo "Audit complet du 05/12/2026, part 4\n";
// B4 : le PU hors TVA et la remise de chaque ligne ; la ligne retombe à l'œil (16 × 2,20 € − 5,28 € = 29,92 €).
$tb = facDocTable([['nom' => 'Pistolet', 'q' => 16.0, 'pu' => 2.2, 'tva' => 6.0, 'total' => 29.92], ['nom' => 'Club', 'q' => 2.0, 'pu' => 6.2, 'tva' => 6.0, 'total' => 12.4]], 'fr');
$entetes = preg_match_all('#<th[^>]*>(.*?)</th>#u', $tb, $x) ? array_map(static fn ($v) => trim(html_entity_decode(strip_tags($v), ENT_QUOTES, 'UTF-8')), $x[1]) : [];
verifie('B4 : les colonnes Désignation, Qté, PU HT, PU TTC, Remise, TVA, Total', $entetes === ['Désignation', 'Qté', 'PU HT', 'PU TTC', 'Remise', 'TVA', 'Total'], json_encode($entetes, JSON_UNESCAPED_UNICODE));
$lignesTb = preg_match_all('#<tr[^>]*>(.*?)</tr>#su', $tb, $x) ? array_values(array_filter(array_map(static fn ($tr) => preg_match_all('#<td[^>]*>(.*?)</td>#su', $tr, $y)
    ? implode(' | ', array_map(static fn ($c) => trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace('<span', ' <span', $c)), ENT_QUOTES, 'UTF-8'))), $y[1])) : '', $x[1]))) : [];
verifie('B4 : 16 × 2,20 € : PU HT 2,08 €, remise 5,28 € (15 %), total 29,92 €', ($lignesTb[0] ?? '') === 'Pistolet | 16 | 2,08 € | 2,20 € | 5,28 € 15 % | 6 % | 29,92 €', json_encode($lignesTb, JSON_UNESCAPED_UNICODE));
verifie('B4 : une ligne sans remise : « — »', ($lignesTb[1] ?? '') === 'Club | 2 | 5,85 € | 6,20 € | — | 6 % | 12,40 €', json_encode($lignesTb, JSON_UNESCAPED_UNICODE));
verifie('B4 : en anglais, « Unit excl. » et « Discount »', str_contains(facDocTable([['nom' => 'x', 'q' => 1.0, 'pu' => 1.0, 'tva' => 6.0, 'total' => 1.0]], 'en'), 'Unit excl.')
    && str_contains(facDocTable([['nom' => 'x', 'q' => 1.0, 'pu' => 1.0, 'tva' => 6.0, 'total' => 1.0]], 'en'), 'Discount'));
// B9 : le motif d'une note de crédit sous « Motif » (« Référence » est le champ de l'acheteur).
$avoirM = $avoir; $avoirM['corrections'][0]['reason'] = 'Plateaux abîmés';
$AM = facDocAvoir($avoirM, 7032, $mag, 'fr'); $tAM = $AM ? $eur($texte($AM['html'])) : '';
verifie('B9 : le motif sous « Motif », pas sous « Référence »', $AM !== null && preg_match('/Motif\s*Plateaux abîmés/u', $tAM) === 1 && preg_match('/Référence\s*Plateaux/u', $tAM) === 0, $tAM);
$AMn = facDocAvoir($avoirM, 7032, $mag, 'nl');
verifie('B9 : en néerlandais, « Reden »', $AMn !== null && preg_match('/Reden\s*Plateaux abîmés/u', $eur($texte($AMn['html']))) === 1);
// D3 : la ponctuation de la langue et « Invoice date ».
$PEn = facDocFacture($emis, $fiche, 'en', [['id' => 930020, 'ticket_key' => '3202611040930020', 'insert_timestamp' => '2026-11-04 08:12:00', 'id_payment_type' => 2]]);
$tEn = $PEn ? $texte($PEn['html']) : '';
verifie('D3 : « Receipts: » en anglais, sans espace avant le deux-points', str_contains($tEn, 'Receipts: 3202611040930020') && !preg_match('/Receipts\s:/u', $tEn), $tEn);
$PFr = facDocFacture($emis, $fiche, 'fr', [['id' => 930020, 'ticket_key' => '3202611040930020', 'insert_timestamp' => '2026-11-04 08:12:00', 'id_payment_type' => 2]]);
verifie('D3 : « Tickets : » en français, l’espace insécable avant le deux-points', $PFr !== null && str_contains($texte($PFr['html']), "Tickets\u{00A0}: 3202611040930020"));
$AEn = facDocAvoir($avoir, 7032, $mag, 'en'); $tAEn = $AEn ? $eur($texte($AEn['html'])) : '';
verifie('D3 : la note en anglais : « Invoice date », « on invoice F-…: to deduct »', $AEn !== null && str_contains($tAEn, 'Invoice date') && !str_contains($tAEn, 'Date invoice')
    && str_contains($tAEn, 'on invoice F-3-2026-0124: to deduct'), $tAEn);
$AFr = facDocAvoir($avoir, 7032, $mag, 'fr');
verifie('D3 : la note en français : « Date facture », « sur la facture F-… : à déduire »', $AFr !== null && str_contains($texte($AFr['html']), 'Date facture')
    && str_contains($texte($AFr['html']), "sur la facture F-3-2026-0124\u{00A0}: à déduire"));
// A4 : plus de 60 clients à facturer : les 60 premiers, et `tronque`.
$cl = []; for ($i = 1; $i <= 62; $i++) { $cl[] = ['id' => 900 + $i, 'company_name' => sprintf('Client %02d', $i)]; }
$GLOBALS['rep']['GET /shops/3/clients/invoice-pending'] = [200, ['data' => $cl]];
$_GET = ['shop' => '3', 'type' => 'facture']; http_response_code(200);
$af = facRoute('GET', '/dashboard/factures/a-facturer');
verifie('A4 : 62 clients : les 60 premiers par nom, `tronque`', ($af['tronque'] ?? null) === true && count($af['clients'] ?? []) === 60 && $af['clients'][59]['nom'] === 'Client 60', json_encode([$af['tronque'] ?? null, count($af['clients'] ?? [])]));
$GLOBALS['rep']['GET /shops/3/clients/invoice-pending'] = [200, ['data' => array_slice($cl, 0, 3)]];
$af = facRoute('GET', '/dashboard/factures/a-facturer');
verifie('A4 : 3 clients : pas `tronque`', ($af['tronque'] ?? null) === false && count($af['clients']) === 3);
unset($GLOBALS['rep']['GET /shops/3/clients/invoice-pending']);
echo "La page « Détail des tickets » (09/12/2026)\n";
// Deux tickets : 04/11 08:12 (Club 2 × 6,20 ; Pistolet 10 × 1,00 − 0,50) = 21,90 € ; 05/11 12:31 (Club 2 × 6,20 ; Pistolet 7 × 1,00) = 19,40 €.
$ligneDt = static fn (int $t, string $le, int $idp, string $nom, float $q, float $pu, float $rem) => ['id_transaction' => $t, 'sell_date' => $le, 'id_product' => $idp,
    'product_name' => $nom, 'quantity' => $q, 'unit_gross_price' => $pu, 'item_tax_perc' => 6, 'item_discount_value' => $rem, 'total_gross_value_after_discount' => round($q * $pu - $rem, 2)];
$dt = ['invoice_value' => 41.3, 'total_gross' => 41.3,
    'grouped_products' => [['id_product' => 1, 'product_name' => 'Club', 'unit_gross_price' => 6.2, 'item_tax_perc' => 6, 'quantity' => 4, 'total_gross_value_after_discount' => 24.8],
        ['id_product' => 2, 'product_name' => 'Pistolet', 'unit_gross_price' => 1.0, 'item_tax_perc' => 6, 'quantity' => 17, 'total_gross_value_after_discount' => 16.5]],
    'products' => [$ligneDt(930021, '2026-11-05 12:31:00', 1, 'Club', 2, 6.2, 0), $ligneDt(930021, '2026-11-05 12:31:00', 2, 'Pistolet', 7, 1.0, 0),
        $ligneDt(930020, '2026-11-04 08:12:00', 1, 'Club', 2, 6.2, 0), $ligneDt(930020, '2026-11-04 08:12:00', 2, 'Pistolet', 10, 1.0, 0.5)]] + $caisse;
$tkDt = [['id' => 930020, 'ticket_key' => '3202611040930020', 'insert_timestamp' => '2026-11-04 08:12:00', 'id_payment_type' => 2],
    ['id' => 930021, 'ticket_key' => '3202611050930021', 'insert_timestamp' => '2026-11-05 12:31:00', 'id_payment_type' => 2]];
/** Les lignes de la page du détail (après le saut de page) : « cellule | cellule | … », la ligne de groupe comprise. */
$detailDe = static function (?array $P): array {
    $h = $P === null ? '' : (string) strstr($P['html'], '<div class="saut"></div>');
    if ($h === '' || !preg_match_all('#<tr[^>]*>(.*?)</tr>#su', $h, $x)) { return []; }
    return array_values(array_filter(array_map(static fn ($tr) => preg_match_all('#<td[^>]*>(.*?)</td>#su', $tr, $y)
        ? implode(' | ', array_map(static fn ($c) => trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace('<span', ' <span', $c)), ENT_QUOTES, 'UTF-8'))), $y[1])) : '', $x[1])));
};
$PDt = facDocFacture($dt, $mag, 'fr', $tkDt); $LDt = $detailDe($PDt);
verifie('détail : une page de plus (saut), « Détail des tickets »', $PDt !== null && str_contains($PDt['html'], '<div class="saut"></div><h2>Détail des tickets</h2>'), $PDt['html'] ?? '');
verifie('détail : la page 1 ne change pas (même début que sans le détail)', $PDt !== null
    && strstr($PDt['html'], '<div class="saut">', true) === str_replace('</body></html>', '', (string) facDocFacture(['products' => []] + $dt, $mag, 'fr', $tkDt)['html']));
verifie('détail : un groupe par ticket, dans l’ordre des ventes, n° et heure de /transactions, son total', $LDt === [
    'Ticket 3202611040930020 · 04/11/2026 08:12 | 21,90 €', 'Club | 2 | 6,20 € | — | 12,40 €', 'Pistolet | 10 | 1,00 € | 0,50 € | 9,50 €',
    'Ticket 3202611050930021 · 05/11/2026 12:31 | 19,40 €', 'Club | 2 | 6,20 € | — | 12,40 €', 'Pistolet | 7 | 1,00 € | — | 7,00 €',
    '2 tickets |  |  |  | 41,30 €'], json_encode($LDt, JSON_UNESCAPED_UNICODE));
$LDt2 = $detailDe(facDocFacture($dt, $mag, 'fr'));
verifie('détail : tickets illisibles, le n° et l’heure des lignes', ($LDt2[0] ?? '') === 'Ticket 930020 · 04/11/2026 08:12 | 21,90 €' && ($LDt2[3] ?? '') === 'Ticket 930021 · 05/11/2026 12:31 | 19,40 €', json_encode($LDt2, JSON_UNESCAPED_UNICODE));
$LDtN = $detailDe($PN2 = facDocFacture($dt, $mag, 'nl', $tkDt));
verifie('détail : en néerlandais, « Detail van de kassatickets », « Kassaticket », « 2 kassatickets »', $PN2 !== null && str_contains($PN2['html'], 'Detail van de kassatickets')
    && str_starts_with($LDtN[0] ?? '', 'Kassaticket 3202611040930020') && str_starts_with(end($LDtN) ?: '', '2 kassatickets'), json_encode($LDtN, JSON_UNESCAPED_UNICODE));
$dt1 = $dt; unset($dt1['products'][1]['id_transaction']);
$P1 = facDocFacture($dt1, $mag, 'fr', $tkDt);
verifie('détail : une ligne sans son ticket : pas de page, la facture reste composée', $P1 !== null && !str_contains($P1['html'], 'class="saut"') && !str_contains($P1['html'], 'Détail des tickets'));
$dt2 = $dt; $dt2['products'][0]['total_gross_value_after_discount'] = 10.0;
$P2 = facDocFacture($dt2, $mag, 'fr', $tkDt);
verifie('détail : des lignes qui ne retombent pas sur la facture : pas de page', $P2 !== null && !str_contains($P2['html'], 'Détail des tickets'));
$dt3 = $dt; $dt3['products'] = [$ligneDt(930020, '2026-11-04 08:12:00', 1, 'Club', 4, 6.2, 0), $ligneDt(930020, '2026-11-04 08:12:00', 2, 'Pistolet', 17, 1.0, 0.5)];
$l3 = $detailDe(facDocFacture($dt3, $mag, 'fr', $tkDt));
verifie('détail : un seul ticket, « 1 ticket »', count($l3) === 4 && $l3[3] === '1 ticket |  |  |  | 41,30 €', json_encode($l3, JSON_UNESCAPED_UNICODE));
verifie('détail : des lignes sans quantité (la forme des tests d’avant) : pas de page', $PE !== null && !str_contains($PE['html'], 'Détail des tickets'));

echo "Décision 11 de l'audit complet (05/12/2026, variante A) : la note de crédit d'un prix ou d'une remise\n";
// La lecture supposée (le banc ; la forme réelle n'a pas été vue) : la facture émise (`grouped_products`) à côté de ses
// lignes d'après corrections. Club : le prix baisse (6,20 → 5,70 €, clé refaite par le panel) ; Pistolet : la quantité
// (12 → 10) ; Quiche : une remise de 4,08 €. 6,00 + 6,20 + 4,08 = 16,28 €.
$ligO = static fn (int $idp, string $nom, float $pu, float $q, float $t, ?string $cle = null): array => ['group_key' => $cle ?? $idp . '|' . number_format($pu, 2, '.', '') . '|6', 'id_product' => $idp,
    'product_name' => $nom, 'unit_gross_price' => $pu, 'item_tax_perc' => 6, 'quantity' => $q, 'total_gross_value_after_discount' => $t];
$ligA = static fn (int $idp, string $nom, float $pu, float $q, float $t, ?string $cle = null): array => ['group_key' => $cle ?? $idp . '|' . number_format($pu, 2, '.', '') . '|6', 'id_product' => $idp,
    'product_name' => $nom, 'unit_gross_price' => $pu, 'item_tax_perc' => 6, 'quantity' => $q, 'quantity_after_corrections' => $q, 'total_gross_value_after_discount' => $t];
$nc11 = static function (array $O, array $A, float $credit, array $plus = []) use ($avoir): array {
    $f = $avoir; $f['invoice_value'] = $f['total_gross'] = round(array_sum(array_column($O, 'total_gross_value_after_discount')), 2);
    $f['grouped_products'] = $O;
    $f['after_corrections'] = ['total_gross' => round($f['invoice_value'] - $credit, 2), 'grouped_products' => $A];
    $f['corrections'] = [['id' => 7032, 'correction_number' => 'NC-3-2026-0032', 'invoiced_date' => '2026-11-12', 'total_gross' => round($f['invoice_value'] - $credit, 2),
        'products' => [['product_name' => 'Ligne', 'unit_gross_price' => -$credit, 'item_tax_perc' => 6, 'quantity' => 1, 'total_gross_value_after_discount' => -$credit]]]];
    return array_replace_recursive($f, $plus);
};
$rangs = static fn (?array $D): array => $D === null ? [] : (preg_match_all('#<tbody>(.*?)</tbody>#su', $D['html'], $tb) && preg_match_all('#<tr[^>]*>(.*?)</tr>#su', $tb[1][0], $x)
    ? array_values(array_filter(array_map(static fn ($tr) => preg_match_all('#<td[^>]*>(.*?)</td>#su', $tr, $y)
        ? implode(' | ', array_map(static fn ($c) => trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace('<span', ' <span', $c)), ENT_QUOTES, 'UTF-8'))), $y[1])) : '', $x[1]))) : []);
$O3 = [$ligO(11, 'Club', 6.2, 12, 74.4), $ligO(12, 'Pistolet', 3.1, 12, 37.2), $ligO(13, 'Quiche', 20.4, 1, 20.4)];
$A3 = [$ligA(11, 'Club', 5.7, 12, 68.4), $ligA(12, 'Pistolet', 3.1, 10, 31.0), $ligA(13, 'Quiche', 20.4, 1, 16.32)];
$N3 = facDocAvoir($nc11($O3, $A3, 16.28), 7032, $mag, 'fr'); $r3 = $rangs($N3);
verifie('11 : prix, quantité, remise : une ligne par écart, 16,28 € à déduire', $N3 !== null && count($r3) === 3 && str_contains($eur($texte($N3['html'])), '16,28 €'), json_encode($r3, JSON_UNESCAPED_UNICODE));
verifie('11 : le prix seul : la quantité × la baisse (12 × 0,50 €), « Prix TTC : de 6,20 € à 5,70 € » (la clé refaite par le panel)',
    ($r3[0] ?? '') === "Club Prix TTC : de 6,20 € à 5,70 € | 12 | 0,47 € | 0,50 € | — | 6 % | 6,00 €", $r3[0] ?? '');
verifie('11 : la quantité seule : les colonnes d’aujourd’hui (2 × 3,10 €), la ligne grise en plus', ($r3[1] ?? '') === "Pistolet Qté : de 12 à 10 | 2 | 2,92 € | 3,10 € | — | 6 % | 6,20 €", $r3[1] ?? '');
verifie('11 : la remise seule : « — » et l’écart, « Remise : de 0,00 € à 4,08 € »', ($r3[2] ?? '') === "Quiche Remise : de 0,00 € à 4,08 € | — | — | — | — | 6 % | 4,08 €", $r3[2] ?? '');
$N2 = facDocAvoir($nc11([$ligO(11, 'Club', 6.2, 12, 74.4)], [$ligA(11, 'Club', 5.7, 10, 57.0)], 17.4), 7032, $mag, 'fr'); $r2 = $rangs($N2);
verifie('11 : prix et quantité ensemble : « — », les deux changements séparés par « · »', ($r2[0] ?? '') === "Club Qté : de 12 à 10 · Prix TTC : de 6,20 € à 5,70 € | — | — | — | — | 6 % | 17,40 €", json_encode($r2, JSON_UNESCAPED_UNICODE));
$N10 = facDocAvoir($nc11([$ligO(14, 'Plateau', 10.0, 2, 18.0)], [$ligA(14, 'Plateau', 8.0, 2, 14.4)], 3.6), 7032, $mag, 'fr'); $r10 = $rangs($N10);
verifie('11 : une remise de 10 % qui suit le prix : pas de mention, la remise recomptée (0,40 €, 10 %)', ($r10[0] ?? '') === "Plateau Prix TTC : de 10,00 € à 8,00 € | 2 | 1,89 € | 2,00 € | 0,40 € 10 % | 6 % | 3,60 €", json_encode($r10, JSON_UNESCAPED_UNICODE));
// `products` par ticket (pas de `grouped_products`) : regroupées par leur clé.
$parTicket = $nc11($O3, $A3, 16.28); unset($parTicket['grouped_products']);
$parTicket['products'] = [$ligO(11, 'Club', 6.2, 7, 43.4), $ligO(11, 'Club', 6.2, 5, 31.0), $ligO(12, 'Pistolet', 3.1, 12, 37.2), $ligO(13, 'Quiche', 20.4, 1, 20.4)];
verifie('11 : `products` par ticket, regroupés par clé : la même note', $rangs(facDocAvoir($parTicket, 7032, $mag, 'fr')) === $r3);
verifie('11 : une ligne ajoutée par la note : l’original (null)', facDocAvoir($nc11($O3, array_merge($A3, [$ligA(15, 'Ajout', 2.0, 1, 2.0)]), 14.28), 7032, $mag, 'fr') === null);
verifie('11 : des écarts qui ne retombent pas sur la note (16,28 ≠ 15,00) : l’original (null)', facDocAvoir($nc11($O3, $A3, 15.0), 7032, $mag, 'fr') === null);
$sans = $nc11($O3, $A3, 16.28); unset($sans['grouped_products']);
verifie('11 : sans les lignes émises : la note d’un prix reste en original (null), comme avant', facDocAvoir($sans, 7032, $mag, 'fr') === null);
$trou = $nc11($O3, $A3, 16.28); unset($trou['grouped_products'][0]['unit_gross_price']);
verifie('11 : une ligne émise sans son prix : comme sans lignes émises (null), jamais une note fausse', facDocOrigine($trou) === [] && facDocAvoir($trou, 7032, $mag, 'fr') === null);
$rNl = $rangs(facDocAvoir($nc11($O3, $A3, 16.28), 7032, $mag, 'nl')); $rEn = $rangs(facDocAvoir($nc11($O3, $A3, 16.28), 7032, $mag, 'en'));
verifie('11 : en néerlandais « Prijs incl.: van … naar … », « Aantal: van 12 naar 10 », « Korting: van … naar … »', str_starts_with($rNl[0] ?? '', 'Club Prijs incl.: van 6,20 € naar 5,70 €')
    && str_starts_with($rNl[1] ?? '', 'Pistolet Aantal: van 12 naar 10') && str_starts_with($rNl[2] ?? '', 'Quiche Korting: van 0,00 € naar 4,08 €'), json_encode($rNl, JSON_UNESCAPED_UNICODE));
verifie('11 : en anglais « Price incl.: from … to … », « Qty: from 12 to 10 », « Discount: from … to … »', str_starts_with($rEn[0] ?? '', 'Club Price incl.: from 6,20 € to 5,70 €')
    && str_starts_with($rEn[1] ?? '', 'Pistolet Qty: from 12 to 10') && str_starts_with($rEn[2] ?? '', 'Quiche Discount: from 0,00 € to 4,08 €'), json_encode($rEn, JSON_UNESCAPED_UNICODE));
$F11 = facDocFacture($nc11($O3, $A3, 16.28), $mag, 'fr'); $rF = $rangs($F11);
verifie('11 : la facture qui porte la note : composée, ses lignes émises (12 × 6,20 €, 12 × 3,10 €, 20,40 €)', $F11 !== null && count($rF) === 3
    && str_starts_with($rF[0] ?? '', 'Club | 12 | 5,85 € | 6,20 €') && str_ends_with($rF[1] ?? '', '37,20 €') && str_ends_with($rF[2] ?? '', '20,40 €'), json_encode($rF, JSON_UNESCAPED_UNICODE));
verifie('11 : une ligne ajoutée par une note n’est pas de la facture émise', count($rangs(facDocFacture($nc11($O3, array_merge($A3, [$ligA(15, 'Ajout', 2.0, 1, 2.0)]), 14.28), $mag, 'fr'))) === 3);
// A2, décision 12 (05/12/2026, Sam : « retire TF Buddy des noms de fichier ») : l'original porte le nom du composé, sans
// suffixe (ep_factures_document sort par exit : lu dans le source).
$srcF = (string) file_get_contents(__DIR__ . '/../src/factures.php');
verifie('12 : facture, note et repli sous le nom du composé ; le récapitulatif : Factures_<magasin>_<mois>, comme le composé', substr_count($srcF, "dmOriginal(\$chemin, \$nom)") === 2
    && str_contains($srcF, "dmFichier('Factures', dmCourt(dmMagasin(\$shop)), \$mois)); }") && str_contains($srcF, "dmFichier('Factures', dmCourt(\$m), \$mois)") && !str_contains($srcF, 'TF-Buddy'));

// L'écran (factures.js).
$jsF = (string) file_get_contents(__DIR__ . '/../public/dashboard/factures.js');
verifie('B1 : un client déjà ouvert : ses tickets se recochent (apresLecture sur sa lecture gardée)', preg_match("/case 'client': if \(String\(at\.client\) !== String\(id\)\) \{[^\n]*const k = 'tk\|' \+ type \+ '\|' \+ id; if \(st\.D\[k\]\) \{ apresLecture\(k, st\.D\[k\]\); \} rendre\(\); R\.tickets\(type, id\);/", $jsF) === 1);
verifie('B3 : les nombres de la note et le délai attendent la fin du geste (rendreApres)', preg_match("/case 'aq': case 'apu': case 'arem':[\s\S]{0,700}?rendreApres\(\);/", $jsF) === 1
    && preg_match("/case 'xpu': case 'xq':[^\n]*rendreApres\(\); \} break;/", $jsF) === 1 && preg_match("/case 'delai':[^\n]*rendreApres\(\); \} break;/", $jsF) === 1
    && str_contains($jsF, "st.el.addEventListener('pointerdown', () => { appui = true; }, true);"));
verifie('B11 : Peppol : le montant de la facture qui part (f.avant), pas celui d’après ses notes', preg_match('/function docsPeppol\(D\) \{[\s\S]{0,400}?t: \'facture\'[^\n]*montant: f\.avant,/', $jsF) === 1);
verifie('B4 : le détail d’une facture a sa colonne Remise', str_contains($jsF, '<th class="num">Remise</th>') && str_contains($jsF, 'const remise = l => Math.round((l.pu * l.q - l.total) * 100) / 100;'));
verifie('A1 : Échap ferme la fenêtre ouverte', str_contains($jsF, "document.addEventListener('keydown', clavier)") && preg_match("/function clavier\(ev\) \{\s*if \(ev\.key !== 'Escape'[^\n]*st\.mo\.busy/", $jsF) === 1);
verifie('A3 : sans le compte du magasin, le bouton de la fenêtre est désactivé', preg_match('/const pied = [^\n]*ok && magasinConnecte\(\)/', $jsF) === 1);
verifie('A4 : l’écran dit les 60 premiers clients', str_contains($jsF, 'D.tronque ?') && str_contains($jsF, 'Les 60 premiers clients'));
verifie('A5 : le magasin pas inscrit : « Inscrire le magasin » au lieu d’envoyer ; son inscription lue avec le détail', str_contains($jsF, "pasInscrit ? btn('pinscrire', 'Inscrire le magasin', 'btn--ghost')")
    && preg_match("/case 'fdet':[^\n]*R\.facture\(id\); R\.peppol\(''\);/", $jsF) === 1 && str_contains($jsF, 'Peppol : le magasin n’est pas inscrit'));
verifie('notes liées (07/12/2026) : sous la facture, chaque note (n°, date, ce qu’elle retire, Peppol, PDF) puis le solde et l’état du paiement, reliés par le liseré',
    preg_match('/function ligneFacture\(f\) \{[\s\S]{0,2600}?class="fac-lie\$\{ouv\}"[\s\S]{0,600}?data-act="npdf" data-id="\$\{c\.id\}" data-f="\$\{f\.id\}"[\s\S]{0,400}?fac-lie fac-lie-fin[\s\S]{0,300}?\$\{fE\(f\.montant\)\}<\/td><td>\$\{etatPaiement\(f\)\}/', $jsF) === 1
    && str_contains($jsF, '<td class="num">${lie ? fE(f.avant) : fE(f.montant)') && str_contains($jsF, '<td>${lie ? \'\' : etatPaiement(f)}</td>')
    && str_contains($jsF, '(f.corrections || []).some(c => norm(c.numero).includes(q))'));
$cssF = (string) file_get_contents(__DIR__ . '/../public/dashboard/factures.css');
verifie('notes liées : le liseré est gris (var(--muted)), sans couleur d’état ni graisse hors du design system', str_contains($cssF, '.fac tr.fac-lie > td:nth-child(2)::before') && substr_count($cssF, 'background: var(--muted); }') >= 2 && !str_contains($cssF, 'font-weight: 500'));
verifie('l’élision : « d’octobre », « de novembre »', str_contains($jsF, "const deM = m => { const t = fM(m); return (/^[aeiouéèêâ]/i.test(t) ? 'd’' : 'de ') + t; };"));
$node = trim((string) shell_exec('command -v node 2>/dev/null'));
if ($node !== '') {
    $extrait = static function (string $src, string $debut, string $fin): string { $a = strpos($src, $debut); $b = $a === false ? false : strpos($src, $fin, $a); return $a === false || $b === false ? '' : substr($src, $a, $b - $a + strlen($fin)); };
    $max = $extrait($jsF, 'const delaiMax = ', ";\n");
    $delai = $extrait($jsF, "case 'delai': if (change)", "} break;");
    $geste = $extrait($jsF, 'let appui = false', "setTimeout(rendreAttendu, 0); } };\n");
    $h0 = tempnam(sys_get_temp_dir(), 'facp4'); $h = $h0 . '.cjs'; $e = $h0 . '.json';
    file_put_contents($e, json_encode([$max, $delai, $geste]));
    file_put_contents($h, <<<'JS'
const vm = require('vm'), [max, delai, geste] = JSON.parse(require('fs').readFileSync(0, 'utf8'));
const ctx = { st: { D: { 'tk|differe|9': { client: { delai: 30 } }, 'tk|differe|8': { client: {} } } }, at: { client: 9 }, type: 'differe', rendus: 0 };
vm.runInNewContext(max + '\nfunction rendreApres() { rendus++; }\nthis.essai = (client, val) => { at.client = client; const change = true, t = {}; switch (\'delai\') { ' + delai + ' } return at.delai; };', ctx);
const o = { zero: ctx.essai(9, '0'), vide: ctx.essai(9, ''), videSans: ctx.essai(8, ' '), grand: ctx.essai(9, '200'), virgule: ctx.essai(9, '7,4'), neg: ctx.essai(9, '-3'), rendus: ctx.rendus };
const g = { rendus: 0, setTimeout };
vm.runInNewContext('function rendre() { rendus++; }\n' + geste + '\nthis.appuyer = () => { appui = true; }; this.rendreApres = rendreApres; this.relache = relache;', g);
g.appuyer(); g.rendreApres();
setTimeout(() => { o.pendant = g.rendus; g.relache(); setTimeout(() => { o.apres = g.rendus; process.stdout.write(JSON.stringify(o)); }, 10); }, 10);
JS);
    $r = json_decode((string) shell_exec(escapeshellarg($node) . ' ' . escapeshellarg($h) . ' < ' . escapeshellarg($e) . ' 2>&1'), true);
    @unlink($h0); @unlink($h); @unlink($e);
    verifie('le harnais part 4 a tourné (les extraits de factures.js trouvés)', is_array($r) && $max !== '' && $delai !== '' && $geste !== '', is_array($r) ? '' : 'node n’a pas rendu de JSON');
    $r = is_array($r) ? $r : [];
    verifie('B10 : « 0 » donne 1 (le minimum du champ), pas 14 ; « -3 » aussi', ($r['zero'] ?? null) === 1 && ($r['neg'] ?? null) === 1, json_encode($r));
    verifie('B10 : un champ vide : le délai du client (30), sinon 14', ($r['vide'] ?? null) === 30 && ($r['videSans'] ?? null) === 14, json_encode($r));
    verifie('B10 : « 200 » : le plafond (120) ; « 7,4 » : 7', ($r['grand'] ?? null) === 120 && ($r['virgule'] ?? null) === 7, json_encode($r));
    verifie('B3 : le délai : rendu après le geste ; pendant un clic, rien ; au relâchement, une fois', ($r['rendus'] ?? null) === 6 && ($r['pendant'] ?? null) === 0 && ($r['apres'] ?? null) === 1, json_encode($r));
}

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

// Les factures par TVA : la règle de l'écran (tvaForme de factures.js) est celle du serveur (facTvaForme), cas par cas ;
// la recherche trouve une facture par la TVA de son client ; « Toutes ses factures › » ouvre la vue client, toutes années.
$jsT = (string) file_get_contents(__DIR__ . '/../public/dashboard/factures.js');
verifie('par TVA : la recherche compare la TVA du client, la ligne de l’entreprise est au-dessus du tableau, « Toutes ses factures › » ouvre toutes ses factures',
    str_contains($jsT, 'const tv = tvaForme(st.q); if (tv) { return tvaForme(f.client.tva) === tv; }')
    && substr_count($jsT, 'tete(outils) + ligneTva()') === 3
    && preg_match("/case 'tva-voir':[^\n]*st\.client = \{ id, nom:[^\n]*st\.cVue = 'toutes';[^\n]*charger\(false\); break;/", $jsT) === 1);
$nodeT = trim((string) shell_exec('command -v node 2>/dev/null'));
if ($nodeT !== '') {
    $a = strpos($jsT, '  const TVA_PAYS = '); $b = $a === false ? false : strpos($jsT, "  };\n", $a);
    $src = $a === false || $b === false ? '' : substr($jsT, $a, $b - $a + 5);
    $h0 = tempnam(sys_get_temp_dir(), 'factva'); $h = $h0 . '.cjs';
    file_put_contents($h, 'const [src, cas] = JSON.parse(require("fs").readFileSync(0, "utf8")); const ctx = {}; require("vm").runInNewContext(src + "\nthis.f = tvaForme;", ctx);'
        . ' const o = {}; for (const q of cas) { o[q] = ctx.f(q); } process.stdout.write(JSON.stringify(o));');
    $e = $h0 . '.json'; file_put_contents($e, json_encode([$src, array_map('strval', array_keys($casTva))]));
    $rj = json_decode((string) shell_exec(escapeshellarg($nodeT) . ' ' . escapeshellarg($h) . ' < ' . escapeshellarg($e) . ' 2>&1'), true);
    @unlink($h0); @unlink($h); @unlink($e);
    $ecarts = [];
    foreach ($casTva as $q => $att) { if (!is_array($rj) || !array_key_exists((string) $q, $rj) || $rj[(string) $q] !== $att) { $ecarts[] = $q; } }
    verifie('par TVA : l’écran et le serveur reconnaissent les mêmes numéros (' . count($casTva) . ' cas)', $src !== '' && $ecarts === [], implode(' | ', $ecarts) . ' ' . json_encode($rj));
}

ob_end_flush();
echo "\n$ok ok, $ko KO\n";
exit($ko > 0 ? 1 : 0);
