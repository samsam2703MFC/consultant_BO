#!/usr/bin/env php
<?php
declare(strict_types=1);
/**
 * Tests des plans des fiches produits (consultant/docs/fiches-noel/ du 04/12/2026, fiches-fromages/ du 09/12/2026) : chaque produit a ses
 * deux textes, de deux phrases au plus et de 1 000 caractères au plus (limite de l'API), sans doublon d'identifiant.
 *
 *   php consultant/bin/tests_fiches_produits.php
 */
$echecs = 0;
$verifier = static function (bool $ok, string $m) use (&$echecs): void {
    if (!$ok) { $echecs++; fwrite(STDERR, 'ÉCHEC : ' . $m . "\n"); }
};
// Les plans : la gamme Noël (04/12/2026), les fromages & raclettes (09/12/2026) les plats préparés et les salades (10/12/2026). Le dossier est aussi le choix
// « plan » du workflow envoi-fiches-produits.yml.
$attendus = ['fiches-noel' => 21, 'fiches-fromages' => 7, 'fiches-plats' => 32, 'fiches-salades' => 23, 'fiches-sandwiches' => 44, 'fiches-quiches' => 13, 'fiches-soupes' => 6, 'fiches-webshop' => 175, 'fiches-portions' => 49];
$total = 0;
foreach ($attendus as $dossier => $nombre) {
    $plan = json_decode((string) file_get_contents(dirname(__DIR__) . '/docs/' . $dossier . '/plan_fiches.json'), true);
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
    $verifier(count($ids) + count($plan['non_envoyes'] ?? []) === $nombre, $dossier . ' complet (' . $nombre . ' produits)');
    $total += count($ids);
}
$workflow = (string) file_get_contents(dirname(__DIR__, 2) . '/.github/workflows/envoi-fiches-produits.yml');
foreach (array_keys($attendus) as $dossier) {
    $verifier(str_contains($workflow, '- ' . $dossier) && (str_contains($workflow, $dossier . '|') || str_contains($workflow, '|' . $dossier . ')')),
        'le workflow propose et accepte le plan ' . $dossier);
}
$verifier(str_contains($workflow, '"${REMPLACER}" = "REMPLACER"') && str_contains($workflow, '--remplacer'),
    'le workflow ne passe --remplacer que si l\'on tape REMPLACER');
echo $echecs === 0 ? 'tests_fiches_produits : OK (' . $total . " produits)\n" : 'tests_fiches_produits : ' . $echecs . " échec(s)\n";
exit($echecs === 0 ? 0 : 1);
