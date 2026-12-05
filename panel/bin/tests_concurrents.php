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
 * Le lot 4 de la reprise (04/12/2026, confort 10 à 12) : la qualité et la note d'un prix, un nouveau relevé qui recopie
 * les prix du dernier, la comparaison des prix de TF Buddy (le détail limité aux concurrents du magasin).
 * La décision 16 de l'audit complet (05/12/2026) : l'écart recalculé au cockpit dans le bon sens (positif = plus cher),
 * « à vérifier » au-delà de ±50 %, les deux moyennes.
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
    // Une suite de réponses pour un même chemin (la copie d'un relevé, prix par prix) ; sinon la réponse fixe.
    if (!empty($GLOBALS['seq'][$m . ' ' . $p])) { $r = array_shift($GLOBALS['seq'][$m . ' ' . $p]); return ['code' => $r[0], 'corps' => $r[1], 'erreur' => null, 'compte' => 'magasin']; }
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

echo "La qualité et la note d’un prix (lot 4, confort 11)\n";
$GLOBALS['rep']['PATCH /shops/3/benchmarks/observations/801/items/9001'] = [204, null];
$r = post('/dashboard/concurrents/element', ['observation' => 801, 'id' => 9001, 'nom' => 'Croissant', 'prix' => '1.30', 'promo' => '', 'qualite' => '7', 'notes' => 'Bien doré']);
verifie('qualité et note envoyées (quality_score, notes)', ($r['ok'] ?? false) && $ecrits()[0][3]['quality_score'] === 7 && $ecrits()[0][3]['notes'] === 'Bien doré', json_encode($ecrits()));
$r = post('/dashboard/concurrents/element', ['observation' => 801, 'id' => 9001, 'nom' => 'Croissant', 'prix' => '1.30', 'qualite' => '', 'notes' => '']);
verifie('qualité et note vidées : null', ($r['ok'] ?? false) && array_key_exists('quality_score', $ecrits()[0][3]) && $ecrits()[0][3]['quality_score'] === null && $ecrits()[0][3]['notes'] === null);
foreach (['11', '-1', '6,5', 'abc'] as $q) {
    $r = post('/dashboard/concurrents/element', ['observation' => 801, 'id' => 9001, 'nom' => 'Croissant', 'prix' => '1.30', 'qualite' => $q]);
    verifie('qualité « ' . $q . ' » : 422, rien ne part', http_response_code() === 422 && $GLOBALS['envois'] === []);
}
$r = post('/dashboard/concurrents/element', ['observation' => 801, 'id' => 9001, 'nom' => 'Croissant', 'prix' => '1.30']);
verifie('sans qualité ni note dans la demande : ni l’une ni l’autre n’est touchée', ($r['ok'] ?? false) && !array_key_exists('quality_score', $ecrits()[0][3]) && !array_key_exists('notes', $ecrits()[0][3]));
$bmSrc = (string) file_get_contents(__DIR__ . '/../../consultant/src/benchmark.php');
verifie('le relevé terrain : promo ≤ prix et qualité de 0 à 10 contrôlées, quality_score envoyé', str_contains($bmSrc, "'quality_score'") && str_contains($bmSrc, 'promo') && preg_match('/qualit[ée].{0,200}10/su', $bmSrc) === 1);

echo "Ma catégorie, mon produit, l’unité et la taille d’un prix (audit fonctionnel du 04/12/2026, 7, Différent 4)\n";
$GLOBALS['rep']['GET /shops/3/products/available'] = [200, ['data' => [['id' => 501, 'name' => 'Croissant', 'id_category' => 160, 'category_name' => 'Viennoiserie'],
    ['id' => 502, 'name' => 'Pain gris', 'id_category' => 130, 'category_name' => 'Pain'], ['id' => 503, 'name' => 'Pain au chocolat', 'id_category' => 160, 'category_name' => 'Viennoiserie']]]];
$r = get('/dashboard/concurrents/observation', ['id' => '801']);
verifie('le relevé donne les choix du panel : les produits en vente et leurs catégories, les unités', array_column($r['categories'] ?? [], 'id') === [130, 160] && count($r['produits'] ?? []) === 3
    && $r['produits'][0] === ['id' => 501, 'nom' => 'Croissant', 'categorie' => 160] && array_keys($r['unites']) === ['piece', 'portion', 'kg', 'l', 'other'] && array_key_exists('produit', $r['elements'][0]), json_encode($r));
$GLOBALS['rep']['PATCH /shops/3/benchmarks/observations/801/items/9001'] = [204, null];
$r = post('/dashboard/concurrents/element', ['observation' => 801, 'id' => 9001, 'nom' => 'Croissant', 'prix' => '1.30', 'categorie' => '160', 'produit' => '501', 'unite' => 'kg', 'taille' => '0,5']);
$w = $ecrits();
verifie('PATCH : my_category_id, my_product_id, unit_type, unit_size, comme le panel', ($r['ok'] ?? false) && count($w) === 1 && ($w[0][3]['my_category_id'] ?? 0) === 160 && ($w[0][3]['my_product_id'] ?? 0) === 501
    && ($w[0][3]['unit_type'] ?? '') === 'kg' && ($w[0][3]['unit_size'] ?? 0) === 0.5, json_encode($w));
