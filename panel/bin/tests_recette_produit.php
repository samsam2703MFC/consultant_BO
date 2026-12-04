#!/usr/bin/env php
<?php
declare(strict_types=1);
ob_start();

/**
 * Tests de la recette d'un produit (panel/src/recette_produit.php) — tout par l'API de TF Buddy (04/12/2026, reprise du
 * panel, lot 4 ; audit C, erreur 5) : la recette et son coût lus à l'API, une matière sans prix ici prise au prix médian
 * des autres magasins ; TF Buddy muet → « indispo », et jamais une lecture SQL des tables de TF Buddy. Sans base, sans réseau.
 *
 *   php panel/bin/tests_recette_produit.php
 */

// --- doublures -----------------------------------------------------------------------
/** La base : aucune lecture n'est permise (les tables de TF Buddy ne se lisent plus en SQL). */
final class Db
{
    public static int $appels = 0;
    public static function rows(string $sql, array $a = []): array { self::$appels++; return []; }
    public static function row(string $sql, array $a = []): ?array { self::$appels++; return null; }
    public static function exec(string $sql, array $a = []): int { self::$appels++; return 0; }
}
/** L'API de TF Buddy (compte du cockpit) : des réponses toutes faites par chemin ; les chemins lus, dans l'ordre. */
final class PanelApi
{
    public static bool $configure = true;
    public static array $rep = [];
    public static array $lus = [];
    public static function configured(): bool { return self::$configure; }
    public static function get(string $p): mixed { self::$lus[] = $p; return self::$rep[$p] ?? null; }
}
const MF_SEC_PRIX = 60;
function mfCache(string $cle, bool $frais, ?int $maxSec = null, ?int &$leLu = null): ?array { return null; }
function mfGarder(string $cle, array $v): void {}
function mfMagasins(): array { return [3 => 'Gosselies', 4 => 'Charleroi', 5 => 'Namur']; }
/** Les matières des magasins (par magasin, par id) : la Levure n'a de prix qu'à Charleroi et Namur. */
function mfMatieresApi(array $sids, bool $frais, int $sid, array &$luLe): array
{
    return [3 => ['10' => ['prix' => 0.8, 'cat' => 'Farines'], '30' => ['prix' => null, 'cat' => 'Levures']], 4 => ['30' => ['prix' => 4.0]], 5 => ['30' => ['prix' => 6.0]]];
}
function mfNombre(mixed $v): ?float { return is_numeric($v) ? (float) $v : null; }
function mfMediane(array $v): ?float { sort($v); $n = count($v); return $n === 0 ? null : ($n % 2 ? (float) $v[intdiv($n, 2)] : ($v[$n / 2 - 1] + $v[$n / 2]) / 2); }

require __DIR__ . '/../src/recette_produit.php';

