<?php
declare(strict_types=1);

/**
 * Reprendre ou copier une campagne qui existe déjà chez Meta (01/01/2027, demande de Sam ; maquette validée
 * marketing/app/docs/maquettes/assistant-campagnes-pub/, spec
 * docs/superpowers/specs/2027-01-01-campagnes-pub-agent-cm-design.md).
 *
 * Deux chemins, pour les campagnes faites hors du module — celles du Gestionnaire de publicités, d'une agence, ou
 * d'avant le module (src/metacampagnes.php, identifiant `meta-{campaign_id}`) :
 *
 *  - REPRENDRE (socCampagneReprise) : on relit la campagne chez Meta et on en fabrique un `spec` d'assistant, que
 *    « Repartir d'une pub existante » accepte. La pub repasse alors par socAdCreate, donc par tous les contrôles
 *    du module, la répartition du budget par boutique et le Retour sur campagne.
 *  - COPIER (socCampagneCopier) : la duplication native de Meta (`POST /{campaign_id}/copies`, copie profonde),
 *    fidèle au détail près et EN PAUSE. La copie revient comme une campagne importée : hors des contrôles du
 *    module. C'est le secours quand la structure de l'agence ne se transpose pas.
 *
 * Ce qui est lu, et ce qui ne l'est pas. L'import (metacampagnes.php) ne demande à Meta que
 * `targeting{geo_locations}` : il lui faut la zone, rien de plus. Ici on demande le ciblage ENTIER, donc l'âge, le
 * genre, les centres d'intérêt, les langues et les plateformes se reprennent vraiment. Ce qui ne se transpose pas
 * est nommé dans `manque` et redemandé à l'écran — jamais deviné, jamais rempli au hasard (règle du dépôt).
 */

/** Les champs du ciblage que le module sait reprendre ; le reste part dans `manque`. */
const SOC_REPRISE_TARGETING = ['age_min', 'age_max', 'genders', 'interests', 'flexible_spec', 'locales',
    'geo_locations', 'publisher_platforms', 'targeting_automation', 'custom_audiences', 'excluded_custom_audiences'];

/** Genre Meta (`targeting.genders`) → le mot de l'assistant. */
function socRepriseGenre(mixed $g): string
{
    $g = array_map('intval', (array) $g);
    if ($g === [1]) { return 'men'; }
    if ($g === [2]) { return 'women'; }
    return 'all';
}

/** Les centres d'intérêt d'un ciblage, par leur nom — Meta les rend avec leur nom, pas seulement leur id. */
function socRepriseInterets(array $t): array
{
    $noms = [];
    foreach ((array) ($t['interests'] ?? []) as $i) { if (($n = (string) ($i['name'] ?? '')) !== '') { $noms[$n] = true; } }
    foreach ((array) ($t['flexible_spec'] ?? []) as $bloc) {
        foreach ((array) ($bloc['interests'] ?? []) as $i) { if (($n = (string) ($i['name'] ?? '')) !== '') { $noms[$n] = true; } }
    }
    return array_keys($noms);
}

/** Les langues d'un ciblage (`targeting.locales`) → 'fr' | 'nl' | 'both' | 'shop' (aucune langue imposée). */
function socRepriseLangue(array $t): string
{
    $cles = array_map('intval', (array) ($t['locales'] ?? []));
    if (!$cles) { return 'shop'; }
    $fr = socLocale('fr'); $nl = socLocale('nl');
    $aFr = $fr !== null && in_array($fr, $cles, true);
    $aNl = $nl !== null && in_array($nl, $cles, true);
    if ($aFr && $aNl) { return 'both'; }
    if ($aNl) { return 'nl'; }
    if ($aFr) { return 'fr'; }
    return 'shop';
}

/** Le rayon (en km) autour de chaque boutique, s'il est donné ; une seule valeur → la même pour toutes. */
function socRepriseRayons(array $adsets, array $shops): array
{
    $vus = [];
    foreach ($adsets as $as) {
        foreach ((array) ($as['targeting']['geo_locations']['custom_locations'] ?? []) as $l) {
            if (isset($l['radius'])) { $vus[] = round((float) $l['radius'] * (($l['distance_unit'] ?? 'kilometer') === 'mile' ? 1.609 : 1), 1); }
        }
    }
    if (!$vus) { return []; }
    $uniques = array_values(array_unique($vus));
    $r = count($uniques) === 1 ? $uniques[0] : round(array_sum($vus) / count($vus), 1);
    $out = [];
    foreach ($shops as $sid) { $out[(string) $sid] = $r; }
    return $out;
}

/**
 * Relit une campagne importée chez Meta et en fabrique un `spec` d'assistant.
 * Rend ['spec' => […], 'lu' => [ce qui a été repris], 'manque' => [ce qu'il faut refaire], 'campagne' => […]].
 */
