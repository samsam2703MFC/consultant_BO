<?php
declare(strict_types=1);

/*
 * Développement → Biens proposés → « Annonces trouvées » (client, 11 nov. 2026 : « créer un récupérateur
 * d'annonces avec photos — chercher les annonces pertinentes et en créer des fiches » ; maquette validée,
 * « ok code la maquette avec les sites des agences »).
 *
 * Les portails (Immoweb, Zimmo, Immovlan) interdisent et bloquent la récupération automatique : la source est
 * le SITE de chaque agence déjà en fiche (crm_agences.site). Pour un site : l'accueil, son sitemap, les pages
 * de liste qui parlent de commerce ou de location, puis les pages d'annonce ; chaque page d'annonce est lue
 * (données structurées schema.org, balises Open Graph, puis le texte) : titre, adresse, CP, ville, surface,
 * loyer, parking, disponibilité, photos. On ne garde que les COMMERCES À LOUER. Rien n'est créé tout seul :
 * « Créer la fiche » fait un bien de l'agence (crm_agence_biens) avec les photos cochées, copiées en base.
 *
 * Tables : crm_annonces (une annonce, clé = l'adresse de la page) · crm_annonce_sites (dernière lecture d'un
 * site) · crm_agence_bien_photos (photos d'un bien, réduites à 1600 px). Réglage annonces_criteres.
 */

const ANN_MAX_PAGES = 14;      // pages d'annonce lues au plus par site et par passage
const ANN_BUDGET_S = 40;       // secondes au plus par site
const ANN_CRITERES_DEFAUT = ['surfMin' => 150, 'surfMax' => 200, 'loyerMax' => 4000, 'parkingMin' => 10, 'rayon' => 15];
const ANN_RE_COMMERCE = '/(commerc|surface\s+commerciale|rez[\s-]+commercial|magasin|boutique|retail|handelspand|handelsruimte|handelsgelijkvloers|handelszaak|winkel|horeca|showroom|local\s+professionnel|surface\s+de\s+vente)/iu';
const ANN_RE_LOUER = '/(à\s*louer|a\s*louer|a-louer|location|louer|loyer|te\s*huur|te-huur|huurprijs|huur\b|for\s*rent|to\s*let|\/\s*mois|par\s+mois|per\s+maand|p\.?\s*m\.?\b)/iu';
const ANN_RE_VENDRE = '/(à\s*vendre|a\s*vendre|a-vendre|te\s*koop|te-koop|for\s*sale|prix\s+de\s+vente|vraagprijs)/iu';

function ann_schema(): void
{
    if (setting('annonces_schema_v') === '1') return;
    db()->exec("CREATE TABLE IF NOT EXISTS crm_annonces (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        agence_id INT UNSIGNED NOT NULL,
        url_h CHAR(40) NOT NULL,
        url VARCHAR(700) NOT NULL,
        titre VARCHAR(190) NOT NULL DEFAULT '',
        texte TEXT NULL,
        adresse VARCHAR(255) NULL, cp VARCHAR(10) NULL, ville VARCHAR(80) NULL,
        surface INT UNSIGNED NULL, loyer INT UNSIGNED NULL, parking INT UNSIGNED NULL,
        dispo VARCHAR(80) NULL,
        photos TEXT NULL,
        statut VARCHAR(12) NOT NULL DEFAULT 'nouvelle',
        bien_id INT UNSIGNED NULL,
        vu_le DATETIME NOT NULL, maj_le DATETIME NOT NULL,
        UNIQUE KEY (url_h), KEY (agence_id), KEY (statut)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    db()->exec("CREATE TABLE IF NOT EXISTS crm_annonce_sites (
        agence_id INT UNSIGNED PRIMARY KEY,
        lu_le DATETIME NOT NULL,
        etat VARCHAR(20) NOT NULL DEFAULT '',
        pages INT UNSIGNED NOT NULL DEFAULT 0,
        trouvees INT UNSIGNED NOT NULL DEFAULT 0
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    db()->exec("CREATE TABLE IF NOT EXISTS crm_agence_bien_photos (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        bien_id INT UNSIGNED NOT NULL,
        ordre SMALLINT UNSIGNED NOT NULL DEFAULT 0,
        mime VARCHAR(20) NOT NULL DEFAULT 'image/jpeg',
        data MEDIUMBLOB NOT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY (bien_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    setting_put('annonces_schema_v', '1');
}

/** Les colonnes parking / dispo / expansion_id des biens (posées par les Retours agences, garanties ici aussi). */
function ann_colonnes_biens(): void
{
    if (setting('annonces_biens_cols') === '1') return;
    foreach (['ALTER TABLE crm_agence_biens ADD COLUMN expansion_id INT UNSIGNED NULL', 'ALTER TABLE crm_agence_biens ADD COLUMN parking VARCHAR(60) NULL',
        'ALTER TABLE crm_agence_biens ADD COLUMN dispo VARCHAR(80) NULL'] as $sql) {
        try { db()->exec($sql); } catch (Throwable $e) { /* déjà là */ }
    }
    setting_put('annonces_biens_cols', '1');
}

function ann_criteres(): array
{
    $c = json_decode((string) setting('annonces_criteres'), true);
    $out = ANN_CRITERES_DEFAUT;
    if (is_array($c)) foreach ($out as $k => $v) if (isset($c[$k]) && is_numeric($c[$k]) && (float) $c[$k] >= 0) $out[$k] = (int) $c[$k];
    return $out;
}

/* ------------------------------------------------------------- lecture du web */

/**
 * Une ressource publique (http/https, IP publique épinglée, redirections suivies à la main) — la règle de
 * agp_lire_page, avec une taille et un type au choix. [corps|null, url finale, type]
 */
function ann_http(string $url, int $max = 900_000, string $accept = 'text/html,application/xhtml+xml', int $delai = 8): array
{
    for ($i = 0; $i <= 3; $i++) {
        $u = parse_url($url);
        $sch = strtolower((string) ($u['scheme'] ?? ''));
        $host = strtolower((string) ($u['host'] ?? ''));
        if (!in_array($sch, ['http', 'https'], true) || $host === '') return [null, $url, ''];
        $port = (int) ($u['port'] ?? ($sch === 'https' ? 443 : 80));
        if (!in_array($port, [80, 443], true) && getenv('AGP_LOCAL_OK') !== '1') return [null, $url, ''];
        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);
        if (!$ips) return [null, $url, ''];
        if (getenv('AGP_LOCAL_OK') !== '1' && array_filter($ips, fn ($ip) => !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE))) return [null, $url, ''];
        $corps = ''; $trop = false;
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => false, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => $delai, CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS, CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; AtelierBy-CRM/1.0; +https://www.atelierby.be)',
            CURLOPT_ENCODING => '', CURLOPT_RESOLVE => [$host . ':' . $port . ':' . $ips[0]], CURLOPT_HEADER => false,
            CURLOPT_HTTPHEADER => ['Accept: ' . $accept, 'Accept-Language: fr-BE,fr;q=0.9,nl;q=0.8'],
            CURLOPT_WRITEFUNCTION => function ($c, $d) use (&$corps, &$trop, $max) { $corps .= $d; if (strlen($corps) > $max) { $trop = true; return 0; } return strlen($d); }]);
        curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $type = strtolower((string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE));
        $loc = (string) (curl_getinfo($ch, CURLINFO_REDIRECT_URL) ?: '');
        curl_close($ch);
        if ($code >= 300 && $code < 400 && $loc !== '') { $url = $loc; continue; }
        if ($trop && !str_starts_with($type, 'text/')) return [null, $url, $type];   // une image tronquée ne vaut rien
        return [$code >= 200 && $code < 300 && $corps !== '' ? $corps : null, $url, $type];
    }
    return [null, $url, ''];
}

