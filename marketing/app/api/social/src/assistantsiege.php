<?php
declare(strict_types=1);

/**
 * Le community manager de Troop dans « Créer un post » du siège (17/12/2026, maquette
 * docs/maquettes/trooper-siege-tous-magasins ; Sam : « adapter les agents comme dans les franchisés au niveau du layout »,
 * « pour que la structure soit la même sauf que je puisse directement faire les posts dans les langues demandées pour
 * tous les magasins », puis ses choix : Marketing › Créer un post, un post sur chaque Page de magasin).
 *
 * Le même agent que chez le franchisé (src/assistant.php : Troop de serveur à serveur, `TroopCm`, ses propositions relues
 * par `sfCmNormaliser`), pour la « boutique » `siege` chez Troop (son humeur, sa phrase, son budget du mois à lui). Ce qui
 * change :
 *   - les MAGASINS : tous ceux du réseau par défaut, chacun avec la langue de sa Page ; Troop choisit dans le catalogue
 *     commun aux magasins choisis ;
 *   - le CALENDRIER est celui du siège : ni quota, ni délai, ni validation du réseau (comme `/integration/posts` de Troop,
 *     src/troop.php) ; aujourd'hui seul est fermé ;
 *   - chaque post devient, à la programmation, un post de modèle sur les Pages des magasins (`socTroopDepuisModele`) : le
 *     texte du modèle dans la langue de chaque Page, un visuel par prix et par langue ; programmé au jour et à l'heure
 *     (`socTroopProgrammer`). L'aperçu d'un magasin est le même chemin, à l'essai (rien n'est créé).
 *   - le VISUEL passe par le studio du siège (17/12/2026, maquette docs/maquettes/trooper-siege-studio ; Sam : « le niveau
 *     visuel est 10 fois plus bas que celui du community manager du shop », « fais le passer par le studio », « pour avoir
 *     une voie unique à développer ») : le serveur rend les réglages de chaque magasin (`socVisReglages`), l'écran les
 *     dessine avec `StudioVisuel` (celui de « Moi-même ») et envoie à la programmation l'image de chaque magasin.
 *
 *   GET  /siege/assistant                  humeur, portrait, phrase, budget, les magasins (langues, Page), le calendrier
 *   POST /siege/assistant/propositions     {genre: proposer, jours, idee, magasins} | {genre: message, message, propositions,
 *                                          magasins} | {genre: autre, jour, propositions, magasins} → sa phrase, ses
 *                                          propositions, et pour chacune les magasins qui peuvent la publier
 *   POST /siege/assistant/apercu           {proposition, magasins} → le post de chaque magasin : son texte, les réglages de
 *                                          son visuel pour le studio (ou l'image d'un modèle figé)
 *   POST /siege/assistant/posts            {propositions: [{…, magasins, visuels: [{magasins, image}]}], reseaux: {fb, ig}}
 *                                          → un post par proposition, programmé, avec l'image du studio de chaque magasin
 *
 * Instagram (17/12/2026, Sam : « ajouter Instagram aux posts du siège », maquette docs/maquettes/trooper-siege-instagram) :
 * le post Instagram d'un magasin part sur le compte relié à sa Page, avec son visuel et son texte ; un magasin sans compte
 * reste en Facebook. En Instagram unique (un seul compte, celui de la marque), pas d'Instagram ici : un post par magasin,
 * à son prix et dans sa langue, n'a pas sa place sur le compte du réseau.
 *   POST /siege/assistant/voix | /ecoute   comme chez le franchisé
 */

const SOC_CMS_BOUTIQUE = 'siege';

