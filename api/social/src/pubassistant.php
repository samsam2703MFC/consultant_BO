<?php
declare(strict_types=1);

/**
 * L'assistant « Nouvelle publicité » (écran Publicités Meta, 04/12/2026) : ce que le serveur fait pour lui,
 * à côté de la création chez Meta (src/ads.php, socAdCreate) qui reste le seul chemin vers Meta.
 *
 *  - brouillon : un par personne (mar_sa_pub_brouillon), enregistré au fil de la saisie ;
 *  - liens : le webshop de chaque boutique (https://webshop.atelierby.be/?shop={n° de caisse}), un produit du
 *    webshop (socWebshopUrl), une page du site ou une adresse libre ; les paramètres UTM écrits d'après
 *    l'opération et la boutique ;
 *  - répartition du budget entre boutiques : à parts égales ou selon les ventes de la caisse sur 28 jours
 *    (API TFBuddy, la voie des ventes du module : socVentesApi) ; illisible → parts égales, et c'est dit ;
 *  - contrôles avant envoi : longueurs que Meta coupe, visuel, version néerlandaise, lien vérifié (code 200),
 *    zones qui se chevauchent, dates, budget, DSA ; chaque point dit l'étape où le corriger ;
 *  - estimation de Meta (delivery_estimate) quand Meta est connecté ;
 *  - publics enregistrés chez Meta (abonnés de la Page, visiteurs et acheteurs du webshop par le pixel) :
 *    créés une fois par compte publicitaire, mémorisés ;
 *  - traduction NL proposée par l'IA (la rédaction IA du module), à relire.
 *
 * Les publics tirés du CRM (fichier clients) ne sont pas proposés : le consentement RGPD n'est pas confirmé.
 */

/** Longueurs au-delà desquelles Meta coupe le texte dans le fil (« Voir plus » pour le texte principal). */
const SOC_PUB_LIMITES = ['message' => 125, 'headline' => 40, 'description' => 30];

/** Les publics enregistrés proposés par l'assistant : sorte → [libellé, source (page | pixel), règle]. */
const SOC_PUB_PUBLICS = [
    'abonnes' => 'Abonnés de la Page',
    'visiteurs' => 'Visiteurs du webshop (30 jours)',
    'acheteurs' => 'Ont commandé sur le webshop (30 jours)',
];

/* --- routes ----------------------------------------------------------------------------- */

function socPubRoute(string $method, string $path): ?array
{
    if ($method === 'GET' && $path === '/pub/brouillon') { return [200, ['brouillon' => socPubBrouillon()]]; }
    if ($method === 'PUT' && $path === '/pub/brouillon') { return [200, socPubBrouillonPut(body())]; }
    if ($method === 'DELETE' && $path === '/pub/brouillon') { socPubBrouillonFermer(); return [200, ['brouillon' => null]]; }
    if ($method === 'POST' && $path === '/pub/liens') { return [200, ['liens' => socPubLiens((array) (body()['spec'] ?? []))]]; }
    if ($method === 'POST' && $path === '/pub/repartition') {
        $b = body();
        return [200, socPubRepartition(array_map('strval', (array) ($b['shops'] ?? [])), (float) ($b['total'] ?? 0), (string) ($b['mode'] ?? 'egal'))];
    }
    if ($method === 'POST' && $path === '/pub/controles') { return [200, socPubControles((array) (body()['spec'] ?? []))]; }
    if ($method === 'POST' && $path === '/pub/estimation') { return [200, socPubEstimation((array) (body()['spec'] ?? []))]; }
    if ($method === 'POST' && $path === '/pub/traduire') { return [200, socPubTraduire(body())]; }
    if ($method === 'GET' && $path === '/pub/publics') { return [200, ['publics' => socPubPublicsListe()]]; }
    return null;
}

/* --- brouillon ---------------------------------------------------------------------------- */

/** Le brouillon de la personne connectée : {etape, spec, maj} ou null. */
function socPubBrouillon(): ?array
{
    $r = Db::row('SELECT etape, data, maj_le FROM mar_sa_pub_brouillon WHERE utilisateur = ?', [socPubQui()]);
    if (!$r) { return null; }
    $spec = json_decode((string) $r['data'], true);
    return is_array($spec) ? ['etape' => (int) $r['etape'], 'spec' => $spec, 'maj' => (string) $r['maj_le']] : null;
}

