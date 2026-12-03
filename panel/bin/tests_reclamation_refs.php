#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Les références d'une réclamation (rcRefsMagasin, panel/src/reclamations_magasin.php, 03/12/2026) : les matières
 * reliées au fournisseur par son CATALOGUE (catalog-mappings) s'ajoutent à celles que connected-materials rend.
 * Sans réseau : le panel est une doublure, la base une SQLite en mémoire.
 *
 *   php panel/bin/tests_reclamation_refs.php
 *
 * Ce qui doit rester vrai : une matière connectée garde son SKU et n'apparaît qu'une fois, même si le catalogue la relie
 * aussi ; une matière du catalogue seulement entre avec le SKU du catalogue, le nom, l'unité et le prix de la matière du
 * magasin ; une matière que le magasin n'a pas, ou une ligne sans SKU, n'entre pas ; une matière reliée par deux
 * références garde la première ; un catalogue illisible n'enlève rien ; les catalogues sont lus en parallèle.
 */

set_error_handler(static fn (int $n, string $m): bool => str_contains($m, 'http_response_code'), E_WARNING);

$ok = 0; $ko = 0;
function verifie(string $nom, bool $cond, string $detail = ''): void
{
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok  $nom\n"; }
    else { $ko++; echo "  KO  $nom" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}

// --- doublures : la base (les codes-barres appris), le panel --------------------------------------------------
final class Db
{
    public static ?PDO $p = null;
    public static function pdo(): PDO
    {
        if (!self::$p) { self::$p = new PDO('sqlite::memory:'); self::$p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); }
        return self::$p;
    }
    public static function fx(string $q): string
    {
        $q = (string) preg_replace('/,\s*KEY \w+ \([^)]*\)/', '', $q);
        return str_replace(') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4', ')', $q);
    }
    public static function exec(string $q, array $a = []): int { $s = self::pdo()->prepare(self::fx($q)); $s->execute($a); return $s->rowCount(); }
    public static function rows(string $q, array $a = []): array { $s = self::pdo()->prepare(self::fx($q)); $s->execute($a); return $s->fetchAll(PDO::FETCH_ASSOC); }
    public static function row(string $q, array $a = []): ?array { $r = self::rows($q, $a); return $r[0] ?? null; }
}

final class PanelApi
{
    public static ?string $lastError = null;
    public static array $catalogues = [];
    public static array $paralleles = [];
    public static function configured(): bool { return true; }
    public static function get(string $path): mixed
    {
        return match ($path) {
            '/material-complaint-reasons' => [['code' => 'product_quality', 'name' => 'Problème de qualité du produit']],
            '/shops/2/materials' => [
                ['id' => 68, 'name' => 'Briochette Chocolat', 'id_unit' => 5, 'unit_name' => 'pcs', 'base_unit_price_net' => 0.52],
                ['id' => 763, 'name' => 'Cinnamon rolls', 'id_unit' => 5, 'unit_name' => 'pcs', 'base_unit_price_net' => '0.94645833'],
                ['id' => 637, 'name' => 'Fond de pâte – 28 Ø', 'id_unit' => 5, 'unit_name' => 'pcs', 'base_unit_price_net' => 1.2],
                ['id' => 651, 'name' => '', 'id_unit' => 3, 'unit_name' => 'g', 'base_unit_price_net' => null],
            ],
            '/material-suppliers' => [['id' => 1, 'name' => 'SLFood'], ['id' => 702, 'name' => 'Berdiff s.a.']],
            '/material-suppliers/1/connected-materials' => [['id' => 68, 'name' => 'Briochette Chocolat', 'supplier_sku' => '1003351']],
            '/material-suppliers/702/connected-materials' => [],
            '/material-suppliers/1/upcoming-deliveries' => [['id' => 325, 'id_shop' => 2, 'order_key' => 'ORD-2-2FB0AC3CB14EE21B', 'order_date' => '2026-11-22', 'expected_date' => '2026-11-27', 'status' => 'IN_TRANSIT']],
            '/consultant/shops/material-complaints' => ['shops' => []],
            default => null,
        };
    }
    public static function getParallele(array $paths): array
    {
        self::$paralleles[] = $paths;
        $out = [];
        foreach ($paths as $k => $p) { $out[$k] = self::$catalogues[$p] ?? null; }
        return $out;
    }
}

