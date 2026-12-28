<?php
declare(strict_types=1);

/**
 * La caméra du comptoir : le calcul (28/12/2026, docs/superpowers/specs/2026-12-28-camera-comptoir-recuisson-design.md).
 * Sans base, sans réseau, sans horloge : tout arrive en paramètre, tout est testé (panel/bin/tests_comptoir_camera.php).
 *
 * Trois questions, dans l'ordre :
 *   camRetenu     cette lecture de photo compte-t-elle ?
 *   camRapproche  le nombre vu colle-t-il aux ventes (réassort, fournée arrivée, écart à recompter) ?
 *   camBesoin     faut-il remettre au four, combien, et pour quand ?
 * Les heures sont décimales (10,25 = 10 h 15), comme dans panel/src/production_flux.php.
 */

/** Les seuils, réglables par le siège (réglage `camReglages`). */
const CAM_REGLES = [
    'ecartPieces'   => 5,    // un écart se signale au-delà de ce nombre de pièces…
    'ecartPct'      => 25,   // … et de ce pourcentage de l'attendu
    'ecartLectures' => 3,    // … sur autant de comptages de suite (les tickets ont jusqu'à dix minutes de retard)
    'recompteMin'   => 30,   // sans recomptage après ce délai, le nombre de la caméra devient le départ
    'manqueLectures' => 2,   // un manque se dit après autant de comptages de suite
    'marge'         => 15,   // minutes ajoutées à l'avance du four pour prévenir
    'grace'         => 20,   // une fournée annoncée et pas vue est oubliée après ce retard
    'rappel'        => 20,   // un seul rappel, après ce délai
    'silence'       => 60,   // « Pas nécessaire » fait taire le produit pendant ce temps
    'perime'        => 15,   // un comptage plus vieux n'est plus montré comme actuel
    'sansPhoto'     => 30,   // sans photo depuis ce délai, le siège le voit
    'lecturesJour'  => 200,  // appels à l'IA par bac et par jour, au plus
];

/** Les règles en vigueur : celles du réglage, bornées, sinon les valeurs ci-dessus. */
function camRegles(mixed $r): array
{
    $o = CAM_REGLES;
    if (is_array($r)) { foreach ($o as $k => $d) { if (isset($r[$k]) && is_numeric($r[$k])) { $o[$k] = max(1, min(1000, (int) $r[$k])); } } }
    return $o;
}

/** La lecture d'une photo compte-t-elle ? [oui, raison du refus]. Un bac vide compte : c'est un zéro. */
function camRetenu(array $l): array
{
    if (empty($l['lisible'])) { return [false, 'illisible']; }
    if (!empty($l['bac_cache'])) { return [false, 'cache']; }
    if (!isset($l['quantite']) || !is_int($l['quantite']) || $l['quantite'] < 0 || $l['quantite'] > 500) { return [false, 'nombre']; }
    if (!in_array($l['confiance'] ?? '', ['haute', 'moyenne'], true)) { return [false, 'confiance']; }
    return [true, ''];
}

/** L'état d'un bac au début d'une journée. */
function camEtatNeuf(string $jour): array
{
    return ['jour' => $jour, 'depart' => null, 'dernier' => null, 'reserve' => 0, 'ecart' => 0, 'hausse' => 0, 'recompte' => null,
        'manque' => 0, 'silence' => null, 'visuel' => ['raison' => '', 'n' => 0, 'dit' => ''], 'besoin' => null];
}

/** L'état lu en base, remis à neuf quand le jour change. */
function camEtatDuJour(mixed $e, string $jour): array
{
    $neuf = camEtatNeuf($jour);
    return is_array($e) && ($e['jour'] ?? '') === $jour ? array_merge($neuf, array_intersect_key($e, $neuf)) : $neuf;
}

/** Ce qui devrait rester au comptoir depuis le dernier départ ; null sans départ. */
function camAttendu(array $e, float $vendu, float $jete): ?float
{
    if ($e['depart'] === null) { return null; }
    $d = $e['depart'];
    return round(max(0.0, $d['q'] - max(0.0, $vendu - $d['v']) - max(0.0, $jete - $d['j'])), 1);
}

/**
 * Un comptage retenu face aux ventes. Rend [état, faits] ; les faits :
 *   ['sorte' => 'reserve', 'q']   des pièces sont passées de la réserve au comptoir
 *   ['sorte' => 'fournee', 'q']   une fournée est arrivée
 *   ['sorte' => 'recompte']       l'écart dure : on demande un recomptage
 *   ['sorte' => 'recompte_fin']   l'écart s'est résorbé, ou la demande est restée sans réponse
 *
 * Le départ ne bouge que sur une arrivée, un recomptage à la main ou une demande restée sans réponse. S'il suivait chaque
 * photo, un écart ne se verrait qu'une fois, et un ticket en retard passerait ensuite pour une fournée.
 */