function socCmSiegeRoute(string $method, string $path): ?array
{
    if ($path !== '/siege/assistant' && !str_starts_with($path, '/siege/assistant/')) { return null; }
    if ($method === 'GET' && $path === '/siege/assistant') { return [200, socCmSiegeEtat()]; }
    if ($method === 'POST' && $path === '/siege/assistant/propositions') { return [200, socCmSiegeProposer(body())]; }
    if ($method === 'POST' && $path === '/siege/assistant/apercu') { return [200, socCmSiegeApercu(body())]; }
    if ($method === 'POST' && $path === '/siege/assistant/posts') { return [201, socCmSiegeProgrammer(body())]; }
    if ($method === 'POST' && $path === '/siege/assistant/voix') {
        $d = TroopCm::exiger(TroopCm::appeler(['op' => 'voix'] + socCmSiegeQui(false), 60));
        return [200, ['audio' => (string) ($d['audio'] ?? '')]];
    }
    if ($method === 'POST' && $path === '/siege/assistant/ecoute') {
        $b = body();
        $audio = (string) ($b['audio'] ?? '');
        if ($audio === '' || strlen($audio) > SF_CM_AUDIO_MAX * 4 / 3 + 8) { throw new HttpError(422, 'Enregistrement vide ou trop long.'); }
        $type = preg_match('#^audio/[\w.+-]{1,30}(;[\w=.\-]{1,40})?$#', (string) ($b['type'] ?? '')) ? (string) $b['type'] : 'audio/webm';
        $d = TroopCm::exiger(TroopCm::appeler(['op' => 'ecoute', 'audio' => $audio, 'type' => $type] + socCmSiegeQui(false), 60));
        return [200, ['texte' => mb_substr(trim((string) ($d['texte'] ?? '')), 0, 800)]];
    }
    throw new HttpError(404, 'route inconnue');
}

/** Qui demande, pour Troop : le client, la « boutique » du siège (tous les magasins) et sa semaine. */
function socCmSiegeQui(bool $semaine = true): array
{
    $marque = trim((string) (socBrand()['name'] ?? '')) ?: 'L’Atelier By';
    $out = ['client' => (string) (socSetting('troop_client') ?: 'atelier-by'),
        'boutique' => ['id' => SOC_CMS_BOUTIQUE, 'nom' => $marque . ' — tous les magasins', 'ville' => '']];
    if ($semaine) { $out['semaine'] = socCmSiegeSemaine(); }
    return $out;
}

/** Les posts du siège (tout ce qui n'est pas fait par un franchisé), vus du calendrier : ni brouillon, ni dark post, ni refusé. */
function socCmSiegePosts(): array
{
    return array_values(array_filter(socItems('posts'), static fn ($p) => ($p['origin'] ?? '') !== 'franchise' && empty($p['dark']) && empty($p['refus'])
        && in_array((string) ($p['status'] ?? ''), ['Programmé', 'Publié'], true)));
}

/** Sa semaine : les posts du siège publiés sur 7 jours, ceux programmés cette semaine (pas de quota au siège). */
function socCmSiegeSemaine(): array
{
    $depuis = date('Y-m-d', strtotime('-7 days'));
    $lundi = sfLundi(date('Y-m-d'));
    $dimanche = date('Y-m-d', strtotime($lundi . ' +6 days'));
    $publies = 0; $programmes = 0;
    foreach (socCmSiegePosts() as $p) {
        $j = (string) ($p['date'] ?? '');
        if (($p['status'] ?? '') === 'Publié' && $j >= $depuis) { $publies++; }
        if (($p['status'] ?? '') === 'Programmé' && $j >= $lundi && $j <= $dimanche) { $programmes++; }
    }
    return ['quota' => 0, 'posts' => $publies, 'programmes' => $programmes];
}

/**
 * Les magasins du réseau, tels que l'écran les montre : nom court, langues de la Page, Page Facebook reliée ou non,
 * compte Instagram relié ou non (jamais en Instagram unique : le compte est alors celui du réseau).
 */
function socCmSiegeMagasins(): array
{
    $unique = socIgUnique();
    return array_map(static fn ($s) => ['id' => (string) $s['id'], 'nom' => socNomDePage((string) $s['name']),
        'langues' => array_values(array_map('strval', (array) (($s['langs'] ?? null) ?: ['fr']))), 'langue' => sfLangue($s),
        'facebook' => (string) ($s['ids']['page_id'] ?? '') !== '',
        'instagram' => !$unique && (string) ($s['ids']['instagram_user_id'] ?? '') !== ''], socReseau());
}

