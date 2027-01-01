<?php
declare(strict_types=1);

/**
 * Le community manager de Troop dans « Créer un post » de l'espace franchisé (04/12/2026).
 *
 * Sam : « il me faut un vrai agent Troop community manager avec ses humeurs et compagnie dans l'assistant de création
 * de post » ; « l'assistant doit demander combien de posts générer, pour quels jours, clic sur le calendrier (avec un
 * max de 3 semaines) » ; puis les choix : son cerveau vit dans Troop (consultant_BO, `trooper/src/boutiques.php`),
 * 100 € par boutique et par mois (montrés ; le coût réel en est une part, réglée dans Troop), les règles du modèle, la
 * voix et l'écrit, et « pas de validation réseau si fait par Trooper ou par modèle » (sfValidationDecision).
 *
 * Le module parle à Troop de SERVEUR À SERVEUR (`/trooper/api/boutique.php`, jeton de service des portails
 * `erp_jeton_service`, en-tête X-Service-Token), pour la boutique de la session et elle seule. Il lui donne ce qu'il
 * faut pour proposer — les règles du réseau, les modèles ouverts, le catalogue de la boutique, ce qui est déjà prévu,
 * ses derniers posts, sa semaine — puis relit chaque proposition contre ces règles avant de la montrer. Programmer
 * passe ensuite par `POST /franchise/posts`, comme un post fait pas à pas : toutes les règles du calendrier s'y
 * appliquent encore.
 *
 *   GET  /franchise/assistant                 son humeur, son portrait, sa phrase, le budget du mois, le calendrier
 *                                             des trois semaines (jours ouverts, places par semaine)
 *   POST /franchise/assistant/propositions    {genre: proposer, jours, idee} | {genre: message, message, propositions}
 *                                             | {genre: autre, jour, propositions} → sa phrase et ses propositions
 *   POST /franchise/assistant/voix            sa dernière phrase, dite (mp3 en base64)
 *   POST /franchise/assistant/ecoute          {audio (base64), type} → {texte} : la dictée
 *   GET  /franchise/assistant/audit           l'audit Google de la boutique (Fiche, Classement, Avis) et ses gestes, écrit
 *                                             par Troop sur les faits du serveur, gardé 24 h (`relire=1` : refait) —
 *                                             src/auditgoogle.php
 */

const SF_CM_POSTS_MAX = 9;
const SF_CM_JOURS = 21;
const SF_CM_AUDIO_MAX = 4 * 1024 * 1024;

/*
 * Le brief des posts (10/12/2026, maquette consultant_BO panel/docs/maquettes/assistant-cm-brief, Sam : « Code avec les
 * recos », puis « Six modèles en 4:5 ») : avant de proposer, le community manager du dashboard demande le but, les
 * produits (la gamme en cours, les campagnes du réseau), avec ou sans prix, une promotion, combien et quand, et le style.
 * Le brief arrive ici avec la demande ; il borne ce que Troop voit (les modèles, le catalogue) et chaque proposition est
 * relue contre lui (`sfCmNormaliser`). Le prix retiré l'est du visuel (`sansPrix`, src/visuel_affiche.php) et du texte du
 * modèle (`sfSansPrix`), jusqu'à la publication.
 */
const SF_CM_BUTS = ['venir' => 'faire venir du monde en magasin', 'vendre' => 'vendre plus d’un produit', 'promo' => 'faire connaître une promotion',
    'gamme' => 'montrer la gamme du moment', 'evenement' => 'annoncer un événement', 'calme' => 'remplir les jours calmes'];
/** Les modèles de dessin que chaque but préfère, dans l'ordre où l'agent les alterne. */
const SF_CM_STYLES_BUT = ['venir' => ['vitrine', 'rdv', 'etiquette', 'plein'], 'vendre' => ['plein', 'prix', 'vitrine', 'mot', 'deux-tons'],
    'promo' => ['promotion', 'prix', 'vitrine'], 'gamme' => ['selection', 'vitrine', 'deux-tons'], 'evenement' => ['rdv'],
    'calme' => ['vitrine', 'mot', 'etiquette', 'plein']];
const SF_CM_BRIEF_PRODUITS_MAX = 40;
const SF_CM_BRIEFS_MAX = 12;
/** Les modèles de brief du réseau quand le réglage `cm_briefs` n'en dit pas (la maquette validée). */
const SF_CM_BRIEFS_DEFAUT = [
    ['id' => 'weekend', 'nom' => 'Le week-end en magasin', 'brief' => ['but' => 'venir', 'produits' => [], 'prix' => false, 'promo' => 'non', 'semaines' => 2, 'rythme' => 2, 'styles' => []]],
    // « La promo de la semaine » (−15 %) jusqu'au 11/12/2026 : une remise inventée. Il prend ce que TF Buddy a (`reseau`).
    ['id' => 'promo-semaine', 'nom' => 'Les promos du réseau', 'brief' => ['but' => 'promo', 'produits' => [], 'prix' => true, 'promo' => 'reseau', 'semaines' => 1, 'rythme' => 3, 'styles' => []]],
    ['id' => 'gamme', 'nom' => 'La gamme du moment', 'brief' => ['but' => 'gamme', 'produits' => [], 'prix' => true, 'promo' => 'non', 'semaines' => 2, 'rythme' => 2, 'styles' => []]],
    ['id' => 'jours-calmes', 'nom' => 'Les jours calmes', 'brief' => ['but' => 'calme', 'produits' => [], 'prix' => false, 'promo' => 'non', 'semaines' => 3, 'rythme' => 2, 'styles' => []]],
    ['id' => 'evenement', 'nom' => 'Un événement', 'brief' => ['but' => 'evenement', 'produits' => [], 'prix' => false, 'promo' => 'non', 'semaines' => 1, 'rythme' => 3, 'styles' => ['rdv']]],
    ['id' => 'mot', 'nom' => 'Le mot du boulanger', 'brief' => ['but' => 'vendre', 'produits' => [], 'prix' => false, 'promo' => 'non', 'semaines' => 2, 'rythme' => 1, 'styles' => ['mot', 'plein']]],
];

/** L'entrée des boutiques de Troop. */
final class TroopCm
{
    /** @var null|callable(array $corps): array{0:int,1:array} — remplacé par la recette */
    public static $transport = null;

    public static function url(): string
    {
        return (string) (socSetting('troop_boutiques_api') ?: 'http://127.0.0.1/trooper/api/boutique.php');
    }

    /** POST JSON ; rend [code HTTP, réponse décodée]. */
    public static function appeler(array $corps, int $delai = 150): array
    {
        if (self::$transport) { return (self::$transport)($corps); }
        $jeton = socJetonService();
        if ($jeton === '') { throw new HttpError(503, 'Le community manager n’est pas joignable : jeton de service absent (erp_cles « erp_jeton_service »).'); }
        $ch = curl_init(self::url());
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_POSTFIELDS => json_encode($corps, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), CURLOPT_TIMEOUT => $delai, CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_HTTPHEADER => ['Accept: application/json', 'Content-Type: application/json', 'User-Agent: social', 'X-Trooper: 1', 'X-Service-Token: ' . $jeton]]);
        $txt = curl_exec($ch);
        $code = $txt === false ? 0 : (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($txt === false) { throw new HttpError(502, 'Le community manager ne répond pas (' . $err . ').'); }
        $j = json_decode((string) $txt, true);
        return [$code, is_array($j) ? $j : []];
    }

    /** La réponse de Troop, ou l'erreur à montrer : budget épuisé (402), trop de voix (429), demande refusée (422). */
    public static function exiger(array $rep): array
    {
        [$code, $d] = $rep;
        if ($code >= 200 && $code < 300) { return $d; }
        $msg = trim((string) ($d['erreur'] ?? ''));
        throw match (true) {
            $code === 402, $code === 429 => new HttpError($code, $msg !== '' ? $msg : 'Le community manager a atteint sa limite.'),
            $code === 422 => new HttpError(422, $msg !== '' ? $msg : 'Demande refusée par le community manager.'),
            $code === 401 => new HttpError(502, 'Le community manager refuse le module (jeton de service).'),
            default => new HttpError(502, 'Le community manager n’a pas pu répondre' . ($msg !== '' ? ' : ' . $msg : '.')),
        };
    }
}

function sfCmRoute(string $method, string $path, string $shop): array
{
    if ($method === 'GET' && $path === '/franchise/assistant') { return [200, sfCmEtat($shop)]; }
    if ($method === 'GET' && $path === '/franchise/assistant/audit') { return [200, sfAgAudit($shop, !empty($_GET['relire']))]; }
    if ($method === 'POST' && $path === '/franchise/assistant/propositions') { return [200, sfCmProposer($shop, body())]; }
    // L'éditeur unique, bloqué sur le magasin de la session (17/12/2026, src/assistantmagasin.php).
    if (($r = sfCmEdRoute($method, $path, $shop)) !== null) { return $r; }
    if ($method === 'POST' && $path === '/franchise/assistant/voix') {
        $d = TroopCm::exiger(TroopCm::appeler(['op' => 'voix'] + sfCmQui($shop, false), 60));
        return [200, ['audio' => (string) ($d['audio'] ?? '')]];
    }
    if ($method === 'POST' && $path === '/franchise/assistant/ecoute') {
        $b = body();
        $audio = (string) ($b['audio'] ?? '');
        if ($audio === '' || strlen($audio) > SF_CM_AUDIO_MAX * 4 / 3 + 8) { throw new HttpError(422, 'Enregistrement vide ou trop long.'); }
        $type = preg_match('#^audio/[\w.+-]{1,30}(;[\w=.\-]{1,40})?$#', (string) ($b['type'] ?? '')) ? (string) $b['type'] : 'audio/webm';
        $d = TroopCm::exiger(TroopCm::appeler(['op' => 'ecoute', 'audio' => $audio, 'type' => $type] + sfCmQui($shop, false), 60));
        return [200, ['texte' => mb_substr(trim((string) ($d['texte'] ?? '')), 0, 800)]];
    }
    throw new HttpError(404, 'route inconnue');
}

