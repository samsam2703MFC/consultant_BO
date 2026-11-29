<?php
declare(strict_types=1);

/**
 * PRODUITS › CATÉGORIES ET SECTIONS (29/11/2026 ; maquette consultant/docs/maquettes/categories-sections/). Sam : « phase 2 :
 * fais un formulaire de travail avec les API vers TF Buddy » — rattacher chaque catégorie de produits à sa section (sa zone
 * de production, `id_production_area`), pour que le planning par section de Mon équipe sache ce que chaque section vend
 * (« les produits sont reliés par catégorie et les catégories par secteur »). Mesuré le 29/11/2026 : 24 catégories qui
 * vendent n'ont pas de zone, 26,5 % du CA du réseau sur 8 semaines.
 *
 *   GET  /produits/categories-sections[?rafraichir=1] — les catégories de la marque (/product-categories), leurs ventes des
 *        8 dernières semaines dans tout le réseau (/shops/{id}/statistics/sales/product-category-groups, rattachées par
 *        l'identifiant de la catégorie : deux catégories portent le même nom, « Cake » et « Tartes » ; leurs produits se
 *        lisent alors par /product-categories/{id}/products), la part des ventes qui a une zone, les zones. Gardé une heure.
 *   POST /produits/categories-sections {changements: [{id, zone}], compte?: "admin"} — chaque catégorie écrite dans TF Buddy
 *        (PATCH /product-categories/{id} {id_production_area}), puis la liste relue : une zone ne compte qu'une fois
 *        constatée. Le swagger ne décrit pas ce corps : si TF Buddy l'ignore ou le refuse, la réponse le dit.
 * Le siège seul (la session de la console franchisé n'ouvre pas /produits/*).
 */

const CSE_JOURS = 56;          // les ventes : les 8 dernières semaines, finies hier
const CSE_GARDE = 3600;        // la lecture se garde une heure
const CSE_MAX = 100;           // changements au plus par envoi

/**
 * Le calcul (pur) : chaque catégorie avec ses ventes, la part des ventes qui a une zone, les zones.
 * @param list<array> $cats       /product-categories
 * @param list<array> $lignes     les lignes des ventes par produit (category_name, group_name, product_id, sales_value TTC)
 * @param array<int, list<int>> $produitsDe les produits des catégories dont le nom est en double : [id => [product_id…]]
 */
function cseCalcul(array $cats, array $lignes, array $produitsDe): array
{
    $C = []; $ids = [];
    foreach ($cats as $c) {
        $id = (int) ($c['id'] ?? 0);
        if ($id <= 0) { continue; }
        $z = isset($c['id_production_area']) && (int) $c['id_production_area'] > 0 ? (int) $c['id_production_area'] : null;
        $C[$id] = ['id' => $id, 'nom' => (string) ($c['name'] ?? ''), 'groupe' => null, 'actif' => !empty($c['is_active']), 'zone' => $z,
            'zoneNom' => $z !== null ? (string) ($c['production_area_name'] ?? '') : null, 'ca' => 0.0, 'produits' => [], 'ambigu' => false];
        $ids[$C[$id]['nom']][] = $id;
    }
    $total = 0.0;
    foreach ($lignes as $l) {
        $v = (float) ($l['sales_value'] ?? 0);
        $total += $v;
        $L = $ids[(string) ($l['category_name'] ?? '')] ?? [];
        if ($L === []) { continue; }   // une catégorie que la liste ne connaît pas : comptée sans zone
        $pid = (int) ($l['product_id'] ?? 0);
        $id = $L[0]; $ambigu = false;
        if (count($L) > 1) {
            $trouve = array_values(array_filter($L, static fn ($i) => in_array($pid, $produitsDe[$i] ?? [], true)));
            if ($trouve !== []) { $id = $trouve[0]; } else { $ambigu = true; }
        }
        $C[$id]['ca'] += $v;
        $C[$id]['produits'][$pid] = true;
        $C[$id]['ambigu'] = $C[$id]['ambigu'] || $ambigu;
        if (!empty($l['group_name'])) { $C[$id]['groupe'] = (string) $l['group_name']; }
    }
    $avec = 0.0; $zones = [];
    foreach ($C as $c) {
        if ($c['zone'] !== null) { $avec += $c['ca']; $zones[$c['zone']] = $c['zoneNom']; }
    }
    $out = [];
    foreach ($C as $c) {
        $out[] = ['id' => $c['id'], 'nom' => $c['nom'], 'groupe' => $c['groupe'], 'actif' => $c['actif'], 'zone' => $c['zone'], 'zoneNom' => $c['zoneNom'],
            'ca' => round($c['ca'], 2), 'part' => $total > 0 ? round($c['ca'] / $total * 100, 2) : 0.0, 'produits' => count($c['produits']), 'ambigu' => $c['ambigu']];
    }
    usort($out, static fn ($a, $b) => $b['ca'] <=> $a['ca'] ?: strnatcasecmp($a['nom'], $b['nom']));
    $Z = [];
    foreach ($zones as $id => $nom) { $Z[] = ['id' => $id, 'nom' => $nom]; }
    usort($Z, static fn ($a, $b) => strnatcasecmp($a['nom'], $b['nom']));
    return ['categories' => $out, 'zones' => $Z, 'total' => round($total, 2), 'avecZone' => round($avec, 2),
        'couverture' => $total > 0 ? round($avec / $total * 100, 1) : 0.0];
}

