<?php
declare(strict_types=1);

/**
 * La publication Facebook et Instagram par le community manager de Troop (18/12/2026, spec de Sam « Module Marketing :
 * publication FB et IG par l'agent Community manager », choix du même jour : docs/superpowers/specs/
 * 2026-12-18-publication-fb-ig-agent-cm-design.md ; maquette validée « Coder la maquette » :
 * marketing/app/docs/maquettes/publication-agent-cm/ ; plan docs/superpowers/plans/2026-12-18-publication-fb-ig-agent-cm.md).
 *
 * Le community manager pose UNE question à la fois ; ce que le point d'entrée sait déjà (le jour cliqué du calendrier, le
 * film et le magasin de la régie, la campagne) n'est pas redemandé. La conversation est gardée (mar_sa_cm_conversation) :
 * interrompue, elle reprend à la dernière question, sur ce poste ou un autre. Les questions sont déterministes (pas de
 * Claude ici) ; seul le community manager de Troop parle à l'écran.
 *
 *   POST /siege/publications/conversations                    {origine: calendrier|campagne|regie, date?, campagneId?,
 *                                                              filmId?, nom?, duree?, source?, magasin?} → 201 la conversation
 *   GET  /siege/publications/conversations/en-cours           {conversation: la dernière en cours de la personne, ou null}
 *   GET  /siege/publications/conversations/{id}               la conversation
 *   POST /siege/publications/conversations/{id}/reponses      {cle, valeur} → la conversation (409 : pas la question en
 *                                                              cours ; 422 : valeur refusée)
 *   POST /siege/publications/conversations/{id}/abandon       la conversation, abandonnée
 *   POST /siege/publications/conversations/{id}/soumettre     {video: MP4 de la régie, apercu?: JPG de la régie} → 201
 *                                                              {contentId, statut, echeance, conversation} (409 : une question
 *                                                              reste ; 422 : média hors du stockage de la régie)
 *   GET  /siege/publications/validations?statut=en_attente    [validation, …] (en_attente, approuvee, refusee, expiree,
 *                                                              a_corriger, toutes)
 *   POST /siege/publications/validations/{contentId}/{approuver|refuser|corriger}  {motif?} → la validation (403 : pas
 *                                                              valideur ; 409 : déjà décidée, ou l'heure prévue passée ;
 *                                                              422 : motif manquant)
 *   GET  /siege/publications/{contentId}/suivi                {validation, canaux: [{canal, libelle, statut, erreur, code, le,
 *                                                              releves}], releves: {j1, j7}} (relevé : {portee, interactions,
 *                                                              clics, depenseCentimes, motif} ou null)
 *
 * Rien ne part chez Meta et rien n'est payé sans validation `approuvee` : l'approbation seule met la story dans la file
 * (socQueue) et engage son boost ; la file elle-même refuse un post `origine: cm` non approuvé (socRunQueue).
 *
 * Lot 1 : seule la story va jusqu'au bout (une vidéo écran du magasin, ou une animation faite dans l'éditeur de film de la
 * régie) ; un seul magasin. Instagram : au siège seulement (règle du 17/12/2026).
 */

const SOC_CMPUB_TYPES = ['post' => 'Post photo', 'story' => 'Story', 'reel' => 'Reel', 'carrousel' => 'Carrousel', 'evenement' => 'Événement'];
const SOC_CMPUB_SOURCES = ['video_ecran' => 'Vidéo écran magasin', 'animation' => 'Mon animation', 'film_trait' => 'Film au trait'];
const SOC_CMPUB_RESEAUX = ['fb' => 'Facebook', 'ig' => 'Instagram', 'les_deux' => 'Les deux'];
// Le magasin avant le film : la régie liste les vidéos écran d'UN magasin (demande des écrans du Marketing, 18/12/2026).
const SOC_CMPUB_ORDRE = ['type', 'source', 'magasin', 'film', 'reseaux', 'quand', 'boost'];
const SOC_CMPUB_ORIGINES = ['calendrier', 'campagne', 'regie'];
const SOC_CMPUB_LOT1 = 'Pas encore : seule la story passe par moi pour l’instant. Utilisez Créer un post.';
const SOC_CMPUB_BOOST_MIN = 100;      // centimes : 1 €
const SOC_CMPUB_BOOST_MAX = 15000;    // centimes : 150 €, 30 jours au plafond du jour
const SOC_CMPUB_BOOST_JOUR = 500;     // centimes : 5 € par jour au plus, le plafond de Troop pour la pub des posts (spec, « plafonds Troop »)
const SOC_CMPUB_BOOST_RAYON = 8;      // km : le rayon de la pub des posts chez Troop (réglage `pub.rayon`, 8 par défaut)
const SOC_CMPUB_STATUTS = ['en_attente' => 'À valider', 'approuvee' => 'Approuvée', 'refusee' => 'Refusée', 'expiree' => 'Expirée', 'a_corriger' => 'À corriger'];
const SOC_CMPUB_JOURS = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
const SOC_CMPUB_MOIS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
const SOC_CMPUB_MOIS_COURTS = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];

function socCmPubRoute(string $method, string $path): ?array
{
    if (!str_starts_with($path, '/siege/publications')) { return null; }
    if ($method === 'POST' && $path === '/siege/publications/conversations') { return [201, socCmPubOuvrir(body())]; }
    if ($method === 'GET' && $path === '/siege/publications/conversations/en-cours') { return [200, ['conversation' => socCmPubEnCours()]]; }
    if (preg_match('#^/siege/publications/conversations/([0-9a-f]{24})(?:/(reponses|abandon|soumettre))?$#', $path, $m)) {
        $action = $m[2] ?? '';
        if ($method === 'GET' && $action === '') { return [200, socCmPubVue(socCmPubLire($m[1]))]; }
        if ($method === 'POST' && $action === 'reponses') { $b = body(); return [200, socCmPubRepondre($m[1], (string) ($b['cle'] ?? ''), $b['valeur'] ?? null)]; }
        if ($method === 'POST' && $action === 'abandon') { return [200, socCmPubAbandonner($m[1])]; }
        if ($method === 'POST' && $action === 'soumettre') { return [201, socCmPubSoumettre($m[1], body())]; }
    }
    if ($method === 'GET' && $path === '/siege/publications/validations') { return [200, socCmPubValidations((string) ($_GET['statut'] ?? 'en_attente'))]; }
    if ($method === 'POST' && preg_match('#^/siege/publications/validations/([\w.-]{1,64})/(approuver|refuser|corriger)$#', $path, $m)) {
        $b = body();
        return [200, socCmPubDecider($m[1], $m[2], is_scalar($b['motif'] ?? null) ? (string) $b['motif'] : '')];
    }
    if ($method === 'GET' && preg_match('#^/siege/publications/([\w.-]{1,64})/suivi$#', $path, $m)) { return [200, socCmPubSuivi($m[1])]; }
    // La vidéo ou l'image d'une story versée dans la médiathèque de TF Buddy : renvoi vers un lien frais (signé 15 min).
    if ($method === 'GET' && preg_match('#^/siege/publications/medias/([\w.-]{1,64})/(video|apercu)$#', $path, $m)) { return [302, socCmPubMediaRedirige($m[1], $m[2])]; }
    throw new HttpError(404, 'route inconnue : ' . $method . ' ' . $path);
}

/* --- qui ----------------------------------------------------------------------------------------- */

/**
 * L'auteur d'une conversation : la personne connectée au Marketing (son identifiant, celui que liste le réglage
 * `cm_valideurs`), sinon le nom que le module donne à la session (cockpit, hôte, recette).
 */
function socCmPubAuteur(): string
{
    $s = socSessionMarketingCharge();
    if ($s !== null && isset($s['u']) && (string) $s['u'] !== '') { return mb_substr((string) $s['u'], 0, 120); }
    return mb_substr(socUser(), 0, 120);
}

/* --- dates dites en français --------------------------------------------------------------------- */

/** « lundi 21 décembre ». */
function socCmPubJourLong(string $jour): string
{
    $t = strtotime($jour);
    return $t ? SOC_CMPUB_JOURS[(int) date('w', $t)] . ' ' . (int) date('j', $t) . ' ' . SOC_CMPUB_MOIS[(int) date('n', $t) - 1] : $jour;
}

/** « Lundi 21 déc. · 11:30 ». */
function socCmPubQuandLibelle(string $le): string
{
    $t = strtotime($le);
    if (!$t) { return $le; }
    return ucfirst(SOC_CMPUB_JOURS[(int) date('w', $t)]) . ' ' . (int) date('j', $t) . ' ' . SOC_CMPUB_MOIS_COURTS[(int) date('n', $t) - 1] . ' · ' . date('H:i', $t);
}

/** « 19 déc. → 10 janv. ». */
function socCmPubPeriode(?string $du, ?string $au): string
{
    $court = static fn (?string $j) => $j && ($t = strtotime($j)) ? (int) date('j', $t) . ' ' . SOC_CMPUB_MOIS_COURTS[(int) date('n', $t) - 1] : '…';
    return $court($du) . ' → ' . $court($au);
}

