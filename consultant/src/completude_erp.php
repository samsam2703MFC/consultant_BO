<?php
declare(strict_types=1);

/**
 * COMPLÉTUDE ERP › LES JAUGES (29/11/2026 ; maquette consultant/docs/maquettes/completude-erp/). Sam : « faire une section
 * spécifique avec les jauges pour cette page, la page avec les recettes et food cost et autre si nécessaire (pour voir si
 * tout est bien complet dans l'ERP), de type catégories, section, food cost… » ; « oui oui » au déplacement de Recettes à
 * corriger et Paramétrage produits dans la section, et aux formules écartées ; « tout est api tf buddy ».
 *
 * V2 (29/11/2026, Sam : « ça on retire [Coût plausible, Coût sur achats réels] et on laisse le nombre de produits reliés à une
 * matière première dans les recettes, attention au double emploi », puis « Matières → recettes ») : sept jauges ; « Matières
 * reliées aux recettes » compte les matières en stock employées par au moins une recette vendue, et les doublons possibles.
 * Pas de double emploi : elle lit le résumé que l'analyse de Recettes à corriger garde déjà (vfAnalyse › matieres), rien de
 * relu ; « Coût complet » reste.
 *
 *   GET /produits/completude[?rafraichir=1] — sept jauges, chacune pondérée par les ventes des 8 dernières semaines du
 *       réseau (cseVentes : /shops/{id}/statistics/sales/product-category-groups), avec ce qui manque le plus et l'écran où
 *       le compléter. Les catégories : /product-categories ; les fiches des produits : /shops/{id}/products/available (au
 *       plus 500 par magasin : un produit dont la fiche n'est pas lue n'est ni complet ni manquant dans les jauges de la
 *       fiche, `fichesLues` le dit). Les formules (groupe « Bundle & Promotion » : Lunch, Menu, paniers anti-gaspi…) sont
 *       écartées : ce ne sont pas des produits fabriqués. Tout par l'API, aucune lecture de la base. Gardé une heure.
 */

const CPL_GARDE = 3600;
const CPL_FORMULES = ['Bundle & Promotion'];   // les groupes de catégories des formules, écartés des jauges
const CPL_TOP = 3;                             // ce qui manque le plus, par jauge
const CPL_COEF = 2.85;                         // la marge technique : prix de vente HT ÷ prix d'achat HT (Sam : « tout HT », « 2,85 » partout)
const CPL_FC_CIBLE = 100 / CPL_COEF;           // le food cost visé, partout : 35,1 % (d'abord 37 % ; aligné sur 2,85 le 29/11/2026)
const CPL_PRODUITS_TOP = 20;                   // le tableau des produits : les plus gros écarts d'abord

/** Les jauges : clé => [titre, groupe, écran où compléter, ce que mesure le manque, sur la fiche du produit ?]. */
const CPL_JAUGES = [
    'zone' => ['Catégorie → section', 'Le planning par section', 'catSections', 'de ventes dans une catégorie sans zone', false],
    'secteur' => ['Produit → secteur', 'Le planning par section', 'paramProduits', 'de ventes de produits sans secteur', false],
    'recette' => ['Recette liée', 'Le food cost', 'paramProduits', 'de ventes de produits sans recette', true],
    'cout' => ['Coût complet', 'Le food cost', 'verifRecettes', 'de ventes au coût incomplet', false],
    'matieres' => ['Matières reliées aux recettes', 'Le food cost', 'verifRecettes', 'matières en stock dans une recette vendue', false],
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
 * @param ?array $matieres le résumé des matières de l'analyse de Recettes à corriger (vfRegles › matieres), ou null
 */
function cplCalcul(array $lignes, array $cats, array $fiches, ?array $matieres = null): array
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
        $tests = [
            'zone' => [!empty($zoneDe[$cat]), $cat !== '' ? $cat : $nomP],
            'secteur' => [cplRempli($l['sector_id'] ?? null), $nomP],
            'recette' => [$F === null ? null : cplRempli($F['id_recipe'] ?? null), $nomP],
            'cout' => [($l['margin_status'] ?? '') === 'COMPLETE' || ($l['margin_status'] ?? '') === 'COMPLETE_REFERENCE', $nomP],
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
        if ($k === 'matieres') { $J[] = cplJaugeMatieres($matieres, $titre, $groupe, $page, $txt); continue; }
        $a = $acc[$k]; arsort($a['manque']);
        $top = [];
        foreach (array_slice($a['manque'], 0, CPL_TOP, true) as $nom => $ca) { $top[] = ['nom' => (string) $nom, 'ca' => round($ca, 2)]; }
        $J[] = ['cle' => $k, 'titre' => $titre, 'groupe' => $groupe, 'page' => $page, 'txt' => $txt, 'fiche' => $fiche,
            'pct' => $a['base'] > 0 ? round($a['ok'] / $a['base'] * 100, 1) : null, 'base' => round($a['base'], 2),
            'manque' => round($a['base'] - $a['ok'], 2), 'top' => $top];
    }
    return ['jauges' => $J, 'total' => round($total, 2), 'formules' => round($formules, 2), 'fichesLues' => $total > 0 ? round($lu / $total * 100, 1) : null];
}

