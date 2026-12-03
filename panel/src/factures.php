<?php
declare(strict_types=1);

require_once __DIR__ . '/doc_magasin.php';

/**
 * Dashboard magasin › FACTURES (03/12/2026, module 3 du transfert de TF Buddy ; Sam : « fais tout ») : une entrée du
 * groupe Les chiffres, après Caisse, en cinq onglets repris du menu Finances du panel TF Buddy — À facturer (les tickets
 * marqués « facture requise », par client), Paiements différés (les tickets non payés à la caisse d'un client B2B qui y a
 * droit), Émises (les factures, payées ou non, leur PDF, l'e-mail, le paiement, la note de crédit, les relances),
 * Documents (le récapitulatif du mois) et Peppol (l'envoi électronique aux entreprises). Tout est lu et écrit dans
 * TF Buddy, rien n'est gardé ici.
 *
 * Décidé le 03/12/2026 (« fais tout » : les réponses recommandées, sans attente) : (1) la facture s'établit au dashboard,
 * client par client, ses tickets cochés ; un ticket hors du mois de la facture demande une confirmation, comme dans le
 * panel ; (2) le paiement différé s'établit de même, avec son délai (celui du client, sinon 14 jours), la remise
 * personnelle du client et le bon de commande commun ; la remise ligne par ligne reste au panel TF Buddy ; (3) la note
 * de crédit ne fait que réduire (une quantité, de 0 à ce qui a été facturé), avec un motif obligatoire ; (4) le rail
 * compte en bordeaux les clients à facturer ; (5) rien au téléphone.
 *
 * Les routes et les champs sont ceux que le panel TF Buddy appelle (dépôt ThaiZu/tfb-panel : repositories/
 * InvoiceRepository.php, TransactionRepository.php, EmailRepository.php ; views/document/invoice/generated.twig,
 * credit_note_creator.twig, views/document/invoice.view.php et deferral.view.php), confirmés par la spécification
 * test.tfbuddy.com/docs/openapi.json. Le compte du magasin d'abord (achTf, panel/src/achats.php). Toute écriture exige
 * ce compte : TF Buddy inscrit la facture, l'e-mail, la relance au nom de la personne connectée (`id_owner` de son jeton).
 *
 *   GET  /dashboard/factures/a-facturer?shop=&type=facture|differe   les clients qui ont des tickets à facturer
 *   GET  /dashboard/factures/tickets?shop=&client=&type=             les tickets d'un client, à facturer
 *   GET  /dashboard/factures/emises?shop=&periode=AAAA-MM|AAAA        les factures d'un mois ou d'une année
 *   GET  /dashboard/factures/facture?shop=&id=                        une facture : ses lignes, ses tickets, ses corrections
 *   GET  /dashboard/factures/avoir?shop=&id=                          les lignes d'une facture, pour une note de crédit
 *   GET  /dashboard/factures/impayees?shop=&client=                   les factures non payées d'un client (relance) ;
 *        `resume` : échues et à échoir, à part (facImpayesResume). La fiche d'une entreprise (Clients, clients_panel.php)
 *        lit les mêmes, par les mêmes fonctions (audit des doublons du 03/12/2026, doublon 8)
 *   GET  /dashboard/factures/compte?shop=                             le nombre de clients à facturer, pour le rail
 *   GET  /dashboard/factures/document?shop=&type=facture|correction|recap&id=&lang=&periode=   la pièce, au gabarit des documents
 *   POST /dashboard/factures/{etablir|payee|email|peppol|avoir|relance}
 */

const FAC_LANGUES = ['fr', 'nl', 'en'];
/** Le délai d'un paiement différé, en jours : celui du client, sinon 14 (comme le panel). */
const FAC_DELAI = 14;
const FAC_DELAI_MAX = 120;
/** Les refus nommés de TF Buddy sur les factures : dits au magasin. */
const FAC_ERREURS = [
    'TRANSACTIONS_ALREADY_INVOICED' => 'un des tickets est déjà facturé',
    'TRANSACTION_ALREADY_INVOICED' => 'un des tickets est déjà facturé',
    'INVOICE_ALREADY_PAID' => 'cette facture est déjà payée',
    'CLIENT_NOT_FOUND' => 'ce client n’est plus dans TF Buddy',
    'CLIENT_NOT_B2B' => 'ce client n’est pas une entreprise',
    'PEPPOL_PARTICIPANT_NOT_FOUND' => 'l’entreprise n’est pas inscrite sur Peppol',
    'PEPPOL_ALREADY_SENT' => 'ce document est déjà envoyé par Peppol',
    'CLIENT_EMAIL_MISSING' => 'le client n’a pas d’adresse e-mail',
];

/* ── Les formes ─────────────────────────────────────────────────────────────────────────────────────────────────── */

/** Un client à facturer (`/shops/{s}/clients/invoice-pending`, `deferral-pending`). */
function facClient(array $c): array
{
    $nom = pclTexte($c['company_name'] ?? '') ?: trim(pclTexte($c['name'] ?? '') . ' ' . pclTexte($c['surname'] ?? ''));
    $delai = is_numeric($c['payment_terms'] ?? null) && (int) $c['payment_terms'] > 0 ? (int) $c['payment_terms'] : null;
    return ['id' => (int) ($c['id'] ?? 0), 'nom' => $nom !== '' ? $nom : 'client n° ' . (int) ($c['id'] ?? 0), 'tva' => pclTexte($c['tax_number'] ?? '') ?: null,
        'ville' => pclTexte($c['city'] ?? '') ?: null, 'delai' => $delai, 'remisePerso' => round((float) ($c['personal_discount_percent'] ?? 0), 2),
        'differe' => !empty($c['can_deferral']), 'peppol' => pclTexte($c['peppol_identifier'] ?? '') !== '', 'email' => pclTexte($c['email'] ?? '') !== ''];
}

/** Un ticket à facturer (`…/transactions/invoice-pending`, `deferral-pending`). */
function facTicket(array $t): array
{
    $ts = pclTexte($t['insert_timestamp'] ?? $t['insert_time'] ?? '');
    $remise = 0.0;
    foreach ((array) ($t['products'] ?? []) as $p) { if (is_array($p)) { $remise += (float) ($p['item_discount_value'] ?? 0) + (float) ($p['personal_discount_value'] ?? 0); } }
    return ['id' => (int) ($t['id'] ?? 0), 'cle' => pclTexte($t['ticket_key'] ?? ''), 'jour' => caiJour($ts), 'h' => caiHeure($ts),
        'total' => round((float) ($t['total_gross_amount_after_discount'] ?? 0), 2), 'remise' => round($remise, 2),
        'webshop' => !empty($t['webshop_invoice_request']), 'commande' => !empty($t['order_transaction']),
        'po' => pclTexte($t['po_hash'] ?? $t['order_ref'] ?? '') ?: null, 'remarque' => pclTexte($t['remark'] ?? '') ?: null];
}