function socCampagneReprise(string $localId): array
{
    $pub = socItem('ads', $localId);
    if ($pub === null) { throw new HttpError(404, 'publicité inconnue'); }
    if (($pub['origin'] ?? '') !== 'meta' || ($cid = (string) ($pub['metaId'] ?? '')) === '') {
        throw new HttpError(422, 'cette publicité a été créée ici : « Repartir d’une pub existante » la reprend déjà.');
    }
    if (!Meta::configured()) { throw new HttpError(422, 'token Meta absent : à saisir dans Paramètres → API Meta → Clés d’accès Meta.'); }

    $c = Meta::call('GET', $cid, ['fields' => 'name,objective,daily_budget,lifetime_budget,spend_cap,start_time,stop_time,special_ad_categories,bid_strategy']);
    $adsets = socGraphTout($cid . '/adsets', ['fields' => 'id,name,daily_budget,lifetime_budget,start_time,end_time,promoted_object,targeting', 'limit' => 200], 400);
    $ads = socGraphTout($cid . '/ads', ['fields' => 'id,adset_id,name,creative{id,actor_id,effective_object_story_id,object_story_spec,thumbnail_url,image_url}', 'limit' => 200], 400);

    $lu = []; $manque = [];
    $shops = array_values(array_map('strval', (array) ($pub['shops'] ?? [])));
    $reseau = ($pub['scope'] ?? 'reseau') === 'reseau';

    // ── l'objectif et le budget
    $objectif = (string) ($c['objective'] ?? '');
    $quotidien = is_numeric($c['daily_budget'] ?? null) && (float) $c['daily_budget'] > 0;
    $montant = $quotidien ? socMontantMeta($c['daily_budget']) : socMontantMeta($c['lifetime_budget'] ?? null);
    $niveau = $montant > 0 ? 'campaign' : 'adset';
    if ($montant <= 0) {   // budget porté par les ensembles (ABO) : on fait la somme
        foreach ($adsets as $as) {
            if (is_numeric($as['daily_budget'] ?? null) && (float) $as['daily_budget'] > 0) { $montant += socMontantMeta($as['daily_budget']); $quotidien = true; }
            elseif (is_numeric($as['lifetime_budget'] ?? null) && (float) $as['lifetime_budget'] > 0) { $montant += socMontantMeta($as['lifetime_budget']); }
        }
    }
    if ($objectif !== '') { $lu[] = 'objectif'; } else { $manque[] = 'objectif : non rendu par Meta'; }
    if ($montant > 0) { $lu[] = 'budget'; } else { $manque[] = 'budget : aucun montant lisible sur la campagne ni sur ses ensembles'; }

    // ── le ciblage : le premier ensemble qui en porte un (le module en pose un par boutique et par langue)
    $t = [];
    foreach ($adsets as $as) { if (!empty($as['targeting'])) { $t = (array) $as['targeting']; break; } }
    $interets = socRepriseInterets($t);
    $rayons = socRepriseRayons($adsets, $shops);
    if ($t) {
        $lu[] = 'zone';
        if (isset($t['age_min']) || isset($t['age_max'])) { $lu[] = 'âge'; }
        if (isset($t['genders'])) { $lu[] = 'genre'; }
        if ($interets) { $lu[] = 'centres d’intérêt'; }
        if (!empty($t['locales'])) { $lu[] = 'langues'; }
        if (!empty($t['custom_audiences']) || !empty($t['excluded_custom_audiences'])) {
            $manque[] = 'publics enregistrés (audiences personnalisées) : ils appartiennent au compte de l’agence, à refaire à l’étape 3';
        }
        if ($inconnu = array_diff(array_keys($t), SOC_REPRISE_TARGETING)) {
            $manque[] = 'réglages de ciblage que le module ne gère pas : ' . implode(', ', array_slice($inconnu, 0, 6));
        }
    } else {
        $manque[] = 'ciblage : aucun ensemble n’en rend, à refaire à l’étape 3';
    }

    // ── la créa : un post existant se reprend tel quel ; un dark post est à refaire
    $story = ''; $creative = [];
    foreach ($ads as $ad) {
        $cr = (array) ($ad['creative'] ?? []);
        if (($s = (string) ($cr['effective_object_story_id'] ?? '')) !== '') { $story = $s; $creative = $cr; break; }
        if (!$creative) { $creative = $cr; }
    }
    $ld = (array) ($creative['object_story_spec']['link_data'] ?? []);
    $message = (string) ($ld['message'] ?? '');
    $titre = (string) ($ld['name'] ?? '');
    $lien = (string) ($ld['link'] ?? '');
    $cta = (string) ($ld['call_to_action']['type'] ?? '');
    if ($story !== '') { $lu[] = 'visuel (publication existante)'; }
    elseif ($creative) { $manque[] = 'visuel : c’est un dark post du compte de l’agence, à choisir à l’étape 4'; }
    else { $manque[] = 'visuel : aucune publicité lisible sur cette campagne'; }
    if ($message !== '' || $titre !== '') { $lu[] = 'textes'; }

    $jour = static fn (mixed $t): string => ($d = substr((string) ($t ?? ''), 0, 10)) >= '2000-01-01' ? $d : '';
    $demain = date('Y-m-d', strtotime('+1 day'));
    $debut = $jour($c['start_time'] ?? null);
    $fin = $jour($c['stop_time'] ?? null);
    $duree = $debut !== '' && $fin !== '' ? max(0, (int) ((strtotime($fin) - strtotime($debut)) / 86400)) : 13;

    $spec = [
        'name' => (string) ($c['name'] ?? $pub['name'] ?? '') . ' · reprise',
        'adName' => (string) ($c['name'] ?? $pub['name'] ?? '') . ' · reprise',
        'campaign' => '', 'account' => $reseau ? 'reseau' : 'boutique',
        'objective' => $objectif, 'special' => array_values((array) ($c['special_ad_categories'] ?? [])),
        'budgetLevel' => $niveau, 'bid' => (string) ($c['bid_strategy'] ?? ''), 'bidAmount' => 0,
        'spendCap' => socMontantMeta($c['spend_cap'] ?? null),
        'status' => 'PAUSED', 'adStatus' => 'PAUSED',      // choix de Sam (01/01/2027) : on crée en pause
        'goal' => '', 'dest' => '',
        'budgetType' => $quotidien ? 'daily' : 'lifetime', 'amount' => $montant,
        'start' => $demain, 'end' => date('Y-m-d', strtotime($demain . ' +' . $duree . ' day')),
        'shops' => $shops, 'radius' => $rayons,
        'ageMin' => (int) ($t['age_min'] ?? 18), 'ageMax' => (int) ($t['age_max'] ?? 65),
        'gender' => socRepriseGenre($t['genders'] ?? null),
        'interests' => $interets,
        'platforms' => array_values((array) ($t['publisher_platforms'] ?? [])),
        'advantage' => !empty($t['targeting_automation']['advantage_audience']),
        'dsaB' => '', 'dsaP' => '',
        'crea' => $story !== '' ? 'existing' : 'new', 'post' => null,
        'message' => $message, 'headline' => $titre, 'messageNl' => '', 'headlineNl' => '',
        'description' => (string) ($ld['description'] ?? ''),
        'lang' => socRepriseLangue($t),
        'link' => $lien, 'cta' => $cta, 'urlTags' => '', 'leadForm' => '',
        'pixel' => !empty($adsets[0]['promoted_object']['pixel_id']), 'variants' => [],
        'repartiDe' => (string) ($pub['name'] ?? ''),
    ];

    return ['spec' => $spec, 'lu' => array_values(array_unique($lu)), 'manque' => $manque,
        'campagne' => ['id' => $localId, 'metaId' => $cid, 'name' => (string) ($pub['name'] ?? ''),
            'account' => (string) ($pub['account'] ?? ''), 'devise' => (string) ($pub['devise'] ?? 'EUR'),
            'spent' => (float) ($pub['spent'] ?? 0), 'nAdsets' => count($adsets), 'nAds' => count($ads)]];
}

