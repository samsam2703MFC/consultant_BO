#!/usr/bin/env php
<?php
declare(strict_types=1);
/**
 * Tests de la composition d'un produit (consultant/bin/composer_produit.php, 23/12/2026) : le plan des Zakouskis face
 * au tableau de la fiche, et le passage entier contre une doublure de TF Buddy. Rien n'est lu ni écrit en ligne.
 *
 *   php consultant/bin/tests_composer_produit.php
 */
const CPO_TEST = true;
require __DIR__ . '/composer_produit.php';

$echecs = 0;
$v = static function (bool $ok, string $m) use (&$echecs): void { if (!$ok) { $echecs++; fwrite(STDERR, 'ÉCHEC : ' . $m . "\n"); } };

$plan = json_decode((string) file_get_contents(dirname(__DIR__) . '/docs/compositions/zakouskis.json'), true);
$v(cpoPlanErreur($plan) === null, 'plan livré : ' . (cpoPlanErreur($plan) ?? ''));
$al = array_column($plan['composants'], 'allergenes', 'cle');
$v(count($al) === 6, 'six recettes');
foreach ($al as $cle => $l) {
    sort($l);
    $v($l === ($cle === 'saumon' ? ['cereals_gluten', 'eggs', 'fish', 'milk'] : ['cereals_gluten', 'milk']), 'allergènes de la fiche : ' . $cle);
}
[$contient, $traces] = explode('Traces possibles', $plan['allergene']);
foreach (['blé', 'lait', 'œufs', 'saumon'] as $x) { $v(str_contains($contient, $x), 'contient : ' . $x); }
foreach (['seigle', 'orge', 'avoine', 'épeautre', 'Khorasan', 'crustacés', 'mollusques', 'soja', 'fruits à coque', 'céleri', 'moutarde', 'sésame'] as $x) {
    $v(str_contains($traces, $x) && !str_contains($contient, $x), 'traces : ' . $x);
}
$v(cpoPlanErreur(null) !== null && cpoPlanErreur(['composants' => []] + $plan) !== null, 'plans refusés');

$cles = array_keys($al);
$b = static fn (string $s) => base64_encode($s);
$v(cpoPieces('', $cles) === [] && cpoPieces($b('4'), $cles) === array_fill_keys($cles, 4), 'pièces : aucune, ou les mêmes partout');
$v(cpoPieces($b('champignons:4, asperges:4,saumon:2,risotto:3,croque:4,tartiflette:1'), $cles)['saumon'] === 2, 'pièces par composant');
foreach (['0', '-1', 'saumon:2', 'x:1', '4; rm'] as $x) { $v(cpoPieces($b($x), $cles) === null, 'pièces refusées : ' . $x); }