/** Enregistre le brouillon (toute la description de l'assistant, telle quelle). */
function socPubBrouillonPut(array $b): array
{
    $spec = $b['spec'] ?? null;
    if (!is_array($spec)) { throw new HttpError(400, 'brouillon invalide : la description de la pub manque'); }
    $json = (string) json_encode($spec, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (strlen($json) > 400000) { throw new HttpError(413, 'brouillon trop lourd (400 ko au plus) : retirez les visuels en data:'); }
    $etape = max(1, min(7, (int) ($b['etape'] ?? 1)));
    $maj = date('Y-m-d H:i:s');
    Db::exec('INSERT INTO mar_sa_pub_brouillon (utilisateur, etape, data, maj_le) VALUES (?,?,?,?)
              ON DUPLICATE KEY UPDATE etape = VALUES(etape), data = VALUES(data), maj_le = VALUES(maj_le)', [socPubQui(), $etape, $json, $maj]);
    return ['brouillon' => ['etape' => $etape, 'maj' => $maj]];
}

function socPubBrouillonFermer(): void
{
    Db::exec('DELETE FROM mar_sa_pub_brouillon WHERE utilisateur = ?', [socPubQui()]);
}

function socPubQui(): string { return mb_substr(socUser(), 0, 160); }

/* --- liens et UTM ------------------------------------------------------------------------- */

/** « Noël 2026 · Cougnous & bûches » → « noel-2026-cougnous-buches ». */
function socPubSlug(string $s): string
{
    $t = (string) @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s);
    $t = strtolower((string) preg_replace('/[^A-Za-z0-9]+/', '-', $t !== '' ? $t : $s));
    $t = trim($t, '-');
    return $t !== '' ? mb_substr($t, 0, 60) : 'sans-nom';
}

/** L'opération du Marketing à laquelle la pub est rattachée (src/operations.php), ou null. */
function socPubOperation(array $w): ?array
{
    $id = (string) ($w['campaign'] ?? '');
    if ($id === '') { return null; }
    foreach (socOperations() as $o) { if ((string) ($o['id'] ?? '') === $id) { return $o; } }
    return null;
}

/** Les paramètres de suivi d'une boutique : écrits d'après l'opération et la boutique (`utmAuto`), sinon ceux saisis. */
function socPubUrlTags(array $w, array $shop): string
{
    if (empty($w['utmAuto'])) { return (string) ($w['urlTags'] ?? ''); }
    $op = socPubOperation($w);
    $camp = $op ? socPubSlug((string) ($op['name'] ?? '')) : 'hors-operation';
    return 'utm_source=facebook&utm_medium=paid&utm_campaign=' . $camp . '&utm_content=' . socPubSlug((string) $shop['name']);
}

/**
 * Où mène le bouton, pour une boutique (`lienMode`) :
 *  - webshop : le webshop de la boutique, ?shop={n° de caisse} ;
 *  - produit : la fiche du produit dans le webshop de la boutique ;
 *  - page / libre (et l'ancien assistant) : l'adresse saisie, la même pour toutes.
 */
function socPubLien(array $w, array $shop): string
{
    $mode = (string) ($w['lienMode'] ?? '');
    if ($mode === 'webshop') { return socWebshopUrl((string) $shop['id']); }
    if ($mode === 'produit') {
        $p = (array) ($w['lienProduit'] ?? []);
        $id = (int) ($p['id'] ?? 0);
        if ($id > 0) { return socWebshopUrl((string) $shop['id'], ['apiId' => $id, 'kind' => 'produit', 'categoryId' => (int) ($p['categoryId'] ?? 0)]); }
        return socWebshopUrl((string) $shop['id']);
    }
    $u = trim((string) ($w['link'] ?? ''));
    return $u !== '' ? $u : 'https://www.latelierby.be';
}

/** Le lien et les UTM de chaque boutique ciblée, pour l'écran (aperçu, contrôles). Ordre fixe : celui de `shops`. */
function socPubLiens(array $w): array
{
    $par = []; foreach (socShops() as $s) { $par[(string) $s['id']] = $s; }
    $out = [];
    foreach (array_map('strval', (array) ($w['shops'] ?? [])) as $sid) {
        if (!isset($par[$sid])) { continue; }
        $out[] = ['shop' => $sid, 'nom' => (string) $par[$sid]['name'], 'lien' => socPubLien($w, $par[$sid]), 'urlTags' => socPubUrlTags($w, $par[$sid])];
    }
    return $out;
}

/* --- répartition du budget ---------------------------------------------------------------- */

/**
 * Le chiffre d'affaires de caisse de chaque boutique sur les 28 derniers jours (hier compris), lu dans l'API
 * TFBuddy comme les ventes des campagnes (statistics/sales/product-category-groups : somme des `sales_value`).
 * Gardé 6 heures. Rend [shop => montant | null], et les erreurs.
 *
 * @return array{0: array<string, ?float>, 1: list<string>}
 */
function socPubVentes28(array $shopIds): array
{
    $cache = socSetting('pub_ventes_28j');
    $cache = is_array($cache) && ($cache['jour'] ?? '') === date('Y-m-d') ? $cache : ['jour' => date('Y-m-d'), 'shops' => []];
    $du = date('Y-m-d', strtotime('-28 days')); $au = date('Y-m-d', strtotime('-1 day'));
    $out = []; $erreurs = []; $change = false;
    foreach ($shopIds as $sid) {
        $c = $cache['shops'][$sid] ?? null;
        if (is_array($c) && ($c['le'] ?? 0) > time() - 21600) { $out[$sid] = $c['ca']; continue; }
        if (!ctype_digit($sid)) { $out[$sid] = null; $erreurs[] = 'boutique ' . $sid . ' sans caisse'; continue; }
        try {
            $ca = 0.0;
            foreach (Tfb::liste(Tfb::get('/shops/' . $sid . '/statistics/sales/product-category-groups?date_from=' . $du . '&date_to=' . $au)) as $l) {
                $ca += (float) ($l['sales_value'] ?? 0);
            }
            $out[$sid] = round($ca, 2);
            $cache['shops'][$sid] = ['le' => time(), 'ca' => $out[$sid]];
            $change = true;
        } catch (Throwable $e) {
            $out[$sid] = null;
            $erreurs[] = 'ventes de la boutique ' . $sid . ' illisibles : ' . $e->getMessage();
        }
    }
    if ($change) { socSettingPut('pub_ventes_28j', $cache, false); }
    return [$out, $erreurs];
}

/**
 * Répartit `$total` entre les boutiques : `egal` ou `ventes` (au prorata du CA de caisse sur 28 jours). Les
 * centimes tombent juste (le reste va aux plus grosses parts). Ventes illisibles ou nulles : parts égales, et
 * `note` le dit.
 */
function socPubRepartition(array $shopIds, float $total, string $mode): array
{
    $shopIds = array_values(array_unique(array_filter($shopIds, static fn ($s) => $s !== '')));
    if (!$shopIds) { return ['mode' => 'egal', 'parts' => [], 'ca' => [], 'note' => null, 'erreurs' => []]; }
    $poids = array_fill_keys($shopIds, 1.0); $ca = []; $note = null; $erreurs = []; $retenu = 'egal';
    if ($mode === 'ventes') {
        [$ca, $erreurs] = socPubVentes28($shopIds);
        $lus = array_filter($ca, static fn ($v) => $v !== null);
        if (count($lus) === count($shopIds) && array_sum($lus) > 0) {
            $poids = array_map(static fn ($v) => (float) $v, $ca);
            $retenu = 'ventes';
        } else {
            $note = 'Ventes de la caisse illisibles' . ($lus ? ' pour une partie des boutiques' : '') . ' : budget réparti à parts égales.';
        }
    }
    $somme = array_sum($poids);
    $cents = (int) round($total * 100);
    $parts = []; $reste = $cents;
    foreach ($shopIds as $sid) { $parts[$sid] = (int) floor($cents * $poids[$sid] / $somme); $reste -= $parts[$sid]; }
    // Les centimes restants : aux plus grosses parts d'abord, à égalité dans l'ordre des boutiques.
    $ordre = $shopIds; usort($ordre, static fn ($a, $b) => $poids[$b] <=> $poids[$a]);
    for ($i = 0; $reste > 0; $i++, $reste--) { $parts[$ordre[$i % count($ordre)]]++; }
    return ['mode' => $retenu, 'parts' => array_map(static fn ($c) => round($c / 100, 2), $parts), 'ca' => $ca, 'note' => $note, 'erreurs' => $erreurs];
}

/* --- lien vérifié ------------------------------------------------------------------------- */

final class SocPubHttp
{
    /** @var null|callable(string $url): int — la recette */
    public static $transport = null;

    /** Le code HTTP d'une adresse publique (redirections suivies) ; 0 : injoignable ou refusée. */
    public static function code(string $url): int
    {
        static $memo = [];
        if (isset($memo[$url])) { return $memo[$url]; }
        if (self::$transport) { return $memo[$url] = (int) (self::$transport)($url); }
        if (!preg_match('#^https?://#i', $url) || !self::publique($url)) { return $memo[$url] = 0; }
        $code = 0;
        foreach ([true, false] as $tete) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [CURLOPT_NOBODY => $tete, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 5, CURLOPT_TIMEOUT => 8,
                CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_RETURNTRANSFER => true, CURLOPT_USERAGENT => 'LAtelierBy-Marketing/1.0 (verification de lien)',
                CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS, CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS]);
            if (!$tete) { curl_setopt($ch, CURLOPT_RANGE, '0-2047'); }
            curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            // Une page qui refuse HEAD (405, 403…) est relue en GET.
            if ($code >= 200 && $code < 400) { break; }
        }
        if ($code === 206) { $code = 200; }
        return $memo[$url] = $code;
    }

    /** L'hôte n'est pas une adresse privée ou réservée (le serveur ne va pas lire son propre réseau). */
    private static function publique(string $url): bool
    {
        $h = (string) parse_url($url, PHP_URL_HOST);
        if ($h === '') { return false; }
        $ips = @gethostbynamel($h) ?: [];
        if (!$ips) { return false; }
        foreach ($ips as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) { return false; }
        }
        return true;
    }
}

