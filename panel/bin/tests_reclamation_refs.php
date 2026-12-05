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
 * Reprise de l'audit D (04/12/2026) : les commandes LIVRÉES du magasin sont des livraisons qu'on réclame (bloquant 1, E2) ;
 * les noms des magasins viennent de l'API (`/consultant/shops`), plus de SQL ; les pièces jointes en liste blanche ; la ligne
 * livrée d'une réclamation (SKU, unité, plafond : livré × taille du colis, comme tfb-panel) ; le compte des pièces passées.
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
    public static array $plus = [];   // des réponses posées par un test (05/12/2026, audit complet, part 7)
    public static function configured(): bool { return true; }
    public static function get(string $path): mixed
    {
        if (array_key_exists($path, self::$plus)) { return self::$plus[$path]; }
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
            '/consultant/shops' => ['data' => [['id' => 2, 'representative_name' => 'Gosselies', 'name' => 'ATB 2'], ['id' => 5, 'name' => 'Namur'], ['id' => 0, 'name' => 'x'], ['id' => 6, 'name' => '']]],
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

// --- Les commandes livrées du magasin (achLire, le compte du magasin d'abord), à partir d'ici seulement ---------------
if (!function_exists('achLire')) {
    $GLOBALS['achLu'] = [];
    function achListe($d): array { return is_array($d) ? (array_is_list($d) ? $d : (is_array($d['data'] ?? null) ? $d['data'] : [])) : []; }
    function achLire(string $chemin, int $t = 25): array
    {
        $GLOBALS['achLu'][] = $chemin;
        $R = [
            '/shops/2/orders?status=DELIVERED' => ['data' => [
                ['id' => 486, 'id_shop' => 2, 'order_key' => 'SLF-1188', 'id_supplier' => 1, 'status' => 'DELIVERED', 'delivered_on' => '2026-11-27 08:00:00'],
                ['id' => 487, 'id_shop' => 9, 'order_key' => 'AUTRE', 'id_supplier' => 1, 'status' => 'DELIVERED', 'delivered_on' => '2026-11-28'],
                ['id' => 488, 'id_shop' => 2, 'order_key' => 'EN-ROUTE', 'id_supplier' => 1, 'status' => 'IN_TRANSIT']]],
            '/deliveries/486?include=products' => ['data' => ['id' => 486, 'id_shop' => 2, 'id_supplier' => 1, 'products' => [
                ['id_material' => 68, 'supplier_sku' => '1003351', 'id_unit' => 5, 'unit_name' => 'pcs', 'pack_size_in_base_unit' => 24, 'ordered_pack_qty' => 3, 'delivered_pack_qty' => 2],
                ['id_material' => 763, 'supplier_sku' => '2580156', 'id_unit' => 5, 'pack_size_in_base_unit' => 12, 'ordered_pack_qty' => 1, 'delivered_pack_qty' => 0]]]],
            '/deliveries/487?include=products' => ['data' => ['id' => 487, 'id_shop' => 9, 'products' => []]],
        ];
        $d = $R[$chemin] ?? null;
        return [$d, ['code' => $d === null ? 404 : 200, 'corps' => $d]];
    }
}
$r3 = rcRefsMagasin(2);
$liv = array_column($r3['livraisons'], null, 'id');
verifie('bloquant 1 : une commande livrée du magasin est une livraison qu’on réclame', ($liv['486']['source'] ?? '') === 'livrée' && $liv['486']['le'] === '2026-11-27' && $liv['486']['fournisseur'] === '1', json_encode($r3['livraisons']));
verifie('… pas celle d’un autre magasin, pas une commande en route', !isset($liv['487']) && !isset($liv['488']));
verifie('… la plus récente en tête, la note le dit', $r3['livraisons'][0]['id'] === '486' && !empty($r3['livreesLues']) && str_contains($r3['note'], 'livrées'));
// Audit fonctionnel du 04/12/2026, 6, « Différent » 8 : les livrées lues, la commande en cours chez le fournisseur (325) sort de
// la liste ; sans le compte du magasin (plus haut), elle y restait.
verifie('« Différent » 8 : les livrées lues, plus de livraison en cours (325)', !isset($liv['325']) && ($r['livraisons'][0]['id'] ?? '') === '325' && !str_contains($r3['note'], 'en cours'), json_encode(array_keys($liv)));

$x = rcLigneLivree(2, 486, 68);
verifie('§17 : la ligne livrée : SKU et unité de la livraison, plafond = livré × taille du colis', ($x['plafond'] ?? null) === 48.0 && $x['ligne']['supplier_sku'] === '1003351' && $x['ligne']['id_unit'] === 5 && $x['idFournisseur'] === 1, json_encode($x));
verifie('§17 : rien de livré sur la ligne : le commandé borne', (rcLigneLivree(2, 486, 763)['plafond'] ?? null) === 12.0);
verifie('§17 : une matière qui n’est pas dans la livraison : refusée (422)', (rcLigneLivree(2, 486, 999)['code'] ?? 0) === 422);
verifie('§17 : la livraison d’un autre magasin : refusée (403)', (rcLigneLivree(2, 487, 68)['code'] ?? 0) === 403);
verifie('§17 : une livraison illisible : relire (502)', (rcLigneLivree(2, 400, 68)['code'] ?? 0) === 502);

// Le plafond affiché avant l'envoi (décision du 04/12/2026, audit part 6, D7) : la même lecture que le refus, en lecture seule.
$_GET = ['shop' => '2', 'livraison' => '486', 'matiere' => '68'];
$x = ep_reclamation_plafond();
verifie('D7 : le plafond, l’unité et les colis livrés de la ligne', $x === ['ok' => true, 'plafond' => 48.0, 'unite' => 'pcs', 'colis' => 2.0, 'taille' => 24.0, 'livre' => true], json_encode($x));
$_GET = ['shop' => '2', 'livraison' => '486', 'matiere' => '763'];
$x = ep_reclamation_plafond();
verifie('D7 : rien de livré : le commandé, dit comme tel', ($x['plafond'] ?? null) === 12.0 && $x['livre'] === false && $x['colis'] === 1.0, json_encode($x));
$_GET = ['shop' => '2', 'livraison' => '487', 'matiere' => '68'];
$x = ep_reclamation_plafond();
verifie('D7 : la livraison d’un autre magasin : refusée, aucun plafond', ($x['error'] ?? '') === 'cette livraison n’est pas celle du magasin' && !isset($x['plafond']), json_encode($x));
$_GET = ['shop' => '2', 'livraison' => '486', 'matiere' => '999'];
$x = ep_reclamation_plafond();
verifie('D7 : une matière hors de la livraison : refusée', ($x['error'] ?? '') === 'cette matière n’est pas dans la livraison choisie' && !isset($x['plafond']), json_encode($x));
$_GET = ['shop' => '2', 'livraison' => 'x', 'matiere' => '68'];
$x = ep_reclamation_plafond();
verifie('D7 : paramètres manquants : refusés, rien n’est lu', ($x['error'] ?? '') === 'magasin, livraison et matière attendus', json_encode($x));
$_GET = [];

echo "Les noms des magasins, les pièces jointes\n";
verifie('les noms des magasins par l’API (/consultant/shops), sans SQL', rcNomsDesMagasins() === [2 => 'Gosselies', 5 => 'Namur'], json_encode(rcNomsDesMagasins()));
$P = rcPieces([['uuid' => '0f8fad5b-d9cb-469f-a165-70867728950e', 'original_name' => 'bon.pdf', 'url' => 'https://s3.example/x', 'path' => 'secret/x'], ['uuid' => '../etc/passwd'], 'x']);
verifie('§16 : les pièces jointes en liste blanche (l’uuid et le nom, jamais l’adresse)', $P === [['uuid' => '0f8fad5b-d9cb-469f-a165-70867728950e', 'nom' => 'bon.pdf']], json_encode($P));
verifie('§18 : les pièces passées : celles que TF Buddy dit avoir prises', rcPiecesPassees(['code' => 201, 'data' => ['inserted_id' => ['success' => true, 'uploaded' => [['uuid' => 'a']], 'failed' => [['name' => 'b']]]]], 2) === 1);
verifie('§18 : un 2xx muet : toutes ; un refus : aucune', rcPiecesPassees(['code' => 204, 'data' => null], 2) === 2 && rcPiecesPassees(['code' => 409, 'data' => []], 2) === 0);

echo "Audit complet du 05/12/2026, part 7\n";
/** La session (shared/src/acces.php en doublure) : null = personne (mode ouvert), sinon ['role', 'shops']. */
function accesIdentite(): ?array { return $GLOBALS['ID'] ?? null; }
$auj = date('Y-m-d') . ' 08:00:00';
PanelApi::$plus['/consultant/shops/material-complaints'] = ['shops' => [
    ['shop_id' => 2, 'complaints' => [['id' => 1, 'id_material' => 637, 'qty' => 2, 'status' => 'NEW', 'reported_at' => $auj]]],
    ['shop_id' => 5, 'complaints' => [['id' => 2, 'id_material' => 637, 'qty' => 2, 'status' => 'NEW', 'reported_at' => $auj]]],
    ['shop_id' => 6, 'complaints' => []]]];
// B1 : la matière 637 coûte 1,20 € au magasin 2 (lu par get, la volée ne l'a pas rendu) et 1,50 € au magasin 5 (lu de front).
PanelApi::$catalogues['/shops/5/materials'] = [['id' => 637, 'name' => 'Fond de pâte', 'base_unit_price_net' => 1.5]];
PanelApi::$paralleles = [];
$_GET = ['mois' => '3'];
$R = ep_fournisseurs_reclamations();
$m = array_column($R['lignes'] ?? [], 'montant', 'id');
verifie('B1 : chaque réclamation au prix de son magasin (2 × 1,20 € au magasin 2, 2 × 1,50 € au magasin 5)', ($m[1] ?? null) === 2.4 && ($m[2] ?? null) === 3.0, json_encode($m));
verifie('B1 : une lecture par magasin qui a des réclamations, de front (2 et 5 ; pas 6)', (PanelApi::$paralleles[0] ?? null) === [2 => '/shops/2/materials', 5 => '/shops/5/materials'], json_encode(PanelApi::$paralleles));
PanelApi::$paralleles = [];
$_GET = ['mois' => '3', 'shop' => '5'];
$R = ep_fournisseurs_reclamations();
verifie('B1 : un magasin : son prix, sa seule lecture', array_column($R['lignes'] ?? [], 'montant', 'id') === [2 => 3.0] && (PanelApi::$paralleles[0] ?? null) === [5 => '/shops/5/materials'], json_encode([$R['lignes'] ?? null, PanelApi::$paralleles]));
unset(PanelApi::$catalogues['/shops/5/materials']);
PanelApi::$plus['/shops/5/materials'] = null;
$_GET = ['mois' => '3'];
$m = array_column(ep_fournisseurs_reclamations()['lignes'] ?? [], 'montant', 'id');
verifie('B1 : le prix du magasin illisible : pas de montant, jamais celui d’un autre magasin', array_key_exists(2, $m) && $m[2] === null && $m[1] === 2.4, json_encode($m));
unset(PanelApi::$plus['/shops/5/materials']);
// B3 : une session de magasin ne lit que ses réclamations et leurs références ; le siège et le mode ouvert, le réseau.
$refus = static fn (int $s) => function_exists('rcRefusSession') ? rcRefusSession($s) : null;
$GLOBALS['ID'] = ['role' => 'franchise', 'shops' => ['5']];
verifie('B3 : la garde : sans magasin 400, un autre magasin 403, le sien rien', ($refus(0)[0] ?? 0) === 400 && ($refus(2)[0] ?? 0) === 403 && $refus(5) === null, json_encode([$refus(0), $refus(2), $refus(5)]));
$_GET = ['mois' => '3'];
$x = ep_fournisseurs_reclamations();
verifie('B3 : session du magasin 5 sans `shop` : refusée, rien du réseau', ($x['error'] ?? '') === 'magasin attendu' && !isset($x['lignes']), json_encode($x));
$_GET = ['mois' => '3', 'shop' => '2'];
$x = ep_fournisseurs_reclamations();
verifie('B3 : session du magasin 5 qui demande le magasin 2 : refusée', ($x['error'] ?? '') === 'acces' && !isset($x['lignes']), json_encode($x));
$_GET = ['mois' => '3', 'shop' => '5'];
$x = ep_fournisseurs_reclamations();
verifie('B3 : son magasin : ses réclamations seulement', array_column($x['lignes'] ?? [], 'shopId') === ['5'], json_encode($x['lignes'] ?? $x));
$_GET = [];
$x = ep_reclamation_refs();
verifie('B3 : les références sans `shop` : refusées', ($x['error'] ?? '') === 'magasin attendu' && !isset($x['livraisons']), json_encode($x));
$_GET = ['shop' => '2'];
$x = ep_reclamation_refs();
verifie('B3 : les références d’un autre magasin : refusées', ($x['error'] ?? '') === 'acces' && !isset($x['livraisons']), json_encode($x));
$_GET = ['mois' => '2'];
$x = ep_fournisseurs_reclamations(true);
verifie('B3 : l’appel interne (franchises.php, la synthèse) garde le réseau', count($x['lignes'] ?? []) === 2, json_encode($x));
$GLOBALS['ID'] = ['role' => 'siege', 'shops' => null];
$_GET = ['mois' => '3'];
$x = ep_fournisseurs_reclamations();
verifie('B3 : le siège lit le réseau sans `shop`', count($x['lignes'] ?? []) === 2, json_encode($x));
unset($GLOBALS['ID']);
$x = ep_fournisseurs_reclamations();
verifie('B3 : personne d’identifié (mode ouvert) : comme avant', count($x['lignes'] ?? []) === 2, json_encode($x));
$_GET = [];
unset(PanelApi::$plus['/consultant/shops/material-complaints']);

echo "\n" . ($ko ? "$ko échec(s), $ok réussi(s)\n" : "tout passe ($ok)\n");
exit($ko ? 1 : 0);
