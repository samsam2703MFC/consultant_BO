#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Tests de l'horaire proposé (panel/src/equipe_horaire.php, 29/12/2026) — sans base, sans réseau.
 *
 *   php panel/bin/tests_equipe_horaire.php
 *
 * Le placement : une épreuve par règle jamais forcée, l'ordre de ce qui est tenu au mieux, mêmes données même horaire. Les
 * créneaux à tenir. Les conditions d'une fiche et ce que l'app en dit. Puis les routes, avec le panel en doublure.
 */

ob_start();

// --- doublures -----------------------------------------------------------------------------------------------------
final class Db
{
    public static ?string $options = '{"proposition":true}';
    public static array $souhaits = [];   // 'shop:emp' => [employe_id, donnees, maj_le]
    public static array $exec = [];
    public static array $abs = [];
    public static string $panne = '';     // une lecture de cette table échoue
    public static function rows(string $sql, array $a = []): array
    {
        if (self::$panne !== '' && str_contains($sql, 'FROM ' . self::$panne)) { throw new RuntimeException('base muette'); }
        if (str_contains($sql, 'DISTINCT employe_id, periode_du')) { return array_values(array_filter(self::$abs, static fn ($r) => $r['periode_du'] <= $a[1] && $r['periode_au'] >= $a[2])); }
        if (str_contains($sql, 'FROM panel_equipe_souhait')) {
            return array_values(array_filter(self::$souhaits, static fn ($r, $k) => count($a) > 1 ? $k === $a[0] . ':' . $a[1] : str_starts_with($k, $a[0] . ':'), ARRAY_FILTER_USE_BOTH));
        }
        if (str_contains($sql, 'ORDER BY jour, de')) { return array_values(array_filter(self::$abs, static fn ($r) => $r['jour'] >= $a[1] && $r['jour'] <= $a[2])); }
        return [];
    }
    public static function row(string $sql, array $a = []): ?array
    {
        return str_contains($sql, 'panel_equipe_options') && self::$options !== null ? ['options' => self::$options] : null;
    }
    public static function exec(string $sql, array $a = []): void
    {
        self::$exec[] = [$sql, $a];
        if (str_starts_with($sql, 'INSERT INTO panel_equipe_souhait')) { self::$souhaits[$a[0] . ':' . $a[1]] = ['employe_id' => $a[1], 'donnees' => $a[2], 'maj_le' => '2026-12-29 10:00:00']; }
        if (str_starts_with($sql, 'INSERT INTO ceo_app_setting')) { global $REGLAGES; $REGLAGES[$a[0]] = json_decode($a[1], true); }
    }
}
final class PanelApi
{
    public static ?string $lastError = null;
    public static array $reponses = [];
    public static array $lus = [];
    public static function configured(): bool { return true; }
    public static function getParallele(array $paths, int $front = 4, int $timeout = 25, bool $texte = false, bool $reessai = true): array
    {
        $o = [];
        foreach ($paths as $k => $p) { self::$lus[] = $p; $o[$k] = is_callable(self::$reponses[$p] ?? null) ? (self::$reponses[$p])() : (self::$reponses[$p] ?? (str_contains($p, '/schedule?date=') ? [] : null)); }
        return $o;
    }
}
$REGLAGES = []; $CORPS = []; $JOURNAL = []; $QUI = ['role' => 'magasin', 'nom' => 'Fanny', 'shops' => ['4']]; $PROFILS = [];
function setting(string $k, mixed $d = null): mixed { global $REGLAGES; return $REGLAGES[$k] ?? $d; }
function body(): array { global $CORPS; return $CORPS; }
function analyseListe($r): array { return is_array($r) && array_is_list($r) ? $r : (is_array($r['data'] ?? null) ? $r['data'] : []); }
function journalAdd(...$a): void { global $JOURNAL; $JOURNAL[] = $a; }
function accesIdentite(): ?array { global $QUI; return $QUI; }
function profilLire(int $emp, bool $strict = false): array { global $PROFILS; if ($strict && ($PROFILS[$emp] ?? []) === ['illisible']) { throw new RuntimeException('profil illisible'); } return $PROFILS[$emp] ?? []; }
function profilChiffrer(string $c): string { return 'v1:' . base64_encode(strrev($c)); }
function profilDechiffrer(string $c): ?string { return str_starts_with($c, 'v1:') ? strrev((string) base64_decode(substr($c, 3))) : null; }
function profilEquipeRefus(?string $shop): ?array
{
    global $QUI;
    if ($QUI === null) { return [401, ['error' => 'auth']]; }
    return $QUI['role'] === 'siege' || in_array($shop, $QUI['shops'], true) ? null : [403, ['error' => 'acces']];
}
require __DIR__ . '/../src/equipe.php';
require __DIR__ . '/../src/equipe_fiche.php';
require __DIR__ . '/../src/equipe_absences.php';
require __DIR__ . '/../src/equipe_chiffre.php';
require __DIR__ . '/../src/equipe_horaire.php';