/** Les réseaux demandés : Facebook et/ou Instagram (sans rien dit : Facebook seul, comme avant le 17/12/2026). */
function socCmSiegeReseaux(mixed $v): array
{
    $r = is_array($v) ? ['fb' => !empty($v['fb']), 'ig' => !empty($v['ig'])] : ['fb' => true, 'ig' => false];
    if ($r['ig'] && socIgUnique()) {
        if (!$r['fb']) { throw new HttpError(422, 'Instagram : un seul compte pour le réseau, ces posts n’y partent pas. Coche Facebook, ou fais le post dans « Moi-même ».'); }
        $r['ig'] = false;
    }
    if (!$r['fb'] && !$r['ig']) { throw new HttpError(422, 'Choisis au moins un réseau.'); }
    return $r;
}

/** Les canaux de chaque magasin pour ces réseaux ; un magasin sans aucun canal n'est pas gardé. */
function socCmSiegeCanaux(array $ids, array $reseaux): array
{
    $mags = array_column(socCmSiegeMagasins(), null, 'id');
    $ch = [];
    foreach ($ids as $id) {
        $c = ['fb' => $reseaux['fb'], 'ig' => $reseaux['ig'] && !empty($mags[$id]['instagram'])];
        if ($c['fb'] || $c['ig']) { $ch[$id] = $c; }
    }
    return $ch;
}

/** Le calendrier du siège : trois semaines, aujourd'hui fermé, ce qui est déjà prévu chaque jour. */
function socCmSiegeCalendrier(): array
{
    $prevus = [];
    foreach (socCmSiegePosts() as $p) { $j = (string) ($p['date'] ?? ''); $prevus[$j] = ($prevus[$j] ?? 0) + 1; }
    $jours = [];
    for ($i = 0; $i <= SF_CM_JOURS; $i++) {
        $d = date('Y-m-d', strtotime('+' . $i . ' days'));
        $jours[] = ['jour' => $d, 'ouvert' => $i > 0, 'raison' => $i > 0 ? null : 'aujourd’hui', 'prevus' => $prevus[$d] ?? 0];
    }
    return ['jours' => $jours];
}

function socCmSiegeEtat(): array
{
    $base = ['calendrier' => socCmSiegeCalendrier(), 'magasins' => socCmSiegeMagasins(), 'postsMax' => SF_CM_POSTS_MAX, 'instagramUnique' => socIgUnique()];
    try {
        $d = TroopCm::exiger(TroopCm::appeler(['op' => 'etat'] + socCmSiegeQui(), 30));
    } catch (HttpError $e) {
        return ['disponible' => false, 'erreur' => $e->getMessage()] + $base;
    }
    return ['disponible' => true] + sfCmTroop($d) + ['voix' => !empty($d['voix'])] + $base;
}

/** Les magasins demandés : du réseau, sans doublon, au moins un. */
function socCmSiegeChoisis(mixed $v): array
{
    $reseau = [];
    foreach (socReseau() as $s) { $reseau[(string) $s['id']] = $s; }
    // Des identifiants, ou les magasins d'une proposition tels que cette API les rend ({id, ok…}).
    $ids = array_values(array_unique(array_map('strval', array_filter(array_map(static fn ($x) => is_array($x) ? ($x['id'] ?? null) : $x, (array) $v), 'is_scalar'))));
    $ids = array_values(array_filter($ids, static fn ($id) => isset($reseau[$id])));
    if (!$ids) { throw new HttpError(422, 'Choisis au moins un magasin.'); }
    return $ids;
}

/** Les jours demandés : dans les trois semaines du siège, aujourd'hui exclu, neuf au plus. */
function socCmSiegeJours(array $jours): array
{
    $jours = array_values(array_unique(array_filter(array_map('strval', $jours), static fn ($j) => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $j))));
    sort($jours);
    if (!$jours) { throw new HttpError(422, 'Choisis au moins un jour dans le calendrier.'); }
    if (count($jours) > SF_CM_POSTS_MAX) { throw new HttpError(422, SF_CM_POSTS_MAX . ' posts au plus.'); }
    $ouverts = array_column(array_filter(socCmSiegeCalendrier()['jours'], static fn ($j) => $j['ouvert']), 'jour');
    foreach ($jours as $j) {
        if (!in_array($j, $ouverts, true)) { throw new HttpError(422, 'Le ' . sfDate($j) . ' n’est pas ouvert : de demain à trois semaines.'); }
    }
    return $jours;
}

