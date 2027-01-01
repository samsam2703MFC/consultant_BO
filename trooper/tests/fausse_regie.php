<?php
// ============================================================================
//  Une fausse régie des écrans, pour les tests (01/01/2027) : les trois routes internes que Trooper appelle
//  (signage/server/api.js, `/api/v1/films-trait/…`). Elle ne dessine rien : elle rend des fichiers minuscules mais
//  VRAIS (un MP4 et un JPEG réduits à leur en-tête), et garde ce qu'on lui a demandé dans son journal, pour que le
//  test vérifie ce qui est parti (scènes au portrait, nom du film). Le vrai rendu est vérifié par `cd signage && npm test`.
//      FAUSSE_REGIE_JOURNAL=… php -S 127.0.0.1:<port> tests/fausse_regie.php
// ============================================================================
declare(strict_types=1);

$journal = (string) (getenv('FAUSSE_REGIE_JOURNAL') ?: sys_get_temp_dir() . '/fausse-regie.jsonl');
$etat = (string) (getenv('FAUSSE_REGIE_ETAT') ?: sys_get_temp_dir() . '/fausse-regie.json');
$chemin = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
// Apache sert la régie sous /signage ; son service, lui, écrit ses chemins à la racine. On accepte les deux, comme en ligne.
if (str_starts_with($chemin, '/signage/')) $chemin = substr($chemin, 8);
$corps = (array) (json_decode((string) file_get_contents('php://input'), true) ?: []);
$tracer = function (string $quoi, array $quoi2 = []) use ($journal) {
    @file_put_contents($journal, json_encode(['quoi' => $quoi] + $quoi2, JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND);
};
$rendre = function (int $code, array $j): void { http_response_code($code); header('Content-Type: application/json'); echo json_encode($j, JSON_UNESCAPED_UNICODE); exit; };

// Les octets : un MP4 et un JPEG minuscules mais reconnaissables à leurs premiers octets.
$MP4 = "\x00\x00\x00\x20ftypisom\x00\x00\x02\x00isomiso2avc1mp41" . str_repeat("\x00", 64);
$JPG = "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00\x01\x01\x00\x00\x01\x00\x01\x00\x00" . str_repeat("\x00", 32) . "\xFF\xD9";

if ($chemin === '/api/v1/films-trait/traits') {
    $tracer('traits');
    $rendre(200, ['traits' => [['src' => 'assets/cake.png', 'nom' => 'Galette'], ['src' => 'assets/crown.png', 'nom' => 'Couronne des rois'],
        ['src' => 'assets/croissant.png', 'nom' => 'Croissant']]]);
}
if ($chemin === '/api/v1/films-trait/apercus') {
    $tracer('apercus', ['scenes' => $corps['scenes'] ?? [], 'largeur' => $corps['largeur'] ?? null]);
    $n = max(1, count((array) ($corps['scenes'] ?? [])));
    $rendre(200, ['apercus' => array_map(static fn($i) => ['t' => 0.75 * ($i + 1), 'jpeg' => base64_encode($JPG)], range(0, $n - 1))]);
}
if ($chemin === '/api/v1/films-trait') {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') $rendre(405, ['error' => 'POST']);
    if (getenv('FAUSSE_REGIE_REFUSE')) { $tracer('refus'); $rendre(422, ['error' => 'la régie refuse ce film (essai)']); }
    $id = bin2hex(random_bytes(12));
    $tracer('film', ['id' => $id, 'scenes' => $corps['scenes'] ?? [], 'nom' => $corps['nom'] ?? '']);
    @file_put_contents($etat, json_encode([$id => ['nom' => (string) ($corps['nom'] ?? '')]] + (array) (json_decode((string) @file_get_contents($etat), true) ?: [])));
    $rendre(202, ['id' => $id]);
}
if (preg_match('#^/api/v1/films-trait/([a-f0-9]{24})$#', $chemin, $m)) {
    $rendre(200, ['status' => 'pret', 'url' => "/stories/{$m[1]}.mp4", 'urlLeger' => "/stories/{$m[1]}-leger.mp4", 'apercu' => "/stories/{$m[1]}.jpg"]);
}
if (preg_match('#^/stories/([a-f0-9]{24})(-leger)?\.(mp4|jpg)$#', $chemin, $m)) {
    $tracer('fichier', ['id' => $m[1], 'quoi' => ($m[2] ?: '') . '.' . $m[3]]);
    header('Content-Type: ' . ($m[3] === 'mp4' ? 'video/mp4' : 'image/jpeg'));
    echo $m[3] === 'mp4' ? $MP4 : $JPG;
    exit;
}
$rendre(404, ['error' => 'route inconnue : ' . $chemin]);