/** Une facture (`/shops/{s}/invoices`, `/invoices/{id}`). $noms : [id_client => nom] pour une liste qui ne le porte pas. */
function facFacture(array $f, array $noms = [], ?string $aujourdhui = null): array
{
    $aujourdhui = $aujourdhui ?? date('Y-m-d');
    $payee = (int) ($f['was_paid'] ?? 0) === 1; // absent : non payée (le panel le croit payé, c'est plus prudent ainsi)
    $ech = caiJour($f['due_date'] ?? '') ?: null;
    $b2b = !empty($f['is_b2b_client']) || pclTexte($f['consignee_tax_number'] ?? '') !== '';
    $statutP = strtoupper(pclTexte($f['peppol_status'] ?? ''));
    $erreurP = pclTexte($f['peppol_error'] ?? '') ?: null;
    $peppol = (int) ($f['was_sent_peppol'] ?? 0) === 1 && $erreurP === null ? 'envoyee' : ($erreurP !== null || in_array($statutP, ['ERROR', 'FAILED', 'REJECTED'], true) ? 'erreur' : ($b2b ? 'non' : null));
    $idc = (int) ($f['id_client'] ?? 0);
    $nom = pclTexte($f['consignee_name'] ?? '') ?: ($noms[$idc] ?? ($idc > 0 ? 'client n° ' . $idc : '—'));
    $C = [];
    foreach ((array) ($f['corrections'] ?? []) as $c) {
        if (!is_array($c)) { continue; }
        // L'état Peppol d'une note de crédit se lit comme celui d'une facture : un refus se dit, avec sa raison (audit des envois, 03/12/2026).
        $eC = pclTexte($c['peppol_error'] ?? '') ?: null; $sC = strtoupper(pclTexte($c['peppol_status'] ?? ''));
        $C[] = ['id' => (int) ($c['id'] ?? 0), 'numero' => pclTexte($c['correction_number'] ?? $c['invoice_number'] ?? $c['document_number'] ?? ''),
            'date' => caiJour($c['invoiced_date'] ?? '') ?: null, 'montant' => round((float) ($c['total_gross'] ?? $c['invoice_value'] ?? 0), 2),
            'peppol' => (int) ($c['was_sent_peppol'] ?? 0) === 1 && $eC === null ? 'envoyee' : ($eC !== null || in_array($sC, ['ERROR', 'FAILED', 'REJECTED'], true) ? 'erreur' : ($b2b ? 'non' : null)),
            'peppolErreur' => $eC];
    }
    return ['id' => (int) ($f['id'] ?? 0), 'numero' => pclTexte($f['invoice_number'] ?? $f['document_number'] ?? '') ?: ('n° ' . (int) ($f['id'] ?? 0)),
        'client' => ['id' => $idc, 'nom' => $nom, 'tva' => pclTexte($f['consignee_tax_number'] ?? '') ?: null], 'b2b' => $b2b,
        'date' => caiJour($f['invoiced_date'] ?? '') ?: null, 'echeance' => $ech, 'differee' => (int) ($f['deferral_invoice'] ?? 0) === 1,
        'montant' => round((float) ($f['invoice_value_after_corrections'] ?? $f['invoice_value'] ?? $f['total_gross'] ?? 0), 2),
        'avant' => round((float) ($f['invoice_value'] ?? $f['total_gross'] ?? 0), 2),
        'ht' => isset($f['total_net']) ? round((float) $f['total_net'], 2) : null, 'tva' => isset($f['total_tax']) ? round((float) $f['total_tax'], 2) : null,
        'payee' => $payee, 'payeeLe' => caiJour($f['date_of_payment'] ?? '') ?: null,
        'retard' => !$payee && $ech !== null && $ech < $aujourdhui, 'peppol' => $peppol, 'peppolErreur' => $erreurP,
        'emailLe' => caiJour($f['date_last_emailed'] ?? '') ?: null, 'reference' => pclTexte($f['reference_comment'] ?? '') ?: null, 'corrections' => $C];
}

/** Le résumé des factures d'une période. */
function facResume(array $F): array
{
    $r = ['n' => count($F), 'total' => 0.0, 'payees' => 0, 'aPayer' => 0, 'montantAPayer' => 0.0, 'enRetard' => 0, 'montantEnRetard' => 0.0, 'differees' => 0, 'peppolNon' => 0, 'peppolErreur' => 0];
    foreach ($F as $f) {
        $r['total'] += $f['montant'];
        if ($f['payee']) { $r['payees']++; } else { $r['aPayer']++; $r['montantAPayer'] += $f['montant']; }
        if ($f['retard']) { $r['enRetard']++; $r['montantEnRetard'] += $f['montant']; }
        if ($f['differee']) { $r['differees']++; }
        if ($f['peppol'] === 'non') { $r['peppolNon']++; }
        if ($f['peppol'] === 'erreur') { $r['peppolErreur']++; }
    }
    foreach (['total', 'montantAPayer', 'montantEnRetard'] as $k) { $r[$k] = round($r[$k], 2); }
    return $r;
}

/** Une période : AAAA-MM (un mois) ou AAAA (une année) → [valeur, du, au] ; par défaut le mois en cours. */
function facPeriode($v, string $aujourdhui): array
{
    $v = trim((string) $v);
    if (preg_match('/^(\d{4})$/', $v, $m) && (int) $m[1] >= 2020 && (int) $m[1] <= (int) substr($aujourdhui, 0, 4)) { return [$v, $v . '-01-01', $v . '-12-31']; }
    [$mois, $du, $au] = caiMois($v, $aujourdhui);
    return [$mois, $du, $au];
}

/** Le mois d'une facture et ceux de ses tickets : les tickets d'un autre mois (le panel demande alors confirmation). */
function facHorsMois(array $tickets, string $date): array
{
    return array_values(array_filter($tickets, static fn ($t) => $t['jour'] !== '' && substr($t['jour'], 0, 7) !== substr($date, 0, 7)));
}

/** La date proposée : celle du dernier ticket choisi s'ils sont tous du même mois, sinon aujourd'hui. */
function facDatePropose(array $tickets, string $aujourdhui): string
{
    $j = array_values(array_filter(array_column($tickets, 'jour')));
    if ($j === []) { return $aujourdhui; }
    sort($j);
    return substr($j[0], 0, 7) === substr(end($j), 0, 7) ? min(end($j), $aujourdhui) : $aujourdhui;
}

/**
 * Le bon de commande commun d'un paiement différé : [po | null, erreur | null]. Les tickets choisis portent tous le même
 * bon, ou aucun (comme le panel, qui grise les autres).
 */
function facPo(array $tickets): array
{
    $P = array_values(array_unique(array_map(static fn ($t) => (string) ($t['po'] ?? ''), $tickets)));
    if (count($P) > 1) { return [null, 'les tickets choisis portent des bons de commande différents : un bon par facture']; }
    return [$P === [] || $P[0] === '' ? null : $P[0], null];
}

/** Les lignes d'une facture, pour une note de crédit (`/invoices/{id}?target=credit_note`). */
function facLignesAvoir(array $base): array
{
    $L = [];
    foreach ((array) ($base['lines'] ?? []) as $l) {
        if (!is_array($l)) { continue; }
        $q = round((float) ($l['quantity'] ?? 0), 3); $pu = round((float) ($l['unit_gross_price'] ?? 0), 2);
        $brut = round((float) ($l['gross'] ?? $pu * $q), 2);
        $nom = pclTexte($l['product_name'] ?? '');
        $por = pclTexte($l['product_portion_label'] ?? '');
        $L[] = ['cle' => pclTexte($l['group_key'] ?? ''), 'idProduit' => (int) ($l['id_product'] ?? 0), 'nom' => $nom . ($por !== '' ? ' · ' . $por : ''), 'nomTfb' => $nom,
            'pu' => $pu, 'q' => $q, 'tva' => (int) round((float) ($l['vat_rate'] ?? 6)), 'remise' => max(0.0, round($pu * $q - $brut, 2)), 'total' => $brut];
    }
    return $L;
}

/**
 * Les lignes voulues d'une note de crédit (`desired_lines` : l'état final complet de la facture ; une ligne retirée en est
 * absente) : [lignes, erreur | null, montant de la note]. $choix : [group_key => nouvelle quantité], de 0 à la quantité
 * facturée ; la remise suit la quantité.
 */
