<?php
// Quarts offerts (12/12/2026, « Corriger les deux ») : la promotion #2 telle que TF Buddy la rend, passée par le vrai code,
// en texte et en visuel, dans les mises en page où la pastille est grande. Sans base ni TF Buddy.
$SOC = dirname(__DIR__, 5) . '/marketing/app/api/social';
require $SOC . '/src/api.php';
$out = $argv[1] ?? __DIR__ . '/quarts'; @mkdir($out, 0777, true);
$tpl = ['id' => 'fp-offre', 'title' => '{offre} · {produit}', 'text' => '{offre} sur {produit} chez L’Atelier By {ville}, du {du} au {au} !',
    'textNl' => '{offre} op {produit} bij L’Atelier By {ville}, van {du} tot {au}!', 'promo' => ['kind' => 'offre'], 'period' => true,
    'visual' => ['style' => 'abricot', 'eyebrow' => 'Offre spéciale', 'eyebrowNl' => 'Speciale actie']];
$gd = imagecreatetruecolor(600, 600); imagesavealpha($gd, true); imagefill($gd, 0, 0, imagecolorallocatealpha($gd, 0, 0, 0, 127));
imagefilledellipse($gd, 300, 300, 560, 560, imagecolorallocate($gd, 190, 140, 80));
ob_start(); imagepng($gd); $png = ob_get_clean();
$photo = ['img' => ['data' => 'data:image/png;base64,' . base64_encode($png), 'w' => 600, 'h' => 600], 'detoure' => true];
$halle = ['id' => '4', 'name' => 'Halle', 'address' => 'Auguste Demaeghtlaan 227, 1500 Halle', 'phone' => '', 'hours' => '7h – 19h', 'hoursNl' => '7u – 19u', 'langs' => ['nl', 'fr']];
$corbais = ['id' => '2', 'name' => 'Corbais', 'address' => 'Grand Route 20, 1435 Corbais', 'phone' => '', 'hours' => '6h30 – 18h30', 'langs' => ['fr']];
$cote = static fn (string $scope) => ['quantity' => 1, 'quantity_unit' => 'PIECE_FRACTION', 'category_ids' => [81125],
    'category_targets' => [['id_category' => 81125, 'portion_scope' => $scope]], 'categories' => [['id' => 81125, 'name' => 'Tartes – Ø 28 cm', 'portion_scope' => $scope]]];
$p2 = socPromotionNorm(['id' => 2, 'promotion_type' => 'BUY_X_GET_Y', 'name' => '4 Quarts  +  1 Gratuit', 'shop_scope_type' => 'ALL_SHOPS',
    'trigger' => $cote('ANY'), 'reward' => ['type' => 'FREE'] + $cote('ONE_QUARTER')]);
$prod = ['apiId' => 81, 'categoryId' => 81125, 'name' => 'Frangipane & Poire', 'price' => '24,90'];
$jour = '2026-12-14';
$res = [];
foreach (['corbais' => $corbais, 'halle' => $halle] as $sk => $s) {
    $L = sfLangue($s);
    $api = $p2 + ['mentionLieu' => sfMention(['du' => null, 'au' => null] + $p2, $s['name'], 'fr'), 'mentionLieuNl' => sfMention(['du' => null, 'au' => null] + $p2, $s['name'], 'nl'),
        'mention' => sfMention($p2, $s['name'], 'fr'), 'mentionNl' => sfMention($p2, $s['name'], 'nl')];
    $vars = ['produit' => $L === 'nl' ? 'Frangipane & Peer' : $prod['name'], 'offre' => $L === 'nl' ? $api['courtNl'] : $api['court'], 'du' => '', 'au' => ''];
    $t = strtr(sfAjouterPromo(sfRemplir(sfPeriodeTexte($L === 'nl' ? $tpl['textNl'] : $tpl['text'], null, null, $jour), $vars), $api, $L, true), ['{ville}' => $s['name']]);
    $n = ['jour' => $jour, 'offre' => $api['court'], 'du' => null, 'au' => null, 'promotion' => ['court' => $api['court'], 'courtNl' => $api['courtNl'], 'du' => null, 'au' => null]];
    foreach (['prix', 'promotion', 'etiquette', 'vitrine'] as $mise) {
        $img = socVaPost($s, $tpl, $prod + ['nameNl' => 'Frangipane & Peer'], $n, $L, $photo, 'abricot', $mise);
        file_put_contents("$out/$sk-$mise.jpg", base64_decode(substr($img, strpos($img, ',') + 1)));
    }
    $res[$sk] = ['langue' => $L, 'pastille' => $L === 'nl' ? $api['courtNl'] : $api['court'], 'texte' => $t];
}
file_put_contents("$out/textes.json", json_encode($res, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
echo json_encode($res, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
