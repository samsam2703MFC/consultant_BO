#!/usr/bin/env php
<?php
declare(strict_types=1);
ob_start();

/**
 * Tests de la page Concurrence resserrée (panel/src/concurrence_tfb.php, 29/12/2026) : le comparatif, les photos, l'A4 —
 * sans base, sans réseau. Les enseignes et les prix sont FICTIFS.
 *
 *   php panel/bin/tests_concurrence.php
 */
final class PanelApi
{
    public static ?string $jetonImpose = null;
    public static function configured(): bool { return true; }
    public static function config(): array { return []; }
    public static function produitsDisponibles(int $s): array { return [['id' => 1, 'single_weight' => 350]]; }
    public static function productPhotos(array $ids, int $s): array { return [1 => ['nom' => 'Club', 'url' => 'https://photos.exemple.be/club.jpg'], 2 => ['nom' => 'x', 'url' => null], 3 => ['nom' => 'y', 'url' => 'http://127.0.0.1/x.jpg']]; }
}
/** La table des photos, en mémoire. */
final class Db
{
    public static array $L = []; public static int $n = 0;
    public static function config(): array { return ['prive' => $GLOBALS['prive']]; }
    private static function garde(array $k): array { return array_filter(self::$L, static fn ($r) => array_intersect_assoc($k, $r) === $k); }
    public static function rows(string $s, array $a = []): array { return array_values(self::garde(['shop_id' => $a[0]])); }
    public static function row(string $s, array $a = []): ?array { $x = array_values(self::garde(self::cle($s, $a))); return $x[0] ?? null; }
    private static function cle(string $s, array $a): array { return str_contains($s, 'WHERE id') ? ['id' => $a[0], 'shop_id' => $a[1]] : ['shop_id' => $a[0], 'produit_id' => $a[1], 'concurrent_id' => $a[2]]; }
    public static function exec(string $s, array $a = []): int
    {
        if (str_starts_with($s, 'DELETE')) { foreach (array_keys(self::garde(self::cle($s, $a))) as $k) { unset(self::$L[$k]); } }
        if (str_starts_with($s, 'INSERT')) { self::$L[] = ['id' => ++self::$n, 'shop_id' => $a[0], 'produit_id' => $a[1], 'concurrent_id' => $a[2], 'fichier' => $a[3], 'mime' => $a[4]]; }
        return 1;
    }
}
$prive = sys_get_temp_dir() . '/tests-concurrence-' . getmypid(); mkdir($prive, 0700);
$corps = []; $jeton = 'j'; $charge = ['sub' => 57, 'id_shop' => 3];
function tfbmJeton(): ?string { return $GLOBALS['jeton']; }
function tfbmCharge(string $j): ?array { return $GLOBALS['charge']; }
function tfbmAppel(string $m, string $p, ?array $b = null, int $t = 25): ?array { return $GLOBALS['jeton'] === null ? null : ['code' => 200, 'corps' => ['data' => [['id' => 71, 'shop_id' => 3, 'name' => 'Enseigne A']]], 'erreur' => null, 'compte' => 'magasin']; }
function setting(string $k, mixed $d = null): mixed { return $d; }
function body(): array { return $GLOBALS['corps']; }
foreach (['clients_panel', 'achats', 'boutique_tfb', 'concurrents_tfb', 'coach_objectifs', 'doc_magasin', 'concurrence_tfb'] as $f) { require_once __DIR__ . '/../src/' . $f . '.php'; }

