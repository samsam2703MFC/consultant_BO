<?php
// Un faux module Social (dépôt marketing, api/social/src/troop.php) pour les tests : les Pages, le brouillon et son
// aperçu, la publication. L'état (posts, publications) est gardé dans le fichier FAUX_SOCIAL_ETAT.
// Le public du module : le catalogue du design system (extrait de tests/ds-catalogue.js) et ses images (PNG dessinés ici).
$p = (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($p === '/ds-catalogue.js') { header('Content-Type: text/javascript'); readfile(__DIR__ . '/ds-catalogue.js'); exit; }
// Le Marketing (même faux serveur) : les boutiques et leur logo (Halle en a un, Corbais non).
if ($p === '/catalogue-charter/checks') {
    header('Content-Type: application/json');
    echo json_encode(['success' => true, 'data' => ['shops' => [['id' => 1, 'erpShopId' => 4, 'name' => 'Halle', 'logoUrl' => 'http://127.0.0.1:18935/img/logo-halle.png'],
        ['id' => 2, 'erpShopId' => 6, 'name' => 'Corbais', 'logoUrl' => null]]]]);
    exit;
}
if (preg_match('#^/img/[\w/.-]+\.png$#', $p)) {
    file_put_contents((string) getenv('FAUX_SOCIAL_ETAT') . '.img', $p . "\n", FILE_APPEND);
    $im = imagecreatetruecolor(300, 120); imagefill($im, 0, 0, imagecolorallocate($im, 245, 239, 228));
    header('Content-Type: image/png'); imagepng($im); exit;
}
header('Content-Type: application/json');
if (($_SERVER['HTTP_X_SERVICE_TOKEN'] ?? '') !== 'jeton-social-test') { http_response_code(401); echo json_encode(['error' => 'jeton de service']); exit; }
$f = (string) getenv('FAUX_SOCIAL_ETAT');
$etat = is_file($f) ? (json_decode((string) file_get_contents($f), true) ?: []) : [];
$etat += ['posts' => [], 'publications' => 0];
$pages = [['id' => 'marque', 'nom' => "L'Atelier By", 'marque' => true, 'facebook' => true, 'langues' => ['fr', 'nl']],
    ['id' => '4', 'nom' => 'Halle', 'marque' => false, 'facebook' => true, 'langues' => ['fr', 'nl']],
    ['id' => '5', 'nom' => 'Wavre', 'marque' => false, 'facebook' => false, 'langues' => ['fr']],
    ['id' => '7', 'nom' => 'Ninove', 'marque' => false, 'facebook' => true, 'langues' => ['nl']]];
$noms = array_column($pages, 'nom', 'id');
$chemin = (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$corps = json_decode((string) file_get_contents('php://input'), true) ?: [];
$rendre = function (array $p) use ($noms): array {
    return ['post' => ['id' => $p['id'], 'titre' => $p['titre'], 'statut' => $p['statut'], 'publieLe' => $p['publieLe'] ?? null,
            'programmeLe' => $p['programmeLe'] ?? null, 'erreur' => null, 'echecs' => []],
        'apercu' => ['pages' => array_map(fn($id) => ['id' => $id, 'nom' => $noms[$id], 'message' => str_replace('{ville}', $noms[$id], $id === '7' ? $p['texteNl'] : $p['texte'])], $p['pages']),
            'images' => $p['image'] ? [$p['image']] : []],
        'publiees' => $p['statut'] === 'Publié' ? $p['pages'] : []];
};
if ($_SERVER['REQUEST_METHOD'] === 'GET' && $chemin === '/bilan') {
    // Les lignes par boutique (comme le vrai bilan) : la jauge du community manager les lit (src/boutiques.php, tests/boutiques.php).
    echo json_encode(['periode' => $_GET['periode'] ?? 'semaine', 'forcer' => isset($_GET['forcer']), 'posts' => 12, 'lignes' => [
        ['id' => '2', 'nom' => 'Berlo - Corbais', 'posts' => 0, 'quota' => 3, 'aTraiter' => 1, 'enRetard' => 0, 'note' => 4.6],
        ['id' => '4', 'nom' => 'Halle', 'posts' => 3, 'quota' => 3, 'aTraiter' => 0, 'enRetard' => 0, 'note' => 4.8]]]);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'GET' && $chemin === '/integration/pages') { echo json_encode(['pages' => $pages]); exit; }
// Les liens partagés (04/12/2026, Sam : « pouvoir lui partager des liens Instagram ou fb ») : comme le vrai module, un lien
// Instagram ou Facebook est lu (oEmbed) et analysé ; un autre lien, ou un lien que le module refuse (« /refuse/ ») : 422 ;
// un lien illisible (« /prive/ ») : 502. Chaque adresse reçue est gardée (liens), pour voir ce qui n'est jamais arrivé ici.
if ($_SERVER['REQUEST_METHOD'] === 'GET' && $chemin === '/integration/liens') {
    $u = (string) ($_GET['url'] ?? '');
    $etat['liens'][] = $u;
    file_put_contents($f, json_encode($etat));
    $h = strtolower((string) parse_url($u, PHP_URL_HOST));
    if (!in_array($h, ['instagram.com', 'www.instagram.com', 'facebook.com', 'www.facebook.com', 'm.facebook.com', 'fb.watch', 'fb.com'], true) || str_contains($u, '/refuse/')) {
        http_response_code(422); echo json_encode(['error' => 'ce lien n\'est pas un post, un reel ou une Page Instagram ou Facebook']); exit;
    }
    if (str_contains($u, '/prive/')) { http_response_code(502); echo json_encode(['error' => 'lien illisible : compte privé']); exit; }
    $ig = str_contains($h, 'instagram');
    echo json_encode(['lien' => ['url' => $u, 'reseau' => $ig ? 'instagram' : 'facebook', 'genre' => str_contains($u, '/reel/') ? 'reel' : 'post',
            'auteur' => 'boulangerie.concurrente', 'texte' => 'Notre croissant au beurre, feuilleté en 27 couches. Venez vite !',
            'image' => 'https://scontent.cdninstagram.com/v/croissant-concurrent.jpg', 'titre' => 'Le croissant du dimanche', 'lu' => 'oembed'],
        'analyse' => ['sujet' => 'un croissant en gros plan', 'ton' => 'gourmand, familier', 'miseEnPage' => 'photo carrée, texte court en bas',
            'idee' => 'montrer le feuilletage de près'],
        'erreur' => null], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
// Les modèles de « Créer un post » et le catalogue d'une boutique (04/12/2026), comme le vrai module.
if ($_SERVER['REQUEST_METHOD'] === 'GET' && $chemin === '/integration/modeles') {
    echo json_encode(['modeles' => [
        ['id' => 'fp-remise', 'nom' => 'Promotion en %', 'facebook' => true, 'champs' => ['pages', 'produit', 'remise', 'du', 'au', 'photo'], 'remise' => ['min' => 10, 'max' => 30], 'texte' => '-{remise} % sur {produit}'],
        ['id' => 'ft-ig', 'nom' => 'Instagram seul', 'facebook' => false, 'champs' => ['pages']]]]);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'GET' && $chemin === '/integration/catalogue') {
    if (($_GET['page'] ?? '') !== '4') { http_response_code(422); echo json_encode(['error' => 'page : l’id d’une boutique']); exit; }
    $prods = [['id' => 'p1', 'nom' => 'Brioche', 'nomNl' => 'Brioche', 'prix' => '4.20', 'gamme' => 'Viennoiserie', 'photoWebshop' => true],
        ['id' => 'p9', 'nom' => 'Pain gris', 'nomNl' => 'Grijs brood', 'prix' => '3.10', 'gamme' => 'Pain', 'photoWebshop' => false]];
    $q = mb_strtolower((string) ($_GET['q'] ?? ''));
    echo json_encode(['page' => ['id' => '4', 'nom' => 'Halle'], 'produits' => array_values(array_filter($prods, fn($p) => $q === '' || str_contains(mb_strtolower($p['nom']), $q)))]);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $chemin === '/integration/posts' && isset($corps['modele'])) {
    $etat['corps_modele'][] = $corps;
    if ($corps['modele'] !== 'fp-remise') { file_put_contents($f, json_encode($etat)); http_response_code(422); echo json_encode(['error' => 'modèle inconnu ou fermé : ' . $corps['modele']]); exit; }
    if (($corps['remise'] ?? 0) > 30) { file_put_contents($f, json_encode($etat)); http_response_code(422); echo json_encode(['error' => 'remise : entre 10 et 30 %.']); exit; }
    $msg = fn($id) => $id === '7' ? "-{$corps['remise']} % op brioche in Ninove" : "-{$corps['remise']} % sur la brioche à " . $noms[$id];
    ob_start(); $im = imagecreatetruecolor(1080, 1080); imagefill($im, 0, 0, imagecolorallocate($im, 141, 29, 44)); imagejpeg($im, null, 90); $jpg = (string) ob_get_clean();
    if (!empty($corps['essai'])) {
        file_put_contents($f, json_encode($etat));
        echo json_encode(['essai' => true, 'modele' => 'fp-remise', 'titre' => 'Promotion', 'visuels' => count($corps['pages']),
            'pages' => array_map(fn($id) => ['id' => $id, 'nom' => $noms[$id], 'langues' => $id === '7' ? ['nl'] : ['fr'], 'message' => $msg($id), 'image' => 'data:image/jpeg;base64,' . base64_encode($jpg)], $corps['pages'])]);
        exit;
    }
    $id = 'troop-' . (count($etat['posts']) + 1);
    $p = ['id' => $id, 'titre' => 'Promotion — Brioche', 'statut' => 'Brouillon', 'texte' => $msg('4'), 'texteNl' => $msg('7'),
        'image' => 'https://social.test/uploads/202612/modele.jpg', 'pages' => $corps['pages']];
    $etat['posts'][$id] = $p;
    file_put_contents($f, json_encode($etat));
    http_response_code(201); echo json_encode($rendre($p) + ['modele' => 'fp-remise']); exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $chemin === '/integration/posts') {
    $id = 'troop-' . (count($etat['posts']) + 1);
    $p = ['id' => $id, 'titre' => mb_substr((string) ($corps['texte'] ?? $corps['texteNl']), 0, 60), 'statut' => 'Brouillon', 'texte' => (string) ($corps['texte'] ?? ''),
        'texteNl' => (string) ($corps['texteNl'] ?? ''),
        'image' => (string) ($corps['image'] ?? ''), 'pages' => (array) ($corps['pages'] ?? ['marque'])];
    // Comme le vrai module : un visuel en data: est écrit en fichier ; l'aperçu donne son adresse publique.
    if (str_starts_with($p['image'], 'data:')) { $etat['visuels'][] = $p['image']; $p['image'] = 'https://social.test/uploads/202611/' . count($etat['visuels']) . '.png'; }
    $etat['posts'][$id] = $p;
    file_put_contents($f, json_encode($etat));
    http_response_code(201); echo json_encode($rendre($p)); exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && preg_match('#^/integration/posts/(troop-\d+)/publier$#', $chemin, $m) && isset($etat['posts'][$m[1]])) {
    $p = &$etat['posts'][$m[1]];
    if ($p['statut'] !== 'Publié') { $p['statut'] = 'Publié'; $p['publieLe'] = date('c'); $etat['publications']++; }
    file_put_contents($f, json_encode($etat));
    echo json_encode($rendre($p)); exit;
}
// Programmer (comme le vrai module : un brouillon, une date et une heure à venir) ; compté à part, rien n'est publié.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && preg_match('#^/integration/posts/(troop-\d+)/programmer$#', $chemin, $m) && isset($etat['posts'][$m[1]])) {
    $p = &$etat['posts'][$m[1]];
    $t = strtotime(($corps['date'] ?? '') . ' ' . ($corps['heure'] ?? ''));
    if (!$t || $t < time() + 300) { http_response_code(422); echo json_encode(['error' => 'l’heure doit être à venir']); exit; }
    $p['statut'] = 'Programmé'; $p['programmeLe'] = $corps['date'] . ' ' . $corps['heure'];
    $etat['programmations'] = ($etat['programmations'] ?? 0) + 1;
    file_put_contents($f, json_encode($etat));
    echo json_encode($rendre($p)); exit;
}
http_response_code(404); echo json_encode(['error' => 'route inconnue']);