$r = post('/dashboard/concurrents/element', ['observation' => 801, 'id' => 9001, 'nom' => 'Croissant', 'prix' => '1.30', 'categorie' => '', 'produit' => '', 'unite' => 'piece', 'taille' => '']);
verifie('ce qui ne change pas ne part pas', ($r['ok'] ?? false) && !array_intersect(['my_category_id', 'my_product_id', 'unit_type', 'unit_size'], array_keys($ecrits()[0][3])), json_encode($ecrits()));
$GLOBALS['rep']['PATCH /shops/3/benchmarks/observations/801/items/9002'] = [204, null];
$r = post('/dashboard/concurrents/element', ['observation' => 801, 'id' => 9002, 'nom' => 'Pain gris 800 g', 'prix' => '3,20', 'unite' => 'piece', 'taille' => '']);
verifie('une taille vidée : unit_size à null', ($r['ok'] ?? false) && array_key_exists('unit_size', $ecrits()[0][3]) && $ecrits()[0][3]['unit_size'] === null, json_encode($ecrits()));
foreach ([['produit' => '999'], ['categorie' => '130', 'produit' => '501'], ['unite' => 'g'], ['taille' => '0'], ['categorie' => 'abc'], ['categorie' => '777']] as $x) {
    $r = post('/dashboard/concurrents/element', ['observation' => 801, 'id' => 9001, 'nom' => 'Croissant', 'prix' => '1.30'] + $x);
    verifie('refusé (422), rien ne part : ' . json_encode($x), http_response_code() === 422 && $ecrits() === [], json_encode($r));
}
$GLOBALS['rep']['GET /shops/3/products/available'] = [503, null];
$r = post('/dashboard/concurrents/element', ['observation' => 801, 'id' => 9001, 'nom' => 'Croissant', 'prix' => '1.30', 'produit' => '503']);
verifie('les produits du magasin muets : un produit choisi n’est pas envoyé à l’aveugle', http_response_code() === 502 && $ecrits() === [], json_encode($r));
$r = get('/dashboard/concurrents/observation', ['id' => '801']);
verifie('sans les produits du magasin : le relevé se lit quand même', ($r['ok'] ?? false) && $r['produits'] === null && count($r['elements']) === 2);
unset($GLOBALS['rep']['GET /shops/3/products/available']);

echo "Un nouveau relevé, les prix du dernier recopiés (lot 4, confort 10)\n";
$auj = cnqAujourdhui();
$GLOBALS['rep']['POST /shops/3/benchmarks/competitors/71/observations'] = [201, ['success' => true, 'inserted_id' => 810]];
$GLOBALS['rep']['POST /shops/3/benchmarks/competitors/71/observations/810/items'] = [201, ['success' => true, 'inserted_id' => 9100]];
$GLOBALS['journal'] = [];
$r = post('/dashboard/concurrents/releve', ['concurrent' => 71, 'date' => $auj, 'notes' => 'Visite du matin']);
$w = $ecrits();
verifie('le relevé, puis ses deux prix, au compte du magasin', ($r['ok'] ?? false) && $r['observation'] === 810 && $r['copies'] === 2 && $r['sur'] === 2 && $r['source'] === 801 && count($w) === 3
    && $w[0][0] === 'magasin' && $w[0][2] === '/shops/3/benchmarks/competitors/71/observations' && $w[0][3] === ['observed_at' => $auj, 'notes' => 'Visite du matin'], json_encode([$r, $w]));
verifie('un prix recopié : les champs de TF Buddy, rien de plus', $w[1][2] === '/shops/3/benchmarks/competitors/71/observations/810/items'
    && $w[1][3] === ['name_raw' => 'Croissant au beurre', 'unit_type' => 'piece', 'price' => '1.25', 'is_promo' => 0] && !isset($w[1][3]['id']) && !isset($w[1][3]['my_product_name']), json_encode($w[1]));
