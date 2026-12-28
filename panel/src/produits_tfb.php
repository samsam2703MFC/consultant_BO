<?php
declare(strict_types=1);

require_once __DIR__ . '/doc_magasin.php';
require_once __DIR__ . '/tfb_appel.php';   // la famille d'appel à TF Buddy (03/12/2026)
require_once __DIR__ . '/fiche_technique_tfb.php';   // l'onglet « Fiche technique » de la modale produit (12/12/2026)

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
 * Reprise du 04/12/2026 (audit C) : le détail En caisse se lit dans `data.products[0]` (E2) ; un mouvement prend son type
 * dans `movement_type` puis sa raison, son signe dans `direction`, un delta absent est une « entrée historique » (E15) ;
 * les mouvements se filtrent comme au panel (recherche, raison, produit, page suivante par `next_cursor`), le CSV avec
 * tous les filtres ; le stock se compte à quatre décimales ; la liste des prix part avec la date, le public (magasin ou
 * B2B), l'italien et le polonais, sans date, plusieurs catégories ; le PDF des allergènes, la fiche technique et le PDF
 * des périodes cochées. LA PERTE SE DÉCLARE ICI (Pertes › « Déclarer une perte », `…/production/waste` du registre de
 * production de TF Buddy) : le cockpit n'a pas d'autre écran pour elle. Une écriture : le compte TF Buddy du magasin
 * seul, et le bon (`btqBonMagasin`) ; sans réponse, « issue incertaine, relisez », jamais renvoyée (`pdtIncertain`).
 *
 * Les routes et les champs sont ceux que le panel TF Buddy appelle (dépôt ThaiZu/tfb-panel : controllers/Product/
 * PriceController.php, SaleDiagnosticController.php, AvailabilityPeriodController.php, StockController.php,
 * Evidence/WasteController.php ; repositories/ProductRepository.php, Product/StockRepository.php…), confirmés par la
 * spécification test.tfbuddy.com/docs/openapi.json et lus en production le 03/12/2026 (magasin 3). Le compte du magasin
 * d'abord (achTf, panel/src/achats.php) ; En caisse et Stock ne répondent qu'à lui. Toute écriture exige ce compte.
 *
 *   GET  /dashboard/produits/tarifs?shop=&date=        les produits en vente : prix, coût, marge, coefficient, portions
 *   GET  /dashboard/produits/cout?shop=&id=            le coût d'un produit, élément par élément
 *   GET  /dashboard/produits/fiche?shop=&id=           la fiche du produit : attributs, compétences, photos, allergènes,
 *        coût HT et TTC (lot 4)
 *   GET  /dashboard/produits/fiche-technique?shop=&id=|sr=  la fiche technique de l'application cuisine, d'un produit
 *        ou d'une sous-recette, pour l'onglet « Fiche technique » de la modale produit (12/12/2026, fiche_technique_tfb.php)
 *   GET  /dashboard/produits/caisse?shop=              les produits vendables ou non aujourd'hui, et pourquoi
 *   GET  /dashboard/produits/caisse-detail?shop=&id=   les contrôles d'un produit (stock, prix, période…)
 *   GET  /dashboard/produits/periodes?shop=            les périodes de vente du réseau
 *   GET  /dashboard/produits/stock?shop=               le stock des produits finis
 *   GET  /dashboard/produits/mouvements?shop=&du=&au=&sens=&type=&raison=&q=&produit=&curseur=   les mouvements de stock
 *   GET  /dashboard/produits/pertes?shop=&du=&au=      les pertes d'une période, par catégorie
 *   GET  /dashboard/produits/perte-produits?shop=&date=  les produits dont une perte peut se déclarer (registre du jour)
 *   GET  /dashboard/produits/document?shop=&type=tarifs|periode|periodes|pertes|pertes-detail|mouvements|allergenes|fiche&…
 *        le PDF (ou CSV) de TF Buddy, ou composé
 *   POST /dashboard/produits/{prix|portion|stock}     prix, portion : {id[, produit], prix[, apercu][, aPerte]} → pxpEcrire, l'unique
 *        écrivain du prix de vente (panel/src/prix_produit.php ; audit des doublons du 03/12/2026, doublon 4)
 *   POST /dashboard/produits/perte   {id, quantite, raison, commentaire, cle}   une perte au registre de production
 *   POST /dashboard/produits/recalculer   {confirme}   recalculer les coûts des recettes du magasin (lot 4)
 *
 * Lot 4 (04/12/2026, le confort de l'audit C) : Tarifs montre la marge attendue sous la marge (filtre « Sous la marge
 * attendue ») et les prix des concurrents (colonne, seulement s'il y a des relevés) ; « Recalculer les coûts » ; la fenêtre
 * du coût devient la fiche du produit (attributs, compétences, photos, allergènes, coût HT et TTC, fiches techniques des
 * sous-recettes) ; Pertes : le total vendu et la part de TF Buddy, la recherche, le tri ; Périodes : la recherche, le
 * filtre récurrentes ou non, l'image du webshop. La liste des recettes de TF Buddy n'est pas reprise : ses coûts sont
 * ceux de Tarifs.
 */

/** Le coefficient de prix d'une catégorie qui n'en dit pas (celui du panel). */
const PDT_COEF = 2.15;
/** Les langues de la liste des prix (manage.twig) ; it et pl : l'original de TF Buddy seulement. */
const PDT_LANGUES = ['fr', 'nl', 'en', 'it', 'pl'];
/**
 * Les mentions de la liste des prix composée (part 5, différents 4 et 7) : la liste ne prend que les produits en vente ce
 * jour-là, et la validité que l'original de TF Buddy écrit en tête de chaque page (« Liste de prix valide au 04/12/2026.
 * Les prix sont susceptibles de changer sans préavis. », vu le 04/12/2026). {d} : la date.
 */
const PDT_MENTIONS_TARIFS = [
    'fr' => ['enVente' => 'Seulement les produits en vente le {d}.', 'valide' => 'Liste de prix valide au {d}. Les prix sont susceptibles de changer sans préavis.'],
    'nl' => ['enVente' => 'Alleen de producten die op {d} te koop zijn.', 'valide' => 'Prijslijst geldig op {d}. Prijzen kunnen zonder voorafgaande kennisgeving wijzigen.'],
    'en' => ['enVente' => 'Only the products on sale on {d}.', 'valide' => 'Price list valid on {d}. Prices are subject to change without notice.'],
];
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
/** Les raisons d'un mouvement de stock (`reason`, movements.twig : movement_reason_*), et le type qu'elles disent. */
const PDT_RAISONS_MVT = ['carryover' => 'report de la veille', 'damage' => 'abîmé', 'expiration' => 'date dépassée', 'inventory_gain' => 'comptage, en plus',
    'inventory_loss' => 'comptage, en moins', 'order_sale' => 'vente', 'other_waste' => 'autre perte', 'quality' => 'qualité', 'standard_production' => 'production',
    'tasting' => 'dégustation', 'physical_return' => 'retour physique'];
const PDT_RAISON_TYPE = ['carryover' => 'PRODUCTION', 'standard_production' => 'PRODUCTION', 'order_sale' => 'SALE', 'damage' => 'WASTE', 'expiration' => 'WASTE',
    'other_waste' => 'WASTE', 'quality' => 'WASTE', 'tasting' => 'WASTE', 'inventory_gain' => 'ADJUSTMENT', 'inventory_loss' => 'ADJUSTMENT', 'physical_return' => 'RETURN'];
/** Les raisons d'une perte déclarée (`/panel/shops/{s}/production/waste`, ProductionService). */
const PDT_RAISONS_PERTE = ['expiration' => 'date dépassée', 'damage' => 'abîmé', 'quality' => 'qualité', 'tasting' => 'dégustation', 'other_waste' => 'autre (dites pourquoi)'];
/**
 * Les allergènes de la fiche : TF Buddy rend des codes (`cereals_gluten`, `eggs`, `milk` ; vu le 04/12/2026, magasin 3),
 * le panel les nomme (allergen_icon.twig et `allergen.*` de material.json). Les 14 du règlement UE, sous les codes de TF
 * Buddy (ceux de TB_ALLERGENES_PANEL, tablette.php) et les alias du panel. Un code inconnu reste lisible, sans « _ ».
 */
const PDT_ALLERGENES = ['cereals_gluten' => 'Gluten', 'gluten' => 'Gluten', 'crustaceans' => 'Crustacés', 'eggs' => 'Œufs', 'fish' => 'Poisson',
    'peanuts' => 'Arachides', 'soybeans' => 'Soja', 'soy' => 'Soja', 'milk' => 'Lait', 'nuts' => 'Fruits à coque', 'celery' => 'Céleri',
    'mustard' => 'Moutarde', 'sesame_seeds' => 'Sésame', 'sesame' => 'Sésame', 'sulphur_dioxide_sulphites' => 'Sulfites', 'sulphites' => 'Sulfites',
    'lupin' => 'Lupin', 'molluscs' => 'Mollusques'];
/** Les refus nommés de TF Buddy sur ces écritures. */
const PDT_ERREURS = [
    'PRODUCT_PRICE_CONFLICTS_WITH_PROMOTION' => 'une promotion en cours fixe ce prix : changez-le après la promotion',
    'MISSING_PORTION_PRICE' => 'le prix manque',
    'INVENTORY_CONFLICT' => 'le stock a bougé depuis la lecture (une vente, une production) : relisez puis recomptez',
    'STOCK_CONFLICT' => 'le stock a bougé depuis la lecture (une vente, une production) : relisez puis recomptez',
];

/* ── Les formes ─────────────────────────────────────────────────────────────────────────────────────────────────── */

function pdtNb($v): ?float { return is_numeric($v) ? (float) $v : null; }

/** Une quantité envoyée à TF Buddy : une chaîne, au plus quatre décimales, sans zéros inutiles (« 12 », « 0.5 »). */
function pdtEnvoi(float $q): string { $s = rtrim(rtrim(number_format(max(0.0, $q), 4, '.', ''), '0'), '.'); return $s === '' ? '0' : $s; }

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
function pdtProduit(array $p, array $coefs, array $caisse = [], array $concurrents = []): array
{
    $id = (int) ($p['id'] ?? 0);
    $idCat = (int) ($p['id_category'] ?? 0);
    $cible = (float) ($coefs[$idCat] ?? pdtNb($p['category']['price_coefficient'] ?? null) ?? PDT_COEF) ?: PDT_COEF;
    $prix = pdtNb($p['portion_price_gross'] ?? $p['portion_price'] ?? null);
    $max = pdtNb($p['max_portion_price'] ?? null);
    [$cout, $etat] = pdtCout(is_array($p['manufacturing'] ?? null) ? $p['manufacturing'] : null, $p['recipe_cost_gross'] ?? null);
    [$k, $kEtat] = pdtCoefEtat($prix, $cout, $etat, $cible);
    $marge = $etat === 'complet' && $prix > 0 ? pdtNb($p['economics']['margin_percent'] ?? null) : null;
    // Un produit vendu au poids ou à la découpe : TF Buddy ne donne pas sa marge (`economics` vide), le panel la calcule
    // sur le coût de la recette, à l'unité (ProductModel::calcMarge : (prix − recipe_cost_gross) / prix, sans décimale).
    // Audit fonctionnel du 04/12/2026, part 5, confort 2 : 3 produits sur 377 au magasin 3 n'avaient pas de marge.
    if (!empty($p['is_divisible']) && $etat === 'complet' && $prix > 0 && ($rc = pdtNb($p['recipe_cost_gross'] ?? null)) !== null) {
        $marge = round(($prix - $rc) / $prix * 100, 0);
    }
    // La marge attendue du produit (`expected_margin`, en %, fixée au réseau ; 0 : aucune) face à la marge réelle (lot 4).
    $attendue = pdtNb($p['expected_margin'] ?? null);
    $attendue = $attendue !== null && $attendue > 0 ? round($attendue, 1) : null;
    $P = [];
    foreach ((array) ($p['portions'] ?? []) as $o) {
        if (!is_array($o) || (isset($o['is_active']) && !(int) $o['is_active'])) { continue; }
        $op = pdtNb($o['shop_price_gross'] ?? $o['shop_price'] ?? null);
        [$oc, $oe] = pdtCout(is_array($o['manufacturing'] ?? null) ? $o['manufacturing'] : null, $o['calculated_cost']['gross'] ?? null);
        [$ok, $oke] = pdtCoefEtat($op, $oc, $oe, $cible);
        $om = ($m = pdtNb($o['max_shop_price_gross'] ?? $o['max_shop_price'] ?? null)) !== null && $m > 0 ? $m : null;
        $P[] = ['id' => (int) ($o['id'] ?? $o['product_portion_id'] ?? 0), 'nom' => pclTexte($o['label'] ?? $o['portion_label'] ?? $o['portion_type'] ?? '') ?: 'portion',
            'prix' => $op, 'max' => $om, 'horsMax' => pxpHorsMax($op, $om) ? pxpHorsMaxTexte((float) $op, (float) $om) : null,
            'aSonPrix' => !empty($o['has_shop_price']), 'pret' => !empty($o['is_ready_for_sale']), 'cout' => $oc, 'coutEtat' => $oe, 'coef' => $ok, 'coefEtat' => $oke,
            'marge' => $oe === 'complet' && $op > 0 ? pdtNb($o['margin']['percent'] ?? $o['economics']['margin_percent'] ?? null) : null];
    }
    $periodes = [];
    foreach ((array) ($p['availability_periods'] ?? []) as $x) { if (is_array($x) && (!isset($x['is_active']) || (int) $x['is_active'])) { $periodes[] = pclTexte($x['name'] ?? ''); } }
    return ['id' => $id, 'nom' => pclTexte($p['name'] ?? '') ?: 'produit n° ' . $id, 'categorie' => pclTexte($p['category_name'] ?? '') ?: 'sans catégorie', 'idCat' => $idCat,
        'tva' => (int) round((float) ($p['tax_val_perc'] ?? $p['tax_value_percent'] ?? 6)), 'poids' => !empty($p['is_divisible']),
        'prix' => $prix, 'max' => $max !== null && $max > 0 ? $max : null, 'horsMax' => pxpHorsMax($prix, $max) ? pxpHorsMaxTexte((float) $prix, (float) $max) : null, 'cout' => $cout, 'coutEtat' => $etat, 'coef' => $k, 'coefEtat' => $kEtat, 'coefCible' => round($cible, 2),
        'conseille' => $cout !== null && $etat === 'complet' ? round($cout * $cible, 2) : null, 'marge' => $marge !== null ? round($marge, 1) : null,
        'margeAttendue' => $attendue, 'margeEcart' => $attendue !== null && $marge !== null ? round($marge - $attendue, 1) : null, 'concurrents' => $concurrents[$id] ?? null,
        'caisse' => array_key_exists($id, $caisse) ? $caisse[$id] : null, 'periodes' => array_values(array_filter($periodes)), 'portions' => $P];
}

/** Le résumé des tarifs. */
function pdtResumeTarifs(array $L): array
{
    $r = ['n' => count($L), 'sansPrix' => 0, 'sousCoef' => 0, 'coutManquant' => 0, 'pasEnCaisse' => 0, 'margeNegative' => 0, 'horsMax' => 0, 'sousAttendue' => 0];
    foreach ($L as $p) {
        if ($p['horsMax'] !== null || array_filter($p['portions'], static fn ($o) => $o['horsMax'] !== null)) { $r['horsMax']++; }
        if (!($p['prix'] > 0) && $p['portions'] === []) { $r['sansPrix']++; }
        if ($p['coefEtat'] === 'ko') { $r['sousCoef']++; }
        if ($p['coutEtat'] !== 'complet') { $r['coutManquant']++; }
        if ($p['caisse'] === false) { $r['pasEnCaisse']++; }
        if ($p['marge'] !== null && $p['marge'] < 0) { $r['margeNegative']++; }
        if (($p['margeEcart'] ?? null) !== null && $p['margeEcart'] < 0) { $r['sousAttendue']++; }
    }
    return $r;
}

/**
 * Les prix relevés chez les concurrents (`/shops/{s}/benchmarks/analysis/my-products/competitors`, `data.breakdown[]` :
 * my_product_id, competitor_name, competitor_price_used, last_seen ; le panel les montre sous le prix) : par produit, la
 * fourchette et les relevés, du moins cher au plus cher. Rien d'autre ne sort.
 */
function pdtConcurrents($brut): array
{
    $o = achObjet($brut);
    $par = [];
    foreach ((array) ($o['breakdown'] ?? []) as $x) {
        if (!is_array($x)) { continue; }
        $id = (int) ($x['my_product_id'] ?? 0);
        $px = pdtNb($x['competitor_price_used'] ?? null);
        if ($id <= 0 || $px === null || $px <= 0) { continue; }
        $par[$id][] = ['nom' => mb_substr(pclTexte($x['competitor_name'] ?? ''), 0, 80) ?: 'concurrent', 'prix' => round($px, 2), 'vu' => caiJour($x['last_seen'] ?? '') ?: null];
    }
    $out = [];
    foreach ($par as $id => $R) {
        usort($R, static fn ($a, $b) => $a['prix'] <=> $b['prix'] ?: strcmp($a['nom'], $b['nom']));
        $out[$id] = ['min' => $R[0]['prix'], 'max' => $R[count($R) - 1]['prix'], 'n' => count($R), 'releves' => array_slice($R, 0, 8)];
    }
    return $out;
}

/** Une photo de TF Buddy : son adresse en https, sur l'hôte de TF Buddy ou de ses photos seulement ; sinon null. */
function pdtPhotoUrl($chemin): ?string
{
    $c = is_string($chemin) ? trim($chemin) : '';
    if ($c === '' || !class_exists('PanelApi') || preg_match('/[\s"\'<>\\\\]/', $c)) { return null; }
    $cfg = PanelApi::config();
    $photos = (string) ($cfg['photoBase'] ?? '');
    $base = $photos !== '' ? rtrim($photos, '/') : rtrim((string) preg_replace('#/api/v\d+/?$#', '', (string) ($cfg['base'] ?? '')), '/');
    $u = preg_match('#^https?://#i', $c) ? $c : ($base !== '' ? $base . '/' . ltrim($c, '/') : '');
    if (achUrlSure($u) === null) { return null; }
    $hotes = array_filter(array_map(static fn ($x) => strtolower((string) parse_url((string) $x, PHP_URL_HOST)), [$photos, (string) ($cfg['base'] ?? '')]));
    return in_array(strtolower((string) parse_url($u, PHP_URL_HOST)), $hotes, true) ? $u : null;
}

/**
 * Un allergène dit au magasin (part 5, différent 5) : un code de TF Buddy (texte, ou `code` / `name` d'un objet) par son
 * nom du panel ; un nom déjà écrit reste tel quel ; un code inconnu sans ses « _ ». Fonction pure.
 */
function pdtAllergene(mixed $a): string
{
    $c = is_array($a) ? pclTexte($a['code'] ?? '') : '';
    $n = is_array($a) ? pclTexte($a['name'] ?? '') : pclTexte($a);
    foreach ([$c, $n] as $x) { if (isset(PDT_ALLERGENES[mb_strtolower($x)])) { return PDT_ALLERGENES[mb_strtolower($x)]; } }
    $n = $n !== '' ? $n : $c;
    return preg_match('/^[a-z0-9]+(?:_[a-z0-9]+)+$/', $n) ? str_replace('_', ' ', $n) : $n;
}

/** Une durée de vie en minutes, dite en jours, en heures ou en minutes. */
function pdtDuree($m): ?string
{
    $m = pdtNb($m);
    if ($m === null || $m <= 0) { return null; }
    if ($m >= 1440 && fmod($m, 1440) == 0.0) { $j = (int) ($m / 1440); return $j . ' jour' . ($j > 1 ? 's' : ''); }
    if ($m >= 60 && fmod($m, 60) == 0.0) { return (int) ($m / 60) . ' h'; }
    return (int) round($m) . ' min';
}

/** Un coût {net, gross} de TF Buddy : {ht, ttc} arrondis, null s'il manque. */
function pdtNetBrut($c): ?array
{
    if (!is_array($c)) { return null; }
    $n = pdtNb($c['net'] ?? null); $g = pdtNb($c['gross'] ?? null);
    return $n === null && $g === null ? null : ['ht' => $n !== null ? round($n, 2) : null, 'ttc' => $g !== null ? round($g, 2) : null];
}

/**
 * La fiche d'un produit (lot 4, le confort de l'audit C) : ce que la fiche produit du panel montre — attributs,
 * compétences demandées, photos de la recette, allergènes (ceux des éléments, sous-recettes comprises), le coût HT et TTC
 * du produit et de ses portions, son état et sa source — en liste blanche. $p : `/shops/{s}/products/{id}?include=
 * manufacturing_cost` ; $rec : `/recipes/{id}` ; $cout : `/shops/{s}/recipes/{id}/cost`.
 */
function pdtFiche(array $p, ?array $rec, ?array $cout): array
{
    $oui = static fn ($v) => !empty($v) && $v !== '0' ? 'oui' : 'non';
    $nb = static fn ($v, int $d) => rtrim(rtrim(number_format((float) $v, $d, ',', ' '), '0'), ',');
    $A = [];
    $ajout = static function (string $l, $v) use (&$A): void { if ($v !== null && $v !== '') { $A[] = [$l, (string) $v]; } };
    $ajout('TVA', is_numeric($p['tax_val_perc'] ?? null) ? $nb($p['tax_val_perc'], 2) . ' %' : null);
    $ajout('Poids d’une pièce', is_numeric($p['single_weight'] ?? null) && (float) $p['single_weight'] > 0 ? $nb($p['single_weight'], 3) : null);
    $ajout('Conservation', pclTexte($p['storage_name'] ?? '') ?: null);
    $ajout('Durée de vie', pdtDuree($p['shelf_life_minutes'] ?? null));
    $ajout('Présentation', pclTexte($p['positioning_name'] ?? '') ?: null);
    $ajout('Prix conseillé par le réseau', is_numeric($p['suggested_sale_price'] ?? null) && (float) $p['suggested_sale_price'] > 0 ? number_format((float) $p['suggested_sale_price'], 2, ',', ' ') . ' €' : null);
    $ajout('Pièces par étiquette', is_numeric($p['quantity_per_label'] ?? null) && (float) $p['quantity_per_label'] > 0 ? $nb($p['quantity_per_label'], 2) : null);
    foreach ([['is_active', 'Actif au réseau'], ['is_vegetarian', 'Végétarien'], ['is_divisible', 'Vendu au poids ou à la découpe'], ['is_prepared_before_sales', 'Préparé avant la vente']] as [$k, $l]) {
        if (array_key_exists($k, $p) && $p[$k] !== null) { $ajout($l, $oui($p[$k])); }
    }
    $comp = array_values(array_filter(array_map(static fn ($c) => is_array($c) ? mb_substr(pclTexte($c['name'] ?? ''), 0, 80) : '', (array) ($p['required_competences'] ?? []))));
    // Les photos de la recette : https, l'hôte de TF Buddy seulement.
    $ph = [];
    foreach (['main_photo_path', 'photo_1_path', 'photo_2_path', 'photo_3_path'] as $k) { if (($u = pdtPhotoUrl($rec[$k] ?? null)) !== null && !in_array($u, $ph, true)) { $ph[] = $u; } }
    // Les allergènes : l'union de ceux des éléments, sous-recettes comprises ; les sous-recettes, pour leur fiche technique.
    $al = []; $sr = [];
    $tour = static function (array $E) use (&$tour, &$al, &$sr): void {
        foreach ($E as $e) {
            if (!is_array($e)) { continue; }
            foreach ((array) ($e['allergens'] ?? []) as $a) { $n = pdtAllergene($a); if ($n !== '') { $al[mb_strtolower($n)] ??= $n; } }
            $rid = (int) ($e['recipe_id'] ?? 0);
            if (strtolower(pclTexte($e['type'] ?? '')) === 'sub-recipe' && $rid > 0) { $sr[$rid] = ['id' => $rid, 'nom' => pclTexte($e['name'] ?? '') ?: 'sous-recette n° ' . $rid]; }
            if (is_array($e['elements'] ?? null)) { $tour($e['elements']); }
        }
    };
    $tour((array) ($cout['elements'] ?? []));
    ksort($al);
    $m = is_array($p['manufacturing'] ?? null) ? $p['manufacturing'] : [];
    $dc = is_array($m['display_cost'] ?? null) ? $m['display_cost'] : [];
    $statut = strtoupper(pclTexte($m['cost_status'] ?? ''));
    $portions = [];
    foreach ((array) ($m['portions'] ?? $p['portions'] ?? []) as $o) {
        if (!is_array($o)) { continue; }
        $om = is_array($o['manufacturing'] ?? null) ? $o['manufacturing'] : [];
        $c = pdtNetBrut($om['display_cost']['manufacturing_cost'] ?? $om['manufacturing_cost'] ?? null);
        if ($c !== null) { $portions[] = ['nom' => pclTexte($o['label'] ?? $o['portion_label'] ?? '') ?: 'portion', 'cout' => $c]; }
    }
    return ['id' => (int) ($p['id'] ?? 0), 'nom' => pclTexte($p['name'] ?? ''), 'attributs' => $A, 'competences' => $comp, 'photos' => $ph,
        'allergenes' => array_values($al), 'allergenesLus' => $cout !== null, 'sousRecettes' => array_values($sr),
        'cout' => ['recette' => pdtNetBrut($dc['recipe_cost'] ?? null), 'emballage' => pdtNetBrut($dc['packaging_cost'] ?? null),
            'total' => pdtNetBrut($dc['manufacturing_cost'] ?? $m['manufacturing_cost'] ?? null),
            'etat' => in_array($statut, ['COMPLETE_LOCAL', 'COMPLETE_REFERENCE', 'COMPLETE'], true) || ($statut === '' && !empty($m['cost_complete'])) ? 'complet' : ($statut === 'PARTIAL' ? 'partiel' : ($statut === '' ? null : 'manquant')),
            'source' => $m === [] ? null : (strtoupper(pclTexte($m['cost_context'] ?? '')) === 'ADMIN_REFERENCE' || !empty($m['uses_reference_price']) ? 'prix de référence du réseau' : 'tarifs du magasin'),
            'manquants' => array_values(array_filter(array_map(static fn ($x) => is_array($x) ? pclTexte($x['name'] ?? '') : pclTexte($x), (array) ($m['missing_materials'] ?? [])))),
            'portions' => $portions]];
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
        'du' => $du, 'au' => $au, 'recurrente' => $rec, 'active' => $actif, 'webshop' => !empty($p['webshop_active']),
        // L'image du webshop (`photo`, une liste ou un chemin) : seulement si elle existe, jamais son adresse (lot 4).
        'photo' => is_array($p['photo'] ?? null) ? array_filter($p['photo']) !== [] : pclTexte($p['photo'] ?? '') !== '', 'enCours' => $actif && $encours,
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

/**
 * Un mouvement de stock (`/panel/shops/{s}/inventory/movements`, history.items[] ; product-stock/movements.twig). E15
 * (audit du 04/12/2026) : `source` est l'origine (la caisse, un appareil, la production), pas le type ; le type est
 * `movement_type` (ou `type`), sinon déduit de la raison. Le sens vient de `direction` (in : +, out : −) et la quantité est
 * |stock_quantity_delta|, sinon `quantity` : un delta absent est une entrée historique, non vérifiée (« movement_unverified »).
 */
function pdtMouvement(array $m): array
{
    $raison = strtolower(pclTexte($m['reason'] ?? ''));
    $type = strtoupper(pclTexte($m['movement_type'] ?? $m['type'] ?? ''));
    if (!isset(PDT_MOUVEMENTS[$type])) { $type = PDT_RAISON_TYPE[$raison] ?? $type; }
    $delta = pdtNb($m['stock_quantity_delta'] ?? null);
    $q = abs($delta ?? pdtNb($m['quantity'] ?? null) ?? 0.0);
    $sens = strtolower(pclTexte($m['direction'] ?? ''));
    if (!in_array($sens, ['in', 'out'], true)) { $sens = $delta !== null && $delta < 0 ? 'out' : ($delta !== null && $delta > 0 ? 'in' : ''); }
    $releve = !empty($m['stock_state_recorded']) || (!array_key_exists('stock_state_recorded', $m) && isset($m['stock_before'], $m['stock_after']));
    return ['id' => pclTexte((string) ($m['id'] ?? '')), 'produit' => pclTexte($m['product_name'] ?? ''), 'code' => pclTexte((string) ($m['product_code'] ?? '')) ?: null,
        'quand' => pclTexte($m['created_at_local'] ?? $m['created_at'] ?? ''),
        'type' => PDT_MOUVEMENTS[$type] ?? (strtolower($type) ?: null), 'sens' => $sens ?: null, 'q' => round($sens === 'out' ? -$q : $q, 4), 'historique' => $delta === null,
        'avant' => $releve ? pdtNb($m['stock_before'] ?? null) : null, 'apres' => $releve ? pdtNb($m['stock_after'] ?? null) : null,
        'raison' => $raison !== '' ? (PDT_RAISONS_MVT[$raison] ?? str_replace('_', ' ', $raison)) : null,
        'qui' => pclTexte($m['employee_name'] ?? '') ?: (pclTexte($m['device_name'] ?? '') ?: null), 'source' => pclTexte($m['source'] ?? '') ?: null,
        'document' => pclTexte((string) ($m['source_reference'] ?? '')) ?: null, 'commentaire' => pclTexte($m['comment'] ?? '') ?: null];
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
        // La part du chiffre d'affaires de la catégorie, celle de TF Buddy (`pct_window_ca_over_recipe` : le coût de production
        // jeté sur le chiffre d'affaires net du magasin ; part 5, différent 2).
        $C[] = ['nom' => pclTexte($g['category_name'] ?? $g['name'] ?? '') ?: 'sans catégorie', 'jetes' => round(array_sum(array_column($P, 'jetes')), 3),
            'valeur' => round(array_sum(array_column($P, 'valeur')), 2), 'cout' => round(array_sum(array_column($P, 'cout')), 2),
            'pctRecette' => pdtNb($g['pct_window_ca_over_recipe'] ?? null) !== null ? round((float) $g['pct_window_ca_over_recipe'], 2) : null, 'produits' => $P];
    }
    usort($C, static fn ($a, $b) => $b['valeur'] <=> $a['valeur']);
    $S = is_array($W['period_summary'] ?? null) ? $W['period_summary'] : [];
    $ca = (float) ($S['net_turnover'] ?? 0);
    // Les cinq produits les plus jetés, en pièces, comme le « Top 5 » du PDF détaillé de TF Buddy : dans l'ordre de sa liste
    // (`products`, sinon les catégories), à égalité le premier de cette liste (vu le 04/12/2026 : novembre, magasin 3).
    $plats = array_values(array_filter((array) ($W['products'] ?? []), 'is_array'));
    if ($plats === []) { foreach ((array) ($W['grouped_products'] ?? []) as $g) { if (is_array($g)) { foreach (array_filter((array) ($g['products'] ?? []), 'is_array') as $x) { $plats[] = $x + ['category_name' => $g['category_name'] ?? '']; } } } }
    $top = array_map(static fn ($x) => ['nom' => pclTexte($x['product_name'] ?? $x['name'] ?? ''), 'categorie' => pclTexte($x['category_name'] ?? '') ?: null, 'jetes' => round((float) ($x['waste_qty'] ?? 0), 3)], $plats);
    $top = array_values(array_filter($top, static fn ($x) => $x['jetes'] > 0));
    usort($top, static fn ($a, $b) => $b['jetes'] <=> $a['jetes']);
    $valeur = round((float) ($S['total_ca_waste_net'] ?? array_sum(array_column($C, 'valeur'))), 2);
    $raisons = [];
    foreach ($C as $c) { foreach ($c['produits'] as $p) { if ($p['raison'] !== null) { $raisons[$p['raison']] = ($raisons[$p['raison']] ?? 0) + $p['raisonN']; } } }
    arsort($raisons);
    return ['resume' => ['jetes' => round((float) ($S['total_waste_qty'] ?? array_sum(array_column($C, 'jetes'))), 3), 'valeur' => $valeur,
        'cout' => round((float) ($S['total_recipe_waste_gross'] ?? array_sum(array_column($C, 'cout'))), 2), 'ca' => round($ca, 2),
        'pctCa' => $ca > 0 ? round($valeur / $ca * 100, 2) : null,
        // Lot 4 : le total vendu de la période (`total_sold_quantity` ; `total_sold_products_qty`, que le panel montre, compte
        // autre chose : 1 722 555 pour 19 139,5 pièces vendues en novembre) et la part du chiffre d'affaires de TF Buddy
        // (`pct_window_ca_over_recipe` : le coût des recettes jetées sur le chiffre d'affaires net).
        'vendus' => pdtNb($S['total_sold_quantity'] ?? null) !== null ? round((float) $S['total_sold_quantity'], 1) : null,
        'pctRecette' => pdtNb($S['pct_window_ca_over_recipe'] ?? null) !== null ? round((float) $S['pct_window_ca_over_recipe'], 2) : null, 'produits' =>array_sum(array_map(static fn ($c) => count($c['produits']), $C)),
        'raison' => $raisons === [] ? null : array_key_first($raisons)], 'categories' => $C, 'top' => array_slice($top, 0, 5)];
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
        // Les prix des concurrents (lot 4) : les relevés des 180 jours avant la date, comme le panel.
        'k' => '/shops/' . $shop . '/benchmarks/analysis/my-products/competitors?' . http_build_query(['date_from' => (new DateTimeImmutable($date))->modify('-180 days')->format('Y-m-d'), 'date_to' => $date]),
    ], 40);
    if ($D['p'] === null) { return ['ok' => false, 'refus' => false, 'motif' => 'TF Buddy ne rend pas les produits du magasin.']; }
    $conc = pdtConcurrents($D['k']);
    $coefs = [];
    foreach (achListe($D['c']) as $c) { if (is_numeric($c['price_coefficient'] ?? null) && (float) $c['price_coefficient'] > 0) { $coefs[(int) $c['id']] = (float) $c['price_coefficient']; } }
    $caisse = [];
    $dg = is_array($D['d']) ? (achObjet($D['d']) ?? []) : [];
    foreach ((array) ($dg['products'] ?? achListe($D['d'])) as $x) { if (is_array($x) && isset($x['id'])) { $caisse[(int) $x['id']] = !empty($x['available']); } }
    $L = array_values(array_filter(array_map(static fn ($p) => pdtProduit($p, $coefs, $caisse, $conc), achListe($D['p'])), static fn ($p) => $p['id'] > 0));
    usort($L, static fn ($a, $b) => strcoll(mb_strtolower($a['categorie']), mb_strtolower($b['categorie'])) ?: strcoll(mb_strtolower($a['nom']), mb_strtolower($b['nom'])));
    return ['ok' => true, 'date' => $date, 'produits' => $L, 'resume' => pdtResumeTarifs($L), 'caisseLue' => $caisse !== [], 'concurrents' => $conc !== [], 'magasin' => caiMagasin(),
        'categories' => pdtCategoriesListe(achListe($D['c']))];
}

