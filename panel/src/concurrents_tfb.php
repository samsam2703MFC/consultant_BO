<?php
declare(strict_types=1);

require_once __DIR__ . '/tfb_appel.php';   // la famille d'appel à TF Buddy (03/12/2026)

/**
 * Vendre › Concurrence › « Gérer les concurrents » (04/12/2026, reprise de l'audit E, gênants 5 et 6 ; Sam : « fais tout »).
 *
 * La page Concurrence (dashboard.js `rendConcurrence`, servie par consultant/src/benchmark.php : `/benchmarks/magasin`,
 * `/benchmarks/releve`) pose un relevé terrain dans le module Benchmark de TF Buddy, mais ne permettait ni de corriger un
 * prix relevé par erreur, ni de modifier, désactiver ou supprimer un concurrent. C'est complété là, dans un tiroir de la
 * même page (concurrents.js), repris des pages du panel TF Buddy (`views/benchmark/competitor/overview.twig`,
 * `observation/items.twig` ; `CompetitorRepository`, `ObservationRepository`, `ObservationItemRepository`) :
 *
 *   GET  /dashboard/concurrents?shop=                     les concurrents du magasin et leurs relevés (observations)
 *   GET  /dashboard/concurrents/observation?shop=&id=     les prix d'un relevé
 *   POST /dashboard/concurrents/concurrent {shop, id, nom, type, ville, distance, actif, notes}
 *                                                        → PATCH /shops/{s}/benchmarks/competitors/{id}
 *   POST /dashboard/concurrents/element {shop, observation, id, nom, prix, promo}
 *                                                        → PATCH /shops/{s}/benchmarks/observations/{o}/items/{i}
 *   POST /dashboard/concurrents/supprimer {shop, quoi: concurrent|observation|element, id, observation?}
 *                                                        → DELETE …/competitors/{id}, …/observations/{id}, …/items/{i}
 *
 * Le lot 4 (04/12/2026, confort 10 à 12 de l'audit E) :
 *   POST /dashboard/concurrents/releve {shop, concurrent, date, notes}   un nouveau relevé daté, ses prix recopiés du
 *        dernier relevé de ce concurrent (le « cloner » du panel, dont la route `clone-last` n'existe pas) :
 *        POST …/competitors/{c}/observations {observed_at, notes}, puis un POST …/observations/{o}/items par prix ;
 *        le premier refus ou silence arrête la copie, et le dit (rien n'est rejoué)
 *   POST /dashboard/concurrents/element : aussi la qualité (0 à 10, `quality_score`) et la note du prix (`notes`)
 *   POST /dashboard/concurrents/element : aussi ma catégorie, mon produit, l'unité et la taille (04/12/2026, audit
 *        fonctionnel, 7, Différent 4 : `my_category_id`, `my_product_id`, `unit_type`, `unit_size`, comme items.twig) ;
 *        les choix sont ceux du panel : les produits en vente du magasin (`/shops/{s}/products/available`) et leurs catégories
 *   GET  /dashboard/concurrents/prix?shop=&du=&au=       la comparaison des prix calculée par TF Buddy
 *        (`/benchmarks/analysis/my-products` et `…/my-products/competitors`) : par produit, mon prix, min / moyenne / max
 *        des concurrents, les promos, le détail par concurrent ; 30 jours par défaut, 366 au plus.
 *        L'ÉCART est recalculé ici (05/12/2026, décision 16 de l'audit complet) : TF Buddy rend `gap_vs_min_percent` =
 *        (le moins cher − mon prix) ÷ mon prix, positif = le magasin est MOINS cher (lu en réel, les quatre magasins) ;
 *        l'écran le lisait à l'envers. cnqEcart : (mon prix − l'autre) ÷ l'autre, positif = plus cher ; au-delà de
 *        ±CNQ_ECART_DOUTEUX % l'écart est « à vérifier » (une autre unité : le pain au kilo), et la moyenne se dit
 *        deux fois (tous les écarts, puis sans ceux à vérifier). `gap_*` et `avg_gap_percent` ne sont plus lus.
 *
 * Les lectures : le compte du magasin d'abord, puis le cockpit (tfaLire). Les écritures sont nouvelles : le compte TF Buddy
 * du magasin seul, et le bon (btqBonMagasin : TF Buddy ne compare pas le magasin au jeton sur ces routes) ; ce qu'on
 * modifie est relu avant (le concurrent dans la liste DU magasin, le relevé chez ce concurrent, le prix dans ce relevé).
 * Une écriture restée sans réponse est « incertaine », jamais rejouée. Les types sont ceux du panel (bakery,
 * confectionery, market, other). Les étiquettes que le cockpit range dans les notes (`[cp:5140]`, `[cockpit:terrain:…]`)
 * ne se montrent pas et sont gardées à l'enregistrement. Rien n'est gardé au cockpit.
 */

const CNQ_TYPES = ['bakery' => 'Boulangerie', 'confectionery' => 'Pâtisserie, confiserie', 'market' => 'Supermarché', 'other' => 'Autre (chaîne, station…)'];
/** Les types que le cockpit écrivait avant (relevé terrain, import du siège) : lus dans la liste du panel. */
const CNQ_TYPES_ANCIENS = ['artisan' => 'bakery', 'gms' => 'market', 'supermarche' => 'market', 'chaîne' => 'other', 'chaine' => 'other', 'autre' => 'other'];

/* ── Les formes ─────────────────────────────────────────────────────────────────────────────────────────────────── */

/** Un type de concurrent, dans la liste du panel ; null s'il n'en dit rien. */
function cnqType($v): ?string
{
    $t = mb_strtolower(pclTexte($v));
    if (isset(CNQ_TYPES[$t])) { return $t; }
    return CNQ_TYPES_ANCIENS[$t] ?? null;
}

/** Les étiquettes du cockpit dans des notes : [visibles, étiquettes à garder]. */
function cnqNotes(string $n): array
{
    preg_match_all('/\[(?:cp|cockpit):[^\]]*\]/', $n, $m);
    $vis = trim((string) preg_replace(['/\s*·?\s*CP\s*\d{4}\s*(?=\[cp:)/u', '/\s*\[(?:cp|cockpit):[^\]]*\]/'], '', $n), " \t·");
    return [$vis, implode(' ', $m[0])];
}

/** Un nombre saisi (virgule ou point) ; null si vide ; false s'il est illisible. */
function cnqNombre($v): float|false|null
{
    if ($v === null || $v === '') { return null; }
    if (is_int($v) || is_float($v)) { return (float) $v; }
    // Toute espace ôtée, aussi l'insécable et la fine que le navigateur met dans « 1 234,50 » (05/12/2026, audit complet, part 5, B7).
    $s = str_replace(',', '.', (string) preg_replace('/[\s\x{00A0}\x{202F}]+/u', '', pclTexte($v)));
    return is_numeric($s) ? (float) $s : false;
}

