#!/usr/bin/env php
<?php
declare(strict_types=1);
ob_start(); // http_response_code() des routes, sans en-têtes déjà partis

/**
 * Tests de Vendre › Concurrence › « Gérer les concurrents » (panel/src/concurrents_tfb.php, 04/12/2026, reprise de l'audit
 * E, gênants 5 et 6) et du type des concurrents du relevé terrain (consultant/src/benchmark.php) — sans base, sans réseau.
 *
 *   php panel/bin/tests_concurrents.php
 *
 * Les réponses de TF Buddy ont la forme des modèles du panel (CompetitorModel, CompetitorObservationModel,
 * CompetitorObservationItemModel). Lire : les concurrents DU magasin seulement, les étiquettes du cockpit cachées ;
 * écrire : le compte du magasin seul, et le bon ; ce qu'on modifie est relu dans le magasin (le concurrent dans sa liste,
 * le relevé chez un de ses concurrents, le prix dans ce relevé) ; une écriture sans réponse est « incertaine », jamais rejouée.
 */

// --- doublures -----------------------------------------------------------------------
final class PanelApi
{
    public static ?string $jetonImpose = null;
    public static function configured(): bool { return true; }
    public static function sondeGet(string $p, int $t = 12): array
    {
        $r = $GLOBALS['rep']['CPT GET ' . $p] ?? [403, ['description' => 'FORBIDDEN_TEST']];
        return ['code' => $r[0], 'corps' => $r[1], 'erreur' => null];
    }
    public static function requete(string $m, string $p, ?array $b = null, int $t = 20): array { $GLOBALS['envois'][] = ['cockpit', $m, $p, $b]; return ['code' => 403, 'data' => null, 'erreur' => null]; }
    public static function getParallele(array $c, int $n = 4, int $t = 25): array { return array_map(static fn () => null, $c); }
}
$GLOBALS['jeton'] = 'j'; $GLOBALS['rep'] = []; $GLOBALS['envois'] = []; $GLOBALS['corps'] = []; $GLOBALS['journal'] = [];
function tfbmJeton(): ?string { return $GLOBALS['jeton']; }
$GLOBALS['charge'] = ['sub' => 57, 'id_shop' => 3];
function tfbmCharge(string $j): ?array { return $GLOBALS['charge']; }
function tfbmAppel(string $m, string $p, ?array $b = null, int $t = 25): ?array
{
    if ($GLOBALS['jeton'] === null) { return null; }
    $GLOBALS['envois'][] = ['magasin', $m, $p, $b];
    $r = $GLOBALS['rep'][$m . ' ' . $p] ?? [404, ['description' => 'NOT_FOUND_TEST']];
    return ['code' => $r[0], 'corps' => $r[1], 'erreur' => null, 'compte' => 'magasin'];
}
function setting(string $k, mixed $d = null): mixed { return $d; }
function body(): array { return $GLOBALS['corps']; }
function journalAdd(string $a, string $k, ?string $p, string $m): void { $GLOBALS['journal'][] = $m; }

require __DIR__ . '/../src/clients_panel.php';
require __DIR__ . '/../src/achats.php';
require __DIR__ . '/../src/boutique_tfb.php';
require __DIR__ . '/../src/concurrents_tfb.php';
require __DIR__ . '/../../consultant/src/benchmark.php';

