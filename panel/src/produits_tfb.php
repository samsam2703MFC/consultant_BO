<?php
declare(strict_types=1);

require_once __DIR__ . '/doc_magasin.php';

/**
 * Dashboard magasin › Vendre › PRODUITS, les onglets repris de TF Buddy (03/12/2026, module 4 du transfert ; Sam :
 * « fais tout »). L'onglet Développement reste celui du dashboard ; ce module ajoute les cinq écrans du menu Produits du
 * panel TF Buddy : Tarifs (le prix de vente de chaque produit et de chaque portion, le coût, la marge, le coefficient face
 * à celui de la catégorie), En caisse (pourquoi un produit est ou n'est pas vendable aujourd'hui), Périodes (les gammes
 * du réseau : quand un produit se vend), Stock (le stock des produits finis, le comptage, les mouvements) et Pertes (ce
 * qui a été jeté, et pourquoi). Tout est lu et écrit dans TF Buddy, rien n'est gardé ici.
 *
 * Décidé le 03/12/2026 (« fais tout » : les réponses recommandées, sans attente) : (1) le prix se change au dashboard,
 * produit par produit et portion par portion ; un prix au-dessus du maximum du réseau est refusé (le panel le ramenait
 * au maximum sans le dire) ; (2) En caisse, Périodes et Pertes se lisent seulement : TF Buddy ne donne pas au magasin
 * d'interrupteur de vente (la vente s'ouvre magasin par magasin au réseau), les périodes se règlent au réseau, et une
 * perte se déclare à la production ou à la caisse ; (3) le stock se compte au dashboard (le nombre compté, pas un ajout),
 * avec une confirmation, seulement pour un produit à la pièce ; (4) pas de compte au rail ; (5) rien au téléphone.
 *
 * Les routes et les champs sont ceux que le panel TF Buddy appelle (dépôt ThaiZu/tfb-panel : controllers/Product/
 * PriceController.php, SaleDiagnosticController.php, AvailabilityPeriodController.php, StockController.php,
 * Evidence/WasteController.php ; repositories/ProductRepository.php, Product/StockRepository.php…), confirmés par la
 * spécification test.tfbuddy.com/docs/openapi.json et lus en production le 03/12/2026 (magasin 3). Le compte du magasin
 * d'abord (achTf, panel/src/achats.php) ; En caisse et Stock ne répondent qu'à lui. Toute écriture exige ce compte.
 *
 *   GET  /dashboard/produits/tarifs?shop=&date=        les produits en vente : prix, coût, marge, coefficient, portions
 *   GET  /dashboard/produits/cout?shop=&id=            le coût d'un produit, élément par élément
 *   GET  /dashboard/produits/caisse?shop=              les produits vendables ou non aujourd'hui, et pourquoi
 *   GET  /dashboard/produits/caisse-detail?shop=&id=   les contrôles d'un produit (stock, prix, période…)
 *   GET  /dashboard/produits/periodes?shop=            les périodes de vente du réseau
 *   GET  /dashboard/produits/stock?shop=               le stock des produits finis
 *   GET  /dashboard/produits/mouvements?shop=&du=&au=&sens=&type=&produit=&curseur=   les mouvements de stock
 *   GET  /dashboard/produits/pertes?shop=&du=&au=      les pertes d'une période, par catégorie
 *   GET  /dashboard/produits/document?shop=&type=tarifs|periode|pertes|pertes-detail|mouvements&…   le PDF (ou CSV) de TF Buddy
 *   POST /dashboard/produits/{prix|portion|stock}
 */

/** Le coefficient de prix d'une catégorie qui n'en dit pas (celui du panel). */
const PDT_COEF = 2.15;
const PDT_LANGUES = ['fr', 'nl', 'en'];
/** Les contrôles de « En caisse » (`checks[].code`), dits au magasin ; `owner` dit qui peut les régler. */
const PDT_CONTROLES = [
    'PRODUCT_ACTIVE' => 'le produit est actif au réseau',
    'ORDINARY_PRODUCT' => 'c’est un produit vendu seul (pas un composant)',
    'CATEGORY_EXISTS' => 'sa catégorie existe',
    'CATEGORY_ASSIGNED' => 'il a une catégorie',
    'CATEGORY_GROUP_ASSIGNED' => 'sa catégorie est dans un groupe',
    'SHOP_SALE_ENABLED' => 'le réseau l’ouvre à la vente dans ce magasin',
    'ACTIVE_PERIOD' => 'une de ses périodes de vente couvre aujourd’hui',
    'SHOP_STATE_PRESENT' => 'le magasin le connaît',
    'PRICE_CONFIGURED' => 'il a un prix',
    'INVENTORY_INITIALIZED' => 'son stock a été compté une première fois',
    'STOCK_POSITIVE' => 'il en reste en stock',
];
/** Les raisons d'une perte (`top_reason`). */
const PDT_RAISONS = ['expiration' => 'date dépassée', 'damage' => 'abîmé', 'quality' => 'qualité', 'tasting' => 'dégustation', 'other_waste' => 'autre'];
/** Les types de mouvement de stock. */
const PDT_MOUVEMENTS = ['PRODUCTION' => 'production', 'SALE' => 'vente', 'WASTE' => 'perte', 'RETURN' => 'retour', 'ADJUSTMENT' => 'comptage',
    'DELIVERY' => 'livraison', 'TRANSFER_IN' => 'transfert reçu', 'TRANSFER_OUT' => 'transfert envoyé'];
/** Les refus nommés de TF Buddy sur ces écritures. */
const PDT_ERREURS = [
    'PRODUCT_PRICE_CONFLICTS_WITH_PROMOTION' => 'une promotion en cours fixe ce prix : changez-le après la promotion',
    'MISSING_PORTION_PRICE' => 'le prix manque',
    'INVENTORY_CONFLICT' => 'le stock a bougé depuis la lecture (une vente, une production) : relisez puis recomptez',
    'STOCK_CONFLICT' => 'le stock a bougé depuis la lecture (une vente, une production) : relisez puis recomptez',
];

/* ── Les formes ─────────────────────────────────────────────────────────────────────────────────────────────────── */

function pdtNb($v): ?float { return is_numeric($v) ? (float) $v : null; }

/** Le coût d'un produit ou d'une portion (`manufacturing`) : [coût TTC | null, état 'complet'|'partiel'|'manquant']. */
function pdtCout(?array $m, $repli = null): array
{
    $statut = strtoupper(pclTexte($m['cost_status'] ?? ''));
    $c = pdtNb($m['manufacturing_cost']['gross'] ?? null);
    if ($c === null || $c <= 0) { $c = pdtNb($repli); }
    if ($c === null || $c < 0.005) { return [null, 'manquant']; }
    $etat = in_array($statut, ['COMPLETE_LOCAL', 'COMPLETE_REFERENCE', 'COMPLETE'], true) || (!empty($m['cost_complete']) && $statut === '') ? 'complet'
        : ($statut === 'PARTIAL' ? 'partiel' : ($statut === '' ? 'complet' : 'manquant'));
    return [round($c, 2), $etat];
}

/**
 * Le coefficient d'un prix (prix ÷ coût, TTC sur TTC) face à celui de sa catégorie : 'ok' au-dessus, 'att' à 70 % au
 * moins, 'ko' en dessous ; null sans coût sûr. (La règle du panel, price/manage.twig.)
 */
function pdtCoefEtat(?float $prix, ?float $cout, string $etatCout, float $cible): array
{
    if ($prix === null || $prix <= 0 || $cout === null || $cout <= 0 || $etatCout !== 'complet') { return [null, null]; }
    $k = round($prix / $cout, 2);
    return [$k, $k >= $cible ? 'ok' : ($k >= 0.7 * $cible ? 'att' : 'ko')];
}

