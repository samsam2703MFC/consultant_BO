<?php
declare(strict_types=1);

require_once __DIR__ . '/doc_magasin.php';
require_once __DIR__ . '/tfb_appel.php';   // la famille d'appel à TF Buddy (03/12/2026)

/**
 * Dashboard magasin › CAISSE (03/12/2026 ; maquette panel/docs/maquettes/caisse/, validée par Sam : « ok fait tout ») :
 * une entrée du groupe Les chiffres, après Année, en trois onglets repris du menu Ventes du panel TF Buddy —
 * Tickets (Transactions), Corrections (Corrections des ventes), Contrôle (Anomalies de vente). Tout est lu et écrit dans
 * TF Buddy, rien n'est gardé ici.
 *
 * Tranché le 03/12/2026 : (1) rattacher un client et « facture requise » se font dans Tickets ; (2) corriger un ticket
 * (le rendre en partie, rembourser) et annuler une correction se font au dashboard, avec un motif obligatoire ;
 * (3) Contrôle s'ouvre sur « Paiement différent » ; (4) l'analyse se lance à la main (« Analyser ») ; (5) le rail compte
 * en bordeaux les paires à vérifier ; (6) rien au téléphone.
 *
 * Les routes et les champs sont ceux que le panel TF Buddy appelle lui-même (dépôt ThaiZu/tfb-panel :
 * repositories/TransactionRepository.php, repositories/Sale/SalesCorrectionRepository.php et SalesAnomalyRepository.php,
 * services/Sale/SalesAnomalyService.php pour la comparaison des deux tickets d'une paire).
 *
 * Le compte du magasin d'abord (achTf, panel/src/achats.php) : les routes /panel/… du Contrôle ne répondent qu'à lui ;
 * le consultant lit les tickets d'un jour et leurs lignes. Toute écriture exige le compte du magasin : TF Buddy inscrit
 * la correction, son annulation, le statut d'une paire au nom de la personne connectée (`sub` de son jeton). Elle part
 * avec lui seul, et le bon (04/12/2026, audit fonctionnel : tfaBonMagasin puis tfaEcrireMagasin) : une session du magasin
 * expirée ne laisse plus le consultant ou l'admin rendre de l'argent à sa place, et le jeton d'un autre magasin est refusé.
 *
 *   GET  /dashboard/caisse/tickets?shop=&date=          les tickets d'un jour, rangés et numérotés ; le résumé du jour
 *   GET  /dashboard/caisse/ticket?shop=&id=             un ticket, ses lignes, ce qui en reste à rendre
 *   GET  /dashboard/caisse/clients?shop=&type=b2b|b2c&q= les clients du magasin, pour rattacher un ticket
 *   GET  /dashboard/caisse/a-corriger?shop=&id=         ce qui reste à rendre d'un ticket, ligne par ligne (correction-state)
 *   GET  /dashboard/caisse/corrections?shop=&mois=|du=&au=&selon=vente&statut=&rendu=&ticket=   les corrections d'une période
 *   GET  /dashboard/caisse/correction?shop=&id=         une correction, ses lignes, son historique
 *   GET  /dashboard/caisse/controle?shop=&du=&au=       les paires de tickets semblables d'une période
 *   GET  /dashboard/caisse/compte?shop=                 le nombre de paires à vérifier (30 jours), pour le rail
 *   GET  /dashboard/caisse/resume-jour?shop=&date=      le résumé du jour : sur place, à emporter, livraison ; le coût matière
 *                                                       incomplet et ses raisons (04/12/2026, audit A, gênants 13 et 14)
 *   GET  /dashboard/caisse/document?shop=&type=recu|correction|controle&id=  (&du=&au= pour controle)   la pièce, au gabarit des documents
 *   POST /dashboard/caisse/{rattacher|facture|remarque|corriger|annuler|analyser|statut}
 */

/** Les modes de paiement (`id_payment_type`), dans les mots de la liste. 7 : Payonic, le nom que TF Buddy lui donne dans son
 *  rapport du jour (`payment_type_name`, vu en réel le 04/12/2026 ; décision 20 de l'audit fonctionnel) ; « autre (7) »
 *  avant. Un numéro inconnu reste « autre (N) ». */
const CAI_PAIEMENTS = [0 => 'non payé', 1 => 'espèces', 2 => 'carte', 7 => 'payonic', 15 => 'webshop'];
/** Les remboursements que TF Buddy accepte (SalesCorrectionService::REFUND_PAYMENT_TYPES). */
const CAI_REMBOURSEMENTS = [1, 2, 15];
const CAI_DISPOSITIONS = ['WASTE', 'CUSTOMER_KEEPS_PRODUCT', 'RETURN_TO_STOCK'];
const CAI_STATUTS = ['NEW', 'REVIEWED', 'FALSE_POSITIVE', 'CONFIRMED', 'IGNORED'];
const CAI_TYPES = ['EXACT_PRODUCTS_AND_QUANTITIES' => 'exact', 'SAME_PRODUCTS_DIFFERENT_QUANTITIES' => 'qte', 'ONE_PRODUCT_DIFFERENCE' => 'un'];
/** « Rattacher » montre au plus ce nombre de clients (12 jusqu'au 04/12/2026, audit A, confort 19) ; au-delà, préciser. */
const CAI_CLIENTS_MAX = 40;
/** Une analyse ou une liste du Contrôle couvre au plus ce nombre de jours. */
const CAI_JOURS_MAX = 31;
/** Les refus de TF Buddy qui ont un nom, dits au magasin. Ceux du panel (create.twig, `domainMessages`) depuis le
 *  04/12/2026 (audit fonctionnel, part 3, différent 7), avec ses mots (sale.json, fr). */
const CAI_ERREURS = [
    'TRANSACTION_ALREADY_INVOICED' => 'le ticket est déjà facturé : il se corrige par une note de crédit (Factures)',
    'TRANSACTION_WILL_BE_INVOICED' => 'le ticket est marqué « facture requise » : retirez la marque, ou il se corrige par une note de crédit une fois facturé (Factures)',
    'DEFERRAL_PAYMENT_CORRECTION_NOT_SUPPORTED' => 'un ticket en paiement différé ne se corrige pas ici : une note de crédit, dans Factures',
    'TRANSACTION_FULLY_CORRECTED' => 'tout le ticket a déjà été rendu',
    'CORRECTION_QTY_EXCEEDED' => 'une quantité dépasse ce qui reste à rendre : le ticket se relit',
    'QUANTITY_EXCEEDS_AVAILABLE' => 'une quantité dépasse ce qui reste à rendre : le ticket se relit',
    'CORRECTION_REASON_REQUIRED' => 'le motif est obligatoire',
    'CORRECTION_EMPTY' => 'rien à rendre : choisissez au moins une quantité',
    'LOYALTY_INVALID_SNAPSHOT' => 'la répartition payées / offertes ne tient pas : des unités entières, dans ce qui reste ; le ticket se relit',
    'LOYALTY_CORRECTION_ALLOCATION_REQUIRED' => 'la répartition payées / offertes ne tient pas : des unités entières, dans ce qui reste ; le ticket se relit',
    'CORRECTION_ALREADY_CANCELLED' => 'cette correction est déjà annulée',
    'IDEMPOTENCY_KEY_REUSED' => 'cette correction a déjà été enregistrée',
];
/** Les codes de paiement que TF Buddy écrit dans ses instantanés (ticket, correction), sans numéro : vu en réel le
 *  04/12/2026 (RC/3/2026/5 : « PAYONIC », « CASH »). Un autre code garde son nom. */
const CAI_CODES_PAIEMENT = ['CASH' => 1, 'CARD' => 2, 'PAYONIC' => 7, 'WEBSHOP' => 15];
/** Le filtre « paiement » du Contrôle, dans les mots de TF Buddy (sales_anomalies.twig, `payment_mismatch`). */
const CAI_PAIEMENT_FILTRE = ['pm' => 'same_products_quantities_different_payment', 'mp' => 'same_products_quantities_same_payment'];

/* ── Ce qui ne dépend de rien (testé : panel/bin/tests_caisse.php) ──────────────────────────────────────────────── */

/** Le libellé d'un mode de paiement ; un ticket en paiement différé est « différé », quel que soit son mode. */
function caiPaiement($id, bool $differe = false): string
{
    if ($differe) { return 'différé'; }
    return is_numeric($id) && isset(CAI_PAIEMENTS[(int) $id]) ? CAI_PAIEMENTS[(int) $id] : (is_numeric($id) ? 'autre (' . (int) $id . ')' : '—');
}

/**
 * Le nom d'un produit et sa portion, la portion une seule fois : TF Buddy écrit souvent la portion dans le nom
 * (« Frangipane — 1/4 », portion « 1/4 ») ; le panel ne l'ajoute que si le nom ne la porte pas (sales_corrections/
 * details.twig). 04/12/2026, audit fonctionnel, part 3, confort 2. Fonction pure.
 */
function caiNomPortion(string $nom, string $portion): string
{
    $nom = trim($nom); $portion = trim($portion);
    return $portion === '' || ($nom !== '' && mb_strpos($nom, $portion) !== false) ? $nom : $nom . ' · ' . $portion;
}

/**
 * Un paiement d'un instantané de TF Buddy (`payment`, `payment_snapshot.original|refund`), dit avec les mots de la liste :
 * par son numéro s'il le porte (ou celui donné), sinon par son code (« CASH » : espèces, « PAYONIC » : payonic) ; un autre
 * garde son nom, en minuscules. → [numéro | null, libellé | '']. 04/12/2026, audit fonctionnel, part 3, différent 3. Fonction pure.
 */
function caiPaiementDe($p, ?int $id = null): array
{
    $p = is_array($p) ? $p : [];
    if ($id === null && is_numeric($p['id'] ?? null)) { $id = (int) $p['id']; }
    $code = strtoupper(trim((string) ($p['code'] ?? $p['name'] ?? '')));
    if ($id === null && isset(CAI_CODES_PAIEMENT[$code])) { $id = CAI_CODES_PAIEMENT[$code]; }
    if ($id !== null && isset(CAI_PAIEMENTS[$id])) { return [$id, CAI_PAIEMENTS[$id]]; }
    $nom = trim((string) ($p['name'] ?? ''));
    return [$id, $nom !== '' ? mb_strtolower($nom) : ($id !== null ? caiPaiement($id) : '')];
}

/** L'heure « HH:MM » d'un horodatage de TF Buddy. */
function caiHeure($v): string { return preg_match('/(\d{2}:\d{2})/', (string) $v, $m) ? $m[1] : ''; }

/** Le jour « AAAA-MM-JJ » d'un horodatage de TF Buddy. */
function caiJour($v): string { return preg_match('/^(\d{4}-\d{2}-\d{2})/', trim((string) $v), $m) ? $m[1] : ''; }

/** Un objet JSON que TF Buddy rend tantôt décodé (`explanation`), tantôt en texte (`explanation_json`). */
function caiJson($v): array
{
    if (is_array($v)) { return $v; }
    if (is_string($v) && $v !== '') { $d = json_decode($v, true); return is_array($d) ? $d : []; }
    return [];
}

