<?php
declare(strict_types=1);

/**
 * Assistant IA : le community manager prépare et programme des posts, sur place (09/12/2026, Sam : « l'agent doit être
 * capable de créer des posts en nombre, de les poster », « bloqué sur le shop en question et les directives de la
 * marque » ; maquette docs/maquettes/assistant-cm-posts validée : « oui c'est bon »).
 *
 *   GET  /assistant/magasin/posts?shop=                 le calendrier des trois semaines, les places, les règles du réseau
 *   POST /assistant/magasin/posts/propositions          {shop, genre: proposer|autre, jours, idee, propositions, jour}
 *   POST /assistant/magasin/posts/programmer            {shop, propositions} — le clic du franchisé, jamais l'agent seul
 *
 * Les posts prêts (10/12/2026, Sam : « Code A as drawn », maquette docs/maquettes/posts-variations) : le franchisé coche
 * des produits de la gamme en cours ou d'une campagne du réseau, le Marketing prépare des variations (modèle × fond, sans
 * IA), le franchisé les pose au calendrier, règle chacun dans le tiroir, puis « Programmer » (post ou dark post) :
 *   GET  /assistant/magasin/posts/produits?shop=        la gamme en cours et les campagnes du réseau, leurs produits, les fonds
 *   POST /assistant/magasin/posts/mois                  {shop, brief, apercu} → le plan du mois (12 posts au plus, 12/12/2026)
 *   POST /assistant/magasin/posts/prets                 {shop, produits, variations, mises, exclure, sansPrix, promos} → des posts prêts, sans jour
 *   POST /assistant/magasin/posts/apercu                {shop, proposition} → le post relu et redessiné (fond, jour, tiroir)
 *   GET  /assistant/magasin/posts/illustrations?shop=&produit=  les illustrations d'un produit (webshop, médiathèque de TF
 *                                                       Buddy, dessin du catalogue), lues au clic sur « Tout ce qui est lié › »
 *   GET  /assistant/magasin/posts/pub?shop=             les budgets d'un dark post (ceux de Troop), lus
 *
 * Le brief (10/12/2026, Sam : « ça doit être un vrai community manager qui demande ce que le franchisé veut, quel est le
 * but » ; maquettes docs/maquettes/assistant-cm-brief et posts-modeles, « Code avec les recos », « Six modèles en 4:5 ») :
 * avant de proposer, l'agent demande le but, les produits (gamme en cours, campagnes du réseau), avec ou sans prix, une
 * promotion, combien et quand, le style ; le nombre de posts et les jours se calculent ici (`agpBriefJours` : le but
 * choisit les jours de la semaine, le quota de chaque semaine borne). Les modèles de brief du réseau se lisent au
 * Marketing (calendrier) ; ceux du magasin, « Mes modèles », sont gardés au cockpit (`src/assistant_briefs.php`, `panel_aia_brief`).
 *   GET  /assistant/magasin/posts/briefs?shop=          « Mes modèles » du magasin
 *   POST /assistant/magasin/posts/briefs                {shop, action: enregistrer, nom, brief} | {shop, action: supprimer, id}
 *
 * Le cockpit ne lit ni n'écrit les tables du Marketing : il relaie, de serveur à serveur (jeton `erp_jeton_service`,
 * adresse `mar_api_url`), aux routes d'intégration de l'API Social du Marketing (`api/social/src/agentboutique.php`),
 * pour le magasin de la requête — celui que la garde a vérifié sur la session (shared/src/acces.php).
 *
 * Ce qui tient l'agent dans les règles de la marque, et le magasin hors d'elles :
 *  - du navigateur ne partent que les champs d'une proposition (AGP_CHAMPS) : ni texte, ni visuel, ni boutique, ni statut ;
 *  - le Marketing relit chaque proposition, écrit le texte du modèle, dessine le visuel, et programme par la route des
 *    franchisés (délai, heures, quota de la semaine, bornes de la remise) : un post refusé l'est pour lui seul ;
 *  - rien n'est gardé ici ; les règles se LISENT (un magasin ne règle rien du réseau).
 * Sans réponse du Marketing après l'envoi d'un lot : « issue incertaine », jamais renvoyé (rejoué, le Marketing ne crée
 * de toute façon rien en double).
 */

/** Ce qu'une proposition porte, du navigateur au Marketing. */
const AGP_CHAMPS = ['jour', 'heure', 'modele', 'produit', 'remise', 'offre', 'prixPromo', 'du', 'au', 'phrase', 'fond', 'fb', 'ig', 'type', 'mise', 'produits', 'autres', 'sansPrix',
    // Le cadeau d'une promotion (12/12/2026, maquette promo-cadeau-produit) : sans sa photo, sans la pastille — deux choix.
    'sansCadeau', 'sansPastille',
    // Le n° d'une promotion du réseau (11/12/2026, maquette posts-prix-promos) : le Marketing la relit chez TF Buddy.
    'promotion',
    // Le n° d'un menu de TF Buddy que le produit déclenche (11/12/2026, maquette posts-promos-tfb) : relu de même.
    'menu',
    // L'illustration choisie pour le produit (12/12/2026, maquette posts-tout-du-produit) : une clé, jamais une adresse.
    'illus',
    // L'événement du plan du mois (12/12/2026, maquette cm-promos-creneaux-mois) : quoi, jour, heures, phrase — relus au
    // Marketing (ni lien, ni @, ni #), validé par le réseau.
    'evenement',
    // La phrase d'une sélection (12/12/2026, maquette docs/maquettes/posts-phrase-produits) : une des phrases du réseau ou
    // celle que le franchisé a adaptée ; relue au Marketing (sfCmPhrase : 45 caractères, ni chiffre, ni €, ni %, ni lien),
    // une phrase changée fait passer le post « À valider ».
    'phraseSelection'];
/** Ce que le navigateur reçoit d'une proposition. */
const AGP_VUS = ['jour', 'heure', 'modele', 'modeleNom', 'produit', 'remise', 'offre', 'prixPromo', 'du', 'au', 'phrase', 'idee', 'titre', 'texte', 'erreurs', 'canaux', 'image',
    'fond', 'cle', 'source', 'mise', 'produits', 'autres', 'sansPrix', 'promotion', 'jourApercu', 'menu', 'illus', 'sansCadeau', 'sansPastille',
    // Le plan du mois (12/12/2026) : ce qu'est le post (événement, rendez-vous, promotion, produit), son nom court, l'événement.
    'genre', 'libelle', 'evenement',
    // La phrase d'une sélection, son accroche, et si elle est du franchisé (le post passera « À valider »).
    'phraseSelection', 'accrocheSelection', 'phraseLibre'];
/** Les fonds du visuel (le Marketing, SOC_VA_FONDS) ; un autre mot ne part pas. */
const AGP_FONDS = ['creme', 'ruby', 'abricot', 'noir'];
/**
 * Les mises en page du visuel (le Marketing, SOC_VA_MISES, 10/12/2026 : « Coder les six » ; 11/12/2026 : les quatre de la
 * maquette posts-modeles en plus) ; un autre mot ne part pas. Le brief les demande toutes sauf « La gamme » (`AGP_STYLES`).
 * L'étiquette remplace L'arche (11/12/2026, Sam : « B L'étiquette ») : « arche » (un onglet pas rechargé, un modèle gardé)
 * se lit comme elle (`agpMise`).
 */
const AGP_MISES = ['vitrine', 'plein', 'prix', 'deux-tons', 'gamme', 'etiquette', 'selection', 'promotion', 'mot', 'rdv'];
const AGP_STYLES = ['vitrine', 'plein', 'prix', 'deux-tons', 'etiquette', 'selection', 'promotion', 'mot', 'rdv'];
/** Les buts d'un brief (le Marketing, SF_CM_BUTS). */
const AGP_BUTS = ['venir', 'vendre', 'promo', 'gamme', 'evenement', 'calme'];
/** Les jours de la semaine (1 = lundi … 7 = dimanche) que chaque but préfère : venir en magasin, la fin de semaine ; les jours calmes, le début. */
const AGP_BUT_JOURS = ['venir' => [4, 5, 6], 'vendre' => [2, 4, 5], 'promo' => [1, 3, 5], 'gamme' => [2, 4, 6], 'evenement' => [3, 5, 6], 'calme' => [1, 2, 3]];
const AGP_BRIEFS_MAX = 12;   // « Mes modèles » d'un magasin
const AGP_PRETS_MAX = 12;
const AGP_POSTS_MAX = 9;
const AGP_MOIS_MAX = 12;     // les posts du mois (12/12/2026, Sam : « max 12 posts ») ; un lot programmé en a autant au plus
const AGP_GENRES = ['evenement', 'rdv', 'promotion', 'produit'];
const AGP_ECART = 3;   // jours entre deux posts que l'agent choisit lui-même

/**
 * Une demande à l'API Social du Marketing : [code HTTP, corps décodé ou null, la requête est-elle partie]. −1 : le lien
 * n'est pas réglé (adresse ou jeton). `$http` : cmAppel (src/catalogues_magasin.php), ou sa doublure dans les tests.
 */