/** Un montant en centimes, à la belge : « 20 € », « 12,50 € ». */
function socCmPubEuros(int $centimes): string
{
    return socPpEuros($centimes / 100);
}

/* --- la conversation ----------------------------------------------------------------------------- */

/** Une conversation lue en base, à la personne connectée (sinon 404). */
function socCmPubLire(string $id, bool $verrou = false): array
{
    $r = Db::row('SELECT * FROM mar_sa_cm_conversation WHERE id = ?' . ($verrou ? ' FOR UPDATE' : ''), [$id]);
    if ($r === null || (string) $r['auteur'] !== socCmPubAuteur()) { throw new HttpError(404, 'Conversation introuvable.'); }
    return socCmPubLigne($r);
}

/** Une ligne de mar_sa_cm_conversation → la conversation (contexte et réponses décodés). */
function socCmPubLigne(array $r): array
{
    $ctx = json_decode((string) $r['contexte'], true);
    $rep = json_decode((string) $r['reponses'], true);
    return ['id' => (string) $r['id'], 'auteur' => (string) $r['auteur'], 'origine' => (string) $r['origine'], 'contexte' => is_array($ctx) ? $ctx : [],
        'reponses' => is_array($rep) ? $rep : [], 'statut' => (string) $r['statut'], 'content_id' => $r['content_id'] !== null ? (string) $r['content_id'] : null,
        'cree_le' => (string) $r['cree_le'], 'maj_le' => (string) $r['maj_le']];
}

function socCmPubEcrire(array $c): void
{
    $json = static fn ($v) => json_encode($v === [] ? new stdClass() : $v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    Db::exec('INSERT INTO mar_sa_cm_conversation (id, auteur, origine, contexte, reponses, statut, content_id, cree_le, maj_le) VALUES (?,?,?,?,?,?,?,?,?)
              ON DUPLICATE KEY UPDATE contexte = VALUES(contexte), reponses = VALUES(reponses), statut = VALUES(statut), content_id = VALUES(content_id), maj_le = VALUES(maj_le)',
        [$c['id'], $c['auteur'], $c['origine'], $json($c['contexte']), $json($c['reponses']), $c['statut'], $c['content_id'], $c['cree_le'], socCmPubMaintenant()]);
}

/** Maintenant, à la microseconde (les dates de mar_sa_cm_conversation). */
function socCmPubMaintenant(): string
{
    return (new DateTimeImmutable())->format('Y-m-d H:i:s.u');
}

/** Les magasins qu'on peut viser : Page Facebook reliée ; avec une campagne, ceux de la campagne. */
function socCmPubMagasins(array $c): array
{
    $mags = array_values(array_filter(socCmSiegeMagasins(), static fn ($m) => $m['facebook']));
    $camp = $c['contexte']['campagne'] ?? null;
    if (is_array($camp) && $camp['magasins']) { $mags = array_values(array_filter($mags, static fn ($m) => in_array($m['id'], $camp['magasins'], true))); }
    return $mags;
}

/** Le magasin choisi (ou donné par le contexte), tel que socCmSiegeMagasins le décrit, ou null. */
function socCmPubMagasin(array $c): ?array
{
    $id = (string) ($c['reponses']['magasin'] ?? '');
    foreach (socCmSiegeMagasins() as $m) { if ($m['id'] === $id) { return $m; } }
    return null;
}

/**
 * Ouvre une conversation. Ce que son point d'entrée sait est rangé tout de suite parmi les réponses (calendrier : le jour ;
 * régie : la story, sa source, le film et le magasin ; campagne : ses magasins et sa période bornent les questions).
 */
function socCmPubOuvrir(array $b): array
{
    $origine = (string) ($b['origine'] ?? '');
    if (!in_array($origine, SOC_CMPUB_ORIGINES, true)) { throw new HttpError(422, 'D’où part la publication ? calendrier, campagne ou régie.'); }
    $ctx = []; $rep = [];
    $date = trim((string) ($b['date'] ?? ''));
    if ($date !== '') {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !strtotime($date)) { throw new HttpError(422, 'Date illisible : AAAA-MM-JJ.'); }
        if ($date < date('Y-m-d')) { throw new HttpError(422, 'Ce jour est passé : choisissez aujourd’hui ou plus tard.'); }
        $ctx['date'] = $date;
    }
    if ($origine === 'campagne') {
        $cid = trim((string) ($b['campagneId'] ?? ''));
        if (!preg_match('/^[\w.-]{1,64}$/', $cid)) { throw new HttpError(422, 'Quelle campagne ?'); }
        $op = socOperationParId($cid);
        if ($op === null) { throw new HttpError(404, 'Campagne introuvable.'); }
        $ctx['campagneId'] = $cid;
        $ctx['campagne'] = ['nom' => (string) $op['name'], 'magasins' => array_values(array_map('strval', (array) ($op['shops'] ?? []))),
            'debut' => $op['start'] ?? null, 'fin' => $op['end'] ?? null];
    }
    $c = ['id' => bin2hex(random_bytes(12)), 'auteur' => socCmPubAuteur(), 'origine' => $origine, 'contexte' => $ctx, 'reponses' => [],
        'statut' => 'en_cours', 'content_id' => null, 'cree_le' => socCmPubMaintenant(), 'maj_le' => socCmPubMaintenant()];
    if ($origine === 'regie') {
        // « Publier en story » de la régie : la story, sa source, le film et le magasin sont connus.
        $source = (string) ($b['source'] ?? 'video_ecran');
        if (!isset(SOC_CMPUB_SOURCES[$source])) { throw new HttpError(422, 'Source inconnue : vidéo écran ou animation.'); }
        $film = socCmPubFilm(['filmId' => $b['filmId'] ?? null, 'nom' => $b['nom'] ?? null, 'duree' => $b['duree'] ?? null, 'video' => $b['video'] ?? null]);
        $c['reponses'] = ['type' => 'story', 'source' => $source, 'film' => $film];
        $c['contexte']['filmId'] = $film['filmId'];
    }
    $magasin = trim((string) ($b['magasin'] ?? ''));
    if ($magasin !== '') {
        if (!in_array($magasin, array_column(socCmPubMagasins($c), 'id'), true)) { throw new HttpError(422, 'Ce magasin n’a pas de Page Facebook reliée.'); }
        $c['reponses']['magasin'] = $magasin;
        $c['contexte']['magasin'] = $magasin;
    } elseif ($origine === 'regie') {
        throw new HttpError(422, 'Pour quel magasin ? La régie doit le dire.');
    }
    socCmPubEcrire($c);
    socLog(socUser(), 'Community manager', 'Nouvelle publication (' . $origine . ')');
    return socCmPubVue($c);
}

/**
 * Le film d'une réponse : {filmId, nom, duree, video?} (la liste vient de la régie, par le navigateur ; `video` : l'adresse
 * https de la vidéo écran, si la régie la donne, montrée par le calendrier).
 */
function socCmPubFilm(mixed $v): array
{
    if (!is_array($v)) { throw new HttpError(422, 'Choisissez une vidéo dans la liste.'); }
    $id = trim((string) ($v['filmId'] ?? ''));
    if (!preg_match('/^[\w.:-]{1,64}$/', $id)) { throw new HttpError(422, 'Choisissez une vidéo dans la liste.'); }
    $duree = $v['duree'] ?? null;
    if ($duree !== null && $duree !== '' && (!is_numeric($duree) || (float) $duree <= 0 || (float) $duree > 3600)) { throw new HttpError(422, 'Durée du film illisible.'); }
    $video = trim((string) ($v['video'] ?? ''));
    if ($video !== '' && (strlen($video) > 500 || !preg_match('#^https://[^\s]+$#', $video))) { throw new HttpError(422, 'Adresse de la vidéo illisible (https).'); }
    return ['filmId' => $id, 'nom' => mb_substr(trim((string) ($v['nom'] ?? '')), 0, 120),
        'duree' => $duree === null || $duree === '' ? null : round((float) $duree, 1)] + ($video !== '' ? ['video' => $video] : []);
}

/** Le meilleur créneau à venir (Ce qui marche, src/recommandations.php), sur un jour donné ou le jour conseillé ; ou null. */
function socCmPubCreneau(?string $jour): ?string
{
    try { $r = socRecommandations(); } catch (Throwable $e) { return null; }
    $c = is_array($r['conseil'] ?? null) ? $r['conseil'] : null;
    if ($c === null || !preg_match('/^\d{2}:\d{2}$/', (string) ($c['heure'] ?? ''))) { return null; }
    $d = $jour ?? (string) ($c['date'] ?? '');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) { return null; }
    $le = $d . ' ' . $c['heure'];
    return strtotime($le) > time() ? $le : null;
}

