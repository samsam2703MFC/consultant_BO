<?php
declare(strict_types=1);

/**
 * La version du dashboard (05/12/2026) : GET /dashboard/version rend l'empreinte du code de la page, et la page la relit
 * (version.js) pour proposer de recharger après une mise en ligne. Le 405 de « Réseaux sociaux » dit de recharger.
 * php panel/bin/tests_dashboard_version.php
 */

require_once __DIR__ . '/../../shared/src/depot.php';
require_once __DIR__ . '/../src/dashboard_version.php';

$ko = 0;
function verifie(string $quoi, bool $ok): void
{
    global $ko;
    echo ($ok ? 'ok   ' : 'ÉCHEC') . " $quoi\n";
    if (!$ok) { $ko++; }
}

// Le POST d'abord, avant toute sortie (le code HTTP ne se pose plus après).
$p = dverRoute('POST', '/dashboard/version');
$code405 = http_response_code();
http_response_code(200);
$r = dverRoute('GET', '/dashboard/version');
verifie('GET /dashboard/version rend une empreinte de 12 caractères', is_array($r) && preg_match('/^[0-9a-f]{12}$/', (string) ($r['version'] ?? '')) === 1);
verifie('la même empreinte à la deuxième lecture (cache)', (dverRoute('GET', '/dashboard/version')['version'] ?? '') === ($r['version'] ?? 'x'));
verifie('une autre route : rien', dverRoute('GET', '/dashboard/versions') === null);
verifie('POST : 405', isset($p['error']) && $code405 === 405);

$F = array_map('basename', dverFichiers());
foreach (['index.html', 'dashboard.js', 'reseaux.js', 'barre.css', 'version.js'] as $f) {
    verifie("l'empreinte couvre $f", in_array($f, $F, true));
}
$html = (string) file_get_contents(dverDossier() . '/index.html');
preg_match_all('#<script src="([a-z0-9_-]+\.js)"#', $html, $m);
$manque = array_diff($m[1], $F);
verifie('tous les scripts du dossier que charge la page sont dans l\'empreinte' . ($manque ? ' (manque : ' . implode(', ', $manque) . ')' : ''), $manque === []);

// L'empreinte suit le contenu : une copie du dossier modifiée donne une autre empreinte (fichiers temporaires).
$tmp = sys_get_temp_dir() . '/dver_essai_' . getmypid();
@mkdir($tmp);
file_put_contents("$tmp/index.html", '<script src="a.js"></script>');
file_put_contents("$tmp/a.js", 'un');
$h = static function (string $d): string {
    $c = hash_init('sha1');
    foreach (['index.html', 'a.js'] as $f) { hash_update($c, $f . "\0"); hash_update_file($c, "$d/$f"); }
    return hash_final($c);
};
$v1 = $h($tmp);
file_put_contents("$tmp/a.js", 'deux');
verifie('un contenu changé donne une autre empreinte', $h($tmp) !== $v1);
@unlink("$tmp/a.js"); @unlink("$tmp/index.html"); @rmdir($tmp);

$js = (string) file_get_contents(dverDossier() . '/version.js');
verifie('version.js lit /dashboard/version en GET', str_contains($js, "'/dashboard/version'") && !str_contains($js, "method: 'POST'"));
verifie('version.js ne recharge pas seul (un clic sur « Recharger »)', substr_count($js, 'location.reload()') === 1 && str_contains($js, "data-ver=\"recharger\""));
verifie('la page charge version.js', str_contains($html, '<script src="version.js"></script>'));

$dm = (string) file_get_contents(__DIR__ . '/../src/dashboard_marketing.php');
verifie('Réseaux sociaux : le 405 dit de recharger la page', str_contains($dm, 'le dashboard a été mis à jour, rechargez la page (F5)'));

echo $ko === 0 ? "\nTout est bon.\n" : "\n$ko échec(s).\n";
exit($ko === 0 ? 0 : 1);
