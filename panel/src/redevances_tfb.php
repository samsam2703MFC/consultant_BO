<?php
declare(strict_types=1);

/**
 * Dashboard magasin › Trésorerie › Redevances (03/12/2026, module 12 du transfert de TF Buddy, « fais tout » ;
 * panel/docs/maquettes/redevances-tfb/).
 *
 * Repris de la page « Factures de royalties » du panel TF Buddy (controllers/Royalty, views/royalties) : les factures
 * de redevances que le franchiseur émet au magasin, leur règlement (chiffre d'affaires de la période, taux, montant),
 * leurs lignes, leurs paiements, le PDF, et le paiement par carte (Stripe Checkout) ; en tête, l'état du compte (à jour,
 * échéance proche, en retard — TF Buddy peut alors restreindre le panel).
 *
 * Les routes `/panel/royalties/*` de TF Buddy lisent le magasin dans le jeton : elles n'ouvrent qu'au compte du magasin,
 * et le cockpit vérifie que ce jeton est bien celui du magasin regardé (`btqBonMagasin`), sinon l'écran montrerait les
 * factures d'un autre. Rien n'est gardé au cockpit.
 *
 *   GET  /dashboard/redevances/liste?statut=&paiement=   les factures (48 au plus, plus récentes d'abord) et l'état
 *   GET  /dashboard/redevances/fiche?id=                 une facture : vendeur, destinataire, règlement, lignes, paiements
 *   GET  /dashboard/redevances/pdf?id=                   la facture PDF de TF Buddy, telle quelle (pièce du franchiseur)
 *   POST /dashboard/redevances/payer {id}                l'adresse du paiement chez Stripe (checkout.stripe.com, https)
 *   POST /dashboard/redevances/verifier {id}             le paiement relu chez Stripe (`reconcile`), la facture relue
 *
 * La facture est une pièce émise par le franchiseur : elle n'est pas recomposée au gabarit du dashboard (comme le ticket
 * de caisse), le PDF de TF Buddy est servi tel quel. Le retour de Stripe va au panel TF Buddy (l'adresse de retour est
 * fixée par TF Buddy) : le dashboard ouvre le paiement dans un nouvel onglet et propose « Vérifier le paiement ».
 */

const RED_STATUTS = ['issued' => 'Émise', 'overdue' => 'En retard', 'paid' => 'Payée', 'void' => 'Annulée'];
const RED_PAIEMENTS = ['unpaid' => 'Non payée', 'pending' => 'En attente', 'paid' => 'Payée', 'failed' => 'Échouée', 'expired' => 'Expirée'];
const RED_HISTO = ['created' => 'Créé', 'pending' => 'En attente', 'succeeded' => 'Réussi', 'failed' => 'Échoué', 'expired' => 'Expiré', 'refunded' => 'Remboursé'];
const RED_CHECKOUT = ['checkout.stripe.com'];

/* ── Les formes ─────────────────────────────────────────────────────────────────────────────── */