function facAvoirLignes(array $L, array $choix): array
{
    $out = []; $change = false; $avant = 0.0; $apres = 0.0;
    foreach ($L as $l) {
        $avant += $l['total'];
        $q = $l['q'];
        if (array_key_exists($l['cle'], $choix)) {
            $v = $choix[$l['cle']];
            if (!is_numeric($v) || (float) $v < 0) { return [[], 'une quantité est mal écrite', 0.0]; }
            $v = round((float) $v, 3);
            if ($v > $l['q'] + 1e-9) { return [[], $l['nom'] . ' : une note de crédit ne facture pas plus que la facture (' . rtrim(rtrim(number_format($l['q'], 3, '.', ''), '0'), '.') . ' au plus)', 0.0]; }
            if (abs($v - $l['q']) > 1e-9) { $change = true; }
            $q = $v;
        }
        if ($q <= 0) { continue; }
        $remise = $l['q'] > 0 ? round($l['remise'] * $q / $l['q'], 2) : 0.0;
        $tot = round($l['pu'] * $q - $remise, 2);
        $apres += $tot;
        $out[] = ['group_key' => $l['cle'], 'id_product' => $l['idProduit'], 'product_name' => $l['nomTfb'], 'unit_gross_price' => $l['pu'],
            'quantity' => $q, 'item_tax_perc' => $l['tva'], 'item_discount_value' => $remise, 'total_gross_value_after_discount' => $tot];
    }
    foreach (array_keys($choix) as $k) { if (!in_array((string) $k, array_column($L, 'cle'), true)) { return [[], 'une ligne n’est pas de cette facture', 0.0]; } }
    if (!$change) { return [[], 'rien ne change : choisissez ce que la note de crédit retire', 0.0]; }
    return [$out, null, round($avant - $apres, 2)];
}

/* ── Les lectures ───────────────────────────────────────────────────────────────────────────────────────────────── */

/** Les clients à facturer : [liste | null, réponse]. */
function facClientsEnAttente(int $shop, string $type): array
{
    [$d, $r] = achLire('/shops/' . $shop . '/clients/' . ($type === 'differe' ? 'deferral' : 'invoice') . '-pending', 25);
    if ($d === null) { return [null, $r]; }
    $C = array_values(array_filter(array_map('facClient', achListe($d)), static fn ($c) => $c['id'] > 0));
    usort($C, static fn ($a, $b) => strcoll(mb_strtolower($a['nom']), mb_strtolower($b['nom'])));
    return [$C, $r];
}

/** Les tickets d'un client à facturer : [liste | null, réponse]. */
function facTicketsEnAttente(int $shop, int $client, string $type): array
{
    [$d, $r] = achLire('/shops/' . $shop . '/clients/' . $client . '/transactions/' . ($type === 'differe' ? 'deferral' : 'invoice') . '-pending' . ($type === 'differe' ? '?include=products' : ''), 25);
    if ($d === null) { return [null, $r]; }
    $T = array_values(array_filter(array_map('facTicket', achListe($d)), static fn ($t) => $t['id'] > 0));
    usort($T, static fn ($a, $b) => [$a['jour'], $a['h'], $a['id']] <=> [$b['jour'], $b['h'], $b['id']]);
    return [$T, $r];
}

function facType(): string { return ($_GET['type'] ?? '') === 'differe' ? 'differe' : 'facture'; }

/** GET /dashboard/factures/a-facturer?type= — les clients, chacun avec ses tickets en attente (nombre, montant). */
function ep_factures_a_facturer(int $shop): array
{
    $type = facType();
    [$C, $r] = facClientsEnAttente($shop, $type);
    if ($C === null) { return achIllisible($r, $type === 'differe' ? 'les paiements différés' : 'les clients à facturer'); }
    $C = array_slice($C, 0, 60);
    $ch = [];
    foreach ($C as $c) { $ch[$c['id']] = '/shops/' . $shop . '/clients/' . $c['id'] . '/transactions/' . ($type === 'differe' ? 'deferral' : 'invoice') . '-pending'; }
    $D = achParallele($ch, 25);
    $total = 0.0; $n = 0;
    foreach ($C as &$c) {
        $T = $D[$c['id']] === null ? null : array_map('facTicket', achListe($D[$c['id']]));
        $c['tickets'] = $T === null ? null : count($T);
        $c['montant'] = $T === null ? null : round(array_sum(array_column($T, 'total')), 2);
        $c['depuis'] = $T ? min(array_filter(array_column($T, 'jour')) ?: ['']) : null;
        if ($T !== null) { $n += count($T); $total += $c['montant']; }
    }
    unset($c);
    $C = array_values(array_filter($C, static fn ($c) => $c['tickets'] !== 0));
    return ['ok' => true, 'type' => $type, 'clients' => $C, 'resume' => ['clients' => count($C), 'tickets' => $n, 'montant' => round($total, 2)], 'magasin' => caiMagasin()];
}

/** GET /dashboard/factures/tickets?client=&type= — les tickets d'un client à facturer, la date proposée. */
function ep_factures_tickets(int $shop): array
{
    $type = facType(); $cl = (int) ($_GET['client'] ?? 0);
    if ($cl <= 0) { http_response_code(400); return ['error' => 'client manquant']; }
    [$C, $r] = facClientsEnAttente($shop, $type);
    if ($C === null) { return achIllisible($r, 'les clients à facturer'); }
    $client = null;
    foreach ($C as $c) { if ($c['id'] === $cl) { $client = $c; } }
    if ($client === null) { return ['ok' => true, 'client' => null, 'tickets' => [], 'date' => date('Y-m-d')]; }
    [$T, $r] = facTicketsEnAttente($shop, $cl, $type);
    if ($T === null) { return achIllisible($r, 'les tickets de ce client'); }
    $sansWeb = array_values(array_filter($T, static fn ($t) => !$t['webshop']));
    return ['ok' => true, 'type' => $type, 'client' => $client, 'tickets' => $T, 'date' => facDatePropose($sansWeb ?: $T, date('Y-m-d')),
        'delai' => $client['delai'] ?? FAC_DELAI, 'magasin' => caiMagasin()];
}

/** Les noms des clients du magasin, pour une liste de factures qui ne porte que leur numéro. */
function facNoms(int $shop): array
{
    $N = [];
    foreach (['b2b', 'b2c'] as $t) {
        foreach ((pclListe($shop, $t) ?? []) as $id => $c) {
            $N[(int) $id] = is_array($c) ? (pclTexte($c['company_name'] ?? '') ?: trim(pclTexte($c['name'] ?? '') . ' ' . pclTexte($c['surname'] ?? ''))) : '';
        }
    }
    return array_filter($N);
}

/** Les factures d'une période : [liste | null, réponse]. */
function facFacturesDe(int $shop, string $periode): array
{
    [$d, $r] = achLire('/shops/' . $shop . '/invoices?date=' . $periode, 40);
    if ($d === null) { return [null, $r]; }
    $L = array_values(array_filter(achListe($d), static fn ($f) => achAMoi($f, $shop) && (int) ($f['id'] ?? 0) > 0));
    $sansNom = array_filter($L, static fn ($f) => pclTexte($f['consignee_name'] ?? '') === '');
    $noms = $sansNom !== [] ? facNoms($shop) : [];
    $F = array_map(static fn ($f) => facFacture($f, $noms), $L);
    usort($F, static fn ($a, $b) => [$b['date'], $b['id']] <=> [$a['date'], $a['id']]);
    return [$F, $r];
}

/** GET /dashboard/factures/emises?periode= — les factures d'un mois ou d'une année. */
function ep_factures_emises(int $shop): array
{
    [$p] = facPeriode($_GET['periode'] ?? '', date('Y-m-d'));
    [$F, $r] = facFacturesDe($shop, $p);
    if ($F === null) { return achIllisible($r, 'les factures'); }
    return ['ok' => true, 'periode' => $p, 'factures' => $F, 'resume' => facResume($F), 'magasin' => caiMagasin()];
}

/** Une facture du magasin : [objet brut | null, réponse]. */
function facFactureBrute(int $shop, int $id, string $requete = ''): array
{
    [$d, $r] = achLire('/invoices/' . $id . $requete, 25);
    $o = achObjet($d);
    if ($o !== null && is_array($o['invoice'] ?? null)) { $o = $o['invoice'] + ['after_corrections' => $o['after_corrections'] ?? null, 'corrections' => $o['corrections'] ?? ($o['invoice']['corrections'] ?? [])]; }
    return [$o !== null && achAMoi($o, $shop) ? $o : null, $r + ['autre' => $o !== null && !achAMoi($o, $shop)]];
}