/* --- contrôles avant envoi ---------------------------------------------------------------- */

/** Distance en km entre deux positions. */
function socPubKm(array $a, array $b): float
{
    $r = 6371.0; $la1 = deg2rad((float) $a[0]); $la2 = deg2rad((float) $b[0]);
    $dla = $la2 - $la1; $dlo = deg2rad((float) $b[1] - (float) $a[1]);
    $h = sin($dla / 2) ** 2 + cos($la1) * cos($la2) * sin($dlo / 2) ** 2;
    return 2 * $r * asin(min(1.0, sqrt($h)));
}

/** La surface commune de deux disques (km²) : rayons r1, r2, centres à d km. */
function socPubChevauchement(float $r1, float $r2, float $d): float
{
    if ($d >= $r1 + $r2) { return 0.0; }
    if ($d <= abs($r1 - $r2)) { return M_PI * min($r1, $r2) ** 2; }
    $a = $r1 ** 2 * acos(($d ** 2 + $r1 ** 2 - $r2 ** 2) / (2 * $d * $r1));
    $b = $r2 ** 2 * acos(($d ** 2 + $r2 ** 2 - $r1 ** 2) / (2 * $d * $r2));
    $c = 0.5 * sqrt(max(0.0, (-$d + $r1 + $r2) * ($d + $r1 - $r2) * ($d - $r1 + $r2) * ($d + $r1 + $r2)));
    return $a + $b - $c;
}