/** Qui demande : le client du socle Trooper, la boutique (son id, son nom, sa ville) et, au besoin, sa semaine. */
function sfCmQui(string $shop, bool $semaine = true): array
{
    $s = socShop($shop) ?? throw new HttpError(404, 'boutique inconnue');
    $nom = (string) $s['name'];
    $ville = trim((string) preg_replace('/^.*\s[-–]\s/u', '', $nom));
    $out = ['client' => (string) (socSetting('troop_client') ?: 'atelier-by'), 'boutique' => ['id' => (string) $s['id'], 'nom' => $nom, 'ville' => $ville !== '' ? $ville : $nom]];
    if ($semaine) { $out['semaine'] = sfCmSemaine($shop); }
    return $out;
}

/**
 * Sa semaine, telle que la jauge du community manager de Troop la lit (le bilan : posts PUBLIÉS sur 7 jours, à traiter,
 * en retard, note Google), et les posts de la boutique programmés cette semaine.
 */
function sfCmSemaine(string $shop): array
{
    $r = sfRegles();
    $out = ['quota' => (int) $r['quotaSemaine'], 'programmes' => sfQuotaUtilise($shop, date('Y-m-d'))];
    try {
        foreach ((array) (socBilan()['lignes'] ?? []) as $l) {
            if ((string) ($l['id'] ?? '') !== $shop) { continue; }
            $out += ['posts' => (int) ($l['posts'] ?? 0), 'aTraiter' => (int) ($l['aTraiter'] ?? 0), 'enRetard' => (int) ($l['enRetard'] ?? 0)];
            if (is_numeric($l['note'] ?? null)) { $out['note'] = round((float) $l['note'], 2); }
        }
    } catch (Throwable $e) { /* sans le bilan : le compteur de la semaine seul */ }
    return $out;
}

/** Son état pour l'écran ; Troop injoignable, l'écran le dit et garde le pas-à-pas. */
function sfCmEtat(string $shop): array
{
    $cal = sfCmCalendrier($shop);
    // Le magasin de l'éditeur (17/12/2026, src/assistantmagasin.php) : son nom de Page, sa langue, sa Page Facebook.
    $base = ['calendrier' => $cal, 'postsMax' => SF_CM_POSTS_MAX, 'magasin' => sfCmEdMagasin($shop)];
    try {
        $d = TroopCm::exiger(TroopCm::appeler(['op' => 'etat'] + sfCmQui($shop), 30));
    } catch (HttpError $e) {
        return ['disponible' => false, 'erreur' => $e->getMessage()] + $base;
    }
    return ['disponible' => true] + sfCmTroop($d) + ['voix' => !empty($d['voix'])] + $base;
}

/** Ce que l'écran montre de Troop : humeur, portrait (image SVG), phrase, budget du mois (montré). */
function sfCmTroop(array $d): array
{
    $h = (array) ($d['humeur'] ?? []);
    $b = (array) ($d['budget'] ?? []);
    $svg = (string) ($d['portrait'] ?? '');
    return [
        'humeur' => ['n' => max(1, min(5, (int) ($h['n'] ?? 3))), 'libelle' => (string) ($h['libelle'] ?? ''), 'mesure' => !empty($h['mesure'])],
        'portrait' => str_starts_with(ltrim($svg), '<svg') || str_starts_with(ltrim($svg), '<?xml') ? 'data:image/svg+xml;base64,' . base64_encode($svg) : null,
        'phrase' => (string) ($d['phrase'] ?? ''),
        'budget' => ['mois' => (string) ($b['mois'] ?? date('Y-m')), 'budget' => (float) ($b['budget'] ?? 0), 'depense' => (float) ($b['depense'] ?? 0),
            'pct' => (int) ($b['pct'] ?? 0), 'epuise' => !empty($b['epuise'])],
    ];
}

/**
 * L'heure d'un post ce jour-là : celle voulue (11:00 sinon), dans la plage du réseau, et assez tôt avant (le délai).
 * Les posts de l'agent (sfCmNormaliser) et ceux faits d'une affiche (sfAbAffiche) suivent la même règle.
 */
function sfCmHeure(string $jour, string $voulue): string
{
    $r = sfRegles();
    $h = preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $voulue) ? $voulue : '11:00';
    $h = max($r['heureMin'], min($r['heureMax'], $h));
    $tot = time() + $r['delaiMinHeures'] * 3600;
    if (strtotime($jour . ' ' . $h) < $tot) {
        $q = (int) ceil(($tot - strtotime($jour . ' 00:00')) / 900) * 900;
        $h = $q >= 86400 ? $r['heureMax'] : max($r['heureMin'], min($r['heureMax'], sprintf('%02d:%02d', intdiv($q, 3600), intdiv($q % 3600, 60))));
    }
    return $h;
}

/**
 * Les trois semaines du calendrier : chaque jour ouvert ou non (et pourquoi), ce qui y est déjà prévu, et les places
 * qui restent dans chaque semaine (quota du réseau moins les posts de la boutique déjà programmés).
 */
function sfCmCalendrier(string $shop): array
{
    $r = sfRegles();
    $jours = []; $places = [];
    $prevus = [];
    foreach (sfCmPrevus($shop, date('Y-m-d'), date('Y-m-d', strtotime('+' . SF_CM_JOURS . ' days'))) as $p) { $prevus[$p['jour']] = ($prevus[$p['jour']] ?? 0) + 1; }
    for ($i = 0; $i <= SF_CM_JOURS; $i++) {
        $d = date('Y-m-d', strtotime('+' . $i . ' days'));
        $l = sfLundi($d);
        $places[$l] ??= max(0, (int) $r['quotaSemaine'] - sfQuotaUtilise($shop, $d));
        $raison = match (true) {
            strtotime($d . ' ' . $r['heureMax']) < time() + $r['delaiMinHeures'] * 3600 => 'trop proche',
            strtotime($d . ' ' . $r['heureMin']) > time() + $r['horizonJours'] * 86400 => 'trop loin',
            !in_array((int) date('w', strtotime($d)), $r['jours'], true) => 'fermé par le réseau',
            $places[$l] < 1 => 'quota de la semaine atteint',
            default => null,
        };
        $jours[] = ['jour' => $d, 'ouvert' => $raison === null, 'raison' => $raison, 'prevus' => $prevus[$d] ?? 0];
    }
    return ['jours' => $jours, 'places' => $places, 'quota' => (int) $r['quotaSemaine'], 'heureMin' => $r['heureMin'], 'heureMax' => $r['heureMax']];
}

/** Ce qui est prévu pour la boutique entre deux jours : ses posts et ceux du réseau qu'elle voit (refusés exclus). */
function sfCmPrevus(string $shop, string $du, string $au): array
{
    $r = sfRegles();
    $out = [];
    foreach (socItems('posts') as $p) {
        if (!empty($p['dark']) || !empty($p['refus']) || ($p['status'] ?? '') === 'Brouillon') { continue; }
        $j = (string) ($p['date'] ?? '');
        if ($j < $du || $j > $au) { continue; }
        $ids = ($p['shops'] ?? null) === 'all' ? array_column(socReseau(), 'id') : array_map('strval', (array) ($p['shops'] ?? []));
        if (!in_array($shop, array_map('strval', $ids), true)) { continue; }
        $propre = ($p['origin'] ?? '') === 'franchise';
        if (!$propre && (!$r['voirReseau'] || !in_array((string) ($p['status'] ?? ''), ['Programmé', 'Publié'], true))) { continue; }
        $out[] = ['jour' => $j, 'heure' => (string) ($p['time'] ?? ''), 'qui' => $propre ? 'boutique' : 'réseau', 'titre' => mb_substr((string) ($p['title'] ?? ''), 0, 100)];
    }
    usort($out, static fn ($a, $b) => [$a['jour'], $a['heure']] <=> [$b['jour'], $b['heure']]);
    return $out;
}

/**
 * Les modèles qu'il peut prendre : ouverts, sur un canal ouvert, sans photo à déposer par le gérant. Pas celui de
 * Trooper (`fp-trooper`) : son visuel est dessiné par l'écran « Avec Trooper », il n'a rien à remplir. « La gamme »
 * (`fp-gamme`, 10/12/2026) seulement si on le demande : il ne sert qu'aux posts prêts du dashboard (src/agentboutique.php),
 * jamais aux propositions de Troop.
 */
function sfCmModeles(bool $avecGamme = false): array
{
    $r = sfRegles();
    return array_values(array_filter(sfModeles(true), static fn ($m) => empty($m['trooper']) && ($avecGamme || !sfModeleDuDashboard($m))
        && ((!empty($m['fb']) && $r['fb']) || (!empty($m['ig']) && $r['ig'] && !socIgUnique()))
        && ($m['photo'] ?? 'catalogue') !== 'upload'));
}

/**
 * Les modèles sans promotion propre (11/12/2026, Sam : « ne pas inventer de promotions ») : ni remise, ni offre, ni prix
 * promotionnel à remplir. Une promotion ne vient que de TF Buddy (`_api`, `_menu`, le brief).
 */
function sfCmSansPromoPropre(array $modeles): array
{
    return array_values(array_filter($modeles, static fn ($m) => (string) ($m['promo']['kind'] ?? 'aucune') === 'aucune'));
}