/**
 * Duplication native de Meta : `POST /{campaign_id}/copies`, copie profonde, EN PAUSE.
 * La copie est une campagne de plus sur le compte : elle reviendra par l'import, avec `origin = meta`.
 */
function socCampagneCopier(string $localId, string $nom = ''): array
{
    $pub = socItem('ads', $localId);
    if ($pub === null) { throw new HttpError(404, 'publicité inconnue'); }
    if (($pub['origin'] ?? '') !== 'meta' || ($cid = (string) ($pub['metaId'] ?? '')) === '') {
        throw new HttpError(422, 'seule une campagne récupérée de Meta se copie telle quelle ; les vôtres se reprennent dans l’assistant.');
    }
    if (!Meta::configured()) { throw new HttpError(422, 'token Meta absent : à saisir dans Paramètres → API Meta → Clés d’accès Meta.'); }

    $params = ['deep_copy' => 'true', 'status_option' => 'PAUSED'];
    if ($nom !== '') { $params['rename_options'] = json_encode(['rename_suffix' => ' · ' . $nom], JSON_UNESCAPED_UNICODE); }
    $r = Meta::call('POST', $cid . '/copies', $params);
    $nouveau = (string) ($r['copied_campaign_id'] ?? $r['id'] ?? '');
    if ($nouveau === '') { throw new HttpError(502, 'Meta n’a pas rendu l’identifiant de la copie.'); }

    socLog(socUser(), 'Publicité', 'Campagne « ' . ($pub['name'] ?? $cid) . ' » copiée chez Meta, en pause (' . $nouveau . ')');
    return ['metaId' => $nouveau, 'de' => $cid, 'statut' => 'PAUSED',
        'lien' => 'https://adsmanager.facebook.com/adsmanager/manage/campaigns?act='
            . substr((string) ($pub['account'] ?? ''), 4) . '&selected_campaign_ids=' . $nouveau];
}