/** Un ticket de la liste `/shops/{s}/transactions?date=`, réduit à ce que l'écran montre. */
function caiTicket(array $t): array
{
    $ts = (string) ($t['insert_time'] ?? $t['insert_timestamp'] ?? '');
    $differe = !empty($t['deferral_payment']);
    $idPaie = is_numeric($t['id_payment_type'] ?? null) ? (int) $t['id_payment_type'] : null;
    $f = is_array($t['correction_flags'] ?? null) ? $t['correction_flags'] : [];
    $actives = (int) ($t['active_corrections_count'] ?? $t['corrections_count'] ?? 0);
    $idCl = (int) ($t['id_client'] ?? 0);
    return [
        'id' => (int) ($t['id'] ?? 0), 'n' => 0, 'cle' => (string) ($t['ticket_key'] ?? ''), 'jour' => caiJour($ts), 'h' => caiHeure($ts),
        'total' => round((float) ($t['total_gross_amount_after_discount'] ?? $t['total_gross_amount'] ?? 0), 2),
        'remise' => round((float) ($t['discount_total_value'] ?? 0), 2),
        'idPaiement' => $idPaie, 'paiement' => caiPaiement($idPaie, $differe), 'differe' => $differe,
        'client' => $idCl > 0 ? ['id' => $idCl, 'nom' => trim((string) ($t['client_name'] ?? '')) ?: 'client n° ' . $idCl, 'pro' => !empty($t['is_client_b2b'])] : null,
        'facture' => !empty($t['will_be_invoiced']), 'facturee' => (int) ($t['id_invoice'] ?? 0) ?: null,
        'remarque' => trim((string) ($t['remark'] ?? '')),
        'corrige' => !empty($f['is_fully_corrected']) ? 'tout' : ($actives > 0 ? 'partie' : null),
        'surPlace' => isset($t['id_serving_method']) && is_numeric($t['id_serving_method']) ? (int) $t['id_serving_method'] === 0 : null,
        'employe' => (int) ($t['id_employee'] ?? 0) ?: null, 'caisse' => (int) ($t['id_device'] ?? 0) ?: null,
    ];
}

/** Les tickets d'un jour, rangés par heure et numérotés dans la journée (n° 1 le premier). */
function caiRanger(array $T): array
{
    usort($T, static fn ($a, $b) => [$a['h'], $a['id']] <=> [$b['h'], $b['id']]);
    foreach ($T as $i => &$t) { $t['n'] = $i + 1; }
    unset($t);
    return $T;
}

/** Le résumé d'un jour : le nombre, le chiffre, le panier, les paiements, ce que filtrent les boutons. */
function caiResume(array $T): array
{
    $p = ['espèces' => 0.0, 'carte' => 0.0, 'webshop' => 0.0, 'payonic' => 0.0, 'différé' => 0.0, 'autre' => 0.0];
    $tot = 0.0;
    foreach ($T as $t) {
        $tot += $t['total'];
        $k = array_key_exists($t['paiement'], $p) ? $t['paiement'] : 'autre';
        $p[$k] += $t['total'];
    }
    return ['n' => count($T), 'total' => round($tot, 2), 'panier' => $T ? round($tot / count($T), 2) : null,
        'paiements' => array_map(static fn ($v) => round($v, 2), $p),
        'clients' => count(array_filter($T, static fn ($t) => $t['client'] !== null)),
        'aFacturer' => count(array_filter($T, static fn ($t) => $t['facture'] && !$t['facturee'])),
        'differes' => count(array_filter($T, static fn ($t) => $t['differe'])),
        'remises' => count(array_filter($T, static fn ($t) => $t['remise'] > 0)),
        'corriges' => count(array_filter($T, static fn ($t) => $t['corrige'] !== null))];
}

/** Une ligne d'un ticket (`/transactions/{id}?include=products`). */
function caiLigne(array $p): array
{
    return ['nom' => caiNomPortion((string) ($p['product_name'] ?? ''), (string) ($p['product_portion_label'] ?? '')), 'q' => (float) ($p['quantity'] ?? 0), 'pu' => round((float) ($p['unit_gross_price'] ?? 0), 2),
        'remise' => round((float) ($p['item_discount_value'] ?? 0), 2), 'total' => round((float) ($p['total_gross_value_after_discount'] ?? 0), 2)];
}

/** Pourquoi un ticket ne se corrige pas ici (null : il se corrige). Les règles du panel (create.twig). */
function caiBloque(array $flags): ?string
{
    if (!empty($flags['is_fully_corrected'])) { return 'tout le ticket a déjà été rendu'; }
    if (!empty($flags['has_invoice'])) { return 'facturé : il se corrige par une note de crédit (Factures)'; }
    if (!empty($flags['will_be_invoiced'])) { return 'à facturer : il se corrige par une note de crédit, une fois facturé (Factures)'; }
    if (!empty($flags['is_deferred_payment'])) { return 'en paiement différé : il se corrige par une note de crédit (Factures)'; }
    return null;
}

/** Ce qui reste à rendre d'un ticket (`/transactions/{id}/correction-state`). */
function caiEtat(array $s): array
{
    $t = is_array($s['transaction'] ?? null) ? $s['transaction'] : [];
    $f = is_array($s['flags'] ?? null) ? $s['flags'] : [];
    $L = [];
    foreach (achListe($s['items'] ?? []) as $i) {
        $id = (int) ($i['id_transaction_product'] ?? 0);
        if ($id <= 0) { continue; }
        $reste = (float) ($i['quantity_available'] ?? 0);
        $valeur = (float) ($i['gross_available'] ?? 0);
        $a = is_array($i['return_allocation'] ?? null) ? $i['return_allocation'] : null;
        $paye = $a !== null ? (float) ($a['paid_available'] ?? 0) : $reste;
        $L[] = ['id' => $id, 'nom' => caiNomPortion((string) ($i['product_name_snapshot'] ?? $i['product_name'] ?? ''), (string) ($i['product_portion_label'] ?? '')), 'pu' => round((float) ($i['unit_gross_price_snapshot'] ?? 0), 2),
            'tva' => (float) ($i['item_tax_perc_snapshot'] ?? 0), 'vendu' => (float) ($i['quantity_sold'] ?? 0), 'rendu' => (float) ($i['quantity_corrected'] ?? 0),
            'reste' => $reste, 'valeurReste' => round($valeur, 2),
            // Ce que rend une unité payée : la valeur qui reste, partagée sur les unités payées (une unité offerte rend 0 €).
            // Pour l'affichage seulement : la valeur rendue se calcule sur la valeur qui reste (caiValeur), sans arrondir
            // l'unité d'abord, comme le panel (create.twig, recalculatePreview ; 04/12/2026, audit fonctionnel, part 3, confort 3).
            'parUnite' => $paye > 0 ? round($valeur / $paye, 2) : 0.0,
            'paye' => $paye, 'offert' => $a !== null ? (float) ($a['gift_available'] ?? 0) : 0.0, 'repartition' => $a !== null];
    }
    $emp = $t['employee'] ?? null;
    [$idPay, $pay] = caiPaiementDe($t['payment'] ?? null);
    $tot = is_array($t['totals'] ?? null) ? $t['totals'] : [];
    return ['cle' => (string) ($t['ticket_key'] ?? ''), 'le' => (string) ($t['insert_timestamp'] ?? ''),
        'employe' => achPersonne(is_array($emp) ? $emp : ($t['employee_name'] ?? '')), 'paiement' => $pay,
        'idPaiement' => $idPay,
        'total' => round((float) ($tot['gross'] ?? 0), 2), 'bloque' => caiBloque($f), 'lignes' => $L];
}

/**
 * Les lignes d'une correction, vérifiées contre ce qui reste à rendre : [items pour TF Buddy, erreur | null].
 * $choix : [id_transaction_product => quantité]. Une ligne qui a des unités offertes rend d'abord les unités payées
 * (return_allocation), comme le panel le propose.
 */
function caiCorrectionItems(array $etat, array $choix, array $offerts = []): array
{
    $par = [];
    foreach ($etat['lignes'] as $l) { $par[$l['id']] = $l; }
    $items = [];
    foreach ($choix as $id => $q) {
        $id = (int) $id;
        if (!is_numeric($q)) { return [[], 'une quantité n’est pas un nombre']; }
        $q = (float) $q;
        if ($q <= 0) { continue; }
        if (!isset($par[$id])) { return [[], 'une ligne n’est pas sur ce ticket']; }
        $l = $par[$id];
        // Un produit vendu au poids se rend en décimales, au gramme près (04/12/2026, E13 ; le panel : pas de 0,001).
        if (abs($q * 1000 - round($q * 1000)) > 1e-6) { return [[], 'une quantité rendue a trois décimales au plus (0,001)']; }
        $q = round($q, 3);
        if ($q > $l['reste'] + 1e-9) { return [[], 'on ne rend pas plus de ' . $l['nom'] . ' qu’il n’en reste (' . rtrim(rtrim(number_format($l['reste'], 3, '.', ''), '0'), '.') . ')']; }
        $it = ['id_transaction_product' => $id, 'quantity' => caiQ($q)];
        if ($l['repartition']) {
            // Le magasin choisit combien d'unités rendues étaient offertes (04/12/2026, audit A, confort 15 ; le panel :
            // `return_allocation {paid, gift}`) ; sans choix, les unités payées d'abord, comme avant.
            if (array_key_exists($id, $offerts) && $offerts[$id] !== '' && $offerts[$id] !== null) {
                if (!is_numeric($offerts[$id]) || (float) $offerts[$id] < 0) { return [[], 'le nombre d’unités offertes de ' . $l['nom'] . ' n’est pas un nombre']; }
                $offert = round(min((float) $offerts[$id], $q), 3); $paye = round($q - $offert, 3);
                if ($paye > $l['paye'] + 1e-9) { return [[], 'on ne rend pas plus de ' . $l['nom'] . ' payés qu’il n’en reste (' . caiQ($l['paye']) . ')']; }
            } else {
                $paye = round(min($q, $l['paye']), 3); $offert = round($q - $paye, 3);
            }
            if ($offert > $l['offert'] + 1e-9) { return [[], 'la répartition payé / offert de ' . $l['nom'] . ' ne tient pas']; }
            $it['return_allocation'] = ['paid' => caiQ($paye), 'gift' => caiQ($offert)];
        }
        $items[] = $it;
    }
    return $items === [] ? [[], 'rien à rendre : choisissez au moins une quantité'] : [$items, null];
}

/** Une quantité envoyée à TF Buddy : un entier s'il l'est (comme avant), sinon trois décimales. */
function caiQ(float $q): int|float { return abs($q - round($q)) < 1e-9 ? (int) round($q) : round($q, 3); }

/** Ce que la correction rendra, d'après ce qui reste à rendre (TF Buddy fait le compte exact). */
function caiValeur(array $etat, array $items): float
{
    $par = [];
    foreach ($etat['lignes'] as $l) { $par[$l['id']] = $l; }
    $v = 0.0;
    foreach ($items as $it) {
        $l = $par[$it['id_transaction_product']] ?? null;
        if ($l === null) { continue; }
        $payes = isset($it['return_allocation']) ? $it['return_allocation']['paid'] : $it['quantity'];
        // La valeur qui reste × les unités payées rendues / les unités payées qui restent (le panel), l'unité non arrondie.
        $v += $l['paye'] > 0 ? $l['valeurReste'] * $payes / $l['paye'] : 0.0;
    }
    return round($v, 2);
}

/** Une correction de la liste `/shops/{s}/sales-corrections`. */
function caiCorrection(array $c): array
{
    $st = strtoupper((string) ($c['status'] ?? ''));
    $rb = is_numeric($c['id_refund_payment_type'] ?? null) ? (int) $c['id_refund_payment_type'] : null;
    return ['id' => (int) ($c['id'] ?? 0), 'numero' => (string) ($c['correction_number'] ?? ''), 'le' => substr((string) ($c['created_at'] ?? ''), 0, 16),
        'ticket' => (string) ($c['original_ticket_key'] ?? ''), 'venteLe' => substr((string) ($c['original_insert_timestamp'] ?? ''), 0, 16),
        'par' => trim((string) ($c['employee_name'] ?? '')), 'montant' => round(abs((float) ($c['gross_delta'] ?? 0)), 2),
        'rendu' => $rb !== null ? caiPaiement($rb) : '—', 'idRendu' => $rb,
        'statut' => $st === 'CANCELLED' ? 'annulee' : ($st === 'SETTLED' ? 'reglee' : strtolower($st))];
}

