<?php
// ============================================================================
//  Banc de l'équipe des agents (04/12/2026) : la vraie chaîne, avec les chiffres de la production lus en GET seulement.
//  Un Troop local (SQLite vide, ses jauges et contrôles de départ) mesure chaque poste sur le cockpit en ligne, à travers
//  proxy_lecture.php (tout sauf GET : refusé) ; aucun contrôle n'« agit » (ni notification ni SMS). Puis le module du
//  dashboard (panel/src/assistant_agents.php) demande l'équipe d'un magasin à ce Troop, comme en ligne.
//      php panel/docs/maquettes/assistant-agents/banc/banc.php <dossier de sortie> [magasin=2]
//  Écrit <sortie>/equipe.json (GET /assistant/magasin/equipe) et <sortie>/questions.json (GET /assistant/magasin/questions).
// ============================================================================
declare(strict_types=1);
$sortie = rtrim((string) ($argv[1] ?? ''), '/');
$shop = (int) ($argv[2] ?? 2);
if ($sortie === '' || !is_dir($sortie)) { fwrite(STDERR, "usage : php banc.php <dossier de sortie> [magasin]\n"); exit(2); }
$racine = dirname(__DIR__, 5);
$tmp = sys_get_temp_dir() . '/banc-equipe-' . getmypid();
@mkdir("$tmp/donnees", 0770, true);
file_put_contents("$tmp/config.php", "<?php return ['dsn' => 'sqlite:$tmp/t.sqlite', 'user' => '', 'pass' => '', 'donnees' => '$tmp/donnees', 'boutiques' => '$tmp/aucune'];\n");
[$ps, $pk] = [18971, 18972];
putenv("TROOPER_CONFIG=$tmp/config.php");
putenv("TROOPER_COCKPIT_URL=http://127.0.0.1:$pk");
putenv('TROOPER_SOCIAL_JETON=jeton-du-banc');
putenv('TROOPER_SANS_SYNCHRO_AUTO=1');
foreach (['ANTHROPIC_API_KEY', 'WSM_ANTHROPIC_API_KEY', 'GITHUB_TOKEN', 'ELEVENLABS_API_KEY'] as $e) putenv($e);
$log = fn($n) => [1 => ['file', "$tmp/$n.log", 'a'], 2 => ['file', "$tmp/$n.log", 'a']];
$procs = [
    proc_open([PHP_BINARY, '-S', "127.0.0.1:$ps", '-t', "$racine/trooper/public/trooper"], $log('site'), $x1, "$racine/trooper/public/trooper", null),
    proc_open([PHP_BINARY, '-S', "127.0.0.1:$pk", __DIR__ . '/proxy_lecture.php'], $log('proxy'), $x2, null, null),
];
register_shutdown_function(function () use ($procs, $tmp) { foreach ($procs as $p) proc_terminate($p); exec('rm -rf ' . escapeshellarg($tmp)); });
usleep(700000);
require "$racine/trooper/src/tout.php";

tr_controles_graine();
foreach (tr_controles(null, true) as $c) { tr_controle_verifier($c, false); }   // false : vérifier sans agir
foreach (array_keys(tr_roles()) as $role) {
    $m = tr_jauge_mesurer($role, true);
    fwrite(STDERR, sprintf("  %-24s %s\n", $role, isset($m['score']) ? 'score ' . $m['score'] . ', humeur ' . $m['humeur'] : 'pas mesuré'));
}
$cmd = [PHP_BINARY, __DIR__ . '/panel_equipe.php', (string) $shop, "http://127.0.0.1:$ps/api", "http://127.0.0.1:$pk/consulant_bo/api/cockpit", $sortie];
passthru(implode(' ', array_map('escapeshellarg', $cmd)), $code);
exit($code);
