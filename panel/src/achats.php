<?php
declare(strict_types=1);

require_once __DIR__ . '/doc_magasin.php';
require_once __DIR__ . '/tfb_appel.php';   // la famille d'appel à TF Buddy (03/12/2026)

/**
 * Dashboard magasin › ACHATS (03/12/2026 ; maquette panel/docs/maquettes/achats/, validée par Sam : « 1 oui 2 oui 3 oui
 * 4 oui, code-le ») : le menu « Matières premières » du panel TF Buddy devient le groupe Achats du rail, en trois entrées
 * nouvelles à côté de Réclamations — Matières (Matières · Tarifs · Fournisseurs), Commandes fournisseurs (En cours ·
 * Nouvelle commande · Reçues · Demandes d'achat), Stock et inventaires (Stock · Inventaire · Historique) — et l'onglet
 * Hors produit de Réclamations. Tout est lu et écrit dans TF Buddy, rien n'est gardé ici.
 *
 * Les routes et les champs sont ceux que le panel TF Buddy appelle lui-même (dépôt ThaiZu/tfb-panel : repositories/Order,
 * Material, Inventory, Stocktaking, Complaint ; services/Order/MaterialOrderService.php ; les vues order/delivery,
 * order/new_by_supplier, material/stocktaking/manual, material/requisiton/new et convert_by_supplier).
 *
 * Le compte du magasin d'abord (achTf) : l'historique des commandes, les conditions des fournisseurs et les écritures ne
 * répondent qu'à lui ; le consultant lit les matières, le stock, les fournisseurs. Une écriture porte l'employé du jeton du
 * magasin (`sub` de son jeton), comme le panel : sans ce compte, elle n'est pas envoyée.
 *
 *   GET  /dashboard/achats/matieres?shop=            les matières, leur fournisseur, leur stock
 *   GET  /dashboard/achats/fournisseurs?shop=        les fournisseurs, leurs conditions (jours, délai, minimum) et contacts
 *   GET  /dashboard/achats/tarifs?shop=&fournisseur= le prix en vigueur, les changements à venir, l'historique
 *   GET  /dashboard/achats/commandes?shop=           en cours (NEW, IN_TRANSIT), reçues (DELIVERED ; &matiere= : celles d'une
 *                                                    matière), demandes d'achat (PENDING), commandes complémentaires (NEW)
 *   GET  /dashboard/achats/commande?shop=&id=        une commande à réceptionner, ligne par ligne (`include=products,in_transit`)
 *   GET  /dashboard/achats/execution?shop=&id=       la commande chez le fournisseur : comparaison, transport, documents, CMR
 *   GET  /dashboard/achats/livree?shop=&id=          une commande reçue, ligne par ligne (`/deliveries/{id}`)
 *   GET  /dashboard/achats/besoin?shop=&fournisseur=&jours=&debut=&ventes=&demande=   le besoin calculé par TF Buddy
 *   GET  /dashboard/achats/stock?shop=               le stock, les minimums, le dernier inventaire, les matières hors stock
 *   GET  /dashboard/achats/inventaires?shop=         l'historique des inventaires ; &id= : le détail d'un inventaire
 *   GET  /dashboard/achats/hors-produit?shop=        les motifs hors produit, les fournisseurs, leurs commandes livrées
 *   GET  /dashboard/achats/unites                    les unités de TF Buddy (livraison libre : une unité compatible)
 *   GET  /dashboard/achats/piece?shop=&uuid=         l'adresse signée d'une pièce jointe d'une réclamation du magasin
 *   GET  /dashboard/achats/lot?shop=&id=            un changement de prix d'un fournisseur annoncé par une notification (lot 4)
 *   GET  /dashboard/achats/document?shop=&type=commande|demande|inventaire|tarif|complement|fournisseur&id=[&doc=]
 *                                                    la pièce, au gabarit des documents (complément, document du fournisseur : tels quels)
 *   POST /dashboard/achats/{commander|demande|demande-cloturer|demandes-cloturer|receptionner|email|archiver|
 *                           complement-archiver|livraison-libre|fournisseur-tva|fournisseur-libre|minimum|codes|
 *                           inventaire|inventaire-modifier|inventaire-annuler|hors-produit|lot-lu|contact}
 *        (`lot-lu` : « J'ai pris connaissance » d'un changement de prix ; `contact` : ajouter, modifier, retirer un contact)
 *        (`codes` : les codes-barres scannés à l'inventaire, reconnus par TF Buddy — `stocktakings/verify-codes`)
 *
 * Toute écriture part avec le compte TF Buddy du magasin seul, et le bon (achBonMagasin) ; restée sans réponse, elle est
 * dite « incertaine » et n'est jamais renvoyée d'ici (achEchec).
 *
 * L'écran n'envoie que des numéros et des quantités : le serveur relit dans TF Buddy le colis, le prix, le SKU et la
 * position du catalogue d'une commande, les lignes en route d'une réception, le stock d'un inventaire.
 */

/** Un minimum par jour à partir duquel c'est un chiffre posé pour remplir (999 à Gosselies, 03/12/2026), pas un besoin. */
const ACH_MINI_FAUX = 500.0;
/** Une demande d'achat plus vieille que ce nombre de jours se clôture d'un coup (décision 2 du 03/12/2026). */
const ACH_DEMANDE_VIEILLE = 30;
/** Les refus de TF Buddy qui ont un nom, dits au magasin. */
const ACH_ERREURS = [
    'DELIVERY_SHIPMENT_UPDATED' => 'le fournisseur a modifié l’envoi entre-temps : la commande se relit, vérifiez les lignes avant de réceptionner',
    'MISSING_DATA' => 'il manque une donnée à la demande',
    // Lot 4 (§30) : le message du panel (manual_open_delivery.view.php), dit en français.
    'MANUAL_DELIVERY_UNIT_NOT_SUPPORTED' => 'l’unité choisie n’est pas de la famille de l’unité de la matière (masse, volume ou pièce) : choisissez une unité de sa famille',
];
/** Les langues d'un contact fournisseur que TF Buddy connaît (une autre y devient `fr`). */
const ACH_LANGUES = ['fr', 'nl', 'en', 'pl'];
const ACH_TYPES_PDF = ['commande', 'demande', 'inventaire', 'tarif', 'complement', 'fournisseur'];
/** Les documents du fournisseur (`supplier-fulfillment/documents`), en français : à l'écran et dans le nom du fichier ; un type
 * inconnu reste « Document » (05/12/2026, audit complet, part 7, B13 et A5). */
const ACH_DOCS_FOURNISSEUR = ['DELIVERY_NOTE' => 'Bon de livraison', 'INVOICE_PROFORMA' => 'Facture pro forma', 'INVOICE' => 'Facture', 'CMR' => 'CMR'];
/** Les familles d'unités de la livraison libre (tfb-panel manual_open_delivery) : une matière se reçoit dans une unité de sa famille. */
const ACH_UNITES = ['kg' => 'masse', 'g' => 'masse', 'l' => 'volume', 'lt' => 'volume', 'ml' => 'volume', 'szt' => 'piece', 'pcs' => 'piece', 'pc' => 'piece', 'pièce' => 'piece', 'piece' => 'piece', 'st' => 'piece'];
/** Les unités où le prix géré du réseau (par gramme, par millilitre) se multiplie par 1 000 (delivery.view.php). */
const ACH_UNITES_MILLE = ['kg', 'l', 'lt'];

/* ── Ce qui ne dépend de rien (testé : panel/bin/tests_achats.php) ──────────────────────────────────────────────── */

function achShop(?array $b = null): int { return (int) (($b ?? $_GET)['shop'] ?? 0); }

function achDate($v): ?string
{
    $v = trim((string) $v);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) { return null; }
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $v);
    return $d && $d->format('Y-m-d') === $v ? $v : null;
}

function achNombre($v): ?float { return is_numeric($v) ? (float) $v : null; }
function achTxt($v, int $max = 190): string { return mb_substr(trim(is_scalar($v) ? (string) $v : ''), 0, $max); }

/** Une liste de TF Buddy, quelle que soit son enveloppe (`{data: […]}`, `{items: […]}` ou la liste elle-même). */
function achListe($c): array
{
    if (!is_array($c)) { return []; }
    if (array_is_list($c)) { return array_values(array_filter($c, 'is_array')); }
    foreach (['data', 'items', 'results'] as $k) { if (is_array($c[$k] ?? null)) { return achListe($c[$k]); } }
    return [];
}

/** Un objet de TF Buddy (`{data: {…}}` ou l'objet lui-même). */
function achObjet($c): ?array
{
    if (!is_array($c) || $c === [] || array_is_list($c)) { return null; }
    return is_array($c['data'] ?? null) && !array_is_list($c['data']) ? $c['data'] : $c;
}

/** Le nom d'une personne tel que TF Buddy le rend (texte, ou objet {name, surname} / {display_name}). */
function achPersonne($p): string
{
    if (is_array($p)) {
        $n = trim((string) ($p['display_name'] ?? ''));
        return $n !== '' ? $n : trim(((string) ($p['name'] ?? '')) . ' ' . ((string) ($p['surname'] ?? '')));
    }
    return trim(is_scalar($p) ? (string) $p : '');
}

/** La ligne de stock d'une matière (`material-inventory`) ; l'état dit ce qu'il y a à faire. */
function achStockLigne(array $i): array
{
    $stock = (float) ($i['current_quantity'] ?? 0);
    $mini = (float) ($i['minimum_quantity_per_day'] ?? 0);
    $etat = $mini >= ACH_MINI_FAUX ? 'faux' : ($stock < 0 ? 'negatif' : ($mini > 0 && $stock <= 0 ? 'zero' : ($mini > 0 && $stock < $mini ? 'sous' : 'ok')));
    return ['id' => (int) ($i['id_material'] ?? 0), 'nom' => trim((string) ($i['material_name'] ?? '')),
        'cat' => trim((string) ($i['category_name'] ?? '')) ?: 'Sans catégorie', 'idCat' => (int) ($i['id_category'] ?? 0),
        'stock' => round($stock, 3), 'mini' => round($mini, 3), 'unite' => (string) ($i['unit_name'] ?? ''), 'idUnite' => (int) ($i['id_unit'] ?? 0),
        'modif' => substr((string) ($i['last_modified'] ?? ''), 0, 16), 'etat' => $etat];
}

/** Le stock d'un magasin : seulement les matières tenues en stock (`exist_in_inventory`, quand TF Buddy le dit). */
function achStock(array $inventaire): array
{
    $L = [];
    foreach ($inventaire as $i) {
        if (array_key_exists('exist_in_inventory', $i) && (int) $i['exist_in_inventory'] !== 1) { continue; }
        $l = achStockLigne($i);
        if ($l['id'] > 0) { $L[] = $l; }
    }
    $rang = ['negatif' => 0, 'zero' => 1, 'sous' => 2, 'faux' => 3, 'ok' => 4];
    usort($L, static fn ($a, $b) => [$rang[$a['etat']], $a['cat'], mb_strtolower($a['nom'])] <=> [$rang[$b['etat']], $b['cat'], mb_strtolower($b['nom'])]);
    $n = array_count_values(array_column($L, 'etat'));
    return ['lignes' => $L, 'compte' => ['tout' => count($L), 'sous' => ($n['sous'] ?? 0) + ($n['zero'] ?? 0) + ($n['negatif'] ?? 0),
        'zero' => ($n['zero'] ?? 0) + ($n['negatif'] ?? 0), 'faux' => $n['faux'] ?? 0]];
}

/** Une matière (`/shops/{s}/materials`), son fournisseur (connected-materials) et son stock. */
function achMatiere(array $m, ?array $stock, ?array $four): array
{
    $prix = static fn ($v) => is_numeric($v) ? round((float) $v, 4) : null;
    $noms = static fn ($v) => array_values(array_filter(array_map(static fn ($x) => is_array($x) ? trim((string) ($x['name'] ?? '')) : trim((string) $x), is_array($v) ? $v : ($v ? explode(',', (string) $v) : [])), static fn ($s) => $s !== ''));
    return ['id' => (int) ($m['id'] ?? 0), 'nom' => trim((string) ($m['name'] ?? '')),
        'cat' => $stock['cat'] ?? (trim((string) ($m['category_name'] ?? '')) ?: 'Sans catégorie'),
        'unite' => (string) ($m['unit_name'] ?? ''), 'idUnite' => (int) ($m['id_unit'] ?? 0),
        'source' => strtoupper((string) ($m['source_type'] ?? '')) === 'OPEN' ? 'libre' : 'centrale',
        'prix' => $prix($m['base_unit_price_net'] ?? null), 'prixTtc' => $prix($m['base_unit_price_gross'] ?? null),
        'prixConseille' => $prix($m['suggested_base_unit_price_net'] ?? null), 'tva' => $prix($m['vat_rate'] ?? null),
        'recettes' => array_merge($noms($m['recipe_names'] ?? null), $noms($m['subrecipe_names'] ?? null)),
        // Lot 4 (§24) : les allergènes de la matière (`allergens` : {id, code, name}), en texte.
        'allergenes' => array_values(array_unique(array_map(static fn ($s) => mb_substr($s, 0, 40), $noms($m['allergens'] ?? null)))),
        'fournisseur' => $four['nom'] ?? null, 'idFournisseur' => $four['id'] ?? null, 'sku' => $four['sku'] ?? null,
        'stock' => $stock['stock'] ?? null, 'mini' => $stock['mini'] ?? null, 'etat' => $stock['etat'] ?? null];
}

/** Les jours de livraison d'un fournisseur (ISO : 1 lundi … 7 dimanche), qu'ils viennent en nombres, en texte ou en {id}. */
function achJours($v): array
{
    if (is_string($v)) { $v = preg_split('/[\s,;]+/', $v) ?: []; }
    $j = [];
    foreach ((array) $v as $x) {
        $n = is_array($x) ? (int) ($x['id'] ?? $x['day'] ?? 0) : (int) $x;
        if ($n === 0 && is_numeric($x)) { $n = 7; }
        if ($n >= 1 && $n <= 7) { $j[$n] = $n; }
    }
    sort($j);
    return array_values($j);
}

/**
 * Les prochaines dates de livraison possibles : un jour de livraison du fournisseur, au moins `délai` heures après
 * maintenant (comme `getNextValidDeliveryDate` du panel). Sans jours connus, tous les jours.
 */
function achDatesLivraison(array $jours, int $delaiH, DateTimeImmutable $maintenant, int $n = 6): array
{
    $d = $maintenant->modify('+' . max(0, $delaiH) . ' hours')->setTime(0, 0);
    $out = [];
    for ($i = 0; $i < 60 && count($out) < $n; $i++, $d = $d->modify('+1 day')) {
        if ($jours === [] || in_array((int) $d->format('N'), $jours, true)) { $out[] = $d->format('Y-m-d'); }
    }
    return $out;
}

/**
 * Les conditions d'un fournisseur : `order-config` et `delivery-terms` réunis. Les paliers de frais de port sont ceux de
 * TF Buddy (Swagger de test du 04/12/2026 ; tfb-panel new_by_supplier, convert_by_supplier) : `tiers[]` avec
 * `min_order_value`, `max_order_value` (null : sans limite), `fee_amount` (`freight_cost` pour new_by_supplier), rangés par
 * `tier_order`. Le `delivery_terms` d'`order-config` est ignoré (celui d'un autre magasin) : les jours et le délai viennent
 * de `delivery-terms` du magasin.
 */
function achConditions(?array $cfg, ?array $termes, array $four = []): array
{
    $cfg = $cfg ?? []; $termes = $termes ?? [];
    $jours = achJours($termes['delivery_days'] ?? $four['delivery_day_numbers'] ?? []);
    $delai = (int) ($termes['lead_time_hours'] ?? $four['lead_time_hours'] ?? 0);
    $paliers = [];
    foreach ((array) ($cfg['tiers'] ?? $termes['tiers'] ?? $cfg['delivery_cost_tiers'] ?? []) as $i => $t) {
        if (!is_array($t)) { continue; }
        $paliers[] = ['des' => achNombre($t['min_order_value'] ?? $t['from'] ?? null) ?? 0.0, 'jusque' => achNombre($t['max_order_value'] ?? $t['to'] ?? null),
            'frais' => achNombre($t['fee_amount'] ?? $t['freight_cost'] ?? $t['delivery_cost'] ?? $t['cost'] ?? $t['fee'] ?? null) ?? 0.0,
            'ordre' => (int) ($t['tier_order'] ?? $i + 1)];
    }
    usort($paliers, static fn ($a, $b) => [$a['ordre'], $a['des']] <=> [$b['ordre'], $b['des']]);
    return ['jours' => $jours, 'delai' => $delai, 'minimum' => achNombre($cfg['min_order_value'] ?? $cfg['minimum_order_value'] ?? null),
        'devise' => (string) ($cfg['currency_code'] ?? 'EUR'), 'paliers' => array_map(static fn ($p) => array_diff_key($p, ['ordre' => 1]), $paliers)];
}

/**
 * Les frais de port d'une commande de `$total` HT : le palier où il tombe (`des` ≤ total < `jusque`, `jusque` null : sans
 * limite), comme convert_by_supplier ; au-dessus de tous les paliers, rien. Null si le fournisseur n'a pas de palier.
 */
function achFraisPort(?array $cond, float $total): ?float
{
    $P = $cond['paliers'] ?? [];
    if ($P === [] || $total <= 0) { return null; }
    foreach ($P as $p) {
        if ($total >= (float) $p['des'] && ($p['jusque'] === null || $total < (float) $p['jusque'])) { return round((float) $p['frais'], 2); }
    }
    return 0.0;
}

/** Sous le minimum de commande du fournisseur : ce qui manque (0 si rien ne manque ou s'il n'y a pas de minimum). */
function achManqueMinimum(?array $cond, float $total): float
{
    $min = (float) ($cond['minimum'] ?? 0);
    return $min > 0 && $total < $min ? round($min - $total, 2) : 0.0;
}

/** Un fournisseur (`material-suppliers`). */
function achFournisseur(array $f): array
{
    $adr = trim(implode(' ', array_filter([trim(((string) ($f['street'] ?? '')) . ' ' . ((string) ($f['street_number'] ?? ''))), trim(((string) ($f['zip'] ?? '')) . ' ' . ((string) ($f['city'] ?? '')))])));
    return ['id' => (int) ($f['id'] ?? 0), 'nom' => trim((string) ($f['name'] ?? '')),
        'source' => strtoupper((string) ($f['type'] ?? '')) === 'OPEN' ? 'libre' : 'centrale', 'integre' => !empty($f['integrated_supplier']),
        'email' => (string) ($f['email'] ?? ''), 'tel' => (string) ($f['phone'] ?? ''), 'adresse' => $adr, 'note' => (string) ($f['comment'] ?? '')];
}

/**
 * La variation d'un prix à l'autre, en % du prix à l'unité de base (le prix du colis ÷ sa taille) : quand le colis change
 * (16 pièces à 44,13 €, puis 8 à 22,06 €), le prix du colis baisse de moitié mais pas celui de la pièce (audit fonctionnel
 * du 04/12/2026, 6, bloquant 3). Sans taille d'un côté ou de l'autre, le prix du colis, seulement si c'est la même taille
 * (inconnue des deux côtés) ; sinon rien. L'écran et le PDF du tarif lisent ce seul calcul.
 */
function achVariation(?array $avant, ?array $apres): ?float
{
    if ($avant === null || $apres === null || $avant['prix'] === null || $apres['prix'] === null) { return null; }
    $ca = $avant['colis'] ?? null; $cb = $apres['colis'] ?? null;
    if ($ca > 0 && $cb > 0) { $a = $avant['prix'] / $ca; $b = $apres['prix'] / $cb; }
    elseif ($ca === null && $cb === null) { $a = $avant['prix']; $b = $apres['prix']; }
    else { return null; }
    return $a > 0 ? round(($b - $a) / $a * 100, 2) : null;
}

/**
 * Les tarifs d'un fournisseur (`price-lists/global/schedule?include_history=1`), produit par produit : le prix en
 * vigueur, les changements à venir, l'historique (comme getGroupedGlobalPriceSchedule du panel). Chaque prix garde la
 * taille de son colis et son prix à l'unité (`unitaire`) ; le colis, l'unité et la TVA du produit sont ceux du prix en
 * vigueur, sinon du premier à venir, sinon du dernier connu (le « representative » du panel), pas ceux de la première
 * ligne lue. Les variations (`variation` : depuis le prix précédent ; `variationAvenir` : du prix en vigueur au prochain ;
 * celle de chaque prix de l'historique depuis le précédent) se comptent à l'unité (achVariation).
 * `matieres` : les matières de la franchise reliées au produit (`franchisee_material_name`, SaPriceSchedule du Swagger de
 * test) ; la jointure de TF Buddy rend un prix une fois par matière reliée : il n'entre qu'une fois (audit fonctionnel du
 * 04/12/2026, 6, « Différent » 2).
 */
