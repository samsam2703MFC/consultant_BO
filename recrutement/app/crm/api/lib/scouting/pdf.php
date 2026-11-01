<?php
declare(strict_types=1);

/*
 * Scouting — recopié du BO consultant (consultant_BO, octobre 2026) : le CRM
 * en garde SA copie, pour toujours (client : « copie tout le module scouting
 * dans le CRM, il restera là pour toujours »). Même code, mêmes tables
 * (ceo_scouting_*, base commune) ; adaptations au CRM dans socle.php.
 */
/** Le logo officiel de la marque, incorporé (CID dans l'email). */
function rapLogoDataUri(): string
{
    static $uri = null;
    if ($uri !== null) { return $uri; }
    $uri = '';
    // le logo du CRM : la page publiée, sinon les sources de l'écran
    foreach ([__DIR__ . '/../../../public/img/logo.png', __DIR__ . '/../../public/img/logo.png', __DIR__ . '/../../../web/public/img/logo.png'] as $chemin) {
        if (is_file($chemin)) { $uri = 'data:image/png;base64,' . base64_encode((string) file_get_contents($chemin)); break; }
    }
    return $uri;
}

/**
 * Le PDF d'un HTML de rapport — les octets, ou null si aucun moteur ne rend.
 *
 * Un seul endroit pour la liste des moteurs : la route de téléchargement et le
 * mailer (qui joint le PDF à l'email) doivent produire le MÊME fichier.
 *
 * CHAQUE essai est borné par `timeout` : un moteur qui attend (xvfb sans
 * écran, chromium qui bloque) retiendrait sinon un worker Apache sans fin —
 * quelques requêtes suffisent alors à coucher toute l'API. Mesuré.
 */
/**
 * Le même rapport, mis en page pour du PAPIER.
 *
 * Rendu tel quel, le document sort comme ce qu'il est à l'écran : une carte de
 * 680 px flottant au milieu d'une page A4, sur fond beige, avec les boutons
 * d'écran — « on dirait le mail ». Ici il devient une feuille : pleine largeur,
 * fond blanc, coins carrés, sans bouton d'action (le PDF ne se clique pas),
 * les fiches photo et les lignes de tableau insécables.
 *
 * Rien n'est réécrit dans le contenu : seules des prises posées à la
 * fabrication (data-fond, data-marge, data-carte, data-cta) sont neutralisées,
 * ce qui évite de deviner des styles en ligne au risque de casser la page.
 */
/**
 * Hauteurs des vignettes « 3 × 5 » des rapports du BO (douze par page). La copie du Scouting
 * appelait cette fonction sans l'avoir reçue du BO : tout PDF du Scouting (dossier
 * d'implantation, plan d'expansion) répondait « server_error ». Le Scouting n'a pas de
 * vignettes : la règle ne s'applique à rien chez lui, elle est gardée pour la feuille commune.
 */
if (!function_exists('rapHauteursVignettes')) {
    function rapHauteursVignettes(): string
    {
        return 'table[data-grille="3x5"] tr[data-rangee-fiches]>td{height:66mm}'
            . 'table[data-grille="3x5"] div[data-fiche]{height:64mm}'
            . 'table[data-grille="3x5"] div[data-fiche] img{max-height:40mm}';
    }
}