/** Une adresse absolue depuis un lien de la page. */
function ann_absolu(string $h, string $base): string
{
    $h = trim(html_entity_decode($h, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    if ($h === '' || preg_match('#^(mailto|tel|javascript|data|\#)#i', $h)) return '';
    if (preg_match('#^https?://#i', $h)) return $h;
    $b = parse_url($base);
    $racine = ($b['scheme'] ?? 'https') . '://' . ($b['host'] ?? '') . (isset($b['port']) ? ':' . $b['port'] : '');
    if (str_starts_with($h, '//')) return ($b['scheme'] ?? 'https') . ':' . $h;
    if (str_starts_with($h, '/')) return $racine . $h;
    $dir = preg_replace('#/[^/]*$#', '/', (string) ($b['path'] ?? '/'));
    return $racine . $dir . $h;
}

/** Les liens d'une page, sur le même site : [url => texte du lien]. */
function ann_liens(string $html, string $base): array
{
    $hote = preg_replace('/^www\./', '', strtolower((string) parse_url($base, PHP_URL_HOST)));
    preg_match_all('#<a\b[^>]*href=["\']([^"\']+)["\'][^>]*>(.*?)</a>#is', $html, $m, PREG_SET_ORDER);
    $out = [];
    foreach ($m as $x) {
        $u = ann_absolu($x[1], $base);
        if ($u === '') continue;
        $u = preg_replace('/#.*$/', '', $u);
        $h = preg_replace('/^www\./', '', strtolower((string) parse_url($u, PHP_URL_HOST)));
        if ($h !== $hote) continue;
        if (preg_match('/\.(pdf|jpe?g|png|gif|webp|svg|zip|docx?|xlsx?|mp4)(\?|$)/i', $u)) continue;
        $t = trim(preg_replace('/\s+/u', ' ', strip_tags($x[2])));
        if (!isset($out[$u]) || mb_strlen($t) > mb_strlen($out[$u])) $out[$u] = mb_substr($t, 0, 120);
    }
    return $out;
}

/** Le texte lisible d'une page. */
function ann_texte(string $html): string
{
    $h = preg_replace('#<(script|style|noscript|svg|nav|footer|header)\b.*?</\1>#is', ' ', $html);
    $t = html_entity_decode(strip_tags(preg_replace('#<(br|p|div|li|h\d|tr)\b#i', "\n<$1", (string) $h)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $t = preg_replace('/[ \t\x{00A0}]+/u', ' ', $t);
    return trim((string) preg_replace('/\s*\n\s*/', "\n", (string) $t));
}

/** Un nombre écrit à la belge (« 3.950 », « 3 950 », « 3950,00 »). */
function ann_nombre(string $s): ?int
{
    $s = preg_replace('/[\s\x{00A0}\x{202F}]/u', '', $s);
    $s = preg_replace('/[.,]\d{2}$/', '', (string) $s);
    $s = preg_replace('/[^\d]/', '', (string) $s);
    return $s === '' ? null : (int) $s;
}

/** Les objets schema.org d'une page (JSON-LD), aplatis. */
function ann_jsonld(string $html): array
{
    preg_match_all('#<script[^>]*application/ld\+json[^>]*>(.*?)</script>#is', $html, $m);
    $out = [];
    $aplatir = function ($o) use (&$aplatir, &$out) {
        if (!is_array($o)) return;
        if (isset($o['@graph']) && is_array($o['@graph'])) foreach ($o['@graph'] as $g) $aplatir($g);
        if (array_is_list($o)) { foreach ($o as $g) $aplatir($g); return; }
        $out[] = $o;
    };
    foreach ($m[1] as $j) { $d = json_decode(trim($j), true); if ($d !== null) $aplatir($d); }
    return $out;
}

/** Les photos d'une annonce : schema.org, Open Graph, puis les grandes images de la page (15 au plus). */
function ann_photos(string $html, string $url, array $ld): array
{
    $ph = [];
    $ajout = function ($u) use (&$ph, $url) {
        if (is_array($u)) { $u = $u['url'] ?? $u['contentUrl'] ?? ''; }
        $u = ann_absolu((string) $u, $url);
        if ($u === '' || !preg_match('/\.(jpe?g|webp|png)(\?|$)|\/image|\/photo|\/media|\/pictures?\/|cloudinary|imgix|\/img\//i', $u)) return;
        if (preg_match('/logo|icon|sprite|avatar|flag|favicon|placeholder|banner|header|footer|marker|pin\.|blank|loader|spinner|agent|team|equipe|staff/i', $u)) return;
        $ph[$u] = true;
    };
    foreach ($ld as $o) {
        foreach ((array) ($o['image'] ?? []) as $i) $ajout($i);
        if (isset($o['photo'])) foreach ((array) $o['photo'] as $i) $ajout($i);
    }
    preg_match_all('#<meta[^>]+property=["\']og:image(?::url)?["\'][^>]+content=["\']([^"\']+)#i', $html, $m);
    foreach ($m[1] as $u) $ajout($u);
    preg_match_all('#<(?:img|source)\b[^>]*(?:data-src|data-lazy-src|data-original|src|data-srcset|srcset)=["\']([^"\'\s]+)#i', $html, $m);
    foreach ($m[1] as $u) $ajout($u);
    preg_match_all('#<a\b[^>]*href=["\']([^"\']+\.(?:jpe?g|webp))(?:\?[^"\']*)?["\']#i', $html, $m);
    foreach ($m[1] as $u) $ajout($u);
    return array_slice(array_keys($ph), 0, 15);
}

/** Lit une page d'annonce. null = pas un commerce à louer. */
function ann_analyser(string $html, string $url): ?array
{
    $ld = ann_jsonld($html);
    $og = function (string $p) use ($html): string {
        return preg_match('#<meta[^>]+(?:property|name)=["\']' . preg_quote($p, '#') . '["\'][^>]+content=["\']([^"\']*)#i', $html, $m)
            ? trim(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8')) : '';
    };
    $titre = '';
    foreach ($ld as $o) if (!$titre && !empty($o['name']) && is_string($o['name']) && preg_match('/(Product|Offer|RealEstate|Residence|Accommodation|Place|Store|House|Apartment|Building)/i', (string) json_encode($o['@type'] ?? ''))) $titre = $o['name'];
    if ($titre === '') $titre = $og('og:title');
    if ($titre === '' && preg_match('#<h1[^>]*>(.*?)</h1>#is', $html, $m)) $titre = trim(strip_tags($m[1]));
    if ($titre === '' && preg_match('#<title[^>]*>(.*?)</title>#is', $html, $m)) $titre = trim(strip_tags($m[1]));
    $titre = trim(html_entity_decode((string) preg_replace('/\s*[|\-–—]\s*[^|\-–—]{2,40}$/u', '', $titre), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    $texte = ann_texte($html);
    $desc = $og('og:description');
    foreach ($ld as $o) if ($desc === '' && !empty($o['description']) && is_string($o['description'])) $desc = trim(strip_tags($o['description']));
    $tete = $titre . ' ' . urldecode($url) . ' ' . $desc;
    // Un commerce : dans le titre, l'adresse ou la description, sinon deux fois dans le texte.
    $commerce = preg_match(ANN_RE_COMMERCE, $tete) || preg_match_all(ANN_RE_COMMERCE, mb_substr($texte, 0, 6000)) >= 2;
    if (!$commerce) return null;
    if (preg_match('/\b(appartement|studio|kot|maison\s+unifamiliale|villa|terrain\s+à\s+bâtir|bouwgrond|appartementen?|woning)\b/iu', $titre) && !preg_match(ANN_RE_COMMERCE, $titre)) return null;
    // À louer : la vente seule est écartée.
    $louer = preg_match(ANN_RE_LOUER, $tete) || preg_match(ANN_RE_LOUER, mb_substr($texte, 0, 5000));
    $vendre = preg_match(ANN_RE_VENDRE, $tete);
    if (!$louer || ($vendre && !preg_match(ANN_RE_LOUER, $tete))) return null;
    $corps = $titre . "\n" . $desc . "\n" . mb_substr($texte, 0, 12000);

    // le texte sans les lignes qui répètent le titre (balise <title>, <h1>)
    $lignes = array_values(array_filter(explode("\n", $texte), fn ($l) => $titre === '' || !str_starts_with(trim($l), $titre)));
    $a = ['titre' => mb_substr($titre ?: 'Commerce à louer', 0, 190), 'texte' => mb_substr($desc !== '' ? $desc : mb_substr(implode("\n", $lignes), 0, 1500), 0, 4000),
        'adresse' => null, 'cp' => null, 'ville' => null, 'surface' => null, 'loyer' => null, 'parking' => null, 'dispo' => null];
    // schema.org d'abord
    foreach ($ld as $o) {
        $ad = $o['address'] ?? ($o['location']['address'] ?? null);
        if (is_array($ad)) {
            if (!$a['adresse'] && !empty($ad['streetAddress'])) $a['adresse'] = mb_substr(trim((string) $ad['streetAddress']), 0, 255);
            if (!$a['cp'] && !empty($ad['postalCode']) && preg_match('/^[1-9]\d{3}$/', trim((string) $ad['postalCode']))) $a['cp'] = trim((string) $ad['postalCode']);
            if (!$a['ville'] && !empty($ad['addressLocality'])) $a['ville'] = mb_substr(trim((string) $ad['addressLocality']), 0, 80);
        }
        $fs = $o['floorSize'] ?? null;
        if (!$a['surface'] && is_array($fs) && isset($fs['value']) && is_numeric($fs['value'])) $a['surface'] = (int) $fs['value'];
        $of = $o['offers'] ?? null;
        if (is_array($of) && !$a['loyer']) { $p = $of['price'] ?? ($of[0]['price'] ?? null); if (is_numeric($p) && (float) $p > 100 && (float) $p < 30000) $a['loyer'] = (int) $p; }
    }
    // la surface : « 195 m² », de préférence près de « surface / oppervlakte »
    if (!$a['surface'] && preg_match_all('/(\d{2,5}(?:[.,]\d{1,2})?)\s*(?:m²|m2|m\s*²|mètres\s+carrés|vierkante\s+meter)/iu', $corps, $m, PREG_OFFSET_CAPTURE)) {
        $meilleur = null;
        foreach ($m[1] as $x) {
            $v = (int) round((float) str_replace([',', '.'], ['.', '.'], preg_replace('/\.(?=\d{3}\b)/', '', $x[0])));
            if ($v < 20 || $v > 5000) continue;
            $av = mb_strtolower(substr($corps, max(0, $x[1] - 60), 60));
            $pt = preg_match('/surface|superficie|oppervlakte|commercial|totale|bewoonbare|handels|vente|winkel/u', $av) ? 2 : 0;
            if ($meilleur === null || $pt > $meilleur[1]) $meilleur = [$v, $pt];
        }
        if ($meilleur) $a['surface'] = $meilleur[0];
    }
    // le loyer : un montant en euros près de « loyer / huur / mois »
    if (!$a['loyer'] && preg_match_all('/(?:€\s*(\d{1,3}(?:[.\s\x{00A0}]\d{3})+|\d{3,6})(?:[.,]\d{2})?|(\d{1,3}(?:[.\s\x{00A0}]\d{3})+|\d{3,6})(?:[.,]\d{2})?\s*(?:€|eur\b|euros?))/iu', $corps, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
        foreach ($m as $x) {
            $brut = $x[1][0] !== '' ? $x[1][0] : ($x[2][0] ?? '');
            $v = ann_nombre((string) $brut);
            if ($v === null || $v < 300 || $v > 30000) continue;
            $pos = $x[0][1];
            $autour = mb_strtolower(substr($corps, max(0, $pos - 80), 160));
            if (preg_match('/loyer|huur|mois|maand|month|p\.?m\.?|mensuel/u', $autour) && !preg_match('/charges?\s*:|provision|garantie|waarborg|caution/u', substr($autour, 0, 80))) { $a['loyer'] = $v; break; }
        }
    }
    // le parking
    if (preg_match('/(\d{1,3})\s*(?:places?\s+de\s+(?:parking|stationnement)|parkings?|emplacements?\s+de\s+parking|parkeerplaats(?:en)?|staanplaats(?:en)?|autostaanplaats(?:en)?)/iu', $corps, $m)) $a['parking'] = (int) $m[1];
    elseif (preg_match('/(?:parking|parkeerplaatsen|staanplaatsen)\s*[:\-]?\s*(\d{1,3})\b/iu', $corps, $m)) $a['parking'] = (int) $m[1];
    // la disponibilité
    if (preg_match('/(?:disponible|libre|beschikbaar|vrij)\s*(?:à\s*partir\s*du|dès\s*le|le|au|vanaf|op)?\s*:?\s*((?:immédiatement|de\s+suite|onmiddellijk|direct|\d{1,2}(?:er)?\s+[a-zéû]+\s+20\d\d|\d{1,2}[\/.]\d{1,2}[\/.]20\d\d|[a-zéû]+\s+20\d\d))/iu', $corps, $m)) $a['dispo'] = mb_substr(trim($m[1]), 0, 80);
    // CP + ville, puis la rue
    if (!$a['cp'] && preg_match('/\b([1-9]\d{3})\s+([A-ZÀ-Ý][\p{L}\'’\-]+(?:[\s\-][A-ZÀ-Ý][\p{L}\'’\-]+){0,3})/u', $corps, $m)) { $a['cp'] = $m[1]; if (!$a['ville']) $a['ville'] = mb_substr($m[2], 0, 80); }
    if (!$a['adresse'] && preg_match('/\b((?:rue|avenue|av\.|chaussée|place|boulevard|bd|chemin|route|quai|square|straat|steenweg|laan|plein|weg|lei|markt|dreef|kaai)\s+[^\n,;]{2,50}?\s+\d{1,4}[a-z]?|[A-Z][\p{L}\-]{2,40}(?:straat|steenweg|laan|plein|weg|lei|markt|dreef|kaai)\s+\d{1,4}[a-z]?)\b/iu', $corps, $m)) $a['adresse'] = mb_substr(trim($m[1]), 0, 255);
    // une page sans surface ni loyer est une liste ou une page de présentation, pas une annonce
    if ($a['surface'] === null && $a['loyer'] === null) return null;
    $a['photos'] = ann_photos($html, $url, $ld);
    return $a;
}

/** Les adresses du site qui ressemblent à une page d'annonce (score : commerce, location, identifiant). */
function ann_candidates(array $liens): array
{
    $sc = [];
    foreach ($liens as $u => $t) {
        $p = urldecode((string) parse_url($u, PHP_URL_PATH));
        if (substr_count(trim($p, '/'), '/') < 1 && !preg_match('/\d{3,}/', $p)) continue;   // une page de premier niveau n'est pas une annonce
        if (preg_match('/contact|equipe|team|about|a-propos|over-ons|vacature|jobs?|blog|actualit|nieuws|news|privacy|cookies?|mentions|login|account|estimation|schatting|vendre-votre|verkopen|faq|recherche$|zoeken$/i', $p)) continue;
        $s = 0;
        $tout = $p . ' ' . $t;
        if (preg_match(ANN_RE_COMMERCE, $tout)) $s += 4;
        if (preg_match(ANN_RE_LOUER, $tout)) $s += 2;
        if (preg_match(ANN_RE_VENDRE, $tout)) $s -= 3;
        if (preg_match('/\d{4,}|detail|bien|property|propert|pand|object|annonce|estate|aanbod|offre|listing|immo/i', $p)) $s += 2;
        if (preg_match('/appartement|studio|maison|woning|huis|villa|terrain|grond|garage|kot/i', $p) && !preg_match(ANN_RE_COMMERCE, $p)) $s -= 3;
        if ($s >= 3) $sc[$u] = $s;
    }
    arsort($sc);
    return array_keys($sc);
}

/** Les pages de liste du site (commerce, location, offre) à lire pour y trouver les annonces. */
function ann_listes(array $liens): array
{
    $sc = [];
    foreach ($liens as $u => $t) {
        $tout = urldecode((string) parse_url($u, PHP_URL_PATH)) . ' ' . (string) parse_url($u, PHP_URL_QUERY) . ' ' . $t;
        $s = 0;
        if (preg_match(ANN_RE_COMMERCE, $tout)) $s += 3;
        if (preg_match('/(à\s*louer|a-louer|louer|location|te-huur|te\s*huur|huren|for-rent|rent)/iu', $tout)) $s += 3;
        if (preg_match('/(biens|nos-biens|offre|aanbod|panden|properties|immobilier|immo|recherche|zoeken|search|listing)/iu', $tout)) $s += 1;
        if (preg_match(ANN_RE_VENDRE, $tout)) $s -= 2;
        if ($s >= 3) $sc[$u] = $s;
    }
    arsort($sc);
    return array_slice(array_keys($sc), 0, 4);
}

/** Les adresses d'un sitemap (et d'un index de sitemaps : trois sitemaps au plus, ceux des biens d'abord). */
function ann_sitemap(string $base): array
{
    $b = parse_url($base);
    $racine = ($b['scheme'] ?? 'https') . '://' . ($b['host'] ?? '') . (isset($b['port']) ? ':' . $b['port'] : '');
    [$xml] = ann_http($racine . '/sitemap.xml', 2_000_000, 'application/xml,text/xml', 6);
    if ($xml === null || !str_contains($xml, '<loc>')) return [];
    preg_match_all('#<loc>\s*([^<\s]+)\s*</loc>#i', $xml, $m);
    $locs = array_map(fn ($x) => html_entity_decode($x, ENT_QUOTES | ENT_XML1, 'UTF-8'), $m[1]);
    if (str_contains($xml, '<sitemapindex')) {
        usort($locs, fn ($x, $y) => (int) preg_match('/propert|bien|immo|estate|offre|aanbod|listing|pand/i', $y) <=> (int) preg_match('/propert|bien|immo|estate|offre|aanbod|listing|pand/i', $x));
        $tout = [];
        foreach (array_slice($locs, 0, 3) as $sm) {
            [$x2] = ann_http($sm, 2_000_000, 'application/xml,text/xml', 6);
            if ($x2 && preg_match_all('#<loc>\s*([^<\s]+)\s*</loc>#i', $x2, $m2)) $tout = array_merge($tout, $m2[1]);
        }
        $locs = $tout;
    }
    $out = [];
    foreach (array_slice($locs, 0, 3000) as $u) $out[$u] = '';
    return $out;
}

/** Lit le site d'une agence et range ses commerces à louer. */
function ann_lire_site(int $agenceId, int $budget = ANN_BUDGET_S): array
{
    $q = db()->prepare('SELECT id, nom, site FROM crm_agences WHERE id = ?');
    $q->execute([$agenceId]);
    $ag = $q->fetch(PDO::FETCH_ASSOC);
    if (!$ag) return ['agenceId' => $agenceId, 'etat' => 'introuvable', 'trouvees' => 0, 'nouvelles' => 0];
    $site = trim((string) ($ag['site'] ?? ''));
    $res = ['agenceId' => $agenceId, 'agence' => (string) $ag['nom'], 'etat' => 'ok', 'pages' => 0, 'trouvees' => 0, 'nouvelles' => 0];
    $noter = function (string $etat) use ($agenceId, &$res) {
        $res['etat'] = $etat;
        db()->prepare('INSERT INTO crm_annonce_sites (agence_id, lu_le, etat, pages, trouvees) VALUES (?, NOW(), ?, ?, ?)
            ON DUPLICATE KEY UPDATE lu_le = NOW(), etat = VALUES(etat), pages = VALUES(pages), trouvees = VALUES(trouvees)')
            ->execute([$agenceId, $etat, $res['pages'], $res['trouvees']]);
        return $res;
    };
    if ($site === '') return $noter('sans_site');
    if (!preg_match('#^https?://#i', $site)) $site = 'https://' . $site;
    $t0 = microtime(true);
    [$html, $final] = ann_http($site);
    if ($html === null) return $noter('illisible');
    $res['pages']++;
    $liens = ann_liens($html, $final);
    // les pages de liste, puis le sitemap
    $listes = [rtrim($final, '/') => true];
    foreach (ann_listes($liens) as $l) {
        $listes[rtrim($l, '/')] = true;
        if (microtime(true) - $t0 > $budget * 0.4) break;
        [$h2, $f2] = ann_http($l);
        if ($h2 === null) continue;
        $res['pages']++;
        $liens += ann_liens($h2, $f2);
        // une liste paginée : la page 2 si elle existe
        foreach (ann_liens($h2, $f2) as $u2 => $t2) if (preg_match('/([?&](page|p|pg)=2\b|\/page\/2\/?$|\/2\/?$)/i', $u2)) { [$h3, $f3] = ann_http($u2); if ($h3) { $res['pages']++; $liens += ann_liens($h3, $f3); } break; }
    }
    if (microtime(true) - $t0 < $budget * 0.5) $liens += ann_sitemap($final);
    $cands = array_values(array_filter(ann_candidates($liens), fn ($u) => !isset($listes[rtrim($u, '/')])));
    $up = db()->prepare("INSERT INTO crm_annonces (agence_id, url_h, url, titre, texte, adresse, cp, ville, surface, loyer, parking, dispo, photos, statut, vu_le, maj_le)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'nouvelle', NOW(), NOW())
        ON DUPLICATE KEY UPDATE titre = VALUES(titre), texte = VALUES(texte), adresse = VALUES(adresse), cp = VALUES(cp), ville = VALUES(ville),
        surface = VALUES(surface), loyer = VALUES(loyer), parking = VALUES(parking), dispo = VALUES(dispo), photos = VALUES(photos), maj_le = NOW()");
    $existe = db()->prepare('SELECT id FROM crm_annonces WHERE url_h = ?');
    $lues = 0;
    foreach ($cands as $u) {
        if ($lues >= ANN_MAX_PAGES || microtime(true) - $t0 > $budget) break;
        [$h, $f] = ann_http($u);
        $lues++;
        if ($h === null) continue;
        $res['pages']++;
        $a = ann_analyser($h, $f);
        if ($a === null) continue;
        $cle = sha1(preg_replace('#^https?://(www\.)?#i', '', rtrim($f, '/')));
        $existe->execute([$cle]);
        $deja = (bool) $existe->fetchColumn();
        $up->execute([$agenceId, $cle, mb_substr($f, 0, 700), $a['titre'], $a['texte'], $a['adresse'], $a['cp'], $a['ville'], $a['surface'], $a['loyer'], $a['parking'], $a['dispo'],
            json_encode($a['photos'], JSON_UNESCAPED_SLASHES)]);
        $res['trouvees']++;
        if (!$deja) $res['nouvelles']++;
    }
    return $noter($res['trouvees'] ? 'ok' : 'aucune');
}

/* ------------------------------------------------------------- lecture, écran */

function ann_json(array $r): array
{
    $ph = json_decode((string) ($r['photos'] ?? ''), true);
    return ['id' => (int) $r['id'], 'agenceId' => (int) $r['agence_id'], 'agence' => (string) ($r['agence'] ?? ''), 'url' => (string) $r['url'],
        'titre' => (string) $r['titre'], 'texte' => (string) ($r['texte'] ?? ''), 'adresse' => (string) ($r['adresse'] ?? ''), 'cp' => (string) ($r['cp'] ?? ''),
        'ville' => (string) ($r['ville'] ?? ''), 'surface' => $r['surface'] !== null ? (int) $r['surface'] : null, 'loyer' => $r['loyer'] !== null ? (int) $r['loyer'] : null,
        'parking' => $r['parking'] !== null ? (int) $r['parking'] : null, 'dispo' => (string) ($r['dispo'] ?? ''), 'photos' => is_array($ph) ? count($ph) : 0,
        'statut' => (string) $r['statut'], 'bienId' => $r['bien_id'] !== null ? (int) $r['bien_id'] : null, 'vuLe' => (string) $r['vu_le'], 'majLe' => (string) $r['maj_le']];
}

function ann_liste(): array
{
    $l = db()->query('SELECT n.*, a.nom AS agence FROM crm_annonces n JOIN crm_agences a ON a.id = n.agence_id ORDER BY n.vu_le DESC, n.id DESC LIMIT 1000')->fetchAll(PDO::FETCH_ASSOC);
    $sites = db()->query("SELECT a.id, a.nom, s.lu_le, s.etat, s.trouvees FROM crm_agences a LEFT JOIN crm_annonce_sites s ON s.agence_id = a.id WHERE a.site IS NOT NULL AND a.site <> '' ORDER BY a.nom")->fetchAll(PDO::FETCH_ASSOC);
    return ['annonces' => array_map('ann_json', $l), 'criteres' => ann_criteres(),
        'sites' => array_map(fn ($s) => ['id' => (int) $s['id'], 'nom' => (string) $s['nom'], 'luLe' => (string) ($s['lu_le'] ?? ''), 'etat' => (string) ($s['etat'] ?? ''), 'trouvees' => (int) ($s['trouvees'] ?? 0)], $sites),
        'derniere' => (string) (db()->query('SELECT MAX(lu_le) FROM crm_annonce_sites')->fetchColumn() ?: '')];
}

/** Une photo d'annonce, servie par le CRM (réduite, gardée dans le dossier temporaire une semaine). */
function ann_photo(int $id, int $i, int $l): void
{
    $q = db()->prepare('SELECT photos FROM crm_annonces WHERE id = ?');
    $q->execute([$id]);
    $ph = json_decode((string) $q->fetchColumn(), true);
    $u = is_array($ph) ? (string) ($ph[$i] ?? '') : '';
    if ($u === '') { http_response_code(404); exit; }
    $l = max(160, min(1600, $l));
    $cache = sys_get_temp_dir() . '/crm-annonce-' . sha1($u . '|' . $l) . '.jpg';
    if (!is_file($cache) || filemtime($cache) < time() - 7 * 86400) {
        $jpg = ann_image_reduite($u, $l);
        if ($jpg === null) { http_response_code(404); exit; }
        @file_put_contents($cache, $jpg);
    } else $jpg = (string) file_get_contents($cache);
    header('Content-Type: image/jpeg');
    header('Cache-Control: private, max-age=604800');
    header('Content-Length: ' . strlen($jpg));
    echo $jpg;
    exit;
}

/** Télécharge une image et la rend en JPEG de $l px de large au plus (null si ce n'est pas une image). */
function ann_image_reduite(string $u, int $l): ?string
{
    [$o] = ann_http($u, 12_000_000, 'image/avif,image/webp,image/jpeg,image/png,*/*;q=0.5', 10);
    if ($o === null || !function_exists('imagecreatefromstring')) return null;
    $im = @imagecreatefromstring($o);
    if (!$im) return null;
    $w = imagesx($im); $h = imagesy($im);
    if ($w < 120 || $h < 80) { imagedestroy($im); return null; }
    if ($w > $l) {
        $nh = (int) round($h * $l / $w);
        $d = imagecreatetruecolor($l, $nh);
        imagecopyresampled($d, $im, 0, 0, 0, 0, $l, $nh, $w, $h);
        imagedestroy($im); $im = $d;
    }
    ob_start(); imagejpeg($im, null, 85); $jpg = (string) ob_get_clean();
    imagedestroy($im);
    return $jpg;
}

/** « Créer la fiche » : un bien de l'agence, avec les photos cochées (8 au plus) copiées en base. */
function ann_creer_bien(int $id, array $b): array
{
    require_once __DIR__ . '/agences.php';
    ann_colonnes_biens();
    $q = db()->prepare('SELECT * FROM crm_annonces WHERE id = ?');
    $q->execute([$id]);
    $n = $q->fetch(PDO::FETCH_ASSOC);
    if (!$n) return ['error' => 'not_found', 'code' => 404];
    if ($n['bien_id']) return ['error' => 'deja', 'message' => 'Une fiche existe déjà pour cette annonce.', 'bienId' => (int) $n['bien_id'], 'code' => 409];
    $champs = [];
    foreach (['titre', 'adresse', 'cp', 'ville', 'surface', 'loyer', 'lien', 'statut', 'notes'] as $k) if (array_key_exists($k, $b)) $champs[$k] = $b[$k];
    if (!isset($champs['lien'])) $champs['lien'] = $n['url'];
    $r = ag_bien_enregistrer((int) $n['agence_id'], null, $champs);
    if (empty($r['ok'])) return $r;
    $bid = (int) $r['bien']['id'];
    $extra = [];
    if (array_key_exists('parking', $b)) $extra['parking'] = ag_txt($b['parking'], 60);
    if (array_key_exists('dispo', $b)) $extra['dispo'] = ag_txt($b['dispo'], 80);
    if (!empty($b['expansionId']) && (int) $b['expansionId'] > 0) $extra['expansion_id'] = (int) $b['expansionId'];
    foreach (['lat', 'lng'] as $k) if (isset($b[$k]) && is_numeric($b[$k])) $extra[$k] = round((float) $b[$k], 6);
    if ($extra) {
        $val = array_values($extra); $val[] = $bid;
        db()->prepare('UPDATE crm_agence_biens SET ' . implode(', ', array_map(fn ($k) => "$k = ?", array_keys($extra))) . ' WHERE id = ?')->execute($val);
    }
    $ph = json_decode((string) ($n['photos'] ?? ''), true);
    $ph = is_array($ph) ? $ph : [];
    $choix = array_slice(array_values(array_unique(array_map('intval', (array) ($b['photos'] ?? [])))), 0, 8);
    $ins = db()->prepare('INSERT INTO crm_agence_bien_photos (bien_id, ordre, mime, data) VALUES (?, ?, ?, ?)');
    $copiees = 0; $ratees = 0;
    foreach ($choix as $o => $i) {
        if (!isset($ph[$i])) continue;
        $jpg = ann_image_reduite((string) $ph[$i], 1600);
        if ($jpg === null) { $ratees++; continue; }
        $ins->execute([$bid, $o, 'image/jpeg', $jpg]);
        $copiees++;
    }
    db()->prepare("UPDATE crm_annonces SET statut = 'creee', bien_id = ? WHERE id = ?")->execute([$bid, $id]);
    audit_log('annonce_bien', 'agence', (string) ($champs['titre'] ?? $n['titre']), ['annonce' => $id, 'bien' => $bid, 'photos' => $copiees]);
    $q = db()->prepare('SELECT * FROM crm_agence_biens WHERE id = ?');
    $q->execute([$bid]);
    return ['ok' => true, 'bien' => ag_bien_json($q->fetch(PDO::FETCH_ASSOC)), 'photos' => $copiees, 'photosRatees' => $ratees];
}

/** Passage automatique (crm_passes) : un site pas relu depuis 24 h, une fois par heure au plus. */
function ann_passe(): void
{
    ann_schema();
    $der = (string) setting('annonces_passe_le');
    if ($der !== '' && strtotime($der) > time() - 3600) return;
    setting_put('annonces_passe_le', date('Y-m-d H:i:s'));
    $id = (int) db()->query("SELECT a.id FROM crm_agences a LEFT JOIN crm_annonce_sites s ON s.agence_id = a.id
        WHERE a.site IS NOT NULL AND a.site <> '' AND (s.lu_le IS NULL OR s.lu_le < NOW() - INTERVAL 24 HOUR) ORDER BY s.lu_le IS NOT NULL, s.lu_le LIMIT 1")->fetchColumn();
    if ($id) ann_lire_site($id, 15);
}

function annonces_route(string $method, string $path): ?array
{
    ann_schema();
    $code = static function (array $r): array { if (isset($r['code'])) { http_response_code((int) $r['code']); unset($r['code']); } return $r; };
    if ($method === 'GET' && $path === '/annonces') return ann_liste();
    if ($method === 'POST' && $path === '/annonces/chercher') {
        @set_time_limit(90);
        $id = (int) (body()['agenceId'] ?? 0);
        if ($id <= 0) return $code(['error' => 'agence', 'code' => 422]);
        return ['ok' => true, 'site' => ann_lire_site($id)];
    }
    if ($method === 'PUT' && $path === '/annonces/criteres') {
        $c = ANN_CRITERES_DEFAUT;
        foreach ($c as $k => $v) if (isset(body()[$k]) && is_numeric(body()[$k])) $c[$k] = max(0, (int) body()[$k]);
        setting_put('annonces_criteres', json_encode($c));
        return ['ok' => true, 'criteres' => $c];
    }
    if ($method === 'GET' && preg_match('#^/annonces/(\d+)/photo/(\d+)$#', $path, $m)) ann_photo((int) $m[1], (int) $m[2], (int) ($_GET['l'] ?? 900));
    if ($method === 'POST' && preg_match('#^/annonces/(\d+)/statut$#', $path, $m)) {
        $s = (string) (body()['statut'] ?? '');
        if (!in_array($s, ['nouvelle', 'ignoree'], true)) return $code(['error' => 'statut', 'code' => 422]);
        db()->prepare("UPDATE crm_annonces SET statut = ? WHERE id = ? AND statut <> 'creee'")->execute([$s, (int) $m[1]]);
        return ['ok' => true];
    }
    if ($method === 'POST' && preg_match('#^/annonces/(\d+)/bien$#', $path, $m)) return $code(ann_creer_bien((int) $m[1], body()));
    if ($method === 'GET' && preg_match('#^/annonces/bien-photo/(\d+)$#', $path, $m)) {
        $q = db()->prepare('SELECT mime, data FROM crm_agence_bien_photos WHERE id = ?');
        $q->execute([(int) $m[1]]);
        $r = $q->fetch(PDO::FETCH_ASSOC);
        if (!$r) { http_response_code(404); exit; }
        header('Content-Type: ' . $r['mime']);
        header('Cache-Control: private, max-age=604800');
        echo $r['data'];
        exit;
    }
    return null;
}
