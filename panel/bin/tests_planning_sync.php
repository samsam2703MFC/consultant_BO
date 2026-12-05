#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Tests de la synchro du planning (panel/src/planning_sync.php) — base SQLite en mémoire, panel en doublure, données
 * fictives (05/12/2026, audit complet, part 2, B18).
 *
 *   php panel/bin/tests_planning_sync.php
 *
 * La fenêtre (J-7 → J+35) s'efface et se réécrit dans une transaction : un arrêt au milieu garde l'ancienne fenêtre ;
 * seuls les magasins relus perdent la leur (un magasin inactif garde ses services) ; un magasin muet annule le passage ;
 * une ligne refusée ne bloque pas les autres ; le détail d'une panne va au journal du serveur, pas dans la réponse.
 */
$ok = 0; $ko = 0;
function verifie(string $nom, bool $cond, string $detail = ''): void
{
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok  $nom\n"; }
    else { $ko++; echo "  KO  $nom" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}

/** La base : SQLite en mémoire ; `SHOW COLUMNS` et l'upsert de ceo_app_setting traduits. `$casse` : l'identifiant d'un
 *  service dont l'écriture arrête tout (une panne qui n'est pas un refus de ligne). */
final class Db
{
    static ?PDO $p = null;
    static ?int $casse = null;
    static ?int $refuse = null;
    static function pdo(): PDO { if (!self::$p) { self::$p = new PDO('sqlite::memory:'); self::$p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); } return self::$p; }
    static function fx(string $q): string
    {
        $q = str_replace('ceo_app_setting VALUES (?,?) ON DUPLICATE KEY UPDATE value = VALUES(value)', 'ceo_app_setting (key, value) VALUES (?,?) ON CONFLICT(key) DO UPDATE SET value = excluded.value', $q);
        return (string) preg_replace('/VALUES\((\w+)\)/', 'excluded.$1', str_replace('ON DUPLICATE KEY UPDATE', 'ON CONFLICT(id) DO UPDATE SET', $q));
    }
    static function exec(string $q, array $a = []): int
    {
        if (str_starts_with($q, 'INSERT INTO franchisee_employee_schedule') && self::$casse !== null && in_array(self::$casse, $a, true)) { throw new RuntimeException('connexion perdue (fictif)'); }
        if (str_starts_with($q, 'INSERT INTO franchisee_employee_schedule') && self::$refuse !== null && in_array(self::$refuse, $a, true)) { throw new PDOException('ligne refusée (fictif)'); }
        $s = self::pdo()->prepare(self::fx($q)); $s->execute($a); return $s->rowCount();
    }
    static function rows(string $q, array $a = []): array
    {
        if (preg_match('/^SHOW COLUMNS FROM (\w+)$/', $q, $m)) { return array_map(static fn ($c) => ['Field' => $c['name']], self::pdo()->query('PRAGMA table_info(' . $m[1] . ')')->fetchAll(PDO::FETCH_ASSOC)); }
        $s = self::pdo()->prepare($q); $s->execute($a); return $s->fetchAll(PDO::FETCH_ASSOC);
    }
    static function row(string $q, array $a = []): ?array { $r = self::rows($q, $a); return $r[0] ?? null; }
}
function setting(string $k, $d = null) { $r = Db::row('SELECT value FROM ceo_app_setting WHERE key = ?', [$k]); return $r ? json_decode($r['value'], true) : $d; }
function analyseListe($x) { return is_array($x) && array_is_list($x) ? $x : (is_array($x['data'] ?? null) ? $x['data'] : []); }
$JOURNAL = [];
function journalAdd(string $a, string $k, ?string $p, string $m): void { $GLOBALS['JOURNAL'][] = $m; }
final class PanelApi
{
    static array $rep = [];
    static array $lus = [];
    static function configured(): bool { return true; }
    static function getParallele(array $ch, int $f = 4): array { $o = []; foreach ($ch as $k => $p) { self::$lus[] = $p; $o[$k] = self::$rep[$p] ?? null; } return $o; }
}
require __DIR__ . '/../src/planning_sync.php';

