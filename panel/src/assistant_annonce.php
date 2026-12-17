<?php
/**
 * L'Assistant IA : le message du magasin, écrit par le community manager dans le cadre du réseau (16/12/2026).
 *
 * Sam : « je dois pouvoir donner au community manager le message à faire passer, et le community manager doit vérifier si
 * c'est dans le cadre », « il faut permettre à Trooper d'écrire le message que le franchisé veut donner », puis « pas
 * d'arbitrage, faire seulement tourner le moteur IA pour voir si le ton et le message vont contre le branding et la charte
 * de communication du réseau », et « Valider et coder » (maquette docs/maquettes/cm-message-cadre, voies 1 et 4 ; la
 * charte : marketing/docs/charte-communication.md).
 *
 * - L'agent dit lui-même qu'un message est à faire passer : le champ `message` de sa réponse (amSchema, community manager
 *   seul ; ce que le franchisé veut dire, ses mots). L'écran reçoit `annonce: {message}` et le fait écrire aussitôt.
 * - POST /assistant/magasin/annonce {shop, question, choix?: {a2: <rang de l'option>}} : la question GARDÉE du magasin
 *   (panel_aia_question) est relue ici — aucun texte ne vient du navigateur, un choix n'est que le rang d'une option gardée.
 *   1. Le cadre, lu au Marketing (`POST /integration/franchise/annonces`, étape `cadre`, de serveur à serveur) : les
 *      promotions de TF Buddy, le catalogue, les campagnes du réseau, la fiche du magasin, les langues de la Page, « Avec
 *      Trooper » ouvert ou non (fermé : 403, rien ne part chez Troop).
 *   2. Troop relit le message contre ce cadre et écrit le post (op `annonce` de trooper/public/trooper/api/boutique.php) :
 *      pour chaque chose dite, ok, « chez nous » (un rendez-vous du magasin), à choisir (2 ou 3 options) ou hors du cadre.
 *      Au budget IA du mois de la boutique ; épuisé : 402.
 *   3. Le texte complet passe la CHARTE DU RÉSEAU, par le moteur de Brand Guard (`bgControler(…, mecanique: false)`,
 *      marketing/src/brand_guard.php) : conforme, le post peut se programmer ; à corriger, Troop le réécrit UNE fois avec
 *      les écarts, puis il est relu ; encore hors charte, ou bloquant : il ne se programme pas et le franchisé lit la raison.
 *      Sans moteur (clé Anthropic absente ou en panne) : « pas relu », rien ne se programme. Personne au siège n'arbitre ;
 *      chaque verdict est gardé avec la version de la charte (Brand Guard › Contrôles, source « avant »). Les relectures de
 *      la charte sont payées par la clé du cockpit, pas au budget du magasin.
 *   4. L'aperçu du visuel, dessiné par le Marketing (étape `apercu` : le produit et la promotion relus, le modèle du réseau ;
 *      la phrase et le bandeau gardés, dessinés dans les trois mises en page, `images`, 16/12/2026).
 *      Sans produit : pas de visuel, donc pas de post (dit).
 *   L'annonce est gardée avec la question (colonnes `annonce`, `annonce_le`, ajoutées au premier appel) : une seconde demande
 *   la rend sans repayer. Réservée pendant l'écriture (`annonce_res`, AGN_RESERVE secondes).
 * - POST /assistant/magasin/annonce/programmer {shop, question, jour} : LE CLIC DU FRANCHISÉ — l'agent ne programme jamais
 *   seul. Rien ne part sans la charte « conforme » (409). Le Marketing (étape `programmer`, clé `annonce:<n° de la question>`)
 *   relit tout, redessine le visuel et programme par « Avec Trooper » ; jamais deux posts pour une annonce. Gardé dans
 *   `annonce_prog`, `annonce_prog_le` ; sans réponse : 504 « issue incertaine », la réservation reste six minutes.
 * - Mon texte (17/12/2026, Sam : « rajouter un input texte où tu peux mettre un texte (cloisonné par un max de caractères)
 *   avec une correction automatique et un choix éventuel des 3 versions de textes », puis « Coder la maquette » ; maquette
 *   docs/maquettes/cm-message-texte-libre) : le gérant écrit le texte du post lui-même, 500 caractères au plus. La phrase de
 *   l'image reste celle de Trooper.
 *   POST /assistant/magasin/annonce/texte {shop, question, texte} : le SEUL texte qui vient du navigateur, refusé d'emblée s'il
 *   a un lien, un @, un # ou un montant que les données ne disent pas (ceux que le Marketing permet : le prix du produit, la
 *   promotion, les campagnes). Trooper le corrige et en écrit trois versions (op `annonce_texte`, au budget IA du mois) :
 *   « Votre texte, corrigé », « Plus court », « Plus chaleureux ». Une version qui perd un mot du gérant ou qui dit un montant
 *   que le Marketing refuserait ne se choisit pas. La première qui se choisit passe la charte du réseau tout de suite.
 *   POST /assistant/magasin/annonce/texte/choisir {shop, question, version: 0..2 | null} : la version qui part (null : le texte
 *   de Trooper) ; la charte relit le titre, le bandeau et cette version (une fois par version, sans réécriture : c'est le
 *   texte du gérant). Gardé dans l'annonce (`libre`) ; « Programmer ce post » envoie la version choisie et son verdict.
 */

const AGN_RESERVE = 360;       // secondes : une écriture qui n'a pas répondu après six minutes est perdue
const AGN_DELAI = 200;         // secondes laissées à Troop (trois essais au plus)
const AGN_EN_COURS = '?';
const AGN_MESSAGE_MAX = 800;
const AGN_STATUTS = ['ok', 'magasin', 'choisir', 'hors'];
const AGN_MISES = ['vitrine', 'mot', 'rdv'];   // les trois mises en page de la phrase sur l'image (Marketing, SF_AN_MISES), la Vitrine par défaut

/** Les mises en page dessinées par le Marketing : les trois connues, des images seulement ; [] d'un Marketing d'avant. */
function agnImages(mixed $images): array
{
    $out = [];
    foreach (AGN_MISES as $m) {
        $v = is_array($images) ? ($images[$m] ?? null) : null;
        if (is_string($v) && str_starts_with($v, 'data:image/')) { $out[$m] = $v; }
    }
    return isset($out['vitrine']) ? $out : [];
}

/** Les nombres d'un texte (« 5,00 » → 5), pour comparer un message à la question du franchisé. */
function agnNombres(string $t): array
{
    preg_match_all('/\d+(?:[.,]\d+)?/', $t, $m);
    return array_values(array_unique(array_map(static fn ($x) => rtrim(rtrim(str_replace(',', '.', $x), '0'), '.') ?: '0', $m[0])));
}

/**
 * Le message à faire passer, tel que le modèle l'a relevé (`message` de sa réponse) ; null s'il n'y en a pas. Un nombre que
 * le franchisé n'a pas écrit dans sa question n'entre pas : le message est alors sa question elle-même.
 */
function agnMessage(mixed $reponse, string $question): ?string
{
    $m = is_array($reponse) && is_string($reponse['message'] ?? null) ? $reponse['message'] : '';
    $m = mb_substr(trim((string) preg_replace('/\s+/u', ' ', $m)), 0, AGN_MESSAGE_MAX);
    if ($m === '') { return null; }
    if (array_diff(agnNombres($m), agnNombres($question)) !== []) {
        $q = mb_substr(trim((string) preg_replace('/\s+/u', ' ', $question)), 0, AGN_MESSAGE_MAX);
        return $q !== '' ? $q : null;
    }
    return $m;
}

/** Ce que l'écran reçoit dans la réponse d'une question : le message à écrire, pour le community manager seul. */
function agnAnnonce(array $reponse, array $agent, string $question): ?array
{
    if (($agent['id'] ?? '') !== 'community-manager') { return null; }
    $m = agnMessage($reponse, $question);
    return $m !== null ? ['message' => $m] : null;
}

/** Les colonnes de l'annonce gardée, ajoutées à la table d'avant. */
function agnTable(): void
{
    static $fait = false;
    if ($fait) { return; }
    aiaSchema();
    if (Db::rows("SHOW COLUMNS FROM panel_aia_question LIKE 'annonce'") === []) {
        Db::exec('ALTER TABLE panel_aia_question ADD COLUMN annonce MEDIUMTEXT NULL, ADD COLUMN annonce_le DATETIME NULL, ADD COLUMN annonce_res DATETIME NULL, ADD COLUMN annonce_prog TEXT NULL, ADD COLUMN annonce_prog_le DATETIME NULL');
    }
    $fait = true;
}

/**
 * Les mots du gérant (17/12/2026, Corbais, Sam : « si le message donne une date ou un jour, il faut la garder », « et garder
 * aussi l'action dégustation, disponible, tout ces nuances sont très importantes » ; maquette
 * docs/maquettes/cm-message-visuel/date-gardee). Chaque action a sa forme française et néerlandaise, sans accents ; le jour,
 * la date (« 18 décembre », « 18/12 ») et l'heure se lisent aussi. Trooper doit les garder dans l'image et dans chaque texte.
 */
