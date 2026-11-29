#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Tests du chiffre de l'assistant de la semaine (panel/src/equipe_chiffre.php, 29/11/2026) — sans base, sans réseau.
 *
 *   php panel/bin/tests_equipe_chiffre.php
 *
 * Le coefficient de développement (8 semaines, les semaines sans N-1 ou incomplètes écartées, moins de 4 → 1,00), les
 * grosses commandes N-1 (un ticket en plusieurs lignes additionné, le seuil), les jours (le N-1 à 364 jours, un jour N-1
 * sans vente reste vide), puis la route GET /dashboard/equipe/semaine/chiffre.
 */

ob_start();

// --- doublures -----------------------------------------------------------------------------------------------------
final class Db
{
    public static ?string $options = '{"assistant":true}';
    public static array $commandes = [];
    public static array $sql = [];
    public static array $exec = [];
    public static function rows(string $sql, array $a = []): array
    {
        self::$sql[] = [$sql, $a];
        return str_contains($sql, '`transaction`') ? self::$commandes : [];
    }
    public static function row(string $sql, array $a = []): ?array
    {
        return str_contains($sql, 'panel_equipe_options') && self::$options !== null ? ['options' => self::$options] : null;
    }
    public static function exec(string $sql, array $a = []): void { self::$exec[] = [$sql, $a]; }
}
final class PanelApi
{
    public static ?string $lastError = null;
    public static function configured(): bool { return true; }
}
$REGLAGES = [];
function setting(string $k, mixed $d = null): mixed { global $REGLAGES; return $REGLAGES[$k] ?? $d; }
function body(): array { return []; }
function analyseListe($r): array { return is_array($r) && array_is_list($r) ? $r : []; }

// Les ventes face au N-1 (shared/src/ventes_semaines.php) : des jours fixes.
$VS = ['panel' => [], 'caisse' => [], 'semaines' => [], 'motif' => null, 'periodes' => null];
function vsPeriodes(string $vue, string $date, int $n): array
{
    global $VS;
    $VS['periodes'] = [$vue, $date, $n];
    $out = [];
    for ($i = 0; $i < $n; $i++) { $out[] = ['du' => 'S' . $i, 'jusqua' => 'S' . $i, 'du1' => 'S' . $i, 'au1' => 'S' . $i, 'futur' => false]; }
    return $out;
}
function vsLireMagasin(int $sid, array $periodes): array { global $VS; $VS['lus'] = $periodes; return ['panel' => $VS['panel'], 'caisse' => $VS['caisse']]; }
function vsMagasin(int $sid, array $periodes, array $lu): array
{
    global $VS;
    $p = [];
    foreach ($VS['semaines'] as $s) { $p[] = ['ca' => $s[0], 'jours' => $s[1], 'source' => $s[0] > 0 ? 'panel' : null, 'n1' => $s[2] === null ? null : ['ca' => $s[2], 'jours' => $s[3]]]; }
    return ['periodes' => $p, 'n1Motif' => $VS['motif']];
}
// Les temps morts (panel/src/temps_morts.php) : chaque jour d'habitude a un trou de 14 h à 15 h, si $CREUX est allumé.
$CREUX = false;
function tmJours(int $sid, array $jours, int $budget = 8): array { global $CREUX; return $CREUX ? array_fill_keys($jours, ['t' => ['x']]) : []; }
function tmMesure(array $t, int $seuil, bool $detail = false): array { return ['heures' => [], 'trous' => [[50400, 54000]], 'tickets' => 1, 'mort' => 60]; }

require __DIR__ . '/../src/equipe.php';
require __DIR__ . '/../src/equipe_chiffre.php';