function achTarifs(array $lignes, string $aujourdhui): array
{
    $g = []; $brut = []; $vus = [];
    foreach ($lignes as $r) {
        $k = (string) ($r['product_id'] ?? $r['sku'] ?? '');
        if ($k === '') { continue; }
        $colis = achNombre($r['package_size'] ?? null);
        $colis = $colis !== null && $colis > 0 ? $colis : null;
        $prix = achNombre($r['price_net'] ?? null);
        $e = ['le' => substr((string) ($r['valid_from'] ?? ''), 0, 10), 'prix' => $prix, 'colis' => $colis,
            'unitaire' => $prix !== null && $colis !== null ? round($prix / $colis, 6) : null];
        $g[$k] ??= ['id' => $k, 'nom' => trim((string) ($r['name'] ?? '')), 'sku' => (string) ($r['sku'] ?? ''),
            'colis' => null, 'unite' => '', 'tva' => null, 'actuel' => null, 'avenir' => [], 'histoire' => [], 'matieres' => []];
        $mf = achTxt($r['franchisee_material_name'] ?? '', 160);
        if ($mf !== '' && !in_array($mf, $g[$k]['matieres'], true)) { $g[$k]['matieres'][] = $mf; }
        $cle = $k . '|' . $e['le'] . '|' . json_encode([$prix, $colis]);
        if (isset($vus[$cle])) { continue; }
        $vus[$cle] = true;
        $brut[$k][$e['le']] = $r;
        $g[$k]['histoire'][] = $e;
        if ($e['le'] > $aujourdhui) { $g[$k]['avenir'][] = $e; }
        elseif ($g[$k]['actuel'] === null || $e['le'] > $g[$k]['actuel']['le']) { $g[$k]['actuel'] = $e; }
    }
    foreach ($g as $k => &$p) {
        usort($p['avenir'], static fn ($a, $b) => strcmp($a['le'], $b['le']));
        usort($p['histoire'], static fn ($a, $b) => strcmp($a['le'], $b['le']));
        // Le prix d'avant (pour dire la hausse ou la baisse du prix en vigueur).
        $avant = array_values(array_filter($p['histoire'], static fn ($e) => $p['actuel'] !== null && $e['le'] < $p['actuel']['le']));
        $p['precedent'] = $avant ? end($avant) : null;
        $rep = $p['actuel'] ?? $p['avenir'][0] ?? end($p['histoire']);
        $r = $brut[$k][$rep['le']] ?? [];
        $p['colis'] = $rep['colis'];
        $p['unite'] = (string) ($r['package_unit'] ?? '');
        $p['tva'] = achNombre($r['vat_rate'] ?? null);
        $p['variation'] = achVariation($p['precedent'], $p['actuel']);
        $p['variationAvenir'] = achVariation($p['actuel'], $p['avenir'][0] ?? null);
        foreach ($p['histoire'] as $i => &$e) { $e['variation'] = $i > 0 ? achVariation($p['histoire'][$i - 1], $e) : null; }
        unset($e);
    }
    unset($p);
    $L = array_values($g);
    usort($L, static fn ($a, $b) => strcmp(mb_strtolower($a['nom']), mb_strtolower($b['nom'])));
    return $L;
}

/** Une commande fournisseur dans une liste (`/shops/{s}/orders`). */
function achCommande(array $o): array
{
    $prep = strtoupper((string) ($o['supplier_fulfillment_status'] ?? ''));
    return ['id' => (int) ($o['id'] ?? 0), 'cle' => (string) ($o['order_key'] ?? ''), 'fournisseur' => trim((string) ($o['supplier_name'] ?? '')),
        'idFournisseur' => (int) ($o['id_supplier'] ?? 0), 'le' => substr((string) ($o['order_date'] ?? ''), 0, 10),
        'attendue' => substr((string) ($o['planned_delivery_date'] ?? $o['in_transit_expected_date'] ?? $o['expected_date'] ?? ''), 0, 10),
        'livree' => substr((string) ($o['delivered_on'] ?? ''), 0, 10), 'statut' => strtoupper((string) ($o['status'] ?? '')),
        'logistique' => (string) ($o['logistics_status'] ?? ''), 'prep' => $prep,
        'change' => !empty($o['has_supplier_changes']) || !empty($o['supplier_fulfillment_changed']),
        'valeur' => achNombre($o['approximate_value_net'] ?? null), 'integre' => !empty($o['integrated_supplier']),
        'email' => substr((string) ($o['sending_email_date'] ?? ''), 0, 16), 'revision' => (int) ($o['shipment_revision'] ?? 0),
        'lignes' => is_array($o['products'] ?? null) ? count($o['products']) : null, 'idShop' => (int) ($o['id_shop'] ?? 0)];
}

/** Une demande d'achat (`material-requisitions`). */
function achDemande(array $r): array
{
    return ['id' => (int) ($r['id'] ?? 0), 'le' => substr((string) ($r['created_at'] ?? ''), 0, 16), 'par' => achPersonne($r['employee'] ?? ''),
        'debut' => substr((string) ($r['beginning_of_period'] ?? ''), 0, 10), 'jours' => (int) ($r['requisition_period_days'] ?? 0),
        'ventes' => (int) ($r['sales_forecast'] ?? 0), 'statut' => strtoupper((string) ($r['status'] ?? '')),
        'type' => (string) ($r['type_of_requisition'] ?? ''), 'valeur' => achNombre($r['estimated_value'] ?? null),
        'lignes' => is_array($r['materials'] ?? null) ? count($r['materials']) : null];
}

/** Les demandes en attente depuis plus de `$jours` jours : leurs numéros. */
function achVieilles(array $demandes, DateTimeImmutable $maintenant, int $jours = ACH_DEMANDE_VIEILLE): array
{
    $limite = $maintenant->modify('-' . $jours . ' days')->format('Y-m-d');
    $ids = [];
    foreach ($demandes as $d) {
        $le = substr((string) ($d['created_at'] ?? $d['le'] ?? ''), 0, 10);
        if (strtoupper((string) ($d['status'] ?? $d['statut'] ?? '')) === 'PENDING' && $le !== '' && $le < $limite && (int) ($d['id'] ?? 0) > 0) { $ids[] = (int) $d['id']; }
    }
    return $ids;
}

/**
 * Le besoin calculé par TF Buddy pour un fournisseur (`stock-minimum-items`), ligne par ligne, arrondi au colis comme
 * le panel (`ceil(qty_to_order / pack_size)`). Un minimum de remplissage (`$minisJour[id] ≥ ACH_MINI_FAUX`, ou à défaut
 * `minimum_quantity / jours`) est écarté du calcul : proposé à 0 et signalé.
 */
function achBesoin(array $lignes, array $minisJour = [], int $jours = 7): array
{
    $L = [];
    foreach ($lignes as $r) {
        $id = (int) ($r['id_material'] ?? 0);
        if ($id <= 0) { continue; }
        $pack = is_array($r['default_pack'] ?? null) ? $r['default_pack'] : (is_array($r['pack'] ?? null) ? $r['pack'] : null);
        $taille = (float) ($pack['package_size_in_base_unit'] ?? $pack['pack_size'] ?? 0);
        $sansColis = $taille <= 0;
        if ($sansColis) { $taille = 1.0; }
        $prixU = achNombre($r['base_unit_price_net'] ?? null);
        $prixColis = achNombre($pack['pack_price_net'] ?? $pack['price_net'] ?? null) ?? ($prixU !== null ? $prixU * $taille : null);
        $aCommander = (float) ($r['qty_to_order'] ?? 0);
        $miniJour = isset($minisJour[$id]) ? (float) $minisJour[$id] : ((float) ($r['minimum_quantity'] ?? 0)) / max(1, $jours);
        $faux = $miniJour >= ACH_MINI_FAUX;
        // Lot 4 (§22) : un produit que le fournisseur ne propose plus (`supplier_product_active` faux : averti, comme le panel)
        // et un stock limité chez lui (`supplier_stock_mode` LIMITED : au plus `supplier_available_packs` colis).
        $actif = !isset($r['supplier_product_active']) || (bool) $r['supplier_product_active'];
        $plafond = strtoupper((string) ($r['supplier_stock_mode'] ?? '')) === 'LIMITED' ? max(0, (int) floor(is_numeric($r['supplier_available_packs'] ?? null) ? (float) $r['supplier_available_packs'] : 0)) : null;
        $propose = $faux || $aCommander <= 0 ? 0 : (int) ceil(round($aCommander / $taille, 6));
        $L[] = ['id' => $id, 'nom' => trim((string) ($r['material_name'] ?? '')), 'cat' => trim((string) ($r['category_name'] ?? '')) ?: 'Sans catégorie',
            'stock' => round((float) ($r['in_stock_quantity'] ?? 0), 3), 'conso' => round((float) ($r['forecasted_usage'] ?? $r['usage_period'] ?? 0), 3),
            'mini' => round((float) ($r['minimum_quantity'] ?? 0), 3), 'aCommander' => round($aCommander, 3),
            // Les commandes des clients, déjà comptées par TF Buddy dans `qty_to_order` (`order_by_client`, comme la demande
            // du panel ; décision du 04/12/2026, audit part 6, D11) : dites sous le besoin, reprises dans la demande d'achat.
            'clients' => round(max(0.0, (float) ($r['order_by_client'] ?? 0)), 3),
            'unite' => (string) ($r['unit_name'] ?? ''), 'idUnite' => (int) ($r['id_unit'] ?? 0), 'sku' => (string) ($r['supplier_sku'] ?? ''),
            'position' => isset($r['catalog_position_id']) && is_numeric($r['catalog_position_id']) ? (int) $r['catalog_position_id'] : null,
            'colis' => $taille, 'sansColis' => $sansColis, 'prixColis' => $prixColis !== null ? round($prixColis, 4) : null, 'prixUnite' => $prixU,
            'tva' => achNombre($r['vat_rate'] ?? null), 'faux' => $faux, 'actif' => $actif, 'plafond' => $plafond,
            'propose' => $plafond !== null ? min($propose, $plafond) : $propose];
    }
    usort($L, static fn ($a, $b) => [$a['cat'] === 'Sans catégorie', $a['cat'], mb_strtolower($a['nom'])] <=> [$b['cat'] === 'Sans catégorie', $b['cat'], mb_strtolower($b['nom'])]);
    return $L;
}

/**
 * Les lignes d'une commande (`POST /shops/{s}/suppliers/{id}/order`) tirées du besoin relu et des colis choisis
 * (`[id_matière => colis]`) : le colis, le prix, le SKU et la position du catalogue viennent de TF Buddy. → [items, inconnues].
 */
function achCommandeItems(array $besoin, array $choix): array
{
    $par = array_column($besoin, null, 'id');
    $items = []; $inconnues = [];
    foreach ($choix as $id => $colis) {
        $id = (int) $id; $colis = (int) $colis;
        if ($colis <= 0) { continue; }
        if (!isset($par[$id])) { $inconnues[] = $id; continue; }
        $l = $par[$id];
        $items[] = ['id_material' => $id, 'supplier_sku' => $l['sku'] !== '' ? $l['sku'] : null, 'catalog_product_id' => $l['position'],
            'material_name' => $l['nom'], 'pack_quantity' => $colis, 'pack_size_in_base_unit' => $l['colis'],
            'id_unit' => $l['idUnite'] ?: 5, 'pack_price_net' => round((float) ($l['prixColis'] ?? 0), 4)];
    }
    return [$items, $inconnues];
}

/** Les mêmes lignes pour `/material-requisitions/{id}/convert` (le format de convert_by_supplier). */
function achConversionItems(array $besoin, array $choix): array
{
    [$items, $inconnues] = achCommandeItems($besoin, $choix);
    $par = array_column($besoin, null, 'id');
    return [array_map(static fn ($i) => ['id_material' => $i['id_material'], 'material_name' => $i['material_name'], 'catalog_position_id' => $i['catalog_product_id'],
        'supplier_sku' => $i['supplier_sku'], 'unit_name' => $par[$i['id_material']]['unite'], 'id_unit' => $i['id_unit'],
        'pack_size_in_base_unit' => $i['pack_size_in_base_unit'], 'pack_quantity' => $i['pack_quantity'], 'pack_price_net' => $i['pack_price_net'],
        'vat_rate' => $par[$i['id_material']]['tva']], $items), $inconnues];
}

/** Les lignes d'une demande d'achat (`POST /shops/{s}/material-requisitions`, le format de material/requisiton/new). */
function achDemandeItems(array $besoin, array $choix): array
{
    $par = array_column($besoin, null, 'id');
    $out = [];
    foreach ($choix as $id => $colis) {
        $id = (int) $id; $colis = (int) $colis;
        if ($colis <= 0 || !isset($par[$id])) { continue; }
        $l = $par[$id];
        $qte = round($colis * $l['colis'], 3);
        $net = (float) ($l['prixUnite'] ?? ($l['colis'] > 0 ? (float) $l['prixColis'] / $l['colis'] : 0));
        $tva = (float) ($l['tva'] ?? 0);
        // `order_by_client` : celui de TF Buddy (le panel renvoie celui de sa liste, requisiton/new.view.php) ; `markup_qty`
        // reste à 0 : `stock-minimum-items` ne le rend pas, et il vaut 0 partout dans les demandes lues en ligne.
        $out[] = ['id_material' => $id, 'minimum_quantity' => $l['mini'], 'usage_period' => $l['conso'], 'markup_qty' => 0, 'order_by_client' => (float) ($l['clients'] ?? 0),
            'in_stock_quantity' => $l['stock'], 'qty_to_order' => $qte, 'base_unit_price_net' => round($net, 4),
            'base_unit_price_gross' => round($net * (1 + $tva / 100), 4), 'vat_rate' => $tva,
            'total_value_gross' => round($net * $qte * (1 + $tva / 100), 2), 'id_unit' => $l['idUnite']];
    }
    return $out;
}

/** Une ligne d'une commande à réceptionner (`/orders/{id}?include=products,in_transit`). */
function achLigneEnRoute(array $p): array
{
    $commande = (float) ($p['ordered_qty'] ?? $p['pack_quantity'] ?? 0);
    return ['cle' => (string) ($p['line_key'] ?? ''), 'id' => (int) ($p['id_material'] ?? 0), 'nom' => trim((string) ($p['material_name'] ?? '')),
        'sku' => (string) ($p['supplier_sku'] ?? ''), 'unite' => (string) ($p['unit_name'] ?? ''), 'idUnite' => (int) ($p['id_unit'] ?? 0),
        'colis' => (float) ($p['pack_size_in_base_unit'] ?? 1), 'prixColis' => (float) ($p['pack_price_net'] ?? 0),
        'commande' => $commande, 'enRoute' => (float) ($p['in_transit_qty'] ?? $commande), 'palette' => (string) ($p['pallet_id'] ?? '')];
}

/**
 * Le prix d'un colis imposé par le réseau pour une matière libre (`suggested_base_unit_price_net`, par unité de base : le
 * gramme, le millilitre, la pièce) : × la taille du colis, × 1 000 en kg ou en litres (tfb-panel order/delivery.view.php et
 * manual_open_delivery). Null si la matière n'a pas de prix géré.
 */
function achPrixGere(?array $matiere, float $taille, string $unite): ?float
{
    if ($matiere === null || ($matiere['source'] ?? '') !== 'libre' || !is_numeric($matiere['prixConseille'] ?? null) || $taille <= 0) { return null; }
    return round((float) $matiere['prixConseille'] * $taille * (in_array(mb_strtolower(trim($unite)), ACH_UNITES_MILLE, true) ? 1000 : 1), 4);
}

/**
 * Le prix de chaque ligne à réceptionner : le prix géré d'une matière libre (imposé), sinon modifiable tant que le
 * fournisseur n'a pas encore révisé l'envoi (`shipment_revision` 0, comme le panel) ; `$matieres` : achMatiere par id.
 */
function achLignesPrix(array $commande, array $lignes, array $matieres): array
{
    $libre = (int) ($commande['shipment_revision'] ?? 0) === 0;
    foreach ($lignes as &$l) {
        $g = achPrixGere($matieres[$l['id']] ?? null, (float) $l['colis'], (string) $l['unite']);
        $l['prixGere'] = $g;
        if ($g !== null) { $l['prixColis'] = $g; }
        $l['prixModifiable'] = $g === null && $libre;
    }
    unset($l);
    return $lignes;
}

/**
 * Le corps de la réception (`POST /orders/{id}/delivery`, celui de order/delivery.view.php) : chaque ligne en route, livrée
 * à la quantité saisie (`$livres`, par clé de ligne ou `m{id_matière}`), sinon à ce qui est en route ; au prix saisi
 * (`$prix`, même clé) si la ligne le permet (`prixModifiable`), sinon au prix de TF Buddy ou au prix géré.
 */
function achReceptionCorps(array $commande, array $lignes, array $livres, string $quand, bool $confirmer, array $prix = []): array
{
    $mat = [];
    foreach ($lignes as $l) {
        $k = $l['cle'] !== '' ? $l['cle'] : 'm' . $l['id'];
        $livre = isset($livres[$k]) && is_numeric($livres[$k]) ? max(0, (int) round((float) $livres[$k])) : (int) round($l['enRoute']);
        $cmd = (int) round($l['commande']);
        $p = !empty($l['prixModifiable']) && isset($prix[$k]) && is_numeric($prix[$k]) && (float) $prix[$k] >= 0 && (float) $prix[$k] < 1e6 ? round((float) $prix[$k], 4) : $l['prixColis'];
        $mat[] = ['line_key' => $l['cle'] !== '' ? $l['cle'] : null, 'supplier_sku' => $l['sku'], 'id_material' => $l['id'], 'material_name' => $l['nom'],
            'ordered_pack_qty' => $cmd, 'delivered_pack_qty' => $livre, 'pack_diff_qty' => $livre - $cmd,
            'pack_size_in_base_unit' => $l['colis'], 'pack_price' => $p, 'id_unit' => $l['idUnite']];
    }
    return ['id_order' => (int) ($commande['id'] ?? 0), 'shipment_revision' => (int) ($commande['shipment_revision'] ?? 0),
        'delivered_on' => $quand, 'materials' => $mat, 'confirm_exclude_unmapped_products' => $confirmer];
}

/**
 * Ce que TF Buddy répond à une réception (`{data: {success_insert_delivery, success_recalculate_costs,
 * excluded_unmapped_products}}`, Swagger de test) : le recalcul du prix de revient a-t-il eu lieu, quels produits sont restés de côté.
 */
function achReceptionReponse($corps): array
{
    $d = is_array($corps) ? (is_array($corps['data'] ?? null) ? $corps['data'] : $corps) : [];
    $ex = array_values(array_filter(array_map(static fn ($p) => is_array($p) ? achTxt($p['material_name'] ?? $p['name'] ?? $p['supplier_sku'] ?? '') : achTxt($p),
        is_array($d['excluded_unmapped_products'] ?? null) ? $d['excluded_unmapped_products'] : []), static fn ($s) => $s !== ''));
    return ['recalcul' => array_key_exists('success_recalculate_costs', $d) ? (bool) $d['success_recalculate_costs'] : null, 'exclus' => $ex];
}

/**
 * Les éléments d'un inventaire saisi (`POST /shops/{s}/materials/stocktakings`, type MANUAL), comme material/stocktaking/
 * manual : TOUTES les matières du stock, comptées à la quantité saisie, les autres à 0 (« Full physical stocktaking
 * replaces current balances, including setting uncounted materials to zero », Swagger de test) ; une matière hors du stock
 * (`$horsStock` : ses ids, lus dans /shops/{s}/materials), comptée au-dessus de zéro, s'ajoute.
 */
function achInventaireElements(array $stock, array $comptes, array $horsStock = []): array
{
    $el = []; $vus = [];
    foreach ($stock as $l) {
        $id = (int) $l['id'];
        $vus[$id] = true;
        $q = isset($comptes[$id]) && is_numeric($comptes[$id]) ? max(0.0, (float) $comptes[$id]) : 0.0;
        $el[] = ['id_material' => $id, 'counted_quantity_in_base_unit' => round($q, 3), 'currency' => 'EUR'];
    }
    $hors = array_flip(array_map('intval', $horsStock));
    foreach ($comptes as $id => $q) {
        if (isset($vus[(int) $id]) || !isset($hors[(int) $id]) || !is_numeric($q) || (float) $q <= 0) { continue; }
        $el[] = ['id_material' => (int) $id, 'counted_quantity_in_base_unit' => round((float) $q, 3), 'currency' => 'EUR'];
    }
    return $el;
}

