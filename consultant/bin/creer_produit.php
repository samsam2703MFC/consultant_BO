#!/usr/bin/env php
<?php
declare(strict_types=1);
/**
 * Crée des produits dans TF Buddy d'après un plan (11/12/2026, Sam : « Croutons au Thym », petit 100 g à 1,90 € et
 * grand 200 g à 3,50 €, en Épicerie), avec le compte admin du cockpit (ErpApi, Paramètres › ERP) :
 *   - POST /products : les réglages du produit modèle du plan (TVA, stockage, position, conservation, étiquette…),
 *     puis le nom, la catégorie, le poids et le prix conseillé du plan, et ses « champs » (textes de la fiche…) ;
 *   - PATCH /shops/{s}/products/{id} {portion_price, sale_enabled: 1} dans chaque magasin du plan : le prix de vente
 *     TTC du magasin (la route crée la ligne du magasin qui manque). Jamais `max_portion_price` : il écrirait partout.
 * Tout est relu : GET /products/{id}, GET /shops/{s}/products/{id}.
 *
 *   php consultant/bin/creer_produit.php --plan=consultant/docs/produits/croutons-thym.json               essai à blanc
 *   php consultant/bin/creer_produit.php --plan=consultant/docs/produits/croutons-thym.json --appliquer   écrit, relit
 *   options : --racine=/var/www/…   --rapport=chemin.json
 *
 * Prudence : un produit est cherché par son nom (actifs et inactifs) ; trouvé, il n'est pas recréé ; deux du même nom :
 * rien n'est écrit pour lui. Un prix de magasin déjà juste n'est pas réécrit. Relancer ne refait que ce qui manque.
 *
 * Sortie : 0 tout bon ; 1 un refus ou une relecture différente ; 2 rien de lu (compte, plan, modèle).
 */

/** Les champs du produit modèle repris tels quels (les requis du contrat de POST /products, sauf ceux du plan). */
const CPR_REPRIS = ['id_brand', 'tax_val_perc', 'is_divisible', 'is_vegetarian', 'id_storage', 'id_positioning',
    'is_prepared_before_sales', 'quantity_per_label', 'shelf_life_minutes', 'label_size', 'storage_temperature',
    'shelf_life_category', 'is_piece_based', 'click_and_collect', 'office_delivery', 'webshop_active'];
/** Les champs du plan permis (`champs`), en plus. */
const CPR_PERMIS = ['is_vegetarian', 'webshop_active', 'click_and_collect', 'office_delivery', 'information_1', 'allergene',
    'information_2', 'id_storage', 'id_positioning', 'shelf_life_minutes', 'label_size', 'storage_temperature',
    'shelf_life_category', 'tax_val_perc'];

/** Un nom comparable : minuscules, sans accents, tout signe devenu espace. */
function cprNorm(string $s): string
{
    $s = mb_strtolower(trim($s));
    $s = strtr($s, ['à' => 'a', 'â' => 'a', 'ä' => 'a', 'ç' => 'c', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'î' => 'i',
        'ï' => 'i', 'ô' => 'o', 'ö' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'œ' => 'oe', 'æ' => 'ae']);
    return trim(preg_replace('/[^a-z0-9]+/u', ' ', $s) ?? $s);
}

/** Un prix « 1.90 » : texte à deux décimales, ou null. */
function cprPrix(mixed $p): ?string
{
    if (!is_string($p) && !is_int($p) && !is_float($p)) { return null; }
    $t = str_replace(',', '.', trim((string) $p));
    if (preg_match('/^\d{1,5}(\.\d{1,2})?$/', $t) !== 1 || (float) $t <= 0) { return null; }
    return number_format((float) $t, 2, '.', '');
}

