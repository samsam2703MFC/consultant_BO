<?php
declare(strict_types=1);

/*
 * SONDE — les ventes du dimanche, par heure, dans chaque magasin (01/01/2027, réunion Objectif 2027, page de Gosselies) :
 * combien rapporterait l'ouverture du dimanche après-midi à Gosselies. Pour chaque magasin : les 365 derniers jours
 * (ventes par créneau), le CA du dimanche matin (avant 13 h) et de l'après-midi, les heures où il y a des ventes, le CA
 * moyen par jour de la semaine et le CA des 12 derniers mois.
 *
 * Lancée sur le serveur du cockpit par `.github/workflows/sonde-dimanche.yml` :
 *     php -- /var/www/consulant_bo < consultant/tools/sonde_dimanche.php
 *
 * LECTURE SEULE : des GET au panel (compte consultant). Aucune donnée personnelle : des totaux par magasin.
 */

$dir = rtrim((string) ($argv[1] ?? '/var/www/consulant_bo'), '/');
$src = static fn (string $f): string => (string) (current(glob("$dir/{shared,marketing,formation,consultant,panel}/src/$f", GLOB_BRACE) ?: []) ?: "$dir/shared/src/$f");
foreach (['Db.php', 'erp_cles.php', 'endpoints.php', 'panel_api.php'] as $f) {
    if (!is_file($src($f))) { fwrite(STDERR, 'fichier absent : ' . $src($f) . "\n"); exit(2); }
    require_once $src($f);
}

$shops = PanelApi::get('/shops');
$liste = [];
foreach ((array) $shops as $s) {
    if (!is_array($s)) { continue; }
    $liste[(int) ($s['id'] ?? 0)] = (string) ($s['name'] ?? $s['label'] ?? ('magasin ' . ($s['id'] ?? '?')));
}
echo "=== Magasins ===\n";
foreach ($liste as $id => $n) { echo "$id\t$n\n"; }

$aujourdhui = new DateTimeImmutable('today');
$jours = [];
for ($k = 1; $k <= 365; $k++) { $jours[] = $aujourdhui->modify("-$k day")->format('Y-m-d'); }

$exemple = false;
foreach ($liste as $id => $nom) {
    if ($id <= 0) { continue; }
    $paths = [];
    foreach ($jours as $j) { $paths[$j] = "/shops/$id/statistics/sales/hourly-distribution/$j"; }
    $rep = PanelApi::getParallele($paths, 4, 25);
    if (!$exemple) {
        foreach ($rep as $j => $r) { if ($r) { echo "\n=== Exemple de réponse ($nom, $j, 2 lignes) ===\n", json_encode(array_slice((array) $r, 0, 2), JSON_UNESCAPED_UNICODE), "\n"; $exemple = true; break; } }
    }
    $total = 0.0; $vides = 0; $lus = 0;
    $dim = ['n' => 0, 'avec_apm' => 0, 'matin' => 0.0, 'apm' => 0.0, 'heures' => []];
    $parJourSem = array_fill(1, 7, 0.0); $nbJourSem = array_fill(1, 7, 0);
    $mois = []; $dimH = [];
    foreach ($rep as $j => $r) {
        if ($r === null) { $vides++; continue; }
        $lus++;
        $jour = 0.0; $m = 0.0; $a = 0.0; $h = [];
        foreach ((array) $r as $l) {
            if (!is_array($l)) { continue; }
            $inc = (float) ($l['income'] ?? 0);
            $heure = (int) substr((string) ($l['hour_from'] ?? '00:00'), 0, 2);
            $jour += $inc;
            if ($inc > 0) { $h[] = $heure; }
            if ((int) (new DateTimeImmutable($j))->format('N') === 7) { $dimH[$heure] = ($dimH[$heure] ?? 0) + $inc; }
            if ($heure < 13) { $m += $inc; } else { $a += $inc; }
        }
        $total += $jour;
        $mois[substr($j, 0, 7)] = ($mois[substr($j, 0, 7)] ?? 0) + $jour;
        $dow = (int) (new DateTimeImmutable($j))->format('N');
        if ($jour > 0) { $parJourSem[$dow] += $jour; $nbJourSem[$dow]++; }
        if ($dow === 7 && $jour > 0) {
            $dim['n']++; $dim['matin'] += $m; $dim['apm'] += $a;
            if ($a > 0) { $dim['avec_apm']++; }
            foreach ($h as $x) { $dim['heures'][$x] = ($dim['heures'][$x] ?? 0) + 1; }
        }
    }
    ksort($dim['heures']); ksort($mois);
    printf("\n=== %s (id %d) ===\njours lus %d, sans réponse %d\nCA des 12 derniers mois (somme des créneaux) : %.0f\n", $nom, $id, $lus, $vides, $total);
    echo "CA par mois : "; foreach ($mois as $k => $v) { printf("%s %.0f · ", $k, $v); } echo "\n";
    printf("dimanches ouverts : %d, dont avec des ventes après 13 h : %d\n", $dim['n'], $dim['avec_apm']);
    if ($dim['n'] > 0) {
        printf("CA moyen d'un dimanche : matin (avant 13 h) %.0f · après-midi %.0f · part de l'après-midi %.1f %%\n",
            $dim['matin'] / $dim['n'], $dim['apm'] / $dim['n'], $dim['matin'] + $dim['apm'] > 0 ? 100 * $dim['apm'] / ($dim['matin'] + $dim['apm']) : 0);
        ksort($dimH); echo "CA moyen du dimanche par heure : "; foreach ($dimH as $x => $v) { printf("%dh %.0f · ", $x, $v / $dim['n']); } echo "\n";
        echo "heures avec des ventes (nombre de dimanches) : ";
        foreach ($dim['heures'] as $x => $c) { echo "{$x}h:$c "; }
        echo "\n";
    }
    echo "CA moyen par jour de la semaine (jours avec ventes) : ";
    foreach ([1 => 'lun', 2 => 'mar', 3 => 'mer', 4 => 'jeu', 5 => 'ven', 6 => 'sam', 7 => 'dim'] as $d => $lib) {
        printf("%s %.0f (%d j) · ", $lib, $nbJourSem[$d] ? $parJourSem[$d] / $nbJourSem[$d] : 0, $nbJourSem[$d]);
    }
    echo "\n";
}
