<?php

declare(strict_types=1);

/**
 * Analyse produits × magasins — full endpoints.
 *
 * La grille d'entrée (chaque référence, où elle se vend, mini-courbe par
 * magasin) et la fiche de vie d'un produit se nourrissent de la seule route
 * /shops/{id}/statistics/sales/product-category-groups?date_from&date_to,
 * lue par TRANCHES : semaines pour 1-6 mois, mois pour 12 — le « graphique
 * fin » sans noyer l'API. Une tranche se garde (ceo_app_setting.apB…) : pour
 * de bon si elle a été lue 7 jours après sa fin, sinon une heure
 * (apTrancheValable).
 */

// La durée de vie d'une lecture de ventes gardée, la même pour tout le cockpit (ventesGardeValable).
require_once __DIR__ . '/../../shared/src/ventes_garde.php';
// Le CA hors TVA d'une ligne de ventes : TTC ÷ (1 + taux du produit), jamais `sales_net` (tvaTauxLigne, tvaCaHtLigne).
require_once __DIR__ . '/../../shared/src/tva_ligne.php';

/** La marque d'une tranche gardée : 1, le coût incomplet (index 4) ; 2, le taux de TVA lu sur les lignes (index 5). */
const AP_TRANCHE_V = 2;

/**
 * La tranche gardée sert-elle encore ? Une tranche finie peut encore changer chez TF Buddy les jours qui suivent : une
 * remise de facture, une correction faite après coup (audit du 04/12/2026, bloquant 1 : Gosselies, le 03/12/2026,
 * 3 137,30 € gardés contre 2 938,16 € chez TF Buddy et au rapport du jour ; « Plateau mini sandwiches » 484,00 € gardés,
 * 305,80 € relus). Elle ne se garde pour de bon que lue VENTES_SURE (7 jours) au moins après la fin de `$au` (minuit qui
 * le suit) ; avant, elle se relit au plus toutes les heures. La règle porte sur `quand`, l'heure de lecture gardée avec
 * chaque tranche : celles gravées avant elle (« close » dès le lendemain) sont relues une fois, puis gardées pour de
 * bon ; rien à purger à la main.
 */
function apTrancheValable(mixed $cache, string $au, ?int $maintenant = null): bool
{
    if (!is_array($cache) || !isset($cache['p']) || !is_array($cache['p'])) { return false; }
    return ventesGardeValable($cache['quand'] ?? 0, $au, VENTES_RELUE, $maintenant);
}

/** Les tranches de la période : [du, au, libellé], du plus ancien au plus récent. */
function apTranches(int $mois): array
{
    $out = [];
    if ($mois <= 6) {
        // Des SEMAINES pleines (lundi → dimanche), la dernière coupée à aujourd'hui.
        $lundi = strtotime('monday this week');
        $n = (int) ceil($mois * 30.5 / 7);
        for ($i = $n - 1; $i >= 0; $i--) {
            $du = date('Y-m-d', strtotime("-$i week", $lundi));
            $au = min(date('Y-m-d', strtotime($du . ' +6 days')), date('Y-m-d'));
            $out[] = [$du, $au, 'S' . date('W', strtotime($du))];
        }
    } else {
        for ($i = 11; $i >= 0; $i--) {
            $t = strtotime(date('Y-m-01') . " -$i month");
            $du = date('Y-m-01', $t);
            $au = min(date('Y-m-t', $t), date('Y-m-d'));
            $out[] = [$du, $au, strftime_fr($t, 'M')];
        }
    }
    return $out;
}

/**
 * Condense une réponse product-category-groups : pid → [nom, cat, qté, CA, coût incomplet, taux de TVA lu].
 * Le coût incomplet (05/12/2026, audit complet, part 5, B1) : 1 quand TF Buddy marque le coût de la recette incomplet
 * (`margin_status` COST_INCOMPLETE ou `cost_unknown`), 0 quand il le dit complet, null quand la ligne n'en dit rien.
 * Le taux de TVA lu (05/12/2026, décision 15, variante B) : celui que les lignes vendues du produit laissent lire
 * (tvaTauxLigne : `sales_net` sur `sales_value`, ÷ (1 + t) ou × (1 − t) de 6, 12 ou 21 %), null si une ligne ne dit rien
 * ou si deux lignes ne disent pas le même. Il ne sert que pour un produit dont le catalogue ne donne pas le taux ;
 * `sales_net` lui-même n'est pas gardé (TF Buddy l'écrit « TTC × taux » : il n'est jamais le CA HT).
 */
function apCondense(array $r): array
{
    $p = []; $tva = [];   // $tva : pid → le taux lu, false dès qu'une ligne vendue ne dit rien ou dit autre chose
    foreach (analyseListe($r) as $l) {
        $pid = (int) ($l['product_id'] ?? 0);
        if ($pid <= 0) { continue; }
        if (!isset($p[$pid])) {
            $p[$pid] = [trim((string) ($l['product_name'] ?? ('Produit ' . $pid))),
                trim((string) ($l['category_name'] ?? '')), 0.0, 0.0, null, null];
        }
        $p[$pid][2] += (float) ($l['sold_qty'] ?? 0);
        $ttc = (float) ($l['sales_value'] ?? ($l['total_earning'] ?? 0));
        $p[$pid][3] += $ttc;
        if ($ttc != 0.0 && ($tva[$pid] ?? null) !== false) {
            $t = is_numeric($l['sales_net'] ?? null) ? tvaTauxLigne($ttc, (float) $l['sales_net']) : null;
            $tva[$pid] = $t === null || (isset($tva[$pid]) && $tva[$pid] !== $t) ? false : $t;
        }
        $statut = strtoupper(trim((string) ($l['margin_status'] ?? '')));
        if ($statut === 'COST_INCOMPLETE' || !empty($l['cost_unknown'])) { $p[$pid][4] = 1; }
        elseif (($statut !== '' || array_key_exists('cost_unknown', $l)) && $p[$pid][4] === null) { $p[$pid][4] = 0; }
    }
    foreach ($tva as $pid => $t) { if ($t !== false) { $p[$pid][5] = $t; } }
    return $p;
}

/**
 * Le taux de TVA que les lignes de ventes laissent lire pour chaque produit, d'après les tranches lues (apTranches2 avec
 * le statut) : pid → %. Les tranches qui en disent quelque chose doivent dire le même ; sinon le produit n'y est pas
 * (05/12/2026, décision 15, variante B : le taux d'un produit que le catalogue ne connaît pas).
 * @param array<int,?array> $tranches
 */
function apTauxLus(array $tranches): array
{
    $taux = [];
    foreach ($tranches as $p) {
        if (!is_array($p)) { continue; }
        foreach ($p as $pid => $x) {
            if (!isset($x[5]) || !is_numeric($x[5])) { continue; }
            $pid = (int) $pid; $t = (float) $x[5];
            $taux[$pid] = isset($taux[$pid]) && $taux[$pid] !== $t ? false : $t;
        }
    }
    return array_filter($taux, static fn ($t) => $t !== false);
}

/**
 * Les coûts de recette que TF Buddy dit incomplets, d'après les tranches lues (apTranches2 avec le statut) : pid → true.
 * La tranche la plus récente qui en dit quelque chose l'emporte (05/12/2026, audit complet, part 5, B1).
 * @param array<int,?array> $tranches  du plus ancien au plus récent
 */
function apCoutsIncomplets(array $tranches): array
{
    $etat = [];
    foreach ($tranches as $p) {
        if (!is_array($p)) { continue; }
        foreach ($p as $pid => $x) { if (isset($x[4])) { $etat[(int) $pid] = (int) $x[4] === 1; } }
    }
    return array_filter($etat);
}

/**
 * Les catégories DÉSACTIVÉES du catalogue, par nom minuscule.
 *
 * `/product-categories` porte `is_active` : une catégorie retirée du
 * catalogue continue de traîner dans l'historique des ventes (bases, cartons
 * B2B, gammes arrêtées) et fausserait toute comparaison d'assortiment. On
 * garde la liste six heures ; si la route ne répond pas, on ne filtre RIEN —
 * mieux vaut une analyse large qu'une analyse amputée en silence.
 *
 * @return array<string, true>|null  null = liste indisponible, ne pas filtrer
 */
function apCategoriesInactives(): ?array
{
    static $memo = false;
    if ($memo !== false) { return $memo; }
    $cache = setting('apCatInactives');
    if (is_array($cache) && isset($cache['quand'], $cache['noms'])
        && (int) $cache['quand'] > time() - 21600) {
        return $memo = array_fill_keys((array) $cache['noms'], true);
    }
    $r = PanelApi::toutes('/product-categories');   // toutes les pages (28/11/2026)
    if ($r === []) { return $memo = null; }
    $noms = [];
    foreach (analyseListe($r) as $c) {
        $nom = mb_strtolower(trim((string) ($c['name'] ?? '')));
        if ($nom === '') { continue; }
        if (isset($c['is_active']) && !(int) $c['is_active']) { $noms[] = $nom; }
    }
    Db::exec('INSERT INTO ceo_app_setting VALUES (?,?) ON DUPLICATE KEY UPDATE value = VALUES(value)',
        ['apCatInactives', json_encode(['quand' => time(), 'noms' => $noms], JSON_UNESCAPED_UNICODE)]);
    return $memo = array_fill_keys($noms, true);
}

/**
 * Les tranches demandées, pour PLUSIEURS couples magasin × période à la fois :
 * cache d'abord, puis un seul voyage parallèle pour les manquantes. Une tranche
 * lue 7 jours après sa fin se garde pour de bon ; les autres (celle en cours, les
 * jours qui suivent sa fin) se relisent au plus toutes les heures
 * (apTrancheValable). Une tranche que l'API n'a pas servie vaut null : jamais
 * l'ancienne lecture à sa place, qui peut être fausse.
 *
 * Avec `$avecStatut` (05/12/2026, audit complet, part 5, B1) : chaque produit porte aussi, à l'index 4, le coût incomplet
 * de TF Buddy et, à l'index 5, le taux de TVA lu sur ses lignes (apCondense ; décision 15, variante B) ; une tranche gardée
 * avant ces règles (une marque `ms` sous AP_TRANCHE_V) est relue une fois, gardée telle quelle si TF Buddy ne répond pas.
 *
 * @param array<int,array{0:int,1:string,2:string}> $couples [sid, du, au]
 * @return array<string,?array>  clé « sid:du » → pid → [nom, cat, qté, CA, coût incomplet, taux de TVA lu]
 */
function apTranches2(array $couples, bool $avecStatut = false): array
{
    $out = []; $chemins = []; $ancien = [];
    foreach ($couples as [$sid, $du, $au]) {
        $k = $sid . ':' . $du;
        $cache = setting('apB' . $sid . ':' . $du . ':' . $au);
        if (apTrancheValable($cache, $au)) {
            if (!$avecStatut || (int) ($cache['ms'] ?? 0) >= AP_TRANCHE_V) { $out[$k] = $cache['p']; continue; }
            $ancien[$k] = $cache['p'];   // valable, mais sans le statut ou le taux lu : relue une fois, gardée si TF Buddy ne répond pas
        }
        $chemins[$k] = '/shops/' . $sid . '/statistics/sales/product-category-groups?'
            . http_build_query(['date_from' => $du, 'date_to' => $au]);
    }
    if ($chemins !== []) {
        $res = PanelApi::getParallele($chemins, 8);
        foreach ($couples as [$sid, $du, $au]) {
            $k = $sid . ':' . $du;
            if (isset($out[$k]) || !isset($chemins[$k])) { continue; }
            $r = $res[$k] ?? null;
            if (!is_array($r)) { $out[$k] = $ancien[$k] ?? null; continue; }
            $p = apCondense($r);
            Db::exec('INSERT INTO ceo_app_setting VALUES (?,?) ON DUPLICATE KEY UPDATE value = VALUES(value)',
                ['apB' . $sid . ':' . $du . ':' . $au,
                 json_encode(['quand' => time(), 'p' => $p, 'ms' => AP_TRANCHE_V], JSON_UNESCAPED_UNICODE)]);
            $out[$k] = $p;
        }
    }
    // Le tri des catégories désactivées se fait à la LECTURE, pas à la mise en
    // cache : les tranches gravées avant cette règle en profitent aussi, sans
    // qu'il faille les rejeter.
    $morte = apCategoriesInactives();
    if ($morte !== null && $morte !== []) {
        foreach ($out as $k => $p) {
            if (!is_array($p)) { continue; }
            foreach ($p as $pid => $x) {
                if (isset($morte[mb_strtolower(trim((string) $x[1]))])) { unset($out[$k][$pid]); }
            }
        }
    }
    return $out;
}

/**
 * Les dates d'un suivi jour par jour : les `$n` derniers jours jusqu'à aujourd'hui, ou, avec
 * `$jour` (1 = lundi … 7 = dimanche), les `$n` derniers de ce jour-là. Du plus ancien au plus récent.
 */
function apDatesJours(int $jour, int $n, string $auj): array
{
    $d = $auj;
    if ($jour > 0) { while ((int) date('N', strtotime($d . ' 12:00:00')) !== $jour) { $d = date('Y-m-d', strtotime($d . ' 12:00:00 -1 day')); } }
    $out = [];
    for ($i = 0; $i < $n; $i++) { $out[] = $d; $d = date('Y-m-d', strtotime($d . ' 12:00:00 ' . ($jour > 0 ? '-7 days' : '-1 day'))); }
    return array_reverse($out);
}

/**
 * GET /analyse/produits/jours?pid=1540001[&jour=3][&n=6] — une référence jour par jour (demande du
 * 05/10/2026 : « les 6 derniers mercredis d'un magasin, pour évaluer les promotions »). Sans
 * `jour` : les `n` derniers jours (14 par défaut, 7 à 28) ; avec : les `n` derniers de ce jour de
 * la semaine (6 par défaut, 2 à 12). Mêmes lectures que la grille (product-category-groups),
 * une par magasin et par jour, gardées comme elle (apTrancheValable). Les promotions des jours creux
 * (mar_promo, hors brouillons) actives ces jours-là sont jointes, magasin par magasin.
 */
function ep_analyse_produits_jours(): array
{
    if (!PanelApi::configured()) { return ['indispo' => true, 'motif' => 'compte panel non configuré (Mon compte)']; }
    $pid = (int) ($_GET['pid'] ?? 0);
    if ($pid <= 0) { http_response_code(400); return ['error' => 'référence manquante']; }
    $jour = (int) ($_GET['jour'] ?? 0);
    if ($jour < 0 || $jour > 7) { $jour = 0; }
    $n = (int) ($_GET['n'] ?? ($jour > 0 ? 6 : 14));
    $n = $jour > 0 ? max(2, min(12, $n)) : max(7, min(28, $n));
    @set_time_limit(120);
    $auj = date('Y-m-d');
    $dates = apDatesJours($jour, $n, $auj);
    $shops = [];
    foreach (Db::rows('SELECT id, name FROM shops WHERE active = 1 ORDER BY name') as $s) { $shops[(int) $s['id']] = (string) $s['name']; }
    $couples = [];
    foreach (array_keys($shops) as $sid) { foreach ($dates as $d) { $couples[] = [$sid, $d, $d]; } }
    $lu = apTranches2($couples);
    $par = []; $muets = 0; $nom = null; $cat = null;
    foreach (array_keys($shops) as $sid) {
        foreach ($dates as $i => $d) {
            $p = $lu[$sid . ':' . $d] ?? null;
            if (!is_array($p)) { $muets++; $par[$sid][$i] = null; continue; }
            $par[$sid][$i] = round((float) ($p[$pid][2] ?? 0), 1);
            if ($nom === null && isset($p[$pid])) { $nom = (string) $p[$pid][0]; $cat = (string) $p[$pid][1]; }
        }
    }
    // La moyenne réseau d'un jour : sur les magasins lus ce jour-là.
    $reseau = [];
    foreach ($dates as $i => $d) {
        $v = array_values(array_filter(array_map(static fn ($s) => $par[$s][$i], array_keys($shops)), static fn ($x) => $x !== null));
        $reseau[] = $v === [] ? null : round(array_sum($v) / count($v), 1);
    }
    // Les promotions de ces jours-là : un jour compte s'il est dans la période et dans les jours de la promotion.
    $promos = [];
    if (function_exists('ensureJoursCreux') && function_exists('jcPromoLigne')) {
        try {
            ensureJoursCreux();
            $nomBas = mb_strtolower((string) $nom);
            foreach (Db::rows("SELECT * FROM mar_promo WHERE statut <> 'brouillon' AND du <= ? AND au >= ? ORDER BY du, id", [end($dates), $dates[0]]) as $r) {
                $x = jcPromoLigne($r);
                $sur = [];
                foreach ($dates as $i => $d) { if ($x['du'] <= $d && $x['au'] >= $d && ($x['jours'] === [] || in_array((int) date('N', strtotime($d . ' 12:00:00')), $x['jours'], true))) { $sur[] = $i; } }
                if ($sur === []) { continue; }
                $surProduit = false;
                foreach ($x['article'] as $a) { $a = mb_strtolower(trim($a)); if ($a !== '' && ($a === (string) $pid || ($nomBas !== '' && (str_contains($a, $nomBas) || str_contains($nomBas, $a))))) { $surProduit = true; } }
                $promos[] = ['id' => $x['id'], 'shop' => (int) $x['shop'], 'nom' => $x['nom'], 'du' => $x['du'], 'au' => $x['au'], 'statut' => $x['statut'],
                    'heures' => sprintf('%02d h – %02d h', $x['heureDe'], $x['heureA'] + 1), 'jours' => $sur, 'surProduit' => $surProduit];
            }
        } catch (Throwable $e) { /* sans promotions lisibles, la série reste */ }
    }
    $JS = ['', 'lun.', 'mar.', 'mer.', 'jeu.', 'ven.', 'sam.', 'dim.'];
    return ['pid' => $pid, 'nom' => $nom, 'cat' => $cat, 'jour' => $jour, 'n' => $n, 'dates' => $dates,
        'libelles' => array_map(static fn ($d) => $JS[(int) date('N', strtotime($d . ' 12:00:00'))] . ' ' . date('d/m', strtotime($d . ' 12:00:00')), $dates),
        'enCours' => end($dates) === $auj,
        'magasins' => array_map(fn ($id, $nm) => ['id' => $id, 'nom' => $nm], array_keys($shops), $shops),
        'parShop' => $par, 'reseau' => $reseau, 'promos' => $promos, 'muets' => $muets,
        'source' => 'product-category-groups du panel, un appel par magasin et par jour, gardé pour de bon 7 jours après le jour · promotions : jours creux (hors brouillons)'];
}