/** Une date « observed_at » → AAAA-MM-JJ, ou null. */
function cnqDate($v): ?string { $s = substr(pclTexte($v), 0, 10); return preg_match('/^\d{4}-\d{2}-\d{2}$/', $s) ? $s : null; }

/** Un concurrent, réduit à ce que l'écran montre. */
function cnqConcurrent(array $c): array
{
    [$notes] = cnqNotes(pclTexte($c['notes'] ?? ''));
    $obs = [];
    foreach (achListe($c['observations'] ?? []) as $o) {
        if ((int) ($o['id'] ?? 0) < 1) { continue; }
        [$n] = cnqNotes(pclTexte($o['notes'] ?? ''));
        $obs[] = ['id' => (int) $o['id'], 'date' => cnqDate($o['observed_at'] ?? null), 'notes' => mb_substr($n, 0, 160)];
    }
    usort($obs, static fn ($a, $b) => strcmp((string) $b['date'], (string) $a['date']) ?: $b['id'] <=> $a['id']);
    $type = pclTexte($c['type'] ?? '');
    return ['id' => (int) $c['id'], 'nom' => pclTexte($c['name'] ?? '') ?: 'Concurrent ' . (int) $c['id'], 'type' => cnqType($type), 'typeLu' => $type !== '' && cnqType($type) === null ? $type : null,
        'ville' => pclTexte($c['city'] ?? ''), 'distance' => is_numeric($c['distance_km'] ?? null) ? round((float) $c['distance_km'], 1) : null,
        'actif' => !array_key_exists('is_active', $c) || (bool) $c['is_active'], 'notes' => $notes, 'observations' => $obs,
        'dernier' => $obs[0]['date'] ?? null];
}

/** Le nom d'un produit vu : [visible, étiquette finale du cockpit à garder] (« Cougnou 250 g [web:…] »). */
function cnqNomVu(string $n): array
{
    return preg_match('/^(.*?)\s*(\[[^\]]*\])\s*$/u', $n, $m) ? [trim($m[1]), $m[2]] : [trim($n), ''];
}

/** Les unités d'un prix relevé, celles du panel (items.twig). */
const CNQ_UNITES = ['piece' => 'pièce', 'portion' => 'portion', 'kg' => 'kg', 'l' => 'litre', 'other' => 'autre'];

/** Un identifiant du corps : null s'il est vide, un entier plus grand que 0, ou false s'il est mal formé. */
function cnqIdDe($v): int|false|null
{
    if ($v === null || $v === '') { return null; }
    return (is_int($v) || (is_string($v) && ctype_digit($v))) && (int) $v > 0 ? (int) $v : false;
}

/** Un prix relevé, réduit à ce que l'écran montre. */
function cnqElement(array $i): array
{
    $prix = is_numeric($i['price'] ?? null) ? round((float) $i['price'], 2) : null;
    $promo = !empty($i['is_promo']) && is_numeric($i['promo_price'] ?? null) ? round((float) $i['promo_price'], 2) : null;
    return ['id' => (int) ($i['id'] ?? 0), 'nom' => cnqNomVu(pclTexte($i['name_raw'] ?? ''))[0], 'prix' => $prix, 'promo' => $promo,
        'unite' => pclTexte($i['unit_type'] ?? '') ?: null, 'taille' => is_numeric($i['unit_size'] ?? null) ? (float) $i['unit_size'] : null,
        'monProduit' => pclTexte($i['my_product_name'] ?? '') ?: null, 'notes' => mb_substr(cnqNotes(pclTexte($i['notes'] ?? ''))[0], 0, 160),
        'qualite' => is_numeric($i['quality_score'] ?? null) ? (int) $i['quality_score'] : null,
        'categorie' => is_numeric($i['my_category_id'] ?? null) && (int) $i['my_category_id'] > 0 ? (int) $i['my_category_id'] : null,
        'produit' => is_numeric($i['my_product_id'] ?? null) && (int) $i['my_product_id'] > 0 ? (int) $i['my_product_id'] : null];
}

/**
 * Les produits en vente du magasin et leurs catégories, les choix du panel pour « Ma catégorie » et « Mon produit »
 * (`getAvailableToSale`, `getUniqueCategories`) : {produits: [{id, nom, categorie}], categories: [{id, nom}]}, ou null.
 */
function cnqProduits(int $shop): ?array
{
    [$d] = tfaLire('/shops/' . $shop . '/products/available');
    if ($d === null) { return null; }
    $P = []; $C = [];
    foreach (achListe($d) as $x) {
        $id = (int) ($x['id'] ?? 0); $cat = (int) ($x['id_category'] ?? $x['category_id'] ?? 0);
        if ($id < 1) { continue; }
        $P[$id] = ['id' => $id, 'nom' => pclTexte($x['name'] ?? ''), 'categorie' => $cat > 0 ? $cat : null];
        if ($cat > 0 && !isset($C[$cat])) { $C[$cat] = ['id' => $cat, 'nom' => pclTexte($x['category_name'] ?? '') ?: 'Catégorie ' . $cat]; }
    }
    $P = array_values($P); $C = array_values($C);
    usort($P, static fn ($a, $b) => strcoll($a['nom'], $b['nom']));
    usort($C, static fn ($a, $b) => strcoll($a['nom'], $b['nom']));
    return ['produits' => $P, 'categories' => $C];
}

/* ── Les lectures ───────────────────────────────────────────────────────────────────────────────────────────────── */

/** Les concurrents du magasin, avec leurs observations : [liste brute | null, réponse]. */
function cnqListe(int $shop): array
{
    [$d, $r] = tfaLire('/shops/' . $shop . '/benchmarks/competitors?include=observations');
    if ($d === null) { return [null, $r]; }
    $L = array_values(array_filter(achListe($d), static fn ($c) => (int) ($c['id'] ?? 0) > 0 && (!isset($c['id_shop']) || (int) $c['id_shop'] === $shop)
        && (!isset($c['shop_id']) || (int) $c['shop_id'] === $shop)));
    return [$L, $r];
}

/** Un concurrent du magasin (relu dans SA liste), ou null. */
function cnqDuMagasin(array $L, int $id): ?array
{
    foreach ($L as $c) { if ((int) $c['id'] === $id) { return $c; } }
    return null;
}