function agpAppel(string $methode, string $chemin, ?array $corps = null, int $delai = 25, ?callable $http = null): array
{
    $base = function_exists('dsAdresseSocial') ? dsAdresseSocial() : '';
    $jeton = function_exists('erpCle') ? erpCle('erp_jeton_service') : '';
    if ($base === '' || $jeton === '') { return [-1, null, false]; }
    $http ??= 'cmAppel';
    try { $r = $http($base . $chemin, $methode, $corps, $jeton, $delai); }
    catch (Throwable $e) { error_log('assistant_posts : ' . $e->getMessage()); return [0, null, $methode !== 'GET']; }
    return [(int) ($r[0] ?? 0), is_array($r[1] ?? null) ? $r[1] : null, (bool) ($r[3] ?? ($methode !== 'GET'))];
}

/** Ce qu'un refus du Marketing devient pour l'écran : [statut, corps]. `$ecriture` : un lot a pu partir. */
function agpRefus(int $code, ?array $j, bool $parti, bool $ecriture): array
{
    $dit = is_array($j) && is_string($j['error'] ?? null) && trim($j['error']) !== '' ? mb_substr(trim($j['error']), 0, 400) : '';
    if ($code === -1) { return [503, ['error' => 'Le lien avec le Marketing n’est pas réglé, au siège : le community manager ne peut pas préparer de posts pour l’instant.']]; }
    if ($code === 0) {
        return $ecriture && $parti
            ? [504, ['error' => 'Pas de réponse du Marketing : issue incertaine. Regardez le calendrier des Réseaux sociaux avant de recommencer.', 'incertain' => true]]
            : [502, ['error' => 'Le Marketing ne répond pas : réessayez dans un instant.']];
    }
    if ($code === 401) { return [502, ['error' => 'Le Marketing refuse le jeton de service : il doit être le même des deux côtés (au siège).']]; }
    if ($code === 404 && $j === null) { return [502, ['error' => 'Le Marketing ne sait pas encore préparer des posts pour l’Assistant IA (mise à jour à déployer).']]; }
    if ($code === 402) { return [402, ['error' => $dit !== '' ? $dit : 'Le budget IA du mois est épuisé.', 'code' => 'BUDGET_IA_EPUISE']]; }
    if ($code >= 400 && $code < 500) { return [$code, ['error' => $dit !== '' ? $dit : 'Le Marketing a refusé la demande.']]; }
    // une erreur du Marketing (ou une réponse illisible) pendant une écriture : des posts du lot ont pu être créés avant elle
    if ($ecriture) { return [504, ['error' => 'Le Marketing a répondu par une erreur : issue incertaine. Regardez le calendrier des Réseaux sociaux avant de recommencer.', 'incertain' => true]]; }
    return [502, ['error' => 'Le Marketing a répondu par une erreur : réessayez dans un instant.']];
}

/** Un jour AAAA-MM-JJ réel, ou ''. */
function agpJour(mixed $v): string
{
    $j = is_string($v) ? $v : '';
    return preg_match('/^\d{4}-\d{2}-\d{2}$/', $j) && date('Y-m-d', (int) strtotime($j)) === $j ? $j : '';
}

/**
 * Une proposition venue du navigateur, réduite à ses champs (AGP_CHAMPS), chacun d'un type simple : les canaux en
 * booléens, le fond dans sa liste, le type « post » ou « dark » ; un dark post porte son budget `pub {n, montant}`, deux
 * nombres. Sans jour (`$sansJour`) : un aperçu, son jour est facultatif.
 */
function agpProposition(mixed $p, bool $avecIdee = false, bool $sansJour = false): ?array
{
    if (!is_array($p) || (!$sansJour && agpJour($p['jour'] ?? null) === '')) { return null; }
    $o = [];
    foreach (AGP_CHAMPS as $k) {
        $v = $p[$k] ?? null;
        if ($k === 'fb' || $k === 'ig') { if (is_bool($v)) { $o[$k] = $v; } continue; }
        if ($k === 'sansPrix' || $k === 'sansCadeau' || $k === 'sansPastille') { if ($v === true) { $o[$k] = true; } continue; }
        if ($k === 'promotion' || $k === 'menu') { if (is_int($v) && $v > 0) { $o[$k] = $v; } continue; }
        if ($k === 'illus') { if (agpIllus($v) !== null) { $o[$k] = $v; } continue; }
        if ($k === 'evenement') { if (($ev = agpEvenement($v)) !== null) { $o[$k] = $ev; } continue; }
        if ($k === 'phraseSelection') { if (($ph = agpPhrase($v)) !== null) { $o[$k] = $ph; } continue; }
        if ($k === 'fond') { if (in_array($v, AGP_FONDS, true)) { $o[$k] = $v; } continue; }
        if ($k === 'type') { if ($v === 'dark' || $v === 'post') { $o[$k] = $v; } continue; }
        if ($k === 'mise') { $v = agpMise($v); if ($v !== null) { $o[$k] = $v; } continue; }
        // « La gamme » : deux ou trois identifiants de produits (relus au Marketing dans une même gamme ou campagne) ; une
        // sélection : trois autres produits au plus (deux jusqu'au 12/12/2026).
        if ($k === 'produits' || $k === 'autres') {
            $ids = is_array($v) ? array_values(array_unique(array_filter($v, static fn ($x) => is_string($x) && preg_match('/^[\w-]{1,40}$/', $x)))) : [];
            if ($ids !== []) { $o[$k] = array_slice($ids, 0, 3); }
            continue;
        }
        if ($k === 'jour' && agpJour($v) === '') { continue; }
        if (is_string($v)) { $o[$k] = mb_substr($v, 0, 300); } elseif (is_int($v) || is_float($v)) { $o[$k] = $v; }
    }
    if (($o['type'] ?? '') === 'dark' && is_array($p['pub'] ?? null)) {
        $n = $p['pub']['n'] ?? null; $m = $p['pub']['montant'] ?? null;
        $o['pub'] = ['n' => is_int($n) ? $n : 0] + (is_int($m) || is_float($m) ? ['montant' => (float) $m] : []);
    }
    if ($avecIdee && is_string($p['idee'] ?? null)) { $o['idee'] = mb_substr($p['idee'], 0, 200); }
    return $o;
}

/** Ce que l'écran reçoit d'une proposition du Marketing : ses champs connus, l'aperçu seulement s'il est une image. */
function agpVue(array $p): array
{
    $o = array_intersect_key($p, array_flip(AGP_VUS));
    $img = is_string($o['image'] ?? null) ? $o['image'] : '';
    $o['image'] = preg_match('#^(data:image/(jpeg|png|webp);base64,[A-Za-z0-9+/=]+|https://[^\s"\'<>]+)$#', $img) ? $img : null;
    $o['erreurs'] = array_values(array_filter(array_map(static fn ($e) => is_string($e) ? mb_substr($e, 0, 200) : '', (array) ($o['erreurs'] ?? []))));
    if (array_key_exists('mise', $o) && !in_array($o['mise'], AGP_MISES, true)) { unset($o['mise']); }
    if (array_key_exists('autres', $o)) { $o['autres'] = array_values(array_filter((array) $o['autres'], static fn ($x) => is_string($x) && preg_match('/^[\w-]{1,40}$/', $x) === 1)); }
    if (array_key_exists('promotion', $o)) { $o['promotion'] = agpPromo($o['promotion']); }
    if (array_key_exists('menu', $o)) { $o['menu'] = agpMenu($o['menu']); }
    foreach (['sansPrix', 'sansCadeau', 'sansPastille'] as $k) { if (array_key_exists($k, $o)) { $o[$k] = $o[$k] === true; } }
    if (array_key_exists('illus', $o)) { $o['illus'] = agpIllus($o['illus']); }
    if (array_key_exists('evenement', $o)) { $o['evenement'] = agpEvenement($o['evenement']); }
    foreach (['phraseSelection', 'accrocheSelection'] as $k) { if (array_key_exists($k, $o)) { $o[$k] = agpPhrase($o[$k]); } }
    if (array_key_exists('phraseLibre', $o)) { $o['phraseLibre'] = $o['phraseLibre'] === true; }
    if (array_key_exists('genre', $o) && !in_array($o['genre'], AGP_GENRES, true)) { unset($o['genre']); }
    if (array_key_exists('libelle', $o)) { $o['libelle'] = agpTexte($o['libelle'], 120); }
    return $o;
}

/**
 * Un événement du plan du mois, réduit à ses champs (12/12/2026) : {quoi, jour, de, a, phrase}, des chaînes bornées ; le
 * Marketing les relit (sfCmEvenement : ni lien, ni @, ni #). Sans quoi ni jour : null.
 */
function agpEvenement(mixed $v): ?array
{
    if (!is_array($v)) { return null; }
    $quoi = agpTexte($v['quoi'] ?? null, 60);
    $jour = agpJour($v['jour'] ?? null);
    if ($quoi === null || $jour === '') { return null; }
    $h = static fn ($x): ?string => is_string($x) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $x) ? $x : null;
    return ['quoi' => $quoi, 'jour' => $jour, 'de' => $h($v['de'] ?? null), 'a' => $h($v['a'] ?? null), 'phrase' => agpTexte($v['phrase'] ?? null, 120)];
}

/**
 * Une phrase de sélection (12/12/2026) : une ligne, sans caractère de contrôle, 60 caractères au plus (le Marketing la borne
 * à 45 et dit pourquoi) ; vide : null.
 */
function agpPhrase(mixed $v): ?string
{
    if (!is_string($v)) { return null; }
    $t = trim((string) preg_replace(['/[\x00-\x1F\x7F]+/u', '/\s+/u'], [' ', ' '], $v));
    return $t !== '' ? mb_substr($t, 0, 60) : null;
}

