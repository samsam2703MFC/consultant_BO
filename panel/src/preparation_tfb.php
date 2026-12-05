<?php
declare(strict_types=1);

require_once __DIR__ . '/doc_magasin.php';
require_once __DIR__ . '/tfb_appel.php';   // la famille d'appel à TF Buddy (03/12/2026)
require_once __DIR__ . '/commandes_etat.php';   // l'état d'une commande, le même que la Liste (03/12/2026)

/**
 * COMMANDES › PRÉPARATION ET NOUVELLE COMMANDE (03/12/2026, module 6 du transfert de TF Buddy, « fais tout » ;
 * panel/docs/maquettes/preparation-tfb/) : le hub des commandes clients du panel TF Buddy (dépôt ThaiZu/tfb-panel,
 * `controllers/Franchise/PreparationController.php`, `controllers/Client/OrderController.php`, `views/franchise/dashboard.twig`).
 *
 * Tranché (les réponses recommandées, sans attente) :
 *   1. Préparation est une troisième vue de Commandes (Liste · Tournées · Préparation) ; « Nouvelle commande » est un
 *      bouton de la barre de Commandes, qui ouvre la saisie dans cette vue.
 *   2. L'état se fait avancer comme au panel : Nouvelle → En production → Prête, un pas en arrière possible (5 → 1,
 *      2 → 5) ; l'état lu part avec (`expected_status`), TF Buddy refuse si quelqu'un l'a changé (409 : l'écran relit).
 *      Remise et Non retirée restent à la caisse.
 *   3. Une commande du magasin (pas du webshop), nouvelle ou en production, se modifie (date, commentaire, lignes),
 *      change de client ou de bon de commande, se supprime ; payée, ses lignes ne bougent plus et elle ne se supprime pas.
 *      Une commande du webshop se lit seulement (ses réservations, créneaux et paiements ne suivraient pas).
 *   4. Une nouvelle commande : un client du magasin, un retrait à venir, des produits du jour de retrait au prix du
 *      magasin (changeable ligne par ligne, comme au panel) ; le nom, la TVA et le montant viennent du catalogue lu ici,
 *      jamais de l'écran.
 *   5. Les fiches sont composées au gabarit des documents (`doc_magasin.php`) : la fiche de production du jour (les
 *      produits de toutes les commandes à préparer), la fiche de préparation d'une commande, et toutes les fiches du jour
 *      à la suite ; celles d'une tournée et d'un bureau restent les PDF de TF Buddy.
 *   6. L'heure limite de commande se lit et se change (la version lue part avec ; 409 : relire).
 *   7. Le rail garde son nombre (Commandes : à préparer aujourd'hui) ; rien de nouveau au téléphone.
 *   8. Un état, un calcul (03/12/2026, audit des doublons, point 5 ; docs/maquettes/commandes-un-etat) : l'état d'une
 *      commande et « à préparer » viennent de cmdEtat (commandes_etat.php), la règle de la Liste aussi ; « À produire »
 *      additionne les lignes des commandes à préparer de cette règle ; les fiches de préparation, ces commandes-là. Les
 *      changements d'état ne se font qu'ici ; la Liste y renvoie.
 *
 * Tout passe par l'API de TF Buddy, jamais par la base ; rien n'est gardé ici. Les routes `/panel/shops/{s}/franchise/…`
 * ne répondent qu'au compte TF Buddy du magasin (`tfb_magasin.php`) ; toute écriture l'exige, et part avec lui seul, et le
 * bon (04/12/2026, audit fonctionnel : tfaBonMagasin puis tfaEcrireMagasin ; jamais le consultant ni l'admin à sa place).
 *   GET  /dashboard/preparation/{jour, clients, produits, commande}
 *   GET  /dashboard/preparation/document?type=production|fiche|fiches|tournee|bureau
 *   POST /dashboard/preparation/{statut, creer, modifier, client, bon, supprimer, reglages}
 *
 * Préfixe des fonctions : prp.
 */

/** `id_order_status` de TF Buddy → [clé, texte] : les passages et le journal ; l'état montré vient de cmdEtat. */
const PRP_ETATS = [1 => ['nouvelle', 'à préparer'], 5 => ['production', 'en production'], 2 => ['prete', 'prête'], 3 => ['remise', 'remise'], 4 => ['nonretiree', 'pas retirée']];
/** Les passages que TF Buddy permet (`preparation-status`). */
const PRP_PASSAGES = ['1>5', '5>2', '2>5', '5>1'];
const PRP_PAIEMENTS = ['shop' => 'au retrait', 'pay_at_pickup' => 'au retrait', 'company_invoice' => 'sur facture', 'online' => 'en ligne', 'stripe' => 'en ligne'];
const PRP_MAX_LIGNES = 80;

/* ── Les formes ─────────────────────────────────────────────────────────────────────────────────────────────────── */

function prpN($v): ?float { return is_numeric($v) ? round((float) $v, 4) : null; }

/** Une date et heure de retrait (« 2026-12-03 11:30:00 ») → « 2026-12-03 11:30 », sinon null. */
function prpRetrait($v): ?string
{
    $v = trim(is_scalar($v) ? (string) $v : '');
    if (!preg_match('/^(\d{4}-\d{2}-\d{2})[T ](\d{2}:\d{2})/', $v, $m)) { return null; }
    return achDate($m[1]) !== null ? $m[1] . ' ' . $m[2] : null;
}

/** Une ligne d'une commande. */
function prpLigne(array $p): array
{
    $opt = [];
    foreach ((array) ($p['options'] ?? []) as $o) {
        if (!is_array($o)) { continue; }
        $n = pclTexte($o['name'] ?? ''); $v = pclTexte($o['value'] ?? '');
        if ($n !== '' || $v !== '') { $opt[] = $n . ($v !== '' ? ' : ' . $v : ''); }
    }
    $piece = !array_key_exists('is_piece_based', $p) || !empty($p['is_piece_based']);
    $portion = pclTexte($p['product_portion_label'] ?? $p['portion_label'] ?? $p['product_portion_type'] ?? '');
    return ['id' => (int) ($p['id'] ?? 0) ?: null, 'produit' => (int) ($p['id_product'] ?? 0), 'portionId' => (int) ($p['id_product_portion'] ?? 0) ?: null,
        'portion' => $portion !== '' ? prpPortion($portion) : null, 'nom' => pclTexte($p['name'] ?? $p['product_name'] ?? '') ?: 'produit n° ' . (int) ($p['id_product'] ?? 0),
        'quantite' => prpN($p['quantity'] ?? null) ?? 0.0, 'piece' => $piece, 'poids' => is_numeric($p['weight_grams'] ?? null) ? (int) round((float) $p['weight_grams']) : null,
        'options' => $opt, 'note' => pclTexte($p['note'] ?? '') ?: null, 'prix' => prpN($p['unit_gross_price'] ?? null), 'remise' => prpN($p['item_discount_value'] ?? null) ?? 0.0,
        'montant' => prpN($p['total_gross_value_after_discount'] ?? null), 'tva' => prpN($p['item_tax_perc'] ?? null),
        // La TVA de la ligne en euros (04/12/2026, lot 4, audit A confort 22).
        'tvaMontant' => prpN($p['total_tax_value_after_discount'] ?? null),
        // Ce que TF Buddy a écrit sur la ligne, renvoyé tel quel en la modifiant (04/12/2026, E3) : jamais montré.
        'portionType' => pclTexte($p['product_portion_type'] ?? '') ?: null, 'poidsBrut' => is_numeric($p['weight'] ?? null) ? (float) $p['weight'] : null];
}

