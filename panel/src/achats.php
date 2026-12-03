<?php
declare(strict_types=1);

require_once __DIR__ . '/doc_magasin.php';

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
 * magasin (`id_owner`), comme le panel : sans ce compte, elle n'est pas envoyée.
 *
 *   GET  /dashboard/achats/matieres?shop=            les matières, leur fournisseur, leur stock
 *   GET  /dashboard/achats/fournisseurs?shop=        les fournisseurs, leurs conditions (jours, délai, minimum) et contacts
 *   GET  /dashboard/achats/tarifs?shop=&fournisseur= le prix en vigueur, les changements à venir, l'historique
 *   GET  /dashboard/achats/commandes?shop=           en cours (NEW, IN_TRANSIT), reçues (DELIVERED), demandes d'achat (PENDING)
 *   GET  /dashboard/achats/commande?shop=&id=        une commande à réceptionner, ligne par ligne (`include=products,in_transit`)
 *   GET  /dashboard/achats/livree?shop=&id=          une commande reçue, ligne par ligne (`/deliveries/{id}`)
 *   GET  /dashboard/achats/besoin?shop=&fournisseur=&jours=&debut=&ventes=&demande=   le besoin calculé par TF Buddy
 *   GET  /dashboard/achats/stock?shop=               le stock, les minimums, le dernier inventaire
 *   GET  /dashboard/achats/inventaires?shop=         l'historique des inventaires ; &id= : le détail d'un inventaire
 *   GET  /dashboard/achats/hors-produit?shop=        les motifs hors produit, les fournisseurs, les commandes récentes
 *   GET  /dashboard/achats/document?shop=&type=commande|demande|inventaire|tarif&id=   la pièce, au gabarit des documents
 *   POST /dashboard/achats/{commander|demande|demande-cloturer|demandes-cloturer|receptionner|email|archiver|
 *                           livraison-libre|minimum|codes|inventaire|inventaire-annuler|hors-produit}
 *        (`codes` : les codes-barres scannés à l'inventaire, reconnus par TF Buddy — `stocktakings/verify-codes`)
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
];
const ACH_TYPES_PDF = ['commande', 'demande', 'inventaire', 'tarif'];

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

