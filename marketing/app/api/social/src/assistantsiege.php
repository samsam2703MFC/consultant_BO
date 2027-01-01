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
 *   - L'ÉDITEUR est celui du dashboard du magasin (17/12/2026, Sam : « les deux éditeurs doivent être identiques et
 *     doivent être développés de la même manière », maquette docs/maquettes/editeur-unique) : chaque magasin est relu et
 *     dessiné par son moteur (src/agentboutique.php : sfAbPrete, sfAbVisuel, sfAbCorps) — mise en page, fond, prix ou
 *     non, promotion ou menu de TF Buddy, la phrase d'une sélection et ses produits ; à la programmation, UN post par
 *     magasin sur sa Page (sfPostCreer, `via: siege` : origine « siege », ni quota ni validation du réseau). La phrase
 *     d'une sélection : celle du réseau part dans la langue de chaque Page ; une phrase du siège, telle quelle, et en
 *     néerlandais celle qu'il écrit pour les Pages flamandes.
 *
 *   GET  /siege/assistant                  humeur, portrait, phrase, budget, les magasins (langues, Page), le calendrier
 *   POST /siege/assistant/propositions     {genre: proposer, jours, idee, magasins} | {genre: message, message, propositions,
 *                                          magasins} | {genre: autre, jour, propositions, magasins} → sa phrase, ses
 *                                          propositions, et pour chacune les magasins qui peuvent la publier
 *   POST /siege/assistant/apercu           {proposition, magasins, voir} → la proposition relue, le texte de chaque magasin
 *                                          (et s'il peut la publier), le visuel du magasin regardé, les options de la carte
 *   GET  /siege/assistant/produits?magasins=a,b  les produits que tous vendent, par catégorie (« Un produit », « Plusieurs »)
 *   GET  /siege/assistant/illustrations?produit=&magasin=  les illustrations du produit chez le magasin regardé
 *   POST /siege/assistant/posts            {propositions: [{…, magasins}], reseaux: {fb, ig}} → un post par magasin, programmé
 *
 * Des posts faits pour Instagram (17/12/2026, maquette docs/maquettes/siege-instagram-modeles, src/visuel_instagram.php) :
 * Facebook garde le visuel et le texte de la carte ; sur Instagram, chaque magasin reçoit son propre post — un des trois
 * modèles Instagram (`ig.modele` de la proposition : edito, carrousel, annonce ; sans choix, celui que Trooper conseille)
 * et son texte Instagram (`ig.textes[magasin]` s'il a été réécrit dans la carte, relu par les règles ; sinon celui des
 * règles). L'aperçu le rend pour le magasin regardé quand `instagram` est demandé.
 *
 * Instagram (17/12/2026, Sam : « ajouter Instagram aux posts du siège », maquette docs/maquettes/trooper-siege-instagram) :
 * le post Instagram d'un magasin part sur le compte relié à sa Page, avec son visuel et son texte ; un magasin sans compte
 * reste en Facebook. En Instagram unique (un seul compte, celui de la marque), pas d'Instagram ici : un post par magasin,
 * à son prix et dans sa langue, n'a pas sa place sur le compte du réseau.
 *   POST /siege/assistant/voix | /ecoute   comme chez le franchisé
 *
 * Mes animations (19/12/2026, src/anime.php : composer son animation) : les compositions enregistrées sous un nom, pour
 * tout le réseau (réglage `animations_reseau`), proposées sur la carte à côté des modèles, au siège et aux magasins.
 *   GET    /siege/assistant/animations       → {animations: [{id, nom, compo}], composer}
 *   POST   /siege/assistant/animations       {nom, compo: {texte, photo, prix, ambiance, duree}} → 201 {id, nom, compo, code}
 *   DELETE /siege/assistant/animations/{id}  → {id} ; les posts déjà programmés gardent leur animation rangée
 */

const SOC_CMS_BOUTIQUE = 'siege';

function socCmSiegeRoute(string $method, string $path): ?array
{
    if ($path !== '/siege/assistant' && !str_starts_with($path, '/siege/assistant/')) { return null; }
    if ($method === 'GET' && $path === '/siege/assistant') { return [200, socCmSiegeEtat()]; }
    if ($method === 'POST' && $path === '/siege/assistant/propositions') { return [200, socCmSiegeProposer(body())]; }
    if ($method === 'POST' && $path === '/siege/assistant/apercu') { return [200, socCmSiegeApercu(body())]; }
    if ($method === 'GET' && $path === '/siege/assistant/produits') { return [200, socCmSiegeProduits(socCmSiegeChoisis(explode(',', (string) ($_GET['magasins'] ?? ''))))]; }
    if ($method === 'POST' && $path === '/siege/assistant/posts') { return [201, socCmSiegeProgrammer(body())]; }
    // Les illustrations d'un produit chez le magasin regardé (17/12/2026, maquette editeur-unique-magasin) : la même liste
    // que chez le franchisé ; le choix part avec la proposition (`illus`) et chaque magasin le relit chez lui.
    if ($method === 'GET' && $path === '/siege/assistant/illustrations') {
        return [200, sfAbIllustrations(socCmSiegeChoisis([(string) ($_GET['magasin'] ?? '')])[0], (string) ($_GET['produit'] ?? ''))];
    }
    if ($path === '/siege/assistant/animations' || str_starts_with($path, '/siege/assistant/animations/')) { return socCmSiegeAnimations($method, $path); }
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

/**
 * La phrase d'une sélection dans la langue de chaque magasin. Le siège l'écrit en français : une phrase du réseau part,
 * dans chaque Page, dans la langue de la Page (la même phrase, par son numéro) ; une phrase à lui part telle quelle, et en
 * néerlandais celle qu'il a écrite pour les Pages flamandes (`phraseSelectionNl`). Sans phrase : la première du réseau.
 * Rend ['fr' => …, 'nl' => …, 'libre' => bool] ; 'nl' vaut '' pour une phrase libre pas encore écrite en néerlandais.
 */
function socCmSiegePhrase(array $p, string $jour): array
{
    $fr = sfCmPhrases('fr', $jour); $nl = sfCmPhrases('nl', $jour);
    $parId = static fn (array $l, string $id): ?array => array_values(array_filter($l, static fn ($x) => $x['id'] === $id))[0] ?? null;
    $t = is_string($p['phraseSelection'] ?? null) ? sfCmPhraseNette((string) $p['phraseSelection']) : '';
    if ($t === '') {
        $x = $fr[0] ?? null;
        return $x === null ? ['fr' => '', 'nl' => '', 'libre' => false] : ['fr' => $x['texte'], 'nl' => (string) ($parId($nl, $x['id'])['texte'] ?? $x['texte']), 'libre' => false];
    }
    foreach ($fr as $x) {
        if (sfCmPhraseCle($x['texte']) === sfCmPhraseCle($t)) { return ['fr' => $x['texte'], 'nl' => (string) ($parId($nl, $x['id'])['texte'] ?? $x['texte']), 'libre' => false]; }
    }
    $tNl = is_string($p['phraseSelectionNl'] ?? null) ? sfCmPhraseNette((string) $p['phraseSelectionNl']) : '';
    return ['fr' => $t, 'nl' => $tNl, 'libre' => true];
}

/**
 * Une proposition relue pour UN magasin par le moteur du dashboard (src/agentboutique.php : sfAbPrete) : sa promotion ou
 * son menu relus chez lui, son texte dans la langue de sa Page, à son prix ; dessinée seulement si `$dessiner`.
 * `$autres` : les autres produits de la sélection, tels que le premier magasin les a pris (les mêmes partout).
 */
function socCmSiegePrete(array $p, array $m, string $jour, array $phrase, ?array $autres, bool $dessiner): array
{
    $q = $p;
    if (($p['mise'] ?? null) === 'selection') {
        $q['phraseSelection'] = $m['langue'] === 'nl' ? $phrase['nl'] : $phrase['fr'];
        if ($autres !== null) { $q['autres'] = $autres; }
    }
    $n = sfAbPrete($m['id'], $q, $jour, sfAbModeles(), [], null, $dessiner);
    if ($n === null) { return ['ok' => false, 'raison' => 'ce modèle n’est plus ouvert par le réseau', 'n' => null]; }
    $err = $n['erreurs'];
    if (($n['mise'] ?? null) === 'selection') {
        if ($m['langue'] === 'nl' && $phrase['libre'] && $phrase['nl'] === '') { $err[] = 'Écris la phrase en néerlandais : sa Page publie en néerlandais.'; }
        if ($autres !== null && array_values((array) ($n['autres'] ?? [])) !== array_values($autres)) { $err[] = 'Un produit de la sélection manque à son catalogue.'; }
    }
    return ['ok' => $err === [], 'raison' => $err === [] ? null : (string) $err[0], 'n' => ['erreurs' => $err] + $n];
}

/** Les jour et heure d'une proposition du siège : un jour AAAA-MM-JJ (le calendrier se relit à la programmation). */
function socCmSiegeJour(array $p): string
{
    $j = (string) ($p['jour'] ?? '');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $j) || date('Y-m-d', (int) strtotime($j)) !== $j) { throw new HttpError(422, 'Jour invalide (AAAA-MM-JJ).'); }
    return $j;
}