/**
 * Un relevé du magasin et ses prix : [observation brute, concurrent brut] ou [null, erreur]. L'observation est relue
 * (TF Buddy ne vérifie pas qu'elle est du magasin de l'adresse) ; son concurrent doit être de la liste du magasin.
 */
function cnqObservation(int $shop, int $id): array
{
    [$L, $r] = cnqListe($shop);
    if ($L === null) { return [null, achEchec($r, 'les concurrents du magasin')]; }
    [$o, $ro] = tfaLire('/shops/' . $shop . '/benchmarks/observations/' . $id . '?include=items');
    $o = achObjet($o);
    if ($o === null || (int) ($o['id'] ?? 0) !== $id) {
        if ($ro['code'] >= 400 && !in_array((int) $ro['code'], [404], true)) { return [null, achEchec($ro, 'ce relevé')]; }
        return [null, tfaErreur(404, 'Ce relevé n’est pas (ou plus) dans TF Buddy.')];
    }
    $cid = (int) ($o['id_competitor'] ?? $o['competitor_id'] ?? 0);
    $c = $cid > 0 ? cnqDuMagasin($L, $cid) : null;
    if ($c === null) {
        // Sans le concurrent sur l'observation : celui de la liste qui la porte.
        foreach ($L as $x) { foreach (achListe($x['observations'] ?? []) as $y) { if ((int) ($y['id'] ?? 0) === $id) { $c = $x; break 2; } } }
    }
    if ($c === null) { return [null, tfaErreur(403, 'Ce relevé n’est pas celui d’un concurrent de ce magasin.')]; }
    return [['o' => $o, 'c' => $c], null];
}

/** GET /dashboard/concurrents */
function ep_concurrents(int $shop): array
{
    [$L, $r] = cnqListe($shop);
    if ($L === null) { return achEchec($r, 'les concurrents du magasin'); }
    $o = array_map('cnqConcurrent', $L);
    usort($o, static fn ($a, $b) => ($b['actif'] <=> $a['actif']) ?: strcoll($a['nom'], $b['nom']));
    return ['ok' => true, 'concurrents' => $o, 'types' => CNQ_TYPES, 'magasin' => tfaAvecMagasin()];
}

/** GET /dashboard/concurrents/observation?id= */
function ep_concurrents_observation(int $shop): array
{
    $id = is_numeric($_GET['id'] ?? null) ? (int) $_GET['id'] : 0;
    if ($id < 1) { return tfaErreur(400, 'le relevé attendu'); }
    [$x, $err] = cnqObservation($shop, $id);
    if ($x === null) { return $err; }
    $items = array_values(array_filter(array_map('cnqElement', achListe($x['o']['items'] ?? [])), static fn ($i) => $i['id'] > 0));
    [$n] = cnqNotes(pclTexte($x['o']['notes'] ?? ''));
    // Les choix de « Ma catégorie » et « Mon produit » : sans eux (null), l'écran garde ceux du prix tels quels.
    $choix = cnqProduits($shop);
    return ['ok' => true, 'observation' => ['id' => $id, 'date' => cnqDate($x['o']['observed_at'] ?? null), 'notes' => $n, 'concurrent' => (int) $x['c']['id'],
        'concurrentNom' => pclTexte($x['c']['name'] ?? '')], 'elements' => $items, 'magasin' => tfaAvecMagasin(),
        'produits' => $choix['produits'] ?? null, 'categories' => $choix['categories'] ?? null, 'unites' => CNQ_UNITES];
}

/* ── Les écritures (le compte du magasin seul, et le bon) ───────────────────────────────────────────────────────── */

/** L'écriture, et sa réponse dite au magasin : null si elle est passée, la réponse d'erreur sinon. */
function cnqEcrire(string $m, string $chemin, ?array $corps, string $quoi): ?array
{
    $w = tfaMagasin($m, $chemin, $corps, 30);
    if ($w === null) { return tfaRefusMagasin('Pour ' . $quoi . ', connectez le compte TF Buddy du magasin (téléphone, PIN, code SMS).'); }
    if ((int) $w['code'] === 0) { http_response_code(504); return ['ok' => false, 'incertain' => true, 'error' => 'TF Buddy n’a pas répondu : l’issue est incertaine. Relisez avant de recommencer.']; }
    if (tfaOk($w)) { return null; }
    if (in_array((int) $w['code'], [401, 403], true)) {
        return tfaRefusMagasin('TF Buddy refuse ' . $quoi . ' à ce compte : connectez le compte TF Buddy du magasin.') + ['magasinExpire' => (int) $w['code'] === 401];
    }
    return achEchec($w, $quoi);
}

/** Le contrôle commun : le compte du magasin, et le bon. */
function cnqBon(int $shop, string $quoi): ?array
{
    if (!function_exists('btqBonMagasin')) { return tfaErreur(503, 'Le contrôle du compte du magasin n’est pas chargé.'); }
    return btqBonMagasin($shop, $quoi);
}

/** POST /dashboard/concurrents/concurrent {id, nom, type, ville, distance, actif, notes} */
function wr_concurrents_concurrent(array $b, int $shop): array
{
    $id = is_numeric($b['id'] ?? null) ? (int) $b['id'] : 0;
    $nom = mb_substr(pclTexte($b['nom'] ?? ''), 0, 120);
    if ($id < 1 || $nom === '') { return tfaErreur(400, 'Le concurrent et son nom sont attendus.'); }
    $type = pclTexte($b['type'] ?? '') === '' ? null : cnqType($b['type']);
    if (pclTexte($b['type'] ?? '') !== '' && $type === null) { return tfaErreur(422, 'Le type : boulangerie, pâtisserie, supermarché ou autre.'); }
    $dist = cnqNombre($b['distance'] ?? null);
    if ($dist === false || ($dist !== null && ($dist < 0 || $dist > 500))) { return tfaErreur(422, 'La distance : un nombre de kilomètres, 0 ou plus.'); }
    if (!array_key_exists('actif', $b)) { return tfaErreur(400, 'Actif ou inactif ?'); }
    if (($x = cnqBon($shop, 'la modification des concurrents')) !== null) { return $x; }
    [$L, $r] = cnqListe($shop);
    if ($L === null) { return achEchec($r, 'les concurrents du magasin'); }
    $c = cnqDuMagasin($L, $id);
    if ($c === null) { return tfaErreur(404, 'Ce concurrent n’est pas (ou plus) celui de ce magasin.'); }
    [, $tags] = cnqNotes(pclTexte($c['notes'] ?? ''));
    $notes = trim(mb_substr(pclTexte($b['notes'] ?? ''), 0, 500) . ($tags !== '' ? ' ' . $tags : ''));
    $corps = ['name' => $nom, 'type' => $type, 'city' => mb_substr(pclTexte($b['ville'] ?? ''), 0, 80) ?: null, 'distance_km' => $dist,
        'is_active' => filter_var($b['actif'], FILTER_VALIDATE_BOOLEAN) ? 1 : 0, 'notes' => $notes !== '' ? $notes : null];
    if (($x = cnqEcrire('PATCH', '/shops/' . $shop . '/benchmarks/competitors/' . $id, $corps, 'la modification du concurrent')) !== null) { return $x; }
    tfaJournal('concurrence', $shop, 'concurrent ' . $id . ' modifié (' . $nom . ')');
    return ['ok' => true, 'id' => $id, 'nom' => $nom];
}