/** Combien de matières du stock un inventaire saisi met à 0 sans les avoir comptées. */
function achNonComptees(array $stock, array $comptes): int
{
    return count(array_filter($stock, static fn ($l) => !isset($comptes[(int) $l['id']])));
}

/**
 * La quantité d'un code lu, en unité de base : `total_quantity` de `verify-codes` quand TF Buddy le rend (tfb-panel
 * scanner.twig le reprend tel quel : un poids variable n'est pas colis × taille), sinon colis × taille (audit fonctionnel
 * du 04/12/2026, 6, « Différent » 5).
 */
function achQuantiteLue(array $l): float
{
    $tq = achNombre($l['total_quantity'] ?? null);
    return $tq !== null && $tq > 0 ? $tq : (float) ($l['quantity'] ?? 0) * (float) ($l['package_size_in_base_unit'] ?? 0);
}

/**
 * Les éléments d'un inventaire scanné (type SCANNER, tfb-panel scanner.twig) : une ligne par code reconnu par TF Buddy
 * (`verify-codes`, relu côté serveur), `quantity` le nombre de colis lus, `total_quantity_in_base_unit` celui de TF Buddy
 * (achQuantiteLue).
 */
function achScannerElements(array $lus): array
{
    $el = [];
    foreach ($lus as $l) {
        $mid = (int) ($l['id_material'] ?? 0); $n = (float) ($l['quantity'] ?? 0); $t = (float) ($l['package_size_in_base_unit'] ?? 0);
        if ($mid <= 0 || $n <= 0 || trim((string) ($l['code'] ?? '')) === '') { continue; }
        $el[] = ['code' => (string) $l['code'], 'id_package' => isset($l['id_package']) && is_numeric($l['id_package']) ? (int) $l['id_package'] : null, 'id_material' => $mid,
            'name' => trim((string) ($l['material_name'] ?? $l['name'] ?? '')), 'package_size_in_base_unit' => $t, 'id_unit' => (int) ($l['id_unit'] ?? 0),
            'quantity' => $n, 'total_quantity_in_base_unit' => round(achQuantiteLue($l), 3)];
    }
    return $el;
}

/** Les comptés réellement saisis : [id => quantité], nombres seulement. */
function achComptes($v): array
{
    $out = [];
    foreach ((array) $v as $id => $q) {
        if (is_array($q)) { $id = $q['id'] ?? $q['matiere'] ?? 0; $q = $q['qte'] ?? $q['quantite'] ?? null; }
        if ((int) $id > 0 && is_numeric($q) && (float) $q >= 0 && (float) $q < 1e7) { $out[(int) $id] = (float) $q; }
    }
    return $out;
}

/**
 * Les codes-barres d'un inventaire scanné, reconnus par TF Buddy (`verify-codes`, un code par colis scanné), réunis par
 * matière comme material/stocktaking/scanner : le nombre de colis et la quantité en unité de base.
 */
function achCodes(array $lignes): array
{
    // La forme de `verify-codes` (Swagger de test, 04/12/2026) : {id_package, id_material, package_size_in_base_unit, id_unit,
    // quantity, code, group_key, material_name}, un code une fois (« deduplicated »), `quantity` le nombre de colis lus ;
    // `total_quantity` en plus quand TF Buddy le rend (achQuantiteLue).
    $par = [];
    foreach ($lignes as $l) {
        $id = (int) ($l['id_material'] ?? 0);
        if ($id <= 0) { continue; }
        $n = (float) ($l['quantity'] ?? 0);
        $par[$id] ??= ['id' => $id, 'nom' => trim((string) ($l['material_name'] ?? $l['name'] ?? '')), 'colis' => 0.0, 'quantite' => 0.0, 'codes' => []];
        $par[$id]['colis'] += $n;
        $par[$id]['quantite'] += achQuantiteLue($l);
        $c = (string) ($l['code'] ?? '');
        if ($c !== '' && !in_array($c, $par[$id]['codes'], true)) { $par[$id]['codes'][] = $c; }
    }
    return array_values(array_map(static fn ($x) => ['colis' => round($x['colis'], 3), 'quantite' => round($x['quantite'], 3)] + $x, $par));
}

/** Un inventaire (`materials/stocktakings`). */
function achInventaire(array $s): array
{
    return ['id' => (int) ($s['id'] ?? 0), 'le' => substr((string) ($s['created_at'] ?? ''), 0, 16), 'modifie' => substr((string) ($s['updated_at'] ?? ''), 0, 16),
        'par' => achPersonne($s['employee'] ?? ''), 'type' => strtoupper((string) ($s['type'] ?? '')),
        'valeur' => achNombre($s['estimated_value_net'] ?? null), 'valeurTtc' => achNombre($s['estimated_value_gross'] ?? null)];
}

/** La famille d'une unité (masse, volume, pièce), '' si elle n'en a pas. */
function achFamille(string $unite): string { return ACH_UNITES[mb_strtolower(trim($unite))] ?? ''; }

/**
 * Les lignes d'une livraison libre (`POST /shops/{s}/manual-open-deliveries`, tfb-panel manual_open_delivery) : matières
 * libres seulement ; chaque ligne a son fournisseur libre, sa date, son unité (de la famille de celle de la matière), son
 * commentaire, et son prix (imposé si le réseau gère celui de la matière). `$fournisseurs` : les fournisseurs libres
 * (id => nom) ; `$unites` : les unités de TF Buddy (id => nom). → [items, refus (textes)].
 */
function achLivraisonLibreItems(array $lignes, array $matieres, array $fournisseurs, array $unites, string $date, int $fournisseur = 0): array
{
    $par = array_column($matieres, null, 'id');
    $out = []; $refus = [];
    foreach ($lignes as $i => $l) {
        if (!is_array($l)) { continue; }
        $id = (int) ($l['matiere'] ?? 0); $n = (int) ($l['colis'] ?? 0); $t = achNombre($l['taille'] ?? null); $p = achNombre($l['prix'] ?? null);
        if ($id <= 0 || $n <= 0 || $t === null || $t <= 0) { continue; }
        $no = 'ligne ' . ($i + 1);
        $m = $par[$id] ?? null;
        if ($m === null || ($m['source'] ?? '') !== 'libre') { $refus[] = $no . ' : seules les matières libres se reçoivent sans commande'; continue; }
        $f = (int) ($l['fournisseur'] ?? 0) ?: $fournisseur;
        if (!isset($fournisseurs[$f])) { $refus[] = $no . ' : choisissez un fournisseur libre du magasin'; continue; }
        $d = achDate($l['date'] ?? '') ?? $date;
        if ($d > date('Y-m-d')) { $refus[] = $no . ' : la date de livraison est à venir'; continue; }
        $u = (int) ($l['unite'] ?? 0) ?: (int) ($m['idUnite'] ?? 0);
        $nomU = $unites[$u] ?? ((int) ($m['idUnite'] ?? 0) === $u ? (string) $m['unite'] : '');
        if ($nomU === '' || achFamille($nomU) === '' || achFamille($nomU) !== achFamille((string) $m['unite'])) { $refus[] = $no . ' : l’unité ne va pas avec ' . $m['nom'] . ' (' . $m['unite'] . ')'; continue; }
        $g = achPrixGere($m, $t, $nomU);
        if ($g === null && ($p === null || $p < 0)) { $refus[] = $no . ' : le prix du colis manque'; continue; }
        $out[] = ['id_material' => $id, 'material_name' => $m['nom'], 'id_supplier' => $f, 'supplier_name' => $fournisseurs[$f], 'package_count' => $n, 'package_size' => $t,
            'id_unit' => $u, 'unit_name' => $nomU, 'source_price' => $g ?? round((float) $p, 4), 'comment' => achTxt($l['commentaire'] ?? '', 250), 'delivery_date' => $d];
    }
    return [$out, $refus];
}

/** Un numéro de TVA tel que VIES et TF Buddy l'attendent : le pays puis le numéro, sans espace ni point (BE0123456789). */
function achTva($v): ?string
{
    $t = strtoupper((string) preg_replace('/[\s.\-]+/', '', is_scalar($v) ? (string) $v : ''));
    if (preg_match('/^\d{9,10}$/', $t)) { $t = 'BE' . str_pad($t, 10, '0', STR_PAD_LEFT); }
    return preg_match('/^[A-Z]{2}[0-9A-Z]{8,12}$/', $t) ? $t : null;
}

/** Un IBAN lisible : deux lettres, deux chiffres, puis 10 à 30 lettres ou chiffres, et la clé (modulo 97) juste. */
function achIbanValide(string $iban): bool
{
    if (!preg_match('/^[A-Z]{2}[0-9]{2}[A-Z0-9]{10,30}$/', $iban)) { return false; }
    $n = '';
    foreach (str_split(substr($iban, 4) . substr($iban, 0, 4)) as $c) { $n .= ctype_alpha($c) ? (string) (ord($c) - 55) : $c; }
    $r = 0;
    foreach (str_split($n, 7) as $bloc) { $r = (int) (($r . $bloc) % 97); }
    return $r === 1;
}

/** Une commande complémentaire du fournisseur (`/shops/{s}/supplement-orders`). */
function achComplement(array $s): array
{
    $P = achListe($s['products'] ?? []);
    return ['id' => (int) ($s['id'] ?? 0), 'cle' => (string) ($s['reference'] ?? $s['order_key'] ?? ''), 'fournisseur' => trim((string) ($s['supplier_name'] ?? '')),
        'le' => substr((string) ($s['order_date'] ?? $s['created_at'] ?? ''), 0, 10), 'attendue' => substr((string) ($s['expected_date'] ?? ''), 0, 10),
        'statut' => strtoupper((string) ($s['status'] ?? '')), 'idShop' => (int) ($s['id_shop'] ?? 0),
        'lignes' => array_map(static fn ($p) => ['nom' => achTxt($p['name'] ?? '', 120), 'sku' => achTxt($p['sku'] ?? '', 60), 'qte' => achNombre($p['quantity'] ?? null)], $P),
        'valeur' => round(array_sum(array_map(static fn ($p) => (float) ($p['pack_quantity'] ?? 0) * (float) ($p['pack_price_net'] ?? 0), $P)), 2)];
}

/**
 * La commande chez le fournisseur (`/shops/{s}/orders/{id}/supplier-fulfillment`, Swagger de test du 04/12/2026), en liste
 * blanche : l'état, les dates, le motif d'un refus, la comparaison (lignes changées, totaux), le transport sans téléphone
 * ni contact, les documents (`…/documents`) et le CMR (`…/documents/cmr/status`).
 */
function achExecution(array $f, ?array $docs, ?array $cmr): array
{
    $c = is_array($f['comparison'] ?? null) ? $f['comparison'] : [];
    $t = is_array($f['transport'] ?? null) ? $f['transport'] : null;
    $tot = is_array($c['totals'] ?? null) ? $c['totals'] : [];
    $dates = is_array($f['dates'] ?? null) ? $f['dates'] : [];
    return ['statut' => strtoupper((string) ($f['supplier_fulfillment_status'] ?? $f['status'] ?? '')), 'logistique' => strtoupper((string) ($f['logistics_status'] ?? '')),
        'motif' => achTxt($f['reason'] ?? '', 300), 'livraison' => substr((string) ($f['planned_delivery_date'] ?? ''), 0, 10),
        'acceptee' => substr((string) ($dates['accepted_at'] ?? ''), 0, 16), 'finalisee' => substr((string) ($dates['finalized_at'] ?? ''), 0, 16),
        'refusee' => substr((string) ($dates['rejected_at'] ?? ''), 0, 16), 'annulee' => substr((string) ($dates['cancelled_at'] ?? ''), 0, 16),
        'changements' => array_values(array_map(static fn ($x) => ['nom' => achTxt($x['material_name'] ?? '', 120), 'sku' => achTxt($x['supplier_sku'] ?? '', 60),
            'final' => achNombre($x['final_pack_quantity'] ?? null), 'ecart' => achNombre($x['difference'] ?? null), 'raison' => achTxt($x['reason'] ?? '', 200)],
            array_filter((array) ($c['items'] ?? []), 'is_array'))),
        'totaux' => ['commande' => achNombre($tot['ordered_net'] ?? null), 'final' => achNombre($tot['final_net'] ?? null), 'ecart' => achNombre($tot['difference_net'] ?? null)],
        'transport' => $t === null ? null : ['transporteur' => achTxt($t['carrier_name'] ?? $t['carrier'] ?? '', 120), 'chauffeur' => achTxt($t['carrier_driver_name'] ?? '', 80),
            'plaque' => achTxt($t['vehicle_registration_number'] ?? '', 30), 'enlevement' => substr((string) ($t['planned_pickup_date'] ?? ''), 0, 10),
            'livraison' => substr((string) ($t['planned_delivery_date'] ?? ''), 0, 10), 'consignes' => achTxt($t['instructions'] ?? '', 300)],
        // `document_type` / `document_number` : les noms que lit le panel TF Buddy (order/pending.view.php) ; `nom` : le type en
        // français (05/12/2026, audit complet, part 7, B13).
        'documents' => array_values(array_map(static fn ($d) => ['id' => (int) ($d['id'] ?? 0), 'type' => achTxt($d['type'] ?? $d['document_type'] ?? '', 40), 'numero' => achTxt($d['number'] ?? $d['document_number'] ?? '', 60),
            'nom' => ACH_DOCS_FOURNISSEUR[strtoupper(achTxt($d['type'] ?? $d['document_type'] ?? '', 40))] ?? 'Document',
            'le' => substr((string) ($d['created_at'] ?? ''), 0, 10)], array_filter(achListe($docs), static fn ($d) => (int) ($d['id'] ?? 0) > 0))),
        'cmr' => $cmr === null ? null : ['statut' => strtoupper(achTxt($cmr['status'] ?? '', 30)), 'manque' => array_values(array_map(static fn ($x) => achTxt($x, 120), array_filter((array) ($cmr['missing'] ?? []), 'is_scalar')))]];
}

/** Une adresse de pièce jointe qu'on peut ouvrir : https, un nom d'hôte (ni adresse IP, ni localhost), sans identifiant. */
function achUrlSure($u): ?string
{
    $u = is_string($u) ? trim($u) : '';
    $p = $u !== '' ? parse_url($u) : false;
    if (!is_array($p) || strtolower((string) ($p['scheme'] ?? '')) !== 'https' || isset($p['user']) || isset($p['pass'])) { return null; }
    $h = strtolower((string) ($p['host'] ?? ''));
    if ($h === '' || $h === 'localhost' || str_ends_with($h, '.localhost') || filter_var(trim($h, '[]'), FILTER_VALIDATE_IP) !== false || !str_contains($h, '.')) { return null; }
    return $u;
}

/** Un identifiant v4 pour `creation_batch_uuid`. */
function achUuid(): string
{
    $b = random_bytes(16);
    $b[6] = chr((ord($b[6]) & 0x0f) | 0x40); $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
}

/* ── Lot 4 (le confort, 04/12/2026) ──────────────────────────────────────────────────────────────────────────────── */

/** Un contact d'un fournisseur (`material-suppliers/{f}/contacts`), en liste blanche. */
function achContact(array $c): array
{
    return ['id' => (int) ($c['id'] ?? 0), 'nom' => achTxt($c['name'] ?? '', 120), 'email' => achTxt($c['email'] ?? '', 190),
        'tel' => achTxt($c['phone'] ?? '', 40), 'langue' => achTxt($c['locale'] ?? '', 5), 'note' => achTxt($c['note'] ?? '', 500)];
}

/**
 * Le corps d'un contact envoyé à TF Buddy (§20) : le nom, le téléphone et l'e-mail sont demandés (comme TF Buddy), la
 * langue est l'une des siennes. Jamais `id`, `id_shop` ni `id_supplier` : TF Buddy les laisserait changer au PATCH.
 * → [corps | null, erreur | null].
 */
function achContactCorps(array $b): array
{
    $nom = achTxt($b['nom'] ?? '', 120); $tel = achTxt($b['tel'] ?? '', 40); $email = achTxt($b['email'] ?? '', 190);
    if ($nom === '' || $tel === '' || $email === '') { return [null, 'il faut le nom, le téléphone et l’e-mail du contact']; }
    if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) { return [null, 'e-mail illisible']; }
    // Le motif du panel (tfb-panel, contacts d'un fournisseur) : 5 à 20 caractères, chiffres, espaces, + - ( ) (« Différent » 10).
    if (!preg_match('/^[0-9\-+\s()]{5,20}$/', $tel)) { return [null, 'téléphone : 5 à 20 caractères, chiffres, espaces, + - ( ) seulement']; }
    $langue = strtolower(achTxt($b['langue'] ?? '', 5));
    return [['name' => $nom, 'phone' => $tel, 'email' => $email, 'locale' => in_array($langue, ACH_LANGUES, true) ? $langue : 'fr', 'note' => achTxt($b['note'] ?? '', 500)], null];
}

/** Les changements de prix (lots de TF Buddy) annoncés par des notifications du magasin : leurs numéros. */
function achLotsAnnonces($notifs): array
{
    $L = is_array($notifs) ? (array_is_list($notifs) ? $notifs : (is_array($notifs['notifications'] ?? null) ? $notifs['notifications'] : achListe($notifs))) : [];
    $ids = [];
    foreach ($L as $n) {
        if (!is_array($n)) { continue; }
        if (is_numeric($n['batch_id'] ?? null) && (int) $n['batch_id'] > 0) { $ids[(int) $n['batch_id']] = true; }
        $src = strtolower((string) ($n['source_type'] ?? ''));
        if (in_array($src, ['price_change_batch', 'price_change_batch_details'], true) && is_numeric($n['source_id'] ?? null) && (int) $n['source_id'] > 0) { $ids[(int) $n['source_id']] = true; }
    }
    return array_keys($ids);
}

/**
 * Un changement de prix d'un fournisseur (`/price-change-batches/{b}/details`, §19) : null s'il n'est pas du magasin.
 * Chaque ligne : le produit, la matière, l'ancien et le nouveau prix HT du colis, la variation, dès quand.
 */
function achLot($d, int $shop): ?array
{
    $o = is_array($d) ? (is_array($d['data'] ?? null) && isset($d['data']['shop_id']) ? $d['data'] : $d) : null;
    if (!is_array($o) || (int) ($o['shop_id'] ?? 0) !== $shop || (int) ($o['id'] ?? 0) <= 0) { return null; }
    $L = [];
    foreach (achListe($o['items'] ?? []) as $i) {
        if (!is_array($i)) { continue; }
        $nv = achNombre($i['new_price_net'] ?? null); $av = achNombre($i['old_price_net'] ?? null);
        $L[] = ['produit' => achTxt($i['supplier_product_name'] ?? '', 160), 'sku' => achTxt($i['sku'] ?? '', 60), 'matiere' => achTxt($i['material_name'] ?? '', 160),
            'idMatiere' => is_numeric($i['material_id'] ?? null) ? (int) $i['material_id'] : null, 'colis' => achNombre($i['package_size'] ?? null), 'unite' => achTxt($i['package_unit'] ?? '', 20),
            'ancien' => $av, 'nouveau' => $nv, 'variation' => $av !== null && $nv !== null && $av > 0 ? round(($nv - $av) / $av * 100, 1) : null,
            'des' => achDate($i['valid_from'] ?? '') ?? '', 'tva' => achNombre($i['vat_rate'] ?? null)];
    }
    usort($L, static fn ($a, $b) => [$a['des'], mb_strtolower($a['produit'] ?: $a['matiere'])] <=> [$b['des'], mb_strtolower($b['produit'] ?: $b['matiere'])]);
    $statut = strtolower((string) ($o['status'] ?? ''));
    return ['id' => (int) $o['id'], 'idFournisseur' => (int) ($o['supplier_id'] ?? 0), 'statut' => in_array($statut, ['open', 'locked', 'read'], true) ? $statut : 'locked',
        'du' => substr((string) ($o['first_price_change_at'] ?? ''), 0, 10), 'au' => substr((string) ($o['last_price_change_at'] ?? ''), 0, 10),
        'luLe' => substr((string) ($o['read_at'] ?? ''), 0, 16), 'lignes' => $L,
        'hausses' => count(array_filter($L, static fn ($l) => ($l['variation'] ?? 0) > 0)), 'baisses' => count(array_filter($L, static fn ($l) => ($l['variation'] ?? 0) < 0))];
}