/** Les langues d'une pub pour une boutique (comme socAdLangues) : la liste des codes. */
function socPubLanguesBoutique(array $w, array $shop): array
{
    return array_values(array_unique(array_map(static fn ($x) => (string) $x[0], socAdLangues($w, $shop))));
}

/**
 * Les contrôles avant envoi. Chaque point : {niveau: erreur | conseil | ok, etape, texte, action?}. Une erreur
 * bloque l'envoi (l'écran grise le bouton) ; un conseil se lit et ne bloque pas. Ordre : erreurs, conseils, ok.
 */
function socPubControles(array $w): array
{
    $c = [];
    $add = static function (string $niveau, int $etape, string $texte, ?string $action = null) use (&$c): void {
        $c[] = ['niveau' => $niveau, 'etape' => $etape, 'texte' => $texte, 'action' => $action];
    };
    $par = []; foreach (socShops() as $s) { $par[(string) $s['id']] = $s; }
    $shops = array_values(array_filter(array_map('strval', (array) ($w['shops'] ?? [])), static fn ($id) => isset($par[$id])));
    $reseau = ($w['account'] ?? 'boutique') === 'reseau';
    $boost = !empty($w['boost']['metaId']);
    $dark = ($w['crea'] ?? 'existing') === 'new';
    $media = (array) ($w['media'] ?? []);
    $items = array_values(array_filter((array) ($media['items'] ?? []), 'is_array'));
    $nomsDe = static fn (array $ids) => implode(', ', array_map(static fn ($id) => (string) $par[$id]['name'], $ids));

    if (!Meta::configured()) { $add('erreur', 6, 'Meta n’est pas connecté : jeton à saisir dans Paramètres → API Meta.'); }

    // Étape 1 : nom.
    if (trim((string) ($w['adName'] ?? $w['name'] ?? '')) === '') { $add('erreur', 1, 'La pub n’a pas de nom.', 'Nommer'); }

    // Étape 2 : boutiques, comptes, positions, zones.
    if (!$shops) { $add('erreur', 2, 'Aucune boutique cochée.', 'Choisir'); }
    foreach ($shops as $sid) {
        $sh = $par[$sid];
        if (!$reseau && trim((string) ($sh['ids']['ad_account_id'] ?? '')) === '') {
            $add('erreur', 2, $sh['name'] . ' n’a pas de compte publicitaire : choisissez « Une pub pour le réseau » ou renseignez-le dans Paramètres → API Meta.', 'Étape 2');
        }
        if (!is_array($sh['geo'] ?? null) && trim((string) ($sh['address'] ?? '')) === '') {
            $add('erreur', 2, 'Position de ' . $sh['name'] . ' inconnue : renseignez son adresse (Paramètres → Boutiques).', 'Étape 2');
        }
    }
    if ($reseau && trim((string) (socBrand()['ids']['ad_account_id'] ?? '')) === '') {
        $add('erreur', 2, 'Le compte publicitaire réseau n’est pas renseigné (Paramètres → API Meta).', 'Étape 2');
    }
    $chev = [];
    for ($i = 0; $i < count($shops); $i++) {
        for ($j = $i + 1; $j < count($shops); $j++) {
            $a = $par[$shops[$i]]; $b = $par[$shops[$j]];
            if (!is_array($a['geo'] ?? null) || !is_array($b['geo'] ?? null)) { continue; }
            $s = socPubChevauchement((float) ($w['radius'][$a['id']] ?? 8), (float) ($w['radius'][$b['id']] ?? 8), socPubKm($a['geo'], $b['geo']));
            if ($s >= 0.5) { $chev[] = 'de ' . $a['name'] . ' et ' . $b['name'] . ' se chevauchent (' . (int) round($s) . ' km²)'; }
        }
    }
    foreach ($chev as $t) { $add('conseil', 2, 'Les zones ' . $t . ' : les deux pubs se disputent les mêmes personnes.', 'Étape 2'); }

    // Étape 4 : visuel, textes, langue, lien.
    if (!$boost) {
        if ($dark && !$items && empty($w['post'])) { $add('erreur', 4, 'Aucun visuel choisi.', 'Choisir'); }
        if (!$dark && empty($w['post'])) { $add('erreur', 4, 'Aucune publication à sponsoriser.', 'Choisir'); }
    }
    if ($dark && !$boost) {
        $champs = ['message' => 'Le texte principal', 'headline' => 'Le titre', 'description' => 'La description'];
        $nl = array_values(array_filter($shops, static fn ($sid) => in_array('nl', socPubLanguesBoutique($w, $par[$sid]), true)));
        // Les textes NL ne se contrôlent que s'ils partent (une boutique néerlandophone ou bilingue, ou la langue choisie).
        foreach ($nl ? ['' => 'FR', 'Nl' => 'NL'] : ['' => 'FR'] as $suf => $L) {
            foreach ($champs as $k => $nom) {
                $v = (string) ($w[$k . $suf] ?? '');
                $n = mb_strlen($v); $max = SOC_PUB_LIMITES[$k];
                if ($n <= $max) { continue; }
                $qui = $nom . ($L === 'NL' ? ' néerlandais' : '') . ' fait ' . $n . ' caractères';
                if ($k === 'message') { $add('conseil', 4, $qui . ' : au-delà de ' . $max . ', Meta le coupe dans le fil (« Voir plus »).', 'Étape 4'); }
                else { $add('erreur', 4, $qui . ' : Meta ' . ($k === 'headline' ? 'le' : 'la') . ' coupe au-delà de ' . $max . '.', 'Corriger · étape 4'); }
            }
        }
        $fr = array_values(array_filter($shops, static fn ($sid) => in_array('fr', socPubLanguesBoutique($w, $par[$sid]), true)));
        if (($fr || !$shops) && trim((string) ($w['message'] ?? '')) === '') { $add('erreur', 4, 'Le texte principal (français) est vide.', 'Écrire · étape 4'); }
        if ($nl && trim((string) ($w['messageNl'] ?? '')) === '') {
            $add('erreur', 4, 'Version néerlandaise obligatoire pour ' . $nomsDe($nl) . ' : écrivez le texte NL (ou « Traduire en NL »).', 'Corriger · étape 4');
        }
        // Visuels : taille, et la story en 9:16.
        foreach ($items as $it) {
            if (($media['kind'] ?? 'image') === 'video' || ($it['kind'] ?? '') === 'video') { continue; }
            $wi = (int) ($it['w'] ?? 0); $he = (int) ($it['h'] ?? 0);
            $nom = (string) (($it['name'] ?? '') ?: basename((string) ($it['src'] ?? '')));
            if ($wi > 0 && $he > 0 && min($wi, $he) < 600) { $add('erreur', 4, 'Image « ' . $nom . ' » trop petite (' . $wi . ' × ' . $he . ') : Meta demande 600 px au moins, 1 080 conseillés.', 'Changer'); }
            elseif ($wi > 0 && $he > 0 && min($wi, $he) < 1080) { $add('conseil', 4, 'Image « ' . $nom . ' » en ' . $wi . ' × ' . $he . ' : 1 080 px conseillés pour rester nette.', 'Changer'); }
        }
        $first = $items[0] ?? null;
        $plat = array_values((array) ($w['platforms'] ?? ['facebook', 'instagram']));
        if ($first && in_array('instagram', $plat, true) && (int) ($first['w'] ?? 0) > 0 && (int) ($first['h'] ?? 0) > 0
            && ($media['kind'] ?? 'image') !== 'video' && (int) $first['h'] / (int) $first['w'] < 1.5) {
            $add('conseil', 4, 'Story : l’image ' . ((int) $first['w'] === (int) $first['h'] ? 'carrée' : 'en largeur') . ' laisse des bandes en haut et en bas. Une version 9:16 rend mieux.', 'Étape 4');
        }
    }
    if (($w['objective'] ?? '') === 'OUTCOME_LEADS' && trim((string) ($w['leadForm'] ?? '')) === '') { $add('erreur', 4, 'Aucun formulaire de leads choisi.', 'Choisir · étape 4'); }

    // Le lien : vérifié une fois par adresse distincte (sans les UTM).
    $liens = [];
    $sansLien = in_array((string) ($w['cta'] ?? ''), ['GET_DIRECTIONS', 'MESSAGE_PAGE', 'WHATSAPP_MESSAGE', 'CALL_NOW'], true) || ($w['objective'] ?? '') === 'OUTCOME_LEADS' || $boost || !$dark;
    if (!$sansLien) {
        foreach ($shops as $sid) { $liens[socPubLien($w, $par[$sid])][] = $sid; }
    }
    $okLiens = []; $codes = [];
    foreach ($liens as $u => $qui) {
        $code = SocPubHttp::code($u);
        $codes[] = $code;
        if ($code === 200) { $okLiens[] = $u; continue; }
        if ($code === 0) { $add('conseil', 4, 'Lien non vérifié (site injoignable depuis le serveur) : ' . $u, 'Étape 4'); continue; }
        $add('erreur', 4, 'Le lien de ' . $nomsDe($qui) . ' répond ' . $code . ' : ' . $u, 'Corriger · étape 4');
    }

    // Étape 5 : dates, budget, DSA.
    $start = (string) ($w['start'] ?? ''); $end = (string) ($w['end'] ?? '');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $start) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $end)) { $add('erreur', 5, 'Dates de diffusion incomplètes.', 'Étape 5'); }
    elseif ($end < $start) { $add('erreur', 5, 'La fin tombe avant le début.', 'Étape 5'); }
    elseif ($start < date('Y-m-d')) { $add('erreur', 5, 'Le début est passé : Meta refuse une date dans le passé.', 'Étape 5'); }
    $budgets = (array) ($w['budgets'] ?? []);
    $total = $budgets ? array_sum(array_map('floatval', $budgets)) : (float) ($w['amount'] ?? 0) * ($reseau ? 1 : max(1, count($shops)));
    if ($total <= 0) { $add('erreur', 5, 'Le budget est nul.', 'Étape 5'); }
    $mins = socComptesConnus();
    $jours = $start !== '' && $end !== '' && $end >= $start ? (int) round((strtotime($end) - strtotime($start)) / 86400) + 1 : 1;
    foreach ($shops as $sid) {
        $act = socActId($reseau ? (string) (socBrand()['ids']['ad_account_id'] ?? '') : (string) ($par[$sid]['ids']['ad_account_id'] ?? ''));
        $min = (float) ($mins[$act]['minDaily'] ?? 0);
        if ($min <= 0) { continue; }
        $part = $budgets ? (float) ($budgets[$sid] ?? 0) : ($reseau ? (float) ($w['amount'] ?? 0) / max(1, count($shops)) : (float) ($w['amount'] ?? 0));
        $parJour = (($w['budgetType'] ?? 'daily') === 'daily' ? $part : $part / max(1, $jours)) / max(1, count(socPubLanguesBoutique($w, $par[$sid])));
        if ($parJour + 0.004 < $min) {
            $add('erreur', 5, 'Budget de ' . $par[$sid]['name'] . ' : Meta exige au moins ' . number_format($min, 2, ',', ' ') . ' € par jour et par ensemble de pubs sur ce compte.', 'Étape 5');
        }
    }
    if (trim((string) ($w['dsaB'] ?? '')) === '' || trim((string) ($w['dsaP'] ?? '')) === '') {
        $add('erreur', 5, 'Bénéficiaire et payeur (DSA) obligatoires pour diffuser dans l’UE : réglages avancés.', 'Étape 5');
    }

    // Ce qui est vérifié et bon, en une ligne.
    $bon = [];
    if ($okLiens && count($okLiens) === count($liens)) { $bon[] = 'Lien vérifié (200)'; }
    $first = $items[0] ?? null;
    if ($dark && $first && (int) ($first['w'] ?? 0) > 0) { $bon[] = ($media['kind'] ?? 'image') === 'video' ? 'vidéo' : 'image ' . (int) $first['w'] . ' × ' . (int) $first['h']; }
    $langs = [];
    foreach ($shops as $sid) { foreach (socPubLanguesBoutique($w, $par[$sid]) as $L) { $langs[$L] = true; } }
    if ($langs) { $bon[] = 'texte en ' . implode(' et ', array_map(static fn ($L) => $L === 'nl' ? 'néerlandais' : 'français', array_keys($langs))); }
    if (trim((string) ($w['dsaB'] ?? '')) !== '') { $bon[] = 'DSA : ' . trim((string) $w['dsaB']) . ', payé par ' . ($reseau ? 'le compte réseau' : (count($shops) > 1 ? 'chaque boutique' : 'la boutique')); }
    if ($bon) { $add('ok', 0, implode(' · ', $bon)); }

    $rang = ['erreur' => 0, 'conseil' => 1, 'ok' => 2];
    usort($c, static fn ($a, $b) => $rang[$a['niveau']] <=> $rang[$b['niveau']]);
    return ['controles' => $c, 'erreurs' => count(array_filter($c, static fn ($x) => $x['niveau'] === 'erreur')),
        'conseils' => count(array_filter($c, static fn ($x) => $x['niveau'] === 'conseil')), 'liens' => $codes];
}

