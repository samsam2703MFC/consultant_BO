#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Tests de la complétude de l'ERP (consultant/src/completude_erp.php, 29/11/2026) — sans base, sans réseau.
 *
 *   php consultant/bin/tests_completude_erp.php
 *
 * Les huit jauges pondérées par les ventes, les formules (groupe « Bundle & Promotion ») écartées, une fiche produit
 * introuvable ni complète ni manquante, ce qui manque le plus ; la lecture (tout par l'API de TF Buddy, gardée une heure).
 */

ob_start();

final class Db
{
    public static array $exec = [];
    public static array $sql = [];
    public static function exec(string $sql, array $a = []): void { self::$exec[] = [$sql, $a]; }
    public static function row(string $sql, array $a = []): ?array { self::$sql[] = $sql; return null; }
    public static function rows(string $sql, array $a = []): array { self::$sql[] = $sql; return []; }
}
final class PanelApi
{
    public static ?string $lastError = null;
    public static array $reponses = [];
    public static array $lus = [];
    public static function configured(): bool { return true; }
    public static function consultantShops(): ?array { return [['id' => 2], ['id' => 3]]; }
    public static function get(string $p): mixed { self::$lus[] = $p; return self::$reponses[$p] ?? null; }
    public static function getParallele(array $paths, int $front = 4, int $timeout = 25, bool $texte = false, bool $reessai = true): array
    {
        $o = [];
        foreach ($paths as $k => $p) { self::$lus[] = $p; $o[$k] = self::$reponses[$p] ?? null; }
        return $o;
    }
    public static function requete(string $m, string $p, ?array $b = null, int $t = 20): array { return ['code' => 0, 'data' => null, 'erreur' => 'non']; }
}
$REGLAGES = [];
function setting(string $k, mixed $d = null): mixed { global $REGLAGES; return $REGLAGES[$k] ?? $d; }
function analyseListe($r): array { return is_array($r) && array_is_list($r) ? $r : (is_array($r['data'] ?? null) ? $r['data'] : []); }
function body(): array { return []; }
function journalAdd(string $a, string $k, ?string $p, string $m, ?string $ts = null): void {}

require __DIR__ . '/../src/categories_sections.php';
require __DIR__ . '/../src/completude_erp.php';

$ok = 0; $ko = 0;
function verifie(string $nom, bool $cond, string $detail = ''): void
{
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok  $nom\n"; }
    else { $ko++; echo "  KO  $nom" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}

$CATS = [
    ['id' => 1, 'name' => 'Pain', 'is_active' => 1, 'id_production_area' => 2, 'production_area_name' => 'Production Boulangerie'],
    ['id' => 2, 'name' => 'Tartes', 'is_active' => 1, 'id_production_area' => null, 'production_area_name' => ''],
    ['id' => 3, 'name' => 'Anti-Gaspi', 'is_active' => 1, 'id_production_area' => 3, 'production_area_name' => 'Vente'],
];
$L = [
    // Pain : secteur, coût complet et plausible, achats réels.
    ['product_id' => 10, 'product_name' => 'Baguette', 'category_name' => 'Pain', 'group_name' => 'Boulangerie', 'sector_id' => 4, 'sales_value' => '600', 'sales_net' => '566', 'total_cost' => '100', 'margin_status' => 'COMPLETE', 'uses_reference_prices' => false],
    // Tarte : sans secteur, coût incomplet, prix de référence, coût plus cher que la vente.
    ['product_id' => 20, 'product_name' => 'Tarte au riz', 'category_name' => 'Tartes', 'group_name' => 'Tartes', 'sector_id' => null, 'sales_value' => '300', 'sales_net' => '283', 'total_cost' => '290', 'margin_status' => 'COST_INCOMPLETE', 'uses_reference_prices' => true],
    // Un produit dont la fiche n'est pas lue : compté pour les jauges des ventes, pas pour celles de la fiche.
    ['product_id' => 30, 'product_name' => 'Cramique', 'category_name' => 'Pain', 'group_name' => 'Boulangerie', 'sector_id' => 4, 'sales_value' => '100', 'sales_net' => '94', 'total_cost' => '20', 'margin_status' => 'COMPLETE', 'uses_reference_price' => 0],
    // Une formule : écartée de tout.
    ['product_id' => 90, 'product_name' => 'Lunch', 'category_name' => 'Anti-Gaspi', 'group_name' => 'Bundle & Promotion', 'sector_id' => null, 'sales_value' => '5000', 'sales_net' => '4700', 'total_cost' => '0', 'margin_status' => 'COST_INCOMPLETE'],
];
$P = [
    10 => ['id' => 10, 'id_recipe' => 5, 'allergene' => 'gluten', 'grouped_allergens' => '', 'expected_margin' => '70.00'],
    20 => ['id' => 20, 'id_recipe' => null, 'allergene' => '', 'grouped_allergens' => 'Lait, Œufs', 'expected_margin' => '0.00'],
    90 => ['id' => 90, 'id_recipe' => null, 'allergene' => '', 'grouped_allergens' => '', 'expected_margin' => null],
];

echo "Le calcul\n";
$R = cplCalcul($L, $CATS, $P);
$J = array_column($R['jauges'], null, 'cle');
verifie('sept jauges, dans l’ordre des trois groupes', array_column($R['jauges'], 'cle') === ['zone', 'secteur', 'recette', 'cout', 'matieres', 'allergenes', 'marge'] && $J['zone']['groupe'] === 'Le planning par section' && $J['allergenes']['groupe'] === 'La vente et l’étiquette', json_encode(array_column($R['jauges'], 'cle')));
verifie('les formules écartées : le total sans le Lunch', $R['total'] === 1000.0 && $R['formules'] === 5000.0, json_encode([$R['total'], $R['formules']]));
verifie('catégorie → section : 700 / 1 000, la catégorie qui manque', $J['zone']['pct'] === 70.0 && $J['zone']['manque'] === 300.0 && $J['zone']['top'] === [['nom' => 'Tartes', 'ca' => 300.0]], json_encode($J['zone']));
verifie('produit → secteur : 70 %', $J['secteur']['pct'] === 70.0 && $J['secteur']['top'][0]['nom'] === 'Tarte au riz');
verifie('coût complet 70 %', $J['cout']['pct'] === 70.0, json_encode($J['cout']['pct']));
verifie('sans résumé des matières : la jauge le dit, sans pourcentage', $J['matieres']['pct'] === null && str_contains($J['matieres']['motif'] ?? '', 'pas encore faite'));
$RM = cplCalcul($L, $CATS, $P, ['juge' => true, 'enStock' => 385, 'enRecette' => 312, 'jamais' => 73,
    'top' => [['nom' => 'Crème 35 %', 'valeur' => 412.0], ['nom' => 'Sucre perlé', 'valeur' => 11.2]],
    'doublons' => [['noms' => ['Beurre 82 %', 'BEURRE 82%'], 'mids' => [1, 2]], ['noms' => ['Sucre glace', 'Sucre Glace'], 'mids' => [3, 4]]]]);
$JM = array_column($RM['jauges'], null, 'cle')['matieres'];
verifie('matières reliées aux recettes : 312 sur 385, comptées en matières', $JM['pct'] === 81.0 && $JM['compte'] === ['enStock' => 385, 'enRecette' => 312, 'jamais' => 73, 'doublons' => 2] && $JM['manque'] === null, json_encode($JM));
verifie('ce qui manque : la matière qui pèse le plus en stock, puis les doublons', array_column($JM['top'], 'nom') === ['Crème 35 %', 'Beurre 82 % ↔ BEURRE 82%', 'Sucre glace ↔ Sucre Glace'] && $JM['top'][1]['note'] === 'doublon' && $JM['top'][0]['ca'] === 412.0, json_encode($JM['top']));
$RN = cplCalcul($L, $CATS, $P, ['juge' => false, 'enStock' => null]);
verifie('résumé pas encore jugé : la jauge le dit', array_column($RN['jauges'], null, 'cle')['matieres']['pct'] === null && str_contains(array_column($RN['jauges'], null, 'cle')['matieres']['motif'], 'pas encore lu'));
verifie('les jauges de la fiche : sur les seuls produits lus (900 €)', $J['recette']['base'] === 900.0 && $J['recette']['pct'] === 66.7 && $J['allergenes']['pct'] === 100.0 && $J['marge']['pct'] === 66.7, json_encode([$J['recette'], $J['allergenes']['pct'], $J['marge']['pct']]));
verifie('la part des ventes dont la fiche est lue', $R['fichesLues'] === 90.0);
verifie('chaque jauge dit où compléter', $J['zone']['page'] === 'catSections' && $J['cout']['page'] === 'verifRecettes' && $J['matieres']['page'] === 'verifRecettes' && $J['marge']['page'] === 'paramProduits');
$R0 = cplCalcul([], $CATS, []);
verifie('aucune vente : des jauges vides, pas de division par zéro', $R0['total'] === 0.0 && $R0['jauges'][0]['pct'] === null);

echo "Les marges brutes par catégorie\n";
$LM = [
    ['product_id' => 1, 'category_name' => 'Pain', 'group_name' => 'Boulangerie', 'margin_status' => 'COMPLETE', 'sales_net' => '100', 'total_cost' => '50', 'sold_qty' => '100', 'shop' => 2],
    ['product_id' => 1, 'category_name' => 'Pain', 'group_name' => 'Boulangerie', 'margin_status' => 'COMPLETE', 'sales_net' => '100', 'total_cost' => '50', 'sold_qty' => '100', 'shop' => 3],
    ['product_id' => 2, 'category_name' => 'Pain', 'group_name' => 'Boulangerie', 'margin_status' => 'COMPLETE', 'sales_net' => '200', 'total_cost' => '40', 'sold_qty' => '20', 'shop' => 2],
    ['product_id' => 3, 'category_name' => 'Tartes', 'group_name' => 'Tartes', 'margin_status' => 'COMPLETE_REFERENCE', 'sales_net' => '100', 'total_cost' => '30', 'sold_qty' => '10', 'shop' => 3],
    ['product_id' => 4, 'category_name' => 'Tartes', 'group_name' => 'Tartes', 'margin_status' => 'COST_INCOMPLETE', 'sales_net' => '900', 'total_cost' => '10', 'sold_qty' => '9', 'shop' => 3],   // coût incomplet : écarté
    ['product_id' => 5, 'category_name' => 'Anti-Gaspi', 'group_name' => 'Bundle & Promotion', 'margin_status' => 'COMPLETE', 'sales_net' => '500', 'total_cost' => '100', 'sold_qty' => '50', 'shop' => 2], // formule
    ['product_id' => 6, 'category_name' => 'Tartes', 'group_name' => 'Tartes', 'margin_status' => 'COMPLETE', 'sales_net' => '50', 'total_cost' => '0', 'sold_qty' => '5', 'shop' => 2],   // coût nul : écarté
];
$MG = cplMarges($LM, [2 => 'Corbais', 3 => 'Gosselies']);
$Cm = array_column($MG['categories'], null, 'cat');
verifie('les seuls produits au coût complet, sans formule ni coût nul : 3 produits, 500 € HT', $MG['produits'] === 3 && $MG['caHt'] === 500.0, json_encode([$MG['produits'], $MG['caHt']]));
verifie('le food cost pondéré par le CA : 170 / 500 = 34 % ; marge 66 %', $MG['fc'] === 34.0 && $MG['marge'] === 66.0);
// par le volume : produit 1 (fc 50 %, 200 pièces), produit 2 (20 %, 20), produit 3 (30 %, 10) → (100 + 4 + 3) / 230
verifie('le food cost pondéré par le volume : 46,5 %', $MG['fcVol'] === 46.5, json_encode($MG['fcVol']));
verifie('par catégorie : poids, marge par le CA et par le volume', $MG['categories'][0]['cat'] === 'Pain' && $Cm['Pain']['pca'] === 80.0 && $Cm['Pain']['m'] === 65.0 && $Cm['Pain']['pvol'] === 95.65 && $Cm['Pain']['mv'] === 52.7 && $Cm['Tartes']['m'] === 70.0, json_encode($Cm));
verifie('à gagner pour 2,85 (food cost 35,1 %) : le pain à 50 % de food cost (200 € de vente, 100 € de coût → 100 − 200 ÷ 2,85 = 29,82 €)', $Cm['Pain']['gain'] === 29.82 && $Cm['Tartes']['gain'] === 0.0 && $MG['aGagner'] === 29.82 && $MG['cible'] === 35.1 && $MG['coef'] === 2.85, json_encode([$Cm['Pain']['gain'], $MG['aGagner']]));
verifie('chaque magasin, nommé', $MG['magasins'] === [['id' => 2, 'nom' => 'Corbais', 'fc' => 30.0, 'fcVol' => 45.0], ['id' => 3, 'nom' => 'Gosselies', 'fc' => 40.0, 'fcVol' => 48.2]], json_encode($MG['magasins']));
verifie('aucune ligne : pas de division par zéro', cplMarges([])['fc'] === null && cplMarges([])['categories'] === []);
// Par pièce : le pain (produit 1 : 200 € HT, 100 € de coût, 200 pièces ; sous 37 %) ; le produit 2 (20 %) n'a rien à monter.
// Vente : HT visé 100 × 2,85 = 285 → +85 € HT → +0,43 € par pièce, 1,00 → 1,43 € HT.
// Achat : 29,82 € de coût à gagner sur 200 pièces → −0,15 € par pièce, 0,50 → 0,35 €.
$PP = $Cm['Pain'];
verifie('par pièce, le prix de vente à monter : +0,43 €, 1,00 → 1,43 €, sur 1 produit', $PP['nc'] === 1 && $PP['vente'] === ['plus' => 0.43, 'avant' => 1.0, 'apres' => 1.43], json_encode($PP));
verifie('par pièce, ou le coût d’achat à baisser : −0,15 €, 0,50 → 0,35 €', $PP['achat'] === ['moins' => 0.15, 'avant' => 0.5, 'apres' => 0.35], json_encode($PP['achat']));
verifie('une catégorie dans l’objectif : rien par pièce', $Cm['Tartes']['vente'] === null && $Cm['Tartes']['nc'] === 0);
$LT = [['product_id' => 7, 'category_name' => 'Quiches', 'group_name' => 'Quiches', 'margin_status' => 'COMPLETE', 'sales_net' => '100', 'sales_value' => '106', 'total_cost' => '50', 'sold_qty' => '10', 'shop' => 2]];
verifie('tout HT (Sam) : le prix de vente par pièce ignore la TVA : (50 × 2,85 − 100) / 10 = +4,25 €, 10,00 → 14,25 €', cplMarges($LT)['parPiece']['vente'] === ['plus' => 4.25, 'avant' => 10.0, 'apres' => 14.25], json_encode(cplMarges($LT)['parPiece']));
verifie('le réseau par pièce : les produits sous l’objectif de toutes les catégories', $MG['parPiece']['nc'] === 1 && $MG['parPiece']['achat']['moins'] === 0.15);

echo "Les produits, marge technique 2,85\n";
// Produit 1 : 200 € HT, 100 € de coût, 200 pièces → vente 1,00 € HT, coef 2,00, théorique 1,00 / 2,85 = 0,35, actuel 0,50, +0,15 ; écart (0,5 − 0,3509) × 200 = 29,82 €.
$PR = $MG['parProduit'];
$R1 = array_column($PR['lignes'], null, 'id')[1] ?? [];
verifie('par produit : vente HT, marge technique, achat théorique (vente ÷ 2,85), achat actuel, différence, écart',
    $PR['coef'] === 2.85 && $R1['pv'] === 1.0 && $R1['coef'] === 2.0 && $R1['th'] === 0.35 && $R1['pa'] === 0.5 && $R1['diff'] === 0.15 && $R1['ecart'] === 29.82 && $R1['nom'] === '' && $R1['cat'] === 'Pain', json_encode($R1));
verifie('triés par l’écart, le plus gros d’abord ; un produit sous le théorique a un écart négatif',
    array_column($PR['lignes'], 'id') === [1, 3, 2] && $PR['lignes'][2]['ecart'] < 0, json_encode(array_column($PR['lignes'], 'ecart', 'id')));
verifie('le total : les seuls produits au-dessus du théorique', $PR['auDessus'] === 1 && $PR['ecart'] === 29.82, json_encode([$PR['auDessus'], $PR['ecart']]));
$LV = [['product_id' => 8, 'product_name' => 'Opéra Ind.', 'category_name' => 'Entremets', 'group_name' => 'Pâtisserie', 'margin_status' => 'COMPLETE', 'sales_net' => '120', 'total_cost' => '600', 'sold_qty' => '28', 'shop' => 2]];
$PV = cplMarges($LV)['parProduit'];
verifie('un coût au-dessus du prix de vente : hors du classement, « recette à vérifier »', $PV['lignes'] === [] && ($PV['aVerifier'][0]['nom'] ?? '') === 'Opéra Ind.' && $PV['auDessus'] === 0, json_encode($PV));

echo "La lecture (tout par l'API)\n";
$au = date('Y-m-d', strtotime('-1 day')); $du = date('Y-m-d', strtotime($au . ' -55 days'));
PanelApi::$reponses = ['/product-categories' => $CATS,
    '/shops/2/statistics/sales/product-category-groups?date_from=' . $du . '&date_to=' . $au => array_slice($L, 0, 2),
    '/shops/3/statistics/sales/product-category-groups?date_from=' . $du . '&date_to=' . $au => array_slice($L, 2),
    '/shops/2/products/available' => [$P[10], $P[20]], '/shops/3/products/available' => ['data' => [$P[90]]]];
$_GET = [];
$r = ep_produits_completude();
verifie('les ventes, les catégories et les fiches de chaque magasin par l’API, aucune lecture de la base',
    in_array('/shops/2/products/available', PanelApi::$lus, true) && in_array('/shops/3/products/available', PanelApi::$lus, true) && Db::$sql === [] && ($r['total'] ?? null) === 1000.0, json_encode([PanelApi::$lus, Db::$sql]));
verifie('la réponse porte les marges par catégorie, à 2,85', isset($r['marges']['categories']) && ($r['marges']['coef'] ?? null) === 2.85);
verifie('gardée une heure', (bool) array_filter(Db::$exec, static fn ($e) => $e[1][0] === 'cplDonnees'));
PanelApi::$lus = [];
$REGLAGES['cplDonnees'] = ['le' => time(), 'r' => ['garde' => true]];
verifie('une réponse gardée d’avant les marges (ou d’avant 2,85 partout) est relue', !isset(ep_produits_completude()['garde']) && PanelApi::$lus !== []);
PanelApi::$lus = [];
$REGLAGES['cplDonnees'] = ['le' => time(), 'r' => ['garde' => true, 'marges' => ['coef' => 2.85]]];
verifie('relue dans l’heure sans relire le panel', (ep_produits_completude()['garde'] ?? false) === true && PanelApi::$lus === []);
$_GET = ['rafraichir' => '1'];
verifie('« Relire » relit le panel', !isset(ep_produits_completude()['garde']));
$_GET = []; unset($REGLAGES['cplDonnees']);
PanelApi::$reponses['/product-categories'] = null;
verifie('TF Buddy muet : dit pourquoi', isset(ep_produits_completude()['error']));

echo "\n" . $ok . ' ok, ' . $ko . " KO\n";
exit($ko > 0 ? 1 : 0);