/**
 * L'aperçu d'une proposition dans chaque magasin choisi (17/12/2026, maquette docs/maquettes/editeur-unique : la carte du
 * dashboard, « les deux éditeurs doivent être identiques »). Chaque magasin est relu par le moteur du dashboard ; seul
 * celui qu'on regarde (`voir`, sinon le premier qui peut publier) est dessiné. Rend la proposition telle que l'écran la
 * garde (relue chez le magasin regardé, la phrase du siège en français), le post de chaque magasin (son texte, s'il
 * peut publier et pourquoi pas), le visuel du magasin regardé, et ce que la carte propose : les phrases du réseau, les
 * promotions et les menus de TF Buddy du produit chez lui.
 */
function socCmSiegeApercu(array $b): array
{
    $p = is_array($b['proposition'] ?? null) ? $b['proposition'] : throw new HttpError(422, 'proposition attendue');
    $jour = socCmSiegeJour($p);
    $ids = socCmSiegeChoisis($b['magasins'] ?? ($p['magasins'] ?? []));
    $voir = (string) ($b['voir'] ?? ($b['magasin'] ?? ''));
    $phrase = socCmSiegePhrase($p, $jour);
    $mags = socCmSiegeMagasinsDe($p, $ids);
    // Le magasin regardé d'abord : il est dessiné, et la sélection qu'il prend est celle de tous.
    usort($mags, static fn ($a, $c) => ($c['id'] === $voir) <=> ($a['id'] === $voir));
    $pages = []; $vue = null; $autres = null;
    SocVaTrace::$svg = null; SocVaTrace::$textes = null;
    foreach ($mags as $m) {
        if (!$m['ok']) { $pages[$m['id']] = $m + ['texte' => '', 'titre' => '']; continue; }
        $r = socCmSiegePrete($p, $m, $jour, $phrase, $autres, $vue === null);
        if ($vue === null && $r['ok']) { $vue = ['magasin' => $m['id']] + $r['n']; }
        if ($r['n'] !== null && ($r['n']['mise'] ?? null) === 'selection' && $autres === null && $r['ok']) { $autres = array_values((array) ($r['n']['autres'] ?? [])); }
        $pages[$m['id']] = ['id' => $m['id'], 'nom' => $m['nom'], 'langue' => $m['langue'], 'ok' => $r['ok'], 'raison' => $r['raison'],
            'texte' => (string) ($r['n']['texte'] ?? ''), 'titre' => (string) ($r['n']['titre'] ?? '')];
    }
    // L'ordre des magasins tel qu'ils ont été choisis.
    $pages = array_values(array_filter(array_map(static fn ($id) => $pages[$id] ?? null, $ids)));
    if ($vue === null) {
        return ['proposition' => ['magasins' => array_map(static fn ($x) => array_intersect_key($x, array_flip(['id', 'nom', 'langue', 'ok', 'raison'])), $pages)] + $p,
            'voir' => null, 'image' => null, 'pages' => $pages, 'options' => socCmSiegeOptions(null, null, $jour)];
    }
    $n = $vue;
    // Ce que la carte reçoit du dessin du magasin regardé : à lire avant tout autre dessin (SocVaTrace).
    $carte = socCmCarteDuDessin($n);
    $langues = socCmSiegeLangues($p, $mags, $pages, $jour, $phrase, $autres, $n, $carte);
    $prop = array_diff_key($n, array_flip(['magasin', 'image', 'canaux', 'texte', 'titre', 'erreurs', 'phraseSelection', 'accrocheSelection', 'phraseLibre', 'jour', 'heure']))
        + ['jour' => $jour, 'heure' => socCmSiegeHeure((string) ($p['heure'] ?? '')),
            'phraseSelection' => ($n['mise'] ?? null) === 'selection' ? $phrase['fr'] : null,
            'phraseSelectionNl' => ($n['mise'] ?? null) === 'selection' && $phrase['libre'] ? $phrase['nl'] : null,
            'phraseLibre' => ($n['mise'] ?? null) === 'selection' && $phrase['libre'],
            // ce que les Pages flamandes reçoivent, pour le dire sous la case (jamais relu au retour)
            'phraseNl' => ($n['mise'] ?? null) === 'selection' ? $phrase['nl'] : null,
            'titre' => (string) ($n['titre'] ?? ''), 'erreurs' => [],
            'magasins' => array_map(static fn ($x) => array_intersect_key($x, array_flip(['id', 'nom', 'langue', 'ok', 'raison'])), $pages)];
    if (isset($p['modeleAvant'])) { $prop['modeleAvant'] = $p['modeleAvant']; }
    $ig = socIgChoix($p['ig'] ?? null);
    $prop['ig'] = $ig;
    // La carte du post (18/12/2026) : les textes changés de chaque magasin (la proposition les garde tous), ceux de Trooper
    // pour le magasin regardé, et son animation (le SVG animé, que la carte montre tel quel).
    $prop['textes'] = socVaTextesCarte($p['textes'] ?? null);
    return ['proposition' => $prop, 'voir' => (string) $n['magasin'], 'image' => $n['image'], 'pages' => $pages, 'langues' => $langues] + $carte + [
        'options' => socCmSiegeOptions((string) $n['magasin'], ($n['produit'] ?? null) !== null ? (string) $n['produit'] : null, $jour),
        'instagram' => !empty($b['instagram']) ? socCmSiegeInstagram((string) $n['magasin'], $n, $ig) : null];
}