/** La question en cours : {cle, texte, choix [{valeur, libelle}], libre, note?}, ou null quand tout est connu (ou la conversation close). */
function socCmPubQuestion(array $conv): ?array
{
    if (($conv['statut'] ?? '') !== 'en_cours') { return null; }
    $r = (array) ($conv['reponses'] ?? []);
    $cle = null;
    foreach (SOC_CMPUB_ORDRE as $k) { if (!array_key_exists($k, $r)) { $cle = $k; break; } }
    if ($cle === null) { return null; }
    $choix = static fn (array $l) => array_map(static fn ($v, $t) => ['valeur' => (string) $v, 'libelle' => $t], array_keys($l), $l);
    switch ($cle) {
        case 'type':
            return ['cle' => 'type', 'texte' => 'On publie quoi ?', 'choix' => $choix(SOC_CMPUB_TYPES), 'libre' => false];
        case 'source':
            return ['cle' => 'source', 'texte' => 'À partir de quoi ?', 'choix' => $choix(SOC_CMPUB_SOURCES), 'libre' => false];
        case 'film':
            // La liste des films vient de la régie, par le navigateur ; « Créer une animation » ouvre son éditeur.
            return ($r['source'] ?? '') === 'animation'
                ? ['cle' => 'film', 'texte' => 'Laquelle ? Les animations faites dans l’éditeur de film.', 'choix' => [['valeur' => 'creer', 'libelle' => 'Créer une animation']],
                    'libre' => true, 'note' => 'Créer une animation ouvre l’éditeur de film au format Story. Une fois enregistrée, on reprend ici.']
                : ['cle' => 'film', 'texte' => 'Laquelle ? Les vidéos qui passent en ce moment sur les écrans.', 'choix' => [], 'libre' => true,
                    'magasin' => (string) ($r['magasin'] ?? '')];
        case 'magasin':
            $mags = socCmPubMagasins($conv);
            return ['cle' => 'magasin', 'texte' => 'Pour quel magasin ?', 'choix' => array_map(static fn ($m) => ['valeur' => $m['id'], 'libelle' => $m['nom']], $mags),
                'libre' => false, 'note' => $mags ? 'Seules les Pages reliées à Meta sont proposées.' : 'Aucune Page de magasin n’est reliée à Meta : rien ne peut partir.'];
        case 'reseaux':
            $m = socCmPubMagasin($conv);
            $l = !empty($m['instagram']) ? SOC_CMPUB_RESEAUX : ['fb' => 'Facebook'];
            return ['cle' => 'reseaux', 'texte' => 'Sur quels réseaux ?', 'choix' => $choix($l), 'libre' => false]
                + (empty($m['instagram']) ? ['note' => 'Pas de compte Instagram relié à cette Page : Facebook seulement.'] : []);
        case 'quand':
            $q = ['cle' => 'quand', 'texte' => 'Quand ?', 'choix' => [], 'libre' => true];
            $jour = $conv['contexte']['date'] ?? null;
            if ($jour === null || $jour === date('Y-m-d')) { $q['choix'][] = ['valeur' => 'maintenant', 'libelle' => 'Maintenant']; }
            $cr = socCmPubCreneau($jour);
            if ($cr !== null && socCmPubDansPeriode($conv, $cr) === null) {
                $q['choix'][] = ['valeur' => 'creneau', 'libelle' => socCmPubQuandLibelle($cr)];
                $q['note'] = socCmPubQuandLibelle($cr) . ' : le meilleur créneau des Pages sur les ' . SOC_RECO_JOURS . ' derniers jours.';
            }
            $q['choix'][] = ['valeur' => 'autre', 'libelle' => $jour !== null ? 'Autre heure' : 'Autre date'];
            return $q;
        case 'boost':
            // Le boost d'une story (18/12/2026) : le module ne sait booster qu'un post du fil Facebook (src/pubposts.php,
            // object_story_id) ; une pub faite d'une story est un autre parcours chez Meta, pas encore écrit. La question
            // reste, avec « Non » seul : rien n'est réservé chez Troop pour une story qui ne serait jamais diffusée.
            if (($r['type'] ?? '') === 'story') {
                return ['cle' => 'boost', 'texte' => 'Je la booste ?', 'choix' => [['valeur' => '0', 'libelle' => 'Non']], 'libre' => false,
                    'note' => 'Le boost d’une story arrive dans une prochaine version : celle-ci part sans boost.'];
            }
            return ['cle' => 'boost', 'texte' => 'Je la booste ?', 'choix' => [['valeur' => '0', 'libelle' => 'Non'], ['valeur' => '2000', 'libelle' => '20 €'],
                ['valeur' => '5000', 'libelle' => '50 €'], ['valeur' => 'autre', 'libelle' => 'Autre montant']], 'libre' => true,
                'note' => 'Un boost passe par la même validation que la story.'];
    }
    return null;
}

/** Hors de la période de la campagne : la phrase qui le dit ; dedans (ou sans campagne) : null. */
function socCmPubDansPeriode(array $conv, string $le): ?string
{
    $camp = $conv['contexte']['campagne'] ?? null;
    if (!is_array($camp)) { return null; }
    $j = substr($le, 0, 10);
    if (($camp['debut'] ?? null) && $j < $camp['debut'] || ($camp['fin'] ?? null) && $j > $camp['fin']) {
        return 'Hors de la période de la campagne (' . socCmPubPeriode($camp['debut'] ?? null, $camp['fin'] ?? null) . ').';
    }
    return null;
}

/** La valeur d'une réponse, vérifiée pour la question posée (422 sinon). */
function socCmPubValeur(array $conv, array $q, mixed $v): mixed
{
    $permises = array_column($q['choix'], 'valeur');
    $texte = is_scalar($v) ? trim((string) $v) : '';
    switch ($q['cle']) {
        case 'type': case 'source': case 'magasin': case 'reseaux':
            if (!in_array($texte, $permises, true)) { throw new HttpError(422, 'Choisissez une des réponses proposées.'); }
            return $texte;
        case 'film':
            return socCmPubFilm($v);
        case 'quand':
            if ($texte === 'maintenant' && in_array('maintenant', $permises, true)) { return 'maintenant'; }
            if ($texte === 'creneau' && in_array('creneau', $permises, true)) { return socCmPubCreneau($conv['contexte']['date'] ?? null); }
            $jour = $conv['contexte']['date'] ?? null;
            if ($jour !== null && preg_match('/^\d{2}:\d{2}$/', $texte)) { $texte = $jour . ' ' . $texte; }
            if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $texte) || !($t = strtotime($texte)) || date('Y-m-d H:i', $t) !== $texte) {
                throw new HttpError(422, $jour !== null ? 'Donnez l’heure : HH:MM.' : 'Donnez la date et l’heure : AAAA-MM-JJ HH:MM.');
            }
            if ($t <= time()) { throw new HttpError(422, 'Cette heure est passée : choisissez plus tard.'); }
            if ($jour !== null && substr($texte, 0, 10) !== $jour) { throw new HttpError(422, 'Le jour est celui du calendrier : ' . socCmPubJourLong($jour) . '.'); }
            if (($hors = socCmPubDansPeriode($conv, $texte)) !== null) { throw new HttpError(422, $hors); }
            return $texte;
        case 'boost':
            if (!preg_match('/^\d{1,6}$/', $texte)) { throw new HttpError(422, 'Le boost : Non, 20 €, 50 €, ou un montant en centimes.'); }
            $n = (int) $texte;
            if ($n !== 0 && (($conv['reponses']['type'] ?? '') === 'story')) { throw new HttpError(422, 'Le boost d’une story n’est pas encore possible : elle part sans boost.'); }
            if ($n !== 0 && ($n < SOC_CMPUB_BOOST_MIN || $n > SOC_CMPUB_BOOST_MAX)) {
                throw new HttpError(422, 'Un boost va de ' . socCmPubEuros(SOC_CMPUB_BOOST_MIN) . ' à ' . socCmPubEuros(SOC_CMPUB_BOOST_MAX) . '.');
            }
            if ($n !== 0 && socCmPubBoostJours($n) === null) {
                throw new HttpError(422, 'Ce montant ne se répartit pas en jours égaux de ' . socCmPubEuros(SOC_CMPUB_BOOST_JOUR) . ' au plus : essayez un montant rond.');
            }
            return $n;
    }
    throw new HttpError(422, 'Question inconnue.');
}

/**
 * Répond à la question en cours. 409 : la conversation est close, ou `$cle` n'est pas la question en cours (une réponse
 * à une question déjà dépassée, venue d'un autre onglet ou d'un autre poste) ; 422 : la valeur n'est pas permise.
 */
