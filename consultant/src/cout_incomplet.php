<?php
declare(strict_types=1);

/**
 * Complétude ERP › Recettes à corriger › « Coût incomplet · TF Buddy » (18/12/2026, Sam : « retravaille tout le manque dans
 * le cockpit de pilotage (recette, emballage…) » ; maquette docs/maquettes/cout-incomplet, « Fais avec reco »).
 *
 * La carte « Le résumé du jour (TF Buddy) » du dashboard disait au magasin pourquoi son coût matière était incomplet ;
 * le magasin n'y peut rien (ce sont des réglages du réseau). Le pourquoi vit ici, pour tout le réseau, sur 30 jours,
 * rangé en trois groupes :
 *   emballage — l'emballage du produit (`id_package`) n'a pas de coût complet dans le magasin (une matière sans prix,
 *               une erreur de configuration), ou une ligne d'emballage est dans la recette (PACKAGING_IN_RECIPE) ;
 *   recette   — pas de recette, formule vendue comme un article, recette vide ou mal configurée, matière sans prix,
 *               produit pesé, supplément, portion ;
 *   vente     — la recette et l'emballage sont complets aujourd'hui : le coût gardé à la vente était incomplet
 *               (INCOMPLETE_SNAPSHOT, HISTORICAL_RECIPE_COST_MISSING…). Rien à faire : les ventes nouvelles portent le coût.
 *
 * Tout par l'API de TF Buddy (lecture seule ici ; les gestes sont ceux de Recettes à corriger et de Paramétrage produits) :
 *   /shops/{s}/statistics/sales/product-category-groups?date_from&date_to  — le CA dont le coût manque (COST_INCOMPLETE)
 *   /shops/{s}/statistics/daily-summary?date=                               — les raisons de TF Buddy, jour par jour
 *   /shops/{s}/products/available                                           — recette et emballage de chaque produit
 *   /shops/{s}/recipes/{id}/cost, /shops/{s}/packages/{id}/cost             — ce qui manque dans la recette, dans l'emballage
 * Les jours passés du résumé se gardent 40 jours (ils ne bougent plus) ; l'analyse une heure ; « Relire » la refait.
 * Les raisons lues le disent ; sans elles (compte refusé, jour pas encore lu), la cause se déduit de la recette et de
 * l'emballage, et la ligne porte « déduite ».
 */

const CIN_JOURS = 30;
const CIN_SEC_ANALYSE = 3600;
const CIN_SEC_JOUR = 40 * 86400;
const CIN_SEC_RECETTE = 86400;
const CIN_BUDGET_JOURS = 120;
const CIN_BUDGET_RECETTES = 60;

/** Les raisons de TF Buddy qui disent seulement que le coût gardé à la vente manquait. */
const CIN_RAISONS_VENTE = ['INCOMPLETE_SNAPSHOT', 'HISTORICAL_RECIPE_COST_MISSING', 'COST_CALCULATION_FAILED'];

/** Les causes, dans l'ordre de l'écran : [groupe, nom, ce qu'il faut faire]. */
const CIN_CAUSES = [
    'paquet'    => ['emballage', 'Emballage incomplet', 'une matière de l’emballage n’a pas de prix dans le magasin, ou l’emballage est mal configuré'],
    'enRecette' => ['emballage', 'Emballage dans la recette', 'une ligne d’emballage est dans la recette : TF Buddy la refuse, l’emballage se règle sur le produit'],
    'sans'      => ['recette', 'Pas de recette', 'produit vendu sans recette dans TF Buddy'],
    'formule'   => ['recette', 'Formule', 'formule ou promotion vendue comme un seul article, sans recette'],
    'vide'      => ['recette', 'Recette vide', 'la recette n’a aucune ligne'],
    'config'    => ['recette', 'Recette mal configurée', 'TF Buddy refuse la recette (sous-recette vide, ligne invalide…)'],
    'prix'      => ['recette', 'Matière sans prix', 'une matière de la recette n’a pas de prix dans le magasin'],
    'pese'      => ['recette', 'Produit pesé', 'le coût du produit pesé manque'],
    'supplement' => ['recette', 'Supplément', 'le coût du supplément de personnalisation manque'],
    'portion'   => ['recette', 'Portion', 'la portion n’est pas bien configurée'],
    'aLire'     => ['recette', 'Pas encore lue', 'la recette n’est pas encore lue : « Relire » la lit'],
    'vente'     => ['vente', 'Coût gardé à la vente', 'recette et emballage complets aujourd’hui : le coût enregistré au moment de la vente manquait'],
];

