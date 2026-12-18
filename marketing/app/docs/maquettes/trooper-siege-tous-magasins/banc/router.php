<?php
/**
 * Banc de capture de l'écran codé (17/12/2026) — PAS du module : l'API Social réelle, avec Troop simulé et, dans une
 * base de TEST locale seulement, des Pages et des catalogues posés pour quatre magasins. Il refuse toute autre base.
 *
 *   cd marketing/app/api/social && COCKPIT_DB_NAME=marketing_test … SOCIAL_SANS_CONNEXION=1 \
 *     php -S 127.0.0.1:8090 -t public ../../docs/maquettes/trooper-siege-tous-magasins/banc/router.php
 */
declare(strict_types=1);
if (!preg_match('/_test$/', (string) getenv('COCKPIT_DB_NAME'))) { http_response_code(500); echo 'Banc : base de test seulement.'; return true; }
$uri = (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (!str_contains($uri, '/api/v1/social')) { return false; }
$api = dirname(__DIR__, 4) . '/api/social';
require_once $api . '/src/api.php';

// Les magasins du banc : Halle en néerlandais, Gosselies sans Page reliée ; un pain gris que Sombreffe ne vend pas ;
// un compte Instagram pour Halle et Corbais (maquette trooper-siege-instagram), chacun le sien.
$mags = ['4' => ['nl', '9004', '1784190004'], '2' => ['fr', '9002', '1784190002'], '5' => ['fr', '9005', ''], '3' => ['fr', '', '']];
socSettingPut('instagram_unique', false, false);
$prod = static fn (string $id, string $fr, string $nl, string $prix, string $gamme) => ['id' => $id, 'apiId' => (int) substr($id, 1), 'webshop' => true, 'categoryId' => 1,
    'name' => $fr, 'nameNl' => $nl, 'price' => $prix, 'img' => socIllus($gamme, $fr), 'photo' => null, 'gamme' => $gamme, 'groupe' => 'Viennoiserie'];
foreach ($mags as $id => [$langue, $page, $insta]) {
    $id = (string) $id;
    if (!socShop($id)) { continue; }
    socShopPut($id, ['langs' => [$langue], 'ids' => array_merge((array) (socShop($id)['ids'] ?? []), ['page_id' => $page, 'instagram_user_id' => $insta])]);
    // La bûche avec sa vraie photo du webshop (produit 4100007 de TF Buddy, lu en lecture seule) : le visuel du studio
    // (maquette trooper-siege-studio) la pose détourée.
    $buche = ['photo' => 'https://pub-fc35ffe3a6ef44d0a562b4776c00e211.r2.dev/webshop/products/4100007/fd0cb3b31a2b4b9de2ac0224d1cadbb8.webp'] + $prod('p7', 'Bûche Chocolat - 4/6 personnes', 'Kerststronk Chocolade - 4/6 personen', '24,90', 'Pâtisserie');
    $items = [$buche, $prod('p1', 'Brioche', 'Brioche', $id === '4' ? '4,20' : '4,50', 'Viennoiserie'), $prod('p2', 'Croissant au beurre', 'Boterkoek croissant', '1,40', 'Viennoiserie')];
    if ($id !== '5') { $items[] = $prod('p9', 'Pain gris', 'Grijs brood', '3,10', 'Boulangerie'); }
    socSettingPut('tfb_cache_catalogue_' . $id, ['v' => 5, 'le' => time(), 'items' => $items], false);
}

$portrait = (string) file_get_contents(dirname(__DIR__) . '/../assistant-community-manager/cm-H3-neutre.svg');
$humeur = ['n' => 3, 'nom' => 'neutre', 'libelle' => 'neutre', 'ton' => 'Posé', 'mesure' => false, 'fichier' => 'cm-H3-neutre.svg'];
$budget = ['mois' => date('Y-m'), 'budget' => 500, 'depense' => 42, 'pct' => 8, 'epuise' => false];
TroopCm::$transport = static function (array $c) use ($portrait, $humeur, $budget): array {
    if ($c['op'] === 'etat') { return [200, ['humeur' => $humeur, 'portrait' => $portrait, 'phrase' => 'Dis-moi pour quels magasins, combien de posts et quels jours.', 'budget' => $budget, 'voix' => false]]; }
    if ($c['op'] !== 'proposer') { return [500, ['erreur' => 'banc : ' . $c['op']]]; }
    $jours = (array) ($c['demande']['jours'] ?? [$c['demande']['jour'] ?? date('Y-m-d', strtotime('+1 day'))]);
    $ids = array_column((array) ($c['contexte']['catalogue'] ?? []), 'id');
    $heures = ['07:30', '11:00', '16:30'];
    $props = [];
    foreach (array_values($jours) as $i => $j) {
        $props[] = ['jour' => $j, 'heure' => $heures[$i % 3], 'modele' => 'fp-produit', 'produit' => $ids[$i % max(1, count($ids))] ?? 'p1', 'idee' => 'Le produit du jour'];
    }
    return [200, ['humeur' => $humeur, 'phrase' => 'Voilà : un post par jour, le même pour tous, chacun dans sa langue et à son prix.', 'budget' => $budget, 'propositions' => $props]];
};

$pos = strpos($uri, '/api/v1/social');
$path = substr($uri, $pos + strlen('/api/v1/social'));
socHandle($_SERVER['REQUEST_METHOD'] ?? 'GET', $path === '' ? '/' : $path);
return true;