/** GET /dashboard/factures/facture?id= — une facture, ses lignes (après corrections), ses tickets, ses corrections. */
function ep_factures_facture(int $shop): array
{
    $id = (int) ($_GET['id'] ?? 0);
    if ($id <= 0) { http_response_code(400); return ['error' => 'facture manquante']; }
    [$o, $r] = facFactureBrute($shop, $id, '?include=products&with_corrections=1');
    if ($o === null) { return !empty($r['autre']) ? caiPasAMoi('Cette facture n’est pas celle du magasin.') : achIllisible($r, 'cette facture'); }
    $f = facFacture($o);
    $G = is_array($o['after_corrections']['grouped_products'] ?? null) ? $o['after_corrections']['grouped_products'] : (array) ($o['grouped_products'] ?? $o['products'] ?? []);
    $lignes = [];
    foreach ($G as $p) {
        if (!is_array($p)) { continue; }
        $q = (float) ($p['quantity_after_corrections'] ?? $p['quantity'] ?? 0);
        $lignes[] = ['nom' => pclTexte($p['product_name'] ?? '') . (pclTexte($p['product_portion_label'] ?? '') !== '' ? ' · ' . pclTexte($p['product_portion_label']) : ''),
            'q' => round($q, 3), 'avant' => isset($p['quantity_original']) ? round((float) $p['quantity_original'], 3) : null, 'pu' => round((float) ($p['unit_gross_price'] ?? 0), 2),
            'tva' => (int) round((float) ($p['item_tax_perc'] ?? 0)), 'total' => round((float) ($p['total_gross_value_after_discount'] ?? 0), 2)];
    }
    [$d] = achLire('/invoices/' . $id . '/transactions', 20);
    $T = array_map(static function ($t) {
        $ts = pclTexte($t['insert_timestamp'] ?? $t['insert_time'] ?? '');
        return ['id' => (int) ($t['id'] ?? 0), 'cle' => pclTexte($t['ticket_key'] ?? ''), 'jour' => caiJour($ts), 'h' => caiHeure($ts),
            'total' => round((float) ($t['total_gross_amount_after_discount'] ?? 0), 2), 'remarque' => pclTexte($t['remark'] ?? '') ?: null];
    }, achListe($d));
    return ['ok' => true, 'facture' => $f, 'lignes' => $lignes, 'tickets' => $T, 'magasin' => caiMagasin()];
}

/** GET /dashboard/factures/avoir?id= — les lignes d'une facture, pour une note de crédit. */
function ep_factures_avoir(int $shop): array
{
    $id = (int) ($_GET['id'] ?? 0);
    if ($id <= 0) { http_response_code(400); return ['error' => 'facture manquante']; }
    [$o, $r] = facFactureBrute($shop, $id);
    if ($o === null) { return !empty($r['autre']) ? caiPasAMoi('Cette facture n’est pas celle du magasin.') : achIllisible($r, 'cette facture'); }
    [$d, $r] = achLire('/invoices/' . $id . '?target=credit_note', 25);
    $b = achObjet($d);
    if ($b === null) { return achIllisible($r, 'les lignes de cette facture'); }
    return ['ok' => true, 'facture' => facFacture($o), 'lignes' => facLignesAvoir($b), 'magasin' => caiMagasin()];
}

/** Les factures non payées d'un client du magasin : [liste | null, réponse]. */
function facImpayees(int $shop, int $client): array
{
    [$d, $r] = achLire('/shops/' . $shop . '/clients/' . $client . '/unpaid-invoices', 25);
    if ($d === null) { return [null, $r]; }
    $F = array_values(array_filter(array_map(static fn ($f) => facFacture($f), array_filter(achListe($d), static fn ($f) => achAMoi($f, $shop))), static fn ($f) => !$f['payee'] && $f['id'] > 0));
    usort($F, static fn ($a, $b) => [$a['echeance'] ?? $a['date'], $a['id']] <=> [$b['echeance'] ?? $b['date'], $b['id']]);
    return [$F, $r];
}

/**
 * Les impayés d'un client, comptés une seule fois pour Factures et pour la fiche Client (doublon 8, 03/12/2026) : le total,
 * l'échu (l'échéance est passée : `retard` de facFacture) et l'à échoir (échéance à venir ou sans échéance), à part.
 * Fonction pure.
 */
function facImpayesResume(array $F): array
{
    $r = ['n' => 0, 'montant' => 0.0, 'echu' => ['n' => 0, 'montant' => 0.0], 'aEchoir' => ['n' => 0, 'montant' => 0.0]];
    foreach ($F as $f) {
        if (!is_array($f) || !empty($f['payee'])) { continue; }
        $k = !empty($f['retard']) ? 'echu' : 'aEchoir';
        $m = (float) ($f['montant'] ?? 0);
        $r['n']++; $r['montant'] += $m; $r[$k]['n']++; $r[$k]['montant'] += $m;
    }
    $r['montant'] = round($r['montant'], 2);
    foreach (['echu', 'aEchoir'] as $k) { $r[$k]['montant'] = round($r[$k]['montant'], 2); }
    return $r;
}

/** GET /dashboard/factures/impayees?client= — les impayés d'un client : la relance, la vue d'un client, sa fiche. */
function ep_factures_impayees(int $shop): array
{
    $cl = (int) ($_GET['client'] ?? 0);
    if ($cl <= 0) { http_response_code(400); return ['error' => 'client manquant']; }
    [$F, $r] = facImpayees($shop, $cl);
    if ($F === null) { return achIllisible($r, 'les factures non payées de ce client'); }
    return ['ok' => true, 'client' => $cl, 'factures' => $F, 'resume' => facImpayesResume($F), 'magasin' => caiMagasin()];
}

/** GET /dashboard/factures/compte — le nombre de clients à facturer (factures et paiements différés), pour le rail. */
function ep_factures_compte(int $shop): array
{
    $D = achParallele(['f' => '/shops/' . $shop . '/clients/invoice-pending', 'd' => '/shops/' . $shop . '/clients/deferral-pending'], 15);
    if ($D['f'] === null && $D['d'] === null) { return ['ok' => true, 'aFacturer' => null]; }
    $ids = [];
    foreach (['f', 'd'] as $k) { foreach (achListe($D[$k]) as $c) { if ((int) ($c['id'] ?? 0) > 0) { $ids[(int) $c['id']] = true; } } }
    return ['ok' => true, 'aFacturer' => count($ids)];
}

/**
 * GET /dashboard/factures/document?type=facture|correction|recap&id=&lang=&periode= — la pièce au gabarit des documents
 * (version A, panel/src/doc_magasin.php) : une facture, une note de crédit (dans la langue choisie), le récapitulatif d'un
 * mois. Une pièce légale dont une mention obligatoire manque, ou dont les lignes ne retombent pas sur le total de TF Buddy
 * (à 2 cents près), n'est pas recomposée : son original TF Buddy est servi. `original=1` sert toujours l'original.
 */
