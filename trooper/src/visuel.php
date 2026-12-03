<?php
// ============================================================================
//  Trooper — les visuels des posts, composés au design system de la marque (29/11/2026, Sam : « tu devrais pouvoir
//  faire avec le design system comme dans Claude », puis « attention : n'utiliser que les typos et le reste du design
//  system — voir le Marketing et la médiathèque »).
//
//  Le design system des visuels vient de SA source, le catalogue du module Social (ds-catalogue.js du dépôt marketing,
//  servi à /marketing/social/) : palette, polices, étiquettes, logos, illustrations. Troop compose le visuel en SVG ;
//  le serveur le VÉRIFIE (polices, couleurs et images du design system seulement, rien d'actif) puis le rend en PNG
//  (rsvg-convert, polices de la marque livrées dans trooper/visuel/polices). Images admises : les logos et les
//  illustrations du design system (par leur id), les photos de la médiathèque du Marketing et du catalogue du webshop.
// ============================================================================
declare(strict_types=1);
defined('TROOPER') || exit;

/** Les polices du design system (DS_POLICES) → leur nom pour le rendu (fontconfig, fichiers de trooper/visuel/polices). */
const TR_DS_POLICES = [
    'titre' => ['GC VANK', 'Vank — titres, EN CAPITALES (écris-les en capitales : pas de text-transform)'],
    'gras' => ['Gotham Medium', 'Gotham Medium — accroches, EN CAPITALES, letter-spacing 0.06em'],
    'texte' => ['Gotham Light', 'Gotham Light — texte courant'],
    'script' => ['Playwrite DE VA Light', 'Playwrite — manuscrit, une touche, jamais un paragraphe'],
];
const TR_DS_FORMATS = ['carre' => [1080, 1080], 'portrait' => [1080, 1350], 'story' => [1080, 1920], 'paysage' => [1200, 630]];
const TR_DS_GENERIQUES = ['sans-serif', 'serif', 'cursive', 'inherit'];

/** L'adresse du module Social public (le catalogue du design system, ses images). */
function tr_ds_base(): string {
    $b = (string) (getenv('TROOPER_DS_URL') ?: preg_replace('#api/v1/social/?$#', '', tr_social_url()));
    return rtrim($b, '/') . '/';
}

