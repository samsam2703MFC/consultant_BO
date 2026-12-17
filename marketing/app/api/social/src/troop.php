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
 *
 * 04/12/2026, Sam (« l'agent community manager de Trooper peut-il créer des posts avec les modèles de “Créer un post” ? »,
 * puis le choix : « faire dessiner les styles des modèles par le serveur, en SVG » et « ajouter un champ modele à
 * POST /integration/posts ») : Troop publie aussi avec les MODÈLES de l'espace franchisé, comme un franchisé.
 *
 *   GET  /integration/modeles             les modèles ouverts, et ce que chacun demande (produit, remise, période, phrase…)
 *   GET  /integration/catalogue?page=&q=  les produits d'une boutique (id, nom, prix), pour le champ produit
 *   POST /integration/posts {modele, …}   un BROUILLON depuis un modèle : texte et titre du modèle, visuel dessiné par le
 *                                         serveur (src/visuel.php) au style figé du modèle, un visuel par boutique quand
 *                                         le prix ou la langue changent ; avec essai: true, rien n'est créé (aperçu seul)
 *
 * Les règles du MODÈLE s'appliquent (modèle ouvert, Facebook ouvert, produit du catalogue de chaque boutique, remise
 * bornée, offre de la liste, prix promotionnel sous le prix, période et sa durée, phrase et sa longueur, photo exigée,
 * lien du modèle ou du webshop seulement). Celles du CALENDRIER de l'espace franchisé (délai, quota, jours, heures,
 * validation par le réseau) ne s'appliquent pas : c'est le calendrier du siège, et le PDG confirme chaque publication.
 */

const SOC_TROOP_PREFIXE = 'troop-';

function socTroopRoute(string $method, string $path): ?array
{
    if (!preg_match('#^/integration/(pages|posts|modeles|catalogue)(/|$)#', $path)) { return null; }
    socInstall();
    if ((string) ($_SERVER['HTTP_X_TROOPER_JETON'] ?? '') !== '') {
        if (!socJetonTrooperValide()) { throw new HttpError(401, 'jeton de Trooper'); }
    } else {
        sfJetonServiceExige();
    }
    if ($method === 'GET' && $path === '/integration/pages') { return [200, ['pages' => socTroopPages()]]; }
    if ($method === 'GET' && $path === '/integration/modeles') { return [200, ['modeles' => socTroopModeles()]]; }
    if ($method === 'GET' && $path === '/integration/catalogue') { return [200, socTroopCatalogue((string) ($_GET['page'] ?? ''), (string) ($_GET['q'] ?? ''))]; }
    if ($method === 'POST' && $path === '/integration/posts') {
        $b = body();
        if (trim((string) ($b['modele'] ?? '')) !== '') { return socTroopDepuisModele($b); }
        return [201, socTroopCreer($b)];
    }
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
        // L'image que CETTE Page publiera (un post fait d'un modèle a un visuel par prix et par langue).
        [$ip] = socMedias($p, $id);
        $pages[] = ['id' => $id, 'nom' => (string) $s['name'], 'langues' => array_values((array) (($s['langs'] ?? null) ?: ['fr'])), 'message' => socMessage($p, $s, 'fb'),
            'image' => isset($ip[0]) ? socPublicUrl((string) $ip[0]) : null];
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
    // Un post fait d'un modèle à période (une promotion) ne paraît pas après la fin de sa promotion.
    $fin = (string) ($p['promo']['to'] ?? '');
    if ($fin !== '' && $fin < $date) { throw new HttpError(422, 'la promotion se termine le ' . sfDate($fin) . ', avant cette publication'); }
    $p['status'] = 'Programmé';
    $p['date'] = $date;
    $p['time'] = $heure;
    $r = socStateSave(['changes' => ['posts' => ['upsert' => [$p]]],
        'activity' => [['who' => 'Troop', 'what' => 'Post programmé (confirmé par le PDG)', 'detail' => (string) ($p['title'] ?? $id) . " — $date $heure"]]]);
    $etat = socTroopEtat(socTroopPost($id));
    if ($r['errors']) { throw new HttpError(422, (string) $r['errors'][0]['error']); }
    return $etat;
}

/* --- les modèles de « Créer un post » (04/12/2026) ------------------------------------------------------------------ */