/**
 * Le magasin de référence (le premier choisi) et le catalogue commun aux magasins choisis : Troop ne propose qu'un produit
 * que chacun vend (au prix de chacun). Aucun produit commun : le catalogue du premier, les autres magasins sont écartés
 * de la proposition qui le prend (`magasins` de chaque proposition).
 */
function socCmSiegeCatalogue(array $ids): array
{
    $communs = null;
    foreach ($ids as $id) {
        $l = array_map(static fn ($p) => (string) $p['id'], sfCatalogue($id));
        $communs = $communs === null ? $l : array_values(array_intersect($communs, $l));
    }
    return $communs ?? [];
}

/** Ce que Troop lit : le contexte du franchisé, pris au premier magasin, son catalogue réduit aux produits communs. */
function socCmSiegeContexte(array $ids): array
{
    $c = sfCmContexte($ids[0]);
    $communs = socCmSiegeCatalogue($ids);
    if ($communs) { $c['catalogue'] = array_values(array_filter($c['catalogue'], static fn ($p) => in_array((string) $p['id'], $communs, true))); }
    $c['regles']['quotaSemaine'] = 0;
    $c['regles']['delaiMinHeures'] = 0;
    $c['prevus'] = array_map(static fn ($p) => ['jour' => (string) ($p['date'] ?? ''), 'heure' => (string) ($p['time'] ?? ''), 'qui' => 'siège',
        'titre' => mb_substr((string) ($p['title'] ?? ''), 0, 100)], array_values(array_filter(socCmSiegePosts(),
            static fn ($p) => (string) ($p['date'] ?? '') >= date('Y-m-d') && (string) ($p['date'] ?? '') <= date('Y-m-d', strtotime('+' . (SF_CM_JOURS + 1) . ' days')))));
    $c['recents'] = [];
    return $c;
}

/** L'heure d'un post du siège : celle que Troop a voulue, entre 06:00 et 22:00 ; 11:00 sinon. */
function socCmSiegeHeure(string $voulue): string
{
    return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $voulue) && $voulue >= '06:00' && $voulue <= '22:00' ? $voulue : '11:00';
}

/** Pour une proposition, les magasins choisis qui peuvent la publier (Page reliée, produit à leur catalogue), et pourquoi pas. */
function socCmSiegeMagasinsDe(array $prop, array $ids): array
{
    $reseau = [];
    foreach (socReseau() as $s) { $reseau[(string) $s['id']] = $s; }
    $out = [];
    foreach ($ids as $id) {
        $s = $reseau[$id] ?? null;
        if ($s === null) { continue; }
        $raison = null;
        if ((string) ($s['ids']['page_id'] ?? '') === '') { $raison = 'pas de Page Facebook reliée'; }
        elseif (!empty($prop['produit']) && socTroopProduit($id, (string) $prop['produit']) === null) { $raison = 'produit absent de son catalogue'; }
        $out[] = ['id' => $id, 'nom' => socNomDePage((string) $s['name']), 'langue' => sfLangue($s), 'ok' => $raison === null, 'raison' => $raison];
    }
    return $out;
}

