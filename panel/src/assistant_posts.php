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
const AGP_CHAMPS = ['jour', 'heure', 'modele', 'produit', 'remise', 'offre', 'prixPromo', 'du', 'au', 'phrase'];
/** Ce que le navigateur reçoit d'une proposition. */
const AGP_VUS = ['jour', 'heure', 'modele', 'modeleNom', 'produit', 'remise', 'offre', 'prixPromo', 'du', 'au', 'phrase', 'idee', 'titre', 'texte', 'erreurs', 'canaux', 'image'];
const AGP_POSTS_MAX = 9;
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

/** Une proposition venue du navigateur, réduite à ses champs (AGP_CHAMPS), chacun d'un type simple. */
function agpProposition(mixed $p, bool $avecIdee = false): ?array
{
    if (!is_array($p) || agpJour($p['jour'] ?? null) === '') { return null; }
    $o = [];
    foreach (AGP_CHAMPS as $k) {
        $v = $p[$k] ?? null;
        if (is_string($v)) { $o[$k] = mb_substr($v, 0, 300); } elseif (is_int($v) || is_float($v)) { $o[$k] = $v; }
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
    return $o;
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
        'modeles' => array_values(array_filter((array) ($j['modeles'] ?? []), 'is_array'))];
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
        'phrase' => mb_substr((string) ($j['phrase'] ?? ''), 0, 400), 'semaines' => agpSemaines($j['semaines'] ?? null)]];
}

/** Le lot programmé, au clic du franchisé : [statut, corps]. */
function agpProgrammer(int $sid, array $b, ?callable $http = null): array
{
    $liste = is_array($b['propositions'] ?? null) ? array_values($b['propositions']) : [];
    $props = array_values(array_filter(array_map('agpProposition', $liste)));
    if ($props === [] || count($props) !== count($liste)) { return [422, ['error' => 'Aucun post à programmer, ou une proposition illisible : rien n’est parti.']]; }
    if (count($props) > AGP_POSTS_MAX) { return [422, ['error' => AGP_POSTS_MAX . ' posts au plus.']]; }
    [$code, $j, $parti] = agpAppel('POST', '/integration/franchise/posts', ['shop' => (string) $sid, 'propositions' => $props], 170, $http);
    if ($code !== 200 || !is_array($j['resultats'] ?? null)) { return agpRefus($code === 200 ? 500 : $code, $j, $parti, true); }
    $res = [];
    foreach ($j['resultats'] as $r) {
        if (!is_array($r) || agpJour($r['jour'] ?? null) === '') { continue; }
        $res[] = ['jour' => (string) $r['jour'], 'ok' => !empty($r['ok']), 'deja' => !empty($r['deja']), 'statut' => is_string($r['statut'] ?? null) ? mb_substr($r['statut'], 0, 40) : null,
            'heure' => is_string($r['heure'] ?? null) ? mb_substr($r['heure'], 0, 5) : null, 'titre' => is_string($r['titre'] ?? null) ? mb_substr($r['titre'], 0, 200) : null,
            'erreur' => empty($r['ok']) ? mb_substr((string) ($r['erreur'] ?? 'Ce post n’a pas été programmé.'), 0, 400) : null];
    }
    $faits = count(array_filter($res, static fn ($r) => $r['ok'] && !$r['deja']));
    if ($faits > 0 && function_exists('journalAdd')) {
        journalAdd('Dashboard', 'Assistant', null, 'Magasin ' . $sid . ' (Community manager) : ' . $faits . ' post(s) programmé(s) par le franchisé — '
            . implode(', ', array_map(static fn ($r) => $r['jour'] . ' ' . ($r['heure'] ?? ''), array_filter($res, static fn ($r) => $r['ok'] && !$r['deja']))));
    }
    return [200, ['resultats' => $res, 'programmes' => $faits, 'semaines' => agpSemaines($j['semaines'] ?? null)]];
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