/** Mes animations : lire, enregistrer, retirer (voir l'en-tête). */
function socCmSiegeAnimations(string $method, string $path): array
{
    $liste = socAnimeReseau();
    $vue = static fn (array $x): array => ['id' => $x['id'], 'nom' => (string) $x['nom'], 'compo' => socAnimeCompoNette($x['compo'])];
    if ($method === 'GET' && $path === '/siege/assistant/animations') {
        return [200, ['animations' => array_map($vue, $liste), 'composer' => socAnimeComposer()]];
    }
    if ($method === 'POST' && $path === '/siege/assistant/animations') {
        $b = body();
        $nom = trim((string) preg_replace('/\s+/u', ' ', is_string($b['nom'] ?? null) ? $b['nom'] : ''));
        $compo = socAnimeCompoNette($b['compo'] ?? null);
        $err = [];
        if ($nom === '' || mb_strlen($nom) > 40) { $err[] = 'Un nom de 1 à 40 caractères.'; }
        if ($compo === null) { $err[] = 'Une composition complète : le texte, la photo, le prix, l’ambiance et la durée.'; }
        if ($err !== []) { throw new HttpError(422, implode(' ', $err)); }
        $cle = static fn (string $t): string => mb_strtolower(trim($t));
        foreach ($liste as $x) { if ($cle((string) $x['nom']) === $cle($nom)) { throw new HttpError(409, 'Une animation porte déjà ce nom.'); } }
        if (count($liste) >= SOC_ANIME_RESEAU_MAX) { throw new HttpError(422, 'Le réseau a déjà ' . SOC_ANIME_RESEAU_MAX . ' animations : retires-en une.'); }
        $x = ['id' => 'm-' . bin2hex(random_bytes(4)), 'nom' => $nom, 'compo' => $compo, 'cree' => gmdate('c')];
        $liste[] = $x;
        socSettingPut('animations_reseau', $liste, false);
        return [201, $vue($x) + ['code' => socAnimeCompoCode($compo)]];
    }
    if ($method === 'DELETE' && preg_match('#^/siege/assistant/animations/(m-[a-f0-9]{8})$#', $path, $m)) {
        $reste = array_values(array_filter($liste, static fn ($x) => $x['id'] !== $m[1]));
        if (count($reste) === count($liste)) { throw new HttpError(404, 'Animation inconnue.'); }
        socSettingPut('animations_reseau', $reste, false);
        return [200, ['id' => $m[1]]];
    }
    throw new HttpError(405, 'méthode non permise');
}

