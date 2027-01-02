#!/usr/bin/env php
<?php
declare(strict_types=1);
/**
 * Crée des promotions « achetez X, recevez Y » dans TF Buddy d'après un plan (22/12/2026, Sam : plateaux de fromage,
 * 1 pain tradition ou 1 baguette offert par 2 personnes, arrondi vers le haut, sans le pain noix & sésame), avec le
 * compte admin du cockpit (ErpApi, Paramètres › ERP). Le proxy des sessions cloud est refusé sur /admin/* : l'envoi
 * part donc du serveur.
 *   - GET  /admin/promotions/buy-x-get-y?search=… : une promotion du même nom existe-t-elle déjà ?
 *   - GET  /products/{id} : chaque produit du plan existe, sous le nom que le plan lui donne ;
 *   - POST /admin/promotions/buy-x-get-y : la promotion, puis GET /admin/promotions/buy-x-get-y/{id} pour la relire ;
 *   - PATCH /admin/promotions/buy-x-get-y/{id} : seulement avec --remplacer, pour une promotion du même nom qui diffère.
 *
 *   php consultant/bin/creer_promotion.php --plan=consultant/docs/promotions/plateau-fromage-pain.json              essai
 *   php consultant/bin/creer_promotion.php --plan=… --appliquer                    écrit ce qui manque, relit
 *   php consultant/bin/creer_promotion.php --plan=… --appliquer --magasin=2        essai réel sur un seul magasin
 *   options : --remplacer (réécrit une promotion du même nom qui diffère)  --racine=/var/www/…  --rapport=chemin.json
 *
 * Prudence : une promotion est cherchée par son nom ; trouvée et pareille, rien n'est écrit ; trouvée et différente, elle
 * n'est réécrite qu'avec --remplacer ; deux du même nom : rien n'est écrit. Un produit du plan introuvable, ou un produit
 * « exclus » présent dans une liste : rien n'est écrit du tout.
 *
 * Sortie : 0 tout bon ; 1 un refus, un doublon, une différence laissée ou une relecture différente ; 2 rien de lu.
 */

const CPM_CHAMPS = ['name', 'description', 'promotion_type', 'status', 'priority', 'is_exclusive', 'is_repeatable',
    'max_applications_per_transaction', 'shop_scope_type', 'shop_ids', 'activation_mode', 'valid_from', 'valid_to',
    'trigger', 'reward'];

/** Un nom comparable : minuscules, sans accents, tout signe devenu espace. */
function cpmNorm(string $s): string
{
    $s = mb_strtolower(trim($s));
    $s = strtr($s, ['à' => 'a', 'â' => 'a', 'ä' => 'a', 'ç' => 'c', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'î' => 'i',
        'ï' => 'i', 'ô' => 'o', 'ö' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'œ' => 'oe', 'æ' => 'ae']);
    return trim(preg_replace('/[^a-z0-9]+/u', ' ', $s) ?? $s);
}

/** Une liste de numéros de produits, qu'ils soient des entiers ou des objets {id_product|product_id|id}. */
function cpmIds(mixed $l): array
{
    $ids = [];
    foreach (is_array($l) ? $l : [] as $x) {
        $id = is_array($x) ? ($x['id_product'] ?? $x['product_id'] ?? $x['id'] ?? null) : $x;
        if (is_numeric($id) && (int) $id > 0) { $ids[] = (int) $id; }
    }
    sort($ids);
    return array_values(array_unique($ids));
}