/** Les colis choisis au-delà de ce que le fournisseur a en stock (`plafond`, §22) : un texte par ligne. */
function achAuDela(array $besoin, array $choix): array
{
    $par = array_column($besoin, null, 'id');
    $out = [];
    foreach ($choix as $id => $colis) {
        $l = $par[(int) $id] ?? null;
        if ($l !== null && ($l['plafond'] ?? null) !== null && (int) $colis > $l['plafond']) { $out[] = $l['nom'] . ' : ' . $l['plafond'] . ' colis disponibles'; }
    }
    return $out;
}

/** Les colis de chaque matière (`/materials/pack-options`, §29) : id matière → {taille, nom}. */
function achColisOptions($d): array
{
    $out = [];
    foreach (is_array($d) ? (is_array($d['data'] ?? null) ? $d['data'] : $d) : [] as $k => $o) {
        if (!is_array($o)) { continue; }
        $id = (int) ($o['material_id'] ?? (is_numeric($k) ? $k : 0));
        $t = achNombre($o['package_size'] ?? null);
        if ($id > 0 && $t !== null && $t > 0) { $out[$id] = ['taille' => round($t, 4), 'nom' => achTxt($o['package_name'] ?? '', 60)]; }
    }
    return $out;
}

/* ── Les appels à TF Buddy ──────────────────────────────────────────────────────────────────────────────────────── */

/* Les appels passent par la famille commune (tfb_appel.php, 03/12/2026) ; ces noms, utilisés partout, en sont les enveloppes. */
/** Un appel à TF Buddy, le compte du magasin d'abord, puis ceux du cockpit (tfaAppel). */
function achTf(string $methode, string $chemin, ?array $corps = null, int $timeout = 25): array { return tfaAppel($methode, $chemin, $corps, $timeout); }

/** Une lecture : [données, réponse] ; données null si TF Buddy ne répond pas 2xx (tfaLire). */
function achLire(string $chemin, int $timeout = 25): array { return tfaLire($chemin, $timeout); }

/** Des lectures menées de front, le compte du magasin d'abord (tfaParallele). */
function achParallele(array $chemins, int $timeout = 25): array { return tfaParallele($chemins, $timeout); }

/** Un PDF de TF Buddy : [code, octets, type], le compte du magasin d'abord (tfaBinaire). */
function achBinaire(string $chemin): array { return tfaBinaire($chemin); }

/**
 * L'employé du magasin connecté : celui que TF Buddy inscrit sur une commande, un inventaire, une facture. Le jeton de
 * TF Buddy le porte dans `sub` (le panel le recopie en `id_owner` : TFB-Panel core/JwtService.php) ; jusqu'au
 * 04/12/2026, seul `id_owner` était lu et toute écriture signée était refusée au compte connecté.
 */
function achEmploye(): ?int { return tfaDuJeton(['sub', 'id_owner', 'id_employee', 'employee_id']); }

/** Une écriture sans compte du magasin : le panel la signe d'un employé, on ne l'envoie pas. */
function achSansMagasin(string $quoi): array
{
    return tfaRefusMagasin('Pour ' . $quoi . ', connectez le compte TF Buddy du magasin (téléphone, PIN, code SMS) : TF Buddy l’inscrit au nom de la personne connectée.');
}

/** Ce qui appartient à un autre magasin n'est ni lu ni changé d'ici (le compte consultant voit tout le réseau). */
function achAMoi(?array $x, int $shop): bool
{
    return $x !== null && (!isset($x['id_shop']) || (int) $x['id_shop'] === $shop);
}

/**
 * Le compte TF Buddy du magasin, et le bon, avant une écriture (btqBonMagasin : TF Buddy ne compare pas toujours le
 * magasin au jeton) : null si c'est lui ; le refus sinon. Sans le contrôle chargé, rien ne part.
 */
function achBonMagasin(int $shop, string $quoi): ?array
{
    if (!tfaAvecMagasin()) { return achSansMagasin($quoi); }
    if (!function_exists('btqBonMagasin')) { return tfaErreur(503, 'Le contrôle du compte du magasin n’est pas chargé.'); }
    return btqBonMagasin($shop, $quoi);
}

/**
 * Une écriture avec le compte du magasin seul (jamais celui du cockpit à sa place) : [ok, réponse]. Restée sans réponse,
 * elle est `incertain` : elle a pu passer, elle n'est pas renvoyée.
 */
function achEcrireMagasin(string $methode, string $chemin, ?array $corps, int $timeout = 30): array
{
    $r = function_exists('tfbmAppel') && tfaAvecMagasin() ? tfbmAppel($methode, $chemin, $corps, $timeout) : null;
    if ($r === null) { return [false, ['code' => 403, 'corps' => null, 'refus' => true]]; }
    $r += ['refus' => in_array((int) $r['code'], [401, 403], true), 'magasinExpire' => (int) $r['code'] === 401];
    if ((int) $r['code'] === 0) { $r['incertain'] = true; }
    $c = $r['corps'] ?? null;
    $ok = $r['code'] >= 200 && $r['code'] < 300 && !(is_array($c) && array_key_exists('success', $c) && $c['success'] === false);
    if (!$ok && $r['code'] >= 200 && $r['code'] < 300) { $r['code'] = (int) (is_array($c) && is_numeric($c['code'] ?? null) ? $c['code'] : 422); }
    return [$ok, $r];
}

/** Un refus ou une erreur de TF Buddy sur une écriture, dit au magasin. */
function achEchec(array $r, string $quoi): array
{
    // Sans réponse : l'écriture a pu passer. On ne la renvoie pas, on demande de relire avant de recommencer.
    if (!empty($r['incertain'])) {
        http_response_code(504);
        return ['error' => 'TF Buddy n’a pas répondu pour ' . $quoi . ' : issue incertaine, relisez avant de recommencer.', 'incertain' => true, 'relire' => true];
    }
    if (!empty($r['refus'])) { http_response_code(403); $x = pclRefusDit($r, $quoi); return $x + ['error' => $x['texte']]; }
    $c = $r['corps'] ?? null;
    $nom = tfaNomErreur($r);
    $code = (int) ($r['code'] ?? 0);
    http_response_code($code === 409 ? 409 : ($code >= 400 && $code < 500 ? 422 : 502));
    $out = isset(ACH_ERREURS[$nom]) ? ['error' => 'TF Buddy refuse ' . $quoi . ' : ' . ACH_ERREURS[$nom] . '.', 'relire' => true]
        : ['error' => 'TF Buddy refuse ' . $quoi . ' (' . pclMotif($r) . ').'];
    // Des produits du fournisseur que TF Buddy ne relie à aucune matière : la réception se confirme en les laissant de côté.
    $sans = is_array($c) ? ($c['errors']['unmapped_products'] ?? null) : null;
    if (is_array($sans) && $sans !== []) {
        $out['nonRelies'] = array_values(array_map(static fn ($p) => is_array($p) ? achTxt($p['material_name'] ?? $p['name'] ?? $p['supplier_sku'] ?? '') : achTxt($p), $sans));
        $out['error'] = 'TF Buddy ne relie pas ' . count($sans) . ' produit(s) de l’envoi à une matière du magasin : confirmez pour les laisser de côté.';
    }
    return $out;
}

/** Une écriture dans TF Buddy : [ok, réponse] (tfaEcrire). */
function achEcrire(string $methode, string $chemin, array $corps, int $timeout = 30): array { return tfaEcrire($methode, $chemin, $corps, $timeout); }

/** Ce qui ne se lit pas, dit à l'écran (refus d'accès : « connectez le compte du magasin »). */
function achIllisible(array $r, string $quoi): array
{
    if (!empty($r['refus'])) { return pclRefusDit($r, $quoi); }
    return ['ok' => false, 'refus' => false, 'motif' => 'TF Buddy ne rend pas ' . $quoi . ' (' . pclMotif($r) . ').'];
}

/** Le stock du magasin, tel que TF Buddy le tient : [lignes brutes | null, réponse]. */
function achInventaireBrut(int $shop): array
{
    [$d, $r] = achLire('/shops/' . $shop . '/material-inventory');
    return [$d === null ? null : achListe($d), $r];
}

/** Les fournisseurs du magasin, et pour chacun les matières qu'il livre (connected-materials, catalog-mappings). */
function achFournisseursEtMatieres(int $shop): array
{
    [$d, $r] = achLire('/shops/' . $shop . '/material-suppliers');
    if ($d === null) { [$d, $r] = achLire('/material-suppliers'); }
    $F = array_values(array_filter(array_map('achFournisseur', $d === null ? [] : achListe($d)), static fn ($f) => $f['id'] > 0));
    $chemins = [];
    foreach ($F as $f) {
        $chemins['c' . $f['id']] = '/material-suppliers/' . $f['id'] . '/connected-materials';
        $chemins['k' . $f['id']] = '/material-suppliers/' . $f['id'] . '/catalog-mappings';
    }
    $P = achParallele($chemins);
    $lien = [];   // id matière → {id, nom, sku} du premier fournisseur qui la livre
    $nb = [];
    foreach ($F as $f) {
        foreach (achListe($P['c' . $f['id']] ?? null) as $m) {
            $mid = (int) ($m['id'] ?? $m['id_material'] ?? 0);
            if ($mid <= 0) { continue; }
            $lien[$mid] ??= ['id' => $f['id'], 'nom' => $f['nom'], 'sku' => (string) ($m['supplier_sku'] ?? '')];
            $nb[$f['id']][$mid] = true;
        }
        foreach (achListe($P['k' . $f['id']] ?? null) as $x) {
            $mid = (int) ($x['material_id'] ?? 0);
            if ($mid <= 0) { continue; }
            $lien[$mid] ??= ['id' => $f['id'], 'nom' => $f['nom'], 'sku' => trim((string) ($x['catalog_product_sku'] ?? ''))];
            $nb[$f['id']][$mid] = true;
        }
    }
    foreach ($F as &$f) { $f['matieres'] = count($nb[$f['id']] ?? []); }
    unset($f);
    return [$F, $lien, $r];
}

/* ── Les lectures ───────────────────────────────────────────────────────────────────────────────────────────────── */

function achMauvaisShop(): array { http_response_code(400); return ['error' => 'shop manquant']; }

/** GET /dashboard/achats/matieres — les matières, leur fournisseur, leur stock. */
function ep_achats_matieres(int $shop): array
{
    @set_time_limit(60);
    [$d, $r] = achLire('/shops/' . $shop . '/materials');
    if ($d === null) { return achIllisible($r, 'les matières du magasin'); }
    [$inv] = achInventaireBrut($shop);
    $st = [];
    foreach (achStock($inv ?? [])['lignes'] as $l) { $st[$l['id']] = $l; }
    [$F, $lien] = achFournisseursEtMatieres($shop);
    $M = [];
    foreach (achListe($d) as $m) {
        $id = (int) ($m['id'] ?? 0);
        if ($id > 0) { $M[] = achMatiere($m, $st[$id] ?? null, $lien[$id] ?? null); }
    }
    usort($M, static fn ($a, $b) => [$a['cat'] === 'Sans catégorie', $a['cat'], mb_strtolower($a['nom'])] <=> [$b['cat'] === 'Sans catégorie', $b['cat'], mb_strtolower($b['nom'])]);
    return ['ok' => true, 'compte' => $r['compte'] ?? null, 'matieres' => $M, 'fournisseurs' => array_map(static fn ($f) => ['id' => $f['id'], 'nom' => $f['nom'], 'source' => $f['source']], $F),
        'stockLu' => $inv !== null, 'magasin' => tfaAvecMagasin()];
}

/** GET /dashboard/achats/fournisseurs — les fournisseurs, leurs conditions et leurs contacts. */
function ep_achats_fournisseurs(int $shop): array
{
    @set_time_limit(60);
    [$F, , $r] = achFournisseursEtMatieres($shop);
    if ($F === [] && ($r['code'] < 200 || $r['code'] >= 300)) { return achIllisible($r, 'les fournisseurs du magasin'); }
    $chemins = [];
    foreach ($F as $f) {
        $chemins['o' . $f['id']] = '/material-suppliers/' . $f['id'] . '/order-config';
        $chemins['t' . $f['id']] = '/shops/' . $shop . '/material-suppliers/' . $f['id'] . '/delivery-terms';
        $chemins['p' . $f['id']] = '/shops/' . $shop . '/material-suppliers/' . $f['id'] . '/contacts';
    }
    $P = achParallele($chemins);
    $lu = 0;
    foreach ($F as &$f) {
        $cfg = achObjet($P['o' . $f['id']] ?? null); $t = achObjet($P['t' . $f['id']] ?? null);
        if ($cfg !== null || $t !== null) { $lu++; }
        $f['conditions'] = $cfg !== null || $t !== null ? achConditions($cfg, $t) : null;
        $f['contacts'] = array_values(array_filter(array_map('achContact', array_filter(achListe($P['p' . $f['id']] ?? null), 'is_array')), static fn ($c) => $c['id'] > 0));
    }
    unset($f);
    usort($F, static fn ($a, $b) => [$b['matieres'] > 0, mb_strtolower($a['nom'])] <=> [$a['matieres'] > 0, mb_strtolower($b['nom'])]);
    return ['ok' => true, 'fournisseurs' => $F, 'conditionsLues' => $lu > 0, 'magasin' => tfaAvecMagasin()];
}

/** GET /dashboard/achats/tarifs?fournisseur= — les tarifs d'un fournisseur. */
function ep_achats_tarifs(int $shop): array
{
    $f = (int) ($_GET['fournisseur'] ?? 0);
    if ($f <= 0) { http_response_code(400); return ['error' => 'fournisseur manquant']; }
    [$d, $r] = achLire('/material-suppliers/' . $f . '/price-lists/global/schedule?include_history=1');
    if ($d === null) { return achIllisible($r, 'les tarifs de ce fournisseur'); }
    $T = achTarifs(achListe($d), date('Y-m-d'));
    return ['ok' => true, 'fournisseur' => $f, 'produits' => $T, 'avenir' => count(array_filter($T, static fn ($p) => $p['avenir'] !== []))];
}

/** GET /dashboard/achats/commandes — en cours, reçues, demandes d'achat. */
function ep_achats_commandes(int $shop): array
{
    @set_time_limit(60);
    [$en, $r] = achLire('/shops/' . $shop . '/orders?status=NEW,IN_TRANSIT');
    if ($en === null) { return achIllisible($r, 'les commandes du magasin'); }
    // Reçues : toutes (plus de coupe à 120, §11 de l'audit), ou celles d'une matière (`id_material`, comme realised.twig).
    $mat = (int) ($_GET['matiere'] ?? 0);
    $P = achParallele(['recues' => '/shops/' . $shop . '/orders?status=DELIVERED' . ($mat > 0 ? '&id_material=' . $mat : ''),
        'demandes' => '/shops/' . $shop . '/material-requisitions?status=PENDING', 'matieres' => '/shops/' . $shop . '/orders/materials',
        'complements' => '/shops/' . $shop . '/supplement-orders']);
    $cmd = static fn ($L) => array_values(array_filter(array_map('achCommande', achListe($L)), static fn ($o) => $o['id'] > 0 && ($o['idShop'] === 0 || $o['idShop'] === $shop)));
    $enCours = $cmd($en);
    usort($enCours, static fn ($a, $b) => [$a['attendue'] ?: '9999', $a['id']] <=> [$b['attendue'] ?: '9999', $b['id']]);
    $recues = $cmd($P['recues']);
    usort($recues, static fn ($a, $b) => [$b['livree'] ?: $b['le'], $b['id']] <=> [$a['livree'] ?: $a['le'], $a['id']]);
    $brutes = achListe($P['demandes']);
    $dem = array_values(array_filter(array_map('achDemande', $brutes), static fn ($x) => $x['id'] > 0 && $x['statut'] === 'PENDING'));
    usort($dem, static fn ($a, $b) => strcmp($b['le'], $a['le']));
    // Les matières déjà commandées (le filtre de Reçues) et les commandes complémentaires du fournisseur (NEW).
    $M = [];
    foreach (achListe($P['matieres']) as $x) {
        $id = (int) ($x['id_material'] ?? 0);
        if ($id > 0) { $M[$id] = ['id' => $id, 'nom' => achTxt($x['material_name'] ?? '', 120) ?: 'matière n° ' . $id]; }
    }
    usort($M, static fn ($a, $b) => strcmp(mb_strtolower($a['nom']), mb_strtolower($b['nom'])));
    $comp = array_values(array_filter(array_map('achComplement', achListe($P['complements'])), static fn ($s) => $s['id'] > 0 && $s['statut'] === 'NEW' && ($s['idShop'] === 0 || $s['idShop'] === $shop)));
    return ['ok' => true, 'compte' => $r['compte'] ?? null, 'enCours' => $enCours, 'recues' => $recues, 'matiere' => $mat > 0 ? $mat : null,
        'matieres' => array_values($M), 'complements' => $comp, 'complementsLus' => $P['complements'] !== null,
        'demandes' => $dem, 'demandesLues' => $P['demandes'] !== null, 'recuesLues' => $P['recues'] !== null,
        'vieilles' => count(achVieilles($brutes, new DateTimeImmutable())), 'magasin' => tfaAvecMagasin()];
}

/** Une commande du magasin, avec ses lignes en route : [commande brute | null, lignes, réponse]. */
function achCommandeEnRoute(int $shop, int $id): array
{
    [$d, $r] = achLire('/orders/' . $id . '?include=products,in_transit');
    $o = achObjet($d);
    if ($o === null || !achAMoi($o, $shop)) { return [null, [], $r]; }
    return [$o, array_values(array_filter(array_map('achLigneEnRoute', achListe($o['products'] ?? [])), static fn ($l) => $l['id'] > 0)), $r];
}

/** GET /dashboard/achats/commande?id= — une commande à réceptionner. */
function ep_achats_commande(int $shop): array
{
    $id = (int) ($_GET['id'] ?? 0);
    if ($id <= 0) { http_response_code(400); return ['error' => 'commande manquante']; }
    [$o, $L, $r] = achCommandeEnRoute($shop, $id);
    if ($o === null) { return $r['code'] >= 200 && $r['code'] < 300 ? ['ok' => false, 'refus' => false, 'motif' => 'Cette commande n’est pas celle du magasin.'] : achIllisible($r, 'cette commande'); }
    $P = achParallele(['f' => '/shops/' . $shop . '/orders/' . $id . '/supplier-fulfillment', 'm' => '/shops/' . $shop . '/materials'], 15);
    $f = achObjet($P['f']);
    return ['ok' => true, 'commande' => achCommande($o), 'lignes' => achLignesPrix($o, $L, achMatieresParId($P['m'])),
        'preparation' => $f === null ? null : ['statut' => strtoupper((string) ($f['supplier_fulfillment_status'] ?? $f['status'] ?? '')), 'le' => substr((string) ($f['updated_at'] ?? $f['changed_at'] ?? ''), 0, 16)]];
}

/** Les matières du magasin (`/shops/{s}/materials`), achMatiere par id. */
function achMatieresParId($d): array
{
    $M = [];
    foreach (achListe($d) as $m) { $x = achMatiere($m, null, null); if ($x['id'] > 0) { $M[$x['id']] = $x; } }
    return $M;
}

/**
 * GET /dashboard/achats/execution?id= — la commande chez le fournisseur (§5, §6 de l'audit) : ce qu'il a changé, le
 * transport, ses documents et le CMR. Lu avec le compte du magasin d'abord, la commande relue (celle du magasin).
 */
function ep_achats_execution(int $shop): array
{
    $id = (int) ($_GET['id'] ?? 0);
    if ($id <= 0) { http_response_code(400); return ['error' => 'commande manquante']; }
    [$d, $r] = achLire('/orders/' . $id);
    if (!achAMoi(achObjet($d), $shop)) { return $d !== null ? ['ok' => false, 'refus' => false, 'motif' => 'Cette commande n’est pas celle du magasin.'] : achIllisible($r, 'cette commande'); }
    $b = '/shops/' . $shop . '/orders/' . $id . '/supplier-fulfillment';
    $P = achParallele(['f' => $b, 'docs' => $b . '/documents', 'cmr' => $b . '/documents/cmr/status'], 20);
    $f = achObjet($P['f']);
    if ($f === null) { return ['ok' => true, 'execution' => null]; }
    return ['ok' => true, 'execution' => achExecution($f, is_array($P['docs']) ? $P['docs'] : null, achObjet($P['cmr']))];
}

