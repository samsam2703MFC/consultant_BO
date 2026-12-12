<?php
declare(strict_types=1);

/**
 * Briefing du lundi — les règles, l'assemblage des sources et la route `/dashboard/briefing`.
 *
 * Demande de Sam, 12/12/2026 : une feuille A4 du lundi qui répond à trois questions sur la semaine close — le trafic
 * augmente-t-il, nos clients sont-ils contents, nos vendeuses vendent-elles bien et des produits à grosse marge.
 * Spec : docs/superpowers/specs/2026-12-12-briefing-lundi-design.md (« La page : trois questions »).
 *
 * Deux parties : les règles (fonctions pures, en tête) ; puis l'assemblage, qui appelle les fonctions existantes du
 * Cockpit (ventes face au N-1, objectifs, invendus, relevé des tickets, réputation Google, statistiques de vente). Ce
 * fichier ne fait aucun require : l'API (shared/public/api/index.php) a déjà chargé ces sources quand brfRoute tourne ;
 * une source absente au moment de l'appel rend sa partie « indisponible », avec la raison. Préfixe global : `brf`.
 */

/** La semaine (lundi → dimanche) qui contient $date ; une semaine non close devient la semaine passée. */
function brfSemaine(string $date, string $aujourdhui): array
{
    $d = new DateTimeImmutable($date);
    $lundi = $d->modify('-' . ((int) $d->format('N') - 1) . ' days');
    // close = son dimanche est strictement avant aujourd'hui
    if ($lundi->modify('+6 days')->format('Y-m-d') >= $aujourdhui) {
        $lundi = $lundi->modify('-7 days');
    }
    $fiche = static fn (DateTimeImmutable $l): array => [
        'du' => $l->format('Y-m-d'),
        'au' => $l->modify('+6 days')->format('Y-m-d'),
        'iso' => $l->format('o-\WW'),
    ];
    return $fiche($lundi) + ['suivante' => $fiche($lundi->modify('+7 days'))];
}

/** Les 12 lundis des dernières semaines closes, du plus récent au plus ancien. */
function brfSemainesPermises(string $aujourdhui): array
{
    $l = new DateTimeImmutable(brfSemaine($aujourdhui, $aujourdhui)['du']);
    $out = [];
    for ($i = 0; $i < 12; $i++) {
        $out[] = $l->modify('-' . (7 * $i) . ' days')->format('Y-m-d');
    }
    return $out;
}

/** Trafic : null sans N-1 pour la dernière semaine ; oui si elle ET la majorité des semaines comparables sont au-dessus. */
function brfReponseTrafic(array $semaines): ?string
{
    $derniere = end($semaines);
    if (!is_array($derniere) || $derniere['n1'] === null) {
        return null;
    }
    $avecN1 = array_filter($semaines, static fn ($s) => $s['n1'] !== null);
    $dessus = count(array_filter($avecN1, static fn ($s) => $s['tickets'] > $s['n1']));
    $derniereOk = $derniere['tickets'] > $derniere['n1'];
    $majorite = $dessus * 2 > count($avecN1);
    if ($derniereOk && $majorite) {
        return 'oui';
    }
    return ($derniereOk || $majorite) ? 'presque' : 'pas_encore';
}

/** Clients : null sans avis ; un avis ≤ 2 étoiles interdit « oui ». */
function brfReponseClients(?float $moyenneSemaine, ?int $plusBas, float $cible): ?string
{
    if ($moyenneSemaine === null) {
        return null;
    }
    if ($moyenneSemaine >= $cible && ($plusBas === null || $plusBas >= 3)) {
        return 'oui';
    }
    return $moyenneSemaine >= 4 ? 'presque' : 'pas_encore';
}

/** Vendeuses : articles ≥ objectif et marge (inconnue = ne pénalise pas) ≥ marge de la semaine d'avant. */
function brfReponseVendeuses(?float $articles, ?float $objectif, ?float $marge, ?float $margeAvant): ?string
{
    if ($articles === null) {
        return null;
    }
    $artOk = $objectif === null || $articles >= $objectif;
    $margeOk = $marge === null || $margeAvant === null || $marge >= $margeAvant;
    if ($artOk && $margeOk) {
        return 'oui';
    }
    return ($artOk || $margeOk) ? 'presque' : 'pas_encore';
}

/** « 0,12 article(s) » : virgule française, singulier sous 2. */
function brfEcartArticles(float $v): string
{
    return number_format($v, 2, ',', '') . ($v < 2 ? ' article' : ' articles');
}

/** Les vendeuses de la semaine : somme des jours, 20 tickets au moins, triées par articles par ticket ; le ton du mot (ok · or · neutre) est celui que l'écran affiche. */
function brfVendeuses(array $jours, array $prenoms, ?float $objectif, ?float $margeMagasin): array
{
    $somme = [];
    foreach ($jours as $jour) {
        foreach ($jour as $id => $e) {
            $s = &$somme[$id];
            $s = $s ?? ['t' => 0, 'l' => 0, 'vCH' => 0.0, 'cC' => 0.0];
            $s['t'] += (int) ($e['t'] ?? 0);
            $s['l'] += (int) ($e['l'] ?? 0);
            $s['vCH'] += (float) ($e['vCH'] ?? 0);
            $s['cC'] += (float) ($e['cC'] ?? 0);
            unset($s);
        }
    }
    $lignes = [];
    foreach ($somme as $id => $s) {
        if ($s['t'] < 20) {
            continue;
        }
        $lignes[] = [
            'id' => $id,
            'prenom' => (string) ($prenoms[$id]['prenom'] ?? ''),
            'tickets' => $s['t'],
            'articles' => round($s['l'] / $s['t'], 2),
            'marge' => $s['vCH'] > 0 ? round(100 * ($s['vCH'] - $s['cC']) / $s['vCH'], 1) : null,
            'mot' => '',
            'ton' => 'neutre',
        ];
    }
    // articles décroissants ; à égalité la meilleure marge, une marge inconnue passe après une connue
    usort($lignes, static function (array $a, array $b): int {
        return [$b['articles'], $b['marge'] ?? -INF] <=> [$a['articles'], $a['marge'] ?? -INF];
    });
    $top = null;
    foreach ($lignes as $i => $l) {
        if ($l['tickets'] >= 100) {
            $top = $i;
            break;
        }
    }
    foreach ($lignes as $i => &$l) {
        $belle = $l['marge'] !== null && ($margeMagasin === null || $l['marge'] >= $margeMagasin);
        if ($i === $top) {
            [$l['mot'], $l['ton']] = ['Top de la semaine', 'ok'];
        } elseif ($objectif !== null && $l['articles'] >= $objectif) {
            [$l['mot'], $l['ton']] = ['Objectif atteint', 'ok'];
        } elseif (!empty($prenoms[$l['id']]['nouvelle'])) {
            $l['mot'] = 'Bienvenue !';
        } elseif ($objectif === null) {
            [$l['mot'], $l['ton']] = $belle ? ['Belle marge !', 'or'] : ['', 'neutre'];
        } elseif ($belle) {
            [$l['mot'], $l['ton']] = ['Belle marge, encore ' . brfEcartArticles($objectif - $l['articles']) . ' !', 'or'];
        } elseif ($l['marge'] !== null) {
            [$l['mot'], $l['ton']] = ['Proposer les produits ci-dessous', 'or'];
        } else {
            [$l['mot'], $l['ton']] = ['Encore ' . brfEcartArticles($objectif - $l['articles']) . ' !', 'or'];
        }
    }
    unset($l);
    return $lignes;
}