$P = Db::pdo();
$P->exec('CREATE TABLE ceo_app_setting (key TEXT PRIMARY KEY, value TEXT)');
$P->exec('CREATE TABLE shops (id INTEGER PRIMARY KEY, active INT)');
$P->exec('CREATE TABLE franchisee_employee (id INTEGER PRIMARY KEY, id_shop INT, display_name TEXT, name TEXT, surname TEXT)');
$P->exec('CREATE TABLE franchisee_employee_schedule (id_schedule INTEGER PRIMARY KEY, id_employee INT, id_shop INT, start_hour TEXT, end_hour TEXT, work_date TEXT, create_timestamp TEXT)');
$P->exec('INSERT INTO shops VALUES (1, 1), (2, 1), (3, 0)');
$j = static fn (int $n) => date('Y-m-d', strtotime(($n >= 0 ? '+' : '') . $n . ' days'));
$sv = static fn (int $id, int $emp, int $shop, int $jour) => ['id_schedule' => $id, 'id_employee' => $emp, 'id_shop' => $shop, 'start_hour' => '07:00:00', 'end_hour' => '14:00:00', 'work_date' => $j($jour), 'name' => 'Prénom' . $emp, 'surname' => 'Fictif'];
$ins = $P->prepare('INSERT INTO franchisee_employee_schedule VALUES (?, ?, ?, ?, ?, ?, ?)');
foreach ([[100, 10, 1, -30], [101, 10, 1, 0], [201, 20, 2, 1], [301, 30, 3, 2]] as [$id, $e, $s, $d]) { $ins->execute([$id, $e, $s, '07:00:00', '14:00:00', $j($d), '2026-11-01 00:00:00']); }
$ids = static fn () => array_map('intval', array_column(Db::rows('SELECT id_schedule FROM franchisee_employee_schedule ORDER BY id_schedule'), 'id_schedule'));

echo "Un passage normal\n";
PanelApi::$rep = ['/shops/1/schedule' => [$sv(111, 10, 1, 0), $sv(112, 11, 1, 3), $sv(113, 10, 1, 60)], '/shops/2/schedule' => ['data' => [$sv(211, 20, 2, 0)]]];
$r = planningSync(true);
verifie('la fenêtre des magasins actifs est réécrite (hors fenêtre : rien)', ($r['ok'] ?? false) && $r['lignes'] === 3 && $r['recues'] === 3, json_encode($r));
verifie('B18 : le magasin inactif (3) garde son service de la fenêtre ; l’ancien service hors fenêtre reste', $ids() === [100, 111, 112, 211, 301], json_encode($ids()));
verifie('seuls les magasins actifs sont relus', PanelApi::$lus === ['/shops/1/schedule', '/shops/2/schedule']);
verifie('le référentiel des employés suit au passage', count(Db::rows('SELECT id FROM franchisee_employee')) === 3);

echo "Un arrêt au milieu (B18)\n";
$avant = Db::rows('SELECT * FROM franchisee_employee_schedule ORDER BY id_schedule');
PanelApi::$rep = ['/shops/1/schedule' => [$sv(121, 10, 1, 1), $sv(122, 11, 1, 2)], '/shops/2/schedule' => [$sv(221, 20, 2, 1)]];
Db::$casse = 122; $JOURNAL = [];
$jrn = (string) tempnam(sys_get_temp_dir(), 'psync'); $vieux = ini_set('error_log', $jrn);
$r = planningSync(true);
ini_set('error_log', (string) $vieux); Db::$casse = null;
verifie('B18 : la panne au deuxième service : rien n’a changé (l’effacement et le premier service sont annulés)', Db::rows('SELECT * FROM franchisee_employee_schedule ORDER BY id_schedule') === $avant, json_encode($ids()));
verifie('B18 : la réponse le dit, sans le texte de l’exception', ($r['ok'] ?? true) === false && str_contains($r['motif'] ?? '', 'l’ancienne est gardée') && !str_contains(json_encode($r), 'fictif'), json_encode($r));
verifie('B14 : le détail au journal du serveur ; le journal du cockpit dit que rien n’a changé', str_contains((string) file_get_contents($jrn), 'connexion perdue (fictif)') && str_contains(implode(' ', $JOURNAL), 'rien n’a changé'));
@unlink($jrn);
verifie('la transaction est fermée', !$P->inTransaction());
$r = planningSync(true);
verifie('le passage suivant réécrit la fenêtre', ($r['ok'] ?? false) && $ids() === [100, 121, 122, 221, 301], json_encode($ids()));

echo "Ce qui ne change pas\n";
Db::$refuse = 122;
$r = planningSync(true);
Db::$refuse = null;
verifie('une ligne refusée ne bloque pas les autres', ($r['ok'] ?? false) && $r['lignes'] === 2 && $ids() === [100, 121, 221, 301], json_encode([$r, $ids()]));
PanelApi::$rep['/shops/2/schedule'] = null;
$r = planningSync(true);
verifie('un magasin muet : le passage est annulé, rien n’est effacé', ($r['ok'] ?? true) === false && $ids() === [100, 121, 221, 301]);
$src = (string) file_get_contents(__DIR__ . '/../src/planning_sync.php');
verifie('B18 : le DELETE ne vise que les magasins relus, dans la transaction', str_contains($src, '$pdo->beginTransaction();') && str_contains($src, "' AND id_shop IN ('") && str_contains($src, '$pdo->rollBack();'));

echo "\n$ok ok, $ko KO\n";
exit($ko > 0 ? 1 : 0);
