#!/usr/bin/env php
<?php
declare(strict_types=1);
/** Tests de marketing/bin/verser_medias.php contre une médiathèque en mémoire : rien n'est lu ni écrit chez TF Buddy. */
const VMD_TEST = true;
require __DIR__ . '/verser_medias.php';

$echecs = 0;
$v = static function (bool $ok, string $m) use (&$echecs): void { if (!$ok) { $echecs++; fwrite(STDERR, 'ÉCHEC : ' . $m . "\n"); } };

$rac = sys_get_temp_dir() . '/vmd-' . getmypid();
mkdir($rac . '/d', 0700, true);
$jpg = base64_decode('/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA=');
foreach (['a.mp4' => 'film', 'a.poster.jpg' => $jpg, 'b.jpg' => $jpg] as $f => $c) { file_put_contents("$rac/d/$f", $c); }
$plan = ['produit' => 7, 'nom' => 'Plateau', 'categorie' => 'Fromages', 'saison' => 'winter', 'dossier' => 'd', 'etiquettes' => ['raclette', 'Raclette '],
    'medias' => [['fichier' => 'a.mp4', 'titre' => 'Film A', 'etiquettes' => ['geste']], ['fichier' => 'b.jpg', 'titre' => 'Photo B']]];

$v(vmdPlanErreur($plan, $rac) === null, 'plan complet : ' . vmdPlanErreur($plan, $rac));
$v(vmdPlanErreur(null, $rac) !== null, 'pas de plan');
$faux = static function (array $m) use ($plan): array { $p = $plan; $p['medias'] = [$m]; return $p; };
$v(vmdPlanErreur($faux(['fichier' => '../b.jpg', 'titre' => 'x']), $rac) !== null, 'chemin hors du dossier');
$v(vmdPlanErreur($faux(['fichier' => 'c.jpg', 'titre' => 'x']), $rac) !== null, 'fichier absent');
$v(vmdPlanErreur(['medias' => [$plan['medias'][1], $plan['medias'][1]]] + $plan, $rac) !== null, 'deux fois le même titre');
$v(vmdEtiquettes($plan, $plan['medias'][0]) === ['raclette', 'geste'], 'étiquettes sans doublon');

/** La médiathèque en mémoire, deux médias par page. */
$base = ['items' => [], 'tags' => [['id' => 1, 'name' => 'Raclette']], 'posts' => [], 'refuse' => null, 'nom' => 'Plateau'];
$api = static function (string $meth, string $ch, ?array $c) use (&$base): array {
    $rep = static fn (int $code, mixed $corps): array => ['code' => $code, 'corps' => $corps, 'brut' => (string) json_encode($corps)];
    if ($meth === 'GET' && $ch === '/products/7') { return $rep(200, ['id' => 7, 'name' => $base['nom']]); }
    if ($meth === 'GET') {
        parse_str((string) parse_url($ch, PHP_URL_QUERY), $q);
        return $rep(200, ['data' => ['items' => array_slice($base['items'], 2 * ((int) $q['page'] - 1), 2), 'tags' => $base['tags'], 'pages' => max(1, (int) ceil(count($base['items']) / 2))]]);
    }
    $base['posts'][] = [$ch, $c];
    if ($ch === '/admin/media-library/tags') { $base['tags'][] = ['id' => $id = count($base['tags']) + 1, 'name' => $c['name']]; return $rep(200, ['data' => ['id' => $id]]); }
    if (!isset($c['id'])) {
        if ($base['refuse'] === $c['title']) { return $rep(422, ['error' => 'MEDIA_INVALID']); }
        $base['items'][] = ['id' => $id = 100 + count($base['items']), 'title' => $c['title'], 'tag_ids' => []];
        return $rep(200, ['data' => ['id' => $id]]);
    }
    foreach ($base['items'] as &$it) { if ($it['id'] === (int) $c['id']) { $it['tag_ids'] = array_values(array_filter($c, static fn ($k) => str_starts_with((string) $k, 'tag_ids['), ARRAY_FILTER_USE_KEY)); } }
    return $rep(200, ['data' => ['id' => (int) $c['id']]]);
};
$muet = static function (string $m): void {};
$vide = $base;

$r = vmdVerser($plan, $rac, false, $api, $muet);
$v($r['sortie'] === 0 && $base['posts'] === [], 'essai : aucune écriture');

$r = vmdVerser($plan, $rac, true, $api, $muet);
$v($r['sortie'] === 0 && array_column($r['medias'], 'etat') === ['verse', 'verse'], 'les deux versés et relus');
$v(count(array_filter($base['posts'], static fn ($p) => str_ends_with($p[0], '/tags'))) === 1, 'une seule étiquette créée (raclette existait)');
$film = $base['posts'][0][1];
$v($film['file'] instanceof CURLFile && $film['poster'] instanceof CURLFile && $film['video_width'] === '1', 'la vidéo part avec son image et ses dimensions');
$v(!str_contains(implode('', array_map(static fn ($p) => (string) ($p[1]['profile'] ?? ''), $base['posts'])), 'cutout'), 'jamais cutout');
$v(json_decode($base['posts'][2][1]['profile'], true)['season'] === 'winter', 'la saison au classement');

$n = count($base['posts']);
$r = vmdVerser($plan, $rac, true, $api, $muet);
$v($r['sortie'] === 0 && count($base['posts']) === $n && array_column($r['medias'], 'etat') === ['deja', 'deja'], 'relancé : rien n\'est renvoyé');
$base['items'][0]['tag_ids'] = ['9'];
$r = vmdVerser($plan, $rac, true, $api, $muet);
$v($r['sortie'] === 0 && count($base['items']) === 2 && in_array('9', $base['items'][0]['tag_ids'], true), 'étiquettes perdues : reposées sans renvoyer le fichier, celle d\'un autre gardée');

$base = ['refuse' => 'Film A'] + $vide;
$r = vmdVerser($plan, $rac, true, $api, $muet);
$v($r['sortie'] === 1 && array_column($r['medias'], 'etat') === ['refuse', 'verse'], 'un refus n\'arrête pas les autres et se voit');
$base = ['nom' => 'Autre'] + $vide;
$v(vmdVerser($plan, $rac, true, $api, $muet)['sortie'] === 2 && $base['posts'] === [], 'autre produit : rien d\'écrit');

array_map('unlink', glob($rac . '/d/*')); rmdir($rac . '/d'); rmdir($rac);
echo $echecs === 0 ? "tests_verser_medias : tout passe\n" : "tests_verser_medias : $echecs échec(s)\n";
exit($echecs === 0 ? 0 : 1);