/** Les champs qu'un modèle ouvre, dans les noms de POST /integration/posts (pages toujours). */
function socTroopChampsModele(array $t): array
{
    $c = ['pages'];
    if (($t['visual']['style'] ?? '') !== 'fixe') {
        if (($t['product'] ?? 'aucun') === 'choix') { $c[] = 'produit'; }
        $c = array_merge($c, ['remise' => ['remise'], 'offre' => ['offre'], 'prix' => ['prixPromo']][(string) ($t['promo']['kind'] ?? 'aucune')] ?? []);
        if (!empty($t['period'])) { array_push($c, 'du', 'au'); }
    }
    if ((int) ($t['free'] ?? 0) > 0) { $c[] = 'phrase'; }
    if (($t['visual']['style'] ?? '') !== 'fixe' && in_array((string) ($t['photo'] ?? 'catalogue'), ['upload', 'choix'], true)) { $c[] = 'photo'; }
    return $c;
}

/** Les modèles ouverts aux franchisés, dits pour Troop : ce que chacun demande et ce qu'il donne. */
function socTroopModeles(): array
{
    $r = sfRegles();
    $out = [];
    foreach (sfModeles(true) as $t) {
        // Le modèle de Trooper n'a pas de visuel à dessiner par le serveur : il ne se prend pas de l'extérieur ; « La gamme »
        // (fp-gamme) ne sert qu'aux posts prêts du dashboard.
        if (!empty($t['trooper']) || sfModeleDuDashboard($t)) { continue; }
        $kind = (string) ($t['promo']['kind'] ?? 'aucune');
        $fixe = ($t['visual']['style'] ?? '') === 'fixe';
        $out[] = ['id' => (string) $t['id'], 'nom' => (string) ($t['name'] ?? ''), 'description' => (string) ($t['description'] ?? ''), 'type' => (string) ($t['type'] ?? ''),
            'facebook' => !empty($t['fb']), 'style' => (string) ($t['visual']['style'] ?? 'epure'),
            'visuel' => $fixe ? 'le visuel du réseau, tel quel' : 'dessiné par le serveur au style du modèle (mention, nom du produit, prix, offre, photo)',
            'champs' => socTroopChampsModele($t),
            'produit' => !$fixe && ($t['product'] ?? 'aucun') === 'choix',
            'promotion' => $kind,
            'remise' => $kind === 'remise' ? ['min' => (int) ($t['promo']['min'] ?? 5), 'max' => min((int) ($t['promo']['max'] ?? 30), (int) $r['remiseMax'])] : null,
            'offres' => $kind === 'offre' ? array_values(array_map('strval', (array) ($t['promo']['offres'] ?? []))) : null,
            'periode' => !empty($t['period']) ? ['dureeMaxJours' => (int) $r['promoDureeMax']] : null,
            'phrase' => (int) ($t['free'] ?? 0),
            'photo' => $fixe ? 'aucune' : match ((string) ($t['photo'] ?? 'catalogue')) {
                'upload' => 'obligatoire : une photo à toi (adresse https ou image data:)',
                'choix' => 'au choix : photo (adresse https ou data:), « webshop » (photo du produit sur le webshop, par défaut) ou « illustration »',
                default => 'celle du catalogue (photo du webshop, sinon l’illustration)',
            },
            'lien' => trim((string) ($t['link'] ?? '')) !== '' ? (string) $t['link'] : null,
            'titre' => (string) ($t['title'] ?? ''), 'texte' => (string) ($t['text'] ?? ''), 'texteNl' => (string) ($t['textNl'] ?? '')];
    }
    return $out;
}

/** Les produits d'une boutique (le catalogue de « Créer un post »), filtrés par un bout de nom. */
function socTroopCatalogue(string $page, string $q): array
{
    $s = $page !== '' && $page !== 'marque' ? socTroopShop($page) : null;
    if ($s === null) { throw new HttpError(422, 'page : l’id d’une boutique (GET /integration/pages)'); }
    $q = mb_strtolower(trim($q));
    $l = [];
    foreach (sfCatalogue($page) as $p) {
        if ($q !== '' && !str_contains(mb_strtolower((string) $p['name'] . ' ' . (string) ($p['nameNl'] ?? '') . ' ' . (string) ($p['gamme'] ?? '')), $q)) { continue; }
        $l[] = ['id' => (string) $p['id'], 'nom' => (string) $p['name'], 'nomNl' => (string) ($p['nameNl'] ?? ''), 'prix' => (string) $p['price'],
            'gamme' => (string) ($p['gamme'] ?? ''), 'photoWebshop' => !empty($p['photo'])];
    }
    return ['page' => ['id' => $page, 'nom' => (string) $s['name']], 'produits' => $l];
}