/**
 * GET /analyse/produits?mois=3 — la grille entière : chaque référence, sa
 * série par magasin et la moyenne réseau, tranche par tranche.
 * Avec ?pid= : la MÊME période un an plus tôt, réduite à ce produit — la
 * ligne « an dernier » de la fiche.
 */
function ep_analyse_produits(): array
{
    if (!PanelApi::configured()) {
        return ['indispo' => true, 'motif' => 'compte panel non configuré (Mon compte)'];
    }
    $mois = (int) ($_GET['mois'] ?? 3);
    if (!in_array($mois, [1, 3, 6, 12], true)) { $mois = 3; }
    $shops = [];
    foreach (Db::rows('SELECT id, name FROM shops WHERE active = 1 ORDER BY name') as $s) {
        $shops[(int) $s['id']] = (string) $s['name'];
    }
    $tranches = apTranches($mois);

    // La fiche : l'an dernier d'UN produit — mêmes tranches, décalées d'un an.
    $pidAd = (int) ($_GET['pid'] ?? 0);
    if ($pidAd > 0) {
        $couples = [];
        foreach ($tranches as [$du, $au, $lib]) {
            foreach (array_keys($shops) as $sid) {
                $couples[] = [$sid, date('Y-m-d', strtotime($du . ' -1 year')),
                    date('Y-m-d', strtotime($au . ' -1 year'))];
            }
        }
        $lu = apTranches2($couples);
        $serie = [];
        foreach ($tranches as [$du, $au, $lib]) {
            $du2 = date('Y-m-d', strtotime($du . ' -1 year'));
            $tot = 0.0; $servis = 0;
            foreach (array_keys($shops) as $sid) {
                $p = $lu[$sid . ':' . $du2] ?? null;
                if ($p === null) { continue; }
                $servis++;
                $tot += (float) ($p[$pidAd][2] ?? 0);
            }
            $serie[] = $servis > 0 ? round($tot / max(1, count($shops)), 1) : null;
        }
        return ['pid' => $pidAd, 'anDernier' => $serie];
    }

    // La grille : toutes les tranches de tous les magasins, en un voyage
    // parallèle pour les manquantes — une tranche lue 7 jours après sa fin
    // est gardée pour de bon (apTrancheValable).
    $couples = [];
    foreach ($shops as $sid => $nom) {
        foreach ($tranches as [$du, $au, $lib]) { $couples[] = [$sid, $du, $au]; }
    }
    $lu = apTranches2($couples);
    $prods = []; $muets = 0; $tailles = [];
    foreach ($shops as $sid => $nom) {
        $tailles[$sid] = 0.0;
        foreach ($tranches as $iT => [$du, $au, $lib]) {
            $p = $lu[$sid . ':' . $du] ?? null;
            if ($p === null) { $muets++; continue; }
            foreach ($p as $pid => $x) {
                $tailles[$sid] += (float) $x[3];
                if (!isset($prods[$pid])) {
                    $prods[$pid] = ['pid' => $pid, 'nom' => $x[0], 'cat' => $x[1],
                        'total' => 0.0, 'ca' => 0.0, 'parShop' => []];
                }
                if (!isset($prods[$pid]['parShop'][$sid])) {
                    $prods[$pid]['parShop'][$sid] = array_fill(0, count($tranches), 0);
                }
                $prods[$pid]['parShop'][$sid][$iT] = round((float) $x[2], 1);
                $prods[$pid]['total'] += (float) $x[2];
                $prods[$pid]['ca'] += (float) $x[3];
            }
        }
    }
    if ($prods === []) {
        return ['indispo' => true,
            'motif' => $muets > 0 ? 'les endpoints du panel n’ont pas répondu' : 'aucune vente sur la période'];
    }
    usort($prods, static fn ($a, $b) => $b['total'] <=> $a['total']);
    $prods = array_slice(array_values($prods), 0, 400);
    foreach ($prods as $i => $p) {
        $prods[$i]['total'] = round($p['total'], 0);
        $prods[$i]['ca'] = round($p['ca'], 0);
    }
    $cats = array_values(array_unique(array_filter(array_map(fn ($p) => $p['cat'], $prods))));
    sort($cats);
    return ['mois' => $mois,
        'tranches' => array_map(fn ($t) => $t[2], $tranches),
        // Les bornes et le nombre de jours de chaque tranche (la dernière s'arrête à aujourd'hui) :
        // la fiche en tire la moyenne par jour, et dit la tranche en cours.
        'bornes' => array_map(fn ($t) => [$t[0], $t[1]], $tranches),
        'jours' => array_map(fn ($t) => (int) round((strtotime($t[1] . ' 12:00:00') - strtotime($t[0] . ' 12:00:00')) / 86400) + 1, $tranches),
        'pas' => $mois <= 6 ? 'semaine' : 'mois',
        'magasins' => array_map(fn ($id, $n) => ['id' => $id, 'nom' => $n], array_keys($shops), $shops),
        'categories' => $cats, 'produits' => $prods,
        // La TAILLE de chaque magasin (son CA total sur la période) : le
        // delta de la grille se pondère avec — un petit magasin ne sort
        // plus mécaniquement en rouge.
        'tailles' => array_map(fn ($v) => round($v, 0), $tailles),
        'muets' => $muets];
}

/**
 * GET /analyse/produits/magasin?pid=3210004&shop=4&mois=1|3|12 — la fiche d'un produit pour le
 * dashboard d'UN magasin (demande du 06/10/2026, maquette B, « seulement le magasin actif ») :
 *   semaines : les ventes du magasin semaine par semaine (12 semaines closes + l'en cours), et des
 *              repères réseau anonymes — la moyenne par magasin, cette année et l'an dernier ;
 *   prix     : sur le dernier mois clos (ou 3, 12), le prix encaissé du magasin, son volume à
 *              taille égale, et le réseau en repères anonymes : prix médian, volume moyen, bornes.
 * Aucun autre magasin n'est nommé ni chiffré à part. Mêmes lectures que la grille « Par
 * référence » et l'écran « Prix × volume » (tranches gardées : apTrancheValable).
 */
function ep_analyse_produit_magasin(): array
{
    $pid = (int) ($_GET['pid'] ?? 0); $sid = (int) ($_GET['shop'] ?? 0);
    if ($pid <= 0 || $sid <= 0) { http_response_code(400); return ['error' => 'pid et shop requis']; }
    $mp = (int) ($_GET['mois'] ?? 1);
    if (!in_array($mp, [1, 3, 12], true)) { $mp = 1; }
    if (!PanelApi::configured()) { return ['indispo' => true, 'motif' => 'compte panel non configuré (Mon compte)']; }
    $shops = [];
    foreach (Db::rows('SELECT id, name FROM shops WHERE active = 1 ORDER BY name') as $s) { $shops[(int) $s['id']] = (string) $s['name']; }
    if (!isset($shops[$sid])) { http_response_code(404); return ['error' => 'magasin inconnu ou fermé']; }

    // 1. Les semaines : le magasin, la moyenne par magasin du réseau (les magasins lus).
    $tranches = array_slice(apTranches(3), -13);
    $couples = [];
    foreach (array_keys($shops) as $s) { foreach ($tranches as [$du, $au]) { $couples[] = [$s, $du, $au]; } }
    $lu = apTranches2($couples);
    $nom = null; $cat = null; $moi = []; $res = []; $muet = [];
    foreach ($tranches as $i => [$du, $au]) {
        $tot = 0.0; $servis = 0;
        foreach (array_keys($shops) as $s) {
            $p = $lu[$s . ':' . $du] ?? null;
            if (!is_array($p)) { if ($s === $sid) { $muet[] = $i; } continue; }
            $servis++;
            $x = $p[$pid] ?? null;
            if ($x !== null && $nom === null) { $nom = (string) $x[0]; $cat = (string) $x[1]; }
            $q = $x !== null ? (float) $x[2] : 0.0;
            $tot += $q;
            if ($s === $sid) { $moi[$i] = round($q, 1); }
        }
        $res[$i] = $servis > 0 ? round($tot / $servis, 1) : null;
        $moi[$i] = $moi[$i] ?? null;
    }
    ksort($moi);
    // Le réseau l'an dernier : la même lecture que la fiche du cockpit (moyenne par magasin).
    $g0 = $_GET;
    try { $_GET = ['mois' => 3, 'pid' => $pid]; $A = ep_analyse_produits(); } finally { $_GET = $g0; }
    $ad = is_array($A['anDernier'] ?? null) ? array_slice($A['anDernier'], -13) : array_fill(0, count($tranches), null);
    $semaines = ['tranches' => array_map(fn ($t) => $t[2], $tranches), 'bornes' => array_map(fn ($t) => [$t[0], $t[1]], $tranches),
        'jours' => array_map(fn ($t) => (int) round((strtotime($t[1] . ' 12:00:00') - strtotime($t[0] . ' 12:00:00')) / 86400) + 1, $tranches),
        'magasin' => array_values($moi), 'reseau' => array_values($res), 'anDernier' => array_values($ad), 'muettes' => $muet, 'magasins' => count($shops)];

    // 2. Le prix face au réseau : la lecture de « Prix × volume », réduite au magasin et à des repères anonymes.
    try { $_GET = ['mois' => $mp]; $PV = ep_prix_volume(); } finally { $_GET = $g0; }
    $prix = null; $motif = null;
    if (!empty($PV['indispo'])) { $motif = (string) ($PV['motif'] ?? 'prix indisponibles'); }
    else {
        $ref = null; foreach ((array) ($PV['refs'] ?? []) as $r) { if ((int) $r['pid'] === $pid) { $ref = $r; break; } }
        if ($ref === null) { $motif = 'vendu dans moins de deux magasins sur la période, ou hors comparaison'; }
        elseif (!isset($ref['mag'][(string) $sid])) { $motif = 'pas vendu par le magasin sur la période'; }
        else {
            $m = $ref['mag'][(string) $sid]; $v = array_column($ref['mag'], 'v10k');
            $nom = $nom ?? (string) $ref['nom']; $cat = $cat ?? (string) $ref['cat'];
            // Le prix de vente en caisse de chaque magasin (10/10/2026) : le prix pratiqué que le panel donne pour lui
            // (products/available), à côté du prix encaissé (remises comprises) ; les autres magasins nommés.
            $brut = static function (int $s) use ($pid): ?float {
                if (!function_exists('cataloguePrixMagasin')) { return null; }
                $v = cataloguePrixMagasin($s)[$pid] ?? null; return $v !== null ? round((float) $v, 2) : null;
            };
            $mags = [];
            foreach ($ref['mag'] as $s => $x) {
                $mags[] = ['nom' => preg_replace('/^.* - /', '', (string) ($shops[(int) $s] ?? ('Magasin ' . $s))), 'moi' => (int) $s === $sid,
                    'p' => $x['p'], 'v10k' => $x['v10k'], 'q' => $x['q'], 'brut' => $brut((int) $s)];
            }
            $prix = ['mois' => $mp, 'periode' => $PV['periode'], 'du' => $PV['du'], 'au' => $PV['au'], 'magasins' => $mags,
                'magasin' => ['q' => $m['q'], 'qm' => $m['qm'], 'ca' => $m['ca'], 'p' => $m['p'], 'ec' => $m['ec'], 'v10k' => $m['v10k'], 'rel' => $m['rel'], 'auMed' => $m['auMed'], 'peu' => $m['peu'], 'brut' => $brut($sid)],
                'reseau' => ['med' => $ref['med'], 'min' => $ref['min'], 'max' => $ref['max'], 'volMoyen' => round(array_sum($v) / max(1, count($v)), 2),
                    'volMin' => round(min($v), 2), 'volMax' => round(max($v), 2), 'magasins' => count($ref['mag'])]];
        }
    }
    if ($nom === null) {
        $c = function_exists('gpCatalogue') ? (gpCatalogue()['produits'][$pid] ?? null) : null;
        $nom = $c ? (string) $c['nom'] : 'Produit ' . $pid; $cat = $c ? (string) $c['cat'] : '';
    }
    return ['pid' => $pid, 'shop' => $sid, 'nom' => $nom, 'cat' => $cat, 'semaines' => $semaines, 'prix' => $prix, 'prixMotif' => $motif];
}

/**
 * GET /analyse/categories/magasin?shop=4&niveau=categorie|groupe&nom=Tartes — les ventes d'une catégorie
 * (ou d'un groupe de catégories) pour le dashboard d'UN magasin (10/10/2026) : le chiffre d'affaires et
 * les pièces semaine par semaine (12 semaines closes + l'en cours), face à la moyenne par magasin du
 * réseau. La même lecture que la fiche d'un produit (tranches gardées : apTrancheValable) ; la catégorie
 * d'un produit est celle du catalogue, comme dans « Ventes par catégorie ». Aucun magasin nommé.
 */
function ep_analyse_categorie_magasin(): array
{
    $sid = (int) ($_GET['shop'] ?? 0);
    $niveau = ($_GET['niveau'] ?? '') === 'groupe' ? 'groupe' : 'categorie';
    $nom = trim((string) ($_GET['nom'] ?? ''));
    if ($sid <= 0 || $nom === '') { http_response_code(400); return ['error' => 'shop et nom requis']; }
    if (!PanelApi::configured()) { return ['indispo' => true, 'motif' => 'compte panel non configuré (Mon compte)']; }
    $shops = [];
    foreach (Db::rows('SELECT id, name FROM shops WHERE active = 1 ORDER BY name') as $s) { $shops[(int) $s['id']] = (string) $s['name']; }
    if (!isset($shops[$sid])) { http_response_code(404); return ['error' => 'magasin inconnu ou fermé']; }
    $catDe = function_exists('svCategories') ? svCategories() : [];
    $grpDe = function_exists('svGroupes') ? svGroupes() : [];
    // Le groupe se lit comme dans la liste du dashboard : la première partie du groupe du catalogue, « Autres » sans groupe.
    $groupe = static fn (string $c): string => explode(' · ', (string) ($grpDe[$c] ?? 'Autres'))[0];
    $tranches = array_slice(apTranches(3), -13);
    $couples = [];
    foreach (array_keys($shops) as $s) { foreach ($tranches as [$du, $au]) { $couples[] = [$s, $du, $au]; } }
    $lu = apTranches2($couples);
    $moi = []; $moiQ = []; $res = []; $resQ = []; $muet = []; $vues = [];
    foreach ($tranches as $i => [$du, $au]) {
        $ca = 0.0; $q = 0.0; $servis = 0;
        foreach (array_keys($shops) as $s) {
            $p = $lu[$s . ':' . $du] ?? null;
            if (!is_array($p)) { if ($s === $sid) { $muet[] = $i; } continue; }
            $servis++; $caS = 0.0; $qS = 0.0;
            foreach ($p as $pid => $x) {
                $c = (string) ($catDe[(int) $pid] ?? $x[1]);
                if (($niveau === 'categorie' ? $c : $groupe($c)) !== $nom) { continue; }
                $caS += (float) $x[3]; $qS += (float) $x[2];
                if ($niveau === 'groupe' && $c !== '' && $s === $sid) { $vues[$c] = true; }
            }
            $ca += $caS; $q += $qS;
            if ($s === $sid) { $moi[$i] = round($caS, 2); $moiQ[$i] = round($qS, 1); }
        }
        $res[$i] = $servis > 0 ? round($ca / $servis, 2) : null;
        $resQ[$i] = $servis > 0 ? round($q / $servis, 1) : null;
        $moi[$i] = $moi[$i] ?? null; $moiQ[$i] = $moiQ[$i] ?? null;
    }
    ksort($moi); ksort($moiQ);
    $cats = array_keys($vues); sort($cats);
    return ['shop' => $sid, 'niveau' => $niveau, 'nom' => $nom, 'groupe' => $niveau === 'categorie' && isset($grpDe[$nom]) ? $groupe($nom) : null, 'categories' => $cats,
        'semaines' => ['tranches' => array_map(fn ($t) => $t[2], $tranches), 'bornes' => array_map(fn ($t) => [$t[0], $t[1]], $tranches),
            'jours' => array_map(fn ($t) => (int) round((strtotime($t[1] . ' 12:00:00') - strtotime($t[0] . ' 12:00:00')) / 86400) + 1, $tranches),
            'magasin' => array_values($moi), 'reseau' => array_values($res), 'magasinQ' => array_values($moiQ), 'reseauQ' => array_values($resQ),
            'muettes' => $muet, 'magasins' => count($shops)]];
}

/**
 * GET /analyse/developpement/magasin?shop=4 — l'onglet Produits du dashboard magasin (11/11/2026, maquette I « les
 * tuiles », docs/maquettes/onglet-produits-simple) : est-ce que le magasin, chaque catégorie, chaque produit se
 * développe ? Une seule comparaison, en chiffre d'affaires : les 6 dernières semaines closes face aux 6 d'avant.
 *
 *   semaines  les 12 semaines closes et l'en cours (mêmes tranches gravées que la fiche d'un produit ou d'une
 *             catégorie : /shops/{id}/statistics/sales/product-category-groups, apTrancheValable) ;
 *   magasin   le chiffre et les pièces de chaque semaine, et leur évolution (evo) ;
 *   groupes   chaque catégorie (le groupe du catalogue, comme « Ventes par catégorie »), du plus gros chiffre sur
 *             12 semaines au plus petit, avec le nombre de produits vendus ;
 *   produits  chaque produit vendu, sa catégorie, ses semaines, son évolution, et du catalogue du magasin
 *             (products/available) son prix de vente TTC et sa marge brute au coût de la recette du jour.
 *
 * L'évolution : `verdict` monte (≥ + 8 %), baisse (≤ − 8 %), stable entre les deux ; `nouveau` ou `arrete` quand
 * l'une des deux périodes est presque vide (ou plus aucune vente depuis 3 semaines) ; `peu` sous 24 pièces en
 * 12 semaines. Aucun autre magasin n'est lu. Lecture seule ; le dashboard la demande avec `_cache=900`.
 */
function ep_analyse_developpement_magasin(): array
{
    $sid = (int) ($_GET['shop'] ?? 0);
    if ($sid <= 0) { http_response_code(400); return ['error' => 'shop requis']; }
    if (!PanelApi::configured()) { return ['indispo' => true, 'motif' => 'compte panel non configuré (Mon compte)']; }
    $tranches = array_slice(apTranches(3), -13);
    $lu = apTranches2(array_map(static fn ($t) => [$sid, $t[0], $t[1]], $tranches), true);   // avec le coût incomplet (05/12/2026, part 5, B1)
    $catDe = function_exists('svCategories') ? svCategories() : [];
    $grpDe = function_exists('svGroupes') ? svGroupes() : [];
    $nom = function_exists('magasinConnu') ? magasinConnu((string) $sid) : null;
    return ['shop' => $sid, 'magasin' => $nom] + adCalculer($tranches, $lu, $sid, $catDe, $grpDe, adPrixCatalogue($sid));
}

