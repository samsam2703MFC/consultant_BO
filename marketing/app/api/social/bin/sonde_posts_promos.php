<?php
declare(strict_types=1);

/**
 * Sonde du TEXTE des posts en promotion avec les VRAIES promotions de TF Buddy (11/12/2026, après la mise en ligne de
 * posts-texte-promo ; Sam : « vérifie en ligne avec les vraies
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
    $IMG[$nom] = substr($data, strlen($m[0]));
};
$auj = date('Y-m-d');
$o("== Texte des posts en promotion, en ligne — $auj (" . SOCIAL_VERSION . ')');
foreach (['sfPeriodeTexte', 'sfAjouterPromo', 'sfLangue', 'sfPoint', 'socNomTfb', 'socNomsTfb', 'socPromoPart', 'socPromoPiece'] as $f) { if (!function_exists($f)) { $o("ÉCHEC : $f absente : le code en ligne n'est pas celui des PR 656, 676 et 680"); exit(4); } }

// 1. Les promotions, telles que le module les lit (forcé : pas la lecture gardée d'avant la mise en ligne).
try { $toutes = socPromotions(true); }
catch (Throwable $e) { $o('ÉCHEC : promotions illisibles — ' . $e->getMessage()); exit(3); }
$vues = []; $uniques = []; $muettes = 0;
foreach ($toutes as $x) {
    if (socPromoMuette($x)) { $muettes++; continue; }
    if (isset($vues[$k = socPromoCle($x)])) { continue; }
    $vues[$k] = true; $uniques[] = $x;
}
$o();
$o('== Promotions actives : ' . count($toutes) . " ; sans offre lisible : $muettes ; différentes : " . count($uniques));
foreach ($uniques as $x) {
    $o(sprintf('  #%d %s · « %s » · court « %s » / nl « %s » · %s → %s · %s%s', $x['id'], $x['type'], $court($x['nom'], 50), $x['court'], $x['courtNl'] ?? '?',
        $x['du'] ?: '—', $x['au'] ?: '—', !empty($x['tous']) ? 'toutes' : 'boutiques ' . implode(',', (array) $x['shops']),
        !empty($x['cadeau']) ? ' · cadeau : produits ' . implode(',', $x['cadeau']['produits']) . ' catégories ' . implode(',', $x['cadeau']['categories']) : '')
        . (!empty($x['exclus']) ? ' · exclus : ' . implode(',', (array) $x['exclus']) : ''));
    $o('      libellé : ' . $court($x['libelle'], 200));
    $o('      nl      : ' . $court($x['libelleNl'] ?? '?', 200));
}

$anom = []; $vus = 0; $quarts = [];
// 3. Les produits exclus (PR 680) : sfPromotionsDe — posts prêts et « Créer un post » — ne propose jamais la promotion.
$o();
$o('== Produits exclus par TF Buddy');
$exVus = 0;
foreach ($uniques as $x) {
    if (empty($x['exclus'])) { continue; }
    foreach (socShops() as $s) {
        $sid = (string) ($s['id'] ?? '');
        if (!ctype_digit($sid) || ($seule !== '' && $sid !== $seule)) { continue; }
        try { $catS = sfCatalogue($sid); } catch (Throwable $e) { $o("  $sid : catalogue illisible"); continue; }
        foreach ($catS as $prod) {
            if (!in_array((int) ($prod['apiId'] ?? 0), (array) $x['exclus'], true)) { continue; }
            $exVus++;
            $ids = array_map(static fn ($y) => (int) $y['id'], sfPromotionsDe($sid, $prod, $toutes));
            $bad = in_array((int) $x['id'], $ids, true);
            $o(sprintf('  %s « %s » (%d) · #%d « %s » : %s', $sid, trim((string) $prod['name']), (int) $prod['apiId'], $x['id'], $x['court'], $bad ? 'PROPOSÉE' : 'écartée'));
            if ($bad) { $anom[] = "$sid « " . trim((string) $prod['name']) . " » : #{$x['id']} proposée sur un produit exclu"; }
        }
    }
}
if ($exVus === 0) { $o('  aucun produit exclu dans les catalogues des boutiques'); }

// 2. Par boutique : chaque produit des gammes et campagnes avec ses promotions, puis le post en promotion de chaque paire.
$tpls = sfAbModeles(); $mp = sfAbModelePromo();
if ($mp === null) { $o('ÉCHEC : aucun modèle de promotion ouvert'); exit(5); }
$o();
$o('== Modèle des promotions : ' . $mp['id'] . ' · période ' . (!empty($mp['period']) ? 'oui' : 'non') . ' · ' . $court($mp['text'] ?? '', 120) . ' / ' . $court($mp['textNl'] ?? '', 120));
$donnees = ['jour' => $auj, 'promotions' => $uniques, 'posts' => []];
foreach (socShops() as $s) {
    $sid = (string) ($s['id'] ?? '');
    if (!ctype_digit($sid) || ($seule !== '' && $sid !== $seule)) { continue; }
    $L = sfLangue($s);
    $o();
    $o('== Boutique ' . $sid . ' · ' . ($s['name'] ?? '') . ' · langues ' . implode(',', (array) ($s['langs'] ?? [])) . " → texte en $L");
    try { $r = sfAbProduits($sid); }
    catch (Throwable $e) { $o('  produits illisibles : ' . $e->getMessage()); continue; }
    $cat = [];
    foreach (sfCatalogue($sid) as $p) { $cat[(string) $p['id']] = $p; }
    $paires = [];
    foreach ($r['sources'] as $src) { foreach ($src['produits'] as $p) { foreach ($p['promotions'] as $x) { $paires[$p['id'] . '|' . $x['id']] = [$p, $x]; } } }
    if (!$paires) { $o('  aucun produit des gammes et campagnes n’a de promotion du réseau'); continue; }
    foreach ($paires as [$p, $x]) {
        // Le cadeau : jamais sur le produit acheté.
        $px = null; foreach ($uniques as $u) { if ((int) $u['id'] === (int) $x['id']) { $px = $u; } }
        $prod = $cat[(string) $p['id']] ?? null;
        if ($px !== null && !empty($px['cadeau']) && $prod !== null && !in_array((int) ($prod['apiId'] ?? 0), $px['cadeau']['produits'], true)
            && !in_array((int) ($prod['categoryId'] ?? 0), $px['cadeau']['categories'], true)) { $anom[] = "$sid #{$x['id']} proposé sur « {$p['nom']} », qui n'est pas le cadeau"; }
        if (!empty($x['au']) && $x['au'] < $auj) { continue; }
        $jour = max(sfAbJourProvisoire($sid), (string) ($x['du'] ?: $auj));
        $n = sfAbPrete($sid, ['modele' => (string) $mp['id'], 'produit' => (string) $p['id'], 'mise' => 'prix', 'fond' => 'abricot', 'promotion' => (int) $x['id']], $jour, $tpls);
        if ($n === null) { $o('  modèle fermé'); continue; }
        $vus++;
        $t = (string) ($n['texte'] ?? '');
        $bandeau = $prod !== null ? (string) (socVaDonnees($s, $tpls[$n['modele']], array_replace($prod, ['name' => $prod['name']]), $n, $L)['bandeau'] ?? '') : '?';
        $o(sprintf('  « %s » ← #%d « %s » (%s → %s), post du %s', trim($p['nom']), $x['id'], $x['court'], $x['du'] ?: '—', $x['au'] ?: '—', $jour));
        foreach (explode("\n", $t) as $ligne) { $o('      | ' . $ligne); }
        $o('      bandeau : ' . ($bandeau !== '' ? $bandeau : '(vide)'));
        if (!empty($n['erreurs'])) { $o('      ERREURS : ' . implode(' | ', $n['erreurs'])); }
        // Les contrôles.
        $l = explode("\n", $t);
        $commence = !empty($x['du']) && $x['du'] < $jour;
        $a = [];
        if ($L === 'nl' && preg_match('/ chez | sur |Offre valable|offert|achetés?\b/u', $t)) { $a[] = 'du français dans un texte néerlandais'; }
        if ($L === 'fr' && preg_match('/ bij | op |Aanbod geldig|gratis|gekocht/u', $t)) { $a[] = 'du néerlandais dans un texte français'; }
        if ($commence && preg_match('#(du|van) \d\d/\d\d (au|tot) \d\d/\d\d#u', $l[0])) { $a[] = 'période « du … au … » d’une promotion commencée'; }
        if ($commence && !empty($x['au']) && !preg_match('#(jusqu’au|tot) \d\d/\d\d#u', $l[0])) { $a[] = '« jusqu’au » manque'; }
        if (empty($x['du']) && empty($x['au']) && preg_match('#\d\d/\d\d#u', $t)) { $a[] = 'une date dans le texte d’une promotion sans dates'; }
        if (count($l) >= 2 && !preg_match('/[.!?…:]$/u', rtrim($l[count($l) - 2]))) { $a[] = 'le libellé ne finit pas par un point'; }
        if (!empty($mp['period']) && preg_match('#\d\d/\d\d/\d{4}#u', (string) end($l))) { $a[] = 'la mention répète les dates'; }
        if ($commence && !empty($x['au']) && $bandeau !== '?' && !preg_match('/^(Jusqu’au|Tot) /u', $bandeau)) { $a[] = 'bandeau sans « Jusqu’au »'; }
        if (empty($x['du']) && empty($x['au']) && preg_match('/^(Du|Van|Le|Op) /u', $bandeau)) { $a[] = 'bandeau avec une période inventée'; }
        if (empty($n['image']) && empty($n['erreurs'])) { $a[] = 'pas de visuel'; }
        if (preg_match('/[\t\x{00A0}]|  /u', $t)) { $a[] = 'tabulation ou espaces répétés dans le texte (noms de TF Buddy)'; }
        // PR 680 : un produit exclu n'a pas la promotion ; un quart offert se dit en quarts.
        if ($px !== null && $prod !== null && in_array((int) ($prod['apiId'] ?? 0), (array) ($px['exclus'] ?? []), true)) { $a[] = 'proposé sur un produit exclu par TF Buddy'; }
        if ($px !== null && str_contains((string) $px['court'], '/')) {
            if (!str_contains($l[0], (string) ($L === 'nl' ? ($px['courtNl'] ?? $px['court']) : $px['court']))) { $a[] = 'la pastille du quart manque dans le texte'; }
            if (preg_match('/\b1 ?\+ ?1\b/u', $t) || preg_match('/^1 ?\+ ?1$/u', $bandeau)) { $a[] = '« 1+1 » sur un quart offert'; }
            if (!preg_match($L === 'nl' ? '/\bkwart\b|\bhelft\b/u' : '/\bquart\b|\bdemi\b/u', $t)) { $a[] = 'le libellé ne dit pas le quart'; }
            $quarts[] = "$sid « " . trim($p['nom']) . " » #{$x['id']} ($L) : " . $court($l[0], 90) . ' / ' . $court($l[1] ?? '', 110);
        }
        foreach ($a as $y) { $anom[] = "$sid « " . trim($p['nom']) . " » #{$x['id']} : $y"; $o('      ANOMALIE : ' . $y); }
        $vignette("t-$sid-p{$x['id']}-" . preg_replace('/[^\w-]+/', '_', (string) $p['id']), $n['image'] ?? null);
        $donnees['posts'][] = ['boutique' => $sid, 'langue' => $L, 'bandeau' => $bandeau, 'anomalies' => $a] + array_diff_key($n, ['image' => 1]);
    }
}
$o();
$o('== Posts des quarts offerts : ' . count($quarts));
foreach ($quarts as $y) { $o('  ' . $y); }
$o();
$o("== Bilan : $vus post(s) en promotion relus, " . count($anom) . ' anomalie(s)');
foreach ($anom as $y) { $o('  - ' . $y); }
$o();
echo 'JSON ' . json_encode($donnees, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) . "\n";
foreach ($IMG as $nom => $b64) { echo "IMG $nom $b64\n"; }