/** Le design system des visuels, lu dans ds-catalogue.js (gardé une heure). */
function tr_ds(bool $frais = false): array {
    static $ds = null;
    if ($ds !== null && !$frais) return $ds;
    $c = json_decode((string) tr_reglage('ds.cache', ''), true);
    if (!$frais && is_array($c) && (int) ($c['quand'] ?? 0) > time() - 3600) return $ds = $c['ds'];
    [$code, $js] = tr_get(tr_ds_base() . 'ds-catalogue.js');
    if ($code !== 200 || !str_contains($js, 'DS_ILLUS')) {
        if (is_array($c)) return $ds = $c['ds'];   // l'ancien, plutôt que rien
        throw new RuntimeException('design system illisible (ds-catalogue.js : HTTP ' . $code . ')');
    }
    $bloc = function (string $nom) use ($js): string {
        return preg_match('/window\.' . $nom . '\s*=\s*(\[.*?\n\]|\{.*?\});/s', $js, $m) ? $m[1] : '';
    };
    $illus = [];
    preg_match_all("/\[\s*'(ds-[\w-]+)',\s*'([^']+)',\s*'((?:[^'\\\\]|\\\\.)*)',\s*'([^']*)',\s*'([^']*)'/u", $bloc('DS_ILLUS'), $mm, PREG_SET_ORDER);
    foreach ($mm as $m) $illus[$m[1]] = ['src' => $m[2], 'nom' => stripslashes($m[3]), 'cat' => $m[4], 'sous' => $m[5]];
    $palette = [];
    foreach (['DS_FONDS', 'DS_TRAITS'] as $t) {
        preg_match_all("/id:\s*'([\w-]+)',\s*nom:\s*'((?:[^'\\\\]|\\\\.)*)',\s*hex:\s*'(#[0-9A-Fa-f]{6})'(?:,\s*ton:\s*'(\w+)')?/u", $bloc($t), $mm, PREG_SET_ORDER);
        foreach ($mm as $m) $palette[strtoupper($m[3])] ??= ['id' => $m[1], 'nom' => stripslashes($m[2]), 'ton' => $m[4] ?? ''];
    }
    $logos = [];
    preg_match_all("/id:\s*'(\w+)',\s*nom:\s*'([^']+)',\s*src:\s*'([^']+)'/u", $bloc('DS_LOGOS'), $mm, PREG_SET_ORDER);
    foreach ($mm as $m) $logos['logo-' . $m[1]] = ['nom' => $m[2], 'src' => $m[3]];
    $etiquettes = [];
    preg_match_all("/\{\s*id:\s*'(ds-[\w-]+)',\s*nom:\s*'([^']+)',([^}]*)\}/u", $bloc('DS_ETIQUETTES'), $mm, PREG_SET_ORDER);
    foreach ($mm as $m) $etiquettes[$m[1]] = $m[2] . ' :' . preg_replace('/\s+/', ' ', $m[3]);
    if (!$illus || !$palette) throw new RuntimeException('design system illisible (ds-catalogue.js sans illustrations ni palette)');
    $ds = ['illus' => $illus, 'palette' => $palette, 'logos' => $logos, 'etiquettes' => $etiquettes];
    tr_reglage_ecrire('ds.cache', json_encode(['quand' => time(), 'ds' => $ds], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    return $ds;
}

/** Le design system dit à Troop (l'outil design_system_visuels). */
function tr_ds_texte(): string {
    $ds = tr_ds();
    $l = ["# Le design system des visuels de L'Atelier By (source : ds-catalogue.js du module Social). RIEN d'autre n'est admis : le serveur refuse le reste.",
        "Écris un SVG complet, viewBox \"0 0 L H\" (formats : carré 1080×1080, portrait 1080×1350 — le mieux pour Facebook —, story 1080×1920, paysage 1200×630). Rendu en PNG ×2.",
        "## Couleurs (seulement ces codes, en fill/stroke/stop-color ; opacité permise ; none, transparent)"];
    foreach ($ds['palette'] as $hex => $c) $l[] = "- $hex {$c['nom']}" . ($c['ton'] ? " (fond {$c['ton']})" : '');
    $l[] = "## Polices (font-family exactement ainsi ; aucune autre)";
    foreach (TR_DS_POLICES as $p) $l[] = "- \"{$p[0]}\" : {$p[1]}";
    $l[] = "## Étiquettes du design system (forme, police, couleur du texte, fond, taille en px, rotation en °, position x/y en % du visuel)";
    foreach ($ds['etiquettes'] as $e) $l[] = "- $e";
    $l[] = "## Logo OFFICIEL (toujours, petit, en bas ou en haut, jamais déformé ; ratio 708×121) : <image href=\"logo-fonce\"/> sur fond clair, <image href=\"logo-clair\"/> sur fond foncé. Sur la Page d'un magasin qui a son propre logo (Marketing → catalogue → boutique), le serveur met le logo du franchisé à sa place, dans la même case : laisse-lui une case assez haute (ratio inconnu, il est centré sans déformation).";
    $l[] = "## Illustrations du design system : <image href=\"ds-…\"/> par leur id (PNG, souvent détourées)";
    $par = [];
    foreach ($ds['illus'] as $id => $i) $par[$i['cat']][] = "$id ({$i['nom']})";
    foreach ($par as $cat => $ids) $l[] = "- $cat : " . implode(', ', $ids);
    $l[] = "Les illustrations au trait sont foncées : pose-les sur un fond clair (Crème, Beige, Blanc, Abricot) ; sur un fond foncé, une photo ou rien.";
    $l[] = "## Photos : celles de la médiathèque du Marketing (marketing_module_lire /media-assets : leur url) ou du catalogue du webshop (photos produits en https, *.r2.dev), par leur adresse dans <image href=\"https://…\"/>.";
    $l[] = "## Règles : un seul message ; un titre court et grand ; 3 blocs de texte au plus ; marges de 64 px ; contraste fort (texte clair sur fond foncé et l'inverse) ; pas d'emoji dans le visuel ; le texte en néerlandais ET en français seulement si la Page est bilingue.";
    return implode("\n", $l);
}

/** Les hôtes dont une photo peut venir : la médiathèque du Marketing, le module Social, le catalogue du webshop (R2). */
function tr_visuel_hote_admis(string $hote): bool {
    $hote = strtolower($hote);
    if ($hote === '') return false;
    if (preg_match('/^[a-z0-9-]+\.r2\.dev$/', $hote)) return true;
    $admis = ['127.0.0.1', 'localhost', strtolower((string) parse_url(tr_ds_base(), PHP_URL_HOST)),
        strtolower((string) parse_url((string) (getenv('TROOPER_MARKETING_URL') ?: 'http://127.0.0.1/marketing/api/v1/marketing'), PHP_URL_HOST))];
    foreach (preg_split('/[\s,]+/', (string) tr_reglage('visuel.hotes', '')) ?: [] as $h) if ($h !== '') $admis[] = strtolower($h);
    return in_array($hote, $admis, true);
}

/** Une image admise → data URI (PNG ou JPEG ; un WebP devient PNG). */
function tr_visuel_image(string $href, array $ds, ?string $logoFranchise = null): string {
    if (isset($ds['logos'][$href]) && $logoFranchise !== null) $url = $logoFranchise;   // la Page d'un magasin qui a son logo
    elseif (isset($ds['logos'][$href])) $url = tr_ds_base() . $ds['logos'][$href]['src'];
    elseif (isset($ds['illus'][$href])) $url = tr_ds_base() . $ds['illus'][$href]['src'];
    elseif (preg_match('#^https?://#i', $href)) {
        if (!tr_visuel_hote_admis((string) parse_url($href, PHP_URL_HOST))) throw new InvalidArgumentException("image refusée ($href) : seulement les logos et illustrations du design system, la médiathèque du Marketing et les photos du catalogue");
        $url = $href;
    } else throw new InvalidArgumentException("image inconnue : « $href » (un id d'illustration ds-…, logo-fonce, logo-clair, ou une photo de la médiathèque)");
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_FOLLOWLOCATION => false, CURLOPT_MAXFILESIZE => 12 * 1024 * 1024,
        CURLOPT_HTTPHEADER => ['Accept: image/*', 'User-Agent: trooper']]);
    $b = curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
    if ($b === false || $code !== 200 || $b === '') throw new InvalidArgumentException("image illisible : $href (HTTP $code)");
    $info = @getimagesizefromstring((string) $b);
    $mime = (string) ($info['mime'] ?? '');
    if ($mime === 'image/webp' && function_exists('imagecreatefromwebp')) {
        $im = @imagecreatefromstring((string) $b);
        if ($im) { ob_start(); imagepng($im); $b = (string) ob_get_clean(); $mime = 'image/png'; }
    }
    if (!in_array($mime, ['image/png', 'image/jpeg'], true)) throw new InvalidArgumentException("image refusée : $href n'est ni PNG ni JPEG");
    return 'data:' . $mime . ';base64,' . base64_encode((string) $b);
}

