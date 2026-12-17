<?php
declare(strict_types=1);

/**
 * Trooper, le community manager du réseau, dans « Créer un post » de l'espace franchisé.
 *
 * 04/12/2026, Sam : « dans le module créer un post il faut un assistant (Trooper community manager) qui propose en
 * quelques clics le type de post, les gabarits et les informations nécessaires », puis, devant la maquette
 * (docs/maquettes/trooper-cm/) : « Trooper par défaut, sources gammes, périodes, promotions… ; tous les visuels des
 * gabarits acceptés ; affiche A4 en output possible ; les posts peuvent être différents », et « une option pour lui
 * partager des liens Instagram ou Facebook ».
 *
 * L'agent est celui de Troop (consultant_BO/trooper, poste MET-26) : mêmes modèles de visuel, même façon d'écrire. Ici,
 * il ne publie rien lui-même : le post part par `POST /franchise/posts` avec le modèle du réseau `fp-trooper`
 * (src/franchise.php), donc sous toutes les règles de l'espace (délai, horizon, jours, heures, quota, validation,
 * promotion relue dans TF Buddy, pas de lien libre). Le franchiseur ferme Trooper en fermant ce modèle.
 *
 *   GET  /franchise/trooper                les propositions de la semaine, gardées 6 h par boutique (`relire=1` : recalculées)
 *   POST /franchise/trooper/textes {id}    trois textes par langue de la Page, les textes du visuel et, pour une série,
 *                                          un texte différent par date (`n`, `dates`) ; `produits` : ceux qu'il a cochés
 *   POST /franchise/trooper/lien {url}     un lien Instagram ou Facebook partagé : lu, analysé, une proposition « à sa
 *                                          manière » (jamais son texte, jamais sa photo) ; `note` : ce qui lui plaît
 *   GET  /franchise/trooper/pub?jours=     les budgets pub qu'il propose pour le post (src/pubposts.php : 1 · sans pub, 2, 3 ;
 *                                          le budget du mois de la boutique, tenu par Troop, paie aussi ses textes)
 *   GET  /integration/liens?url=           le même lien pour Troop (jeton de service, ou jeton de Trooper)
 *
 * Les sources, lues dans les API, jamais en base : les gammes de saison de la boutique (périodes de disponibilité de
 * TF Buddy, en vente ou qui arrivent dans 14 jours ; la gamme de toute l'année écartée), les promotions du réseau
 * valables chez elle (socPromotions), les opérations du réseau qui la concernent (socOperations), sa caisse du dernier
 * mois complet (statistics/sales de TF Buddy, sans les portions) et son calendrier (posts de la semaine, quota).
 * Les faits, les prix et les dates viennent du serveur ; l'IA (SocIa) ne fait qu'écrire. Sans IA, des textes simples.
 *
 * L'écran montre SOC_TR_PLACES propositions, dont SOC_TR_PROMOS_MAX promotions au plus : le 05/12/2026, à Halle, 7 des 8
 * places allaient aux promotions et les gammes de saison n'en avaient plus (Sam, devant la maquette
 * docs/maquettes/trooper-limite-promotions/ : « code-le avec 3 promotions »).
 */

const SOC_TR_VERSION = 2;   // 2 : 3 promotions au plus (05/12/2026)
const SOC_TR_GARDE = 21600;
const SOC_TR_HORIZON = 14;
const SOC_TR_PLACES = 8;
const SOC_TR_PROMOS_MAX = 3;
const SOC_TR_LIENS_GARDE = 7 * 86400;
/** Les hôtes d'un lien partagé (Troop vérifie les mêmes avant d'appeler, trooper/src/facebook.php). */
const SOC_TR_HOTES = ['instagram.com', 'www.instagram.com', 'facebook.com', 'www.facebook.com', 'm.facebook.com', 'fb.watch', 'fb.com'];
const SOC_TR_MOIS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
const SOC_TR_MOIS_NL = ['januari', 'februari', 'maart', 'april', 'mei', 'juni', 'juli', 'augustus', 'september', 'oktober', 'november', 'december'];
const SOC_TR_JOURS = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
/** Les visuels que Trooper propose (l'écran les dessine) : ses modèles, le visuel des posts du réseau, le Studio, les collages, les gabarits du carrousel bilan, le carrousel. */
const SOC_TR_GABARITS = ['annonce-4x5', 'produit-4x5', 'reseau', 'studio', 'collage', 'carrousel',
    'bilan:couverture', 'bilan:photo-titre', 'bilan:duo-produit', 'bilan:question-chiffre', 'bilan:classement', 'bilan:grand-chiffre', 'bilan:merci',
    // les noms d'avant le 04/12/2026 au soir (propositions gardées dans la journée)
    'chiffre:grand-chiffre', 'chiffre:question-chiffre', 'chiffre:classement'];

/** Le modèle `fp-trooper` : les posts de Trooper passent par lui (ouvert par défaut, sans validation). */
function sfModeleTrooper(): array
{
    return ['id' => 'fp-trooper', 'order' => 0, 'trooper' => true, 'name' => 'Avec Trooper',
        'description' => 'Trooper, le community manager du réseau, propose le post, le visuel et les textes ; la boutique choisit.',
        'active' => true, 'type' => 'Produit', 'fb' => true, 'ig' => true, 'validation' => false, 'title' => 'Trooper', 'text' => '', 'textNl' => '',
        'product' => 'aucun', 'promo' => ['kind' => 'aucune'], 'period' => false, 'free' => 0, 'photo' => 'catalogue', 'visual' => ['style' => 'trooper']];
}

/** Le modèle de Trooper, s'il est ouvert par le franchiseur. */
function socTrModele(): ?array
{
    foreach (sfModeles(true) as $m) { if (!empty($m['trooper'])) { return $m; } }
    return null;
}

/* --- routes ------------------------------------------------------------------------------- */

/** Les routes de Trooper dans l'espace franchisé (la session de la boutique est déjà exigée par sfRoute). */
function socTrFranchiseRoute(string $method, string $path, string $shop, array $session = []): ?array
{
    if ($path !== '/franchise/trooper' && !str_starts_with($path, '/franchise/trooper/')) { return null; }
    if (socTrModele() === null) { throw new HttpError(403, 'Trooper n’est pas ouvert par le réseau dans votre espace.'); }
    if ($method === 'GET' && $path === '/franchise/trooper') { return [200, socTrPropositions($shop, !empty($_GET['relire']))]; }
    if ($method === 'POST' && $path === '/franchise/trooper/textes') { return [200, socTrTextes($shop, body())]; }
    if ($method === 'POST' && $path === '/franchise/trooper/lien') { return [200, socTrLienBoutique($shop, body())]; }
    if ($method === 'GET' && $path === '/franchise/trooper/pub') { return [200, socPpOptions($shop, $session, $_GET['jours'] ?? null)]; }
    throw new HttpError(404, 'route inconnue');
}

/** GET /integration/liens?url= : pour Troop, au jeton de service des portails ou au jeton de Trooper (comme src/troop.php). */
function socTrIntegrationRoute(string $method, string $path): ?array
{
    if ($path !== '/integration/liens') { return null; }
    socInstall();
    if ((string) ($_SERVER['HTTP_X_TROOPER_JETON'] ?? '') !== '') {
        if (!socJetonTrooperValide()) { throw new HttpError(401, 'jeton de Trooper'); }
    } else {
        sfJetonServiceExige();
    }
    if ($method !== 'GET') { throw new HttpError(404, 'route inconnue'); }
    $l = socTrLienLire((string) ($_GET['url'] ?? ''));
    $a = socTrLienAnalyser($l, '');
    return [200, ['lien' => $l, 'analyse' => $a['analyse'], 'erreur' => $a['erreur']]];
}

/* --- les propositions ---------------------------------------------------------------------- */