function socCmPubRepondre(string $id, string $cle, mixed $valeur): array
{
    $pdo = Db::pdo();
    $pdo->beginTransaction();
    try {
        $c = socCmPubLire($id, true);
        if ($c['statut'] !== 'en_cours') { throw new HttpError(409, 'Cette conversation est close.'); }
        $q = socCmPubQuestion($c);
        if ($q === null) { throw new HttpError(409, 'Tout est déjà répondu.'); }
        if ($cle !== $q['cle']) { throw new HttpError(409, 'Cette question est déjà passée. La question en cours : « ' . $q['texte'] . ' »'); }
            if ($cle === 'film' && is_scalar($valeur) && (string) $valeur === 'creer') {
            // « Créer une animation » : l'écran ouvre l'éditeur de film ; la question attend l'animation enregistrée.
            $pdo->commit();
            return socCmPubVue($c) + ['ouvrir' => 'editeur'];
        }
        $v = socCmPubValeur($c, $q, $valeur);
        $c['reponses'][$cle] = $v;
        if ($cle === 'type' && $v !== 'story') {
            // Lot 1 : la story seule.
            $c['statut'] = 'abandonnee';
            $c['contexte']['message'] = SOC_CMPUB_LOT1;
        }
        socCmPubEcrire($c);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        throw $e;
    }
    return socCmPubVue($c);
}

function socCmPubAbandonner(string $id): array
{
    $c = socCmPubLire($id);
    if ($c['statut'] !== 'en_cours') { throw new HttpError(409, 'Cette conversation est close.'); }
    $c['statut'] = 'abandonnee';
    socCmPubEcrire($c);
    return socCmPubVue($c);
}

/** La dernière conversation en cours de la personne (reprise, écran a7), ou null. */
function socCmPubEnCours(): ?array
{
    $r = Db::row("SELECT * FROM mar_sa_cm_conversation WHERE auteur = ? AND statut = 'en_cours' ORDER BY maj_le DESC, cree_le DESC LIMIT 1", [socCmPubAuteur()]);
    if ($r === null) { return null; }
    $v = socCmPubVue(socCmPubLigne($r), true);
    return $v;
}

/** Ce qui est déjà connu, en une ligne (« Depuis le calendrier : lundi 21 décembre · story · … »). */
function socCmPubConnu(array $c, bool $reprise = false): string
{
    $ctx = $c['contexte']; $r = $c['reponses'];
    $morceaux = [];
    if (($r['type'] ?? null) !== null) { $morceaux[] = mb_strtolower(SOC_CMPUB_TYPES[$r['type']] ?? (string) $r['type']); }
    if (is_array($r['film'] ?? null)) {
        $nom = $r['film']['nom'] !== '' ? '« ' . $r['film']['nom'] . ' »' : '';
        $morceaux[] = trim((($r['source'] ?? '') === 'animation' ? 'animation' : 'vidéo écran') . ' ' . $nom);
    }
    if (($m = socCmPubMagasin($c)) !== null) { $morceaux[] = $m['nom']; }
    if (isset($r['reseaux'])) { $morceaux[] = ['fb' => 'Facebook', 'ig' => 'Instagram', 'les_deux' => 'Facebook et Instagram'][$r['reseaux']] ?? ''; }
    if (isset($r['quand'])) { $morceaux[] = $r['quand'] === 'maintenant' ? 'maintenant' : socCmPubQuandLibelle((string) $r['quand']); }
    if (isset($r['boost'])) { $morceaux[] = (int) $r['boost'] > 0 ? 'boost ' . socCmPubEuros((int) $r['boost']) : 'sans boost'; }
    $tete = match (true) {
        $reprise => 'Commencée ' . socCmPubDepuis($c['cree_le']),
        $c['origine'] === 'regie' => 'Depuis l’affichage dynamique',
        $c['origine'] === 'campagne' => 'Depuis la campagne : ' . ($ctx['campagne']['nom'] ?? '') . ' · '
            . (count((array) ($ctx['campagne']['magasins'] ?? [])) === count(socReseau()) ? 'tout le réseau' : count((array) ($ctx['campagne']['magasins'] ?? [])) . ' magasin(s)')
            . ' · ' . socCmPubPeriode($ctx['campagne']['debut'] ?? null, $ctx['campagne']['fin'] ?? null),
        isset($ctx['date']) => 'Depuis le calendrier : ' . socCmPubJourLong($ctx['date']),
        default => 'Depuis le calendrier',
    };
    $morceaux = array_values(array_filter($morceaux, static fn ($x) => $x !== ''));
    if (!$morceaux) { return $tete; }
    return $tete . ($reprise || !str_contains($tete, ':') ? ' : ' : ' · ') . implode(' · ', $morceaux);
}

/** « hier à 17:12 », « aujourd’hui à 09:05 », « le 14/12 à 10:00 ». */
function socCmPubDepuis(string $le): string
{
    $t = strtotime($le) ?: time();
    $j = date('Y-m-d', $t);
    $quand = match ($j) { date('Y-m-d') => 'aujourd’hui', date('Y-m-d', strtotime('-1 day')) => 'hier', default => 'le ' . date('d/m', $t) };
    return $quand . ' à ' . date('H:i', $t);
}

/** La conversation telle que l'écran la lit (camelCase). `$reprise` : rouverte, la question le dit. */
function socCmPubVue(array $c, bool $reprise = false): array
{
    $q = socCmPubQuestion($c);
    if ($q !== null && $reprise) { $q['texte'] = 'On reprend où on s’était arrêtés. ' . $q['texte']; }
    $etape = $q === null ? 3 : (in_array($q['cle'], ['type', 'source', 'film', 'magasin'], true) ? 1 : 2);
    $ctx = $c['contexte'];
    return ['id' => $c['id'], 'origine' => $c['origine'], 'statut' => $c['statut'], 'etape' => $etape, 'connu' => socCmPubConnu($c, $reprise),
        'reponses' => (object) $c['reponses'], 'question' => $q, 'contentId' => $c['content_id'],
        'contexte' => (object) array_filter(['date' => $ctx['date'] ?? null, 'campagneId' => $ctx['campagneId'] ?? null, 'filmId' => $ctx['filmId'] ?? null,
            'magasin' => $ctx['magasin'] ?? null], static fn ($x) => $x !== null),
        'creeLe' => substr($c['cree_le'], 0, 19), 'majLe' => substr($c['maj_le'], 0, 19)]
        // La phrase d'une conversation abandonnée (lot 1 : « Pas encore : seule la story… »).
        + (isset($ctx['message']) ? ['message' => (string) $ctx['message']] : []);
}

/* --- soumettre au franchiseur -------------------------------------------------------------------- */

/* --- la story dans la médiathèque de TF Buddy ----------------------------------------------------- */
// 18/12/2026, Sam : « ovh n'existe pas, tout est via la médiathèque, api tfbuddy ». La régie garde le MP4 rendu sur son
// serveur (`/stories/<rendu>.mp4`) ; le Social le reprend là, sur le serveur même, et le verse dans la médiathèque de
// TF Buddy (compte admin, `POST /admin/media-library`). Le post garde le numéro du média chez TF Buddy
// (`storyTfbId`) : les écrans lisent la vidéo par une route qui renvoie vers un lien frais de TF Buddy (signé 15 min),
// et la publication donne à Meta un lien signé demandé à l'instant (socStoryMedia).

/** La taille la plus grande qu'accepte la médiathèque de TF Buddy (celle du versement du Marketing, MediaTfbService). */
const SOC_STORY_TFB_MAX = 40 * 1024 * 1024;
/** La catégorie des stories dans la médiathèque de TF Buddy. */
const SOC_STORY_TFB_CATEGORIE = 'Stories';

/** La régie, vue du serveur : ses stories rendues (`/stories/<rendu>.mp4|.jpg`, sans connexion). */
final class SocRegie
{
    /** @var null|callable(string $url): array{0:int,1:string} */
    public static $transport = null;

    /** Réglage `regie_interne` du Social ; par défaut le service de la régie sur ce serveur (deploy/signage.service). */
    public static function base(): string
    {
        return rtrim((string) (socSetting('regie_interne') ?: 'http://127.0.0.1:8080/signage'), '/');
    }

    /** Un fichier de la régie : [code HTTP, octets]. */
    public static function lire(string $url): array
    {
        if (self::$transport) { return (self::$transport)($url); }
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_FOLLOWLOCATION => false]);
        $r = curl_exec($ch);
        $code = $r === false ? 0 : (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return [$code, $r === false ? '' : (string) $r];
    }

    /** @var null|callable(string $methode, string $url, ?array $json): array{0:int,1:array} */
    public static $transportJson = null;

    /**
     * Une route de l'API de la régie (`$chemin` : /api/v1/…), en JSON : POST avec `$json`, GET sans. [code HTTP, réponse].
     * La régie n'ouvre ses routes internes (rendus du Social) qu'à une demande venue de ce serveur.
     */
    public static function envoyer(string $chemin, ?array $json): array
    {
        $url = self::base() . $chemin;
        $methode = $json === null ? 'GET' : 'POST';
        if (self::$transportJson) { return (self::$transportJson)($methode, $url, $json); }
        $ch = curl_init($url);
        $opts = [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HTTPHEADER => ['Accept: application/json', 'Content-Type: application/json']];
        if ($json !== null) { $opts[CURLOPT_POST] = true; $opts[CURLOPT_POSTFIELDS] = (string) json_encode($json, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); }
        curl_setopt_array($ch, $opts);
        $r = curl_exec($ch);
        $code = $r === false ? 0 : (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $j = $r === false ? null : json_decode((string) $r, true);
        return [$code, is_array($j) ? $j : []];
    }

    /** @var null|callable(string $chemin, string $octets, string $type): array{0:int,1:array} */
    public static $transportFichier = null;

    /**
     * Dépose un fichier chez la régie, en corps brut (01/01/2027 : la vidéo à couper ou à monter).
     * Le fichier part tel quel : pas de base64, pas de multipart. [code HTTP, réponse].
     */
    public static function envoyerFichier(string $chemin, string $octets, string $type): array
    {
        if (self::$transportFichier) { return (self::$transportFichier)($chemin, $octets, $type); }
        $ch = curl_init(self::base() . $chemin);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 120, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_POST => true, CURLOPT_POSTFIELDS => $octets,
            CURLOPT_HTTPHEADER => ['Accept: application/json', 'Content-Type: ' . $type, 'Content-Length: ' . strlen($octets)]]);
        $r = curl_exec($ch);
        $code = $r === false ? 0 : (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $j = $r === false ? null : json_decode((string) $r, true);
        return [$code, is_array($j) ? $j : []];
    }
}