/** La règle de l'onglet Produits : les semaines comparées (index dans les 13 tranches) et le seuil, en %. */
const AD_AVANT = [0, 5];
const AD_APRES = [6, 11];
const AD_SEUIL = 8.0;
const AD_PEU = 24;

/**
 * Le calcul de l'onglet, sans lecture : $tranches [du, au, libellé] × 13, $lu « sid:du » → pid → [nom, cat, pièces,
 * CA] (apTranches2), $catDe pid → catégorie, $grpDe catégorie → groupe, $prix pid → [ttc, ht, cout] (adPrixCatalogue).
 */
function adCalculer(array $tranches, array $lu, int $sid, array $catDe, array $grpDe, array $prix): array
{
    $n = count($tranches);
    $lib = array_map(static fn ($t) => (string) $t[2], $tranches);
    $groupe = static fn (string $c): string => explode(' · ', (string) ($grpDe[$c] ?? 'Autres'))[0];
    $P = []; $muettes = [];
    foreach ($tranches as $i => [$du]) {
        $p = $lu[$sid . ':' . $du] ?? null;
        if (!is_array($p)) { $muettes[] = $i; continue; }
        foreach ($p as $pid => $x) {
            $pid = (int) $pid;
            if (!isset($P[$pid])) {
                $c = (string) ($catDe[$pid] ?? ($x[1] ?? ''));
                $P[$pid] = ['id' => $pid, 'nom' => (string) ($x[0] ?? ('Produit ' . $pid)), 'cat' => $c, 'groupe' => $groupe($c), 'v' => array_fill(0, $n, 0.0), 'q' => array_fill(0, $n, 0.0)];
            }
            $P[$pid]['v'][$i] += (float) ($x[3] ?? 0); $P[$pid]['q'][$i] += (float) ($x[2] ?? 0);
        }
    }
    $P = array_filter($P, static fn ($x) => array_sum($x['v']) > 0 || array_sum($x['q']) > 0);
    // Les coûts que TF Buddy dit incomplets n'ont pas de marge (05/12/2026, audit complet, part 5, B1).
    $incomplet = apCoutsIncomplets(array_map(static fn ($t) => $lu[$sid . ':' . $t[0]] ?? null, $tranches));
    $arrondi = static fn (array $x): array => ['v' => array_map(static fn ($v) => round($v, 2), $x['v']), 'q' => array_map(static fn ($v) => round($v, 1), $x['q'])];
    $produits = []; $G = []; $tot = ['v' => array_fill(0, $n, 0.0), 'q' => array_fill(0, $n, 0.0)];
    foreach ($P as $pid => $x) {
        if (!isset($G[$x['groupe']])) { $G[$x['groupe']] = ['nom' => $x['groupe'], 'n' => 0, 'v' => array_fill(0, $n, 0.0), 'q' => array_fill(0, $n, 0.0)]; }
        $G[$x['groupe']]['n']++;
        for ($i = 0; $i < $n; $i++) { $G[$x['groupe']]['v'][$i] += $x['v'][$i]; $G[$x['groupe']]['q'][$i] += $x['q'][$i]; $tot['v'][$i] += $x['v'][$i]; $tot['q'][$i] += $x['q'][$i]; }
        $evo = adEvolution($x['v'], $x['q'], $lib);
        // Le prix de vente et la marge brute du catalogue : (prix HT − coût de la recette) ÷ prix HT. Une recette qui
        // coûte plus que le prix, ou moins de 5 % de celui-ci, n'est pas crue (la règle de vraisemblance du P&L).
        $c = $prix[$pid] ?? null; $marge = null; $margeSem = null; $motif = null;
        $inc = $c !== null && $c['cout'] !== null && isset($incomplet[$pid]);
        if ($c !== null && $c['ht'] !== null && $c['cout'] !== null) {
            if ($inc) { $motif = 'coût de la recette à compléter'; }
            elseif ($c['cout'] >= $c['ht'] || $c['cout'] < 0.05 * $c['ht']) { $motif = 'recette à vérifier'; }
            else { $marge = round(100 * ($c['ht'] - $c['cout']) / $c['ht'], 1); $margeSem = round($evo['qApres'] * ($c['ht'] - $c['cout']), 2); }
        } elseif ($c !== null && $c['ht'] !== null) { $motif = 'coût de la recette manquant'; }
        $produits[] = ['id' => $pid, 'nom' => $x['nom'], 'cat' => $x['cat'], 'groupe' => $x['groupe']] + $arrondi($x)
            + ['evo' => $evo, 'prix' => $c !== null && $c['ttc'] !== null ? round($c['ttc'], 2) : null,
                // Le prix HT du catalogue (13/11/2026) : la fiche produit ouverte d'ici en tire marge, coefficient et simulateur.
                'prixHt' => $c !== null && $c['ht'] !== null ? round($c['ht'], 2) : null,
                // Le coût de la recette du jour (15/11/2026) : la fiche de Vendre › Analyse en tire la marge par pièce.
                'cout' => $c !== null && $c['cout'] !== null ? round($c['cout'], 3) : null,
                'coutIncomplet' => $inc,
                'prixEncaisse' => array_sum($x['q']) > 0 ? round(array_sum(array_slice($x['v'], AD_APRES[0], AD_APRES[1] - AD_APRES[0] + 1)) / max(0.0001, array_sum(array_slice($x['q'], AD_APRES[0], AD_APRES[1] - AD_APRES[0] + 1))), 2) : null,
                'marge' => $marge, 'margeSemaine' => $margeSem, 'margeMotif' => $motif];
    }
    $somme12 = static fn (array $a): float => array_sum(array_slice($a, 0, AD_APRES[1] + 1));
    usort($produits, static fn ($a, $b) => $somme12($b['v']) <=> $somme12($a['v']));
    $groupes = [];
    // Une catégorie sans chiffre sur les 13 semaines (articles offerts, « Sans catégorie » vide) ne fait pas de tuile.
    foreach ($G as $g) { if (array_sum($g['v']) <= 0) { continue; } $groupes[] = ['nom' => $g['nom'], 'n' => $g['n']] + $arrondi($g) + ['evo' => adEvolution($g['v'], $g['q'], $lib)]; }
    usort($groupes, static fn ($a, $b) => $somme12($b['v']) <=> $somme12($a['v']));
    $jours = array_map(static fn ($t) => (int) round((strtotime($t[1] . ' 12:00:00') - strtotime($t[0] . ' 12:00:00')) / 86400) + 1, $tranches);
    return ['semaines' => ['tranches' => $lib, 'bornes' => array_map(static fn ($t) => [$t[0], $t[1]], $tranches), 'jours' => $jours,
            'muettes' => $muettes, 'complet' => array_filter($muettes, static fn ($i) => $i <= AD_APRES[1]) === []],
        'regle' => ['avant' => AD_AVANT, 'apres' => AD_APRES, 'seuil' => AD_SEUIL, 'peu' => AD_PEU],
        'total' => $arrondi($tot) + ['evo' => adEvolution($tot['v'], $tot['q'], $lib)],
        'groupes' => $groupes, 'produits' => $produits];
}

/** L'évolution d'une série : par semaine avant et après, l'écart en %, le verdict. */
function adEvolution(array $v, array $q, array $lib): array
{
    $s = static fn (array $a, array $b): float => array_sum(array_slice($a, $b[0], $b[1] - $b[0] + 1));
    $nA = AD_AVANT[1] - AD_AVANT[0] + 1; $nP = AD_APRES[1] - AD_APRES[0] + 1;
    $av = $s($v, AD_AVANT); $ap = $s($v, AD_APRES); $qA = $s($q, AD_AVANT); $qP = $s($q, AD_APRES);
    $pct = $av > 0 ? round(100 * ($ap / $av - 1), 1) : null;
    $depuis = null;
    $vide3 = static function (array $a, int $de) { for ($i = $de; $i < $de + 3; $i++) { if (($a[$i] ?? 0) > 0) { return false; } } return true; };
    if ($ap > 0 && ($av < 0.15 * $ap || ($vide3($v, AD_AVANT[0]) && $av < 0.5 * $ap))) {
        $verdict = 'nouveau';
        for ($i = AD_AVANT[0]; $i <= AD_APRES[1]; $i++) { if ($v[$i] >= 0.25 * $ap / $nP) { $depuis = $lib[$i] ?? null; break; } }
    } elseif ($av > 0 && ($ap < 0.15 * $av || $vide3($v, AD_APRES[1] - 2))) {
        $verdict = 'arrete';
        for ($i = AD_APRES[1]; $i >= AD_AVANT[0]; $i--) { if ($v[$i] > 0) { $depuis = $lib[$i] ?? null; break; } }
    } elseif ($qA + $qP < AD_PEU) { $verdict = 'peu'; }
    elseif ($pct !== null && $pct >= AD_SEUIL) { $verdict = 'monte'; }
    elseif ($pct !== null && $pct <= -AD_SEUIL) { $verdict = 'baisse'; }
    else { $verdict = 'stable'; }
    return ['avant' => round($av / $nA, 2), 'apres' => round($ap / $nP, 2), 'qAvant' => round($qA / $nA, 1), 'qApres' => round($qP / $nP, 1),
        'pct' => $pct, 'verdict' => $verdict, 'depuis' => $depuis];
}

/**
 * Le prix de vente et le coût de recette de chaque produit au catalogue du magasin (products/available, la lecture de
 * l'onglet Recette & marge) : pid → [ttc, ht, cout, tva], le prix de la pièce entière (un divisible porte celui de sa
 * portion) ; `tva` : le taux de TVA du produit (%, `tax_value_percent`), null s'il n'est pas dit — le CA HT de l'Analyse
 * est le TTC encaissé ÷ (1 + ce taux) (05/12/2026, décision 15, variante B).
 */
function adPrixCatalogue(int $sid): array
{
    try { $lignes = PanelApi::produitsDisponibles($sid); } catch (Throwable $e) { return []; }
    $num = static function (array $x, array $cles): ?float { foreach ($cles as $k) { if (isset($x[$k]) && is_numeric($x[$k])) { return (float) $x[$k]; } } return null; };
    $out = [];
    foreach ($lignes as $l) {
        if (!is_array($l)) { continue; }
        $pid = (int) ($num($l, ['id', 'product_id', 'id_product']) ?? 0);
        if ($pid <= 0) { continue; }
        $t = $num($l, ['portion_size']);
        $part = (int) ($l['is_divisible'] ?? 0) === 1 && $t !== null && $t > 0 && $t <= 1 ? $t : 1.0;
        $ttc = $num($l, ['portion_price_gross', 'portion_price']); $ht = $num($l, ['portion_price_net']); $tva = $num($l, ['tax_value_percent', 'tax_val_perc']);
        if (($ht === null || $ht <= 0) && $ttc !== null && $ttc > 0 && $tva !== null) { $ht = $ttc / (1 + $tva / 100); }
        $cout = $num($l, ['recipe_cost_net']);
        $out[$pid] = ['ttc' => $ttc !== null && $ttc > 0 ? $ttc / $part : null, 'ht' => $ht !== null && $ht > 0 ? $ht / $part : null, 'cout' => $cout !== null && $cout > 0 ? $cout : null,
            'tva' => $tva !== null && $tva >= 0 && $tva <= 30 ? $tva : null];
    }
    return $out;
}

/**
 * GET /analyse/categories/journee?shop=4&niveau=groupe&nom=Tartes&date=2026-10-10
 *
 * La journée de vente d'une catégorie ou d'un groupe (10/10/2026) : de 6 h à 18 h, heure par heure, le
 * chiffre d'affaires et les pièces du jour face à la moyenne des 6 derniers mêmes jours (un jour sans
 * aucune vente au magasin, fermé, ne compte pas). Lecture : les relevés de tickets (svProduitsJour), le
 * jour en cours relu par ses nouveaux tickets seulement, les jours passés déjà gravés.
 */
function ep_analyse_categorie_journee(): array
{
    $sid = (int) ($_GET['shop'] ?? 0);
    $niveau = ($_GET['niveau'] ?? '') === 'groupe' ? 'groupe' : 'categorie';
    $nom = trim((string) ($_GET['nom'] ?? ''));
    $date = (string) ($_GET['date'] ?? date('Y-m-d'));
    if ($sid <= 0 || $nom === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) { http_response_code(400); return ['error' => 'shop, nom et date requis']; }
    if (!function_exists('svProduitsJour')) { return ['indispo' => true, 'motif' => 'lecture des tickets indisponible']; }
    if (!PanelApi::configured()) { return ['indispo' => true, 'motif' => 'compte panel non configuré (Mon compte)']; }
    $catDe = function_exists('svCategories') ? svCategories() : [];
    $grpDe = function_exists('svGroupes') ? svGroupes() : [];
    $groupe = static fn (string $c): string => explode(' · ', (string) ($grpDe[$c] ?? 'Autres'))[0];
    $H = range(6, 17);
    // Un relevé de tickets [heure][produit ou produit:portion] = [nom, pièces, CA, coût] : la catégorie, heure par heure.
    $plier = static function (array $p) use ($H, $catDe, $groupe, $niveau, $nom): array {
        $ca = array_fill_keys($H, 0.0); $q = array_fill_keys($H, 0.0); $tout = 0.0;
        foreach ($p as $h => $lst) {
            foreach ((array) $lst as $k => $x) {
                $tout += (float) ($x[2] ?? 0);
                if (!isset($ca[(int) $h])) { continue; }
                $c = (string) ($catDe[(int) explode(':', (string) $k)[0]] ?? '');
                if (($niveau === 'categorie' ? $c : $groupe($c)) !== $nom) { continue; }
                $ca[(int) $h] += (float) ($x[2] ?? 0); $q[(int) $h] += (float) ($x[1] ?? 0);
            }
        }
        return [$ca, $q, $tout];
    };
    $cout = 0; $budget = defined('SV_BUDGET_DEMANDE') ? SV_BUDGET_DEMANDE : 500;
    $p0 = svProduitsJour($sid, $date, $cout, $budget);
    [$ca0, $q0] = $p0 !== null ? $plier($p0) : [array_fill_keys($H, 0.0), array_fill_keys($H, 0.0)];
    $jours = [];
    for ($i = 1; $i <= 6; $i++) { $j = date('Y-m-d', strtotime($date . ' -' . (7 * $i) . ' days')); if (!defined('SV_DEBUT') || $j >= SV_DEBUT) { $jours[] = $j; } }
    $lus = []; $manq = []; $sCa = array_fill_keys($H, 0.0); $sQ = array_fill_keys($H, 0.0);
    foreach ($jours as $j) {
        $p = svProduitsJour($sid, $j, $cout, $budget);
        if ($p === null) { $manq[] = $j; continue; }
        [$ca, $q, $tout] = $plier($p);
        if ($tout <= 0) { continue; }
        $lus[] = $j;
        foreach ($H as $h) { $sCa[$h] += $ca[$h]; $sQ[$h] += $q[$h]; }
    }
    $n = count($lus);
    $noms = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
    return ['shop' => $sid, 'niveau' => $niveau, 'nom' => $nom, 'date' => $date, 'jourNom' => $noms[(int) date('w', strtotime($date . ' 12:00:00'))],
        'maintenant' => $date === date('Y-m-d') ? date('H:i') : null, 'lu' => $p0 !== null, 'jours' => $lus, 'manquants' => $manq,
        'heures' => array_map(static fn ($h) => ['h' => $h, 'ca' => round($ca0[$h], 2), 'q' => round($q0[$h], 1),
            'moyCa' => $n ? round($sCa[$h] / $n, 2) : null, 'moyQ' => $n ? round($sQ[$h] / $n, 2) : null], $H)];
}

/**
 * GET /analyse/prix-transfert?source=2&cible=4&m=2026-08
 *
 * « Si j'appliquais les prix de tel magasin à tel autre, qu'est-ce que ça
 * changerait ? » — à volumes INCHANGÉS : chaque référence vendue par la cible
 * est revalorisée au prix encaissé par la source, l'écart se somme.
 *
 * Le prix encaissé (CA ÷ pièces, remises comprises) plutôt que le tarif
 * affiché : c'est ce que le client paie réellement, promotions et gestes
 * commerciaux inclus. Une référence que la source ne vend pas n'a pas de prix
 * chez elle : elle reste au prix de la cible et se compte à part, sans quoi le
 * total mélangerait un écart de prix avec un trou d'assortiment.
 */
function ep_prix_transfert(): array
{
    if (!PanelApi::configured()) { return ['indispo' => true, 'motif' => 'compte panel non configuré']; }
    $src = (int) ($_GET['source'] ?? 0);
    $cib = (int) ($_GET['cible'] ?? 0);
    $m = trim((string) ($_GET['m'] ?? date('Y-m', strtotime('first day of last month'))));
    if (!preg_match('/^\d{4}-\d{2}$/', $m) || $src <= 0 || $cib <= 0 || $src === $cib) {
        http_response_code(422);
        return ['error' => 'source, cible (deux magasins distincts) et m (YYYY-MM) sont requis'];
    }
    $du = $m . '-01';
    $au = min(date('Y-m-t', strtotime($du)), date('Y-m-d', strtotime('-1 day')));
    $lu = apTranches2([[$src, $du, $au], [$cib, $du, $au]]);
    $pS = $lu[$src . ':' . $du] ?? null;
    $pC = $lu[$cib . ':' . $du] ?? null;
    if (!is_array($pS) || !is_array($pC)) {
        return ['indispo' => true, 'motif' => 'les endpoints du panel n’ont pas répondu pour la période'];
    }
    $noms = [];
    try {
        foreach (Db::rows('SELECT id, name FROM shops WHERE id IN (?, ?)', [$src, $cib]) as $s) {
            $noms[(int) $s['id']] = trim((string) array_reverse(explode(' - ', (string) $s['name']))[0]);
        }
    } catch (PDOException $e) { /* noms facultatifs */ }

    $delta = 0.0; $caCible = 0.0; $lignes = []; $sansPrix = 0; $caSansPrix = 0.0;
    foreach ($pC as $pid => $c) {
        $qC = (float) $c[2]; $caC = (float) $c[3];
        if ($qC <= 0) { continue; }
        $caCible += $caC;
        $prixC = $caC / $qC;
        $s = $pS[$pid] ?? null;
        $qS = $s !== null ? (float) $s[2] : 0.0;
        if ($s === null || $qS <= 0) { $sansPrix++; $caSansPrix += $caC; continue; }
        $prixS = (float) $s[3] / $qS;
        $ec = ($prixS - $prixC) * $qC;
        $delta += $ec;
        $lignes[] = ['pid' => (int) $pid, 'nom' => (string) $c[0], 'cat' => (string) $c[1],
            'pieces' => round($qC, 1), 'prixCible' => round($prixC, 2), 'prixSource' => round($prixS, 2),
            'ecartPiece' => round($prixS - $prixC, 2), 'impact' => round($ec, 2)];
    }
    usort($lignes, fn ($a, $b) => abs($b['impact']) <=> abs($a['impact']));
    return [
        'm' => $m, 'du' => $du, 'au' => $au,
        'source' => ['id' => $src, 'nom' => $noms[$src] ?? ('#' . $src)],
        'cible' => ['id' => $cib, 'nom' => $noms[$cib] ?? ('#' . $cib)],
        'caCible' => round($caCible, 2),
        'delta' => round($delta, 2),
        'deltaPct' => $caCible > 0 ? round($delta / $caCible * 100, 2) : null,
        'refs' => count($lignes),
        'refsSansPrixSource' => $sansPrix, 'caRefsSansPrix' => round($caSansPrix, 2),
        // Le filtre catalogue, rendu vérifiable : combien de catégories sont
        // désactivées, et si la liste a bien été lue. « null » dirait que la
        // route n'a pas répondu et qu'AUCUN tri n'a eu lieu.
        'catalogue' => ($ci = apCategoriesInactives()) === null
            ? ['filtre' => false, 'motif' => 'liste des catégories indisponible']
            : ['filtre' => true, 'categoriesInactives' => count($ci)],
        'hausses' => array_values(array_filter($lignes, fn ($l) => $l['impact'] > 0)),
        'baisses' => array_values(array_filter($lignes, fn ($l) => $l['impact'] < 0)),
        'top' => array_slice($lignes, 0, 25),
    ];
}