/** Les propositions de la semaine pour une boutique, gardées 6 h (et pas au-delà du jour). */
function socTrPropositions(string $shop, bool $forcer = false): array
{
    $s = socShop($shop);
    if ($s === null) { throw new HttpError(404, 'boutique inconnue'); }
    $cle = 'trooper_propositions_' . preg_replace('/\W/', '', $shop);
    $auj = date('Y-m-d');
    $c = socSetting($cle);
    if (!$forcer && is_array($c) && ($c['v'] ?? 0) === SOC_TR_VERSION && ($c['jour'] ?? '') === $auj && ($c['le'] ?? 0) > time() - SOC_TR_GARDE && is_array($c['data'] ?? null)) {
        return $c['data'];
    }
    $cat = sfCatalogueBrut($shop);
    $props = []; $sources = [];
    $lire = static function (string $nom, callable $f) use (&$props, &$sources): void {
        try {
            [$p, $src] = $f();
            $props = array_merge($props, $p);
            $sources[] = $src;
        } catch (Throwable $e) {
            $sources[] = ['nom' => $nom, 'detail' => 'illisible pour l’instant', 'lu' => false];
        }
    };
    $lire('Vos gammes en vente', static fn () => socTrGammes($shop, $cat, $auj));
    $lire('Promotions du réseau', static fn () => socTrPromotionsBoutique($shop, $cat, $auj, (string) $s['name']));
    $lire('Opérations du réseau', static fn () => socTrOperations($shop, $cat, $auj));
    $lire('Votre caisse', static fn () => socTrCaisse($shop, $cat, $auj));
    $r = sfRegles();
    $sources[] = ['nom' => 'Votre calendrier', 'lu' => true,
        'detail' => sfQuotaUtilise($shop, $auj) . ' post(s) sur ' . $r['quotaSemaine'] . ' cette semaine'];
    $props = array_map(static function (array $p): array { unset($p['score']); return $p; }, socTrChoisir($props));
    $data = ['le' => date('Y-m-d H:i'), 'propositions' => $props, 'sources' => $sources, 'ia' => SocIa::configured()];
    socSettingPut($cle, ['v' => SOC_TR_VERSION, 'le' => time(), 'jour' => $auj, 'data' => $data], false);
    return $data;
}

/**
 * Les propositions montrées : les `$places` meilleures, dont `$promos` promotions au plus. Une place qu'aucune autre idée ne
 * prend revient aux promotions suivantes : l'écran n'en montre jamais moins. À score égal, celle qui finit le plus tôt
 * d'abord (une promotion sans fin en dernier), puis le numéro.
 */
function socTrChoisir(array $props, int $places = SOC_TR_PLACES, int $promos = SOC_TR_PROMOS_MAX): array
{
    $ordre = static fn (array $a, array $b): int => ($b['score'] <=> $a['score'])
        ?: ((($a['au'] ?? null) ?: '9999-12-31') <=> (($b['au'] ?? null) ?: '9999-12-31'))
        ?: strnatcmp((string) $a['id'], (string) $b['id']);
    usort($props, $ordre);
    $garde = []; $enAttente = []; $n = 0;
    foreach ($props as $p) {
        if (($p['type'] ?? '') === 'promotion') {
            if ($n >= $promos) { $enAttente[] = $p; continue; }
            $n++;
        }
        $garde[] = $p;
    }
    $choix = array_slice(array_merge(array_slice($garde, 0, $places), $enAttente), 0, $places);
    usort($choix, $ordre);
    return $choix;
}

/** Un produit du catalogue de la boutique, tel que l'écran de Trooper le montre. */
function socTrProduit(array $p): array
{
    return ['id' => (string) $p['id'], 'apiId' => isset($p['apiId']) ? (int) $p['apiId'] : null, 'nom' => (string) $p['name'],
        'nomNl' => (string) (($p['nameNl'] ?? '') ?: $p['name']), 'prix' => (string) ($p['price'] ?? ''), 'photo' => ($p['photo'] ?? null) ?: null,
        'img' => (string) ($p['img'] ?? ''), 'gamme' => (string) ($p['gamme'] ?? '')];
}

/** Les produits d'abord avec leur photo du webshop, puis avec leur prix. */
function socTrTrier(array $ps): array
{
    usort($ps, static fn ($a, $b) => [empty($a['photo']), ($a['price'] ?? '') === '', (string) $a['name']] <=> [empty($b['photo']), ($b['price'] ?? '') === '', (string) $b['name']]);
    return $ps;
}

function socTrJours(string $de, string $a): int { return (int) round((strtotime($a . ' 12:00') - strtotime($de . ' 12:00')) / 86400); }

/** Le nom d'une gamme sans ses émojis de tête (« 🎉 Gamme Saint-Valentin » → « Gamme Saint-Valentin »). */
function socTrNomGamme(string $n): string { return trim((string) preg_replace('/^[^\p{L}\p{N}]+/u', '', $n)); }

/**
 * La fenêtre d'une période de disponibilité de TF Buddy qui touche les 14 jours qui viennent : [du, au], ou null.
 * Récurrente : ses jours de l'année (from_md, to_md : 1018 → 115 passe le Nouvel An). Une période active sur le webshop
 * seulement ; plus de 150 jours (la gamme de toute l'année, celle des glaces) ou nommée « test » : écartée.
 */
function socTrFenetre(array $per, string $auj): ?array
{
    if (empty($per['is_active']) || (array_key_exists('webshop_active', $per) && empty($per['webshop_active']))) { return null; }
    if (preg_match('/^\W*test\W*$/iu', (string) ($per['name'] ?? ''))) { return null; }
    $limite = date('Y-m-d', strtotime($auj . ' +' . SOC_TR_HORIZON . ' days'));
    $cands = [];
    if (!empty($per['is_recurring'])) {
        $f = (int) ($per['from_md'] ?? 0); $t = (int) ($per['to_md'] ?? 0);
        if ($f < 101 || $t < 101) { return null; }
        $y = (int) substr($auj, 0, 4);
        foreach ([$y - 1, $y] as $a) {
            $cands[] = [sprintf('%04d-%02d-%02d', $a, intdiv($f, 100), $f % 100), sprintf('%04d-%02d-%02d', $t >= $f ? $a : $a + 1, intdiv($t, 100), $t % 100)];
        }
    } else {
        $du = socJour($per['start_date'] ?? null); $au = socJour($per['end_date'] ?? null);
        if ($du !== null && $au !== null) { $cands[] = [$du, $au]; }
    }
    foreach ($cands as [$du, $au]) {
        $n = socTrJours($du, $au);
        if ($n < 0 || $n > 150) { continue; }
        if ($au >= $auj && $du <= $limite) { return [$du, $au]; }
    }
    return null;
}

/** Les gammes de saison de la boutique : une proposition par période qui a des produits dans son catalogue. */
function socTrGammes(string $shop, array $cat, string $auj, int $max = 6): array
{
    $parId = [];
    foreach ($cat as $p) { if (!empty($p['apiId'])) { $parId[(int) $p['apiId']] = $p; } }
    $periodes = []; $produits = [];
    foreach (Tfb::liste(Tfb::get('/shops/' . rawurlencode($shop) . '/products/available?include=availability_periods')) as $x) {
        $pid = (int) ($x['id'] ?? 0);
        if (!isset($parId[$pid])) { continue; }
        foreach ((array) ($x['availability_periods'] ?? []) as $per) {
            if (!is_array($per) || empty($per['id'])) { continue; }
            $f = socTrFenetre($per, $auj);
            if ($f === null) { continue; }
            $id = (int) $per['id'];
            $periodes[$id] ??= ['id' => $id, 'nom' => socTrNomGamme((string) ($per['name'] ?? '')), 'description' => trim((string) ($per['description'] ?? '')), 'du' => $f[0], 'au' => $f[1]];
            $produits[$id][$pid] = $parId[$pid];
        }
    }
    $out = [];
    foreach ($periodes as $id => $per) {
        $ps = socTrTrier(array_values($produits[$id]));
        $n = count($ps);
        $fin = socTrJours($auj, $per['au']); $depuis = socTrJours($per['du'], $auj);
        if ($per['du'] > $auj) { $score = 78 - socTrJours($auj, $per['du']); $quand = 'arrive le ' . sfDate($per['du']); }
        elseif ($fin <= 10) { $score = 100 - $fin; $quand = $fin === 0 ? 'dernier jour en vente aujourd’hui' : 'plus que ' . ($fin + 1) . ' jours : en vente jusqu’au ' . sfDate($per['au']); }
        elseif ($depuis <= 14) { $score = 72; $quand = 'en vente depuis le ' . sfDate($per['du']) . ', jusqu’au ' . sfDate($per['au']); }
        else { $score = 55 - min(15, intdiv($fin, 7)); $quand = 'en vente jusqu’au ' . sfDate($per['au']); }
        $p0 = $ps[0];
        $prix = (string) ($p0['price'] ?? '') !== '' ? ' à ' . $p0['price'] . ' €' : '';
        $out[] = ['id' => 'g-' . $id, 'type' => 'gamme', 'titre' => $per['nom'], 'source' => 'Gammes de TF Buddy',
            'pourquoi' => 'Gamme « ' . $per['nom'] . ' » : ' . $quand . '. ' . $n . ' produit' . ($n > 1 ? 's' : '') . ' chez vous, dont ' . $p0['name'] . $prix . '.',
            'description' => mb_substr($per['description'], 0, 300), 'du' => $per['du'], 'au' => $per['au'],
            'produits' => array_map('socTrProduit', array_slice($ps, 0, $max)), 'gabarits' => ['produit-4x5', 'reseau', 'annonce-4x5'], 'postType' => 'Produit', 'score' => $score];
    }
    $noms = array_column($periodes, 'nom');
    return [$out, ['nom' => 'Vos gammes en vente', 'lu' => true, 'detail' => $noms ? implode(', ', array_slice($noms, 0, 4)) : 'aucune gamme de saison en ce moment']];
}