/**
 * Le numéro du rendu de la régie dans l'adresse de la vidéo soumise (`…/stories/<24 hexa>.mp4`), 422 sinon. Seul ce
 * numéro est gardé : le fichier est relu chez la régie de ce serveur, jamais à l'adresse donnée.
 */
function socCmPubRenduRegie(mixed $url): string
{
    $u = is_string($url) ? trim($url) : '';
    $chemin = (string) parse_url($u, PHP_URL_PATH);
    if ($u === '' || strlen($u) > 500 || !preg_match('#/stories/([a-f0-9]{24})\.mp4$#', $chemin, $m)) {
        throw new HttpError(422, 'La vidéo doit être une story rendue par la régie (…/stories/<rendu>.mp4).');
    }
    return $m[1];
}

/**
 * Verse la story rendue par la régie dans la médiathèque de TF Buddy : le MP4 (1080 × 1920) et son image (`poster`).
 * Rend le numéro du média chez TF Buddy. 422 si la régie ne rend pas la vidéo ou si elle est trop lourde ; 502 si
 * TF Buddy refuse, avec sa raison.
 */
function socCmPubVerserTfb(string $rendu, array $film, string $magasin, string $conversation): int
{
    [$code, $mp4] = SocRegie::lire(SocRegie::base() . '/stories/' . $rendu . '.mp4');
    if ($code !== 200 || $mp4 === '') { throw new HttpError(422, 'La régie ne rend pas la vidéo de cette story (HTTP ' . $code . ') : relancez le rendu.'); }
    if (substr($mp4, 4, 4) !== 'ftyp') { throw new HttpError(422, 'Le fichier rendu par la régie n’est pas un MP4.'); }
    if (strlen($mp4) > SOC_STORY_TFB_MAX) {
        throw new HttpError(422, 'La vidéo pèse ' . number_format(strlen($mp4) / 1048576, 1, ',', '') . ' Mo : la médiathèque de TF Buddy en accepte 40 au plus.');
    }
    [$c2, $jpg] = SocRegie::lire(SocRegie::base() . '/stories/' . $rendu . '.jpg');
    $nom = trim((string) ($film['nom'] ?? '')) !== '' ? (string) $film['nom'] : (string) ($film['filmId'] ?? 'film');
    $profil = ['category' => SOC_STORY_TFB_CATEGORIE, 'usages' => ['social']];
    $champs = [
        ['title', mb_substr('Story · ' . $nom . ($magasin !== '' ? ' · ' . $magasin : ''), 0, 100)],
        ['description', mb_substr('Story rendue par la régie pour le community manager (conversation ' . $conversation . ', rendu ' . $rendu . ').', 0, 300)],
        ['category', SOC_STORY_TFB_CATEGORIE], ['profile', (string) json_encode($profil)], ['video_width', '1080'], ['video_height', '1920'],
    ];
    $fichiers = ['file' => ['octets' => $mp4, 'type' => 'video/mp4', 'nom' => 'story-' . $rendu . '.mp4']];
    if ($c2 === 200 && str_starts_with($jpg, "\xFF\xD8") && strlen($jpg) <= 4 * 1024 * 1024) {
        $fichiers['poster'] = ['octets' => $jpg, 'type' => 'image/jpeg', 'nom' => 'story-' . $rendu . '.jpg'];
    }
    try {
        $j = Tfb::envoyer('/admin/media-library', $champs, $fichiers);
    } catch (TfbError $e) {
        throw new HttpError(502, 'La médiathèque de TF Buddy refuse la story : ' . $e->getMessage());
    }
    $id = (int) ($j['data']['id'] ?? $j['id'] ?? 0);
    if ($id < 1) { throw new HttpError(502, 'La médiathèque de TF Buddy n’a pas rendu de numéro pour la story.'); }
    return $id;
}

/**
 * Un lien frais (signé 15 min par TF Buddy) vers la vidéo d'une story (`video` : l'original) ou son image (`apercu` :
 * le poster, sinon la vignette). RuntimeException si TF Buddy n'en rend pas.
 */
function socCmPubLienTfb(int $id, string $quoi): string
{
    $raison = '';
    foreach ($quoi === 'video' ? [null] : ['poster', 'thumbnail'] as $variante) {
        try {
            $j = Tfb::get('/media-library/' . $id . '/preview' . ($variante !== null ? '?variant=' . $variante : ''));
        } catch (TfbError $e) {
            $raison = $e->getMessage();
            continue;
        }
        $u = (string) ($j['data']['url'] ?? $j['url'] ?? '');
        if (str_starts_with($u, 'https://')) { return $u; }
        $raison = 'pas de lien https';
    }
    throw new RuntimeException('TF Buddy ne rend pas le lien du média n° ' . $id . ' de sa médiathèque' . ($raison !== '' ? ' (' . $raison . ')' : '') . '.');
}

/** L'adresse, pour les écrans, de la vidéo ou de l'image d'une story versée : la route du Social qui renvoie chez TF Buddy. */
function socCmPubLienEcran(string $contentId, string $quoi): string
{
    $chemin = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
    $racine = str_contains($chemin, '/siege/publications') ? substr($chemin, 0, (int) strpos($chemin, '/siege/publications')) : '/marketing/social/api/v1/social';
    return $racine . '/siege/publications/medias/' . rawurlencode($contentId) . '/' . $quoi;
}

/** GET …/medias/{contentId}/video|apercu : renvoie vers le lien frais de TF Buddy (404 si le post n'a pas de story versée). */
function socCmPubMediaRedirige(string $contentId, string $quoi): SocRedirection
{
    $post = socItem('posts', $contentId);
    $id = (int) ($post['storyTfbId'] ?? 0);
    if ($post === null || ($post['origine'] ?? '') !== 'cm' || $id < 1) { throw new HttpError(404, 'Pas de story versée dans la médiathèque pour ce post.'); }
    try {
        return new SocRedirection(socCmPubLienTfb($id, $quoi));
    } catch (RuntimeException $e) {
        throw new HttpError(502, $e->getMessage());
    }
}

/** Une conversation prête à soumettre : en cours, sans question en suspens ; 409 sinon. */
function socCmPubPeutSoumettre(array $c): void
{
    if ($c['statut'] !== 'en_cours') { throw new HttpError(409, 'Cette conversation est close.'); }
    if (($q = socCmPubQuestion($c)) !== null) { throw new HttpError(409, 'Il reste une question : « ' . $q['texte'] . ' »'); }
}

/** La durée de la story : celle du MP4 rendu (la régie la connaît) prime sur celle du film ; inconnue, null (Meta tranchera). 422 hors de 3 à 60 s. */
function socCmPubDuree(array $b, array $film): ?float
{
    $duree = isset($b['duree']) && $b['duree'] !== '' && $b['duree'] !== null ? $b['duree'] : ($film['duree'] ?? null);
    if ($duree === null) { return null; }
    if (!is_numeric($duree)) { throw new HttpError(422, 'Durée de la vidéo illisible.'); }
    $duree = round((float) $duree, 1);
    if ($duree < SOC_STORY_DUREE_MIN || $duree > SOC_STORY_DUREE_MAX) {
        throw new HttpError(422, 'Une story vidéo dure de ' . SOC_STORY_DUREE_MIN . ' à ' . SOC_STORY_DUREE_MAX . ' secondes chez Meta : celle-ci en dure '
            . str_replace('.', ',', (string) $duree) . '.');
    }
    return $duree;
}

/**
 * Le post d'une story à valider (mar_sa_content, « À valider », `origine: cm`), écrit tel quel : `socCmPubSoumettre` et le
 * film au trait qu'un magasin remet au réseau (`sfAbFilm`) passent tous deux par ici, donc par la même file.
 * `$a` : contentId, titre, le (AAAA-MM-JJ HH:MM), magasin, fb, ig, campagne, boost, source, conversation, auteur,
 * tfbId, rendu, filmId, filmNom, duree, sourceVideo.
 */
