#!/usr/bin/env php
<?php
declare(strict_types=1);
/**
 * Tests du plan des fiches produits (consultant/docs/fiches-noel/plan_fiches.json, 04/12/2026) : chaque produit a ses
 * deux textes, de deux phrases au plus et de 1 000 caractères au plus (limite de l'API), sans doublon d'identifiant.
 *
 *   php consultant/bin/tests_fiches_produits.php
 */
$plan = json_decode((string) file_get_contents(dirname(__DIR__) . '/docs/fiches-noel/plan_fiches.json'), true);
$echecs = 0;
$verifier = static function (bool $ok, string $m) use (&$echecs): void {
    if (!$ok) { $echecs++; fwrite(STDERR, 'ÉCHEC : ' . $m . "\n"); }
};
$verifier(is_array($plan) && is_array($plan['produits'] ?? null), 'plan lisible');
$ids = [];
foreach ($plan['produits'] ?? [] as $p) {
    $id = $p['id'] ?? null;
    $verifier(is_int($id) && $id > 0, 'identifiant entier : ' . json_encode($id));
    $verifier(!isset($ids[$id]), 'identifiant unique : ' . $id);
    $ids[$id] = true;
    $verifier(is_string($p['nom'] ?? null) && trim($p['nom']) !== '', 'nom présent : ' . $id);
    foreach (['information_1', 'information_2'] as $k) {
        $t = $p[$k] ?? null;
        $verifier(is_string($t) && trim($t) !== '', $k . ' rempli : ' . $id);
        if (!is_string($t)) { continue; }
        $verifier(mb_strlen($t) <= 1000, $k . ' ≤ 1000 caractères : ' . $id);
        $phrases = preg_split('/(?<=[.!?])\s+(?=\p{Lu})/u', trim($t)) ?: [];
        $verifier(count($phrases) <= 2, $k . ' : deux phrases au plus : ' . $id);
    }
}
$verifier(count($ids) + count($plan['non_envoyes'] ?? []) === 21, 'gamme Noël complète (21 produits)');
echo $echecs === 0 ? 'tests_fiches_produits : OK (' . count($ids) . " produits)\n" : 'tests_fiches_produits : ' . $echecs . " échec(s)\n";
exit($echecs === 0 ? 0 : 1);