/** Les promotions du réseau valables dans la boutique, aujourd'hui ou dans les 14 jours, sur un produit de son catalogue. */
function socTrPromotionsBoutique(string $shop, array $cat, string $auj, string $nomBoutique): array
{
    $limite = date('Y-m-d', strtotime($auj . ' +' . SOC_TR_HORIZON . ' days'));
    $prix = array_values(array_filter($cat, static fn ($p) => (float) str_replace(',', '.', (string) ($p['price'] ?? '')) > 0));
    $out = []; $vues = []; $muettes = 0;
    foreach (socPromotions() as $x) {
        if (empty($x['tous']) && !in_array($shop, array_map('strval', (array) ($x['shops'] ?? [])), true)) { continue; }
        $du = socJour($x['du'] ?? null); $au = socJour($x['au'] ?? null);
        if (($au !== null && $au < $auj) || ($du !== null && $du > $limite)) { continue; }
        $ps = array_values(array_filter($prix, static fn ($p) => !in_array((int) ($p['apiId'] ?? 0), (array) ($x['exclus'] ?? []), true)
            && (in_array((int) ($p['apiId'] ?? 0), (array) $x['produits'], true)
            || (!empty($p['categoryId']) && in_array((int) $p['categoryId'], (array) $x['categories'], true)))));
        if (!$ps) { continue; }
        // Une seule des promotions identiques ; une promotion sans offre lisible (rien que son nom) ne fait pas un post.
        if (isset($vues[$k = socPromoCle($x)])) { continue; }
        $vues[$k] = true;
        if (socPromoMuette($x)) { $muettes++; continue; }
        $enCours = $du === null || $du <= $auj;
        $quand = $enCours ? ($au !== null ? 'jusqu’au ' . sfDate($au) : 'en ce moment') : 'à partir du ' . sfDate($du);
        // Une promotion qui finit dans 10 jours monte comme une gamme qui finit (socTrGammes) ; sinon 92, ou 74 à venir.
        $fin = $enCours && $au !== null ? socTrJours($auj, $au) : null;
        $out[] = ['id' => 'pr-' . (int) $x['id'], 'type' => 'promotion', 'titre' => (string) $x['nom'], 'source' => 'Promotions de TF Buddy',
            'pourquoi' => 'Promotion du réseau valable chez vous ' . $quand . ' : ' . trim((string) $x['libelle']) . '.', 'du' => $du, 'au' => $au,
            'produits' => array_map('socTrProduit', array_slice(socTrTrier($ps), 0, 6)),
            'offre' => ['genre' => 'promotion', 'id' => (int) $x['id'], 'nom' => (string) $x['nom'], 'libelle' => (string) $x['libelle'], 'court' => (string) ($x['court'] ?? ''),
                'du' => $du, 'au' => $au, 'creneaux' => (array) ($x['creneaux'] ?? []), 'mention' => sfMention($x, $nomBoutique, 'fr'), 'mentionNl' => sfMention($x, $nomBoutique, 'nl')],
            'gabarits' => ['produit-4x5', 'reseau', 'annonce-4x5'], 'postType' => 'Produit', 'score' => !$enCours ? 74 : ($fin !== null && $fin <= 10 ? 100 - $fin : 92)];
    }
    $n = count($out);
    $detail = ($n ? $n . ' valable' . ($n > 1 ? 's' : '') . ' chez vous' : 'aucune chez vous en ce moment')
        . ($muettes ? ' · ' . $muettes . ' sans remise lisible dans TF Buddy, écartée' . ($muettes > 1 ? 's' : '') : '');
    return [$out, ['nom' => 'Promotions du réseau', 'lu' => true, 'detail' => $detail]];
}

/** Les opérations du réseau qui concernent la boutique : en cours, ou qui commencent dans les 14 jours. */
function socTrOperations(string $shop, array $cat, string $auj, int $max = 6): array
{
    $limite = date('Y-m-d', strtotime($auj . ' +' . SOC_TR_HORIZON . ' days'));
    $ops = socOperations();
    if (!$ops && socOperationsErreur() !== null) { return [[], ['nom' => 'Opérations du réseau', 'lu' => false, 'detail' => 'illisibles pour l’instant']]; }
    $out = [];
    foreach ($ops as $c) {
        if (!in_array($shop, array_map('strval', (array) ($c['shops'] ?? [])), true)) { continue; }
        $st = (string) ($c['status'] ?? '');
        if ($st === 'terminée' || ($st === 'à venir' && ((string) ($c['start'] ?? '') === '' || $c['start'] > $limite))) { continue; }
        $ps = [];
        foreach ((array) ($c['products'] ?? []) as $lib) {
            $l = mb_strtolower(trim((string) $lib));
            if (mb_strlen($l) < 4) { continue; }
            foreach ($cat as $p) {
                $n = mb_strtolower((string) $p['name']);
                if (str_contains($n, $l) || (mb_strlen($n) >= 4 && str_contains($l, $n))) { $ps[(string) $p['id']] = $p; }
            }
        }
        $quand = $st === 'en cours' ? ((string) ($c['end'] ?? '') !== '' ? 'en cours jusqu’au ' . sfDate((string) $c['end']) : 'en cours') : 'qui commence le ' . sfDate((string) $c['start']);
        $desc = trim((string) ($c['description'] ?? ''));
        $out[] = ['id' => 'op-' . preg_replace('/[^\w-]/', '', (string) $c['id']), 'type' => 'operation', 'titre' => (string) $c['name'], 'source' => 'Opérations du réseau',
            'pourquoi' => 'Opération du réseau ' . $quand . ($desc !== '' ? ' : ' . $desc : '') . '.', 'description' => mb_substr($desc, 0, 300),
            'du' => ($c['start'] ?? null) ?: null, 'au' => ($c['end'] ?? null) ?: null, 'produits' => array_map('socTrProduit', array_slice(socTrTrier(array_values($ps)), 0, $max)),
            'gabarits' => ['annonce-4x5', 'reseau', 'produit-4x5'], 'postType' => 'Événement local', 'score' => $st === 'en cours' ? 85 : 70,
            'dire' => (string) ($c['say'] ?? ''), 'eviter' => (string) ($c['avoid'] ?? ''), 'enCours' => $st === 'en cours',
            // Les promotions de TF Buddy reliées à la campagne (migration 066) : {id, famille, nom, detail}.
            'promotions' => array_values(array_filter((array) ($c['promotions'] ?? []), 'is_array'))];
    }
    $n = count($out);
    return [$out, ['nom' => 'Opérations du réseau', 'lu' => true, 'detail' => $n ? $n . ' chez vous' : 'aucune chez vous en ce moment']];
}

/**
 * La caisse du dernier mois complet : les trois produits les plus vendus (pièces, sans les portions des tartes), leur
 * moyenne par jour, les passages en caisse. Une proposition « chiffre » (les gabarits chiffre du design system, §14).
 */