/** GET /dashboard/achats/livree?id= — une commande reçue, ligne par ligne. */
function ep_achats_livree(int $shop): array
{
    $id = (int) ($_GET['id'] ?? 0);
    if ($id <= 0) { http_response_code(400); return ['error' => 'commande manquante']; }
    [$d, $r] = achLire('/deliveries/' . $id . '?include=products');
    $o = achObjet($d);
    if ($o === null || !achAMoi($o, $shop)) { return $d !== null ? ['ok' => false, 'refus' => false, 'motif' => 'Cette livraison n’est pas celle du magasin.'] : achIllisible($r, 'cette livraison'); }
    $L = [];
    foreach (achListe($o['products'] ?? []) as $p) {
        $livre = (float) ($p['delivered_pack_qty'] ?? 0); $prix = (float) ($p['pack_price'] ?? $p['pack_price_net'] ?? 0);
        $L[] = ['id' => (int) ($p['id_material'] ?? 0), 'nom' => trim((string) ($p['material_name'] ?? '')), 'sku' => (string) ($p['supplier_sku'] ?? ''),
            'idUnite' => (int) ($p['id_unit'] ?? 0), 'unite' => (string) ($p['unit_name'] ?? ''), 'colis' => (float) ($p['pack_size_in_base_unit'] ?? 1),
            'commande' => (float) ($p['ordered_pack_qty'] ?? 0), 'livre' => $livre, 'ecart' => (float) ($p['pack_diff_qty'] ?? ($livre - (float) ($p['ordered_pack_qty'] ?? 0))),
            'prixColis' => $prix, 'valeur' => round($livre * $prix, 2)];
    }
    return ['ok' => true, 'commande' => achCommande($o), 'lignes' => $L, 'valeur' => round(array_sum(array_column($L, 'valeur')), 2)];
}

/** Les paramètres du calcul (période, début, ventes prévues), bornés comme le panel : 1 à 90 jours, 50 à 300 % (lot 4, §28). */
const ACH_JOURS_MAX = 90;
const ACH_VENTES = [50, 300];
function achParametres(array $q): array
{
    $j = (int) ($q['jours'] ?? 7);
    $v = (int) ($q['ventes'] ?? 100);
    return ['jours' => max(1, min(ACH_JOURS_MAX, $j ?: 7)), 'debut' => achDate($q['debut'] ?? '') ?? date('Y-m-d'), 'ventes' => max(ACH_VENTES[0], min(ACH_VENTES[1], $v ?: 100))];
}

/** Le besoin d'un fournisseur, relu dans TF Buddy : [lignes | null, réponse]. */
function achBesoinLu(int $shop, int $fournisseur, array $p): array
{
    [$d, $r] = achLire('/shops/' . $shop . '/material-suppliers/' . $fournisseur . '/stock-minimum-items?' . http_build_query([
        'requisition_period_days' => $p['jours'], 'beginning_of_period' => $p['debut'], 'sales_forecast' => $p['ventes']]), 40);
    if ($d === null) { return [null, $r]; }
    [$inv] = achInventaireBrut($shop);
    $minis = [];
    foreach ($inv ?? [] as $i) { if ((int) ($i['id_material'] ?? 0) > 0) { $minis[(int) $i['id_material']] = (float) ($i['minimum_quantity_per_day'] ?? 0); } }
    return [achBesoin(achListe($d), $minis, $p['jours']), $r];
}

/** GET /dashboard/achats/besoin — Nouvelle commande : le besoin d'un fournisseur, ses jours de livraison, son minimum. */
function ep_achats_besoin(int $shop): array
{
    $f = (int) ($_GET['fournisseur'] ?? 0);
    if ($f <= 0) { http_response_code(400); return ['error' => 'fournisseur manquant']; }
    @set_time_limit(60);
    $p = achParametres($_GET);
    $prerempli = null;
    // Depuis une demande d'achat : sa période, ses ventes prévues, et ses quantités pour ce fournisseur.
    $dem = (int) ($_GET['demande'] ?? 0);
    if ($dem > 0) {
        [$d] = achLire('/material-requisitions/' . $dem . '?include=materials');
        $o = achObjet($d);
        if ($o !== null && achAMoi($o, $shop)) {
            $p = achParametres(['jours' => $o['requisition_period_days'] ?? 7, 'debut' => substr((string) ($o['beginning_of_period'] ?? ''), 0, 10), 'ventes' => $o['sales_forecast'] ?? 100]);
            $prerempli = [];
            foreach (achListe($o['materials'] ?? []) as $m) { if ((int) ($m['id_material'] ?? 0) > 0) { $prerempli[(int) $m['id_material']] = (float) ($m['qty_to_order'] ?? 0); } }
        }
    }
    [$L, $r] = achBesoinLu($shop, $f, $p);
    if ($L === null) { return achIllisible($r, 'le besoin de ce fournisseur'); }
    if ($prerempli !== null) {
        foreach ($L as &$l) { $l['propose'] = isset($prerempli[$l['id']]) && $prerempli[$l['id']] > 0 ? (int) ceil(round($prerempli[$l['id']] / $l['colis'], 6)) : 0; }
        unset($l);
    }
    $P = achParallele(['o' => '/material-suppliers/' . $f . '/order-config', 't' => '/shops/' . $shop . '/material-suppliers/' . $f . '/delivery-terms']);
    $cond = achConditions(achObjet($P['o']), achObjet($P['t']));
    return ['ok' => true, 'parametres' => $p, 'lignes' => $L, 'conditions' => $cond, 'dates' => achDatesLivraison($cond['jours'], $cond['delai'], new DateTimeImmutable()),
        'demande' => $prerempli !== null ? $dem : null, 'faux' => count(array_filter($L, static fn ($l) => $l['faux'])),
        'magasin' => tfaAvecMagasin()];
}

/** GET /dashboard/achats/stock — le stock, les minimums, le dernier inventaire. */
function ep_achats_stock(int $shop): array
{
    [$inv, $r] = achInventaireBrut($shop);
    if ($inv === null) { return achIllisible($r, 'le stock du magasin'); }
    $S = achStock($inv);
    $P = achParallele(['h' => '/shops/' . $shop . '/materials/stocktakings', 'm' => '/shops/' . $shop . '/materials', 'p' => '/materials/pack-options'], 15);
    $H = array_map('achInventaire', achListe($P['h']));
    usort($H, static fn ($a, $b) => strcmp($b['le'], $a['le']));
    // Les matières hors du stock (« toutes les matières » de manual.twig) : elles se comptent aussi, dans leur catégorie à part.
    $tenues = array_flip(array_column($S['lignes'], 'id'));
    $hors = [];
    foreach (achMatieresParId($P['m']) as $id => $m) {
        if (!isset($tenues[$id])) { $hors[] = ['id' => $id, 'nom' => $m['nom'], 'cat' => 'Hors stock', 'stock' => 0.0, 'mini' => 0.0, 'unite' => $m['unite'], 'idUnite' => $m['idUnite'], 'modif' => '', 'etat' => 'hors'] ; }
    }
    usort($hors, static fn ($a, $b) => strcmp(mb_strtolower($a['nom']), mb_strtolower($b['nom'])));
    // Lot 4 (§29) : le colis de chaque matière, pour compter « + 1 colis » à l'inventaire.
    $colis = array_intersect_key(achColisOptions($P['p']), array_flip(array_merge(array_column($S['lignes'], 'id'), array_column($hors, 'id'))));
    return ['ok' => true, 'dernier' => $H[0] ?? null, 'horsStock' => $hors, 'colis' => (object) $colis, 'magasin' => tfaAvecMagasin()] + $S;
}

/** GET /dashboard/achats/inventaires — l'historique ; &id= : un inventaire et ses lignes. */
function ep_achats_inventaires(int $shop): array
{
    $id = (int) ($_GET['id'] ?? 0);
    if ($id > 0) {
        [$d, $r] = achLire('/stocktakings/' . $id . '?include=items,summary');
        $o = achObjet($d);
        if ($o === null || !achAMoi($o, $shop)) { return $d !== null ? ['ok' => false, 'refus' => false, 'motif' => 'Cet inventaire n’est pas celui du magasin.'] : achIllisible($r, 'cet inventaire'); }
        // La forme de `?include=items,summary` (Swagger de test, 04/12/2026) : `summary_items` le compté par matière,
        // `items` les codes lus (au scanner). TF Buddy ne rend pas le stock d'avant : pas d'écart ici.
        [$inv] = achInventaireBrut($shop);
        $S = [];
        foreach ($inv ?? [] as $i) { $l = achStockLigne($i); if ($l['id'] > 0) { $S[$l['id']] = $l; } }
        $L = [];
        $somme = achListe($o['summary_items'] ?? []) ?: achListe($o['items'] ?? []);
        foreach ($somme as $i) {
            $id = (int) ($i['id_material'] ?? 0);
            $avant = achNombre($i['previous_quantity'] ?? null);
            $compte = achNombre($i['counted_quantity_in_base_unit'] ?? $i['total_quantity_in_base_unit'] ?? $i['counted_quantity'] ?? null);
            $L[] = ['id' => $id, 'nom' => trim((string) ($i['material_name'] ?? '')) ?: ($S[$id]['nom'] ?? 'matière n° ' . $id), 'cat' => $S[$id]['cat'] ?? (trim((string) ($i['category_name'] ?? '')) ?: 'Sans catégorie'),
                'unite' => (string) ($i['unit_name'] ?? $S[$id]['unite'] ?? ''), 'avant' => $avant, 'compte' => $compte,
                'ecart' => $avant !== null && $compte !== null ? round($compte - $avant, 3) : null,
                'valeur' => achNombre($i['value_net'] ?? $i['estimated_value_net'] ?? null)];
        }
        usort($L, static fn ($a, $b) => [$a['cat'], mb_strtolower($a['nom'])] <=> [$b['cat'], mb_strtolower($b['nom'])]);
        $codes = array_values(array_map(static fn ($i) => ['code' => achTxt($i['raw_code'] ?? $i['code'] ?? '', 64), 'id' => (int) ($i['id_material'] ?? 0),
            'colis' => achNombre($i['pack_quantity'] ?? $i['quantity'] ?? null), 'quantite' => achNombre($i['total_quantity_in_base_unit'] ?? null)],
            array_filter(achListe($o['items'] ?? []), static fn ($i) => trim((string) ($i['raw_code'] ?? $i['code'] ?? '')) !== '')));
        return ['ok' => true, 'inventaire' => achInventaire($o), 'lignes' => $L, 'codes' => $codes];
    }
    [$d, $r] = achLire('/shops/' . $shop . '/materials/stocktakings');
    if ($d === null) { return achIllisible($r, 'les inventaires du magasin'); }
    $H = array_map('achInventaire', achListe($d));
    usort($H, static fn ($a, $b) => strcmp($b['le'], $a['le']));
    return ['ok' => true, 'inventaires' => $H, 'magasin' => tfaAvecMagasin()];
}

/** GET /dashboard/achats/hors-produit — les motifs, les fournisseurs, les commandes récentes. */
function ep_achats_hors_produit(int $shop): array
{
    // La commande liée doit être livrée, du magasin et du fournisseur (Swagger de test : `id_order` DELIVERED) : les livrées seulement.
    $P = achParallele(['motifs' => '/material-non-product-complaint-reasons', 'recues' => '/shops/' . $shop . '/orders?status=DELIVERED']);
    [$F] = achFournisseursEtMatieres($shop);
    $C = array_values(array_filter(array_map('achCommande', achListe($P['recues'])), static fn ($o) => $o['id'] > 0 && $o['statut'] === 'DELIVERED' && ($o['idShop'] === 0 || $o['idShop'] === $shop)));
    usort($C, static fn ($a, $b) => strcmp($b['livree'] ?: $b['le'], $a['livree'] ?: $a['le']));
    $motifs = array_values(array_filter(array_map(static fn ($m) => ['code' => (string) ($m['code'] ?? ''), 'nom' => (string) ($m['name'] ?? $m['code'] ?? '')], achListe($P['motifs'])), static fn ($m) => $m['code'] !== ''));
    return ['ok' => true, 'motifs' => $motifs, 'motifsLus' => $P['motifs'] !== null,
        'fournisseurs' => array_map(static fn ($f) => ['id' => $f['id'], 'nom' => $f['nom']], $F),
        'commandes' => array_map(static fn ($o) => ['id' => $o['id'], 'cle' => $o['cle'], 'idFournisseur' => $o['idFournisseur'], 'le' => $o['livree'] ?: $o['le'], 'statut' => $o['statut']], array_slice($C, 0, 200))];
}

/** GET /dashboard/achats/unites — les unités de TF Buddy (`/units`), pour la livraison libre : id, nom, famille. */
function ep_achats_unites(): array
{
    [$d, $r] = achLire('/units', 15);
    if ($d === null) { return achIllisible($r, 'les unités'); }
    $U = [];
    foreach (achListe($d) as $u) {
        $id = (int) ($u['id'] ?? 0); $n = achTxt($u['name'] ?? $u['short_name'] ?? '', 20);
        if ($id > 0 && $n !== '' && achFamille($n) !== '') { $U[] = ['id' => $id, 'nom' => $n, 'famille' => achFamille($n)]; }
    }
    return ['ok' => true, 'unites' => $U];
}

/** Les unités de TF Buddy, id => nom (achLivraisonLibreItems). */
function achUnitesParId(): array
{
    $X = ep_achats_unites();
    return array_column($X['unites'] ?? [], 'nom', 'id');
}

/**
 * GET /dashboard/achats/piece?uuid= — l'adresse signée d'une pièce jointe d'une réclamation (`presigned-url`) : seulement
 * une pièce d'une réclamation du magasin (relue), une adresse https d'un hôte nommé (achUrlSure). Le navigateur l'ouvre.
 */
function ep_achats_piece(int $shop): array
{
    $u = (string) ($_GET['uuid'] ?? '');
    if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $u)) { http_response_code(400); return ['error' => 'pièce inconnue']; }
    [$d, $r] = achLire('/shops/' . $shop . '/material-complaints', 20);
    if ($d === null) { [$d, $r] = achLire('/consultant/shops/material-complaints', 25); $d = $d === null ? null : achReclamationsDe($d, $shop); }
    if ($d === null) { return achIllisible($r, 'les réclamations du magasin'); }
    $a = false;
    foreach (achListe($d) as $c) {
        if (isset($c['id_shop']) && (int) $c['id_shop'] !== $shop) { continue; }
        foreach ((array) ($c['attachments'] ?? []) as $p) { if (is_array($p) && strcasecmp((string) ($p['uuid'] ?? ''), $u) === 0) { $a = true; } }
    }
    if (!$a) { http_response_code(404); return ['error' => 'Cette pièce n’est pas celle d’une réclamation du magasin.']; }
    [$x, $r] = achLire('/material-complaints/attachments/' . rawurlencode($u) . '/presigned-url', 15);
    $url = achUrlSure(is_array($x) ? ($x['url'] ?? $x['data']['url'] ?? null) : null);
    if ($url === null) { http_response_code(502); return ['error' => 'TF Buddy ne rend pas d’adresse sûre pour cette pièce.']; }
    return ['ok' => true, 'url' => $url];
}

/**
 * Un changement de prix annoncé au magasin, relu dans TF Buddy : [lot | null, refus | null]. Le lot doit être annoncé par
 * une notification du magasin (à lire ou lue) AVANT d'être lu : la lecture de TF Buddy (publique, sans contrôle du
 * magasin) verrouille un lot ouvert ; puis son `shop_id` doit être celui du magasin.
 */
function achLotDuMagasin(int $shop, int $id): array
{
    $P = achParallele(['a' => '/shops/' . $shop . '/notifications?status=published', 'l' => '/shops/' . $shop . '/notifications/read?limit=100&offset=0'], 20);
    if (!in_array($id, array_merge(achLotsAnnonces($P['a'] ?? null), achLotsAnnonces($P['l'] ?? null)), true)) {
        return [null, tfaErreur(404, 'Ce changement de prix n’est annoncé par aucune notification du magasin : ouvrez-le depuis sa notification.')];
    }
    [$d, $r] = achLire('/price-change-batches/' . $id . '/details', 20);
    if ($d === null) { return [null, achIllisible($r, 'ce changement de prix')]; }
    $lot = achLot($d, $shop);
    return $lot === null ? [null, tfaErreur(404, 'Ce changement de prix n’est pas celui du magasin.')] : [$lot, null];
}

/** GET /dashboard/achats/lot?id= — un changement de prix d'un fournisseur (la notification « nouveaux prix », §19). */
function ep_achats_lot(int $shop): array
{
    $id = (int) ($_GET['id'] ?? 0);
    if ($id <= 0) { http_response_code(400); return ['error' => 'changement de prix manquant']; }
    if (($x = achBonMagasin($shop, 'lire un changement de prix')) !== null) { return $x; }
    [$lot, $x] = achLotDuMagasin($shop, $id);
    return $lot === null ? $x : ['ok' => true, 'lot' => $lot];
}

/** Les réclamations d'un magasin dans la réponse du réseau (`{shops: [{shop_id, complaints}]}`). */
function achReclamationsDe($d, int $shop): array
{
    foreach ((array) (is_array($d) ? ($d['shops'] ?? []) : []) as $s) {
        if (is_array($s) && (int) ($s['shop_id'] ?? 0) === $shop) { return array_values(array_filter((array) ($s['complaints'] ?? []), 'is_array')); }
    }
    return [];
}

/**
 * GET /dashboard/achats/document?type=commande|demande|inventaire|tarif&id= — la pièce au gabarit des documents (version A,
 * panel/src/doc_magasin.php), composée depuis ce que TF Buddy donne : le bon de commande au fournisseur, la demande
 * d'achat, l'inventaire compté, le tarif d'un fournisseur (`id` : le fournisseur). `original=1` sert l'original TF Buddy.
 */
/**
 * Le refus d'un document : [code HTTP, message]. Ce que le compte du magasin ne trouve pas (404) est « introuvable » (404),
 * et non le refus du compte consultant essayé ensuite (« HTTP 403 : SHOP_TOKEN_REQUIRED ») ; une chose lue qui n'est pas
 * au magasin, 404 ; un autre refus, 403 et son motif (05/12/2026, audit complet, part 7, B9).
 */
function achRefusDocument(?array $d, array $r, string $chemin, string $quoi): array
{
    if ($d === null && !empty($r['refus']) && tfaAvecMagasin()) {
        $m = tfaMagasin('GET', $chemin, null, 20);
        if ($m !== null && (int) $m['code'] === 404) { return [404, $quoi . ' introuvable pour ce magasin']; }
    }
    return [$d === null && !empty($r['refus']) ? 403 : 404, $d === null ? pclMotif($r) : 'ce document n’est pas celui du magasin'];
}

/**
 * Le nom du fichier d'un document du fournisseur : « Bon-de-livraison_BL-2026-1203 » quand TF Buddy donne son type et son
 * numéro, sinon « Document-fournisseur_<commande>_<id> » ; le CMR, « CMR_<commande> » (05/12/2026, audit complet, part 7, A5).
 */
function achNomDocFournisseur(?array $x, string $cle, string $doc): string
{
    if ($doc === 'cmr') { return dmFichier('CMR', $cle); }
    $nom = ACH_DOCS_FOURNISSEUR[strtoupper(achTxt($x['type'] ?? $x['document_type'] ?? '', 40))] ?? 'Document-fournisseur';
    $num = achTxt($x['number'] ?? $x['document_number'] ?? '', 60);
    return $num !== '' ? dmFichier($nom, $num) : dmFichier($nom, $cle, $doc);
}

