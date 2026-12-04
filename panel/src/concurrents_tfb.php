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
    $s = str_replace([' ', ','], ['', '.'], pclTexte($v));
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

/** Un prix relevé, réduit à ce que l'écran montre. */
function cnqElement(array $i): array
{
    $prix = is_numeric($i['price'] ?? null) ? round((float) $i['price'], 2) : null;
    $promo = !empty($i['is_promo']) && is_numeric($i['promo_price'] ?? null) ? round((float) $i['promo_price'], 2) : null;
    return ['id' => (int) ($i['id'] ?? 0), 'nom' => cnqNomVu(pclTexte($i['name_raw'] ?? ''))[0], 'prix' => $prix, 'promo' => $promo,
        'unite' => pclTexte($i['unit_type'] ?? '') ?: null, 'taille' => is_numeric($i['unit_size'] ?? null) ? (float) $i['unit_size'] : null,
        'monProduit' => pclTexte($i['my_product_name'] ?? '') ?: null, 'notes' => mb_substr(cnqNotes(pclTexte($i['notes'] ?? ''))[0], 0, 160)];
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
    return ['ok' => true, 'observation' => ['id' => $id, 'date' => cnqDate($x['o']['observed_at'] ?? null), 'notes' => $n, 'concurrent' => (int) $x['c']['id'],
        'concurrentNom' => pclTexte($x['c']['name'] ?? '')], 'elements' => $items, 'magasin' => tfaAvecMagasin()];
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

/** POST /dashboard/concurrents/element {observation, id, nom, prix, promo} */
function wr_concurrents_element(array $b, int $shop): array
{
    $oid = is_numeric($b['observation'] ?? null) ? (int) $b['observation'] : 0; $id = is_numeric($b['id'] ?? null) ? (int) $b['id'] : 0;
    $nom = mb_substr(pclTexte($b['nom'] ?? ''), 0, 150);
    $prix = cnqNombre($b['prix'] ?? null); $promo = cnqNombre($b['promo'] ?? null);
    if ($oid < 1 || $id < 1 || $nom === '') { return tfaErreur(400, 'Le relevé, le prix et le nom du produit vu sont attendus.'); }
    if ($prix === null || $prix === false || $prix <= 0 || $prix > 10000) { return tfaErreur(422, 'Le prix : un montant plus grand que 0.'); }
    if ($promo === false || ($promo !== null && ($promo <= 0 || $promo > $prix))) { return tfaErreur(422, 'Le prix promo : plus grand que 0 et pas plus que le prix.'); }
    if (($x = cnqBon($shop, 'la correction des prix relevés')) !== null) { return $x; }
    [$x, $err] = cnqObservation($shop, $oid);
    if ($x === null) { return $err; }
    $el = null;
    foreach (achListe($x['o']['items'] ?? []) as $i) { if ((int) ($i['id'] ?? 0) === $id) { $el = $i; break; } }
    if ($el === null) { return tfaErreur(404, 'Ce prix n’est pas (ou plus) dans ce relevé.'); }
    $tag = cnqNomVu(pclTexte($el['name_raw'] ?? ''))[1];
    $corps = ['name_raw' => $tag !== '' ? $nom . ' ' . $tag : $nom, 'price' => round($prix, 2), 'is_promo' => $promo !== null ? 1 : 0, 'promo_price' => $promo !== null ? round($promo, 2) : null];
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
            default => tfaErreur(404, 'route inconnue'),
        };
    }
    return tfaErreur(404, 'route inconnue');
}
