#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Tests de Produits › Catégories et sections (consultant/src/categories_sections.php, 29/11/2026) — sans base, sans
 * réseau : le panel est une doublure.
 *
 *   php consultant/bin/tests_categories_sections.php
 *
 * Le calcul (les ventes de 8 semaines rattachées à chaque catégorie par son identifiant, même quand deux catégories
 * portent le même nom ; la part des ventes qui a une zone), puis l'écriture dans TF Buddy (PATCH, relu, constaté).
 */

ob_start();

final class Db
{
    public static array $exec = [];
    public static function exec(string $sql, array $a = []): void { self::$exec[] = [$sql, $a]; }
    public static function row(string $sql, array $a = []): ?array { return null; }
    public static function rows(string $sql, array $a = []): array { return []; }
}
final class PanelApi
{
    public static ?string $lastError = null;
    public static ?string $jetonImpose = null;
    public static array $reponses = [];
    public static array $lus = [];
    public static array $ecrits = [];
    /** Ce que le panel garde après un PATCH : [id => zone] ; null = il ignore le champ. */
    public static ?array $garde = [];
    public static int $code = 200;
    public static function configured(): bool { return true; }
    public static function consultantShops(): ?array { return [['id' => 2], ['id' => 3], ['id' => 0]]; }
    public static function get(string $p): mixed
    {
        self::$lus[] = $p;
        if ($p === '/product-categories' && is_array(self::$garde)) {
            $L = self::$reponses[$p] ?? null;
            if (!is_array($L)) { return null; }
            foreach ($L as &$c) { if (array_key_exists($c['id'], self::$garde)) { $c['id_production_area'] = self::$garde[$c['id']]; } }
            return $L;
        }
        return self::$reponses[$p] ?? null;
    }
    public static function getParallele(array $paths, int $front = 4, int $timeout = 25, bool $texte = false, bool $reessai = true): array
    {
        $o = [];
        foreach ($paths as $k => $p) { self::$lus[] = $p; $o[$k] = self::$reponses[$p] ?? null; }
        return $o;
    }
    public static function requete(string $m, string $p, ?array $b = null, int $t = 20): array
    {
        self::$ecrits[] = [$m, $p, $b];
        if (self::$code >= 300) { return ['code' => self::$code, 'data' => ['message' => 'Forbidden'], 'erreur' => 'HTTP ' . self::$code . ' : Forbidden']; }
        if (is_array(self::$garde) && preg_match('#^/product-categories/(\d+)$#', $p, $m2)) { self::$garde[(int) $m2[1]] = $b['id_production_area'] ?? null; }
        return ['code' => 200, 'data' => ['ok' => true], 'erreur' => null];
    }
}
$REGLAGES = [];
function setting(string $k, mixed $d = null): mixed { global $REGLAGES; return $REGLAGES[$k] ?? $d; }
function analyseListe($r): array { return is_array($r) && array_is_list($r) ? $r : (is_array($r['data'] ?? null) ? $r['data'] : []); }
$CORPS = [];
function body(): array { global $CORPS; return $CORPS; }
$JOURNAL = [];
function journalAdd(string $a, string $k, ?string $p, string $m, ?string $ts = null): void { global $JOURNAL; $JOURNAL[] = $m; }

require __DIR__ . '/../src/categories_sections.php';

