<?php
declare(strict_types=1);

/**
 * MON ÉQUIPE › PROPOSER UN HORAIRE (29/12/2026 ; conception docs/superpowers/specs/2026-12-29-proposition-horaire-design.md,
 * maquettes panel/docs/maquettes/proposition-horaire/). Sam : « on doit sur la fiche rajouter les désidérata de chacun (pas
 * les weekends, par exemple… pas les après-midis), ok pour travailler en équipe ou non, enfin on fout toutes les
 * conditions. Puis en fonction du CA, du jour… ça nous pond un horaire. »
 *
 * Trois morceaux :
 *  1. LA FICHE (onglet « Horaire ») : les conditions de chacun, gardées dans panel_equipe_souhait, chiffrées comme le
 *     profil de l'app employés. Les disponibilités partent de celles que la personne a cochées dans l'app ; dès que le
 *     magasin les a corrigées, un changement dans l'app est signalé, il n'écrase rien.
 *  2. LES CRÉNEAUX À TENIR : le comptoir de l'ouverture à la fermeture (eqpOuvertures) ; la production aux heures tenues
 *     d'habitude ce jour-là (les 4 mêmes jours d'avant) ; des renforts aux heures de pointe tant que le budget d'heures du
 *     jour (CA prévu × cible ÷ coût moyen) le permet.
 *  3. LE PLACEMENT (EqhPlacement) : un calcul fixe, sans IA ni horloge : mêmes données, même horaire. Ce qui n'est jamais
 *     forcé (motif()) laisse le créneau vide, avec la raison de chacun ; le reste est tenu au mieux, dans l'ordre de cout().
 *
 * Rien n'est écrit au panel d'ici : l'assistant crée la semaine par POST /dashboard/equipe/semaine/creer. Les règles du
 * temps partiel, des étudiants et des mineurs ne sont PAS vérifiées : l'écran ne dit jamais que l'horaire est légal.
 *
 *   GET  /dashboard/equipe/personne/horaire?shop=&id=              les conditions d'une personne
 *   POST /dashboard/equipe/personne/horaire {shop, id, conditions, app}   app : les disponibilités de l'app que l'écran a montrées
 *   GET  /dashboard/equipe/semaine/proposer?shop=&du=&absents=1,2&fermes=2027-01-01  l'horaire proposé de la semaine
 * Les trois demandent l'option « Proposer un horaire » et une session du magasin ou du siège (profilEquipeRefus) : une
 * condition est une donnée personnelle. « Jamais avec » ne sort pas du dashboard du magasin.
 */

const EQH_MARGE = 15;              // au comptoir un quart d'heure avant l'ouverture et après la fermeture
const EQH_MIDI = 720;              // un service qui commence avant midi est du matin
const EQH_REPOS = 660;             // 11 h de repos entre deux services
const EQH_JOURS_DEFAUT = 5;        // sans condition : 5 jours et 38 h par semaine au plus
const EQH_HEURES_DEFAUT = 38.0;
const EQH_ESSAIS = 24;             // les départs de la recherche (graine fixe)
const EQH_GARDE = 3600;            // les habitudes des 4 semaines d'avant se gardent une heure
const EQH_COMPTOIR = '/vente|vendeu|comptoir|caisse|verkoop|kassa|sprzeda|kasa|sales|counter/i';   // comme COMPTOIR (equipe.js)
const EQH_JOURS_NOMS = ['lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche'];

/* ── 1. Les conditions ─────────────────────────────────────────────────────────────────────────────────────────── */

/** Les disponibilités cochées dans l'app (profil, section dispo) en 7 lettres : O coché, J pas coché ; null si rien n'est coché. */
function eqhApp(array $profil): ?array
{
    $g = $profil['dispo']['grille'] ?? null;
    if (!is_array($g)) { return null; }
    $l = ['mat' => '', 'am' => '']; $vu = false;
    foreach (['lu', 'ma', 'me', 'je', 've', 'sa', 'di'] as $j) {
        foreach (['mat' => 'm', 'am' => 'a'] as $k => $c) { $oui = !empty($g[$j][$c]); $vu = $vu || $oui; $l[$k] .= $oui ? 'O' : 'J'; }
    }
    return $vu ? $l : null;
}

/**
 * Les conditions qui comptent (pur) : celles du magasin, sinon celles de l'app, sinon rien de dit. `remplie` : quelqu'un a
 * dit quelque chose. Lettres : O oui, E à éviter, J jamais. seul, ouvrir, fermer : true, false, ou null (pas dit : pas
 * seul au comptoir, mais peut ouvrir et fermer).
 */
function eqhConditions(?array $gardees, ?array $app): array
{
    $vide = ['mat' => $app['mat'] ?? 'OOOOOOO', 'am' => $app['am'] ?? 'OOOOOOO', 'hMin' => null, 'hMax' => null, 'jours' => null, 'weekends' => null,
        'seul' => null, 'ouvrir' => null, 'fermer' => null, 'avec' => null, 'jamaisAvec' => null, 'remarque' => ''];
    $c = $gardees === null ? $vide : array_intersect_key($gardees, $vide) + $vide;
    return $c + ['remplie' => $gardees !== null || $app !== null];
}

/** Les cases que la personne a changées dans l'app depuis que le magasin a gardé sa fiche. */
function eqhAppChange(?array $avant, ?array $app): array
{
    $out = [];
    if ($app === null || $avant === null) { return $out; }
    foreach (['mat' => 'matin', 'am' => 'après-midi'] as $k => $m) {
        for ($j = 0; $j < 7; $j++) {
            if (($avant[$k][$j] ?? '') !== $app[$k][$j]) { $out[] = ['jour' => $j, 'moment' => $k, 'dit' => EQH_JOURS_NOMS[$j] . ' ' . $m . ' : ' . ($app[$k][$j] === 'O' ? 'libre' : 'plus libre'), 'valeur' => $app[$k][$j]]; }
        }
    }
    return $out;
}

/** Des conditions reçues, contrôlées : [les conditions, null] ou [null, le refus]. `$equipe` : les identifiants du magasin. */
function eqhLireConditions(mixed $x, int $id, array $equipe): array
{
    if (!is_array($x)) { return [null, 'conditions : attendues']; }
    $o = [];
    foreach (['mat', 'am'] as $k) {
        if (!is_string($x[$k] ?? null) || !preg_match('/^[OEJ]{7}\z/', $x[$k])) { return [null, 'disponibilités : sept jours, oui, à éviter ou jamais']; }
        $o[$k] = $x[$k];
    }
    foreach (['hMin' => [0, 50, 'heures par semaine'], 'hMax' => [1, 50, 'heures par semaine'], 'jours' => [1, 7, 'jours par semaine'], 'weekends' => [0, 5, 'week-ends par mois']] as $k => [$a, $b, $lib]) {
        $v = $x[$k] ?? null;
        if ($v !== null && ((!is_int($v) && !is_float($v)) || $v < $a || $v > $b || ($k[0] !== 'h' && floor($v) !== (float) $v))) { return [null, $lib . ' : de ' . $a . ' à ' . $b]; }
        $o[$k] = $v === null ? null : ($k[0] === 'h' ? (float) $v : (int) $v);
    }
    if ($o['hMin'] !== null && $o['hMax'] !== null && $o['hMin'] > $o['hMax']) { return [null, 'heures par semaine : le minimum dépasse le maximum']; }
    foreach (['seul', 'ouvrir', 'fermer'] as $k) {
        $v = $x[$k] ?? null;
        if ($v !== null && !is_bool($v)) { return [null, $k . ' : oui, non ou pas dit']; }
        $o[$k] = $v;
    }
    foreach (['avec', 'jamaisAvec'] as $k) {
        $v = $x[$k] ?? null;
        if ($v !== null && (!is_int($v) || $v === $id || !in_array($v, $equipe, true))) { return [null, 'avec qui : une autre personne de l’équipe']; }
        $o[$k] = $v;
    }
    if ($o['avec'] !== null && $o['avec'] === $o['jamaisAvec']) { return [null, 'avec qui : la même personne ne peut pas être « de préférence » et « jamais »']; }
    $r = $x['remarque'] ?? '';
    if (!is_string($r)) { return [null, 'remarque : un texte']; }
    $o['remarque'] = mb_substr(trim(preg_replace('/\s+/u', ' ', $r) ?? ''), 0, 200);
    return [$o, null];
}