/** Ce qui manque à une promotion du plan, ou null. */
function cpmPromotionErreur(mixed $p): ?string
{
    if (!is_array($p)) { return 'pas un objet'; }
    $n = $p['name'] ?? null;
    if (!is_string($n) || trim($n) === '' || mb_strlen($n) > 190) { return 'une promotion sans nom'; }
    $q = '« ' . $n . ' » : ';
    foreach (array_keys($p) as $k) { if (!in_array($k, CPM_CHAMPS, true)) { return $q . 'champ « ' . $k . ' » non permis'; } }
    if (($p['promotion_type'] ?? null) !== 'BUY_X_GET_Y') { return $q . 'promotion_type BUY_X_GET_Y'; }
    if (!in_array($p['status'] ?? null, ['DRAFT', 'ACTIVE', 'INACTIVE'], true)) { return $q . 'status DRAFT, ACTIVE ou INACTIVE'; }
    if (!is_int($p['priority'] ?? null) || $p['priority'] < 0) { return $q . 'priority, un entier'; }
    foreach (['is_exclusive', 'is_repeatable'] as $k) { if (!is_bool($p[$k] ?? null)) { return $q . $k . ', vrai ou faux'; } }
    $m = $p['max_applications_per_transaction'] ?? null;
    if ($m !== null && (!is_int($m) || $m < 1)) { return $q . 'max_applications_per_transaction, un entier ≥ 1 ou null'; }
    if (!in_array($p['shop_scope_type'] ?? null, ['ALL_SHOPS', 'SELECTED_SHOPS'], true)) { return $q . 'shop_scope_type'; }
    $s = $p['shop_ids'] ?? [];
    if (!is_array($s) || array_filter($s, static fn ($x) => !is_int($x) || $x <= 0) !== []) { return $q . 'shop_ids, des numéros'; }
    if ($p['shop_scope_type'] === 'SELECTED_SHOPS' && $s === []) { return $q . 'SELECTED_SHOPS demande des magasins'; }
    if (($p['activation_mode'] ?? 'AUTOMATIC') !== 'AUTOMATIC') { return $q . 'activation_mode AUTOMATIC'; }
    foreach (['trigger', 'reward'] as $cote) {
        $c = $p[$cote] ?? null;
        if (!is_array($c) || !is_int($c['quantity'] ?? null) || $c['quantity'] < 1) { return $q . $cote . '.quantity, un entier ≥ 1'; }
        if (cpmIds($c['product_ids'] ?? null) === [] || count(cpmIds($c['product_ids'])) !== count($c['product_ids'])) { return $q . $cote . '.product_ids, des numéros distincts'; }
    }
    $r = $p['reward'];
    if (($r['selection_strategy'] ?? null) !== 'CHEAPEST') { return $q . 'reward.selection_strategy CHEAPEST (seule valeur de l\'API)'; }
    if (($r['type'] ?? null) !== 'FREE' || ($r['value'] ?? null) !== null) { return $q . 'reward FREE, value null'; }
    if (array_intersect(cpmIds($p['trigger']['product_ids']), cpmIds($r['product_ids'])) !== []) { return $q . 'un produit à la fois acheté et offert'; }
    return null;
}

/** Ce qui manque au plan, ou null. */
function cpmPlanErreur(mixed $plan): ?string
{
    if (!is_array($plan)) { return 'pas un objet JSON'; }
    $noms = is_array($plan['produits'] ?? null) ? $plan['produits'] : null;
    if ($noms === null || $noms === []) { return '« produits » : le nom attendu de chaque numéro'; }
    $l = $plan['promotions'] ?? null;
    if (!is_array($l) || $l === []) { return '« promotions » : au moins une'; }
    $vus = [];
    foreach ($l as $p) {
        $e = cpmPromotionErreur($p);
        if ($e !== null) { return $e; }
        $n = cpmNorm($p['name']);
        if (isset($vus[$n])) { return '« ' . $p['name'] . ' » : deux fois dans le plan'; }
        $vus[$n] = true;
        foreach (array_merge(cpmIds($p['trigger']['product_ids']), cpmIds($p['reward']['product_ids'])) as $id) {
            if (!isset($noms[(string) $id])) { return '« ' . $p['name'] . ' » : le produit ' . $id . ' n\'a pas de nom dans « produits »'; }
            if (isset(($plan['exclus'] ?? [])[(string) $id])) { return '« ' . $p['name'] . ' » : le produit ' . $id . ' est exclu par le plan'; }
        }
    }
    return null;
}