function ep_factures_document(): void
{
    $json = static function (int $code, string $msg): void {
        http_response_code($code); header('Content-Type: application/json; charset=utf-8'); echo json_encode(['error' => $msg], JSON_UNESCAPED_UNICODE); exit;
    };
    $shop = achShop(); $id = (int) ($_GET['id'] ?? 0); $type = (string) ($_GET['type'] ?? '');
    $lang = in_array($_GET['lang'] ?? '', FAC_LANGUES, true) ? $_GET['lang'] : 'fr';
    $original = !empty($_GET['original']);
    if ($shop <= 0 || !in_array($type, ['facture', 'correction', 'recap'], true) || ($type !== 'recap' && $id <= 0)) { $json(400, 'document inconnu'); }
    if (!class_exists('PanelApi') || !PanelApi::configured()) { $json(503, 'TF Buddy n’est pas configuré au cockpit'); }
    @set_time_limit(90);
    if ($type === 'recap') {
        [$mois] = caiMois($_GET['periode'] ?? '', date('Y-m-d'));
        if ($original) { dmOriginal('/shops/' . $shop . '/invoices/summary?period=' . $mois, 'Factures_' . $mois); }
        [$F, $r] = facFacturesDe($shop, $mois);
        if ($F === null) { $json(!empty($r['refus']) ? 403 : 502, 'TF Buddy ne rend pas les factures de ce mois.'); }
        $m = dmMagasin($shop);
        $doc = facDocRecap($F, $m, $mois);
        dmSortie($doc['html'], dmFichier('Factures', dmCourt($m), $mois), $doc['pied'], 'fr', true);
    }
    // Une note de crédit se vérifie par sa facture (`facture`) : elle doit être de cette facture, et la facture du magasin.
    $idf = $type === 'facture' ? $id : (int) ($_GET['facture'] ?? 0);
    [$o, $r] = $idf > 0 ? facFactureBrute($shop, $idf, '?include=products&with_corrections=1') : [null, ['refus' => false]];
    if ($o === null) { $json(!empty($r['refus']) || !empty($r['autre']) ? 403 : 404, 'ce document n’est pas celui du magasin'); }
    $f = facFacture($o);
    if ($type === 'correction' && !in_array($id, array_column($f['corrections'], 'id'), true)) { $json(404, 'cette note de crédit n’est pas de cette facture'); }
    $num = $type === 'facture' ? $f['numero'] : (string) (array_values(array_filter($f['corrections'], static fn ($c) => $c['id'] === $id))[0]['numero'] ?? $id);
    $chemin = ($type === 'facture' ? '/invoices/' : '/corrections/') . $id . '/document?lang=' . $lang;
    $nom = dmFichier($type === 'facture' ? 'Facture' : 'Note-de-credit', $num);
    if ($original) { dmOriginal($chemin, $nom); }
    $m = dmMagasin($shop);
    $doc = $type === 'facture' ? facDocFacture($o, $m, $lang) : facDocAvoir($o, $id, $m, $lang);
    if ($doc === null) { dmOriginal($chemin, $nom); }
    dmSortie($doc['html'], $nom, $doc['pied'], $lang);
}

/** Les lignes groupées d'une facture brute : celles d'après corrections si TF Buddy les donne, sinon celles de la facture. */
function facDocGroupes(array $o): array
{
    $G = is_array($o['after_corrections']['grouped_products'] ?? null) ? $o['after_corrections']['grouped_products'] : (array) ($o['grouped_products'] ?? $o['products'] ?? []);
    return array_values(array_filter($G, 'is_array'));
}

/**
 * Les lignes de la facture telle qu'elle a été émise (avant ses notes de crédit) : [[nom, q, pu, tva, total], …]. Une ligne
 * corrigée reprend sa quantité d'origine ; son total suit (la remise est proportionnelle à la quantité).
 */
function facDocLignesEmises(array $o): array
{
    $L = [];
    foreach (facDocGroupes($o) as $p) {
        $qa = (float) ($p['quantity_after_corrections'] ?? $p['quantity'] ?? 0);
        $qo = isset($p['quantity_original']) ? (float) $p['quantity_original'] : (float) ($p['quantity'] ?? $qa);
        $pu = round((float) ($p['unit_gross_price'] ?? 0), 2);
        $ta = (float) ($p['total_gross_value_after_discount'] ?? $pu * $qa);
        if (abs($qo - $qa) < 1e-9) { $t = $ta; }
        elseif ($qa > 1e-9) { $t = $ta * $qo / $qa; }
        else { $t = $pu * $qo - (float) ($p['item_discount_value'] ?? 0); }
        $por = pclTexte($p['product_portion_label'] ?? '');
        $L[] = ['nom' => pclTexte($p['product_name'] ?? ''), 'portion' => $por, 'q' => round($qo, 3), 'qa' => round($qa, 3), 'pu' => $pu,
            'tva' => round((float) ($p['item_tax_perc'] ?? 0), 2), 'total' => round($t, 2), 'totalApres' => round($ta, 2)];
    }
    return $L;
}

/** La TVA par taux, depuis des montants TTC : [taux => [base HT, TVA]], en ordre croissant. */
function facDocTvaParTaux(array $L, string $cle = 'total'): array
{
    $V = [];
    foreach ($L as $l) {
        $k = (string) $l['tva'];
        $V[$k] = ($V[$k] ?? 0.0) + $l[$cle];
    }
    ksort($V, SORT_NUMERIC);
    $out = [];
    foreach ($V as $taux => $ttc) { $ht = round($ttc / (1 + (float) $taux / 100), 2); $out[$taux] = [$ht, round($ttc - $ht, 2)]; }
    return $out;
}

/** Le client d'une facture : nom, adresse (deux lignes), TVA. */
function facDocClient(array $o, string $lang): string
{
    $T = dmT($lang);
    $tva = pclTexte($o['consignee_tax_number'] ?? '');
    return dmPartie($T['client'], pclTexte($o['consignee_name'] ?? ''), [pclTexte($o['consignee_address_1'] ?? ''), pclTexte($o['consignee_address_2'] ?? ''),
        $tva !== '' ? $T['tvaNo'] . ' ' . $tva : '']);
}

/** Les mentions sans lesquelles une pièce n'est pas recomposée : l'émetteur (nom, adresse, TVA), le client, le numéro. */
function facDocComplet(array $m, array $o): bool
{
    return ($m['raison'] ?? '') !== '' && (($m['adresse'] ?? '') !== '' || ($m['cpVille'] ?? '') !== '') && ($m['tva'] ?? '') !== ''
        && pclTexte($o['consignee_name'] ?? '') !== '' && pclTexte($o['invoice_number'] ?? $o['document_number'] ?? '') !== '';
}

/** Le tableau des lignes d'une pièce : désignation, qté, PU TTC, TVA, total TTC. */
function facDocTable(array $L, string $lang, string $cleQ = 'q', string $cleT = 'total'): string
{
    $T = dmT($lang);
    $R = [];
    foreach ($L as $l) {
        $R[] = [['t' => $l['nom'], 's' => $l['portion'] ?? ''], dmQ($l[$cleQ]), dmEur($l['pu']), dmPct($l['tva'], abs($l['tva'] - round($l['tva'])) < 1e-9 ? 0 : 1), dmEur($l[$cleT])];
    }
    return dmTable([[$T['designation'], '', null], [$T['qte'], 'num', 16], [$T['pu'], 'num', 24], [$T['tva'], 'num', 14], [$T['total'], 'num', 26]], $R, $T['aucun']);
}

/** Les lignes de totaux : HT, TVA par taux, puis la ligne due. */
function facDocTotaux(array $parTaux, float $ttc, string $libDu, string $lang): array
{
    $T = dmT($lang);
    $ht = array_sum(array_column($parTaux, 0));
    $X = [[$T['totalHt'], dmEur($ht)]];
    foreach ($parTaux as $taux => [, $tva]) { $X[] = [$T['tva'] . ' ' . dmPct((float) $taux, abs((float) $taux - round((float) $taux)) < 1e-9 ? 0 : 1), dmEur($tva)]; }
    $X[] = [$libDu, dmEur($ttc), true];
    return $X;
}

/**
 * Une facture (A4, version A) : [html, pied] ; null si une mention obligatoire manque ou si les lignes ne retombent pas
 * sur la valeur de la facture (à 2 cents près) — l'original TF Buddy est alors servi.
 */
