<?php
declare(strict_types=1);

/**
 * Les posts Facebook de Troop, l'assistant vocal du PDG (cockpit, `trooper/` de consultant_BO).
 *
 * 29/11/2026, Sam : « tu dois pouvoir me créer des posts Facebook, me montrer ce que ça donne, et quand je te demande
 * de les poster, tu me les postes ». Entre portails, au jeton de service d'erp_cles (en-tête X-Service-Token, comme
 * /integration/formulaires) :
 *
 *   GET  /integration/pages               les Pages Facebook : la marque et les boutiques (id, nom, Page connue ou non)
 *   POST /integration/posts               un BROUILLON (rien ne part) : texte, image (adresse https, ou le visuel
 *                                         composé par Troop en PNG data:), lien, Pages ;
 *                                         rend le post et son aperçu, Page par Page (le message tel qu'il sera publié)
 *   GET  /integration/posts/{id}          où il en est (statut, Pages publiées, échecs)
 *   POST /integration/posts/{id}/publier  le publie maintenant (le « Publier maintenant » de l'écran Posts)
 *   POST /integration/posts/{id}/programmer  le PROGRAMME à une date et une heure (« Programmé » du calendrier : la file
 *                                         le publie à l'heure dite) ; {date: AAAA-MM-JJ, heure: HH:MM}, dans le futur
 *
 * 03/12/2026, Sam (« ça doit être le Trooper », devant l'annonce de la fermeture de Halle faite à la main) : Troop programme
 * aussi, et il connaît la langue de chaque Page (`langues` : Halle en néerlandais) pour écrire le bon texte. C'est le
 * calendrier du siège : les règles de l'espace franchisé (délai, quota, validation) ne s'y appliquent pas, comme à l'écran.
 *
 * Seulement les posts créés ici (identifiant « troop-… »), seulement Facebook. Ils vivent dans la même table et le
 * même calendrier que les autres (modifiables, supprimables à l'écran) ; la page de marque garde son repost
 * automatique vers les boutiques. Troop ne publie qu'après la confirmation du PDG sur son écran.
 *
 * 04/12/2026 : le socle Trooper vit sur son propre serveur, et le jeton de service des portails ne sort pas de celui du
 * cockpit. Ces routes acceptent donc aussi le jeton réservé à Trooper (en-tête X-Trooper-Jeton, égal à
 * `erp_cles.trooper_jeton_service`, socJetonTrooperValide). Présenté, il décide seul : faux, c'est 401, sans repli sur
 * le jeton de service. Il ne vaut ici que pour ces routes ; les autres écritures du module lui restent fermées.
 */

const SOC_TROOP_PREFIXE = 'troop-';

function socTroopRoute(string $method, string $path): ?array
{
    if (!str_starts_with($path, '/integration/pages') && !str_starts_with($path, '/integration/posts')) { return null; }
    socInstall();
    if ((string) ($_SERVER['HTTP_X_TROOPER_JETON'] ?? '') !== '') {
        if (!socJetonTrooperValide()) { throw new HttpError(401, 'jeton de Trooper'); }
    } else {
        sfJetonServiceExige();
    }
    if ($method === 'GET' && $path === '/integration/pages') { return [200, ['pages' => socTroopPages()]]; }
    if ($method === 'POST' && $path === '/integration/posts') { return [201, socTroopCreer(body())]; }
    if ($method === 'GET' && preg_match('#^/integration/posts/(troop-[\w.\-]{1,58})$#', $path, $m)) { return [200, socTroopEtat(socTroopPost($m[1]))]; }
    if ($method === 'POST' && preg_match('#^/integration/posts/(troop-[\w.\-]{1,58})/publier$#', $path, $m)) { return [200, socTroopPublier($m[1])]; }
    if ($method === 'POST' && preg_match('#^/integration/posts/(troop-[\w.\-]{1,58})/programmer$#', $path, $m)) { return [200, socTroopProgrammer($m[1], body())]; }
    throw new HttpError(404, 'route inconnue');
}

/** Les Pages où Troop peut publier : la marque, puis les boutiques du réseau (les magasins tests exclus). */
function socTroopPages(): array
{
    $out = [];
    $b = socBrand();
    $langues = static fn (array $x): array => array_values(array_map('strval', (array) (($x['langs'] ?? null) ?: ['fr'])));
    $out[] = ['id' => 'marque', 'nom' => (string) $b['name'], 'marque' => true, 'facebook' => (string) ($b['ids']['page_id'] ?? '') !== '', 'langues' => $langues($b)];
    foreach (socReseau() as $s) {
        $out[] = ['id' => (string) $s['id'], 'nom' => (string) $s['name'], 'marque' => false, 'facebook' => (string) ($s['ids']['page_id'] ?? '') !== '',
            'langues' => $langues($s)];
    }
    return $out;
}