/** Le nom d'une portion de TF Buddy, en français. */
function prpPortion(string $t): string
{
    return ['ONE_HALF' => '1/2', 'ONE_QUARTER' => '1/4', 'ONE_THIRD' => '1/3', 'ONE_SIXTH' => '1/6', 'ONE_EIGHTH' => '1/8', 'THREE_QUARTERS' => '3/4', 'TWO_THIRDS' => '2/3', 'WHOLE' => 'entier', 'WEIGHT' => 'au poids',
        'SLICE' => 'part', 'PIECE' => 'pièce'][strtoupper($t)] ?? $t;
}

/** Une adresse de TF Buddy (rue, numéro, code postal, ville) en une ligne. */
function prpAdresse($a): ?string
{
    if (!is_array($a)) { return null; }
    $t = trim(implode(' ', array_filter([pclTexte($a['street'] ?? ''), pclTexte($a['street_number'] ?? ''), pclTexte($a['postal_code'] ?? $a['zip'] ?? ''), pclTexte($a['city'] ?? '')])));
    return $t !== '' ? $t : null;
}

/** Une commande de TF Buddy, mise en forme ; null si elle n'est pas de ce magasin. `$now` : « AAAA-MM-JJ HH:MM ». */
function prpCommande(array $o, int $shop, ?string $now = null): ?array
{
    $id = (int) ($o['id'] ?? 0);
    if ($id <= 0 || (int) ($o['id_shop'] ?? $shop) !== $shop) { return null; }
    $d = is_array($o['order_details'] ?? null) ? $o['order_details'] : [];
    $st = (int) ($o['id_order_status'] ?? 0);
    $canal = ($o['channel'] ?? 'internal') === 'webshop' ? 'webshop' : 'magasin';
    $methode = pclTexte($d['payment']['method'] ?? $o['webshop_payment_method'] ?? '');
    $pStatut = pclTexte($d['payment']['status'] ?? $o['webshop_payment_status'] ?? '');
    $retraitLu = prpRetrait($o['pick_up_datetime'] ?? null);
    $mode = pclTexte($d['fulfilment']['mode'] ?? $o['webshop_fulfilment_mode'] ?? '');
    // L'état : la règle commune à la Liste et à la Préparation (commandes_etat.php).
    $E = cmdEtat($o, $retraitLu ?? '', $now ?? cmdEtatMaintenant(), $mode === 'delivery');
    $attente = $E['etat'] === 'attente';
    $ctx = is_array($d['shopping_context'] ?? null) ? $d['shopping_context'] : [];
    $payeur = is_array($d['payer'] ?? null) && ($d['payer']['mode'] ?? 'person') === 'company' ? (pclTexte($d['payer']['name'] ?? '') ?: null) : null;
    $cu = is_array($d['customer'] ?? null) ? $d['customer'] : [];
    $retrait = $retraitLu;
    $ticket = (int) ($d['transaction']['id'] ?? $o['id_transaction'] ?? 0) ?: null;
    $L = array_values(array_map('prpLigne', array_filter((array) ($o['products'] ?? []), 'is_array')));
    $montant = prpN($o['total_value'] ?? null) ?? round(array_sum(array_map(static fn ($l) => $l['montant'] ?? 0, $L)), 2);
    // Ce que le détail du panel montre en plus (04/12/2026, lot 4, audit A confort 22) : le payeur (e-mail, adresse), la
    // source d'achat, le n° du ticket, les totaux et la remise (sa source, le bon d'achat). Des textes et des nombres.
    $py = is_array($d['payer'] ?? null) ? $d['payer'] : [];
    $tt = is_array($d['totals'] ?? null) ? $d['totals'] : [];
    $rm = is_array($d['discount'] ?? null) ? $d['discount'] : [];
    $srcRemise = ['office_offer' => 'offre du bureau', 'voucher' => 'bon d’achat', 'personal' => 'remise personnelle', 'personal_discount' => 'remise personnelle', 'b2b' => 'remise B2B', 'b2b_web_discount' => 'remise B2B'];
    return ['id' => $id, 'statut' => $st, 'etat' => $E['etat'], 'etatTexte' => $E['texte'], 'ton' => $E['ton'], 'aPreparer' => $E['aPreparer'], 'retard' => $E['retard'], 'canal' => $canal, 'ref' => pclTexte($o['webshop_reference'] ?? '') ?: null,
        'client' => pclTexte($cu['name'] ?? '') ?: (pclTexte($o['client_name'] ?? '') ?: 'client sans nom'), 'clientId' => (int) ($o['id_client'] ?? 0) ?: null,
        'payeur' => $payeur, 'tva' => $payeur !== null ? (pclTexte($d['payer']['tax_number'] ?? '') ?: null) : null,
        'bureau' => !empty($ctx['office_id']) ? (pclTexte($ctx['office_name'] ?? '') ?: 'bureau n° ' . (int) $ctx['office_id']) : null,
        'offre' => !empty($ctx['offer_id']) ? (pclTexte($ctx['offer_name'] ?? '') ?: 'offre n° ' . (int) $ctx['offer_id']) : null,
        'retrait' => $retrait, 'heure' => $retrait !== null ? substr($retrait, 11, 5) : null, 'montant' => $montant,
        'paiement' => PRP_PAIEMENTS[$methode] ?? null, 'attente' => $attente, 'payee' => $ticket !== null, 'ticket' => $ticket,
        'facture' => (int) ($d['invoice']['id'] ?? 0) ?: null, 'bon' => pclTexte($d['po_number'] ?? $o['po_hash'] ?? '') ?: null,
        'commentaire' => pclTexte($o['comment'] ?? '') ?: null, 'cree' => prpRetrait($d['created_at'] ?? null),
        'contact' => ['email' => pclTexte($cu['email'] ?? '') ?: null, 'tel' => pclTexte($cu['phone'] ?? '') ?: null, 'adresse' => prpAdresse($cu['address'] ?? null)],
        'payeurContact' => $payeur !== null ? ['email' => pclTexte($py['email'] ?? '') ?: null, 'adresse' => prpAdresse($py['address'] ?? null)] : null,
        'source' => ['standard' => 'commande ordinaire', 'office_catalog' => 'catalogue du bureau', 'office_offer' => 'offre du bureau'][pclTexte($ctx['mode'] ?? '')] ?? null,
        'ticketN' => pclTexte($d['transaction']['ticket_key'] ?? '') ?: null,
        'totaux' => ['net' => prpN($tt['net'] ?? null), 'tva' => prpN($tt['tax'] ?? null), 'remise' => prpN($tt['discount'] ?? null),
            'remiseSource' => $srcRemise[strtolower(pclTexte($rm['source'] ?? ''))] ?? null, 'bonAchat' => pclTexte($rm['voucher_code'] ?? '') ?: null],
        'livraison' => ['mode' => $mode === 'delivery' ? 'livraison' : ($mode === 'collect' ? 'retrait' : null), 'creneau' => pclTexte($d['fulfilment']['slot_label'] ?? '') ?: null,
            'adresse' => prpAdresse($d['fulfilment']['address'] ?? null)],
        'lignes' => $L, 'modifiable' => $canal === 'magasin' && in_array($st, [1, 5], true) && $E['aPreparer']];
}