/** POST /dashboard/concurrents/element {observation, id, nom, prix, promo, qualite?, notes?, categorie?, produit?, unite?, taille?} */
function wr_concurrents_element(array $b, int $shop): array
{
    $oid = is_numeric($b['observation'] ?? null) ? (int) $b['observation'] : 0; $id = is_numeric($b['id'] ?? null) ? (int) $b['id'] : 0;
    $nom = mb_substr(pclTexte($b['nom'] ?? ''), 0, 150);
    $prix = cnqNombre($b['prix'] ?? null); $promo = cnqNombre($b['promo'] ?? null); $qual = cnqNombre($b['qualite'] ?? null);
    if ($oid < 1 || $id < 1 || $nom === '') { return tfaErreur(400, 'Le relevé, le prix et le nom du produit vu sont attendus.'); }
    if ($prix === null || $prix === false || $prix <= 0 || $prix > 10000) { return tfaErreur(422, 'Le prix : un montant plus grand que 0.'); }
    if ($promo === false || ($promo !== null && ($promo <= 0 || $promo > $prix))) { return tfaErreur(422, 'Le prix promo : plus grand que 0 et pas plus que le prix.'); }
    if ($qual === false || ($qual !== null && ($qual < 0 || $qual > 10 || floor($qual) != $qual))) { return tfaErreur(422, 'La qualité : un nombre entier de 0 à 10.'); }
    $cat = cnqIdDe($b['categorie'] ?? null); $prod = cnqIdDe($b['produit'] ?? null);
    $unite = pclTexte($b['unite'] ?? '') ?: null; $taille = cnqNombre($b['taille'] ?? null);
    if ($cat === false || $prod === false) { return tfaErreur(422, 'Ma catégorie et mon produit : ceux de la liste.'); }
    if ($taille === false || ($taille !== null && ($taille <= 0 || $taille > 100000))) { return tfaErreur(422, 'La taille : un nombre plus grand que 0.'); }
    if (($x = cnqBon($shop, 'la correction des prix relevés')) !== null) { return $x; }
    [$x, $err] = cnqObservation($shop, $oid);
    if ($x === null) { return $err; }
    $el = null;
    foreach (achListe($x['o']['items'] ?? []) as $i) { if ((int) ($i['id'] ?? 0) === $id) { $el = $i; break; } }
    if ($el === null) { return tfaErreur(404, 'Ce prix n’est pas (ou plus) dans ce relevé.'); }
    // Ma catégorie, mon produit, l'unité, la taille (Différent 4) : seulement ce qui change, et pris dans les choix du
    // panel ; ce que le prix porte déjà (un produit plus en vente, une ancienne unité) peut rester tel quel.
    $avant = cnqElement($el); $chg = [];
    if (array_key_exists('categorie', $b) && $cat !== $avant['categorie']) { $chg['my_category_id'] = $cat; }
    if (array_key_exists('produit', $b) && $prod !== $avant['produit']) { $chg['my_product_id'] = $prod; }
    if (array_key_exists('unite', $b) && $unite !== $avant['unite']) {
        if ($unite !== null && !isset(CNQ_UNITES[$unite])) { return tfaErreur(422, 'L’unité : pièce, portion, kg, litre ou autre.'); }
        $chg['unit_type'] = $unite;
    }
    if (array_key_exists('taille', $b) && ($taille === null ? $avant['taille'] !== null : $avant['taille'] === null || abs($taille - $avant['taille']) >= 0.0005)) { $chg['unit_size'] = $taille === null ? null : round($taille, 3); }
    if ((($chg['my_category_id'] ?? null) !== null) || (($chg['my_product_id'] ?? null) !== null)) {
        $P = cnqProduits($shop);
        if ($P === null) { return tfaErreur(502, 'Les produits du magasin ne se lisent pas dans TF Buddy : rien n’est corrigé.'); }
        $cats = array_column($P['categories'], 'nom', 'id'); $prods = array_column($P['produits'], null, 'id');
        if (($chg['my_category_id'] ?? null) !== null && !isset($cats[$cat])) { return tfaErreur(422, 'Cette catégorie n’est pas celle d’un produit en vente du magasin.'); }
        if (($chg['my_product_id'] ?? null) !== null) {
            if (!isset($prods[$prod])) { return tfaErreur(422, 'Ce produit n’est pas en vente au magasin.'); }
            $c = array_key_exists('categorie', $b) ? $cat : $avant['categorie'];
            if ($c !== null && $prods[$prod]['categorie'] !== null && $prods[$prod]['categorie'] !== $c) { return tfaErreur(422, 'Ce produit n’est pas de la catégorie choisie.'); }
        }
    }
    $tag = cnqNomVu(pclTexte($el['name_raw'] ?? ''))[1];
    $corps = ['name_raw' => $tag !== '' ? $nom . ' ' . $tag : $nom, 'price' => round($prix, 2), 'is_promo' => $promo !== null ? 1 : 0, 'promo_price' => $promo !== null ? round($promo, 2) : null];
    // La qualité et la note du prix (04/12/2026, lot 4, confort 11) : envoyées seulement si l'écran les donne ; les
    // étiquettes du cockpit dans la note sont gardées.
    if (array_key_exists('qualite', $b)) { $corps['quality_score'] = $qual === null ? null : (int) $qual; }
    if (array_key_exists('notes', $b)) {
        [, $tags] = cnqNotes(pclTexte($el['notes'] ?? ''));
        $n = trim(mb_substr(pclTexte($b['notes']), 0, 250) . ($tags !== '' ? ' ' . $tags : ''));
        $corps['notes'] = $n !== '' ? $n : null;
    }
    $corps += $chg;
    if (($e = cnqEcrire('PATCH', '/shops/' . $shop . '/benchmarks/observations/' . $oid . '/items/' . $id, $corps, 'la correction du prix')) !== null) { return $e; }
    tfaJournal('concurrence', $shop, 'prix relevé ' . $id . ' corrigé : ' . $nom . ' à ' . number_format($prix, 2, ',', ' ') . ' €');
    return ['ok' => true, 'id' => $id, 'observation' => $oid];
}

