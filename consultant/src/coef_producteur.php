<?php

declare(strict_types=1);

/**
 * LE COEFFICIENT PRODUCTEUR — le CA net de la boulangerie-pâtisserie face à ce que le magasin achète chez le
 * producteur (01/01/2027, Sam : « son chiffre d'affaires net de la boulangerie-pâtisserie, donc tarte, quiche,
 * viennoiserie, pain, boulangerie. On ne prend pas le traiteur sauf les quiches, et tu le divises par sa moyenne
 * achetée à l'année » ; la pâtisserie entre dans le périmètre, réponse du 01/01/2027).
 *
 * Le périmètre, en groupes de catégories de TF Buddy : Boulangerie, Viennoiserie, Pâtisserie, Tartes, Quiches.
 * Traiteur dehors — mais les quiches sont leur propre groupe, elles restent dedans. Un groupe au libellé composé
 * (« Tartes · Pâtisserie ») se tranche sur ses parties, et s'il mêle du dedans et du dehors (« Traiteur · Quiches »),
 * sur le nom de la catégorie de la ligne ; ce qui reste indécis ne compte pas et se dit (`caIncertain`).
 *
 * DEUX CHOSES MESURÉES, qui décident de la lecture :
 *  - le CA « net » n'est JAMAIS `sales_net` : TF Buddy l'écrit « TTC × taux » (décision 15 de l'audit complet,
 *    05/12/2026 ; 115 lignes réelles sur 137). Le hors TVA se calcule ligne par ligne, TTC ÷ (1 + taux du produit),
 *    par `tvaCaHtLigne` (shared/src/tva_ligne.php), le taux venant du catalogue du magasin (`phTvaProduits`) puis de
 *    la ligne elle-même ; ce qu'aucun taux ne laisse lire reste à part (`caSansTaux`), jamais estimé en douce ;
 *  - les achats au producteur n'ont AUCUNE route à l'API (`/material-orders`, `/orders`, `/deliveries` : 404 —
 *    consultant/src/commandes.php, shared/src/endpoints.php). Ils se lisent en base, dans la copie que le panel tient :
 *    `material_order_item_delivery_log` (ce qui a été RÉCEPTIONNÉ : `delivered_pack_qty × pack_price`) jointe à
 *    `material_order` (le magasin, le fournisseur). Cette copie s'arrête parfois des mois en arrière : la réponse dit
 *    toujours la première et la dernière livraison lues, et le coefficient se calcule sur les mois que les DEUX
 *    sources couvrent (`moisCommuns`), jamais sur une année complète d'un côté et trois mois de l'autre.
 *
 *   GET /coef-producteur[?shop=3][&mois=12]
 *   → { du, au, mois, perimetre[], fournisseurs[], magasins[{id, nom, caHt, achats, coef, …}], base, source }
 */

require_once __DIR__ . '/../../shared/src/tva_ligne.php';   // le CA hors TVA d'une ligne (décision 15, 05/12/2026)

/** Les groupes du périmètre, normalisés (cfpNorme). La pâtisserie est dedans, le traiteur dehors. */
const CFP_PERIMETRE = ['boulangerie', 'pain', 'viennoiserie', 'patisserie', 'tarte', 'quiche'];
/** Les noms des producteurs, normalisés : réglage `cfpFournisseurs` (une liste de noms), sinon ceux-ci. */
const CFP_FOURNISSEURS = ['slfood', 'ateliervro'];
const CFP_MOIS = 12;            // la fenêtre par défaut : douze mois clos
const CFP_MOIS_MAX = 36;
const CFP_PASSE = 24;           // lectures au panel au plus par appel

/** Un nom de groupe, de catégorie ou de fournisseur, comparable : sans accent, sans pluriel, sans espace. */
function cfpNorme(string $s): string
{
    $n = mb_strtolower(trim($s));
    $n = strtr($n, ['à' => 'a', 'â' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
        'î' => 'i', 'ï' => 'i', 'ô' => 'o', 'ö' => 'o', 'û' => 'u', 'ü' => 'u', 'ù' => 'u', 'ç' => 'c']);
    $n = preg_replace('/[^a-z0-9]+/', '', $n) ?? $n;
    return preg_replace('/s$/', '', $n) ?? $n;
}