/* --- publics enregistrés ------------------------------------------------------------------ */

/** Les publics proposés à l'écran (la taille n'est connue de Meta qu'une fois le public créé). */
function socPubPublicsListe(): array
{
    $out = [];
    foreach (SOC_PUB_PUBLICS as $k => $l) { $out[] = ['id' => $k, 'nom' => $l, 'source' => $k === 'abonnes' ? 'page' : 'pixel']; }
    $out[] = ['id' => 'crm', 'nom' => 'Clients fidélité de la boutique (CRM)', 'source' => 'crm', 'indisponible' => 'Pas proposé tant que le consentement RGPD des clients n’est pas confirmé.'];
    return $out;
}

/**
 * L'id Meta d'un public enregistré pour un compte et une boutique, créé une fois (`customaudiences`) puis
 * mémorisé (`meta_publics`). Abonnés : les personnes qui aiment la Page ; visiteurs et acheteurs : le pixel
 * de la boutique, 30 jours.
 */
function socPubPublic(string $act, string $sorte, array $shop): string
{
    $source = $sorte === 'abonnes' ? (string) ($shop['ids']['page_id'] ?? '') : (string) ($shop['ids']['pixel_id'] ?? '');
    if ($source === '') { throw new MetaError(($sorte === 'abonnes' ? 'Page' : 'pixel') . ' de ' . $shop['name'] . ' non renseigné : public « ' . (SOC_PUB_PUBLICS[$sorte] ?? $sorte) . ' » impossible', 100); }
    $memo = (array) (socSetting('meta_publics') ?? []);
    $cle = $act . '|' . $sorte . '|' . $source;
    if (!empty($memo[$cle])) { return (string) $memo[$cle]; }
    $regle = match ($sorte) {
        'abonnes' => ['event_sources' => [['id' => $source, 'type' => 'page']], 'retention_seconds' => 31536000,
            'filter' => ['operator' => 'and', 'filters' => [['field' => 'event', 'operator' => 'eq', 'value' => 'page_liked']]]],
        'acheteurs' => ['event_sources' => [['id' => $source, 'type' => 'pixel']], 'retention_seconds' => 2592000,
            'filter' => ['operator' => 'and', 'filters' => [['field' => 'event', 'operator' => 'eq', 'value' => 'Purchase']]]],
        default => ['event_sources' => [['id' => $source, 'type' => 'pixel']], 'retention_seconds' => 2592000,
            'filter' => ['operator' => 'and', 'filters' => [['field' => 'url', 'operator' => 'i_contains', 'value' => '']]]],
    };
    $r = Meta::call('POST', $act . '/customaudiences', ['name' => (SOC_PUB_PUBLICS[$sorte] ?? $sorte) . ' · ' . $shop['name'],
        'rule' => ['inclusions' => ['operator' => 'or', 'rules' => [$regle]]], 'prefill' => true]);
    $id = (string) ($r['id'] ?? '');
    if ($id === '') { throw new MetaError('Meta n’a pas créé le public « ' . (SOC_PUB_PUBLICS[$sorte] ?? $sorte) . ' »', 100); }
    $memo[$cle] = $id;
    socSettingPut('meta_publics', $memo);
    return $id;
}