/** Ce qui manque au plan, ou null. */
function cprPlanErreur(mixed $plan): ?string
{
    if (!is_array($plan)) { return 'pas un objet JSON'; }
    if (!is_int($plan['modele'] ?? null) || $plan['modele'] <= 0) { return '« modele » : le numéro du produit modèle'; }
    if (!is_int($plan['categorie'] ?? null) || $plan['categorie'] <= 0) { return '« categorie » : un numéro de catégorie'; }
    $m = $plan['magasins'] ?? null;
    if (!is_array($m) || $m === [] || array_filter($m, static fn ($x) => !is_int($x) || $x <= 0) !== []) { return '« magasins » : des numéros'; }
    foreach ((array) ($plan['champs'] ?? []) as $k => $v) {
        if (!in_array($k, CPR_PERMIS, true)) { return 'champ « ' . $k . ' » non permis'; }
        if (in_array($k, ['information_1', 'information_2', 'allergene'], true) && (!is_string($v) || mb_strlen($v) > 1000)) { return '« ' . $k . ' » : un texte de 1 000 signes au plus'; }
    }
    $p = $plan['produits'] ?? null;
    if (!is_array($p) || $p === []) { return '« produits » : au moins un'; }
    $noms = [];
    foreach ($p as $x) {
        if (!is_string($x['nom'] ?? null) || trim($x['nom']) === '' || mb_strlen($x['nom']) > 200) { return 'un produit sans nom'; }
        if (!is_int($x['poids'] ?? null) || $x['poids'] <= 0) { return '« ' . $x['nom'] . ' » : « poids » en grammes'; }
        if (cprPrix($x['prix'] ?? null) === null) { return '« ' . $x['nom'] . ' » : « prix » TTC, ex. "1.90"'; }
        $n = cprNorm($x['nom']);
        if (isset($noms[$n])) { return '« ' . $x['nom'] . ' » : deux fois dans le plan'; }
        $noms[$n] = true;
    }
    return null;
}

/** Une fiche de produit, quelle que soit l'enveloppe ({data:{…}}, [{…}], {…}). */
function cprFiche(mixed $r): ?array
{
    if (!is_array($r) || $r === []) { return null; }
    if (isset($r['data']) && is_array($r['data'])) { $r = $r['data']; }
    if (array_is_list($r)) { $r = $r[0] ?? null; }
    return is_array($r) && isset($r['id']) ? $r : null;
}

/** Une liste de produits, quelle que soit l'enveloppe. */
function cprListe(mixed $r): array
{
    if (!is_array($r)) { return []; }
    if (!array_is_list($r)) {
        foreach (['data', 'products', 'items', 'rows'] as $k) { if (is_array($r[$k] ?? null)) { return cprListe($r[$k]); } }
        return [];
    }
    return array_values(array_filter($r, static fn ($x) => is_array($x) && isset($x['id'])));
}

/** Le corps de POST /products : le modèle, puis le plan. */
function cprCorps(array $modele, array $plan, array $produit): array
{
    $c = [];
    foreach (CPR_REPRIS as $k) { if (array_key_exists($k, $modele)) { $c[$k] = $modele[$k]; } }
    foreach ($c as $k => $v) {
        if (is_string($v) && preg_match('/^-?\d+$/', $v) === 1 && !in_array($k, ['label_size', 'shelf_life_category'], true)) { $c[$k] = (int) $v; }
    }
    foreach ((array) ($plan['champs'] ?? []) as $k => $v) { $c[$k] = $v; }
    $c['name'] = trim($produit['nom']);
    $c['id_category'] = (int) $plan['categorie'];
    $c['single_weight'] = (int) $produit['poids'];
    $c['suggested_sale_price'] = cprPrix($produit['prix']);
    // Les colonnes que l'insertion de production veut voir (11/12/2026 : sans elles, HTTP 500 FAILED_INSERT_PRODUCT) :
    // reprises du modèle quand il les a, sinon vides. Jamais ses allergènes : ceux du produit se posent à part.
    foreach (['nutriscore' => '', 'expected_margin' => '0.00', 'min_coefficient' => null, 'production_planning_enabled' => 0,
        'preparation_lead_time_hours' => null, 'reheating_time_minutes' => null, 'reheating_temperature_celsius' => null,
        'sector_id' => null, 'id_package' => null, 'is_pdm' => 0] as $k => $def) {
        $c[$k] = array_key_exists($k, $modele) && $modele[$k] !== null ? $modele[$k] : $def;
    }
    $c['allergene'] = (string) ($plan['champs']['allergene'] ?? '');
    $c['id_brand'] ??= 1;   // la marque L'Atelier By, si le modèle ne la dit pas
    $c['is_active'] = 1;
    $c['id_recipe'] = null;
    return $c;
}