/** Le résumé : chaque état, ce qui reste à préparer (cmdEtatAPreparer, le calcul de la Liste et du rail). Un paiement en
 *  ligne en attente ne compte pas comme une commande. */
function prpResume(array $C): array
{
    $r = ['commandes' => 0, 'nouvelle' => 0, 'production' => 0, 'prete' => 0, 'remise' => 0, 'nonretiree' => 0, 'attente' => 0, 'inconnu' => 0, 'aPreparer' => cmdEtatAPreparer($C), 'montant' => 0.0];
    foreach ($C as $c) {
        $r[$c['etat']] = ($r[$c['etat']] ?? 0) + 1;
        if ($c['etat'] === 'attente') { continue; }
        $r['commandes']++;
        $r['montant'] += (float) $c['montant'];
    }
    $r['montant'] = round($r['montant'], 2);
    return $r;
}

/**
 * « À produire » (03/12/2026, audit des doublons, point 5) : les lignes des commandes à préparer (la règle commune),
 * additionnées par produit, portion, options et poids. Une commande encaissée l'heure passée (remise pour la règle) n'y
 * est plus, même si TF Buddy la garde dans sa propre liste.
 */
function prpAProduireDe(array $C): array
{
    $P = [];
    foreach ($C as $c) {
        if (empty($c['aPreparer'])) { continue; }
        foreach ($c['lignes'] as $l) {
            $k = $l['produit'] . '|' . $l['portion'] . '|' . $l['poids'] . '|' . implode('·', $l['options']);
            $P[$k] ??= ['produit' => $l['produit'], 'nom' => $l['nom'], 'portion' => $l['portion'], 'quantite' => 0.0, 'piece' => $l['piece'], 'poids' => $l['poids'], 'options' => $l['options']];
            $P[$k]['quantite'] = round($P[$k]['quantite'] + $l['quantite'], 4);
        }
    }
    $P = array_values($P);
    usort($P, static fn ($a, $b) => strcoll(mb_strtolower($a['nom']), mb_strtolower($b['nom'])) ?: strcmp((string) $a['portion'], (string) $b['portion']));
    return $P;
}

/** La journée lue (`franchise/dashboard?date=`) : [journée | null, réponse]. */
function prpJourLu(int $shop, string $date): array
{
    [$d, $r] = achLire('/panel/shops/' . $shop . '/franchise/dashboard?date=' . $date, 40);
    $o = is_array($d) && isset($d['orders']) ? $d : (is_array($d['data'] ?? null) ? $d['data'] : null);
    if (!is_array($o) || !is_array($o['orders'] ?? null)) { return [null, $r + ['refus' => $r['refus'] ?? false]]; }
    if (isset($o['date']) && $o['date'] !== $date) { return [null, ['code' => 502, 'corps' => null, 'refus' => false]]; }
    $C = [];
    $now = cmdEtatMaintenant();
    foreach ($o['orders'] as $x) { if (is_array($x) && ($c = prpCommande($x, $shop, $now)) !== null) { $C[] = $c; } }
    usort($C, static fn ($a, $b) => [$a['retrait'] ?? '9', $a['id']] <=> [$b['retrait'] ?? '9', $b['id']]);
    // À préparer et à produire : la règle commune (cmdEtat), plus les listes de TF Buddy (`preparation_orders`, `production`).
    $prep = array_values(array_map(static fn ($c) => $c['id'], array_filter($C, static fn ($c) => $c['aPreparer'])));
    $P = prpAProduireDe($C);
    $s = is_array($o['settings'] ?? null) ? $o['settings'] : [];
    $T = [];
    foreach ((array) ($o['delivery']['routes'] ?? []) as $t) {
        if (!is_array($t) || (int) ($t['id'] ?? 0) <= 0) { continue; }
        $B = [];
        foreach ((array) ($t['sites'] ?? []) as $si) {
            foreach ((array) ($si['offices'] ?? []) as $of) {
                if (!is_array($of)) { continue; }
                $B[] = ['id' => (int) ($of['id'] ?? 0) ?: null, 'site' => (int) ($of['site_id'] ?? $si['id'] ?? 0) ?: null, 'nom' => pclTexte($of['name'] ?? '') ?: 'bureau',
                    'adresse' => pclTexte($of['address'] ?? '') ?: null, 'n' => count((array) ($of['orders'] ?? []))];
            }
        }
        $T[] = ['id' => (int) $t['id'], 'nom' => pclTexte($t['name'] ?? '') ?: 'tournée n° ' . (int) $t['id'], 'depart' => substr(pclTexte($t['start_time'] ?? ''), 0, 5) ?: null,
            'n' => (int) ($t['order_count'] ?? array_sum(array_column($B, 'n'))), 'bureaux' => $B];
    }
    return [['date' => $date, 'commandes' => $C, 'resume' => prpResume($C), 'production' => $P, 'aPreparerIds' => $prep,
        'reglages' => ['configure' => !empty($s['configured']), 'heure' => substr(pclTexte($s['cutoff_time'] ?? ''), 0, 5) ?: null,
            'fuseau' => pclTexte($s['timezone'] ?? '') ?: 'Europe/Brussels', 'version' => (int) ($s['version'] ?? 0), 'passee' => !empty($s['cutoff_passed'])],
        'tournees' => $T, 'aPlacer' => count((array) ($o['delivery']['unassigned'] ?? [])), 'invalides' => (int) ($o['delivery']['invalid_assignments'] ?? 0)], $r];
}

