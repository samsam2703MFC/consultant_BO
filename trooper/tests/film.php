<?php
// ============================================================================
//  Trooper — les FILMS AU TRAIT du community manager (01/01/2027, lot 1 de la spec
//  docs/superpowers/specs/2027-01-01-films-au-trait-community-manager-design.md).
//
//  Ce que ce test vérifie, sans la régie (son API est remplacée par un faux transport,
//  $GLOBALS['tr_film_transport']) : les règles de la marque avant tout appel, la mise au
//  portrait, les modèles livrés, les trois outils, et la fermeture par défaut de la fonction.
//  Le rendu pour de vrai (Chromium + ffmpeg) est vérifié par la régie elle-même :
//      cd signage && npm test
//      php trooper/tests/film.php
// ============================================================================
declare(strict_types=1);

$ok = 0; $ko = 0;
function ok(string $quoi, bool $vrai, string $detail = ''): void {
    global $ok, $ko;
    if ($vrai) { $ok++; echo "  ✓ $quoi\n"; } else { $ko++; echo "  ✗ $quoi" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}
$tmp = sys_get_temp_dir() . '/trooper-film-' . getmypid();
@mkdir("$tmp/donnees", 0770, true);
file_put_contents("$tmp/config.php", "<?php return ['dsn' => 'sqlite:$tmp/t.sqlite', 'user' => '', 'pass' => '', 'donnees' => '$tmp/donnees', 'boutiques' => '$tmp/aucune'];\n");
putenv("TROOPER_CONFIG=$tmp/config.php");
putenv('TROOPER_SANS_SYNCHRO_AUTO=1');
register_shutdown_function(function () use ($tmp) { exec('rm -rf ' . escapeshellarg($tmp)); });
require dirname(__DIR__) . '/src/tout.php';

$scene = static fn(array $calques, float $dur = 4.0, string $bg = '#F5EFE4') => [['dur' => $dur, 'bg' => $bg, 'layers' => $calques]];
$trait = static fn(array $p = []) => $p + ['kind' => 'trait', 'src' => 'assets/cake.png', 'color' => '#8D1D2C', 'geste' => 'trace', 'gesteDur' => 2.0, 'x' => 50, 'y' => 40, 'scale' => 80];
$texte = static fn(array $p = []) => $p + ['kind' => 'text', 'text' => 'qui sera le roi ?', 'font' => 'hand', 'size' => 52, 'color' => '#8D1D2C', 'box' => ['x' => 8, 'y' => 70, 'w' => 84, 'h' => 12]];

echo "Les règles de la marque, avant tout appel à la régie\n";
ok('une scène au trait, aux couleurs et aux polices de la marque, passe', tr_film_verifier($scene([$trait(), $texte()])) === [],
    json_encode(tr_film_verifier($scene([$trait(), $texte()])), JSON_UNESCAPED_UNICODE));
$noir = tr_film_verifier($scene([$trait(['color' => '#000000']), $texte()]));
ok('le NOIR est refusé (règle de Sam : pas de noir sur un visuel)', count($noir) === 1 && str_contains($noir[0], 'noir est interdit'), json_encode($noir, JSON_UNESCAPED_UNICODE));
ok('une couleur hors palette est refusée', (bool) array_filter(tr_film_verifier($scene([$trait(['color' => '#FF00AA']), $texte()])), fn($m) => str_contains($m, 'couleur de la marque')));
ok('une police hors des trois est refusée', (bool) array_filter(tr_film_verifier($scene([$trait(), $texte(['font' => 'comic'])])), fn($m) => str_contains($m, 'title, hand ou gotham')));
ok('un texte vide est refusé', (bool) array_filter(tr_film_verifier($scene([$trait(), $texte(['text' => '  '])])), fn($m) => str_contains($m, 'texte vide')));
ok('une image qui ne vient pas de la régie est refusée', (bool) array_filter(tr_film_verifier($scene([$trait(['src' => 'https://ailleurs.example/x.png'])])), fn($m) => str_contains($m, 'venir de la régie')));
$prix = tr_film_verifier($scene([$trait(), ['kind' => 'price', 'productId' => 'p1']]));
ok('un calque « prix » est refusé, et on dit pourquoi (il vient d\'un magasin)', (bool) array_filter($prix, fn($m) => str_contains($m, 'éditeur de la régie')), json_encode($prix, JSON_UNESCAPED_UNICODE));
ok('un film sans aucun trait n\'est pas un film AU TRAIT', (bool) array_filter(tr_film_verifier($scene([$texte()])), fn($m) => str_contains($m, 'aucun calque « trait »')));
ok('un geste inventé est refusé', (bool) array_filter(tr_film_verifier($scene([$trait(['geste' => 'valse'])])), fn($m) => str_contains($m, 'trace, bouillon ou aucun')));
ok('une entrée d\'animation inventée est refusée', (bool) array_filter(tr_film_verifier($scene([$trait(), $texte(['anim' => ['in' => 'explosion']])])), fn($m) => str_contains($m, 'entrée')));
$long = [];
for ($i = 0; $i < 6; $i++) $long[] = ['dur' => 5, 'bg' => '#F5EFE4', 'layers' => [$trait()]];
ok('un film de plus de ' . TR_FILM_DUREE_MAX . ' s est refusé', (bool) array_filter(tr_film_verifier($long), fn($m) => str_contains($m, 'secondes au plus')));
ok('aucune scène : refusé', tr_film_verifier([]) !== []);

echo "\nLa mise au portrait (la régie lit `p` et `boxP` en 1080 × 1920)\n";
$p = tr_film_portrait($scene([$trait(['x' => 30, 'y' => 20, 'scale' => 60]), $texte()]));
$l0 = $p[0]['layers'][0]; $l1 = $p[0]['layers'][1];
ok('la place d\'un trait est recopiée dans `p` : sans elle, la régie recentre tout', ($l0['p'] ?? null) === ['x' => 30.0, 'y' => 20.0, 'scale' => 60.0], json_encode($l0['p'] ?? null));
ok('le cadre d\'un texte est recopié dans `boxP` : sans lui, la régie le met sur toute la largeur', ($l1['boxP'] ?? null) === $l1['box'], json_encode($l1['boxP'] ?? null));
$deja = tr_film_portrait($scene([$trait(['p' => ['x' => 10, 'y' => 90, 'scale' => 50]])]));
ok('une place déjà donnée pour le portrait est gardée telle quelle', $deja[0]['layers'][0]['p'] === ['x' => 10, 'y' => 90, 'scale' => 50]);

echo "\nLes modèles livrés\n";
foreach (array_keys(TR_FILM_MODELES) as $nom) {
    $f = tr_film_modele_fichier($nom);
    $j = is_file($f) ? json_decode((string) file_get_contents($f), true) : null;
    ok("le modèle « $nom » existe et se lit", is_array($j) && isset($j['scenes']) && is_array($j['scenes']) && $j['scenes'] !== []);
    ok("le modèle « $nom » passe nos propres règles", is_array($j) && tr_film_verifier($j['scenes']) === [],
        is_array($j) ? json_encode(tr_film_verifier($j['scenes']), JSON_UNESCAPED_UNICODE) : 'illisible');
}

echo "\nL'outil modele_film\n";
$appels = [];
$GLOBALS['tr_film_transport'] = function (string $m, string $c, ?array $j, int $t) use (&$appels) {
    $appels[] = [$m, $c, $j];
    if ($c === '/api/v1/films-trait/traits') return [200, ['traits' => [['src' => 'assets/cake.png', 'nom' => 'cake'], ['src' => 'assets/cherry.png', 'nom' => 'cherry']]]];
    if ($c === '/api/v1/films-trait/apercus') return [200, ['duree' => 4.0, 'largeur' => 480, 'apercus' => [['t' => 1.0, 'image' => base64_encode('jpeg1')], ['t' => 3.0, 'image' => base64_encode('jpeg2')]]]];
    if ($c === '/api/v1/films-trait') return [202, ['id' => str_repeat('a', 24)]];
    if (str_starts_with($c, '/api/v1/films-trait/')) return [200, ['id' => str_repeat('a', 24), 'status' => 'pret',
        'url' => 'http://srv/signage/stories/' . str_repeat('a', 24) . '.mp4', 'urlLeger' => 'http://srv/signage/stories/' . str_repeat('a', 24) . '-leger.mp4',
        'apercu' => 'http://srv/signage/stories/' . str_repeat('a', 24) . '.jpg']];
    return [404, ['error' => 'route inconnue']];
};
[$liste, $err] = tr_film_modele([]);
ok('sans nom : les modèles, les dessins de la régie, les couleurs, les polices et la forme d\'une scène', !$err
    && str_contains($liste, 'trait-produit') && str_contains($liste, 'assets/cherry.png') && str_contains($liste, '#8D1D2C') && str_contains($liste, '"kind": "trait"'));
ok('le NOIR n\'est pas proposé dans les couleurs', !str_contains($liste, '#000000'));
[$un, $err2] = tr_film_modele(['nom' => 'trait-produit']);
ok('avec un nom : la scène complète du modèle', !$err2 && str_contains($un, '"scenes"') && str_contains($un, 'assets/cake.png'));
[$non, $err3] = tr_film_modele(['nom' => 'trait-licorne']);
ok('un modèle inconnu est dit, avec la liste', $err3 && str_contains($non, 'trait-produit'));

echo "\nL'outil essayer_film : Troop voit son film, trois fois au plus\n";
$qid = tr_inserer('ai_tro_questions', ['texte' => 'fais un film', 'statut' => 'en_cours', 'personne_id' => 0, 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);
$ctx = ['question_id' => $qid];
$bon = ['scenes' => $scene([$trait(), $texte()])];
[$r1, $e1] = tr_film_essayer($bon, $ctx);
ok('les images reviennent à Claude dans le résultat de l\'outil', !$e1 && is_array($r1)
    && count(array_filter($r1, fn($b) => ($b['type'] ?? '') === 'image')) === 2, json_encode(array_column((array) $r1, 'type')));
ok('la scène part à la régie MISE AU PORTRAIT', isset(end($appels)[2]['scenes'][0]['layers'][0]['p']));
[$r2, $e2] = tr_film_essayer($bon, $ctx);
[$r3, $e3] = tr_film_essayer($bon, $ctx);
[$r4, $e4] = tr_film_essayer($bon, $ctx);
ok('le 4e essai est refusé (trois au plus)', !$e2 && !$e3 && $e4 && str_contains((string) $r4, 'Trois essais'));
[$rx, $ex] = tr_film_essayer(['scenes' => $scene([$trait(['color' => '#000000'])])], ['question_id' => $qid + 1]);
ok('un film hors design system n\'est même pas envoyé à la régie', $ex && str_contains((string) $rx, 'noir est interdit'));

echo "\nL'adresse que le navigateur du PDG peut ouvrir\n";
putenv('TROOPER_SIGNAGE_URL=http://127.0.0.1:8080/signage');
ok('une adresse de la boucle locale (Troop parle à la régie par 127.0.0.1) devient un chemin du même domaine',
    tr_film_adresse('http://127.0.0.1:8080/signage/stories/abc.mp4') === '/signage/stories/abc.mp4');
ok('la régie rend le chemin de SON service, sans le préfixe d\'Apache : il est remonté sur celui de son adresse',
    tr_film_adresse('http://127.0.0.1:8080/stories/abc.mp4') === '/signage/stories/abc.mp4'
    && tr_film_adresse('/stories/abc.mp4') === '/signage/stories/abc.mp4', tr_film_adresse('http://127.0.0.1:8080/stories/abc.mp4'));
ok('un préfixe déjà là n\'est pas remis deux fois', tr_film_adresse('/signage/stories/abc.mp4') === '/signage/stories/abc.mp4');
ok('une adresse publique (le stockage de la régie) est gardée entière',
    tr_film_adresse('https://stockage.example/signage/stories/abc.mp4') === 'https://stockage.example/signage/stories/abc.mp4');
ok('le vide reste vide', tr_film_adresse('') === '');
putenv('TROOPER_SIGNAGE_URL=http://127.0.0.1:8080');
ok('une régie servie à la racine : le chemin ne gagne aucun préfixe', tr_film_adresse('/stories/abc.mp4') === '/stories/abc.mp4');
putenv('TROOPER_SIGNAGE_URL=http://127.0.0.1:8080/signage');

echo "\nL'outil preparer_film : la régie rend, une action garde, rien n'est publié\n";
$avant = count($appels);
[$res, $erf] = tr_film_preparer(['scenes' => $scene([$trait(), $texte()]), 'titre' => 'Galette au trait', 'phrase' => 'La série au trait.'], $ctx);
ok('le film est rendu et son adresse donnée', !$erf && str_contains((string) $res, '.mp4'), (string) $res);
ok('la version légère 720 × 1280 pour Facebook est citée', str_contains((string) $res, '-leger.mp4') && str_contains((string) $res, '720 × 1280'));
ok('il est dit que rien n\'est publié', str_contains((string) $res, "Rien n'est publié"));
$act = tr_un("SELECT * FROM ai_tro_actions WHERE genre = 'film' ORDER BY id DESC");
$par = json_decode((string) ($act['params'] ?? '{}'), true);
ok('une action « film » garde le rendu, ses deux adresses et la scène', ($act['titre'] ?? '') === 'Galette au trait'
    && ($par['url_leger'] ?? '') !== '' && ($par['rendu'] ?? '') === str_repeat('a', 24) && isset($par['scenes'][0]['layers']));
ok('elle est rangée « faite » : il n\'y a rien à confirmer, rien ne part', ($act['statut'] ?? '') === 'faite');
$GLOBALS['tr_film_transport'] = fn(string $m, string $c, ?array $j, int $t) => $c === '/api/v1/films-trait'
    ? [422, ['error' => 'média absent : assets/inconnu.png']] : [404, ['error' => 'route inconnue']];
$n = count(tr_tous("SELECT id FROM ai_tro_actions WHERE genre = 'film'"));
[$res2, $erf2] = tr_film_preparer(['scenes' => $scene([$trait(), $texte()]), 'titre' => 'Raté'], $ctx);
ok('un refus de la régie est dit tel quel, et rien n\'est rangé', $erf2 && str_contains((string) $res2, 'média absent')
    && count(tr_tous("SELECT id FROM ai_tro_actions WHERE genre = 'film'")) === $n);
$GLOBALS['tr_film_transport'] = fn(string $m, string $c, ?array $j, int $t) => $c === '/api/v1/films-trait'
    ? [202, ['id' => str_repeat('b', 24)]] : [200, ['status' => 'erreur', 'error' => 'Chromium absent du serveur']];
[$res3, $erf3] = tr_film_preparer(['scenes' => $scene([$trait(), $texte()]), 'titre' => 'Raté 2'], $ctx);
ok('un rendu qui échoue est dit, sans action ni film inventé', $erf3 && str_contains((string) $res3, 'Chromium absent')
    && count(tr_tous("SELECT id FROM ai_tro_actions WHERE genre = 'film'")) === $n);

echo "\nLa fonction « films » : fermée par défaut, ouverte au back office\n";
$noms = array_map(fn($o) => $o['name'], tr_film_outils());
ok('les trois outils sont ceux de la fonction', $noms === TR_FILM_OUTILS, json_encode($noms));
ok('la fonction est SENSIBLE', TR_FONCTIONS['films'][3] === true);
ok('ses outils sont exactement ceux du catalogue', TR_FONCTIONS['films'][2] === TR_FILM_OUTILS);
foreach (['consultant', 'franchise'] as $profil) {
    ok("un $profil ne l'a pas par défaut", !in_array('films', TR_PROFILS_DEFAUT[$profil]['fonctions'], true));
    $p = ['id' => 7, 'profil' => $profil, 'plus' => [], 'moins' => [], 'magasins' => [], 'budget' => null, 'actif' => 1];
    $vus = array_column(tr_outils_permis(array_map(fn($n) => ['name' => $n], TR_FILM_OUTILS), $p), 'name');
    ok("les outils du film ne lui sont pas envoyés", $vus === [], json_encode($vus));
    $p['plus'] = ['films'];
    $vus2 = array_column(tr_outils_permis(array_map(fn($n) => ['name' => $n], TR_FILM_OUTILS), $p), 'name');
    ok("ouverts à lui (back office → Personnes), il les reçoit", $vus2 === TR_FILM_OUTILS, json_encode($vus2));
}
$inactif = ['id' => 7, 'profil' => 'consultant', 'plus' => ['films'], 'moins' => [], 'magasins' => [], 'budget' => null, 'actif' => 0];
ok('une personne désactivée ne les reçoit pas, même ouverts', array_column(tr_outils_permis(array_map(fn($n) => ['name' => $n], TR_FILM_OUTILS), $inactif), 'name') === []);
$pdg = ['id' => 0, 'profil' => 'pdg', 'plus' => [], 'moins' => [], 'magasins' => [], 'budget' => null, 'actif' => 1];
ok('le PDG les a toujours', array_column(tr_outils_permis(array_map(fn($n) => ['name' => $n], TR_FILM_OUTILS), $pdg), 'name') === TR_FILM_OUTILS);
$refus = tr_outil_executer('preparer_film', (object) [], ['permis' => ['essayer_film']]);
ok('un tour qui a sa liste d\'outils à lui n\'en exécute pas un autre', $refus[1] === true && str_contains((string) $refus[0], 'pas ouvert'));

echo "\n$ok réussite(s), $ko échec(s)\n";
exit($ko ? 1 : 0);