$ok = 0; $ko = 0;
function verif(string $quoi, bool $vrai, mixed $vu = null): void
{
    global $ok, $ko;
    if ($vrai) { $ok++; return; }
    $ko++;
    echo "KO  $quoi" . ($vu !== null ? '  — vu : ' . json_encode($vu, JSON_UNESCAPED_UNICODE) : '') . "\n";
}

// --- 1. Le placement : ce qui n'est jamais forcé -------------------------------------------------------------------
/** Une personne ; `$c` : ses conditions. */
function pers(array $c = [], array $plus = []): array
{
    return $plus + ['sections' => ['c'], 'c' => eqhConditions($c + ['mat' => 'OOOOOOO', 'am' => 'OOOOOOO', 'seul' => true], null), 'absent' => false, 'absences' => [], 'deja' => [],
        'we' => 0, 'hWe' => 0, 'hF' => 0, 'veille' => null, 'lendemain' => null];
}
function cren(int $j, string $de, string $a, string $s = 'c', array $plus = []): array
{
    return $plus + ['j' => $j, 'date' => date('Y-m-d', strtotime('2027-01-04 +' . $j . ' days')), 'de' => eqpMinutes($de), 'a' => eqpMinutes($a), 'section' => $s, 'role' => $s === 'c' ? 'base' : 'production', 'ouvre' => false, 'ferme' => false];
}
/** La règle laisse le premier créneau vide et dit pourquoi ; sans elle, il est tenu. */
function regle(string $quoi, string $motif, array $avec, array $sans, array $C, ?int $autre = null, int $i = 0): void
{
    $R = eqhPlacer($avec, $C);
    verif($quoi . ' : le créneau reste vide', $R['X'][$i] === 0, $R['X']);
    verif($quoi . ' : la raison', ($R['motifs'][$i][1] ?? null) === [$motif, $autre], $R['motifs'][$i] ?? null);
    $S = eqhPlacer($sans, $C);
    verif($quoi . ' : sans la règle, le créneau est tenu', $S['X'][$i] === 1, $S['X']);
}
$lun = [cren(0, '07:00', '13:00')];
regle('le poste', 'poste', [1 => pers([], ['sections' => ['s1']])], [1 => pers()], $lun);
regle('jamais le lundi matin', 'jamais', [1 => pers(['mat' => 'JOOOOOO'])], [1 => pers(['am' => 'JOOOOOO'])], $lun);
regle('un service qui commence à midi est de l’après-midi', 'jamais', [1 => pers(['am' => 'JOOOOOO'])], [1 => pers(['mat' => 'JOOOOOO'])], [cren(0, '12:00', '18:00')]);
regle('l’absence de la semaine', 'absent', [1 => pers([], ['absent' => true])], [1 => pers()], $lun);
regle('l’absence du jour', 'absent', [1 => pers([], ['absences' => [0 => true]])], [1 => pers([], ['absences' => [1 => true]])], $lun);
regle('seul·e au comptoir, fiche « non »', 'seul', [1 => pers(['seul' => false])], [1 => pers()], $lun);
regle('seul·e au comptoir, fiche qui ne le dit pas', 'seul', [1 => pers(['seul' => null])], [1 => pers()], $lun);
regle('ouvrir', 'ouvrir', [1 => pers(['ouvrir' => false])], [1 => pers(['fermer' => false])], [cren(0, '07:00', '13:00', 'c', ['ouvre' => true])]);
regle('fermer', 'fermer', [1 => pers(['fermer' => false])], [1 => pers(['ouvrir' => false])], [cren(0, '13:00', '19:00', 'c', ['ferme' => true])]);
regle('les week-ends du mois', 'weekend', [1 => pers(['weekends' => 2], ['we' => 2])], [1 => pers(['weekends' => 3], ['we' => 2])], [cren(5, '07:00', '13:00')]);
regle('11 h de repos après la veille', 'repos', [1 => pers([], ['veille' => 22 * 60 - 1440])], [1 => pers([], ['veille' => 20 * 60 - 1440])], $lun);
regle('11 h de repos avant le lundi d’après', 'repos', [1 => pers([], ['lendemain' => 5 * 60])], [1 => pers([], ['lendemain' => 7 * 60])], [cren(6, '14:00', '20:00')]);
regle('un service par jour, celui du planning compris', 'deja', [1 => pers([], ['deja' => [[0, 900, 1140, 'c']]])], [1 => pers([], ['deja' => [[1, 900, 1140, 'c']]])], $lun);
regle('le maximum d’heures', 'heures', [1 => pers(['hMax' => 10.0], ['deja' => [[2, 420, 780, 'c']]])], [1 => pers(['hMax' => 12.0], ['deja' => [[2, 420, 780, 'c']]])], $lun);
regle('le maximum de jours', 'jours', [1 => pers(['jours' => 1], ['deja' => [[2, 420, 780, 'c']]])], [1 => pers(['jours' => 2], ['deja' => [[2, 420, 780, 'c']]])], $lun);
$tj = array_map(static fn ($j) => [$j, 420, 660, 'c'], [1, 2, 3, 4, 5]);
regle('sans condition, cinq jours au plus', 'jours', [1 => pers([], ['deja' => $tj])], [1 => pers(['jours' => 6], ['deja' => $tj])], $lun);
$tj = array_map(static fn ($j) => [$j, 420, 960, 'c'], [1, 2, 3, 4]);
regle('sans condition, 38 h au plus', 'heures', [1 => pers([], ['deja' => $tj])], [1 => pers(['hMax' => 42.0], ['deja' => $tj])], $lun);
foreach ([[['jamaisAvec' => 2], []], [[], ['jamaisAvec' => 1]]] as $k => [$c1, $c2]) {
    $q = [2 => pers($c2, ['deja' => [[0, 600, 900, 'c']]])];
    regle('jamais avec, dit par ' . ($k ? 'l’autre' : 'lui'), 'avec', [1 => pers($c1)] + $q, [1 => pers(), 2 => pers([], ['deja' => [[0, 600, 900, 'c']]])], $lun, 2);
}
$R = eqhPlacer([1 => pers(['jamaisAvec' => 2]), 2 => pers([], ['deja' => [[0, 780, 1140, 'c']]])], $lun);
verif('jamais avec : sans se croiser, le créneau est tenu', $R['X'][0] === 1, $R['X']);
$R = eqhPlacer([1 => pers(['jamaisAvec' => 99])], $lun);
verif('jamais avec quelqu’un parti : ignoré', $R['X'][0] === 1, $R['X']);
// Les 11 h de repos entre deux services proposés.
$R = eqhPlacer([1 => pers()], [cren(0, '14:00', '21:00'), cren(1, '06:00', '12:00')]);
verif('11 h de repos entre deux créneaux : un seul est tenu', count(array_filter($R['X'])) === 1, $R['X']);
// Deux personnes qui ne peuvent pas être seules : ensemble, elles tiennent le comptoir ; jamais l'une sans l'autre.
$non = ['seul' => false];
$R = eqhPlacer([1 => pers($non), 2 => pers($non)], [cren(0, '07:00', '13:00'), cren(0, '07:00', '13:00', 'c', ['role' => 'renfort'])]);
verif('deux « pas seul » ensemble au comptoir', !in_array(0, $R['X'], true), $R['X']);
$R = eqhPlacer([1 => pers($non), 2 => pers($non)], [cren(0, '07:00', '13:00'), cren(0, '09:00', '13:00', 'c', ['role' => 'renfort'])]);
verif('le renfort à 9 h laisse l’ouverture seule : personne', $R['X'] === [0, 0], $R['X']);
$R = eqhPlacer([1 => pers($non), 2 => pers()], [cren(0, '07:00', '13:00'), cren(0, '09:00', '13:00', 'c', ['role' => 'renfort'])]);
verif('« pas seul » en renfort de quelqu’un qui peut l’être', $R['X'] === [2, 1], $R['X']);