/** Un produit en vente (`/shops/{s}/products/available?include=availability_periods,portions,economics`). */
function pdtProduit(array $p, array $coefs, array $caisse = []): array
{
    $id = (int) ($p['id'] ?? 0);
    $idCat = (int) ($p['id_category'] ?? 0);
    $cible = (float) ($coefs[$idCat] ?? pdtNb($p['category']['price_coefficient'] ?? null) ?? PDT_COEF) ?: PDT_COEF;
    $prix = pdtNb($p['portion_price_gross'] ?? $p['portion_price'] ?? null);
    $max = pdtNb($p['max_portion_price'] ?? null);
    [$cout, $etat] = pdtCout(is_array($p['manufacturing'] ?? null) ? $p['manufacturing'] : null, $p['recipe_cost_gross'] ?? null);
    [$k, $kEtat] = pdtCoefEtat($prix, $cout, $etat, $cible);
    $marge = $etat === 'complet' && $prix > 0 ? pdtNb($p['economics']['margin_percent'] ?? null) : null;
    $P = [];
    foreach ((array) ($p['portions'] ?? []) as $o) {
        if (!is_array($o) || (isset($o['is_active']) && !(int) $o['is_active'])) { continue; }
        $op = pdtNb($o['shop_price_gross'] ?? $o['shop_price'] ?? null);
        [$oc, $oe] = pdtCout(is_array($o['manufacturing'] ?? null) ? $o['manufacturing'] : null, $o['calculated_cost']['gross'] ?? null);
        [$ok, $oke] = pdtCoefEtat($op, $oc, $oe, $cible);
        $P[] = ['id' => (int) ($o['id'] ?? $o['product_portion_id'] ?? 0), 'nom' => pclTexte($o['label'] ?? $o['portion_label'] ?? $o['portion_type'] ?? '') ?: 'portion',
            'prix' => $op, 'max' => ($m = pdtNb($o['max_shop_price_gross'] ?? $o['max_shop_price'] ?? null)) !== null && $m > 0 ? $m : null,
            'aSonPrix' => !empty($o['has_shop_price']), 'pret' => !empty($o['is_ready_for_sale']), 'cout' => $oc, 'coutEtat' => $oe, 'coef' => $ok, 'coefEtat' => $oke,
            'marge' => $oe === 'complet' && $op > 0 ? pdtNb($o['margin']['percent'] ?? $o['economics']['margin_percent'] ?? null) : null];
    }
    $periodes = [];
    foreach ((array) ($p['availability_periods'] ?? []) as $x) { if (is_array($x) && (!isset($x['is_active']) || (int) $x['is_active'])) { $periodes[] = pclTexte($x['name'] ?? ''); } }
    return ['id' => $id, 'nom' => pclTexte($p['name'] ?? '') ?: 'produit n° ' . $id, 'categorie' => pclTexte($p['category_name'] ?? '') ?: 'sans catégorie', 'idCat' => $idCat,
        'tva' => (int) round((float) ($p['tax_val_perc'] ?? $p['tax_value_percent'] ?? 6)), 'poids' => !empty($p['is_divisible']),
        'prix' => $prix, 'max' => $max !== null && $max > 0 ? $max : null, 'cout' => $cout, 'coutEtat' => $etat, 'coef' => $k, 'coefEtat' => $kEtat, 'coefCible' => round($cible, 2),
        'conseille' => $cout !== null && $etat === 'complet' ? round($cout * $cible, 2) : null, 'marge' => $marge !== null ? round($marge, 1) : null,
        'caisse' => array_key_exists($id, $caisse) ? $caisse[$id] : null, 'periodes' => array_values(array_filter($periodes)), 'portions' => $P];
}

/** Le résumé des tarifs. */
function pdtResumeTarifs(array $L): array
{
    $r = ['n' => count($L), 'sansPrix' => 0, 'sousCoef' => 0, 'coutManquant' => 0, 'pasEnCaisse' => 0, 'margeNegative' => 0];
    foreach ($L as $p) {
        if (!($p['prix'] > 0) && $p['portions'] === []) { $r['sansPrix']++; }
        if ($p['coefEtat'] === 'ko') { $r['sousCoef']++; }
        if ($p['coutEtat'] !== 'complet') { $r['coutManquant']++; }
        if ($p['caisse'] === false) { $r['pasEnCaisse']++; }
        if ($p['marge'] !== null && $p['marge'] < 0) { $r['margeNegative']++; }
    }
    return $r;
}

/** Un nouveau prix : [prix | null, erreur | null]. Positif ou nul, deux décimales, pas au-dessus du maximum du réseau. */
function pdtPrixValide($v, ?float $max): array
{
    $t = str_replace(',', '.', trim(is_scalar($v) ? (string) $v : ''));
    if (!preg_match('/^\d{1,5}(\.\d{1,2})?$/', $t)) { return [null, 'un prix en euros, deux décimales au plus (ex. 4.90)']; }
    $p = round((float) $t, 2);
    if ($max !== null && $max > 0 && $p > $max + 1e-9) { return [null, 'le réseau fixe le prix maximum à ' . number_format($max, 2, ',', ' ') . ' €']; }
    return [$p, null];
}

/** Un produit de « En caisse » (`/shops/{s}/products/sale-diagnostics`). */
function pdtDiag(array $p): array
{
    $R = array_values(array_filter(array_map(static fn ($x) => is_array($x) ? pclTexte($x['code'] ?? $x['message'] ?? '') : pclTexte($x), (array) ($p['reasons'] ?? []))));
    return ['id' => (int) ($p['id'] ?? 0), 'nom' => pclTexte($p['name'] ?? '') ?: 'produit n° ' . (int) ($p['id'] ?? 0), 'categorie' => pclTexte($p['category_name'] ?? '') ?: 'sans catégorie',
        'dispo' => !empty($p['available']), 'raisons' => array_map('pdtControleDit', $R)];
}

/** Un contrôle dit au magasin : son texte connu, sinon le code en minuscules. */
function pdtControleDit(string $code): string
{
    $c = strtoupper($code);
    return PDT_CONTROLES[$c] ?? strtolower(str_replace('_', ' ', $code));
}

/**
 * Une période de vente (`/product-availability-periods`) ; $auj pour dire si elle couvre aujourd'hui. Une période
 * récurrente revient chaque année : ses bornes sont `from_md` et `to_md` (MMJJ ; TF Buddy garde des dates d'origine sans
 * sens pour elle), et elle peut passer le Nouvel An (du 18/10 au 15/01).
 */
function pdtPeriode(array $p, string $auj): array
{
    $rec = !empty($p['is_recurring']);
    $du = caiJour($p['start_date'] ?? $p['date_from'] ?? '') ?: null;
    $au = caiJour($p['end_date'] ?? $p['date_to'] ?? '') ?: null;
    $md = static fn ($v, ?string $j) => is_numeric($v) && (int) $v >= 101 && (int) $v <= 1231 ? sprintf('%04d', (int) $v) : ($j !== null ? substr(str_replace('-', '', $j), 4) : null);
    $a = $rec ? $md($p['from_md'] ?? null, $du) : null;
    $b = $rec ? $md($p['to_md'] ?? null, $au) : null;
    if ($rec && $a !== null && $b !== null) {
        $x = substr(str_replace('-', '', $auj), 4);
        $encours = $a <= $b ? ($x >= $a && $x <= $b) : ($x >= $a || $x <= $b);
        $du = substr($a, 0, 2) . '-' . substr($a, 2); $au = substr($b, 0, 2) . '-' . substr($b, 2);   // MM-JJ
    } else {
        $encours = $du !== null && $au !== null && $auj >= $du && $auj <= $au;
    }
    $actif = !isset($p['is_active']) || (int) $p['is_active'] === 1;
    return ['id' => (int) ($p['id'] ?? 0), 'nom' => pclTexte($p['name'] ?? '') ?: 'période n° ' . (int) ($p['id'] ?? 0), 'description' => pclTexte($p['description'] ?? '') ?: null,
        'du' => $du, 'au' => $au, 'recurrente' => $rec, 'active' => $actif, 'webshop' => !empty($p['webshop_active']), 'enCours' => $actif && $encours,
        'toujours' => $rec && ($a === '0101' && $b === '1231' || ($a !== null && $b !== null && (int) $b === (int) $a - 1))];
}

