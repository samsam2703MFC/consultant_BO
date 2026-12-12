<?php
declare(strict_types=1);

/**
 * Briefing du lundi — les règles (fonctions pures).
 *
 * Demande de Sam, 12/12/2026 : une feuille A4 du lundi qui répond à trois questions sur la semaine close — le trafic
 * augmente-t-il, nos clients sont-ils contents, nos vendeuses vendent-elles bien et des produits à grosse marge.
 * Spec : docs/superpowers/specs/2026-12-12-briefing-lundi-design.md (« La page : trois questions »).
 *
 * Ce fichier ne contient que des fonctions pures (aucune base, aucun réseau, aucun require) : il se charge seul.
 * Préfixe global : `brf`.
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

/** Les vendeuses de la semaine : somme des jours, 20 tickets au moins, triées par articles par ticket. */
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
            [$l['mot'], $l['ton']] = ['Top de la semaine', 'or'];
        } elseif ($objectif !== null && $l['articles'] >= $objectif) {
            [$l['mot'], $l['ton']] = ['Objectif atteint', 'ok'];
        } elseif (!empty($prenoms[$l['id']]['nouvelle'])) {
            $l['mot'] = 'Bienvenue !';
        } elseif ($objectif === null) {
            $l['mot'] = $belle ? 'Belle marge !' : '';
        } elseif ($belle) {
            $l['mot'] = 'Belle marge, encore ' . brfEcartArticles($objectif - $l['articles']) . ' !';
        } elseif ($l['marge'] !== null) {
            $l['mot'] = 'Proposer les produits ci-dessous';
        } else {
            $l['mot'] = 'Encore ' . brfEcartArticles($objectif - $l['articles']) . ' !';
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
            . ' par ticket' . (($t['marge'] ?? null) !== null ? ' et ' . brfPct((float) $t['marge']) . ' de marge' : '') . '.';
    }
    if (($faits['objectifSuivant'] ?? null) !== null) {
        $morceaux[] = 'Cette semaine, on vise ' . number_format((float) $faits['objectifSuivant'], 2, ',', '') . ' articles par ticket.';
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
