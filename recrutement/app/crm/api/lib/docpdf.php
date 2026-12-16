<?php
/**
 * Le PDF d'un document généré (DIP, annexes, contrat, avenant…) — PLAT et VÉRIFIÉ.
 *
 * Client, 31 oct. 2026 : « le générateur de contrat doit sortir un PDF plat et propre
 * avant envoi, sinon tu auras des échecs idiots en production ». Jusque-là un document
 * généré partait en FICHIER HTML : pièce jointe « DIP — X.html », et DocuSign recevait du
 * HTML (rendu à sa façon, sans nos sauts de page ni le pied « Paraphe des parties »).
 *
 * Désormais :
 * · le PDF est rendu par le SERVEUR (`docpdf_rendre`) dès la génération, VÉRIFIÉ
 *   (`docpdf_verifier` : en-tête %PDF, fin %%EOF, nombre de pages, aucune variable
 *   « {{ … }} » restée vide) et gardé (`crm_doc_pdf`, clé = empreinte du HTML : un
 *   document retouché est rendu à nouveau) ;
 * · DocuSign et les pièces jointes d'e-mail ne reçoivent QUE ce PDF ; s'il ne se fait
 *   pas, l'envoi est refusé avec la raison — jamais de HTML en silence.
 *
 * Moteurs : Chromium s'il existe (il lit tout notre CSS), sinon wkhtmltopdf « with
 * patched qt » — le seul présent en production (diagnostic du 31/10/2026). Ce WebKit
 * ancien ignore les variables CSS, flexbox, calc() et le pied fixe répété : le
 * document passe d'abord par `docpdf_papier`, qui en fait une version qu'il lit
 * (variables résolues, logo intégré, « Paraphe des parties » et n° de page en VRAI
 * pied de page, répété par wkhtmltopdf sur chaque feuille).
 */

require_once __DIR__ . '/dip_traduction.php';

const DOCPDF_DELAI = 60;          // secondes par rendu (un DIP fait ~40 pages)
// Version du rendu « papier » : elle entre dans l'empreinte du cache (crm_doc_pdf) — un
// changement de docpdf_sauts / docpdf_garde / docpdf_papier rend à nouveau les PDF gardés.
const DOCPDF_PAPIER_V = 5;

function docpdf_schema(): void
{
    static $fait = false;
    if ($fait) return;
    $fait = true;
    try {
        db()->exec("CREATE TABLE IF NOT EXISTS crm_doc_pdf (
            doc_id INT NOT NULL PRIMARY KEY,
            empreinte CHAR(40) NOT NULL,
            pdf LONGBLOB NOT NULL,
            pages INT NOT NULL DEFAULT 0,
            octets INT NOT NULL DEFAULT 0,
            moteur VARCHAR(40) NOT NULL DEFAULT '',
            cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    } catch (Throwable $e) { error_log('docpdf_schema: ' . $e->getMessage()); }
}

/** Le moteur disponible : ['type' => 'chromium'|'wk', 'bin' => chemin] ou null. */
function docpdf_moteur(): ?array
{
    static $m = false;
    if ($m !== false) return $m;
    $m = null;
    if (!function_exists('shell_exec')) return null;
    $qui = fn (string $c) => trim((string) @shell_exec('command -v ' . escapeshellarg($c) . ' 2>/dev/null'));
    $chromes = array_filter([getenv('CRM_CHROMIUM') ?: '', 'chromium', 'chromium-browser', 'google-chrome', 'google-chrome-stable']);
    foreach ($chromes as $c) {
        $p = ($c[0] === '/' && is_executable($c)) ? $c : $qui($c);
        if ($p !== '') return $m = ['type' => 'chromium', 'bin' => $p];
    }
    foreach (['/usr/local/bin/wkhtmltopdf', 'wkhtmltopdf'] as $c) {
        $p = ($c[0] === '/' && is_executable($c)) ? $c : $qui($c);
        if ($p === '') continue;
        // Seule la version « with patched qt » est headless et pose un pied de page.
        $v = (string) @shell_exec('timeout 10 ' . escapeshellarg($p) . ' --version 2>&1');
        if (stripos($v, 'patched qt') !== false) return $m = ['type' => 'wk', 'bin' => $p];
    }
    return null;
}

/** Les fichiers publics du CRM (logo, polices) : le dossier servi, à côté de l'API. */
function docpdf_public(): ?string
{
    foreach (array_filter([getenv('CRM_PUBLIC_DIR') ?: '', dirname(__DIR__, 2), dirname(__DIR__, 2) . '/public']) as $d) {
        if (is_file($d . '/img/logo.png')) return $d;
    }
    return null;
}

/**
 * Logo et polices du CRM (« https://…/crm/img/logo.png », « …/fonts/x.otf », « img/… »)
 * intégrés en data: — le moteur n'a rien à aller chercher (le serveur ne se joint pas
 * toujours par son adresse publique, mesuré pour le Cockpit).
 */
function docpdf_integrer(string $html): string
{
    $pub = docpdf_public();
    if ($pub === null) return $html;
    $mimes = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'svg' => 'image/svg+xml', 'webp' => 'image/webp',
              'otf' => 'font/otf', 'ttf' => 'font/ttf', 'woff' => 'font/woff', 'woff2' => 'font/woff2'];
    $cache = [];
    return (string) preg_replace_callback('#(?:(?:https?:)?//[^"\'()\s]+?/)?(?:crm/)?((?:img|fonts)/[A-Za-z0-9._-]+\.([a-z0-9]{2,5}))(?=["\')\s])#i',
        function ($m) use ($pub, $mimes, &$cache) {
            $f = $pub . '/' . $m[1];
            $ext = strtolower($m[2]);
            if (!isset($mimes[$ext]) || !is_file($f) || filesize($f) > 3 * 1024 * 1024) return $m[0];
            return $cache[$f] ??= 'data:' . $mimes[$ext] . ';base64,' . base64_encode((string) file_get_contents($f));
        }, $html);
}

/** Résout les variables CSS (--x: … ; var(--x, repli)) — wkhtmltopdf ne les connaît pas. */
function docpdf_variables_css(string $html): string
{
    $vars = [];
    if (preg_match_all('#<style[^>]*>(.*?)</style>#si', $html, $ss)) {
        foreach ($ss[1] as $css) {
            if (preg_match_all('#(--[A-Za-z0-9_-]+)\s*:\s*([^;{}]+)#', $css, $mm, PREG_SET_ORDER)) {
                foreach ($mm as $x) $vars[$x[1]] = trim($x[2]);
            }
        }
    }
    $re = '#var\(\s*(--[A-Za-z0-9_-]+)\s*(?:,\s*([^()]*(?:\([^()]*\))?[^()]*))?\)#';
    for ($i = 0; $i < 4 && preg_match($re, $html); $i++) {
        $html = (string) preg_replace_callback($re, fn ($m) => $vars[$m[1]] ?? trim($m[2] ?? ''), $html);
    }
    return $html;
}

/** calc(a * b), calc(a - b)… d'une même unité, et max(a, b) : évalués (WebKit ancien). */
function docpdf_calc(string $css): string
{
    $nombre = '(-?[0-9]*\.?[0-9]+)(mm|px|pt|cm|em|%)?';
    for ($i = 0; $i < 3; $i++) {
        $css = (string) preg_replace_callback('#calc\(\s*' . $nombre . '\s*([*/+-])\s*' . $nombre . '\s*\)#', function ($m) {
            [$a, $ua, $op, $b, $ub] = [(float) $m[1], $m[2] ?? '', $m[3], (float) $m[4], $m[5] ?? ''];
            $u = $ua !== '' ? $ua : $ub;
            if ($ua !== '' && $ub !== '' && $ua !== $ub) return $m[0];
            $r = match ($op) { '*' => $a * $b, '/' => ($b != 0 ? $a / $b : 0), '+' => $a + $b, default => $a - $b };
            return rtrim(rtrim(number_format($r, 3, '.', ''), '0'), '.') . $u;
        }, $css);
        $css = (string) preg_replace_callback('#max\(\s*' . $nombre . '\s*,\s*' . $nombre . '\s*\)#', function ($m) {
            if (($m[2] ?? '') !== ($m[4] ?? '') && ($m[2] ?? '') !== '' && ($m[4] ?? '') !== '') return $m[0];
            return ((float) $m[1] >= (float) $m[3] ? $m[1] : $m[3]) . (($m[2] ?? '') ?: ($m[4] ?? ''));
        }, $css);
    }
    return $css;
}

/** Le document s'ouvre-t-il sur une page de garde (DIP v40) ? */
function docpdf_a_couverture(string $html): bool
{
    return str_contains($html, 'class="dip-couv"');
}