/** Catégories qui ne se comparent pas en prix : lots, suppléments, frais. */
function pvHorsComparaison(string $cat, string $nom): bool
{
    return preg_match('/^(bundle|extra)\b/iu', $cat) === 1
        || preg_match('/frais de livraison|d[ée]pannage|sac papier/iu', $cat . ' ' . $nom) === 1;
}

/** « septembre 2026 » : le mois en toutes lettres, pour l'en-tête de l'écran. */
function pvMois(string $jour): string
{
    $M = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
    return $M[(int) substr($jour, 5, 2) - 1] . ' ' . substr($jour, 0, 4);
}

/** « de juillet 2026 », « d’avril 2026 » : le début d'une période, élidé devant voyelle. */
function pvDepuis(string $jour): string
{
    $m = pvMois($jour);
    return (preg_match('/^[aeiouéè]/u', $m) ? 'd’' : 'de ') . $m;
}

/** La médiane d'une liste non vide. */
function pvMediane(array $v): float
{
    sort($v);
    $n = count($v);
    return $n % 2 ? (float) $v[intdiv($n, 2)] : ((float) $v[$n / 2 - 1] + (float) $v[$n / 2]) / 2;
}

/**
 * GET /analyse/prix-volume?mois=1|3|12 — le prix encaissé de chaque magasin,
 * face à ce qu'il vend : Produits › Où ça se vend › Prix × volume.
 *
 * Les MÊMES tranches que la grille « Par référence » (product-category-groups,
 * gardées : apTrancheValable) portent, par magasin et par référence, les pièces
 * ET le chiffre : le prix encaissé en sort (chiffre ÷ pièces, remises
 * comprises — ce que le client paie, pas le tarif affiché). Des mois CLOS
 * seulement : le prix d'un mois entamé bouge encore.
 *
 *  - prix réseau = la MÉDIANE des prix des magasins qui en ont vendu au moins
 *    5 sur la période (tous, s'il n'y en a pas deux) — un magasin qui a vendu
 *    deux pièces au prix d'un geste commercial ne fait pas le prix du réseau ;
 *  - volume à taille égale = pièces pour 10 000 € de chiffre du magasin, face
 *    à la moyenne des autres magasins qui vendent la référence — sans quoi le
 *    plus grand magasin gagnerait toutes les comparaisons ;
 *  - « prix différents » = au moins 2 % ET 5 centimes entre le plus bas et le
 *    plus haut — la règle de l'Analyse magasin : sous ce seuil, c'est le
 *    bruit des remises.
 */
function ep_prix_volume(): array
{
    if (!PanelApi::configured()) {
        return ['indispo' => true, 'motif' => 'compte panel non configuré (Mon compte)'];
    }
    $mois = (int) ($_GET['mois'] ?? 1);
    if (!in_array($mois, [1, 3, 12], true)) { $mois = 1; }
    $tranches = [];
    for ($i = $mois; $i >= 1; $i--) {
        $t = strtotime(date('Y-m-01') . " -$i month");
        $tranches[] = [date('Y-m-01', $t), date('Y-m-t', $t)];
    }
    $shops = [];
    foreach (Db::rows('SELECT id, name FROM shops WHERE active = 1 ORDER BY name') as $s) {
        $shops[(int) $s['id']] = (string) $s['name'];
    }
    $couples = [];
    foreach (array_keys($shops) as $sid) {
        foreach ($tranches as [$du, $au]) { $couples[] = [$sid, $du, $au]; }
    }
    $lu = apTranches2($couples);

    $q = []; $ca = []; $info = []; $taille = []; $muets = 0;
    foreach (array_keys($shops) as $sid) {
        $taille[$sid] = 0.0;
        foreach ($tranches as [$du, $au]) {
            $p = $lu[$sid . ':' . $du] ?? null;
            if (!is_array($p)) { $muets++; continue; }
            foreach ($p as $pid => $x) {
                $taille[$sid] += (float) $x[3];
                if (!isset($info[$pid])) { $info[$pid] = [(string) $x[0], (string) $x[1]]; }
                $q[$pid][$sid] = ($q[$pid][$sid] ?? 0.0) + (float) $x[2];
                $ca[$pid][$sid] = ($ca[$pid][$sid] ?? 0.0) + (float) $x[3];
            }
        }
    }
    if ($info === []) {
        return ['indispo' => true,
            'motif' => $muets > 0 ? 'les endpoints du panel n’ont pas répondu' : 'aucune vente sur la période'];
    }

    $refs = []; $bas = []; $haut = []; $nDiff = 0; $n10 = 0;
    foreach ($info as $pid => [$nom, $cat]) {
        if (pvHorsComparaison($cat, $nom)) { continue; }
        $m = [];
        foreach ($q[$pid] as $sid => $pieces) {
            $chiffre = $ca[$pid][$sid] ?? 0.0;
            if ($pieces <= 0 || $chiffre <= 0 || $taille[$sid] <= 0) { continue; }
            $prix = $chiffre / $pieces;
            if ($prix < 0.30) { continue; }
            $m[$sid] = ['q' => $pieces, 'ca' => $chiffre, 'p' => $prix];
        }
        if (count($m) < 2) { continue; }
        $fiables = array_filter($m, fn ($x) => $x['q'] >= 5);
        $med = pvMediane(array_column(count($fiables) >= 2 ? $fiables : $m, 'p'));
        $prix = array_column($m, 'p');
        $min = min($prix); $max = max($prix);
        $diff = $max - $min >= 0.05 && $min > 0 && ($max - $min) / $min >= 0.02;
        $ecart = $min > 0 ? 100 * ($max - $min) / $min : 0.0;
        if ($diff) {
            $nDiff++;
            if ($ecart >= 10) { $n10++; }
            foreach ($m as $sid => $x) {
                if (abs($x['p'] - $min) < 0.005) { $bas[$sid] = ($bas[$sid] ?? 0) + 1; }
                if (abs($x['p'] - $max) < 0.005) { $haut[$sid] = ($haut[$sid] ?? 0) + 1; }
            }
        }
        $par = []; $caR = 0.0;
        foreach ($m as $sid => $x) {
            $v10k = 10000 * $x['q'] / $taille[$sid];
            $autres = [];
            foreach ($m as $sid2 => $y) { if ($sid2 !== $sid) { $autres[] = 10000 * $y['q'] / $taille[$sid2]; } }
            $moyA = array_sum($autres) / count($autres);
            $caR += $x['ca'];
            $par[(string) $sid] = [
                'q' => round($x['q'], 1), 'qm' => round($x['q'] / $mois, 1), 'ca' => round($x['ca'], 2),
                'p' => round($x['p'], 2), 'ec' => round(100 * ($x['p'] - $med) / $med, 1),
                'v10k' => round($v10k, 2), 'rel' => $moyA > 0 ? round(100 * ($v10k / $moyA - 1), 1) : null,
                // Ce qu'un alignement sur le prix réseau changerait, par mois, à volume constant.
                'auMed' => round(($med - $x['p']) * $x['q'] / $mois, 2),
                'peu' => $x['q'] < 5,
            ];
        }
        $refs[] = ['pid' => (int) $pid, 'nom' => $nom, 'cat' => $cat, 'med' => round($med, 2),
            'min' => round($min, 2), 'max' => round($max, 2), 'ecart' => round($ecart, 1), 'diff' => $diff,
            'ca' => round($caR, 0), 'mag' => $par];
    }
    usort($refs, fn ($a, $b) => $b['ca'] <=> $a['ca']);
    $cats = array_values(array_unique(array_filter(array_column($refs, 'cat'))));
    sort($cats);
    $court = fn (string $n) => trim((string) array_reverse(explode(' - ', $n))[0]);
    $mag = [];
    foreach ($shops as $sid => $n) {
        $mag[] = ['id' => (string) $sid, 'nom' => $n, 'court' => $court($n), 'taille' => round($taille[$sid], 0),
            'plusBas' => $bas[$sid] ?? 0, 'plusHaut' => $haut[$sid] ?? 0];
    }
    $du = $tranches[0][0]; $au = $tranches[count($tranches) - 1][1];
    return ['mois' => $mois, 'du' => $du, 'au' => $au,
        'periode' => $mois === 1 ? pvMois($du) : pvDepuis($du) . ' à ' . pvMois($au),
        'magasins' => $mag, 'categories' => $cats,
        'comparables' => count($refs), 'prixDiff' => $nDiff, 'ecart10' => $n10,
        'refs' => $refs, 'muets' => $muets];
}

/* ---------------------------------------------------------------------------
 * La revue franchiseur et l'arbitrage de gamme.
 * ------------------------------------------------------------------------- */

/** Les revues posées, par identifiant de référence. */
function revuesProduits(): array
{
    $out = [];
    try {
        foreach (Db::rows('SELECT id_produit, note, necessaire, auteur, maj FROM con_prod_revue') as $r) {
            $out[(string) $r['id_produit']] = ['note' => $r['note'] !== null ? (int) $r['note'] : null,
                'necessaire' => (int) ($r['necessaire'] ?? 0) === 1, 'auteur' => $r['auteur'], 'maj' => $r['maj']];
        }
    } catch (PDOException $e) { /* table absente : aucune revue */ }
    return $out;
}

/** GET /products/scoring — les références scorées, chacune avec sa revue. */
function ep_products_revue(): array
{
    $liste = ep_products();
    $rev = revuesProduits();
    foreach ($liste as $i => $p) {
        $r = $rev[(string) ($p['id'] ?? '')] ?? null;
        $liste[$i]['revue'] = $r['note'] ?? null;
        $liste[$i]['necessaire'] = (bool) ($r['necessaire'] ?? false);
        $liste[$i]['revuePar'] = $r['auteur'] ?? null;
        $liste[$i]['revueLe'] = isset($r['maj']) ? substr((string) $r['maj'], 0, 16) : null;
    }
    return $liste;
}

/**
 * PUT /products/{id}/revue {note} — poser (1 à 5) ou retirer (null) la revue
 * d'une référence. Elle pèse dans le score dès le prochain calcul.
 */
function wr_prod_revue(string $id): array
{
    $b = body();
    $id = mb_substr(trim($id), 0, 24);
    if ($id === '') { http_response_code(422); return ['error' => 'référence manquante']; }
    $note = $b['note'] ?? null;
    if ($note === null || $note === '' || (int) $note === 0) {
        // Retirer la revue sans toucher au drapeau « nécessaire » : la ligne
        // ne disparaît que si plus rien ne la justifie.
        Db::exec('UPDATE con_prod_revue SET note = NULL, maj = ? WHERE id_produit = ?', [date('Y-m-d H:i:s'), $id]);
        Db::exec('DELETE FROM con_prod_revue WHERE id_produit = ? AND note IS NULL AND necessaire = 0', [$id]);
        return ['ok' => true, 'id' => $id, 'note' => null];
    }
    $note = (int) $note;
    if ($note < 1 || $note > 5) { http_response_code(422); return ['error' => 'la revue va de 1 à 5']; }
    $auteur = mb_substr(trim((string) ($b['auteur'] ?? '')), 0, 80) ?: null;
    Db::exec('INSERT INTO con_prod_revue (id_produit, note, auteur, maj) VALUES (?,?,?,?)
              ON DUPLICATE KEY UPDATE note = VALUES(note), auteur = VALUES(auteur), maj = VALUES(maj)',
        [$id, $note, $auteur, date('Y-m-d H:i:s')]);
    return ['ok' => true, 'id' => $id, 'note' => $note];
}

/**
 * POST /products/arbitrage.pdf — le PDF « garder / modifier / effacer ».
 *
 * L'écran envoie SES lignes, score compris : le score est calculé une seule
 * fois, côté écran, et le papier ne peut pas dire autre chose que lui. Le
 * serveur ne fait que ranger en trois listes selon les seuils reçus et
 * mettre en page.
 */