/** Une doublure de TF Buddy : l'état, les lectures et les écritures. */
$monde = static function (array $produit = [], array $matieres = []): object {
    return new class($produit, $matieres) {
        public array $p; public array $m; public array $r = []; public array $w = []; public ?string $refus = null;
        public function __construct(array $p, array $m) {
            $this->p = $p + ['id' => 6700300, 'id_brand' => 1, 'name' => 'Zakouskis', 'allergene' => '', 'id_recipe' => null];
            $this->m = $m + [154 => ['id' => 154, 'name' => 'Mini - Baulus', 'id_unit' => 5, 'allergens' => [1]]];
        }
        public function get(string $c): mixed {
            if ($c === '/allergens') { return [1 => ['id' => 1, 'code' => 'cereals_gluten'], 3 => ['id' => 3, 'code' => 'eggs'], 4 => ['id' => 4, 'code' => 'fish'], 7 => ['id' => 7, 'code' => 'milk']]; }
            if ($c === '/materials') { return array_values($this->m); }
            if (preg_match('#^/materials/(\d+)$#', $c, $x)) { return $this->m[(int) $x[1]] ?? null; }
            if ($c === '/products/6700300') { return $this->p; }
            if (preg_match('#^/shops/2/recipes/(\d+)/cost$#', $c, $x)) { return ['elements' => array_map(static fn ($l) => ['material_id' => $l['id'], 'recipe_quantity' => $l['quantity']], $this->r[(int) $x[1]])]; }
            return null;
        }
        public function ecrire(string $m, string $c, array $corps): array {
            if ($this->refus === $c) { return ['corps' => null, 'erreur' => 'HTTP 422']; }
            $this->w[] = $m . ' ' . $c; $id = null;
            if ($m === 'PATCH' && str_starts_with($c, '/products/')) { $this->p = $corps + $this->p; }
            elseif ($m === 'PATCH') { $n = (int) basename($c); $this->m[$n] = $corps + $this->m[$n]; }
            elseif ($c === '/materials') { $id = 900 + count($this->m); $this->m[$id] = ['id' => $id] + $corps; }
            elseif ($c === '/recipes') { $id = 700; $this->r[700] = $corps['materials']; $this->p['id_recipe'] = 700; }
            return ['corps' => ['inserted_id' => $id], 'erreur' => null];
        }
    };
};
$texte = '';
$passer = static function (object $t, array $pieces, bool $ecrire) use ($plan, &$texte): int {
    $texte = ''; $t->w = [];
    return cpoPasser($plan, $pieces, $ecrire, $t->get(...), $t->ecrire(...), static function (string $m) use (&$texte): void { $texte .= $m . "\n"; });
};
$quatre = array_fill_keys($cles, 4);

$t = $monde();
$v($passer($t, $quatre, false) === 0 && $t->w === [], 'essai : rien n\'est écrit');
$v($passer($t, [], true) === 1 && $t->w === ['PATCH /products/6700300'] && $t->p['allergene'] === $plan['allergene'], 'sans pièces : le texte seulement');
$v($passer($t, $quatre, true) === 0 && count($t->w) === 7 && count($t->r[700]) === 6, 'six matières et la recette : ' . $texte);
$saumon = array_values(array_filter($t->m, static fn ($m) => $m['name'] === 'Corolle aux deux saumons'))[0];
$v($saumon['allergens'] === [1, 3, 4, 7] && $saumon['id_unit'] === 5 && !array_key_exists('reference_unit_price_net', $saumon), 'la corolle : ses quatre allergènes, à la pièce, sans prix');
$v($passer($t, $quatre, true) === 0 && $t->w === [], 'relancer ne réécrit rien');
$v($passer($t, array_fill_keys($cles, 5), true) === 1 && $t->w === [], 'd\'autres pièces : la recette n\'est pas remplacée');

$t = $monde(['id_recipe' => 12]); $t->r[12] = [['id' => 154, 'quantity' => 1]];
$v($passer($t, $quatre, true) === 1 && $t->w === ['PATCH /products/6700300'] && $t->p['id_recipe'] === 12, 'une recette étrangère reste');
$t = $monde([], [200 => ['id' => 200, 'name' => 'feuillete aux Champignons', 'id_unit' => 5, 'allergens' => [['id' => 4]]]]);
$v($passer($t, $quatre, true) === 0 && $t->m[200]['allergens'] === [1, 4, 7] && count($t->m) === 7, 'matière existante reprise, allergènes ajoutés sans retrait');
$t = $monde([], [200 => ['id' => 200, 'name' => 'Feuilleté aux asperges', 'id_unit' => 3, 'allergens' => []]]);
$v($passer($t, $quatre, true) === 1 && $t->w === ['PATCH /products/6700300'], 'une matière en grammes bloque la recette');
$t = $monde(['name' => 'Autre']);
$v($passer($t, $quatre, true) === 2 && $t->w === [], 'un autre produit : rien');
$t = $monde(); $t->refus = '/recipes';
$v($passer($t, $quatre, true) === 1, 'recette refusée : signalée');
$t->refus = null;
$v($passer($t, $quatre, true) === 0 && $t->w === ['POST /recipes'], 'reprise : les matières ne sont pas recréées');

if ($echecs > 0) { fwrite(STDERR, $echecs . " échec(s)\n"); exit(1); }
echo "tests_composer_produit : tout passe\n";