/** Ajoute au ciblage les publics inclus et exclus de l'assistant (`publics` : sorte → inclure | exclure). */
function socPubCiblagePublics(array $targeting, array $w, string $act, array $shop): array
{
    $in = []; $ex = [];
    foreach ((array) ($w['publics'] ?? []) as $sorte => $sens) {
        if (!isset(SOC_PUB_PUBLICS[(string) $sorte]) || !in_array($sens, ['inclure', 'exclure'], true)) { continue; }
        $id = socPubPublic($act, (string) $sorte, $shop);
        if ($sens === 'inclure') { $in[] = ['id' => $id]; } else { $ex[] = ['id' => $id]; }
    }
    if ($in) { $targeting['custom_audiences'] = $in; }
    if ($ex) { $targeting['excluded_custom_audiences'] = $ex; }
    return $targeting;
}

/* --- estimation de Meta ------------------------------------------------------------------- */

/**
 * Ce que Meta prévoit (`{act}/delivery_estimate`) pour chaque boutique : taille du public, et sur la courbe de
 * diffusion le point du budget journalier de la boutique (personnes touchées, résultats). Sans Meta, ou si Meta
 * refuse partout : `source = module`, l'écran garde son estimation et le dit.
 */
function socPubEstimation(array $w): array
{
    if (!Meta::configured()) { return ['source' => 'module', 'raison' => 'Meta n’est pas connecté.']; }
    $par = []; foreach (socShops() as $s) { $par[(string) $s['id']] = $s; }
    $shops = array_values(array_filter(array_map('strval', (array) ($w['shops'] ?? [])), static fn ($id) => isset($par[$id])));
    if (!$shops) { return ['source' => 'module', 'raison' => 'Aucune boutique cochée.']; }
    $reseau = ($w['account'] ?? 'boutique') === 'reseau';
    $jours = max(1, (int) round((strtotime((string) ($w['end'] ?? 'today')) - strtotime((string) ($w['start'] ?? 'today'))) / 86400) + 1);
    $budgets = (array) ($w['budgets'] ?? []);
    $interets = !empty($w['interests']) ? socInterets((array) $w['interests']) : [];
    $out = ['source' => 'meta', 'audience' => [0, 0], 'portee' => 0, 'resultats' => 0, 'jours' => $jours, 'parBoutique' => [], 'erreurs' => []];
    foreach ($shops as $sid) {
        $sh = $par[$sid];
        $act = socActId($reseau ? (string) (socBrand()['ids']['ad_account_id'] ?? '') : (string) ($sh['ids']['ad_account_id'] ?? ''));
        try {
            if ($act === '') { throw new MetaError('compte publicitaire non renseigné', 100); }
            $geo = socGeo($sh);
            if ($geo === null) { throw new MetaError('position inconnue', 100); }
            $t = socCiblage($w, $sid, $geo, $interets);
            $r = Meta::call('GET', $act . '/delivery_estimate', ['optimization_goal' => (string) (($w['goal'] ?? '') ?: 'LINK_CLICKS'), 'targeting_spec' => $t]);
            $d = (array) (($r['data'] ?? [])[0] ?? []);
            $lo = (int) ($d['estimate_mau_lower_bound'] ?? $d['estimate_dau'] ?? 0); $hi = (int) ($d['estimate_mau_upper_bound'] ?? $lo);
            $part = $budgets ? (float) ($budgets[$sid] ?? 0) : (float) ($w['amount'] ?? 0) / ($reseau ? max(1, count($shops)) : 1);
            $parJour = (($w['budgetType'] ?? 'daily') === 'daily' ? $part : $part / $jours);
            [$portee, $res] = socPubCourbe((array) ($d['daily_outcomes_curve'] ?? []), $parJour * 100);
            $out['audience'][0] += $lo; $out['audience'][1] += $hi;
            $out['portee'] += $portee * $jours; $out['resultats'] += $res * $jours;
            $out['parBoutique'][] = ['shop' => $sid, 'audience' => [$lo, $hi], 'porteeJour' => $portee, 'resultatsJour' => $res];
        } catch (MetaError $e) {
            $out['erreurs'][] = $sh['name'] . ' : ' . $e->getMessage();
        }
    }
    if (!$out['parBoutique']) { return ['source' => 'module', 'raison' => 'Meta n’a pas rendu d’estimation : ' . implode(' · ', $out['erreurs'])]; }
    $total = $budgets ? array_sum(array_map('floatval', $budgets)) : (float) ($w['amount'] ?? 0) * ($reseau ? 1 : count($shops));
    $depense = ($w['budgetType'] ?? 'daily') === 'daily' ? $total * $jours : $total;
    $out['coutParResultat'] = $out['resultats'] > 0 ? round($depense / $out['resultats'], 2) : null;
    return $out;
}