function socTrCaisse(string $shop, array $cat, string $auj): array
{
    if (!ctype_digit($shop)) { return [[], ['nom' => 'Votre caisse', 'lu' => false, 'detail' => 'boutique sans caisse']]; }
    $du = date('Y-m-01', strtotime('first day of last month', strtotime($auj))); $au = date('Y-m-t', strtotime($du));
    $mn = (int) date('n', strtotime($du)) - 1;
    $mois = SOC_TR_MOIS[$mn] . ' ' . date('Y', strtotime($du)); $moisNl = SOC_TR_MOIS_NL[$mn] . ' ' . date('Y', strtotime($du));
    $q = '?date_from=' . $du . '&date_to=' . $au;
    $par = [];
    foreach (Tfb::liste(Tfb::get('/shops/' . $shop . '/statistics/sales/product-category-groups' . $q)) as $l) {
        if (!is_array($l) || !empty($l['product_portion_id'])) { continue; }
        $pid = (int) ($l['product_id'] ?? 0); $qte = (float) ($l['sold_qty'] ?? 0);
        if ($pid <= 0 || $qte <= 0) { continue; }
        $par[$pid] ??= ['id' => $pid, 'nom' => trim((string) ($l['product_name'] ?? '')), 'qte' => 0.0];
        $par[$pid]['qte'] += $qte;
    }
    $src = ['nom' => 'Votre caisse', 'lu' => true, 'detail' => $mois];
    if (!$par) { return [[], ['detail' => 'aucune vente lue en ' . $mois] + $src]; }
    usort($par, static fn ($a, $b) => $b['qte'] <=> $a['qte']);
    if ($par[0]['qte'] < 20) { return [[], $src]; }
    $tickets = null;
    try { $k = Tfb::get('/shops/' . $shop . '/statistics/sales/kpis' . $q); $tickets = is_array($k) && isset($k['tickets']) ? (int) $k['tickets'] : null; }
    catch (Throwable $e) { /* sans les passages */ }
    $parApi = [];
    foreach ($cat as $p) { if (!empty($p['apiId'])) { $parApi[(int) $p['apiId']] = $p; } }
    $jours = (int) date('t', strtotime($du));
    $lignes = []; $produits = [];
    foreach (array_slice($par, 0, 3) as $x) {
        $c = $parApi[$x['id']] ?? null;
        $v = (int) round($x['qte']);
        $lignes[] = ['nom' => $c ? (string) $c['name'] : $x['nom'], 'nomNl' => $c ? (string) (($c['nameNl'] ?? '') ?: $c['name']) : $x['nom'], 'valeur' => $v,
            'parJour' => (int) round($v / $jours), 'produit' => $c ? (string) $c['id'] : null, 'photo' => $c ? (($c['photo'] ?? null) ?: null) : null];
        if ($c) { $produits[] = socTrProduit($c); }
    }
    $l0 = $lignes[0];
    $fmt = static fn (int $n): string => number_format($n, 0, ',', ' ');
    $p = ['id' => 'ch-' . substr($du, 0, 7), 'type' => 'chiffre', 'titre' => $fmt($l0['valeur']) . ' × ' . $l0['nom'] . ' en ' . $mois, 'source' => 'Votre caisse (TF Buddy)',
        'pourquoi' => 'Votre caisse de ' . $mois . ' : ' . $l0['nom'] . ' en tête avec ' . $fmt($l0['valeur']) . ' pièces, ' . $l0['parJour'] . ' par jour en moyenne'
            . ($tickets ? ', et ' . $fmt($tickets) . ' passages en caisse' : '') . '.',
        'du' => $du, 'au' => $au, 'produits' => $produits,
        'chiffre' => ['mois' => $mois, 'moisNl' => $moisNl, 'jours' => $jours, 'tickets' => $tickets, 'lignes' => $lignes],
        'gabarits' => ['bilan:grand-chiffre', 'bilan:question-chiffre', 'bilan:classement', 'carrousel', 'reseau'], 'postType' => 'Produit', 'score' => 60];
    return [[$p], $src];
}

/* --- une proposition retrouvée -------------------------------------------------------------- */

/** Une phrase du franchisé : une ligne, bornée, sans lien ni compte (le post ne porte jamais de lien libre). */
function socTrPhrase(mixed $v, int $max = 300): string
{
    $t = trim((string) preg_replace('/\s+/u', ' ', (string) $v));
    if (preg_match('#https?://|www\.|@\w#iu', $t)) { throw new HttpError(422, 'Pas de lien ni de compte (@) dans la phrase : partagez le lien dans le champ prévu.'); }
    return mb_substr($t, 0, $max);
}

/**
 * La proposition `id` : une de la semaine, un lien partagé (l-…), ou « autre chose » (autre-produit, autre-annonce,
 * autre-photo) bâtie sur ce que l'écran envoie. `produits` (ids du catalogue) remplace ses produits par ceux cochés.
 */
function socTrPropositionTrouver(string $shop, string $id, array $b): array
{
    $cat = sfCatalogueBrut($shop);
    $choisis = [];
    foreach (array_slice(array_map('strval', (array) ($b['produits'] ?? [])), 0, 6) as $pid) {
        foreach ($cat as $p) { if ((string) $p['id'] === $pid) { $choisis[] = socTrProduit($p); break; } }
    }
    $phrase = socTrPhrase($b['phrase'] ?? '');
    if (preg_match('/^autre-(produit|annonce|photo)$/', $id, $m)) {
        if ($m[1] === 'produit' && !$choisis) { throw new HttpError(422, 'Choisissez un produit de votre catalogue.'); }
        if ($m[1] === 'annonce' && $phrase === '') { throw new HttpError(422, 'Dites en une phrase ce que vous annoncez.'); }
        return ['id' => $id, 'type' => $id, 'titre' => $m[1] === 'produit' ? $choisis[0]['nom'] : ($phrase !== '' ? mb_substr($phrase, 0, 60) : 'Votre photo'),
            'pourquoi' => '', 'source' => 'Votre demande', 'du' => null, 'au' => null, 'produits' => $choisis, 'phrase' => $phrase,
            'gabarits' => $m[1] === 'annonce' ? ['annonce-4x5', 'reseau'] : ['produit-4x5', 'reseau', 'annonce-4x5'], 'postType' => $m[1] === 'annonce' ? 'Événement local' : 'Produit'];
    }
    $p = null;
    if (str_starts_with($id, 'l-')) {
        foreach (socTrLiensGardes($shop) as $x) { if ($x['id'] === $id) { $p = $x; break; } }
        if ($p === null) { throw new HttpError(404, 'Ce lien n’est plus en mémoire : partagez-le à nouveau.'); }
    } else {
        foreach (socTrPropositions($shop)['propositions'] as $x) { if ($x['id'] === $id) { $p = $x; break; } }
        if ($p === null) { throw new HttpError(404, 'Cette proposition n’est plus d’actualité : rechargez les propositions de Trooper.'); }
    }
    if ($choisis) { $p['produits'] = $choisis; }
    if ($phrase !== '') { $p['phrase'] = $phrase; }
    return $p;
}

/* --- les textes ------------------------------------------------------------------------------ */

/** Les langues du visuel : celle de la Page d'abord ; une boutique néerlandophone garde le français dessous (modèle de Troop). */
function socTrLanguesVisuel(array $langs): array
{
    $l0 = $langs[0] ?? 'fr';
    $deux = $l0 === 'nl' ? 'fr' : (in_array('nl', $langs, true) ? 'nl' : null);
    return array_values(array_filter([$l0, $deux]));
}

/** Ce que Trooper sait, pour l'IA : tout vient du serveur (aucun fait inventé). */
function socTrFaits(array $p, array $s, array $dates, string $gabarit, array $parDate = []): string
{
    $L = [];
    $L[] = 'Boutique : L’Atelier By ' . $s['name'] . ($s['address'] ? ' (' . $s['address'] . ')' : '') . '. Langue(s) de sa Page : ' . implode(', ', $s['langs'] ?: ['fr']) . '.';
    if ((string) ($s['hours'] ?? '') !== '') { $L[] = 'Horaires : ' . $s['hours'] . '.'; }
    $L[] = 'Aujourd’hui : ' . SOC_TR_JOURS[(int) date('w')] . ' ' . date('d/m/Y') . '.';
    $L[] = 'Sujet (' . $p['type'] . ') : ' . $p['titre'] . '.' . ((string) ($p['pourquoi'] ?? '') !== '' ? ' ' . $p['pourquoi'] : '');
    if ((string) ($p['description'] ?? '') !== '') { $L[] = 'Description : ' . $p['description']; }
    if (!empty($p['du']) || !empty($p['au'])) { $L[] = 'Période : ' . (!empty($p['du']) ? 'du ' . date('d/m/Y', strtotime((string) $p['du'])) . ' ' : '') . (!empty($p['au']) ? 'au ' . date('d/m/Y', strtotime((string) $p['au'])) : '') . '.'; }
    foreach ((array) ($p['produits'] ?? []) as $x) {
        $L[] = '- Produit : ' . $x['nom'] . ' (en néerlandais : ' . $x['nomNl'] . ') : ' . ($x['prix'] !== '' ? $x['prix'] . ' €' : 'prix non renseigné, ne pas écrire de prix') . '.';
    }
    if (is_array($p['offre'] ?? null)) { $L[] = 'Offre du réseau : ' . $p['offre']['libelle'] . ' (' . $p['offre']['mention'] . ' La mention est ajoutée au post automatiquement.)'; }
    if (is_array($p['chiffre'] ?? null)) {
        $c = $p['chiffre'];
        $L[] = 'Chiffres de la caisse en ' . $c['mois'] . ' (' . $c['jours'] . ' jours)' . ($c['tickets'] ? ', ' . $c['tickets'] . ' passages en caisse' : '') . ' :';
        foreach ($c['lignes'] as $i => $l) { $L[] = '  ' . ($i + 1) . '. ' . $l['nom'] . ' (' . $l['nomNl'] . ') : ' . $l['valeur'] . ' pièces, ' . $l['parJour'] . ' par jour en moyenne.'; }
    }
    if (is_array($p['lien'] ?? null)) {
        $l = $p['lien'];
        $L[] = 'Lien partagé par la boutique (' . $l['reseau'] . ', ' . $l['genre'] . ($l['auteur'] !== '' ? ', compte ' . $l['auteur'] : '') . ') : s’en inspirer, ne jamais recopier son texte, ni sa marque, ni ses prix.';
        if ($l['texte'] !== '') { $L[] = 'Son texte (à ne pas recopier) : « ' . mb_substr($l['texte'], 0, 600) . ' »'; }
        if (is_array($p['analyse'] ?? null)) { $a = $p['analyse']; $L[] = 'Analyse : sujet ' . $a['sujet'] . ' ; ton ' . $a['ton'] . ' ; mise en page ' . $a['miseEnPage'] . ' ; idée ' . $a['idee'] . '.'; }
    }
    if ((string) ($p['note'] ?? '') !== '') { $L[] = 'Ce que la boutique en dit : « ' . $p['note'] . ' »'; }
    if ((string) ($p['phrase'] ?? '') !== '') { $L[] = 'La demande de la boutique : « ' . $p['phrase'] . ' »'; }
    if ($dates) { $L[] = 'Dates de publication : ' . implode(', ', array_map(static fn ($d) => SOC_TR_JOURS[(int) date('w', strtotime($d))] . ' ' . date('d/m', strtotime($d)), $dates)) . '.'; }
    if (count($parDate) > 1) {
        $L[] = 'Un post différent à chaque date ; produit mis en avant : ' . implode(' ; ', array_map(static fn ($i, $x) => ($dates[$i] ?? null ? date('d/m', strtotime($dates[$i])) : 'post ' . ($i + 1)) . ' : ' . ($x[0]['nom'] ?? 'aucun'), array_keys($parDate), $parDate)) . '.';
    }
    if ($gabarit !== '') { $L[] = 'Visuel choisi : ' . $gabarit . '.'; }
    return implode("\n", $L);
}