// --- 2. Au mieux, dans l'ordre -------------------------------------------------------------------------------------
$R = eqhPlacer([1 => pers(['mat' => 'EOOOOOO', 'hMin' => 6.0]), 2 => pers()], $lun);
verif('les heures minimum passent avant « à éviter »', $R['X'] === [1] && $R['forces'] === [0 => false], $R);
$R = eqhPlacer([1 => pers(['mat' => 'EOOOOOO']), 2 => pers([], ['sections' => ['s1', 'c']])], $lun);
verif('« à éviter » passe avant le poste principal', $R['X'] === [2], $R['X']);
$R = eqhPlacer([1 => pers(['mat' => 'EOOOOOO'])], $lun);
verif('« à éviter » sans personne d’autre : tenu, et dit', $R['X'] === [1] && $R['forces'] === [0 => true], $R);
$R = eqhPlacer([1 => pers(['avec' => 3]), 2 => pers([], ['sections' => ['s1', 'c']]), 3 => pers([], ['sections' => ['s2'], 'deja' => [[1, 420, 780, 's2']]])], $lun);
verif('le poste principal passe avant « de préférence avec »', $R['X'] === [1], $R['X']);
$R = eqhPlacer([1 => pers(['avec' => 3], ['hF' => 9]), 2 => pers(['avec' => 3]), 3 => pers([], ['sections' => ['s2'], 'deja' => [[1, 420, 780, 's2']]])], [cren(1, '07:00', '13:00'), cren(0, '07:00', '13:00')]);
verif('« de préférence avec » : ensemble le mardi', $R['cout'][6] === 1, $R);
$R = eqhPlacer([1 => pers([], ['hWe' => 4]), 2 => pers()], [cren(5, '07:00', '13:00')]);
verif('le partage des week-ends', $R['X'] === [2], $R['X']);
$R = eqhPlacer([1 => pers([], ['hF' => 6]), 2 => pers([], ['hF' => 1])], [cren(0, '13:00', '19:00', 'c', ['ferme' => true])]);
verif('le partage des fermetures', $R['X'] === [2], $R['X']);
$R = eqhPlacer([1 => pers(), 2 => pers()], [cren(0, '07:00', '13:00', 'c', ['role' => 'renfort']), cren(0, '07:00', '13:00')]);
verif('deux créneaux, deux personnes', count(array_unique($R['X'])) === 2 && !in_array(0, $R['X'], true), $R['X']);
$R = eqhPlacer([1 => pers()], [cren(0, '07:00', '13:00', 'c', ['role' => 'renfort']), cren(0, '07:00', '13:00', 's1', []), cren(0, '07:00', '13:00')]);
verif('une seule personne : le comptoir d’abord', $R['X'] === [0, 0, 1], $R['X']);