const AGN_ACTIONS = [
    ['dégustation', '/\bdegust|\bgout(?:er|ez)\b/', '/proef|proev|degust/'],
    ['disponible', '/\bdisponibles?\b|\ben vente\b/', '/beschikbaar|verkrijgbaar|te koop/'],
    ['à commander', '/command|\breserv/', '/bestel|reserv/'],
    ['nouveau', '/\bnouv(?:eau|eaux|el|elle|elles|eaute|eautes)\b/', '/\bnieuw/'],
    ['offert', '/\bofferts?\b|\bofferte?s?\b|\bgratuit/', '/gratis|cadeau|aangeboden|geschonken/'],
    ['ouvert', '/\bouverts?\b|\bouvertes?\b|\bouverture/', '/\bopen|geopend/'],
    ['fermé', '/\bferm(?:e|es|ee|ees|eture|ons|era|erons)\b/', '/gesloten|dicht\b|sluit/'],
    ['de retour', '/\bde retour\b|\breviennent\b|\brevient\b/', '/terug|opnieuw/'],
    ['livraison', '/\blivraisons?\b|\blivrons\b/', '/lever|bezorg/'],
];
const AGN_JOURS = ['lundi' => 'maandag', 'mardi' => 'dinsdag', 'mercredi' => 'woensdag', 'jeudi' => 'donderdag', 'vendredi' => 'vrijdag', 'samedi' => 'zaterdag',
    'dimanche' => 'zondag'];
const AGN_QUAND = [["aujourd'hui", "/\baujourd'hui\b/", '/\bvandaag\b/'], ['demain', '/\bdemain\b/', '/\bmorgen\b/'], ['week-end', '/\bweek-?ends?\b/', '/\bweekends?\b/']];
const AGN_MOIS = [1 => ['janvier', 'januari'], ['fevrier', 'februari'], ['mars', 'maart'], ['avril', 'april'], ['mai', 'mei'], ['juin', 'juni'], ['juillet', 'juli'],
    ['aout', 'augustus'], ['septembre', 'september'], ['octobre', 'oktober'], ['novembre', 'november'], ['decembre', 'december']];