/** Une Page par son id ('marque' ou une boutique du réseau), avec ses ids Meta ; null si inconnue. */
function socTroopShop(string $id): ?array
{
    if ($id === 'marque') { return socBrand(); }
    foreach (socReseau() as $s) { if ((string) $s['id'] === $id) { return $s; } }
    return null;
}

function socTroopPost(string $id): array
{
    $p = socItem('posts', $id);
    if ($p === null) { throw new HttpError(404, 'post introuvable'); }
    return $p;
}

/** Le brouillon : rien ne part, le PDG voit l'aperçu sur l'écran de Troop. */
function socTroopCreer(array $b): array
{
    $texte = trim((string) ($b['texte'] ?? ''));
    $texteNl = trim((string) ($b['texteNl'] ?? ''));
    if ($texte === '' && $texteNl === '') { throw new HttpError(422, 'texte obligatoire'); }
    if (mb_strlen($texte) > 5000 || mb_strlen($texteNl) > 5000) { throw new HttpError(422, 'texte trop long (5 000 caractères au plus)'); }
    // L'image : une adresse https, ou le visuel que Troop a composé au design system et rendu en PNG (data:, 12 Mo au
    // plus ; écrit sous uploads/ par socExtractMedia, comme un visuel du studio).
    $image = trim((string) ($b['image'] ?? ''));
    $visuel = str_starts_with($image, 'data:');
    if ($visuel && (strlen($image) > 16_000_000 || !preg_match('#^data:image/(png|jpeg);base64,[A-Za-z0-9+/=]{200,}$#', $image))) { throw new HttpError(422, 'image : un PNG ou un JPEG en base64 (12 Mo au plus)'); }
    if ($image !== '' && !$visuel && !preg_match('#^https://[^\s]{4,490}$#', $image)) { throw new HttpError(422, 'image : une adresse https, ou un visuel data:image/png'); }
    $lien = trim((string) ($b['lien'] ?? ''));
    if ($lien !== '' && !preg_match('#^https?://[^\s]{4,490}$#', $lien)) { throw new HttpError(422, 'lien : une adresse http(s) attendue'); }
    $ids = array_values(array_unique(array_map('strval', (array) ($b['pages'] ?? ['marque'])))) ?: ['marque'];
    $shops = []; $ch = []; $marque = false;
    foreach ($ids as $id) {
        $s = socTroopShop($id);
        if ($s === null) { throw new HttpError(422, "Page inconnue : $id (GET /integration/pages)"); }
        if ((string) ($s['ids']['page_id'] ?? '') === '') { throw new HttpError(422, "pas de Page Facebook reliée pour « {$s['name']} »"); }
        if ($id === 'marque') { $marque = true; } else { $shops[] = $id; }
        $ch[$id] = ['fb' => true, 'ig' => false];
    }
    $id = SOC_TROOP_PREFIXE . date('Ymd-His') . '-' . bin2hex(random_bytes(3));
    $titre = trim((string) ($b['titre'] ?? '')) ?: mb_substr((string) preg_replace('/\s+/u', ' ', $texte !== '' ? $texte : $texteNl), 0, 60);
    $post = ['id' => $id, 'type' => 'Libre', 'title' => mb_substr($titre, 0, 200), 'status' => 'Brouillon',
        'date' => date('Y-m-d'), 'time' => date('H:i'), 'text' => $texte, 'textNl' => $texteNl, 'link' => $lien,
        'shops' => $shops, 'marque' => $marque, 'ch' => $ch, 'fb' => true, 'ig' => false,
        'img' => $image !== '' ? $image : null, 'media' => $image !== '' ? [['src' => $image, 'kind' => 'img', 'name' => $visuel ? 'Visuel composé par Troop' : basename((string) parse_url($image, PHP_URL_PATH))]] : [],
        'auteur' => 'Troop'];
    $r = socStateSave(['changes' => ['posts' => ['upsert' => [$post]]],
        'activity' => [['who' => 'Troop', 'what' => 'Brouillon de post', 'detail' => $titre]]]);
    if ($r['errors']) { throw new HttpError(422, (string) $r['errors'][0]['error']); }
    return socTroopEtat(socTroopPost($id));
}

