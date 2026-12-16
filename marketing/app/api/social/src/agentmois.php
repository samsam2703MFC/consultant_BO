<?php
declare(strict_types=1);

/*
 * Les posts du mois du community manager (12/12/2026).
 *
 * Sam : « propose-moi des posts sur tout le mois (que veux-tu pousser ? as-tu des promotions spécifiques que tu veux
 * mettre, par exemple tous les jeudis ? est-ce que tu as un événement spécial ? input pour créer le visuel) », puis, devant
 * la maquette consultant_BO panel/docs/maquettes/cm-promos-creneaux-mois : « Coder la maquette, rajouter nombre de posts sur
 * le mois et la structure (max 12 posts) ».
 *
 *   POST /integration/franchise/mois {shop, brief, apercu}
 *
 * Le mois : quatre semaines à partir de lundi prochain (SF_AB_MOIS_JOURS), au quota de chaque semaine et aux jours du
 * réseau. Le plan est fait ici, sans modèle d'IA, dans cet ordre :
 *   1. l'événement (le jour même s'il est ouvert, sinon le jour ouvert le plus proche avant) ;
 *   2. le rendez-vous de chaque semaine (« tous les jeudis : Cannellonis & Baguette ») ;
 *   3. les promotions choisies, à leurs jours seulement (leurs créneaux de TF Buddy), une par semaine à tour de rôle ;
 *   4. les produits à pousser, jusqu'au nombre de posts demandé (SF_AB_MOIS_MAX au plus), répartis sur les semaines.
 * Chaque post est une proposition comme celles des posts prêts (sfAbPrete : relue, son modèle du réseau, son visuel) ;
 * rien n'est programmé ici : « Programmer » est le clic du franchisé (sfAbProgrammer). `apercu: false` rend la structure
 * sans dessiner les visuels (le brief qui se remplit).
 */

const SF_AB_MOIS_MAX = 12;     // posts du mois au plus (Sam : « max 12 posts » ; 3 par semaine × 4)
const SF_AB_MOIS_JOURS = 28;   // quatre semaines, de lundi prochain au dimanche
const SF_AB_MOIS_PROMOS = 6;   // promotions choisies au plus
const SF_AB_MOIS_PRODUITS = 12; // produits à pousser au plus

/** Le premier jour du mois des posts : lundi prochain. */
function sfAbMoisDebut(): string
{
    return date('Y-m-d', (int) strtotime('next monday'));
}

/** Les 28 jours du mois : ouvert ou non (et pourquoi), déjà prévus, les places de chaque semaine. */
function sfAbMoisCalendrier(string $shop, ?string $debut = null): array
{
    $r = sfRegles();
    $debut ??= sfAbMoisDebut();
    $fin = date('Y-m-d', (int) strtotime($debut . ' +' . (SF_AB_MOIS_JOURS - 1) . ' days'));
    $prevus = [];
    foreach (sfCmPrevus($shop, $debut, $fin) as $p) { $prevus[$p['jour']][] = $p['qui'] . ' · ' . $p['titre']; }
    $jours = []; $places = [];
    for ($i = 0; $i < SF_AB_MOIS_JOURS; $i++) {
        $d = date('Y-m-d', (int) strtotime($debut . ' +' . $i . ' days'));
        $l = sfLundi($d);
        $places[$l] ??= max(0, (int) $r['quotaSemaine'] - sfQuotaUtilise($shop, $d));
        $raison = match (true) {
            strtotime($d . ' ' . $r['heureMax']) < time() + $r['delaiMinHeures'] * 3600 => 'trop proche',
            strtotime($d . ' ' . $r['heureMin']) > time() + $r['horizonJours'] * 86400 => 'trop loin',
            !in_array((int) date('w', (int) strtotime($d)), $r['jours'], true) => 'fermé par le réseau',
            $places[$l] < 1 => 'quota de la semaine atteint',
            default => null,
        };
        $jours[] = ['jour' => $d, 'ouvert' => $raison === null, 'raison' => $raison, 'prevus' => count($prevus[$d] ?? [])];
    }
    return ['debut' => $debut, 'fin' => $fin, 'jours' => $jours, 'places' => $places, 'quota' => (int) $r['quotaSemaine']];
}