/** Les parties d'un libellé composé : « Tartes · Pâtisserie » → ['tarte', 'patisserie']. */
function cfpParties(string $nom): array
{
    $parts = preg_split('/[·\/&+,]|\s-\s/u', $nom) ?: [$nom];
    $out = [];
    foreach ($parts as $p) { $n = cfpNorme((string) $p); if ($n !== '') { $out[] = $n; } }
    return $out ?: [cfpNorme($nom)];
}

/**
 * Une ligne de ventes est-elle dans le périmètre ? 'dans', 'hors' ou 'incertain' (un libellé composé qui mêle les deux
 * et dont la catégorie ne tranche pas : la ligne ne compte nulle part et l'écran le dit).
 *
 * @param list<string> $perimetre groupes normalisés
 */
function cfpClasseLigne(string $groupe, string $categorie, array $perimetre = CFP_PERIMETRE): string
{
    $parts = cfpParties($groupe);
    $dedans = 0; $dehors = 0;
    foreach ($parts as $p) { in_array($p, $perimetre, true) ? $dedans++ : $dehors++; }
    if ($dedans > 0 && $dehors === 0) { return 'dans'; }
    $cat = cfpParties($categorie);
    $catDans = false; $catHors = false;
    foreach ($cat as $c) { if ($c === '') { continue; } in_array($c, $perimetre, true) ? $catDans = true : $catHors = true; }
    if ($dedans === 0) { return $catDans && !$catHors ? 'dans' : 'hors'; }
    // Le groupe mêle les deux (« Traiteur · Quiches ») : la catégorie tranche, sinon on ne décide pas.
    if ($catDans && !$catHors) { return 'dans'; }
    if ($catHors && !$catDans) { return 'hors'; }
    return 'incertain';
}

/** Ramené à l'année : le total des mois couverts × 12 ÷ ces mois. Null sans mois. */
function cfpAnnuel(float $total, int $mois): ?float
{
    return $mois > 0 ? $total / $mois * 12 : null;
}

/** Le coefficient : CA hors TVA ÷ achats. Null sans achats (on ne divise pas par zéro, on le dit). */
function cfpCoef(?float $caHt, ?float $achats): ?float
{
    return ($caHt !== null && $achats !== null && $achats > 0) ? $caHt / $achats : null;
}

/** Les noms de producteurs retenus (réglage `cfpFournisseurs`, sinon CFP_FOURNISSEURS), normalisés. */
function cfpFournisseurs(): array
{
    $v = null;
    try { $v = setting('cfpFournisseurs'); } catch (Throwable $e) { /* sans réglages */ }
    if (!is_array($v) || $v === []) { return CFP_FOURNISSEURS; }
    $out = [];
    foreach ($v as $n) { $k = cfpNorme((string) $n); if ($k !== '') { $out[] = $k; } }
    return $out ?: CFP_FOURNISSEURS;
}

/** Un fournisseur est-il un des producteurs ? Le nom du panel (« SLFood ») comparé aux noms retenus. */
function cfpRetenu(string $nom, array $retenus): bool
{
    $n = cfpNorme($nom);
    if ($n === '') { return false; }
    foreach ($retenus as $r) { if ($n === $r || str_contains($n, $r) || str_contains($r, $n)) { return true; } }
    return false;
}

/** Les mois « AAAA-MM » de la fenêtre qui finit au dernier mois clos. */
function cfpMoisFenetre(int $nb, ?string $au = null): array
{
    $au = $au ?? date('Y-m', strtotime('first day of last month'));
    $liste = [];
    for ($k = $nb - 1; $k >= 0; $k--) { $liste[] = date('Y-m', strtotime($au . '-01 -' . $k . ' month')); }
    return $liste;
}

/* --- le CA hors TVA du périmètre, mois par mois ------------------------------------------------------------------ */

/**
 * Une réponse product-category-groups → le CA du périmètre : hors TVA, TTC, ce qui n'a pas de taux lisible, ce qui
 * reste indécis, et le hors TVA par groupe.
 *
 * @param list<array> $lignes les lignes du panel (group_name, category_name, product_id, sales_value, sales_net)
 * @param array<int, float> $tva  le taux de TVA du catalogue, par produit
 */