/** Les conditions d'un fournisseur : `order-config` et `delivery-terms` réunis. */
function achConditions(?array $cfg, ?array $termes, array $four = []): array
{
    $cfg = $cfg ?? []; $termes = $termes ?? [];
    $jours = achJours($termes['delivery_days'] ?? $cfg['delivery_days'] ?? $four['delivery_day_numbers'] ?? []);
    $delai = (int) ($termes['lead_time_hours'] ?? $cfg['lead_time_hours'] ?? $four['lead_time_hours'] ?? 0);
    $paliers = [];
    foreach ((array) ($cfg['tiers'] ?? $cfg['delivery_cost_tiers'] ?? []) as $t) {
        if (!is_array($t)) { continue; }
        $paliers[] = ['des' => achNombre($t['min_order_value'] ?? $t['from'] ?? $t['threshold'] ?? null), 'frais' => achNombre($t['delivery_cost'] ?? $t['cost'] ?? $t['fee'] ?? null)];
    }
    return ['jours' => $jours, 'delai' => $delai, 'minimum' => achNombre($cfg['min_order_value'] ?? $cfg['minimum_order_value'] ?? null), 'paliers' => $paliers];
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
 * Les tarifs d'un fournisseur (`price-lists/global/schedule?include_history=1`), produit par produit : le prix en
 * vigueur, les changements à venir, l'historique (comme getGroupedGlobalPriceSchedule du panel).
 */
function achTarifs(array $lignes, string $aujourdhui): array
{
    $g = [];
    foreach ($lignes as $r) {
        $k = (string) ($r['product_id'] ?? $r['sku'] ?? '');
        if ($k === '') { continue; }
        $e = ['le' => substr((string) ($r['valid_from'] ?? ''), 0, 10), 'prix' => achNombre($r['price_net'] ?? null)];
        $g[$k] ??= ['id' => $k, 'nom' => trim((string) ($r['name'] ?? '')), 'sku' => (string) ($r['sku'] ?? ''),
            'colis' => achNombre($r['package_size'] ?? null), 'unite' => (string) ($r['package_unit'] ?? ''), 'tva' => achNombre($r['vat_rate'] ?? null),
            'actuel' => null, 'avenir' => [], 'histoire' => []];
        $g[$k]['histoire'][] = $e;
        if ($e['le'] > $aujourdhui) { $g[$k]['avenir'][] = $e; }
        elseif ($g[$k]['actuel'] === null || $e['le'] > $g[$k]['actuel']['le']) { $g[$k]['actuel'] = $e; }
    }
    foreach ($g as &$p) {
        usort($p['avenir'], static fn ($a, $b) => strcmp($a['le'], $b['le']));
        usort($p['histoire'], static fn ($a, $b) => strcmp($a['le'], $b['le']));
        // Le prix d'avant (pour dire la hausse ou la baisse du prix en vigueur).
        $avant = array_values(array_filter($p['histoire'], static fn ($e) => $p['actuel'] !== null && $e['le'] < $p['actuel']['le']));
        $p['precedent'] = $avant ? end($avant) : null;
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
        $L[] = ['id' => $id, 'nom' => trim((string) ($r['material_name'] ?? '')), 'cat' => trim((string) ($r['category_name'] ?? '')) ?: 'Sans catégorie',
            'stock' => round((float) ($r['in_stock_quantity'] ?? 0), 3), 'conso' => round((float) ($r['forecasted_usage'] ?? $r['usage_period'] ?? 0), 3),
            'mini' => round((float) ($r['minimum_quantity'] ?? 0), 3), 'aCommander' => round($aCommander, 3),
            'unite' => (string) ($r['unit_name'] ?? ''), 'idUnite' => (int) ($r['id_unit'] ?? 0), 'sku' => (string) ($r['supplier_sku'] ?? ''),
            'position' => isset($r['catalog_position_id']) && is_numeric($r['catalog_position_id']) ? (int) $r['catalog_position_id'] : null,
            'colis' => $taille, 'sansColis' => $sansColis, 'prixColis' => $prixColis !== null ? round($prixColis, 4) : null, 'prixUnite' => $prixU,
            'tva' => achNombre($r['vat_rate'] ?? null), 'faux' => $faux,
            'propose' => $faux || $aCommander <= 0 ? 0 : (int) ceil(round($aCommander / $taille, 6))];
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
        $out[] = ['id_material' => $id, 'minimum_quantity' => $l['mini'], 'usage_period' => $l['conso'], 'markup_qty' => 0, 'order_by_client' => 0,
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
 * Le corps de la réception (`POST /orders/{id}/delivery`, celui de order/delivery.view.php) : chaque ligne en route, livrée
 * à la quantité saisie (`$livres`, par clé de ligne ou `m{id_matière}`), sinon à ce qui est en route.
 */
function achReceptionCorps(array $commande, array $lignes, array $livres, string $quand, bool $confirmer): array
{
    $mat = [];
    foreach ($lignes as $l) {
        $k = $l['cle'] !== '' ? $l['cle'] : 'm' . $l['id'];
        $livre = isset($livres[$k]) && is_numeric($livres[$k]) ? max(0, (int) round((float) $livres[$k])) : (int) round($l['enRoute']);
        $cmd = (int) round($l['commande']);
        $mat[] = ['line_key' => $l['cle'] !== '' ? $l['cle'] : null, 'supplier_sku' => $l['sku'], 'id_material' => $l['id'], 'material_name' => $l['nom'],
            'ordered_pack_qty' => $cmd, 'delivered_pack_qty' => $livre, 'pack_diff_qty' => $livre - $cmd,
            'pack_size_in_base_unit' => $l['colis'], 'pack_price' => $l['prixColis'], 'id_unit' => $l['idUnite']];
    }
    return ['id_order' => (int) ($commande['id'] ?? 0), 'shipment_revision' => (int) ($commande['shipment_revision'] ?? 0),
        'delivered_on' => $quand, 'materials' => $mat, 'confirm_exclude_unmapped_products' => $confirmer];
}

/**
 * Les éléments d'un inventaire (`POST /shops/{s}/materials/stocktakings`), comme material/stocktaking/manual : TOUTES
 * les matières du stock, comptées à la quantité saisie, les autres à leur stock d'aujourd'hui (rien ne tombe à zéro
 * parce qu'on ne l'a pas compté) ; une matière hors du stock, comptée au-dessus de zéro, s'ajoute.
 */
function achInventaireElements(array $stock, array $comptes): array
{
    $el = []; $vus = [];
    foreach ($stock as $l) {
        $id = (int) $l['id'];
        $vus[$id] = true;
        $q = isset($comptes[$id]) && is_numeric($comptes[$id]) ? (float) $comptes[$id] : (float) $l['stock'];
        $el[] = ['id_material' => $id, 'counted_quantity_in_base_unit' => round($q, 3), 'currency' => 'EUR'];
    }
    foreach ($comptes as $id => $q) {
        if (isset($vus[(int) $id]) || (int) $id <= 0 || !is_numeric($q) || (float) $q <= 0) { continue; }
        $el[] = ['id_material' => (int) $id, 'counted_quantity_in_base_unit' => round((float) $q, 3), 'currency' => 'EUR'];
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
    $par = [];
    foreach ($lignes as $l) {
        $id = (int) ($l['id_material'] ?? 0);
        if ($id <= 0) { continue; }
        $par[$id] ??= ['id' => $id, 'nom' => trim((string) ($l['name'] ?? $l['material_name'] ?? '')), 'colis' => 0.0, 'quantite' => 0.0, 'codes' => []];
        $par[$id]['colis'] += (float) ($l['quantity'] ?? 0);
        $par[$id]['quantite'] += (float) ($l['total_quantity'] ?? 0);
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

/** Les lignes d'une livraison libre (`POST /shops/{s}/manual-open-deliveries`) : matières libres seulement. */
function achLivraisonLibreItems(array $lignes, array $matieres, int $fournisseur, string $date): array
{
    $par = array_column($matieres, null, 'id');
    $out = []; $refus = [];
    foreach ($lignes as $l) {
        if (!is_array($l)) { continue; }
        $id = (int) ($l['matiere'] ?? 0); $n = (int) ($l['colis'] ?? 0); $t = achNombre($l['taille'] ?? null); $p = achNombre($l['prix'] ?? null);
        if ($id <= 0 || $n <= 0 || $t === null || $t <= 0 || $p === null || $p < 0) { continue; }
        $m = $par[$id] ?? null;
        if ($m === null || ($m['source'] ?? '') !== 'libre') { $refus[] = $id; continue; }
        $out[] = ['id_material' => $id, 'id_supplier' => $fournisseur, 'package_count' => $n, 'package_size' => $t,
            'id_unit' => (int) ($m['idUnite'] ?? 0), 'source_price' => round($p, 4), 'comment' => achTxt($l['commentaire'] ?? '', 250), 'delivery_date' => $date];
    }
    return [$out, $refus];
}

/** Un identifiant v4 pour `creation_batch_uuid`. */
function achUuid(): string
{
    $b = random_bytes(16);
    $b[6] = chr((ord($b[6]) & 0x0f) | 0x40); $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
}

/* ── Les appels à TF Buddy ──────────────────────────────────────────────────────────────────────────────────────── */

/**
 * Un appel à TF Buddy, le compte du magasin d'abord (connecté depuis le dashboard), puis ceux du cockpit (pclTf). Les
 * routes d'Achats ne sont pas sous /panel/ : pclTf essaierait le consultant d'abord, qui ne lit pas l'historique des
 * commandes ni les conditions des fournisseurs.
 */
function achTf(string $methode, string $chemin, ?array $corps = null, int $timeout = 25): array
{
    $m = function_exists('tfbmAppel') ? tfbmAppel($methode, $chemin, $corps, $timeout) : null;
    if ($m !== null && (($m['code'] >= 200 && $m['code'] < 300) || ($m['code'] !== 0 && !pclRefus($m['code'], $m['corps'])))) { return $m + ['refus' => false]; }
    // Une écriture du magasin restée sans réponse (délai) a pu passer : la rejouer avec un autre compte enverrait deux
    // fois (un Peppol, un e-mail, une relance ; audit des envois du 03/12/2026). L'issue est dite incertaine, rien n'est rejoué.
    if ($m !== null && $m['code'] === 0 && $methode !== 'GET') { return $m + ['refus' => false, 'incertain' => true]; }
    // Refusé (un droit) : les comptes du cockpit, sans repasser par celui du magasin.
    return pclTf($methode, $chemin, $corps, $timeout, $m !== null);
}

/** Une lecture : [données, réponse] ; données null si TF Buddy ne répond pas 2xx. */
function achLire(string $chemin, int $timeout = 25): array
{
    $r = achTf('GET', $chemin, null, $timeout);
    return [$r['code'] >= 200 && $r['code'] < 300 ? ($r['corps'] ?? []) : null, $r];
}

/**
 * Des lectures menées de front (PanelApi::getParallele), avec le compte du magasin d'abord ; ce qu'il n'a pas pu lire est
 * repris avec le compte consultant. → [clé => données décodées | null].
 */
function achParallele(array $chemins, int $timeout = 25): array
{
    if ($chemins === [] || !class_exists('PanelApi') || !PanelApi::configured()) { return array_fill_keys(array_keys($chemins), null); }
    $j = function_exists('tfbmJeton') ? tfbmJeton() : null;
    $r = array_fill_keys(array_keys($chemins), null);
    if ($j !== null) {
        $avant = PanelApi::$jetonImpose;
        PanelApi::$jetonImpose = $j;
        try { $r = PanelApi::getParallele($chemins, 4, $timeout); } finally { PanelApi::$jetonImpose = $avant; }
    }
    $manque = array_filter($chemins, static fn ($k) => ($r[$k] ?? null) === null, ARRAY_FILTER_USE_KEY);
    if ($manque !== []) { foreach (PanelApi::getParallele($manque, 4, $timeout) as $k => $v) { if ($v !== null) { $r[$k] = $v; } } }
    return $r;
}

/** Un PDF de TF Buddy : [code, octets, type], le compte du magasin d'abord. */
function achBinaire(string $chemin): array
{
    $j = function_exists('tfbmJeton') ? tfbmJeton() : null;
    if ($j !== null) {
        $avant = PanelApi::$jetonImpose;
        PanelApi::$jetonImpose = $j;
        try { $r = PanelApi::binaire($chemin); } finally { PanelApi::$jetonImpose = $avant; }
        if ($r[0] === 200) { return $r; }
    }
    return PanelApi::binaire($chemin);
}

/** L'employé du magasin connecté (`id_owner` de son jeton) : celui que TF Buddy inscrit sur une commande, un inventaire. */
function achEmploye(): ?int
{
    $j = function_exists('tfbmJeton') ? tfbmJeton() : null;
    $c = $j !== null ? tfbmCharge($j) : null;
    foreach (['id_owner', 'id_employee', 'employee_id'] as $k) { if (is_array($c) && is_numeric($c[$k] ?? null) && (int) $c[$k] > 0) { return (int) $c[$k]; } }
    return null;
}

/** Une écriture sans compte du magasin : le panel la signe d'un employé, on ne l'envoie pas. */
function achSansMagasin(string $quoi): array
{
    http_response_code(403);
    $t = 'Pour ' . $quoi . ', connectez le compte TF Buddy du magasin (téléphone, PIN, code SMS) : TF Buddy l’inscrit au nom de la personne connectée.';
    return ['ok' => false, 'refus' => true, 'magasin' => false, 'texte' => $t, 'error' => $t];
}

/** Ce qui appartient à un autre magasin n'est ni lu ni changé d'ici (le compte consultant voit tout le réseau). */
function achAMoi(?array $x, int $shop): bool
{
    return $x !== null && (!isset($x['id_shop']) || (int) $x['id_shop'] === $shop);
}

/** Un refus ou une erreur de TF Buddy sur une écriture, dit au magasin. */
function achEchec(array $r, string $quoi): array
{
    if (!empty($r['refus'])) { http_response_code(403); $x = pclRefusDit($r, $quoi); return $x + ['error' => $x['texte']]; }
    $c = $r['corps'] ?? null;
    $nom = is_array($c) ? strtoupper(pclTexte($c['description'] ?? $c['message'] ?? $c['code'] ?? '')) : '';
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

/** Une écriture dans TF Buddy : [ok, réponse]. */
function achEcrire(string $methode, string $chemin, array $corps, int $timeout = 30): array
{
    $r = achTf($methode, $chemin, $corps, $timeout);
    $c = $r['corps'] ?? null;
    // Le panel répond parfois 200 avec `success: false` (commande directe, MaterialOrderService).
    $ok = $r['code'] >= 200 && $r['code'] < 300 && !(is_array($c) && array_key_exists('success', $c) && $c['success'] === false);
    if (!$ok && $r['code'] >= 200 && $r['code'] < 300) { $r['code'] = (int) (is_array($c) && is_numeric($c['code'] ?? null) ? $c['code'] : 422); }
    return [$ok, $r];
}

function achJournal(int $shop, string $msg): void
{
    if (function_exists('journalAdd')) { try { journalAdd('dashboard', 'achats', null, 'Magasin ' . $shop . ' : ' . $msg); } catch (Throwable $e) { /* le journal ne bloque pas */ } }
}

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
        'stockLu' => $inv !== null, 'magasin' => function_exists('tfbmJeton') && tfbmJeton() !== null];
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
        $f['contacts'] = array_map(static fn ($c) => ['id' => (int) ($c['id'] ?? 0), 'nom' => (string) ($c['name'] ?? ''), 'email' => (string) ($c['email'] ?? ''),
            'tel' => (string) ($c['phone'] ?? ''), 'langue' => (string) ($c['locale'] ?? ''), 'note' => (string) ($c['note'] ?? '')], achListe($P['p' . $f['id']] ?? null));
    }
    unset($f);
    usort($F, static fn ($a, $b) => [$b['matieres'] > 0, mb_strtolower($a['nom'])] <=> [$a['matieres'] > 0, mb_strtolower($b['nom'])]);
    return ['ok' => true, 'fournisseurs' => $F, 'conditionsLues' => $lu > 0, 'magasin' => function_exists('tfbmJeton') && tfbmJeton() !== null];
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
    $P = achParallele(['recues' => '/shops/' . $shop . '/orders?status=DELIVERED', 'demandes' => '/shops/' . $shop . '/material-requisitions?status=PENDING']);
    $cmd = static fn ($L) => array_values(array_filter(array_map('achCommande', achListe($L)), static fn ($o) => $o['id'] > 0 && ($o['idShop'] === 0 || $o['idShop'] === $shop)));
    $enCours = $cmd($en);
    usort($enCours, static fn ($a, $b) => [$a['attendue'] ?: '9999', $a['id']] <=> [$b['attendue'] ?: '9999', $b['id']]);
    $recues = $cmd($P['recues']);
    usort($recues, static fn ($a, $b) => [$b['livree'] ?: $b['le'], $b['id']] <=> [$a['livree'] ?: $a['le'], $a['id']]);
    $brutes = achListe($P['demandes']);
    $dem = array_values(array_filter(array_map('achDemande', $brutes), static fn ($x) => $x['id'] > 0 && $x['statut'] === 'PENDING'));
    usort($dem, static fn ($a, $b) => strcmp($b['le'], $a['le']));
    return ['ok' => true, 'compte' => $r['compte'] ?? null, 'enCours' => $enCours, 'recues' => array_slice($recues, 0, 120),
        'demandes' => $dem, 'demandesLues' => $P['demandes'] !== null, 'recuesLues' => $P['recues'] !== null,
        'vieilles' => count(achVieilles($brutes, new DateTimeImmutable())), 'magasin' => function_exists('tfbmJeton') && tfbmJeton() !== null];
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
    [$f] = achLire('/shops/' . $shop . '/orders/' . $id . '/supplier-fulfillment', 15);
    $f = achObjet($f);
    return ['ok' => true, 'commande' => achCommande($o), 'lignes' => $L,
        'preparation' => $f === null ? null : ['statut' => strtoupper((string) ($f['status'] ?? $f['supplier_fulfillment_status'] ?? '')), 'le' => substr((string) ($f['updated_at'] ?? $f['changed_at'] ?? ''), 0, 16)]];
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

/** Les paramètres du calcul (période, début, ventes prévues), bornés comme le panel. */
function achParametres(array $q): array
{
    $j = (int) ($q['jours'] ?? 7);
    $v = (int) ($q['ventes'] ?? 100);
    return ['jours' => max(1, min(60, $j ?: 7)), 'debut' => achDate($q['debut'] ?? '') ?? date('Y-m-d'), 'ventes' => max(50, min(200, $v ?: 100))];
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
        'magasin' => function_exists('tfbmJeton') && tfbmJeton() !== null];
}

/** GET /dashboard/achats/stock — le stock, les minimums, le dernier inventaire. */
function ep_achats_stock(int $shop): array
{
    [$inv, $r] = achInventaireBrut($shop);
    if ($inv === null) { return achIllisible($r, 'le stock du magasin'); }
    $S = achStock($inv);
    [$h] = achLire('/shops/' . $shop . '/materials/stocktakings', 15);
    $H = array_map('achInventaire', achListe($h));
    usort($H, static fn ($a, $b) => strcmp($b['le'], $a['le']));
    return ['ok' => true, 'dernier' => $H[0] ?? null, 'magasin' => function_exists('tfbmJeton') && tfbmJeton() !== null] + $S;
}

/** GET /dashboard/achats/inventaires — l'historique ; &id= : un inventaire et ses lignes. */
function ep_achats_inventaires(int $shop): array
{
    $id = (int) ($_GET['id'] ?? 0);
    if ($id > 0) {
        [$d, $r] = achLire('/stocktakings/' . $id . '?include=items,summary');
        $o = achObjet($d);
        if ($o === null || !achAMoi($o, $shop)) { return $d !== null ? ['ok' => false, 'refus' => false, 'motif' => 'Cet inventaire n’est pas celui du magasin.'] : achIllisible($r, 'cet inventaire'); }
        $L = [];
        foreach (achListe($o['items'] ?? []) as $i) {
            $avant = achNombre($i['previous_quantity'] ?? $i['expected_quantity'] ?? $i['system_quantity'] ?? null);
            $compte = achNombre($i['counted_quantity_in_base_unit'] ?? $i['counted_quantity'] ?? null);
            $L[] = ['id' => (int) ($i['id_material'] ?? 0), 'nom' => trim((string) ($i['material_name'] ?? '')), 'cat' => trim((string) ($i['category_name'] ?? '')) ?: 'Sans catégorie',
                'unite' => (string) ($i['unit_name'] ?? ''), 'avant' => $avant, 'compte' => $compte,
                'ecart' => $avant !== null && $compte !== null ? round($compte - $avant, 3) : achNombre($i['difference'] ?? null),
                'valeur' => achNombre($i['value_net'] ?? $i['estimated_value_net'] ?? null)];
        }
        return ['ok' => true, 'inventaire' => achInventaire($o), 'lignes' => $L];
    }
    [$d, $r] = achLire('/shops/' . $shop . '/materials/stocktakings');
    if ($d === null) { return achIllisible($r, 'les inventaires du magasin'); }
    $H = array_map('achInventaire', achListe($d));
    usort($H, static fn ($a, $b) => strcmp($b['le'], $a['le']));
    return ['ok' => true, 'inventaires' => $H, 'magasin' => function_exists('tfbmJeton') && tfbmJeton() !== null];
}

/** GET /dashboard/achats/hors-produit — les motifs, les fournisseurs, les commandes récentes. */
function ep_achats_hors_produit(int $shop): array
{
    $P = achParallele(['motifs' => '/material-non-product-complaint-reasons', 'en' => '/shops/' . $shop . '/orders?status=NEW,IN_TRANSIT',
        'recues' => '/shops/' . $shop . '/orders?status=DELIVERED']);
    [$F] = achFournisseursEtMatieres($shop);
    $C = array_values(array_filter(array_map('achCommande', array_merge(achListe($P['en']), achListe($P['recues']))), static fn ($o) => $o['id'] > 0));
    usort($C, static fn ($a, $b) => strcmp($b['livree'] ?: $b['le'], $a['livree'] ?: $a['le']));
    $motifs = array_values(array_filter(array_map(static fn ($m) => ['code' => (string) ($m['code'] ?? ''), 'nom' => (string) ($m['name'] ?? $m['code'] ?? '')], achListe($P['motifs'])), static fn ($m) => $m['code'] !== ''));
    return ['ok' => true, 'motifs' => $motifs, 'motifsLus' => $P['motifs'] !== null,
        'fournisseurs' => array_map(static fn ($f) => ['id' => $f['id'], 'nom' => $f['nom']], $F),
        'commandes' => array_map(static fn ($o) => ['id' => $o['id'], 'cle' => $o['cle'], 'idFournisseur' => $o['idFournisseur'], 'le' => $o['livree'] ?: $o['le'], 'statut' => $o['statut']], array_slice($C, 0, 60))];
}

/**
 * GET /dashboard/achats/document?type=commande|demande|inventaire|tarif&id= — la pièce au gabarit des documents (version A,
 * panel/src/doc_magasin.php), composée depuis ce que TF Buddy donne : le bon de commande au fournisseur, la demande
 * d'achat, l'inventaire compté, le tarif d'un fournisseur (`id` : le fournisseur). `original=1` sert l'original TF Buddy.
 */
function ep_achats_document(): void
{
    $json = static function (int $code, string $msg): void {
        http_response_code($code); header('Content-Type: application/json; charset=utf-8'); echo json_encode(['error' => $msg], JSON_UNESCAPED_UNICODE); exit;
    };
    $shop = achShop(); $id = (int) ($_GET['id'] ?? 0); $type = (string) ($_GET['type'] ?? '');
    if ($shop <= 0 || $id <= 0 || !in_array($type, ACH_TYPES_PDF, true)) { $json(400, 'document inconnu'); }
    if (!class_exists('PanelApi') || !PanelApi::configured()) { $json(503, 'TF Buddy n’est pas configuré au cockpit'); }
    @set_time_limit(90);
    $verif = ['commande' => '/orders/' . $id . '?include=products', 'demande' => '/material-requisitions/' . $id, 'inventaire' => '/stocktakings/' . $id . '?include=items,summary'][$type] ?? null;
    $o = null;
    if ($verif !== null) {
        [$d, $r] = achLire($verif, 20);
        $o = achObjet($d);
        if (!achAMoi($o, $shop)) { $json($d === null && !empty($r['refus']) ? 403 : 404, $d === null ? pclMotif($r) : 'ce document n’est pas celui du magasin'); }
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
    $livrer = dmPartie('Livrer à', $m['nom'] ?? '', [$m['adresse'] ?? '', $m['cpVille'] ?? '', isset($m['tel']) ? 'Tél. ' . $m['tel'] : '']);
    $corps = dmParties($livrer, achDocPartieFournisseur($f, $c['fournisseur']))
        . dmRefs([['Commande', $c['cle'] !== '' ? $c['cle'] : 'n° ' . $c['id']], ['Date', dmDate($c['le'])], ['Livraison attendue', dmDate($c['attendue'])],
            ['État', $statuts[$c['statut']] ?? mb_strtolower($c['statut'])], ['Reçue le', dmDate($c['livree'])]])
        . dmTable([['Réf. fournisseur', '', 30], ['Article', '', null], ['Colis', 'num', 22], ['Colis cdés', 'num', 20], ['Prix colis HT', 'num', 26], ['Total HT', 'num', 26]], $R)
        . dmTotaux([['Total HT estimé', dmEur(round($tot, 2)), true]])
        . dmEncadre('Facturation', [['Société', $m['raison'] ?? ''], ['TVA', $m['tva'] ?? ''], ['Peppol', $m['peppol'] ?? '']])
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
            ['Période', $dm['debut'] !== '' ? dmDate($dm['debut']) . ($fin !== '' ? ' → ' . dmDate($fin) : '') : ''], ['État', $statuts[$dm['statut']] ?? mb_strtolower($dm['statut'])]])
        . dmTuiles([['Matières', (string) array_sum(array_map('count', $P))], ['Ventes prévues', $dm['ventes'] > 0 ? (string) $dm['ventes'] : ''],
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
                $l['valeur'] !== null ? dmEur($l['valeur']) : ''];
        }
    }
    $types = ['MANUAL' => 'compté à la main', 'SCANNER' => 'au scanner'];
    $le = substr($inv['le'], 0, 10);
    $corps = dmRefs([['Inventaire', 'n° ' . $inv['id']], ['Le', dmDate($le) . (strlen($inv['le']) > 10 ? ' à ' . substr($inv['le'], 11, 5) : '')], ['Par', $inv['par']],
            ['Comment', $types[$inv['type']] ?? mb_strtolower($inv['type'])]])
        . dmTuiles([['Matières comptées', (string) count($X['lignes'])], ['Écarts', (string) $nEcarts, $nEcarts > 0 ? 'ko' : null],
            ['Valeur du stock', $inv['valeur'] !== null ? dmEur($inv['valeur']) : ($aVal ? dmEur($val) : ''), null, 'HT'],
            ['Valeur TTC', $inv['valeurTtc'] !== null ? dmEur($inv['valeurTtc']) : '']])
        . dmTable(array_merge([['Matière', '', null], ['Unité', '', 16], ['Attendu', 'num', 22], ['Compté', 'num', 22], ['Écart', 'num', 20]], $aVal ? [['Valeur HT', 'num', 24]] : []),
            $aVal ? $R : array_map(static fn ($r) => isset($r['groupe']) ? $r : array_slice($r, 0, 5), $R))
        . dmNote('Attendu : le stock que TF Buddy tenait avant le comptage. Un écart négatif est une matière qui manque.');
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
    $R = [];
    foreach ($X['produits'] as $p) {
        $a = $p['actuel']; $v = $p['avenir'][0] ?? null; $prec = $p['precedent'];
        $var = $a !== null && $prec !== null && $prec['prix'] > 0 ? ($a['prix'] - $prec['prix']) / $prec['prix'] * 100 : null;
        $R[] = [$p['sku'], $p['nom'], $p['colis'] !== null ? dmQ($p['colis']) . "\u{00A0}" . $p['unite'] : '', $p['tva'] !== null ? dmPct($p['tva'], 0) : '',
            $a !== null ? ['t' => dmEur($a['prix']), 's' => $var !== null && abs($var) >= 0.05 ? ($var > 0 ? '+' : '−') . dmPct(abs($var)) : ''] : '—',
            $a !== null ? dmDate($a['le']) : '', $v !== null ? ['t' => dmEur($v['prix']), 's' => 'au ' . dmDate($v['le']), 'c' => 'att'] : ''];
    }
    $corps = dmParties(dmPartie('Magasin', $m['nom'] ?? '', [$m['adresse'] ?? '', $m['cpVille'] ?? '']), achDocPartieFournisseur($f, ''))
        . dmTuiles([['Produits', (string) count($X['produits'])], ['Changements annoncés', (string) $X['avenir'], $X['avenir'] > 0 ? 'att' : null]])
        . dmTable([['Réf.', '', 18], ['Produit', '', null], ['Colis', 'num', 18], ['TVA', 'num', 10], ['Prix HT', 'num', 20], ['Depuis le', '', 20], ['Prochain prix', 'num', 24]], $R)
        . dmNote('Prix HT par colis, tels que TF Buddy les tient au ' . date('d/m/Y') . ' ; sous le prix, sa variation depuis le prix précédent.');
    $pied = dmPied($m, 'Tarif ' . $f['nom'], 'fr');
    return ['html' => dmDoc(['lang' => 'fr', 'type' => 'Tarif fournisseur', 'refs' => $f['nom'] . ' · au ' . date('d/m/Y'), 'corps' => $corps, 'pied' => $pied,
        'titre' => 'Tarif ' . $f['nom']]), 'pied' => $pied];
}

/* ── Les écritures ──────────────────────────────────────────────────────────────────────────────────────────────── */

/** POST /dashboard/achats/{action}. */
function wr_achats(string $action): array
{
    $b = body();
    $shop = achShop($b);
    if ($shop <= 0) { return achMauvaisShop(); }
    $mal = static function (string $m): array { http_response_code(400); return ['error' => $m]; };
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
            if ($action === 'demande') {
                $items = achDemandeItems($L, $choix);
                if ($items === []) { return $mal('aucune ligne reconnue par TF Buddy'); }
                [$ok, $r] = achEcrire('POST', '/shops/' . $shop . '/material-requisitions', ['requisition_items' => $items, 'requisition_period_days' => $p['jours'],
                    'beginning_of_period' => $p['debut'], 'sales_forecast' => $p['ventes'], 'type_of_requisition' => 'standard', 'id_employee' => $emp, 'id_shop' => $shop]);
                if (!$ok) { return achEchec($r, 'la demande d’achat'); }
                $id = pclDonnee($r['corps'])['inserted_id'] ?? null;
                achJournal($shop, 'demande d’achat gardée' . ($id ? ' n° ' . $id : '') . ' (' . count($items) . ' lignes)');
                return ['ok' => true, 'demande' => is_numeric($id) ? (int) $id : null];
            }
            $date = achDate($b['livraison'] ?? '');
            if ($date === null || $date < date('Y-m-d')) { return $mal('date de livraison manquante ou passée'); }
            $dem = (int) ($b['demande'] ?? 0);
            if ($dem > 0) {
                [$items, $inconnues] = achConversionItems($L, $choix);
                if ($items === []) { return $mal('aucune ligne reconnue par TF Buddy'); }
                [$d] = achLire('/material-requisitions/' . $dem);
                if (!achAMoi(achObjet($d), $shop)) { return $mal('cette demande d’achat n’est pas celle du magasin'); }
                $nomF = '';
                [$F] = achFournisseursEtMatieres($shop);
                foreach ($F as $x) { if ($x['id'] === $f) { $nomF = $x['nom']; } }
                [$ok, $r] = achEcrire('POST', '/material-requisitions/' . $dem . '/convert', ['id_requisition' => $dem, 'id_employee' => $emp, 'id_shop' => $shop,
                    'id_supplier' => $f, 'supplier_name' => $nomF, 'expected_date' => $date, 'items' => $items]);
                if (!$ok) { return achEchec($r, 'la commande'); }
                achJournal($shop, 'demande d’achat n° ' . $dem . ' commandée (' . count($items) . ' lignes, livraison le ' . $date . ')');
                return ['ok' => true, 'inconnues' => $inconnues];
            }
            [$items, $inconnues] = achCommandeItems($L, $choix);
            if ($items === []) { return $mal('aucune ligne reconnue par TF Buddy'); }
            [$ok, $r] = achEcrire('POST', '/shops/' . $shop . '/suppliers/' . $f . '/order', ['id_employee' => $emp, 'expected_date' => $date, 'items' => $items]);
            if (!$ok) { return achEchec($r, 'la commande'); }
            $valeur = round(array_sum(array_map(static fn ($i) => $i['pack_quantity'] * $i['pack_price_net'], $items)), 2);
            achJournal($shop, 'commande au fournisseur ' . $f . ' (' . count($items) . ' lignes, ' . number_format($valeur, 2, ',', ' ') . ' € HT, livraison le ' . $date . ')');
            return ['ok' => true, 'inconnues' => $inconnues, 'valeur' => $valeur];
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
                [$ok, $r] = achEcrire('PATCH', '/material-requisitions/' . $id, ['status' => 'REALISED'], 20);
                if ($ok) { $faites[] = $id; } elseif ($echec === null) { $echec = $r; }
            }
            if ($faites === [] && $echec !== null) { return achEchec($echec, 'la clôture'); }
            if ($faites !== []) { achJournal($shop, count($faites) . ' demande(s) d’achat clôturée(s)'); }
            return ['ok' => true, 'cloturees' => count($faites), 'restantes' => count($ids) - count($faites)];
        }
        case 'receptionner': {
            $id = (int) ($b['id'] ?? 0);
            if ($id <= 0) { return $mal('commande manquante'); }
            if ($emp === null) { return achSansMagasin('réceptionner une commande'); }
            $quand = trim((string) ($b['quand'] ?? ''));
            if (!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $quand)) { $quand = date('Y-m-d\TH:i'); }
            [$o, $L, $r] = achCommandeEnRoute($shop, $id);
            if ($o === null) { return $r['code'] >= 200 && $r['code'] < 300 ? $mal('cette commande n’est pas celle du magasin') : achEchec($r, 'la lecture de la commande'); }
            if ($L === []) { return $mal('cette commande n’a rien en route'); }
            $livres = [];
            foreach ((array) ($b['livres'] ?? []) as $k => $v) { if (is_numeric($v) && (float) $v >= 0 && (float) $v < 100000) { $livres[(string) $k] = (float) $v; } }
            $corps = achReceptionCorps($o, $L, $livres, $quand, !empty($b['confirmer'])) + ['id_shop' => $shop, 'id_employee' => $emp];
            [$ok, $r] = achEcrire('POST', '/orders/' . $id . '/delivery', $corps, 60);
            if (!$ok) { return achEchec($r, 'la réception'); }
            $ecarts = count(array_filter($corps['materials'], static fn ($m) => $m['pack_diff_qty'] !== 0));
            achJournal($shop, 'commande ' . ((string) ($o['order_key'] ?? '') ?: 'n° ' . $id) . ' réceptionnée (' . count($corps['materials']) . ' lignes' . ($ecarts ? ', ' . $ecarts . ' écart(s)' : '') . ')');
            return ['ok' => true, 'ecarts' => $ecarts];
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
                [$ok, $r] = achEcrire('POST', '/orders/' . $id . '/email', array_filter(['id_contact' => $c, 'id_order' => $id, 'id_shop' => $shop, 'id_employee' => achEmploye()], static fn ($v) => $v !== null));
                if (!$ok) { return achEchec($r, 'l’envoi de l’e-mail'); }
                achJournal($shop, 'commande ' . ((string) ($o['order_key'] ?? '') ?: 'n° ' . $id) . ' envoyée par e-mail au fournisseur');
                return ['ok' => true];
            }
            [$ok, $r] = achEcrire('PATCH', '/orders/' . $id, ['status' => 'ARCHIVED']);
            if (!$ok) { return achEchec($r, 'l’archivage'); }
            achJournal($shop, 'commande ' . ((string) ($o['order_key'] ?? '') ?: 'n° ' . $id) . ' archivée');
            return ['ok' => true];
        }
        case 'livraison-libre': {
            // Une livraison sans commande (décision 3) : un fournisseur libre, des matières libres.
            $f = (int) ($b['fournisseur'] ?? 0);
            $date = achDate($b['date'] ?? '') ?? date('Y-m-d');
            if ($f <= 0) { return $mal('fournisseur manquant'); }
            if ($emp === null) { return achSansMagasin('enregistrer une livraison libre'); }
            [$F] = achFournisseursEtMatieres($shop);
            $four = null;
            foreach ($F as $x) { if ($x['id'] === $f) { $four = $x; } }
            if ($four === null || $four['source'] !== 'libre') { return $mal('ce fournisseur n’est pas un fournisseur libre du magasin'); }
            [$d, $r] = achLire('/shops/' . $shop . '/materials');
            if ($d === null) { return achEchec($r, 'la lecture des matières'); }
            $M = array_map(static fn ($m) => achMatiere($m, null, null), achListe($d));
            [$items, $refus] = achLivraisonLibreItems((array) ($b['lignes'] ?? []), $M, $f, $date);
            if ($items === []) { return $mal($refus ? 'seules les matières libres se reçoivent sans commande' : 'aucune ligne complète (matière, colis, taille, prix)'); }
            [$ok, $r] = achEcrire('POST', '/shops/' . $shop . '/manual-open-deliveries', ['creation_batch_uuid' => achUuid(), 'items' => $items, 'id_employee' => $emp]);
            if (!$ok) { return achEchec($r, 'la livraison libre'); }
            achJournal($shop, 'livraison libre de ' . $four['nom'] . ' (' . count($items) . ' lignes, le ' . $date . ')');
            return ['ok' => true, 'refusees' => $refus];
        }
        case 'minimum': {
            $id = (int) ($b['matiere'] ?? 0); $v = achNombre($b['minimum'] ?? null);
            if ($id <= 0 || $v === null || $v < 0 || $v >= 100000) { return $mal('matière ou minimum invalide'); }
            [$ok, $r] = achEcrire('PATCH', '/shops/' . $shop . '/material-inventory/' . $id, ['minimum_quantity_per_day' => round($v, 3)]);
            if (!$ok) { return achEchec($r, 'le minimum'); }
            achJournal($shop, 'minimum par jour de la matière ' . $id . ' mis à ' . round($v, 3));
            return ['ok' => true];
        }
        case 'codes': {
            // Le mode Scanner de l'inventaire : TF Buddy reconnaît les codes (EAN des colis) ; rien n'est écrit.
            $codes = array_values(array_filter(array_map(static fn ($c) => is_scalar($c) ? trim((string) $c) : '', (array) ($b['codes'] ?? [])), static fn ($c) => preg_match('/^[\x21-\x7E]{3,64}$/', $c) === 1));
            if ($codes === []) { return $mal('aucun code-barres lisible'); }
            if (count($codes) > 2000) { return $mal('trop de codes en une fois (2 000 au plus)'); }
            [$ok, $r] = achEcrire('POST', '/shops/' . $shop . '/materials/stocktakings/verify-codes', $codes, 40);
            if (!$ok) { return achEchec($r, 'la lecture des codes-barres'); }
            $L = achCodes(achListe($r['corps']));
            $connus = [];
            foreach ($L as $x) { foreach ($x['codes'] as $c) { $connus[$c] = true; } }
            return ['ok' => true, 'matieres' => $L, 'inconnus' => array_values(array_unique(array_filter($codes, static fn ($c) => !isset($connus[$c]))))];
        }
        case 'inventaire': {
            if ($emp === null) { return achSansMagasin('valider un inventaire'); }
            $comptes = achComptes($b['comptes'] ?? []);
            if ($comptes === []) { return $mal('aucune quantité comptée'); }
            [$inv, $r] = achInventaireBrut($shop);
            if ($inv === null) { return achEchec($r, 'la lecture du stock'); }
            $el = achInventaireElements(achStock($inv)['lignes'], $comptes);
            $type = ($b['type'] ?? '') === 'SCANNER' ? 'SCANNER' : 'MANUAL';
            [$ok, $r] = achEcrire('POST', '/shops/' . $shop . '/materials/stocktakings', ['elements' => $el, 'id_employee' => $emp, 'type' => $type], 60);
            if (!$ok) { return achEchec($r, 'l’inventaire'); }
            achJournal($shop, 'inventaire validé (' . count($comptes) . ' matières comptées sur ' . count($el) . ', ' . ($type === 'SCANNER' ? 'scanner' : 'saisie') . ')');
            return ['ok' => true, 'comptees' => count($comptes), 'envoyees' => count($el)];
        }
        case 'inventaire-annuler': {
            if ($emp === null) { return achSansMagasin('annuler le dernier inventaire'); }
            [$ok, $r] = achEcrire('POST', '/shops/' . $shop . '/materials/stocktakings/revert-last', ['id_employee' => $emp, 'id_shop' => $shop]);
            if (!$ok) { return achEchec($r, 'l’annulation du dernier inventaire'); }
            achJournal($shop, 'dernier inventaire annulé');
            return ['ok' => true];
        }
        case 'hors-produit': {
            // Une réclamation hors produit (livraison au sol, retard, chauffeur…) : `material-complaints/non-product`,
            // puis ses photos en pièces jointes et `finalize-export` (rcAnnexer, comme les réclamations de produits).
            $f = (int) ($b['fournisseur'] ?? 0); $motif = achTxt($b['motif'] ?? '', 60); $texte = trim(mb_substr((string) ($b['texte'] ?? ''), 0, 2000));
            if ($f <= 0 || $motif === '' || mb_strlen($texte) < 5) { return $mal('il manque le fournisseur, le motif ou la description'); }
            $poses = [];
            foreach (array_slice(array_values(array_filter((array) ($b['photos'] ?? []), 'is_string')), 0, 4) as $data) {
                $x = function_exists('rcPhotoEnregistrer') ? rcPhotoEnregistrer($data, $shop) : ['code' => 500, 'error' => 'photos indisponibles'];
                if (isset($x['error'])) { foreach ($poses as $c) { @unlink(__DIR__ . '/../../public/' . $c); } http_response_code((int) $x['code']); return ['error' => $x['error']]; }
                $poses[] = $x['chemin'];
            }
            $corps = ['id_supplier' => $f, 'complaint_reason_code' => $motif, 'description' => $texte, 'contains_attachments' => $poses !== [] ? 1 : 0, 'id_shop' => $shop];
            if ((int) ($b['commande'] ?? 0) > 0) { $corps['id_order'] = (int) $b['commande']; }
            if ($emp !== null) { $corps['id_employee'] = $emp; }
            [$ok, $r] = achEcrire('POST', '/material-complaints/non-product', $corps);
            if (!$ok) { foreach ($poses as $c) { @unlink(__DIR__ . '/../../public/' . $c); } return achEchec($r, 'la réclamation'); }
            $d = pclDonnee($r['corps']);
            $id = is_numeric($d['inserted_id'] ?? $d['id'] ?? null) ? (int) ($d['inserted_id'] ?? $d['id']) : null;
            $annexes = $id !== null && $poses !== [] && function_exists('rcAnnexer') ? rcAnnexer($id, $poses, $shop) : null;
            if ($id !== null && $poses === []) { achTf('POST', '/material-complaints/' . $id . '/finalize-export', []); }
            achJournal($shop, 'réclamation hors produit' . ($id ? ' n° ' . $id : '') . ' (' . $motif . ', fournisseur ' . $f . ($poses ? ', ' . count($poses) . ' photo(s)' : '') . ')');
            return ['ok' => true, 'id' => $id, 'photos' => count($poses), 'annexes' => $annexes !== null ? ['ok' => $annexes['ok'], 'envoyees' => $annexes['envoyees']] : null];
        }
    }
    http_response_code(404);
    return ['error' => 'action inconnue'];
}