/**
 * La courbe de diffusion de Meta (points {spend en centimes, reach, actions}) lue au budget journalier : interpolée
 * entre les deux points qui l'encadrent ; au-delà du dernier point, le dernier point (Meta ne promet pas plus).
 *
 * @return array{0:int,1:int} [personnes touchées par jour, résultats par jour]
 */
function socPubCourbe(array $courbe, float $centimes): array
{
    $pts = array_values(array_filter($courbe, 'is_array'));
    usort($pts, static fn ($a, $b) => (float) ($a['spend'] ?? 0) <=> (float) ($b['spend'] ?? 0));
    if (!$pts || $centimes <= 0) { return [0, 0]; }
    $avant = ['spend' => 0, 'reach' => 0, 'actions' => 0];
    foreach ($pts as $p) {
        $s = (float) ($p['spend'] ?? 0);
        if ($s >= $centimes) {
            $s0 = (float) $avant['spend'];
            $k = $s > $s0 ? ($centimes - $s0) / ($s - $s0) : 1.0;
            $at = static fn (string $c) => (int) round((float) ($avant[$c] ?? 0) + $k * ((float) ($p[$c] ?? 0) - (float) ($avant[$c] ?? 0)));
            return [$at('reach'), $at('actions')];
        }
        $avant = $p;
    }
    return [(int) round((float) ($avant['reach'] ?? 0)), (int) round((float) ($avant['actions'] ?? 0))];
}