require __DIR__ . '/../src/reclamations_magasin.php';

PanelApi::$catalogues = [
    '/material-suppliers/1/catalog-mappings' => [
        // déjà connectée : garde le SKU de connected-materials, une seule fois
        ['material_id' => 68, 'catalog_product_sku' => '9999999', 'catalog_product_name' => 'Briochette Choco'],
        // le cas du 03/12/2026 : le catalogue seulement
        ['material_id' => 763, 'catalog_product_sku' => '2580156', 'catalog_product_name' => 'Cinammon Rolls'],
        // deux références pour la même matière : la première
        ['material_id' => 637, 'catalog_product_sku' => '2580096', 'catalog_product_name' => 'Fond de pâte'],
        ['material_id' => 637, 'catalog_product_sku' => '2580106', 'catalog_product_name' => 'Fond de pâte (b)'],
        // pas une matière du magasin, puis une ligne sans SKU
        ['material_id' => 900, 'catalog_product_sku' => '2580200', 'catalog_product_name' => 'Ailleurs'],
        ['material_id' => 763, 'catalog_product_sku' => '', 'catalog_product_name' => 'Sans SKU'],
    ],
    // enveloppé dans data, nom vide au magasin : le nom du catalogue
    '/material-suppliers/702/catalog-mappings' => ['data' => [['material_id' => 651, 'catalog_product_sku' => '101004', 'catalog_product_name' => 'Poche Sauce Arrabiata']]],
];

$r = rcRefsMagasin(2);
$parId = [];
foreach ($r['matieres'] as $m) { $parId[$m['fournisseur'] . ':' . $m['id']][] = $m; }

verifie('les catalogues lus en un seul appel parallèle', count(PanelApi::$paralleles) === 1
    && array_values(PanelApi::$paralleles[0]) === ['/material-suppliers/1/catalog-mappings', '/material-suppliers/702/catalog-mappings'], json_encode(PanelApi::$paralleles));
verifie('connectée : une seule fois, son SKU fournisseur', count($parId['1:68'] ?? []) === 1 && $parId['1:68'][0]['sku'] === '1003351', json_encode($parId['1:68'] ?? null));
$c = $parId['1:763'][0] ?? [];
verifie('Cinnamon rolls : entre par le catalogue', $c !== [] && count($parId['1:763']) === 1, json_encode($parId['1:763'] ?? null));
verifie('… avec le SKU du catalogue, le nom, l’unité et le prix du magasin', ($c['sku'] ?? '') === '2580156' && ($c['nom'] ?? '') === 'Cinnamon rolls'
    && ($c['idUnite'] ?? 0) === 5 && ($c['unite'] ?? '') === 'pcs' && abs(($c['prix'] ?? 0) - 0.94645833) < 1e-9, json_encode($c));
verifie('deux références : la première', count($parId['1:637'] ?? []) === 1 && $parId['1:637'][0]['sku'] === '2580096', json_encode($parId['1:637'] ?? null));
verifie('une matière que le magasin n’a pas n’entre pas', !isset($parId['1:900']));
verifie('enveloppé dans data, nom vide au magasin : le nom du catalogue', ($parId['702:651'][0]['nom'] ?? '') === 'Poche Sauce Arrabiata'
    && $parId['702:651'][0]['sku'] === '101004' && $parId['702:651'][0]['idUnite'] === 3, json_encode($parId['702:651'] ?? null));
verifie('les livraisons du magasin suivent', ($r['livraisons'][0]['id'] ?? '') === '325');

// Un catalogue illisible (null) n'enlève rien : les connectées restent.
PanelApi::$catalogues = []; PanelApi::$paralleles = [];
$r2 = rcRefsMagasin(2);
verifie('catalogue illisible : les connectées restent, rien d’autre', array_map(fn ($m) => $m['id'], $r2['matieres']) === ['68'], json_encode($r2['matieres']));

echo "\n" . ($ko ? "$ko échec(s), $ok réussi(s)\n" : "tout passe ($ok)\n");
exit($ko ? 1 : 0);
