<?php
declare(strict_types=1);
/**
 * Dépose les posts de fin d'année 2026 dans le calendrier du Social, « À VALIDER » (Sam, 24/12/2026 : « Programmer au
 * Marketing », puis « avant de publier je dois valider un par un »). Un post « À valider » n'entre jamais dans la file de
 * publication (socPostHook) : il ne part qu'après « Approuver » dans le calendrier, à son heure.
 *
 *   php depot.php <dossier de l'API Social> <dossier avec plan.json et visuels/> essai|deposer [nombre au plus]
 *
 * « essai » ne fait que lire. Rejouable : l'identifiant d'un post est fixe, un post déjà déposé est laissé tel qu'il est
 * (approuvé, corrigé ou renvoyé en brouillon par Sam). Lancé par .github/workflows/marketing-posts-fetes.yml ; sa sortie est publique.
 */
[, $dir, $src, $mode] = $argv + [null, '/var/www/social', '.', 'essai'];
$max = (int) ($argv[4] ?? 68);
require rtrim($dir, '/') . '/src/api.php';
$plan = json_decode((string) file_get_contents("$src/plan.json"), true, 512, JSON_THROW_ON_ERROR);
echo "Mode $mode, heure du serveur " . date('Y-m-d H:i T') . "\n";

$shops = [];
foreach (socReseau() as $s) { $shops[(string) $s['id']] = $s; }
$ko = 0;
foreach ($plan['magasins'] as $m) {
    $s = $shops[$m['id']] ?? null;
    $bon = $s !== null && stripos((string) $s['name'], $m['nom']) !== false;
    $page = $bon && (string) ($s['ids']['page_id'] ?? '') !== '';
    if (!$bon || !$page) { $ko++; }
    echo "  {$m['nom']} : " . ($bon ? 'boutique ' . $s['name'] : 'BOUTIQUE NON RECONNUE') . ', Page Facebook ' . ($page ? 'reliée' : 'NON RELIÉE')
        . ', langues ' . implode('+', (array) (($s['langs'] ?? null) ?: ['fr'])) . "\n";
}
// Ce qui est déjà au calendrier sur la période, hors de ce dépôt : le nombre, et ceux qui parlent du même sujet (sans leur titre : la sortie est publique).
$du = $plan['posts'][0]['jour']; $au = $plan['posts'][count($plan['posts']) - 1]['jour'];
$autres = 0;
foreach (socItems('posts') as $p) {
    $j = (string) ($p['date'] ?? '');
    if ($j < $du || $j > $au || str_starts_with((string) $p['id'], 'fetes26-')) { continue; }
    $autres++;
    if (preg_match('/galette|r[ée]veillon|nouvel an|\brois\b|driekoning|feesttaart|oudejaar/iu', ($p['title'] ?? '') . ' ' . ($p['text'] ?? '') . ' ' . ($p['textNl'] ?? ''), $mot)) {
        echo "  même sujet : $j " . ($p['time'] ?? '') . ' · ' . ($p['status'] ?? '') . ' · magasins ' . (is_array($p['shops'] ?? null) ? implode(',', $p['shops']) : (string) ($p['shops'] ?? '')) . ' · « ' . mb_strtolower($mot[0]) . " »\n";
    }
}
echo "  Autres posts du $du au $au : $autres\n";
if ($ko) { echo "ARRÊT : une boutique ou sa Page manque.\n"; exit(1); }

$n = 0; $la = 0; $tard = 0; $controle = false;
foreach ($plan['posts'] as $p) {
    foreach ($plan['magasins'] as $m) {
        $id = "fetes26-{$p['id']}-{$m['id']}";
        $f = "$src/visuels/{$p['id']}-{$m['langue']}.jpg";
        $texte = (string) ($p['textesMagasins'][$m['id']] ?? '');
        if ($texte === '' || !is_file($f)) { echo "ARRÊT : texte ou visuel manquant pour $id\n"; exit(1); }
        if (($x = socItem('posts', $id)) !== null) { $la++; continue; }
        if (strtotime("{$p['jour']} {$p['heure']}") < time() + 600) { $tard++; continue; }
        if ($mode !== 'deposer' || $n >= $max) { continue; }
        $img = 'data:image/jpeg;base64,' . base64_encode((string) file_get_contents($f));
        $titre = $p['visuel'][$m['langue']]['titre'] . ' · ' . $m['nom'];   // le titre au calendrier, jamais publié : ni le visuel ni le texte ne nomment le magasin
        // Le texte dans `text` seul, à Halle aussi : la fiche du calendrier n'affiche que lui, et socMessage le prend pour toute langue.
        $post = ['id' => $id, 'type' => 'Produit', 'title' => $titre, 'status' => 'À valider', 'author' => 'Siège, posts de fin d’année',
            'date' => $p['jour'], 'time' => $p['heure'], 'text' => $texte, 'textNl' => '', 'link' => '', 'langs' => $shops[$m['id']]['langs'] ?? ['fr'],
            'shops' => [$m['id']], 'marque' => false, 'ch' => [$m['id'] => ['fb' => true, 'ig' => false]], 'fb' => true, 'ig' => false,
            'img' => $img, 'media' => [['src' => $img, 'kind' => 'img', 'name' => basename($f)]]];
        $r = socStateSave(['changes' => ['posts' => ['upsert' => [$post]]]]);
        $y = socItem('posts', $id);
        $file = (int) (Db::row('SELECT COUNT(*) AS n FROM mar_sa_publication WHERE content_id = ?', [$id])['n'] ?? 0);
        [$imgs] = $y !== null ? socMedias($y, $m['id']) : [[]];
        $pb = $r['errors'] ? (string) $r['errors'][0]['error'] : ($y === null ? 'post absent' : (($y['status'] ?? '') !== 'À valider' ? 'statut ' . $y['status']
            : ($file ? 'en file de publication' : (!isset($imgs[0]) ? 'visuel non rangé' : (socMessage($y, $shops[$m['id']]) !== $texte ? 'texte publié différent du texte relu' : '')))));
        if ($pb !== '') { socUnqueue($id); echo "ARRÊT à $id : $pb\n"; exit(1); }
        if (!$controle) {   // le premier : son visuel, à l'adresse que Meta lira, est bien celui du dépôt
            $lu = @file_get_contents(socPublicUrl($imgs[0]), false, stream_context_create(['http' => ['timeout' => 20]]));
            echo '  Visuel à son adresse publique : ' . ($lu !== false && hash('sha256', $lu) === hash_file('sha256', $f) ? 'identique' : 'NON LU OU DIFFÉRENT') . "\n";
            $controle = true;
        }
        $n++;
    }
}
if ($n) { socLog('Siège, posts de fin d’année', 'Posts à valider', "$n post(s) déposé(s) du $du au $au : rien ne part sans « Approuver »"); }
$st = [];
foreach (socItems('posts') as $p) { if (str_starts_with((string) $p['id'], 'fetes26-')) { $k = (string) ($p['status'] ?? '?'); $st[$k] = ($st[$k] ?? 0) + 1; } }
echo "Déposés maintenant : $n · déjà là : $la · heure passée : $tard\nAu calendrier : " . ($st ? implode(', ', array_map(static fn ($k, $v) => "$v $k", array_keys($st), $st)) : 'aucun') . "\n";
