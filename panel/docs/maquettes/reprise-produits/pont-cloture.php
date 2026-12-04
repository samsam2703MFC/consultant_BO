<?php
declare(strict_types=1);
/* Pont de capture (capturer.cjs, à côté ; jamais servi) : la Clôture du cockpit n'a pas sa base au banc ; ce pont fait tourner le VRAI code
 * (pfClotureTfbLu, pfVersCloture de panel/src/production_flux.php) contre le TF Buddy simulé du banc (production_sim.php),
 * avec le même état (TMPDIR partagé). Usage : php pont.php lire <date> | php pont.php ecrire <date> <json lignes> <json tfb> */
ob_start();
$R = $argv[1] === '--racine' ? $argv[2] : getcwd();
if ($argv[1] === '--racine') { array_splice($argv, 1, 2); }
final class Db { public static function rows(string $s, array $a = []): array { return []; } public static function row(string $s, array $a = []): ?array { return null; } public static function exec(string $s, array $a = []): int { return 1; } }
final class PanelApi
{
    public static ?string $jetonImpose = null;
    public static function config(): array { return ['base' => 'http://banc/tfb-sim']; }
    public static function configured(): bool { return true; }
    public static function sondeGet(string $p, int $t = 12): array { return ['code' => 403, 'corps' => null, 'erreur' => null]; }
    public static function requete(string $m, string $p, ?array $b = null, int $t = 20): array { return ['code' => 403, 'data' => null, 'erreur' => null]; }
    public static function getParallele(array $c, int $n = 4, int $t = 25): array { $o = []; foreach ($c as $k => $p) { $r = tfbmAppel('GET', $p); $o[$k] = $r !== null && $r['code'] === 200 ? $r['corps'] : null; } return $o; }
    public static function binaire(string $p): array { return [404, '', 'text/plain']; }
}
function tfbmJeton(): ?string { return 'pont.banc-magasin'; }
function tfbmCharge(string $j): ?array { return ['sub' => 57, 'shop' => 3]; }
function tfbmAppel(string $m, string $p, ?array $b = null, int $t = 25): ?array
{
    $u = parse_url($p); parse_str($u['query'] ?? '', $Q);
    $r = bancProduction($m, $u['path'], $Q, $b, true) ?? [404, ['description' => 'NOT_FOUND']];
    return ['code' => $r[0], 'corps' => $r[1], 'erreur' => null, 'compte' => 'magasin'];
}
function setting(string $k, mixed $d = null): mixed { return $d; }
function body(): array { return []; }
function journalAdd(string $a, string $k, ?string $p, string $m): void {}
require $R . '/panel/docs/maquettes/clients-panel/banc/achats_sim.php';
require $R . '/panel/docs/maquettes/clients-panel/banc/produits_sim.php';
require $R . '/panel/docs/maquettes/clients-panel/banc/production_sim.php';
require $R . '/panel/src/clients_panel.php';
require $R . '/panel/src/achats.php';
require $R . '/panel/src/caisse.php';
require $R . '/panel/src/boutique_tfb.php';
require $R . '/panel/src/production_tfb.php';
require $R . '/panel/src/production_flux.php';
$date = $argv[2];
$out = $argv[1] === 'lire' ? pfClotureTfbLu(3, $date)[1] : pfVersCloture(3, $date, json_decode($argv[3], true) ?: [], json_decode($argv[4], true) ?: []);
ob_end_clean();
echo json_encode($out, JSON_UNESCAPED_UNICODE);