/** Les familles d'une déclaration font-family. */
function tr_visuel_familles(string $v): array {
    return array_values(array_filter(array_map(fn($f) => trim(trim($f), "\"' "), explode(',', $v)), fn($f) => $f !== ''));
}

/**
 * Vérifie le SVG contre le design system et le prépare au rendu (images en data:). Rend le SVG prêt ; lève
 * InvalidArgumentException avec la liste de ce qui n'est pas admis (Troop corrige et recommence).
 */
function tr_visuel_verifier(string $svg, ?string $logoFranchise = null): array {
    if (strlen($svg) > 400_000) throw new InvalidArgumentException('visuel trop lourd (400 Ko de SVG au plus)');
    if (preg_match('/<!DOCTYPE|<!ENTITY|<\?xml-stylesheet/i', $svg)) throw new InvalidArgumentException('visuel refusé : DOCTYPE, entités et feuilles externes interdits');
    $ds = tr_ds();
    $doc = new DOMDocument();
    $prec = libxml_use_internal_errors(true);
    $ok = $doc->loadXML($svg, LIBXML_NONET | LIBXML_COMPACT);
    libxml_clear_errors(); libxml_use_internal_errors($prec);
    $racine = $ok ? $doc->documentElement : null;
    if (!$racine || $racine->localName !== 'svg') throw new InvalidArgumentException('visuel illisible : un document SVG complet est attendu');
    $vb = preg_split('/[\s,]+/', trim($racine->getAttribute('viewBox')));
    $taille = count($vb) === 4 ? [(int) $vb[2], (int) $vb[3]] : [0, 0];
    if (!in_array($taille, array_values(TR_DS_FORMATS), true)) throw new InvalidArgumentException('format refusé : viewBox "0 0 1080 1350" (portrait), "0 0 1080 1080", "0 0 1080 1920" ou "0 0 1200 630"');
    $racine->setAttribute('width', (string) $taille[0]); $racine->setAttribute('height', (string) $taille[1]);
    $polices = array_map('strtolower', array_merge(array_column(TR_DS_POLICES, 0), TR_DS_GENERIQUES));
    $palette = array_keys($ds['palette']);
    $fautes = [];
    $couleur = function (string $v, string $ou) use ($palette, &$fautes): void {
        $v = trim($v);
        if ($v === '' || preg_match('/^(none|transparent|currentcolor|inherit|url\(#[\w-]+\))$/i', $v)) return;
        if (preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', $v, $m)) {
            $h = strtoupper(strlen($m[1]) === 3 ? '#' . $m[1][0] . $m[1][0] . $m[1][1] . $m[1][1] . $m[1][2] . $m[1][2] : $v);
            if (in_array($h, $palette, true)) return;
        }
        $fautes[] = "couleur hors design system : $v ($ou)";
    };
    $style = function (string $css, string $ou) use ($couleur, $polices, &$fautes): void {
        if (preg_match('/@import|url\(\s*[\'"]?(?!#)/i', $css)) $fautes[] = "style refusé ($ou) : ni @import ni url() externe";
        preg_match_all('/(?<![\w-])(fill|stroke|stop-color|flood-color|lighting-color|color|background(?:-color)?)\s*:\s*([^;}"]+)/i', $css, $mm, PREG_SET_ORDER);
        foreach ($mm as $m) $couleur($m[2], $ou);
        preg_match_all('/font-family\s*:\s*([^;}]+)/i', $css, $mm);
        foreach ($mm[1] as $v) foreach (tr_visuel_familles($v) as $f) if (!in_array(strtolower($f), $polices, true)) $fautes[] = "police hors design system : $f";
        if (preg_match('/font\s*:/i', $css)) $fautes[] = "raccourci « font: » refusé ($ou) : font-family et font-size à part";
    };
    $interdits = ['script', 'foreignobject', 'iframe', 'object', 'embed', 'audio', 'video', 'animate', 'animatemotion', 'animatetransform', 'set', 'a', 'feimage'];
    $xlink = 'http://www.w3.org/1999/xlink';
    foreach (iterator_to_array($doc->getElementsByTagName('*')) as $el) {
        $nom = strtolower($el->localName);
        if (in_array($nom, $interdits, true)) { $fautes[] = "élément refusé : <$el->localName>"; continue; }
        if ($nom === 'style') { $style($el->textContent, '<style>'); continue; }
        foreach (iterator_to_array($el->attributes) as $a) {
            $an = strtolower($a->localName);
            if (str_starts_with($an, 'on')) { $fautes[] = "attribut refusé : $a->nodeName"; continue; }
            if (in_array($an, ['fill', 'stroke', 'stop-color', 'flood-color', 'lighting-color', 'color'], true)) $couleur($a->value, "<$el->localName $an>");
            elseif ($an === 'style') $style($a->value, "<$el->localName style>");
            elseif ($an === 'font-family') { foreach (tr_visuel_familles($a->value) as $f) if (!in_array(strtolower($f), $polices, true)) $fautes[] = "police hors design system : $f"; }
            elseif ($an === 'href' && $nom !== 'image' && !str_starts_with(trim($a->value), '#')) $fautes[] = "lien refusé sur <$el->localName> : $a->value";
        }
        if ($nom === 'image') {
            $href = trim($el->getAttribute('href') ?: $el->getAttributeNS($xlink, 'href'));
            try { $data = tr_visuel_image($href, $ds, $logoFranchise); } catch (InvalidArgumentException $e) { $fautes[] = $e->getMessage(); continue; }
            $el->removeAttributeNS($xlink, 'href');
            $el->setAttribute('href', $data);
        }
    }
    if ($fautes) throw new InvalidArgumentException("visuel refusé — n'utilise que le design system :\n- " . implode("\n- ", array_slice(array_unique($fautes), 0, 12)));
    return [$doc->saveXML($racine), $taille];
}