function socCmPubStoryPost(array $a): array
{
    $cid = (string) $a['contentId'];
    $le = (string) $a['le'];
    $mag = (string) $a['magasin'];
    return array_replace(socItem('posts', $cid) ?? [], [
        'id' => $cid, 'title' => (string) $a['titre'], 'type' => 'Story', 'status' => 'À valider',
        'date' => substr($le, 0, 10), 'time' => substr($le, 11, 5), 'campaign' => $a['campagne'] ?? null,
        'shops' => [$mag], 'ch' => [$mag => ['fb' => (bool) $a['fb'], 'ig' => (bool) $a['ig']]], 'fb' => (bool) $a['fb'], 'ig' => (bool) $a['ig'],
        'text' => '', 'textNl' => '', 'img' => socCmPubLienEcran($cid, 'apercu'), 'media' => [], 'author' => (string) $a['auteur'],
        // La story est dans la médiathèque de TF Buddy (storyTfbId) ; les écrans la lisent par la route du Social.
        'origine' => 'cm', 'story' => 'seule', 'storyVideo' => socCmPubLienEcran($cid, 'video'), 'storyImg' => socCmPubLienEcran($cid, 'apercu'),
        'storyTfbId' => (int) $a['tfbId'], 'storyRendu' => (string) $a['rendu'], 'filmId' => (string) $a['filmId'],
        'source' => (string) $a['source'], 'conversation' => $a['conversation'] ?? null, 'boost' => (int) ($a['boost'] ?? 0), 'soumisLe' => date('Y-m-d H:i:s'),
        // Ce que le calendrier du siège montre (CalendrierView) : le nom du film, sa durée, la vidéo écran d'origine.
        'filmNom' => (string) ($a['filmNom'] ?? ''), 'duree' => $a['duree'] ?? null, 'sourceVideo' => $a['sourceVideo'] ?? null,
    ]);
}