/** Les catégories de la marque telles que TF Buddy les rend, ou null. */
function cseCategories(): ?array
{
    $r = PanelApi::get('/product-categories');
    $L = analyseListe($r);
    return $L === [] ? null : $L;
}

/**
 * Les ventes par produit des 8 dernières semaines, magasin par magasin, par l'API (/shops/{id}/statistics/sales/
 * product-category-groups) ; $extra : d'autres lectures de l'API faites dans le même lot ([clé => chemin]).
 * Rend {lignes, magasins (lus), periode {du, au}, extra [clé => corps|null]}. Sert aussi la complétude de l'ERP.
 */
function cseVentes(array $extra = []): array
{
    $au = date('Y-m-d', strtotime('-1 day')); $du = date('Y-m-d', strtotime($au . ' -' . (CSE_JOURS - 1) . ' days'));
    $chemins = [];
    foreach (analyseListe(PanelApi::consultantShops() ?? []) as $s) {
        $id = (int) ($s['id'] ?? 0);
        if ($id > 0) { $chemins['v' . $id] = '/shops/' . $id . '/statistics/sales/product-category-groups?' . http_build_query(['date_from' => $du, 'date_to' => $au]); }
    }
    foreach ($extra as $k => $c) { $chemins['x' . $k] = $c; }
    $res = $chemins === [] ? [] : PanelApi::getParallele($chemins, 6);
    $lignes = []; $lus = 0; $x = [];
    foreach ($res as $k => $r) {
        if ($k[0] === 'v' && is_array($r)) { $lus++; foreach (analyseListe($r) as $l) { if (is_array($l)) { $l['shop'] = (int) substr($k, 1); $lignes[] = $l; } } }
        if ($k[0] === 'x') { $x[substr($k, 1)] = $r; }
    }
    return ['lignes' => $lignes, 'magasins' => $lus, 'periode' => ['du' => $du, 'au' => $au], 'extra' => $x];
}

/** La lecture complète (sans la garde). */
function cseDonnees(): array
{
    if (!class_exists('PanelApi') || !PanelApi::configured()) { return ['error' => 'compte du panel non configuré']; }
    $cats = cseCategories();
    if ($cats === null) { return ['error' => 'TF Buddy n’a pas rendu les catégories : ' . (PanelApi::$lastError ?? 'pas de réponse')]; }
    // Les produits des seules catégories dont le nom est en double : leurs ventes se rattachent par le produit.
    $noms = array_count_values(array_map(static fn ($c) => (string) ($c['name'] ?? ''), $cats));
    $extra = [];
    foreach ($cats as $c) { if (($noms[(string) ($c['name'] ?? '')] ?? 0) > 1) { $extra[(int) $c['id']] = '/product-categories/' . (int) $c['id'] . '/products'; } }
    $V = cseVentes($extra);
    $produitsDe = [];
    foreach ($V['extra'] as $id => $r) { if (is_array($r)) { $produitsDe[(int) $id] = array_map(static fn ($p) => (int) ($p['id'] ?? $p['product_id'] ?? 0), analyseListe($r)); } }
    return cseCalcul($cats, $V['lignes'], $produitsDe) + ['periode' => $V['periode'], 'magasins' => $V['magasins'], 'lu' => date('c')];
}