/**
 * Un visuel par langue (18/12/2026, maquette docs/maquettes/posts-en-lignes-fr-nl ; Sam : « un post par ligne, avec le
 * texte en français pour tous les magasins en français et le texte en néerlandais pour tous les magasins néerlandais, une
 * visualisation du post en français et une en néerlandais ») : pour chaque langue des magasins qui peuvent publier, dans
 * l'ordre FR puis NL, le premier de ses magasins dessiné (le magasin regardé pour sa langue, déjà dessiné), son texte, les
 * textes de Trooper sur le visuel et son animation, et les noms des magasins de la langue.
 */
function socCmSiegeLangues(array $p, array $mags, array $pages, string $jour, array $phrase, ?array $autres, array $n, array $carte): array
{
    $parId = array_column($mags, null, 'id');
    $vu = (string) $n['magasin'];
    $out = [];
    // SocVaTrace reste le dessin du magasin regardé.
    $trace = [SocVaTrace::$svg, SocVaTrace::$textes];
    foreach (['fr', 'nl'] as $l) {
        $ok = array_values(array_filter($pages, static fn ($x) => $x['ok'] && $x['langue'] === $l));
        if ($ok === []) { continue; }
        $noms = array_map(static fn ($x) => (string) $x['nom'], $ok);
        $ici = array_values(array_filter($ok, static fn ($x) => $x['id'] === $vu))[0] ?? null;
        if ($ici !== null) {
            $out[] = ['langue' => $l, 'magasin' => $vu, 'noms' => $noms, 'image' => $n['image'], 'texte' => (string) $ici['texte'], 'raison' => null] + $carte;
            continue;
        }
        $m = $parId[$ok[0]['id']] ?? null;
        SocVaTrace::$svg = null; SocVaTrace::$textes = null;
        $r = $m !== null ? socCmSiegePrete($p, $m, $jour, $phrase, $autres, true) : ['ok' => false, 'raison' => 'magasin introuvable', 'n' => null];
        $x = $r['n'] !== null && $r['ok'] ? $r['n'] : null;
        $out[] = ['langue' => $l, 'magasin' => (string) $ok[0]['id'], 'noms' => $noms, 'image' => $x['image'] ?? null,
            'texte' => (string) ($x['texte'] ?? $ok[0]['texte']), 'raison' => $x === null ? (string) ($r['raison'] ?? '') : null]
            + ($x !== null ? socCmCarteDuDessin($x) : ['textes' => null, 'anime' => null]);
    }
    [SocVaTrace::$svg, SocVaTrace::$textes] = $trace;
    return $out;
}

