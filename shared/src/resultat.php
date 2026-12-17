<?php
declare(strict_types=1);

/**
 * LE RÉSULTAT SUR UNE ÉTENDUE — la semaine ou le mois — face à l'objectif.
 *
 * L'objectif est posé au MOIS (le budget validé, à défaut le CA théorique de
 * l'étude). Pour dire à un gérant, un jeudi soir, « il vous manque 271
 * clients sur la semaine », il faut ramener ce budget au jour : chaque jour
 * de semaine porte la part que la pondération réseau lui donne (voir
 * ponderation.php), et un jour où le magasin n'ouvre jamais ne prend rien
 * aux autres. La semaine est donc la somme de ses jours, et une semaine à
 * cheval sur deux mois prend ses jours d'août dans le budget d'août et ses
 * jours de septembre dans celui de septembre — sans prorata plat.
 *
 * Trois chiffres se lisent ensemble : l'OBJECTIF de l'étendue, l'ATTENDU à ce
 * jour (les jours déjà passés, la journée en cours comprise) et le RÉALISÉ.
 * L'écart réalisé − attendu, divisé par le panier moyen du magasin, donne le
 * nombre de clients qui manquent — ou qui sont d'avance.
 *
 * Sans pondération adoptée, il n'y a pas d'objectif journalier : l'écran le
 * dit et renvoie vers le calcul, il n'invente pas une répartition plate.
 */

/** GET /exploitation/periode?vue=semaine|mois&date=YYYY-MM-DD — le calcul gardé (rcServi) : cinq minutes pour l'étendue en cours, une heure pour une étendue close. */
function ep_exploitation_periode(): array
{
    $auj = date('Y-m-d');
    $vue = (string) ($_GET['vue'] ?? 'semaine');
    if (!in_array($vue, ['semaine', 'mois'], true)) { $vue = 'semaine'; }
    $date = (string) ($_GET['date'] ?? $auj);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $date > $auj) { $date = $auj; }
    $_GET['vue'] = $vue; $_GET['date'] = $date;
    $fin = $vue === 'semaine' ? date('Y-m-d', strtotime(date('Y-m-d', strtotime('monday this week', strtotime($date))) . ' +6 days')) : date('Y-m-t', strtotime($date));
    $n = $fin >= $auj ? 300 : 3600;
    rcFondDemande();
    $r = rcServi('exPer:' . $vue . ':' . $date, 'exPeriodeCalcul', static fn (array $r) => rcTtl($r, $n), !empty($_GET['rafraichir']), '/exploitation/periode');
    // La journée en cours relue en direct à chaque lecture (17/12/2026, audit du CA : « les mêmes chiffres » que TF Buddy) ;
    // le reste du calcul reste gardé. Les sommes de chaque magasin (`_acc`) ne partent pas.
    if (empty($_GET['fond']) && !empty($r['enCours']) && ($r['jusqua'] ?? '') === $auj && is_array($r['_acc'] ?? null)) { $r = resDirect($r); }
    unset($r['_acc']);
    return $r;
}

const RES_DIRECT_S = 60;   // la journée en cours relue au plus une fois par minute, tous appelants confondus

/**
 * La journée en cours de chaque magasin, lue en direct chez TF Buddy (17/12/2026, audit du CA) : son Z
 * (`daily-summary`, resZ) et ses tickets (`sales/kpis` du jour). Gardée une minute dans un fichier temporaire (pas dans
 * la base : ces caches faisaient l'essentiel des écritures de MySQL). [magasin => ['z' => ?float, 'tickets' => ?int]], et
 * `le` : l'heure de la lecture.
 * @return array{le: int, m: array<string, array{z: ?float, tickets: ?int}>}
 */
function resDirectLire(array $ids, string $auj): array
{
    sort($ids);
    $f = sys_get_temp_dir() . '/cockpit-res-direct-' . md5($auj . ':' . implode(',', $ids)) . '.json';
    $g = is_file($f) ? json_decode((string) @file_get_contents($f), true) : null;
    if (is_array($g) && is_array($g['m'] ?? null) && time() - (int) ($g['le'] ?? 0) < RES_DIRECT_S) { return $g; }
    $paths = [];
    foreach ($ids as $id) {
        $paths['ds' . $id] = '/shops/' . $id . '/statistics/daily-summary?date=' . $auj;
        $paths['kp' . $id] = '/shops/' . $id . '/statistics/sales/kpis?' . http_build_query(['date_from' => $auj, 'date_to' => $auj]);
    }
    $res = PanelApi::getParallele($paths, 8, 8);
    $m = [];
    foreach ($ids as $id) {
        $k = $res['kp' . $id] ?? null;
        $m[(string) $id] = ['z' => resZ($res['ds' . $id] ?? null),
            'tickets' => is_array($k) && is_numeric($k['tickets'] ?? null) ? (int) $k['tickets'] : null];
    }
    $g = ['le' => time(), 'm' => $m];
    @file_put_contents($f, (string) json_encode($g), LOCK_EX);
    return $g;
}

/**
 * Applique la journée en cours lue en direct (resDirectLire) à un /exploitation/periode gardé : le CA du jour devient son
 * Z du moment, les sommes du magasin bougent d'autant, ses lignes et le réseau se refont (resLigne, resReseau). Un magasin
 * que TF Buddy n'a pas rendu garde le calcul ; `direct` dit l'heure de la lecture et combien de magasins ont été relus.
 */
function resDirect(array $r): array
{
    $auj = (string) ($r['aujourdhui'] ?? date('Y-m-d'));
    $ids = array_map('intval', array_keys($r['_acc']));
    if ($ids === [] || !PanelApi::configured()) { return $r; }
    $g = resDirectLire($ids, $auj);
    $lus = 0; $change = false;
    foreach ($r['_acc'] as $sid => $a) {
        $live = $g['m'][(string) $sid] ?? null;
        $z = $live['z'] ?? null;
        if ($z === null) { continue; }
        $lus++;
        $i = null;
        foreach ($a['jours'] as $n => $j) { if (($j['date'] ?? '') === $auj) { $i = $n; break; } }
        if ($i === null || $z <= 0) { continue; }
        $j = $a['jours'][$i];
        $tk = $live['tickets'];
        $d = $z - (float) ($j['ca'] ?? 0); $dt = $tk !== null ? $tk - (int) ($j['tickets'] ?? 0) : 0;
        if (abs($d) < 0.005 && $dt === 0) { continue; }
        $a['realise'] += $d; $a['realiseHt'] += $d * (1 - (float) $a['partTvaAuj']); $a['tickets'] += $dt;
        if ($a['mbTauxAuj'] !== null) { $a['mb'] += $d * (float) $a['mbTauxAuj']; $a['caMb'] += $d; }
        if (($j['ca'] ?? null) === null) {
            // Pas encore de vente au moment du calcul : la journée s'ouvre (son pro se lira au prochain calcul).
            $a['ouvertUnJour'] = true; $a['zJours'][$auj] = true; $a['nZ']++; $a['pro']['jours']++;
        }
        $a['jours'][$i]['ca'] = round($z, 2);
        $a['jours'][$i]['caHt'] = round($z * (1 - (float) $a['partTvaAuj']), 2);
        if ($tk !== null) { $a['jours'][$i]['tickets'] = $tk; }
        $r['_acc'][$sid] = $a; $change = true;
    }
    if ($change) {
        $lignes = [];
        foreach ((array) $r['magasins'] as $l) {
            $sid = (string) ($l['shopId'] ?? '');
            $lignes[] = isset($r['_acc'][$sid]) ? resLigne($r['_acc'][$sid]) : $l;
        }
        usort($lignes, static fn ($a, $b) => ($b['realise'] ?? -1) <=> ($a['realise'] ?? -1));
        $r['magasins'] = $lignes;
        $r['reseau'] = resReseau($lignes);
    }
    $r['direct'] = ['le' => date('c', (int) $g['le']), 'lus' => $lus, 'magasins' => count($ids)];
    return $r;
}

/* --- LE Z, UNE SEULE DÉFINITION DU CA (17/12/2026, audit du CA : consultant/docs/audit-ca-tfbuddy-2026-12-17.md) -----------
 * Le CA d'un magasin est partout le Z : ses ventes avant corrections, sans les ventes de caisse annulées — le « Ventes
 * TVAC » du tableau P&L de TF Buddy, au centime. `sales/kpis` › `ca`, `margin-heatmap` › `ca` et `product-category-groups`
 * gardent les ventes annulées (Sombreffe, novembre 2026 : 1 047,17 € de plus) : ils ne servent plus à un CA.
 *  - par mois : `/shops/{s}/statistics/monthly-summary?date_from=AAAA-MM&date_to=AAAA-MM` (une ligne par mois, un appel
 *    par magasin pour toute l'étendue), czMois ;
 *  - par étendue de jours : `/shops/{s}/statistics/production-planning?date_from&date_to` › `summary.total_sales`
 *    (la somme des Z des jours, mesurée au centime), czPeriode ;
 *  - par jour : `daily-summary` (resZ, resJoursPanel), comme avant.
 * Gardés dans un fichier temporaire, jamais dans la base : une minute quand l'étendue touche aujourd'hui, une heure sinon ;
 * un mois fini depuis 7 jours (VENTES_SURE) se grave dans `czM:{magasin}:{mois}`. */

/** Une lecture gardée d'un fichier temporaire (cz) : la valeur si elle a moins de `$ttl` secondes, sinon null. */
function czCache(string $cle, int $ttl, ?callable $lire = null): mixed
{
    $f = sys_get_temp_dir() . '/cockpit-cz-' . md5($cle) . '.json';
    $g = is_file($f) ? json_decode((string) @file_get_contents($f), true) : null;
    if (is_array($g) && array_key_exists('v', $g) && time() - (int) ($g['le'] ?? 0) < $ttl) { return $g['v']; }
    if ($lire === null) { return null; }
    $v = $lire();
    if ($v !== null) { @file_put_contents($f, (string) json_encode(['le' => time(), 'v' => $v]), LOCK_EX); }
    return $v;
}

/**
 * Le Z de chaque mois de `$de` à `$a` (AAAA-MM), par magasin : [magasin => [mois => ['ca' => float, 'tickets' => int]]].
 * Un mois que TF Buddy n'a pas rendu manque (l'appelant le dit ou garde sa lecture). Un mois fini depuis 7 jours se grave.
 * @return array<int, array<string, array{ca: float, tickets: int}>>
 */