/** Demande la validation du franchiseur pour ce post : en attente, échéance = l'heure prévue. Rejouée, elle se remet à neuf. */
function socCmPubValidationDemander(string $cid, string $auteur, string $echeance, int $boost): void
{
    Db::exec('INSERT INTO mar_sa_validation (content_id, statut, demandee_par, demandee_le, echeance, decidee_par, decidee_le, motif, boost_centimes)
              VALUES (?, \'en_attente\', ?, ?, ?, NULL, NULL, NULL, ?)
              ON DUPLICATE KEY UPDATE statut = \'en_attente\', demandee_par = VALUES(demandee_par), demandee_le = VALUES(demandee_le),
              echeance = VALUES(echeance), decidee_par = NULL, decidee_le = NULL, motif = NULL, boost_centimes = VALUES(boost_centimes)',
        [$cid, $auteur, date('Y-m-d H:i:s'), $echeance, $boost]);
}

/**
 * Soumet la story au franchiseur : le post (mar_sa_content, « À valider », `origine: cm`) et sa validation (en attente,
 * échéance = l'heure prévue ; « maintenant » = dans 15 minutes, le temps de valider). Rien n'entre dans la file de
 * publication : c'est l'approbation qui l'y met (socCmPubDecider). Une story renvoyée « à corriger » garde son post.
 * La vidéo rendue par la régie est d'abord versée dans la médiathèque de TF Buddy (socCmPubVerserTfb).
 */
function socCmPubSoumettre(string $id, array $b): array
{
    // Avant tout envoi : la vidéo de la régie, la conversation, ses réponses et la durée (rien n'est versé pour rien).
    $rendu = socCmPubRenduRegie($b['video'] ?? null);
    $c0 = socCmPubLire($id);
    socCmPubPeutSoumettre($c0);
    socCmPubDuree($b, (array) $c0['reponses']['film']);
    // Le MP4 part dans la médiathèque de TF Buddy, hors de la transaction (un envoi de plusieurs Mo).
    if (function_exists('set_time_limit')) { @set_time_limit(300); }
    $tfbId = socCmPubVerserTfb($rendu, (array) $c0['reponses']['film'], (string) (socCmPubMagasin($c0)['nom'] ?? ''), (string) $c0['id']);
    $pdo = Db::pdo();
    $pdo->beginTransaction();
    try {
        $c = socCmPubLire($id, true);
        socCmPubPeutSoumettre($c);
        $r = $c['reponses'];
        $film = (array) $r['film'];
        $duree = socCmPubDuree($b, $film);
        $le = $r['quand'] === 'maintenant' ? date('Y-m-d H:i', time() + 900) : (string) $r['quand'];
        if (strtotime($le) <= time()) {
            // L'heure choisie est passée pendant la conversation : on la redemande.
            unset($c['reponses']['quand']);
            socCmPubEcrire($c);
            $pdo->commit();
            throw new HttpError(409, 'L’heure prévue est passée : choisissez-en une autre.');
        }
        $mag = (string) $r['magasin'];
        $fb = in_array($r['reseaux'], ['fb', 'les_deux'], true);
        $ig = in_array($r['reseaux'], ['ig', 'les_deux'], true);
        $cid = $c['content_id'] ?? ('cm' . bin2hex(random_bytes(8)));
        $post = socCmPubStoryPost([
            'contentId' => $cid, 'titre' => 'Story · ' . ($film['nom'] !== '' ? $film['nom'] : $film['filmId']), 'le' => $le,
            'magasin' => $mag, 'fb' => $fb, 'ig' => $ig, 'campagne' => $c['contexte']['campagneId'] ?? null, 'boost' => (int) $r['boost'],
            'source' => (string) $r['source'], 'conversation' => $c['id'], 'auteur' => socUser(),
            'tfbId' => $tfbId, 'rendu' => $rendu, 'filmId' => (string) $film['filmId'], 'filmNom' => (string) $film['nom'],
            'duree' => $duree, 'sourceVideo' => $film['video'] ?? null,
        ]);
        socItemPut('posts', $post);
        socUnqueue($cid);
        $echeance = $le . ':00';
        socCmPubValidationDemander($cid, (string) $c['auteur'], $echeance, (int) $r['boost']);
        $c['statut'] = 'soumise';
        $c['content_id'] = $cid;
        socCmPubEcrire($c);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        throw $e;
    }
    socLog(socUser(), 'Community manager', '« ' . $post['title'] . ' » soumise à validation, pour ' . socCmPubQuandLibelle($le));
    return ['contentId' => $cid, 'statut' => 'À valider', 'echeance' => $le, 'conversation' => socCmPubVue($c)];
}

/* --- valider, refuser, expirer ------------------------------------------------------------------- */

/**
 * La durée d'un boost : des jours égaux d'au plus 5 € (le plafond du jour de Troop), en centimes ronds ; 3 jours au moins
 * quand le montant le permet (1 € par jour au moins). Rend [jours, centimes par jour], ou null.
 */
function socCmPubBoostJours(int $centimes): ?array
{
    $min = max(1, (int) ceil($centimes / SOC_CMPUB_BOOST_JOUR));
    foreach ([range(max(3, $min), 30), $min <= 2 ? range($min, 2) : []] as $plage) {
        foreach ($plage as $j) {
            if ($centimes % $j === 0 && intdiv($centimes, $j) >= 100 && intdiv($centimes, $j) <= SOC_CMPUB_BOOST_JOUR) { return [$j, intdiv($centimes, $j)]; }
        }
    }
    return null;
}

/**
 * Qui peut valider : la personne connectée au Marketing (session réseau), et, si le réglage `cm_valideurs` (identifiants du
 * Marketing, Paramètres & connexions › Droits) n'est pas vide, une de celles qu'il nomme. 403 sinon.
 */
function socCmPubValideur(): bool
{
    $liste = array_values(array_filter(array_map(static fn ($x) => trim((string) $x), (array) (socSetting('cm_valideurs') ?? [])), static fn ($x) => $x !== ''));
    if (!$liste) { return true; }
    $s = socSessionMarketingCharge();
    if ($s === null || !in_array((string) ($s['u'] ?? ''), $liste, true)) {
        throw new HttpError(403, 'Seules les personnes désignées dans Paramètres & connexions › Droits valident les publications du community manager.');
    }
    return true;
}

/** Une ligne de mar_sa_validation et son post, tels que l'écran les lit. */
function socCmPubValidationVue(array $v, ?array $post = null): array
{
    $post ??= socItem('posts', (string) $v['content_id']) ?? [];
    $mag = (string) (((array) ($post['shops'] ?? []))[0] ?? '');
    $s = $mag !== '' ? socShop($mag) : null;
    $ch = (array) ($post['ch'][$mag] ?? []);
    $echeance = substr((string) $v['echeance'], 0, 16);
    return ['contentId' => (string) $v['content_id'], 'statut' => (string) $v['statut'], 'libelle' => SOC_CMPUB_STATUTS[(string) $v['statut']] ?? (string) $v['statut'],
        'titre' => (string) ($post['title'] ?? ''), 'magasin' => ['id' => $mag, 'nom' => (string) ($s['name'] ?? $mag)],
        'reseaux' => array_values(array_filter(['fb' => !empty($ch['fb']) ? 'fb' : null, 'ig' => !empty($ch['ig']) ? 'ig' : null])),
        'echeance' => $echeance, 'echeanceLibelle' => socCmPubQuandLibelle($echeance), 'boost' => (int) $v['boost_centimes'],
        'campagneId' => $post['campaign'] ?? null, 'storyVideo' => $post['storyVideo'] ?? null, 'storyImg' => $post['storyImg'] ?? null,
        'filmId' => $post['filmId'] ?? null, 'conversationId' => $post['conversation'] ?? null, 'statutPost' => (string) ($post['status'] ?? ''),
        'demandeePar' => (string) $v['demandee_par'], 'demandeeLe' => (string) $v['demandee_le'],
        'decideePar' => $v['decidee_par'] !== null ? (string) $v['decidee_par'] : null, 'decideeLe' => $v['decidee_le'] !== null ? (string) $v['decidee_le'] : null,
        'motif' => $v['motif'] !== null ? (string) $v['motif'] : null];
}

/** Les validations d'un statut (en_attente par défaut ; `toutes`), la plus proche échéance d'abord ; 200 au plus. */
function socCmPubValidations(string $statut): array
{
    if ($statut !== 'toutes' && !isset(SOC_CMPUB_STATUTS[$statut])) { throw new HttpError(422, 'Statut inconnu : ' . implode(', ', array_keys(SOC_CMPUB_STATUTS)) . ' ou toutes.'); }
    $rows = $statut === 'toutes'
        ? Db::rows('SELECT * FROM mar_sa_validation ORDER BY echeance DESC LIMIT 200')
        : Db::rows('SELECT * FROM mar_sa_validation WHERE statut = ? ORDER BY echeance' . ($statut === 'en_attente' ? '' : ' DESC') . ' LIMIT 200', [$statut]);
    return array_map(static fn ($v) => socCmPubValidationVue($v), $rows);
}

/**
 * Décide d'une story soumise. Approuver : verrou sur la validation (deux clics, deux onglets : un seul passe, l'autre 409) ;
 * l'heure prévue passée → expirée, 409, rien n'est publié ni payé ; sinon le boost est engagé chez Troop (refusé : rien
 * n'est décidé), la validation approuvée, le post « Programmé » et mis dans la file. Refuser : motif obligatoire, le post
 * « Refusé ». Corriger : motif obligatoire, le post « Brouillon », la conversation rouverte à « Quand ? ».
 */
function socCmPubDecider(string $contentId, string $decision, string $motif = ''): array
{
    if (!in_array($decision, ['approuver', 'refuser', 'corriger'], true)) { throw new HttpError(404, 'Décision inconnue.'); }
    socCmPubValideur();
    $motif = mb_substr(trim($motif), 0, 500);
    if ($decision !== 'approuver' && $motif === '') {
        throw new HttpError(422, $decision === 'refuser' ? 'Dites pourquoi vous refusez : le community manager le lira.' : 'Dites quoi corriger : le community manager le lira.');
    }
    $qui = socCmPubAuteur();
    $pdo = Db::pdo();
    $pdo->beginTransaction();
    try {
        $v = Db::row('SELECT * FROM mar_sa_validation WHERE content_id = ? FOR UPDATE', [$contentId]);
        $post = $v !== null ? socItem('posts', $contentId) : null;
        if ($v === null || $post === null || ($post['origine'] ?? '') !== 'cm') { throw new HttpError(404, 'Publication introuvable.'); }
        if ($v['statut'] !== 'en_attente') { throw new HttpError(409, 'Déjà décidée : ' . mb_strtolower(SOC_CMPUB_STATUTS[$v['statut']] ?? $v['statut']) . '.'); }
        $now = date('Y-m-d H:i:s');
        $titre = (string) ($post['title'] ?? $contentId);
        if ($decision === 'approuver' && strtotime((string) $v['echeance']) <= time()) {
            Db::exec("UPDATE mar_sa_validation SET statut = 'expiree', decidee_par = NULL, decidee_le = ? WHERE content_id = ?", [$now, $contentId]);
            $post['status'] = 'Expiré';
            socItemPut('posts', $post);
            socUnqueue($contentId);
            $pdo->commit();
            socLog($qui, 'Community manager', '« ' . $titre . ' » expirée : approuvée après l’heure prévue, rien n’est publié');
            throw new HttpError(409, 'L’heure prévue est passée : rien n’est publié.');
        }
        $nouveau = ['approuver' => 'approuvee', 'refuser' => 'refusee', 'corriger' => 'a_corriger'][$decision];
        if ($decision === 'approuver') {
            $boost = (int) $v['boost_centimes'];
            if ($boost > 0) {
                $plan = socCmPubBoostJours($boost);
                if ($plan === null) { throw new HttpError(422, 'Le boost ne se répartit pas en jours égaux de ' . socCmPubEuros(SOC_CMPUB_BOOST_JOUR) . ' au plus.'); }
                [$jours, $parJour] = $plan;
                // Troop compte la pub dans le budget du mois du magasin (402 au-delà) ; la même référence ne se compte pas deux fois.
                socPpEngager((string) ((array) $post['shops'])[0], $contentId, $titre, ['n' => $parJour * 100 + $jours, 'nom' => 'Boost de la story',
                    'montre' => $boost / 100, 'reel' => $boost / 100, 'jours' => $jours, 'rayon' => SOC_CMPUB_BOOST_RAYON], ['name' => socUser()]);
                $post['pub'] = true;
            }
            $post['status'] = 'Programmé';
        } elseif ($decision === 'refuser') {
            $post['status'] = 'Refusé';
        } else {
            $post['status'] = 'Brouillon';
            $cr = Db::row('SELECT * FROM mar_sa_cm_conversation WHERE id = ? FOR UPDATE', [(string) ($post['conversation'] ?? '')]);
            if ($cr !== null) {
                $c = socCmPubLigne($cr);
                unset($c['reponses']['quand']);
                $c['statut'] = 'en_cours';
                $c['contexte']['correction'] = $motif;
                socCmPubEcrire($c);
            }
        }
        Db::exec('UPDATE mar_sa_validation SET statut = ?, decidee_par = ?, decidee_le = ?, motif = ? WHERE content_id = ?',
            [$nouveau, $qui, $now, $motif !== '' ? $motif : null, $contentId]);
        $post['validation'] = ['statut' => $nouveau, 'motif' => $motif !== '' ? $motif : null, 'le' => $now];
        socItemPut('posts', $post);
        if ($decision === 'approuver') { socQueue($post); } else { socUnqueue($contentId); }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        throw $e;
    }
    socLog($qui, 'Community manager', '« ' . $titre . ' » ' . ['approuver' => 'approuvée', 'refuser' => 'refusée', 'corriger' => 'à corriger'][$decision]
        . ($motif !== '' ? ' : ' . $motif : '') . ($decision === 'approuver' ? ', programmée pour ' . socCmPubQuandLibelle(substr((string) $v['echeance'], 0, 16)) : ''));
    return socCmPubValidationVue(Db::row('SELECT * FROM mar_sa_validation WHERE content_id = ?', [$contentId]), $post);
}

/** Les stories en attente dont l'heure prévue est passée : expirées, rien publié ni payé (cron). Rend combien. */
function socCmPubExpirer(): int
{
    $n = 0;
    foreach (Db::rows("SELECT content_id FROM mar_sa_validation WHERE statut = 'en_attente' AND echeance <= ?", [date('Y-m-d H:i:s')]) as $r) {
        $id = (string) $r['content_id'];
        $pdo = Db::pdo();
        $pdo->beginTransaction();
        try {
            $v = Db::row('SELECT * FROM mar_sa_validation WHERE content_id = ? FOR UPDATE', [$id]);
            if ($v === null || $v['statut'] !== 'en_attente' || strtotime((string) $v['echeance']) > time()) { $pdo->commit(); continue; }
            Db::exec("UPDATE mar_sa_validation SET statut = 'expiree', decidee_le = ? WHERE content_id = ?", [date('Y-m-d H:i:s'), $id]);
            $post = socItem('posts', $id);
            if ($post !== null) { $post['status'] = 'Expiré'; $post['validation'] = ['statut' => 'expiree', 'motif' => null, 'le' => date('Y-m-d H:i:s')]; socItemPut('posts', $post); }
            socUnqueue($id);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            throw $e;
        }
        socLog('Système', 'Community manager', '« ' . ($post['title'] ?? $id) . ' » expirée : pas validée avant l’heure prévue, rien n’est publié');
        $n++;
    }
    return $n;
}

/** Vrai si un post du community manager peut partir : sa validation est approuvée. Les autres posts : toujours. */
function socCmPubPeutPartir(?array $post): bool
{
    if ($post === null || ($post['origine'] ?? '') !== 'cm') { return true; }
    $v = Db::row('SELECT statut FROM mar_sa_validation WHERE content_id = ?', [(string) $post['id']]);
    return $v !== null && $v['statut'] === 'approuvee';
}

/* --- suivi et relevés J+1 / J+7 ------------------------------------------------------------------ */

const SOC_CMPUB_RELEVES = [1, 7];

/** Le compte du calendrier (`fb:<page>` / `ig:<compte>`) d'une ligne de file publiée, ou null. */
function socCmPubCompte(array $pub, ?array $post): ?string
{
    $fb = str_starts_with((string) $pub['canal'], 'fb');
    $sid = (string) $pub['shop_id'];
    $s = $sid === 'marque' ? ($fb ? socBrand() : ($post !== null ? socIgCompteReseau($post) : null)) : socShop($sid);
    $id = (string) ($s['ids'][$fb ? 'page_id' : 'instagram_user_id'] ?? '');
    return $id !== '' ? ($fb ? 'fb:' : 'ig:') . $id : null;
}

/**
 * Le relevé d'une publication : les chiffres de Meta (socCalStats, la publication et son compte) et la pub du post (sur la
 * ligne Facebook seulement : une pub par post). Ce que Meta ne rend pas reste null, avec son motif ; rien n'est estimé.
 */
function socCmPubMesurer(array $pub): array
{
    $post = socItem('posts', (string) $pub['content_id']);
    $fb = str_starts_with((string) $pub['canal'], 'fb');
    $out = ['portee' => null, 'interactions' => null, 'clics' => null, 'depense' => null, 'motif' => null, 'brut' => null];
    $compte = socCmPubCompte($pub, $post);
    $mid = (string) ($pub['meta_id'] ?? '');
    try {
        if ($compte === null || $mid === '') { throw new RuntimeException('publication ou compte inconnu'); }
        $st = socCalStats(($fb ? 'mfb-' : 'mig-') . $mid, $compte);
        $out['brut'] = $st;
        $out['portee'] = $st['personnes'];
        $out['clics'] = $st['clics'];
        $parts = array_filter([$st['reactions'], $st['commentaires'], $st['partages']], static fn ($x) => $x !== null);
        $out['interactions'] = $st['interactions'] ?? ($parts ? array_sum($parts) : null);
        $out['motif'] = $st['motif'];
    } catch (Throwable $e) {
        $out['motif'] = 'chiffres illisibles : ' . $e->getMessage();
    }
    if ($fb && ($pv = socPpVue((string) $pub['content_id'])) !== null && $pv['statut'] === 'lancee') { $out['depense'] = (int) round($pv['montant'] * 100); }
    return $out;
}

/**
 * Les relevés dus : chaque ligne publiée d'une story du community manager, à J+1 puis J+7 de sa publication (la ligne de file
 * publiée garde son heure dans `maj_le`), une fois (`INSERT IGNORE` sur publication et jour). Au cron. Rend combien.
 */
function socCmPubReleves(int $max = 40): int
{
    $n = 0;
    $rows = Db::rows("SELECT p.* FROM mar_sa_publication p JOIN mar_sa_validation v ON v.content_id = p.content_id
                      WHERE p.statut = 'publie' AND p.maj_le <= ? AND p.maj_le >= ? ORDER BY p.maj_le LIMIT 500",
        [date('Y-m-d H:i:s', time() - 86400), date('Y-m-d H:i:s', time() - 30 * 86400)]);
    foreach ($rows as $pub) {
        foreach (SOC_CMPUB_RELEVES as $jour) {
            if ($n >= $max) { return $n; }
            if (strtotime((string) $pub['maj_le']) + $jour * 86400 > time()) { continue; }
            if (Db::row('SELECT id FROM mar_sa_releve WHERE publication_id = ? AND jour = ?', [(int) $pub['id'], $jour]) !== null) { continue; }
            $m = socCmPubMesurer($pub);
            $n += Db::exec('INSERT IGNORE INTO mar_sa_releve (publication_id, jour, releve_le, portee, interactions, clics, depense_centimes, motif, brut) VALUES (?,?,?,?,?,?,?,?,?)',
                [(int) $pub['id'], $jour, date('Y-m-d H:i:s'), $m['portee'], $m['interactions'], $m['clics'], $m['depense'],
                 $m['motif'] !== null ? mb_substr((string) $m['motif'], 0, 300) : null, json_encode($m['brut'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
        }
    }
    return $n;
}

/** Des relevés (lignes de mar_sa_releve) d'un même jour → {portee, interactions, clics, depenseCentimes, motif}, ou null. */
function socCmPubReleveVue(array $lignes): ?array
{
    if (!$lignes) { return null; }
    $somme = static function (string $col) use ($lignes): ?int {
        $v = array_filter(array_column($lignes, $col), static fn ($x) => $x !== null);
        return $v ? array_sum(array_map('intval', $v)) : null;
    };
    $motifs = array_values(array_unique(array_filter(array_map(static fn ($l) => $l['motif'] !== null ? (string) $l['motif'] : '', $lignes))));
    return ['portee' => $somme('portee'), 'interactions' => $somme('interactions'), 'clics' => $somme('clics'), 'depenseCentimes' => $somme('depense_centimes'),
        'motif' => $motifs ? implode(' · ', $motifs) : null, 'le' => max(array_column($lignes, 'releve_le'))];
}

/** Le suivi d'une story : sa validation, chaque canal (publié, en attente, en échec et pourquoi), ses relevés J+1 et J+7. */
function socCmPubSuivi(string $contentId): array
{
    $v = Db::row('SELECT * FROM mar_sa_validation WHERE content_id = ?', [$contentId]);
    $post = $v !== null ? socItem('posts', $contentId) : null;
    if ($v === null || $post === null) { throw new HttpError(404, 'Publication introuvable.'); }
    $canaux = []; $parJour = [1 => [], 7 => []];
    foreach (Db::rows('SELECT * FROM mar_sa_publication WHERE content_id = ? ORDER BY canal, shop_id', [$contentId]) as $p) {
        $sid = (string) $p['shop_id'];
        $nom = $sid === 'marque' ? (str_starts_with((string) $p['canal'], 'ig') ? 'Instagram du réseau' : 'Page de la marque') : (string) (socShop($sid)['name'] ?? $sid);
        $rel = [];
        foreach (Db::rows('SELECT * FROM mar_sa_releve WHERE publication_id = ?', [(int) $p['id']]) as $r) { $rel[(int) $r['jour']] = $r; $parJour[(int) $r['jour']][] = $r; }
        $canaux[] = ['canal' => (string) $p['canal'], 'libelle' => socCanalNom((string) $p['canal']) . ' · ' . $nom, 'magasin' => $sid, 'statut' => (string) $p['statut'],
            'erreur' => $p['erreur'] !== null && $p['statut'] === 'echec' ? (string) $p['erreur'] : null,
            'code' => $p['statut'] === 'echec' && $p['code_erreur'] !== null ? (int) $p['code_erreur'] : null,
            'le' => (string) ($p['statut'] === 'publie' || $p['statut'] === 'echec' ? $p['maj_le'] : $p['prevue_le']), 'essais' => (int) $p['essais'],
            'releves' => ['j1' => isset($rel[1]) ? socCmPubReleveVue([$rel[1]]) : null, 'j7' => isset($rel[7]) ? socCmPubReleveVue([$rel[7]]) : null]];
    }
    return ['validation' => socCmPubValidationVue($v, $post), 'canaux' => $canaux, 'pub' => socPpVue($contentId),
        'releves' => ['j1' => socCmPubReleveVue($parJour[1]), 'j7' => socCmPubReleveVue($parJour[7])]];
}

/**
 * Les relevés J+7 des stories rattachées à une campagne, par magasin, dans les unités de socResultsSync : {spend (euros),
 * reach, clicks, eng}. Une ligne `marque` (Instagram du réseau) compte pour le magasin du post.
 */
function socCmPubRelevesCampagne(string $campagneId): array
{
    $out = [];
    $rows = Db::rows("SELECT p.shop_id, p.content_id, r.portee, r.interactions, r.clics, r.depense_centimes FROM mar_sa_releve r
                      JOIN mar_sa_publication p ON p.id = r.publication_id JOIN mar_sa_content c ON c.id = p.content_id
                      JOIN mar_sa_validation v ON v.content_id = c.id WHERE c.campagne_id = ? AND r.jour = 7", [$campagneId]);
    foreach ($rows as $r) {
        $sid = (string) $r['shop_id'];
        if ($sid === 'marque') { $sid = (string) (((array) (socItem('posts', (string) $r['content_id'])['shops'] ?? []))[0] ?? 'marque'); }
        $m = $out[$sid] ?? ['spend' => 0.0, 'reach' => 0, 'clicks' => 0, 'eng' => 0];
        $m['spend'] += (int) $r['depense_centimes'] / 100;
        $m['reach'] += (int) $r['portee']; $m['clicks'] += (int) $r['clics']; $m['eng'] += (int) $r['interactions'];
        $out[$sid] = $m;
    }
    return $out;
}