function ep_achats_document(): void
{
    $json = static function (int $code, string $msg): void {
        http_response_code($code); header('Content-Type: application/json; charset=utf-8'); echo json_encode(['error' => $msg], JSON_UNESCAPED_UNICODE); exit;
    };
    $shop = achShop(); $id = (int) ($_GET['id'] ?? 0); $type = (string) ($_GET['type'] ?? '');
    if ($shop <= 0 || $id <= 0 || !in_array($type, ACH_TYPES_PDF, true)) { $json(400, 'document inconnu'); }
    if (!class_exists('PanelApi') || !PanelApi::configured()) { $json(503, 'TF Buddy n’est pas configuré au cockpit'); }
    @set_time_limit(90);
    // La commande complémentaire et les documents du fournisseur (§4, §6 de l'audit) : les originaux de TF Buddy, tels quels,
    // après avoir relu qu'ils sont du magasin (le complément dans sa liste, le document dans ceux de la commande).
    if ($type === 'complement') {
        [$d, $r] = achLire('/shops/' . $shop . '/supplement-orders', 20);
        $s = array_values(array_filter(array_map('achComplement', achListe($d)), static fn ($x) => $x['id'] === $id && ($x['idShop'] === 0 || $x['idShop'] === $shop)))[0] ?? null;
        if ($s === null) { $json($d === null && !empty($r['refus']) ? 403 : 404, $d === null ? pclMotif($r) : 'ce document n’est pas celui du magasin'); }
        dmOriginal('/supplement-orders/' . $id . '/document?id_shop=' . $shop, dmFichier('Commande-complementaire', $s['cle'] !== '' ? $s['cle'] : (string) $id));
    }
    if ($type === 'fournisseur') {
        $doc = (string) ($_GET['doc'] ?? '');
        if (!preg_match('/^(\d{1,12}|cmr)$/', $doc)) { $json(400, 'document inconnu'); }
        [$d, $r] = achLire('/orders/' . $id, 20);
        $o = achObjet($d);
        if (!achAMoi($o, $shop)) { $json(...achRefusDocument($d, $r, '/orders/' . $id, 'commande')); }
        $base = '/shops/' . $shop . '/orders/' . $id . '/supplier-fulfillment/documents';
        $x = null;
        if ($doc !== 'cmr') {
            [$L] = achLire($base, 20);
            $x = array_values(array_filter(achListe($L), static fn ($x) => (int) ($x['id'] ?? 0) === (int) $doc))[0] ?? null;
            if ($x === null) { $json(404, 'ce document n’est pas celui de la commande'); }
        }
        dmOriginal($base . '/' . $doc, achNomDocFournisseur($x, (string) ($o['order_key'] ?? '') ?: (string) $id, $doc));
    }
    $verif = ['commande' => '/orders/' . $id . '?include=products', 'demande' => '/material-requisitions/' . $id, 'inventaire' => '/stocktakings/' . $id . '?include=items,summary'][$type] ?? null;
    $o = null;
    if ($verif !== null) {
        [$d, $r] = achLire($verif, 20);
        $o = achObjet($d);
        if (!achAMoi($o, $shop)) { $json(...achRefusDocument($d, $r, $verif, ['commande' => 'commande', 'demande' => 'demande d’achat', 'inventaire' => 'inventaire'][$type])); }
    }
    $chemin = ['commande' => '/orders/' . $id . '/document', 'demande' => '/material-requisitions/' . $id . '/document',
        'inventaire' => '/materials/stocktakings/' . $id . '/document', 'tarif' => '/shops/' . $shop . '/material-suppliers/' . $id . '/price-lists/pdf'][$type];
    $m = dmMagasin($shop);
    $four = $type === 'tarif' ? achDocFournisseur($shop, $id) : ($type === 'commande' ? achDocFournisseur($shop, (int) ($o['id_supplier'] ?? 0)) : null);
    $nom = match ($type) {
        'commande' => dmFichier('Bon-de-commande', (string) ($o['order_key'] ?? '') ?: (string) $id),
        'demande' => dmFichier('Demande-d-achat', (string) $id),
        'inventaire' => dmFichier('Inventaire', dmCourt($m), substr((string) ($o['created_at'] ?? ''), 0, 10) ?: (string) $id),
        default => dmFichier('Tarif', $four['nom'] ?? (string) $id, date('Y-m-d')),
    };
    if (!empty($_GET['original'])) { dmOriginal($chemin, $nom); }
    $doc = match ($type) {
        'commande' => achDocCommande($o, $four, $m),
        'demande' => achDocDemande($o, achInventaireBrut($shop)[0] ?? [], $m),
        'inventaire' => achDocInventaire($shop, $id, $m),
        default => achDocTarif($shop, $id, $four, $m),
    };
    if ($doc === null) { dmOriginal($chemin, $nom); }
    dmSortie($doc['html'], $nom, $doc['pied'], 'fr', !empty($doc['paysage']));
}

/** Un fournisseur du magasin (`/shops/{s}/material-suppliers`) : achFournisseur, ou null. */
function achDocFournisseur(int $shop, int $id): ?array
{
    if ($id <= 0) { return null; }
    [$d] = achLire('/shops/' . $shop . '/material-suppliers', 15);
    foreach ($d === null ? [] : achListe($d) as $f) { if ((int) ($f['id'] ?? 0) === $id) { return achFournisseur($f); } }
    return null;
}

/** Le bloc d'un fournisseur (partie de droite d'un bon de commande, d'un tarif). */
function achDocPartieFournisseur(?array $f, string $nomRepli): string
{
    return dmPartie('Fournisseur', $f['nom'] ?? $nomRepli, $f === null ? [] : [$f['adresse'], $f['email'], $f['tel'] !== '' ? 'Tél. ' . $f['tel'] : '']);
}

/** Le bon de commande au fournisseur (A4, version A) : ses lignes en colis, au prix HT du colis. */
function achDocCommande(array $o, ?array $f, array $m): ?array
{
    $c = achCommande($o);
    $L = array_values(array_filter(array_map('achLigneEnRoute', achListe($o['products'] ?? [])), static fn ($l) => $l['id'] > 0));
    if ($L === []) { return null; }
    $R = []; $tot = 0.0;
    foreach ($L as $l) {
        $t = round($l['commande'] * $l['prixColis'], 2); $tot += $t;
        $R[] = [$l['sku'], $l['nom'], dmQ($l['colis']) . "\u{00A0}" . $l['unite'], dmQ($l['commande']), $l['prixColis'] > 0 ? dmEur($l['prixColis']) : '—', $t > 0 ? dmEur($t) : '—'];
    }
    $statuts = ['NEW' => 'envoyée', 'IN_TRANSIT' => 'en route', 'DELIVERED' => 'reçue', 'CANCELLED' => 'annulée'];
    // « Livrer à » : le lieu du magasin, pas l'adresse de facturation, qui va dans l'encadré Facturation (décision du
    // 04/12/2026, audit) ; sans lieu distinct (la même adresse), l'adresse comme avant.
    $lieu = isset($m['lieu']);
    $livrer = dmPartie('Livrer à', $m['nom'] ?? '', [$lieu ? $m['lieu'] : ($m['adresse'] ?? ''), $lieu ? ($m['lieuCp'] ?? '') : ($m['cpVille'] ?? ''), isset($m['tel']) ? 'Tél. ' . $m['tel'] : '']);
    $corps = dmParties($livrer, achDocPartieFournisseur($f, $c['fournisseur']))
        . dmRefs([['Commande', $c['cle'] !== '' ? $c['cle'] : 'n° ' . $c['id']], ['Date', dmDate($c['le'])], ['Livraison attendue', dmDate($c['attendue'])],
            ['État', $statuts[$c['statut']] ?? mb_strtolower($c['statut'])], ['Reçue le', dmDate($c['livree'])]])
        . dmTable([['Réf. fournisseur', '', 30], ['Article', '', null], ['Colis', 'num', 22], ['Colis cdés', 'num', 20], ['Prix colis HT', 'num', 26], ['Total HT', 'num', 26]], $R)
        . dmTotaux([['Total HT estimé', dmEur(round($tot, 2)), true]])
        . dmEncadre('Facturation', [['Société', $m['raison'] ?? ''], ['Adresse', $lieu ? trim(($m['adresse'] ?? '') . (isset($m['cpVille']) ? ', ' . $m['cpVille'] : ''), ', ') : ''],
            ['TVA', $m['tva'] ?? ''], ['Peppol', $m['peppol'] ?? '']])
        . dmNote('Prix HT au tarif connu de TF Buddy à la commande ; la facture du fournisseur fait foi.');
    $ref = $c['cle'] !== '' ? $c['cle'] : 'n° ' . $c['id'];
    $pied = dmPied($m, 'Bon de commande ' . $ref, 'fr');
    return ['html' => dmDoc(['lang' => 'fr', 'type' => 'Bon de commande', 'refs' => $ref . ' · ' . ($f['nom'] ?? $c['fournisseur']), 'corps' => $corps, 'pied' => $pied,
        'titre' => 'Bon de commande ' . $ref]), 'pied' => $pied];
}

/** La demande d'achat (A4, version A) : les matières demandées, par catégorie, avec le stock du moment. */
function achDocDemande(array $o, array $inventaire, array $m): ?array
{
    $dm = achDemande($o);
    $S = [];
    foreach ($inventaire as $i) { $l = achStockLigne($i); if ($l['id'] > 0) { $S[$l['id']] = $l; } }
    $P = [];
    foreach (achListe($o['materials'] ?? []) as $x) {
        $mid = (int) ($x['id_material'] ?? 0); $q = achNombre($x['qty_to_order'] ?? $x['quantity'] ?? null);
        if ($mid <= 0 || $q === null) { continue; }
        $s = $S[$mid] ?? null;
        $P[$s['cat'] ?? 'Sans catégorie'][] = [trim((string) ($x['material_name'] ?? '')) ?: ($s['nom'] ?? 'matière n° ' . $mid), $s !== null ? dmQ($s['stock']) : '—', dmQ($q), $s['unite'] ?? (string) ($x['unit_name'] ?? '')];
    }
    if ($P === []) { return null; }
    ksort($P);
    $R = [];
    foreach ($P as $cat => $L) { $R[] = ['groupe' => $cat]; usort($L, static fn ($a, $b) => strcasecmp($a[0], $b[0])); foreach ($L as $l) { $R[] = $l; } }
    $statuts = ['PENDING' => 'en attente', 'REALISED' => 'commandée', 'REJECTED' => 'refusée', 'CANCELLED' => 'annulée'];
    $fin = $dm['debut'] !== '' && $dm['jours'] > 0 ? date('Y-m-d', strtotime($dm['debut'] . ' +' . ($dm['jours'] - 1) . ' days')) : '';
    $corps = dmRefs([['Demande', 'n° ' . $dm['id']], ['Faite le', dmDate(substr($dm['le'], 0, 10))], ['Par', $dm['par']],
            ['Période', $dm['debut'] !== '' ? ($fin !== '' ? 'du ' : '') . dmDate($dm['debut']) . ($fin !== '' ? ' au ' . dmDate($fin) : '') : ''], /* « au » : Gotham n'a pas « → » (05/12/2026, audit complet, part 4, D2) */ ['État', $statuts[$dm['statut']] ?? mb_strtolower($dm['statut'])]])
        . dmTuiles([['Matières', (string) array_sum(array_map('count', $P))], ['Ventes prévues', $dm['ventes'] > 0 ? dmPct((float) $dm['ventes'], 0) : ''],   // « 120 % » (05/12/2026, audit complet, part 7, B14)
            ['Valeur estimée', $dm['valeur'] !== null ? dmEur($dm['valeur']) : '', null, 'HT']])
        . dmTable([['Matière', '', null], ['En stock', 'num', 24], ['À commander', 'num', 26], ['Unité', '', 18]], $R)
        . dmNote('Stock tel que TF Buddy le tient à l’édition. Une demande d’achat devient une commande au fournisseur au dashboard, Achats › Commandes.');
    $pied = dmPied($m, 'Demande d’achat n° ' . $dm['id'], 'fr');
    return ['html' => dmDoc(['lang' => 'fr', 'type' => 'Demande d’achat', 'refs' => 'n° ' . $dm['id'] . ' · ' . ($m['nom'] ?? ''), 'corps' => $corps, 'pied' => $pied,
        'titre' => 'Demande d’achat ' . $dm['id']]), 'pied' => $pied];
}

/** L'inventaire compté (A4, version A) : par catégorie, attendu, compté, écart (en couleur), valeur. */
function achDocInventaire(int $shop, int $id, array $m): ?array
{
    $_GET['id'] = (string) $id;
    $X = ep_achats_inventaires($shop);
    if (empty($X['ok']) || empty($X['lignes'])) { return null; }
    $inv = $X['inventaire'];
    // Les emballages de chaque matière (au scanner) : la somme des colis de ses codes, comme la colonne « Emballages » de
    // l'original (audit fonctionnel du 04/12/2026, 6, « Différent » 1).
    $emb = [];
    foreach ($X['codes'] ?? [] as $c) { if ($c['id'] > 0 && $c['colis'] !== null) { $emb[$c['id']] = ($emb[$c['id']] ?? 0) + $c['colis']; } }
    $aEmb = $emb !== [];
    // La valeur ligne à ligne : TF Buddy ne la rend pas (summary_items sans prix) et garde les prix du jour du comptage. Le
    // compté × le prix HT d'aujourd'hui n'est donné que s'il retombe sur le total gardé (à 2 cents près) ; sinon l'original.
    $valCalc = null;
    if ($inv['valeur'] !== null && array_filter($X['lignes'], static fn ($l) => $l['valeur'] !== null) === []) {
        [$md] = achLire('/shops/' . $shop . '/materials', 20);
        $px = [];
        foreach ($md === null ? [] : achListe($md) as $x) { $v = achNombre($x['base_unit_price_net'] ?? null); if ((int) ($x['id'] ?? 0) > 0 && $v !== null) { $px[(int) $x['id']] = $v; } }
        $V = [];
        foreach ($X['lignes'] as $l) { if ($l['compte'] === null || !isset($px[$l['id']])) { $V = null; break; } $V[$l['id']] = $l['compte'] * $px[$l['id']]; }
        $valCalc = $md === null ? null : ($V !== null && $V !== [] && abs(round(array_sum($V), 2) - $inv['valeur']) <= 0.02 ? $V : false);
        if (is_array($valCalc)) { foreach ($X['lignes'] as &$l) { $l['valeur'] = round($valCalc[$l['id']], 2); } unset($l); }
    }
    $P = [];
    foreach ($X['lignes'] as $l) { $P[$l['cat']][] = $l; }
    ksort($P);
    $R = []; $nEcarts = 0; $val = 0.0; $aVal = false;
    foreach ($P as $cat => $L) {
        $R[] = ['groupe' => $cat];
        usort($L, static fn ($a, $b) => strcasecmp($a['nom'], $b['nom']));
        foreach ($L as $l) {
            $e = $l['ecart'];
            if ($e !== null && abs($e) > 1e-9) { $nEcarts++; }
            if ($l['valeur'] !== null) { $val += $l['valeur']; $aVal = true; }
            $R[] = [$l['nom'], $l['unite'], dmQ($l['avant']), dmQ($l['compte']),
                $e === null ? '—' : (abs($e) < 1e-9 ? ['t' => '0', 'c' => 'mut'] : ['t' => ($e > 0 ? '+' : '−') . dmQ(abs($e)), 'c' => $e < 0 ? 'ko' : 'ok']),
                $l['valeur'] !== null ? dmEur($l['valeur']) : '', isset($emb[$l['id']]) ? dmQ($emb[$l['id']]) : '—'];
        }
    }
    $types = ['MANUAL' => 'compté à la main', 'SCANNER' => 'au scanner'];
    $le = substr($inv['le'], 0, 10);
    // TF Buddy ne rend pas toujours le stock d'avant (Swagger de test : pas de `previous_quantity`) : sans lui, ni attendu ni écart.
    $aAvant = array_filter($X['lignes'], static fn ($l) => $l['avant'] !== null) !== [];
    $cols = array_merge([['Matière', '', null], ['Unité', '', 16]], $aAvant ? [['Attendu', 'num', 22]] : [], $aEmb ? [['Emballages', 'num', 22]] : [], [['Compté', 'num', 22]], $aAvant ? [['Écart', 'num', 20]] : [], $aVal ? [['Valeur HT', 'num', 24]] : []);
    $R = array_map(static fn ($r) => isset($r['groupe']) ? $r : array_values(array_filter([$r[0], $r[1], $aAvant ? $r[2] : null, $aEmb ? $r[6] : null, $r[3], $aAvant ? $r[4] : null, $aVal ? $r[5] : null], static fn ($c) => $c !== null)), $R);
    $corps = dmRefs([['Inventaire', 'n° ' . $inv['id']], ['Le', dmDate($le) . (strlen($inv['le']) > 10 ? ' à ' . substr($inv['le'], 11, 5) : '')], ['Par', $inv['par']],
            ['Comment', $types[$inv['type']] ?? mb_strtolower($inv['type'])]])
        . dmTuiles(array_merge([['Matières comptées', (string) count($X['lignes'])]], $aEmb ? [['Emballages', dmQ(array_sum($emb))]] : [], $aAvant ? [['Écarts', (string) $nEcarts, $nEcarts > 0 ? 'ko' : null]] : [], [
            ['Valeur du stock', $inv['valeur'] !== null ? dmEur($inv['valeur']) : ($aVal ? dmEur($val) : ''), null, 'HT'],
            ['Valeur TTC', $inv['valeurTtc'] !== null ? dmEur($inv['valeurTtc']) : '']]))
        . dmTable($cols, $R)
        . dmNote(($aAvant ? 'Attendu : le stock que TF Buddy tenait avant le comptage. Un écart négatif est une matière qui manque.'
            : 'Les quantités comptées, telles que TF Buddy les a gardées. Une matière du stock absente de la liste a été mise à zéro.')
            . ($aEmb ? ' Emballages : les colis scannés.' : '')
            . (is_array($valCalc) ? ' Valeur HT : le compté au prix HT de la matière dans TF Buddy.' : ($valCalc === false ? ' La valeur par ligne est dans l’original TF Buddy : elle suit les prix du jour du comptage.' : '')));
    $pied = dmPied($m, 'Inventaire du ' . dmDate($le), 'fr');
    return ['html' => dmDoc(['lang' => 'fr', 'type' => 'Inventaire', 'refs' => dmDate($le) . ' · ' . ($m['nom'] ?? ''), 'corps' => $corps, 'pied' => $pied,
        'titre' => 'Inventaire ' . $le]), 'pied' => $pied];
}

/** Le tarif d'un fournisseur (A4, version A) : le prix HT en vigueur de chaque produit, depuis quand, le prochain changement. */
function achDocTarif(int $shop, int $id, ?array $f, array $m): ?array
{
    if ($f === null) { return null; }
    $_GET['fournisseur'] = (string) $id;
    $X = ep_achats_tarifs($shop);
    if (empty($X['ok']) || empty($X['produits'])) { return null; }
    // La matière de la franchise de chaque produit, comme les « produits mappés » de l'original : celle du tarif, puis les
    // liaisons du catalogue (`catalog-mappings`, par produit ou par SKU). Un produit relié à deux matières les dit toutes deux.
    $noms = static function (array $L, string $cle) { $o = []; foreach ($L as $x) { $c = trim((string) ($x[$cle] ?? '')); $n = achTxt($x['material_name'] ?? '', 160); if ($c !== '' && $n !== '') { $o[$c][$n] = true; } } return $o; };
    [$km] = achLire('/material-suppliers/' . $id . '/catalog-mappings', 15);
    $parProduit = $noms(achListe($km), 'catalog_product_id'); $parSku = $noms(achListe($km), 'catalog_product_sku');
    $mat = [];
    foreach ($X['produits'] as $p) {
        $mat[$p['id']] = implode(', ', array_keys(array_fill_keys($p['matieres'] ?? [], true) + ($parProduit[$p['id']] ?? []) + ($p['sku'] !== '' ? $parSku[$p['sku']] ?? [] : [])));
    }
    $aMat = array_filter($mat, static fn ($n) => $n !== '') !== [];
    $R = [];
    foreach ($X['produits'] as $p) {
        // La variation depuis le prix précédent, au prix à l'unité (achVariation) : un colis qui change n'est pas une baisse.
        $a = $p['actuel']; $v = $p['avenir'][0] ?? null; $var = $p['variation'];
        $R[] = array_merge([$p['sku'], $p['nom']], $aMat ? [$mat[$p['id']] !== '' ? $mat[$p['id']] : '—'] : [], [$p['colis'] !== null ? dmQ($p['colis']) . "\u{00A0}" . $p['unite'] : '', $p['tva'] !== null ? dmPct($p['tva'], 0) : '',
            $a !== null ? ['t' => dmEur($a['prix']), 's' => $var !== null && abs($var) >= 0.05 ? ($var > 0 ? '+' : '−') . dmPct(abs($var)) : ''] : '—',
            $a !== null ? dmDate($a['le']) : '', $v !== null ? ['t' => dmEur($v['prix']), 's' => 'au ' . dmDate($v['le'])
                . ($v['colis'] !== null && $v['colis'] !== $p['colis'] ? ', colis de ' . dmQ($v['colis']) . "\u{00A0}" . $p['unite'] : ''), 'c' => 'att'] : '']);
    }
    $corps = dmParties(dmPartie('Magasin', $m['nom'] ?? '', [$m['adresse'] ?? '', $m['cpVille'] ?? '']), achDocPartieFournisseur($f, ''))
        . dmTuiles([['Produits', (string) count($X['produits'])], ['Changements annoncés', (string) $X['avenir'], $X['avenir'] > 0 ? 'att' : null]])
        . dmTable(array_merge([['Réf.', '', 18], ['Produit', '', null]], $aMat ? [['Matière (franchise)', '', 40]] : [], [['Colis', 'num', 18], ['TVA', 'num', 10], ['Prix HT', 'num', 20], ['Depuis le', '', 20], ['Prochain prix', 'num', 24]]), $R)
        . dmNote('Prix HT par colis, tels que TF Buddy les tient au ' . date('d/m/Y') . ' ; sous le prix, sa variation depuis le prix précédent, au prix à l’unité (un colis qui change de taille n’est pas une baisse).');
    $pied = dmPied($m, 'Tarif ' . $f['nom'], 'fr');
    return ['html' => dmDoc(['lang' => 'fr', 'type' => 'Tarif fournisseur', 'refs' => $f['nom'] . ' · au ' . date('d/m/Y'), 'corps' => $corps, 'pied' => $pied,
        'titre' => 'Tarif ' . $f['nom']]), 'pied' => $pied];
}