/** Le résumé des corrections d'un mois : celles qui sont réglées, ce qu'elles ont rendu, par mode. */
function caiResumeCorrections(array $C): array
{
    $reg = array_values(array_filter($C, static fn ($c) => $c['statut'] === 'reglee'));
    $par = [];
    foreach ($reg as $c) { $par[$c['rendu']] = round(($par[$c['rendu']] ?? 0) + $c['montant'], 2); }
    return ['reglees' => count($reg), 'annulees' => count(array_filter($C, static fn ($c) => $c['statut'] === 'annulee')),
        'rendu' => round(array_sum(array_column($reg, 'montant')), 2), 'parMode' => $par];
}

/** Une correction en détail (`/sales-corrections/{id}`). */
function caiCorrectionDetail(array $d): array
{
    $h = is_array($d['header'] ?? null) ? $d['header'] : [];
    $o = is_array($d['original_sale_snapshot'] ?? null) ? $d['original_sale_snapshot'] : [];
    $p = is_array($d['payment_snapshot'] ?? null) ? $d['payment_snapshot'] : [];
    $t = is_array($d['totals'] ?? null) ? $d['totals'] : [];
    $E = array_map(static fn ($e) => ['le' => substr((string) ($e['created_at'] ?? ''), 0, 16), 'type' => strtoupper((string) ($e['event_type'] ?? '')),
        'employe' => (int) ($e['id_employee'] ?? 0) ?: null, 'effet' => round((float) ($e['gross_effect'] ?? 0), 2), 'motif' => trim((string) ($e['reason'] ?? ''))], achListe($d['events'] ?? []));
    $motif = '';
    foreach ($E as $e) { if ($e['type'] === 'CREATED' && $e['motif'] !== '') { $motif = $e['motif']; break; } }
    $L = array_map(static function ($i) {
        $a = is_array($i['return_allocation'] ?? null) ? $i['return_allocation'] : null;
        return ['nom' => caiNomPortion((string) ($i['product_name_snapshot'] ?? ''), (string) ($i['product_portion_label'] ?? '')), 'pu' => round((float) ($i['unit_gross_price_snapshot'] ?? 0), 2),
            'vendu' => (float) ($i['original_quantity'] ?? 0), 'rendu' => (float) ($i['quantity_corrected'] ?? 0), 'montant' => round(abs((float) ($i['gross_delta'] ?? 0)), 2),
            'offert' => $a !== null ? (float) ($a['gift'] ?? 0) : 0.0,
            // La TVA, le net et l'arrondi de la ligne (04/12/2026, audit A, confort 17).
            'tva' => is_numeric($i['item_tax_perc_snapshot'] ?? null) ? (float) $i['item_tax_perc_snapshot'] : null,
            'net' => is_numeric($i['net_delta'] ?? null) ? round(abs((float) $i['net_delta']), 2) : null,
            'arrondi' => is_numeric($i['rounding_adjustment'] ?? null) ? round((float) $i['rounding_adjustment'], 2) : 0.0];
    }, achListe($d['items'] ?? []));
    $st = strtoupper((string) ($h['status'] ?? ''));
    // L'auteur, ce que devient le produit, l'annulation : qui, quand, pourquoi (confort 17). Des noms, rien d'autre.
    $au = is_array($d['author'] ?? null) ? $d['author'] : [];
    $an = is_array($d['cancellation'] ?? null) ? $d['cancellation'] : [];
    $annule = ($an['cancelled_at'] ?? null) ? ['le' => substr((string) $an['cancelled_at'], 0, 16), 'par' => trim((string) ($an['cancelled_by_employee_name'] ?? '')),
        'motif' => trim((string) ($an['cancel_reason'] ?? ''))] : null;
    $disp = strtoupper((string) ($d['disposition'] ?? ''));
    // Payé en, rendu en : les mots de la liste (« espèces », pas « CASH ») ; le mode de remboursement par son numéro s'il est là.
    $rb = $d['id_refund_payment_type'] ?? $h['id_refund_payment_type'] ?? null;
    [, $payeEn] = caiPaiementDe($p['original'] ?? null);
    [, $rendu] = caiPaiementDe($p['refund'] ?? null, is_numeric($rb) ? (int) $rb : null);
    return ['id' => (int) ($h['id'] ?? 0), 'numero' => (string) ($h['correction_number'] ?? ''), 'le' => substr((string) ($h['created_at'] ?? ''), 0, 16),
        'statut' => $st === 'CANCELLED' ? 'annulee' : ($st === 'SETTLED' ? 'reglee' : strtolower($st)),
        'transaction' => (int) ($o['id_original_transaction'] ?? 0), 'ticket' => (string) ($o['ticket_key'] ?? ''), 'venteLe' => substr((string) ($o['insert_timestamp'] ?? ''), 0, 16),
        'payeEn' => $payeEn, 'rendu' => $rendu,
        'montant' => round(abs((float) ($t['gross_delta'] ?? 0)), 2), 'tva' => round(abs((float) ($t['tax_delta'] ?? 0)), 2),
        'net' => is_numeric($t['net_delta'] ?? null) ? round(abs((float) $t['net_delta']), 2) : null,
        'remise' => is_numeric($t['discount_delta'] ?? null) ? round(abs((float) $t['discount_delta']), 2) : null,
        'par' => trim((string) ($au['name'] ?? '')), 'produit' => in_array($disp, CAI_DISPOSITIONS, true) ? $disp : null, 'annulee' => $annule,
        'motif' => trim((string) ($d['reason'] ?? '')) ?: $motif, 'lignes' => $L, 'historique' => $E];
}

/** Les lignes comparées des deux tickets d'une paire (SalesAnomalyService::buildComparisonRows). */
function caiComparer(array $x): array
{
    $rows = [];
    $cle = static fn ($p) => (string) ($p['id_product'] ?? '') . '|' . mb_strtolower((string) ($p['product_name'] ?? ''));
    $q = static fn ($p, $k) => (float) ($p[$k] ?? 0);
    foreach (achListe($x['common_products'] ?? []) as $p) {
        $rows[$cle($p)] = [$p, $q($p, 'transaction_1_quantity') === $q($p, 'transaction_2_quantity') ? 'pareil' : 'autre'];
    }
    foreach (achListe($x['quantity_differences'] ?? []) as $p) { $rows[$cle($p)] = [$p, 'autre']; }
    foreach (achListe($x['different_products'] ?? []) as $p) {
        $rows[$cle($p)] = [$p, $q($p, 'transaction_1_quantity') <= 0 && $q($p, 'transaction_2_quantity') > 0 ? 'plus' : 'moins'];
    }
    $out = array_map(static fn ($r) => ['nom' => trim((string) ($r[0]['product_name'] ?? '')), 'q1' => $q($r[0], 'transaction_1_quantity'), 'q2' => $q($r[0], 'transaction_2_quantity'), 'diff' => $r[1]], array_values($rows));
    usort($out, static fn ($a, $b) => strcasecmp($a['nom'], $b['nom']));
    return $out;
}

/** Une paire de tickets semblables (`/panel/sales-anomalies`). */
function caiAlerte(array $a): array
{
    $x = caiJson($a['explanation'] ?? $a['explanation_json'] ?? null);
    $m = caiJson($a['metadata'] ?? $a['metadata_json'] ?? null);
    $pay = is_array($x['payment'] ?? null) ? $x['payment'] : [];
    $t1 = is_numeric($a['transaction_1_payment_type_id'] ?? null) ? (int) $a['transaction_1_payment_type_id'] : null;
    $t2 = is_numeric($a['transaction_2_payment_type_id'] ?? null) ? (int) $a['transaction_2_payment_type_id'] : null;
    $nom = static fn ($n, $id) => trim((string) $n) !== '' ? mb_strtolower(trim((string) $n)) : ($id !== null ? caiPaiement($id) : '—');
    $diff = array_key_exists('mismatch', $pay) ? !empty($pay['mismatch'])
        : ($t1 !== null && $t2 !== null ? $t1 !== $t2 : (($pay['transaction_1'] ?? null) !== null && ($pay['transaction_1'] ?? null) !== ($pay['transaction_2'] ?? null)));
    $type = strtoupper((string) ($a['match_type'] ?? ''));
    return ['id' => (int) ($a['id'] ?? 0), 'type' => CAI_TYPES[$type] ?? 'autre', 'jour' => caiJour($a['business_date'] ?? ''),
        't1' => ['id' => (int) ($a['transaction_id_1'] ?? 0), 'paiement' => $nom($a['transaction_1_payment_name'] ?? '', $t1)],
        't2' => ['id' => (int) ($a['transaction_id_2'] ?? 0), 'paiement' => $nom($a['transaction_2_payment_name'] ?? '', $t2)],
        'paiementDifferent' => $diff, 'ecart' => is_numeric($x['time_difference_seconds'] ?? null) ? (int) $x['time_difference_seconds'] : null,
        'par' => trim((string) ($a['employee_display_name'] ?? '')), 'caisse' => trim((string) ($a['device_name'] ?? '')),
        'statut' => in_array(strtoupper((string) ($a['status'] ?? '')), CAI_STATUTS, true) ? strtoupper((string) $a['status']) : 'NEW',
        'score' => is_numeric($a['severity_score'] ?? null) ? (int) $a['severity_score'] : null, 'resume' => trim((string) ($x['summary'] ?? '')),
        'idPar' => (int) ($a['id_employee'] ?? 0) ?: null, 'detecteLe' => substr(trim((string) ($a['detected_at'] ?? '')), 0, 16) ?: null,
        'especes' => !empty($pay['both_cash']),
        'lignes' => caiComparer($x), 'points' => is_array($m['scoring']['breakdown'] ?? null) ? $m['scoring']['breakdown'] : []];
}

/** Les alertes d'une réponse du Contrôle, quelle que soit son enveloppe (`data.alerts`, `data.data.alerts`). */
function caiAlertes($c): array
{
    if (!is_array($c)) { return []; }
    if (isset($c['alerts']) && is_array($c['alerts'])) { return achListe($c['alerts']); }
    if (isset($c['data']) && is_array($c['data'])) { return array_is_list($c['data']) ? achListe($c['data']) : caiAlertes($c['data']); }
    return array_is_list($c) ? achListe($c) : [];
}

/**
 * Les filtres de l'écran du Contrôle, reçus avec le rapport (04/12/2026, audit fonctionnel, part 3, différent 2 : le
 * rapport portait toutes les paires de la période). `cf` : nv (à vérifier), pm (paiement différent), mp (même paiement),
 * tout ; `statut`, `ressemblance` (exact, qte, un), `par` (le nom du vendeur) et son `idPar`, `score` (0, 50, 70, 90).
 * Une valeur inconnue est ignorée. Fonction pure.
 */
function caiFiltresControle(array $q): array
{
    $st = strtoupper(trim((string) ($q['statut'] ?? '')));
    $ty = (string) ($q['ressemblance'] ?? '');
    $sc = (int) ($q['score'] ?? 0);
    $par = mb_substr(trim((string) ($q['par'] ?? '')), 0, 80);
    return ['cf' => in_array($q['cf'] ?? '', ['nv', 'pm', 'mp'], true) ? (string) $q['cf'] : 'tout', 'statut' => in_array($st, CAI_STATUTS, true) ? $st : '',
        'type' => in_array($ty, CAI_TYPES, true) ? $ty : '', 'par' => $par, 'idPar' => $par !== '' && preg_match('/^[1-9]\d{0,9}$/', (string) ($q['idPar'] ?? '')) ? (int) $q['idPar'] : null,
        'score' => in_array($sc, [50, 70, 90], true) ? $sc : 0];
}

/** Les paires que l'écran montre avec ces filtres (la même règle que caisse.js, pageControle). Fonction pure. */
function caiFiltrerPaires(array $A, array $f): array
{
    return array_values(array_filter($A, static fn ($p) => ($f['cf'] === 'nv' ? $p['statut'] === 'NEW' : ($f['cf'] === 'pm' ? $p['paiementDifferent'] : ($f['cf'] === 'mp' ? !$p['paiementDifferent'] : true)))
        && ($f['statut'] === '' || $p['statut'] === $f['statut']) && ($f['type'] === '' || $p['type'] === $f['type']) && ($f['par'] === '' || $p['par'] === $f['par'])
        && ($f['score'] === 0 || (int) ($p['score'] ?? 0) >= $f['score'])));
}