verifie('le relevé du plus récent (801), pas l’ancien (802)', in_array('/shops/3/benchmarks/observations/801?include=items', array_column($GLOBALS['envois'], 2), true) && count($GLOBALS['journal']) === 1);
$GLOBALS['seq']['POST /shops/3/benchmarks/competitors/71/observations/810/items'] = [[201, ['success' => true, 'inserted_id' => 9100]], [0, null]];
$r = post('/dashboard/concurrents/releve', ['concurrent' => 71, 'date' => $auj]);
verifie('silence pendant la copie : « incertain » (504), 1 sur 2, rien de rejoué', http_response_code() === 504 && !empty($r['incertain']) && $r['copies'] === 1 && count($ecrits()) === 3, json_encode($r));
$GLOBALS['seq']['POST /shops/3/benchmarks/competitors/71/observations/810/items'] = [[422, ['description' => 'VALIDATION_ERROR']]];
$r = post('/dashboard/concurrents/releve', ['concurrent' => 71, 'date' => $auj]);
verifie('un prix refusé : la copie s’arrête, ce qui est fait est dit (502)', http_response_code() === 502 && $r['copies'] === 0 && $r['observation'] === 810 && count($ecrits()) === 2);
unset($GLOBALS['seq']);
$GLOBALS['rep']['POST /shops/3/benchmarks/competitors/71/observations'] = [0, null];
$r = post('/dashboard/concurrents/releve', ['concurrent' => 71, 'date' => $auj]);
verifie('silence à la création : « incertain », aucun prix envoyé, rien de rejoué', http_response_code() === 504 && !empty($r['incertain']) && count($ecrits()) === 1);
$GLOBALS['rep']['POST /shops/3/benchmarks/competitors/71/observations'] = [201, ['success' => true]];
$r = post('/dashboard/concurrents/releve', ['concurrent' => 71, 'date' => $auj]);
verifie('créé sans identifiant, introuvable à la relecture : dit, aucun prix envoyé', http_response_code() === 502 && count($ecrits()) === 1 && str_contains($r['error'] ?? '', 'relisez'));
$GLOBALS['rep']['POST /shops/3/benchmarks/competitors/71/observations'] = [201, ['success' => true, 'inserted_id' => 810]];
$r = post('/dashboard/concurrents/releve', ['concurrent' => 73, 'date' => $auj]);
verifie('un concurrent sans relevé : 422, rien ne part', http_response_code() === 422 && $ecrits() === []);
$r = post('/dashboard/concurrents/releve', ['concurrent' => 90, 'date' => $auj]);
verifie('le concurrent d’un autre magasin : 404, rien ne part', http_response_code() === 404 && $ecrits() === []);
$demain = (new DateTimeImmutable($auj))->modify('+1 day')->format('Y-m-d'); $vieux = (new DateTimeImmutable($auj))->modify('-400 days')->format('Y-m-d');
foreach (['demain' => $demain, 'il y a 400 jours' => $vieux, 'illisible' => '04/12'] as $k => $d) {
    $r = post('/dashboard/concurrents/releve', ['concurrent' => 71, 'date' => $d]);
    verifie('une date ' . $k . ' : 422, rien lu ni écrit', http_response_code() === 422 && $GLOBALS['envois'] === []);
}
$GLOBALS['jeton'] = null;
$r = post('/dashboard/concurrents/releve', ['concurrent' => 71, 'date' => $auj]);
verifie('sans le compte du magasin : refus, rien ne part', !empty($r['refus']) && $GLOBALS['envois'] === []);
$GLOBALS['jeton'] = 'j'; $GLOBALS['charge'] = ['sub' => 58, 'id_shop' => 4];
$r = post('/dashboard/concurrents/releve', ['concurrent' => 71, 'date' => $auj]);
verifie('le jeton d’un autre magasin : 403, rien ne part', http_response_code() === 403 && $GLOBALS['envois'] === []);
$GLOBALS['charge'] = ['sub' => 57, 'id_shop' => 3];

echo "La comparaison des prix de TF Buddy (lot 4, confort 12)\n";
$du = (new DateTimeImmutable($auj))->modify('-29 days')->format('Y-m-d');
$q = http_build_query(['date_from' => $du, 'date_to' => $auj]);
// La forme de `benchmarks/analysis/my-products` et `…/competitors` (TFB-Panel views/benchmark/analyse/my_products.twig).
// Les `gap_*` sont dans le sens RÉEL de TF Buddy (lu le 05/12/2026) : (concurrent − mon prix), en % de mon prix, positif =
// le magasin est moins cher. Le cockpit ne les lit plus : il recalcule (mon prix − l'autre) ÷ l'autre, positif = plus cher.
$GLOBALS['rep']['GET /shops/3/benchmarks/analysis/my-products?' . $q] = [200, ['success' => true, 'data' => ['kpi' => ['tracked_products' => 2, 'covered_competitors' => 2, 'comparisons_count' => 5,
    'last_observation_date' => '2026-12-01', 'freshness_days' => 3, 'avg_gap_percent' => -5.3], 'products' => [
    ['my_product_id' => 502, 'my_product_name' => 'Pain gris 800 g', 'my_price' => '3.10', 'comparisons_count' => 2, 'competitors_count' => 1, 'competitor_min_price' => '3.20', 'competitor_avg_price' => '3.20', 'competitor_max_price' => '3.20',
        'promo_hits' => 0, 'last_seen' => '2026-12-01', 'gap_vs_min_amount' => '0.10', 'gap_vs_min_percent' => '3.2', 'missing_my_price_source' => 0],
    ['my_product_id' => 501, 'my_product_name' => 'Croissant au beurre', 'my_price' => '1.30', 'comparisons_count' => 3, 'competitors_count' => 2, 'competitor_min_price' => '1.12', 'competitor_avg_price' => '1.21', 'competitor_max_price' => '1.30',
        'promo_hits' => 1, 'last_seen' => '2026-12-01', 'gap_vs_min_amount' => '-0.18', 'gap_vs_min_percent' => '-13.8', 'missing_my_price_source' => 0]]]]];