/* ── Les écritures ──────────────────────────────────────────────────────────────────────────────────────────────── */

/** Ce que chaque écriture fait, dit dans le refus quand le compte du magasin manque ou n'est pas le bon. */
const ACH_QUOI = ['commander' => 'passer une commande', 'demande' => 'garder une demande d’achat', 'demande-cloturer' => 'clôturer une demande d’achat',
    'demandes-cloturer' => 'clôturer les demandes d’achat', 'receptionner' => 'réceptionner une commande', 'email' => 'envoyer une commande par e-mail',
    'archiver' => 'archiver une commande', 'complement-archiver' => 'archiver une commande complémentaire', 'livraison-libre' => 'enregistrer une livraison libre',
    'fournisseur-tva' => 'chercher un fournisseur par sa TVA', 'fournisseur-libre' => 'ajouter un fournisseur libre', 'minimum' => 'changer un minimum par jour',
    'codes' => 'reconnaître des codes-barres', 'inventaire' => 'valider un inventaire', 'inventaire-modifier' => 'modifier le dernier inventaire',
    'inventaire-annuler' => 'annuler le dernier inventaire', 'hors-produit' => 'déposer une réclamation hors produit',
    'lot-lu' => 'prendre connaissance d’un changement de prix', 'contact' => 'changer les contacts d’un fournisseur'];

/** Les codes-barres envoyés par l'écran : lisibles, 2 000 au plus. → [codes, erreur]. */
function achCodesLus($v): array
{
    $codes = array_values(array_filter(array_map(static fn ($c) => is_scalar($c) ? trim((string) $c) : '', (array) $v), static fn ($c) => preg_match('/^[\x21-\x7E]{3,64}$/', $c) === 1));
    if ($codes === []) { return [[], 'aucun code-barres lisible']; }
    if (count($codes) > 2000) { return [[], 'trop de codes en une fois (2 000 au plus)']; }
    return [$codes, null];
}

/** Les codes relus par TF Buddy (`verify-codes`, compte du magasin) : [lignes | null, réponse]. */
function achVerifierCodes(int $shop, array $codes): array
{
    [$ok, $r] = achEcrireMagasin('POST', '/shops/' . $shop . '/materials/stocktakings/verify-codes', $codes, 40);
    return [$ok ? achListe($r['corps']) : null, $r];
}