/** Les écarts entre ce qu'on a envoyé et la fiche relue (nom, catégorie, poids, prix, textes). */
function cprEcarts(array $corps, ?array $relu): array
{
    if ($relu === null) { return ['fiche illisible']; }
    $e = [];
    foreach (['name', 'information_1', 'information_2', 'allergene'] as $k) {
        if (array_key_exists($k, $corps) && trim((string) ($relu[$k] ?? '')) !== trim((string) $corps[$k])) { $e[] = $k; }
    }
    foreach (['id_category', 'single_weight'] as $k) { if ((int) ($relu[$k] ?? -1) !== (int) $corps[$k]) { $e[] = $k; } }
    if (abs((float) ($relu['suggested_sale_price'] ?? -1) - (float) $corps['suggested_sale_price']) > 0.001) { $e[] = 'suggested_sale_price'; }
    return $e;
}

/** Les champs textes du plan qu'un produit existant n'a pas encore (PATCH /products/{id}) : [champ => valeur]. */
function cprAMettreAJour(array $plan, ?array $lu): array
{
    $c = [];
    foreach ((array) ($plan['champs'] ?? []) as $k => $v) {
        if (!in_array($k, ['information_1', 'information_2', 'allergene'], true) || $lu === null) { continue; }
        if (trim((string) ($lu[$k] ?? '')) !== trim((string) $v)) { $c[$k] = $v; }
    }
    return $c;
}

/** Le prix de vente d'un magasin lu sur GET /shops/{s}/products/{id}, ou null. */
function cprPrixMagasin(mixed $r): ?float
{
    $f = cprFiche($r);
    if ($f === null) { return null; }
    $p = $f['portion_price'] ?? $f['price'] ?? null;
    return is_numeric($p) ? (float) $p : null;
}

if (defined('CPR_TEST')) { return; }

// --- Le passage -----------------------------------------------------------------------------------------------------
$racine = dirname(__DIR__, 2);
foreach (array_slice($argv, 1) as $a) { if (str_starts_with($a, '--racine=')) { $racine = rtrim(substr($a, 9), '/'); } }
require $racine . '/shared/src/Db.php';
require $racine . '/shared/src/endpoints.php';
require $racine . '/shared/src/erp_api.php';

set_time_limit(0);
$args = array_slice($argv, 1);
$opt = static function (string $k) use ($args): ?string {
    foreach ($args as $a) { if (str_starts_with($a, '--' . $k . '=')) { return substr($a, strlen($k) + 3); } }
    return null;
};
$appliquer = in_array('--appliquer', $args, true);
$planFichier = $opt('plan') ?? '';
$rapportFichier = $opt('rapport');
$dire = static function (string $m): void { fwrite(STDOUT, $m . "\n"); };

$plan = json_decode((string) @file_get_contents($planFichier), true);
$e = cprPlanErreur($plan);
if ($e !== null) { fwrite(STDERR, 'plan illisible (' . $planFichier . ') : ' . $e . "\n"); exit(2); }
if (!ErpApi::disponible()) {
    fwrite(STDERR, "compte admin de l'ERP non configuré (cockpit, Paramètres › ERP) : rien n'est lu ni écrit.\n");
    exit(2);
}
$dire(($appliquer ? 'ÉCRITURE' : 'ESSAI À BLANC (rien n\'est écrit)') . ' — plan ' . ($plan['version'] ?? '?') . ', '
    . count($plan['produits']) . ' produit(s), magasins ' . implode(', ', $plan['magasins']));