/** Une ligne du stock des produits (`/panel/shops/{s}/inventory`). */
function pdtStock(array $s): array
{
    $stock = pdtNb($s['in_stock'] ?? null);
    $res = pdtNb($s['reserved_quantity'] ?? null) ?? 0.0;
    $piece = (int) ($s['is_piece_based'] ?? 1) === 1 && empty($s['is_divisible']);
    $init = pclTexte($s['inventory_initialized_at'] ?? '') ?: null;
    return ['id' => (int) ($s['id_product'] ?? $s['id'] ?? 0), 'nom' => pclTexte($s['name'] ?? $s['product_name'] ?? '') ?: 'produit n° ' . (int) ($s['id_product'] ?? 0),
        'piece' => $piece, 'suivi' => !isset($s['inventory_tracking_enabled']) || !empty($s['inventory_tracking_enabled']),
        'stock' => $stock, 'reserve' => round($res, 3), 'dispo' => $stock === null ? null : round(max(0.0, $stock - $res), 3),
        'initialise' => $init, 'mouvement' => pclTexte((string) ($s['last_movement_id'] ?? '')) ?: '0'];
}

/** Un mouvement de stock (`/panel/shops/{s}/inventory/movements`). */
function pdtMouvement(array $m): array
{
    $type = strtoupper(pclTexte($m['source'] ?? $m['type'] ?? ''));
    $q = pdtNb($m['stock_quantity_delta'] ?? $m['quantity'] ?? null) ?? 0.0;
    return ['id' => pclTexte((string) ($m['id'] ?? '')), 'produit' => pclTexte($m['product_name'] ?? ''), 'quand' => pclTexte($m['created_at_local'] ?? $m['created_at'] ?? ''),
        'type' => PDT_MOUVEMENTS[$type] ?? (strtolower($type) ?: '—'), 'q' => round($q, 3), 'avant' => pdtNb($m['stock_before'] ?? null), 'apres' => pdtNb($m['stock_after'] ?? null),
        'raison' => ($r = pclTexte($m['reason'] ?? '')) !== '' ? (PDT_RAISONS[strtolower($r)] ?? strtolower($r)) : null,
        'qui' => pclTexte($m['employee_name'] ?? '') ?: null, 'commentaire' => pclTexte($m['comment'] ?? '') ?: null];
}

/** Une ligne des pertes (`/shops/{s}/products/waste`, `grouped_products[].products[]`). */
function pdtPerte(array $p): array
{
    $r = strtolower(pclTexte($p['top_reason'] ?? ''));
    return ['id' => (int) ($p['id_product'] ?? $p['id'] ?? 0), 'nom' => pclTexte($p['product_name'] ?? $p['name'] ?? ''), 'jetes' => round((float) ($p['waste_qty'] ?? 0), 3),
        'vendus' => round((float) ($p['sold_qty'] ?? 0), 3), 'pct' => round((float) ($p['pct_waste_to_sold'] ?? 0), 1),
        'valeur' => round((float) ($p['ca_waste_net'] ?? 0), 2), 'cout' => round((float) ($p['recipe_waste_gross'] ?? 0), 2),
        'raison' => $r !== '' ? (PDT_RAISONS[$r] ?? $r) : null, 'raisonN' => (int) round((float) ($p['top_reason_count'] ?? 0))];
}

/** Les pertes d'une période : {resume, categories[{nom, jetes, valeur, cout, produits[]}]}. Seuls ces chiffres sortent. */
function pdtPertes(array $W): array
{
    $C = [];
    foreach ((array) ($W['grouped_products'] ?? []) as $g) {
        if (!is_array($g)) { continue; }
        $P = array_values(array_map('pdtPerte', array_filter((array) ($g['products'] ?? []), 'is_array')));
        usort($P, static fn ($a, $b) => $b['valeur'] <=> $a['valeur'] ?: $b['jetes'] <=> $a['jetes']);
        $C[] = ['nom' => pclTexte($g['category_name'] ?? $g['name'] ?? '') ?: 'sans catégorie', 'jetes' => round(array_sum(array_column($P, 'jetes')), 3),
            'valeur' => round(array_sum(array_column($P, 'valeur')), 2), 'cout' => round(array_sum(array_column($P, 'cout')), 2), 'produits' => $P];
    }
    usort($C, static fn ($a, $b) => $b['valeur'] <=> $a['valeur']);
    $S = is_array($W['period_summary'] ?? null) ? $W['period_summary'] : [];
    $ca = (float) ($S['net_turnover'] ?? 0);
    $valeur = round((float) ($S['total_ca_waste_net'] ?? array_sum(array_column($C, 'valeur'))), 2);
    $raisons = [];
    foreach ($C as $c) { foreach ($c['produits'] as $p) { if ($p['raison'] !== null) { $raisons[$p['raison']] = ($raisons[$p['raison']] ?? 0) + $p['raisonN']; } } }
    arsort($raisons);
    return ['resume' => ['jetes' => round((float) ($S['total_waste_qty'] ?? array_sum(array_column($C, 'jetes'))), 3), 'valeur' => $valeur,
        'cout' => round((float) ($S['total_recipe_waste_gross'] ?? array_sum(array_column($C, 'cout'))), 2), 'ca' => round($ca, 2),
        'pctCa' => $ca > 0 ? round($valeur / $ca * 100, 2) : null, 'produits' => array_sum(array_map(static fn ($c) => count($c['produits']), $C)),
        'raison' => $raisons === [] ? null : array_key_first($raisons)], 'categories' => $C];
}

/** Une période de dates (du, au) : bornée, dans l'ordre, au plus 366 jours. Par défaut le mois en cours. */
function pdtDuAu($du, $au, string $auj): array
{
    $d = achDate($du ?? '') ?? substr($auj, 0, 8) . '01';
    $a = achDate($au ?? '') ?? $auj;
    if ($d > $a) { [$d, $a] = [$a, $d]; }
    if ($a > $auj) { $a = $auj; }
    if ((new DateTimeImmutable($d))->diff(new DateTimeImmutable($a))->days > 366) { $d = (new DateTimeImmutable($a))->modify('-366 days')->format('Y-m-d'); }
    return [$d, $a];
}

/* ── Les lectures ───────────────────────────────────────────────────────────────────────────────────────────────── */

/** GET /dashboard/produits/tarifs?date= — les produits en vente ce jour, leur prix, leur coût, leur statut en caisse. */
function ep_produits_tarifs(int $shop): array
{
    @set_time_limit(60);
    $date = achDate($_GET['date'] ?? '') ?? date('Y-m-d');
    $D = achParallele([
        'p' => '/shops/' . $shop . '/products/available?include=availability_periods,portions,economics&date=' . $date,
        'c' => '/product-categories/used',
        'd' => '/shops/' . $shop . '/products/sale-diagnostics',
    ], 40);
    if ($D['p'] === null) { return ['ok' => false, 'refus' => false, 'motif' => 'TF Buddy ne rend pas les produits du magasin.']; }
    $coefs = [];
    foreach (achListe($D['c']) as $c) { if (is_numeric($c['price_coefficient'] ?? null) && (float) $c['price_coefficient'] > 0) { $coefs[(int) $c['id']] = (float) $c['price_coefficient']; } }
    $caisse = [];
    $dg = is_array($D['d']) ? (achObjet($D['d']) ?? []) : [];
    foreach ((array) ($dg['products'] ?? achListe($D['d'])) as $x) { if (is_array($x) && isset($x['id'])) { $caisse[(int) $x['id']] = !empty($x['available']); } }
    $L = array_values(array_filter(array_map(static fn ($p) => pdtProduit($p, $coefs, $caisse), achListe($D['p'])), static fn ($p) => $p['id'] > 0));
    usort($L, static fn ($a, $b) => strcoll(mb_strtolower($a['categorie']), mb_strtolower($b['categorie'])) ?: strcoll(mb_strtolower($a['nom']), mb_strtolower($b['nom'])));
    return ['ok' => true, 'date' => $date, 'produits' => $L, 'resume' => pdtResumeTarifs($L), 'caisseLue' => $caisse !== [], 'magasin' => caiMagasin()];
}

