<?php
/**
 * L'Assistant IA : le community manager fait un FILM AU TRAIT du magasin, par Troop et la régie (01/01/2027, lot 2
 * de la spec docs/superpowers/specs/2027-01-01-films-au-trait-community-manager-design.md ; maquette
 * panel/docs/maquettes/films-au-trait, validée, « Oui, fais le lot 2 »).
 *
 * Le gérant CHOISIT dans ce qu'on lui propose — un produit de sa gamme, une illustration au trait de la marque, une
 * couleur de la charte — et Troop compose le film ; la régie des écrans le rend en MP4 1080 × 1920, avec sa version
 * légère 720 × 1280 pour Facebook. Le magasin ne règle rien du réseau : ni la durée, ni le nombre de scènes, ni le
 * décor (le décor IA attend le lot 4 et se dit fermé).
 *
 * - GET  /assistant/magasin/film/choix?shop=   ce qu'il peut choisir (op `film_choix` de Troop : les illustrations que
 *   la régie sert, les couleurs sans noir ni fond clair, les bornes, le décor fermé), ses produits (ceux de « Créer un
 *   post » : la gamme en cours et les campagnes du réseau, jamais un produit inventé) et ses derniers films. Aucun
 *   appel au modèle, rien n'est compté.
 * - POST /assistant/magasin/film {shop, demande, produit, trait, couleur} : Troop compose (op `film`), la régie rend.
 *   Au budget IA du mois du magasin (« Films » dans la jauge), 402 sans appel quand il est épuisé. Un film à la fois
 *   par magasin (réservation AGF_RESERVE, reprise au-delà) : deux clics, deux onglets, un seul film payé.
 * - GET  /assistant/magasin/film/fichier?shop=&film=&f=mp4|leger|apercu : le fichier, relayé de Troop, qui ne le rend
 *   qu'à la boutique qui l'a demandé. Le numéro chez Troop est celui GARDÉ avec le film, jamais un numéro du navigateur.
 * - POST /assistant/magasin/film/story {shop, film} : LE CLIC DU FRANCHISÉ — « Publier en story ». Le film part au
 *   Marketing (`POST /integration/franchise/films`), qui le met dans la file du community manager : le franchiseur
 *   valide chaque post un par un (`mar_sa_validation`), rien ne part sans approbation. L'agent ne publie jamais seul.
 *
 * Le dashboard ne lit jamais ai_tro_* ni les tables du Marketing : tout passe par boutique.php et par l'API du module.
 * « Mettre à l'écran du magasin » (la médiathèque de la régie) est le lot 3 : le bouton n'est pas ici.
 */

const AGF_RESERVE = 420;        // secondes : un film qui n'a pas répondu après sept minutes est perdu
const AGF_DELAI = 400;          // secondes laissées à Troop (dix tours, trois rendus de la régie)
const AGF_FILMS_VUS = 6;        // les derniers films montrés au magasin
const AGF_DEMANDE_MAX = 600;
const AGF_PRODUITS_MAX = 40;     // les produits proposés au gérant (ceux de « Créer un post »)