/** Le catalogue du jour de retrait (`products/available?include=portions`) : [clé => variante] ; null si TF Buddy ne répond pas. */
function prpCatalogue(int $shop, string $date): ?array
{
    [$d] = achLire('/shops/' . $shop . '/products/available?' . http_build_query(['include' => 'portions', 'date' => $date]), 40);
    if ($d === null) { return null; }
    $V = [];
    foreach (achListe($d) as $p) {
        $id = (int) ($p['id'] ?? 0);
        if ($id <= 0) { continue; }
        $nom = pclTexte($p['name'] ?? '') ?: 'produit n° ' . $id;
        $tva = prpN($p['tax_val_perc'] ?? null) ?? 6.0;
        $piece = (int) ($p['is_piece_based'] ?? 1) === 1 && empty($p['is_divisible']);
        $por = array_values(array_filter((array) ($p['portions'] ?? []), static fn ($v) => is_array($v) && (int) ($v['id'] ?? 0) > 0 && (!isset($v['is_active']) || !empty($v['is_active']))));
        if ($por !== []) {
            foreach ($por as $v) {
                $prix = prpN($v['shop_price'] ?? $v['shop_price_gross'] ?? null);
                if (empty($v['is_ready_for_sale']) || $prix === null || $prix < 0) { continue; }   // 0 € accepté, comme au panel (04/12/2026)
                $t = pclTexte($v['label'] ?? '') ?: prpPortion(pclTexte($v['portion_type'] ?? ''));
                $V[$id . ':' . (int) $v['id']] = ['cle' => $id . ':' . (int) $v['id'], 'produit' => $id, 'portionId' => (int) $v['id'], 'portionType' => pclTexte($v['portion_type'] ?? '') ?: null,
                    'nom' => $nom, 'portion' => $t, 'categorie' => pclTexte($p['category_name'] ?? '') ?: null, 'prix' => round($prix, 2), 'tva' => $tva, 'piece' => true];
            }
            continue;
        }
        $prix = prpN($p['portion_price'] ?? $p['portion_price_gross'] ?? null);
        if ($prix === null || $prix < 0) { continue; }
        $V[(string) $id] = ['cle' => (string) $id, 'produit' => $id, 'portionId' => null, 'portionType' => null, 'nom' => $nom, 'portion' => null,
            'categorie' => pclTexte($p['category_name'] ?? '') ?: null, 'prix' => round($prix, 2), 'tva' => $tva, 'piece' => $piece];
    }
    uasort($V, static fn ($a, $b) => strcoll(mb_strtolower($a['nom']), mb_strtolower($b['nom'])) ?: strcmp((string) $a['portion'], (string) $b['portion']));
    return $V;
}

/** Une commande à changer, relue et gardée : [commande de l'éditeur | null, erreur | null]. */
function prpGarde(int $shop, int $id): array
{
    if ($id <= 0) { http_response_code(400); return [null, ['error' => 'commande manquante']]; }
    [$d, $r] = achLire('/panel/shops/' . $shop . '/franchise/orders/' . $id, 30);
    $o = is_array($d) && isset($d['id']) ? $d : (is_array($d['data'] ?? null) ? $d['data'] : null);
    if ($o === null) {
        if ((int) ($r['code'] ?? 0) === 404 && empty($r['refus'])) { return [null, caiPasAMoi('Cette commande n’est pas de ce magasin, ou n’est plus à préparer.')]; }
        if ((int) ($r['code'] ?? 0) === 409 && empty($r['refus'])) { http_response_code(409); return [null, ['error' => 'Cette commande n’est plus à préparer : elle ne se change plus ici.', 'relire' => true]]; }
        return [null, achEchec($r, 'la lecture de la commande')];
    }
    $c = prpCommande($o, $shop);
    if ($c === null || $c['id'] !== $id) { return [null, caiPasAMoi('Cette commande n’est pas de ce magasin.')]; }
    if ($c['canal'] === 'webshop') { http_response_code(409); return [null, ['error' => 'Une commande du webshop ne se change pas ici (ses réservations, son créneau et son paiement ne suivraient pas).']]; }
    if (!in_array($c['statut'], [1, 5], true)) { http_response_code(409); return [null, ['error' => 'Cette commande est ' . $c['etatTexte'] . ' : elle ne se change plus.', 'relire' => true]]; }
    [$e, $r2] = achLire('/client-orders/' . $id . '?include=products', 30);
    $e = is_array($e) && isset($e['id']) ? $e : (is_array($e['data'] ?? null) ? $e['data'] : null);
    if ($e === null) { return [null, achEchec($r2, 'la lecture de la commande')]; }
    if ((int) ($e['id_shop'] ?? 0) !== $shop || (int) ($e['id'] ?? 0) !== $id) { return [null, caiPasAMoi('Cette commande n’est pas de ce magasin.')]; }
    $e['_lignes'] = array_values(array_map('prpLigne', array_filter((array) ($e['products'] ?? []), 'is_array')));
    $e['_payee'] = ($e['id_transaction'] ?? null) !== null;
    $e['_commande'] = $c;
    return [$e, null];
}

/* ── Les lectures ───────────────────────────────────────────────────────────────────────────────────────────────── */

/** GET /dashboard/preparation/jour?date= — les commandes du jour, la production, les tournées, l'heure limite. */
function ep_preparation_jour(int $shop): array
{
    @set_time_limit(60);
    $date = achDate($_GET['date'] ?? '') ?? date('Y-m-d');
    [$J, $r] = prpJourLu($shop, $date);
    if ($J === null) { return achIllisible($r, 'les commandes à préparer'); }
    return ['ok' => true] + $J + ['magasin' => caiMagasin()];
}

/** GET /dashboard/preparation/clients?q= — les clients du magasin (particuliers et entreprises) qui répondent à la recherche. */
function ep_preparation_clients(int $shop): array
{
    $q = achTxt($_GET['q'] ?? '', 80);
    if (mb_strlen($q) < 2) { return ['ok' => true, 'clients' => []]; }
    $out = [];
    foreach (['b2c', 'b2b'] as $type) {
        $L = pclListe($shop, $type);
        if ($L === null) { continue; }
        foreach (array_slice(pclChercher($L, $q), 0, 15) as $c) {
            $out[] = ['id' => $c['id'], 'nom' => $c['nom'], 'type' => $type === 'b2b' ? 'entreprise' : 'particulier', 'tel' => $c['tel'] !== '' ? pclMasqueTel($c['tel']) : null,
                'ville' => $c['ville'] ?: null];
        }
    }
    usort($out, static fn ($a, $b) => strcoll(mb_strtolower($a['nom']), mb_strtolower($b['nom'])));
    return ['ok' => true, 'clients' => array_slice($out, 0, 20)];
}