/** Les créneaux d'une promotion (12/12/2026, `schedule` de TF Buddy) : [{jours: [1..7], de, a}]. */
function agpCreneaux(mixed $l): array
{
    $o = [];
    foreach (is_array($l) ? array_slice($l, 0, 7) : [] as $c) {
        if (!is_array($c)) { continue; }
        $jours = array_values(array_filter(is_array($c['jours'] ?? null) ? $c['jours'] : [], static fn ($j) => is_int($j) && $j >= 1 && $j <= 7));
        $de = is_string($c['de'] ?? null) && preg_match('/^\d{2}:\d{2}$/', $c['de']) ? $c['de'] : null;
        $a = is_string($c['a'] ?? null) && preg_match('/^\d{2}:\d{2}$/', $c['a']) ? $c['a'] : null;
        if ($jours !== [] && $de !== null && $a !== null) { $o[] = ['jours' => $jours, 'de' => $de, 'a' => $a]; }
    }
    return $o;
}

/** Une clé d'illustration (le Marketing, sfAbIllusCle) : `webshop`, `dessin` ou `mtk:<n°>` ; autre chose : null. */
function agpIllus(mixed $v): ?string
{
    return is_string($v) && preg_match('/^(webshop|dessin|mtk:[1-9]\d{0,11})$/', $v) ? $v : null;
}

/**
 * Les illustrations d'un produit, lues au Marketing au clic sur « Tout ce qui est lié › » (12/12/2026) : [statut, corps]
 * {produit, illustrations [{cle, genre, nom, url, detoure}], auto, mediathequeLue}. Seules des adresses https (les liens
 * signés de TF Buddy, 15 min ; la photo du webshop) ou une image PNG/JPEG en data: passent ; rien n'est gardé.
 */
function agpIllustrations(int $sid, string $produit, ?callable $http = null): array
{
    if (!preg_match('/^[\w-]{1,40}$/', $produit)) { return [422, ['error' => 'produit manquant']]; }
    [$code, $j, $parti] = agpAppel('GET', '/integration/franchise/illustrations?' . http_build_query(['shop' => $sid, 'produit' => $produit]), null, 30, $http);
    if ($code !== 200 || !is_array($j['illustrations'] ?? null)) { return agpRefus($code === 200 ? 500 : $code, $j, $parti, false); }
    $out = [];
    foreach (array_slice($j['illustrations'], 0, 10) as $x) {
        if (!is_array($x) || ($cle = agpIllus($x['cle'] ?? null)) === null) { continue; }
        $url = is_string($x['url'] ?? null) ? $x['url'] : '';
        if (!preg_match('#^(https://[^\s"\'<>]+|data:image/(png|jpeg|webp);base64,[A-Za-z0-9+/=]+)$#', $url)) { continue; }
        $out[] = ['cle' => $cle, 'genre' => in_array($x['genre'] ?? '', ['webshop', 'mediatheque', 'dessin'], true) ? $x['genre'] : 'mediatheque',
            'nom' => agpTexte($x['nom'] ?? null, 60) ?? '', 'url' => $url, 'detoure' => ($x['detoure'] ?? false) === true];
    }
    $cles = array_column($out, 'cle');
    $auto = agpIllus($j['auto'] ?? null);
    return [200, ['produit' => $produit, 'illustrations' => $out, 'auto' => $auto !== null && in_array($auto, $cles, true) ? $auto : null,
        'mediathequeLue' => ($j['mediathequeLue'] ?? true) !== false]];
}

/** Une mise en page connue, ou null ; « arche » (un onglet pas rechargé, un modèle gardé) est L'étiquette. */
function agpMise(mixed $v): ?string
{
    if ($v === 'arche') { return 'etiquette'; }
    return is_string($v) && in_array($v, AGP_MISES, true) ? $v : null;
}

/** Une promotion du réseau telle que l'écran la montre (n°, forme courte, dates), ou null. */
function agpPromo(mixed $x): ?array
{
    if (!is_array($x) || !is_int($x['id'] ?? null) || $x['id'] <= 0) { return null; }
    return ['id' => $x['id'], 'type' => agpTexte($x['type'] ?? null, 30), 'nom' => agpTexte($x['nom'] ?? null, 120) ?? '', 'court' => agpTexte($x['court'] ?? null, 30) ?? '',
        'libelle' => agpTexte($x['libelle'] ?? null), 'du' => agpJour($x['du'] ?? null) ?: null, 'au' => agpJour($x['au'] ?? null) ?: null, 'portee' => agpTexte($x['portee'] ?? null, 80),
        // Ses créneaux (12/12/2026, maquette cm-promos-creneaux-mois) : les jours où elle vaut et ses heures, et en mots ;
        // un Marketing d'avant : tous les jours.
        'creneaux' => agpCreneaux($x['creneaux'] ?? null),
        'jours' => array_values(array_filter(is_array($x['jours'] ?? null) ? $x['jours'] : [1, 2, 3, 4, 5, 6, 7], static fn ($j) => is_int($j) && $j >= 1 && $j <= 7)) ?: [1, 2, 3, 4, 5, 6, 7],
        'quand' => agpTexte($x['quand'] ?? null, 160),
        // Une promotion qui offre un autre produit, sur un produit acheté (12/12/2026, maquette promo-cadeau-produit) : le
        // cadeau par son nom, sa phrase (« +1 baguette offerte pour 2 achetés ») et s'il a une photo (« Le cadeau en photo »).
        'cadeau' => is_array($x['cadeau'] ?? null) ? ['nom' => agpTexte($x['cadeau']['nom'] ?? null, 120) ?? '', 'phrase' => agpTexte($x['cadeau']['phrase'] ?? null, 120) ?? '',
            'photo' => ($x['cadeau']['photo'] ?? false) === true] : null];
}

/** Un menu de TF Buddy tel que l'écran le montre (n°, nom, prix du menu, ce qu'il comprend), ou null. */
function agpMenu(mixed $x): ?array
{
    if (!is_array($x) || !is_int($x['id'] ?? null) || $x['id'] <= 0) { return null; }
    return ['id' => $x['id'], 'nom' => agpTexte($x['nom'] ?? null, 120) ?? '', 'court' => agpTexte($x['court'] ?? null, 30) ?? '', 'detail' => agpTexte($x['detail'] ?? null, 120) ?? ''];
}

/** Les semaines touchées, telles que l'écran les dit (« cette semaine : 2 sur 3 »). */
function agpSemaines(mixed $l): array
{
    $o = [];
    foreach (is_array($l) ? $l : [] as $s) {
        if (is_array($s) && agpJour($s['lundi'] ?? null) !== '') { $o[] = ['lundi' => (string) $s['lundi'], 'utilises' => (int) ($s['utilises'] ?? 0), 'quota' => (int) ($s['quota'] ?? 0)]; }
    }
    return $o;
}

/** Le calendrier du magasin au Marketing : ['lu' => true, calendrier, postsMax, semaine, regles, modeles] ou ['lu' => false, 'erreur']. */
function agpCalendrier(int $sid, ?callable $http = null, int $delai = 20): array
{
    [$code, $j, $parti] = agpAppel('GET', '/integration/franchise/calendrier?shop=' . $sid, null, $delai, $http);
    if ($code !== 200 || !is_array($j['calendrier']['jours'] ?? null)) { return ['lu' => false, 'erreur' => agpRefus($code === 200 ? 500 : $code, $j, $parti, false)[1]['error']]; }
    return ['lu' => true, 'calendrier' => $j['calendrier'], 'postsMax' => min(AGP_POSTS_MAX, max(1, (int) ($j['postsMax'] ?? AGP_POSTS_MAX))),
        'semaine' => is_array($j['semaine'] ?? null) ? $j['semaine'] : null, 'regles' => is_array($j['regles'] ?? null) ? $j['regles'] : null,
        'modeles' => array_values(array_filter((array) ($j['modeles'] ?? []), 'is_array')),
        // Le brief (10/12/2026) : un Marketing d'avant ne les a pas (`brief: false`, l'écran le dit).
        'brief' => is_array($j['briefs'] ?? null),
        'styles' => array_values(array_filter(array_map(static fn ($x) => is_array($x) && in_array($x['id'] ?? null, AGP_STYLES, true)
            ? ['id' => $x['id'], 'nom' => agpTexte($x['nom'] ?? null, 40) ?? $x['id'], 'dit' => agpTexte($x['dit'] ?? null, 120), 'fond' => in_array($x['fond'] ?? null, AGP_FONDS, true) ? $x['fond'] : 'creme'] : null,
            (array) ($j['styles'] ?? [])))),
        'buts' => array_values(array_filter(array_map(static fn ($x) => is_array($x) && in_array($x['id'] ?? null, AGP_BUTS, true) ? ['id' => $x['id'], 'nom' => agpTexte($x['nom'] ?? null, 80) ?? $x['id'], 'ouvert' => ($x['ouvert'] ?? true) !== false] : null,
            (array) ($j['buts'] ?? [])))),
        'briefs' => array_values(array_filter(array_map(static fn ($x) => is_array($x) && ($b = agpBrief($x['brief'] ?? null)) !== null
            ? ['id' => agpTexte($x['id'] ?? null, 40) ?? '', 'nom' => agpTexte($x['nom'] ?? null, 60) ?? '', 'brief' => $b] : null, array_slice((array) ($j['briefs'] ?? []), 0, AGP_BRIEFS_MAX))))];
}

