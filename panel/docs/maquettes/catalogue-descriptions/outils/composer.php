<?php
/**
 * Maquette « description du webshop au catalogue et au bon » (04/12/2026) : compose, avec le VRAI code du Marketing,
 * les produits de Gosselies (réponses réelles de TF Buddy, lues ce jour, avec information_1 / information_2 pris dans
 * consultant/docs/fiches-noel/plan_fiches.json — les textes validés que l'autre session écrit dans TF Buddy), trois pages
 * de catalogue et le bon de commande (CatalogueOrderFormService::compose), en FR et NL. Sortie : doc-fr.json, bon-fr.json…
 * Lancer : MAR_DB_*=… php composer.php <dossier tfb> <plan_fiches.json> <sortie>
 */
declare(strict_types=1);

[$_, $tfb, $planFile, $out] = $argv;
require '/home/user/marketing/api/src/autoload.php';

// Aucun appel ne sort : le transport ci-dessous répond à la place de TF Buddy. Le jeton n'est qu'un mot posé dans
// l'environnement de ce seul processus (Keys::get s'y rabat), jamais écrit dans erp_cles.
\Marketing\Support\Env::set('MAR_ERP_API_BASE', 'https://atelierby.test');
\Marketing\Support\Env::set('MAR_ERP_API_TOKEN', 'JETON-MAQUETTE');

$plan = [];
foreach (json_decode((string) file_get_contents($planFile), true)['produits'] as $p) {
    $plan[(string) $p['id']] = $p;
}
$rows = static function (string $file) use ($plan): array {
    $d = json_decode((string) file_get_contents($file), true);
    $rows = isset($d['data']) ? $d['data'] : $d;
    foreach ($rows as &$r) {
        if (isset($plan[(string) $r['id']])) {
            $r['information_1'] = $plan[(string) $r['id']]['information_1'];
            $r['information_2'] = $plan[(string) $r['id']]['information_2'];
        }
    }
    return $rows;
};
$fr = $rows($tfb . '/s3.json');
$nl = $rows($tfb . '/s3nl.json');
$transport = static function (string $url, array $h = [], int $t = 5, string $m = 'GET', ?string $b = null) use ($fr, $nl, $tfb): array {
    $p = (string) parse_url($url, PHP_URL_PATH);
    if ($p === '/api/v1/shops/3/products/available') {
        return [200, (string) json_encode(str_contains($url, 'lang_code=nl') ? $nl : $fr)];
    }
    if ($p === '/api/v1/product-availability-periods') {
        return [200, (string) file_get_contents($tfb . '/periods.json')];
    }
    if ($p === '/api/v1/shops') {
        return [200, (string) file_get_contents($tfb . '/shops.json')];
    }
    return [404, '{}'];
};
$repo = new \Marketing\Repository\WebshopCatalogueRepository(new \Marketing\Support\ErpClient($transport));
$read = $repo->products(3);
$byId = array_column($read['products'], null, 'id');
$shop = $repo->shop(3);

foreach (['fr', 'nl'] as $lang) {
    $item = static function (int $id) use ($byId, $lang): array {
        $p = $byId[$id];
        return [
            'kind' => 'product', 'id' => $id, 'name' => $lang === 'nl' ? $p['nameNl'] : $p['name'], 'imageUrl' => $p['image'],
            'categoryId' => $p['categoryId'], 'gammes' => $p['gammes'],
            'priceCents' => $p['webPrice'] === null ? null : (int) round($p['webPrice'] * 100), 'oldPriceCents' => null, 'promo' => null,
            'currency' => 'EUR', 'availability' => null, 'weightGrams' => $p['weightGrams'], 'allergens' => $p['allergens'],
            'description' => $lang === 'nl' ? $p['descriptionNl'] : $p['description'],
        ];
    };
    $nlx = $lang === 'nl';
    $page = static fn (string $layout, string $title, array $ids, array $extra = []): array => $extra + [
        'kind' => 'products', 'locked' => false, 'layout' => $layout, 'template' => 'A', 'header' => 'titre', 'script' => false,
        'category' => null, 'gamme' => 8, 'gammeTitle' => $nlx ? 'Kerst' : 'Noël', 'gammeImageUrl' => null, 'title' => $title,
        'drawing' => 'img/print/noel.png', 'drawingUrl' => null, 'products' => array_map($item, $ids), 'availabilityFooter' => null,
    ];
    $doc = [
        'catalogue' => ['id' => 1, 'title' => 'Noël 2026', 'format' => 'A5', 'owner' => 'marque', 'pageCount' => 8],
        'version'   => ['shop' => ['id' => 3, 'erpShopId' => 3, 'name' => $shop['name'] ?? 'Gosselies', 'address' => $shop['address'] ?? '', 'phone' => $shop['phone'] ?? '', 'hours' => $shop['hours'] ?? ''], 'lang' => $lang],
        'charter'   => ['logoUrl' => null, 'colors' => ['primary' => '#8D1D2C', 'secondary' => '#F3E6D8', 'accent' => '#B0792A', 'ink' => '#241C1A']],
        'warnings'  => [],
        'pages'     => [
            $page('grille', 'Cougnous', [4100001, 4100016, 4100003, 4100002, 6700139]),
            $page('vedette', $nlx ? 'Kerststronken' : 'Bûches', [6700147, 4100011, 4100007]),
            $page('une_image', $nlx ? 'Feestgebak' : 'Pâtisserie de fêtes', [6700154]),
            ['kind' => 'back', 'locked' => true, 'qrUrl' => 'https://webshop.atelierby.be/?shop=3', 'host' => 'webshop.atelierby.be'],
        ],
    ];
    file_put_contents("$out/doc-$lang.json", json_encode($doc, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    $bon = \Marketing\Service\CatalogueOrderFormService::compose($doc, [], null, $lang);
    file_put_contents("$out/bon-$lang.json", json_encode($bon, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    printf("%s : %d produits, %d avec description\n", $lang, count($bon['categories'][0]['items'] ?? []) + count($bon['categories'][1]['items'] ?? []) + count($bon['categories'][2]['items'] ?? []),
        count(array_filter(array_merge(...array_map(static fn ($c) => $c['items'], $bon['categories'])), static fn ($i) => $i['description'] !== null)));
}