/** GET /dashboard/produits/cout?id= — le coût d'un produit : la recette et l'emballage, élément par élément. */
function ep_produits_cout(int $shop): array
{
    $id = (int) ($_GET['id'] ?? 0);
    if ($id <= 0) { http_response_code(400); return ['error' => 'produit manquant']; }
    [$d, $r] = achLire('/shops/' . $shop . '/products/' . $id . '/cost-breakdown', 25);
    $o = achObjet($d);
    if ($o === null) { return achIllisible($r, 'le coût de ce produit'); }
    $plat = static function (array $E, int $niveau) use (&$plat): array {
        $out = [];
        foreach ($E as $e) {
            if (!is_array($e)) { continue; }
            $src = strtoupper(pclTexte($e['price_source'] ?? ''));
            $out[] = ['nom' => pclTexte($e['name'] ?? '') ?: '—', 'niveau' => $niveau, 'q' => pdtNb($e['quantity_cost'] ?? $e['required_quantity'] ?? $e['quantity'] ?? null),
                'unite' => pclTexte($e['unit_name'] ?? '') ?: null, 'cout' => pdtNb($e['calculated_req_price_gross'] ?? $e['cost_gross'] ?? null),
                'prix' => $src === 'MISSING' ? 'manquant' : ($src === 'REFERENCE' ? 'référence du réseau' : ($src === 'LOCAL' ? 'tarif du magasin' : null))];
            if (is_array($e['elements'] ?? null)) { $out = array_merge($out, $plat($e['elements'], $niveau + 1)); }
        }
        return $out;
    };
    return ['ok' => true, 'id' => $id, 'recette' => $plat((array) ($o['recipe']['elements'] ?? []), 0), 'emballage' => $plat((array) ($o['packaging']['materials'] ?? []), 0)];
}

/** GET /dashboard/produits/caisse — les produits vendables ou non aujourd'hui (le compte du magasin seulement). */
function ep_produits_caisse(int $shop): array
{
    [$d, $r] = achLire('/shops/' . $shop . '/products/sale-diagnostics', 40);
    if ($d === null) { return achIllisible($r, 'ce que la caisse peut vendre'); }
    $o = achObjet($d) ?? [];
    $L = array_values(array_filter(array_map('pdtDiag', array_filter((array) ($o['products'] ?? achListe($d)), 'is_array')), static fn ($p) => $p['id'] > 0));
    usort($L, static fn ($a, $b) => [$a['dispo'], mb_strtolower($a['categorie']), mb_strtolower($a['nom'])] <=> [$b['dispo'], mb_strtolower($b['categorie']), mb_strtolower($b['nom'])]);
    $raisons = [];
    foreach ($L as $p) { if (!$p['dispo']) { foreach ($p['raisons'] as $x) { $raisons[$x] = ($raisons[$x] ?? 0) + 1; } } }
    arsort($raisons);
    $n = count(array_filter($L, static fn ($p) => $p['dispo']));
    return ['ok' => true, 'date' => caiJour($o['date'] ?? '') ?: date('Y-m-d'), 'produits' => $L,
        'resume' => ['n' => count($L), 'vendables' => $n, 'non' => count($L) - $n, 'raisons' => $raisons], 'magasin' => caiMagasin()];
}

/** GET /dashboard/produits/caisse-detail?id= — les contrôles d'un produit, son stock, ses prix, ses périodes. */
function ep_produits_caisse_detail(int $shop): array
{
    $id = (int) ($_GET['id'] ?? 0);
    if ($id <= 0) { http_response_code(400); return ['error' => 'produit manquant']; }
    [$d, $r] = achLire('/shops/' . $shop . '/products/' . $id . '/sale-diagnostics', 25);
    $o = achObjet($d);
    if ($o === null) { return achIllisible($r, 'les contrôles de ce produit'); }
    $p = is_array($o['products'][0] ?? null) ? $o['products'][0] : $o;
    $C = [];
    foreach ((array) ($o['checks'] ?? []) as $c) {
        if (!is_array($c)) { continue; }
        $C[] = ['texte' => pdtControleDit(pclTexte($c['code'] ?? '')), 'ok' => !empty($c['passed']), 'qui' => strtolower(pclTexte($c['owner'] ?? '')) === 'shop' ? 'magasin' : 'réseau'];
    }
    $V = [];
    foreach ((array) ($o['variants'] ?? []) as $v) {
        if (!is_array($v)) { continue; }
        $t = strtoupper(pclTexte($v['portion_type'] ?? ''));
        $V[] = ['nom' => ['WHOLE' => 'entier', 'WEIGHT' => 'au poids', 'ONE_HALF' => '1/2', 'ONE_QUARTER' => '1/4'][$t] ?? (strtolower($t) ?: 'entier'),
            'prix' => pdtNb($v['price'] ?? null), 'pret' => !empty($v['ready'])];
    }
    $P = [];
    foreach ((array) ($o['periods'] ?? []) as $x) { if (is_array($x)) { $P[] = ['nom' => pclTexte($x['name'] ?? ''), 'aujourdhui' => !empty($x['matches_today'])]; } }
    $inv = is_array($o['inventory'] ?? null) ? $o['inventory'] : [];
    return ['ok' => true, 'id' => $id, 'nom' => pclTexte($p['name'] ?? ''), 'dispo' => !empty($p['available']), 'controles' => $C, 'portions' => $V, 'periodes' => $P,
        'stock' => ['compte' => !empty($inv['initialized']), 'q' => pdtNb($inv['in_stock'] ?? null)]];
}

/** GET /dashboard/produits/periodes — les périodes de vente du réseau, et combien de produits du magasin chacune ouvre. */
function ep_produits_periodes(int $shop): array
{
    $D = achParallele(['p' => '/product-availability-periods', 'a' => '/shops/' . $shop . '/products/available?include=availability_periods'], 40);
    if ($D['p'] === null) { return ['ok' => false, 'refus' => false, 'motif' => 'TF Buddy ne rend pas les périodes de vente.']; }
    $auj = date('Y-m-d');
    $n = [];
    foreach (achListe($D['a']) as $p) { foreach ((array) ($p['availability_periods'] ?? []) as $x) { if (is_array($x)) { $n[(int) ($x['id'] ?? 0)] = ($n[(int) ($x['id'] ?? 0)] ?? 0) + 1; } } }
    $L = array_values(array_filter(array_map(static fn ($p) => pdtPeriode($p, $auj) + ['produits' => null], achListe($D['p'])), static fn ($p) => $p['id'] > 0));
    foreach ($L as &$p) { $p['produits'] = $D['a'] === null ? null : ($n[$p['id']] ?? 0); }
    unset($p);
    usort($L, static fn ($a, $b) => [!$a['active'], !$a['enCours'], !$a['toujours'], $a['recurrente'] ? 0 : 1, (string) $a['du'], mb_strtolower($a['nom'])]
        <=> [!$b['active'], !$b['enCours'], !$b['toujours'], $b['recurrente'] ? 0 : 1, (string) $b['du'], mb_strtolower($b['nom'])]);
    return ['ok' => true, 'periodes' => $L, 'resume' => ['n' => count($L), 'enCours' => count(array_filter($L, static fn ($p) => $p['enCours'])),
        'actives' => count(array_filter($L, static fn ($p) => $p['active']))]];
}

/** Le stock des produits : [lignes | null, réponse]. */
function pdtStockLu(int $shop): array
{
    [$d, $r] = achLire('/panel/shops/' . $shop . '/inventory', 30);
    if ($d === null) { return [null, $r]; }
    return [array_values(array_filter(array_map('pdtStock', achListe($d)), static fn ($s) => $s['id'] > 0)), $r];
}