function camRapproche(array $e, int $compte, float $t, float $vendu, float $jete, array $R): array
{
    $faits = [];
    $depart = static fn (): array => ['t' => $t, 'q' => $compte, 'v' => $vendu, 'j' => $jete];
    if ($e['depart'] === null) {
        $e['depart'] = $depart(); $e['dernier'] = ['t' => $t, 'q' => $compte];
        return [$e, $faits];
    }
    $avant = (int) $e['dernier']['q'];
    $saut = $compte - $avant;
    $arrive = false;
    // Une arrivée se voit d'une photo à la suivante : c'est un saut du nombre, pas un écart avec les ventes.
    if ($saut >= max(3, (int) ceil($avant * 0.15))) {
        $arrive = true;
        $deReserve = min((int) $e['reserve'], $saut);
        if ($deReserve > 0) { $e['reserve'] -= $deReserve; $faits[] = ['sorte' => 'reserve', 'q' => $deReserve]; }
        if ($saut - $deReserve >= 3) { $faits[] = ['sorte' => 'fournee', 'q' => $saut - $deReserve]; }
        $e['depart'] = $depart(); $e['ecart'] = 0; $e['hausse'] = 0;
    }
    $e['dernier'] = ['t' => $t, 'q' => $compte];
    if ($arrive) {
        if ($e['recompte'] !== null) { $e['recompte'] = null; $faits[] = ['sorte' => 'recompte_fin']; }
        return [$e, $faits];
    }
    $attendu = (float) camAttendu($e, $vendu, $jete);
    $ecart = $compte - $attendu;
    $seuil = max((float) $R['ecartPieces'], $attendu * $R['ecartPct'] / 100);
    $e['ecart'] = -$ecart > $seuil ? $e['ecart'] + 1 : 0;
    // Plus de pièces qu'attendu sans saut (petits ajouts successifs) : le départ suit, sans rien demander.
    $e['hausse'] = $ecart > $seuil ? $e['hausse'] + 1 : 0;
    if ($e['hausse'] >= $R['ecartLectures']) { $e['depart'] = $depart(); $e['hausse'] = 0; }
    if ($e['recompte'] !== null) {
        if ($e['ecart'] === 0) { $e['recompte'] = null; $faits[] = ['sorte' => 'recompte_fin']; }
        elseif (($t - $e['recompte']) * 60 >= $R['recompteMin'] - 0.01) {
            $e['recompte'] = null; $e['depart'] = $depart(); $e['ecart'] = 0; $faits[] = ['sorte' => 'recompte_fin'];
        }
    } elseif ($e['ecart'] >= $R['ecartLectures']) {
        $e['recompte'] = $t; $faits[] = ['sorte' => 'recompte'];
    }
    return [$e, $faits];
}

/** Un nombre compté à la main au comptoir : le nouveau départ, l'écart est clos. */
function camRecompte(array $e, int $nombre, float $t, float $vendu, float $jete): array
{
    $e['depart'] = ['t' => $t, 'q' => $nombre, 'v' => $vendu, 'j' => $jete];
    $e['dernier'] = ['t' => $t, 'q' => $nombre];
    $e['ecart'] = 0; $e['hausse'] = 0; $e['recompte'] = null;
    return $e;
}

/** Les ventes prévues entre deux heures (l'heure entamée au prorata). */
function camPrevu(array $h, float $a, float $b): float
{
    $s = 0.0;
    foreach ($h as $hh => $q) { $x = max($a, (float) $hh); $y = min($b, (float) $hh + 1); if ($y > $x) { $s += (float) $q * ($y - $x); } }
    return $s;
}

/**
 * Faut-il remettre au four ?
 *   $stock     pièces en magasin (comptoir + réserve)
 *   $h         prévision du jour, heure => pièces
 *   $annonces  fournées annoncées pas encore vues : [['t' => heure prévue, 'q' => pièces], …]
 *   $p         ['avance' => minutes de four, 'smin' => stock minimum, 'limite' => dernière recuisson | null,
 *               'plaque' => pièces par plaque | null, 'cuissons' => heures d'ouverture des périodes du jour]
 * Rend ['manque' => heure du manque | null, 'enfourner' => pièces, 'plaques' => n | null, 'pour' => heure couverte,
 *       'du' => il est temps, 'tard' => l'heure de la dernière recuisson est passée].
 *
 * Les cuissons du plan ne comptent PAS comme du stock à venir : personne ne les confirme, et le plan est justement ce que la
 * caméra corrige. Elles disent seulement jusqu'où une fournée doit tenir. Seule une fournée annoncée compte.
 */