$rapport = ['mode' => $appliquer ? 'appliquer' : 'essai à blanc', 'debut' => date('c'), 'plan' => $planFichier, 'produits' => []];
$sortie = 0;
$finir = static function (int $code) use (&$rapport, $rapportFichier, $dire): never {
    $rapport['fin'] = date('c');
    $rapport['sortie'] = $code;
    if ($rapportFichier !== null) {
        @file_put_contents($rapportFichier, json_encode($rapport, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        @chmod($rapportFichier, 0600);
        $dire('Rapport : ' . $rapportFichier);
    }
    exit($code);
};

// 1. Le modèle, la catégorie, les magasins.
$modele = cprFiche(ErpApi::get('/products/' . $plan['modele']));
if ($modele === null) { fwrite(STDERR, 'produit modèle n° ' . $plan['modele'] . ' illisible : ' . (ErpApi::$lastError ?? 'réponse vide') . "\n"); $finir(2); }
$dire('Modèle : n° ' . $modele['id'] . ' « ' . ($modele['name'] ?? '?') . ' »');
$cats = cprListe(ErpApi::get('/product-categories'));
$cat = array_values(array_filter($cats, static fn ($c) => (int) $c['id'] === (int) $plan['categorie']))[0] ?? null;
if ($cat === null) { fwrite(STDERR, 'catégorie n° ' . $plan['categorie'] . ' introuvable dans TF Buddy' . "\n"); $finir(2); }
$dire('Catégorie : n° ' . $cat['id'] . ' « ' . ($cat['name'] ?? '?') . ' »');
$shops = [];
foreach (cprListe(ErpApi::get('/shops')) as $s) { $shops[(int) $s['id']] = (string) ($s['name'] ?? $s['id']); }
foreach ($plan['magasins'] as $s) { if (!isset($shops[$s])) { fwrite(STDERR, 'magasin n° ' . $s . ' inconnu de TF Buddy' . "\n"); $finir(2); } }

// 2. Les produits existants (actifs et inactifs), toutes les pages.
$tous = []; $vus = [];
for ($page = 1; $page <= 40; $page++) {
    $l = cprListe(ErpApi::get('/products?include=inactive&page=' . $page . '&per_page=500'));
    $neufs = 0;
    foreach ($l as $x) { if (!isset($vus[$x['id']])) { $vus[$x['id']] = true; $tous[] = $x; $neufs++; } }
    if ($neufs === 0 || count($l) < 500) { break; }
}
if ($tous === []) { fwrite(STDERR, 'catalogue des produits illisible : ' . (ErpApi::$lastError ?? 'réponse vide') . "\n"); $finir(2); }
$dire(count($tous) . ' produits lus dans TF Buddy');

// 3. Chaque produit du plan.
foreach ($plan['produits'] as $p) {
    $corps = cprCorps($modele, $plan, $p);
    $memes = array_values(array_filter($tous, static fn ($x) => cprNorm((string) ($x['name'] ?? '')) === cprNorm($p['nom'])));
    $r = ['nom' => $p['nom'], 'corps' => $corps];
    $dire('');
    $dire('« ' . $p['nom'] . ' » — ' . $p['poids'] . ' g, ' . $corps['suggested_sale_price'] . ' € TTC');
    if (count($memes) > 1) {
        $dire('  ! ' . count($memes) . ' produits portent déjà ce nom (n° ' . implode(', ', array_column($memes, 'id')) . ') : rien n\'est écrit');
        $sortie = 1; $rapport['produits'][] = $r + ['etat' => 'doublon']; continue;
    }
    $id = $memes !== [] ? (int) $memes[0]['id'] : 0;
    if ($id > 0) {
        $dire('  existe déjà : n° ' . $id . ' (pas recréé)');
        $lu = cprFiche(ErpApi::get('/products/' . $id));
        $maj = cprAMettreAJour($plan, $lu);
        if ($lu === null) { $dire('  ! fiche illisible : ' . (ErpApi::$lastError ?? 'réponse vide')); $sortie = 1; }
        elseif ($maj === []) { $dire('  fiche déjà à jour'); }
        elseif (!$appliquer) { $dire('  à mettre à jour (PATCH /products/' . $id . ') : ' . json_encode($maj, JSON_UNESCAPED_UNICODE)); }
        else {
            $w = ErpApi::ecrire('PATCH', '/products/' . $id, $maj);
            $reste = cprAMettreAJour($plan, cprFiche(ErpApi::get('/products/' . $id)));
            $ok = $w['erreur'] === null && $reste === [];
            $dire('  ' . implode(', ', array_keys($maj)) . ' : ' . ($ok ? 'mis à jour, relu' : '! ' . ($w['erreur'] ?? 'relu différent : ' . implode(', ', array_keys($reste)))));
            $r['mise_a_jour'] = ['corps' => $maj, 'ok' => $ok, 'erreur' => $w['erreur']];
            if (!$ok) { $sortie = 1; }
        }
    } else {
        $dire('  à créer (POST /products) : ' . json_encode($corps, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        if ($appliquer) {
            $w = ErpApi::ecrire('POST', '/products', $corps);
            $id = (int) ($w['corps']['inserted_id'] ?? $w['corps']['id'] ?? 0);
            if ($w['erreur'] !== null || $id <= 1) {
                $dire('  ! création refusée : ' . ($w['erreur'] ?? 'pas de numéro rendu') . ' — réponse : ' . substr((string) json_encode($w['corps'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 0, 1500));
                $sortie = 1; $rapport['produits'][] = $r + ['etat' => 'refus', 'reponse' => $w]; continue;
            }
            $ec = cprEcarts($corps, cprFiche(ErpApi::get('/products/' . $id)));
            $dire('  créé : n° ' . $id . ($ec === [] ? ', relu' : ' — ! relu différent : ' . implode(', ', $ec)));
            if ($ec !== []) { $sortie = 1; }
        }
    }
    $r['id'] = $id;
    // 4. Le prix de chaque magasin.
    foreach ($plan['magasins'] as $s) {
        $lu = $id > 0 ? cprPrixMagasin(ErpApi::get('/shops/' . $s . '/products/' . $id)) : null;
        if ($lu !== null && abs($lu - (float) $corps['suggested_sale_price']) < 0.001) {
            $dire('  ' . $shops[$s] . ' : ' . $corps['suggested_sale_price'] . ' € déjà en place'); continue;
        }
        if (!$appliquer || $id <= 0) { $dire('  ' . $shops[$s] . ' : prix à poser ' . $corps['suggested_sale_price'] . ' €'); continue; }
        $w = ErpApi::ecrire('PATCH', '/shops/' . $s . '/products/' . $id, ['portion_price' => $corps['suggested_sale_price'], 'sale_enabled' => 1]);
        $relu = cprPrixMagasin(ErpApi::get('/shops/' . $s . '/products/' . $id));
        $ok = $w['erreur'] === null && $relu !== null && abs($relu - (float) $corps['suggested_sale_price']) < 0.001;
        $dire('  ' . $shops[$s] . ' : ' . ($ok ? $corps['suggested_sale_price'] . ' €, relu' : '! ' . ($w['erreur'] ?? 'relu ' . json_encode($relu))));
        $r['magasins'][$s] = ['ok' => $ok, 'erreur' => $w['erreur'], 'relu' => $relu];
        if (!$ok) { $sortie = 1; }
    }
    $rapport['produits'][] = $r;
}
$dire('');
$dire($sortie === 0 ? ($appliquer ? 'Terminé.' : 'Essai terminé : rien n\'est écrit. ECRIRE pour créer.') : 'Terminé avec des points à voir (ci-dessus).');
$finir($sortie);