/** Le lundi de la semaine d'un jour. */
function agpLundi(string $jour): string
{
    $t = (int) strtotime($jour);
    return date('Y-m-d', strtotime('-' . ((int) date('N', $t) - 1) . ' days', $t));
}

/**
 * Les jours que l'agent choisit quand le franchisé dit seulement « prépare-moi 3 posts » : des jours ouverts, jamais
 * plus que les places de leur semaine, d'abord sans post déjà prévu et à trois jours d'écart, puis ce qui reste.
 */
function agpJours(array $cal, int $n): array
{
    $n = max(0, min(AGP_POSTS_MAX, $n));
    $places = is_array($cal['places'] ?? null) ? $cal['places'] : [];
    $ouverts = array_values(array_filter((array) ($cal['jours'] ?? []), static fn ($j) => is_array($j) && !empty($j['ouvert']) && agpJour($j['jour'] ?? null) !== ''));
    $pris = []; $parSem = [];
    foreach ([[AGP_ECART, true], [AGP_ECART, false], [1, false]] as [$ecart, $libres]) {
        foreach ($ouverts as $j) {
            if (count($pris) >= $n) { break 2; }
            $d = (string) $j['jour']; $l = agpLundi($d);
            if (in_array($d, $pris, true) || ($libres && (int) ($j['prevus'] ?? 0) > 0) || ($parSem[$l] ?? 0) >= (int) ($places[$l] ?? 0)) { continue; }
            foreach ($pris as $p) { if (abs((strtotime($d) - strtotime($p)) / 86400) < $ecart) { continue 2; } }
            $pris[] = $d; $parSem[$l] = ($parSem[$l] ?? 0) + 1;
        }
    }
    sort($pris);
    return $pris;
}

/**
 * Les règles des posts du réseau, telles que le community manager les dit (lues au Marketing ; null s'il est muet) : il
 * ne les invente pas, et un magasin ne les change pas.
 */
function agpReglesTexte(int $sid, ?callable $http = null): ?string
{
    $c = agpCalendrier($sid, $http, 4);
    if (!$c['lu'] || !is_array($c['regles'])) { return null; }
    $r = $c['regles'];
    $noms = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
    $jours = array_values(array_intersect_key($noms, array_flip(array_map('intval', (array) ($r['jours'] ?? [])))));
    $t = 'Les règles des posts, fixées par le réseau pour tous ses magasins (lues à l’instant, à citer telles quelles) : '
        . (int) ($r['quotaSemaine'] ?? 0) . ' post(s) par semaine au plus ; publication entre ' . ($r['heureMin'] ?? '') . ' et ' . ($r['heureMax'] ?? '')
        . ', au moins ' . (int) ($r['delaiMinHeures'] ?? 0) . ' h à l’avance et ' . (int) ($r['horizonJours'] ?? 0) . ' jours au plus ; '
        . (count($jours) === 7 ? 'tous les jours' : 'les jours ouverts : ' . implode(', ', $jours)) . ' ; une remise de ' . (int) ($r['remiseMax'] ?? 0)
        . ' % au plus, sur un produit ; une promotion de ' . (int) ($r['promoDureeMax'] ?? 0) . ' jours au plus ; le texte et le visuel sont ceux du modèle choisi, avec le logo.';
    $m = array_values(array_filter(array_map(static fn ($x) => trim((string) ($x['nom'] ?? '')), $c['modeles'])));
    if ($m !== []) { $t .= ' Les modèles ouverts : ' . implode(', ', array_slice($m, 0, 12)) . '.'; }
    if (is_array($c['semaine'])) { $t .= ' Cette semaine, ' . (int) ($c['semaine']['programmes'] ?? 0) . ' post(s) du magasin sur ' . (int) ($c['semaine']['quota'] ?? 0) . ' sont déjà programmés.'; }
    return $t;
}

/** Le magasin d'une écriture : un entier positif écrit en chiffres (ni 4.0 ni true). */
function agpMagasin(mixed $v): int
{
    return (is_int($v) || is_string($v)) && ctype_digit((string) $v) ? (int) $v : 0;
}

/** Les propositions : [statut, corps]. Le genre « proposer » demande des jours ; « autre » refait le post d'un jour. */
function agpProposer(int $sid, array $b, ?callable $http = null): array
{
    $genre = ($b['genre'] ?? 'proposer') === 'autre' ? 'autre' : 'proposer';
    $corps = ['shop' => (string) $sid, 'genre' => $genre];
    // Le brief (10/12/2026) : les jours se calculent ici, depuis le calendrier du Marketing ; l'ancien appel (des jours, une
    // idée) reste reçu pour un onglet pas rechargé.
    $brief = agpBrief($b['brief'] ?? null);
    $calcul = null;
    if ($brief !== null) {
        $corps['brief'] = agpBriefMarketing($brief);
        if ($genre === 'proposer') {
            $cal = agpCalendrier($sid, $http);
            if (!$cal['lu']) { return [502, ['error' => $cal['erreur']]]; }
            if (!$cal['brief']) { return [502, ['error' => 'Le Marketing ne connaît pas encore le brief des posts (mise à jour à déployer).']]; }
            $calcul = agpBriefJours($cal['calendrier'], $brief, $cal['postsMax']);
            if ($calcul['jours'] === []) { return [422, ['error' => 'Plus aucune place dans le quota du réseau sur ces semaines : rien à proposer.']]; }
            $b['jours'] = $calcul['jours'];
        }
    }
    if ($genre === 'proposer') {
        $jours = array_values(array_unique(array_filter(array_map('agpJour', is_array($b['jours'] ?? null) ? $b['jours'] : []))));
        if ($jours === []) { return [422, ['error' => 'Choisissez au moins un jour.']]; }
        if (count($jours) > AGP_POSTS_MAX) { return [422, ['error' => AGP_POSTS_MAX . ' posts au plus.']]; }
        $corps += ['jours' => $jours, 'idee' => mb_substr(trim(preg_replace('/\s+/u', ' ', is_string($b['idee'] ?? null) ? $b['idee'] : '')), 0, 500)];
    } else {
        $props = array_values(array_filter(array_map(static fn ($p) => agpProposition($p, true), array_slice(is_array($b['propositions'] ?? null) ? $b['propositions'] : [], 0, AGP_POSTS_MAX))));
        $jour = agpJour($b['jour'] ?? null);
        if ($props === [] || $jour === '') { return [422, ['error' => 'Aucune proposition à refaire.']]; }
        $corps += ['propositions' => $props, 'jour' => $jour];
    }
    [$code, $j, $parti] = agpAppel('POST', '/integration/franchise/propositions', $corps, 170, $http);
    if ($code !== 200 || !is_array($j['propositions'] ?? null)) { return agpRefus($code === 200 ? 500 : $code, $j, $parti, false); }
    return [200, ['propositions' => array_map('agpVue', array_values(array_filter($j['propositions'], 'is_array'))),
        'phrase' => mb_substr((string) ($j['phrase'] ?? ''), 0, 400), 'semaines' => agpSemaines($j['semaines'] ?? null)]
        + ($calcul !== null ? ['calcul' => $calcul] : [])];
}

/* --- Le brief (10/12/2026) --------------------------------------------------------------------------------------- */

/**
 * Un brief venu du navigateur (ou d'un modèle), relu : le but (AGP_BUTS), les produits (des id, 40 au plus ; aucun :
 * « choisissez pour moi »), avec ou sans prix, la promotion (non, les promos du réseau, une promotion ou un menu de TF Buddy
 * par son n°), 1 à 3 semaines, 1 à 3 posts par
 * semaine, les mises en page (AGP_STYLES : toutes sauf « La gamme »). Null : pas un brief.
 */
function agpBrief(mixed $b): ?array
{
    if (!is_array($b) || !in_array($b['but'] ?? null, AGP_BUTS, true)) { return null; }
    // La promotion (11/12/2026, maquette posts-promos-tfb) : rien, une promotion ou un menu de TF Buddy (son n°), ou « les
    // promos du réseau » ; une remise ou une offre tapée (un onglet pas rechargé, un modèle gardé) devient « les promos du
    // réseau » : ce que TF Buddy a, jamais une remise inventée.
    $promo = (string) ($b['promo'] ?? 'non');
    if (in_array($promo, ['remise', 'offre'], true)) { $promo = 'reseau'; }
    if (!in_array($promo, ['non', 'reseau', 'promotion', 'menu'], true)) { $promo = 'non'; }
    $promoId = is_int($b['promoId'] ?? null) && $b['promoId'] > 0 ? $b['promoId'] : null;
    if (in_array($promo, ['promotion', 'menu'], true) && $promoId === null) { $promo = 'non'; }
    if ($b['but'] === 'evenement') { $promo = 'non'; }
    $produits = array_slice(array_values(array_unique(array_filter(is_array($b['produits'] ?? null) ? $b['produits'] : [],
        static fn ($x) => is_string($x) && preg_match('/^[\w-]{1,40}$/', $x) === 1))), 0, 40);
    return ['but' => (string) $b['but'], 'produits' => $b['but'] === 'evenement' ? [] : $produits, 'prix' => ($b['prix'] ?? true) !== false,
        'promo' => $promo, 'promoId' => in_array($promo, ['promotion', 'menu'], true) ? $promoId : null,
        'promoNom' => in_array($promo, ['promotion', 'menu'], true) ? agpTexte($b['promoNom'] ?? null, 120) : null, 'remise' => null, 'offre' => null,
        'semaines' => max(1, min(3, (int) ($b['semaines'] ?? 2))), 'rythme' => max(1, min(3, (int) ($b['rythme'] ?? 2))),
        'styles' => array_values(array_intersect(AGP_STYLES, array_map('agpMise', is_array($b['styles'] ?? null) ? $b['styles'] : [])))];
}