function czMois(array $sids, string $de, string $a): array
{
    $out = [];
    if (!preg_match('/^\d{4}-\d{2}$/', $de) || !preg_match('/^\d{4}-\d{2}$/', $a) || $de > $a) { return $out; }
    $mois = [];
    for ($m = $de; $m <= $a; $m = date('Y-m', strtotime($m . '-01 +1 month'))) { $mois[] = $m; }
    $sur = static fn (string $ym): bool => strtotime(date('Y-m-t', strtotime($ym . '-01')) . ' 00:00:00 +1 day') + (defined('VENTES_SURE') ? VENTES_SURE : 7 * 86400) <= time();
    $paths = [];
    foreach (array_unique(array_map('intval', $sids)) as $sid) {
        $manque = [];
        foreach ($mois as $ym) {
            $g = $sur($ym) && function_exists('setting') ? setting('czM:' . $sid . ':' . $ym) : null;
            if (is_array($g) && is_numeric($g['ca'] ?? null)) { $out[$sid][$ym] = ['ca' => (float) $g['ca'], 'tickets' => (int) ($g['tickets'] ?? 0)]; }
            else { $manque[] = $ym; }
        }
        if ($manque === []) { continue; }
        $q = ['date_from' => $manque[0], 'date_to' => end($manque)];
        $c = czCache('m:' . $sid . ':' . $q['date_from'] . ':' . $q['date_to'], end($manque) >= date('Y-m') ? 60 : 3600);
        if (is_array($c)) { foreach ($c as $ym => $v) { if (in_array($ym, $manque, true)) { $out[$sid][$ym] = $v; } } continue; }
        $paths[$sid] = '/shops/' . $sid . '/statistics/monthly-summary?' . http_build_query($q);
    }
    if ($paths === [] || !class_exists('PanelApi') || !PanelApi::configured()) { return $out; }
    foreach (PanelApi::getParallele($paths, 4, 20) as $sid => $rep) {
        if (!is_array($rep)) { continue; }
        $lu = [];
        foreach (array_is_list($rep) ? $rep : (array) ($rep['data'] ?? []) as $x) {
            $ym = (string) ($x['period'] ?? '');
            $z = resZ(is_array($x) ? $x : null);
            if (!preg_match('/^\d{4}-\d{2}$/', $ym) || $z === null) { continue; }
            $lu[$ym] = ['ca' => $z, 'tickets' => (int) ($x['transactions_count'] ?? 0)];
        }
        parse_str((string) parse_url($paths[$sid], PHP_URL_QUERY), $q);
        czCache('m:' . $sid . ':' . $q['date_from'] . ':' . $q['date_to'], 0, static fn () => $lu);
        foreach ($lu as $ym => $v) {
            if (!in_array($ym, $mois, true)) { continue; }
            $out[(int) $sid][$ym] = $v;
            if ($sur($ym)) {
                try { Db::exec('INSERT INTO ceo_app_setting VALUES (?,?) ON DUPLICATE KEY UPDATE value = VALUES(value)', ['czM:' . $sid . ':' . $ym, json_encode($v + ['le' => date('Y-m-d')])]); }
                catch (Throwable $e) { /* sans gravure : relu la prochaine fois */ }
            }
        }
    }
    return $out;
}

/**
 * Le Z d'une étendue de jours (AAAA-MM-JJ), par magasin : la somme des Z de ses jours, en un appel par magasin
 * (`production-planning` › `summary.total_sales`). [magasin => ?float] ; null : TF Buddy n'a pas répondu.
 * @return array<int, ?float>
 */
function czPeriode(array $sids, string $du, string $au): array
{
    $out = []; $paths = [];
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $du) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $au) || $du > $au) { return $out; }
    $ttl = $au >= date('Y-m-d') ? 60 : 3600;
    foreach (array_unique(array_map('intval', $sids)) as $sid) {
        $c = czCache('p:' . $sid . ':' . $du . ':' . $au, $ttl);
        if (is_numeric($c)) { $out[$sid] = (float) $c; continue; }
        $out[$sid] = null;
        $paths[$sid] = '/shops/' . $sid . '/statistics/production-planning?' . http_build_query(['date_from' => $du, 'date_to' => $au]);
    }
    if ($paths === [] || !class_exists('PanelApi') || !PanelApi::configured()) { return $out; }
    foreach (PanelApi::getParallele($paths, 4, 20) as $sid => $rep) {
        $v = is_array($rep) ? ($rep['summary']['total_sales'] ?? null) : null;
        if (!is_numeric($v)) { continue; }
        $out[(int) $sid] = round((float) $v, 2);
        czCache('p:' . $sid . ':' . $du . ':' . $au, 0, static fn () => round((float) $v, 2));
    }
    return $out;
}

/** Le contrôle du Z gravé : 35 jours en arrière, des semaines de 7 jours (17/12/2026). */
const RES_ZCTL_JOURS = 35;

/**
 * Le contrôle de nuit du Z gravé (17/12/2026, audit du CA, `consultant/docs/audit-ca-tfbuddy-2026-12-17.md` §7) : pour
 * chaque magasin, les 35 derniers jours clos (gravés à J+2) en semaines de 7 jours ; la somme des Z gravés (`dsJ`) face au
 * total que TF Buddy rend pour la même semaine (production-planning, `summary.total_sales` : le Z, une lecture par
 * semaine). Une semaine qui ne tombe pas au centime se relit jour par jour (daily-summary) et se regrave ; le mois touché
 * perd son Z gardé (`czM`), relu au prochain écran ; chaque jour changé va au journal. Une semaine dont un jour n'est pas
 * encore gravé est laissée à la moisson. Lecture seule chez TF Buddy.
 * @param ?callable $lire  fn(array $chemins): array — pour les tests, avec $ids (sinon PanelApi::getParallele)
 * @return array{ok: bool, semaines: int, ecarts: int, regraves: int, jours: list<array>}
 */
function resZControle(?string $auj = null, ?callable $lire = null, ?array $ids = null): array
{
    $auj ??= date('Y-m-d');
    if ($lire === null || $ids === null) {
        if (!class_exists('PanelApi') || !PanelApi::configured()) { return ['ok' => false, 'motif' => 'compte panel non configuré', 'semaines' => 0, 'ecarts' => 0, 'regraves' => 0, 'jours' => []]; }
        $lire ??= static fn (array $ch) => PanelApi::getParallele($ch, 4, 20);
        $ids = [];
        foreach (analyseListe(PanelApi::consultantShops() ?? []) as $sh) { if ((int) ($sh['id'] ?? 0) > 0) { $ids[] = (int) $sh['id']; } }
    }
    $nJours = RES_ZCTL_JOURS;
    $clos = date('Y-m-d', strtotime($auj . ' -2 day'));
    $sem = [];
    for ($fin = $clos, $k = 0; $k < intdiv($nJours, 7); $k++, $fin = date('Y-m-d', strtotime($fin . ' -7 day'))) {
        $jours = [];
        for ($i = 6; $i >= 0; $i--) { $jours[] = date('Y-m-d', strtotime($fin . ' -' . $i . ' day')); }
        $sem[] = $jours;
    }
    $chemins = []; $graves = [];
    foreach ($ids as $id) {
        foreach ($sem as $n => $jours) {
            $g = resZGraves($id, $jours);
            if (count($g) < 7) { continue; }   // un jour pas encore gravé : la moisson d'abord
            $graves[$id . '|' . $n] = $g;
            $chemins[$id . '|' . $n] = '/shops/' . $id . '/statistics/production-planning?' . http_build_query(['date_from' => $jours[0], 'date_to' => $jours[6]]);
        }
    }
    $out = ['ok' => true, 'semaines' => 0, 'ecarts' => 0, 'regraves' => 0, 'jours' => []];
    if ($chemins === []) { return $out; }
    $relire = [];
    foreach ($lire($chemins) as $k => $rep) {
        $v = is_array($rep) ? ($rep['summary']['total_sales'] ?? null) : null;
        if (!is_numeric($v) || !isset($graves[$k])) { continue; }
        $out['semaines']++;
        if (abs(round((float) $v, 2) - round(array_sum($graves[$k]), 2)) < 0.01) { continue; }
        $out['ecarts']++;
        [$id, $n] = explode('|', (string) $k);
        foreach ($sem[(int) $n] as $j) { $relire[$id . '|' . $j] = '/shops/' . $id . '/statistics/daily-summary?date=' . $j; }
    }
    if ($relire === []) { return $out; }
    $mois = [];
    foreach ($lire($relire) as $k => $r) {
        $z = resZ($r);
        if ($z === null) { continue; }
        [$id, $j] = explode('|', (string) $k); $id = (int) $id;
        $avant = resZGraves($id, [$j])[$j] ?? null;
        if ($avant !== null && abs($avant - $z) < 0.01) { continue; }
        $g = setting('dsJ:' . $id . ':' . $j);
        $g = is_array($g) ? $g : [];
        $nouv = ['lab' => nombreOuNull($r, ['employee_cost']) ?? ($g['lab'] ?? null), 'oh' => nombreOuNull($r, ['shop_cost']) ?? ($g['oh'] ?? null),
                 'ca' => nombreOuNull($r, ['income']) ?? ($g['ca'] ?? null), 'z' => $z, 'le' => $auj];
        try { Db::exec('INSERT INTO ceo_app_setting VALUES (?,?) ON DUPLICATE KEY UPDATE value = VALUES(value)', ['dsJ:' . $id . ':' . $j, json_encode($nouv)]); }
        catch (Throwable $e) { continue; }
        $out['regraves']++;
        $out['jours'][] = ['shop' => $id, 'date' => $j, 'avant' => $avant, 'apres' => $z];
        $mois[$id . '|' . substr($j, 0, 7)] = true;
        if (function_exists('journalAdd')) {
            try { journalAdd('Moisson', 'Contrôle du Z', 'Résultat', sprintf('Magasin %d, %s : Z regravé %s € → %s € (TF Buddy a changé le rapport de caisse).', $id, $j, $avant === null ? '—' : number_format($avant, 2, ',', ' '), number_format($z, 2, ',', ' '))); }
            catch (Throwable $e) { /* journal absent */ }
        }
    }
    foreach (array_keys($mois) as $m) {
        [$id, $ym] = explode('|', $m);
        try { Db::exec('DELETE FROM ceo_app_setting WHERE `key` = ?', ['czM:' . $id . ':' . $ym]); } catch (Throwable $e) { /* relu à son heure */ }
    }
    return $out;
}

/**
 * Le personnel et les frais généraux de chaque jour tels que le panel les alloue lui-même
 * (/shops/{id}/statistics/daily-summary : employee_cost = le coût du planning du jour, shop_cost =
 * les frais du mois répartis) — la même source que Résultat du jour. Un jour lu deux jours plus tard
 * se grave (le planning n'y bouge plus) ; les jours récents et aujourd'hui se relisent.
 * `z` : le CA TTC du rapport de caisse du jour (resZ, 05/12/2026, audit complet, part 3, B1) ; avec $avecZ, un jour
 * gravé avant, sans `z`, se relit une fois.
 * @return array<int, array<string, array{lab: ?float, oh: ?float, ca: ?float, z: ?float}>>
 */