/* ---------------------------------------------------------------------------------------------
 * Fonctions pures
 * ------------------------------------------------------------------------------------------- */

/** Les codes de raison d'une « issue » du résumé du jour : la raison et les erreurs de configuration, en majuscules. */
function cinCodes(array $i): array
{
    $c = [strtoupper(trim((string) ($i['reason'] ?? '')))];
    foreach ((array) ($i['configuration_errors'] ?? []) as $e) { if (is_scalar($e)) { $c[] = strtoupper(trim(explode(':', (string) $e)[0])); } }
    return array_values(array_unique(array_filter($c, static fn ($x) => $x !== '')));
}

/**
 * Le résumé d'un jour ramené à ce qui sert : [complet, produits => [pid => [codes, manquantes => [noms], portions, lignes]]].
 * `$d` : la réponse de daily-summary (déjà sortie de `data`). Fonction pure.
 */
function cinJourCompact($d): array
{
    $d = is_array($d) ? $d : [];
    if (($d['cost_complete'] ?? true) !== false) { return ['complet' => true, 'produits' => []]; }
    $x = is_array($d['cost_details'] ?? null) ? $d['cost_details'] : [];
    $P = [];
    foreach ((array) ($x['issues'] ?? []) as $i) {
        if (!is_array($i)) { continue; }
        $pid = (int) ($i['product_id'] ?? 0);
        if ($pid <= 0) { continue; }
        $p = $P[$pid] ?? ['codes' => [], 'manquantes' => [], 'portions' => [], 'lignes' => 0];
        $p['codes'] = array_values(array_unique(array_merge($p['codes'], cinCodes($i))));
        foreach ((array) ($i['missing_materials'] ?? []) as $m) {
            $nm = is_array($m) ? trim(strip_tags((string) ($m['name'] ?? ''))) : '';
            if ($nm !== '' && !in_array($nm, $p['manquantes'], true)) { $p['manquantes'][] = mb_substr($nm, 0, 80); }
        }
        $pt = trim((string) ($i['portion_type'] ?? ''));
        if ($pt !== '' && !in_array($pt, $p['portions'], true)) { $p['portions'][] = mb_substr($pt, 0, 30); }
        $p['lignes'] += (int) ($i['line_count'] ?? 0);
        $P[$pid] = $p;
    }
    return ['complet' => false, 'produits' => $P];
}

/**
 * Une recette telle que /shops/{s}/recipes/{id}/cost la rend, ramenée à ce qui dit pourquoi son coût manque :
 * [etat, complet, vide, erreurs (codes), manquantes [{mid, nom}], emballages (noms des lignes d'emballage)]. Pure.
 */
function cinRecetteCompacte(array $c): array
{
    $err = [];
    foreach ((array) ($c['configuration_errors'] ?? []) as $e) { if (is_scalar($e)) { $err[] = strtoupper(trim(explode(':', (string) $e)[0])); } }
    $man = [];
    foreach ((array) ($c['missing_materials'] ?? []) as $m) {
        if (is_array($m)) { $man[] = ['mid' => (int) ($m['material_id'] ?? $m['id'] ?? 0) ?: null, 'nom' => mb_substr(trim((string) ($m['name'] ?? '')), 0, 80)]; }
    }
    $emb = [];
    $marche = static function (array $els, int $prof) use (&$marche, &$emb): void {
        foreach ($els as $e) {
            if (!is_array($e)) { continue; }
            if ((int) ($e['is_part_of_package'] ?? 0) === 1 || strtoupper((string) ($e['material_type'] ?? '')) === 'PACKAGING') { $emb[] = mb_substr(trim((string) ($e['name'] ?? '')), 0, 80); }
            if ($prof < 4 && is_array($e['elements'] ?? null)) { $marche($e['elements'], $prof + 1); }
        }
    };
    $els = (array) ($c['elements'] ?? []);
    $marche($els, 0);
    return ['etat' => strtoupper((string) ($c['cost_status'] ?? '')), 'complet' => (bool) ($c['cost_complete'] ?? false), 'vide' => $els === [],
        'erreurs' => array_values(array_unique($err)), 'manquantes' => $man, 'emballages' => array_values(array_unique(array_filter($emb)))];
}

