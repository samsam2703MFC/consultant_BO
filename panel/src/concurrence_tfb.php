<?php
declare(strict_types=1);

/**
 * Vendre › Concurrence, la page resserrée (29/12/2026, Sam : « Coder la page », maquette « concurrence-compacte ») : une
 * ligne par produit du magasin qui a au moins un prix de concurrent, les photos, et l'A4.
 *
 *   ccrLignes()       le comparatif (fonction pure), rendu dans `comparatif` par GET /benchmarks/magasin et repris par l'A4 :
 *                     un seul calcul pour l'écran et le papier.
 *   GET  /dashboard/concurrents/nos-photos?shop=&produits=1,2   nos photos : celles des recettes de TF Buddy
 *   GET  /dashboard/concurrents/photos?shop=                    les photos ajoutées au dashboard (la nôtre : concurrent 0)
 *   GET  /dashboard/concurrents/photo?shop=&id=                 une photo (sort le fichier)
 *   POST /dashboard/concurrents/photo {shop, produit, concurrent, data}      une par produit et par enseigne, la nouvelle remplace
 *   POST /dashboard/concurrents/photo/retirer {shop, id}
 *   GET  /dashboard/concurrents/document?shop=&groupe=          l'A4 (gabarit des documents, doc_magasin.php)
 *
 * TF Buddy n'a pas de photo pour un prix relevé : elles sont gardées au cockpit, table `panel_concurrent_photo` et dossier
 * privé (jamais dans public/). Écrire demande le compte TF Buddy du magasin, comme les relevés.
 *
 * Les règles du comparatif :
 *   - un prix rattaché à un produit du magasin dans TF Buddy ne compte que pour lui ; un prix non rattaché se retrouve par
 *     son nom (CO_REGLES, sinon tous les mots), sans mélanger les genres : « Salade italienne » n'est pas notre « Italien ».
 *     Deux produits du magasin au même nom : seul le rattachement compte ;
 *   - un prix par enseigne, le dernier vu, promo comprise ; hors supermarchés ;
 *   - un prix de plus de CCR_ANS_MAX ans se montre en gris et ne compte pas ;
 *   - le prix du milieu est la médiane des enseignes ; le rang compte le magasin (1 = le moins cher).
 * Cougnou et galette des rois se comparent au kilo ou au diamètre : ils ont leur onglet, pas de ligne ici.
 */

const CCR_ANS_MAX = 3;
const CCR_GROUPES = ['sandwiches' => 'Sandwiches', 'salades' => 'Salades', 'plats' => 'Plats', 'boulangerie' => 'Boulangerie', 'patisserie' => 'Pâtisserie', 'autres' => 'Autres'];
/** Les mots qui disent un genre de produit : un relevé qui en porte un que notre produit n'a pas n'est pas le même produit. */
const CCR_GENRES = ['salade', 'soupe', 'potage', 'quiche', 'tarte', 'tartelette', 'wrap', 'wrapp', 'pizza', 'plateau', 'mini', 'tartare', 'pate', 'pates', 'poke', 'bowl', 'lasagne', 'panini', 'croissant',
    'gratin', 'cake', 'buche', 'cookie', 'confiture', 'glace', 'sauce', 'croque', 'burger', 'bagel', 'eclair', 'mousse', 'entremet', 'muffin', 'donut', 'beignet', 'vol', 'boulet', 'boulette', 'sandwich', 'baguette', 'pain',
    'croute', 'gaufre', 'crepe', 'brioche', 'couque', 'cougnou', 'cougnolle', 'galette', 'frangipane', 'menu', 'formule'];

/** Le groupe (l'onglet) d'une catégorie de TF Buddy. Fonction pure. */
function ccrGroupe(string $cat): string
{
    $n = coNorm($cat);
    return match (true) {
        (bool) preg_match('/sandw|wrap|panini|bagel/', $n) => 'sandwiches',
        (bool) preg_match('/salade|poke/', $n) => 'salades',
        (bool) preg_match('/\bplats?\b|soupe|quiche|assiette|lasagne/', $n) => 'plats',
        (bool) preg_match('/patiss|tarte|entremet|dessert|mignard|cake|biscuit|cookie|financier|croute|tartis|tartoc/', $n) => 'patisserie',
        (bool) preg_match('/pain|boulang|viennois/', $n) => 'boulangerie',
        default => 'autres',
    };
}