/**
 * La jauge des matières (pure) : comptée en matières, pas en euros ; ce qui manque le plus : les matières jamais en recette
 * qui pèsent le plus en stock, puis les doublons possibles. Sans résumé jugé : la jauge le dit.
 */
function cplJaugeMatieres(?array $m, string $titre, string $groupe, string $page, string $txt): array
{
    $base = ['cle' => 'matieres', 'titre' => $titre, 'groupe' => $groupe, 'page' => $page, 'txt' => $txt, 'fiche' => false, 'compte' => null, 'pct' => null, 'base' => null, 'manque' => null, 'top' => []];
    if (!is_array($m) || empty($m['juge']) || (int) ($m['enStock'] ?? 0) <= 0) {
        return $base + ['motif' => is_array($m) ? 'l’analyse de Recettes à corriger n’a pas encore lu assez de recettes' : 'l’analyse de Recettes à corriger n’est pas encore faite'];
    }
    $orph = array_map(static fn ($o) => ['nom' => (string) $o['nom'], 'note' => null, 'ca' => (float) ($o['valeur'] ?? 0)], (array) ($m['top'] ?? []));
    $dbl = array_map(static fn ($d) => ['nom' => implode(' ↔ ', array_slice((array) $d['noms'], 0, 2)), 'note' => 'doublon', 'ca' => null], (array) ($m['doublons'] ?? []));
    $nO = min(count($orph), max(1, CPL_TOP - count($dbl)));
    $top = array_slice(array_merge(array_slice($orph, 0, $nO), $dbl, array_slice($orph, $nO)), 0, CPL_TOP);
    return array_merge($base, ['compte' => ['enStock' => (int) $m['enStock'], 'enRecette' => (int) $m['enRecette'], 'jamais' => (int) $m['jamais'], 'doublons' => count((array) ($m['doublons'] ?? []))],
        'pct' => round((int) $m['enRecette'] / (int) $m['enStock'] * 100, 1), 'top' => $top]);
}

/**
 * LES MARGES BRUTES PAR CATÉGORIE (pur ; 29/11/2026, Sam : « rajouter un tableau avec les marges brutes … le but est
 * d'arriver à 37 % en moyenne pondérée partout ; rajoute la pondération de volume » ; « le tableau doit me donner quelles
 * marges pour quelles catégories et quel est le poids »). Les seuls produits au coût complet (statut COMPLETE, coût et vente
 * HT positifs), sans les formules. Pour chaque catégorie : son poids (part du CA HT, part du volume), sa marge pondérée par
 * le CA et par le volume, et ce qu'il faut gagner sur le coût pour ramener chacun de ses produits à CPL_FC_CIBLE % de food
 * cost. Le réseau et chaque magasin : le food cost pondéré par le CA et par le volume.
 * Par pièce (Sam : « prix de vente +0,38 €, ou acheter xx moins cher » ; « tout HT ») : sur les seuls produits sous
 * l'objectif, ce qu'il faut monter au prix de vente HT (prix visé = coût ÷ 0,37) ou baisser au coût d'achat HT (le gain),
 * pondéré par leurs pièces vendues ; leur prix moyen et leur coût moyen avant → après.
 * Les produits (« produits / prix de vente / marge technique 2,85 / prix d'achat théorique / actuel / différence ») : voir
 * cplProduits.
 * @param array<int, string> $noms [magasin => nom]
 */