/** Les mêmes filtres, dans les mots de `report.pdf` de TF Buddy (ceux que le panel lui passe : SalesAnomalyService::normalizeFilters). */
function caiFiltresTfb(array $f): array
{
    $o = [];
    $st = $f['statut'] !== '' ? $f['statut'] : ($f['cf'] === 'nv' ? 'NEW' : '');
    if ($st !== '') { $o['status'] = $st; }
    if ($f['type'] !== '') { $o['match_type'] = (string) array_search($f['type'], CAI_TYPES, true); }
    if (isset(CAI_PAIEMENT_FILTRE[$f['cf']])) { $o['payment_mismatch'] = CAI_PAIEMENT_FILTRE[$f['cf']]; }
    if ($f['idPar'] !== null) { $o['id_employee'] = $f['idPar']; }
    if ($f['score'] > 0) { $o['min_severity_score'] = $f['score']; }
    return $o;
}

/** Les filtres en mots, pour l'en-tête du rapport (« paiement différent · à vérifier ») ; '' sans filtre. Fonction pure. */
function caiFiltresTexte(array $f): string
{
    $T = [['nv' => 'à vérifier', 'pm' => 'paiement différent', 'mp' => 'même paiement'][$f['cf']] ?? ''];
    $T[] = ['NEW' => 'à vérifier', 'REVIEWED' => 'vérifiées', 'FALSE_POSITIVE' => 'fausses alertes', 'CONFIRMED' => 'confirmées', 'IGNORED' => 'ignorées'][$f['statut']] ?? '';
    $T[] = ['exact' => 'mêmes produits, mêmes quantités', 'qte' => 'mêmes produits, autres quantités', 'un' => 'un produit d’écart'][$f['type']] ?? '';
    $T[] = $f['par'] !== '' ? $f['par'] : '';
    $T[] = $f['score'] > 0 ? 'score ' . $f['score'] . ' et plus' : '';
    return implode(' · ', array_values(array_unique(array_filter($T, static fn ($x) => $x !== ''))));
}

/** Une période [du, au, jours] valide, au plus CAI_JOURS_MAX jours (par défaut : aujourd'hui) ; null sinon. */
function caiPeriode($du, $au, string $aujourdhui): ?array
{
    $au = achDate($au) ?? $aujourdhui; $du = achDate($du) ?? $au;
    if ($du > $au) { [$du, $au] = [$au, $du]; }
    $j = (int) (new DateTimeImmutable($du))->diff(new DateTimeImmutable($au))->days + 1;
    return $j > CAI_JOURS_MAX ? null : [$du, $au, $j];
}

/** Le premier et le dernier jour d'un mois « AAAA-MM ». */
function caiMois($v, string $aujourdhui): array
{
    $m = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $v) ? (string) $v : substr($aujourdhui, 0, 7);
    return [$m, $m . '-01', (new DateTimeImmutable($m . '-01'))->modify('last day of this month')->format('Y-m-d')];
}

/** Une clé d'idempotence reçue de l'écran (un uuid, pour qu'un second envoi ne fasse pas deux corrections), sinon une neuve. */
function caiCle($v): string
{
    $v = strtolower(trim((string) $v));
    return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $v) ? $v : achUuid();
}

/* ── Les lectures ───────────────────────────────────────────────────────────────────────────────────────────────── */

/** Le compte TF Buddy du magasin est-il là ? (tfaAvecMagasin) */
function caiMagasin(): bool { return tfaAvecMagasin(); }

/** Les tickets d'un jour, rangés et numérotés : [liste | null, réponse]. */
function caiTicketsDuJour(int $shop, string $jour): array
{
    [$d, $r] = achLire('/shops/' . $shop . '/transactions?date=' . $jour, 40);
    if ($d === null) { return [null, $r]; }
    $T = array_values(array_filter(array_map('caiTicket', achListe($d)), static fn ($t) => $t['id'] > 0));
    return [caiRanger($T), $r];
}

/** Un ticket du magasin : [objet brut | null, réponse]. Un ticket d'un autre magasin n'est pas lu d'ici. */
function caiTicketBrut(int $shop, int $id, bool $produits = true): array
{
    [$d, $r] = achLire('/transactions/' . $id . ($produits ? '?include=products' : ''), 20);
    $o = achObjet($d);
    return [$o !== null && achAMoi($o, $shop) ? $o : null, $r];
}

/** GET /dashboard/caisse/tickets?date= — les tickets d'un jour et son résumé. */
function ep_caisse_tickets(int $shop): array
{
    $jour = achDate($_GET['date'] ?? '') ?? date('Y-m-d');
    [$T, $r] = caiTicketsDuJour($shop, $jour);
    if ($T === null) { return achIllisible($r, 'les tickets du ' . substr($jour, 8, 2) . '/' . substr($jour, 5, 2)); }
    return ['ok' => true, 'jour' => $jour, 'tickets' => $T, 'resume' => caiResume($T), 'magasin' => caiMagasin()];
}

/** GET /dashboard/caisse/ticket?id= — un ticket, ses lignes, et ce qui en reste à rendre. */
function ep_caisse_ticket(int $shop): array
{
    $id = (int) ($_GET['id'] ?? 0);
    if ($id <= 0) { http_response_code(400); return ['error' => 'ticket manquant']; }
    [$o, $r] = caiTicketBrut($shop, $id);
    if ($o === null) { return $r['code'] >= 200 && $r['code'] < 300 ? ['ok' => false, 'refus' => false, 'motif' => 'Ce ticket n’est pas celui du magasin.'] : achIllisible($r, 'ce ticket'); }
    $P = achParallele(['etat' => '/transactions/' . $id . '/correction-state'], 20);
    $e = achObjet($P['etat'] ?? null);
    return ['ok' => true, 'ticket' => caiTicket($o), 'lignes' => array_map('caiLigne', achListe($o['products'] ?? [])),
        'etat' => $e !== null ? caiEtat($e) : null, 'magasin' => caiMagasin()];
}

/** GET /dashboard/caisse/a-corriger?id= — ce qui reste à rendre d'un ticket, ligne par ligne. */
function ep_caisse_a_corriger(int $shop): array
{
    $id = (int) ($_GET['id'] ?? 0);
    if ($id <= 0) { http_response_code(400); return ['error' => 'ticket manquant']; }
    [$o, $r] = caiTicketBrut($shop, $id, false);
    if ($o === null) { return $r['code'] >= 200 && $r['code'] < 300 ? ['ok' => false, 'refus' => false, 'motif' => 'Ce ticket n’est pas celui du magasin.'] : achIllisible($r, 'ce ticket'); }
    [$d, $r] = achLire('/transactions/' . $id . '/correction-state', 20);
    $e = achObjet($d);
    if ($e === null) { return achIllisible($r, 'ce qui reste à rendre de ce ticket'); }
    return ['ok' => true, 'ticket' => caiTicket($o), 'etat' => caiEtat($e), 'magasin' => caiMagasin()];
}

/** GET /dashboard/caisse/clients?type=b2b|b2c&q= — les clients du magasin (la liste de Vendre › Clients). */
function ep_caisse_clients(int $shop): array
{
    $type = ($_GET['type'] ?? 'b2b') === 'b2c' ? 'b2c' : 'b2b';
    $L = pclListe($shop, $type);
    if ($L === null) { return ['ok' => false, 'refus' => false, 'motif' => 'TF Buddy ne rend pas les clients du magasin.']; }
    $q = achTxt($_GET['q'] ?? '', 80);
    $T = pclChercher($L, $q);
    return ['ok' => true, 'type' => $type, 'total' => count($T), 'clients' => array_map(static fn ($c) => ['id' => $c['id'], 'nom' => $c['nom'], 'tva' => $c['tva'],
        'ville' => $c['ville'], 'differe' => $c['differe']], array_slice($T, 0, CAI_CLIENTS_MAX))];
}

/**
 * La période des corrections (04/12/2026, audit A, confort 16) : un mois (`mois`), ou du … au … (366 jours au plus) ;
 * `selon` vente : la date de la vente d'origine (`sale_from`, `sale_to`), sinon celle de la correction. Fonction pure.
 * → [mois, du, au, selon] ; null si la période ne tient pas.
 */
function caiPeriodeCorrections(array $q, string $aujourdhui): ?array
{
    [$mois, $du, $au] = caiMois($q['mois'] ?? '', $aujourdhui);
    $d1 = achDate($q['du'] ?? ''); $d2 = achDate($q['au'] ?? '');
    if ($d1 !== null || $d2 !== null) {
        $du = $d1 ?? $d2; $au = $d2 ?? $d1;
        if ($du > $au) { [$du, $au] = [$au, $du]; }
        if ((new DateTimeImmutable($du))->diff(new DateTimeImmutable($au))->days > 365) { return null; }
        $mois = substr($du, 0, 7) === substr($au, 0, 7) && $du === substr($du, 0, 7) . '-01' && $au === (new DateTimeImmutable($du))->modify('last day of this month')->format('Y-m-d') ? substr($du, 0, 7) : null;
    }
    return [$mois, $du, $au, ($q['selon'] ?? '') === 'vente' ? 'vente' : 'correction'];
}

/** GET /dashboard/caisse/corrections?mois=|du=&au=&selon=&statut=&rendu=&ticket= — les corrections d'une période. */
function ep_caisse_corrections(int $shop): array
{
    $P = caiPeriodeCorrections($_GET, date('Y-m-d'));
    if ($P === null) { http_response_code(400); return ['error' => 'une période d’un an au plus']; }
    [$mois, $du, $au, $selon] = $P;
    $f = $selon === 'vente' ? ['sale_from' => $du, 'sale_to' => $au, 'per_page' => 100] : ['created_from' => $du, 'created_to' => $au, 'per_page' => 100];
    $st = strtoupper((string) ($_GET['statut'] ?? ''));
    if (in_array($st, ['SETTLED', 'CANCELLED'], true)) { $f['status'] = $st; }
    $rb = (int) ($_GET['rendu'] ?? 0);
    if (in_array($rb, CAI_REMBOURSEMENTS, true)) { $f['refund_payment_type'] = $rb; }
    $tk = substr(preg_replace('/\D+/', '', (string) ($_GET['ticket'] ?? '')) ?? '', 0, 40);
    // Un n° de ticket se cherche dans TF Buddy, tous mois confondus (04/12/2026, erreur 10 de l'audit A : l'écran ne
    // cherchait que dans le mois chargé).
    if ($tk !== '') { $f['ticket_key'] = $tk; unset($f['created_from'], $f['created_to'], $f['sale_from'], $f['sale_to']); }
    // (05/12/2026, audit complet, part 4, B12) Au-delà de 5 pages de 100, ou une page illisible, la liste s'arrête : `tronque`
    // le dit à l'écran (le résumé ne compte que ce qui est lu).
    $C = []; $r = null; $tronque = false;
    for ($page = 1; $page <= 5; $page++) {
        [$d, $r] = achLire('/shops/' . $shop . '/sales-corrections?' . http_build_query($f + ['page' => $page]), 30);
        if ($d === null) { if ($page === 1) { return achIllisible($r, 'les corrections du magasin'); } $tronque = true; break; }
        $o = achObjet($d) ?? [];
        foreach (achListe($o['items'] ?? $d) as $c) { $x = caiCorrection($c); if ($x['id'] > 0) { $C[] = $x; } }
        $tp = (int) ($o['pagination']['total_pages'] ?? 1);
        if ($page >= $tp) { break; }
        if ($page === 5) { $tronque = true; }
    }
    usort($C, static fn ($a, $b) => strcmp($b['le'], $a['le']) ?: $b['id'] <=> $a['id']);
    return ['ok' => true, 'mois' => $mois ?? substr($du, 0, 7), 'du' => $du, 'au' => $au, 'selon' => $selon, 'rendu' => $f['refund_payment_type'] ?? null,
        'ticket' => $tk !== '' ? $tk : null, 'corrections' => $C, 'resume' => caiResumeCorrections($C), 'tronque' => $tronque, 'magasin' => caiMagasin()];
}