/** Le pied « Paraphe des parties » (le premier du document) et le document sans lui. */
function docpdf_paraphe(string $html): array
{
    $re = '#<div class="doc-paraphe"[^>]*>.*?</table>\s*</div>#s';
    $p = preg_match($re, $html, $m) ? $m[0] : '';
    return [$p, (string) preg_replace($re, '', $html)];
}

/** La page de pied donnée à wkhtmltopdf : le paraphe (s'il y en a un) et « n / N ».
 *  $sansPremiere : le document s'ouvre sur une page de garde (DIP, `dip-couv`) — pas de cases de
 *  paraphe sur la page 1 (client, 5 nov. 2026 : « sans les signatures page de garde ») ; le n° reste. */
function docpdf_pied_html(string $paraphe, int $decalage = 0, int $total = 0, bool $sansPremiere = false, string $traduction = ''): string
{
    // $traduction : la ligne « Vertaling — … » d'un DIP traduit (dip_traduction.php), sur TOUTES les pages
    // (la page de garde aussi, même quand le paraphe y est masqué), au-dessus du paraphe / « n / N ».
    $ligne = $traduction !== '' ? '<div class="t">' . htmlspecialchars($traduction, ENT_QUOTES | ENT_HTML5, 'UTF-8') . '</div>' : '';
    return '<!doctype html><html><head><meta charset="utf-8"><style>'
        . 'html,body{margin:0;padding:0}body{padding:0 22mm 0 23.6mm;font:8pt/1.3 "DejaVu Sans",Arial,Helvetica,sans-serif;color:#555}'
        . '.l{display:table;width:100%}.c{display:table-cell;vertical-align:bottom}.n{text-align:right;color:#8A847C;font-size:7.5pt;white-space:nowrap;width:30mm}'
        . '.t{font-size:7pt;line-height:1.3;color:#8A847C;margin:0 0 1mm}'
        . '.doc-paraphe p{margin:0 0 1.2mm;font-size:8pt;color:#555}'
        . '.doc-paraphe table{border-collapse:collapse;font-size:6.5pt}'
        . '.doc-paraphe th,.doc-paraphe td{border:.25mm solid #000;width:32mm;padding:.5mm 1mm;text-align:center;font-weight:400;color:#808080}'
        . '.doc-paraphe td{height:7.8mm}'
        . '</style><script>function n(){var v={},q=document.location.search.substring(1).split("&");'
        . 'for(var i in q){var z=q[i].split("=",2);v[z[0]]=decodeURIComponent(z[1]||"")}'
        . 'var e=document.getElementById("pg");if(e)e.textContent=(v.page?(parseInt(v.page,10)+' . $decalage . '):"")+" / "+(' . ($total > 0 ? $total : '(v.topage||"")') . ');'
        . ($sansPremiere ? 'if(v.page==="1"){var p=document.getElementById("par");if(p)p.style.visibility="hidden"}' : '') . '}</script></head>'
        . '<body onload="n()">' . $ligne . '<div class="l"><div class="c" id="par">' . $paraphe . '</div><div class="c n"><span id="pg"></span></div></div></body></html>';
}

/**
 * Sauts de page des documents du Registre légal (DIP, annexes, contrat — le corps porte
 * `class="dip"`). Client, 5 nov. 2026 (DIP généré relu : 206 pages, dont des dizaines presque
 * vides) : les réglages « saut de page avant chaque chapitre (H2) / sous-chapitre (H3) » de la
 * mise en page (`#doc-breaks`) ouvraient une page neuve pour chaque petite section du DIP
 * (« A - … », « B - … ») et chaque article du contrat, et laissaient « CHAPITRE I » seul sur sa
 * page (le titre suivant, un H2 aussi, repartait sur une autre). Pour ces documents, seuls les
 * GRANDS titres ouvrent une page : « CHAPITRE … » / « HOOFDSTUK … », les parties du contrat
 * (« I. DÉFINITIONS… », « IV. CONDITIONS PARTICULIÈRES… ») et ses annexes (« ANNEXE 14 : … ») —
 * jamais le premier titre du document. Ailleurs, un titre qui suit immédiatement un autre titre
 * ne repart plus sur une nouvelle page. Rien n'est réécrit dans le texte.
 */
