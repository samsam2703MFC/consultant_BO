#!/usr/bin/env php
<?php
declare(strict_types=1);
ob_start(); // http_response_code() des lectures, sans en-têtes déjà partis

/**
 * Tests de Trésorerie › Redevances, repris de TF Buddy (panel/src/redevances_tfb.php, 03/12/2026, module 12 du transfert)
 * — sans base, sans réseau.
 *
 *   php panel/bin/tests_redevances.php
 *
 * Les formes (facture, fiche, état du compte) ; puis les routes avec un TF Buddy en doublure : le compte du magasin, et le
 * bon ; listes blanches (ni clé, ni note interne, ni identifiants Stripe) ; payer seulement une facture à payer, relue,
 * vers checkout.stripe.com en https ; vérifier relit la facture.
 */

// --- doublures -----------------------------------------------------------------------
final class PanelApi
{
    public static ?string $jetonImpose = null;
    public static function configured(): bool { return true; }
    public static function sondeGet(string $p, int $t = 12): array { $GLOBALS['envois'][] = ['cockpit', 'GET', $p, null]; $r = $GLOBALS['rep']['COCKPIT ' . $p] ?? [403, null]; return ['code' => $r[0], 'corps' => $r[1], 'erreur' => null]; }
    public static function requete(string $m, string $p, ?array $b = null, int $t = 20): array { $GLOBALS['envois'][] = ['cockpit', $m, $p, $b]; return ['code' => 403, 'data' => null, 'erreur' => null]; }
    public static function fichiers(string $p, array $F, string $champ = 'attachments', bool $liste = true): array
    {
        $GLOBALS['envois'][] = ['fichiers', self::$jetonImpose, $p, array_map(static fn ($f) => ['type' => $f['type'], 'nom' => $f['nom'], 'octets' => (string) @file_get_contents($f['chemin'])], $F)];
        $GLOBALS['tmp'] = $F[0]['chemin'] ?? null;
        $r = $GLOBALS['rep']['FICHIERS ' . $p] ?? [201, ['inserted_id' => ['success' => [1]]]];
        return ['code' => $r[0], 'data' => $r[1], 'erreur' => null];
    }
}
$GLOBALS['jeton'] = 'j'; $GLOBALS['shopJeton'] = 3; $GLOBALS['rep'] = []; $GLOBALS['envois'] = []; $GLOBALS['corps'] = [];
function tfbmJeton(): ?string { return $GLOBALS['jeton']; }
function tfbmCharge(string $j): ?array { return $GLOBALS['shopJeton'] === null ? ['sub' => 57] : ['sub' => 57, 'id_shop' => $GLOBALS['shopJeton']]; }
function tfbmAppel(string $m, string $p, ?array $b = null, int $t = 25): ?array
{
    if ($GLOBALS['jeton'] === null) { return null; }
    $GLOBALS['envois'][] = ['magasin', $m, $p, $b];
    $r = $GLOBALS['rep'][$m . ' ' . $p] ?? [404, ['description' => 'NOT_FOUND_TEST']];
    return ['code' => $r[0], 'corps' => $r[1], 'erreur' => null, 'compte' => 'magasin'];
}
function setting(string $k, mixed $d = null): mixed { return $d; }
function body(): array { return $GLOBALS['corps']; }
function journalAdd(string $a, string $k, ?string $p, string $m): void { $GLOBALS['journal'][] = $m; }

require __DIR__ . '/../src/clients_panel.php';
require __DIR__ . '/../src/achats.php';
require __DIR__ . '/../src/boutique_tfb.php';
require __DIR__ . '/../src/campagnes_tfb.php';
require __DIR__ . '/../src/assistance_tfb.php';
require __DIR__ . '/../src/redevances_tfb.php';