function resJoursPanel(array $ids, array $jours, string $auj, bool $avecZ = false): array
{
    $out = []; $paths = [];
    $clos = date('Y-m-d', strtotime($auj . ' -2 day'));
    foreach ($ids as $id) {
        foreach ($jours as $j) {
            if ($j > $auj) { continue; }
            $g = $j <= $clos ? setting('dsJ:' . $id . ':' . $j) : null;
            if (is_array($g) && array_key_exists('lab', $g) && (!$avecZ || array_key_exists('z', $g))) { $out[$id][$j] = ['lab' => $g['lab'], 'oh' => $g['oh'] ?? null, 'ca' => $g['ca'] ?? null, 'z' => $g['z'] ?? null]; continue; }
            $paths[$id . '|' . $j] = '/shops/' . $id . '/statistics/daily-summary?date=' . $j;
        }
    }
    // Par lots de 60 (05/12/2026, à la réunion des correctifs de l'audit complet) : chaque lot se grave dès qu'il est lu.
    // Un calcul coupé par le délai garde ce qu'il a lu et le suivant ne relit que le reste : la relecture unique des jours
    // gravés sans Z (part 3, B1) demande un daily-summary par jour et par magasin.
    foreach (array_chunk($paths, 60, true) as $lot) {
      foreach (PanelApi::getParallele($lot, 6) as $k => $r) {
        if (!is_array($r)) { continue; }
        [$id, $j] = explode('|', (string) $k); $id = (int) $id;
        $lab = nombreOuNull($r, ['employee_cost']); $oh = nombreOuNull($r, ['shop_cost']); $caJ = nombreOuNull($r, ['income']); $z = resZ($r);
        $out[$id][$j] = ['lab' => $lab, 'oh' => $oh, 'ca' => $caJ, 'z' => $z];
        // Un jour clos se grave dès que le panel a répondu, même sans planning (11/10/2026) : un jour sans
        // planning (avant l'ouverture, ou jamais encodé) ne se relit pas à chaque appel.
        if ($j <= $clos && ($lab !== null || $caJ !== null || $z !== null)) {
            try { Db::exec('INSERT INTO ceo_app_setting VALUES (?,?) ON DUPLICATE KEY UPDATE value = VALUES(value)', ['dsJ:' . $id . ':' . $j, json_encode(['lab' => $lab, 'oh' => $oh, 'ca' => $caJ, 'z' => $z, 'le' => $auj])]); }
            catch (Throwable $e) { /* sans gravure : relu la prochaine fois */ }
        }
      }
    }
    return $out;
}

/**
 * Le CA TTC d'un jour au rapport de caisse de TF Buddy, le Z (05/12/2026, audit complet, part 3, B1) : les ventes avant
 * corrections du daily-summary, en brut — le chiffre du rapport du jour, et leur somme celui du PDF du mois.
 * margin-heatmap compte autre chose (le 03/12 à Gosselies : 3 137,30 € contre 2 938,16 € au Z). null sans le champ.
 */
function resZ($r): ?float
{
    if (!is_array($r)) { return null; }
    $f = is_array($r['correction_financials'] ?? null) ? $r['correction_financials'] : [];
    $v = $f['gross']['sales_before_corrections'] ?? $r['sales_before_corrections'] ?? $f['sales_before_corrections'] ?? null;
    return is_numeric($v) ? round((float) $v, 2) : null;
}

/**
 * Un jour lu sur margin-heatmap (`ca`, `mb`, `ouvert`) prend le CA du Z (05/12/2026, audit complet, part 3, B1) :
 * margin-heatmap ne garde que le taux de sa marge, appliqué au CA du Z. `caHm` garde son CA ; `caZ` dit la source.
 */
function resCaAuZ(array $x, ?float $z): array
{
    if ($z === null || (empty($x['ouvert']) && $z <= 0)) { return $x + ['caZ' => false]; }
    $hm = (float) ($x['ca'] ?? 0);
    if (($x['mb'] ?? null) !== null) {
        if ($hm > 0) { $x['mb'] = (float) $x['mb'] * $z / $hm; } else { $x['mb'] = null; $x['mbConnu'] = false; }
    }
    return array_merge($x, ['ca' => $z, 'caHm' => $hm, 'caZ' => true, 'ouvert' => $z > 0]);
}

/**
 * Les Z déjà gravés de quelques jours d'un magasin (resJoursPanel), en une requête : [date => CA] — sans lecture au panel
 * (05/12/2026, audit complet, part 3, B1).
 * @return array<string, float>
 */
function resZGraves(int $id, array $jours): array
{
    $cles = array_values(array_unique(array_map(static fn ($j) => 'dsJ:' . $id . ':' . $j, $jours)));
    if ($cles === []) { return []; }
    try { $L = Db::rows('SELECT `key` k, value v FROM ceo_app_setting WHERE `key` IN (' . implode(',', array_fill(0, count($cles), '?')) . ')', $cles); }
    catch (Throwable $e) { return []; }
    $o = [];
    foreach ($L as $l) {
        $g = json_decode((string) $l['v'], true);
        if (is_array($g) && is_numeric($g['z'] ?? null)) { $o[substr((string) $l['k'], strlen('dsJ:' . $id . ':'))] = (float) $g['z']; }
    }
    return $o;
}

/**
 * Le CA d'un mois clos d'un magasin, la somme des jours gravés par la moisson (`dsJ`) : le Z de chaque jour, sinon le CA
 * de ce jour — la règle de /exploitation/periode, jour pour jour (décisions de l'audit complet du 05/12/2026, 07, B).
 * En une requête, sans lecture au panel. null si un jour du mois n'est pas gravé (la moisson n'y est pas encore passée) :
 * l'appelant garde alors son CA (`sales/kpis` à l'Année).
 */
function resZMois(int $id, string $ym): ?float
{
    if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $ym)) { return null; }
    $n = (int) date('t', strtotime($ym . '-01'));
    $cles = [];
    for ($i = 1; $i <= $n; $i++) { $cles[] = sprintf('dsJ:%d:%s-%02d', $id, $ym, $i); }
    try { $L = Db::rows('SELECT `key` k, value v FROM ceo_app_setting WHERE `key` IN (' . implode(',', array_fill(0, $n, '?')) . ')', $cles); }
    catch (Throwable $e) { return null; }
    $jours = [];
    foreach ($L as $l) {
        $g = json_decode((string) $l['v'], true);
        $v = is_array($g) ? ($g['z'] ?? $g['ca'] ?? null) : null;
        if (is_numeric($v)) { $jours[(string) $l['k']] = (float) $v; }
    }
    return count($jours) === $n ? round(array_sum($jours), 2) : null;
}

/**
 * Les jours clos restés sans rapport de caisse (décisions de l'audit complet du 05/12/2026, 09) : $jours = [date => au Z ?]
 * des jours vendus ; aujourd'hui ne compte pas (la journée est ouverte, son Z n'est pas final). La ligne grise du résumé
 * du Mois, de la Semaine et de l'Opérationnel ; 0 : rien à dire.
 */
function resJoursSansZ(array $jours, string $auj): int
{
    $n = 0;
    foreach ($jours as $d => $z) { if (!$z && (string) $d < $auj) { $n++; } }
    return $n;
}

/** D'où vient le CA d'une période (05/12/2026, audit complet, part 3, B1) : n jours au Z, m à margin-heatmap. */
function resCaSource(int $z, int $hm): string
{
    if ($hm === 0) { return 'rapport de caisse de TF Buddy (Z)'; }
    $j = static fn (int $n): string => $n . ' jour' . ($n > 1 ? 's' : '');
    return $z === 0 ? 'mesure du panel (margin-heatmap) : rapport de caisse sans réponse'
        : 'rapport de caisse de TF Buddy (Z) sur ' . $j($z) . ', mesure du panel (margin-heatmap) sur ' . $j($hm);
}

/**
 * L'objectif de chaque jour d'un magasin (23/11/2026, Mon équipe › Planning : le budget d'heures face au CA prévu) — la
 * règle d'exPeriodeCalcul, pour des jours passés comme à venir : le budget du mois (con_shop_month_perf, à défaut le CA
 * théorique) × le poids du jour de semaine (pjPoids) ÷ la somme des poids des jours ouverts du mois. Les jours ouverts :
 * les jours de semaine vendus au moins une fois sur les 28 jours avant aujourd'hui (margin-heatmap, gardé un jour).
 * @return array{jours: array<string, ?float>, source: ?string, motif: ?string}
 */
function resObjectifsJours(int $id, array $jours): array
{
    $out = ['jours' => array_fill_keys($jours, null), 'source' => null, 'motif' => null];
    $pj = function_exists('pjPoids') ? pjPoids() : null;
    if ($pj === null) { $out['motif'] = 'aucune pondération des jours adoptée'; return $out; }
    $budgets = [];
    foreach (array_unique(array_map(static fn ($d) => substr((string) $d, 0, 7), $jours)) as $ym) {
        try {
            $b = Db::row('SELECT revenue_budget, ca_theorique FROM con_shop_month_perf WHERE shop_id = ? AND year = ? AND month = ?',
                [$id, (int) substr($ym, 0, 4), (int) substr($ym, 5, 2)]);
        } catch (Throwable $e) { $b = null; }
        if ($b !== null && (float) ($b['revenue_budget'] ?? 0) > 0) { $budgets[$ym] = [(float) $b['revenue_budget'], 'budget']; }
        elseif ($b !== null && (float) ($b['ca_theorique'] ?? 0) > 0) { $budgets[$ym] = [(float) $b['ca_theorique'], 'theorique']; }
    }
    if ($budgets === []) { $out['motif'] = 'aucun budget pour ces mois'; return $out; }
    $auj = date('Y-m-d');
    $cle = 'resWdOuv:' . $id;
    $g = setting($cle);
    $ouv = is_array($g) && ($g['le'] ?? '') === $auj && is_array($g['wd'] ?? null) ? array_map('intval', $g['wd']) : null;
    if ($ouv === null && class_exists('PanelApi') && PanelApi::configured()) {
        $hm = PanelApi::get('/consultant/shops/' . $id . '/margin-heatmap?' . http_build_query(['from' => date('Y-m-d', strtotime($auj . ' -28 days')), 'to' => date('Y-m-d', strtotime($auj . ' -1 day'))]));
        if (is_array($hm) && isset($hm['days'])) {
            $ouv = [];
            foreach ((array) $hm['days'] as $d) {
                if (!empty($d['has_data']) && (float) ($d['ca'] ?? 0) > 0 && !empty($d['date'])) { $ouv[(int) date('N', strtotime((string) $d['date']))] = true; }
            }
            $ouv = array_keys($ouv);
            try { Db::exec('INSERT INTO ceo_app_setting VALUES (?,?) ON DUPLICATE KEY UPDATE value = VALUES(value)', [$cle, json_encode(['le' => $auj, 'wd' => $ouv])]); }
            catch (Throwable $e) { /* relu la prochaine fois */ }
        }
    }
    // Sans ventes lisibles, tous les jours de semaine comptent : mieux qu'aucun objectif.
    $ouv = array_fill_keys($ouv !== null && $ouv !== [] ? $ouv : range(1, 7), true);
    $sources = [];
    foreach ($jours as $d) {
        $ym = substr((string) $d, 0, 7); $wd = (int) date('N', strtotime((string) $d));
        if (!isset($budgets[$ym]) || !isset($ouv[$wd])) { continue; }
        $n = (int) date('t', strtotime($ym . '-01')); $den = 0.0;
        for ($i = 1; $i <= $n; $i++) { $w = (int) date('N', strtotime(sprintf('%s-%02d', $ym, $i))); if (isset($ouv[$w])) { $den += $pj['poids'][$w]; } }
        if ($den <= 0) { continue; }
        $out['jours'][$d] = round($budgets[$ym][0] * $pj['poids'][$wd] / $den, 2);
        $sources[$budgets[$ym][1]] = true;
    }
    $out['source'] = isset($sources['theorique']) ? 'theorique' : ($sources !== [] ? 'budget' : null);
    return $out;
}