/** Ce que Troop lit pour proposer (il ne voit rien d'autre de la boutique). */
function sfCmContexte(string $shop, ?array $brief = null): array
{
    $r = sfRegles();
    $modeles = array_map(static fn ($m) => [
        'id' => (string) $m['id'], 'nom' => (string) ($m['name'] ?? ''), 'type' => (string) ($m['type'] ?? ''), 'produit' => (string) ($m['product'] ?? 'aucun'),
        'promo' => ['kind' => (string) ($m['promo']['kind'] ?? 'aucune'), 'min' => (int) ($m['promo']['min'] ?? 5), 'max' => min((int) ($m['promo']['max'] ?? 30), (int) $r['remiseMax']),
            'offres' => array_values(array_map('strval', (array) ($m['promo']['offres'] ?? [])))],
        'periode' => !empty($m['period']), 'libre' => (int) ($m['free'] ?? 0), 'texte' => (string) ($m['text'] ?? ''),
    ], $brief !== null ? sfCmModelesBrief($brief) : sfCmSansPromoPropre(sfCmModeles()));
    $cat = sfCatalogue($shop);
    // Le brief : ses produits seuls (un événement n'en a pas).
    if ($brief !== null) { $cat = array_values(array_filter($cat, static fn ($p) => in_array((string) $p['id'], $brief['produits'], true))); }
    usort($cat, static fn ($a, $b) => (int) empty($a['photo']) <=> (int) empty($b['photo']));
    $recents = array_values(array_filter(array_map(static fn ($p) => ['jour' => (string) ($p['date'] ?? ''), 'titre' => mb_substr((string) ($p['title'] ?? ''), 0, 100)],
        array_filter(socItems('posts'), static fn ($p) => ($p['origin'] ?? '') === 'franchise' && in_array($shop, array_map('strval', (array) ($p['shops'] ?? [])), true)
            && empty($p['refus']) && (string) ($p['date'] ?? '') < date('Y-m-d') && (string) ($p['date'] ?? '') >= date('Y-m-d', strtotime('-45 days'))))));
    usort($recents, static fn ($a, $b) => strcmp($b['jour'], $a['jour']));
    return [
        'regles' => ['heureMin' => $r['heureMin'], 'heureMax' => $r['heureMax'], 'delaiMinHeures' => (int) $r['delaiMinHeures'], 'remiseMax' => (int) $r['remiseMax'],
            'promoDureeMax' => (int) $r['promoDureeMax'], 'quotaSemaine' => (int) $r['quotaSemaine']],
        'modeles' => $modeles,
        'catalogue' => array_map(static fn ($p) => ['id' => (string) $p['id'], 'nom' => (string) $p['name'], 'prix' => (string) $p['price'], 'gamme' => (string) ($p['gamme'] ?? ''),
            'photo' => !empty($p['photo'])], array_slice($cat, 0, 200)),
        'prevus' => sfCmPrevus($shop, date('Y-m-d'), date('Y-m-d', strtotime('+' . (SF_CM_JOURS + 1) . ' days'))),
        'recents' => array_slice($recents, 0, 12),
    ];
}

/** Une proposition de l'écran (camelCase), dans la forme de Troop. */
function sfCmVersTroop(array $p): array
{
    return array_filter(['jour' => (string) ($p['jour'] ?? ''), 'heure' => (string) ($p['heure'] ?? ''), 'modele' => (string) ($p['modele'] ?? ''),
        'produit' => $p['produit'] ?? null, 'remise' => $p['remise'] ?? null, 'offre' => $p['offre'] ?? null, 'prix_promo' => $p['prixPromo'] ?? null,
        'du' => $p['du'] ?? null, 'au' => $p['au'] ?? null, 'phrase' => $p['phrase'] ?? null, 'idee' => mb_substr((string) ($p['idee'] ?? ''), 0, 200),
        'fond' => is_string($p['fond'] ?? null) ? $p['fond'] : null,
        // La mise en page (10/12/2026 ; `style` du brief, même liste), les produits de « La gamme », ceux d'une sélection et
        // le prix retiré (11/12/2026) : relus par sfCmNormaliser.
        'mise' => is_string($p['mise'] ?? $p['style'] ?? null) ? (string) ($p['mise'] ?? $p['style']) : null,
        'produits' => is_array($p['produits'] ?? null) ? array_values(array_map('strval', array_filter($p['produits'], 'is_scalar'))) : null,
        'autres' => is_array($p['autres'] ?? null) && $p['autres'] ? array_slice(array_values(array_map('strval', array_filter($p['autres'], 'is_scalar'))), 0, 3) : null,
        // La phrase d'une sélection (12/12/2026, maquette posts-phrase-produits) : relue par sfCmPhrase, jamais prise telle quelle.
        'phrase_selection' => is_string($p['phraseSelection'] ?? $p['phrase_selection'] ?? null) ? mb_substr(trim((string) ($p['phraseSelection'] ?? $p['phrase_selection'])), 0, 120) : null,
        'sans_prix' => !empty($p['sansPrix'] ?? $p['sans_prix'] ?? false) ? true : null,
        // Un post avec une promotion qui offre un autre produit (12/12/2026, maquette promo-cadeau-produit) : sans la photo
        // du cadeau, sans la pastille — deux choix sous le post, allumés par défaut.
        'sans_cadeau' => !empty($p['sansCadeau'] ?? $p['sans_cadeau'] ?? false) ? true : null,
        'sans_pastille' => !empty($p['sansPastille'] ?? $p['sans_pastille'] ?? false) ? true : null,
        // L'événement du plan du mois (12/12/2026) : ses quatre champs, relus par sfCmEvenement.
        'evenement' => is_array($p['evenement'] ?? null) ? array_intersect_key($p['evenement'], array_flip(['quoi', 'jour', 'de', 'a', 'phrase'])) : null,
        // La carte du post (18/12/2026, maquette docs/maquettes/carte-post-textes-animation) : les textes changés de chaque
        // magasin, la place du texte, le modèle d'animation ; relus par sfCmNormaliser.
        'textes' => is_array($p['textes'] ?? null) ? $p['textes'] : null,
        'position' => is_string($p['position'] ?? null) ? $p['position'] : null,
        'anime' => is_string($p['anime'] ?? null) ? $p['anime'] : null,
        // Le fond de film (01/01/2027, §9.2) : le média de la médiathèque — l'instant choisi —
        // qui sert de fond au visuel. Un identifiant, jamais une image : l'image est versée une fois.
        'fond_film' => (int) ($p['fondFilm'] ?? $p['fond_film'] ?? 0) > 0 ? (int) ($p['fondFilm'] ?? $p['fond_film']) : null],
        static fn ($v) => $v !== null && $v !== '');
}

/** Les jours demandés : ouverts dans le calendrier, et pas plus que les places de leur semaine. */
function sfCmJours(string $shop, array $jours): array
{
    $jours = array_values(array_unique(array_filter(array_map('strval', $jours), static fn ($j) => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $j))));
    sort($jours);
    if (!$jours) { throw new HttpError(422, 'Choisis au moins un jour dans le calendrier.'); }
    if (count($jours) > SF_CM_POSTS_MAX) { throw new HttpError(422, SF_CM_POSTS_MAX . ' posts au plus.'); }
    $cal = sfCmCalendrier($shop);
    $ouverts = array_column(array_filter($cal['jours'], static fn ($j) => $j['ouvert']), 'jour');
    $parSemaine = [];
    foreach ($jours as $j) {
        if (!in_array($j, $ouverts, true)) { throw new HttpError(422, 'Le ' . sfDate($j) . ' n’est pas ouvert (trois semaines au plus, jours et délai du réseau).'); }
        $l = sfLundi($j);
        $parSemaine[$l] = ($parSemaine[$l] ?? 0) + 1;
        if ($parSemaine[$l] > ($cal['places'][$l] ?? 0)) { throw new HttpError(422, 'Trop de posts la semaine du ' . sfDate($l) . ' : ' . ($cal['places'][$l] ?? 0) . ' place(s) dans le quota du réseau.'); }
    }
    return $jours;
}