/** Les n produits les plus margés de chaque famille principale (premier terme du groupe), familles par CA décroissant. */
function brfTopMarge(array $categories, int $n = 2): array
{
    $familles = [];
    foreach ($categories as $c) {
        $f = explode(' · ', (string) ($c['groupe'] ?? ''))[0];
        $familles[$f] ??= ['ca' => 0.0, 'produits' => []];
        foreach ($c['produits'] ?? [] as $p) {
            $vH = (float) ($p['vH'] ?? 0);
            $familles[$f]['ca'] += $vH;
            if ($vH > 0 && isset($p['mH'])) {
                $familles[$f]['produits'][] = ['nom' => (string) $p['nom'], 'marge' => round(100 * (float) $p['mH'] / $vH, 1)];
            }
        }
    }
    uasort($familles, static fn (array $a, array $b): int => $b['ca'] <=> $a['ca']);
    $out = [];
    foreach ($familles as $f => $d) {
        if ($d['produits'] === []) {
            continue;
        }
        usort($d['produits'], static fn (array $a, array $b): int => $b['marge'] <=> $a['marge']);
        $out[$f] = array_slice($d['produits'], 0, $n);
    }
    return $out;
}

/** Le mot de la semaine : les bonnes nouvelles, la top vendeuse, l'objectif qui commence. */
function brfMot(array $faits): array
{
    $bonnes = [];
    if (($faits['trafic'] ?? null) === 'oui') {
        $bonnes[] = 'plus de clients que l’an passé';
    }
    if (($faits['clients'] ?? null) === 'oui') {
        $bonnes[] = 'des clients contents';
    }
    if (($faits['objectifPct'] ?? null) !== null && $faits['objectifPct'] >= 100) {
        $bonnes[] = 'l’objectif atteint';
    }
    if ($bonnes === []) {
        $titre = 'Nouvelle semaine, nouveaux défis !';
    } else {
        $fin = array_pop($bonnes);
        $titre = 'Bravo l’équipe : ' . ($bonnes === [] ? $fin : implode(', ', $bonnes) . ' et ' . $fin) . ' !';
    }
    $morceaux = [];
    if (!empty($faits['top'])) {
        $t = $faits['top'];
        $morceaux[] = 'Top vendeuse de la semaine : ' . $t['prenom'] . ', ' . brfEcartArticles((float) $t['articles'])
            . ' par ticket' . (($t['marge'] ?? null) !== null ? ' et ' . brfPct((float) $t['marge'], 0) . ' de marge' : '') . '.';
    }
    if (($faits['objectifSuivant'] ?? null) !== null) {
        $morceaux[] = 'Cette semaine, on vise ' . brfEuros((float) $faits['objectifSuivant']) . '.';
    }
    return ['titre' => $titre, 'detail' => implode(' ', $morceaux)];
}

/** « 8 900 € » (espace insécable pour les milliers, € après). */
function brfEuros(float $v): string
{
    return number_format($v, 0, ',', "\u{00A0}") . ' €';
}

/** « 2,0 % » */
function brfPct(float $v, int $dec = 1): string
{
    return number_format($v, $dec, ',', "\u{00A0}") . ' %';
}

/* ======================================================================================================================
   L'ASSEMBLAGE — chaque partie lit ses sources à part ; une source muette ne fait tomber que sa partie.
   ====================================================================================================================== */

/** La version de la réponse gardée (`brf:{shop}:{du}`) : l'augmenter quand la forme du JSON change. */
const BRF_CACHE_VERSION = 1;
/** Une réponse gardée avec une partie indisponible se relit au bout de dix minutes (la source muette a pu revenir). */
const BRF_CACHE_INCOMPLET = 600;
/** Les indicateurs d'un défi : les clients de la semaine, la moyenne Google de la semaine, les articles par ticket. */
const BRF_INDICATEURS = ['clients', 'google', 'articles'];
const BRF_JOURS = ['lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche'];

/** Une source muette : son message est la raison affichée sur la partie. */
final class BrfIndispo extends RuntimeException
{
}

/** La valeur, ou la partie indisponible avec la raison si elle est null. */
function brfMuet(mixed $valeur, string $raison): mixed
{
    if ($valeur === null) { throw new BrfIndispo($raison); }
    return $valeur;
}

/** Une source qui n'est pas chargée au moment de l'appel rend sa partie indisponible. */
function brfSource(string ...$fns): void
{
    foreach ($fns as $fn) {
        if (!function_exists($fn)) { throw new BrfIndispo('source absente du serveur (' . $fn . ')'); }
    }
}

/** Une partie : son calcul, ou ['indispo' => true, 'raison' => …] — jamais une exception qui ferait tomber la page. */
function brfPartie(callable $f): array
{
    try {
        $r = $f();
    } catch (BrfIndispo $e) {
        return ['indispo' => true, 'raison' => $e->getMessage()];
    } catch (Throwable $e) {
        error_log('briefing du lundi : ' . $e->getMessage());
        return ['indispo' => true, 'raison' => 'lecture impossible (erreur du serveur)'];
    }
    return is_array($r) ? $r : ['indispo' => true, 'raison' => 'source muette'];
}

/** Une partie qui dépend d'une autre : indisponible avec elle, sinon calculée. */
function brfSiDispo(array $source, callable $f): array
{
    return !empty($source['indispo']) ? $source : brfPartie($f);
}