/**
 * Le personnel et les frais généraux d'une période, jour par jour, tels que le panel les alloue
 * (daily-summary : employee_cost, shop_cost ; gravés par resJoursPanel) — les mois passés compris.
 * Mesuré le 11/10/2026 : le résumé quotidien les rend pour tout jour passé (14/03, 15/06, 15/09 à
 * Halle). $budget borne les lectures au panel (un jour non gravé = une lecture) ; ce qui manque
 * se lit au battement suivant du cron (resCoutsMoisson). `manque` = les jours encore sans chiffre.
 * Le Z (décisions de l'audit complet du 05/12/2026, 07, B) : un jour n'est « fait » que gravé avec sa clé `z` ; gravé
 * sans elle, il se relit sur le budget, et sans budget il compte tel quel (`sansZ`). `ca` : la somme du Z de chaque jour,
 * sinon de son CA. La somme d'un mois (`dsM`) ne sert que si elle porte son `z`.
 * @return array{lab: float, oh: float, jours: int, manque: int, sansPlanning: int, ca: float, sansZ: int}
 */
function resCoutsPeriode(int $id, string $du, string $au, int &$budget, string $auj): array
{
    $clos = date('Y-m-d', strtotime($auj . ' -2 day'));
    $fin = min($au, $auj);
    // Un mois entier et clos, complet : sa somme se garde (dsM), le tableau des mois ne relit plus ses trente jours.
    $moisEntier = substr($du, 8) === '01' && $au === date('Y-m-t', strtotime($du)) && $au <= $clos;
    $cleM = 'dsM:' . $id . ':' . substr($du, 0, 7);
    if ($moisEntier) {
        $gM = setting($cleM);
        if (is_array($gM) && isset($gM['lab'], $gM['jours']) && array_key_exists('z', $gM)) {
            return ['lab' => (float) $gM['lab'], 'oh' => (float) ($gM['oh'] ?? 0), 'jours' => (int) $gM['jours'], 'manque' => 0, 'sansPlanning' => (int) ($gM['sansPlanning'] ?? 0), 'ca' => (float) $gM['z'], 'sansZ' => 0];
        }
    }
    $ordre = []; $lire = []; $graves = []; $manque = 0; $sansZ = 0;
    for ($d = $du; $d <= $fin; $d = date('Y-m-d', strtotime($d . ' +1 day'))) {
        $g = $d <= $clos ? setting('dsJ:' . $id . ':' . $d) : null;
        if (is_array($g) && array_key_exists('lab', $g)) {
            $ordre[] = $d;
            if (array_key_exists('z', $g) || $budget <= 0) {
                $graves[$d] = ['lab' => $g['lab'], 'oh' => $g['oh'] ?? null, 'ca' => $g['ca'] ?? null, 'z' => $g['z'] ?? null];
                if (!array_key_exists('z', $g)) { $sansZ++; }
            } else { $lire[] = $d; $budget--; }
            continue;
        }
        if ($budget > 0) { $ordre[] = $d; $lire[] = $d; $budget--; } else { $manque++; }
    }
    $r = $graves + ($lire === [] ? [] : (resJoursPanel([$id], $lire, $auj, true)[$id] ?? []));
    $lab = 0.0; $oh = 0.0; $n = 0; $sansPl = 0; $ca = 0.0;
    foreach ($ordre as $d) {
        $x = $r[$d] ?? null;
        if ($x === null || ($x['lab'] === null && ($x['ca'] ?? null) === null && ($x['z'] ?? null) === null)) { $manque++; continue; }
        // Sans planning au panel : un jour sans vente (fermé, avant l'ouverture) compte 0 € ; un jour qui a
        // vendu laisse la main-d'œuvre du mois inconnue (`sansPlanning`).
        if ($x['lab'] === null && (float) ($x['z'] ?? $x['ca'] ?? 0) > 0) { $sansPl++; }
        $lab += (float) ($x['lab'] ?? 0); $oh += (float) ($x['oh'] ?? 0); $ca += (float) ($x['z'] ?? $x['ca'] ?? 0); $n++;
    }
    if ($moisEntier && $manque === 0 && $sansZ === 0 && $n > 0) {
        try { Db::exec('INSERT INTO ceo_app_setting VALUES (?,?) ON DUPLICATE KEY UPDATE value = VALUES(value)', [$cleM, json_encode(['lab' => round($lab, 2), 'oh' => round($oh, 2), 'jours' => $n, 'sansPlanning' => $sansPl, 'z' => round($ca, 2), 'le' => $auj])]); }
        catch (Throwable $e) { /* sans gravure : la somme se refait */ }
    }
    return ['lab' => $lab, 'oh' => $oh, 'jours' => $n, 'manque' => $manque, 'sansPlanning' => $sansPl, 'ca' => round($ca, 2), 'sansZ' => $sansZ];
}

/**
 * Au cron : graver le personnel et les frais de chaque jour de l'année en cours, magasin par magasin,
 * du plus récent au plus ancien, $budget lectures au plus — le tableau « mois par mois » et le P&L
 * d'un mois passé les lisent ensuite sans appel. Avec le Z de chaque jour (décisions de l'audit complet du 05/12/2026,
 * 07, B) : un jour gravé sans `z` se relit et se regrave ; `joursRestants` compte aussi ceux-là.
 */
function resCoutsMoisson(int $budget = 400): array
{
    if (!class_exists('PanelApi') || !PanelApi::configured()) { return ['ok' => false, 'motif' => 'compte panel non configuré']; }
    $ids = [];
    foreach (analyseListe(PanelApi::consultantShops() ?? []) as $sh) { if ((int) ($sh['id'] ?? 0) > 0) { $ids[] = (int) $sh['id']; } }
    if ($ids === []) { return ['ok' => false, 'motif' => 'magasins illisibles']; }
    $auj = date('Y-m-d'); $restants = 0; $lus = $budget;
    // L'année en cours et les deux précédentes (07, B) : /stores/perf montre les deux dernières, et l'Année les douze mois
    // glissants face à leur N-1.
    for ($t = strtotime(date('Y-m-01')); $t >= strtotime((date('Y') - 2) . '-01-01'); $t = strtotime('-1 month', $t)) {
        $du = date('Y-m-01', $t);
        foreach ($ids as $id) { $r = resCoutsPeriode($id, $du, date('Y-m-t', $t), $budget, $auj); $restants += $r['manque'] + $r['sansZ']; }
    }
    return ['ok' => true, 'lectures' => $lus - $budget, 'joursRestants' => $restants];
}

/**
 * Le P&L mensuel du panel (11/10/2026) : /consultant/shops/{id}/pnl/monthly?from=AAAA-MM&to=AAAA-MM (24 mois au plus,
 * mesuré : sans `from`/`to` la route répond 422). Personnel (`labour`) et frais généraux (`overhead`, la somme des
 * frais du magasin au panel, /shops/{id}/owner/costs) de chaque mois, en un appel par magasin. Le poste matière y
 * vaut 0 (le panel ne le chiffre pas au mois) : le food cost vient de la heatmap. Recoupé à Halle avec le résumé
 * quotidien additionné jour par jour : septembre 9 477,50 € contre 9 458 € de personnel, 13 042,65 € de frais des deux
 * côtés. Gardé dans `pnlM:{shop}` ; le mois en cours se relit passée l'heure.
 * @return array<string, array{ca: ?float, lab: ?float, oh: ?float}> ['AAAA-MM' => …]
 */
function resPnlMensuel(int $sid, string $de, string $a): array
{
    $cle = 'pnlM:' . $sid;
    $g = setting($cle);
    $g = is_array($g) && is_array($g['m'] ?? null) ? $g : ['m' => [], 'quand' => 0];
    $moisC = date('Y-m');
    $relire = false;
    for ($m = $de; $m <= $a; $m = date('Y-m', strtotime($m . '-01 +1 month'))) {
        if (!isset($g['m'][$m]) || ($m >= $moisC && (int) ($g['quand'] ?? 0) < time() - 3600)) { $relire = true; break; }
    }
    if ($relire && class_exists('PanelApi') && PanelApi::configured()) {
        // Une année par appel : mesuré le 11/10/2026, janvier 2025 → octobre 2026 d'un coup ne répond pas pour trois
        // magasins sur quatre, une année à la fois répond pour tous.
        $chemins = [];
        for ($y = (int) substr($de, 0, 4); $y <= (int) substr($a, 0, 4); $y++) {
            $chemins[$y] = '/consultant/shops/' . $sid . '/pnl/monthly?' . http_build_query(['from' => max($de, $y . '-01'), 'to' => min($a, $y . '-12')]);
        }
        $lu = false;
        foreach (PanelApi::getParallele($chemins, 4) as $yR => $r) {
            if (!is_array($r) || !is_array($r['months'] ?? null)) { continue; }
            $lu = true;
            // Les mois de l'année que le panel ne rend pas (avant l'ouverture) se notent vides : ils ne se redemandent pas.
            for ($m = max($de, $yR . '-01'); $m <= min($a, $yR . '-12'); $m = date('Y-m', strtotime($m . '-01 +1 month'))) { $g['m'][$m] ??= ['ca' => null, 'lab' => null, 'oh' => null]; }
            foreach ($r['months'] as $x) {
                $m = is_array($x) ? substr((string) ($x['month'] ?? ''), 0, 7) : '';
                if (!preg_match('/^\d{4}-\d{2}$/', $m)) { continue; }
                $g['m'][$m] = ['ca' => nombreOuNull($x, ['turnover']), 'lab' => nombreOuNull($x, ['labour']), 'oh' => nombreOuNull($x, ['overhead'])];
            }
        }
        if ($lu) {
            $g['quand'] = time();
            try { Db::exec('INSERT INTO ceo_app_setting VALUES (?,?) ON DUPLICATE KEY UPDATE value = VALUES(value)', [$cle, json_encode($g)]); }
            catch (Throwable $e) { /* sans gravure : relu la prochaine fois */ }
        }
    }
    return $g['m'];
}

/**
 * GET /exploitation/couts/sonde?shop=4[&mois=2026-09] (11/10/2026) — les routes de coûts du panel, en lecture seule :
 * leur contrat Swagger (résumé, paramètres, champs de la réponse) et ce qu'elles rendent pour un magasin
 * (/costs, /costs/{id}, /shops/{id}/costs, /shops/costs/{id}, /shops/{id}/owner/costs, /consultant/shops/{id}/pnl/monthly,
 * /consultant/shops/pnl/monthly, /consultant/shops/pnl-summary). Ni mot de passe, ni jeton, ni coordonnées.
 */