function achRoute(string $method, string $path): ?array
{
    if (!str_starts_with($path, '/dashboard/achats/')) { return null; }
    if ($method === 'GET' && preg_match('#^/dashboard/achats/(matieres|fournisseurs|tarifs|commandes|commande|livree|besoin|stock|inventaires|hors-produit)$#', $path, $m)) {
        $shop = achShop();
        if ($shop <= 0) { return achMauvaisShop(); }
        return match ($m[1]) {
            'matieres' => ep_achats_matieres($shop), 'fournisseurs' => ep_achats_fournisseurs($shop), 'tarifs' => ep_achats_tarifs($shop),
            'commandes' => ep_achats_commandes($shop), 'commande' => ep_achats_commande($shop), 'livree' => ep_achats_livree($shop),
            'besoin' => ep_achats_besoin($shop), 'stock' => ep_achats_stock($shop), 'inventaires' => ep_achats_inventaires($shop),
            'hors-produit' => ep_achats_hors_produit($shop),
        };
    }
    if ($method === 'POST' && preg_match('#^/dashboard/achats/(commander|demande|demande-cloturer|demandes-cloturer|receptionner|email|archiver|livraison-libre|minimum|codes|inventaire|inventaire-annuler|hors-produit)$#', $path, $m)) {
        return wr_achats($m[1]);
    }
    http_response_code(404);
    return ['error' => 'route inconnue'];
}