function redMontant($v): ?float { return is_numeric($v) ? round((float) $v, 2) : null; }
function redDevise($v): string { $v = strtoupper(pclTexte($v)); return preg_match('/^[A-Z]{3}$/', $v) ? $v : 'EUR'; }
/** Un instantané (vendeur, destinataire) : objet, ou JSON en chaîne ; [] sinon. */
function redInstantane($v): array
{
    if (is_string($v)) { $v = json_decode($v, true); }
    return is_array($v) && !array_is_list($v) ? $v : [];
}
/** Une facture de la liste, par liste blanche. Une facture émise dont l'échéance est passée est dite en retard. */
function redFactureDe(array $f, ?string $auj = null): array
{
    $st = is_string($f['status'] ?? null) && isset(RED_STATUTS[$f['status']]) ? $f['status'] : 'issued';
    $pa = is_string($f['payment_status'] ?? null) && isset(RED_PAIEMENTS[$f['payment_status']]) ? $f['payment_status'] : 'unpaid';
    $ech = achDate(substr(pclTexte($f['due_date'] ?? ''), 0, 10));
    if ($st === 'issued' && $pa !== 'paid' && $ech !== null && $ech < ($auj ?? date('Y-m-d'))) { $st = 'overdue'; }
    return ['id' => (int) ($f['id'] ?? 0), 'numero' => mb_substr(pclTexte($f['invoice_number'] ?? ''), 0, 60),
        'debut' => achDate(substr(pclTexte($f['period_start'] ?? ''), 0, 10)), 'fin' => achDate(substr(pclTexte($f['period_end'] ?? ''), 0, 10)),
        'emise' => achDate(substr(pclTexte($f['issue_date'] ?? ''), 0, 10)), 'echeance' => $ech,
        'net' => redMontant($f['net_amount'] ?? null), 'tva' => redMontant($f['vat_amount'] ?? null), 'brut' => redMontant($f['gross_amount'] ?? null),
        'devise' => redDevise($f['currency'] ?? null), 'statut' => $st, 'statutNom' => RED_STATUTS[$st], 'paiement' => $pa, 'paiementNom' => RED_PAIEMENTS[$pa],
        'payable' => in_array($st, ['issued', 'overdue'], true) && $pa !== 'paid'];
}
/** Le vendeur (le franchiseur) : société, adresse, TVA, banque — ce qu'une facture porte pour être payée par virement. */
function redVendeurDe($v): array
{
    $s = redInstantane($v);
    $iban = preg_replace('/\s+/', '', strtoupper(pclTexte($s['seller_bank_iban'] ?? ''))) ?? '';
    return ['nom' => pclTexte($s['seller_company_name'] ?? ''), 'adresse' => pclTexte($s['seller_company_address'] ?? ''),
        'ville' => trim(pclTexte($s['seller_company_postcode'] ?? '') . ' ' . pclTexte($s['seller_company_city'] ?? '')), 'tva' => pclTexte($s['seller_tax_id'] ?? ''),
        'banque' => pclTexte($s['seller_bank_name'] ?? ''), 'iban' => preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]{8,30}$/', $iban) ? trim(chunk_split($iban, 4, ' ')) : ''];
}
/** Le destinataire (la société du magasin), par liste blanche. */
function redDestinataireDe($v): array
{
    $s = redInstantane($v);
    $m = pclTexte($s['billing_email'] ?? '');
    return ['nom' => pclTexte($s['buyer_company_name'] ?? ''), 'adresse' => pclTexte($s['buyer_company_address'] ?? ''),
        'ville' => trim(pclTexte($s['buyer_company_postcode'] ?? '') . ' ' . pclTexte($s['buyer_company_city'] ?? '')), 'tva' => pclTexte($s['buyer_tax_id'] ?? ''),
        'email' => filter_var($m, FILTER_VALIDATE_EMAIL) ? $m : ''];
}
/** La fiche complète : la facture, le vendeur, le destinataire, le règlement, les lignes, les paiements. */
function redFicheDe(array $d): array
{
    $f = is_array($d['invoice'] ?? null) ? $d['invoice'] : [];
    $s = is_array($d['settlement'] ?? null) ? $d['settlement'] : null;
    return ['facture' => redFactureDe($f), 'vendeur' => redVendeurDe($f['seller_snapshot'] ?? null), 'destinataire' => redDestinataireDe($f['buyer_snapshot'] ?? null),
        'reglement' => $s === null ? null : ['debut' => achDate(substr(pclTexte($s['period_start'] ?? ''), 0, 10)), 'fin' => achDate(substr(pclTexte($s['period_end'] ?? ''), 0, 10)),
            'ca' => redMontant($s['turnover_amount'] ?? null), 'caDevise' => redDevise($s['turnover_currency'] ?? $s['currency'] ?? null),
            'taux' => is_numeric($s['royalties_percentage'] ?? null) ? round((float) $s['royalties_percentage'], 3) : null,
            'montant' => redMontant($s['final_amount'] ?? null), 'devise' => redDevise($s['currency'] ?? null)],
        'lignes' => array_values(array_map(static fn ($l) => ['libelle' => mb_substr(pclTexte($l['line_label'] ?? ''), 0, 300), 'net' => redMontant($l['net_amount'] ?? null),
            'tva' => redMontant($l['vat_amount'] ?? null), 'brut' => redMontant($l['gross_amount'] ?? null), 'devise' => redDevise($l['currency'] ?? null)],
            array_filter(is_array($d['lines'] ?? null) ? $d['lines'] : [], 'is_array'))),
        'paiements' => array_values(array_map(static function ($p) {
            $st = pclTexte($p['status'] ?? '');
            return ['statut' => $st, 'statutNom' => RED_HISTO[$st] ?? $st, 'montant' => redMontant($p['amount'] ?? null), 'devise' => redDevise($p['currency'] ?? null),
                'cree' => astQuand($p['created_at'] ?? null), 'paye' => astQuand($p['paid_at'] ?? null), 'raison' => mb_substr(pclTexte($p['failure_reason'] ?? ''), 0, 300)];
        }, array_filter(is_array($d['payments'] ?? null) ? $d['payments'] : [], 'is_array')))];
}
/** L'état du compte de redevances (`billing-status`), par liste blanche : à jour, échéance proche, en retard. */
function redEtatDe($d): array
{
    $d = is_array($d) ? $d : [];
    $retard = array_values(array_filter(array_map('intval', is_array($d['overdue_invoice_ids'] ?? null) ? $d['overdue_invoice_ids'] : []), static fn ($x) => $x > 0));
    $bloque = !empty($d['is_blocked']);
    $etat = $bloque || $retard !== [] || ($d['payment_state'] ?? '') === 'overdue' ? 'retard' : (is_numeric($d['upcoming_invoice_id'] ?? null) && (float) ($d['upcoming_amount_due'] ?? 0) > 0 ? 'bientot' : 'ajour');
    return ['etat' => $etat, 'bloque' => $bloque, 'enRetard' => $retard, 'depuis' => achDate(substr(pclTexte($d['oldest_due_date'] ?? ''), 0, 10)),
        'du' => redMontant($d['amount_due'] ?? null) ?? 0.0, 'devise' => redDevise($d['currency'] ?? null),
        'prochaine' => is_numeric($d['upcoming_invoice_id'] ?? null) ? (int) $d['upcoming_invoice_id'] : null,
        'prochaineLe' => achDate(substr(pclTexte($d['upcoming_due_date'] ?? ''), 0, 10)), 'prochaineMontant' => redMontant($d['upcoming_amount_due'] ?? null),
        'jours' => is_numeric($d['days_until_due'] ?? null) ? (int) $d['days_until_due'] : null,
        'delai' => is_numeric($d['payment_terms_days'] ?? null) ? (int) $d['payment_terms_days'] : null];
}