function facDocFacture(array $o, array $m, string $lang): ?array
{
    $T = dmT($lang);
    $L = facDocLignesEmises($o);
    $valeur = round((float) ($o['invoice_value'] ?? $o['total_gross'] ?? 0), 2);
    if (!facDocComplet($m, $o) || $L === [] || abs(array_sum(array_column($L, 'total')) - $valeur) > 0.02) { return null; }
    $num = pclTexte($o['invoice_number'] ?? $o['document_number'] ?? '');
    $date = dmDate($o['invoiced_date'] ?? null); $ech = dmDate($o['due_date'] ?? null);
    $payee = (int) ($o['was_paid'] ?? 0) === 1;
    $ref = pclTexte($o['reference_comment'] ?? '');
    $parTaux = facDocTvaParTaux($L);
    $corps = dmParties(dmEmetteur($m, $lang), facDocClient($o, $lang))
        . dmRefs([[$T['facture'], $num], [$T['date'], $date], [$T['echeance'], $ech], [$T['reference'], $ref]])
        . facDocTable($L, $lang)
        . dmTotaux(facDocTotaux($parTaux, $valeur, $payee ? $T['totalTtc'] : $T['aPayer'], $lang));
    $comm = pclTexte($o['payment_reference'] ?? $o['structured_communication'] ?? '') ?: $num;
    $corps .= $payee
        ? dmEncadre($T['paiement'], [[$T['payee'], dmDate($o['date_of_payment'] ?? null) ?: '✓']])
        : dmEncadre($T['paiement'], [[$T['iban'], $m['iban'] ?? ''], [$T['bic'], $m['bic'] ?? ''], [$T['communication'], $comm], [$T['echeance'], $ech]]);
    $C = array_filter((array) ($o['corrections'] ?? []), 'is_array');
    if ($C !== []) {
        $n = array_map(static fn ($c) => pclTexte($c['correction_number'] ?? $c['invoice_number'] ?? $c['document_number'] ?? ''), $C);
        $corps .= dmNote($T['note'] . ' : ' . implode(', ', array_filter($n)) . '.');
    }
    $pied = dmPied($m, $T['facture'] . ' ' . $num, $lang);
    return ['html' => dmDoc(['lang' => $lang, 'type' => $T['facture'], 'refs' => $num, 'corps' => $corps, 'pied' => $pied, 'titre' => $T['facture'] . ' ' . $num]), 'pied' => $pied];
}

/**
 * Une note de crédit (A4, version A) : ses lignes sont les quantités retirées de la facture. Composée seulement quand la
 * facture n'en porte qu'une (les lignes d'après corrections ne disent pas quelle note a retiré quoi) et que les lignes
 * retirées retombent sur son montant (à 2 cents près) ; sinon null, l'original TF Buddy est servi.
 */
function facDocAvoir(array $o, int $idc, array $m, string $lang): ?array
{
    $T = dmT($lang);
    $C = array_values(array_filter((array) ($o['corrections'] ?? []), 'is_array'));
    if (count($C) !== 1 || (int) ($C[0]['id'] ?? 0) !== $idc || !facDocComplet($m, $o)) { return null; }
    $c = $C[0];
    $montant = round(abs((float) ($c['total_gross'] ?? $c['invoice_value'] ?? 0)), 2);
    $L = [];
    foreach (facDocLignesEmises($o) as $l) {
        $dq = round($l['q'] - $l['qa'], 3);
        if ($dq <= 0) { continue; }
        $L[] = $l + ['dq' => $dq, 'dt' => round($l['total'] - $l['totalApres'], 2)];
    }
    if ($L === [] || $montant <= 0 || abs(array_sum(array_column($L, 'dt')) - $montant) > 0.02) { return null; }
    $num = pclTexte($c['correction_number'] ?? $c['invoice_number'] ?? $c['document_number'] ?? '');
    if ($num === '') { return null; }
    $numF = pclTexte($o['invoice_number'] ?? '');
    $motif = pclTexte($c['reason'] ?? $c['correction_reason'] ?? $c['comment'] ?? '');
    $parTaux = facDocTvaParTaux($L, 'dt');
    $corps = dmParties(dmEmetteur($m, $lang), facDocClient($o, $lang))
        . dmRefs([[$T['note'], $num], [$T['date'], dmDate($c['invoiced_date'] ?? null)], [$T['facture'], $numF], [$T['date'] . ' ' . mb_strtolower($T['facture']), dmDate($o['invoiced_date'] ?? null)]])
        . facDocTable($L, $lang, 'dq', 'dt')
        . dmTotaux(facDocTotaux($parTaux, $montant, $T['total'] . ' ' . $T['aDeduire'], $lang));
    if ($motif !== '') { $corps .= dmEncadre($T['note'], [[$T['reference'], $motif]]); }
    $corps .= dmNote($T['note'] . ' ' . $T['surFacture'] . ' ' . $numF . ' : ' . $T['aDeduire'] . ', ' . dmEur($montant) . '.');
    $pied = dmPied($m, $T['note'] . ' ' . $num, $lang);
    return ['html' => dmDoc(['lang' => $lang, 'type' => $T['note'], 'refs' => $num . ' · ' . $T['surFacture'] . ' ' . $numF, 'corps' => $corps, 'pied' => $pied,
        'titre' => $T['note'] . ' ' . $num]), 'pied' => $pied];
}

/** Le récapitulatif d'un mois (A4 paysage) : chaque facture, ses montants, son état ; les notes de crédit dessous. */
function facDocRecap(array $F, array $m, string $mois): array
{
    usort($F, static fn ($a, $b) => [$a['date'], $a['numero']] <=> [$b['date'], $b['numero']]);
    $R = []; $ht = 0.0; $tva = 0.0; $ttc = 0.0; $apres = 0.0; $NC = [];
    foreach ($F as $f) {
        $etat = $f['payee'] ? ['t' => 'payée', 's' => $f['payeeLe'] ? dmDate($f['payeeLe']) : '', 'c' => 'ok']
            : ($f['retard'] ? ['t' => 'en retard', 's' => $f['echeance'] ? 'échue le ' . dmDate($f['echeance']) : '', 'c' => 'ko']
            : ['t' => 'à payer', 's' => $f['echeance'] ? 'le ' . dmDate($f['echeance']) : '', 'c' => 'att']);
        $R[] = [$f['numero'], dmDate($f['date']), ['t' => $f['client']['nom'], 's' => $f['client']['tva'] ?? ''], $f['differee'] ? 'différé' : '',
            $f['ht'] !== null ? dmEur($f['ht']) : '—', $f['tva'] !== null ? dmEur($f['tva']) : '—', dmEur($f['avant']),
            $f['montant'] !== $f['avant'] ? dmEur($f['montant']) : '', $etat];
        $ht += (float) $f['ht']; $tva += (float) $f['tva']; $ttc += $f['avant']; $apres += $f['montant'];
        foreach ($f['corrections'] as $c) { $NC[] = [$c['numero'], $c['date'] ? dmDate($c['date']) : '', $f['numero'], $f['client']['nom'], dmEur(abs($c['montant']))]; }
    }
    if ($R !== []) { $R[] = ['total' => [count($F) . ' facture' . (count($F) > 1 ? 's' : ''), '', '', '', dmEur($ht), dmEur($tva), dmEur($ttc), $apres !== $ttc ? dmEur($apres) : '', '']]; }
    $r = facResume($F);
    $libMois = dmMois($mois);
    $corps = dmTuiles([['Factures', (string) $r['n']], ['Total TTC', dmEur($ttc), null, abs($apres - $ttc) > 0.004 ? dmEur($apres) . ' après NC' : ''], ['Payées', (string) $r['payees'], 'ok'],
            ['À payer', dmEur($r['montantAPayer']), null, $r['aPayer'] . ' facture' . ($r['aPayer'] > 1 ? 's' : '')],
            ['En retard', $r['enRetard'] > 0 ? dmEur($r['montantEnRetard']) : '0', $r['enRetard'] > 0 ? 'ko' : null]])
        . dmTable([['N°', '', 30], ['Date', '', 22], ['Client', '', null], ['', '', 16], ['HT', 'num', 24], ['TVA', 'num', 20], ['TTC', 'num', 24], ['Après NC', 'num', 24], ['État', '', 30]],
            $R, 'Aucune facture en ' . $libMois . '.');
    if ($NC !== []) {
        $corps .= dmTitre('Notes de crédit') . dmTable([['N°', '', 34], ['Date', '', 22], ['Facture', '', 34], ['Client', '', null], ['Montant', 'num', 28]], $NC);
    }
    $corps .= dmNote('Montants de TF Buddy, TVA comprise. « Après NC » : le montant de la facture après ses notes de crédit. État au ' . date('d/m/Y') . '.');
    $pied = dmPied($m, 'Factures de ' . $libMois, 'fr');
    return ['html' => dmDoc(['lang' => 'fr', 'type' => 'Factures du mois', 'refs' => ucfirst($libMois) . ' · ' . ($m['nom'] ?? ''), 'corps' => $corps, 'pied' => $pied,
        'titre' => 'Factures ' . $mois, 'paysage' => true]), 'pied' => $pied];
}