/** POST /dashboard/achats/{action}. */
function wr_achats(string $action): array
{
    $b = body();
    $shop = achShop($b);
    if ($shop <= 0) { return achMauvaisShop(); }
    $mal = static function (string $m, int $code = 400): array { http_response_code($code); return ['error' => $m]; };
    // Toute écriture : le compte TF Buddy du magasin seul, et le bon (04/12/2026, reprise de l'audit D).
    if (isset(ACH_QUOI[$action]) && ($x = achBonMagasin($shop, ACH_QUOI[$action])) !== null) { return $x; }
    $emp = achEmploye();
    @set_time_limit(90);
    switch ($action) {
        case 'commander':
        case 'demande': {
            // Nouvelle commande, sur une page (décision 1) : commander, convertir une demande, ou garder en demande d'achat.
            $f = (int) ($b['fournisseur'] ?? 0);
            if ($f <= 0) { return $mal('fournisseur manquant'); }
            $choix = [];
            foreach ((array) ($b['lignes'] ?? []) as $k => $v) {
                if (is_array($v)) { $choix[(int) ($v['matiere'] ?? 0)] = (int) ($v['colis'] ?? 0); } else { $choix[(int) $k] = (int) $v; }
            }
            $choix = array_filter($choix, static fn ($n, $id) => $id > 0 && $n > 0 && $n < 100000, ARRAY_FILTER_USE_BOTH);
            if ($choix === []) { return $mal('aucune ligne à commander'); }
            if ($emp === null) { return achSansMagasin($action === 'demande' ? 'garder une demande d’achat' : 'passer une commande'); }
            $p = achParametres($b);
            [$L, $r] = achBesoinLu($shop, $f, $p);
            if ($L === null) { return achEchec($r, 'la lecture du besoin'); }
            // §22 : pas plus de colis que le fournisseur n'en a (stock limité chez lui, relu).
            if (($trop = achAuDela($L, $choix)) !== []) { return $mal('Le fournisseur n’a pas autant de colis : ' . implode(' ; ', $trop) . '.', 422) + ['auDela' => $trop]; }
            if ($action === 'demande') {
                $items = achDemandeItems($L, $choix);
                if ($items === []) { return $mal('aucune ligne reconnue par TF Buddy'); }
                [$ok, $r] = achEcrireMagasin('POST', '/shops/' . $shop . '/material-requisitions', ['requisition_items' => $items, 'requisition_period_days' => $p['jours'],
                    'beginning_of_period' => $p['debut'], 'sales_forecast' => $p['ventes'], 'type_of_requisition' => 'standard', 'id_employee' => $emp, 'id_shop' => $shop]);
                if (!$ok) { return achEchec($r, 'la demande d’achat'); }
                $id = pclDonnee($r['corps'])['inserted_id'] ?? null;
                tfaJournal('achats', $shop, 'demande d’achat gardée' . ($id ? ' n° ' . $id : '') . ' (' . count($items) . ' lignes)');
                return ['ok' => true, 'demande' => is_numeric($id) ? (int) $id : null];
            }
            $date = achDate($b['livraison'] ?? '');
            if ($date === null || $date < date('Y-m-d')) { return $mal('date de livraison manquante ou passée'); }
            // Sous le minimum de commande du fournisseur, rien ne part (§15 de l'audit ; convert_by_supplier le bloque aussi).
            $P = achParallele(['o' => '/material-suppliers/' . $f . '/order-config', 't' => '/shops/' . $shop . '/material-suppliers/' . $f . '/delivery-terms']);
            $cond = achConditions(achObjet($P['o']), achObjet($P['t']));
            $dem = (int) ($b['demande'] ?? 0);
            [$items, $inconnues] = $dem > 0 ? achConversionItems($L, $choix) : achCommandeItems($L, $choix);
            if ($items === []) { return $mal('aucune ligne reconnue par TF Buddy'); }
            $valeur = round(array_sum(array_map(static fn ($i) => $i['pack_quantity'] * $i['pack_price_net'], $items)), 2);
            if (($manque = achManqueMinimum($cond, $valeur)) > 0) {
                return $mal('Sous le minimum de commande du fournisseur (' . number_format((float) $cond['minimum'], 2, ',', ' ') . ' € HT) : il manque '
                    . number_format($manque, 2, ',', ' ') . ' €. Complétez la commande ou gardez-la en demande d’achat.', 422) + ['manque' => $manque];
            }
            $port = achFraisPort($cond, $valeur);
            if ($dem > 0) {
                [$d] = achLire('/material-requisitions/' . $dem);
                if (!achAMoi(achObjet($d), $shop)) { return $mal('cette demande d’achat n’est pas celle du magasin'); }
                $nomF = '';
                [$F] = achFournisseursEtMatieres($shop);
                foreach ($F as $x) { if ($x['id'] === $f) { $nomF = $x['nom']; } }
                [$ok, $r] = achEcrireMagasin('POST', '/material-requisitions/' . $dem . '/convert', ['id_requisition' => $dem, 'id_employee' => $emp, 'id_shop' => $shop,
                    'id_supplier' => $f, 'supplier_name' => $nomF, 'expected_date' => $date, 'items' => $items]);
                if (!$ok) { return achEchec($r, 'la commande'); }
                tfaJournal('achats', $shop, 'demande d’achat n° ' . $dem . ' commandée (' . count($items) . ' lignes, livraison le ' . $date . ')');
                return ['ok' => true, 'inconnues' => $inconnues, 'valeur' => $valeur, 'port' => $port];
            }
            [$ok, $r] = achEcrireMagasin('POST', '/shops/' . $shop . '/suppliers/' . $f . '/order', ['id_employee' => $emp, 'expected_date' => $date, 'items' => $items]);
            if (!$ok) { return achEchec($r, 'la commande'); }
            tfaJournal('achats', $shop, 'commande au fournisseur ' . $f . ' (' . count($items) . ' lignes, ' . number_format($valeur, 2, ',', ' ') . ' € HT, livraison le ' . $date . ')');
            return ['ok' => true, 'inconnues' => $inconnues, 'valeur' => $valeur, 'port' => $port];
        }
        case 'demande-cloturer':
        case 'demandes-cloturer': {
            // Clôturer (décision 2) : `REALISED` dans TF Buddy. Une, ou toutes celles de plus d'un mois.
            if ($action === 'demande-cloturer') {
                $id = (int) ($b['id'] ?? 0);
                if ($id <= 0) { return $mal('demande manquante'); }
                [$d] = achLire('/material-requisitions/' . $id);
                if (!achAMoi(achObjet($d), $shop)) { return $mal('cette demande d’achat n’est pas celle du magasin'); }
                $ids = [$id];
            } else {
                [$d, $r] = achLire('/shops/' . $shop . '/material-requisitions?status=PENDING');
                if ($d === null) { return achEchec($r, 'la lecture des demandes d’achat'); }
                $ids = achVieilles(array_filter(achListe($d), static fn ($x) => achAMoi($x, $shop)), new DateTimeImmutable());
            }
            $faites = []; $echec = null;
            foreach ($ids as $id) {
                [$ok, $r] = achEcrireMagasin('PATCH', '/material-requisitions/' . $id, ['status' => 'REALISED'], 20);
                if ($ok) { $faites[] = $id; } elseif ($echec === null) { $echec = $r; }
                if (!empty($r['incertain'])) { break; }
            }
            if ($faites === [] && $echec !== null) { return achEchec($echec, 'la clôture'); }
            if ($faites !== []) { tfaJournal('achats', $shop, count($faites) . ' demande(s) d’achat clôturée(s)'); }
            return ['ok' => true, 'cloturees' => count($faites), 'restantes' => count($ids) - count($faites), 'incertain' => $echec !== null && !empty($echec['incertain'])];
        }
        case 'receptionner': {
            $id = (int) ($b['id'] ?? 0);
            if ($id <= 0) { return $mal('commande manquante'); }
            if ($emp === null) { return achSansMagasin('réceptionner une commande'); }
            $quand = trim((string) ($b['quand'] ?? ''));
            // L'heure du magasin (Europe/Brussels, celle du champ du navigateur), et pas de date future : TF Buddy la prenait
            // (05/12/2026, audit complet, part 7, B12). Dix minutes de marge pour une horloge qui avance.
            $ici = new DateTimeImmutable('now', new DateTimeZone('Europe/Brussels'));
            if (!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $quand)) { $quand = $ici->format('Y-m-d\TH:i'); }
            elseif ($quand > $ici->modify('+10 minutes')->format('Y-m-d\TH:i')) { return $mal('la date de livraison est dans le futur : mettez le jour et l’heure où la commande est arrivée', 422); }
            [$o, $L, $r] = achCommandeEnRoute($shop, $id);
            if ($o === null) { return $r['code'] >= 200 && $r['code'] < 300 ? $mal('cette commande n’est pas celle du magasin') : achEchec($r, 'la lecture de la commande'); }
            if ($L === []) { return $mal('cette commande n’a rien en route'); }
            // Le prix de chaque ligne (§7) : géré par le réseau (imposé), sinon modifiable tant que l'envoi n'a pas été révisé.
            [$md] = achLire('/shops/' . $shop . '/materials', 20);
            $L = achLignesPrix($o, $L, achMatieresParId($md));
            $livres = []; $prix = [];
            foreach ((array) ($b['livres'] ?? []) as $k => $v) { if (is_numeric($v) && (float) $v >= 0 && (float) $v < 100000) { $livres[(string) $k] = (float) $v; } }
            foreach ((array) ($b['prix'] ?? []) as $k => $v) { if (is_numeric($v) && (float) $v >= 0 && (float) $v < 1e6) { $prix[(string) $k] = (float) $v; } }
            $corps = achReceptionCorps($o, $L, $livres, $quand, !empty($b['confirmer']), $prix) + ['id_shop' => $shop, 'id_employee' => $emp];
            [$ok, $r] = achEcrireMagasin('POST', '/orders/' . $id . '/delivery', $corps, 60);
            if (!$ok) { return achEchec($r, 'la réception'); }
            // §8 : ce que TF Buddy dit du recalcul du prix de revient et des produits laissés de côté.
            $rep = achReceptionReponse($r['corps'] ?? null);
            $ecarts = count(array_filter($corps['materials'], static fn ($m) => $m['pack_diff_qty'] !== 0));
            tfaJournal('achats', $shop, 'commande ' . ((string) ($o['order_key'] ?? '') ?: 'n° ' . $id) . ' réceptionnée (' . count($corps['materials']) . ' lignes' . ($ecarts ? ', ' . $ecarts . ' écart(s)' : '')
                . ($rep['recalcul'] === false ? ', prix de revient pas recalculé' : '') . ')');
            return ['ok' => true, 'ecarts' => $ecarts, 'recalcul' => $rep['recalcul'], 'exclus' => $rep['exclus']];
        }
        case 'email':
        case 'archiver': {
            $id = (int) ($b['id'] ?? 0);
            if ($id <= 0) { return $mal('commande manquante'); }
            [$d, $r] = achLire('/orders/' . $id);
            $o = achObjet($d);
            if (!achAMoi($o, $shop)) { return $d === null ? achEchec($r, 'la lecture de la commande') : $mal('cette commande n’est pas celle du magasin'); }
            if ($action === 'email') {
                $c = (int) ($b['contact'] ?? 0);
                if ($c <= 0) { return $mal('contact du fournisseur manquant'); }
                // Le corps du panel TF Buddy (Material/OrderController) : la commande, le magasin et qui l'envoie (audit des envois, 03/12/2026).
                [$ok, $r] = achEcrireMagasin('POST', '/orders/' . $id . '/email', array_filter(['id_contact' => $c, 'id_order' => $id, 'id_shop' => $shop, 'id_employee' => $emp], static fn ($v) => $v !== null));
                if (!$ok) { return achEchec($r, 'l’envoi de l’e-mail'); }
                tfaJournal('achats', $shop, 'commande ' . ((string) ($o['order_key'] ?? '') ?: 'n° ' . $id) . ' envoyée par e-mail au fournisseur');
                return ['ok' => true];
            }
            // E6 : comme le panel, seule une commande à un fournisseur intégré s'archive (les autres se réceptionnent).
            if (empty($o['integrated_supplier'])) { return $mal('seule une commande à un fournisseur intégré s’archive : celle-ci se réceptionne', 422); }
            [$ok, $r] = achEcrireMagasin('PATCH', '/orders/' . $id, ['status' => 'ARCHIVED']);
            if (!$ok) { return achEchec($r, 'l’archivage'); }
            tfaJournal('achats', $shop, 'commande ' . ((string) ($o['order_key'] ?? '') ?: 'n° ' . $id) . ' archivée');
            return ['ok' => true];
        }
        case 'complement-archiver': {
            // §4 : une commande complémentaire du fournisseur, relue dans la liste du magasin, archivée.
            $id = (int) ($b['id'] ?? 0);
            if ($id <= 0) { return $mal('commande complémentaire manquante'); }
            [$d, $r] = achLire('/shops/' . $shop . '/supplement-orders', 20);
            if ($d === null) { return achEchec($r, 'la lecture des commandes complémentaires'); }
            $s = array_values(array_filter(array_map('achComplement', achListe($d)), static fn ($x) => $x['id'] === $id && ($x['idShop'] === 0 || $x['idShop'] === $shop)))[0] ?? null;
            if ($s === null) { return $mal('cette commande complémentaire n’est pas celle du magasin', 404); }
            [$ok, $r] = achEcrireMagasin('PATCH', '/supplement-orders/' . $id . '/archive?id_shop=' . $shop, []);
            if (!$ok) { return achEchec($r, 'l’archivage'); }
            tfaJournal('achats', $shop, 'commande complémentaire ' . ($s['cle'] !== '' ? $s['cle'] : 'n° ' . $id) . ' archivée');
            return ['ok' => true];
        }
        case 'livraison-libre': {
            // Une livraison sans commande (décision 3 ; §9 et E5 de l'audit) : chaque ligne a son fournisseur libre, sa date,
            // son unité, son commentaire ; le prix géré par le réseau est imposé.
            $f = (int) ($b['fournisseur'] ?? 0);
            $date = achDate($b['date'] ?? '') ?? date('Y-m-d');
            if ($emp === null) { return achSansMagasin('enregistrer une livraison libre'); }
            [$F] = achFournisseursEtMatieres($shop);
            $libres = [];
            foreach ($F as $x) { if ($x['source'] === 'libre') { $libres[$x['id']] = $x['nom']; } }
            if ($f > 0 && !isset($libres[$f])) { return $mal('ce fournisseur n’est pas un fournisseur libre du magasin'); }
            [$d, $r] = achLire('/shops/' . $shop . '/materials');
            if ($d === null) { return achEchec($r, 'la lecture des matières'); }
            $M = array_map(static fn ($m) => achMatiere($m, null, null), achListe($d));
            [$items, $refus] = achLivraisonLibreItems((array) ($b['lignes'] ?? []), $M, $libres, achUnitesParId(), $date, $f);
            if ($refus !== []) { return $mal(implode(' ; ', $refus) . '.', 422) + ['refus' => $refus]; }
            if ($items === []) { return $mal('aucune ligne complète (matière, fournisseur, colis, taille, prix)'); }
            [$ok, $r] = achEcrireMagasin('POST', '/shops/' . $shop . '/manual-open-deliveries', ['creation_batch_uuid' => achUuid(), 'items' => $items, 'id_employee' => $emp]);
            if (!$ok) { return achEchec($r, 'la livraison libre'); }
            $nf = count(array_unique(array_column($items, 'id_supplier')));
            tfaJournal('achats', $shop, 'livraison libre (' . count($items) . ' lignes, ' . $nf . ' fournisseur(s))');
            return ['ok' => true, 'lignes' => count($items), 'fournisseurs' => $nf];
        }
        case 'fournisseur-tva': {
            // §10 : chercher la société par sa TVA (VIES, par TF Buddy) ; seuls le nom et l'adresse reviennent.
            $tva = achTva($b['tva'] ?? '');
            if ($tva === null) { return $mal('numéro de TVA illisible (BE0123456789)', 422); }
            [$ok, $r] = achEcrireMagasin('POST', '/vies/lookup', ['vat_number' => $tva], 20);
            if (!$ok) { return achEchec($r, 'la recherche VIES'); }
            $x = is_array($r['corps'] ?? null) ? (is_array($r['corps']['data'] ?? null) ? $r['corps']['data'] : $r['corps']) : [];
            $valide = !array_key_exists('valid', (array) $r['corps']) || !empty($r['corps']['valid']);
            return ['ok' => true, 'tva' => $tva, 'valide' => $valide, 'societe' => $valide ? ['nom' => achTxt($x['name'] ?? '', 120), 'rue' => achTxt($x['street'] ?? '', 120),
                'numero' => achTxt($x['street_number'] ?? '', 20), 'cp' => achTxt($x['zip'] ?? $x['postal_code'] ?? '', 12), 'ville' => achTxt($x['city'] ?? '', 80)] : null];
        }
        case 'fournisseur-libre': {
            // §10 : un fournisseur libre créé dans TF Buddy (`manual-open-suppliers`), avec son numéro de TVA.
            $nom = achTxt($b['nom'] ?? '', 120); $tva = achTva($b['tva'] ?? '');
            if ($nom === '' || $tva === null) { return $mal('il manque le nom ou un numéro de TVA lisible', 422); }
            $email = trim((string) ($b['email'] ?? ''));
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) { return $mal('e-mail illisible', 422); }
            // Les champs facultatifs du panel (manual_open_delivery.view.php, « Différent » 12) : l'IBAN, le site, la main-d'œuvre
            // par défaut (temps, taux). L'IBAN part à TF Buddy et n'est ni rendu ni journalisé.
            $iban = strtoupper((string) preg_replace('/\s+/', '', achTxt($b['iban'] ?? '', 50)));
            if ($iban !== '' && !achIbanValide($iban)) { return $mal('IBAN illisible', 422); }
            $site = achTxt($b['site'] ?? '', 190);
            if ($site !== '' && !preg_match('#^https?://#i', $site)) { $site = 'https://' . $site; }
            if ($site !== '' && filter_var($site, FILTER_VALIDATE_URL) === false) { return $mal('adresse du site illisible', 422); }
            $mo = [];
            foreach (['labor_time_default' => 'moTemps', 'labor_rate_default' => 'moTaux'] as $k => $c) {
                if (($b[$c] ?? '') === '' || $b[$c] === null) { continue; }
                $v = achNombre($b[$c]);
                if ($v === null || $v < 0 || $v >= 100000) { return $mal('main-d’œuvre : un nombre positif', 422); }
                $mo[$k] = round($v, 2);
            }
            $corps = array_filter(['name' => $nom, 'tax_number' => $tva, 'street' => achTxt($b['rue'] ?? '', 120), 'street_number' => achTxt($b['numero'] ?? '', 20),
                'zip' => achTxt($b['cp'] ?? '', 12), 'city' => achTxt($b['ville'] ?? '', 80), 'country_code' => substr($tva, 0, 2), 'phone' => achTxt($b['tel'] ?? '', 40), 'email' => $email,
                'iban' => $iban, 'website_url' => $site, 'notes' => achTxt($b['note'] ?? '', 500)], static fn ($v) => $v !== '') + $mo;
            [$ok, $r] = achEcrireMagasin('POST', '/shops/' . $shop . '/manual-open-suppliers', $corps);
            if (!$ok) {
                $n = tfaNomErreur($r);
                if ($n === 'SUPPLIER_VAT_ALREADY_EXISTS') { return $mal('Un fournisseur avec ce numéro de TVA existe déjà dans TF Buddy : choisissez-le dans la liste.', 409); }
                if ($n === 'INVALID_VAT_NUMBER') { return $mal('TF Buddy refuse ce numéro de TVA.', 422); }
                return achEchec($r, 'le fournisseur');
            }
            $id = pclDonnee($r['corps'])['id'] ?? null;
            tfaJournal('achats', $shop, 'fournisseur libre ajouté : ' . $nom);
            return ['ok' => true, 'fournisseur' => is_numeric($id) ? ['id' => (int) $id, 'nom' => $nom, 'source' => 'libre'] : null];
        }
        case 'minimum': {
            $id = (int) ($b['matiere'] ?? 0); $v = achNombre($b['minimum'] ?? null);
            if ($id <= 0 || $v === null || $v < 0 || $v >= 100000) { return $mal('matière ou minimum invalide'); }
            // E7 : le corps du panel porte aussi la matière.
            [$ok, $r] = achEcrireMagasin('PATCH', '/shops/' . $shop . '/material-inventory/' . $id, ['id_material' => $id, 'minimum_quantity_per_day' => round($v, 3)]);
            if (!$ok) { return achEchec($r, 'le minimum'); }
            tfaJournal('achats', $shop, 'minimum par jour de la matière ' . $id . ' mis à ' . round($v, 3));
            return ['ok' => true];
        }
        case 'codes': {
            // Le mode Scanner de l'inventaire : TF Buddy reconnaît les codes (EAN des colis) ; rien n'est écrit.
            [$codes, $err] = achCodesLus($b['codes'] ?? []);
            if ($err !== null) { return $mal($err); }
            [$lus, $r] = achVerifierCodes($shop, $codes);
            if ($lus === null) { return achEchec($r, 'la lecture des codes-barres'); }
            $L = achCodes($lus);
            $connus = [];
            foreach ($L as $x) { foreach ($x['codes'] as $c) { $connus[$c] = true; } }
            return ['ok' => true, 'matieres' => $L, 'lignes' => achScannerElements($lus), 'inconnus' => array_values(array_unique(array_filter($codes, static fn ($c) => !isset($connus[$c]))))];
        }
        case 'inventaire':
        case 'inventaire-modifier': {
            if ($emp === null) { return achSansMagasin('valider un inventaire'); }
            $type = ($b['type'] ?? '') === 'SCANNER' ? 'SCANNER' : 'MANUAL';
            $modif = $action === 'inventaire-modifier';
            $id = (int) ($b['id'] ?? 0);
            if ($modif) {
                // §13 : seul le dernier inventaire du magasin se modifie, et au scanner : TF Buddy ignore la modification d'un
                // inventaire saisi (« manual update service is a no-op », Swagger de test du 04/12/2026).
                if ($type !== 'SCANNER') { return $mal('TF Buddy ne garde pas la modification d’un inventaire saisi à la main : validez un nouvel inventaire.', 422); }
                [$h, $r] = achLire('/shops/' . $shop . '/materials/stocktakings', 20);
                if ($h === null) { return achEchec($r, 'la lecture des inventaires'); }
                $H = array_map('achInventaire', array_filter(achListe($h), static fn ($x) => achAMoi($x, $shop)));
                usort($H, static fn ($a, $c) => strcmp($c['le'], $a['le']));
                if ($id <= 0 || ($H[0]['id'] ?? 0) !== $id) { return $mal('seul le dernier inventaire du magasin se modifie', 409); }
            }
            if ($type === 'SCANNER') {
                // E3 : au scanner, une ligne par code, relue par TF Buddy (verify-codes) ; rien ne vient de l'écran que les codes.
                [$codes, $err] = achCodesLus($b['codes'] ?? []);
                if ($err !== null) { return $mal($err); }
                [$lus, $r] = achVerifierCodes($shop, $codes);
                if ($lus === null) { return achEchec($r, 'la lecture des codes-barres'); }
                $el = achScannerElements($lus);
                if ($el === []) { return $mal('aucun code reconnu par TF Buddy', 422); }
                $n = count(array_unique(array_column($el, 'id_material')));
                $comptes = array_fill_keys(array_column($el, 'id_material'), true);
                [$inv] = achInventaireBrut($shop);
                $stock = $inv === null ? [] : achStock($inv)['lignes'];
            } else {
                $comptes = achComptes($b['comptes'] ?? []);
                if ($comptes === []) { return $mal('aucune quantité comptée'); }
                [$inv, $r] = achInventaireBrut($shop);
                if ($inv === null) { return achEchec($r, 'la lecture du stock'); }
                [$md] = achLire('/shops/' . $shop . '/materials', 20);
                $stock = achStock($inv)['lignes'];
                $tenues = array_flip(array_column($stock, 'id'));
                $hors = array_values(array_filter(array_keys(achMatieresParId($md)), static fn ($m) => !isset($tenues[$m])));
                $el = achInventaireElements($stock, $comptes, $hors);
                $n = count($comptes);
            }
            // Modifier le dernier : « mettre aussi le stock à jour », coché par défaut comme la case override_inventory de
            // tfb-panel scanner_edit.twig ; décochée, seules les lignes de l'inventaire changent (« Différent » 6).
            $stockAJour = !$modif || !array_key_exists('stock', $b) || !empty($b['stock']);
            $corps = ['elements' => $el, 'id_employee' => $emp, 'type' => $type] + ($modif ? ['override_inventory' => $stockAJour] : []);
            [$ok, $r] = achEcrireMagasin($modif ? 'PATCH' : 'POST', $modif ? '/stocktakings/' . $id : '/shops/' . $shop . '/materials/stocktakings', $corps, 60);
            if (!$ok) { return achEchec($r, $modif ? 'la modification de l’inventaire' : 'l’inventaire'); }
            $nouv = $modif ? $id : (pclDonnee($r['corps'])['inserted_id'] ?? (is_array($r['corps'] ?? null) ? ($r['corps']['inserted_id'] ?? null) : null));
            // « À zéro » : les matières du stock pas comptées dont le stock n'était pas déjà 0, celles qui changent — le compte du
            // résumé, à la saisie comme au scanner (confort 2) ; aucune quand le stock n'est pas remplacé.
            $zero = $stockAJour ? count(array_filter($stock, static fn ($l) => !isset($comptes[(int) $l['id']]) && abs((float) $l['stock']) > 1e-9)) : 0;
            tfaJournal('achats', $shop, ($modif ? 'dernier inventaire modifié' : 'inventaire validé') . ' (' . $n . ' matières comptées, ' . ($type === 'SCANNER' ? count($el) . ' codes, ' : '') . $zero . ' à zéro'
                . ($stockAJour ? '' : ', stock inchangé') . ')');
            return ['ok' => true, 'id' => is_numeric($nouv) ? (int) $nouv : null, 'comptees' => $n, 'envoyees' => count($el), 'aZero' => $zero, 'stock' => $stockAJour];
        }
        case 'inventaire-annuler': {
            if ($emp === null) { return achSansMagasin('annuler le dernier inventaire'); }
            [$ok, $r] = achEcrireMagasin('POST', '/shops/' . $shop . '/materials/stocktakings/revert-last', ['id_employee' => $emp, 'id_shop' => $shop]);
            if (!$ok) { return achEchec($r, 'l’annulation du dernier inventaire'); }
            tfaJournal('achats', $shop, 'dernier inventaire annulé');
            return ['ok' => true];
        }
        case 'hors-produit': {
            // Une réclamation hors produit (livraison au sol, retard, chauffeur…) : `material-complaints/non-product`, puis ses
            // photos en pièces jointes, puis `finalize-export` SEULEMENT si elles sont passées (non_product.twig, §18) ; sinon
            // elle reste ouverte et « Renvoyer les photos » (`relance` : son numéro) les renvoie avant de la finaliser.
            $relance = (int) ($b['relance'] ?? 0);
            $photos = array_slice(array_values(array_filter((array) ($b['photos'] ?? []), 'is_string')), 0, 2);
            $poses = [];
            $poser = static function () use ($photos, $shop, &$poses): ?array {
                foreach ($photos as $data) {
                    $x = function_exists('rcPhotoEnregistrer') ? rcPhotoEnregistrer($data, $shop) : ['code' => 500, 'error' => 'photos indisponibles'];
                    if (isset($x['error'])) { foreach ($poses as $c) { @unlink(__DIR__ . '/../../public/' . $c); } http_response_code((int) $x['code']); return ['error' => $x['error']]; }
                    $poses[] = $x['chemin'];
                }
                return null;
            };
            if ($relance > 0) {
                [$d, $r] = achLire('/shops/' . $shop . '/material-complaints', 20);
                if ($d === null) { return achEchec($r, 'la lecture des réclamations'); }
                $c = function_exists('rcTrouverReclamation') ? rcTrouverReclamation($d, $relance) : null;
                if ($c === null || (isset($c['id_shop']) && (int) $c['id_shop'] !== $shop) || strtoupper((string) ($c['complaint_type'] ?? '')) !== 'NON_PRODUCT') { return $mal('cette réclamation n’est pas une réclamation hors produit du magasin', 404); }
                if ($photos === []) { return $mal('ajoutez les photos à renvoyer'); }
                if (($x = $poser()) !== null) { return $x; }
                $a = rcAnnexer($relance, $poses, $shop, true);
                tfaJournal('achats', $shop, 'réclamation hors produit n° ' . $relance . ' : photos renvoyées (' . $a['envoyees'] . ')');
                return ['ok' => true, 'id' => $relance, 'photos' => count($poses), 'annexes' => ['ok' => $a['ok'], 'envoyees' => $a['envoyees'], 'finalisee' => $a['finalisee']]];
            }
            $f = (int) ($b['fournisseur'] ?? 0); $motif = achTxt($b['motif'] ?? '', 60); $texte = trim(mb_substr((string) ($b['texte'] ?? ''), 0, 2000));
            if ($f <= 0 || $motif === '') { return $mal('il manque le fournisseur ou le motif'); }
            $cmd = (int) ($b['commande'] ?? 0);
            if ($cmd > 0) {
                // La commande liée : livrée, du magasin et de ce fournisseur (sinon TF Buddy la refuse).
                [$d] = achLire('/orders/' . $cmd);
                $o = achObjet($d);
                if (!achAMoi($o, $shop) || strtoupper((string) ($o['status'] ?? '')) !== 'DELIVERED' || (int) ($o['id_supplier'] ?? 0) !== $f) { return $mal('la commande liée doit être une commande livrée de ce fournisseur', 422); }
            }
            if (($x = $poser()) !== null) { return $x; }
            $corps = ['id_supplier' => $f, 'complaint_reason_code' => $motif, 'description' => $texte, 'contains_attachments' => $poses !== [] ? 1 : 0, 'id_shop' => $shop, 'id_employee' => $emp];
            if ($cmd > 0) { $corps['id_order'] = $cmd; }
            [$ok, $r] = achEcrireMagasin('POST', '/material-complaints/non-product', array_filter($corps, static fn ($v) => $v !== null));
            if (!$ok) { if (empty($r['incertain'])) { foreach ($poses as $c) { @unlink(__DIR__ . '/../../public/' . $c); } } return achEchec($r, 'la réclamation'); }
            $d = pclDonnee($r['corps']);
            $nid = $d['inserted_id'] ?? $d['id'] ?? (is_array($r['corps'] ?? null) ? ($r['corps']['inserted_id'] ?? null) : null);
            $id = is_numeric($nid) ? (int) $nid : null;
            $annexes = $id !== null && $poses !== [] && function_exists('rcAnnexer') ? rcAnnexer($id, $poses, $shop, true) : null;
            tfaJournal('achats', $shop, 'réclamation hors produit' . ($id ? ' n° ' . $id : '') . ' (' . $motif . ', fournisseur ' . $f . ($poses ? ', ' . count($poses) . ' photo(s)' : '') . ')');
            return ['ok' => true, 'id' => $id, 'photos' => count($poses), 'annexes' => $annexes !== null ? ['ok' => $annexes['ok'], 'envoyees' => $annexes['envoyees'], 'finalisee' => $annexes['finalisee']] : null];
        }
        case 'lot-lu': {
            // §19 : « J'ai pris connaissance » d'un changement de prix, au nom de l'employé du jeton (comme le panel).
            $id = (int) ($b['id'] ?? 0);
            if ($id <= 0) { return $mal('changement de prix manquant'); }
            if ($emp === null) { return achSansMagasin(ACH_QUOI['lot-lu']); }
            [$lot, $x] = achLotDuMagasin($shop, $id);
            if ($lot === null) { return $x; }
            if ($lot['statut'] === 'read') { return ['ok' => true, 'deja' => true]; }
            [$ok, $r] = achEcrireMagasin('POST', '/price-change-batches/' . $id . '/read', ['id_shop' => $shop, 'id_employee' => $emp], 20);
            if (!$ok) { return achEchec($r, 'la prise de connaissance'); }
            tfaJournal('achats', $shop, 'changement de prix n° ' . $id . ' du fournisseur ' . $lot['idFournisseur'] . ' : pris connaissance (' . count($lot['lignes']) . ' lignes)');
            return ['ok' => true];
        }
        case 'contact': {
            // §20 : ajouter, modifier ou retirer un contact d'un fournisseur du magasin. TF Buddy ne contrôle ni le magasin ni
            // le fournisseur d'un contact (`material-supplier-contacts/{id}`) : il est relu ici avant toute écriture.
            $f = (int) ($b['fournisseur'] ?? 0); $id = (int) ($b['id'] ?? 0);
            if ($f <= 0) { return $mal('fournisseur manquant'); }
            [$d, $r] = achLire('/shops/' . $shop . '/material-suppliers', 20);
            if ($d === null) { return achEchec($r, 'la lecture des fournisseurs'); }
            if (!in_array($f, array_map(static fn ($x) => (int) ($x['id'] ?? 0), array_filter(achListe($d), 'is_array')), true)) { return $mal('ce fournisseur n’est pas un fournisseur du magasin', 404); }
            $supprimer = !empty($b['supprimer']);
            $corps = null;
            if (!$supprimer) { [$corps, $err] = achContactCorps($b); if ($corps === null) { return $mal($err, 422); } }
            if ($id > 0) {
                [$c] = achLire('/material-supplier-contacts/' . $id, 15);
                $c = achObjet($c);
                if ($c === null || (int) ($c['id_shop'] ?? 0) !== $shop || (int) ($c['id_supplier'] ?? 0) !== $f) { return $mal('ce contact n’est pas un contact de ce fournisseur pour le magasin', 404); }
                [$ok, $r] = $supprimer ? achEcrireMagasin('DELETE', '/material-supplier-contacts/' . $id, null, 20) : achEcrireMagasin('PATCH', '/material-supplier-contacts/' . $id, $corps, 20);
            } elseif ($supprimer) {
                return $mal('contact manquant');
            } else {
                [$ok, $r] = achEcrireMagasin('POST', '/shops/' . $shop . '/material-suppliers/' . $f . '/contacts', $corps, 20);
            }
            if (!$ok) { return achEchec($r, 'le contact'); }
            tfaJournal('achats', $shop, 'contact du fournisseur ' . $f . ($supprimer ? ' retiré' : ($id > 0 ? ' modifié' : ' ajouté')) . ($corps ? ' : ' . $corps['name'] : ''));
            [$L] = achLire('/shops/' . $shop . '/material-suppliers/' . $f . '/contacts', 15);
            return ['ok' => true, 'contacts' => $L === null ? null : array_values(array_filter(array_map('achContact', array_filter(achListe($L), 'is_array')), static fn ($c) => $c['id'] > 0))];
        }
    }
    http_response_code(404);
    return ['error' => 'action inconnue'];
}

function achRoute(string $method, string $path): ?array
{
    if (!str_starts_with($path, '/dashboard/achats/')) { return null; }
    if ($method === 'GET' && $path === '/dashboard/achats/unites') { return ep_achats_unites(); }
    if ($method === 'GET' && preg_match('#^/dashboard/achats/(matieres|fournisseurs|tarifs|commandes|commande|execution|livree|besoin|stock|stock-theorique|prix|appels-offres|inventaires|hors-produit|piece|lot)$#', $path, $m)) {
        $shop = achShop();
        if ($shop <= 0) { return achMauvaisShop(); }
        return match ($m[1]) {
            'matieres' => ep_achats_matieres($shop), 'fournisseurs' => ep_achats_fournisseurs($shop), 'tarifs' => ep_achats_tarifs($shop),
            'commandes' => ep_achats_commandes($shop), 'commande' => ep_achats_commande($shop), 'execution' => ep_achats_execution($shop), 'livree' => ep_achats_livree($shop),
            'besoin' => ep_achats_besoin($shop), 'stock' => ep_achats_stock($shop), 'inventaires' => ep_achats_inventaires($shop),
            'hors-produit' => ep_achats_hors_produit($shop), 'piece' => ep_achats_piece($shop), 'lot' => ep_achats_lot($shop),
            // le stock théorique (panel/src/stock_theorique.php, chargé après ce module) ; sans lui, la route n'existe pas
            'stock-theorique' => function_exists('ep_achats_stock_theorique') ? ep_achats_stock_theorique($shop) : null,
            // les prix des matières libres et les appels d'offres (panel/src/appels_offres.php)
            'prix' => function_exists('ep_achats_prix') ? ep_achats_prix($shop) : null,
            'appels-offres' => function_exists('ep_achats_appels_offres') ? ep_achats_appels_offres($shop) : null,
        };
    }
    // Un appel d'offres est gardé au cockpit et part de la boîte du magasin : il ne demande pas le compte TF Buddy du magasin.
    if ($method === 'POST' && $path === '/dashboard/achats/appel-offres' && function_exists('wr_achats_appel_offres')) { return wr_achats_appel_offres(); }
    if ($method === 'POST' && preg_match('#^/dashboard/achats/(' . implode('|', array_map('preg_quote', array_keys(ACH_QUOI))) . ')$#', $path, $m)) {
        return wr_achats($m[1]);
    }
    http_response_code(404);
    return ['error' => 'route inconnue'];
}