/**
 * Les catégories que propose la fenêtre de la liste des prix : celles du panel (`/product-categories/used`, toutes les
 * catégories qui ont des produits ; PriceController::priceManage), [{id, nom}] par nom. Fonction pure.
 */
function pdtCategoriesListe(array $brut): array
{
    $C = [];
    foreach ($brut as $c) {
        $id = is_array($c) ? (int) ($c['id'] ?? 0) : 0;
        if ($id > 0 && !isset($C[$id])) { $C[$id] = ['id' => $id, 'nom' => pclTexte($c['name'] ?? $c['base_name'] ?? '') ?: 'catégorie n° ' . $id]; }
    }
    $C = array_values($C);
    usort($C, static fn ($a, $b) => strcoll(mb_strtolower($a['nom']), mb_strtolower($b['nom'])));
    return $C;
}

/**
 * GET /dashboard/produits/fiche?id= — la fiche du produit dans TF Buddy (lot 4) : le produit avec son coût de fabrication,
 * puis, de front, sa recette (les photos) et le coût de la recette pour le magasin (les allergènes, les sous-recettes).
 */
function ep_produits_fiche(int $shop): array
{
    $id = (int) ($_GET['id'] ?? 0);
    if ($id <= 0) { http_response_code(400); return ['error' => 'produit manquant']; }
    [$d, $r] = achLire('/shops/' . $shop . '/products/' . $id . '?include=manufacturing_cost', 25);
    $p = achObjet($d);
    if ($p === null || (isset($p['id']) && (int) $p['id'] !== $id)) { return achIllisible($r, 'la fiche de ce produit'); }
    $rid = (int) ($p['id_recipe'] ?? 0);
    $D = $rid > 0 ? achParallele(['r' => '/recipes/' . $rid, 'c' => '/shops/' . $shop . '/recipes/' . $rid . '/cost'], 25) : ['r' => null, 'c' => null];
    $rec = achObjet($D['r']);
    if ($rec !== null && isset($rec['id']) && (int) $rec['id'] !== $rid) { $rec = null; }
    return ['ok' => true, 'recette' => $rid > 0 ? $rid : null] + pdtFiche($p, $rec, achObjet($D['c']));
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
    // La forme réelle (SaleDiagnosticController::detail, product-sale-diagnostics.js) : {shop, date, timezone, generated_at,
    // products: [{id, name, available, reasons, checks, inventory, variants, periods}]} — le produit est products[0] et tout
    // se lit en lui (E2, audit du 04/12/2026 : les contrôles étaient lus à la racine, la fenêtre restait vide).
    $p = is_array($o['products'][0] ?? null) ? $o['products'][0] : null;
    if ($p === null || (int) ($p['id'] ?? $id) !== $id) { return achIllisible($r, 'les contrôles de ce produit'); }
    $C = [];
    foreach ((array) ($p['checks'] ?? []) as $c) {
        if (!is_array($c)) { continue; }
        $C[] = ['texte' => pdtControleDit(pclTexte($c['code'] ?? '')), 'ok' => !empty($c['passed']), 'qui' => strtolower(pclTexte($c['owner'] ?? '')) === 'shop' ? 'magasin' : 'réseau'];
    }
    $V = [];
    foreach ((array) ($p['variants'] ?? []) as $v) {
        if (!is_array($v)) { continue; }
        $t = strtoupper(pclTexte($v['portion_type'] ?? ''));
        $V[] = ['nom' => ['WHOLE' => 'entier', 'WEIGHT' => 'au poids', 'ONE_HALF' => '1/2', 'ONE_QUARTER' => '1/4'][$t] ?? (strtolower($t) ?: 'entier'),
            'prix' => pdtNb($v['price'] ?? null), 'pret' => !empty($v['ready'])];
    }
    $P = [];
    foreach ((array) ($p['periods'] ?? []) as $x) {
        if (!is_array($x)) { continue; }
        $P[] = ['nom' => pclTexte($x['name'] ?? ''), 'aujourdhui' => !empty($x['matches_today']), 'quand' => pdtPeriodeQuand(pdtPeriode($x + ['is_active' => 1], date('Y-m-d')))];
    }
    $inv = is_array($p['inventory'] ?? null) ? $p['inventory'] : [];
    $R = array_values(array_filter(array_map(static fn ($x) => is_array($x) ? pclTexte($x['code'] ?? '') : pclTexte($x), (array) ($p['reasons'] ?? []))));
    return ['ok' => true, 'id' => $id, 'nom' => pclTexte($p['name'] ?? ''), 'dispo' => !empty($p['available']), 'raisons' => array_map('pdtControleDit', $R),
        'controles' => $C, 'portions' => $V, 'periodes' => $P,
        'stock' => ['compte' => !empty($inv['initialized']), 'q' => pdtNb($inv['in_stock'] ?? null)], 'lu' => pclTexte($o['generated_at'] ?? '') ?: null];
}

