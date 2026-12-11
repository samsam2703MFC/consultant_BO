<?php
declare(strict_types=1);

/**
 * Sonde des posts prêts avec les VRAIES promotions de TF Buddy (11/12/2026, Sam : « vérifie en ligne avec les vraies
 * promotions TF Buddy », « attention éviter les collisions dans les designs »). LECTURE SEULE.
 *
 * Elle charge l'API Social telle qu'elle tourne (`/var/www/social`, ou SOC_DIR) et appelle ses fonctions comme les routes
 * des posts prêts : sfAbProduits (les gammes, les campagnes et les promotions de chaque produit), puis sfAbPrets (avec et
 * sans prix, avec le post en promotion). Rien n'est gardé :
 *   - la base : une connexion à elle, dans une transaction annulée à la fin ; les ordres de structure (CREATE, ALTER…)
 *     ne partent pas (ils valideraient la transaction) ; aucune transaction du code n'est validée ;
 *   - TF Buddy : GET seulement, plus la connexion du compte (`POST …/auth/login`, celle de toute lecture du module) ;
 *     tout autre appel est refusé avant de partir, et compté ; jamais `flatten`.
 * Sortie : un rapport en texte, puis `JSON <données>` (les produits, leurs promotions et les posts, sans image) et des
 * lignes `IMG <nom> <jpeg base64>` (vignettes 432 × 540 des visuels dessinés ici).
 *
 *   ssh … "php -- [--boutique=4] [--images=12]" < bin/sonde_posts_promos.php
 */

$dir = rtrim(getenv('SOC_DIR') ?: '/var/www/social', '/');
if (!is_file($dir . '/src/api.php')) { echo "ÉCHEC : $dir/src/api.php absent\n"; exit(2); }
require $dir . '/src/api.php';

$opts = getopt('', ['boutique:', 'images:']);
$seule = isset($opts['boutique']) ? preg_replace('/\D/', '', (string) $opts['boutique']) : '';
$maxImg = max(0, min(100, (int) ($opts['images'] ?? 40)));

/** La base en lecture : tout dans une transaction annulée, aucun ordre de structure. */
final class SondePdo extends PDO
{
    public array $bloques = [];
    public int $ecritures = 0;
    private static function structure(string $q): bool { return preg_match('/^\s*(CREATE|ALTER|DROP|TRUNCATE|RENAME|GRANT|REVOKE|LOCK|UNLOCK|SET\s+(GLOBAL|PERSIST))\b/i', $q) === 1; }
    private static function ecrit(string $q): bool { return preg_match('/^\s*(INSERT|UPDATE|DELETE|REPLACE)\b/i', $q) === 1; }
    private static function vide(string $q): string
    {
        $n = substr_count((string) preg_replace("/'(?:[^'\\\\]|\\\\.)*'/s", "''", $q), '?');
        return $n > 0 ? 'SELECT ' . implode(',', array_fill(0, $n, '?')) . ' FROM DUAL WHERE 0' : 'SELECT 0 FROM DUAL WHERE 0';
    }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (self::structure($query)) { $this->bloques[] = mb_substr(trim($query), 0, 60); $query = self::vide($query); }
        elseif (self::ecrit($query)) { $this->ecritures++; }
        return parent::prepare($query, $options);
    }
    public function exec(string $statement): int|false
    {
        if (self::structure($statement)) { $this->bloques[] = mb_substr(trim($statement), 0, 60); return 0; }
        if (self::ecrit($statement)) { $this->ecritures++; }
        return parent::exec($statement);
    }
    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        if (self::structure($query)) { $this->bloques[] = mb_substr(trim($query), 0, 60); $query = self::vide($query); }
        return $fetchMode === null ? parent::query($query) : parent::query($query, $fetchMode, ...$fetchModeArgs);
    }
    public function beginTransaction(): bool { return true; }
    public function commit(): bool { return true; }
    public function rollBack(): bool { return true; }
    public function ouvrir(): void { parent::beginTransaction(); }
    public function annuler(): bool { if ($this->inTransaction()) { return parent::rollBack(); } return false; }
}