/** Une correction du magasin : [détail | null, réponse]. Son ticket d'origine dit à quel magasin elle appartient. */
function caiCorrectionLue(int $shop, int $id): array
{
    [$d, $r] = achLire('/sales-corrections/' . $id, 20);
    $o = achObjet($d);
    if ($o === null) { return [null, $r]; }
    $c = caiCorrectionDetail($o);
    if ($c['transaction'] > 0) {
        [$t, $rt] = caiTicketBrut($shop, $c['transaction'], false);
        if ($t === null) { return [null, $rt['code'] >= 200 && $rt['code'] < 300 ? ['code' => 404, 'corps' => null, 'autre' => true] : $rt]; }
    }
    return [$c, $r];
}

/** GET /dashboard/caisse/correction?id= — une correction en détail. */
function ep_caisse_correction(int $shop): array
{
    $id = (int) ($_GET['id'] ?? 0);
    if ($id <= 0) { http_response_code(400); return ['error' => 'correction manquante']; }
    [$c, $r] = caiCorrectionLue($shop, $id);
    if ($c === null) { return !empty($r['autre']) ? ['ok' => false, 'refus' => false, 'motif' => 'Cette correction n’est pas celle du magasin.'] : achIllisible($r, 'cette correction'); }
    return ['ok' => true, 'correction' => $c];
}

/** Les paires d'une période : [alertes | null, réponse]. */
function caiControleLu(string $du, string $au, array $f = []): array
{
    [$d, $r] = achLire('/panel/sales-anomalies?' . http_build_query(['date_from' => $du, 'date_to' => $au] + $f), 30);
    if ($d === null) { return [null, $r]; }
    return [array_values(array_filter(array_map('caiAlerte', caiAlertes($d)), static fn ($a) => $a['id'] > 0)), $r];
}

/** GET /dashboard/caisse/controle?du=&au= — les paires de tickets semblables, avec l'heure et le montant des deux tickets. */
function ep_caisse_controle(int $shop): array
{
    @set_time_limit(60);
    $p = caiPeriode($_GET['du'] ?? '', $_GET['au'] ?? '', date('Y-m-d'));
    if ($p === null) { http_response_code(400); return ['error' => 'une période de ' . CAI_JOURS_MAX . ' jours au plus']; }
    [$du, $au] = $p;
    if (!caiMagasin()) {
        return ['ok' => false, 'refus' => true, 'magasin' => false, 'texte' => 'Le Contrôle ne répond qu’au compte TF Buddy du magasin : connectez-le (téléphone, PIN, code SMS).'];
    }
    // (05/12/2026, audit complet, part 4, B5) `/panel/sales-anomalies` ne porte pas le magasin : TF Buddy prend celui du jeton.
    // Le jeton d'un autre magasin aurait rendu ses paires sous le nom de celui-ci : il est refusé avant toute lecture.
    if (($x = tfaBonMagasin($shop, 'le Contrôle')) !== null) { return $x; }
    [$A, $r] = caiControleLu($du, $au);
    if ($A === null) { return achIllisible($r, 'le Contrôle'); }
    // L'heure, le numéro du jour et le montant des deux tickets : la liste des tickets de chaque jour des paires.
    // (05/12/2026, audit complet, part 4, B13) Sur 14 jours au plus, les plus récents ; les autres sont comptés
    // (`joursSansDetail`) et l'écran le dit.
    $jours = array_values(array_unique(array_filter(array_column($A, 'jour'))));
    rsort($jours);
    $sansDetail = max(0, count($jours) - 14);
    $jours = array_slice($jours, 0, 14);
    $T = [];
    if ($jours !== []) {
        $P = achParallele(array_combine($jours, array_map(static fn ($j) => '/shops/' . $shop . '/transactions?date=' . $j, $jours)), 30);
        foreach ($P as $L) {
            foreach (caiRanger(array_values(array_filter(array_map('caiTicket', achListe($L)), static fn ($t) => $t['id'] > 0))) as $t) {
                $T[$t['id']] = ['n' => $t['n'], 'h' => $t['h'], 'total' => $t['total'], 'caisse' => $t['caisse']];
            }
        }
    }
    foreach ($A as &$a) { $a['t1'] += $T[$a['t1']['id']] ?? []; $a['t2'] += $T[$a['t2']['id']] ?? []; }
    unset($a);
    usort($A, static fn ($x, $y) => [$y['jour'], $x['t1']['h'] ?? '', $x['id']] <=> [$x['jour'], $y['t1']['h'] ?? '', $y['id']]);
    return ['ok' => true, 'du' => $du, 'au' => $au, 'paires' => $A, 'nouvelles' => count(array_filter($A, static fn ($a) => $a['statut'] === 'NEW')),
        'paiementDifferent' => count(array_filter($A, static fn ($a) => $a['paiementDifferent'])), 'joursSansDetail' => $sansDetail, 'magasin' => true];
}

/** GET /dashboard/caisse/compte — les paires à vérifier des 30 derniers jours (le rail) ; rien sans le compte du magasin. */
function ep_caisse_compte(int $shop): array
{
    if (!caiMagasin()) { return ['ok' => true, 'aVerifier' => null]; }
    // B5 (05/12/2026, audit complet, part 4) : le jeton d'un autre magasin ne compte pas ses paires ici.
    if (tfaBonMagasin($shop, 'le Contrôle') !== null) { http_response_code(200); return ['ok' => true, 'aVerifier' => null]; }
    [$A] = caiControleLu(date('Y-m-d', strtotime('-29 days')), date('Y-m-d'), ['status' => 'NEW']);
    return ['ok' => true, 'aVerifier' => $A === null ? null : count(array_filter($A, static fn ($a) => $a['statut'] === 'NEW'))];
}

/**
 * GET /dashboard/caisse/document?type=recu|correction|controle&id= — la pièce au gabarit des documents (version A,
 * panel/src/doc_magasin.php) : une correction, le rapport du Contrôle d'une période ; le reçu d'un ticket facturé est sa
 * facture, recomposée comme aux Factures ; celui d'un ticket non facturé est composé depuis le ticket (caiDocRecu,
 * 05/12/2026 : jusque-là l'original TF Buddy, décision 3 du 03/12/2026). `original=1` sert toujours l'original TF Buddy.
 */
function ep_caisse_document(): void
{
    $json = static function (int $code, string $msg): void {
        http_response_code($code); header('Content-Type: application/json; charset=utf-8'); echo json_encode(['error' => $msg], JSON_UNESCAPED_UNICODE); exit;
    };
    $shop = achShop(); $id = (int) ($_GET['id'] ?? 0); $type = (string) ($_GET['type'] ?? '');
    $original = !empty($_GET['original']);
    if ($shop <= 0 || !in_array($type, ['recu', 'correction', 'controle'], true) || ($type !== 'controle' && $id <= 0)) { $json(400, 'document inconnu'); }
    if (!class_exists('PanelApi') || !PanelApi::configured()) { $json(503, 'TF Buddy n’est pas configuré au cockpit'); }
    @set_time_limit(90);
    if ($type === 'recu') {
        [$o, $r] = caiTicketBrut($shop, $id);
        if ($o === null) { $json(!empty($r['refus']) ? 403 : 404, 'ce ticket n’est pas celui du magasin'); }
        $fac = (int) ($o['id_invoice'] ?? 0);
        // Un différé pas encore facturé n'a pas de reçu : le panel ne le propose pas (transaction.view.php, `deferral_payment`),
        // et TF Buddy rend un ticket sans mode de paiement (04/12/2026, audit fonctionnel, part 3, différent 1). Sa pièce sera la facture.
        if ($fac <= 0 && !empty($o['deferral_payment'])) { $json(409, 'Ce ticket est en paiement différé : il n’a pas de reçu, sa pièce sera la facture (Factures › À facturer).'); }
        if ($fac <= 0) {
            // Le reçu d'un ticket non facturé, composé au gabarit (05/12/2026, Sam : « refaire l'ux du fichier » ; maquette
            // docs/maquettes/demandes-2026-12-05/ticket-de-caisse). L'original TF Buddy à côté (`original=1`), et servi à sa
            // place quand une ligne n'a pas de taux ou que les lignes ne retombent pas sur le total (caiRecu → null).
            $nom = dmFichier('Ticket', (string) ($o['ticket_key'] ?? '') ?: (string) $id);
            if ($original) { dmOriginal('/transactions/' . $id . '/receipt', $nom); }
            $rc = caiRecu($o, caiTauxDesLignes($o, $id));
            if ($rc === null) { dmOriginal('/transactions/' . $id . '/receipt', $nom); }
            $doc = caiDocRecu($rc, dmMagasin($shop));
            dmSortie($doc['html'], $nom, $doc['pied'], 'fr');
        }
        [$f] = function_exists('facFactureBrute') ? facFactureBrute($shop, $fac, '?include=products&with_corrections=1') : [null];
        $nom = dmFichier('Facture', is_array($f) ? pclTexte($f['invoice_number'] ?? '') ?: (string) $fac : (string) $fac);
        // A2 et décision 12 (05/12/2026, audit complet) : l'original porte le nom du composé, sans suffixe.
        if ($original || !is_array($f)) { dmOriginal('/invoices/' . $fac . '/document?lang=fr', $nom); }
        // B6 (05/12/2026, audit complet, part 4) : ses tickets (numéro, heure, paiement), comme la même pièce aux Factures.
        [$dT] = achLire('/invoices/' . $fac . '/transactions', 20);
        $doc = facDocFacture($f, dmMagasin($shop), 'fr', achListe($dT));
        if ($doc === null) { dmOriginal('/invoices/' . $fac . '/document?lang=fr', $nom); }
        dmSortie($doc['html'], $nom, $doc['pied'], 'fr');
    }
    if ($type === 'correction') {
        [$c, $r] = caiCorrectionLue($shop, $id);
        if ($c === null) { $json(!empty($r['refus']) ? 403 : 404, 'cette correction n’est pas celle du magasin'); }
        $nom = dmFichier('Correction', $c['numero'] ?: (string) $id);
        if ($original) { dmOriginal('/sales-corrections/' . $id . '/document', $nom); }   // A2
        $m = dmMagasin($shop);
        $doc = caiDocCorrection($c, $m);
        dmSortie($doc['html'], $nom, $doc['pied'], 'fr');
    }
    $p = caiPeriode($_GET['du'] ?? '', $_GET['au'] ?? '', date('Y-m-d'));
    if ($p === null) { $json(400, 'une période de ' . CAI_JOURS_MAX . ' jours au plus'); }
    if (!caiMagasin()) { $json(403, 'le rapport du Contrôle ne répond qu’au compte TF Buddy du magasin'); }
    // B5 (05/12/2026, audit complet, part 4) : pas le rapport d'un autre magasin, ni l'original ni le composé.
    if (tfaBonMagasin($shop, 'le Contrôle') !== null) { $json(403, 'Le compte TF Buddy connecté est celui d’un autre magasin : connectez celui de ce magasin.'); }
    $nom = dmFichier('Controle', $p[0], $p[1]);
    // Les filtres de l'écran : l'original les passe à TF Buddy comme le panel, le composé garde les mêmes paires que l'écran.
    $f = caiFiltresControle($_GET);
    if ($original) { dmOriginal('/panel/sales-anomalies/report.pdf?' . http_build_query(['date_from' => $p[0], 'date_to' => $p[1]] + caiFiltresTfb($f)), $nom); }   // A2
    $_GET['du'] = $p[0]; $_GET['au'] = $p[1];
    $R = ep_caisse_controle($shop);
    if (empty($R['ok'])) { $json(502, 'TF Buddy ne rend pas le Contrôle de cette période.'); }
    $R['paires'] = caiFiltrerPaires($R['paires'], $f);
    $R['nouvelles'] = count(array_filter($R['paires'], static fn ($a) => $a['statut'] === 'NEW'));
    $R['paiementDifferent'] = count(array_filter($R['paires'], static fn ($a) => $a['paiementDifferent']));
    $R['filtre'] = caiFiltresTexte($f);
    $m = dmMagasin($shop);
    $doc = caiDocControle($R, $m);
    dmSortie($doc['html'], $nom, $doc['pied'], 'fr', true);
}

