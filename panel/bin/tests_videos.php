<?php
declare(strict_types=1);

/**
 * Les vidéos d'instruction du dashboard magasin (23/11/2026) : le registre panel/public/dashboard/videos/videos.json,
 * lu par la bulle (tutos.js).
 *   php panel/bin/tests_videos.php
 * Chaque vidéo : un identifiant unique, un genre connu, des pages (`vues`) que le dashboard sait ouvrir, un MP4 et
 * une affiche présents, une date. La page charge la bulle ; sa feuille suit le design system (aucune pilule, deux
 * graisses). Trois niveaux (24/11/2026) : une page du rail, ses onglets, leurs fonctions — un onglet se range sous une
 * page, une fonction sous un onglet ; un fichier partagé est découpé en passages (`debut`, `fin`) qui ne se chevauchent
 * pas.
 */

$dash = dirname(__DIR__) . '/public/dashboard';
$ok = 0; $ko = 0;
$v = function (string $n, bool $c, string $d = '') use (&$ok, &$ko): void {
    if ($c) { $ok++; echo "  ok  $n\n"; } else { $ko++; echo "  KO  $n" . ($d !== '' ? " — $d" : '') . "\n"; }
};

$j = json_decode((string) @file_get_contents("$dash/videos/videos.json"), true);
$v('le registre se lit', is_array($j) && isset($j['videos']) && is_array($j['videos']) && count($j['videos']) > 0);
$videos = is_array($j) ? ($j['videos'] ?? []) : [];

// Les pages que le dashboard sait ouvrir : la liste de ?vue= dans dashboard.js (S.vue), plus « * » (partout).
$js = (string) file_get_contents("$dash/dashboard.js");
$pages = [];
if (preg_match("/\\[('ops', 'taches'[^\\]]*)\\]\\.includes\\(q\\.get\\('vue'\\)\\)/", $js, $m)) {
    preg_match_all("/'([a-z]+)'/", $m[1], $mm);
    $pages = $mm[1];
}
$v('la liste des pages du dashboard est trouvée', in_array('equipe', $pages, true) && in_array('ops', $pages, true), implode(',', $pages));
$pages[] = '*';

$ids = [];
foreach ($videos as $i => $x) {
    $id = (string) ($x['id'] ?? '');
    $v("vidéo $i : un identifiant", $id !== '' && preg_match('/^[a-z0-9-]+$/', $id) === 1, $id);
    $v("$id : identifiant unique", !in_array($id, $ids, true));
    $ids[] = $id;
    $v("$id : genre connu", in_array($x['genre'] ?? '', ['nouveau', 'tuto', 'formation'], true), (string) ($x['genre'] ?? ''));
    $v("$id : un titre", trim((string) ($x['titre'] ?? '')) !== '');
    $vues = $x['vues'] ?? null;
    $v("$id : des pages connues", is_array($vues) && $vues !== [] && array_diff($vues, $pages) === [], json_encode($vues));
    $f = (string) ($x['fichier'] ?? '');
    $v("$id : le MP4 est là", preg_match('/^[a-z0-9-]+\.mp4$/', $f) === 1 && is_file("$dash/videos/$f") && filesize("$dash/videos/$f") > 10000, $f);
    $a = (string) ($x['affiche'] ?? '');
    $v("$id : l'affiche est là", $a === '' || (preg_match('/^[a-z0-9-]+\.jpg$/', $a) === 1 && is_file("$dash/videos/$a")), $a);
    $src = $x['sources'] ?? null;
    $racine = dirname(__DIR__, 2);
    $v("$id : des sources qui existent", is_array($src) && $src !== [] && array_filter($src, static fn ($f) => !is_file("$racine/$f")) === [], json_encode($src));
    $v("$id : le commit du tournage", preg_match('/^[0-9a-f]{7,40}$/', (string) ($x['tourne_sur'] ?? '')) === 1, (string) ($x['tourne_sur'] ?? ''));
    $v("$id : le jour du tournage", preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($x['tourne_le'] ?? '')) === 1);
    $d = (string) ($x['depuis'] ?? '');
    $v("$id : une date", preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) === 1 && checkdate((int) substr($d, 5, 2), (int) substr($d, 8, 2), (int) substr($d, 0, 4)), $d);
}