$ok = 0; $ko = 0;
function verifie(string $nom, bool $cond, string $detail = ''): void
{
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok  $nom\n"; }
    else { $ko++; echo "  KO  $nom" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}
function get(string $chemin, array $q = []): array { $_GET = $q + ['shop' => '3']; http_response_code(200); $GLOBALS['envois'] = []; return cnqRoute('GET', $chemin) ?? ['nul' => true]; }
function post(string $chemin, array $b): array { $_GET = []; $GLOBALS['corps'] = $b + ['shop' => 3]; http_response_code(200); $GLOBALS['envois'] = []; return cnqRoute('POST', $chemin) ?? ['nul' => true]; }
$ecrits = static fn () => array_values(array_filter($GLOBALS['envois'], static fn ($x) => $x[1] !== 'GET'));

// Un magasin FICTIF, à la forme des modèles du panel TF Buddy.
$liste = ['data' => [
    ['id' => 71, 'shop_id' => 3, 'name' => 'Boulangerie du Centre', 'type' => 'bakery', 'distance_km' => '0.40', 'city' => 'Gosselies', 'notes' => 'Ouvert le dimanche · CP 6041 [cp:6041]', 'is_active' => 1,
        'observations' => [['id' => 801, 'shop_id' => 3, 'competitor_id' => 71, 'observed_at' => '2026-12-01 10:30:00', 'source' => 'visit', 'notes' => 'Relevé terrain (dashboard magasin) [cockpit:terrain:2026-12-01]'],
            ['id' => 802, 'shop_id' => 3, 'competitor_id' => 71, 'observed_at' => '2026-10-25 10:30:00', 'notes' => null]]],
    ['id' => 73, 'shop_id' => 3, 'name' => 'Pâtisserie Imaginaire', 'type' => 'Artisan', 'distance_km' => null, 'city' => 'Jumet', 'notes' => null, 'is_active' => 0, 'observations' => []],
    ['id' => 90, 'shop_id' => 4, 'name' => 'AUTRE-MAGASIN', 'type' => 'bakery', 'is_active' => 1, 'observations' => [['id' => 890, 'competitor_id' => 90]]],
]];
$releve = ['data' => ['id' => 801, 'shop_id' => 3, 'competitor_id' => 71, 'observed_at' => '2026-12-01 10:30:00', 'notes' => null, 'items' => [
    ['id' => 9001, 'observation_id' => 801, 'name_raw' => 'Croissant au beurre', 'unit_type' => 'piece', 'unit_size' => null, 'price' => '1.25', 'promo_price' => null, 'is_promo' => 0, 'my_product_name' => 'Croissant'],
    ['id' => 9002, 'observation_id' => 801, 'name_raw' => 'Pain gris 800 g [web:2026-11]', 'unit_type' => 'piece', 'unit_size' => '800', 'price' => '32.00', 'promo_price' => null, 'is_promo' => 0],
]]];
$GLOBALS['rep']['GET /shops/3/benchmarks/competitors?include=observations'] = [200, $liste];
$GLOBALS['rep']['GET /shops/3/benchmarks/observations/801?include=items'] = [200, $releve];
$GLOBALS['rep']['GET /shops/3/benchmarks/observations/890?include=items'] = [200, ['data' => ['id' => 890, 'competitor_id' => 90, 'items' => [['id' => 9090, 'name_raw' => 'x', 'price' => 1]]]]];

echo "Les formes\n";
verifie('le type : la liste du panel ; les anciens mots du cockpit relus', cnqType('bakery') === 'bakery' && cnqType('Artisan') === 'bakery' && cnqType('GMS') === 'market' && cnqType('Chaîne') === 'other' && cnqType('boulangerie industrielle') === null);
verifie('les notes : les étiquettes du cockpit cachées et gardées', cnqNotes('Ouvert le dimanche · CP 6041 [cp:6041]') === ['Ouvert le dimanche', '[cp:6041]'] && cnqNotes('Relevé [cockpit:terrain:2026-12-01]') === ['Relevé', '[cockpit:terrain:2026-12-01]']);
verifie('le nom vu : l’étiquette finale à part', cnqNomVu('Pain gris 800 g [web:2026-11]') === ['Pain gris 800 g', '[web:2026-11]'] && cnqNomVu('Baguette') === ['Baguette', '']);
verifie('un nombre saisi : virgule, point ; vide → null ; illisible → false', cnqNombre('3,20') === 3.2 && cnqNombre('') === null && cnqNombre('abc') === false);
verifie('le type du relevé terrain (benchmark.php) : la liste du panel', benchmarkTypePanel('Artisan') === 'bakery' && benchmarkTypePanel('GMS') === 'market' && benchmarkTypePanel('Chaîne') === 'other' && benchmarkTypePanel('') === 'bakery' && benchmarkTypePanel('market') === 'market' && benchmarkTypePanel('confectionery') === 'confectionery');
$bm = (string) file_get_contents(__DIR__ . '/../../consultant/src/benchmark.php');
verifie('le relevé terrain crée le concurrent avec un type du panel', str_contains($bm, "'type' => benchmarkTypePanel((string) (\$c['type'] ?? ''))") && !str_contains($bm, "(\$c['type'] ?? 'Artisan')"));

echo "Lire\n";
$r = get('/dashboard/concurrents');
$j = json_encode($r, JSON_UNESCAPED_UNICODE);
verifie('les concurrents DU magasin, les actifs d’abord ; un autre magasin écarté', ($r['ok'] ?? false) && array_column($r['concurrents'], 'id') === [71, 73] && !str_contains($j, 'AUTRE-MAGASIN'), $j);
$c = $r['concurrents'][0];
verifie('un concurrent : type, ville, distance, relevés du plus récent au plus ancien, dernier relevé', $c['type'] === 'bakery' && $c['distance'] === 0.4 && $c['dernier'] === '2026-12-01' && array_column($c['observations'], 'id') === [801, 802]);
verifie('les étiquettes du cockpit ne se montrent pas', $c['notes'] === 'Ouvert le dimanche' && !str_contains($j, '[cp:') && !str_contains($j, '[cockpit:'), $j);
verifie('un ancien type (Artisan) se lit dans la liste du panel ; inactif', $r['concurrents'][1]['type'] === 'bakery' && $r['concurrents'][1]['actif'] === false);
$r = get('/dashboard/concurrents/observation', ['id' => '801']);
verifie('un relevé et ses prix ; le nom vu sans son étiquette', ($r['ok'] ?? false) && $r['observation']['concurrent'] === 71 && array_column($r['elements'], 'nom') === ['Croissant au beurre', 'Pain gris 800 g'] && $r['elements'][1]['prix'] === 32.0, json_encode($r));
$r = get('/dashboard/concurrents/observation', ['id' => '890']);
verifie('le relevé d’un concurrent d’un autre magasin : 403', http_response_code() === 403 && ($r['ok'] ?? true) === false);
$GLOBALS['jeton'] = null;
$GLOBALS['rep']['CPT GET /shops/3/benchmarks/competitors?include=observations'] = [200, $liste];
$r = get('/dashboard/concurrents');
verifie('sans le compte du magasin : la lecture passe par le cockpit, « magasin » faux', ($r['ok'] ?? false) && $r['magasin'] === false && count($r['concurrents']) === 2);
$GLOBALS['jeton'] = 'j';

echo "Modifier, désactiver un concurrent (gênant 6)\n";
$GLOBALS['rep']['PATCH /shops/3/benchmarks/competitors/71'] = [204, null];
$GLOBALS['journal'] = [];
$r = post('/dashboard/concurrents/concurrent', ['id' => 71, 'nom' => 'Boulangerie du Centre', 'type' => 'confectionery', 'ville' => 'Gosselies', 'distance' => '0,5', 'actif' => false, 'notes' => 'Fermé le lundi']);
$w = $ecrits();
verifie('PATCH du concurrent, le compte du magasin, la liste du panel, les étiquettes gardées', ($r['ok'] ?? false) && count($w) === 1 && $w[0][0] === 'magasin' && $w[0][2] === '/shops/3/benchmarks/competitors/71'
    && $w[0][3] === ['name' => 'Boulangerie du Centre', 'type' => 'confectionery', 'city' => 'Gosselies', 'distance_km' => 0.5, 'is_active' => 0, 'notes' => 'Fermé le lundi [cp:6041]'] && count($GLOBALS['journal']) === 1, json_encode($w));
$r = post('/dashboard/concurrents/concurrent', ['id' => 71, 'nom' => 'X', 'type' => 'Artisan', 'actif' => true]);
verifie('un ancien mot du cockpit en écriture : repris dans la liste du panel', ($r['ok'] ?? false) && $ecrits()[0][3]['type'] === 'bakery');
$r = post('/dashboard/concurrents/concurrent', ['id' => 71, 'nom' => 'X', 'type' => 'boulangerie industrielle', 'actif' => true]);
verifie('un type hors liste : 422, rien ne part', http_response_code() === 422 && $GLOBALS['envois'] === []);
$r = post('/dashboard/concurrents/concurrent', ['id' => 71, 'nom' => 'X', 'type' => '', 'distance' => '-1', 'actif' => true]);
verifie('une distance négative : 422, rien ne part', http_response_code() === 422 && $GLOBALS['envois'] === []);
$r = post('/dashboard/concurrents/concurrent', ['id' => 90, 'nom' => 'X', 'type' => '', 'actif' => true]);
verifie('le concurrent d’un autre magasin : 404, rien n’est écrit', http_response_code() === 404 && $ecrits() === []);
$GLOBALS['jeton'] = null;
$r = post('/dashboard/concurrents/concurrent', ['id' => 71, 'nom' => 'X', 'type' => '', 'actif' => true]);
verifie('sans le compte du magasin : refus, rien ne part (jamais le compte du cockpit)', !empty($r['refus']) && $GLOBALS['envois'] === []);
$GLOBALS['jeton'] = 'j'; $GLOBALS['charge'] = ['sub' => 58, 'id_shop' => 4];
$r = post('/dashboard/concurrents/concurrent', ['id' => 71, 'nom' => 'X', 'type' => '', 'actif' => true]);
verifie('le jeton d’un autre magasin : 403, rien ne part', http_response_code() === 403 && !empty($r['refus']) && $GLOBALS['envois'] === []);
$GLOBALS['charge'] = ['sub' => 57, 'id_shop' => 3];
$GLOBALS['rep']['PATCH /shops/3/benchmarks/competitors/71'] = [0, null];
$r = post('/dashboard/concurrents/concurrent', ['id' => 71, 'nom' => 'X', 'type' => '', 'actif' => true]);
verifie('sans réponse : « incertain » (504), un seul PATCH, rien de rejoué', http_response_code() === 504 && !empty($r['incertain']) && count($ecrits()) === 1);
$GLOBALS['rep']['PATCH /shops/3/benchmarks/competitors/71'] = [403, ['error' => 'FORBIDDEN']];
$r = post('/dashboard/concurrents/concurrent', ['id' => 71, 'nom' => 'X', 'type' => '', 'actif' => true]);
verifie('refusé par TF Buddy : « connectez le compte du magasin », pas de repli', !empty($r['refus']) && count($ecrits()) === 1);

echo "Corriger un prix relevé (gênant 5)\n";
$GLOBALS['rep']['PATCH /shops/3/benchmarks/observations/801/items/9002'] = [204, null];
$r = post('/dashboard/concurrents/element', ['observation' => 801, 'id' => 9002, 'nom' => 'Pain gris 800 g', 'prix' => '3,20', 'promo' => '']);
$w = $ecrits();
verifie('PATCH du prix : 3,20 €, sans promo, l’étiquette du nom gardée', ($r['ok'] ?? false) && count($w) === 1 && $w[0][2] === '/shops/3/benchmarks/observations/801/items/9002' && $w[0][3] === ['name_raw' => 'Pain gris 800 g [web:2026-11]', 'price' => 3.2, 'is_promo' => 0, 'promo_price' => null], json_encode($w));
$GLOBALS['rep']['PATCH /shops/3/benchmarks/observations/801/items/9001'] = [204, null];
$r = post('/dashboard/concurrents/element', ['observation' => 801, 'id' => 9001, 'nom' => 'Croissant', 'prix' => '1.30', 'promo' => '1,10']);
verifie('une promo : is_promo et promo_price', ($r['ok'] ?? false) && $ecrits()[0][3] === ['name_raw' => 'Croissant', 'price' => 1.3, 'is_promo' => 1, 'promo_price' => 1.1]);
$r = post('/dashboard/concurrents/element', ['observation' => 801, 'id' => 9001, 'nom' => 'Croissant', 'prix' => '1.30', 'promo' => '1,50']);
verifie('une promo plus chère que le prix : 422, rien ne part', http_response_code() === 422 && $GLOBALS['envois'] === []);
$r = post('/dashboard/concurrents/element', ['observation' => 801, 'id' => 9001, 'nom' => 'Croissant', 'prix' => '0']);
verifie('un prix à 0 : 422', http_response_code() === 422 && $GLOBALS['envois'] === []);
$r = post('/dashboard/concurrents/element', ['observation' => 801, 'id' => 9999, 'nom' => 'X', 'prix' => '1']);
verifie('un prix qui n’est pas dans ce relevé : 404, rien n’est écrit', http_response_code() === 404 && $ecrits() === []);
$r = post('/dashboard/concurrents/element', ['observation' => 890, 'id' => 9090, 'nom' => 'X', 'prix' => '1']);
verifie('le relevé d’un autre magasin : 403, rien n’est écrit', http_response_code() === 403 && $ecrits() === []);

echo "Supprimer (gênants 5 et 6)\n";
$GLOBALS['rep']['DELETE /shops/3/benchmarks/observations/801/items/9001'] = [200, ['success' => true]];
$GLOBALS['rep']['DELETE /shops/3/benchmarks/observations/801'] = [200, ['success' => true]];
$GLOBALS['rep']['DELETE /shops/3/benchmarks/competitors/73'] = [200, ['success' => true]];
$r = post('/dashboard/concurrents/supprimer', ['quoi' => 'element', 'id' => 9001, 'observation' => 801]);
verifie('un prix : DELETE …/observations/801/items/9001', ($r['ok'] ?? false) && $ecrits() === [['magasin', 'DELETE', '/shops/3/benchmarks/observations/801/items/9001', null]]);
$r = post('/dashboard/concurrents/supprimer', ['quoi' => 'observation', 'id' => 801]);
verifie('un relevé : DELETE …/observations/801', ($r['ok'] ?? false) && $ecrits() === [['magasin', 'DELETE', '/shops/3/benchmarks/observations/801', null]]);
$r = post('/dashboard/concurrents/supprimer', ['quoi' => 'concurrent', 'id' => 73]);
verifie('un concurrent : DELETE …/competitors/73', ($r['ok'] ?? false) && $ecrits() === [['magasin', 'DELETE', '/shops/3/benchmarks/competitors/73', null]]);
$r = post('/dashboard/concurrents/supprimer', ['quoi' => 'concurrent', 'id' => 90]);
verifie('le concurrent d’un autre magasin : 404, rien n’est supprimé', http_response_code() === 404 && $ecrits() === []);
$r = post('/dashboard/concurrents/supprimer', ['quoi' => 'observation', 'id' => 890]);
verifie('le relevé d’un autre magasin : 403, rien n’est supprimé', http_response_code() === 403 && $ecrits() === []);
$r = post('/dashboard/concurrents/supprimer', ['quoi' => 'tout', 'id' => 1]);
verifie('« quoi » inconnu : 400', http_response_code() === 400 && $GLOBALS['envois'] === []);
$GLOBALS['rep']['DELETE /shops/3/benchmarks/competitors/73'] = [0, null];
$r = post('/dashboard/concurrents/supprimer', ['quoi' => 'concurrent', 'id' => 73]);
verifie('sans réponse : « incertain », un seul DELETE', http_response_code() === 504 && !empty($r['incertain']) && count($ecrits()) === 1);

echo "Le routeur\n";
verifie('hors du module : rien', cnqRoute('GET', '/dashboard/concurrence') === null && cnqRoute('GET', '/benchmarks/magasin') === null);
verifie('route inconnue : 404', isset(get('/dashboard/concurrents/tout')['error']) && http_response_code() === 404);
verifie('sans magasin : refus', isset(get('/dashboard/concurrents', ['shop' => '0'])['error']));
verifie('PUT : 404', isset(cnqRoute('PUT', '/dashboard/concurrents/concurrent')['error']) && http_response_code() === 404);

echo "\n$ok ok, $ko KO\n";
exit($ko > 0 ? 1 : 0);
