<?php
// Décision 22 de l'audit complet : ce que lit GET /dashboard/marketing/qr-codes aujourd'hui (ep_reputation, tout le réseau)
// et ce que lirait la fiche d'un seul magasin. Le vrai code du dépôt (les mêmes `require` que shared/public/api/index.php),
// une base de TEST (réputation FICTIVE de semer.php), un PDO qui note chaque requête. Le prototype de la lecture réduite
// (reputationFiche, ep_dashboard_qr_codes_propose) est ICI, pas dans le code servi. Rien ne sort : aucun appel réseau.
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

/* ── Le prototype de la lecture réduite (à poser dans shared/src/endpoints.php, à côté d'ep_reputation) ─────────────── */
/**
 * La fiche Google d'UN magasin, telle qu'ep_reputation() la rend dans `magasins` (id, nom, ville, note, avis, placeId,
 * url, synchro) : le magasin dans la liste des magasins ouverts, puis sa ligne de mar_avis_fiche. Ni les derniers avis,
 * ni la répartition, ni l'état du connecteur, ni la moyenne du réseau. null : le magasin n'est pas ouvert ;
 * ['indispo' => true, 'raison' => …] : les tables de réputation manquent.
 */
function reputationFiche(string $shopId): ?array
{
    try {
        $s = Db::row('SELECT id, name, city, zone, region FROM shops WHERE active = 1 AND id = ?', [$shopId]);
        $ville = $s === null ? '' : (string) ($s['city'] ?: ($s['zone'] ?: ($s['region'] ?: '')));
    } catch (PDOException $e) {
        $s = Db::row("SELECT id, name, zone FROM ceo_shop WHERE status = 'Ouvert' AND id = ?", [$shopId]);
        $ville = $s === null ? '' : (string) $s['zone'];
    }
    if ($s === null) { return null; }
    try {
        $a = Db::row('SELECT * FROM mar_avis_fiche WHERE shop_id = ?', [(string) $s['id']]);
    } catch (PDOException $e) {
        return ['indispo' => true, 'raison' => 'Les tables de réputation sont absentes de cette base.'];
    }
    return ['id' => (string) $s['id'], 'nom' => $s['name'], 'ville' => $ville,
        'note' => ($a && $a['rating_avg'] !== null) ? (float) $a['rating_avg'] : null, 'avis' => $a ? (int) $a['rating_count'] : 0,
        'placeId' => $a['place_id'] ?? null, 'url' => $a['profile_url'] ?? null,
        'synchro' => ($a && $a['synced_at'] !== null) ? substr((string) $a['synced_at'], 0, 16) : null];
}
/** La route des QR avec la lecture réduite : les mêmes raisons, la même réponse. */
function ep_dashboard_qr_codes_propose(): array
{
    $shop = trim((string) ($_GET['shop'] ?? ''));
    if (!preg_match('/^\d{1,6}$/', $shop) || (int) $shop <= 0) { http_response_code(400); return ['error' => 'shop manquant']; }
    $m = reputationFiche($shop);
    $google = null; $raison = null;
    if (is_array($m) && !empty($m['indispo'])) { $raison = (string) $m['raison']; $m = null; }
    elseif ($m === null) { $raison = 'Ce magasin n’est pas dans la liste des magasins ouverts.'; }
    elseif (($g = qrmLiensGoogle($m)) === null) { $raison = 'La fiche Google du magasin n’est pas raccordée (Marketing › Avis Google).'; }
    else { $google = $g + ['note' => isset($m['note']) ? (float) $m['note'] : null, 'nbAvis' => (int) ($m['avis'] ?? 0)]; }
    return ['magasin' => ['id' => $shop, 'nom' => $m !== null ? (string) ($m['nom'] ?? '') : '', 'ville' => $m !== null ? (string) ($m['ville'] ?? '') : ''],
        'webshop' => ['url' => qrmLienWebshop(qrmWebshopBase(), $shop)], 'google' => $google, 'raison' => $raison];
}

/* ── La mesure : chaque version dans SON processus (comme une requête HTTP : les caches statiques, dont celui d'erp_cles,
      repartent de zéro), les requêtes SQL du premier appel, puis le temps moyen de `tours` appels. ─────────────────────── */
$mode = $argv[4] ?? '';
if ($mode === 'avant' || $mode === 'apres') {
    $f = $mode === 'avant' ? 'ep_dashboard_qr_codes' : 'ep_dashboard_qr_codes_propose';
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
ob_end_clean();
echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), "\n";