/** Un texte de post écrit par l'IA, remis aux règles de l'espace : sans lien, compte ni hashtag, borné. */
function socTrNettoyer(mixed $t, int $max): string
{
    $t = (string) $t;
    $t = (string) preg_replace(['#https?://\S+#iu', '#www\.\S+#iu', '/(^|\s)[@\#][\p{L}\p{N}_.]+/u'], ['', '', '$1'], $t);
    $t = trim((string) preg_replace(["/[ \t]+/u", "/\n{3,}/u"], [' ', "\n\n"], $t));
    return mb_substr($t, 0, $max);
}

/** Les textes de Trooper pour une proposition : trois par langue de la Page, ceux du visuel, et un par date d'une série. */
function socTrTextes(string $shop, array $b): array
{
    $s = socShop($shop);
    if ($s === null) { throw new HttpError(404, 'boutique inconnue'); }
    $p = socTrPropositionTrouver($shop, (string) ($b['id'] ?? ''), $b);
    $langs = array_values(array_intersect($s['langs'] ?: ['fr'], ['fr', 'nl'])) ?: ['fr'];
    $vlangs = socTrLanguesVisuel($langs);
    $dates = array_values(array_filter(array_slice(array_map('strval', (array) ($b['dates'] ?? [])), 0, 12), static fn ($d) => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)));
    $n = max(1, min(12, (int) ($b['n'] ?? count($dates))));
    $gabarit = in_array((string) ($b['gabarit'] ?? ''), SOC_TR_GABARITS, true) ? (string) $b['gabarit'] : '';
    $parDate = $n > 1 ? socTrRotation((array) ($p['produits'] ?? []), $n) : [];
    $repli = socTrTextesRepli($p, $s, $langs, $vlangs, $n);
    if (!SocIa::configured()) { return $repli + ['ia' => false, 'motif' => 'Rédaction IA non configurée par le réseau : textes simples.']; }
    // Ses textes sont payés par le budget du mois de la boutique (Troop) : épuisé, des textes simples jusqu'au 1er.
    if (socPpEpuise($shop) === true) { return $repli + ['ia' => false, 'motif' => 'Le budget du mois de Trooper est épuisé pour votre boutique : textes simples jusqu’au 1er.']; }
    $ch = socCharte();
    $str = static fn (int $max) => ['type' => 'string', 'maxLength' => $max];
    $parLangue = static fn (array $item) => ['type' => 'object', 'additionalProperties' => false, 'required' => $langs, 'properties' => array_fill_keys($langs, $item)];
    $vis = ['type' => 'object', 'additionalProperties' => false, 'required' => ['surtitre', 'titre', 'quand', 'grand', 'phrase', 'encadre', 'fin'],
        'properties' => ['surtitre' => $str(40), 'titre' => $str(28), 'quand' => $str(40), 'grand' => $str(8), 'phrase' => $str(60), 'encadre' => $str(48), 'fin' => $str(40)]];
    $schema = ['type' => 'object', 'additionalProperties' => false, 'required' => ['variantes', 'serie', 'visuel', 'serieVisuel'], 'properties' => [
        'variantes' => $parLangue(['type' => 'array', 'items' => $str(500)]),
        'serie' => $parLangue(['type' => 'array', 'items' => $str(500)]),
        'visuel' => ['type' => 'object', 'additionalProperties' => false, 'required' => $vlangs, 'properties' => array_fill_keys($vlangs, $vis)],
        'serieVisuel' => ['type' => 'object', 'additionalProperties' => false, 'required' => $vlangs, 'properties' => array_fill_keys($vlangs, ['type' => 'array', 'items' => $vis])]]];
    $system = 'Tu es Trooper, le community manager du réseau de boulangeries-pâtisseries L’Atelier By (Belgique). Tu écris les posts Facebook et Instagram '
        . 'd’une boutique franchisée, dans la langue de sa Page (fr : français ; nl : néerlandais de Belgique, naturel, pas traduit mot à mot). '
        . 'Ton : ' . $ch['ton'] . ' ' . ($ch['vouvoiement'] ? 'Vouvoiement. ' : 'Tutoiement. ') . 'Au plus ' . (int) $ch['emojisMax'] . ' émoji(s) par texte. '
        . ($ch['motsInterdits'] ? 'Mots interdits : ' . implode(', ', $ch['motsInterdits']) . '. ' : '')
        . 'Règles : seulement les faits donnés (produits, prix, dates, chiffres) ; jamais un prix, une date, une promotion ou un horaire inventé ; '
        . 'pas de lien, pas de compte (@), pas de hashtag (le réseau les ajoute) ; nomme la ville de la boutique. '
        . 'variantes : trois textes différents par langue (environ ' . (int) $ch['longueur'] . ' caractères, 400 au plus), du plus court au plus chaleureux. '
        . 'serie : ' . ($n > 1 ? $n . ' textes par langue, un par date de publication, tous différents (angle, produit mis en avant, accroche), dans l’ordre des dates' : 'une liste vide') . '. '
        . 'visuel : les textes posés sur l’image, très courts, par langue : surtitre (accroche manuscrite), titre (1 à 3 mots, le sujet), quand (le jour ou la période), '
        . 'grand (un chiffre à afficher en très grand : une heure « 11:00 », une date « 15.01 », un prix « 19,90 € », ou vide), phrase (une ligne), encadre (l’invitation ou les dates), '
        . 'fin (un mot de la fin manuscrit). '
        . 'serieVisuel : ' . ($n > 1 ? 'pour chaque date, dans l’ordre, les textes du visuel de son post (même forme que visuel), pour le produit mis en avant ce jour-là : ' . $n . ' par langue, tous différents' : 'des listes vides') . '.';
    try {
        $j = SocIa::json($system, socTrFaits($p, $s, $dates, $gabarit, $parDate), $schema, $n > 1 ? 12000 : 6000, 'medium');
        socPpConso($shop, 'Avec Trooper · textes « ' . mb_substr((string) ($p['titre'] ?? ''), 0, 80) . ' »');
    } catch (Throwable $e) {
        return $repli + ['ia' => false, 'motif' => 'Rédaction IA indisponible (' . $e->getMessage() . ') : textes simples.'];
    }
    $out = ['proposition' => $p, 'textes' => [], 'serie' => null, 'visuel' => [], 'serieVisuel' => $repli['serieVisuel'], 'serieProduits' => $repli['serieProduits'], 'ia' => true, 'motif' => null];
    foreach ($langs as $L) {
        $v = array_values(array_filter(array_map(static fn ($t) => socTrNettoyer($t, 600), (array) ($j['variantes'][$L] ?? [])), 'strlen'));
        $out['textes'][$L] = array_slice($v ?: $repli['textes'][$L], 0, 3);
        if ($n > 1) {
            $sr = array_values(array_filter(array_map(static fn ($t) => socTrNettoyer($t, 600), (array) ($j['serie'][$L] ?? [])), 'strlen'));
            for ($i = count($sr); $i < $n; $i++) { $sr[] = $repli['serie'][$L][$i]; }
            $out['serie'][$L] = array_slice($sr, 0, $n);
        }
    }
    $poser = static function (array $v, array $r): array {
        $o = [];
        foreach ($r as $k => $def) {
            $x = socTrNettoyer($v[$k] ?? '', ['surtitre' => 40, 'titre' => 28, 'quand' => 40, 'grand' => 8, 'phrase' => 60, 'encadre' => 48, 'fin' => 40][$k]);
            $o[$k] = $x !== '' || $k === 'grand' ? $x : $def;
        }
        return $o;
    };
    foreach ($vlangs as $L) {
        $out['visuel'][$L] = $poser((array) ($j['visuel'][$L] ?? []), $repli['visuel'][$L]);
        // Une série : le visuel de chaque date (celui de l'IA, complété par le texte simple du produit de ce jour-là).
        if ($n > 1) {
            $sv = array_values((array) ($j['serieVisuel'][$L] ?? []));
            $out['serieVisuel'][$L] = array_map(static fn (int $i) => $poser((array) ($sv[$i] ?? []), $repli['serieVisuel'][$L][$i]), range(0, $n - 1));
        }
    }
    return $out;
}