function cplMarges(array $lignes, array $noms = []): array
{
    $P = []; $mag = [];
    foreach ($lignes as $l) {
        if (in_array((string) ($l['group_name'] ?? ''), CPL_FORMULES, true)) { continue; }
        if (!in_array((string) ($l['margin_status'] ?? ''), ['COMPLETE', 'COMPLETE_REFERENCE'], true)) { continue; }
        $n = (float) ($l['sales_net'] ?? 0); $c = (float) ($l['total_cost'] ?? 0); $q = (float) ($l['sold_qty'] ?? 0);
        if ($n <= 0 || $c <= 0) { continue; }
        $pid = (int) ($l['product_id'] ?? 0);
        $P[$pid] ??= ['id' => $pid, 'nom' => (string) ($l['product_name'] ?? ''), 'cat' => (string) ($l['category_name'] ?? ''), 'grp' => (string) ($l['group_name'] ?? ''), 'n' => 0.0, 'c' => 0.0, 'q' => 0.0];
        $P[$pid]['n'] += $n; $P[$pid]['c'] += $c; $P[$pid]['q'] += $q;
        $sid = (int) ($l['shop'] ?? 0);
        $mag[$sid] ??= ['n' => 0.0, 'c' => 0.0, 'q' => 0.0, 'fq' => 0.0];
        $mag[$sid]['n'] += $n; $mag[$sid]['c'] += $c; $mag[$sid]['q'] += $q; $mag[$sid]['fq'] += $q * $c / $n;
    }
    $C = []; $N = 0.0; $K = 0.0; $Q = 0.0; $FQ = 0.0; $G = 0.0;
    $Z0 = ['nc' => 0, 'qc' => 0.0, 'tc' => 0.0, 'cc' => 0.0, 'gc' => 0.0, 'hv' => 0.0];   // les produits sous l'objectif
    $Z = $Z0;
    foreach ($P as $p) {
        $k = $p['cat'];
        $C[$k] ??= ['cat' => $k, 'grp' => $p['grp'], 'n' => 0, 'ca' => 0.0, 'c' => 0.0, 'vol' => 0.0, 'mq' => 0.0, 'gain' => 0.0] + $Z0;
        $C[$k]['n']++; $C[$k]['ca'] += $p['n']; $C[$k]['c'] += $p['c']; $C[$k]['vol'] += $p['q'];
        $C[$k]['mq'] += $p['q'] * ($p['n'] - $p['c']) / $p['n'];
        $g = max(0.0, $p['c'] - CPL_FC_CIBLE / 100 * $p['n']);
        $C[$k]['gain'] += $g; $G += $g;
        if ($g > 0 && $p['q'] > 0) {
            $h = $g / (CPL_FC_CIBLE / 100);
            foreach ([&$C[$k], &$Z] as &$x) { $x['nc']++; $x['qc'] += $p['q']; $x['tc'] += $p['n']; $x['cc'] += $p['c']; $x['gc'] += $g; $x['hv'] += $h; }
            unset($x);
        }
        $N += $p['n']; $K += $p['c']; $Q += $p['q']; $FQ += $p['q'] * $p['c'] / $p['n'];
    }
    usort($C, static fn ($a, $b) => $b['ca'] <=> $a['ca']);
    $cats = array_map(static fn ($c) => ['cat' => $c['cat'], 'grp' => $c['grp'], 'n' => $c['n'], 'ca' => round($c['ca'], 2), 'pca' => $N > 0 ? round($c['ca'] / $N * 100, 2) : 0.0,
        'vol' => round($c['vol']), 'pvol' => $Q > 0 ? round($c['vol'] / $Q * 100, 2) : 0.0, 'm' => round(($c['ca'] - $c['c']) / $c['ca'] * 100, 1),
        'mv' => $c['vol'] > 0 ? round($c['mq'] / $c['vol'] * 100, 1) : null, 'gain' => round($c['gain'], 2)] + cplParPiece($c), $C);
    $parMag = [];
    ksort($mag);
    foreach ($mag as $sid => $m) { $parMag[] = ['id' => $sid, 'nom' => $noms[$sid] ?? ('Magasin ' . $sid), 'fc' => round($m['c'] / $m['n'] * 100, 1), 'fcVol' => $m['q'] > 0 ? round($m['fq'] / $m['q'] * 100, 1) : null]; }
    return ['cible' => round(CPL_FC_CIBLE, 1), 'coef' => CPL_COEF, 'produits' => count($P), 'caHt' => round($N, 2),
        'fc' => $N > 0 ? round($K / $N * 100, 1) : null, 'fcVol' => $Q > 0 ? round($FQ / $Q * 100, 1) : null,
        'marge' => $N > 0 ? round(100 - $K / $N * 100, 1) : null, 'margeVol' => $Q > 0 ? round(100 - $FQ / $Q * 100, 1) : null,
        'aGagner' => round($G, 2), 'parPiece' => cplParPiece($Z), 'magasins' => $parMag, 'categories' => $cats, 'parProduit' => cplProduits($P)];
}