// La semaine de la maquette (proposition.js) : 28 créneaux, un seul impossible, et deux fois le même horaire.
$F = [201 => [['c'], 'OOJOOOJ', 'OOJOOOJ', 18, 26, true], 202 => [['s1', 's2'], 'OJOOOOO', 'OOOOOOO', 16, 26, false], 203 => [['s2', 's1'], 'OOOOOOE', 'OOOOOOO', 10, 20, false],
    204 => [['s3', 'c'], 'OOOOOOE', 'EEEEEEE', 10, 20, false], 205 => [['c'], 'OOOOOOE', 'JJJJJOO', 18, 24, true], 206 => [['c'], 'OOOOOJJ', 'OOJOOJJ', 19, 30, true],
    207 => [['s1'], 'OOOOOOJ', 'OOOOOOO', 10, 20, false], 208 => [['c'], 'JJJJJOO', 'JJOJOOO', 8, 16, false], 209 => [['s2', 's3'], 'OOOOOJJ', 'OOOOOOO', 8, 18, false], 210 => [['c', 's3'], 'OOJOOOO', 'OOJOOOO', 15, 25, true]];
$P = []; foreach ($F as $id => [$s, $m, $a, $min, $max, $seul]) { $P[$id] = pers(['mat' => $m, 'am' => $a, 'hMin' => (float) $min, 'hMax' => (float) $max, 'seul' => $seul] + ($id === 205 ? ['fermer' => false] : []), ['sections' => $s]); }
$S = [[['s1', '05:00', '11:00']], [['s1', '04:30', '09:30'], ['s2', '06:00', '10:00']], [['s2', '05:00', '11:00']], [['s1', '04:45', '09:45'], ['s2', '06:00', '10:30']], [['s1', '05:00', '11:00'], ['s2', '06:00', '11:00']],
    [['s1', '04:30', '10:30'], ['s2', '06:00', '11:00'], ['s3', '06:45', '11:45']], [['s1', '05:00', '11:45'], ['s3', '07:00', '13:00']]];