/** Le brief tel que le Marketing le relit (sans le rythme, que les jours portent déjà). */
function agpBriefMarketing(array $b): array
{
    return array_filter(['but' => $b['but'], 'produits' => $b['produits'], 'prix' => $b['prix'], 'promo' => $b['promo'], 'promoId' => $b['promoId'] ?? null,
        'styles' => $b['styles']], static fn ($v) => $v !== null);
}

/**
 * Le nombre de posts et leurs jours, d'un brief : les N premières semaines du calendrier, dans chacune le rythme
 * demandé borné par les places du quota ; les jours ouverts, d'abord ceux que le but préfère (AGP_BUT_JOURS) et sans post
 * déjà prévu, espacés ; `postsMax` au plus. Rend {jours, demandes, semaines: [{lundi, voulus, places, jours}]} — le même
 * calcul que l'écran montre (`iabCalcul`, dashboard.js).
 */
function agpBriefJours(array $cal, array $brief, int $max = AGP_POSTS_MAX): array
{
    $places = is_array($cal['places'] ?? null) ? $cal['places'] : [];
    $parSem = [];
    foreach ((array) ($cal['jours'] ?? []) as $j) {
        if (!is_array($j) || agpJour($j['jour'] ?? null) === '') { continue; }
        $parSem[agpLundi((string) $j['jour'])][] = $j;
    }
    ksort($parSem);
    $pref = AGP_BUT_JOURS[$brief['but']] ?? [];
    $out = []; $tous = [];
    foreach (array_slice(array_keys($parSem), 0, $brief['semaines']) as $l) {
        $libres = (int) ($places[$l] ?? 0);
        $n = max(0, min($brief['rythme'], $libres, $max - count($tous)));
        $ouverts = array_values(array_filter($parSem[$l], static fn ($j) => !empty($j['ouvert'])));
        // Le meilleur jour d'abord : préféré par le but, sans post déjà prévu, le plus tôt.
        usort($ouverts, static fn ($a, $b) => [!in_array((int) date('N', strtotime($a['jour'])), $pref, true), (int) ($a['prevus'] ?? 0) > 0, $a['jour']]
            <=> [!in_array((int) date('N', strtotime($b['jour'])), $pref, true), (int) ($b['prevus'] ?? 0) > 0, $b['jour']]);
        $pris = [];
        foreach ([2, 1, 0] as $ecart) {
            foreach ($ouverts as $j) {
                if (count($pris) >= min($n, count($ouverts))) { break 2; }
                $d = (string) $j['jour'];
                if (in_array($d, $pris, true)) { continue; }
                foreach ($pris as $p) { if (abs((strtotime($d) - strtotime($p)) / 86400) < $ecart) { continue 2; } }
                $pris[] = $d;
            }
        }
        sort($pris);
        $out[] = ['lundi' => $l, 'voulus' => $brief['rythme'], 'places' => $libres, 'jours' => $pris];
        array_push($tous, ...$pris);
    }
    return ['jours' => $tous, 'demandes' => $brief['rythme'] * $brief['semaines'], 'semaines' => $out];
}


/** Le lot programmé, au clic du franchisé : [statut, corps]. */
function agpProgrammer(int $sid, array $b, ?callable $http = null): array
{
    $liste = is_array($b['propositions'] ?? null) ? array_values($b['propositions']) : [];
    $props = array_values(array_filter(array_map('agpProposition', $liste)));
    if ($props === [] || count($props) !== count($liste)) { return [422, ['error' => 'Aucun post à programmer, ou une proposition illisible : rien n’est parti.']]; }
    // Un lot du mois : douze au plus (12/12/2026) ; ceux de l'agent restent à neuf (agpProposer).
    if (count($props) > AGP_MOIS_MAX) { return [422, ['error' => AGP_MOIS_MAX . ' posts au plus.']]; }
    [$code, $j, $parti] = agpAppel('POST', '/integration/franchise/posts', ['shop' => (string) $sid, 'propositions' => $props], 170, $http);
    if ($code !== 200 || !is_array($j['resultats'] ?? null)) { return agpRefus($code === 200 ? 500 : $code, $j, $parti, true); }
    $res = [];
    foreach ($j['resultats'] as $r) {
        if (!is_array($r) || agpJour($r['jour'] ?? null) === '') { continue; }
        $res[] = ['jour' => (string) $r['jour'], 'ok' => !empty($r['ok']), 'deja' => !empty($r['deja']), 'dark' => !empty($r['dark']),
            'pub' => is_int($r['pub'] ?? null) || is_float($r['pub'] ?? null) ? (float) $r['pub'] : null, 'statut' => is_string($r['statut'] ?? null) ? mb_substr($r['statut'], 0, 40) : null,
            'heure' => is_string($r['heure'] ?? null) ? mb_substr($r['heure'], 0, 5) : null, 'titre' => is_string($r['titre'] ?? null) ? mb_substr($r['titre'], 0, 200) : null,
            'erreur' => empty($r['ok']) ? mb_substr((string) ($r['erreur'] ?? 'Ce post n’a pas été programmé.'), 0, 400) : null];
    }
    $faits = count(array_filter($res, static fn ($r) => $r['ok'] && !$r['deja']));
    if ($faits > 0 && function_exists('journalAdd')) {
        journalAdd('Dashboard', 'Assistant', null, 'Magasin ' . $sid . ' (Community manager) : ' . $faits . ' post(s) programmé(s) par le franchisé — '
            . implode(', ', array_map(static fn ($r) => $r['jour'] . ' ' . ($r['heure'] ?? '') . ($r['dark'] ? ' (dark post)' : ''), array_filter($res, static fn ($r) => $r['ok'] && !$r['deja']))));
    }
    return [200, ['resultats' => $res, 'programmes' => $faits, 'semaines' => agpSemaines($j['semaines'] ?? null)]];
}

/* --- Les posts prêts (10/12/2026) ------------------------------------------------------------------------------- */

/** Un texte court du Marketing, ou null. */
function agpTexte(mixed $v, int $max = 200): ?string
{
    return is_string($v) && trim($v) !== '' ? mb_substr(trim($v), 0, $max) : null;
}

