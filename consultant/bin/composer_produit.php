#!/usr/bin/env php
<?php
declare(strict_types=1);
/**
 * Compose un produit existant de TF Buddy d'après un plan (23/12/2026, Sam : les recettes et les allergènes des
 * « Zakouskis », n° 6700300, d'après la fiche « Ingrédients & allergènes »), avec le compte admin du cockpit :
 *   1. PATCH /products/{id} {allergene} : le texte des allergènes et des traces, lu en entier par la tablette ;
 *   2. POST /materials : une matière à la pièce par composant, avec ses propres allergènes (une matière du même nom est
 *      reprise ; il lui est seulement ajouté les allergènes qui manquent, jamais retiré) ;
 *   3. POST /recipes {id_product} : la recette du produit, tant de pièces de chaque composant. TF Buddy en tire les
 *      ingrédients (les intitulés) et les allergènes du webshop et des étiquettes.
 * Tout est relu : GET /products/{id}, GET /materials/{id}, GET /shops/{s}/recipes/{r}/cost.
 *
 *   php consultant/bin/composer_produit.php --plan=consultant/docs/compositions/zakouskis.json               essai à blanc
 *   php consultant/bin/composer_produit.php --plan=… --pieces64=… --appliquer                                écrit, relit
 *   options : --pieces64=…  en base64 : « 4 » (pièces de chaque composant) ou « champignons:4, saumon:2… » (tous)
 *             --racine=/var/www/…   --rapport=chemin.json
 *
 * Sans pièces, seul le texte des allergènes s'écrit : la quantité n'est jamais devinée. Aucun prix n'est posé (le dépôt
 * et les journaux sont publics) : le coût de la recette reste incomplet tant que les matières n'ont pas de prix.
 * Une recette déjà rattachée au produit n'est jamais remplacée. Relancer ne refait que ce qui manque.
 * Les codes d'allergènes sont ceux de GET /allergens (cereals_gluten, milk, eggs, fish…).
 *
 * Sortie : 0 tout bon ; 1 les pièces manquent, un refus, un doublon ou une relecture différente ; 2 rien de lu.
 */

const CPO_PIECE = 5;   // id_unit de la pièce dans TF Buddy (3 = g, 4 = ml)

/** Un nom comparable : minuscules, sans accents, tout signe devenu espace. */
function cpoNorm(string $s): string
{
    $s = strtr(mb_strtolower(trim($s)), ['à' => 'a', 'â' => 'a', 'ä' => 'a', 'ç' => 'c', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
        'î' => 'i', 'ï' => 'i', 'ô' => 'o', 'ö' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'œ' => 'oe', 'æ' => 'ae']);
    return trim(preg_replace('/[^a-z0-9]+/u', ' ', $s) ?? $s);
}

/** Les objets d'une liste, quelle que soit l'enveloppe ({data:[…]}, [...], ou un objet indexé par numéro). */
function cpoListe(mixed $r): array
{
    if (!is_array($r)) { return []; }
    foreach (['data', 'materials', 'allergens', 'items'] as $k) { if (is_array($r[$k] ?? null)) { return cpoListe($r[$k]); } }
    return array_values(array_filter($r, static fn ($x) => is_array($x) && is_numeric($x['id'] ?? null)));
}

/** Une fiche, quelle que soit l'enveloppe. */
function cpoFiche(mixed $r): ?array
{
    if (is_array($r) && is_array($r['data'] ?? null)) { $r = $r['data']; }
    if (is_array($r) && $r !== [] && array_is_list($r)) { $r = $r[0]; }
    return is_array($r) && is_numeric($r['id'] ?? null) ? $r : null;
}