/** Quand une période vend, en clair : « toute l'année », « chaque année du 18/10 au 15/01 », « du 01/12/2026 au 24/12/2026 ». */
function pdtPeriodeQuand(array $P): string
{
    if ($P['toujours']) { return 'toute l’année'; }
    if ($P['du'] === null || $P['au'] === null) { return ''; }
    if ($P['recurrente']) { return 'chaque année du ' . substr($P['du'], 3, 2) . '/' . substr($P['du'], 0, 2) . ' au ' . substr($P['au'], 3, 2) . '/' . substr($P['au'], 0, 2); }
    $f = static fn (string $d) => substr($d, 8, 2) . '/' . substr($d, 5, 2) . '/' . substr($d, 0, 4);
    return 'du ' . $f($P['du']) . ' au ' . $f($P['au']);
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
    $q = pdtFiltresMvt($_GET, $du, $au);
    if (preg_match('/^[A-Za-z0-9_=.:+\/-]{1,300}$/', (string) ($_GET['curseur'] ?? ''))) { $q['cursor'] = (string) $_GET['curseur']; }
    [$d, $r] = achLire('/panel/shops/' . $shop . '/inventory/movements?' . http_build_query($q), 30);
    $o = achObjet($d);
    if ($o === null && $d === null) { return achIllisible($r, 'les mouvements de stock'); }
    $o = $o ?? [];
    $S = is_array($o['summary'] ?? null) ? $o['summary'] : [];
    // Les raisons que TF Buddy connaît pour ce magasin (history.reasons), pour le filtre ; sinon les connues.
    $R = [];
    foreach ((array) ($o['reasons'] ?? []) as $x) { $k = strtolower(pclTexte(is_array($x) ? ($x['code'] ?? $x['reason'] ?? '') : $x)); if (preg_match('/^[a-z_]{2,40}$/', $k)) { $R[$k] = PDT_RAISONS_MVT[$k] ?? str_replace('_', ' ', $k); } }
    if ($R === []) { $R = PDT_RAISONS_MVT; }
    return ['ok' => true, 'du' => $du, 'au' => $au, 'mouvements' => array_map('pdtMouvement', array_filter((array) ($o['items'] ?? achListe($d)), 'is_array')),
        'resume' => ['recus' => pdtNb($S['received_quantity'] ?? null), 'vendus' => pdtNb($S['sold_quantity'] ?? null), 'jetes' => pdtNb($S['waste_quantity'] ?? null),
            'comptages' => isset($S['adjustment_count']) ? (int) $S['adjustment_count'] : null, 'incomplets' => isset($S['incomplete_count']) ? (int) $S['incomplete_count'] : null],
        'raisons' => $R, 'suite' => pclTexte((string) ($o['next_cursor'] ?? '')) ?: null];
}

