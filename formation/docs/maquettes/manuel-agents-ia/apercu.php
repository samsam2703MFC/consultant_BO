<?php
declare(strict_types=1);

/*
 * L'aperçu local du manuel « L'équipe IA » : ce que GET /formation/equipe-ia rendrait, depuis le code seul.
 *   php formation/docs/maquettes/manuel-agents-ia/apercu.php <dossier>
 * Écrit <dossier>/doc.json (Troop sur une base neuve : ses valeurs d'origine ; puis l'assemblage et le semis néerlandais)
 * et assemble le site dans <dossier>/site. Ensuite : node apercu.cjs <dossier>/site <dossier>/doc.json <dossier>/sortie fr|nl
 * Rien n'est lu au serveur : un réglage changé au back office de Troop n'y est pas.
 */
$racine = dirname(__DIR__, 4);
$dossier = rtrim((string) ($argv[1] ?? ''), '/');
if ($dossier === '' || (!is_dir($dossier) && !mkdir($dossier, 0775, true))) { fwrite(STDERR, "usage : php apercu.php <dossier>\n"); exit(2); }

final class Db { public static function config(): array { return []; } }
require $racine . '/panel/src/assistant_agents.php';
require $racine . '/panel/src/offres_agent.php';
require $racine . '/panel/src/assistant_rapports.php';
require $racine . '/formation/src/equipe_ia.php';

$troop = json_decode((string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($racine . '/formation/bin/tests_equipe_ia.php') . ' --troop 2>/dev/null'), true);
if (!is_array($troop) || empty($troop['postes'])) { fwrite(STDERR, "Troop n'a rien rendu\n"); exit(1); }
$doc = eiaAssembler($troop);
$semis = eiaSemis();
$nl = []; $manque = [];
foreach (eiaTextes($doc) as $fr) { if (isset($semis[$fr])) { $nl[$fr] = $semis[$fr]; } else { $manque[] = $fr; } }
file_put_contents($dossier . '/doc.json', json_encode($doc + ['nl' => (object) $nl, 'aTraduire' => $manque, 'passe' => null, 'luLe' => date('c'), 'ancien' => false], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($racine . '/shared/bin/assembler_public.php') . ' ' . escapeshellarg($dossier . '/site') . ' >/dev/null', $code);
echo count($doc['agents']) . ' agents, ' . count($nl) . ' textes traduits, ' . count($manque) . " à traduire\n";
exit($code);