/** Le coût d'un emballage dans un magasin (/shops/{s}/packages/{id}/cost), ramené à l'essentiel. Pure. */
function cinEmballageCompact(array $c): array
{
    $mat = [];
    foreach ((array) ($c['materials'] ?? []) as $m) {
        if (!is_array($m)) { continue; }
        $px = $m['price_net'] ?? null;
        $mat[] = ['mid' => (int) ($m['id'] ?? 0) ?: null, 'nom' => mb_substr(trim((string) ($m['name'] ?? '')), 0, 80),
            'q' => is_numeric($m['quantity'] ?? null) ? (float) $m['quantity'] : null, 'prix' => is_numeric($px) ? (float) $px : null,
            'cout' => is_numeric($m['cost_net'] ?? null) ? (float) $m['cost_net'] : null, 'source' => strtoupper((string) ($m['price_source'] ?? ''))];
    }
    $man = [];
    foreach ((array) ($c['missing_materials'] ?? []) as $m) {
        if (is_array($m)) { $man[] = ['mid' => (int) ($m['material_id'] ?? 0) ?: null, 'nom' => mb_substr(trim((string) ($m['name'] ?? '')), 0, 80)]; }
    }
    $err = [];
    foreach ((array) ($c['configuration_errors'] ?? []) as $e) { if (is_scalar($e)) { $err[] = mb_substr(trim((string) $e), 0, 120); } }
    return ['nom' => mb_substr(trim((string) ($c['name'] ?? '')), 0, 100), 'complet' => ($c['cost_complete'] ?? null) === true,
        'etat' => strtoupper((string) ($c['cost_status'] ?? '')), 'cout' => is_numeric($c['cost_net'] ?? null) ? (float) $c['cost_net'] : null,
        'materiaux' => $mat, 'manquantes' => $man, 'erreurs' => $err,
        'usages' => array_values(array_map(static fn ($u) => ['pid' => (int) ($u['id'] ?? 0), 'nom' => mb_substr(trim((string) ($u['name'] ?? '')), 0, 100)],
            array_filter((array) ($c['usages'] ?? []), 'is_array')))];
}

/**
 * La cause du coût incomplet d'un produit dans un magasin. Pure.
 * $p : rid (recette ou null), pkg (emballage ou null), formule (bool), codes (raisons de TF Buddy lues, null : pas lues),
 *      manquantes (noms donnés par le résumé), rec (recette compacte ou null : pas lue), emb (emballage compact dans ce
 *      magasin, ou null : pas lu).
 * Rend [cause, deduit (bool : les raisons de TF Buddy n'ont pas été lues, la cause vient de la recette et de
 * l'emballage tels qu'ils sont aujourd'hui), matieres (noms en cause)].
 */
