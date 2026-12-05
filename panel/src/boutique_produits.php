<?php
declare(strict_types=1);

require_once __DIR__ . '/tfb_appel.php';

/**
 * Dashboard magasin › Marketing › Boutique en ligne › PRODUITS (05/12/2026 ; Sam : « comment je supprime des produits du
 * webshop ? », puis, devant la maquette `panel/docs/maquettes/webshop-produits/` : « parfait, code it »).
 *
 * Un seul tableau, catégorie › produits : ce que le magasin vend, ce que le réseau a réglé pour tous les magasins (gamme,
 * obligatoire, Webshop, Retrait, Bureau : en lecture, « un magasin n'écrit pas les réglages du réseau »), et le seul
 * réglage que TF Buddy tient par magasin, « En vente ici » (`sale_enabled`), qui coupe la caisse et le webshop ensemble.
 * Un produit obligatoire (`is_mandatory_assortment` du modèle de la semaine) reste en vente : son interrupteur est grisé
 * à l'écran et la coupure est refusée ici.
 *
 * LA RÈGLE DE CE MODULE : UN MAGASIN NE COUPE QUE LUI (Sam : « fais tous les tests pour être sûr que si un magasin retire
 * son produit tous les magasins ne retirent pas leur produit »).
 *   1. Une seule route d'écriture, `PATCH /shops/{magasin}/products/{produit}`, et un seul corps, `{"sale_enabled": 0|1}`,
 *      bâti ici (bqpCorpsVente) : rien de ce qu'envoie le navigateur n'y entre. Le contrat de TF Buddy dit de cette route
 *      « any non-null max_portion_price selects updateMaxPriceForAll and ignores the path shop, forwarding the full body to
 *      EVERY shop » : un `max_portion_price` à côté de `sale_enabled` couperait la vente partout. Il n'y est jamais.
 *      `PATCH /products/{id}/sale-availability` (la liste des magasins qui vendent, « disables every unselected shop »)
 *      et `PATCH /products/{id}` (les réglages du réseau) ne sont jamais appelées d'ici.
 *   2. Le magasin est celui de la session (la garde d'accès) ET celui du jeton TF Buddy (btqBonMagasin, fait par btqRoute) :
 *      TF Buddy ne compare pas le magasin du chemin à celui du jeton.
 *   3. L'état du produit dans les autres magasins est lu AVANT (sans lui, rien n'est écrit) et APRÈS. Si un autre magasin a
 *      changé, le cockpit le remet dans son état d'avant avec ses propres comptes, l'écrit au journal et le dit à l'écran.
 *   4. Un magasin ne rouvre que ce qu'il a lui-même coupé d'ici (`panel_vente_coupee`) : ce que le réseau a fermé pour ce
 *      magasin reste au réseau.
 * Essai réel sur TF Buddy : `panel/tools/essai_vente_magasin.php` ; sans réseau : `php panel/bin/tests_boutique_produits.php`.
 *
 *   GET  /dashboard/boutique/produits?shop=          le tableau
 *   POST /dashboard/boutique/produits/vente          {id, vendre: true|false, confirme}
 */

/** Les refus nommés de TF Buddy sur cette écriture. */
const BQP_ERREURS = [
    'SHOP_NOT_FOUND' => 'TF Buddy ne connaît pas ce magasin',
    'FAILED_UPDATE_PRODUCT' => 'TF Buddy n’a pas enregistré le changement',
    'FAILED_INSERT_PRODUCT' => 'TF Buddy n’a pas enregistré le changement',
];

