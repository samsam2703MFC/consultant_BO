#!/usr/bin/env php
<?php
declare(strict_types=1);
ob_start(); // http_response_code() des lectures, sans en-têtes déjà partis

/**
 * Tests de Marketing › Boutique en ligne › Produits (panel/src/boutique_produits.php, 05/12/2026) — sans base, sans réseau.
 *
 *   php panel/bin/tests_boutique_produits.php
 *
 * LA question (Sam : « fais tous les tests pour être sûr que si un magasin retire son produit tous les magasins ne
 * retirent pas leur produit ») : un TF Buddy en doublure qui tient l'état de vente d'un produit magasin par magasin.
 *   - ce qui part : UNE écriture, `PATCH /shops/{magasin}/products/{produit}`, corps `{"sale_enabled": 0|1}` et rien
 *     d'autre, avec le compte du magasin ; jamais `max_portion_price` (TF Buddy l'appliquerait à TOUS les magasins), jamais
 *     `PATCH /products/{id}` ni `…/sale-availability`, quoi qu'envoie le navigateur ;
 *   - le magasin : celui de la session ET celui du jeton ; un autre magasin, rien ne part ;
 *   - les autres magasins sont lus avant (sans cette lecture, rien ne part) et après ; avec un TF Buddy qui se tromperait
 *     (la coupure appliquée partout), le cockpit remet les autres magasins comme avant et alerte ;
 *   - un produit obligatoire ne se coupe pas ; un magasin ne rouvre que ce qu'il a coupé d'ici.
 * L'essai réel sur TF Buddy : panel/tools/essai_vente_magasin.php.
 */

// --- doublures -----------------------------------------------------------------------
/** La base : panel_vente_coupee en mémoire. */
final class Db
{
    public static array $coupes = [];   // "shop|produit" => ligne
    public static function config(): array { return []; }
    public static function exec(string $s, array $a = []): int
    {
        if (str_starts_with($s, 'INSERT INTO panel_vente_coupee')) {
            self::$coupes[$a[0] . '|' . $a[1]] = ['shop_id' => $a[0], 'produit_id' => $a[1], 'produit' => $a[2], 'categorie' => $a[3], 'categorie_id' => $a[4], 'prix' => $a[5], 'coupe_le' => $a[6], 'coupe_par' => $a[7]];
        }
        if (str_starts_with($s, 'DELETE FROM panel_vente_coupee')) { unset(self::$coupes[$a[0] . '|' . $a[1]]); }
        return 1;
    }
    public static function row(string $s, array $a = []): ?array { return null; }
    public static function rows(string $s, array $a = []): array
    {
        return str_contains($s, 'FROM panel_vente_coupee') ? array_values(array_filter(self::$coupes, static fn ($r) => $r['shop_id'] === $a[0])) : [];
    }
}

/**
 * TF Buddy, en doublure : l'état de vente du produit 500 (et des autres) magasin par magasin, la liste en vente de chaque
 * magasin, le modèle de la semaine. `$bug = 'partout'` : il applique une coupure à TOUS les magasins (ce que ferait un
 * `max_portion_price` glissé dans le corps) ; `$muet` : il ne rend plus l'état du réseau.
 */