$GLOBALS['rep']['GET /shops/3/benchmarks/analysis/my-products/competitors?' . $q] = [200, ['success' => true, 'data' => ['breakdown' => [
    ['my_product_id' => 501, 'competitor_id' => 71, 'competitor_name' => 'Boulangerie du Centre', 'last_seen' => '2026-12-01', 'competitor_price_used' => '1.25', 'my_price' => '1.30', 'gap_amount' => '-0.05', 'gap_percent' => '-3.8'],
    ['my_product_id' => 501, 'competitor_id' => 90, 'competitor_name' => 'AUTRE-MAGASIN', 'last_seen' => '2026-11-30', 'competitor_price_used' => '1.12', 'my_price' => '1.30', 'gap_amount' => '-0.18', 'gap_percent' => '-13.8'],
    ['my_product_id' => 502, 'competitor_id' => 71, 'competitor_name' => 'Boulangerie du Centre', 'last_seen' => '2026-12-01', 'competitor_price_used' => '3.20', 'my_price' => '3.10', 'gap_amount' => '0.10', 'gap_percent' => '3.2']]]]];
$r = get('/dashboard/concurrents/prix');
$j = json_encode($r, JSON_UNESCAPED_UNICODE);
verifie('par défaut : les 30 derniers jours, les deux lectures', ($r['ok'] ?? false) && $r['du'] === $du && $r['au'] === $auj && $r['detailLu'] === true, $j);
verifie('les produits, le plus cher face au moins cher d’abord', array_column($r['produits'], 'id') === [501, 502] && $r['produits'][0]['ecartPct'] === 16.1 && $r['produits'][0]['ecart'] === 0.18
    && $r['produits'][1]['ecartPct'] === -3.1 && $r['produits'][1]['ecart'] === -0.1 && $r['produits'][0]['monPrix'] === 1.3 && $r['produits'][0]['promos'] === 1, $j);
verifie('le détail : les concurrents DU magasin seulement', array_column($r['produits'][0]['detail'], 'concurrent') === ['Boulangerie du Centre'] && !str_contains($j, 'AUTRE-MAGASIN'), $j);
verifie('le détail : l’écart face à ce concurrent, recalculé', $r['produits'][0]['detail'][0] === ['concurrent' => 'Boulangerie du Centre', 'prix' => 1.25, 'vuLe' => '2026-12-01', 'ecart' => 0.05, 'ecartPct' => 4.0, 'aVerifier' => false], json_encode($r['produits'][0]['detail']));
verifie('les chiffres : ceux de TF Buddy, et la moyenne des écarts recalculés (pas avg_gap_percent)', $r['kpi'] === ['dernier' => '2026-12-01', 'fraicheur' => 3, 'concurrents' => 2, 'produits' => 2, 'comparaisons' => 5,
    'ecartMoyen' => 6.5, 'aVerifier' => 0, 'ecartMoyenSur' => 6.5] && $r['seuil'] === 50, json_encode($r['kpi']));
verifie('rien ne s’écrit', $ecrits() === []);
$r = get('/dashboard/concurrents/prix', ['du' => $auj, 'au' => $demain]);
verifie('une période dans le futur : 422, rien lu', http_response_code() === 422 && $GLOBALS['envois'] === []);
$r = get('/dashboard/concurrents/prix', ['du' => $vieux, 'au' => $auj]);
verifie('plus de 366 jours : 422', http_response_code() === 422 && $GLOBALS['envois'] === []);
$r = get('/dashboard/concurrents/prix', ['du' => $auj, 'au' => $du]);
verifie('du après au : 422', http_response_code() === 422);