/** Appelle une route existante avec d'autres paramètres ($_GET échangé, puis rendu ; le code HTTP aussi). */
function brfAvecGet(array $get, callable $f): mixed
{
    $mem = $_GET;
    $code = http_response_code();
    $_GET = $get;
    try {
        return $f();
    } finally {
        $_GET = $mem;
        if (is_int($code) && http_response_code() !== $code) { http_response_code($code); }
    }
}

/** Les 7 jours d'une semaine, du lundi au dimanche. */
function brfJours(string $lundi): array
{
    $l = new DateTimeImmutable($lundi);
    return array_map(static fn (int $i): string => $l->modify('+' . $i . ' days')->format('Y-m-d'), range(0, 6));
}

/** Le nom du magasin, le sien seulement (`shops`, à défaut le miroir `ceo_shop`). */
function brfNomMagasin(int $shop): string
{
    try {
        $r = Db::row('SELECT name FROM shops WHERE id = ?', [$shop]);
    } catch (Throwable $e) {
        try { $r = Db::row('SELECT name FROM ceo_shop WHERE id = ?', [$shop]); } catch (Throwable $e2) { $r = null; }
    }
    $nom = trim((string) ($r['name'] ?? ''));
    return $nom !== '' ? $nom : 'Magasin ' . $shop;
}

/** Les 8 dernières semaines du magasin face au N-1 (vsMagasin) ; la dernière est la semaine briefée. */
function brfVentes(int $shop, array $sem): array
{
    brfSource('vsPeriodes', 'vsLireMagasin', 'vsMagasin');
    $per = vsPeriodes('semaine', $sem['du'], 8);
    $m = vsMagasin($shop, $per, vsLireMagasin($shop, $per));
    $p = array_values((array) ($m['periodes'] ?? []));
    $der = end($p);
    if (!is_array($der) || ($der['du'] ?? '') !== $sem['du'] || ($der['source'] ?? null) === null) {
        throw new BrfIndispo('ventes de la semaine non lues (ni le panel ni la caisse n’ont répondu)');
    }
    return ['periodes' => $p, 'n1Motif' => $m['n1Motif'] ?? null];
}

/** 1. Le trafic : les clients servis de la semaine et des 7 d'avant, face aux mêmes semaines un an plus tôt. */
function brfPartieTrafic(array $ventes): array
{
    $semaines = [];
    foreach ($ventes['periodes'] as $p) {
        $semaines[] = ['iso' => (new DateTimeImmutable((string) $p['du']))->format('o-\WW'), 'tickets' => (int) $p['tickets'],
            'n1' => is_array($p['n1'] ?? null) ? (int) $p['n1']['tickets'] : null];
    }
    $der = end($semaines);
    $avec = array_filter($semaines, static fn ($s) => $s['n1'] !== null);
    $ecart = $der['n1'] === null ? null : $der['tickets'] - $der['n1'];
    return ['reponse' => brfReponseTrafic($semaines), 'tickets' => $der['tickets'], 'n1' => $der['n1'],
        'ecartPct' => $der['n1'] !== null && $der['n1'] > 0 ? round(100 * $ecart / $der['n1'], 1) : null, 'ecart' => $ecart,
        'semaines' => $semaines, 'auDessus' => count(array_filter($avec, static fn ($s) => $s['tickets'] > $s['n1'])), 'sur' => count($avec)]
        + ($der['n1'] === null ? ['n1Motif' => (string) ($ventes['n1Motif'] ?? 'pas d’an passé à comparer')] : []);
}