/** GET /dashboard/produits/stock — le stock des produits finis (le compte du magasin seulement). */
function ep_produits_stock(int $shop): array
{
    [$L, $r] = pdtStockLu($shop);
    if ($L === null) { return achIllisible($r, 'le stock des produits'); }
    usort($L, static fn ($a, $b) => [$a['initialise'] !== null, mb_strtolower($a['nom'])] <=> [$b['initialise'] !== null, mb_strtolower($b['nom'])]);
    $suivis = array_filter($L, static fn ($s) => $s['suivi']);
    return ['ok' => true, 'produits' => $L, 'resume' => ['n' => count($suivis), 'jamais' => count(array_filter($suivis, static fn ($s) => $s['initialise'] === null)),
        'vides' => count(array_filter($suivis, static fn ($s) => $s['initialise'] !== null && ($s['dispo'] ?? 0) <= 0)),
        'reserves' => count(array_filter($suivis, static fn ($s) => $s['reserve'] > 0))], 'magasin' => caiMagasin()];
}

/** GET /dashboard/produits/mouvements?du=&au=&sens=&type=&produit=&curseur= — les mouvements de stock. */
function ep_produits_mouvements(int $shop): array
{
    [$du, $au] = pdtDuAu($_GET['du'] ?? null, $_GET['au'] ?? null, date('Y-m-d'));
    $q = ['from' => $du, 'to' => $au, 'direction' => in_array($_GET['sens'] ?? '', ['in', 'out'], true) ? $_GET['sens'] : 'all'];
    $type = strtoupper((string) ($_GET['type'] ?? ''));
    if (isset(PDT_MOUVEMENTS[$type])) { $q['type'] = $type; }
    if ((int) ($_GET['produit'] ?? 0) > 0) { $q['product_id'] = (int) $_GET['produit']; }
    if (preg_match('/^[A-Za-z0-9_=-]{1,200}$/', (string) ($_GET['curseur'] ?? ''))) { $q['cursor'] = (string) $_GET['curseur']; }
    [$d, $r] = achLire('/panel/shops/' . $shop . '/inventory/movements?' . http_build_query($q), 30);
    $o = achObjet($d);
    if ($o === null && $d === null) { return achIllisible($r, 'les mouvements de stock'); }
    $o = $o ?? [];
    $S = is_array($o['summary'] ?? null) ? $o['summary'] : [];
    return ['ok' => true, 'du' => $du, 'au' => $au, 'mouvements' => array_map('pdtMouvement', array_filter((array) ($o['items'] ?? achListe($d)), 'is_array')),
        'resume' => ['recus' => pdtNb($S['received_quantity'] ?? null), 'vendus' => pdtNb($S['sold_quantity'] ?? null), 'jetes' => pdtNb($S['waste_quantity'] ?? null),
            'comptages' => isset($S['adjustment_count']) ? (int) $S['adjustment_count'] : null], 'suite' => pclTexte((string) ($o['next_cursor'] ?? '')) ?: null];
}

/** GET /dashboard/produits/pertes?du=&au= — les pertes d'une période, par catégorie. */
function ep_produits_pertes(int $shop): array
{
    [$du, $au] = pdtDuAu($_GET['du'] ?? null, $_GET['au'] ?? null, date('Y-m-d'));
    [$d, $r] = achLire('/shops/' . $shop . '/products/waste?date_from=' . $du . '&date_to=' . $au, 40);
    if (!is_array($d)) { return achIllisible($r, 'les pertes'); }
    // TF Buddy joint à cette réponse la fiche complète du magasin (dont des secrets) : seuls les chiffres des pertes sortent.
    return ['ok' => true, 'du' => $du, 'au' => $au] + pdtPertes($d);
}

/**
 * GET /dashboard/produits/document?type=tarifs|periode|pertes|pertes-detail|mouvements — le document, composé ici au
 * design system (panel/src/doc_magasin.php, version A) depuis les données de TF Buddy : la liste des prix (FR, NL ou EN ;
 * TTC pour le magasin, HT et TTC pour les entreprises), les produits d'une période, la synthèse et le détail des pertes ;
 * les mouvements en CSV pour Excel. `original=1` : le PDF (ou le CSV) de TF Buddy, tel quel. Sort le document, puis exit.
 */
function ep_produits_document(): void
{
    $json = static function (int $code, string $msg): void {
        http_response_code($code); header('Content-Type: application/json; charset=utf-8'); echo json_encode(['error' => $msg], JSON_UNESCAPED_UNICODE); exit;
    };
    $shop = achShop(); $type = (string) ($_GET['type'] ?? '');
    if ($shop <= 0 || !in_array($type, ['tarifs', 'periode', 'pertes', 'pertes-detail', 'mouvements'], true)) { $json(400, 'document inconnu'); }
    if (!class_exists('PanelApi') || !PanelApi::configured()) { $json(503, 'TF Buddy n’est pas configuré au cockpit'); }
    @set_time_limit(90);
    $auj = date('Y-m-d');
    $lang = in_array($_GET['lang'] ?? '', PDT_LANGUES, true) ? $_GET['lang'] : 'fr';
    if (!empty($_GET['original'])) { pdtDocumentOriginal($shop, $type, $lang, $auj, $json); }
    $m = dmMagasin($shop);
    switch ($type) {
        case 'tarifs': {
            $date = achDate($_GET['date'] ?? '') ?? $auj;
            $b2b = ($_GET['public'] ?? '') === 'b2b';
            $cats = array_filter(array_map('intval', explode(',', (string) ($_GET['categories'] ?? ''))), static fn ($x) => $x > 0);
            [$d, $r] = achLire('/shops/' . $shop . '/products/available?include=portions,availability_periods&date=' . $date, 40);
            if ($d === null) { $json(!empty($r['refus']) ? 403 : 502, 'TF Buddy ne rend pas les produits du magasin.'); }
            $html = pdtDocTarifs(achListe($d), $m, $lang, $date, $b2b, $cats);
            $T = dmT($lang);
            dmSortie($html, dmFichier($T[$b2b ? 'b2b' : 'listePrix'], dmCourt($m), $date, strtoupper($lang)), dmPied($m, $T[$b2b ? 'b2b' : 'listePrix'], $lang), $lang);
        }
        case 'periode': {
            $id = (int) ($_GET['id'] ?? 0);
            if ($id <= 0) { $json(400, 'période manquante'); }
            $D = achParallele(['p' => '/product-availability-periods', 'a' => '/shops/' . $shop . '/products/available?include=portions,availability_periods'], 40);
            $brut = null;
            foreach (achListe($D['p']) as $x) { if ((int) ($x['id'] ?? 0) === $id) { $brut = $x; } }
            if ($brut === null) { $json(404, 'cette période n’existe pas'); }
            $P = pdtPeriode($brut, $auj);
            $html = pdtDocPeriode($P, array_values(array_filter(achListe($D['a']), static function ($p) use ($id) {
                foreach ((array) ($p['availability_periods'] ?? []) as $x) { if (is_array($x) && (int) ($x['id'] ?? 0) === $id) { return true; } }
                return false;
            })), $m);
            dmSortie($html, dmFichier('Periode', $P['nom'], dmCourt($m)), dmPied($m, 'Période ' . $P['nom'], 'fr'), 'fr');
        }
        case 'mouvements': {
            [$du, $au] = pdtDuAu($_GET['du'] ?? null, $_GET['au'] ?? null, $auj);
            $L = []; $curseur = null;
            for ($i = 0; $i < 25; $i++) {
                $q = ['from' => $du, 'to' => $au, 'direction' => 'all', 'limit' => 200] + ($curseur ? ['cursor' => $curseur] : []);
                [$d, $r] = achLire('/panel/shops/' . $shop . '/inventory/movements?' . http_build_query($q), 30);
                $o = achObjet($d);
                if ($o === null && $d === null) { if ($i === 0) { $json(!empty($r['refus']) ? 403 : 502, 'TF Buddy ne rend pas les mouvements de stock.'); } break; }
                foreach (array_filter((array) (($o ?? [])['items'] ?? achListe($d)), 'is_array') as $x) { $L[] = pdtMouvement($x); }
                $curseur = pclTexte((string) (($o ?? [])['next_cursor'] ?? '')) ?: null;
                if ($curseur === null) { break; }
            }
            dmCsv(dmFichier('Mouvements-de-stock', dmCourt($m), $du, $au), ['Date', 'Heure', 'Produit', 'Mouvement', 'Quantité', 'Stock avant', 'Stock après', 'Raison', 'Qui', 'Commentaire'],
                array_map(static fn ($x) => [dmDate(substr($x['quand'], 0, 10)), substr($x['quand'], 11, 5), $x['produit'], $x['type'], $x['q'], $x['avant'], $x['apres'], $x['raison'], $x['qui'], $x['commentaire']], $L));
        }
        default: {
            [$du, $au] = pdtDuAu($_GET['du'] ?? null, $_GET['au'] ?? null, $auj);
            [$d, $r] = achLire('/shops/' . $shop . '/products/waste?date_from=' . $du . '&date_to=' . $au, 40);
            if (!is_array($d)) { $json(!empty($r['refus']) ? 403 : 502, 'TF Buddy ne rend pas les pertes.'); }
            $W = pdtPertes($d);   // les chiffres seuls : la fiche du magasin que TF Buddy joint ne sort pas
            $detail = $type === 'pertes-detail';
            $html = pdtDocPertes($W, $m, $du, $au, $detail);
            dmSortie($html, dmFichier($detail ? 'Pertes-detail' : 'Pertes', dmCourt($m), $du, $au), dmPied($m, 'Pertes du ' . dmDate($du) . ' au ' . dmDate($au), 'fr'), 'fr');
        }
    }
}

