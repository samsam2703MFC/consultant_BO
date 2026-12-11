<?php
// Les trois cas de la maquette posts-texte-promo, passés par le vrai code (texte et visuel), sans base ni TF Buddy.
$SOC = dirname(__DIR__, 5) . '/marketing/app/api/social';
require $SOC . '/src/api.php';
$out = $argv[1] ?? __DIR__; @mkdir($out, 0777, true);
$tpl = ['id' => 'fp-offre', 'title' => '{offre} · {produit}', 'text' => '{offre} sur {produit} chez L’Atelier By {ville}, du {du} au {au} !',
    'textNl' => '{offre} op {produit} bij L’Atelier By {ville}, van {du} tot {au}!', 'promo' => ['kind' => 'offre'], 'period' => true,
    'visual' => ['style' => 'abricot', 'eyebrow' => 'Offre spéciale', 'eyebrowNl' => 'Speciale actie']];
$gd = imagecreatetruecolor(600, 600); imagesavealpha($gd, true); imagefill($gd, 0, 0, imagecolorallocatealpha($gd, 0, 0, 0, 127));
imagefilledellipse($gd, 300, 300, 560, 400, imagecolorallocate($gd, 190, 140, 80));
ob_start(); imagepng($gd); $png = ob_get_clean();
$photo = ['img' => ['data' => 'data:image/png;base64,' . base64_encode($png), 'w' => 600, 'h' => 600], 'detoure' => true];
$halle = ['id' => '4', 'name' => 'Halle', 'address' => 'Auguste Demaeghtlaan 227, 1500 Halle', 'phone' => '', 'hours' => '7h – 18h30', 'hoursNl' => '7u – 18u30', 'langs' => ['nl', 'fr']];
$corbais = ['id' => '1', 'name' => 'Corbais', 'address' => 'Grand Route 20, 1435 Corbais', 'phone' => '', 'hours' => '6h30 – 18h30', 'langs' => ['fr']];
// Les promotions comme TF Buddy les rend, normalisées par le vrai code.
$p24 = socPromotionNorm(['id' => 24, 'promotion_type' => 'BUY_X_GET_Y', 'name' => 'Cougnou 4+1', 'valid_from' => '2026-10-18', 'valid_to' => '2027-01-31', 'shop_scope_type' => 'ALL_SHOPS',
    'trigger' => ['quantity' => 4, 'category_ids' => [7], 'categories' => [['name' => 'Cougnou']]], 'reward' => ['type' => 'FREE', 'quantity' => 1, 'category_ids' => [7], 'categories' => [['name' => 'Cougnou']]]]);
$p39 = socPromotionNorm(['id' => 39, 'promotion_type' => 'BUY_X_GET_Y', 'name' => 'Sapin offert', 'valid_from' => '2026-10-31', 'valid_to' => '2026-12-30', 'shop_ids' => [1],
    'trigger' => ['quantity' => 20, 'category_ids' => [7], 'categories' => [['name' => 'Cougnou']]], 'reward' => ['type' => 'FREE', 'quantity' => 1, 'product_ids' => [55], 'products' => [['name' => 'Sapin de Noel en pain d\'épice']]]]);
$p30 = socPromotionNorm(['id' => 30, 'promotion_type' => 'BUY_X_GET_Y', 'name' => 'Cinnamon 4+1', 'shop_scope_type' => 'ALL_SHOPS',
    'trigger' => ['quantity' => 4, 'product_ids' => [30], 'products' => [['name' => 'Cinnamon rolls']]], 'reward' => ['type' => 'FREE', 'quantity' => 1, 'product_ids' => [30], 'products' => [['name' => 'Cinnamon rolls']]]]);
$cougnou = ['apiId' => 70, 'categoryId' => 7, 'name' => 'Cougnou - Sucre', 'price' => '2,90'];
$sapin = ['apiId' => 55, 'categoryId' => 9, 'name' => 'Sapin de Noel en pain d\'épice', 'price' => '9,90'];
$cinna = ['apiId' => 30, 'categoryId' => 3, 'name' => 'Cinnamon rolls', 'price' => '2,20'];
// sfPromotionsDe lit le nom de la boutique (socShop) : la mention est refaite ici avec le même sfMention.
$lie = static function (array $x, array $prod, array $s): ?array {
    $pid = (int) $prod['apiId']; $cid = (int) $prod['categoryId'];
    if (!in_array($pid, $x['produits'], true) && !in_array($cid, $x['categories'], true)) { return null; }
    $cad = $x['cadeau'];
    if ($cad !== null && !in_array($pid, $cad['produits'], true) && !in_array($cid, $cad['categories'], true)) { return null; }
    return ['genre' => 'promotion'] + $x + ['mention' => sfMention($x, $s['name'], 'fr'), 'mentionNl' => sfMention($x, $s['name'], 'nl'),
        'mentionLieu' => sfMention(['du' => null, 'au' => null] + $x, $s['name'], 'fr'), 'mentionLieuNl' => sfMention(['du' => null, 'au' => null] + $x, $s['name'], 'nl')];
};
$jour = '2026-12-14';
$cas = [
    '1-cougnou-halle' => [$halle, $cougnou, $p24, 'prix'],
    '2a-sapin-sur-cougnou-corbais' => [$corbais, $cougnou, $p39, 'prix'],
    '2-sapin-corbais' => [$corbais, $sapin, $p39, 'prix'],
    '3-cinnamon-halle' => [$halle, $cinna, $p30, 'vitrine'],
];
$res = [];
foreach ($cas as $k => [$s, $prod, $x, $mise]) {
    $api = $lie($x, $prod, $s);
    if ($api === null) { $res[$k] = ['propose' => false]; continue; }
    $du = $api['du']; $au = $api['au'];
    $L = sfLangue($s);
    $vars = ['produit' => $prod['name'], 'offre' => $L === 'nl' ? $api['courtNl'] : $api['court'], 'du' => $du ? sfDate($du) : '', 'au' => $au ? sfDate($au) : ''];
    $t = sfRemplir(sfPeriodeTexte($L === 'nl' ? $tpl['textNl'] : $tpl['text'], $du, $au, $jour), $vars);
    $t = sfAjouterPromo($t, $api, $L, true);
    $t = strtr($t, ['{ville}' => $s['name']]);
    $n = ['jour' => $jour, 'offre' => $api['court'], 'du' => $du, 'au' => $au, 'promotion' => ['court' => $api['court'], 'courtNl' => $api['courtNl'], 'du' => $du, 'au' => $au]];
    $img = socVaPost($s, $tpl, $prod, $n, $L, $photo, 'abricot', $mise);
    file_put_contents("$out/$k.jpg", base64_decode(substr($img, strpos($img, ',') + 1)));
    $res[$k] = ['propose' => true, 'langue' => $L, 'texte' => $t, 'bandeau' => socVaDonnees($s, $tpl, $prod, $n, $L)['bandeau']];
}
file_put_contents("$out/textes.json", json_encode($res, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
echo json_encode($res, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