/** Ses propositions : la demande à Troop, puis chacune relue contre les règles du réseau et de son modèle. */
function sfCmProposer(string $shop, array $b): array
{
    $genre = (string) ($b['genre'] ?? 'proposer');
    if (!in_array($genre, ['proposer', 'message', 'autre'], true)) { throw new HttpError(422, 'genre : proposer, message ou autre'); }
    $actuelles = array_values(array_filter((array) ($b['propositions'] ?? []), 'is_array'));
    $demande = ['genre' => $genre];
    // Le brief (le dashboard magasin, 10/12/2026) : facultatif, l'espace boutique n'en envoie pas.
    $brief = sfCmBrief($shop, $b['brief'] ?? null);
    if ($brief !== null) { $demande['brief'] = sfCmBriefPourTroop($brief); }
    if ($genre === 'proposer') {
        $jours = sfCmJours($shop, (array) ($b['jours'] ?? []));
        $idee = mb_substr(trim((string) ($b['idee'] ?? '')), 0, 500);
        if ($brief !== null) { $idee = trim($idee . ($idee !== '' ? ' — ' : '') . sfCmBriefTexte($brief)); }
        $demande += ['jours' => $jours, 'idee' => mb_substr($idee, 0, 900), 'nouvelle' => true];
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
    $d = TroopCm::exiger(TroopCm::appeler(['op' => 'proposer', 'demande' => $demande, 'contexte' => sfCmContexte($shop, $brief)] + sfCmQui($shop)));
    $props = sfCmNormaliser($shop, (array) ($d['propositions'] ?? []), $jours, $brief);
    return sfCmTroop($d) + ['propositions' => $props];
}

/**
 * Chaque proposition de Troop relue : un jour demandé, un modèle qu'il peut prendre, l'heure dans la plage et le délai,
 * le produit du catalogue, la remise, l'offre, le prix promotionnel, la période et la phrase dans leurs bornes. Ce qui se
 * corrige l'est (une heure, une remise ramenée dans ses bornes) ; ce qui manque est dit (`erreurs`), à reprendre dans
 * « Modifier ». Un jour, un post : le premier gardé.
 *
 * Avec un brief (10/12/2026) : un modèle hors du brief est remplacé par un modèle du brief ; le produit est un produit du
 * brief, un par post tant qu'il en reste ; la remise ou l'offre est celle du brief ; sans prix, ni pastille ni prix dans le
 * texte. La mise en page (`mise`, SOC_VA_MISES ; `style` d'une proposition plus ancienne) : celle demandée s'il convient, sinon la promotion pour un post à
 * remise ou à offre, le rendez-vous pour un événement, et pour les autres, à tour de rôle, ceux que le but préfère (ceux
 * du brief s'il en nomme). La sélection prend jusqu'à deux autres produits de la même gamme (`autres`).
 */
function sfCmNormaliser(string $shop, array $props, array $jours, ?array $brief = null, bool $avecGamme = false): array
{
    $r = sfRegles();
    $s = socShop($shop) ?? throw new HttpError(404, 'boutique inconnue');
    $tpls = [];
    foreach (sfCmModeles($avecGamme) as $m) { $tpls[(string) $m['id']] = $m; }
    $permisModeles = $brief !== null ? array_map(static fn ($m) => (string) $m['id'], sfCmModelesBrief($brief)) : null;
    $cat = [];
    foreach (sfCatalogue($shop) as $p) { $cat[(string) $p['id']] = $p; }
    $produitsBrief = $brief !== null ? array_values(array_filter($brief['produits'], static fn ($id) => isset($cat[$id]))) : [];
    // Les produits du brief que Troop prend déjà : un autre post en prend un qui reste.
    $pris = [];
    $rang = 0;
    $out = [];
    $memo = [];
    foreach ($props as $p) {
        if (!is_array($p)) { continue; }
        $jour = (string) ($p['jour'] ?? '');
        $id = (string) ($p['modele'] ?? '');
        if ($permisModeles !== null && !in_array($id, $permisModeles, true)) { $id = $permisModeles[$rang % max(1, count($permisModeles))] ?? ''; }
        $tpl = $tpls[$id] ?? null;
        if ($tpl === null || !in_array($jour, $jours, true) || isset($out[$jour])) { continue; }
        // Jamais de promotion inventée (11/12/2026) : un modèle à remise, à offre ou à prix promotionnel ne sert qu'à porter
        // une promotion de TF Buddy (`_api`) ; sans elle, le post passe au premier modèle sans promotion propre de même
        // sorte (à produit ou non), et sa remise, son offre, son prix promotionnel tombent. Aucun : la proposition tombe.
        if ((string) ($tpl['promo']['kind'] ?? 'aucune') !== 'aucune' && !is_array($p['_api'] ?? null)) {
            $tpl = sfCmModeleSansDe($tpls, $tpl);
            if ($tpl === null) { continue; }
            unset($p['remise'], $p['offre'], $p['prix_promo'], $p['prixPromo']);
        }
        $err = [];
        $h = sfCmHeure($jour, (string) ($p['heure'] ?? ''));
        $sansPrix = $brief !== null ? !$brief['prix'] : !empty($p['sans_prix'] ?? $p['sansPrix'] ?? false);
        $n = ['jour' => $jour, 'heure' => $h, 'modele' => (string) $tpl['id'], 'modeleNom' => (string) ($tpl['name'] ?? ''), 'produit' => null, 'remise' => null, 'offre' => null,
            'prixPromo' => null, 'du' => null, 'au' => null, 'phrase' => null, 'idee' => mb_substr(trim((string) ($p['idee'] ?? '')), 0, 200),
            // Le fond du visuel (10/12/2026, maquette posts-variations) : une palette de la liste fermée ; sans fond demandé,
            // celui de la mise en page (plus bas).
            'fond' => 'creme',
            // La mise en page (10/12/2026, maquette posts-gabarits : « Coder les six » ; quatre de plus le 11/12) : une de
            // SOC_VA_MISES, relue plus bas (sfCmStyle) ; « gamme » est celle du modèle « La gamme », et de lui seul.
            'mise' => 'vitrine', 'produits' => null, 'autres' => [], 'sansPrix' => $sansPrix, 'promotion' => null,
            // Le menu de TF Buddy que le produit déclenche (11/12/2026, maquette posts-promos-tfb) : relu par l'appelant.
            'menu' => null,
            // Le cadeau d'une promotion (12/12/2026, maquette promo-cadeau-produit) : sa photo et la pastille, deux choix ;
            // ils ne valent que pour un post dont la promotion offre un autre produit (sinon faux, plus bas).
            'sansCadeau' => !empty($p['sans_cadeau'] ?? $p['sansCadeau'] ?? false), 'sansPastille' => !empty($p['sans_pastille'] ?? $p['sansPastille'] ?? false)];
        if (!empty($tpl['gamme'])) {
            // « La gamme » : deux ou trois produits du catalogue (le cockpit les a pris dans une même gamme ou campagne,
            // l'appelant le relit : sfAbGammeSource).
            $ids = array_values(array_unique(array_map('strval', (array) ($p['produits'] ?? []))));
            $ids = array_values(array_filter($ids, static fn ($id) => isset($cat[$id])));
            $n['produits'] = array_slice($ids, 0, 3);
            $n['mise'] = 'gamme';
            if (count($n['produits']) < 2) { $err[] = 'La gamme montre deux ou trois produits de votre catalogue.'; }
        }
        // Le produit.
        $prod = null;
        if (($tpl['product'] ?? 'aucun') === 'choix') {
            $voulu = (string) ($p['produit'] ?? '');
            if ($brief !== null && $produitsBrief) {
                $libres = array_values(array_diff($produitsBrief, $pris));
                if (!in_array($voulu, $produitsBrief, true) || (in_array($voulu, $pris, true) && $libres)) { $voulu = $libres[0] ?? $produitsBrief[$rang % count($produitsBrief)]; }
            }
            $prod = $cat[$voulu] ?? null;
            if ($prod === null) { $err[] = 'Choisis un produit de ton catalogue.'; } else { $n['produit'] = (string) $prod['id']; $pris[] = (string) $prod['id']; }
        }
        $prix = $prod ? (float) str_replace(',', '.', (string) $prod['price']) : 0.0;
        // La promotion du modèle (celle du brief, s'il en dit une).
        $kind = (string) ($tpl['promo']['kind'] ?? 'aucune');
        // Sans prix (11/12/2026, maquette posts-prix-promos) : ni prix au texte ni au visuel ; un modèle à prix promotionnel
        // garde le sien. La promotion du réseau (`_api`) est celle que l'appelant a relue chez TF Buddy (sfPromotionsDe),
        // jamais celle de l'écran : elle porte sur le produit et vaut le jour du post.
        // Sans brief (les posts prêts), un modèle à prix promotionnel garde son prix sans le dire en erreur ; le brief, lui,
        // le refuse plus bas.
        if ($brief === null && $kind === 'prix') { $sansPrix = false; }
        $n['sansPrix'] = $sansPrix;
        $api = is_array($p['_api'] ?? null) ? $p['_api'] : null;
        $menu = is_array($p['_menu'] ?? null) ? $p['_menu'] : null;
        // Le brief qui dit une promotion ou un menu de TF Buddy (11/12/2026) : relu pour le produit du post, le jour du post.
        if ($brief !== null && $prod !== null && $api === null && $menu === null && ($brief['promo'] ?? 'non') !== 'non') {
            [$api, $menu] = sfCmBriefOffre($shop, $brief, (string) $prod['id'], $jour, $memo);
        }
        if ($menu !== null) {
            if ($api !== null || $prod === null) { $menu = null; }
            else {
                $n['menu'] = ['id' => (int) ($menu['id'] ?? 0), 'nom' => (string) ($menu['nom'] ?? ''), 'formule' => (string) ($menu['formule'] ?? ''),
                    'court' => (string) ($menu['court'] ?? ''), 'detail' => (string) ($menu['detail'] ?? '')];
            }
        }
        if ($api !== null) {
            $court = (string) ($api['court'] ?? '') !== '' ? (string) $api['court'] : (string) ($api['nom'] ?? '');
            $n['promotion'] = ['id' => (int) ($api['id'] ?? 0), 'nom' => (string) ($api['nom'] ?? ''), 'court' => $court,
                'courtNl' => (string) ($api['courtNl'] ?? '') !== '' ? (string) $api['courtNl'] : $court,
                'libelle' => (string) ($api['libelle'] ?? ''), 'du' => $api['du'] ?? null, 'au' => $api['au'] ?? null,
                // Ses créneaux (12/12/2026) : le bandeau et le texte les disent.
                'creneaux' => (array) ($api['creneaux'] ?? []),
                // Sur un produit acheté, le cadeau (sfPromoCoteAchat) : son nom, sa phrase, ses produits pour sa photo.
                'cadeau' => is_array($api['cadeau'] ?? null) ? $api['cadeau'] : null];
            if ($prod === null) { $err[] = 'Une promotion du réseau porte sur un produit : prenez un modèle avec un produit.'; }
            if (in_array($kind, ['remise', 'prix'], true)) { $err[] = 'Ce modèle a sa propre remise : prenez un modèle sans remise pour une promotion du réseau.'; }
            if (!empty($api['au']) && (string) $api['au'] < $jour) { $err[] = 'La promotion « ' . $n['promotion']['nom'] . ' » se termine le ' . sfDate((string) $api['au']) . ', avant ce post.'; }
            if (!empty($api['du']) && (string) $api['du'] > $jour) { $err[] = 'La promotion « ' . $n['promotion']['nom'] . ' » ne commence que le ' . sfDate((string) $api['du']) . '.'; }
            elseif ((empty($api['au']) || (string) $api['au'] >= $jour) && !socPromoVautLe($api, $jour)) {
                $err[] = 'La promotion « ' . $n['promotion']['nom'] . ' » ne vaut que ' . socPromoCreneauTexte($api, 'fr') . ' : pas le ' . sfDate($jour) . '.';
            }
        }
        if ($api !== null && $kind === 'offre') {
            $n['offre'] = $n['promotion']['court'];
        } elseif ($api !== null) {
            // Un modèle sans remise : la promotion vient en plus, au texte (libellé, mention) et sur le visuel.
        } elseif ($kind === 'remise') {
            $min = (int) ($tpl['promo']['min'] ?? 5); $max = min((int) ($tpl['promo']['max'] ?? 30), (int) $r['remiseMax']);
            $n['remise'] = max($min, min($max, (int) ($brief['remise'] ?? $p['remise'] ?? $min)));
        } elseif ($kind === 'offre') {
            $offres = array_values(array_map('strval', (array) ($tpl['promo']['offres'] ?? [])));
            $o = (string) (($brief['offre'] ?? '') !== '' ? $brief['offre'] : ($p['offre'] ?? ''));
            $n['offre'] = in_array($o, $offres, true) ? $o : ($offres[0] ?? null);
            if ($n['offre'] === null) { $err[] = 'Ce modèle n’a pas d’offre.'; }
        } elseif ($kind === 'prix') {
            $v = round((float) str_replace(',', '.', (string) ($p['prix_promo'] ?? $p['prixPromo'] ?? 0)), 2);
            if ($sansPrix) { $err[] = 'Ce modèle dit un prix promotionnel : prenez-en un autre pour un post sans prix.'; }
            elseif ($prix > 0 && ($v <= 0 || $v >= $prix || (1 - $v / $prix) * 100 > $r['remiseMax'] + 0.01)) { $err[] = 'Prix promotionnel à revoir (sous le prix, ' . $r['remiseMax'] . ' % de remise au plus).'; }
            else { $n['prixPromo'] = $v > 0 ? $v : null; }
        }
        // La période : elle couvre le jour du post et dure au plus ce que le réseau permet.
        if (!empty($tpl['period']) && $api !== null) {
            // La période est celle de la promotion du réseau ; sans dates chez TF Buddy, aucune n'est inventée (11/12/2026,
            // maquette posts-texte-promo) : ni au texte, ni au bandeau.
            $n['du'] = !empty($api['du']) ? (string) $api['du'] : null; $n['au'] = !empty($api['au']) ? (string) $api['au'] : null;
        } elseif (!empty($tpl['period'])) {
            $dmax = max(1, (int) $r['promoDureeMax']);
            $ok = static fn ($x) => is_string($x) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $x) && strtotime($x) !== false;
            $du = $ok($p['du'] ?? null) ? (string) $p['du'] : $jour;
            $au = $ok($p['au'] ?? null) ? (string) $p['au'] : date('Y-m-d', strtotime($du . ' +' . (min(7, $dmax) - 1) . ' days'));
            if ($au < $du) { [$du, $au] = [$au, $du]; }
            // Trop longue : raccourcie par la fin (son début reste) ; finie avant le post : elle part du jour du post.
            if ((strtotime($au) - strtotime($du)) / 86400 + 1 > $dmax) { $au = date('Y-m-d', strtotime($du . ' +' . ($dmax - 1) . ' days')); }
            if ($au < $jour) { $du = $jour; $au = date('Y-m-d', strtotime($jour . ' +' . (min(7, $dmax) - 1) . ' days')); }
            $n['du'] = $du; $n['au'] = $au;
        }
        // L'événement du community manager (12/12/2026, maquette cm-promos-creneaux-mois) : la phrase est composée ici
        // depuis ses champs relus (sfCmEvenement), jamais prise telle quelle.
        $n['evenement'] = null;
        if (!empty($tpl['evenementCm'])) {
            [$ev, $evErr] = sfCmEvenement($p['evenement'] ?? null, $jour, sfLangue($s));
            $n['evenement'] = $ev;
            $p['phrase'] = $ev['texte'] ?? '';
            if ($evErr !== null) { $err[] = $evErr; }
        }
        // La phrase libre.
        if (($libre = (int) ($tpl['free'] ?? 0)) > 0) {
            $f = trim((string) preg_replace(['#https?://\S+|www\.\S+#iu', '/[@\#]\w+/u', '/\s+/u'], ['', '', ' '], (string) ($p['phrase'] ?? '')));
            $n['phrase'] = mb_substr($f, 0, $libre);
            if ($n['phrase'] === '') { $err[] = 'Complète la phrase.'; }
        }
        // Le post animé (18/12/2026, src/anime.php) : La vitrine, sauf le défilement qui montre les produits d'une sélection.
        $anime = empty($tpl['gamme']) && $prod !== null && function_exists('socAnimeModele') ? socAnimeModele($p['anime'] ?? null) : null;
        if ($anime !== null) { $p['mise'] = $anime === 'defile' ? 'selection' : 'vitrine'; unset($p['style']); }
        // Le dessin : la mise en page, les autres produits d'une sélection, le fond (celui demandé, sinon celui de la mise).
        if ($n['mise'] !== 'gamme') {
            $autres = $prod !== null ? sfCmAutres($cat, $prod, (array) ($p['autres'] ?? []), $brief !== null ? $produitsBrief : null) : [];
            $n['mise'] = sfCmStyle($p['mise'] ?? $p['style'] ?? null, $brief, $prod !== null, $n['remise'] !== null || $n['offre'] !== null || $n['prixPromo'] !== null || $n['promotion'] !== null || $n['menu'] !== null, $autres !== [], $rang, $sansPrix);
            $n['autres'] = $n['mise'] === 'selection' ? $autres : [];
        }
        // La phrase d'une sélection (12/12/2026, maquette consultant_BO panel/docs/maquettes/posts-phrase-produits) : une des
        // phrases du réseau (son accroche avec elle), sinon celle du franchisé, relue (ni lien, ni @, ni #, ni chiffre, ni €,
        // ni %), qui fait passer le post « À valider » (`phraseLibre`) ; sans phrase, la première du réseau.
        $n['phraseSelection'] = null; $n['accrocheSelection'] = null; $n['phraseLibre'] = false;
        if ($n['mise'] === 'selection') {
            [$n['phraseSelection'], $n['accrocheSelection'], $n['phraseLibre'], $phErr] = sfCmPhrase($p['phrase_selection'] ?? null, sfLangue($s), $jour);
            if ($phErr !== null) { $err[] = $phErr; }
        }
        $n['fond'] = is_string($p['fond'] ?? null) && isset(SOC_VA_FONDS[$p['fond']]) ? (string) $p['fond'] : socVaMiseFond($n['mise']);
        if (empty($n['promotion']['cadeau'])) { $n['sansCadeau'] = false; $n['sansPastille'] = false; }
        // Le texte et le titre, tels qu'ils seront publiés (en français) ; sans prix, le prix du modèle retiré.
        $vars = ['produit' => $prod['name'] ?? '', 'prix' => $sansPrix ? '' : ($prod['price'] ?? ''), 'remise' => $n['remise'] ?? '', 'offre' => $n['offre'] ?? '',
            'prix_promo' => $n['prixPromo'] !== null ? number_format((float) $n['prixPromo'], 2, ',', '') : '', 'du' => $n['du'] ? sfDate($n['du']) : '', 'au' => $n['au'] ? sfDate($n['au']) : '',
            'libre' => $n['phrase'] ?? ''];
        $sp = static fn (string $t): string => $sansPrix ? sfSansPrix($t) : $t;
        $n['titre'] = mb_substr(strtr(sfRemplir($sp((string) ($tpl['title'] ?? $tpl['name'])), $vars), ['{ville}' => (string) $s['name']]), 0, 120);
        // La promotion du réseau (11/12/2026, maquette posts-texte-promo) : la période au jour du post (déjà commencée,
        // « jusqu’au … » ; sans dates, rien), puis son libellé (fini par un point) et sa mention, relus chez TF Buddy, au bout
        // du texte — la mention sans ses dates quand le texte les dit déjà. Le même que sfPostCreer publiera.
        $pt = static fn (string $t): string => $api !== null && !empty($tpl['period']) ? sfPeriodeTexte($t, $n['du'], $n['au'], $jour) : $t;
        $datesDites = !empty($tpl['period']) && preg_match('/\{(?:du|au)\}/', (string) ($tpl['text'] ?? '') . (string) ($tpl['textNl'] ?? '')) === 1;
        // Une sélection (16/12/2026, maquette posts-texte-selection) : tous ses produits, une ligne chacun (sfCmTexteSelection).
        $sel = $n['mise'] === 'selection' && $prod !== null && ($n['autres'] ?? []) !== []
            ? array_merge([$prod], array_values(array_filter(array_map(static fn ($id) => $cat[(string) $id] ?? null, $n['autres'])))) : null;
        $texte = $sel !== null ? sfCmTexteSelection($tpl, $sel, $sansPrix, 'fr', $vars) : sfRemplir($pt($sp((string) ($tpl['text'] ?? ''))), $vars);
        if ($api !== null) { $texte = sfAjouterPromo($texte, $api, 'fr', $datesDites); }
        // Le menu (11/12/2026) : son libellé, comme à la publication (sfPostCreer) ; sans prix, son nom seul.
        if ($menu !== null && $n['menu'] !== null) { $texte = sfAjouter($texte, $sansPrix ? (string) ($menu['libelleSansPrix'] ?? $menu['nom'] ?? '') : (string) ($menu['libelle'] ?? '')); }
        $n['texte'] = (string) preg_replace('/\{[a-z_:0-9]+\}/', '', socFill($texte, $s, $prod, 'fr'));
        // Une boutique flamande (11/12/2026, Sam : « Halle toujours tout en néerlandais ») : le texte néerlandais du modèle,
        // celui qui sera publié.
        if (sfLangue($s) === 'nl' && trim((string) ($tpl['textNl'] ?? '')) !== '') {
            $offreNl = $n['promotion'] !== null ? (string) $n['promotion']['courtNl'] : (defined('SOC_VA_OFFRES_NL') ? (SOC_VA_OFFRES_NL[(string) ($n['offre'] ?? '')] ?? ($n['offre'] ?? '')) : ($n['offre'] ?? ''));
            $varsNl = array_replace($vars, ['produit' => ($prod['nameNl'] ?? '') !== '' ? $prod['nameNl'] : ($prod['name'] ?? ''), 'offre' => $n['offre'] !== null ? $offreNl : '']);
            $nl = $sel !== null ? sfCmTexteSelection($tpl, $sel, $sansPrix, 'nl', $varsNl) : sfRemplir($pt($sp((string) $tpl['textNl'])), $varsNl);
            if ($api !== null) { $nl = sfAjouterPromo($nl, $api, 'nl', $datesDites); }
            if ($menu !== null && $n['menu'] !== null) { $nl = sfAjouter($nl, $sansPrix ? (string) ($menu['libelleSansPrix'] ?? $menu['nom'] ?? '') : (string) ($menu['libelle'] ?? '')); }
            $n['texte'] = (string) preg_replace('/\{[a-z_:0-9]+\}/', '', socFill($nl, $s, $prod, 'nl'));
        }
        // La phrase d'une sélection ouvre le texte (12/12/2026), comme sfPostCreer le publiera.
        if ($n['phraseSelection'] !== null && $n['phraseSelection'] !== '') { $n['texte'] = sfCmAvecPhrase($n['texte'], $n['phraseSelection']); }
        // La carte du post (18/12/2026) : la place du texte (La vitrine), les textes changés pour CE magasin, l'animation.
        $n['position'] = in_array($p['position'] ?? null, SOC_VA_POSITIONS, true) ? (string) $p['position'] : 'haut';
        $n['textes'] = socVaTextesNets(is_array($p['textes'] ?? null) ? ($p['textes'][$shop] ?? null) : null);
        $n['anime'] = $anime;
        $n['fondFilm'] = (int) ($p['fondFilm'] ?? $p['fond_film'] ?? 0) ?: null;
        if ($anime === 'defile' && $n['mise'] !== 'selection') { $err[] = 'Le défilement montre plusieurs produits : choisis « Plusieurs d’une catégorie ».'; }
        $n['erreurs'] = $err;
        $out[$jour] = $n;
        $rang++;
    }
    ksort($out);
    return array_values($out);
}