/* ── Les écritures ──────────────────────────────────────────────────────────────────────────────────────────────── */

function facEchec(array $r, string $quoi): array
{
    $c = $r['corps'] ?? null;
    $nom = is_array($c) ? strtoupper(pclTexte($c['description'] ?? $c['message'] ?? $c['code'] ?? '')) : '';
    if (empty($r['refus']) && isset(FAC_ERREURS[$nom])) {
        http_response_code(409);
        return ['error' => 'TF Buddy refuse ' . $quoi . ' : ' . FAC_ERREURS[$nom] . '.', 'relire' => true];
    }
    return achEchec($r, $quoi);
}

function facJournal(int $shop, string $msg): void
{
    if (function_exists('journalAdd')) { try { journalAdd('dashboard', 'factures', null, 'Magasin ' . $shop . ' : ' . $msg); } catch (Throwable $e) { /* le journal ne bloque pas */ } }
}

/** POST /dashboard/factures/{action}. */
function wr_factures(string $action): array
{
    $b = body();
    $shop = achShop($b);
    if ($shop <= 0) { return achMauvaisShop(); }
    // Le compte TF Buddy connecté doit être celui de ce magasin : TF Buddy ne compare pas toujours le magasin au jeton, et
    // un Peppol, un e-mail, une relance partiraient au nom d'un autre (audit des envois du 03/12/2026).
    $j = function_exists('tfbmJeton') ? tfbmJeton() : null;
    $c = $j !== null && function_exists('tfbmCharge') ? tfbmCharge($j) : null;
    $sj = null; foreach (['shop', 'id_shop', 'shop_id'] as $k) { if ($sj === null && is_array($c) && is_numeric($c[$k] ?? null)) { $sj = (int) $c[$k]; } }
    if ($sj !== null && $sj !== $shop) {
        http_response_code(403);
        return ['ok' => false, 'refus' => true, 'error' => 'Le compte TF Buddy connecté est celui d’un autre magasin : connectez celui de ce magasin.'];
    }
    $mal = static function (string $m): array { http_response_code(400); return ['error' => $m]; };
    $emp = achEmploye();
    @set_time_limit(90);
    $id = (int) ($b['id'] ?? 0);
    $auj = date('Y-m-d');
    switch ($action) {
        case 'etablir': {
            $type = ($b['type'] ?? '') === 'differe' ? 'differe' : 'facture';
            $cl = (int) ($b['client'] ?? 0);
            $choix = array_values(array_unique(array_filter(array_map('intval', is_array($b['tickets'] ?? null) ? $b['tickets'] : []), static fn ($x) => $x > 0)));
            $date = achDate($b['date'] ?? '');
            if ($cl <= 0) { return $mal('choisissez un client'); }
            if ($choix === []) { return $mal('cochez au moins un ticket'); }
            if ($date === null || $date > $auj) { return $mal('une date de facture, aujourd’hui ou avant'); }
            $quoi = $type === 'differe' ? 'établir la facture des paiements différés' : 'établir la facture';
            if ($emp === null) { return achSansMagasin($quoi); }
            [$C, $r] = facClientsEnAttente($shop, $type);
            if ($C === null) { return achEchec($r, 'la lecture des clients à facturer'); }
            $client = null;
            foreach ($C as $c) { if ($c['id'] === $cl) { $client = $c; } }
            if ($client === null) { http_response_code(409); return ['error' => 'Ce client n’a plus de ticket à facturer.', 'relire' => true]; }
            [$T, $r] = facTicketsEnAttente($shop, $cl, $type);
            if ($T === null) { return achEchec($r, 'la lecture des tickets du client'); }
            $parId = array_column($T, null, 'id');
            $pris = [];
            foreach ($choix as $t) {
                if (!isset($parId[$t])) { http_response_code(409); return ['error' => 'Un des tickets n’est plus à facturer (déjà facturé ?).', 'relire' => true]; }
                $pris[] = $parId[$t];
            }
            if (count($pris) > 1 && array_filter($pris, static fn ($t) => $t['webshop'])) { return $mal('une demande de facture du webshop se facture seule'); }
            $hors = facHorsMois($pris, $date);
            if ($hors !== [] && empty($b['confirmeMois'])) {
                http_response_code(409);
                return ['error' => count($hors) . ' ' . (count($hors) > 1 ? 'tickets ne sont pas' : 'ticket n’est pas') . ' du mois de la facture : confirmez pour les y mettre.', 'mois' => true, 'hors' => array_column($hors, 'id')];
            }
            if ($type === 'differe') {
                $delai = (int) ($b['delai'] ?? ($client['delai'] ?? FAC_DELAI));
                if ($delai < 1 || $delai > FAC_DELAI_MAX) { return $mal('un délai de paiement de 1 à ' . FAC_DELAI_MAX . ' jours'); }
                [$po, $err] = facPo($pris);
                if ($err !== null) { return $mal($err); }
                $corps = ['id_client' => $cl, 'id_shop' => $shop, 'transactions' => $choix, 'invoiced_date' => $date, 'term_payment' => $delai,
                    'include_personal_discount' => !empty($b['remisePerso']) ? 1 : 0];
                if ($po !== null) { $corps['po_hash'] = $po; }
                $chemin = '/shops/' . $shop . '/clients/' . $cl . '/transactions/generate-deferral';
            } else {
                $corps = ['id_client' => $cl, 'id_shop' => $shop, 'transactions' => $choix, 'invoiced_date' => $date];
                $chemin = '/shops/' . $shop . '/clients/' . $cl . '/transactions/generate-invoice';
            }
            [$ok, $r] = achEcrire('POST', $chemin, $corps, 60);
            if (!$ok) { return facEchec($r, 'cette facture'); }
            $c = is_array($r['corps'] ?? null) ? $r['corps'] : [];
            $nouv = (int) ($c['inserted_id'] ?? $c['data']['inserted_id'] ?? $c['data']['id'] ?? $c['id'] ?? 0);
            $numero = null;
            if ($nouv > 0) { [$o] = facFactureBrute($shop, $nouv); $numero = $o !== null ? facFacture($o)['numero'] : null; }
            facJournal($shop, ($type === 'differe' ? 'paiement différé' : 'facture') . ' ' . ($numero ?? $nouv) . ' pour ' . $client['nom'] . ' (' . count($choix) . ' ticket(s), ' . $date . ')');
            return ['ok' => true, 'facture' => ['id' => $nouv, 'numero' => $numero], 'client' => $client['nom'], 'montant' => round(array_sum(array_column($pris, 'total')), 2)];
        }
        case 'payee': {
            if ($id <= 0) { return $mal('facture manquante'); }
            $date = achDate($b['date'] ?? '') ?? null;
            if ($date === null || $date > $auj) { return $mal('une date de paiement, aujourd’hui ou avant'); }
            if ($emp === null) { return achSansMagasin('marquer une facture payée'); }
            [$o, $r] = facFactureBrute($shop, $id);
            if ($o === null) { return !empty($r['autre']) ? caiPasAMoi('Cette facture n’est pas celle du magasin.') : achEchec($r, 'la lecture de la facture'); }
            $f = facFacture($o);
            if ($f['payee']) { http_response_code(409); return ['error' => 'Cette facture est déjà payée.', 'relire' => true]; }
            if ($f['date'] !== null && $date < $f['date']) { return $mal('le paiement ne peut pas précéder la facture (' . $f['date'] . ')'); }
            [$ok, $r] = achEcrire('PATCH', '/invoices/' . $id, ['id' => $id, 'date_of_payment' => $date]);
            if (!$ok) { return facEchec($r, 'ce paiement'); }
            facJournal($shop, 'facture ' . $f['numero'] . ' payée le ' . $date);
            return ['ok' => true, 'id' => $id, 'numero' => $f['numero'], 'date' => $date];
        }
        case 'email': {
            if ($id <= 0) { return $mal('facture manquante'); }
            if ($emp === null) { return achSansMagasin('envoyer une facture par e-mail'); }
            [$o, $r] = facFactureBrute($shop, $id);
            if ($o === null) { return !empty($r['autre']) ? caiPasAMoi('Cette facture n’est pas celle du magasin.') : achEchec($r, 'la lecture de la facture'); }
            [$ok, $r] = achEcrire('POST', '/invoices/' . $id . '/email', ['id_shop' => $shop, 'id_employee' => $emp], 60);
            if (!$ok) { return facEchec($r, 'l’e-mail de cette facture'); }
            $f = facFacture($o);
            facJournal($shop, 'facture ' . $f['numero'] . ' envoyée par e-mail');
            return ['ok' => true, 'id' => $id, 'numero' => $f['numero'], 'le' => $auj];
        }
        case 'peppol': {
            if ($id <= 0) { return $mal('facture manquante'); }
            $cor = (int) ($b['correction'] ?? 0);
            if ($emp === null) { return achSansMagasin('envoyer par Peppol'); }
            [$o, $r] = facFactureBrute($shop, $id, $cor > 0 ? '?with_corrections=1' : '');
            if ($o === null) { return !empty($r['autre']) ? caiPasAMoi('Cette facture n’est pas celle du magasin.') : achEchec($r, 'la lecture de la facture'); }
            $f = facFacture($o);
            if (!$f['b2b']) { return $mal('Peppol ne sert qu’aux entreprises (un client avec un numéro de TVA)'); }
            if ($cor > 0) {
                $c = array_values(array_filter($f['corrections'], static fn ($x) => $x['id'] === $cor))[0] ?? null;
                if ($c === null) { return caiPasAMoi('Cette note de crédit n’est pas de cette facture.'); }
                if ($c['peppol'] === 'envoyee') { http_response_code(409); return ['error' => 'Cette note de crédit est déjà envoyée par Peppol.', 'relire' => true]; }
                $chemin = '/corrections/' . $cor . '/send/peppol'; $num = $c['numero'];
            } else {
                if ($f['peppol'] === 'envoyee') { http_response_code(409); return ['error' => 'Cette facture est déjà envoyée par Peppol.', 'relire' => true]; }
                $chemin = '/invoices/' . $id . '/send/peppol'; $num = $f['numero'];
            }
            [$ok, $r] = achEcrire('POST', $chemin, [], 60);
            if (!$ok) { return facEchec($r, 'l’envoi par Peppol'); }
            facJournal($shop, ($cor > 0 ? 'note de crédit ' : 'facture ') . $num . ' envoyée par Peppol');
            return ['ok' => true, 'id' => $id, 'correction' => $cor ?: null, 'numero' => $num];
        }
        case 'avoir': {
            if ($id <= 0) { return $mal('facture manquante'); }
            $motif = achTxt($b['motif'] ?? '', 500);
            if (mb_strlen($motif) < 3) { return $mal('le motif est obligatoire'); }
            if ($emp === null) { return achSansMagasin('établir une note de crédit'); }
            [$o, $r] = facFactureBrute($shop, $id);
            if ($o === null) { return !empty($r['autre']) ? caiPasAMoi('Cette facture n’est pas celle du magasin.') : achEchec($r, 'la lecture de la facture'); }
            [$d, $r] = achLire('/invoices/' . $id . '?target=credit_note', 25);
            $base = achObjet($d);
            if ($base === null) { return achEchec($r, 'la lecture des lignes de la facture'); }
            [$lignes, $err, $montant] = facAvoirLignes(facLignesAvoir($base), is_array($b['lignes'] ?? null) ? $b['lignes'] : []);
            if ($err !== null) { return $mal($err); }
            [$ok, $r] = achEcrire('POST', '/invoices/' . $id . '/corrections', ['id_invoice' => $id, 'correction_reason' => $motif, 'desired_lines' => $lignes], 60);
            if (!$ok) { return facEchec($r, 'cette note de crédit'); }
            $f = facFacture($o);
            facJournal($shop, 'note de crédit sur la facture ' . $f['numero'] . ' (− ' . number_format($montant, 2, ',', ' ') . ' €) : ' . $motif);
            return ['ok' => true, 'id' => $id, 'numero' => $f['numero'], 'montant' => $montant];
        }
        case 'relance': {
            $cl = (int) ($b['client'] ?? 0);
            $ton = ($b['ton'] ?? '') === 'ferme' ? 'hard' : 'soft';
            $choix = array_values(array_unique(array_filter(array_map('intval', is_array($b['factures'] ?? null) ? $b['factures'] : []), static fn ($x) => $x > 0)));
            if ($cl <= 0) { return $mal('client manquant'); }
            if ($choix === []) { return $mal('cochez au moins une facture'); }
            if ($emp === null) { return achSansMagasin('relancer un client'); }
            [$F, $r] = facImpayees($shop, $cl);
            if ($F === null) { return achEchec($r, 'la lecture des factures non payées'); }
            $ids = array_column($F, 'id');
            foreach ($choix as $x) { if (!in_array($x, $ids, true)) { http_response_code(409); return ['error' => 'Une des factures n’est plus à payer.', 'relire' => true]; } }
            [$ok, $r] = achEcrire('POST', '/client/' . $cl . '/invoices/reminders/' . $ton, ['id_client' => $cl, 'invoice_ids' => $choix, 'id_shop' => $shop, 'id_employee' => $emp], 60);
            if (!$ok) { return facEchec($r, 'cette relance'); }
            facJournal($shop, 'relance ' . ($ton === 'hard' ? 'ferme' : 'aimable') . ' du client ' . $cl . ' (' . count($choix) . ' facture(s))');
            return ['ok' => true, 'client' => $cl, 'n' => count($choix), 'ton' => $ton === 'hard' ? 'ferme' : 'aimable'];
        }
    }
    http_response_code(404);
    return ['error' => 'action inconnue'];
}

function facRoute(string $method, string $path): ?array
{
    if (!str_starts_with($path, '/dashboard/factures/')) { return null; }
    if ($method === 'GET' && preg_match('#^/dashboard/factures/(a-facturer|tickets|emises|facture|avoir|impayees|compte)$#', $path, $m)) {
        $shop = achShop();
        if ($shop <= 0) { return achMauvaisShop(); }
        return match ($m[1]) {
            'a-facturer' => ep_factures_a_facturer($shop), 'tickets' => ep_factures_tickets($shop), 'emises' => ep_factures_emises($shop),
            'facture' => ep_factures_facture($shop), 'avoir' => ep_factures_avoir($shop), 'impayees' => ep_factures_impayees($shop),
            'compte' => ep_factures_compte($shop),
        };
    }
    if ($method === 'POST' && preg_match('#^/dashboard/factures/(etablir|payee|email|peppol|avoir|relance)$#', $path, $m)) {
        return wr_factures($m[1]);
    }
    http_response_code(404);
    return ['error' => 'route inconnue'];
}