$PDO = null;
$GLOBALS['SOCIAL_HOTE'] = ['pdo' => static function () use (&$PDO): PDO {
    $p = Db::params();
    $PDO = new SondePdo("mysql:host={$p['host']};port={$p['port']};dbname={$p['name']};charset={$p['charset']}", $p['user'], $p['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);
    $PDO->ouvrir();
    return $PDO;
}];

$HTTP = ['GET' => 0, 'login' => 0, 'refuses' => []];
Tfb::$transport = static function (string $m, string $url, array $h, ?string $body) use (&$HTTP): array {
    $chemin = (string) parse_url($url, PHP_URL_PATH);
    $login = $m === 'POST' && preg_match('#/auth/login$#', $chemin) === 1;
    if (($m !== 'GET' && !$login) || str_contains($chemin, 'flatten')) { $HTTP['refuses'][] = $m . ' ' . $chemin; return [599, '']; }
    $HTTP[$login ? 'login' : 'GET']++;
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_CUSTOMREQUEST => $m,
        CURLOPT_HTTPHEADER => array_merge(['Accept: application/json'], $h)]);
    if ($body !== null) { curl_setopt($ch, CURLOPT_POSTFIELDS, $body); }
    $r = curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    return [$r === false ? 0 : $code, $r === false ? '' : (string) $r];
};

register_shutdown_function(static function () use (&$PDO, &$HTTP): void {
    $annule = $PDO instanceof SondePdo ? $PDO->annuler() : false;
    echo "\n== Ce que la sonde a touché\n";
    echo '  base : ' . ($PDO instanceof SondePdo ? $PDO->ecritures . ' écriture(s) faites dans la transaction, ' . ($annule ? 'annulée' : 'rien à annuler')
        . ($PDO->bloques ? ' ; ordres de structure non envoyés : ' . implode(' | ', array_unique($PDO->bloques)) : '') : 'pas ouverte') . "\n";
    echo '  TF Buddy : ' . $HTTP['GET'] . ' GET, ' . $HTTP['login'] . ' connexion(s)' . ($HTTP['refuses'] ? ', refusés avant de partir : ' . implode(' | ', $HTTP['refuses']) : ', rien d’autre') . "\n";
});

$o = static function (string $l = ''): void { echo $l . "\n"; };
$court = static fn ($t, int $n = 160): string => mb_substr(trim((string) preg_replace('/\s+/u', ' ', (string) $t)), 0, $n);
$IMG = [];
$vignette = static function (string $nom, ?string $data) use (&$IMG, $maxImg): void {
    if ($data === null || count($IMG) >= $maxImg || !preg_match('#^data:image/(jpeg|png|webp);base64,#', $data, $m)) { return; }
    $IMG[$nom] = substr($data, strlen($m[0]));   // le visuel entier, tel que l'écran le reçoit
};

$auj = date('Y-m-d');
$o("== Posts prêts et promotions du réseau, en ligne — $auj (" . SOCIAL_VERSION . ')');
$o('  mises en page : ' . implode(', ', array_keys(SOC_VA_MISES)) . ' ; « arche » → ' . socVaMise('arche'));

// 1. Les promotions de TF Buddy, telles que le module les lit.
try { $toutes = socPromotions(true); }
catch (Throwable $e) { $o('ÉCHEC : promotions illisibles — ' . $e->getMessage()); exit(3); }
$vues = []; $uniques = []; $muettes = 0;
foreach ($toutes as $x) {
    if (socPromoMuette($x)) { $muettes++; continue; }
    if (isset($vues[$k = socPromoCle($x)])) { continue; }
    $vues[$k] = true; $uniques[] = $x;
}
$o();
$o('== Promotions actives lues dans TF Buddy : ' . count($toutes) . " ; sans offre lisible : $muettes ; différentes : " . count($uniques));
foreach ($uniques as $x) {
    $o(sprintf('  #%d %s · « %s » · court « %s » · %s → %s · %s · %d produit(s), %d catégorie(s)', $x['id'], $x['type'], $court($x['nom'], 60), $court($x['court'], 30),
        $x['du'] ?: '—', $x['au'] ?: '—', !empty($x['tous']) ? 'toutes les boutiques' : 'boutiques ' . implode(',', (array) $x['shops']), count((array) $x['produits']), count((array) $x['categories'])));
    $o('      libellé : ' . $court($x['libelle'], 200));
}