/** Un texte du visuel raccourci entre deux mots (« KERSTSTRONK CHEESECAKE », pas « … & FRA »). */
function socTrCouper(string $t, int $max): string
{
    if (mb_strlen($t) <= $max) { return $t; }
    $c = rtrim((string) preg_replace('/\s+\S*$/u', '', mb_substr($t, 0, $max + 1)), " &-–,");
    return mb_substr($c !== '' ? $c : $t, 0, $max);
}

/** Les produits d'une série, un ordre par date : celui du jour d'abord (le premier, puis le suivant…). */
function socTrRotation(array $ps, int $n): array
{
    $k = count($ps);
    return array_map(static fn (int $i) => $k ? array_merge(array_slice($ps, $i % $k), array_slice($ps, 0, $i % $k)) : [], range(0, max(0, $n - 1)));
}

/** Des textes simples, sans IA : écrits depuis les faits de la proposition. Une série : un post différent par date. */
function socTrTextesRepli(array $p, array $s, array $langs, array $vlangs, int $n): array
{
    if ($n > 1) {
        $base = socTrTextesRepli($p, $s, $langs, $vlangs, 1);
        $base['serie'] = []; $base['serieVisuel'] = []; $base['serieProduits'] = [];
        $lignes = socTrRotation((array) ($p['chiffre']['lignes'] ?? []), $n);
        // Le texte : le même tour pour chaque produit, puis le suivant (3 produits : posts 1 à 3, puis 4 à 6 autrement écrits).
        $k = max(1, count((array) ($p['produits'] ?? [])), count((array) ($p['chiffre']['lignes'] ?? [])));
        foreach (socTrRotation((array) ($p['produits'] ?? []), $n) as $i => $ps) {
            $q = ['produits' => $ps] + $p;
            if (!empty($lignes[$i])) { $q['chiffre']['lignes'] = $lignes[$i]; } // un chiffre : une ligne mise en avant par date
            $r = socTrTextesRepli($q, $s, $langs, $vlangs, 1);
            foreach ($langs as $L) { $base['serie'][$L][$i] = $r['textes'][$L][intdiv($i, $k) % 3]; }
            foreach ($vlangs as $L) { $base['serieVisuel'][$L][$i] = $r['visuel'][$L]; }
            $base['serieProduits'][$i] = array_column($ps, 'id');
        }
        return $base;
    }
    $ville = (string) $s['name'];
    $ps = (array) ($p['produits'] ?? []);
    $fmtD = static fn (?string $d, string $L): string => $d ? (int) date('j', strtotime($d)) . ' ' . ($L === 'nl' ? SOC_TR_MOIS_NL : SOC_TR_MOIS)[(int) date('n', strtotime($d)) - 1] : '';
    $out = ['proposition' => $p, 'textes' => [], 'serie' => null, 'visuel' => [], 'serieVisuel' => null, 'serieProduits' => null];
    foreach (array_unique(array_merge($langs, $vlangs)) as $L) {
        $nl = $L === 'nl';
        $nom = static fn (array $x): string => $nl ? $x['nomNl'] : $x['nom'];
        $p0 = $ps[0] ?? null; $p1 = $ps[1] ?? null;
        $prix = $p0 && $p0['prix'] !== '' ? $p0['prix'] . ' €' : '';
        $chez = $nl ? 'bij L’Atelier By ' . $ville : 'chez L’Atelier By ' . $ville;
        $au = $fmtD($p['au'] ?? null, $L);
        $jusqua = $au !== '' ? ($nl ? 'tot ' . $au : 'jusqu’au ' . $au) : '';
        $vis = ['surtitre' => $nl ? 'Vers gemaakt' : 'Fait maison', 'titre' => mb_substr((string) $p['titre'], 0, 28), 'quand' => $jusqua, 'grand' => '',
            'phrase' => $p0 ? mb_substr($nom($p0), 0, 60) : '', 'encadre' => $nl ? 'In de winkel en op de webshop' : 'En boutique et sur le webshop', 'fin' => $nl ? 'Tot snel' : 'À très vite'];
        switch ($p['type']) {
            case 'chiffre':
                $c = $p['chiffre']; $l0 = $c['lignes'][0];
                $n0 = $nl ? $l0['nomNl'] : $l0['nom']; $m = $nl ? $c['moisNl'] : $c['mois'];
                $v0 = number_format((int) $l0['valeur'], 0, ',', $nl ? '.' : ' ');
                $t = $nl ? [$v0 . ' × ' . $n0 . ' in ' . $m . ' ' . $chez . '. Bedankt!', 'Gemiddeld ' . $l0['parJour'] . ' × ' . $n0 . ' per dag in ' . $m . '. Dank u wel!', 'Uw favoriet in ' . $m . ': ' . $n0 . ' (' . $v0 . ' stuks). Tot snel ' . $chez . '!']
                    : [$v0 . ' × ' . $n0 . ' en ' . $m . ' ' . $chez . '. Merci !', $l0['parJour'] . ' × ' . $n0 . ' par jour en moyenne en ' . $m . '. Merci à vous !', 'Votre préféré en ' . $m . ' : ' . $n0 . ' (' . $v0 . ' pièces). À très vite ' . $chez . ' !'];
                $vis = ['surtitre' => $nl ? 'Dank u wel' : 'Merci à vous', 'titre' => socTrCouper(mb_strtoupper($n0), 28), 'quand' => mb_strtoupper($m), 'grand' => $v0,
                    'phrase' => $nl ? 'verkocht in ' . $m : 'vendus en ' . $m, 'encadre' => ($nl ? 'Gemiddeld ' : 'En moyenne ') . $l0['parJour'] . ($nl ? ' per dag' : ' par jour'), 'fin' => $nl ? 'Tot snel' : 'À très vite'];
                break;
            case 'promotion':
                $o = $p['offre'];
                $t = $nl ? [($p0 ? $nom($p0) : $o['nom']) . ' in promotie ' . $chez . ($jusqua ? ', ' . $jusqua : '') . '.', $o['nom'] . ' ' . $chez . '. Tot snel!', 'Profiteer ervan ' . $chez . '!']
                    : [$o['libelle'] . ' ' . $chez . '.', $o['nom'] . ($p0 ? ' sur ' . $nom($p0) : '') . ' ' . $chez . ($jusqua ? ', ' . $jusqua : '') . '.', 'Profitez-en ' . $chez . ' !'];
                $vis['surtitre'] = $nl ? 'Promotie' : 'Promotion'; $vis['grand'] = mb_substr((string) $o['court'], 0, 8);
                break;
            case 'operation':
            case 'autre-annonce':
                $sujet = (string) (($p['phrase'] ?? '') ?: $p['titre']);
                $t = $nl ? [$sujet . ' ' . $chez . ($jusqua ? ', ' . $jusqua : '') . '.', 'Afspraak ' . $chez . ': ' . $sujet . '.', 'Tot snel ' . $chez . '!']
                    : [$sujet . ' ' . $chez . ($jusqua ? ', ' . $jusqua : '') . '.', 'Rendez-vous ' . $chez . ' : ' . $sujet . '.', 'À très vite ' . $chez . ' !'];
                $vis['phrase'] = mb_substr($sujet, 0, 60);
                break;
            default:
                $n0 = $p0 ? $nom($p0) : (string) $p['titre'];
                $t = $nl ? [$n0 . ($prix ? ' voor ' . $prix : '') . ' ' . $chez . ($jusqua ? ', ' . $jusqua : '') . '.',
                        $n0 . ($p1 ? ', ' . $nom($p1) : '') . '… ' . 'Te ontdekken ' . $chez . '.', 'Zin in ' . $n0 . '? Hij wacht op u ' . $chez . '.']
                    : [$n0 . ($prix ? ' à ' . $prix : '') . ' ' . $chez . ($jusqua ? ', ' . $jusqua : '') . '.',
                        $n0 . ($p1 ? ', ' . $nom($p1) : '') . '… À découvrir ' . $chez . '.', 'Envie de ' . $n0 . ' ? Il vous attend ' . $chez . '.'];
                if ($p0) { $vis['titre'] = socTrCouper(mb_strtoupper((string) preg_replace('/\s+[-–].*$/u', '', $n0)), 28); $vis['grand'] = mb_substr($prix, 0, 8); }
        }
        if (in_array($L, $langs, true)) {
            $out['textes'][$L] = array_map(static fn ($x) => socTrNettoyer($x, 600), $t);
        }
        if (in_array($L, $vlangs, true)) { $out['visuel'][$L] = array_map(static fn ($x) => (string) $x, $vis); }
    }
    return $out;
}