const BRF_MOIS = ['', 'janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];

/**
 * L'objectif de CA d'une semaine : la somme des objectifs de ses 7 jours (resObjectifsJours) ; [montant|null, motif|null].
 * Jamais un objectif partiel : un mois touché par la semaine dont aucun jour n'a d'objectif (son budget manque —
 * resObjectifsJours rend alors null pour chacun de ses jours) rend toute la semaine « à fixer ». Sans cela, la semaine du
 * 30 novembre au 6 décembre, sans budget de décembre, se comparait au seul lundi : « 700 % », « l'objectif atteint ».
 */
function brfObjectifSemaine(int $shop, string $lundi): array
{
    if (!function_exists('resObjectifsJours')) { return [null, 'objectifs indisponibles']; }
    $jours = brfJours($lundi);
    $r = resObjectifsJours($shop, $jours);
    $J = (array) ($r['jours'] ?? []);
    $parMois = [];
    foreach ($jours as $d) { $parMois[substr($d, 0, 7)][] = $J[$d] ?? null; }
    $manque = [];
    foreach ($parMois as $ym => $vals) {
        if (array_filter($vals, static fn ($v) => $v !== null) === []) { $manque[] = BRF_MOIS[(int) substr($ym, 5, 2)]; }
    }
    if (count($manque) === count($parMois)) { return [null, (string) ($r['motif'] ?? 'objectif à fixer')]; }
    if ($manque !== []) { return [null, 'objectif à fixer (budget de ' . implode(' et ', $manque) . ' manquant)']; }
    return [round((float) array_sum(array_filter($J, static fn ($v) => $v !== null)), 2), null];
}

/**
 * Les poubelles d'une semaine en % du chiffre : le `invendusPct` de la ligne du magasin dans la vue Semaine du Résultat
 * (ep_exploitation_periode, gardée par rcServi) — le coût des invendus sur le réalisé HORS TVA (phPnl), le chiffre que
 * l'écran Semaine affiche ; jamais un second calcul sur le CA TTC. Null si la vue ou ses invendus se taisent. Seule la
 * ligne de ce magasin est lue : rien d'un autre magasin ne sort.
 */
function brfPoubellesPct(int $shop, string $lundi): ?float
{
    if (!function_exists('ep_exploitation_periode')) { return null; }
    $r = brfAvecGet(['vue' => 'semaine', 'date' => $lundi], 'ep_exploitation_periode');
    foreach ((array) ($r['magasins'] ?? []) as $l) {
        if (is_array($l) && (string) ($l['shopId'] ?? '') === (string) $shop) {
            return is_numeric($l['invendusPct'] ?? null) ? (float) $l['invendusPct'] : null;
        }
    }
    return null;
}

/** Les 3 produits les plus jetés d'une semaine (pièces), lus aux invendus du panel ; [] si muet. */
function brfPoubellesTop(int $shop, string $du, string $au): array
{
    if (!function_exists('invLignes') || !function_exists('invBilan')) { return []; }
    $l = invLignes($shop, $du, $au);
    $b = $l === null ? null : invBilan($shop, $du, $au, $l);
    if ($b === null) { return []; }
    $prods = (array) ($b['produits'] ?? []);
    usort($prods, static fn ($x, $y) => (float) ($y['pieces'] ?? 0) <=> (float) ($x['pieces'] ?? 0));
    return array_map(static fn ($x) => ['nom' => (string) ($x['nom'] ?? ''), 'pieces' => round((float) ($x['pieces'] ?? 0), 1)], array_slice($prods, 0, 3));
}

/** Les quatre chiffres : objectif de la semaine en %, objectif de la suivante, CA face au N-1, poubelles en % du chiffre. */
function brfPartieChiffres(int $shop, array $sem, array $ventes): array
{
    $p = $ventes['periodes'];
    $der = $p[count($p) - 1];
    $avant = $p[count($p) - 2] ?? null;
    $ca = (float) $der['ca'];
    $ca1 = is_array($der['n1'] ?? null) ? (float) $der['n1']['ca'] : null;
    [$cible, $motif] = brfObjectifSemaine($shop, $sem['du']);
    [$suivant, $motifSuivant] = brfObjectifSemaine($shop, $sem['suivante']['du']);
    // Les poubelles sur la même base que la vue Semaine (le CA hors TVA), la semaine d'avant aussi.
    $poub = brfPoubellesPct($shop, $sem['du']);
    $poubAvant = is_array($avant) ? brfPoubellesPct($shop, (string) $avant['du']) : null;
    $raisons = array_filter(['objectif' => $motif, 'objectifSuivant' => $motifSuivant,
        'poubelles' => $poub === null ? 'invendus non lus au panel' : null]);
    return ['objectifPct' => $cible !== null && $cible > 0 ? round(100 * $ca / $cible, 1) : null, 'objectifRealise' => round($ca, 2),
        'objectifCible' => $cible, 'objectifSuivant' => $suivant,
        'caN1Pct' => $ca1 !== null && $ca1 > 0 ? round(100 * ($ca - $ca1) / $ca1, 1) : null,
        'poubellesPct' => $poub !== null ? round($poub, 1) : null,
        'poubellesEcart' => $poub !== null && $poubAvant !== null ? round($poub - $poubAvant, 1) : null,
        'poubellesTop' => brfPoubellesTop($shop, $sem['du'], $sem['au'])] + ($raisons !== [] ? ['raisons' => $raisons, 'partiel' => true] : []);
}

/** Un avis cité : la note, le texte (220 caractères au plus), le jour de la semaine. */
function brfAvisCite(array $a): array
{
    $t = trim(preg_replace('/\s+/u', ' ', (string) ($a['comment'] ?? '')) ?? '');
    if (mb_strlen($t) > 220) { $t = rtrim(mb_substr($t, 0, 219)) . '…'; }
    return ['note' => (int) $a['rating'], 'texte' => $t, 'jour' => BRF_JOURS[(int) date('N', strtotime((string) $a['reviewed_at'])) - 1]];
}

/** 2. Les clients : la note Google, les avis de la semaine, le meilleur (4 étoiles et plus) et le plus bas (3 et moins). */
function brfPartieClients(int $shop, array $sem): array
{
    brfSource('reputationFiche');
    $f = brfMuet(reputationFiche((string) $shop), 'fiche Google introuvable pour ce magasin');
    if (!empty($f['indispo'])) { throw new BrfIndispo((string) ($f['raison'] ?? 'réputation Google indisponible')); }
    $cible = function_exists('reputationCible') ? reputationCible() : 4.5;
    try {
        $avis = Db::rows('SELECT rating, comment, reviewed_at FROM mar_avis WHERE shop_id = ? AND reviewed_at >= ? AND reviewed_at < ?',
            [(string) $shop, $sem['du'] . ' 00:00:00', $sem['suivante']['du'] . ' 00:00:00']);
    } catch (Throwable $e) {
        throw new BrfIndispo('avis Google illisibles (table des avis absente)');
    }
    $notes = array_map(static fn ($a) => (int) $a['rating'], $avis);
    // Le texte d'abord, puis le plus récent : un avis sans commentaire ne se cite pas s'il y en a un autre.
    $choisir = static function (array $liste, int $sens): ?array {
        usort($liste, static fn ($a, $b) => [$sens * (int) $b['rating'], trim((string) $b['comment']) !== '', (string) $b['reviewed_at']]
            <=> [$sens * (int) $a['rating'], trim((string) $a['comment']) !== '', (string) $a['reviewed_at']]);
        return $liste === [] ? null : brfAvisCite($liste[0]);
    };
    $moyenne = $notes === [] ? null : array_sum($notes) / count($notes);
    return ['reponse' => brfReponseClients($moyenne, $notes === [] ? null : min($notes), $cible),
        'note' => isset($f['note']) ? (float) $f['note'] : null, 'avis' => (int) ($f['avis'] ?? 0), 'cible' => $cible,
        'semaineN' => count($notes), 'semaineMoyenne' => $moyenne === null ? null : round($moyenne, 1),
        'meilleur' => $choisir(array_values(array_filter($avis, static fn ($a) => (int) $a['rating'] >= 4)), 1),
        'plusBas' => $choisir(array_values(array_filter($avis, static fn ($a) => (int) $a['rating'] <= 3)), -1)];
}

/** Le relevé des tickets par vendeuse (pvLignesJour) : les 7 jours de la semaine et les 7 d'avant. */
function brfReleves(int $shop, array $sem): array
{
    brfSource('pvLignesJour');
    $cout = 0;
    $lire = static function (string $lundi) use ($shop, &$cout): array {
        $jours = []; $manque = 0;
        foreach (brfJours($lundi) as $j) {
            $e = pvLignesJour($shop, $j, $cout);
            if ($e === null) { $manque++; } else { $jours[] = $e; }
        }
        return [$jours, $manque];
    };
    [$jours, $manque] = $lire($sem['du']);
    if ($jours === []) { throw new BrfIndispo('relevé des tickets indisponible (TF Buddy n’a pas répondu)'); }
    [$avant, $manqueAvant] = $lire(date('Y-m-d', strtotime($sem['du'] . ' -7 days')));
    return ['jours' => $jours, 'manque' => $manque, 'avant' => $avant, 'manqueAvant' => $manqueAvant];
}

/**
 * Les jours d'un relevé sommés pour le magasin : tickets, lignes, CA HT chiffré, coût ; les tickets par vendeuse ; et
 * `sansMarge` = les jours qui ont des tickets mais pas de marge — gravés avant la marge (sans « vH », version 3) ou sans
 * aucune vente chiffrée (coûts de recette absents à la lecture). Leur marge n'est pas encore là : la semaine est partielle.
 */
function brfSommeReleve(array $jours): array
{
    $s = ['t' => 0, 'l' => 0, 'vCH' => 0.0, 'cC' => 0.0, 'par' => [], 'sansMarge' => 0];
    foreach ($jours as $jour) {
        $t = 0; $vCH = 0.0; $sansVH = false;
        foreach ($jour as $id => $e) {
            $s['t'] += (int) ($e['t'] ?? 0);
            $s['l'] += (int) ($e['l'] ?? 0);
            $s['vCH'] += (float) ($e['vCH'] ?? 0);
            $s['cC'] += (float) ($e['cC'] ?? 0);
            $s['par'][$id] = ($s['par'][$id] ?? 0) + (int) ($e['t'] ?? 0);
            $t += (int) ($e['t'] ?? 0);
            $vCH += (float) ($e['vCH'] ?? 0);
            if ((int) ($e['t'] ?? 0) > 0 && !array_key_exists('vH', (array) $e)) { $sansVH = true; }
        }
        if ($t > 0 && ($sansVH || $vCH <= 0)) { $s['sansMarge']++; }
    }
    return $s;
}

/** La marge brute HT en % du CA HT chiffré ; null sans vente chiffrée (« marge à venir », jamais 0 %). */
function brfMargeDe(array $s): ?float
{
    return $s['vCH'] > 0 ? round(100 * ($s['vCH'] - $s['cC']) / $s['vCH'], 1) : null;
}

/** L'objectif d'articles par ticket du magasin pour un mois (venteCrossTarget, réglage venteCrossTargets) ; null sans. */
function brfObjectifArticles(int $shop, string $mois): ?float
{
    if (!function_exists('venteCrossTarget')) { return null; }
    $cfg = function_exists('motReglage') ? motReglage('venteCrossTargets') : null;
    return venteCrossTarget(is_array($cfg) ? $cfg : [], (string) $shop, $mois);
}

/** 3. Les vendeuses : prénom, articles par ticket et marge en % — jamais un montant en euros, jamais une autre donnée. */
function brfPartieVendeuses(int $shop, array $sem, array $rel): array
{
    $s = brfSommeReleve($rel['jours']);
    $sA = brfSommeReleve($rel['avant']);
    $objectif = brfObjectifArticles($shop, substr($sem['du'], 0, 7));
    $marge = brfMargeDe($s);
    $margeAvant = $rel['avant'] !== [] ? brfMargeDe($sA) : null;
    $articles = $s['t'] > 0 ? round($s['l'] / $s['t'], 2) : null;
    // Les vendeuses que le Cockpit ne nomme pas encore sont relues au panel (venteEmployesConnus, la règle des
    // pointages) : sans cela, une embauche récente paraissait « Vendeuse 141 » (en ligne, 12/12/2026).
    $ids = array_values(array_filter(array_map('intval', array_keys($s['par']))));
    $emp = function_exists('venteEmployesConnus') ? venteEmployesConnus($ids) : (function_exists('venteEmployes') ? venteEmployes() : []);
    // « Bienvenue ! » seulement si la semaine d'avant a été lue en entier : un jour muet ne fait pas une nouvelle.
    $complet = $rel['avant'] !== [] && $rel['manqueAvant'] === 0;
    $prenoms = [];
    foreach (array_keys($s['par']) as $id) {
        if ((int) $id === 0) { continue; }   // une caisse sans vendeuse : comptée pour le magasin, pas une ligne
        $prenoms[$id] = ['prenom' => brfPrenomDe((string) ($emp[$id]['nom'] ?? ''), (int) $id),
            'nouvelle' => $complet && empty($sA['par'][$id])];
    }
    $jours = array_map(static fn (array $j): array => array_diff_key($j, [0 => true]), $rel['jours']);
    $lignes = array_map(static fn (array $l): array => ['prenom' => $l['prenom'], 'articles' => $l['articles'], 'marge' => $l['marge'],
        'mot' => $l['mot'], 'ton' => $l['ton']], brfVendeuses($jours, $prenoms, $objectif, $marge));
    // Sans objectif d'articles réglé, la semaine d'avant en tient lieu ; sans l'une ni l'autre, pas de réponse.
    $articlesAvant = $sA['t'] > 0 ? round($sA['l'] / $sA['t'], 2) : null;
    $cibleArticles = $objectif ?? $articlesAvant;
    // Les jours de tickets sans marge (gravés avant la marge, ou lus sans coûts de recette) : la marge de la semaine,
    // ou celle de la semaine d'avant qui sert de repère, n'est que partielle — la réponse ne se garde que dix minutes.
    $margeManque = $s['sansMarge'] + $sA['sansMarge'];
    return ['reponse' => $cibleArticles === null ? null : brfReponseVendeuses($articles, $cibleArticles, $marge, $margeAvant), 'objectif' => $objectif,
        'margeMagasin' => $marge, 'margeAvant' => $margeAvant, 'articles' => $articles,
        'articlesAvant' => $articlesAvant, 'lignes' => $lignes]
        + ($rel['manque'] > 0 ? ['joursManquants' => $rel['manque'], 'partiel' => true] : [])
        + ($margeManque > 0 ? ['margeJoursManquants' => $margeManque, 'partiel' => true] : []);
}

/** Les produits à grosse marge à proposer : les 2 plus margés (HT) de chaque famille principale (ep_stats_ventes). */
function brfPartieAPousser(int $shop, array $sem): array
{
    brfSource('ep_stats_ventes');
    $r = brfAvecGet(['shop' => (string) $shop, 'vue' => 'semaine', 'date' => $sem['du']], 'ep_stats_ventes');
    if (isset($r['error'])) { throw new BrfIndispo('statistiques de vente : ' . (string) $r['error']); }
    if (!is_array($r['categories'] ?? null)) { throw new BrfIndispo('statistiques de vente muettes'); }
    $cats = [];
    foreach ($r['categories'] as $c) {
        $groupe = trim((string) ($c['groupe'] ?? ''));
        $cats[] = ['groupe' => $groupe !== '' ? $groupe : (string) ($c['nom'] ?? 'Autres'),
            'produits' => array_map(static fn ($p) => ['nom' => (string) ($p['nom'] ?? ''), 'vH' => (float) ($p['vHt'] ?? 0)]
                + (isset($p['mHt']) ? ['mH' => (float) $p['mHt']] : []), (array) ($c['produits'] ?? []))];
    }
    $familles = [];
    foreach (brfTopMarge($cats, 2) as $f => $prods) { $familles[] = ['famille' => (string) $f, 'produits' => $prods]; }
    // Les tickets de la semaine pas tous lus (budget de la requête épuisé : le reste se lit à la relecture suivante).
    $lu = (array) ($r['produits'] ?? []);
    $partiel = (array_key_exists('complet', $lu) && $lu['complet'] === false) || !empty($lu['aSuivre']);
    return ['familles' => $familles] + ($partiel ? ['partiel' => true] : []);
}

/**
 * La place dans le réseau : le rang du magasin sur l'évolution du CA face au N-1, parmi les magasins qui ont un N-1,
 * la semaine briefée et celle d'avant. Seuls `rang`, `sur` et `avant` sortent : jamais un nom ni un chiffre d'un autre.
 */
function brfPartiePlace(int $shop, array $sem): array
{
    brfSource('ep_ventes_reseau');
    $r = brfAvecGet(['vue' => 'semaine', 'date' => $sem['du'], 'n' => 2], 'ep_ventes_reseau');
    $rang = static function (int $i) use ($r, $shop): ?array {
        $mien = null; $evols = [];
        foreach ((array) ($r['magasins'] ?? []) as $m) {
            $p = $m['periodes'][$i] ?? null;
            $n1 = is_array($p['n1'] ?? null) ? (float) ($p['n1']['ca'] ?? 0) : 0.0;
            // Un magasin muet cette semaine-là (ni le panel ni la caisse : `source` null) ne compte pas : sinon il
            // passerait pour −100 % et gonflerait le nombre de magasins classés.
            if (!is_array($p) || $n1 <= 0 || ($p['source'] ?? null) === null) { continue; }
            $ev = ((float) $p['ca'] - $n1) / $n1;
            $evols[] = $ev;
            if ((string) ($m['id'] ?? '') === (string) $shop) { $mien = $ev; }
        }
        if ($mien === null) { return null; }
        return [1 + count(array_filter($evols, static fn ($e) => $e > $mien)), count($evols)];
    };
    $cette = brfMuet($rang(1), 'pas d’an passé à comparer : la place se compte sur l’évolution du CA face au N-1');
    $avant = $rang(0);
    return ['rang' => $cette[0], 'sur' => $cette[1], 'avant' => $avant[0] ?? null];
}

/** Le mot de la semaine, depuis les parties déjà calculées (une partie indisponible ne compte pas) ; « on vise » = l'objectif de CA en € de la semaine qui commence. */
/** Le prénom affiché d'une vendeuse : le premier mot de son nom ; « Vendeuse » quand le Cockpit ne la nomme pas
 *  (jamais son identifiant interne : « Employé 141 » est le nom de repli du Cockpit). */
const BRF_SANS_NOM = 'Vendeuse';
function brfPrenomDe(string $nom, int $id): string
{
    $nom = trim($nom);
    if ($nom === '' || $nom === 'Employé ' . $id) { return BRF_SANS_NOM; }
    return (string) preg_split('/\s+/u', $nom)[0];
}

function brfPartieMot(array $p): array
{
    $dispo = static fn (string $k) => empty($p[$k]['indispo']) ? $p[$k] : [];
    $top = null;
    foreach ($dispo('vendeuses')['lignes'] ?? [] as $l) {
        // Une Top que personne ne nomme (« Vendeuse ») ne se cite pas dans le mot : elle reste dans le tableau.
        if ($l['mot'] === 'Top de la semaine' && $l['prenom'] !== BRF_SANS_NOM) { $top = ['prenom' => $l['prenom'], 'articles' => $l['articles'], 'marge' => $l['marge']]; }
    }
    return brfMot(['trafic' => $dispo('trafic')['reponse'] ?? null, 'clients' => $dispo('clients')['reponse'] ?? null,
        'objectifPct' => $dispo('chiffres')['objectifPct'] ?? null, 'top' => $top,
        'objectifSuivant' => $dispo('chiffres')['objectifSuivant'] ?? null]);
}

/** Tout ce qui se garde (sans les défis, relus à chaque fois) : en-tête, mot, chiffres, trafic, clients, vendeuses, à pousser. */
function brfCalculer(int $shop, array $sem): array
{
    $ventes = brfPartie(static fn () => brfVentes($shop, $sem));
    $releves = brfPartie(static fn () => brfReleves($shop, $sem));
    $p = [
        'entete' => ['magasin' => brfNomMagasin($shop), 'place' => brfPartie(static fn () => brfPartiePlace($shop, $sem))],
        'mot' => [],
        'chiffres' => brfSiDispo($ventes, static fn () => brfPartieChiffres($shop, $sem, $ventes)),
        'trafic' => brfSiDispo($ventes, static fn () => brfPartieTrafic($ventes)),
        'clients' => brfPartie(static fn () => brfPartieClients($shop, $sem)),
        'vendeuses' => brfSiDispo($releves, static fn () => brfPartieVendeuses($shop, $sem, $releves)),
        'aPousser' => brfPartie(static fn () => brfPartieAPousser($shop, $sem)),
    ];
    $p['mot'] = brfPartie(static fn () => brfPartieMot($p));
    return $p;
}

/**
 * Une partie au moins est-elle indisponible ou partielle (un jour de tickets non lu, des invendus non lus, un objectif à
 * fixer, des statistiques pas toutes lues) ? Alors la réponse ne se garde que dix minutes, jamais pour de bon.
 */
function brfIncomplet(array $p): bool
{
    foreach ([$p['entete']['place'] ?? [], $p['mot'] ?? [], $p['chiffres'] ?? [], $p['trafic'] ?? [], $p['clients'] ?? [], $p['vendeuses'] ?? [], $p['aPousser'] ?? []] as $x) {
        if (!empty($x['indispo']) || !empty($x['partiel']) || !empty($x['joursManquants']) || !empty($x['raisons'])) { return true; }
    }
    return false;
}

/** La réponse gardée sert-elle encore ? Définitive lue 7 jours après la fin de la semaine (ventesGardeValable), sinon une heure. */
function brfCacheValable(mixed $c, string $au): bool
{
    if (!is_array($c) || ($c['version'] ?? 0) !== BRF_CACHE_VERSION || !is_array($c['v'] ?? null)) { return false; }
    $quand = (int) ($c['quand'] ?? 0);
    if (!empty($c['incomplet'])) { return $quand > time() - BRF_CACHE_INCOMPLET; }
    return function_exists('ventesGardeValable') ? ventesGardeValable($quand, $au) : $quand > time() - 3600;
}

/** Garde la réponse (`ceo_app_setting`, comme les autres lectures de ventes) ; une écriture ratée ne casse rien. */
function brfGraver(string $cle, array $p): void
{
    $v = ['version' => BRF_CACHE_VERSION, 'quand' => time(), 'incomplet' => brfIncomplet($p), 'v' => $p];
    try {
        if (function_exists('svGrave')) { svGrave($cle, $v); return; }
        Db::exec('INSERT INTO ceo_app_setting VALUES (?,?) ON DUPLICATE KEY UPDATE value = VALUES(value)', [$cle, json_encode($v, JSON_UNESCAPED_UNICODE)]);
    } catch (Throwable $e) {
        error_log('briefing du lundi, cache : ' . $e->getMessage());
    }
}

/**
 * Le briefing d'un magasin pour la semaine close qui contient $date (d'office la semaine passée). Chaque partie porte
 * `indispo` et `raison` si sa source se tait ; les autres s'affichent. Les défis se relisent à chaque appel.
 */
function brfAssembler(int $shop, string $date, ?string $aujourdhui = null): array
{
    $auj = $aujourdhui ?? date('Y-m-d');
    $sem = brfSemaine($date, $auj);
    $cle = 'brf:' . $shop . ':' . $sem['du'];
    $c = function_exists('setting') ? setting($cle) : null;
    if (brfCacheValable($c, $sem['au'])) {
        $p = $c['v'];
    } else {
        $p = brfCalculer($shop, $sem);
        brfGraver($cle, $p);
    }
    return ['semaine' => $sem, 'permises' => brfSemainesPermises($auj), 'entete' => $p['entete'], 'mot' => $p['mot'],
        'chiffres' => $p['chiffres'], 'trafic' => $p['trafic'], 'clients' => $p['clients'], 'vendeuses' => $p['vendeuses'],
        'aPousser' => $p['aPousser'], 'defis' => brfPartie(static fn () => brfPartieDefis($shop, $sem, $p))];
}

/* ======================================================================================================================
   LES DÉFIS DE LA SEMAINE — la seule écriture : la réponse du magasin à chaque question du siège.
   ====================================================================================================================== */

/** La table des réponses : une par magasin, semaine (le lundi où le défi se joue) et question. */
function brfSchema(): void
{
    static $fait = false;
    if ($fait) { return; }
    Db::exec('CREATE TABLE IF NOT EXISTS panel_briefing_reponse ('
        . 'id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,'
        . 'shop_id INT UNSIGNED NOT NULL,'
        . 'semaine DATE NOT NULL,'                    // le lundi de la semaine où le défi se joue
        . 'question VARCHAR(20) NOT NULL,'            // la clé d'une question de brfQuestions()
        . "texte VARCHAR(300) NOT NULL DEFAULT '',"
        . 'cible DECIMAL(10,2) NULL,'                 // vide = la cible du réseau
        . "par VARCHAR(80) NOT NULL DEFAULT '',"
        . 'le DATETIME NOT NULL,'
        . 'UNIQUE KEY u_brf_reponse (shop_id, semaine, question)'
        . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $fait = true;
}

/** Les questions du siège (réglage `brfQuestions`, PUT /parametres/brfQuestions) ; les trois par défaut sinon. */
function brfQuestions(): array
{
    $defaut = [['cle' => 'trafic', 'titre' => 'Le trafic', 'indicateur' => 'clients'],
        ['cle' => 'clients', 'titre' => 'Les clients', 'indicateur' => 'google'],
        ['cle' => 'vendeuses', 'titre' => 'Les vendeuses', 'indicateur' => 'articles']];
    $q = function_exists('setting') ? setting('brfQuestions') : null;
    if (!is_array($q)) { return $defaut; }
    $out = []; $vu = [];
    foreach ($q as $x) {
        if (!is_array($x)) { continue; }
        $cle = (string) ($x['cle'] ?? '');
        $ind = (string) ($x['indicateur'] ?? '');
        if (preg_match('/^[a-z][a-z0-9_]{0,19}$/', $cle) !== 1 || !in_array($ind, BRF_INDICATEURS, true) || isset($vu[$cle])) { continue; }
        $vu[$cle] = true;
        $titre = trim((string) ($x['titre'] ?? ''));
        $out[] = ['cle' => $cle, 'titre' => mb_substr($titre !== '' ? $titre : $cle, 0, 60), 'indicateur' => $ind]
            + (is_numeric($x['cible'] ?? null) ? ['cible' => (float) $x['cible']] : []);
    }
    return $out !== [] ? $out : $defaut;
}

/** Une cible saisie (« 1 180 », « 1,50 ») : un nombre positif à deux décimales, ou null. */
function brfCible(mixed $v): ?float
{
    if (is_int($v) || is_float($v)) { $v = (string) $v; }
    if (!is_string($v)) { return null; }
    $v = str_replace([' ', "\u{00A0}", "\u{202F}", ','], ['', '', '', '.'], trim($v));
    if ($v === '' || !is_numeric($v) || (float) $v < 0 || (float) $v > 99999999) { return null; }
    return round((float) $v, 2);
}

/** Les défis : pour chaque question, la réponse de la semaine qui commence, la valeur de la semaine briefée et ce qu'avait dit celle-ci. */
function brfPartieDefis(int $shop, array $sem, array $p): array
{
    brfSchema();
    $rows = Db::rows('SELECT semaine, question, texte, cible FROM panel_briefing_reponse WHERE shop_id = ? AND semaine IN (?, ?)',
        [$shop, $sem['du'], $sem['suivante']['du']]);
    $par = [];
    foreach ($rows as $r) { $par[substr((string) $r['semaine'], 0, 10)][(string) $r['question']] = $r; }
    $dispo = static fn (string $k) => empty($p[$k]['indispo']) ? $p[$k] : [];
    $valeurs = ['clients' => $dispo('trafic')['tickets'] ?? null, 'google' => $dispo('clients')['semaineMoyenne'] ?? null,
        'articles' => $dispo('vendeuses')['articles'] ?? null];
    $out = [];
    foreach (brfQuestions() as $q) {
        $s = $par[$sem['suivante']['du']][$q['cle']] ?? null;
        $a = $par[$sem['du']][$q['cle']] ?? null;
        $val = $valeurs[$q['indicateur']] ?? null;
        $out[] = ['cle' => $q['cle'], 'titre' => $q['titre'], 'indicateur' => $q['indicateur'],
            'texte' => $s === null ? '' : (string) $s['texte'],
            'cible' => $s !== null && $s['cible'] !== null ? (float) $s['cible'] : ($q['cible'] ?? null),
            'cibleSaisie' => $s !== null && $s['cible'] !== null ? (float) $s['cible'] : null,   // celle du magasin seule (la cible ci-dessus retombe sur celle du réseau)
            'valeur' => $val,
            'avant' => $a === null ? null : ['texte' => (string) $a['texte'], 'valeur' => $val,
                'cible' => $a['cible'] !== null ? (float) $a['cible'] : ($q['cible'] ?? null)]];
    }
    return $out;
}

/**
 * Écrit les réponses du magasin aux défis d'une semaine : $reponses = [clé => ['texte', 'cible']], clés de
 * brfQuestions() seulement, texte rogné à 300, cible numérique ou null ; `semaine` = le lundi de la semaine en cours ou
 * de la suivante. Remplace la réponse déjà écrite ; texte et cible vides la retirent. Les défis ne sont pas gardés avec
 * le briefing (brfPartieDefis les relit à chaque appel) : rien à vider.
 */
function brfDefisEcrire(int $shop, string $semaine, array $reponses, string $par, ?string $aujourdhui = null): array
{
    $auj = new DateTimeImmutable($aujourdhui ?? date('Y-m-d'));
    $lundi = $auj->modify('-' . ((int) $auj->format('N') - 1) . ' days');
    if (!in_array($semaine, [$lundi->format('Y-m-d'), $lundi->modify('+7 days')->format('Y-m-d')], true)) {
        return ['ok' => false, 'code' => 422, 'error' => 'Les défis s’écrivent pour la semaine en cours ou la suivante (son lundi).'];
    }
    $cles = array_column(brfQuestions(), 'cle');
    $propres = [];
    foreach ($reponses as $k => $r) {
        if (!in_array((string) $k, $cles, true)) {
            return ['ok' => false, 'code' => 422, 'error' => 'Question inconnue : « ' . mb_substr((string) $k, 0, 20) . ' ».'];
        }
        if (!is_array($r)) { return ['ok' => false, 'code' => 422, 'error' => 'Réponse illisible pour « ' . $k . ' ».']; }
        $propres[(string) $k] = ['texte' => mb_substr(trim((string) ($r['texte'] ?? '')), 0, 300), 'cible' => brfCible($r['cible'] ?? null)];
    }
    brfSchema();
    $le = date('Y-m-d H:i:s');
    foreach ($propres as $k => $r) {
        if ($r['texte'] === '' && $r['cible'] === null) {
            Db::exec('DELETE FROM panel_briefing_reponse WHERE shop_id = ? AND semaine = ? AND question = ?', [$shop, $semaine, $k]);
            continue;
        }
        Db::exec('INSERT INTO panel_briefing_reponse (shop_id, semaine, question, texte, cible, par, le) VALUES (?,?,?,?,?,?,?)'
            . ' ON DUPLICATE KEY UPDATE texte = VALUES(texte), cible = VALUES(cible), par = VALUES(par), le = VALUES(le)',
            [$shop, $semaine, $k, $r['texte'], $r['cible'], mb_substr($par, 0, 80), $le]);
    }
    return ['ok' => true, 'semaine' => $semaine, 'reponses' => $propres];
}

/* ======================================================================================================================
   LA ROUTE
   ====================================================================================================================== */

function brfErreur(int $code, string $msg): array
{
    http_response_code($code);
    return ['error' => $msg];
}

/** Qui écrit (la session) : son nom, sinon « magasin ». */
function brfQui(): string
{
    $i = function_exists('accesIdentite') ? accesIdentite() : null;
    $nom = is_array($i) ? trim((string) ($i['nom'] ?? '')) : '';
    return $nom !== '' ? $nom : 'magasin';
}

/**
 * GET /dashboard/briefing?shop=4[&date=YYYY-MM-DD] — le briefing du lundi d'un magasin pour la semaine close qui
 * contient la date (d'office la semaine passée ; hors des 12 dernières semaines closes, la plus proche).
 */
function brfEpLire(): array
{
    $shop = (int) ($_GET['shop'] ?? 0);
    if ($shop <= 0) { return brfErreur(400, 'shop manquant'); }
    $auj = date('Y-m-d');
    $date = (string) ($_GET['date'] ?? '');
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    if ($d === false || $d->format('Y-m-d') !== $date) { $date = $auj; }
    $du = brfSemaine($date, $auj)['du'];
    $permises = brfSemainesPermises($auj);
    if (!in_array($du, $permises, true)) { $du = $du > $permises[0] ? $permises[0] : (string) end($permises); }
    return brfAssembler($shop, $du, $auj);
}

/** POST /dashboard/briefing/defis {shop, semaine, reponses: {clé: {texte, cible}}} — les défis de la semaine. */
function brfEpDefis(): array
{
    $b = function_exists('body') ? body() : [];
    $shop = (int) ($b['shop'] ?? 0);
    if ($shop <= 0) { return brfErreur(400, 'shop manquant'); }
    $r = brfDefisEcrire($shop, (string) ($b['semaine'] ?? ''), is_array($b['reponses'] ?? null) ? $b['reponses'] : [], brfQui());
    return $r['ok'] ? $r : brfErreur((int) $r['code'], (string) $r['error']);
}

/** Le routeur du module : null si la route n'est pas la sienne. */
function brfRoute(string $method, string $path): ?array
{
    if ($path !== '/dashboard/briefing' && !str_starts_with($path, '/dashboard/briefing/')) { return null; }
    if ($method === 'GET' && $path === '/dashboard/briefing') { return brfEpLire(); }
    if ($method === 'POST' && $path === '/dashboard/briefing/defis') { return brfEpDefis(); }
    return brfErreur(404, 'route inconnue');
}