/** Ce qui manque au plan, ou null. */
function cpoPlanErreur(mixed $plan): ?string
{
    if (!is_array($plan)) { return 'pas un objet JSON'; }
    $p = $plan['produit'] ?? null;
    if (!is_array($p) || !is_int($p['id'] ?? null) || trim((string) ($p['nom'] ?? '')) === '') { return '« produit » : id et nom'; }
    if (!is_string($plan['allergene'] ?? null) || trim($plan['allergene']) === '') { return '« allergene » : le texte du produit'; }
    if (!is_int($plan['magasin_relecture'] ?? null)) { return '« magasin_relecture » : un numéro de magasin'; }
    $m = $plan['matiere'] ?? null;
    if (!is_array($m) || !is_int($m['id_category'] ?? null) || !in_array($m['source_type'] ?? null, ['CENTRAL', 'OPEN'], true) || !is_numeric($m['tva'] ?? null)) {
        return '« matiere » : id_category, source_type et tva';
    }
    $cs = $plan['composants'] ?? null;
    if (!is_array($cs) || $cs === []) { return '« composants » : au moins un'; }
    $cles = []; $noms = [];
    foreach ($cs as $c) {
        $cle = $c['cle'] ?? null;
        if (!is_string($cle) || preg_match('/^[a-z0-9]{1,20}$/', $cle) !== 1 || isset($cles[$cle])) { return 'composant sans clé, ou clé en double'; }
        $nom = cpoNorm((string) ($c['nom'] ?? ''));
        if ($nom === '' || mb_strlen($c['nom']) > 255 || isset($noms[$nom])) { return '« ' . $cle . ' » : nom absent ou en double'; }
        if (!is_array($c['allergenes'] ?? null)) { return '« ' . $cle . ' » : « allergenes » est une liste de codes (vide s\'il n\'y en a pas)'; }
        foreach ($c['allergenes'] as $a) { if (!is_string($a) || trim($a) === '') { return '« ' . $cle . ' » : allergène illisible'; } }
        $cles[$cle] = true; $noms[$nom] = true;
    }
    return null;
}

