<?php
declare(strict_types=1);

/**
 * Sonde (lecture seule) : les promotions de TF Buddy d'un produit d'une boutique, et pourquoi le Marketing en garde ou en
 * écarte chacune (12/12/2026, Sam : « je suis sûr qu'il y a une promotion sur les cannellonis »). Lancée sur le serveur par
 * .github/workflows/sonde-promotions-tfb.yml, sur la copie déployée de l'API Social (/var/www/social). Que des GET de TF Buddy
 * (les quatre listes /admin/promotions/*, toutes les pages, et la fiche de chaque promotion trouvée) ; rien n'est écrit.
 *
 *   php sonde_promos_produit.php <dossier de l'API Social> <boutique> <mot du nom du produit>
 */
[, $dir, $shop, $mot] = $argv + [null, '/var/www/social', '4', 'cannel'];
require rtrim($dir, '/') . '/src/api.php';
$mot = mb_strtolower($mot);
$cherche = static fn (string $s): bool => str_contains(mb_strtolower($s), $mot);

echo "== Produits de la boutique $shop dont le nom contient « $mot » ==\n";
$ids = []; $cats = [];
foreach (sfCatalogue($shop) as $p) {
    if (!$cherche((string) $p['name'])) { continue; }
    $ids[(int) $p['apiId']] = (string) $p['name']; $cats[(int) $p['categoryId']] = true;
    echo '  ' . $p['apiId'] . ' · ' . $p['name'] . ' · catégorie ' . $p['categoryId'] . ' (' . $p['gamme'] . ') · webshop ' . ($p['webshop'] ? 'oui' : 'non') . "\n";
}
if (!$ids) { echo "  aucun\n"; }

echo "\n== Les listes de TF Buddy (toutes les pages) ==\n";
$brutes = [];
foreach (['bundles', 'buy-x-get-y', 'quantity', 'scheduled-product-discount'] as $t) {
    try { $l = socPromoPages($t); echo "  $t : " . count($l) . " promotion(s)\n"; foreach ($l as $x) { $brutes[(int) $x['id']] = ['_liste' => $t] + $x; } }
    catch (Throwable $e) { echo "  $t : ILLISIBLE — " . $e->getMessage() . "\n"; }
}