/** Le post, et ce qu'il donne Page par Page : le message tel que Facebook le recevra, l'image. */
function socTroopEtat(array $p): array
{
    $pages = [];
    foreach (array_merge(!empty($p['marque']) ? ['marque'] : [], array_map('strval', (array) ($p['shops'] ?? []))) as $id) {
        $s = socTroopShop($id);
        if ($s === null) { continue; }
        $pages[] = ['id' => $id, 'nom' => (string) $s['name'], 'langues' => array_values((array) (($s['langs'] ?? null) ?: ['fr'])), 'message' => socMessage($p, $s, 'fb')];
    }
    [$imgs] = socMedias($p);
    $publiees = array_map(static fn ($r) => (string) $r['shop_id'], Db::rows("SELECT shop_id FROM mar_sa_publication WHERE content_id = ? AND statut = 'publie'", [(string) $p['id']]));
    return ['post' => ['id' => (string) $p['id'], 'titre' => (string) ($p['title'] ?? ''), 'statut' => (string) ($p['status'] ?? ''),
        'publieLe' => $p['publishedAt'] ?? null,
        'programmeLe' => ($p['status'] ?? '') === 'Programmé' ? trim((string) ($p['date'] ?? '') . ' ' . (string) ($p['time'] ?? '')) : null, 'erreur' => $p['error'] ?? null, 'echecs' => $p['partial']['ko'] ?? []],
        'apercu' => ['pages' => $pages, 'images' => array_map('socPublicUrl', $imgs)], 'publiees' => $publiees];
}

/** Publier maintenant : seulement un brouillon de Troop ; le serveur publie dans la requête, Meta dit le résultat. */
function socTroopPublier(string $id): array
{
    $p = socTroopPost($id);
    $s = (string) ($p['status'] ?? '');
    if (in_array($s, ['Publié', 'Échec'], true)) { return socTroopEtat($p); }   // déjà fait : on le redit, on ne republie pas
    if ($s !== 'Brouillon') { throw new HttpError(409, "le post n'est plus un brouillon ($s) : il se gère dans le calendrier Social"); }
    $p['status'] = 'Publié';
    $r = socStateSave(['changes' => ['posts' => ['upsert' => [$p]]],
        'activity' => [['who' => 'Troop', 'what' => 'Post publié (confirmé par le PDG)', 'detail' => (string) ($p['title'] ?? $id)]]]);
    $etat = socTroopEtat(socTroopPost($id));
    if ($r['errors']) { $etat['post']['erreur'] = (string) $r['errors'][0]['error']; }
    return $etat;
}

/**
 * Programmer : seulement un brouillon de Troop (ou un post de Troop déjà programmé, pour changer l'heure), à une date et une
 * heure à venir (5 minutes au moins, 90 jours au plus). Le passage en « Programmé » le met dans la file (socPostHook →
 * socQueue) : il part à l'heure dite, comme un post programmé à l'écran.
 */
function socTroopProgrammer(string $id, array $b): array
{
    $p = socTroopPost($id);
    $s = (string) ($p['status'] ?? '');
    if (!in_array($s, ['Brouillon', 'Programmé'], true)) { throw new HttpError(409, "le post n'est plus un brouillon ($s) : il se gère dans le calendrier Social"); }
    $date = trim((string) ($b['date'] ?? ''));
    $heure = trim((string) ($b['heure'] ?? ''));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $heure)) { throw new HttpError(422, 'date (AAAA-MM-JJ) et heure (HH:MM) attendues'); }
    $t = strtotime("$date $heure");
    if ($t === false || date('Y-m-d H:i', $t) !== "$date $heure") { throw new HttpError(422, "date inconnue : $date $heure"); }
    if ($t < time() + 300) { throw new HttpError(422, 'l’heure doit être à venir (5 minutes au moins)'); }
    if ($t > time() + 90 * 86400) { throw new HttpError(422, '90 jours à l’avance au plus'); }
    $p['status'] = 'Programmé';
    $p['date'] = $date;
    $p['time'] = $heure;
    $r = socStateSave(['changes' => ['posts' => ['upsert' => [$p]]],
        'activity' => [['who' => 'Troop', 'what' => 'Post programmé (confirmé par le PDG)', 'detail' => (string) ($p['title'] ?? $id) . " — $date $heure"]]]);
    $etat = socTroopEtat(socTroopPost($id));
    if ($r['errors']) { throw new HttpError(422, (string) $r['errors'][0]['error']); }
    return $etat;
}