/* ── Les appels ─────────────────────────────────────────────────────────────────────────────── */

/** Une facture relue (elle est du magasin : TF Buddy le vérifie par le jeton) : [données, null] ou [null, échec]. */
function redRelire(int $id): array
{
    if ($id <= 0) { return [null, astErreur(422, 'Facture inconnue.')]; }
    $r = btqMagasin('GET', '/panel/royalties/invoices/' . $id);
    if (!btqOk($r)) {
        if ((int) ($r['code'] ?? 0) === 404) { return [null, astErreur(404, 'Cette facture n’existe pas ou n’est pas du magasin.')]; }
        return [null, btqEchec($r ?? ['code' => 0], 'la facture', 'les redevances')];
    }
    $d = cpgDonnees($r['corps']) ?? [];
    if ((int) (($d['invoice'] ?? [])['id'] ?? 0) !== $id) { return [null, astErreur(404, 'Cette facture n’existe pas ou n’est pas du magasin.')]; }
    return [$d, null];
}

/* ── Les lectures ─────────────────────────────────────────────────────────────────────────────── */

/** GET /dashboard/redevances/liste?statut=&paiement= */
function ep_redevances_liste(int $shop): array
{
    if (($x = btqBonMagasin($shop, 'les redevances')) !== null) { return $x; }
    $st = pclTexte($_GET['statut'] ?? '');
    if ($st !== '' && !isset(RED_STATUTS[$st])) { return astErreur(422, 'Statut inconnu.'); }
    $pa = pclTexte($_GET['paiement'] ?? '');
    if ($pa !== '' && !isset(RED_PAIEMENTS[$pa])) { return astErreur(422, 'Statut de paiement inconnu.'); }
    $r = btqMagasin('GET', '/panel/royalties/invoices');
    if (!btqOk($r)) { return btqEchec($r ?? ['code' => 0], 'les factures', 'les redevances'); }
    $d = cpgDonnees($r['corps']) ?? [];
    $L = array_map('redFactureDe', array_values(array_filter(is_array($d['invoices'] ?? null) ? $d['invoices'] : (array_is_list($d) ? $d : []), 'is_array')));
    $tout = $L;
    if ($st !== '') { $L = array_values(array_filter($L, static fn ($f) => $f['statut'] === $st)); }
    if ($pa !== '') { $L = array_values(array_filter($L, static fn ($f) => $f['paiement'] === $pa)); }
    usort($L, static fn ($a, $b) => strcmp((string) $b['emise'], (string) $a['emise']) ?: $b['id'] <=> $a['id']);
    $e = btqMagasin('GET', '/panel/royalties/billing-status');
    $etat = btqOk($e) ? redEtatDe(cpgDonnees($e['corps'])) : null;
    $an = date('Y');
    $annee = array_filter($tout, static fn ($f) => $f['statut'] !== 'void' && str_starts_with((string) ($f['debut'] ?? $f['emise']), $an));
    // Le montant en retard : celui des factures en retard seulement (`amount_due` de TF Buddy compte aussi celles à échoir).
    if ($etat !== null) { $etat['retardMontant'] = round(array_sum(array_map(static fn ($f) => $f['statut'] === 'overdue' ? ($f['brut'] ?? 0) : 0, $tout)), 2); }
    return ['ok' => true, 'magasin' => true, 'factures' => $L, 'etat' => $etat, 'total' => count($tout),
        'annee' => ['an' => (int) $an, 'brut' => round(array_sum(array_map(static fn ($f) => $f['brut'] ?? 0, $annee)), 2), 'n' => count($annee)],
        'statuts' => astCles(RED_STATUTS), 'paiements' => astCles(RED_PAIEMENTS)];
}