/**
 * Ce que la carte reçoit du dessin du magasin regardé (18/12/2026, maquette docs/maquettes/carte-post-textes-animation) :
 * `textes`, ceux de Trooper (avant ceux de la carte) ; `anime`, le SVG animé et sa durée quand le post est une animation.
 */
function socCmCarteDuDessin(array $n): array
{
    $x = socAnimeDuDessin(is_string($n['anime'] ?? null) ? (string) $n['anime'] : null);
    return ['textes' => SocVaTrace::$textes, 'anime' => $x !== null ? ['modele' => (string) $n['anime'], 'svg' => $x[0], 'duree' => $x[1]] : null];
}

/** Le visuel d'un post à programmer et, s'il est animé, son animation rangée (src/anime.php). */
function socCmCorpsVisuel(array $corps, string $shop, array $tpl, array $n, ?string $titreGamme = null): array
{
    SocVaTrace::$svg = null;
    $corps['visual'] = sfAbVisuel($shop, $tpl, $n, $titreGamme);
    $x = socAnimeDuDessin(is_string($n['anime'] ?? null) ? (string) $n['anime'] : null);
    if ($x !== null) { $corps['anime'] = socAnimeRanger($x[0], (string) $n['anime'], $x[1]); }
    return $corps;
}

/**
 * Le post Instagram du magasin regardé, pour la carte : le modèle (choisi, sinon le conseil de Trooper), ses images
 * réduites, son texte, ses règles, son texte alternatif et son lieu, et les trois modèles. Sans compte Instagram relié,
 * ou si le dessin rate, la raison (le post Facebook n'en dépend pas).
 */
