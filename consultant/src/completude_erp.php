<?php
declare(strict_types=1);

/**
 * COMPLÉTUDE ERP › LES JAUGES (29/11/2026 ; maquette consultant/docs/maquettes/completude-erp/). Sam : « faire une section
 * spécifique avec les jauges pour cette page, la page avec les recettes et food cost et autre si nécessaire (pour voir si
 * tout est bien complet dans l'ERP), de type catégories, section, food cost… » ; « oui oui » au déplacement de Recettes à
 * corriger et Paramétrage produits dans la section, et aux formules écartées ; « tout est api tf buddy ».
 *
 *   GET /produits/completude[?rafraichir=1] — huit jauges, chacune pondérée par les ventes des 8 dernières semaines du
 *       réseau (cseVentes : /shops/{id}/statistics/sales/product-category-groups), avec ce qui manque le plus et l'écran où
 *       le compléter. Les catégories : /product-categories ; les fiches des produits : /shops/{id}/products/available (au
 *       plus 500 par magasin : un produit dont la fiche n'est pas lue n'est ni complet ni manquant dans les jauges de la
 *       fiche, `fichesLues` le dit). Les formules (groupe « Bundle & Promotion » : Lunch, Menu, paniers anti-gaspi…) sont
 *       écartées : ce ne sont pas des produits fabriqués. Tout par l'API, aucune lecture de la base. Gardé une heure.
 */

const CPL_GARDE = 3600;
const CPL_FORMULES = ['Bundle & Promotion'];   // les groupes de catégories des formules, écartés des jauges
const CPL_TOP = 3;                             // ce qui manque le plus, par jauge

/** Les jauges : clé => [titre, groupe, écran où compléter, ce que mesure le manque, sur la fiche du produit ?]. */
const CPL_JAUGES = [
    'zone' => ['Catégorie → section', 'Le planning par section', 'catSections', 'de ventes dans une catégorie sans zone', false],
    'secteur' => ['Produit → secteur', 'Le planning par section', 'paramProduits', 'de ventes de produits sans secteur', false],
    'recette' => ['Recette liée', 'Le food cost', 'paramProduits', 'de ventes de produits sans recette', true],
    'cout' => ['Coût complet', 'Le food cost', 'verifRecettes', 'de ventes au coût incomplet', false],
    'plausible' => ['Coût plausible', 'Le food cost', 'verifRecettes', 'de ventes dont le coût dépasse le prix', false],
    'reels' => ['Coût sur achats réels', 'Le food cost', 'verifMatieres', 'de ventes au coût de prix de référence', false],
    'allergenes' => ['Allergènes', 'La vente et l’étiquette', 'paramProduits', 'de ventes de produits sans allergènes', true],
    'marge' => ['Marge attendue', 'La vente et l’étiquette', 'paramProduits', 'de ventes de produits sans marge attendue', true],
];

/** Une valeur de fiche est-elle renseignée (ni vide, ni zéro) ? */
function cplRempli(mixed $v): bool
{
    if ($v === null || $v === false) { return false; }
    if (is_numeric($v)) { return (float) $v != 0.0; }
    return trim((string) $v) !== '';
}

/**
 * Le calcul (pur) : pour chaque jauge, la part des ventes complète, les euros qui manquent, et ce qui manque le plus.
 * @param list<array> $lignes   les ventes par produit (cseVentes)
 * @param list<array> $cats     /product-categories
 * @param array<int, array> $fiches les fiches lues : [product_id => produit]
 */