$ok = 0; $ko = 0;
function verifie(string $nom, bool $cond, string $detail = ''): void
{
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok  $nom\n"; }
    else { $ko++; echo "  KO  $nom" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}
function recette(array $get): array { $_GET = $get; http_response_code(200); return ep_analyse_produit_recette(); }

echo "La recette par l'API\n";
// La forme de TF Buddy : `/products/{pid}` (id_recipe), `/shops/{s}/recipes/{rid}/cost` (éléments, sous-recettes dépliées).
PanelApi::$rep['/products/2300010'] = ['id' => 2300010, 'name' => 'Croissant', 'id_recipe' => 501];
PanelApi::$rep['/shops/3/recipes/501/cost'] = ['name' => 'Croissant', 'yield_quantity' => 2, 'unit_name' => 'pièces', 'cost_net' => 1.2, 'cost_complete' => false, 'cost_status' => 'PARTIAL',
    'missing_materials' => [['name' => 'Levure']], 'elements' => [
        ['type' => 'ingredient', 'material_id' => 10, 'name' => 'Farine T65', 'required_quantity' => 0.2, 'unit_name' => 'kilogramme', 'price_net' => 0.8, 'price_source' => 'LOCAL',
            'supplier_name' => 'Moulin Exemple', 'supplier_price_net' => 20, 'supplier_package_size' => 25, 'supplier_package_unit' => 'kg', 'waste_percent' => 2],
        ['type' => 'sub-recipe', 'name' => 'Pâte levée', 'elements' => [
            ['type' => 'ingredient', 'material_id' => 30, 'name' => 'Levure', 'required_quantity' => 0.02, 'unit_name' => 'kg', 'price_net' => null, 'price_source' => 'MISSING'],
            ['type' => 'ingredient', 'material_id' => 40, 'name' => 'Sel rare', 'required_quantity' => 0.002, 'unit_name' => 'kg', 'price_source' => 'MISSING']]]]];
$r = recette(['pid' => '2300010', 'shop' => '3']);
verifie('lue à l’API : le produit, la recette, le rendement', ($r['api'] ?? false) && $r['nom'] === 'Croissant' && $r['recette']['id'] === 501 && $r['recette']['rendement'] === 2.0, json_encode($r));
$par = array_column($r['lignes'], null, 'nom');
verifie('quantités ramenées à une pièce (rendement 2), unité courte', $par['Farine T65']['qte'] === 0.1 && $par['Farine T65']['unite'] === 'kg');
verifie('prix du magasin, sa source, le coût de la ligne', $par['Farine T65']['prixSource'] === 'magasin' && $par['Farine T65']['cout'] === 0.08);
verifie('fournisseur, perte, catégorie', $par['Farine T65']['fournisseur']['nom'] === 'Moulin Exemple' && $par['Farine T65']['perte'] === 2.0 && $par['Farine T65']['cat'] === 'Farines');
verifie('sous-recette dépliée, dite', $par['Levure']['sous'] === 'Pâte levée');
verifie('sans prix ici : le prix médian des autres magasins', $par['Levure']['prixSource'] === 'autre magasin' && $par['Levure']['prixUnite'] === 5.0 && $par['Levure']['cout'] === 0.05);
verifie('sans prix nulle part : dit, hors du total', $par['Sel rare']['cout'] === null && $par['Sel rare']['motif'] !== null && $r['sansPrix'] === 1 && !$r['complet']);
verifie('total, parts', $r['total'] === 0.13 && $par['Farine T65']['part'] === 61.5, json_encode([$r['total'], $par['Farine T65']['part']]));
verifie('coût net de TF Buddy par pièce, ce qui manque', $r['cout']['net'] === 0.6 && $r['cout']['manquants'] === ['Levure'] && !$r['cout']['complet']);
verifie('jamais de SQL', Db::$appels === 0);

echo "TF Buddy muet, pas de recette, demande incomplète\n";
PanelApi::$rep['/shops/3/recipes/501/cost'] = ['error' => 'x'];
$r = recette(['pid' => '2300010', 'shop' => '3']);
verifie('coût illisible : indispo, dit, sans lignes', !empty($r['indispo']) && $r['lignes'] === [] && str_contains($r['motif'], 'TF Buddy'));
PanelApi::$rep['/products/2300011'] = null;
$r = recette(['pid' => '2300011', 'shop' => '3']);
verifie('produit illisible : indispo', !empty($r['indispo']));
PanelApi::$configure = false;
$r = recette(['pid' => '2300010', 'shop' => '3']);
verifie('compte du cockpit non configuré : indispo', !empty($r['indispo']) && $r['nLignes'] === 0);
PanelApi::$configure = true;
PanelApi::$rep['/products/2300012'] = ['id' => 2300012, 'name' => 'Coca', 'id_recipe' => 0];
$r = recette(['pid' => '2300012', 'shop' => '3']);
verifie('sans recette au panel : dit', !empty($r['sansRecette']) && $r['lignes'] === []);
$r = recette(['pid' => '2300010']);
verifie('sans magasin : 400', http_response_code() === 400 && isset($r['error']));
verifie('toujours jamais de SQL', Db::$appels === 0);
verifie('plus de lecture SQL dans le fichier', !preg_match('/\bDb::/', (string) file_get_contents(__DIR__ . '/../src/recette_produit.php')));

echo "\n$ok ok, $ko KO\n";
exit($ko > 0 ? 1 : 0);