/** POST /dashboard/concurrents/supprimer {quoi, id, observation?} */
function wr_concurrents_supprimer(array $b, int $shop): array
{
    $quoi = pclTexte($b['quoi'] ?? ''); $id = is_numeric($b['id'] ?? null) ? (int) $b['id'] : 0;
    if ($id < 1 || !in_array($quoi, ['concurrent', 'observation', 'element'], true)) { return tfaErreur(400, 'Quoi supprimer : un concurrent, un relevé ou un prix.'); }
    $lib = ['concurrent' => 'la suppression d’un concurrent', 'observation' => 'la suppression d’un relevé', 'element' => 'la suppression d’un prix relevé'][$quoi];
    if (($x = cnqBon($shop, $lib)) !== null) { return $x; }
    if ($quoi === 'concurrent') {
        [$L, $r] = cnqListe($shop);
        if ($L === null) { return achEchec($r, 'les concurrents du magasin'); }
        $c = cnqDuMagasin($L, $id);
        if ($c === null) { return tfaErreur(404, 'Ce concurrent n’est pas (ou plus) celui de ce magasin.'); }
        $chemin = '/shops/' . $shop . '/benchmarks/competitors/' . $id; $dit = 'concurrent ' . $id . ' (' . pclTexte($c['name'] ?? '') . ')';
    } elseif ($quoi === 'observation') {
        [$x, $err] = cnqObservation($shop, $id);
        if ($x === null) { return $err; }
        $chemin = '/shops/' . $shop . '/benchmarks/observations/' . $id; $dit = 'relevé ' . $id . ' de ' . pclTexte($x['c']['name'] ?? '');
    } else {
        $oid = is_numeric($b['observation'] ?? null) ? (int) $b['observation'] : 0;
        if ($oid < 1) { return tfaErreur(400, 'Le relevé de ce prix est attendu.'); }
        [$x, $err] = cnqObservation($shop, $oid);
        if ($x === null) { return $err; }
        $el = null;
        foreach (achListe($x['o']['items'] ?? []) as $i) { if ((int) ($i['id'] ?? 0) === $id) { $el = $i; break; } }
        if ($el === null) { return tfaErreur(404, 'Ce prix n’est pas (ou plus) dans ce relevé.'); }
        $chemin = '/shops/' . $shop . '/benchmarks/observations/' . $oid . '/items/' . $id; $dit = 'prix relevé ' . $id . ' (' . pclTexte($el['name_raw'] ?? '') . ')';
    }
    if (($e = cnqEcrire('DELETE', $chemin, null, 'la suppression')) !== null) { return $e; }
    tfaJournal('concurrence', $shop, $dit . ' supprimé');
    return ['ok' => true, 'quoi' => $quoi, 'id' => $id];
}

/** Les champs d'un prix relevé que TF Buddy accepte à la création (corps de `POST …/items`), recopiés d'un autre. */
const CNQ_CHAMPS_PRIX = ['name_raw', 'my_category_id', 'unit_type', 'unit_size', 'price', 'is_promo', 'promo_price', 'quality_score', 'notes', 'my_product_id'];

/** L'identifiant rendu par une création (`inserted_id`, `id`, à plat ou dans `data`) ; 0 s'il n'y en a pas. */
function cnqCree($c): int
{
    if (!is_array($c)) { return 0; }
    foreach ([$c, is_array($c['data'] ?? null) ? $c['data'] : []] as $x) { foreach (['inserted_id', 'id'] as $k) { if (is_numeric($x[$k] ?? null) && (int) $x[$k] > 0) { return (int) $x[$k]; } } }
    return 0;
}

/** Aujourd'hui, à Bruxelles. */
function cnqAujourdhui(): string { return (new DateTimeImmutable('now', new DateTimeZone('Europe/Brussels')))->format('Y-m-d'); }

/**
 * POST /dashboard/concurrents/releve {concurrent, date, notes} — un nouveau relevé daté, les prix du dernier relevé de ce
 * concurrent recopiés (04/12/2026, lot 4, confort 10). Un relevé vide n'est pas proposé : un prix s'ajoute par
 * « + Relevé terrain » ; une copie se corrige ensuite prix par prix.
 */
