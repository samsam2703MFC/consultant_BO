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
    try {
        $d = TroopCm::exiger(TroopCm::appeler(['op' => 'etat'] + sfCmQui($shop), 30));
    } catch (HttpError $e) {
        return ['disponible' => false, 'erreur' => $e->getMessage(), 'calendrier' => $cal, 'postsMax' => SF_CM_POSTS_MAX];
    }
    return ['disponible' => true] + sfCmTroop($d) + ['voix' => !empty($d['voix']), 'calendrier' => $cal, 'postsMax' => SF_CM_POSTS_MAX];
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
    return array_values(array_filter(sfModeles(true), static fn ($m) => empty($m['trooper']) && ($avecGamme || empty($m['gamme']))
        && ((!empty($m['fb']) && $r['fb']) || (!empty($m['ig']) && $r['ig'] && !socIgUnique()))
        && ($m['photo'] ?? 'catalogue') !== 'upload'));
}

/** Ce que Troop lit pour proposer (il ne voit rien d'autre de la boutique). */
function sfCmContexte(string $shop): array
{
    $r = sfRegles();
    $modeles = array_map(static fn ($m) => [
        'id' => (string) $m['id'], 'nom' => (string) ($m['name'] ?? ''), 'type' => (string) ($m['type'] ?? ''), 'produit' => (string) ($m['product'] ?? 'aucun'),
        'promo' => ['kind' => (string) ($m['promo']['kind'] ?? 'aucune'), 'min' => (int) ($m['promo']['min'] ?? 5), 'max' => min((int) ($m['promo']['max'] ?? 30), (int) $r['remiseMax']),
            'offres' => array_values(array_map('strval', (array) ($m['promo']['offres'] ?? [])))],
        'periode' => !empty($m['period']), 'libre' => (int) ($m['free'] ?? 0), 'texte' => (string) ($m['text'] ?? ''),
    ], sfCmModeles());
    $cat = sfCatalogue($shop);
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
        'fond' => is_string($p['fond'] ?? null) ? $p['fond'] : null, 'mise' => is_string($p['mise'] ?? null) ? $p['mise'] : null,
        'produits' => is_array($p['produits'] ?? null) ? array_values(array_map('strval', array_filter($p['produits'], 'is_scalar'))) : null],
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
    if ($genre === 'proposer') {
        $jours = sfCmJours($shop, (array) ($b['jours'] ?? []));
        $demande += ['jours' => $jours, 'idee' => mb_substr(trim((string) ($b['idee'] ?? '')), 0, 500), 'nouvelle' => true];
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
    $d = TroopCm::exiger(TroopCm::appeler(['op' => 'proposer', 'demande' => $demande, 'contexte' => sfCmContexte($shop)] + sfCmQui($shop)));
    $props = sfCmNormaliser($shop, (array) ($d['propositions'] ?? []), $jours);
    return sfCmTroop($d) + ['propositions' => $props];
}

/**
 * Chaque proposition de Troop relue : un jour demandé, un modèle qu'il peut prendre, l'heure dans la plage et le délai,
 * le produit du catalogue, la remise, l'offre, le prix promotionnel, la période et la phrase dans leurs bornes. Ce qui se
 * corrige l'est (une heure, une remise ramenée dans ses bornes) ; ce qui manque est dit (`erreurs`), à reprendre dans
 * « Modifier ». Un jour, un post : le premier gardé.
 */