/** Un produit du catalogue d'une boutique : par son id (p11 ou 11), sinon par son nom (exact, puis seul à le contenir). */
function socTroopProduit(string $shop, string $voulu): ?array
{
    $cat = sfCatalogue($shop);
    $v = trim($voulu);
    $id = preg_match('/^p?(\d+)$/i', $v, $m) ? 'p' . $m[1] : null;
    foreach ($cat as $p) { if ($id !== null && (string) $p['id'] === $id) { return $p; } }
    $bas = mb_strtolower($v);
    foreach ($cat as $p) { if (mb_strtolower((string) $p['name']) === $bas || mb_strtolower((string) ($p['nameNl'] ?? '')) === $bas) { return $p; } }
    $l = array_values(array_filter($cat, static fn ($p) => $bas !== '' && str_contains(mb_strtolower((string) $p['name']), $bas)));
    return count($l) === 1 ? $l[0] : null;
}

/** Un nombre écrit « 2,50 » ou 2.5 → float, ou null. */
function socTroopNombre(mixed $x): ?float
{
    $s = str_replace(',', '.', trim((string) $x));
    return is_numeric($s) ? (float) $s : null;
}

/**
 * Un brouillon (ou, avec essai, son seul aperçu) depuis un modèle de « Créer un post ». Toutes les erreurs sont dites
 * ensemble (422), dans les noms des champs de la route. Rend [code, corps].
 *
 * `$studio` (Trooper du siège, 17/12/2026, maquette docs/maquettes/trooper-siege-studio ; Sam : « fais le passer par le
 * studio », « pour avoir une voie unique à développer ») : le visuel n'est plus dessiné ici mais par le studio du siège,
 * dans l'écran. Avec essai, chaque Page rend ses `reglages` (ceux de `socVisReglages`) au lieu d'une image ; sans essai,
 * `$studio` donne l'image exportée de chaque magasin (data: JPEG ou PNG) et un magasin sans la sienne est refusé (jamais
 * de repli silencieux sur l'ancien rendu). Null : le rendu du serveur, comme pour Troop par /integration/posts.
 */