/** « 03/12/2026 à 14:05 » pour « 2026-12-03 14:05 ». */
function caiDocLe(string $s): string
{
    $j = dmDate(substr($s, 0, 10)); $h = caiHeure($s);
    return trim($j . ($h !== '' ? ' à ' . $h : ''));
}

/**
 * Le taux de TVA de chaque ligne d'un ticket qui ne le porte pas (`item_tax_perc` absent de `/transactions/{id}?include=
 * products`) : celui que `correction-state` fige (`item_tax_perc_snapshot`), par `id` de ligne. [id de ligne => taux] ;
 * [] quand toutes les lignes portent le leur (pas d'appel de plus).
 */
function caiTauxDesLignes(array $o, int $id): array
{
    $manque = false;
    foreach (achListe($o['products'] ?? []) as $p) { if (!is_numeric($p['item_tax_perc'] ?? null)) { $manque = true; break; } }
    if (!$manque) { return []; }
    [$d] = achLire('/transactions/' . $id . '/correction-state', 20);
    $e = achObjet($d);
    $T = [];
    foreach (achListe($e['items'] ?? []) as $i) {
        if (is_numeric($i['id_transaction_product'] ?? null) && is_numeric($i['item_tax_perc_snapshot'] ?? null)) { $T[(int) $i['id_transaction_product']] = (float) $i['item_tax_perc_snapshot']; }
    }
    return $T;
}

/**
 * Le reçu d'un ticket non facturé, depuis le ticket de TF Buddy (`/transactions/{id}?include=products`). Fonction pure.
 * La TVA est refaite par taux sur le TTC des lignes (base = TTC × 100 ÷ (100 + taux), au centime), jamais lue dans
 * `total_tax_value_after_discount` (TF Buddy y écrit TTC × taux, B2). → null (l'original est servi) si le ticket n'a pas
 * de ligne, si une ligne n'a pas de taux, ou si les lignes ne retombent pas sur le total du ticket (à 2 cents près).
 *
 * @param array<int,float> $taux le taux d'une ligne qui ne le porte pas, par `id` de ligne (caiTauxDesLignes)
 */
function caiRecu(array $o, array $taux = []): ?array
{
    $P = achListe($o['products'] ?? []);
    if ($P === []) { return null; }
    $L = []; $somme = 0.0; $remise = 0.0; $parTaux = [];
    foreach ($P as $p) {
        $t = is_numeric($p['item_tax_perc'] ?? null) ? (float) $p['item_tax_perc'] : ($taux[(int) ($p['id'] ?? 0)] ?? null);
        if ($t === null || $t < 0 || $t > 30) { return null; }
        $l = caiLigne($p);
        $L[] = $l + ['tva' => $t];
        $somme += $l['total']; $remise += $l['remise'];
        $k = (string) $t; $parTaux[$k] = ($parTaux[$k] ?? 0.0) + $l['total'];
    }
    $total = round((float) ($o['total_gross_amount_after_discount'] ?? $o['total_gross_amount'] ?? $somme), 2);
    if (abs(round($somme, 2) - $total) > 0.02) { return null; }
    ksort($parTaux, SORT_NUMERIC);
    $V = [];
    foreach ($parTaux as $k => $ttc) {
        $ttc = round($ttc, 2); $base = round($ttc * 100 / (100 + (float) $k), 2);
        $V[] = ['taux' => (float) $k, 'base' => $base, 'tva' => round($ttc - $base, 2), 'ttc' => $ttc];
    }
    $ts = (string) ($o['insert_time'] ?? $o['insert_timestamp'] ?? '');
    $idCl = (int) ($o['id_client'] ?? 0);
    $f = is_array($o['correction_flags'] ?? null) ? $o['correction_flags'] : [];
    return ['cle' => (string) ($o['ticket_key'] ?? '') ?: (string) ($o['id'] ?? ''), 'le' => $ts,
        'paiement' => caiPaiement(is_numeric($o['id_payment_type'] ?? null) ? (int) $o['id_payment_type'] : null, !empty($o['deferral_payment'])),
        'client' => $idCl > 0 ? (trim((string) ($o['client_name'] ?? '')) ?: 'client n° ' . $idCl) : '',
        'lignes' => $L, 'tva' => $V, 'remise' => round($remise, 2), 'total' => $total,
        'corrige' => !empty($f['is_fully_corrected']) || (int) ($o['active_corrections_count'] ?? $o['corrections_count'] ?? 0) > 0];
}

/**
 * Le reçu (A4, version A) : l'émetteur, la date et le paiement, les lignes (la remise et le taux seulement s'ils disent
 * quelque chose : une remise, plusieurs taux), puis Total HT, la TVA de chaque taux et le total payé.
 */
function caiDocRecu(array $r, array $m): array
{
    $pct = static fn (float $t) => dmPct($t, abs($t - round($t)) < 1e-9 ? 0 : 1);
    $avecRemise = $r['remise'] > 0; $plusieurs = count($r['tva']) > 1;
    $R = [];
    foreach ($r['lignes'] as $l) {
        $R[] = array_merge([$l['nom'], dmQ($l['q']), dmEur($l['pu'])], $avecRemise ? [$l['remise'] > 0 ? '−' . dmEur($l['remise']) : ''] : [],
            $plusieurs ? [$pct($l['tva'])] : [], [dmEur($l['total'])]);
    }
    $cols = array_merge([['Produit', '', null], ['Qté', 'num', 14], ['Prix', 'num', 22]], $avecRemise ? [['Remise', 'num', 22]] : [],
        $plusieurs ? [['TVA', 'num', 14]] : [], [['Montant', 'num', 24]]);
    $T = [['Total HT', dmEur(array_sum(array_column($r['tva'], 'base')))]];
    foreach ($r['tva'] as $v) { $T[] = ['TVA ' . $pct($v['taux']), dmEur($v['tva'])]; }
    $T[] = [in_array($r['paiement'], ['non payé', '—'], true) ? 'Total' : 'Total payé', dmEur($r['total']), true];
    $corps = dmParties(dmEmetteur($m, 'fr'), $r['client'] !== '' ? dmPartie('Client', $r['client'], []) : '')
        . dmRefs([['Date', caiDocLe($r['le'])], ['Paiement', in_array($r['paiement'], ['non payé', '—'], true) ? '' : $r['paiement']]])
        . dmTable($cols, $R) . dmTotaux($T)
        . ($r['corrige'] ? dmNote('Ce ticket a été corrigé depuis : les corrections sont dans Caisse › Corrections.') : '');
    $pied = dmPied($m, 'Reçu du ticket ' . $r['cle'], 'fr');
    return ['html' => dmDoc(['lang' => 'fr', 'type' => 'Reçu', 'refs' => 'Ticket ' . $r['cle'], 'corps' => $corps, 'pied' => $pied, 'titre' => 'Reçu ' . $r['cle']]), 'pied' => $pied];
}

/** Une correction de vente (A4, version A) : ce qui a été rendu, sur quel ticket, comment, pourquoi, et son historique. */
function caiDocCorrection(array $c, array $m): array
{
    $statut = ['reglee' => ['réglée', 'ok'], 'annulee' => ['annulée', 'ko']][$c['statut']] ?? [$c['statut'], 'att'];
    // Ce que le détail du panel porte aussi (04/12/2026, audit fonctionnel, part 3, différent 3) : l'employé, ce que devient
    // le produit, la TVA et le net de chaque ligne ; les paiements dans les mots de la liste (caiCorrectionDetail).
    $offert = array_filter($c['lignes'], static fn ($l) => $l['offert'] > 0) !== [];
    $R = [];
    foreach ($c['lignes'] as $l) {
        $R[] = array_merge([$l['nom'], $l['tva'] !== null ? dmPct($l['tva'], abs($l['tva'] - round($l['tva'])) < 1e-9 ? 0 : 1) : '—', dmQ($l['vendu']), dmQ($l['rendu'])],
            $offert ? [$l['offert'] > 0 ? dmQ($l['offert']) : ''] : [], [dmEur($l['pu']), $l['net'] !== null ? dmEur($l['net']) : '—', dmEur($l['montant'])]);
    }
    $ht = $c['net'] ?? round($c['montant'] - $c['tva'], 2);
    $disp = ['WASTE' => 'mis au rebut', 'CUSTOMER_KEEPS_PRODUCT' => 'le client le garde', 'RETURN_TO_STOCK' => 'remis en stock'][$c['produit'] ?? ''] ?? '';
    $corps = dmParties(dmEmetteur($m, 'fr'), dmPartie('Vente d’origine', 'Ticket ' . ($c['ticket'] !== '' ? $c['ticket'] : 'n° ' . $c['transaction']),
            [$c['venteLe'] !== '' ? 'du ' . caiDocLe($c['venteLe']) : '', $c['payeEn'] !== '' ? 'payée en ' . $c['payeEn'] : '']))
        . dmRefs([['Correction', $c['numero']], ['Date', caiDocLe($c['le'])], ['Faite par', $c['par'] ?? ''], ['État', $statut[0]]])
        . dmRefs([['Rendu en', $c['rendu']], ['Le produit', $disp]])
        . dmTable(array_merge([['Produit', '', null], ['TVA', 'num', 14], ['Vendu', 'num', 14], ['Rendu', 'num', 14]], $offert ? [['Offert', 'num', 14]] : [],
            [['PU TTC', 'num', 20], ['HT', 'num', 20], ['Montant', 'num', 22]]), $R, 'Aucune ligne.')
        . dmTotaux([['Total HT', dmEur($ht)], ['TVA', dmEur($c['tva'])], [$c['statut'] === 'annulee' ? 'Montant (annulé)' : 'Total rendu', dmEur($c['montant']), true]]);
    $H = [];
    $types = ['CREATED' => 'créée', 'SETTLED' => 'réglée', 'CANCELLED' => 'annulée', 'REFUNDED' => 'remboursée'];
    foreach ($c['historique'] as $e) {
        $H[] = [caiDocLe($e['le']), $types[$e['type']] ?? mb_strtolower($e['type']), $e['motif'], $e['effet'] != 0 ? dmEur(abs($e['effet'])) : ''];
    }
    if ($H !== []) { $corps .= dmTitre('Historique') . dmTable([['Quand', '', 36], ['Quoi', '', 26], ['Motif', '', null], ['Montant', 'num', 24]], $H); }
    $pied = dmPied($m, 'Correction ' . $c['numero'], 'fr');
    return ['html' => dmDoc(['lang' => 'fr', 'type' => 'Correction de vente', 'refs' => $c['numero'] . ($c['ticket'] !== '' ? ' · ticket ' . $c['ticket'] : ''), 'corps' => $corps,
        'pied' => $pied, 'titre' => 'Correction ' . $c['numero']]), 'pied' => $pied];
}

