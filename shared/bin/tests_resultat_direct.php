#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * La journée en cours de Résultat › Semaine et Mois relue en direct (resDirect, shared/src/resultat.php, 17/12/2026,
 * audit du CA : « les mêmes chiffres » que TF Buddy). Le calcul gardé (rcServi) porte les sommes de chaque magasin
 * (`_acc`) ; à chaque lecture, le Z du jour (daily-summary) et ses tickets (sales/kpis) sont relus et la ligne se refait.
 *
 *   php shared/bin/tests_resultat_direct.php
 */
$ok = 0; $ko = 0;
function verifie(string $nom, bool $cond, string $detail = ''): void
{
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok  $nom\n"; }
    else { $ko++; echo "  KO  $nom" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}
function proche(?float $a, float $b, float $eps = 0.01): bool { return $a !== null && abs($a - $b) <= $eps; }

final class PanelApi {
    static int $appels = 0; static array $ds = []; static array $kp = [];
    static function configured(): bool { return true; }
    static function getParallele(array $ch, int $f = 4, int $t = 25): array
    {
        $o = [];
        foreach ($ch as $k => $c) {
            self::$appels++;
            preg_match('#/shops/(\d+)/#', $c, $m);
            $o[$k] = str_contains($c, 'daily-summary') ? (self::$ds[(int) $m[1]] ?? null) : (self::$kp[(int) $m[1]] ?? null);
        }
        return $o;
    }
}
require __DIR__ . '/../src/resultat.php';

$auj = date('Y-m-d');
/** Les sommes d'un magasin telles que le calcul les garde : 10 jours vendus à 1 000 € et 50 tickets, aujourd'hui à 300 €. */
function accDe(int $id, ?float $caAuj, int $tkAuj, ?float $tauxMb = 0.6): array
{
    global $auj;
    $jours = [];
    for ($i = 10; $i >= 1; $i--) { $d = date('Y-m-d', strtotime($auj . " -$i days")); $jours[] = ['date' => $d, 'ca' => 1000.0, 'caHt' => 940.0, 'tickets' => 50, 'passe' => true, 'objectif' => 900.0, 'aujourdhui' => false, 'court' => 'x']; }
    $jours[] = ['date' => $auj, 'ca' => $caAuj, 'caHt' => $caAuj !== null ? $caAuj * 0.94 : null, 'tickets' => $caAuj !== null ? $tkAuj : null, 'passe' => true, 'objectif' => 900.0, 'aujourdhui' => true, 'court' => 'x'];
    $realise = 10000.0 + ($caAuj ?? 0.0); $ouvAuj = $caAuj !== null;
    return ['id' => $id, 'nom' => 'Magasin ' . $id, 'du' => $jours[0]['date'], 'jusqua' => $auj, 'auj' => $auj, 'ouvertUnJour' => true,
        'objAucun' => false, 'objectif' => 27900.0, 'src' => 'budget', 'sansBudget' => [], 'attendu' => 9900.0, 'prevu' => 18000.0,
        'realise' => $realise, 'realiseHt' => $realise * 0.94, 'tickets' => 500 + ($ouvAuj ? $tkAuj : 0),
        'mb' => $realise * 0.6, 'caMb' => $realise, 'matEstimes' => 0, 'matInconnus' => 0,
        'labour' => 2000.0, 'oh' => 1000.0, 'ohHt' => 900.0, 'labMesures' => 11, 'joursSansCout' => 0,
        'joursOuvertsPasses' => 11, 'joursHorsMoisC' => 0, 'ohManque' => false,
        'inv' => ['cout' => null, 'pieces' => null, 'declare' => null, 'source' => 'panel muet'],
        'pro' => ['ca' => 500.0, 'tk' => 5, 'lus' => $ouvAuj ? 11 : 10, 'jours' => $ouvAuj ? 11 : 10], 'proLu' => true,
        'nZ' => $ouvAuj ? 11 : 10, 'nHm' => 0, 'zJours' => [], 'tvaSrcs' => [], 'fpM' => [], 'avecHt' => false, 'joursOuverts' => [1, 2, 3, 4, 5, 6, 7],
        'mbTauxAuj' => $ouvAuj ? $tauxMb : null, 'partTvaAuj' => 0.06, 'jours' => $jours];
}
function periodeDe(array $accs): array
{
    global $auj;
    $lignes = array_map('resLigne', $accs);
    $acc = []; foreach ($accs as $a) { $acc[(string) $a['id']] = $a; }
    return ['enCours' => true, 'jusqua' => $auj, 'aujourdhui' => $auj, 'magasins' => $lignes, 'reseau' => resReseau($lignes), '_acc' => $acc];
}
function ligneDe(array $r, int $id): array { foreach ($r['magasins'] as $l) { if ($l['shopId'] === (string) $id) { return $l; } } return []; }
function vider(): void { foreach (glob(sys_get_temp_dir() . '/cockpit-res-direct-*.json') ?: [] as $f) { @unlink($f); } }

echo "resLigne : la ligne se déduit des sommes, comme avant\n";
$a3 = accDe(3, 300.0, 20);
$l = resLigne($a3);
verifie('le réalisé, l’écart à l’attendu, l’atteinte', proche($l['realise'], 10300.0) && proche($l['ecart'], 400.0) && proche($l['atteinte'], round(10300 / 9900, 4)));
verifie('le comptoir = réalisé − pro, quand tous les jours sont lus', proche($l['caComptoir'], 9800.0) && $l['ticketsComptoir'] === 515);
verifie('le coût matière au taux des jours connus', proche($l['coutMatiere'], 10300 * 0.4));

echo "resDirect : la journée en cours devient le Z du moment\n";
vider();
PanelApi::$ds = [3 => ['correction_financials' => ['gross' => ['sales_before_corrections' => '1039.10']]], 2 => ['sales_before_corrections' => 500.0]];
PanelApi::$kp = [3 => ['tickets' => 39, 'ca' => 1039.10], 2 => ['tickets' => 30]];
$r = resDirect(periodeDe([$a3, accDe(2, 500.0, 30)]));
$l3 = ligneDe($r, 3);
verifie('Gosselies : le réalisé suit le Z (10 000 + 1 039,10)', proche($l3['realise'], 11039.10), (string) $l3['realise']);
verifie('ses tickets suivent TF Buddy (500 + 39)', $l3['tickets'] === 539);
verifie('l’écart et l’atteinte se refont', proche($l3['ecart'], 1139.10) && proche($l3['reste'], 27900 - 11039.10));
verifie('le comptoir se refait (pro inchangé)', proche($l3['caComptoir'], 10539.10) && $l3['ticketsComptoir'] === 534);
verifie('le jour du calendrier porte le Z', proche(array_values(array_filter($l3['jours'], fn ($j) => $j['date'] === $auj))[0]['ca'], 1039.10));
verifie('la marge du jour suit le taux du jour', proche($l3['margeBrute'], 11039.10 - (10300 * 0.4 + 739.10 * 0.4)));
verifie('le réseau est la somme des magasins relus', proche($r['reseau']['realise'], 11039.10 + 10500.0));
verifie('`direct` dit l’heure et les magasins relus', isset($r['direct']['le']) && $r['direct']['lus'] === 2 && $r['direct']['magasins'] === 2);
verifie('les magasins se rangent par réalisé', $r['magasins'][0]['shopId'] === '3');

echo "La lecture en direct se garde une minute, tous appelants confondus\n";
$n = PanelApi::$appels;
resDirect(periodeDe([$a3, accDe(2, 500.0, 30)]));
verifie('une seconde lecture dans la minute ne rappelle pas TF Buddy', PanelApi::$appels === $n);

echo "Un magasin que TF Buddy ne rend pas garde le calcul\n";
vider();
PanelApi::$ds = [2 => ['sales_before_corrections' => 600.0]]; PanelApi::$kp = [2 => ['tickets' => 35]];
$r = resDirect(periodeDe([$a3, accDe(2, 500.0, 30)]));
verifie('Gosselies sans réponse : 10 300 € inchangés', proche(ligneDe($r, 3)['realise'], 10300.0));
verifie('Corbais relu : 10 600 €', proche(ligneDe($r, 2)['realise'], 10600.0));
verifie('un seul magasin relu', $r['direct']['lus'] === 1);

echo "La journée pas encore ouverte au moment du calcul\n";
vider();
PanelApi::$ds = [5 => ['sales_before_corrections' => 120.0]]; PanelApi::$kp = [5 => ['tickets' => 8]];
$r = resDirect(periodeDe([accDe(5, null, 0)]));
$l5 = ligneDe($r, 5);
verifie('le réalisé prend la vente du matin', proche($l5['realise'], 10120.0) && $l5['tickets'] === 508);
verifie('son pro n’est pas encore lu : le comptoir ne se déduit pas', ($l5['caComptoir'] ?? null) === null && $l5['proComplet'] === false);

echo "La route\n";
$src = (string) file_get_contents(__DIR__ . '/../src/resultat.php');
verifie('ep_exploitation_periode relit la journée en cours et ne laisse pas partir `_acc`',
    str_contains($src, '$r = resDirect($r); }') && str_contains($src, "unset(\$r['_acc']);"));
vider();

echo "\n$ok ok, $ko KO\n";
exit($ko ? 1 : 0);