/** Rend le visuel en PNG (×2) : rsvg-convert et les polices de la marque. Rend [png, largeur, hauteur]. */
function tr_visuel_rendre(string $svg, ?string $logoFranchise = null): array {
    [$pret, [$l, $h]] = tr_visuel_verifier($svg, $logoFranchise);
    $outil = trim((string) shell_exec('command -v rsvg-convert 2>/dev/null'));
    if ($outil === '') throw new RuntimeException('rendu des visuels indisponible : rsvg-convert absent du serveur (paquet librsvg2-bin)');
    $tmp = sys_get_temp_dir() . '/troop-visuel-' . bin2hex(random_bytes(6));
    @mkdir($tmp, 0700, true);
    $polices = realpath(__DIR__ . '/../visuel/polices');
    file_put_contents("$tmp/fonts.conf", "<?xml version=\"1.0\"?>\n<fontconfig><dir>$polices</dir><cachedir>$tmp/cache</cachedir><config></config></fontconfig>\n");
    file_put_contents("$tmp/visuel.svg", $pret);
    $env = ['FONTCONFIG_FILE' => "$tmp/fonts.conf", 'PATH' => '/usr/local/bin:/usr/bin:/bin', 'HOME' => $tmp];
    $p = proc_open(['timeout', '60', $outil, '--zoom=2', '--format=png', '--output', "$tmp/visuel.png", "$tmp/visuel.svg"], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $tmp, $env);
    $err = $p ? stream_get_contents($pipes[2]) : 'proc_open';
    if ($p) { fclose($pipes[1]); fclose($pipes[2]); $code = proc_close($p); } else $code = 1;
    $png = is_file("$tmp/visuel.png") ? (string) file_get_contents("$tmp/visuel.png") : '';
    exec('rm -rf ' . escapeshellarg($tmp));
    if ($code !== 0 || $png === '') throw new RuntimeException('rendu du visuel raté : ' . mb_substr(trim((string) $err), 0, 300));
    return [$png, $l * 2, $h * 2];
}