function cinClasser(array $p): array
{
    $codes = is_array($p['codes'] ?? null) ? $p['codes'] : null;
    $lu = $codes !== null && $codes !== [];
    $rec = is_array($p['rec'] ?? null) ? $p['rec'] : null;
    $emb = is_array($p['emb'] ?? null) ? $p['emb'] : null;
    $rid = (int) ($p['rid'] ?? 0); $pkg = (int) ($p['pkg'] ?? 0);
    $manq = array_values(array_filter(array_merge((array) ($p['manquantes'] ?? []), array_map(static fn ($m) => $m['nom'], (array) ($rec['manquantes'] ?? []))), 'strlen'));
    $embOk = $emb === null ? null : !empty($emb['complet']);
    $nomsEmb = $emb ? array_map(static fn ($m) => $m['nom'], (array) $emb['manquantes']) : [];
    $avec = static fn (string $c) => $lu && in_array($c, $codes, true);

    if ($avec('INVALID_PACKAGE_MATERIAL') || ($pkg > 0 && $embOk === false)) { return ['paquet', !$lu, $nomsEmb]; }
    if ($rec !== null && (in_array('PACKAGING_IN_RECIPE', $rec['erreurs'], true) || $avec('PACKAGING_IN_RECIPE'))) { return ['enRecette', !$lu, (array) $rec['emballages']]; }
    if ($rid <= 0) { return [!empty($p['formule']) ? 'formule' : 'sans', !$lu, []]; }
    if ($rec !== null && $rec['vide']) { return ['vide', !$lu, []]; }
    if ($avec('RECIPE_NOT_CONFIGURED') || ($rec !== null && $rec['erreurs'] !== [])) { return ['config', !$lu, (array) ($rec['erreurs'] ?? [])]; }
    if ($manq !== []) { return ['prix', !$lu, array_values(array_unique($manq))]; }
    if ($avec('WEIGHTED_COST_MISSING')) { return ['pese', false, []]; }
    if ($avec('PERSONALIZATION_COST_MISSING')) { return ['supplement', false, []]; }
    if ($avec('INVALID_PRODUCT_PORTION')) { return ['portion', false, []]; }
    if ($rec === null) { return ['aLire', true, []]; }
    if ($rec['complet'] === false) { return ['config', true, $rec['erreurs']]; }
    // La recette est complète aujourd'hui : l'emballage, s'il n'est pas lu, reste le suspect.
    if ($pkg > 0 && $embOk === null && !$lu) { return ['paquet', true, []]; }
    return ['vente', !$lu, []];
}

/* ---------------------------------------------------------------------------------------------
 * Lectures
 * ------------------------------------------------------------------------------------------- */

/** Une valeur gardée (setting) : la valeur, ou null si absente ou plus vieille que $maxSec. */
function cinLire(string $cle, int $maxSec): ?array
{
    $c = vfCache($cle, $maxSec);
    return $c === null ? null : $c['v'];
}

/** Les résumés des jours (sid × jour) : gardés ceux d'avant aujourd'hui ; au plus $budget lus. [sid => [jour => compact]]. */
function cinJours(array $sids, array $jours, int $budget, ?bool &$refus = null): array
{
    $out = []; $aLire = [];
    foreach ($sids as $sid) {
        foreach ($jours as $j) {
            $v = cinLire('cinJ:' . $sid . ':' . $j, CIN_SEC_JOUR);
            if ($v !== null) { $out[$sid][$j] = $v; } else { $aLire[$sid . '|' . $j] = '/shops/' . $sid . '/statistics/daily-summary?date=' . $j; }
        }
    }
    $refus = false;
    if ($aLire === [] || $budget <= 0 || !PanelApi::configured()) { return $out; }
    // Un essai d'abord (le compte du cockpit peut ne pas lire le résumé) : quatre lectures, une par magasin si possible.
    $essai = array_slice($aLire, 0, 4, true);
    $R = PanelApi::getParallele($essai, 4, 25);
    if (array_filter($R, static fn ($x) => is_array($x)) === []) { $refus = true; return $out; }
    $reste = array_slice(array_diff_key($aLire, $essai), 0, max(0, $budget - count($essai)), true);
    if ($reste !== []) { $R += PanelApi::getParallele($reste, 4, 25); }
    foreach ($R as $k => $d) {
        if (!is_array($d)) { continue; }
        [$sid, $j] = explode('|', (string) $k);
        $c = cinJourCompact($d);
        $out[(int) $sid][$j] = $c;
        vfGarder('cinJ:' . $sid . ':' . $j, $c);
    }
    return $out;
}