function wr_concurrents_releve(array $b, int $shop): array
{
    $cid = is_numeric($b['concurrent'] ?? null) ? (int) $b['concurrent'] : 0;
    $date = cnqDate($b['date'] ?? null);
    $notes = mb_substr(pclTexte($b['notes'] ?? ''), 0, 250);
    $auj = cnqAujourdhui();
    if ($cid < 1) { return tfaErreur(400, 'Le concurrent est attendu.'); }
    if ($date === null || $date > $auj || $date < (new DateTimeImmutable($auj))->modify('-366 days')->format('Y-m-d')) { return tfaErreur(422, 'La date du relevé : aujourd’hui ou un jour de l’année écoulée.'); }
    if (($x = cnqBon($shop, 'un nouveau relevé')) !== null) { return $x; }
    [$L, $r] = cnqListe($shop);
    if ($L === null) { return achEchec($r, 'les concurrents du magasin'); }
    $c = cnqDuMagasin($L, $cid);
    if ($c === null) { return tfaErreur(404, 'Ce concurrent n’est pas (ou plus) celui de ce magasin.'); }
    $obs = array_values(array_filter(achListe($c['observations'] ?? []), static fn ($o) => (int) ($o['id'] ?? 0) > 0));
    if ($obs === []) { return tfaErreur(422, 'Ce concurrent n’a pas encore de relevé à recopier : posez un prix par « + Relevé terrain ».'); }
    usort($obs, static fn ($a, $b) => strcmp((string) cnqDate($b['observed_at'] ?? null), (string) cnqDate($a['observed_at'] ?? null)) ?: (int) $b['id'] <=> (int) $a['id']);
    $src = (int) $obs[0]['id'];
    [$o, $ro] = tfaLire('/shops/' . $shop . '/benchmarks/observations/' . $src . '?include=items');
    $o = achObjet($o);
    if ($o === null) { return achEchec($ro, 'le dernier relevé'); }
    $items = array_values(array_filter(achListe($o['items'] ?? []), static fn ($i) => (int) ($i['id'] ?? 0) > 0));
    if ($items === []) { return tfaErreur(422, 'Le dernier relevé de ce concurrent n’a plus de prix à recopier.'); }
    $w = tfaMagasin('POST', '/shops/' . $shop . '/benchmarks/competitors/' . $cid . '/observations', ['observed_at' => $date, 'notes' => $notes !== '' ? $notes : null], 30);
    if ($w === null) { return tfaRefusMagasin('Pour un nouveau relevé, connectez le compte TF Buddy du magasin (téléphone, PIN, code SMS).'); }
    if ((int) $w['code'] === 0) { http_response_code(504); return ['ok' => false, 'incertain' => true, 'error' => 'TF Buddy n’a pas répondu : le relevé est peut-être créé, sans ses prix. Relisez avant de recommencer.']; }
    if (!tfaOk($w)) {
        if (in_array((int) $w['code'], [401, 403], true)) { return tfaRefusMagasin('TF Buddy refuse un nouveau relevé à ce compte : connectez le compte TF Buddy du magasin.') + ['magasinExpire' => (int) $w['code'] === 401]; }
        return achEchec($w, 'le nouveau relevé');
    }
    $oid = cnqCree($w['corps'] ?? null);
    if ($oid < 1) {
        // Sans identifiant rendu : le relevé neuf, relu chez ce concurrent (celui qui n'y était pas avant).
        $avant = array_map(static fn ($x) => (int) $x['id'], $obs);
        [$L2] = cnqListe($shop);
        foreach (achListe((cnqDuMagasin((array) $L2, $cid) ?? [])['observations'] ?? []) as $x) { if (!in_array((int) ($x['id'] ?? 0), $avant, true) && cnqDate($x['observed_at'] ?? null) === $date) { $oid = (int) $x['id']; } }
    }
    if ($oid < 1) { http_response_code(502); return ['ok' => false, 'error' => 'Le relevé est créé, mais TF Buddy ne dit pas lequel : relisez la liste ; ses prix n’ont pas été recopiés.']; }
    $n = 0; $arret = null;
    foreach ($items as $i) {
        $corps = [];
        foreach (CNQ_CHAMPS_PRIX as $k) { if (array_key_exists($k, $i) && $i[$k] !== null && $i[$k] !== '') { $corps[$k] = $i[$k]; } }
        $wi = tfaMagasin('POST', '/shops/' . $shop . '/benchmarks/competitors/' . $cid . '/observations/' . $oid . '/items', $corps, 30);
        if ($wi === null || (int) $wi['code'] === 0) { $arret = 'incertain'; break; }
        if (!tfaOk($wi)) { $arret = 'refus'; break; }
        $n++;
    }
    tfaJournal('concurrence', $shop, 'relevé ' . $oid . ' du ' . $date . ' pour ' . pclTexte($c['name'] ?? '') . ' : ' . $n . ' prix sur ' . count($items) . ' recopiés du relevé ' . $src);
    $res = ['ok' => $arret === null, 'observation' => $oid, 'copies' => $n, 'sur' => count($items), 'source' => $src];
    if ($arret === 'incertain') { http_response_code(504); return $res + ['incertain' => true, 'error' => 'TF Buddy n’a pas répondu pendant la copie : ' . $n . ' prix sur ' . count($items) . ' recopiés, peut-être un de plus. Relisez le relevé avant de le compléter.']; }
    if ($arret === 'refus') { http_response_code(502); return $res + ['error' => 'TF Buddy a refusé un prix pendant la copie : ' . $n . ' prix sur ' . count($items) . ' recopiés. Le relevé est créé : complétez-le ou supprimez-le.']; }
    return $res;
}

/**
 * Une création dans TF Buddy, avec le compte du magasin seul (05/12/2026, audit complet, part 5, B2) : [réponse, null] si
 * elle est passée, [null, la réponse d'erreur] sinon. Sans compte du magasin, rien ne part ; sans réponse, l'issue est
 * « incertaine » (504) et rien n'est rejoué, ni avec un autre compte.
 */
function cnqPoster(string $chemin, array $corps, string $quoi, string $incertain): array
{
    $w = tfaMagasin('POST', $chemin, $corps, 30);
    if ($w === null) { return [null, tfaRefusMagasin('Pour ' . $quoi . ', connectez le compte TF Buddy du magasin (téléphone, PIN, code SMS).')]; }
    if ((int) $w['code'] === 0) { http_response_code(504); return [null, ['ok' => false, 'incertain' => true, 'error' => 'TF Buddy n’a pas répondu : ' . $incertain . ' Relisez avant de recommencer.']]; }
    if (tfaOk($w)) { return [$w, null]; }
    if (in_array((int) $w['code'], [401, 403], true)) {
        return [null, tfaRefusMagasin('TF Buddy refuse ' . $quoi . ' à ce compte : connectez le compte TF Buddy du magasin.') + ['magasinExpire' => (int) $w['code'] === 401]];
    }
    return [null, achEchec($w, $quoi)];
}

/**
 * L'écriture de « + Relevé terrain » (POST /benchmarks/releve, consultant/src/benchmark.php ; 05/12/2026, audit complet,
 * part 5, B2) : elle partait avec le compte consultant du cockpit (BenchmarkApi), même sans compte du magasin. Elle part
 * maintenant avec le compte TF Buddy du magasin seul, et le bon (cnqBon), comme le panel TF Buddy, qui crée concurrents,
 * relevés et prix avec le compte connecté. Dans l'ordre : le concurrent, relu dans la liste DU magasin (`$cid`), ou repris
 * par son nom, ou créé (`$nouveau`, le corps de `POST …/competitors`) ; le relevé du jour (Bruxelles), repris par son
 * étiquette `[cockpit:terrain:AAAA-MM-JJ]`, ou créé ; puis le prix (`$item`, le corps de `POST …/items`). Le premier refus
 * ou silence arrête tout et le dit ; rien n'est rejoué. `$cle` : la clé qui compare deux noms (benchmarkNomCle).
 */
