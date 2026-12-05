<?php
declare(strict_types=1);

/**
 * La version du dashboard magasin (05/12/2026, après la mise en ligne de l'audit complet).
 *
 * Le dashboard est une seule page : ses scripts sont chargés une fois et restent en mémoire jusqu'au rechargement. Un
 * onglet ouvert avant une mise en ligne garde donc l'ancien code face au nouveau serveur (le 05/12, « Réseaux sociaux »
 * passé de GET à POST : les onglets déjà ouverts recevaient « méthode non admise »). Cette route donne l'empreinte du
 * code de la page ; le dashboard la relit et, quand elle change, propose de recharger.
 *
 * L'empreinte est celle du CONTENU (sha1) d'index.html et des scripts et feuilles qu'il charge : le déploiement donne à
 * tous les fichiers la même date, une date ne dirait rien. Elle est gardée dans un fichier temporaire tant que les dates
 * et les tailles des fichiers ne bougent pas. Lecture seule : aucune donnée d'un magasin, rien n'est écrit ailleurs.
 *
 * GET /dashboard/version → {version}
 */

/** Le dossier du code du dashboard. */
function dverDossier(): string
{
    return dirname(__DIR__) . '/public/dashboard';
}

/**
 * Les fichiers de la page : index.html, puis chaque `src` / `href` local qu'il nomme (les scripts et les feuilles).
 * « x.js » se lit à côté d'index.html ; « ../assets/… », « ../trooper/… » dans le site assemblé, s'il est là.
 *
 * @return list<string>
 */
function dverFichiers(): array
{
    $dos = dverDossier();
    $index = $dos . '/index.html';
    $html = is_file($index) ? (string) file_get_contents($index) : '';
    $out = [$index];
    preg_match_all('#\b(?:src|href)="([^"?\#:]+\.(?:js|css))"#', $html, $m);
    $public = function_exists('depotPublic') ? depotPublic() : dirname(__DIR__, 2) . '/public';
    foreach (array_unique($m[1]) as $rel) {
        $haut = str_starts_with($rel, '../');
        $sous = $haut ? substr($rel, 3) : $rel;
        if (str_contains($sous, '..')) { continue; }
        $f = ($haut ? $public : $dos) . '/' . $sous;
        if (is_file($f)) { $out[] = $f; }
    }
    return $out;
}

/** L'empreinte du code de la page (12 caractères), recalculée quand un fichier change de date ou de taille. */
function dverEmpreinte(): string
{
    $F = dverFichiers();
    $sig = '';
    foreach ($F as $f) { $sig .= $f . ':' . (int) @filemtime($f) . ':' . (int) @filesize($f) . ';'; }
    $cache = sys_get_temp_dir() . '/cockpit_dashboard_version_' . md5(__DIR__) . '.json';
    $c = is_file($cache) ? json_decode((string) @file_get_contents($cache), true) : null;
    if (is_array($c) && ($c['sig'] ?? '') === md5($sig) && is_string($c['version'] ?? null)) { return $c['version']; }
    $h = hash_init('sha1');
    foreach ($F as $f) { hash_update($h, basename($f) . "\0"); hash_update_file($h, $f); }
    $v = substr(hash_final($h), 0, 12);
    @file_put_contents($cache, json_encode(['sig' => md5($sig), 'version' => $v]), LOCK_EX);
    return $v;
}

function dverRoute(string $method, string $path): ?array
{
    if ($path !== '/dashboard/version') { return null; }
    if ($method !== 'GET') { http_response_code(405); header('Allow: GET'); return ['error' => 'méthode non admise']; }
    if (!headers_sent()) { header('Cache-Control: no-store'); }
    return ['version' => dverEmpreinte()];
}