/** GET /dashboard/redevances/fiche?id= */
function ep_redevances_fiche(int $shop): array
{
    if (($x = btqBonMagasin($shop, 'les redevances')) !== null) { return $x; }
    [$d, $e] = redRelire((int) ($_GET['id'] ?? 0));
    return $d === null ? $e : ['ok' => true] + redFicheDe($d);
}

/** GET /dashboard/redevances/pdf?id= : le PDF de TF Buddy, tel quel. */
function ep_redevances_pdf(int $shop): void
{
    $json = static function (int $c, string $t): void { http_response_code($c); header('Content-Type: application/json; charset=utf-8'); echo json_encode(['error' => $t], JSON_UNESCAPED_UNICODE); exit; };
    if (($x = btqBonMagasin($shop, 'les redevances')) !== null) { $json(403, $x['texte']); }
    [$d, $e] = redRelire((int) ($_GET['id'] ?? 0));
    if ($d === null) { $json(http_response_code() ?: 404, (string) ($e['error'] ?? 'Facture inconnue.')); }
    dmOriginal('/panel/royalties/invoices/' . (int) $d['invoice']['id'] . '/pdf', redFichierPdf($d['invoice']));
}

/**
 * Le nom du PDF d'une facture de redevances : « Redevances_RB-202611-0003 » (`dmFichier`, comme Facture_…, Ticket_…,
 * Bon-de-commande_…), sinon son id (décision du 04/12/2026, audit part 7, C3 : notre nom, en français ; TF Buddy n'en
 * documente pas pour cette route, le panel retombe sur `royalty_invoice_{id}.pdf`).
 */
function redFichierPdf(array $facture): string
{
    $num = is_scalar($facture['invoice_number'] ?? null) ? trim((string) $facture['invoice_number']) : '';
    return dmFichier('Redevances', $num !== '' ? $num : (string) (int) ($facture['id'] ?? 0));
}

/* ── Les écritures ─────────────────────────────────────────────────────────────────────────────── */