echo "L’écart recalculé au cockpit, « unité à vérifier » et les deux moyennes (05/12/2026, audit complet, décision 16)\n";
// TF Buddy rend l'écart à l'envers de l'écran : (le moins cher − mon prix) ÷ mon prix, positif = le magasin est MOINS cher
// (lu en réel le 05/12/2026 : 2,90 € face à 4,10 € → +1,20 et +41,4 ; 5,10 € face à 4,99 € → −0,11 et −2,2).
// Le cockpit recalcule : (mon prix − le moins cher) ÷ le moins cher, positif = plus cher.
$tfb = static fn (float $mien, float $autre): array => [(string) round($autre - $mien, 2), (string) round(($autre - $mien) / $mien * 100, 1)];
/** La comparaison simulée : des produits [id, nom, mon prix, le moins cher, sans prix ?] et un détail [produit, concurrent, son prix]. */
$compare = static function (array $P, array $D = []) use ($q, $tfb): array {
    $GLOBALS['rep']['GET /shops/3/benchmarks/analysis/my-products?' . $q] = [200, ['success' => true, 'data' => ['kpi' => ['tracked_products' => count($P), 'covered_competitors' => 1, 'comparisons_count' => count($P),
        'last_observation_date' => '2026-12-01', 'freshness_days' => 3, 'avg_gap_percent' => -77.7], 'products' => array_map(static function ($x) use ($tfb) {
            $g = $x[2] > 0 && $x[3] !== null ? $tfb((float) $x[2], (float) $x[3]) : [$x[3] === null ? null : (string) round($x[3] - (float) $x[2], 2), null];
            return ['my_product_id' => $x[0], 'my_product_name' => $x[1], 'my_price' => $x[2], 'comparisons_count' => 1, 'competitors_count' => 1, 'competitor_min_price' => $x[3], 'competitor_avg_price' => $x[3],
                'competitor_max_price' => $x[3], 'promo_hits' => 0, 'last_seen' => '2026-12-01', 'gap_vs_min_amount' => $g[0], 'gap_vs_min_percent' => $g[1], 'missing_my_price_source' => empty($x[4]) ? 0 : 1];
        }, $P)]]];
    $prix = array_column($P, 2, 0);
    $GLOBALS['rep']['GET /shops/3/benchmarks/analysis/my-products/competitors?' . $q] = [200, ['success' => true, 'data' => ['breakdown' => array_map(static function ($x) use ($tfb, $prix) {
        [$ga, $gp] = $tfb((float) $prix[$x[0]], (float) $x[2]);
        return ['my_product_id' => $x[0], 'competitor_id' => $x[1], 'competitor_name' => $x[1] === 71 ? 'Boulangerie du Centre' : 'Pâtisserie Imaginaire', 'last_seen' => '2026-12-01',
            'competitor_price_used' => (string) $x[2], 'my_price' => (string) $prix[$x[0]], 'gap_amount' => $ga, 'gap_percent' => $gp];
    }, $D)]]];
    return get('/dashboard/concurrents/prix');
};
$par = static fn (array $r): array => array_column($r['produits'], null, 'id');
verifie('TF Buddy simulé : son sens (2,90 € face à 4,10 € → +1,20 et +41,4 ; 5,10 € face à 4,99 € → −0,11 et −2,2)', $tfb(2.90, 4.10) === ['1.2', '41.4'] && $tfb(5.10, 4.99) === ['-0.11', '-2.2']);
// Le sens, chiffré : mon prix 2,90 €, le moins cher 4,10 € → −29,3 %, moins cher ; mon prix 5,10 €, le moins cher 4,99 € → +2,2 %.
$r = $compare([[601, 'Cougnou sucre', 2.90, 4.10], [602, 'Cougnou nature 400 g', 5.10, 4.99], [603, 'Croissant', 1.30, 1.25]], [[601, 71, 4.10], [601, 73, 5.50], [602, 71, 4.99]]);
$p = $par($r);
verifie('2,90 € face à 4,10 € : −1,20 €, −29,3 %, le magasin est moins cher', $p[601]['ecart'] === -1.2 && $p[601]['ecartPct'] === -29.3 && $p[601]['aVerifier'] === false, json_encode($p[601]));
verifie('5,10 € face à 4,99 € : +0,11 €, +2,2 %, le magasin est plus cher', $p[602]['ecart'] === 0.11 && $p[602]['ecartPct'] === 2.2 && $p[602]['aVerifier'] === false, json_encode($p[602]));
verifie('le plus cher d’abord : +4,0 %, +2,2 %, puis −29,3 %', array_column($r['produits'], 'id') === [603, 602, 601]);
verifie('le détail par concurrent : (mon prix − son prix) ÷ son prix', array_map(static fn ($d) => [$d['prix'], $d['ecart'], $d['ecartPct'], $d['aVerifier']], $p[601]['detail']) === [[4.1, -1.2, -29.3, false], [5.5, -2.6, -47.3, false]]
    && $p[602]['detail'][0]['ecartPct'] === 2.2 && $p[602]['detail'][0]['ecart'] === 0.11, json_encode($p[601]['detail']));