function ep_couts_sonde(): array
{
    $sid = (int) ($_GET['shop'] ?? 4);
    $mois = preg_match('/^\d{4}-\d{2}$/', (string) ($_GET['mois'] ?? '')) ? (string) $_GET['mois'] : date('Y-m', strtotime('first day of last month'));
    if (!PanelApi::configured()) { return ['error' => 'compte panel non configuré']; }
    @set_time_limit(90);
    $propre = static function ($v, int $n = 0) use (&$propre) {
        if (!is_array($v)) { return $v; }
        $o = []; $i = 0;
        foreach ($v as $k => $x) {
            if (is_string($k) && preg_match('/pass|secret|token|mail|phone|iban|bic|bank|street|address|zip|first_?name|last_?name|surname|login|contact|birth|national/i', $k)) { continue; }
            if (array_is_list($v) && ++$i > 15) { $o[] = '… ' . (count($v) - 15) . ' de plus'; break; }
            $o[$k] = is_array($x) ? ($n > 5 ? '[…]' : $propre($x, $n + 1)) : $x;
        }
        return $o;
    };
    // 1. Le contrat Swagger des routes de coûts.
    $doc = PanelApi::sondeGet('/../swagger/openapi.json', 25);
    $spec = is_array($doc['corps'] ?? null) ? $doc['corps'] : [];
    $schemas = is_array($spec['components']['schemas'] ?? null) ? $spec['components']['schemas'] : [];
    $champs = static function ($sch, int $n = 0) use (&$champs, $schemas) {
        if (!is_array($sch) || $n > 3) { return null; }
        if (isset($sch['$ref']) && preg_match('#/([^/]+)$#', (string) $sch['$ref'], $m)) { return [$m[1] => $champs($schemas[$m[1]] ?? null, $n + 1)]; }
        if (($sch['type'] ?? '') === 'array') { return ['[]' => $champs($sch['items'] ?? null, $n + 1)]; }
        if (isset($sch['properties']) && is_array($sch['properties'])) { $o = []; foreach ($sch['properties'] as $k => $p) { $o[$k] = is_array($p) && (isset($p['properties']) || isset($p['$ref']) || ($p['type'] ?? '') === 'array') ? $champs($p, $n + 1) : ($p['type'] ?? '?'); } return $o; }
        foreach (['allOf', 'oneOf', 'anyOf'] as $c) { if (isset($sch[$c]) && is_array($sch[$c])) { return array_map(static fn ($x) => $champs($x, $n + 1), $sch[$c]); } }
        return $sch['type'] ?? null;
    };
    $out = ['shop' => $sid, 'mois' => $mois, 'swagger' => []];
    foreach ((array) ($spec['paths'] ?? []) as $ch => $ops) {
        if (!preg_match('#/costs|pnl/monthly|pnl-summary|owner/costs#', (string) $ch) || !is_array($ops)) { continue; }
        foreach ($ops as $m => $op) {
            if (!is_array($op)) { continue; }
            $rep = $op['responses']['200']['content']['application/json']['schema'] ?? null;
            $out['swagger'][strtoupper((string) $m) . ' ' . $ch] = ['resume' => $op['summary'] ?? ($op['description'] ?? null),
                'parametres' => array_map(static fn ($p) => is_array($p) ? ($p['name'] ?? '?') . ' (' . ($p['in'] ?? '?') . (!empty($p['required']) ? ', requis' : '') . ')' : $p, (array) ($op['parameters'] ?? [])),
                'corps' => isset($op['requestBody']) ? $champs($op['requestBody']['content']['application/json']['schema'] ?? null) : null,
                'reponse' => $champs($rep)];
        }
    }
    // 2. Ce que les routes de lecture rendent pour ce magasin (GET seulement).
    $routes = ['costs' => '/costs', 'shop-costs' => '/shops/' . $sid . '/costs', 'shop-costs-mois' => '/shops/' . $sid . '/costs?month=' . $mois,
        'costs-shop' => '/shops/costs/' . $sid, 'owner-costs' => '/shops/' . $sid . '/owner/costs',
        'pnl-mensuel' => '/consultant/shops/' . $sid . '/pnl/monthly?month=' . $mois, 'pnl-mensuel-date' => '/consultant/shops/' . $sid . '/pnl/monthly?date=' . $mois . '-15',
        'pnl-mensuel-reseau' => '/consultant/shops/pnl/monthly?month=' . $mois, 'pnl-resume' => '/consultant/shops/pnl-summary',
        // Les variantes de période (11/10/2026) : le mois demandé, et le P&L mensuel sur une plage.
        'owner-period' => '/shops/' . $sid . '/owner/costs?period=' . $mois, 'owner-month' => '/shops/' . $sid . '/owner/costs?month=' . $mois,
        'owner-date' => '/shops/' . $sid . '/owner/costs?date=' . $mois . '-15', 'owner-from' => '/shops/' . $sid . '/owner/costs?from=' . $mois . '-01&to=' . date('Y-m-t', strtotime($mois . '-01')),
        'shop-costs-period' => '/shops/' . $sid . '/costs?period=' . $mois, 'shop-costs-from' => '/shops/' . $sid . '/costs?date_from=' . $mois . '-01&date_to=' . date('Y-m-t', strtotime($mois . '-01')),
        'pnl-mensuel-ym' => '/consultant/shops/' . $sid . '/pnl/monthly?from=' . substr($mois, 0, 4) . '-01&to=' . $mois,
        'pnl-mensuel-dates' => '/consultant/shops/' . $sid . '/pnl/monthly?from=' . substr($mois, 0, 4) . '-01-01&to=' . date('Y-m-t', strtotime($mois . '-01')),
        'pnl-mensuel-dfdt' => '/consultant/shops/' . $sid . '/pnl/monthly?date_from=' . substr($mois, 0, 4) . '-01-01&date_to=' . date('Y-m-t', strtotime($mois . '-01')),
        'pnl-mensuel-start' => '/consultant/shops/' . $sid . '/pnl/monthly?start=' . substr($mois, 0, 4) . '-01&end=' . $mois];
    $out['routes'] = [];
    foreach ($routes as $nom => $ch) {
        $r = PanelApi::sondeGet($ch, 20);
        $lst = analyseListe($r['corps'] ?? null); if ($lst === [] && is_array($r['corps']['items'] ?? null)) { $lst = $r['corps']['items']; }
        $dates = array_values(array_filter(array_map(static fn ($x) => is_array($x) ? substr((string) ($x['date'] ?? ''), 0, 7) : '', $lst)));
        $out['routes'][$nom] = ['chemin' => $ch, 'code' => $r['code'] ?? null, 'erreur' => isset($r['erreur']) ? mb_substr((string) $r['erreur'], 0, 200) : null,
            'n' => $lst !== [] ? count($lst) : null, 'moisVus' => $dates !== [] ? array_count_values($dates) : null, 'corps' => $propre($r['corps'] ?? null)];
    }
    // 3. Une ligne de coût par identifiant, la première de la liste.
    $l = analyseListe($out['routes']['costs']['corps'] ?? null);
    $id = is_array($l[0] ?? null) ? ($l[0]['id'] ?? null) : null;
    if ($id !== null) { $r = PanelApi::sondeGet('/costs/' . rawurlencode((string) $id), 20); $out['routes']['cost-' . $id] = ['chemin' => '/costs/' . $id, 'code' => $r['code'] ?? null, 'corps' => $propre($r['corps'] ?? null)]; }
    return $out;
}