// Les trois niveaux : page › onglet › fonction.
$parId = [];
foreach ($videos as $x) { $parId[(string) ($x['id'] ?? '')] = $x; }
$niv = static fn (array $x): string => (string) ($x['niveau'] ?? 'page');
$parFichier = [];
foreach ($videos as $x) {
    $id = (string) ($x['id'] ?? '');
    $n = $niv($x);
    $v("$id : niveau connu", in_array($n, ['page', 'onglet', 'fonction'], true), $n);
    if ($n === 'page') {
        $v("$id : une page n'a pas de parent ni de passage", !isset($x['parent']) && !isset($x['debut']) && !isset($x['fin']));
    } else {
        $p = $parId[(string) ($x['parent'] ?? '')] ?? null;
        $attendu = $n === 'onglet' ? 'page' : 'onglet';
        $v("$id : rangé sous une vidéo de niveau $attendu", $p !== null && $niv($p) === $attendu, (string) ($x['parent'] ?? ''));
        $d = $x['debut'] ?? null; $f = $x['fin'] ?? null;
        $v("$id : un passage (debut < fin)", is_numeric($d) && is_numeric($f) && $d >= 0 && $f > $d + 1, json_encode([$d, $f]));
        if ($n === 'fonction' && $p !== null) {
            $v("$id : dans le fichier de son onglet", ($x['fichier'] ?? '') === ($p['fichier'] ?? ''));
        }
    }
    $parFichier[(string) ($x['fichier'] ?? '')][] = $x;
}
foreach ($parFichier as $f => $L) {
    if (count($L) < 2) { continue; }
    usort($L, static fn ($a, $b) => ($a['debut'] ?? 0) <=> ($b['debut'] ?? 0));
    $ok2 = true;
    for ($i = 0; $i < count($L); $i++) {
        if ($niv($L[$i]) === 'page') { $ok2 = false; break; }
        if ($i > 0 && ($L[$i]['debut'] ?? 0) < ($L[$i - 1]['fin'] ?? 0) - 0.01) { $ok2 = false; break; }
    }
    $v("$f : des passages qui ne se chevauchent pas", $ok2);
}

// Pas de vidéo orpheline dans le dossier.
$fichiers = array_merge(...array_map(static fn ($x) => array_filter([$x['fichier'] ?? '', $x['affiche'] ?? '']), $videos));
$orphelins = array_values(array_diff(array_map('basename', glob("$dash/videos/*.{mp4,jpg}", GLOB_BRACE) ?: []), $fichiers));
$v('aucun fichier orphelin dans videos/', $orphelins === [], implode(', ', $orphelins));

