<?php
declare(strict_types=1);

require_once __DIR__ . '/tfb_appel.php';   // la famille d'appel à TF Buddy (03/12/2026)

/*
 * LE PRIX DE VENTE D'UN MAGASIN — un seul écrivain (03/12/2026, audit des doublons, doublon 4 ;
 * panel/docs/maquettes/prix-un-ecrivain). Deux entrées, deux angles, une seule fonction qui écrit (pxpEcrire) :
 *
 *   POST /dashboard/produits/{prix|portion} {shop, id[, produit], prix[, apercu][, aPerte]}   Produits › Tarifs : le prix
 *        TTC tapé, d'un produit ou d'une portion (panel/src/produits_tfb.php, wr_produits) ;
 *   POST /analyse/produits/prix {shop, pid, prixHt[, apercu][, aPerte]}              la fiche produit › Recette & marge,
 *        « Adapter mon prix de vente » (demande du 21/11/2026) : le prix testé HORS TVA de la pièce entière, passé en TTC
 *        (× (1 + TVA du produit), × portion_size pour un produit divisible vendu à la portion).
 *
 * Les mêmes règles pour les deux :
 *   - le prix écrit est TTC, arrondi aux 5 centimes les plus proches ; l'aperçu (`apercu: true`, rien n'est écrit) le dit
 *     avant d'enregistrer, avec le prix demandé s'il diffère : `texte`, la même phrase dans les deux écrans ;
 *   - positif ; pas au-dessus du maximum du réseau (`max_portion_price`, `max_shop_price_gross` d'une portion) : rien n'est
 *     écrit (`bloque: max`), la fiche propose « Demander au réseau de relever le maximum » (POST /helpdesk/magasin) ; le
 *     même prix : rien n'est écrit (`bloque: inchange`) ;
 *   - un prix que TF Buddy porte déjà au-dessus du maximum (12,90 € pour 9,90 €, Spaghetti Bolognaise à Gosselies, lu le
 *     03/12/2026) se signale de la même façon partout (pxpHorsMax, pxpHorsMaxTexte) : la liste des Tarifs, l'aperçu ;
 *   - la ligne du produit est lue dans TF Buddy (products/available?include=portions,economics, compte du magasin d'abord :
 *     achLire) ; elle porte aussi le coût de la recette (`manufacturing`, `recipe_cost_gross`), le même que la colonne « Coût »
 *     des Tarifs (pdtCout) ;
 *   - un prix sous le coût de la recette (05/12/2026, audit complet, décision 17) : au-dessus du plancher mais sous le coût,
 *     le plan dit `perte` (hors TVA, par pièce ou par portion écrite) et `perteTexte` (« marge négative : −0,10 € par pièce ») ;
 *     l'écriture exige alors `aPerte: true` (la case « Je vends ce produit à perte »), sinon 409 et rien n'est envoyé. La
 *     marge est celle de la recette seule ; sans coût complet (inconnu, partiel), rien n'est dit ni exigé ;
 *   - l'écriture exige le compte TF Buddy du magasin, et le bon (tfaBonMagasin), et part avec lui seul (tfaEcrireMagasin :
 *     un refus n'est jamais rejoué avec le compte du cockpit ; sans réponse, « issue incertaine ») : PATCH /shops/{s}/products/{p}/price
 *     {id_product, portion_price} (le format réglé du cockpit s'il y en a un, `ppmFormat('prix')`), ou
 *     PATCH /shops/{s}/product-portions/{id}/price {price} ; le prix est relu ensuite : accepté mais inchangé à la
 *     relecture = « sans_effet » ;
 *   - chaque envoi est gardé dans `panel_prix_modif` (qui, quand, avant, après, la réponse de TF Buddy) et au journal.
 */

const PXP_PRIX_MAX = 10000.0;
/** Le plancher d'un prix écrit : la part du prix en caisse sous laquelle on n'écrit pas (05/12/2026, audit complet, part 5, A2). */
const PXP_PLANCHER = 0.5;