/** Deux mots sont le même à la terminaison près (italien, italienne ; boulette, boulettes). */
function ccrMemeMot(string $a, string $b): bool
{
    if ($a === $b) { return true; }
    [$c, $l] = strlen($a) <= strlen($b) ? [$a, $b] : [$b, $a];
    return strlen($c) >= 4 && str_starts_with($l, $c) && strlen($l) - strlen($c) <= 3;
}

/** Les genres que porte un texte normalisé (CCR_GENRES, au singulier). */
function ccrGenres(array $mots): array
{
    $g = [];
    foreach ($mots as $w) {
        $s = rtrim($w, 's');
        if (in_array($s, CCR_GENRES, true) || in_array($w, CCR_GENRES, true)) { $g[$s] = true; }
        if (str_starts_with($w, 'sandw')) { $g['sandwich'] = true; }
    }
    return array_keys($g);
}

/** Ce qu'il faut d'un produit pour le retrouver par son nom ; null : le rattachement seul (nom en double, produit de fête). */
function ccrCle(array $p): ?array
{
    $n = coNorm((string) $p['nom']);
    if ($n === '' || preg_match('/cougn|galette|frangipane/', $n)) { return null; }
    foreach (CO_REGLES as [$nous, $oui, $non]) { if (preg_match($nous, $n)) { return ['n' => $n, 'regle' => [$oui, $non]]; } }
    $mots = coMots((string) $p['nom']);
    $genres = ccrGenres(explode(' ', $n . ' ' . coNorm((string) ($p['cat'] ?? ''))));
    // Un nom fait de genres seulement (« Quiches ») ne reprend pas toutes les quiches : le nom doit être le même.
    $propres = array_values(array_filter($mots, static fn ($w) => ccrGenres([$w]) === []));
    return ['n' => $n, 'mots' => $mots, 'genres' => $genres, 'exact' => $propres === []];
}

/** Le relevé (nom normalisé) est-il ce produit ? Fonction pure. */
function ccrParNom(array $cle, string $rn): bool
{
    if ($rn === '' || preg_match('/cougn|galette|frangipane|plateau/', $rn) && !preg_match('/plateau/', $cle['n'])) { return false; }
    if (isset($cle['regle'])) { return (bool) preg_match($cle['regle'][0], $rn) && !preg_match($cle['regle'][1], $rn); }
    $R = explode(' ', $rn);
    if ($cle['exact']) { return ccrMemeMot($cle['n'], $rn); }
    foreach ($cle['mots'] as $w) {
        $vu = false;
        foreach ($R as $r) { if (ccrMemeMot($w, $r)) { $vu = true; break; } }
        // « Sandwich » dans notre nom : le relevé peut ne pas le redire. « Salade » ou « tartare », si : « Italien » seul est le sandwich.
        if (!$vu && !str_starts_with($w, 'sandw')) { return false; }
    }
    return array_diff(ccrGenres($R), $cle['genres']) === [];
}

/**
 * Le comparatif. Fonction pure.
 * @param array $produits [{id, nom, cat, prixTtc}] · @param array $releves ceux de GET /benchmarks/magasin
 * @param array<int,string> $villes concurrentId → ville · @param array<int,string> $poids id produit → « 350 g »
 * @return array [{id, nom, cat, groupe, prix, poids, milieu, ecart, rang, sur, min, chez, prixVus: [{…, compte, vieux}]}]
 */