/* --- traduction --------------------------------------------------------------------------- */

/** Propose la version néerlandaise (Belgique) des textes de la pub, à relire ; les variables restent telles quelles. */
function socPubTraduire(array $b): array
{
    $champs = ['message' => 2200, 'headline' => 120, 'description' => 120];
    $fr = [];
    foreach ($champs as $k => $n) { $fr[$k] = trim(mb_substr((string) ($b[$k] ?? ''), 0, $n)); }
    if (implode('', $fr) === '') { throw new HttpError(400, 'aucun texte à traduire'); }
    $ch = socCharte();
    $system = implode("\n", array_filter([
        'Tu traduis en néerlandais de Belgique (Flandre, Bruxelles) les textes d’une publicité Facebook et Instagram de L’Atelier By, réseau belge de boulangeries-pâtisseries artisanales.',
        'Naturel et idiomatique, pas mot à mot ; même ton, même longueur à peu près.',
        $ch['vouvoiement'] ? 'Vouvoiement (u), jamais de tutoiement.' : 'Tutoiement (je).',
        'Les variables entre accolades ({boutique}, {ville}, {lien}…) restent exactement telles quelles. N’ajoute aucun fait.',
        'Respecte les longueurs : titre 40 caractères au plus, description 30 au plus.',
    ]));
    $user = "Textes en français (JSON) :\n" . json_encode($fr, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    $schema = ['type' => 'object', 'additionalProperties' => false, 'required' => array_keys($champs),
        'properties' => array_map(static fn () => ['type' => 'string'], $champs)];
    try {
        $j = SocIa::json($system, $user, $schema, 4000, 'low');
    } catch (SocIaError $e) {
        throw new HttpError($e->http >= 400 && $e->http < 600 ? ($e->http === 401 || $e->http === 403 ? 409 : $e->http) : 502, $e->getMessage());
    }
    $vars = static function (string $t): array { preg_match_all('/\{[a-z_]+(?::[\w:]+)?\}/u', $t, $m); $v = $m[0]; sort($v); return $v; };
    $nl = []; $remarques = [];
    foreach ($champs as $k => $n) {
        $t = trim(mb_substr((string) ($j[$k] ?? ''), 0, $n));
        if ($fr[$k] === '') { $nl[$k] = ''; continue; }
        if ($vars($t) !== $vars($fr[$k])) { $remarques[] = 'Traduction du champ « ' . $k . ' » écartée : une variable entre accolades a été changée.'; $t = ''; }
        $nl[$k] = $t;
    }
    return ['nl' => $nl, 'remarques' => $remarques, 'modele' => SocIa::modele()];
}