/** La table des films du magasin, créée au premier appel. */
function agfTable(): void
{
    static $fait = false;
    if ($fait) { return; }
    Db::exec('CREATE TABLE IF NOT EXISTS panel_aia_film (
        id INT AUTO_INCREMENT PRIMARY KEY,
        shop_id INT NOT NULL,
        etat VARCHAR(12) NOT NULL DEFAULT "encours",
        demande VARCHAR(700) NOT NULL DEFAULT "",
        choix TEXT NULL,
        vue TEXT NULL,
        troop_id INT NOT NULL DEFAULT 0,
        regie_url VARCHAR(500) NULL,
        story_ref TEXT NULL,
        story_le DATETIME NULL,
        cree DATETIME NOT NULL,
        maj DATETIME NOT NULL,
        INDEX idx_film_shop (shop_id, id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $fait = true;
}

/** Ce que l'écran voit d'un film rendu par Troop (liste blanche) ; null s'il est illisible. */
function agfVue(mixed $j): ?array
{
    if (!is_array($j) || (int) ($j['id'] ?? 0) <= 0) { return null; }
    $l = (int) ($j['largeur'] ?? 0); $h = (int) ($j['hauteur'] ?? 0); $d = (float) ($j['duree'] ?? 0);
    if ($l <= 0 || $h <= 0 || $d <= 0) { return null; }
    return ['id' => (int) $j['id'], 'titre' => mb_substr(trim((string) ($j['titre'] ?? '')), 0, 120),
        // jamais rendue à l'écran (agfPourEcran la retire avec le numéro de Troop) : le Marketing y reprend le MP4
        'regie' => mb_substr(trim((string) ($j['url'] ?? '')), 0, 500),
        'phrase' => mb_substr(trim((string) ($j['phrase'] ?? '')), 0, 400), 'duree' => round($d, 1),
        'largeur' => $l, 'hauteur' => $h, 'scenes' => max(0, (int) ($j['scenes'] ?? 0)), 'leger' => !empty($j['leger'])];
}

/** Le film tel que l'écran le lit : sa vue, son numéro du dashboard, jamais son numéro chez Troop. */
function agfPourEcran(array $r): array
{
    $v = agfVue(json_decode((string) ($r['vue'] ?? ''), true));
    if ($v === null) { return []; }
    unset($v['id'], $v['regie']);
    $c = json_decode((string) ($r['choix'] ?? ''), true);
    return ['film' => (int) $r['id'], 'le' => (string) $r['maj'], 'demande' => (string) $r['demande'],
        'produit' => is_array($c['produit'] ?? null) ? $c['produit'] : null, 'trait' => (string) ($c['trait'] ?? ''),
        'couleur' => (string) ($c['couleur'] ?? ''), 'story' => agfStoryDe($r['story_ref'] ?? null)] + $v;
}

/** L'envoi au réseau gardé avec le film : ce que l'écran en montre ; null tant que rien n'est parti. */
function agfStoryDe(mixed $v): ?array
{
    $j = is_string($v) && str_starts_with(trim($v), '{') ? json_decode($v, true) : null;
    if (!is_array($j)) { return is_string($v) && trim($v) !== '' ? ['statut' => 'Envoyé au réseau, à valider'] : null; }
    return ['statut' => mb_substr((string) ($j['statut'] ?? ''), 0, 40), 'quand' => mb_substr((string) ($j['quand'] ?? ''), 0, 40)];
}

/** Les choix du gérant, relus ici avant de partir chez Troop (le serveur ne laisse passer que ce qu'il connaît). */
function agfChoixDuCorps(array $b): array
{
    $out = [];
    $p = is_array($b['produit'] ?? null) ? $b['produit'] : [];
    $nom = trim((string) ($p['nom'] ?? ''));
    if ($nom !== '') {
        $out['produit'] = ['nom' => mb_substr($nom, 0, 120), 'prix' => mb_substr(trim((string) ($p['prix'] ?? '')), 0, 20),
            'gamme' => mb_substr(trim((string) ($p['gamme'] ?? '')), 0, 80)];
    }
    $t = trim((string) ($b['trait'] ?? ''));
    if ($t !== '') { $out['trait'] = $t; }            // Troop le vérifie contre ce que la régie sert
    $c = trim((string) ($b['couleur'] ?? ''));
    if ($c !== '') { $out['couleur'] = $c; }          // Troop le vérifie contre la charte (jamais de noir)
    return $out;
}

/**
 * GET /assistant/magasin/film/choix?shop= → {lu, traits, couleurs, couleurDefaut, scenesMax, dureeMax, largeur,
 * hauteur, decor, produits, films, budget}. Aucun appel au modèle.
 */
function ep_assistant_film_choix(?callable $appel = null, ?callable $produits = null): array
{
    $appel ??= 'agtTroopAppel';
    $sid = agvEntier($_GET['shop'] ?? null);
    if ($sid <= 0) { http_response_code(422); return ['error' => 'magasin manquant']; }
    $bq = agtBoutique($sid);
    try { [$code, $j] = $appel(['op' => 'film_choix', 'client' => AGT_CLIENT, 'boutique' => ['id' => $bq['id'], 'nom' => $bq['nom'], 'ville' => $bq['court']]], 20); }
    catch (Throwable $e) { [$code, $j] = [0, null]; }
    $ok = (int) $code === 200 && is_array($j);
    $traits = [];
    foreach ((array) ($ok ? ($j['traits'] ?? []) : []) as $t) {
        if (!is_array($t) || !is_string($t['fichier'] ?? null)) { continue; }
        $traits[] = ['fichier' => mb_substr((string) $t['fichier'], 0, 120), 'nom' => mb_substr(trim((string) ($t['nom'] ?? '')), 0, 80)];
    }
    $couleurs = [];
    foreach ((array) ($ok ? ($j['couleurs'] ?? []) : []) as $c) {
        if (!is_array($c) || !preg_match('/^#[0-9A-Fa-f]{6}$/', (string) ($c['hex'] ?? ''))) { continue; }
        $couleurs[] = ['hex' => strtoupper((string) $c['hex']), 'nom' => mb_substr(trim((string) ($c['nom'] ?? '')), 0, 40)];
    }
    $decor = is_array($ok ? ($j['decor'] ?? null) : null) ? $j['decor'] : ['ouvert' => false, 'raison' => ''];
    return ['lu' => $ok && $traits !== [] && $couleurs !== [],
        'traits' => $traits, 'couleurs' => $couleurs,
        'couleurDefaut' => preg_match('/^#[0-9A-Fa-f]{6}$/', (string) ($j['couleur_defaut'] ?? '')) ? strtoupper((string) $j['couleur_defaut']) : ($couleurs[0]['hex'] ?? ''),
        'scenesMax' => (int) ($j['scenes_max'] ?? 0), 'dureeMax' => round((float) ($j['duree_max'] ?? 0), 1),
        'largeur' => (int) ($j['largeur'] ?? 0), 'hauteur' => (int) ($j['hauteur'] ?? 0),
        'decor' => ['ouvert' => !empty($decor['ouvert']), 'raison' => mb_substr(trim((string) ($decor['raison'] ?? '')), 0, 300)],
        'produits' => agfProduits($sid, $produits), 'films' => agfFilms($sid),
        'budget' => agtBudgetDe($ok ? ($j['budget'] ?? null) : null) ?? agtBudget($sid, $appel, true)];
}

/** Les produits qu'on peut mettre dans un film : ceux de « Créer un post » (gamme en cours et campagnes du réseau). */
function agfProduits(int $sid, ?callable $produits = null): array
{
    $produits ??= function_exists('agpProduits') ? 'agpProduits' : null;
    if ($produits === null) { return []; }
    try { [$code, $j] = $produits($sid); } catch (Throwable $e) { error_log('assistant_film : ' . $e->getMessage()); return []; }
    $out = [];
    if ((int) $code !== 200) { return $out; }
    foreach ((array) ($j['sources'] ?? []) as $s) {
        $gamme = mb_substr(trim((string) ($s['nom'] ?? '')), 0, 80);
        foreach ((array) ($s['produits'] ?? []) as $p) {
            // Sans photo, pas de film : le produit n'est jamais redessiné, sa photo se pose sur le trait.
            if (!is_array($p) || trim((string) ($p['nom'] ?? '')) === '' || !empty($p['sansPhoto'])) { continue; }
            $out[] = ['nom' => mb_substr(trim((string) $p['nom']), 0, 120), 'prix' => mb_substr(trim((string) ($p['prix'] ?? '')), 0, 20),
                'gamme' => $gamme, 'photo' => is_string($p['photo'] ?? null) ? $p['photo'] : null];
            if (count($out) >= AGF_PRODUITS_MAX) { return $out; }
        }
    }
    return $out;
}

/** Les derniers films du magasin, les plus récents d'abord. */
function agfFilms(int $sid): array
{
    try { agfTable(); $r = Db::rows('SELECT * FROM panel_aia_film WHERE shop_id = ? AND etat = ? ORDER BY id DESC LIMIT ' . AGF_FILMS_VUS, [$sid, 'fait']); }
    catch (Throwable $e) { error_log('assistant_film : ' . $e->getMessage()); return []; }
    $out = [];
    foreach ($r as $x) { $v = agfPourEcran($x); if ($v !== []) { $out[] = $v; } }
    return $out;
}

/** POST /assistant/magasin/film {shop, demande, produit, trait, couleur} → {film, budget}. */
function wr_assistant_film(?callable $appel = null): array
{
    $appel ??= 'agtTroopAppel';
    $b = body();
    $sid = agvEntier($b['shop'] ?? null);
    $demande = mb_substr(trim(preg_replace('/\s+/u', ' ', (string) ($b['demande'] ?? ''))), 0, AGF_DEMANDE_MAX);
    if ($sid <= 0 || $demande === '') { http_response_code(422); return ['error' => 'magasin ou demande manquant']; }
    $choix = agfChoixDuCorps($b);
    try {
        agfTable();
        // La réservation, avant l'appel : un film à la fois par magasin, deux clics n'en paient pas deux.
        Db::exec('DELETE FROM panel_aia_film WHERE shop_id = ? AND etat = ? AND cree < NOW() - INTERVAL ' . AGF_RESERVE . ' SECOND', [$sid, 'encours']);
        if ((int) (Db::row('SELECT COUNT(*) n FROM panel_aia_film WHERE shop_id = ? AND etat = ?', [$sid, 'encours'])['n'] ?? 0) > 0) {
            http_response_code(409); return ['error' => 'Le community manager fait déjà un film : il arrive.', 'enCours' => true];
        }
        Db::exec('INSERT INTO panel_aia_film (shop_id, etat, demande, choix, cree, maj) VALUES (?, ?, ?, ?, NOW(), NOW())',
            [$sid, 'encours', $demande, json_encode($choix, JSON_UNESCAPED_UNICODE)]);
        $fid = (int) Db::pdo()->lastInsertId();
    } catch (Throwable $e) { error_log('assistant_film : ' . $e->getMessage()); http_response_code(503); return ['error' => 'Le film n’a pas pu être lancé. Réessayez.']; }
    @set_time_limit(AGF_DELAI + 30);
    $bq = agtBoutique($sid);
    try { [$code, $j] = $appel(['op' => 'film', 'client' => AGT_CLIENT, 'boutique' => ['id' => $bq['id'], 'nom' => $bq['nom'], 'ville' => $bq['court']],
        'demande' => $demande] + $choix, AGF_DELAI); }
    catch (Throwable $e) { [$code, $j] = [0, null]; }
    $v = (int) $code === 200 ? agfVue($j) : null;
    if ($v === null) {
        try { Db::exec('DELETE FROM panel_aia_film WHERE id = ? AND shop_id = ? AND etat = ?', [$fid, $sid, 'encours']); } catch (Throwable $e) { /* la réservation expirera */ }
        if ((int) $code === 402) { return agvRelais($sid, 402, $j, $appel, static fn (array $j): array => []); }
        if ((int) $code === 409 || (int) $code === 422) {
            http_response_code((int) $code);
            $msg = trim((string) ($j['erreur'] ?? ''));
            return ['error' => $msg !== '' ? $msg : 'Ce choix n’est pas ouvert.', 'type' => mb_substr((string) ($j['type'] ?? ''), 0, 20)];
        }
        if ((int) $code === 0) { http_response_code(503); return ['error' => 'Le community manager n’a pas fini à temps : réessayez dans un instant.']; }
        http_response_code(502);
        $msg = trim((string) ($j['erreur'] ?? ''));
        return ['error' => $msg !== '' && (int) $code === 502 ? $msg : 'Le film n’a pas pu être fait. Réessayez.'];
    }
    try {
        Db::exec('UPDATE panel_aia_film SET etat = ?, vue = ?, troop_id = ?, regie_url = ?, maj = NOW() WHERE id = ? AND shop_id = ?',
            ['fait', json_encode($v, JSON_UNESCAPED_UNICODE), $v['id'], $v['regie'], $fid, $sid]);
        $r = Db::row('SELECT * FROM panel_aia_film WHERE id = ? AND shop_id = ?', [$fid, $sid]);
    } catch (Throwable $e) { error_log('assistant_film : ' . $e->getMessage()); $r = null; }
    if ($r === null) { http_response_code(503); return ['error' => 'Le film est fait, mais il n’a pas pu être gardé. Relisez la page.']; }
    if (function_exists('journalAdd')) { journalAdd('Dashboard', 'Assistant', null, 'Magasin ' . $sid . ' : film au trait n° ' . $fid . ' (« ' . $v['titre'] .' », ' . $v['duree'] . ' s)'); }
    return ['film' => agfPourEcran($r), 'budget' => agtBudgetDe($j['budget'] ?? null)];
}

/** Le film GARDÉ du magasin ; null s'il n'est pas à lui ou s'il n'est pas fait. */
function agfLigne(int $sid, int $fid): ?array
{
    if ($sid <= 0 || $fid <= 0) { return null; }
    try { agfTable(); $r = Db::row('SELECT * FROM panel_aia_film WHERE id = ? AND shop_id = ? AND etat = ?', [$fid, $sid, 'fait']); }
    catch (Throwable $e) { error_log('assistant_film : ' . $e->getMessage()); return null; }
    return $r !== null && (int) $r['troop_id'] > 0 ? $r : null;
}

/** Le fichier d'un film, relayé de Troop : [code, type, nom, octets] ou [code, null, message, null]. Sans sortie. */
function agfFichier(int $sid, int $fid, string $f, ?callable $appel = null): array
{
    $appel ??= 'agtTroopAppel';
    if (!in_array($f, ['mp4', 'leger', 'apercu'], true)) { return [422, null, 'fichier : mp4, leger ou apercu', null]; }
    $r = agfLigne($sid, $fid);
    if ($r === null) { return [404, null, 'Aucun film pour ce magasin.', null]; }
    $bq = agtBoutique($sid);
    try { [$code, $j] = $appel(['op' => 'film_fichier', 'client' => AGT_CLIENT, 'boutique' => ['id' => $bq['id'], 'nom' => $bq['nom']], 'id' => (int) $r['troop_id'], 'f' => $f], 120); }
    catch (Throwable $e) { [$code, $j] = [0, null]; }
    $o = (int) $code === 200 && is_string($j['octets'] ?? null) ? base64_decode($j['octets'], true) : false;
    $video = $f !== 'apercu';
    if ($o === false || $o === '' || ($video ? substr($o, 4, 4) !== 'ftyp' : !str_starts_with($o, "\xFF\xD8"))) {
        return (int) $code === 404 ? [404, null, 'Aucun film pour ce magasin.', null] : [502, null, 'Le fichier du film n’a pas pu être lu. Réessayez.', null];
    }
    $nom = preg_match('/^[A-Za-z0-9._-]{1,90}\.(mp4|jpg)$/', (string) ($j['nom'] ?? '')) ? (string) $j['nom'] : 'film-' . $fid . ($video ? '.mp4' : '.jpg');
    return [200, $video ? 'video/mp4' : 'image/jpeg', $nom, $o];
}

/** GET /assistant/magasin/film/fichier?shop=&film=&f= : le MP4, sa version légère ou l'image, puis exit. */
function ep_assistant_film_fichier(): never
{
    [$code, $type, $nom, $o] = agfFichier(agvEntier($_GET['shop'] ?? null), agvEntier($_GET['film'] ?? null), (string) ($_GET['f'] ?? 'mp4'));
    http_response_code($code);
    if ($type === null) { header('Content-Type: application/json; charset=utf-8'); echo json_encode(['error' => $nom], JSON_UNESCAPED_UNICODE); exit; }
    header('Content-Type: ' . $type);
    header('Content-Length: ' . strlen($o));
    header('Cache-Control: private, max-age=600');
    header('Content-Disposition: ' . (!empty($_GET['dl']) ? 'attachment' : 'inline') . '; filename="' . $nom . '"');
    echo $o;
    exit;
}

/**
 * POST /assistant/magasin/film/story {shop, film} — LE CLIC DU FRANCHISÉ. Le film part au Marketing, qui le met dans
 * la file du community manager : le franchiseur valide chaque post un par un. L'agent ne publie jamais seul.
 */
function wr_assistant_film_story(?callable $appel = null, ?callable $marketing = null): array
{
    $appel ??= 'agtTroopAppel';
    $marketing ??= static fn (string $methode, string $chemin, ?array $corps, int $delai): array => agpAppel($methode, $chemin, $corps, $delai);
    $b = body();
    $sid = agvEntier($b['shop'] ?? null); $fid = agvEntier($b['film'] ?? null);
    $r = agfLigne($sid, $fid);
    if ($r === null) { http_response_code(404); return ['error' => 'Aucun film pour ce magasin.']; }
    $v = agfVue(json_decode((string) $r['vue'], true));
    if ($v === null) { http_response_code(404); return ['error' => 'Ce film n’est plus lisible.']; }
    if (($dej = agfStoryDe($r['story_ref'] ?? null)) !== null) { return ['ok' => true, 'deja' => true] + $dej; }
    // Réservé pendant l'envoi : jamais deux publications pour un film.
    $ref = 'film:' . (int) $r['troop_id'];
    try { $pris = Db::exec('UPDATE panel_aia_film SET story_ref = ?, story_le = NOW() WHERE id = ? AND shop_id = ? AND (story_ref IS NULL OR story_ref = \'\')', [$ref, $fid, $sid]); }
    catch (Throwable $e) { error_log('assistant_film : ' . $e->getMessage()); http_response_code(503); return ['error' => 'Le film n’a pas pu être envoyé. Réessayez.']; }
    if ($pris !== 1) { return ['ok' => true, 'deja' => true, 'ref' => $ref]; }
    $regie = (string) ($r['regie_url'] ?? '');
    if ($regie === '') {
        Db::exec('UPDATE panel_aia_film SET story_ref = NULL, story_le = NULL WHERE id = ? AND shop_id = ? AND story_ref = ?', [$fid, $sid, $ref]);
        http_response_code(502);
        return ['error' => 'Ce film n’a pas d’adresse chez la régie : refaites-le.'];
    }
    $bq = agtBoutique($sid);
    // Le Marketing reprend le MP4 chez la régie lui-même, comme pour une story : rien ne transite par le navigateur.
    [$code2, $j, $parti] = $marketing('POST', '/integration/franchise/films', ['shop' => (string) $bq['id'], 'cle' => $ref,
        'titre' => $v['titre'], 'phrase' => $v['phrase'], 'duree' => $v['duree'], 'largeur' => $v['largeur'], 'hauteur' => $v['hauteur'],
        'video' => $regie], 120);
    if ($code2 !== 200 || !is_array($j) || empty($j['ok'])) {
        [$st, $corps] = agpRefus($code2 === 200 ? 500 : $code2, $j, $parti, true);
        // Un refus net libère la réservation ; une issue incertaine la garde (le Marketing reconnaît la clé).
        if ($st !== 504) { Db::exec('UPDATE panel_aia_film SET story_ref = NULL, story_le = NULL WHERE id = ? AND shop_id = ? AND story_ref = ?', [$fid, $sid, $ref]); }
        http_response_code($st);
        return $corps;
    }
    $envoi = ['ref' => $ref, 'statut' => mb_substr((string) ($j['statut'] ?? 'À valider'), 0, 40), 'publication' => mb_substr((string) ($j['id'] ?? ''), 0, 40),
        'quand' => mb_substr((string) ($j['quand'] ?? ''), 0, 40), 'deja' => !empty($j['deja'])];
    Db::exec('UPDATE panel_aia_film SET story_ref = ?, story_le = NOW() WHERE id = ? AND shop_id = ?', [json_encode($envoi, JSON_UNESCAPED_UNICODE), $fid, $sid]);
    if (function_exists('journalAdd')) { journalAdd('Dashboard', 'Assistant', null, 'Magasin ' . $sid . ' : film n° ' . $fid . ' envoyé au réseau en story (' . $envoi['statut'] . ')'); }
    return ['ok' => true] + $envoi;
}