final class Tfb
{
    public const MAGASINS = [2 => 'Atelier by Berlo - Corbais', 3 => 'Atelier by Max & Sandra - Gosselies', 4 => 'Atelier by - Halle', 5 => 'Atelier by Harmonie - Sombreffe'];
    public static array $vente = [];        // produit => [magasin => 0|1]
    public static array $obligatoires = [501];
    public static ?string $bug = null;
    public static bool $muet = false;       // sale-availability illisible
    public static bool $muetApres = false;  // illisible après la première écriture
    public static bool $modele = true;      // le modèle de la semaine se lit
    public static ?int $codeEcriture = null;
    public static array $envois = [];       // [compte, méthode, chemin, corps]
    public const PRODUITS = [
        500 => ['name' => 'Pain 10 Céréales', 'id_category' => 20, 'category_name' => 'Pain', 'portion_price_gross' => '3.10', 'max_portion_price' => '3.50', 'webshop_active' => 1, 'click_and_collect' => 1, 'office_delivery' => 1],
        501 => ['name' => 'Pain Demi-Gris', 'id_category' => 20, 'category_name' => 'Pain', 'portion_price_gross' => '3.10', 'webshop_active' => 1, 'click_and_collect' => 1, 'office_delivery' => 1],
        502 => ['name' => 'Tarte Fraises', 'id_category' => 10, 'category_name' => 'Tarte Fruits Frais', 'portion_price_gross' => '23.90', 'webshop_active' => 0, 'click_and_collect' => 0, 'office_delivery' => 0],
        503 => ['name' => 'Quiche au poids', 'id_category' => 30, 'category_name' => 'Quiches', 'portion_price_gross' => '0.00', 'webshop_active' => 1, 'click_and_collect' => 1, 'office_delivery' => 0],
    ];
    public static function raz(): void
    {
        self::$vente = [];
        foreach (array_keys(self::PRODUITS) as $p) { self::$vente[$p] = [2 => 1, 3 => 1, 4 => 1, 5 => 1]; }
        self::$vente[502][4] = 0;   // Halle ne vend déjà pas la tarte aux fraises
        self::$obligatoires = [501]; self::$bug = null; self::$muet = false; self::$muetApres = false; self::$modele = true; self::$codeEcriture = null; self::$envois = [];
        Db::$coupes = [];
    }
    public static function appel(string $compte, string $m, string $p, ?array $b): array
    {
        self::$envois[] = [$compte, $m, $p, $b];
        $ok = static fn ($d) => ['code' => 200, 'corps' => $d, 'erreur' => null, 'compte' => $compte];
        if ($m === 'GET' && preg_match('#^/shops/(\d+)/products/available#', $p, $x)) {
            $L = [];
            foreach (self::PRODUITS as $id => $f) {
                if (!empty(self::$vente[$id][(int) $x[1]])) {
                    $L[] = ['id' => $id] + $f + ['availability_periods' => [['id' => 1, 'name' => '🥖 Gamme Standard', 'is_recurring' => 1, 'is_active' => 1, 'from_md' => 101, 'to_md' => 1231]]];
                }
            }
            return $ok($L);
        }
        if ($m === 'GET' && preg_match('#^/panel/shops/(\d+)/production/weekly-template#', $p, $x)) {
            if ($compte !== 'magasin' || !self::$modele) { return ['code' => 404, 'corps' => ['description' => 'ORDER_NOT_FOUND'], 'erreur' => null, 'compte' => $compte]; }
            return $ok(['success' => true, 'data' => ['shop_id' => (int) $x[1], 'products' => array_map(static fn ($id) => ['id_product' => $id, 'is_mandatory_assortment' => in_array($id, self::$obligatoires, true)], array_keys(self::PRODUITS))]]);
        }
        if ($m === 'GET' && preg_match('#^/products/(\d+)/sale-availability$#', $p, $x)) {
            if (self::$muet || !isset(self::$vente[(int) $x[1]])) { return ['code' => 500, 'corps' => null, 'erreur' => null, 'compte' => $compte]; }
            return $ok(array_map(static fn ($s) => ['id' => $s, 'representative_name' => self::MAGASINS[$s], 'name' => 'x', 'sale_enabled' => self::$vente[(int) $x[1]][$s]], array_keys(self::MAGASINS)));
        }
        if ($m === 'PATCH' && preg_match('#^/shops/(\d+)/products/(\d+)$#', $p, $x)) {
            if (self::$codeEcriture !== null) { return ['code' => self::$codeEcriture, 'corps' => self::$codeEcriture === 0 ? null : ['description' => self::$codeEcriture === 403 ? 'FORBIDDEN' : 'FAILED_UPDATE_PRODUCT'], 'erreur' => null, 'compte' => $compte]; }
            $v = (int) ($b['sale_enabled'] ?? -1);
            // Le vrai TF Buddy : un `max_portion_price` non nul envoie tout le corps à TOUS les magasins.
            $partout = self::$bug === 'partout' && $compte === 'magasin' || isset($b['max_portion_price']);
            foreach (array_keys(self::MAGASINS) as $s) { if ($v >= 0 && ($partout || $s === (int) $x[1])) { self::$vente[(int) $x[2]][$s] = $v; } }
            if (self::$muetApres) { self::$muet = true; }
            return ['code' => 204, 'corps' => null, 'erreur' => null, 'compte' => $compte];
        }
        return ['code' => 404, 'corps' => ['description' => 'NOT_FOUND_TEST'], 'erreur' => null, 'compte' => $compte];
    }
    /** Les écritures parties (tout ce qui n'est pas un GET). */
    public static function ecritures(): array { return array_values(array_filter(self::$envois, static fn ($e) => $e[1] !== 'GET')); }
}
/** Les comptes du cockpit (consultant). */
final class PanelApi
{
    public static ?string $jetonImpose = null;
    public static function configured(): bool { return true; }
    public static function sondeGet(string $p, int $t = 12): array { return Tfb::appel('cockpit', 'GET', $p, null); }
    public static function requete(string $m, string $p, ?array $b = null, int $t = 20): array { $r = Tfb::appel('cockpit', $m, $p, $b); return ['code' => $r['code'], 'data' => $r['corps'], 'erreur' => null]; }
    public static function getParallele(array $c, int $n = 4, int $t = 25): array
    {
        $o = [];
        foreach ($c as $k => $p) { $r = Tfb::appel(self::$jetonImpose !== null ? 'magasin' : 'cockpit', 'GET', $p, null); $o[$k] = $r['code'] === 200 ? $r['corps'] : null; }
        return $o;
    }
    public static function oublierDispo(): void {}
}
$GLOBALS['jeton'] = 'j'; $GLOBALS['jetonShop'] = 3; $GLOBALS['corps'] = []; $GLOBALS['journal'] = [];
function tfbmJeton(): ?string { return $GLOBALS['jeton']; }
function tfbmCharge(string $j): ?array { return ['sub' => 57, 'id_shop' => $GLOBALS['jetonShop']]; }
function tfbmAppel(string $m, string $p, ?array $b = null, int $t = 25): ?array { return $GLOBALS['jeton'] === null ? null : Tfb::appel('magasin', $m, $p, $b); }
function setting(string $k, mixed $d = null): mixed { return $d; }
function body(): array { return $GLOBALS['corps']; }
function journalAdd(string $a, string $k, ?string $p, string $m): void { $GLOBALS['journal'][] = $m; }
function accesMagasins(): array { return array_combine(array_map('strval', array_keys(Tfb::MAGASINS)), Tfb::MAGASINS); }
function accesIdentite(): ?array { return ['role' => 'franchise', 'nom' => 'Gosselies']; }