function ensurePrixModif(): void
{
    static $fait = false;
    if ($fait) { return; }
    Db::exec('CREATE TABLE IF NOT EXISTS panel_prix_modif ('
        . 'id INT UNSIGNED NOT NULL AUTO_INCREMENT,'
        . 'shop_id VARCHAR(16) NOT NULL,'
        . 'produit_id INT UNSIGNED NOT NULL,'
        . 'produit VARCHAR(190) NOT NULL,'
        . 'avant_ttc DECIMAL(10,2) NULL,'          // le prix avant l'envoi (celui de la portion écrite)
        . 'apres_ttc DECIMAL(10,2) NOT NULL,'      // le prix envoyé
        . 'prix_ht DECIMAL(10,4) NOT NULL,'        // le prix hors TVA de la pièce entière (testé à la fiche, ou déduit)
        . 'tva DECIMAL(5,2) NOT NULL,'
        . 'http SMALLINT NOT NULL,'
        . 'resultat VARCHAR(16) NOT NULL,'         // ok · sans_effet · refuse · incertain (sans réponse de TF Buddy)
        . 'message VARCHAR(400) NULL,'
        . 'cree_le DATETIME NOT NULL,'
        . 'cree_par VARCHAR(120) NULL,'
        . 'PRIMARY KEY (id), KEY k_shop (shop_id, produit_id, cree_le)'
        . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $fait = true;
}

/** Première valeur numérique parmi des clés. */
function pxpNum(array $x, array $cles): ?float
{
    foreach ($cles as $k) { if (isset($x[$k]) && is_numeric($x[$k])) { return (float) $x[$k]; } }
    return null;
}

/** Un prix TTC arrondi aux 5 centimes les plus proches. */
function pxpArrondi5(float $p): float
{
    return round(round($p * 20) / 20, 2);
}

function pxpEur(float $v): string { return number_format($v, 2, ',', ' ') . ' €'; }

/** Un prix tapé (« 1,93 », « 4.9 ») : [prix | null, erreur | null]. Le format seulement ; les règles sont celles du plan. */
function pxpPrixTape($v): array
{
    $t = str_replace(',', '.', trim(is_scalar($v) ? (string) $v : ''));
    if (!preg_match('/^\d{1,5}(\.\d{1,2})?$/', $t)) { return [null, 'un prix en euros, deux décimales au plus (ex. 4.90)']; }
    return [round((float) $t, 2), null];
}

/** Un prix porté au-dessus du maximum du réseau (la même règle partout). */
function pxpHorsMax(?float $prix, ?float $max): bool
{
    return $prix !== null && $prix > 0 && $max !== null && $max > 0 && $prix > $max + 0.005;
}

/** Ce qui se dit d'un prix au-dessus du maximum du réseau (la liste des Tarifs, l'aperçu des deux écrans). */
function pxpHorsMaxTexte(float $prix, float $max): string
{
    return 'Le prix en caisse (' . pxpEur($prix) . ') est au-dessus du maximum du réseau (' . pxpEur($max) . ').';
}

/**
 * Ce que l'on change : le produit (son `portion_price`) ou une de ses portions (son prix au magasin), depuis la ligne de
 * products/available. Fonction pure. → {type, pid, portion, nom, tva, part, avant, max, cout, coutEtat} ; null si la
 * portion n'est pas de ce produit. `cout` : le coût TTC de la recette (de la pièce entière, ou de la portion écrite) et
 * son état (complet | partiel | manquant), lus comme la colonne « Coût » des Tarifs (pdtCout).
 */
function pxpCible(array $l, ?int $portion = null): ?array
{
    $nom = '';
    foreach (['base_name', 'name', 'product_name'] as $k) { if (!empty($l[$k]) && is_string($l[$k])) { $nom = trim($l[$k]); break; } }
    $pid = (int) ($l['id'] ?? $l['id_product'] ?? $l['product_id'] ?? 0);
    $tva = pxpNum($l, ['tax_value_percent', 'tax_val_perc']);
    $pos = static fn (?float $v) => $v !== null && $v > 0 ? round($v, 2) : null;
    $cout = static fn ($m, $repli): array => function_exists('pdtCout') ? pdtCout(is_array($m) ? $m : null, $repli) : [null, 'manquant'];
    if ($portion !== null) {
        foreach ((array) ($l['portions'] ?? []) as $o) {
            if (!is_array($o) || (int) ($o['id'] ?? $o['product_portion_id'] ?? 0) !== $portion) { continue; }
            $lib = '';
            foreach (['label', 'portion_type'] as $k) { if (!empty($o[$k]) && is_scalar($o[$k])) { $lib = trim((string) $o[$k]); break; } }
            [$ct, $ce] = $cout($o['manufacturing'] ?? null, $o['calculated_cost']['gross'] ?? null);
            return ['type' => 'portion', 'pid' => $pid, 'portion' => $portion, 'nom' => $nom . ' · ' . ($lib !== '' ? $lib : 'portion'), 'tva' => $tva, 'part' => 1.0,
                'avant' => $pos(pxpNum($o, ['shop_price_gross', 'shop_price'])), 'max' => $pos(pxpNum($o, ['max_shop_price_gross', 'max_shop_price'])),
                'cout' => $ct, 'coutEtat' => $ce];
        }
        return null;
    }
    $divisible = (int) ($l['is_divisible'] ?? 0) === 1;
    $taille = pxpNum($l, ['portion_size']);
    [$ct, $ce] = $cout($l['manufacturing'] ?? null, $l['recipe_cost_gross'] ?? null);
    return ['type' => 'produit', 'pid' => $pid, 'portion' => null, 'nom' => $nom, 'tva' => $tva,
        'part' => $divisible && $taille !== null && $taille > 0 && $taille <= 1 ? $taille : 1.0,
        'avant' => $pos(pxpNum($l, ['portion_price_gross', 'portion_price'])), 'max' => $pos(pxpNum($l, ['max_portion_price'])),
        'cout' => $ct, 'coutEtat' => $ce];
}

/**
 * La perte d'un prix écrit sous le coût de la recette (05/12/2026, audit complet, décision 17) : (coût TTC − prix écrit TTC
 * ÷ part) ÷ (1 + TVA), hors TVA comme le reste de la fiche, au centime, à partir de 0,01 € ; null quand le prix couvre le
 * coût, et quand le coût n'est pas complet (inconnu ou partiel : on ne dit pas une perte qu'on ne sait pas) ou la TVA
 * inconnue. La marge de la recette seule (ni le personnel, ni les frais). Fonction pure.
 */
function pxpPerte(array $c, float $ecrit): ?float
{
    $cout = $c['cout'] ?? null; $tva = $c['tva'] ?? null; $part = (float) ($c['part'] ?? 1.0) ?: 1.0;
    if (($c['coutEtat'] ?? '') !== 'complet' || !is_numeric($cout) || (float) $cout <= 0 || $tva === null || $ecrit <= 0) { return null; }
    $v = round(((float) $cout - $ecrit / $part) / (1 + (float) $tva / 100), 2);
    return $v >= 0.01 ? $v : null;
}

/** Ce qui se dit d'une perte, la même phrase dans les deux écrans et dans le refus : « marge négative : −0,10 € par pièce ». */
function pxpPerteTexte(float $perte, string $type): string
{
    return 'marge négative : −' . str_replace(' ', "\u{a0}", pxpEur($perte)) . ' par ' . ($type === 'portion' ? 'portion' : 'pièce');
}

/**
 * Le plan d'un prix TTC demandé pour ce que l'on change (la portion écrite). Fonction pure. Rend {tva, part, avant,
 * avantPiece, demande, ecrit, arrondi, pieceTtc, pieceHt, max, horsMax, change, erreur, bloque: max | inchange | tva | bas
 * | null, texte, perte, perteTexte} ; `perte` seulement pour un prix qui s'écrit (ni refusé, ni inchangé).
 */
function pxpPlanTtc(array $c, float $demande): array
{
    $part = (float) ($c['part'] ?? 1.0) ?: 1.0;
    $avant = $c['avant'] ?? null; $max = $c['max'] ?? null; $tva = $c['tva'] ?? null;
    $p = ['tva' => $tva, 'part' => $part, 'avant' => $avant, 'avantPiece' => $avant !== null ? round($avant / $part, 2) : null, 'demande' => round($demande, 2),
        'ecrit' => null, 'arrondi' => false, 'pieceTtc' => null, 'pieceHt' => null, 'max' => $max, 'horsMax' => pxpHorsMax($avant, $max),
        'change' => false, 'erreur' => null, 'bloque' => null, 'texte' => '', 'perte' => null, 'perteTexte' => null];
    $ecrit = pxpArrondi5($demande);
    if ($ecrit <= 0) { $p['erreur'] = 'Ce prix est trop bas pour être écrit.'; $p['bloque'] = 'bas'; $p['texte'] = $p['erreur']; return $p; }
    $p['ecrit'] = $ecrit;
    $p['arrondi'] = abs($ecrit - $demande) >= 0.005;
    $p['pieceTtc'] = round($ecrit / $part, 2);
    $p['pieceHt'] = $tva !== null ? round($ecrit / $part / (1 + $tva / 100), 2) : null;
    $p['change'] = $avant === null || abs($ecrit - $avant) >= 0.005;
    if ($avant !== null && $ecrit < PXP_PLANCHER * $avant - 0.005) {
        // Le plancher (05/12/2026, audit complet, part 5, B3 et A2) : moins de la moitié du prix en caisse, d'un coup, n'est
        // pas écrit d'ici (0,05 € au lieu de 1,70 € passait après un simple aperçu). Garde-fou prudent : la baisse se fait
        // en deux fois, ou dans TF Buddy.
        $p['erreur'] = 'Moins de la moitié du prix en caisse : ' . pxpEur($ecrit) . ' TTC demandé, ' . pxpEur((float) $avant)
            . ' TTC aujourd’hui. Une baisse aussi forte ne s’écrit pas d’ici : vérifiez le prix.';
        $p['bloque'] = 'bas';
    } elseif ($max !== null && $ecrit > $max + 0.005) {
        $p['erreur'] = 'Au-dessus du prix maximum du réseau : ' . pxpEur($ecrit) . ' TTC demandé, ' . pxpEur($max) . ' TTC au plus.';
        $p['bloque'] = 'max';   // la fiche propose alors d'en faire la demande au réseau (helpdesk)
    } elseif (!$p['change']) {
        $p['bloque'] = 'inchange';
        $p['erreur'] = 'TF Buddy porte déjà ce prix : ' . pxpEur($ecrit) . ' TTC.';
    } elseif (($perte = pxpPerte($c, $ecrit)) !== null) {
        // Sous le coût de la recette (décision 17) : dit à l'aperçu ; l'écriture attend la case (pxpEcrire, `aPerte`).
        $p['perte'] = $perte;
        $p['perteTexte'] = pxpPerteTexte($perte, (string) ($c['type'] ?? 'produit'));
    }
    $p['texte'] = pxpTexte($p);
    return $p;
}

/** Le plan d'un prix testé hors TVA, la pièce entière (la fiche produit). Fonction pure. */
function pxpPlanHt(array $c, float $prixHt): array
{
    $tva = $c['tva'] ?? null;
    if ($tva === null || $tva < 0 || $tva > 30) {
        $e = 'TF Buddy ne donne pas la TVA de ce produit : le prix TTC ne se calcule pas.';
        return ['tva' => $tva, 'part' => $c['part'] ?? 1.0, 'avant' => $c['avant'] ?? null, 'avantPiece' => null, 'demande' => null, 'ecrit' => null, 'arrondi' => false,
            'pieceTtc' => null, 'pieceHt' => null, 'max' => $c['max'] ?? null, 'horsMax' => pxpHorsMax($c['avant'] ?? null, $c['max'] ?? null), 'change' => false,
            'erreur' => $e, 'bloque' => 'tva', 'texte' => $e, 'perte' => null, 'perteTexte' => null];
    }
    return pxpPlanTtc($c, $prixHt * (1 + $tva / 100) * (float) ($c['part'] ?? 1.0));
}

/** Le plan depuis la ligne du produit et le prix testé hors TVA (la fiche). Fonction pure. */
function pxpPlan(array $l, float $prixHt): array
{
    return pxpPlanHt(pxpCible($l), $prixHt);
}

/** La phrase de l'aperçu, la même dans les Tarifs et dans la fiche : ce qui sera écrit, l'arrondi, le maximum. */
function pxpTexte(array $p): string
{
    $hors = $p['horsMax'] && $p['avant'] !== null && $p['max'] !== null ? ' ' . pxpHorsMaxTexte((float) $p['avant'], (float) $p['max']) : '';
    if ($p['erreur'] !== null) { return $p['erreur'] . ($p['bloque'] === 'max' ? '' : $hors); }
    $t = 'En caisse : ' . ($p['avant'] !== null ? pxpEur((float) $p['avant']) . ' → ' : '') . pxpEur((float) $p['ecrit']) . ' TTC'
        . ($p['part'] < 1 ? ' la portion (' . pxpEur((float) $p['pieceTtc']) . ' la pièce entière)' : '')
        . ($p['arrondi'] ? ' (' . pxpEur((float) $p['demande']) . ' arrondi aux 5 centimes)' : '')
        . ($p['pieceHt'] !== null ? ', soit ' . pxpEur((float) $p['pieceHt']) . ' hors TVA' . ($p['part'] < 1 ? ' la pièce' : '') : '')
        . ($p['max'] !== null ? ' · maximum du réseau ' . pxpEur((float) $p['max']) : '') . '.';
    return $t . $hors;
}

/** La ligne d'un produit dans une liste products/available, null s'il n'y est pas. Fonction pure. */
function pxpLigne(array $lignes, int $pid): ?array
{
    foreach ($lignes as $l) {
        if (is_array($l) && (int) ($l['id'] ?? $l['id_product'] ?? $l['product_id'] ?? 0) === $pid) { return $l; }
    }
    return null;
}

/**
 * La ligne d'un produit en vente du magasin, lue dans TF Buddy : [ligne | null, réponse (+ absent)]. `economics` comme la
 * lecture des Tarifs (décision 17) : la ligne porte alors le coût de la recette (`manufacturing`), sans lecture de plus.
 */
function pxpLigneLue(int $shop, int $pid): array
{
    [$d, $r] = achLire('/shops/' . $shop . '/products/available?include=portions,economics', 40);
    if ($d === null) { return [null, $r]; }
    $l = pxpLigne(achListe($d), $pid);
    return $l !== null ? [$l, $r] : [null, $r + ['absent' => true]];
}

/** L'envoi à TF Buddy : un produit (le format réglé du cockpit s'il y en a un, sinon celui du panel), une portion. */
function pxpEnvoi(int $shop, array $c, float $prix): array
{
    $txt = number_format($prix, 2, '.', '');
    if ($c['type'] === 'portion') {
        return ['methode' => 'PATCH', 'route' => '/shops/' . $shop . '/product-portions/' . $c['portion'] . '/price', 'corps' => ['price' => $txt]];
    }
    $pid = (int) $c['pid'];
    $f = function_exists('ppmFormat') ? ppmFormat('prix') : null;
    if (!is_array($f) || !function_exists('ppmCorps')) {
        return ['methode' => 'PATCH', 'route' => '/shops/' . $shop . '/products/' . $pid . '/price', 'corps' => ['id_product' => $pid, 'portion_price' => $txt]];
    }
    return ['methode' => $f['methode'], 'route' => str_replace(['{sid}', '{pid}'], [(string) $shop, (string) $pid], $f['route']),
        'corps' => ppmCorps($f, ['{prix}' => $prix, '{pid}' => $pid, '{sid}' => $shop])];
}

/** Le prix relu après l'écriture, et la marge d'un produit : [prix | null, marge | null]. */
function pxpRelire(int $shop, array $c, array $reponse): array
{
    if ($c['type'] === 'portion') {
        $o = is_array($reponse['corps'] ?? null) ? (achObjet($reponse['corps']) ?? []) : [];
        $v = pxpNum($o, ['shop_price_gross', 'shop_price', 'price']);
        return [$v !== null && $v > 0 ? $v : null, null];
    }
    [$d] = achLire('/shops/' . $shop . '/products/' . $c['pid'] . '?include=economics', 20);
    $o = is_array($d) ? (achObjet($d) ?? []) : [];
    if (isset($o['product']) && is_array($o['product'])) { $o = $o['product'] + $o; }
    $v = pxpNum($o, ['portion_price_gross', 'portion_price', 'price', 'sale_price']);
    $m = is_array($o['economics'] ?? null) ? pxpNum($o['economics'], ['margin_percent']) : null;
    return [$v !== null && $v > 0 ? $v : null, $m];
}

/**
 * L'UNIQUE écrivain du prix de vente d'un magasin. $ttc (les Tarifs) ou $ht (la fiche) ; $portion pour une portion ;
 * $depuis : « tarifs » ou « fiche », pour le journal. L'aperçu lit et calcule sans rien écrire, et dit si le compte du
 * magasin est là (`magasin`). $aPerte : la case « Je vends ce produit à perte », exigée pour écrire un prix sous le coût de
 * la recette (`perte` du plan) — sans elle, 409 et rien n'est envoyé. Voir l'en-tête.
 */
function pxpEcrire(int $shop, int $pid, ?int $portion, ?float $ttc, ?float $ht, bool $apercu, string $depuis, bool $aPerte = false): array
{
    if ($shop <= 0 || $pid <= 0) { http_response_code(400); return ['error' => 'magasin et produit attendus']; }
    [$l, $r] = pxpLigneLue($shop, $pid);
    if ($l === null) {
        if (empty($r['absent'])) { return achEchec($r, 'la lecture du produit'); }
        http_response_code(404); return ['error' => 'Ce produit n’est pas en vente dans ce magasin : son prix ne se règle pas d’ici.'];
    }
    $c = pxpCible($l, $portion);
    if ($c === null) { http_response_code(404); return ['error' => 'Cette portion n’est pas de ce produit.']; }
    $p = $ht !== null ? pxpPlanHt($c, $ht) : pxpPlanTtc($c, (float) $ttc);
    $refus = tfaBonMagasin($shop, 'le changement d’un prix');
    $base = ['shop' => $shop, 'pid' => $pid, 'portion' => $portion, 'nom' => $c['nom'], 'prixHt' => $ht] + $p
        + ['magasin' => $refus === null, 'compte' => $refus !== null ? (string) ($refus['texte'] ?? $refus['error']) : null];
    if ($apercu) { http_response_code(200); return ['ok' => $p['erreur'] === null, 'apercu' => true] + $base; }
    if ($p['erreur'] !== null) { http_response_code(422); return ['error' => $p['erreur']] + $base; }
    if ($refus !== null) { http_response_code(!empty($refus['refus']) ? 403 : 503); return $refus + $base; }
    if ($p['perte'] !== null && !$aPerte) {
        // Sous le coût de la recette, sans la case (décision 17) : rien n'est envoyé. Un onglet ouvert avant la mise en ligne
        // n'a pas la case : le message le dit.
        http_response_code(409);
        return ['error' => 'Marge négative : ' . mb_substr((string) $p['perteTexte'], mb_strlen('marge négative : ')) . '. Cochez « Je vends '
            . ($c['type'] === 'portion' ? 'cette portion' : 'ce produit') . ' à perte » pour confirmer ce prix (rechargez la page si la case n’apparaît pas).',
            'bloque' => 'perte'] + $base;
    }

    $ecrit = (float) $p['ecrit'];
    $e = pxpEnvoi($shop, $c, $ecrit);
    // Le compte du magasin seul (04/12/2026, audit fonctionnel, part 5, bloquant 3) : achEcrire rejouait un refus du
    // magasin (401, 403) avec les comptes du cockpit, consultant puis admin. Sans réponse : issue incertaine, rien de renvoyé.
    [$ok, $rep] = tfaEcrireMagasin($e['methode'], $e['route'], $e['corps']);
    [$relu, $marge] = $ok ? pxpRelire($shop, $c, $rep) : [null, null];
    $resultat = !$ok ? (!empty($rep['incertain']) ? 'incertain' : 'refuse') : ($relu === null || abs($relu - $ecrit) < 0.005 ? 'ok' : 'sans_effet');
    $echec = $ok ? null : pdtEchec($rep, 'ce prix');
    $message = match ($resultat) {
        'incertain' => (string) $echec['error'],
        'refuse' => (string) $echec['error'] . ' Rien n’a changé.',
        'sans_effet' => 'TF Buddy a accepté, mais le prix relu vaut ' . pxpEur((float) $relu) . ' : rien n’a changé.',
        default => 'Prix de ' . $c['nom'] . ' enregistré dans TF Buddy : ' . pxpEur($ecrit) . ' TTC' . ($p['avant'] !== null ? ' au lieu de ' . pxpEur((float) $p['avant']) : '')
            . ($p['part'] < 1 ? ' la portion' : '') . ($marge !== null ? ', marge ' . number_format($marge, 1, ',', ' ') . ' %' : '') . '.'
            . ($relu === null ? ' Le prix n’a pas pu être relu.' : ''),
    };
    try {
        ensurePrixModif();
        $qui = function_exists('accesIdentite') ? accesIdentite() : null;
        $tva = (float) ($p['tva'] ?? 0);
        Db::exec('INSERT INTO panel_prix_modif (shop_id, produit_id, produit, avant_ttc, apres_ttc, prix_ht, tva, http, resultat, message, cree_le, cree_par) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [(string) $shop, $pid, mb_substr($c['nom'] !== '' ? $c['nom'] : 'produit ' . $pid, 0, 190), $p['avant'], $ecrit, $ht ?? round($ecrit / $p['part'] / (1 + $tva / 100), 4), $tva,
                (int) ($rep['code'] ?? 0), $resultat, mb_substr($message, 0, 400), date('Y-m-d H:i:s'), is_array($qui) && isset($qui['nom']) ? mb_substr((string) $qui['nom'], 0, 120) : null]);
    } catch (Throwable $ex) { /* la trace ne bloque pas l'écriture */ }
    tfaJournal('produits', $shop, 'prix de ' . $c['nom'] . ' (' . $depuis . ') : ' . ($p['avant'] === null ? '—' : number_format((float) $p['avant'], 2, ',', ' ')) . ' → '
        . number_format($ecrit, 2, ',', ' ') . ' € · ' . $resultat);
    if ($resultat === 'ok' && class_exists('PanelApi') && method_exists('PanelApi', 'oublierDispo')) { PanelApi::oublierDispo(); }
    if ($echec !== null) { return ['error' => $message, 'resultat' => $resultat] + $echec + $base; }
    return ['ok' => $resultat === 'ok', 'resultat' => $resultat, 'message' => $message, 'relu' => $relu !== null ? round($relu, 2) : null, 'marge' => $marge,
        'prix' => $relu !== null ? round($relu, 2) : $ecrit] + $base;
}

/** La case « Je vends ce produit à perte » dans le corps d'une écriture : `aPerte` à true (ou 1), rien d'autre. */
function pxpAPerte(array $b): bool
{
    $v = $b['aPerte'] ?? null;
    return $v === true || $v === 1 || $v === '1';
}

/** POST /analyse/produits/prix — le prix testé hors TVA de la fiche produit (voir l'en-tête). */
function wr_analyse_produit_prix(): array
{
    $b = body();
    $shop = (int) ($b['shop'] ?? 0);
    $pid = isset($b['pid']) && is_scalar($b['pid']) && preg_match('/^\d{1,10}$/', (string) $b['pid']) ? (int) $b['pid'] : 0;
    $prixHt = $b['prixHt'] ?? null;
    if ($shop <= 0 || $pid <= 0) { http_response_code(400); return ['error' => 'magasin et produit attendus']; }
    if (!is_numeric($prixHt) || (float) $prixHt <= 0 || (float) $prixHt > PXP_PRIX_MAX) { http_response_code(422); return ['error' => 'prixHt : un prix positif, hors TVA']; }
    return pxpEcrire($shop, $pid, null, null, round((float) $prixHt, 4), !empty($b['apercu']), 'fiche', pxpAPerte($b));
}