function cfpCondense(array $lignes, array $tva, array $perimetre = CFP_PERIMETRE): array
{
    $o = ['ht' => 0.0, 'ttc' => 0.0, 'sansTaux' => 0.0, 'incertain' => 0.0, 'groupes' => []];
    foreach ($lignes as $l) {
        if (!is_array($l)) { continue; }
        $ttc = (float) ($l['sales_value'] ?? 0);
        if ($ttc == 0.0) { continue; }
        $groupe = trim((string) ($l['group_name'] ?? ''));
        $classe = cfpClasseLigne($groupe, trim((string) ($l['category_name'] ?? '')), $perimetre);
        if ($classe === 'incertain') { $o['incertain'] += $ttc; continue; }
        if ($classe !== 'dans') { continue; }
        $pid = (int) ($l['product_id'] ?? 0);
        [$ht] = tvaCaHtLigne($ttc, $l['sales_net'] ?? null, $pid > 0 && isset($tva[$pid]) ? (float) $tva[$pid] : null);
        $o['ttc'] += $ttc;
        if ($ht === null) { $o['sansTaux'] += $ttc; continue; }
        $o['ht'] += $ht;
        $nom = $groupe !== '' ? $groupe : 'Sans groupe';
        $o['groupes'][$nom] = ($o['groupes'][$nom] ?? 0.0) + $ht;
    }
    foreach (['ht', 'ttc', 'sansTaux', 'incertain'] as $k) { $o[$k] = round($o[$k], 2); }
    $o['groupes'] = array_map(static fn ($v) => round($v, 2), $o['groupes']);
    arsort($o['groupes']);
    return $o;
}

/**
 * Le CA du périmètre par magasin et par mois, lu au panel (un relevé par magasin et par mois). Un mois clos est gravé
 * (`cfpM{sid}:{AAAA-MM}`, la même mécanique que les ventes par groupe) ; la fenêtre ne tient pas en un appel, la route
 * dit ce qui reste et l'écran la rappelle.
 *
 * @param list<array{0:int,1:string}> $couples
 * @return array{0: array<string, ?array>, 1: int}
 */
function cfpCaMois(array $couples, int $budget = CFP_PASSE): array
{
    $out = []; $chemins = []; $reste = 0;
    $moisC = date('Y-m');
    foreach ($couples as [$sid, $ym]) {
        $k = $sid . ':' . $ym;
        $cache = setting('cfpM' . $k);
        if (is_array($cache) && isset($cache['c']) && ($ym < $moisC || (int) ($cache['quand'] ?? 0) > time() - 3600)) {
            $out[$k] = (array) $cache['c'];
            continue;
        }
        if (count($chemins) >= $budget) { $reste++; continue; }
        $fin = min(date('Y-m-t', strtotime($ym . '-01')), date('Y-m-d'));
        $chemins[$k] = '/shops/' . $sid . '/statistics/sales/product-category-groups?'
            . http_build_query(['date_from' => $ym . '-01', 'date_to' => $fin]);
    }
    if ($chemins !== []) {
        $res = PanelApi::getParallele($chemins, 8, 40);
        $tvaDe = [];
        foreach ($chemins as $k => $_) {
            $r = $res[$k] ?? null;
            if (!is_array($r)) { $out[$k] = null; continue; }
            $sid = (int) strstr($k, ':', true);
            if (!isset($tvaDe[$sid])) { $tvaDe[$sid] = function_exists('phTvaProduits') ? phTvaProduits($sid) : []; }
            $c = cfpCondense(analyseListe($r), $tvaDe[$sid]);
            try {
                Db::exec('INSERT INTO ceo_app_setting VALUES (?,?) ON DUPLICATE KEY UPDATE value = VALUES(value)',
                    ['cfpM' . $k, json_encode(['quand' => time(), 'c' => $c], JSON_UNESCAPED_UNICODE)]);
            } catch (Throwable $e) { /* relu la prochaine fois */ }
            $out[$k] = $c;
        }
    }
    return [$out, $reste];
}

/* --- les achats chez le producteur, en base ----------------------------------------------------------------------- */

