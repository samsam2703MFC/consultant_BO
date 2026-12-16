#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Tests du Briefing du lundi — l'assemblage (brfAssembler), les défis (brfDefisEcrire) et la route (brfRoute), sans
 * base, sans réseau, sans panel : chaque source du Cockpit est remplacée par une fonction d'essai déclarée AVANT le
 * require (panel/src/briefing.php ne charge aucune source lui-même : l'API les a déjà chargées quand brfRoute tourne).
 *
 *   php panel/bin/tests_briefing_assemblage.php
 *
 * Les données d'essai : le magasin 4 (« Gosselies »), un AUTRE magasin du réseau (« Halle », le 5) qui ne doit jamais
 * apparaître dans la réponse ; les réglages ne se gardent pas (setting() ne relit jamais une écriture) : un second appel
 * recompose tout, la « source muette » se voit.
 */

ob_start(); // http_response_code() de la route, sans en-têtes déjà partis

$GLOBALS['brf_test'] = ['exec' => [], 'reponses' => [], 'google_muet' => false, 'tfb_muet' => false, 'stats_muettes' => false, 'sans_budget_dec' => false, 'stats_partielles' => false, 'marge_v3' => false, 'graves' => [], 'get_vu' => []];

final class Db
{
    public static function rows(string $sql, array $a = []): array
    {
        if (str_contains($sql, 'mar_avis')) {
            return [
                ['rating' => 5, 'comment' => 'Accueil adorable, la vendeuse m’a conseillé le pain aux noix : parfait !', 'reviewed_at' => '2026-12-01 10:12:00'],
                ['rating' => 5, 'comment' => '', 'reviewed_at' => '2026-12-03 09:00:00'],
                ['rating' => 3, 'comment' => 'Plus de baguettes à 18 h 30.', 'reviewed_at' => '2026-12-06 18:40:00'],
            ];
        }
        if (str_contains($sql, 'panel_briefing_reponse')) {
            return array_values(array_filter($GLOBALS['brf_test']['reponses'], static fn ($r) => in_array($r['semaine'], array_slice($a, 1), true)));
        }
        return [];
    }
    public static function row(string $sql, array $a = []): ?array
    {
        if (str_contains($sql, 'FROM shops')) { return ['4' => ['name' => 'L’Atelier By Gosselies'], '5' => ['name' => 'Halle']][(string) ($a[0] ?? '')] ?? null; }
        return null;
    }
    public static function exec(string $sql, array $a = []): int
    {
        $GLOBALS['brf_test']['exec'][] = [$sql, $a];
        if (str_contains($sql, 'ceo_app_setting')) { $GLOBALS['brf_test']['graves'][(string) $a[0]] = json_decode((string) $a[1], true); }
        return 1;
    }
}
/** Les réglages : rien n'est gardé, un second appel relit les sources. */
function setting(string $k, mixed $d = null): mixed { return $GLOBALS['brf_test']['settings'][$k] ?? $d; }

// --- Les sources, remplacées -------------------------------------------------------------------------------------
function vsPeriodes(string $vue, string $date, int $n): array
{
    $out = [];
    $lundi = new DateTimeImmutable($date);
    for ($i = $n - 1; $i >= 0; $i--) {
        $du = $lundi->modify('-' . (7 * $i) . ' days');
        $out[] = ['lab' => 'S' . (int) $du->format('W'), 'iso' => (int) $du->format('W'), 'du' => $du->format('Y-m-d'),
            'au' => $du->modify('+6 days')->format('Y-m-d'), 'futur' => false];
    }
    return $out;
}
function vsLireMagasin(int $sid, array $periodes): array { return ['panel' => [], 'caisse' => []]; }
function vsMagasin(int $sid, array $periodes, array $lu): array
{
    $t = [1010, 1040, 995, 1075, 1060, 1090, 1100, 1130];
    $t1 = [1020, 1000, 1010, 1030, 1035, 1050, 1060, 1082];
    $ca = [7500, 7700, 7400, 7900, 7800, 8000, 8100, 8420];
    $out = [];
    foreach ($periodes as $i => $p) {
        $out[] = ['lab' => $p['lab'], 'iso' => $p['iso'], 'du' => $p['du'], 'au' => $p['au'], 'ca' => (float) $ca[$i], 'tickets' => $t[$i],
            'source' => 'panel', 'n1' => ['ca' => round($ca[$i] / 1.062, 2), 'tickets' => $t1[$i], 'source' => 'panel']];
    }
    return ['periodes' => $out, 'total' => [], 'totalN1' => [], 'n1Motif' => null, 'sources' => ['panel' => true]];
}
function resObjectifsJours(int $id, array $jours): array
{
    $j = [];
    foreach ($jours as $d) {
        $j[$d] = $GLOBALS['brf_test']['sans_budget_dec'] && $d >= '2026-12-01' ? null : ($d >= '2026-12-07' ? 8900 / 7 : 8100 / 7);
    }
    return ['jours' => $j, 'source' => 'budget', 'motif' => null];
}
/** La vue Semaine du Résultat : la ligne de chaque magasin, ses invendus en % du réalisé HORS TVA (phPnl). */
function ep_exploitation_periode(): array
{
    $GLOBALS['brf_test']['get_vu'][] = $_GET;
    $pct = ['2026-11-30' => ['4' => 2.1, '5' => 9.9], '2026-11-23' => ['4' => 2.6, '5' => 9.9]][(string) ($_GET['date'] ?? '')] ?? [];
    $l = [];
    foreach ($pct as $id => $v) { $l[] = ['shopId' => (string) $id, 'magasin' => $id === '5' ? 'Halle' : 'Gosselies', 'ouvert' => true, 'invendusPct' => $v]; }
    return ['vue' => (string) ($_GET['vue'] ?? ''), 'magasins' => $l];
}
function invLignes(int $sid, string $du, string $au, bool $lire = true): ?array { return [['du' => $du]]; }
function invBilan(int $sid, string $du, string $au, ?array $lignes): ?array
{
    return $du === '2026-11-30'
        ? ['cout' => 168.4, 'produits' => [['nom' => 'Baguette', 'pieces' => 22.0], ['nom' => 'Croissant', 'pieces' => 30.0],
            ['nom' => 'Éclair', 'pieces' => 4.0], ['nom' => 'Cramique', 'pieces' => 9.0]]]
        : ['cout' => 194.4, 'produits' => []];
}
function pvLignesJour(int $sid, string $jour, int &$cout, bool $force = false): ?array
{
    if ($GLOBALS['brf_test']['tfb_muet']) { return null; }
    if ($GLOBALS['brf_test']['marge_v3'] && $jour === '2026-12-02') {   // gravé avant la marge (v3) : ni vH, ni vCH, ni cC
        return [11 => ['t' => 25, 'l' => 40], 12 => ['t' => 20, 'l' => 30]];
    }
    if ($jour >= '2026-11-30') {   // la semaine briefée : Julie (Top), Sofia, Mélanie (nouvelle), une caisse sans vendeuse
        return [11 => ['t' => 25, 'l' => 40, 'vH' => 300.0, 'vCH' => 300.0, 'cC' => 72.0],
            12 => ['t' => 20, 'l' => 30, 'vH' => 250.0, 'vCH' => 250.0, 'cC' => 72.5],
            13 => ['t' => 5, 'l' => 6, 'vH' => 40.0, 'vCH' => 0.0, 'cC' => 0.0],
            0 => ['t' => 3, 'l' => 3, 'vH' => 10.0, 'vCH' => 10.0, 'cC' => 3.0]];
    }
    return [11 => ['t' => 24, 'l' => 36, 'vH' => 290.0, 'vCH' => 290.0, 'cC' => 75.0],
        12 => ['t' => 21, 'l' => 30, 'vH' => 240.0, 'vCH' => 240.0, 'cC' => 70.0]];
}
function motReglage(string $cle, mixed $defaut = null): mixed { return $defaut; }
function venteCrossTarget(array $cfg, string $shop, string $m): ?float { return $shop === '4' ? 1.5 : null; }
function venteEmployes(): array
{
    return [11 => ['nom' => 'Julie M.', 'shop' => '4'], 12 => ['nom' => 'Sofia B.', 'shop' => '4'], 13 => ['nom' => 'Mélanie', 'shop' => '4'],
        21 => ['nom' => 'Halle Vendeuse', 'shop' => '5']];
}
function venteEmployesConnus(array $ids): array { $GLOBALS['brf_test_connus'] = $ids; return venteEmployes(); }
function reputationFiche(string $shopId): ?array
{
    if ($GLOBALS['brf_test']['google_muet']) { return null; }
    return ['id' => $shopId, 'nom' => 'Gosselies', 'note' => 4.6, 'avis' => 312];
}
function reputationCible(): float { return 4.5; }
function ep_stats_ventes(): array
{
    $GLOBALS['brf_test']['get_vu'][] = $_GET;
    if ($GLOBALS['brf_test']['stats_muettes']) { return ['error' => 'compte panel non configuré']; }
    return ['produits' => ['complet' => !$GLOBALS['brf_test']['stats_partielles'], 'aSuivre' => $GLOBALS['brf_test']['stats_partielles']], 'categories' => [
        ['nom' => 'Pains', 'groupe' => 'Boulangerie · Pains', 'produits' => [
            ['nom' => 'Pain aux noix', 'vHt' => 100.0, 'mHt' => 81.0], ['nom' => 'Pain épeautre', 'vHt' => 100.0, 'mHt' => 79.0],
            ['nom' => 'Baguette', 'vHt' => 400.0, 'mHt' => 200.0]]],
        ['nom' => 'Viennoiseries', 'groupe' => 'Viennoiserie', 'produits' => [
            ['nom' => 'Pain au chocolat', 'vHt' => 50.0, 'mHt' => 39.0], ['nom' => 'Couque au beurre', 'vHt' => 50.0, 'mHt' => null]]],
    ]];
}
function ep_ventes_reseau(): array
{
    $GLOBALS['brf_test']['get_vu'][] = $_GET;
    $m = static fn (string $id, string $nom, float $a, float $a1, float $b, float $b1) => ['id' => $id, 'nom' => $nom, 'periodes' => [
        ['ca' => $a, 'source' => 'panel', 'n1' => ['ca' => $a1]], ['ca' => $b, 'source' => 'panel', 'n1' => ['ca' => $b1]]]];
    return ['magasins' => [
        $m('5', 'Halle', 10000, 9000, 10000, 9000),        // +11,1 % les deux semaines
        $m('4', 'L’Atelier By Gosselies', 8000, 8000, 8420, 7928),   // 0 % puis +6,2 %
        $m('6', 'Sombreffe', 5000, 4500, 5000, 5000),     // +11,1 % puis 0 %
        ['id' => '7', 'nom' => 'Quaregnon', 'periodes' => [['ca' => 3000, 'source' => 'panel', 'n1' => null], ['ca' => 3000, 'source' => 'panel', 'n1' => null]]],
        // Un magasin muet ces deux semaines (ni panel ni caisse) mais qui a un N-1 : il ne compte pas, ni à −100 %.
        ['id' => '8', 'nom' => 'Sans source', 'periodes' => [['ca' => 0, 'source' => null, 'n1' => ['ca' => 4000]], ['ca' => 0, 'source' => null, 'n1' => ['ca' => 4000]]]],
    ]];
}

require __DIR__ . '/../../shared/src/ventes_garde.php';
require __DIR__ . '/../src/briefing.php';

$ok = 0; $ko = 0;
function verifie(string $nom, bool $cond, string $detail = ''): void
{
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok  $nom\n"; }
    else { $ko++; echo "  KO  $nom" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}

echo "L'assemblage du briefing\n";
$_GET = ['shop' => '4', 'mien' => 'oui'];
$b = brfAssembler(4, '2026-12-03', '2026-12-09');
$json = json_encode($b, JSON_UNESCAPED_UNICODE);
verifie('assemblage semaine', $b['semaine']['du'] === '2026-11-30' && $b['semaine']['suivante']['du'] === '2026-12-07');
verifie('assemblage parties', isset($b['trafic'], $b['clients'], $b['vendeuses'], $b['aPousser'], $b['defis']));
verifie('assemblage pas d’autre magasin', !str_contains($json, 'Halle') && !str_contains($json, 'Sombreffe') && !str_contains($json, 'Quaregnon'), $json);
verifie('assemblage $_GET rendu', $_GET === ['shop' => '4', 'mien' => 'oui']);
verifie('12 semaines permises', count($b['permises']) === 12 && $b['permises'][0] === '2026-11-30');
verifie('en-tête : le nom du magasin', $b['entete']['magasin'] === 'L’Atelier By Gosselies');
verifie('en-tête : place 2 sur 3, 3 la semaine d’avant', ($b['entete']['place'] ?? null) === ['rang' => 2, 'sur' => 3, 'avant' => 3], json_encode($b['entete']));
verifie('trafic : la semaine et l’écart', $b['trafic']['tickets'] === 1130 && $b['trafic']['n1'] === 1082 && $b['trafic']['ecart'] === 48
    && $b['trafic']['ecartPct'] === 4.4 && $b['trafic']['reponse'] === 'oui', json_encode($b['trafic']));
verifie('trafic : 8 semaines, 6 au-dessus', count($b['trafic']['semaines']) === 8 && $b['trafic']['auDessus'] === 6 && $b['trafic']['sur'] === 8
    && $b['trafic']['semaines'][7] === ['iso' => '2026-W49', 'tickets' => 1130, 'n1' => 1082]);
$c = $b['chiffres'];
verifie('chiffres : objectif', $c['objectifCible'] === 8100.0 && $c['objectifRealise'] === 8420.0 && $c['objectifPct'] === 104.0
    && $c['objectifSuivant'] === 8900.0, json_encode($c));
verifie('chiffres : CA vs N-1', $c['caN1Pct'] === 6.2);
verifie('chiffres : poubelles en % du chiffre HORS TVA, celui de la vue Semaine, et écart en points', $c['poubellesPct'] === 2.1 && $c['poubellesEcart'] === -0.5, json_encode($c));
verifie('chiffres : la vue Semaine lue pour la semaine et celle d’avant', in_array(['vue' => 'semaine', 'date' => '2026-11-30'], $GLOBALS['brf_test']['get_vu'], true)
    && in_array(['vue' => 'semaine', 'date' => '2026-11-23'], $GLOBALS['brf_test']['get_vu'], true));
verifie('chiffres : rien d’un autre magasin', !str_contains($json, '9.9'));
verifie('chiffres : les 3 plus jetés (pièces)', array_column($c['poubellesTop'], 'nom') === ['Croissant', 'Baguette', 'Cramique']);
$cl = $b['clients'];
verifie('clients : note, avis, semaine', $cl['note'] === 4.6 && $cl['avis'] === 312 && $cl['semaineN'] === 3 && $cl['semaineMoyenne'] === 4.3, json_encode($cl));
verifie('clients : meilleur avis avec texte, et le plus bas', $cl['meilleur']['note'] === 5 && str_contains($cl['meilleur']['texte'], 'pain aux noix')
    && $cl['meilleur']['jour'] === 'mardi' && $cl['plusBas']['note'] === 3 && $cl['plusBas']['jour'] === 'dimanche');
verifie('clients : avis ≤ 3 → presque', $cl['reponse'] === 'presque');
$v = $b['vendeuses'];
verifie('vendeuses : objectif et marge du magasin', $v['objectif'] === 1.5 && $v['margeMagasin'] !== null, json_encode($v));
verifie('vendeuses : prénom, articles, marge, mot — rien d’autre', array_keys($v['lignes'][0]) === ['prenom', 'articles', 'marge', 'mot', 'ton'], json_encode($v['lignes'][0]));
verifie('vendeuses : les noms inconnus sont relus au panel (venteEmployesConnus, vendeuses de la semaine)',
    ($ids = $GLOBALS['brf_test_connus'] ?? null) !== null && !in_array(0, $ids, true) && in_array(11, $ids, true), json_encode($ids));
verifie('vendeuses : prénom seul (premier mot)', $v['lignes'][0]['prenom'] === 'Julie' && !str_contains($json, 'Julie M.'));
verifie('vendeuses : aucun euro', !preg_match('/"(vH|vCH|cC|ca)"/', json_encode($v)));
verifie('vendeuses : la caisse sans vendeuse n’est pas une ligne', !in_array('', array_column($v['lignes'], 'prenom'), true)
    && array_column($v['lignes'], 'prenom') === ['Julie', 'Sofia', 'Mélanie']);
verifie('vendeuses : absente la semaine d’avant → Bienvenue', $v['lignes'][2]['mot'] === 'Bienvenue !' && $v['lignes'][0]['mot'] === 'Top de la semaine');
verifie('vendeuses : articles du magasin', $v['articles'] === round((40 + 30 + 6 + 3) * 7 / ((25 + 20 + 5 + 3) * 7), 2));
verifie('à pousser : 2 par famille, familles par CA', $b['aPousser']['familles'][0]['famille'] === 'Boulangerie'
    && array_column($b['aPousser']['familles'][0]['produits'], 'nom') === ['Pain aux noix', 'Pain épeautre'] && count($b['aPousser']['familles']) === 2);
verifie('à pousser : le magasin et la semaine demandés à ep_stats_ventes', in_array(['shop' => '4', 'vue' => 'semaine', 'date' => '2026-11-30'], $GLOBALS['brf_test']['get_vu'], true));
verifie('le mot de la semaine', str_starts_with($b['mot']['titre'], 'Bravo l’équipe') && str_contains($b['mot']['detail'], 'Julie')
    && str_contains($b['mot']['detail'], "Cette semaine, on vise 8\u{00A0}900 €."), json_encode($b['mot']));
verifie('gardé complet : rien de partiel', ($GLOBALS['brf_test']['graves']['brf:4:2026-11-30']['incomplet'] ?? null) === false);
verifie('défis : trois, valeur de la semaine briefée', count($b['defis']) === 3 && $b['defis'][0]['cle'] === 'trafic' && $b['defis'][0]['valeur'] === 1130
    && $b['defis'][1]['valeur'] === 4.3 && $b['defis'][2]['valeur'] === $v['articles'], json_encode($b['defis']));

echo "\nUne source muette\n";
$GLOBALS['brf_test']['google_muet'] = true;   // reputationFiche → null
$b = brfAssembler(4, '2026-12-03', '2026-12-09');
verifie('assemblage source muette', !empty($b['clients']['indispo']) && empty($b['trafic']['indispo']));
verifie('source muette : la raison est dite', is_string($b['clients']['raison'] ?? null) && $b['clients']['raison'] !== '');
verifie('source muette : les autres s’affichent', empty($b['vendeuses']['indispo']) && empty($b['chiffres']['indispo']) && empty($b['aPousser']['indispo']));
verifie('source muette : défi Google sans valeur', $b['defis'][1]['valeur'] === null);
$GLOBALS['brf_test']['google_muet'] = false;
$GLOBALS['brf_test']['tfb_muet'] = true;         // pvLignesJour → null : TF Buddy muet
$GLOBALS['brf_test']['stats_muettes'] = true;    // ep_stats_ventes → error
$b = brfAssembler(4, '2026-12-03', '2026-12-09');
verifie('TF Buddy muet : vendeuses indisponibles, raison dite', !empty($b['vendeuses']['indispo']) && str_contains((string) $b['vendeuses']['raison'], 'TF Buddy'));
verifie('statistiques muettes : à pousser indisponible, raison dite', !empty($b['aPousser']['indispo']) && str_contains((string) $b['aPousser']['raison'], 'compte panel'));
verifie('deux sources muettes : trafic, clients, chiffres, mot s’affichent', empty($b['trafic']['indispo']) && empty($b['clients']['indispo'])
    && empty($b['chiffres']['indispo']) && empty($b['mot']['indispo']) && $b['defis'][2]['valeur'] === null);
$GLOBALS['brf_test']['tfb_muet'] = false;
$GLOBALS['brf_test']['stats_muettes'] = false;

echo "\nObjectif partiel (une semaine à cheval sur deux mois, budget de décembre manquant)\n";
$GLOBALS['brf_test']['sans_budget_dec'] = true;
$b = brfAssembler(4, '2026-12-03', '2026-12-09');
$c = $b['chiffres'];
verifie('objectif partiel : pas d’objectif, pas de %', $c['objectifCible'] === null && $c['objectifPct'] === null && $c['objectifSuivant'] === null, json_encode($c));
verifie('objectif partiel : la raison nomme le mois', str_contains((string) ($c['raisons']['objectif'] ?? ''), 'décembre'), json_encode($c['raisons'] ?? null));
verifie('objectif partiel : le mot ne dit pas « objectif atteint » ni « on vise »', !str_contains($b['mot']['titre'], 'objectif') && !str_contains($b['mot']['detail'], 'on vise'), json_encode($b['mot']));
verifie('objectif partiel : gardé incomplet', ($GLOBALS['brf_test']['graves']['brf:4:2026-11-30']['incomplet'] ?? null) === true);
$GLOBALS['brf_test']['sans_budget_dec'] = false;

echo "\nDonnées partielles : jamais gardées pour de bon\n";
$GLOBALS['brf_test']['stats_partielles'] = true;
$b = brfAssembler(4, '2026-12-03', '2026-12-09');
verifie('statistiques partielles : à pousser marqué partiel', !empty($b['aPousser']['partiel']) && empty($b['aPousser']['indispo']));
verifie('statistiques partielles : gardé incomplet', ($GLOBALS['brf_test']['graves']['brf:4:2026-11-30']['incomplet'] ?? null) === true);
$GLOBALS['brf_test']['stats_partielles'] = false;
verifie('une réponse incomplète vieille de 11 minutes ne sert plus, même la semaine close depuis longtemps',
    !brfCacheValable(['version' => BRF_CACHE_VERSION, 'quand' => time() - 660, 'incomplet' => true, 'v' => []], '2026-01-04'));
verifie('une réponse complète lue 7 jours après la fin sert pour de bon',
    brfCacheValable(['version' => BRF_CACHE_VERSION, 'quand' => strtotime('2026-01-20'), 'incomplet' => false, 'v' => []], '2026-01-04'));
verifie('vendeuses : un jour non lu rend la réponse incomplète', brfIncomplet(['vendeuses' => ['joursManquants' => 1, 'partiel' => true]]) === true);
verifie('chiffres : poubelles non lues rendent la réponse incomplète', brfIncomplet(['chiffres' => ['raisons' => ['poubelles' => 'invendus non lus au panel']]]) === true);

echo "\nLa marge des vendeuses sur des jours gravés avant la marge\n";
$GLOBALS['brf_test']['marge_v3'] = true;
$b = brfAssembler(4, '2026-12-03', '2026-12-09');
verifie('marge partielle : le jour sans marge est compté', ($b['vendeuses']['margeJoursManquants'] ?? null) === 1 && !empty($b['vendeuses']['partiel']), json_encode($b['vendeuses']));
verifie('marge partielle : gardé incomplet (dix minutes)', ($GLOBALS['brf_test']['graves']['brf:4:2026-11-30']['incomplet'] ?? null) === true);
$GLOBALS['brf_test']['marge_v3'] = false;

echo "\nSans objectif d’articles : la semaine d’avant sert d’objectif\n";
$semB = brfSemaine('2026-12-03', '2026-12-09');
$relB = ['jours' => [[11 => ['t' => 30, 'l' => 36, 'vH' => 100.0, 'vCH' => 100.0, 'cC' => 20.0]]], 'manque' => 0,
    'avant' => [[11 => ['t' => 30, 'l' => 45, 'vH' => 100.0, 'vCH' => 100.0, 'cC' => 30.0]]], 'manqueAvant' => 0];
$vB = brfPartieVendeuses(5, $semB, $relB);   // le magasin 5 n'a pas d'objectif d'articles (venteCrossTarget → null)
verifie('sans objectif, articles en baisse, marge en hausse → pas « Oui »', $vB['objectif'] === null && $vB['reponse'] === 'presque', json_encode($vB));
$vB = brfPartieVendeuses(5, $semB, ['avant' => [], 'manqueAvant' => 7] + $relB);
verifie('sans objectif ni semaine d’avant → aucune réponse', $vB['reponse'] === null, json_encode($vB));

echo "\nLes défis\n";
$GLOBALS['brf_test']['reponses'] = [
    ['semaine' => '2026-12-07', 'question' => 'trafic', 'texte' => 'Une dégustation de pain aux noix le samedi matin.', 'cible' => '1180.00'],
    ['semaine' => '2026-11-30', 'question' => 'trafic', 'texte' => 'Flyers au marché.', 'cible' => null],
];
$b = brfAssembler(4, '2026-12-03', '2026-12-09');
verifie('défis : la réponse de la semaine qui commence', $b['defis'][0]['texte'] === 'Une dégustation de pain aux noix le samedi matin.' && $b['defis'][0]['cible'] === 1180.0);
verifie('défis : ce qu’a donné la semaine briefée', ($b['defis'][0]['avant']['texte'] ?? null) === 'Flyers au marché.' && $b['defis'][0]['avant']['valeur'] === 1130);
verifie('défis : sans réponse, texte vide', $b['defis'][2]['texte'] === '' && $b['defis'][2]['avant'] === null);
$GLOBALS['brf_test']['settings']['brfQuestions'] = [['cle' => 'trafic', 'titre' => 'Le trafic', 'indicateur' => 'clients', 'cible' => 1100],
    ['cle' => 'clients', 'titre' => 'Les clients', 'indicateur' => 'google', 'cible' => 4.5]];
$GLOBALS['brf_test']['reponses'] = [['semaine' => '2026-12-07', 'question' => 'trafic', 'texte' => 'Texte seul', 'cible' => null],
    ['semaine' => '2026-12-07', 'question' => 'clients', 'texte' => '', 'cible' => '4.80']];
$b2 = brfAssembler(4, '2026-12-03', '2026-12-09');
verifie('défis : cibleSaisie null quand seule la cible du réseau existe (la barre garde la cible du réseau)', $b2['defis'][0]['cibleSaisie'] === null && $b2['defis'][0]['cible'] === 1100.0);
verifie('défis : cibleSaisie = la valeur enregistrée, même sans texte', $b2['defis'][1]['cibleSaisie'] === 4.8 && $b2['defis'][1]['cible'] === 4.8);
$GLOBALS['brf_test']['settings'] = [];
verifie('questions par défaut', array_column(brfQuestions(), 'cle') === ['trafic', 'clients', 'vendeuses']);
verifie('défis : clé inconnue refusée', brfDefisEcrire(4, '2026-12-07', ['inconnue' => ['texte' => 'x']], 'Sam', '2026-12-09')['ok'] === false);
verifie('défis : pas un lundi refusé', brfDefisEcrire(4, '2026-12-08', ['trafic' => ['texte' => 'x']], 'Sam', '2026-12-09')['ok'] === false);
verifie('défis : lundi trop ancien refusé', brfDefisEcrire(4, '2026-11-30', ['trafic' => ['texte' => 'x']], 'Sam', '2026-12-09')['ok'] === false);
verifie('défis : lundi dans deux semaines refusé', brfDefisEcrire(4, '2026-12-21', ['trafic' => ['texte' => 'x']], 'Sam', '2026-12-09')['ok'] === false);
$r = brfDefisEcrire(4, '2026-12-14', ['trafic' => ['texte' => str_repeat('é', 400), 'cible' => '1 180'], 'vendeuses' => ['texte' => ' Avec ceci ? ', 'cible' => '1,50']], 'Sam', '2026-12-09');
$ins = array_values(array_filter($GLOBALS['brf_test']['exec'], static fn ($e) => str_contains($e[0], 'INSERT INTO panel_briefing_reponse') && $e[1][1] === '2026-12-14'));
verifie('défis : la semaine suivante acceptée', $r['ok'] === true && count($ins) === 2, json_encode($r));
verifie('défis : remplace (ON DUPLICATE KEY UPDATE)', str_contains($ins[0][0] ?? '', 'ON DUPLICATE KEY UPDATE'));
verifie('défis : texte rogné à 300', mb_strlen((string) $ins[0][1][3]) === 300);
verifie('défis : cible numérique', $ins[0][1][4] === 1180.0 && $ins[1][1][4] === 1.5 && $ins[1][1][3] === 'Avec ceci ?', json_encode($ins));
verifie('défis : table créée', (bool) array_filter($GLOBALS['brf_test']['exec'], static fn ($e) => str_contains($e[0], 'CREATE TABLE IF NOT EXISTS panel_briefing_reponse')));

echo "\nLa route\n";
http_response_code(200);
$_GET = [];
$r = brfRoute('GET', '/dashboard/briefing');
verifie('route : sans shop → 400', http_response_code() === 400 && isset($r['error']));
http_response_code(200);
verifie('route : hors du module → null', brfRoute('GET', '/dashboard/analyse/periode') === null);
$_GET = ['shop' => '4', 'date' => '2020-01-01'];
$r = brfRoute('GET', '/dashboard/briefing');
$permises = brfSemainesPermises(date('Y-m-d'));
verifie('route : date hors des 12 semaines → la plus proche', ($r['semaine']['du'] ?? '') === end($permises), json_encode($r['semaine'] ?? null));
$_GET = ['shop' => '4', 'date' => '2099-01-01'];
$r = brfRoute('GET', '/dashboard/briefing');
verifie('route : date future → la semaine passée', ($r['semaine']['du'] ?? '') === $permises[0]);

echo "\n$ok ok, $ko ko\n";
exit($ko === 0 ? 0 : 1);