// 2. Par boutique : ce que l'écran reçoit (sfAbProduits).
$donnees = ['jour' => $auj, 'promotions' => $uniques, 'boutiques' => []];
$avec = [];
foreach (socShops() as $s) {
    $sid = (string) ($s['id'] ?? '');
    if (!ctype_digit($sid) || ($seule !== '' && $sid !== $seule)) { continue; }
    $o();
    $o('== Boutique ' . $sid . ' · ' . ($s['name'] ?? ''));
    try { $r = sfAbProduits($sid); }
    catch (Throwable $e) { $o('  produits illisibles : ' . $e->getMessage()); continue; }
    foreach ($r['lus'] as $l) { $o('  ' . $l['nom'] . ' : ' . ($l['lu'] ? 'lu' : 'PAS LU' . (isset($l['detail']) ? ' (' . $l['detail'] . ')' : ''))); }
    $donnees['boutiques'][$sid] = ['nom' => $s['name'] ?? '', 'sources' => $r['sources']];
    foreach ($r['sources'] as $src) {
        $o('  ' . $src['type'] . ' « ' . $src['titre'] . ' » (' . ($src['du'] ?? '') . ' → ' . ($src['au'] ?? '') . ') : ' . count($src['produits']) . ' produit(s)');
        foreach ($src['produits'] as $p) {
            if (!$p['promotions']) { continue; }
            $avec[$sid][$p['id']] = $p['nom'];
            foreach ($p['promotions'] as $x) {
                $o(sprintf('    %s (%s €) ← #%d « %s » %s → %s, %s', $p['nom'], $p['prix'], $x['id'], $x['court'], $x['du'] ?: '—', $x['au'] ?: '—', $x['portee']));
            }
        }
    }
    if (empty($avec[$sid])) { $o('  aucun produit des gammes et campagnes n’a de promotion du réseau en cours ou à venir'); }
}

// 3. Les posts prêts d'une boutique qui a des produits en promotion : avec prix, sans prix ; chacun dessiné.
$dire = static function (array $n) use ($o, $court): void {
    $o(sprintf('    %s · %s · %s · %s%s%s', $n['cle'] ?? '', $n['modele'] ?? '', $n['mise'] ?? '', $n['fond'] ?? '',
        !empty($n['sansPrix']) ? ' · sans prix' : '', !empty($n['promotion']['id']) ? ' · promotion #' . $n['promotion']['id'] . ' « ' . ($n['promotion']['court'] ?? '') . ' »' . (isset($n['jourApercu']) ? ' au ' . $n['jourApercu'] : '') : ''));
    $o('      texte : ' . $court($n['texte'] ?? '', 400));
    if (!empty($n['erreurs'])) { $o('      ERREURS : ' . implode(' | ', $n['erreurs'])); }
    if (empty($n['image']) && empty($n['erreurs'])) { $o('      PAS DE VISUEL'); }
};
$donnees['prets'] = [];
foreach (array_slice($avec, 0, 2, true) as $sid => $ids) {
    $ids = array_slice(array_keys($ids), 0, 3);
    foreach ([false, true] as $sansPrix) {
        $o();
        $o("== Posts prêts, boutique $sid, " . ($sansPrix ? 'SANS prix' : 'avec prix') . ' : ' . implode(', ', $ids));
        try { $r = sfAbPrets((string) $sid, ['produits' => array_map('strval', $ids), 'variations' => 2, 'promos' => true, 'sansPrix' => $sansPrix]); }
        catch (Throwable $e) { $o('  ÉCHEC : ' . $e->getMessage()); continue; }
        $o('  ' . count($r['prets']) . ' post(s), reste ' . $r['reste'] . ', promotions ' . ($r['promotionsLues'] ? 'lues' : 'PAS LUES'));
        foreach ($r['prets'] as $n) {
            $dire($n);
            if (!$sansPrix && is_string($n['texte'] ?? null) && empty($n['promotion']) && str_contains($n['texte'], '€') === false && ($n['modele'] ?? '') === 'fp-produit') { $o('      (attention : pas de prix au texte)'); }
            if ($sansPrix && empty($n['promotion']) && preg_match('/\d+,\d\d\s*€/u', (string) ($n['texte'] ?? '')) === 1) { $o('      ATTENTION : un prix reste au texte sans prix'); }
            if (!$sansPrix) $vignette($sid . '-avec-' . preg_replace('/[^\w-]+/', '_', (string) ($n['cle'] ?? '')), $n['image'] ?? null);
            $donnees['prets'][] = ['boutique' => $sid, 'sansPrix' => $sansPrix] + array_diff_key($n, ['image' => 1]);
        }
    }
    // Toutes les mises en page sur le post en promotion du premier produit : les collisions se voient sur les longs libellés.
    $pid = (string) $ids[0];
    $liste = sfAbPromos((string) $sid, $pid) ?? [];
    $x = $liste[0] ?? null;
    if ($x !== null) {
        $jour = max(sfAbJourProvisoire((string) $sid), (string) ($x['du'] ?: $auj));
        $o();
        $o("== Le post en promotion #{$x['id']} de « {$avec[$sid][$pid]} », chaque mise en page, au $jour");
        $tpls = sfAbModeles(); $mp = sfAbModelePromo();
        foreach (array_keys(SOC_VA_MISES) as $i => $mise) {
            if ($mise === 'gamme' || $mp === null) { continue; }
            $n = sfAbPrete((string) $sid, ['modele' => (string) $mp['id'], 'produit' => $pid, 'mise' => $mise, 'fond' => array_keys(SOC_VA_FONDS)[$i % count(SOC_VA_FONDS)], 'promotion' => (int) $x['id']], $jour, $tpls);
            if ($n === null) { $o("    $mise : modèle fermé"); continue; }
            $n['cle'] = sfAbCle($n);
            $dire($n);
        }
    }
}