/** Le brief du mois, relu : rien n'est pris tel quel. */
function sfAbMoisBrief(mixed $b): array
{
    $b = is_array($b) ? $b : [];
    $ids = static fn ($v, int $max): array => array_slice(array_values(array_unique(array_map('strval', array_filter((array) $v, static fn ($x) => is_scalar($x) && (string) $x !== '')))), 0, $max);
    $num = static fn ($v): int => is_numeric($v) ? (int) $v : 0;
    $rdv = is_array($b['rdv'] ?? null) ? $b['rdv'] : [];
    $rj = $num($rdv['jour'] ?? 0);
    return [
        'produits' => $ids($b['produits'] ?? [], SF_AB_MOIS_PRODUITS),
        'choisir' => !empty($b['choisir']),
        'promos' => array_slice(array_values(array_unique(array_filter(array_map($num, (array) ($b['promos'] ?? [])), static fn ($x) => $x > 0))), 0, SF_AB_MOIS_PROMOS),
        'rdv' => $rj >= 1 && $rj <= 7 ? ['jour' => $rj, 'promo' => $num($rdv['promo'] ?? 0) ?: null, 'produit' => is_scalar($rdv['produit'] ?? null) && (string) $rdv['produit'] !== '' ? (string) $rdv['produit'] : null] : null,
        'evenement' => is_array($b['evenement'] ?? null) && trim((string) ($b['evenement']['quoi'] ?? '')) !== '' ? $b['evenement'] : null,
        'total' => max(1, min(SF_AB_MOIS_MAX, $num($b['total'] ?? SF_AB_MOIS_MAX) ?: SF_AB_MOIS_MAX)),
        'prix' => !array_key_exists('prix', $b) || !empty($b['prix']),
    ];
}

/**
 * Le jour où placer un post : parmi `$candidats` (ouverts, libres, dans une semaine qui a encore une place), celui qui est
 * le plus loin des posts déjà placés ; à égalité, le plus tôt. Null : aucun.
 */
function sfAbMoisChoisir(array $candidats, array $pris, array $places): ?string
{
    $meilleur = null; $ecart = -1;
    foreach ($candidats as $j) {
        if (isset($pris[$j]) || ($places[sfLundi($j)] ?? 0) < 1) { continue; }
        $e = PHP_INT_MAX;
        foreach (array_keys($pris) as $p) { $e = min($e, (int) abs(((int) strtotime($j) - (int) strtotime($p)) / 86400)); }
        if ($e > $ecart) { $meilleur = $j; $ecart = $e; }
    }
    return $meilleur;
}

/**
 * Le plan du mois : {debut, fin, calendrier, semaines, plan, structure, notes, max, demande}. Chaque ligne du plan :
 * {jour, genre (evenement | rdv | promotion | produit), libelle, proposition}.
 */