function exPeriodeCalcul(): array
{
    $auj  = date('Y-m-d');
    $vue  = (string) ($_GET['vue'] ?? 'semaine');
    if (!in_array($vue, ['semaine', 'mois'], true)) { $vue = 'semaine'; }
    $date = (string) ($_GET['date'] ?? $auj);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $date > $auj) { $date = $auj; }
    $ts = strtotime($date);
    if ($vue === 'semaine') {
        $du = date('Y-m-d', strtotime('monday this week', $ts));
        $au = date('Y-m-d', strtotime($du . ' +6 days'));
    } else {
        $du = date('Y-m-01', $ts);
        $au = date('Y-m-t', $ts);
    }
    // Le dernier jour qui a pu vendre : aujourd'hui au plus tard. Une semaine
    // future n'existe pas, une semaine passée est close.
    $jusqua = min($au, $auj);

    $seuils = seuilsCharges();   // endpoints.php : le coût matière face à la cible du réseau (foodCostCible)

    $pj = pjPoids();
    $out = ['vue' => $vue, 'date' => $date, 'du' => $du, 'au' => $au, 'aujourdhui' => $auj,
        'jusqua' => $jusqua, 'enCours' => $au >= $auj, 'seuils' => $seuils,
        'ponderation' => ['ok' => $pj !== null, 'adopteLe' => $pj['adopteLe'] ?? null,
            'motif' => $pj === null ? 'Aucune pondération des jours adoptée : les objectifs du jour et de la semaine ne se calculent pas. Calculez-la dans Paramètres du budget.' : null],
        'magasins' => [], 'reseau' => null,
        'source' => 'API panel — CA du rapport de caisse (Z) et taux de marge brute mesuré, par jour ; main-d’œuvre et frais généraux du mois courant répartis par jour d’ouverture'];
    if (!PanelApi::configured()) {
        return $out + ['indispo' => true, 'motif' => 'compte consultant non configuré (Mon compte)'];
    }
    try {
        $shops = Db::rows('SELECT id, name FROM shops WHERE active = 1 ORDER BY name');
    } catch (PDOException $e) {
        $shops = Db::rows("SELECT id, name FROM ceo_shop WHERE status = 'Ouvert' ORDER BY name");
    }
    if (!$shops) { return $out + ['indispo' => true, 'motif' => 'aucun magasin actif']; }

    // Les BUDGETS des mois que l'étendue touche : un par (magasin, mois).
    $moisTouches = [];
    for ($d = $du; $d <= $au; $d = date('Y-m-d', strtotime($d . ' +1 day'))) { $moisTouches[substr($d, 0, 7)] = true; }
    $budgets = [];
    foreach (array_keys($moisTouches) as $ym) {
        try {
            foreach (Db::rows('SELECT shop_id, revenue_budget, ca_theorique FROM con_shop_month_perf
                                WHERE year = ? AND month = ?', [(int) substr($ym, 0, 4), (int) substr($ym, 5, 2)]) as $b) {
                $v = null; $src = null;
                if ($b['revenue_budget'] !== null && (float) $b['revenue_budget'] > 0) { $v = (float) $b['revenue_budget']; $src = 'budget'; }
                elseif ($b['ca_theorique'] !== null && (float) $b['ca_theorique'] > 0) { $v = (float) $b['ca_theorique']; $src = 'theorique'; }
                if ($v !== null) { $budgets[(string) $b['shop_id']][$ym] = ['montant' => $v, 'source' => $src]; }
            }
        } catch (PDOException $e) { /* pas de budget : pas d'objectif */ }
    }

    // Les ventes par jour : l'étendue, précédée de quatre semaines pour savoir
    // quels jours de la semaine chaque magasin ouvre. `margin-heatmap` ne
    // rend pas plus d'un mois : on découpe.
    $lectDu = date('Y-m-d', strtotime($du . ' -28 days'));
    $fenetres = [];
    for ($cur = $lectDu; $cur <= $jusqua;) {
        $fin = date('Y-m-d', min(strtotime($cur . ' +30 days'), strtotime($jusqua)));
        $fenetres[] = [$cur, $fin];
        $cur = date('Y-m-d', strtotime($fin . ' +1 day'));
    }
    $moisCourant = substr($auj, 0, 7);
    $paths = [];
    foreach ($shops as $s) {
        $id = (int) $s['id'];
        foreach ($fenetres as $k => [$d1, $d2]) {
            $paths['hm' . $id . '_' . $k] = '/consultant/shops/' . $id . '/margin-heatmap?' . http_build_query(['from' => $d1, 'to' => $d2]);
        }
        // Le P&L mensuel du panel ne connaît que le mois COURANT (mesuré : la
        // date transmise est ignorée). Il ne sert qu'aux jours de ce mois-là.
        if (isset($moisTouches[$moisCourant])) {
            $paths['pnlM' . $id] = '/consultant/shops/' . $id . '/pnl?period=month&date=' . $auj;
            // Les frais généraux DU JOUR tels que le panel les alloue lui-même
            // (daily-summary.shop_cost) : la même source que Résultat du jour.
            // Mesuré : /pnl?period=month rend overhead = 0 sur deux magasins
            // là où l'allocation quotidienne est bien là — sans elle, le
            // résultat de la semaine se lisait sans frais généraux.
            $paths['ds' . $id] = '/shops/' . $id . '/statistics/daily-summary?date=' . $auj;
        }
    }
    $res = PanelApi::getParallele($paths, 6);
    // Le personnel et les frais de CHAQUE jour, tels que le panel les alloue (10/10/2026) : toute semaine,
    // tout mois. 11/10/2026 : les mois passés aussi — le résumé quotidien les rend pour tout jour passé,
    // un jour clos se grave (resJoursPanel) et le cron les remplit d'avance (resCoutsMoisson).
    $joursDs = [];
    for ($d = $du; $d <= $jusqua; $d = date('Y-m-d', strtotime($d . ' +1 day'))) { $joursDs[] = $d; }
    // 05/12/2026 (audit complet, part 3, B1) : avec le CA du Z de chaque jour (`z`).
    $dsJ = resJoursPanel(array_map(static fn ($s) => (int) $s['id'], $shops), $joursDs, $auj, true);
    // Les clients pro de l'étendue : le relevé de chaque jour (gravé par la
    // moisson ou le dashboard), complété par une trentaine de listes lues en
    // parallèle. Un jour non lu se dit — le comptoir ne s'en déduit pas.
    $joursE = [];
    for ($d = $du; $d <= $jusqua; $d = date('Y-m-d', strtotime($d . ' +1 day'))) { $joursE[] = $d; }
    $proJ = function_exists('vpJoursLus') ? vpJoursLus(array_map(static fn ($s) => (int) $s['id'], $shops), $joursE, 30) : null;
    // Le P&L hors TVA (16/11/2026, src/pnl_ht.php) : la part hors TVA des frais de chaque mois touché (onglet Frais).
    $avecHt = function_exists('phTvaJours') && function_exists('phPnl');
    $fraisParts = $avecHt ? phFraisParts(array_map(static fn ($s) => (int) $s['id'], $shops), array_keys($moisTouches)) : [];

    $joursMoisC = (int) date('t', strtotime($auj));
    $premierC   = new DateTimeImmutable(date('Y-m-01', strtotime($auj)));
    // Les invendus de l'étendue : une lecture par magasin sur la fenêtre, le coût de
    // production net des pièces jetées se retranche du résultat.
    $invM = function_exists('invCoutsMagasins') ? invCoutsMagasins(array_map(static fn ($s) => (int) $s['id'], $shops), $du, $jusqua) : [];
    $lignes = [];
    foreach ($shops as $s) {
        $id = (int) $s['id']; $nom = (string) $s['name'];
        $parJour = []; $repondu = false;
        foreach (array_keys($fenetres) as $k) {
            $hm = $res['hm' . $id . '_' . $k] ?? null;
            if (!is_array($hm) || !isset($hm['days'])) { continue; }
            $repondu = true;
            foreach ((array) $hm['days'] as $d) {
                $j = (string) ($d['date'] ?? '');
                if ($j === '') { continue; }
                $ca = (float) ($d['ca'] ?? 0);
                // La marge du panel ne vaut que si son coût est complet ; sinon la journée se
                // recompose depuis les tickets gravés (svMatiereJour), jamais zéro.
                $mbConnu = isset($d['margin_value']) && is_numeric($d['margin_value']) && empty($d['cost_unknown']);
                $parJour[$j] = ['ca' => $ca, 'mb' => $mbConnu ? (float) $d['margin_value'] : null, 'mbConnu' => $mbConnu,
                    'tickets' => (int) ($d['tickets'] ?? 0), 'ouvert' => !empty($d['has_data']) && $ca > 0];
            }
        }
        if (!$repondu) {
            $lignes[] = ['shopId' => (string) $id, 'magasin' => $nom, 'ouvert' => false,
                'motif' => 'margin-heatmap sans réponse pour ce magasin'];
            continue;
        }
        // Les jours de semaine où ce magasin ouvre : vus actifs au moins une
        // fois sur les cinq semaines lues.
        $wdOuverts = [];
        foreach ($parJour as $j => $d) { if ($d['ouvert']) { $wdOuverts[(int) date('N', strtotime($j))] = true; } }

        // Le dénominateur de chaque mois touché : la somme des poids de ses
        // jours OUVERTS. C'est lui qui fait qu'un mois à cinq dimanches ne
        // vaut pas un mois à quatre, et qu'un lundi fermé ne pèse rien.
        $denom = [];
        foreach (array_keys($moisTouches) as $ym) {
            $n = (int) date('t', strtotime($ym . '-01')); $t = 0.0;
            for ($i = 1; $i <= $n; $i++) {
                $wd = (int) date('N', strtotime(sprintf('%s-%02d', $ym, $i)));
                if ($pj !== null && isset($wdOuverts[$wd])) { $t += $pj['poids'][$wd]; }
            }
            $denom[$ym] = $t;
        }

        // La main-d'œuvre et les frais généraux : le mois courant réparti par
        // jour d'ouverture — le même diviseur que Résultat du jour.
        $joursOuvertsC = 0;
        for ($i = 0; $i < $joursMoisC; $i++) {
            if (isset($wdOuverts[(int) $premierC->modify('+' . $i . ' days')->format('N')])) { $joursOuvertsC++; }
        }
        $pnlM = $res['pnlM' . $id] ?? null;
        $labourMois = is_array($pnlM) ? nombreOuNull((array) ($pnlM['labour'] ?? []), ['value', 'amount']) : null;
        $ohMois = is_array($pnlM) ? nombreOuNull((array) ($pnlM['overhead']['breakdown']['month'] ?? []), ['value', 'amount']) : null;
        if (($ohMois === null || $ohMois <= 0) && is_array($pnlM)) {
            $v = nombreOuNull((array) ($pnlM['overhead'] ?? []), ['value', 'amount']);
            if ($v !== null && $v > 0) { $ohMois = $v; }
        }
        // Le personnel de /pnl?period=month est le CUMUL du 1er à aujourd'hui (mesuré le 10/10/2026) :
        // en repli, il se répartit sur les jours ouverts ÉCOULÉS, pas sur tout le mois.
        $joursOuvertsAuj = 0;
        for ($i = 0; $i < (int) date('j', strtotime($auj)); $i++) {
            if (isset($wdOuverts[(int) $premierC->modify('+' . $i . ' days')->format('N')])) { $joursOuvertsAuj++; }
        }
        $labJ = ($labourMois !== null && $joursOuvertsAuj > 0) ? $labourMois / $joursOuvertsAuj : null;
        $ohJ  = ($ohMois !== null && $ohMois > 0 && $joursOuvertsC > 0) ? $ohMois / $joursOuvertsC : null;
        $ds = $res['ds' . $id] ?? null;
        $dsOh = is_array($ds) ? nombreOuNull($ds, ['shop_cost']) : null;
        if ($dsOh !== null && $dsOh > 0) { $ohJ = $dsOh; }
        // Deux magasins n'ont AUCUN frais général encodé au panel (mesuré :
        // /pnl et daily-summary rendent 0). Résultat du jour les compte à
        // zéro et le dit ; on fait pareil ici, sinon la semaine afficherait
        // « sans réponse » là où la journée affiche un résultat.
        $ohManque = $ohJ === null && $labJ !== null;
        if ($ohManque) { $ohJ = 0.0; }

        // La part de TVA du CA de chaque jour : les tickets gravés (le pro de l'étendue), sinon la caisse, sinon le taux habituel.
        $tvaJ = $avecHt ? phTvaJours($id, $joursE, $proJ[$id] ?? []) : [];
        $realiseHt = 0.0; $ohHt = 0.0; $tvaSrcs = [];
        $jours = []; $objectif = 0.0; $attendu = 0.0; $prevu = 0.0; $realise = 0.0; $tickets = 0; $mb = 0.0;
        $caMb = 0.0; $matEstimes = 0; $matInconnus = 0;   // la matière : le CA des jours qui la portent, les jours recomposés, les jours sans tickets
        $labour = 0.0; $oh = 0.0; $joursOuvertsPasses = 0; $joursHorsMoisC = 0; $sansBudget = [];
        $labMesures = 0; $joursSansCout = 0;
        $objAucun = true; $src = null; $ouvertUnJour = false;
        $pro = ['ca' => 0.0, 'tk' => 0, 'lus' => 0, 'jours' => 0];
        $nZ = 0; $nHm = 0; $zJours = [];   // zJours : chaque jour vendu, au Z ou non (joursSansZ, 09)
        $mbTauxAuj = null;   // la marge d'aujourd'hui en part de son CA : resDirect l'applique au CA relu
        for ($d = $du; $d <= $au; $d = date('Y-m-d', strtotime($d . ' +1 day'))) {
            $ym = substr($d, 0, 7); $wd = (int) date('N', strtotime($d));
            $b = $budgets[(string) $id][$ym] ?? null;
            $ferme = !isset($wdOuverts[$wd]);
            $obj = null;
            if ($b !== null && $pj !== null && !$ferme && $denom[$ym] > 0) {
                $obj = $b['montant'] * $pj['poids'][$wd] / $denom[$ym];
                $objAucun = false;
                $src = ($src === 'theorique' || $b['source'] === 'theorique') ? 'theorique' : 'budget';
            } elseif ($b === null && !$ferme) { $sansBudget[$ym] = true; }
            $passe = $d <= $jusqua;
            $x = $parJour[$d] ?? null;
            // Le CA du jour : celui du rapport de caisse (Z) quand le daily-summary l'a rendu (05/12/2026, audit
            // complet, part 3, B1) ; margin-heatmap n'en garde que le taux de marge et les tickets.
            if ($x !== null && $passe) { $x = resCaAuZ($x, $dsJ[$id][$d]['z'] ?? null); }
            $ouvert = $passe && $x !== null && $x['ouvert'];
            if ($ouvert) { $ouvertUnJour = true; $zJours[$d] = !empty($x['caZ']); if (!empty($x['caZ'])) { $nZ++; } else { $nHm++; } }
            $partTvaD = (float) ($tvaJ[$d]['part'] ?? 0.0);
            $ligne = ['date' => $d, 'jour' => $wd, 'court' => PJ_COURTS[$wd] . ' ' . (int) substr($d, 8, 2),
                'objectif' => $obj !== null ? round($obj, 2) : null, 'ferme' => $ferme, 'passe' => $passe,
                'ca' => $ouvert ? round($x['ca'], 2) : null, 'caHt' => $ouvert ? round($x['ca'] * (1 - $partTvaD), 2) : null,
                'tickets' => $ouvert ? $x['tickets'] : null,
                'aujourdhui' => $d === $auj];
            if ($obj !== null) { $objectif += $obj; if ($passe) { $attendu += $obj; } else { $prevu += $obj; } }
            if ($ouvert) {
                $realise += $x['ca']; $tickets += $x['tickets'];
                $realiseHt += $x['ca'] * (1 - $partTvaD);
                if (isset($tvaJ[$d])) { $tvaSrcs[] = (string) $tvaJ[$d]['src']; }
                $mbJ = $x['mb'];
                if (!$x['mbConnu'] && function_exists('svMatiereJour')) {
                    $zeroM = 0; $eM = svMatiereJour($id, $d, $zeroM, 0);
                    if ($eM !== null) { $mbJ = $x['ca'] - (float) $eM['estime']; $matEstimes++; }
                }
                if ($mbJ !== null) { $mb += $mbJ; $caMb += $x['ca']; } else { $matInconnus++; }
                if ($d === $auj && $mbJ !== null && $x['ca'] > 0) { $mbTauxAuj = $mbJ / $x['ca']; }
                $pro['jours']++;
                $bP = $proJ[$id][$d] ?? null;
                if ($bP !== null) { $pro['lus']++; $pro['tk'] += count($bP['t']); foreach ($bP['t'] as $tP) { $pro['ca'] += (float) $tP[2]; } }
                // Le personnel du jour : le coût du planning que le panel alloue à CE jour
                // (daily-summary.employee_cost). Mesuré le 10/10/2026 : /pnl?period=month rend le
                // personnel CUMULÉ du 1er à aujourd'hui (3 898,84 € au 10 octobre pour Halle) ;
                // le répartir sur les 31 jours d'octobre donnait 1 257,69 € au lieu de ~3 900 €.
                // La répartition du mois ne sert plus qu'en repli, au mois courant.
                $dj = $dsJ[$id][$d] ?? null;
                $labD = $dj['lab'] ?? null; $ohD = $dj['oh'] ?? null;
                if ($labD !== null) { $labMesures++; }
                if ($ym === $moisCourant) {
                    $joursOuvertsPasses++;
                    $labD ??= $labJ; $ohD ??= $ohJ;
                } else { $joursHorsMoisC++; }
                if ($labD !== null && $ohD !== null) { $labour += $labD; $oh += $ohD; $ohHt += $ohD * ($fraisParts[$id][$ym]['part'] ?? 1.0); } else { $joursSansCout++; }
            }
            $jours[] = $ligne;
        }
        // Les sommes du magasin (17/12/2026, audit du CA) : gardées avec le calcul (`_acc`, retiré avant l'envoi) pour que la
        // journée en cours se relise en direct sans refaire le calcul (resDirect) ; la ligne s'en déduit (resLigne).
        $inv = $invM[$id] ?? ['cout' => null, 'pieces' => null, 'declare' => null, 'source' => 'panel muet'];
        $fpM = [];
        foreach (array_keys($moisTouches) as $ymF) { if (isset($fraisParts[$id][$ymF])) { $fpM[] = $fraisParts[$id][$ymF]; } }
        $acc = ['id' => $id, 'nom' => $nom, 'du' => $du, 'jusqua' => $jusqua, 'auj' => $auj, 'ouvertUnJour' => $ouvertUnJour,
            'objAucun' => $objAucun, 'objectif' => $objectif, 'src' => $src, 'sansBudget' => array_keys($sansBudget),
            'attendu' => $attendu, 'prevu' => $prevu, 'realise' => $realise, 'realiseHt' => $realiseHt, 'tickets' => $tickets,
            'mb' => $mb, 'caMb' => $caMb, 'matEstimes' => $matEstimes, 'matInconnus' => $matInconnus,
            'labour' => $labour, 'oh' => $oh, 'ohHt' => $ohHt, 'labMesures' => $labMesures, 'joursSansCout' => $joursSansCout,
            'joursOuvertsPasses' => $joursOuvertsPasses, 'joursHorsMoisC' => $joursHorsMoisC, 'ohManque' => $ohManque,
            'inv' => $inv, 'pro' => $pro, 'proLu' => $proJ !== null, 'nZ' => $nZ, 'nHm' => $nHm, 'zJours' => $zJours,
            'tvaSrcs' => $tvaSrcs, 'fpM' => $fpM, 'avecHt' => $avecHt, 'joursOuverts' => array_keys($wdOuverts),
            'mbTauxAuj' => $mbTauxAuj, 'partTvaAuj' => (float) ($tvaJ[$auj]['part'] ?? 0.0), 'jours' => $jours];
        $out['_acc'][(string) $id] = $acc;
        $lignes[] = resLigne($acc);
    }
    usort($lignes, static fn ($a, $b) => ($b['realise'] ?? -1) <=> ($a['realise'] ?? -1));
    $out['magasins'] = $lignes;
    $out['reseau'] = resReseau($lignes);
    return $out;
}

