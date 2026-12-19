#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Tests de Recettes à corriger › « Coût incomplet · TF Buddy » (18/12/2026, src/cout_incomplet.php).
 * Sans base, sans réseau : les fonctions pures (raisons d'un jour, recette, emballage, cause), puis l'analyse entière
 * sur un petit réseau fictif servi par une doublure du panel, et ses caches.
 *
 *   php consultant/bin/tests_cout_incomplet.php
 */

ob_start();

final class Db
{
    public static array $reglages = [];
    public static array $shops = [];
    public static function rows(string $sql, array $p = []): array { return str_contains($sql, 'FROM shops') ? self::$shops : []; }
    public static function row(string $sql, array $p = []): ?array
    {
        if (str_contains($sql, 'FROM ceo_app_setting')) { return isset(self::$reglages[$p[0]]) ? ['value' => self::$reglages[$p[0]]] : null; }
        return null;
    }
    public static function exec(string $sql, array $p = []): int
    {
        if (str_starts_with($sql, 'INSERT INTO ceo_app_setting')) { self::$reglages[$p[0]] = $p[1]; return 1; }
        return 0;
    }
}
function setting(string $cle, mixed $defaut = null): mixed
{
    return array_key_exists($cle, Db::$reglages) ? json_decode(Db::$reglages[$cle], true) : $defaut;
}
final class PanelApi
{
    public static ?string $lastError = null;
    public static array $dispo = [];
    public static array $routes = [];
    public static array $lus = [];
    public static bool $ouvert = true;
    public static function configured(): bool { return self::$ouvert; }
    public static function produitsDisponibles(int $sid): array { return self::$dispo[$sid] ?? []; }
    public static function get(string $c): mixed { self::$lus[] = $c; return self::$routes[$c] ?? null; }
    public static function getParallele(array $chemins, int $front = 4, int $timeout = 25): array
    {
        $out = [];
        foreach ($chemins as $k => $c) {
            self::$lus[] = $c;
            $r = self::$routes[$c] ?? null;
            // Le résumé du jour d'un magasin : la doublure le rend pour tous les jours.
            if ($r === null && preg_match('#^(/shops/\d+/statistics/daily-summary)\?date=#', $c, $m)) { $r = self::$routes[$m[1]] ?? null; }
            if ($r === null && preg_match('#^(/shops/\d+/statistics/sales/product-category-groups)\?#', $c, $m)) { $r = self::$routes[$m[1]] ?? null; }
            $out[$k] = $r;
        }
        return $out;
    }
}

require __DIR__ . '/../src/verification.php';
require __DIR__ . '/../src/cout_incomplet.php';

$ok = 0; $ko = 0;
function verifie(string $nom, bool $cond, string $detail = ''): void
{
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok  $nom\n"; } else { $ko++; echo "  ÉCHEC  $nom" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}

echo "Les fonctions pures\n";
$j = cinJourCompact(['cost_complete' => false, 'cost_details' => ['line_count' => 40, 'issues' => [
    ['product_id' => 10, 'product_name' => 'Cougnou', 'reason' => 'INVALID_PACKAGE_MATERIAL', 'line_count' => 3],
    ['product_id' => 11, 'reason' => 'RECIPE_NOT_CONFIGURED', 'configuration_errors' => ['PACKAGING_IN_RECIPE: 480'], 'line_count' => 1],
    ['product_id' => 12, 'reason' => 'INCOMPLETE_SNAPSHOT', 'missing_materials' => [['name' => 'Poche Sauce Curry']], 'portion_type' => 'ONE_HALF', 'line_count' => 2],
    ['product_id' => 10, 'reason' => 'INCOMPLETE_SNAPSHOT', 'line_count' => 1],
    ['product_name' => 'sans numéro'],
]]]);
verifie('un jour complet ne garde rien', cinJourCompact(['cost_complete' => true]) === ['complet' => true, 'produits' => []]);
verifie('les raisons d’un jour, par produit', array_keys($j['produits']) === [10, 11, 12]);
verifie('les codes se cumulent sur un produit', $j['produits'][10]['codes'] === ['INVALID_PACKAGE_MATERIAL', 'INCOMPLETE_SNAPSHOT'] && $j['produits'][10]['lignes'] === 4);
verifie('les erreurs de configuration donnent leur code', $j['produits'][11]['codes'] === ['RECIPE_NOT_CONFIGURED', 'PACKAGING_IN_RECIPE']);
verifie('la matière sans valeur et la portion sont gardées', $j['produits'][12]['manquantes'] === ['Poche Sauce Curry'] && $j['produits'][12]['portions'] === ['ONE_HALF']);

$r = cinRecetteCompacte(['cost_status' => 'ERROR', 'cost_complete' => false, 'configuration_errors' => ['PACKAGING_IN_RECIPE: 480'], 'missing_materials' => [],
    'elements' => [['type' => 'ingredient', 'name' => 'Ananas', 'is_part_of_package' => 0, 'material_type' => 'RAW'],
        ['type' => 'ingredient', 'name' => 'Étiquette Kraft', 'is_part_of_package' => 1, 'material_type' => 'PACKAGING'],
        ['type' => 'sub-recipe', 'name' => 'Riz', 'elements' => [['name' => 'Riz Basmati', 'material_type' => 'RAW']]]]]);
verifie('la recette : erreur, ligne d’emballage', $r['erreurs'] === ['PACKAGING_IN_RECIPE'] && $r['emballages'] === ['Étiquette Kraft'] && !$r['vide'] && $r['etat'] === 'ERROR');
$r2 = cinRecetteCompacte(['cost_status' => 'PARTIAL', 'cost_complete' => false, 'missing_materials' => [['material_id' => 648, 'name' => 'Poche Sauce Curry']], 'elements' => [['name' => 'x']]]);
verifie('la recette : matière sans prix', $r2['manquantes'] === [['mid' => 648, 'nom' => 'Poche Sauce Curry']]);
verifie('la recette vide', cinRecetteCompacte(['elements' => []])['vide'] === true);

$e = cinEmballageCompact(['name' => 'Sachet cougnou', 'cost_complete' => false, 'cost_status' => 'PARTIAL', 'cost_net' => 0.12,
    'materials' => [['id' => 501, 'name' => 'Sachet 30 cm', 'quantity' => 1, 'price_net' => null, 'cost_net' => null, 'price_source' => 'MISSING'],
        ['id' => 502, 'name' => 'Étiquette', 'quantity' => 1, 'price_net' => 0.12, 'cost_net' => 0.12, 'price_source' => 'LOCAL']],
    'missing_materials' => [['material_id' => 501, 'name' => 'Sachet 30 cm']], 'usages' => [['id' => 10, 'name' => 'Cougnou']]]);
verifie('l’emballage : incomplet, sa matière sans prix, ses usages', !$e['complet'] && $e['manquantes'][0]['mid'] === 501 && $e['materiaux'][0]['prix'] === null
    && $e['materiaux'][1]['prix'] === 0.12 && $e['usages'] === [['pid' => 10, 'nom' => 'Cougnou']]);

$recOk = ['etat' => 'COMPLETE_LOCAL', 'complet' => true, 'vide' => false, 'erreurs' => [], 'manquantes' => [], 'emballages' => []];
$embKo = ['complet' => false, 'manquantes' => [['mid' => 501, 'nom' => 'Sachet 30 cm']]];
$cas = [
    'raison lue : emballage invalide' => [['rid' => 1, 'pkg' => 8, 'codes' => ['INVALID_PACKAGE_MATERIAL'], 'rec' => $recOk], 'paquet', false],
    'emballage lu incomplet, raisons pas lues' => [['rid' => 1, 'pkg' => 8, 'codes' => null, 'rec' => $recOk, 'emb' => $embKo], 'paquet', true],
    'emballage dans la recette' => [['rid' => 1, 'codes' => null, 'rec' => ['erreurs' => ['PACKAGING_IN_RECIPE'], 'emballages' => ['Étiquette'], 'vide' => false, 'complet' => false, 'manquantes' => []]], 'enRecette', true],
    'pas de recette' => [['rid' => null, 'codes' => ['RECIPE_NOT_CONFIGURED']], 'sans', false],
    'formule sans recette' => [['rid' => null, 'formule' => true, 'codes' => null], 'formule', true],
    'recette vide' => [['rid' => 2, 'codes' => ['RECIPE_NOT_CONFIGURED'], 'rec' => ['vide' => true, 'erreurs' => [], 'manquantes' => [], 'complet' => false, 'emballages' => []]], 'vide', false],
    'recette mal configurée' => [['rid' => 2, 'codes' => null, 'rec' => ['vide' => false, 'erreurs' => ['RECIPE_EMPTY_SUBRECIPE'], 'manquantes' => [], 'complet' => false, 'emballages' => []]], 'config', true],
    'matière sans prix (résumé)' => [['rid' => 2, 'codes' => ['INCOMPLETE_SNAPSHOT'], 'manquantes' => ['Poche Sauce Curry'], 'rec' => $recOk], 'prix', false],
    'produit pesé' => [['rid' => 2, 'codes' => ['WEIGHTED_COST_MISSING'], 'rec' => $recOk], 'pese', false],
    'supplément' => [['rid' => 2, 'codes' => ['PERSONALIZATION_COST_MISSING'], 'rec' => $recOk], 'supplement', false],
    'portion' => [['rid' => 2, 'codes' => ['INVALID_PRODUCT_PORTION'], 'rec' => $recOk], 'portion', false],
    'recette pas encore lue' => [['rid' => 2, 'codes' => null, 'rec' => null], 'aLire', true],
    'recette complète, emballage pas lu : l’emballage est suspect' => [['rid' => 2, 'pkg' => 8, 'codes' => null, 'rec' => $recOk], 'paquet', true],
    'recette et emballage complets : le coût gardé à la vente' => [['rid' => 2, 'pkg' => 8, 'codes' => ['INCOMPLETE_SNAPSHOT'], 'rec' => $recOk, 'emb' => ['complet' => true, 'manquantes' => []]], 'vente', false],
    'recette complète sans emballage, raisons pas lues' => [['rid' => 2, 'codes' => null, 'rec' => $recOk], 'vente', true],
];
foreach ($cas as $nom => [$p, $cause, $deduit]) {
    $c = cinClasser($p);
    verifie('cause : ' . $nom, $c[0] === $cause && $c[1] === $deduit, json_encode($c, JSON_UNESCAPED_UNICODE));
}
verifie('chaque cause a son groupe', array_diff(array_unique(array_column(CIN_CAUSES, 0)), ['emballage', 'recette', 'vente']) === []);

echo "\nL'analyse du réseau\n";
Db::$shops = [['id' => 2, 'name' => 'L’Atelier By - Corbais'], ['id' => 3, 'name' => 'L’Atelier By - Gosselies']];
$v = static fn (int $pid, string $nom, float $ca, bool $incomplet, string $groupe = 'Boulangerie') => ['product_id' => $pid, 'product_name' => $nom, 'category_name' => $groupe,
    'group_name' => $groupe, 'sales_value' => (string) $ca, 'margin_status' => $incomplet ? 'COST_INCOMPLETE' : 'COMPLETE', 'cost_unknown' => $incomplet ? 1 : 0, 'product_portion_label' => null];
PanelApi::$routes = [
    '/shops/2/statistics/sales/product-category-groups' => [$v(10, 'Cougnou Sucre', 1000, true), $v(11, 'Poke Poulet', 300, true), $v(12, 'Lunch', 200, true, 'Bundle & Promotion'),
        $v(13, 'Baguette', 3500, false), $v(14, 'Pain gris', 100, true)],
    '/shops/3/statistics/sales/product-category-groups' => [$v(10, 'Cougnou Sucre', 500, true), $v(13, 'Baguette', 1700, false)],
    // Le résumé : Corbais le rend, Gosselies le refuse.
    '/shops/2/statistics/daily-summary' => ['cost_complete' => false, 'cost_details' => ['issues' => [['product_id' => 10, 'reason' => 'INVALID_PACKAGE_MATERIAL', 'line_count' => 2]]]],
    '/shops/2/recipes/110/cost' => ['cost_complete' => true, 'cost_status' => 'COMPLETE_LOCAL', 'elements' => [['name' => 'Farine']]],
    '/shops/2/recipes/111/cost' => ['cost_complete' => false, 'cost_status' => 'ERROR', 'configuration_errors' => ['PACKAGING_IN_RECIPE: 480'],
        'elements' => [['name' => 'Bol à poke', 'is_part_of_package' => 1, 'material_type' => 'PACKAGING']]],
    '/shops/2/recipes/114/cost' => ['cost_complete' => true, 'cost_status' => 'COMPLETE_LOCAL', 'elements' => [['name' => 'Farine']]],
    '/shops/2/packages/8/cost' => ['name' => 'Sachet cougnou', 'cost_complete' => false, 'materials' => [['id' => 501, 'name' => 'Sachet 30 cm', 'price_net' => null]],
        'missing_materials' => [['material_id' => 501, 'name' => 'Sachet 30 cm']], 'usages' => [['id' => 10, 'name' => 'Cougnou Sucre']]],
    '/shops/3/packages/8/cost' => ['name' => 'Sachet cougnou', 'cost_complete' => false, 'materials' => [['id' => 501, 'name' => 'Sachet 30 cm', 'price_net' => null]],
        'missing_materials' => [['material_id' => 501, 'name' => 'Sachet 30 cm']], 'usages' => []],
];
$dispo = [['id' => 10, 'id_recipe' => 110, 'id_package' => 8], ['id' => 11, 'id_recipe' => 111, 'id_package' => null], ['id' => 12, 'id_recipe' => null],
    ['id' => 13, 'id_recipe' => 113], ['id' => 14, 'id_recipe' => 114, 'id_package' => null]];
PanelApi::$dispo = [2 => $dispo, 3 => $dispo];

$A = cinAnalyse();
$M = array_column($A['magasins'], null, 'id');
verifie('le CA et la part sans coût, par magasin', $M['2']['ca'] == 5100 && $M['2']['sans'] == 1600 && $M['2']['part'] == 31.4 && $M['3']['part'] == 22.7, json_encode($A['magasins']));
verifie('le réseau', $A['reseau']['ca'] == 7300 && $A['reseau']['sans'] == 2100);
$L = []; foreach ($A['lignes'] as $l) { $L[$l['pid'] . ':' . $l['cause']] = $l; }
verifie('le cougnou : emballage, les deux magasins', isset($L['10:paquet']) && $L['10:paquet']['ca'] == 1500 && $L['10:paquet']['magasins'] === ['2' => 1000.0, '3' => 500.0], json_encode(array_keys($L)));
verifie('le cougnou n’est pas déduit à Corbais (raison lue)', $L['10:paquet']['deduit'] === false);
verifie('le poke : emballage dans la recette', isset($L['11:enRecette']) && $L['11:enRecette']['matieres'] === ['Bol à poke'] && $L['11:enRecette']['groupe'] === 'emballage');
verifie('le lunch : formule', isset($L['12:formule']) && $L['12:formule']['groupe'] === 'recette');
verifie('le pain gris : coût gardé à la vente', isset($L['14:vente']) && $L['14:vente']['groupe'] === 'vente');
verifie('la baguette, au coût complet, n’y est pas', !isset($L['13:vente']) && !isset($L['13:sans']));
verifie('les groupes', $A['groupes'] == ['emballage' => 1800, 'recette' => 200, 'vente' => 100], json_encode($A['groupes']));
$E = $A['emballages'][0] ?? [];
verifie('l’emballage n° 8 : son nom, son CA, sa matière sans prix dans les deux magasins', ($E['id'] ?? 0) === 8 && $E['nom'] === 'Sachet cougnou' && $E['ca'] == 1500
    && $E['manquantes'][0]['nom'] === 'Sachet 30 cm' && $E['manquantes'][0]['shops'] === ['2', '3'], json_encode($E, JSON_UNESCAPED_UNICODE));
verifie('les raisons lues : 30 jours de Corbais', $A['raisons']['lues'] === 30 && $A['raisons']['attendues'] === 60 && $A['raisons']['refus'] === false, json_encode($A['raisons']));
verifie('les jours passés sont gardés', isset(Db::$reglages['cinJ:2:' . cinPeriode()[0]]));
verifie('aucune lecture de flatten', array_filter(PanelApi::$lus, static fn ($c) => str_contains($c, 'flatten')) === []);

// Relue : les jours et les recettes viennent du cache.
PanelApi::$lus = [];
cinAnalyse();
verifie('relue : aucun jour de Corbais relu', array_filter(PanelApi::$lus, static fn ($c) => str_contains($c, '/shops/2/statistics/daily-summary')) === []);
verifie('relue : aucune recette relue', array_filter(PanelApi::$lus, static fn ($c) => str_contains($c, '/recipes/')) === []);

// La route : servie du cache.
$_GET = [];
Db::$reglages = []; PanelApi::$lus = [];
$r1 = ep_cout_incomplet();
verifie('la route calcule puis garde', array_key_exists('cache', $r1) && $r1['cache'] === null && isset(Db::$reglages['cinAnalyse']));
PanelApi::$lus = [];
$r2 = ep_cout_incomplet();
verifie('la route relue sort du cache', is_array($r2['cache'] ?? null) && PanelApi::$lus === []);
verifie('le routeur ne prend que ses GET', cinRoute('POST', '/verification/cout-incomplet') === null && cinRoute('GET', '/verification/recettes') === null
    && is_array(cinRoute('GET', '/verification/cout-incomplet')));

// Le tiroir d'un emballage.
$_GET = ['id' => '8'];
$t = ep_cout_incomplet_emballage();
verifie('le tiroir : nom, matière, magasins incomplets, CA repris de l’analyse', $t['nom'] === 'Sachet cougnou' && $t['materiaux'][0]['magasins']['2']['prix'] === null
    && $t['magasins'][0]['complet'] === false && $t['magasins'][0]['manquantes'] === ['Sachet 30 cm'] && $t['ca'] == 1500 && $t['usages'][0]['pid'] === 10, json_encode($t, JSON_UNESCAPED_UNICODE));
$_GET = ['id' => '99'];
verifie('un emballage illisible le dit', !empty(ep_cout_incomplet_emballage()['indispo']));
PanelApi::$ouvert = false;
verifie('sans compte du panel : indisponible', !empty(ep_cout_incomplet()['indispo']));

echo "\n$ok ok, $ko échec(s)\n";
ob_end_flush();
exit($ko > 0 ? 1 : 0);