/** Le nom de la table des fournisseurs du panel : il varie selon les versions, on le cherche (cf. commandes.php). */
function cfpTableFournisseurs(): ?string
{
    try {
        foreach (Db::rows("SELECT TABLE_NAME n FROM information_schema.TABLES
                            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE 'material\\_supplier%'
                            ORDER BY CHAR_LENGTH(TABLE_NAME) LIMIT 1") as $r) { return (string) $r['n']; }
    } catch (Throwable $e) { /* on se passera du nom */ }
    return null;
}

/** Les colonnes d'une table de la base, pour ne jamais deviner un nom de champ. */
function cfpColonnes(string $table): array
{
    try {
        $c = [];
        foreach (Db::rows('SELECT COLUMN_NAME n FROM information_schema.COLUMNS
                            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$table]) as $r) { $c[] = (string) $r['n']; }
        return $c;
    } catch (Throwable $e) { return []; }
}

/**
 * Ce qu'un magasin a reçu du producteur, mois par mois, d'après la copie du panel. Rend aussi ce que cette copie
 * couvre (première et dernière livraison, toutes dates confondues) et les autres fournisseurs de la fenêtre, avec leur
 * montant : si le producteur y porte un autre nom, on le voit tout de suite.
 */
function cfpAchats(int $sid, string $duJour, string $auJour): array
{
    $o = ['parMois' => [], 'parFournisseur' => [], 'autres' => [], 'total' => 0.0,
        'premier' => null, 'dernier' => null, 'lignes' => 0];
    $cols = cfpColonnes('material_order_item_delivery_log');
    if ($cols === []) { return $o + ['indispo' => true, 'motif' => 'la table des livraisons (material_order_item_delivery_log) n’est pas dans cette base']; }
    foreach (['id_order', 'delivered_pack_qty', 'pack_price', 'created_at'] as $c) {
        if (!in_array($c, $cols, true)) { return $o + ['indispo' => true, 'motif' => 'la colonne ' . $c . ' manque à material_order_item_delivery_log']; }
    }
    $tf = cfpTableFournisseurs();
    $noms = [];
    if ($tf !== null) {
        try { foreach (Db::rows("SELECT id, name FROM `$tf`") as $f) { $noms[(int) $f['id']] = (string) $f['name']; } }
        catch (Throwable $e) { /* sans les noms, tout ira dans « autres » */ }
    }
    try {
        $rows = Db::rows("SELECT /*+ MAX_EXECUTION_TIME(8000) */ DATE_FORMAT(d.created_at, '%Y-%m') ym,
                                 o.id_supplier fid, ROUND(SUM(d.delivered_pack_qty * d.pack_price), 2) valeur
                            FROM material_order_item_delivery_log d
                            JOIN material_order o ON o.id = d.id_order
                           WHERE o.id_shop = ? AND d.created_at >= ? AND d.created_at < ?
                           GROUP BY ym, o.id_supplier", [$sid, $duJour . ' 00:00:00', $auJour . ' 00:00:00']);
    } catch (Throwable $e) {
        return $o + ['indispo' => true, 'motif' => mb_substr($e->getMessage(), 0, 160)];
    }
    $retenus = cfpFournisseurs();
    foreach ($rows as $r) {
        $nom = $noms[(int) $r['fid']] ?? ('Fournisseur ' . (int) $r['fid']);
        $v = (float) $r['valeur'];
        if (!cfpRetenu($nom, $retenus)) {
            $o['autres'][$nom] = round(($o['autres'][$nom] ?? 0.0) + $v, 2);
            continue;
        }
        $ym = (string) $r['ym'];
        $o['parMois'][$ym] = round(($o['parMois'][$ym] ?? 0.0) + $v, 2);
        $o['parFournisseur'][$nom] = round(($o['parFournisseur'][$nom] ?? 0.0) + $v, 2);
        $o['total'] = round($o['total'] + $v, 2);
    }
    ksort($o['parMois']);
    arsort($o['parFournisseur']);
    arsort($o['autres']);
    try {
        $t = Db::rows('SELECT /*+ MAX_EXECUTION_TIME(8000) */ MIN(d.created_at) premier, MAX(d.created_at) dernier, COUNT(*) lignes
                         FROM material_order_item_delivery_log d JOIN material_order o ON o.id = d.id_order
                        WHERE o.id_shop = ?', [$sid])[0] ?? [];
        $o['premier'] = $t['premier'] ?? null;
        $o['dernier'] = $t['dernier'] ?? null;
        $o['lignes'] = (int) ($t['lignes'] ?? 0);
    } catch (Throwable $e) { /* la couverture n'est pas dite, le reste tient */ }
    return $o;
}

/* --- la route ------------------------------------------------------------------------------------------------------ */

function ep_coef_producteur(): array
{
    $nb = (int) ($_GET['mois'] ?? CFP_MOIS);
    if ($nb < 1 || $nb > CFP_MOIS_MAX) { $nb = CFP_MOIS; }
    $mois = cfpMoisFenetre($nb);
    $unSeul = isset($_GET['shop']) && ctype_digit((string) $_GET['shop']) ? (int) $_GET['shop'] : 0;
    if (!PanelApi::configured()) { return ['indispo' => true, 'motif' => 'API du panel non configurée.']; }

    $magasins = [];
    foreach (analyseListe(PanelApi::consultantShops() ?? []) as $sh) {
        $id = (int) ($sh['id'] ?? 0);
        if ($id <= 0 || ($unSeul > 0 && $id !== $unSeul)) { continue; }
        $magasins[$id] = trim((string) ($sh['representative_name'] ?? ($sh['name'] ?? ('Magasin ' . $id))));
    }
    $couples = [];
    foreach ($magasins as $id => $_) { foreach ($mois as $ym) { $couples[] = [$id, $ym]; } }
    [$lu, $reste] = cfpCaMois($couples);

    $duJour = $mois[0] . '-01';
    $auJour = date('Y-m-d', strtotime(end($mois) . '-01 +1 month'));
    $sorties = []; $illisibles = [];
    foreach ($magasins as $id => $nom) {
        $ca = ['ht' => 0.0, 'ttc' => 0.0, 'sansTaux' => 0.0, 'incertain' => 0.0, 'groupes' => [], 'mois' => []];
        foreach ($mois as $ym) {
            $c = $lu[$id . ':' . $ym] ?? null;
            if ($c === null) { $illisibles[] = $id . ':' . $ym; continue; }
            $ca['mois'][$ym] = (float) ($c['ht'] ?? 0);
            foreach (['ht', 'ttc', 'sansTaux', 'incertain'] as $k) { $ca[$k] += (float) ($c[$k] ?? 0); }
            foreach ((array) ($c['groupes'] ?? []) as $g => $v) { $ca['groupes'][$g] = ($ca['groupes'][$g] ?? 0.0) + (float) $v; }
        }
        arsort($ca['groupes']);
        $ac = cfpAchats($id, $duJour, $auJour);
        // Le coefficient se calcule sur les mois que les DEUX sources couvrent : un an de CA contre trois mois
        // d'achats ne veut rien dire.
        $communs = array_values(array_filter($mois, static fn ($ym) => isset($ca['mois'][$ym]) && ($ac['parMois'][$ym] ?? 0) > 0));
        $caC = 0.0; $acC = 0.0;
        foreach ($communs as $ym) { $caC += $ca['mois'][$ym]; $acC += (float) $ac['parMois'][$ym]; }
        $sorties[] = [
            'id' => (string) $id, 'nom' => $nom,
            'caHt' => round($ca['ht'], 2), 'caTtc' => round($ca['ttc'], 2),
            'caSansTaux' => round($ca['sansTaux'], 2), 'caIncertain' => round($ca['incertain'], 2),
            'caMois' => count($ca['mois']), 'parGroupe' => array_map(static fn ($v) => round($v, 2), $ca['groupes']),
            'achats' => round((float) $ac['total'], 2), 'achatsMois' => count($ac['parMois']),
            'achatsParFournisseur' => $ac['parFournisseur'], 'achatsAutres' => array_slice($ac['autres'], 0, 8, true),
            'achatsPremier' => $ac['premier'], 'achatsDernier' => $ac['dernier'],
            'achatsIndispo' => !empty($ac['indispo']), 'achatsMotif' => $ac['motif'] ?? null,
            'moisCommuns' => count($communs), 'caHtCommun' => round($caC, 2), 'achatsCommun' => round($acC, 2),
            'coef' => ($c2 = cfpCoef($caC, $acC)) !== null ? round($c2, 2) : null,
            'caHtAn' => ($v1 = cfpAnnuel($caC, count($communs))) !== null ? round($v1, 2) : null,
            'achatsAn' => ($v2 = cfpAnnuel($acC, count($communs))) !== null ? round($v2, 2) : null,
        ];
    }
    return ['du' => $mois[0], 'au' => end($mois), 'mois' => $mois,
        'perimetre' => ['Boulangerie', 'Viennoiserie', 'Pâtisserie', 'Tartes', 'Quiches'],
        'fournisseurs' => cfpFournisseurs(), 'magasins' => $sorties,
        'reste' => $reste, 'illisibles' => $illisibles,
        'source' => 'CA : ventes du panel par groupe de catégories (product-category-groups), hors TVA ligne par ligne '
            . '(TTC ÷ 1 + taux du produit, jamais sales_net) · achats : la copie du panel en base '
            . '(material_order_item_delivery_log × material_order), aucune route d’API ne les rend · '
            . 'le coefficient porte sur les mois couverts par les deux sources'];
}