/**
 * La ligne d'un magasin de /exploitation/periode, tirée de ses sommes (`$a`, gardées sous `_acc`) : le calcul la fait une
 * fois, resDirect la refait quand la journée en cours a bougé (17/12/2026, audit du CA).
 */
function resLigne(array $a): array
{
    $id = (int) $a['id']; $nom = (string) $a['nom']; $jours = $a['jours']; $auj = (string) $a['auj'];
    $objAucun = (bool) $a['objAucun']; $objectif = (float) $a['objectif']; $attendu = (float) $a['attendu']; $prevu = (float) $a['prevu'];
    $realise = (float) $a['realise']; $realiseHt = (float) $a['realiseHt']; $tickets = (int) $a['tickets'];
    $mb = (float) $a['mb']; $caMb = (float) $a['caMb']; $matEstimes = (int) $a['matEstimes']; $matInconnus = (int) $a['matInconnus'];
    $labour = (float) $a['labour']; $oh = (float) $a['oh']; $ohHt = (float) $a['ohHt']; $pro = $a['pro'];
    $joursSansCout = (int) $a['joursSansCout']; $joursOuvertsPasses = (int) $a['joursOuvertsPasses']; $joursHorsMoisC = (int) $a['joursHorsMoisC'];
    $inv = $a['inv']; $ohManque = (bool) $a['ohManque']; $labMesures = (int) $a['labMesures'];
    if (!$a['ouvertUnJour'] && $a['jusqua'] >= $a['du']) {
        return ['shopId' => (string) $id, 'magasin' => $nom, 'ouvert' => false,
            'motif' => 'aucune vente sur la période', 'jours' => $jours,
            'objectif' => $objAucun ? null : round($objectif, 2)];
    }
    // Le coût matière de la période : le taux des jours dont la marge est connue ou recomposée,
    // appliqué à tout le CA ; inconnu si aucun jour ne le porte.
    $matSrc = $matInconnus === 0 ? ($matEstimes > 0 ? 'recettes vendues sur ' . $matEstimes . ' jour' . ($matEstimes > 1 ? 's' : '') : 'panel')
        : ($caMb > 0 ? 'taux de ' . ($pro['jours'] - $matInconnus) . ' jour' . ($pro['jours'] - $matInconnus > 1 ? 's' : '') . ' sur ' . $pro['jours'] . ', les autres sans tickets lus' : 'coût matière inconnu : tickets non lus');
    if ($caMb > 0) { $fc = $realise * ($caMb - $mb) / $caMb; $mb = $realise - $fc; }
    else { $fc = null; $mb = null; }
    // Le résultat n'est complet que si chaque jour vendu a sa main-d'œuvre
    // et ses frais : hors du mois courant, le panel ne les rend pas.
    $netOk = $mb !== null && $joursSansCout === 0 && ($joursOuvertsPasses + $joursHorsMoisC) > 0;
    $net = $netOk ? $mb - ($inv['cout'] ?? 0.0) - $labour - $oh : null;
    $panier = $tickets > 0 ? $realise / $tickets : null;
    $ecart = $objAucun ? null : $realise - $attendu;
    $pct = static fn (?float $v) => ($v !== null && $realise > 0) ? round($v / $realise * 100, 1) : null;
    $l = ['shopId' => (string) $id, 'magasin' => $nom, 'ouvert' => true,
        'objectif' => $objAucun ? null : round($objectif, 2),
        'objectifSource' => $a['src'],
        'sansBudget' => $a['sansBudget'],
        'attendu' => $objAucun ? null : round($attendu, 2),
        'prevu' => $objAucun ? null : round($prevu, 2),          // ce que la pondération attend encore
        'realise' => round($realise, 2),
        'caSource' => resCaSource((int) $a['nZ'], (int) $a['nHm']),
        // Les jours clos restés sans rapport de caisse (décisions de l'audit complet du 05/12/2026, 09) : la ligne grise du
        // résumé ; aujourd'hui ne compte pas, sa journée est ouverte.
        'joursSansZ' => resJoursSansZ($a['zJours'], $auj),
        'reste' => $objAucun ? null : round($objectif - $realise, 2),
        'ecart' => $ecart !== null ? round($ecart, 2) : null,
        'atteinte' => (!$objAucun && $attendu > 0) ? round($realise / $attendu, 4) : null,
        'tickets' => $tickets,
        'panier' => $panier !== null ? round($panier, 2) : null,
        // Positif : il manque des clients. Négatif : ils sont d'avance.
        'clientsManquants' => ($ecart !== null && $panier !== null && $panier > 0) ? (int) round(-$ecart / $panier) : null,
        'coutMatiere' => $fc !== null ? round($fc, 2) : null, 'coutMatierePct' => $pct($fc), 'coutMatiereSource' => $matSrc,
        'margeBrute' => $mb !== null ? round($mb, 2) : null, 'margeBrutePct' => $pct($mb),
        'invendus' => $inv['cout'] !== null ? round((float) $inv['cout'], 2) : null, 'invendusPct' => $inv['cout'] !== null ? $pct((float) $inv['cout']) : null,
        'invendusPieces' => $inv['pieces'], 'invendusDeclare' => $inv['declare'], 'invendusSource' => $inv['source'],
        'labour' => $netOk ? round($labour, 2) : null, 'labourPct' => $netOk ? $pct($labour) : null,
        'labourSource' => $netOk ? ($labMesures === $pro['jours'] ? 'planning du panel, jour par jour' : ($labMesures > 0 ? 'planning du panel sur ' . $labMesures . ' jour' . ($labMesures > 1 ? 's' : '') . ', le reste réparti' : 'mois du panel réparti par jour d’ouverture')) : null,
        'overhead' => $netOk ? round($oh, 2) : null, 'overheadPct' => $netOk ? $pct($oh) : null,
        'net' => $net !== null ? round($net, 2) : null, 'netPct' => $pct($net),
        'motifNet' => $netOk ? ($ohManque ? 'frais généraux absents du panel pour ce magasin — résultat avant frais généraux' : null) : ($mb === null ? 'coût matière inconnu — le panel ne le chiffre pas et les tickets ne sont pas lus' : ($joursHorsMoisC > 0
            ? 'main-d’œuvre et frais généraux connus pour le mois courant seulement'
            : 'P&L mensuel sans réponse — main-d’œuvre ou frais généraux indisponibles')),
        'joursOuverts' => $a['joursOuverts'],
        'jours' => $jours] + resProSplit($a['proLu'] ? $pro : null, $realise, $tickets);
    // Hors TVA (16/11/2026) : le réalisé sans la TVA de ses tickets, les frais sans leur TVA ; les % du P&L sur le
    // réalisé hors TVA. Le réalisé, l'objectif, l'attendu et le panier restent TTC.
    if ($a['avecHt'] && $realise > 0) {
        $fpM = $a['fpM'];
        $aiF = array_sum(array_map(static fn ($f) => (int) ($f['aIndiquer'] ?? 0), $fpM));
        $fpLib = count($fpM) === 1 ? $fpM[0] : ($fpM === [] ? null : ['lu' => true, 'part' => 1.0, 'aIndiquer' => $aiF]);
        $pnlHt = phPnl($realise, 1 - $realiseHt / $realise, $fc, $inv['cout'] !== null ? (float) $inv['cout'] : null,
            $netOk ? $labour : null, $netOk ? $oh : null, $oh > 0 ? $ohHt / $oh : null);
        $l = array_merge($l, $pnlHt, ['realiseHt' => $pnlHt['caHt'], 'tvaSource' => phTvaSourceLib($a['tvaSrcs']),
            'fraisSource' => phFraisSourceLib($fpLib), 'fraisAIndiquer' => $fpM === [] ? null : $aiF, 'pnlBase' => 'ht']);
    }
    // Les clients manquants se comptent au comptoir : (CA comptoir − attendu)
    // ÷ panier comptoir, le CA pro exclu — quand tous les jours sont lus.
    if (!$objAucun && function_exists('vpClientsComptoir')) { $l = array_merge($l, vpClientsComptoir($l, $attendu)); }
    // Le panier moyen du dashboard (21/10/2026) : hors clients pro quand tous les jours vendus ont leurs tickets pro
    // lus (resProSplit complet), sinon le total, dit ; `panier` reste le total.
    if (function_exists('vpPanier')) { $l += vpPanier($l['caComptoir'] ?? null, $l['ticketsComptoir'] ?? null, $panier); }
    return $l;
}