/** Le premier modèle sans promotion propre de même sorte que `$tpl` (à produit ou non, « La gamme » à part), par ordre. */
function sfCmModeleSansDe(array $tpls, array $tpl): ?array
{
    $ms = array_values(array_filter($tpls, static fn ($m) => (string) ($m['promo']['kind'] ?? 'aucune') === 'aucune'
        && (($m['product'] ?? 'aucun') === 'choix') === (($tpl['product'] ?? 'aucun') === 'choix') && empty($m['gamme']) === empty($tpl['gamme'])));
    usort($ms, static fn ($a, $b) => (int) ($a['order'] ?? 99) <=> (int) ($b['order'] ?? 99));
    return $ms[0] ?? null;
}

/**
 * La promotion ou le menu de TF Buddy qu'un brief met sur le post d'un produit, un jour : [la promotion, le menu] (l'un
 * des deux, ou aucun). `promotion` ou `menu` : celui du brief s'il porte sur ce produit et vaut ce jour-là ; `reseau` : la
 * première promotion qui vaut ce jour-là, sinon le premier menu. Rien de lisible : rien (jamais une promotion inventée).
 */
function sfCmBriefOffre(string $shop, array $brief, string $produit, string $jour, array &$memo): array
{
    $promos = $memo['p'][$produit] ??= (sfAbPromos($shop, $produit) ?? []);
    $menus = $memo['m'][$produit] ??= (sfAbMenus($shop, $produit) ?? []);
    $vaut = static fn ($x) => socPromoVautLe($x, $jour);   // ses dates et ses créneaux (12/12/2026)
    $id = (int) ($brief['promoId'] ?? 0);
    switch ($brief['promo'] ?? 'non') {
        case 'promotion':
            foreach ($promos as $x) { if ((int) $x['id'] === $id && $vaut($x)) { return [$x, null]; } }
            return [null, null];
        case 'menu':
            foreach ($menus as $x) { if ((int) $x['id'] === $id) { return [null, $x]; } }
            return [null, null];
        case 'reseau':
            foreach ($promos as $x) { if ($vaut($x)) { return [$x, null]; } }
            return [null, $menus[0] ?? null];
    }
    return [null, null];
}