$C = [];
foreach ($S as $j => $L) {
    foreach ($L as [$s, $de, $a]) { $C[] = cren($j, $de, $a, $s); }
    if ($j < 6) { $C[] = cren($j, '06:45', '13:00', 'c', ['ouvre' => true]); $C[] = cren($j, '12:45', '19:15', 'c', ['ferme' => true]); } else { $C[] = cren(6, '07:15', '13:45', 'c', ['ouvre' => true, 'ferme' => true]); $C[] = cren(6, '07:15', '13:45', 'c', ['role' => 'renfort']); }
    if ($j === 5) { $C[] = cren(5, '09:00', '13:00', 'c', ['role' => 'renfort']); }
}
$t0 = microtime(true); $R = eqhPlacer($P, $C); $t = microtime(true) - $t0;
$vides = array_keys($R['X'], 0, true);
verif('la semaine de la maquette : un seul créneau vide, mercredi après-midi au comptoir', count($vides) === 1 && $C[$vides[0]]['j'] === 2 && $C[$vides[0]]['de'] === 765, array_map(static fn ($i) => $C[$i], $vides));
verif('mêmes données, même horaire', eqhPlacer($P, $C) === $R);
verif('la semaine de la maquette en moins d’une seconde et demie (' . round($t, 2) . ' s)', $t < 1.5);
$dit = eqhPourquoi(array_map(static fn ($id) => ['P' . $id, $R['motifs'][$vides[0]][$id][0] ?? '?', null], array_keys($P)));
verif('le vide dit pourquoi', str_contains($dit, 'P204') && str_contains($dit, 'ne peuvent pas être seuls') && str_contains($dit, 'jamais à ce moment') && !str_contains($dit, 'P207'), $dit);
/** Les règles dures relues sur le résultat, sans passer par le code qui le fabrique. */
function relire(array $P, array $C, array $X): array
{
    $f = [];
    foreach ($P as $id => $p) {
        $L = []; foreach ($C as $i => $c) { if ($X[$i] === $id) { $L[] = $c; } } usort($L, static fn ($a, $b) => $a['j'] <=> $b['j']);
        if (array_sum(array_map(static fn ($c) => $c['a'] - $c['de'], $L)) > ($p['c']['hMax'] ?? 38) * 60) { $f[] = "$id heures"; }
        if (count($L) > ($p['c']['jours'] ?? 5)) { $f[] = "$id jours"; }
        foreach ($L as $k => $c) {
            if (!in_array($c['section'], $p['sections'], true)) { $f[] = "$id poste"; }
            if ($p['c'][$c['de'] < 720 ? 'mat' : 'am'][$c['j']] === 'J') { $f[] = "$id jamais"; }
            if ($k && ($c['j'] - $L[$k - 1]['j']) * 1440 + $c['de'] - $L[$k - 1]['a'] < 660) { $f[] = "$id repos"; }
            if ($c['section'] === 'c' && $p['c']['seul'] !== true) {
                for ($m = $c['de']; $m < $c['a']; $m += 15) { $n = 0; foreach ($C as $i => $d) { if ($X[$i] && $d['j'] === $c['j'] && $d['section'] === 'c' && $d['de'] <= $m && $d['a'] > $m) { $n++; } } if ($n < 2) { $f[] = "$id seul"; break; } }
            }
        }
    }
    return $f;
}
verif('aucune règle forcée, relue sur le résultat', relire($P, $C, $R['X']) === [], relire($P, $C, $R['X']));
// Vingt personnes, une cinquantaine de créneaux, des conditions au hasard (graine fixe).
mt_srand(3); $G = []; $D = [];
for ($i = 1; $i <= 20; $i++) { $l = ''; $m = ''; for ($j = 0; $j < 7; $j++) { $l .= 'OOOEJ'[mt_rand(0, 4)]; $m .= 'OOEJJ'[mt_rand(0, 4)]; } $G[$i] = pers(['mat' => $l, 'am' => $m, 'hMin' => 12.0, 'hMax' => 30.0, 'seul' => $i % 3 > 0, 'avec' => $i % 7 ? null : $i - 1], ['sections' => [$i % 2 ? 'c' : 's1', $i % 3 ? 's1' : 'c']]); }
for ($j = 0; $j < 7; $j++) { array_push($D, cren($j, '06:45', '13:00', 'c', ['ouvre' => true]), cren($j, '12:45', '19:15', 'c', ['ferme' => true]), cren($j, '09:00', '13:00', 'c', ['role' => 'renfort']), cren($j, '14:00', '18:00', 'c', ['role' => 'renfort']), cren($j, '04:30', '10:30', 's1'), cren($j, '05:00', '11:00', 's1'), cren($j, '08:00', '14:00', 's1')); }
$t0 = microtime(true); $R = eqhPlacer($G, $D); $t = microtime(true) - $t0;
verif('49 créneaux et 20 personnes en moins de 5 s (' . round($t, 2) . ' s)', $t < 5.0);
verif('49 créneaux : aucune règle forcée', relire($G, $D, $R['X']) === [], relire($G, $D, $R['X']));