/** Les recettes compactes (rid => magasin de lecture) : gardées un jour, au plus $budget lues. [rid => compact]. */
function cinRecettes(array $aLire, int $budget): array
{
    $out = []; $chemins = [];
    foreach ($aLire as $rid => $sid) {
        $v = cinLire('cinRec:' . $rid, CIN_SEC_RECETTE);
        if ($v !== null) { $out[(int) $rid] = $v; } elseif (count($chemins) < $budget) { $chemins[(int) $rid] = '/shops/' . (int) $sid . '/recipes/' . (int) $rid . '/cost'; }
    }
    if ($chemins !== [] && PanelApi::configured()) {
        foreach (PanelApi::getParallele($chemins, 4, 20) as $rid => $r) {
            if (!is_array($r) || !array_key_exists('elements', $r)) { continue; }
            $out[(int) $rid] = cinRecetteCompacte($r);
            vfGarder('cinRec:' . (int) $rid, $out[(int) $rid]);
        }
    }
    return $out;
}

/** Les emballages dans chaque magasin : [pkg => [sid => compact]] (lus à chaque analyse : une douzaine). */
function cinEmballages(array $pkgs, array $sids): array
{
    $chemins = [];
    foreach ($pkgs as $pkg) { foreach ($sids as $sid) { $chemins[$pkg . '|' . $sid] = '/shops/' . (int) $sid . '/packages/' . (int) $pkg . '/cost'; } }
    $out = [];
    if ($chemins === [] || !PanelApi::configured()) { return $out; }
    foreach (PanelApi::getParallele($chemins, 4, 20) as $k => $r) {
        if (!is_array($r) || !isset($r['materials'])) { continue; }
        [$pkg, $sid] = explode('|', (string) $k);
        $out[(int) $pkg][(int) $sid] = cinEmballageCompact($r);
    }
    return $out;
}

/** Les jours de la période : les CIN_JOURS jours avant aujourd'hui. */
function cinPeriode(): array
{
    $J = [];
    for ($i = CIN_JOURS; $i >= 1; $i--) { $J[] = date('Y-m-d', strtotime('-' . $i . ' day')); }
    return $J;
}