/**
 * Le texte d'un modèle sans son prix : « {prix} € » (ou « {prix_promo} € ») et ce qui l'introduit (« : », « , », « à »,
 * « pour », « voor »…) sont retirés, puis les blancs et la ponctuation remis d'aplomb. « {produit} : {prix} € chez
 * L’Atelier By {ville} » → « {produit} chez L’Atelier By {ville} ». Le reste du texte du réseau ne change pas.
 */
function sfSansPrix(string $t): string
{
    $t = (string) preg_replace('/[ \t]*(?:[:,–—-][ \t]*)?(?:(?<!\p{L})(?:à|a|pour|seulement|dès|aan|voor|slechts|maar|vanaf)[ \t]+)?\{prix(?:_promo)?\}[ \t]*(?:€|EUR\b|euros?\b)?/iu', ' ', $t);
    $t = (string) preg_replace('/(?<!\p{L})(?:prix|prijs)[ \t]*:[ \t]*(?=[.,;!?\n]|$)/iu', '', $t);
    return (string) preg_replace(['/[ \t]{2,}/u', '/[ \t]+([.,;])/u', '/([.,;:])[ \t]*[.,;]/u', '/^[ \t]+|[ \t]+$/mu'], [' ', '$1', '$1', ''], $t);
}

/* --- L'événement du plan du mois (12/12/2026) ------------------------------------------------------------------------
 *
 * Sam : « est-ce que tu as un événement spécial ? (input pour créer le visuel) » ; maquette consultant_BO
 * panel/docs/maquettes/cm-promos-creneaux-mois, « Coder la maquette ». Le franchisé écrit quoi, le jour, les heures et une
 * phrase ; le serveur les relit (ni lien, ni @, ni #, bornés), écrit le jour et les heures dans la langue de la boutique,
 * et compose la phrase du post. Ce que le franchisé a écrit reste tel quel (pas de traduction). Le post est validé par le
 * réseau (le modèle `fp-evenement-cm`).
 */

const SF_CM_EVENEMENT_QUOI = 60;
const SF_CM_EVENEMENT_PHRASE = 120;

/** Un texte du franchisé, propre : sans lien, ni compte, ni hashtag, sur une ligne, borné. */
function sfCmTexteLibre(mixed $v, int $max): string
{
    $t = is_string($v) ? $v : '';
    $t = (string) preg_replace(['#https?://\S+|www\.\S+#iu', '/[@\#]\w+/u', '/[\x00-\x1F\x7F]/u', '/\s+/u'], ['', '', ' ', ' '], $t);
    return trim(mb_substr(trim($t), 0, $max));
}

/** Le jour et les heures d'un événement en mots : « samedi 19 décembre, de 10 h à 16 h », « zaterdag 19 december, van 10 tot 16 u ». */
function sfCmEvenementQuand(array $ev, string $L): string
{
    $j = socVaJour((string) $ev['jour'], $L);
    $de = (string) ($ev['de'] ?? ''); $a = (string) ($ev['a'] ?? '');
    $h = match (true) {
        $de !== '' && $a !== '' => $L === 'nl' ? 'van ' . socPromoHeure($de, 'nl') . ' tot ' . socPromoHeure($a, 'nl') . ' u' : 'de ' . socPromoHeure($de, 'fr') . ' à ' . socPromoHeure($a, 'fr'),
        $de !== '' => $L === 'nl' ? 'vanaf ' . socPromoHeure($de, 'nl') . ' u' : 'dès ' . socPromoHeure($de, 'fr'),
        default => '',
    };
    return $j . ($h !== '' ? ', ' . $h : '');
}

/**
 * Les champs d'un événement relus : [{quoi, jour, de, a, phrase, quand, texte}, erreur ou null]. `$jourPost` : le jour du
 * post (l'événement tombe ce jour-là ou après) ; `$L` : la langue de la boutique.
 */
function sfCmEvenement(mixed $v, string $jourPost, string $L): array
{
    $v = is_array($v) ? $v : [];
    $quoi = sfCmTexteLibre($v['quoi'] ?? null, SF_CM_EVENEMENT_QUOI);
    $jour = is_string($v['jour'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v['jour']) && date('Y-m-d', (int) strtotime($v['jour'])) === $v['jour'] ? $v['jour'] : '';
    $heure = static fn ($x): string => is_string($x) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $x) ? $x : '';
    $de = $heure($v['de'] ?? null); $a = $heure($v['a'] ?? null);
    if ($de === '' || ($a !== '' && $a <= $de)) { $a = $de === '' ? '' : ($a > $de ? $a : ''); }
    if ($de === '') { $a = ''; }
    $phrase = sfCmTexteLibre($v['phrase'] ?? null, SF_CM_EVENEMENT_PHRASE);
    if ($quoi === '') { return [null, 'Dites ce qu’est l’événement (une dégustation, une animation…).']; }
    if ($jour === '') { return [null, 'Donnez le jour de l’événement.']; }
    if ($jour < $jourPost) { return [null, 'L’événement du ' . sfDate($jour) . ' tombe avant ce post.']; }
    $ev = ['quoi' => $quoi, 'jour' => $jour, 'de' => $de ?: null, 'a' => $a ?: null, 'phrase' => $phrase ?: null];
    $ev['quand'] = sfCmEvenementQuand($ev, $L);
    $ev['texte'] = sfPoint($quoi . ', ' . $ev['quand']) . ($phrase !== '' ? ' ' . sfPoint($phrase) : '');
    return [$ev, null];
}

/**
 * Le brief envoyé par le dashboard, relu : le but, les produits (de la gamme en cours, d'une campagne du réseau ou du
 * webshop de la boutique, rien d'autre ; aucun nommé : la gamme, les campagnes et les meilleures ventes), avec ou sans prix, la promotion (non, une remise, une offre), les modèles de
 * dessin. Null : pas de brief. Un but inconnu, un produit hors des gammes et des campagnes : 422.
 */
function sfCmBrief(string $shop, mixed $b): ?array
{
    if (!is_array($b) || $b === []) { return null; }
    $but = (string) ($b['but'] ?? '');
    if (!isset(SF_CM_BUTS[$but])) { throw new HttpError(422, 'Le but du brief est inconnu.'); }
    // La promotion (11/12/2026, maquette posts-promos-tfb) : rien, une promotion ou un menu de TF Buddy (son n°), ou
    // « celles du réseau » (le modèle « Les promos du réseau »). Une remise ou une offre tapée (un onglet d'avant) n'est
    // plus une promotion : le brief prend celles du réseau (ce que TF Buddy a, rien sinon).
    $promo = (string) ($b['promo'] ?? 'non');
    if (in_array($promo, ['remise', 'offre'], true)) { $promo = 'reseau'; }
    if (!in_array($promo, ['non', 'reseau', 'promotion', 'menu'], true)) { throw new HttpError(422, 'Promotion du brief : non, une promotion ou un menu de TF Buddy.'); }
    if ($but === 'evenement') { $promo = 'non'; }
    $promoId = in_array($promo, ['promotion', 'menu'], true) ? (int) ($b['promoId'] ?? 0) : 0;
    if (in_array($promo, ['promotion', 'menu'], true) && $promoId <= 0) { throw new HttpError(422, 'Choisissez la promotion ou le menu de TF Buddy.'); }
    $styles = array_values(array_intersect(sfCmMisesBrief(), array_map('strval', array_filter((array) ($b['styles'] ?? []), 'is_scalar'))));
    $ids = array_slice(array_values(array_unique(array_map('strval', array_filter((array) ($b['produits'] ?? []), 'is_scalar')))), 0, SF_CM_BRIEF_PRODUITS_MAX);
    $produits = [];
    if ($but !== 'evenement') {
        $srcs = sfAbSources($shop)[0];
        $permis = sfAbPermis($srcs);
        if (!$permis) { throw new HttpError(422, 'Ni la gamme en cours, ni une campagne du réseau, ni le webshop n’a de produit dans votre boutique : rien à mettre en avant pour l’instant.'); }
        foreach ($ids as $id) { if (!isset($permis[$id])) { throw new HttpError(422, 'Un produit du brief n’est ni dans la gamme en cours, ni dans une campagne du réseau, ni au webshop de la boutique.'); } }
        // Un produit sans photo (12/12/2026) : pas dans le brief (le post aurait un vide au milieu).
        $sans = sfAbSansPhoto($shop, $srcs);
        foreach ($ids as $id) { if (isset($sans[$id])) { throw new HttpError(422, 'Un produit du brief n’a pas de photo, ni dans la médiathèque ni sur le webshop : ajoutez-en une dans la médiathèque de TF Buddy, ou retirez-le du brief.'); } }
        // Aucun nommé (« Choisissez pour moi ») : la gamme et les campagnes, puis les meilleures ventes du webshop
        // (12/12/2026), pas tout le webshop.
        $produits = $ids;
        if (!$produits) {
            foreach ($srcs as $x) {
                if ($x['type'] === 'webshop') { continue; }
                foreach ($x['produits'] as $pr) { $produits[] = (string) $pr['id']; }
            }
            $produits = array_slice(array_values(array_filter(array_unique(array_merge($produits, sfAbMeilleures($srcs))), static fn ($id) => !isset($sans[$id]))), 0, SF_CM_BRIEF_PRODUITS_MAX);
        }
    }
    // La promotion ou le menu nommé : relu dans TF Buddy pour les produits du brief (son nom vient de là, jamais de l'écran).
    $promoNom = null;
    if ($promoId > 0) {
        foreach ($produits as $pid) {
            $l = $promo === 'promotion' ? sfAbPromos($shop, (string) $pid) : sfAbMenus($shop, (string) $pid);
            if ($l === null) { throw new HttpError(503, 'Les promotions et les menus de TF Buddy ne se lisent pas pour l’instant : réessayez.'); }
            foreach ($l as $x) { if ((int) $x['id'] === $promoId) { $promoNom = (string) $x['nom']; break 2; } }
        }
        if ($promoNom === null) { throw new HttpError(422, 'Cette ' . ($promo === 'menu' ? 'formule' : 'promotion') . ' n’est pas (ou plus) dans TF Buddy pour ces produits.'); }
    }
    $brief = ['but' => $but, 'produits' => $produits, 'choisis' => $ids !== [] && $but !== 'evenement', 'prix' => !array_key_exists('prix', $b) || !empty($b['prix']),
        'promo' => $promo, 'promoId' => $promoId ?: null, 'promoNom' => $promoNom, 'remise' => null, 'offre' => null, 'styles' => $styles];
    if (!sfCmModelesBrief($brief)) {
        throw new HttpError(422, 'Le réseau n’ouvre aucun modèle de post pour ce brief (' . sfCmBriefTexte($brief) . ') : changez la promotion ou le but.');
    }
    return $brief;
}