/** La gamme en cours, les campagnes du réseau et le webshop de la boutique (12/12/2026) : [statut, corps]. Chaque produit réduit à ce que l'écran montre. */
function agpProduits(int $sid, ?callable $http = null): array
{
    [$code, $j, $parti] = agpAppel('GET', '/integration/franchise/produits?shop=' . $sid, null, 45, $http);
    if ($code !== 200 || !is_array($j['sources'] ?? null)) { return agpRefus($code === 200 ? 500 : $code, $j, $parti, false); }
    $sources = [];
    foreach ($j['sources'] as $x) {
        if (!is_array($x) || !is_array($x['produits'] ?? null)) { continue; }
        $ps = [];
        foreach ($x['produits'] as $p) {
            if (!is_array($p) || agpTexte($p['id'] ?? null, 40) === null) { continue; }
            $photo = is_string($p['photo'] ?? null) && preg_match('#^https://[^\s"\'<>]+$#', $p['photo']) ? $p['photo'] : null;
            $ps[] = ['id' => agpTexte($p['id'], 40), 'nom' => agpTexte($p['nom'] ?? null) ?? '', 'nomNl' => agpTexte($p['nomNl'] ?? null), 'prix' => agpTexte($p['prix'] ?? null, 20), 'photo' => $photo,
                // Sans photo, ni dans la médiathèque ni sur le webshop (12/12/2026) : montré en gris, pas cochable ; un Marketing d'avant : jamais.
                'sansPhoto' => ($p['sansPhoto'] ?? null) === true,
                // Sa place dans les ventes de la boutique (un produit du webshop, 12/12/2026) ; null : pas vendu, ou pas dit.
                'rang' => is_int($p['rang'] ?? null) && $p['rang'] > 0 ? $p['rang'] : null,
                // Ses promotions du réseau (11/12/2026) ; un Marketing d'avant : aucune.
                'promotions' => array_values(array_filter(array_map('agpPromo', is_array($p['promotions'] ?? null) ? array_slice($p['promotions'], 0, 10) : []))),
                // Les menus de TF Buddy qu'il déclenche (11/12/2026) ; un Marketing d'avant : aucun.
                'menus' => array_values(array_filter(array_map('agpMenu', is_array($p['menus'] ?? null) ? array_slice($p['menus'], 0, 10) : [])))];
        }
        if ($ps === []) { continue; }
        // Une catégorie du webshop de la boutique (12/12/2026, « si c'est en webshop, c'est dans la gamme ») : `webshop`.
        $type = in_array($x['type'] ?? '', ['gamme', 'webshop'], true) ? $x['type'] : 'campagne';
        $sources[] = ['id' => agpTexte($x['id'] ?? null, 60) ?? '', 'type' => $type, 'titre' => agpTexte($x['titre'] ?? null) ?? '',
            'du' => agpJour($x['du'] ?? null) ?: null, 'au' => agpJour($x['au'] ?? null) ?: null, 'detail' => agpTexte($x['detail'] ?? null), 'produits' => $ps]
            + ($type === 'webshop' ? ['nombre' => max(count($ps), (int) ($x['nombre'] ?? 0))] : []);
    }
    // Les meilleures ventes du webshop (ids des sources), les plus vendues d'abord ; un Marketing d'avant : aucune.
    $connus = [];
    foreach ($sources as $x) { foreach ($x['produits'] as $p) { $connus[$p['id']] = true; } }
    $meilleures = array_values(array_slice(array_filter(is_array($j['meilleures'] ?? null) ? $j['meilleures'] : [], static fn ($v) => is_string($v) && isset($connus[$v])), 0, 12));
    $fonds = array_values(array_filter(array_map(static fn ($f) => is_array($f) && in_array($f['id'] ?? null, AGP_FONDS, true)
        ? ['id' => $f['id'], 'nom' => agpTexte($f['nom'] ?? null, 30) ?? $f['id'], 'couleur' => preg_match('/^#[0-9A-Fa-f]{6}$/', (string) ($f['couleur'] ?? '')) ? (string) $f['couleur'] : null] : null,
        (array) ($j['fonds'] ?? []))));
    $lus = array_values(array_filter(array_map(static fn ($l) => is_array($l) ? ['nom' => agpTexte($l['nom'] ?? null, 60) ?? '', 'lu' => !empty($l['lu']), 'detail' => agpTexte($l['detail'] ?? null)] : null,
        (array) ($j['lus'] ?? []))));
    // Les mises en page offertes (« La gamme » seulement si le réseau ouvre son modèle) ; un Marketing d'avant : aucune.
    $mises = array_values(array_filter(array_map(static fn ($m) => is_array($m) && in_array($m['id'] ?? null, AGP_MISES, true)
        ? ['id' => $m['id'], 'nom' => agpTexte($m['nom'] ?? null, 30) ?? $m['id'], 'detail' => agpTexte($m['detail'] ?? null)] : null, (array) ($j['mises'] ?? []))));
    // Les phrases de « La sélection » (12/12/2026, maquette docs/maquettes/posts-phrase-produits), dans la langue de la
    // boutique ; un Marketing d'avant : aucune (l'écran ne montre pas la case).
    $phrases = array_values(array_filter(array_map(static fn ($x) => is_array($x) && agpPhrase($x['texte'] ?? null) !== null
        ? ['id' => agpTexte($x['id'] ?? null, 40) ?? '', 'groupe' => agpTexte($x['groupe'] ?? null, 40) ?? '', 'texte' => agpPhrase($x['texte']), 'accroche' => agpPhrase($x['accroche'] ?? null) ?? '']
        : null, is_array($j['phrases'] ?? null) ? array_slice($j['phrases'], 0, 20) : [])));
    return [200, ['sources' => $sources, 'meilleures' => $meilleures, 'lus' => $lus, 'fonds' => $fonds, 'mises' => $mises, 'variationsMax' => max(1, min(3, (int) ($j['variationsMax'] ?? 3))),
        'pretsMax' => max(1, min(AGP_PRETS_MAX, (int) ($j['pretsMax'] ?? AGP_PRETS_MAX))),
        'phrases' => $phrases, 'phraseMax' => max(10, min(60, (int) ($j['phraseMax'] ?? 45))), 'autresMax' => max(2, min(3, (int) ($j['autresMax'] ?? 2)))]];
}