/** L'original de TF Buddy (PDF ou CSV), tel quel. Puis exit. */
function pdtDocumentOriginal(int $shop, string $type, string $lang, string $auj, callable $json): void
{
    switch ($type) {
        case 'tarifs':
            $date = achDate($_GET['date'] ?? '') ?? $auj;
            $cats = implode(',', array_filter(array_map('intval', explode(',', (string) ($_GET['categories'] ?? ''))), static fn ($x) => $x > 0));
            $q = ['lang_code' => $lang, 'date' => $date, 'type' => ($_GET['public'] ?? '') === 'b2b' ? 'b2b' : 'shop'] + ($cats !== '' ? ['category_ids' => $cats] : []);
            dmOriginal('/shops/' . $shop . '/products/price-list/document?' . http_build_query($q), 'Tarifs_' . $date);
        case 'periode':
            $id = (int) ($_GET['id'] ?? 0);
            if ($id <= 0) { $json(400, 'période manquante'); }
            dmOriginal('/shops/' . $shop . '/product-availability-periods/' . $id . '/products/document', 'Periode_' . $id);
        case 'mouvements':
            [$du, $au] = pdtDuAu($_GET['du'] ?? null, $_GET['au'] ?? null, $auj);
            [$code, $raw] = achBinaire('/panel/shops/' . $shop . '/inventory/movements/export?' . http_build_query(['from' => $du, 'to' => $au, 'direction' => 'all']));
            if ($code !== 200 || !is_string($raw) || $raw === '') { $json($code === 404 ? 404 : 502, 'TF Buddy ne rend pas ce document (HTTP ' . $code . ').'); }
            header('Content-Type: text/csv; charset=utf-8'); header('Content-Length: ' . strlen($raw)); header('X-Content-Type-Options: nosniff');
            header('Content-Disposition: attachment; filename="Mouvements_' . $du . '_' . $au . '.csv"');
            echo $raw; exit;
        default:
            [$du, $au] = pdtDuAu($_GET['du'] ?? null, $_GET['au'] ?? null, $auj);
            dmOriginal('/shops/' . $shop . '/products/waste-evidence/' . ($type === 'pertes' ? 'general' : 'full') . '/pdf?date_from=' . $du . '&date_to=' . $au, 'Pertes_' . $du . '_' . $au);
    }
}

/**
 * La liste des prix : les produits en vente à la date, par catégorie, avec leurs portions. Le magasin : le prix TTC ; les
 * entreprises : HT, la TVA, TTC. Un produit sans prix n'y est pas. Les libellés suivent la langue, les noms restent ceux
 * de TF Buddy.
 */
function pdtDocTarifs(array $brut, array $m, string $lang, string $date, bool $b2b, array $cats = []): string
{
    $T = dmT($lang);
    $G = [];
    foreach ($brut as $p) {
        if (!is_array($p) || (isset($p['is_active']) && !(int) $p['is_active'])) { continue; }
        if ($cats !== [] && !in_array((int) ($p['id_category'] ?? 0), $cats, true)) { continue; }
        $tva = (float) ($p['tax_val_perc'] ?? $p['tax_value_percent'] ?? 6);
        $lignes = [];
        $prix = pdtNb($p['portion_price_gross'] ?? $p['portion_price'] ?? null);
        $portions = array_values(array_filter((array) ($p['portions'] ?? []), static fn ($o) => is_array($o) && (!isset($o['is_active']) || (int) $o['is_active']) && (pdtNb($o['shop_price_gross'] ?? $o['shop_price'] ?? null) ?? 0) > 0));
        if ($portions === [] && ($prix ?? 0) > 0) { $lignes[] = ['', $prix]; }
        foreach ($portions as $o) { $lignes[] = [pclTexte($o['label'] ?? $o['portion_type'] ?? ''), (float) pdtNb($o['shop_price_gross'] ?? $o['shop_price'] ?? null)]; }
        if ($lignes === []) { continue; }
        $cat = pclTexte($p['category_name'] ?? '') ?: '—';
        foreach ($lignes as $i => [$portion, $ttc]) {
            $nom = $i === 0 ? pclTexte($p['name'] ?? '') : '';
            $G[$cat][] = $b2b ? [['t' => $nom, 'b' => $nom !== ''], $portion, dmEur($ttc / (1 + $tva / 100)), dmPct($tva, 0), dmEur($ttc)] : [['t' => $nom, 'b' => $nom !== ''], $portion, dmEur($ttc)];
        }
    }
    ksort($G, SORT_LOCALE_STRING);
    $L = []; $n = 0;
    foreach ($G as $cat => $lignes) { $L[] = ['groupe' => $cat]; foreach ($lignes as $l) { $L[] = $l; if ($l[0]['t'] !== '') { $n++; } } }
    $cols = $b2b ? [[$T['produit'], ''], [$T['portion'], '', 32], [$T['puHt'], 'num', 24], [$T['tva'], 'num', 14], [$T['pu'], 'num', 24]]
        : [[$T['produit'], ''], [$T['portion'], '', 40], [$T['prix'], 'num', 28]];
    $corps = dmParties(dmEmetteur($m, $lang), '')
        . dmRefs([[$T['valable'], dmDate($date)], [$T['magasin'], dmCourt($m)], [$T['nProduits'], (string) $n]])
        . dmTable($cols, $L, $T['aucun'])
        . dmNote($b2b ? $T['tvaComprise'] . ' ' . $T['puHt'] . ' = ' . $T['pu'] . ' / (1 + ' . $T['tva'] . ').' : $T['tvaComprise']);
    return dmDoc(['lang' => $lang, 'type' => $T[$b2b ? 'b2b' : 'listePrix'], 'refs' => dmCourt($m) . ' · ' . dmDate($date), 'corps' => $corps,
        'pied' => dmPied($m, $T[$b2b ? 'b2b' : 'listePrix'], $lang), 'titre' => $T['listePrix'] . ' ' . dmCourt($m)]);
}

