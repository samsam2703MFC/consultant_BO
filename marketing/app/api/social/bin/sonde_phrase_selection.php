<?php
declare(strict_types=1);

/**
 * Sonde (lecture seule) : « La sélection » avec une phrase, sur une vraie boutique (16/12/2026, Sam : « Vérifie en ligne sur
 * Halle avec un vrai post »). Lancée sur le serveur par .github/workflows/sonde-phrase-selection.yml, sur la copie déployée
 * de l'API Social (/var/www/social). Elle appelle ce que le cockpit appelle — `produits` (sfAbProduits) puis `apercus`
 * (sfAbApercuPost) — sur les vrais produits de la boutique : rien n'est programmé ni publié (aucun sfPostCreer, aucun
 * appel à `posts`) ; seules les lectures gardées du Marketing (catalogue, promotions, menus) peuvent se rafraîchir.
 *
 *   php sonde_phrase_selection.php <dossier de l'API Social> <boutique>
 *
 * Chaque image rendue sort entre deux lignes « ==IMAGE <nom>== » et « ==FIN== » (data URI), que le workflow range en fichiers.
 */
[, $dir, $shop] = $argv + [null, '/var/www/social', '4'];
require rtrim($dir, '/') . '/src/api.php';

$t0 = microtime(true);
$pr = sfAbProduits($shop);
printf("== Produits de la boutique %s (%.1f s) ==\n", $shop, microtime(true) - $t0);
echo '  phraseMax ' . ($pr['phraseMax'] ?? '?') . ' · autresMax ' . ($pr['autresMax'] ?? '?') . ' · mise « selection » offerte : '
    . (in_array('selection', array_column($pr['mises'] ?? [], 'id'), true) ? 'oui' : 'NON') . "\n";
echo "  Phrases du réseau :\n";
foreach ($pr['phrases'] ?? [] as $p) {
    echo '    [' . $p['groupe'] . '] ' . $p['texte'] . ($p['accroche'] !== '' ? '  (accroche : ' . $p['accroche'] . ')' : '') . ($p['fr'] !== '' ? '  — fr : ' . $p['fr'] : '') . "\n";
}
foreach ($pr['lus'] ?? [] as $l) { echo '  lu : ' . $l['nom'] . ' — ' . ($l['lu'] ? 'oui' : 'non') . (isset($l['detail']) ? ' (' . $l['detail'] . ')' : '') . "\n"; }

// Les produits avec une photo : la gamme et les campagnes d'abord, puis le webshop par ses ventes.
$avec = [];
foreach ($pr['sources'] ?? [] as $s) {
    $n = 0;
    foreach ($s['produits'] as $p) { if (!empty($p['photo']) && empty($p['sansPhoto'])) { $n++; $avec[$p['id']] ??= ['nom' => $p['nomNl'] ?: $p['nom'], 'source' => $s['type'] . ' · ' . $s['titre'], 'rang' => $p['rang'] ?? null]; } }
    echo '  source ' . $s['type'] . ' « ' . $s['titre'] . ' » : ' . count($s['produits']) . " produit(s), $n avec photo\n";
}
uasort($avec, static fn ($a, $b) => [str_starts_with($a['source'], 'webshop') ? 1 : 0, $a['rang'] ?? 999] <=> [str_starts_with($b['source'], 'webshop') ? 1 : 0, $b['rang'] ?? 999]);
$ids = array_slice(array_keys($avec), 0, 4);
echo "  Choisis pour la sélection :\n";
foreach ($ids as $i) { echo "    $i · " . $avec[$i]['nom'] . ' (' . $avec[$i]['source'] . ")\n"; }
if (count($ids) < 2) { echo "ARRÊT : moins de deux produits avec une photo.\n"; exit(1); }

$modele = null;
foreach (sfCmModeles(true) as $m) { if (empty($m['gamme']) && ($m['id'] ?? '') === 'fp-produit') { $modele = 'fp-produit'; } }
if ($modele === null) { foreach (sfCmModeles(true) as $m) { if (empty($m['gamme'])) { $modele = (string) $m['id']; break; } } }
$jour = sfAbJourProvisoire($shop);
echo "\n== Aperçus « La sélection » (modèle $modele, jour $jour) — rien n'est programmé ==\n";
$phrases = $pr['phrases'] ?? [];
$reseau = $phrases[1]['texte'] ?? ($phrases[0]['texte'] ?? '');
$cas = [
    'a-sans-phrase-4-produits' => ['autres' => array_slice($ids, 1, 3)],
    'b-phrase-reseau' => ['autres' => array_slice($ids, 1, 3), 'phraseSelection' => $reseau],
    'c-phrase-libre' => ['autres' => array_slice($ids, 1, 3), 'phraseSelection' => 'Lekker warm deze winter'],
    'd-phrase-libre-2-produits' => ['autres' => array_slice($ids, 1, 1), 'phraseSelection' => 'Lekker warm deze winter'],
    'e-phrase-longue-2-lignes' => ['autres' => array_slice($ids, 1, 2), 'phraseSelection' => 'Vers gebakken in ons atelier, elke ochtend'],
    'f-phrase-refusee' => ['autres' => array_slice($ids, 1, 3), 'phraseSelection' => '-20 % op alles'],
];
foreach ($cas as $nom => $c) {
    $prop = ['modele' => $modele, 'produit' => $ids[0], 'fond' => 'creme', 'mise' => 'selection', 'jour' => $jour, 'heure' => '11:00'] + $c;
    $t0 = microtime(true);
    try { $n = sfAbApercuPost($shop, ['proposition' => $prop])['proposition']; }
    catch (Throwable $e) { printf("  %s : ERREUR %s — %s\n", $nom, get_class($e), $e->getMessage()); continue; }
    printf("  %s (%.1f s)\n", $nom, microtime(true) - $t0);
    echo '    demandée : ' . ($c['phraseSelection'] ?? '—') . "\n";
    echo '    relue : ' . json_encode($n['phraseSelection'] ?? null, JSON_UNESCAPED_UNICODE) . ' · accroche ' . json_encode($n['accrocheSelection'] ?? null, JSON_UNESCAPED_UNICODE)
        . ' · libre (« À valider ») ' . json_encode($n['phraseLibre'] ?? null) . ' · mise ' . ($n['mise'] ?? '?') . ' · autres ' . json_encode($n['autres'] ?? []) . "\n";
    if (!empty($n['erreurs'])) { echo '    erreurs : ' . implode(' | ', $n['erreurs']) . "\n"; }
    echo '    texte : ' . str_replace("\n", "\n            ", trim((string) ($n['texte'] ?? ''))) . "\n";
    if (!empty($n['image']) && str_starts_with((string) $n['image'], 'data:image/')) { echo "==IMAGE $nom==\n" . $n['image'] . "\n==FIN==\n"; }
    else { echo "    (pas d'image)\n"; }
}