/** Le corps envoyé : la promotion du plan, ramenée à un seul magasin si on en donne un. */
function cpmCorps(array $p, ?int $magasin): array
{
    $c = array_intersect_key($p, array_flip(CPM_CHAMPS));
    $c['shop_ids'] ??= [];
    if ($magasin !== null) { $c['shop_scope_type'] = 'SELECTED_SHOPS'; $c['shop_ids'] = [$magasin]; }
    if ($c['shop_scope_type'] === 'ALL_SHOPS') { $c['shop_ids'] = []; }
    return $c;
}

/** Une fiche de promotion, quelle que soit l'enveloppe ({data:{…}}, {promotion:{…}}, [{…}], {…}). */
function cpmFiche(mixed $r): ?array
{
    if (!is_array($r) || $r === []) { return null; }
    foreach (['data', 'promotion'] as $k) { if (isset($r[$k]) && is_array($r[$k])) { return cpmFiche($r[$k]); } }
    if (array_is_list($r)) { $r = $r[0] ?? null; }
    return is_array($r) && (isset($r['id']) || isset($r['id_promotion'])) ? $r : null;
}

/** Une liste de promotions, quelle que soit l'enveloppe. */
function cpmListe(mixed $r): array
{
    if (!is_array($r)) { return []; }
    if (!array_is_list($r)) {
        foreach (['data', 'promotions', 'items', 'rows'] as $k) { if (is_array($r[$k] ?? null)) { return cpmListe($r[$k]); } }
        return [];
    }
    return array_values(array_filter($r, static fn ($x) => is_array($x) && (isset($x['id']) || isset($x['id_promotion']))));
}

function cpmId(array $f): int { return (int) ($f['id'] ?? $f['id_promotion'] ?? 0); }

/** Le numéro rendu par POST, quelle que soit l'enveloppe. */
function cpmIdCree(mixed $corps): int
{
    if (!is_array($corps)) { return 0; }
    foreach (['inserted_id', 'id', 'id_promotion'] as $k) { if (is_numeric($corps[$k] ?? null)) { return (int) $corps[$k]; } }
    $f = cpmFiche($corps);
    return $f !== null ? cpmId($f) : 0;
}

/** Les écarts entre le corps voulu et la promotion lue : la liste des champs qui diffèrent. */
function cpmEcarts(array $c, ?array $lu): array
{
    if ($lu === null) { return ['fiche illisible']; }
    $e = [];
    if (cpmNorm((string) ($lu['name'] ?? '')) !== cpmNorm($c['name'])) { $e[] = 'name'; }
    foreach (['promotion_type', 'status', 'shop_scope_type'] as $k) { if (strtoupper((string) ($lu[$k] ?? '')) !== $c[$k]) { $e[] = $k; } }
    if ((int) ($lu['priority'] ?? -1) !== $c['priority']) { $e[] = 'priority'; }
    foreach (['is_exclusive', 'is_repeatable'] as $k) { if ((bool) ($lu[$k] ?? null) !== $c[$k] || !array_key_exists($k, $lu)) { $e[] = $k; } }
    $m = $lu['max_applications_per_transaction'] ?? null;
    if (($m === null ? null : (int) $m) !== $c['max_applications_per_transaction']) { $e[] = 'max_applications_per_transaction'; }
    if ($c['shop_scope_type'] === 'SELECTED_SHOPS') {
        $s = cpmIds($lu['shop_ids'] ?? $lu['shops'] ?? []);
        $w = $c['shop_ids']; sort($w);
        if ($s !== $w) { $e[] = 'shop_ids'; }
    }
    foreach (['trigger', 'reward'] as $cote) {
        $l = is_array($lu[$cote] ?? null) ? $lu[$cote] : [];
        if ((int) ($l['quantity'] ?? -1) !== $c[$cote]['quantity']) { $e[] = $cote . '.quantity'; }
        if (cpmIds($l['product_ids'] ?? $l['products'] ?? []) !== cpmIds($c[$cote]['product_ids'])) { $e[] = $cote . '.product_ids'; }
    }
    if (strtoupper((string) ($lu['reward']['type'] ?? '')) !== $c['reward']['type']) { $e[] = 'reward.type'; }
    return $e;
}