$ok = 0; $ko = 0;
function verifie(string $nom, bool $cond, string $detail = ''): void
{
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok  $nom\n"; } else { $ko++; echo "  KO  $nom" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}
$n = 0;
$r = static function (string $produit, float $prix, int $c = 1, array $x = []) use (&$n): array {
    return $x + ['id' => ++$n, 'observation' => 9, 'concurrentId' => $c, 'concurrent' => 'Enseigne ' . $c, 'type' => 'bakery', 'produit' => $produit, 'monProduit' => null, 'prix' => $prix, 'promo' => null, 'unite' => 'piece', 'taille' => null, 'vuLe' => '2026-12-01'];
};
$p = static fn (int $id, string $nom, string $cat, float $prix) => ['id' => $id, 'nom' => $nom, 'cat' => $cat, 'prixTtc' => $prix];
$une = static function (array $P, array $R, int $id = 1): ?array { foreach (ccrLignes($P, $R, [1 => 'Ville'], [], '2026-12-29') as $x) { if ($x['id'] === $id) { return $x; } } return null; };

echo "Les rayons\n";
foreach (['Sandwiches garnis' => 'sandwiches', 'Plateau Sandwich' => 'sandwiches', 'Wrapps' => 'sandwiches', 'Salades féculentes' => 'salades', 'Plat Prepare - Chaud' => 'plats', 'Quiches' => 'plats', 'Tartes – Ø 28 cm' => 'patisserie',
    'Pâtisserie individuelle' => 'patisserie', 'Petite Boulangerie' => 'boulangerie', 'Viennoiserie Ind.' => 'boulangerie', 'Boissons froides' => 'autres'] as $c => $g) { verifie("$c → $g", ccrGroupe($c) === $g, ccrGroupe($c)); }

echo "Le rapprochement\n";
$ital = [$p(1, 'Italien', 'Sandwiches garnis', 6), $p(2, 'Salade Italienne', 'Salades', 12), $p(3, 'Tartare à l’Italienne', 'Sandwiches garnis', 6)];
$R = [$r('Italien', 5), $r('Salade italienne', 10, 2), $r('Tartare à l’italienne', 5.5, 3)];
verifie('« Italien » ne prend ni la salade italienne ni le tartare à l’italienne', array_column($une($ital, $R)['prixVus'], 'prix') === [5.0]);
verifie('chacun les siens', array_column($une($ital, $R, 2)['prixVus'], 'prix') === [10.0] && array_column($une($ital, $R, 3)['prixVus'], 'prix') === [5.5]);
verifie('un prix rattaché ne compte que pour son produit', $une([$p(1, 'Club', 'Sandwiches garnis', 6), $p(2, 'Thon', 'Sandwiches garnis', 6)], [$r('Club', 5, 1, ['monProduit' => 2])]) === null);
verifie('un prix rattaché à un produit que le magasin n’a pas se retrouve par son nom', $une([$p(1, 'Club', 'Sandwiches garnis', 6)], [$r('Club', 5, 1, ['monProduit' => 99])])['milieu'] === 5.0);
$abr = [$p(1, 'Abricot', 'Tartes', 12), $p(2, 'Abricot', 'Tartes – Ø 28 cm', 20)];
verifie('deux produits au même nom : le nom ne suffit pas', $une($abr, [$r('Tarte abricot', 11)]) === null);
verifie('… le rattachement, oui', $une($abr, [$r('Tarte abricot', 11, 1, ['monProduit' => 2])], 2)['milieu'] === 11.0);
verifie('« 1/2 - Quiches » ne reprend pas toutes les quiches', $une([$p(1, '1/2 - Quiches', 'Quiches', 8)], [$r('Quiche lorraine', 9)]) === null);
verifie('« Croissant » (règle) : pas le croissant jambon', count($une([$p(1, 'Croissant', 'Viennoiserie Ind.', 1.3)], [$r('Croissant beurre', 1.2), $r('Croissant jambon', 2.9, 2)])['prixVus']) === 1);
verifie('cougnou et galette : pas de ligne', ccrLignes([$p(1, 'Cougnou - Sucre', 'Cougnou', 3), $p(2, 'Galette Frangipane', 'Galettes', 15)], [$r('Cougnou sucre', 3, 1, ['monProduit' => 1])], [], [], '2026-12-29') === []);

echo "Le milieu, le rang\n";
$C = [$p(1, 'Club', 'Sandwiches garnis', 5.5)];
$x = $une($C, [$r('Club', 5), $r('Club', 6, 2), $r('Club', 7, 3, ['promo' => 5.2]), $r('Club', 1, 4, ['type' => 'market']), $r('Club', 1, 5, ['concurrent' => 'Delhaize'])]);
verifie('médiane, promo comprise, sans les supermarchés', $x['milieu'] === 5.2 && $x['sur'] === 4 && $x['min'] === 5.0 && $x['chez'] === 'Enseigne 1', json_encode($x));
verifie('rang 3 / 4 et écart + 5,8 %', $x['rang'] === 3 && $x['ecart'] === 5.8, json_encode([$x['rang'], $x['ecart']]));
$x = $une($C, [$r('Club', 5), $r('Club', 4, 1, ['vuLe' => '2026-10-01']), $r('Club petit', 3), $r('Club', 2, 2, ['vuLe' => '2023-06-01'])]);
verifie('un prix par enseigne, le dernier ; « petit » et plus de 3 ans : montrés, pas comptés', $x['milieu'] === 5.0 && $x['sur'] === 2 && array_map(static fn ($v) => [$v['prix'], $v['compte']], $x['prixVus']) === [[2.0, false], [3.0, false], [5.0, true]], json_encode($x['prixVus']));
$x = $une($C, [$r('Club', 2, 2, ['vuLe' => '2023-06-01'])]);
verifie('que des vieux prix : une ligne sans milieu ni rang', $x['milieu'] === null && $x['rang'] === null && $x['ecart'] === null);
verifie('un produit sans prix : pas de ligne', $une($C, [$r('Thon', 5)]) === null);

echo "Les photos\n";
$png = 'data:image/png;base64,' . base64_encode((static function () { $c = static fn ($t, $d) => pack('N', strlen($d)) . $t . $d . pack('N', crc32($t . $d));
    return "\x89PNG\r\n\x1a\n" . $c('IHDR', pack('NNCCCCC', 2, 2, 8, 2, 0, 0, 0)) . $c('IDAT', gzcompress(str_repeat("\0" . str_repeat("\xaa", 6), 2))) . $c('IEND', ''); })());
verifie('une image se lit', is_array(ccrImageLue($png)) && ccrImageLue($png)[2] === 'png');
verifie('un SVG, du PHP, du texte : refus', is_string(ccrImageLue('data:image/svg+xml;base64,AAAA')) && is_string(ccrImageLue('data:image/png;base64,' . base64_encode(str_repeat('<?php ', 30)))) && is_string(ccrImageLue(null)));
$post = static function (string $c, array $b): array { $_GET = []; $GLOBALS['corps'] = $b + ['shop' => 3]; http_response_code(200); return cnqRoute('POST', $c) ?? []; };
$fichiers = static fn () => glob($GLOBALS['prive'] . '/concurrents/*') ?: [];
$e = $post('/dashboard/concurrents/photo', ['produit' => 1, 'concurrent' => 71, 'data' => $png]);
verifie('posée : une ligne, un fichier fermé aux autres', count($e['photos'] ?? []) === 1 && count($fichiers()) === 1 && (fileperms($fichiers()[0]) & 0777) === 0600, json_encode($e));
$avant = $fichiers()[0]; $e2 = $post('/dashboard/concurrents/photo', ['produit' => 1, 'concurrent' => 71, 'data' => $png]);
verifie('une autre la remplace, sous un autre numéro', count($e2['photos']) === 1 && $e2['photos'][0]['id'] !== $e['photos'][0]['id'] && count($fichiers()) === 1 && $fichiers()[0] !== $avant);
$post('/dashboard/concurrents/photo', ['produit' => 1, 'concurrent' => 90, 'data' => $png]);
verifie('le concurrent d’un autre magasin : 404', http_response_code() === 404 && count($fichiers()) === 1);
$jeton = null; $post('/dashboard/concurrents/photo', ['produit' => 1, 'concurrent' => 0, 'data' => $png]);
verifie('sans le compte du magasin : 403, rien n’est gardé', http_response_code() === 403 && count($fichiers()) === 1);
$jeton = 'j'; $charge = ['sub' => 58, 'id_shop' => 4]; $post('/dashboard/concurrents/photo/retirer', ['id' => $e2['photos'][0]['id']]);
verifie('le compte d’un autre magasin ne retire rien', http_response_code() === 403 && count($fichiers()) === 1);
$charge = ['sub' => 57, 'id_shop' => 3]; $e = $post('/dashboard/concurrents/photo/retirer', ['id' => $e2['photos'][0]['id']]);
verifie('retirée : ni ligne ni fichier', ($e['photos'] ?? null) === [] && $fichiers() === []);
$_GET = ['shop' => '3', 'produits' => '1,2,3,x']; $e = cnqRoute('GET', '/dashboard/concurrents/nos-photos');
verifie('nos photos : en https, d’un hôte public seulement', $e['photos'] === ['1' => 'https://photos.exemple.be/club.jpg'], json_encode($e));
@rmdir($prive . '/concurrents'); @rmdir($prive);

echo "L’A4\n";
$L = ccrLignes([$p(1, 'Club <b>', 'Sandwiches garnis', 6), $p(2, 'Thon', 'Sandwiches garnis', 5), $p(3, 'Poke saumon', 'Salades', 12)], [$r('Club', 5, 1, ['monProduit' => 1]), $r('Thon', 5, 1), $r('Poke saumon', 13, 1)], [], [], '2026-12-29');
$h = ccrDocCorps($L, [2 => 50, 1 => 10], '');
verifie('le plus vendu d’abord, les rayons dans l’ordre, le nom échappé', strpos($h, 'Thon') < strpos($h, 'Club &lt;b&gt;') && strpos($h, 'Sandwiches') < strpos($h, 'Salades') && !str_contains($h, '<b>'));
verifie('l’écart en couleur au-delà de 5 %', str_contains($h, 'c-att">+ 20 %') && str_contains($h, 'c-ok">− 8 %'), $h);
verifie('un seul rayon', !str_contains(ccrDocCorps($L, [], 'salades'), 'Thon'));

echo "\n$ok ok, $ko KO\n";
exit($ko > 0 ? 1 : 0);