function docpdf_sauts(string $html): string
{
    $css = '.doc-body h1+h2,.doc-body h2+h2,.doc-body h1+h3,.doc-body h2+h3,.doc-body h3+h3'
        . '{break-before:auto!important;page-break-before:auto!important}';
    $p = strpos($html, 'class="dip"');
    if ($p !== false) {
        $css .= '.doc-body .dip h2,.doc-body .dip h3{break-before:auto!important;page-break-before:auto!important}'
            . '.doc-body .dip h2.dip-chap{break-before:page!important;page-break-before:always!important}';
        $html = (string) preg_replace_callback('#<h2(\s[^>]*)?>(.*?)</h2>#su', function ($m) {
            $t = trim(html_entity_decode(strip_tags($m[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if (!preg_match('#^(CHAPITRE|HOOFDSTUK|ANNEXE|BIJLAGE)\b|^[IVX]+\.\s#u', $t)) return $m[0];
            return '<h2 class="dip-chap"' . preg_replace('#\sclass="[^"]*"#', '', (string) ($m[1] ?? '')) . '>' . $m[2] . '</h2>';
        }, $html);
        // Le premier grand titre d'un document ne pousse pas une page blanche devant lui :
        // seul celui qui suit du contenu garde son saut.
        $debut = strpos($html, 'class="dip"');
        $prem = strpos($html, '<h2 class="dip-chap"', (int) $debut);
        if ($prem !== false) {
            $avant = substr($html, (int) $debut, $prem - (int) $debut);
            if (!preg_match('#</(p|table|ul|ol|li|section)>#i', $avant)) {
                $html = substr_replace($html, '<h2', $prem, strlen('<h2 class="dip-chap"'));
            }
        }
    }
    $style = '<style id="doc-sauts">' . $css . '</style>';
    return stripos($html, '</head>') !== false ? (string) preg_replace('#</head>#i', $style . '</head>', $html, 1) : $style . $html;
}

/**
 * Garder un titre ou une annonce (« Le Candidat : ») avec ce qui le suit — wkhtmltopdf ignore
 * `page-break-after: avoid` : « Le Candidat : » finissait seul en bas de la page 1, sa liste sur
 * la page 2. Dans un document du Registre légal, une suite de titres / annonces et le premier bloc
 * qui la suit (un paragraphe, le premier point d'une liste, un petit tableau) sont mis dans un
 * cadre insécable. Un paragraphe très long ou un grand tableau n'est pas retenu (il laisserait un
 * grand blanc) : le titre reste alors à sa place.
 */
function docpdf_garde(string $html): string
{
    if (!str_contains($html, 'class="dip"')) return $html;
    $tete = '(?:<h[1-4]\b[^>]*>.*?</h[1-4]>|<p class="dip-(?:intro|l3)"[^>]*>.*?</p>)';
    $re = '#((?:' . $tete . '\s*)+)(<p\b[^>]*>.*?</p>|<(ul|ol)\b([^>]*)>(\s*<li\b[^>]*>.*?</li>)|<table\b.*?</table>)#su';
    $r = preg_replace_callback($re, function ($m) {
        $tetes = $m[1];
        $bloc = $m[2];
        $ouvre = '<div class="dip-garde" style="page-break-inside:avoid;break-inside:avoid">';
        // Un titre de grand chapitre garde son saut de page : sur le cadre, plus sur le titre.
        if (str_starts_with(ltrim($tetes), '<h2 class="dip-chap"')) {
            $ouvre = '<div class="dip-garde" style="page-break-inside:avoid;break-inside:avoid;page-break-before:always;break-before:page">';
            $tetes = (string) preg_replace('#^(\s*)<h2 class="dip-chap"#', '$1<h2', $tetes, 1);
        }
        if (($m[3] ?? '') !== '') {
            $balise = $m[3];
            $attr = (string) ($m[4] ?? '');
            if (preg_match('#\sstyle=#i', $attr)) return $m[0];
            $suite = '';
            if ($balise === 'ol') {
                $debut = preg_match('#\sstart="(\d+)"#i', $attr, $s) ? (int) $s[1] : 1;
                $attr2 = (string) preg_replace('#\sstart="\d+"#i', '', $attr) . ' start="' . ($debut + 1) . '"';
            } else {
                $attr2 = $attr;
            }
            $suite = '<' . $balise . $attr2 . ' style="margin-top:0">';
            return $ouvre . $tetes . '<' . $balise . $attr . ' style="margin-bottom:0">' . $m[5] . '</' . $balise . '></div>' . $suite;
        }
        $texte = strip_tags($bloc);
        if (str_starts_with($bloc, '<table')) {
            if (substr_count(strtolower($bloc), '<tr') > 8) return $m[0];
        } elseif (mb_strlen($texte) > 1100) {
            return $m[0];
        }
        return $ouvre . $tetes . $bloc . '</div>';
    }, $html);
    return is_string($r) ? $r : $html;
}

/**
 * Un filet en couleur TRANSPARENTE (« border: … rgba(35,34,32,.14) ») : ce WebKit garde son
 * opacité pour l'image dessinée juste après — le logo de l'en-tête, tracé après le filet sous
 * l'en-tête, sortait à 14 % (presque effacé sur la page 1 du DIP, 5 nov. 2026). Les couleurs
 * rgba() des bordures deviennent la couleur opaque qu'elles donnent sur fond blanc (même rendu).
 */
function docpdf_bords_opaques(string $css): string
{
    return (string) preg_replace_callback('#((?:border|outline)(?:-[a-z]+)*\s*:[^;}]*?)rgba\(\s*([\d.]+)\s*,\s*([\d.]+)\s*,\s*([\d.]+)\s*,\s*([\d.]+)\s*\)#i', function ($m) {
        $a = max(0.0, min(1.0, (float) $m[5]));
        $hex = '#';
        foreach ([$m[2], $m[3], $m[4]] as $c) $hex .= sprintf('%02X', (int) round(255 - (255 - min(255.0, (float) $c)) * $a));
        return $m[1] . $hex;
    }, $css);
}

/**
 * La version « papier » d'un document pour wkhtmltopdf : même texte, même charte, ce que
 * ce WebKit sait lire. Rien n'est réécrit dans le contenu ; seuls les styles de la page
 * (variables, flexbox, calc, pied fixe) sont traduits ou neutralisés.
 */
function docpdf_papier(string $html): array
{
    [$paraphe, $html] = docpdf_paraphe($html);
    [$traduction, $html] = dipt_pied($html);
    $html = docpdf_garde($html);
    // Les styles propres à Chromium (n° de page @page, pied fixe) : le pied de wkhtmltopdf les remplace.
    $html = (string) preg_replace('#<style id="doc-(numeros|paraphe)">.*?</style>#s', '', $html);
    $html = docpdf_variables_css($html);
    $html = (string) preg_replace_callback('#<style([^>]*)>(.*?)</style>#si', function ($m) {
        $css = docpdf_calc($m[2]);
        // flexbox → l'ancienne syntaxe (-webkit-box), à côté de la nouvelle.
        $css = (string) preg_replace('#display\s*:\s*flex\b#', 'display:-webkit-box;display:flex', $css);
        $css = (string) preg_replace('#justify-content\s*:\s*space-between#', '-webkit-box-pack:justify;justify-content:space-between', $css);
        $css = (string) preg_replace('#flex-direction\s*:\s*column#', '-webkit-box-orient:vertical;flex-direction:column', $css);
        // « background: url(…) left center/contain no-repeat » : la taille à part.
        $css = (string) preg_replace('#background\s*:\s*(url\([^)]*\))\s*([^;/}]*)/\s*(contain|cover|[0-9.]+[a-z%]*)\s*([^;}]*)#', 'background:$1 $2 $4;-webkit-background-size:$3;background-size:$3', $css);
        return '<style' . $m[1] . '>' . docpdf_bords_opaques($css) . '</style>';
    }, $html);
    $html = (string) preg_replace_callback('#\sstyle="([^"]*)"#i', fn ($m) => ' style="' . docpdf_bords_opaques($m[1]) . '"', $html);
    $papier = '<style id="doc-papier">'
        . 'html,body{margin:0!important;padding:0!important;background:#fff!important}'
        . 'body.doc-desk{display:block!important}'
        . '.doc-page{display:block!important;width:auto!important;min-height:0!important;height:auto!important;box-shadow:none!important;margin:0!important;padding-top:0!important;padding-bottom:0!important;page-break-after:always}'
        . '.doc-page:last-child{page-break-after:auto}'
        . '.doc-spacer{display:none!important}'
        . '.doc-head{display:-webkit-box!important;-webkit-box-pack:justify;-webkit-box-align:start}'
        . '.doc-head__logo{background-repeat:no-repeat!important;background-size:contain!important;-webkit-box-flex:0}'
        . 'h1,h2,h3,h4,h5,.doc-title{page-break-after:avoid;page-break-inside:avoid}'
        . 'tr,li,img,svg,figure{page-break-inside:avoid}'
        . 'thead{display:table-header-group}'
        . '*{-webkit-print-color-adjust:exact}'
        . '</style>';
    $html = stripos($html, '</head>') !== false ? (string) preg_replace('#</head>#i', $papier . '</head>', $html, 1) : $papier . $html;
    // Un SVG intégré (la carte de l'annexe 1) : ce WebKit ne le dessine pas dans la page. Il
    // devient une IMAGE SVG (data:), à la largeur utile de la page et à ses proportions.
    $html = (string) preg_replace_callback('#<svg\b([^>]*)>(.*?)</svg>#si', function ($m) {
        $a = $m[1];
        if (!preg_match('#viewBox="\s*[\d.-]+\s+[\d.-]+\s+([\d.]+)\s+([\d.]+)\s*"#i', $a, $vb)) return $m[0];
        $l = 160; $h = round($l * (float) $vb[2] / max(1, (float) $vb[1]), 1);
        $style = preg_match('#\sstyle="([^"]*)"#i', $a, $st) ? (string) preg_replace('#(max-height|display)\s*:[^;]*;?#i', '', $st[1]) : '';
        $titre = preg_match('#aria-label="([^"]*)"#i', $a, $al) ? $al[1] : '';
        $a = (string) preg_replace('#\s(width|height|style|role|aria-label)="[^"]*"#i', '', $a);
        if (!preg_match('#xmlns=#', $a)) $a .= ' xmlns="http://www.w3.org/2000/svg"';
        $svg = '<?xml version="1.0" encoding="UTF-8"?><svg' . $a . ' width="' . $l . 'mm" height="' . $h . 'mm">' . $m[2] . '</svg>';
        return '<img alt="' . $titre . '" src="data:image/svg+xml;base64,' . base64_encode($svg) . '" style="display:block;width:' . $l . 'mm;height:' . $h . 'mm;' . $style . '">';
    }, $html);
    // Logo et polices intégrés APRÈS les variables : un « data:image/png;base64 » contient un
    // « ; » qui couperait la déclaration --logo.
    $html = docpdf_integrer($html);
    return ['html' => $html, 'pied' => docpdf_pied_html($paraphe, 0, 0, docpdf_a_couverture($html), $traduction), 'paraphe' => $paraphe !== ''];
}

/**
 * Chromium (sans `--footer-html`) : la ligne de traduction du DIP (`<p class="doc-traduction-pied">`) se
 * répète en bas de CHAQUE feuille, comme le paraphe — position fixe, juste au-dessus de lui s'il y en a un.
 * Un seul marqueur par impression (le premier) ; sans marqueur, le HTML ne change pas.
 */
function docpdf_pied_traduction(string $html): string
{
    if (!str_contains($html, DIPT_PIED_CLASSE)) return $html;
    $n = 0;
    $re = '#<p\s[^>]*class="(?:[^"]*\s)?' . preg_quote(DIPT_PIED_CLASSE, '#') . '(?:\s[^"]*)?"[^>]*>.*?</p>#su';
    $html = (string) preg_replace_callback($re, fn ($m) => $n++ ? '' : $m[0], $html);
    $bas = str_contains($html, 'class="doc-paraphe"') ? '17mm' : '9mm';
    $css = '<style id="doc-traduction">p.' . DIPT_PIED_CLASSE . '{margin:0;font:7pt/1.3 -apple-system,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;color:#8A847C}'
        . '@media print{p.' . DIPT_PIED_CLASSE . '{position:fixed;left:var(--doc-pad-x,22mm);right:var(--doc-pad-x,22mm);bottom:' . $bas . ';background:#fff}}</style>';
    return stripos($html, '</head>') !== false ? (string) preg_replace('#</head>#i', $css . '</head>', $html, 1) : $css . $html;
}

/** Chromium : le document tel quel (il lit tout notre CSS : @page, n° de page, pied fixe). */
function docpdf_chromium(string $bin, string $fichier, string $sortie, string &$msg): void
{
    $profil = sys_get_temp_dir() . '/docpdf-' . getmypid() . '-' . substr(sha1($fichier), 0, 8);
    $cmd = 'timeout ' . DOCPDF_DELAI . ' ' . escapeshellarg($bin)
        . ' --headless=new --disable-gpu --no-sandbox --disable-dev-shm-usage --no-first-run --no-default-browser-check'
        . ' --no-pdf-header-footer --disable-javascript --run-all-compositor-stages-before-draw --virtual-time-budget=2000'
        . ' --user-data-dir=' . escapeshellarg($profil) . ' --print-to-pdf=' . escapeshellarg($sortie)
        . ' ' . escapeshellarg('file://' . $fichier) . ' 2>&1';
    $msg = (string) @shell_exec($cmd);
    @shell_exec('rm -rf ' . escapeshellarg($profil));
}

/**
 * Le PDF de documents (un ou plusieurs, un seul fichier). null + $err si aucun moteur
 * ne rend. $html : un HTML ou une liste (le dossier : DIP puis annexes, chacun repart à
 * une nouvelle page).
 */
/** $num : ['decalage' => n, 'total' => N] — « n / N » d'un morceau dans un dossier plus grand
 *  (wkhtmltopdf ; les fichiers des annexes s'intercalent entre les morceaux). */
function docpdf_rendre(string|array $html, ?string &$err = null, ?string &$moteur = null, array $num = []): ?string
{
    $err = null;
    $m = docpdf_moteur();
    if ($m === null) { $err = 'Aucun moteur PDF sur le serveur (wkhtmltopdf « patched qt » ou Chromium).'; return null; }
    $moteur = $m['type'] === 'wk' ? 'wkhtmltopdf' : 'chromium';
    $docs = array_map('docpdf_sauts', is_array($html) ? array_values($html) : [$html]);
    $tmp = [];
    $sortie = tempnam(sys_get_temp_dir(), 'docpdf') . '.pdf';
    $msg = '';
    try {
        if ($m['type'] === 'chromium') {
            $un = count($docs) > 1 ? docpdf_fusionner($docs) : $docs[0];
            $un = docpdf_pied_traduction($un);
            $f = tempnam(sys_get_temp_dir(), 'docpdf') . '.html';
            file_put_contents($f, docpdf_integrer($un));
            $tmp[] = $f;
            docpdf_chromium($m['bin'], $f, $sortie, $msg);
        } else {
            $pieds = [];
            $pages = [];
            foreach ($docs as $h) {
                $p = docpdf_papier($h);
                $f = tempnam(sys_get_temp_dir(), 'docpdf') . '.html';
                file_put_contents($f, $p['html']);
                $tmp[] = $f;
                $pages[] = $f;
                $pieds[] = $p['pied'];
            }
            // Un seul pied pour tout le fichier : celui du premier document qui porte un « Paraphe des
            // parties » (la page de garde du DIP n'en a pas : le pied vient du DIP, masqué sur sa
            // page) ; « n / N » compte tout le fichier.
            $ref = 0;
            foreach ($docs as $i => $h) if (docpdf_paraphe($h)[0] !== '') { $ref = $i; break; }
            $couv = docpdf_a_couverture($docs[0]) && (int) ($num['decalage'] ?? 0) === 0;
            // La ligne de traduction : celle du premier document qui en porte une (même pied pour tout le fichier).
            $trad = '';
            foreach ($docs as $h) if (($trad = dipt_pied($h)[0]) !== '') break;
            $pied = tempnam(sys_get_temp_dir(), 'docpdf') . '.html';
            file_put_contents($pied, ($num || $ref > 0 || $couv || $trad !== '')
                ? docpdf_pied_html(docpdf_paraphe($docs[$ref])[0], (int) ($num['decalage'] ?? 0), (int) ($num['total'] ?? 0), $couv, $trad)
                : $pieds[0]);
            $tmp[] = $pied;
            $bas = (docpdf_paraphe($docs[$ref])[0] !== '' ? 32 : 14) + ($trad !== '' ? 4 : 0);
            // Options globales, puis chaque page avec SES options (un pied par objet : wkhtmltopdf
            // ne reporte pas les options de page d'un objet à l'autre).
            $cmd = 'timeout ' . DOCPDF_DELAI . ' ' . escapeshellarg($m['bin'])
                . ' --quiet --page-size A4 --disable-smart-shrinking --dpi 96 --image-quality 92'
                . ' --margin-top 14mm --margin-bottom ' . $bas . 'mm --margin-left 0 --margin-right 0';
            $parPage = ' --print-media-type --enable-local-file-access --encoding utf-8'
                . ' --footer-html ' . escapeshellarg($pied) . ' --footer-spacing 4';
            foreach ($pages as $f) $cmd .= ' page ' . escapeshellarg($f) . $parPage;
            $cmd .= ' ' . escapeshellarg($sortie) . ' 2>&1';
            $msg = (string) @shell_exec($cmd);
        }
        $pdf = is_file($sortie) ? (string) file_get_contents($sortie) : '';
        if ($pdf === '') { $err = 'Le moteur PDF n’a rien produit' . (trim($msg) !== '' ? ' : ' . mb_substr(preg_replace('/\s+/', ' ', trim($msg)), 0, 240) : '.'); return null; }
        return $pdf;
    } finally {
        foreach ($tmp as $f) @unlink($f);
        @unlink($sortie);
    }
}

/** docpdf_rendre + double contrôle : un rendu dont une page ne se dessine pas est refait une fois. */
function docpdf_rendre_sain(string|array $html, ?string &$err = null, array &$info = [], array $num = []): ?string
{
    $moteur = null;
    $pdf = docpdf_rendre($html, $err, $moteur, $num);
    if ($pdf === null) return null;
    $c = docpdf_controle($pdf);
    if ($c['ok']) return $pdf;
    error_log('docpdf: rendu abîmé (' . $c['err'] . ') — rendu refait');
    $pdf2 = docpdf_rendre($html, $err, $moteur, $num);
    if ($pdf2 !== null && docpdf_controle($pdf2)['ok']) return $pdf2;
    $c = docpdf_controle($pdf2 ?? $pdf, true);
    $info['controle'] = trim(($info['controle'] ?? '') . ' Page(s) ' . ($c['abimees'] ? implode(', ', $c['abimees']) : '?') . ' : ' . $c['err']);
    return $pdf2 ?? $pdf;
}

/** Plusieurs documents (chacun avec sa mise en page) en un HTML : l'en-tête du premier,
 *  le corps de chacun, un saut de page entre eux, un seul pied « Paraphe des parties ». */
function docpdf_fusionner(array $docs): string
{
    $tete = preg_match('#<head[^>]*>.*?</head>#si', $docs[0], $m) ? $m[0] : '<head><meta charset="utf-8"></head>';
    $n = 0;
    $corps = array_map(function ($h) use (&$n) {
        $c = preg_match('#<body[^>]*>(.*)</body>#si', $h, $m) ? $m[1] : $h;
        return (string) preg_replace_callback('#<div class="doc-paraphe"[^>]*>.*?</table>\s*</div>#s', fn ($x) => $n++ ? '' : $x[0], $c);
    }, $docs);
    $classe = preg_match('#<body([^>]*)>#i', $docs[0], $m) ? $m[1] : '';
    return '<!doctype html><html lang="fr">' . $tete . '<body' . $classe . '>'
        . implode('<div style="break-before:page;page-break-before:always"></div>', $corps) . '</body></html>';
}

/**
 * Outil qui met plusieurs PDF bout à bout (les fichiers joints aux annexes du DIP : certificats
 * de marque, bilans, étude de marché). pdfunite (poppler, déjà là pour pdfinfo), sinon qpdf,
 * sinon Ghostscript. CRM_PDFUNITE pour un autre chemin (essais locaux).
 */
function docpdf_outil_fusion(): ?array
{
    $env = getenv('CRM_PDFUNITE');
    if ($env && is_executable($env)) return ['pdfunite', $env];
    foreach (['pdfunite', 'qpdf', 'gs'] as $c) {
        $p = trim((string) @shell_exec('command -v ' . escapeshellarg($c) . ' 2>/dev/null'));
        if ($p !== '') return [$c, $p];
    }
    return null;
}

/** Plusieurs PDF (contenus) en un seul, dans l'ordre. */
function docpdf_unir(array $pdfs, ?string &$err = null, string $outil = ''): ?string
{
    $pdfs = array_values(array_filter($pdfs, fn ($p) => is_string($p) && $p !== ''));
    if (count($pdfs) === 1) return $pdfs[0];
    $o = docpdf_outil_fusion();
    if ($outil !== '') {
        $p = trim((string) @shell_exec('command -v ' . escapeshellarg($outil) . ' 2>/dev/null'));
        if ($p === '') return null;
        $o = [$outil, $p];
    }
    if (!$o) { $err = 'Aucun outil pour assembler des PDF sur le serveur (pdfunite, qpdf ou gs).'; return null; }
    $tmp = [];
    $sortie = tempnam(sys_get_temp_dir(), 'docpdfu') . '.pdf';
    try {
        foreach ($pdfs as $p) { $f = tempnam(sys_get_temp_dir(), 'docpdfu') . '.pdf'; file_put_contents($f, $p); $tmp[] = $f; }
        $args = implode(' ', array_map('escapeshellarg', $tmp));
        $cmd = match ($o[0]) {
            'qpdf' => escapeshellarg($o[1]) . ' --empty --pages ' . $args . ' -- ' . escapeshellarg($sortie),
            'gs' => escapeshellarg($o[1]) . ' -q -dNOPAUSE -dBATCH -dSAFER -sDEVICE=pdfwrite -sOutputFile=' . escapeshellarg($sortie) . ' ' . $args,
            default => escapeshellarg($o[1]) . ' ' . $args . ' ' . escapeshellarg($sortie),
        };
        $msg = (string) @shell_exec('timeout ' . DOCPDF_DELAI . ' ' . $cmd . ' 2>&1');
        $pdf = is_file($sortie) ? (string) file_get_contents($sortie) : '';
        if ($pdf === '' || !str_starts_with($pdf, '%PDF-')) { $err = 'Assemblage des PDF impossible (' . $o[0] . ')' . (trim($msg) !== '' ? ' : ' . mb_substr(preg_replace('/\s+/', ' ', trim($msg)), 0, 200) : '.'); return null; }
        return $pdf;
    } finally {
        foreach ($tmp as $f) @unlink($f);
        @unlink($sortie);
    }
}

/* ── « Annexe n° N » sur chaque page d'un fichier joint (client, 1er nov. 2026 : « mettre sur les
 * PDF la mention annexe n° xx ») ─────────────────────────────────────────────────────────────
 * Une étiquette (cadre blanc, filet et texte bordeaux) en haut à droite de chaque page des fichiers
 * joints aux annexes (certificats, bilans, pré-étude du Scouting, annexes du contrat). Deux
 * méthodes, la meilleure disponible : qpdf (--overlay : le fichier reste du vrai texte), sinon
 * pdftoppm (poppler, déjà là pour pdfinfo) — chaque page devient une image à 150 ppp, le prix
 * d'un fichier plus lourd et non sélectionnable. Aucune des deux : le fichier part tel quel
 * (journal). Résultat gardé dans le dossier temporaire (même fichier + même mention = même PDF).
 * CRM_TAMPON=qpdf|raster|aucun force la méthode (essais). */

function docpdf_tampon_outil(): ?array
{
    $force = getenv('CRM_TAMPON') ?: '';
    if ($force === 'aucun') return null;
    $q = trim((string) @shell_exec('command -v qpdf 2>/dev/null'));
    $r = trim((string) @shell_exec('command -v pdftoppm 2>/dev/null'));
    if ($force === 'raster') return $r !== '' ? ['raster', $r] : null;
    if ($q !== '') return ['qpdf', $q];
    if ($r !== '') return ['raster', $r];
    return null;
}

/** Les pages d'un fichier PDF : [largeur, hauteur, rotation] en points (pdfinfo). */
function docpdf_pages_info(string $fichier): array
{
    $bin = trim((string) @shell_exec('command -v pdfinfo 2>/dev/null'));
    if ($bin === '') return [];
    $o = (string) @shell_exec('timeout 30 ' . escapeshellarg($bin) . ' -f 1 -l 2000 ' . escapeshellarg($fichier) . ' 2>/dev/null');
    $pages = [];
    if (preg_match_all('/^Page\s+(\d+)\s+size:\s+([\d.]+)\s+x\s+([\d.]+)/m', $o, $m, PREG_SET_ORDER)) {
        foreach ($m as $x) $pages[(int) $x[1]] = [(float) $x[2], (float) $x[3], 0];
    }
    if (preg_match_all('/^Page\s+(\d+)\s+rot:\s+(\d+)/m', $o, $m, PREG_SET_ORDER)) {
        foreach ($m as $x) if (isset($pages[(int) $x[1]])) $pages[(int) $x[1]][2] = ((int) $x[2]) % 360;
    }
    ksort($pages);
    return array_values($pages);
}

/** Le dessin de l'étiquette (opérateurs PDF) pour une page affichée de W × H points. */
function docpdf_tampon_dessin(string $texte, float $W, float $H): string
{
    $t = (string) @iconv('UTF-8', 'Windows-1252//TRANSLIT', $texte);
    $t = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $t);
    $taille = 8.5;
    $larg = 0;
    foreach (str_split((string) @iconv('UTF-8', 'Windows-1252//TRANSLIT', $texte)) as $c) {
        $larg += ctype_upper($c) || ctype_digit($c) ? 0.66 : ($c === ' ' || $c === '.' || $c === "\xB7" ? 0.29 : 0.55);
    }
    $larg *= $taille;
    $bw = $larg + 14; $bh = 17; $r = 3.5;
    $x = $W - 28 - $bw; $y = $H - 12 - $bh;
    $k = 0.5523 * $r;
    $f = fn ($v) => rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.');
    // cadre aux coins arrondis
    $path = sprintf('%s %s m %s %s l %s %s %s %s %s %s c %s %s l %s %s %s %s %s %s c %s %s l %s %s %s %s %s %s c %s %s l %s %s %s %s %s %s c h',
        $f($x + $r), $f($y), $f($x + $bw - $r), $f($y),
        $f($x + $bw - $r + $k), $f($y), $f($x + $bw), $f($y + $r - $k), $f($x + $bw), $f($y + $r),
        $f($x + $bw), $f($y + $bh - $r),
        $f($x + $bw), $f($y + $bh - $r + $k), $f($x + $bw - $r + $k), $f($y + $bh), $f($x + $bw - $r), $f($y + $bh),
        $f($x + $r), $f($y + $bh),
        $f($x + $r - $k), $f($y + $bh), $f($x), $f($y + $bh - $r + $k), $f($x), $f($y + $bh - $r),
        $f($x), $f($y + $r),
        $f($x), $f($y + $r - $k), $f($x + $r - $k), $f($y), $f($x + $r), $f($y));
    return "q 1 1 1 rg 0.553 0.114 0.173 RG 0.8 w $path B "
        . 'BT /FT ' . $f($taille) . ' Tf 0.553 0.114 0.173 rg ' . $f($x + 7) . ' ' . $f($y + 5.6) . " Td ($t) Tj ET Q\n";
}

/** Un PDF minimal écrit à la main : pages [W, H, contenu, image?] (image = JPEG pleine page). */
function docpdf_pdf_simple(array $pages): string
{
    $objs = [];  // n° => corps
    $objs[1] = '<< /Type /Catalog /Pages 2 0 R >>';
    $objs[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
    $kids = [];
    $n = 4;
    foreach ($pages as $p) {
        [$W, $H, $contenu] = $p;
        $res = '/Font << /FT 3 0 R >>';
        if (!empty($p[3])) {
            [$jpeg, $iw, $ih, $gris] = $p[3];
            $img = $n++;
            $objs[$img] = ['<< /Type /XObject /Subtype /Image /Width ' . $iw . ' /Height ' . $ih . ' /ColorSpace /' . ($gris ? 'DeviceGray' : 'DeviceRGB')
                . ' /BitsPerComponent 8 /Filter /DCTDecode /Length ' . strlen($jpeg) . ' >>', $jpeg];
            $res .= ' /XObject << /Im ' . $img . ' 0 R >>';
            $contenu = 'q ' . $W . ' 0 0 ' . $H . " 0 0 cm /Im Do Q\n" . $contenu;
        }
        $c = $n++;
        $objs[$c] = ['<< /Length ' . strlen($contenu) . ' >>', $contenu];
        $pg = $n++;
        $objs[$pg] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' . $W . ' ' . $H . '] /Resources << ' . $res . ' >> /Contents ' . $c . ' 0 R >>';
        $kids[] = $pg . ' 0 R';
    }
    $objs[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($kids) . ' >>';
    ksort($objs);
    $out = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
    $pos = [];
    foreach ($objs as $i => $o) {
        $pos[$i] = strlen($out);
        $out .= $i . " 0 obj\n" . (is_array($o) ? $o[0] . "\nstream\n" . $o[1] . "\nendstream" : $o) . "\nendobj\n";
    }
    $xref = strlen($out);
    $max = max(array_keys($objs));
    $out .= "xref\n0 " . ($max + 1) . "\n0000000000 65535 f \n";
    for ($i = 1; $i <= $max; $i++) $out .= isset($pos[$i]) ? sprintf("%010d 00000 n \n", $pos[$i]) : "0000000000 65535 f \n";
    return $out . "trailer\n<< /Size " . ($max + 1) . " /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n";
}

/** Le PDF avec « $texte » en haut à droite de chaque page ; le fichier d'origine si rien ne marche. */
function docpdf_tampon(string $pdf, string $texte, ?string &$methode = null): string
{
    $methode = '';
    $texte = trim($texte);
    if ($texte === '' || !str_starts_with($pdf, '%PDF-')) return $pdf;
    $o = docpdf_tampon_outil();
    if (!$o) { error_log('docpdf: tampon « ' . $texte . ' » impossible — ni qpdf ni pdftoppm sur le serveur'); return $pdf; }
    // v2 : le résultat est DESSINÉ avant d'être gardé (un tampon abîmé ne ressert plus)
    $cache = sys_get_temp_dir() . '/crm-tampon-v2-' . sha1($o[0] . "\0" . $texte . "\0" . $pdf) . '.pdf';
    if (is_file($cache) && filesize($cache) > 0) { $methode = $o[0]; return (string) file_get_contents($cache); }
    $in = tempnam(sys_get_temp_dir(), 'tamp') . '.pdf';
    $tmp = [$in];
    file_put_contents($in, $pdf);
    try {
        $pages = docpdf_pages_info($in);
        if (!$pages) return $pdf;
        $res = '';
        if ($o[0] === 'qpdf') {
            // une page de tampon par page du fichier, à sa taille AFFICHÉE (qpdf redresse la rotation)
            $tp = [];
            foreach ($pages as [$w, $h, $rot]) {
                [$W, $H] = in_array($rot, [90, 270], true) ? [$h, $w] : [$w, $h];
                $tp[] = [$W, $H, docpdf_tampon_dessin($texte, $W, $H)];
            }
            $st = tempnam(sys_get_temp_dir(), 'tamp') . '.pdf';
            $out = tempnam(sys_get_temp_dir(), 'tamp') . '.pdf';
            $tmp[] = $st; $tmp[] = $out;
            file_put_contents($st, docpdf_pdf_simple($tp));
            @shell_exec('timeout 60 ' . escapeshellarg($o[1]) . ' --warning-exit-0 ' . escapeshellarg($in) . ' --overlay ' . escapeshellarg($st) . ' -- ' . escapeshellarg($out) . ' 2>&1');
            $res = is_file($out) ? (string) file_get_contents($out) : '';
        } else {
            $dir = sys_get_temp_dir() . '/tamp-' . bin2hex(random_bytes(6));
            @mkdir($dir);
            @shell_exec('timeout 120 ' . escapeshellarg($o[1]) . ' -r 150 -jpeg -jpegopt quality=82 ' . escapeshellarg($in) . ' ' . escapeshellarg($dir . '/p') . ' 2>&1');
            $imgs = glob($dir . '/p*.jpg') ?: [];
            natsort($imgs);
            $pp = [];
            foreach (array_values($imgs) as $i => $f) {
                $g = @getimagesize($f);
                $jpeg = (string) file_get_contents($f);
                @unlink($f);
                if (!$g || $jpeg === '') continue;
                // taille affichée de la page : celle de pdfinfo (rotation comprise), sinon l'image à 150 ppp
                [$w, $h, $rot] = $pages[$i] ?? [$g[0] * 72 / 150, $g[1] * 72 / 150, 0];
                [$W, $H] = in_array($rot, [90, 270], true) ? [$h, $w] : [$w, $h];
                $W = round($W, 2); $H = round($H, 2);
                $pp[] = [$W, $H, docpdf_tampon_dessin($texte, $W, $H), [$jpeg, $g[0], $g[1], ($g['channels'] ?? 3) === 1]];
            }
            @rmdir($dir);
            if (count($pp) === count($pages)) $res = docpdf_pdf_simple($pp);
        }
        if ($res === '' || !str_starts_with($res, '%PDF-') || !docpdf_pdf_sain($res)) {
            error_log('docpdf: tampon « ' . $texte . ' » impossible (' . $o[0] . ') — fichier joint tel quel');
            return $pdf;
        }
        @file_put_contents($cache, $res);
        $methode = $o[0];
        return $res;
    } finally {
        foreach ($tmp as $f) @unlink($f);
    }
}

/** Un fichier joint se lit-il comme PDF ? (pdfinfo s'il existe ; sinon on le croit sur parole.) */
function docpdf_pdf_lisible(string $pdf): bool
{
    if (!str_starts_with($pdf, '%PDF-')) return false;
    $bin = trim((string) @shell_exec('command -v pdfinfo 2>/dev/null'));
    if ($bin === '') return true;
    $f = tempnam(sys_get_temp_dir(), 'docpdfl') . '.pdf';
    file_put_contents($f, $pdf);
    $o = (string) @shell_exec('timeout 20 ' . escapeshellarg($bin) . ' ' . escapeshellarg($f) . ' 2>/dev/null');
    @unlink($f);
    return (bool) preg_match('/^Pages:\s+[1-9]/m', $o);
}

/** Nombre de pages d'un PDF (pdfinfo s'il existe : les PDF venus d'ailleurs compressent leurs objets). */
function docpdf_nb_pages(string $pdf): int
{
    $bin = trim((string) @shell_exec('command -v pdfinfo 2>/dev/null'));
    if ($bin !== '') {
        $f = tempnam(sys_get_temp_dir(), 'docpdfp') . '.pdf';
        file_put_contents($f, $pdf);
        $o = (string) @shell_exec('timeout 20 ' . escapeshellarg($bin) . ' ' . escapeshellarg($f) . ' 2>/dev/null');
        @unlink($f);
        if (preg_match('/^Pages:\s+(\d+)/m', $o, $m)) return (int) $m[1];
    }
    if (preg_match_all('#/Type\s*/Page(?!s)#', $pdf) > 0) return preg_match_all('#/Type\s*/Page(?!s)#', $pdf);
    return preg_match('#/Count\s+(\d+)#', $pdf, $m) ? (int) $m[1] : 1;
}

/* ── Double contrôle des pages (client, 5 nov. 2026 : « il y a une page corrompue dans le
 * téléchargement du DIP — mettre un double check ») ────────────────────────────────────────
 * Un PDF peut être « valide » (pdfinfo le lit, %%EOF présent) et porter une page qui ne se
 * dessine pas : un fichier joint abîmé, une étiquette « Annexe n° N » mal posée, un assemblage
 * raté. Chaque PDF produit est donc DESSINÉ page par page (pdftoppm, en très basse définition)
 * et relu par qpdf --check : une page manquante ou une erreur du moteur = PDF abîmé. Un morceau
 * abîmé est réparé (réécrit par Ghostscript, sinon redessiné en images), sinon retiré et dit. */

/** Le contrôle : ['ok' => bool, 'pages' => n, 'abimees' => [n…], 'err' => texte, 'outil' => bool]. */
function docpdf_controle(string $pdf, bool $detail = false): array
{
    if (!str_starts_with($pdf, '%PDF-')) return ['ok' => false, 'pages' => 0, 'abimees' => [], 'err' => 'pas un PDF', 'outil' => true];
    $ppm = trim((string) @shell_exec('command -v pdftoppm 2>/dev/null'));
    $qpdf = trim((string) @shell_exec('command -v qpdf 2>/dev/null'));
    if ($ppm === '' && $qpdf === '') return ['ok' => true, 'pages' => docpdf_nb_pages($pdf), 'abimees' => [], 'err' => '', 'outil' => false];
    $f = tempnam(sys_get_temp_dir(), 'docpdfc') . '.pdf';
    file_put_contents($f, $pdf);
    $n = docpdf_nb_pages($pdf);
    $erreurs = [];
    $abimees = [];
    try {
        if ($qpdf !== '') {
            $o = (string) @shell_exec('timeout 60 ' . escapeshellarg($qpdf) . ' --check ' . escapeshellarg($f) . ' 2>&1; echo "code=$?"');
            if (!preg_match('/code=0\s*$/', $o) && !preg_match('/code=3\s*$/', $o)) {
                // 2 = erreur (3 = simples avertissements : le fichier se lit)
                $l = array_values(array_filter(array_map('trim', explode("\n", $o)), fn ($x) => $x !== '' && !str_starts_with($x, 'code=') && !str_starts_with($x, 'checking') && !str_starts_with($x, 'PDF Version') && !str_starts_with($x, 'File is')));
                $erreurs[] = 'qpdf : ' . mb_substr(implode(' · ', array_slice($l, 0, 3)), 0, 240);
            }
        }
        if ($ppm !== '') {
            $dir = sys_get_temp_dir() . '/docpdfc-' . bin2hex(random_bytes(6));
            @mkdir($dir);
            $o = (string) @shell_exec('timeout 180 ' . escapeshellarg($ppm) . ' -r 8 -gray ' . escapeshellarg($f) . ' ' . escapeshellarg($dir . '/p') . ' 2>&1');
            $faites = glob($dir . '/p*') ?: [];
            foreach ($faites as $x) @unlink($x);
            @rmdir($dir);
            $graves = array_values(array_filter(array_map('trim', explode("\n", $o)), fn ($x) => preg_match('/^(Syntax Error|Error|Internal Error)\b/', $x) && !preg_match('/config|fontconfig/i', $x)));
            if (count($faites) < $n) $erreurs[] = 'pages dessinées : ' . count($faites) . ' sur ' . $n;
            if ($graves) $erreurs[] = 'pdftoppm : ' . mb_substr(implode(' · ', array_slice(array_unique($graves), 0, 3)), 0, 240);
            // Le détail (quelles pages) seulement quand quelque chose ne va pas : une page à la fois.
            if ($erreurs && $detail && $n <= 400) {
                for ($p = 1; $p <= $n; $p++) {
                    $sortie = $dir . '-' . $p;
                    $o = (string) @shell_exec('timeout 20 ' . escapeshellarg($ppm) . ' -r 8 -gray -f ' . $p . ' -l ' . $p . ' -singlefile ' . escapeshellarg($f) . ' ' . escapeshellarg($sortie) . ' 2>&1');
                    $ok = is_file($sortie . '.pgm') && filesize($sortie . '.pgm') > 0;
                    @unlink($sortie . '.pgm');
                    if (!$ok || preg_match('/^(Syntax Error|Error|Internal Error)\b(?!.*config)/m', $o)) $abimees[] = $p;
                }
            }
        }
    } finally {
        @unlink($f);
    }
    return ['ok' => !$erreurs, 'pages' => $n, 'abimees' => $abimees, 'err' => implode(' ; ', $erreurs), 'outil' => true];
}

/** Un PDF sain : il se lit ET chaque page se dessine. */
function docpdf_pdf_sain(string $pdf): bool
{
    return docpdf_pdf_lisible($pdf) && docpdf_controle($pdf)['ok'];
}

/** Réparer un fichier joint abîmé : réécrit par Ghostscript, sinon chaque page redessinée en image
 *  (150 ppp). null si rien ne donne un PDF sain. $comment : la méthode qui a marché. */
function docpdf_reparer(string $pdf, ?string &$comment = null): ?string
{
    $comment = null;
    $in = tempnam(sys_get_temp_dir(), 'docpdfr') . '.pdf';
    $out = tempnam(sys_get_temp_dir(), 'docpdfr') . '.pdf';
    file_put_contents($in, $pdf);
    try {
        $gs = trim((string) @shell_exec('command -v gs 2>/dev/null'));
        if ($gs !== '') {
            @shell_exec('timeout 120 ' . escapeshellarg($gs) . ' -q -dNOPAUSE -dBATCH -dSAFER -sDEVICE=pdfwrite -dPDFSETTINGS=/prepress -sOutputFile=' . escapeshellarg($out) . ' ' . escapeshellarg($in) . ' 2>&1');
            $r = is_file($out) ? (string) file_get_contents($out) : '';
            if ($r !== '' && docpdf_pdf_sain($r)) { $comment = 'réécrit (Ghostscript)'; return $r; }
        }
        $ppm = trim((string) @shell_exec('command -v pdftoppm 2>/dev/null'));
        if ($ppm !== '') {
            $pages = docpdf_pages_info($in);
            $dir = sys_get_temp_dir() . '/docpdfr-' . bin2hex(random_bytes(6));
            @mkdir($dir);
            @shell_exec('timeout 180 ' . escapeshellarg($ppm) . ' -r 150 -jpeg -jpegopt quality=85 ' . escapeshellarg($in) . ' ' . escapeshellarg($dir . '/p') . ' 2>&1');
            $imgs = glob($dir . '/p*.jpg') ?: [];
            natsort($imgs);
            $pp = [];
            foreach (array_values($imgs) as $i => $f) {
                $g = @getimagesize($f);
                $jpeg = (string) file_get_contents($f);
                @unlink($f);
                if (!$g || $jpeg === '') continue;
                [$w, $h, $rot] = $pages[$i] ?? [$g[0] * 72 / 150, $g[1] * 72 / 150, 0];
                [$W, $H] = in_array($rot, [90, 270], true) ? [$h, $w] : [$w, $h];
                $pp[] = [round($W, 2), round($H, 2), '', [$jpeg, $g[0], $g[1], ($g['channels'] ?? 3) === 1]];
            }
            @rmdir($dir);
            if ($pp && (!$pages || count($pp) === count($pages))) {
                $r = docpdf_pdf_simple($pp);
                if (docpdf_pdf_sain($r)) { $comment = 'redessiné en images'; return $r; }
            }
        }
        return null;
    } finally {
        @unlink($in); @unlink($out);
    }
}

/** Une image jointe (JPEG, PNG, WebP) en page HTML : elle prend place dans le dossier. */
function docpdf_page_image(string $data, string $mime, string $nom, string $annexe = ''): string
{
    // « Annexe n° N » en haut à droite, comme sur les fichiers PDF joints (docpdf_tampon)
    $etiq = $annexe !== '' ? '<div style="text-align:right;margin:0 0 3mm"><span style="display:inline-block;border:.3mm solid #8D1D2C;border-radius:1.2mm;padding:1mm 2.5mm;color:#8D1D2C;font:bold 8.5pt Arial,Helvetica,sans-serif">'
        . htmlspecialchars($annexe) . '</span></div>' : '';
    return '<!doctype html><html><head><meta charset="utf-8"><title>' . htmlspecialchars($nom) . '</title></head>'
        . '<body style="margin:0;padding:0 18mm">' . $etiq . '<img alt="' . htmlspecialchars($nom) . '" src="data:' . $mime . ';base64,' . base64_encode($data)
        . '" style="display:block;max-width:174mm;max-height:240mm;margin:0 auto"></body></html>';
}

/**
 * LE dossier en un PDF : chaque document généré (DIP, annexes, contrat…) PUIS les fichiers
 * joints à son modèle dans la langue du document (client, 1er nov. 2026 : « dans les annexes,
 * vraiment montrer les annexes en PDF, de la langue du candidat ») — certificats de marque,
 * état du marché, bilans, annexes du contrat — et l'étude de marché de l'emplacement pour un
 * modèle qui la joint. Les documents se rendent par morceaux (entre deux fichiers joints) ;
 * « n / N » compte tout le fichier. $docs = lignes de crm_documents (id, name, body,
 * template_id, lang, prospect). $info reçoit les pièces jointes et celles qui manquent.
 */
function docpdf_dossier(array $docs, ?string &$err = null, array &$info = []): ?string
{
    $info = ['pieces' => [], 'manquees' => [], 'reparees' => [], 'controle' => ''];
    $morceaux = [['html' => [], 'apres' => []]];
    $etudeVue = [];
    $vus = [];   // un même fichier d'origine (registre : annexe du DIP ET du contrat) une seule fois
    $fusion = docpdf_outil_fusion() !== null;
    foreach ($docs as $d) {
        $i = count($morceaux) - 1;
        $morceaux[$i]['html'][] = (string) $d['body'];
        $tpl = (int) ($d['template_id'] ?? 0);
        if ($tpl <= 0 || !function_exists('template_annex_files')) continue;
        $lang = trim((string) ($d['lang'] ?? '')) ?: 'fr';
        $pieces = template_annex_files($tpl, '', $lang);
        $sorteEtude = function_exists('etude_pour_document') ? etude_pour_document($tpl, (string) $d['body']) : '';
        if ($sorteEtude !== '' && !isset($etudeVue[$sorteEtude])) {
            $etudeVue[$sorteEtude] = true;
            $pieces = array_merge($pieces, etude_emplacement_piece((string) ($d['prospect'] ?? ''), $sorteEtude));
        }
        $pdfs = [];
        foreach ($pieces as $p) {
            $data = (string) ($p['data'] ?? '');
            $nom = (string) ($p['filename'] ?? 'pièce');
            $emp = (string) ($p['empreinte'] ?? md5($data));
            if (isset($vus[$emp])) continue;
            $vus[$emp] = true;
            if (str_starts_with($data, '%PDF-')) {
                if (!$fusion || !docpdf_pdf_lisible($data)) { $info['manquees'][] = $nom . ($fusion ? ' (fichier illisible)' : ''); continue; }
                // Double contrôle : chaque page du fichier joint doit se dessiner ; sinon réparé, sinon retiré (dit).
                if (!docpdf_controle($data)['ok']) {
                    $comment = null;
                    $rep = docpdf_reparer($data, $comment);
                    if ($rep === null) { $info['manquees'][] = $nom . ' (page abîmée, fichier retiré)'; error_log('docpdf: « ' . $nom . ' » abîmé, irréparable — retiré du dossier'); continue; }
                    $info['reparees'][] = $nom . ' (' . $comment . ')';
                    error_log('docpdf: « ' . $nom . ' » abîmé — ' . $comment);
                    $data = $rep;
                }
                $pdfs[] = $data;
                $info['pieces'][] = $nom;
            } elseif (preg_match('#^image/(jpeg|png|webp|gif)$#', (string) ($p['mime'] ?? ''))) {
                $morceaux[$i]['html'][] = docpdf_page_image($data, (string) $p['mime'], $nom, (string) ($p['annexe'] ?? ''));
                $info['pieces'][] = $nom;
            } else {
                $info['manquees'][] = $nom;
            }
        }
        if ($pdfs) { $morceaux[$i]['apres'] = $pdfs; $morceaux[] = ['html' => [], 'apres' => []]; }
    }
    $morceaux = array_values(array_filter($morceaux, fn ($m) => $m['html'] || $m['apres']));
    // Sans fichier PDF joint : un seul rendu, comme avant.
    if (count($morceaux) === 1 && !$morceaux[0]['apres']) return docpdf_rendre_sain($morceaux[0]['html'], $err, $info);
    // 1er passage : les pages de chaque morceau, pour numéroter tout le fichier.
    $rendus = [];
    $total = 0;
    foreach ($morceaux as $k => $m) {
        if ($m['html']) {
            $pdf = docpdf_rendre_sain($m['html'], $err, $info);
            if ($pdf === null) return null;
            $rendus[$k] = ['pdf' => $pdf, 'pages' => docpdf_nb_pages($pdf)];
            $total += $rendus[$k]['pages'];
        }
        foreach ($m['apres'] as $p) $total += docpdf_nb_pages($p);
    }
    // 2e passage avec « n / N » du dossier entier (wkhtmltopdf), puis l'assemblage.
    $tout = [];
    $deja = 0;
    $wk = (docpdf_moteur()['type'] ?? '') === 'wk';
    foreach ($morceaux as $k => $m) {
        if ($m['html']) {
            $pdf = $rendus[$k]['pdf'];
            if ($wk && count($morceaux) > 1) {
                $pdf = docpdf_rendre_sain($m['html'], $err, $info, ['decalage' => $deja, 'total' => $total]);
                if ($pdf === null) return null;
            }
            $tout[] = $pdf;
            $deja += $rendus[$k]['pages'];
        }
        foreach ($m['apres'] as $p) { $tout[] = $p; $deja += docpdf_nb_pages($p); }
    }
    $pdf = docpdf_unir($tout, $err);
    if ($pdf !== null) {
        // Double contrôle du fichier assemblé : chaque page doit se dessiner. Sinon l'assemblage
        // est refait avec un autre outil (qpdf, Ghostscript), puis contrôlé de nouveau.
        $c = docpdf_controle($pdf, true);
        if ($c['ok']) return $pdf;
        error_log('docpdf: dossier assemblé abîmé (' . $c['err'] . ') — pages ' . implode(',', $c['abimees']));
        foreach (['qpdf', 'gs', 'pdfunite'] as $outil) {
            $e2 = null;
            $autre = docpdf_unir($tout, $e2, $outil);
            if ($autre !== null && docpdf_controle($autre)['ok']) { error_log("docpdf: dossier réassemblé par $outil — contrôle OK"); return $autre; }
        }
        $info['controle'] = 'Page(s) ' . ($c['abimees'] ? implode(', ', $c['abimees']) : '?') . ' : ' . $c['err'];
        return $pdf;
    }
    // L'assemblage a échoué : le dossier part sans ses fichiers plutôt que pas du tout (dit).
    error_log('docpdf: assemblage impossible — ' . $err);
    $info['manquees'] = array_merge($info['manquees'], $info['pieces']);
    $info['pieces'] = [];
    $err = null;
    return docpdf_rendre_sain(array_merge(...array_map(fn ($m) => $m['html'], $morceaux)), $err, $info);
}

/** Un PDF « propre » : en-tête, fin de fichier, au moins une page, pas chiffré. */
function docpdf_verifier(string $pdf): array
{
    if (!str_starts_with($pdf, '%PDF-')) return ['ok' => false, 'err' => 'Le fichier produit n’est pas un PDF.'];
    if (!str_contains(substr($pdf, -2048), '%%EOF')) return ['ok' => false, 'err' => 'PDF incomplet (fin de fichier absente).'];
    if (preg_match('#/Encrypt\b#', $pdf)) return ['ok' => false, 'err' => 'PDF chiffré.'];
    $pages = preg_match_all('#/Type\s*/Page(?!s)#', $pdf);
    if ($pages < 1) return ['ok' => false, 'err' => 'PDF sans page.'];
    return ['ok' => true, 'pages' => $pages];
}

/** Les variables « {{ … }} » restées dans un document (une donnée manquait) : jamais envoyé ainsi. */
function docpdf_trous(string $html): array
{
    $texte = (string) preg_replace('#<(style|script)[^>]*>.*?</\1>#si', '', $html);
    return preg_match_all('#\{\{\s*([A-Za-z0-9_.]+)\s*\}\}#', $texte, $m) ? array_values(array_unique($m[1])) : [];
}

/**
 * Le PDF d'un document généré, rendu une fois puis gardé tant que son HTML ne change pas.
 * ['ok' => true, 'pdf', 'pages', 'octets', 'moteur', 'nom'] ou ['ok' => false, 'err', 'nom'].
 */
function docpdf_document(int $id, bool $forcer = false): array
{
    docpdf_schema();
    $st = db()->prepare('SELECT id, name, body, file_path FROM crm_documents WHERE id = ?');
    $st->execute([$id]);
    $d = $st->fetch();
    if (!$d) return ['ok' => false, 'err' => 'Document introuvable.', 'nom' => ''];
    $nom = trim((string) ($d['name'] ?? '')) ?: 'document';
    if (!empty($d['file_path'])) return ['ok' => false, 'err' => 'Fichier déposé (pas un document généré).', 'nom' => $nom];
    $html = (string) ($d['body'] ?? '');
    if (trim($html) === '') return ['ok' => false, 'err' => 'Document vide.', 'nom' => $nom];
    $trous = docpdf_trous($html);
    if ($trous) return ['ok' => false, 'err' => 'Variables non remplies : ' . implode(', ', array_slice($trous, 0, 6)) . '. Régénérez le document.', 'nom' => $nom];
    $empreinte = sha1('v' . DOCPDF_PAPIER_V . "\n" . $html);
    if (!$forcer) {
        $c = db()->prepare('SELECT pdf, pages, octets, moteur FROM crm_doc_pdf WHERE doc_id = ? AND empreinte = ?');
        $c->execute([$id, $empreinte]);
        if ($r = $c->fetch()) return ['ok' => true, 'pdf' => (string) $r['pdf'], 'pages' => (int) $r['pages'], 'octets' => (int) $r['octets'], 'moteur' => (string) $r['moteur'], 'nom' => $nom, 'cache' => true];
    }
    $err = null; $moteur = null;
    $pdf = docpdf_rendre($html, $err, $moteur);
    if ($pdf === null) { error_log("docpdf: document $id — $err"); return ['ok' => false, 'err' => $err ?: 'PDF impossible.', 'nom' => $nom]; }
    // Double contrôle : chaque page doit se dessiner ; un rendu abîmé est refait, jamais gardé en cache.
    if (!docpdf_controle($pdf)['ok']) {
        error_log("docpdf: document $id — rendu abîmé, refait");
        $pdf2 = docpdf_rendre($html, $err, $moteur);
        if ($pdf2 === null || !docpdf_controle($pdf2)['ok']) return ['ok' => false, 'err' => 'Le PDF produit a une page abîmée (contrôle page par page). Réessayez ; si cela persiste, régénérez le document.', 'nom' => $nom];
        $pdf = $pdf2;
    }
    $v = docpdf_verifier($pdf);
    if (!$v['ok']) { error_log("docpdf: document $id — {$v['err']}"); return ['ok' => false, 'err' => $v['err'], 'nom' => $nom]; }
    try {
        db()->prepare('REPLACE INTO crm_doc_pdf (doc_id, empreinte, pdf, pages, octets, moteur, cree_le) VALUES (?,?,?,?,?,?,NOW())')
            ->execute([$id, $empreinte, $pdf, $v['pages'], strlen($pdf), (string) $moteur]);
    } catch (Throwable $e) { error_log('docpdf cache: ' . $e->getMessage()); }
    return ['ok' => true, 'pdf' => $pdf, 'pages' => $v['pages'], 'octets' => strlen($pdf), 'moteur' => (string) $moteur, 'nom' => $nom, 'cache' => false];
}

/** Un nom de fichier propre : « DIP — Claire Test.pdf ». */
function docpdf_nom_fichier(string $nom): string
{
    $n = trim((string) preg_replace('#[\\\\/:*?"<>|\x00-\x1F]+#u', ' ', $nom));
    return ($n !== '' ? mb_substr($n, 0, 150) : 'document') . '.pdf';
}

/** Les PDF d'une liste de documents, gardés en cache, effacés avec eux (RGPD, remise au DIP). */
function docpdf_oublier(array $ids): void
{
    $ids = array_values(array_filter(array_map('intval', $ids)));
    if (!$ids) return;
    // Pas de docpdf_schema() ici : appelé dans une transaction, un CREATE TABLE la validerait.
    try {
        db()->prepare('DELETE FROM crm_doc_pdf WHERE doc_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')')->execute($ids);
    } catch (Throwable $e) { error_log('docpdf_oublier: ' . $e->getMessage()); }
}