/** GET /dashboard/preparation/produits?date= — le catalogue du jour de retrait, au prix du magasin. */
function ep_preparation_produits(int $shop): array
{
    $date = achDate($_GET['date'] ?? '') ?? date('Y-m-d');
    $V = prpCatalogue($shop, $date);
    if ($V === null) { return ['ok' => false, 'refus' => false, 'motif' => 'TF Buddy ne rend pas les produits en vente ce jour-là.']; }
    return ['ok' => true, 'date' => $date, 'produits' => array_values($V)];
}

/** GET /dashboard/preparation/commande?id= — une commande du magasin à modifier (ses lignes, avec leur identifiant). */
function ep_preparation_commande(int $shop): array
{
    [$e, $err] = prpGarde($shop, (int) ($_GET['id'] ?? 0));
    if ($err !== null) { return $err; }
    return ['ok' => true, 'commande' => $e['_commande'], 'lignes' => $e['_lignes'], 'payee' => $e['_payee'],
        'retrait' => prpRetrait($e['pick_up_datetime'] ?? null), 'commentaire' => pclTexte($e['comment'] ?? '') ?: '', 'bon' => pclTexte($e['po_hash'] ?? '') ?: ''];
}

/* ── Les documents ──────────────────────────────────────────────────────────────────────────────────────────────── */

/** GET /dashboard/preparation/document?type=production|fiche|fiches|tournee|bureau&date=&id=&tournee=&bureau=&site=. */
function ep_preparation_document(): void
{
    $json = static function (int $code, string $msg): void {
        http_response_code($code); header('Content-Type: application/json; charset=utf-8'); echo json_encode(['error' => $msg], JSON_UNESCAPED_UNICODE); exit;
    };
    $shop = achShop();
    $type = (string) ($_GET['type'] ?? '');
    if ($shop <= 0 || !in_array($type, ['production', 'fiche', 'fiches', 'tournee', 'bureau', 'bureau-commandes'], true)) { $json(400, 'document inconnu'); }
    if (!class_exists('PanelApi') || !PanelApi::configured()) { $json(503, 'TF Buddy n’est pas configuré au cockpit'); }
    @set_time_limit(90);
    $date = achDate($_GET['date'] ?? '') ?? date('Y-m-d');
    $ent = static fn (string $k): int => preg_match('/^[1-9]\d{0,9}$/', (string) ($_GET[$k] ?? '')) ? (int) $_GET[$k] : 0;
    if ($type === 'tournee' || $type === 'bureau' || $type === 'bureau-commandes') {
        $t = $ent('tournee');
        if ($t <= 0) { $json(400, 'tournée manquante'); }
        if ($type === 'tournee') {
            dmOriginal('/panel/shops/' . $shop . '/franchise/routes/' . $t . '/production-sheet.pdf?date=' . $date, dmFichier('Tournee', (string) $t, $date));
        }
        $b = $ent('bureau'); $s = $ent('site');
        if ($b <= 0 || $s <= 0) { $json(400, 'bureau manquant'); }
        if ($type === 'bureau-commandes') {
            // La fiche de production d'un bureau à son site : ses commandes du jour, l'original de TF Buddy (04/12/2026, audit A,
            // gênant 6 ; audit F, 7). Montrée là où sont les tournées (Livraison) et dans le volet de la Préparation.
            dmOriginal('/panel/shops/' . $shop . '/franchise/routes/' . $t . '/offices/' . $b . '/sites/' . $s . '/production-sheet.pdf?date=' . $date, dmFichier('Bureau-commandes', (string) $b, $date));
        }
        dmOriginal('/panel/shops/' . $shop . '/franchise/routes/' . $t . '/offices/' . $b . '/sites/' . $s . '/production-list.pdf?date=' . $date, dmFichier('Bureau', (string) $b, $date));
    }
    [$J, $r] = prpJourLu($shop, $date);
    // Un refus de droit se dit comme tel : le compte du magasin à connecter, non le code de TF Buddy (04/12/2026, audit
    // fonctionnel, part 3, confort 7 : « HTTP 404 : ORDER_NOT_FOUND » des comptes du cockpit).
    if ($J === null) { $json(!empty($r['refus']) ? 403 : 502, !empty($r['refus']) ? pclRefusDit($r, 'les commandes du jour')['texte'] : 'TF Buddy ne rend pas les commandes du jour (' . pclMotif($r) . ').'); }
    $m = dmMagasin($shop);
    if ($type === 'production') {
        $html = prpDocProduction($J, $m);
        dmSortie($html, dmFichier('Fiche-de-production', dmCourt($m), $date), dmPied($m, 'Fiche de production', 'fr'), 'fr');
    }
    $C = $J['commandes'];
    if ($type === 'fiche') {
        $id = $ent('id');
        $C = array_values(array_filter($C, static fn ($c) => $c['id'] === $id));
        if ($C === []) { $json(404, 'Cette commande n’est pas dans la journée de ce magasin.'); }
    } else {
        $C = array_values(array_filter($C, static fn ($c) => $c['aPreparer']));   // la règle commune (cmdEtat)
    }
    $html = prpDocFiches($C, $m, $date, $type === 'fiche');
    dmSortie($html, $type === 'fiche' ? dmFichier('Fiche-de-preparation', (string) $C[0]['id']) : dmFichier('Fiches-de-preparation', dmCourt($m), $date),
        dmPied($m, 'Fiche' . ($type === 'fiche' ? '' : 's') . ' de préparation', 'fr'), 'fr');
}

/** Une quantité lisible : entière pour une pièce, sinon trois décimales au plus. */
function prpQ(float $q, bool $piece): string
{
    return $piece ? number_format(floor($q + 0.00001), 0, ',', "\u{00A0}") : rtrim(rtrim(number_format($q, 3, ',', ''), '0'), ',');   // U+00A0 : Gotham n'a pas U+202F (05/12/2026, audit complet, part 4, D2)
}

/** La fiche de production du jour : les produits de toutes les commandes à préparer, ensemble. */
function prpDocProduction(array $J, array $m): string
{
    $L = []; $pieces = 0.0;
    foreach ($J['production'] as $p) {
        $s = implode(' · ', array_filter([$p['portion'], $p['poids'] !== null ? $p['poids'] . ' g' : null, implode(' · ', $p['options'])]));
        $L[] = [['t' => $p['nom'], 's' => $s], ['t' => prpQ($p['quantite'], $p['piece']), 'b' => true], ['t' => '']];
        $pieces += $p['piece'] ? $p['quantite'] : 0;
    }
    $R = $J['resume'];
    $corps = dmTuiles([['Jour', dmDate($J['date'])], ['Commandes à préparer', (string) $R['aPreparer'], null, $R['commandes'] . ' commande' . ($R['commandes'] > 1 ? 's' : '') . ' au total'],
            ['Produits', (string) count($L)], ['Pièces', prpQ($pieces, true)]])
        . dmTitre('À produire pour les commandes')
        . dmTable([['Produit', ''], ['Quantité', 'num', 28], ['Fait', 'num', 18]], $L, 'Aucune commande à préparer ce jour-là.')
        // La règle du cockpit (une commande payée dont l'heure est passée est remise) écarte des commandes que la fiche de
        // TF Buddy garde : la fiche le dit (04/12/2026, audit fonctionnel, part 3, confort 8).
        . dmNote('Les produits des commandes nouvelles et en production, portions et options à part. Une commande payée dont l’heure de retrait est passée compte comme remise : elle n’est pas sur cette fiche. Commandes de TF Buddy, lues le ' . date('d/m/Y à H:i') . '.');
    return dmDoc(['type' => 'Fiche de production', 'refs' => dmCourt($m) . ' · commandes du ' . dmDate($J['date']), 'corps' => $corps,
        'pied' => dmPied($m, 'Fiche de production · ' . dmDate($J['date']), 'fr'), 'titre' => 'Fiche de production ' . dmCourt($m)]);
}