$html = (string) file_get_contents("$dash/index.html");
$v('la page charge la bulle', str_contains($html, '<script src="tutos.js"></script>') && str_contains($html, 'href="tutos.css"'));
$v('dashboard.js dit la page ouverte (dashboard:vue)', str_contains($js, "new CustomEvent('dashboard:vue'"));
$v('le rail pose la place du carré, à côté d’Assistant IA ou de la Boîte mail', substr_count($js, 'railTuto()') >= 2 && str_contains($js, 'db-tu-slot') && str_contains($js, 'db-rail-ia db-rail-tu'));
$tu = (string) file_get_contents("$dash/tutos.js");
$v('tutos.js rend le carré et son annonce (plus de bulle en bas à droite)', str_contains($tu, 'carre()') && str_contains($tu, 'tu-annonce') && !str_contains($tu, 'tu-bulle'));
// L'icône de la vidéo d'explication à côté du titre (03/12/2026, maquette panel/docs/maquettes/video-titre/, variante B).
$tr = (string) file_get_contents("$dash/tresorerie.js");
$v('la barre de titre pose la place de l’icône de la vidéo, à côté du titre', str_contains($js, '<h1>${esc(railLib(S.vue))}</h1>${titreTuto(S.vue)}') && str_contains($js, 'class="db-tu-vid" data-vue='));
$v('Trésorerie, qui a son propre titre, la pose aussi', substr_count($tr, '${titreTuto()}') >= 2 && str_contains($tr, 'data-vue="tresorerie"'));
$v('tutos.js remplit l’icône (DashTutos.lien, le texte au survol, le lecteur au clic)', str_contains($tu, 'lien,') && str_contains($tu, "querySelectorAll('.db-tu-vid')") && str_contains($tu, 'data-tip=') && str_contains($tu, 'class="tu-titre" data-tu="voir"'));
$tcss = (string) file_get_contents("$dash/tutos.css");
$v('l’icône : vide sans vidéo, son texte au survol, rien au téléphone', str_contains($tcss, '.db-tu-vid:empty') && str_contains($tcss, 'content: attr(data-tip)') && str_contains($tcss, '#dash.mob .db-tu-vid'));
$v('l’icône : le bouton de lecture en Ruby, triangle blanc (« en rouge, comme YouTube », R2)', (bool) preg_match('/\.tu-titre \{[^}]*background: var\(--accent\); color: #fff/', $tcss) && str_contains($tu, 'ICO_LECTURE}</button>'));
// Chaque page de la barre de titre a-t-elle une vidéo ? Pour info : celles qui n'en ont pas n'ont pas d'icône.
$avecVideo = [];
foreach ($videos as $x) { if (($x['niveau'] ?? 'page') === 'page') { foreach ((array) ($x['vues'] ?? []) as $p) { $avecVideo[$p] = true; } } }
echo '  ..  pages sans vidéo (pas d’icône) : ' . implode(', ', array_values(array_filter($pages, static fn ($p) => $p !== '*' && !isset($avecVideo[$p])))) . "\n";
$cat = (string) @file_get_contents(dirname(__DIR__, 2) . '/formation/public/formation/catalogue/catalogue.js');
$v('la médiathèque du catalogue de formation lit le même registre (#/videos)', str_contains($cat, "r.ecran === 'videos'") && str_contains($cat, 'dashboard/videos/') && str_contains($cat, 'carteVideotheque()'));
$v('le lecteur du dashboard mène à la médiathèque', str_contains($tu, '../formation/catalogue/#/videos'));
$v('le lecteur joue un passage (#t=debut,fin) et montre la page onglet par onglet', str_contains($tu, "'#t='") && str_contains($tu, 'function arbre(') && str_contains($tu, 'estPage'));
$v('la médiathèque montre une page onglet par onglet (#/videos/<page>)', str_contains($cat, 'function vCategorie(') && str_contains($cat, "'#t='"));
// La médiathèque (26/11/2026) : sections du rail, pages, onglets, titres ; la recherche ; chaque page du registre rangée.
$v('la médiathèque cherche (accents, synonymes, début de mot, faute de frappe) et classe titre, lieu, section, résumé',
    str_contains($cat, 'function vChercher(') && str_contains($cat, 'var VSYN') && str_contains($cat, 'function vDist1(') && str_contains($cat, "normalize('NFD')") && str_contains($cat, 'id="ct-vq"'));