function ensureVenteCoupee(): void
{
    static $fait = false;
    if ($fait) { return; }
    Db::exec('CREATE TABLE IF NOT EXISTS panel_vente_coupee ('
        . 'shop_id VARCHAR(16) NOT NULL,'
        . 'produit_id INT UNSIGNED NOT NULL,'
        . 'produit VARCHAR(190) NOT NULL,'
        . 'categorie VARCHAR(190) NOT NULL,'
        . 'categorie_id INT UNSIGNED NOT NULL DEFAULT 0,'
        . 'prix DECIMAL(10,2) NULL,'               // le prix TTC lu à la coupure, pour la ligne grisée du tableau
        . 'coupe_le DATETIME NOT NULL,'
        . 'coupe_par VARCHAR(120) NULL,'
        . 'PRIMARY KEY (shop_id, produit_id)'
        . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $fait = true;
}

/* ── Les formes (fonctions pures) ───────────────────────────────────────────────────────────────────────────────── */

/** LE corps de l'écriture : un champ, jamais un autre (voir la règle 1 de l'en-tête). */
function bqpCorpsVente(bool $vendre): array { return ['sale_enabled' => $vendre ? 1 : 0]; }

/** LA route de l'écriture : le produit DANS le magasin. */
function bqpCheminVente(int $shop, int $pid): string { return '/shops/' . $shop . '/products/' . $pid; }

/** Le nom d'une gamme, dit simplement : sans pictogramme, sans « Gamme » devant. */
function bqpNomGamme(string $nom): string
{
    $n = trim((string) preg_replace('/\s+/u', ' ', (string) preg_replace('/[^\p{L}\p{N}\s&\'’.,()\/+-]/u', '', $nom)));
    return trim((string) preg_replace('/^Gamme\s+/iu', '', $n));
}

/**
 * La gamme en cours d'un produit, parmi ses périodes de vente : celle de saison si une couvre aujourd'hui (avec sa fin,
 * « JJ/MM »), sinon la gamme de toute l'année. → ['nom' => …, 'fin' => 'JJ/MM' | null] ; nom vide sans période en cours.
 */
function bqpGamme($periodes, string $auj): array
{
    $saison = null; $toujours = null;
    foreach (is_array($periodes) ? $periodes : [] as $x) {
        if (!is_array($x)) { continue; }
        $p = pdtPeriode($x, $auj);
        if (!$p['enCours']) { continue; }
        // Une gamme de toute l'année : récurrente du 01/01 au 31/12, ou une période sans retour qui dure plus d'un an.
        $longue = !$p['recurrente'] && $p['du'] !== null && $p['au'] !== null && (strtotime($p['au']) - strtotime($p['du'])) > 366 * 86400;
        if ($p['toujours'] || $longue || preg_match('/standard/iu', $p['nom'])) { $toujours ??= $p; } else { $saison ??= $p; }
    }
    $g = $saison ?? $toujours;
    if ($g === null) { return ['nom' => '', 'fin' => null]; }
    $fin = null;
    if ($g === $saison && $g['au'] !== null && preg_match('/(\d{2})-(\d{2})$/', $g['au'], $m)) { $fin = $m[2] . '/' . $m[1]; }
    return ['nom' => bqpNomGamme($g['nom']), 'fin' => $fin];
}

/** Les produits obligatoires du modèle de la semaine : [id => true] ; null si le modèle ne se lit pas. */
function bqpObligatoires($corps): ?array
{
    $o = ptfObjet($corps, 'products');
    if ($o === null || !is_array($o['products'])) { return null; }
    $O = [];
    foreach ($o['products'] as $p) {
        if (is_array($p) && !empty($p['is_mandatory_assortment']) && (int) ($p['id_product'] ?? 0) > 0) { $O[(int) $p['id_product']] = true; }
    }
    return $O;
}

/** Une ligne du tableau, depuis un produit de `/shops/{s}/products/available?include=webshop,availability_periods`. */
function bqpProduit(array $p, ?array $oblig, string $auj): array
{
    $id = (int) ($p['id'] ?? 0);
    $prix = pdtNb($p['portion_price_gross'] ?? $p['portion_price'] ?? null);
    $g = bqpGamme($p['availability_periods'] ?? null, $auj);
    return ['id' => $id, 'nom' => pclTexte($p['name'] ?? '') ?: 'produit n° ' . $id, 'cat' => pclTexte($p['category_name'] ?? '') ?: 'sans catégorie',
        'idCat' => (int) ($p['id_category'] ?? 0), 'prix' => $prix !== null && $prix > 0 ? round($prix, 2) : null, 'gamme' => $g['nom'], 'fin' => $g['fin'],
        // null : le modèle de la semaine ne s'est pas lu, on ne sait pas.
        'obligatoire' => $oblig === null ? null : isset($oblig[$id]),
        'webshop' => !empty($p['webshop_active']), 'retrait' => !empty($p['click_and_collect']), 'bureau' => !empty($p['office_delivery']), 'ici' => true];
}

/**
 * L'état d'un produit dans le réseau, depuis `GET /products/{id}/sale-availability` (lu en production le 05/12/2026 :
 * `[{id, representative_name, name, sale_enabled}]`). → [magasin => en vente ?] ; null si la forme n'est pas celle-là ou
 * si le magasin demandé n'y est pas.
 */
function bqpEtatDe($corps, int $shop): ?array
{
    $E = [];
    foreach (achListe($corps) as $x) {
        $s = (int) ($x['id'] ?? $x['shop_id'] ?? $x['id_shop'] ?? 0);
        if ($s <= 0 || !array_key_exists('sale_enabled', $x) || !is_numeric($x['sale_enabled'])) { return null; }
        $E[$s] = (int) $x['sale_enabled'] === 1;
    }
    return isset($E[$shop]) && count($E) >= 1 ? $E : null;
}

/** Les AUTRES magasins dont l'état a changé entre deux lectures : [magasin => l'état d'avant]. Un magasin disparu compte. */
function bqpAutresChanges(array $avant, ?array $apres, int $shop): array
{
    $C = [];
    foreach ($avant as $s => $v) {
        if ((int) $s === $shop) { continue; }
        if ($apres === null || !array_key_exists($s, $apres) || $apres[$s] !== $v) { $C[(int) $s] = $v; }
    }
    return $C;
}

/** Le nom court d'un magasin (« Atelier by Max & Sandra - Gosselies » → « Gosselies »). */
function bqpCourt(string $nom): string { $p = explode(' - ', $nom); return trim((string) end($p)); }

/* ── Les lectures ───────────────────────────────────────────────────────────────────────────────────────────────── */

/** Le nom court du magasin et le nombre de magasins du réseau, tels que le cockpit les connaît. */
function bqpReseau(int $shop): array
{
    $M = function_exists('accesMagasins') ? accesMagasins() : [];
    $nom = isset($M[(string) $shop]) ? bqpCourt((string) $M[(string) $shop]) : '';
    return ['nom' => $nom !== '' ? $nom : null, 'n' => count($M) > 1 ? count($M) : null];
}

/** Les produits que ce magasin a coupés d'ici : [id => ligne de panel_vente_coupee]. Sans la table, aucun. */
function bqpCoupes(int $shop): array
{
    try {
        ensureVenteCoupee();
        $C = [];
        foreach (Db::rows('SELECT produit_id, produit, categorie, categorie_id, prix, coupe_le, coupe_par FROM panel_vente_coupee WHERE shop_id = ? ORDER BY categorie, produit', [(string) $shop]) as $r) {
            $C[(int) $r['produit_id']] = $r;
        }
        return $C;
    } catch (Throwable $e) { return []; }
}

/** L'état du produit dans tous les magasins, lu avec le compte du magasin : [magasin => en vente ?] | null. */
function bqpEtatLu(int $shop, int $pid): ?array
{
    $r = tfaMagasin('GET', '/products/' . $pid . '/sale-availability', null, 20);
    return $r !== null && tfaOk($r) ? bqpEtatDe($r['corps'] ?? null, $shop) : null;
}

/** GET /dashboard/boutique/produits : le tableau. */
function ep_boutique_produits(int $shop): array
{
    @set_time_limit(60);
    $auj = date('Y-m-d');
    $D = achParallele([
        'p' => '/shops/' . $shop . '/products/available?include=webshop,availability_periods',
        'm' => '/panel/shops/' . $shop . '/production/weekly-template?date=' . $auj,
    ], 40);
    if ($D['p'] === null) { return ['ok' => false, 'refus' => false, 'motif' => 'TF Buddy ne rend pas les produits du magasin.', 'error' => 'TF Buddy ne rend pas les produits du magasin.']; }
    $oblig = bqpObligatoires($D['m']);
    $L = array_values(array_filter(array_map(static fn ($p) => bqpProduit($p, $oblig, $auj), achListe($D['p'])), static fn ($p) => $p['id'] > 0));
    $enVente = array_column($L, null, 'id');
    // Ce que le magasin a coupé d'ici, et qui n'est pas revenu dans la liste : des lignes grisées, à rouvrir.
    foreach (bqpCoupes($shop) as $id => $c) {
        if (isset($enVente[$id])) { continue; }
        $L[] = ['id' => $id, 'nom' => pclTexte($c['produit']) ?: 'produit n° ' . $id, 'cat' => pclTexte($c['categorie']) ?: 'sans catégorie', 'idCat' => (int) $c['categorie_id'],
            'prix' => is_numeric($c['prix']) && (float) $c['prix'] > 0 ? round((float) $c['prix'], 2) : null, 'gamme' => '', 'fin' => null, 'obligatoire' => false,
            'webshop' => null, 'retrait' => null, 'bureau' => null, 'ici' => false, 'coupeLe' => substr((string) $c['coupe_le'], 0, 10) ?: null];
    }
    usort($L, static fn ($a, $b) => [$a['idCat'], mb_strtolower($a['nom'])] <=> [$b['idCat'], mb_strtolower($b['nom'])]);
    $ici = array_filter($L, static fn ($p) => $p['ici']);
    $w = count(array_filter($ici, static fn ($p) => $p['webshop']));
    $R = bqpReseau($shop);
    return ['ok' => true, 'magasin' => true, 'date' => $auj, 'produits' => $L,
        'resume' => ['enVente' => count($ici), 'webshop' => $w, 'hors' => count($ici) - $w, 'obligatoires' => count(array_filter($ici, static fn ($p) => $p['obligatoire'] === true)),
            'coupes' => count($L) - count($ici)],
        'obligatoiresLus' => $oblig !== null, 'nomMagasin' => $R['nom'], 'nMagasins' => $R['n'],
        'webshop' => function_exists('qrmLienWebshop') ? qrmLienWebshop(qrmWebshopBase(), (string) $shop) : null];
}

/* ── L'écriture ─────────────────────────────────────────────────────────────────────────────────────────────────── */

/**
 * Remettre les AUTRES magasins dans leur état d'avant (ce qui ne doit jamais servir) : avec les comptes du cockpit, le
 * compte d'un magasin n'écrit pas chez un autre. → les magasins remis.
 */
function bqpRemettre(int $pid, array $changes): array
{
    $remis = [];
    foreach ($changes as $s => $avant) {
        $r = function_exists('pclTf') ? pclTf('PATCH', bqpCheminVente((int) $s, $pid), bqpCorpsVente((bool) $avant), 25, true) : ['code' => 0];
        if ((int) ($r['code'] ?? 0) >= 200 && (int) $r['code'] < 300) { $remis[] = (int) $s; }
    }
    return $remis;
}

/** POST /dashboard/boutique/produits/vente {id, vendre, confirme} — « En vente ici », pour ce magasin et lui seul. */
function wr_boutique_produit_vente(array $b, int $shop): array
{
    @set_time_limit(90);
    $mal = static function (string $m, int $code = 400): array { http_response_code($code); return ['ok' => false, 'error' => $m]; };
    $id = (int) ($b['id'] ?? 0);
    if ($id <= 0 || (string) $id !== trim((string) (is_scalar($b['id'] ?? null) ? $b['id'] : ''))) { return $mal('produit manquant'); }
    if (!is_bool($b['vendre'] ?? null)) { return $mal('dites s’il faut vendre le produit ou non'); }
    $vendre = $b['vendre'];
    $R = bqpReseau($shop);
    $ou = $R['nom'] !== null ? 'à ' . $R['nom'] : 'dans votre magasin';

    // 1. Le produit, relu dans TF Buddy (jamais ce que dit le navigateur).
    [$d, $r] = achLire('/shops/' . $shop . '/products/available?include=webshop', 40);
    if ($d === null) { return achEchec($r, 'la lecture des produits du magasin'); }
    $p = null;
    foreach (achListe($d) as $x) { if ((int) ($x['id'] ?? 0) === $id) { $p = $x; break; } }
    $coupes = bqpCoupes($shop);
    if ($vendre) {
        if ($p !== null) { try { Db::exec('DELETE FROM panel_vente_coupee WHERE shop_id = ? AND produit_id = ?', [(string) $shop, $id]); } catch (Throwable $e) { /* rien à ôter */ }
            return ['ok' => true, 'id' => $id, 'vendre' => true, 'dejaFait' => true, 'texte' => '« ' . (pclTexte($p['name'] ?? '') ?: 'ce produit') . ' » est déjà en vente ' . $ou . '.']; }
        // Règle 4 : ne se rouvre d'ici que ce que ce magasin a coupé d'ici.
        if (!isset($coupes[$id])) { return $mal('Ce produit n’a pas été retiré d’ici : c’est le réseau qui l’ouvre à la vente dans votre magasin. Faites-en la demande au réseau.', 403); }
        $nom = pclTexte($coupes[$id]['produit']) ?: 'produit n° ' . $id;
    } else {
        if ($p === null) { return $mal('Ce produit n’est pas en vente ' . $ou . ' : relisez la liste.', 409) + ['relire' => true]; }
        $nom = pclTexte($p['name'] ?? '') ?: 'produit n° ' . $id;
        if (empty($b['confirme'])) { return $mal('confirmez : le produit sort de la caisse et du webshop de votre magasin'); }
        // Un produit obligatoire reste en vente ; sans le modèle de la semaine, on ne sait pas : rien n'est coupé.
        [$m] = achLire('/panel/shops/' . $shop . '/production/weekly-template?date=' . date('Y-m-d'), 40);
        $oblig = bqpObligatoires($m);
        if ($oblig === null) { return $mal('TF Buddy ne rend pas la liste des produits obligatoires : rien n’est retiré tant qu’elle ne se lit pas. Relisez dans un instant.', 409); }
        if (isset($oblig[$id])) { return $mal('« ' . $nom . ' » est un produit obligatoire : il reste en vente dans votre magasin.', 409); }
    }

    // 2. Les autres magasins AVANT : sans cette lecture, rien n'est écrit.
    $avant = bqpEtatLu($shop, $id);
    if ($avant === null) { return $mal('TF Buddy ne rend pas l’état de ce produit dans les autres magasins : rien n’est changé. Relisez dans un instant.', 409); }
    if ($avant[$shop] === $vendre) {
        // TF Buddy dit déjà l'état demandé : rien à écrire. Rouvert par le réseau entre-temps : la ligne d'ici s'efface.
        if ($vendre) { try { Db::exec('DELETE FROM panel_vente_coupee WHERE shop_id = ? AND produit_id = ?', [(string) $shop, $id]); } catch (Throwable $e) { /* rien à ôter */ } }
        return $mal('TF Buddy dit que ce produit est déjà ' . ($vendre ? 'ouvert à la vente' : 'hors vente') . ' ' . $ou . ' : relisez la liste.', 409) + ['relire' => true];
    }

    // 3. L'écriture : le compte du magasin seul, une route, un champ.
    $quoi = $vendre ? 'la remise en vente' : 'le retrait de la vente';
    $w = tfaMagasin('PATCH', bqpCheminVente($shop, $id), bqpCorpsVente($vendre), 40);
    if ($w === null) { return btqSansMagasin($quoi); }
    if ((int) $w['code'] === 0) {
        http_response_code(504);
        tfaJournal('boutique', $shop, 'vente de « ' . $nom . ' » : TF Buddy n’a pas répondu (' . ($vendre ? 'remise en vente' : 'retrait') . '), issue incertaine');
        return ['ok' => false, 'incertain' => true, 'relire' => true, 'error' => 'TF Buddy n’a pas répondu pour ' . $quoi . ' : issue incertaine, relisez avant de recommencer.'];
    }
    if (!tfaOk($w)) {
        $nomErr = tfaNomErreur($w);
        if (isset(BQP_ERREURS[$nomErr]) && !in_array((int) $w['code'], [401, 403], true)) { http_response_code(409); return ['ok' => false, 'relire' => true, 'error' => 'TF Buddy refuse ' . $quoi . ' : ' . BQP_ERREURS[$nomErr] . '.']; }
        return btqEchec($w, $quoi);
    }

    // 4. Les autres magasins APRÈS : aucun ne doit avoir bougé.
    $apres = bqpEtatLu($shop, $id);
    $changes = bqpAutresChanges($avant, $apres, $shop);
    $noms = function_exists('accesMagasins') ? accesMagasins() : [];
    $dits = static fn (array $S) => implode(', ', array_map(static fn ($s) => isset($noms[(string) $s]) ? bqpCourt((string) $noms[(string) $s]) : 'magasin ' . $s, $S));
    $trace = static function () use ($shop, $id, $nom, $p, $vendre): void {
        try {
            ensureVenteCoupee();
            if ($vendre) { Db::exec('DELETE FROM panel_vente_coupee WHERE shop_id = ? AND produit_id = ?', [(string) $shop, $id]); return; }
            $qui = function_exists('accesIdentite') ? accesIdentite() : null;
            $prix = pdtNb($p['portion_price_gross'] ?? $p['portion_price'] ?? null);
            Db::exec('INSERT INTO panel_vente_coupee (shop_id, produit_id, produit, categorie, categorie_id, prix, coupe_le, coupe_par) VALUES (?, ?, ?, ?, ?, ?, ?, ?) '
                . 'ON DUPLICATE KEY UPDATE produit = VALUES(produit), categorie = VALUES(categorie), categorie_id = VALUES(categorie_id), prix = VALUES(prix), coupe_le = VALUES(coupe_le), coupe_par = VALUES(coupe_par)',
                [(string) $shop, $id, mb_substr($nom, 0, 190), mb_substr(pclTexte($p['category_name'] ?? '') ?: 'sans catégorie', 0, 190), (int) ($p['id_category'] ?? 0),
                    $prix !== null && $prix > 0 ? round($prix, 2) : null, date('Y-m-d H:i:s'), is_array($qui) && isset($qui['nom']) ? mb_substr((string) $qui['nom'], 0, 120) : null]);
        } catch (Throwable $e) { /* la trace ne bloque pas l'écriture */ }
    };
    if ($apres !== null && $apres[$shop] !== $vendre && $changes === []) {
        // Accepté mais sans effet : rien n'est noté, l'écran relit.
        http_response_code(409);
        return ['ok' => false, 'relire' => true, 'error' => 'TF Buddy a accepté ' . $quoi . ' mais l’état du produit n’a pas changé ' . $ou . ' : relisez.'];
    }
    $trace();
    if (class_exists('PanelApi') && method_exists('PanelApi', 'oublierDispo')) { PanelApi::oublierDispo(); }
    $fait = '« ' . $nom . ' » ' . ($vendre ? 'est de nouveau en vente ' : 'n’est plus en vente ') . $ou . ($vendre ? '' : ' (caisse et webshop)') . '.';
    if ($apres === null) {
        tfaJournal('boutique', $shop, 'vente de « ' . $nom . ' » ' . ($vendre ? 'rouverte' : 'coupée') . ' ; les autres magasins n’ont pas pu être relus après');
        return ['ok' => true, 'id' => $id, 'vendre' => $vendre, 'verifie' => false, 'relire' => true, 'texte' => $fait . ' Les autres magasins n’ont pas pu être relus : relisez.'];
    }
    if ($changes !== []) {
        // Ne doit jamais arriver : un autre magasin a changé. Le cockpit le remet dans son état d'avant et le dit.
        $remis = bqpRemettre($id, $changes);
        $reste = array_values(array_diff(array_keys($changes), $remis));
        tfaJournal('boutique', $shop, 'ALERTE — vente de « ' . $nom . ' » (n° ' . $id . ') ' . ($vendre ? 'rouverte' : 'coupée') . ' ' . $ou . ' : l’état a aussi changé dans ' . $dits(array_keys($changes))
            . ($remis !== [] ? ' ; remis comme avant : ' . $dits($remis) : '') . ($reste !== [] ? ' ; PAS REMIS : ' . $dits($reste) : ''));
        http_response_code(502);
        return ['ok' => false, 'alerte' => true, 'relire' => true, 'id' => $id, 'vendre' => $vendre,
            'error' => $fait . ' Mais TF Buddy a aussi changé ce produit dans : ' . $dits(array_keys($changes)) . '. '
                . ($reste === [] ? 'Le cockpit l’y a remis comme avant.' : 'Le cockpit n’a pas pu l’y remettre comme avant (' . $dits($reste) . ').') . ' Prévenez le réseau.'];
    }
    tfaJournal('boutique', $shop, 'vente de « ' . $nom . ' » (n° ' . $id . ') ' . ($vendre ? 'rouverte' : 'coupée') . ' ' . $ou . ' ; autres magasins inchangés');
    $n = count($avant) - 1;
    return ['ok' => true, 'id' => $id, 'vendre' => $vendre, 'verifie' => true,
        'texte' => $fait . ($n > 0 ? ' ' . ($n > 1 ? 'Les ' . $n . ' autres magasins n’ont pas changé' : 'L’autre magasin n’a pas changé') . ' (relu dans TF Buddy).' : '')];
}