function ccrLignes(array $produits, array $releves, array $villes, array $poids, string $jour): array
{
    $limite = (new DateTimeImmutable($jour))->modify('-' . CCR_ANS_MAX . ' years')->format('Y-m-d');
    $P = []; $noms = [];
    foreach ($produits as $p) {
        $prix = is_numeric($p['prixTtc'] ?? null) ? round((float) $p['prixTtc'], 2) : 0.0;
        if ((int) ($p['id'] ?? 0) <= 0 || $prix <= 0) { continue; }
        $n = coNorm((string) $p['nom']);
        if (preg_match('/cougn|galette/', $n)) { continue; }
        $P[(int) $p['id']] = ['p' => $p, 'prix' => $prix, 'n' => $n, 'R' => []];
        $noms[$n] = ($noms[$n] ?? 0) + 1;
    }
    $cles = [];
    foreach ($P as $id => $x) { if ($noms[$x['n']] === 1 && ($c = ccrCle($x['p'])) !== null) { $cles[$id] = $c; } }
    foreach ($releves as $r) {
        if (coEstGms($r) || strtolower((string) ($r['type'] ?? '')) === 'market') { continue; }
        $v = (float) ($r['promo'] ?? 0) > 0 ? (float) $r['promo'] : (float) ($r['prix'] ?? 0);
        if ($v <= 0) { continue; }
        $r['v'] = round($v, 2);
        $lie = (int) ($r['monProduit'] ?? 0);
        if ($lie > 0 && isset($P[$lie])) { $P[$lie]['R'][] = $r + ['lie' => true]; continue; }
        $rn = coNorm((string) ($r['produit'] ?? ''));
        foreach ($cles as $id => $c) { if (ccrParNom($c, $rn)) { $P[$id]['R'][] = $r + ['lie' => false]; } }
    }
    $out = [];
    foreach ($P as $id => $x) {
        if ($x['R'] === []) { continue; }
        // Un prix par enseigne : le dernier vu, rattaché d'abord, puis le nom le plus court (« Club » avant « Club petit »).
        usort($x['R'], static fn ($a, $b) => strcmp((string) $b['vuLe'], (string) $a['vuLe']) ?: ($b['lie'] <=> $a['lie']) ?: strlen((string) $a['produit']) <=> strlen((string) $b['produit']));
        $vus = []; $V = [];
        foreach ($x['R'] as $r) {
            $k = (string) ($r['concurrentId'] ?? '') ?: coNorm((string) $r['concurrent']);
            if (isset($vus[$k]) && $vus[$k] !== (string) $r['vuLe']) { continue; }   // un relevé plus ancien de la même enseigne
            $vieux = (string) $r['vuLe'] !== '' && (string) $r['vuLe'] < $limite;
            $t = (float) ($r['taille'] ?? 0); $u = (string) ($r['unite'] ?? '');
            $V[] = ['id' => (int) ($r['id'] ?? 0), 'observation' => (int) ($r['observation'] ?? 0), 'concurrentId' => (int) ($r['concurrentId'] ?? 0), 'nom' => (string) $r['concurrent'],
                'ville' => (string) ($villes[(int) ($r['concurrentId'] ?? 0)] ?? ''), 'produit' => (string) $r['produit'], 'prix' => $r['v'], 'promo' => (float) ($r['promo'] ?? 0) > 0,
                'poids' => $t > 0 && in_array($u, ['g', 'kg', 'cm'], true) ? ($u === 'cm' ? 'Ø ' : '') . ccrNombre($t) . ' ' . $u : '', 'vuLe' => (string) $r['vuLe'],
                'vieux' => $vieux, 'compte' => !$vieux && !isset($vus[$k]), 'lie' => $r['lie']];
            $vus[$k] = (string) $r['vuLe'];
        }
        usort($V, static fn ($a, $b) => $a['prix'] <=> $b['prix'] ?: strcmp($a['nom'], $b['nom']));
        $C = array_values(array_filter($V, static fn ($v) => $v['compte']));
        $m = coMediane(array_column($C, 'prix'));
        $cat = trim((string) ($x['p']['cat'] ?? ''));
        $out[] = ['id' => $id, 'nom' => trim((string) $x['p']['nom']), 'cat' => $cat, 'groupe' => ccrGroupe($cat), 'prix' => $x['prix'], 'poids' => (string) ($poids[$id] ?? ''),
            'milieu' => $m, 'ecart' => $m ? round(($x['prix'] - $m) / $m * 100, 1) : null,
            'rang' => $C ? 1 + count(array_filter($C, static fn ($v) => $v['prix'] < $x['prix'] - 0.001)) : null, 'sur' => $C ? count($C) + 1 : null,
            'min' => $C[0]['prix'] ?? null, 'chez' => $C[0]['nom'] ?? '', 'prixVus' => $V];
    }
    usort($out, static fn ($a, $b) => strcoll(coNorm($a['nom']), coNorm($b['nom'])));
    return $out;
}

function ccrNombre(float $v): string { return str_replace('.', ',', (string) round($v, 3)); }