/** L'analyse du réseau (voir l'en-tête). */
function cinAnalyse(int $budgetJours = CIN_BUDGET_JOURS, int $budgetRecettes = CIN_BUDGET_RECETTES): array
{
    $mags = vfMagasins(); $sids = array_keys($mags);
    $J = cinPeriode(); $du = $J[0]; $au = $J[count($J) - 1];
    // 1. Le CA de chaque produit, et la part dont le coût manque.
    $ch = [];
    foreach ($sids as $sid) { $ch[$sid] = '/shops/' . $sid . '/statistics/sales/product-category-groups?date_from=' . $du . '&date_to=' . $au; }
    $V = PanelApi::getParallele($ch, 4, 40);
    $M = []; $prod = [];   // $prod[pid] : nom, cat, groupe, magasins [sid => ca]
    foreach ($sids as $sid) {
        $L = $V[$sid] ?? null;
        $m = ['id' => (string) $sid, 'nom' => $mags[$sid], 'lu' => is_array($L), 'ca' => 0.0, 'sans' => 0.0];
        foreach (is_array($L) ? $L : [] as $l) {
            if (!is_array($l)) { continue; }
            $ca = (float) ($l['sales_value'] ?? 0);
            $m['ca'] += $ca;
            if (strtoupper((string) ($l['margin_status'] ?? '')) !== 'COST_INCOMPLETE' && (int) ($l['cost_unknown'] ?? 0) !== 1) { continue; }
            $m['sans'] += $ca;
            $pid = (int) ($l['product_id'] ?? 0);
            if ($pid <= 0) { continue; }
            $p = $prod[$pid] ?? ['pid' => $pid, 'nom' => trim((string) ($l['product_name'] ?? '')), 'cat' => trim((string) ($l['category_name'] ?? '')),
                'groupe' => trim((string) ($l['group_name'] ?? '')), 'magasins' => [], 'portions' => []];
            $p['magasins'][$sid] = ($p['magasins'][$sid] ?? 0) + $ca;
            $pl = trim((string) ($l['product_portion_label'] ?? ''));
            if ($pl !== '' && !in_array($pl, $p['portions'], true)) { $p['portions'][] = $pl; }
            $prod[$pid] = $p;
        }
        $m['part'] = $m['ca'] > 0 ? round(100 * $m['sans'] / $m['ca'], 1) : null;
        $m['ca'] = round($m['ca'], 2); $m['sans'] = round($m['sans'], 2);
        $M[] = $m;
    }
    // 2. La recette et l'emballage de chaque produit (products/available, toutes les pages).
    $info = [];
    foreach ($sids as $sid) {
        foreach (PanelApi::produitsDisponibles((int) $sid) as $l) {
            $pid = is_array($l) ? (int) ($l['id'] ?? 0) : 0;
            if ($pid <= 0 || !isset($prod[$pid]) || isset($info[$pid])) { continue; }
            $info[$pid] = ['rid' => (int) ($l['id_recipe'] ?? 0) ?: null, 'pkg' => (int) ($l['id_package'] ?? 0) ?: null, 'sid' => (int) $sid];
        }
    }
    // 3. Les raisons de TF Buddy, jour par jour.
    $refus = false;
    $D = cinJours($sids, $J, $budgetJours, $refus);
    $raisons = [];   // [sid][pid] => [codes, manquantes]
    $joursLus = 0;
    foreach ($D as $sid => $jj) {
        foreach ($jj as $c) {
            $joursLus++;
            foreach ((array) ($c['produits'] ?? []) as $pid => $x) {
                $r = $raisons[$sid][(int) $pid] ?? ['codes' => [], 'manquantes' => []];
                $r['codes'] = array_values(array_unique(array_merge($r['codes'], (array) $x['codes'])));
                $r['manquantes'] = array_values(array_unique(array_merge($r['manquantes'], (array) $x['manquantes'])));
                $raisons[$sid][(int) $pid] = $r;
            }
        }
    }
    // 4. Les recettes (les plus vendues d'abord) et les emballages des produits en cause.
    uasort($prod, static fn ($a, $b) => array_sum($b['magasins']) <=> array_sum($a['magasins']));
    $aLire = []; $pkgs = [];
    foreach ($prod as $pid => $p) {
        $i = $info[$pid] ?? null;
        if ($i && $i['rid']) { $aLire[$i['rid']] = $aLire[$i['rid']] ?? (int) array_key_first($p['magasins']); }
        if ($i && $i['pkg']) { $pkgs[$i['pkg']] = true; }
    }
    $REC = cinRecettes($aLire, $budgetRecettes);
    $EMB = cinEmballages(array_keys($pkgs), $sids);
    // 5. Chaque produit, magasin par magasin : sa cause.
    $lignes = [];
    foreach ($prod as $pid => $p) {
        $i = $info[$pid] ?? ['rid' => null, 'pkg' => null];
        $parCause = [];
        foreach ($p['magasins'] as $sid => $ca) {
            $r = $raisons[$sid][$pid] ?? null;
            [$cause, $deduit, $mat] = cinClasser(['rid' => $i['rid'], 'pkg' => $i['pkg'], 'formule' => vfEstFormule($p['nom'], $p['cat'], $p['groupe']),
                'codes' => $r['codes'] ?? null, 'manquantes' => $r['manquantes'] ?? [], 'rec' => $i['rid'] ? ($REC[$i['rid']] ?? null) : null,
                'emb' => $i['pkg'] ? ($EMB[$i['pkg']][$sid] ?? null) : null]);
            $k = $cause;
            $parCause[$k] = $parCause[$k] ?? ['cause' => $cause, 'deduit' => true, 'ca' => 0.0, 'magasins' => [], 'matieres' => []];
            $parCause[$k]['ca'] += $ca;
            $parCause[$k]['deduit'] = $parCause[$k]['deduit'] && $deduit;
            $parCause[$k]['magasins'][(string) $sid] = round($ca, 2);
            $parCause[$k]['matieres'] = array_values(array_unique(array_merge($parCause[$k]['matieres'], $mat)));
        }
        foreach ($parCause as $c) {
            $lignes[] = ['pid' => $pid, 'nom' => $p['nom'], 'cat' => $p['cat'], 'rid' => $i['rid'], 'pkg' => $i['pkg'], 'cause' => $c['cause'],
                'groupe' => CIN_CAUSES[$c['cause']][0], 'deduit' => $c['deduit'], 'ca' => round($c['ca'], 2), 'magasins' => $c['magasins'],
                'matieres' => array_slice($c['matieres'], 0, 6), 'portions' => $p['portions']];
        }
    }
    usort($lignes, static fn ($a, $b) => $b['ca'] <=> $a['ca']);
    // 6. Les emballages : une ligne par emballage en cause, ses produits, ses magasins incomplets.
    $emballages = [];
    foreach ($lignes as $l) {
        if ($l['cause'] !== 'paquet' || !$l['pkg']) { continue; }
        $e = $emballages[$l['pkg']] ?? ['id' => $l['pkg'], 'nom' => '', 'ca' => 0.0, 'produits' => [], 'magasins' => [], 'manquantes' => [], 'erreurs' => [], 'lu' => false];
        $e['ca'] += $l['ca'];
        $e['produits'][] = ['pid' => $l['pid'], 'nom' => $l['nom'], 'ca' => $l['ca']];
        foreach ($l['magasins'] as $sid => $ca) { $e['magasins'][$sid] = round(($e['magasins'][$sid] ?? 0) + $ca, 2); }
        $emballages[$l['pkg']] = $e;
    }
    foreach ($emballages as $pkg => &$e) {
        foreach ((array) ($EMB[$pkg] ?? []) as $sid => $c) {
            $e['lu'] = true;
            if ($e['nom'] === '' && $c['nom'] !== '') { $e['nom'] = $c['nom']; }
            if ($c['complet']) { continue; }
            foreach ($c['manquantes'] as $m) { $e['manquantes'][$m['nom']] = $m + ['shops' => array_merge($e['manquantes'][$m['nom']]['shops'] ?? [], [(string) $sid])]; }
            $e['erreurs'] = array_values(array_unique(array_merge($e['erreurs'], $c['erreurs'])));
        }
        $e['manquantes'] = array_values($e['manquantes']);
        $e['ca'] = round($e['ca'], 2);
        $e['produits'] = array_slice($e['produits'], 0, 30);
    }
    unset($e);
    usort($emballages, static fn ($a, $b) => $b['ca'] <=> $a['ca']);
    $tot = ['ca' => 0.0, 'sans' => 0.0];
    foreach ($M as $m) { $tot['ca'] += $m['ca']; $tot['sans'] += $m['sans']; }
    $groupes = ['emballage' => 0.0, 'recette' => 0.0, 'vente' => 0.0];
    foreach ($lignes as $l) { $groupes[$l['groupe']] += $l['ca']; }
    $aLireN = count(array_filter($lignes, static fn ($l) => $l['cause'] === 'aLire'));
    return ['du' => $du, 'au' => $au, 'jours' => CIN_JOURS, 'magasins' => $M,
        'reseau' => ['ca' => round($tot['ca'], 2), 'sans' => round($tot['sans'], 2), 'part' => $tot['ca'] > 0 ? round(100 * $tot['sans'] / $tot['ca'], 1) : null],
        'groupes' => array_map(static fn ($x) => round($x, 2), $groupes),
        'causes' => array_map(static fn ($c) => ['groupe' => $c[0], 'nom' => $c[1], 'explication' => $c[2]], CIN_CAUSES),
        'emballages' => array_values($emballages), 'lignes' => $lignes,
        'raisons' => ['lues' => $joursLus, 'attendues' => count($sids) * CIN_JOURS, 'refus' => $refus],
        'recettes' => ['lues' => count($REC), 'aLire' => count($aLire) - count($REC), 'enAttente' => $aLireN],
        'lu' => date('c'),
        'source' => 'CA : /shops/{id}/statistics/sales/product-category-groups (COST_INCOMPLETE) · raisons : /shops/{id}/statistics/daily-summary · recette et emballage : /shops/{id}/products/available, /recipes/{id}/cost, /packages/{id}/cost · lecture seule'];
}