/**
 * LES PRODUITS, MARGE TECHNIQUE 2,85 (pur ; 29/11/2026, Sam : « un tableau avec les produits / le prix de vente / marge
 * technique (2,85) // ensuite le prix d'achat théorique / le prix d'achat actuel / et la différence » ; « tout HT »). Par
 * produit, sur le réseau : le prix de vente HT par pièce, la marge technique actuelle (vente HT ÷ achat HT), le prix d'achat
 * théorique (vente HT ÷ CPL_COEF), le prix d'achat actuel (le coût de la recette), la différence par pièce et sur la période.
 * Triés par l'écart sur la période, le plus gros d'abord. Un coût au-dessus du prix de vente est presque sûrement une
 * recette fausse : il sort du classement, « recette à vérifier ».
 * @param array<int, array{id:int, nom:string, cat:string, n:float, c:float, q:float}> $P les produits au coût complet
 */
function cplProduits(array $P): array
{
    $L = []; $V = [];
    foreach ($P as $p) {
        if ($p['q'] <= 0) { continue; }
        $pv = $p['n'] / $p['q']; $pa = $p['c'] / $p['q']; $th = $pv / CPL_COEF;
        $r = ['id' => $p['id'], 'nom' => $p['nom'], 'cat' => $p['cat'], 'q' => round($p['q']), 'pv' => round($pv, 2), 'coef' => round($p['n'] / $p['c'], 2),
            'th' => round($th, 2), 'pa' => round($pa, 2), 'diff' => round($pa - $th, 2), 'ecart' => round(($pa - $th) * $p['q'], 2)];
        if ($p['c'] >= $p['n']) { $V[] = $r; } else { $L[] = $r; }
    }
    usort($L, static fn ($a, $b) => $b['ecart'] <=> $a['ecart']);
    usort($V, static fn ($a, $b) => $b['ecart'] <=> $a['ecart']);
    $plus = array_filter($L, static fn ($r) => $r['ecart'] > 0);
    return ['coef' => CPL_COEF, 'top' => CPL_PRODUITS_TOP, 'lignes' => $L, 'aVerifier' => $V,
        'auDessus' => count($plus), 'ecart' => round(array_sum(array_column($plus, 'ecart')), 2)];
}

/** Par pièce, sur les produits sous l'objectif : le prix de vente TTC à monter, ou le coût d'achat HT à baisser. */
function cplParPiece(array $z): array
{
    $q = (float) $z['qc'];
    if ($q <= 0) { return ['nc' => 0, 'qc' => 0.0, 'hv' => 0.0, 'gc' => 0.0, 'vente' => null, 'achat' => null]; }
    return ['nc' => (int) $z['nc'], 'qc' => round($q, 3), 'hv' => round($z['hv'], 2), 'gc' => round($z['gc'], 2),
        'vente' => ['plus' => round($z['hv'] / $q, 2), 'avant' => round($z['tc'] / $q, 2), 'apres' => round(($z['tc'] + $z['hv']) / $q, 2)],
        'achat' => ['moins' => round($z['gc'] / $q, 2), 'avant' => round($z['cc'] / $q, 2), 'apres' => round(($z['cc'] - $z['gc']) / $q, 2)]];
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
    // Le résumé des matières : celui que l'analyse de Recettes à corriger garde (deux jours au plus), rien de relu.
    $A = function_exists('vfCache') ? vfCache('vfAnalyse', 2 * 86400) : null;
    $noms = [];
    foreach (array_unique(array_map(static fn ($l) => (int) ($l['shop'] ?? 0), $V['lignes'])) as $sid) { if ($sid > 0) { $noms[$sid] = function_exists('magasinNom') ? (magasinNom((string) $sid) ?? 'Magasin ' . $sid) : 'Magasin ' . $sid; } }
    return cplCalcul($V['lignes'], $cats, $fiches, is_array($A['v']['matieres'] ?? null) ? $A['v']['matieres'] : null)
        + ['marges' => cplMarges($V['lignes'], $noms), 'periode' => $V['periode'], 'magasins' => $V['magasins'], 'lu' => date('c')];
}

/** GET /produits/completude[?rafraichir=1] */
function ep_produits_completude(): array
{
    $g = setting('cplDonnees');
    if (empty($_GET['rafraichir']) && is_array($g) && is_array($g['r'] ?? null) && isset($g['r']['marges']['coef']) && time() - (int) ($g['le'] ?? 0) <= CPL_GARDE) { return $g['r']; }
    $r = cplDonnees();
    if (isset($r['error'])) { http_response_code(502); return $r; }
    try { Db::exec('INSERT INTO ceo_app_setting VALUES (?,?) ON DUPLICATE KEY UPDATE value = VALUES(value)', ['cplDonnees', json_encode(['le' => time(), 'r' => $r])]); }
    catch (Throwable $e) { /* sans garde : relu la prochaine fois */ }
    return $r;
}