// --- 3. Les créneaux à tenir ---------------------------------------------------------------------------------------
$J0 = ['j' => 0, 'date' => '2027-01-04', 'ouverture' => [420, 1140], 'habitude' => [], 'tickets' => [], 'budgetH' => null, 'deja' => [], 'duree' => [4, 8]];
$H = static fn (array $C) => array_map(static fn ($c) => $c['section'] . ' ' . eqpHeureTxt($c['de']) . '–' . eqpHeureTxt($c['a']) . ' ' . $c['role'] . ($c['ouvre'] ? ' o' : '') . ($c['ferme'] ? ' f' : ''), $C);
verif('7 h – 19 h : deux services qui se croisent', $H(eqhCreneauxJour($J0)) === ['c 06:45–13:00 base o', 'c 12:45–19:15 base f'], $H(eqhCreneauxJour($J0)));
verif('7 h 30 – 13 h 30 : un seul', $H(eqhCreneauxJour(['ouverture' => [450, 810]] + $J0)) === ['c 07:15–13:45 base o f'], $H(eqhCreneauxJour(['ouverture' => [450, 810]] + $J0)));
verif('jour fermé : personne au comptoir', eqhCreneauxJour(['ouverture' => null] + $J0) === []);
$hab = eqhHabitude([[['s1', 300, 660], ['s2', 360, 600]], [['s1', 300, 675], ['s1', 480, 720]], [['s1', 285, 645]], [['s2', 360, 630], ['s1', 300, 660]]]);
verif('l’habitude : la médiane du nombre et des heures', $hab === ['s1' => [[300, 660]], 's2' => [[360, 615]]], $hab);
verif('l’habitude d’un jour jamais travaillé', eqhHabitude([[], [], [], []]) === [] && eqhHabitude([]) === []);
verif('l’habitude : une fois sur quatre n’en est pas une', eqhHabitude([[['s1', 300, 660]], [], [], []]) === []);
$x = $H(eqhCreneauxJour(['habitude' => ['s1' => [[300, 660]], 'c' => [[420, 700]]]] + $J0));
verif('la production à ses heures ; le comptoir par l’ouverture, pas par l’habitude', $x === ['s1 05:00–11:00 production', 'c 06:45–13:00 base o', 'c 12:45–19:15 base f'], $x);
$x = $H(eqhCreneauxJour(['ouverture' => null, 'sansHeures' => true, 'habitude' => ['c' => [[420, 780], [765, 1140]]]] + $J0));
verif('sans ticket connu : le comptoir par l’habitude', $x === ['c 07:00–13:00 base o', 'c 12:45–19:00 base f'], $x);
$x = $H(eqhCreneauxJour(['deja' => [['c', 405, 780]]] + $J0));
verif('le matin déjà tenu : il reste l’après-midi', $x === ['c 13:00–19:15 base f'], $x);
$x = $H(eqhCreneauxJour(['deja' => [['c', 405, 660]]] + $J0));
verif('un matin tenu jusqu’à 11 h : le reste, à la durée minimale', $x === ['c 09:00–13:00 base', 'c 12:45–19:15 base f'], $x);
$x = $H(eqhCreneauxJour(['habitude' => ['s1' => [[300, 660], [480, 720]]], 'deja' => [['s1', 495, 720]]] + ['ouverture' => null] + $J0));
verif('la production déjà au planning n’est pas redemandée', $x === ['s1 05:00–11:00 production'], $x);
$tk = [7 => 10, 8 => 14, 9 => 30, 10 => 34, 11 => 32, 12 => 28, 13 => 12, 14 => 8, 15 => 8, 16 => 10, 17 => 12, 18 => 9];
$x = $H(eqhCreneauxJour(['tickets' => $tk, 'budgetH' => 17.0] + $J0));
verif('le renfort à la pointe quand le budget le paie', $x === ['c 06:45–13:00 base o', 'c 09:00–13:00 renfort', 'c 12:45–19:15 base f'], $x);
verif('pas de renfort quand le budget ne le paie pas', count(eqhCreneauxJour(['tickets' => $tk, 'budgetH' => 16.0] + $J0)) === 2);
verif('un gros budget ne remplit pas le magasin', count(eqhCreneauxJour(['tickets' => $tk, 'budgetH' => 200.0] + $J0)) <= 5, $H(eqhCreneauxJour(['tickets' => $tk, 'budgetH' => 200.0] + $J0)));
verif('la journée en cours : ce qui reste du créneau, sans l’ouverture', $H(eqhCreneauxJour(['debut' => 700] + $J0)) === ['c 11:45–13:00 base', 'c 12:45–19:15 base f'], $H(eqhCreneauxJour(['debut' => 700] + $J0)));
verif('la journée en cours : des quarts d’heure, renforts compris', array_filter(eqhCreneauxJour(['debut' => 611, 'tickets' => [10 => 9, 11 => 40, 12 => 40, 13 => 5, 14 => 5, 15 => 5, 16 => 5, 17 => 5, 18 => 5], 'budgetH' => 40] + $J0), static fn ($c) => $c['de'] % 15 !== 0 || $c['de'] < 611) === []);
verif('la journée en cours : un trou déjà passé ne se propose plus', eqhCreneauxJour(['debut' => 542, 'deja' => [['c', 510, 780], ['c', 765, 1155]]] + $J0) === [], $H(eqhCreneauxJour(['debut' => 542, 'deja' => [['c', 510, 780], ['c', 765, 1155]]] + $J0)));
verif('une production qui finit à minuit : 23:59, jamais 24:00', eqhHabitude([[['s1', 1080, 1439]], [['s1', 1080, 1440]]]) === ['s1' => [[1080, 1439]]]);
verif('la journée en cours : moins d’une heure de reste ne se propose pas', $H(eqhCreneauxJour(['debut' => 730] + $J0)) === ['c 12:45–19:15 base f']);
// Vingt personnes sans condition : la recherche reste courte (sept secondes avant le 29/12/2026).
$P20 = []; for ($i = 1; $i <= 20; $i++) { $P20[$i] = pers(['seul' => null], ['sections' => $i % 4 ? ['c'] : ['s1', 'c']]); }
$C20 = []; for ($j = 0; $j < 7; $j++) { foreach ([[405, 780, 'c', 'base'], [765, 1155, 'c', 'base'], [540, 780, 'c', 'renfort'], [600, 840, 'c', 'renfort'], [960, 1200, 'c', 'renfort'], [300, 660, 's1', 'production']] as [$x, $y, $s, $r]) { $C20[] = ['j' => $j, 'date' => 'x', 'de' => $x, 'a' => $y, 'section' => $s, 'role' => $r, 'ouvre' => $x === 405, 'ferme' => $y === 1155]; } }
$t0 = microtime(true); $R20 = eqhPlacer($P20, $C20); $dt = microtime(true) - $t0;
verif('vingt fiches vides : moins de deux secondes, le même horaire deux fois', $dt < 2 && eqhPlacer($P20, $C20)['X'] === $R20['X'], round($dt, 2));
$R1 = eqhPlacer([1 => pers([], ['illisible' => true]), 2 => pers()], [$C20[0], ['j' => 1] + $C20[0]]);
verif('une fiche illisible : jamais placée', !in_array(1, $R1['X'], true) && $R1['X'] === [2, 2], $R1['X']);
$fer = static fn (string $a) => array_values(array_filter(array_map(static fn ($n) => date('Y-m-d', strtotime($a . '-01-01 +' . $n . ' days')), range(0, 364)), static fn ($d) => eqhFeries([$d]) !== []));
verif('les dix jours fériés de 2027', $fer('2027') === ['2027-01-01', '2027-03-29', '2027-05-01', '2027-05-06', '2027-05-17', '2027-07-21', '2027-08-15', '2027-11-01', '2027-11-11', '2027-12-25'], $fer('2027'));