/** L'essai du déploiement : le design system lu, les polices de la marque trouvées, un visuel rendu. */
function tr_visuel_essai(): string {
    $ds = tr_ds(true);
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1080 1350"><rect width="1080" height="1350" fill="#8D1D2C"/>'
        . '<text x="540" y="600" text-anchor="middle" font-family="GC VANK" font-size="120" fill="#F5EFE4">ESSAI</text>'
        . '<text x="540" y="700" text-anchor="middle" font-family="Gotham Light" font-size="40" fill="#F5EFE4">Troop</text>'
        . '<image href="logo-clair" x="390" y="1210" width="300" height="51"/></svg>';
    $t = microtime(true);
    [$png, $l, $h] = tr_visuel_rendre($svg);
    return sprintf('visuels : design system lu (%d illustrations, %d couleurs, %d logos), rendu %d×%d en %.1f s (%d Ko)',
        count($ds['illus']), count($ds['palette']), count($ds['logos']), $l, $h, microtime(true) - $t, intdiv(strlen($png), 1024));
}

/**
 * Le logo du franchisé (29/11/2026, Sam : « le logo de la marque doit être l'officiel, et en fallback s'il n'y a pas
 * le logo du franchisé ») : celui que le Marketing garde pour la boutique (catalogue → boutique → logo, une image de
 * la médiathèque ; GET /catalogue-charter/checks, `logoUrl`), relu une fois par jour. Null : pas de logo à elle, le
 * visuel garde le logo officiel de la marque (DS_LOGOS).
 */
function tr_logo_franchise(string $shopId): ?string {
    $c = json_decode((string) tr_reglage('logos.franchise', ''), true);
    if (!is_array($c) || (int) ($c['quand'] ?? 0) < time() - 86400) {
        $base = rtrim((string) (getenv('TROOPER_MARKETING_URL') ?: 'http://127.0.0.1/marketing/api/v1/marketing'), '/');
        $j = tr_jeton_marketing();
        [$code, $rep] = tr_get($base . '/catalogue-charter/checks', $j !== '' ? ['X-Marketing-Service: ' . $j] : []);
        $d = json_decode($rep, true);
        $shops = (array) ($d['data']['shops'] ?? $d['shops'] ?? []);
        if ($code !== 200 || !$shops) return is_array($c) ? ($c['logos'][$shopId] ?? null) : null;
        $logos = [];
        foreach ($shops as $s) {
            $url = trim((string) ($s['logoUrl'] ?? ''));
            if ($url === '') continue;
            foreach (array_filter([(string) ($s['erpShopId'] ?? ''), (string) ($s['id'] ?? '')]) as $k) $logos[$k] = $url;
            $logos['nom:' . mb_strtolower(trim((string) ($s['name'] ?? '')))] = $url;
        }
        $c = ['quand' => time(), 'logos' => $logos];
        tr_reglage_ecrire('logos.franchise', json_encode($c, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }
    return $c['logos'][$shopId] ?? null;
}