/** Le rapport du Contrôle d'une période (A4 paysage) : les paires de tickets semblables, leurs tickets, leur état. */
function caiDocControle(array $R, array $m): array
{
    $types = ['exact' => 'mêmes produits, mêmes quantités', 'qte' => 'mêmes produits, autres quantités', 'un' => 'un produit d’écart', 'autre' => 'semblables'];
    $etats = ['NEW' => ['à vérifier', 'ko'], 'REVIEWED' => ['vérifiée', 'ok'], 'CONFIRMED' => ['confirmée', 'ko'], 'FALSE_POSITIVE' => ['fausse alerte', 'mut'], 'IGNORED' => ['ignorée', 'mut']];
    $tk = static function (array $t): array {
        $l = trim((isset($t['n']) ? 'n° ' . $t['n'] : 'ticket ' . $t['id']) . (isset($t['h']) && $t['h'] !== '' ? ' · ' . $t['h'] : ''));
        return ['t' => $l, 's' => trim((isset($t['total']) ? dmEur((float) $t['total']) : '') . ' · ' . $t['paiement'], ' ·')];
    };
    $L = [];
    foreach ($R['paires'] as $a) {
        $e = $etats[$a['statut']] ?? [$a['statut'], 'mut'];
        $ecart = $a['ecart'] !== null ? ($a['ecart'] >= 60 ? intdiv($a['ecart'], 60) . ' min' : $a['ecart'] . ' s') : '';
        $L[] = [dmDate($a['jour']), $tk($a['t1']), $tk($a['t2']), $ecart, ['t' => $types[$a['type']] ?? $a['type'], 's' => $a['resume']],
            $a['paiementDifferent'] ? ['t' => 'différent', 'c' => 'ko'] : 'pareil', $a['par'], $a['score'] !== null ? (string) $a['score'] : '', ['t' => $e[0], 'c' => $e[1]]];
    }
    $corps = dmTuiles([['Paires', (string) count($R['paires'])], ['À vérifier', (string) $R['nouvelles'], $R['nouvelles'] > 0 ? 'ko' : null],
            ['Paiement différent', (string) $R['paiementDifferent'], $R['paiementDifferent'] > 0 ? 'ko' : null]])
        . dmTable([['Jour', '', 22], ['Premier ticket', '', 34], ['Second ticket', '', 34], ['Écart', 'num', 16], ['Ressemblance', '', null], ['Paiement', '', 20],
            ['Vendeur', '', 30], ['Score', 'num', 14], ['État', '', 24]], $L, ($R['filtre'] ?? '') !== '' ? 'Aucune paire de tickets semblables sur la période, avec ces filtres.' : 'Aucune paire de tickets semblables sur la période.')
        . dmNote('Le Contrôle de TF Buddy rapproche les tickets d’un même jour qui se ressemblent (produits, quantités, minutes d’écart). Une paire n’est pas une faute : elle se vérifie.'
            . (($R['joursSansDetail'] ?? 0) > 0 ? ' Heure, numéro et montant des tickets lus sur les 14 jours les plus récents qui portent des paires : ' . $R['joursSansDetail'] . ' jour' . ($R['joursSansDetail'] > 1 ? 's plus anciens restent' : ' plus ancien reste') . ' sans ce détail.' : ''));
    // D2 (05/12/2026, audit complet, part 4) : « au » plutôt que « → », que Gotham n'a pas (police de secours dans le PDF).
    $per = 'du ' . dmDate($R['du']) . ($R['au'] !== $R['du'] ? ' au ' . dmDate($R['au']) : '');
    $pied = dmPied($m, 'Contrôle ' . $per, 'fr');
    $filtre = (string) ($R['filtre'] ?? '');
    return ['html' => dmDoc(['lang' => 'fr', 'type' => 'Contrôle de la caisse', 'refs' => $per . ($filtre !== '' ? ' · ' . $filtre : '') . ' · ' . ($m['nom'] ?? ''), 'corps' => $corps, 'pied' => $pied,
        'titre' => 'Contrôle ' . $per, 'paysage' => true]), 'pied' => $pied];
}

/* ── Les écritures ──────────────────────────────────────────────────────────────────────────────────────────────── */

/** Ce qui est à un autre magasin : ni lu ni changé d'ici. */
function caiPasAMoi(string $t): array { http_response_code(404); return ['error' => $t]; }

/** POST /dashboard/caisse/{action}. */
function wr_caisse(string $action): array
{
    $b = body();
    $shop = achShop($b);
    if ($shop <= 0) { return achMauvaisShop(); }
    $mal = static function (string $m): array { http_response_code(400); return ['error' => $m]; };
    $emp = achEmploye();
    @set_time_limit(60);
    $id = (int) ($b['id'] ?? 0);
    switch ($action) {
        case 'rattacher':
        case 'facture':
        case 'remarque': {
            if ($id <= 0) { return $mal('ticket manquant'); }
            $quoi = ['rattacher' => 'rattacher ce ticket à un client', 'facture' => 'changer « facture requise »', 'remarque' => 'noter une remarque'][$action];
            if ($emp === null) { return achSansMagasin($quoi); }
            if (($x = tfaBonMagasin($shop, $quoi)) !== null) { return $x; }
            [$o, $r] = caiTicketBrut($shop, $id, false);
            if ($o === null) { return $r['code'] >= 200 && $r['code'] < 300 ? caiPasAMoi('Ce ticket n’est pas celui du magasin.') : achEchec($r, 'la lecture du ticket'); }
            if ($action !== 'remarque' && (int) ($o['id_invoice'] ?? 0) > 0) { http_response_code(409); return ['error' => 'Ce ticket est déjà facturé : son client et sa facture ne changent plus.']; }
            if ($action === 'rattacher') {
                $cl = (int) ($b['client'] ?? 0);
                if ($cl < 0) { return $mal('client inconnu'); }
                if ($cl > 0) {
                    $connu = static fn (bool $frais) => isset((pclListe($shop, 'b2b', $frais) ?? [])[$cl]) || isset((pclListe($shop, 'b2c', $frais) ?? [])[$cl]);
                    if (!$connu(false) && !$connu(true)) { return $mal('ce client n’est pas un client du magasin'); }
                }
                // Comme le panel (transaction.view.php : assignTicket, puis setInvoicingStatus) : le client seul, puis
                // « facture requise » à part et seulement s'il change (04/12/2026, audit fonctionnel, part 3, confort 4).
                // Sans client, « facture requise » tombe d'abord : un ticket à facturer n'est jamais laissé sans client.
                $wbi = array_key_exists('facture', $b) ? (!empty($b['facture']) && $cl > 0 ? 1 : 0) : null;
                if ($wbi !== null && $wbi === (empty($o['will_be_invoiced']) ? 0 : 1)) { $wbi = null; }
                $envois = $cl > 0 ? array_merge([['id_client' => $cl]], $wbi !== null ? [['will_be_invoiced' => $wbi]] : [])
                    : array_merge($wbi !== null ? [['will_be_invoiced' => 0]] : [], [['id_client' => null]]);
            } elseif ($action === 'facture') {
                if (!empty($b['facture']) && (int) ($o['id_client'] ?? 0) <= 0) { return $mal('rattachez d’abord le ticket à un client'); }
                $envois = [['will_be_invoiced' => !empty($b['facture']) ? 1 : 0]];
            } else {
                $envois = [['remark' => achTxt($b['remarque'] ?? '', 255)]];
            }
            $fait = [];
            foreach ($envois as $corps) {
                [$ok, $r] = tfaEcrireMagasin('PATCH', '/transactions/' . $id, $corps);
                if (!$ok) {
                    $e = tfaEchecMagasin($r, $quoi, CAI_ERREURS);
                    if ($fait === []) { return $e; }
                    // La première écriture est faite, la seconde non : le dire, sans la rejouer.
                    tfaJournal('caisse', $shop, $action . ' ticket ' . $id . ' ' . json_encode(array_merge(...$fait), JSON_UNESCAPED_UNICODE) . ' (en partie)');
                    $deja = array_key_exists('id_client', $fait[0]) ? 'Le ticket est rattaché à son client ; « facture requise » n’a pas changé. ' : '« Facture requise » est retirée ; le ticket garde son client. ';
                    return array_merge($e, ['error' => $deja . ($e['error'] ?? ''), 'relire' => true]);
                }
                $fait[] = $corps;
            }
            $corps = array_merge(...$fait);
            tfaJournal('caisse', $shop, $action . ' ticket ' . $id . ' ' . json_encode($corps, JSON_UNESCAPED_UNICODE));
            [$o2] = caiTicketBrut($shop, $id, false);
            return ['ok' => true, 'ticket' => caiTicket($o2 ?? array_merge($o, $corps))];
        }
        case 'corriger': {
            if ($id <= 0) { return $mal('ticket manquant'); }
            $motif = achTxt($b['motif'] ?? '', 500);
            if (mb_strlen($motif) < 3) { return $mal('le motif est obligatoire'); }
            $rb = (int) ($b['rembourse'] ?? 0);
            if (!in_array($rb, CAI_REMBOURSEMENTS, true)) { return $mal('rembourser en espèces, carte ou webshop'); }
            $disp = strtoupper((string) ($b['produit'] ?? 'WASTE'));
            if (!in_array($disp, CAI_DISPOSITIONS, true)) { return $mal('ce que devient le produit est inconnu'); }
            if ($emp === null) { return achSansMagasin('corriger un ticket'); }
            if (($x = tfaBonMagasin($shop, 'corriger un ticket')) !== null) { return $x; }
            [$o, $r] = caiTicketBrut($shop, $id, false);
            if ($o === null) { return $r['code'] >= 200 && $r['code'] < 300 ? caiPasAMoi('Ce ticket n’est pas celui du magasin.') : achEchec($r, 'la lecture du ticket'); }
            [$d, $r] = achLire('/transactions/' . $id . '/correction-state', 20);
            $e = achObjet($d);
            if ($e === null) { return achEchec($r, 'la lecture de ce qui reste à rendre'); }
            $etat = caiEtat($e);
            if ($etat['bloque'] !== null) { http_response_code(409); return ['error' => 'Ce ticket ne se corrige pas ici : ' . $etat['bloque'] . '.', 'relire' => true]; }
            [$items, $err] = caiCorrectionItems($etat, is_array($b['lignes'] ?? null) ? $b['lignes'] : [], is_array($b['offerts'] ?? null) ? $b['offerts'] : []);
            if ($err !== null) { return $mal($err); }
            $corps = ['reason' => $motif, 'id_refund_payment_type' => $rb, 'disposition' => $disp, 'idempotency_key' => caiCle($b['cle'] ?? ''), 'items' => $items];
            [$ok, $r] = tfaEcrireMagasin('POST', '/transactions/' . $id . '/corrections', $corps);
            if (!$ok) { return tfaEchecMagasin($r, 'cette correction', CAI_ERREURS); }
            $c = achObjet($r['corps'] ?? null) ?? [];
            $h = is_array($c['header'] ?? null) ? $c['header'] : $c;
            tfaJournal('caisse', $shop, 'correction du ticket ' . $id . ' (' . count($items) . ' ligne(s), ' . caiPaiement($rb) . ') : ' . $motif);
            return ['ok' => true, 'correction' => ['id' => (int) ($h['id'] ?? $h['id_sales_correction'] ?? 0), 'numero' => (string) ($h['correction_number'] ?? '')],
                'montant' => caiValeur($etat, $items)];
        }
        case 'annuler': {
            if ($id <= 0) { return $mal('correction manquante'); }
            $motif = achTxt($b['motif'] ?? '', 500);
            if (mb_strlen($motif) < 3) { return $mal('le motif est obligatoire'); }
            if ($emp === null) { return achSansMagasin('annuler une correction'); }
            if (($x = tfaBonMagasin($shop, 'annuler une correction')) !== null) { return $x; }
            [$c, $r] = caiCorrectionLue($shop, $id);
            if ($c === null) { return !empty($r['autre']) ? caiPasAMoi('Cette correction n’est pas celle du magasin.') : achEchec($r, 'la lecture de la correction'); }
            if ($c['statut'] !== 'reglee') { http_response_code(409); return ['error' => 'Cette correction est déjà annulée.', 'relire' => true]; }
            [$ok, $r] = tfaEcrireMagasin('POST', '/sales-corrections/' . $id . '/cancel', ['reason' => $motif]);
            if (!$ok) { return tfaEchecMagasin($r, 'l’annulation de cette correction', CAI_ERREURS); }
            tfaJournal('caisse', $shop, 'correction ' . ($c['numero'] ?: $id) . ' annulée : ' . $motif);
            return ['ok' => true, 'numero' => $c['numero']];
        }
        case 'analyser': {
            $p = caiPeriode($b['du'] ?? '', $b['au'] ?? '', date('Y-m-d'));
            if ($p === null) { return $mal('une période de ' . CAI_JOURS_MAX . ' jours au plus'); }
            $fen = (int) ($b['fenetre'] ?? 3);
            // Jusqu'à une heure (04/12/2026, audit A, confort 18 : le panel n'a pas de plafond ; une heure garde l'analyse lisible).
            if ($fen < 1 || $fen > 60) { return $mal('une fenêtre de 1 à 60 minutes'); }
            if ($emp === null) { return achSansMagasin('lancer l’analyse'); }
            if (($x = tfaBonMagasin($shop, 'lancer l’analyse')) !== null) { return $x; }
            [$ok, $r] = tfaEcrireMagasin('POST', '/panel/sales-anomalies/detect', ['date_from' => $p[0], 'date_to' => $p[1], 'window_minutes' => $fen, 'dry_run' => false], 90);
            if (!$ok) { return tfaEchecMagasin($r, 'l’analyse'); }
            $c = is_array($r['corps'] ?? null) ? $r['corps'] : [];
            $s = $c['data']['data']['summary'] ?? $c['data']['summary'] ?? $c['summary'] ?? [];
            tfaJournal('caisse', $shop, 'analyse du Contrôle du ' . $p[0] . ' au ' . $p[1] . ' (' . $fen . ' min)');
            return ['ok' => true, 'du' => $p[0], 'au' => $p[1], 'trouvees' => (int) ($s['detected'] ?? 0), 'nouvelles' => (int) ($s['created'] ?? 0),
                'dejaVues' => (int) ($s['duplicates_skipped'] ?? 0), 'comparees' => (int) ($s['pairs_evaluated'] ?? 0)];
        }
        case 'statut': {
            if ($id <= 0) { return $mal('paire manquante'); }
            $st = strtoupper((string) ($b['statut'] ?? ''));
            if (!in_array($st, CAI_STATUTS, true)) { return $mal('statut inconnu'); }
            if ($emp === null) { return achSansMagasin('changer le statut d’une paire'); }
            if (($x = tfaBonMagasin($shop, 'changer le statut d’une paire')) !== null) { return $x; }
            [$ok, $r] = tfaEcrireMagasin('PATCH', '/panel/sales-anomalies/' . $id . '/status', ['status' => $st]);
            if (!$ok) { return tfaEchecMagasin($r, 'ce statut'); }
            tfaJournal('caisse', $shop, 'paire ' . $id . ' : ' . $st);
            return ['ok' => true, 'id' => $id, 'statut' => $st];
        }
    }
    http_response_code(404);
    return ['error' => 'action inconnue'];
}

