#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Tests du Briefing du lundi — sans base, sans réseau, sans panel.
 *
 *   php bin/tests_briefing.php
 *
 * Section 1 : la marge par vendeuse dans le relevé quotidien des tickets (pvMargeLignes, shared/src/panel_ventes.php).
 * L'assemblage, les défis et la route (sources remplacées) : php panel/bin/tests_briefing_assemblage.php.
 */

// Les réglages gardés (ceo_app_setting), les magasins actifs, les réponses du panel et les coûts de recette : remplacés.
$GLOBALS['tb'] = ['settings' => [], 'shops' => [], 'api' => [], 'appels' => [], 'couts' => []];
final class Db
{
    public static function rows(string $sql, array $a = []): array
    {
        return str_contains($sql, 'FROM shops') ? array_map(static fn (int $id) => ['id' => $id], $GLOBALS['tb']['shops']) : [];
    }
    public static function row(string $sql, array $a = []): ?array { return null; }
    public static function exec(string $sql, array $a = []): int
    {
        if (str_contains($sql, 'ceo_app_setting') && isset($a[1])) { $GLOBALS['tb']['settings'][(string) $a[0]] = json_decode((string) $a[1], true); }
        return 0;
    }
}
function setting(string $k, mixed $d = null): mixed { return $GLOBALS['tb']['settings'][$k] ?? $d; }
final class PanelApi
{
    public static function configured(): bool { return true; }
    public static function get(string $p): mixed { $GLOBALS['tb']['appels'][] = $p; return $GLOBALS['tb']['api'][$p] ?? null; }
    public static function getParallele(array $chemins, int $n): array
    {
        return array_map(static function (string $p) { $GLOBALS['tb']['appels'][] = $p; return $GLOBALS['tb']['api'][$p] ?? null; }, $chemins);
    }
}
function analyseListe(mixed $l): array { return is_array($l) ? (array_is_list($l) ? $l : (array) ($l['data'] ?? [])) : []; }
function coutsPanelMagasin(int $sid): array { return $GLOBALS['tb']['couts'][$sid] ?? []; }

require __DIR__ . '/../../shared/src/panel_ventes.php';
require __DIR__ . '/../src/briefing.php';