function ensureEquipeSouhait(): void
{
    static $fait = false;
    if ($fait) { return; }
    Db::exec('CREATE TABLE IF NOT EXISTS panel_equipe_souhait ('
        . 'shop_id VARCHAR(16) NOT NULL,'
        . 'employe_id INT UNSIGNED NOT NULL,'      // l'identifiant de l'employé au panel
        . 'donnees MEDIUMTEXT NOT NULL,'           // {conditions, app : ce que l'app disait alors}, chiffré (profilChiffrer)
        . 'maj_le DATETIME NOT NULL,'
        . 'maj_par VARCHAR(120) NULL,'
        . 'PRIMARY KEY (shop_id, employe_id)'
        . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $fait = true;
}

/** Les fiches gardées d'un magasin (ou d'une personne) : employé → {conditions, app, maj}, ou {illisible} quand elle ne se déchiffre pas. */
function eqhGardees(int $shop, ?int $id = null): array
{
    ensureEquipeSouhait();
    $out = [];
    foreach (Db::rows('SELECT employe_id, donnees, maj_le FROM panel_equipe_souhait WHERE shop_id = ?' . ($id !== null ? ' AND employe_id = ?' : ''), $id !== null ? [(string) $shop, $id] : [(string) $shop]) as $r) {
        $c = profilDechiffrer((string) $r['donnees']);
        $d = $c !== null ? json_decode($c, true) : null;
        if (is_array($d) && is_array($d['conditions'] ?? null)) { $out[(int) $r['employe_id']] = ['conditions' => $d['conditions'], 'app' => is_array($d['app'] ?? null) ? $d['app'] : null, 'maj' => (string) $r['maj_le']]; }
        else { $out[(int) $r['employe_id']] = ['illisible' => true]; }
    }
    return $out;
}

/* ── 2. Les créneaux à tenir ───────────────────────────────────────────────────────────────────────────────────── */

/** Les sections d'une personne, dans l'ordre de ses postes : « c » le comptoir, « s3 » le secteur 3 ; un poste sans l'un ni l'autre ne compte pas. */
function eqhSections(array $postes): array
{
    $s = [];
    foreach ($postes as $p) {
        if (!empty($p['secteur'])) { $s[] = 's' . (int) $p['secteur']; } elseif (preg_match(EQH_COMPTOIR, (string) ($p['nom'] ?? ''))) { $s[] = 'c'; }
    }
    return array_values(array_unique($s));
}

/** Ce que [de, a] n'a pas de couvert par ces intervalles : les morceaux libres. */
function eqhTrous(array $L, int $de, int $a): array
{
    usort($L, static fn ($x, $y) => $x[0] <=> $y[0]);
    $r = []; $c = $de;
    foreach ($L as [$x, $y]) {
        if ($x > $c && $c < $a) { $r[] = [$c, min($x, $a)]; }
        $c = max($c, $y);
    }
    if ($c < $a) { $r[] = [$c, $a]; }
    return $r;
}

/**
 * L'habitude d'un jour de semaine (pur) : `$jours`, les services des mêmes jours d'avant ([[section, de, a], …] par jour).
 * Par section : autant de créneaux que d'habitude (la médiane, une moitié compte), chacun aux heures médianes, au quart d'heure.
 * @return array<string, list<array{0:int,1:int}>>
 */
function eqhHabitude(array $jours): array
{
    $n = count($jours); $par = [];
    foreach (array_values($jours) as $i => $L) {
        foreach ($L as [$s, $de, $a]) { if ($a - $de >= 60) { $par[$s][$i][] = [$de, $a]; } }
    }
    $med = static function (array $v): float { sort($v); $k = count($v); return $k % 2 ? (float) $v[intdiv($k, 2)] : ($v[$k / 2 - 1] + $v[$k / 2]) / 2; };
    $out = [];
    foreach ($par as $s => $J) {
        $k = (int) round($med(array_pad(array_map('count', array_values($J)), $n, 0)));
        for ($i = 0; $i < $k; $i++) {
            $de = []; $a = [];
            foreach ($J as $L) { sort($L); if (isset($L[$i])) { $de[] = $L[$i][0]; $a[] = $L[$i][1]; } }
            if ($de !== []) { $out[$s][] = [(int) (round($med($de) / 15) * 15), min(1439, (int) (round($med($a) / 15) * 15))]; }
        }
    }
    ksort($out);
    return $out;
}

/**
 * Les créneaux à tenir d'un jour (pur).
 *   j, date        : le rang dans la semaine (0 = lundi) et la date
 *   ouverture      : [ouvre, ferme] en minutes, ou null (jour fermé, ou pas de ticket connu)
 *   habitude       : eqhHabitude ; la section « c » ne sert que sans aucune heure d'ouverture connue (`sansHeures`)
 *   tickets        : heure → tickets moyens ; budgetH : les heures que le CA du jour paie, ou null
 *   deja           : [[section, de, a], …] les présences déjà au planning ; duree : [min, max] d'un service, en heures
 *   debut          : la minute avant laquelle rien ne se propose (la journée en cours, au quart d'heure suivant), 0 sinon
 */
function eqhCreneauxJour(array $J): array
{
    [$dMin, $dMax] = [(int) round($J['duree'][0] * 60), (int) round($J['duree'][1] * 60)];
    $deja = $J['deja'] ?? []; $debut = (int) (ceil(($J['debut'] ?? 0) / 15) * 15);
    $dejaC = array_values(array_map(static fn ($s) => [$s[1], $s[2]], array_filter($deja, static fn ($s) => $s[0] === 'c')));
    $C = [];
    $mettre = static function (string $s, int $de, int $a, string $role, bool $ouvre = false, bool $ferme = false) use (&$C, $J, $debut): void {
        // Un service de production commencé ne se propose plus.
        if ($a > $de && $de >= $debut) { $C[] = ['j' => $J['j'], 'date' => $J['date'], 'de' => $de, 'a' => $a, 'section' => $s, 'role' => $role, 'ouvre' => $ouvre, 'ferme' => $ferme]; }
    };
    // Le comptoir : au moins une personne, de l'ouverture à la fermeture, en services de même durée qui se croisent un quart d'heure.
    $base = [];
    if ($J['ouverture'] !== null) {
        $o = max(0, $J['ouverture'][0] - EQH_MARGE); $f = min(1439, $J['ouverture'][1] + EQH_MARGE);
        $n = max(1, (int) ceil(($f - $o) / $dMax)); $pas = ($f - $o) / $n;
        for ($i = 0; $i < $n; $i++) {
            $x = $i === 0 ? $o : (int) (round(($o + $i * $pas) / 15) * 15) - EQH_MARGE;
            $y = $i === $n - 1 ? $f : (int) (round(($o + ($i + 1) * $pas) / 15) * 15);
            $base[] = [$x, $y, $i === 0, $i === $n - 1];
        }
    } elseif (!empty($J['sansHeures'])) {
        $H = $J['habitude']['c'] ?? []; $fin = $H === [] ? 0 : max(array_column($H, 1));
        foreach ($H as $i => [$x, $y]) { $base[] = [$x, $y, $i === 0, $y === $fin]; }
    }
    foreach ($base as [$x, $y, $ouvre, $ferme]) {
        // Le comptoir déjà ouvert aujourd'hui : ce qui en reste, dès une heure ; un trou déjà passé ne compte plus.
        if ($x < $debut) { if ($y - $debut < 60) { continue; } $x = $debut; $ouvre = false; }
        $T = array_values(array_filter(eqhTrous($dejaC, $x, $y), static fn ($t) => $t[1] - $t[0] > EQH_MARGE));
        if ($T === []) { continue; }
        // En partie tenu par quelqu'un déjà au planning : le morceau qui manque, étiré à la durée minimale dans le créneau.
        [$de, $a] = [$T[0][0], end($T)[1]];
        if ($a - $de < $dMin) { $a = min($y, $de + $dMin); $de = max($x, $a - $dMin); }
        $mettre('c', $de, $a, 'base', $ouvre && $de === $x, $ferme && $a === $y);
    }
    // La production : l'habitude, moins ce qui est déjà au planning dans la section.
    foreach ($J['habitude'] ?? [] as $s => $L) {
        if ($s === 'c') { continue; }
        foreach ($deja as [$sd, $de, $a]) {
            if ($sd !== $s || $L === []) { continue; }
            $k = array_keys($L); usort($k, static fn ($p, $q) => (min($a, $L[$q][1]) - max($de, $L[$q][0])) <=> (min($a, $L[$p][1]) - max($de, $L[$p][0])) ?: $p <=> $q);
            unset($L[$k[0]]);
        }
        foreach ($L as [$de, $a]) { $mettre((string) $s, $de, $a, 'production'); }
    }
    // Les renforts : une durée minimale à la pointe, tant que le budget du jour le paie et que chaque personne au comptoir
    // y sert plus de clients que la moyenne de la journée.
    $tk = array_filter($J['tickets'] ?? [], static fn ($t) => $t > 0);
    if ($J['ouverture'] !== null && $J['budgetH'] !== null && $tk !== []) {
        [$o, $f] = $J['ouverture']; $moy = array_sum($tk) / count($tk);
        for ($garde = 0; $garde < 20; $garde++) {
            $h = 0; $pres = $dejaC;
            foreach ($deja as [, $de, $a]) { $h += $a - $de; }
            foreach ($C as $c) { $h += $c['a'] - $c['de']; if ($c['section'] === 'c') { $pres[] = [$c['de'], $c['a']]; } }
            if (($h + $dMin) / 60 > $J['budgetH'] + 1e-9) { break; }
            $mieux = null;
            for ($de = max($debut, (int) (ceil($o / 60) * 60)); $de + $dMin <= $f; $de += 60) {
                $s = 0.0; $n = 0;
                for ($q = $de; $q < $de + $dMin; $q += 60) {
                    $p = count(array_filter($pres, static fn ($x) => $x[0] <= $q && $x[1] >= $q + 60));
                    $s += ($tk[intdiv($q, 60)] ?? 0) / max(1, $p); $n++;
                }
                if ($mieux === null || $s / $n > $mieux[1] + 1e-9) { $mieux = [$de, $s / $n]; }
            }
            if ($mieux === null || $mieux[1] <= $moy) { break; }
            $avant = count($C); $mettre('c', $mieux[0], $mieux[0] + $dMin, 'renfort');
            if (count($C) === $avant) { break; }
        }
    }
    usort($C, static fn ($x, $y) => [$x['de'], $x['a'], $x['section']] <=> [$y['de'], $y['a'], $y['section']]);
    return $C;
}

/* ── 3. Le placement ───────────────────────────────────────────────────────────────────────────────────────────── */

/**
 * Le placement (pur, déterministe). `$P` : id → {sections, c (eqhConditions), absent: bool, absences: [j => true],
 * deja: [[j, de, a, section], …], we: week-ends déjà faits ce mois-ci, hWe et hF: week-ends et fermetures des 4 semaines
 * d'avant, illisible: true quand sa fiche ne se lit pas (jamais placé·e), veille: fin du dernier service de la veille (minutes, relatives au lundi 0 h ; négatif) ou null, lendemain:
 * début du service du lundi d'après ou null}. `$C` : eqhCreneauxJour de la semaine.
 */
final class EqhPlacement
{
    /** @var array<int,int> le créneau → la personne, 0 : personne */
    public array $X = [];
    private array $jour = [];      // [id][j] => [de, a]
    private array $h = [];         // minutes de la semaine
    private array $nj = [];        // jours de la semaine
    private array $nWe = [];       // jours de week-end placés ici
    private array $nF = [];        // fermetures placées ici
    private array $couple = [];    // [id] => [id…] jamais ensemble, dans les deux sens
    private array $fixe = [];      // [i][id] => la raison qui ne dépend pas du reste de la semaine, ou null
    private array $dejaC = [];     // [j] => présences déjà au comptoir
    private array $trous = ['base' => 0, 'production' => 0, 'renfort' => 0];
    private int $eviter = 0;
    private int $second = 0;
    private int $graine = 7;

    public function __construct(private array $P, private array $C)
    {
        foreach ($P as $id => $p) {
            $this->jour[$id] = []; $this->h[$id] = 0; $this->nWe[$id] = 0; $this->nF[$id] = 0; $this->couple[$id] ??= [];
            foreach ($p['deja'] as [$j, $de, $a, $s]) {
                $x = $this->jour[$id][$j] ?? null;
                $this->jour[$id][$j] = $x === null ? [$de, $a] : [min($x[0], $de), max($x[1], $a)];
                $this->h[$id] += $a - $de;
                if ($s === 'c') { $this->dejaC[$j][] = [$de, $a]; }
            }
            $this->nj[$id] = count($this->jour[$id]);
            $q = $p['c']['jamaisAvec'];
            if ($q !== null && isset($P[$q])) { $this->couple[$id][] = $q; $this->couple[$q][] = $id; }
        }
        foreach ($C as $i => $c) {
            $this->X[$i] = 0; $this->trous[$c['role']]++;
            foreach ($P as $id => $p) { $this->fixe[$i][$id] = $this->raisonFixe($c, $id, $p); }
        }
    }

    private function raisonFixe(array $c, int $id, array $p): ?array
    {
        if (!in_array($c['section'], $p['sections'], true)) { return ['poste', null]; }
        if ($p['absent'] || isset($p['absences'][$c['j']])) { return ['absent', null]; }
        if (!empty($p['illisible'])) { return ['fiche', null]; }
        if ($p['c'][$c['de'] < EQH_MIDI ? 'mat' : 'am'][$c['j']] === 'J') { return ['jamais', null]; }
        if ($c['ouvre'] && $p['c']['ouvrir'] === false) { return ['ouvrir', null]; }
        if ($c['ferme'] && $p['c']['fermer'] === false) { return ['fermer', null]; }
        if ($c['j'] >= 5 && $p['c']['weekends'] !== null && $p['we'] >= $p['c']['weekends'] && !isset($this->jour[$id][5]) && !isset($this->jour[$id][6])) { return ['weekend', null]; }
        return null;
    }

    /** Pourquoi cette personne ne peut pas tenir ce créneau, le reste de la semaine étant ce qu'il est ; null si elle peut. */
    public function motif(int $i, int $id, bool $seul = true): ?array
    {
        if (($m = $this->fixe[$i][$id]) !== null) { return $m; }
        $c = $this->C[$i]; $j = $c['j']; $p = $this->P[$id]; $J = $this->jour[$id];
        if (isset($J[$j])) { return ['deja', null]; }
        if ($seul && $c['section'] === 'c' && $p['c']['seul'] !== true && $this->seuleSur($i)) { return ['seul', null]; }
        foreach ($this->couple[$id] as $q) {
            $x = $this->jour[$q][$j] ?? null;
            if ($x !== null && $x[0] < $c['a'] && $c['de'] < $x[1]) { return ['avec', $q]; }
        }
        if ($this->nj[$id] >= ($p['c']['jours'] ?? EQH_JOURS_DEFAUT)) { return ['jours', null]; }
        if ($this->h[$id] + $c['a'] - $c['de'] > ($p['c']['hMax'] ?? max(EQH_HEURES_DEFAUT, (float) $p['c']['hMin'])) * 60 + 1e-6) { return ['heures', null]; }
        $av = isset($J[$j - 1]) ? $J[$j - 1][1] - 1440 : ($j === 0 ? $p['veille'] : null);
        $ap = isset($J[$j + 1]) ? $J[$j + 1][0] + 1440 : ($j === 6 && $p['lendemain'] !== null ? $p['lendemain'] + 1440 : null);
        if (($av !== null && $c['de'] - $av < EQH_REPOS) || ($ap !== null && $ap - $c['a'] < EQH_REPOS)) { return ['repos', null]; }
        return null;
    }

    /** Ce créneau du comptoir laisse-t-il la personne seule un moment ? */
    private function seuleSur(int $i): bool
    {
        $c = $this->C[$i]; $L = $this->dejaC[$c['j']] ?? [];
        foreach ($this->C as $k => $d) { if ($k !== $i && $this->X[$k] !== 0 && $d['j'] === $c['j'] && $d['section'] === 'c') { $L[] = [$d['de'], $d['a']]; } }
        return eqhTrous($L, $c['de'], $c['a']) !== [];
    }

    /** Personne n'est laissé seul au comptoir ce jour-là sans que sa fiche le dise. */
    private function seulsOk(int $j): bool
    {
        foreach ($this->C as $i => $c) {
            if ($c['j'] === $j && $c['section'] === 'c' && $this->X[$i] !== 0 && $this->P[$this->X[$i]]['c']['seul'] !== true && $this->seuleSur($i)) { return false; }
        }
        return true;
    }

    private function compter(int $i, int $id, int $s): void
    {
        $c = $this->C[$i];
        $this->trous[$c['role']] -= $s; $this->h[$id] += $s * ($c['a'] - $c['de']); $this->nj[$id] += $s;
        if ($c['j'] >= 5) { $this->nWe[$id] += $s; }
        if ($c['ferme']) { $this->nF[$id] += $s; }
        if ($this->P[$id]['c'][$c['de'] < EQH_MIDI ? 'mat' : 'am'][$c['j']] === 'E') { $this->eviter += $s; }
        if ($this->P[$id]['sections'][0] !== $c['section']) { $this->second += $s; }
    }
    private function poser(int $i, int $id): void { $this->X[$i] = $id; $this->jour[$id][$this->C[$i]['j']] = [$this->C[$i]['de'], $this->C[$i]['a']]; $this->compter($i, $id, 1); }
    private function retirer(int $i): int { $id = $this->X[$i]; if ($id !== 0) { $this->X[$i] = 0; unset($this->jour[$id][$this->C[$i]['j']]); $this->compter($i, $id, -1); } return $id; }

    /**
     * Ce qu'il reste à regretter, du plus grave au moins grave : les créneaux vides (comptoir, production, renfort), les
     * heures qui manquent aux minimums, les « à éviter », les postes secondaires, les services sans la personne préférée,
     * puis le partage des week-ends et des fermetures (la somme des carrés). Deux coûts se comparent dans cet ordre.
     */
    public function cout(): array
    {
        $manque = 0; $pref = 0; $part = 0;
        foreach ($this->P as $id => $p) {
            if ($p['absent']) { continue; }
            if ($p['c']['hMin'] !== null) { $manque += max(0, (int) floor($p['c']['hMin'] - $this->h[$id] / 60 + 1e-6)); }
            $q = $p['c']['avec'];
            if ($q !== null && isset($this->P[$q])) {
                foreach ($this->jour[$id] as $j => $x) { $y = $this->jour[$q][$j] ?? null; if ($y === null || $y[0] >= $x[1] || $x[0] >= $y[1]) { $pref++; } }
            }
            $part += ($p['hWe'] + $this->nWe[$id]) ** 2 + ($p['hF'] + $this->nF[$id]) ** 2;
        }
        return [$this->trous['base'], $this->trous['production'], $this->trous['renfort'], $manque, $this->eviter, $this->second, $pref, $part];
    }

    private function hasard(int $n): int { $this->graine = ($this->graine * 48271) % 2147483647; return $this->graine % $n; }

    /** Cherche le meilleur horaire : EQH_ESSAIS départs, chacun amélioré tant qu'un changement aide. */
    public function chercher(): array
    {
        $cands = [];
        foreach ($this->C as $i => $c) { $cands[$i] = array_values(array_filter(array_keys($this->P), fn ($id) => $this->fixe[$i][$id] === null)); }
        $rang = ['base' => 0, 'production' => 1, 'renfort' => 2];
        $mieux = null; $gagne = $this->X;
        for ($r = 0; $r < EQH_ESSAIS; $r++) {
            foreach (array_keys($this->C) as $i) { $this->retirer($i); }
            $cle = [];
            foreach ($this->C as $i => $c) { $cle[$i] = [$rang[$c['role']], count($cands[$i]) + $this->hasard(3), $this->hasard(1000), $i]; }
            $ordre = array_keys($this->C); usort($ordre, static fn ($a, $b) => $cle[$a] <=> $cle[$b]);
            foreach ($ordre as $i) { $this->mieuxPour($i, $cands[$i], true); }
            $c = $this->ameliorer($cands);
            if ($mieux === null || $c < $mieux) { $mieux = $c; $gagne = $this->X; }
        }
        foreach (array_keys($this->C) as $i) { $this->retirer($i); }
        foreach ($gagne as $i => $id) { if ($id !== 0) { $this->poser($i, $id); } }
        return $this->X;
    }

    /** La meilleure personne pour un créneau vide ; la pose et rend le coût, ou null si personne ne peut. */
    private function mieuxPour(int $i, array $cands, bool $auHasard = false): ?array
    {
        $b = null; $qui = 0; $n = count($cands); $d = $n > 0 && $auHasard ? $this->hasard($n) : 0;
        for ($k = 0; $k < $n; $k++) {
            $id = $cands[($k + $d) % $n];
            if ($this->motif($i, $id) !== null) { continue; }
            $this->poser($i, $id); $c = $this->cout(); $this->retirer($i);
            if ($b === null || $c < $b) { $b = $c; $qui = $id; }
        }
        if ($qui !== 0) { $this->poser($i, $qui); }
        return $b;
    }

    private function ameliorer(array $cands): array
    {
        $c = $this->cout(); $S = array_keys($this->C);
        for ($tour = 0; $tour < 30; $tour++) {
            $c0 = $c;
            // Quelqu'un d'autre sur ce créneau (ou quelqu'un sur un créneau vide).
            foreach ($S as $i) {
                foreach ($cands[$i] as $q) {
                    $o = $this->X[$i];
                    if ($q === $o) { continue; }
                    $n = $this->essayer([$i], [$q]);
                    if ($n === null) { continue; }
                    if ($n < $c) { $c = $n; continue; }
                    $this->retirer($i); if ($o !== 0) { $this->poser($i, $o); }
                }
            }
            // Deux personnes échangent leurs créneaux.
            foreach ($S as $i) {
                foreach ($S as $k) {
                    if ($k <= $i || $this->X[$i] === $this->X[$k] || $this->X[$i] === 0 || $this->X[$k] === 0) { continue; }
                    [$a, $b] = [$this->X[$i], $this->X[$k]];
                    if ($this->fixe[$i][$b] !== null || $this->fixe[$k][$a] !== null) { continue; }
                    $n = $this->essayer([$i, $k], [$b, $a]);
                    if ($n === null) { continue; }
                    if ($n < $c) { $c = $n; continue; }
                    $this->retirer($i); $this->retirer($k); $this->poser($i, $a); $this->poser($k, $b);
                }
            }
            // Un créneau vide : quelqu'un y vient d'un autre créneau, qu'une autre personne reprend ; ou deux personnes ensemble au comptoir.
            foreach ($S as $i) {
                if ($this->X[$i] !== 0) { continue; }
                foreach ($S as $k) {
                    if ($k === $i) { continue; }
                    $p = $this->X[$k];
                    $paires = [];
                    if ($p !== 0 && in_array($p, $cands[$i], true)) { foreach ($cands[$k] as $q) { if ($q !== $p) { $paires[] = [$p, $q]; } } }
                    elseif ($p === 0 && $this->C[$i]['j'] === $this->C[$k]['j']) { [$A, $Q] = $this->aDeux($i, $k, $cands); foreach ($A as $a) { foreach ($Q as $q) { if ($a !== $q) { $paires[] = [$a, $q]; } } } }
                    foreach ($paires as $x) {
                        $n = $this->essayer([$i, $k], $x);
                        if ($n === null) { continue; }
                        if ($n < $c) { $c = $n; break 2; }
                        $this->retirer($i); $this->retirer($k); if ($p !== 0) { $this->poser($k, $p); }
                    }
                }
            }
            if ($c === $c0) { break; }
        }
        return $c;
    }

    /** Pour deux créneaux vides d'un même jour remplis ensemble : qui peut tenir chacun, sachant qui y serait seul·e un moment. */
    private function aDeux(int $i, int $k, array $cands): array
    {
        $L = $this->dejaC[$this->C[$i]['j']] ?? []; $o = [];
        foreach ($this->C as $n => $d) { if ($this->X[$n] !== 0 && $d['j'] === $this->C[$i]['j'] && $d['section'] === 'c') { $L[] = [$d['de'], $d['a']]; } }
        foreach ([[$i, $k], [$k, $i]] as [$x, $y]) {
            $c = $this->C[$x]; $d = $this->C[$y];
            $seule = $c['section'] === 'c' && eqhTrous($d['section'] === 'c' ? [...$L, [$d['de'], $d['a']]] : $L, $c['de'], $c['a']) !== [];
            $o[] = $seule ? array_filter($cands[$x], fn ($id) => $this->P[$id]['c']['seul'] === true) : $cands[$x];
        }
        return $o;
    }

    /** Remet ces créneaux à ces personnes si rien d'interdit n'en sort ; rend le coût, ou null (et tout reste comme avant). */
    private function essayer(array $I, array $qui): ?array
    {
        $avant = array_map(fn ($i) => $this->retirer($i), $I);
        $ok = true; $faits = [];
        foreach ($I as $n => $i) {
            if ($this->motif($i, $qui[$n], false) !== null) { $ok = false; break; }
            $this->poser($i, $qui[$n]); $faits[] = $i;
        }
        foreach ($I as $i) { $ok = $ok && $this->seulsOk($this->C[$i]['j']); }
        if ($ok) { return $this->cout(); }
        foreach ($faits as $i) { $this->retirer($i); }
        foreach ($I as $n => $i) { if ($avant[$n] !== 0) { $this->poser($i, $avant[$n]); } }
        return null;
    }
}

/**
 * L'horaire (pur) : X, le créneau → la personne (0 : personne) ; motifs, pour chaque créneau vide, la raison de chacun
 * [id => [motif, l'autre personne ou null]] ; forces, les créneaux « à éviter » : quelqu'un d'autre pouvait-il le tenir ?
 */
function eqhPlacer(array $personnes, array $creneaux): array
{
    $E = new EqhPlacement($personnes, $creneaux);
    $X = $E->chercher(); $motifs = []; $forces = [];
    foreach ($creneaux as $i => $c) {
        if ($X[$i] === 0) { foreach (array_keys($personnes) as $id) { $motifs[$i][$id] = $E->motif($i, $id); } continue; }
        if ($personnes[$X[$i]]['c'][$c['de'] < EQH_MIDI ? 'mat' : 'am'][$c['j']] !== 'E') { continue; }
        $forces[$i] = array_filter(array_keys($personnes), static fn ($id) => $id !== $X[$i] && $E->motif($i, $id, false) === null) === [];
    }
    return ['X' => $X, 'motifs' => $motifs, 'forces' => $forces, 'cout' => $E->cout()];
}

/** « A », « A et B », « A, B et C ». */
function eqhListe(array $n): string
{
    $d = array_pop($n);
    return $n === [] ? (string) $d : implode(', ', $n) . ' et ' . $d;
}

/** Une raison, pour ces prénoms. `$autre` : le prénom de l'autre (« jamais avec »). */
function eqhDit(string $motif, array $noms, ?string $autre = null): string
{
    $q = eqhListe($noms); $s = count($noms) > 1;
    return match ($motif) {
        'seul' => $q . ($s ? ' ne peuvent pas être seuls' : ' ne peut pas être seul·e'),
        'jamais' => $q . ' : jamais à ce moment',
        'absent' => $q . ' : absence',
        'fiche' => $q . ' : fiche illisible',
        'deja' => $q . ($s ? ' travaillent' : ' travaille') . ' déjà ce jour-là',
        'ouvrir' => $q . ($s ? ' n’ouvrent pas' : ' n’ouvre pas'),
        'fermer' => $q . ($s ? ' ne ferment pas' : ' ne ferme pas'),
        'weekend' => $q . ' : week-ends du mois atteints',
        'jours' => $q . ' : maximum de jours atteint',
        'heures' => $q . ' : maximum d’heures atteint',
        'repos' => $q . ' : moins de 11 h de repos',
        'avec' => $q . ' : jamais avec ' . $autre,
        'poste' => $q . ' : pas ce poste',
        default => $q,
    };
}

/** Pourquoi un créneau reste vide (pur) : [[prénom, motif, l'autre], …], sans ceux qui n'ont pas le poste. */
function eqhPourquoi(array $raisons): string
{
    $g = [];
    foreach ($raisons as [$nom, $m, $autre]) { if ($m !== 'poste') { $g[$m . '|' . $autre][] = $nom; } }
    if ($g === []) { return 'Personne n’a ce poste.'; }
    $ordre = ['seul', 'jamais', 'absent', 'fiche', 'deja', 'ouvrir', 'fermer', 'weekend', 'jours', 'heures', 'repos', 'avec'];
    uksort($g, static fn ($a, $b) => array_search(strtok($a, '|'), $ordre, true) <=> array_search(strtok($b, '|'), $ordre, true) ?: strcmp($a, $b));
    $t = [];
    foreach ($g as $k => $n) { [$m, $a] = explode('|', $k, 2); $t[] = eqhDit($m, $n, $a !== '' ? $a : null); }
    return implode(' ; ', $t) . '.';
}

/* ── Les lectures ──────────────────────────────────────────────────────────────────────────────────────────────── */

/**
 * Les services des jours d'avant (et du lundi d'après) : date → [[employé, de, a], …] sans les absents, ou null si le
 * planning du jour n'a pas répondu. Un jour passé se garde une heure (eqhPasse:{shop}) ; un jour à venir est toujours relu.
 */
function eqhPasse(int $shop, array $dates, string $auj): array
{
    $cle = 'eqhPasse:' . $shop; $g = setting($cle);
    $garde = is_array($g) && is_array($g['jours'] ?? null) && time() - (int) ($g['le'] ?? 0) <= EQH_GARDE ? $g['jours'] : [];
    $lire = []; $out = [];
    foreach ($dates as $d) { if ($d < $auj && is_array($garde[$d] ?? null)) { $out[$d] = $garde[$d]; } else { $lire[$d] = '/shops/' . $shop . '/schedule?date=' . $d; } }
    if ($lire === []) { return $out; }
    $abs = eqaJours($shop, array_keys($lire)); $neuf = false;
    foreach (eqpGetParallele($lire, 6) as $d => $r) {
        if (!is_array($r)) { $out[$d] = null; continue; }
        $hors = array_flip(array_column($abs[$d] ?? [], 'service')); $L = [];
        foreach (eqpServices($r, $shop, (string) $d) as $s) { if ($s['employe'] > 0 && !isset($hors[$s['id']])) { $L[] = [$s['employe'], eqpMinutes($s['de']), eqpMinutes($s['a'])]; } }
        $out[$d] = $L;
        if ($d < $auj) { $garde[$d] = $L; $neuf = true; }
    }
    if ($neuf) {
        try { Db::exec('INSERT INTO ceo_app_setting VALUES (?,?) ON DUPLICATE KEY UPDATE value = VALUES(value)', [$cle, json_encode(['le' => is_array($g) && count($garde) > 0 && time() - (int) ($g['le'] ?? 0) <= EQH_GARDE ? (int) $g['le'] : time(), 'jours' => $garde])]); }
        catch (Throwable $e) { /* sans garde : relu la prochaine fois */ }
    }
    return $out;
}

/**
 * Les conditions de chaque personne : employé → eqhConditions, plus `illisible`. L'app se lit seulement pour qui le magasin
 * n'a rien gardé. Une fiche qui ne se lit pas n'est pas « libre partout » : la personne n'est pas placée, et c'est dit. La
 * base qui ne répond pas : l'exception monte, rien ne se propose.
 */
function eqhEquipe(int $shop, array $ids): array
{
    $G = eqhGardees($shop); $out = [];
    foreach ($ids as $id) {
        $app = null; $illisible = !empty($G[$id]['illisible']);
        if (!isset($G[$id])) { try { $app = eqhApp(profilLire($id, true)); } catch (Throwable $e) { $illisible = true; } }
        $out[$id] = eqhConditions($G[$id]['conditions'] ?? null, $app) + ['illisible' => $illisible];
    }
    return $out;
}

/**
 * Qui est absent quels jours de la semaine : employé → [j => true]. Une absence a une ligne par service qu'elle touche :
 * posée avant que la semaine soit planifiée, elle n'en a aucune ici. C'est donc sa période qui compte, tous motifs.
 */
function eqhAbsences(int $shop, string $du): array
{
    ensureEquipeAbsences();
    $au = date('Y-m-d', strtotime($du . ' +6 days')); $out = [];
    foreach (Db::rows('SELECT DISTINCT employe_id, periode_du, periode_au FROM panel_equipe_absence WHERE shop_id = ? AND periode_du <= ? AND periode_au >= ?', [(string) $shop, $au, $du]) as $r) {
        for ($j = 0; $j < 7; $j++) { $d = date('Y-m-d', strtotime($du . ' +' . $j . ' days')); if ($d >= (string) $r['periode_du'] && $d <= (string) $r['periode_au']) { $out[(int) $r['employe_id']][$j] = true; } }
    }
    return $out;
}

/** Les jours fériés légaux d'une semaine : [{date, nom}]. Le magasin peut ouvrir : c'est lui qui le dit. */
function eqhFeries(array $jours): array
{
    $out = [];
    foreach ($jours as $d) {
        $a = (int) substr($d, 0, 4);
        // Pâques (Meeus, calendrier grégorien) : trois fériés en dépendent.
        $g = $a % 19; $s = intdiv($a, 100); $h = ($s - intdiv($s, 4) - intdiv(8 * $s + 13, 25) + 19 * $g + 15) % 30;
        $i = $h - intdiv($h, 28) * (1 - intdiv(29, $h + 1) * intdiv(21 - $g, 11)); $w = ($a + intdiv($a, 4) + $i + 2 - $s + intdiv($s, 4)) % 7; $l = $i - $w;
        $m = 3 + intdiv($l + 40, 44); $paques = sprintf('%04d-%02d-%02d', $a, $m, $l + 28 - 31 * intdiv($m, 4));
        $x = static fn (int $n): string => date('Y-m-d', strtotime($paques . ' +' . $n . ' days'));
        $nom = ['01-01' => 'Nouvel An', '05-01' => 'fête du Travail', '07-21' => 'fête nationale', '08-15' => 'Assomption', '11-01' => 'Toussaint', '11-11' => 'Armistice', '12-25' => 'Noël'][substr($d, 5)]
            ?? [$x(1) => 'lundi de Pâques', $x(39) => 'Ascension', $x(50) => 'lundi de Pentecôte'][$d] ?? null;
        if ($nom !== null) { $out[] = ['date' => $d, 'nom' => $nom]; }
    }
    return $out;
}

/** Les prénoms, ou le nom entier quand deux personnes ont le même prénom. @param array<int,string> $noms */
function eqhPrenoms(array $noms): array
{
    $p = array_map(static fn ($n) => explode(' ', $n)[0], $noms); $n = array_count_values($p);
    foreach ($p as $id => $x) { if ($n[$x] > 1) { $p[$id] = $noms[$id]; } }
    return $p;
}

/**
 * L'horaire proposé d'une semaine : `$absents`, les personnes que l'assistant marque absentes toute la semaine ;
 * `$fermes`, les jours où le magasin ne l'ouvre pas. Rien n'est écrit. Rend {du, services, trous, souhaits, fiches,
 * sansPoste, feries, conditions, motif} ; `motif` dit pourquoi il n'y a rien à proposer. `_plan` : le planning lu (pour
 * eqhResume), retiré par la route. Une lecture dont une règle dépend n'a pas répondu (le planning d'un jour, les absences,
 * les conditions) : {error}, jamais un horaire qui l'ignorerait.
 */
function eqhSemaine(int $shop, string $du, array $absents = [], ?string $auj = null, array $fermes = []): array
{
    $maint = eqpMaintenantBxl(); $auj ??= substr($maint, 0, 10);   // un autre jour : la démo seulement (panel/tools/videos/horaire_demo.php)
    $P = eqpPlanningDonnees($shop, $du, 7);
    if (isset($P['error'])) { return $P; }
    $jours = array_column($P['jours'], 'date');
    $moins = static fn (string $d, int $n) => date('Y-m-d', strtotime($d . ' -' . $n . ' days'));
    // L'habitude : les 4 mêmes jours d'avant, passés ; et les 4 semaines d'avant celle-ci (week-ends, fermetures, repos).
    $hab = []; $dates = [];
    foreach ($jours as $j => $d) { $x = $d; while (count($hab[$j] ?? []) < 4) { $x = $moins($x, 7); if ($x < $auj) { $hab[$j][] = $x; $dates[$x] = 1; } } }
    for ($i = 1; $i <= 28; $i++) { $dates[$moins($du, $i)] = 1; }
    $suivant = date('Y-m-d', strtotime($du . ' +7 days')); $dates[$suivant] = 1; $samedi = $jours[5];
    // Les autres week-ends du mois, avant et après : le maximum d'une fiche les compte tous.
    $weMois = [];
    for ($i = -28; $i <= 28; $i += 7) { $s = date('Y-m-d', strtotime($samedi . ' ' . ($i < 0 ? '' : '+') . $i . ' days')); if ($i !== 0 && substr($s, 0, 7) === substr($samedi, 0, 7)) { foreach ([$s, date('Y-m-d', strtotime($s . ' +1 day'))] as $d) { $weMois[$d] = $s; $dates[$d] = 1; } } }
    $passe = eqhPasse($shop, array_keys($dates), $auj);
    if ($jours[6] >= $auj) {
        // Ce dont une règle dépend (repos, jours, heures, week-ends) et ce qu'il y a à tenir : muet, on ne propose rien.
        $muets = array_column(array_filter($P['jours'], static fn ($J) => !$J['lu']), 'date');
        foreach ([$moins($du, 1), $suivant, ...array_keys($weMois)] as $d) { if (!is_array($passe[$d] ?? null)) { $muets[] = $d; } }
        foreach ($jours as $j => $d) { if ($d >= $auj && array_filter($hab[$j], static fn ($h) => is_array($passe[$h] ?? null)) === []) { array_push($muets, ...$hab[$j]); } }
        if ($muets !== []) { sort($muets); return eqpErreur(502, 'le planning du ' . eqhJourDit($muets[0]) . (count(array_unique($muets)) > 1 ? ' (et d’autres jours)' : '') . ' n’a pas répondu ; réessayez dans un moment', ['motif' => 'planning_muet']); }
        try { $periodes = eqhAbsences($shop, $du); } catch (Throwable $e) { return eqpErreur(502, 'les absences de l’équipe ne se lisent pas ; réessayez dans un moment', ['motif' => 'absences_muettes']); }
    }
    // Les sections de tous, partis compris : un boulanger parti la semaine passée laisse son créneau à tenir.
    $L = eqpLire($shop, ['emp', 'ws']); $secteurDe = []; $sections = [];
    if (!is_array($L['ws'] ?? null)) { return eqpErreur(502, 'les postes de TF Buddy n’ont pas répondu ; réessayez dans un moment', ['motif' => 'postes_muets']); }
    foreach ($L['ws'] as $w) { $secteurDe[(int) ($w['id'] ?? 0)] = (int) ($w['sector_id'] ?? 0) ?: null; }
    foreach ($L['emp'] ?? [] as $r) { $e = eqpPersonne($r); $sections[$e['id']] = eqhSections(array_map(static fn ($w) => $w + ['secteur' => $secteurDe[$w['id']] ?? null], $e['postes'])); }
    $gens = []; $taux = [];
    foreach ($P['employes'] as $e) {
        $sections[$e['id']] = eqhSections($e['postes']);
        if (!$e['actif']) { continue; }
        $gens[$e['id']] = $e;
        if ($e['taux'] > 0 && !$e['franchise']) { $taux[] = $e['taux']; }
    }
    $noms = eqhPrenoms(array_map(static fn ($e) => $e['nom'], $gens)); $moy = $taux !== [] ? array_sum($taux) / count($taux) : null;
    $sectNoms = ['c' => 'comptoir']; foreach ($P['secteurs'] as $s) { $sectNoms['s' . $s['id']] = mb_strtolower($s['nom']); }
    try { $cond = eqhEquipe($shop, array_keys($gens)); } catch (Throwable $e) { return eqpErreur(502, 'les conditions de l’équipe ne se lisent pas ; réessayez dans un moment', ['motif' => 'conditions_muettes']); }
    $ouv = (array) $P['ouvertures']; $absents = array_flip($absents);
    // Chacun : ce qu'il a déjà cette semaine, et d'où il vient.
    // Qui n'a ni comptoir ni production y est aussi, sans section : jamais placé, mais « jamais avec » compte ses services.
    $gens2 = []; $deja = array_fill(0, 7, []);
    foreach ($gens as $id => $e) {
        $we = []; $hWe = 0; $hF = 0; $veille = null; $lendemain = null;
        foreach ($passe as $d => $S) {
            foreach ($S ?? [] as [$emp, $de, $a]) {
                if ($emp !== $id) { continue; }
                if ($d === $suivant) { $lendemain = min($lendemain ?? 1440, $de); continue; }
                if ($d === $moins($du, 1)) { $veille = max($veille ?? -1440, $a - 1440); }
                if (isset($weMois[$d])) { $we[$weMois[$d]] = 1; }
                if ($d >= $du || $d < $moins($du, 28)) { continue; }
                $w = (int) date('N', strtotime($d));
                if ($w >= 6) { $hWe++; }
                if (($sections[$id][0] ?? '') === 'c' && isset($ouv[(string) $w]) && $a >= $ouv[(string) $w][1] - 30) { $hF++; }
            }
        }
        $gens2[$id] = ['sections' => $sections[$id], 'c' => $cond[$id], 'illisible' => $cond[$id]['illisible'], 'absent' => isset($absents[$id]), 'absences' => $periodes[$id] ?? [], 'deja' => [], 'we' => count($we), 'hWe' => $hWe, 'hF' => $hF, 'veille' => $veille, 'lendemain' => $lendemain];
    }
    foreach ($P['jours'] as $j => $J) {
        $hors = [];
        foreach ($J['absences'] as $a) { $hors[$a['service']] = 1; if (isset($gens2[$a['employe']])) { $gens2[$a['employe']]['absences'][$j] = true; } }
        foreach ($J['services'] as $s) {
            $id = $s['employe'];
            if (isset($hors[$s['id']]) || isset($absents[$id])) { continue; }
            $x = [$j, eqpMinutes($s['de']), eqpMinutes($s['a']), $sections[$id][0] ?? ''];
            $deja[$j][] = [$x[3], $x[1], $x[2]];
            if (isset($gens2[$id])) { $gens2[$id]['deja'][] = $x; }
        }
    }
    // Les créneaux de chaque jour à venir, au budget de son CA (le chiffre de l'assistant : N-1 × coefficient, sinon le mois).
    $n1 = []; $coef = 1.0;
    try { $N = eqcGarde($shop, $du); $coef = (float) ($N['coef']['valeur'] ?? 1); foreach ($N['jours'] as $x) { $n1[$x['date']] = $x['caN1']; } } catch (Throwable $e) { /* sans N-1 : le budget du mois */ }
    $C = []; $sansHeures = $ouv === []; $habitudes = false;
    foreach ($P['jours'] as $j => &$J) {
        $d = $J['date'];
        if (!($J['ca'] > 0) && ($n1[$d] ?? null) !== null) { $J['objectif'] = round($n1[$d] * $coef, 2); }
        if ($d < $auj || in_array($d, $fermes, true)) { continue; }
        $S = [];
        foreach ($hab[$j] as $h) { if (is_array($passe[$h] ?? null)) { $S[] = array_values(array_filter(array_map(static fn ($s) => [$sections[$s[0]][0] ?? '', $s[1], $s[2]], $passe[$h]), static fn ($s) => $s[0] !== '')); } }
        $H = eqhHabitude($S); $habitudes = $habitudes || $H !== [];
        $o = $ouv[(string) ($j + 1)] ?? null; $tk = [];
        if ($o !== null) { foreach ((array) (eqpTempsMorts($shop, $d)['habitude']['ticketsHeure'] ?? []) as $h => $t) { $tk[(int) substr((string) $h, 1)] = (float) $t; } }
        $ca = $J['ca'] > 0 ? $J['ca'] : $J['objectif'];
        array_push($C, ...eqhCreneauxJour(['j' => $j, 'date' => $d, 'ouverture' => $o, 'sansHeures' => $sansHeures, 'habitude' => $H, 'tickets' => $tk,
            'budgetH' => $ca > 0 && $moy !== null ? $P['budget']['cible'] / 100 * $ca / $moy : null, 'deja' => $deja[$j], 'duree' => [$P['durees']['min'], $P['durees']['max']],
            'debut' => $d === substr($maint, 0, 10) ? eqpMinutes(substr($maint, 11, 5)) : 0]));
    }
    unset($J);
    $R = eqhPlacer($gens2, $C);
    $out = ['shop' => $shop, 'du' => $du, 'services' => [], 'trous' => [], 'souhaits' => []];
    $pris = [];
    foreach ($gens2 as $id => $p) { foreach ($p['deja'] as $x) { $pris[$id][$x[0]] = 1; } }
    foreach ($C as $i => $c) { if ($R['X'][$i] !== 0) { $pris[$R['X'][$i]][$c['j']] = 1; } }
    foreach ($C as $i => $c) {
        $l = ['cle' => $c['date'] . '-' . $c['section'] . '-' . $c['de'] . ($c['role'] === 'renfort' ? 'r' : ''), 'date' => $c['date'], 'de' => eqpHeureTxt($c['de']), 'a' => eqpHeureTxt($c['a']),
            'section' => $c['section'], 'sectionNom' => $sectNoms[$c['section']] ?? 'production', 'role' => $c['role']];
        // Deux créneaux de la même section au même moment : chacun sa clé.
        $n = count(array_filter([...$out['services'], ...$out['trous']], static fn ($x) => explode('#', $x['cle'])[0] === $l['cle'])); if ($n > 0) { $l['cle'] .= '#' . $n; }
        if (($id = $R['X'][$i]) !== 0) {
            $out['services'][] = $l + ['employe' => $id];
            if (isset($R['forces'][$i])) { $out['souhaits'][] = ['employe' => $id, 'nom' => $noms[$id], 'date' => $c['date'], 'quand' => EQH_JOURS_NOMS[$c['j']] . ' ' . ($c['de'] < EQH_MIDI ? 'matin' : 'après-midi'), 'dit' => $R['forces'][$i] ? 'Personne d’autre n’est libre à ce poste.' : 'Les heures minimum de chacun passent avant.']; }
            continue;
        }
        $raisons = []; $choix = [];
        foreach ($R['motifs'][$i] as $id => $m) {
            $raisons[] = [$noms[$id], $m[0] ?? '?', isset($m[1]) ? $noms[$m[1]] ?? '' : null];
            if (($m[0] ?? '') !== 'absent' && $sections[$id] !== [] && !isset($pris[$id][$c['j']])) { $choix[] = ['id' => $id, 'nom' => $gens[$id]['nom'], 'dit' => $m === null ? '' : trim(substr(eqhDit($m[0], ['§'], isset($m[1]) ? $noms[$m[1]] ?? '' : null), 2), ' :'), 'poste' => ($m[0] ?? '') !== 'poste']; }
        }
        usort($choix, static fn ($a, $b) => [$b['poste'], $a['nom']] <=> [$a['poste'], $b['nom']]);
        $out['trous'][] = $l + ['pourquoi' => eqhPourquoi($raisons), 'choix' => $choix];
    }
    $avec = array_filter($gens, static fn ($id) => $sections[$id] !== [], ARRAY_FILTER_USE_KEY); $nomme = static fn (callable $f) => array_values(array_map(static fn ($id) => $noms[$id], array_filter(array_keys($avec), $f)));
    $out['fiches'] = ['total' => count($avec), 'vides' => $nomme(static fn ($id) => !$cond[$id]['remplie'] && !$cond[$id]['illisible']), 'illisibles' => $nomme(static fn ($id) => $cond[$id]['illisible'])];
    $out['sansPoste'] = array_values(array_map(static fn ($id) => $noms[$id], array_keys(array_diff_key($gens, $avec))));
    $out['feries'] = array_values(array_filter(eqhFeries($jours), static fn ($f) => $f['date'] >= $auj));
    $out['conditions'] = (object) array_map(static fn ($p) => ['hMin' => $p['c']['hMin'], 'hMax' => $p['c']['hMax'], 'seul' => $p['c']['seul'] === true, 'ouvrir' => $p['c']['ouvrir'] !== false, 'fermer' => $p['c']['fermer'] !== false, 'section' => $p['sections'][0] ?? ''], $gens2);
    $out['motif'] = $C !== [] ? null : ($jours[6] < $auj ? 'cette semaine est passée' : (array_filter($deja) !== [] ? 'tout est déjà tenu' : ($sansHeures && !$habitudes ? 'ni heures d’ouverture ni planning connus : il faut des ventes ou un planning des semaines passées' : ($fermes !== [] ? 'le magasin est fermé les jours qui restent' : 'rien à tenir cette semaine'))));
    return $out + ['_plan' => $P];
}

/**
 * L'horaire en quelques chiffres (pur), pour le Spécialiste R.H. : ce que l'assistant de la semaine montre, sans aucune
 * condition de personne en dehors des raisons d'un créneau vide.
 */
function eqhResume(array $R, array $P): array
{
    $taux = []; foreach ($P['employes'] as $e) { $taux[$e['id']] = $e['franchise'] ? 0.0 : (float) $e['taux']; }
    $h = 0.0; $deja = 0; $cout = 0.0; $ca = 0.0; $gens = []; $hCa = 0.0; $hPCa = 0.0; $coutCa = 0.0;
    foreach ($P['jours'] as $J) {
        $base = $J['ca'] > 0 ? $J['ca'] : $J['objectif']; $ca += (float) $base;
        $hors = array_flip(array_column($J['absences'], 'service'));
        foreach ([...array_filter($J['services'], static fn ($s) => !isset($hors[$s['id']])), ...array_filter($R['services'], static fn ($s) => $s['date'] === $J['date'])] as $s) {
            $x = (eqpMinutes($s['a']) - eqpMinutes($s['de'])) / 60; $t = $taux[$s['employe']] ?? 0.0;
            $deja += isset($s['id']) ? 1 : 0; $h += $x; $cout += $x * $t; $gens[$s['employe']] = 1;
            if ($base > 0) { $hCa += $x; $coutCa += $x * $t; if ($t > 0) { $hPCa += $x; } }
        }
    }
    $moy = $hPCa > 0 ? $coutCa / $hPCa : null;
    $demi = static fn (float $x): float => round($x * 2) / 2;   // à la demi-heure, comme l'assistant de la semaine
    $b = static fn (float $p) => $ca > 0 && $moy ? $demi($hCa - $hPCa + $p / 100 * $ca / $moy) : null;
    return ['du' => $R['du'], 'au' => date('Y-m-d', strtotime($R['du'] . ' +6 days')), 'services' => count($R['services']), 'deja' => $deja, 'personnes' => count($gens), 'heures' => $demi($h),
        'budget' => $b($P['budget']['cible']) !== null ? [$b($P['budget']['cible']), $b($P['budget']['rouge'])] : null, 'cout' => round($cout, 2), 'ca' => round($ca, 2),
        'pct' => $ca > 0 && $coutCa > 0 ? round($coutCa / $ca * 100, 1) : null, 'cible' => $P['budget']['cible'], 'rouge' => $P['budget']['rouge'],
        'trous' => array_map(static fn ($t) => ['date' => $t['date'], 'de' => $t['de'], 'a' => $t['a'], 'section' => $t['sectionNom'], 'renfort' => $t['role'] === 'renfort', 'pourquoi' => $t['pourquoi']], $R['trous']),
        'souhaits' => array_map(static fn ($s) => ['nom' => $s['nom'], 'quand' => $s['quand'], 'dit' => $s['dit']], $R['souhaits']), 'fichesVides' => count($R['fiches']['vides']), 'fichesIllisibles' => count($R['fiches']['illisibles']), 'feries' => $R['feries'], 'motif' => $R['motif']];
}

/** Une date dite : « 30 novembre » (l'année quand elle n'est pas celle d'aujourd'hui). */
function eqhJourDit(string $d, bool $mois = true): string
{
    $t = strtotime($d);
    return ((int) date('j', $t) === 1 ? '1er' : date('j', $t)) . ($mois ? ' ' . ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'][(int) date('n', $t) - 1] : '');
}

/** « 30 novembre au 6 décembre », « 7 au 13 décembre ». */
function eqhSemaineDite(string $du): string
{
    $au = date('Y-m-d', strtotime($du . ' +6 days'));
    return eqhJourDit($du, substr($du, 0, 7) !== substr($au, 0, 7)) . ' au ' . eqhJourDit($au);
}

/** La semaine que le modèle a comprise, ramenée à son lundi ; illisible, passée ou trop loin : la semaine prochaine. */
function eqhSemaineVoulue(string $dit, string $auj): string
{
    $lundi = static fn (string $d): string => date('Y-m-d', strtotime($d . ' -' . ((int) date('N', strtotime($d)) - 1) . ' days'));
    $dit = trim($dit); $t = preg_match('/^\d{4}-\d{2}-\d{2}\z/', $dit) ? strtotime($dit) : false;
    if ($t !== false && date('Y-m-d', $t) === $dit) {
        $l = $lundi($dit);
        if ($l >= $lundi($auj) && strtotime($l) - strtotime($auj) <= 120 * 86400) { return $l; }
    }
    return date('Y-m-d', strtotime($lundi($auj) . ' +7 days'));
}

/** Ce que dit le Spécialiste R.H. de l'horaire calculé (pur) : des heures et des créneaux, aucun nom ni aucune condition. */
function eqhPhrase(array $S): string
{
    $n = static fn (float $x): string => str_replace('.', ',', (string) round($x, 1));
    $t = 'L’horaire du ' . eqhSemaineDite($S['du']) . ' est prêt : ' . $n($S['heures']) . ' h' . ($S['budget'] !== null ? ' pour un budget de ' . $n($S['budget'][0]) . ' à ' . $n($S['budget'][1]) . ' h' : '') . '.';
    $k = count($S['trous']);
    $ou = static fn (array $x): string => EQH_JOURS_NOMS[(int) date('N', strtotime($x['date'])) - 1] . ' ' . (eqpMinutes($x['de']) < EQH_MIDI ? 'matin' : 'après-midi') . (mb_strtolower($x['section']) === 'comptoir' ? ' au ' : ' en ') . mb_strtolower($x['section']);
    if ($k === 1) { $t .= ' Il reste un trou, ' . $ou($S['trous'][0]) . '.'; }
    elseif ($k > 1) { $t .= ' Il reste ' . $k . ' trous' . ($k <= 3 ? ' : ' . implode(', ', array_map($ou, $S['trous'])) : '') . '.'; }
    foreach ($S['feries'] ?? [] as $f) { $t .= ' ' . ucfirst(EQH_JOURS_NOMS[(int) date('N', strtotime($f['date'])) - 1]) . ' ' . eqhJourDit($f['date']) . ' est férié : si le magasin ferme, dites-le dans l’horaire proposé.'; }
    if (($k = $S['fichesIllisibles'] ?? 0) > 0) { $t .= $k === 1 ? ' La fiche d’une personne ne se lit pas : elle n’est pas placée.' : ' Les fiches de ' . $k . ' personnes ne se lisent pas : elles ne sont pas placées.'; }
    return $t . ($S['fichesVides'] > 0 ? ' ' . ($S['fichesVides'] === 1 ? 'Une personne n’a' : $S['fichesVides'] . ' personnes n’ont') . ' encore aucune condition sur leur fiche.' : '');
}

/**
 * « Propose-moi l'horaire » au Spécialiste R.H. de l'Assistant IA (29/12/2026) : le même calcul que l'assistant de la
 * semaine. Rend la réponse réécrite par le serveur (gardée et dite) et l'horaire en chiffres pour l'écran seul ; null :
 * un autre agent, ou une autre question. Rien n'est écrit au planning.
 */
function eqhAssistant(array $reponse, array $agent, int $sid, ?string $auj = null): ?array
{
    if (($agent['id'] ?? '') !== 'recruteur' || !is_array($reponse['horaire'] ?? null) || ($reponse['horaire']['demande'] ?? '') !== 'oui') { return null; }
    $auj ??= date('Y-m-d'); $du = eqhSemaineVoulue((string) ($reponse['horaire']['semaine'] ?? ''), $auj);
    // Rien de ce que le modèle a écrit ne reste : ni chiffre, ni service, ni priorité.
    $dire = static fn (string $resume, ?array $h = null): array => ['horaire' => $h, 'reponse' => ['titre' => 'L’horaire du ' . eqhSemaineDite($du), 'resume' => $resume, 'chiffres' => [], 'points' => [],
        'priorites' => [], 'conclusion' => '', 'suites' => [], 'visuels' => [], 'sources' => [], 'sansReponse' => false] + $reponse];
    if (profilEquipeRefus((string) $sid) !== null) { return $dire('Je ne montre l’horaire de l’équipe qu’à une session de ce magasin ou du siège.'); }
    if (!(eqpOptions($sid)['proposition'] ?? false)) { return $dire('Proposer un horaire est éteint dans votre magasin. Allumez « Proposer un horaire » dans Mon équipe › Options, remplissez l’onglet Horaire des fiches, puis redemandez-le-moi.'); }
    if (!class_exists('PanelApi') || !PanelApi::configured()) { return $dire('Je ne peux pas calculer l’horaire : le planning ne se lit pas pour l’instant.'); }
    try { $R = eqhSemaine($sid, $du, [], $auj); } catch (Throwable $e) { return $dire('Je n’ai pas pu calculer l’horaire : le planning n’a pas répondu. Réessayez dans un moment.'); }
    // La question a sa réponse : le code du refus (eqpErreur) n'est pas celui de l'assistant.
    if (isset($R['error'])) { http_response_code(200); return $dire('Je n’ai pas pu calculer l’horaire : ' . $R['error'] . '.'); }
    if ($R['motif'] !== null) { return $dire('Rien à proposer pour la semaine du ' . eqhSemaineDite($du) . ' : ' . $R['motif'] . '.'); }
    $S = eqhResume($R, $R['_plan']);
    return $dire(eqhPhrase($S), $S);
}

/* ── Les routes ────────────────────────────────────────────────────────────────────────────────────────────────── */

/** Le lundi demandé, d'un mois avant à quatre mois après aujourd'hui ; null sinon (comme semaine/creer). */
function eqhLundi(string $du): ?string
{
    $t = preg_match('/^\d{4}-\d{2}-\d{2}\z/', $du) ? strtotime($du) : false;
    if ($t === false || date('Y-m-d', $t) !== $du || (int) date('N', $t) !== 1) { return null; }
    $e = ($t - strtotime(date('Y-m-d'))) / 86400;
    return $e < -31 || $e > 120 ? null : $du;
}

/** GET /dashboard/equipe/semaine/proposer */
function ep_equipe_proposer(): array
{
    $shop = eqpShop(); $du = eqhLundi((string) ($_GET['du'] ?? ''));
    if ($du === null) { return eqpErreur(422, 'du : le lundi de la semaine, AAAA-MM-JJ, d’un mois avant à quatre mois après aujourd’hui'); }
    $a = (string) ($_GET['absents'] ?? '');
    if ($a !== '' && !preg_match('/^\d{1,9}(,\d{1,9}){0,99}\z/', $a)) { return eqpErreur(422, 'absents : des identifiants'); }
    if (!class_exists('PanelApi') || !PanelApi::configured()) { return eqpErreur(503, 'compte du panel non configuré'); }
    $f = (string) ($_GET['fermes'] ?? ''); $fermes = $f === '' ? [] : explode(',', $f);
    if (array_diff($fermes, array_map(static fn ($i) => date('Y-m-d', strtotime($du . ' +' . $i . ' days')), range(0, 6))) !== []) { return eqpErreur(422, 'fermes : des jours de la semaine, AAAA-MM-JJ'); }
    $R = eqhSemaine($shop, $du, $a === '' ? [] : array_map('intval', explode(',', $a)), null, $fermes);
    unset($R['_plan']);
    return $R;
}

/** GET et POST /dashboard/equipe/personne/horaire */
function ep_equipe_horaire(?array $b = null): array
{
    $shop = eqpShop($b); $id = eqfId($b);
    if ($id <= 0) { return eqpErreur(400, 'magasin et personne attendus'); }
    if (!class_exists('PanelApi') || !PanelApi::configured()) { return eqpErreur(503, 'compte du panel non configuré'); }
    $L = eqpLire($shop, ['emp'])['emp'];
    if ($L === null) { return eqpErreur(502, 'le panel n’a pas rendu l’équipe du magasin'); }
    $equipe = [];
    foreach ($L as $x) { if ((int) ($x['id_shop'] ?? 0) === $shop) { $e = eqpPersonne($x); $equipe[$e['id']] = $e; } }
    $moi = $equipe[$id] ?? null;
    if ($moi === null) { return eqpErreur(404, 'cette personne n’est pas de l’équipe du magasin', ['motif' => 'employe_inconnu']); }
    $appIllisible = false;
    try { $app = eqhApp(profilLire($id, true)); } catch (Throwable $e) { $app = null; $appIllisible = true; }
    if ($b !== null) {
        [$c, $refus] = eqhLireConditions($b['conditions'] ?? null, $id, array_keys($equipe));
        if ($refus !== null) { return eqpErreur(422, $refus, ['motif' => 'condition_invalide']); }
        // Ce que l'écran a montré de l'app, pas ce qu'elle dit maintenant : un changement fait entre-temps reste signalé.
        $vu = $app;
        if (array_key_exists('app', $b)) {
            $vu = $b['app'];
            if ($vu !== null && (!is_array($vu) || !preg_match('/^[OJ]{7}\z/', is_string($vu['mat'] ?? null) ? $vu['mat'] : '') || !preg_match('/^[OJ]{7}\z/', is_string($vu['am'] ?? null) ? $vu['am'] : ''))) { return eqpErreur(422, 'app : les disponibilités montrées', ['motif' => 'condition_invalide']); }
            $vu = $vu === null ? null : ['mat' => $vu['mat'], 'am' => $vu['am']];
        }
        try {
            ensureEquipeSouhait();
            Db::exec('INSERT INTO panel_equipe_souhait (shop_id, employe_id, donnees, maj_le, maj_par) VALUES (?, ?, ?, NOW(), ?) ON DUPLICATE KEY UPDATE donnees = VALUES(donnees), maj_le = NOW(), maj_par = VALUES(maj_par)',
                [(string) $shop, $id, profilChiffrer((string) json_encode(['conditions' => $c, 'app' => $vu], JSON_UNESCAPED_UNICODE)), eqpQui()]);
        } catch (Throwable $e) { return eqpErreur(500, 'les conditions n’ont pas été gardées'); }
        // Le journal dit qui, jamais quoi : une condition est une donnée personnelle.
        try { journalAdd('Magasin ' . $shop, 'Équipe', null, 'Conditions d’horaire ' . (preg_match('/^[aeiouyhàâéèêëîïôûü]/iu', $moi['nom']) ? 'd’' : 'de ') . $moi['nom'] . ' modifiées'); } catch (Throwable $e) { /* le journal ne bloque pas */ }
    }
    try { $g = eqhGardees($shop, $id)[$id] ?? null; } catch (Throwable $e) { return eqpErreur(500, 'les conditions ne se lisent pas'); }
    $illisible = !empty($g['illisible']); if ($illisible) { $g = null; }
    $c = eqhConditions($g['conditions'] ?? null, $app); $remplie = $c['remplie']; unset($c['remplie']);
    return ['id' => $id, 'conditions' => $c, 'remplie' => $remplie, 'gardee' => $g !== null, 'illisible' => $illisible, 'appIllisible' => $appIllisible, 'app' => $app, 'appChange' => $g !== null ? eqhAppChange($g['app'] ?? ['mat' => 'JJJJJJJ', 'am' => 'JJJJJJJ'], $app) : [], 'maj' => $g['maj'] ?? null,
        'equipe' => array_values(array_map(static fn ($e) => ['id' => $e['id'], 'nom' => $e['nom']], array_filter($equipe, static fn ($e) => $e['actif'] && $e['id'] !== $id)))];
}

/** Ses routes, appelées par eqpRoute après le contrôle de l'option ; null : pas une route d'ici. */
function eqhRoute(string $method, string $path): ?array
{
    $post = $method === 'POST' && $path === '/dashboard/equipe/personne/horaire';
    $get = $method === 'GET' && in_array($path, ['/dashboard/equipe/personne/horaire', '/dashboard/equipe/semaine/proposer'], true);
    if (!$post && !$get) { return null; }
    $b = $post ? body() : null; $shop = eqpShop($b);
    if ($shop <= 0) { return eqpErreur(400, 'shop manquant'); }
    // Des données personnelles : une session du magasin ou du siège, comme les fiches de l'app (profil_employe.php).
    if (($r = profilEquipeRefus((string) $shop)) !== null) {
        // L'écran montre `error` : une phrase, pas le code du refus.
        return eqpErreur($r[0], $r[0] === 401 ? 'connectez-vous d’abord avec le téléphone et le PIN du magasin (page Connexion), ou avec le siège' : 'votre session est celle d’un autre magasin', ['motif' => $r[1]['error'] ?? 'acces']);
    }
    return $path === '/dashboard/equipe/semaine/proposer' ? ep_equipe_proposer() : ep_equipe_horaire($b);
}