if (defined('CPM_TEST')) { return; }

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
$remplacer = in_array('--remplacer', $args, true);
$planFichier = $opt('plan') ?? '';
$rapportFichier = $opt('rapport');
$magasinOpt = $opt('magasin');
$magasin = ($magasinOpt !== null && $magasinOpt !== '') ? (ctype_digit($magasinOpt) && (int) $magasinOpt > 0 ? (int) $magasinOpt : -1) : null;
$dire = static function (string $m): void { fwrite(STDOUT, $m . "\n"); };

if ($magasin === -1) { fwrite(STDERR, "--magasin : un numéro de magasin\n"); exit(2); }
$plan = json_decode((string) @file_get_contents($planFichier), true);
$e = cpmPlanErreur($plan);
if ($e !== null) { fwrite(STDERR, 'plan illisible (' . $planFichier . ') : ' . $e . "\n"); exit(2); }
if (!ErpApi::disponible()) {
    fwrite(STDERR, "compte admin de l'ERP non configuré (cockpit, Paramètres › ERP) : rien n'est lu ni écrit.\n");
    exit(2);
}
$dire(($appliquer ? 'ÉCRITURE' : 'ESSAI À BLANC (rien n\'est écrit)') . ' — plan ' . ($plan['version'] ?? '?') . ', '
    . count($plan['promotions']) . ' promotion(s), ' . ($magasin !== null ? 'magasin ' . $magasin . ' seulement' : 'portée du plan')
    . ($remplacer ? ', REMPLACER' : ''));
$rapport = ['mode' => $appliquer ? 'appliquer' : 'essai à blanc', 'debut' => date('c'), 'plan' => $planFichier,
    'magasin' => $magasin, 'promotions' => []];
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

// 1. Les magasins, les produits.
if ($magasin !== null) {
    $shops = [];
    foreach (cpmListe(ErpApi::get('/shops')) as $s) { $shops[cpmId($s)] = true; }
    if (!isset($shops[$magasin])) { fwrite(STDERR, 'magasin n° ' . $magasin . ' inconnu de TF Buddy' . "\n"); $finir(2); }
}
foreach ($plan['produits'] as $id => $nom) {
    $f = cpmFiche(ErpApi::get('/products/' . $id));
    $lu = $f !== null ? (string) ($f['name'] ?? $f['base_name'] ?? '') : null;
    if ($lu === null) { fwrite(STDERR, 'produit n° ' . $id . ' illisible : ' . (ErpApi::$lastError ?? 'réponse vide') . "\n"); $finir(2); }
    if (cpmNorm($lu) !== cpmNorm((string) $nom) && cpmNorm((string) ($f['base_name'] ?? '')) !== cpmNorm((string) $nom)) {
        fwrite(STDERR, 'produit n° ' . $id . ' : TF Buddy le nomme « ' . $lu . ' », le plan « ' . $nom . ' » ; rien n\'est écrit' . "\n"); $finir(2);
    }
    $dire('Produit n° ' . $id . ' « ' . $lu . ' » : lu');
}