function cnqReleveTerrain(int $shop, int $cid, ?array $nouveau, array $item, ?callable $cle = null): array
{
    if (($x = cnqBon($shop, 'un relevé terrain')) !== null) { return $x; }
    [$L, $r] = cnqListe($shop);
    if ($L === null) { return achEchec($r, 'les concurrents du magasin'); }
    $cle ??= static fn (string $n): string => mb_strtolower(trim($n));
    $parNom = static function (array $L, string $n) use ($cle): ?array {
        foreach ($L as $x) { if ($cle(pclTexte($x['name'] ?? '')) === $cle($n)) { return $x; } }
        return null;
    };
    $base = '/shops/' . $shop . '/benchmarks/competitors';
    if ($cid > 0) {
        $c = cnqDuMagasin($L, $cid);
        if ($c === null) { return tfaErreur(404, 'Ce concurrent n’est pas (ou plus) celui de ce magasin.'); }
    } else {
        $nom = pclTexte($nouveau['name'] ?? '');
        if ($nom === '') { return tfaErreur(400, 'Le concurrent est attendu.'); }
        $c = $parNom($L, $nom);
        if ($c === null) {
            [$w, $err] = cnqPoster($base, (array) $nouveau, 'le nouveau concurrent', 'le concurrent est peut-être créé, sans le prix.');
            if ($err !== null) { return $err; }
            $id = cnqCree($w['corps'] ?? null);
            if ($id > 0) { $c = ['id' => $id, 'name' => $nom, 'observations' => []]; }
            else { [$L2] = cnqListe($shop); $c = $parNom((array) $L2, $nom); }
            if ($c === null) { http_response_code(502); return ['ok' => false, 'error' => 'Le concurrent est créé, mais TF Buddy ne dit pas lequel : relisez la liste ; le prix n’est pas posé.']; }
        }
    }
    $cid = (int) $c['id'];
    $jour = cnqAujourdhui();
    $tag = '[cockpit:terrain:' . $jour . ']';
    $duJour = static function (?array $c) use ($tag): int {
        $o = 0;
        foreach (achListe($c['observations'] ?? []) as $x) { if ((int) ($x['id'] ?? 0) > 0 && str_contains(pclTexte($x['notes'] ?? ''), $tag)) { $o = (int) $x['id']; } }
        return $o;
    };
    $oid = $duJour($c);
    $avant = [];
    if ($oid > 0) {
        // Les prix déjà dans le relevé du jour : un prix posé sans identifiant rendu se reconnaît à ce qu'il n'y était pas.
        [$o] = tfaLire('/shops/' . $shop . '/benchmarks/observations/' . $oid . '?include=items');
        $avant = array_map(static fn ($i) => (int) ($i['id'] ?? 0), achListe((achObjet($o) ?? [])['items'] ?? []));
    } else {
        [$w, $err] = cnqPoster($base . '/' . $cid . '/observations', ['observed_at' => $jour, 'notes' => 'Relevé terrain (dashboard magasin) ' . $tag],
            'le relevé du jour', 'le relevé du jour est peut-être créé, sans le prix.');
        if ($err !== null) { return $err + ['concurrentId' => $cid]; }
        $oid = cnqCree($w['corps'] ?? null);
        if ($oid < 1) { [$L2] = cnqListe($shop); $oid = $duJour(cnqDuMagasin((array) $L2, $cid)); }
        if ($oid < 1) { http_response_code(502); return ['ok' => false, 'concurrentId' => $cid, 'error' => 'Le relevé du jour est créé, mais TF Buddy ne dit pas lequel : relisez la liste ; le prix n’est pas posé.']; }
    }
    [$w, $err] = cnqPoster($base . '/' . $cid . '/observations/' . $oid . '/items', $item, 'le prix relevé', 'le prix est peut-être posé.');
    if ($err !== null) { return $err + ['concurrentId' => $cid, 'observation' => $oid]; }
    $iid = cnqCree($w['corps'] ?? null);
    if ($iid < 1) {
        [$o] = tfaLire('/shops/' . $shop . '/benchmarks/observations/' . $oid . '?include=items');
        foreach (achListe((achObjet($o) ?? [])['items'] ?? []) as $i) { if ((int) ($i['id'] ?? 0) > 0 && !in_array((int) $i['id'], $avant, true)) { $iid = (int) $i['id']; } }
    }
    if ($iid < 1) { http_response_code(502); return ['ok' => false, 'concurrentId' => $cid, 'observation' => $oid, 'error' => 'TF Buddy a répondu sans enregistrer le prix : relisez le relevé du jour.']; }
    tfaJournal('concurrence', $shop, 'relevé terrain : ' . pclTexte($item['name_raw'] ?? '') . ' à ' . number_format((float) ($item['price'] ?? 0), 2, ',', ' ') . ' € chez ' . pclTexte($c['name'] ?? ('le concurrent ' . $cid)));
    return ['ok' => true, 'concurrentId' => $cid, 'observation' => $oid, 'element' => $iid];
}

/** Un nombre de la comparaison des prix, arrondi ; null s'il n'y en a pas. */
function cnqN($v, int $d = 2): ?float { return is_numeric($v) ? round((float) $v, $d) : null; }

/** Au-delà de ± ce pourcentage, un écart de prix est « à vérifier » (le relevé est sans doute dans une autre unité). */
const CNQ_ECART_DOUTEUX = 50;

/**
 * L'écart de mon prix face à un autre, dans le sens de l'écran : positif = le magasin est PLUS cher.
 * [en euros (mon prix − l'autre), en % ((mon prix − l'autre) ÷ l'autre, 1 décimale), à vérifier (au-delà de ±50 %)].
 * Sans mon prix ou sans l'autre (absent, ou 0 € : un relevé sans prix) : pas d'écart, [null, null, false].
 */
function cnqEcart(?float $mien, ?float $autre): array
{
    if ($mien === null || $autre === null || $mien <= 0 || $autre <= 0) { return [null, null, false]; }
    $pct = round(($mien - $autre) / $autre * 100, 1);
    return [round($mien - $autre, 2), $pct, abs($pct) > CNQ_ECART_DOUTEUX];
}

/** La moyenne d'écarts en %, 1 décimale ; null s'il n'y en a aucun. */
function cnqMoyenne(array $E): ?float { return $E ? round(array_sum($E) / count($E), 1) : null; }

/** GET /dashboard/concurrents/prix?du=&au= — la comparaison des prix de TF Buddy (04/12/2026, lot 4, confort 12) ; l'écart
 *  et ses moyennes sont recalculés ici, dans le bon sens (05/12/2026, décision 16 : cnqEcart). */
