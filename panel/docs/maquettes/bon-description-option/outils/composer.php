<?php
/**
 * Maquette « bon de commande : avec ou sans la description » (04/12/2026). Compose, avec le VRAI code du Marketing
 * (v1.30, en ligne), ce que la page Bon de commande du dashboard reçoit : les produits à cocher
 * (CatalogueService::webshopProducts, comme catalogue-products?direct=1) et l'aperçu du bon de la boutique
 * (CatalogueOrderFormService::previewShopForm), sur les réponses réelles de TF Buddy pour Gosselies (lues le 04/12/2026),
 * information_1 / information_2 pris dans plan_fiches.json. Conditions : un exemple (jours de retrait, délai, acompte).
 * Sortie : produits.json, bon-fr.json (avec la description), bon-fr-sans.json (la même, sans : ce que rendra l'option).
 * Lancer : MAR_DB_*=… php composer.php <dossier tfb> <plan_fiches.json> <sortie>
 */
declare(strict_types=1);

[$_, $tfb, $planFile, $out] = $argv;
require '/home/user/marketing/api/src/autoload.php';

// Aucun appel ne sort : le transport répond à la place de TF Buddy ; le jeton n'est posé que dans ce processus.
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
$webshop = new \Marketing\Repository\WebshopCatalogueRepository(new \Marketing\Support\ErpClient($transport));
$catalogues = new \Marketing\Service\CatalogueService(webshop: $webshop);
$forms = new \Marketing\Service\CatalogueOrderFormService($catalogues);
$info = $webshop->shop(3);
// La boutique (son nom et son n° de caisse, tels que TF Buddy les donne) : une ligne de mar_shop dans la base de test
// locale, le temps d'une transaction annulée à la fin — rien ne reste.
$pdo = \Marketing\Support\Database::connection();
$pdo->beginTransaction();
$brand = (int) $pdo->query('SELECT id FROM mar_brand ORDER BY id LIMIT 1')->fetchColumn();
$pdo->prepare("INSERT INTO mar_shop (brand_id, erp_shop_id, code, name) VALUES (?, 3, 'maquette-gosselies', ?)")->execute([$brand, $info['name'] ?? 'Gosselies']);
$shop = ['id' => (int) $pdo->lastInsertId(), 'erpShopId' => 3, 'name' => $info['name'] ?? 'Gosselies'];

$produits = $catalogues->webshopProducts([$shop]);
file_put_contents("$out/produits.json", json_encode($produits, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

// Les produits de Noël du plan, dans l'ordre du webshop.
$ids = array_values(array_filter(array_map(static fn (array $p): int => (int) $p['id'], $produits['products']), static fn (int $id): bool => isset($plan[(string) $id])));
$conditions = [
    'minDelay' => ['value' => 48, 'unit' => 'hours'], 'depositPct' => 30,
    'holidayDeadlines' => [['for' => '2026-12-24', 'until' => '2026-12-21'], ['for' => '2026-12-31', 'until' => '2026-12-28']],
    'pickup' => true, 'delivery' => ['enabled' => false, 'radiusKm' => null, 'feeCents' => null],
    'note' => ['fr' => '', 'nl' => ''],
    'pickupSlots' => [['date' => '2026-12-24', 'from' => '07:00', 'to' => '16:00'], ['date' => '2026-12-31', 'from' => '07:00', 'to' => '16:00']],
    'contact' => ['phone' => '', 'email' => ''], 'webshopUrl' => 'https://webshop.atelierby.be/?shop=3',
];
$body = ['title' => 'Noël 2026', 'langs' => ['fr'], 'products' => $ids, 'conditions' => $conditions];
file_put_contents("$out/bon-corps.json", json_encode(['ids' => $ids, 'conditions' => $conditions], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
foreach (['fr', 'nl'] as $lang) {
    $bon = $forms->previewShopForm($shop, $body, $lang);
    file_put_contents("$out/bon-$lang.json", json_encode($bon, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    foreach ($bon['categories'] as &$c) {
        foreach ($c['items'] as &$i) {
            $i['description'] = null;
        }
        unset($i);
    }
    unset($c);
    file_put_contents("$out/bon-$lang-sans.json", json_encode($bon, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    printf("%s : %d produits, %d avec description, %d avertissements\n", $lang, count($ids),
        count(array_filter(array_merge(...array_map(static fn ($c) => $c['items'], json_decode((string) file_get_contents("$out/bon-$lang.json"), true)['categories'])), static fn ($i) => $i['description'] !== null)),
        count($bon['warnings']));
}
$pdo->rollBack();