/** Les fiches de préparation : une commande par page (le client, le retrait, chaque produit et une case à cocher). */
function prpDocFiches(array $C, array $m, string $date, bool $une): string
{
    $corps = '';
    foreach ($C as $i => $c) {
        $L = [];
        foreach ($c['lignes'] as $l) {
            $s = implode(' · ', array_filter([$l['portion'], $l['poids'] !== null ? $l['poids'] . ' g' : null, implode(' · ', $l['options']), $l['note'] !== null ? 'note : ' . $l['note'] : null]));
            $L[] = [['t' => $l['nom'], 's' => $s], ['t' => prpQ($l['quantite'], $l['piece']), 'b' => true], ['t' => '', 'c' => 'case']];   // une case dessinée : Gotham n'a pas « ☐ » (05/12/2026, audit complet, part 4, D2)
        }
        $corps .= ($i > 0 ? '<div class="saut"></div>' : '')
            . dmRefs([['Commande', 'n° ' . $c['id'] . ($c['ref'] !== null ? ' · ' . $c['ref'] : '')], ['Client', $c['client']], ['Retrait', $c['retrait'] !== null ? dmDate(substr($c['retrait'], 0, 10)) . ' à ' . $c['heure'] : ''],
                ['Origine', $c['canal'] === 'webshop' ? 'webshop' : 'magasin'], ['État', $c['etatTexte']]])
            . ($c['bureau'] !== null || $c['payeur'] !== null || $c['livraison']['mode'] === 'livraison'
                ? dmEncadre('À savoir', [['Bureau', (string) $c['bureau']], ['Offre', (string) $c['offre']], ['Facturé à', (string) $c['payeur']],
                    ['Livraison', $c['livraison']['mode'] === 'livraison' ? trim(($c['livraison']['creneau'] ?? '') . ' ' . ($c['livraison']['adresse'] ?? '')) : ''],
                    ['Paiement', $c['attente'] ? 'en ligne, en attente' : (string) $c['paiement']]]) : '')
            . ($c['commentaire'] !== null ? dmEncadre('Commentaire', [['', $c['commentaire']]]) : '')
            . dmTitre('À préparer')
            . dmTable([['Produit', ''], ['Quantité', 'num', 28], ['Prêt', 'num', 18]], $L, 'Aucun produit.');
    }
    if ($C === []) { $corps = dmNote('Aucune commande à préparer ce jour-là.'); }
    $corps .= dmNote('Fiche' . ($une ? '' : 's') . ' de préparation : cochez chaque produit prêt. Commandes de TF Buddy, lues le ' . date('d/m/Y à H:i') . '.');
    $titre = $une ? 'Fiche de préparation' : 'Fiches de préparation';
    return dmDoc(['type' => $titre, 'refs' => dmCourt($m) . ($une ? ' · commande n° ' . $C[0]['id'] : ' · ' . count($C) . ' commande' . (count($C) > 1 ? 's' : '') . ' du ' . dmDate($date)), 'corps' => $corps,
        'pied' => dmPied($m, $titre . ' · ' . dmDate($date), 'fr'), 'titre' => $titre . ' ' . dmCourt($m)]);
}

/* ── Les écritures ──────────────────────────────────────────────────────────────────────────────────────────────── */

/** Le client choisi : un client de ce magasin (particulier ou entreprise) ; [id, nom] ou null. */
function prpClient(int $shop, $id): ?array
{
    $id = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($id === false) { return null; }
    foreach (['b2c', 'b2b'] as $t) { $L = pclListe($shop, $t); if (isset($L[$id])) { return [$id, $L[$id]['nom']]; } }
    return null;
}

/** Un retrait saisi (« 2026-12-04 11:30 ») → « 2026-12-04 11:30:00 », sinon null. */
function prpRetraitSaisi($v): ?string
{
    $v = trim(str_replace('T', ' ', is_scalar($v) ? (string) $v : ''));
    if (!preg_match('/^(\d{4}-\d{2}-\d{2}) ([01]\d|2[0-3]):([0-5]\d)$/', $v, $m) || achDate($m[1]) === null) { return null; }
    return $v . ':00';
}

/** L'heure du magasin, maintenant (« 2026-12-03 14:32 »). */
function prpMaintenant(): string { return (new DateTimeImmutable('now', new DateTimeZone('Europe/Brussels')))->format('Y-m-d H:i'); }

/**
 * Modifier : un retrait déplacé vers un moment passé est refusé, comme à la création ; un retrait inchangé passe, pour qu'une
 * commande d'hier se corrige encore (05/12/2026, audit complet, part 1, B3). Les moments : « AAAA-MM-JJ HH:MM ».
 */
function prpRetraitPasse(string $neuf, ?string $avant, string $maintenant): bool
{
    $neuf = substr($neuf, 0, 16);
    return $neuf !== $avant && $neuf < $maintenant;
}

/**
 * Les lignes saisies → les lignes envoyées à TF Buddy. Une ligne nouvelle vient du catalogue du jour (nom, TVA, prix par
 * défaut) ; une ligne qui existe garde son produit et sa portion. [lignes | null, erreur | null].
 */