/** Une période : quand elle vend, et les produits du magasin qu'elle ouvre, avec leur prix. */
function pdtDocPeriode(array $P, array $brut, array $m): string
{
    $quand = $P['toujours'] ? 'toute l’année' : ($P['recurrente'] ? 'chaque année, du ' . substr((string) $P['du'], 3, 2) . '/' . substr((string) $P['du'], 0, 2) . ' au ' . substr((string) $P['au'], 3, 2) . '/' . substr((string) $P['au'], 0, 2)
        : 'du ' . dmDate($P['du']) . ' au ' . dmDate($P['au']));
    $G = [];
    foreach ($brut as $p) {
        $prix = pdtNb($p['portion_price_gross'] ?? $p['portion_price'] ?? null);
        $por = array_values(array_filter((array) ($p['portions'] ?? []), static fn ($o) => is_array($o) && (pdtNb($o['shop_price_gross'] ?? null) ?? 0) > 0));
        $txt = $por !== [] ? implode(' · ', array_map(static fn ($o) => (pclTexte($o['label'] ?? '') ?: 'portion') . ' ' . dmEur((float) $o['shop_price_gross']), $por))
            : (($prix ?? 0) > 0 ? dmEur($prix) : '');
        $G[pclTexte($p['category_name'] ?? '') ?: '—'][] = [['t' => pclTexte($p['name'] ?? ''), 'b' => true], $txt !== '' ? $txt : ['t' => 'sans prix', 'c' => 'ko']];
    }
    ksort($G, SORT_LOCALE_STRING);
    $L = [];
    foreach ($G as $c => $l) { usort($l, static fn ($a, $b) => strcoll($a[0]['t'], $b[0]['t'])); $L[] = ['groupe' => $c]; array_push($L, ...$l); }
    $corps = ($P['description'] ? '<p style="margin:0 0 14px">' . dmE($P['description']) . '</p>' : '')
        . dmRefs([['Quand', $quand], ['Aujourd’hui', !$P['active'] ? 'inactive' : ($P['enCours'] ? 'en cours' : 'pas en cours')], ['Webshop', $P['webshop'] ? 'oui' : 'non'], ['Produits du magasin', (string) count($brut)]])
        . dmTable([['Produit', ''], ['Prix TTC', 'num', 70]], $L, 'Aucun produit du magasin dans cette période.')
        . dmNote('Les périodes se règlent au réseau ; un produit se vend tant qu’une de ses périodes est en cours.');
    return dmDoc(['type' => 'Période de vente', 'refs' => $P['nom'] . ' · ' . dmCourt($m), 'corps' => $corps, 'pied' => dmPied($m, 'Période ' . $P['nom'], 'fr'), 'titre' => 'Période ' . $P['nom']]);
}

/** Les pertes : la synthèse (le résumé, les catégories, les produits qui coûtent le plus) ou le détail (tous les produits). */
function pdtDocPertes(array $W, array $m, string $du, string $au, bool $detail): string
{
    $S = $W['resume'];
    $tu = dmTuiles([['Produits jetés', dmQ($S['jetes'])], ['Ventes perdues HT', dmEur($S['valeur']), 'ko'], ['Part du chiffre d’affaires', $S['pctCa'] !== null ? dmPct($S['pctCa']) : '', $S['pctCa'] > 5 ? 'ko' : null],
        ['Coût des recettes', dmEur($S['cout'])], ['Raison la plus fréquente', (string) ($S['raison'] ?? '')]]);
    $pct = static fn ($p) => ['t' => dmPct($p['pct']), 'c' => $p['pct'] > 5 ? 'ko' : ($p['pct'] > 2 ? 'att' : null)];
    if ($detail) {
        $L = [];
        foreach ($W['categories'] as $c) {
            $L[] = ['groupe' => $c['nom'], 'droite' => [dmQ($c['jetes']), '', '', dmEur($c['valeur']), $c['cout'] > 0 ? dmEur($c['cout']) : '—', '']];
            foreach ($c['produits'] as $p) { $L[] = [$p['nom'], dmQ($p['jetes']), dmQ($p['vendus']), $pct($p), dmEur($p['valeur']), $p['cout'] ? dmEur($p['cout']) : '—', (string) ($p['raison'] ?? '—')]; }
        }
        $L[] = ['total' => ['Total', dmQ($S['jetes']), '', '', dmEur($S['valeur']), dmEur($S['cout']), '']];
        $corps = $tu . dmTable([['Produit', ''], ['Jetés', 'num', 14], ['Vendus', 'num', 16], ['Jetés / vendus', 'num', 22], ['Ventes perdues HT', 'num', 28], ['Coût recette', 'num', 22], ['Raison', '', 28]], $L, 'Aucune perte sur cette période.');
    } else {
        $part = static fn ($v) => $S['valeur'] > 0 ? ($v / $S['valeur'] * 100 < 1 ? '< 1 %' : dmPct($v / $S['valeur'] * 100, 0)) : '—';
        $C = array_map(static fn ($c) => [['t' => $c['nom'], 'b' => true], dmQ($c['jetes']), dmEur($c['valeur']), $c['cout'] > 0 ? dmEur($c['cout']) : '—', $part($c['valeur'])], $W['categories']);
        $C[] = ['total' => ['Total', dmQ($S['jetes']), dmEur($S['valeur']), dmEur($S['cout']), dmPct($S['valeur'] > 0 ? 100.0 : null, 0)]];
        $P = [];
        foreach ($W['categories'] as $c) { foreach ($c['produits'] as $p) { $P[] = $p + ['cat' => $c['nom']]; } }
        usort($P, static fn ($a, $b) => $b['valeur'] <=> $a['valeur']);
        $corps = $tu . dmTitre('Par catégorie') . dmTable([['Catégorie', ''], ['Jetés', 'num', 18], ['Ventes perdues HT', 'num', 32], ['Coût recette', 'num', 26], ['Part', 'num', 16]], $C, 'Aucune perte sur cette période.')
            . ($P !== [] ? dmTitre('Les quinze produits qui coûtent le plus') . dmTable([['Produit', ''], ['Jetés', 'num', 14], ['Vendus', 'num', 16], ['Jetés / vendus', 'num', 22], ['Ventes perdues HT', 'num', 28], ['Raison', '', 28]],
                array_map(static fn ($p) => [['t' => $p['nom'], 's' => $p['cat']], dmQ($p['jetes']), dmQ($p['vendus']), $pct($p), dmEur($p['valeur']), (string) ($p['raison'] ?? '—')], array_slice($P, 0, 15))) : '');
    }
    $corps .= dmNote('Ventes perdues : le prix de vente HT des produits jetés. Jetés / vendus : en ocre au-dessus de 2 %, en bordeaux au-dessus de 5 %. Chiffres de TF Buddy.');
    return dmDoc(['type' => $detail ? 'Pertes · détail' : 'Pertes', 'refs' => dmCourt($m) . ' · du ' . dmDate($du) . ' au ' . dmDate($au), 'corps' => $corps,
        'pied' => dmPied($m, 'Pertes du ' . dmDate($du) . ' au ' . dmDate($au), 'fr'), 'titre' => 'Pertes ' . dmCourt($m)]);
}

/* ── Les écritures ──────────────────────────────────────────────────────────────────────────────────────────────── */

function pdtEchec(array $r, string $quoi): array
{
    $c = $r['corps'] ?? null;
    $nom = is_array($c) ? strtoupper(pclTexte($c['description'] ?? $c['message'] ?? $c['code'] ?? '')) : '';
    if (empty($r['refus']) && isset(PDT_ERREURS[$nom])) { http_response_code(409); return ['error' => 'TF Buddy refuse ' . $quoi . ' : ' . PDT_ERREURS[$nom] . '.', 'relire' => true]; }
    if (empty($r['refus']) && (int) ($r['code'] ?? 0) === 409) { http_response_code(409); return ['error' => 'TF Buddy refuse ' . $quoi . ' : ' . PDT_ERREURS['STOCK_CONFLICT'] . '.', 'relire' => true]; }
    return achEchec($r, $quoi);
}

function pdtJournal(int $shop, string $msg): void
{
    if (function_exists('journalAdd')) { try { journalAdd('dashboard', 'produits', null, 'Magasin ' . $shop . ' : ' . $msg); } catch (Throwable $e) { /* le journal ne bloque pas */ } }
}

/** Un produit en vente du magasin, tel que les tarifs le lisent : [produit brut | null, réponse]. */
function pdtProduitBrut(int $shop, int $id): array
{
    [$d, $r] = achLire('/shops/' . $shop . '/products/available?include=portions', 40);
    if ($d === null) { return [null, $r]; }
    foreach (achListe($d) as $p) { if ((int) ($p['id'] ?? 0) === $id) { return [$p, $r]; } }
    return [null, $r + ['absent' => true]];
}