function rapPdfHtml(string $html): string
{
    $html = (string) preg_replace('#<!--ecran-->.*?<!--/ecran-->#s', '', $html);
    // Repli pour les runs enregistrés avant la prise `data-pied` : le rappel
    // des seuils s'y reconnaît à son texte.
    $html = (string) preg_replace('#<div[^>]*>Seuils\s*:\s*food.*?</div>#s', '', $html);
    $css = '<style>'
        // Des marges de PAPIER, pas d'écran : 15 mm sur les côtés — la feuille
        // respire, et un rapport agrafé ou perforé ne mange pas son texte.
        // Le bas garde 20 mm : le pied de page (logo, magasin, dates,
        // pagination) s'y loge, posé par le moteur sur chaque feuille.
        . '@page{size:A4;margin:14mm 15mm 20mm}'
        . 'html,body{background:#ffffff !important;margin:0 !important;padding:0 !important;'
        . '-webkit-print-color-adjust:exact;print-color-adjust:exact}'
        . 'table[data-fond]{background:#ffffff !important}'
        . 'td[data-marge]{padding:0 !important}'
        . 'table[data-carte]{width:100% !important;max-width:100% !important}'
        // La carte occupait toute la largeur ET gardait ses 30 px de marge
        // intérieure d'email : additionnés aux marges de la page, le texte se
        // retrouvait au milieu d'une double marge. La page respire dehors, la
        // carte se resserre dedans.
        . 'table[data-carte]>tbody>tr>td{padding-left:10px !important;padding-right:10px !important}'
        // Entre deux sections, une respiration franche : sur écran on fait
        // défiler, sur papier l'œil a besoin de la coupure.
        . 'div[data-titre-bloc]{margin-top:30px !important}'
        // Les sauts de page décidés à la génération : le compositeur les a
        // demandés, ou le rapport les impose (bilan des tâches, photos). Le
        // premier bloc n'en porte jamais — une page blanche avant le rapport
        // n'apprend rien.
        . 'div[data-titre-bloc][data-saut="1"]{page-break-before:always;margin-top:0 !important}'
        // Les runs enregistrés AVANT cette prise n'ont pas de `data-saut` :
        // pour eux seulement, les deux sauts imposés se visent au slug, comme
        // avant. Un rapport d'hier s'imprime ainsi comme hier. Les runs neufs
        // portent l'attribut sur CHAQUE bloc (0 ou 1) : un rapport sans aucun
        // saut ne passe plus pour un vieux run.
        . (!str_contains($html, 'data-saut')
            ? 'div[data-bloc="xp-bilan"],div[data-bloc="xp-taches"]{page-break-before:always;margin-top:0 !important}'
            : '')
        // Un titre ne se sépare jamais de ce qu'il annonce.
        . 'div[data-titre-bloc],div[data-titre-magasin]{page-break-after:avoid}'
        // Chaque magasin commence sa page — le bandeau du document groupé
        // comme le titre de magasin d'une grille réseau, sauf le premier.
        . 'table[data-saut-magasin="1"],div[data-saut-magasin="1"]{page-break-before:always;margin-top:0 !important}'
        // Un peu d'air entre le bandeau et le titre, et entre les blocs.
        . 'table[data-carte]>tbody>tr:first-child>td{padding-top:6px !important;padding-bottom:12px !important}'
        . 'table[data-cta]{display:none !important}'
        // Le pied — bouton « Ouvrir dans le cockpit » et rappel des seuils —
        // s'adresse au lecteur d'un EMAIL. Sur une feuille remise en boutique,
        // il n'ajoute rien : le rapport dit déjà ce qui est hors seuil.
        . 'tr[data-pied]{display:none !important}'
        . '.ecran-seul{display:none !important}'
        // Les runs DÉJÀ enregistrés n'ont pas les prises : on vise alors leurs
        // styles en ligne, pour qu'un rapport d'hier s'imprime aussi bien
        // qu'un rapport de demain.
        . 'table[style*="background:#EFE9DF"]{background:#ffffff !important}'
        . 'td[style*="padding:28px 12px"]{padding:0 !important}'
        . 'table[style*="width:680px"]{width:100% !important;max-width:100% !important}'
        // Les coins arrondis de la carte n'ont pas de sens sur une feuille.
        . 'td[style*="border-radius:14px 14px 0 0"]{border-radius:0 !important}'
        . 'td[style*="border-radius:0 0 14px 14px"]{border-radius:0 !important}'
        // Ce qui ne doit pas se couper entre deux pages.
        . 'div[data-fiche],table[data-fiches] td,tr{page-break-inside:avoid}'
        // Six fiches par page A4 : deux par rangée, trois rangées, toutes de
        // la MÊME hauteur. Sans hauteur fixe, une fiche à deux photos écrase
        // sa voisine et la grille se déforme d'une page à l'autre.
        // Un paquet peut se COUPER entre deux rangées (chaque rangée reste
        // insécable) : insécable en bloc, le premier paquet sautait entier
        // en page 2 et laissait la première page blanche sous l'en-tête.
        . 'table[data-page-fiches]{page-break-after:always}'
        . 'table[data-fiches]{margin-bottom:4mm}'
        // L'encadré des 5/5 a SA page : ce qui a été bien fait ne se lit pas
        // en bas d'une page d'écarts. Douze vignettes remplissent exactement
        // une A4, et la page suivante reprend les non-conformités.
        . 'table[data-encadre]{page-break-before:always}'
        . 'table[data-page-fiches]:last-child{page-break-after:auto}'
        . 'table[data-grille="2x3"] tr[data-rangee-fiches]>td{height:84mm}'
        . 'table[data-grille="2x3"] div[data-fiche]{height:80mm;overflow:hidden;box-sizing:border-box}'
        . 'table[data-grille="2x3"] div[data-fiche] img{max-height:44mm}'
        // Douze vignettes sur une page : chaque cadre fait le quart de la
        // hauteur utile, l'écriture se resserre d'un point.
        // Douze vignettes : quatre rangées sur les 271 mm utiles d'une A4, et
        // dans chaque cadre la PHOTO prend tout ce que le texte ne prend pas.
        . rapHauteursVignettes()
        . 'table[data-grille="3x5"] div[data-fiche]{overflow:hidden;box-sizing:border-box;padding:4px 6px !important}'
        . 'table[data-grille="3x5"] div[data-fiche] img{max-width:100%;width:auto !important;height:auto}'
        . 'table[data-grille="3x5"] div[data-fiche] div{font-size:8.5px !important;line-height:1.2 !important}'
        // Fiches RICHES du quotidien (3 × 4, gabarit du 23/08) : douze par
        // page, hauteur verrouillée — la grille reste identique page après
        // page, et chaque vignette occupe sa demi-largeur, jamais plus.
        . 'table[data-grille="3x4r"] tr[data-rangee-fiches]>td{height:63mm}'
        . 'table[data-grille="3x4r"] div[data-fiche]{height:61mm;overflow:hidden;box-sizing:border-box;padding:7px 9px !important}'
        . 'table[data-grille="3x4r"] div[data-fiche] img{width:100% !important;height:auto !important;max-height:none !important}'
        . 'table[data-grille="3x4"] tr[data-rangee-fiches]>td{height:67mm}'
        . 'table[data-grille="3x4"] div[data-fiche]{height:65mm;overflow:hidden;box-sizing:border-box;padding:5px 6px !important}'
        // « Aussi grande que possible » ne veut pas dire déformée : largeur et
        // hauteur bornées, proportions libres — l'image remplit ce qu'elle
        // peut du cadre sans jamais s'étirer.
        . 'table[data-grille="3x4"] div[data-fiche] img{max-height:46mm;max-width:100%;width:auto !important;height:auto}'
        . 'table[data-grille="3x4"] div[data-fiche] div{font-size:9px !important;line-height:1.25 !important}'
        // L'image garde ses proportions et tient dans son cadre : la fiche
        // reste de taille constante, la photo n'est ni étirée ni rognée.
        . 'div[data-fiche] img{width:auto !important;max-width:100%;margin:0 auto}'
        . 'img{max-width:100% !important;height:auto}'
        . '</style>';
    // Injectée EN DERNIER dans <head> : la dernière feuille gagne à égalité de
    // spécificité, et l'`!important` passe devant les styles en ligne.
    $pos = stripos($html, '</head>');
    return $pos === false ? $css . $html : substr($html, 0, $pos) . $css . substr($html, $pos);
}