$secs = []; $alias = [];
if (preg_match('/var VSECTIONS = \[(.*?)\n  \];/s', $cat, $m)) { preg_match_all("/\['([a-z]+)', '/", $m[1], $mm); $secs = $mm[1]; }
if (preg_match('/var VALIAS = \{([^}]*)\}/', $cat, $m)) { preg_match_all("/([a-z]+): '([a-z]+)'/", $m[1], $mm, PREG_SET_ORDER); foreach ($mm as $x) { $alias[$x[1]] = $x[2]; } }
$horsSec = [];
foreach ($videos as $x) {
    if (!empty($x['niveau']) && $x['niveau'] !== 'page') { continue; }
    $p0 = ($x['vues'] ?? ['?'])[0];
    if (!in_array($alias[$p0] ?? $p0, $secs, true)) { $horsSec[] = ($x['id'] ?? '?') . " ($p0)"; }
}
$v('chaque vidéo de page se range dans une section de la médiathèque (VSECTIONS, VALIAS)', $secs !== [] && $horsSec === [], implode(', ', $horsSec));
$v('les sections de la médiathèque ne nomment que des pages du dashboard', $pages === [] || array_diff($secs, $pages) === [], implode(', ', array_diff($secs, $pages)));
$ccss = (string) @file_get_contents(dirname(__DIR__, 2) . '/formation/public/formation/catalogue/catalogue.css');
$ccss = (string) strstr($ccss, '/* La médiathèque (26/11/2026)');   // la feuille de la médiathèque (les fiches produits gardent leur Gotham Medium)
$v('catalogue.css, la médiathèque : aucune pilule, ni 500 ni 600', $ccss !== '' && !preg_match('/border-radius:\s*(999|9999)px/', $ccss) && !preg_match('/font-weight:\s*[56]00/', $ccss));
$css = (string) file_get_contents("$dash/tutos.css");
$v('tutos.css : aucune pilule', !preg_match('/border-radius:\s*(999|9999)px/', $css));
$v('tutos.css : ni 500 ni 600', !preg_match('/font-weight:\s*[56]00|font:\s*[56]00/', $css));
// Ni badge ni pastille (05/12/2026, audit complet, part 9, D6) : plus de compteur en coin sur le carré des vidéos.
$v('le carré des vidéos : sans compteur en coin, le nombre dans le titre', !str_contains($tu, 'class="tu-n"') && !str_contains($css, '.tu-n ') && str_contains($tu, "' nouvelle' + (n > 1 ? 's' : '')"));
// Les couleurs de Se former et de Formations et suivi aux jetons du design system (05/12/2026, audit complet, part 9, D9, D10).
$sf = (string) file_get_contents("$dash/seformer.js");
$fcss = (string) file_get_contents("$dash/formation.css");
$v('seformer.js : couleurs des colonnes en jetons', !preg_match('/\'#(8D1D2C|222222|78554B|FFFFFF|eee|222)\'/i', $sf) && str_contains($sf, "coul: 'var(--accent)'") && str_contains($sf, "'var(--color-popup)'"));
// Le crème des couvertures (#F5EFE4) : un jeton (05/12/2026, audit complet, décision 26). Plus écrit en dur dans les deux
// scripts (hors commentaire) ; le jeton est dans global.css avec cette valeur, et les 7 endroits le portent.
$fj = (string) file_get_contents("$dash/formation.js");
$gcss = (string) file_get_contents(dirname(__DIR__, 2) . '/shared/public/assets/ds/global.css');
$horsCom = static fn (string $t): string => implode("\n", array_filter(explode("\n", $t), static fn ($l) => !preg_match('~^\s*(\*|//|/\*)~', $l)));
$v('le crème des couvertures : le jeton --color-creme (global.css), plus de #F5EFE4 dans seformer.js ni formation.js',
    preg_match('/\n\s*--color-creme:\s*#F5EFE4;/', $gcss) === 1 && stripos($horsCom($sf), '#F5EFE4') === false && stripos($horsCom($fj), '#F5EFE4') === false
    && substr_count($sf, "en: 'var(--color-creme)'") === 3 && substr_count($fj, "encre: 'var(--color-creme)'") === 3 && substr_count($fj, "couleur: 'var(--color-creme)'") === 1,
    substr_count($sf, 'var(--color-creme)') . ' + ' . substr_count($fj, 'var(--color-creme)'));
$v('formation.css : étiquettes et bandeaux sans couleur en dur ni dégradé', !preg_match('/\.fs-(tag|nc-b)[^{]*\{[^}]*(#[0-9A-Fa-f]{3,6}\b(?<!#fff)|linear-gradient)/', $fcss));

echo "\n$ok ok, $ko KO\n";
exit($ko > 0 ? 1 : 0);
