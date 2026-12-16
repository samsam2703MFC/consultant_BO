<?php
// Banc : le calcul du Marketing (CatalogueService::organise, le vrai), sans base ni TF Buddy. Rien ne part.
declare(strict_types=1);
require dirname(__DIR__, 5) . '/marketing/app/api/src/autoload.php';
use Marketing\Service\CatalogueService;
use Marketing\Service\CatalogueShopService;
$in = json_decode((string) stream_get_contents(STDIN), true);
$cat = $in['cat'];
if (($in['kind'] ?? '') === 'checks') {
    $doc = [['kind' => 'brand'], ['kind' => 'brand']];
    foreach ($cat['pages'] as $i => $p) {
        $libre = !in_array($p['layout'], CatalogueService::PRESENTATIONS, true) && ($p['category'] ?? null) === null && ($p['gamme'] ?? null) === null;
        $doc[] = in_array($p['layout'], CatalogueService::PRESENTATIONS, true) ? ['kind' => 'presentation', 'title' => $in['noms'][(string) $p['gamme']] ?? ''] : ['kind' => 'products', 'products' => $libre ? [] : [['id' => 1]]];
    }
    $doc[] = ['kind' => 'brand']; $doc[] = ['kind' => 'brand'];
    $l = CatalogueShopService::pagesLibres($doc, $cat['pages'], true);
    $n = count($doc);
    $items = [];
    if ($l) { $items[] = ['code' => 'pages-libres', 'level' => 'alerte', 'title' => $l['title'], 'text' => $l['text'] . ' « Passer à ' . ($n - 2) . ' pages » choisit les pages à retirer.', 'page' => $l['pages'][0], 'actions' => ['moins-de-pages', 'imprimer-ainsi'], 'seen' => false]; }
    $items[] = ['code' => 'prix', 'level' => 'ok', 'title' => 'Prix', 'text' => 'Les produits ont un prix au webshop de ma boutique.', 'page' => null, 'actions' => [], 'seen' => true];
    echo json_encode(['success' => true, 'data' => ['items' => $items, 'seen' => 1, 'total' => count($items), 'pages' => []]]);
    exit;
}
$body = $in['body'];
$noHead = array_map('intval', $body['gammesSansPresentation'] ?? $cat['gammesSansPresentation'] ?? []);
$sent = array_map(static fn ($p) => $p + ['gamme' => null, 'category' => null], $body['pages'] ?? $cat['pages']);
$r = CatalogueService::organise($sent, array_map('intval', $cat['gammeBlocks']), 8, true, [], $noHead);
$cat['pages'] = $r['pages'];
$cat['pageCount'] = $r['pageCount'];
$cat['gammesSansPresentation'] = $noHead;
if (isset($body['products'])) { $cat['products'] = $body['products']; }
echo json_encode(['success' => true, 'data' => $cat]);