/* ── Le résumé du jour (04/12/2026, audit A, gênants 13 et 14) ───────────────────────────────────────────────────
 * Le « Podsumowanie dnia » du panel TF Buddy dit deux choses que l'Opérationnel ne disait pas : la part sur place, à
 * emporter et en livraison (les tickets de `hourly-distribution`), et pourquoi le coût matière d'un jour est incomplet
 * (`daily-summary` › `cost_complete`, `cost_details`). Lu à la demande, rien n'est gardé ; des noms de produits et des
 * nombres seulement. */

/** Les raisons d'un coût incomplet, avec les mots du panel TF Buddy (statistic.json, fr). */
const CAI_COUT_RAISONS = [
    'INCOMPLETE_SNAPSHOT' => 'le coût enregistré à la vente est incomplet',
    'PERSONALIZATION_COST_MISSING' => 'le coût du supplément de personnalisation manque',
    'WEIGHTED_COST_MISSING' => 'le coût du produit pesé manque',
    'HISTORICAL_RECIPE_COST_MISSING' => 'le coût de la recette à la date de vente manque',
    'RECIPE_NOT_CONFIGURED' => 'la recette n’est pas configurée',
    'INVALID_PACKAGE_MATERIAL' => 'un emballage est invalide',
    'COST_CALCULATION_FAILED' => 'le calcul du coût a échoué à la vente',
    'INVALID_PRODUCT_PORTION' => 'la portion n’est pas bien configurée',
];

/** Le nom d'une portion de TF Buddy en clair (04/12/2026, reste du lot 3 : « ONE_HALF » devient « 1/2 », les mots du panel,
 *  product-sale-diagnostics.js) ; un code inconnu reste tel quel. Fonction pure. */
function caiPortion(string $t): ?string
{
    $t = mb_substr(trim($t), 0, 40);
    if ($t === '') { return null; }
    return ['ONE_HALF' => '1/2', 'ONE_QUARTER' => '1/4', 'ONE_EIGHTH' => '1/8', 'THREE_QUARTERS' => '3/4', 'ONE_THIRD' => '1/3', 'TWO_THIRDS' => '2/3', 'ONE_SIXTH' => '1/6',
        'WHOLE' => 'entier', 'WEIGHT' => 'au poids'][strtoupper($t)] ?? $t;
}

/** Sur place, à emporter, livraison : les tickets du jour, sommés heure par heure (fonction pure). Null sans aucune heure lisible. */
function caiServiceDe($heures): ?array
{
    $L = is_array($heures) ? (array_is_list($heures) ? $heures : (array) ($heures['data'] ?? $heures['hours'] ?? [])) : [];
    $o = ['surPlace' => 0, 'emporter' => 0, 'livraison' => 0]; $vu = false;
    foreach ($L as $h) {
        if (!is_array($h)) { continue; }
        foreach (['surPlace' => 'eat_in_qty', 'emporter' => 'take_away_qty', 'livraison' => 'delivery_qty'] as $k => $c) {
            if (is_numeric($h[$c] ?? null)) { $o[$k] += max(0, (int) round((float) $h[$c])); $vu = true; }
        }
    }
    return $vu ? $o : null;
}

/** Le coût matière d'un jour : complet, ou ce qui manque et pourquoi (fonction pure ; douze produits au plus). */
function caiCoutDe($d): array
{
    $d = is_array($d) ? $d : [];
    if (($d['cost_complete'] ?? true) !== false) { return ['complet' => true]; }
    $x = is_array($d['cost_details'] ?? null) ? $d['cost_details'] : [];
    $n = static fn ($v) => is_numeric($v) ? (int) $v : null;
    $P = [];
    foreach (array_slice(array_values(array_filter((array) ($x['issues'] ?? []), 'is_array')), 0, 12) as $i) {
        $codes = array_values(array_unique(array_filter(array_merge([strtoupper(pclTexte($i['reason'] ?? ''))],
            array_map(static fn ($e) => strtoupper(trim(explode(':', (string) $e)[0])), array_filter((array) ($i['configuration_errors'] ?? []), 'is_scalar'))))));
        $R = array_values(array_unique(array_map(static fn ($c) => CAI_COUT_RAISONS[$c] ?? 'une erreur de configuration du coût', $codes)));
        foreach (array_slice(array_filter((array) ($i['missing_materials'] ?? []), 'is_array'), 0, 4) as $mm) {
            $nm = trim(strip_tags(pclTexte($mm['name'] ?? '')));
            if ($nm !== '') { $R[] = 'la valeur de « ' . mb_substr($nm, 0, 80) . ' » manque'; }
        }
        $P[] = ['produit' => mb_substr(trim(strip_tags(pclTexte($i['product_name'] ?? ''))) ?: 'produit n° ' . (int) ($i['product_id'] ?? 0), 0, 120),
            'portion' => caiPortion(pclTexte($i['portion_type'] ?? '')), 'lignes' => $n($i['line_count'] ?? null), 'raisons' => $R];
    }
    return ['complet' => false, 'lignes' => $n($x['line_count'] ?? null), 'connues' => $n($x['known_line_count'] ?? null), 'manquantes' => $n($x['unknown_line_count'] ?? null),
        'produits' => $P, 'plus' => max(0, count((array) ($x['issues'] ?? [])) - count($P))];
}

/**
 * La première et la dernière vente de chaque vendeur du jour (04/12/2026, audit A, confort 26 ; le panel :
 * `statistics/sales/employees/{date}`, `first_sale_time`, `last_sale_time`), rangées par première vente. Le nom affiché et
 * deux heures, rien d'autre. Fonction pure ; null sans aucune heure lisible.
 */
function caiVendeursDe($e): ?array
{
    $L = is_array($e) ? (array_is_list($e) ? $e : (array) ($e['data'] ?? $e['employees'] ?? [])) : [];
    $out = [];
    foreach ($L as $x) {
        if (!is_array($x)) { continue; }
        $de = caiHeure($x['first_sale_time'] ?? ''); $a = caiHeure($x['last_sale_time'] ?? '');
        if ($de === '' && $a === '') { continue; }
        $out[] = ['nom' => mb_substr(trim(strip_tags(pclTexte($x['display_name'] ?? ''))), 0, 60) ?: 'sans nom', 'de' => $de ?: null, 'a' => $a ?: null];
    }
    usort($out, static fn ($x, $y) => [(string) $x['de'], $x['nom']] <=> [(string) $y['de'], $y['nom']]);
    return $out ? array_slice($out, 0, 12) : null;
}

/** GET /dashboard/caisse/resume-jour?shop=&date= — sur place, à emporter, livraison ; la première et la dernière vente de
 *  chacun. Le coût incomplet et ses raisons n'en sont plus (18/12/2026, Sam : « take from dashboard franchisé » — le magasin
 *  n'y peut rien, ce sont des réglages du réseau) : ils vivent au cockpit, Recettes à corriger › Coût incomplet · TF Buddy
 *  (consultant/src/cout_incomplet.php), qui garde `caiCoutDe` et `CAI_COUT_RAISONS` comme référence des mots. */
function ep_caisse_resume_jour(int $shop): array
{
    $date = achDate($_GET['date'] ?? '') ?? date('Y-m-d');
    $P = achParallele(['h' => '/shops/' . $shop . '/statistics/sales/hourly-distribution/' . $date,
        'e' => '/shops/' . $shop . '/statistics/sales/employees/' . $date], 20);
    $h = $P['h'] ?? null; $e = $P['e'] ?? null;
    return ['ok' => $h !== null || $e !== null, 'date' => $date, 'service' => $h !== null ? caiServiceDe(pclDonnee($h)) : null,
        'vendeurs' => $e !== null ? caiVendeursDe(pclDonnee($e)) : null];
}

function caiRoute(string $method, string $path): ?array
{
    if (!str_starts_with($path, '/dashboard/caisse/')) { return null; }
    if ($method === 'GET' && preg_match('#^/dashboard/caisse/(tickets|ticket|a-corriger|clients|corrections|correction|controle|compte|resume-jour)$#', $path, $m)) {
        $shop = achShop();
        if ($shop <= 0) { return achMauvaisShop(); }
        return match ($m[1]) {
            'tickets' => ep_caisse_tickets($shop), 'ticket' => ep_caisse_ticket($shop), 'a-corriger' => ep_caisse_a_corriger($shop),
            'clients' => ep_caisse_clients($shop), 'corrections' => ep_caisse_corrections($shop), 'correction' => ep_caisse_correction($shop),
            'controle' => ep_caisse_controle($shop), 'compte' => ep_caisse_compte($shop), 'resume-jour' => ep_caisse_resume_jour($shop),
        };
    }
    if ($method === 'POST' && preg_match('#^/dashboard/caisse/(rattacher|facture|remarque|corriger|annuler|analyser|statut)$#', $path, $m)) {
        return wr_caisse($m[1]);
    }
    http_response_code(404);
    return ['error' => 'route inconnue'];
}