/**
 * Les modèles de post qu'un brief permet : à produit (sans produit pour un événement), sans promotion propre (11/12/2026 :
 * la promotion d'un brief est celle de TF Buddy, ajoutée au post ; un modèle à remise ou à offre ne sert plus ici).
 */
function sfCmModelesBrief(array $brief): array
{
    return array_values(array_filter(sfCmSansPromoPropre(sfCmModeles()), static fn ($m) => (($m['product'] ?? 'aucun') === 'choix') === ($brief['but'] !== 'evenement')));
}

/** Un but a-t-il au moins un modèle de post ouvert ? */
function sfCmButOuvert(string $but): bool
{
    return sfCmModelesBrief(['but' => $but, 'promo' => 'non']) !== [];
}

/** Le brief en mots (pour Troop et les messages). */
function sfCmBriefTexte(array $brief): string
{
    $promo = match ($brief['promo']) {
        'promotion' => 'la promotion « ' . ($brief['promoNom'] ?? '') . ' » de TF Buddy', 'menu' => 'le menu « ' . ($brief['promoNom'] ?? '') . ' » de TF Buddy',
        'reseau' => 'les promotions et menus de TF Buddy', default => 'sans promotion' };
    $styles = array_map(static fn ($k) => SOC_VA_MISES[$k]['nom'], $brief['styles']);
    return 'Brief : ' . SF_CM_BUTS[$brief['but']] . ' · ' . ($brief['but'] === 'evenement' ? 'sans produit' : count($brief['produits']) . ' produit(s) permis')
        . ' · ' . ($brief['prix'] ? 'avec le prix' : 'sans prix') . ' · ' . $promo . ($styles ? ' · style : ' . implode(', ', $styles) : '');
}

/** Le brief tel que Troop le lit (il ne voit que les produits du brief, dans le catalogue du contexte). */
function sfCmBriefPourTroop(array $brief): array
{
    return ['but' => $brief['but'], 'butTexte' => SF_CM_BUTS[$brief['but']], 'prix' => $brief['prix'], 'promo' => $brief['promo'], 'remise' => null,
        'offre' => null, 'promoNom' => $brief['promoNom'] ?? null, 'unProduitParPost' => true, 'texte' => sfCmBriefTexte($brief)
        . ' · aucune remise ni offre à inventer : la promotion est ajoutée par le serveur depuis TF Buddy'];
}

/**
 * Le modèle de dessin d'une proposition. `$voulu` passe s'il convient (et s'il est dans le brief quand le brief en nomme) ;
 * sinon, sans brief, « En vitrine » (comme avant) ; avec un brief : un événement → le rendez-vous ; une remise, une offre,
 * un prix promotionnel → la promotion ; puis, à tour de rôle (`$rang`), ceux du brief ou du but. La promotion sans promotion, la sélection sans
 * second produit ne conviennent pas.
 */
function sfCmStyle(mixed $voulu, ?array $brief, bool $produit, bool $promo, bool $autres, int $rang, bool $sansPrix = false): string
{
    $convient = static fn (string $k): bool => in_array($k, sfCmMisesBrief(), true) && ($k !== 'promotion' || $promo) && ($k !== 'selection' || $autres)
        && ($k !== 'prix' || !$sansPrix || $promo) && ($produit || !in_array($k, ['selection', 'promotion', 'mot'], true));
    // Sans brief (les posts prêts) : la mise demandée si elle est de la liste et que le post a de quoi la dessiner ; sinon
    // la Vitrine (les posts prêts écartent alors la variation : sfAbPrets).
    if ($brief === null) { $m = socVaMise($voulu); return $convient($m) ? $m : 'vitrine'; }
    $dans = static fn (string $k): bool => !$brief['styles'] || in_array($k, $brief['styles'], true);
    if (is_string($voulu) && $convient($voulu) && $dans($voulu) && ($produit || in_array($voulu, ['rdv', 'vitrine'], true))) { return $voulu; }
    if (!$produit) { return $dans('rdv') ? 'rdv' : 'vitrine'; }
    if ($promo && $dans('promotion')) { return 'promotion'; }
    $tour = array_values(array_filter($brief['styles'] ?: SF_CM_STYLES_BUT[$brief['but']], $convient));
    return $tour ? $tour[$rang % count($tour)] : 'vitrine';
}

/** Les mises en page qu'un brief peut demander : toutes sauf « La gamme », qui n'est que celle du modèle fp-gamme. */
function sfCmMisesBrief(): array
{
    return array_values(array_filter(array_keys(SOC_VA_MISES), static fn ($k) => $k !== 'gamme'));
}

/**
 * Les autres produits d'une sélection : jusqu'à deux, de la même gamme que le produit du post, avec une photo, du brief
 * quand il y en a un (`$permis`). Ceux que la proposition nomme passent d'abord s'ils conviennent.
 */
function sfCmAutres(array $cat, array $prod, array $voulus, ?array $permis): array
{
    $gamme = (string) ($prod['gamme'] ?? '');
    // Ceux que le franchisé choisit (12/12/2026, maquette posts-phrase-produits : jusqu'à trois, de son webshop) : du catalogue,
    // avec une photo ; ceux que le serveur ajoute : de la même gamme, deux au plus, et seulement si le franchisé n'en a choisi
    // aucun (16/12/2026, vu en ligne à Halle : une sélection de deux produits revenait avec un troisième qu'il avait retiré).
    $choisi = static fn (string $id): bool => isset($cat[$id]) && $id !== (string) $prod['id'] && ($permis === null || in_array($id, $permis, true))
        && (!empty($cat[$id]['photo']) || !empty($cat[$id]['img']));
    $ok = static fn (string $id): bool => $choisi($id) && ($gamme === '' || (string) ($cat[$id]['gamme'] ?? '') === $gamme);
    $out = array_values(array_filter(array_map('strval', array_filter($voulus, 'is_scalar')), $choisi));
    if ($gamme !== '' && $out === []) {
        foreach ($permis ?? array_keys($cat) as $id) {
            if (count($out) >= 2) { break; }
            $id = (string) $id;
            if (!in_array($id, $out, true) && $ok($id)) { $out[] = $id; }
        }
    }
    return array_slice(array_values(array_unique($out)), 0, SF_CM_AUTRES_MAX);
}

/* --- La phrase d'une sélection (12/12/2026) ------------------------------------------------------------------------------
 *
 * Sam : « un template mise en avant de plusieurs produits avec une phrase qu'on peut choisir (garder la typo), mettre un
 * texte type dans une text box que le franchisé peut adapter », puis « Coder avec les recos » (maquette consultant_BO
 * panel/docs/maquettes/posts-phrase-produits) : la phrase de « La sélection » se choisit parmi celles du réseau (réglage
 * `cm_phrases`, sinon SF_CM_PHRASES_DEFAUT), chacune avec son accroche manuscrite ; le franchisé peut l'adapter, et un
 * post à phrase changée passe « À valider » par le réseau (comme la phrase d'un événement du plan du mois).
 */