function socTroopDepuisModele(array $b, ?array $studio = null): array
{
    $r = sfRegles();
    $voulu = trim((string) $b['modele']);
    $tpl = null;
    foreach (sfModeles(true) as $m) {
        if (!empty($m['trooper']) || !empty($m['gamme'])) { continue; }
        if ((string) $m['id'] === $voulu || mb_strtolower((string) ($m['name'] ?? '')) === mb_strtolower($voulu)) { $tpl = $m; break; }
    }
    if ($tpl === null) { throw new HttpError(422, "modèle inconnu ou fermé : $voulu (GET /integration/modeles)"); }
    if (empty($tpl['fb'])) { throw new HttpError(422, 'ce modèle n’est pas ouvert sur Facebook'); }
    $fixe = ($tpl['visual']['style'] ?? '') === 'fixe';
    $kind = $fixe ? 'aucune' : (string) ($tpl['promo']['kind'] ?? 'aucune');
    $err = [];

    // Ce que le modèle n'ouvre pas est refusé (rien n'est ignoré en silence : le PDG verrait un post sans ce qu'il a demandé).
    $ouverts = socTroopChampsModele($tpl);
    $hors = [];
    foreach (['produit', 'remise', 'offre', 'prixPromo', 'du', 'au', 'phrase', 'photo'] as $k) {
        if (!array_key_exists($k, $b) || trim((string) (is_scalar($b[$k]) ? $b[$k] : 'x')) === '' || in_array($k, $ouverts, true)) { continue; }
        // « webshop » ou « illustration » : la photo du catalogue, que tout modèle dessiné sait prendre.
        if ($k === 'photo' && !$fixe && in_array(trim((string) $b[$k]), ['webshop', 'illustration'], true)) { continue; }
        $hors[] = $k;
    }
    if ($hors) { $err[] = 'ce modèle n’ouvre pas : ' . implode(', ', $hors) . ' (ses champs : ' . implode(', ', $ouverts) . ').'; }

    // Les Pages : des boutiques seulement (le modèle parle de {ville}, de {horaires}, du catalogue de la boutique).
    $ids = array_values(array_unique(array_map('strval', (array) ($b['pages'] ?? []))));
    $shops = [];
    if (!$ids) { $err[] = 'pages : une ou plusieurs boutiques (GET /integration/pages).'; }
    foreach ($ids as $id) {
        if ($id === 'marque') { $err[] = 'les modèles de « Créer un post » sont faits pour les Pages des boutiques ({ville}, {horaires}, leur catalogue) : pas pour la Page de la marque.'; continue; }
        $s = socTroopShop($id);
        if ($s === null) { $err[] = "Page inconnue : $id (GET /integration/pages)."; continue; }
        if ((string) ($s['ids']['page_id'] ?? '') === '') { $err[] = "pas de Page Facebook reliée pour « {$s['name']} »."; continue; }
        $shops[$id] = $s;
    }
    $format = (string) ($b['format'] ?? 'carre');
    if (!in_array($format, ['carre', 'portrait'], true)) { $err[] = 'format : carre ou portrait.'; $format = 'carre'; }

    // Le produit, dans le catalogue de CHAQUE boutique (son prix y est le sien).
    $prods = [];
    if (in_array('produit', $ouverts, true)) {
        $vp = trim((string) ($b['produit'] ?? ''));
        if ($vp === '') { $err[] = 'produit : un produit du catalogue de la boutique (GET /integration/catalogue?page=…).'; }
        elseif ($shops) {
            $premier = (string) array_key_first($shops);
            $p0 = socTroopProduit($premier, $vp);
            if ($p0 === null) { $err[] = "produit : « $vp » n’est pas (ou pas un seul) produit du catalogue de {$shops[$premier]['name']} (GET /integration/catalogue?page=$premier&q=…)."; }
            else {
                foreach ($shops as $id => $s) {
                    $p = (string) $id === $premier ? $p0 : socTroopProduit((string) $id, (string) $p0['id']);
                    if ($p === null) { $err[] = "« {$p0['name']} » n’est pas au catalogue de {$s['name']}."; } else { $prods[$id] = $p; }
                }
            }
        }
    }
    $prixDe = static fn (array $p): ?float => socTroopNombre($p['price'] ?? '');

    // La promotion du modèle.
    $promo = null;
    if ($kind === 'remise') {
        $min = (int) ($tpl['promo']['min'] ?? 5); $max = min((int) ($tpl['promo']['max'] ?? 30), (int) $r['remiseMax']);
        $v = (int) ($b['remise'] ?? 0);
        if ($v < $min || $v > $max) { $err[] = "remise : entre $min et $max %."; }
        $promo = ['kind' => 'remise', 'value' => $v, 'label' => '-' . $v . ' %'];
    } elseif ($kind === 'offre') {
        $offres = array_values(array_map('strval', (array) ($tpl['promo']['offres'] ?? [])));
        $v = trim((string) ($b['offre'] ?? ''));
        if (!in_array($v, $offres, true)) { $err[] = 'offre : une de la liste (' . implode(', ', $offres) . ').'; }
        $promo = ['kind' => 'offre', 'value' => $v, 'label' => $v];
    } elseif ($kind === 'prix') {
        $v = socTroopNombre($b['prixPromo'] ?? '');
        if ($v === null || $v <= 0) { $err[] = 'prixPromo : un prix, ex. 2,50.'; $v = 0.0; }
        foreach ($prods as $id => $p) {
            $pc = $prixDe($p);
            if ($pc === null || $v <= 0) { continue; }
            if ($v >= $pc) { $err[] = "prixPromo : il doit être sous le prix du catalogue de {$shops[$id]['name']} (" . $p['price'] . ' €).'; }
            elseif ((1 - $v / $pc) * 100 > $r['remiseMax'] + 0.01) { $err[] = "prixPromo : remise supérieure au maximum du réseau ({$r['remiseMax']} %) à {$shops[$id]['name']}."; }
        }
        $promo = ['kind' => 'prix', 'value' => number_format($v, 2, ',', ''), 'label' => number_format($v, 2, ',', '') . ' €'];
    }

    // La période.
    $du = null; $au = null;
    if (!$fixe && !empty($tpl['period'])) {
        $du = (string) ($b['du'] ?? ''); $au = (string) ($b['au'] ?? '');
        $ok = static fn (string $d): bool => preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && date('Y-m-d', (int) strtotime($d)) === $d;
        if (!$ok($du) || !$ok($au) || $au < $du) { $err[] = 'du / au : une période valide (AAAA-MM-JJ, du avant au).'; }
        elseif ((strtotime($au) - strtotime($du)) / 86400 + 1 > $r['promoDureeMax']) { $err[] = 'du / au : une promotion dure au plus ' . $r['promoDureeMax'] . ' jours.'; }
        elseif ($au < date('Y-m-d')) { $err[] = 'du / au : la promotion est déjà finie.'; }
        if ($promo) { $promo += ['from' => $du, 'to' => $au]; }
    }

    // La phrase libre.
    $libre = '';
    if ((int) ($tpl['free'] ?? 0) > 0) {
        $libre = trim((string) preg_replace('/\s+/u', ' ', (string) ($b['phrase'] ?? '')));
        if ($libre === '') { $err[] = 'phrase : ce modèle demande sa phrase.'; }
        if (mb_strlen($libre) > (int) $tpl['free']) { $err[] = 'phrase : ' . (int) $tpl['free'] . ' caractères au plus.'; }
        if (preg_match('#https?://|www\.|@\w|\#\w#iu', $libre)) { $err[] = 'phrase : pas de lien, de compte (@) ni de hashtag.'; }
    }

    // La photo : la sienne (adresse https ou data:), celle du produit sur le webshop, ou l'illustration du catalogue.
    $photo = null;
    $pv = trim((string) ($b['photo'] ?? ''));
    $mode = (string) ($tpl['photo'] ?? 'catalogue');
    $p1 = $prods ? reset($prods) : null;
    if (!$fixe) {
        $sienne = $pv !== '' && !in_array($pv, ['webshop', 'illustration'], true);
        if ($mode === 'upload' && !$sienne) { $err[] = 'photo : ce modèle demande une vraie photo (adresse https ou image data:).'; }
        // Le studio lit la photo lui-même (dans l'écran) : rien à télécharger ici.
        $lire = static fn (string $u): mixed => $studio === null ? socVisImage($u) : null;
        try {
            if ($sienne) { $photo = ['src' => $pv, 'cut' => false, 'img' => $lire($pv)]; }
            elseif ($p1 !== null && $pv !== 'illustration' && !empty($p1['photo'])) { $photo = ['src' => (string) $p1['photo'], 'cut' => false, 'img' => $lire((string) $p1['photo'])]; }
            elseif ($p1 !== null && (string) ($p1['img'] ?? '') !== '') { $photo = ['src' => (string) $p1['img'], 'cut' => true, 'img' => $lire((string) $p1['img'])]; }
            elseif ($pv === 'illustration') { $err[] = 'photo : pas d’illustration sans produit.'; }
        } catch (HttpError $e) { $err[] = $e->getMessage() . '.'; }
    }

    // Le lien : celui du modèle, ou le webshop de la boutique (sa page, celle du produit, sa catégorie). Jamais un lien libre.
    $lienTpl = trim((string) ($tpl['link'] ?? ''));
    $choix = trim((string) ($b['lien'] ?? '')) ?: ($lienTpl !== '' ? 'modele' : 'aucun');
    $lien = match ($choix) {
        'modele' => $lienTpl, 'webshop' => '{webshop}', 'aucun' => '',
        'produit' => $p1 !== null && !empty($p1['apiId']) && ($p1['webshop'] ?? true) ? '{webshop_produit}' : '{webshop}',
        'categorie' => $p1 !== null && !empty($p1['categoryId']) ? '{webshop_categorie}' : '{webshop}',
        default => null,
    };
    if ($lien === null) { $err[] = 'lien : modele, webshop, produit, categorie ou aucun (un modèle ne prend pas de lien libre).'; $lien = ''; }
    if ($choix === 'modele' && $lienTpl === '') { $err[] = 'lien : ce modèle n’a pas de lien à lui (webshop, produit, categorie ou aucun).'; }

    if ($err) { throw new HttpError(422, implode(' ', array_unique($err))); }

    // Le texte et le titre du modèle. {prix} reste une variable : chaque Page publie le prix de sa boutique (prixParBoutique).
    $vars = ['produit' => $p1['name'] ?? '', 'prix' => '{prix}', 'remise' => $kind === 'remise' ? (string) $promo['value'] : '',
        'offre' => $kind === 'offre' ? (string) $promo['value'] : '', 'prix_promo' => $kind === 'prix' ? (string) $promo['value'] : '',
        'du' => $du ? sfDate($du) : '', 'au' => $au ? sfDate($au) : '', 'libre' => $libre];
    $texte = sfRemplir((string) ($tpl['text'] ?? ''), $vars);
    $texteNl = sfRemplir((string) ($tpl['textNl'] ?? ''), array_replace($vars, ['produit' => $p1['nameNl'] ?? ($p1['name'] ?? '')]));
    $titre = sfRemplir((string) (($tpl['title'] ?? '') ?: $tpl['name']), array_replace($vars, ['prix' => (string) ($p1['price'] ?? '')]));

    // Le visuel : figé (modèle fait d'un post du réseau), sinon dessiné ici, une fois par visuel différent (prix, langue).
    $parShop = [];
    $reglages = [];
    if ($fixe) {
        $medias = [];
        foreach ((array) ($tpl['visual']['media'] ?? []) as $m) {
            $src = (string) ($m['src'] ?? '');
            if ($src !== '' && !str_starts_with($src, 'data:')) { $medias[] = ['src' => $src, 'kind' => ($m['kind'] ?? 'img') === 'video' ? 'video' : 'img', 'name' => 'Visuel du réseau « ' . $tpl['name'] . ' »']; }
        }
        if (!$medias) { throw new HttpError(422, 'le visuel de ce modèle manque : il faut prévenir le réseau'); }
        foreach (array_keys($shops) as $id) { $parShop[$id] = $medias; }
    } else {
        $rendus = [];
        foreach ($shops as $id => $s) {
            $L = (string) ((array) (($s['langs'] ?? null) ?: ['fr']))[0] === 'nl' ? 'nl' : 'fr';
            $p = $prods[$id] ?? null;
            $champs = ['product' => $p ? ['name' => $p['name'], 'nameNl' => $p['nameNl'] ?? '', 'price' => $p['price']] : null,
                'discount' => $kind === 'remise' ? $promo['value'] : null, 'offer' => $kind === 'offre' ? $promo['value'] : null,
                'promoPrice' => $kind === 'prix' ? $promo['value'] : null, 'from' => $du, 'to' => $au, 'free' => $libre];
            $v = socVisReglages($tpl, $champs, $L, $photo ? ['src' => $photo['src'], 'cut' => $photo['cut']] : null, $format);
            // Les variables de la boutique ({ville}…) dans le titre du visuel, comme dans le texte publié.
            $v['title'] = socFill((string) $v['title'], $s, null, $L);
            $nom = 'Visuel du modèle « ' . $tpl['name'] . ' »' . ($p ? ' · ' . $p['price'] . ' €' : '') . ($L === 'nl' ? ' · NL' : '');
            if ($studio !== null) {
                $reglages[$id] = $v;
                if (!empty($b['essai'])) { continue; }
                $parShop[$id] = [['src' => socTroopImageStudio($studio[$id] ?? null, (string) $s['name']), 'kind' => 'img', 'name' => $nom]];
                continue;
            }
            $cle = md5((string) json_encode($v));
            $rendus[$cle] ??= ['img' => socVisModele($v, $photo['img'] ?? null), 'nom' => $nom];
            $parShop[$id] = [['src' => $rendus[$cle]['img'], 'kind' => 'img', 'name' => $rendus[$cle]['nom']]];
        }
    }
    // L'aperçu du studio : les réglages de chaque Page, sans image (le studio de l'écran les dessine).
    if ($studio !== null && !empty($b['essai']) && !$fixe) {
        foreach (array_keys($shops) as $id) { $parShop[$id] = [['src' => '', 'kind' => 'img', 'name' => '']]; }
    }
    $premier = $parShop[array_key_first($parShop)];
    $differents = count(array_unique(array_map(static fn ($m) => (string) $m[0]['src'], $parShop))) > 1;

    $post = ['id' => SOC_TROOP_PREFIXE . date('Ymd-His') . '-' . bin2hex(random_bytes(3)), 'type' => (string) ($tpl['type'] ?? 'Produit'), 'template' => (string) $tpl['id'],
        'title' => mb_substr($titre, 0, 200), 'status' => 'Brouillon', 'date' => date('Y-m-d'), 'time' => date('H:i'),
        'text' => $texte, 'textNl' => $texteNl, 'link' => $lien,
        'shops' => array_map('strval', array_keys($shops)), 'marque' => false, 'ch' => array_fill_keys(array_keys($shops), ['fb' => true, 'ig' => false]), 'fb' => true, 'ig' => false,
        'img' => (string) $premier[0]['src'], 'media' => $premier,
        'parBoutique' => $differents ? array_map(static fn ($m) => ['img' => (string) $m[0]['src'], 'media' => $m], $parShop) : null,
        'prixParBoutique' => $prods ? array_map(static fn ($p) => socTroopNombre($p['price']), $prods) : null,
        'product' => $p1['id'] ?? null, 'promo' => $promo, 'campaign' => ((string) ($tpl['campaign'] ?? '')) ?: null,
        'fields' => ['product' => $p1['id'] ?? null, 'discount' => $kind === 'remise' ? $promo['value'] : null, 'offer' => $kind === 'offre' ? $promo['value'] : null,
            'promoPrice' => $kind === 'prix' ? $promo['value'] : null, 'from' => $du, 'to' => $au, 'free' => $libre, 'photo' => $photo['src'] ?? null],
        'auteur' => 'Troop'];
    // Les clés vides ne sont pas gardées (un post sans prix par boutique n'en porte pas la clé).
    $post = array_filter($post, static fn ($x) => $x !== null);

    if (!empty($b['essai'])) {
        // L'aperçu seul : rien n'est créé ; les visuels reviennent en image (data:) pour être regardés.
        $pages = [];
        foreach ($shops as $id => $s) {
            $pages[] = ['id' => (string) $id, 'nom' => (string) $s['name'], 'langues' => array_values((array) (($s['langs'] ?? null) ?: ['fr'])),
                'message' => socMessage($post, $s, 'fb'), 'image' => (string) $parShop[$id][0]['src']]
                + (isset($reglages[$id]) ? ['reglages' => $reglages[$id]] : []);
        }
        return [200, ['essai' => true, 'modele' => (string) $tpl['id'], 'titre' => $post['title'], 'pages' => $pages,
            'visuels' => count(array_unique(array_map(static fn ($m) => (string) $m[0]['src'], $parShop)))]];
    }

    $res = socStateSave(['changes' => ['posts' => ['upsert' => [$post]]],
        'activity' => [['who' => 'Troop', 'what' => 'Brouillon de post (modèle « ' . $tpl['name'] . ' »)', 'detail' => $post['title']]]]);
    if ($res['errors']) { throw new HttpError(422, (string) $res['errors'][0]['error']); }
    return [201, socTroopEtat(socTroopPost((string) $post['id'])) + ['modele' => (string) $tpl['id']]];
}

/** L'image d'un magasin exportée par le studio de l'écran : data: JPEG ou PNG, 4 Mo au plus. */
function socTroopImageStudio(mixed $src, string $magasin): string
{
    $src = is_string($src) ? $src : '';
    if (!preg_match('#^data:image/(jpeg|png);base64,([A-Za-z0-9+/=]+)$#', $src, $m)) { throw new HttpError(422, "le visuel de $magasin manque : il se dessine dans l’écran, réessayez."); }
    $o = base64_decode($m[2], true);
    if ($o === false || $o === '' || strlen($o) > 4 * 1024 * 1024 || socMediaType($o) !== 'image/' . $m[1]) { throw new HttpError(422, "le visuel de $magasin est illisible ou trop lourd."); }
    return $src;
}