$ok = 0; $ko = 0;
function verifie(string $nom, bool $cond, string $detail = ''): void
{
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok  $nom\n"; }
    else { $ko++; echo "  KO  $nom" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}

// --- le calcul ---------------------------------------------------------------------------------------------------------
echo "Le calcul\n";
$CATS = [
    ['id' => 1, 'name' => 'Pain', 'is_active' => 1, 'id_production_area' => 2, 'production_area_name' => 'Production Boulangerie'],
    ['id' => 2, 'name' => 'Tartes', 'is_active' => 1, 'id_production_area' => null, 'production_area_name' => ''],
    ['id' => 3, 'name' => 'Tartes', 'is_active' => 1, 'id_production_area' => 1, 'production_area_name' => 'Production Patisserie'],
    ['id' => 4, 'name' => 'Boissons froides', 'is_active' => 1, 'id_production_area' => null, 'production_area_name' => null],
    ['id' => 5, 'name' => 'Anti-Gaspi', 'is_active' => 0, 'id_production_area' => 3, 'production_area_name' => 'Vente'],
];
$LIGNES = [
    ['category_name' => 'Pain', 'group_name' => 'Boulangerie', 'product_id' => 10, 'sales_value' => '600.00'],
    ['category_name' => 'Tartes', 'group_name' => 'Tartes', 'product_id' => 20, 'sales_value' => '200.00'],
    ['category_name' => 'Tartes', 'group_name' => 'Tartes', 'product_id' => 30, 'sales_value' => '100.00'],
    ['category_name' => 'Boissons froides', 'group_name' => 'Boissons', 'product_id' => 40, 'sales_value' => '80'],
    ['category_name' => 'Boissons froides', 'group_name' => 'Boissons', 'product_id' => 41, 'sales_value' => '20'],
    ['category_name' => 'Inconnue', 'group_name' => null, 'product_id' => 50, 'sales_value' => '0'],
];
$R = cseCalcul($CATS, $LIGNES, [2 => [20, 21], 3 => [30]]);
$par = array_column($R['categories'], null, 'id');
verifie('deux catégories du même nom : chacune ses ventes, par ses produits', $par[2]['ca'] === 200.0 && $par[3]['ca'] === 100.0 && !$par[2]['ambigu'], json_encode([$par[2], $par[3]]));
verifie('la part des ventes avec une zone : (600 + 100) / 1 000 = 70 %', $R['total'] === 1000.0 && $R['avecZone'] === 700.0 && $R['couverture'] === 70.0, json_encode([$R['total'], $R['avecZone'], $R['couverture']]));
verifie('par CA décroissant ; produits vendus, groupe, zone', array_column($R['categories'], 'id')[0] === 1 && $par[4]['produits'] === 2 && $par[4]['groupe'] === 'Boissons' && $par[4]['zone'] === null && $par[1]['zone'] === 2 && $par[1]['zoneNom'] === 'Production Boulangerie');
verifie('toutes les catégories, même sans vente (inactive comprise)', count($R['categories']) === 5 && $par[5]['ca'] === 0.0 && $par[5]['actif'] === false);
verifie('les zones : celles que portent les catégories, triées par nom', array_column($R['zones'], 'nom') === ['Production Boulangerie', 'Production Patisserie', 'Vente'] && $R['zones'][0]['id'] === 2);
$R = cseCalcul($CATS, $LIGNES, []);
$par = array_column($R['categories'], null, 'id');
verifie('sans les produits des catégories en double : la première, marquée « nom en double »', $par[2]['ca'] === 300.0 && $par[2]['ambigu'] && $par[3]['ca'] === 0.0, json_encode([$par[2], $par[3]]));

// --- la lecture -------------------------------------------------------------------------------------------------------
echo "La lecture\n";
$au = date('Y-m-d', strtotime('-1 day')); $du = date('Y-m-d', strtotime($au . ' -55 days'));
PanelApi::$reponses = ['/product-categories' => $CATS,
    '/shops/2/statistics/sales/product-category-groups?date_from=' . $du . '&date_to=' . $au => array_slice($LIGNES, 0, 3),
    '/shops/3/statistics/sales/product-category-groups?date_from=' . $du . '&date_to=' . $au => array_slice($LIGNES, 3),
    '/product-categories/2/products' => [['id' => 20], ['id' => 21]], '/product-categories/3/products' => ['data' => [['id' => 30]]]];
$_GET = [];
$r = ep_produits_categories_sections();
verifie('8 semaines finies hier, les magasins du réseau, les produits des seuls noms en double',
    $r['periode'] === ['du' => $du, 'au' => $au] && in_array('/product-categories/2/products', PanelApi::$lus, true) && !in_array('/product-categories/1/products', PanelApi::$lus, true) && !preg_grep('#/shops/0/#', PanelApi::$lus), json_encode($r['periode']));
verifie('le calcul rendu', $r['couverture'] === 70.0 && count($r['categories']) === 5);
verifie('gardée une heure', (bool) array_filter(Db::$exec, static fn ($e) => $e[1][0] === 'cseDonnees'));
PanelApi::$lus = [];
$REGLAGES['cseDonnees'] = ['le' => time(), 'r' => ['garde' => true]];
verifie('relue dans l’heure sans relire le panel', (ep_produits_categories_sections()['garde'] ?? false) === true && PanelApi::$lus === []);
$_GET = ['rafraichir' => '1'];
verifie('« Relire » relit le panel', !isset(ep_produits_categories_sections()['garde']) && PanelApi::$lus !== []);
$_GET = []; unset($REGLAGES['cseDonnees']);
PanelApi::$reponses['/product-categories'] = null;
verifie('le panel muet : dit pourquoi', isset(ep_produits_categories_sections()['error']));
PanelApi::$reponses['/product-categories'] = $CATS;

// --- l'écriture -------------------------------------------------------------------------------------------------------
echo "L'écriture dans TF Buddy\n";
$CORPS = ['changements' => [['id' => 2, 'zone' => 1], ['id' => 4, 'zone' => 3]]];
PanelApi::$ecrits = []; PanelApi::$garde = []; $JOURNAL = []; Db::$exec = [];
$r = wr_produits_categories_sections();
verifie('un PATCH par catégorie, la zone seule', PanelApi::$ecrits === [['PATCH', '/product-categories/2', ['id_production_area' => 1]], ['PATCH', '/product-categories/4', ['id_production_area' => 3]]], json_encode(PanelApi::$ecrits));
verifie('relu et constaté : les deux passées', ($r['ok'] ?? false) === true && array_column($r['resultats'], 'ok') === [true, true] && $r['resultats'][0]['apres'] === 1 && $r['resultats'][0]['avant'] === null, json_encode($r));
verifie('au journal, et la lecture gardée oubliée', count($JOURNAL) === 2 && str_contains($JOURNAL[0], 'Tartes') && (bool) array_filter(Db::$exec, static fn ($e) => str_contains($e[0], 'DELETE') && $e[1] === ['cseDonnees']), json_encode([$JOURNAL, Db::$exec]));
PanelApi::$garde = null;   // le panel répond 200 mais ne garde pas le champ
$r = wr_produits_categories_sections();
verifie('le panel ignore le champ : constaté, pas compté', ($r['ok'] ?? true) === false && $r['resultats'][0]['ok'] === false && $r['resultats'][0]['apres'] === null && str_contains($r['resultats'][0]['erreur'], 'relue'), json_encode($r['resultats'][0]));
PanelApi::$garde = []; PanelApi::$code = 403;
$r = wr_produits_categories_sections();
verifie('refusé (403) : la réponse du panel, rien n’est compté', ($r['ok'] ?? true) === false && $r['resultats'][0]['code'] === 403 && str_contains($r['resultats'][0]['erreur'], 'Forbidden'), json_encode($r['resultats'][0]));
PanelApi::$code = 200;
foreach ([['changements' => []], ['changements' => [['id' => 99, 'zone' => 1]]], ['changements' => [['id' => 2, 'zone' => 42]]], ['changements' => [['id' => 2, 'zone' => '1']]], ['changements' => [['id' => 2, 'zone' => 1], ['id' => 2, 'zone' => 3]]]] as $x) {
    $CORPS = $x; PanelApi::$ecrits = []; http_response_code(200);
    $r = wr_produits_categories_sections();
    verifie('refusé avant d’écrire (422) : ' . json_encode($x), isset($r['error']) && http_response_code() === 422 && PanelApi::$ecrits === []);
}

echo "\n" . $ok . ' ok, ' . $ko . " KO\n";
exit($ko > 0 ? 1 : 0);