function socCmSiegeInstagram(string $shop, array $n, array $ig): array
{
    $modeles = array_map(static fn ($k, $m) => ['id' => $k, 'nom' => $m['nom'], 'detail' => $m['detail']], array_keys(SOC_IG_MODELES), SOC_IG_MODELES);
    $mag = array_column(socCmSiegeMagasins(), null, 'id')[$shop] ?? null;
    if ($mag === null || empty($mag['instagram'])) { return ['ok' => false, 'raison' => 'Ce magasin n’a pas de compte Instagram relié à sa Page.', 'modeles' => $modeles]; }
    $tpl = sfAbModeles()[$n['modele']] ?? null;
    if ($tpl === null) { return ['ok' => false, 'raison' => 'Ce modèle n’est plus ouvert par le réseau.', 'modeles' => $modeles]; }
    try {
        $x = socIgPost($shop, $tpl, $n, $ig['modele'], $ig['textes'][$shop] ?? null);
    } catch (Throwable $e) {
        error_log('assistantsiege : Instagram de ' . $shop . ' — ' . $e->getMessage());
        return ['ok' => false, 'raison' => 'Le post Instagram n’a pas pu être dessiné : réessaie.', 'modeles' => $modeles];
    }
    $x['images'] = array_map(static fn ($im) => sfAbApercu($im), $x['images']);
    return ['ok' => true, 'magasin' => $shop, 'modeles' => $modeles] + $x;
}

/** Ce que la carte propose : les fonds, les mises en page (sauf « La gamme »), les phrases du réseau, et pour le produit
 * chez le magasin regardé ses promotions et ses menus de TF Buddy (lus là, jamais inventés). */
function socCmSiegeOptions(?string $shop, ?string $produit, string $jour): array
{
    $promos = $shop !== null && $produit !== null ? sfAbPromos($shop, $produit) : [];
    $menus = $shop !== null && $produit !== null ? sfAbMenus($shop, $produit) : [];
    return [
        'fonds' => array_map(static fn ($k, $f) => ['id' => $k, 'nom' => $f['nom'], 'couleur' => $f['fond']], array_keys(SOC_VA_FONDS), SOC_VA_FONDS),
        'mises' => array_values(array_filter(array_map(static fn ($k, $m) => ['id' => $k, 'nom' => $m['nom'], 'detail' => $m['detail']], array_keys(SOC_VA_MISES), SOC_VA_MISES),
            static fn ($m) => $m['id'] !== 'gamme')),
        'phrases' => sfCmPhrases('fr', $jour), 'phraseMax' => SF_CM_PHRASE_MAX, 'autresMax' => SF_CM_AUTRES_MAX,
        // La carte du post (18/12/2026) : les modèles d'animation, les places du texte, la longueur de chaque texte.
        'animations' => socAnimeOptions(), 'composer' => socAnimeComposer(), 'positions' => SOC_VA_POSITIONS, 'textesMax' => SOC_VA_TEXTES_MAX,
        'promotions' => array_map(static fn ($x) => ['id' => (int) $x['id'], 'nom' => (string) $x['nom'], 'court' => (string) ($x['court'] ?: $x['nom']),
            'libelle' => (string) $x['libelle'], 'du' => $x['du'] ?: null, 'au' => $x['au'] ?: null, 'quand' => socPromoCreneauTexte($x, 'fr'), 'vaut' => socPromoVautLe($x, $jour)], $promos ?? []),
        'menus' => array_map(static fn ($x) => ['id' => (int) $x['id'], 'nom' => (string) $x['nom'], 'court' => (string) $x['court'], 'detail' => (string) $x['detail']], $menus ?? []),
        'promosLues' => $promos !== null, 'menusLus' => $menus !== null,
    ];
}