function wr_prod_arbitrage_pdf(): array
{
    $b = body();
    $garder = (float) ($b['seuils']['garder'] ?? 70);
    $modifier = (float) ($b['seuils']['modifier'] ?? 50);
    $lignes = is_array($b['lignes'] ?? null) ? $b['lignes'] : [];
    $lib = mb_substr(trim((string) ($b['periode'] ?? '')), 0, 60) ?: strftime_fr(time(), 'M Y');
    $pond = mb_substr(trim((string) ($b['ponderation'] ?? '')), 0, 160);
    $e = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $listes = ['garder' => [], 'modifier' => [], 'effacer' => []];
    $nNec = 0; $nSans = 0;
    foreach ($lignes as $l) {
        if (!is_array($l)) { continue; }
        $s = (float) ($l['score'] ?? 0);
        // « Nécessaire » prime sur le score : la référence part dans « garder »
        // quoi qu'en dise sa marge, et la ligne le dit.
        $nec = filter_var($l['necessaire'] ?? false, FILTER_VALIDATE_BOOLEAN);
        if ($nec) { $nNec++; }
        if (filter_var($l['sansVente'] ?? false, FILTER_VALIDATE_BOOLEAN)) { $nSans++; }
        $cle = $nec ? 'garder' : ($s > $garder ? 'garder' : ($s >= $modifier ? 'modifier' : 'effacer'));
        $listes[$cle][] = $l;
    }
    foreach ($listes as $k => $l) { usort($listes[$k], fn ($a, $b2) => (float) ($b2['score'] ?? 0) <=> (float) ($a['score'] ?? 0)); }
    $etoiles = function ($n) {
        $n = (int) $n;
        if ($n <= 0) { return '<span style="color:#B8B2A8;letter-spacing:1px">&#9734;&#9734;&#9734;&#9734;&#9734;</span>'; }
        return '<span style="color:#B0792A;letter-spacing:1px">' . str_repeat('&#9733;', min(5, $n)) . '</span>'
            . '<span style="color:#e6e0d8;letter-spacing:1px">' . str_repeat('&#9734;', max(0, 5 - $n)) . '</span>';
    };
    $css = '<style>
      .doc{font-family:Gotham,Helvetica,Arial,sans-serif;color:#1c1a17;font-size:10.5pt}
      table.t{border-collapse:collapse;width:100%;font-size:8.5pt}
      table.t th{font-size:7pt;text-transform:uppercase;letter-spacing:0.05em;color:#7a736a;text-align:right;padding:1.2mm 1.6mm;border-bottom:0.5pt solid #e6e0d8}
      table.t td{padding:1.3mm 1.6mm;border-bottom:0.4pt solid #e6e0d8;text-align:right}
      table.t th.l,table.t td.l{text-align:left}
      table.t tr{page-break-inside:avoid}
      .bande{margin-top:5mm;padding:1.8mm 3mm;border-left:4px solid;page-break-after:avoid}
      .bloc{page-break-inside:avoid}
    </style>';
    $logo = rapLogoDataUri();
    $h = $css . '<div class="doc">'
        . '<table width="100%" cellpadding="0" cellspacing="0" style="border-bottom:2px solid #8D1D2C;padding-bottom:2mm;margin-bottom:4mm"><tr>'
        . '<td>' . ($logo !== '' ? '<img src="' . $logo . '" style="height:34px">' : '<b>L’Atelier by</b>') . '</td>'
        . '<td align="right" style="font-size:10px;color:#7a736a;line-height:1.5"><b style="display:block;font-size:15px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:#1c1a17">Arbitrage de gamme : réseau</b><br>' . $e($lib) . ' · scoring produits</td></tr></table>'
        . '<div style="font-family:Gotham,Helvetica,Arial,sans-serif;font-size:19pt;margin:1mm 0 0.5mm">La gamme en trois listes</div>'
        . '<div style="font-size:8.5pt;color:#5c5852;margin-bottom:3mm">' . ($pond !== '' ? 'Score : ' . $e($pond) . '. ' : '')
        . 'Revue : la note franchiseur de 1 à 5 étoiles, posée sur l’écran Scoring, qui pèse dans le score.'
        . ($nSans > 0 ? ' <b>Sans vente</b> (' . $nSans . ') : au catalogue, mais rien de vendu sur la période.' : '')
        . ($nNec > 0 ? ' <b>Obligatoire</b> (' . $nNec . ') : imposée en boutique, gardée quoi qu’en disent la marge et le score.' : '')
        . ' La case « Validé » se coche en réunion.</div>';
    $tuile = fn (string $cap, int $n, string $coul, string $crit) => '<td width="33%" style="border:1.2px solid #F6E7CE;background:#F6E7CE;border-radius:3mm;padding:2.6mm 2mm;text-align:center">'
        . '<div style="font-size:7.5pt;font-weight:400;letter-spacing:0.09em;color:#7a736a">' . $cap . '</div>'
        . '<div style="font-family:Gotham,Helvetica,Arial,sans-serif;font-size:14pt;color:' . $coul . '">' . $n . '</div>'
        . '<div style="font-size:7pt;color:#5c5852">' . $e($crit) . '</div></td>';
    $h .= '<table width="100%" cellpadding="0" cellspacing="4"><tr>'
        . $tuile('GARDER', count($listes['garder']), '#3f7a52', 'score > ' . $garder)
        . $tuile('MODIFIER', count($listes['modifier']), '#B0792A', 'score de ' . $modifier . ' à ' . $garder)
        . $tuile('EFFACER', count($listes['effacer']), '#A32014', 'score < ' . $modifier) . '</tr></table>';
    $sections = [
        ['garder', 'Garder', '#3f7a52', '#E8EFEA', 'score > ' . $garder],
        ['modifier', 'Modifier — prix, recette ou mise en avant', '#B0792A', '#F6E7CE', 'score de ' . $modifier . ' à ' . $garder],
        ['effacer', 'Effacer', '#A32014', '#F6ECED', 'score < ' . $modifier],
    ];
    foreach ($sections as [$cle, $titre, $coul, $fond, $crit]) {
        $l = $listes[$cle];
        $h .= '<div class="bande" style="background:' . $fond . ';border-color:' . $coul . '"><table width="100%" cellpadding="0" cellspacing="0"><tr>'
            . '<td style="font-family:Gotham,Helvetica,Arial,sans-serif;font-size:14pt;color:' . $coul . '">' . $e($titre) . '</td>'
            . '<td align="right" style="font-size:9pt;color:#5c5852">' . $e($crit) . ' · <b>' . count($l) . ' référence(s)</b></td></tr></table></div>';
        if ($l === []) { $h .= '<div style="font-size:9pt;color:#7a736a;margin:1mm 0 0 1mm">Aucune référence.</div>'; continue; }
        $h .= '<table class="t"><tr><th class="l">Référence</th><th class="l">Catégorie</th><th class="l">Fournisseur</th><th>Volume</th><th>Marge</th><th>Taux</th><th>Perte</th><th>Score</th><th style="text-align:center">Revue</th><th style="text-align:center">Validé</th></tr>';
        foreach ($l as $r) {
            $necL = filter_var($r['necessaire'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $sansV = filter_var($r['sansVente'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $h .= '<tr><td class="l" style="font-weight:400">' . $e($r['nom'] ?? '')
                . ($necL ? ' <span style="font-size:6.5pt;font-weight:normal;color:#3f7a52;border:0.6pt solid #C5D7CB;border-radius:2mm;padding:0 1.4mm;vertical-align:0.3mm">obligatoire</span>' : '')
                . ($sansV ? ' <span style="font-size:6.5pt;font-weight:normal;color:#7a736a;border:0.6pt solid #e6e0d8;border-radius:2mm;padding:0 1.4mm;vertical-align:0.3mm">sans vente</span>' : '')
                . '</td><td class="l" style="color:#7a736a">' . $e($r['cat'] ?? '') . '</td>'
                . '<td class="l" style="color:#7a736a">' . $e($r['fourn'] ?? '') . '</td>'
                . '<td>' . $e($r['vol'] ?? '') . '</td><td>' . $e($r['marge'] ?? '') . '</td><td>' . $e($r['taux'] ?? '') . '</td><td>' . $e($r['perte'] ?? '') . '</td>'
                . '<td style="font-weight:400;color:' . $coul . '">' . (int) round((float) ($r['score'] ?? 0)) . '</td>'
                . '<td style="text-align:center;font-size:9pt">' . $etoiles($r['revue'] ?? 0) . '</td>'
                . '<td style="text-align:center"><span style="display:inline-block;width:3.6mm;height:3.6mm;border:0.6pt solid #7a736a;border-radius:0.8mm"></span></td></tr>';
        }
        $h .= '</table>';
    }
    $h .= '</div>';
    $doc = '<!doctype html><html lang="fr"><head><meta charset="utf-8"><title>Arbitrage de gamme</title></head><body>' . $h . '</body></html>';
    $pdf = rapPdfRendu($doc, ['magasin' => 'Réseau', 'rapport' => 'Arbitrage de gamme ' . $lib,
        'genere' => date('d/m/Y à H:i'), 'envoye' => '']);
    if ($pdf === null) { http_response_code(501); return ['error' => 'aucun moteur PDF sur ce serveur']; }
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="arbitrage-gamme-' . date('Y-m-d') . '.pdf"');
    echo $pdf;
    exit;
}

/* ---------------------------------------------------------------------------
 * Le fournisseur de chaque référence.
 *
 * Le panel ne porte aucun fournisseur sur le produit. La chaîne existe
 * pourtant : produit → recette (id_recipe) → matières (/recipes/{id}) →
 * fournisseur (/material-suppliers/{id}/materials). On la remonte une fois,
 * par passes bornées dans le temps (l'écran rappelle tant que ce n'est pas
 * fini), et on grave le résultat sept jours. Une référence peut tenir de
 * plusieurs fournisseurs (le pain d'un sandwich et sa garniture) : on garde
 * la liste, dans l'ordre de la recette.
 * ------------------------------------------------------------------------- */

/** La carte gravée : pid → [fournisseurs]. Vide tant que rien n'est construit. */
function fournisseursCarte(): array
{
    $c = setting('apFournMap');
    if (!is_array($c) || !isset($c['produits']) || !is_array($c['produits'])) { return []; }
    $out = [];
    foreach ($c['produits'] as $pid => $l) { $out[(int) $pid] = array_values((array) $l); }
    return $out;
}

/**
 * GET /products/fournisseurs — construit (ou poursuit) la carte, dans un
 * budget de temps, et la rend. `pret` dit si tout le catalogue est couvert ;
 * sinon l'écran rappelle. `?refaire=1` repart de zéro.
 */
function ep_products_fournisseurs(): array
{
    $budget = max(3, min(40, (int) ($_GET['budget'] ?? 18)));
    $debut = microtime(true);
    $c = setting('apFournMap');
    $frais = is_array($c) && isset($c['quand'], $c['produits'], $c['restants'], $c['matieres'])
        && (int) $c['quand'] > time() - 7 * 86400 && empty($_GET['refaire']);
    $grave = function (array $c): void {
        Db::exec('INSERT INTO ceo_app_setting VALUES (?,?) ON DUPLICATE KEY UPDATE value = VALUES(value)',
            ['apFournMap', json_encode($c, JSON_UNESCAPED_UNICODE)]);
    };

    if (!$frais) {
        if (!PanelApi::configured()) { http_response_code(503); return ['error' => 'compte API non configuré']; }
        // 1. Les fournisseurs, puis les matières de chacun : matière → noms.
        $fours = [];
        foreach (PanelApi::toutes('/material-suppliers') as $f) {   // toutes les pages (28/11/2026)
            $id = (int) ($f['id'] ?? 0); $nom = trim((string) ($f['name'] ?? ''));
            if ($id > 0 && $nom !== '') { $fours[$id] = $nom; }
        }
        if ($fours === []) { http_response_code(502); return ['error' => 'liste des fournisseurs indisponible', 'detail' => PanelApi::$lastError]; }
        $req = [];
        foreach ($fours as $id => $nom) { $req[$id] = '/material-suppliers/' . $id . '/materials'; }
        $matieres = [];
        foreach (PanelApi::getParallele($req) as $id => $r) {
            foreach (analyseListe($r ?? []) as $m) {
                $mid = (int) ($m['id'] ?? 0);
                if ($mid <= 0) { continue; }
                $matieres[$mid][] = $fours[$id];
            }
        }
        // 2. Les références et leur recette : le catalogue local d'abord
        //    (product.id_recipe), le panel sinon.
        $recettes = [];
        try {
            foreach (Db::rows('SELECT id, id_recipe FROM product WHERE is_active = 1') as $p) {
                $recettes[(int) $p['id']] = $p['id_recipe'] !== null ? (int) $p['id_recipe'] : 0;
            }
        } catch (PDOException $e) { /* catalogue local absent */ }
        if ($recettes === []) {
            foreach (PanelApi::toutes('/products') as $p) {   // toutes les pages (28/11/2026 : la première seule s'arrêtait à 500)
                if ((int) ($p['is_active'] ?? 1) !== 1) { continue; }
                $recettes[(int) ($p['id'] ?? 0)] = (int) ($p['id_recipe'] ?? 0);
            }
            unset($recettes[0]);
        }
        $produits = [];
        $restants = [];
        foreach ($recettes as $pid => $rid) {
            if ($rid > 0) { $restants[] = $pid; } else { $produits[$pid] = []; }
        }
        $c = ['quand' => time(), 'fournisseurs' => count($fours), 'matieres' => $matieres,
            'recettes' => $recettes, 'produits' => $produits, 'restants' => $restants, 'total' => count($recettes)];
        $grave($c);
    }

    // 3. Les recettes restantes, par paquets, tant que le budget le permet.
    $matieres = $c['matieres'];
    while ($c['restants'] !== [] && microtime(true) - $debut < $budget) {
        $lot = array_splice($c['restants'], 0, 24);
        $req = [];
        foreach ($lot as $pid) { $req[$pid] = '/recipes/' . (int) $c['recettes'][$pid]; }
        foreach (PanelApi::getParallele($req) as $pid => $r) {
            if (!is_array($r)) {
                // Réponse manquante : la référence repasse en fin de file, une
                // seule fois — au second échec elle est notée sans fournisseur.
                if (empty($c['echecs'][$pid])) { $c['echecs'][$pid] = 1; $c['restants'][] = $pid; }
                else { $c['produits'][$pid] = []; }
                continue;
            }
            $noms = [];
            foreach ((array) ($r['materials'] ?? []) as $m) {
                foreach ($matieres[(int) ($m['id'] ?? 0)] ?? [] as $n) {
                    if (!in_array($n, $noms, true)) { $noms[] = $n; }
                }
            }
            $c['produits'][$pid] = $noms;
        }
        $grave($c);
    }

    $parProduit = [];
    foreach ($c['produits'] as $pid => $l) { $parProduit[(string) $pid] = array_values((array) $l); }
    return ['pret' => $c['restants'] === [], 'restant' => count($c['restants']), 'total' => (int) ($c['total'] ?? 0),
        'fournisseurs' => (int) ($c['fournisseurs'] ?? 0), 'quand' => date('Y-m-d H:i', (int) $c['quand']),
        'parProduit' => $parProduit];
}

/**
 * GET /products/couverture — jusqu'où va la caisse locale. Le scoring se
 * calcule sur le dernier mois qu'elle porte : il faut pouvoir le lire.
 */
function ep_products_couverture(): array
{
    try {
        $d = Db::row('SELECT /*+ MAX_EXECUTION_TIME(4000) */ MAX(insert_timestamp) AS dernier, MIN(insert_timestamp) AS premier FROM transaction');
        $mois = Db::rows("SELECT /*+ MAX_EXECUTION_TIME(6000) */ DATE_FORMAT(insert_timestamp, '%Y-%m') m, COUNT(*) n, COUNT(DISTINCT DATE(insert_timestamp)) jours
                            FROM transaction WHERE insert_timestamp >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
                        GROUP BY DATE_FORMAT(insert_timestamp, '%Y-%m') ORDER BY m");
    } catch (PDOException $e) { return ['error' => 'caisse locale indisponible']; }
    $ref = setting('periodeProduits');
    $fen = setting('periodeProduitsFenetre');
    return ['dernierTicket' => $d['dernier'] ?? null, 'premierTicket' => $d['premier'] ?? null,
        'periodeServie' => is_string($ref) ? $ref : null,
        'fenetre' => is_array($fen) ? $fen : null,
        'mois' => array_map(fn ($r) => ['mois' => $r['m'], 'tickets' => (int) $r['n'], 'jours' => (int) $r['jours']], $mois)];
}

/**
 * POST /products/categorie.pdf — UNE catégorie, complète, en paysage :
 * chaque référence avec tout ce que l'écran sait d'elle (fournisseur,
 * volume et sa ventilation par magasin, prix, achat, marge, taux, perte,
 * positions, score, revue, obligatoire, décision). L'écran envoie ses lignes,
 * le serveur met en page : le papier ne peut pas dire autre chose que lui.
 */
function wr_prod_categorie_pdf(): array
{
    $b = body();
    $cat = mb_substr(trim((string) ($b['categorie'] ?? '')), 0, 80);
    if ($cat === '') { http_response_code(422); return ['error' => 'catégorie manquante']; }
    $lignes = is_array($b['lignes'] ?? null) ? array_values(array_filter($b['lignes'], 'is_array')) : [];
    $mags = array_values(array_map(fn ($m) => mb_substr(trim((string) $m), 0, 40), (array) ($b['magasins'] ?? [])));
    $lib = mb_substr(trim((string) ($b['periode'] ?? '')), 0, 80);
    $pond = mb_substr(trim((string) ($b['ponderation'] ?? '')), 0, 160);
    $garder = (float) ($b['seuils']['garder'] ?? 70); $modifier = (float) ($b['seuils']['modifier'] ?? 50);
    $e = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $num = fn ($v, int $d = 0) => $v === null || $v === '' ? '' : number_format((float) $v, $d, ',', ' ');
    $eur = fn ($v) => $v === null || $v === '' ? '' : number_format((float) $v, 2, ',', ' ') . ' €';
    $pct = fn ($v, int $d = 0) => $v === null || $v === '' ? '' : number_format((float) $v * 100, $d, ',', ' ') . ' %';
    usort($lignes, fn ($u, $v) => (float) ($v['score'] ?? 0) <=> (float) ($u['score'] ?? 0));

    // Les totaux de la catégorie, et la ventilation par magasin.
    $volTot = 0.0; $caTot = 0.0; $mgTot = 0.0; $mgOk = false; $volMag = array_fill(0, count($mags), 0.0);
    $dec = ['Garder' => 0, 'Modifier' => 0, 'Effacer' => 0]; $nSans = 0; $nNec = 0;
    foreach ($lignes as $l) {
        $volTot += (float) ($l['vol'] ?? 0); $caTot += (float) ($l['ca'] ?? 0);
        if (isset($l['mg']) && $l['mg'] !== null && $l['mg'] !== '') { $mgTot += (float) $l['mg']; $mgOk = true; }
        foreach ((array) ($l['parMagasin'] ?? []) as $i => $v) { if (isset($volMag[$i])) { $volMag[$i] += (float) $v; } }
        $d = (string) ($l['decision'] ?? ''); if (isset($dec[$d])) { $dec[$d]++; }
        if (!empty($l['sansVente'])) { $nSans++; }
        if (!empty($l['necessaire'])) { $nNec++; }
    }
    $coul = ['Garder' => '#3f7a52', 'Modifier' => '#B0792A', 'Effacer' => '#A32014'];
    $fond = ['Garder' => '#E8EFEA', 'Modifier' => '#F6E7CE', 'Effacer' => '#F6ECED'];
    $etoiles = function ($n) {
        $n = (int) $n;
        if ($n <= 0) { return '<span style="color:#b8b2a8">&#9734;&#9734;&#9734;&#9734;&#9734;</span>'; }
        return '<span style="color:#B0792A">' . str_repeat('&#9733;', min(5, $n)) . '</span><span style="color:#e6e0d8">' . str_repeat('&#9734;', max(0, 5 - $n)) . '</span>';
    };
    $css = '<style>
      .doc{font-family:Gotham,Helvetica,Arial,sans-serif;color:#1c1a17;font-size:9.5pt}
      table.t{border-collapse:collapse;width:100%;font-size:7.6pt}
      table.t th{font-size:6.3pt;text-transform:uppercase;letter-spacing:0.04em;color:#7a736a;text-align:right;padding:1.1mm 1.2mm;border-bottom:0.5pt solid #e6e0d8;vertical-align:bottom}
      table.t td{padding:1.1mm 1.2mm;border-bottom:0.4pt solid #e6e0d8;text-align:right;vertical-align:middle}
      table.t th.l,table.t td.l{text-align:left}
      table.t th.c,table.t td.c{text-align:center}
      table.t th.mag{color:#8D1D2C;background:#FBF9F5}
      table.t td.mag{background:#FBF9F5}
      table.t tr{page-break-inside:avoid}
      table.t tfoot td{font-weight:400;border-top:1pt solid #1c1a17;background:#F7F4EF}
      .badge{display:inline-block;border-radius:2mm;padding:0.3mm 1.6mm;font-size:6.6pt;font-weight:400}
      .etq{font-size:6pt;font-weight:normal;color:#7a736a;border:0.5pt solid #e6e0d8;border-radius:2mm;padding:0 1.2mm;vertical-align:0.3mm}
    </style>';
    $logo = rapLogoDataUri();
    $h = $css . '<div class="doc">'
        . '<table width="100%" cellpadding="0" cellspacing="0" style="border-bottom:2px solid #8D1D2C;padding-bottom:2mm;margin-bottom:3mm"><tr>'
        . '<td>' . ($logo !== '' ? '<img src="' . $logo . '" style="height:30px">' : '<b>L’Atelier by</b>') . '</td>'
        . '<td align="right" style="font-size:10px;color:#7a736a;line-height:1.5"><b style="display:block;font-size:15px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:#1c1a17">Fiche de catégorie : réseau</b><br>' . $e($lib) . ' · scoring produits</td></tr></table>'
        . '<div style="font-family:Gotham,Helvetica,Arial,sans-serif;font-size:18pt;margin:0 0 0.5mm">' . $e($cat) . '</div>'
        . '<div style="font-size:8pt;color:#5c5852;margin-bottom:2.5mm">' . count($lignes) . ' référence(s), toutes les informations de l’écran Scoring.'
        . ($pond !== '' ? ' Score : ' . $e($pond) . '.' : '')
        . ' Décision : garder au-dessus de ' . $num($garder) . ', modifier à partir de ' . $num($modifier) . ', effacer en dessous ; « obligatoire » prime.'
        . ($nSans > 0 ? ' <b>Sans vente</b> (' . $nSans . ') : au catalogue, rien de vendu sur la période.' : '') . '</div>';
    // Les tuiles : ce que pèse la catégorie.
    $tuile = fn (string $cap, string $val, string $sous) => '<td style="border:1.2px solid #F6E7CE;background:#F6E7CE;border-radius:3mm;padding:2mm 2mm;text-align:center">'
        . '<div style="font-size:6.8pt;font-weight:400;letter-spacing:0.09em;color:#7a736a">' . $cap . '</div>'
        . '<div style="font-family:Gotham,Helvetica,Arial,sans-serif;font-size:13pt;color:#1c1a17">' . $val . '</div>'
        . '<div style="font-size:6.5pt;color:#5c5852">' . $e($sous) . '</div></td>';
    $h .= '<table width="100%" cellpadding="0" cellspacing="3"><tr>'
        . $tuile('RÉFÉRENCES', (string) count($lignes), ($nNec ? $nNec . ' obligatoire(s) · ' : '') . $nSans . ' sans vente')
        . $tuile('VOLUME', $num($volTot), 'pièces vendues sur la période')
        . $tuile('CHIFFRE D’AFFAIRES', $eur($caTot), $volTot > 0 ? 'prix moyen ' . $eur($caTot / $volTot) : '')
        . $tuile('MARGE BRUTE', $mgOk ? $eur($mgTot) : 'n.d.', $mgOk && $caTot > 0 ? $pct($mgTot / $caTot, 1) . ' du CA' : 'coût matière absent')
        . $tuile('DÉCISIONS', '<span style="color:#3f7a52">' . $dec['Garder'] . '</span> · <span style="color:#B0792A">' . $dec['Modifier'] . '</span> · <span style="color:#A32014">' . $dec['Effacer'] . '</span>', 'garder · modifier · effacer')
        . '</tr></table>';
    // La ventilation de la catégorie par magasin.
    if ($mags !== [] && $volTot > 0) {
        $h .= '<table width="100%" cellpadding="0" cellspacing="3" style="margin-top:1mm"><tr>';
        foreach ($mags as $i => $m) {
            $h .= '<td style="border:0.6pt solid #e6e0d8;border-radius:2mm;padding:1.4mm 2mm"><div style="font-size:6.5pt;color:#7a736a;text-transform:uppercase;letter-spacing:0.05em">' . $e($m) . '</div>'
                . '<div style="font-size:10pt"><b>' . $num($volMag[$i]) . '</b> <span style="font-size:7pt;color:#5c5852">pièces · ' . $pct($volMag[$i] / $volTot) . '</span></div></td>';
        }
        $h .= '</tr></table>';
    }
    // Le tableau complet.
    $h .= '<table class="t" style="margin-top:3mm"><thead><tr><th class="l">Référence</th><th class="l">Fournisseur</th><th>Volume</th>';
    foreach ($mags as $m) { $h .= '<th class="mag">' . $e(preg_replace('/^Atelier by\s*-?\s*/u', '', $m)) . '</th>'; }
    $h .= '<th>CA</th><th>PV</th><th>Achat</th><th>Marge</th><th>Taux</th><th>Perte</th><th>Pos. gén.</th><th>Pos. cat.</th><th>Score</th><th class="c">Revue</th><th class="c">Décision</th></tr></thead><tbody>';
    foreach ($lignes as $l) {
        $d = (string) ($l['decision'] ?? '');
        $h .= '<tr><td class="l" style="font-weight:400">' . $e($l['nom'] ?? '')
            . (!empty($l['necessaire']) ? ' <span class="etq" style="color:#3f7a52;border-color:#C5D7CB">obligatoire</span>' : '')
            . (!empty($l['sansVente']) ? ' <span class="etq">sans vente</span>' : '')
            . '<div style="font-size:6pt;color:#7a736a;font-weight:normal">' . $e($l['id'] ?? '') . ((string) ($l['motifPerte'] ?? '') !== '' ? ' · rebut : ' . $e($l['motifPerte']) : '') . '</div></td>'
            . '<td class="l" style="color:#7a736a">' . $e($l['fourn'] ?? '') . '</td>'
            . '<td style="font-weight:400">' . $num($l['vol'] ?? 0) . '</td>';
        foreach ($mags as $i => $m) { $v = (array) ($l['parMagasin'] ?? []); $h .= '<td class="mag">' . (isset($v[$i]) ? $num($v[$i]) : '') . '</td>'; }
        $h .= '<td>' . $eur($l['ca'] ?? null) . '</td><td>' . $eur($l['pv'] ?? null) . '</td><td>' . $eur($l['achat'] ?? null) . '</td><td>' . $eur($l['marge'] ?? null) . '</td>'
            . '<td>' . $pct($l['taux'] ?? null) . '</td><td>' . $pct($l['perte'] ?? null, 1) . ((isset($l['jete']) && $l['jete'] !== null && $l['jete'] !== '') ? ' <span style="color:#7a736a">(' . $num($l['jete']) . ')</span>' : '') . '</td>'
            . '<td style="color:#7a736a">' . $e($l['posG'] ?? '') . '</td><td style="color:#7a736a">' . $e($l['posC'] ?? '') . '</td>'
            . '<td style="font-weight:400;color:' . ($coul[$d] ?? '#1c1a17') . '">' . (int) round((float) ($l['score'] ?? 0)) . '</td>'
            . '<td class="c" style="font-size:8pt">' . $etoiles($l['revue'] ?? 0) . '</td>'
            . '<td class="c"><span class="badge" style="color:' . ($coul[$d] ?? '#1c1a17') . ';background:' . ($fond[$d] ?? '#e6e0d8') . '">' . $e($d) . (!empty($l['necessaire']) ? ' ✓' : '') . '</span></td></tr>';
    }
    $h .= '</tbody><tfoot><tr><td class="l">Total catégorie</td><td></td><td>' . $num($volTot) . '</td>';
    foreach ($mags as $i => $m) { $h .= '<td class="mag">' . $num($volMag[$i]) . '</td>'; }
    $h .= '<td>' . $eur($caTot) . '</td><td></td><td></td><td>' . ($mgOk ? $eur($mgTot) : '') . '</td><td>' . ($mgOk && $caTot > 0 ? $pct($mgTot / $caTot) : '') . '</td><td></td><td></td><td></td><td></td><td></td><td></td></tr></tfoot></table>'
        . '<div style="font-size:6.8pt;color:#7a736a;margin-top:2mm">Volume, CA et ventilation par magasin : ventes du panel sur la période. Achat = coût matière (recettes du réseau, panel, ou saisie du cockpit). Perte = jeté / (vendu + jeté), le nombre jeté entre parenthèses. Positions par CA, sur la gamme entière et dans la catégorie.</div>';
    $h .= apCategorieDouzeMois($cat, $lignes, $e, $num, $eur);
    $h .= '</div>';
    $doc = '<!doctype html><html lang="fr"><head><meta charset="utf-8"><title>' . $e($cat) . '</title></head><body>' . $h . '</body></html>';
    $pdf = rapPdfRendu($doc, ['magasin' => 'Réseau', 'rapport' => 'Catégorie ' . $cat . ' · ' . $lib,
        'genere' => date('d/m/Y à H:i'), 'envoye' => '', 'paysage' => true]);
    if ($pdf === null) { http_response_code(501); return ['error' => 'aucun moteur PDF sur ce serveur']; }
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="categorie-' . preg_replace('/[^a-z0-9]+/i', '-', mb_strtolower($cat)) . '-' . date('Y-m-d') . '.pdf"');
    echo $pdf;
    exit;
}

/**
 * Le 20/80 du catalogue, à imprimer (18/10/2026, demande de Sam : « les 20 % de produits qui font 80 % du CA, et
 * l'analyse du prix et du volume par magasin »). L'écran envoie ses lignes — les références qui font ensemble 80 % du
 * chiffre du réseau sur la période du score, la plus grosse d'abord, avec le prix encaissé et les pièces de chaque magasin
 * (/analyse/prix-volume, même étendue) — et le serveur met en page : le papier dit ce que dit l'écran.
 */

/**
 * Par magasin, sur les références du 20/80 : combien il en vend, son prix face au prix réseau (écart moyen, plus cher /
 * moins cher), son volume à taille égale face aux autres, ce qu'un alignement sur le prix réseau changerait (€/mois), et
 * celles qu'il ne vend pas. Rend [sid => {...}].
 */
function ppSynthese(array $lignes, array $mags): array
{
    $out = [];
    foreach ($mags as $m) {
        $sid = (string) ($m['id'] ?? '');
        $o = ['nom' => (string) ($m['nom'] ?? $sid), 'vendues' => 0, 'absentes' => [], 'ecarts' => [], 'rels' => [], 'cher' => 0, 'moinsCher' => 0, 'auMed' => 0.0];
        foreach ($lignes as $l) {
            $x = is_array($l['mag'][$sid] ?? null) ? $l['mag'][$sid] : null;
            if ($x === null || (float) ($x['q'] ?? 0) <= 0) { $o['absentes'][] = (string) ($l['nom'] ?? ''); continue; }
            $o['vendues']++;
            $p = isset($x['p']) ? (float) $x['p'] : null; $med = isset($l['med']) ? (float) $l['med'] : null;
            if ($p !== null && $p > 0 && $med !== null && $med > 0) {
                $o['ecarts'][] = 100 * ($p / $med - 1);
                // La règle des prix différents : 2 % ET 5 centimes au moins (en dessous, le bruit des remises).
                if ($p >= $med * 1.02 && $p - $med >= 0.05) { $o['cher']++; }
                elseif ($p <= $med * 0.98 && $med - $p >= 0.05) { $o['moinsCher']++; }
            }
            if (isset($x['rel']) && is_numeric($x['rel'])) { $o['rels'][] = (float) $x['rel']; }
            if (isset($x['auMed']) && is_numeric($x['auMed'])) { $o['auMed'] += (float) $x['auMed']; }
        }
        $moy = static fn (array $v) => $v === [] ? null : array_sum($v) / count($v);
        $o['prixIndice'] = $moy($o['ecarts']);
        $o['volIndice'] = $moy($o['rels']);
        unset($o['ecarts'], $o['rels']);
        $out[$sid] = $o;
    }
    return $out;
}

/** La catégorie d'une référence, telle que le PDF la range. */
function ppCat(array $r): string
{
    $c = trim((string) ($r['cat'] ?? ''));
    return $c !== '' ? $c : 'Sans catégorie';
}

/** Rangées du meilleur au moins bon : $s décroissant (les vides en bas), puis $ca décroissant, puis le nom. */
function ppTri(string $s, string $ca): callable
{
    return static fn ($a, $b) => ((($a[$s] ?? null) === null) <=> (($b[$s] ?? null) === null))
        ?: ((float) ($b[$s] ?? 0) <=> (float) ($a[$s] ?? 0))
        ?: ((float) ($b[$ca] ?? 0) <=> (float) ($a[$ca] ?? 0))
        ?: strcmp((string) ($a['nom'] ?? ''), (string) ($b['nom'] ?? ''));
}

/**
 * Le 20/80 de chaque catégorie (18/10/2026) : les références vendues qui font ensemble $seuil % du chiffre de leur
 * catégorie, la plus grosse d'abord. Rend [{cat, ca, refs, vendues, top: [référence…]}], la catégorie au plus gros
 * chiffre d'abord.
 */
function ppParCategorie(array $refs, int $seuil = 80): array
{
    $g = [];
    foreach ($refs as $r) { if (is_array($r)) { $g[ppCat($r)][] = $r; } }
    $out = [];
    foreach ($g as $c => $l) {
        $v = array_values(array_filter($l, static fn ($r) => (float) ($r['ca'] ?? 0) > 0));
        usort($v, ppTri('ca', 'ca'));
        $tot = array_sum(array_map(static fn ($r) => (float) $r['ca'], $v));
        $top = []; $cum = 0.0;
        foreach ($v as $r) { if ($cum >= $tot * $seuil / 100) { break; } $top[] = $r; $cum += (float) $r['ca']; }
        $out[] = ['cat' => (string) $c, 'ca' => $tot, 'refs' => count($l), 'vendues' => count($v), 'top' => $top];
    }
    usort($out, static fn ($a, $b) => ($b['ca'] <=> $a['ca']) ?: strcmp($a['cat'], $b['cat']));
    return $out;
}

/**
 * L'assortiment proposé, catégorie par catégorie : depuis le 19/11/2026 (docs/audit-rail.md § 4.2), il n'est plus
 * calculé ici (6 classiques + 2 par saison du panel). C'est celui de Comptoir › Structure de gamme, avec les règles et
 * les décisions du réseau, que l'écran envoie (`structure`, sgProposition dans structure-gamme.js) : un seul calcul.
 */

/**
 * L'assortiment proposé, mis en page : une fiche par catégorie, en quatre colonnes qui se lisent de gauche à droite —
 * toute l'année, saisons et périodes, à arbitrer, à retirer —, en gros caractères, sans emoji (le moteur PDF du serveur
 * les imprime mal). Les listes viennent de la Structure de gamme (sgProposition) ; sans elle, on le dit.
 *
 * @param array|null $S { regles:{base,std,max,sai,seuil}, saisons:[{id,nom,lib}], periodes:[…], cats:[{cat, refs,
 *                       standard, garder, saisons:{id:[…]}, periodes:{id:[…]}, arbitrer, observation, desactiver}] }
 */
function ppDocProposition(?array $S, callable $e): string
{
    $titre = '<div class="saut"></div><h2 style="font-size:17pt">L’assortiment proposé, catégorie par catégorie</h2>';
    if ($S === null || !is_array($S['cats'] ?? null)) {
        return $titre . '<div class="ko" style="font-size:10pt">La structure de gamme n’a pas pu être lue : l’assortiment proposé n’est pas imprimé. '
            . 'Il se lit dans le cockpit, Comptoir › Structure de gamme.</div>';
    }
    $R = is_array($S['regles'] ?? null) ? $S['regles'] : [];
    $num = static fn ($v) => str_replace('.', ',', (string) (0 + (float) $v));
    $std = $num($R['std'] ?? 80); $max = (int) ($R['max'] ?? 6); $sai = (int) ($R['sai'] ?? 4); $seuil = $num($R['seuil'] ?? 3);
    $base = ($R['base'] ?? 'ca') === 'mg' ? 'de la marge' : 'du chiffre';
    $liste = static fn ($l) => array_values(array_filter((array) $l, static fn ($x) => is_array($x) && trim((string) ($x['nom'] ?? '')) !== ''));
    $noms = []; foreach (array_merge((array) ($S['saisons'] ?? []), (array) ($S['periodes'] ?? [])) as $x) {
        if (is_array($x) && ($x['id'] ?? '') !== '') { $noms[(string) $x['id']] = '<b>' . $e($x['nom'] ?? '') . '</b>' . (($x['lib'] ?? '') !== '' ? ' <span class="mu">' . $e($x['lib']) . '</span>' : ''); }
    }
    $COUL = ['g' => ['#E8EFEA', '#3f7a52'], 's' => ['#F6E7CE', '#7A5207'], 'a' => ['#FBF9F5', '#5c5852'], 'r' => ['#F6ECED', '#A61E1E']];
    $tete = static fn (string $k, string $n, string $t, string $sous) => '<td style="width:25%;vertical-align:top;background:' . $COUL[$k][0] . ';border-radius:2mm;padding:2mm 2.5mm">'
        . '<div style="font-size:11pt;color:' . $COUL[$k][1] . '"><span style="display:inline-block;width:5.2mm;height:5.2mm;line-height:5.2mm;border-radius:50%;background:' . $COUL[$k][1]
        . ';color:#fff;text-align:center;font-size:9pt;font-weight:400;margin-right:1.5mm">' . $n . '</span><b>' . $t . '</b></div><div style="font-size:8.6pt;color:#3d3833;margin-top:0.8mm">' . $sous . '</div></td>';
    $li = static fn (array $r, string $note = '') => '<div style="margin:0 0 1.5mm">' . $e($r['nom']) . ($note !== '' ? '<div style="font-size:8.8pt;margin-top:0.2mm">' . $note . '</div>' : '') . '</div>';
    $vide = static fn (string $t) => '<div class="mu" style="font-size:8.6pt">' . $t . '</div>';

    $nAn = 0; $nSai = 0; $nArb = 0; $nRet = 0; $nRetO = 0; $nTot = 0; $fiches = '';
    foreach ($S['cats'] as $C) {
        if (!is_array($C)) { continue; }
        $an = array_merge($liste($C['standard'] ?? []), $liste($C['garder'] ?? []));
        $saiCat = []; $vus = [];
        foreach (['saisons', 'periodes'] as $k) {
            foreach ((array) ($C[$k] ?? []) as $id => $l) {
                $l = $liste($l); if ($l === []) { continue; }
                $saiCat[(string) $id] = $l;
                foreach ($l as $r) { $vus[(string) ($r['id'] ?? $r['nom'])] = true; }
            }
        }
        $arb = array_merge($liste($C['arbitrer'] ?? []), $liste($C['observation'] ?? []));
        $ret = $liste($C['desactiver'] ?? []);
        $nAn += count($an); $nSai += count($vus); $nArb += count($arb); $nRet += count($ret); $nTot += (int) ($C['refs'] ?? 0);
        $nRetO += count(array_filter($ret, static fn ($r) => !empty($r['oblig'])));
        $gar = array_map(static fn ($r) => (string) ($r['id'] ?? ''), $liste($C['garder'] ?? []));
        $obs = array_map(static fn ($r) => (string) ($r['id'] ?? ''), $liste($C['observation'] ?? []));
        $col1 = implode('', array_map(static fn ($r) => $li($r, in_array((string) ($r['id'] ?? ''), $gar, true) ? '<span class="mu">gardée à la main, hors standard</span>' : ''), $an)) ?: $vide('Aucune référence vendue toute l’année.');
        $col2 = '';
        foreach ($saiCat as $id => $l) {
            $col2 .= '<div style="margin:0 0 2mm"><div style="font-size:9.6pt">' . ($noms[$id] ?? $e($id)) . '</div><div style="margin-top:0.4mm">'
                . implode('<br>', array_map(static fn ($r) => $e($r['nom']), $l)) . '</div></div>';
        }
        if ($col2 === '') { $col2 = $vide('Pas de produit de saison dans cette catégorie.'); }
        $col3 = implode('', array_map(static fn ($r) => $li($r, in_array((string) ($r['id'] ?? ''), $obs, true) ? '<span class="mu">nouveauté, jugée à 6 mois de ventes</span>' : ''), $arb)) ?: $vide('Rien à arbitrer.');
        $col4 = implode('', array_map(static fn ($r) => $li($r, !empty($r['oblig']) ? '<b class="ko">obligatoire aujourd’hui</b>' : ''), $ret)) ?: $vide('Rien à retirer.');
        $col = static fn (string $k, string $corps) => '<td style="width:25%;vertical-align:top;padding:2.5mm 3mm;border-top:2.5pt solid ' . $COUL[$k][1] . '">' . $corps . '</td>';
        $fiches .= '<div style="page-break-inside:avoid;border:0.8pt solid #e6e0d8;border-radius:2.5mm;margin-bottom:4mm;font-size:11pt">'
            . '<div style="padding:2.2mm 3mm;border-bottom:0.6pt solid #e6e0d8"><span style="font-size:14pt"><b>' . $e($C['cat'] ?? '') . '</b></span>'
            . ' <span style="font-size:9.5pt;color:#5c5852">— aujourd’hui ' . (int) ($C['refs'] ?? 0) . ' produit' . ((int) ($C['refs'] ?? 0) > 1 ? 's' : '') . ' → ' . count($an) . ' toute l’année'
            . ($vus !== [] ? ' + ' . count($vus) . ' de saison' : '') . ', ' . count($arb) . ' à arbitrer, ' . count($ret) . ' à retirer</span></div>'
            . '<table width="100%" cellpadding="0" cellspacing="0"><tr>' . $col('g', $col1) . $col('s', $col2) . $col('a', $col3) . $col('r', $col4) . '</tr></table></div>';
    }
    return $titre
        . '<div style="font-size:9.5pt;color:#3d3833;margin:1mm 0 3mm">Le calcul de Comptoir › Structure de gamme, sur les ventes réseau de douze mois, avec les règles et les décisions du réseau. Chaque fiche se lit de gauche à droite.</div>'
        . '<table width="100%" cellpadding="0" cellspacing="4" style="margin-bottom:3mm"><tr>'
        . $tete('g', '1', 'Toute l’année', 'Les références vendues toute l’année qui font ' . $std . ' % ' . $base . ' de la catégorie, ' . $max . ' au plus ; et celles gardées à la main.')
        . $tete('s', '2', 'Saisons et périodes', 'Pour chaque saison et chaque période (Noël, Nouvel An, Pâques) : ' . $sai . ' au plus, de la même façon.')
        . $tete('a', '3', 'À arbitrer', 'Ni retenues ni sous le seuil : à garder hors structure ou à retirer. Les nouveautés y attendent 6 mois.')
        . $tete('r', '4', 'À retirer', 'Moins de ' . $seuil . ' % du chiffre de leur catégorie, sur les mois où elles se vendent.')
        . '</tr></table>'
        . '<div style="font-size:10pt;margin-bottom:4mm;padding:2mm 3mm;border:0.8pt solid #e6e0d8;border-radius:2mm">Au total, <b>' . $nTot . ' produits</b> aujourd’hui. Proposé : <b>'
        . $nAn . ' toute l’année</b>, <b>' . $nSai . ' de saison</b>, <b>' . $nArb . ' à arbitrer</b>, <b>' . $nRet . ' à retirer</b>'
        . ($nRetO > 0 ? ', dont <b class="ko">' . $nRetO . ' obligatoire' . ($nRetO > 1 ? 's' : '') . ' aujourd’hui</b>' : '') . '.</div>'
        . $fiches;
}

/** Le document HTML du 20/80 (sans le PDF) : séparé de la route pour se tester sans moteur PDF. */
function ppDoc(array $b): string
{
    $lignes = array_values(array_filter((array) ($b['lignes'] ?? []), 'is_array'));
    $mags = array_values(array_filter((array) ($b['magasins'] ?? []), static fn ($m) => is_array($m) && ($m['id'] ?? '') !== ''));
    $caTot = (float) ($b['caTotal'] ?? 0);
    $nTot = (int) ($b['totalRefs'] ?? 0);
    $seuil = (int) ($b['seuil'] ?? 80);
    $per = mb_substr(trim((string) ($b['periode'] ?? '')), 0, 80);
    $perPx = mb_substr(trim((string) ($b['periodePrix'] ?? '')), 0, 80);
    $e = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $num = static fn ($v, int $d = 0) => $v === null || $v === '' ? '' : number_format((float) $v, $d, ',', ' ');
    $eur = static fn ($v, int $d = 2) => $v === null || $v === '' ? '' : number_format((float) $v, $d, ',', ' ') . ' €';
    // Le signe se lit sur la valeur ARRONDIE : un écart de −0,02 % s'écrit « 0,0 % », pas « −0,0 % ».
    $pc = static function ($v, int $d = 0): string {
        if ($v === null) { return '—'; }
        $r = round((float) $v, $d);
        return ($r > 0 ? '+' : ($r < 0 ? '−' : '')) . number_format(abs($r), $d, ',', ' ') . ' %';
    };
    usort($lignes, static fn ($u, $v) => (float) ($v['ca'] ?? 0) <=> (float) ($u['ca'] ?? 0));
    $caPar = array_sum(array_map(static fn ($l) => (float) ($l['ca'] ?? 0), $lignes));
    $mgPond = 0.0; $caMg = 0.0;
    foreach ($lignes as $l) { if (isset($l['mn']) && is_numeric($l['mn'])) { $mgPond += (float) $l['mn'] * (float) ($l['ca'] ?? 0); $caMg += (float) ($l['ca'] ?? 0); } }
    $css = '<style>
      .doc{font-family:Gotham,Helvetica,Arial,sans-serif;color:#1c1a17;font-size:9pt}
      h2{font-family:Gotham,Helvetica,Arial,sans-serif;font-weight:normal;font-size:14pt;margin:5mm 0 1mm}
      table.t{border-collapse:collapse;width:100%;font-size:7.4pt}
      table.t thead{display:table-header-group}
      table.t th{font-size:6.2pt;text-transform:uppercase;letter-spacing:0.04em;color:#7a736a;text-align:right;padding:1mm 1.2mm;border-bottom:0.5pt solid #e6e0d8;vertical-align:bottom}
      table.t td{padding:1mm 1.2mm;border-bottom:0.4pt solid #e6e0d8;text-align:right;vertical-align:middle}
      table.t th.l,table.t td.l{text-align:left}
      table.t th.c,table.t td.c{text-align:center}
      table.t tr{page-break-inside:avoid}
      .mu{color:#7a736a}.bas{color:#2F5D8A;font-weight:400}.haut{color:#B0792A;font-weight:400}.ok{color:#3f7a52}.ko{color:#A61E1E}
      .saut{page-break-before:always}
      table.t.grand{font-size:9pt} table.t.grand th{font-size:7.4pt}
    </style>';
    $logo = function_exists('rapLogoDataUri') ? rapLogoDataUri() : '';
    $h = $css . '<div class="doc">'
        . '<table width="100%" cellpadding="0" cellspacing="0" style="border-bottom:2px solid #8D1D2C;padding-bottom:2mm;margin-bottom:3mm"><tr>'
        . '<td>' . ($logo !== '' ? '<img src="' . $logo . '" style="height:30px">' : '<b>L’Atelier by</b>') . '</td>'
        . '<td align="right" style="font-size:10px;color:#7a736a;line-height:1.5"><b style="display:block;font-size:15px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:#1c1a17">Catalogue : le 20/80 du réseau</b><br>' . $e($per) . '</td></tr></table>'
        . '<div style="font-family:Gotham,Helvetica,Arial,sans-serif;font-size:18pt;margin:0 0 0.5mm">Les références qui font ' . $seuil . ' % du chiffre</div>'
        . '<div style="font-size:8pt;color:#5c5852;margin-bottom:2.5mm">Le chiffre d’affaires de chaque référence sur la période du score (' . $e($per) . '), la plus grosse d’abord, jusqu’à '
        . $seuil . ' % du chiffre du réseau. Puis, pour elles, le prix encaissé et le volume de chaque magasin (' . $e($perPx ?: $per) . ').</div>';
    $tuile = static fn (string $cap, string $val, string $sous) => '<td style="border:1.2px solid #F6E7CE;background:#F6E7CE;border-radius:3mm;padding:2mm;text-align:center">'
        . '<div style="font-size:6.8pt;font-weight:400;letter-spacing:0.09em;color:#7a736a">' . $cap . '</div>'
        . '<div style="font-family:Gotham,Helvetica,Arial,sans-serif;font-size:13pt;color:#1c1a17">' . $val . '</div>'
        . '<div style="font-size:6.5pt;color:#5c5852">' . $sous . '</div></td>';
    $h .= '<table width="100%" cellpadding="0" cellspacing="3"><tr>'
        . $tuile('RÉFÉRENCES', count($lignes) . ($nTot > 0 ? ' / ' . $nTot : ''), $nTot > 0 ? $e($num(100 * count($lignes) / $nTot, 0) . ' % des références vendues') : '')
        . $tuile('LEUR CHIFFRE', $e($eur($caPar, 0)), $caTot > 0 ? $e($num(100 * $caPar / $caTot, 1) . ' % du chiffre du réseau (' . $eur($caTot, 0) . ')') : '')
        . $tuile('MARGE NETTE', $caMg > 0 ? $e($num($mgPond / $caMg, 0) . ' %') : 'n.d.', 'moyenne pondérée par le chiffre (prix moyen − matière)')
        . $tuile('MAGASINS', (string) count($mags), 'lus pour le prix et le volume')
        . '</tr></table>';
    // La courbe de Pareto : la part cumulée du chiffre selon la part des références (toute la gamme vendue).
    $cum = array_values(array_filter((array) ($b['courbe'] ?? []), 'is_numeric'));
    if (count($cum) >= 2) {
        $W = 250; $H = 70; $n = count($cum) - 1;
        $pts = implode(' ', array_map(static fn ($v, $i) => round($i * $W / $n, 1) . ',' . round($H - $H * max(0, min(100, (float) $v)) / 100, 1), $cum, array_keys($cum)));
        $xs = $nTot > 0 ? round($W * count($lignes) / $nTot, 1) : null;
        $h .= '<table width="100%" style="margin-top:2mm"><tr><td style="width:95mm"><svg width="95mm" height="30mm" viewBox="-2 -4 254 80">'
            . '<line x1="0" y1="' . round($H - $H * $seuil / 100, 1) . '" x2="250" y2="' . round($H - $H * $seuil / 100, 1) . '" stroke="#F6E7CE" stroke-width="0.8" stroke-dasharray="3,2"/>'
            . ($xs !== null ? '<line x1="' . $xs . '" y1="0" x2="' . $xs . '" y2="70" stroke="#F6E7CE" stroke-width="0.8" stroke-dasharray="3,2"/>' : '')
            . '<polyline points="' . $pts . '" fill="none" stroke="#8D1D2C" stroke-width="1.6"/>'
            . '<line x1="0" y1="70" x2="250" y2="70" stroke="#e6e0d8" stroke-width="0.6"/></svg></td>'
            . '<td style="font-size:7.5pt;color:#5c5852;vertical-align:middle;padding-left:4mm">La courbe : la part cumulée du chiffre (en hauteur) selon la part des références (en largeur), de la plus vendue à la moins vendue. '
            . ($nTot > 0 ? '<b>' . $num(100 * count($lignes) / $nTot, 0) . ' % des références</b> font ' . $seuil . ' % du chiffre.' : '') . '</td></tr></table>';
    }
    // Le tableau du 20/80.
    $h .= '<table class="t" style="margin-top:2mm"><thead><tr><th>#</th><th class="l">Référence</th><th class="l">Catégorie</th><th>Chiffre</th><th>Part</th><th>Cumul</th><th>Volume</th><th>Prix moyen</th><th>Marge nette</th><th>Score</th><th class="c">Décision</th><th class="c">Oblig.</th></tr></thead><tbody>';
    $cumul = 0.0; $i = 0;
    foreach ($lignes as $l) {
        $i++; $ca = (float) ($l['ca'] ?? 0); $cumul += $ca;
        $h .= '<tr><td class="mu">' . $i . '</td><td class="l"><b>' . $e($l['nom'] ?? '') . '</b></td><td class="l mu">' . $e($l['cat'] ?? '') . '</td>'
            . '<td>' . $eur($ca, 0) . '</td><td>' . ($caTot > 0 ? $num(100 * $ca / $caTot, 1) . ' %' : '') . '</td><td class="mu">' . ($caTot > 0 ? $num(100 * $cumul / $caTot, 0) . ' %' : '') . '</td>'
            . '<td>' . $num($l['vol'] ?? null) . '</td><td>' . $eur($l['prix'] ?? null) . '</td><td>' . (isset($l['mn']) && $l['mn'] !== null ? $num($l['mn']) . ' %' : '—') . '</td>'
            . '<td>' . $num($l['score'] ?? null) . '</td><td class="c">' . $e($l['decision'] ?? '') . '</td><td class="c">' . (!empty($l['oblig']) ? '✓' : '') . '</td></tr>';
    }
    $h .= '</tbody></table>';

    // Le 20/80 de chaque catégorie (18/10/2026), puis l'assortiment proposé de la Structure de gamme (19/11/2026) — quand
    // l'écran envoie toute la gamme.
    $refs = array_slice(array_values(array_filter((array) ($b['refs'] ?? []), 'is_array')), 0, 3000);
    if ($refs !== []) {
        $PC = ppParCategorie($refs, $seuil);
        $h .= '<div class="saut"></div><h2 style="font-size:17pt">Le ' . (100 - $seuil) . '/' . $seuil . ', catégorie par catégorie</h2>'
            . '<div style="font-size:9.5pt;color:#3d3833;margin:1mm 0 3mm">Dans chaque catégorie, les produits qui font ensemble ' . $seuil . ' % de son chiffre (' . $e($per) . '), du plus vendu au moins vendu. '
            . '<b>Part</b> : sa part du chiffre de la catégorie ; <b>cumul</b> : la part des produits au-dessus, lui compris.</div>';
        $blocs = []; $muettes = [];
        foreach ($PC as $c) {
            if ($c['top'] === []) { $muettes[] = $c['cat']; continue; }
            $t = '<div style="border:0.8pt solid #e6e0d8;border-radius:2mm;padding:2mm 2.5mm 1mm;margin-bottom:3mm;page-break-inside:avoid">'
                . '<div style="font-size:12pt;margin-bottom:1mm"><b>' . $e($c['cat']) . '</b> <span class="mu" style="font-size:9pt">· ' . count($c['top']) . ' sur ' . $c['vendues']
                . ' référence' . ($c['vendues'] > 1 ? 's' : '') . ' vendue' . ($c['vendues'] > 1 ? 's' : '') . ' · ' . $e($eur($c['ca'], 0))
                . ($caTot > 0 ? ' · ' . $e($num(100 * $c['ca'] / $caTot, 1)) . ' % du réseau' : '') . '</span></div>'
                . '<table class="t grand"><thead><tr><th>#</th><th class="l">Produit</th><th>Chiffre</th><th>Part</th><th>Cumul</th><th>Marge nette</th><th class="c">Obligatoire</th></tr></thead><tbody>';
            $cu = 0.0; $i = 0;
            foreach ($c['top'] as $r) {
                $i++; $ca = (float) ($r['ca'] ?? 0); $cu += $ca;
                $t .= '<tr><td class="mu">' . $i . '</td><td class="l"><b>' . $e($r['nom'] ?? '') . '</b></td><td>' . $eur($ca, 0) . '</td>'
                    . '<td>' . ($c['ca'] > 0 ? $num(100 * $ca / $c['ca'], 0) . ' %' : '') . '</td><td class="mu">' . ($c['ca'] > 0 ? $num(100 * $cu / $c['ca'], 0) . ' %' : '') . '</td>'
                    . '<td>' . (isset($r['mn']) && is_numeric($r['mn']) ? $num($r['mn']) . ' %' : '—') . '</td>'
                    . '<td class="c">' . (!empty($r['oblig']) ? '✓' : '') . '</td></tr>';
            }
            $blocs[] = $t . '</tbody></table></div>';
        }
        $h .= '<table width="100%" cellpadding="0" cellspacing="0">';
        foreach (array_chunk($blocs, 2) as $paire) {
            $h .= '<tr style="page-break-inside:avoid"><td width="50%" valign="top" style="padding-right:2mm">' . $paire[0] . '</td><td width="50%" valign="top" style="padding-left:2mm">' . ($paire[1] ?? '') . '</td></tr>';
        }
        $h .= '</table>' . ($muettes !== [] ? '<div class="mu" style="font-size:9pt">Sans vente sur la période : ' . $e(implode(', ', $muettes)) . '.</div>' : '');

        $h .= ppDocProposition(is_array($b['structure'] ?? null) ? $b['structure'] : null, $e);
    }

    // Le prix et le volume par magasin.
    if ($mags !== []) {
        $S = ppSynthese($lignes, $mags);
        $h .= '<div class="saut"></div><h2>Le prix et le volume, magasin par magasin</h2>'
            . '<div style="font-size:7.8pt;color:#5c5852;margin-bottom:2mm">Sur les ' . count($lignes) . ' références du 20/80 (' . $e($perPx ?: $per) . '). <b>Prix</b> : le prix encaissé (remises comprises) face au prix réseau, la médiane des magasins. '
            . '<b>Volume</b> : les pièces vendues pour 10 000 € de chiffre du magasin, face aux autres magasins qui la vendent — à taille égale. <b>Alignement</b> : ce qu’un prix réseau changerait, en € par mois, à volume constant (positif : le magasin vend sous le réseau).</div>'
            . '<table class="t"><thead><tr><th class="l">Magasin</th><th>Vendues</th><th>Prix face au réseau</th><th>Plus cher · moins cher</th><th>Volume à taille égale</th><th>Alignement</th><th class="l">Ne vend pas</th></tr></thead><tbody>';
        foreach ($S as $o) {
            $abs = $o['absentes'];
            $h .= '<tr><td class="l"><b>' . $e($o['nom']) . '</b></td><td>' . $o['vendues'] . ' / ' . count($lignes) . '</td>'
                . '<td class="' . ($o['prixIndice'] === null ? 'mu' : ($o['prixIndice'] > 1 ? 'haut' : ($o['prixIndice'] < -1 ? 'bas' : ''))) . '">' . $pc($o['prixIndice'], 1) . '</td>'
                . '<td>' . $o['cher'] . ' · ' . $o['moinsCher'] . '</td>'
                . '<td class="' . ($o['volIndice'] === null ? 'mu' : ($o['volIndice'] >= 0 ? 'ok' : 'ko')) . '">' . $pc($o['volIndice']) . '</td>'
                . '<td>' . ($o['auMed'] != 0.0 ? ($o['auMed'] > 0 ? '+' : '−') . $num(abs($o['auMed'])) . ' €/mois' : '—') . '</td>'
                . '<td class="l mu" style="font-size:6.8pt">' . ($abs === [] ? '—' : $e(implode(', ', array_slice($abs, 0, 6)) . (count($abs) > 6 ? ' + ' . (count($abs) - 6) : ''))) . '</td></tr>';
        }
        $h .= '</tbody></table>';
        // La grille : une ligne par référence, une colonne par magasin — le prix, puis les pièces et le volume à taille égale.
        $court = static fn ($m) => (string) ($m['nom'] ?? '');
        $h .= '<div class="saut"></div><h2>Référence par référence</h2>'
            . '<div style="font-size:7.8pt;color:#5c5852;margin-bottom:2mm">Dans chaque case : le prix encaissé (<span class="bas">bleu</span> sous le prix réseau, <span class="haut">abricot</span> au-dessus), puis les pièces et le volume à taille égale face aux autres. « — » : pas vendue.</div>'
            . '<table class="t"><thead><tr><th class="l">Référence</th><th>Prix réseau</th><th>Écart</th>';
        foreach ($mags as $m) { $h .= '<th class="c">' . $e($court($m)) . '</th>'; }
        $h .= '</tr></thead><tbody>';
        foreach ($lignes as $l) {
            $med = isset($l['med']) ? (float) $l['med'] : null;
            $h .= '<tr><td class="l"><b>' . $e($l['nom'] ?? '') . '</b></td><td>' . ($med ? $eur($med) : '—') . '</td><td class="mu">' . (isset($l['ecart']) && $l['ecart'] !== null ? $num($l['ecart']) . ' %' : '—') . '</td>';
            foreach ($mags as $m) {
                $x = is_array($l['mag'][(string) $m['id']] ?? null) ? $l['mag'][(string) $m['id']] : null;
                if ($x === null || (float) ($x['q'] ?? 0) <= 0) { $h .= '<td class="c mu">—</td>'; continue; }
                $p = isset($x['p']) ? (float) $x['p'] : null;
                $cls = $p !== null && $med ? ($p >= $med * 1.02 && $p - $med >= 0.05 ? 'haut' : ($p <= $med * 0.98 && $med - $p >= 0.05 ? 'bas' : '')) : '';
                $rel = isset($x['rel']) && is_numeric($x['rel']) ? (float) $x['rel'] : null;
                $h .= '<td class="c"><span class="' . $cls . '">' . ($p !== null ? $eur($p) : '') . '</span><br><span class="mu" style="font-size:6.4pt">' . $num($x['q']) . ' pcs'
                    . ($rel !== null ? ' · <span class="' . ($rel >= 0 ? 'ok' : 'ko') . '">' . ($rel >= 0 ? '▲' : '▼') . $num(abs($rel)) . ' %</span>' : '') . '</span></td>';
            }
            $h .= '</tr>';
        }
        $h .= '</tbody></table>';
    } else {
        $h .= '<div style="margin-top:4mm;font-size:8pt;color:#7a736a">Le prix et le volume par magasin n’ont pas pu être lus : seule la liste du 20/80 est imprimée.</div>';
    }
    $h .= '</div>';
    return '<!doctype html><html lang="fr"><head><meta charset="utf-8"><title>Catalogue 20/80</title></head><body>' . $h . '</body></html>';
}

/**
 * POST /products/pareto.pdf {periode, periodePrix, seuil, caTotal, totalRefs, courbe: [part cumulée %], magasins: [{id, nom}],
 * lignes: [{nom, cat, ca, vol, prix, mn, score, decision, oblig, med, ecart, mag: {sid: {p, q, rel, auMed}}}]} — le 20/80.
 */
function wr_prod_pareto_pdf(): array
{
    $b = body();
    if (!is_array($b['lignes'] ?? null) || $b['lignes'] === []) { http_response_code(422); return ['error' => 'aucune référence à imprimer']; }
    $pdf = rapPdfRendu(ppDoc($b), ['magasin' => 'Réseau', 'rapport' => 'Catalogue · le 20/80 · ' . mb_substr(trim((string) ($b['periode'] ?? '')), 0, 60),
        'genere' => date('d/m/Y à H:i'), 'envoye' => '', 'paysage' => true]);
    if ($pdf === null) { http_response_code(501); return ['error' => 'aucun moteur PDF sur ce serveur']; }
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="catalogue-20-80-' . date('Y-m-d') . '.pdf"');
    echo $pdf;
    exit;
}

/**
 * La deuxième page de la fiche de catégorie : les douze derniers mois clos,
 * une colonne par mois. D'abord le graphique (barres empilées par magasin,
 * total au-dessus), puis le tableau : chaque référence, mois par mois, le
 * total de la catégorie, son CA, et la ventilation par magasin. Source :
 * les mêmes tranches mensuelles du panel que le scoring, gravées.
 */
function apCategorieDouzeMois(string $cat, array $lignes, callable $e, callable $num, callable $eur): string
{
    if (!PanelApi::configured()) { return ''; }
    try {
        $shops = [];
        foreach (Db::rows('SELECT id, name FROM shops WHERE active = 1 ORDER BY name') as $sh) { $shops[(int) $sh['id']] = (string) $sh['name']; }
    } catch (PDOException $eS) { return ''; }
    if ($shops === []) { return ''; }
    $finTs = strtotime(date('Y-m-01') . ' -1 day');
    $mois = [];
    for ($i = 11; $i >= 0; $i--) { $mois[] = strtotime(date('Y-m-01', $finTs) . " -$i month"); }
    $couples = [];
    foreach ($mois as $t) { foreach (array_keys($shops) as $sid) { $couples[] = [$sid, date('Y-m-01', $t), date('Y-m-t', $t)]; } }
    $lu = apTranches2($couples);
    $ids = [];
    foreach ($lignes as $l) { $pid = (int) ($l['id'] ?? 0); if ($pid > 0) { $ids[$pid] = (string) ($l['nom'] ?? $pid); } }
    if ($ids === []) { return ''; }
    // volRef[pid][m], volMois[m], caMois[m], volMag[sid][m]
    $volRef = []; $volMois = array_fill(0, 12, 0.0); $caMois = array_fill(0, 12, 0.0); $volMag = [];
    foreach ($shops as $sid => $nom) { $volMag[$sid] = array_fill(0, 12, 0.0); }
    $servis = 0;
    foreach ($mois as $m => $t) {
        foreach (array_keys($shops) as $sid) {
            $pr = $lu[$sid . ':' . date('Y-m-01', $t)] ?? null;
            if (!is_array($pr)) { continue; }
            $servis++;
            foreach ($ids as $pid => $nomP) {
                $q = (float) ($pr[$pid][2] ?? 0); $c = (float) ($pr[$pid][3] ?? 0);
                if ($q == 0.0 && $c == 0.0) { continue; }
                $volRef[$pid][$m] = ($volRef[$pid][$m] ?? 0.0) + $q;
                $volMois[$m] += $q; $caMois[$m] += $c; $volMag[$sid][$m] += $q;
            }
        }
    }
    if ($servis === 0) { return ''; }
    $MOIS = ['Jan', 'Fév', 'Mar', 'Avr', 'Mai', 'Juin', 'Juil', 'Août', 'Sep', 'Oct', 'Nov', 'Déc'];
    $libM = fn ($t) => $MOIS[(int) date('n', $t) - 1];
    $court = fn (string $n) => trim(preg_replace('/^Atelier by\s*-?\s*/u', '', $n));

    // --- les graphiques : une page entière, quatre vues -------------------
    $coulMag = ['#8D1D2C', '#B0792A', '#3f7a52', '#6b7fa8', '#B0792A', '#5c5852'];
    $sids = array_keys($shops);
    $colDe = fn (int $sid) => $coulMag[array_search($sid, $sids, true) % count($coulMag)];
    $legende = '';
    foreach ($shops as $sid => $nom) {
        $legende .= '<span style="display:inline-block;width:2.4mm;height:2.4mm;background:' . $colDe($sid) . ';border-radius:0.5mm;vertical-align:-0.3mm;margin:0 1mm 0 3mm"></span>' . $e($court($nom));
    }
    // Un graphique en barres (empilées si plusieurs séries), axe et grille.
    $barres = function (array $series, array $coul, string $fmt, bool $etiquette = true) use ($mois, $libM, $num, $e): string {
        $W = 520; $H = 260; $mL = 44; $mB = 24; $mT = 18; $gW = $W - $mL - 6; $gH = $H - $mT - $mB;
        $tot = array_fill(0, 12, 0.0);
        foreach ($series as $sv) { foreach ($sv as $m => $v) { $tot[$m] += (float) $v; } }
        $max = max(1.0, max($tot));
        $pas = $gW / 12; $bw = $pas * 0.64;
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="' . $W . '" height="' . $H . '" viewBox="0 0 ' . $W . ' ' . $H . '" style="font-family:Gotham,Helvetica,Arial,sans-serif">';
        for ($g = 0; $g <= 4; $g++) {
            $y = $mT + $gH - $gH * $g / 4;
            $svg .= '<line x1="' . $mL . '" y1="' . round($y, 1) . '" x2="' . ($mL + $gW) . '" y2="' . round($y, 1) . '" stroke="#e6e0d8" stroke-width="0.6"/>'
                . '<text x="' . ($mL - 3) . '" y="' . round($y + 2.5, 1) . '" font-size="7.5" fill="#7a736a" text-anchor="end">' . ($fmt === 'eur' ? $num($max * $g / 4 / 1000, 1) . ' k€' : $num($max * $g / 4)) . '</text>';
        }
        foreach ($mois as $m => $t) {
            $x = $mL + $pas * $m + ($pas - $bw) / 2; $yCur = $mT + $gH;
            foreach ($series as $i => $sv) {
                $hh = $gH * (float) ($sv[$m] ?? 0) / $max;
                if ($hh > 0) { $yCur -= $hh; $svg .= '<rect x="' . round($x, 1) . '" y="' . round($yCur, 1) . '" width="' . round($bw, 1) . '" height="' . round($hh, 1) . '" fill="' . $coul[$i] . '"/>'; }
            }
            if ($etiquette && $tot[$m] > 0) {
                $svg .= '<text x="' . round($x + $bw / 2, 1) . '" y="' . round($yCur - 2.5, 1) . '" font-size="7.5" font-weight="bold" fill="#1c1a17" text-anchor="middle">' . ($fmt === 'eur' ? $num($tot[$m]) : $num($tot[$m])) . '</text>';
            }
            $svg .= '<text x="' . round($x + $bw / 2, 1) . '" y="' . ($H - 7) . '" font-size="7.5" fill="#5c5852" text-anchor="middle">' . $e($libM($t)) . ' ' . date('y', $t) . '</text>';
        }
        return $svg . '</svg>';
    };
    // Un graphique en courbes : une ligne par magasin, points marqués.
    $courbes = function (array $series, array $coul) use ($mois, $libM, $num, $e): string {
        $W = 520; $H = 260; $mL = 44; $mB = 24; $mT = 16; $gW = $W - $mL - 8; $gH = $H - $mT - $mB;
        $max = 1.0;
        foreach ($series as $sv) { $max = max($max, max($sv)); }
        $pas = $gW / 12;
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="' . $W . '" height="' . $H . '" viewBox="0 0 ' . $W . ' ' . $H . '" style="font-family:Gotham,Helvetica,Arial,sans-serif">';
        for ($g = 0; $g <= 4; $g++) {
            $y = $mT + $gH - $gH * $g / 4;
            $svg .= '<line x1="' . $mL . '" y1="' . round($y, 1) . '" x2="' . ($mL + $gW) . '" y2="' . round($y, 1) . '" stroke="#e6e0d8" stroke-width="0.6"/>'
                . '<text x="' . ($mL - 3) . '" y="' . round($y + 2.5, 1) . '" font-size="7.5" fill="#7a736a" text-anchor="end">' . $num($max * $g / 4) . '</text>';
        }
        foreach ($mois as $m => $t) {
            $svg .= '<text x="' . round($mL + $pas * $m + $pas / 2, 1) . '" y="' . ($H - 7) . '" font-size="7.5" fill="#5c5852" text-anchor="middle">' . $e($libM($t)) . ' ' . date('y', $t) . '</text>';
        }
        foreach ($series as $i => $sv) {
            $pts = [];
            foreach ($mois as $m => $t) {
                $pts[] = round($mL + $pas * $m + $pas / 2, 1) . ',' . round($mT + $gH - $gH * (float) ($sv[$m] ?? 0) / $max, 1);
            }
            $svg .= '<polyline points="' . implode(' ', $pts) . '" fill="none" stroke="' . $coul[$i] . '" stroke-width="2.2" stroke-linejoin="round"/>';
            foreach ($pts as $m => $pt) {
                [$px, $py] = explode(',', $pt);
                if ((float) ($sv[$m] ?? 0) > 0) { $svg .= '<circle cx="' . $px . '" cy="' . $py . '" r="2.8" fill="' . $coul[$i] . '"/>'; }
            }
        }
        return $svg . '</svg>';
    };
    // Les parts : barres horizontales par magasin sur les douze mois.
    $parts = function () use ($shops, $volMag, $colDe, $court, $num, $e): string {
        $tot = 0.0; $parMag = [];
        foreach ($shops as $sid => $nom) { $parMag[$sid] = array_sum($volMag[$sid]); $tot += $parMag[$sid]; }
        arsort($parMag);
        $W = 520; $rowH = 40; $H = 20 + $rowH * count($parMag); $mL = 150; $gW = $W - $mL - 90;
        $max = max(1.0, max($parMag));
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="' . $W . '" height="' . $H . '" viewBox="0 0 ' . $W . ' ' . $H . '" style="font-family:Gotham,Helvetica,Arial,sans-serif">';
        $i = 0;
        foreach ($parMag as $sid => $v) {
            $y = 10 + $rowH * $i; $w = $gW * $v / $max;
            $svg .= '<text x="' . ($mL - 6) . '" y="' . ($y + 17) . '" font-size="9" fill="#1c1a17" text-anchor="end">' . $e($court($shops[$sid])) . '</text>'
                . '<rect x="' . $mL . '" y="' . $y . '" width="' . $gW . '" height="26" fill="#e6e0d8" rx="3"/>'
                . '<rect x="' . $mL . '" y="' . $y . '" width="' . round($w, 1) . '" height="18" fill="' . $colDe($sid) . '" rx="2"/>'
                . '<text x="' . round($mL + $gW + 6, 1) . '" y="' . ($y + 17) . '" font-size="9" font-weight="bold" fill="#1c1a17">' . $num($v) . ' <tspan font-weight="normal" fill="#5c5852">· ' . ($tot > 0 ? $num($v / $tot * 100) : '0') . ' %</tspan></text>';
            $i++;
        }
        return $svg . '</svg>';
    };
    $cadre = fn (string $titre, string $sous, string $svg) => '<td width="50%" style="vertical-align:top;padding:1mm"><div style="border:0.6pt solid #e6e0d8;border-radius:2mm;padding:2mm 2mm 1mm">'
        . '<div style="font-size:9pt;font-weight:400">' . $titre . '</div><div style="font-size:6.8pt;color:#7a736a;margin-bottom:1mm">' . $sous . '</div>' . $svg . '</div></td>';
    $serieMag = []; $coulSer = [];
    foreach ($shops as $sid => $nom) { $serieMag[] = $volMag[$sid]; $coulSer[] = $colDe($sid); }
    $pageGraph = '<div style="page-break-before:always"></div>'
        . '<div style="font-family:Gotham,Helvetica,Arial,sans-serif;font-size:15pt;margin:0 0 0.5mm">' . $e($cat) . ' : les graphiques</div>'
        . '<div style="font-size:8pt;color:#5c5852;margin-bottom:1.5mm">Douze derniers mois, ' . $e($libM($mois[0])) . ' ' . date('Y', $mois[0]) . ' à ' . $e($libM($mois[11])) . ' ' . date('Y', $mois[11]) . '. ' . $legende . '</div>'
        . '<table width="100%" cellpadding="0" cellspacing="0"><tr>'
        . $cadre('Volume réseau par mois', 'pièces vendues, empilées par magasin, total au-dessus', $barres($serieMag, $coulSer, 'n'))
        . $cadre('Chiffre d’affaires réseau par mois', 'ventes du panel, en euros', $barres([$caMois], ['#1c1a17'], 'eur'))
        . '</tr><tr>'
        . $cadre('Volume par magasin, mois par mois', 'une courbe par magasin', $courbes($serieMag, $coulSer))
        . $cadre('Part de chaque magasin sur douze mois', 'pièces vendues et part du réseau', $parts())
        . '</tr></table>';

    // --- le tableau : une colonne par mois --------------------------------
    $th = '<th class="l">Référence</th>';
    foreach ($mois as $t) { $th .= '<th>' . $e($libM($t)) . '<br><span style="font-weight:normal">' . date('Y', $t) . '</span></th>'; }
    $th .= '<th style="color:#1c1a17">Total</th>';
    $tb = '';
    $ordre = array_keys($ids);
    usort($ordre, fn ($a, $b2) => array_sum($volRef[$b2] ?? []) <=> array_sum($volRef[$a] ?? []));
    foreach ($ordre as $pid) {
        $tot = array_sum($volRef[$pid] ?? []);
        $tb .= '<tr><td class="l" style="font-weight:400">' . $e($ids[$pid]) . '</td>';
        foreach ($mois as $m => $t) {
            $v = $volRef[$pid][$m] ?? 0.0;
            $tb .= '<td' . ($v == 0.0 ? ' style="color:#b8b2a8"' : '') . '>' . ($v == 0.0 ? '·' : $num($v)) . '</td>';
        }
        $tb .= '<td style="font-weight:400">' . $num($tot) . '</td></tr>';
    }
    $tf = '<tr><td class="l">Total catégorie</td>';
    foreach ($volMois as $v) { $tf .= '<td>' . $num($v) . '</td>'; }
    $tf .= '<td>' . $num(array_sum($volMois)) . '</td></tr>';
    $tf .= '<tr><td class="l" style="font-weight:normal;color:#5c5852">Chiffre d’affaires</td>';
    foreach ($caMois as $v) { $tf .= '<td style="font-weight:normal;color:#5c5852">' . ($v == 0.0 ? '' : $eur($v)) . '</td>'; }
    $tf .= '<td style="font-weight:normal;color:#5c5852">' . $eur(array_sum($caMois)) . '</td></tr>';
    foreach ($shops as $sid => $nom) {
        $col = $colDe($sid);
        $tf .= '<tr><td class="l" style="font-weight:normal"><span style="display:inline-block;width:2mm;height:2mm;background:' . $col . ';border-radius:0.4mm;margin-right:1.2mm"></span>' . $e($court($nom)) . '</td>';
        foreach ($volMag[$sid] as $v) { $tf .= '<td style="font-weight:normal">' . ($v == 0.0 ? '<span style="color:#b8b2a8">·</span>' : $num($v)) . '</td>'; }
        $tf .= '<td style="font-weight:normal">' . $num(array_sum($volMag[$sid])) . '</td></tr>';
    }

    return '<div style="page-break-before:always"></div>'
        . '<div style="font-family:Gotham,Helvetica,Arial,sans-serif;font-size:15pt;margin:0 0 0.5mm">' . $e($cat) . ' : les douze derniers mois</div>'
        . '<div style="font-size:8pt;color:#5c5852;margin-bottom:2mm">Pièces vendues par mois, ' . $e($libM($mois[0])) . ' ' . date('Y', $mois[0]) . ' à ' . $e($libM($mois[11])) . ' ' . date('Y', $mois[11]) . ', tous magasins, puis le total de la catégorie, son chiffre d’affaires et la ventilation par magasin.</div>'
        . '<table class="t"><thead><tr>' . $th . '</tr></thead><tbody>' . $tb . '</tbody><tfoot>' . $tf . '</tfoot></table>'
        . '<div style="font-size:6.8pt;color:#7a736a;margin-top:2mm">Un point marque un mois sans vente. Le CA est celui du panel, TVA comprise selon sa règle. Les graphiques sont en page suivante.</div>'
        . $pageGraph;
}