function socCmSiegeProposer(array $b): array
{
    $ids = socCmSiegeChoisis($b['magasins'] ?? []);
    $genre = (string) ($b['genre'] ?? 'proposer');
    if (!in_array($genre, ['proposer', 'message', 'autre'], true)) { throw new HttpError(422, 'genre : proposer, message ou autre'); }
    $actuelles = array_values(array_filter((array) ($b['propositions'] ?? []), 'is_array'));
    $demande = ['genre' => $genre];
    if ($genre === 'proposer') {
        $jours = socCmSiegeJours((array) ($b['jours'] ?? []));
        $idee = mb_substr(trim((string) ($b['idee'] ?? '')), 0, 500);
        $n = count($ids);
        $idee = trim($idee . ($idee !== '' ? ' — ' : '') . 'Posts du siège pour ' . $n . ' magasin' . ($n > 1 ? 's' : '') . ' à la fois, chacun dans la langue de sa Page : un produit que tous vendent.');
        $demande += ['jours' => $jours, 'idee' => $idee, 'nouvelle' => true];
    } else {
        $jours = array_values(array_unique(array_map(static fn ($p) => (string) ($p['jour'] ?? ''), $actuelles)));
        if (!$actuelles) { throw new HttpError(422, 'Aucune proposition à refaire.'); }
        $demande['propositions'] = array_map('sfCmVersTroop', array_slice($actuelles, 0, SF_CM_POSTS_MAX));
        if ($genre === 'message') {
            $m = mb_substr(trim((string) ($b['message'] ?? '')), 0, 800);
            if ($m === '') { throw new HttpError(422, 'Écris-lui quelque chose.'); }
            $demande['message'] = $m;
        } else {
            $j = (string) ($b['jour'] ?? '');
            if (!in_array($j, $jours, true)) { throw new HttpError(422, 'Ce jour n’a pas de proposition.'); }
            $demande['jour'] = $j;
            $jours = [$j];
        }
    }
    $d = TroopCm::exiger(TroopCm::appeler(['op' => 'proposer', 'demande' => $demande, 'contexte' => socCmSiegeContexte($ids)] + socCmSiegeQui()));
    $brutes = array_values(array_filter((array) ($d['propositions'] ?? []), 'is_array'));
    $heures = [];
    foreach ($brutes as $p) { $heures[(string) ($p['jour'] ?? '')] ??= (string) ($p['heure'] ?? ''); }
    $props = [];
    foreach (sfCmNormaliser($ids[0], $brutes, $jours) as $p) {
        // Le calendrier du siège : ni délai ni plage du réseau, l'heure voulue par Troop.
        $p['heure'] = socCmSiegeHeure($heures[$p['jour']] ?? '');
        $p['magasins'] = socCmSiegeMagasinsDe($p, $ids);
        $props[] = $p;
    }
    return sfCmTroop($d) + ['propositions' => $props];
}

/** Le corps de `socTroopDepuisModele` pour une proposition : seulement les champs que son modèle ouvre. */
function socCmSiegeCorps(array $p, array $pages): array
{
    $id = (string) ($p['modele'] ?? '');
    $tpl = null;
    foreach (sfCmModeles() as $m) { if ((string) $m['id'] === $id) { $tpl = $m; break; } }
    if ($tpl === null) { throw new HttpError(422, 'Ce modèle n’est plus ouvert : demande une autre idée.'); }
    $ouverts = socTroopChampsModele($tpl);
    $b = ['modele' => $id, 'pages' => $pages];
    $champs = ['produit' => $p['produit'] ?? null, 'remise' => $p['remise'] ?? null, 'offre' => $p['offre'] ?? null, 'prixPromo' => $p['prixPromo'] ?? null,
        'du' => $p['du'] ?? null, 'au' => $p['au'] ?? null, 'phrase' => $p['phrase'] ?? null];
    foreach ($champs as $k => $v) {
        if ($v !== null && $v !== '' && in_array($k, $ouverts, true)) { $b[$k] = is_scalar($v) ? $v : ''; }
    }
    return $b;
}

/**
 * Le post de chaque magasin pour une proposition, tel que sa Page le publiera : son texte, et les réglages de son visuel
 * que le studio de l'écran dessine (un modèle figé rend son image). Rien n'est créé. Seuls les magasins qui peuvent la
 * publier sont lus.
 */
function socCmSiegeApercu(array $b): array
{
    $p = is_array($b['proposition'] ?? null) ? $b['proposition'] : throw new HttpError(422, 'proposition attendue');
    $ids = socCmSiegeChoisis($b['magasins'] ?? []);
    $ok = array_column(array_filter(socCmSiegeMagasinsDe($p, $ids), static fn ($m) => $m['ok']), 'id');
    if (!$ok) { throw new HttpError(422, 'Aucun des magasins choisis ne peut publier ce post.'); }
    [, $r] = socTroopDepuisModele(socCmSiegeCorps($p, $ok) + ['essai' => true], []);
    $pages = [];
    foreach ((array) $r['pages'] as $page) {
        $pages[] = ['magasin' => (string) $page['id'], 'message' => (string) $page['message'], 'langues' => $page['langues'],
            'reglages' => $page['reglages'] ?? null, 'image' => (string) $page['image']];
    }
    return ['titre' => (string) ($r['titre'] ?? ''), 'pages' => $pages];
}