function sfAbMois(string $shop, array $b): array
{
    $brief = sfAbMoisBrief($b['brief'] ?? null);
    $apercu = !array_key_exists('apercu', $b) || !empty($b['apercu']);
    $cal = sfAbMoisCalendrier($shop);
    $s = socShop($shop) ?? throw new HttpError(404, 'boutique inconnue');
    $L = sfLangue($s);
    $ouverts = array_column(array_filter($cal['jours'], static fn ($j) => $j['ouvert']), 'jour');
    $places = $cal['places'];
    $pris = [];
    $plan = [];
    $notes = [];
    $total = $brief['total'];

    // Les produits que la boutique peut pousser : la gamme en cours, les campagnes du réseau, son webshop ; avec photo.
    [$sources] = sfAbSources($shop);
    $permis = sfAbPermis($sources);
    $sansPhoto = sfAbSansPhoto($shop, $sources);
    $cat = [];
    foreach (sfCatalogue($shop) as $p) { $cat[(string) $p['id']] = $p; }
    $nom = static fn (string $id): string => (string) (($L === 'nl' && !empty($cat[$id]['nameNl'])) ? $cat[$id]['nameNl'] : ($cat[$id]['name'] ?? $id));
    $produits = array_values(array_filter($brief['produits'], static fn ($id) => isset($permis[$id]) && !isset($sansPhoto[$id])));
    foreach (array_diff($brief['produits'], $produits) as $id) { $notes[] = '« ' . $nom($id) . ' » n’est pas pris : ' . (isset($sansPhoto[$id]) ? 'pas de photo dans la médiathèque de TF Buddy.' : 'ni dans la gamme, ni dans une campagne, ni au webshop.'); }
    if (!$produits && $brief['choisir']) {
        // « Choisissez pour moi » : la gamme en cours d'abord, puis les meilleures ventes.
        foreach ($sources as $x) {
            if (($x['type'] ?? '') !== 'gamme') { continue; }
            foreach ((array) $x['produits'] as $p) { $id = (string) $p['id']; if (!isset($sansPhoto[$id]) && count($produits) < 4) { $produits[] = $id; } }
        }
        foreach (sfAbMeilleures($sources) as $id) { $id = (string) $id; if (!isset($sansPhoto[$id]) && !in_array($id, $produits, true) && count($produits) < 6) { $produits[] = $id; } }
    }

    // Les promotions choisies : relues dans celles de TF Buddy qui portent sur un produit de la boutique (sfAbPromos) ;
    // chacune posée sur un de ses produits (un produit à pousser d'abord).
    $promos = [];
    $promosDe = sfAbMoisPromos($shop, $cat, $brief['promos'] || $brief['rdv'] !== null);
    $cherche = array_values(array_unique(array_merge($produits, array_keys($permis))));
    foreach ($brief['promos'] as $pid) {
        foreach ($cherche as $id) {
            if (isset($sansPhoto[$id])) { continue; }
            foreach ($promosDe($id) as $x) { if ((int) $x['id'] === $pid) { $promos[$pid] = ['x' => $x, 'produit' => $id]; break 2; } }
        }
        if (!isset($promos[$pid])) { $notes[] = 'Une promotion choisie ne vaut plus pour un produit de votre boutique : elle n’est pas proposée.'; }
    }
    $promoNom = static fn (array $x): string => (string) $x['nom'];

    $poser = static function (string $jour, string $genre, string $libelle, array $p) use (&$pris, &$places, &$plan): void {
        $pris[$jour] = true;
        $places[sfLundi($jour)] = ($places[sfLundi($jour)] ?? 0) - 1;
        $plan[] = ['jour' => $jour, 'genre' => $genre, 'libelle' => $libelle, 'p' => $p];
    };

    // 1. L'événement.
    $ev = $brief['evenement'];
    if ($ev !== null && count($plan) < $total) {
        [$evLu, $evErr] = sfCmEvenement($ev, $cal['debut'], $L);
        if ($evErr !== null) { $notes[] = $evErr; }
        elseif ($evLu['jour'] > $cal['fin']) { $notes[] = 'L’événement du ' . sfDate($evLu['jour']) . ' tombe après le mois (jusqu’au ' . sfDate($cal['fin']) . ') : il n’est pas proposé.'; }
        else {
            $avant = array_reverse(array_values(array_filter($ouverts, static fn ($j) => $j <= $evLu['jour'] && ($places[sfLundi($j)] ?? 0) > 0)));
            $j = $avant[0] ?? null;
            if ($j === null) { $notes[] = 'Aucun jour ouvert avant l’événement du ' . sfDate($evLu['jour']) . ' : il n’est pas proposé.'; }
            else {
                $poser($j, 'evenement', $evLu['quoi'], ['modele' => 'fp-evenement-cm', 'evenement' => array_intersect_key($evLu, array_flip(['quoi', 'jour', 'de', 'a', 'phrase'])), 'fond' => 'ruby']);
                if ($j !== $evLu['jour']) { $notes[] = 'Le ' . sfDate($evLu['jour']) . ' n’est pas ouvert à la publication : l’événement est annoncé le ' . sfDate($j) . '.'; }
            }
        }
    }

    // 2. Le rendez-vous de chaque semaine.
    $rdv = $brief['rdv'];
    if ($rdv !== null) {
        $rp = $rdv['promo'] !== null ? ($promos[$rdv['promo']] ?? null) : null;
        if ($rdv['promo'] !== null && $rp === null) {
            // une promotion du rendez-vous pas encore lue : cherchée comme les autres
            foreach ($cherche as $id) { foreach ($promosDe($id) as $x) { if ((int) $x['id'] === $rdv['promo'] && !isset($sansPhoto[$id])) { $rp = ['x' => $x, 'produit' => $id]; break 2; } } }
        }
        $rprod = $rp === null && $rdv['produit'] !== null && isset($permis[$rdv['produit']]) && !isset($sansPhoto[$rdv['produit']]) ? $rdv['produit'] : null;
        if ($rp === null && $rprod === null) { $notes[] = 'Le rendez-vous de la semaine n’a ni promotion ni produit de la boutique : il n’est pas proposé.'; }
        else {
            $lib = $rp !== null ? $promoNom($rp['x']) : $nom($rprod);
            foreach ($ouverts as $j) {
                if (count($plan) >= $total) { break; }
                if ((int) date('N', (int) strtotime($j)) !== $rdv['jour'] || isset($pris[$j]) || ($places[sfLundi($j)] ?? 0) < 1) { continue; }
                if ($rp !== null && !socPromoVautLe($rp['x'], $j)) { continue; }
                $poser($j, 'rdv', $lib, $rp !== null ? ['promotion' => (int) $rp['x']['id'], 'produit' => $rp['produit']] : ['produit' => $rprod]);
            }
            $jn = SOC_PROMO_JN['fr'][$rdv['jour']];
            $faits = count(array_filter($plan, static fn ($x) => $x['genre'] === 'rdv'));
            if ($faits < 4) { $notes[] = 'Le rendez-vous du ' . $jn . ' : ' . $faits . ' semaine' . ($faits > 1 ? 's' : '') . ' sur 4 (les autres ' . $jn . 's sont fermés, complets' . ($rp !== null ? ' ou hors des jours de la promotion' : '') . ').'; }
        }
    }

    // 3 et 4. Les promotions (une par semaine, à tour de rôle) et les produits, jusqu'au nombre demandé, répartis.
    $semaines = array_keys($places);
    $file = [];
    for ($tour = 0; $tour < SF_AB_MOIS_MAX; $tour++) {
        foreach ($promos as $pid => $x) { $file[] = ['promotion', $pid]; }
        foreach ($produits as $id) { $file[] = ['produit', $id]; }
    }
    $parPromo = [];
    foreach ($file as [$genre, $id]) {
        if (count($plan) >= $total) { break; }
        if ($genre === 'promotion') {
            $x = $promos[$id]['x'];
            // une par semaine au plus : les semaines où elle n'a pas encore de post, dans l'ordre de leur remplissage
            $faites = $parPromo[$id] ?? [];
            $candidats = array_values(array_filter($ouverts, static fn ($j) => socPromoVautLe($x, $j) && !in_array(sfLundi($j), $faites, true)));
            $j = sfAbMoisChoisir($candidats, $pris, $places);
            if ($j === null) { continue; }
            $parPromo[$id][] = sfLundi($j);
            $poser($j, 'promotion', $promoNom($x), ['promotion' => (int) $id, 'produit' => $promos[$id]['produit']]);
        } else {
            // la semaine la moins remplie d'abord (la plus de places qui restent)
            usort($semaines, static fn ($a, $b) => [($places[$b] ?? 0), $a] <=> [($places[$a] ?? 0), $b]);
            $j = null;
            foreach ($semaines as $l) {
                $j = sfAbMoisChoisir(array_values(array_filter($ouverts, static fn ($d) => sfLundi($d) === $l)), $pris, $places);
                if ($j !== null) { break; }
            }
            if ($j === null) { break; }
            $poser($j, 'produit', $nom($id), ['produit' => $id]);
        }
    }
    foreach ($promos as $pid => $x) {
        if (empty($parPromo[$pid]) && !in_array($pid, array_map(static fn ($p) => (int) ($p['p']['promotion'] ?? 0), $plan), true)) {
            $notes[] = 'La promotion « ' . $promoNom($x['x']) . ' » ne vaut que ' . socPromoCreneauTexte($x['x'], 'fr') . ' : aucun de ces jours n’est libre ce mois-ci.';
        } elseif (!empty($x['x']['creneaux'])) {
            $notes[] = '« ' . $promoNom($x['x']) . ' » ne vaut que ' . socPromoCreneauTexte($x['x'], 'fr') . ' : ses posts ne tombent que ces jours-là.';
        }
    }
    $libres = array_sum(array_map(static fn ($v) => max(0, $v), $places)) + count($plan);
    if (count($plan) < $total) {
        $notes[] = $libres < $total ? 'Le quota du réseau laisse ' . $libres . ' place' . ($libres > 1 ? 's' : '') . ' ce mois-ci : ' . count($plan) . ' post' . (count($plan) > 1 ? 's' : '') . ' sur ' . $total . ' demandés.'
            : (!$produits && !$promos ? 'Choisissez des produits ou des promotions pour remplir le mois.' : count($plan) . ' post' . (count($plan) > 1 ? 's' : '') . ' sur ' . $total . ' : il n’y a pas assez de jours libres pour vos choix.');
    }
    usort($plan, static fn ($a, $b) => strcmp($a['jour'], $b['jour']));

    // Les propositions : relues et dessinées comme les posts prêts. Les fonds et les mises en page tournent.
    $tpls = sfAbModeles();
    $mpromo = sfAbModelePromo();
    $msans = sfAbModeleSans();
    $fonds = array_keys(SOC_VA_FONDS);
    $mises = array_values(array_filter(array_keys(SOC_VA_MISES), static fn ($m) => $m !== 'gamme' && !(!$brief['prix'] && $m === 'prix')));
    $out = [];
    foreach ($plan as $i => $x) {
        $p = $x['p'] + ['sansPrix' => !$brief['prix']];
        if (!isset($p['modele'])) {
            $m = isset($p['promotion']) ? $mpromo : $msans;
            if ($m === null) { $notes[] = 'Le réseau n’ouvre aucun modèle pour ' . ($x['genre'] === 'produit' ? 'un produit' : 'une promotion') . ' : le ' . sfDate($x['jour']) . ' reste vide.'; continue; }
            $p['modele'] = (string) $m['id'];
            $p['fond'] = $fonds[$i % count($fonds)];
            $p['mise'] = $mises[$i % max(1, count($mises))] ?? 'vitrine';
        }
        if (!isset($tpls[$p['modele']])) { $notes[] = 'Le modèle de l’événement est fermé par le réseau : l’événement n’est pas proposé.'; continue; }
        $n = $apercu ? sfAbPrete($shop, $p, $x['jour'], $tpls) : sfAbMoisSansDessin($shop, $p, $x['jour'], $tpls);
        if ($n === null) { continue; }
        $out[] = ['jour' => $x['jour'], 'genre' => $x['genre'], 'libelle' => $x['libelle'], 'cle' => sfAbCle($n)] + $n;
    }

    $structure = ['evenement' => 0, 'rdv' => 0, 'promotion' => 0, 'produit' => 0];
    foreach ($out as $x) { $structure[$x['genre']]++; }
    $semainesOut = [];
    foreach (array_keys($cal['places']) as $l) {
        $semainesOut[] = ['lundi' => $l, 'quota' => $cal['quota'], 'places' => $cal['places'][$l], 'posts' => count(array_filter($out, static fn ($x) => sfLundi($x['jour']) === $l))];
    }
    return ['debut' => $cal['debut'], 'fin' => $cal['fin'], 'calendrier' => $cal['jours'], 'semaines' => $semainesOut, 'max' => SF_AB_MOIS_MAX, 'demande' => $total,
        'places' => array_sum($cal['places']), 'propositions' => $out, 'structure' => $structure + ['total' => count($out)], 'notes' => array_values(array_unique($notes)),
        'produits' => array_map(static fn ($id) => ['id' => $id, 'nom' => $nom($id)], $produits)];
}