/**
 * Les produits que les magasins choisis vendent tous (le catalogue de leur webshop, pas seulement la gamme du moment) :
 * pour « Un produit » et « Plusieurs d'une catégorie ». Nom et prix du premier magasin ; une photo ou non (sans photo, ni
 * post ni sélection pour lui).
 */
function socCmSiegeProduits(array $ids): array
{
    $communs = array_flip(socCmSiegeCatalogue($ids));
    $out = []; $cats = [];
    foreach (sfCatalogue($ids[0]) as $x) {
        if (!isset($communs[(string) $x['id']])) { continue; }
        $cat = trim((string) ($x['gamme'] ?? '')) ?: 'Autres';
        $out[] = ['id' => (string) $x['id'], 'nom' => (string) $x['name'], 'prix' => (string) $x['price'], 'categorie' => $cat,
            'photo' => trim((string) ($x['photo'] ?? '')) !== '' || trim((string) ($x['img'] ?? '')) !== ''];
        $cats[$cat] = true;
    }
    return ['produits' => $out, 'categories' => array_keys($cats), 'autresMax' => SF_CM_AUTRES_MAX];
}

/** Un post du siège déjà programmé pour ce magasin, ce jour, ce modèle et ce produit (un second clic n'en refait pas). */
function socCmSiegeDeja(string $shop, array $n): ?array
{
    foreach (socItems('posts') as $x) {
        if (($x['origin'] ?? '') !== 'siege' || !empty($x['refus']) || array_map('strval', (array) ($x['shops'] ?? [])) !== [$shop]) { continue; }
        if ((string) ($x['date'] ?? '') === (string) $n['jour'] && (string) ($x['template'] ?? '') === (string) $n['modele'] && (string) ($x['product'] ?? '') === (string) ($n['produit'] ?? '')) { return $x; }
    }
    return null;
}

/**
 * Programmer : chaque proposition devient UN post par magasin, sur sa Page (17/12/2026, maquette editeur-unique) — le
 * même chemin que le dashboard du magasin (sfAbCorps, sfAbVisuel, sfPostCreer), avec `via: siege` : le calendrier du
 * siège (pas de quota, pas de validation), l'origine « siege ». Le magasin qui ne peut pas la publier est dit, les autres
 * partent ; un post déjà programmé (même magasin, jour, modèle, produit) est reconnu, pas refait.
 */