/** Le comparatif du magasin, avec les relevés déjà lus ; null si ses produits ne se lisent pas. */
function ccrComparatif(int $shop, array $releves, array $concurrents): ?array
{
    if (!function_exists('pmProduits') || !function_exists('coEstGms')) { return null; }
    try { $P = pmProduits($shop); } catch (Throwable $e) { $P = null; }
    if ($P === null) { return null; }
    $poids = [];
    try {
        foreach (PanelApi::produitsDisponibles($shop) as $l) {
            $g = $l['single_weight'] ?? null;
            if (is_numeric($g) && (float) $g > 0 && isset($l['id'])) { $poids[(int) $l['id']] = ccrNombre((float) $g) . ' g'; }
        }
    } catch (Throwable $e) { $poids = []; }
    $villes = [];
    foreach ($concurrents as $c) { $villes[(int) $c['id']] = (string) ($c['ville'] ?? ''); }
    return ccrLignes($P, $releves, $villes, $poids, cnqAujourdhui());
}

/* ── Les photos ─────────────────────────────────────────────────────────────────────────────────────────────────── */

const CCR_PHOTO_OCTETS = 6 * 1024 * 1024;

function ccrTable(): void
{
    static $fait = false;
    if ($fait) { return; }
    Db::exec('CREATE TABLE IF NOT EXISTS panel_concurrent_photo (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, shop_id INT UNSIGNED NOT NULL,'
        . ' concurrent_id INT UNSIGNED NOT NULL DEFAULT 0, produit_id INT UNSIGNED NOT NULL, fichier VARCHAR(40) NOT NULL, mime VARCHAR(20) NOT NULL,'
        . ' cree_le DATETIME NOT NULL, UNIQUE KEY u_photo (shop_id, produit_id, concurrent_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $fait = true;
}

/** Le dossier privé des photos (celui du cockpit, sous-dossier `concurrents`). */
function ccrDossier(): string
{
    $cfg = method_exists('Db', 'config') ? (string) (Db::config()['prive'] ?? '') : '';
    foreach (array_filter([$cfg, getenv('COCKPIT_PRIVE') ?: '', '/var/lib/consulant_bo/prive', dirname(__DIR__, 2) . '/var/prive']) as $c) {
        $f = rtrim($c, '/') . '/concurrents';
        if ((is_dir($f) || @mkdir($f, 0700, true)) && is_writable($f)) { return $f; }
    }
    throw new RuntimeException('aucun dossier privé où ranger les photos');
}

/** Une image envoyée en data-URL : [octets, mime, extension] ou un message. Fonction pure. */
function ccrImageLue(mixed $data): array|string
{
    if (!is_string($data) || !preg_match('#^data:image/(?:jpeg|png|webp);base64,([A-Za-z0-9+/=\s]+)$#', $data, $m)) { return 'Une photo JPEG, PNG ou WebP est attendue.'; }
    $bin = base64_decode($m[1], true);
    if ($bin === false || strlen($bin) < 64) { return 'La photo ne se lit pas.'; }
    if (strlen($bin) > CCR_PHOTO_OCTETS) { return 'La photo est trop lourde (6 Mo au plus).'; }
    $i = @getimagesizefromstring($bin);
    $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$i['mime'] ?? ''] ?? null;
    return $ext === null ? 'La photo ne se lit pas (JPEG, PNG ou WebP).' : [$bin, (string) $i['mime'], $ext];
}

function ep_concurrents_nos_photos(int $shop): array
{
    $ids = array_slice(array_values(array_unique(array_filter(array_map('intval', explode(',', (string) ($_GET['produits'] ?? ''))), static fn ($i) => $i > 0))), 0, 150);
    if ($ids === []) { return ['ok' => true, 'photos' => new stdClass()]; }
    @set_time_limit(60);
    $out = [];
    foreach (PanelApi::productPhotos($ids, $shop) as $id => $x) { if (is_string($x['url'] ?? null) && achUrlSure($x['url']) !== null) { $out[(string) $id] = $x['url']; } }
    return ['ok' => true, 'photos' => $out === [] ? new stdClass() : $out];
}

function ep_concurrents_photos(int $shop): array
{
    ccrTable();
    return ['ok' => true, 'photos' => array_map(static fn ($r) => ['id' => (int) $r['id'], 'concurrent' => (int) $r['concurrent_id'], 'produit' => (int) $r['produit_id']],
        Db::rows('SELECT id, concurrent_id, produit_id FROM panel_concurrent_photo WHERE shop_id = ? ORDER BY id', [$shop]))];
}