/* --- un lien Instagram ou Facebook partagé ---------------------------------------------------- */

/** Lecture d'une page Instagram ou Facebook (balises og:) ; `$transport` : la recette. */
final class SocTrWeb
{
    /** @var null|callable(string $url): array{0:int,1:string,2:?string} [code, corps, Location] */
    public static $transport = null;

    /** Un GET sans suivre les redirections ; 2 Mo au plus. Rend [code, corps, Location]. */
    public static function get(string $url): array
    {
        if (self::$transport) { return (self::$transport)($url); }
        $loc = null; $corps = '';
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => false, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 15, CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; AtelierByMarketing/1.0; aperçu de lien)',
            CURLOPT_HTTPHEADER => ['Accept: text/html', 'Accept-Language: fr-BE,fr;q=0.9,nl;q=0.8'],
            CURLOPT_HEADERFUNCTION => static function ($c, string $h) use (&$loc): int {
                if (stripos($h, 'location:') === 0) { $loc = trim(substr($h, 9)); }
                return strlen($h);
            },
            CURLOPT_WRITEFUNCTION => static function ($c, string $d) use (&$corps): int {
                $corps .= $d;
                return strlen($corps) > 2_000_000 ? 0 : strlen($d);
            }]);
        curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return [$code, $corps, $loc];
    }
}

/** Un lien partagé : vérifié (Instagram ou Facebook seulement), nettoyé (les traceurs retirés), son réseau et son genre. */
function socTrLienUrl(string $url): array
{
    $refus = 'Ce lien n’est pas un lien Instagram ou Facebook (instagram.com, facebook.com, fb.watch).';
    $url = trim($url);
    if ($url === '' || mb_strlen($url) > 600 || preg_match('/\s/u', $url)) { throw new HttpError(422, $refus); }
    if (!preg_match('#^https?://#i', $url)) { $url = 'https://' . ltrim($url, '/'); }
    $u = parse_url($url);
    if (!is_array($u) || empty($u['host']) || isset($u['user']) || isset($u['pass']) || isset($u['port'])) { throw new HttpError(422, $refus); }
    $h = strtolower((string) $u['host']);
    if (!in_array($h, SOC_TR_HOTES, true)) { throw new HttpError(422, $refus); }
    $reseau = str_contains($h, 'instagram') ? 'instagram' : 'facebook';
    $chemin = (string) ($u['path'] ?? '/');
    if ($chemin === '') { $chemin = '/'; }
    $query = [];
    if ($reseau === 'facebook') {
        parse_str((string) ($u['query'] ?? ''), $q);
        $query = array_intersect_key($q, array_flip(['story_fbid', 'id', 'v', 'fbid', 'set']));
    }
    $genre = $reseau === 'instagram'
        ? (preg_match('#^/(?:[\w.]+/)?p/#', $chemin) ? 'post' : (preg_match('#^/(?:[\w.]+/)?(reel|reels|tv)/#', $chemin) ? 'reel' : (preg_match('#^/[\w.]+/?$#', $chemin) && $chemin !== '/' ? 'page' : 'autre')))
        : match (true) {
            $h === 'fb.watch', (bool) preg_match('#/(reel|reels|videos|watch)\b|/share/[rv]/#', $chemin) => 'reel',
            (bool) preg_match('#/(posts|photo|photos|permalink\.php|story\.php|photo\.php)\b|/share/p/|/share/[\w]+/?$#', $chemin) => 'post',
            (bool) preg_match('#^/[\w.\-]+/?$#', $chemin) && $chemin !== '/' => 'page',
            default => 'autre',
        };
    return ['url' => 'https://' . $h . $chemin . ($query ? '?' . http_build_query($query) : ''), 'hote' => $h, 'reseau' => $reseau, 'genre' => $genre];
}