/**
 * Le pied de page du PDF : logo, magasin, rapport, dates, pagination.
 *
 * C'est une PAGE de pied, donnée à wkhtmltopdf par `--footer-html` : lui seul
 * sait la répéter sur chaque feuille. Mesuré, faute de quoi rien ne marche :
 * un élément en position fixe n'est peint que sur la dernière page, un
 * <thead> que sur la première, et le build des dépôts Ubuntu (Qt non corrigé)
 * ignore purement et simplement les `--footer-*`. Le déploiement installe
 * donc la version corrigée ; sans elle, le PDF sort sans pied plutôt que
 * faux.
 *
 * wkhtmltopdf passe les numéros de page en paramètres d'URL — d'où le petit
 * script qui les recopie. Aucune ressource externe : le logo est incorporé,
 * sinon le rendu partirait chercher un fichier et bloquerait.
 */
function rapPdfPiedHtml(array $meta): string
{
    $e = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    $F = "font-family:Helvetica,Arial,sans-serif";
    $logo = rapLogoDataUri();
    // `genereLib` : le libellé dans la langue du document (le plan d'expansion sort aussi en néerlandais).
    $dates = $e($meta['genereLib'] ?? 'Généré le') . ' ' . $e($meta['genere'] ?? date('d/m/Y à H:i'))
        . (($meta['envoye'] ?? '') !== '' ? ' · envoyé le ' . $e($meta['envoye']) : '');
    // Un rapport composé porte souvent le magasin DANS son nom (« … —
    // Gosselies ») : le pied l'écrivait alors deux fois. Le magasin reste à
    // gauche, le nom du rapport perd ce qui fait doublon.
    $magasin = trim((string) ($meta['magasin'] ?? ''));
    $rapport = trim((string) ($meta['rapport'] ?? ''));
    if ($magasin !== '' && $rapport !== '' && mb_stripos($rapport, $magasin) !== false) {
        $rapport = trim(str_ireplace($magasin, '', $rapport), " \t—–-·|");
    }
    return '<!doctype html><html><head><meta charset="utf-8"><style>'
        . 'html,body{margin:0;padding:0}'
        . 'table{width:100%;border-collapse:collapse;border-top:0.5pt solid #DED6C9}'
        . 'td{' . $F . ';font-size:6.5pt;color:#8b8177;vertical-align:middle;padding-top:2mm}'
        . '</style><script>'
        . 'function pied(){var v={},q=document.location.search.substring(1).split("&");'
        . 'for(var i=0;i<q.length;i++){var kv=q[i].split("=");v[kv[0]]=decodeURIComponent(kv[1]||"");}'
        . 'var el=document.getElementById("pg");if(el){el.textContent=(v.page||"")+"/"+(v.topage||"");}}'
        . '</script></head><body onload="pied()"><table><tr>'
        // Le logo tient dans SA colonne : sans largeur, il passait sous le
        // texte du magasin.
        . '<td style="width:26mm">' . ($logo !== '' ? '<img src="' . $logo . '" style="height:4.5mm;display:block">' : '') . '</td>'
        . '<td style="padding-left:4mm"><span style="color:#221E1A;font-weight:bold">' . $e($magasin) . '</span>'
        . ($rapport !== '' ? ' · ' . $e($rapport) : '') . '</td>'
        // Les dates et la pagination ne se coupent jamais en deux lignes.
        . '<td align="right" style="white-space:nowrap">' . $dates . ' · <span id="pg"></span></td>'
        . '</tr></table></body></html>';
}