/** Un nom sans accents ni majuscules, ses mots au singulier, sans les petits mots (« les couques » → [couque]). */
function agpMots(string $t): array
{
    $t = mb_strtolower(trim($t));
    $t = (string) (class_exists('Normalizer') ? preg_replace('/\p{Mn}/u', '', (string) Normalizer::normalize($t, Normalizer::FORM_D)) : strtr($t, ['é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'à' => 'a', 'â' => 'a', 'ä' => 'a', 'î' => 'i', 'ï' => 'i', 'ô' => 'o', 'ö' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c']));
    $mots = preg_split('/[^a-z0-9]+/', str_replace(['’', "'"], ' ', $t), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $petits = ['le', 'la', 'les', 'l', 'des', 'du', 'de', 'd', 'un', 'une', 'mes', 'nos', 'notre', 'mon', 'ma', 'ses', 'au', 'aux', 'et', 'a', 'en', 'sur', 'pour', 'het', 'de', 'een', 'van'];
    $out = [];
    foreach ($mots as $m) {
        if (in_array($m, $petits, true)) { continue; }
        if (mb_strlen($m) > 3 && preg_match('/(s|x)$/', $m)) { $m = substr($m, 0, -1); }
        $out[] = $m;
    }
    return $out;
}

/**
 * Deux mots proches à l'orthographe (12/12/2026, Sam : « canneloni », mal orthographié, n'était pas trouvé) : les lettres
 * doublées ne comptent pas (« canneloni » = « cannelloni »), puis une faute de frappe sur un mot de 4 à 6 lettres, deux
 * au-delà ; un mot plus court doit être le même. Le mot demandé peut aussi être le début du mot du produit, à une faute près.
 */
function agpProche(string $m, string $w): bool
{
    if ($m === $w) { return true; }
    $a = (string) preg_replace('/(.)\1+/', '$1', $m); $b = (string) preg_replace('/(.)\1+/', '$1', $w);
    if ($a === $b) { return true; }
    $n = strlen($a);
    if ($n < 4) { return false; }
    $max = $n >= 7 ? 2 : 1;
    if (levenshtein($a, $b) <= $max) { return true; }
    return strlen($b) > $n && levenshtein($a, substr($b, 0, $n)) <= ($n >= 7 ? 1 : 0) && $n >= 5;
}

/**
 * Les noms que l'agent a compris, rapprochés des produits du magasin (12/12/2026, maquette posts-autres-produits, après 3
 * et 4) : rien n'est inventé, seuls les produits de la gamme, des campagnes et du webshop (`$d` : la réponse d'agpProduits)
 * peuvent être cochés. Par nom : le produit au même nom, sinon ceux dont le nom contient tous ses mots — trois au plus :
 * cochés ; plus : `choix` (les trois plus vendus, et la catégorie du webshop qui en porte le plus : « Tous les … ») ; une
 * catégorie du webshop au même nom : `choix` aussi ; rien de tout cela : les produits (ou la catégorie) dont le nom est proche
 * à l'orthographe (`agpProche`), marqués `proche` ; rien : `introuvable`. Un produit sans photo (`sansPhoto` du Marketing,
 * 12/12/2026) n'est ni coché ni proposé : son nom passe dans `sansPhoto` du terme, ou le terme est `sansPhoto` s'ils le sont tous.
 */
function agpComprendre(array $d, array $noms): array
{
    $ps = []; $web = [];
    foreach ((array) ($d['sources'] ?? []) as $x) {
        if (($x['type'] ?? '') === 'webshop') { $web[] = $x; }
        foreach ((array) ($x['produits'] ?? []) as $p) {
            if (!isset($ps[$p['id']])) { $ps[$p['id']] = ['id' => $p['id'], 'nom' => (string) $p['nom'], 'photo' => $p['photo'] ?? null, 'rang' => $p['rang'] ?? null, 'sansPhoto' => !empty($p['sansPhoto']), 'mots' => agpMots((string) $p['nom'] . ' ' . (string) ($p['nomNl'] ?? ''))]; }
            elseif ($ps[$p['id']]['rang'] === null && ($p['rang'] ?? null) !== null) { $ps[$p['id']]['rang'] = $p['rang']; }
        }
    }
    $vue = static fn (array $p) => ['id' => $p['id'], 'nom' => $p['nom'], 'photo' => $p['photo']];
    $parVente = static function (array $l): array { usort($l, static fn ($a, $b) => [$a['rang'] ?? PHP_INT_MAX, $a['nom']] <=> [$b['rang'] ?? PHP_INT_MAX, $b['nom']]); return $l; };
    $contient = static function (array $mots, array $dans): bool {
        foreach ($mots as $m) {
            $ok = false;
            foreach ($dans as $w) { if ($w === $m || (mb_strlen($m) >= 4 && str_starts_with($w, $m))) { $ok = true; break; } }
            if (!$ok) { return false; }
        }
        return true;
    };
    $presque = static function (array $mots, array $dans): bool {
        foreach ($mots as $m) {
            $ok = false;
            foreach ($dans as $w) { if (agpProche($m, $w)) { $ok = true; break; } }
            if (!$ok) { return false; }
        }
        return true;
    };
    $termes = []; $ids = [];
    foreach ($noms as $nom) {
        $mots = agpMots($nom);
        if ($mots === []) { continue; }
        $cle = implode(' ', $mots);
        $exact = array_values(array_filter($ps, static fn ($p) => implode(' ', agpMots($p['nom'])) === $cle));
        $cat = null;
        foreach ($web as $x) { if (implode(' ', agpMots((string) $x['titre'])) === $cle) { $cat = $x; break; } }
        $trouves = $exact ?: $parVente(array_values(array_filter($ps, static fn ($p) => $contient($mots, $p['mots']))));
        // Rien au même nom ni avec tous les mots : un nom proche à l'orthographe (« canneloni » → Cannelloni), dit comme tel.
        $proche = false;
        if ($trouves === [] && $cat === null) {
            $trouves = $parVente(array_values(array_filter($ps, static fn ($p) => $presque($mots, $p['mots']))));
            // comme pour le bon nom : le produit qui n'a que ces mots passe avant ceux qui en ont d'autres (« croisant » → Croissant)
            $seul = array_values(array_filter($trouves, static fn ($p) => count(agpMots($p['nom'])) === count($mots)));
            if ($seul !== []) { $trouves = $seul; }
            if ($trouves === []) { foreach ($web as $x) { if ($presque($mots, agpMots((string) $x['titre'])) && count($mots) === count(agpMots((string) $x['titre']))) { $cat = $x; break; } } }
            $proche = $trouves !== [] || $cat !== null;
        }
        if ($cat === null && count($trouves) > 3) {
            // la catégorie du webshop qui porte le plus de ces produits : « Tous les … » ; à égalité, le nom est ambigu
            // (« pain » : deux pains de la Boulangerie, deux pains au chocolat de la Viennoiserie) : pas de catégorie
            $compte = [];
            foreach ($web as $i => $x) { $compte[$i] = count(array_intersect(array_column($x['produits'], 'id'), array_column($trouves, 'id'))); }
            $haut = $compte ? max($compte) : 0;
            if ($haut >= 2 && count(array_keys($compte, $haut, true)) === 1) { $cat = $web[array_search($haut, $compte, true)]; }
        }
        $catV = $cat !== null ? ['id' => (string) $cat['id'], 'titre' => (string) $cat['titre'], 'nombre' => (int) ($cat['nombre'] ?? count($cat['produits']))] : null;
        if ($trouves === [] && $cat !== null) { $trouves = $parVente(array_map(static fn ($p) => $ps[$p['id']], array_values(array_filter($cat['produits'], static fn ($p) => isset($ps[$p['id']]))))); }
        if ($trouves === []) { $termes[] = ['terme' => $nom, 'statut' => 'introuvable', 'produits' => [], 'categorie' => null]; continue; }
        // Sans photo, ni dans la médiathèque ni sur le webshop (12/12/2026, maquette posts-sans-photo) : ni coché ni proposé,
        // l'agent le dit ; tous sans photo : `sansPhoto`.
        $sansP = array_values(array_filter($trouves, static fn ($p) => $p['sansPhoto']));
        if ($sansP !== []) {
            $avecP = array_values(array_filter($trouves, static fn ($p) => !$p['sansPhoto']));
            if ($avecP === []) {
                $termes[] = ['terme' => $nom, 'statut' => 'sansPhoto', 'produits' => array_map($vue, array_slice($sansP, 0, 3)), 'categorie' => null] + ($proche ? ['proche' => true] : []);
                continue;
            }
            $dits = count($trouves) <= 3 ? array_map(static fn ($p) => $p['nom'], $sansP) : [];
            $trouves = $avecP;
        } else { $dits = []; }
        if (count($trouves) <= 3 && ($exact || $cat === null)) {
            $termes[] = ['terme' => $nom, 'statut' => 'trouve', 'produits' => array_map($vue, $trouves), 'categorie' => null] + ($proche ? ['proche' => true] : []) + ($dits ? ['sansPhoto' => $dits] : []);
            foreach ($trouves as $p) { $ids[$p['id']] = true; }
            continue;
        }
        $termes[] = ['terme' => $nom, 'statut' => 'choix', 'produits' => array_map($vue, array_slice($trouves, 0, 3)), 'categorie' => $catV, 'nombre' => count($trouves)] + ($proche ? ['proche' => true] : []) + ($dits ? ['sansPhoto' => $dits] : []);
    }
    return ['termes' => $termes, 'ids' => array_keys($ids)];
}

/** Des posts prêts pour les produits cochés : [statut, corps]. `exclure` : les clés déjà montrées (« Plus de variations »). */
function agpPrets(int $sid, array $b, ?callable $http = null): array
{
    $ids = array_values(array_unique(array_filter(array_map(static fn ($v) => is_string($v) && preg_match('/^[\w-]{1,40}$/', $v) ? $v : null, is_array($b['produits'] ?? null) ? $b['produits'] : []))));
    // Toute une catégorie du webshop (12/12/2026) : un post « La gamme » avec ses trois plus vendus ; trois au plus.
    $gammes = array_values(array_slice(array_unique(array_filter(array_map(static fn ($v) => is_string($v) && preg_match('/^[\w-]{1,60}$/', $v) ? $v : null,
        is_array($b['gammes'] ?? null) ? $b['gammes'] : []))), 0, 3));
    if ($ids === [] && $gammes === []) { return [422, ['error' => 'Cochez au moins un produit.']]; }
    if (count($ids) > AGP_PRETS_MAX) { return [422, ['error' => AGP_PRETS_MAX . ' produits au plus.']]; }
    // Une clé : modèle|produit (ceux de « La gamme » joints par +)|fond|mise en page[|p<n° de la promotion du réseau>].
    $exclure = array_values(array_filter(array_map(static fn ($v) => is_string($v) && preg_match('/^[\w-]{1,40}\|[\w+-]{0,130}\|[a-z]{1,12}(\|[a-z-]{1,12})?(\|p\d{1,12})?(\|m\d{1,12})?$/', $v) ? $v : null,
        array_slice(is_array($b['exclure'] ?? null) ? $b['exclure'] : [], 0, 200))));
    $mises = array_values(array_intersect(AGP_MISES, array_map('agpMise', is_array($b['mises'] ?? null) ? $b['mises'] : [])));
    $corps = ['shop' => (string) $sid, 'produits' => $ids, 'variations' => max(1, min(3, (int) ($b['variations'] ?? 2))), 'exclure' => $exclure]
        + ($mises !== [] ? ['mises' => $mises] : []) + ($gammes !== [] ? ['gammes' => $gammes] : [])
        // Sans prix pour tout le lot ; un post de plus avec la promotion du réseau du produit qui en a une (11/12/2026).
        + (($b['sansPrix'] ?? null) === true ? ['sansPrix' => true] : []) + (($b['promos'] ?? null) === true ? ['promos' => true] : [])
        // Un post de plus avec le menu de TF Buddy que le produit déclenche (11/12/2026) ; sans le mot : comme les promotions.
        + (is_bool($b['menus'] ?? null) ? ['menus' => $b['menus']] : [])
        // L'illustration choisie de chaque produit coché (12/12/2026) : une clé par produit, rien d'autre.
        + (($il = agpIllusDe($b['illus'] ?? null, $ids)) !== [] ? ['illus' => $il] : []);
    [$code, $j, $parti] = agpAppel('POST', '/integration/franchise/prets', $corps, 120, $http);
    if ($code !== 200 || !is_array($j['prets'] ?? null)) { return agpRefus($code === 200 ? 500 : $code, $j, $parti, false); }
    return [200, ['prets' => array_map('agpVue', array_values(array_filter($j['prets'], 'is_array'))), 'reste' => max(0, (int) ($j['reste'] ?? 0)),
        'promotionsLues' => ($j['promotionsLues'] ?? true) !== false, 'menusLus' => ($j['menusLus'] ?? true) !== false, 'jourApercu' => agpJour($j['jourApercu'] ?? null) ?: null]];
}

/** Les illustrations choisies du navigateur : {produit coché: clé}, le reste écarté. */
function agpIllusDe(mixed $m, array $ids): array
{
    $o = [];
    foreach (is_array($m) ? $m : [] as $id => $c) { if (in_array((string) $id, $ids, true) && ($c = agpIllus($c)) !== null) { $o[(string) $id] = $c; } }
    return $o;
}

/** Un post relu et redessiné : [statut, corps]. */
function agpApercu(int $sid, array $b, ?callable $http = null): array
{
    $p = agpProposition($b['proposition'] ?? null, false, true);
    if ($p === null || ($p['modele'] ?? '') === '') { return [422, ['error' => 'Aucun post à redessiner.']]; }
    [$code, $j, $parti] = agpAppel('POST', '/integration/franchise/apercus', ['shop' => (string) $sid, 'proposition' => $p], 60, $http);
    if ($code !== 200 || !is_array($j['proposition'] ?? null)) { return agpRefus($code === 200 ? 500 : $code, $j, $parti, false); }
    return [200, ['proposition' => agpVue($j['proposition'])]];
}

/** Les budgets d'un dark post, lus au Marketing (ceux de Troop) : jamais le réel. */
function agpPub(int $sid, ?callable $http = null): array
{
    [$code, $j, $parti] = agpAppel('GET', '/integration/franchise/pub-options?shop=' . $sid, null, 25, $http);
    if ($code !== 200 || !is_array($j)) { return agpRefus($code === 200 ? 500 : $code, $j, $parti, false); }
    $opts = [];
    foreach ((array) ($j['options'] ?? []) as $o) {
        if (!is_array($o) || (int) ($o['n'] ?? 0) < 2) { continue; }
        $opts[] = ['n' => (int) $o['n'], 'nom' => agpTexte($o['nom'] ?? null, 60) ?? '', 'montant' => round((float) ($o['montant'] ?? 0), 2), 'jours' => (int) ($o['jours'] ?? 0),
            'rayon' => (int) ($o['rayon'] ?? 0), 'portee' => is_int($o['portee'] ?? null) ? $o['portee'] : null];
    }
    $bu = is_array($j['budget'] ?? null) ? $j['budget'] : [];
    return [200, ['ouvert' => !empty($j['ouvert']) && $opts !== [], 'raison' => agpTexte($j['raison'] ?? null, 300), 'options' => $opts, 'conseil' => (int) ($j['conseil'] ?? 2),
        'budget' => ['montant' => round((float) ($bu['montant'] ?? 0), 2), 'depense' => round((float) ($bu['depense'] ?? 0), 2), 'epuise' => !empty($bu['epuise'])]]];
}

/* --- Les posts du mois (12/12/2026) ------------------------------------------------------------------------------
 *
 * Sam : « propose-moi des posts sur tout le mois », puis « Coder la maquette, rajouter nombre de posts sur le mois et la
 * structure (max 12 posts) » (maquette panel/docs/maquettes/cm-promos-creneaux-mois). Le plan est fait au Marketing, sans
 * modèle d'IA (src/agentmois.php de l'API Social) : quatre semaines depuis lundi prochain, l'événement, le rendez-vous de
 * la semaine, les promotions à leurs jours, les produits, 12 posts au plus. Rien n'est programmé ici : « Programmer » reste
 * le clic du franchisé (agpProgrammer).
 */

/** Le brief du mois venu du navigateur, réduit à ses champs. */
function agpBriefMois(mixed $b): array
{
    $b = is_array($b) ? $b : [];
    $id = static fn ($v): ?string => is_string($v) && preg_match('/^[\w-]{1,40}$/', $v) ? $v : null;
    $rdv = is_array($b['rdv'] ?? null) ? $b['rdv'] : null;
    $rj = is_int($rdv['jour'] ?? null) ? $rdv['jour'] : 0;
    $total = is_int($b['total'] ?? null) ? $b['total'] : AGP_MOIS_MAX;
    return array_filter([
        'produits' => array_values(array_slice(array_unique(array_filter(array_map($id, is_array($b['produits'] ?? null) ? $b['produits'] : []))), 0, 12)),
        'choisir' => ($b['choisir'] ?? null) === true,
        'promos' => array_values(array_slice(array_unique(array_filter(is_array($b['promos'] ?? null) ? $b['promos'] : [], static fn ($v) => is_int($v) && $v > 0)), 0, 6)),
        'rdv' => $rj >= 1 && $rj <= 7 ? ['jour' => $rj, 'promo' => is_int($rdv['promo'] ?? null) && $rdv['promo'] > 0 ? $rdv['promo'] : null, 'produit' => $id($rdv['produit'] ?? null)] : null,
        'evenement' => agpEvenement($b['evenement'] ?? null),
        'total' => max(1, min(AGP_MOIS_MAX, $total)),
        'prix' => ($b['prix'] ?? true) !== false,
    ], static fn ($v) => $v !== null);
}

/** Le plan du mois : [statut, corps] {debut, fin, calendrier, semaines, max, demande, places, propositions, structure, notes, produits}. */
function agpMois(int $sid, array $b, ?callable $http = null): array
{
    $brief = agpBriefMois($b['brief'] ?? null);
    $apercu = ($b['apercu'] ?? true) !== false;
    [$code, $j, $parti] = agpAppel('POST', '/integration/franchise/mois', ['shop' => (string) $sid, 'brief' => $brief, 'apercu' => $apercu], $apercu ? 150 : 60, $http);
    if ($code !== 200 || !is_array($j['propositions'] ?? null) || !is_array($j['calendrier'] ?? null)) { return agpRefus($code === 200 ? 500 : $code, $j, $parti, false); }
    $cal = [];
    foreach (array_slice($j['calendrier'], 0, 31) as $x) {
        if (!is_array($x) || agpJour($x['jour'] ?? null) === '') { continue; }
        $cal[] = ['jour' => (string) $x['jour'], 'ouvert' => !empty($x['ouvert']), 'raison' => agpTexte($x['raison'] ?? null, 60), 'prevus' => max(0, (int) ($x['prevus'] ?? 0))];
    }
    $sem = [];
    foreach (is_array($j['semaines'] ?? null) ? array_slice($j['semaines'], 0, 6) : [] as $x) {
        if (is_array($x) && agpJour($x['lundi'] ?? null) !== '') {
            $sem[] = ['lundi' => (string) $x['lundi'], 'quota' => max(0, (int) ($x['quota'] ?? 0)), 'places' => max(0, (int) ($x['places'] ?? 0)), 'posts' => max(0, (int) ($x['posts'] ?? 0))];
        }
    }
    $props = array_map('agpVue', array_slice(array_values(array_filter($j['propositions'], 'is_array')), 0, AGP_MOIS_MAX));
    $st = is_array($j['structure'] ?? null) ? $j['structure'] : [];
    $structure = ['total' => count($props)];
    foreach (AGP_GENRES as $g) { $structure[$g] = count(array_filter($props, static fn ($p) => ($p['genre'] ?? '') === $g)); }
    return [200, ['debut' => agpJour($j['debut'] ?? null) ?: null, 'fin' => agpJour($j['fin'] ?? null) ?: null, 'calendrier' => $cal, 'semaines' => $sem,
        'max' => AGP_MOIS_MAX, 'demande' => max(1, min(AGP_MOIS_MAX, (int) ($j['demande'] ?? $brief['total']))), 'places' => max(0, (int) ($j['places'] ?? 0)),
        'propositions' => $props, 'structure' => $structure,
        'notes' => array_values(array_filter(array_map(static fn ($n) => agpTexte($n, 300), is_array($j['notes'] ?? null) ? array_slice($j['notes'], 0, 12) : []))),
        'produits' => array_values(array_filter(array_map(static fn ($p) => is_array($p) && agpTexte($p['id'] ?? null, 40) !== null ? ['id' => agpTexte($p['id'], 40), 'nom' => agpTexte($p['nom'] ?? null, 120) ?? ''] : null,
            is_array($j['produits'] ?? null) ? array_slice($j['produits'], 0, 12) : [])))]];
}

/** POST /assistant/magasin/posts/mois {shop, brief, apercu} → le plan du mois (12 posts au plus), rien de programmé. */
function wr_assistant_posts_mois(): array
{
    $b = body();
    $sid = agpMagasin($b['shop'] ?? null);
    if ($sid <= 0) { http_response_code(422); return ['error' => 'magasin manquant']; }
    [$code, $corps] = agpMois($sid, $b);
    http_response_code($code);
    return $corps;
}

/** GET /assistant/magasin/posts/produits?shop= → {sources, lus, fonds, mises, variationsMax, pretsMax}. */
function ep_assistant_posts_produits(): array
{
    $sid = agpMagasin($_GET['shop'] ?? null);
    if ($sid <= 0) { http_response_code(422); return ['error' => 'magasin manquant']; }
    [$code, $corps] = agpProduits($sid);
    http_response_code($code);
    return $corps;
}

/** GET /assistant/magasin/posts/illustrations?shop=&produit= → {produit, illustrations, auto, mediathequeLue}. */
function ep_assistant_posts_illustrations(): array
{
    $sid = agpMagasin($_GET['shop'] ?? null);
    if ($sid <= 0) { http_response_code(422); return ['error' => 'magasin manquant']; }
    [$code, $corps] = agpIllustrations($sid, (string) ($_GET['produit'] ?? ''));
    http_response_code($code);
    return $corps;
}

/** GET /assistant/magasin/posts/pub?shop= → {ouvert, raison, options, budget}. */
function ep_assistant_posts_pub(): array
{
    $sid = agpMagasin($_GET['shop'] ?? null);
    if ($sid <= 0) { http_response_code(422); return ['error' => 'magasin manquant']; }
    [$code, $corps] = agpPub($sid);
    http_response_code($code);
    return $corps;
}

/** POST /assistant/magasin/posts/prets {shop, produits, variations, mises, exclure, sansPrix, promos} → {prets, reste, promotionsLues}. */
function wr_assistant_posts_prets(): array
{
    $b = body();
    $sid = agpMagasin($b['shop'] ?? null);
    if ($sid <= 0) { http_response_code(422); return ['error' => 'magasin manquant']; }
    [$code, $corps] = agpPrets($sid, $b);
    http_response_code($code);
    return $corps;
}

/** POST /assistant/magasin/posts/apercu {shop, proposition} → {proposition}. */
function wr_assistant_posts_apercu(): array
{
    $b = body();
    $sid = agpMagasin($b['shop'] ?? null);
    if ($sid <= 0) { http_response_code(422); return ['error' => 'magasin manquant']; }
    [$code, $corps] = agpApercu($sid, $b);
    http_response_code($code);
    return $corps;
}

/** GET /assistant/magasin/posts?shop= → {lu, calendrier, postsMax, semaine, regles, modeles} ; {lu: false, erreur} si le Marketing est muet. */
function ep_assistant_posts(): array
{
    $sid = agpMagasin($_GET['shop'] ?? null);
    if ($sid <= 0) { http_response_code(422); return ['error' => 'magasin manquant']; }
    return agpCalendrier($sid);
}

/** POST /assistant/magasin/posts/propositions {shop, genre, jours, idee, propositions, jour} → {propositions, phrase, semaines}. */
function wr_assistant_posts_propositions(): array
{
    $b = body();
    $sid = agpMagasin($b['shop'] ?? null);
    if ($sid <= 0) { http_response_code(422); return ['error' => 'magasin manquant']; }
    [$code, $corps] = agpProposer($sid, $b);
    http_response_code($code);
    return $corps;
}

/** POST /assistant/magasin/posts/programmer {shop, propositions} → {resultats, programmes, semaines}. */
function wr_assistant_posts_programmer(): array
{
    $b = body();
    $sid = agpMagasin($b['shop'] ?? null);
    if ($sid <= 0) { http_response_code(422); return ['error' => 'magasin manquant']; }
    [$code, $corps] = agpProgrammer($sid, $b);
    http_response_code($code);
    return $corps;
}