verifie('la moyenne : celle des écarts recalculés, pas celle de TF Buddy', $r['kpi']['ecartMoyen'] === -7.7 && $r['kpi']['aVerifier'] === 0 && $r['kpi']['ecartMoyenSur'] === -7.7, json_encode($r['kpi']));
verifie('aucun écart à vérifier : les deux moyennes sont la même (l’écran n’en dit qu’une)', $r['kpi']['ecartMoyen'] === $r['kpi']['ecartMoyenSur'] && $r['kpi']['aVerifier'] === 0);
// Au-delà de ±50 % : « à vérifier » (une autre unité), et la moyenne sans eux.
$r = $compare([[611, 'Tarte au riz', 17.40, 3.00], [612, 'Pain gris 800 g', 3.10, 32.00], [613, 'Brioche', 1.50, 1.00], [614, 'Croissant', 1.30, 1.25]], [[611, 71, 3.00], [611, 73, 16.50]]);
$p = $par($r);
verifie('+480,0 % et −90,3 % : à vérifier', $p[611]['ecartPct'] === 480.0 && $p[611]['aVerifier'] === true && $p[612]['ecartPct'] === -90.3 && $p[612]['aVerifier'] === true, json_encode([$p[611], $p[612]]));
verifie('50,0 % juste : pas à vérifier', $p[613]['ecartPct'] === 50.0 && $p[613]['aVerifier'] === false && $p[614]['aVerifier'] === false);
verifie('kpi : 2 à vérifier, la moyenne de tous (110,9) et celle des autres (27,0)', $r['kpi']['aVerifier'] === 2 && $r['kpi']['ecartMoyen'] === 110.9 && $r['kpi']['ecartMoyenSur'] === 27.0, json_encode($r['kpi']));
verifie('le détail suit la règle : +480,0 % à vérifier, +5,5 % non', array_map(static fn ($d) => [$d['ecartPct'], $d['aVerifier']], $p[611]['detail']) === [[480.0, true], [5.5, false]], json_encode($p[611]['detail']));
$r = $compare([[611, 'Tarte au riz', 17.40, 3.00], [612, 'Pain gris 800 g', 3.10, 32.00], [615, 'Pain au chocolat', 1.45, 0.79]]);
verifie('tous à vérifier : la seconde moyenne est nulle', $r['kpi']['aVerifier'] === 3 && $r['kpi']['ecartMoyen'] === 157.7 && $r['kpi']['ecartMoyenSur'] === null, json_encode($r['kpi']));
// Sans mon prix ou sans le moins cher : pas d'écart, et rien dans les moyennes.
$r = $compare([[621, 'Sans prix au magasin', 0, 2.00, true], [622, 'Sans prix lu', null, 2.00], [623, 'Sans moins cher', 2.00, null], [624, 'Relevé à 0 €', 5.70, 0], [625, 'Croissant', 1.30, 1.25]], [[624, 71, 0], [625, 71, 1.25]]);
$p = $par($r);
verifie('sans mon prix, sans le moins cher ou un relevé à 0 € : pas d’écart', array_map(static fn ($i) => [$p[$i]['ecart'], $p[$i]['ecartPct'], $p[$i]['aVerifier']], [621, 622, 623, 624]) === array_fill(0, 4, [null, null, false])
    && $p[624]['detail'][0]['ecartPct'] === null && $p[621]['sansPrix'] === true, json_encode($r['produits']));
verifie('ils ne comptent ni dans les moyennes ni dans les écarts à vérifier, et se rangent après', $r['kpi']['ecartMoyen'] === 4.0 && $r['kpi']['ecartMoyenSur'] === 4.0 && $r['kpi']['aVerifier'] === 0 && $r['produits'][0]['id'] === 625, json_encode($r['kpi']));
$r = $compare([[623, 'Sans moins cher', 2.00, null]]);
verifie('aucun écart : pas de moyenne', $r['kpi']['ecartMoyen'] === null && $r['kpi']['ecartMoyenSur'] === null && $r['kpi']['aVerifier'] === 0);
verifie('cnqEcart : le calcul seul', cnqEcart(2.90, 4.10) === [-1.2, -29.3, false] && cnqEcart(5.10, 4.99) === [0.11, 2.2, false] && cnqEcart(1.45, 0.79) === [0.66, 83.5, true] && cnqEcart(null, 1.0) === [null, null, false] && cnqEcart(1.0, 0.0) === [null, null, false]);
verifie('rien ne s’écrit', $ecrits() === []);
$src = (string) file_get_contents(__DIR__ . '/../src/concurrents_tfb.php');
verifie('concurrents_tfb.php ne lit plus les écarts de TF Buddy (gap_*, avg_gap_percent)', !preg_match('/\[\'(gap_|avg_gap)/', $src));
$js = (string) file_get_contents(__DIR__ . '/../public/dashboard/concurrents.js');
verifie('concurrents.js : « unité à vérifier », gris sans bordeaux, les deux moyennes du serveur, plus de « selon TF Buddy »', str_contains($js, 'unité à vérifier') && str_contains($js, "x.ecartPct == null || x.aVerifier ? 'cnq-mu'")
    && str_contains($js, 'K.ecartMoyenSur') && str_contains($js, 'En moyenne face au moins cher') && !str_contains($js, 'selon TF Buddy') && !str_contains($js, 'en moyenne ${signe(K.ecartMoyen)}'));
verifie('concurrents.js ne calcule aucun écart (pas de seuil ni de moyenne refaits à l’écran)', !preg_match('/Math\.abs\(\w+\.ecartPct\)|reduce\(/', $js));
// Le TF Buddy simulé du banc rend l'écart dans le sens réel (bancCnqGap).
require_once __DIR__ . '/../docs/maquettes/clients-panel/banc/concurrents_sim.php';
verifie('le banc : l’écart dans le sens réel de TF Buddy', bancCnqGap(2.90, 4.10) === [1.2, 41.4] && bancCnqGap(5.10, 4.99) === [-0.11, -2.2]);