// 2. Chaque promotion.
foreach ($plan['promotions'] as $p) {
    $corps = cpmCorps($p, $magasin);
    $r = ['nom' => $p['name'], 'corps' => $corps];
    $dire('');
    $dire('« ' . $p['name'] . ' » — ' . $corps['trigger']['quantity'] . ' acheté(s) → ' . $corps['reward']['quantity'] . ' offert(s)'
        . ($corps['is_repeatable'] ? ', répétable' : '') . ', ' . ($corps['max_applications_per_transaction'] ?? 'sans limite') . ' fois au plus, priorité ' . $corps['priority']);
    ErpApi::$lastError = null;   // get() ne l'efface pas après un succès : une erreur d'avant ne doit pas compter ici
    $trouvees = cpmListe(ErpApi::get('/admin/promotions/buy-x-get-y?promotion_type=BUY_X_GET_Y&limit=100&search=' . rawurlencode($p['name'])));
    if ($trouvees === [] && ErpApi::$lastError !== null) {
        $dire('  ! liste des promotions illisible : ' . ErpApi::$lastError); $sortie = 1;
        $rapport['promotions'][] = $r + ['etat' => 'liste illisible']; continue;
    }
    $memes = array_values(array_filter($trouvees, static fn ($x) => cpmNorm((string) ($x['name'] ?? '')) === cpmNorm($p['name'])));
    if (count($memes) > 1) {
        $dire('  ! ' . count($memes) . ' promotions portent déjà ce nom (n° ' . implode(', ', array_map('cpmId', $memes)) . ') : rien n\'est écrit');
        $sortie = 1; $rapport['promotions'][] = $r + ['etat' => 'doublon']; continue;
    }
    if ($memes !== []) {
        $id = cpmId($memes[0]);
        $ec = cpmEcarts($corps, cpmFiche(ErpApi::get('/admin/promotions/buy-x-get-y/' . $id)));
        $r['id'] = $id;
        if ($ec === []) { $dire('  existe déjà, pareille : n° ' . $id); $rapport['promotions'][] = $r + ['etat' => 'en place']; continue; }
        $dire('  existe déjà : n° ' . $id . ', diffère sur ' . implode(', ', $ec));
        if (!$remplacer) { $dire('  laissée telle quelle (REMPLACER pour la réécrire)'); $sortie = 1; $rapport['promotions'][] = $r + ['etat' => 'différente', 'ecarts' => $ec]; continue; }
        if (!$appliquer) { $dire('  à réécrire (PATCH /admin/promotions/buy-x-get-y/' . $id . ')'); $rapport['promotions'][] = $r + ['etat' => 'à réécrire', 'ecarts' => $ec]; continue; }
        $w = ErpApi::ecrire('PATCH', '/admin/promotions/buy-x-get-y/' . $id, $corps);
        $ec2 = $w['erreur'] === null ? cpmEcarts($corps, cpmFiche(ErpApi::get('/admin/promotions/buy-x-get-y/' . $id))) : ['refus'];
        $dire('  ' . ($ec2 === [] ? 'réécrite, relue' : '! ' . ($w['erreur'] ?? 'relue différente : ' . implode(', ', $ec2))));
        if ($ec2 !== []) { $sortie = 1; }
        $rapport['promotions'][] = $r + ['etat' => $ec2 === [] ? 'réécrite' : 'refus', 'reponse' => $w]; continue;
    }
    $dire('  à créer (POST /admin/promotions/buy-x-get-y) : ' . json_encode($corps, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    if (!$appliquer) { $rapport['promotions'][] = $r + ['etat' => 'à créer']; continue; }
    $w = ErpApi::ecrire('POST', '/admin/promotions/buy-x-get-y', $corps);
    $id = cpmIdCree($w['corps']);
    if ($w['erreur'] !== null || $id <= 0) {
        $dire('  ! création refusée : ' . ($w['erreur'] ?? 'pas de numéro rendu') . ' — réponse : ' . substr((string) json_encode($w['corps'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 0, 1500));
        $sortie = 1; $rapport['promotions'][] = $r + ['etat' => 'refus', 'reponse' => $w]; continue;
    }
    $ec = cpmEcarts($corps, cpmFiche(ErpApi::get('/admin/promotions/buy-x-get-y/' . $id)));
    $dire('  créée : n° ' . $id . ($ec === [] ? ', relue' : ' — ! relue différente : ' . implode(', ', $ec)));
    if ($ec !== []) { $sortie = 1; }
    $rapport['promotions'][] = $r + ['id' => $id, 'etat' => $ec === [] ? 'créée' : 'créée, relue différente', 'ecarts' => $ec];
}
$dire('');
$dire($sortie === 0 ? ($appliquer ? 'Terminé.' : 'Essai terminé : rien n\'est écrit. ECRIRE pour créer.') : 'Terminé avec des points à voir (ci-dessus).');
$finir($sortie);