const SF_CM_AUTRES_MAX = 3;       // les autres produits d'une sélection (quatre produits en tout)
const SF_CM_PHRASE_MAX = 45;      // deux lignes du titre en Vank
const SF_CM_PHRASES_MAX = 20;
/** Les phrases de la maquette : la première est celle d'office (« Notre sélection », l'accroche est alors la gamme). */
const SF_CM_PHRASES_DEFAUT = [
    ['id' => 'selection', 'groupe' => 'Toute l’année', 'fr' => 'Notre sélection', 'nl' => 'Onze selectie', 'accrocheFr' => '', 'accrocheNl' => ''],
    ['id' => 'maison', 'groupe' => 'Toute l’année', 'fr' => 'Chaud et fait maison', 'nl' => 'Warm en huisgemaakt', 'accrocheFr' => 'Aujourd’hui en vitrine', 'accrocheNl' => 'Vandaag in de etalage'],
    ['id' => 'ontbijt', 'groupe' => 'Toute l’année', 'fr' => 'Un bon petit-déjeuner commence ici', 'nl' => 'Een goed ontbijt begint hier', 'accrocheFr' => 'Chaque matin, tout frais', 'accrocheNl' => 'Elke ochtend vers'],
    ['id' => 'duo', 'groupe' => 'Toute l’année', 'fr' => 'Notre duo du week-end', 'nl' => 'Ons weekendduo', 'accrocheFr' => 'Ce week-end', 'accrocheNl' => 'Dit weekend'],
    ['id' => 'four', 'groupe' => 'Toute l’année', 'fr' => 'Tout frais de notre four', 'nl' => 'Vers uit onze oven', 'accrocheFr' => 'Aujourd’hui en vitrine', 'accrocheNl' => 'Vandaag in de etalage'],
    ['id' => 'buche', 'groupe' => 'Décembre', 'mois' => 12, 'fr' => 'Commandez votre bûche pour les fêtes', 'nl' => 'Bestel nu uw bûche voor de feestdagen', 'accrocheFr' => 'Noël chez L’Atelier', 'accrocheNl' => 'Kerst bij L’Atelier'],
    ['id' => 'noel', 'groupe' => 'Décembre', 'mois' => 12, 'fr' => 'Noël chez L’Atelier', 'nl' => 'Kerst bij L’Atelier', 'accrocheFr' => 'Joyeuses fêtes', 'accrocheNl' => 'Fijne feestdagen'],
];

/** Les phrases du réseau pour une langue et un jour (celles d'un mois ne valent que ce mois-là) : [{id, groupe, texte, accroche}]. */
function sfCmPhrases(string $L, string $jour): array
{
    $l = socSetting('cm_phrases');
    $l = is_array($l) && $l ? $l : SF_CM_PHRASES_DEFAUT;
    $mois = (int) date('n', (int) (strtotime($jour) ?: time()));
    $out = [];
    foreach (array_slice(array_values(array_filter($l, 'is_array')), 0, SF_CM_PHRASES_MAX) as $i => $x) {
        if (!empty($x['mois']) && (int) $x['mois'] !== $mois) { continue; }
        $t = sfCmPhraseNette((string) ($x[$L] ?? '') ?: (string) ($x['fr'] ?? ''));
        if ($t === '' || mb_strlen($t) > SF_CM_PHRASE_MAX) { continue; }
        $acc = sfCmPhraseNette((string) ($x[$L === 'nl' ? 'accrocheNl' : 'accrocheFr'] ?? ''));
        $out[] = ['id' => mb_substr((string) ($x['id'] ?? ('p' . $i)), 0, 40), 'groupe' => mb_substr((string) ($x['groupe'] ?? ''), 0, 40), 'texte' => $t, 'accroche' => mb_substr($acc, 0, 60),
            // à une boutique flamande, la phrase française dessous (la maquette), pour le franchisé qui lit le français
            'fr' => $L === 'nl' ? mb_substr(sfCmPhraseNette((string) ($x['fr'] ?? '')), 0, 60) : ''];
    }
    return $out;
}

/** Une phrase sur une ligne : espaces réduits, sans caractère de contrôle. */
function sfCmPhraseNette(string $t): string
{
    return trim((string) preg_replace(['/[\x00-\x1F\x7F]+/u', '/\s+/u'], [' ', ' '], $t));
}

/** Deux phrases égales à la casse et aux espaces près. */
function sfCmPhraseCle(string $t): string
{
    return mb_strtolower(sfCmPhraseNette(str_replace('\'', '’', $t)));
}

/**
 * La phrase d'une sélection, relue : [texte, accroche, libre, erreur]. Une phrase du réseau garde son accroche ; celle du
 * franchisé est libre (le post passe « À valider ») : 45 caractères au plus, ni lien, ni @, ni #, ni chiffre, ni €, ni %
 * (le prix, la remise et les dates viennent de TF Buddy). Sans phrase : la première du réseau.
 */
function sfCmPhrase(mixed $voulu, string $L, string $jour): array
{
    $liste = sfCmPhrases($L, $jour);
    $t = is_string($voulu) ? sfCmPhraseNette($voulu) : '';
    if ($t === '') {
        $p = $liste[0] ?? null;
        return $p !== null ? [$p['texte'], $p['accroche'], false, null] : [SOC_VA_TEXTES[$L]['selection'] ?? 'Notre sélection', '', false, null];
    }
    foreach ($liste as $p) { if (sfCmPhraseCle($p['texte']) === sfCmPhraseCle($t)) { return [$p['texte'], $p['accroche'], false, null]; } }
    if (mb_strlen($t) > SF_CM_PHRASE_MAX) { return [mb_substr($t, 0, SF_CM_PHRASE_MAX), '', true, 'La phrase fait ' . SF_CM_PHRASE_MAX . ' caractères au plus (deux lignes du titre).']; }
    if (preg_match('#https?://|www\.|@\w|\#\w#iu', $t)) { return [$t, '', true, 'Pas de lien, de compte (@) ni de hashtag dans la phrase.']; }
    if (preg_match('/[0-9€%]/u', $t)) { return [$t, '', true, 'Pas de prix, de remise ni de date dans la phrase : ils viennent de TF Buddy.']; }
    return [$t, '', true, null];
}

/** Le texte d'un post ouvert par la phrase de sa sélection (une ligne à elle) ; déjà en tête, tel quel. */
function sfCmAvecPhrase(string $texte, string $phrase): string
{
    $phrase = sfCmPhraseNette($phrase);
    if ($phrase === '' || str_starts_with(sfCmPhraseCle($texte), sfCmPhraseCle($phrase))) { return $texte; }
    return $phrase . "\n" . ltrim($texte);
}

/* --- Le texte d'une sélection (16/12/2026) -------------------------------------------------------------------------------
 *
 * Sam : « Coder A avec les recos » (maquette consultant_BO panel/docs/maquettes/posts-texte-selection) : le texte d'un post
 * « La sélection » cite tous ses produits, une ligne chacun, son prix au bout quand « Prix » est allumé ; les noms sont
 * ceux de TF Buddy, tels quels. Le réseau réécrit ce texte au Marketing comme les autres (`textSelection`,
 * `textSelectionNl` du modèle) ; sans lui, celui de la maquette. La phrase de la sélection l'ouvre toujours (sfCmAvecPhrase).
 * Le même pour l'aperçu (sfCmNormaliser) et pour la publication (sfPostCreer).
 */
const SF_CM_TEXTE_SELECTION = [
    'fr' => "Aujourd’hui en vitrine chez L’Atelier By {ville} :\n{liste}\nOuvert {horaires}.",
    'nl' => "Vandaag in de etalage bij L’Atelier By {ville}:\n{liste}\nOpen {horaires}.",
];

/** Le texte de sélection d'un modèle dans une langue : celui du réseau s'il en a un, sinon celui de la maquette. */
function sfCmModeleSelection(array $tpl, string $L): string
{
    $t = trim((string) ($tpl[$L === 'nl' ? 'textSelectionNl' : 'textSelection'] ?? ''));
    return $t !== '' ? $t : SF_CM_TEXTE_SELECTION[$L === 'nl' ? 'nl' : 'fr'];
}

/**
 * Le texte d'une sélection : `$produits` du catalogue, le produit du post d'abord. Une ligne par produit, « – nom : prix € »
 * (« – naam: prijs € » en néerlandais), le nom seul sans prix. `{liste}` absente du texte du réseau : la liste à la fin.
 * Les autres variables ({produit}, {prix}…) et celles de la boutique ({ville}, {horaires}) restent celles d'un modèle.
 */
function sfCmTexteSelection(array $tpl, array $produits, bool $sansPrix, string $L, array $vars): string
{
    $lignes = [];
    foreach ($produits as $p) {
        $nom = trim((string) ($L === 'nl' && ($p['nameNl'] ?? '') !== '' ? $p['nameNl'] : ($p['name'] ?? '')));
        if ($nom === '') { continue; }
        $prix = $sansPrix ? '' : trim((string) ($p['price'] ?? ''));
        $lignes[] = '– ' . $nom . ($prix !== '' ? ($L === 'nl' ? ': ' : ' : ') . $prix . ' €' : '');
    }
    $t = sfCmModeleSelection($tpl, $L);
    if (!str_contains($t, '{liste}')) { $t = rtrim($t) . "\n{liste}"; }
    $t = sfRemplir($sansPrix ? sfSansPrix($t) : $t, $vars);
    return str_replace('{liste}', implode("\n", $lignes), $t);
}

/** Les modèles de brief du réseau (réglage `cm_briefs`, réglé au Marketing ; sinon ceux de la maquette), relus. */
function sfCmBriefsReseau(): array
{
    $l = socSetting('cm_briefs');
    $l = is_array($l) && $l ? $l : SF_CM_BRIEFS_DEFAUT;
    $out = [];
    foreach (array_slice(array_values(array_filter($l, 'is_array')), 0, SF_CM_BRIEFS_MAX) as $i => $x) {
        $b = is_array($x['brief'] ?? null) ? $x['brief'] : [];
        if (!isset(SF_CM_BUTS[(string) ($b['but'] ?? '')])) { continue; }
        // Une remise ou une offre d'un modèle de brief (avant le 11/12/2026) devient « les promos du réseau » : ce que TF
        // Buddy a pour les produits, rien sinon.
        $promo = in_array($b['promo'] ?? 'non', ['remise', 'offre', 'reseau'], true) ? 'reseau' : 'non';
        $nom = mb_substr(trim((string) ($x['nom'] ?? '')), 0, 60) ?: 'Modèle ' . ($i + 1);
        if ($nom === 'La promo de la semaine') { $nom = 'Les promos du réseau'; }
        $out[] = ['id' => mb_substr((string) ($x['id'] ?? ('r' . $i)), 0, 40), 'nom' => $nom,
            'brief' => ['but' => (string) $b['but'], 'produits' => [], 'prix' => !empty($b['prix']), 'promo' => $promo,
                'remise' => null, 'offre' => null,
                'semaines' => max(1, min(3, (int) ($b['semaines'] ?? 2))), 'rythme' => max(1, min(3, (int) ($b['rythme'] ?? 2))),
                'styles' => array_values(array_intersect(sfCmMisesBrief(), array_map('strval', (array) ($b['styles'] ?? []))))]];
    }
    return $out;
}