/** GET /produits/categories-sections[?rafraichir=1] */
function ep_produits_categories_sections(): array
{
    $g = setting('cseDonnees');
    if (empty($_GET['rafraichir']) && is_array($g) && is_array($g['r'] ?? null) && time() - (int) ($g['le'] ?? 0) <= CSE_GARDE) { return $g['r']; }
    $r = cseDonnees();
    if (isset($r['error'])) { http_response_code(502); return $r; }
    try { Db::exec('INSERT INTO ceo_app_setting VALUES (?,?) ON DUPLICATE KEY UPDATE value = VALUES(value)', ['cseDonnees', json_encode(['le' => time(), 'r' => $r])]); }
    catch (Throwable $e) { /* sans garde : relu la prochaine fois */ }
    return $r;
}

/** POST /produits/categories-sections {changements: [{id, zone}]} — écrit, relit, constate. */
function wr_produits_categories_sections(): array
{
    $L = body()['changements'] ?? null;
    $err = static function (string $m): array { http_response_code(422); return ['error' => $m]; };
    if (!is_array($L) || !array_is_list($L) || $L === [] || count($L) > CSE_MAX) { return $err('changements : de 1 à ' . CSE_MAX . ' catégories, [{id, zone}]'); }
    $cats = cseCategories();
    if ($cats === null) { http_response_code(502); return ['error' => 'TF Buddy n’a pas rendu les catégories : rien n’est écrit']; }
    $parId = []; foreach ($cats as $c) { $parId[(int) ($c['id'] ?? 0)] = $c; }
    $zones = array_column(cseCalcul($cats, [], [])['zones'], 'nom', 'id');
    // Les zones que TF Buddy liste lui-même, si ce compte peut les lire.
    foreach (analyseListe(PanelApi::get('/shops/production-areas')) as $z) { if (is_array($z) && (int) ($z['id'] ?? 0) > 0) { $zones[(int) $z['id']] ??= (string) ($z['name'] ?? ''); } }
    $vus = [];
    foreach ($L as $i => $x) {
        $id = $x['id'] ?? null; $z = $x['zone'] ?? null;
        if (!is_int($id) || !isset($parId[$id])) { return $err('changement ' . ($i + 1) . ' : catégorie inconnue de TF Buddy'); }
        if (!is_int($z) || !isset($zones[$z])) { return $err('changement ' . ($i + 1) . ' : zone inconnue'); }
        if (isset($vus[$id])) { return $err('la catégorie ' . $id . ' est deux fois dans la liste'); }
        $vus[$id] = true;
    }
    $envois = [];
    foreach ($L as $x) { $envois[$x['id']] = PanelApi::requete('PATCH', '/product-categories/' . $x['id'], ['id_production_area' => $x['zone']]); }
    $relu = []; foreach (cseCategories() ?? [] as $c) { $relu[(int) ($c['id'] ?? 0)] = $c; }
    $out = []; $tous = true;
    foreach ($L as $x) {
        $id = $x['id']; $avant = isset($parId[$id]['id_production_area']) && (int) $parId[$id]['id_production_area'] > 0 ? (int) $parId[$id]['id_production_area'] : null;
        $e = $envois[$id];
        $apres = isset($relu[$id]['id_production_area']) && (int) $relu[$id]['id_production_area'] > 0 ? (int) $relu[$id]['id_production_area'] : null;
        $ok = $e['code'] >= 200 && $e['code'] < 300 && $apres === $x['zone'];
        $erreur = $e['erreur'] ?? null;
        if ($erreur === null && !$ok) { $erreur = $relu === [] ? 'catégories non relues : à vérifier' : 'TF Buddy a répondu ' . $e['code'] . ', mais la catégorie relue n’a pas cette zone'; }
        $tous = $tous && $ok;
        $out[] = ['id' => $id, 'nom' => (string) ($parId[$id]['name'] ?? ''), 'avant' => $avant, 'voulu' => $x['zone'], 'apres' => $apres, 'ok' => $ok, 'code' => $e['code'], 'erreur' => $ok ? null : $erreur,
            'reponse' => $ok ? null : $e['data']];
        if ($ok) {
            try { journalAdd('Siège', 'Produits', null, 'Catégories et sections : « ' . ($parId[$id]['name'] ?? $id) . ' » → ' . $zones[$x['zone']] . ' (TF Buddy, relu)'); }
            catch (Throwable $e2) { /* le journal ne bloque pas */ }
        }
    }
    try { Db::exec('DELETE FROM ceo_app_setting WHERE `key` = ?', ['cseDonnees']); } catch (Throwable $e) { /* relu dans l'heure */ }
    return ['ok' => $tous, 'resultats' => $out];
}