function wr_concurrents_photo(array $b, int $shop): array
{
    $pid = is_numeric($b['produit'] ?? null) ? (int) $b['produit'] : 0;
    $cid = is_numeric($b['concurrent'] ?? null) ? (int) $b['concurrent'] : -1;
    if ($pid <= 0 || $cid < 0) { return tfaErreur(400, 'Le produit et l’enseigne sont attendus.'); }
    $im = ccrImageLue($b['data'] ?? null);
    if (is_string($im)) { return tfaErreur(422, $im); }
    if (($x = cnqBon($shop, 'une photo')) !== null) { return $x; }
    if ($cid > 0) {
        [$L, $r] = cnqListe($shop);
        if ($L === null) { return achEchec($r, 'les concurrents du magasin'); }
        if (cnqDuMagasin($L, $cid) === null) { return tfaErreur(404, 'Ce concurrent n’est pas (ou plus) celui de ce magasin.'); }
    }
    ccrTable();
    $dos = ccrDossier();
    $nom = bin2hex(random_bytes(12)) . '.' . $im[2];
    if (@file_put_contents($dos . '/' . $nom, $im[0]) === false) { return tfaErreur(500, 'La photo n’a pas pu être gardée.'); }
    @chmod($dos . '/' . $nom, 0600);
    $cle = [$shop, $pid, $cid];
    $avant = Db::row('SELECT fichier FROM panel_concurrent_photo WHERE shop_id = ? AND produit_id = ? AND concurrent_id = ?', $cle);
    // Le numéro change avec la photo : le navigateur ne resert pas l'ancienne.
    Db::exec('DELETE FROM panel_concurrent_photo WHERE shop_id = ? AND produit_id = ? AND concurrent_id = ?', $cle);
    Db::exec('INSERT INTO panel_concurrent_photo (shop_id, produit_id, concurrent_id, fichier, mime, cree_le) VALUES (?,?,?,?,?,?)', [...$cle, $nom, $im[1], date('Y-m-d H:i:s')]);
    if ($avant !== null) { @unlink($dos . '/' . basename((string) $avant['fichier'])); }
    return ep_concurrents_photos($shop);
}

function wr_concurrents_photo_retirer(array $b, int $shop): array
{
    $id = is_numeric($b['id'] ?? null) ? (int) $b['id'] : 0;
    if ($id <= 0) { return tfaErreur(400, 'La photo est attendue.'); }
    if (($x = cnqBon($shop, 'le retrait d’une photo')) !== null) { return $x; }
    ccrTable();
    $p = Db::row('SELECT fichier FROM panel_concurrent_photo WHERE id = ? AND shop_id = ?', [$id, $shop]);
    if ($p === null) { return tfaErreur(404, 'Cette photo n’est plus là.'); }
    Db::exec('DELETE FROM panel_concurrent_photo WHERE id = ? AND shop_id = ?', [$id, $shop]);
    @unlink(ccrDossier() . '/' . basename((string) $p['fichier']));
    return ep_concurrents_photos($shop);
}

/** GET /dashboard/concurrents/photo?shop=&id= — sort le fichier, puis exit (index.php). */
function ep_concurrents_photo(): void
{
    $p = null; $f = '';
    try {
        ccrTable();
        $p = Db::row('SELECT fichier, mime FROM panel_concurrent_photo WHERE id = ? AND shop_id = ?', [(int) ($_GET['id'] ?? 0), achShop()]);
        $f = $p !== null ? ccrDossier() . '/' . basename((string) $p['fichier']) : '';
    } catch (Throwable $e) { $p = null; }
    if ($p === null || !is_file($f)) { http_response_code(404); header('Content-Type: application/json; charset=utf-8'); echo json_encode(['error' => 'photo introuvable']); exit; }
    header('Content-Type: ' . (in_array($p['mime'], ['image/jpeg', 'image/png', 'image/webp'], true) ? $p['mime'] : 'application/octet-stream'));
    header('Content-Length: ' . filesize($f));
    header('Cache-Control: private, max-age=86400');
    header('X-Content-Type-Options: nosniff');
    header("Content-Security-Policy: default-src 'none'; sandbox");
    readfile($f);
    exit;
}

/* ── L'A4 ───────────────────────────────────────────────────────────────────────────────────────────────────────── */