$ok = 0; $ko = 0;
function verifie(string $nom, bool $cond, string $detail = ''): void
{
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok  $nom\n"; }
    else { $ko++; echo "  KO  $nom" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}

echo "La marge par vendeuse dans le relevé des tickets\n";
// coûts : produit 1 = 0,684 €/pièce ; produit 2 sans coût ; HT = TTC / 1,06
$ht = static fn (int|string $id, float $v): float => $v / 1.06;
$r = pvMargeLignes([
    ['id_product' => 1, 'quantity' => 2, 'total_gross_value_after_discount' => 3.60],
    ['id_product' => 2, 'quantity' => 1, 'total_gross_value_after_discount' => 2.12],
], 4, $ht, [1 => 0.684]);
verifie('marge lignes : CA HT total', abs($r['vH'] - 5.40) < 0.01);
verifie('marge lignes : CA HT chiffré', abs($r['vCH'] - 3.40) < 0.01);
verifie('marge lignes : coût', abs($r['cC'] - 1.368) < 0.001);
verifie('marge lignes : vide', pvMargeLignes([], 4, $ht, []) === ['vH' => 0.0, 'cC' => 0.0, 'vCH' => 0.0]);
verifie('version du relevé', PV_LIGNES_VERSION === 4);
verifie('coûts absents : version gravée = celle d\'avant la marge', pvLignesVersionGravee([]) === PV_LIGNES_VERSION - 1);
verifie('coûts présents : version courante', pvLignesVersionGravee([1 => 0.5]) === PV_LIGNES_VERSION);

echo "\nLa relecture de la marge (pvCroiseesComplement) : jamais en boucle sans coûts, jamais de recul de version\n";
$hier = date('Y-m-d', strtotime('-1 day'));
$ticket = static function (int $sid, string $j): void {
    $GLOBALS['tb']['api']['/shops/' . $sid . '/transactions?date=' . $j] = [['id' => 101, 'id_employee' => 7]];
    $GLOBALS['tb']['api']['/transactions/101?include=products'] = ['id_employee' => 7, 'products' => [
        ['id_product' => 1, 'quantity' => 1, 'total_gross_value_after_discount' => 2.12],
        ['id_product' => 2, 'quantity' => 1, 'total_gross_value_after_discount' => 1.06]]];
};
// Magasin 4 sans aucun coût de recette : son jour v3 (gravé sans marge) n'est en retard QUE pour la marge.
$GLOBALS['tb']['shops'] = [4];
$GLOBALS['tb']['settings']['pvL4:' . $hier] = ['quand' => time() - 7200, 'v' => 3, 'f' => [], 'e' => [7 => ['l' => 2, 't' => 1, 'c' => 1, 'cc' => [], 'tq' => 0.0, 'q' => []]]];
$ticket(4, $hier);
$GLOBALS['tb']['appels'] = [];
$c = pvCroiseesComplement(1500);
verifie('sans coûts : un jour en retard pour la seule marge n’est pas recompté', $c['joursFaits'] === 0 && $GLOBALS['tb']['appels'] === [], json_encode($c));
verifie('sans coûts : il ne compte pas dans les jours à recompter', $c['joursRestants'] === 0, json_encode($c));
// Le même magasin, ses coûts revenus : le jour se recompte et passe en version 4.
$GLOBALS['tb']['couts'][4] = [1 => 0.5];
$c = pvCroiseesComplement(1500);
$g = $GLOBALS['tb']['settings']['pvL4:' . $hier] ?? [];
verifie('coûts revenus : le jour se recompte en version 4', $c['joursFaits'] === 1 && ($g['v'] ?? null) === PV_LIGNES_VERSION
    && abs((float) ($g['e'][7]['vCH'] ?? 0) - 2.0) < 0.01, json_encode([$c, $g]));
// Un recomptage forcé d'un jour v4 pendant une heure sans coûts ne le fait pas redescendre en v3 ni perdre sa marge.
$GLOBALS['tb']['couts'][4] = [];
$GLOBALS['tb']['settings']['pvL4:' . $hier] = ['quand' => time() - 7200, 'v' => 4, 'f' => [], 'e' => [7 => ['l' => 2, 't' => 1, 'c' => 1, 'cc' => [], 'tq' => 0.0, 'q' => [], 'vH' => 3.0, 'vCH' => 2.0, 'cC' => 0.5]]];
$zero = 0;
$e = pvLignesJour(4, $hier, $zero, true);
$g = $GLOBALS['tb']['settings']['pvL4:' . $hier] ?? [];
verifie('recomptage forcé sans coûts : la version 4 reste', ($g['v'] ?? null) === PV_LIGNES_VERSION, json_encode($g));
verifie('recomptage forcé sans coûts : la marge gardée', ($e[7]['vCH'] ?? null) === 2.0 && ($e[7]['cC'] ?? null) === 0.5 && ($e[7]['vH'] ?? null) === 3.0
    && ($e[7]['l'] ?? null) === 2 && ($e[7]['t'] ?? null) === 1, json_encode($e));
// Une vendeuse que la marge gardée ne connaît pas : sans coûts, le jour redescend honnêtement (sa marge n'existe pas).
$GLOBALS['tb']['settings']['pvL4:' . $hier]['e'] = [8 => ['l' => 1, 't' => 1, 'vH' => 1.0, 'vCH' => 1.0, 'cC' => 0.2]];
$e = pvLignesJour(4, $hier, $zero, true);
verifie('recomptage forcé sans coûts, vendeuse sans marge gardée : version d’avant la marge', ($GLOBALS['tb']['settings']['pvL4:' . $hier]['v'] ?? null) === PV_LIGNES_VERSION - 1);
$GLOBALS['tb'] = ['settings' => [], 'shops' => [], 'api' => [], 'appels' => [], 'couts' => []];

echo "\nLes jours sans marge dans le relevé (brfSommeReleve)\n";
$sr = brfSommeReleve([
    [1 => ['t' => 5, 'l' => 6, 'vH' => 10.0, 'vCH' => 0.0, 'cC' => 0.0]],                     // des tickets, aucune vente chiffrée
    [1 => ['t' => 5, 'l' => 5]],                                                               // gravé avant la marge (v3)
    [1 => ['t' => 3, 'l' => 3, 'vH' => 5.0, 'vCH' => 4.0, 'cC' => 1.0], 2 => ['t' => 1, 'l' => 1, 'vH' => 1.0, 'vCH' => 0.0, 'cC' => 0.0]],  // chiffré (une vendeuse sans produit coûté ce jour-là)
    [],                                                                                         // sans ticket
]);
verifie('relevé : deux jours de tickets sans marge', ($sr['sansMarge'] ?? null) === 2, json_encode($sr));

echo "\nLes règles du briefing\n";
verifie('semaine close', brfSemaine('2026-12-09', '2026-12-09')['du'] === '2026-11-30');
verifie('semaine d’une date passée', brfSemaine('2026-12-03', '2026-12-09') === brfSemaine('2026-12-01', '2026-12-09'));
verifie('semaine suivante', brfSemaine('2026-12-03', '2026-12-09')['suivante']['du'] === '2026-12-07');
verifie('12 semaines permises', count(brfSemainesPermises('2026-12-09')) === 12);
$s = fn (array $t, array $n) => array_map(fn ($a, $b) => ['tickets' => $a, 'n1' => $b], $t, $n);
verifie('trafic oui', brfReponseTrafic($s([10,11,9,12,11,12,12,13], [10,10,10,10,10,10,10,12])) === 'oui');
verifie('trafic presque', brfReponseTrafic($s([9,9,9,9,9,9,9,13], [10,10,10,10,10,10,10,12])) === 'presque');
verifie('trafic sans N-1', brfReponseTrafic($s([10,11], [null, null])) === null);
verifie('clients oui', brfReponseClients(4.7, 3, 4.5) === 'oui');
verifie('clients sans avis', brfReponseClients(null, null, 4.5) === null);
verifie('clients avis 2 étoiles', brfReponseClients(4.6, 2, 4.5) === 'presque');
verifie('vendeuses oui', brfReponseVendeuses(1.52, 1.50, 72.0, 71.0) === 'oui');
verifie('vendeuses presque', brfReponseVendeuses(1.42, 1.50, 72.0, 71.0) === 'presque');
$j = [[7 => ['t' => 160, 'l' => 253, 'vH' => 1000.0, 'vCH' => 1000.0, 'cC' => 240.0],
       8 => ['t' => 150, 'l' => 207, 'vH' => 900.0, 'vCH' => 0.0, 'cC' => 0.0],
       9 => ['t' => 12, 'l' => 30, 'vH' => 50.0, 'vCH' => 50.0, 'cC' => 10.0]]];
$v = brfVendeuses($j, [7 => ['prenom' => 'Julie'], 8 => ['prenom' => 'Laura'], 9 => ['prenom' => 'Zoé']], 1.50, 72.0);
verifie('vendeuse top', $v[0]['prenom'] === 'Julie' && $v[0]['mot'] === 'Top de la semaine' && $v[0]['marge'] === 76.0);
verifie('vendeuse marge inconnue', $v[1]['marge'] === null && $v[1]['mot'] !== 'Proposer les produits ci-dessous');
verifie('vendeuse marge inconnue : mot', $v[1]['mot'] === 'Encore 0,12 article !');
verifie('vendeuse sous 20 tickets absente', count($v) === 2);
verifie('ton : Top de la semaine en ok', $v[0]['ton'] === 'ok');
verifie('ton : un écart à combler en or', $v[1]['ton'] === 'or');
$t = brfVendeuses([[1 => ['t' => 30, 'l' => 48, 'vCH' => 100.0, 'cC' => 20.0], 2 => ['t' => 30, 'l' => 36, 'vCH' => 100.0, 'cC' => 30.0],
    3 => ['t' => 30, 'l' => 33, 'vCH' => 100.0, 'cC' => 40.0], 4 => ['t' => 30, 'l' => 30, 'vCH' => 100.0, 'cC' => 20.0]]],
    [1 => ['prenom' => 'A'], 2 => ['prenom' => 'B'], 3 => ['prenom' => 'C', 'nouvelle' => true], 4 => ['prenom' => 'D']], 1.50, 75.0);
$tons = array_combine(array_column($t, 'mot'), array_column($t, 'ton'));
verifie('ton : Objectif atteint en ok, Bienvenue neutre, Belle marge et Proposer en or',
    ($tons['Objectif atteint'] ?? null) === 'ok' && ($tons['Bienvenue !'] ?? null) === 'neutre'
    && ($tons['Belle marge, encore 0,50 article !'] ?? null) === 'or' && ($tons['Proposer les produits ci-dessous'] ?? null) === 'or', json_encode($t));
$t = brfVendeuses([[1 => ['t' => 30, 'l' => 36, 'vCH' => 100.0, 'cC' => 20.0]]], [1 => ['prenom' => 'A']], null, 70.0);
verifie('ton : « Belle marge ! » sans objectif en or', $t[0]['mot'] === 'Belle marge !' && $t[0]['ton'] === 'or');
verifie('top marge 2 par famille', count(brfTopMarge([['groupe' => 'Boulangerie · Pains', 'produits' => [
    ['nom' => 'A', 'vH' => 10.0, 'mH' => 8.1], ['nom' => 'B', 'vH' => 10.0, 'mH' => 7.9], ['nom' => 'C', 'vH' => 10.0, 'mH' => 7.0]]]])['Boulangerie']) === 2);
verifie('mot sans objectif', !str_contains(brfMot(['trafic' => 'oui', 'clients' => 'oui', 'vendeuses' => 'presque',
    'objectifPct' => null, 'place' => null, 'top' => null, 'objectifSuivant' => null])['titre'], 'objectif'));
verifie('mot : on vise l’objectif de CA de la semaine qui commence', str_contains(brfMot(['trafic' => null, 'clients' => null,
    'objectifPct' => null, 'top' => null, 'objectifSuivant' => 8900.0])['detail'], "Cette semaine, on vise 8\u{00A0}900 €."));
verifie('mot : sans objectif de la semaine qui commence, pas de phrase', !str_contains(brfMot(['trafic' => null, 'clients' => null,
    'objectifPct' => null, 'top' => null, 'objectifSuivant' => null])['detail'], 'on vise'));
verifie('mot : la marge de la top vendeuse sans décimale', str_contains(brfMot(['trafic' => null, 'clients' => null, 'objectifPct' => null,
    'top' => ['prenom' => 'Julie', 'articles' => 1.6, 'marge' => 76.0], 'objectifSuivant' => null])['detail'], "1,60 article par ticket et 76 % de marge."));
verifie('prénom : premier mot du nom', brfPrenomDe('Julie M.', 7) === 'Julie');
verifie('prénom : sans nom → « Vendeuse », jamais le numéro', brfPrenomDe('', 141) === 'Vendeuse' && brfPrenomDe('Employé 141', 141) === 'Vendeuse');
verifie('mot : une Top sans nom ne se cite pas', !str_contains(brfPartieMot(['vendeuses' => ['lignes' => [['prenom' => 'Vendeuse', 'articles' => 3.06,
    'marge' => null, 'mot' => 'Top de la semaine', 'ton' => 'ok']]], 'trafic' => [], 'clients' => [], 'chiffres' => []])['detail'], 'Top vendeuse'));
verifie('euros', brfEuros(8900) === "8\u{00A0}900 €");
verifie('pourcent', brfPct(2.0) === '2,0 %');

echo "\nL'écran du briefing (panel/public/dashboard/briefing.js, briefing.css)\n";
$js = (string) @file_get_contents(__DIR__ . '/../public/dashboard/briefing.js');
$css = (string) @file_get_contents(__DIR__ . '/../public/dashboard/briefing.css');
$dash = (string) @file_get_contents(__DIR__ . '/../public/dashboard/dashboard.js');
$idx = (string) @file_get_contents(__DIR__ . '/../public/dashboard/index.html');
verifie('écran : module', str_contains($js, 'window.DashBriefing'));
verifie('écran : vue câblée', str_contains($dash, "'briefing'") && str_contains($dash, 'DashBriefing.racine'));
verifie('écran : chargé avant dashboard.js', str_contains($idx, 'briefing.css') && ($p = strpos($idx, 'briefing.js')) !== false && $p < (int) strpos($idx, 'src="dashboard.js"'));
verifie('écran : A4', str_contains($css, '@page') && (str_contains($css, 'size: A4') || str_contains($css, 'size:A4')));
verifie('écran : pas d’emoji ni ★', preg_match('/[\x{1F300}-\x{1FAFF}\x{2605}\x{2192}]/u', $js . $css) === 0);
verifie('écran : pas de dégradé ni d’ombre', !preg_match('/gradient|box-shadow/', $css));
verifie('écran : pas de 500/600', !preg_match('/font-weight:\s*(500|600)/', $css));
verifie('écran : jamais « ☐ » en texte', !str_contains($js . $css, "\u{2610}"));
verifie('écran : un champ par défi pour la suite (data-defi)', str_contains($js, 'data-defi'));
verifie('écran : écriture des défis (POST /dashboard/briefing/defis)', str_contains($js, "'/dashboard/briefing/defis'"));
verifie('écran : saisie limitée à 300 caractères', str_contains($js, 'maxlength="300"'));
verifie('impression : boutons et formulaires de saisie masqués', preg_match('/@media print\s*\{.*\.brf-ed-btn.*\.brf-edit.*display:\s*none/s', $css) === 1);
verifie('écran : partie indisponible dite', str_contains($js, 'Indisponible') && str_contains($js, 'indispo'));
verifie('écran : marge inconnue = « marge à venir »', str_contains($js, 'marge à venir'));

echo "\n$ok ok, $ko ko\n";
exit($ko === 0 ? 0 : 1);