/** Les pièces données : [clé => nombre] pour tous les composants, [] si rien n'est donné, null si c'est illisible. */
function cpoPieces(string $b64, array $cles): ?array
{
    if ($b64 === '') { return []; }
    $t = base64_decode($b64, true);
    if (!is_string($t)) { return null; }
    $t = trim($t);
    if ($t === '') { return []; }
    if (preg_match('/^[1-9]\d{0,2}$/', $t) === 1) { return array_fill_keys($cles, (int) $t); }
    $o = [];
    foreach (preg_split('/[,;\s]+/', $t, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $x) {
        if (preg_match('/^([a-z0-9]{1,20}):([1-9]\d{0,2})$/', $x, $m) !== 1 || !in_array($m[1], $cles, true) || isset($o[$m[1]])) { return null; }
        $o[$m[1]] = (int) $m[2];
    }
    return array_diff($cles, array_keys($o)) === [] ? $o : null;
}

/** Les allergènes d'une fiche de matière : les numéros, triés ; null si la fiche ne les dit pas. */
function cpoAllergenes(?array $fiche): ?array
{
    if ($fiche === null || !is_array($fiche['allergens'] ?? null)) { return null; }
    $ids = [];
    foreach ($fiche['allergens'] as $a) {
        $id = is_array($a) ? ($a['id_allergen'] ?? $a['allergen_id'] ?? $a['id'] ?? null) : $a;
        if (!is_numeric($id)) { return null; }   // une forme inconnue : la liste serait remplacée à l'aveugle
        $ids[] = (int) $id;
    }
    $ids = array_values(array_unique($ids));
    sort($ids);
    return $ids;
}

/** Les pièces de chaque matière dans un coût lu, [numéro => quantité] ; null s'il est illisible ou porte une sous-recette. */
function cpoLignes(mixed $cout): ?array
{
    if (!is_array($cout) || !is_array($cout['elements'] ?? null)) { return null; }
    $l = [];
    foreach ($cout['elements'] as $e) {
        if (!is_numeric($e['material_id'] ?? null)) { return null; }
        $l[(int) $e['material_id']] = ($l[(int) $e['material_id']] ?? 0.0) + (float) ($e['recipe_quantity'] ?? 0);
    }
    ksort($l);
    return $l;
}

/**
 * Le passage. $get(chemin) rend la réponse lue ; $ecrire(méthode, chemin, corps) rend {corps, erreur} ; $dire(texte).
 * Rend le code de sortie.
 */
function cpoPasser(array $plan, array $pieces, bool $appliquer, callable $get, callable $ecrire, callable $dire): int
{
    $sortie = 0;
    $pb = static function (string $m) use (&$sortie, $dire): void { $sortie = 1; $dire('  ! ' . $m); };
    $idP = $plan['produit']['id'];
    $produit = cpoFiche($get('/products/' . $idP));
    if ($produit === null) { $dire('produit n° ' . $idP . ' illisible'); return 2; }
    if (cpoNorm((string) ($produit['name'] ?? '')) !== cpoNorm($plan['produit']['nom'])) {
        $dire('produit n° ' . $idP . ' : il s\'appelle « ' . ($produit['name'] ?? '?') . ' », le plan attend « ' . $plan['produit']['nom'] . ' »'); return 2;
    }
    $codes = [];
    foreach (cpoListe($get('/allergens')) as $a) { if (is_string($a['code'] ?? null)) { $codes[$a['code']] = (int) $a['id']; } }
    $inconnus = array_diff(array_unique(array_merge(...array_column($plan['composants'], 'allergenes'))), array_keys($codes));
    if ($inconnus !== []) { $dire('allergènes inconnus de TF Buddy : ' . implode(', ', $inconnus)); return 2; }
    $matieres = cpoListe($get('/materials'));
    if ($matieres === []) { $dire('liste des matières illisible'); return 2; }

    // 1. Le texte des allergènes, d'abord : il ne dépend de rien d'autre.
    $dire('Produit n° ' . $idP . ' « ' . $produit['name'] . ' »');
    $texte = trim($plan['allergene']);
    if (trim((string) ($produit['allergene'] ?? '')) === $texte) { $dire('  allergènes (texte) : déjà en place'); }
    elseif (!$appliquer) { $dire('  allergènes (texte) à écrire : ' . $texte . "\n" . '    aujourd\'hui : ' . (trim((string) ($produit['allergene'] ?? '')) ?: 'vide')); }
    else {
        $w = $ecrire('PATCH', '/products/' . $idP, ['allergene' => $texte]);
        $relu = trim((string) (cpoFiche($get('/products/' . $idP))['allergene'] ?? ''));
        if ($w['erreur'] === null && $relu === $texte) { $dire('  allergènes (texte) : écrit, relu'); }
        else { $pb('allergènes (texte) : ' . ($w['erreur'] ?? 'relu différent')); }
    }

    // 2. Les matières : tout est vérifié avant d'en écrire une.
    $parNom = [];
    foreach ($matieres as $m) { $parNom[cpoNorm((string) ($m['name'] ?? ''))][(int) $m['id']] = true; }
    $faire = []; $bloque = false;
    foreach ($plan['composants'] as $c) {
        $veut = array_values(array_unique(array_map(static fn ($k) => $codes[$k], $c['allergenes'])));
        sort($veut);
        $ids = array_keys($parNom[cpoNorm($c['nom'])] ?? []);
        $dit = '  « ' . $c['nom'] . ' » (' . implode(', ', $c['allergenes']) . ')';
        if (count($ids) > 1) { $pb('« ' . $c['nom'] . ' » : plusieurs matières de ce nom (n° ' . implode(', ', $ids) . ')'); $bloque = true; continue; }
        if ($ids === []) { $faire[$c['cle']] = ['id' => 0, 'veut' => $veut, 'nom' => $c['nom']]; $dire($dit . ' : à créer, à la pièce'); continue; }
        $f = cpoFiche($get('/materials/' . $ids[0]));
        $a = cpoAllergenes($f);
        if ($a === null || (int) ($f['id_unit'] ?? 0) !== CPO_PIECE) { $pb('« ' . $c['nom'] . ' » : matière n° ' . $ids[0] . ' illisible, ou pas comptée à la pièce'); $bloque = true; continue; }
        $faire[$c['cle']] = ['id' => $ids[0], 'veut' => $veut, 'nom' => $c['nom'], 'a' => $a];
        $dire($dit . ' : matière n° ' . $ids[0] . (array_diff($veut, $a) === [] ? ', allergènes en place' : ', allergènes à compléter'));
    }
    if ($bloque) { $dire('  recette : rien n\'est écrit tant que ces matières ne sont pas tranchées'); return 1; }

    // Les allergènes d'une matière déjà là se complètent même sans les pièces.
    foreach ($faire as $cle => $x) {
        if ($x['id'] === 0 || array_diff($x['veut'], $x['a']) === [] || !$appliquer) { continue; }
        $tous = array_values(array_unique(array_merge($x['a'], $x['veut'])));
        sort($tous);
        $w = $ecrire('PATCH', '/materials/' . $x['id'], ['allergens' => $tous]);
        if ($w['erreur'] !== null || cpoAllergenes(cpoFiche($get('/materials/' . $x['id']))) !== $tous) { $pb('« ' . $x['nom'] . ' » : ' . ($w['erreur'] ?? 'allergènes relus différents')); }
    }

    // 3. La recette. Jamais par-dessus une autre.
    $s = $plan['magasin_relecture'];
    $idR = (int) ($produit['id_recipe'] ?? 0);
    if ($idR > 0) {
        $lu = cpoLignes($get('/shops/' . $s . '/recipes/' . $idR . '/cost'));
        $attendu = array_column($faire, 'id'); sort($attendu);
        $memes = $lu !== null && !in_array(0, $attendu, true) && array_keys($lu) === $attendu;
        if ($memes && $pieces !== []) { foreach ($faire as $cle => $x) { $memes = $memes && abs($lu[$x['id']] - $pieces[$cle]) < 0.001; } }
        if ($memes) { $dire('  recette n° ' . $idR . ' : déjà en place'); }
        else { $pb('le produit a déjà la recette n° ' . $idR . ', différente du plan : elle n\'est pas remplacée'); }
        return $sortie;
    }
    if ($pieces === []) { $pb('recette : dire combien de pièces de chaque composant (champ « pieces ») ; ni matière ni recette créée'); return $sortie; }
    $dire('  recette : ' . implode(', ', array_map(static fn ($cle) => $pieces[$cle] . ' × ' . $faire[$cle]['nom'], array_keys($faire))));
    if (!$appliquer || $sortie !== 0) { return $sortie; }

    foreach ($faire as $cle => $x) {
        if ($x['id'] > 0) { continue; }
        $w = $ecrire('POST', '/materials', ['name' => $x['nom'], 'id_category' => $plan['matiere']['id_category'], 'id_unit' => CPO_PIECE,
            'source_type' => $plan['matiere']['source_type'], 'material_type' => 'RAW', 'allergens' => $x['veut'],
            'vat_rates' => [['country_code' => 'BE', 'vat_rate' => $plan['matiere']['tva']]]]);
        $id = (int) ($w['corps']['inserted_id'] ?? 0);
        if ($w['erreur'] !== null || $id <= 0) { $pb('« ' . $x['nom'] . ' » : création refusée, ' . ($w['erreur'] ?? 'pas de numéro rendu')); return 1; }
        if (cpoAllergenes(cpoFiche($get('/materials/' . $id))) !== $x['veut']) { $pb('« ' . $x['nom'] . ' » : n° ' . $id . ', allergènes relus différents'); return 1; }
        $faire[$cle]['id'] = $id;
        $dire('  « ' . $x['nom'] . ' » : créée, n° ' . $id . ', allergènes relus');
    }
    $lignes = []; $attendu = [];
    foreach ($faire as $cle => $x) { $lignes[] = ['id' => $x['id'], 'quantity' => $pieces[$cle]]; $attendu[$x['id']] = (float) $pieces[$cle]; }
    ksort($attendu);
    $w = $ecrire('POST', '/recipes', ['id_brand' => (int) ($produit['id_brand'] ?? 1), 'id_product' => $idP, 'name' => $plan['produit']['nom'],
        'materials' => $lignes, 'subrecipes' => [], 'preparation_types' => [], 'preparation_steps' => []]);
    if ($w['erreur'] !== null) { $pb('recette refusée : ' . $w['erreur']); return 1; }
    $idR = (int) (cpoFiche($get('/products/' . $idP))['id_recipe'] ?? 0);
    if ($idR <= 0) { $pb('recette créée (n° ' . ($w['corps']['inserted_id'] ?? '?') . ') mais pas rattachée au produit à la relecture'); return 1; }
    if (cpoLignes($get('/shops/' . $s . '/recipes/' . $idR . '/cost')) !== $attendu) { $pb('recette n° ' . $idR . ' : lignes relues différentes'); return 1; }
    $dire('  recette n° ' . $idR . ' : créée, rattachée, relue');
    return $sortie;
}

if (defined('CPO_TEST')) { return; }

// --- Le passage -----------------------------------------------------------------------------------------------------
$racine = dirname(__DIR__, 2);
$args = array_slice($argv, 1);
$opt = static function (string $k) use ($args): ?string {
    foreach ($args as $a) { if (str_starts_with($a, '--' . $k . '=')) { return substr($a, strlen($k) + 3); } }
    return null;
};
$racine = rtrim($opt('racine') ?? $racine, '/');
require $racine . '/shared/src/Db.php';
require $racine . '/shared/src/endpoints.php';
require $racine . '/shared/src/erp_api.php';
set_time_limit(0);

$plan = json_decode((string) @file_get_contents($opt('plan') ?? ''), true);
$e = cpoPlanErreur($plan);
if ($e !== null) { fwrite(STDERR, 'plan illisible (' . ($opt('plan') ?? 'aucun') . ') : ' . $e . "\n"); exit(2); }
$pieces = cpoPieces($opt('pieces64') ?? '', array_column($plan['composants'], 'cle'));
if ($pieces === null) { fwrite(STDERR, 'pièces illisibles : un nombre, ou « clé:nombre » pour chacun de ' . implode(', ', array_column($plan['composants'], 'cle')) . "\n"); exit(2); }
if (!ErpApi::disponible()) { fwrite(STDERR, "compte admin de l'ERP non configuré (cockpit, Paramètres › ERP) : rien n'est lu ni écrit.\n"); exit(2); }

$appliquer = in_array('--appliquer', $args, true);
$rapport = ['mode' => $appliquer ? 'appliquer' : 'essai à blanc', 'debut' => date('c'), 'pieces' => $pieces, 'ecritures' => [], 'sortie_texte' => []];
$dire = static function (string $m) use (&$rapport): void { $rapport['sortie_texte'][] = $m; fwrite(STDOUT, $m . "\n"); };
$dire(($appliquer ? 'ÉCRITURE' : 'ESSAI À BLANC (rien n\'est écrit)') . ' — plan ' . ($plan['version'] ?? '?'));
$code = cpoPasser($plan, $pieces, $appliquer, static fn (string $c) => ErpApi::get($c),
    static function (string $m, string $c, array $corps) use (&$rapport): array {
        $w = ErpApi::ecrire($m, $c, $corps);
        $rapport['ecritures'][] = ['methode' => $m, 'chemin' => $c, 'corps' => $corps, 'reponse' => $w];
        return $w;
    }, $dire);
if ($code === 2 && ErpApi::$lastError !== null) { $dire('  ' . ErpApi::$lastError); }
$dire($code === 0 ? ($appliquer ? 'Terminé.' : 'Essai terminé : rien n\'est écrit.') : 'Terminé avec des points à voir (ci-dessus).');
if ($opt('rapport') !== null) {
    @file_put_contents($opt('rapport'), json_encode($rapport + ['sortie' => $code], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    @chmod($opt('rapport'), 0600);
}
exit($code);
