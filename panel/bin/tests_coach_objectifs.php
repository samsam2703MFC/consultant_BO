#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Tests des objectifs 2026 des coachs et des propositions de prix face à la concurrence — sans base, sans réseau,
 * sans clé.
 *
 *   php bin/tests_coach_objectifs.php
 *
 * Les calculs sont purs (coCible, coEtat, coMenus, coCorrespond, coPropositions) ; l'assistant tourne sur un faux
 * modèle pour vérifier que le Spécialiste vente reçoit ses objectifs, leur état et l'outil prix_a_monter, et le réglage
 * du cockpit sur une base factice.
 */

// --- doublures -----------------------------------------------------------------------
final class Db
{
    public static array $ecrit = [];
    public static function rows(string $sql, array $a = []): array { return []; }
    public static function row(string $sql, array $a = []): ?array { return null; }
    public static function exec(string $sql, array $a = []): int { self::$ecrit[] = [$sql, $a]; return 0; }
}
final class PanelApi
{
    public static function configured(): bool { return false; }
    public static function get(string $p): mixed { return null; }
}
final class Anthropic
{
    public static function config(): array { return ['cle' => 'cle-de-test', 'espace' => '']; }
}
$REGLAGES = [];
function setting(string $k, mixed $d = null): mixed { global $REGLAGES; return $REGLAGES[$k] ?? ($k === 'assistantSel' ? str_repeat('a', 32) : $d); }
$BODY = [];
function body(): array { global $BODY; return $BODY; }

require __DIR__ . '/../src/assistant_magasin.php';