function prpLignesSaisies($E, ?array $V, array $avant): array
{
    if (!is_array($E) || $E === [] || !array_is_list($E)) { return [null, 'au moins un produit']; }
    if (count($E) > PRP_MAX_LIGNES) { return [null, 'au plus ' . PRP_MAX_LIGNES . ' lignes']; }
    $parId = [];
    foreach ($avant as $l) { if ($l['id'] !== null) { $parId[$l['id']] = $l; } }
    $out = [];
    foreach ($E as $i => $e) {
        if (!is_array($e)) { return [null, 'ligne ' . ($i + 1) . ' illisible']; }
        $lid = (int) ($e['id'] ?? 0);
        if ($lid > 0) {
            $a = $parId[$lid] ?? null;
            if ($a === null) { return [null, 'une ligne n’est pas de cette commande : relisez']; }
            // Une ligne qui existe garde ce que TF Buddy y a écrit : sa portion, sa remise, son poids (04/12/2026, E3 ; le panel
            // renvoie `item_discount_value` et `product_portion_type` de la ligne lue, customer-order-editor.js).
            $base = ['id' => $lid, 'id_product' => $a['produit'], 'name' => $a['nom'], 'id_product_portion' => $a['portionId'], 'product_portion_type' => $a['portionType'] ?? null,
                'item_tax_perc' => $a['tva'], 'prix' => $a['prix'] ?? 0.0, 'piece' => $a['piece'], 'weight_grams' => $a['poids'], 'weight' => $a['poidsBrut'] ?? null,
                'remise' => max(0.0, (float) ($a['remise'] ?? 0))];
            unset($parId[$lid]);
        } else {
            $v = $V[(string) ($e['cle'] ?? '')] ?? null;
            if ($v === null) { return [null, 'un produit n’est pas en vente ce jour-là : choisissez-le à nouveau']; }
            $base = ['id_product' => $v['produit'], 'name' => $v['nom'], 'id_product_portion' => $v['portionId'], 'product_portion_type' => $v['portionType'],
                'item_tax_perc' => $v['tva'], 'prix' => $v['prix'], 'piece' => $v['piece'], 'weight_grams' => null, 'weight' => null, 'remise' => 0.0];
        }
        [$q, $err] = prpSaisie($e['quantite'] ?? '', $base['piece']);
        if ($err !== null) { return [null, $base['name'] . ' : ' . $err]; }
        $prix = $base['prix'];
        if (array_key_exists('prix', $e) && $e['prix'] !== null && $e['prix'] !== '') {
            $t = str_replace(',', '.', trim((string) $e['prix']));
            if (!preg_match('/^\d{1,5}(\.\d{1,2})?$/', $t)) { return [null, $base['name'] . ' : un prix, 0 ou plus, deux décimales au plus']; }
            $prix = (float) $t;
        }
        $sous = round($q * $prix, 2);
        if ($base['remise'] > $sous + 0.001) {
            return [null, $base['name'] . ' : sa remise (' . number_format($base['remise'], 2, ',', ' ') . ' €) dépasse le montant de la ligne ; gardez une quantité ou un prix plus haut'];
        }
        $l = ['id_product' => $base['id_product'], 'name' => $base['name'], 'quantity' => $q, 'unit_gross_price' => round($prix, 2), 'item_tax_perc' => $base['item_tax_perc'],
            'item_discount_value' => round($base['remise'], 2), 'total_gross_value_after_discount' => max(0.0, round($sous - $base['remise'], 2)), 'id_product_portion' => $base['id_product_portion'],
            'product_portion_type' => $base['product_portion_type'], 'weight' => $base['weight'], 'weight_grams' => $base['weight_grams']];
        $out[] = isset($base['id']) ? ['id' => $base['id']] + $l : $l;
    }
    return [$out, null];
}

/** Une quantité saisie : entière pour une pièce, sinon trois décimales au plus ; au-dessus de 0, au plus 9 999. */
function prpSaisie($v, bool $piece): array
{
    $t = str_replace(',', '.', trim(is_scalar($v) ? (string) $v : ''));
    // Trop grand se dit pour lui-même : « un nombre entier de pièces » pour 12000 trompait (05/12/2026, audit complet, part 1, B4).
    if (preg_match('/^\d+(\.\d+)?$/', $t) && (float) $t > 9999) { return [null, $piece ? '9 999 pièces au plus' : 'une quantité de 9 999 au plus']; }
    if (!preg_match($piece ? '/^\d{1,4}$/' : '/^\d{1,4}(\.\d{1,3})?$/', $t)) { return [null, $piece ? 'un nombre entier de pièces' : 'une quantité, trois décimales au plus']; }
    $q = (float) $t;
    return $q <= 0 ? [null, 'une quantité au-dessus de 0'] : [$q, null];
}