/**
 * Les filtres des mouvements, tels que le panel les envoie (movements.twig : q, from, to, direction, type, reason,
 * product_id) ; les mêmes pour l'écran, le CSV composé et l'export de TF Buddy.
 */
function pdtFiltresMvt(array $G, string $du, string $au): array
{
    $q = ['from' => $du, 'to' => $au, 'direction' => in_array($G['sens'] ?? '', ['in', 'out'], true) ? $G['sens'] : 'all'];
    $t = trim(is_scalar($G['q'] ?? null) ? (string) $G['q'] : '');
    if ($t !== '') { $q['q'] = mb_substr($t, 0, 80); }
    $type = strtoupper((string) ($G['type'] ?? ''));
    if (in_array($type, ['PRODUCTION', 'WASTE', 'SALE', 'RETURN', 'ADJUSTMENT'], true)) { $q['type'] = $type; }
    $raison = strtolower((string) ($G['raison'] ?? ''));
    if (preg_match('/^[a-z_]{2,40}$/', $raison)) { $q['reason'] = $raison; }
    if ((int) ($G['produit'] ?? 0) > 0) { $q['product_id'] = (int) $G['produit']; }
    return $q;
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
 * Le suivi du jour de TF Buddy (`/panel/shops/{s}/production/tracking/workspace?date=`, ProductionController) : [suivi |
 * null, réponse, ce qui empêche d'y écrire | null]. On n'y écrit que le jour même, registre actif, journée ouverte
 * (shop-production-workspace.js : canExecute = readiness.state ACTIVE, date du jour, day_status open).
 */
function pdtSuiviLu(int $shop, string $date): array
{
    [$d, $r] = achLire('/panel/shops/' . $shop . '/production/tracking/workspace?date=' . $date, 40);
    $o = achObjet($d);
    if (!is_array($o) || !is_array($o['tracking'] ?? null)) { return [null, $r, null]; }
    $etat = strtoupper(pclTexte($o['readiness']['state'] ?? ''));
    $auj = pclTexte($o['tracking']['today'] ?? $o['plans']['today'] ?? '') ?: date('Y-m-d');
    $statut = strtolower(pclTexte($o['tracking']['day_status'] ?? $o['plans']['day_status'] ?? 'open'));
    $bloque = empty($o['readiness']['ledger_active']) && $etat !== 'ACTIVE' ? 'le registre de production de TF Buddy n’est pas actif dans ce magasin'
        : ($etat !== '' && $etat !== 'ACTIVE' ? 'le registre de production de TF Buddy n’est pas prêt (' . strtolower($etat) . ')'
        : ($date !== $auj ? 'on ne déclare que pour aujourd’hui' : ($statut !== 'open' ? 'la journée est clôturée dans TF Buddy' : null)));
    return [$o, $r, $bloque];
}

/** GET /dashboard/produits/perte-produits — ce qu'on peut déclarer perdu aujourd'hui : les produits comptés et leur stock. */
function ep_produits_perte_produits(int $shop): array
{
    $date = date('Y-m-d');
    [$o, $r, $bloque] = pdtSuiviLu($shop, $date);
    if ($o === null) { return achIllisible($r, 'le suivi du jour'); }
    $P = [];
    foreach ((array) ($o['tracking']['lines'] ?? []) as $l) {
        if (!is_array($l) || ($l['initialized'] ?? null) !== true || (int) ($l['id_product'] ?? 0) <= 0) { continue; }
        $P[] = ['id' => (int) $l['id_product'], 'nom' => pclTexte($l['name'] ?? '') ?: 'produit n° ' . (int) $l['id_product'], 'stock' => pdtNb($l['current_stock'] ?? null)];
    }
    usort($P, static fn ($a, $b) => strcoll(mb_strtolower($a['nom']), mb_strtolower($b['nom'])));
    return ['ok' => true, 'date' => $date, 'possible' => $bloque === null && $P !== [], 'pourquoi' => $bloque ?? ($P === [] ? 'aucun produit compté aujourd’hui' : null),
        'produits' => $P, 'raisons' => PDT_RAISONS_PERTE];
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
    if ($shop <= 0 || !in_array($type, ['tarifs', 'periode', 'periodes', 'pertes', 'pertes-detail', 'mouvements', 'allergenes', 'fiche', 'sous-recette'], true)) { $json(400, 'document inconnu'); }
    if (!class_exists('PanelApi') || !PanelApi::configured()) { $json(503, 'TF Buddy n’est pas configuré au cockpit'); }
    @set_time_limit(90);
    $auj = date('Y-m-d');
    $lang = in_array($_GET['lang'] ?? '', PDT_LANGUES, true) ? $_GET['lang'] : 'fr';
    // Ce que le cockpit ne compose pas est servi tel que TF Buddy le fait : le tableau des allergènes, la fiche technique
    // d'un produit, la liste des prix en italien ou en polonais (dmT ne parle que FR, NL, EN) ou « sans date » (la liste
    // générale du panel : TF Buddy ne filtre pas par jour).
    $tel = in_array($type, ['allergenes', 'fiche', 'sous-recette'], true) || ($type === 'tarifs' && (!in_array($lang, ['fr', 'nl', 'en'], true) || !empty($_GET['sansdate'])));
    if (!empty($_GET['original']) || $tel) { pdtDocumentOriginal($shop, $type, $lang, $auj, $json); }
    $m = dmMagasin($shop);
    switch ($type) {
        case 'tarifs': {
            $date = achDate($_GET['date'] ?? '') ?? $auj;
            $b2b = ($_GET['public'] ?? '') === 'b2b';
            $cats = pdtCatsDemandees((string) ($_GET['categories'] ?? ''));   // aucune : toutes
            [$d, $r] = achLire('/shops/' . $shop . '/products/available?include=portions,availability_periods&date=' . $date, 40);
            if ($d === null) { $json(!empty($r['refus']) ? 403 : 502, 'TF Buddy ne rend pas les produits du magasin.'); }
            $html = pdtDocTarifs(achListe($d), $m, $lang, $date, $b2b, $cats);
            $T = dmT($lang);
            dmSortie($html, (string) pdtNomFichier('tarifs', $m, ['lang' => $lang, 'date' => $date, 'b2b' => $b2b]), dmPied($m, $T[$b2b ? 'b2b' : 'listePrix'], $lang), $lang);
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
            dmSortie($html, (string) pdtNomFichier('periode', $m, ['nom' => $P['nom']]), dmPied($m, 'Période ' . $P['nom'], 'fr'), 'fr');
        }
        case 'periodes': {
            // Plusieurs périodes en un document (le PDF groupé du panel, AvailabilityPeriodRepository : un POST que le
            // cockpit ne sait pas lire en fichier) : composé ici, une période après l'autre.
            $ids = array_values(array_unique(array_filter(array_map('intval', explode(',', (string) ($_GET['ids'] ?? ''))), static fn ($x) => $x > 0)));
            if ($ids === [] || count($ids) > 40) { $json(400, 'choisissez de une à quarante périodes'); }
            $D = achParallele(['p' => '/product-availability-periods', 'a' => '/shops/' . $shop . '/products/available?include=portions,availability_periods'], 40);
            if ($D['p'] === null) { $json(502, 'TF Buddy ne rend pas les périodes de vente.'); }
            $corps = ''; $noms = [];
            foreach (achListe($D['p']) as $x) {
                $id = (int) ($x['id'] ?? 0);
                if (!in_array($id, $ids, true)) { continue; }
                $P = pdtPeriode($x, $auj); $noms[] = $P['nom'];
                $corps .= dmTitre($P['nom']) . pdtCorpsPeriode($P, array_values(array_filter(achListe($D['a']), static function ($p) use ($id) {
                    foreach ((array) ($p['availability_periods'] ?? []) as $y) { if (is_array($y) && (int) ($y['id'] ?? 0) === $id) { return true; } }
                    return false;
                })), false);
            }
            if ($noms === []) { $json(404, 'ces périodes n’existent pas'); }
            $corps .= dmNote('Les périodes se règlent au réseau ; un produit se vend tant qu’une de ses périodes est en cours.');
            $html = dmDoc(['type' => 'Périodes de vente', 'refs' => count($noms) . ' périodes · ' . dmCourt($m), 'corps' => $corps, 'pied' => dmPied($m, 'Périodes de vente', 'fr'), 'titre' => 'Périodes de vente']);
            dmSortie($html, dmFichier('Periodes', dmCourt($m), $auj), dmPied($m, 'Périodes de vente', 'fr'), 'fr');
        }
        case 'mouvements': {
            [$du, $au] = pdtDuAu($_GET['du'] ?? null, $_GET['au'] ?? null, $auj);
            $L = []; $curseur = null;
            $F = pdtFiltresMvt($_GET, $du, $au);
            for ($i = 0; $i < 25; $i++) {
                $q = $F + ['limit' => 200] + ($curseur ? ['cursor' => $curseur] : []);
                [$d, $r] = achLire('/panel/shops/' . $shop . '/inventory/movements?' . http_build_query($q), 30);
                $o = achObjet($d);
                if ($o === null && $d === null) { if ($i === 0) { $json(!empty($r['refus']) ? 403 : 502, 'TF Buddy ne rend pas les mouvements de stock.'); } break; }
                foreach (array_filter((array) (($o ?? [])['items'] ?? achListe($d)), 'is_array') as $x) { $L[] = pdtMouvement($x); }
                $curseur = pclTexte((string) (($o ?? [])['next_cursor'] ?? '')) ?: null;
                if ($curseur === null) { break; }
            }
            dmCsv((string) pdtNomFichier('mouvements', $m, ['du' => $du, 'au' => $au]), ['Date', 'Heure', 'Produit', 'Code', 'Mouvement', 'Quantité', 'Entrée historique', 'Stock avant', 'Stock après', 'Raison', 'Qui', 'Origine', 'Document', 'Commentaire'],
                array_map(static fn ($x) => [dmDate(substr($x['quand'], 0, 10)), substr($x['quand'], 11, 5), $x['produit'], $x['code'], $x['type'], $x['q'], $x['historique'] ? 'oui' : '',
                    $x['avant'], $x['apres'], $x['raison'], $x['qui'], $x['source'], $x['document'], $x['commentaire']], $L));
        }
        default: {
            [$du, $au] = pdtDuAu($_GET['du'] ?? null, $_GET['au'] ?? null, $auj);
            [$d, $r] = achLire('/shops/' . $shop . '/products/waste?date_from=' . $du . '&date_to=' . $au, 40);
            if (!is_array($d)) { $json(!empty($r['refus']) ? 403 : 502, 'TF Buddy ne rend pas les pertes.'); }
            $W = pdtPertes($d);   // les chiffres seuls : la fiche du magasin que TF Buddy joint ne sort pas
            $detail = $type === 'pertes-detail';
            $html = pdtDocPertes($W, $m, $du, $au, $detail);
            dmSortie($html, (string) pdtNomFichier($type, $m, ['du' => $du, 'au' => $au]), dmPied($m, 'Pertes du ' . dmDate($du) . ' au ' . dmDate($au), 'fr'), 'fr');
        }
    }
}

/**
 * Le nom de fichier d'un document des Produits : celui du composé, et celui de l'original de TF Buddy servi à sa place
 * (décision 12 de l'audit complet, 05/12/2026, Sam : « retire TF Buddy des noms de fichier » : le même nom, sans
 * suffixe). `$o` : lang, date (null : la liste générale), b2b ; nom (la période) ; du, au. null : un document que le
 * cockpit ne compose pas (la liste des prix en italien, en polonais ou sans date) ; il garde le nom de son original.
 * Fonction pure.
 */
function pdtNomFichier(string $type, array $m, array $o): ?string
{
    $court = dmCourt($m);
    switch ($type) {
        case 'tarifs':
            $lang = (string) ($o['lang'] ?? 'fr');
            if (!in_array($lang, ['fr', 'nl', 'en'], true) || empty($o['date'])) { return null; }
            return dmFichier(dmT($lang)[!empty($o['b2b']) ? 'b2b' : 'listePrix'], $court, (string) $o['date'], strtoupper($lang));
        case 'periode':
            return dmFichier('Periode', (string) ($o['nom'] ?? ''), $court);
        case 'pertes':
        case 'pertes-detail':
            return dmFichier($type === 'pertes-detail' ? 'Pertes-detail' : 'Pertes', $court, (string) ($o['du'] ?? ''), (string) ($o['au'] ?? ''));
        case 'mouvements':
            return dmFichier('Mouvements-de-stock', $court, (string) ($o['du'] ?? ''), (string) ($o['au'] ?? ''));
        default:
            return null;
    }
}

/**
 * Le nom d'une période de vente pour le fichier de son original : lu dans la liste du réseau, avec le compte du magasin
 * d'abord (achLire) ; son numéro si la liste ne répond pas ou ne la porte pas (l'original part quand même).
 */
function pdtNomPeriode(int $id, string $auj): string
{
    [$d] = achLire('/product-availability-periods', 20);
    foreach (achListe($d) as $x) { if (is_array($x) && (int) ($x['id'] ?? 0) === $id) { return pdtPeriode($x, $auj)['nom']; } }
    return (string) $id;
}

/**
 * L'original de TF Buddy (PDF ou CSV), tel quel. Puis exit. Un original qui a son composé part sous le nom du composé
 * (pdtNomFichier, décision 12) ; les autres gardent le leur (allergènes, fiches, liste des prix IT, PL ou générale).
 */
function pdtDocumentOriginal(int $shop, string $type, string $lang, string $auj, callable $json): void
{
    switch ($type) {
        case 'allergenes':
            dmOriginal('/products/allergens/document', 'Allergenes');
        case 'fiche':
            $id = (int) ($_GET['id'] ?? 0);
            if ($id <= 0) { $json(400, 'produit manquant'); }
            dmOriginal('/products/' . $id . '/technical-sheet', 'Fiche-technique_' . $id);
        case 'sous-recette':
            // La fiche technique d'une sous-recette (lot 4 ; SubRecipeController : `/subrecipes/{id}/technical-sheet`).
            $id = (int) ($_GET['id'] ?? 0);
            if ($id <= 0) { $json(400, 'sous-recette manquante'); }
            dmOriginal('/subrecipes/' . $id . '/technical-sheet', 'Fiche-technique_sous-recette_' . $id);
        case 'tarifs':
            $date = empty($_GET['sansdate']) ? (achDate($_GET['date'] ?? '') ?? $auj) : null;
            $cats = pdtCatsListePrix($shop, pdtCatsDemandees((string) ($_GET['categories'] ?? '')), $date);
            if ($cats === []) { $json(502, 'TF Buddy ne donne pas les catégories des produits : la liste des prix ne se demande pas sans elles.'); }
            $b2b = ($_GET['public'] ?? '') === 'b2b';
            $nom = pdtNomFichier('tarifs', [], ['lang' => $lang, 'date' => $date]) === null ? 'Tarifs_' . ($date ?? 'general') . '_' . strtoupper($lang)
                : (string) pdtNomFichier('tarifs', dmMagasin($shop), ['lang' => $lang, 'date' => $date, 'b2b' => $b2b]);
            dmOriginal('/shops/' . $shop . '/products/price-list/document?' . pdtRequeteListePrix($lang, $date, $b2b, $cats), $nom);
        case 'periodes':
            $json(400, 'le PDF de plusieurs périodes n’est que composé ici');
        case 'periode':
            $id = (int) ($_GET['id'] ?? 0);
            if ($id <= 0) { $json(400, 'période manquante'); }
            dmOriginal('/shops/' . $shop . '/product-availability-periods/' . $id . '/products/document', (string) pdtNomFichier('periode', dmMagasin($shop), ['nom' => pdtNomPeriode($id, $auj)]));
        case 'mouvements':
            [$du, $au] = pdtDuAu($_GET['du'] ?? null, $_GET['au'] ?? null, $auj);
            [$code, $raw] = achBinaire('/panel/shops/' . $shop . '/inventory/movements/export?' . http_build_query(pdtFiltresMvt($_GET, $du, $au)));
            if ($code !== 200 || !is_string($raw) || $raw === '') { $json($code === 404 ? 404 : 502, 'TF Buddy ne rend pas ce document (HTTP ' . $code . ').'); }
            dmCsvSortie($raw, (string) pdtNomFichier('mouvements', dmMagasin($shop), ['du' => $du, 'au' => $au]));
        default:
            [$du, $au] = pdtDuAu($_GET['du'] ?? null, $_GET['au'] ?? null, $auj);
            dmOriginal('/shops/' . $shop . '/products/waste-evidence/' . ($type === 'pertes' ? 'general' : 'full') . '/pdf?date_from=' . $du . '&date_to=' . $au,
                (string) pdtNomFichier($type === 'pertes-detail' ? 'pertes-detail' : 'pertes', dmMagasin($shop), ['du' => $du, 'au' => $au]));
    }
}

/** Les numéros de catégories demandés (`categories=1,2,3`), sans doublon ; [] : aucun. Fonction pure. */
function pdtCatsDemandees(string $brut): array
{
    return array_values(array_unique(array_filter(array_map('intval', explode(',', $brut)), static fn ($x) => $x > 0)));
}

/**
 * Les catégories de la liste des prix de TF Buddy (04/12/2026, audit fonctionnel, part 5, bloquant 1) : TF Buddy rend 404
 * à `category_ids=` vide (vu en ligne : magasins 2, 3, 4, en FR, NL, IT, PL et sans date), et le panel envoie toujours
 * les numéros cochés. Les cochées ; aucune (un écran d'avant, un appel sans elles) : toutes celles du panel
 * (`/product-categories/used`), sinon celles des produits en vente à la date. [] si TF Buddy ne donne ni les unes ni les autres.
 */
function pdtCatsListePrix(int $shop, array $cats, ?string $date): array
{
    if ($cats !== []) { return $cats; }
    [$d] = achLire('/product-categories/used', 25);
    $cats = array_map(static fn ($c) => $c['id'], pdtCategoriesListe(achListe($d)));
    if ($cats !== []) { return $cats; }
    [$d] = achLire('/shops/' . $shop . '/products/available' . ($date !== null ? '?date=' . $date : ''), 40);
    return pdtCatsDemandees(implode(',', array_map(static fn ($p) => is_array($p) ? (string) (int) ($p['id_category'] ?? 0) : '0', achListe($d))));
}

/** La requête de ProductRepository::getPriceList : lang_code, date (absente : la liste générale), type b2b|shop, category_ids. Fonction pure. */
function pdtRequeteListePrix(string $lang, ?string $date, bool $b2b, array $cats): string
{
    return http_build_query(['lang_code' => $lang] + ($date !== null ? ['date' => $date] : []) + ['type' => $b2b ? 'b2b' : 'shop', 'category_ids' => implode(',', $cats)]);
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
        // Le prix entier d'abord, comme l'original de TF Buddy (« Quiche Lorraine 24,90 € »), puis les portions. Jusqu'au
        // 04/12/2026 il n'était écrit que sans portion : 39 à 41 produits par magasin n'avaient que leurs 1/2 et 1/4.
        if (($prix ?? 0) > 0) { $lignes[] = ['', $prix]; }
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
    // La note dit aussi ce que l'original écrit en tête de chaque page (« Liste de prix valide au … susceptibles de changer
    // sans préavis ») et que la liste ne prend que les produits en vente ce jour-là : l'original en a quelques-uns de plus
    // (1, 10 et 14 aux magasins 2, 3, 4 le 03/12/2026), qu'aucune route de TF Buddy ne donne (part 5, différents 4 et 7).
    $X = PDT_MENTIONS_TARIFS[$lang] ?? PDT_MENTIONS_TARIFS['fr'];
    $corps = dmParties(dmEmetteur($m, $lang), '')
        . dmRefs([[$T['valable'], dmDate($date)], [$T['magasin'], dmCourt($m)], [$T['nProduits'], (string) $n]])
        . dmTable($cols, $L, $T['aucun'])
        . dmNote(($b2b ? $T['tvaComprise'] . ' ' . $T['puHt'] . ' = ' . $T['pu'] . ' / (1 + ' . $T['tva'] . ').' : $T['tvaComprise'])
            . ' ' . str_replace('{d}', dmDate($date), $X['enVente'] . ' ' . $X['valide']));
    return dmDoc(['lang' => $lang, 'type' => $T[$b2b ? 'b2b' : 'listePrix'], 'refs' => dmCourt($m) . ' · ' . dmDate($date), 'corps' => $corps,
        'pied' => dmPied($m, $T[$b2b ? 'b2b' : 'listePrix'], $lang), 'titre' => $T['listePrix'] . ' ' . dmCourt($m)]);
}

/** Une période : quand elle vend, et les produits du magasin qu'elle ouvre, avec leur prix. */
function pdtDocPeriode(array $P, array $brut, array $m): string
{
    $corps = pdtCorpsPeriode($P, $brut, true);
    return dmDoc(['type' => 'Période de vente', 'refs' => $P['nom'] . ' · ' . dmCourt($m), 'corps' => $corps, 'pied' => dmPied($m, 'Période ' . $P['nom'], 'fr'), 'titre' => 'Période ' . $P['nom']]);
}

/** Le corps d'une période (seule, avec sa note ; ou l'une d'un document groupé). */
function pdtCorpsPeriode(array $P, array $brut, bool $note): string
{
    $quand = $P['toujours'] ? 'toute l’année' : ($P['recurrente'] ? 'chaque année, du ' . substr((string) $P['du'], 3, 2) . '/' . substr((string) $P['du'], 0, 2) . ' au ' . substr((string) $P['au'], 3, 2) . '/' . substr((string) $P['au'], 0, 2)
        : 'du ' . dmDate($P['du']) . ' au ' . dmDate($P['au']));
    // Seuls les produits qui ont un prix, comme l'original de TF Buddy (audit fonctionnel du 04/12/2026, part 5, confort 3 :
    // la période 8 du magasin 3 avait 21 lignes, dont 6 « sans prix », pour 15 à l'original). Un prix manquant se voit
    // dans Tarifs (filtre « Sans prix ») et dans En caisse.
    $G = []; $n = 0;
    foreach ($brut as $p) {
        $prix = pdtNb($p['portion_price_gross'] ?? $p['portion_price'] ?? null);
        $por = array_values(array_filter((array) ($p['portions'] ?? []), static fn ($o) => is_array($o) && (!isset($o['is_active']) || (int) $o['is_active']) && (pdtNb($o['shop_price_gross'] ?? $o['shop_price'] ?? null) ?? 0) > 0));
        // Le prix entier d'abord, puis les portions, comme la liste des prix (pdtDocTarifs). L'original de TF Buddy ne donne
        // que le prix entier (« Quiche Lorraine 24,90 € », période 14 du magasin 3, vu en GET le 04/12/2026) ; jusque-là, un
        // produit à portions n'avait ici que ses 1/2 et 1/4.
        $montants = ($prix ?? 0) > 0 ? [dmEur($prix)] : [];
        foreach ($por as $o) { $montants[] = (pclTexte($o['label'] ?? '') ?: 'portion') . ' ' . dmEur((float) pdtNb($o['shop_price_gross'] ?? $o['shop_price'] ?? null)); }
        $txt = implode(' · ', $montants);
        if ($txt === '') { continue; }
        $G[pclTexte($p['category_name'] ?? '') ?: '—'][] = [['t' => pclTexte($p['name'] ?? ''), 'b' => true], $txt];
        $n++;
    }
    ksort($G, SORT_LOCALE_STRING);
    $L = [];
    foreach ($G as $c => $l) { usort($l, static fn ($a, $b) => strcoll($a[0]['t'], $b[0]['t'])); $L[] = ['groupe' => $c]; array_push($L, ...$l); }
    return ($P['description'] ? '<p style="margin:0 0 14px">' . dmE($P['description']) . '</p>' : '')
        . dmRefs([['Quand', $quand], ['Aujourd’hui', !$P['active'] ? 'inactive' : ($P['enCours'] ? 'en cours' : 'pas en cours')], ['Webshop', $P['webshop'] ? 'oui' : 'non'], ['Produits du magasin', (string) $n]])
        . dmTable([['Produit', ''], ['Prix TTC', 'num', 70]], $L, 'Aucun produit du magasin avec un prix dans cette période.')
        . ($note ? dmNote('Les périodes se règlent au réseau ; un produit se vend tant qu’une de ses périodes est en cours.') : '');
}

/**
 * Les pertes : la synthèse (le résumé, les catégories, les produits qui coûtent le plus) ou le détail (les cinq produits les
 * plus jetés, puis tous les produits). Audit fonctionnel du 04/12/2026, part 5 : sous « Part du chiffre d'affaires », TF
 * Buddy donne le coût de production jeté sur le chiffre d'affaires net (`pct_window_ca_over_recipe`), total et par
 * catégorie ; le composé donnait les ventes perdues sur le CA, et la part des pertes par catégorie. Les deux rapports sont
 * dits sous leur nom, avec le chiffre d'affaires net (différent 2) ; le détail a le « Top 5 » de TF Buddy (différent 3).
 */
function pdtDocPertes(array $W, array $m, string $du, string $au, bool $detail): string
{
    $S = $W['resume'];
    $pc = static fn (?float $v) => $v !== null ? dmPct($v, 2) : '';
    $tu = dmTuiles([['Chiffre d’affaires net', $S['ca'] > 0 ? dmEur($S['ca']) : ''], ['Produits jetés', dmQ($S['jetes'])], ['Raison la plus fréquente', (string) ($S['raison'] ?? '')]])
        . dmTuiles([['Ventes perdues HT', dmEur($S['valeur']), 'ko'], ['Ventes perdues / CA', $pc($S['pctCa']), $S['pctCa'] > 5 ? 'ko' : null],
            ['Coût de production', dmEur($S['cout'])], ['Coût de production / CA', $pc($S['pctRecette'] ?? null)]]);
    $pct = static fn ($p) => ['t' => dmPct($p['pct']), 'c' => $p['pct'] > 5 ? 'ko' : ($p['pct'] > 2 ? 'att' : null)];
    if ($detail) {
        $L = [];
        foreach ($W['categories'] as $c) {
            $L[] = ['groupe' => $c['nom'], 'droite' => [dmQ($c['jetes']), '', '', dmEur($c['valeur']), $c['cout'] > 0 ? dmEur($c['cout']) : '—', '']];
            foreach ($c['produits'] as $p) { $L[] = [$p['nom'], dmQ($p['jetes']), dmQ($p['vendus']), $pct($p), dmEur($p['valeur']), $p['cout'] ? dmEur($p['cout']) : '—', (string) ($p['raison'] ?? '—')]; }
        }
        $L[] = ['total' => ['Total', dmQ($S['jetes']), '', '', dmEur($S['valeur']), dmEur($S['cout']), '']];
        $top = (array) ($W['top'] ?? []);
        $corps = $tu . ($top !== [] ? dmTitre('Les cinq produits les plus jetés') . dmTable([['Produit', ''], ['Jetés', 'num', 22]],
                array_map(static fn ($x) => [['t' => $x['nom'], 's' => (string) ($x['categorie'] ?? '')], dmQ($x['jetes'])], $top)) . dmTitre('Tous les produits') : '')
            . dmTable([['Produit', ''], ['Jetés', 'num', 14], ['Vendus', 'num', 16], ['Jetés / vendus', 'num', 22], ['Ventes perdues HT', 'num', 28], ['Coût de production', 'num', 24], ['Raison', '', 28]], $L, 'Aucune perte sur cette période.');
    } else {
        $C = array_map(static fn ($c) => [['t' => $c['nom'], 'b' => true], dmQ($c['jetes']), dmEur($c['valeur']), $c['cout'] > 0 ? dmEur($c['cout']) : '—', $c['pctRecette'] !== null ? dmPct($c['pctRecette'], 2) : '—'], $W['categories']);
        $C[] = ['total' => ['Total', dmQ($S['jetes']), dmEur($S['valeur']), dmEur($S['cout']), $pc($S['pctRecette'] ?? null) ?: '—']];
        $P = [];
        foreach ($W['categories'] as $c) { foreach ($c['produits'] as $p) { $P[] = $p + ['cat' => $c['nom']]; } }
        usort($P, static fn ($a, $b) => $b['valeur'] <=> $a['valeur']);
        $corps = $tu . dmTitre('Par catégorie') . dmTable([['Catégorie', ''], ['Jetés', 'num', 18], ['Ventes perdues HT', 'num', 32], ['Coût de production', 'num', 30], ['Coût / CA', 'num', 20]], $C, 'Aucune perte sur cette période.')
            . ($P !== [] ? dmTitre('Les quinze produits qui coûtent le plus') . dmTable([['Produit', ''], ['Jetés', 'num', 14], ['Vendus', 'num', 16], ['Jetés / vendus', 'num', 22], ['Ventes perdues HT', 'num', 28], ['Raison', '', 28]],
                array_map(static fn ($p) => [['t' => $p['nom'], 's' => $p['cat']], dmQ($p['jetes']), dmQ($p['vendus']), $pct($p), dmEur($p['valeur']), (string) ($p['raison'] ?? '—')], array_slice($P, 0, 15))) : '');
    }
    $corps .= dmNote('Ventes perdues : le prix de vente HT des produits jetés. Coût de production : le coût brut de leurs recettes ; sur le chiffre d’affaires net, c’est la « part du chiffre d’affaires » de TF Buddy. Jetés / vendus : en ocre au-dessus de 2 %, en bordeaux au-dessus de 5 %. Chiffres de TF Buddy.'
        . ($detail ? ' Les incidents un à un (qui, quand, pourquoi), les raisons, les employés et les heures : dans l’original TF Buddy.' : ''));
    return dmDoc(['type' => $detail ? 'Pertes · détail' : 'Pertes', 'refs' => dmCourt($m) . ' · du ' . dmDate($du) . ' au ' . dmDate($au), 'corps' => $corps,
        'pied' => dmPied($m, 'Pertes du ' . dmDate($du) . ' au ' . dmDate($au), 'fr'), 'titre' => 'Pertes ' . dmCourt($m)]);
}

/* ── Les écritures ──────────────────────────────────────────────────────────────────────────────────────────────── */

/** Un refus de TF Buddy sur une écriture des Produits (ses refus nommés, puis le conflit de stock), dit au magasin. */
function pdtEchec(array $r, string $quoi): array { return tfaEchec($r, $quoi, PDT_ERREURS, PDT_ERREURS['STOCK_CONFLICT'] . '.'); }

/**
 * Une écriture avec le compte TF Buddy du magasin seul, et le bon (btqBonMagasin : TF Buddy ne compare pas le magasin au
 * jeton) ; jamais celui du cockpit à sa place. → [ok, réponse, refus à rendre | null]. Sans réponse (délai) : l'issue est
 * incertaine, elle n'est jamais rejouée et l'écran le dit (« relisez »).
 */
function pdtEcrireMagasin(int $shop, string $quoi, string $methode, string $chemin, array $corps, int $timeout = 40): array
{
    if (($x = btqBonMagasin($shop, $quoi)) !== null) { return [false, null, $x]; }
    $r = tfaMagasin($methode, $chemin, $corps, $timeout);
    if ($r === null) { return [false, null, btqSansMagasin($quoi)]; }
    if ((int) $r['code'] === 0) { return [false, $r, pdtIncertain($quoi)]; }
    return [tfaOk($r), $r + ['refus' => pclRefus((int) $r['code'], $r['corps'] ?? null)], null];
}

/** Une écriture restée sans réponse : peut-être passée, jamais rejouée ; l'écran relit. */
function pdtIncertain(string $quoi): array
{
    http_response_code(504);
    return ['ok' => false, 'incertain' => true, 'relire' => true, 'error' => 'TF Buddy n’a pas répondu : issue incertaine pour ' . $quoi . '. Relisez avant de recommencer, rien n’est renvoyé.'];
}

/**
 * Le nombre compté d'un produit, écrit dans le stock de TF Buddy : l'unique écrivain du stock, pour l'écran Produits › Stock
 * et pour la caméra du comptoir (panel/src/comptoir_camera.php, 28/12/2026). `$b` : compte, confirme, cle, attendu,
 * attenduInit, attenduMouvement.
 */
function pdtCompterStock(int $shop, int $id, array $b): array
{
    $mal = static function (string $m): array { http_response_code(400); return ['error' => $m]; };
    if ($id <= 0) { return $mal('produit manquant'); }
    $t = str_replace(',', '.', trim(is_scalar($b['compte'] ?? null) ? (string) $b['compte'] : ''));
    // StockService::save : `^\d{1,8}(?:\.\d{1,4})?$` (une pièce entamée se compte : 12,25).
    if (!preg_match('/^\d{1,8}(?:\.\d{1,4})?$/', $t)) { return $mal('le nombre compté : 0 ou plus, au plus quatre décimales'); }
    $t = pdtEnvoi((float) $t);
    if (empty($b['confirme'])) { return $mal('confirmez que c’est le nombre compté, pas un ajout'); }
    $cle = (string) ($b['cle'] ?? '');
    if (!preg_match('/^[a-zA-Z0-9_-]{16,100}$/', $cle)) { return $mal('clé de comptage manquante'); }
    if (($x = btqBonMagasin($shop, 'le comptage du stock')) !== null) { return $x; }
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
    [$ok, $r, $x] = pdtEcrireMagasin($shop, 'le comptage du stock', 'POST', '/panel/shops/' . $shop . '/inventory/' . $id, $corps, 30);
    if ($x !== null) { return $x; }
    if (!$ok) { return pdtEchec($r, 'ce comptage'); }
    $c = is_array($r['corps'] ?? null) ? (achObjet($r['corps']) ?? []) : [];
    tfaJournal('produits', $shop, 'stock de ' . $s['nom'] . ' compté : ' . $t . ' (avant ' . ($s['stock'] === null ? '—' : $s['stock']) . ')');
    return ['ok' => true, 'id' => $id, 'nom' => $s['nom'], 'stock' => pdtNb($c['in_stock'] ?? null) ?? (float) $t, 'avant' => $s['stock']];
}

/** POST /dashboard/produits/{action}. */
function wr_produits(string $action): array
{
    $b = body();
    $shop = achShop($b);
    if ($shop <= 0) { return achMauvaisShop(); }
    $mal = static function (string $m): array { http_response_code(400); return ['error' => $m]; };
    @set_time_limit(60);
    $id = (int) ($b['id'] ?? 0);
    switch ($action) {
        // Le prix d'un produit ou d'une portion : l'unique écrivain du prix (pxpEcrire, panel/src/prix_produit.php ; audit des
        // doublons, doublon 4) — l'arrondi aux 5 centimes, le maximum du réseau, l'aperçu, le compte du magasin, la trace.
        case 'prix':
        case 'portion': {
            $produit = $action === 'portion' ? (int) ($b['produit'] ?? 0) : $id;
            if ($id <= 0 || $produit <= 0) { return $mal($action === 'portion' ? 'portion manquante' : 'produit manquant'); }
            [$prix, $err] = pxpPrixTape($b['prix'] ?? '');
            if ($err !== null) { return $mal($err); }
            return pxpEcrire($shop, $produit, $action === 'portion' ? $id : null, $prix, null, !empty($b['apercu']), 'tarifs', pxpAPerte($b));
        }
        // Déclarer une perte (le bloquant de l'audit du 04/12/2026 : la page Pertes ne faisait que lire) : la ligne du rebut
        // du registre de production de TF Buddy (`/panel/shops/{s}/production/waste`, ProductionService 'waste'), avec la
        // révision du jour et le stock relus ici, jamais ceux du navigateur.
        case 'perte': {
            if ($id <= 0) { return $mal('produit manquant'); }
            $t = str_replace(',', '.', trim(is_scalar($b['quantite'] ?? null) ? (string) $b['quantite'] : ''));
            if (!preg_match('/^(?:0|[1-9]\d{0,7})(?:\.\d{1,4})?$/', $t) || (float) $t <= 0) { return $mal('la quantité jetée : plus que 0, au plus quatre décimales'); }
            $raison = (string) ($b['raison'] ?? '');
            if (!isset(PDT_RAISONS_PERTE[$raison])) { return $mal('choisissez la raison'); }
            $com = achTxt($b['commentaire'] ?? '', 500);
            if ($raison === 'other_waste' && $com === '') { return $mal('« autre » : dites pourquoi'); }
            $cle = (string) ($b['cle'] ?? '');
            if (!preg_match('/^[A-Za-z0-9._:-]{16,80}$/', $cle)) { return $mal('clé d’opération manquante'); }
            if (($x = btqBonMagasin($shop, 'la déclaration d’une perte')) !== null) { return $x; }
            $date = date('Y-m-d');
            [$o, $r, $bloque] = pdtSuiviLu($shop, $date);
            if ($o === null) { return achEchec($r, 'la lecture du suivi du jour'); }
            if ($bloque !== null) { http_response_code(409); return ['error' => 'Pas de perte déclarée : ' . $bloque . '.']; }
            $rev = $o['tracking']['day_revision'] ?? null;
            if (!is_int($rev)) { return achEchec(['code' => 502, 'corps' => null, 'refus' => false], 'la lecture du suivi du jour'); }
            $l = null;
            foreach ((array) ($o['tracking']['lines'] ?? []) as $x) { if (is_array($x) && (int) ($x['id_product'] ?? 0) === $id) { $l = $x; } }
            if ($l === null) { return caiPasAMoi('Ce produit n’est pas dans le suivi du jour de ce magasin.'); }
            if (($l['initialized'] ?? null) !== true || !is_numeric($l['current_stock'] ?? null)) { http_response_code(409); return ['error' => 'Le stock de ce produit n’a pas encore été compté : comptez-le d’abord (Stock).', 'relire' => true]; }
            if ((float) $t > (float) $l['current_stock'] + 0.00005) { return $mal('au plus ' . pdtEnvoi((float) $l['current_stock']) . ' : le stock lu'); }
            $nom = pclTexte($l['name'] ?? '') ?: 'produit n° ' . $id;
            $corps = ['request_id' => $cle, 'date' => $date, 'expected_day_revision' => $rev, 'comment' => $com !== '' ? $com : null,
                'lines' => [['id_product' => $id, 'quantity' => pdtEnvoi((float) $t), 'reason' => $raison, 'expected_stock' => pdtEnvoi((float) $l['current_stock']),
                    'expected_last_movement_id' => isset($l['last_movement_id']) ? (string) $l['last_movement_id'] : null]]];
            [$ok, $r, $x] = pdtEcrireMagasin($shop, 'la déclaration d’une perte', 'POST', '/panel/shops/' . $shop . '/production/waste', $corps, 40);
            if ($x !== null) { return $x; }
            if (!$ok) { return pdtEchec($r, 'cette perte'); }
            $c = achObjet($r['corps'] ?? null) ?? [];
            tfaJournal('produits', $shop, 'perte déclarée : ' . pdtEnvoi((float) $t) . ' × ' . $nom . ' (' . PDT_RAISONS_PERTE[$raison] . ')');
            return ['ok' => true, 'id' => $id, 'nom' => $nom, 'quantite' => (float) $t, 'raison' => PDT_RAISONS[$raison] ?? $raison, 'document' => pclTexte((string) ($c['id_document'] ?? '')) ?: null];
        }
        // Recalculer les coûts des recettes du magasin (lot 4 ; le bouton du panel, `POST /shops/{s}/recipes/recalculate`,
        // sans corps) : après un changement de tarif d'une matière, les coûts et les marges de Tarifs suivent.
        case 'recalculer': {
            if (empty($b['confirme'])) { return $mal('confirmez le recalcul des coûts'); }
            [$ok, $r, $x] = pdtEcrireMagasin($shop, 'le recalcul des coûts', 'POST', '/shops/' . $shop . '/recipes/recalculate', [], 120);
            if ($x !== null) { return $x; }
            if (!$ok) { return pdtEchec($r, 'le recalcul des coûts'); }
            $c = achObjet($r['corps'] ?? null) ?? [];
            $n = null;
            foreach (['recalculated', 'updated', 'count', 'recipes'] as $k) { if (is_numeric($c[$k] ?? null)) { $n = (int) $c[$k]; break; } }
            tfaJournal('produits', $shop, 'coûts des recettes recalculés' . ($n !== null ? ' (' . $n . ')' : ''));
            return ['ok' => true, 'n' => $n];
        }
        case 'stock': return pdtCompterStock($shop, $id, $b);
    }
    http_response_code(404);
    return ['error' => 'action inconnue'];
}

function pdtRoute(string $method, string $path): ?array
{
    if (!str_starts_with($path, '/dashboard/produits/')) { return null; }
    if ($method === 'GET' && preg_match('#^/dashboard/produits/(tarifs|cout|fiche|fiche-technique|caisse|caisse-detail|periodes|stock|mouvements|pertes|perte-produits)$#', $path, $m)) {
        $shop = achShop();
        if ($shop <= 0) { return achMauvaisShop(); }
        return match ($m[1]) {
            'tarifs' => ep_produits_tarifs($shop), 'cout' => ep_produits_cout($shop), 'fiche' => ep_produits_fiche($shop), 'fiche-technique' => ep_produits_fiche_technique($shop), 'caisse' => ep_produits_caisse($shop),
            'caisse-detail' => ep_produits_caisse_detail($shop), 'periodes' => ep_produits_periodes($shop), 'stock' => ep_produits_stock($shop),
            'mouvements' => ep_produits_mouvements($shop), 'pertes' => ep_produits_pertes($shop), 'perte-produits' => ep_produits_perte_produits($shop),
        };
    }
    if ($method === 'POST' && preg_match('#^/dashboard/produits/(prix|portion|stock|perte|recalculer)$#', $path, $m)) { return wr_produits($m[1]); }
    http_response_code(404);
    return ['error' => 'route inconnue'];
}