function cplCalcul(array $lignes, array $cats, array $fiches): array
{
    $zoneDe = [];
    foreach ($cats as $c) { $n = (string) ($c['name'] ?? ''); $zoneDe[$n] = ($zoneDe[$n] ?? false) || (int) ($c['id_production_area'] ?? 0) > 0; }
    $acc = [];
    foreach (CPL_JAUGES as $k => $_) { $acc[$k] = ['base' => 0.0, 'ok' => 0.0, 'manque' => []]; }
    $total = 0.0; $formules = 0.0; $lu = 0.0;
    foreach ($lignes as $l) {
        $v = (float) ($l['sales_value'] ?? 0);
        if ($v <= 0) { continue; }
        if (in_array((string) ($l['group_name'] ?? ''), CPL_FORMULES, true)) { $formules += $v; continue; }
        $total += $v;
        $pid = (int) ($l['product_id'] ?? 0); $nomP = (string) ($l['product_name'] ?? ('Produit ' . $pid)); $cat = (string) ($l['category_name'] ?? '');
        $F = $fiches[$pid] ?? null;
        if ($F !== null) { $lu += $v; }
        $net = (float) ($l['sales_net'] ?? 0); $cout = (float) ($l['total_cost'] ?? 0);
        $tests = [
            'zone' => [!empty($zoneDe[$cat]), $cat !== '' ? $cat : $nomP],
            'secteur' => [cplRempli($l['sector_id'] ?? null), $nomP],
            'recette' => [$F === null ? null : cplRempli($F['id_recipe'] ?? null), $nomP],
            'cout' => [($l['margin_status'] ?? '') === 'COMPLETE' || ($l['margin_status'] ?? '') === 'COMPLETE_REFERENCE', $nomP],
            'plausible' => [!($net > 0 && $cout > $net), $nomP],
            'reels' => [empty($l['uses_reference_prices']) && empty($l['uses_reference_price']), $nomP],
            'allergenes' => [$F === null ? null : (cplRempli($F['allergene'] ?? null) || cplRempli($F['grouped_allergens'] ?? null)), $nomP],
            'marge' => [$F === null ? null : cplRempli($F['expected_margin'] ?? null), $nomP],
        ];
        foreach ($tests as $k => [$bon, $qui]) {
            if ($bon === null) { continue; }   // fiche non lue : ni complète ni manquante
            $acc[$k]['base'] += $v;
            if ($bon) { $acc[$k]['ok'] += $v; } else { $acc[$k]['manque'][$qui] = ($acc[$k]['manque'][$qui] ?? 0.0) + $v; }
        }
    }
    $J = [];
    foreach (CPL_JAUGES as $k => [$titre, $groupe, $page, $txt, $fiche]) {
        $a = $acc[$k]; arsort($a['manque']);
        $top = [];
        foreach (array_slice($a['manque'], 0, CPL_TOP, true) as $nom => $ca) { $top[] = ['nom' => (string) $nom, 'ca' => round($ca, 2)]; }
        $J[] = ['cle' => $k, 'titre' => $titre, 'groupe' => $groupe, 'page' => $page, 'txt' => $txt, 'fiche' => $fiche,
            'pct' => $a['base'] > 0 ? round($a['ok'] / $a['base'] * 100, 1) : null, 'base' => round($a['base'], 2),
            'manque' => round($a['base'] - $a['ok'], 2), 'top' => $top];
    }
    return ['jauges' => $J, 'total' => round($total, 2), 'formules' => round($formules, 2), 'fichesLues' => $total > 0 ? round($lu / $total * 100, 1) : null];
}

/** La lecture complète (sans la garde) : tout par l'API de TF Buddy. */
function cplDonnees(): array
{
    if (!class_exists('PanelApi') || !PanelApi::configured()) { return ['error' => 'compte du panel non configuré']; }
    $cats = cseCategories();
    if ($cats === null) { return ['error' => 'TF Buddy n’a pas rendu les catégories : ' . (PanelApi::$lastError ?? 'pas de réponse')]; }
    $extra = [];
    foreach (analyseListe(PanelApi::consultantShops() ?? []) as $s) { $id = (int) ($s['id'] ?? 0); if ($id > 0) { $extra['f' . $id] = '/shops/' . $id . '/products/available'; } }
    $V = cseVentes($extra);
    $fiches = [];
    foreach ($V['extra'] as $r) { foreach (analyseListe($r) as $p) { if (is_array($p) && (int) ($p['id'] ?? 0) > 0) { $fiches[(int) $p['id']] = $p; } } }
    return cplCalcul($V['lignes'], $cats, $fiches) + ['periode' => $V['periode'], 'magasins' => $V['magasins'], 'lu' => date('c')];
}

/** GET /produits/completude[?rafraichir=1] */
function ep_produits_completude(): array
{
    $g = setting('cplDonnees');
    if (empty($_GET['rafraichir']) && is_array($g) && is_array($g['r'] ?? null) && time() - (int) ($g['le'] ?? 0) <= CPL_GARDE) { return $g['r']; }
    $r = cplDonnees();
    if (isset($r['error'])) { http_response_code(502); return $r; }
    try { Db::exec('INSERT INTO ceo_app_setting VALUES (?,?) ON DUPLICATE KEY UPDATE value = VALUES(value)', ['cplDonnees', json_encode(['le' => time(), 'r' => $r])]); }
    catch (Throwable $e) { /* sans garde : relu la prochaine fois */ }
    return $r;
}