$ok = 0; $ko = 0;
function verifie(string $nom, bool $cond, string $detail = ''): void
{
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok  $nom\n"; }
    else { $ko++; echo "  KO  $nom" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}
function get(string $chemin, array $q = []): array { $_GET = $q + ['shop' => '3']; http_response_code(200); $GLOBALS['envois'] = []; return redRoute('GET', $chemin) ?? ['nul' => true]; }
function post(string $chemin, array $b): array { $_GET = []; $GLOBALS['corps'] = $b + ['shop' => 3]; http_response_code(200); $GLOBALS['envois'] = []; return redRoute('POST', $chemin) ?? ['nul' => true]; }
function envoyes(string $compte = 'magasin'): array { return array_values(array_filter($GLOBALS['envois'], static fn ($e) => $e[0] === $compte)); }
$ok200 = static fn ($d) => [200, ['success' => true, 'data' => $d]];

$fac = static fn (int $id, string $st = 'issued', string $pay = 'unpaid', string $ech = '2026-12-15', array $plus = []) => $plus + ['id' => $id, 'invoice_number' => 'RB-' . $id, 'period_start' => '2026-11-01',
    'period_end' => '2026-11-30', 'issue_date' => '2026-12-01', 'due_date' => $ech, 'net_amount' => '100.00', 'vat_amount' => 21, 'gross_amount' => 121, 'currency' => 'eur', 'status' => $st,
    'payment_status' => $pay, 'stripe_customer_id' => 'cus_LEURRE'];
$fiche = static fn (array $f) => ['invoice' => $f + ['seller_snapshot' => json_encode(['seller_company_name' => 'Franchise SA', 'seller_bank_iban' => 'be00 0000 0000 0000', 'seller_api_key' => 'LEURRE']),
    'buyer_snapshot' => ['buyer_company_name' => 'SRL Exemple', 'billing_email' => 'compta@exemple.be', 'buyer_internal_note' => 'LEURRE']],
    'settlement' => ['period_start' => '2026-11-01', 'period_end' => '2026-11-30', 'turnover_amount' => 2000, 'royalties_percentage' => '5', 'final_amount' => 100, 'currency' => 'EUR'],
    'lines' => [['line_label' => 'Redevance de marque', 'net_amount' => 100, 'vat_amount' => 21, 'gross_amount' => 121], 'pas une ligne'],
    'payments' => [['status' => 'failed', 'amount' => 121, 'failure_reason' => 'Carte refusée', 'stripe_payment_intent' => 'pi_LEURRE', 'created_at' => '2026-12-02 10:00:00']]];

echo "Les formes\n";
$f = redFactureDe($fac(1), '2026-12-03');
verifie('facture : montants, devise, statuts, à payer', $f['brut'] === 121.0 && $f['net'] === 100.0 && $f['devise'] === 'EUR' && $f['statutNom'] === 'Émise' && $f['paiementNom'] === 'Non payée' && $f['payable']);
verifie('facture émise à l’échéance passée : en retard', redFactureDe($fac(1, 'issued', 'unpaid', '2026-11-16'), '2026-12-03')['statut'] === 'overdue');
verifie('facture payée, annulée : pas à payer', !redFactureDe($fac(1, 'paid', 'paid'))['payable'] && !redFactureDe($fac(1, 'void'))['payable'] && !redFactureDe($fac(1, 'issued', 'paid'))['payable']);
verifie('statut et paiement inconnus : Émise, Non payée', redFactureDe($fac(1, 'PIRATE', 'PIRATE'), '2026-12-01')['statut'] === 'issued' && redFactureDe($fac(1, 'x', 'y'))['paiement'] === 'unpaid');
verifie('facture : pas d’identifiant Stripe', !str_contains(json_encode($f), 'LEURRE'));
$F = redFicheDe($fiche($fac(1)));
verifie('fiche : vendeur (instantané en JSON), IBAN mis en forme', $F['vendeur']['nom'] === 'Franchise SA' && $F['vendeur']['iban'] === 'BE00 0000 0000 0000');
verifie('fiche : destinataire, e-mail de facturation', $F['destinataire']['nom'] === 'SRL Exemple' && $F['destinataire']['email'] === 'compta@exemple.be');
verifie('fiche : règlement, une ligne, un paiement refusé avec sa raison', $F['reglement']['taux'] === 5.0 && $F['reglement']['ca'] === 2000.0 && count($F['lignes']) === 1 && $F['paiements'][0]['statutNom'] === 'Échoué' && $F['paiements'][0]['raison'] === 'Carte refusée');
verifie('fiche : ni clé, ni note interne, ni intention de paiement', !str_contains(json_encode($F), 'LEURRE'));
verifie('IBAN invalide : vide', redVendeurDe(['seller_bank_iban' => '<script>'])['iban'] === '');
$E = redEtatDe(['is_blocked' => false, 'payment_state' => 'overdue', 'overdue_invoice_ids' => [7, 'x', 0], 'oldest_due_date' => '2026-11-16', 'amount_due' => 300, 'reason' => 'LEURRE']);
verifie('état : en retard, factures, sans la raison interne', $E['etat'] === 'retard' && $E['enRetard'] === [7] && $E['du'] === 300.0 && !str_contains(json_encode($E), 'LEURRE'));
verifie('état : échéance proche ; à jour', redEtatDe(['upcoming_invoice_id' => 9, 'upcoming_amount_due' => 121, 'days_until_due' => 12])['etat'] === 'bientot' && redEtatDe([])['etat'] === 'ajour');

echo "\nLe compte du magasin\n";
$GLOBALS['jeton'] = null;
$x = get('/dashboard/redevances/liste');
verifie('sans le compte du magasin : refus, rien envoyé', ($x['refus'] ?? false) && http_response_code() === 403 && $GLOBALS['envois'] === []);
$GLOBALS['jeton'] = 'j'; $GLOBALS['shopJeton'] = 5;
$x = get('/dashboard/redevances/liste');
verifie('jeton d’un autre magasin : refusé, rien envoyé', ($x['refus'] ?? false) && str_contains($x['texte'], 'autre magasin') && $GLOBALS['envois'] === []);
verifie('jeton d’un autre magasin : payer refusé', !(post('/dashboard/redevances/payer', ['id' => 1])['ok'] ?? true) && $GLOBALS['envois'] === []);
$GLOBALS['shopJeton'] = 3;

echo "\nLa liste\n";
$GLOBALS['rep']['GET /panel/royalties/invoices'] = $ok200(['invoices' => [$fac(1, 'issued', 'unpaid', '2099-12-15'), $fac(2, 'issued', 'unpaid', '2020-01-01', ['issue_date' => '2026-11-02']), $fac(3, 'paid', 'paid', '2026-10-15', ['issue_date' => '2026-10-01']), 'pas une facture']]);
$GLOBALS['rep']['GET /panel/royalties/billing-status'] = $ok200(['payment_state' => 'overdue', 'overdue_invoice_ids' => [2], 'amount_due' => 242]);
$x = get('/dashboard/redevances/liste');
verifie('liste : trois factures, plus récentes d’abord', $x['ok'] && array_column($x['factures'], 'id') === [1, 2, 3]);
verifie('liste : en retard, montant des seules factures en retard', $x['etat']['etat'] === 'retard' && $x['etat']['retardMontant'] === 121.0 && $x['etat']['du'] === 242.0);
verifie('liste : sans identifiant Stripe', !str_contains(json_encode($x), 'LEURRE'));
$x = get('/dashboard/redevances/liste', ['statut' => 'overdue']);
verifie('filtre statut', array_column($x['factures'], 'id') === [2]);
$x = get('/dashboard/redevances/liste', ['paiement' => 'paid']);
verifie('filtre paiement', array_column($x['factures'], 'id') === [3]);
verifie('statut inconnu : 422', !(get('/dashboard/redevances/liste', ['statut' => 'PIRATE'])['ok'] ?? true) && http_response_code() === 422);
$GLOBALS['rep']['GET /panel/royalties/billing-status'] = [500, null];
$x = get('/dashboard/redevances/liste');
verifie('état illisible : la liste quand même', $x['ok'] && $x['etat'] === null);
$GLOBALS['rep']['GET /panel/royalties/invoices'] = [401, ['description' => 'EXPIRED']];
$x = get('/dashboard/redevances/liste');
verifie('session expirée : refus du compte du magasin', !$x['ok'] && ($x['refus'] ?? false) && ($x['magasinExpire'] ?? false));

echo "\nLa fiche et le paiement\n";
$GLOBALS['rep']['GET /panel/royalties/invoices/2'] = $ok200($fiche($fac(2, 'issued', 'unpaid', '2020-01-01')));
$GLOBALS['rep']['GET /panel/royalties/invoices/3'] = $ok200($fiche($fac(3, 'paid', 'paid')));
$GLOBALS['rep']['GET /panel/royalties/invoices/4'] = $ok200($fiche($fac(9)));
$x = get('/dashboard/redevances/fiche', ['id' => 2]);
verifie('fiche : en retard, à payer', $x['ok'] && $x['facture']['statut'] === 'overdue' && $x['facture']['payable']);
verifie('fiche inconnue (404) : 404', !(get('/dashboard/redevances/fiche', ['id' => 8])['ok'] ?? true) && http_response_code() === 404);
verifie('fiche dont l’id ne correspond pas : 404', !(get('/dashboard/redevances/fiche', ['id' => 4])['ok'] ?? true) && http_response_code() === 404);
verifie('fiche sans id : 422', !(get('/dashboard/redevances/fiche')['ok'] ?? true) && http_response_code() === 422);
$GLOBALS['rep']['POST /panel/royalties/invoices/2/pay'] = $ok200(['checkout_url' => 'https://checkout.stripe.com/c/pay/cs_1', 'payment_id' => 4]);
$x = post('/dashboard/redevances/payer', ['id' => 2]);
$e = envoyes();
verifie('payer : relue puis payée, adresse de Stripe', $x['ok'] && $x['url'] === 'https://checkout.stripe.com/c/pay/cs_1' && $e[0][2] === '/panel/royalties/invoices/2' && $e[1][1] === 'POST' && $e[1][2] === '/panel/royalties/invoices/2/pay');
$x = post('/dashboard/redevances/payer', ['id' => 3]);
verifie('payer une facture payée : 409 sans appel de paiement', !$x['ok'] && http_response_code() === 409 && count(envoyes()) === 1);
foreach (['http://checkout.stripe.com/x', 'https://evil.example/x', 'https://checkout.stripe.com.evil.example/x', 'https://user@checkout.stripe.com/x', null] as $u) {
    $GLOBALS['rep']['POST /panel/royalties/invoices/2/pay'] = $ok200(['checkout_url' => $u]);
    $x = post('/dashboard/redevances/payer', ['id' => 2]);
    verifie('adresse refusée : ' . var_export($u, true), !$x['ok'] && http_response_code() === 502 && !isset($x['url']));
}
$GLOBALS['rep']['POST /panel/royalties/invoices/2/pay'] = [503, ['description' => 'STRIPE_NOT_CONFIGURED']];
verifie('paiements non configurés : dit', str_contains((string) (post('/dashboard/redevances/payer', ['id' => 2])['error'] ?? ''), 'pas encore configurés'));
$GLOBALS['rep']['POST /panel/royalties/invoices/2/pay'] = [409, ['description' => 'ROYALTY_INVOICE_NOT_PAYABLE']];
verifie('refus de TF Buddy : 409 dit', str_contains((string) (post('/dashboard/redevances/payer', ['id' => 2])['error'] ?? ''), 'NOT_PAYABLE') && http_response_code() === 409);
$GLOBALS['rep']['POST /panel/royalties/invoices/2/reconcile'] = $ok200(['status' => 'paid']);
$x = post('/dashboard/redevances/verifier', ['id' => 2]);
$e = envoyes();
verifie('vérifier : reconcile puis la facture relue', $x['ok'] && $e[1][2] === '/panel/royalties/invoices/2/reconcile' && $e[1][3] === ['checkout_session_id' => null] && $e[2][2] === '/panel/royalties/invoices/2' && isset($x['facture']));
verifie('vérifier sans paiement : dit', str_contains($x['texte'], 'Aucun paiement'));
$GLOBALS['rep']['GET /panel/royalties/invoices/2'] = $ok200($fiche($fac(2, 'paid', 'paid')));
verifie('vérifier, payée : dit', str_contains(post('/dashboard/redevances/verifier', ['id' => 2])['texte'] ?? '', 'payée'));
$GLOBALS['rep']['POST /panel/royalties/invoices/2/reconcile'] = [500, null];
verifie('reconcile en panne : 502', !(post('/dashboard/redevances/verifier', ['id' => 2])['ok'] ?? true) && http_response_code() === 502);

echo "\nLes routes\n";
verifie('hors du module : null', redRoute('GET', '/dashboard/assistance/demandes') === null);
verifie('route inconnue : 404', isset(get('/dashboard/redevances/tout')['error']) && http_response_code() === 404);
verifie('PUT : 404', isset(redRoute('PUT', '/dashboard/redevances/payer')['error']) && http_response_code() === 404);
$_GET = ['shop' => 'x'];
verifie('magasin invalide refusé', !((redRoute('GET', '/dashboard/redevances/liste') ?? [])['ok'] ?? false));

echo "\nLe nom du PDF (décision du 04/12/2026, audit part 7, C3)\n";
verifie('« Redevances_<numéro> », comme les autres pièces', redFichierPdf(['id' => 112, 'invoice_number' => 'RB-202611-0003']) === 'Redevances_RB-202611-0003', redFichierPdf(['id' => 112, 'invoice_number' => 'RB-202611-0003']));
verifie('un numéro à caractères spéciaux : un nom sûr', redFichierPdf(['id' => 9, 'invoice_number' => 'RB/2026 11"x']) === 'Redevances_RB-2026-11-x', redFichierPdf(['id' => 9, 'invoice_number' => 'RB/2026 11"x']));
verifie('sans numéro : l’id', redFichierPdf(['id' => 112, 'invoice_number' => '']) === 'Redevances_112' && redFichierPdf(['id' => 7]) === 'Redevances_7');

echo "\nL'écran des redevances (05/12/2026, audit complet, part 3 : B6, B8, D1, D2)\n";
$rjs = (string) file_get_contents(__DIR__ . '/../public/dashboard/redevances.js');
$node = trim((string) shell_exec('command -v node 2>/dev/null'));
$okT = preg_match('/<h2 class="ast-h2">\$\{\/\*[^*]*\*\/ esc\((\(p => [^\n]*?\))\((periode\([^\n]*?\))\)\)\}<\/h2>/', $rjs, $mT) === 1;
$okJ = preg_match('/  function aujBxl\(\) \{[\s\S]*?\n  \}\n  function jours\(d\) \{[\s\S]*?\n  \}\n/', $rjs, $mJ) === 1;
verifie('le titre de la fiche, « dans N jours » et node trouvés', $okT && $okJ && $node !== '');
if ($okT && $okJ && $node !== '') {
    $f = tempnam(sys_get_temp_dir(), 'red') . '.cjs';
    file_put_contents($f, "const t = " . $mT[1] . ";\n" . $mJ[0] . "const RD = Date;\nconst a = (iso, d) => { global.Date = class extends RD { constructor(...x) { super(...(x.length ? x : [iso])); } }; const v = jours(d); global.Date = RD; return v; };\n"
        . "console.log(JSON.stringify([t('octobre 2026'), t('août 2026'), t('avril 2026'), t('novembre 2026'), a('2026-11-30T23:30:00Z', '2026-12-12'), a('2026-12-05T10:00:00Z', '2026-12-05')]));\n");
    $o = json_decode((string) shell_exec(escapeshellarg($node) . ' ' . escapeshellarg($f) . ' 2>&1'), true);
    @unlink($f);
    verifie('« Redevances d’octobre », « d’août », « d’avril », « de novembre » (B8)', $o !== null && array_slice($o, 0, 4) === ['Redevances d’octobre 2026', 'Redevances d’août 2026', 'Redevances d’avril 2026', 'Redevances de novembre 2026'], json_encode($o, JSON_UNESCAPED_UNICODE));
    verifie('le 1er décembre à 0 h 30 à Bruxelles, une échéance du 12 est « dans 11 jours » (B6)', $o !== null && $o[4] === 'dans 11 jours' && $o[5] === 'aujourd’hui', json_encode($o, JSON_UNESCAPED_UNICODE));
}
verifie('plus de gras dans le bandeau (D1)', !str_contains($rjs, '<span class="cai-ko"><b>') && !str_contains($rjs, 'Prochaine échéance : <b>'));
verifie('un seul « Payer » primaire dans la liste : la plus ancienne due (D2)', str_contains($rjs, 'class="btn${P1 && P1.id === x.id ? \' btn--primary\' : \'\'} btn--sm') && !str_contains($rjs, 'class="btn btn--primary btn--sm'));

echo "\n$ok ok, $ko KO\n";
exit($ko > 0 ? 1 : 0);