echo "« + Relevé terrain » avec le compte du magasin (05/12/2026, audit complet, part 5, B2)\n";
// Le relevé terrain (consultant/src/benchmark.php, wr_benchmark_releve) écrivait avec le compte consultant du cockpit
// (BenchmarkApi, la doublure note « cockpit ») ; il passe par cnqReleveTerrain : le compte du magasin seul, et le bon.
function releve(array $b): array { $_GET = []; $GLOBALS['corps'] = $b + ['shop' => 3]; http_response_code(200); $GLOBALS['envois'] = []; return wr_benchmark_releve(); }
$cockpit = static fn () => array_values(array_filter($GLOBALS['envois'], static fn ($x) => $x[0] === 'cockpit'));
$GLOBALS['jeton'] = 'j'; $GLOBALS['charge'] = ['sub' => 57, 'id_shop' => 3]; $GLOBALS['seq'] = []; $GLOBALS['journal'] = [];
$tag = '[cockpit:terrain:' . cnqAujourdhui() . ']';
$GLOBALS['rep']['GET /shops/3/benchmarks/competitors?include=observations'] = [200, $liste];
$GLOBALS['rep']['POST /shops/3/benchmarks/competitors/71/observations'] = [201, ['success' => true, 'inserted_id' => 805]];
$GLOBALS['rep']['POST /shops/3/benchmarks/competitors/71/observations/805/items'] = [201, ['success' => true, 'inserted_id' => 9010]];
$r = releve(['concurrentId' => 71, 'nom' => 'Croissant', 'prix' => '1,30', 'promo' => '1,10', 'unite' => 'piece']);
$w = $ecrits();
verifie('concurrent du magasin : le relevé du jour créé (Bruxelles, étiqueté), puis le prix, au compte du magasin', ($r['ok'] ?? false) && $r['observation'] === 805 && $r['element'] === 9010 && count($w) === 2
    && $w[0][0] === 'magasin' && $w[0][2] === '/shops/3/benchmarks/competitors/71/observations' && $w[0][3] === ['observed_at' => cnqAujourdhui(), 'notes' => 'Relevé terrain (dashboard magasin) ' . $tag]
    && $w[1][0] === 'magasin' && $w[1][2] === '/shops/3/benchmarks/competitors/71/observations/805/items' && $cockpit() === [], json_encode([$r, $GLOBALS['envois']], JSON_UNESCAPED_UNICODE));
verifie('la promo lue avec la virgule (1,10 → 1.1), pas tronquée', ($w[1][3]['promo_price'] ?? null) === 1.1 && ($w[1][3]['is_promo'] ?? null) === true && $w[1][3]['price'] === 1.3, json_encode($w[1][3] ?? null));
verifie('au journal du cockpit', str_contains((string) end($GLOBALS['journal']), 'relevé terrain : Croissant à 1,30 €'));
$GLOBALS['rep']['POST /shops/3/benchmarks/competitors'] = [201, ['success' => true, 'inserted_id' => 75]];
$GLOBALS['rep']['POST /shops/3/benchmarks/competitors/75/observations'] = [201, ['success' => true, 'inserted_id' => 806]];
$GLOBALS['rep']['POST /shops/3/benchmarks/competitors/75/observations/806/items'] = [201, ['success' => true, 'inserted_id' => 9011]];
$r = releve(['concurrent' => ['nom' => 'Boulangerie Nouvelle', 'type' => 'GMS', 'cp' => '6041'], 'nom' => 'Baguette', 'prix' => '1.15']);
$w = $ecrits();
verifie('nouveau concurrent : créé au compte du magasin (type du panel), puis le relevé et le prix', ($r['ok'] ?? false) && $r['concurrentId'] === 75 && count($w) === 3 && $w[0][2] === '/shops/3/benchmarks/competitors'
    && $w[0][3]['name'] === 'Boulangerie Nouvelle' && $w[0][3]['type'] === 'market' && array_unique(array_column($w, 0)) === ['magasin'] && $cockpit() === [], json_encode($w, JSON_UNESCAPED_UNICODE));
$r = releve(['concurrent' => ['nom' => 'boulangerie du centre'], 'nom' => 'Baguette', 'prix' => '1.15']);
verifie('un nom déjà dans la liste du magasin (casse, accents) : repris, pas recréé', ($r['ok'] ?? false) && $r['concurrentId'] === 71 && $ecrits()[0][2] === '/shops/3/benchmarks/competitors/71/observations');
$auj = $liste; $auj['data'][0]['observations'][] = ['id' => 807, 'competitor_id' => 71, 'observed_at' => cnqAujourdhui() . ' 09:00:00', 'notes' => 'Relevé terrain (dashboard magasin) ' . $tag];
$GLOBALS['rep']['GET /shops/3/benchmarks/competitors?include=observations'] = [200, $auj];
$GLOBALS['seq']['GET /shops/3/benchmarks/observations/807?include=items'] = [[200, ['data' => ['id' => 807, 'items' => [['id' => 9020]]]]], [200, ['data' => ['id' => 807, 'items' => [['id' => 9020], ['id' => 9021]]]]]];
$GLOBALS['rep']['POST /shops/3/benchmarks/competitors/71/observations/807/items'] = [201, ['success' => true]];
$r = releve(['concurrentId' => 71, 'nom' => 'Éclair', 'prix' => '2,90']);
$w = $ecrits();
verifie('le relevé du jour existe : repris ; un prix posé sans identifiant rendu se reconnaît à la relecture', ($r['ok'] ?? false) && $r['observation'] === 807 && $r['element'] === 9021 && count($w) === 1, json_encode([$r, $w]));
$GLOBALS['rep']['GET /shops/3/benchmarks/competitors?include=observations'] = [200, $liste];
$GLOBALS['rep']['POST /shops/3/benchmarks/competitors/71/observations/805/items'] = [0, null];
$r = releve(['concurrentId' => 71, 'nom' => 'Croissant', 'prix' => '1,30']);
verifie('sans réponse au prix : 504 « incertain », envoyé une fois, jamais rejoué (ni par le cockpit)', http_response_code() === 504 && !empty($r['incertain']) && str_contains($r['error'], 'Relisez')
    && count(array_filter($ecrits(), static fn ($x) => str_ends_with($x[2], '/items'))) === 1 && $cockpit() === [], json_encode([$r, $GLOBALS['envois']]));