/** POST /dashboard/produits/{action}. */
function wr_produits(string $action): array
{
    $b = body();
    $shop = achShop($b);
    if ($shop <= 0) { return achMauvaisShop(); }
    $mal = static function (string $m): array { http_response_code(400); return ['error' => $m]; };
    $emp = achEmploye();
    @set_time_limit(60);
    $id = (int) ($b['id'] ?? 0);
    switch ($action) {
        case 'prix': {
            if ($id <= 0) { return $mal('produit manquant'); }
            if ($emp === null) { return achSansMagasin('changer un prix'); }
            [$p, $r] = pdtProduitBrut($shop, $id);
            if ($p === null) { return !empty($r['absent']) ? caiPasAMoi('Ce produit n’est pas en vente dans ce magasin.') : achEchec($r, 'la lecture du produit'); }
            $max = pdtNb($p['max_portion_price'] ?? null);
            [$prix, $err] = pdtPrixValide($b['prix'] ?? '', $max);
            if ($err !== null) { return $mal($err); }
            $avant = pdtNb($p['portion_price_gross'] ?? $p['portion_price'] ?? null);
            [$ok, $r] = achEcrire('PATCH', '/shops/' . $shop . '/products/' . $id . '/price', ['id_product' => $id, 'portion_price' => number_format($prix, 2, '.', '')]);
            if (!$ok) { return pdtEchec($r, 'ce prix'); }
            [$d] = achLire('/shops/' . $shop . '/products/' . $id . '?include=economics', 20);
            $o = achObjet($d);
            $nom = pclTexte($p['name'] ?? '');
            pdtJournal($shop, 'prix de ' . $nom . ' : ' . ($avant === null ? '—' : number_format($avant, 2, ',', ' ')) . ' → ' . number_format($prix, 2, ',', ' ') . ' €');
            return ['ok' => true, 'id' => $id, 'nom' => $nom, 'prix' => $prix, 'avant' => $avant, 'marge' => $o !== null ? pdtNb($o['economics']['margin_percent'] ?? null) : null];
        }
        case 'portion': {
            $produit = (int) ($b['produit'] ?? 0);
            if ($id <= 0 || $produit <= 0) { return $mal('portion manquante'); }
            if ($emp === null) { return achSansMagasin('changer un prix'); }
            [$p, $r] = pdtProduitBrut($shop, $produit);
            if ($p === null) { return !empty($r['absent']) ? caiPasAMoi('Ce produit n’est pas en vente dans ce magasin.') : achEchec($r, 'la lecture du produit'); }
            $o = null;
            foreach ((array) ($p['portions'] ?? []) as $x) { if (is_array($x) && (int) ($x['id'] ?? $x['product_portion_id'] ?? 0) === $id) { $o = $x; } }
            if ($o === null) { return caiPasAMoi('Cette portion n’est pas de ce produit.'); }
            [$prix, $err] = pdtPrixValide($b['prix'] ?? '', pdtNb($o['max_shop_price_gross'] ?? $o['max_shop_price'] ?? null));
            if ($err !== null) { return $mal($err); }
            [$ok, $r] = achEcrire('PATCH', '/shops/' . $shop . '/product-portions/' . $id . '/price', ['price' => number_format($prix, 2, '.', '')]);
            if (!$ok) { return pdtEchec($r, 'ce prix'); }
            $nom = pclTexte($p['name'] ?? '') . ' · ' . (pclTexte($o['label'] ?? $o['portion_type'] ?? '') ?: 'portion');
            pdtJournal($shop, 'prix de ' . $nom . ' : ' . number_format($prix, 2, ',', ' ') . ' €');
            $c = is_array($r['corps'] ?? null) ? (achObjet($r['corps']) ?? []) : [];
            return ['ok' => true, 'id' => $id, 'produit' => $produit, 'nom' => $nom, 'prix' => pdtNb($c['shop_price_gross'] ?? null) ?? $prix];
        }
        case 'stock': {
            if ($id <= 0) { return $mal('produit manquant'); }
            $t = str_replace(',', '.', trim(is_scalar($b['compte'] ?? null) ? (string) $b['compte'] : ''));
            if (!preg_match('/^\d{1,8}$/', $t)) { return $mal('le nombre compté : un nombre entier, 0 ou plus'); }
            if (empty($b['confirme'])) { return $mal('confirmez que c’est le nombre compté, pas un ajout'); }
            $cle = (string) ($b['cle'] ?? '');
            if (!preg_match('/^[a-zA-Z0-9_-]{16,100}$/', $cle)) { return $mal('clé de comptage manquante'); }
            if ($emp === null) { return achSansMagasin('compter le stock'); }
            [$L, $r] = pdtStockLu($shop);
            if ($L === null) { return achEchec($r, 'la lecture du stock'); }
            $s = null;
            foreach ($L as $x) { if ($x['id'] === $id) { $s = $x; } }
            if ($s === null) { return caiPasAMoi('Ce produit n’est pas dans le stock du magasin.'); }
            if (!$s['piece']) { return $mal('un produit vendu au poids ou à la découpe ne se compte pas ici'); }
            // Ce que l'écran a lu : si le stock a bougé depuis, TF Buddy refuse (409) et l'écran relit.
            $att = $b['attendu'] ?? null;
            $corps = ['in_stock' => $t, 'expected_in_stock' => is_numeric($att) ? rtrim(rtrim(number_format((float) $att, 4, '.', ''), '0'), '.') : rtrim(rtrim(number_format((float) $s['stock'], 4, '.', ''), '0'), '.'),
                'expected_initialized_at' => array_key_exists('attenduInit', $b) ? ($b['attenduInit'] === null ? null : (string) $b['attenduInit']) : $s['initialise'],
                'expected_movement_id' => preg_match('/^(0|[1-9]\d{0,18})$/', (string) ($b['attenduMouvement'] ?? '')) ? (string) $b['attenduMouvement'] : $s['mouvement'],
                'idempotency_key' => $cle];
            if ($corps['expected_in_stock'] === '') { $corps['expected_in_stock'] = '0'; }
            [$ok, $r] = achEcrire('POST', '/panel/shops/' . $shop . '/inventory/' . $id, $corps, 30);
            if (!$ok) { return pdtEchec($r, 'ce comptage'); }
            $c = is_array($r['corps'] ?? null) ? (achObjet($r['corps']) ?? []) : [];
            pdtJournal($shop, 'stock de ' . $s['nom'] . ' compté : ' . $t . ' (avant ' . ($s['stock'] === null ? '—' : $s['stock']) . ')');
            return ['ok' => true, 'id' => $id, 'nom' => $s['nom'], 'stock' => pdtNb($c['in_stock'] ?? null) ?? (float) $t, 'avant' => $s['stock']];
        }
    }
    http_response_code(404);
    return ['error' => 'action inconnue'];
}

function pdtRoute(string $method, string $path): ?array
{
    if (!str_starts_with($path, '/dashboard/produits/')) { return null; }
    if ($method === 'GET' && preg_match('#^/dashboard/produits/(tarifs|cout|caisse|caisse-detail|periodes|stock|mouvements|pertes)$#', $path, $m)) {
        $shop = achShop();
        if ($shop <= 0) { return achMauvaisShop(); }
        return match ($m[1]) {
            'tarifs' => ep_produits_tarifs($shop), 'cout' => ep_produits_cout($shop), 'caisse' => ep_produits_caisse($shop),
            'caisse-detail' => ep_produits_caisse_detail($shop), 'periodes' => ep_produits_periodes($shop), 'stock' => ep_produits_stock($shop),
            'mouvements' => ep_produits_mouvements($shop), 'pertes' => ep_produits_pertes($shop),
        };
    }
    if ($method === 'POST' && preg_match('#^/dashboard/produits/(prix|portion|stock)$#', $path, $m)) { return wr_produits($m[1]); }
    http_response_code(404);
    return ['error' => 'route inconnue'];
}