/* ---------------------------------------------------------------------------------------------
 * Routes (siège seul : /verification/ n'est pas une route de magasin)
 * ------------------------------------------------------------------------------------------- */

/** GET /verification/cout-incomplet[?rafraichir=1] — servie du cache (une heure). */
function ep_cout_incomplet(): array
{
    if (!PanelApi::configured()) { return ['indispo' => true, 'motif' => 'Le compte du panel n’est pas configuré (Paramètres) : sans lui, ni ventes ni recettes.']; }
    if (empty($_GET['rafraichir'])) {
        $c = vfCache('cinAnalyse', CIN_SEC_ANALYSE);
        if ($c !== null) { return $c['v'] + ['cache' => ['le' => date('c', (int) $c['le']), 'age' => time() - (int) $c['le']]]; }
    }
    @set_time_limit(180);
    $a = cinAnalyse();
    vfGarder('cinAnalyse', $a);
    return $a + ['cache' => null];
}

/** GET /verification/cout-incomplet/emballage?id= — l'emballage dans chaque magasin : ses matières, leurs prix, ce qui manque. */
function ep_cout_incomplet_emballage(): array
{
    if (!PanelApi::configured()) { return ['indispo' => true, 'motif' => 'Le compte du panel n’est pas configuré (Paramètres).']; }
    $id = (int) ($_GET['id'] ?? 0);
    if ($id <= 0) { http_response_code(400); return ['error' => 'id requis']; }
    $mags = vfMagasins(); $sids = array_keys($mags);
    $E = cinEmballages([$id], $sids)[$id] ?? [];
    if ($E === []) { return ['indispo' => true, 'motif' => 'TF Buddy ne rend pas l’emballage n° ' . $id . ' au compte du cockpit' . (PanelApi::$lastError ? ' (' . PanelApi::$lastError . ')' : '') . '.']; }
    $nom = ''; $usages = []; $mat = [];
    foreach ($E as $sid => $c) {
        $nom = $nom ?: $c['nom'];
        foreach ($c['usages'] as $u) { $usages[$u['pid']] = $u; }
        foreach ($c['materiaux'] as $m) {
            $k = $m['mid'] ?: $m['nom'];
            $mat[$k] = $mat[$k] ?? ['mid' => $m['mid'], 'nom' => $m['nom'], 'q' => $m['q'], 'magasins' => []];
            $mat[$k]['magasins'][(string) $sid] = ['prix' => $m['prix'], 'cout' => $m['cout'], 'source' => $m['source']];
        }
    }
    $magasins = [];
    foreach ($sids as $sid) {
        $c = $E[$sid] ?? null;
        $magasins[] = ['id' => (string) $sid, 'nom' => $mags[$sid], 'lu' => $c !== null, 'complet' => $c['complet'] ?? null, 'etat' => $c['etat'] ?? null,
            'cout' => $c['cout'] ?? null, 'erreurs' => $c['erreurs'] ?? [], 'manquantes' => array_map(static fn ($m) => $m['nom'], $c['manquantes'] ?? [])];
    }
    // Le CA en cause, repris de l'analyse gardée.
    $A = vfCache('cinAnalyse', 2 * 86400);
    $ligne = null;
    foreach ((array) ($A['v']['emballages'] ?? []) as $e) { if ((int) $e['id'] === $id) { $ligne = $e; break; } }
    return ['id' => $id, 'nom' => $nom, 'materiaux' => array_values($mat), 'magasins' => $magasins, 'usages' => array_values($usages),
        'ca' => $ligne['ca'] ?? null, 'produits' => $ligne['produits'] ?? [], 'lu' => date('c'), 'source' => '/shops/{id}/packages/' . $id . '/cost · lecture seule'];
}

/** Le routeur du module (shared/public/api/index.php, route()). */
function cinRoute(string $method, string $path): ?array
{
    if ($method !== 'GET' || !str_starts_with($path, '/verification/cout-incomplet')) { return null; }
    return match ($path) {
        '/verification/cout-incomplet' => ep_cout_incomplet(),
        '/verification/cout-incomplet/emballage' => ep_cout_incomplet_emballage(),
        default => null,
    };
}