function camBesoin(float $stock, array $h, array $annonces, float $t, array $p, array $R): array
{
    $h = array_filter(array_map('floatval', $h), static fn ($q) => $q > 0.05);
    $rien = ['manque' => null, 'enfourner' => 0, 'plaques' => null, 'pour' => null, 'du' => false, 'tard' => false];
    if ($h === []) { return $rien; }
    $fin = (float) max(array_keys($h)) + 1;
    if ($t >= $fin) { return $rien; }
    $limite = $p['limite'] ?? null;
    $seuil = static fn (float $x): float => max(0.5, $limite === null || $x <= $limite ? (float) ($p['smin'] ?? 0) : 0.0);
    $a = static function (float $x) use ($stock, $h, $annonces, $t): float {
        $s = $stock - camPrevu($h, $t, $x);
        foreach ($annonces as $f) { if ((float) $f['t'] <= $x + 1e-6) { $s += (float) $f['q']; } }
        return $s;
    };
    $manque = null;
    for ($i = 0, $n = (int) floor(($fin - $t) * 12 + 1e-6); $i < $n; $i++) {
        $x = $t + $i / 12;
        if ($a($x) < $seuil($x)) { $manque = $x; break; }
    }
    if ($manque === null) { return $rien; }
    $pret = $t + (float) $p['avance'] / 60;
    $rien['manque'] = round($manque, 3);
    if ($limite !== null && $t > $limite) { return ['tard' => true] + $rien; }
    if ($pret >= $fin) { return $rien; }
    // La fournée tient jusqu'à la cuisson suivante du plan, sinon jusqu'à la dernière heure de vente.
    $pour = $fin;
    foreach ((array) ($p['cuissons'] ?? []) as $c) { if ((float) $c > $pret + 0.25 && (float) $c < $pour) { $pour = (float) $c; } }
    // Des clients repartis les mains vides ne reviennent pas : un stock négatif à la sortie du four vaut zéro.
    $q = camPrevu($h, $pret, $pour) + ($pour < $fin ? $seuil($pour) : 0.0) - max(0.0, $a($pret));
    foreach ($annonces as $f) { if ((float) $f['t'] > $pret && (float) $f['t'] <= $pour) { $q -= (float) $f['q']; } }
    $pieces = (int) ceil($q - 1e-6);
    if ($pieces <= 0) { return $rien; }
    $plaque = (int) ($p['plaque'] ?? 0);
    $plaques = $plaque > 0 ? (int) ceil($pieces / $plaque) : null;
    return ['manque' => round($manque, 3), 'enfourner' => $plaques !== null ? $plaques * $plaque : $pieces, 'plaques' => $plaques, 'pour' => round($pour, 3),
        'du' => ($manque - $t) * 60 <= (float) $p['avance'] + $R['marge'] + 0.01, 'tard' => false];
}

/** Après un comptage retenu : l'alerte de recuisson doit-elle partir ? [état, partir, fermer]. */
function camDecideAlerte(array $e, array $besoin, float $t, bool $ouverte, array $R): array
{
    $e['besoin'] = $besoin;
    $e['manque'] = $besoin['du'] ? $e['manque'] + 1 : 0;
    if ($e['silence'] !== null && $t >= $e['silence']) { $e['silence'] = null; }
    if ($besoin['manque'] === null || $besoin['enfourner'] === 0) { return [$e, false, $ouverte]; }
    if ($ouverte || $e['silence'] !== null || $e['recompte'] !== null) { return [$e, false, false]; }
    return [$e, $e['manque'] >= $R['manqueLectures'], false];
}

/** Le visuel « à revoir » se dit après deux lectures de suite de la même raison, une fois par fournée. [état, partir]. */
function camDecideVisuel(array $e, string $visuel, string $raison): array
{
    $v = $e['visuel'];
    if ($visuel !== 'a_revoir') { $e['visuel'] = ['raison' => '', 'n' => 0, 'dit' => $v['dit']]; return [$e, false]; }
    $v['n'] = $v['raison'] === $raison ? $v['n'] + 1 : 1;
    $v['raison'] = $raison;
    $partir = $v['n'] >= 2 && $v['dit'] !== $raison;
    if ($partir) { $v['dit'] = $raison; }
    $e['visuel'] = $v;
    return [$e, $partir];
}

/** 10,25 → « 10 h 15 ». */
function camHeure(float $h): string
{
    $m = (int) round($h * 60);
    return intdiv($m, 60) . ' h' . ($m % 60 > 0 ? sprintf(' %02d', $m % 60) : '');
}

/** La justesse du comptage, sur des couples [caméra, main] : une pièce près jusqu'à 12, 10 % au-delà. */
function camJustesse(array $couples): array
{
    $n = count($couples); $ok = 0; $abs = 0.0; $biais = 0.0;
    foreach ($couples as [$vu, $main]) {
        $d = $vu - $main;
        if (abs($d) <= ($main <= 12 ? 1 : $main * 0.10 + 1e-9)) { $ok++; }
        $abs += abs($d); $biais += $d;
    }
    return ['n' => $n, 'justes' => $ok, 'pct' => $n ? (int) round(100 * $ok / $n) : null, 'ecartMoyen' => $n ? round($abs / $n, 1) : null, 'biais' => $n ? round($biais / $n, 1) : null];
}

/** Les ventes de plusieurs produits ramenées aux pièces d'un bac : $produits = [pid => pièces par vente]. */
function camCumul(array $parPid, array $produits, ?int $avantHeure = null): float
{
    $s = 0.0;
    foreach ($produits as $pid => $f) { foreach ((array) ($parPid[$pid] ?? []) as $hh => $q) { if ($avantHeure === null || (int) $hh <= $avantHeure) { $s += (float) $q * (float) $f; } } }
    return round($s, 2);
}