// 4. Les collisions : chaque mise en page, avec et sans prix, pour le produit au nom le plus long de chaque promotion
// différente (toutes boutiques), au premier jour où elle vaut.
$o();
$o('== Collisions : chaque mise en page, le nom le plus long de chaque promotion');
$faits = [];
foreach ($donnees['boutiques'] as $sid => $b) {
    $par = [];
    foreach ($b['sources'] as $src) { foreach ($src['produits'] as $p) { foreach ($p['promotions'] as $x) {
        $k = (int) $x['id'];
        if (!isset($par[$k]) || mb_strlen(trim($p['nom'])) > mb_strlen(trim($par[$k][0]['nom']))) { $par[$k] = [$p, $x]; }
    } } }
    foreach ($par as $k => [$p, $x]) {
        if (isset($faits[$k])) { continue; }
        $faits[$k] = true;
        $jour = max(sfAbJourProvisoire((string) $sid), (string) ($x['du'] ?: $auj));
        $tpls = sfAbModeles(); $mp = sfAbModelePromo();
        if ($mp === null) { break 2; }
        $o("  #$k « {$x['court']} » sur « " . trim($p['nom']) . " » ({$p['prix']} €), boutique $sid, au $jour");
        foreach (array_keys(SOC_VA_MISES) as $i => $mise) {
            if ($mise === 'gamme') { continue; }
            foreach ([false, true] as $sp) {
                $n = sfAbPrete((string) $sid, ['modele' => (string) $mp['id'], 'produit' => (string) $p['id'], 'mise' => $mise, 'sansPrix' => $sp,
                    'fond' => array_keys(SOC_VA_FONDS)[($i + ($sp ? 1 : 0)) % count(SOC_VA_FONDS)], 'promotion' => $k], $jour, $tpls);
                if ($n === null) { $o("    $mise : modèle fermé"); continue; }
                if (!empty($n['erreurs']) || empty($n['image'])) { $o("    $mise" . ($sp ? ' sans prix' : '') . ' : ' . (implode(' | ', $n['erreurs'] ?? []) ?: 'pas de visuel')); }
                $vignette("c-$sid-p$k-$mise" . ($sp ? '-sans' : ''), $n['image'] ?? null);
            }
        }
    }
}

$o();
echo 'JSON ' . json_encode($donnees, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) . "\n";
foreach ($IMG as $nom => $b64) { echo "IMG $nom $b64\n"; }