/** Le corps de l'A4 : une ligne par produit, groupé comme les onglets, le plus vendu d'abord. Fonction pure. */
function ccrDocCorps(array $lignes, array $ventes, string $groupe): string
{
    $eur = static fn (?float $v): string => $v === null ? '–' : number_format($v, 2, ',', ' ') . ' €';
    $pc = static fn (?float $v): string => $v === null ? '–' : ((int) round($v) > 0 ? '+ ' : ((int) round($v) < 0 ? '− ' : '')) . abs((int) round($v)) . ' %';
    usort($lignes, static fn ($a, $b) => ($ventes[$b['id']] ?? 0) <=> ($ventes[$a['id']] ?? 0));
    $T = [];
    foreach (CCR_GROUPES as $g => $lib) {
        $L = array_filter($lignes, static fn ($x) => $x['groupe'] === $g);
        if ($L === [] || ($groupe !== '' && $groupe !== $g)) { continue; }
        $T[] = ['groupe' => $lib];
        foreach ($L as $x) {
            $e = $x['ecart'];
            $T[] = [$x['nom'], $eur($x['prix']), $eur($x['milieu']), ['t' => $pc($e)] + ($e !== null && $e > 5 ? ['c' => 'att'] : ($e !== null && $e < -5 ? ['c' => 'ok'] : [])),
                $x['rang'] === null ? '–' : $x['rang'] . ' / ' . $x['sur'], $eur($x['min']), $x['chez'] !== '' ? $x['chez'] : '–'];
        }
    }
    return dmTable([['Produit', ''], ['Nous', 'num', 18], ['Milieu', 'num', 18], ['Écart', 'num', 16], ['Rang', 'num', 16], ['Min.', 'num', 18], ['Chez', '', 32]], $T, 'Aucun prix de concurrent relevé.')
        . '<p class="note">Milieu : la médiane des enseignes, promo comprise, hors supermarchés. Rang 1 : le moins cher.</p>';
}

/** GET /dashboard/concurrents/document?shop=&groupe= — sort le PDF, puis exit (index.php). */
function ep_concurrents_document(): void
{
    $non = static function (int $code, string $msg): void { http_response_code($code); header('Content-Type: application/json; charset=utf-8'); echo json_encode(['error' => $msg], JSON_UNESCAPED_UNICODE); exit; };
    $shop = achShop();
    $g = (string) ($_GET['groupe'] ?? '');
    if ($shop <= 0 || ($g !== '' && !isset(CCR_GROUPES[$g]))) { $non(400, 'document inconnu'); }
    @set_time_limit(300);
    $format = $_GET;
    // Les mêmes lectures que l'écran, par leur cache : le papier dit ce que l'écran montre.
    $lire = static function (string $path, array $q) use ($format): array {
        $_GET = $q + ['_cache' => '900'];
        try { $r = function_exists('routeGardee') ? routeGardee('GET', $path) : []; } catch (Throwable $e) { $r = []; } finally { $_GET = $format; }
        return is_array($r) ? $r : [];
    };
    $D = $lire('/benchmarks/magasin', ['shop' => (string) $shop]);
    if (!is_array($D['comparatif'] ?? null)) { $non(502, 'TF Buddy ne rend pas les prix des concurrents.'); }
    $ventes = [];
    foreach ((array) ($lire('/analyse/produits', ['mois' => '3'])['produits'] ?? []) as $p) { $ventes[(int) ($p['pid'] ?? 0)] = (float) ($p['total'] ?? 0); }
    http_response_code(200);
    $m = dmMagasin($shop);
    $titre = 'Nos prix face aux concurrents';
    dmSortie(dmDoc(['lang' => 'fr', 'type' => $titre, 'refs' => dmCourt($m) . ' · ' . ($g === '' ? 'tous les produits' : CCR_GROUPES[$g]) . ' · ' . date('d/m/Y'),
        'corps' => ccrDocCorps($D['comparatif'], $ventes, $g), 'pied' => dmPied($m, $titre, 'fr'), 'css' => '.t td{padding-top:3px;padding-bottom:3px}.t .grp td{padding-top:8px}.hd{margin-bottom:8px}']),
        dmFichier('Prix-concurrents', dmCourt($m), $g, date('Y-m-d')), dmPied($m, $titre, 'fr'), 'fr');
}