function rapPdfRendu(string $html, array $meta = []): ?string
{
    if (!function_exists('shell_exec')) { return null; }
    $tmpH = tempnam(sys_get_temp_dir(), 'rap') . '.html';
    $tmpP = tempnam(sys_get_temp_dir(), 'rap') . '.pdf';
    $tmpF = null;
    $profil = sys_get_temp_dir() . '/rapchrome-' . getmypid() . '-' . substr(sha1($tmpH), 0, 8);
    file_put_contents($tmpH, rapPdfHtml($html));

    // `--print-media-type` : le document porte ses règles @media print — la
    // version corrigée de wkhtmltopdf les applique (celle des dépôts ignore
    // le drapeau, en le disant).
    $wk = '--quiet --page-size A4 --print-media-type --enable-local-file-access'
        . ' --margin-top 14mm --margin-bottom 20mm --margin-left 15mm --margin-right 15mm'
        . ' --footer-spacing 4';
    // Paysage sur demande : les tableaux larges (une colonne par magasin)
    // ne tiennent pas en portrait.
    if (!empty($meta['paysage'])) { $wk .= ' --orientation Landscape'; }
    if ($meta !== []) {
        $tmpF = tempnam(sys_get_temp_dir(), 'rap') . '.html';
        file_put_contents($tmpF, rapPdfPiedHtml($meta));
        $wk .= ' --footer-html ' . escapeshellarg($tmpF);
    }
    // Chromium en dernier recours : il rend bien, mais ne sait poser aucun
    // pied de page en ligne de commande — le document sortirait sans identité.
    $ch = '--headless=new --disable-gpu --no-sandbox --disable-dev-shm-usage'
        . ' --no-first-run --no-default-browser-check --no-pdf-header-footer'
        . ' --user-data-dir=' . escapeshellarg($profil);
    $essais = [
        // La version CORRIGÉE d'abord, à son chemin d'installation : elle
        // seule répète le pied de page, et elle est headless (pas de xvfb).
        // Le PATH d'un serveur web ne contient pas toujours /usr/local/bin,
        // d'où le chemin en clair.
        'timeout 25 /usr/local/bin/wkhtmltopdf ' . $wk . ' %1$s %2$s 2>&1',
        'timeout 25 wkhtmltopdf ' . $wk . ' %1$s %2$s 2>&1',
        // Le build des dépôts n'est pas headless : xvfb-run pour lui.
        'timeout 25 xvfb-run -a wkhtmltopdf ' . $wk . ' %1$s %2$s 2>&1',
        'timeout 25 chromium ' . $ch . ' --print-to-pdf=%2$s %1$s 2>&1',
        'timeout 25 chromium-browser ' . $ch . ' --print-to-pdf=%2$s %1$s 2>&1',
        'timeout 25 google-chrome ' . $ch . ' --print-to-pdf=%2$s %1$s 2>&1',
    ];
    foreach ($essais as $cmd) {
        @shell_exec(sprintf($cmd, escapeshellarg($tmpH), escapeshellarg($tmpP)));
        if (is_file($tmpP) && filesize($tmpP) > 1000) {
            $octets = (string) file_get_contents($tmpP);
            rapNettoyer($tmpH, $tmpP, $profil, $tmpF);
            return $octets;
        }
    }
    rapNettoyer($tmpH, $tmpP, $profil, $tmpF);
    return null;
}

/** Les fichiers de travail d'un rendu — dont le profil jetable de Chromium. */
function rapNettoyer(string $tmpH, string $tmpP, string $profil, ?string $tmpF = null): void
{
    @unlink($tmpH); @unlink($tmpP);
    if ($tmpF !== null) { @unlink($tmpF); }
    if (!is_dir($profil)) { return; }
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($profil, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) { $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname()); }
    @rmdir($profil);
}
