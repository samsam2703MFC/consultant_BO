<?php
// Banc de l'équipe des agents, côté dashboard : le module du panel face au Troop local du banc (lancé par banc.php).
declare(strict_types=1);
[, $shop, $troop, $cockpit, $sortie] = $argv;
final class Db
{
    public static function rows(string $sql, array $a = []): array { return str_contains($sql, 'FROM erp_cles') ? [['cle' => 'erp_jeton_service', 'valeur' => 'jeton-du-banc'], ['cle' => 'tro_api_url', 'valeur' => $GLOBALS['troop']]] : []; }
    public static function row(string $sql, array $a = []): ?array { return null; }
    public static function exec(string $sql, array $a = []): int { return 0; }
}
final class PanelApi { public static function configured(): bool { return false; } public static function get(string $p): mixed { return null; } }
final class Anthropic { public static function config(): array { return ['cle' => '', 'espace' => '']; } public static function configured(): bool { return true; } }
function setting(string $k, mixed $d = null): mixed { return $d; }
function body(): array { return []; }
/** Les magasins : ceux de la production, lus en GET. */
function ep_stores(): array { $j = json_decode((string) file_get_contents($GLOBALS['cockpit'] . '/stores'), true); return is_array($j) ? ($j['stores'] ?? $j) : []; }
$racine = dirname(__DIR__, 5);
require "$racine/shared/src/erp_cles.php";
require "$racine/panel/src/assistant_magasin.php";
$E = agtPublic(agtEquipe((int) $shop)) + ['luLe' => date('H:i'), 'actif' => true];
file_put_contents("$sortie/equipe.json", json_encode($E, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
file_put_contents("$sortie/questions.json", json_encode(ep_assistant_questions(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
fwrite(STDERR, "équipe de « {$E['magasin']} » : " . count($E['agents']) . ' agents, Troop ' . ($E['troop'] ? 'répond' : 'muet') . "\n");
foreach ($E['agents'] as $a) {
    fwrite(STDERR, sprintf("  %-24s %-8s %-22s %s\n", $a['id'], (string) ($a['portee'] ?? '—'), (string) ($a['humeurNom'] ?: '—'), $a['phrase']));
    foreach ($a['aFaire'] as $f) { fwrite(STDERR, "      → {$f['faire']} | {$f['raison']} | {$f['bouton']}\n"); }
}