function socCmSiegeProgrammer(array $b): array
{
    $props = array_values(array_filter((array) ($b['propositions'] ?? []), 'is_array'));
    if (!$props) { throw new HttpError(422, 'Aucun post à programmer.'); }
    if (count($props) > SF_CM_POSTS_MAX) { throw new HttpError(422, SF_CM_POSTS_MAX . ' posts au plus.'); }
    $reseaux = socCmSiegeReseaux($b['reseaux'] ?? null);
    $tpls = sfAbModeles();
    $posts = []; $publications = 0;
    foreach ($props as $p) {
        $jour = (string) ($p['jour'] ?? '');
        $heure = socCmSiegeHeure((string) ($p['heure'] ?? ''));
        $ligne = ['jour' => $jour, 'heure' => $heure, 'id' => null, 'ids' => [], 'titre' => '', 'statut' => '', 'magasins' => [], 'publications' => 0, 'refus' => [], 'erreur' => null];
        try {
            socCmSiegeJours([$jour]);
            $ids = socCmSiegeChoisis($p['magasins'] ?? []);
            $phrase = socCmSiegePhrase($p, $jour);
            $ch = socCmSiegeCanaux($ids, $reseaux);
            $autres = null;
            foreach (socCmSiegeMagasinsDe($p, $ids) as $m) {
                try {
                    if (!$m['ok']) { throw new HttpError(422, ucfirst((string) $m['raison']) . '.'); }
                    if (!isset($ch[$m['id']])) { throw new HttpError(422, 'Pas de compte Instagram relié.'); }
                    $r = socCmSiegePrete($p, $m, $jour, $phrase, $autres, false);
                    if (!$r['ok']) { throw new HttpError(422, (string) $r['raison']); }
                    $n = ['heure' => $heure] + $r['n'];
                    if (($n['mise'] ?? null) === 'selection' && $autres === null) { $autres = array_values((array) ($n['autres'] ?? [])); }
                    if (($deja = socCmSiegeDeja($m['id'], $n)) !== null) {
                        $ligne['ids'][] = (string) $deja['id']; $ligne['magasins'][] = $m['id'];
                        $ligne['titre'] = $ligne['titre'] ?: (string) ($deja['title'] ?? ''); $ligne['statut'] = (string) ($deja['status'] ?? '');
                        continue;
                    }
                    $tpl = $tpls[$n['modele']];
                    $fb = !empty($tpl['fb']) && $ch[$m['id']]['fb'];
                    $ig = !empty($tpl['ig']) && $ch[$m['id']]['ig'] && !socIgUnique();
                    if (!$fb && !$ig) { throw new HttpError(422, 'Son modèle n’ouvre pas ces réseaux.'); }
                    $corps = sfAbCorps($n, $fb, $ig);
                    if ((($tpl['visual']['style'] ?? '') !== 'fixe')) { $corps = socCmCorpsVisuel($corps, $m['id'], $tpl, $n); }
                    // Instagram : son propre post (modèle, images, texte), jamais le visuel ni le texte de Facebook.
                    if ($ig) {
                        $choix = socIgChoix($p['ig'] ?? null);
                        $propre = $choix['textes'][$m['id']] ?? null;
                        $x = socIgPost($m['id'], $tpl, $n, $choix['modele'], $propre !== null ? socIgVerifier($propre) : null);
                        $corps['instagram'] = ['modele' => $x['modele'], 'images' => $x['images'], 'texte' => $x['texte'], 'alt' => $x['alt']];
                    }
                    $post = sfPostCreer($m['id'], $corps, ['via' => 'siege']);
                    $ligne['ids'][] = (string) $post['id']; $ligne['magasins'][] = $m['id'];
                    $ligne['titre'] = $ligne['titre'] ?: (string) $post['title']; $ligne['statut'] = (string) $post['status'];
                    $ligne['publications'] += (int) $fb + (int) $ig;
                } catch (HttpError $e) {
                    $ligne['refus'][] = ['magasin' => $m['id'], 'nom' => $m['nom'], 'erreur' => $e->getMessage()];
                } catch (Throwable $e) {
                    error_log('assistantsiege : post du ' . $jour . ' pour ' . $m['id'] . ' — ' . $e->getMessage());
                    $ligne['refus'][] = ['magasin' => $m['id'], 'nom' => $m['nom'], 'erreur' => 'Le post n’a pas pu être préparé : réessaie.'];
                }
            }
            $ligne['id'] = $ligne['ids'][0] ?? null;
            if ($ligne['id'] === null) { throw new HttpError(422, 'Aucun magasin n’a pu le recevoir : ' . implode(' · ', array_map(static fn ($x) => $x['nom'] . ' : ' . $x['erreur'], $ligne['refus']))); }
            if ($ligne['refus']) { $ligne['erreur'] = implode(' · ', array_map(static fn ($x) => $x['nom'] . ' : ' . $x['erreur'], $ligne['refus'])); }
            $publications += $ligne['publications'];
        } catch (HttpError $e) {
            $ligne['erreur'] = $e->getMessage();
        }
        $posts[] = $ligne;
    }
    $n = count(array_filter($posts, static fn ($x) => $x['id'] !== null));
    if ($n > 0) { socLog(socUser(), 'Créer un post', "Trooper : $n post" . ($n > 1 ? 's' : '') . " programmé" . ($n > 1 ? 's' : '') . ", $publications publication" . ($publications > 1 ? 's' : '')); }
    return ['posts' => $posts, 'programmes' => $n, 'publications' => $publications];
}