/** Le texte lisible d'un extrait HTML (oEmbed) : sans balises ni formules d'intégration. */
function socTrTexteHtml(string $html): string
{
    $t = html_entity_decode(strip_tags((string) preg_replace('#<(br|/p|/div)\b[^>]*>#i', "\n", $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $t = (string) preg_replace('/(A post shared by|Une publication partagée par|View this post on Instagram|Voir cette publication sur Instagram|Bekijk dit bericht op Instagram)[^\n]*/iu', '', $t);
    $t = trim((string) preg_replace(["/[ \t]+/u", "/\n{2,}/u"], [' ', "\n"], $t));
    return mb_substr($t, 0, 1500);
}

/** Une adresse d'image https, sinon null. */
function socTrHttps(mixed $u): ?string
{
    $u = trim((string) $u);
    return preg_match('#^https://[^\s"<>]+$#i', $u) && strlen($u) <= 2000 ? $u : null;
}

/** Les balises og: d'une page Instagram ou Facebook (au plus trois redirections, toutes vers ces mêmes hôtes). */
function socTrOg(string $url): array
{
    for ($i = 0; $i < 4; $i++) {
        [$code, $corps, $loc] = SocTrWeb::get($url);
        if ($code >= 300 && $code < 400 && $loc) {
            $suite = str_starts_with($loc, '/') ? 'https://' . parse_url($url, PHP_URL_HOST) . $loc : $loc;
            $h = strtolower((string) parse_url($suite, PHP_URL_HOST));
            if (!str_starts_with($suite, 'https://') || !in_array($h, SOC_TR_HOTES, true)) { return []; }
            $url = $suite;
            continue;
        }
        if ($code !== 200) { return []; }
        $og = [];
        if (preg_match_all('#<meta\b[^>]*>#i', $corps, $mm)) {
            foreach ($mm[0] as $tag) {
                $attr = [];
                if (preg_match_all('#(\w[\w:-]*)\s*=\s*("([^"]*)"|\'([^\']*)\')#', $tag, $aa, PREG_SET_ORDER)) {
                    foreach ($aa as $a) { $attr[strtolower($a[1])] = $a[3] !== '' ? $a[3] : ($a[4] ?? ''); }
                }
                $k = strtolower((string) ($attr['property'] ?? $attr['name'] ?? ''));
                if (in_array($k, ['og:title', 'og:description', 'og:image', 'description'], true) && !isset($og[$k])) {
                    $og[$k] = html_entity_decode((string) ($attr['content'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                }
            }
        }
        return $og;
    }
    return [];
}

/**
 * Un lien partagé, lu : l'oEmbed de Meta (jeton de l'application), sinon les balises og: de la page (ce que Facebook lit
 * pour un aperçu). Rend {url, reseau, genre, auteur, texte, image, titre, lu}. Rien de lisible : 502.
 */
function socTrLienLire(string $url): array
{
    $u = socTrLienUrl($url);
    $l = ['url' => $u['url'], 'reseau' => $u['reseau'], 'genre' => $u['genre'], 'auteur' => '', 'texte' => '', 'image' => null, 'titre' => '', 'lu' => 'rien'];
    $cfg = Meta::config();
    if ((string) ($cfg['appId'] ?? '') !== '' && (string) ($cfg['appSecret'] ?? '') !== '' && $u['genre'] !== 'autre') {
        $point = $u['reseau'] === 'instagram' ? 'instagram_oembed' : match ($u['genre']) { 'reel' => 'oembed_video', 'page' => 'oembed_page', default => 'oembed_post' };
        try {
            $o = Meta::call('GET', $point, ['url' => $u['url'], 'omitscript' => true, 'maxwidth' => 658], $cfg['appId'] . '|' . $cfg['appSecret']);
            $l['auteur'] = mb_substr(trim((string) ($o['author_name'] ?? '')), 0, 120);
            $l['titre'] = mb_substr(trim((string) ($o['title'] ?? '')), 0, 200);
            $l['image'] = socTrHttps($o['thumbnail_url'] ?? null);
            $l['texte'] = socTrTexteHtml((string) ($o['html'] ?? ''));
            if ($l['auteur'] !== '' || $l['texte'] !== '' || $l['image'] !== null) { $l['lu'] = 'oembed'; }
        } catch (Throwable $e) { /* les balises og: */ }
    }
    if ($l['texte'] === '' || $l['image'] === null) {
        $og = [];
        try { $og = socTrOg($u['url']); } catch (Throwable $e) { /* illisible */ }
        $titre = trim((string) ($og['og:title'] ?? ''));
        $desc = trim((string) (($og['og:description'] ?? '') ?: ($og['description'] ?? '')));
        $texte = $desc;
        // Instagram : « 12 likes, 1 comments - compte on December 3, 2026: "le texte" ».
        if (preg_match('/:\s*["“](.+)["”]\s*\.?\s*$/su', $desc, $m) || preg_match('/:\s*["“](.+)["”]\s*\.?\s*$/su', $titre, $m)) { $texte = trim($m[1]); }
        if ($l['auteur'] === '' && preg_match('/^(.+?)\s+(on|sur|op)\s+(Instagram|Facebook)/iu', $titre, $m)) { $l['auteur'] = mb_substr(trim($m[1]), 0, 120); }
        $avant = $l;
        if ($l['texte'] === '' && $texte !== '') { $l['texte'] = mb_substr($texte, 0, 1500); }
        if ($l['titre'] === '' && $titre !== '') { $l['titre'] = mb_substr($titre, 0, 200); }
        if ($l['image'] === null) { $l['image'] = socTrHttps($og['og:image'] ?? null); }
        if ($l['lu'] === 'rien' && $l !== $avant) { $l['lu'] = 'og'; }
    }
    if ($l['lu'] === 'rien') {
        throw new HttpError(502, 'Ce lien ne se lit pas (compte privé, ou ' . ($u['reseau'] === 'instagram' ? 'Instagram' : 'Facebook') . ' demande de se connecter) : dites en une phrase ce qui vous plaît dans ce post.');
    }
    return $l;
}

/** L'analyse d'un lien par l'IA : {sujet, ton, miseEnPage, idee}, ou null et pourquoi. */
function socTrLienAnalyser(array $l, string $note): array
{
    if ($l['texte'] === '' && $l['titre'] === '' && $note === '') { return ['analyse' => null, 'erreur' => 'Rien à analyser : le lien ne montre pas son texte.']; }
    if (!SocIa::configured()) { return ['analyse' => null, 'erreur' => 'Rédaction IA non configurée par le réseau : le lien est lu, pas analysé.']; }
    $system = 'Tu es Trooper, le community manager du réseau de boulangeries-pâtisseries L’Atelier By (Belgique). Une boutique te partage un post '
        . 'Instagram ou Facebook d’un autre compte pour s’en inspirer. En français et en peu de mots : sujet (de quoi il parle), ton, miseEnPage '
        . '(photo, texte posé, carrousel, vidéo…, d’après ce qui est dit), idee (ce qu’une boutique L’Atelier By peut en reprendre, à sa manière, '
        . 'avec ses produits et ses photos). Ne recopie jamais son texte ; ne reprends ni sa photo, ni sa marque, ni ses prix.';
    $user = 'Réseau : ' . $l['reseau'] . ' (' . $l['genre'] . ')' . ($l['auteur'] !== '' ? "\nCompte : " . $l['auteur'] : '')
        . ($l['titre'] !== '' ? "\nTitre : " . $l['titre'] : '') . ($l['texte'] !== '' ? "\nTexte : « " . mb_substr($l['texte'], 0, 1200) . ' »' : '')
        . ($l['image'] !== null ? "\nUne image accompagne le post (non transmise)." : '') . ($note !== '' ? "\nCe que la boutique en dit : « " . $note . ' »' : '');
    $s = static fn (int $m) => ['type' => 'string', 'maxLength' => $m];
    $schema = ['type' => 'object', 'additionalProperties' => false, 'required' => ['sujet', 'ton', 'miseEnPage', 'idee'],
        'properties' => ['sujet' => $s(80), 'ton' => $s(60), 'miseEnPage' => $s(120), 'idee' => $s(240)]];
    try {
        $j = SocIa::json($system, $user, $schema, 2000, 'low');
    } catch (Throwable $e) {
        return ['analyse' => null, 'erreur' => 'Analyse indisponible : ' . $e->getMessage()];
    }
    $a = [];
    foreach (['sujet' => 80, 'ton' => 60, 'miseEnPage' => 120, 'idee' => 240] as $k => $m) { $a[$k] = mb_substr(trim((string) ($j[$k] ?? '')), 0, $m); }
    return ['analyse' => $a, 'erreur' => null];
}

/** Les liens partagés par la boutique ces 7 derniers jours (leurs propositions), du plus récent au plus ancien. */
function socTrLiensGardes(string $shop): array
{
    $c = socSetting('trooper_liens_' . preg_replace('/\W/', '', $shop));
    return array_values(array_filter(is_array($c['items'] ?? null) ? $c['items'] : [], static fn ($x) => is_array($x) && ($x['le'] ?? 0) > time() - SOC_TR_LIENS_GARDE));
}

/** POST /franchise/trooper/lien {url, note?} : le lien lu, analysé, et la proposition « à sa manière ». */
function socTrLienBoutique(string $shop, array $b): array
{
    $note = socTrPhrase($b['note'] ?? '', 300);
    // Pas d'Instagram dans l'espace boutique (17/12/2026, maquette docs/maquettes/magasin-sans-instagram) : un lien Facebook.
    if (socTrLienUrl((string) ($b['url'] ?? ''))['reseau'] === 'instagram') { throw new HttpError(422, 'Partagez un lien Facebook : Instagram est retiré de l’espace boutique.'); }
    try {
        $l = socTrLienLire((string) ($b['url'] ?? ''));
    } catch (HttpError $e) {
        // Illisible (compte privé…) : ce que la boutique en dit suffit à Trooper.
        if ($e->status !== 502 || $note === '') { throw $e; }
        $u = socTrLienUrl((string) ($b['url'] ?? ''));
        $l = ['url' => $u['url'], 'reseau' => $u['reseau'], 'genre' => $u['genre'], 'auteur' => '', 'texte' => '', 'image' => null, 'titre' => '', 'lu' => 'rien'];
    }
    $a = socTrLienAnalyser($l, $note);
    if ($a['analyse'] !== null) { socPpConso($shop, 'Avec Trooper · lien analysé'); }
    $cat = sfCatalogueBrut($shop);
    $cite = mb_strtolower($l['texte'] . ' ' . $note . ' ' . ($a['analyse']['sujet'] ?? '') . ' ' . ($a['analyse']['idee'] ?? ''));
    $ps = [];
    foreach ($cat as $p) {
        $n = mb_strtolower((string) preg_replace('/\s+[-–].*$/u', '', (string) $p['name']));
        if (mb_strlen($n) >= 5 && str_contains($cite, $n)) { $ps[] = $p; }
    }
    $reseau = $l['reseau'] === 'instagram' ? 'Instagram' : 'Facebook';
    $p = ['id' => 'l-' . substr(sha1($l['url'] . '|' . $note), 0, 12), 'type' => 'lien',
        'titre' => $a['analyse'] ? mb_substr(ucfirst($a['analyse']['sujet']), 0, 80) : 'Inspiré d’un post ' . ($l['auteur'] !== '' ? 'de ' . $l['auteur'] : $reseau),
        'pourquoi' => $a['analyse'] ? $a['analyse']['idee'] : 'Vous avez partagé ce post : Trooper en reprend l’idée, jamais le texte ni la photo.',
        'source' => 'Lien ' . $reseau . ' partagé', 'du' => null, 'au' => null, 'lien' => $l, 'analyse' => $a['analyse'], 'note' => $note,
        'produits' => array_map('socTrProduit', array_slice(socTrTrier($ps), 0, 6)), 'gabarits' => ['annonce-4x5', 'produit-4x5', 'reseau'], 'postType' => 'Produit', 'le' => time()];
    $garde = array_values(array_filter(socTrLiensGardes($shop), static fn ($x) => $x['id'] !== $p['id']));
    socSettingPut('trooper_liens_' . preg_replace('/\W/', '', $shop), ['items' => array_slice(array_merge([$p], $garde), 0, 8)], false);
    unset($p['le']);
    return ['lien' => $l, 'analyse' => $a['analyse'], 'erreur' => $a['erreur'], 'proposition' => $p];
}
