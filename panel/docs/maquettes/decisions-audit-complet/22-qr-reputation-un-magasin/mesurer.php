<?php
// Décision 22 de l'audit complet : ce que lisait GET /dashboard/marketing/qr-codes jusqu'au 05/12/2026 (ep_reputation,
// tout le réseau) et ce que lit la fiche d'un seul magasin. Le vrai code du dépôt (les mêmes `require` que
// shared/public/api/index.php), une base de TEST (réputation FICTIVE de semer.php), un PDO qui note chaque requête.
// Codé le 05/12/2026 : la lecture réduite est dans le code servi (reputationFiche, shared/src/endpoints.php ;
// ep_dashboard_qr_codes et ep_dashboard_note_google, panel/src/qr_magasin.php) ; c'est la route d'AVANT qui est gardée
// ici, mot pour mot, pour la comparaison. Le rail aussi : ce qu'il tirait de GET /marketing/avis (la note, les avis, la
// cible) face à GET /dashboard/marketing/note-google. Rien ne sort : aucun appel réseau.
//   COCKPIT_DB_NAME=cockpit_test_p8 COCKPIT_DB_USER=banc COCKPIT_DB_PASSWORD=banc COCKPIT_DB_HOST=127.0.0.1 php mesurer.php <racine du dépôt> [magasin] [tours]
declare(strict_types=1);
ob_start();
$racine = rtrim($argv[1] ?? '', '/'); $shop = $argv[2] ?? '3'; $tours = (int) ($argv[3] ?? 200);
$api = $racine . '/shared/public/api';
if (preg_match('/^cockpit_test(_[a-z0-9]+)?$/', (string) getenv('COCKPIT_DB_NAME')) !== 1) { fwrite(STDERR, "base de TEST attendue (COCKPIT_DB_NAME=cockpit_test…)\n"); exit(1); }
foreach (file($api . '/index.php') as $l) {
    if (preg_match("#^require(_once)? __DIR__ \\. '([^']+)';#", $l, $m)) { require_once $api . $m[2]; }
}
final class PdoJournal extends PDO
{
    public array $journal = [];
    public function prepare(string $q, array $o = []): PDOStatement|false { $this->journal[] = preg_replace('/\s+/', ' ', trim($q)); return parent::prepare($q, $o); }
    public function query(string $q, ?int $m = null, mixed ...$a): PDOStatement|false { $this->journal[] = preg_replace('/\s+/', ' ', trim($q)); return parent::query($q); }
    public function exec(string $q): int|false { $this->journal[] = preg_replace('/\s+/', ' ', trim($q)); return parent::exec($q); }
}
$c = Db::config()['db'];
$pdo = new PdoJournal("mysql:host={$c['host']};port={$c['port']};dbname={$c['name']};charset={$c['charset']}", $c['user'], $c['password'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);
$rp = new ReflectionProperty('Db', 'pdo'); $rp->setAccessible(true); $rp->setValue(null, $pdo);

/* ── La route d'avant le 05/12/2026, mot pour mot (panel/src/qr_magasin.php au commit 4b0bcbd6e) ─────────────────────── */
function ep_dashboard_qr_codes_avant(): array
{
    $shop = trim((string) ($_GET['shop'] ?? ''));
    if (!preg_match('/^\d{1,6}$/', $shop) || (int) $shop <= 0) { http_response_code(400); return ['error' => 'shop manquant']; }
    $r = function_exists('ep_reputation') ? ep_reputation() : ['indispo' => true, 'raison' => 'La réputation n’est pas chargée.'];
    $m = null;
    foreach (($r['magasins'] ?? []) as $x) { if (is_array($x) && (string) ($x['id'] ?? '') === $shop) { $m = $x; break; } }
    $google = null; $raison = null;
    if (!empty($r['indispo'])) { $raison = (string) ($r['raison'] ?? 'Les avis Google sont indisponibles.'); }
    elseif ($m === null) { $raison = 'Ce magasin n’est pas dans la liste des magasins ouverts.'; }
    elseif (($g = qrmLiensGoogle($m)) === null) { $raison = 'La fiche Google du magasin n’est pas raccordée (Marketing › Avis Google).'; }
    else { $google = $g + ['note' => isset($m['note']) ? (float) $m['note'] : null, 'nbAvis' => (int) ($m['avis'] ?? 0)]; }
    return ['magasin' => ['id' => $shop, 'nom' => $m !== null ? (string) ($m['nom'] ?? '') : '', 'ville' => $m !== null ? (string) ($m['ville'] ?? '') : ''],
        'webshop' => ['url' => qrmLienWebshop(qrmWebshopBase(), $shop)], 'google' => $google, 'raison' => $raison];
}
/** Ce que la carte « Note Google » du rail tirait de GET /marketing/avis (dashboard.js, railGoogle, avant le 05/12/2026). */
function rail_avant(): array
{
    $D = ep_reputation(); $m = null;
    foreach (($D['magasins'] ?? []) as $x) { if ((string) ($x['id'] ?? '') === (string) $_GET['shop']) { $m = $x; break; } }
    return ['note' => $m['note'] ?? null, 'avis' => $m['avis'] ?? 0, 'cible' => $D['cible'] ?? null];
}

/* ── La mesure : chaque version dans SON processus (comme une requête HTTP : les caches statiques, dont celui d'erp_cles,
      repartent de zéro), les requêtes SQL du premier appel, puis le temps moyen de `tours` appels. ─────────────────────── */
$mode = $argv[4] ?? '';
if (in_array($mode, ['avant', 'apres', 'rail-avant', 'rail-apres'], true)) {
    $f = ['avant' => 'ep_dashboard_qr_codes_avant', 'apres' => 'ep_dashboard_qr_codes', 'rail-avant' => 'rail_avant', 'rail-apres' => 'ep_dashboard_note_google'][$mode];
    $_GET['shop'] = $shop;
    $pdo->journal = []; $r = $f(); $j = $pdo->journal;
    $t = microtime(true); for ($i = 0; $i < $tours; $i++) { $f(); } $ms = (microtime(true) - $t) * 1000 / $tours;
    $cas = [];
    foreach (['2', '3', '4', '5', '99'] as $s) { $_GET['shop'] = $s; $cas[$s] = json_encode($f()); }
    ob_end_clean();
    echo json_encode(['reponse' => $r, 'requetes' => $j, 'ms' => round($ms, 2), 'cas' => $cas], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
    exit(0);
}
$magasins = (int) Db::row("SELECT COUNT(*) n FROM ceo_shop WHERE status = 'Ouvert'")['n'];
$avis = (int) Db::row('SELECT COUNT(*) n FROM mar_avis')['n'];
$lancer = static function (string $mode) use ($racine, $shop, $tours): array {
    $x = shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' ' . escapeshellarg($racine) . ' ' . escapeshellarg($shop) . ' ' . $tours . ' ' . $mode);
    $j = json_decode((string) $x, true);
    if (!is_array($j)) { fwrite(STDERR, "mesure « $mode » illisible\n"); exit(1); }
    return $j;
};
$av = $lancer('avant'); $ap = $lancer('apres');
$out = ['base' => $c['name'], 'magasin' => $shop, 'tours' => $tours, 'magasinsOuverts' => $magasins, 'avis' => $avis,
    'identique' => json_encode($av['reponse']) === json_encode($ap['reponse']), 'cas' => []];
// Les autres cas : la même réponse, magasin par magasin (2, 3, 4 : une fiche ; 5 : pas de fiche ; 99 : magasin inconnu).
foreach ($av['cas'] as $s => $x) { $out['cas'][$s] = $x === $ap['cas'][$s]; }
unset($av['cas'], $ap['cas']);
$out['avant'] = $av; $out['apres'] = $ap;
// Le rail : la note, les avis et la cible, tirés de la réputation du réseau, puis lus pour le magasin seul.
$rv = $lancer('rail-avant'); $rp = $lancer('rail-apres');
$out['rail'] = ['identique' => json_encode($rv['reponse']) === json_encode($rp['reponse']), 'cas' => []];
foreach ($rv['cas'] as $s => $x) { $out['rail']['cas'][$s] = $x === $rp['cas'][$s]; }
unset($rv['cas'], $rp['cas']);
$out['rail']['avant'] = $rv; $out['rail']['apres'] = $rp;
ob_end_clean();
echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), "\n";