// --- 4. Les conditions ---------------------------------------------------------------------------------------------
const PROFIL_J = ["lu", "ma", "me", "je", "ve", "sa", "di"];
$g = static fn (array $m, array $a) => ['dispo' => ['grille' => array_combine(PROFIL_J, array_map(static fn ($x, $y) => ['m' => (bool) $x, 'a' => (bool) $y], $m, $a))]];

verif('l’app : coché, libre ; pas coché, jamais', eqhApp($g([1, 1, 0, 1, 1, 0, 0], [0, 0, 0, 0, 0, 1, 1])) === ['mat' => 'OOJOOJJ', 'am' => 'JJJJJOO']);
verif('l’app : rien de coché n’est pas « jamais »', eqhApp($g([0, 0, 0, 0, 0, 0, 0], [0, 0, 0, 0, 0, 0, 0])) === null && eqhApp([]) === null);
$c = eqhConditions(null, null);
verif('fiche vide : libre partout, pas seul·e', $c['mat'] === 'OOOOOOO' && $c['seul'] === null && $c['remplie'] === false, $c);
$c = eqhConditions(null, ['mat' => 'OOJOOJJ', 'am' => 'JJJJJOO']);
verif('l’app préremplit', $c['mat'] === 'OOJOOJJ' && $c['remplie'] === true, $c);
$c = eqhConditions(['mat' => 'OOOOOOO', 'am' => 'EEEEEEE'], ['mat' => 'OOJOOJJ', 'am' => 'JJJJJOO']);
verif('le magasin l’emporte sur l’app', $c['mat'] === 'OOOOOOO' && $c['am'] === 'EEEEEEE', $c);
$x = eqhAppChange(['mat' => 'OOJOOJJ', 'am' => 'JJJJJOO'], ['mat' => 'OJJOOJJ', 'am' => 'JJJJJOO']);
verif('un changement dans l’app est signalé', count($x) === 1 && $x[0]['dit'] === 'mardi matin : plus libre' && eqhAppChange(null, ['mat' => 'OOOOOOO', 'am' => 'OOOOOOO']) === [], $x);
$bon = ['mat' => 'OOOOOOE', 'am' => 'JJJJJOO', 'hMin' => 18, 'hMax' => 24, 'jours' => 5, 'weekends' => 2, 'seul' => true, 'ouvrir' => true, 'fermer' => false, 'avec' => 210, 'jamaisAvec' => null, 'remarque' => ' Cours du  soir '];
[$c, $e] = eqhLireConditions($bon, 205, [205, 210]);
verif('des conditions lues', $e === null && $c['hMin'] === 18.0 && $c['remarque'] === 'Cours du soir' && $c['fermer'] === false, [$c, $e]);
foreach ([['mat' => 'OOO'], ['mat' => 'OOOOOOX'], ['mat' => "OOOOOOO\n"], ['hMin' => 30], ['hMax' => 60], ['jours' => 0], ['jours' => 2.5], ['weekends' => 9], ['seul' => 'oui'], ['avec' => 205], ['avec' => 999], ['jamaisAvec' => 210], ['hMin' => '18'], ['remarque' => []]] as $faux) {
    verif('refusé : ' . json_encode($faux), eqhLireConditions($faux + $bon, 205, [205, 210])[0] === null);
}
verif('eqhPourquoi : personne à ce poste', eqhPourquoi([['A', 'poste', null]]) === 'Personne n’a ce poste.');
verif('eqhPourquoi : groupé, dans l’ordre', eqhPourquoi([['A', 'jamais', null], ['B', 'seul', null], ['C', 'jamais', null], ['D', 'avec', 'E'], ['F', 'jamais', null]]) === 'B ne peut pas être seul·e ; A, C et F : jamais à ce moment ; D : jamais avec E.', eqhPourquoi([['A', 'jamais', null], ['B', 'seul', null], ['C', 'jamais', null], ['D', 'avec', 'E'], ['F', 'jamais', null]]));

require __DIR__ . '/suite_equipe_horaire_routes.php';

// L'écran : les propositions du chiffre, « à revoir », le jour férié (equipe.js, dans Node).
if (trim((string) shell_exec('command -v node')) !== '') { exec('node ' . escapeshellarg(__DIR__ . '/epreuve_equipe_horaire.cjs') . ' 2>&1', $sortie, $code); foreach ($sortie as $l) { echo $l . "\n"; } verif('l’écran (epreuve_equipe_horaire.cjs)', $code === 0); }

ob_end_flush();
echo "$ok épreuves passées" . ($ko ? ", $ko KO" : '') . "\n";
exit($ko ? 1 : 0);