function ep_concurrents_prix(int $shop): array
{
    $auj = cnqAujourdhui();
    $du = cnqDate($_GET['du'] ?? null) ?? (new DateTimeImmutable($auj))->modify('-29 days')->format('Y-m-d');
    $au = cnqDate($_GET['au'] ?? null) ?? $auj;
    if ($du > $au || $au > $auj) { return tfaErreur(422, 'La période : du ≤ au, et pas dans le futur.'); }
    if ((new DateTimeImmutable($du))->diff(new DateTimeImmutable($au))->days + 1 > 366) { return tfaErreur(422, 'Une période d’au plus 366 jours.'); }
    $q = http_build_query(['date_from' => $du, 'date_to' => $au]);
    [$a, $r] = tfaLire('/shops/' . $shop . '/benchmarks/analysis/my-products?' . $q, 40);
    if ($a === null) { return achEchec($r, 'la comparaison des prix'); }
    [$d] = tfaLire('/shops/' . $shop . '/benchmarks/analysis/my-products/competitors?' . $q, 40);
    $A = is_array($a['data'] ?? null) && !array_is_list($a['data']) ? $a['data'] : $a;
    $K = is_array($A['kpi'] ?? null) ? (array_is_list($A['kpi']) ? ($A['kpi'][0] ?? []) : $A['kpi']) : [];
    $D = is_array($d) ? (is_array($d['data'] ?? null) && !array_is_list($d['data']) ? $d['data'] : $d) : [];
    // Le détail par concurrent : ceux de ce magasin seulement (sa liste).
    [$L] = cnqListe($shop);
    $miens = $L === null ? null : array_flip(array_map(static fn ($c) => (int) $c['id'], $L));
    $det = [];
    foreach (achListe($D['breakdown'] ?? []) as $x) {
        $cid = (int) ($x['competitor_id'] ?? 0);
        if ($cid < 1 || ($miens !== null && !isset($miens[$cid]))) { continue; }
        // Le prix de mon produit se pose plus bas (celui de la ligne du produit) : l'écart du détail s'y calcule.
        $det[(int) ($x['my_product_id'] ?? 0)][] = ['concurrent' => pclTexte($x['competitor_name'] ?? '') ?: 'Concurrent ' . $cid, 'prix' => cnqN($x['competitor_price_used'] ?? null),
            'vuLe' => cnqDate($x['last_seen'] ?? null), 'mien' => cnqN($x['my_price'] ?? null)];
    }
    $P = []; $E = []; $S = [];
    foreach (achListe($A['products'] ?? []) as $x) {
        $id = (int) ($x['my_product_id'] ?? 0);
        if ($id < 1) { continue; }
        $c = $det[$id] ?? [];
        usort($c, static fn ($a, $b) => ($a['prix'] ?? INF) <=> ($b['prix'] ?? INF));
        $sansPrix = !empty($x['missing_my_price_source']);
        $mien = cnqN($x['my_price'] ?? null); $min = cnqN($x['competitor_min_price'] ?? null);
        // L'écart : recalculé (mon prix face au moins cher, positif = plus cher), jamais celui de TF Buddy (sens inverse).
        [$ecart, $pct, $douteux] = cnqEcart($sansPrix ? null : $mien, $min);
        foreach ($c as &$l) {
            [$l['ecart'], $l['ecartPct'], $l['aVerifier']] = cnqEcart($sansPrix ? null : ($mien ?? $l['mien']), $l['prix']);
            unset($l['mien']);
        }
        unset($l);
        if ($pct !== null) { $E[] = $pct; if (!$douteux) { $S[] = $pct; } }
        $P[] = ['id' => $id, 'nom' => pclTexte($x['my_product_name'] ?? '') ?: 'Produit ' . $id, 'monPrix' => $mien,
            'min' => $min, 'moy' => cnqN($x['competitor_avg_price'] ?? null), 'max' => cnqN($x['competitor_max_price'] ?? null),
            'concurrents' => (int) ($x['competitors_count'] ?? 0), 'comparaisons' => (int) ($x['comparisons_count'] ?? 0), 'promos' => (int) ($x['promo_hits'] ?? 0),
            'vuLe' => cnqDate($x['last_seen'] ?? null), 'ecart' => $ecart, 'ecartPct' => $pct, 'aVerifier' => $douteux,
            'sansPrix' => $sansPrix, 'detail' => $c];
    }
    usort($P, static fn ($a, $b) => ($b['ecartPct'] ?? -INF) <=> ($a['ecartPct'] ?? -INF) ?: strcoll($a['nom'], $b['nom']));
    // Les deux moyennes, sur les écarts recalculés des produits : tous, puis sans ceux à vérifier (null s'il n'en reste aucun).
    return ['ok' => true, 'du' => $du, 'au' => $au, 'kpi' => ['dernier' => cnqDate($K['last_observation_date'] ?? null), 'fraicheur' => is_numeric($K['freshness_days'] ?? null) ? (int) $K['freshness_days'] : null,
        'concurrents' => (int) ($K['covered_competitors'] ?? 0), 'produits' => (int) ($K['tracked_products'] ?? count($P)), 'comparaisons' => (int) ($K['comparisons_count'] ?? 0),
        'ecartMoyen' => cnqMoyenne($E), 'aVerifier' => count($E) - count($S), 'ecartMoyenSur' => cnqMoyenne($S)], 'seuil' => CNQ_ECART_DOUTEUX, 'produits' => $P, 'detailLu' => $d !== null];
}

function cnqRoute(string $method, string $path): ?array
{
    if ($path !== '/dashboard/concurrents' && !str_starts_with($path, '/dashboard/concurrents/')) { return null; }
    if (!class_exists('PanelApi') || !PanelApi::configured()) { return tfaErreur(503, 'TF Buddy n’est pas configuré au cockpit'); }
    if ($method === 'GET') {
        $shop = achShop();
        if ($shop <= 0) { return achMauvaisShop(); }
        return match ($path) {
            '/dashboard/concurrents' => ep_concurrents($shop),
            '/dashboard/concurrents/observation' => ep_concurrents_observation($shop),
            '/dashboard/concurrents/prix' => ep_concurrents_prix($shop),
            '/dashboard/concurrents/nos-photos' => ep_concurrents_nos_photos($shop),
            '/dashboard/concurrents/photos' => ep_concurrents_photos($shop),
            default => tfaErreur(404, 'route inconnue'),
        };
    }
    if ($method === 'POST') {
        $b = body();
        $shop = achShop($b);
        if ($shop <= 0) { return achMauvaisShop(); }
        return match ($path) {
            '/dashboard/concurrents/concurrent' => wr_concurrents_concurrent($b, $shop),
            '/dashboard/concurrents/element' => wr_concurrents_element($b, $shop),
            '/dashboard/concurrents/supprimer' => wr_concurrents_supprimer($b, $shop),
            '/dashboard/concurrents/releve' => wr_concurrents_releve($b, $shop),
            '/dashboard/concurrents/photo' => wr_concurrents_photo($b, $shop),
            '/dashboard/concurrents/photo/retirer' => wr_concurrents_photo_retirer($b, $shop),
            default => tfaErreur(404, 'route inconnue'),
        };
    }
    return tfaErreur(404, 'route inconnue');
}