/** POST /dashboard/preparation/{action}. */
function wr_preparation(string $action): array
{
    $b = body();
    $shop = achShop($b);
    if ($shop <= 0) { return achMauvaisShop(); }
    $mal = static function (string $m): array { http_response_code(400); return ['error' => $m]; };
    $emp = achEmploye();
    @set_time_limit(60);
    switch ($action) {
        case 'statut': {
            $id = (int) ($b['id'] ?? 0);
            $de = (int) ($b['de'] ?? 0); $vers = (int) ($b['vers'] ?? 0);
            if ($id <= 0) { return $mal('commande manquante'); }
            if (!in_array($de . '>' . $vers, PRP_PASSAGES, true)) { return $mal('ce passage n’existe pas (nouvelle → en production → prête, un pas en arrière)'); }
            if ($emp === null) { return achSansMagasin('changer l’état d’une commande'); }
            if (($x = tfaBonMagasin($shop, 'changer l’état d’une commande')) !== null) { return $x; }
            [$ok, $r] = tfaEcrireMagasin('POST', '/panel/shops/' . $shop . '/franchise/orders/' . $id . '/preparation-status', ['expected_status' => $de, 'target_status' => $vers]);
            if (!$ok) { return tfaEchecMagasin($r, 'ce changement', [], 'la commande a changé d’état depuis la lecture : relisez.'); }
            tfaJournal('commandes', $shop, 'commande n° ' . $id . ' : ' . PRP_ETATS[$de][1] . ' → ' . PRP_ETATS[$vers][1]);
            return ['ok' => true, 'id' => $id, 'statut' => $vers, 'etat' => PRP_ETATS[$vers][0], 'etatTexte' => PRP_ETATS[$vers][1]];
        }
        case 'creer': {
            $retrait = prpRetraitSaisi($b['retrait'] ?? '');
            if ($retrait === null) { return $mal('le jour et l’heure du retrait'); }
            if (substr($retrait, 0, 16) < prpMaintenant()) { return $mal('le retrait est déjà passé : choisissez un moment à venir'); }
            $comment = achTxt($b['commentaire'] ?? '', 500);
            $bon = achTxt($b['bon'] ?? '', 128);
            if ($emp === null) { return achSansMagasin('créer une commande'); }
            if (($x = tfaBonMagasin($shop, 'créer une commande')) !== null) { return $x; }
            $cl = prpClient($shop, $b['client'] ?? null);
            if ($cl === null) { return $mal('choisissez un client du magasin'); }
            $V = prpCatalogue($shop, substr($retrait, 0, 10));
            if ($V === null) { http_response_code(502); return ['error' => 'TF Buddy ne rend pas les produits en vente ce jour-là : réessayez.']; }
            [$L, $err] = prpLignesSaisies($b['lignes'] ?? null, $V, []);
            if ($err !== null) { return $mal($err); }
            $corps = ['id_shop' => $shop, 'id_accepting_employee' => $emp, 'id_client' => $cl[0], 'pick_up_datetime' => $retrait, 'comment' => $comment,
                'po_hash' => $bon !== '' ? $bon : null, 'products' => $L];
            [$ok, $r] = tfaEcrireMagasin('POST', '/client-orders', $corps, 40);
            if (!$ok) { return tfaEchecMagasin($r, 'cette commande'); }
            $c = $r['corps'] ?? null;
            $nid = (int) (is_array($c) ? ($c['id'] ?? $c['data']['id'] ?? $c['id_order'] ?? 0) : 0) ?: null;
            $tot = round(array_sum(array_column($L, 'total_gross_value_after_discount')), 2);
            tfaJournal('commandes', $shop, 'nouvelle commande' . ($nid ? ' n° ' . $nid : '') . ' pour ' . $cl[1] . ', retrait le ' . dmDate(substr($retrait, 0, 10)) . ' à ' . substr($retrait, 11, 5) . ' (' . count($L) . ' ligne' . (count($L) > 1 ? 's' : '') . ', ' . number_format($tot, 2, ',', ' ') . ' €)');
            return ['ok' => true, 'id' => $nid, 'client' => $cl[1], 'retrait' => substr($retrait, 0, 16), 'montant' => $tot];
        }
        case 'modifier': case 'client': case 'bon': case 'supprimer': {
            $id = (int) ($b['id'] ?? 0);
            if ($id <= 0) { return $mal('commande manquante'); }
            $quoi = $action === 'supprimer' ? 'supprimer une commande' : 'changer une commande';
            if ($emp === null) { return achSansMagasin($quoi); }
            if (($x = tfaBonMagasin($shop, $quoi)) !== null) { return $x; }
            [$e, $err] = prpGarde($shop, $id);
            if ($err !== null) { return $err; }
            if ($action === 'supprimer') {
                if ($e['_payee']) { http_response_code(409); return ['error' => 'Cette commande est payée : elle ne se supprime pas (passez par la caisse).']; }
                [$ok, $r] = tfaEcrireMagasin('DELETE', '/client-orders/' . $id, []);
                if (!$ok) { return tfaEchecMagasin($r, 'cette suppression'); }
                tfaJournal('commandes', $shop, 'commande n° ' . $id . ' de ' . $e['_commande']['client'] . ' supprimée');
                return ['ok' => true, 'id' => $id];
            }
            $corps = [];
            if ($action === 'client') {
                $cl = prpClient($shop, $b['client'] ?? null);
                if ($cl === null) { return $mal('choisissez un client du magasin'); }
                $corps = ['id_client' => $cl[0]];
            } elseif ($action === 'bon') {
                $corps = ['po_hash' => achTxt($b['bon'] ?? '', 128) ?: null];
            } else {
                $retrait = prpRetraitSaisi($b['retrait'] ?? '');
                if ($retrait === null) { return $mal('le jour et l’heure du retrait'); }
                if (prpRetraitPasse($retrait, prpRetrait($e['pick_up_datetime'] ?? null), prpMaintenant())) { return $mal('le retrait est déjà passé : choisissez un moment à venir'); }
                $corps = ['pick_up_datetime' => $retrait, 'comment' => achTxt($b['commentaire'] ?? '', 500)];
                if (array_key_exists('lignes', $b) && $b['lignes'] !== null) {
                    if ($e['_payee']) { http_response_code(409); return ['error' => 'Cette commande est payée : ses lignes ne changent plus (la date et le commentaire, oui).']; }
                    $neuves = array_filter((array) $b['lignes'], static fn ($l) => is_array($l) && (int) ($l['id'] ?? 0) <= 0);
                    $V = $neuves !== [] ? prpCatalogue($shop, substr($retrait, 0, 10)) : [];
                    if ($V === null) { http_response_code(502); return ['error' => 'TF Buddy ne rend pas les produits en vente ce jour-là : réessayez.']; }
                    [$L, $err] = prpLignesSaisies($b['lignes'], $V, $e['_lignes']);
                    if ($err !== null) { return $mal($err); }
                    $corps['products'] = $L;
                }
            }
            [$ok, $r] = tfaEcrireMagasin('PATCH', '/client-orders/' . $id, $corps);
            if (!$ok) { return tfaEchecMagasin($r, 'ce changement'); }
            tfaJournal('commandes', $shop, 'commande n° ' . $id . ' : ' . ['modifier' => 'modifiée', 'client' => 'client changé', 'bon' => 'bon de commande changé'][$action]);
            return ['ok' => true, 'id' => $id];
        }
        case 'reglages': {
            $h = (string) ($b['heure'] ?? '');
            if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $h)) { return $mal('une heure, comme 16:00'); }
            $tz = (string) ($b['fuseau'] ?? 'Europe/Brussels');
            if (!in_array($tz, DateTimeZone::listIdentifiers(), true)) { return $mal('fuseau horaire inconnu'); }
            if (!is_numeric($b['version'] ?? null) || (int) $b['version'] < 0) { return $mal('version manquante : relisez'); }
            if ($emp === null) { return achSansMagasin('changer l’heure limite des commandes'); }
            if (($x = tfaBonMagasin($shop, 'changer l’heure limite des commandes')) !== null) { return $x; }
            [$ok, $r] = tfaEcrireMagasin('POST', '/panel/shops/' . $shop . '/franchise/preparation-settings', ['cutoff_time' => $h, 'timezone' => $tz, 'version' => (int) $b['version']]);
            if (!$ok) { return tfaEchecMagasin($r, 'cette heure limite', [], 'quelqu’un l’a changée depuis la lecture : relisez.'); }
            tfaJournal('commandes', $shop, 'heure limite des commandes : ' . $h . ' (' . $tz . ')');
            return ['ok' => true, 'heure' => $h, 'fuseau' => $tz];
        }
    }
    http_response_code(404);
    return ['error' => 'action inconnue'];
}

function prpRoute(string $method, string $path): ?array
{
    if (!str_starts_with($path, '/dashboard/preparation/')) { return null; }
    if ($method === 'GET' && preg_match('#^/dashboard/preparation/(jour|clients|produits|commande)$#', $path, $m)) {
        $shop = achShop();
        if ($shop <= 0) { return achMauvaisShop(); }
        return match ($m[1]) { 'jour' => ep_preparation_jour($shop), 'clients' => ep_preparation_clients($shop), 'produits' => ep_preparation_produits($shop), 'commande' => ep_preparation_commande($shop) };
    }
    if ($method === 'POST' && preg_match('#^/dashboard/preparation/(statut|creer|modifier|client|bon|supprimer|reglages)$#', $path, $m)) { return wr_preparation($m[1]); }
    http_response_code(404);
    return ['error' => 'route inconnue'];
}
