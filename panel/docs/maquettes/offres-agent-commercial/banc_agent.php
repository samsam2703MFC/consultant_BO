<?php
declare(strict_types=1);
/* Le banc du Spécialiste vente (04/12/2026) : le vrai écran (Vendre › Offres, offres.js) devant le vrai serveur de la boîte
 * et du poste, sur une base de TEST et une boîte locale (banc_agent_commun.php). Données FICTIVES.
 *   php panel/docs/maquettes/offres-agent-commercial/semer_agent.php                       (les offres, l'historique du poste)
 *   PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8402 panel/docs/maquettes/offres-agent-commercial/banc_agent.php
 *   puis http://127.0.0.1:8402/banc/ (le mot de passe de la boîte : BANC_PASS) ; node …/capturer_code.cjs pour les captures.
 *   GET /banc/agent-horloge : un passage de l'horloge de la boîte pour le magasin 3 (oaTourner), comme le cron. */
define('RACINE', dirname(__DIR__, 4));
$u = parse_url($_SERVER['REQUEST_URI'] ?? '/');
$chemin = rawurldecode($u['path'] ?? '/');

// Les fichiers : la page du banc, l'écran du dashboard, le design system.
if (!str_contains($chemin, '/api/cockpit') && $chemin !== '/banc/agent-horloge') {
    $f = match (true) {
        $chemin === '/banc/' || $chemin === '/banc' => __DIR__ . '/agent.html',
        str_starts_with($chemin, '/dashboard/') => RACINE . '/panel/public/dashboard/' . basename($chemin),
        str_starts_with($chemin, '/assets/') => RACINE . '/shared/public' . $chemin,
        default => '',
    };
    if ($f === '' || !is_file($f) || str_contains($chemin, '..')) { http_response_code(404); echo 'introuvable'; return true; }
    $types = ['html' => 'text/html', 'css' => 'text/css', 'js' => 'application/javascript', 'otf' => 'font/otf', 'woff2' => 'font/woff2', 'woff' => 'font/woff', 'ttf' => 'font/ttf', 'png' => 'image/png', 'svg' => 'image/svg+xml'];
    header('Content-Type: ' . ($types[pathinfo($f, PATHINFO_EXTENSION)] ?? 'application/octet-stream'));
    readfile($f); return true;
}

require __DIR__ . '/banc_agent_commun.php';
header('Content-Type: application/json; charset=utf-8');
if ($chemin === '/banc/agent-horloge') {
    $r = oaTourner('3', (array) bmCompte('3'));
    Db::exec('INSERT INTO ceo_app_setting VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)', ['boiteHorloge', json_encode(['le' => date('c'), 'rapport' => ['offres-suivi' => ['3' => $r]]], JSON_UNESCAPED_UNICODE)]);
    echo json_encode($r, JSON_UNESCAPED_UNICODE); return true;
}
$path = preg_replace('#^.*/api/cockpit#', '', $chemin);
parse_str($u['query'] ?? '', $_GET);
if ($path === '/exploitation/offres-client/pdf') { ep_offres_client_pdf(); }
try {
    $x = bancOffPage($_SERVER['REQUEST_METHOD'], $path) ?? bmRoute($_SERVER['REQUEST_METHOD'], $path);
} catch (Throwable $e) { http_response_code(500); $x = ['error' => get_class($e) . ' : ' . $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine()]; }
if ($x === null) { http_response_code(404); $x = ['error' => 'route inconnue au banc : ' . $path]; }
echo json_encode($x, JSON_UNESCAPED_UNICODE);
return true;
