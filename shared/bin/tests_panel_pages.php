<?php
// PanelApi::toutes — toutes les pages d'une liste du panel (28/11/2026 : GET /products s'arrêtait à 500 produits).
//   php shared/bin/tests_panel_pages.php
declare(strict_types=1);
require dirname(__DIR__) . '/src/panel_api.php';

$ok = 0; $ko = 0;
$v = static function (bool $c, string $q) use (&$ok, &$ko): void { echo ($c ? '  ✓ ' : '  ✗ ') . $q . "\n"; $c ? $ok++ : $ko++; };
$catalogue = array_map(static fn (int $i) => ['id' => $i, 'name' => 'Produit ' . $i], range(1, 1234));
$page = static function (string $p): array { parse_str((string) parse_url($p, PHP_URL_QUERY), $q); return [(int) ($q['page'] ?? 0), (int) ($q['per_page'] ?? 0)]; };

// 1. Une API qui pagine (500 par page, enveloppe {data, meta}) : les 1 234 produits, sans page de trop.
$appels = 0;
$l = PanelApi::toutes('/products', 500, 40, static function (string $p) use (&$appels, $catalogue, $page) {
    $appels++; [$n, $pp] = $page($p);
    return ['data' => array_slice($catalogue, ($n - 1) * $pp, $pp), 'meta' => ['total' => count($catalogue)]];
});
$v(count($l) === 1234 && $l[1233]['id'] === 1234, 'API paginée : les 1 234 produits (pas seulement les 500 de la première page)');
$v($appels === 3, 'deux pages pleines puis une de 234 : trois appels, pas de page vide demandée (' . $appels . ')');

// 2. Une liste plus courte qu'une page (un magasin de 300 produits) : UN appel, comme avant.
$appels = 0;
$l = PanelApi::toutes('/shops/3/products/available', 500, 40, static function (string $p) use (&$appels, $catalogue) { $appels++; return ['data' => array_slice($catalogue, 0, 300)]; });
$v(count($l) === 300 && $appels === 1, 'liste de 300 : lue en un seul appel');

// 3. Une API qui ignore la pagination (toujours la même liste) : on s'arrête à la deuxième page, sans doublon.
$appels = 0;
$l = PanelApi::toutes('/products', 500, 40, static function (string $p) use (&$appels, $catalogue) { $appels++; return array_slice($catalogue, 0, 500); });
$v(count($l) === 500 && $appels === 2, 'pagination ignorée : les 500, deux appels, pas de boucle');

// 4. Une API qui refuse les paramètres de page : repli sur l'appel nu.
$vus = [];
$l = PanelApi::toutes('/products', 500, 40, static function (string $p) use (&$vus, $catalogue) { $vus[] = $p; return str_contains($p, 'page=') ? null : ['items' => array_slice($catalogue, 0, 30)]; });
$v(count($l) === 30 && $vus === ['/products?page=1&per_page=500', '/products'], 'paramètres refusés : repli sur GET /products');

// 5. Un chemin qui a déjà des paramètres ; une panne en cours de route garde ce qui est lu.
$vus = [];
$l = PanelApi::toutes('/shops/3/products/available?active=1', 2, 40, static function (string $p) use (&$vus, $catalogue, $page) { $vus[] = $p; [$n] = $page($p); return $n === 3 ? null : array_slice($catalogue, ($n - 1) * 2, 2); });
$v(count($l) === 4 && str_starts_with($vus[0], '/shops/3/products/available?active=1&page=1'), 'paramètres déjà présents (&page=…), panne à la page 3 : les 4 premiers gardés');

// 6. Le catalogue d'un magasin (produitsDisponibles) passe par toutes les pages : vérifié dans le code.
$src = (string) file_get_contents(dirname(__DIR__) . '/src/panel_api.php');
$v(str_contains($src, "self::toutes('/shops/' . \$shopId . '/products/available')"), 'produitsDisponibles lit toutes les pages du magasin');
$ap = (string) file_get_contents(dirname(__DIR__, 2) . '/consultant/src/analyse_produits.php');
$v(substr_count($ap, 'PanelApi::toutes(') === 3 && !str_contains($ap, "PanelApi::get('/products')"), 'analyse des produits : catalogue, fournisseurs et catégories lus en entier');

echo "\n$ok réussis, $ko échoués\n";
exit($ko ? 1 : 0);
