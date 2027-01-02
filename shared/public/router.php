<?php
/**
 * Routeur pour le serveur de développement PHP :
 *   php -S 0.0.0.0:8080 -t public public/router.php
 *
 * /api/cockpit/*, /formation/api/cockpit/*, /commercial/api/cockpit/*, /suivi-franchise/api/cockpit/*,
 * /formation-candidats/api/cockpit/*, /ouvertures/api/cockpit/*, /ouvertures/formation/api/cockpit/*,
 * /suivi-franchise/api/app/*, /suivi-franchise/api/formation-app/*  → API REST
 * /ouvertures/formation/*  → les fichiers de /formation/ (le portail Ouvertures, 16/12/2026 : la même application)
 * /commercial/assets/*, /suivi-franchise/assets/*, /formation-candidats/assets/*  → le dossier assets/ du site (la garde
 *                   des portails), seulement un fichier qui y est vraiment (un chemin avec « .. » refusé) ; sinon 404
 * /api/v1/erp/dimona/* et /hr/api/v1/erp/dimona/* → API du module RH (public/api/hr)
 * fichiers réels  → servis tels quels
 * dossier avec son index.html (tablette/, planogramme/…) → cet index.html
 * fichier absent sous tablette/, formation/, uploads/, suivi-franchise/ ou formation-candidats/ → 404, comme le .htaccess
 * tout le reste   → index.html (SPA)
 */
$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

// Le module Formation appelle l'API à côté de lui (formation/api/cockpit), comme sur le serveur.
// Le portail Commercial aussi (commercial/api/cockpit, 19/11/2026), le Suivi franchisé (suivi-franchise/api/cockpit, 12/12/2026)
// et la Formation des candidats (formation-candidats/api/cockpit, 12/12/2026). Les deux applications du Suivi franchisé
// (franchisé, formateurs : formation/public/suivi-franchise/app/ et formation/) appellent ../api/app/… et
// ../api/formation-app/… : le même contrôleur (shared/public/api/index.php les ramène à /formation/suivi-franchise/…).
// Comparées sur le chemin décodé, barres obliques fusionnées : celui qu'Apache rapproche de son AliasMatch.
if (str_starts_with($uri, '/api/cockpit') || str_starts_with($uri, '/formation/api/cockpit') || str_starts_with($uri, '/commercial/api/cockpit')
    || str_starts_with($uri, '/suivi-franchise/api/cockpit') || str_starts_with($uri, '/formation-candidats/api/cockpit')
    || str_starts_with($uri, '/invest/api/cockpit')   // les investisseurs (invest/, 02/01/2027)
    || str_starts_with($uri, '/ouvertures/api/cockpit') || str_starts_with($uri, '/ouvertures/formation/api/cockpit')
    || preg_match('#^/suivi-franchise/api/(app|formation-app)(/|$)#', (string) preg_replace('#/+#', '/', rawurldecode($uri)))) {
    require __DIR__ . '/api/index.php';
    return true;
}
// Le module RH (/hr) appelle son API à côté de lui, comme derrière l'alias Apache.
if (str_contains($uri, '/api/v1/erp/dimona')) {
    require __DIR__ . '/../../pilotage-reseau/public/api/hr/index.php';
    return true;
}
// Le site assemblé (réorganisation du 19/11/2026) : -t public, des liens vers le public/ de chaque domaine
// (php shared/bin/assembler_public.php public). Sans lui, le dossier de ce routeur.
$site = rtrim((string) ($_SERVER['DOCUMENT_ROOT'] ?? '') ?: __DIR__, '/');
// Les fichiers communs du cockpit sous /commercial/assets/ (la Prospection du portail Commercial, 19/11/2026) et
// /suivi-franchise/assets/ et /formation-candidats/assets/ (la garde de ces pages, 12/12/2026), comme les alias Apache de
// shared/bin/deploy.sh.
// Seulement un fichier SOUS assets/ : un chemin qui contient « .. » (ou un octet nul) est refusé — pas de realpath : le site
// assemblé est fait de liens vers les dossiers des domaines, le vrai chemin d'un fichier d'assets/ est ailleurs.
// Le portail Ouvertures (16/12/2026) : /ouvertures/formation/… sert les fichiers de /formation/ (Apache : un second alias).
if (preg_match('#^/ouvertures/formation(/.*)?$#', $uri, $m)) {
    $rel = '/formation' . ($m[1] ?? '/');
    if (str_ends_with($rel, '/')) { $rel .= 'index.html'; }
    if (!isset($m[1])) { header('Location: /ouvertures/formation/', true, 301); return true; }
    if (str_contains(rawurldecode($uri), '..') || str_contains($rel, "\0") || !is_file($site . $rel)) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Fichier absent';
        return true;
    }
    $types = ['html' => 'text/html; charset=utf-8', 'css' => 'text/css', 'js' => 'text/javascript', 'json' => 'application/json', 'png' => 'image/png', 'svg' => 'image/svg+xml', 'jpg' => 'image/jpeg', 'otf' => 'font/otf', 'ttf' => 'font/ttf', 'woff2' => 'font/woff2'];
    header('Content-Type: ' . ($types[strtolower(pathinfo($rel, PATHINFO_EXTENSION))] ?? 'application/octet-stream'));
    readfile($site . $rel);
    return true;
}
foreach (['/commercial', '/suivi-franchise', '/formation-candidats', '/ouvertures', '/invest'] as $portail) {
    if (!str_starts_with($uri, $portail . '/assets/')) { continue; }
    $rel = substr($uri, strlen($portail));
    $fichier = $site . $rel;
    if (str_contains(rawurldecode($uri), '..') || str_contains($rel, "\0") || !is_file($fichier)) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Fichier absent';
        return true;
    }
    $types = ['css' => 'text/css', 'js' => 'text/javascript', 'png' => 'image/png', 'svg' => 'image/svg+xml', 'otf' => 'font/otf', 'ttf' => 'font/ttf', 'woff2' => 'font/woff2'];
    header('Content-Type: ' . ($types[strtolower(pathinfo($fichier, PATHINFO_EXTENSION))] ?? 'application/octet-stream'));
    readfile($fichier);
    return true;
}
if ($uri !== '/' && is_file($site . $uri)) {
    // Le serveur intégré ne connaît pas le type du manifeste d'une PWA.
    if (str_ends_with($uri, '.webmanifest')) {
        header('Content-Type: application/manifest+json');
        readfile($site . $uri);
        return true;
    }
    return false; // fichier statique
}
if ($uri !== '/' && is_dir($site . $uri) && is_file(rtrim($site . $uri, '/') . '/index.html')) {
    // Sans la barre finale, les chemins relatifs de la page (./assets/…) partiraient du dossier parent.
    if (!str_ends_with($uri, '/')) {
        $q = parse_url($_SERVER['REQUEST_URI'], PHP_URL_QUERY);
        header('Location: ' . $uri . '/' . ($q ? '?' . $q : ''), true, 301);
        return true;
    }
    return false; // le serveur intégré sert l'index.html du dossier
}
// Le Suivi franchisé et la Formation des candidats (12/12/2026) : un fichier absent rend un 404, jamais le shell du
// cockpit en 200 (comme le .htaccess du site).
if (preg_match('#^/(tablette|formation|uploads|assistant/uploads|suivi-franchise|formation-candidats|ouvertures|invest)(/|$)#', $uri)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Fichier absent';
    return true;
}
require __DIR__ . '/index.html';
return true;