/** POST /dashboard/redevances/payer {id} : l'adresse du paiement chez Stripe, pour une facture à payer, relue. */
function wr_redevances_payer(array $b, int $shop): array
{
    if (($x = btqBonMagasin($shop, 'les redevances')) !== null) { return $x; }
    [$d, $e] = redRelire((int) ($b['id'] ?? 0));
    if ($d === null) { return $e; }
    $f = redFactureDe($d['invoice']);
    if (!$f['payable']) { return astErreur(409, $f['paiement'] === 'paid' || $f['statut'] === 'paid' ? 'Cette facture est déjà payée.' : 'Cette facture n’est pas à payer (' . mb_strtolower($f['statutNom']) . ').'); }
    $r = btqMagasin('POST', '/panel/royalties/invoices/' . $f['id'] . '/pay', []);
    if (!btqOk($r)) {
        $c = (int) ($r['code'] ?? 0);
        if ($c === 409 || $c === 400) { return astErreur(409, 'TF Buddy refuse le paiement de cette facture' . (($t = pclTexte(($r['corps'] ?? [])['description'] ?? '')) !== '' ? ' (' . mb_substr($t, 0, 120) . ')' : '') . ' ; relisez-la.'); }
        if ($c === 503 || $c === 501) { return astErreur(503, 'Les paiements en ligne ne sont pas encore configurés par le franchiseur.'); }
        return btqEchec($r ?? ['code' => 0], 'le paiement', 'les redevances');
    }
    $u = btqStripeUrl((cpgDonnees($r['corps']) ?? [])['checkout_url'] ?? null, RED_CHECKOUT);
    if ($u === null) { return astErreur(502, 'TF Buddy n’a pas rendu une adresse de paiement chez Stripe.'); }
    return ['ok' => true, 'url' => $u, 'texte' => 'Le paiement s’ouvre chez Stripe dans un nouvel onglet. Une fois payé, revenez ici et vérifiez le paiement.'];
}

/** POST /dashboard/redevances/verifier {id} : le paiement relu chez Stripe, puis la facture relue. */
function wr_redevances_verifier(array $b, int $shop): array
{
    if (($x = btqBonMagasin($shop, 'les redevances')) !== null) { return $x; }
    [$d, $e] = redRelire((int) ($b['id'] ?? 0));
    if ($d === null) { return $e; }
    $id = (int) $d['invoice']['id'];
    $r = btqMagasin('POST', '/panel/royalties/invoices/' . $id . '/reconcile', ['checkout_session_id' => null]);
    if (!btqOk($r) && !in_array((int) ($r['code'] ?? 0), [404, 409], true)) { return btqEchec($r ?? ['code' => 0], 'le paiement', 'les redevances'); }
    [$d2, $e2] = redRelire($id);
    if ($d2 === null) { return $e2; }
    $fiche = redFicheDe($d2);
    $paye = $fiche['facture']['paiement'] === 'paid' || $fiche['facture']['statut'] === 'paid';
    return ['ok' => true, 'texte' => $paye ? 'Paiement reçu : la facture est payée.' : ($fiche['facture']['paiement'] === 'pending' ? 'Le paiement est en cours de traitement chez Stripe ; vérifiez dans un moment.' : 'Aucun paiement reçu pour cette facture.')] + $fiche;
}

/* ── Le routeur ─────────────────────────────────────────────────────────────────────────────── */

function redRoute(string $method, string $path): ?array
{
    if (!str_starts_with($path, '/dashboard/redevances/')) { return null; }
    if (!class_exists('PanelApi') || !PanelApi::configured()) { http_response_code(503); return ['ok' => false, 'error' => 'TF Buddy n’est pas configuré au cockpit']; }
    $inconnue = static function (): array { http_response_code(404); return ['error' => 'route inconnue']; };
    if ($method === 'GET') {
        $shop = achShop();
        if ($shop <= 0) { return achMauvaisShop(); }
        return match ($path) {
            '/dashboard/redevances/liste' => ep_redevances_liste($shop),
            '/dashboard/redevances/fiche' => ep_redevances_fiche($shop),
            '/dashboard/redevances/pdf' => (static function () use ($shop): array { ep_redevances_pdf($shop); return []; })(),
            default => $inconnue(),
        };
    }
    if ($method === 'POST') {
        $b = body();
        $shop = achShop($b);
        if ($shop <= 0) { return achMauvaisShop(); }
        return match ($path) {
            '/dashboard/redevances/payer' => wr_redevances_payer($b, $shop),
            '/dashboard/redevances/verifier' => wr_redevances_verifier($b, $shop),
            default => $inconnue(),
        };
    }
    return $inconnue();
}