$ok = 0; $ko = 0;
function verifie(string $nom, bool $cond, string $detail = ''): void
{
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok  $nom\n"; }
    else { $ko++; echo "  KO  $nom" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}

echo "Les cibles saisies\n";
verifie('« 40 » et « 12,5 % » se lisent', coCible('foodCost', '40') === 40.0 && coCible('personnel', '12,5 %') === 12.5);
verifie('vide, illisible ou hors bornes : null', coCible('foodCost', '') === null && coCible('foodCost', 'abc') === null && coCible('foodCost', 140) === null && coCible('articles', 25) === null);
verifie('un panier en euros', coCible('panier', '13,50 €') === 13.5);
$N = coObjectifsNormaux(['foodCost' => 40, 'inconnu' => 3]);
verifie('toutes les clés présentes, l’inconnue écartée', array_keys($N) === array_keys(CO_OBJECTIFS) && $N['foodCost'] === 40.0 && $N['menus'] === null && !isset($N['inconnu']), json_encode($N));
verifie('une cible dite à l’oral', coCibleTexte('foodCost', 40.0) === '40 % au plus' && coCibleTexte('panier', 13.5) === '13,5 € au moins' && coCibleTexte('articles', 3.0) === '3 au moins');

echo "Le Spécialiste vente porte ses objectifs\n";
// Un agent de l'équipe, Troop muet (les douze restent, sans humeur).
$agent = static fn (string $id): array => agtChoisir($id, 'x', 4, static fn () => [0, null]);
$C = amCoachs();
verifie('le Spécialiste vente part avec 40 % de food cost, 17 % de personnel, 25 % de clients scannés, 15 % de menus, 3,6 articles et 13 € de panier', $C['vente']['objectifs']['foodCost'] === 40.0 && $C['vente']['objectifs']['personnel'] === 17.0 && $C['vente']['objectifs']['clientsScannes'] === 25.0 && $C['vente']['objectifs']['menus'] === 15.0 && $C['vente']['objectifs']['articles'] === 3.6 && $C['vente']['objectifs']['panier'] === 13.0, json_encode($C['vente']['objectifs']));
verifie('le métier du Spécialiste vente, seul : plus de Mr. Pierre ni de Coach (18/12/2026)', array_keys($C) === ['vente'] && $C['vente']['nom'] === 'Spécialiste vente' && !function_exists('amPersona'));
$P = amPersonaVente();
verifie('le métier du Spécialiste vente dit ses objectifs et son levier', str_contains($P, 'Food cost : 40 % au plus') && str_contains($P, 'Frais de personnel : 17 % au plus') && str_contains($P, 'Clients scannés : 25 % au moins') && str_contains($P, 'Menus et formules : 15 % au moins') && str_contains($P, 'prix_a_monter'), $P);

echo "L'état des objectifs face aux mesures du magasin\n";
$mes = [
    'foodCost' => ['moisEnCours' => 43.0, 'moisDernier' => 41.5, 'periode' => 'du 1 au 18', 'base' => ['ca' => 30000.0]],
    'personnel' => ['moisEnCours' => null, 'moisDernier' => 16.2, 'base' => ['ca' => 30000.0], 'baseMoisDernier' => ['ca' => 52000.0]],
    'clientsScannes' => ['moisEnCours' => 18.0, 'base' => ['tickets' => 9000]],
    'menus' => ['moisEnCours' => null, 'moisDernier' => null, 'motif' => 'premier jour du mois'],
];
$E = coEtat(['foodCost' => 40.0, 'personnel' => 17.0, 'clientsScannes' => 30.0, 'menus' => 8.0, 'panier' => null], $mes);
verifie('quatre cibles posées, quatre lignes', count($E) === 4, json_encode($E));
verifie('food cost : 43 % pour 40 %, 3 points, manqué', $E[0]['valeur'] === 43.0 && $E[0]['ecart'] === '3 points' && $E[0]['atteint'] === false, json_encode($E[0]));
verifie('food cost : environ 900 € de coût matière en trop', str_contains((string) $E[0]['ceQueVautLEcart'], '900 €'), (string) ($E[0]['ceQueVautLEcart'] ?? ''));
verifie('personnel : le mois dernier quand le mois en cours manque, tenu', $E[1]['valeur'] === 16.2 && $E[1]['atteint'] === true && str_starts_with($E[1]['periode'], 'mois dernier'), json_encode($E[1]));
verifie('clients scannés : 1 080 tickets de plus à rattacher', $E[2]['atteint'] === false && str_contains((string) $E[2]['ceQueVautLEcart'], '1 080 tickets'), json_encode($E[2]));
$E2 = coEtat(['foodCost' => 40.0, 'menus' => 10.0, 'clientsScannes' => 30.0], ['foodCost' => ['moisEnCours' => 41.0], 'menus' => ['moisEnCours' => 25.4], 'clientsScannes' => ['moisEnCours' => 18.0, 'fenetre' => '90 derniers jours']]);
verifie('les écarts à la belge : « 1 point », « 15,4 points »', $E2[0]['ecart'] === '1 point' && $E2[2]['ecart'] === '15,4 points', json_encode($E2));
verifie('une mesure sur sa fenêtre la dit telle quelle', $E2[1]['periode'] === '90 derniers jours', json_encode($E2[1]));
verifie('menus : pas mesurable, avec la raison', str_contains((string) ($E[3]['etat'] ?? ''), 'premier jour du mois'), json_encode($E[3]));
verifie('aucune cible : aucun état', coEtat(coObjectifsNormaux([]), $mes) === []);

echo "La part des menus\n";
$prods = [[1, 0, 'Menu midi', 40, 360.0, 0, 0], [2, 0, 'Croissant', 900, 990.0, 0, 0], [3, 0, 'Sandwich jambon', 100, 450.0, 0, 0], [4, 0, 'Formule petit-déj', 20, 200.0, 0, 0]];
$M = coMenus($prods, [3 => ['cat' => 'Sandwichs']]);
verifie('« menu » et « formule » dans le nom : 28 % du CA', $M['pct'] === 28.0 && $M['caMenus'] === 560.0 && $M['produits'] === ['Menu midi', 'Formule petit-déj'], json_encode($M));
$M2 = coMenus($prods, [3 => ['cat' => 'Menus du midi']]);
verifie('la catégorie compte aussi : 50,5 %', $M2['pct'] === 50.5, json_encode($M2));
$M3 = coMenus([[2, 0, 'Croissant', 900, 990.0, 0, 0]], []);
verifie('sans menu : 0 %, et la note le dit', $M3['pct'] === 0.0 && str_contains($M3['note'], 'aucun produit'), json_encode($M3));
verifie('sans vente : null', coMenus([], [])['pct'] === null);

echo "Le rapprochement des relevés (règles de l'onglet Concurrence)\n";
$croissant = ['id' => 10, 'nom' => 'Croissant'];
verifie('« Croissant beurre » porte notre croissant', coCorrespond($croissant, ['produit' => 'Croissant beurre']));
verifie('« Mini croissant » et « Croissant jambon » ne le portent pas', !coCorrespond($croissant, ['produit' => 'Mini croissant']) && !coCorrespond($croissant, ['produit' => 'Croissant jambon fromage']));
verifie('le lien posé dans TFBuddy suffit', coCorrespond($croissant, ['produit' => 'Boterkoek', 'monProduit' => 10]));
$pac = ['id' => 11, 'nom' => 'Pain au chocolat'];
verifie('« Chocolat » (relevé court) porte le pain au chocolat, pas « Chocolat nappé »', coCorrespond($pac, ['produit' => 'Chocolat']) && !coCorrespond($pac, ['produit' => 'Chocolat nappé']));
$eclair = ['id' => 12, 'nom' => 'Éclair au café'];
verifie('hors règle : tous les mots qui comptent', coCorrespond($eclair, ['produit' => 'Eclair café']) && !coCorrespond($eclair, ['produit' => 'Eclair chocolat']));
verifie('un cougnou ne compare pas une brioche', !coCorrespond(['id' => 13, 'nom' => 'Brioche sucre'], ['produit' => 'Cougnou brioche']));
verifie('les supermarchés se reconnaissent au type ou à l’enseigne', coEstGms(['type' => 'GMS']) && coEstGms(['concurrent' => 'Delhaize Wavre']) && !coEstGms(['type' => 'Artisan', 'concurrent' => 'Boulangerie Dupont']));

echo "Les propositions : la médiane, et un lot au prix actuel\n";
$produits = [
    ['id' => 10, 'nom' => 'Croissant', 'cat' => 'Viennoiserie', 'prixTtc' => 1.10, 'prixHt' => 1.04, 'cout' => 0.42],
    ['id' => 11, 'nom' => 'Pain au chocolat', 'cat' => 'Viennoiserie', 'prixTtc' => 1.60, 'prixHt' => 1.51, 'cout' => 0.50],
    ['id' => 12, 'nom' => 'Éclair au café', 'cat' => 'Pâtisserie', 'prixTtc' => 3.20, 'prixHt' => 3.02, 'cout' => 0.90],
    ['id' => 14, 'nom' => 'Tarte aux pommes', 'cat' => 'Tartes', 'prixTtc' => 14.00, 'prixHt' => 13.21, 'cout' => 4.0],
    ['id' => 15, 'nom' => 'Pistolet', 'cat' => 'Pains', 'prixTtc' => 0.50, 'prixHt' => 0.47, 'cout' => 0.12],
    ['id' => 16, 'nom' => 'Baguette', 'cat' => 'Pains', 'prixTtc' => 2.00, 'prixHt' => 1.89, 'cout' => 0.40],
];
$a = static fn (string $p, float $prix, string $c = 'Boulangerie A', string $t = 'Artisan', ?float $promo = null) => ['produit' => $p, 'concurrent' => $c, 'type' => $t, 'prix' => $prix, 'promo' => $promo, 'monProduit' => null];
$releves = [
    $a('Croissant', 1.20), $a('Croissant beurre', 1.30, 'B'), $a('Croissant', 1.40, 'C'), $a('Croissant', 0.79, 'Delhaize', 'GMS'),
    $a('Chocolat', 1.70, 'B'), $a('Pain au chocolat', 1.65, 'C'),   // médiane 1,675 : à moins de 5 % — au prix du marché
    $a('Eclair café', 3.90), $a('Eclair café', 4.10, 'B'), $a('Eclair café', 3.50, 'C', 'Artisan', 3.70),   // promo 3,70 : médiane 3,90
    $a('Tarte aux pommes', 19.0), $a('Tarte aux pommes', 21.0, 'B'),
    $a('Pistolet', 0.65), $a('Pistolet', 0.60, 'B'), $a('Pistolet', 0.70, 'C'),
    $a('Baguette', 2.60),   // un seul relevé : pas de proposition
];
$volumes = [10 => ['q' => 2400, 'v' => 2640.0], 11 => ['q' => 1500, 'v' => 2400.0], 12 => ['q' => 300, 'v' => 960.0], 14 => ['q' => 40, 'v' => 560.0], 15 => ['q' => 3000, 'v' => 1500.0], 16 => ['q' => 600, 'v' => 1200.0]];
$R = coPropositions($produits, $releves, $volumes);
$par = array_column($R['propositions'], null, 'produit');
verifie('quatre produits sous le marché', count($R['propositions']) === 4 && isset($par['Croissant'], $par['Éclair au café'], $par['Tarte aux pommes'], $par['Pistolet']), json_encode(array_keys($par)));
verifie('le pain au chocolat est au prix du marché, la baguette n’a qu’un relevé', $R['auPrixDuMarche'] === 1 && $R['unSeulReleve'] === 1, json_encode($R));
$c = $par['Croissant'];
verifie('croissant : médiane des boulangeries 1,30 € (le supermarché écarté)', $c['medianeBoulangeries'] === 1.3 && $c['releves'] === 3, json_encode($c));
verifie('croissant : 1,10 € → 1,30 €, 4 pour 4,40 €', $c['prixPropose'] === 1.3 && $c['lot']['pieces'] === 4 && $c['lot']['prix'] === 4.4 && str_starts_with($c['lot']['dit'], '4 pour 4,40 €'), json_encode($c));
verifie('croissant : jusqu’à 480 € sur la période, food cost du produit 40,4 % → 34,2 %', $c['gainMaxSurLaPeriode'] === 480.0 && $c['foodCostProduit'] === ['avant' => 40.4, 'apres' => 34.2], json_encode($c));
$e = $par['Éclair au café'];
verifie('éclair : le prix payé en promo compte, médiane 3,90 €, lot de 2 à 6,40 €', $e['medianeBoulangeries'] === 3.9 && $e['prixPropose'] === 3.9 && $e['lot']['pieces'] === 2 && $e['lot']['prix'] === 6.4, json_encode($e));
verifie('pistolet : lot de 6 à 3,00 €', $par['Pistolet']['lot']['pieces'] === 6 && $par['Pistolet']['lot']['prix'] === 3.0 && $par['Pistolet']['prixPropose'] === 0.65, json_encode($par['Pistolet']));
verifie('tarte : 20 € proposés, pas de lot au-delà de 8 €', $par['Tarte aux pommes']['prixPropose'] === 20.0 && $par['Tarte aux pommes']['lot'] === null);
verifie('la plus rentable d’abord', $R['propositions'][0]['produit'] === 'Croissant', $R['propositions'][0]['produit']);
$R2 = coPropositions([['id' => 10, 'nom' => 'Croissant', 'prixTtc' => 1.10, 'prixHt' => 1.04, 'cout' => 0.42]], [$a('Croissant', 1.27), $a('Croissant', 1.27, 'B')], [10 => ['q' => 10, 'v' => 11.0]]);
verifie('le prix proposé ne dépasse jamais la médiane : 1,27 € → 1,25 €', $R2['propositions'][0]['prixPropose'] === 1.25, json_encode($R2));
$R3 = coPropositions([['id' => 10, 'nom' => 'Croissant', 'prixTtc' => 1.10, 'prixHt' => 1.04, 'cout' => 0.42]], [$a('Croissant', 1.30), $a('Croissant', 1.40, 'B')], []);
verifie('un produit qui ne s’est pas vendu ne se propose pas', $R3['propositions'] === []);
$R4 = coPropositions([['id' => 14, 'nom' => 'Tarte aux pommes 6 pers.', 'prixTtc' => 14.0, 'prixHt' => 13.21, 'cout' => 4.0]], [$a('Tarte aux pommes', 19.0), $a('Tarte aux pommes', 21.0, 'B')], [14 => ['q' => 40, 'v' => 560.0]]);
verifie('« 6 pers. » ne se compare pas à une tarte sans taille (règle des mots du dashboard)', $R4['propositions'] === [] && $R4['sansReleve'] === 1, json_encode($R4));
verifie('les lots : 6, 4, 2 pièces, puis aucun', coLotPieces(0.5) === 6 && coLotPieces(1.1) === 4 && coLotPieces(3.2) === 2 && coLotPieces(8.0) === null);

echo "L'assistant : le bloc objectifs et l'outil prix\n";
$appels = [];
$faux = static function (array $corps, array $c) use (&$appels): array {
    $appels[] = $corps;
    $raw = json_encode(['stop_reason' => 'end_turn', 'content' => [['type' => 'text', 'text' => '{"titre":"Objectifs"}']], 'usage' => ['input_tokens' => 10, 'output_tokens' => 5]]);
    return [json_decode($raw, true), json_decode($raw), null];
};
$faits = ['magasin' => 'magasin 4', 'aujourdhui' => date('Y-m-d') . ' (mercredi)', 'mesures' => $mes];
$Rv = amDemander($faits, 'Où en sont mes objectifs 2026 ?', [], 'vente', 4, $faux, $agent('specialiste-vente'));
$premier = $appels[0]['messages'][0]['content'];
verifie('une réponse', ($Rv['reponse']['titre'] ?? '') === 'Objectifs', json_encode($Rv));
verifie('le bloc objectifs suit la fiche, hors du cache', count($premier) === 3 && isset($premier[0]['cache_control']) && str_contains($premier[1]['text'], 'Bloc « objectifs »') && !isset($premier[1]['cache_control']), json_encode($premier));
verifie('il porte le food cost manqué de 3 points', str_contains($premier[1]['text'], '"ecart": "3 points"') && str_contains($premier[1]['text'], '40 % au plus'), $premier[1]['text']);
verifie('l’outil prix_a_monter est déclaré, à côté de prix_concurrence', in_array('prix_a_monter', array_column($appels[0]['tools'], 'name'), true) && in_array('prix_concurrence', array_column($appels[0]['tools'], 'name'), true));
verifie('les consignes parlent du lot au prix actuel', str_contains($appels[0]['system'][0]['text'], 'les 4 restent à 4,40 €'));
$appels = [];
amDemander($faits, 'Comment va ma journée ?', [], AM_TON_DEFAUT, 4, $faux, $agent('directeur-financier'));
verifie('un autre agent, sans objectif : pas de bloc', count($appels[0]['messages'][0]['content']) === 2, json_encode($appels[0]['messages'][0]['content']));

echo "Le réglage du cockpit\n";
$BODY = ['coachs' => ['vente' => ['objectifs' => ['foodCost' => '38', 'personnel' => '', 'clientsScannes' => '35', 'menus' => '12,5']]], 'qui' => 'Test'];
/** Les publications du réglage des coachs (pas les reprises « INSERT IGNORE » d'un ancien réglage). */
$publies = static fn () => array_values(array_filter(Db::$ecrit, static fn ($e) => ($e[1][0] ?? '') === 'assistantCoachs' && !str_contains($e[0], 'IGNORE')));
$r = wr_assistant_coachs();
$P1 = $publies(); $reg = json_decode(end($P1)[1][1], true);
verifie('publié : la cible vidée vaut null, les autres sont gardées', ($r['ok'] ?? false) === true && $reg['vente']['objectifs']['foodCost'] === 38 && $reg['vente']['objectifs']['personnel'] === null && $reg['vente']['objectifs']['menus'] === 12.5, json_encode($reg));
$REGLAGES['assistantCoachs'] = $reg;
$C = amCoachs();
verifie('relu : 38 % de food cost, plus de cible de personnel', $C['vente']['objectifs']['foodCost'] === 38.0 && $C['vente']['objectifs']['personnel'] === null && $C['vente']['objectifs']['clientsScannes'] === 35.0, json_encode($C['vente']['objectifs']));
$BODY = ['coachs' => ['vente' => ['objectifs' => ['foodCost' => '40', 'personnel' => '17', 'clientsScannes' => '25', 'menus' => '15', 'articles' => '3,6', 'panier' => '13']]]];
$n = count($publies());
wr_assistant_coachs();
$P2 = $publies(); $reg2 = json_decode(end($P2)[1][1], true);
verifie('les valeurs de départ ne s’écrivent pas', count($publies()) === $n + 1 && !isset($reg2['vente']), json_encode($reg2));
$BODY = ['coachs' => ['vente' => ['objectifs' => ['foodCost' => '140']]]];
$r = @wr_assistant_coachs();
verifie('une cible hors bornes est refusée', isset($r['error']) && str_contains($r['error'], 'Food cost'), json_encode($r));
$G = ep_assistant_coachs();
verifie('le cockpit reçoit les objectifs et les valeurs de départ complètes', isset($G['objectifs']['foodCost']) && $G['defauts']['vente']['objectifs']['foodCost'] === 40.0 && array_key_exists('menus', $G['defauts']['vente']['objectifs']) && array_keys($G['coachs']) === ['vente']
    && str_starts_with((string) $G['avatars']['vente'], '/trooper/metiers/') && str_contains((string) $G['avatars']['vente'], 'MET-27_specialiste-vente'), json_encode($G['defauts']['vente']['objectifs']));

// Le catalogue des KPI lus (onglet « KPI » du cockpit, 19/11/2026) : chaque outil donné au modèle y a sa ligne, et
// chaque ligne pointe vers un axe, un objectif, un outil et une clé de la fiche qui existent.
$outilsModele = array_column(amOutils(), 'name');
$outilsCatalogue = [];
$clesFiche = ['ventes', 'joursParJour', 'budget', 'reseauHier', 'cibles', 'controles', 'controlesPhotos', 'pertesCetteSemaine', 'commandesAVenir', 'fidelite', 'mesures'];
$lignesKo = [];
foreach (AM_KPIS as $g) {
    foreach ($g['lignes'] as $l) {
        foreach ($l['outil'] ?? [] as $o) { $outilsCatalogue[] = $o; }
        if (isset($l['axe']) && !isset(AM_AXES[$l['axe']])) { $lignesKo[] = $l['kpi'] . ' : axe ' . $l['axe']; }
        if (isset($l['objectif']) && !isset(CO_OBJECTIFS[$l['objectif']])) { $lignesKo[] = $l['kpi'] . ' : objectif ' . $l['objectif']; }
        if (isset($l['fiche']) && !in_array($l['fiche'], $clesFiche, true)) { $lignesKo[] = $l['kpi'] . ' : fiche ' . $l['fiche']; }
        if (!isset($l['fiche']) && !isset($l['outil'])) { $lignesKo[] = $l['kpi'] . ' : ni fiche ni outil'; }
    }
}
sort($outilsModele); sort($outilsCatalogue);
verifie('le catalogue des KPI porte chaque outil du modèle, une fois', $outilsModele === $outilsCatalogue, json_encode([$outilsModele, $outilsCatalogue]));
verifie('chaque ligne du catalogue pointe vers un axe, un objectif et une clé de fiche qui existent', $lignesKo === [], implode(' ; ', $lignesKo));
$objCatalogue = [];
foreach (AM_KPIS as $g) { foreach ($g['lignes'] as $l) { if (isset($l['objectif'], $l['fiche'])) { $objCatalogue[] = $l['objectif']; } } }
verifie('chaque objectif 2026 a sa ligne de mesure dans le catalogue', array_diff(array_keys(CO_OBJECTIFS), $objCatalogue) === [], json_encode(array_values(array_diff(array_keys(CO_OBJECTIFS), $objCatalogue))));
verifie('le cockpit reçoit le catalogue et le modèle de chaque assistant',
    count($G['kpis']) === count(AM_KPIS) && $G['modeles']['coachs']['modele'] !== '' && $G['modeles']['professeur']['modele'] !== '' && $G['professeur']['nom'] !== '', json_encode($G['modeles']));

echo "Les outils forcés par le coach (les interrupteurs de l’onglet KPI : à la demande ou forcé)\n";
$tous = array_column(amOutils(), 'name');
$forcablesP = amOutilsForcables('professeur');
verifie('le Spécialiste vente peut se voir forcer chaque outil ; le manuel du Professeur ne se force pas (il le reçoit d’office)', count(amOutilsForcables('vente')) === count($tous)
    && !array_filter($forcablesP, static fn ($n) => str_starts_with($n, 'manuel_')) && in_array('classement_reseau', $forcablesP, true), json_encode($forcablesP));
$BODY = ['coachs' => ['vente' => ['outilsForces' => ['produits_vendus', 'inconnu']]]];
$r = @wr_assistant_coachs();
verifie('un outil inconnu est refusé', isset($r['error']) && str_contains($r['error'], 'inconnu'), json_encode($r));
$BODY = ['coachs' => [], 'professeur' => ['outilsForces' => ['manuel_lire']]];
$r = @wr_assistant_coachs();
verifie('le manuel du Professeur ne se force pas', isset($r['error']) && str_contains($r['error'], 'manuel_lire'), json_encode($r));
$BODY = ['coachs' => ['vente' => ['outilsForces' => ['produits_vendus', 'ventes_par_heure']], 'pierre' => ['outilsForces' => ['produits_vendus']], 'coach' => ['ton' => 'Rude.']],
    'professeur' => ['outilsForces' => ['classement_reseau']], 'qui' => 'Test'];
$r = wr_assistant_coachs();
$P3 = $publies(); $reg3 = json_decode(end($P3)[1][1], true);
verifie('publié : les outils forcés du Spécialiste vente (ordre du catalogue) et du Professeur ; Mr. Pierre et le Coach ne s’écrivent plus', ($r['ok'] ?? false) === true
    && $reg3['vente']['outilsForces'] === ['ventes_par_heure', 'produits_vendus'] && $reg3['professeur'] === ['outilsForces' => ['classement_reseau']] && !isset($reg3['pierre']) && !isset($reg3['coach']), json_encode($reg3));
$REGLAGES['assistantCoachs'] = $reg3;
$G = ep_assistant_coachs();
verifie('relu : le cockpit reçoit les outils forcés de chacun', $G['coachs']['vente']['outilsForces'] === ['ventes_par_heure', 'produits_vendus']
    && $G['professeur']['outilsForces'] === ['classement_reseau'], json_encode([$G['coachs']['vente']['outilsForces'], $G['professeur']['outilsForces']]));
$appels = [];
amDemander($faits, 'Ma journée ?', [], 'vente', 4, $faux, $agent('specialiste-vente'));
verifie('le Spécialiste vente : tous les outils restent déclarés, dans leur ordre', array_column($appels[0]['tools'], 'name') === $tous, json_encode(array_column($appels[0]['tools'], 'name')));
$perso = end($appels[0]['system'])['text'];
verifie('sa consigne nomme les forcés, à appeler à chaque question, après le personnage', str_contains($perso, 'Outils forcés par le cockpit : ventes_par_heure, produits_vendus') && str_contains($perso, 'à chaque question')
    && str_starts_with($perso, 'Ton personnage'), $perso);
$appels = [];
amDemander($faits, 'Ma journée ?', [], AM_TON_DEFAUT, 4, $faux, $agent('acheteur'));
verifie('un agent du moteur commun, sans outil forcé : pas de consigne', array_column($appels[0]['tools'], 'name') === $tous && !str_contains(json_encode($appels[0]['system'], JSON_UNESCAPED_UNICODE), 'Outils forcés'));
$appels = [];
amDemander(['aujourdhui' => date('Y-m-d') . ' (mercredi)', 'sommaire' => '1 · SOP-01 · Ouverture'], 'Comment ouvrir ?', [], 'professeur', 4, $faux);
verifie('le Professeur : classement_reseau forcé, la consigne en dernier, le manuel toujours déclaré', in_array('manuel_lire', array_column($appels[0]['tools'], 'name'), true)
    && str_contains(end($appels[0]['system'])['text'], 'Outils forcés par le cockpit : classement_reseau'), json_encode(end($appels[0]['system'])));
$REGLAGES['assistantCoachs'] = ['vente' => ['outilsCoupes' => ['produits_vendus']]];
verifie('un ancien réglage « outils coupés » ne coupe plus rien', amOutilsForces('vente') === [] && amCoachs()['vente']['outilsForces'] === []);

echo "\n" . ($ko === 0 ? "Tout est vert : $ok vérifications." : "$ko échec(s), $ok réussite(s).") . "\n";
exit($ko === 0 ? 0 : 1);