$ok = 0; $ko = 0;
function verifie(string $nom, bool $cond, string $detail = ''): void
{
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok  $nom\n"; }
    else { $ko++; echo "  KO  $nom" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}

// --- le coefficient --------------------------------------------------------------------------------------------------
echo "Le coefficient de développement\n";
$c = eqcCoef(array_fill(0, 8, ['ca' => 1060.0, 'jours' => 6, 'caN1' => 1000.0, 'joursN1' => 6]));
verifie('8 semaines à +6 % → 1,06', $c['valeur'] === 1.06 && $c['semaines'] === 8 && $c['motif'] === null && $c['ca'] === 8480.0 && $c['caN1'] === 8000.0, json_encode($c));
$c = eqcCoef([
    ['ca' => 1200.0, 'jours' => 6, 'caN1' => 300.0, 'joursN1' => 2],     // N-1 incomplet (ouverture) : écartée
    ['ca' => 1000.0, 'jours' => 6, 'caN1' => null, 'joursN1' => 0],      // sans N-1 : écartée
    ['ca' => 0.0, 'jours' => 0, 'caN1' => 900.0, 'joursN1' => 6],        // fermée cette année : écartée
    ['ca' => 1100.0, 'jours' => 6, 'caN1' => 1000.0, 'joursN1' => 6],
    ['ca' => 1100.0, 'jours' => 6, 'caN1' => 1000.0, 'joursN1' => 5],     // un jour d'écart (un férié) : comptée
    ['ca' => 1100.0, 'jours' => 5, 'caN1' => 1000.0, 'joursN1' => 6],
]);
verifie('semaines sans N-1, fermées ou incomplètes écartées ; 3 restantes → 1,00 et motif', $c['valeur'] === 1.0 && $c['semaines'] === 3 && $c['motif'] === 'moins de 4 semaines comparables', json_encode($c));
$c = eqcCoef([]);
verifie('aucune semaine → 1,00, 0 semaine', $c['valeur'] === 1.0 && $c['semaines'] === 0 && $c['ca'] === 0.0 && $c['motif'] === 'moins de 4 semaines comparables');
$c = eqcCoef(array_fill(0, 4, ['ca' => 940.0, 'jours' => 7, 'caN1' => 1000.0, 'joursN1' => 7]));
verifie('4 semaines à −6 % → 0,94', $c['valeur'] === 0.94 && $c['semaines'] === 4 && $c['motif'] === null, json_encode($c));

// --- les grosses commandes -------------------------------------------------------------------------------------------
echo "Les grosses commandes N-1\n";
$k = eqcCommandes([
    ['ticket' => 'A', 'ts' => '2025-12-04 09:12:00', 'ttc' => '300.00', 'societe' => 'Brasserie du Centre', 'b2b' => 1],
    ['ticket' => 'A', 'ts' => '2025-12-04 09:12:30', 'ttc' => '120.00', 'societe' => 'Brasserie du Centre', 'b2b' => 1],
    ['ticket' => 'B', 'ts' => '2025-12-04 11:00:00', 'ttc' => '249.99', 'societe' => null, 'b2b' => 0],
    ['ticket' => 'C', 'ts' => '2025-12-06 15:40:00', 'ttc' => 285, 'societe' => null, 'b2b' => 0],
    ['ticket' => 'D', 'ts' => '2025-12-06 08:05:00', 'ttc' => 610.0, 'societe' => 'École Les Tilleuls', 'b2b' => '1'],
], 250.0);
verifie('un ticket en deux lignes additionné (420 €), sous le seuil écarté',
    count($k['2025-12-04'] ?? []) === 1 && ($k['2025-12-04'][0] ?? null) === ['heure' => '09:12', 'montant' => 420.0, 'client' => 'Brasserie du Centre', 'b2b' => true], json_encode($k));
verifie('triées par heure, sans client pour un particulier',
    array_column($k['2025-12-06'] ?? [], 'heure') === ['08:05', '15:40'] && $k['2025-12-06'][1]['client'] === null && $k['2025-12-06'][1]['b2b'] === false, json_encode($k));
verifie('aucune ligne → aucune commande', eqcCommandes([], 250.0) === []);

// --- les jours -------------------------------------------------------------------------------------------------------
echo "Les jours\n";
$dates = ['2026-11-30', '2026-12-01', '2026-12-02', '2026-12-03', '2026-12-04', '2026-12-05', '2026-12-06'];
$J = eqcJours($dates, ['2025-12-01' => ['ca' => 1520.0, 'source' => 'panel'], '2025-12-04' => ['ca' => 1700.0, 'source' => 'caisse']],
    ['2025-12-04' => [['heure' => '09:12', 'montant' => 420.0, 'client' => null, 'b2b' => true]]], ['2026-11-30' => [[840, 900]], '2026-12-01' => null]);
verifie('7 jours, le N-1 à 364 jours', count($J) === 7 && $J[0]['date'] === '2026-11-30' && $J[0]['dateN1'] === '2025-12-01' && $J[6]['dateN1'] === '2025-12-07', json_encode($J[0]));
verifie('le CA N-1 et sa source ; un jour N-1 sans vente reste vide', $J[0]['caN1'] === 1520.0 && $J[0]['source'] === 'panel' && $J[3]['source'] === 'caisse' && $J[1]['caN1'] === null && $J[1]['source'] === null);
verifie('les commandes du jour N-1, les creux du jour', count($J[3]['commandes']) === 1 && $J[0]['commandes'] === [] && $J[0]['creux'] === [[840, 900]] && $J[1]['creux'] === null && $J[2]['creux'] === null);

// --- la route --------------------------------------------------------------------------------------------------------
echo "La route GET /dashboard/equipe/semaine/chiffre\n";
http_response_code(200);
$_GET = ['shop' => '4', 'du' => '2026-12-01'];
$r = ep_equipe_chiffre();
verifie('422 si du n’est pas un lundi', isset($r['error']) && http_response_code() === 422, json_encode($r));
http_response_code(200);
$_GET = ['shop' => '4', 'du' => '30/11/2026'];
$r = ep_equipe_chiffre();
verifie('422 si du n’est pas une date', isset($r['error']) && http_response_code() === 422);

http_response_code(200);
$VS['panel'] = ['2025-12-01' => ['ca' => 1520.0, 'tickets' => 300], '2025-12-02' => ['ca' => 1610.0, 'tickets' => 310]];
$VS['caisse'] = ['2025-12-02' => ['ca' => 9999.0, 'tickets' => 1], '2025-12-04' => ['ca' => 1700.0, 'tickets' => 320]];
$VS['semaines'] = array_fill(0, 8, [1060.0, 6, 1000.0, 6]);
Db::$commandes = [['ticket' => 'A', 'ts' => '2025-12-04 09:12:00', 'ttc' => '420.00', 'societe' => 'Brasserie du Centre', 'b2b' => 1]];
$CREUX = true;
$_GET = ['shop' => '4', 'du' => '2026-11-30'];
$r = ep_equipe_chiffre();
$dimanche = date('Y-m-d', strtotime(date('Y-m-d', strtotime('monday this week')) . ' -1 day'));
verifie('7 jours, le N-1 à 364 jours', count($r['jours'] ?? []) === 7 && $r['jours'][0]['dateN1'] === '2025-12-01' && $r['du'] === '2026-11-30', json_encode($r['jours'][0] ?? null));
verifie('le panel d’abord, la caisse pour un jour que le panel n’a pas',
    $r['jours'][0]['caN1'] === 1520.0 && $r['jours'][1]['caN1'] === 1610.0 && $r['jours'][1]['source'] === 'panel' && $r['jours'][3]['caN1'] === 1700.0 && $r['jours'][3]['source'] === 'caisse' && $r['jours'][2]['caN1'] === null);
verifie('le coefficient sur les 8 semaines finies avant la semaine d’aujourd’hui', ($r['coef']['valeur'] ?? null) === 1.06 && $VS['periodes'] === ['semaine', $dimanche, 8], json_encode($VS['periodes']));
verifie('la semaine N-1 lue avec les 8 semaines', in_array(['du' => '2025-12-01', 'jusqua' => '2025-12-07', 'du1' => '2025-12-01', 'au1' => '2025-12-07', 'futur' => false], $VS['lus'], true));
verifie('les grosses commandes du jeudi N-1, le seuil rendu', count($r['jours'][3]['commandes']) === 1 && $r['jours'][3]['commandes'][0]['montant'] === 420.0 && $r['seuilCommande'] === 250.0 && $r['n1Motif'] === null);
$sqlCde = end(Db::$sql);
verifie('les commandes : la semaine N-1 du magasin, par ticket, à partir du seuil',
    str_contains($sqlCde[0], 'ticket_key') && str_contains($sqlCde[0], 'HAVING') && $sqlCde[1] === [4, '2025-12-01 00:00:00', '2025-12-08 00:00:00', 4, '2025-12-01 00:00:00', '2025-12-08 00:00:00', 250.0], json_encode($sqlCde[1]));
verifie('les creux habituels de chaque jour', $r['jours'][0]['creux'] === [[840, 900]] && $r['jours'][6]['creux'] === [[840, 900]], json_encode($r['jours'][0]['creux']));
verifie('gardée une heure', (bool) array_filter(Db::$exec, static fn ($e) => str_contains($e[0], 'ceo_app_setting') && $e[1][0] === 'eqcChiffre:4:2026-11-30'));

$REGLAGES['eqcChiffre:4:2026-11-30'] = ['le' => time(), 'r' => ['shop' => 4, 'du' => '2026-11-30', 'jours' => [], 'garde' => true]];
$r = ep_equipe_chiffre();
verifie('relue dans l’heure sans relire le panel', ($r['garde'] ?? false) === true);
unset($REGLAGES['eqcChiffre:4:2026-11-30']);

$VS['panel'] = []; $VS['caisse'] = []; $VS['motif'] = 'pas de N-1 : la caisse a sonné pour la première fois le 12/02/2026';
Db::$commandes = []; $CREUX = false;
$_GET = ['shop' => '5', 'du' => '2026-11-30'];
$r = ep_equipe_chiffre();
verifie('sans N-1 : le motif, aucun CA N-1, aucun creux', $r['n1Motif'] === $VS['motif'] && array_filter(array_column($r['jours'], 'caN1')) === [] && $r['jours'][0]['creux'] === null, json_encode($r['n1Motif']));

http_response_code(200);
Db::$options = '{"assistant":false}';
$r = eqpRoute('GET', '/dashboard/equipe/semaine/chiffre');
verifie('l’option « Assistant » éteinte : 403, motif option', ($r['motif'] ?? null) === 'option' && http_response_code() === 403, json_encode($r));
Db::$options = '{"assistant":true}';
http_response_code(200);
$r = eqpRoute('GET', '/dashboard/equipe/semaine/chiffre');
verifie('l’option allumée : la route répond', isset($r['jours']) && count($r['jours']) === 7);

echo "\n" . $ok . ' ok, ' . $ko . " KO\n";
exit($ko > 0 ? 1 : 0);
