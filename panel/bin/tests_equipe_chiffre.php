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
    public static array $sql = [];
    public static array $exec = [];
    public static function rows(string $sql, array $a = []): array
    {
        self::$sql[] = [$sql, $a];
        return [];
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
    public static array $reponses = [];
    public static array $lus = [];
    public static function configured(): bool { return true; }
    public static function getParallele(array $paths, int $front = 4, int $timeout = 25, bool $texte = false, bool $reessai = true): array
    {
        $o = [];
        foreach ($paths as $k => $p) { self::$lus[] = $p; $o[$k] = self::$reponses[$p] ?? null; }
        return $o;
    }
}
$REGLAGES = [];
function setting(string $k, mixed $d = null): mixed { global $REGLAGES; return $REGLAGES[$k] ?? $d; }
function body(): array { return []; }
function analyseListe($r): array { return is_array($r) && array_is_list($r) ? $r : (is_array($r['data'] ?? null) ? $r['data'] : []); }

// Les ventes du panel jour par jour (shared/src/ventes_semaines.php, margin-heatmap : l'API) : des jours fixes.
$VS = ['panel' => [], 'fenetres' => null, 'periodes' => null];
/** Huit semaines finies le 22/11/2026 (lundi 28/09 → dimanche 22/11), et leur N-1 à 364 jours. */
function vsPeriodes(string $vue, string $date, int $n): array
{
    global $VS;
    $VS['periodes'] = [$vue, $date, $n];
    $out = [];
    for ($i = 0; $i < $n; $i++) {
        $du = date('Y-m-d', strtotime('2026-09-28 +' . (7 * $i) . ' days')); $au = date('Y-m-d', strtotime($du . ' +6 days'));
        $out[] = ['du' => $du, 'jusqua' => $au, 'du1' => date('Y-m-d', strtotime($du . ' -364 days')), 'au1' => date('Y-m-d', strtotime($au . ' -364 days')), 'futur' => false];
    }
    return $out;
}
function vsPanelJours(int $sid, array $fenetres): array { global $VS; $VS['fenetres'] = $fenetres; return $VS['panel']; }
/** Les jours des huit semaines : six jours vendus par semaine, 1 060 € cette année, 1 000 € l'an passé. */
function vsJoursCoef(): array
{
    $j = [];
    foreach (vsPeriodes('semaine', '2026-11-22', 8) as $p) {
        for ($k = 0; $k < 6; $k++) { $j[date('Y-m-d', strtotime($p['du'] . " +$k days"))] = ['ca' => 1060 / 6, 'tickets' => 1]; $j[date('Y-m-d', strtotime($p['du1'] . " +$k days"))] = ['ca' => 1000 / 6, 'tickets' => 1]; }
    }
    return $j;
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
echo "Les semaines du coefficient (pur)\n";
$W = eqcSemaines([['du' => '2026-11-16', 'jusqua' => '2026-11-22', 'du1' => '2025-11-17', 'au1' => '2025-11-23']],
    ['2026-11-16' => ['ca' => 100.0], '2026-11-17' => ['ca' => 50.0], '2025-11-17' => ['ca' => 90.0], '2025-11-30' => ['ca' => 999.0]]);
verifie('la semaine et son N-1, sommés jour par jour', $W === [['ca' => 150.0, 'jours' => 2, 'caN1' => 90.0, 'joursN1' => 1]], json_encode($W));
verifie('une semaine sans vente : ca et caN1 nuls', eqcSemaines([['du' => '2026-11-16', 'jusqua' => '2026-11-22', 'du1' => '2025-11-17', 'au1' => '2025-11-23']], []) === [['ca' => null, 'jours' => 0, 'caN1' => null, 'joursN1' => 0]]);

echo "La route GET /dashboard/equipe/semaine/chiffre (tout par l'API de TF Buddy)\n";
http_response_code(200);
$_GET = ['shop' => '4', 'du' => '2026-12-01'];
$r = ep_equipe_chiffre();
verifie('422 si du n’est pas un lundi', isset($r['error']) && http_response_code() === 422, json_encode($r));
http_response_code(200);
$_GET = ['shop' => '4', 'du' => '30/11/2026'];
$r = ep_equipe_chiffre();
verifie('422 si du n’est pas une date', isset($r['error']) && http_response_code() === 422);

http_response_code(200);
$VS['panel'] = vsJoursCoef() + ['2025-12-01' => ['ca' => 1520.0, 'tickets' => 300], '2025-12-02' => ['ca' => 1610.0, 'tickets' => 310]];
PanelApi::$reponses = [
    '/shops/4/transactions?date=2025-12-04' => [
        ['id' => 501, 'insert_timestamp' => '2025-12-04 09:12:00', 'total_gross_amount_after_discount' => '420.00', 'is_client_b2b' => 1, 'id_client' => 77],
        ['id' => 502, 'insert_timestamp' => '2025-12-04 10:00:00', 'total_gross_amount_after_discount' => '120.00', 'is_client_b2b' => 0],
        ['id' => 503, 'insert_timestamp' => '2025-12-04 16:30:00', 'total_value_after_discount' => 300, 'is_client_b2b' => 0, 'id_client' => 88]],
    '/shops/4/transactions?date=2025-12-06' => ['data' => [['id' => 601, 'insert_timestamp' => '2025-12-06 08:05:00', 'total_gross_amount_after_discount' => 610, 'is_client_b2b' => 1, 'client_name' => 'École Les Tilleuls']]],
    '/shops/4/clients/77' => ['id' => 77, 'company_name' => 'Brasserie du Centre', 'is_b2b' => 1, 'name' => 'Jean', 'surname' => 'Dupont']];
PanelApi::$lus = []; Db::$sql = [];
$CREUX = true;
$_GET = ['shop' => '4', 'du' => '2026-11-30'];
$r = ep_equipe_chiffre();
$dimanche = date('Y-m-d', strtotime(date('Y-m-d', strtotime('monday this week')) . ' -1 day'));
verifie('7 jours, le N-1 à 364 jours', count($r['jours'] ?? []) === 7 && $r['jours'][0]['dateN1'] === '2025-12-01' && $r['du'] === '2026-11-30', json_encode($r['jours'][0] ?? null));
verifie('le CA N-1 de l’API (margin-heatmap) ; un jour qu’elle n’a pas reste vide, sans repli', $r['jours'][0]['caN1'] === 1520.0 && $r['jours'][0]['source'] === 'panel' && $r['jours'][1]['caN1'] === 1610.0 && $r['jours'][3]['caN1'] === null);
verifie('aucune lecture de la base (copie de caisse)', !array_filter(Db::$sql, static fn ($q) => str_contains($q[0], 'transaction')), json_encode(Db::$sql));
verifie('le coefficient sur les 8 semaines finies avant la semaine d’aujourd’hui', ($r['coef']['valeur'] ?? null) === 1.06 && ($r['coef']['semaines'] ?? null) === 8 && $VS['periodes'] === ['semaine', $dimanche, 8], json_encode([$r['coef'] ?? null, $VS['periodes']]));
verifie('la semaine N-1 lue avec les 8 semaines, en une lecture', in_array(['2025-12-01', '2025-12-07'], $VS['fenetres'], true) && count($VS['fenetres']) === 17, json_encode($VS['fenetres']));
verifie('les tickets de chaque jour N-1 par l’API', count(preg_grep('#^/shops/4/transactions\?date=2025-12-0[1-7]$#', PanelApi::$lus)) === 7);
$jeu = $r['jours'][3]['commandes'];
verifie('les grosses commandes du jeudi N-1 : 250 € et plus, par heure ; la société d’un client pro lue par l’API',
    $jeu === [['heure' => '09:12', 'montant' => 420.0, 'client' => 'Brasserie du Centre', 'b2b' => true], ['heure' => '16:30', 'montant' => 300.0, 'client' => null, 'b2b' => false]], json_encode($jeu));
verifie('le nom d’un particulier n’est jamais lu', !in_array('/shops/4/clients/88', PanelApi::$lus, true));
verifie('le nom porté par le ticket suffit (pas de lecture du client)', $r['jours'][5]['commandes'][0]['client'] === 'École Les Tilleuls' && $r['seuilCommande'] === 250.0 && $r['n1Motif'] === null);
verifie('les creux habituels de chaque jour', $r['jours'][0]['creux'] === [[840, 900]] && $r['jours'][6]['creux'] === [[840, 900]], json_encode($r['jours'][0]['creux']));
verifie('gardée une heure', (bool) array_filter(Db::$exec, static fn ($e) => str_contains($e[0], 'ceo_app_setting') && $e[1][0] === 'eqcChiffre:4:2026-11-30'));

$REGLAGES['eqcChiffre:4:2026-11-30'] = ['le' => time(), 'r' => ['shop' => 4, 'du' => '2026-11-30', 'jours' => [], 'garde' => true]];
$r = ep_equipe_chiffre();
verifie('relue dans l’heure sans relire le panel', ($r['garde'] ?? false) === true);
unset($REGLAGES['eqcChiffre:4:2026-11-30']);

$VS['panel'] = []; PanelApi::$reponses = []; $CREUX = false;
$_GET = ['shop' => '5', 'du' => '2026-11-30'];
$r = ep_equipe_chiffre();
verifie('sans N-1 : le motif, aucun CA N-1, aucun creux, coefficient 1,00', $r['n1Motif'] === 'pas de N-1 : aucune vente lue la même semaine l’an passé' && array_filter(array_column($r['jours'], 'caN1')) === [] && $r['jours'][0]['creux'] === null && $r['coef']['valeur'] === 1.0, json_encode([$r['n1Motif'], $r['coef']]));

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