require __DIR__ . '/../src/clients_panel.php';
require __DIR__ . '/../src/achats.php';
require __DIR__ . '/../src/caisse.php';
require __DIR__ . '/../src/produits_tfb.php';
require __DIR__ . '/../src/production_tfb.php';
require __DIR__ . '/../src/boutique_tfb.php';
require __DIR__ . '/../src/boutique_produits.php';

$ok = 0; $ko = 0;
function verifie(string $nom, bool $cond, string $detail = ''): void
{
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok  $nom\n"; }
    else { $ko++; echo "  KO  $nom" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}
function lire(int $shop = 3): array { $_GET = ['shop' => (string) $shop]; http_response_code(200); Tfb::$envois = []; return btqRoute('GET', '/dashboard/boutique/produits') ?? ['nul' => true]; }
function vente(array $b, int $shop = 3): array { $_GET = []; $GLOBALS['corps'] = $b + ['shop' => $shop]; http_response_code(200); Tfb::$envois = []; $GLOBALS['journal'] = []; return btqRoute('POST', '/dashboard/boutique/produits/vente') ?? ['nul' => true]; }
$autres = static fn (int $p) => array_diff_key(Tfb::$vente[$p], [3 => 1]);

echo "Les formes\n";
verifie('le corps de l’écriture : un champ, sale_enabled 0', bqpCorpsVente(false) === ['sale_enabled' => 0]);
verifie('le corps de l’écriture : un champ, sale_enabled 1', bqpCorpsVente(true) === ['sale_enabled' => 1]);
verifie('la route de l’écriture : le produit dans le magasin', bqpCheminVente(3, 500) === '/shops/3/products/500');
verifie('gamme : sans pictogramme ni « Gamme »', bqpNomGamme('🥖 Gamme Standard') === 'Standard' && bqpNomGamme('🌸 Gamme Printanière (Mars à Mai)') === 'Printanière (Mars à Mai)');
$P = [['id' => 1, 'name' => '🥖 Gamme Standard', 'is_recurring' => 1, 'is_active' => 1, 'from_md' => 101, 'to_md' => 1231],
    ['id' => 2, 'name' => '🎄 Gamme Hivernale', 'is_recurring' => 1, 'is_active' => 1, 'from_md' => 1115, 'to_md' => 115],
    ['id' => 3, 'name' => '🌸 Gamme Printanière', 'is_recurring' => 1, 'is_active' => 1, 'from_md' => 301, 'to_md' => 501]];
verifie('gamme : celle de saison qui couvre aujourd’hui, avec sa fin', bqpGamme($P, '2026-12-05') === ['nom' => 'Hivernale', 'fin' => '15/01']);
verifie('gamme : hors saison, la gamme de l’année, sans fin', bqpGamme($P, '2026-08-05') === ['nom' => 'Standard', 'fin' => null]);
verifie('gamme : une période sans retour de dix ans vaut « toute l’année »', bqpGamme([['id' => 16, 'name' => '📦 Gamme B.-2-B. ', 'is_recurring' => 0, 'is_active' => 1, 'start_date' => '2026-03-17', 'end_date' => '2036-03-17']], '2026-12-05') === ['nom' => 'B.-2-B.', 'fin' => null]);
verifie('gamme : aucune période en cours', bqpGamme([$P[2]], '2026-12-05') === ['nom' => '', 'fin' => null] && bqpGamme(null, '2026-12-05')['nom'] === '');
verifie('obligatoires : lus dans le modèle, même sous deux enveloppes', bqpObligatoires(['success' => true, 'data' => ['products' => [['id_product' => 7, 'is_mandatory_assortment' => 1], ['id_product' => 8, 'is_mandatory_assortment' => 0]]]]) === [7 => true]);
verifie('obligatoires : modèle illisible → null (on ne sait pas)', bqpObligatoires(null) === null && bqpObligatoires(['description' => 'ORDER_NOT_FOUND']) === null);
$prod = [['id' => 4, 'representative_name' => 'Atelier by - Halle', 'name' => 'x', 'sale_enabled' => 1], ['id' => 3, 'representative_name' => 'y', 'name' => 'x', 'sale_enabled' => 0]];
verifie('état du réseau : la forme lue en production le 05/12/2026', bqpEtatDe($prod, 3) === [4 => true, 3 => false]);
verifie('état du réseau : sans le magasin demandé, ou sans sale_enabled → null', bqpEtatDe($prod, 5) === null && bqpEtatDe([['id' => 3]], 3) === null && bqpEtatDe(null, 3) === null);
verifie('autres magasins : inchangés', bqpAutresChanges([2 => true, 3 => true, 4 => false], [2 => true, 3 => false, 4 => false], 3) === []);
verifie('autres magasins : un changé, un disparu', bqpAutresChanges([2 => true, 3 => true, 4 => true, 5 => false], [2 => false, 3 => false, 4 => true], 3) === [2 => true, 5 => false]);
verifie('autres magasins : relecture impossible → tous comptés', bqpAutresChanges([2 => true, 3 => true], null, 3) === [2 => true]);
verifie('nom court du magasin', bqpCourt('Atelier by Max & Sandra - Gosselies') === 'Gosselies' && bqpCourt('Gosselies') === 'Gosselies');

echo "\nLe tableau\n";
Tfb::raz();
$d = lire();
verifie('lu avec le compte du magasin : 4 produits, catégories dans l’ordre du réseau', ($d['ok'] ?? false) && array_column($d['produits'], 'id') === [502, 500, 501, 503], json_encode($d));
$par = array_column($d['produits'], null, 'id');
verifie('une ligne : nom, catégorie, prix, gamme, réglages du réseau, en vente ici', $par[500] === ['id' => 500, 'nom' => 'Pain 10 Céréales', 'cat' => 'Pain', 'idCat' => 20, 'prix' => 3.1, 'gamme' => 'Standard', 'fin' => null,
    'obligatoire' => false, 'webshop' => true, 'retrait' => true, 'bureau' => true, 'ici' => true], json_encode($par[500]));
verifie('obligatoire : celui du modèle de la semaine', $par[501]['obligatoire'] === true && $par[502]['obligatoire'] === false);
verifie('prix 0 : pas de prix (vendu par portion)', $par[503]['prix'] === null);
verifie('résumé : en vente, au webshop, hors webshop, obligatoires', $d['resume'] === ['enVente' => 4, 'webshop' => 3, 'hors' => 1, 'obligatoires' => 1, 'coupes' => 0], json_encode($d['resume']));
verifie('le magasin et le réseau, dits', $d['nomMagasin'] === 'Gosselies' && $d['nMagasins'] === 4 && $d['obligatoiresLus'] === true);
verifie('la lecture n’écrit rien', Tfb::ecritures() === []);
Tfb::$modele = false;
$d = lire();
verifie('modèle illisible : le tableau se lit, obligatoire inconnu', ($d['ok'] ?? false) && $d['obligatoiresLus'] === false && $d['produits'][0]['obligatoire'] === null);
Tfb::raz(); $GLOBALS['jeton'] = null;
$d = lire();
verifie('sans compte du magasin : refus, rien n’est lu', ($d['refus'] ?? false) === true && Tfb::$envois === []);
$GLOBALS['jeton'] = 'j'; $GLOBALS['jetonShop'] = 4;
$d = lire();
verifie('le compte d’un autre magasin : refus, rien n’est lu', ($d['refus'] ?? false) === true && Tfb::$envois === []);
$GLOBALS['jetonShop'] = 3;

echo "\nRetirer un produit : ce qui part à TF Buddy\n";
Tfb::raz();
$r = vente(['id' => 500, 'vendre' => false, 'confirme' => true]);
$E = Tfb::ecritures();
verifie('accepté', ($r['ok'] ?? false) === true && ($r['verifie'] ?? null) === true, json_encode($r));
verifie('UNE écriture, pas deux', count($E) === 1, json_encode($E));
verifie('avec le compte du magasin', ($E[0][0] ?? '') === 'magasin');
verifie('PATCH /shops/3/products/500 : le produit DANS le magasin', ($E[0][1] ?? '') === 'PATCH' && ($E[0][2] ?? '') === '/shops/3/products/500');
verifie('le corps : {"sale_enabled":0}, rien d’autre', ($E[0][3] ?? null) === ['sale_enabled' => 0], json_encode($E[0][3] ?? null));
verifie('GOSSELIES ne vend plus le produit', Tfb::$vente[500][3] === 0);
verifie('CORBAIS, HALLE, SOMBREFFE le vendent toujours', $autres(500) === [2 => 1, 4 => 1, 5 => 1], json_encode(Tfb::$vente[500]));
verifie('les autres produits n’ont pas bougé', Tfb::$vente[501] === [2 => 1, 3 => 1, 4 => 1, 5 => 1] && Tfb::$vente[502] === [2 => 1, 3 => 1, 4 => 0, 5 => 1]);
verifie('le texte le dit : les 3 autres magasins n’ont pas changé', str_contains($r['texte'], 'n’est plus en vente à Gosselies') && str_contains($r['texte'], 'Les 3 autres magasins n’ont pas changé'), $r['texte'] ?? '');
verifie('l’état du réseau est lu avant ET après l’écriture', array_values(array_map(static fn ($e) => $e[1] . ' ' . $e[2], array_filter(Tfb::$envois, static fn ($e) => $e[1] === 'PATCH' || str_contains($e[2], 'sale-availability'))))
    === ['GET /products/500/sale-availability', 'PATCH /shops/3/products/500', 'GET /products/500/sale-availability']);
verifie('noté au cockpit (pour le rouvrir) et au journal', isset(Db::$coupes['3|500']) && Db::$coupes['3|500']['coupe_par'] === 'Gosselies' && str_contains($GLOBALS['journal'][0] ?? '', 'autres magasins inchangés'));
$d = lire();
$par = array_column($d['produits'], null, 'id');
verifie('le tableau : le produit reste, grisé, à rouvrir', isset($par[500]) && $par[500]['ici'] === false && $par[500]['webshop'] === null && $d['resume']['coupes'] === 1 && $d['resume']['enVente'] === 3, json_encode($par[500] ?? null));
foreach ([2, 4, 5] as $s) {
    $GLOBALS['jetonShop'] = $s;
    $x = lire($s);
    verifie("le tableau du magasin $s : le produit y est toujours en vente", in_array(500, array_column(array_filter($x['produits'] ?? [], static fn ($p) => $p['ici']), 'id'), true));
}
$GLOBALS['jetonShop'] = 3;

echo "\nCe que le navigateur ne peut pas faire passer\n";
Tfb::raz();
$r = vente(['id' => 500, 'vendre' => false, 'confirme' => true, 'max_portion_price' => '3.50', 'sale_enabled' => 0, 'shop_ids' => [], 'webshop_active' => 0, 'portion_price' => '1', 'in_stock' => 0]);
$E = Tfb::ecritures();
verifie('un max_portion_price envoyé par le navigateur ne part pas : le corps reste {"sale_enabled":0}', count($E) === 1 && $E[0][3] === ['sale_enabled' => 0], json_encode($E));
verifie('et les autres magasins vendent toujours', $autres(500) === [2 => 1, 4 => 1, 5 => 1]);
Tfb::raz();
$r = vente(['id' => '500/../../products/500', 'vendre' => false, 'confirme' => true]);
verifie('un produit qui n’est pas un nombre : refus, rien ne part', http_response_code() === 400 && Tfb::$envois === []);
$r = vente(['id' => 500, 'vendre' => 0, 'confirme' => true]);
verifie('« vendre » qui n’est pas vrai ou faux : refus, rien ne part', http_response_code() === 400 && Tfb::$envois === []);
$r = vente(['id' => 500, 'vendre' => false]);
verifie('sans confirmation : refus, rien n’est écrit', http_response_code() === 400 && Tfb::ecritures() === []);
$src = (string) file_get_contents(__DIR__ . '/../src/boutique_produits.php');
$code = (string) preg_replace('#/\*.*?\*/|//[^\n]*#s', '', $src);
verifie('le code n’écrit que par bqpCheminVente + bqpCorpsVente (deux appels : le magasin, la remise en état)', substr_count($code, "'PATCH'") === 2 && substr_count($code, 'bqpCorpsVente(') === 3 && substr_count($code, 'bqpCheminVente(') === 3, substr_count($code, "'PATCH'") . '/' . substr_count($code, 'bqpCorpsVente(') . '/' . substr_count($code, 'bqpCheminVente('));
verifie('le code ne nomme jamais max_portion_price, shop_ids, webshop_active en écriture', !str_contains($code, 'max_portion_price') && !str_contains($code, 'shop_ids') && !preg_match('/\[\s*\'webshop_active\'\s*=>/', $code));
verifie('ni POST, ni PUT, ni DELETE vers TF Buddy', !preg_match('/tfa(Magasin|Ecrire\w*|Appel)\(\s*\'(POST|PUT|DELETE)\'/', $code) && !preg_match('/pclTf\(\s*\'(POST|PUT|DELETE)\'/', $code));

echo "\nLe magasin : celui de la session et celui du jeton\n";
Tfb::raz(); $GLOBALS['jetonShop'] = 4;
$r = vente(['id' => 500, 'vendre' => false, 'confirme' => true]);
verifie('le jeton d’un autre magasin : refus 403, rien ne part', http_response_code() === 403 && Tfb::$envois === [] && Tfb::$vente[500] === [2 => 1, 3 => 1, 4 => 1, 5 => 1]);
$GLOBALS['jetonShop'] = 3;
$r = vente(['id' => 500, 'vendre' => false, 'confirme' => true], 4);
verifie('le magasin demandé n’est pas celui du jeton : refus 403, rien ne part', http_response_code() === 403 && Tfb::$envois === [] && Tfb::$vente[500][4] === 1);
$GLOBALS['jeton'] = null;
$r = vente(['id' => 500, 'vendre' => false, 'confirme' => true]);
verifie('sans compte du magasin : refus 403, rien ne part (le cockpit n’écrit pas à sa place)', http_response_code() === 403 && Tfb::$envois === []);
$GLOBALS['jeton'] = 'j';
$r = vente(['id' => 500, 'vendre' => false, 'confirme' => true], 0);
verifie('sans magasin : refus 400', http_response_code() === 400 && Tfb::$envois === []);

echo "\nUn produit obligatoire reste en vente\n";
Tfb::raz();
$r = vente(['id' => 501, 'vendre' => false, 'confirme' => true]);
verifie('obligatoire : refus 409, rien n’est écrit', http_response_code() === 409 && Tfb::ecritures() === [] && Tfb::$vente[501][3] === 1 && str_contains($r['error'], 'obligatoire'), json_encode($r));
Tfb::$modele = false;
$r = vente(['id' => 500, 'vendre' => false, 'confirme' => true]);
verifie('modèle de la semaine illisible : on ne sait pas, rien n’est écrit', http_response_code() === 409 && Tfb::ecritures() === [] && Tfb::$vente[500][3] === 1);

echo "\nLes autres magasins : lus avant, relus après\n";
Tfb::raz(); Tfb::$muet = true;
$r = vente(['id' => 500, 'vendre' => false, 'confirme' => true]);
verifie('l’état des autres magasins ne se lit pas AVANT : rien n’est écrit', http_response_code() === 409 && Tfb::ecritures() === [] && Tfb::$vente[500][3] === 1, json_encode($r));
Tfb::raz(); Tfb::$muetApres = true;
$r = vente(['id' => 500, 'vendre' => false, 'confirme' => true]);
verifie('il ne se relit pas APRÈS : c’est dit (« relisez »), et noté au journal', ($r['ok'] ?? false) && $r['verifie'] === false && ($r['relire'] ?? false) && str_contains($GLOBALS['journal'][0] ?? '', 'pas pu être relus'));
Tfb::raz(); Tfb::$bug = 'partout';
$r = vente(['id' => 500, 'vendre' => false, 'confirme' => true]);
$E = Tfb::ecritures();
verifie('TF Buddy se tromperait (la coupure appliquée partout) : alerte, pas un « c’est fait »', ($r['ok'] ?? true) === false && ($r['alerte'] ?? false) === true && http_response_code() === 502, json_encode($r));
verifie('le cockpit remet Corbais, Halle et Sombreffe en vente, avec ses comptes', $autres(500) === [2 => 1, 4 => 1, 5 => 1]
    && array_map(static fn ($e) => [$e[0], $e[2], $e[3]], array_slice($E, 1)) === [['cockpit', '/shops/2/products/500', ['sale_enabled' => 1]], ['cockpit', '/shops/4/products/500', ['sale_enabled' => 1]], ['cockpit', '/shops/5/products/500', ['sale_enabled' => 1]]], json_encode($E));
verifie('l’alerte nomme les magasins, à l’écran et au journal', str_contains($r['error'], 'Corbais, Halle, Sombreffe') && str_contains($r['error'], 'remis comme avant') && str_starts_with(explode(' : ', $GLOBALS['journal'][0] ?? '', 2)[1] ?? '', 'ALERTE'), ($r['error'] ?? '') . ' | ' . ($GLOBALS['journal'][0] ?? ''));
Tfb::raz(); Tfb::$bug = 'partout';
$r = vente(['id' => 502, 'vendre' => false, 'confirme' => true]);
verifie('la remise en état rend à chacun SON état d’avant (Halle ne vendait pas : il ne vend toujours pas)', Tfb::$vente[502] === [2 => 1, 3 => 0, 4 => 0, 5 => 1], json_encode(Tfb::$vente[502]));

echo "\nRouvrir : seulement ce que le magasin a coupé d’ici\n";
Tfb::raz();
vente(['id' => 500, 'vendre' => false, 'confirme' => true]);
$r = vente(['id' => 500, 'vendre' => true]);
$E = Tfb::ecritures();
verifie('rouvert : une écriture, PATCH /shops/3/products/500 {"sale_enabled":1}', ($r['ok'] ?? false) && count($E) === 1 && $E[0][0] === 'magasin' && $E[0][2] === '/shops/3/products/500' && $E[0][3] === ['sale_enabled' => 1], json_encode([$r, $E]));
verifie('de nouveau en vente partout, la note du cockpit effacée', Tfb::$vente[500] === [2 => 1, 3 => 1, 4 => 1, 5 => 1] && Db::$coupes === []);
Tfb::raz(); Tfb::$vente[503][3] = 0;   // fermé par le réseau pour Gosselies, pas coupé d'ici
$r = vente(['id' => 503, 'vendre' => true]);
verifie('un produit fermé par le réseau ne se rouvre pas d’ici : refus 403, rien ne part', http_response_code() === 403 && Tfb::ecritures() === [] && Tfb::$vente[503][3] === 0, json_encode($r));
$d = lire();
verifie('et il n’est pas dans le tableau du magasin', !in_array(503, array_column($d['produits'], 'id'), true));
Tfb::raz();
vente(['id' => 502, 'vendre' => false, 'confirme' => true]);
$r = vente(['id' => 502, 'vendre' => true]);
verifie('rouvrir ne rouvre pas chez un magasin qui ne vendait pas (Halle)', Tfb::$vente[502] === [2 => 1, 3 => 1, 4 => 0, 5 => 1], json_encode(Tfb::$vente[502]));

echo "\nLes refus et les silences de TF Buddy\n";
Tfb::raz(); Tfb::$codeEcriture = 0;
$r = vente(['id' => 500, 'vendre' => false, 'confirme' => true]);
verifie('sans réponse : issue incertaine, jamais renvoyée, rien noté', http_response_code() === 504 && ($r['incertain'] ?? false) && count(Tfb::ecritures()) === 1 && Db::$coupes === []);
Tfb::raz(); Tfb::$codeEcriture = 404;
$r = vente(['id' => 500, 'vendre' => false, 'confirme' => true]);
verifie('refus nommé de TF Buddy : dit en clair, rien noté, pas rejoué avec le cockpit', http_response_code() === 409 && str_contains($r['error'], 'n’a pas enregistré') && Db::$coupes === [] && count(Tfb::ecritures()) === 1 && Tfb::ecritures()[0][0] === 'magasin');
Tfb::raz(); Tfb::$codeEcriture = 403;
$r = vente(['id' => 500, 'vendre' => false, 'confirme' => true]);
verifie('TF Buddy refuse le compte du magasin (un droit) : dit, le cockpit n’écrit pas à sa place', http_response_code() === 403 && count(Tfb::ecritures()) === 1 && Tfb::ecritures()[0][0] === 'magasin' && Tfb::$vente[500][3] === 1);
Tfb::raz();
$r = vente(['id' => 999, 'vendre' => false, 'confirme' => true]);
verifie('un produit que le magasin ne vend pas : refus 409, rien ne part', http_response_code() === 409 && Tfb::ecritures() === []);
Tfb::raz();
$r = vente(['id' => 500, 'vendre' => true]);
verifie('rouvrir un produit déjà en vente : rien à écrire', ($r['dejaFait'] ?? false) === true && Tfb::ecritures() === []);

echo "\nLes routes\n";
verifie('une autre action : route inconnue', (btqRoute('POST', '/dashboard/boutique/produits/webshop') ?? [])['error'] === 'route inconnue');
verifie('hors du module : null', btqRoute('GET', '/dashboard/produits/tarifs') === null);

echo "\nLa page (boutique.js)\n";
$js = (string) file_get_contents(__DIR__ . '/../public/dashboard/boutique.js');
verifie('la page n’envoie que {id, vendre, confirme} à /dashboard/boutique/produits/vente', substr_count($js, '/dashboard/boutique/produits/vente') === 1 && (bool) preg_match('#post\(\'/dashboard/boutique/produits/vente\', \{ id: [^,{}]+, vendre: [^,{}]+, confirme: true \}\)#', $js));
verifie('la page ne nomme ni max_portion_price ni sale_enabled', !str_contains($js, 'max_portion_price') && !str_contains($js, 'sale_enabled'));

echo "\n$ok ok, $ko KO\n";
exit($ko === 0 ? 0 : 1);