/**
 * Les promotions du réseau de chaque produit du catalogue, lues UNE fois dans TF Buddy (comme sfAbProduits) : une fonction
 * id du produit → ses promotions en cours. `$lire` faux : aucune lecture.
 */
function sfAbMoisPromos(string $shop, array $cat, bool $lire): Closure
{
    $uniques = [];
    if ($lire) {
        try { $toutes = socPromotions(); }
        catch (Throwable $e) { error_log('agentmois : promotions — ' . $e->getMessage()); $toutes = []; }
        $vues = [];
        foreach ($toutes as $x) {
            if (socPromoMuette($x) || isset($vues[$k = socPromoCle($x)])) { continue; }
            $vues[$k] = true; $uniques[] = $x;
        }
    }
    $auj = date('Y-m-d');
    $memo = [];
    return static function (string $id) use ($shop, $cat, $uniques, $auj, &$memo): array {
        if (!$uniques || !isset($cat[$id])) { return []; }
        return $memo[$id] ??= array_values(array_filter(sfPromotionsDe($shop, $cat[$id], $uniques), static fn ($x) => empty($x['au']) || (string) $x['au'] >= $auj));
    };
}

/** Une proposition relue sans son visuel (la structure du mois, pendant que le brief se remplit). */
function sfAbMoisSansDessin(string $shop, array $p, string $jour, array $tpls): ?array
{
    [$e, $errPromo] = sfAbRelire($shop, $p, $jour);
    $n = sfCmNormaliser($shop, [$e], [$jour], null, true)[0] ?? null;
    if ($n === null) { return null; }
    if ($errPromo !== null) { $n['erreurs'][] = $errPromo; }
    $n['canaux'] = sfAbCanaux($tpls[$n['modele']]);
    $n['image'] = null;
    return $n;
}
