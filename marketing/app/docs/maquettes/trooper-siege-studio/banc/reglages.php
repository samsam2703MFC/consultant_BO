<?php
/**
 * Banc de la maquette « Trooper du siège par le studio » (17/12/2026) — PAS du module. Les réglages du visuel d'un post de
 * modèle, pour un magasin (socVisReglages : le modèle « Produit du jour », le produit, son prix, la langue de la Page),
 * et le visuel que le serveur en dessine aujourd'hui (socVisModele). Le produit est réel (TF Buddy, lu par le proxy).
 *   COCKPIT_DB_NAME=marketing_test … php banc/reglages.php <nom NL>   → banc/reglages.json, banc/serveur-{4,2}.jpg
 */
declare(strict_types=1);
if (!preg_match('/_test$/', (string) getenv('COCKPIT_DB_NAME'))) { fwrite(STDERR, "base de test seulement\n"); exit(1); }
require dirname(__DIR__, 4) . '/api/social/src/api.php';
$photoUrl = 'https://pub-fc35ffe3a6ef44d0a562b4776c00e211.r2.dev/webshop/products/4100007/fd0cb3b31a2b4b9de2ac0224d1cadbb8.webp';
$tpl = array_values(array_filter(sfModeles(true), static fn ($m) => $m['id'] === 'fp-produit'))[0];
$prod = ['name' => 'Bûche Chocolat - 4/6 personnes', 'nameNl' => $argv[1] ?? 'Bûche Chocolat - 4/6 personen', 'price' => '24,90'];
$out = [];
foreach (['4' => 'nl', '2' => 'fr'] as $shop => $L) {
    $shop = (string) $shop;
    $champs = ['product' => $prod, 'discount' => null, 'offer' => null, 'promoPrice' => null, 'from' => null, 'to' => null, 'free' => ''];
    $v = socVisReglages($tpl, $champs, $L, ['src' => $photoUrl, 'cut' => false], 'carre');
    $v['title'] = socFill((string) $v['title'], socShop($shop), null, $L);
    $img = socVisModele($v, socVisImage($photoUrl));
    file_put_contents(__DIR__ . "/serveur-$shop.jpg", base64_decode(substr($img, strpos($img, ',') + 1)));
    $out[$shop] = ['langue' => $L, 'magasin' => socNomDePage((string) socShop($shop)['name']), 'reglages' => $v];
}
file_put_contents(__DIR__ . '/reglages.json', json_encode($out, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
echo "ok\n";