/** Le réseau de /exploitation/periode : la somme de ce qui est connu des lignes des magasins (resLigne). */
function resReseau(array $lignes): array
{
    // Réseau : la somme de ce qui est connu. Un magasin sans objectif ne
    // compte pas pour zéro dans l'objectif — la ligne le dit.
    $t = ['objectif' => 0.0, 'attendu' => 0.0, 'prevu' => 0.0, 'realise' => 0.0, 'realiseHt' => 0.0, 'tickets' => 0, 'fc' => 0.0,
        'mb' => 0.0, 'labour' => 0.0, 'oh' => 0.0, 'net' => 0.0, 'inv' => 0.0, 'invPieces' => 0.0];
    $nObj = 0; $nOuv = 0; $netComplet = true; $realiseObj = 0.0; $invLus = 0; $invDeclarent = 0;
    $parJourR = [];
    $proR = ['ca' => 0.0, 'tk' => 0, 'lus' => 0, 'jours' => 0]; $proAucun = true;
    foreach ($lignes as $l) {
        if (empty($l['ouvert'])) { continue; }
        $nOuv++;
        if (array_key_exists('proJours', $l) && $l['proJours'] !== null) {
            $proAucun = false; $proR['jours'] += $l['proJours']; $proR['lus'] += $l['proJoursLus'];
            $proR['ca'] += (float) ($l['caPro'] ?? 0); $proR['tk'] += (int) ($l['ticketsPro'] ?? 0);
        }
        $t['realise'] += $l['realise']; $t['realiseHt'] += (float) ($l['realiseHt'] ?? $l['realise']); $t['tickets'] += $l['tickets']; $t['fc'] += (float) ($l['coutMatiere'] ?? 0); $t['mb'] += (float) ($l['margeBrute'] ?? 0);
        if (($l['invendus'] ?? null) !== null) { $invLus++; $t['inv'] += (float) $l['invendus']; $t['invPieces'] += (float) ($l['invendusPieces'] ?? 0); if (!empty($l['invendusDeclare'])) { $invDeclarent++; } }
        if ($l['objectif'] !== null) {
            $nObj++; $t['objectif'] += $l['objectif']; $t['attendu'] += $l['attendu']; $t['prevu'] += $l['prevu']; $realiseObj += $l['realise'];
        }
        if ($l['net'] === null) { $netComplet = false; }
        else { $t['labour'] += $l['labour']; $t['oh'] += $l['overhead']; $t['net'] += $l['net']; }
        foreach ($l['jours'] as $j) {
            $e = $parJourR[$j['date']] ?? ['date' => $j['date'], 'court' => $j['court'], 'objectif' => 0.0, 'ca' => 0.0, 'passe' => $j['passe'], 'aujourdhui' => $j['aujourdhui'], 'aObjectif' => false];
            if ($j['objectif'] !== null) { $e['objectif'] += $j['objectif']; $e['aObjectif'] = true; }
            if ($j['ca'] !== null) { $e['ca'] += $j['ca']; }
            $parJourR[$j['date']] = $e;
        }
    }
    // Les clients manquants du réseau : la somme de ceux de chaque magasin
    // (au comptoir quand son split est complet), pas l'écart réseau ÷ un panier.
    $cmR = null; $ecR = null; $bases = [];
    foreach ($lignes as $l) {
        if (empty($l['ouvert']) || ($l['objectif'] ?? null) === null || !isset($l['clientsManquants'])) { continue; }
        $cmR = ($cmR ?? 0) + (int) $l['clientsManquants'];
        if (isset($l['ecartComptoir'])) { $ecR = ($ecR ?? 0.0) + (float) $l['ecartComptoir']; }
        $bases[$l['clientsBase'] ?? 'total'] = true;
    }
    $cmBase = count($bases) === 1 ? (string) array_key_first($bases) : 'mixte';
    if ($ecR !== null) { $ecR = round($ecR, 2); }
    $ca = $t['realise'];
    $panierR = $t['tickets'] > 0 ? $ca / $t['tickets'] : null;
    $ecartR = $nObj ? $realiseObj - $t['attendu'] : null;
    // Les % du P&L du réseau se rapportent au réalisé hors TVA (16/11/2026).
    $caP = $t['realiseHt'] > 0 ? $t['realiseHt'] : $ca;
    $pctR = static fn (?float $v) => ($v !== null && $caP > 0) ? round($v / $caP * 100, 1) : null;
    $reseau = ['magasins' => $nOuv, 'magasinsAvecObjectif' => $nObj,
        'realiseHt' => round($t['realiseHt'], 2), 'caHt' => round($t['realiseHt'], 2), 'tva' => round($ca - $t['realiseHt'], 2), 'pnlBase' => 'ht',
        'objectif' => $nObj ? round($t['objectif'], 2) : null,
        'attendu' => $nObj ? round($t['attendu'], 2) : null,
        'prevu' => $nObj ? round($t['prevu'], 2) : null,
        'realise' => round($ca, 2),
        'reste' => $nObj ? round($t['objectif'] - $realiseObj, 2) : null,
        'ecart' => $ecartR !== null ? round($ecartR, 2) : null,
        'atteinte' => ($nObj && $t['attendu'] > 0) ? round($realiseObj / $t['attendu'], 4) : null,
        'tickets' => $t['tickets'], 'panier' => $panierR !== null ? round($panierR, 2) : null,
        'clientsManquants' => $cmR !== null ? $cmR : (($ecartR !== null && $panierR) ? (int) round(-$ecartR / $panierR) : null),
        'clientsBase' => $cmR !== null ? $cmBase : 'total',
        'ecartComptoir' => $ecR,
        'coutMatiere' => round($t['fc'], 2), 'coutMatierePct' => $pctR($t['fc']),
        'margeBrute' => round($t['mb'], 2), 'margeBrutePct' => $pctR($t['mb']),
        'invendus' => $invLus ? round($t['inv'], 2) : null, 'invendusPct' => $invLus ? $pctR($t['inv']) : null,
        'invendusPieces' => $invLus ? round($t['invPieces'], 1) : null, 'invendusDeclare' => $invLus ? $invDeclarent > 0 : null,
        'invendusSource' => $invLus ? ($invDeclarent . ' magasin' . ($invDeclarent > 1 ? 's' : '') . ' sur ' . $nOuv . ' déclare' . ($invDeclarent > 1 ? 'nt' : '') . ' la poubelle') : 'panel muet',
        'labour' => $netComplet ? round($t['labour'], 2) : null, 'labourPct' => $netComplet ? $pctR($t['labour']) : null,
        'overhead' => $netComplet ? round($t['oh'], 2) : null, 'overheadPct' => $netComplet ? $pctR($t['oh']) : null,
        'net' => $netComplet ? round($t['net'], 2) : null, 'netPct' => $netComplet ? $pctR($t['net']) : null,
        'jours' => array_values(array_map(static fn ($e) => ['date' => $e['date'], 'court' => $e['court'],
            'objectif' => $e['aObjectif'] ? round($e['objectif'], 2) : null, 'ca' => $e['passe'] ? round($e['ca'], 2) : null,
            'passe' => $e['passe'], 'aujourdhui' => $e['aujourdhui']], $parJourR))]
        + resProSplit($proAucun ? null : $proR, $ca, (int) $t['tickets']);
    // Le panier du réseau hors clients pro : quand tous les jours de tous les magasins ouverts sont lus (21/10/2026).
    if (function_exists('vpPanier')) {
        $reseau += vpPanier($reseau['caComptoir'] ?? null, $reseau['ticketsComptoir'] ?? null, $panierR);
    }
    return $reseau;
}

/**
 * Le split pro / comptoir d'une étendue. Pro = la somme des tickets des clients
 * pro sur les jours LUS ; le comptoir = le reste du réalisé, seulement si tous
 * les jours ouverts sont lus — sinon il porterait le pro des jours manquants.
 */
function resProSplit(?array $p, float $realise, int $tickets): array
{
    if ($p === null) { return []; }
    $complet = $p['jours'] > 0 && $p['lus'] === $p['jours'];
    $caC = $realise - $p['ca']; $nC = $tickets - $p['tk'];
    return ['caPro' => $p['lus'] ? round($p['ca'], 2) : null, 'ticketsPro' => $p['lus'] ? $p['tk'] : null,
        'panierPro' => $p['tk'] > 0 ? round($p['ca'] / $p['tk'], 2) : null,
        'proJours' => $p['jours'], 'proJoursLus' => $p['lus'], 'proComplet' => $complet,
        'caComptoir' => $complet ? round(max(0.0, $caC), 2) : null,
        'ticketsComptoir' => $complet ? max(0, $nC) : null,
        'panierComptoir' => ($complet && $nC > 0) ? round($caC / $nC, 2) : null,
        'partPro' => ($complet && $realise > 0) ? round(100 * $p['ca'] / $realise, 1) : null];
}