echo "\n== Chaque promotion qui touche ces produits (fiche lue) ==\n";
$trouvees = 0;
foreach ($brutes as $id => $x) {
    $type = strtoupper((string) ($x['promotion_type'] ?? ''));
    $route = match (true) { str_contains($type, 'BUNDLE') => 'bundles', str_contains($type, 'BUY') => 'buy-x-get-y', str_contains($type, 'QUANTITY') => 'quantity', default => 'scheduled-product-discount' };
    $nomListe = (string) ($x['name'] ?? '');
    try { $d = Tfb::get('/admin/promotions/' . $route . '/' . $id); $d = is_array($d['data'] ?? null) ? $d['data'] : $d; }
    catch (Throwable $e) { if ($cherche($nomListe)) { echo "  #$id « $nomListe » : fiche illisible — " . $e->getMessage() . "\n"; } continue; }
    if (!is_array($d)) { continue; }
    $n = socPromotionNorm($d + $x);
    $vise = $n !== null && (array_intersect(array_keys($ids), $n['produits']) || array_intersect(array_keys($cats), $n['categories']));
    if (!$vise && !$cherche($nomListe) && !$cherche(json_encode($d, JSON_UNESCAPED_UNICODE))) { continue; }
    $trouvees++;
    echo "  #$id [" . $x['_liste'] . "] « $nomListe » · statut " . ($x['status'] ?? '?') . ' · du ' . ($x['valid_from'] ?? '—') . ' au ' . ($x['valid_to'] ?? '—')
        . ' · portée ' . ($d['shop_scope_type'] ?? '?') . ' ' . json_encode($d['shop_ids'] ?? []) . "\n";
    if ($n === null) { echo "      → ÉCARTÉE : socPromotionNorm ne la lit pas (type « $type »)\n"; continue; }
    echo '      lue : court « ' . $n['court'] . ' » · libellé « ' . $n['libelle'] . ' » · produits ' . json_encode($n['produits']) . ' · catégories ' . json_encode($n['categories'])
        . ' · exclus ' . json_encode($n['exclus'] ?? []) . ' · cadeau ' . json_encode($n['cadeau']) . "\n";
    // Les créneaux (12/12/2026, Sam : « pour la promo, on n'a pas l'information de créneau ? par exemple tous les jeudis ») :
    // `schedule` = [{day_of_week 1-7, time_from, time_to}] dans le contrat ; ce que la fiche porte vraiment.
    echo '      créneaux : schedule ' . json_encode($d['schedule'] ?? null) . ' · activation ' . json_encode($d['activation_mode'] ?? null)
        . ' · canaux ' . json_encode($d['sales_channel_scope'] ?? null) . ' · clés de la fiche ' . implode(',', array_keys($d)) . "\n";
    $raisons = [];
    if (strtoupper((string) ($x['status'] ?? '')) !== 'ACTIVE') { $raisons[] = 'statut pas ACTIVE'; }
    $fin = substr((string) ($x['valid_to'] ?? ''), 0, 10); if ($fin !== '' && $fin < date('Y-m-d')) { $raisons[] = 'terminée'; }
    if (socPromoMuette($n)) { $raisons[] = 'muette (ni offre ni libellé lisible)'; }
    if (!$vise) { $raisons[] = 'ne vise ni ces produits ni leur catégorie (le nom seul en parle)'; }
    foreach ($ids as $pid => $pn) {
        $prod = null; foreach (sfCatalogue($shop) as $p) { if ((int) $p['apiId'] === $pid) { $prod = $p; } }
        $garde = $prod ? sfPromotionsDe($shop, $prod, [$n]) : [];
        echo '      sur ' . $pid . ' (' . $pn . ') : ' . ($garde ? 'GARDÉE' : 'écartée') . "\n";
    }
    if (empty($n['tous']) && !in_array($shop, $n['shops'], true)) { $raisons[] = "pas dans la boutique $shop"; }
    if ($raisons) { echo '      raisons possibles : ' . implode(' ; ', $raisons) . "\n"; }
}
if (!$trouvees) { echo "  aucune promotion de TF Buddy ne vise ces produits, leur catégorie, ni ne les nomme\n"; }

echo "\n== Les créneaux de toutes les promotions (liste, puis fiche si la liste ne les porte pas) ==\n";
$avec = 0; $lues = 0;
foreach ($brutes as $id => $x) {
    $sc = $x['schedule'] ?? null;
    if ($sc === null && $lues < 120) {
        $type = strtoupper((string) ($x['promotion_type'] ?? ''));
        $route = match (true) { str_contains($type, 'BUNDLE') => 'bundles', str_contains($type, 'BUY') => 'buy-x-get-y', str_contains($type, 'QUANTITY') => 'quantity', default => 'scheduled-product-discount' };
        try { $d = Tfb::get('/admin/promotions/' . $route . '/' . $id); $d = is_array($d['data'] ?? null) ? $d['data'] : $d; $sc = $d['schedule'] ?? null; $lues++; } catch (Throwable $e) { }
    }
    if (is_array($sc) && $sc) {
        $avec++;
        $jj = ['', 'lun', 'mar', 'mer', 'jeu', 'ven', 'sam', 'dim'];
        $cr = implode(', ', array_map(static fn ($w) => ($jj[(int) ($w['day_of_week'] ?? 0)] ?? '?') . ' ' . substr((string) ($w['time_from'] ?? ''), 0, 5) . '-' . substr((string) ($w['time_to'] ?? ''), 0, 5), $sc));
        echo '  #' . $id . ' ' . ($x['status'] ?? '?') . ' « ' . mb_substr((string) ($x['name'] ?? ''), 0, 40) . ' » ' . $cr . "\n";
    }
}
echo "  $avec promotion(s) sur " . count($brutes) . " ont des créneaux\n";

echo "\n== Ce que l'écran reçoit (sfAbPromos) ==\n";
foreach ($ids as $pid => $pn) {
    $l = sfAbPromos($shop, 'p' . $pid);
    echo '  ' . $pn . ' : ' . ($l === null ? 'promotions illisibles' : (count($l) ? implode(' | ', array_map(static fn ($x) => '#' . $x['id'] . ' ' . $x['court'], $l)) : 'aucune')) . "\n";
}