$GLOBALS['rep']['POST /shops/3/benchmarks/competitors/71/observations/805/items'] = [403, ['description' => 'FORBIDDEN']];
$r = releve(['concurrentId' => 71, 'nom' => 'Croissant', 'prix' => '1,30']);
verifie('refusé au compte du magasin : 403 dit, pas de repli sur le compte du cockpit', http_response_code() === 403 && !empty($r['refus']) && $cockpit() === []);
$r = releve(['concurrentId' => 90, 'nom' => 'Croissant', 'prix' => '1,30']);
verifie('le concurrent d’un autre magasin : 404, rien n’est écrit', http_response_code() === 404 && $ecrits() === []);
$r = releve(['concurrentId' => 71, 'nom' => 'Croissant', 'prix' => '1,30', 'promo' => '2']);
verifie('une promo au-dessus du prix : 422 avant tout envoi (plus de relevé vide laissé)', http_response_code() === 422 && $GLOBALS['envois'] === []);
$GLOBALS['jeton'] = null;
$r = releve(['concurrentId' => 71, 'nom' => 'Croissant', 'prix' => '1,30']);
verifie('sans le compte du magasin : refus 403, rien ne part (jamais le compte du cockpit)', http_response_code() === 403 && !empty($r['refus']) && $GLOBALS['envois'] === []);
$GLOBALS['jeton'] = 'j'; $GLOBALS['charge'] = ['sub' => 58, 'id_shop' => 4];
$r = releve(['concurrentId' => 71, 'nom' => 'Croissant', 'prix' => '1,30']);
verifie('le jeton d’un autre magasin : 403, rien ne part', http_response_code() === 403 && !empty($r['refus']) && $GLOBALS['envois'] === []);
$GLOBALS['charge'] = ['sub' => 57, 'id_shop' => 3];
verifie('benchmark.php : le relevé terrain n’écrit plus par BenchmarkApi', !preg_match('/function wr_benchmark_releve\(\): array\s*\{(?:(?!\nfunction ).)*BenchmarkApi::/s', $bm) && str_contains($bm, "return cnqReleveTerrain(\$shop, \$cid, \$nouveau, benchmarkItemPourApi(\$corps), 'benchmarkNomCle');"));
$dj = (string) file_get_contents(__DIR__ . '/../public/dashboard/dashboard.js');
verifie('dashboard.js : le relevé terrain part par ecrireTfb (le jeton du magasin)', str_contains($dj, "ecrireTfb('/benchmarks/releve', corps)") && !str_contains($dj, "ecrire('/benchmarks/releve'"));

echo "Saisies et affichage (05/12/2026, audit complet, part 5, B6 à B8)\n";
verifie('B7 : « 1 234,50 » avec l’espace fine ou insécable du navigateur se relit 1234.5', cnqNombre("1\u{202F}234,50") === 1234.5 && cnqNombre("1\u{00A0}234,50") === 1234.5 && cnqNombre('1 234,50') === 1234.5);
$cj = (string) file_get_contents(__DIR__ . '/../public/dashboard/concurrents.js');
verifie('B7 : le champ prix rempli sans séparateur de milliers', str_contains($cj, 'useGrouping: false') && str_contains($cj, 'prix: champ2(x.prix)'));
verifie('B6 : la taille sans arrondi à l’unité (0,5 kg, pas 1 kg)', str_contains($cj, 'nfL(i.taille, 3)') && !str_contains($cj, 'nf(i.taille, 0)'));
verifie('B8 : « aujourd’hui », « hier », « il y a N jours »', str_contains($cj, "n === 0 ? 'aujourd’hui' : n === 1 ? 'hier'") && str_contains($cj, '(${depuis(K.fraicheur)})'));
$cc = (string) file_get_contents(__DIR__ . '/../public/dashboard/concurrents.css');
verifie('D5 : le tiroir bordé par --line, sans ombre', str_contains($cc, 'border-left:1px solid var(--line)') && !str_contains($cc, 'box-shadow:-12px 0 40px'));

echo "Le routeur\n";
verifie('hors du module : rien', cnqRoute('GET', '/dashboard/concurrence') === null && cnqRoute('GET', '/benchmarks/magasin') === null);
verifie('route inconnue : 404', isset(get('/dashboard/concurrents/tout')['error']) && http_response_code() === 404);
verifie('sans magasin : refus', isset(get('/dashboard/concurrents', ['shop' => '0'])['error']));
verifie('PUT : 404', isset(cnqRoute('PUT', '/dashboard/concurrents/concurrent')['error']) && http_response_code() === 404);

echo "\n$ok ok, $ko KO\n";
exit($ko > 0 ? 1 : 0);