/** Les images du studio d'une proposition, `[{magasins, image}]` → [magasin => image] (relues par `socTroopImageStudio`). */
function socCmSiegeVisuels(mixed $v): array
{
    $out = [];
    foreach (is_array($v) ? $v : [] as $g) {
        if (!is_array($g) || !is_string($g['image'] ?? null)) { continue; }
        foreach ((array) ($g['magasins'] ?? []) as $id) {
            if (is_scalar($id)) { $out[(string) $id] = $g['image']; }
        }
    }
    return $out;
}

/**
 * Programmer : chaque proposition devient un post de modèle sur les Pages des magasins qui peuvent la publier (relus ici),
 * puis est programmée à son jour et à son heure. Un post qui échoue est dit, les autres partent.
 */
function socCmSiegeProgrammer(array $b): array
{
    $props = array_values(array_filter((array) ($b['propositions'] ?? []), 'is_array'));
    if (!$props) { throw new HttpError(422, 'Aucun post à programmer.'); }
    if (count($props) > SF_CM_POSTS_MAX) { throw new HttpError(422, SF_CM_POSTS_MAX . ' posts au plus.'); }
    $reseaux = socCmSiegeReseaux($b['reseaux'] ?? null);
    $posts = []; $publications = 0;
    foreach ($props as $p) {
        $jour = (string) ($p['jour'] ?? '');
        $heure = socCmSiegeHeure((string) ($p['heure'] ?? ''));
        try {
            socCmSiegeJours([$jour]);
            $ids = socCmSiegeChoisis($p['magasins'] ?? []);
            $ok = array_column(array_filter(socCmSiegeMagasinsDe($p, $ids), static fn ($m) => $m['ok']), 'id');
            if (!$ok) { throw new HttpError(422, 'Aucun des magasins choisis ne peut publier ce post.'); }
            $ch = socCmSiegeCanaux($ok, $reseaux);
            if (!$ch) { throw new HttpError(422, 'Aucun des magasins choisis n’a de compte Instagram relié.'); }
            $ok = array_map('strval', array_keys($ch));
            [, $cree] = socTroopDepuisModele(socCmSiegeCorps($p, $ok), socCmSiegeVisuels($p['visuels'] ?? null));
            $id = (string) $cree['post']['id'];
            // Le brouillon de Troop est en Facebook seul : il prend les canaux de chaque magasin avant d'être programmé.
            $brouillon = socTroopPost($id);
            $brouillon['ch'] = $ch;
            $brouillon['fb'] = (bool) array_filter(array_column($ch, 'fb'));
            $brouillon['ig'] = (bool) array_filter(array_column($ch, 'ig'));
            $r = socStateSave(['changes' => ['posts' => ['upsert' => [$brouillon]]]]);
            if ($r['errors']) { throw new HttpError(422, (string) $r['errors'][0]['error']); }
            $etat = socTroopProgrammer($id, ['date' => $jour, 'heure' => $heure]);
            $canaux = array_sum(array_map(static fn ($c) => (int) $c['fb'] + (int) $c['ig'], $ch));
            $posts[] = ['jour' => $jour, 'heure' => $heure, 'id' => $id, 'titre' => (string) $etat['post']['titre'], 'statut' => (string) $etat['post']['statut'],
                'magasins' => $ok, 'publications' => $canaux, 'erreur' => null];
            $publications += $canaux;
        } catch (HttpError $e) {
            $posts[] = ['jour' => $jour, 'heure' => $heure, 'id' => null, 'titre' => '', 'statut' => '', 'magasins' => [], 'publications' => 0, 'erreur' => $e->getMessage()];
        }
    }
    $n = count(array_filter($posts, static fn ($x) => $x['id'] !== null));
    if ($n > 0) { socLog(socUser(), 'Créer un post', "Trooper : $n post" . ($n > 1 ? 's' : '') . " programmé" . ($n > 1 ? 's' : '') . ", $publications publication" . ($publications > 1 ? 's' : '')); }
    return ['posts' => $posts, 'programmes' => $n, 'publications' => $publications];
}