function sfCmNormaliser(string $shop, array $props, array $jours, bool $avecGamme = false): array
{
    $r = sfRegles();
    $s = socShop($shop) ?? throw new HttpError(404, 'boutique inconnue');
    $tpls = [];
    foreach (sfCmModeles($avecGamme) as $m) { $tpls[(string) $m['id']] = $m; }
    $cat = [];
    foreach (sfCatalogue($shop) as $p) { $cat[(string) $p['id']] = $p; }
    $out = [];
    foreach ($props as $p) {
        if (!is_array($p)) { continue; }
        $jour = (string) ($p['jour'] ?? '');
        $tpl = $tpls[(string) ($p['modele'] ?? '')] ?? null;
        if ($tpl === null || !in_array($jour, $jours, true) || isset($out[$jour])) { continue; }
        $err = [];
        $h = sfCmHeure($jour, (string) ($p['heure'] ?? ''));
        $n = ['jour' => $jour, 'heure' => $h, 'modele' => (string) $tpl['id'], 'modeleNom' => (string) ($tpl['name'] ?? ''), 'produit' => null, 'remise' => null, 'offre' => null,
            'prixPromo' => null, 'du' => null, 'au' => null, 'phrase' => null, 'idee' => mb_substr(trim((string) ($p['idee'] ?? '')), 0, 200),
            // Le fond du visuel (10/12/2026, maquette posts-variations) : une palette de la liste fermée, crème sinon.
            'fond' => socVaFond($p['fond'] ?? null),
            // La mise en page (10/12/2026, maquette posts-gabarits : « Coder les six ») : une de SOC_VA_MISES, « vitrine »
            // sinon ; « gamme » est celle du modèle « La gamme », et de lui seul.
            'mise' => socVaMise($p['mise'] ?? null), 'produits' => null, 'sansPrix' => false, 'promotion' => null];
        if (!empty($tpl['gamme'])) {
            // « La gamme » : deux ou trois produits du catalogue (le cockpit les a pris dans une même gamme ou campagne,
            // l'appelant le relit : sfAbGammeSource).
            $ids = array_values(array_unique(array_map('strval', (array) ($p['produits'] ?? []))));
            $ids = array_values(array_filter($ids, static fn ($id) => isset($cat[$id])));
            $n['produits'] = array_slice($ids, 0, 3);
            $n['mise'] = 'gamme';
            if (count($n['produits']) < 2) { $err[] = 'La gamme montre deux ou trois produits de votre catalogue.'; }
        } elseif ($n['mise'] === 'gamme') {
            $n['mise'] = 'vitrine';
        }
        // Le produit.
        $prod = null;
        if (($tpl['product'] ?? 'aucun') === 'choix') {
            $prod = $cat[(string) ($p['produit'] ?? '')] ?? null;
            if ($prod === null) { $err[] = 'Choisis un produit de ton catalogue.'; } else { $n['produit'] = (string) $prod['id']; }
        }
        $prix = $prod ? (float) str_replace(',', '.', (string) $prod['price']) : 0.0;
        // La promotion du modèle.
        $kind = (string) ($tpl['promo']['kind'] ?? 'aucune');
        // Sans prix (11/12/2026, maquette posts-prix-promos) : ni prix au texte ni au visuel ; un modèle à prix promotionnel
        // garde le sien. La promotion du réseau (`_api`) est celle que l'appelant a relue chez TF Buddy (sfPromotionsDe),
        // jamais celle de l'écran : elle porte sur le produit et vaut le jour du post.
        $n['sansPrix'] = !empty($p['sansPrix']) && $kind !== 'prix';
        $api = is_array($p['_api'] ?? null) ? $p['_api'] : null;
        if ($api !== null) {
            $court = (string) ($api['court'] ?? '') !== '' ? (string) $api['court'] : (string) ($api['nom'] ?? '');
            $n['promotion'] = ['id' => (int) ($api['id'] ?? 0), 'nom' => (string) ($api['nom'] ?? ''), 'court' => $court,
                'libelle' => (string) ($api['libelle'] ?? ''), 'du' => $api['du'] ?? null, 'au' => $api['au'] ?? null];
            if ($prod === null) { $err[] = 'Une promotion du réseau porte sur un produit : prenez un modèle avec un produit.'; }
            if (in_array($kind, ['remise', 'prix'], true)) { $err[] = 'Ce modèle a sa propre remise : prenez un modèle sans remise pour une promotion du réseau.'; }
            if (!empty($api['au']) && (string) $api['au'] < $jour) { $err[] = 'La promotion « ' . $n['promotion']['nom'] . ' » se termine le ' . sfDate((string) $api['au']) . ', avant ce post.'; }
            if (!empty($api['du']) && (string) $api['du'] > $jour) { $err[] = 'La promotion « ' . $n['promotion']['nom'] . ' » ne commence que le ' . sfDate((string) $api['du']) . '.'; }
        }
        if ($api !== null && $kind === 'offre') {
            $n['offre'] = $n['promotion']['court'];
        } elseif ($api !== null) {
            // Un modèle sans remise : la promotion vient en plus, au texte (libellé, mention) et sur le visuel.
        } elseif ($kind === 'remise') {
            $min = (int) ($tpl['promo']['min'] ?? 5); $max = min((int) ($tpl['promo']['max'] ?? 30), (int) $r['remiseMax']);
            $n['remise'] = max($min, min($max, (int) ($p['remise'] ?? $min)));
        } elseif ($kind === 'offre') {
            $offres = array_values(array_map('strval', (array) ($tpl['promo']['offres'] ?? [])));
            $n['offre'] = in_array((string) ($p['offre'] ?? ''), $offres, true) ? (string) $p['offre'] : ($offres[0] ?? null);
            if ($n['offre'] === null) { $err[] = 'Ce modèle n’a pas d’offre.'; }
        } elseif ($kind === 'prix') {
            $v = round((float) str_replace(',', '.', (string) ($p['prix_promo'] ?? $p['prixPromo'] ?? 0)), 2);
            if ($prix > 0 && ($v <= 0 || $v >= $prix || (1 - $v / $prix) * 100 > $r['remiseMax'] + 0.01)) { $err[] = 'Prix promotionnel à revoir (sous le prix, ' . $r['remiseMax'] . ' % de remise au plus).'; }
            else { $n['prixPromo'] = $v > 0 ? $v : null; }
        }
        // La période : elle couvre le jour du post et dure au plus ce que le réseau permet.
        if (!empty($tpl['period']) && $api !== null && !empty($api['du']) && !empty($api['au'])) {
            // La période est celle de la promotion du réseau.
            $n['du'] = (string) $api['du']; $n['au'] = (string) $api['au'];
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
        // La phrase libre.
        if (($libre = (int) ($tpl['free'] ?? 0)) > 0) {
            $f = trim((string) preg_replace(['#https?://\S+|www\.\S+#iu', '/[@\#]\w+/u', '/\s+/u'], ['', '', ' '], (string) ($p['phrase'] ?? '')));
            $n['phrase'] = mb_substr($f, 0, $libre);
            if ($n['phrase'] === '') { $err[] = 'Complète la phrase.'; }
        }
        // Le texte et le titre, tels qu'ils seront publiés (en français).
        $sp = static fn (string $t): string => $n['sansPrix'] ? sfSansPrix($t) : $t;
        $vars = ['produit' => $prod['name'] ?? '', 'prix' => $n['sansPrix'] ? '' : ($prod['price'] ?? ''), 'remise' => $n['remise'] ?? '', 'offre' => $n['offre'] ?? '',
            'prix_promo' => $n['prixPromo'] !== null ? number_format((float) $n['prixPromo'], 2, ',', '') : '', 'du' => $n['du'] ? sfDate($n['du']) : '', 'au' => $n['au'] ? sfDate($n['au']) : '',
            'libre' => $n['phrase'] ?? ''];
        $n['titre'] = mb_substr(strtr(sfRemplir($sp((string) ($tpl['title'] ?? $tpl['name'])), $vars), ['{ville}' => (string) $s['name']]), 0, 120);
        $texte = sfRemplir($sp((string) ($tpl['text'] ?? '')), $vars);
        if ($api !== null) { $texte = sfAjouter(sfAjouter($texte, (string) ($api['libelle'] ?? '')), (string) ($api['mention'] ?? '')); }
        $n['texte'] = (string) preg_replace('/\{[a-z_:0-9]+\}/', '', socFill($texte, $s, $prod, 'fr'));
        $n['erreurs'] = $err;
        $out[$jour] = $n;
    }
    ksort($out);
    return array_values($out);
}