const AGN_MOIS_DIT = [1 => 'janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];

/** Un texte en minuscules, sans accents (les regex des mots du gérant s'y appliquent). */
function agnPlat(string $t): string
{
    return strtr(mb_strtolower($t), ['à' => 'a', 'â' => 'a', 'ä' => 'a', 'á' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'î' => 'i', 'ï' => 'i',
        'ô' => 'o', 'ö' => 'o', 'ó' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c', '’' => "'"]);
}

/** Le mot trouvé est-il une consigne au community manager (« un nouveau post », « publie-le vendredi ») plutôt que le message ? */
function agnConsigne(string $plat, int $debut, int $fin): bool
{
    $apres = substr($plat, $fin, 40); $avant = substr($plat, max(0, $debut - 60), min(60, $debut));
    return (bool) preg_match('/^\W+(?:\w+\W+)?(?:post|poste|postes|posts|message|visuel|texte|publication|affiche)\b/u', $apres)
        || (bool) preg_match('/\b(?:publi\w*|programm\w*|poster|posts?)\b(?:\W+\w+){0,3}\W*$/u', $avant);
}

/** Les mots du gérant relevés dans un texte : [{cle, dit, fr, nl}] (une regex par langue, sur le texte plat). */
function agnNuances(string $texte): array
{
    $p = agnPlat($texte);
    $out = [];
    $trouve = static function (string $re) use ($p): bool {
        if (!preg_match_all($re, $p, $m, PREG_OFFSET_CAPTURE)) { return false; }
        foreach ($m[0] as [$mot, $o]) { if (!agnConsigne($p, $o, $o + strlen($mot))) { return true; } }
        return false;
    };
    foreach (AGN_ACTIONS as [$dit, $fr, $nl]) { if ($trouve($fr) || $trouve($nl)) { $out[$dit] = ['dit' => $dit, 'fr' => $fr, 'nl' => $nl]; } }
    foreach (AGN_JOURS as $fr => $nl) {
        $rf = '/\b' . $fr . 's?\b/'; $rn = '/\b' . $nl . '(?:en)?\b/';
        if ($trouve($rf) || $trouve($rn)) { $out[$fr] = ['dit' => $fr, 'fr' => $rf, 'nl' => $rn]; }
    }
    foreach (AGN_QUAND as [$dit, $fr, $nl]) { if ($trouve($fr) || $trouve($nl)) { $out[$dit] = ['dit' => $dit, 'fr' => $fr, 'nl' => $nl]; } }
    // Les dates : « 18 décembre », « 18 december », « 18/12 ». Un mois seul ne compte pas.
    $noms = implode('|', array_merge(...array_values(AGN_MOIS)));
    $dates = [];
    if (preg_match_all('/\b(\d{1,2})(?:er)?\s+(' . $noms . ')\b/', $p, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
        foreach ($m as $x) {
            if (agnConsigne($p, $x[0][1], $x[0][1] + strlen($x[0][0]))) { continue; }
            foreach (AGN_MOIS as $n => $paire) { if (in_array($x[2][0], $paire, true)) { $dates[] = [(int) $x[1][0], $n, $x[0][1]]; } }
        }
    }
    if (preg_match_all('#\b(\d{1,2})[/.](\d{1,2})\b(?![/.]\d)(?!\s*(?:€|eur))#', $p, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
        foreach ($m as $x) { if (!agnConsigne($p, $x[0][1], $x[0][1] + strlen($x[0][0]))) { $dates[] = [(int) $x[1][0], (int) $x[2][0], $x[0][1]]; } }
    }
    usort($dates, static fn ($a, $b) => $a[2] <=> $b[2]);
    foreach ($dates as [$j, $n]) {
        if ($j < 1 || $j > 31 || $n < 1 || $n > 12) { continue; }
        [$mf, $mn] = AGN_MOIS[$n];
        $num = '0?' . $j . '[/.]0?' . $n . '\b';
        $out["date:$j-$n"] = ['dit' => $j . ' ' . AGN_MOIS_DIT[$n], 'fr' => '#\b0?' . $j . '(?:er)?\s+' . $mf . '\b|\b' . $num . '#', 'nl' => '#\b0?' . $j . '\s+' . $mn . '\b|\b' . $num . '#'];
    }
    // L'heure : « 14 h », « 14h30 », « 14:00 », « 14 uur ».
    if (preg_match_all('/\b(\d{1,2})\s*(?:h(?![a-z])|:(?=\d{2})|uur\b|u\b)\s*(\d{2})?/', $p, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
        foreach ($m as $x) {
            $h = (int) $x[1][0];
            if ($h > 23 || agnConsigne($p, $x[0][1], $x[0][1] + strlen($x[0][0]))) { continue; }
            $mm = isset($x[2]) && $x[2][1] >= 0 ? $x[2][0] : '';
            $re = '/\b0?' . $h . '\s*(?:h|:|uur|u\b)/';
            $out["heure:$h"] = ['dit' => $h . ' h' . ($mm !== '' && $mm !== '00' ? $mm : ''), 'fr' => $re, 'nl' => $re];
        }
    }
    return array_values($out);
}

/** Ce qui manque d'eux dans ce que Trooper a écrit : [{dit, ou: [image | langue…]}]. L'image (titre et bandeau) dans la langue de la Page, puis chaque texte. */
function agnNuancesManquantes(array $a, array $nuances, array $page): array
{
    $L = $page[0] ?? 'fr';
    $image = agnPlat(($a['titre'] ?? '') . ' ' . ($a['bandeau'] ?? ''));
    $out = [];
    foreach ($nuances as $n) {
        $ou = [];
        if (!preg_match($n[$L === 'nl' ? 'nl' : 'fr'], $image)) { $ou[] = 'image'; }
        foreach ((array) ($a['textes'] ?? []) as $l => $t) { if (!preg_match($n[$l === 'nl' ? 'nl' : 'fr'], agnPlat((string) $t))) { $ou[] = (string) $l; } }
        if ($ou !== []) { $out[] = ['dit' => $n['dit'], 'ou' => $ou]; }
    }
    return $out;
}

/** Les écarts « mots-du-gerant » rendus à Trooper pour sa réécriture (la forme de ceux de la charte). */
function agnEcartsMots(array $manque): array
{
    $noms = ['image' => 'l’image', 'fr' => 'le texte français', 'nl' => 'le texte néerlandais'];
    return array_map(static function (array $m) use ($noms): array {
        $ou = array_map(static fn ($o) => $noms[$o] ?? $o, $m['ou']);
        $dernier = array_pop($ou);
        return ['regle' => 'mots-du-gerant', 'libelle' => 'Les mots du gérant', 'constat' => 'il manque « ' . $m['dit'] . ' » dans ' . ($ou !== [] ? implode(', ', $ou) . ' et ' : '') . $dernier,
            'correction' => 'garder « ' . $m['dit'] . ' » tel quel, dans le titre ou le bandeau de l’image et dans chaque texte, sans en changer le sens'];
    }, array_slice($manque, 0, 8));
}

const AGN_LIBRE_MAX = 500;      // le texte du gérant, et chacune de ses trois versions
const AGN_VERSIONS = ['corrige' => 'Votre texte, corrigé', 'court' => 'Plus court', 'chaleureux' => 'Plus chaleureux'];

/** Le texte du gérant tel qu'il l'a tapé : les espaces réduits, deux sauts de ligne au plus ; '' s'il n'y a rien. */
function agnLibreTexte(mixed $t): string
{
    return is_string($t) ? trim((string) preg_replace(["/\r/u", "/[ \t\x{00A0}]+/u", "/ *\n */u", "/\n{3,}/u"], ['', ' ', "\n", "\n\n"], $t)) : '';
}

/**
 * Les montants qu'un texte du post peut dire : ceux que le Marketing permet à la programmation (sfAnProgrammer) — le prix du
 * produit du post, sa promotion, le message des campagnes et leurs promotions reliées.
 */
function agnMontantsPermis(array $cadre, array $a): array
{
    $t = [];
    foreach ((array) ($cadre['produits'] ?? []) as $p) { if ((string) ($p['id'] ?? '') === (string) ($a['produit'] ?? '') && $a['produit'] !== '') { $t[] = (string) ($p['prix'] ?? ''); } }
    foreach ((array) ($cadre['promotions'] ?? []) as $p) {
        if ((string) ($p['id'] ?? '') === (string) ($a['promotion'] ?? '') && $a['promotion'] !== '') { $t[] = ($p['libelle'] ?? '') . ' ' . ($p['mention'] ?? '') . ' ' . ($p['quand'] ?? ''); }
    }
    foreach ((array) ($cadre['campagnes'] ?? []) as $c) {
        $t[] = (string) ($c['dire'] ?? '');
        foreach ((array) ($c['promotions'] ?? []) as $p) { $t[] = (string) ($p['detail'] ?? ''); }
    }
    return agnNombres(implode(' ', $t));
}

/** Un texte du gérant ou une de ses versions, relu comme le Marketing le relira : la raison du refus, ou ''. */
function agnLibreRefus(string $t, array $permis): string
{
    if (mb_strlen($t) > AGN_LIBRE_MAX) { return AGN_LIBRE_MAX . ' caractères au plus.'; }
    if (preg_match('#https?://|www\.|@\w|\#\w#iu', $t)) { return 'Pas de lien, de compte (@) ni de hashtag (#) dans le texte du post.'; }
    preg_match_all('/(\d+(?:[.,]\d+)?)\s*(?:€|%|eur\b|euros?\b)|[−-]\s*(\d+(?:[.,]\d+)?)\s*%/iu', $t, $m, PREG_SET_ORDER);
    foreach ($m as $x) {
        $v = $x[1] !== '' ? $x[1] : ($x[2] ?? '');
        if (!in_array(agnNombres($v)[0] ?? '', $permis, true)) {
            return '« ' . trim($x[0]) . ' » : un prix ou une remise vient de TF Buddy (le produit et la promotion de ce post), pas du texte.';
        }
    }
    return '';
}

/** Les mots du gérant qui manquent dans une version (chaque langue) : leurs noms. */
function agnLibreManque(array $textes, array $nuances): array
{
    $out = [];
    foreach ($nuances as $n) {
        foreach ($textes as $l => $t) { if (!preg_match($n[$l === 'nl' ? 'nl' : 'fr'], agnPlat((string) $t))) { $out[] = $n['dit']; break; } }
    }
    return $out;
}

/** Ce que Troop a rendu pour le texte du gérant (liste blanche) ; null s'il est illisible. */
function agnLibreVue(mixed $j, array $langues): ?array
{
    if (!is_array($j) || !is_array($j['versions'] ?? null)) { return null; }
    $versions = [];
    foreach (array_values($j['versions']) as $i => $v) {
        $cle = is_array($v) ? (string) ($v['cle'] ?? '') : '';
        if (!isset(AGN_VERSIONS[$cle]) || array_search($cle, array_keys(AGN_VERSIONS), true) !== $i) { return null; }
        $textes = [];
        foreach ($langues as $l) {
            $t = agnLibreTexte($v['textes'][$l] ?? null);
            if ($t === '' || mb_strlen($t) > AGN_LIBRE_MAX) { return null; }
            $textes[$l] = $t;
        }
        $versions[] = ['cle' => $cle, 'nom' => AGN_VERSIONS[$cle], 'textes' => $textes];
    }
    if (count($versions) !== count(AGN_VERSIONS)) { return null; }
    $corr = [];
    foreach (array_slice(array_filter((array) ($j['corrections'] ?? []), 'is_array'), 0, 20) as $c) {
        $av = mb_substr(trim((string) ($c['avant'] ?? '')), 0, 60); $ap = mb_substr(trim((string) ($c['apres'] ?? '')), 0, 60);
        if ($av !== '' && $ap !== '' && $av !== $ap) { $corr[] = ['avant' => $av, 'apres' => $ap]; }
    }
    return ['corrections' => $corr, 'versions' => $versions];
}

/** La version choisie du texte du gérant et son verdict de la charte : [version, charte] ; null si le texte de Trooper part. */
function agnLibreChoisi(array $a): ?array
{
    $L = is_array($a['libre'] ?? null) ? $a['libre'] : null;
    $k = $L['choisi'] ?? null;
    if ($L === null || !is_int($k) || !isset($L['versions'][$k])) { return null; }
    return [$L['versions'][$k], is_array($L['chartes'][$k] ?? null) ? $L['chartes'][$k] : null];
}

/** Le verdict de la charte sur une version du gérant : relu une fois, sans réécriture (c'est son texte). */
function agnLibreCharte(array $a, array $version, int $sid, string $nom, callable $charte): array
{
    $v = agnVerdict($charte(agnCharteTexte(['titre' => $a['titre'] ?? '', 'bandeau' => $a['bandeau'] ?? '', 'textes' => $version['textes']], $a['page'] ?? []), $nom, $sid,
        is_array($a['magasin'] ?? null) ? $a['magasin'] : []));
    return ['statut' => $v['statut'], 'score' => $v['score'], 'message' => $v['message'], 'version' => $v['version'], 'premier' => $v['statut'], 'reecrit' => false,
        'lignes' => agnCharteLignes($v, null), 'regles' => function_exists('bgRegles') ? count(bgRegles()) : 0];
}

/** Ce que l'écran reçoit du texte du gérant ; null s'il n'en a pas écrit. */
function agnLibreEcran(array $a): ?array
{
    $L = is_array($a['libre'] ?? null) ? $a['libre'] : null;
    if ($L === null) { return null; }
    $ch = agnLibreChoisi($a);
    return ['saisi' => (string) ($L['saisi'] ?? ''), 'corrections' => $L['corrections'] ?? [], 'choisi' => $ch !== null ? $L['choisi'] : null,
        'versions' => array_map(static fn ($v) => ['cle' => $v['cle'], 'nom' => $v['nom'], 'textes' => $v['textes'], 'manque' => $v['manque'] ?? [], 'refus' => $v['refus'] ?? ''], $L['versions'] ?? []),
        'charte' => $ch !== null ? $ch[1] : null];
}

/** Une demande au Marketing, de serveur à serveur : [code, corps, parti] (agpAppel, src/assistant_posts.php). */
function agnMarketing(): callable
{
    return static fn (string $methode, string $chemin, ?array $corps = null, int $delai = 25): array => agpAppel($methode, $chemin, $corps, $delai);
}

/** Le cadre lu au Marketing (liste blanche) ; null s'il est illisible. */
function agnCadreVue(mixed $j): ?array
{
    if (!is_array($j) || !is_array($j['produits'] ?? null) || !is_array($j['promotions'] ?? null)) { return null; }
    $s = static fn ($v, int $n) => mb_substr(trim(is_scalar($v) ? (string) $v : ''), 0, $n);
    $promos = [];
    foreach (array_slice($j['promotions'], 0, 30) as $p) {
        if (!is_array($p) || $s($p['id'] ?? '', 20) === '') { continue; }
        $promos[] = ['id' => $s($p['id'], 20), 'nom' => $s($p['nom'] ?? '', 160), 'libelle' => $s($p['libelle'] ?? '', 300), 'quand' => $s($p['quand'] ?? '', 300),
            'mention' => $s($p['mention'] ?? '', 400), 'produits' => array_slice(array_map(static fn ($x) => mb_substr((string) $x, 0, 20), array_filter((array) ($p['produits'] ?? []), 'is_scalar')), 0, 40)];
    }
    $prods = [];
    foreach (array_slice($j['produits'], 0, 60) as $p) {
        if (!is_array($p) || $s($p['id'] ?? '', 20) === '') { continue; }
        $prods[] = ['id' => $s($p['id'], 20), 'nom' => $s($p['nom'] ?? '', 160), 'prix' => $s($p['prix'] ?? '', 20)];
    }
    $camps = [];
    foreach (array_slice((array) ($j['campagnes'] ?? []), 0, 12) as $c) {
        // Le message de la campagne pour le community manager (voie 4) : ce qu'il faut dire, ce qu'il ne faut pas dire.
        if (is_array($c) && $s($c['nom'] ?? '', 160) !== '') {
            $ligne = ['nom' => $s($c['nom'], 160), 'quand' => $s($c['quand'] ?? '', 200), 'dire' => $s($c['dire'] ?? '', 400), 'eviter' => $s($c['eviter'] ?? '', 400)];
            // Les promotions de TF Buddy reliées à la campagne (Marketing, migration 066) : nom et résumé, six au plus.
            $promos = [];
            foreach (array_slice((array) ($c['promotions'] ?? []), 0, 6) as $p) {
                if (is_array($p) && $s($p['nom'] ?? '', 190) !== '') { $promos[] = ['nom' => $s($p['nom'], 190), 'detail' => $s($p['detail'] ?? '', 400)]; }
            }
            if ($promos) { $ligne['promotions'] = $promos; }
            $camps[] = $ligne;
        }
    }
    $mg = is_array($j['magasin'] ?? null) ? $j['magasin'] : [];
    return ['langues' => array_values(array_intersect(['nl', 'fr'], array_map('strval', (array) ($j['langues'] ?? ['fr'])))) ?: ['fr'],
        'ouvert' => !empty($j['ouvert']), 'canaux' => ['fb' => !empty($j['canaux']['fb']), 'ig' => !empty($j['canaux']['ig'])],
        'magasin' => ['nom' => $s($mg['nom'] ?? '', 160), 'adresse' => $s($mg['adresse'] ?? '', 300), 'heures' => $s($mg['heures'] ?? '', 300)],
        'promotions' => $promos, 'produits' => $prods, 'campagnes' => $camps,
        'lu' => ['promotions' => !empty($j['lu']['promotions'] ?? true), 'campagnes' => !empty($j['lu']['campagnes'] ?? true)]];
}

/** Ce que Troop a rendu (liste blanche, après la vérification de Troop) ; null s'il est illisible. */
function agnTroopVue(mixed $j, array $langues): ?array
{
    if (!is_array($j) || !is_array($j['affirmations'] ?? null) || $j['affirmations'] === []) { return null; }
    $s = static fn ($v, int $n) => mb_substr(trim(is_string($v) ? $v : ''), 0, $n);
    $aff = [];
    foreach (array_slice(array_values($j['affirmations']), 0, 8) as $i => $a) {
        if (!is_array($a) || !in_array($a['statut'] ?? '', AGN_STATUTS, true)) { return null; }
        $aff[] = ['cle' => 'a' . ($i + 1), 'dit' => $s($a['dit'] ?? '', 160), 'statut' => (string) $a['statut'], 'source' => $s($a['source'] ?? '', 300),
            'options' => $a['statut'] === 'choisir' ? array_slice(array_values(array_filter(array_map(static fn ($o) => mb_substr(trim(is_string($o) ? $o : ''), 0, 80), (array) ($a['options'] ?? [])), 'strlen')), 0, 3) : []];
    }
    $textes = [];
    foreach ($langues as $l) { $t = $s($j['textes'][$l] ?? '', 700); if ($t !== '') { $textes[$l] = $t; } }
    $complet = !empty($j['complet']) && count($textes) === count($langues);
    return ['phrase' => $s($j['phrase'] ?? '', 400), 'affirmations' => $aff, 'titre' => $s($j['titre'] ?? '', 60), 'bandeau' => $s($j['bandeau'] ?? '', 40),
        'produit' => $s((string) ($j['produit'] ?? ''), 20), 'promotion' => $s((string) ($j['promotion'] ?? ''), 20), 'textes' => $complet ? $textes : [], 'complet' => $complet];
}

/** Le texte que la charte relit : le titre et le bandeau du visuel, puis le texte du post dans chaque langue. */
function agnCharteTexte(array $a, array $page = []): string
{
    $L = ['fr' => 'Texte en français', 'nl' => 'Texte en néerlandais'];
    $t = ['Titre du visuel : ' . $a['titre']];
    if ($a['bandeau'] !== '') { $t[] = 'Bandeau du visuel : ' . $a['bandeau']; }
    // Seules les langues de la Page partent : le français « pour vous relire » d'une Page en néerlandais n'est pas publié,
    // et la charte jugeait le post bilingue (vu en ligne à Halle le 16/12/2026).
    foreach ($a['textes'] as $l => $x) {
        if ($page !== [] && !in_array($l, $page, true)) { continue; }
        $t[] = ($L[$l] ?? $l) . " :\n" . $x;
    }
    return implode("\n\n", $t);
}

/**
 * La relecture par la charte du réseau, par défaut : le moteur de Brand Guard, la charte seule (les faits sont vérifiés par
 * Troop et le Marketing), le verdict gardé (Brand Guard › Contrôles, source « avant ») quand le moteur IA a lu.
 */
function agnCharteDefaut(): callable
{
    // `$fiche` : la fiche du magasin du cadre (nom, adresse, heures), à laquelle la charte compare les heures et l'adresse du post.
    return static function (string $texte, string $boutique, int $sid, array $fiche = []): array {
        if (!function_exists('bgControler')) { return ['statut' => 'conforme', 'score' => 0, 'ecarts' => [], 'message' => '', 'charteVersion' => '', 'moteur' => 'aucun', 'modele' => null, 'erreur' => 'Brand Guard absent']; }
        $v = bgControler($texte, [], $boutique, [], false, $fiche);
        if (($v['moteur'] ?? '') === 'claude' && function_exists('bgEnregistrer')) {
            try { bgEnregistrer($v, ['shopId' => $sid, 'boutique' => $boutique, 'source' => 'avant', 'texte' => $texte]); }
            catch (Throwable $e) { error_log('assistant_annonce : verdict non gardé — ' . $e->getMessage()); }
        }
        return $v;
    };
}

/** Un verdict de la charte, réduit à ce qui est gardé. Sans le moteur IA, le texte n'est « pas relu ». */
function agnVerdict(array $v): array
{
    $relu = ($v['moteur'] ?? '') === 'claude';
    $ecarts = [];
    foreach (array_slice(is_array($v['ecarts'] ?? null) ? $v['ecarts'] : [], 0, 12) as $e) {
        if (!is_array($e) || ($e['statut'] ?? 'ouvert') === 'ignore') { continue; }
        $ecarts[] = ['regle' => mb_substr((string) ($e['regle'] ?? ''), 0, 60), 'libelle' => mb_substr((string) ($e['libelle'] ?? ''), 0, 160),
            'gravite' => in_array($e['gravite'] ?? '', ['mineur', 'majeur', 'bloquant'], true) ? $e['gravite'] : 'mineur',
            'constat' => mb_substr((string) ($e['constat'] ?? ''), 0, 400), 'correction' => mb_substr((string) ($e['correction'] ?? ''), 0, 400)];
    }
    return ['statut' => $relu ? (in_array($v['statut'] ?? '', ['conforme', 'a_corriger', 'bloque'], true) ? $v['statut'] : 'bloque') : 'non_relu',
        'score' => (int) ($v['score'] ?? 0), 'message' => mb_substr(trim((string) ($v['message'] ?? '')), 0, 400), 'ecarts' => $relu ? $ecarts : [],
        'version' => mb_substr((string) ($v['charteVersion'] ?? ''), 0, 40)];
}

/**
 * La charte du réseau, avec une réécriture au plus : [verdict final, verdict du premier jet ou null, annonce (réécrite ou
 * non), raison d'une réécriture manquée ('' sinon), budget de Troop de la réécriture ou null].
 */
function agnCharte(array $a, array $corps, int $sid, string $nom, callable $appel, callable $charte, array $page = [], array $enPlus = []): array
{
    $fiche = is_array($corps['faits']['magasin'] ?? null) ? $corps['faits']['magasin'] : [];
    $v1 = agnVerdict($charte(agnCharteTexte($a, $page), $nom, $sid, $fiche));
    if ($v1['statut'] !== 'a_corriger') { return [$v1, null, $a, '', null]; }
    // Les mots du gérant qui manquent encore repartent avec les écarts de la charte : la réécriture ne les perd pas.
    try { [$code, $j] = $appel($corps + ['corriger' => ['textes' => $a['textes'], 'ecarts' => array_merge($v1['ecarts'], $enPlus)]], AGN_DELAI); }
    catch (Throwable $e) { [$code, $j] = [0, null]; }
    $b = (int) $code === 200 ? agnTroopVue($j, $corps['langues']) : null;
    if ($b === null || !$b['complet']) {
        $raison = (int) $code === 402 ? 'Le budget IA du mois est épuisé : le texte n’a pas pu être réécrit.' : 'Le texte n’a pas pu être réécrit pour la charte.';
        return [$v1, null, $a, $raison, null];
    }
    $v2 = agnVerdict($charte(agnCharteTexte($b, $page), $nom, $sid, $fiche));
    return [$v2, $v1, $b, '', is_array($j) ? ($j['budget'] ?? null) : null];
}

/** Les lignes du tableau « Relu contre la charte » : chaque écart du premier jet et ce qu'il est devenu. */
function agnCharteLignes(array $final, ?array $premier): array
{
    $L = [];
    $restent = [];
    foreach ($final['ecarts'] as $e) { $restent[$e['regle']] = $e; }
    foreach ($premier !== null ? $premier['ecarts'] : [] as $e) {
        $r = $restent[$e['regle']] ?? null;
        $L[] = ['regle' => $e['regle'], 'libelle' => $e['libelle'], 'constat' => $e['constat'], 'issue' => $r === null ? 'reecrit' : $r['gravite'], 'correction' => $e['correction']];
        unset($restent[$e['regle']]);
    }
    foreach ($restent as $e) { $L[] = ['regle' => $e['regle'], 'libelle' => $e['libelle'], 'constat' => $e['constat'], 'issue' => $e['gravite'], 'correction' => $e['correction']]; }
    return $L;
}

/** L'annonce gardée (un JSON) ; null si rien n'est gardé. */
function agnVue(mixed $s): ?array
{
    $j = is_string($s) && $s !== '' ? json_decode($s, true) : null;
    return is_array($j) && is_array($j['affirmations'] ?? null) ? $j : null;
}

/** La programmation gardée ; null si rien n'est fait (vide, ou la réservation « ? »). */
function agnProgVue(mixed $s): ?array
{
    $j = is_string($s) && $s !== AGN_EN_COURS ? json_decode($s, true) : null;
    return is_array($j) && agpJour($j['jour'] ?? null) !== '' ? $j : null;
}

/** Le post peut-il se programmer ? '' si oui, sinon la raison dite au franchisé. */
function agnPasProgrammable(array $a): string
{
    if (empty($a['complet'])) { return 'Choisissez d’abord ce qui reste à préciser.'; }
    // Le texte du gérant, s'il en a choisi une version : son verdict à lui ; l'image reste celle de Trooper.
    $libre = agnLibreChoisi($a);
    $st = $libre !== null ? ($libre[1]['statut'] ?? '') : ($a['charte']['statut'] ?? '');
    if ($st === 'non_relu') { return 'La charte du réseau n’a pas pu relire le texte pour l’instant : il ne se programme pas. Réessayez plus tard.'; }
    if ($st === 'bloque') { return 'Hors de la charte du réseau sur un point bloquant : ce post ne part pas.' . ($libre !== null ? ' Choisissez une autre version, ou changez votre texte.' : ''); }
    if ($st === 'a_corriger') { return $libre !== null ? 'Votre texte est hors de la charte du réseau : choisissez une autre version, ou changez-le.' : 'Encore hors de la charte du réseau après réécriture : ce post ne part pas. Dites-le autrement.'; }
    if ($st !== 'conforme') { return 'La charte du réseau n’a pas relu ce texte.'; }
    // Les mots du gérant : avec son texte, seuls comptent ceux qui manquent à l'image (les siens sont relus par version).
    $manque = array_values(array_filter((array) ($libre !== null && is_array($a['nuancesImage'] ?? null) ? $a['nuancesImage'] : ($a['nuances'] ?? [])), 'is_string'));
    if ($manque !== []) {
        $dits = array_map(static fn ($d) => '« ' . $d . ' »', $manque);
        $der = array_pop($dits);
        return 'Votre message dit ' . ($dits !== [] ? implode(', ', $dits) . ' et ' : '') . $der . ' : Trooper ne l’a pas gardé dans l’image ou le texte, même après réécriture, '
            . 'ce post ne part pas. Redemandez-le en reprenant ces mots.';
    }
    if (($a['produit'] ?? '') === '') { return 'Le post d’un message montre un produit : sans produit, il n’y a pas de visuel, donc pas de post.'; }
    if (($a['image'] ?? '') === '') { return $a['apercuErreur'] ?? 'Le visuel n’a pas pu être dessiné.'; }
    return '';
}

/** Les campagnes du magasin qui ont un message pour le community manager ou des promotions de TF Buddy reliées : le cadre du post (voie 4), dit à l'écran. */
function agnCadreCampagnes(array $campagnes): array
{
    $out = [];
    foreach ($campagnes as $c) {
        if (is_array($c) && (($c['dire'] ?? '') !== '' || ($c['eviter'] ?? '') !== '' || !empty($c['promotions']))) {
            $l = ['nom' => (string) $c['nom'], 'dire' => (string) ($c['dire'] ?? ''), 'eviter' => (string) ($c['eviter'] ?? '')];
            if (!empty($c['promotions'])) { $l['promotions'] = $c['promotions']; }
            $out[] = $l;
        }
    }
    return array_slice($out, 0, 3);
}

/** Ce que l'écran reçoit d'une annonce gardée. */
function agnEcran(array $a, int $qid, ?array $prog = null): array
{
    $raison = agnPasProgrammable($a);
    return ['question' => $qid, 'message' => $a['message'] ?? '', 'phrase' => $a['phrase'] ?? '', 'affirmations' => $a['affirmations'] ?? [],
        'titre' => $a['titre'] ?? '', 'bandeau' => $a['bandeau'] ?? '', 'textes' => $a['textes'] ?? [], 'langues' => $a['langues'] ?? ['fr'],
        'page' => $a['page'] ?? ['fr'], 'complet' => !empty($a['complet']), 'choix' => $a['choix'] ?? [], 'image' => $a['image'] ?? '',
        'jour' => $a['jour'] ?? '', 'canaux' => $a['canaux'] ?? ['fb' => false, 'ig' => false], 'charte' => $a['charte'] ?? null,
        'reecriture' => $a['reecriture'] ?? '', 'programmable' => $raison === '', 'raison' => $raison, 'programme' => $prog, 'cadre' => $a['cadre'] ?? [],
        'images' => agnImages($a['images'] ?? null), 'manque' => array_values(array_filter((array) ($a['nuances'] ?? []), 'is_string')),
        'libre' => agnLibreEcran($a), 'libreMax' => AGN_LIBRE_MAX];
}

/**
 * POST /assistant/magasin/annonce {shop, question, choix?} → {annonce, budget} ; {annonce, deja: true} si rien n'est à
 * refaire. `$appel` (Troop), `$marketing` et `$charte` (tests) : à la place d'agtTroopAppel, d'agpAppel et de Brand Guard.
 */
function wr_assistant_annonce(?callable $appel = null, ?callable $marketing = null, ?callable $charte = null): array
{
    $appel ??= 'agtTroopAppel';
    $marketing ??= agnMarketing();
    $charte ??= agnCharteDefaut();
    $b = body();
    $sid = agvEntier($b['shop'] ?? null); $qid = agvEntier($b['question'] ?? null);
    if ($sid <= 0 || $qid <= 0) { http_response_code(422); return ['error' => 'magasin ou question manquant']; }
    try {
        agnTable();
        $q = Db::row('SELECT id, shop_id, coach, question, reponse, annonce, annonce_prog FROM panel_aia_question WHERE id = ? AND shop_id = ?', [$qid, $sid]);
    } catch (Throwable $e) { error_log('assistant_annonce : ' . $e->getMessage()); http_response_code(503); return ['error' => 'La question n’a pas pu être relue. Réessayez.']; }
    $message = $q !== null && ($q['coach'] ?? '') === agtCleGardee('community-manager') ? agnMessage(json_decode((string) ($q['reponse'] ?? ''), true), (string) ($q['question'] ?? '')) : null;
    if ($message === null) { http_response_code(404); return ['error' => 'Aucun message à écrire pour cette question.']; }
    $garde = agnVue($q['annonce'] ?? null);
    $prog = agnProgVue($q['annonce_prog'] ?? null);

    // Les choix : le rang d'une option GARDÉE, jamais un texte du navigateur.
    $choixDemandes = is_array($b['choix'] ?? null) ? $b['choix'] : [];
    if ($choixDemandes === []) {
        if ($garde !== null) { return ['annonce' => agnEcran($garde, $qid, $prog), 'deja' => true]; }
    } else {
        if ($garde === null) { http_response_code(422); return ['error' => 'Rien à choisir pour cette question.']; }
        if ($prog !== null || ($q['annonce_prog'] ?? null) === AGN_EN_COURS) { http_response_code(409); return ['error' => 'Ce post est déjà programmé : il ne change plus.']; }
    }
    $choix = is_array($garde['choix'] ?? null) ? $garde['choix'] : [];
    foreach ($choixDemandes as $cle => $rang) {
        $a = null;
        foreach ($garde['affirmations'] ?? [] as $x) { if (($x['cle'] ?? '') === (string) $cle) { $a = $x; break; } }
        $r = (is_int($rang) || (is_string($rang) && ctype_digit($rang))) ? (int) $rang : -1;
        if ($a === null || ($a['statut'] ?? '') !== 'choisir' || !isset($a['options'][$r])) { http_response_code(422); return ['error' => 'Ce choix n’est pas l’une des options proposées.']; }
        $choix[(string) $cle] = (string) $a['options'][$r];
    }

    // La réservation, avant tout appel : deux clics, deux onglets, une seule écriture payée.
    $pris = Db::exec('UPDATE panel_aia_question SET annonce_res = NOW() WHERE id = ? AND shop_id = ? AND (annonce_res IS NULL OR annonce_res < NOW() - INTERVAL ' . AGN_RESERVE . ' SECOND)', [$qid, $sid]);
    if ($pris !== 1) { http_response_code(409); return ['error' => 'Le community manager écrit déjà ce message : il arrive.', 'enCours' => true]; }
    $liberer = static fn () => Db::exec('UPDATE panel_aia_question SET annonce_res = NULL WHERE id = ? AND shop_id = ?', [$qid, $sid]);
    @set_time_limit(AGN_DELAI * 3 + 90);   // trois appels à Troop au plus : le premier jet, les mots du gérant, la charte

    try {
        // 1. Le cadre, au Marketing.
        [$code, $j, $parti] = $marketing('POST', '/integration/franchise/annonces', ['shop' => (string) $sid, 'etape' => 'cadre', 'message' => $message], 40);
        $cadre = $code === 200 ? agnCadreVue($j) : null;
        if ($cadre === null) {
            if ($code === 404 && $j === null) { http_response_code(502); return ['error' => 'Le Marketing ne sait pas encore lire le cadre d’un message (mise à jour à déployer).']; }
            [$st, $c] = agpRefus($code === 200 ? 500 : $code, $j, $parti, false);
            http_response_code($st); return $c;
        }
        if (!$cadre['ouvert']) { http_response_code(403); return ['error' => '« Avec Trooper » est fermé par le réseau : le message ne part pas en post.', 'ferme' => true]; }

        // 2. Troop relit et écrit. Les langues de la Page, et le français pour relire.
        $page = $cadre['langues'];
        $langues = array_values(array_unique(array_merge($page, ['fr'])));
        $bq = agtBoutique($sid);
        $corps = ['op' => 'annonce', 'client' => AGT_CLIENT, 'boutique' => ['id' => $bq['id'], 'nom' => $bq['nom'], 'ville' => $bq['court']], 'langues' => $langues,
            'message' => $message, 'faits' => ['promotions' => $cadre['promotions'], 'produits' => $cadre['produits'], 'campagnes' => $cadre['campagnes'], 'magasin' => $cadre['magasin']]]
            + ($choix !== [] ? ['choix' => $choix] : []);
        try { [$code, $j] = $appel($corps, AGN_DELAI); }
        catch (Throwable $e) { [$code, $j] = [0, null]; }
        $a = (int) $code === 200 ? agnTroopVue($j, $langues) : null;
        if ($a === null) {
            if ((int) $code === 402) { return agvRelais($sid, 402, $j, $appel, static fn (array $j): array => []); }
            if ((int) $code === 0) { http_response_code(503); return ['error' => 'Le community manager n’a pas fini à temps : réessayez dans un instant.']; }
            http_response_code(502);
            $msg = trim((string) ($j['erreur'] ?? ''));
            return ['error' => $msg !== '' && (int) $code === 502 ? $msg : 'Le message n’a pas pu être écrit. Réessayez.'];
        }
        $budget = $j['budget'] ?? null;
        // La fiche du magasin est gardée : la charte y compare les heures et l'adresse, aussi pour le texte du gérant.
        $etat = $a + ['message' => $message, 'langues' => $langues, 'page' => $page, 'choix' => $choix, 'canaux' => $cadre['canaux'], 'magasin' => $cadre['magasin'],
            'charte' => null, 'reecriture' => '', 'image' => '', 'jour' => '', 'apercuErreur' => '', 'cadre' => agnCadreCampagnes($cadre['campagnes'])];

        if ($a['complet']) {
            // 3. Les mots du gérant (l'action, le jour, la date, l'heure) : ce qui manque fait réécrire Trooper une fois.
            $ecrits = array_flip(['titre', 'bandeau', 'textes', 'produit', 'promotion']);
            $nuances = agnNuances($message . "\n" . (string) ($q['question'] ?? ''));
            if ($nuances !== [] && ($manque = agnNuancesManquantes($a, $nuances, $page)) !== []) {
                try { [$code, $j] = $appel($corps + ['corriger' => ['textes' => $a['textes'], 'ecarts' => agnEcartsMots($manque)]], AGN_DELAI); }
                catch (Throwable $e) { [$code, $j] = [0, null]; }
                $b = (int) $code === 200 ? agnTroopVue($j, $langues) : null;
                if ($b !== null && $b['complet']) { $a = $b; $etat = array_merge($etat, array_intersect_key($b, $ecrits)); $budget = $j['budget'] ?? $budget; }
            }
            // 4. La charte du réseau, une réécriture au plus.
            $enPlus = $nuances !== [] ? agnEcartsMots(agnNuancesManquantes($a, $nuances, $page)) : [];
            [$v, $v1, $a2, $raison, $b2] = agnCharte($a, $corps, $sid, $bq['nom'], $appel, $charte, $page, $enPlus);
            if ($v1 !== null) { $etat = array_merge($etat, array_intersect_key($a2, $ecrits)); $budget = $b2 ?? $budget; }
            $final = agnNuancesManquantes($etat, $nuances, $page);
            $etat['nuances'] = array_column($final, 'dit');
            $etat['nuancesImage'] = array_column(array_filter($final, static fn ($m) => in_array('image', $m['ou'], true)), 'dit');
            $etat['reecriture'] = $raison;
            $etat['charte'] = ['statut' => $v['statut'], 'score' => $v['score'], 'message' => $v['message'], 'version' => $v['version'],
                'premier' => $v1 !== null ? $v1['statut'] : $v['statut'], 'reecrit' => $v1 !== null, 'lignes' => agnCharteLignes($v, $v1),
                'regles' => function_exists('bgRegles') ? count(bgRegles()) : 0];
            // 5. L'aperçu du visuel, par le Marketing.
            if ($etat['produit'] !== '') {
                // La phrase et le bandeau GARDÉS (écrits par Trooper, relus par la charte) : le Marketing les dessine dans les trois mises en page.
                [$code, $j, $parti] = $marketing('POST', '/integration/franchise/annonces', ['shop' => (string) $sid, 'etape' => 'apercu', 'produit' => $etat['produit'],
                    'promotion' => $etat['promotion'], 'titre' => (string) ($etat['titre'] ?? ''), 'bandeau' => (string) ($etat['bandeau'] ?? '')], 90);
                $img = $code === 200 && is_array($j) && is_string($j['image'] ?? null) && str_starts_with($j['image'], 'data:image/') ? $j['image'] : '';
                $etat['image'] = $img;
                $etat['images'] = $img !== '' ? agnImages($j['images'] ?? null) : [];
                $etat['jour'] = $img !== '' ? agpJour($j['jour'] ?? null) : '';
                if (is_array($j['canaux'] ?? null)) { $etat['canaux'] = ['fb' => !empty($j['canaux']['fb']), 'ig' => !empty($j['canaux']['ig'])]; }
                if ($img === '') { $etat['apercuErreur'] = $code === 200 ? 'Le visuel n’a pas pu être dessiné.' : agpRefus($code, $j, $parti, false)[1]['error']; }
                elseif (is_array($j['erreurs'] ?? null) && $j['erreurs'] !== []) { $etat['apercuErreur'] = mb_substr(implode(' ', array_map('strval', $j['erreurs'])), 0, 300); $etat['image'] = ''; $etat['images'] = []; }
            }
        }
        Db::exec('UPDATE panel_aia_question SET annonce = ?, annonce_le = NOW() WHERE id = ? AND shop_id = ?', [json_encode($etat, JSON_UNESCAPED_UNICODE), $qid, $sid]);
        if (function_exists('journalAdd')) {
            journalAdd('Dashboard', 'Assistant', null, 'Magasin ' . $sid . ' (Community manager) : message écrit dans le cadre (question ' . $qid . ')'
                . ($etat['charte'] !== null ? ' — charte : ' . $etat['charte']['statut'] . ($etat['charte']['reecrit'] ? ' après réécriture' : '') : ' — à préciser'));
        }
        return ['annonce' => agnEcran($etat, $qid), 'budget' => agtBudgetDe($budget)];
    } finally {
        $liberer();
    }
}

/**
 * POST /assistant/magasin/annonce/programmer {shop, question, jour, mise?} → {programme} ; {programme, deja: true}.
 * Le clic du franchisé. `mise` : une des trois mises en page dessinées à l'aperçu (la Vitrine sans elle) ; une annonce
 * gardée sans mises en page (un Marketing d'avant, ou écrite avant) part comme avant, sans mise. `$marketing` (tests) :
 * à la place d'agpAppel.
 */
function wr_assistant_annonce_programmer(?callable $marketing = null): array
{
    $marketing ??= agnMarketing();
    $b = body();
    $sid = agvEntier($b['shop'] ?? null); $qid = agvEntier($b['question'] ?? null); $jour = agpJour($b['jour'] ?? null);
    if ($sid <= 0 || $qid <= 0) { http_response_code(422); return ['error' => 'magasin ou question manquant']; }
    if ($jour === '') { http_response_code(422); return ['error' => 'Choisissez un jour.']; }
    $mise = ($b['mise'] ?? null) === null || $b['mise'] === '' ? 'vitrine' : $b['mise'];
    if (!in_array($mise, AGN_MISES, true)) { http_response_code(422); return ['error' => 'Mise en page : Vitrine, Le mot du boulanger ou Le rendez-vous.']; }
    try {
        agnTable();
        $q = Db::row('SELECT id, shop_id, annonce, annonce_prog FROM panel_aia_question WHERE id = ? AND shop_id = ?', [$qid, $sid]);
    } catch (Throwable $e) { error_log('assistant_annonce : ' . $e->getMessage()); http_response_code(503); return ['error' => 'La question n’a pas pu être relue. Réessayez.']; }
    $a = $q !== null ? agnVue($q['annonce'] ?? null) : null;
    if ($a === null) { http_response_code(404); return ['error' => 'Aucun message écrit pour cette question.']; }
    if (($prog = agnProgVue($q['annonce_prog'] ?? null)) !== null) { return ['programme' => $prog, 'deja' => true]; }
    if (($raison = agnPasProgrammable($a)) !== '') { http_response_code(409); return ['error' => $raison]; }
    $images = agnImages($a['images'] ?? null);
    if ($images === [] && $mise !== 'vitrine' || $images !== [] && !isset($images[$mise])) {
        http_response_code(422); return ['error' => 'Cette mise en page n’a pas été dessinée : relancez le message pour voir les trois.'];
    }
    $avecMise = $images !== [];   // la phrase n'est dessinée que dans les mises en page montrées à l'aperçu
    // Le texte qui part : la version choisie du texte du gérant, sinon celui de Trooper ; et le verdict qui va avec.
    $libre = agnLibreChoisi($a);
    $textes = $libre !== null ? $libre[0]['textes'] : $a['textes'];
    $verdict = $libre !== null ? $libre[1] : $a['charte'];
    $pris = Db::exec('UPDATE panel_aia_question SET annonce_prog = ?, annonce_prog_le = NOW() WHERE id = ? AND shop_id = ? AND (annonce_prog IS NULL OR annonce_prog = \'\' OR (annonce_prog = ? AND annonce_prog_le < NOW() - INTERVAL ' . AGN_RESERVE . ' SECOND))',
        [AGN_EN_COURS, $qid, $sid, AGN_EN_COURS]);
    if ($pris !== 1) {
        http_response_code(409);
        return ['error' => 'Ce post est déjà parti, ou son envoi est resté sans réponse : issue incertaine. Regardez le calendrier des Réseaux sociaux avant de recommencer.', 'incertain' => true];
    }
    $liberer = static fn () => Db::exec('UPDATE panel_aia_question SET annonce_prog = NULL, annonce_prog_le = NULL WHERE id = ? AND shop_id = ? AND annonce_prog = ?', [$qid, $sid, AGN_EN_COURS]);
    [$code, $j, $parti] = $marketing('POST', '/integration/franchise/annonces', ['shop' => (string) $sid, 'etape' => 'programmer', 'cle' => 'annonce:' . $qid, 'jour' => $jour,
        'produit' => $a['produit'], 'promotion' => $a['promotion'], 'titre' => $a['titre'], 'bandeau' => (string) ($a['bandeau'] ?? ''),
        'texte' => array_intersect_key($textes, array_flip($a['page'] ?? ['fr'])),
        'charte' => ['statut' => $verdict['statut'], 'version' => $verdict['version']]] + ($avecMise ? ['mise' => $mise] : []), 60);
    if ($code !== 200 || !is_array($j) || empty($j['ok']) || agpJour($j['jour'] ?? null) === '') {
        [$st, $corps] = agpRefus($code === 200 ? 500 : $code, $j, $parti, true);
        if ($st !== 504) { $liberer(); }   // un refus net libère ; une issue incertaine garde la réservation
        http_response_code($st);
        return $corps;
    }
    $sem = agpSemaines([$j['semaine'] ?? null]);
    $prog = ['jour' => (string) $j['jour'], 'heure' => mb_substr((string) ($j['heure'] ?? ''), 0, 5), 'statut' => mb_substr((string) ($j['statut'] ?? ''), 0, 40),
        'titre' => mb_substr((string) ($j['titre'] ?? ''), 0, 200), 'canaux' => ['fb' => !empty($j['canaux']['fb']), 'ig' => !empty($j['canaux']['ig'])],
        'semaine' => $sem[0] ?? null, 'deja' => !empty($j['deja'])] + ($avecMise ? ['mise' => $mise] : []) + ($libre !== null ? ['texte' => $libre[0]['cle']] : []);
    Db::exec('UPDATE panel_aia_question SET annonce_prog = ?, annonce_prog_le = NOW() WHERE id = ? AND shop_id = ?', [json_encode($prog, JSON_UNESCAPED_UNICODE), $qid, $sid]);
    if (function_exists('journalAdd')) {
        journalAdd('Dashboard', 'Assistant', null, 'Magasin ' . $sid . ' (Community manager) : message « ' . $a['titre'] . ' » ' . ($prog['deja'] ? 'déjà programmé' : 'programmé par le franchisé')
            . ' — ' . $prog['jour'] . ' ' . $prog['heure'] . ' (' . $prog['statut'] . ', charte ' . $verdict['version'] . ($avecMise ? ', mise en page ' . $mise : '')
            . ($libre !== null ? ', texte du gérant : ' . $libre[0]['nom'] : '') . ')');
    }
    return ['programme' => $prog];
}

/**
 * POST /assistant/magasin/annonce/texte {shop, question, texte} → {annonce, budget} ; {annonce, deja: true} pour le même
 * texte. Le texte du gérant, corrigé par Trooper en trois versions ; la première qui se choisit passe la charte. `$appel`
 * (Troop), `$marketing` et `$charte` (tests) : à la place d'agtTroopAppel, d'agpAppel et de Brand Guard.
 */
function wr_assistant_annonce_texte(?callable $appel = null, ?callable $marketing = null, ?callable $charte = null): array
{
    $appel ??= 'agtTroopAppel';
    $marketing ??= agnMarketing();
    $charte ??= agnCharteDefaut();
    $b = body();
    $sid = agvEntier($b['shop'] ?? null); $qid = agvEntier($b['question'] ?? null);
    if ($sid <= 0 || $qid <= 0) { http_response_code(422); return ['error' => 'magasin ou question manquant']; }
    $texte = agnLibreTexte($b['texte'] ?? null);
    if ($texte === '') { http_response_code(422); return ['error' => 'Écrivez votre texte.']; }
    if (mb_strlen($texte) > AGN_LIBRE_MAX) { http_response_code(422); return ['error' => 'Votre texte : ' . AGN_LIBRE_MAX . ' caractères au plus.']; }
    try {
        agnTable();
        $q = Db::row('SELECT id, shop_id, question, annonce, annonce_prog FROM panel_aia_question WHERE id = ? AND shop_id = ?', [$qid, $sid]);
    } catch (Throwable $e) { error_log('assistant_annonce : ' . $e->getMessage()); http_response_code(503); return ['error' => 'La question n’a pas pu être relue. Réessayez.']; }
    $a = $q !== null ? agnVue($q['annonce'] ?? null) : null;
    if ($a === null || empty($a['complet'])) { http_response_code(409); return ['error' => 'Le post n’est pas encore écrit : votre texte viendra le remplacer ensuite.']; }
    $prog = agnProgVue($q['annonce_prog'] ?? null);
    if ($prog !== null || ($q['annonce_prog'] ?? null) === AGN_EN_COURS) { http_response_code(409); return ['error' => 'Ce post est déjà programmé : il ne change plus.']; }
    if (is_array($a['libre'] ?? null) && ($a['libre']['saisi'] ?? null) === $texte) { return ['annonce' => agnEcran($a, $qid), 'deja' => true]; }

    $pris = Db::exec('UPDATE panel_aia_question SET annonce_res = NOW() WHERE id = ? AND shop_id = ? AND (annonce_res IS NULL OR annonce_res < NOW() - INTERVAL ' . AGN_RESERVE . ' SECOND)', [$qid, $sid]);
    if ($pris !== 1) { http_response_code(409); return ['error' => 'Le community manager écrit déjà ce post : réessayez dans un instant.', 'enCours' => true]; }
    @set_time_limit(AGN_DELAI + 120);
    try {
        // Le cadre, au Marketing : les faits de Trooper, et les montants que le Marketing permettra.
        [$code, $j, $parti] = $marketing('POST', '/integration/franchise/annonces', ['shop' => (string) $sid, 'etape' => 'cadre', 'message' => (string) ($a['message'] ?? '')], 40);
        $cadre = $code === 200 ? agnCadreVue($j) : null;
        if ($cadre === null) {
            if ($code === 404 && $j === null) { http_response_code(502); return ['error' => 'Le Marketing ne sait pas encore lire le cadre d’un message (mise à jour à déployer).']; }
            [$st, $c] = agpRefus($code === 200 ? 500 : $code, $j, $parti, false);
            http_response_code($st); return $c;
        }
        if (!$cadre['ouvert']) { http_response_code(403); return ['error' => '« Avec Trooper » est fermé par le réseau : le message ne part pas en post.', 'ferme' => true]; }
        $permis = agnMontantsPermis($cadre, $a);
        // Refusé d'emblée, sans rien payer : ce que le Marketing refuserait à la programmation.
        if (($r = agnLibreRefus($texte, $permis)) !== '') { http_response_code(422); return ['error' => $r]; }

        $nuances = agnNuances($texte);
        $langues = $a['langues'] ?? ['fr'];
        $bq = agtBoutique($sid);
        $corps = ['op' => 'annonce_texte', 'client' => AGT_CLIENT, 'boutique' => ['id' => $bq['id'], 'nom' => $bq['nom'], 'ville' => $bq['court']], 'langues' => $langues,
            'texte' => $texte, 'nuances' => array_column($nuances, 'dit'),
            'faits' => ['promotions' => $cadre['promotions'], 'produits' => $cadre['produits'], 'campagnes' => $cadre['campagnes'], 'magasin' => $cadre['magasin']]];
        try { [$code, $j] = $appel($corps, AGN_DELAI); }
        catch (Throwable $e) { [$code, $j] = [0, null]; }
        $v = (int) $code === 200 ? agnLibreVue($j, $langues) : null;
        if ($v === null) {
            if ((int) $code === 402) { return agvRelais($sid, 402, $j, $appel, static fn (array $j): array => []); }
            if ((int) $code === 0) { http_response_code(503); return ['error' => 'Le community manager n’a pas fini à temps : réessayez dans un instant.']; }
            http_response_code(502);
            $msg = trim((string) ($j['erreur'] ?? ''));
            return ['error' => $msg !== '' && (int) $code === 502 ? $msg : 'Votre texte n’a pas pu être corrigé. Réessayez.'];
        }
        $page = $a['page'] ?? ['fr'];
        foreach ($v['versions'] as $k => $x) {
            $v['versions'][$k]['manque'] = agnLibreManque($x['textes'], $nuances);
            $refus = '';
            foreach (array_intersect_key($x['textes'], array_flip($page)) as $t) { if (($refus = agnLibreRefus($t, $permis)) !== '') { break; } }
            $v['versions'][$k]['refus'] = $refus;
        }
        $a['magasin'] = $cadre['magasin'];
        $a['libre'] = ['saisi' => $texte, 'corrections' => $v['corrections'], 'versions' => $v['versions'], 'choisi' => null, 'chartes' => []];
        // La première version qui se choisit passe la charte tout de suite : « Votre texte, corrigé » d'ordinaire.
        foreach ($v['versions'] as $k => $x) {
            if ($x['manque'] === [] && $x['refus'] === '') { $a['libre']['chartes'][$k] = agnLibreCharte($a, $x, $sid, $bq['nom'], $charte); $a['libre']['choisi'] = $k; break; }
        }
        Db::exec('UPDATE panel_aia_question SET annonce = ?, annonce_le = NOW() WHERE id = ? AND shop_id = ?', [json_encode($a, JSON_UNESCAPED_UNICODE), $qid, $sid]);
        if (function_exists('journalAdd')) {
            $ch = agnLibreChoisi($a);
            journalAdd('Dashboard', 'Assistant', null, 'Magasin ' . $sid . ' (Community manager) : texte du gérant corrigé en trois versions (question ' . $qid . ')'
                . ($ch !== null ? ' — ' . $ch[0]['nom'] . ', charte : ' . ($ch[1]['statut'] ?? '?') : ' — aucune version ne se choisit'));
        }
        return ['annonce' => agnEcran($a, $qid), 'budget' => agtBudgetDe($j['budget'] ?? null)];
    } finally {
        Db::exec('UPDATE panel_aia_question SET annonce_res = NULL WHERE id = ? AND shop_id = ?', [$qid, $sid]);
    }
}

/**
 * POST /assistant/magasin/annonce/texte/choisir {shop, question, version: 0..2 | null} → {annonce}. La version du texte du
 * gérant qui part (null : le texte de Trooper) ; relue par la charte la première fois. `$charte` (tests) : Brand Guard.
 */
function wr_assistant_annonce_texte_choisir(?callable $charte = null): array
{
    $charte ??= agnCharteDefaut();
    $b = body();
    $sid = agvEntier($b['shop'] ?? null); $qid = agvEntier($b['question'] ?? null);
    if ($sid <= 0 || $qid <= 0) { http_response_code(422); return ['error' => 'magasin ou question manquant']; }
    $rang = $b['version'] ?? null;
    if ($rang !== null && !(is_int($rang) || (is_string($rang) && ctype_digit($rang)))) { http_response_code(422); return ['error' => 'version : 0, 1, 2 ou rien.']; }
    try {
        agnTable();
        $q = Db::row('SELECT id, shop_id, annonce, annonce_prog FROM panel_aia_question WHERE id = ? AND shop_id = ?', [$qid, $sid]);
    } catch (Throwable $e) { error_log('assistant_annonce : ' . $e->getMessage()); http_response_code(503); return ['error' => 'La question n’a pas pu être relue. Réessayez.']; }
    $a = $q !== null ? agnVue($q['annonce'] ?? null) : null;
    if ($a === null || !is_array($a['libre'] ?? null)) { http_response_code(404); return ['error' => 'Pas de texte à vous pour ce post.']; }
    if (agnProgVue($q['annonce_prog'] ?? null) !== null || ($q['annonce_prog'] ?? null) === AGN_EN_COURS) { http_response_code(409); return ['error' => 'Ce post est déjà programmé : il ne change plus.']; }
    if ($rang === null) {
        $a['libre']['choisi'] = null;
    } else {
        $k = (int) $rang;
        $x = $a['libre']['versions'][$k] ?? null;
        if (!is_array($x)) { http_response_code(422); return ['error' => 'Cette version n’existe pas.']; }
        if (($x['manque'] ?? []) !== []) { http_response_code(422); return ['error' => 'Cette version perd « ' . implode(' », « ', $x['manque']) . ' » : elle ne part pas.']; }
        if (($x['refus'] ?? '') !== '') { http_response_code(422); return ['error' => $x['refus']]; }
        if (!is_array($a['libre']['chartes'][$k] ?? null)) {
            $pris = Db::exec('UPDATE panel_aia_question SET annonce_res = NOW() WHERE id = ? AND shop_id = ? AND (annonce_res IS NULL OR annonce_res < NOW() - INTERVAL ' . AGN_RESERVE . ' SECOND)', [$qid, $sid]);
            if ($pris !== 1) { http_response_code(409); return ['error' => 'La charte relit déjà ce texte : réessayez dans un instant.', 'enCours' => true]; }
            try { $a['libre']['chartes'][$k] = agnLibreCharte($a, $x, $sid, agtBoutique($sid)['nom'], $charte); }
            finally { Db::exec('UPDATE panel_aia_question SET annonce_res = NULL WHERE id = ? AND shop_id = ?', [$qid, $sid]); }
        }
        $a['libre']['choisi'] = $k;
    }
    Db::exec('UPDATE panel_aia_question SET annonce = ? WHERE id = ? AND shop_id = ?', [json_encode($a, JSON_UNESCAPED_UNICODE), $qid, $sid]);
    return ['annonce' => agnEcran($a, $qid)];
}
