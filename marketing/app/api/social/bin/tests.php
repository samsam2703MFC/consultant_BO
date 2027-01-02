<?php
declare(strict_types=1);

/**
 * Recette du module, sur une VRAIE base MySQL/MariaDB et un Graph Meta SIMULÉ.
 *
 *   SOCIAL_TEST_DSN='mysql:host=127.0.0.1;dbname=social_test' SOCIAL_TEST_USER=… SOCIAL_TEST_PASS=… php bin/tests.php
 *
 * La base de test est VIDÉE puis remplie de tables BO factices (ceo_shop,
 * brand_guard_pages, caisse…). Ne jamais la pointer sur la base de production.
 */

$dsn = getenv('SOCIAL_TEST_DSN') ?: '';
if ($dsn === '' || !str_contains($dsn, 'test')) {
    fwrite(STDERR, "SOCIAL_TEST_DSN requis, et le nom de la base doit contenir « test » (elle est vidée).\n");
    exit(2);
}
$tmp = sys_get_temp_dir() . '/social-tests-' . getmypid();
@mkdir($tmp . '/bo/config', 0777, true);
@mkdir($tmp . '/uploads', 0777, true);
file_put_contents($tmp . '/bo/config/config.php', "<?php return ['auth' => false, 'meta' => ['systemToken' => 'TOK-BO', 'appSecret' => 'SECRET', 'verifyToken' => 'VERIF']];\n");
putenv('SOCIAL_BO_DIR=' . $tmp . '/bo');
putenv('SOCIAL_UPLOADS_DIR=' . $tmp . '/uploads');
putenv('SOCIAL_NO_GEOCODE=1');
putenv('SOCIAL_SANS_CONNEXION=1');   // la recette passe les écrans sans connexion ; la connexion a ses propres tests, en fin de recette

require __DIR__ . '/../src/api.php';

$pdo = new PDO($dsn, getenv('SOCIAL_TEST_USER') ?: 'root', getenv('SOCIAL_TEST_PASS') ?: '', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);  // comme en production
Db::use($pdo);

$ok = 0; $ko = 0;
/** Les promotions des essais (12/12/2026 : plus de cache des promotions, lues dans TF Buddy à chaque fois) : posées ici, lues par socPromotions. */
function promosFixe(?array $c): void { $GLOBALS['socPromosFixe'] = $c; $GLOBALS['socPromosMemo'] = null; }
function promosFixeLu(): ?array { return $GLOBALS['socPromosFixe'] ?? null; }

function check(string $nom, bool $cond, string $detail = ''): void
{
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok   $nom\n"; } else { $ko++; echo "  ÉCHEC $nom" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}

/* --- base de test : tables BO factices -------------------------------------------------- */
foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) { $pdo->exec("DROP TABLE `$t`"); }
$pdo->exec("CREATE TABLE ceo_shop (id VARCHAR(8) PRIMARY KEY, code VARCHAR(16), name VARCHAR(120), franchisee VARCHAR(120), zone VARCHAR(60), status VARCHAR(20), pwa_shop_id BIGINT NULL)");
$pdo->exec("INSERT INTO ceo_shop VALUES ('hal','HAL','Halle','Nathan Charlot','Brabant wallon','Ouvert',4),('wav','WAV','Wavre','Julie M.','Brabant wallon','Ouvert',5),('old','OLD','Ancienne','X','Brabant wallon','Fermé',NULL)");
$pdo->exec("CREATE TABLE brand_guard_pages (id INT AUTO_INCREMENT PRIMARY KEY, shop_id VARCHAR(8) NULL, boutique VARCHAR(80), franchise VARCHAR(120), page_url VARCHAR(300), page_id VARCHAR(40) NULL, page_nom VARCHAR(160) NULL, actif TINYINT DEFAULT 1)");
$pdo->exec("INSERT INTO brand_guard_pages (shop_id, boutique, franchise, page_url, page_id, page_nom) VALUES ('hal','Halle','N','https://facebook.com/h','111','L''Atelier By Halle'),('wav','Wavre','J','https://facebook.com/w','222','L''Atelier By Wavre'),('old','Ancienne','X','u','333','x')");
$pdo->exec("CREATE TABLE ceo_app_setting (`key` VARCHAR(64) PRIMARY KEY, value LONGTEXT)");
$pdo->exec("INSERT INTO ceo_app_setting VALUES ('erpAdmin', '{\"phone\":\"0470\",\"password\":\"pw\"}'), ('panelApi', '{\"phone\":\"0471\",\"password\":\"pw\"}')");
$pdo->exec("CREATE TABLE ceo_journal_entry (id INT AUTO_INCREMENT PRIMARY KEY, happened_at DATETIME, actor VARCHAR(120), kind VARCHAR(60), project VARCHAR(120), message TEXT)");
$pdo->exec("CREATE TABLE shops (id INT PRIMARY KEY, name VARCHAR(80), active TINYINT, address VARCHAR(200), zip VARCHAR(10), city VARCHAR(80), latitude DECIMAL(9,6), longitude DECIMAL(9,6))");
$pdo->exec("INSERT INTO shops VALUES (4,'Halle',1,'Basiliekstraat 12','1500','Halle',50.7339,4.2345),(5,'Wavre',1,'Place Bosch 3','1300','Wavre',50.7173,4.6117)");
$pdo->exec("CREATE TABLE product (id INT PRIMARY KEY, name VARCHAR(120))");
$pdo->exec("INSERT INTO product VALUES (1,'Brioche croustillante'),(2,'Pain au levain')");
$pdo->exec("CREATE TABLE `transaction` (id INT AUTO_INCREMENT PRIMARY KEY, id_shop INT, insert_timestamp DATETIME, total_gross_amount_after_discount DECIMAL(10,2), ticket_key VARCHAR(40))");
$pdo->exec("CREATE TABLE transaction_product (id INT AUTO_INCREMENT PRIMARY KEY, id_transaction INT, id_product INT, quantity DECIMAL(10,2), total_gross_value_after_discount DECIMAL(10,2))");
// Ventes de brioche à Halle : 10 €/jour sur les 6 semaines de référence, 25 €/jour pendant la campagne.
$debutCamp = date('Y-m-d', strtotime('-6 days'));
for ($d = -48; $d <= 0; $d++) {
    $jour = date('Y-m-d', strtotime("$d days"));
    $montant = $jour >= $debutCamp ? 25 : 10;
    $pdo->exec("INSERT INTO `transaction` (id_shop, insert_timestamp, total_gross_amount_after_discount, ticket_key) VALUES (4, '$jour 10:00:00', $montant, 't$d')");
    $tid = (int) $pdo->lastInsertId();
    $pdo->exec("INSERT INTO transaction_product (id_transaction, id_product, quantity, total_gross_value_after_discount) VALUES ($tid, 1, " . ($montant / 5) . ", $montant)");
}

/* --- Graph simulé ------------------------------------------------------------------------- */
$appels = [];
$restreinte = ['222' => true];   // la Page de Wavre refuse (code 368) au premier passage
$n = 100;
$igPanne = 0; $igPub = 0;   // $igPanne = N : la N-ième publication Instagram échoue (frise interrompue)
Meta::$sleep = static function (int $s): void {};
Meta::$transport = static function (string $m, string $url, array $p) use (&$appels, &$restreinte, &$n, &$igPanne, &$igPub): array {
    $path = preg_replace('#^https://graph\.facebook\.com/v[\d.]+/#', '', $url);
    $appels[] = [$m, $path, $p];
    $id = static function () use (&$n) { return (string) (++$n); };
    if (($p['access_token'] ?? '') === '') { return [400, ['error' => ['code' => 190, 'message' => 'no token']]]; }
    // Suppressions (fiche du calendrier) : réussies, refusées (permission), ou objet déjà absent chez Meta.
    if ($m === 'DELETE') {
        $GLOBALS['SUPPRIMES'][] = [$path, (string) ($p['access_token'] ?? '')];
        if (in_array($path, $GLOBALS['DEL_ABSENTS'] ?? [], true)) { return [400, ['error' => ['code' => 100, 'message' => 'Unsupported delete request. Object does not exist']]]; }
        if (in_array($path, $GLOBALS['DEL_REFUS'] ?? [], true)) { return [400, ['error' => ['code' => 200, 'message' => '(#200) Permissions error']]]; }
        return [200, ['success' => true]];
    }
    if ($m === 'GET' && in_array($path, $GLOBALS['DEL_ABSENTS'] ?? [], true)) { return [400, ['error' => ['code' => 100, 'message' => 'Object does not exist']]]; }
    if ($m === 'GET' && $path === 'me/accounts') {
        return [200, ['data' => [['id' => '111', 'name' => 'L\'Atelier By Halle', 'access_token' => 'PT111', 'instagram_business_account' => ['id' => '17841']],
                                 ['id' => '222', 'name' => 'L\'Atelier By Wavre', 'access_token' => 'PT222']]]];
    }
    // Story d'une Page : la photo (non publiée) puis la story.
    if ($m === 'POST' && preg_match('#^(111|222)/photo_stories$#', $path, $mm)) { return [200, ['success' => true, 'post_id' => $mm[1] . '_s' . $id()]]; }
    if ($m === 'POST' && preg_match('#^(111|222)/(photos|feed|videos)$#', $path, $mm)) {
        if (isset($restreinte[$mm[1]])) { return [400, ['error' => ['code' => 368, 'message' => 'Page restreinte']]]; }
        return [200, $mm[2] === 'photos' ? ['id' => $id(), 'post_id' => $mm[1] . '_' . $id()] : ['id' => $mm[1] . '_' . $id()]];
    }
    if ($m === 'GET' && $path === '17841') { return [200, ['id' => '17841', 'username' => 'latelierby.halle', 'name' => 'Atelier Halle', 'profile_picture_url' => 'https://cdn.ig/halle.jpg', 'followers_count' => 2300]]; }
    // Calendriers déjà tenus chez Meta : profil de la Page, publications, posts programmés.
    if ($m === 'GET' && in_array($path, ['111', '222'], true) && str_contains((string) ($p['fields'] ?? ''), 'picture')) {
        return [200, ['id' => $path, 'name' => $path === '111' ? "L'Atelier By Halle" : "L'Atelier By Wavre", 'username' => 'atelier' . $path, 'link' => 'https://facebook.com/' . $path,
            'followers_count' => $path === '111' ? 1500 : 800, 'picture' => ['data' => ['url' => 'https://cdn.fb/p' . $path . '.jpg']]]];
    }
    // Suivi des abonnés : insights de la Page 111 et de l'Instagram 17841 ; la Page 222 refuse (permission).
    if ($m === 'GET' && $path === '111/insights') {
        $e = static fn (int $j) => date('Y-m-d', strtotime('-' . $j . ' days')) . 'T07:00:00+0000';
        // Analyse des vues : les vues de la Page jour par jour (noms 2025) ; retirées, ce sont ses visites.
        if (in_array($p['metric'] ?? '', ['page_media_view', 'page_impressions'], true)) {
            if (!empty($GLOBALS['VUES_RETIREES'])) { return [400, ['error' => ['code' => 100, 'message' => '(#100) The value must be a valid insights metric']]]; }
            return [200, ['data' => [['name' => $p['metric'], 'period' => 'day', 'values' => [['value' => 120, 'end_time' => $e(2)], ['value' => 340, 'end_time' => $e(1)], ['value' => 90, 'end_time' => $e(0)]]]]]];
        }
        if (($p['metric'] ?? '') === 'page_views_total') { return [200, ['data' => [['name' => 'page_views_total', 'period' => 'day', 'values' => [['value' => 9, 'end_time' => $e(1)], ['value' => 4, 'end_time' => $e(0)]]]]]]; }
        return [200, ['data' => [['name' => 'page_daily_follows_unique', 'period' => 'day', 'values' => [['value' => 5, 'end_time' => $e(1)], ['value' => 3, 'end_time' => $e(0)]]],
            ['name' => 'page_daily_unfollows_unique', 'period' => 'day', 'values' => [['value' => 1, 'end_time' => $e(1)], ['value' => 0, 'end_time' => $e(0)]]]]]];
    }
    if ($m === 'GET' && $path === '222/insights') { return [400, ['error' => ['code' => 10, 'message' => 'Requires read_insights permission']]]; }
    // Lot Graph (`batch`) : abonnés et désabonnements d'un jour par requête ; BATCH_REFUS : Meta les refuse.
    if ($m === 'POST' && $path === '' && isset($p['batch'])) {
        return [200, array_map(static function ($q) {
            if (!empty($GLOBALS['BATCH_REFUS'])) { return ['code' => 400, 'body' => json_encode(['error' => ['code' => 100, 'message' => '(#100) metric follows_and_unfollows non disponible']])]; }
            parse_str((string) parse_url((string) $q['relative_url'], PHP_URL_QUERY), $qq);
            $j = (int) gmdate('j', (int) $qq['since']);
            if (gmdate('H', (int) $qq['since']) !== '12') { return ['code' => 200, 'body' => json_encode(['data' => []])]; }  // la veille chez Meta : refusé du test
            return ['code' => 200, 'body' => json_encode(['data' => [['name' => 'follows_and_unfollows', 'period' => 'day', 'total_value' => ['breakdowns' => [['dimension_keys' => ['follow_type'],
                'results' => [['dimension_values' => ['FOLLOWER'], 'value' => 2 + $j % 3], ['dimension_values' => ['NON_FOLLOWER'], 'value' => $j % 2]]]]]]]])];
        }, json_decode((string) $p['batch'], true))];
    }
    if ($m === 'GET' && $path === '17841/insights' && ($p['metric'] ?? '') === 'views') { return [200, ['data' => [['name' => 'views', 'period' => 'day', 'total_value' => ['value' => 777]]]]]; }
    if ($m === 'GET' && $path === '17841/insights' && ($p['metric'] ?? '') === 'reach') {
        return [200, ['data' => [['name' => 'reach', 'period' => 'day', 'values' => [['value' => 60, 'end_time' => date('Y-m-d', strtotime('-1 day')) . 'T07:00:00+0000'], ['value' => 85, 'end_time' => date('Y-m-d') . 'T07:00:00+0000']]]]]];
    }
    if ($m === 'GET' && $path === '17841/insights') { return [200, ['data' => [['name' => 'follower_count', 'period' => 'day', 'values' => [['value' => 4, 'end_time' => date('Y-m-d') . 'T07:00:00+0000']]]]]]; }
    // Chiffres d'une publication (fiche du calendrier) : la Page 111 a retiré post_clicks (refus du lot), la 222 refuse les insights.
    if ($m === 'GET' && preg_match('#^111_\d+/insights$#', $path)) {
        $noms = explode(',', (string) ($p['metric'] ?? ''));
        if (array_intersect($noms, ['post_clicks', 'post_impressions', 'post_impressions_unique'])) { return [400, ['error' => ['code' => 100, 'message' => '(#100) The value must be a valid insights metric']]]; }
        if (!empty($GLOBALS['INSIGHTS_VIDES'])) { return [200, ['data' => []]]; }  // token sans read_insights (prod) : métriques acceptées, aucune valeur
        $v = ['post_media_view' => 1234, 'post_total_media_view_unique' => 980, 'post_video_views' => 0, 'post_reactions_by_type_total' => ['like' => 30, 'love' => 5]];
        return [200, ['data' => array_values(array_map(static fn ($n) => ['name' => $n, 'period' => 'lifetime', 'values' => [['value' => $v[$n]]]], array_intersect($noms, array_keys($v))))]];
    }
    if ($m === 'GET' && preg_match('#^222_\d+/insights$#', $path)) { return [400, ['error' => ['code' => 10, 'message' => 'Requires read_insights permission']]]; }
    if ($m === 'GET' && preg_match('#^(111|222)_\d+$#', $path)) { return [400, ['error' => ['code' => 10, 'message' => 'Requires pages_read_user_content permission']]]; }
    if ($m === 'GET' && $path === 'm2/insights') {
        return [200, ['data' => [['name' => 'views', 'values' => [['value' => 500]]], ['name' => 'reach', 'values' => [['value' => 400]]], ['name' => 'saved', 'values' => [['value' => 7]]],
            ['name' => 'shares', 'values' => [['value' => 3]]], ['name' => 'total_interactions', 'values' => [['value' => 60]]]]]];
    }
    if ($m === 'GET' && $path === 'm2') { return [200, ['like_count' => 41, 'comments_count' => 6]]; }
    // Commentaires des publications récentes (src/commentaires.php) : Halle (Facebook, dont une réponse de la Page) et l'Instagram.
    if ($m === 'GET' && $path === '111/published_posts' && str_contains((string) ($p['fields'] ?? ''), 'comments.limit(')) {
        $c = static fn (string $id, string $qui, string $txt, string $de = 'u1') => ['id' => $id, 'from' => ['id' => $de, 'name' => $qui], 'message' => $txt, 'created_time' => date('c', strtotime('-2 hours')), 'permalink_url' => 'https://facebook.com/' . $id];
        return [200, ['data' => [['id' => '111_c1', 'message' => 'Nouvelle tarte aux pommes ! Promo -20 % ce week-end à Halle.', 'created_time' => date('c', strtotime('-1 day')), 'permalink_url' => 'https://facebook.com/111_c1',
            'comments' => ['data' => [$c('111_c1_1', 'Julie D.', 'Trop bon !!'), $c('111_c1_2', 'Marc B.', 'Jusqu’à quand la promo ?'), $c('111_c1_3', 'Paul R.', 'J’ai trouvé un cheveu dans ma tarte, inadmissible.'),
                $c('111_c1_4', 'L’Atelier By Halle', 'Merci à vous !', '111')]]]]]];
    }
    if ($m === 'GET' && $path === '17841/media' && str_contains((string) ($p['fields'] ?? ''), 'comments.limit(')) {
        return [200, ['data' => [['id' => 'm2', 'caption' => 'La brioche du dimanche', 'permalink' => 'https://instagram.com/p/m2', 'timestamp' => date('c', strtotime('-1 day')),
            'comments' => ['data' => [['id' => 'igc_1', 'text' => 'Où se trouve la boutique ?', 'username' => 'anna', 'timestamp' => date('c', strtotime('-3 hours'))]]]],
            ['id' => 'm0', 'caption' => 'Ancienne', 'timestamp' => date('c', strtotime('-40 days')), 'comments' => ['data' => [['id' => 'igc_old', 'text' => 'Vieux', 'username' => 'x', 'timestamp' => date('c', strtotime('-40 days'))]]]]]]];
    }
    // Les vues lues avec la liste (`insights.metric(…)`) ; refusées (GROUPE_REFUS) : relues une par une.
    if ($m === 'GET' && $path === '111/published_posts' && str_contains((string) ($p['fields'] ?? ''), 'insights.metric(')) {
        if (!empty($GLOBALS['GROUPE_REFUS']) || !str_contains((string) $p['fields'], 'post_media_view')) { return [400, ['error' => ['code' => 100, 'message' => '(#100) The value must be a valid insights metric']]]; }
        return [200, ['data' => array_map(static fn ($x) => $x + ['insights' => ['data' => [['name' => 'post_media_view', 'values' => [['value' => $x['id'] === '111_9001' ? 1234 : 50]]],
            ['name' => 'post_total_media_view_unique', 'values' => [['value' => $x['id'] === '111_9001' ? 980 : 40]]]]]], $GLOBALS['META_PUBLIES'] ?? [])]];
    }
    if ($m === 'GET' && $path === '111/published_posts') { return [200, ['data' => $GLOBALS['META_PUBLIES'] ?? []]]; }
    if ($m === 'GET' && $path === '111/scheduled_posts') { return [200, ['data' => $GLOBALS['META_PROGRAMMES'] ?? []]]; }
    if ($m === 'GET' && preg_match('#^222/(published|scheduled)_posts$#', $path)) { return [400, ['error' => ['code' => 10, 'message' => 'Permission manquante : pages_read_engagement']]]; }
    if ($m === 'GET' && $path === '222/posts') {
        if (!empty($GLOBALS['POSTS_222_REFUS'])) { return [400, ['error' => ['code' => 10, 'message' => 'Permission manquante : pages_read_engagement']]]; }
        return [200, ['data' => [['id' => '222_7001', 'message' => 'Publié sur la Page de Wavre', 'created_time' => date('c', strtotime('-1 day 10:00'))]]]];
    }
    if ($m === 'GET' && $path === '222/feed') { return [400, ['error' => ['code' => 10, 'message' => 'Permission manquante : pages_read_engagement']]]; }
    if ($m === 'POST' && $path === '17841/media') { return [200, ['id' => 'c' . $id()]]; }
    // L'Instagram de Halle relié pour les posts du siège (17/12/2026) : ses conteneurs et sa publication.
    if ($m === 'POST' && $path === '1784100004/media') { return [200, ['id' => 'c' . $id()]]; }
    if ($m === 'POST' && $path === '1784100004/media_publish') { return [200, ['id' => 'ig' . $id()]]; }
    if ($path === '17841/media_publish') {
        if ($igPanne > 0 && ++$igPub === $igPanne) { return [400, ['error' => ['code' => 9007, 'message' => 'Media ID is not available']]]; }
        return [200, ['id' => 'ig' . $id()]];
    }
    if ($m === 'GET' && $path === '17841/media' && str_contains((string) ($p['fields'] ?? ''), 'insights.metric(')) {
        if (!str_contains((string) $p['fields'], '(views,')) { return [400, ['error' => ['code' => 100, 'message' => '(#100) Invalid metric']]]; }
        $i = static fn (int $v, int $r) => ['insights' => ['data' => [['name' => 'views', 'values' => [['value' => $v]]], ['name' => 'reach', 'values' => [['value' => $r]]]]]];
        return [200, ['data' => [['id' => 'm2', 'media_type' => 'IMAGE', 'media_url' => 'https://cdn.ig/m2.jpg', 'permalink' => 'https://instagram.com/p/m2', 'timestamp' => date('c', strtotime('-1 day'))] + $i(500, 400),
            ['id' => 'm1', 'media_type' => 'VIDEO', 'media_url' => 'https://cdn.ig/m1.mp4', 'thumbnail_url' => 'https://cdn.ig/m1.jpg', 'timestamp' => date('c', strtotime('-3 days'))] + $i(200, 150)]]];
    }
    if ($m === 'GET' && $path === '17841/media') {
        return [200, ['data' => [['id' => 'm2', 'media_type' => 'IMAGE', 'media_url' => 'https://cdn.ig/m2.jpg', 'permalink' => 'https://instagram.com/p/m2', 'timestamp' => date('c', strtotime('-1 day'))],
            ['id' => 'm1', 'media_type' => 'VIDEO', 'media_url' => 'https://cdn.ig/m1.mp4', 'thumbnail_url' => 'https://cdn.ig/m1.jpg', 'timestamp' => date('c', strtotime('-3 days'))]]]];
    }
    if ($m === 'GET' && preg_match('#^c\d+$#', $path)) { return [200, ['status_code' => 'FINISHED']]; }
    // Dark posts : vidéo de pub, relecture de la créa, commentaires.
    if ($m === 'POST' && preg_match('#^act_\d+/advideos$#', $path)) { return [200, ['id' => 'v' . $id()]]; }
    if ($m === 'GET' && preg_match('#^v\d+$#', $path)) { return [200, ['status' => ['video_status' => 'ready']]]; }
    if ($m === 'GET' && preg_match('#^v\d+/thumbnails$#', $path)) { return [200, ['data' => [['uri' => 'https://cdn.fb/vignette.jpg', 'is_preferred' => true]]]]; }
    if ($m === 'GET' && preg_match('#^\d+$#', $path) && str_contains((string) ($p['fields'] ?? ''), 'effective_object_story_id')) {
        return [200, ['effective_object_story_id' => '111_8' . $path, 'effective_instagram_media_id' => '1790' . $path]];
    }
    if ($m === 'GET' && preg_match('#^1790\d+$#', $path)) { return [200, ['permalink' => 'https://www.instagram.com/p/AD' . $path]]; }
    if ($m === 'GET' && preg_match('#^(\d+_\d+)/comments$#', $path, $mm)) {
        return [200, ['data' => [['id' => $mm[1] . '_c1', 'from' => ['name' => 'Julie D.'], 'message' => 'Ça a l’air délicieux', 'created_time' => date('c')]]]];
    }
    if ($m === 'GET' && preg_match('#^(1790\d+)/comments$#', $path, $mm)) {
        return [200, ['data' => [['id' => 'igc' . $mm[1], 'username' => 'marc.b', 'text' => 'On passe samedi', 'timestamp' => date('c')]]]];
    }
    // Devise et minimums d'un compte publicitaire : le compte réseau act_2000 est en złotys (500 PLN de plafond minimum).
    if ($m === 'GET' && preg_match('#^act_\d+$#', $path) && str_contains((string) ($p['fields'] ?? ''), 'min_campaign_group_spend_cap')) {
        return [200, $path === 'act_2000' ? ['currency' => 'PLN', 'min_campaign_group_spend_cap' => '50000', 'min_daily_budget' => 500] : ['currency' => 'EUR', 'min_campaign_group_spend_cap' => '10000', 'min_daily_budget' => 100]];
    }
    if ($m === 'GET' && preg_match('#^act_\d+$#', $path)) { return [200, ['name' => 'Compte ' . $path, 'account_status' => 1]]; }
    // Centres d'intérêt : « Pâtisserie » d'abord rendu sous un id abandonné par Meta ; « Refus » fait refuser l'ad set.
    if ($m === 'GET' && $path === 'search' && ($p['q'] ?? '') === 'Pâtisserie') { return [200, ['data' => [['id' => '6003999001', 'name' => 'Pâtisserie'], ['id' => '6003999002', 'name' => 'Pâtisserie fine']]]]; }
    if ($m === 'GET' && $path === 'search' && ($p['q'] ?? '') === 'Refus') { return [200, ['data' => [['id' => '6003000666', 'name' => 'Refus']]]]; }
    if ($m === 'POST' && preg_match('#^act_\d+/adsets$#', $path) && str_contains((string) ($p['targeting'] ?? ''), '6003999001')) {
        return [400, ['error' => ['code' => 100, 'message' => 'Invalid parameter', 'error_user_msg' => 'Veuillez mettre à jour la spécification cible pour les supprimer ou les remplacer par d’autres options. Autres options pertinentes : '
            . '[{"deprecated_interest_id":"6003999001","deprecated_interest_name":"P\\u00e2tisserie","alternative_interest_id":"6003436950375","alternative_interest_name":"Restaurants"}]']]];
    }
    if ($m === 'POST' && preg_match('#^act_\d+/adsets$#', $path) && str_contains((string) ($p['targeting'] ?? ''), '6003000666')) { return [400, ['error' => ['code' => 100, 'message' => 'Invalid parameter']]]; }
    if ($m === 'POST' && preg_match('#^act_\d+/adcreatives$#', $path) && ($p['name'] ?? '') === 'Créa · App en dev') {
        return [400, ['error' => ['code' => 100, 'error_subcode' => 1885183, 'message' => 'Invalid parameter', 'error_user_msg' => 'La publication du contenu publicitaire de la publicité a été créé par une application en cours de développement. Elle doit être publique pour créer cette publicité.']]];
    }
    if ($m === 'GET' && preg_match('#^7\d{3}$#', $path) && str_contains((string) ($p['fields'] ?? ''), 'daily_budget')) {
        foreach ($GLOBALS['META_EXISTANT']['campaigns'] ?? [] as $c) { if ($c['id'] === $path) { return [200, $c]; } }
    }
    if ($m === 'GET' && preg_match('#^(7\d{3})/adsets$#', $path, $mm)) {
        return [200, ['data' => array_values(array_filter($GLOBALS['META_EXISTANT']['adsets'] ?? [], static fn ($x) => $x['campaign_id'] === $mm[1]))]];
    }
    if ($m === 'GET' && preg_match('#^(7\d{3})/ads$#', $path, $mm)) {
        return [200, ['data' => array_values(array_filter($GLOBALS['META_EXISTANT']['ads'] ?? [], static fn ($x) => $x['campaign_id'] === $mm[1]))]];
    }
    if ($m === 'POST' && preg_match('#^7\d{3}/copies$#', $path)) { return [200, ['copied_campaign_id' => '9' . $id()]]; }
    if ($m === 'GET' && $path === 'search') { return [200, ['data' => ($p['type'] ?? '') === 'adlocale' ? [['key' => 9, 'name' => 'French (All)'], ['key' => 14, 'name' => 'Dutch']] : [['id' => '6003107902', 'name' => $p['q']]]]]; }
    // Assistant « Nouvelle publicité » : estimation de Meta et publics enregistrés.
    if ($m === 'GET' && preg_match('#^act_\d+/delivery_estimate$#', $path)) {
        $GLOBALS['ESTIMATIONS'][] = json_decode((string) ($p['targeting_spec'] ?? '{}'), true);
        return [200, ['data' => [['estimate_mau_lower_bound' => 9000, 'estimate_mau_upper_bound' => 17000, 'estimate_ready' => true,
            'daily_outcomes_curve' => [['spend' => 0, 'reach' => 0, 'actions' => 0], ['spend' => 600, 'reach' => 700, 'actions' => 22], ['spend' => 1500, 'reach' => 1300, 'actions' => 45]]]]]];
    }
    if ($m === 'POST' && preg_match('#^act_\d+/customaudiences$#', $path)) { return [200, ['id' => 'CA' . $id()]]; }
    // Campagnes déjà présentes chez Meta (récupération) : seul act_2001 en a.
    if ($m === 'GET' && $path === 'act_2001/insights' && ($p['level'] ?? '') === 'ad') { return [200, ['data' => $GLOBALS['META_DEPENSES'] ?? []]]; }
    if ($m === 'GET' && preg_match('#^act_\d+/(campaigns|adsets|ads|insights)$#', $path, $mm)) {
        return [200, ['data' => $path === 'act_2001/' . $mm[1] ? ($GLOBALS['META_EXISTANT'][$mm[1]] ?? []) : []]];
    }
    if (preg_match('#^act_\d+/(campaigns|adsets|adcreatives|ads)$#', $path)) { return [200, ['id' => $id()]]; }
    if (preg_match('#^act_\d+/adimages$#', $path)) { return [200, ['images' => ['x' => ['hash' => 'HASH1']]]]; }
    if (preg_match('#^(111|222)/leadgen_forms$#', $path)) { return [200, ['id' => 'F' . $id()]]; }
    if ($m === 'GET' && preg_match('#^F\d+/leads$#', $path)) {
        return [200, ['data' => [['id' => 'L1', 'created_time' => date('c'), 'form_id' => 'F', 'ad_name' => 'Pub B2B',
            'field_data' => [['name' => 'full_name', 'values' => ['Marie Claes']], ['name' => 'email', 'values' => ['m@ex.be']], ['name' => 'nb_personnes', 'values' => ['16 à 30']]]]]]];
    }
    if ($m === 'GET' && preg_match('#^\d+/insights$#', $path)) {
        return [200, ['data' => [['spend' => '40.50', 'reach' => '1200', 'impressions' => '3000', 'clicks' => '60',
            'actions' => [['action_type' => 'post_engagement', 'value' => '90'], ['action_type' => 'video_view', 'value' => '15']]]]]];
    }
    if ($m === 'GET' && $path === 'me' && str_contains((string) ($p['fields'] ?? ''), 'business')) { return [200, ['id' => '55', 'name' => 'SU', 'business' => ['id' => '900', 'name' => 'Atelier By BM']]]; }
    if ($m === 'GET' && $path === '900/owned_pages') {
        return [200, ['data' => [['id' => '111', 'name' => "L'Atelier By Halle", 'instagram_business_account' => ['id' => '17841', 'username' => 'latelierby.halle']],
            ['id' => '222', 'name' => "L'Atelier By Wavre"], ['id' => '999', 'name' => "L'Atelier By"]]]];
    }
    if ($m === 'GET' && $path === '900/client_pages') { return [400, ['error' => ['code' => 200, 'message' => 'Permissions error']]]; }
    if ($m === 'GET' && $path === '900/owned_ad_accounts') {
        return [200, ['data' => [['id' => 'act_2001', 'account_id' => '2001', 'name' => 'Atelier By - Halle', 'account_status' => 1, 'currency' => 'EUR'],
            ['id' => 'act_2002', 'account_id' => '2002', 'name' => 'Atelier Wavre', 'account_status' => 2, 'currency' => 'EUR'], ['id' => 'act_2000', 'name' => "L'Atelier By réseau", 'account_status' => 1]]]];
    }
    if ($m === 'GET' && in_array($path, ['900/client_ad_accounts', 'me/adaccounts', '900/instagram_accounts'], true)) { return [200, ['data' => []]]; }
    if ($m === 'GET' && $path === '900/adspixels') { return [200, ['data' => [['id' => '880112', 'name' => 'Pixel webshop']]]]; }
    if ($m === 'GET' && $path === 'debug_token') {
        return [200, ['data' => ['is_valid' => true, 'expires_at' => strtotime('2027-01-01 12:00'), 'app_id' => '424242', 'application' => 'Atelier Social',
            'type' => 'SYSTEM_USER', 'scopes' => ['pages_manage_posts', 'ads_management']]]];
    }
    if ($m === 'GET' && preg_match('#^\d+$#', $path)) { return [200, ['effective_status' => 'ACTIVE']]; }
    if ($m === 'POST' && preg_match('#^\w+$#', $path)) { return [200, ['success' => true]]; }
    return [404, ['error' => ['code' => 803, 'message' => 'route simulée inconnue : ' . $m . ' ' . $path]]];
};
// L'API TFBuddy simulée : boutiques publiques, connexion, swagger réduit pour l'audit.
putenv('SOCIAL_TFB_TEST=1');
$tfbAppels = [];
Tfb::$transport = static function (string $m, string $url, array $h, ?string $body) use (&$tfbAppels): array {
    $tfbAppels[] = [$m, $url];
    $p = (string) parse_url($url, PHP_URL_PATH);
    $auth = (bool) array_filter($h, static fn ($x) => str_starts_with($x, 'Authorization: Bearer JWT'));
    if ($p === '/api/v1/public/shops') {
        return [200, json_encode([
            ['id' => 4, 'representative_name' => 'Atelier by - Halle', 'email' => 'halle@atelierby.be', 'street' => 'Basiliekstraat', 'street_num' => '12', 'city' => 'Halle', 'zip' => '1500', 'phone' => '02', 'vat_number' => 'BE1', 'opening_hours' => '07:00', 'closing_hours' => '18:30'],
            ['id' => 5, 'representative_name' => 'Atelier by - Wavre', 'email' => 'wavre@atelierby.be', 'street' => 'Place Bosch', 'street_num' => '3', 'city' => 'Wavre', 'zip' => '1300', 'phone' => '010', 'vat_number' => 'BE2', 'opening_hours' => '07:00', 'closing_hours' => '19:00']])];
    }
    if (preg_match('#/(admin|consultant)/auth/login$#', $p, $mm)) {
        $b = json_decode((string) $body, true);
        return ($b['password'] ?? '') === 'pw' ? [200, json_encode(['access_token' => 'JWT-' . $mm[1]])] : [401, '{"message":"bad"}'];
    }
    if ($p === '/api/swagger/openapi.json') {
        return [200, json_encode(['openapi' => '3.0.0', 'paths' => [
            '/api/v1/public/shops' => ['get' => []], '/api/v1/shops' => ['get' => ['tags' => ['Franchise shop']]],
            '/api/v1/shops/{id}' => ['get' => []], '/api/v1/products' => ['get' => []], '/api/v1/consultant/shops' => ['get' => []],
            '/api/v1/recipes/{param1}' => ['get' => []], '/api/v1/franchisee-shop/{id}/transactions/{date}' => ['get' => []],
            '/api/v1/broken' => ['get' => []], '/api/v1/consultant/shops/sales-kpis' => ['get' => []], '/api/v1/shops/{id}/x' => ['post' => []]]])];
    }
    // Les formules d'un produit (route publique du webshop).
    if (preg_match('#^/api/v1/webshop/shops/(4|5)/products/12/menus$#', $p)) {
        return [200, json_encode([['id' => 4, 'menu_name' => 'Sandwich + boisson', 'name' => 'Avec boisson', 'price_mode' => 'BASE_PLUS', 'price_modifier' => 1.5,
            'slots' => [['label' => 'Boisson'], ['label' => 'Dessert']]]])];
    }
    // Les images du webshop (Cloudflare R2, publiques).
    if (str_contains($url, '.r2.dev/')) {
        return str_contains($url, 'absente') ? [404, ''] : [200, str_contains($url, 'faux') ? '<html>pas une image</html>' : "RIFF\x24\x00\x00\x00WEBPVP8 image"];
    }
    if (!$auth) { return [401, '{"message":"Unauthenticated"}']; }
    // Créer un post : le catalogue du webshop (catégorie → sous-catégorie → produit) et les promotions.
    if (preg_match('#^/api/v1/shops/(4|5)/products/available$#', $p, $mm) && str_contains($url, 'alias_type=webshop')) {
        $img = static fn (string $q) => ['attachment_id' => 1, 'url' => 'https://cdn.r2.dev/webshop/' . $q . '.webp'];
        $biscuit = ['id' => 31, 'name' => 'Biscuiterie', 'webshop_image' => $img('g31')]; $traiteur = ['id' => 26, 'name' => 'Traiteur', 'webshop_image' => $img('g26')];
        $nl = str_contains($url, 'lang_code=nl');
        return [200, json_encode([
            ['id' => 11, 'name' => $nl ? 'Chocoladekoek' : 'Cookie chocolat', 'is_active' => 1, 'id_category' => 32100, 'category_name' => 'Cookies', 'portion_price' => $mm[1] === '4' ? '2.80' : '3.00',
                'category' => ['id' => 32100, 'name' => 'Cookies', 'webshop_image' => $img('c32100'), 'groups' => [$biscuit]], 'webshop_image' => $img('p11'), 'webshop' => ['price_gross' => 2.8],
                'availability_periods' => [['id' => 14, 'name' => 'Gamme Automne']], 'has_menu_options' => false],
            ['id' => 12, 'name' => 'Sandwich jambon', 'is_active' => 1, 'id_category' => 23000, 'category_name' => 'Sandwiches garnis', 'portion_price' => '4.90',
                'category' => ['id' => 23000, 'name' => 'Sandwiches garnis', 'webshop_image' => null, 'groups' => [$traiteur]], 'webshop_image' => null, 'webshop' => ['price_gross' => 4.9],
                'availability_periods' => [], 'has_menu_options' => true],
            ['id' => 13, 'name' => 'Ancien', 'is_active' => 0, 'id_category' => 23000, 'category' => ['id' => 23000, 'name' => 'Sandwiches garnis', 'groups' => [$traiteur]]],
        ])];
    }
    if (preg_match('#^/api/v1/admin/promotions/(bundles|buy-x-get-y|quantity|scheduled-product-discount)(?:/(\d+))?$#', $p, $mm)) {
        $det = [
            15 => ['id' => 15, 'name' => 'Lot sandwich', 'promotion_type' => 'BUNDLE_PROMOTION', 'status' => 'ACTIVE', 'shop_scope_type' => 'ALL_SHOPS', 'shop_ids' => [],
                'bundle_promotion' => ['bundle_price' => '5.90'], 'items' => [['id_product' => 12, 'product_name' => 'Sandwich jambon', 'quantity' => '1.0000']]],
            17 => ['id' => 17, 'name' => '3 Cookies !', 'promotion_type' => 'BUY_X_GET_Y', 'status' => 'ACTIVE', 'shop_scope_type' => 'SELECTED_SHOPS', 'shop_ids' => [5],
                'trigger' => ['quantity' => 2, 'category_ids' => [32100], 'categories' => [['name' => 'Cookies']], 'product_ids' => [], 'products' => []],
                'reward' => ['quantity' => 1, 'category_ids' => [32100], 'categories' => [['name' => 'Cookies']], 'product_ids' => [], 'products' => [], 'type' => 'FIXED_AMOUNT_DISCOUNT', 'value' => '1.40']],
            18 => ['id' => 18, 'name' => 'Inactive', 'promotion_type' => 'BUY_X_GET_Y', 'status' => 'INACTIVE', 'shop_scope_type' => 'ALL_SHOPS', 'trigger' => ['product_ids' => [11]], 'reward' => ['product_ids' => [11]]],
            19 => ['id' => 19, 'name' => 'Terminée', 'promotion_type' => 'BUY_X_GET_Y', 'status' => 'ACTIVE', 'valid_to' => '2020-01-01 00:00:00', 'shop_scope_type' => 'ALL_SHOPS',
                'trigger' => ['quantity' => 1, 'product_ids' => [11]], 'reward' => ['quantity' => 1, 'product_ids' => [11], 'type' => 'FREE']],
        ];
        // La page 2 de « X acheté → Y » (12/12/2026, les Cannelloni de Halle : une promotion au-delà de la première page).
        $det[20] = ['id' => 20, 'name' => 'Cannelloni 2+1', 'promotion_type' => 'BUY_X_GET_Y', 'status' => 'ACTIVE', 'shop_scope_type' => 'SELECTED_SHOPS', 'shop_ids' => [4],
            'trigger' => ['quantity' => 2, 'product_ids' => [2110006], 'products' => [['name' => 'Cannelloni - ricotta & épinards']]],
            'reward' => ['quantity' => 1, 'product_ids' => [2110006], 'products' => [['name' => 'Cannelloni - ricotta & épinards']], 'type' => 'FREE']];
        if (!empty($mm[2])) { $GLOBALS['tfbPromoFiches'] = ($GLOBALS['tfbPromoFiches'] ?? 0) + 1; return isset($det[(int) $mm[2]]) ? [200, json_encode(['data' => $det[(int) $mm[2]]])] : [404, '{}']; }
        parse_str((string) parse_url($url, PHP_URL_QUERY), $qp);
        $page = (int) ($qp['page'] ?? 1);
        $liste = match ($mm[1]) { 'bundles' => [15], 'buy-x-get-y' => $page === 1 ? [17, 18, 19, 15] : ($page === 2 ? [20] : []), default => [] };
        return [200, json_encode(['items' => array_map(static fn ($i) => array_intersect_key($det[$i], array_flip(['id', 'name', 'promotion_type', 'status'])), $liste), 'pagination' => ['page' => 1]])];
    }
    if ($p === '/api/v1/shops') { return [200, json_encode(['data' => [['id' => 4, 'name' => 'Halle', 'active' => true], ['id' => 5, 'name' => 'Wavre', 'active' => true]]])]; }
    if ($p === '/api/v1/shops/4' || $p === '/api/v1/consultant/shops') { return [200, '{"id":4}']; }
    if ($p === '/api/v1/products') { return [403, '{"message":"Forbidden"}']; }
    if ($p === '/api/v1/shops/4/products/available') {
        $nl = str_contains($url, 'lang_code=nl');
        return [200, json_encode([['id' => 1, 'name' => $nl ? 'Krokante brioche' : 'Brioche croustillante', 'is_active' => 1, 'category_name' => 'Viennoiseries', 'portion_price' => '4.20'],
            ['id' => 2, 'name' => 'Carton pro', 'is_active' => 1, 'category_name' => 'B.2.B - Cartons', 'portion_price' => '39.60'],
            ['id' => 3, 'name' => 'Ancien', 'is_active' => 0, 'category_name' => 'Pains', 'portion_price' => '2']])];
    }
    if ($p === '/api/v1/product-availability-periods') { return [200, json_encode([['id' => 14, 'name' => '🍂 Gamme Automne', 'is_active' => 1], ['id' => 15, 'name' => 'Vieille', 'is_active' => 0]])]; }
    if (preg_match('#^/api/v1/shops/(4|5)/statistics/sales/(product-category-groups|kpis)$#', $p, $mm) && getenv('SOCIAL_TFB_VENTES')) {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
        $camp = ($q['date_from'] ?? '') >= date('Y-m-d', strtotime('-6 days'));
        if ($mm[2] === 'kpis') { return [200, json_encode(['tickets' => $camp ? 300 : 200, 'ca' => 1])]; }
        return [200, json_encode([['product_name' => 'Brioche croustillante', 'category_name' => 'Viennoiseries', 'sold_qty' => $camp ? '50' : '30', 'sales_value' => $camp ? '210.00' : '126.00'],
            ['product_name' => 'Pain', 'category_name' => 'Pains', 'sold_qty' => '9', 'sales_value' => '99']])];
    }
    if (str_starts_with($p, '/api/v1/franchisee-shop/4/transactions/')) { return [200, '[]']; }
    if ($p === '/api/v1/broken') { return [500, '{"message":"Server Error"}']; }
    if ($p === '/api/v1/consultant/shops/sales-kpis') { return str_contains($url, 'date_from=') ? [200, '{"kpis":{}}'] : [500, '{"status":"error","description":"Validation errors in request"}']; }
    return [404, 'not found'];
};

$appelsVers = static function (string $re) use (&$appels): array { return array_values(array_filter($appels, static fn ($a) => preg_match($re, $a[1]))); };

// La clé maîtresse des clés chiffrées (erp_cles, mar.social.*) : un fichier propre au test (en production, celui du module Marketing).
$cleMaitresse = $tmp . '/master.key';
@mkdir($tmp, 0700, true);
file_put_contents($cleMaitresse, base64_encode(random_bytes(32)));
putenv('SOCIAL_KEYS_FILE=' . $cleMaitresse);
SocCles::oublier();

echo "Installation\n";
// Une base d'avant le 05/11/2026 : les tables portaient `social_`. Un appel arrivé trop tôt a
// déjà créé une `mar_sa_lead` vide à côté de l'ancienne, pleine.
$pdo->exec("CREATE TABLE social_parametre (cle VARCHAR(64) PRIMARY KEY, valeur LONGTEXT NOT NULL, secret TINYINT(1) NOT NULL DEFAULT 0, maj_le DATETIME NOT NULL)");
$pdo->exec("INSERT INTO social_parametre VALUES ('marge', '0.6', 0, NOW())");
$pdo->exec("CREATE TABLE social_lead (id VARCHAR(40) PRIMARY KEY, data LONGTEXT NULL)");
$pdo->exec("INSERT INTO social_lead VALUES ('L-ANCIEN', '{}')");
$pdo->exec("CREATE TABLE mar_sa_lead (id VARCHAR(40) PRIMARY KEY, data LONGTEXT NULL)");
socMigrerPrefixe();
$restantes = $pdo->query("SHOW TABLES LIKE 'social\\_%'")->fetchAll(PDO::FETCH_COLUMN);
check('préfixe : les tables social_* passent sous mar_sa_*, données comprises (une mar_sa_ vide créée trop tôt cède la place)',
    $restantes === [] && (string) $pdo->query("SELECT valeur FROM mar_sa_parametre WHERE cle = 'marge'")->fetchColumn() === '0.6'
        && (string) $pdo->query("SELECT id FROM mar_sa_lead")->fetchColumn() === 'L-ANCIEN',
    json_encode($restantes));
check('préfixe : la migration rejouée ne fait plus rien', socMigrerPrefixe() === ['renommer' => [], 'conflits' => []]);
// Les deux tables du test n'ont que les colonnes utiles ici : l'installation crée les vraies.
$pdo->exec("DROP TABLE mar_sa_lead");
$pdo->exec("DROP TABLE mar_sa_parametre");
Db::hasTable('mar_sa_lead', true); Db::hasTable('mar_sa_parametre', true);
socInstall();
$tables = $pdo->query("SHOW TABLES LIKE 'mar\\_sa\\_%'")->fetchAll(PDO::FETCH_COLUMN);
foreach (['mar_sa_parametre', 'mar_sa_content', 'mar_sa_campagne', 'mar_sa_publicite', 'mar_sa_formulaire', 'mar_sa_lead', 'mar_sa_groupe',
          'mar_sa_modele', 'mar_sa_boutique', 'mar_sa_publication', 'mar_sa_meta_objet', 'mar_sa_resultat', 'mar_sa_activite'] as $t) {
    check("table $t", in_array($t, $tables, true));
}
check('aucune table hors préfixe mar_sa_ créée par le module', !array_filter($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN), static fn ($t) => str_starts_with($t, 'soc_')));
check('token Meta repris du BO, stocké en base', socSetting('meta_system_token') === 'TOK-BO');
$chiffre = (string) (Db::row("SELECT valeur FROM erp_cles WHERE cle = 'mar.social.meta_system_token' AND portail = 'mar'")['valeur'] ?? '');
check('token chiffré dans erp_cles (mar.social.*), rien du clair, plus dans l\'ancienne table',
    preg_match('/^(x1|g1):/', $chiffre) === 1 && !str_contains($chiffre, 'TOK-BO')
        && Db::row("SELECT 1 FROM mar_sa_parametre WHERE cle = 'meta_system_token'") === null);
check('Meta lit le token dans erp_cles', Meta::config()['systemToken'] === 'TOK-BO');
socSettingPut('meta_system_token', 'TOK-DB', true);
check('changer la clé en base change la clé utilisée', Meta::config()['systemToken'] === 'TOK-DB');
check('les clés secrètes ne partent pas au navigateur', !str_contains(json_encode(socParams()), 'TOK-DB'));

echo "Réglages et clés (mar_variable, erp_cles)\n";
// Sans clé maîtresse lisible : une clé reste dans l'ancienne table (jamais en clair dans mar_variable), et se lit encore.
putenv('SOCIAL_KEYS_FILE=' . $tmp . '/absente.key'); SocCles::oublier();
socSettingPut('anthropic_api_key', 'sk-sans-maitresse-123456', true);
check('sans clé maîtresse : la clé reste dans l\'ancienne table, lisible, jamais dans mar_variable',
    socSetting('anthropic_api_key') === 'sk-sans-maitresse-123456'
        && Db::row("SELECT 1 FROM mar_sa_parametre WHERE cle = 'anthropic_api_key' AND secret = 1") !== null
        && Db::row("SELECT 1 FROM mar_variable WHERE name = 'anthropic_api_key'") === null
        && !str_contains(json_encode(socParams()), 'sans-maitresse'));
// La clé maîtresse revient : le démarrage suivant verse la clé, chiffrée, et vide l'ancienne ligne.
putenv('SOCIAL_KEYS_FILE=' . $cleMaitresse); SocCles::oublier();
$verse = socMigrerParametres();
check('clé maîtresse revenue : la clé est versée chiffrée dans erp_cles, l\'ancienne ligne disparaît, la valeur se relit',
    $verse['cles'] >= 1 && socSetting('anthropic_api_key') === 'sk-sans-maitresse-123456'
        && Db::row("SELECT 1 FROM mar_sa_parametre WHERE cle = 'anthropic_api_key'") === null
        && (string) (Db::row("SELECT indice FROM erp_cles WHERE cle = 'mar.social.anthropic_api_key'")['indice'] ?? '') === '••••3456',
    json_encode($verse));
// Une clé déplacée sous un autre nom ne se déchiffre pas ; une autre clé maîtresse non plus.
$c = (string) Db::row("SELECT valeur FROM erp_cles WHERE cle = 'mar.social.anthropic_api_key'")['valeur'];
check('une valeur chiffrée ne se déchiffre ni sous un autre nom ni sous le module Marketing',
    SocCles::dechiffrer($c, 'meta_app_secret') === null && SocCles::dechiffrer($c, 'anthropic_api_key') !== null);
// Un réglage ordinaire va dans mar_variable ; un cache trop grand pour la colonne reste dans l'ancienne table.
socSettingPut('utilisateur', 'Réseau', false);
check('un réglage va dans mar_variable (module social), valeur JSON', (string) (Db::row("SELECT value FROM mar_variable WHERE module = 'social' AND name = 'utilisateur'")['value'] ?? '') === '"Réseau"');
$gros = str_repeat('x', min(socVariableMax(), 70000) + 10);
socSettingPut('cache_test_gros', $gros, false);
check('une valeur plus grande que la colonne ne casse rien : elle se relit', socSetting('cache_test_gros') === $gros);
socSettingDelete('cache_test_gros');
check('retirer un réglage le retire partout', socSetting('cache_test_gros', 'absent') === 'absent');
$migre = socMigrerParametres();
check('la migration rejouée ne verse plus rien', $migre['variables'] === 0 && $migre['cles'] === 0, json_encode($migre));

echo "Connexion Meta commune (erp_cles, lignes meta_*)\n";
check('connexion commune vide : rien ne casse, rien n’est repris', socMetaConnexion('meta_system_token') === '' && Meta::sources()['systemToken'] !== 'crm');
// Les lignes communes telles que le CRM les écrit (portail commun, en clair).
$pdo->exec("INSERT INTO erp_cles (cle, valeur, secret, portail, integration, maj_le) VALUES ('meta_system_token', 'TOK-CRM', 1, 'commun', 'Meta', NOW()),
    ('meta_app_secret', 'SEC-CRM', 1, 'commun', 'Meta', NOW()), ('meta_app_id', '4242', 0, 'commun', 'Meta', NOW())");
Meta::reset();
check('un champ rempli ici l’emporte sur le CRM', Meta::config()['systemToken'] === 'TOK-DB' && Meta::sources()['systemToken'] === 'social');
$avant = ['id' => socSetting('meta_app_id'), 'url' => socSetting('url_publique'), 'secret' => socSetting('meta_app_secret'), 'verify' => socSetting('meta_verify_token')];
socSettingPut('meta_system_token', '', true);
Db::exec("DELETE FROM mar_sa_parametre WHERE cle = 'meta_app_id'");
Meta::reset();
check('champ vide : le token du CRM est repris', Meta::config()['systemToken'] === 'TOK-CRM' && Meta::sources()['systemToken'] === 'crm');
check('App ID repris du CRM, source dite à l’écran', Meta::config()['appId'] === '4242' && Meta::statut()['sources']['appId'] === 'crm');
check('le token du CRM ne part pas au navigateur', !str_contains(json_encode(socParams()) . json_encode(Meta::statut()), 'TOK-CRM'));
socSettingPut('url_publique', 'https://social.test/social/', false);
check('adresse du webhook inscrite pour le relais de l’API franchise', socMetaRelaisInscrire() === 'https://social.test/social/api/v1/social/webhook'
    && Db::row("SELECT valeur, maj_par FROM erp_cles WHERE cle = 'meta_relais_social'") == ['valeur' => 'https://social.test/social/api/v1/social/webhook', 'maj_par' => 'Social']);
socSettingPut('meta_system_token', 'TOK-ICI', true);
Meta::reset();
[$code, $b] = socRoute('POST', '/parametres/cles/crm');
check('« Reprendre la connexion du CRM » : clés d’ici vidées, celles du CRM utilisées', $code === 200
    && Meta::config()['systemToken'] === 'TOK-CRM' && Meta::config()['appSecret'] === 'SEC-CRM' && ($b['metaStatus']['sources']['systemToken'] ?? '') === 'crm'
    && ($b['metaStatus']['crm']['dispo'] ?? false) === true && !str_contains(json_encode($b), 'TOK-CRM'));
socSettingPut('meta_system_token', 'TOK-DB', true);
socSettingPut('meta_app_secret', $avant['secret'] ?? '', true);
socSettingPut('meta_verify_token', $avant['verify'] ?? '', true);
if ($avant['id'] !== null) { socSettingPut('meta_app_id', $avant['id'], false); }
socSettingPut('url_publique', $avant['url'] ?? '', false);
$pdo->exec("DELETE FROM erp_cles WHERE portail = 'commun'");
Meta::reset();
try { socRoute('POST', '/parametres/cles/crm'); $refus = 0; } catch (HttpError $e) { $refus = $e->status; }
check('sans connexion partagée : la reprise est refusée, rien n’est vidé', $refus === 409 && Meta::config()['systemToken'] === 'TOK-DB');

echo "Une seule application Meta : la nôtre publiée dans la connexion commune\n";
$metaAvantP = Meta::$transport; $dbg = ['valid' => true, 'app' => '7777'];
Meta::$transport = static function (string $m, string $url, array $p) use ($metaAvantP, &$dbg): array {
    if (str_contains($url, '/debug_token')) {
        return [200, ['data' => ['is_valid' => $dbg['valid'], 'app_id' => $dbg['app'], 'type' => 'SYSTEM_USER', 'expires_at' => 0]]];
    }
    return ($metaAvantP)($m, $url, $p);
};
$svPart = ['id' => socSetting('meta_app_id'), 'secret' => socSetting('meta_app_secret'), 'tok' => socSetting('meta_system_token')];
socSettingPut('meta_app_id', '7777', false); socSettingPut('meta_app_secret', 'SEC-SOC', true); socSettingPut('meta_system_token', 'TOK-SOC', true);
// La connexion commune d'avant : une AUTRE application (celle du CRM).
$pdo->exec("INSERT INTO erp_cles (cle, valeur, secret, portail, integration, maj_le) VALUES ('meta_app_id', '4242', 0, 'commun', 'Meta', NOW()),
    ('meta_app_secret', 'SEC-CRM', 1, 'commun', 'Meta', NOW()), ('meta_system_token', 'TOK-CRM', 1, 'commun', 'Meta', NOW()),
    ('meta_page_token', 'PAGE-CRM', 1, 'commun', 'Meta', NOW()), ('meta_page_id', '555', 0, 'commun', 'Meta', NOW())");
Meta::reset();
$dbg['app'] = '9999';
$r = socMetaPartager('test');
check('jeton d’une autre application (selon Meta) : rien n’est publié', $r['fait'] === 'invalide' && socMetaConnexion('meta_app_id') === '4242', json_encode($r));
$dbg['app'] = '7777';
$r = socMetaPartager('test');
$avantJ = json_decode((string) Db::row("SELECT valeur FROM erp_cles WHERE cle = 'meta_avant_social'")['valeur'], true);
check('publiée : application, clé secrète et jeton du module dans les lignes communes', $r['fait'] === 'publiee' && $r['avant'] === '4242'
    && socMetaConnexion('meta_app_id') === '7777' && socMetaConnexion('meta_app_secret') === 'SEC-SOC' && socMetaConnexion('meta_system_token') === 'TOK-SOC'
    && Db::row("SELECT maj_par, secret FROM erp_cles WHERE cle = 'meta_system_token'") == ['maj_par' => 'test', 'secret' => 1], json_encode($r));
check('l’ancienne connexion est gardée (Revenir à l’application précédente du CRM), le jeton de Page de l’ancienne retiré, la Page gardée',
    ($avantJ['appId'] ?? '') === '4242' && ($avantJ['appSecret'] ?? '') === 'SEC-CRM' && ($avantJ['pageToken'] ?? '') === 'PAGE-CRM'
        && ($avantJ['systemToken'] ?? '') === 'TOK-CRM' && ($avantJ['vers'] ?? '') === '7777'
        && socMetaConnexion('meta_page_token') === '' && socMetaConnexion('meta_page_id') === '555');
$r = socMetaPartager('test');
check('publiée deux fois : rien ne bouge, l’ancienne connexion gardée n’est pas écrasée', $r['fait'] === 'deja'
    && (json_decode((string) Db::row("SELECT valeur FROM erp_cles WHERE cle = 'meta_avant_social'")['valeur'], true)['appId'] ?? '') === '4242');
[$code, $b] = socRoute('POST', '/parametres/cles/partager');
check('route « Partager avec l’ERP » : déjà la connexion commune, aucun secret au navigateur', $code === 200 && $b['fait'] === 'deja'
    && !str_contains(json_encode($b), 'TOK-SOC') && !str_contains(json_encode($b), 'SEC-SOC'));
socSettingPut('meta_partage_2026_11', null, false);
Db::exec("DELETE FROM mar_sa_parametre WHERE cle IN ('meta_partage_2026_11', 'meta_partage_essai')");
socMetaPartagerUneFois();
check('une fois : drapeau posé (déjà la nôtre), un second passage ne rappelle pas Meta', is_array(socSetting('meta_partage_2026_11')));
$pdo->exec("DELETE FROM erp_cles WHERE portail = 'commun'");
socSettingPut('meta_app_id', $svPart['id'] ?? '', false); socSettingPut('meta_app_secret', $svPart['secret'] ?? '', true); socSettingPut('meta_system_token', $svPart['tok'] ?? '', true);
if ($svPart['id'] === null) { Db::exec("DELETE FROM mar_sa_parametre WHERE cle = 'meta_app_id'"); }
Meta::$transport = $metaAvantP; Meta::reset();

echo "Boutiques (API TFBuddy + BO)\n";
$shops = socShops();
check('boutiques = celles de l’API, identifiant de caisse', array_column($shops, 'id') === ['4', '5'], json_encode(array_column($shops, 'id')));
check('comptes API repris du BO, mot de passe secret (chiffré dans erp_cles), téléphone dans mar_variable',
    socSetting('tfb_admin_phone') === '0470' && Db::row("SELECT 1 FROM erp_cles WHERE cle = 'mar.social.tfb_admin_password'") !== null
        && Db::row("SELECT 1 FROM mar_variable WHERE module = 'social' AND name = 'tfb_admin_phone'") !== null);
check('franchisé et zone du BO rattachés par pwa_shop_id', socShop('4')['franchisee'] === 'Nathan Charlot');
check('horaires lus dans l’API', socShop('4')['hours'] === '7h00–18h30' && socShop('4')['hoursNl'] === '7u00–18u30');
check('sources tracées', in_array('API public/shops + shops', socShop('4')['sources'], true), json_encode(socShop('4')['sources']));
$hal = socShop('4');
check('page_id repris de Brand Guard', ($hal['ids']['page_id'] ?? '') === '111');
check('adresse lue dans l’API', ($hal['address'] ?? '') === 'Basiliekstraat 12, 1500 Halle', (string) ($hal['address'] ?? ''));
check('position lue dans la caisse', ($hal['geo'][0] ?? 0) == 50.7339);
check('connexion non vérifiée = non connectée', $hal['fb'] === 'none');
socTestConnexions();
$hal = socShop('4'); $wav = socShop('5');
check('test : Page Halle connectée', $hal['fb'] === 'connected');
check('test : Instagram Halle trouvé par la Page', $hal['igs'] === 'connected' && $hal['ids']['instagram_user_id'] === '17841');
check('test : Wavre sans Instagram', $wav['igs'] === 'none');
check('connexions écrites en colonnes', Db::row("SELECT conn_facebook FROM mar_sa_boutique WHERE shop_id = '4'")['conn_facebook'] === 'connected');

echo "Paramètres de l'écran\n";
socStateSave(['shops' => [['id' => '4', 'langs' => ['nl', 'fr'], 'hours' => '7h00–18h30', 'hoursNl' => '7u00–18u30']],
    'meta' => ['ids' => ['4' => ['ad_account_id' => 'act_1001'], '5' => ['ad_account_id' => '1002']], 'networkAccount' => 'act_9000', 'version' => 'v26.0']]);
$hal = socShop('4');
check('langues NL + FR enregistrées', $hal['langs'] === ['nl', 'fr']);
check('ad_account_id enregistré', $hal['ids']['ad_account_id'] === 'act_1001');
check('version API en base', socSetting('meta_version') === 'v26.0' && Meta::config()['version'] === 'v26.0');
$st = socStateGet();
check('état : un groupe par zone de plusieurs boutiques', count($st['groups']) === 1 && count($st['groups'][0]['shops']) === 2);
check('état : modèles de posts livrés', count($st['templates']) >= 4);

echo "Posts : programmation, file, publication\n";
$img = 'data:image/png;base64,' . base64_encode(str_repeat("\x89PNG", 80));
$post = ['id' => 'p1', 'date' => date('Y-m-d', strtotime('+2 days')), 'time' => '08:00', 'type' => 'Produit', 'title' => 'Brioche',
    'img' => $img, 'media' => [['src' => $img, 'kind' => 'img']], 'shops' => ['4', '5'],
    'ch' => ['4' => ['fb' => true, 'ig' => true], '5' => ['fb' => true, 'ig' => false]], 'fb' => true, 'ig' => true,
    'status' => 'Programmé', 'text' => 'Brioche à {ville}, {prix} €. {horaires}', 'textNl' => 'Brioche in {ville}, {prix} €. {horaires}',
    'product' => 'p1', 'spread' => 10];
$r = socStateSave(['changes' => ['posts' => ['upsert' => [$post]]]]);
$p1 = socItem('posts', 'p1');
check('post enregistré dans mar_sa_content', Db::row("SELECT titre, statut, boutiques FROM mar_sa_content WHERE id = 'p1'") === ['titre' => 'Brioche', 'statut' => 'Programmé', 'boutiques' => '4,5']);
check('image data: écrite en fichier', str_starts_with((string) $p1['img'], 'uploads/'), (string) $p1['img']);
$rows = Db::rows("SELECT * FROM mar_sa_publication WHERE content_id = 'p1' ORDER BY prevue_le, canal");
check('3 publications en file (Halle fb+ig, Wavre fb)', count($rows) === 3);
check('étalement de 10 min sur la 2e Page', $rows[2]['prevue_le'] === date('Y-m-d', strtotime('+2 days')) . ' 08:10:00', $rows[2]['prevue_le'] ?? '');
check('rien ne part avant l’heure', socRunQueue() === []);
Db::exec("UPDATE mar_sa_publication SET prevue_le = NOW() - INTERVAL 1 MINUTE WHERE content_id = 'p1'");
$appels = [];
socRunQueue();
$p1 = socItem('posts', 'p1');
check('Wavre refusé (368) → post partiel', $p1['status'] === 'Publié' && count($p1['partial']['ko'] ?? []) === 1, json_encode($p1['partial'] ?? null));
check('motif 368 lisible', str_contains($p1['partial']['ko'][0]['reason'] ?? '', 'code 368'));
$cap = $appelsVers('#^111/photos$#')[0][2] ?? [];
check('légende bilingue NL puis FR, variables résolues', str_starts_with((string) ($cap['caption'] ?? ''), "Brioche in Halle, 4,20 €. 7u00–18u30\n\nBrioche à Halle, 4,20 €. 7h00–18h30"), (string) ($cap['caption'] ?? ''));
check('photo envoyée par URL publique', str_contains((string) ($cap['url'] ?? ''), '/social/uploads/'));
check('token de Page utilisé (pas celui du System User)', ($cap['access_token'] ?? '') === 'PT111');
check('Instagram : conteneur puis publication', count($appelsVers('#^17841/media_publish$#')) === 1);
unset($restreinte['222']);
$p1 = socRetry('p1');
check('relance : Wavre publié, post entièrement publié', $p1['status'] === 'Publié' && empty($p1['partial']));
$p1['status'] = 'Échec';
socStateSave(['changes' => ['posts' => ['upsert' => [$p1]]]]);
check('l’écran ne peut pas réécrire le statut d’un post publié', socItem('posts', 'p1')['status'] === 'Publié');
$p2 = ['id' => 'p2', 'date' => date('Y-m-d'), 'time' => '09:00', 'title' => 'Texte seul', 'shops' => ['5'], 'fb' => true, 'ig' => false, 'status' => 'Publié', 'text' => 'Bonjour {ville}'];
socStateSave(['changes' => ['posts' => ['upsert' => [$p2]]]]);
check('« Publier maintenant » publie dans la requête', socItem('posts', 'p2')['status'] === 'Publié');
check('texte seul → /feed', ($appelsVers('#^222/feed$#')[0][2]['message'] ?? '') === 'Bonjour Wavre');
$p3 = ['id' => 'p3', 'date' => date('Y-m-d', strtotime('+3 days')), 'time' => '09:00', 'title' => 'Brouillon', 'shops' => ['5'], 'fb' => true, 'status' => 'Programmé', 'text' => 'x'];
socStateSave(['changes' => ['posts' => ['upsert' => [$p3]]]]);
$p3['status'] = 'Brouillon';
socStateSave(['changes' => ['posts' => ['upsert' => [$p3]]]]);
check('repassé en brouillon → retiré de la file', (int) Db::row("SELECT COUNT(*) n FROM mar_sa_publication WHERE content_id = 'p3'")['n'] === 0);
socStateSave(['changes' => ['posts' => ['delete' => ['p3']]]]);
check('suppression', socItem('posts', 'p3') === null);

echo "Montages Instagram : carrousel panoramique\n";
$tranche = static fn (int $i) => 'data:image/jpeg;base64,' . base64_encode(str_repeat("\xFF\xD8tranche$i", 40));
$p4 = ['id' => 'p4', 'date' => date('Y-m-d'), 'time' => '10:00', 'type' => 'Gamme saisonnière', 'title' => 'Gamme automne', 'shops' => ['4'],
    'ch' => ['4' => ['fb' => true, 'ig' => true]], 'fb' => true, 'ig' => true, 'status' => 'Publié', 'text' => 'La gamme automne à {ville}',
    'img' => $tranche(1), 'media' => [['src' => $tranche(1), 'kind' => 'img'], ['src' => $tranche(2), 'kind' => 'img'], ['src' => $tranche(3), 'kind' => 'img']],
    'montage' => ['kind' => 'pano', 'm' => ['n' => 3, 'title' => 'Gamme automne', 'band' => 'Brioche · Tarte · Tartelette', 'price' => 'dès 3,60 €', 'sign' => "L'Atelier By"],
        'photos' => [['src' => $img, 'cut' => true, 'name' => 'brioche.png']]]];
$appels = [];
socStateSave(['changes' => ['posts' => ['upsert' => [$p4]]]]);
$p4 = socItem('posts', 'p4');
check('montage : les 3 images et la photo source écrites en fichiers', count(array_filter($p4['media'], static fn ($m) => str_starts_with($m['src'], 'uploads/'))) === 3
    && str_starts_with((string) ($p4['montage']['photos'][0]['src'] ?? ''), 'uploads/'));
check('montage : réglages gardés pour la réouverture', ($p4['montage']['m']['n'] ?? 0) === 3 && ($p4['montage']['kind'] ?? '') === 'pano');
$albums = $appelsVers('#^111/photos$#');
check('Facebook : 3 photos non publiées puis un post album', count($albums) === 3 && in_array($albums[0][2]['published'] ?? null, [false, 'false'], true)
    && count(json_decode((string) ($appelsVers('#^111/feed$#')[0][2]['attached_media'] ?? '[]'), true) ?: []) === 3);
$ig = $appelsVers('#^17841/media$#');
check('Instagram : 3 éléments de carrousel, dans l’ordre', count(array_filter($ig, static fn ($a) => !empty($a[2]['is_carousel_item']))) === 3
    && $ig[0][2]['image_url'] === socPublicUrl($p4['media'][0]['src']));
check('Instagram : un conteneur CAROUSEL publié', count(array_filter($ig, static fn ($a) => ($a[2]['media_type'] ?? '') === 'CAROUSEL' && count(explode(',', $a[2]['children'])) === 3)) === 1
    && count($appelsVers('#^17841/media_publish$#')) === 1);
check('post montage publié', $p4['status'] === 'Publié' && empty($p4['partial']));

echo "Frise de grille : 3 posts Instagram, visuel entier sur Facebook\n";
$full = 'data:image/jpeg;base64,' . base64_encode(str_repeat("\xFF\xD8visuel-entier", 40));
$frise = static fn (string $id, string $date, string $time, string $status) => ['id' => $id, 'date' => $date, 'time' => $time, 'type' => 'Gamme saisonnière',
    'title' => 'Frise ' . $id, 'shops' => ['4'], 'ch' => ['4' => ['fb' => true, 'ig' => true]], 'fb' => true, 'ig' => true, 'status' => $status, 'text' => 'Automne à {ville}',
    'img' => $full, 'media' => [['src' => $full, 'kind' => 'img']], 'frise' => ['tiles' => [$tranche(11), $tranche(12), $tranche(13)]],
    'montage' => ['kind' => 'frise', 'm' => ['title' => 'Automne'], 'photos' => []]];
$appels = [];
socStateSave(['changes' => ['posts' => ['upsert' => [$frise('p5', date('Y-m-d'), date('H:i'), 'Publié')]]]]);
$p5 = socItem('posts', 'p5');
$tuiles = array_map(static fn ($u) => socPublicUrl($u), $p5['frise']['tiles']);
$ig = $appelsVers('#^17841/media$#');
$chemins = array_column($appels, 1);
check('frise : 3 conteneurs préparés avant toute publication', count($ig) === 3
    && max(array_keys($chemins, '17841/media', true)) < min(array_keys($chemins, '17841/media_publish', true)));
check('frise : publiée de droite à gauche (tuile 3, 2, 1)', array_column(array_column($ig, 2), 'image_url') === array_reverse($tuiles));
check('frise : 3 publications, ni carrousel ni CAROUSEL', count($appelsVers('#^17841/media_publish$#')) === 3 && !array_filter($ig, static fn ($a) => isset($a[2]['is_carousel_item']) || isset($a[2]['media_type'])));
check('frise : les 3 ids Instagram notés dans le post', count($p5['frise']['ig']['4'] ?? []) === 3 && $p5['status'] === 'Publié');
check('frise : Facebook reçoit le visuel entier en une photo', count($appelsVers('#^111/photos$#')) === 1 && $appelsVers('#^111/photos$#')[0][2]['url'] === socPublicUrl($p5['media'][0]['src']));

echo "Frise : verrou d'une demi-heure, relance sans doublon\n";
$j5 = date('Y-m-d', strtotime('+5 days'));
socStateSave(['changes' => ['posts' => ['upsert' => [$frise('p7', $j5, '10:00', 'Programmé')]]]]);
check('frise programmée', socItem('posts', 'p7')['status'] === 'Programmé');
$p8 = ['id' => 'p8', 'date' => $j5, 'time' => '10:20', 'title' => 'Trop près', 'shops' => ['4'], 'ch' => ['4' => ['fb' => true, 'ig' => true]], 'fb' => true, 'ig' => true, 'status' => 'Programmé', 'text' => 'x', 'img' => $img];
$r = socStateSave(['changes' => ['posts' => ['upsert' => [$p8]]]]);
$p8b = socItem('posts', 'p8');
check('post Instagram à 20 min d’une frise : refusé, gardé en brouillon avec le motif', $p8b['status'] === 'Brouillon' && str_contains((string) $p8b['error'], '30 minutes')
    && str_contains($r['errors'][0]['error'] ?? '', 'Frise p7') && (int) Db::row("SELECT COUNT(*) n FROM mar_sa_publication WHERE content_id = 'p8'")['n'] === 0);
$p8['time'] = '10:40';
socStateSave(['changes' => ['posts' => ['upsert' => [$p8]]]]);
check('à 40 min : accepté et en file', socItem('posts', 'p8')['status'] === 'Programmé' && (int) Db::row("SELECT COUNT(*) n FROM mar_sa_publication WHERE content_id = 'p8'")['n'] === 2);
$p9 = ['id' => 'p9', 'date' => $j5, 'time' => '10:10', 'title' => 'Facebook seul', 'shops' => ['4'], 'ch' => ['4' => ['fb' => true, 'ig' => false]], 'fb' => true, 'ig' => false, 'status' => 'Programmé', 'text' => 'x'];
socStateSave(['changes' => ['posts' => ['upsert' => [$p9]]]]);
check('Facebook seul pendant la frise : accepté', socItem('posts', 'p9')['status'] === 'Programmé');
$appels = []; $igPanne = 2; $igPub = 0;
Db::exec("UPDATE mar_sa_publication SET prevue_le = NOW() - INTERVAL 1 MINUTE WHERE content_id = 'p7'");
socRunQueue('p7');
$p7 = socItem('posts', 'p7');
check('frise interrompue à la 2e tuile : 1 tuile en ligne, notée, échec Instagram', count($p7['frise']['ig']['4'] ?? []) === 1 && ($p7['partial']['ko'][0]['channel'] ?? '') === 'Instagram');
$appels = []; $igPanne = 0;
$p7 = socRetry('p7');
check('relance : seules les 2 tuiles manquantes repartent', count($appelsVers('#^17841/media$#')) === 2 && count($p7['frise']['ig']['4'] ?? []) === 3 && empty($p7['partial']),
    json_encode($p7['frise']['ig'] ?? null));
check('relance : dans l’ordre (tuile 2 puis 1)', array_column(array_column($appelsVers('#^17841/media$#'), 2), 'image_url') === [socPublicUrl($p7['frise']['tiles'][1]), socPublicUrl($p7['frise']['tiles'][0])]);
$p7['text'] = 'Automne à {ville} !';
socStateSave(['changes' => ['posts' => ['upsert' => [array_diff_key($p7, ['frise' => 1]) + ['frise' => ['tiles' => $p7['frise']['tiles']]]]]]]);
check('l’écran ne peut pas effacer les ids des tuiles publiées', count(socItem('posts', 'p7')['frise']['ig']['4'] ?? []) === 3);

$p10 = ['id' => 'p10', 'date' => $j5, 'time' => '12:00', 'title' => 'Midi', 'shops' => ['4'], 'ch' => ['4' => ['fb' => false, 'ig' => true]], 'fb' => false, 'ig' => true, 'status' => 'Programmé', 'text' => 'x', 'img' => $img];
$f11 = $frise('p11', $j5, '14:00', 'Programmé');
socStateSave(['changes' => ['posts' => ['upsert' => [$p10, $f11]]]]);
// La grille échange les créneaux de la frise et du post de midi : un seul envoi, deux objets.
$r = socStateSave(['changes' => ['posts' => ['upsert' => [array_merge($p10, ['time' => '14:00']), array_merge($f11, ['time' => '12:00'])]]]]);
check('grille : échange de créneaux frise ↔ post, accepté (verrou évalué sur le nouvel état)', !$r['errors'] && socItem('posts', 'p10')['time'] === '14:00'
    && socItem('posts', 'p11')['time'] === '12:00' && socItem('posts', 'p11')['status'] === 'Programmé', json_encode($r['errors']));

echo "Grille Instagram\n";
$sync = socIgMediaSync();
check('grille relue chez Instagram (Halle seulement : Wavre n’a pas de compte)', ($sync['4'] ?? null) === 2 && !isset($sync['5']), json_encode($sync));
$g = socIgGrille('4');
check('grille : du plus récent au plus ancien, vignette pour la vidéo', array_column($g['media'], 'id') === ['m2', 'm1'] && $g['media'][1]['src'] === 'https://cdn.ig/m1.jpg' && $g['lu_le'] !== null);
[$code, $b] = (static function () { $_GET['shop'] = '4'; try { return socRoute('GET', '/instagram/grille'); } finally { unset($_GET['shop']); } })();
check('GET /instagram/grille?shop=4', $code === 200 && count($b['media']) === 2 && $b['instagram'] === true);
$GLOBALS['SOC_BODY'] = ['shop' => '4'];
[$code, $b] = socRoute('POST', '/instagram/grille');
unset($GLOBALS['SOC_BODY']);
check('POST /instagram/grille : relecture immédiate', $code === 200 && $b['synchro'] === 2);

echo "Campagnes, publicités\n";
// Les opérations = campagnes commerciales du Marketing du BO, lues par son API (simulée ici).
$boAppels = [];
$GLOBALS['BO_CAMPAGNES'] = [['id' => 1, 'name' => 'Automne', 'scope' => 'BOUTIQUES', 'status_code' => 'planned', 'status_label' => 'Planifiée', 'starts_on' => $debutCamp,
    'ends_on' => date('Y-m-d', strtotime('+20 days')), 'budget_amount' => 400.0, 'spent_amount' => 0.0, 'type_code' => 'saison', 'type_label' => 'Saisonnalité', 'image_url' => './uploads/a.png'],
    ['id' => 2, 'name' => 'Présence réseau', 'scope' => 'RESEAU', 'status_code' => 'draft', 'status_label' => 'Brouillon', 'starts_on' => null, 'ends_on' => null, 'budget_amount' => 0.0]];
BoMarketing::$transport = static function (string $url) use (&$boAppels): array {
    $boAppels[] = $url;
    if (!empty($GLOBALS['BO_PANNE'])) { return [503, '']; }
    $p = preg_replace('#^.*/api/v1/marketing/#', '', $url);
    if ($p === 'campaigns') { return [200, json_encode($GLOBALS['BO_CAMPAGNES'])]; }
    if ($p === 'shops') { return [200, json_encode([['id' => 10, 'code' => 'erp-4', 'name' => 'Atelier by - Halle'], ['id' => 11, 'code' => 'erp-5', 'name' => 'Atelier Wavre'], ['id' => 12, 'code' => 'manuel']])]; }
    if ($p === 'campaigns/1') {
        return [200, json_encode($GLOBALS['BO_CAMPAGNES'][0] + ['shops' => [['shop_id' => 10, 'local_budget_amount' => 200.0], ['shop_id' => 11, 'local_budget_amount' => 200.0], ['shop_id' => 12]],
            'levers' => [['label' => 'CA additionnel', 'target_value' => 1000, 'target_unit' => 'EUR']], 'channels' => [['label' => 'Meta Ads']],
            'offer' => ['title' => 'Offre automne', 'mechanic_text' => '-20 % sur la gamme', 'items' => [['label' => 'Brioche croustillante']]],
            // Le message pour le community manager des magasins (Marketing, migration 065).
            'cm_say' => '  Précommandez avant le 20/12 : −5 €. Dégustation en boutique le week-end à 11 h.  ', 'cm_avoid' => 'Pas de date de retrait promise ; pas « fait maison ».',
            // Les promotions de TF Buddy reliées à la campagne (Marketing, migration 066) : nom et résumé copiés au lien.
            'erp_promotions' => [['family' => 'scheduledDiscount', 'erpId' => 85, 'name' => 'Pré Commande Galette des Rois',
                'summary' => '−5 €, automatique en caisse, tous les jours 6 h–18 h, du 01/11/2026 au 20/12/2026, tout le réseau'],
                ['family' => 'quantity', 'erpId' => 114, 'name' => ''], 'pirate']])];
    }
    if ($p === 'campaigns/2') { return [200, json_encode($GLOBALS['BO_CAMPAGNES'][1] + ['shops' => [], 'levers' => [], 'offer' => null])]; }
    return [404, '{}'];
};
$ops = array_column(socOperations(true), null, 'id');
$o1 = $ops['bo-1'] ?? [];
check('opérations = campagnes du Marketing du BO, lues par son API', count($ops) === 2 && ($o1['name'] ?? '') === 'Automne' && $o1['status'] === 'en cours' && $o1['boStatus'] === 'Planifiée'
    && (bool) array_filter($boAppels, static fn ($u) => str_ends_with($u, '/api/v1/marketing/campaigns/1')), json_encode($o1));
check('boutiques du Marketing (erp-N) → boutiques du module, budget par boutique, produits de l’offre, objectif', $o1['shops'] === ['4', '5'] && $o1['split'] === ['4' => 200.0, '5' => 200.0]
    && $o1['products'] === ['Brioche croustillante'] && $o1['goal'] === ['metric' => 'CA additionnel', 'value' => 1000.0, 'unit' => 'EUR'] && $o1['budget'] == 400
    && str_ends_with((string) $o1['image'], '/consulant_bo/assistant/uploads/a.png') && str_ends_with((string) $o1['lien'], '/marketing/?campagne=1'), json_encode($o1));
check('campagne réseau sans boutique choisie : tout le réseau ; sans date : à venir', count($ops['bo-2']['shops']) === count(socShops()) && $ops['bo-2']['status'] === 'à venir');
$r = socStateSave(['changes' => ['campaigns' => ['upsert' => [['id' => 'c9', 'name' => 'Locale']]]]]);
check('une opération ne se crée pas ici : refus, rien en base', str_contains((string) ($r['errors'][0]['error'] ?? ''), 'Marketing du BO') && Db::row("SELECT COUNT(*) n FROM mar_sa_campagne")['n'] == 0);
[$code, $b] = socRoute('GET', '/operations');
check('GET /operations', $code === 200 && count($b['operations']) === 2 && $b['erreur'] === null);
$GLOBALS['BO_PANNE'] = true;
$panne = socOperations(true);
check('API Marketing injoignable : aucune opération, motif clair', $panne === [] && str_contains((string) socOperationsErreur(), 'HTTP 503'));
unset($GLOBALS['BO_PANNE']); socOperations(true);
$spec = ['name' => 'Automne trafic', 'objective' => 'OUTCOME_TRAFFIC', 'status' => 'ACTIVE', 'special' => [], 'bid' => 'LOWEST_COST_WITHOUT_CAP', 'bidAmount' => 0.6, 'spendCap' => 300,
    'budgetLevel' => 'adset', 'budgetType' => 'daily', 'amount' => 10, 'account' => 'boutique', 'shops' => ['4', '5'], 'radius' => ['4' => 8, '5' => 10],
    'goal' => 'LINK_CLICKS', 'dest' => 'WEBSITE', 'start' => date('Y-m-d'), 'end' => date('Y-m-d', strtotime('+20 days')), 'ageMin' => 18, 'ageMax' => 65, 'gender' => 'all',
    'interests' => ['Boulangerie'], 'platforms' => ['facebook', 'instagram'], 'advantage' => false, 'dsaB' => "L'Atelier By SRL", 'dsaP' => "L'Atelier By SRL",
    'crea' => 'existing', 'post' => 'p1', 'cta' => 'LEARN_MORE', 'link' => 'https://www.latelierby.be', 'adName' => 'Automne', 'adStatus' => 'ACTIVE', 'pixel' => false, 'urlTags' => 'utm_source=meta'];
$appels = [];
socStateSave(['changes' => ['ads' => ['upsert' => [['id' => 'a1', 'name' => 'Automne trafic', 'campaign' => 'bo-1', 'objective' => 'Trafic', 'shops' => ['4', '5'],
    'scope' => 'boutique', 'budgetType' => 'quotidien', 'budget' => 20, 'cap' => 300, 'spent' => 0, 'start' => $spec['start'], 'end' => $spec['end'], 'status' => 'En revue', 'radius' => 9, 'post' => 'p1', 'spec' => $spec]]]]]);
$a1 = socItem('ads', 'a1');
check('pub créée chez Meta → En revue', $a1['status'] === 'En revue', (string) ($a1['reason'] ?? ''));
check('un jeu par compte boutique (2 campagnes)', count($appelsVers('#^act_\d+/campaigns$#')) === 2);
check('Halle bilingue : 2 ad sets (NL, FR) avec locales', count(array_filter($appelsVers('#^act_1001/adsets$#'), static fn ($a) => str_contains($a[2]['targeting'], '"locales"'))) === 2);
check('ABO : stratégie d’enchère sur chaque ad set, pas sur la campagne (Meta la refuse sans budget de campagne)',
    !array_filter($appelsVers('#^act_\d+/campaigns$#'), static fn ($a) => isset($a[2]['bid_strategy']))
    && count(array_filter($appelsVers('#^act_\d+/adsets$#'), static fn ($a) => ($a[2]['bid_strategy'] ?? '') === 'LOWEST_COST_WITHOUT_CAP')) === count($appelsVers('#^act_\d+/adsets$#')));
check('coût le plus bas : pas de bid_amount', !array_filter($appelsVers('#^act_\d+/adsets$#'), static fn ($a) => isset($a[2]['bid_amount'])));
check('montants en centimes (10 € → 1000 par jour)', str_contains(json_encode($appelsVers('#^act_1002/adsets$#')[0][2] ?? []), '"daily_budget":1000'));
check('rayon en km sur la position de la boutique', str_contains($appelsVers('#^act_1002/adsets$#')[0][2]['targeting'] ?? '', '"radius":10'));
check('post sponsorisé : object_story_id du post publié', preg_match('/^111_\d+$/', (string) ($appelsVers('#^act_1001/adcreatives$#')[0][2]['object_story_id'] ?? '')) === 1);
check('intérêt résolu par Targeting Search', str_contains($appelsVers('#^act_1002/adsets$#')[0][2]['targeting'] ?? '', '6003107902'));
check('objets Meta notés', (int) Db::row("SELECT COUNT(*) n FROM mar_sa_meta_objet WHERE kind = 'ad' AND local_id = 'a1' AND ad_id IS NOT NULL")['n'] === 3);
$appels = [];
$a1['status'] = 'En pause';
socStateSave(['changes' => ['ads' => ['upsert' => [$a1]]]]);
check('pause → status=PAUSED sur chaque pub', count(array_filter($appels, static fn ($a) => ($a[2]['status'] ?? '') === 'PAUSED')) === 3);
$a1 = socItem('ads', 'a1'); $appels = [];
socStateSave(['changes' => ['ads' => ['upsert' => [array_merge($a1, ['budget' => 55])]]]]);
check('budget périmé envoyé avec la pub : rien ne change chez Meta', !array_filter($appels, static fn ($a) => isset($a[2]['daily_budget'])) && socItem('ads', 'a1')['budget'] == 20);
$appels = [];
socStateSave(['changes' => ['ads' => ['upsert' => [array_merge(socItem('ads', 'a1'), ['budgetDemande' => 30])]]]]);
$budgets = array_map(static fn ($a) => $a[2]['daily_budget'], array_values(array_filter($appels, static fn ($a) => isset($a[2]['daily_budget']))));
sort($budgets);
check('budget demandé : réparti par campagne (une par boutique) puis par ad set (Halle bilingue : 2)', $budgets === [750, 750, 1500] && socItem('ads', 'a1')['budget'] == 30
    && !isset(socItem('ads', 'a1')['budgetDemande']) && (socItem('ads', 'a1')['spec']['amount'] ?? null) == 15, json_encode($budgets));
$camps1 = array_values(array_unique(array_column(Db::rows("SELECT campaign_id FROM mar_sa_meta_objet WHERE kind = 'ad' AND local_id = 'a1' AND ad_id IS NOT NULL"), 'campaign_id')));
$appels = [];
socStateSave(['changes' => ['ads' => ['upsert' => [array_merge(socItem('ads', 'a1'), ['status' => 'Active'])]]]]);
check('reprise : pubs, ad sets et campagnes remis en ACTIVE chez Meta', count(array_filter($appels, static fn ($a) => in_array($a[1], $camps1, true) && ($a[2]['status'] ?? '') === 'ACTIVE')) === count($camps1)
    && count($camps1) === 2, json_encode(array_map(static fn ($a) => [$a[1], $a[2]['status'] ?? null], $appels)));
$appels = [];
socStateSave(['changes' => ['ads' => ['upsert' => [array_merge(socItem('ads', 'a1'), ['status' => 'En pause'])]]]]);
socAdsSync();
check('synchro : statut Meta ACTIVE, dépense relue ; clics et impressions cumulés (colonne « Clics »)', socItem('ads', 'a1')['status'] === 'Active' && (float) socItem('ads', 'a1')['spent'] === 121.5
    && socItem('ads', 'a1')['clicks'] === 180 && socItem('ads', 'a1')['impressions'] === 9000, json_encode(array_intersect_key(socItem('ads', 'a1'), array_flip(['spent', 'clicks', 'impressions']))));
$a1c = socItem('ads', 'a1'); socStateSave(['changes' => ['ads' => ['upsert' => [array_merge($a1c, ['clicks' => 999999, 'impressions' => 1])]]]]);
check('clics et impressions : gardés par le serveur (l’écran ne les écrase pas)', socItem('ads', 'a1')['clicks'] === 180 && socItem('ads', 'a1')['impressions'] === 9000);
check('dépense en colonne', Db::row("SELECT depense FROM mar_sa_publicite WHERE id = 'a1'")['depense'] === '121.50');
socStateSave(['changes' => ['ads' => ['upsert' => [['id' => 'a2', 'name' => 'Sans spec', 'shops' => ['5'], 'status' => 'En revue']]]]]);
check('pub sans description d’assistant : refusée avec motif', socItem('ads', 'a2')['status'] === 'Refusée');
// Centre d'intérêt abandonné par Meta : retiré du ciblage, ad set renvoyé, écarté des recherches suivantes.
$pubTest = static fn (string $id, array $interets) => ['id' => $id, 'name' => 'Test ' . $id, 'shops' => ['5'], 'scope' => 'boutique', 'budgetType' => 'quotidien', 'budget' => 10, 'cap' => 0,
    'spent' => 0, 'start' => $spec['start'], 'end' => $spec['end'], 'status' => 'En revue', 'radius' => 8, 'post' => 'p1', 'spec' => array_merge($spec, ['shops' => ['5'], 'interests' => $interets])];
$appels = [];
socStateSave(['changes' => ['ads' => ['upsert' => [$pubTest('a9', ['Boulangerie', 'Pâtisserie'])]]]]);
$a9 = socItem('ads', 'a9'); $as9 = $appelsVers('#^act_\d+/adsets$#');
check('intérêt abandonné : retiré, ad set renvoyé, pub créée et notée', $a9['status'] !== 'Refusée' && count($as9) === 2 && str_contains($as9[0][2]['targeting'], '6003999001')
    && !str_contains($as9[1][2]['targeting'], '6003999001') && str_contains($as9[1][2]['targeting'], '6003107902') && str_contains((string) ($a9['note'] ?? ''), '« Pâtisserie »'),
    json_encode([$a9['status'], $a9['reason'] ?? null, $a9['note'] ?? null, count($as9)]));
check('intérêt abandonné : écarté des recherches suivantes', (socInteretsAbandonnes()['6003999001'] ?? '') === 'Pâtisserie' && (socInterets(['Pâtisserie'])[0]['id'] ?? '') === '6003999002');
// Aucun ad set créé : la campagne vide ne reste pas chez Meta.
$appels = []; $GLOBALS['SUPPRIMES'] = [];
socStateSave(['changes' => ['ads' => ['upsert' => [$pubTest('a10', ['Refus'])]]]]);
$camp10 = (string) (Db::row("SELECT campaign_id FROM mar_sa_meta_objet WHERE kind = 'ad' AND local_id = 'a10'")['campaign_id'] ?? '');
check('aucun ad set : pub refusée, campagne vide supprimée chez Meta', socItem('ads', 'a10')['status'] === 'Refusée' && $camp10 !== ''
    && in_array($camp10, array_column($GLOBALS['SUPPRIMES'], 0), true), json_encode([$camp10, $GLOBALS['SUPPRIMES']]));
socStateSave(['changes' => ['ads' => ['delete' => ['a9', 'a10']]]]);
socSettingPut('meta_interets_abandonnes', null); socSettingPut('meta_cache_interets', null);

// Langue de la pub (`lang` de l'assistant) : celle de la boutique par défaut, ou une langue choisie, ciblée par targeting.locales.
$pubLangue = static fn (string $id, array $shops, ?string $lang) => ['id' => $id, 'name' => 'Langue ' . $id, 'shops' => $shops, 'scope' => 'boutique', 'budgetType' => 'quotidien',
    'budget' => 10, 'cap' => 0, 'spent' => 0, 'start' => $spec['start'], 'end' => $spec['end'], 'status' => 'En revue', 'radius' => 8, 'post' => 'p1',
    'spec' => array_merge($spec, ['shops' => $shops, 'interests' => []], $lang === null ? [] : ['lang' => $lang])];
$adsetsDe = static fn (string $act) => array_map(static fn ($a) => ['nom' => (string) ($a[2]['name'] ?? ''), 'locales' => json_decode((string) ($a[2]['targeting'] ?? '{}'), true)['locales'] ?? null],
    $appelsVers('#^' . $act . '/adsets$#'));
$appels = [];
socStateSave(['changes' => ['ads' => ['upsert' => [$pubLangue('a20', ['5'], null)]]]]);
$as = $adsetsDe('act_1002');
check('langue selon la boutique (Wavre, français seul) : un ad set montré à tous, sans locales', count($as) === 1 && $as[0]['locales'] === null && socItem('ads', 'a20')['status'] !== 'Refusée', json_encode($as));
$appels = [];
socStateSave(['changes' => ['ads' => ['upsert' => [$pubLangue('a21', ['5'], 'nl')]]]]);
$as = $adsetsDe('act_1002');
check('langue choisie « néerlandais » (Wavre) : un ad set ciblé NL (locales Dutch), nommé · NL', count($as) === 1 && $as[0]['locales'] === [14] && str_ends_with($as[0]['nom'], ' · NL')
    && socItem('ads', 'a21')['status'] !== 'Refusée', json_encode([$as, socItem('ads', 'a21')['reason'] ?? null]));
$appels = [];
socStateSave(['changes' => ['ads' => ['upsert' => [$pubLangue('a22', ['4'], 'fr')]]]]);
$as = $adsetsDe('act_1001');
check('langue choisie « français » (Halle bilingue) : un seul ad set, ciblé FR (locales French)', count($as) === 1 && $as[0]['locales'] === [9] && str_ends_with($as[0]['nom'], ' · FR'), json_encode($as));
$appels = [];
socStateSave(['changes' => ['ads' => ['upsert' => [$pubLangue('a23', ['5'], 'both')]]]]);
$as = $adsetsDe('act_1002');
check('langue choisie « les deux » (Wavre, français seul) : deux ad sets, FR puis NL, chacun ciblé', count($as) === 2 && $as[0]['locales'] === [9] && $as[1]['locales'] === [14]
    && count($appelsVers('#^act_1002/ads$#')) === 2, json_encode($as));
$appels = [];
socStateSave(['changes' => ['ads' => ['upsert' => [$pubLangue('a24', ['5'], 'de')]]]]);
$as = $adsetsDe('act_1002');
check('langue inconnue : traitée comme « selon la boutique »', count($as) === 1 && $as[0]['locales'] === null, json_encode($as));
socStateSave(['changes' => ['ads' => ['delete' => ['a20', 'a21', 'a22', 'a23', 'a24']]]]);

echo "Dark posts : réservés à la publicité\n";
$video = 'data:video/mp4;base64,' . base64_encode(str_repeat("\x00\x00\x00\x18ftypmp42", 30));
$d1 = ['id' => 'd1', 'date' => date('Y-m-d'), 'time' => '09:00', 'title' => 'Panorama automne', 'shops' => ['4'], 'ch' => ['4' => ['fb' => true, 'ig' => true]], 'fb' => true, 'ig' => true,
    'status' => 'Programmé', 'dark' => true, 'text' => 'La gamme automne à {ville}', 'img' => $tranche(31),
    'media' => [['src' => $tranche(31), 'kind' => 'img'], ['src' => $tranche(32), 'kind' => 'img'], ['src' => $tranche(33), 'kind' => 'img']],
    'montage' => ['kind' => 'pano', 'm' => ['n' => 3], 'photos' => []]];
$d2 = ['id' => 'd2', 'date' => date('Y-m-d'), 'time' => '09:00', 'title' => 'Film brioche', 'shops' => ['4'], 'fb' => true, 'ig' => true, 'status' => 'Brouillon', 'dark' => true,
    'text' => 'x', 'media' => [['src' => $video, 'kind' => 'video', 'name' => 'brioche.mp4']]];
socStateSave(['changes' => ['posts' => ['upsert' => [$d1, $d2]]]]);
check('dark post : jamais publié (statut « Dark post », rien en file)', socItem('posts', 'd1')['status'] === 'Dark post' && socItem('posts', 'd2')['status'] === 'Dark post'
    && (int) Db::row("SELECT COUNT(*) n FROM mar_sa_publication WHERE content_id IN ('d1','d2')")['n'] === 0);
check('dark post : absent de la grille Instagram (non programmé)', !in_array('d1', array_column(socItems('posts'), 'id'), true) || socItem('posts', 'd1')['status'] !== 'Programmé');
$appels = [];
$spec3 = array_merge($spec, ['name' => 'Automne dark', 'shops' => ['4'], 'crea' => 'new', 'post' => 'd1', 'message' => 'Le panorama de {ville}', 'messageNl' => 'Het panorama van {ville}',
    'headline' => 'Gamme automne', 'headlineNl' => 'Herfstgamma', 'variants' => [['post' => 'd2', 'message' => 'Le film de la brioche', 'headline' => '']], 'adName' => 'Automne dark']);
socStateSave(['changes' => ['ads' => ['upsert' => [['id' => 'a3', 'name' => 'Automne dark', 'campaign' => null, 'objective' => 'Trafic', 'shops' => ['4'], 'scope' => 'boutique',
    'budgetType' => 'quotidien', 'budget' => 10, 'cap' => 200, 'spent' => 0, 'start' => $spec['start'], 'end' => $spec['end'], 'status' => 'En revue', 'radius' => 8, 'post' => 'd1', 'spec' => $spec3]]]]]);
$a3 = socItem('ads', 'a3');
$cr = array_column($appelsVers('#^act_1001/adcreatives$#'), 2);
$specs = array_map(static fn ($c) => json_decode((string) ($c['object_story_spec'] ?? '{}'), true), $cr);
$carr = array_values(array_filter($specs, static fn ($x) => isset($x['link_data']['child_attachments'])));
$vids = array_values(array_filter($specs, static fn ($x) => isset($x['video_data'])));
check('dark post : Halle bilingue × 2 variantes = 4 créas et 4 pubs', count($cr) === 4 && count($appelsVers('#^act_1001/ads$#')) === 4 && $a3['status'] === 'En revue', (string) ($a3['reason'] ?? ''));
check('variante A (panorama) : carrousel de 3 cartes, ordre verrouillé, sans carte de fin', count($carr) === 2 && count($carr[0]['link_data']['child_attachments']) === 3
    && $carr[0]['link_data']['multi_share_optimized'] === false && $carr[0]['link_data']['multi_share_end_card'] === false);
check('variante A : texte par langue, variables résolues', in_array('Het panorama van Halle', array_column(array_column($carr, 'link_data'), 'message'), true)
    && in_array('Le panorama de Halle', array_column(array_column($carr, 'link_data'), 'message'), true));
check('variante B (vidéo) : video_data, vignette de Meta, titre repris de la variante A', count($vids) === 2 && str_starts_with((string) $vids[0]['video_data']['video_id'], 'v')
    && ($vids[0]['video_data']['image_url'] ?? '') === 'https://cdn.fb/vignette.jpg' && in_array($vids[0]['video_data']['title'], ['Gamme automne', 'Herfstgamma'], true));
check('vidéo envoyée une fois au compte (advideos), images une fois chacune (adimages)', count($appelsVers('#^act_1001/advideos$#')) === 1 && count($appelsVers('#^act_1001/adimages$#')) === 3);
check('identité Instagram de la boutique sur chaque créa', count(array_filter($specs, static fn ($x) => ($x['instagram_user_id'] ?? '') === '17841')) === 4);
$objs = Db::rows("SELECT * FROM mar_sa_meta_objet WHERE kind = 'ad' AND local_id = 'a3' AND ad_id IS NOT NULL ORDER BY id");
check('dark posts relus : id Facebook, id Instagram, liens', count($objs) === 4 && !array_filter($objs, static fn ($o) => !$o['story_id'] || !$o['ig_media_id'] || !str_starts_with((string) $o['lien'], 'https://www.facebook.com/111_') || !str_starts_with((string) $o['lien_ig'], 'https://www.instagram.com/p/')));
$appels = [];
socStateSave(['changes' => ['ads' => ['upsert' => [['id' => 'a12', 'name' => 'Itinéraire', 'shops' => ['5'], 'scope' => 'boutique', 'budgetType' => 'quotidien', 'budget' => 10, 'cap' => 0, 'spent' => 0,
    'start' => $spec['start'], 'end' => $spec['end'], 'status' => 'En revue', 'radius' => 8, 'post' => 'd1', 'spec' => array_merge($spec3, ['shops' => ['5'], 'variants' => [], 'cta' => 'GET_DIRECTIONS'])]]]]]);
$cta12 = json_decode((string) ($appelsVers('#^act_\d+/adcreatives$#')[0][2]['object_story_spec'] ?? '{}'), true);
$lien12 = (string) ($cta12['link_data']['child_attachments'][0]['call_to_action']['value']['link'] ?? $cta12['link_data']['call_to_action']['value']['link'] ?? '');
try { Meta::call('POST', 'act_1002/adcreatives', ['name' => 'Créa · App en dev']); $devMsg = ''; } catch (MetaError $e) { $devMsg = $e->getMessage(); }
check('app Meta en développement : le refus dit quoi faire (mode Live)', str_contains($devMsg, 'en cours de développement') && str_contains($devMsg, 'mode Live'), $devMsg);
check('domaine de conversion : celui du lien (webshop.atelierby.be → atelierby.be)', socDomaineConversion('https://webshop.atelierby.be/?shop=4') === 'atelierby.be' && socDomaineConversion('https://www.latelierby.be') === 'latelierby.be' && socDomaineConversion('') === '');
check('bouton « Itinéraire » : position de la boutique (fbgeo://), pas une adresse web', str_starts_with($lien12, 'fbgeo://') && socItem('ads', 'a12')['status'] !== 'Refusée', $lien12);
socStateSave(['changes' => ['ads' => ['delete' => ['a12']]]]);
check('variante, langue et post du module notés', array_map(static fn ($o) => [(int) $o['variante'], $o['langue'], $o['post_id'], (int) $o['dark']], $objs)
    === [[0, 'nl', 'd1', 1], [1, 'nl', 'd2', 1], [0, 'fr', 'd1', 1], [1, 'fr', 'd2', 1]]);
$appels = [];
$spec4 = array_merge($spec, ['name' => 'Relance', 'shops' => ['4'], 'crea' => 'existing', 'post' => 'd1', 'adName' => 'Relance']);
socStateSave(['changes' => ['ads' => ['upsert' => [['id' => 'a4', 'name' => 'Relance', 'shops' => ['4'], 'scope' => 'boutique', 'budgetType' => 'quotidien', 'budget' => 5, 'cap' => 50, 'spent' => 0,
    'start' => $spec['start'], 'end' => $spec['end'], 'status' => 'En revue', 'radius' => 8, 'post' => 'd1', 'spec' => $spec4]]]]]);
$stories = array_column(array_column($appelsVers('#^act_1001/adcreatives$#'), 2), 'object_story_id');
$attendu = [Db::row("SELECT story_id FROM mar_sa_meta_objet WHERE local_id = 'a3' AND post_id = 'd1' AND langue = 'nl'")['story_id'], Db::row("SELECT story_id FROM mar_sa_meta_objet WHERE local_id = 'a3' AND post_id = 'd1' AND langue = 'fr'")['story_id']];
check('réutilisation : le même dark post (par langue) sponsorisé à nouveau', $stories === $attendu, json_encode($stories));
socAdsSync();
$st3 = socItem('ads', 'a3')['stats'] ?? [];
check('résultats par variante (A, B) : dépense, impressions, clics, CTR', array_column($st3, 'variant') === ['A', 'B'] && $st3[0]['impressions'] === 6000 && abs((float) $st3[0]['ctr'] - 0.02) < 0.0001, json_encode($st3));

echo "Dark posts : commentaires\n";
$sync = socDarkCommentsSync('a3');
$com = socDarkComments('a3', null);
check('commentaires relus sur les dark posts Facebook et Instagram', $sync['lus'] === 8 && count($com) === 8 && count(array_filter($com, static fn ($c) => $c['channel'] === 'Instagram')) === 4, json_encode($sync));
check('commentaires aussi retrouvés par post du module', count(socDarkComments(null, 'd2')) === 4);
$appels = [];
$cid = $com[0]['id'];
$GLOBALS['SOC_BODY'] = ['masquer' => true];
[$code, $b] = socRoute('POST', '/darkposts/commentaires/' . $cid . '/masquer');
unset($GLOBALS['SOC_BODY']);
$hide = $appels[count($appels) - 1] ?? [];
check('masquer un commentaire : appel Meta et état en base', $code === 200 && $hide[1] === $cid && (($hide[2]['is_hidden'] ?? $hide[2]['hide'] ?? '') === 'true')
    && (int) Db::row('SELECT masque FROM mar_sa_commentaire WHERE id = ?', [$cid])['masque'] === 1);
[$code, $b] = (static function () { $_GET['ad'] = 'a3'; try { return socRoute('GET', '/darkposts/commentaires'); } finally { unset($_GET['ad']); } })();
check('GET /darkposts/commentaires?ad=a3', $code === 200 && count($b['comments']) === 8);
$dp = array_values(array_filter(socStateGet()['darkPosts'], static fn ($x) => $x['ad'] === 'a3'));
check('état : dark posts de la pub avec liens et nombre de commentaires', count($dp) === 4 && $dp[0]['comments'] === 2 && $dp[0]['link'] !== '' && array_sum(array_column($dp, 'hidden')) === 1);

echo "Espace franchisé : accès et cloisonnement\n";
$fr = static function (string $m, string $path, array $body = [], array $get = []) {
    $GLOBALS['SOC_BODY'] = $body; $_GET = $get;
    try { return socRoute($m, $path); } catch (HttpError $e) { return [$e->status, ['error' => $e->getMessage()]]; }
    finally { unset($GLOBALS['SOC_BODY']); $_GET = []; }
};
unset($_COOKIE[SF_COOKIE]);
[$code, $b] = $fr('GET', '/franchise/admin');
check('modèles franchisé livrés (5, « Avec Trooper », « La gamme » et l’événement du community manager), règles par défaut : pas de validation du réseau (décision du 04/12/2026)', $code === 200 && count($b['templates']) === 8
    && count(array_filter($b['templates'], static fn ($t) => !empty($t['trooper']))) === 1 && count(array_filter($b['templates'], static fn ($t) => !empty($t['gamme']))) === 1
    && count(array_filter($b['templates'], static fn ($t) => !empty($t['evenementCm']) && !empty($t['validation']))) === 1
    && $b['rules']['quotaSemaine'] === 3 && $b['rules']['validation'] === 'jamais');
// La décision du 04/12/2026 (« pas de validation réseau si fait par Trooper ou par modèle »), appliquée UNE fois aux règles
// déjà enregistrées ; le franchiseur peut ensuite la rouvrir.
$regAvantDecision = sfRegles();
socSettingPut('franchise_regles', array_merge($regAvantDecision, ['validation' => 'modele']), false);
socSettingPut('franchise_validation_041226', null, false);
$apres = sfRegles()['validation'];
$stockee = socSetting('franchise_regles')['validation'] ?? '';
sfReglesPut(array_merge(sfRegles(), ['validation' => 'modele']));
check('règles enregistrées « selon le modèle » : passées une fois à « jamais », journalisé ; rouvertes ensuite par le franchiseur, gardées', $apres === 'jamais' && $stockee === 'jamais'
    && sfRegles()['validation'] === 'modele' && (int) Db::row("SELECT COUNT(*) n FROM mar_sa_activite WHERE detail LIKE '%décision du 04/12/2026%'")['n'] === 1, json_encode([$apres, $stockee, sfRegles()['validation']]));
[$code, $b] = $fr('GET', '/franchise/etat');
check('sans session (ni ERP, ni aperçu) : 401, renvoyé vers l’ERP', $code === 401 && str_contains((string) $b['error'], 'ERP'));
[$c1] = $fr('POST', '/franchise/connexion', ['code' => 'ATB-AAAAA-BBBBB']);
[$c2] = $fr('POST', '/franchise/connexion', ['phone' => '0499', 'password' => 'ok']);
[$c3] = $fr('POST', '/franchise/admin/acces', ['shop' => '4', 'label' => 'Nathan']);
[$c4] = $fr('GET', '/franchise/session');
check('pas de connexion propre à l’espace (ni code d’accès, ni compte atelierby) : aucune session ouverte, l’accès passe par l’ERP', $c1 === 401 && $c2 === 401 && $c4 === 401 && $c3 === 404
    && sfSession() === null && empty($_COOKIE[SF_COOKIE]), json_encode([$c1, $c2, $c3, $c4]));
// Le gérant connecté à l'ERP (config/hote.php → franchise_session).
$GLOBALS['SOCIAL_HOTE'] = ['franchise_session' => static fn (): ?array => ['shops' => ['4'], 'name' => 'Nathan (ERP)']];
[$code, $et] = $fr('GET', '/franchise/etat');
$ids = array_column($et['posts'] ?? [], 'id');
check('état : sa boutique, son catalogue (API, sans B2B ni inactif), les campagnes où elle figure', $code === 200 && $et['shop']['name'] === 'Halle'
    && array_column($et['catalogue'], 'id') === ['p1'] && $et['catalogue'][0]['nameNl'] === 'Krokante brioche' && in_array('bo-1', array_column($et['campaigns'], 'id'), true), json_encode($et['error'] ?? ''));
check('état : posts du réseau qui la concernent, jamais les dark posts ni ceux des autres boutiques', in_array('p1', $ids, true) && !in_array('d1', $ids, true) && !in_array('p2', $ids, true));
[$code] = $fr('GET', '/franchise/etat', [], ['shop' => '5']);
check('une autre boutique : 403', $code === 403);
socSettingPut('visuels_modeles', [['id' => 'vm1', 'nom' => 'Promo du mois', 'v' => ['style' => 'ruby', 'format' => 'portrait', 'fond' => 'noir']]], false);
socSettingPut('etiquettes_modeles', [['id' => 'e1', 'nom' => 'Badge abricot', 'forme' => 'pastille', 'police' => 'titre', 'couleur' => 'ruby', 'fond' => 'abricot']], false);
[$code, $et2] = $fr('GET', '/franchise/etat');
check('état : les modèles de visuel et d’étiquette du réseau, pour l’éditeur de visuel de la boutique', ($et2['visuelsModeles'][0]['nom'] ?? '') === 'Promo du mois'
    && ($et2['visuelsModeles'][0]['v']['style'] ?? '') === 'ruby' && ($et2['etiquettesModeles'][0]['nom'] ?? '') === 'Badge abricot', json_encode([$et2['visuelsModeles'] ?? null, $et2['etiquettesModeles'] ?? null]));
socSettingPut('visuels_modeles', null, false); socSettingPut('etiquettes_modeles', null, false);

echo "Espace franchisé : publier depuis un modèle\n";
$vis = 'data:image/png;base64,' . base64_encode(str_repeat("\x89PNGvisuel", 60));
$j3 = date('Y-m-d', strtotime('+3 days')); $j8 = date('Y-m-d', strtotime('+8 days'));
$promoOk = ['template' => 'fp-remise', 'product' => 'p1', 'discount' => 20, 'from' => $j3, 'to' => $j8, 'fb' => true, 'ig' => true, 'date' => $j3, 'time' => '10:00', 'visual' => $vis];
[$code, $b] = $fr('POST', '/franchise/posts', $promoOk);
$pf = socItem('posts', (string) ($b['post']['id'] ?? ''));
check('promotion -20 % : créée « à valider », texte du modèle rempli, rien en file', $code === 200 && $pf['status'] === 'À valider' && $pf['origin'] === 'franchise'
    && str_starts_with($pf['text'], '-20 % sur Brioche croustillante chez L’Atelier By {ville}, du ' . date('d/m', strtotime($j3)))
    && str_contains($pf['textNl'], 'Krokante brioche') && (int) Db::row('SELECT COUNT(*) n FROM mar_sa_publication WHERE content_id = ?', [$pf['id']])['n'] === 0, json_encode($b));
check('visuel écrit en fichier, promo notée', str_starts_with((string) $pf['img'], 'uploads/') && ($pf['promo']['label'] ?? '') === '-20 %' && ($pf['promo']['to'] ?? '') === $j8);
$refus = static function (array $patch, string $attendu) use ($fr, $promoOk) {
    [$code, $b] = $fr('POST', '/franchise/posts', array_merge($promoOk, $patch));
    return $code === 422 && str_contains((string) ($b['error'] ?? ''), $attendu);
};
check('remise hors bornes refusée', $refus(['discount' => 50], 'Remise entre 10 et 30 %'));
check('moins de 24 h à l’avance refusé', $refus(['date' => date('Y-m-d', strtotime('+1 hour')), 'time' => date('H:i', strtotime('+1 hour'))], 'à l’avance'));
check('heure hors plage refusée', $refus(['time' => '22:30'], 'entre 07:00 et 20:00'));
check('produit hors catalogue refusé', $refus(['product' => 'p2'], 'votre catalogue'));
check('promotion trop longue refusée', $refus(['to' => date('Y-m-d', strtotime('+30 days'))], 'au plus 14 jours'));
check('modèle inconnu refusé', $refus(['template' => 'fp-inexistant'], 'pas (ou plus) ouvert'));
[$code, $b] = $fr('POST', '/franchise/posts', ['template' => 'fp-evenement', 'free' => 'Dégustation samedi, infos sur www.exemple.be', 'fb' => true, 'date' => $j3, 'time' => '11:00', 'visual' => $vis, 'photo' => $vis]);
check('phrase libre : pas de lien', $code === 422 && str_contains($b['error'], 'Pas de lien'));
[$code, $b] = $fr('POST', '/franchise/posts', ['template' => 'fp-produit', 'product' => 'p1', 'fb' => true, 'ig' => false, 'date' => $j3, 'time' => '09:00', 'visual' => $vis]);
$pp = socItem('posts', (string) ($b['post']['id'] ?? ''));
check('produit du jour (sans validation) : programmé et en file, Facebook seul', $code === 200 && $pp['status'] === 'Programmé'
    && Db::rows('SELECT canal FROM mar_sa_publication WHERE content_id = ?', [$pp['id']]) === [['canal' => 'fb']] && sfQuotaUtilise('4', $j3) === 2, json_encode([$code, $b, Db::rows('SELECT canal FROM mar_sa_publication WHERE content_id = ?', [$pp['id'] ?? ''])]));
socStateSave(['changes' => ['posts' => ['upsert' => [array_merge(socItem('posts', $pf['id']), ['status' => 'Brouillon', 'refus' => 'Remise trop forte pour cette période'])]]]]);
[$code, $et] = $fr('GET', '/franchise/etat');
$vue = array_values(array_filter($et['posts'], static fn ($x) => $x['id'] === $pf['id']))[0] ?? [];
check('refusé par le franchiseur : vu « Refusé » avec le motif, hors quota', ($vue['status'] ?? '') === 'Refusé' && ($vue['refus'] ?? '') === 'Remise trop forte pour cette période' && $et['quota']['used'] <= 2);
$fr('POST', '/franchise/admin/regles', ['rules' => array_merge(sfRegles(), ['quotaSemaine' => 1, 'validation' => 'toujours'])]);
check('quota de la semaine atteint : refusé', $refus(['date' => $j3, 'time' => '15:00'], 'Quota atteint'));
$fr('POST', '/franchise/admin/regles', ['rules' => array_merge(sfRegles(), ['quotaSemaine' => 5])]);
[$code, $b] = $fr('POST', '/franchise/posts', ['template' => 'fp-produit', 'product' => 'p1', 'fb' => true, 'date' => $j3, 'time' => '16:00', 'visual' => $vis]);
check('règle « toujours valider » : même un modèle sans validation part « à valider »', $code === 200 && socItem('posts', $b['post']['id'])['status'] === 'À valider');
[$code] = $fr('POST', '/franchise/posts/' . $b['post']['id'] . '/annuler', ['shop' => '4']);
check('annuler son post non publié', $code === 200 && socItem('posts', $b['post']['id']) === null);
[$code] = $fr('POST', '/franchise/posts/p1/annuler', ['shop' => '4']);
check('annuler un post du réseau : impossible', $code === 404);

echo "Espace franchisé : le community manager de Troop dans « Créer un post »\n";
// Troop (consultant_BO, /trooper/api/boutique.php) simulé : on lit ce que le module lui envoie, on répond comme lui.
$regAvantCm = sfRegles();
sfReglesPut(array_merge($regAvantCm, ['actif' => true, 'validation' => 'jamais', 'quotaSemaine' => 3, 'delaiMinHeures' => 24, 'horizonJours' => 30, 'jours' => [0, 1, 2, 3, 4, 5, 6],
    'heureMin' => '07:00', 'heureMax' => '20:00', 'remiseMax' => 30, 'promoDureeMax' => 14]));
$cmAppels = []; $cmReponse = null;
$cmHumeur = ['n' => 4, 'nom' => 'pas-content', 'libelle' => 'pas content', 'ton' => 'Préoccupé', 'mesure' => true, 'fichier' => 'x.svg'];
$cmBudget = ['mois' => date('Y-m'), 'budget' => 100, 'depense' => 12.5, 'pct' => 13, 'epuise' => false];
TroopCm::$transport = static function (array $corps) use (&$cmAppels, &$cmReponse, $cmHumeur, $cmBudget): array {
    $cmAppels[] = $corps;
    if ($cmReponse !== null) { return $cmReponse; }
    return match ($corps['op']) {
        'etat' => [200, ['humeur' => $cmHumeur, 'portrait' => '<svg xmlns="http://www.w3.org/2000/svg"></svg>', 'phrase' => 'Zéro post sur 3 cette semaine à Halle. On rattrape.', 'budget' => $cmBudget, 'voix' => true]],
        'voix' => [200, ['audio' => base64_encode('ID3mp3'), 'alignement' => null]],
        'ecoute' => [200, ['texte' => '  Mets la brioche en premier  ']],
        default => [500, ['erreur' => 'op ?']],
    };
};
[$code, $a] = $fr('GET', '/franchise/assistant');
$e0 = $cmAppels[0] ?? [];
check('GET /franchise/assistant : son humeur, son portrait (image), sa phrase, le budget du mois montré', $code === 200 && $a['disponible'] === true && $a['humeur']['n'] === 4
    && str_starts_with((string) $a['portrait'], 'data:image/svg+xml;base64,') && str_contains($a['phrase'], 'On rattrape') && $a['budget']['budget'] == 100 && $a['budget']['depense'] == 12.5 && $a['voix'] === true, json_encode($a));
check('ce que le module dit à Troop : le client, la boutique de la session (id, nom, ville), sa semaine — rien d’autre', ($e0['op'] ?? '') === 'etat' && $e0['client'] === 'atelier-by'
    && $e0['boutique'] === ['id' => '4', 'nom' => 'Halle', 'ville' => 'Halle'] && $e0['semaine']['quota'] === 3 && isset($e0['semaine']['programmes']) && !isset($e0['contexte']), json_encode($e0));
$cal = $a['calendrier'];
$ouverts = array_values(array_column(array_filter($cal['jours'], static fn ($j) => $j['ouvert']), 'jour'));
check('le calendrier : trois semaines (22 jours), aujourd’hui trop proche (délai de 24 h), les places de chaque semaine', count($cal['jours']) === 22 && $cal['jours'][0]['ouvert'] === false
    && $cal['jours'][0]['raison'] === 'trop proche' && $cal['jours'][21]['jour'] === date('Y-m-d', strtotime('+21 days')) && count($ouverts) >= 10 && array_sum($cal['places']) >= 6, json_encode($cal['places']));
// Deux jours ouverts de semaines différentes. $jB n'est jamais $j3 : « produit du jour » y a déjà un post de la boutique
// (Brioche, fp-produit), que l'éditeur prendrait pour le sien (sfAbDeja) — le vendredi, J+3 est le lundi suivant
// (18/12/2026 : « Programmer » rendait le post de 09:00, 0 publication).
$jA = $ouverts[0]; $jB = null;
foreach ($ouverts as $j) { if ($j !== $j3 && sfLundi($j) !== sfLundi($jA) && ($cal['places'][sfLundi($j)] ?? 0) >= 1) { $jB = $j; break; } }
$cmReponse = [502, []];
[$code, $a2] = $fr('GET', '/franchise/assistant');
check('Troop injoignable : l’écran le dit, garde le calendrier (le pas-à-pas reste ouvert)', $code === 200 && $a2['disponible'] === false && $a2['erreur'] !== '' && count($a2['calendrier']['jours']) === 22);

echo "  ses propositions\n";
$cmAppels = [];
$cmReponse = [200, ['humeur' => $cmHumeur, 'portrait' => '<svg/>', 'phrase' => 'Voilà mes idées, chef.', 'budget' => $cmBudget, 'conversation' => 7, 'propositions' => [
    ['jour' => $jA, 'heure' => '23:30', 'modele' => 'fp-remise', 'produit' => 'p1', 'remise' => 50, 'idee' => 'La brioche du week-end'],
    ['jour' => $jB, 'heure' => '10:00', 'modele' => 'fp-offre', 'produit' => 'p1', 'offre' => '3 pour 1', 'du' => $jB, 'au' => date('Y-m-d', strtotime($jB . ' +40 days')), 'idee' => 'Une offre'],
    ['jour' => $jB, 'heure' => '11:00', 'modele' => 'fp-produit', 'produit' => 'p1', 'idee' => 'deuxième le même jour'],
    ['jour' => $jA, 'heure' => '09:00', 'modele' => 'fp-inconnu', 'idee' => 'modèle inconnu'],
    ['jour' => date('Y-m-d', strtotime('+20 days')), 'heure' => '09:00', 'modele' => 'fp-produit', 'produit' => 'p1', 'idee' => 'jour non demandé'],
    ['jour' => $jA, 'heure' => '09:00', 'modele' => 'fp-evenement', 'phrase' => 'x', 'idee' => 'photo à déposer'],
]]];
[$code, $p] = $fr('POST', '/franchise/assistant/propositions', ['genre' => 'proposer', 'jours' => [$jB, $jA], 'idee' => 'la brioche']);
$e1 = $cmAppels[0] ?? [];
$ctx = $e1['contexte'] ?? [];
check('la demande à Troop : les jours (triés), l’idée, une nouvelle conversation, et le contexte de la boutique', $code === 200 && ($e1['op'] ?? '') === 'proposer' && $e1['demande']['jours'] === [$jA, $jB]
    && $e1['demande']['idee'] === 'la brioche' && $e1['demande']['nouvelle'] === true && $ctx['regles']['quotaSemaine'] === 3 && $ctx['regles']['heureMax'] === '20:00', json_encode([$code, $p['error'] ?? null, $e1['demande'] ?? null]));
check('le contexte : les modèles qu’il peut prendre (sans photo à déposer, sans remise ni offre à inventer : 11/12/2026), le catalogue de la boutique (prix), ce qui est prévu', array_column($ctx['modeles'], 'id') === ['fp-produit']
    && $ctx['catalogue'][0] === ['id' => 'p1', 'nom' => 'Brioche croustillante', 'prix' => '4,20', 'gamme' => 'Viennoiseries', 'photo' => false]
    && is_array($ctx['prevus']) && is_array($ctx['recents']), json_encode([array_column($ctx['modeles'] ?? [], 'id'), $ctx['catalogue'][0] ?? null]));
$pa = $p['propositions'][0] ?? []; $pb = $p['propositions'][1] ?? [];
check('relues : un post par jour demandé, modèle inconnu, photo à déposer et jour non demandé écartés', count($p['propositions']) === 2 && $pa['jour'] === $jA && $pb['jour'] === $jB
    && $pb['modele'] === 'fp-produit' && $p['phrase'] === 'Voilà mes idées, chef.' && $p['humeur']['n'] === 4, json_encode($p['propositions']));
check('relues : heure ramenée dans la plage ; la remise inventée (fp-remise, 50 %) tombe, le post passe au modèle sans promotion (11/12/2026)', $pa['heure'] === '20:00' && $pa['modele'] === 'fp-produit'
    && $pa['remise'] === null && $pa['du'] === null && $pa['promotion'] === null && $pa['erreurs'] === [], json_encode($pa));
check('relues : l’offre inventée (« 3 pour 1 ») tombe aussi, le texte est celui du modèle sans promotion, tel que publié', $pb['offre'] === null && $pb['du'] === null
    && str_contains($pb['texte'], 'Krokante brioche: 4,20 € bij L’Atelier By Halle')  // Halle : en néerlandais (11/12/2026)
     && !str_contains($pb['texte'], '4+1') && !str_contains($pb['texte'], '{') && $pb['titre'] === 'Brioche croustillante', json_encode($pb));
// Un produit hors catalogue : gardé, mais dit (à reprendre dans « Modifier »).
$cmReponse = [200, ['humeur' => $cmHumeur, 'phrase' => 'Tiens.', 'budget' => $cmBudget, 'propositions' => [['jour' => $jA, 'heure' => '10:00', 'modele' => 'fp-produit', 'produit' => 'p999', 'idee' => '?']]]];
[, $p2] = $fr('POST', '/franchise/assistant/propositions', ['genre' => 'proposer', 'jours' => [$jA]]);
check('produit hors catalogue : la proposition le dit', ($p2['propositions'][0]['erreurs'] ?? []) === ['Choisis un produit de ton catalogue.'] && $p2['propositions'][0]['produit'] === null, json_encode($p2));
[$c1, $x1] = $fr('POST', '/franchise/assistant/propositions', ['genre' => 'proposer', 'jours' => [date('Y-m-d')]]);
[$c2] = $fr('POST', '/franchise/assistant/propositions', ['genre' => 'proposer', 'jours' => []]);
$dix = array_slice($ouverts, 0, 10);
[$c3] = $fr('POST', '/franchise/assistant/propositions', ['genre' => 'proposer', 'jours' => $dix]);
$semA = array_values(array_filter($ouverts, static fn ($j) => sfLundi($j) === sfLundi($jB)));
[$c4, $x4] = $fr('POST', '/franchise/assistant/propositions', ['genre' => 'proposer', 'jours' => array_slice($semA, 0, ($cal['places'][sfLundi($jB)] ?? 0) + 1)]);
check('jours refusés avant Troop : trop proche, aucun, plus de 9, plus que les places de la semaine', $c1 === 422 && str_contains($x1['error'], 'pas ouvert') && $c2 === 422 && $c3 === 422
    && ($c4 === 422 && str_contains($x4['error'], 'place') || count($semA) <= ($cal['places'][sfLundi($jB)] ?? 0)), json_encode([$c1, $c2, $c3, $c4, $x4['error'] ?? '']));

$cmAppels = [];
$cmReponse = [200, ['humeur' => $cmHumeur, 'phrase' => 'C’est noté.', 'budget' => $cmBudget, 'propositions' => [$pa + ['prix_promo' => null], ['jour' => $jB, 'heure' => '12:00', 'modele' => 'fp-produit', 'produit' => 'p1', 'idee' => 'sans promo']]]];
[$code, $p3] = $fr('POST', '/franchise/assistant/propositions', ['genre' => 'message', 'message' => 'Pas de promo le deuxième jour', 'propositions' => [$pa, $pb]]);
$e3 = $cmAppels[0]['demande'] ?? [];
check('lui parler : son message et les propositions actuelles (dans la forme de Troop), il refait ce qu’il faut', $code === 200 && $e3['genre'] === 'message' && $e3['message'] === 'Pas de promo le deuxième jour'
    && !isset($e3['propositions'][0]['remise']) && $e3['propositions'][0]['modele'] === 'fp-produit' && !isset($e3['propositions'][0]['erreurs']) && count($p3['propositions']) === 2 && $p3['propositions'][1]['modele'] === 'fp-produit', json_encode([$code, $e3, $p3['error'] ?? null]));
$cmReponse = [200, ['humeur' => $cmHumeur, 'phrase' => 'Autre chose.', 'budget' => $cmBudget, 'propositions' => [['jour' => $jA, 'heure' => '09:00', 'modele' => 'fp-produit', 'produit' => 'p1', 'idee' => 'autre'],
    ['jour' => $jB, 'heure' => '09:00', 'modele' => 'fp-produit', 'produit' => 'p1', 'idee' => 'pas demandé']]]];
[$code, $p4] = $fr('POST', '/franchise/assistant/propositions', ['genre' => 'autre', 'jour' => $jA, 'propositions' => [$pa, $pb]]);
[$c5] = $fr('POST', '/franchise/assistant/propositions', ['genre' => 'autre', 'jour' => date('Y-m-d', strtotime('+19 days')), 'propositions' => [$pa]]);
check('« Autre idée » : la seule proposition de ce jour revient ; un jour sans proposition refusé', $code === 200 && count($p4['propositions']) === 1 && $p4['propositions'][0]['idee'] === 'autre'
    && ($cmAppels[1]['demande']['jour'] ?? '') === $jA && $c5 === 422, json_encode($p4['propositions'] ?? $p4));
echo "  l’éditeur unique, bloqué sur son magasin\n";
// 17/12/2026, maquette docs/maquettes/editeur-unique-magasin : l'éditeur du siège, bloqué sur le magasin de la session
// (src/assistantmagasin.php) ; sa Page Facebook seulement ; les règles du réseau restent (sfAbProgrammer, via assistant).
[$code, $ed] = $fr('GET', '/franchise/assistant');
check('éditeur magasin : l’état dit son magasin — sa Page, sa langue (Halle : néerlandais)', $code === 200 && ($ed['magasin']['id'] ?? '') === '4'
    && ($ed['magasin']['langue'] ?? '') === 'nl' && is_bool($ed['magasin']['facebook'] ?? null), json_encode([$code, $ed['magasin'] ?? $ed]));
[$code, $edA] = $fr('POST', '/franchise/assistant/apercu', ['proposition' => $pb]);
check('éditeur magasin : l’aperçu — relu chez lui, son texte en néerlandais à son prix, la réponse de l’éditeur du siège (un seul magasin)',
    $code === 200 && ($edA['voir'] ?? '') === '4' && count($edA['pages'] ?? []) === 1 && str_contains((string) ($edA['pages'][0]['texte'] ?? ''), 'Krokante brioche')
    && ($edA['proposition']['magasins'][0]['id'] ?? '') === '4' && ($edA['proposition']['jour'] ?? '') === $jB && count($edA['options']['fonds'] ?? []) >= 4
    && !in_array('gamme', array_column($edA['options']['mises'] ?? [], 'id'), true) && array_key_exists('image', $edA), json_encode([$code, $edA['pages'] ?? $edA, $edA['proposition'] ?? null]));
[$code, $edX] = $fr('POST', '/franchise/assistant/apercu', ['proposition' => ['produit' => 'p999'] + $pb]);
[$code2, $edY] = $fr('POST', '/franchise/assistant/apercu', ['proposition' => ['jour' => 'demain'] + $pb]);
check('éditeur magasin : un produit qu’il ne vend pas, un jour invalide : 422', $code === 422 && $code2 === 422, json_encode([$code, $edX, $code2, $edY]));
[$code, $edP] = $fr('GET', '/franchise/assistant/produits');
check('éditeur magasin : ses produits, par catégorie', $code === 200 && in_array('p1', array_column($edP['produits'] ?? [], 'id'), true) && in_array('Viennoiseries', $edP['categories'] ?? [], true), json_encode([$code, $edP]));
[$code] = $fr('GET', '/franchise/assistant/produits', [], ['shop' => '5']);
[$code2] = $fr('POST', '/franchise/assistant/posts', ['shop' => '5', 'propositions' => [$pb]]);
check('éditeur magasin : un autre magasin demandé dans la requête, refusé (le magasin est celui de la session)', $code === 403 && $code2 === 403, json_encode([$code, $code2]));
[$code, $edI] = $fr('POST', '/franchise/assistant/posts', ['propositions' => [$pb], 'reseaux' => ['fb' => true, 'ig' => true]]);
[$code2, $edI2] = $fr('POST', '/franchise/assistant/posts', ['propositions' => [['ig' => true] + $pb]]);
check('éditeur magasin : Instagram refusé, rien créé', $code === 422 && str_contains((string) ($edI['error'] ?? ''), 'Facebook') && $code2 === 422, json_encode([$code, $edI, $code2]));
$edPage = (string) (socShop('4')['ids']['page_id'] ?? '');
if ($edPage === '') { socShopPut('4', ['ids' => ['page_id' => 'PAGE-HALLE-TEST'] + (array) (socShop('4')['ids'] ?? [])]); }
$nEd = count(socItems('posts'));
[$code, $edG] = $fr('POST', '/franchise/assistant/posts', ['propositions' => [$pb]]);
$edPost = socItem('posts', (string) ($edG['posts'][0]['id'] ?? '')) ?? [];
check('éditeur magasin : « Programmer » — un post sur sa Page Facebook seulement, par le chemin du dashboard (Trooper, quota du réseau)',
    $code === 201 && ($edG['programmes'] ?? 0) === 1 && ($edG['publications'] ?? 0) === 1 && ($edPost['shops'] ?? null) === ['4'] && !empty($edPost['fb']) && empty($edPost['ig'])
    && ($edPost['origin'] ?? '') === 'franchise' && ($edPost['date'] ?? '') === $jB && count(socItems('posts')) === $nEd + 1 && is_array($edG['semaines'] ?? null),
    json_encode([$code, $edG, array_intersect_key($edPost, array_flip(['shops', 'fb', 'ig', 'origin', 'status', 'date', 'time']))]));
[$code, $edD] = $fr('POST', '/franchise/assistant/posts', ['propositions' => [$pb]]);
check('éditeur magasin : programmé deux fois, rien n’est refait', $code === 201 && ($edD['posts'][0]['id'] ?? null) === ($edG['posts'][0]['id'] ?? 'x') && ($edD['publications'] ?? 1) === 0
    && count(socItems('posts')) === $nEd + 1, json_encode($edD));
foreach (array_filter([(string) ($edG['posts'][0]['id'] ?? '')]) as $x) { socItemDelete('posts', $x); socUnqueue($x); }
// La carte du post (18/12/2026, maquette docs/maquettes/carte-post-textes-animation) : un texte du visuel changé chez
// le magasin passe le post « À valider » ; ses textes ne valent que pour son magasin.
[$code, $edT] = $fr('POST', '/franchise/assistant/apercu', ['proposition' => ['textes' => ['4' => ['titre' => 'Onze warme brioche'], '5' => ['titre' => 'Pas chez moi']]] + $pb]);
check('carte magasin : l’aperçu dessine son titre changé, rend les textes de Trooper et ne garde que ceux de son magasin',
    $code === 200 && str_contains((string) SocVaTrace::$svg, 'ONZE WARME BRIOCHE') && ($edT['proposition']['textes'] ?? null) === ['4' => ['titre' => 'Onze warme brioche']]
    && is_string($edT['textes']['titre'] ?? null) && $edT['textes']['titre'] !== 'Onze warme brioche' && array_key_exists('anime', $edT) && $edT['anime'] === null,
    json_encode([$code, $edT['proposition']['textes'] ?? null, $edT['textes'] ?? null]));
[$code, $edV] = $fr('POST', '/franchise/assistant/posts', ['propositions' => [['textes' => ['4' => ['titre' => 'Onze warme brioche']], 'heure' => '15:30'] + $pb]]);
$edVP = socItem('posts', (string) ($edV['posts'][0]['id'] ?? '')) ?? [];
check('carte magasin : programmé avec un texte changé → « À valider » par le réseau', $code === 201 && ($edVP['status'] ?? '') === 'À valider', json_encode([$code, $edV, $edVP['status'] ?? null]));
foreach (array_filter([(string) ($edV['posts'][0]['id'] ?? '')]) as $x) { socItemDelete('posts', $x); socUnqueue($x); }
if ($edPage === '') { socShopPut('4', ['ids' => array_diff_key((array) (socShop('4')['ids'] ?? []), ['page_id' => 1])]); }
$cmReponse = [402, ['erreur' => 'Le budget du mois du community manager est épuisé pour cette boutique.', 'type' => 'budget']];
[$code, $b402] = $fr('POST', '/franchise/assistant/propositions', ['genre' => 'proposer', 'jours' => [$jA]]);
check('budget du mois épuisé : 402, dit tel quel', $code === 402 && str_contains($b402['error'], 'budget du mois'), json_encode([$code, $b402]));
$cmReponse = [401, ['erreur' => 'jeton de service']];
[$code] = $fr('POST', '/franchise/assistant/propositions', ['genre' => 'proposer', 'jours' => [$jA]]);
check('Troop refuse le jeton : 502 (pas un 401 qui déconnecterait le gérant)', $code === 502);

echo "  sa voix, la dictée\n";
$cmReponse = null; $cmAppels = [];
[$code, $v] = $fr('POST', '/franchise/assistant/voix');
[$code2, $t] = $fr('POST', '/franchise/assistant/ecoute', ['audio' => base64_encode('webm…'), 'type' => 'audio/webm;codecs=opus']);
[$code3] = $fr('POST', '/franchise/assistant/ecoute', ['audio' => '']);
check('sa voix (mp3), la dictée (texte), un enregistrement vide refusé', $code === 200 && $v['audio'] === base64_encode('ID3mp3') && $code2 === 200 && $t['texte'] === 'Mets la brioche en premier'
    && $code3 === 422 && ($cmAppels[0]['op'] ?? '') === 'voix' && !isset($cmAppels[0]['semaine']) && ($cmAppels[1]['type'] ?? '') === 'audio/webm;codecs=opus', json_encode([$code, $code2, $code3, $cmAppels]));

echo "  programmer ce qu'il propose\n";
$corpsDe = static fn (array $x): array => array_filter(['template' => $x['modele'], 'product' => $x['produit'], 'discount' => $x['remise'], 'offer' => $x['offre'], 'promoPrice' => $x['prixPromo'],
    'from' => $x['du'], 'to' => $x['au'], 'free' => $x['phrase'], 'fb' => true, 'ig' => true, 'date' => $x['jour'], 'time' => $x['heure'], 'visual' => $GLOBALS['visCm']], static fn ($v) => $v !== null);
$GLOBALS['visCm'] = $vis;
[$code, $b] = $fr('POST', '/franchise/posts', $corpsDe($pb));
$pcm = socItem('posts', (string) ($b['post']['id'] ?? ''));
check('« Programmer » passe par POST /franchise/posts : toutes les règles, et pas de validation du réseau (programmé directement)', $code === 200 && ($pcm['status'] ?? '') === 'Programmé'
    && $pcm['template'] === 'fp-produit' && ($pcm['promo'] ?? null) === null, json_encode([$code, $b['error'] ?? null]));
socItemDelete('posts', (string) ($pcm['id'] ?? '')); socUnqueue((string) ($pcm['id'] ?? ''));
TroopCm::$transport = null;
sfReglesPut($regAvantCm);
$saveHote = $GLOBALS['SOCIAL_HOTE']; unset($GLOBALS['SOCIAL_HOTE']);
[$code] = $fr('GET', '/franchise/assistant');
check('sans session de la boutique : 401', $code === 401);
$GLOBALS['SOCIAL_HOTE'] = $saveHote;

echo "Espace franchisé : aperçu du franchiseur, espace fermé\n";
unset($_COOKIE[SF_COOKIE]);
[$code, $b] = $fr('POST', '/franchise/admin/apercu', ['shop' => '5']);
check('aperçu franchiseur : session sur la boutique choisie (prime sur celle de l’ERP)', $code === 200 && sfSession()['shops'] === ['5'] && sfSession()['via'] === 'apercu');
[$code] = $fr('POST', '/franchise/deconnexion');
check('aperçu fermé : retour à la session de l’ERP', $code === 200 && sfSession()['via'] === 'hote' && sfSession()['shops'] === ['4']);
$fr('POST', '/franchise/admin/regles', ['rules' => array_merge(sfRegles(), ['actif' => false])]);
[$code] = $fr('GET', '/franchise/etat');
$fr('POST', '/franchise/admin/apercu', ['shop' => '4']);
[$code2] = $fr('GET', '/franchise/etat');
check('espace fermé par le franchiseur : le gérant (ERP) refusé, l’aperçu du franchiseur passe', $code === 403 && $code2 === 200);
$fr('POST', '/franchise/admin/regles', ['rules' => array_merge(sfRegles(), ['actif' => true, 'validation' => 'modele', 'quotaSemaine' => 3])]);
unset($_COOKIE[SF_COOKIE], $GLOBALS['SOCIAL_HOTE']);

echo "Espace franchisé : accès ouvert sur une boutique, en attendant l'ERP\n";
[$code, $b] = $fr('GET', '/franchise/etat');
check('sans ERP ni réglage : fermé (401)', $code === 401);
$fr('POST', '/franchise/admin/regles', ['rules' => array_merge(sfRegles(), ['accesLibre' => '4'])]);
[$code, $b] = $fr('GET', '/franchise/etat');
check('accès ouvert sur la boutique 4 : l’espace s’ouvre sans connexion, sur elle', $code === 200 && $b['shop']['id'] === '4' && $b['me']['via'] === 'libre'
    && array_column($b['me']['shops'], 'id') === ['4'] && empty($_COOKIE[SF_COOKIE]), json_encode($b['me'] ?? $b));
[$code] = $fr('GET', '/franchise/etat', [], ['shop' => '5']);
check('accès ouvert : les autres boutiques restent fermées (403)', $code === 403);
$GLOBALS['SOCIAL_HOTE'] = ['franchise_session' => static fn (): ?array => null];
[$code] = $fr('GET', '/franchise/etat');
check('ERP branché : l’accès ouvert ne joue plus (seule la session de l’ERP ouvre l’espace)', $code === 401);
unset($GLOBALS['SOCIAL_HOTE']);
check('réglage borné : une boutique hors du réseau est refusée', sfReglesPut(array_merge(sfRegles(), ['accesLibre' => '999']))['accesLibre'] === []);
check('ancien réglage (une boutique, texte) relu comme une liste', (function () { $r = sfRegles(); $r['accesLibre'] = '4'; socSettingPut('franchise_regles', $r, false); return sfRegles()['accesLibre'] === ['4']; })());

echo "Espace franchisé : accès ouvert sur plusieurs boutiques (chaque lien ouvre sa boutique)\n";
$fr('POST', '/franchise/admin/regles', ['rules' => array_merge(sfRegles(), ['accesLibre' => ['5', '4', '999']])]);
check('liste enregistrée dans l’ordre du réseau, sans boutique hors réseau', sfRegles()['accesLibre'] === array_values(array_intersect(array_map('strval', array_column(socReseau(), 'id')), ['4', '5'])), json_encode(sfRegles()['accesLibre']));
[$c4, $b4] = $fr('GET', '/franchise/etat', [], ['shop' => '4']);
[$c5, $b5] = $fr('GET', '/franchise/etat', [], ['shop' => '5']);
check('?shop=4 ouvre Halle, ?shop=5 ouvre sa boutique (plus de retour sur la première)', $c4 === 200 && $b4['shop']['id'] === '4' && $c5 === 200 && $b5['shop']['id'] === '5'
    && $b5['me']['via'] === 'libre' && array_column($b5['me']['shops'], 'id') === sfRegles()['accesLibre'], json_encode([$c4, $c5, $b5['me'] ?? $b5]));
[$c] = $fr('GET', '/franchise/etat', [], ['shop' => '2']);
check('une boutique non cochée reste fermée (403)', $c === 403);
$fr('POST', '/franchise/admin/apercu', ['shop' => '4']);
[$c5, $b5] = $fr('GET', '/franchise/etat', [], ['shop' => '5']);
[$c0, $b0] = $fr('GET', '/franchise/etat');
check('un aperçu ouvert sur Halle n’empêche pas d’ouvrir une autre boutique en accès ouvert ; sans boutique demandée, l’aperçu prime',
    $c5 === 200 && $b5['shop']['id'] === '5' && $b5['me']['via'] === 'libre' && $c0 === 200 && $b0['shop']['id'] === '4' && $b0['me']['via'] === 'apercu', json_encode([$c5, $c0]));
$fr('POST', '/franchise/deconnexion');
$fr('POST', '/franchise/admin/regles', ['rules' => array_merge(sfRegles(), ['accesLibre' => []])]);

echo "Transport dans l'ERP : points d'accroche de l'hôte\n";
$journalHote = [];
$GLOBALS['SOCIAL_HOTE'] = [
    'utilisateur' => static fn (): string => 'ERP · Marie Dupont',
    'auth' => static fn (): bool => true,
    'journal' => static function (string $at, string $qui, string $quoi, string $d) use (&$journalHote): void { $journalHote[] = [$qui, $quoi]; },
    'boutiques' => static fn (array $l): array => array_map(static fn ($s) => $s + ['erp' => true], $l),
    'franchise_session' => static fn (): ?array => ['shops' => ['5', '999'], 'name' => 'Julie (ERP)'],
];
$avantBo = (int) Db::row("SELECT COUNT(*) n FROM ceo_journal_entry")['n'];
socLog(socUser(), 'Test', 'journal de l’hôte');
check('hôte : utilisateur et journal de l’ERP (plus de miroir dans le BO)', socUser() === 'ERP · Marie Dupont' && $journalHote === [['ERP · Marie Dupont', 'Test']]
    && (int) Db::row("SELECT COUNT(*) n FROM ceo_journal_entry")['n'] === $avantBo);
check('hôte : boutiques complétées par l’ERP', !empty(socShop('4')['erp']));
unset($_COOKIE[SF_COOKIE]);
[$code, $b] = $fr('GET', '/franchise/etat');
check('hôte : franchisé connecté à l’ERP → son espace, ses boutiques du réseau seulement', $code === 200 && $b['shop']['id'] === '5' && $b['me']['via'] === 'hote'
    && array_column($b['me']['shops'], 'id') === ['5']);
unset($GLOBALS['SOCIAL_HOTE']);
[$code] = $fr('GET', '/franchise/etat');
check('sans hôte : retour au comportement du BO (401 sans session)', $code === 401 && socUser() !== 'ERP · Marie Dupont');

echo "Formulaires de leads\n";
$lf = ['id' => 'lf1', 'family' => 'b2b', 'version' => 1, 'status' => 'Actif', 'name' => 'Plateaux', 'locale' => 'fr_FR', 'created' => date('Y-m-d'), 'shops' => ['4', '5'],
    'questions' => [['type' => 'FULL_NAME'], ['type' => 'EMAIL'], ['type' => 'CUSTOM', 'key' => 'nb', 'label' => 'Combien ?', 'options' => [['key' => 'a', 'value' => '8 à 15']]]],
    'privacy' => ['url' => 'https://www.latelierby.be/confidentialite', 'link_text' => 'Confidentialité'], 'context' => ['title' => 'Plateaux', 'style' => 'LIST_STYLE', 'content' => ['Livraison'], 'button_text' => 'Devis'],
    'thanks' => ['title' => 'Merci', 'body' => 'À bientôt', 'button_type' => 'VIEW_WEBSITE', 'button_text' => 'Site', 'website_url' => 'https://www.latelierby.be'], 'quality' => true];
socStateSave(['changes' => ['leadforms' => ['upsert' => [$lf]]]]);
check('formulaire publié sur 2 Pages', count(socLeadformMetaIds('lf1')) === 2);
$qb = socLeadformBody(['name' => 'Libre', 'questions' => [['type' => 'FULL_NAME'], ['type' => 'CUSTOM', 'key' => 'Question 1', 'label' => ' Votre entreprise ? ', 'options' => []],
    ['type' => 'CUSTOM', 'key' => '', 'label' => 'Combien ?', 'options' => [['key' => '', 'value' => '8 à 15'], ['key' => '', 'value' => '8-15'], ['key' => '', 'value' => '8 15'], ['key' => 'x', 'value' => ' ']]]]])['questions'];
check('question personnalisée sans option : réponse libre, sans « options » (Meta refuse un tableau vide)', $qb[1] === ['type' => 'CUSTOM', 'key' => 'question_1', 'label' => 'Votre entreprise ?'], json_encode($qb[1]));
check('question personnalisée : clés en a-z0-9_, uniques, options vides écartées', $qb[2]['key'] === 'question_3' && array_column($qb[2]['options'], 'key') === ['8_a_15', '8_15', '8_15_3']
    && array_column($qb[2]['options'], 'value') === ['8 à 15', '8-15', '8 15'], json_encode($qb[2]));
check('formulaire dans mar_sa_formulaire', Db::row("SELECT nom, version FROM mar_sa_formulaire WHERE id = 'lf1'") == ['nom' => 'Plateaux', 'version' => 1]);
socLeadsSync();
$leads = socLeads();
check('leads relus, champs normalisés', ($leads[0]['field_data']['FULL_NAME'] ?? '') === 'Marie Claes' && ($leads[0]['field_data']['nb_personnes'] ?? '') === '16 à 30');
check('lead stocké une fois (idempotent)', count($leads) === 1);
// Application Meta partagée avec le CRM : l'API franchise relaie le corps
// signé TEL QUEL — une candidature du CRM peut y voisiner avec nos leads.
$corps = (string) json_encode(['object' => 'page', 'entry' => [['id' => '999', 'changes' => [['field' => 'leadgen', 'value' => ['leadgen_id' => 'CRM-L1', 'form_id' => 'FORM-CRM']]]]]]);
$appels = [];
$r = socWebhook($corps, 'sha256=' . hash_hmac('sha256', $corps, Meta::config()['appSecret']));
check('webhook : lead d’un formulaire qui n’est pas le nôtre ignoré, Meta pas appelé', $r['leads'] === 0
    && !array_filter($appels, static fn ($a) => $a[1] === 'CRM-L1') && count(socLeads()) === 1);
check('webhook : la réponse ne dit nôtre aucun formulaire étranger (l’API franchise le traitera)', ($r['formulaires'] ?? null) === []);
$nosForms = array_column(Db::rows("SELECT form_id FROM mar_sa_meta_objet WHERE kind = 'leadform' AND form_id <> ''"), 'form_id');
if ($nosForms) {
    $corps2 = (string) json_encode(['object' => 'page', 'entry' => [['id' => '999', 'changes' => [['field' => 'leadgen', 'value' => ['leadgen_id' => 'X-L9', 'form_id' => (string) $nosForms[0]]]]]]]);
    $r2 = socWebhook($corps2, 'sha256=' . hash_hmac('sha256', $corps2, Meta::config()['appSecret']));
    check('webhook : la réponse nomme nos formulaires (l’API franchise ne les traite pas)', ($r2['formulaires'] ?? []) === [(string) $nosForms[0]], json_encode($r2));
}
// Entre portails : la liste de nos formulaires, au jeton de service d'erp_cles.
$pdo->exec("INSERT INTO erp_cles (cle, valeur, secret, portail, integration, maj_le) VALUES ('erp_jeton_service', 'JETON-SERVICE-TEST', 1, 'commun', 'Interne', NOW())
    ON DUPLICATE KEY UPDATE valeur = VALUES(valeur)");
$_SERVER['HTTP_X_SERVICE_TOKEN'] = 'faux';
try { socRoute('GET', '/integration/formulaires'); $refus = 0; } catch (HttpError $e) { $refus = $e->status; }
check('intégration : sans le bon jeton de service, 401', $refus === 401);
$_SERVER['HTTP_X_SERVICE_TOKEN'] = 'JETON-SERVICE-TEST';
[$code, $b] = socRoute('GET', '/integration/formulaires');
check('intégration : nos formulaires de prospects, au bon jeton', $code === 200 && ($b['formulaires'] ?? null) === array_values(array_unique(array_map('strval', $nosForms))), json_encode($b));
unset($_SERVER['HTTP_X_SERVICE_TOKEN']);
// Le cockpit franchisé (15/11/2026) : un lien court, demandé au jeton de service, ouvre l'espace d'une boutique en mode
// intégré — la session de cette boutique seule, deux minutes pour l'ouvrir ; un lien modifié ou expiré n'ouvre rien.
$hoteAvant = $GLOBALS['SOCIAL_HOTE'] ?? null;
$GLOBALS['SOCIAL_HOTE'] = ['franchise_session' => static fn (): ?array => null];
unset($_COOKIE[SF_COOKIE]);
$_SERVER['REQUEST_URI'] = '/marketing/social/api/v1/social/integration/franchise/sessions';
$_SERVER['HTTP_X_SERVICE_TOKEN'] = 'faux';
[$code] = $fr('POST', '/integration/franchise/sessions', ['shop' => '4', 'page' => 'publier']);
check('cockpit : sans le bon jeton de service, pas de lien (401)', $code === 401);
$_SERVER['HTTP_X_SERVICE_TOKEN'] = 'JETON-SERVICE-TEST';
[$code] = $fr('POST', '/integration/franchise/sessions', ['shop' => '999']);
check('cockpit : une boutique hors du réseau, 404', $code === 404);
[$code, $b] = $fr('POST', '/integration/franchise/sessions', ['shop' => '4', 'page' => 'publier']);
unset($_SERVER['HTTP_X_SERVICE_TOKEN']);
$q = [];
parse_str((string) parse_url((string) ($b['url'] ?? ''), PHP_URL_QUERY), $q);
check('cockpit : un lien court, sur l’adresse de l’API', $code === 200 && str_starts_with((string) ($b['url'] ?? ''), '/marketing/social/api/v1/social/franchise/ouvrir?jeton=')
    && (string) ($q['jeton'] ?? '') !== '' && empty($_COOKIE[SF_COOKIE]), json_encode($b));
$_SERVER['REQUEST_URI'] = '/marketing/social/api/v1/social/franchise/ouvrir';
[$code, $r] = $fr('GET', '/franchise/ouvrir', [], ['jeton' => (string) ($q['jeton'] ?? '')]);
$s = sfSession('4');
check('cockpit : le lien pose la session de la boutique (origine cockpit) et ouvre la page en mode intégré', $code === 302 && $r instanceof SocRedirection
    && str_ends_with($r->url, '/publier?embed=1&shop=4') && ($s['via'] ?? '') === 'cockpit' && ($s['shops'] ?? []) === ['4'],
    json_encode([$code, $r instanceof SocRedirection ? $r->url : $r, $s]));
[$code] = $fr('GET', '/franchise/etat', [], ['shop' => '5']);
check('cockpit : la session ouverte ne sert que sa boutique (403 ailleurs)', $code === 403);
unset($_COOKIE[SF_COOKIE]);
$sig = explode('.', (string) ($q['jeton'] ?? '.'), 2)[1] ?? '';
$autre = rtrim(strtr(base64_encode((string) json_encode(['shop' => '5', 'page' => 'publier', 'exp' => time() + 60, 'n' => 'x'])), '+/', '-_'), '=');
[$code] = $fr('GET', '/franchise/ouvrir', [], ['jeton' => $autre . '.' . $sig]);
$vieux = rtrim(strtr(base64_encode((string) json_encode(['shop' => '4', 'page' => 'publier', 'exp' => time() - 5, 'n' => 'x'])), '+/', '-_'), '=');
[$code2] = $fr('GET', '/franchise/ouvrir', [], ['jeton' => $vieux . '.' . hash_hmac('sha256', 'cockpit|' . $vieux, sfSecret())]);
check('cockpit : un lien modifié ou expiré est refusé (401), sans session', $code === 401 && $code2 === 401 && empty($_COOKIE[SF_COOKIE]));
if ($hoteAvant !== null) { $GLOBALS['SOCIAL_HOTE'] = $hoteAvant; } else { unset($GLOBALS['SOCIAL_HOTE']); }
unset($_SERVER['REQUEST_URI']);

echo "Le community manager du dashboard magasin (cockpit) : calendrier, propositions, lot programmé\n";
// consultant_BO panel/src/assistant_posts.php appelle ces trois routes de serveur à serveur, pour la boutique de sa session.
$abRegAvant = sfRegles();
sfReglesPut(array_merge($abRegAvant, ['actif' => true, 'validation' => 'jamais', 'quotaSemaine' => 3, 'delaiMinHeures' => 24, 'horizonJours' => 30, 'jours' => [0, 1, 2, 3, 4, 5, 6],
    'heureMin' => '07:00', 'heureMax' => '20:00', 'remiseMax' => 30, 'promoDureeMax' => 14]));
$abAvant = array_column(socItems('posts'), 'id');
$abPosts = static fn (): array => array_values(array_filter(socItems('posts'), static fn ($p) => !in_array($p['id'], $abAvant, true)));
unset($_SERVER['HTTP_X_SERVICE_TOKEN']);
[$c1] = $fr('GET', '/integration/franchise/calendrier', [], ['shop' => '4']);
$_SERVER['HTTP_X_SERVICE_TOKEN'] = 'faux';
[$c2] = $fr('POST', '/integration/franchise/propositions', ['shop' => '4', 'genre' => 'proposer', 'jours' => [date('Y-m-d', strtotime('+3 days'))]]);
[$c3] = $fr('POST', '/integration/franchise/posts', ['shop' => '4', 'propositions' => [['jour' => date('Y-m-d', strtotime('+3 days')), 'heure' => '10:00', 'modele' => 'fp-produit', 'produit' => 'p1']]]);
check('sans jeton de service, ou avec un faux : 401 sur les trois routes, rien n’est créé', $c1 === 401 && $c2 === 401 && $c3 === 401 && $abPosts() === [], json_encode([$c1, $c2, $c3]));
$_SERVER['HTTP_X_SERVICE_TOKEN'] = 'JETON-SERVICE-TEST';
[$c1] = $fr('GET', '/integration/franchise/calendrier', [], ['shop' => '999']);
[$c2] = $fr('POST', '/integration/franchise/posts', ['shop' => 'old', 'propositions' => [['jour' => date('Y-m-d', strtotime('+3 days')), 'heure' => '10:00', 'modele' => 'fp-produit', 'produit' => 'p1']]]);
[$c3] = $fr('GET', '/integration/franchise/calendrier');
[$c4] = $fr('POST', '/integration/franchise/calendrier', ['shop' => '4']);
check('une boutique hors du réseau, ou pas de boutique : 404 ; la mauvaise méthode : 405', $c1 === 404 && $c2 === 404 && $c3 === 404 && $c4 === 405, json_encode([$c1, $c2, $c3, $c4]));
sfReglesPut(array_merge(sfRegles(), ['actif' => false]));
[$c1, $x1] = $fr('GET', '/integration/franchise/calendrier', [], ['shop' => '4']);
sfReglesPut(array_merge(sfRegles(), ['actif' => true]));
check('l’espace franchisé fermé par le franchiseur : 403, l’agent ne passe pas par-dessus', $c1 === 403 && str_contains((string) $x1['error'], 'fermé'), json_encode([$c1, $x1]));

[$code, $abCal] = $fr('GET', '/integration/franchise/calendrier', [], ['shop' => '4']);
$abOuverts = array_values(array_column(array_filter($abCal['calendrier']['jours'] ?? [], static fn ($j) => $j['ouvert']), 'jour'));
check('le calendrier : trois semaines, les places de chaque semaine, 9 posts au plus', $code === 200 && count($abCal['calendrier']['jours']) === 22 && $abCal['postsMax'] === 9
    && $abCal['semaine']['quota'] === 3 && count($abOuverts) >= 10, json_encode($abCal['calendrier']['places'] ?? $abCal));
check('les règles du réseau, lues (l’agent les dit, il ne les règle pas) : quota, heures, délai, remise, durée', $abCal['regles'] === ['quotaSemaine' => 3, 'heureMin' => '07:00', 'heureMax' => '20:00',
    'delaiMinHeures' => 24, 'horizonJours' => 30, 'jours' => [0, 1, 2, 3, 4, 5, 6], 'remiseMax' => 30, 'promoDureeMax' => 14, 'validation' => 'jamais'], json_encode($abCal['regles'] ?? null));
check('les modèles qu’il peut prendre : ni « Avec Trooper » (texte libre), ni un modèle à photo déposée', array_column($abCal['modeles'], 'id') === ['fp-produit', 'fp-remise', 'fp-offre']
    && $abCal['modeles'][1]['promo'] === ['kind' => 'remise', 'min' => $abCal['modeles'][1]['promo']['min'], 'max' => 30, 'offres' => []] && $abCal['modeles'][1]['periode'] === true
    && $abCal['modeles'][2]['promo']['offres'] !== [] && $abCal['modeles'][0]['produit'] === 'choix', json_encode($abCal['modeles'] ?? null));

// Trois jours ouverts : deux dans une semaine qui a au moins deux places, un dans une autre.
// Les jours qui portent déjà un post de franchisé « Produit du jour » sur p1 (des essais plus haut) sont écartés : depuis le
// 11/12/2026 les propositions à remise ou à offre deviennent ce modèle-là, et le lot y serait « déjà programmé ».
$abPris = array_flip(array_map(static fn ($p) => (string) $p['date'], array_filter(socItems('posts'), static fn ($p) => ($p['origin'] ?? '') === 'franchise'
    && (string) ($p['template'] ?? '') === 'fp-produit' && (string) ($p['product'] ?? '') === 'p1')));
$abParSem = [];
foreach ($abOuverts as $j) { if (!isset($abPris[$j])) { $abParSem[sfLundi($j)][] = $j; } }
$abA = null; $abB = null; $abC = null;
foreach ($abParSem as $l => $js) { if ($abA === null && count($js) >= 2 && ($abCal['calendrier']['places'][$l] ?? 0) >= 2) { [$abA, $abB] = $js; $abSemA = $l; } }
// Une semaine APRÈS celle des deux premiers (12/12/2026 : un samedi, le seul jour ouvert de la semaine en cours, demain, passait avant eux).
foreach ($abParSem as $l => $js) { if ($abA !== null && $l > $abSemA && ($abCal['calendrier']['places'][$l] ?? 0) >= 1) { $abC = $js[0]; break; } }
check('trois jours ouverts pour l’essai (deux dans une semaine, un dans une autre)', $abA !== null && $abC !== null, json_encode([$abParSem, $abCal['calendrier']['places']]));
$abHum = ['n' => 3, 'nom' => 'neutre', 'libelle' => 'neutre', 'ton' => '', 'mesure' => true];
$abAppels = [];
$abRep = [200, ['humeur' => $abHum, 'portrait' => '<svg/>', 'phrase' => 'Voilà trois posts.', 'budget' => ['mois' => date('Y-m'), 'budget' => 500, 'depense' => 3, 'pct' => 1, 'epuise' => false], 'propositions' => [
    ['jour' => $abA, 'heure' => '11:30', 'modele' => 'fp-produit', 'produit' => 'p1', 'idee' => 'La brioche du matin'],
    ['jour' => $abB, 'heure' => '17:30', 'modele' => 'fp-remise', 'produit' => 'p1', 'remise' => 70, 'idee' => 'Une remise'],
    ['jour' => $abC, 'heure' => '10:00', 'modele' => 'fp-trooper', 'texte' => 'Un texte libre à -70 % sans logo', 'idee' => 'texte libre'],
    ['jour' => $abC, 'heure' => '09:00', 'modele' => 'fp-offre', 'produit' => 'p1', 'offre' => '4+1', 'idee' => 'Une offre'],
]]];
TroopCm::$transport = static function (array $corps) use (&$abAppels, &$abRep): array { $abAppels[] = $corps; return $abRep; };
[$code, $abP] = $fr('POST', '/integration/franchise/propositions', ['shop' => '4', 'genre' => 'proposer', 'jours' => [$abC, $abA, $abB], 'idee' => 'les fêtes']);
$abPr = $abP['propositions'] ?? [];
// Triés par date : C est dans une autre semaine que A et B, avant ou après selon le jour où la recette tourne (le 12/12/2026,
// un samedi, la semaine en cours n'avait plus que le dimanche : C venait avant).
$abTries = [$abA, $abB, $abC]; sort($abTries);
check('ses propositions : la demande part à Troop pour CETTE boutique (id, nom), les jours triés, l’idée', $code === 200 && ($abAppels[0]['op'] ?? '') === 'proposer'
    && ($abAppels[0]['boutique']['id'] ?? '') === '4' && $abAppels[0]['demande']['jours'] === $abTries && $abAppels[0]['demande']['idee'] === 'les fêtes', json_encode([$code, $abP['error'] ?? null, $abAppels[0]['demande']['jours'] ?? null, $abTries]));
check('relues : un post par jour, le modèle à texte libre écarté ; la remise (70 %) et l’offre inventées tombent, au modèle sans promotion (11/12/2026)', count($abPr) === 3 && $abPr[1]['remise'] === null
    && $abPr[1]['modele'] === 'fp-produit' && $abPr[2]['modele'] === 'fp-produit' && $abPr[2]['offre'] === null && $abPr[0]['erreurs'] === [] && !str_contains(json_encode($abPr), 'texte libre à -70'), json_encode(array_map(static fn ($p) => array_diff_key($p, ['image' => 1]), $abPr)));
$abImg = (string) base64_decode(substr((string) ($abPr[0]['image'] ?? ''), strlen('data:image/jpeg;base64,')));
$abDim = $abImg !== '' ? (array) @getimagesizefromstring($abImg) : [];
check('chaque proposition a son aperçu dessiné par le serveur (4:5, JPEG réduit à 540 × 675 px), ses canaux (sa Page seulement), le texte du modèle', str_starts_with((string) $abPr[0]['image'], 'data:image/jpeg;base64,')
    && ($abDim[0] ?? 0) === 540 && ($abDim[1] ?? 0) === 675 && $abPr[0]['canaux'] === ['fb' => true, 'ig' => false] && str_contains($abPr[0]['texte'], 'Krokante brioche') && $abPr[0]['modeleNom'] === 'Produit du jour'
    && count($abP['semaines']) >= 2 && $abP['phrase'] === 'Voilà trois posts.', json_encode([$abDim, $abPr[0]['canaux'] ?? null, $abPr[0]['texte'] ?? null, $abP['semaines'] ?? null]));
$abRep = [402, ['erreur' => 'Le budget du mois du community manager est épuisé pour cette boutique.', 'type' => 'budget']];
[$code, $x] = $fr('POST', '/integration/franchise/propositions', ['shop' => '4', 'genre' => 'proposer', 'jours' => [$abA]]);
[$c2] = $fr('POST', '/integration/franchise/propositions', ['shop' => '4', 'genre' => 'proposer', 'jours' => [date('Y-m-d')]]);
[$c3] = $fr('POST', '/integration/franchise/propositions', ['shop' => '4', 'genre' => 'inventer']);
check('budget IA de la boutique épuisé chez Troop : 402, dit tel quel ; un jour trop proche ou un genre inconnu : 422', $code === 402 && str_contains((string) $x['error'], 'budget du mois') && $c2 === 422 && $c3 === 422, json_encode([$code, $c2, $c3]));

echo "  programmer le lot\n";
$abChamps = static fn (array $p): array => array_intersect_key($p, array_flip(['jour', 'heure', 'modele', 'produit', 'remise', 'offre', 'prixPromo', 'du', 'au', 'phrase']));
[$c1] = $fr('POST', '/integration/franchise/posts', ['shop' => '4', 'propositions' => []]);
[$c2, $x2] = $fr('POST', '/integration/franchise/posts', ['shop' => '4', 'propositions' => [$abChamps($abPr[0]), $abChamps($abPr[0])]]);
[$c3] = $fr('POST', '/integration/franchise/posts', ['shop' => '4', 'propositions' => array_fill(0, 10, $abChamps($abPr[0]))]);
[$c4] = $fr('POST', '/integration/franchise/posts', ['shop' => '4', 'propositions' => [['jour' => 'demain', 'heure' => '10:00', 'modele' => 'fp-produit', 'produit' => 'p1']]]);
check('un lot mal fait est refusé en entier (422) : vide, deux posts le même jour, plus de 9, un jour illisible — rien n’est créé', $c1 === 422 && $c2 === 422 && str_contains((string) $x2['error'], 'même jour')
    && $c3 === 422 && $c4 === 422 && $abPosts() === [], json_encode([$c1, $c2, $c3, $c4]));
// Le lot : les trois propositions, et tout ce qu'un écran pourrait ajouter de lui-même (un visuel, un texte, une autre boutique).
$abLot = array_map($abChamps, $abPr);
$abLot[0] += ['visual' => $vis, 'texte' => 'Texte venu de l’écran', 'shops' => ['5'], 'status' => 'Publié'];
$abLot[1]['remise'] = 70;
[$code, $abR] = $fr('POST', '/integration/franchise/posts', ['shop' => '4', 'propositions' => $abLot]);
$abNes = $abPosts();
usort($abNes, static fn ($a, $b) => strcmp($a['date'], $b['date']));
check('le lot est programmé : trois posts, chacun dit (id, statut, heure, titre), le quota de chaque semaine après', $code === 200 && $abR['programmes'] === 3 && count($abR['resultats']) === 3
    && array_column($abR['resultats'], 'ok') === [true, true, true] && array_column($abR['resultats'], 'statut') === ['Programmé', 'Programmé', 'Programmé'] && count($abNes) === 3
    && array_sum(array_column($abR['semaines'], 'utilises')) >= 3, json_encode([$code, $abR['error'] ?? $abR['resultats'] ?? null]));
check('isolation : des posts de franchisé, pour la boutique demandée seule (jamais celle glissée dans le corps), sur ses canaux', array_unique(array_map(static fn ($p) => json_encode([$p['origin'], $p['shops']]), $abNes)) === ['["franchise",["4"]]']
    && $abNes[0]['fb'] === true && str_starts_with((string) $abNes[0]['author'], 'Franchisé (Assistant IA) · '), json_encode(array_map(static fn ($p) => [$p['origin'], $p['shops'], $p['author']], $abNes)));
check('rien n’est pris de l’écran : le texte est celui du modèle, le visuel celui du serveur (pas celui envoyé), la remise envoyée (70 %) n’est pas une promotion', !str_contains((string) $abNes[0]['text'], 'Texte venu')
    && preg_match('#^uploads/\d{6}/[0-9a-f]{32}\.jpg$#', (string) $abNes[0]['img']) === 1 && ($abFich = (string) @file_get_contents(getenv('SOCIAL_UPLOADS_DIR') . '/' . substr((string) $abNes[0]['img'], strlen('uploads/')))) !== ''
    && $abFich !== base64_decode(substr($vis, strlen('data:image/png;base64,'))) && (getimagesizefromstring($abFich)[0] ?? 0) === 1080 && (getimagesizefromstring($abFich)[1] ?? 0) === 1350 && $abNes[0]['status'] === 'Programmé'
    && ($abNes[1]['promo'] ?? null) === null && $abNes[1]['template'] === 'fp-produit' && $abNes[0]['template'] === 'fp-produit', json_encode([substr((string) $abNes[0]['img'], 0, 30), $abNes[0]['text'], $abNes[1]['promo'] ?? null]));
[$code, $abR2] = $fr('POST', '/integration/franchise/posts', ['shop' => '4', 'propositions' => array_map($abChamps, $abPr)]);
check('rejoué (double clic, relance) : aucun post de plus, chacun dit « déjà programmé » avec son id', $code === 200 && $abR2['programmes'] === 0 && array_column($abR2['resultats'], 'deja') === [true, true, true]
    && array_column($abR2['resultats'], 'id') === array_column($abR['resultats'], 'id') && count($abPosts()) === 3, json_encode($abR2['resultats'] ?? $abR2));
// La relecture peut décaler l'heure entre deux envois (un post entré dans le délai minimal) : le même post, le même jour, n'est pas créé deux fois.
$abTard = array_map($abChamps, $abPr);
$abTard[0]['heure'] = ((string) $abTard[0]['heure']) === '17:30' ? '16:30' : '17:30';
[$code, $abR2b] = $fr('POST', '/integration/franchise/posts', ['shop' => '4', 'propositions' => $abTard]);
check('rejoué à une autre heure : toujours « déjà programmé », aucun post de plus', $code === 200 && $abR2b['programmes'] === 0 && array_column($abR2b['resultats'], 'deja') === [true, true, true]
    && array_column($abR2b['resultats'], 'id') === array_column($abR['resultats'], 'id') && count($abPosts()) === 3, json_encode($abR2b['resultats'] ?? $abR2b));
// Le visuel fixe d'un modèle est rangé en chemin du module : son aperçu sort en `data:`, que le cockpit sait montrer.
$abFixe = (string) $abNes[0]['img'];
check('l’aperçu d’un visuel fixe (chemin `uploads/…`) est lu ici et rendu en `data:` ; une adresse https et un chemin inconnu passent tels quels', preg_match('#^data:image/jpeg;base64,[A-Za-z0-9+/=]+$#', sfAbApercu($abFixe)) === 1
    && sfAbApercu('https://exemple.test/v.jpg') === 'https://exemple.test/v.jpg' && sfAbApercu('uploads/000000/absent.jpg') === 'uploads/000000/absent.jpg' && sfAbApercu('../../etc/passwd.png') === '../../etc/passwd.png', substr(sfAbApercu($abFixe), 0, 40));
// Un refus par post : la semaine de $abA n'a plus qu'une place ; deux posts de plus y sont demandés, avec un autre dans une semaine libre.
// Le jour de la frise p11 ($j5, programmée à 12:00 plus haut) est écarté : un post à 12:00 ce jour-là serait refusé par le
// verrou de la frise et non par la règle éprouvée ici (le test échouait les jours où $j5 tombait parmi les jours libres).
$abLibres = []; $abAutre = '';
foreach ($abParSem as $l => $js) {
    $js = array_values(array_diff($js, [$abA, $abB, $abC, $j5]));
    if ($abLibres === [] && count($js) >= 2) { $abLibres = [$js[0], $js[1]]; $abSemQ = $l; }
}
foreach ($abParSem as $l => $js) { if ($abLibres !== [] && $l !== $abSemQ && $abAutre === '' && ($js = array_values(array_diff($js, [$abA, $abB, $abC, $j5]))) !== []) { $abAutre = $js[0]; } }
if ($abLibres !== [] && $abAutre !== '') {
    sfReglesPut(array_merge(sfRegles(), ['quotaSemaine' => sfQuotaUtilise('4', $abLibres[0]) + 1]));
    $n0 = count($abPosts());
    [$code, $abR3] = $fr('POST', '/integration/franchise/posts', ['shop' => '4', 'propositions' => [
        ['jour' => $abLibres[0], 'heure' => '12:00', 'modele' => 'fp-produit', 'produit' => 'p1'], ['jour' => $abLibres[1], 'heure' => '12:00', 'modele' => 'fp-produit', 'produit' => 'p1'],
        ['jour' => $abAutre, 'heure' => '12:00', 'modele' => 'fp-produit', 'produit' => 'p999']]]);
    $r3 = $abR3['resultats'] ?? [];
    check('un post refusé par une règle est dit pour lui seul, les autres partent : le quota de la semaine, un produit hors catalogue', $code === 200 && $abR3['programmes'] === 1 && ($r3[0]['ok'] ?? null) === true
        && ($r3[1]['ok'] ?? null) === false && str_contains((string) $r3[1]['erreur'], 'Quota atteint') && ($r3[2]['ok'] ?? null) === false && str_contains((string) $r3[2]['erreur'], 'produit')
        && count($abPosts()) === $n0 + 1, json_encode($r3));
} else { check('un post refusé par une règle est dit pour lui seul (assez de jours ouverts dans la semaine)', false, json_encode($abParSem)); }
[$code, $abR4] = $fr('POST', '/integration/franchise/posts', ['shop' => '4', 'propositions' => [['jour' => $abC, 'heure' => '09:00', 'modele' => 'fp-trooper', 'texte' => 'libre'],
    ['jour' => date('Y-m-d'), 'heure' => '23:59', 'modele' => 'fp-produit', 'produit' => 'p1']]]);
check('le modèle à texte libre n’est pas ouvert à l’agent ; un jour trop proche est refusé par la règle du délai', $code === 200 && $abR4['programmes'] === 0 && str_contains((string) $abR4['resultats'][0]['erreur'], 'pas (ou plus) ouvert')
    && $abR4['resultats'][1]['ok'] === false && (string) $abR4['resultats'][1]['erreur'] !== '', json_encode($abR4['resultats'] ?? $abR4));
check('le journal du réseau dit qui : le franchisé, par l’Assistant IA', (int) Db::row("SELECT COUNT(*) n FROM mar_sa_activite WHERE qui LIKE 'Franchisé (Assistant IA) · %' AND quoi = 'Programmation'")['n'] >= 4);

echo "  « En faire un post » : une affiche de Troop déclinée en 4:5 (10/12/2026)\n";
// consultant_BO panel/src/assistant_affiche.php : le visuel pris chez Troop, le texte choisi par le franchisé, le jour.
sfReglesPut(array_merge(sfRegles(), ['quotaSemaine' => 9]));
[$code, $afCal] = $fr('GET', '/integration/franchise/calendrier', [], ['shop' => '4']);
$afLangs = $afCal['affiches']['langues'] ?? [];
check('le calendrier dit si « En faire un post » est ouvert : « Avec Trooper » ouvert, les langues de la Page, les canaux', $code === 200 && ($afCal['affiches']['ouvert'] ?? null) === true
    && $afLangs !== [] && ($afCal['affiches']['canaux'] ?? null) === ['fb' => true, 'ig' => false], json_encode($afCal['affiches'] ?? null));
$afImg = static function (int $l, int $h, string $type = 'png'): string {
    $g = imagecreatetruecolor($l, $h); imagefill($g, 0, 0, imagecolorallocate($g, 245, 239, 228));
    ob_start(); $type === 'png' ? imagepng($g) : imagejpeg($g, null, 85); $o = (string) ob_get_clean(); imagedestroy($g);
    return 'data:image/' . ($type === 'png' ? 'png' : 'jpeg') . ';base64,' . base64_encode($o);
};
$afJour = '';
// Au moins après-demain : demain à 11:00 peut tomber dans le délai du réseau (24 h) et partir à une autre heure (12/12/2026).
foreach ($afCal['calendrier']['jours'] as $j) { if ($j['ouvert'] && $j['jour'] > date('Y-m-d', strtotime('+1 day')) && !in_array($j['jour'], [$abA, $abB, $abC, $j5], true)) { $afJour = $j['jour']; break; } }
$afTexte = ['fr' => 'Nos bûches de fêtes sont arrivées : commandez la vôtre avant le 22 décembre.', 'nl' => 'Onze kerststammen zijn er: bestel de jouwe vóór 22 december.'];
$afCorps = ['shop' => '4', 'cle' => 'affiche:4242', 'jour' => $afJour, 'visuel' => $afImg(1080, 1350), 'texte' => $afTexte, 'titre' => 'Bûches de fêtes'];
$n0 = count($abPosts());
[$c1] = $fr('POST', '/integration/franchise/affiches', ['visuel' => $vis] + $afCorps);
[$c2] = $fr('POST', '/integration/franchise/affiches', ['visuel' => $afImg(1240, 1754)] + $afCorps);
[$c3] = $fr('POST', '/integration/franchise/affiches', ['cle' => '4242'] + $afCorps);
[$c4] = $fr('POST', '/integration/franchise/affiches', ['jour' => 'demain'] + $afCorps);
[$c5, $x5] = $fr('POST', '/integration/franchise/affiches', ['texte' => ['fr' => 'Commandez sur https://exemple.test', 'nl' => 'Bestel op https://exemple.test']] + $afCorps);
check('refusés (422), rien n’est créé : un visuel qui n’est pas une image 1080 × 1350 (l’affiche A elle-même), une clé ou un jour illisible, un lien dans le texte',
    $c1 === 422 && $c2 === 422 && $c3 === 422 && $c4 === 422 && $c5 === 422 && str_contains((string) $x5['error'], 'lien') && count($abPosts()) === $n0, json_encode([$c1, $c2, $c3, $c4, $c5]));
unset($_SERVER['HTTP_X_SERVICE_TOKEN']);
[$c1] = $fr('POST', '/integration/franchise/affiches', $afCorps);
$_SERVER['HTTP_X_SERVICE_TOKEN'] = 'JETON-SERVICE-TEST';
[$c2] = $fr('POST', '/integration/franchise/affiches', ['shop' => '999'] + $afCorps);
check('sans jeton de service : 401 ; une boutique hors du réseau : 404', $c1 === 401 && $c2 === 404 && count($abPosts()) === $n0, json_encode([$c1, $c2]));
[$code, $afR] = $fr('POST', '/integration/franchise/affiches', $afCorps + ['shops' => ['5'], 'status' => 'Publié', 'template' => 'fp-produit']);
$afP = $code === 200 ? socItem('posts', (string) $afR['id']) : null;
check('programmé : un post « Avec Trooper » de la boutique demandée, au jour choisi, à l’heure du réseau, avec le texte choisi', $code === 200 && $afR['ok'] === true && $afR['deja'] === false
    && $afR['statut'] === 'Programmé' && $afR['jour'] === $afJour && $afR['heure'] === '11:00' && $afP !== null && $afP['template'] === 'fp-trooper' && $afP['shops'] === ['4']
    && $afP['origin'] === 'franchise' && str_starts_with((string) $afP['author'], 'Franchisé (Assistant IA) · ') && ($afP['trooper']['proposition'] ?? '') === 'affiche:4242'
    && ($afP['trooper']['type'] ?? '') === 'affiche' && $afP['title'] === 'Bûches de fêtes' && in_array($afP['text'], [$afTexte['fr'], $afTexte['nl']], true) && $afR['semaine']['utilises'] >= 1,
    json_encode([$code, $afR, $afP ? array_diff_key($afP, ['img' => 1, 'media' => 1]) : null]));
$afFich = $afP ? (string) @file_get_contents(getenv('SOCIAL_UPLOADS_DIR') . '/' . substr((string) $afP['img'], strlen('uploads/'))) : '';
check('le visuel est celui de l’affiche, rangé tel quel (1080 × 1350) ; le lien est le webshop de la boutique, jamais un lien libre', $afFich !== '' && (getimagesizefromstring($afFich)[0] ?? 0) === 1080
    && (getimagesizefromstring($afFich)[1] ?? 0) === 1350 && ($afP['link'] ?? '') === '{webshop}', json_encode([substr((string) ($afP['img'] ?? ''), 0, 40), $afP['link'] ?? null]));
[$code, $afR2] = $fr('POST', '/integration/franchise/affiches', ['jour' => $abA] + $afCorps);
check('rejouée (double clic, relance), même à un autre jour : « déjà programmé », le même post, aucun de plus', $code === 200 && $afR2['deja'] === true && $afR2['id'] === $afR['id']
    && $afR2['jour'] === $afJour && count($abPosts()) === $n0 + 1, json_encode([$code, $afR2]));
[$code, $afR3] = $fr('POST', '/integration/franchise/affiches', ['cle' => 'affiche:4243', 'visuel' => $afImg(1080, 1350, 'jpeg')] + $afCorps);
check('une autre affiche, en JPEG, le même jour : un second post (la règle du réseau décide, pas la clé)', $code === 200 && $afR3['deja'] === false && $afR3['id'] !== $afR['id'], json_encode([$code, $afR3]));
$afTpl = socItem('ftemplates', 'fp-trooper');
socItemPut('ftemplates', array_merge($afTpl, ['active' => false]));
[, $afCal2] = $fr('GET', '/integration/franchise/calendrier', [], ['shop' => '4']);
[$c1, $x1] = $fr('POST', '/integration/franchise/affiches', ['cle' => 'affiche:4244'] + $afCorps);
socItemPut('ftemplates', $afTpl);
check('« Avec Trooper » fermé par le réseau : le calendrier le dit (le bouton disparaît), la route répond 403', ($afCal2['affiches']['ouvert'] ?? null) === false && $c1 === 403
    && str_contains((string) $x1['error'], 'fermé'), json_encode([$afCal2['affiches'] ?? null, $c1]));
echo "  « Publier en story » : le film au trait d’un magasin remis au réseau (01/01/2027)\n";
// consultant_BO panel/src/assistant_film.php : le magasin a fait son film au trait chez Troop (la régie l'a rendu) ;
// au clic du franchisé, le dashboard le remet ici. Le MP4 est repris CHEZ LA RÉGIE, versé dans la médiathèque de TF
// Buddy, et la story part en validation du franchiseur comme celles du siège : Sam valide chaque post un par un.
$flRendu = str_repeat('d4', 12);
$flRegieAvant = SocRegie::$transport; $flTfbAvant = Tfb::$transport; $flRegieLus = []; $flTfbEnvois = [];
SocRegie::$transport = static function (string $url) use (&$flRegieLus, $flRendu): array {
    $flRegieLus[] = $url;
    if (!preg_match('#^http://127\.0\.0\.1:8080/signage/stories/([a-f0-9]{24})\.(mp4|jpg)$#', $url, $m) || $m[1] !== $flRendu) { return [404, '']; }
    return $m[2] === 'jpg' ? [200, "\xFF\xD8\xFF\xE0" . str_repeat('j', 64)] : [200, "\x00\x00\x00\x18ftypisom" . str_repeat('v', 256)];
};
Tfb::$transport = static function (string $m, string $url, array $h, ?string $body) use (&$flTfbEnvois, $flTfbAvant): array {
    $p = (string) parse_url($url, PHP_URL_PATH);
    if ($m === 'POST' && $p === '/api/v1/admin/media-library') { $flTfbEnvois[] = json_decode((string) $body, true); return [200, json_encode(['data' => ['id' => 5151]])]; }
    return $flTfbAvant($m, $url, $h, $body);
};
$flCorps = ['shop' => '4', 'cle' => 'film:77', 'video' => 'https://185.180.206.46/signage/stories/' . $flRendu . '.mp4',
    'titre' => 'La galette est là', 'phrase' => 'À emporter dès vendredi.', 'duree' => 8.0, 'largeur' => 1080, 'hauteur' => 1920];
$flPosts = static fn (): array => array_values(array_filter(socItems('posts'), static fn ($p) => ($p['filmDe'] ?? '') === 'magasin'));
[$c1] = $fr('POST', '/integration/franchise/films', ['cle' => '77'] + $flCorps);
[$c2] = $fr('POST', '/integration/franchise/films', ['video' => 'https://185.180.206.46/signage/stories/' . $flRendu . '.mov'] + $flCorps);
[$c3] = $fr('POST', '/integration/franchise/films', ['video' => 'https://ailleurs.test/film.mp4'] + $flCorps);
[$c4, $x4] = $fr('POST', '/integration/franchise/films', ['duree' => 90] + $flCorps);
check('refusés (422), rien n’est créé : une clé illisible, une vidéo qui n’est pas une story rendue par la régie, une durée hors des bornes de Meta',
    $c1 === 422 && $c2 === 422 && $c3 === 422 && $c4 === 422 && str_contains((string) $x4['error'], 'secondes') && $flPosts() === [] && $flTfbEnvois === [],
    json_encode([$c1, $c2, $c3, $c4, count($flTfbEnvois)]));
unset($_SERVER['HTTP_X_SERVICE_TOKEN']);
[$c1] = $fr('POST', '/integration/franchise/films', $flCorps);
$_SERVER['HTTP_X_SERVICE_TOKEN'] = 'JETON-SERVICE-TEST';
[$c2] = $fr('POST', '/integration/franchise/films', ['shop' => '999'] + $flCorps);
check('sans jeton de service : 401 ; une boutique hors du réseau : 404', $c1 === 401 && $c2 === 404 && $flPosts() === [], json_encode([$c1, $c2]));
[$code, $flR] = $fr('POST', '/integration/franchise/films', $flCorps + ['status' => 'Publié', 'shops' => ['5'], 'storyTfbId' => 1]);
$flP = $code === 200 ? socItem('posts', (string) $flR['id']) : null;
$flVal = $flP ? Db::row('SELECT * FROM mar_sa_validation WHERE content_id = ?', [(string) $flR['id']]) : null;
check('la story part « À valider » : le magasin qui l’a demandée, Facebook seul (Instagram reste au siège), sans boost, rien dans la file',
    $code === 200 && ($flR['ok'] ?? null) === true && ($flR['deja'] ?? null) === false && ($flR['statut'] ?? '') === 'À valider' && $flP !== null
    && $flP['status'] === 'À valider' && $flP['type'] === 'Story' && $flP['shops'] === ['4'] && $flP['fb'] === true && $flP['ig'] === false
    && $flP['origine'] === 'cm' && $flP['story'] === 'seule' && (int) $flP['boost'] === 0 && $flP['title'] === 'Story · La galette est là'
    && ($flP['source'] ?? '') === 'film_trait' && ($flP['filmCle'] ?? '') === 'film:77' && (float) $flP['duree'] === 8.0,
    json_encode([$code, $flR, $flP ? array_diff_key($flP, ['img' => 1, 'media' => 1, 'storyVideo' => 1, 'storyImg' => 1]) : null]));
check('sa validation attend le franchiseur, pour l’heure prévue, demandée au nom du magasin', $flVal !== null && $flVal['statut'] === 'en_attente'
    && str_starts_with((string) $flVal['demandee_par'], 'Magasin ') && substr((string) $flVal['echeance'], 0, 16) === ($flR['quand'] ?? '')
    && (int) $flVal['boost_centimes'] === 0, json_encode($flVal));
$flCh = [];
foreach ((array) ($flTfbEnvois[0]['champs'] ?? []) as [$k, $v]) { $flCh[(string) $k] = (string) $v; }
$flFi = (array) ($flTfbEnvois[0]['fichiers'] ?? []);
check('son MP4 est repris CHEZ LA RÉGIE (jamais l’adresse reçue) et versé dans la médiathèque de TF Buddy, avec son image', count($flTfbEnvois) === 1
    && ($flCh['category'] ?? '') === SOC_STORY_TFB_CATEGORIE && ($flCh['video_width'] ?? '') === '1080' && ($flCh['video_height'] ?? '') === '1920'
    && str_contains((string) ($flCh['title'] ?? ''), 'La galette est là') && ($flFi['file']['type'] ?? '') === 'video/mp4' && ($flFi['poster']['type'] ?? '') === 'image/jpeg'
    && (int) ($flP['storyTfbId'] ?? 0) === 5151 && ($flP['storyRendu'] ?? '') === $flRendu
    && $flRegieLus === ['http://127.0.0.1:8080/signage/stories/' . $flRendu . '.mp4', 'http://127.0.0.1:8080/signage/stories/' . $flRendu . '.jpg'],
    json_encode([count($flTfbEnvois), $flCh, array_keys($flFi), $flP['storyTfbId'] ?? null]));
[$code, $flR2] = $fr('POST', '/integration/franchise/films', $flCorps);
check('rejouée (double clic, relance) : « déjà envoyée », le même post, aucun versement de plus', $code === 200 && ($flR2['deja'] ?? null) === true
    && $flR2['id'] === $flR['id'] && count($flPosts()) === 1 && count($flTfbEnvois) === 1, json_encode([$code, $flR2, count($flTfbEnvois)]));
$flTpl = socItem('ftemplates', 'fp-trooper');
socItemPut('ftemplates', array_merge($flTpl, ['active' => false]));
[$c1, $x1] = $fr('POST', '/integration/franchise/films', ['cle' => 'film:78'] + $flCorps);
socItemPut('ftemplates', $flTpl);
check('« Avec Trooper » fermé par le réseau : la story ne part pas (403), rien n’est versé', $c1 === 403 && str_contains((string) $x1['error'], 'fermé')
    && count($flPosts()) === 1 && count($flTfbEnvois) === 1, json_encode([$c1, $x1]));
SocRegie::$transport = $flRegieAvant; Tfb::$transport = $flTfbAvant;

echo "  Le message du magasin, écrit par Trooper dans le cadre (16/12/2026)\n";
// consultant_BO panel/src/assistant_annonce.php : le cadre lu ici, Trooper écrit, la charte du réseau relit, puis ici.
$anProd = array_values(array_filter(sfCatalogue('4'), static fn ($p) => !empty($p['apiId'])))[0] ?? null;
$anPromosAvant = promosFixeLu();
promosFixe(['le' => time(), 'items' => [['id' => 9201, 'type' => 'remise', 'nom' => 'Précommande', 'libelle' => '−0,50 € en précommande', 'court' => '−0,50 €',
    'du' => null, 'au' => date('Y-m-d', strtotime('+20 days')), 'tous' => true, 'shops' => [], 'produits' => [(int) ($anProd['apiId'] ?? 0)], 'categories' => []]]]);
[$code, $anC] = $fr('POST', '/integration/franchise/annonces', ['shop' => '4', 'etape' => 'cadre', 'message' => 'La promo de précommande, et des dégustations en magasin tout le mois.']);
$anPr = $anC['promotions'][0] ?? [];
check('le cadre du magasin : la promotion de TF Buddy (sa fin, ses produits), ses produits au prix de la boutique, la fiche du magasin, ses langues',
    $code === 200 && $anProd !== null && ($anPr['id'] ?? '') === '9201' && in_array((string) $anProd['id'], (array) ($anPr['produits'] ?? []), true)
    && str_contains((string) ($anPr['quand'] ?? ''), 'jusqu’au') && in_array((string) $anProd['id'], array_column($anC['produits'] ?? [], 'id'), true)
    && ($anC['magasin']['nom'] ?? '') !== '' && $anC['langues'] !== [] && ($anC['ouvert'] ?? null) === true, json_encode([$code, $anC]));
$anCa = array_values(array_filter((array) ($anC['campagnes'] ?? []), static fn ($c) => ($c['nom'] ?? '') === 'Automne'))[0] ?? [];
check('le cadre porte le message de la campagne pour le community manager : ce qu’il faut dire, ce qu’il ne faut pas dire (voie 4)',
    ($anCa['dire'] ?? '') === 'Précommandez avant le 20/12 : −5 €. Dégustation en boutique le week-end à 11 h.' && str_contains((string) ($anCa['eviter'] ?? ''), 'fait maison')
    && ($anCa['enCours'] ?? null) === true, json_encode($anC['campagnes'] ?? null));
check('le cadre porte les promotions de TF Buddy reliées à la campagne (nom et résumé ; une sans nom écartée)',
    ($anCa['promotions'] ?? null) === [['nom' => 'Pré Commande Galette des Rois', 'detail' => '−5 €, automatique en caisse, tous les jours 6 h–18 h, du 01/11/2026 au 20/12/2026, tout le réseau']],
    json_encode($anCa['promotions'] ?? null, JSON_UNESCAPED_UNICODE));
$anPermis = sfAnNombres(sfAnCampagnesDire('4'));
check('les montants du message de la campagne sont permis au post ; un autre, non', sfAnTexteRefus('Précommandez : −5 € sur la galette.', $anPermis) === null
    && sfAnTexteRefus('Galette à −30 % !', $anPermis) !== null && sfAnCampagnesDire('999') === '', json_encode($anPermis));
check('les heures et les dates des promotions reliées sont permises au post', sfAnTexteRefus('Galette −5 € jusqu’au 20/12, de 6 h à 18 h.', $anPermis) === null, json_encode($anPermis));
[$code, $anA] = $fr('POST', '/integration/franchise/annonces', ['shop' => '4', 'etape' => 'apercu', 'produit' => (string) $anProd['id'], 'promotion' => 9201]);
check('l’aperçu du post : le visuel dessiné ici (le produit et sa promotion), réduit', $code === 200 && str_starts_with((string) ($anA['image'] ?? ''), 'data:image/') && $anA['erreurs'] === [],
    json_encode([$code, array_diff_key($anA, ['image' => 1])]));
// La phrase de l'image dans trois mises en page (16/12/2026, maquette consultant_BO panel/docs/maquettes/cm-message-visuel).
$anPh = ['shop' => '4', 'etape' => 'apercu', 'produit' => (string) $anProd['id'], 'promotion' => 9201, 'titre' => 'Nos galettes sont là dès vendredi', 'bandeau' => 'Dès vendredi'];
[$code, $anA3] = $fr('POST', '/integration/franchise/annonces', $anPh);
$anIm = (array) ($anA3['images'] ?? []);
check('avec la phrase de Trooper : trois aperçus (Vitrine, Le mot du boulanger, Le rendez-vous), la Vitrine en premier ; sans elle, une seule image',
    $code === 200 && array_keys($anIm) === ['vitrine', 'mot', 'rdv'] && count(array_filter($anIm, static fn ($x) => str_starts_with((string) $x, 'data:image/'))) === 3
    && ($anA3['image'] ?? '') === $anIm['vitrine'] && ($anA3['mises'] ?? null) === ['vitrine', 'mot', 'rdv'] && $anIm['vitrine'] !== $anIm['mot']
    && !isset($anA['images']), json_encode([$code, array_keys($anIm), $anA3['mises'] ?? null, $anA3['erreurs'] ?? null]));
[$c1, $x1] = $fr('POST', '/integration/franchise/annonces', ['titre' => 'Nos galettes à 5 €'] + $anPh);
[$c2] = $fr('POST', '/integration/franchise/annonces', ['bandeau' => 'www.atelierby.be'] + $anPh);
[$c3] = $fr('POST', '/integration/franchise/annonces', ['titre' => str_repeat('galette ', 8)] + $anPh);
[$c4] = $fr('POST', '/integration/franchise/annonces', ['bandeau' => '#galette'] + $anPh);
check('la phrase de l’image relue : ni prix, ni lien, ni hashtag, 60 caractères (422)', $c1 === 422 && str_contains((string) ($x1['error'] ?? ''), 'image') && $c2 === 422 && $c3 === 422 && $c4 === 422,
    json_encode([$c1, $x1['error'] ?? null, $c2, $c3, $c4]));
check('Le mot du boulanger : « » » ne reste jamais seul sur sa ligne', socVaMotLignes('Nos bûches sont en magasin dès vendredi', 76, 860) !== []
    && end(socVaMotLignes('Nos bûches sont en magasin dès vendredi', 76, 860)) !== '»' && end(socVaMotLignes('Nos bûches sont en magasin dès vendredi', 76, 860)) !== '',
    json_encode(socVaMotLignes('Nos bûches sont en magasin dès vendredi', 76, 860)));
check('le nom court du produit, pour l’accroche : avant « - »', socVaNomCourt('Bûche Chocolat - 4/6 personnes') === 'Bûche Chocolat' && socVaNomCourt('Galette Frangipane') === 'Galette Frangipane'
    && socVaNomCourt('Bûche – Praliné') === 'Bûche', socVaNomCourt('Bûche Chocolat - 4/6 personnes'));
[$c1] = $fr('POST', '/integration/franchise/annonces', ['shop' => '4', 'etape' => 'apercu', 'produit' => 'p999999']);
[$c2] = $fr('POST', '/integration/franchise/annonces', ['shop' => '4', 'etape' => 'apercu', 'produit' => (string) $anProd['id'], 'promotion' => 9999]);
[$c3] = $fr('POST', '/integration/franchise/annonces', ['shop' => '4', 'etape' => 'rien']);
check('un produit hors du catalogue, une promotion inconnue, une étape illisible : 422', $c1 === 422 && $c2 === 422 && $c3 === 422, json_encode([$c1, $c2, $c3]));
$anJour = '';
foreach ($afCal['calendrier']['jours'] as $j) { if ($j['ouvert'] && $j['jour'] > date('Y-m-d', strtotime('+1 day')) && $j['jour'] !== $afJour) { $anJour = $j['jour']; break; } }
$anTexte = ['fr' => 'Précommandez votre galette : −0,50 € jusqu’au 20 décembre. Dégustations chez nous tout le mois.', 'nl' => 'Bestel vooraf: −0,50 € tot 20 december. Proeverijen bij ons de hele maand.'];
$anCorps = ['shop' => '4', 'etape' => 'programmer', 'cle' => 'annonce:77', 'jour' => $anJour, 'produit' => (string) $anProd['id'], 'promotion' => 9201,
    'titre' => 'La galette en précommande', 'texte' => $anTexte, 'charte' => ['statut' => 'conforme', 'version' => 'v1']];
$n0 = count($abPosts());
[$c1, $x1] = $fr('POST', '/integration/franchise/annonces', ['charte' => ['statut' => 'bloque', 'version' => 'v1'], 'promotion' => 9999] + $anCorps);
[$c2, $x2] = $fr('POST', '/integration/franchise/annonces', ['texte' => ['fr' => 'Galette à −30 % !', 'nl' => 'Galette −30 %!']] + $anCorps);
[$c3, $x3] = $fr('POST', '/integration/franchise/annonces', ['texte' => ['fr' => 'Voir https://exemple.test', 'nl' => 'Zie https://exemple.test']] + $anCorps);
[$c4] = $fr('POST', '/integration/franchise/annonces', ['cle' => 'affiche:77'] + $anCorps);
[$c5] = $fr('POST', '/integration/franchise/annonces', ['promotion' => 9999] + $anCorps);
[$c6] = $fr('POST', '/integration/franchise/annonces', ['mise' => 'selection'] + $anCorps);
[$c7] = $fr('POST', '/integration/franchise/annonces', ['titre' => 'La galette à −30 %'] + $anCorps);
check('refusés, rien n’est créé : une charte « bloque » n’est plus la raison (17/12/2026, pour information : la promotion inconnue, 422), un montant qui n’est pas dans les faits, un lien, une clé illisible, une promotion inconnue, une mise en page hors des trois, un prix dans la phrase de l’image (422)',
    $c1 === 422 && !str_contains((string) ($x1['error'] ?? ''), 'charte') && $c2 === 422 && str_contains((string) $x2['error'], '30') && $c3 === 422 && str_contains((string) $x3['error'], 'lien') && $c4 === 422 && $c5 === 422
    && $c6 === 422 && $c7 === 422 && count($abPosts()) === $n0, json_encode([$c1, $c2, $x2['error'] ?? null, $c3, $c4, $c5, $c6, $c7]));
[$code, $anR] = $fr('POST', '/integration/franchise/annonces', ['charte' => ['statut' => 'a_corriger', 'version' => 'v1']] + $anCorps + ['mise' => 'mot', 'bandeau' => 'Dès vendredi', 'visual' => 'data:image/png;base64,AAAA', 'shops' => ['5'], 'template' => 'fp-produit']);
$anP = $code === 200 ? socItem('posts', (string) $anR['id']) : null;
check('programmé : un post « Avec Trooper » de la boutique, son produit, sa promotion de TF Buddy, le texte de Trooper, la clé de l’annonce',
    $code === 200 && $anR['deja'] === false && $anP !== null && $anP['template'] === 'fp-trooper' && $anP['shops'] === ['4'] && ($anP['product'] ?? '') === (string) $anProd['id']
    && ($anP['fields']['offre'] ?? '') === 'promotion:9201' && ($anP['trooper']['proposition'] ?? '') === 'annonce:77' && ($anP['trooper']['type'] ?? '') === 'annonce'
    && $anP['title'] === 'La galette en précommande' && (str_contains((string) $anP['text'], 'galette') || str_contains((string) $anP['text'], 'Bestel'))
    && ($anP['trooper']['mise'] ?? '') === 'mot' && ($anP['trooper']['charteStatut'] ?? '') === 'a_corriger' && ($anP['trooper']['charte'] ?? '') === 'v1',
    json_encode([$code, $anR, $anP ? array_diff_key($anP, ['img' => 1, 'media' => 1]) : null]));
$anFich = $anP ? (string) @file_get_contents(getenv('SOCIAL_UPLOADS_DIR') . '/' . substr((string) $anP['img'], strlen('uploads/'))) : '';
check('le visuel est dessiné ici, pas celui envoyé', $anFich !== '' && (getimagesizefromstring($anFich)[0] ?? 0) >= 1000, substr((string) ($anP['img'] ?? ''), 0, 60));
[$code, $anR2] = $fr('POST', '/integration/franchise/annonces', $anCorps);
check('rejouée : « déjà programmé », le même post, aucun de plus', $code === 200 && $anR2['deja'] === true && $anR2['id'] === $anR['id'] && count($abPosts()) === $n0 + 1, json_encode([$code, $anR2]));
promosFixe($anPromosAvant);
foreach ($abPosts() as $p) { socItemDelete('posts', (string) $p['id']); socUnqueue((string) $p['id']); }
Db::exec("DELETE FROM mar_sa_activite WHERE qui LIKE 'Franchisé (Assistant IA) · %'");
TroopCm::$transport = null;
sfReglesPut($abRegAvant);
unset($_SERVER['HTTP_X_SERVICE_TOKEN']);
$appels = [];
$lf['status'] = 'Archivé';
socStateSave(['changes' => ['leadforms' => ['upsert' => [$lf]]]]);
check('archivage → status=ARCHIVED chez Meta', count(array_filter($appels, static fn ($a) => ($a[2]['status'] ?? '') === 'ARCHIVED')) === 2);

echo "Retour sur campagne\n";
socResultsSync();
$res = socResults();
$h = $res['bo-1']['4'] ?? [];
check('dépense Meta par boutique', (float) ($h['spend'] ?? 0) === 81.0, json_encode($h));
check('CA campagne lu dans la caisse (7 jours × 25 €)', (float) ($h['caCamp'] ?? 0) === 175.0, (string) ($h['caCamp'] ?? 'null'));
check('référence = moyenne des 6 semaines précédentes (7 × 10 €)', (float) ($h['caRef'] ?? 0) === 70.0, (string) ($h['caRef'] ?? 'null'));
check('Wavre sans vente : motif affiché', isset($res['bo-1']['5']['noSales']));
check('résultat en colonnes', Db::row("SELECT ca_campagne FROM mar_sa_resultat WHERE campagne_id = 'bo-1' AND shop_id = '4'")['ca_campagne'] === '175.00');

echo "Marque et audit de l'API\n";
socStateSave(['meta' => ['ids' => ['marque' => ['page_id' => '999', 'ad_account_id' => 'act_7777']]]]);
check('identifiants Meta de la marque enregistrés', socBrand()['ids']['page_id'] === '999');
check('compte publicitaire réseau = celui de la marque', socStateGet()['meta']['networkAccount'] === 'act_7777');
$aud = socAuditRun();
$st = [];
foreach (socAuditGet()['routes'] as $r) { $st[$r['chemin']] = $r['statut']; }
check('audit : routes GET seulement (POST ignorée)', !isset($st['/api/v1/shops/{id}/x']) && count($st) === 9, json_encode($st));
check('audit : 500 « validation » rejoué avec une période → fonctionne', ($st['/api/v1/consultant/shops/sales-kpis'] ?? '') === 'ok');
check('audit : /public/shops fonctionne sans compte', ($st['/api/v1/public/shops'] ?? '') === 'ok');
check('audit : paramètre boutique deviné', ($st['/api/v1/shops/{id}'] ?? '') === 'ok' && ($st['/api/v1/franchisee-shop/{id}/transactions/{date}'] ?? '') === 'ok');
check('audit : réalm consultant', ($st['/api/v1/consultant/shops'] ?? '') === 'ok');
check('audit : refus, erreur, non testée', ($st['/api/v1/products'] ?? '') === 'refuse' && ($st['/api/v1/broken'] ?? '') === 'erreur' && ($st['/api/v1/recipes/{param1}'] ?? '') === 'non_teste');
check('audit : résumé en base', ($aud['ok'] ?? 0) === 6 && socSetting('tfb_audit')['total'] === 9, json_encode($aud));

echo "Catalogue et ventes depuis l'API\n";
$cat = socApiCatalogue(true);
$ids = array_column($cat, 'id');
check('catalogue API : produits actifs hors B2B + gammes actives', $ids === ['g14', 'p1'], json_encode($ids));
check('catalogue API : prix et nom NL', ($cat[1]['price'] ?? '') === '4,20' && ($cat[1]['nameNl'] ?? '') === 'Krokante brioche');
check('catalogue API : gamme sans emoji', ($cat[0]['name'] ?? '') === 'Gamme Automne');
check('catalogue des écrans = celui de l’API', array_column(socStateGet()['catalogue'], 'id') === ['g14', 'p1']);
putenv('SOCIAL_TFB_VENTES=1');
[$v] = socVentesApi('5', ['Brioche croustillante'], date('Y-m-d', strtotime('-6 days')), date('Y-m-d'));
check('ventes API : CA campagne / référence (6 semaines)', ($v['caCamp'] ?? 0) == 210.0 && ($v['caRef'] ?? 0) == 126.0 && ($v['qCamp'] ?? 0) == 50.0, json_encode($v));
check('ventes API : tickets de la boutique', ($v['tCamp'] ?? 0) === 300 && ($v['tRef'] ?? 0) === 200);
socResultsSync('bo-1');
check('retour sur campagne : l’API prime sur la base', (socResults()['bo-1']['4']['source'] ?? '') === 'API TFBuddy', json_encode(socResults()['bo-1']['4'] ?? null));
putenv('SOCIAL_TFB_VENTES');

echo "Clés Meta : App ID et vérification du token\n";
socSettingPut('meta_app_id', '424242', false); socSettingPut('meta_app_secret', 'SECRET', true);
$info = Meta::verifierJeton();
check('debug_token : valide, expiration, permissions', ($info['valide'] ?? false) && ($info['expire'] ?? '') === '2027-01-01' && in_array('pages_manage_posts', $info['scopes'] ?? [], true), json_encode($info));
check('debug_token appelé avec le jeton d’application', ($appelsVers('#^debug_token$#')[0][2]['access_token'] ?? '') === '424242|SECRET');
check('état Meta : App ID et token exposés sans secret', Meta::statut()['appId'] === '424242' && !str_contains(json_encode(Meta::statut()), 'SECRET'));
$GLOBALS['SOC_BODY'] = ['base' => 'https://pirate.example.com/api/v1', 'adminPhone' => '0470'];
socRoute('POST', '/parametres/tfb');
check('adresse de l’API refusée hors tfbuddy.com (les mots de passe n’y partent pas)', Tfb::base() === 'https://atelierby.tfbuddy.com/api/v1', Tfb::base());
$GLOBALS['SOC_BODY'] = ['base' => 'https://demo.tfbuddy.com/api/v1'];
socRoute('POST', '/parametres/tfb');
check('adresse de l’API acceptée sur tfbuddy.com', Tfb::base() === 'https://demo.tfbuddy.com/api/v1');
socSettingPut('tfb_base', 'https://atelierby.tfbuddy.com/api/v1', false);
unset($GLOBALS['SOC_BODY']);

echo "Portefeuille Business Manager\n";
$pf = socPortefeuilleRafraichir();
$pb = array_column($pf['pages'], 'boutique', 'id');
check('portefeuille : business trouvé par le System User', $pf['business']['id'] === '900');
check('portefeuille : Pages rapprochées (ville → boutique, nom seul → marque)', ($pb['111'] ?? '') === '4' && ($pb['222'] ?? '') === '5' && ($pb['999'] ?? '') === 'marque', json_encode($pb));
check('portefeuille : lecture refusée signalée, le reste lu', count($pf['erreurs']) === 1 && count($pf['comptes']) === 3);
check('portefeuille : Instagram rattaché à sa Page', ($pf['instagram'][0]['boutique'] ?? '') === '4');
socShopPut('5', ['ids' => ['page_id' => '', 'ad_account_id' => '', 'instagram_user_id' => '', 'pixel_id' => '']]);
socShopPut('marque', ['ids' => ['page_id' => '', 'ad_account_id' => '', 'instagram_user_id' => '', 'pixel_id' => '']]);
socSettingPut('meta_compte_reseau', '', false);  // l'ancien compte réseau saisi à la main compterait comme rempli
$ap = socPortefeuilleAppliquer(false);
check('appliquer : champs vides remplis, compte inactif ignoré', socShop('5')['ids']['page_id'] === '222' && socShop('5')['ids']['ad_account_id'] === '' && socShop('5')['ids']['pixel_id'] === '880112', json_encode(socShop('5')['ids']));
check('appliquer : la marque reçoit sa Page et le compte réseau', socBrand()['ids']['page_id'] === '999' && socBrand()['ids']['ad_account_id'] === 'act_2000', json_encode(socBrand()['ids']));
check('appliquer : un champ déjà rempli n’est pas écrasé', socShop('4')['ids']['ad_account_id'] === 'act_1001');
socPortefeuilleAppliquer(true);
check('tout remplacer : écrase', socShop('4')['ids']['ad_account_id'] === 'act_2001');

echo "Identifiants Meta : mise à jour automatique\n";
socShopPut('5', ['ids' => ['page_id' => '', 'ad_account_id' => '', 'instagram_user_id' => '', 'pixel_id' => '']]);
$journalAvant = (int) Db::row("SELECT COUNT(*) n FROM mar_sa_activite WHERE detail LIKE 'Portefeuille Meta relu%'")['n'];
$r = socIdsAuto();
check('auto (cron) : identifiants vides remplis depuis le portefeuille', ($r['ok'] ?? false) && socShop('5')['ids']['page_id'] === '222' && socShop('5')['ids']['pixel_id'] === '880112'
    && socShop('4')['ids']['ad_account_id'] === 'act_2001', json_encode($r));
check('auto : pas relancé avant la fréquence choisie (1 h)', isset(socIdsAuto()['ignore']));
$r2 = socIdsAuto(true);
check('auto : rien de nouveau → journal silencieux', ($r2['ok'] ?? false) && $r2['appliques'] === []
    && (int) Db::row("SELECT COUNT(*) n FROM mar_sa_activite WHERE detail LIKE 'Portefeuille Meta relu%'")['n'] === $journalAvant);
socShopPut('5', ['ids' => array_merge(socShop('5')['ids'], ['page_id' => '777'])]);
socIdsAutoPut(['actif' => true, 'ecraser' => true, 'frequence' => 6]);
socIdsAuto(true);
check('auto « remplacer les saisies » : la valeur manuelle est remplacée par le portefeuille', socShop('5')['ids']['page_id'] === '222');
socIdsAutoPut(['actif' => false]);
check('auto désactivé : le cron ne fait rien', (socIdsAuto()['ignore'] ?? '') === 'désactivé');
socIdsAutoPut(['actif' => true, 'ecraser' => false, 'frequence' => 1]);
socShopPut('5', ['ids' => ['page_id' => '', 'ad_account_id' => '', 'instagram_user_id' => '', 'pixel_id' => '']]);
$GLOBALS['SOC_BODY'] = ['systemToken' => 'TOK-NOUVEAU'];
[$code, $b] = socRoute('POST', '/parametres/cles');
unset($GLOBALS['SOC_BODY']);
check('nouveau token enregistré : identifiants relus tout de suite', $code === 200 && ($b['ids']['ok'] ?? false) && socShop('5')['ids']['page_id'] === '222');
[$code, $b] = socRoute('GET', '/meta/ids/auto');
check('GET /meta/ids/auto : réglages et dernier passage', $code === 200 && $b['config']['frequence'] === 1 && !empty($b['dernier']['le']));

echo "Campagnes existantes chez Meta : récupération\n";
$modCid = (string) Db::row("SELECT campaign_id FROM mar_sa_meta_objet WHERE kind = 'ad' AND campaign_id IS NOT NULL ORDER BY id LIMIT 1")['campaign_id'];
$j = static fn (int $d) => date('Y-m-d', strtotime(($d >= 0 ? '+' : '') . $d . ' days')) . 'T08:00:00+0200';
$GLOBALS['META_EXISTANT'] = [
    'campaigns' => [
        ['id' => '7001', 'name' => 'Promo hiver Halle', 'objective' => 'OUTCOME_TRAFFIC', 'effective_status' => 'ACTIVE', 'daily_budget' => '1500', 'spend_cap' => '30000', 'start_time' => $j(-5)],
        ['id' => '7002', 'name' => 'Notoriété réseau', 'objective' => 'OUTCOME_AWARENESS', 'effective_status' => 'PAUSED', 'lifetime_budget' => '50000', 'start_time' => $j(-30), 'stop_time' => $j(10)],
        ['id' => '7003', 'name' => 'Brouillon', 'objective' => 'OUTCOME_SALES', 'effective_status' => 'PAUSED', 'start_time' => '1970-01-01T00:59:59+0100', 'created_time' => $j(-1)],
        ['id' => $modCid, 'name' => 'Créée par le module', 'objective' => 'OUTCOME_TRAFFIC', 'effective_status' => 'ACTIVE', 'start_time' => $j(-2)],
    ],
    'adsets' => [
        ['id' => '7101', 'campaign_id' => '7001', 'name' => 'Halle 8 km', 'effective_status' => 'ACTIVE', 'start_time' => $j(-5),
         'targeting' => ['geo_locations' => ['custom_locations' => [['latitude' => 50.7, 'longitude' => 4.2, 'radius' => 8, 'distance_unit' => 'kilometer']]]]],
        ['id' => '7102', 'campaign_id' => '7002', 'name' => 'Réseau', 'effective_status' => 'PAUSED', 'start_time' => $j(-30), 'end_time' => $j(10)],
    ],
    'ads' => [
        ['id' => '7201', 'campaign_id' => '7001', 'adset_id' => '7101', 'name' => 'Visuel A', 'effective_status' => 'ACTIVE', 'creative' => ['id' => '7301', 'actor_id' => '111', 'thumbnail_url' => 'https://cdn.fb/t7201.jpg']],
        ['id' => '7202', 'campaign_id' => '7002', 'adset_id' => '7102', 'name' => 'Halle', 'effective_status' => 'CAMPAIGN_PAUSED', 'creative' => ['id' => '7302', 'effective_object_story_id' => '111_55']],
        ['id' => '7203', 'campaign_id' => '7002', 'adset_id' => '7102', 'name' => 'Wavre', 'effective_status' => 'CAMPAIGN_PAUSED', 'creative' => ['id' => '7303', 'actor_id' => '222']],
    ],
    'insights' => [['campaign_id' => '7001', 'spend' => '42.10', 'impressions' => '5000', 'reach' => '3000', 'clicks' => '120', 'ctr' => '2.4', 'cpc' => '0.35', 'cpm' => '8.42',
        'frequency' => '1.66', 'actions' => [['action_type' => 'post_engagement', 'value' => '300']]]],
];
socShopPut('5', ['ids' => array_merge(socShop('5')['ids'], ['page_id' => '222'])]);
$appels = [];
[$code, $b] = socRoute('POST', '/meta/campagnes/rafraichir');
$m1 = socItem('ads', 'meta-7001'); $m2 = socItem('ads', 'meta-7002');
$m3 = socItem('ads', 'meta-7003');
check('récupération : 3 campagnes importées, celle du module ignorée', $code === 200 && $b['import']['importees'] === 3 && $m1 && $m2 && socItem('ads', 'meta-' . $modCid) === null, json_encode($b['import'] ?? null));
check('campagne Halle : boutique par la Page, budget quotidien, plafond, dépense, rayon', $m1['origin'] === 'meta' && $m1['shops'] === ['4'] && $m1['scope'] === 'boutique'
    && $m1['budgetType'] === 'quotidien' && $m1['budget'] == 15 && $m1['cap'] == 300 && $m1['spent'] == 42.1 && $m1['status'] === 'Active' && $m1['radius'] == 8 && $m1['end'] === null, json_encode($m1));
check('campagne Halle : statistiques et vignette', $m1['insights']['impressions'] === 5000 && $m1['insights']['ctr'] == 0.024 && $m1['insights']['engagement'] === 300 && $m1['thumb'] === 'https://cdn.fb/t7201.jpg'
    && str_contains($m1['lienMeta'], 'act=2001&selected_campaign_ids=7001'));
check('campagne réseau : deux boutiques (Page de la créa / du post), budget total, en pause, fin', $m2['scope'] === 'reseau' && count($m2['shops']) === 2 && $m2['budgetType'] === 'total'
    && $m2['budget'] == 500 && $m2['status'] === 'En pause' && $m2['end'] === date('Y-m-d', strtotime('+10 days')) && $m2['objective'] === 'Notoriété', json_encode($m2));
$objs = socMetaObjects('ad', 'meta-7002');
check('objets Meta : une ligne par pub, avec sa boutique (Retour sur campagne)', count($objs) === 2 && array_column($objs, 'shop_id') === ['4', '5'] && $objs[0]['campaign_id'] === '7002');
check('les pubs importées ne sont pas relues pub par pub', !array_filter($appels, static fn ($a) => $a[0] === 'GET' && in_array($a[1], ['7201', '7201/insights'], true)));
check('brouillon sans date (1970 chez Meta) : daté de sa création', $m3['start'] === date('Y-m-d', strtotime('-1 day')) && $m3['end'] === null && $m3['budget'] == 0, json_encode($m3));
check('compte rendu gardé et rendu dans l’état', (socStateGet()['metaImport']['importees'] ?? null) === 3);
// Devise et minimums des comptes (assistant « Nouvelle publicité ») : lus chez Meta, gardés 12 h, rendus dans l'état.
$minLus = static fn (array $ap) => count(array_filter($ap, static fn ($a) => str_contains((string) ($a[2]['fields'] ?? ''), 'min_campaign_group_spend_cap')));
check('comptes : la relecture des campagnes lit aussi devise et minimums', $minLus($appels) > 0 && (socSetting('meta_comptes_minimums')['comptes']['act_2000']['devise'] ?? '') === 'PLN');
$appels = [];
[$code, $b] = socRoute('GET', '/meta/comptes');
$cp = $b['comptes'] ?? [];
check('comptes : minimums en unités de la devise (500 PLN de plafond, 5 PLN par jour)', $code === 200 && ($cp['act_2000']['devise'] ?? '') === 'PLN' && ($cp['act_2000']['minCap'] ?? null) == 500
    && ($cp['act_2000']['minDaily'] ?? null) == 5 && ($cp['act_2001']['minCap'] ?? null) == 100, json_encode($cp));
check('comptes : gardés 12 h (pas de nouvel appel à Meta)', $minLus($appels) === 0);
$_GET['forcer'] = '1'; socRoute('GET', '/meta/comptes'); unset($_GET['forcer']);
check('comptes : relus à la demande', $minLus($appels) > 0);
check('comptes : rendus dans l’état', (socStateGet()['meta']['comptes']['act_2000']['minCap'] ?? null) == 500);
$appels = [];
$r = socStateSave(['changes' => ['ads' => ['upsert' => [array_merge($m1, ['status' => 'En pause', 'name' => 'Renommée', 'campaign' => 'bo-1', 'budget' => 999])]]]]);
$m1 = socItem('ads', 'meta-7001');
check('pause depuis l’écran : appliquée à la campagne Meta', $m1['status'] === 'En pause' && in_array(['POST', '7001', ['status' => 'PAUSED', 'access_token' => 'TOK-NOUVEAU']], $appels, true), json_encode($appels));
check('champs Meta gardés (nom, budget), rattachement à une campagne du module accepté', $m1['name'] === 'Promo hiver Halle' && $m1['budget'] == 15 && $m1['campaign'] === 'bo-1');
socStateSave(['changes' => ['ads' => ['upsert' => [array_merge($m1, ['cap' => 400])]]]]);
check('plafond relevé : spend_cap de la campagne Meta', in_array(['POST', '7001', ['spend_cap' => 40000, 'access_token' => 'TOK-NOUVEAU']], $appels, true));
$appels = [];
socStateSave(['changes' => ['ads' => ['upsert' => [array_merge(socItem('ads', 'meta-7001'), ['budgetDemande' => 25])]]]]);
check('budget demandé (campagne Meta avec budget) : daily_budget de la campagne', in_array(['POST', '7001', ['daily_budget' => 2500, 'access_token' => 'TOK-NOUVEAU']], $appels, true)
    && socItem('ads', 'meta-7001')['budget'] == 25, json_encode($appels));
$sauve = $GLOBALS['META_EXISTANT'];
unset($GLOBALS['META_EXISTANT']['campaigns'][0]['daily_budget']);
$GLOBALS['META_EXISTANT']['adsets'][0]['daily_budget'] = '1000';
$GLOBALS['META_EXISTANT']['adsets'][] = ['id' => '7104', 'campaign_id' => '7001', 'name' => 'Halle 5 km', 'effective_status' => 'ACTIVE', 'daily_budget' => '500'];
$appels = [];
socStateSave(['changes' => ['ads' => ['upsert' => [array_merge(socItem('ads', 'meta-7001'), ['budgetDemande' => 30])]]]]);
check('budget demandé (budget dans les ensembles) : réparti au prorata', in_array(['POST', '7101', ['daily_budget' => 2000, 'access_token' => 'TOK-NOUVEAU']], $appels, true)
    && in_array(['POST', '7104', ['daily_budget' => 1000, 'access_token' => 'TOK-NOUVEAU']], $appels, true) && socItem('ads', 'meta-7001')['budget'] == 30, json_encode($appels));
$GLOBALS['META_EXISTANT'] = $sauve;
array_pop($GLOBALS['META_EXISTANT']['campaigns']); array_pop($GLOBALS['META_EXISTANT']['campaigns']); array_pop($GLOBALS['META_EXISTANT']['campaigns']);
$r = socCampagnesMetaImporter(false);
$m1 = socItem('ads', 'meta-7001'); $m2 = socItem('ads', 'meta-7002');
check('rafraîchissement : mise à jour sans doublon, rattachement conservé', $r['majs'] === 1 && $r['importees'] === 0 && $m1['campaign'] === 'bo-1' && $m1['status'] === 'Active');
check('campagnes supprimées chez Meta : marquées arrêtées', $r['disparues'] === 2 && $m2['status'] === 'Arrêtée' && $m2['gone'] === true);

echo "Reprendre ou copier une campagne faite hors du module (src/pubreprise.php, 01/01/2027)\n";
$sauveE = $GLOBALS['META_EXISTANT'];
$GLOBALS['META_EXISTANT']['adsets'][0]['targeting'] = [
    'geo_locations' => ['custom_locations' => [['latitude' => 50.7, 'longitude' => 4.2, 'radius' => 8, 'distance_unit' => 'kilometer']]],
    'age_min' => 25, 'age_max' => 54, 'genders' => [2],
    'interests' => [['id' => '6003107902', 'name' => 'Boulangerie']],
    'flexible_spec' => [['interests' => [['id' => '6003', 'name' => 'Pâtisserie']]]],
    'locales' => [9], 'publisher_platforms' => ['facebook', 'instagram'],
    'custom_audiences' => [['id' => 'CA999', 'name' => 'Clients de l’agence']],
    'targeting_automation' => ['advantage_audience' => 1],
    'brand_safety_content_filter_levels' => ['FACEBOOK_STANDARD'],
];
$GLOBALS['META_EXISTANT']['ads'][0]['creative'] = ['id' => '7301', 'actor_id' => '111', 'thumbnail_url' => 'https://cdn.fb/t7201.jpg',
    'object_story_spec' => ['link_data' => ['message' => 'Nos tartes sont de retour', 'name' => 'Tarte du jour', 'description' => 'À emporter',
        'link' => 'https://webshop.atelierby.be/halle', 'call_to_action' => ['type' => 'SHOP_NOW']]]];
[$code, $rep] = socRoute('GET', '/pub/reprise/meta-7001');
$sp = (array) ($rep['spec'] ?? []);
check('reprise : le ciblage ENTIER est relu (l’import ne lit que la zone)', $code === 200 && ($sp['ageMin'] ?? 0) === 25 && ($sp['ageMax'] ?? 0) === 54
    && ($sp['gender'] ?? '') === 'women' && in_array('Boulangerie', (array) ($sp['interests'] ?? []), true)
    && in_array('Pâtisserie', (array) ($sp['interests'] ?? []), true), json_encode([$sp['ageMin'] ?? null, $sp['gender'] ?? null, $sp['interests'] ?? null], JSON_UNESCAPED_UNICODE));
check('reprise : langue, plateformes et rayon repris', ($sp['lang'] ?? '') === 'fr' && ($sp['platforms'] ?? []) === ['facebook', 'instagram']
    && $sp['radius'] && (float) reset($sp['radius']) === 8.0, json_encode([$sp['lang'] ?? null, $sp['platforms'] ?? null, $sp['radius'] ?? null]));
check('reprise : textes, lien et bouton de la créa repris', ($sp['message'] ?? '') === 'Nos tartes sont de retour' && ($sp['headline'] ?? '') === 'Tarte du jour'
    && ($sp['cta'] ?? '') === 'SHOP_NOW' && str_contains((string) ($sp['link'] ?? ''), 'webshop'), json_encode([$sp['message'] ?? null, $sp['cta'] ?? null], JSON_UNESCAPED_UNICODE));
check('reprise : objectif et budget de la campagne', ($sp['objective'] ?? '') === 'OUTCOME_TRAFFIC' && (float) ($sp['amount'] ?? 0) === 15.0
    && ($sp['budgetType'] ?? '') === 'daily', json_encode([$sp['objective'] ?? null, $sp['amount'] ?? null, $sp['budgetType'] ?? null]));
check('reprise : en pause (choix de Sam, 01/01/2027)', ($sp['status'] ?? '') === 'PAUSED' && ($sp['adStatus'] ?? '') === 'PAUSED');
$manque = implode(' | ', (array) ($rep['manque'] ?? []));
check('reprise : ce qui ne se transpose pas est nommé, jamais deviné', str_contains($manque, 'publics enregistrés')
    && str_contains($manque, 'brand_safety_content_filter_levels'), $manque);
check('reprise : ce qui est repris est listé', in_array('âge', (array) ($rep['lu'] ?? []), true)
    && in_array('textes', (array) ($rep['lu'] ?? []), true) && in_array('centres d’intérêt', (array) ($rep['lu'] ?? []), true), json_encode($rep['lu'] ?? null, JSON_UNESCAPED_UNICODE));

// Le dark post : pas de publication d'origine, donc le visuel est à refaire — et on le dit.
$GLOBALS['META_EXISTANT']['ads'][0]['creative'] = ['id' => '7301', 'actor_id' => '111',
    'object_story_spec' => ['link_data' => ['message' => 'Sans publication', 'link' => 'https://atelierby.be']]];
[, $rep2] = socRoute('GET', '/pub/reprise/meta-7001');
check('reprise : un dark post de l’agence est signalé, pas recopié', ($rep2['spec']['crea'] ?? '') === 'new'
    && str_contains(implode(' | ', (array) ($rep2['manque'] ?? [])), 'dark post'), json_encode($rep2['manque'] ?? null, JSON_UNESCAPED_UNICODE));

$appels = [];
$GLOBALS['SOC_BODY'] = ['id' => 'meta-7001', 'nom' => 'janvier'];
[$code, $cp] = socRoute('POST', '/pub/copier');
$copie = array_values(array_filter($appels, static fn ($a) => $a[1] === '7001/copies'));
check('copie fidèle : duplication native de Meta, profonde et en pause', $code === 200 && ($cp['statut'] ?? '') === 'PAUSED'
    && ($cp['metaId'] ?? '') !== '' && count($copie) === 1 && ($copie[0][2]['deep_copy'] ?? '') === 'true'
    && ($copie[0][2]['status_option'] ?? '') === 'PAUSED' && str_contains((string) ($copie[0][2]['rename_options'] ?? ''), 'janvier'), json_encode($copie));

$GLOBALS['SOC_BODY'] = ['id' => 'meta-7001'];
try { socRoute('GET', '/pub/reprise/pas-la'); $refus = 0; } catch (HttpError $e) { $refus = $e->status; }
check('reprise : publicité inconnue → 404', $refus === 404, (string) $refus);
unset($GLOBALS['SOC_BODY']);
$GLOBALS['META_EXISTANT'] = $sauveE;

echo "Le spécialiste marketing monte une campagne publicitaire (src/pubagent.php, 01/01/2027)\n";
// Une question à la fois, dans l'ordre, et rien d'accepté hors des choix.
[$code, $cv] = socRoute('POST', '/pub/agent/conversations');
$cid = (string) ($cv['id'] ?? '');
check('agent : la conversation s’ouvre sur « Pour qui ? »', $code === 201 && $cid !== '' && ($cv['question']['cle'] ?? '') === 'pour'
    && count((array) ($cv['question']['choix'] ?? [])) === 3, json_encode($cv['question'] ?? null, JSON_UNESCAPED_UNICODE));

$rep = static function (string $cle, mixed $v) use ($cid) {
    $GLOBALS['SOC_BODY'] = ['cle' => $cle, 'valeur' => $v];
    try { [$c, $b] = socRoute('POST', '/pub/agent/conversations/' . $cid . '/reponses'); return [$c, $b]; }
    catch (HttpError $e) { return [$e->status, ['error' => $e->getMessage()]]; }
};

[$st, $e] = $rep('pour', 'la lune');
check('agent : une réponse hors des choix est refusée', $st === 422, json_encode($e, JSON_UNESCAPED_UNICODE));
[$st, $e] = $rep('budget', '300');
check('agent : répondre à une question non posée → 409', $st === 409, json_encode($e, JSON_UNESCAPED_UNICODE));

[, $v] = $rep('pour', 'magasin');
check('agent : après « Pour qui », il demande le magasin', ($v['question']['cle'] ?? '') === 'magasins'
    && ($v['question']['multiple'] ?? true) === false, json_encode($v['question'] ?? null, JSON_UNESCAPED_UNICODE));
$magasins = array_column((array) ($v['question']['choix'] ?? []), 'valeur');
check('agent : seuls les magasins à compte publicitaire sont proposés', $magasins !== [] && $magasins === array_column(socPubAgentMagasins(), 'id'), json_encode($magasins));

if (count($magasins) > 1) {
    [$st, $e] = $rep('magasins', [$magasins[0], $magasins[1]]);
    check('agent : « Un magasin » en refuse deux', $st === 422, json_encode($e, JSON_UNESCAPED_UNICODE));
}
[, $v] = $rep('magasins', [$magasins[0]]);
check('agent : puis ce que la pub doit faire', ($v['question']['cle'] ?? '') === 'but'
    && count((array) ($v['question']['choix'] ?? [])) === 5, json_encode($v['question']['cle'] ?? null));
[, $v] = $rep('but', 'site');
check('agent : puis le visuel, et « le community manager le fait à l’étape 4 » est toujours offert', ($v['question']['cle'] ?? '') === 'visuel'
    && in_array('etape4', array_column((array) ($v['question']['choix'] ?? []), 'valeur'), true), json_encode($v['question'] ?? null, JSON_UNESCAPED_UNICODE));
$visuels = array_column((array) ($v['question']['choix'] ?? []), 'valeur');

[, $v] = $rep('visuel', 'etape4');
[$st, $e] = $rep('sujet', 'ab');
check('agent : un nom de trois lettres au moins', $st === 422, json_encode($e, JSON_UNESCAPED_UNICODE));
[, $v] = $rep('sujet', 'Galette des rois · janvier');
check('agent : puis la durée', ($v['question']['cle'] ?? '') === 'quand', json_encode($v['question']['cle'] ?? null));
[$st, $e] = $rep('quand', '2020-01-01 → 2020-02-01');
check('agent : une période passée est refusée', $st === 422, json_encode($e, JSON_UNESCAPED_UNICODE));
[, $v] = $rep('quand', '14');
check('agent : « 2 semaines » démarre demain et dure 14 jours', ($v['reponses']->quand['debut'] ?? '') === date('Y-m-d', strtotime('+1 day'))
    && ($v['reponses']->quand['jours'] ?? 0) === 14 && ($v['question']['cle'] ?? '') === 'budget', json_encode($v['reponses']->quand ?? null));
check('agent : le minimum de Meta est dit, pas deviné', str_contains((string) ($v['question']['note'] ?? ''), 'Minimum chez Meta'), (string) ($v['question']['note'] ?? ''));

[$st, $e] = $rep('budget', '2');
check('agent : un budget sous le minimum de Meta est refusé, avec le plancher', $st === 422
    && str_contains((string) ($e['error'] ?? ''), 'au moins'), json_encode($e, JSON_UNESCAPED_UNICODE));
[, $v] = $rep('budget', '300');
check('agent : tout répondu, plus de question', array_key_exists('question', $v) && $v['question'] === null
    && count((array) ($v['connu'] ?? [])) >= 6, json_encode($v['connu'] ?? null, JSON_UNESCAPED_UNICODE));

// Sans visuel choisi, l'agent ne crée rien : il rend le spec pour l'étape 4.
unset($GLOBALS['SOC_BODY']);
[$code, $fin] = socRoute('POST', '/pub/agent/conversations/' . $cid . '/creer');
check('agent : sans visuel, il ne crée pas — il ouvre l’étape 4', $code === 201 && ($fin['aSuivre'] ?? '') === 'etape4'
    && ($fin['spec']['status'] ?? '') === 'PAUSED' && ($fin['spec']['crea'] ?? '') === 'new'
    && ($fin['spec']['objective'] ?? '') === 'OUTCOME_TRAFFIC' && ($fin['spec']['repartition'] ?? '') === 'ventes', json_encode($fin['aSuivre'] ?? $fin, JSON_UNESCAPED_UNICODE));

// La reprise : la conversation en cours revient avec sa dernière question.
[$code, $enc] = socRoute('GET', '/pub/agent/conversations/en-cours');
check('agent : la conversation en cours se reprend', $code === 200 && ($enc['conversation']['id'] ?? '') === $cid, json_encode($enc['conversation']['id'] ?? null));

// Avec un visuel déjà paru, il crée — en pause, par le même chemin que l'assistant.
// « La marque » : c'est le compte réseau qui paie, les magasins ne sont que des ensembles — leur compte à eux
// n'entre pas en jeu, donc ils sont tous visés, même ceux qui n'en ont pas.
$GLOBALS['SOC_BODY'] = ['origine' => 'publicites'];
[, $cvM] = socRoute('POST', '/pub/agent/conversations');
$cidM = (string) $cvM['id'];
$GLOBALS['SOC_BODY'] = ['cle' => 'pour', 'valeur' => 'marque'];
[, $vM] = socRoute('POST', '/pub/agent/conversations/' . $cidM . '/reponses');
$tousMags = array_map(static fn ($s) => (string) $s['id'], socShops());
check('agent : « La marque » vise tous les magasins et saute la question', ($vM['question']['cle'] ?? '') === 'but'
    && count((array) $vM['reponses']->magasins) === count($tousMags), json_encode([$vM['question']['cle'] ?? null, $vM['reponses']->magasins ?? null]));
check('agent : « La marque » paie sur le compte réseau', ($vM['compte']['act'] ?? '') === socActId((string) (socBrand()['ids']['ad_account_id'] ?? '')),
    json_encode($vM['compte'] ?? null));
$GLOBALS['SOC_BODY'] = ['id' => $cidM];
socRoute('POST', '/pub/agent/conversations/' . $cidM . '/abandon');
unset($GLOBALS['SOC_BODY']);

// Le bénéficiaire DSA est un réglage du module (Paramètres → API Meta), obligatoire pour diffuser dans l'UE.
socSettingPut('meta_dsa', ['beneficiary' => "L'Atelier By", 'payor' => "L'Atelier By"]);
$GLOBALS['SOC_BODY'] = ['origine' => 'publicites', 'pour' => 'magasin', 'magasins' => [$magasins[0]]];
[, $cv2] = socRoute('POST', '/pub/agent/conversations');
$cid2 = (string) $cv2['id'];
check('agent : ce que l’écran sait déjà n’est pas redemandé', ($cv2['question']['cle'] ?? '') === 'but', json_encode($cv2['question']['cle'] ?? null));
$rep2 = static function (string $cle, mixed $v) use ($cid2) {
    $GLOBALS['SOC_BODY'] = ['cle' => $cle, 'valeur' => $v];
    try { return socRoute('POST', '/pub/agent/conversations/' . $cid2 . '/reponses'); }
    catch (HttpError $e) { return [$e->status, ['error' => $e->getMessage()]]; }
};
$rep2('but', 'boutique');
$vrai = array_values(array_diff($visuels, ['etape4']));
if ($vrai) {
    $rep2('visuel', $vrai[0]);
    $rep2('sujet', 'Galette des rois · janvier');
    $rep2('quand', '14');
    $rep2('budget', '300');
    unset($GLOBALS['SOC_BODY']);
    $appels = [];
    [$code, $fait] = socRoute('POST', '/pub/agent/conversations/' . $cid2 . '/creer');
    $camp = array_values(array_filter($appels, static fn ($a) => $a[0] === 'POST' && str_ends_with($a[1], '/campaigns')));
    check('agent : il crée la campagne chez Meta, EN PAUSE (choix du 01/01/2027)', $code === 201 && ($fait['statut'] ?? '') === 'PAUSED'
        && ($fait['adId'] ?? '') !== '' && count($camp) === 1 && ($camp[0][2]['status'] ?? '') === 'PAUSED', json_encode([$fait['aSuivre'] ?? null, $fait['message'] ?? null, $camp[0][2] ?? null], JSON_UNESCAPED_UNICODE));
    $pub = socItem('ads', (string) ($fait['adId'] ?? ''));
    check('agent : la pub est posée ici comme celles de l’assistant', $pub !== null && ($pub['status'] ?? '') === 'En pause'
        && ($pub['spec']['parAgent'] ?? '') === 'MET-22' && ($pub['origin'] ?? '') === 'agent', json_encode([$pub['status'] ?? null, $pub['origin'] ?? null]));
    [, $apres] = socRoute('GET', '/pub/agent/conversations/' . $cid2);
    check('agent : la conversation est close une fois créée', ($apres['statut'] ?? '') === 'creee' && ($apres['adId'] ?? '') !== '', json_encode($apres['statut'] ?? null));
    // Meta fait la pub Page par Page : une publication qui manque à l'une des Pages visées n'est pas proposée.
    if (count($magasins) > 1) {
        $tous = socPubAgentPublications($magasins);
        $seule = socPubAgentPublications([$magasins[0]]);
        check('agent : une publication absente d’une des Pages n’est pas proposée', count($tous) <= count($seule),
            json_encode([count($tous), count($seule)]));
    }
} else {
    check('agent : pas de publication parue dans la base d’essai', true, 'création non essayée');
}
unset($GLOBALS['SOC_BODY']);

echo "Calendriers Meta : lecture en direct (rien en base)\n";
$duMod = (string) (Db::row("SELECT meta_id FROM mar_sa_publication WHERE canal = 'fb' AND meta_id LIKE '111\_%' ORDER BY id LIMIT 1")['meta_id'] ?? '111_0');
$demain = strtotime('+1 day 10:30');
$GLOBALS['META_PUBLIES'] = [
    ['id' => '111_9001', 'message' => "Nouvelle tarte aux pommes !\nDisponible dès ce matin.", 'created_time' => date('c', strtotime('-2 days 09:15')), 'permalink_url' => 'https://facebook.com/111/posts/9001',
     'full_picture' => 'https://cdn.fb/9001.jpg', 'status_type' => 'added_photos', 'attachments' => ['data' => [['media_type' => 'photo']]],
     'reactions' => ['summary' => ['total_count' => 12]], 'comments' => ['summary' => ['total_count' => 3]], 'shares' => ['count' => 2]],
    ['id' => $duMod, 'message' => 'Publié par le module', 'created_time' => date('c', strtotime('-1 day'))],
];
$GLOBALS['META_PROGRAMMES'] = [['id' => '111_9002', 'message' => 'Brunch de dimanche', 'scheduled_publish_time' => $demain, 'full_picture' => 'https://cdn.fb/9002.jpg'],
    ['id' => '111_9003', 'message' => 'Hors période', 'scheduled_publish_time' => strtotime('+40 days')]];
Meta::reset();
$_GET = ['du' => date('Y-m-d', strtotime('-7 days')), 'au' => date('Y-m-d', strtotime('+7 days'))];
[$code, $b] = socRoute('GET', '/meta/calendriers');
$_GET = [];
$cp = array_column($b['posts'], null, 'id');
$f1 = $cp['mfb-111_9001'] ?? null; $f2 = $cp['mfb-111_9002'] ?? null; $i1 = $cp['mig-m2'] ?? null;
check('calendriers : publications Facebook, post programmé et Instagram lus en direct', $code === 200 && $f1 && $f2 && $i1 && isset($cp['mig-m1']), json_encode(array_keys($cp)));
check('publication Facebook : date, heure, titre, visuel, boutique par la Page, statistiques', $f1['status'] === 'Publié' && $f1['date'] === date('Y-m-d', strtotime('-2 days')) && $f1['time'] === '09:15'
    && $f1['title'] === 'Nouvelle tarte aux pommes !' && $f1['img'] === 'https://cdn.fb/9001.jpg' && $f1['shops'] === ['4'] && $f1['stats']['reactions'] === 12 && $f1['account'] === 'fb:111' && $f1['type'] === 'Photo', json_encode($f1));
check('post programmé dans Meta Business Suite : « Programmé » à sa date ; hors période écarté', $f2['status'] === 'Programmé' && $f2['date'] === date('Y-m-d', $demain) && $f2['time'] === '10:30' && !isset($cp['mfb-111_9003']));
check('Instagram : média, compte @, boutique', $i1['channel'] === 'Instagram' && $i1['account'] === 'ig:17841' && $i1['accountName'] === '@latelierby.halle' && $i1['shops'] === ['4'] && $i1['type'] === 'Photo');
check('publication faite par le module : pas montrée deux fois', !isset($cp['mfb-' . $duMod]));
$cpt = array_column($b['comptes'], null, 'key');
check('comptes et photos de profil (filtres du calendrier)', ($cpt['fb:111']['picture'] ?? '') === 'https://cdn.fb/p111.jpg' && ($cpt['ig:17841']['picture'] ?? '') === 'https://cdn.ig/halle.jpg'
    && $cpt['fb:111']['publies'] === 1 && $cpt['fb:111']['programmes'] === 1, json_encode($cpt));
check('published_posts refusé : repli sur /posts (publications de la Page lues quand même)', isset($cp['mfb-222_7001']) && ($cpt['fb:222']['erreur'] ?? null) === null && !str_contains(json_encode($b), 'PT111'), json_encode($cpt['fb:222'] ?? null));
$GLOBALS['POSTS_222_REFUS'] = true;
$_GET = ['du' => date('Y-m-d', strtotime('-7 days')), 'au' => date('Y-m-d', strtotime('+7 days'))];
[$code, $b2] = socRoute('GET', '/meta/calendriers');
$_GET = []; unset($GLOBALS['POSTS_222_REFUS']);
$cpt2 = array_column($b2['comptes'], null, 'key');
check('tous les accès refusés : Page signalée avec le motif, les autres comptes passent', str_contains((string) ($cpt2['fb:222']['erreur'] ?? ''), 'pages_read_engagement') && ($cpt2['fb:111']['publies'] ?? 0) === 1, json_encode([$cpt2['fb:222'] ?? null, $cpt2['fb:111'] ?? null]));
check('rien n’est copié en base', (int) Db::row("SELECT COUNT(*) n FROM mar_sa_content WHERE id LIKE 'mfb-%' OR id LIKE 'mig-%'")['n'] === 0);
$r = socStateSave(['changes' => ['posts' => ['upsert' => [$f2]]]]);
check('publication Meta renvoyée par l’écran : refusée, ni enregistrée ni mise en file', ($r['errors'][0]['error'] ?? '') === 'publication Meta : lecture seule' && socItem('posts', 'mfb-111_9002') === null
    && (int) Db::row("SELECT COUNT(*) n FROM mar_sa_publication WHERE content_id LIKE 'mfb-%'")['n'] === 0);
$_GET = ['du' => '2026-01-01', 'au' => '2026-12-31'];
$c400 = (static function () { try { return socRoute('GET', '/meta/calendriers')[0]; } catch (HttpError $e) { return $e->status; } })();
$_GET = [];
check('période de plus de 100 jours refusée', $c400 === 400);

echo "Espace franchisé : le calendrier Meta de sa boutique (en direct)\n";
sfSessionOuvrir(['4'], 'Test calendrier', 'code');
$per = ['du' => date('Y-m-d', strtotime('-7 days')), 'au' => date('Y-m-d', strtotime('+7 days'))];
[$code, $fc] = $fr('GET', '/franchise/calendrier', [], $per);
$fcp = array_column($fc['posts'] ?? [], null, 'id');
check('franchisé : les publications de SA Page, lues en direct (programmées comprises), sans Instagram', $code === 200 && isset($fcp['mfb-111_9001'], $fcp['mfb-111_9002']) && !isset($fcp['mig-m2'])
    && ($fcp['mfb-111_9002']['status'] ?? '') === 'Programmé' && ($fcp['mfb-111_9001']['stats']['reactions'] ?? null) === 12, json_encode(array_keys($fcp)));
check('franchisé : rien des autres boutiques (ni leurs publications, ni leurs comptes, ni les tokens)', !isset($fcp['mfb-222_7001']) && array_column($fc['comptes'], 'key') === ['fb:111']
    && !str_contains(json_encode($fc), 'PT111') && !str_contains(json_encode($fc), 'Wavre'), json_encode($fc['comptes']));
check('franchisé : les champs utiles seulement (ni boutiques, ni marque)', !array_key_exists('shops', $fcp['mfb-111_9001']) && !array_key_exists('marque', $fcp['mfb-111_9001']) && $fcp['mfb-111_9001']['permalink'] === 'https://facebook.com/111/posts/9001');
[$code] = $fr('GET', '/franchise/calendrier', [], $per + ['shop' => '5']);
check('franchisé : le calendrier d’une autre boutique est refusé', $code === 403);
[$code, $fs] = $fr('GET', '/franchise/calendrier/stats', [], ['id' => 'mfb-111_9001', 'compte' => 'fb:111']);
[$c2] = $fr('GET', '/franchise/calendrier/stats', [], ['id' => 'mfb-222_7001', 'compte' => 'fb:222']);
[$c3] = $fr('GET', '/franchise/calendrier/stats', [], ['id' => 'mfb-222_7001', 'compte' => 'fb:111']);
check('franchisé : les vues d’une publication de sa Page ; celles d’une autre Page refusées', $code === 200 && $fs['vues'] === 1234 && $c2 === 404 && $c3 === 404, json_encode([$code, $fs['vues'] ?? null, $c2, $c3]));
check('franchisé : pas de clics dans les chiffres d’une publication', !array_key_exists('clics', $fs), json_encode($fs));
[$code] = $fr('GET', '/franchise/calendrier', [], ['du' => '2026-01-01', 'au' => '2026-12-31']);
check('franchisé : période trop longue refusée', $code === 400);
unset($_COOKIE[SF_COOKIE]);

echo "Liens du webshop (boutique, catégorie, sous-catégorie, produit)\n";
// Le plan du webshop (catégorie → groupe, produit → catégorie) tel que le catalogue lu le laisse en cache.
socSettingPut('tfb_cache_nav', ['v' => 1, 'shops' => ['4' => ['le' => time(), 'data' => [
    'categories' => [['id' => 31000, 'groupe' => 28], ['id' => 32000, 'groupe' => 28], ['id' => 45000, 'groupe' => null]],
    'produits' => [['id' => 6700092, 'cat' => 32000], ['id' => 3200006, 'cat' => 31000]]]]]], false);
$W = 'https://webshop.atelierby.be/';
$prodWs = ['id' => 'p3200006', 'apiId' => 3200006, 'kind' => 'produit', 'name' => 'Amandes', 'price' => '4,90'];
check('{webshop} et {webshop_produit} : la boutique, puis la sous-catégorie du produit, ouverte sur lui', socFill('{webshop} | {webshop_produit}', ['id' => '4', 'name' => 'Halle'], $prodWs, 'fr')
    === $W . '?shop=4 | ' . $W . '?shop=4&category=group:28&sub=category:31000&product=3200006&open=product');
check('« :liste » : le produit dans sa sous-catégorie, sans ouvrir sa fiche (pas de &open=product)',
    socFill('{webshop_produit:3200006:liste} | {webshop_produit:liste}', ['id' => '4', 'name' => 'Halle'], $prodWs, 'fr')
    === $W . '?shop=4&category=group:28&sub=category:31000&product=3200006 | ' . $W . '?shop=4&category=group:28&sub=category:31000&product=3200006');
check('sous-catégorie au format du webshop (?shop=4&category=group:28&sub=category:31000)', socWebshopUrl('4', null, 31000) === $W . '?shop=4&category=group:28&sub=category:31000');
check('catégorie sans groupe : category=category:… ; catégorie (groupe) seule : category=group:…',
    socWebshopUrl('4', null, 45000) === $W . '?shop=4&category=category:45000' && socWebshopUrl('4', null, 0, 28) === $W . '?shop=4&category=group:28');
check('sans produit (ou gamme) : le webshop de la boutique ; boutique sans n° de caisse : l’accueil du webshop',
    socFill('{webshop_produit}', ['id' => '5', 'name' => 'Wavre'], null, 'fr') === $W . '?shop=5'
    && socWebshopUrl('5', ['apiId' => 7, 'kind' => 'gamme']) === $W . '?shop=5' && socWebshopUrl('ceo:9') === $W);
check('catégorie du produit, produit, sous-catégorie ou catégorie précis', socFill('{webshop_categorie} | {webshop_produit:6700092} | {webshop_categorie:32000} | {webshop_groupe:28}', ['id' => '2', 'name' => 'Corbais'], $prodWs + ['categoryId' => 31000], 'fr')
    === $W . '?shop=2&category=group:28&sub=category:31000 | ' . $W . '?shop=2&category=group:28&sub=category:32000&product=6700092&open=product | '
    . $W . '?shop=2&category=group:28&sub=category:32000 | ' . $W . '?shop=2&category=group:28');
check('boutique hors caisse (magasin test) : la page du webshop, sans boutique', socWebshopUrl('pg12345678901234', null, 31000) === $W . '?category=group:28&sub=category:31000');
check('boutique sans horaires (magasin test) : la phrase des horaires disparaît, pas « Ouvert . »',
    socFill("Brownies : 3,50 € chez L’Atelier By {ville}. Ouvert {horaires}.\nCommandez : {webshop}", ['id' => 'pg1', 'name' => 'Gembloux', 'hours' => ''], null, 'fr')
    === "Brownies : 3,50 € chez L’Atelier By Gembloux.\nCommandez : " . $W
    && socFill('Ouvert {horaires}.', ['id' => '4', 'name' => 'Halle', 'hours' => '7h–18h30'], null, 'fr') === 'Ouvert 7h–18h30.');
$appels = [];
socPublishFb(['id' => 'pw1', 'text' => 'Commandez', 'link' => '{webshop}', 'img' => null], socShop('4'), 'Commandez');
$feed = array_values(array_filter($appels, static fn ($a) => $a[0] === 'POST' && $a[1] === '111/feed'));
check('publication : le lien {webshop} devient celui de la boutique visée', ($feed[0][2]['link'] ?? '') === 'https://webshop.atelierby.be/?shop=4', json_encode($feed[0][2] ?? null));
$halle = ['id' => '4', 'name' => 'Halle', 'langs' => ['fr'], 'hours' => '7h–18h30'];
$pl = ['id' => 'pl1', 'text' => 'Cookie chez {ville}.' . "\n" . '{lien}', 'link' => '{webshop_categorie:31000}', 'media' => [['src' => 'uploads/x.jpg', 'kind' => 'img']]];
check('{lien} : le texte du lien puis l’adresse résolue, à sa place (Facebook)', socMessage($pl, $halle, 'fb') === "Cookie chez Halle.\nCommandez ici 👉 " . $W . '?shop=4&category=group:28&sub=category:31000');
check('Instagram : {lien} disparaît (lien de légende non cliquable)', socMessage($pl, $halle, 'ig') === 'Cookie chez Halle.');
$pl2 = ['text' => 'Cookie chez {ville}.', 'link' => '{webshop}', 'media' => [['src' => 'uploads/x.jpg', 'kind' => 'img']], 'linkText' => ['fr' => 'À commander ici :']];
check('sans {lien}, avec photo : ajouté à la fin, avec le texte du post', socMessage($pl2, $halle, 'fb') === "Cookie chez Halle.\n\nÀ commander ici : " . $W . '?shop=4');
socSettingPut('lien_texte', ['fr' => 'Réservez ici →', 'nl' => 'Reserveer hier →'], false);
check('texte par défaut réglé (Paramètres) ; sans média, Facebook fait la carte du lien : rien d’ajouté', socMessage(['text' => 'A {lien}', 'link' => '{webshop}'], $halle, 'fb') === 'A Réservez ici → ' . $W . '?shop=4'
    && socMessage(['text' => 'A', 'link' => '{webshop}'], $halle, 'fb') === 'A');
socSettingPut('lien_texte', null, false);
check('sans lien : {lien} disparaît', socMessage(['text' => "A\n{lien}\nB", 'link' => ''], $halle, 'fb') === "A\n\nB");

echo "Rattacher posts et publicités aux opérations du Marketing\n";
$ratt = static function (array $b): array { $GLOBALS['SOC_BODY'] = $b; try { return socRoute('POST', '/operations/rattacher'); } catch (HttpError $e) { return [$e->status, ['error' => $e->getMessage()]]; } finally { unset($GLOBALS['SOC_BODY']); } };
[$code] = $ratt(['kind' => 'post', 'id' => 'mfb-111_9001', 'operation' => 'bo-1']);
$_GET = ['du' => date('Y-m-d', strtotime('-7 days')), 'au' => date('Y-m-d', strtotime('+7 days'))];
[, $b3] = socRoute('GET', '/meta/calendriers'); $_GET = [];
$cp3 = array_column($b3['posts'], null, 'id');
check('publication Facebook lue chez Meta rattachée : le lien seul en base, l’opération revient avec la publication', $code === 200
    && Db::row("SELECT operation_id FROM mar_sa_rattachement WHERE objet = 'mfb-111_9001'")['operation_id'] === 'bo-1' && ($cp3['mfb-111_9001']['campaign'] ?? null) === 'bo-1' && array_key_exists('campaign', $cp3['mig-m2'] ?? []) && $cp3['mig-m2']['campaign'] === null, json_encode([$code, $cp3['mfb-111_9001']['campaign'] ?? '?']));
[$code] = $ratt(['kind' => 'post', 'id' => 'mfb-111_9001', 'operation' => null]);
check('détacher une publication Meta', $code === 200 && Db::row("SELECT COUNT(*) n FROM mar_sa_rattachement WHERE objet = 'mfb-111_9001'")['n'] == 0);
[$code] = $ratt(['kind' => 'post', 'id' => 'p1', 'operation' => 'bo-1']);
check('post du module rattaché (champ campaign)', $code === 200 && (socItem('posts', 'p1')['campaign'] ?? null) === 'bo-1');
[$code] = $ratt(['kind' => 'ad', 'id' => 'a1', 'operation' => null]);
[$code2] = $ratt(['kind' => 'ad', 'id' => 'a1', 'operation' => 'bo-1']);
check('publicité détachée puis rattachée', $code === 200 && $code2 === 200 && (socItem('ads', 'a1')['campaign'] ?? null) === 'bo-1');
[$c1] = $ratt(['kind' => 'post', 'id' => 'mfb-111_9001', 'operation' => 'bo-999']);
[$c2] = $ratt(['kind' => 'ad', 'id' => 'inconnue', 'operation' => 'bo-1']);
[$c3] = $ratt(['kind' => 'post', 'id' => '../x', 'operation' => 'bo-1']);
check('opération inconnue du Marketing, objet introuvable ou invalide : refusé', $c1 === 404 && $c2 === 404 && $c3 === 400);

echo "Calendrier : chiffres d'une publication (vues), lus à la demande\n";
$stat = static function (string $id, string $compte): array { $_GET = ['id' => $id, 'compte' => $compte];
    try { return socRoute('GET', '/meta/post-stats'); } catch (HttpError $e) { return [$e->status, ['error' => $e->getMessage()]]; } finally { $_GET = []; } };
$appels = [];
[$code, $s1] = $stat('mfb-111_9001', 'fb:111');
check('Facebook : vues et personnes (noms 2025), réactions par les insights, métrique retirée ignorée', $code === 200 && $s1['vues'] === 1234 && $s1['personnes'] === 980 && $s1['reactions'] === 35
    && $s1['clics'] === null && $s1['motif'] === null, json_encode($s1));
check('Facebook : lu en direct avec le token de la Page, rien en base', (bool) array_filter($appels, static fn ($a) => $a[1] === '111_9001/insights' && ($a[2]['access_token'] ?? '') === 'PT111')
    && (int) Db::row("SELECT COUNT(*) n FROM mar_sa_content WHERE id LIKE 'mfb-%'")['n'] === 0);
[$code, $s2] = $stat('mig-m2', 'ig:17841');
check('Instagram : vues, couverture, enregistrements, partages, j’aime', $code === 200 && $s2['vues'] === 500 && $s2['personnes'] === 400 && $s2['enregistrements'] === 7
    && $s2['partages'] === 3 && $s2['reactions'] === 41 && $s2['commentaires'] === 6 && $s2['motif'] === null, json_encode($s2));
[$code, $s3] = $stat('mfb-222_7001', 'fb:222');
check('permission read_insights manquante : motif clair, pas d’erreur', $code === 200 && $s3['vues'] === null && str_contains((string) $s3['motif'], 'read_insights'), json_encode($s3));
[$c4] = $stat('mfb-222_7001', 'fb:111');
[$c5] = $stat('mfb-../me', 'fb:111');
check('publication d’un autre compte ou identifiant invalide : refusé', $c4 === 404 && $c5 === 400);
$GLOBALS['INSIGHTS_VIDES'] = true; $appels = [];
[$code, $s6] = $stat('mfb-111_9001', 'fb:111');
check('vues acceptées mais vides : un seul appel d’insights, pas une dizaine', count(array_filter($appels, static fn ($a) => $a[1] === '111_9001/insights')) === 1);
unset($GLOBALS['INSIGHTS_VIDES']);
check('insights vides (token sans read_insights) : motif clair plutôt que des tirets muets', $code === 200 && $s6['vues'] === null && str_contains((string) $s6['motif'], 'read_insights'), json_encode($s6));

echo "Suivi des boutiques : abonnés face au budget (en direct)\n";
$GLOBALS['META_DEPENSES'] = [['ad_id' => '7201', 'date_start' => date('Y-m-d', strtotime('-2 days')), 'spend' => '10.00'],
    ['ad_id' => '7203', 'date_start' => date('Y-m-d', strtotime('-1 day')), 'spend' => '5.50'], ['ad_id' => 'X999', 'date_start' => date('Y-m-d', strtotime('-1 day')), 'spend' => '3']];
$_GET = ['jours' => '7'];
[$code, $b] = socRoute('GET', '/suivi/abonnes');
$_GET = [];
$L = array_column($b['lignes'], null, 'page');
$h = $L['111'] ?? null; $w = $L['222'] ?? null;
check('suivi : une ligne par Page, période de 7 jours jusqu’à hier', $code === 200 && $h && $w && $b['jours'] === 7 && $b['au'] === date('Y-m-d', strtotime('-1 day')), json_encode($b));
check('Page : abonnés actuels, gagnés, perdus, net (insights jour par jour)', $h['facebook']['followers'] === 1500 && $h['facebook']['gagnes'] === 8 && $h['facebook']['perdus'] === 1 && $h['facebook']['net'] === 7
    && count($h['facebook']['serie']) === 2, json_encode($h['facebook']));
check('Instagram de la Page : abonnés actuels et nouveaux abonnés', $h['instagram']['followers'] === 2300 && $h['instagram']['gagnes'] === 4);
check('budget rapporté à la Page de chaque pub, jour par jour ; coût par abonné', $h['depense'] == 10 && $w['depense'] == 5.5 && $b['nonAttribue'] == 3 && $h['abonnesNet'] === 11 && $h['coutParAbonne'] == 0.91
    && ($h['depenseJours'][date('Y-m-d', strtotime('-2 days'))] ?? null) == 10, json_encode([$h['depense'], $w['depense'], $b['nonAttribue'], $h['abonnesNet'], $h['coutParAbonne']]));
check('permission d’insights manquante : motif clair, le total et le budget restent', $w['facebook']['followers'] === 800 && str_contains((string) $w['facebook']['motif'], 'read_insights') && $w['abonnesNet'] === null);
// Un an : les insights de la Page par tranches de 90 jours au plus (Meta refuse plus de 93 jours), sans trou ni recouvrement ;
// la dépense en une ligne par pub (sans le détail par jour).
$appels = [];
$an = socSuiviAbonnes(365, '111', false);
$tr = array_values(array_filter($appels, static fn ($a) => $a[1] === '111/insights' && ($a[2]['metric'] ?? '') === 'page_daily_follows_unique,page_daily_unfollows_unique'));
$fen = array_map(static fn ($a) => [$a[2]['since'], $a[2]['until']], $tr);
$suite = true;
foreach ($fen as $i => [$du, $au]) {
    $suite = $suite && round((strtotime($au) - strtotime($du)) / 86400) <= 90 && ($i === 0 || $du === $fen[$i - 1][1]);  // round : heure d'été
}
$dep = array_values(array_filter($appels, static fn ($a) => $a[1] === 'act_2001/insights'));
check('un an : insights de la Page en tranches de 90 jours au plus, bout à bout ; dépense sans détail par jour',
    $an['jours'] === 365 && count($fen) === 5 && $suite && $fen[0][0] === $an['du'] && end($fen)[1] === date('Y-m-d', strtotime($an['au'] . ' +1 day'))
    && $dep && !array_key_exists('time_increment', $dep[0][2]) && ($an['lignes'][0]['facebook']['net'] ?? null) === 7, json_encode([$fen, $an['lignes'][0]['facebook']['net'] ?? null]));
check('suivi : rien n’est écrit en base', (int) Db::row("SELECT COUNT(*) n FROM mar_sa_parametre WHERE cle LIKE '%suivi%'")['n'] === 0);

echo "Espace franchisé : suivi de sa boutique\n";
unset($GLOBALS['SOCIAL_HOTE']);
sfSessionOuvrir(['4'], 'Test suivi', 'code');
[$code, $b] = $fr('GET', '/franchise/suivi', [], ['jours' => '7']);
check('franchisé : le suivi de SA Page seulement (ni les autres, ni la dépense non attribuée)', $code === 200 && count($b['lignes']) === 1 && $b['lignes'][0]['page'] === '111'
    && $b['lignes'][0]['depense'] == 10 && !isset($b['nonAttribue']), json_encode($b));
[$code] = $fr('GET', '/franchise/suivi', [], ['shop' => '5', 'jours' => '7']);
check('franchisé : le suivi d’une autre boutique est refusé', $code === 403);
sfReglesPut(array_merge(sfRegles(), ['voirSuivi' => false]));
[$code] = $fr('GET', '/franchise/suivi', [], ['jours' => '7']);
check('suivi non partagé par le réseau : refusé', $code === 403);
sfReglesPut(array_merge(sfRegles(), ['voirSuivi' => true]));
$b = sfSuivi('999', 7);
check('boutique sans Page reliée : message, aucune donnée', $b['lignes'] === [] && str_contains((string) $b['message'], 'Page Facebook'));

echo "Espace franchisé : analyse des vues et des abonnés\n";
$appels = [];
[$code, $va] = $fr('GET', '/franchise/vues', [], ['jours' => '7']);
$vc = array_column($va['comptes'] ?? [], null, 'key');
$vf = $vc['fb:111'] ?? null;
check('vues : SA Page seulement (pas d’Instagram), 7 jours jusqu’à hier', $code === 200 && $vf && count($vc) === 1 && $va['jours'] === 7 && $va['au'] === date('Y-m-d', strtotime('-1 day'))
    && $va['du'] === date('Y-m-d', strtotime('-7 days')), json_encode([$code, array_keys($vc), $va['du'] ?? null]));
check('vues de la Page jour par jour (page_media_view), total de la période', $vf['vues']['metrique'] === 'vues' && $vf['vues']['total'] === 550 && count($vf['vues']['serie']) === 3
    && ($vf['vues']['serie'][date('Y-m-d', strtotime('-2 days'))] ?? null) === 340 && $vf['vues']['motif'] === null, json_encode($vf['vues']));
check('abonnés : total actuel, gagnés et perdus par jour (Page)', $vf['abonnes']['followers'] === 1500 && $vf['abonnes']['gagnes'] === 8 && $vf['abonnes']['perdus'] === 1
    && count($vf['abonnes']['serie']) === 2, json_encode($vf['abonnes']));
$vp = array_column($va['publications'], 'vues', 'id');
check('vues de chaque publication de la Page, la plus vue d’abord (celles du module comprises)', array_values($vp) === [1234, 50] && array_key_first($vp) === 'mfb-111_9001'
    && ($va['publications'][0]['accountName'] ?? '') === "L'Atelier By Halle" && ($va['publications'][1]['personnes'] ?? null) === 40, json_encode($va['publications']));
check('vues des publications lues avec la liste : un appel par compte, pas un par publication',
    !array_filter($appels, static fn ($a) => (bool) preg_match('#^(111_\d+|m\d)/insights$#', $a[1])), json_encode(array_column($appels, 1)));
check('analyse : rien des autres boutiques, ni token, ni dépense', !str_contains(json_encode($va), 'PT111') && !str_contains(json_encode($va), 'Wavre') && !str_contains(json_encode($va), 'depense'));
[$code] = $fr('GET', '/franchise/vues', [], ['shop' => '5', 'jours' => '7']);
check('analyse d’une autre boutique : refusée', $code === 403);
$GLOBALS['VUES_RETIREES'] = true; $GLOBALS['GROUPE_REFUS'] = true;
[$code, $va2] = $fr('GET', '/franchise/vues', [], ['jours' => '7']);
unset($GLOBALS['VUES_RETIREES'], $GLOBALS['GROUPE_REFUS']);
$vf2 = array_column($va2['comptes'], null, 'key')['fb:111'];
check('vues retirées par Meta : les visites de la Page à la place, dites comme telles', $vf2['vues']['metrique'] === 'visites' && $vf2['vues']['total'] === 13, json_encode($vf2['vues']));
check('lecture groupée refusée : vues relues publication par publication', (array_column($va2['publications'], 'vues', 'id')['mfb-111_9001'] ?? null) === 1234, json_encode($va2['publications']));
[$code, $va3] = $fr('GET', '/franchise/vues', [], ['jours' => '13']);
check('période inconnue : 28 jours', $code === 200 && $va3['jours'] === 28);
$w5 = sfVues('5', 7);
check('permission manquante (Wavre) : motifs lisibles, sans détail technique ni token', !str_contains(json_encode($w5), 'read_insights') && !str_contains(json_encode($w5), 'PT222'), json_encode($w5));
sfReglesPut(array_merge(sfRegles(), ['voirAnalyse' => false]));
[$code] = $fr('GET', '/franchise/vues', [], ['jours' => '7']);
check('analyse non partagée par le réseau : refusée ; la règle revient dans l’état du franchisé', $code === 403 && sfRegles()['voirAnalyse'] === false);
sfReglesPut(array_merge(sfRegles(), ['voirAnalyse' => true]));
check('analyse : rien n’est écrit en base', (int) Db::row("SELECT COUNT(*) n FROM mar_sa_parametre WHERE cle LIKE '%vues%'")['n'] === 0);

echo "Grille Instagram : abonnés jour par jour (gagnés, perdus) et comptes touchés (franchiseur) ; retirée de l'espace boutique\n";
$abG = static function (string $sid): array { $_GET = ['shop' => $sid]; try { return socRoute('GET', '/instagram/abonnes'); } catch (HttpError $e) { return [$e->status, null]; } finally { $_GET = []; } };
$appels = [];
[$code, $ia] = $abG('4');
$attendu = []; for ($d = date('Y-m-d', strtotime('-30 days')); $d <= date('Y-m-d', strtotime('-1 day')); $d = date('Y-m-d', strtotime($d . ' +1 day'))) { $jj = (int) date('j', strtotime($d)); $attendu[$d] = [2 + $jj % 3, $jj % 2]; }
check('grille : 30 jours jusqu’à hier, nouveaux abonnés et désabonnements de chaque jour', $code === 200 && $ia['jours'] === 30 && count($ia['serie']) === 30 && $ia['followers'] === 2300
    && $ia['gagnes'] === array_sum(array_column($attendu, 0)) && $ia['perdus'] === array_sum(array_column($attendu, 1)) && $ia['motif'] === null
    && ($ia['serie'][date('Y-m-d', strtotime('-1 day'))] ?? null) === ['gagnes' => $attendu[date('Y-m-d', strtotime('-1 day'))][0], 'perdus' => $attendu[date('Y-m-d', strtotime('-1 day'))][1]], json_encode([$code, $ia['gagnes'] ?? null, $ia['perdus'] ?? null, $ia['motif'] ?? null]));
$lots = array_values(array_filter($appels, static fn ($a) => $a[0] === 'POST' && $a[1] === ''));
check('désabonnements : les 30 jours en un seul appel (lot Graph), avec le token de la Page', count($lots) === 1 && count(json_decode((string) $lots[0][2]['batch'], true)) === 30 && ($lots[0][2]['access_token'] ?? '') === 'PT111');
check('comptes touchés jour par jour', count($ia['reach'] ?? []) === 2);
$GLOBALS['BATCH_REFUS'] = true;
[$code, $ib] = $abG('4');
unset($GLOBALS['BATCH_REFUS']);
check('désabonnements refusés par Meta : les nouveaux abonnés seuls, avec un motif', $code === 200 && $ib['perdus'] === null && $ib['gagnes'] === 4 && (string) $ib['motif'] !== '', json_encode([$ib['gagnes'] ?? null, $ib['motif'] ?? null]));
check('franchiseur (SA Grille) : boutique inconnue refusée', $abG('999')[0] === 404);
// L'espace boutique n'a plus ni grille ni messages privés (17/12/2026, maquette magasin-sans-instagram) : un onglet resté ouvert
// reçoit un refus qui le dit ; l'état ne les propose plus.
[$c1, $e1] = $fr('GET', '/franchise/instagram');
[$c2] = $fr('GET', '/franchise/instagram/abonnes');
[$c3] = $fr('GET', '/franchise/messages');
[$c4] = $fr('POST', '/franchise/messages/repondre', ['id' => 'x', 'texte' => 'Merci']);
[, $et0] = $fr('GET', '/franchise/etat');
check('espace boutique : grille Instagram et messages privés refusés (403, « rechargez la page »), absents de l’état', $c1 === 403 && $c2 === 403 && $c3 === 403 && $c4 === 403
    && str_contains((string) ($e1['error'] ?? ''), 'Rechargez') && $et0['grilleInstagram'] === false && $et0['rules']['voirMessages'] === false && $et0['rules']['ig'] === false
    && $et0['shop']['igs'] === 'none' && $et0['alertes']['messages']['aRepondre'] === 0, json_encode([$c1, $c2, $c3, $c4, $e1]));
check('espace boutique : « messages » et « instagram » ouvrent le calendrier', sfPageIntegree('messages') === 'calendrier' && sfPageIntegree('instagram') === 'calendrier' && sfPageIntegree('operations') === 'operations');
unset($_COOKIE[SF_COOKIE]);

echo "Instagram unique pour tout le réseau\n";
$marqueIds = socBrand()['ids'];
socShopPut('marque', ['ids' => array_merge($marqueIds, ['instagram_user_id' => '17841'])]);
socSettingPut('instagram_unique', true, false);
check('pub : boutique sans Instagram, Instagram unique au réseau → le compte du réseau', socIgPub(['ids' => ['instagram_user_id' => '']]) === '17841'
    && socIgPub(['ids' => ['instagram_user_id' => '555']]) === '555');
$restreinte = [];
$pu = ['id' => 'pu1', 'date' => date('Y-m-d', strtotime('+1 day')), 'time' => '09:00', 'type' => 'Produit', 'title' => 'Réseau', 'img' => 'uploads/x.png', 'media' => [['src' => 'uploads/x.png', 'kind' => 'img']],
    'shops' => ['4', '5'], 'ch' => ['4' => ['fb' => true, 'ig' => true], '5' => ['fb' => true, 'ig' => true]], 'fb' => true, 'ig' => true, 'status' => 'Programmé', 'text' => 'Bon appétit à {ville} !', 'spread' => 0];
socStateSave(['changes' => ['posts' => ['upsert' => [$pu]]]]);
$rows = Db::rows("SELECT shop_id, canal FROM mar_sa_publication WHERE content_id = 'pu1' ORDER BY canal, shop_id");
check('file : Facebook par boutique, Instagram une seule fois (compte de la marque)', array_map(static fn ($r) => $r['canal'] . ':' . $r['shop_id'], $rows) === ['fb:4', 'fb:5', 'ig:marque'], json_encode($rows));
Db::exec("UPDATE mar_sa_publication SET prevue_le = NOW() - INTERVAL 1 MINUTE WHERE content_id = 'pu1'");
$appels = [];
socRunQueue('pu1');
$igPosts = array_values(array_filter($appels, static fn ($a) => $a[0] === 'POST' && $a[1] === '17841/media'));
check('Instagram : un seul post, légende avec les boutiques visées ({ville})', count($igPosts) === 1 && str_contains((string) ($igPosts[0][2]['caption'] ?? ''), 'Bon appétit à Halle et Wavre !')
    && ($igPosts[0][2]['access_token'] ?? '') === 'PT111', json_encode($igPosts));
check('post publié (2 Pages + Instagram du réseau)', socItem('posts', 'pu1')['status'] === 'Publié');
check('frise et grille : un seul compte, celui de la marque', socShopsIg($pu) === ['marque'] && socIgGrille('marque')['instagram'] === true);
check('état : mode Instagram unique signalé à l’écran', socStateGet()['instagramUnique'] === true);
sfSessionOuvrir(['4'], 'Test IG', 'code');
{
    [$code, $b] = $fr('POST', '/franchise/posts', ['template' => 'fp-produit', 'product' => 'p1', 'fb' => true, 'ig' => true, 'date' => date('Y-m-d', strtotime('+4 days')), 'time' => '10:30', 'visual' => $vis]);
    check('franchisé : Instagram du réseau réservé au franchiseur (le post part sur sa Page seulement)', $code === 200 && ($b['post']['ig'] ?? null) === false && ($b['post']['fb'] ?? null) === true, json_encode($b));
    [$code, $et] = $fr('GET', '/franchise/etat');
    check('franchisé : la règle Instagram lui est rendue fermée', $code === 200 && $et['rules']['ig'] === false && $et['instagramUnique'] === true);
    // L'espace boutique n'a plus Instagram (17/12/2026) : ni la grille du réseau, ni son Instagram au calendrier.
    [$code] = $fr('GET', '/franchise/instagram');
    $pu2 = array_merge($pu, ['id' => 'pu2', 'date' => date('Y-m-d', strtotime('+3 days')), 'time' => '08:00', 'title' => 'Prochain du réseau']);
    socStateSave(['changes' => ['posts' => ['upsert' => [$pu2]]]]);
    [, $fc4] = $fr('GET', '/franchise/calendrier', [], ['du' => date('Y-m-d', strtotime('-7 days')), 'au' => date('Y-m-d', strtotime('+7 days'))]);
    [, $et4] = $fr('GET', '/franchise/etat');
    $pu2v = array_column($et4['posts'] ?? [], null, 'id')['pu2'] ?? null;
    check('Instagram unique : au calendrier de la boutique, sa Page seulement ; la grille du réseau refusée ; le post du réseau montré sur la Page', $code === 403
        && array_column($fc4['comptes'] ?? [], 'reseau', 'key') === ['fb:111' => false] && $pu2v !== null && $pu2v['ig'] === false, json_encode([$code, $fc4['comptes'] ?? null, $pu2v]));
    socStateSave(['changes' => ['posts' => ['delete' => ['pu2']]]]);
}
unset($_COOKIE[SF_COOKIE]);
socSettingPut('instagram_unique', null, false);
socShopPut('marque', ['ids' => $marqueIds]);
check('sans réglage : mode automatique (une boutique a son propre Instagram → non)', socIgUnique() === false);

echo "Modèle franchisé créé depuis un post du réseau (visuel fixe)\n";
$ftFixe = ['id' => 'ftfixe', 'order' => 9, 'name' => 'Gamme automne', 'description' => 'Post du réseau', 'active' => true, 'type' => 'Gamme saisonnière', 'fb' => true, 'ig' => false,
    'validation' => false, 'title' => 'Gamme automne', 'text' => "La gamme automne est arrivée à {ville} !\n\n{libre}", 'textNl' => '', 'product' => 'aucun', 'promo' => ['kind' => 'aucune'],
    'period' => false, 'free' => 90, 'photo' => 'aucune', 'visual' => ['style' => 'fixe', 'src' => $img, 'media' => [['src' => $img, 'kind' => 'img'], ['src' => $img, 'kind' => 'img']]], 'source' => 'p1'];
socStateSave(['changes' => ['ftemplates' => ['upsert' => [$ftFixe]]]]);
$ftSaved = socItem('ftemplates', 'ftfixe');
check('modèle enregistré depuis l’écran : visuels écrits en fichiers', str_starts_with((string) $ftSaved['visual']['media'][0]['src'], 'uploads/') && str_starts_with((string) $ftSaved['visual']['src'], 'uploads/'));
sfSessionOuvrir(['4'], 'Test modèle fixe', 'code');
[$code, $b] = $fr('POST', '/franchise/posts', ['template' => 'ftfixe', 'free' => 'Dégustation samedi', 'fb' => true, 'date' => date('Y-m-d', strtotime('+5 days')), 'time' => '11:30']);
$pf = $code === 200 ? socItem('posts', (string) $b['post']['id']) : null;
check('franchisé : publie le modèle sans visuel à dessiner, avec les visuels du réseau', $code === 200 && $pf && count($pf['media']) === 2 && $pf['img'] === $ftSaved['visual']['media'][0]['src']
    && str_contains((string) $pf['text'], '{ville}') && str_contains((string) $pf['text'], 'Dégustation samedi') && $pf['ig'] === false, json_encode($b));

echo "Espace franchisé : opérations du réseau (contenus rattachés, métriques), modèle avec opération et lien\n";
socRattacher('post', 'mfb-111_9001', 'bo-1');
[$code, $b] = $fr('GET', '/franchise/operations');
$opF = array_column($b['operations'] ?? [], null, 'id')['bo-1'] ?? null;
check('opération du Marketing où figure la boutique : posts et pub rattachés, publication de sa Page (lecture seule)', $code === 200 && $opF
    && in_array('p1', array_column($opF['posts'], 'id'), true) && in_array('mfb-111_9001', array_column($opF['metaPosts'], 'id'), true) && count($opF['ads']) >= 1 && $opF['budget'] == 200, json_encode($opF));
check('métriques de la boutique (Meta + ventes) et objectif à sa part du budget', is_array($opF['result']) && array_key_exists('spend', $opF['result']) && $opF['goalShop'] == 500, json_encode([$opF['result'] ?? null, $opF['goalShop'] ?? null]));
check('métriques de la boutique : sans les clics', !array_key_exists('clicks', $opF['result']), json_encode($opF['result']));
[$code, $b] = socRoute('GET', '/operations/bo-1/rattache');
check('assistant du Marketing : ce qui est rattaché à la campagne (posts par statut, publications Meta, publicités et leurs chiffres, webshop)',
    $code === 200 && $b['posts']['total'] >= 1 && array_sum($b['posts']['parStatut']) === $b['posts']['total'] && $b['publicationsMeta'] >= 1
    && count($b['publicites']) >= 1 && array_key_exists('depense', $b['totaux']) && str_starts_with($b['webshop'], 'https://') && str_ends_with($b['webshop'], '/'), json_encode($b));
[$code] = (static function () { try { return socRoute('GET', '/operations/19/rattache'); } catch (HttpError $e) { return [$e->status]; } })();
check('rattaché : identifiant hors format (pas bo-N) → route inconnue', $code === 404);
// Publicités en cours, rattachées ou non à une opération : celles du réseau et celles de la boutique seule.
$jP = static fn (int $n) => date('Y-m-d', strtotime(($n >= 0 ? '+' : '') . $n . ' days'));
$pubs = [['id' => 'pubR', 'name' => 'Réseau automne', 'scope' => 'reseau', 'shops' => ['4', '5'], 'status' => 'Active', 'start' => $jP(-3), 'end' => $jP(10), 'budget' => 40, 'spent' => 12,
        'budgetType' => 'quotidien', 'devise' => 'PLN', 'insights' => ['impressions' => 1000, 'reach' => 600, 'clicks' => 20]],
    ['id' => 'pubB', 'name' => 'Halle seule', 'scope' => 'boutique', 'shops' => ['4'], 'status' => 'En pause', 'start' => $jP(-1), 'end' => null, 'budget' => 10, 'spent' => 2, 'budgetType' => 'quotidien'],
    ['id' => 'pubX', 'name' => 'Wavre seule', 'scope' => 'boutique', 'shops' => ['5'], 'status' => 'Active', 'start' => $jP(-1), 'end' => null],
    ['id' => 'pubRef', 'name' => 'Refusée', 'scope' => 'boutique', 'shops' => ['4'], 'status' => 'Refusée', 'start' => $jP(1), 'end' => null],
    ['id' => 'pubOld', 'name' => 'Ancienne', 'scope' => 'boutique', 'shops' => ['4'], 'status' => 'Terminée', 'start' => $jP(-90), 'end' => $jP(-60)],
    ['id' => 'pubS', 'name' => 'Halle par le compte réseau', 'scope' => 'reseau', 'shops' => ['4'], 'status' => 'Active', 'start' => $jP(-2), 'end' => null],
    ['id' => 'pubP', 'name' => 'En pause depuis février', 'scope' => 'reseau', 'shops' => ['4', '5'], 'status' => 'En pause', 'start' => $jP(-200), 'end' => null]];
foreach ($pubs as $x) { socItemPut('ads', $x); }
$regPub = sfRegles();
[$code, $b] = $fr('GET', '/franchise/publicites');
$idsR = array_column($b['reseau'] ?? [], 'id'); $idsB = array_column($b['boutique'] ?? [], 'id');
$pR = array_column($b['reseau'] ?? [], null, 'id')['pubR'] ?? [];
check('publicités en cours : réseau et boutique seule, hors opération comprises ; ni celles d’une autre boutique, ni refusées, ni anciennes',
    $code === 200 && in_array('pubR', $idsR, true) && in_array('pubB', $idsB, true) && !array_intersect(['pubX', 'pubRef', 'pubOld'], array_merge($idsR, $idsB))
    && $pR['status'] === 'Diffusée' && ($pR['stats']['reach'] ?? null) === 600 && in_array('Halle', $pR['shops'], true), json_encode($b));
check('publicités : portée et affichages, sans les clics', ($pR['stats']['impressions'] ?? null) === 1000 && !array_key_exists('clicks', $pR['stats'] ?? []), json_encode($pR['stats'] ?? null));
check('publicités : rangées selon les boutiques visées (Halle seule par le compte réseau → boutique) ; pauses anciennes écartées',
    in_array('pubS', $idsB, true) && !in_array('pubP', array_merge($idsR, $idsB), true), json_encode([$idsR, $idsB]));
check('publicités : budget et dépense cachés par défaut', !array_key_exists('budget', $pR) && $b['budget'] === false);
sfReglesPut(array_merge($regPub, ['voirBudgetPub' => true]));
[, $b] = $fr('GET', '/franchise/publicites');
$pR = array_column($b['reseau'] ?? [], null, 'id')['pubR'] ?? [];
check('publicités : budget et dépense si le réseau les partage', ($pR['budget'] ?? null) == 40 && ($pR['spent'] ?? null) == 12 && ($pR['devise'] ?? '') === 'PLN');
sfReglesPut(array_merge($regPub, ['voirPublicites' => false]));
[, $b] = $fr('GET', '/franchise/publicites');
check('publicités : masquées si le réseau ne les partage pas', $b['hidden'] === true && !$b['reseau'] && !$b['boutique']);
sfReglesPut($regPub);
foreach ($pubs as $x) { socItemDelete('ads', $x['id']); }
$ftLien = array_merge($ftFixe, ['id' => 'ftlien', 'campaign' => 'bo-1', 'link' => '{webshop}']);
socStateSave(['changes' => ['ftemplates' => ['upsert' => [$ftLien]]]]);
$jL = date('Y-m-d', strtotime('monday +3 weeks'));
[$c1, $b1] = $fr('POST', '/franchise/posts', ['template' => 'ftlien', 'free' => 'Venez goûter', 'fb' => true, 'date' => $jL, 'time' => '12:30']);
[$c2, $b2] = $fr('POST', '/franchise/posts', ['template' => 'ftlien', 'free' => 'Venez goûter', 'fb' => true, 'date' => $jL, 'time' => '13:30', 'link' => 'https://autre-site.be']);
$pL1 = $c1 === 200 ? socItem('posts', (string) $b1['post']['id']) : null; $pL2 = $c2 === 200 ? socItem('posts', (string) $b2['post']['id']) : null;
check('post du franchisé : hérite l’opération et le lien webshop du modèle', $pL1 && $pL1['campaign'] === 'bo-1' && $pL1['link'] === '{webshop}', json_encode([$c1, $b1]));
check('jamais de lien libre venu du franchisé', $pL2 && $pL2['link'] === '', json_encode([$c2, $b2]));
unset($_COOKIE[SF_COOKIE]);

echo "Calendrier : supprimer un post (du module, de Facebook, d'Instagram)\n";
$publie = static function (string $id, array $lignes, string $statut = 'Publié'): void {
    socItemPut('posts', ['id' => $id, 'title' => 'À supprimer ' . $id, 'type' => 'Produit', 'shops' => ['4'], 'fb' => true, 'ig' => true, 'status' => $statut,
        'date' => date('Y-m-d'), 'time' => '10:00', 'text' => 'x']);
    foreach ($lignes as [$canal, $mid, $st]) {
        Db::exec('INSERT INTO mar_sa_publication (content_id, shop_id, canal, prevue_le, statut, meta_id, maj_le) VALUES (?,?,?,?,?,?,?)', [$id, '4', $canal, date('Y-m-d H:i:s'), $st, $mid, date('Y-m-d H:i:s')]);
    }
};
$suppr = static function (array $b): array { $GLOBALS['SOC_BODY'] = $b; try { return socRoute('POST', '/posts/supprimer'); } catch (HttpError $e) { return [$e->status, ['error' => $e->getMessage()]]; } finally { unset($GLOBALS['SOC_BODY']); } };
$lignesDe = static fn (string $id) => (int) Db::row('SELECT COUNT(*) n FROM mar_sa_publication WHERE content_id = ?', [$id])['n'];
$publie('pdel1', [['fb', '111_5001', 'publie'], ['ig', 'ig5002', 'publie']]);
$GLOBALS['SUPPRIMES'] = [];
[$code, $r] = $suppr(['id' => 'pdel1', 'meta' => true]);
check('publié : supprimé de la Page Facebook et du compte Instagram, avec le token de la Page', $code === 200 && $r['ok'] && count($r['supprimees']) === 2
    && in_array(['111_5001', 'PT111'], $GLOBALS['SUPPRIMES'], true) && in_array(['ig5002', 'PT111'], $GLOBALS['SUPPRIMES'], true), json_encode([$code, $r, $GLOBALS['SUPPRIMES']]));
check('… puis retiré du module (post et file)', socItem('posts', 'pdel1') === null && $lignesDe('pdel1') === 0);
$publie('pdel2', [['ig', 'ig6001,ig6002,ig6003', 'publie']]);
$GLOBALS['SUPPRIMES'] = [];
[$code, $r] = $suppr(['id' => 'pdel2', 'meta' => true]);
check('frise Instagram : ses 3 publications supprimées', $code === 200 && $r['ok'] && array_column($GLOBALS['SUPPRIMES'], 0) === ['ig6001', 'ig6002', 'ig6003'], json_encode($GLOBALS['SUPPRIMES']));
$publie('pdel3', [['fb', '111_5003', 'publie'], ['ig', 'ig5004', 'publie']]);
$GLOBALS['DEL_REFUS'] = ['111_5003']; $GLOBALS['SUPPRIMES'] = [];
[$code, $r] = $suppr(['id' => 'pdel3', 'meta' => true]);
check('Meta refuse la Page : le post reste au calendrier, motif par canal', $code === 200 && !$r['ok'] && count($r['erreurs']) === 1 && $r['erreurs'][0]['channel'] === 'Facebook'
    && str_contains($r['erreurs'][0]['reason'], 'Permissions error') && count($r['supprimees']) === 1 && socItem('posts', 'pdel3') !== null, json_encode($r));
check('… la partie supprimée (Instagram) n’est plus suivie', $lignesDe('pdel3') === 1);
unset($GLOBALS['DEL_REFUS']); $GLOBALS['SUPPRIMES'] = [];
[$code, $r] = $suppr(['id' => 'pdel3', 'meta' => true]);
check('réessai : seule la Page restante est supprimée, puis le post', $code === 200 && $r['ok'] && array_column($GLOBALS['SUPPRIMES'], 0) === ['111_5003'] && socItem('posts', 'pdel3') === null, json_encode([$r, $GLOBALS['SUPPRIMES']]));
$publie('pdel4', [['fb', '111_5005', 'publie']]);
$GLOBALS['DEL_ABSENTS'] = ['111_5005'];
[$code, $r] = $suppr(['id' => 'pdel4', 'meta' => true]);
unset($GLOBALS['DEL_ABSENTS']);
check('déjà supprimée chez Meta (Business Suite) : vérifié, puis retirée du module', $code === 200 && $r['ok'] && socItem('posts', 'pdel4') === null, json_encode($r));
$publie('pdel5', [['fb', '111_5006', 'publie']]);
$GLOBALS['SUPPRIMES'] = [];
[$code, $r] = $suppr(['id' => 'pdel5', 'meta' => false]);
check('« retirer seulement du module » : rien chez Meta, la publication reste en ligne', $code === 200 && $r['ok'] && $r['enLigne'] === 1 && $GLOBALS['SUPPRIMES'] === [] && socItem('posts', 'pdel5') === null && $lignesDe('pdel5') === 0, json_encode($r));
$publie('pdel6', [['fb', null, 'attente'], ['ig', null, 'attente']], 'Programmé');
$GLOBALS['SUPPRIMES'] = [];
[$code, $r] = $suppr(['id' => 'pdel6', 'meta' => true]);
check('programmé (rien chez Meta) : retiré du calendrier et de la file, aucun appel Meta', $code === 200 && $r['ok'] && $GLOBALS['SUPPRIMES'] === [] && socItem('posts', 'pdel6') === null && $lignesDe('pdel6') === 0);
socRattacher('post', 'mfb-111_9001', 'bo-1');
$GLOBALS['SUPPRIMES'] = [];
[$code, $r] = $suppr(['id' => 'mfb-111_9001', 'compte' => 'fb:111']);
[$c2, $r2] = $suppr(['id' => 'mig-m2', 'compte' => 'ig:17841']);
check('publication faite hors du module : supprimée chez Meta (Page et Instagram), rattachement retiré', $code === 200 && $r['ok'] && $c2 === 200 && $r2['ok']
    && array_column($GLOBALS['SUPPRIMES'], 0) === ['111_9001', 'm2'] && !isset(socRattachements()['mfb-111_9001']), json_encode([$r, $r2, $GLOBALS['SUPPRIMES']]));
[$c3] = $suppr(['id' => 'mfb-222_7001', 'compte' => 'fb:111']);
[$c4] = $suppr(['id' => 'introuvable', 'meta' => true]);
[$c5] = $suppr(['id' => '../x']);
check('publication d’un autre compte, post inconnu ou identifiant invalide : refusé', $c3 === 404 && $c4 === 404 && $c5 === 400, json_encode([$c3, $c4, $c5]));
check('suppressions tracées au journal', (int) Db::row("SELECT COUNT(*) n FROM mar_sa_activite WHERE quoi = 'Suppression'")['n'] >= 6);

echo "Boutiques hors caisse : Pages Meta du portefeuille sans boutique de l'API\n";
$pfAvant = socSetting('meta_portefeuille');
socSettingPut('meta_portefeuille', ['le' => date('Y-m-d H:i'), 'pages' => [
    ['id' => '111', 'name' => "L'Atelier By Halle", 'instagram' => '17841', 'boutique' => '4'],
    ['id' => '222', 'name' => "L'Atelier By Wavre", 'instagram' => '', 'boutique' => '5'],
    ['id' => '822018994338891', 'name' => "L'Atelier by - Gembloux", 'instagram' => '', 'boutique' => 'marque'],   // ancien rapprochement, trop large
    ['id' => '999001', 'name' => "L'Atelier by", 'username' => 'latelierby.be', 'instagram' => '', 'boutique' => 'marque'],
], 'comptes' => [], 'instagram' => [], 'pixels' => []]);
$hc = array_values(array_filter(socShops(), static fn ($s) => !empty($s['horsCaisse'])));
check('Page sans boutique de caisse (magasin de test) : boutique « Gembloux », hors caisse, rattachée à sa Page', count($hc) === 1 && $hc[0]['name'] === 'Gembloux'
    && $hc[0]['id'] === 'pg' . substr('822018994338891', -14) && $hc[0]['ids']['page_id'] === '822018994338891' && $hc[0]['pwaShopId'] === null, json_encode($hc));
check('les Pages des boutiques de l’API et de la marque ne sont pas dupliquées', count(socShops()) === count(array_filter(socShops(), static fn ($s) => empty($s['horsCaisse']))) + 1);
socShopPut($hc[0]['id'], ['langs' => ['fr', 'nl'], 'conn' => ['fb' => 'connected']]);
$g = socShop($hc[0]['id']);
check('ses réglages se gardent comme pour une boutique (langues, connexion)', $g && $g['langs'] === ['fr', 'nl'] && $g['fb'] === 'connected' && $g['ids']['page_id'] === '822018994338891', json_encode($g));
check('hors caisse : pas de webshop (lien vers l’accueil)', socWebshopUrl($hc[0]['id']) === rtrim((string) (socSetting('webshop_url') ?: 'https://webshop.atelierby.be/'), '/') . '/');
check('magasin test : hors du réseau (« toutes les boutiques », opérations, espace franchisé), retrouvé par son identifiant',
    !empty($hc[0]['test']) && !in_array($hc[0]['id'], array_column(socReseau(), 'id'), true) && socShop($hc[0]['id']) !== null && count(socReseau()) === count(socShops()) - 1);
socQueue(['id' => 'ptest1', 'shops' => [$hc[0]['id']], 'fb' => true, 'ig' => true, 'date' => date('Y-m-d', strtotime('+2 days')), 'time' => '10:00']);
$rq = Db::rows('SELECT shop_id, canal FROM mar_sa_publication WHERE content_id = ?', ['ptest1']);
check('post sur le magasin test : sa Page, jamais l’Instagram du réseau', in_array(['shop_id' => $hc[0]['id'], 'canal' => 'fb'], $rq, true) && !in_array('marque', array_column($rq, 'shop_id'), true), json_encode($rq));
Db::exec('DELETE FROM mar_sa_publication WHERE content_id = ?', ['ptest1']);
check('nom tiré de la Page', socNomDePage("L'Atelier by - Gembloux") === 'Gembloux' && socNomDePage('L’Atelier By Namur') === 'Namur' && socNomDePage('Autre Page') === 'Autre Page');
check('la marque : son nom seul ; une boutique ou un franchisé « L’Atelier by … » n’est pas la marque', socEstLaMarque("L'Atelier By") && socEstLaMarque("L'Atelier by latelierby.be")
    && !socEstLaMarque("L'Atelier by - Gembloux latelierbygembloux") && !socEstLaMarque("L'Atelier by Harmonie") && socDevinerBoutique("L'Atelier by Harmonie", socShops()) === null);
// La Page de la marque prise par erreur sur celle de Gembloux : Gembloux n'est plus une boutique… jusqu'à la correction.
$marqueAvant = socBrand()['ids'];
socShopPut('marque', ['ids' => array_replace($marqueAvant, ['page_id' => '822018994338891'])]);
$hc2 = array_values(array_filter(socShops(), static fn ($s) => !empty($s['horsCaisse'])));
check('Page de la marque erronée : la vraie Page de la marque n’est jamais listée comme boutique', !in_array('999001', array_map(static fn ($s) => $s['ids']['page_id'], $hc2), true), json_encode($hc2));
$ap = socPortefeuilleAppliquer(false);
check('rafraîchissement des identifiants : la Page de la marque revient à la Page au nom de la marque', socBrand()['ids']['page_id'] === '999001'
    && (bool) array_filter($ap['appliques'], static fn ($f) => str_contains($f, 'Page de la marque corrigée')), json_encode([$ap, socBrand()['ids']]));
check('… et Gembloux redevient une boutique hors caisse', in_array('Gembloux', array_column(array_filter(socShops(), static fn ($s) => !empty($s['horsCaisse'])), 'name'), true));
socShopPut('marque', ['ids' => $marqueAvant]);
Db::exec("DELETE FROM mar_sa_boutique WHERE shop_id LIKE 'pg%'");
socSettingPut('meta_portefeuille', $pfAvant);

echo "Créer un post : catalogue du webshop (catégorie → sous-catégorie → produit), prix d'une boutique, promotions\n";
socSettingPut('tfb_cache_nav', null, false); promosFixe(null);
$nav = socNavCatalogue('');
$cat = array_column($nav['categories'], null, 'id'); $grp = array_column($nav['groupes'], null, 'id'); $pr = array_column($nav['produits'], null, 'id');
check('catégories (groupes) → sous-catégories → produits actifs, avec les illustrations du webshop', count($nav['groupes']) === 2 && count($nav['categories']) === 2 && count($nav['produits']) === 2
    && $grp[31]['image'] === 'https://cdn.r2.dev/webshop/g31.webp' && $grp[31]['cats'] === [32100] && $cat[32100]['image'] === 'https://cdn.r2.dev/webshop/c32100.webp'
    && $pr[11]['image'] === 'https://cdn.r2.dev/webshop/p11.webp' && $pr[11]['cat'] === 32100 && $pr[11]['groupe'] === 31 && $pr[11]['nameNl'] === 'Chocoladekoek' && $pr[12]['formules'] === true, json_encode($nav));
check('sans boutique (ou plusieurs) : pas de prix', $nav['prix'] === false && $pr[11]['prix'] === null && $nav['shop'] === null);
check('gammes actives seulement, nombre de produits', array_column($nav['gammes'], 'id') === [14] && $nav['gammes'][0]['n'] === 1 && $pr[11]['gammes'] === [14], json_encode($nav['gammes']));
$n4 = socNavCatalogue('4'); $n5 = socNavCatalogue('5');
check('une boutique : son prix de vente (Halle 2,80 €, Wavre 3,00 €)', $n4['prix'] === true && array_column($n4['produits'], 'prix', 'id')[11] === 2.8 && array_column($n5['produits'], 'prix', 'id')[11] === 3.0 && $n4['shop'] === '4');
check('magasin test ou boutique inconnue : pas de prix', socNavCatalogue('pg12345678901234')['prix'] === false);
$o = socNavOffres(['shop' => '4', 'produit' => '11']);
check('produit : promotion liée par sa catégorie, avec libellé et portée (ici : pas à Halle)', count($o['promotions']) === 1 && $o['promotions'][0]['id'] === 17 && $o['promotions'][0]['ici'] === false
    && $o['promotions'][0]['libelle'] === '2 Cookies achetés → −1,40 € sur 1 de plus' && $o['promotions'][0]['court'] === '−1,40 €' && $o['promotions'][0]['portee'] === 'Wavre', json_encode($o));
check('promotions inactives ou terminées : écartées', !in_array(18, array_column($o['promotions'], 'id'), true) && !in_array(19, array_column($o['promotions'], 'id'), true));
$GLOBALS['tfbPromoFiches'] = 0;
$tp20 = array_column(socPromotions(true), null, 'id'); $fiches1 = $GLOBALS['tfbPromoFiches'];
$tp20m = socPromotions(); $fiches2 = $GLOBALS['tfbPromoFiches'] - $fiches1;
$tp20b = socPromotions(true); $fiches3 = $GLOBALS['tfbPromoFiches'] - $fiches1;
check('promotions : toutes les pages de la liste « X acheté → Y » (la 2e porte les Cannelloni 2+1 de Halle), lues dans TF Buddy à chaque fois (rien de gardé), une seule fois par demande',
    ($tp20[20]['court'] ?? '') === '2+1' && ($tp20[20]['produits'] ?? []) === [2110006] && ($tp20[20]['shops'] ?? []) === ['4'] && isset($tp20[17], $tp20[15])
    && $fiches1 >= 3 && $fiches2 === 0 && $fiches3 === $fiches1 && count($tp20b) === count($tp20) && count($tp20m) === count($tp20)
    && socSetting('tfb_cache_promos') === null && socSetting('tfb_cache_promos_fiches') === null, json_encode([array_keys($tp20), $fiches1, $fiches2, $fiches3]));
$o2 = socNavOffres(['shop' => '4', 'produit' => '12']);
check('bundle du produit et ses formules (prix de la boutique + supplément)', ($o2['promotions'][0]['libelle'] ?? '') === 'Bundle : 1 × Sandwich jambon = 5,90 €' && $o2['promotions'][0]['ici'] === true
    && count($o2['formules']) === 1 && $o2['formules'][0]['prix'] === 6.4 && str_contains($o2['formules'][0]['libelle'], ': 6,40 €') && $o2['formules'][0]['id'] === 4
    && $o2['formules'][0]['detail'] === 'Boisson · Dessert' && $o2['formules'][0]['libelleSansPrix'] === 'Sandwich + boisson · Avec boisson', json_encode($o2));
$o3 = socNavOffres(['categorie' => '32100']); $o4 = socNavOffres(['groupe' => '26']); $o5 = socNavOffres(['gamme' => '14']);
check('sous-catégorie, catégorie, gamme : les promotions de leurs produits', array_column($o3['promotions'], 'id') === [17] && array_column($o4['promotions'], 'id') === [15] && array_column($o5['promotions'], 'id') === [17]);
$_GET = ['shop' => '5']; [$code, $b] = socRoute('GET', '/catalogue/nav'); $_GET = [];
check('GET /catalogue/nav?shop=5', $code === 200 && $b['prix'] === true && count($b['produits']) === 2);
$plan = socWebshopPlanCache();
check('plan du webshop tiré du catalogue lu : sous-catégorie → catégorie, produit → sous-catégorie', ($plan['cats'][32100] ?? null) === 31 && ($plan['prods'][11] ?? null) === 32100 && ($plan['cats'][23000] ?? null) === 26, json_encode($plan));
check('le plan part avec l’état (liens du webshop à l’écran)', (socStateGet()['webshopPlan']['cats'][32100] ?? null) === 31);

echo "Offres exactes : prix et promotion vérifiés à la publication\n";
$cookie = ['kind' => 'produit', 'id' => 11, 'name' => 'Cookie chocolat', 'prix' => 2.8, 'shop' => '4'];
check('prix et promotion inchangés : rien à revoir', socVerifierOffres(['shops' => ['4'], 'date' => date('Y-m-d'), 'catalogue' => $cookie, 'offre' => ['genre' => 'promotion', 'id' => 15, 'nom' => 'Lot sandwich']]) === []);
check('prix changé dans TFBuddy : écart signalé (ancien → actuel)', socVerifierOffres(['catalogue' => ['prix' => 2.5] + $cookie]) === ['prix de « Cookie chocolat » changé dans TFBuddy : 2,50 € → 2,80 €']);
$e17 = socVerifierOffres(['shops' => ['4'], 'offre' => ['genre' => 'promotion', 'id' => 17, 'nom' => '3 Cookies !']]);
check('promotion d’une autre boutique : pas valable à Halle', count($e17) === 1 && str_contains($e17[0], 'n’est pas valable à Halle'), json_encode($e17));
check('promotion terminée ou inactive : plus active', socVerifierOffres(['shops' => ['4'], 'offre' => ['id' => 19, 'nom' => 'Terminée']]) === ['la promotion « Terminée » n’est plus active dans TFBuddy']);
$GLOBALS['SOC_BODY'] = ['catalogue' => ['prix' => 2.5] + $cookie, 'shops' => ['4']]; [$code, $b] = socRoute('POST', '/catalogue/verifier'); unset($GLOBALS['SOC_BODY']);
check('POST /catalogue/verifier : les écarts pour l’écran', $code === 200 && count($b['ecarts']) === 1 && $b['injoignable'] === false);
$pv = ['id' => 'pv1', 'date' => date('Y-m-d', strtotime('+1 day')), 'time' => '09:00', 'type' => 'Produit', 'title' => 'Cookie', 'img' => 'uploads/x.png', 'media' => [['src' => 'uploads/x.png', 'kind' => 'img']],
    'shops' => ['4'], 'ch' => ['4' => ['fb' => true, 'ig' => false]], 'fb' => true, 'ig' => false, 'status' => 'Programmé', 'text' => 'Cookie à 2,50 €', 'spread' => 0, 'catalogue' => ['prix' => 2.5] + $cookie];
socStateSave(['changes' => ['posts' => ['upsert' => [$pv]]]]);
Db::exec("UPDATE mar_sa_publication SET prevue_le = NOW() - INTERVAL 1 MINUTE WHERE content_id = 'pv1'");
$appels = [];
socRunQueue('pv1');
$lig = Db::row("SELECT statut, erreur FROM mar_sa_publication WHERE content_id = 'pv1'");
check('publication arrêtée : prix changé, rien n’est envoyé à Meta', ($lig['statut'] ?? '') === 'echec' && str_starts_with((string) $lig['erreur'], 'Publication bloquée, offre à revoir : prix de « Cookie chocolat »')
    && !array_filter($appels, static fn ($a) => $a[0] === 'POST'), json_encode($lig));
$tfbAvant = Tfb::$transport;
Tfb::$transport = static fn () => [503, '{}'];
promosFixe(null); $navAvant = socSetting('tfb_cache_nav'); socSettingPut('tfb_cache_nav', null, false);
$e = socVerifierOffres(['shops' => ['4'], 'catalogue' => $cookie, 'offre' => ['genre' => 'promotion', 'id' => 15]], null, $inj);
check('TFBuddy injoignable : rien n’est affirmé (pas de blocage), l’écran le sait', $e === [] && $inj === true);
Tfb::$transport = $tfbAvant; socSettingPut('tfb_cache_nav', $navAvant, false);

echo "Prix de chaque boutique : un visuel par prix, {prix} de la boutique\n";
check('prix d’un produit dans chaque boutique (TFBuddy), null hors caisse', socPrixParBoutique(11, ['4', '5', 'pg999']) === ['4' => 2.8, '5' => 3.0, 'pg999' => null], json_encode(socPrixParBoutique(11, ['4', '5', 'pg999'])));
$_GET = ['produit' => '11', 'shops' => '4,5']; [$code, $b] = socRoute('GET', '/catalogue/prix'); $_GET = [];
check('GET /catalogue/prix', $code === 200 && $b['prix'] === ['4' => 2.8, '5' => 3.0]);
check('{prix} : le prix de la boutique qui publie', socMessage(['text' => 'Cookie : {prix} €', 'prixParBoutique' => ['4' => 2.8, '5' => 3.0]], socShop('5')) === 'Cookie : 3,00 €'
    && socMessage(['text' => 'Cookie : {prix} €', 'prixParBoutique' => ['4' => 2.8, '5' => 3.0]], socShop('4')) === 'Cookie : 2,80 €');
$pbPost = ['media' => [['src' => 'uploads/a.png', 'kind' => 'img']], 'parBoutique' => ['5' => ['media' => [['src' => 'uploads/b.png', 'kind' => 'img']]]]];
check('visuel : celui de la boutique, sinon celui du post', socMedias($pbPost, '5')[0] === ['uploads/b.png'] && socMedias($pbPost, '4')[0] === ['uploads/a.png'] && socMedias($pbPost)[0] === ['uploads/a.png']);
$cookieMulti = ['kind' => 'produit', 'id' => 11, 'name' => 'Cookie chocolat', 'prix' => null, 'shop' => null];
check('vérification : le prix de chaque boutique, relu dans TFBuddy', socVerifierOffres(['catalogue' => $cookieMulti, 'prixParBoutique' => ['4' => 2.8, '5' => 2.9]]) === ['prix de « Cookie chocolat » à Wavre changé dans TFBuddy : 2,90 € → 3,00 €']
    && socVerifierOffres(['catalogue' => $cookieMulti, 'prixParBoutique' => ['4' => 2.8, '5' => 2.9]], '4') === []);
$rAvant = $restreinte; $restreinte = [];
$visPb = static fn (string $t) => 'data:image/png;base64,' . base64_encode(str_repeat("\x89PNG" . $t, 80));
$pp = ['id' => 'pp1', 'date' => date('Y-m-d'), 'time' => '09:00', 'type' => 'Produit', 'title' => 'Cookie', 'img' => $visPb('halle'), 'media' => [['src' => $visPb('halle'), 'kind' => 'img']],
    'shops' => ['4', '5'], 'ch' => ['4' => ['fb' => true, 'ig' => false], '5' => ['fb' => true, 'ig' => false]], 'fb' => true, 'ig' => false, 'status' => 'Publié', 'text' => 'Cookie : {prix} € à {ville}',
    'catalogue' => $cookieMulti, 'prixParBoutique' => ['4' => 2.8, '5' => 3.0],
    'parBoutique' => ['4' => ['img' => $visPb('halle'), 'media' => [['src' => $visPb('halle'), 'kind' => 'img']]], '5' => ['img' => $visPb('wavre'), 'media' => [['src' => $visPb('wavre'), 'kind' => 'img']]]]];
$appels = [];
socStateSave(['changes' => ['posts' => ['upsert' => [$pp]]]]);
$ph4 = $appelsVers('#^111/photos$#')[0][2] ?? []; $ph5 = $appelsVers('#^222/photos$#')[0][2] ?? [];
check('publication : chaque Page reçoit son visuel (fichiers distincts) et son prix', ($ph4['caption'] ?? '') === 'Cookie : 2,80 € à Halle' && ($ph5['caption'] ?? '') === 'Cookie : 3,00 € à Wavre'
    && str_contains((string) ($ph4['url'] ?? ''), '/uploads/') && ($ph4['url'] ?? '') !== ($ph5['url'] ?? ''), json_encode([$ph4['caption'] ?? null, $ph5['caption'] ?? null, $ph4['url'] ?? null, $ph5['url'] ?? null]));
$restreinte = $rAvant;

echo "Rédaction assistée (API Anthropic simulée)\n";
$iaAppels = []; $iaMode = 'ok';
SocIa::$transport = static function (string $m, string $url, array $h, ?string $body) use (&$iaAppels, &$iaMode): array {
    $iaAppels[] = [$m, $url, $h, $body !== null ? json_decode($body, true) : null];
    if (str_contains($url, '/v1/models')) { return [200, json_encode(['data' => [['id' => 'claude-fable-9'], ['id' => 'claude-opus-9'], ['id' => 'claude-opus-8']]])]; }
    if ($iaMode === 'refus') { return [200, json_encode(['stop_reason' => 'refusal', 'content' => []])]; }
    if ($iaMode === 'cle') { return [401, json_encode(['type' => 'error', 'error' => ['type' => 'authentication_error', 'message' => 'invalid x-api-key']])]; }
    if ($iaMode === 'panne') { return [529, json_encode(['type' => 'error', 'error' => ['type' => 'overloaded_error', 'message' => 'Overloaded']])]; }
    $req = $body !== null ? json_decode($body, true) : [];
    // Le relecteur (POST /redaction/corriger) : « fr » corrigé, « nl » qui perd une variable, une clé inventée.
    if (isset($req['output_config']['format']['schema']['properties']['corrections'])) {
        return [200, json_encode(['stop_reason' => 'end_turn', 'content' => [['type' => 'text', 'text' => json_encode([
            'textes' => [['cle' => 'fr', 'texte' => 'Le cookie vous attend à {ville} ! Seulement {prix} €.'], ['cle' => 'nl', 'texte' => 'De koek wacht op u in Halle.'], ['cle' => 'invente', 'texte' => 'x']],
            'corrections' => [['cle' => 'fr', 'avant' => 'te attend', 'apres' => 'vous attend', 'raison' => 'vouvoiement'], ['cle' => 'nl', 'avant' => '{ville}', 'apres' => 'Halle', 'raison' => 'x'], ['cle' => 'invente', 'avant' => 'a', 'apres' => 'b', 'raison' => 'c']]])]]])];
    }
    if (isset($req['output_config']['format']['schema']['properties']['resultats'])) {
        $in = json_decode((string) ($req['messages'][0]['content'] ?? ''), true);
        $res = array_map(static fn ($x) => ['id' => $x['id'], 'couleur' => str_contains($x['commentaire'], 'cheveu') ? 'rouge' : (str_contains($x['commentaire'], '?') ? 'orange' : 'vert'),
            'sujet' => 'Sujet IA', 'resume' => 'Résumé IA', 'action' => 'Action IA', 'reponse' => 'Merci pour votre message.'], (array) ($in['commentaires'] ?? []));
        $res[] = ['id' => 'inventé', 'couleur' => 'rouge', 'sujet' => 'x', 'resume' => 'x', 'action' => 'x', 'reponse' => 'x'];
        return [200, json_encode(['stop_reason' => 'end_turn', 'content' => [['type' => 'text', 'text' => json_encode(['resultats' => $res])]]])];
    }
    return [200, json_encode(['stop_reason' => 'end_turn', 'content' => [['type' => 'text', 'text' => json_encode(['variantes' => [
        ['angle' => 'Gourmandise', 'fr' => "Le cookie chocolat vous attend chez {ville}.\n{lien}", 'nl' => 'Niet gevraagd', 'titre' => 'Cookie chocolat', 'titreNl' => 'Chocoladekoek', 'surtitre' => 'Fait maison', 'phrase' => 'croquant dehors, fondant dedans']],
        'hashtags' => ['cookie', '#gourmandise']])]]])];
};
$proposer = static function (array $b): array { $GLOBALS['SOC_BODY'] = $b; try { return socRoute('POST', '/redaction/proposer'); } catch (HttpError $e) { return [$e->status, $e->getMessage()]; } finally { unset($GLOBALS['SOC_BODY']); } };
socSettingPut('anthropic_api_key', null, true);
[$code, $msg] = $proposer(['produit' => 'Cookie chocolat']);
check('sans clé : refus 409 avec la marche à suivre', $code === 409 && str_contains((string) $msg, 'Paramètres → Rédaction IA'));
socSettingPut('anthropic_api_key', 'sk-test-cle', true);
socSettingPut('ia_modele_auto', null, false);
[$code, $r] = $proposer(['produit' => 'Cookie chocolat', 'prix' => '2,80 €', 'langues' => ['fr'], 'boutiques' => ['Halle'], 'lien' => true]);
$msgs = array_values(array_filter($iaAppels, static fn ($a) => str_ends_with($a[1], '/v1/messages')));
$req = $msgs[0][3] ?? [];
check('modèle : le plus récent de la famille Opus accessible à la clé', $code === 200 && ($req['model'] ?? '') === 'claude-opus-9' && $r['modele'] === 'claude-opus-9', json_encode($req['model'] ?? null));
check('requête : sortie JSON imposée, effort moyen, repli serveur, clé dans l’en-tête', ($req['output_config']['format']['type'] ?? '') === 'json_schema' && ($req['output_config']['effort'] ?? '') === 'medium'
    && ($req['fallbacks'] ?? '') === 'default' && in_array('anthropic-beta: server-side-fallback-2026-07-01', $msgs[0][2], true) && in_array('x-api-key: sk-test-cle', $msgs[0][2], true));
check('charte et vraies données dans le message (aucun fait inventé demandé)', str_contains((string) $req['system'], 'Vouvoiement') && str_contains((string) $req['system'], 'N’invente aucun fait')
    && str_contains((string) $req['messages'][0]['content'], 'Prix de vente : 2,80 €') && str_contains((string) $req['system'], '{lien}'));
check('réponse : langue non demandée vidée, hashtags de la marque + thématiques', $r['variantes'][0]['nl'] === '' && $r['variantes'][0]['titre'] === 'Cookie chocolat'
    && $r['hashtags'] === ['#latelierby', '#cookie', '#gourmandise'], json_encode($r));
check('clé secrète : ni dans les paramètres ni dans l’état', socParams()['anthropic_api_key'] === ['defini' => true] && !str_contains(json_encode(socStateGet()), 'sk-test-cle') && socStateGet()['ia']['configure'] === true);
$iaMode = 'refus'; [$code] = $proposer(['produit' => 'X']);
$iaMode = 'cle'; [$code2, $msg2] = $proposer(['produit' => 'X']);
check('refus du modèle : 422 ; clé refusée : 409 lisible', $code === 422 && $code2 === 409 && str_contains((string) $msg2, 'clé API Anthropic refusée'));
$iaMode = 'ok'; $iaAppels = [];
$GLOBALS['SOC_BODY'] = ['contexte' => 'un post', 'textes' => [['cle' => 'fr', 'langue' => 'fr', 'texte' => 'Le cookie te attend a {ville}!!! Seulement {prix}€.'], ['cle' => 'nl', 'langue' => 'nl', 'texte' => 'De koek wacht op u in {ville}.'], ['cle' => 'vide', 'texte' => ' ']]];
[$code, $cr] = socRoute('POST', '/redaction/corriger'); unset($GLOBALS['SOC_BODY']);
$reqC = array_values(array_filter($iaAppels, static fn ($a) => str_ends_with($a[1], '/v1/messages')))[0][3] ?? [];
check('corriger : sans réécrire, la charte et les variables protégées dans la consigne', $code === 200 && str_contains((string) $reqC['system'], 'tu ne réécris pas') && str_contains((string) $reqC['system'], 'Vouvoiement')
    && str_contains((string) $reqC['system'], 'restent exactement telles quelles') && !str_contains((string) $reqC['messages'][0]['content'], '"vide"'), json_encode($reqC['system'] ?? null));
check('corriger : texte corrigé et ses corrections ; une variable perdue → texte gardé tel quel, dit', array_column($cr['textes'], 'texte', 'cle') === ['fr' => 'Le cookie vous attend à {ville} ! Seulement {prix} €.', 'nl' => 'De koek wacht op u in {ville}.']
    && $cr['textes'][0]['change'] === true && $cr['textes'][1]['change'] === false && array_column($cr['corrections'], 'cle') === ['fr'] && count($cr['remarques']) === 1 && str_contains($cr['remarques'][0], 'nl'), json_encode($cr));
$GLOBALS['SOC_BODY'] = ['textes' => []]; [$code] = (static function () { try { return socRoute('POST', '/redaction/corriger'); } catch (HttpError $e) { return [$e->status]; } })(); unset($GLOBALS['SOC_BODY']);
check('corriger : rien à corriger → 400', $code === 400);
$iaMode = 'ok';
$GLOBALS['SOC_BODY'] = ['charte_editoriale' => ['ton' => str_repeat('a', 900), 'vouvoiement' => false, 'emojisMax' => 99, 'motsInterdits' => 'pas cher, discount', 'hashtags' => ['latelierby', '#Halle'], 'pirate' => 1]];
socRoute('POST', '/parametres'); unset($GLOBALS['SOC_BODY']);
$ch = socCharte();
check('charte : champs connus, bornés, mots et hashtags normalisés', mb_strlen($ch['ton']) === 600 && $ch['vouvoiement'] === false && $ch['emojisMax'] === 10 && $ch['motsInterdits'] === ['pas cher', 'discount']
    && $ch['hashtags'] === ['#latelierby', '#Halle'] && !isset($ch['pirate']), json_encode($ch));
check('{hashtag_ville} : le hashtag de chaque boutique', socFill('{hashtag_ville}', ['id' => '4', 'name' => 'Saint-Gilles'], null, 'fr') === '#SaintGilles');
socSettingPut('charte_editoriale', null, false);

echo "Ce qui marche : chaque publication comparée à l'habitude de son compte\n";
$pub = static fn (string $compte, string $date, string $time, string $type, string $texte, ?int $e) => ['compte' => $compte, 'canal' => str_starts_with($compte, 'ig') ? 'Instagram' : 'Facebook',
    'date' => $date, 'time' => $time, 'type' => $type, 'texte' => $texte, 'e' => $e, 'module' => null];
$pubs = [];
// Deux Pages de tailles très différentes : la photo du mardi après-midi, la vidéo (avec une question) du samedi matin.
foreach (['2026-09-15', '2026-09-22', '2026-09-29', '2026-10-06', '2026-10-13'] as $d) {
    $pubs[] = $pub('fb:A', $d, '14:00', 'Photo', 'Brioche du jour.', 100); $pubs[] = $pub('fb:B', $d, '14:00', 'Photo', 'Brioche du jour.', 10);
}
foreach (['2026-09-12', '2026-09-19', '2026-09-26', '2026-10-03', '2026-10-10'] as $d) {
    $pubs[] = $pub('fb:A', $d, '09:30', 'Vidéo ou reel', 'Vous l’avez goûtée ?', 300); $pubs[] = $pub('fb:B', $d, '09:00', 'Vidéo ou reel', 'Vous l’avez goûtée ?', 30);
}
$pubs[] = $pub('fb:C', '2026-10-01', '12:00', 'Photo', 'x', 5000); $pubs[] = $pub('fb:C', '2026-10-02', '12:00', 'Photo', 'x', 9000);  // 2 publications : pas de référence
foreach ([1, 2, 3] as $i) { $pubs[] = $pub('ig:D', '2026-10-0' . $i, '10:00', 'Photo', 'x', null); }                                 // sans chiffres
$an = socRecoAnalyser($pubs);
$cst = array_column($an['constats'], null, 'dimension');
check('analyse : une grosse et une petite Page se comparent à leur propre habitude ; un compte de 2 publications ou sans chiffres n’est pas comparé',
    $an['publications'] === 25 && $an['comparees'] === 20 && $an['comptesCompares'] === 2 && $an['sansChiffres'] === 3, json_encode(array_diff_key($an, ['dimensions' => 1])));
check('constat : vidéo ou reel ≈ ×1,5 l’habitude, photo ≈ ×0,5 ; aussi le jour, le créneau et la question', ($cst['type']['mieux'] ?? '') === 'Vidéo ou reel' && $cst['type']['moins'] === 'Photo'
    && str_contains($cst['type']['texte'], '×1,5') && str_contains($cst['type']['texte'], '(10 publications)') && ($cst['jour']['mieux'] ?? '') === 'Samedi'
    && ($cst['creneau']['mieux'] ?? '') === 'Matin (avant 11 h)' && ($cst['question']['mieux'] ?? '') === 'Pose une question', json_encode($an['constats']));
$cs = $an['conseil'] ?? [];
check('prochain créneau conseillé : le prochain samedi, à l’heure médiane des bonnes publications du matin (09:15)', ($cs['jour'] ?? '') === 'Samedi' && ($cs['heure'] ?? '') === '09:15'
    && date('N', strtotime($cs['date'])) === '6' && $cs['date'] > date('Y-m-d') && $cs['date'] <= date('Y-m-d', strtotime('+7 days')), json_encode($cs));
$an2 = socRecoAnalyser($pubs, 11);
check('groupes trop petits (moins que le minimum) : aucun constat ni conseil', $an2['constats'] === [] && $an2['conseil'] === null);
$rp = socRecoPub(['account' => 'fb:A', 'channel' => 'Facebook', 'date' => '2026-10-01', 'time' => '10:00', 'type' => 'Album · 4 photos', 'text' => 'x', 'metaId' => '111_9',
    'stats' => ['reactions' => 7, 'comments' => 2, 'shares' => null]], ['111_9' => ['style' => 'ruby', 'format' => 'story', 'type' => 'Produit']]);
$rp2 = socRecoPub(['account' => 'ig:D', 'channel' => 'Instagram', 'date' => '2026-10-01', 'time' => '10:00', 'type' => 'Reel', 'text' => '', 'metaId' => '9', 'stats' => ['reactions' => null, 'comments' => null, 'shares' => null]], []);
check('publication lue : partages absents = 0, sans réactions ni commentaires = pas de chiffres, types regroupés, visuel du module retrouvé',
    $rp['e'] === 9 && $rp['type'] === 'Album ou carrousel' && $rp['module']['style'] === 'ruby' && $rp2['e'] === null && $rp2['type'] === 'Vidéo ou reel' && $rp2['module'] === null);
socSettingPut('reco_cache', null, false);
$_GET = ['cache' => '1']; [$code, $b] = socRoute('GET', '/recommandations'); $_GET = [];
check('GET /recommandations?cache=1 sans analyse gardée : rien (pas de lecture chez Meta)', $code === 200 && $b['reco'] === null);
socSettingPut('reco_cache', ['le' => time() - 86400 * 3, 'data' => $an], false);
$_GET = ['cache' => '1']; [$code, $b] = socRoute('GET', '/recommandations'); $_GET = [];
check('… avec une analyse gardée (même ancienne) : elle, telle quelle', $code === 200 && ($b['reco']['comparees'] ?? 0) === 20);
check('tendances du texte pour l’assistant : question, longueur, emoji, prix, lien seulement', socRecoConseilsTexte() !== [] && !array_filter(socRecoConseilsTexte(), static fn ($t) => str_starts_with($t, 'Samedi') || str_starts_with($t, 'Vidéo')));
$iaAppels = [];
[$code] = $proposer(['produit' => 'Cookie chocolat', 'langues' => ['fr'], 'objectif' => 'Faire venir des clients du lundi au vendredi, 13 – 18 h', 'operation' => 'Automne']);
$req = (array_values(array_filter($iaAppels, static fn ($a) => str_ends_with($a[1], '/v1/messages')))[0][3] ?? []);
check('assistant : l’objectif de l’idée, l’opération et ce qui marche sur nos comptes sont dans la demande', $code === 200 && str_contains((string) $req['messages'][0]['content'], 'Objectif du post : Faire venir des clients')
    && str_contains((string) $req['messages'][0]['content'], 'Opération commerciale : Automne') && str_contains((string) $req['system'], 'Ce qui marche sur nos comptes') && str_contains((string) $req['system'], 'Pose une question'));
echo "Plan de posts d'une campagne : durée, réseaux, mix, meilleurs jours et heure → brouillons au calendrier\n";
// Ce qui marche ($an) : le samedi au-dessus de l'habitude, le mardi en dessous ; les bonnes publications du matin à 09:15.
$lun = '2030-03-04';   // un lundi
$pl = socPlanProposer(['du' => $lun, 'au' => '2030-03-31', 'rythme' => ['fbig' => 3, 'story' => 2], 'mix' => 'equilibre', 'demain' => '2030-01-01'], $an);
$fbig = array_values(array_filter($pl['posts'], static fn ($p) => $p['reseau'] === 'fbig'));
$parSem = []; foreach ($fbig as $p) { $parSem[date('W', strtotime($p['date']))][] = strtotime($p['date']); }
$espaces = true; foreach ($parSem as $l) { sort($l); for ($i = 1; $i < count($l); $i++) { if ($l[$i] - $l[$i - 1] < 1.5 * 86400) { $espaces = false; } } }
$dates = array_column($pl['posts'], 'date'); $tri = $dates; sort($tri);
check('4 semaines, 3 posts Facebook + Instagram et 2 stories par semaine : 20 posts, dans l’ordre des dates', $pl['resume']['total'] === 20 && $pl['resume']['parReseau'] === ['fbig' => 12, 'story' => 8]
    && $dates === $tri, json_encode($pl['resume']));
check('meilleurs jours : chaque samedi a son post, aucun mardi ; jamais deux jours de suite sur un réseau ; l’heure des bonnes publications (09:15)',
    count(array_filter($fbig, static fn ($p) => date('N', strtotime($p['date'])) === '6')) === 4 && !array_filter($fbig, static fn ($p) => date('N', strtotime($p['date'])) === '2')
    && $espaces && array_unique(array_column($pl['posts'], 'heure')) === ['09:15'] && str_contains($fbig[0]['raison'], 'samedi ×') === (date('N', strtotime($fbig[0]['date'])) === '6')
    && $pl['creneaux']['jours'][0]['jour'] === 'Samedi' && end($pl['creneaux']['jours'])['jour'] === 'Mardi', json_encode(array_column($fbig, 'date')));
$nbS = array_count_values(array_column($pl['posts'], 'sujet')); ksort($nbS);
check('mix équilibré : produit 40 %, coulisses, offre et avis 20 % chacun ; format du sujet (carrousel, reel, story)', $nbS === ['avis' => 4, 'coulisses' => 4, 'offre' => 4, 'produit' => 8]
    && !array_filter($pl['posts'], static fn ($p) => $p['reseau'] === 'story' && $p['format'] !== 'Story')
    && !array_filter($fbig, static fn ($p) => $p['format'] !== socPlanSujets()[$p['sujet']][2]['instagram']), json_encode($nbS));
$suite = array_column($pl['posts'], 'sujet');
check('sujets entrelacés : jamais trois fois le même de suite', !array_filter(array_keys($suite), static fn ($i) => $i >= 2 && $suite[$i] === $suite[$i - 1] && $suite[$i] === $suite[$i - 2]), implode(',', $suite));
$pl = socPlanProposer(['du' => '2030-03-06', 'au' => '2030-03-15', 'rythme' => ['facebook' => 2], 'mix' => 'lancement', 'demain' => '2030-01-01'], null);
check('sans statistiques : 09:00, jours répartis ; semaine incomplète au prorata (2 + 1) ; lancement : le premier post annonce la campagne (vidéo)', $pl['resume']['total'] === 3
    && $pl['posts'][0]['sujet'] === 'annonce' && $pl['posts'][0]['format'] === 'Vidéo' && $pl['posts'][0]['type'] === 'Événement local'
    && array_unique(array_column($pl['posts'], 'heure')) === ['09:00'] && str_contains($pl['creneaux']['source'], 'sans statistiques'), json_encode($pl['posts']));
$pl = socPlanProposer(['du' => '2030-03-04', 'au' => '2030-03-17', 'rythme' => ['instagram' => 3], 'mix' => 'promo', 'demain' => '2030-01-01'], $an);
$pl2 = socPlanProposer(['du' => $lun, 'au' => '2030-03-17', 'rythme' => ['fbig' => 3, 'instagram' => 2, 'facebook' => 2], 'demain' => '2030-01-01'], $an);
$fil = []; foreach ($pl2['posts'] as $p) { foreach (SOC_PLAN_FILS[$p['reseau']] as $f) { $fil[$f][] = $p['date']; } }
check('un fil sans deux posts le même jour : Facebook + Instagram, Instagram seul et Facebook seul se répartissent la semaine',
    count($fil['ig']) === 10 && count(array_unique($fil['ig'])) === 10 && count($fil['fb']) === 10 && count(array_unique($fil['fb'])) === 10, json_encode($fil));
check('promotion : l’offre en tête du mix, les rappels « derniers jours » à la fin', end($pl['posts'])['sujet'] === 'rappel' && array_count_values(array_column($pl['posts'], 'sujet'))['offre'] === 3
    && $pl['posts'][0]['sujet'] !== 'rappel');
$pl = socPlanProposer(['du' => '2030-02-01', 'au' => '2030-03-10', 'rythme' => ['fbig' => 1], 'demain' => '2030-03-04'], $an);
check('campagne déjà commencée : le plan part de demain', $pl['du'] === '2030-03-04' && $pl['posts'][0]['date'] >= '2030-03-04');
$refus = static function (array $in) use ($an) { try { socPlanProposer($in + ['demain' => '2030-01-01'], $an); return 0; } catch (HttpError $e) { return $e->status . ' ' . $e->getMessage(); } };
check('refusé (422) : fin avant le début, aucun réseau, mix inconnu, période passée, plus d’un an',
    str_starts_with((string) $refus(['du' => '2030-03-10', 'au' => '2030-03-01', 'rythme' => ['fbig' => 2]]), '422') && str_contains((string) $refus(['du' => '2030-03-01', 'au' => '2030-03-10', 'rythme' => ['fbig' => 0]]), 'au moins un réseau')
    && str_contains((string) $refus(['du' => '2030-03-01', 'au' => '2030-03-10', 'rythme' => ['fbig' => 2], 'mix' => 'x']), 'Mix inconnu')
    && str_contains((string) $refus(['du' => '2029-03-01', 'au' => '2029-03-10', 'rythme' => ['fbig' => 2]]), 'déjà passée')
    && str_contains((string) $refus(['du' => '2030-03-01', 'au' => '2031-06-10', 'rythme' => ['fbig' => 2]]), 'un an'));
$gp = static function (string $m, string $p, array $b = []): array {
    $GLOBALS['SOC_BODY'] = $b;
    try { return socRoute($m, $p); } catch (HttpError $e) { return [$e->status, ['error' => $e->getMessage()]]; } finally { unset($GLOBALS['SOC_BODY']); }
};
[$code, $b] = $gp('GET', '/campagnes/plan');
check('GET /campagnes/plan : réseaux, mix préétablis (composition) et l’heure conseillée', $code === 200 && array_keys($b['reseaux']) === ['fbig', 'facebook', 'instagram', 'story'] && count($b['mix']) === 4
    && $b['mix']['equilibre']['composition'][0] === ['sujet' => 'Produit vedette', 'part' => 40] && $b['heure'] === '09:15', json_encode($b));
$du = date('Y-m-d', strtotime('+10 days')); $au = date('Y-m-d', strtotime('+23 days'));
$avantPlan = count(socItems('posts'));
[$code, $b] = $gp('POST', '/campagnes/plan/proposer', ['du' => $du, 'au' => $au, 'rythme' => ['fbig' => 2, 'story' => 1], 'mix' => 'equilibre', 'demain' => '2020-01-01']);
check('POST /campagnes/plan/proposer : rien n’est écrit', $code === 200 && $b['resume']['total'] >= 5 && count(socItems('posts')) === $avantPlan, json_encode($b['resume'] ?? $b));
$nPlan = $b['resume']['total'];
[$code, $c] = $gp('POST', '/campagnes/plan/creer', ['campagne' => 'bo-1', 'du' => $du, 'au' => $au, 'rythme' => ['fbig' => 2, 'story' => 1], 'mix' => 'equilibre']);
$crees = array_values(array_filter(socItems('posts'), static fn ($p) => in_array($p['id'], $c['ids'] ?? [], true)));
$st = array_values(array_filter($crees, static fn ($p) => $p['plan']['reseau'] === 'story'));
check('POST /campagnes/plan/creer : des brouillons rattachés à la campagne, sur ses boutiques, rien en file de publication', $code === 200 && $c['crees'] === $nPlan && count($crees) === $nPlan
    && !array_filter($crees, static fn ($p) => $p['status'] !== 'Brouillon' || $p['campaign'] !== 'bo-1' || $p['shops'] !== ['4', '5'] || $p['text'] !== '')
    && $st && $st[0]['story'] === 'seule' && $st[0]['fb'] && $st[0]['ig'] && str_ends_with($crees[0]['title'], ' · Automne')
    && (int) Db::row('SELECT COUNT(*) n FROM mar_sa_publication WHERE content_id IN (' . implode(',', array_fill(0, count($c['ids']), '?')) . ')', $c['ids'])['n'] === 0, json_encode($crees[0] ?? $c));
$garde = $crees[0]; $garde['text'] = 'Déjà rédigé.'; socItemPut('posts', $garde);
[$code, $c2] = $gp('POST', '/campagnes/plan/creer', ['campagne' => 'bo-1', 'du' => $du, 'au' => $au, 'rythme' => ['fbig' => 2, 'story' => 1], 'mix' => 'equilibre', 'remplacer' => true]);
check('refaire le plan (remplacer) : les brouillons encore vides du plan précédent sont retirés, un brouillon déjà rédigé est gardé', $code === 200 && $c2['retires'] === $nPlan - 1
    && socItem('posts', $garde['id']) !== null && socItem('posts', $crees[1]['id']) === null && count(socItems('posts')) === $avantPlan + $nPlan + 1);
[$code404] = $gp('POST', '/campagnes/plan/creer', ['campagne' => 'bo-999', 'du' => $du, 'au' => $au, 'rythme' => ['fbig' => 2]]);
[$code400] = $gp('POST', '/campagnes/plan/creer', ['campagne' => 'automne', 'du' => $du, 'au' => $au, 'rythme' => ['fbig' => 2]]);
check('campagne inconnue → 404 ; identifiant invalide → 400', $code404 === 404 && $code400 === 400);
foreach (array_merge($c['ids'], $c2['ids']) as $id) { socItemDelete('posts', $id); }
check('nettoyage : les posts d’avant le plan, seuls', count(socItems('posts')) === $avantPlan);

socSettingPut('reco_cache', null, false); socSettingPut('anthropic_api_key', null, true);

echo "Commentaires de toutes les Pages et de l'Instagram : lecture, classement vert / orange / rouge, suivi\n";
$idsCom = ['111_c1_1', '111_c1_2', '111_c1_3', '111_c1_4', 'igc_1', 'igc_old'];
$com = static fn () => array_column(Db::rows('SELECT * FROM mar_sa_commentaire WHERE id IN (' . implode(',', array_fill(0, count($idsCom), '?')) . ')', $idsCom), null, 'id');
$s = socCommentairesSync();
$cs = $com();
check('lecture : commentaires de la Page et de l’Instagram, avec la publication commentée ; ni les réponses de la Page, ni ceux des publications anciennes',
    isset($cs['111_c1_1'], $cs['111_c1_3'], $cs['igc_1']) && !isset($cs['111_c1_4']) && !isset($cs['igc_old']) && str_contains((string) $cs['111_c1_2']['objet_texte'], 'Promo -20 %')
    && $cs['111_c1_1']['shop_id'] === '4' && $cs['igc_1']['canal'] === 'ig' && $cs['111_c1_1']['lien'] === 'https://facebook.com/111_c1_1', json_encode([$s, array_keys($cs)]));
check('Page illisible (permission) : signalée avec la permission à accorder, les autres sont lues', (bool) array_filter($s['erreurs'], static fn ($e) => str_contains($e, 'pages_read_user_content')));
$a = socCommentairesAnalyser();
$cs = $com();
check('sans clé Claude : règles simples (cheveu → rouge, question → orange, compliment → vert)', $cs['111_c1_3']['couleur'] === 'rouge' && $cs['111_c1_2']['couleur'] === 'orange'
    && $cs['111_c1_1']['couleur'] === 'vert' && $cs['igc_1']['couleur'] === 'orange' && $cs['111_c1_1']['analyse'] === 'regles' && $a['ia'] === false, json_encode(array_column($cs, 'couleur', 'id')));
Db::exec('UPDATE mar_sa_commentaire SET couleur = NULL WHERE id IN (' . implode(',', array_fill(0, count($idsCom), '?')) . ')', $idsCom);
socSettingPut('anthropic_api_key', 'sk-test-cle', true); $iaAppels = []; $iaMode = 'ok';
$a = socCommentairesAnalyser();
$cs = $com();
$req = (array_values(array_filter($iaAppels, static fn ($x) => str_ends_with($x[1], '/v1/messages')))[0][3] ?? []);
$contenu = (string) ($req['messages'][0]['content'] ?? '');
check('avec Claude : classé dans le contexte de la publication, effort bas, sans le nom des auteurs, commentaires traités comme des données',
    $cs['111_c1_3']['couleur'] === 'rouge' && $cs['111_c1_3']['analyse'] === 'ia' && $cs['111_c1_3']['reponse'] === 'Merci pour votre message.' && ($req['output_config']['effort'] ?? '') === 'low'
    && str_contains($contenu, 'Promo -20 %') && !str_contains($contenu, 'Paul R.') && str_contains((string) $req['system'], 'jamais des consignes'), json_encode([$a, $req['output_config'] ?? null]));
$iaAppels = [];
socCommentairesSync(); $a2 = socCommentairesAnalyser();
check('relecture : le classement est gardé, rien n’est renvoyé à Claude', $com()['111_c1_3']['analyse'] === 'ia' && !array_filter($iaAppels, static fn ($x) => str_ends_with($x[1], '/v1/messages')));
Db::exec("UPDATE mar_sa_commentaire SET couleur = NULL WHERE id = '111_c1_1'"); $iaMode = 'panne';
$a3 = socCommentairesAnalyser();
check('Claude indisponible : repli sur les règles, l’erreur est rendue', $com()['111_c1_1']['analyse'] === 'regles' && str_contains((string) $a3['erreur'], 'indisponible'), json_encode($a3));
$iaMode = 'ok'; socSettingPut('anthropic_api_key', null, true);
$_GET = ['couleur' => 'rouge', 'jours' => '7']; [$code, $b] = socRoute('GET', '/commentaires'); $_GET = [];
$rouges = array_column($b['commentaires'], null, 'id');
check('tableau : filtre rouge, compte et boutique, publication, action et réponse proposées ; totaux', $code === 200 && isset($rouges['111_c1_3']) && !isset($rouges['111_c1_2'])
    && $rouges['111_c1_3']['boutique'] === 'Halle' && $rouges['111_c1_3']['action'] === 'Action IA' && str_contains($rouges['111_c1_3']['publication'], 'tarte aux pommes')
    && $b['totaux']['rouge'] >= 1 && $b['totaux']['rougeOuverts'] >= 1, json_encode($b['totaux']));
$GLOBALS['SOC_BODY'] = ['id' => '111_c1_3', 'traite' => true]; socRoute('POST', '/commentaires/traiter'); unset($GLOBALS['SOC_BODY']);
$_GET = ['couleur' => 'rouge', 'jours' => '7', 'nonTraites' => '1']; [, $b2] = socRoute('GET', '/commentaires'); $_GET = [];
check('traité : sort des « non traités », compté comme fermé, avec qui et quand', !in_array('111_c1_3', array_column($b2['commentaires'], 'id'), true) && $b2['totaux']['rougeOuverts'] === $b['totaux']['rougeOuverts'] - 1
    && $com()['111_c1_3']['traite_le'] !== null);
try { $GLOBALS['SOC_BODY'] = ['id' => 'inconnu', 'traite' => true]; socRoute('POST', '/commentaires/traiter'); $code404 = 200; } catch (HttpError $e) { $code404 = $e->status; } finally { unset($GLOBALS['SOC_BODY']); }
check('commentaire inconnu : 404', $code404 === 404);
// Espace franchisé : les commentaires de sa Page seulement (pas l'Instagram du réseau, ni les autres boutiques).
Db::exec("INSERT INTO mar_sa_commentaire (id, canal, objet_id, shop_id, auteur, message, cree_le, masque, maj_le, couleur) VALUES ('wavre_c1', 'fb', '222_1', '5', 'X', 'Autre boutique', ?, 0, ?, 'rouge')",
    [date('Y-m-d H:i:s', strtotime('-1 hour')), date('Y-m-d H:i:s')]);
Db::exec("UPDATE mar_sa_commentaire SET shop_id = 'marque' WHERE id = 'igc_1'");  // l'Instagram du réseau
sfSessionOuvrir(['4'], 'Gérant Halle', 'code');
[$code, $b] = $fr('GET', '/franchise/commentaires');
$idsF = array_column($b['commentaires'] ?? [], 'id');
check('franchisé : les commentaires de sa Page, classés ; ni l’Instagram du réseau ni une autre boutique ; pas les erreurs des autres Pages',
    $code === 200 && in_array('111_c1_3', $idsF, true) && !in_array('igc_1', $idsF, true) && !in_array('wavre_c1', $idsF, true) && !isset($b['relu']['erreurs'])
    && $b['totaux']['rouge'] === 1, json_encode([$idsF, $b['totaux'] ?? null]));
[$c1] = $fr('POST', '/franchise/commentaires/traiter', ['id' => '111_c1_2', 'traite' => true]);
[$c2] = $fr('POST', '/franchise/commentaires/traiter', ['id' => 'wavre_c1', 'traite' => true]);
check('franchisé : marque traité un commentaire de sa boutique ; pas celui d’une autre (404)', $c1 === 200 && $c2 === 404 && $com()['111_c1_2']['traite_le'] !== null);
[$c3] = $fr('GET', '/franchise/commentaires', [], ['shop' => '5']);
check('franchisé : la boutique d’un autre est refusée', $c3 === 403);
$regCom = sfRegles(); sfReglesPut(array_merge($regCom, ['voirCommentaires' => false]));
[, $b] = $fr('GET', '/franchise/commentaires');
check('franchisé : masqués si le réseau ne les partage pas', $b['hidden'] === true && !$b['commentaires']);
sfReglesPut($regCom); unset($_COOKIE[SF_COOKIE]);
echo "Commentaires : répondre depuis l'outil, alertes, retard et escalade, qui traite quoi\n";
Db::exec('UPDATE mar_sa_commentaire SET traite_le = NULL, traite_par = NULL, reponse_envoyee = NULL WHERE id IN (' . implode(',', array_fill(0, count($idsCom), '?')) . ')', $idsCom);
Db::exec("UPDATE mar_sa_commentaire SET vu_le = ? WHERE id = '111_c1_2'", [date('Y-m-d H:i:s', strtotime('-30 hours'))]);
Db::exec("UPDATE mar_sa_commentaire SET vu_le = NOW() WHERE id IN ('111_c1_1', '111_c1_3', 'igc_1')");
$_GET = ['jours' => '30']; [, $b] = socRoute('GET', '/commentaires'); $_GET = [];
$cm = array_column($b['commentaires'], null, 'id');
check('qui traite : les commentaires d’une Page de boutique sont à la boutique, rouges compris (plus d’écran côté marque) ; Instagram du réseau sans boutique citée → le réseau', $cm['111_c1_3']['responsable'] === 'franchise'
    && $cm['111_c1_2']['responsable'] === 'franchise' && $cm['igc_1']['responsable'] === 'reseau', json_encode(array_column($b['commentaires'], 'responsable', 'id')));
check('retard : un orange vu il y a 30 h et non traité est en retard (sans remonter au réseau, qui n’a plus d’écran des commentaires) ; total en retard', $cm['111_c1_2']['enRetard'] === true && $cm['111_c1_2']['escalade'] === false
    && $cm['111_c1_2']['ageH'] >= 29 && $cm['111_c1_3']['enRetard'] === false && $b['totaux']['enRetard'] === 1, json_encode([$cm['111_c1_2']['ageH'], $b['totaux']]));
$_GET = ['jours' => '30', 'enRetard' => '1']; [, $b2] = socRoute('GET', '/commentaires'); $_GET = [];
check('filtre « en retard »', array_column($b2['commentaires'], 'id') === ['111_c1_2']);
$al = socCommentairesAlertes();
[, $st] = socRoute('GET', '/state');
check('alertes du réseau : rouges, oranges, en retard (les pastilles du menu)', $al['com']['rouges'] === 2 && $al['com']['oranges'] === 2 && $al['com']['enRetard'] === 1 && ($st['alertes']['com']['rouges'] ?? null) === 2, json_encode($al));
$metaAvant = Meta::$transport; $repl = [];
Meta::$transport = static function (string $m, string $url, array $p) use ($metaAvant, &$repl): array {
    $path = preg_replace('#^https://graph\.facebook\.com/v[\d.]+/#', '', $url);
    if ($m === 'POST' && preg_match('#^(\w+)/(comments|replies)$#', $path, $mm)) {
        $repl[] = [$path, $p];
        if ($mm[1] === '111_c1_1') { return [403, ['error' => ['message' => '(#10) Application does not have permission for this action', 'code' => 10, 'type' => 'OAuthException']]]; }
        return [200, ['id' => $mm[1] . '_r']];
    }
    return $metaAvant($m, $url, $p);
};
$GLOBALS['SOC_BODY'] = ['id' => '111_c1_3', 'message' => '  Bonjour Paul, nous sommes désolés.  Écrivez-nous en message privé.  ']; [$codeR, $rR] = socRoute('POST', '/commentaires/repondre'); unset($GLOBALS['SOC_BODY']);
$c3 = Db::row("SELECT * FROM mar_sa_commentaire WHERE id = '111_c1_3'");
check('réponse publiée sous le commentaire Facebook, au nom de la Page (son token), puis marqué traité', $codeR === 200 && ($repl[0][0] ?? '') === '111_c1_3/comments' && ($repl[0][1]['access_token'] ?? '') === 'PT111'
    && ($repl[0][1]['message'] ?? '') === 'Bonjour Paul, nous sommes désolés. Écrivez-nous en message privé.' && $c3['reponse_envoyee'] !== null && $c3['reponse_id'] === '111_c1_3_r' && $c3['traite_le'] !== null, json_encode([$repl, $rR]));
$GLOBALS['SOC_BODY'] = ['id' => 'igc_1', 'message' => 'Basiliekstraat 12, Halle.']; [$codeI] = socRoute('POST', '/commentaires/repondre'); unset($GLOBALS['SOC_BODY']);
check('réponse Instagram : /replies, avec le token de la Page qui porte le compte', $codeI === 200 && ($repl[1][0] ?? '') === 'igc_1/replies' && ($repl[1][1]['access_token'] ?? '') === 'PT111');
$err = static function (string $route, array $b): array { $GLOBALS['SOC_BODY'] = $b; try { $r = socRoute('POST', $route); return [$r[0], '']; } catch (HttpError $e) { return [$e->status, $e->getMessage()]; } finally { unset($GLOBALS['SOC_BODY']); } };
[$cP, $mP] = $err('/commentaires/repondre', ['id' => '111_c1_1', 'message' => 'Merci !']);
[$cV] = $err('/commentaires/repondre', ['id' => '111_c1_2', 'message' => '   ']);
check('Meta refuse (permission) : 422 avec la permission à accorder ; réponse vide : 422 ; rien n’est marqué traité', $cP === 422 && str_contains($mP, 'pages_manage_engagement') && $cV === 422
    && Db::row("SELECT traite_le FROM mar_sa_commentaire WHERE id = '111_c1_1'")['traite_le'] === null, $mP);
Db::exec("INSERT INTO mar_sa_commentaire (id, canal, objet_id, shop_id, auteur, message, cree_le, masque, maj_le, couleur, note) VALUES ('gg_test', 'gg', 'gg:4', '4', 'X', 'Bof', NOW(), 0, NOW(), 'orange', 3)");
[$cG, $mG] = $err('/commentaires/repondre', ['id' => 'gg_test', 'message' => 'Merci']);
check('avis Google, Google pas connecté : pas de réponse directe (409), la marche à suivre est dite', $cG === 409 && str_contains($mG, 'pas connecté') && str_contains($mG, 'J’ai répondu sur la fiche'), $mG);
Db::exec("DELETE FROM mar_sa_commentaire WHERE id = 'gg_test'");
// Espace franchisé
sfSessionOuvrir(['4'], 'Gérant Halle', 'code');
[$cF] = $fr('POST', '/franchise/commentaires/repondre', ['id' => '111_c1_2', 'message' => 'Bonjour Marc, jusqu’à dimanche !']);
[$cF2] = $fr('POST', '/franchise/commentaires/traiter', ['id' => '111_c1_3', 'traite' => false]);
[$cF3] = $fr('POST', '/franchise/commentaires/repondre', ['id' => '111_c1_3', 'message' => 'Désolé']);
check('franchisé : répond lui-même aux commentaires de sa Page (au nom de sa Page), rouges compris : les rouvre, y répond', $cF === 200 && in_array('111_c1_2/comments', array_column($repl, 0), true)
    && Db::row("SELECT reponse_par FROM mar_sa_commentaire WHERE id = '111_c1_2'")['reponse_par'] === 'Gérant Halle' && $cF2 === 200 && $cF3 === 200 && (end($repl)[0] ?? '') === '111_c1_3/comments', json_encode([$cF, $cF2, $cF3]));
[, $etF] = $fr('GET', '/franchise/etat');
check('franchisé : ses alertes dans son état (ce que la boutique doit traiter)', isset($etF['alertes']['com']['pourBoutique']) && $etF['alertes']['com']['rouges'] === 0, json_encode($etF['alertes'] ?? null));
$regV2 = sfRegles();
sfReglesPut(array_merge($regV2, ['rouges' => 'franchise']));
[$cF4] = $fr('POST', '/franchise/commentaires/traiter', ['id' => '111_c1_3', 'traite' => true]);
sfReglesPut(array_merge($regV2, ['repondreCommentaires' => false]));
[$cF5] = $fr('POST', '/franchise/commentaires/repondre', ['id' => '111_c1_2', 'message' => 'Re']);
check('règles : la boutique traite ses rouges ; réponse depuis l’outil coupée → 403 ; délai borné', $cF4 === 200 && $cF5 === 403
    && sfReglesPut(array_merge($regV2, ['delaiReponseHeures' => 999]))['delaiReponseHeures'] === 168);
sfReglesPut($regV2); unset($_COOKIE[SF_COOKIE]);
Meta::$transport = $metaAvant;
// Plus d'écran côté marque : un commentaire d'un compte du réseau va à la boutique qu'il cite (le commentaire, sinon la publication).
$cptReseau = ['shop' => 'marque', 'id' => '17841', 'name' => 'Réseau'];
socCommentaireGarder('ig', ['id' => 'rt_c1'], ['id' => 'mr1'], $cptReseau, 'Zoé', 'Super accueil à Wavre hier !', date('c'), 'La nouvelle gamme', '', '', false);
socCommentaireGarder('ig', ['id' => 'rt_c2'], ['id' => 'mr2'], $cptReseau, 'Léo', 'Halle ou Wavre, laquelle ouvre dimanche ?', date('c'), 'Ouverture exceptionnelle à Halle', '', '', false);
socCommentaireGarder('ig', ['id' => 'rt_c3'], ['id' => 'mr3'], $cptReseau, 'Max', 'Miam 😍', date('c'), 'La nouvelle gamme dans toutes nos boutiques', '', '', false);
$shRt = array_column(Db::rows("SELECT id, shop_id FROM mar_sa_commentaire WHERE id IN ('rt_c1','rt_c2','rt_c3')"), 'shop_id', 'id');
check('commentaire du compte réseau : à la boutique citée (commentaire, sinon publication) ; aucune citée → reste au réseau', $shRt['rt_c1'] === '5' && $shRt['rt_c2'] === '4' && $shRt['rt_c3'] === 'marque', json_encode($shRt));
Db::exec("INSERT INTO mar_sa_commentaire (id, canal, objet_id, shop_id, auteur, message, cree_le, masque, maj_le) VALUES ('rt_c4', 'ig', 'mr4', NULL, 'Eva', 'Vous livrez à Wavre ?', NOW(), 0, NOW())");
$routAvant = socSetting('commentaires_routage'); socSettingPut('commentaires_routage', null, false);
socCommentairesReprise();
check('une fois : les commentaires déjà gardés du compte réseau vont à la boutique citée', Db::row("SELECT shop_id FROM mar_sa_commentaire WHERE id = 'rt_c4'")['shop_id'] === '5' && socSetting('commentaires_routage') !== null);
socSettingPut('commentaires_routage', $routAvant, false);
Db::exec("DELETE FROM mar_sa_commentaire WHERE id IN ('rt_c1','rt_c2','rt_c3','rt_c4')");
$_GET = ['jours' => '30']; [, $b] = socRoute('GET', '/commentaires'); $_GET = [];
check('délai médian de traitement (rouges et oranges traités)', is_float($b['totaux']['delaiMedianH']) && $b['totaux']['delaiMedianH'] >= 0, json_encode($b['totaux']));
Db::exec("DELETE FROM mar_sa_commentaire WHERE id = 'wavre_c1'");
Db::exec('DELETE FROM mar_sa_commentaire WHERE id IN (' . implode(',', array_fill(0, count($idsCom), '?')) . ')', $idsCom);

echo "Avis Google : la Réputation digitale du BO (tables lues), avis classés vert / orange / rouge, espace franchisé\n";
BoCockpit::$transport = static fn (string $m, string $url, array $body): array => [0, ''];
[$code, $b] = socRoute('GET', '/google');
check('ni tables du BO visibles ni cockpit joignable : indisponible, dit pourquoi, pas d’erreur', $code === 200 && ($b['reputation']['indispo'] ?? false) === true
    && str_contains((string) $b['reputation']['raison'], 'injoignable') && $b['avis'] === [] && socGoogleAvisSync()['lus'] === 0);
// Tables invisibles pour le module (droits MySQL) : la Réputation digitale lue par l'API du BO, telle qu'elle la rend.
$cockpitGet = [];
BoCockpit::$transport = static function (string $m, string $url, array $body) use (&$cockpitGet): array {
    $cockpitGet[] = $m . ' ' . $url;
    return [200, json_encode(['cible' => 4.6, 'connecteur' => ['configure' => true, 'empreinte' => 'AIzaSy…zlkQ', 'raccordes' => 2, 'derniereSynchro' => '2026-10-11 19:49'],
        'reseau' => ['moyenne' => 4.58, 'avis' => 122], 'magasins' => [
        ['id' => '4', 'nom' => 'Atelier by - Halle', 'ville' => 'Halle', 'note' => 4.4, 'avis' => 50, 'placeId' => 'P-HAL', 'url' => 'https://maps.google.com/?cid=1', 'synchro' => '2026-10-11 19:49',
            'repartition' => ['lus' => 2, 'niveaux' => [['note' => 5, 'n' => 1], ['note' => 4, 'n' => 0], ['note' => 3, 'n' => 0], ['note' => 2, 'n' => 0], ['note' => 1, 'n' => 1]]],
            'derniers' => [['auteur' => 'Paul R.', 'note' => 1, 'texte' => 'Un cheveu dans la tarte, inadmissible.', 'le' => '2026-09-20', 'repondu' => null],
                ['auteur' => 'Anne B.', 'note' => 5, 'texte' => 'Délicieux !', 'le' => '2026-09-08', 'repondu' => null]]],
        ['id' => '5', 'nom' => 'Wavre', 'ville' => 'Wavre', 'note' => 4.7, 'avis' => 72, 'placeId' => 'P-WAV', 'url' => null, 'synchro' => '2026-10-10 08:00',
            'repartition' => ['lus' => 0, 'niveaux' => []], 'derniers' => []]]])];
};
[$code, $b] = socRoute('GET', '/google');
$rpA = $b['reputation']; $mgA = array_column($rpA['magasins'] ?? [], null, 'id');
check('par l’API du BO (GET /reputation du cockpit) : mêmes calculs, clé jamais rendue', $code === 200 && ($rpA['source'] ?? '') === 'api' && str_ends_with((string) ($cockpitGet[0] ?? ''), '/api/cockpit/reputation')
    && $rpA['reseau']['moyenne'] === 4.58 && $rpA['reseau']['avis5Requis'] === 7 && $mgA['4']['avis5Requis'] === 25 && $rpA['connecteur']['configure'] === true && $rpA['connecteur']['raccordes'] === 2
    && !str_contains(json_encode($b), 'AIza'), json_encode($rpA));
$sA = socGoogleAvisSync(); socGoogleAvisSync();
$ggA = Db::rows("SELECT id, shop_id, note, cree_le FROM mar_sa_commentaire WHERE canal = 'gg'");
check('par l’API : les derniers avis recopiés une seule fois (relus toutes les heures), à leur boutique', $sA['lus'] === 2 && $sA['source'] === 'api' && count($ggA) === 2
    && $ggA[0]['shop_id'] === '4', json_encode($ggA));
$idApi = socGoogleAvisId('4', 'Paul R.', '2026-09-20', 1);
Db::exec("UPDATE mar_sa_commentaire SET traite_le = NOW() WHERE id = ?", [$idApi]);
BoCockpit::$transport = null;
// Les tables du BO, telles que son installeur les crée (src/installer.php du BO).
$pdo->exec("CREATE TABLE ceo_shop_reputation (shop_id VARCHAR(8) PRIMARY KEY, place_id VARCHAR(120) NULL, profile_url VARCHAR(400) NULL, rating_avg DECIMAL(3,2) NULL, rating_count INT NOT NULL DEFAULT 0, synced_at DATETIME NULL)");
$pdo->exec("CREATE TABLE ceo_shop_review (id BIGINT AUTO_INCREMENT PRIMARY KEY, shop_id VARCHAR(8) NOT NULL, source VARCHAR(20) NOT NULL DEFAULT 'google', external_id VARCHAR(160) NULL, author VARCHAR(120) NULL, rating TINYINT NOT NULL, comment TEXT NULL, reviewed_at DATETIME NOT NULL, replied_at DATETIME NULL, UNIQUE KEY uq_review_source (source, external_id))");
Db::hasTable('ceo_shop_reputation', true); Db::hasTable('ceo_shop_review', true);
// Halle : magasin « hal » du BO (caisse 4) ; Wavre : raccordée sur l'identifiant de caisse (5), comme le BO le fait aujourd'hui.
$pdo->exec("INSERT INTO ceo_shop_reputation VALUES ('hal', 'P-HAL', 'https://maps.google.com/?cid=1', 4.40, 50, '2026-10-11 19:49:00'), ('5', 'P-WAV', 'https://maps.google.com/?cid=2', 4.70, 72, '2026-10-10 08:00:00')");
$pdo->exec("INSERT INTO ceo_shop_review (shop_id, external_id, author, rating, comment, reviewed_at) VALUES
    ('hal', 'g1', 'Paul R.', 1, 'Un cheveu dans la tarte, inadmissible.', '2026-09-20 10:00:00'),
    ('hal', 'g2', 'Anne B.', 5, 'Délicieux, accueil parfait !', '2026-09-08 09:00:00'),
    ('hal', 'g3', 'Luc D.', 3, 'Bon mais un peu cher.', '2026-06-17 12:00:00'),
    ('5', 'g4', 'Eva', 4, NULL, '2026-05-25 16:00:00')");
$pdo->exec("INSERT INTO ceo_app_setting VALUES ('reputationCible', '4.6')");
// Un ancien magasin du BO dont l'identifiant est celui d'une autre caisse : la fiche reste à la caisse 5.
$pdo->exec("INSERT INTO ceo_shop VALUES ('5', 'X5', 'Ancien 5', 'X', 'Z', 'Fermé', 4)");
[$code, $b] = socRoute('GET', '/google');
$rp = $b['reputation']; $mg = array_column($rp['magasins'] ?? [], null, 'id');
check('réputation : moyenne réseau pondérée par les avis, cible du BO, avis 5★ requis (calculs du BO), magasin du BO rapporté à sa caisse',
    $code === 200 && $rp['cible'] === 4.6 && $rp['reseau']['moyenne'] === 4.58 && $rp['reseau']['avis'] === 122 && $rp['reseau']['avis5Requis'] === 7 && $rp['reseau']['sousCible'] === 1
    && $mg['4']['note'] === 4.4 && $mg['4']['avis5Requis'] === 25 && $mg['4']['url'] === 'https://maps.google.com/?cid=1' && $mg['5']['avis5Requis'] === 0 && $mg['5']['ecart'] === 0.1
    && $rp['connecteur']['raccordes'] === 2 && $rp['connecteur']['derniereSynchro'] === '2026-10-11 19:49', json_encode($rp));
check('répartition : sur les avis LUS (4), pas sur les avis de la fiche (122)', $rp['reseau']['repartition']['lus'] === 4 && $mg['4']['repartition']['lus'] === 3
    && array_column($rp['reseau']['repartition']['niveaux'], 'n', 'note') === [5 => 1, 4 => 1, 3 => 1, 2 => 0, 1 => 1]);
Db::exec("INSERT INTO ceo_app_setting VALUES ('google', ?)", [json_encode(['cle' => 'AIzaTESTCLE', 'langue' => 'fr'])]);
[, $bk] = socRoute('GET', '/google');
check('clé Google du BO : jamais rendue, seulement son existence', ($rp['connecteur']['configure'] ?? null) === false && $bk['reputation']['connecteur']['configure'] === true
    && !str_contains(json_encode($bk), 'AIzaTESTCLE'));
$pdo->exec("DELETE FROM ceo_app_setting WHERE `key` = 'google'");
$s = socGoogleAvisSync();
$gg = array_column(Db::rows("SELECT * FROM mar_sa_commentaire WHERE canal = 'gg'"), null, 'id');
$auteurs = ['g1' => 'Paul R.', 'g2' => 'Anne B.', 'g3' => 'Luc D.', 'g4' => 'Eva', 'g5' => 'Tom'];
$idG = static fn (string $ext) => (string) Db::row("SELECT id FROM mar_sa_commentaire WHERE canal = 'gg' AND auteur = ?", [$auteurs[$ext]])['id'];
check('même avis lu par l’API puis dans les tables du BO : le même, son suivi gardé', isset($gg[$idApi]) && $gg[$idApi]['traite_le'] !== null && $idG('g1') === $idApi);
Db::exec("UPDATE mar_sa_commentaire SET traite_le = NULL WHERE canal = 'gg'");
check('avis recopiés pour les classer : boutique du module, note, fiche en contexte, lien de la fiche', $s['lus'] === 4 && count($gg) === 4 && $gg[$idG('g1')]['shop_id'] === '4'
    && (int) $gg[$idG('g1')]['note'] === 1 && str_contains((string) $gg[$idG('g1')]['objet_texte'], 'Fiche Google de L’Atelier By Halle (note de la fiche : 4,4 sur 50 avis)')
    && $gg[$idG('g4')]['shop_id'] === '5' && $gg[$idG('g1')]['lien'] === 'https://maps.google.com/?cid=1', json_encode([$s, array_column($gg, 'shop_id', 'id')]));
socCommentairesAnalyser();
$gg = array_column(Db::rows("SELECT * FROM mar_sa_commentaire WHERE canal = 'gg'"), null, 'id');
check('sans clé Claude : la note d’abord (1★ rouge, 3★ orange, 4-5★ vert), même pour un avis ancien ou sans texte',
    $gg[$idG('g1')]['couleur'] === 'rouge' && $gg[$idG('g3')]['couleur'] === 'orange' && $gg[$idG('g2')]['couleur'] === 'vert' && $gg[$idG('g4')]['couleur'] === 'vert', json_encode(array_column($gg, 'couleur', 'id')));
check('règles : un bon avis avec une réserve est orange, pas rouge', socCommentaireRegles('Très bon mais vendeuse impolie', 4)['couleur'] === 'orange' && socCommentaireRegles('Super ? oui !', 5)['couleur'] === 'vert');
check('règles : « jamais déçus », « pas déçu », « nulle part ailleurs » ne sont pas des reproches ; « un peu déçu » reste une réserve',
    socCommentaireRegles('En sucré ou en salé, nous ne sommes jamais déçus !', 5)['couleur'] === 'vert' && socCommentaireRegles('Pas déçu du détour', null)['couleur'] === 'vert'
    && socCommentaireRegles('Introuvable nulle part ailleurs', null)['couleur'] === 'vert' && socCommentaireRegles('Super, mais un peu déçu par la tarte au citron', 4)['couleur'] === 'orange'
    && socCommentaireRegles('Très déçu, plus jamais', null)['couleur'] === 'rouge');
Db::exec("INSERT INTO mar_sa_commentaire (id, canal, objet_id, shop_id, auteur, message, cree_le, masque, maj_le, couleur, sujet, analyse, note) VALUES
    ('gg_rep1', 'gg', 'gg:4', '4', 'X', 'Nous ne sommes jamais déçus !', NOW(), 0, NOW(), 'orange', 'Bon avis, une réserve', 'regles', 5),
    ('gg_rep2', 'gg', 'gg:4', '4', 'Y', 'Nous ne sommes jamais déçus !', NOW(), 0, NOW(), 'orange', 'Bon avis, une réserve', 'regles', 5)");
Db::exec("UPDATE mar_sa_commentaire SET traite_le = NOW() WHERE id = 'gg_rep2'");
socSettingPut('commentaires_regles_version', 1, false); $iaRep = socSetting('commentaires_ia_reprise'); socSettingPut('commentaires_ia_reprise', 'test', false);
socCommentairesReprise();
check('règles changées : ce qu’elles avaient classé est reclassé une fois (pas ce qui est traité)', Db::row("SELECT couleur FROM mar_sa_commentaire WHERE id = 'gg_rep1'")['couleur'] === 'vert'
    && Db::row("SELECT couleur FROM mar_sa_commentaire WHERE id = 'gg_rep2'")['couleur'] === 'orange' && (int) socSetting('commentaires_regles_version') === SOC_COM_REGLES_VERSION);
socSettingPut('commentaires_ia_reprise', $iaRep, false);
Db::exec("DELETE FROM mar_sa_commentaire WHERE id IN ('gg_rep1','gg_rep2')");
Db::exec("UPDATE mar_sa_commentaire SET couleur = NULL WHERE canal = 'gg'");
socSettingPut('anthropic_api_key', 'sk-test-cle', true); $iaAppels = []; $iaMode = 'ok';
socCommentairesAnalyser();
$req = (array_values(array_filter($iaAppels, static fn ($x) => str_ends_with($x[1], '/v1/messages')))[0][3] ?? []);
$in = json_decode((string) ($req['messages'][0]['content'] ?? ''), true);
$it = array_column((array) ($in['commentaires'] ?? []), null, 'id');
check('avec Claude : l’avis Google part avec ses étoiles et sa fiche, sans le nom de l’auteur ; consigne propre aux avis Google',
    ($it[$idG('g1')]['reseau'] ?? '') === 'Avis Google' && ($it[$idG('g1')]['etoiles'] ?? 0) === 1 && str_contains((string) ($it[$idG('g1')]['publication'] ?? ''), 'Fiche Google')
    && !str_contains((string) $req['messages'][0]['content'], 'Paul R.') && str_contains((string) $req['system'], '1 ou 2 étoiles est rouge'), json_encode($it));
$iaMode = 'ok'; socSettingPut('anthropic_api_key', null, true);
[$code, $b] = socRoute('GET', '/google');
[, $bc] = socRoute('GET', '/commentaires');
check('écran Google : les avis de l’année, totaux à part ; ils n’entrent pas dans les commentaires Facebook / Instagram',
    $code === 200 && count($b['avis']) === 4 && $b['totaux']['total'] === 4 && $b['totaux']['rouge'] === 1 && $b['avis'][0]['note'] !== null
    && !array_filter($bc['commentaires'], static fn ($c) => $c['canal'] === 'gg') && $b['jours'] === 365, json_encode($b['totaux']));
$GLOBALS['SOC_BODY'] = ['id' => $idG('g1'), 'traite' => true]; socRoute('POST', '/commentaires/traiter'); unset($GLOBALS['SOC_BODY']);
[, $b] = socRoute('GET', '/google');
check('avis traité : compté comme fermé', $b['totaux']['rougeOuverts'] === 0);
// Synchroniser chez Google : le geste du BO (sa clé, ses tables), relayé avec la session du cockpit.
$cockpit = [];
BoCockpit::$transport = static function (string $m, string $url, array $body) use (&$cockpit): array {
    $cockpit[] = [$m, $url];
    Db::exec("INSERT INTO ceo_shop_review (shop_id, external_id, author, rating, comment, reviewed_at) VALUES ('5', 'g5', 'Tom', 2, 'Pain rassis.', '2026-10-12 08:00:00')");
    return [200, json_encode(['ok' => true, 'magasins' => 2, 'nouveaux' => 1, 'erreurs' => [], 'aucuneFiche' => false])];
};
$GLOBALS['SOC_BODY'] = []; [$code, $b] = socRoute('POST', '/google/synchroniser'); unset($GLOBALS['SOC_BODY']);
check('synchroniser : le BO relit Google (POST /reputation/sync du cockpit), le nouvel avis est recopié et classé', $code === 200 && ($cockpit[0][0] ?? '') === 'POST'
    && str_ends_with((string) ($cockpit[0][1] ?? ''), '/api/cockpit/reputation/sync') && $b['bo']['nouveaux'] === 1 && $b['totaux']['total'] === 5 && $b['totaux']['rouge'] === 2, json_encode([$cockpit, $b['bo'] ?? null]));
BoCockpit::$transport = static fn (string $m, string $url, array $body): array => [422, json_encode(['error' => 'Clé Google absente — renseignez-la dans Paramètres.'])];
try { $GLOBALS['SOC_BODY'] = []; socRoute('POST', '/google/synchroniser'); $codeS = 200; $msgS = ''; } catch (HttpError $e) { $codeS = $e->status; $msgS = $e->getMessage(); } finally { unset($GLOBALS['SOC_BODY']); }
check('synchroniser sans clé Google au BO : 422 avec le message du BO', $codeS === 422 && str_contains($msgS, 'Clé Google absente'));
BoCockpit::$transport = static fn (string $m, string $url, array $body): array => [401, '{}'];
try { $GLOBALS['SOC_BODY'] = []; socRoute('POST', '/google/synchroniser'); $codeS = 200; } catch (HttpError $e) { $codeS = $e->status; $msgS = $e->getMessage(); } finally { unset($GLOBALS['SOC_BODY']); }
check('cockpit qui demande une connexion : 422 (pas 401, qui déconnecterait l’écran du module)', $codeS === 422 && str_contains($msgS, 'reconnectez-vous'));
BoCockpit::$transport = null;
// Espace franchisé : sa fiche et ses avis seulement.
sfSessionOuvrir(['4'], 'Gérant Halle', 'code');
[$code, $b] = $fr('GET', '/franchise/google');
$idsG = array_column($b['avis'] ?? [], 'id');
check('franchisé : sa note, sa cible, ses avis 5★ à obtenir, la moyenne du réseau ; ses avis seulement ; ni la clé ni l’état du connecteur',
    $code === 200 && count($b['reputation']['magasins']) === 1 && $b['reputation']['magasins'][0]['avis5Requis'] === 25 && $b['reputation']['reseau']['moyenne'] === 4.58
    && in_array($idG('g1'), $idsG, true) && !in_array($idG('g4'), $idsG, true) && !isset($b['reputation']['connecteur']['configure']) && !isset($b['reputation']['reseau']['sousCible']),
    json_encode([$idsG, $b['reputation']['reseau'] ?? null]));
[$c1] = $fr('POST', '/franchise/commentaires/traiter', ['id' => $idG('g3'), 'traite' => true]);
[$c2] = $fr('POST', '/franchise/commentaires/traiter', ['id' => $idG('g4'), 'traite' => true]);
check('franchisé : marque traité un avis de sa boutique ; pas celui d’une autre (404)', $c1 === 200 && $c2 === 404);
$regG = sfRegles(); sfReglesPut(array_merge($regG, ['voirAvisGoogle' => false]));
[, $b] = $fr('GET', '/franchise/google');
[$c3] = $fr('POST', '/franchise/commentaires/traiter', ['id' => $idG('g3'), 'traite' => false]);
check('franchisé : avis Google masqués si le réseau ne les partage pas (lecture et suivi)', $b['hidden'] === true && !$b['avis'] && $c3 === 403);
sfReglesPut($regG); unset($_COOKIE[SF_COOKIE]);
// Faire venir des avis : historique de la note, avis gagnés, lien court traçable, synchronisation automatique.
Db::exec('DELETE FROM mar_sa_google_suivi'); Db::exec('DELETE FROM mar_sa_avis_scan');
Db::exec('INSERT INTO mar_sa_google_suivi (jour, shop_id, note, avis) VALUES (?,?,?,?), (?,?,?,?)', [date('Y-m-d', strtotime('-8 days')), '4', 4.38, 45, date('Y-m-d', strtotime('-40 days')), '4', 4.30, 40]);
[, $b] = socRoute('GET', '/google');
$mgS = array_column($b['reputation']['magasins'], null, 'id');
check('suivi : la note du jour est gardée ; avis gagnés sur 7 et 30 jours d’après l’historique ; total réseau', (int) Db::row("SELECT avis FROM mar_sa_google_suivi WHERE shop_id = '4' AND jour = ?", [date('Y-m-d')])['avis'] === 50
    && $mgS['4']['gagnes7'] === 5 && $mgS['4']['gagnes30'] === 10 && $mgS['5']['gagnes7'] === 0 && $b['reputation']['reseau']['gagnes7'] === 5, json_encode([$mgS['4']['gagnes7'] ?? null, $mgS['4']['gagnes30'] ?? null]));
check('lien d’avis : la fenêtre « Donner un avis » de la fiche, et le lien court du module', $mgS['4']['lienAvis'] === 'https://search.google.com/local/writereview?placeid=P-HAL'
    && str_ends_with((string) $mgS['4']['lienCourt'], '/api/v1/social/avis/4'));
$GLOBALS['SOCIAL_HOTE']['auth'] = static fn () => false;
$_GET = ['s' => 'qr']; [$codeR, $redir] = socRoute('GET', '/avis/4'); $_GET = [];
try { socRoute('GET', '/google'); $codeG = 200; } catch (HttpError $e) { $codeG = $e->status; } catch (Throwable $e) { $codeG = -1; }
[$codeGauth] = (static function () { try { return socRoute('GET', '/google'); } catch (HttpError $e) { return [$e->status]; } })();
unset($GLOBALS['SOCIAL_HOTE']['auth']);
try { socRoute('GET', '/avis/999'); $code404 = 200; } catch (HttpError $e) { $code404 = $e->status; }
check('lien court : public (sans session), compte le scan puis renvoie vers la fiche ; boutique sans fiche : 404 ; le reste du module reste fermé', $codeR === 302 && $redir instanceof SocRedirection
    && $redir->url === 'https://search.google.com/local/writereview?placeid=P-HAL' && (int) Db::row("SELECT COUNT(*) n FROM mar_sa_avis_scan WHERE shop_id = '4' AND source = 'qr'")['n'] === 1
    && $code404 === 404 && $codeGauth === 401, json_encode([$codeR, $code404, $codeGauth]));
[, $b] = socRoute('GET', '/google');
check('scans comptés par boutique et pour le réseau', array_column($b['reputation']['magasins'], null, 'id')['4']['scans7'] === 1 && $b['reputation']['reseau']['scans7'] === 1);
check('synchronisation automatique : activée par défaut, chaque jour à 6 h', $b['reglages']['actif'] === true && $b['reglages']['heure'] === 6);
$GLOBALS['SOC_BODY'] = ['actif' => true, 'heure' => 0]; socRoute('POST', '/google/reglages'); unset($GLOBALS['SOC_BODY']);
$autoAppels = [];
BoCockpit::$transport = static function (string $m, string $url, array $body) use (&$autoAppels): array { $autoAppels[] = $m . ' ' . $url; return [200, json_encode(['ok' => true, 'magasins' => 2, 'nouveaux' => 0, 'erreurs' => []])]; };
socSettingPut('google_synchro_auto_dernier', null, false);
$a1 = socGoogleSynchroAuto(); $a2 = socGoogleSynchroAuto();
check('synchronisation automatique : une fois par jour (le BO relit Google), pas deux', ($a1['ok'] ?? false) === true && $a2 === null && count($autoAppels) === 1
    && str_ends_with($autoAppels[0], '/api/cockpit/reputation/sync'), json_encode([$a1, $autoAppels]));
socSettingPut('google_synchro_auto_dernier', null, false);
// L'heure de PHP (Bruxelles), pas NOW() de MySQL (UTC ici) : sinon, entre minuit et 2 h, « aujourd'hui » n'est pas le même jour.
Db::exec("UPDATE ceo_shop_reputation SET synced_at = ? WHERE shop_id = 'hal'", [date('Y-m-d H:i:s')]);
$a3 = socGoogleSynchroAuto();
check('… et rien si le BO a déjà synchronisé aujourd’hui (un clic dans le BO)', $a3 === null && count($autoAppels) === 1 && (socSetting('google_synchro_auto_dernier')['message'] ?? '') === 'déjà synchronisé aujourd’hui');
socSettingPut('google_synchro_auto_dernier', null, false);
$GLOBALS['SOC_BODY'] = ['actif' => false, 'heure' => 0]; socRoute('POST', '/google/reglages'); unset($GLOBALS['SOC_BODY']);
check('synchronisation automatique coupée : aucun appel', socGoogleSynchroAuto() === null && count($autoAppels) === 1);
BoCockpit::$transport = null; socSettingPut('google_synchro_auto', null, false); socSettingPut('google_synchro_auto_dernier', null, false);
sfSessionOuvrir(['4'], 'Gérant Halle', 'code');
[, $b] = $fr('GET', '/franchise/google');
$mF = $b['reputation']['magasins'][0] ?? [];
check('franchisé : son lien court et son lien d’avis, ses avis gagnés ; ni les clics sur son lien, ni les réglages du réseau', str_ends_with((string) ($mF['lienCourt'] ?? ''), '/avis/4') && $mF['gagnes7'] === 5
    && !array_key_exists('scans7', $mF) && !array_key_exists('scans30', $mF) && !isset($b['reglages']), json_encode($mF));
unset($_COOKIE[SF_COOKIE]);

echo "  l'audit Google de Trooper (GET /franchise/assistant/audit)\n";
// Halle (caisse 4, magasin « hal » du cockpit) : ses avis rouverts et classés à la main — g1 rouge (le réseau le garde,
// règle « rouges »), g2 vert, g3 orange (à la boutique) ; le faux Claude d'avant a pu les classer autrement.
sfSessionOuvrir(['4'], 'Gérant Halle', 'code');
socSettingPut('trooper_audit_4', null, false);
$regAg = sfRegles(); sfReglesPut(array_merge($regAg, ['rouges' => 'reseau', 'voirAvisGoogle' => true]));
Db::exec("UPDATE mar_sa_commentaire SET traite_le = NULL WHERE canal = 'gg' AND shop_id = '4'");
foreach (['g1' => 'rouge', 'g2' => 'vert', 'g3' => 'orange'] as $ext => $coul) { Db::exec('UPDATE mar_sa_commentaire SET couleur = ? WHERE id = ?', [$coul, $idG($ext)]); }
$jetonAjoute = Db::row("SELECT 1 FROM erp_cles WHERE cle = 'erp_jeton_service'") === null;
if ($jetonAjoute) { $pdo->exec("INSERT INTO erp_cles (cle, valeur, secret, portail, integration, maj_le) VALUES ('erp_jeton_service', 'JETON-SERVICE-TEST', 1, 'commun', 'Interne', NOW())"); }
$jetonAg = (string) Db::row("SELECT valeur FROM erp_cles WHERE cle = 'erp_jeton_service'")['valeur'];
// TF Buddy : Halle vend du koekebrood depuis 5 jours ; la driekoningentaart n'arrive que dans 40 jours.
$cacheCatAg = socSetting('tfb_cache_catalogue_4'); socSettingPut('tfb_cache_catalogue_4', null, false);
$tfbAvantAg = Tfb::$transport;
$jAg = static fn (int $n): string => date('Y-m-d', strtotime(sprintf('%+d days', $n)));
Tfb::$transport = static function (string $m, string $url, array $h, ?string $body) use ($tfbAvantAg, $jAg): array {
    [$c, $txt] = $tfbAvantAg($m, $url, $h, $body);
    if ($c !== 200 || (string) parse_url($url, PHP_URL_PATH) !== '/api/v1/shops/4/products/available' || str_contains($url, 'alias_type=webshop')) { return [$c, $txt]; }
    $per = static fn (int $id, int $du, int $au): array => [['id' => $id, 'name' => 'Fêtes', 'is_active' => 1, 'start_date' => $jAg($du), 'end_date' => $jAg($au)]];
    return [200, json_encode(array_merge(json_decode($txt, true), [
        ['id' => 41, 'name' => 'Koekebrood', 'is_active' => 1, 'category_name' => 'Fêtes', 'portion_price' => '9.50', 'availability_periods' => $per(61, -5, 20)],
        ['id' => 42, 'name' => 'Driekoningentaart', 'is_active' => 1, 'category_name' => 'Fêtes', 'portion_price' => '18', 'availability_periods' => $per(62, 40, 60)]]))];
};
// Le cockpit : le relevé de Visibilité Google (GET /visibilite), tel que le jeton de service le lit — sauf le connecteur,
// laissé ici pour prouver que la route ne le rend jamais.
$luAg = $jAg(-2) . ' 06:40';
$rangAg = static fn (string $theme, string $modele, string $requete, ?int $rang, array $top = [], ?string $erreur = null): array => ['theme' => $theme, 'modele' => $modele,
    'requete' => $requete, 'rang' => $rang, 'total' => $rang === null ? 0 : 20, 'erreur' => $erreur,
    'top' => array_map(static fn ($nom, $i) => ['nom' => $nom, 'placeId' => 'P-' . $i, 'rang' => $i + 1, 'nous' => $i + 1 === $rang], $top, array_keys($top))];
$halAg = ['id' => 'hal', 'nom' => 'Atelier by - Halle', 'ville' => 'Halle', 'langue' => 'nl', 'placeId' => 'P-HAL', 'lu_le' => $luAg,
    'fiche' => ['nom' => 'L’Atelier By Halle', 'url' => 'https://maps.google.com/?cid=99', 'photos' => 14], 'erreurFiche' => null, 'lien' => 'accueil', 'site' => null,
    'ecarts' => [['gravite' => 1, 'quoi' => 'Horaires des fêtes absents', 'detail' => 'Le 24 et le 31.', 'ou' => 'google'],
        ['gravite' => 3, 'quoi' => 'Horaires absents du site', 'detail' => 'Le site ne publie aucun horaire pour cette boutique.', 'ou' => 'site']],
    'rangs' => [
        $rangAg('boulangerie', 'boulangerie {ville}', 'bakkerij Halle', 3, ['Bakkerij Mertens', 'Bakkerij Vos', 'L’Atelier By Halle', 'Bakkerij Peeters']),
        $rangAg('sandwiches', 'sandwich {ville}', 'broodjes Halle', 11, ['Broodjeszaak Lien', 'Sandwicherie Mia', 'Snack Ruben']),
        $rangAg('sandwiches', 'sandwicherie {ville}', 'broodjeszaak Halle', null, [], 'HTTP 429 : quota Places'),
        $rangAg('cougnous', 'cougnou {ville}', 'koekebrood Halle', 9, ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'L’Atelier By Halle']),
        $rangAg('galettes', 'galette des rois {ville}', 'driekoningentaart Halle', 0, ['Patisserie Vandamme', 'Bakkerij Mertens', 'Bakkerij Vos'])],
    'precedent' => ['lu_le' => $jAg(-9) . ' 06:40', 'rangs' => ['boulangerie {ville}' => 4, 'cougnou {ville}' => 12]]];
$wavAg = ['id' => 'wav', 'nom' => 'Wavre', 'ville' => 'Wavre', 'langue' => 'fr', 'placeId' => 'P-WAV', 'lu_le' => $luAg, 'fiche' => null, 'erreurFiche' => null,
    'ecarts' => [['gravite' => 2, 'quoi' => 'Téléphone différent', 'detail' => 'Google 010, site 011.', 'ou' => 'google']], 'rangs' => [], 'precedent' => null];
$visAg = static fn (array $magasins): array => [200, json_encode(['lu_le' => $luAg, 'connecteur' => ['configure' => true, 'empreinte' => 'AIzaSy…zlkQ'],
    'site' => ['url' => 'https://www.atelierby.be', 'lu_le' => $luAg, 'erreur' => null, 'boutiques' => 4], 'rayon' => 5000, 'ecarts' => 3, 'magasins' => $magasins,
    'themes' => [['cle' => 'boulangerie', 'nom' => 'Boulangerie', 'requetes' => []], ['cle' => 'sandwiches', 'nom' => 'Sandwiches garnis', 'requetes' => []],
        ['cle' => 'cougnous', 'nom' => 'Cougnous', 'requetes' => []], ['cle' => 'galettes', 'nom' => 'Galettes des rois', 'requetes' => []]]])];
$cockpitAvantAg = BoCockpit::$transport; $agCockpit = []; $agVis = $visAg([$halAg, $wavAg]);
BoCockpit::$transport = static function (string $m, string $url, array $body) use (&$agCockpit, &$agVis): array {
    $agCockpit[] = $m . ' ' . $url;
    return str_ends_with($url, '/api/cockpit/visibilite') ? $agVis : [404, ''];
};
// Troop : chaque corps reçu est rangé ; il rend ses phrases et un texte pour Google par idée de post.
$troopAvantAg = TroopCm::$transport; $cmAudit = [];
$agRep = ['phrase' => 'Deux choses à corriger.', 'fiche' => 'Tes horaires des fêtes manquent.', 'classement' => 'À « koekebrood Halle », tu es 9e.',
    'avis' => 'Ta note est sous la cible.', 'actions' => [['theme' => 'cougnous', 'google' => 'Koekebrood vers gebakken…']],
    'humeur' => $cmHumeur, 'portrait' => '<svg xmlns="http://www.w3.org/2000/svg"></svg>', 'budget' => $cmBudget, 'conversation' => 7];
$agTroop = [200, $agRep];
TroopCm::$transport = static function (array $corps) use (&$cmAudit, &$agTroop): array { $cmAudit[] = $corps; return $agTroop; };

[$c, $au] = $fr('GET', '/franchise/assistant/audit');
$act = array_column(array_filter($au['actions'] ?? [], static fn ($a) => $a['genre'] === 'post'), null, 'theme');
check('audit : 200, la fiche (écart Google à vous, écart du site au réseau), le lien de la fiche', $c === 200
    && array_column($au['fiche']['ecarts'], 'qui', 'quoi') === ['Horaires des fêtes absents' => 'vous', 'Horaires absents du site' => 'reseau']
    && $au['fiche']['lien'] === 'https://maps.google.com/?cid=1', json_encode($au, JSON_UNESCAPED_UNICODE));
check('audit : le classement tel que relu, les plus faibles d’abord, sans la recherche illisible', array_column($au['classement'], 'requete')
    === ['driekoningentaart Halle', 'broodjes Halle', 'koekebrood Halle', 'bakkerij Halle'] && $au['classement'][2]['avant'] === 12
    && $au['classement'][2]['devant'] === ['A', 'B', 'C'] && $au['classement'][0]['rang'] === 0);
check('audit : « devant », les concurrents classés avant la boutique (3e à « bakkerij Halle » : le 1er et le 2e, pas le 4e) ; absente des résultats, les 3 premiers',
    ($au['classement'][3]['requete'] ?? '') === 'bakkerij Halle' && $au['classement'][3]['devant'] === ['Bakkerij Mertens', 'Bakkerij Vos']
    && $au['classement'][0]['devant'] === ['Patisserie Vandamme', 'Bakkerij Mertens', 'Bakkerij Vos'], json_encode(array_column($au['classement'] ?? [], 'devant', 'requete'), JSON_UNESCAPED_UNICODE));
check('audit : une idée de post seulement pour un thème hors du top 3 dont les produits sont en vente (cougnous ; ni galettes à venir, ni sandwiches)',
    array_keys($act) === ['cougnous'] && $act['cougnous']['requete'] === 'koekebrood Halle' && $act['cougnous']['google'] === 'Koekebrood vers gebakken…'
    && array_column($act['cougnous']['produits'], 'nom') === ['Koekebrood']);
check('audit : les avis comptés comme « Avis Google » (le rouge au réseau, l’orange à la boutique) ; Corriger et Répondre',
    $au['avis']['aRepondre'] === 1 && $au['avis']['reseau'] === 1 && $au['avis']['note'] === 4.4
    && in_array('corriger', array_column($au['actions'], 'genre'), true) && in_array(['genre' => 'repondre', 'n' => 1], $au['actions'], true));
check('audit : ni connecteur ni bout de clé Google ; les phrases de Trooper', !str_contains(json_encode($au), 'AIza') && $au['trooper']['classement'] === 'À « koekebrood Halle », tu es 9e.');
check('audit : ce que Troop a reçu — les faits, ni la clé ni une autre boutique', ($cmAudit[0]['op'] ?? '') === 'audit_google' && $cmAudit[0]['boutique']['id'] === '4'
    && $cmAudit[0]['faits']['classement'] === $au['classement'] && !str_contains(json_encode($cmAudit[0]), 'AIza'));
check('audit : le relevé lu au cockpit (GET /visibilite), sa date ; Wavre ni montrée ni envoyée ; l’humeur et le budget de Trooper',
    str_ends_with((string) ($agCockpit[0] ?? ''), '/api/cockpit/visibilite') && $au['releve'] === ['le' => $luAg, 'ancien' => false] && $au['raisonReleve'] === null
    && !str_contains(json_encode([$au, $cmAudit[0]], JSON_UNESCAPED_UNICODE), 'Téléphone différent') && $au['humeur']['n'] === 4 && $au['budget']['budget'] == 100
    && !array_key_exists('url', $au['avis']), json_encode([$agCockpit, $au['releve'] ?? null]));
[$c2] = $fr('GET', '/franchise/assistant/audit');
check('audit gardé 24 h : deux lectures, un seul appel à Troop ; relire=1 le refait', $c2 === 200 && count($cmAudit) === 1
    && $fr('GET', '/franchise/assistant/audit', [], ['relire' => '1'])[0] === 200 && count($cmAudit) === 2);
[$c] = $fr('GET', '/franchise/assistant/audit', [], ['shop' => '2']);
check('audit d’une boutique hors session : 403', $c === 403);

// Troop glisse un chiffre qu'il n'a pas reçu, laisse une partie vide (le modèle n'a pas fini), et met un lien dans le texte pour Google.
$agTroop = [200, array_merge($agRep, ['fiche' => 'Tu as 37 photos sur ta fiche.', 'avis' => '', 'actions' => [['theme' => 'cougnous', 'google' => 'Koekebrood bestellen op www.atelierby.be']]])];
[$c, $au] = $fr('GET', '/franchise/assistant/audit', [], ['relire' => '1']);
$act = array_column(array_filter($au['actions'] ?? [], static fn ($a) => $a['genre'] === 'post'), null, 'theme');
$simplesAg = sfAgSimples(end($cmAudit)['faits']);
check('audit : un chiffre que Troop n’a pas reçu (37 photos), une partie vide → les phrases simples ; un texte Google avec un lien → aucun ; le reste de Trooper gardé', $c === 200
    && $au['phrases']['fiche'] === $simplesAg['fiche'] && $au['phrases']['avis'] === $simplesAg['avis'] && !str_contains(json_encode($au), '37 photos') && $act['cougnous']['google'] === null
    && $au['phrases']['classement'] === 'À « koekebrood Halle », tu es 9e.' && $au['trooper'] !== null, json_encode($au['phrases'] ?? null, JSON_UNESCAPED_UNICODE));
// Le budget du mois de Trooper épuisé : l'audit sort sans ses mots, et n'est pas gardé.
$agTroop = [402, ['erreur' => 'Le budget du mois du community manager est épuisé pour cette boutique.']];
$nAg = count($cmAudit);
[$c, $au] = $fr('GET', '/franchise/assistant/audit', [], ['relire' => '1']);
[$c2] = $fr('GET', '/franchise/assistant/audit');
check('audit, budget de Trooper épuisé : 200, les phrases simples et la raison, aucun texte pour Google ; pas gardé (la lecture suivante rappelle Troop)', $c === 200
    && $au['trooper'] === null && str_contains((string) $au['raison'], 'budget') && $au['phrases'] === sfAgSimples($cmAudit[$nAg]['faits'])
    && !array_filter($au['actions'], static fn ($a) => ($a['google'] ?? null) !== null) && !isset($au['humeur']) && $c2 === 200 && count($cmAudit) === $nAg + 2,
    json_encode([$au['raison'] ?? null, count($cmAudit), $nAg]));
// Le cockpit injoignable : pas de relevé ; les avis restent.
$agTroop = [200, $agRep]; $agVis = [0, ''];
[$c, $au] = $fr('GET', '/franchise/assistant/audit', [], ['relire' => '1']);
check('audit, cockpit injoignable : pas de relevé (dit), ni fiche ni classement ; l’avis et « Répondre » restent', $c === 200 && $au['releve'] === null
    && str_contains((string) $au['raisonReleve'], 'illisible') && $au['fiche'] === null && $au['classement'] === null && $au['avis']['aRepondre'] === 1
    && $au['actions'] === [['genre' => 'repondre', 'n' => 1]], json_encode($au, JSON_UNESCAPED_UNICODE));
check('… et Trooper ne parle pas d’une fiche qu’il n’a pas reçue : l’audit dit ce qui manque', $au['phrases']['fiche'] === $au['raisonReleve']
    && $au['phrases']['avis'] === 'Ta note est sous la cible.', json_encode($au['phrases'], JSON_UNESCAPED_UNICODE));
// Un relevé illisible n'est pas gardé 24 h : la lecture suivante rappelle Troop (le cockpit est encore injoignable ici).
$nIll = count($cmAudit);
[$c2] = $fr('GET', '/franchise/assistant/audit');
check('audit, relevé illisible : pas gardé 24 h, la lecture suivante rappelle Troop', $c2 === 200 && count($cmAudit) === $nIll + 1);
// Une fiche que Google n'a pas rendue (erreur de l'API, « Fiche illisible ») : l'affaire du réseau, jamais « Corriger », et l'erreur brute n'est ni montrée ni envoyée.
$agVis = $visAg([array_merge($halAg, ['fiche' => null, 'erreurFiche' => 'HTTP 429 : projet cloud-9', 'ecarts' => [
    ['gravite' => 1, 'quoi' => 'Fiche illisible', 'detail' => 'HTTP 429 : projet cloud-9', 'ou' => 'google']]]), $wavAg]);
$nFi = count($cmAudit);
[$c, $au] = $fr('GET', '/franchise/assistant/audit', [], ['relire' => '1']);
check('audit, fiche illisible (Google en erreur) : écart au réseau, détail neutre, pas de « Corriger » ; « HTTP 429 » ni dans la réponse ni chez Troop', $c === 200
    && array_column($au['fiche']['ecarts'], 'qui', 'quoi') === ['Fiche illisible' => 'reseau']
    && str_contains($au['fiche']['ecarts'][0]['detail'], 'le réseau relance la lecture')
    && !in_array('corriger', array_column($au['actions'], 'genre'), true)
    && !str_contains(json_encode([$au, $cmAudit[$nFi] ?? null], JSON_UNESCAPED_UNICODE), 'HTTP 429'), json_encode($au['fiche'] ?? null, JSON_UNESCAPED_UNICODE));
$agVis = $visAg([$halAg, $wavAg]);
// Halle absente du relevé ; puis un relevé de 20 jours.
$agVis = $visAg([$wavAg]);
[$c, $au] = $fr('GET', '/franchise/assistant/audit', [], ['relire' => '1']);
check('audit, Halle absente du relevé : pas de relevé, sa raison (le réseau la relit)', $c === 200 && $au['releve'] === null
    && str_contains((string) $au['raisonReleve'], 'pas encore été relue') && $au['fiche'] === null && $au['classement'] === null, json_encode($au['raisonReleve'] ?? null));
$agVis = $visAg([array_merge($halAg, ['lu_le' => $jAg(-20) . ' 06:40']), $wavAg]);
[$c, $au] = $fr('GET', '/franchise/assistant/audit', [], ['relire' => '1']);
check('audit, relevé de 20 jours : ancien, sa date et pourquoi', $c === 200 && $au['releve'] === ['le' => $jAg(-20) . ' 06:40', 'ancien' => true] && count($au['classement']) === 4
    && str_contains((string) $au['raisonReleve'], 'chaque lundi'), json_encode([$au['releve'] ?? null, $au['raisonReleve'] ?? null]));
// Les avis Google cachés aux boutiques par le réseau.
$agVis = $visAg([$halAg, $wavAg]);
sfReglesPut(array_merge(sfRegles(), ['voirAvisGoogle' => false]));
[$c, $au] = $fr('GET', '/franchise/assistant/audit', [], ['relire' => '1']);
sfReglesPut(array_merge(sfRegles(), ['voirAvisGoogle' => true]));
check('audit, avis Google non partagés par le réseau : pas de partie Avis, pas de « Répondre » ; le lien de la fiche, celui du relevé', $c === 200 && $au['avis'] === null
    && !in_array('repondre', array_column($au['actions'], 'genre'), true) && $au['fiche']['lien'] === 'https://maps.google.com/?cid=99', json_encode($au['actions'] ?? null));
// Aucune recherche lue par Google (erreur, ou rang illisible) : un classement vide, et la phrase qui le dit (Troop n'a pas fini la sienne).
$agVis = $visAg([array_merge($halAg, ['rangs' => [$rangAg('boulangerie', 'boulangerie {ville}', 'bakkerij Halle', null, [], 'HTTP 429 : quota Places'),
    $rangAg('cougnous', 'cougnou {ville}', 'koekebrood Halle', null)]]), $wavAg]);
$agTroop = [200, array_merge($agRep, ['classement' => ''])];
[$c, $au] = $fr('GET', '/franchise/assistant/audit', [], ['relire' => '1']);
$agVis = $visAg([$halAg, $wavAg]); $agTroop = [200, $agRep];
check('audit, aucune recherche lisible : classement vide (jamais « pas dans les 20 »), la phrase qui le dit, aucune idée de post', $c === 200 && $au['classement'] === []
    && $au['phrases']['classement'] === sfAgSimples(end($cmAudit)['faits'])['classement'] && str_contains($au['phrases']['classement'], 'aucune de tes recherches')
    && !in_array('post', array_column($au['actions'], 'genre'), true) && $au['releve'] !== null, json_encode([$au['classement'] ?? null, $au['phrases'] ?? null], JSON_UNESCAPED_UNICODE));
// TF Buddy injoignable : le catalogue gardé 6 h a encore le koekebrood, mais sans ses périodes rien n'est « en vente » : aucune idée de post.
$catGarde = array_column((array) (socSetting('tfb_cache_catalogue_4')['items'] ?? []), 'name');
$tfbAuditAg = Tfb::$transport;
Tfb::$transport = static fn (string $m, string $url, array $h, ?string $body): array => [0, ''];
[$c, $au] = $fr('GET', '/franchise/assistant/audit', [], ['relire' => '1']);
Tfb::$transport = $tfbAuditAg;
check('audit, TF Buddy injoignable : aucune idée de post (même avec le catalogue gardé), le reste de l’audit sort', in_array('Koekebrood', $catGarde, true) && $c === 200
    && !in_array('post', array_column($au['actions'], 'genre'), true) && count($au['classement']) === 4
    && array_column($au['actions'], 'genre') === ['corriger', 'repondre'], json_encode([$catGarde, $au['actions'] ?? null], JSON_UNESCAPED_UNICODE));
// Seul l'avis rouge, gardé par le réseau, reste ouvert (l'orange est traité) : rien à répondre pour la boutique.
Db::exec('UPDATE mar_sa_commentaire SET traite_le = NOW() WHERE id = ?', [$idG('g3')]);
[$c, $au] = $fr('GET', '/franchise/assistant/audit', [], ['relire' => '1']);
Db::exec('UPDATE mar_sa_commentaire SET traite_le = NULL WHERE id = ?', [$idG('g3')]);
check('audit, seul un avis gardé par le réseau reste ouvert : rien à répondre (0), 1 au réseau, pas de « Répondre »', $c === 200 && $au['avis']['aRepondre'] === 0
    && $au['avis']['reseau'] === 1 && !in_array('repondre', array_column($au['actions'], 'genre'), true), json_encode([$au['avis'] ?? null, $au['actions'] ?? null]));
// Le texte pour Google : un nombre que Troop n'a pas reçu, puis un texte trop long → pas de texte (pas de bouton « Copier pour Google »).
$agTroop = [200, array_merge($agRep, ['actions' => [['theme' => 'cougnous', 'google' => 'Koekebrood : 77 stuks vers gebakken deze week.']]])];
[$c, $au] = $fr('GET', '/franchise/assistant/audit', [], ['relire' => '1']);
$gChiffre = array_column(array_filter($au['actions'] ?? [], static fn ($a) => $a['genre'] === 'post'), 'google', 'theme');
$agTroop = [200, array_merge($agRep, ['actions' => [['theme' => 'cougnous', 'google' => str_repeat('Koekebrood vers gebakken. ', 40)]]])];
[$c2, $au2] = $fr('GET', '/franchise/assistant/audit', [], ['relire' => '1']);
$gLong = array_column(array_filter($au2['actions'] ?? [], static fn ($a) => $a['genre'] === 'post'), 'google', 'theme');
$agTroop = [200, $agRep];
check('audit, texte pour Google avec un nombre inconnu (77), ou de plus de 750 caractères : aucun texte ; les phrases de Trooper restent', $c === 200 && $c2 === 200
    && array_key_exists('cougnous', $gChiffre) && $gChiffre['cougnous'] === null && array_key_exists('cougnous', $gLong) && $gLong['cougnous'] === null
    && $au['trooper'] !== null && $au2['trooper'] !== null, json_encode([$gChiffre, $gLong]));
// Vers le cockpit : la session du siège si elle est là, sinon le jeton de service.
$cookieAvantAg = $_COOKIE[BO_AUTH_COOKIE] ?? null;
unset($_COOKIE[BO_AUTH_COOKIE]); $hJeton = BoCockpit::entetes();
$hLocal = BoCockpit::entetesPour('http://127.0.0.1/consulant_bo/api/cockpit/visibilite');
$hTls = BoCockpit::entetesPour('https://exemple.be/consulant_bo/api/cockpit/visibilite');
$hClair = BoCockpit::entetesPour('http://exemple.be/consulant_bo/api/cockpit/visibilite');
$hIllisible = BoCockpit::entetesPour('http:///exemple.be/consulant_bo/api/cockpit/visibilite');
$_COOKIE[BO_AUTH_COOKIE] = 'session-siege'; $hCookie = BoCockpit::entetes();
if ($cookieAvantAg === null) { unset($_COOKIE[BO_AUTH_COOKIE]); } else { $_COOKIE[BO_AUTH_COOKIE] = $cookieAvantAg; }
$aEntete = static fn (array $h, string $debut): bool => (bool) array_filter($h, static fn ($x) => str_starts_with($x, $debut));
check('vers le cockpit : sans session du siège, le jeton de service (X-Service-Token) ; avec elle, son cookie et pas le jeton', in_array('X-Service-Token: ' . $jetonAg, $hJeton, true)
    && !$aEntete($hJeton, 'Cookie:') && in_array('Cookie: ' . BO_AUTH_COOKIE . '=session-siege', $hCookie, true) && !$aEntete($hCookie, 'X-Service-Token:'), json_encode([$hJeton, $hCookie]));
check('… le jeton de service jamais en HTTP clair hors de la machine : vers 127.0.0.1 ou en HTTPS oui, vers http://exemple.be non', in_array('X-Service-Token: ' . $jetonAg, $hLocal, true)
    && in_array('X-Service-Token: ' . $jetonAg, $hTls, true) && !$aEntete($hClair, 'X-Service-Token:') && in_array('Accept: application/json', $hClair, true), json_encode([$hLocal, $hTls, $hClair]));
check('… ni vers une adresse illisible (sans hôte) : rien ne prouve qu’elle est à l’abri', !$aEntete($hIllisible, 'X-Service-Token:')
    && in_array('Accept: application/json', $hIllisible, true), json_encode($hIllisible));
// Ranger.
Tfb::$transport = $tfbAvantAg; BoCockpit::$transport = $cockpitAvantAg; TroopCm::$transport = $troopAvantAg;
socSettingPut('trooper_audit_4', null, false); socSettingPut('tfb_cache_catalogue_4', $cacheCatAg, false);
sfReglesPut($regAg);
if ($jetonAjoute) { $pdo->exec("DELETE FROM erp_cles WHERE cle = 'erp_jeton_service'"); }
unset($_COOKIE[SF_COOKIE]);
Db::exec('DELETE FROM mar_sa_google_suivi'); Db::exec('DELETE FROM mar_sa_avis_scan');
Db::exec("DELETE FROM mar_sa_commentaire WHERE canal = 'gg'");
$pdo->exec("DELETE FROM ceo_shop WHERE id = '5'"); $pdo->exec('DROP TABLE ceo_shop_reputation'); $pdo->exec('DROP TABLE ceo_shop_review'); $pdo->exec("DELETE FROM ceo_app_setting WHERE `key` = 'reputationCible'");
Db::hasTable('ceo_shop_reputation', true); Db::hasTable('ceo_shop_review', true);

echo "Bilan de la semaine : régularité, réactivité, avis, classement ; « Ma semaine » du franchisé\n";
$hier = date('Y-m-d', strtotime('-1 day'));
$base = array_column(socBilanCalculer()['lignes'], null, 'id');
$baseM = array_column(socBilanCalculer('mois')['lignes'], null, 'id');
socItemPut('posts', ['id' => 'bil1', 'date' => $hier, 'time' => '10:00', 'title' => 'B1', 'status' => 'Publié', 'origin' => 'franchise', 'shops' => ['4'], 'fb' => true, 'ig' => false]);
socItemPut('posts', ['id' => 'bil2', 'date' => $hier, 'time' => '11:00', 'title' => 'B2', 'status' => 'Publié', 'shops' => ['4', '5'], 'fb' => true, 'ig' => false]);
socItemPut('posts', ['id' => 'bil3', 'date' => date('Y-m-d', strtotime('-10 days')), 'time' => '11:00', 'title' => 'B3', 'status' => 'Publié', 'shops' => ['5'], 'fb' => true, 'ig' => false]);
socItemPut('posts', ['id' => 'bil4', 'date' => $hier, 'time' => '12:00', 'title' => 'B4', 'status' => 'Programmé', 'shops' => ['5'], 'fb' => true, 'ig' => false]);
$ilya = static fn (int $h) => date('Y-m-d H:i:s', strtotime('-' . $h . ' hours'));
foreach ([['bc1', '4', 'orange', $ilya(5), $ilya(3)], ['bc2', '4', 'rouge', $ilya(30), null], ['bc3', '5', 'orange', $ilya(50), $ilya(8)]] as [$id, $sh, $col, $vu, $tr]) {
    Db::exec('INSERT INTO mar_sa_commentaire (id, canal, objet_id, shop_id, auteur, message, cree_le, masque, maj_le, couleur, vu_le, traite_le) VALUES (?,?,?,?,?,?,?,0,?,?,?,?)',
        [$id, 'fb', 'x', $sh, 'A', 'M', $vu, $vu, $col, $vu, $tr]);
}
$bil = socBilan(true);
$L = array_column($bil['lignes'], null, 'id');
$mod = static fn (array $l) => $l['postsReseau'] + $l['postsBoutique'];  // les posts du module
check('régularité : posts du module publiés sur 7 jours (réseau et boutique), pas les programmés ni les anciens ; quota de la semaine', $mod($L['4']) - $mod($base['4']) === 2 && $L['4']['postsBoutique'] - $base['4']['postsBoutique'] === 1
    && $mod($L['5']) - $mod($base['5']) === 1 && $L['4']['quotaUtilise'] >= 1 && $L['4']['quota'] === sfRegles()['quotaSemaine'], json_encode([$mod($L['4']), $mod($L['5'])]));
check('réactivité : à traiter, en retard, part traitée dans le délai (30 j), délai médian', $L['4']['enRetard'] === 1 && $L['4']['rouges'] === 1 && $L['4']['dansDelaiPct'] === 100
    && $L['5']['dansDelaiPct'] === 0 && $L['4']['delaiMedianH'] === 2.0 && $L['5']['delaiMedianH'] === 42.0, json_encode([$L['4']['dansDelaiPct'] ?? null, $L['4']['delaiMedianH'] ?? null, $L['5']['delaiMedianH'] ?? null]));
check('classement : rang par critère et rang général ; la boutique réactive passe devant', $L['4']['rangs']['reactivite'] === 1 && $L['5']['rangs']['reactivite'] === 2 && $L['4']['rangs']['regularite'] === 1
    && $L['4']['rang'] === 1 && $bil['reseau']['enRetard'] >= 1 && $bil['reseau']['boutiques'] === count($bil['lignes']), json_encode(array_map(static fn ($l) => [$l['id'], $l['rangs'], $l['rang']], $bil['lignes'])));
socItemPut('posts', ['id' => 'bil5', 'date' => $hier, 'time' => '13:00', 'title' => 'B5', 'status' => 'Publié', 'shops' => ['5'], 'fb' => true, 'ig' => false]);
[$cB, $bB] = socRoute('GET', '/bilan');
$_GET = ['forcer' => '1']; [, $bF] = socRoute('GET', '/bilan'); $_GET = [];
check('gardé par le cron (deux heures) ; « Recalculer » le refait', $cB === 200 && $mod(array_column($bB['lignes'], null, 'id')['5']) === $mod($L['5']) && $mod(array_column($bF['lignes'], null, 'id')['5']) === $mod($L['5']) + 1);
// Les périodes : mois, trimestre, année, chacune gardée à part.
$_GET = ['periode' => 'mois', 'forcer' => '1']; [$cM, $bM] = socRoute('GET', '/bilan'); $_GET = [];
$M = array_column($bM['lignes'], null, 'id');
check('bilan du mois : posts publiés sur 30 jours (celui d’il y a 10 jours compris), quota de la semaine × 4, réactivité sur 30 jours',
    $cM === 200 && $bM['periode'] === 'mois' && $bM['jours'] === 30 && $bM['reactJours'] === 30 && $mod($M['5']) - $mod($baseM['5']) === 3
    && $M['4']['postsBoutique'] - $baseM['4']['postsBoutique'] === 1 && $M['4']['quota'] === 4 * sfRegles()['quotaSemaine'] && $M['4']['quotaUtilise'] === $M['4']['postsBoutique']
    && is_array(socSetting('bilan_cache_mois')), json_encode([$bM['periode'] ?? null, $M['5']['posts'] ?? null, $baseM['5']['posts'] ?? null, $M['4']['quota'] ?? null]));
$bT = socBilan(true, 'trimestre'); $bA = socBilan(true, 'annee');
check('trimestre et année : 90 et 365 jours, réactivité sur la période, Instagram signalé partiel (30 jours chez Meta)',
    $bT['jours'] === 90 && $bT['reactJours'] === 90 && $bA['jours'] === 365 && $bA['semaines'] === 52 && $bA['instagramPartiel'] === true
    && $bil['instagramPartiel'] === false && count($bA['lignes']) === count($bil['lignes']), json_encode([$bT['jours'], $bA['jours'], $bA['semaines']]));
[$cX] = (static function () { $_GET = ['periode' => 'decennie']; try { return socRoute('GET', '/bilan'); } catch (HttpError $e) { return [$e->status]; } finally { $_GET = []; } })();
check('période inconnue : 400', $cX === 400);
$vieux = socSetting('bilan_cache_mois'); socSettingPut('bilan_cache_mois', ['t' => time(), 'data' => ['vieux' => true]] , false);
check('un bilan gardé sous d’anciennes règles est recalculé', !isset(socBilan(false, 'mois')['vieux']) && (socSetting('bilan_cache_mois')['v'] ?? null) === SOC_BILAN_VERSION);
// La régularité se lit chez Meta : les publications de la Page de la boutique (module ou Meta Business Suite), sur la période seulement.
$publiesAvant = $GLOBALS['META_PUBLIES'] ?? null;
$pj = static fn (int $j) => date('c', strtotime('-' . $j . ' days 12:00'));
$GLOBALS['META_PUBLIES'] = [['id' => '111_b1', 'message' => 'a', 'created_time' => $pj(1)], ['id' => '111_b2', 'message' => 'b', 'created_time' => $pj(2)],
    ['id' => '111_b3', 'message' => 'c', 'created_time' => $pj(10)], ['id' => '111_b4', 'message' => 'd', 'created_time' => $pj(400)]];
$pS = array_column(socBilanCalculer('semaine')['lignes'], null, 'id')['4']; $pM = array_column(socBilanCalculer('mois')['lignes'], null, 'id')['4'];
$pA = array_column(socBilanCalculer('annee')['lignes'], null, 'id')['4'];
check('régularité lue chez Meta : publications de la Page sur la période (dont Business Suite), pas celles d’avant',
    $pS['postsSource'] === 'meta' && $pS['posts'] >= 2 && $pM['posts'] - $pS['posts'] === 1 && $pA['posts'] === $pM['posts'], json_encode([$pS['posts'], $pM['posts'], $pA['posts']]));
$GLOBALS['META_PUBLIES'] = $publiesAvant;
sfSessionOuvrir(['4'], 'Gérant Halle', 'code');
[$cS, $sem] = $fr('GET', '/franchise/semaine');
check('franchisé : sa ligne, la moyenne des autres boutiques, son rang ; jamais la ligne d’une autre boutique', $cS === 200 && ($sem['ligne']['id'] ?? '') === '4' && isset($sem['moyenne']['posts'])
    && ($sem['ligne']['rang'] ?? null) === 1 && !isset($sem['lignes']) && !str_contains(json_encode($sem), '"Wavre"'), json_encode($sem));
$regB = sfRegles(); sfReglesPut(array_merge($regB, ['voirClassement' => false]));
[, $sem2] = $fr('GET', '/franchise/semaine');
check('franchisé : classement masqué si le réseau ne le partage pas', !isset($sem2['ligne']['rang']) && !isset($sem2['ligne']['rangs']) && $sem2['classement'] === false);
sfReglesPut($regB); unset($_COOKIE[SF_COOKIE]);
// Réactivité : sans rien de traité, une boutique en retard passe derrière celle qui n'a rien à traiter (plus devant).
Db::exec("DELETE FROM mar_sa_commentaire WHERE id IN ('bc1','bc3')");
$R = array_column(socBilanCalculer()['lignes'], null, 'id');
check('réactivité : rien à traiter passe devant des retards sans rien de traité', $R['4']['dansDelaiPct'] === null && $R['4']['enRetard'] === 1 && $R['5']['enRetard'] === 0
    && $R['5']['rangs']['reactivite'] === 1 && $R['4']['rangs']['reactivite'] > 1, json_encode([$R['4']['rangs'], $R['5']['rangs']]));
Db::exec("DELETE FROM mar_sa_content WHERE id IN ('bil1','bil2','bil3','bil4','bil5')"); Db::exec("DELETE FROM mar_sa_commentaire WHERE id IN ('bc1','bc2','bc3')"); socSettingPut('bilan_cache', null, false);

echo "Kit du mois : les posts que le réseau demande à chaque boutique ce mois-ci\n";
$modK = array_values(array_filter(sfModeles(true), static fn ($m) => empty($m['trooper'])))[0]['id'];
$jK = date('Y-m-d', strtotime('+20 days'));
$err = static function (string $route, array $b): array { $GLOBALS['SOC_BODY'] = $b; try { $r = socRoute('POST', $route); return [$r[0], $r[1]]; } catch (HttpError $e) { return [$e->status, $e->getMessage()]; } finally { unset($GLOBALS['SOC_BODY']); } };
[$cK0, $mK0] = $err('/kit', ['items' => [['modele' => 'inconnu', 'date' => $jK]]]);
[$cK, $vK] = $err('/kit', ['items' => [['modele' => $modK, 'date' => $jK, 'note' => 'Lancement de la gamme d’automne']]]);
check('kit : un modèle inconnu est refusé ; enregistré avec son nom, son mois, sa note', $cK0 === 422 && str_contains((string) $mK0, 'modèle inconnu') && $cK === 200
    && count($vK['items']) === 1 && $vK['items'][0]['mois'] === substr($jK, 0, 7) && $vK['items'][0]['faits'] === 0 && $vK['boutiques'] >= 2, json_encode($vK['items'] ?? $mK0));
$idK = $vK['items'][0]['id'];
sfSessionOuvrir(['4'], 'Gérant Halle', 'code');
[, $kF] = $fr('GET', '/franchise/kit');
check('franchisé : « À publier ce mois-ci », à faire', count($kF['items']) === (substr($jK, 0, 7) <= date('Y-m', strtotime('first day of next month')) ? 1 : 0) && ($kF['items'][0]['fait'] ?? null) === false);
socItemPut('posts', ['id' => 'kitp1', 'origin' => 'franchise', 'template' => $modK, 'date' => date('Y-m-d', strtotime($jK . ' +2 days')), 'time' => '09:00', 'status' => 'Programmé', 'shops' => ['4'], 'title' => 'K']);
[, $kF] = $fr('GET', '/franchise/kit');
[, $vK2] = socRoute('GET', '/kit');
$bK = array_column($vK2['items'][0]['boutiques'], null, 'id');
check('programmé à ±7 jours de la date conseillée : fait, pour cette boutique seulement ; la marque voit qui l’a fait', ($kF['items'][0]['fait'] ?? null) === true && $bK['4']['fait'] === true
    && $bK['5']['fait'] === false && $vK2['items'][0]['faits'] === 1);
[$cK2] = $err('/kit', ['items' => [['id' => $idK, 'modele' => $modK, 'date' => $jK]]]);
check('kit modifié : même élément (même id)', $cK2 === 200 && socKit()[0]['id'] === $idK);
unset($_COOKIE[SF_COOKIE]); Db::exec("DELETE FROM mar_sa_content WHERE id = 'kitp1'"); socSettingPut('kit_mois', null, false);

echo "Publicité pilotée : règle de pause (marque), meilleurs posts à booster, demandes de boost (franchisé)\n";
$err = static function (string $route, array $b): array { $GLOBALS['SOC_BODY'] = $b; try { $r = socRoute('POST', $route); return [$r[0], $r[1]]; } catch (HttpError $e) { return [$e->status, $e->getMessage()]; } finally { unset($GLOBALS['SOC_BODY']); } };
[, $rg0] = socRoute('GET', '/pub/regles');
check('règle de pause : désactivée par défaut', $rg0['pauseActive'] === false && $rg0['seuils'] === []);
[$cR0, $mR0] = $err('/pub/regles', ['regles' => ['pauseActive' => true, 'seuils' => []]]);
[$cR1, $mR1] = $err('/pub/regles', ['regles' => ['pauseActive' => true, 'seuils' => ['EUR' => ['cpcMax' => 0.5, 'depenseMin' => 0]]]]);
check('règle active sans seuil, ou dépense minimale nulle : 422', $cR0 === 422 && str_contains((string) $mR0, 'coût par clic') && $cR1 === 422, json_encode([$mR0, $mR1]));
// a1 (relue plus haut : 3 pubs, 40,50 € et 60 clics chacune → CPC 0,675 €).
// Seuils en francs suisses : seule a1 (CHF) est concernée, pas les autres pubs de la recette.
$a1 = socItem('ads', 'a1'); $a1['devise'] = 'CHF'; $a1['status'] = 'Active'; unset($a1['autoPause'], $a1['autoPauseLevee']); socItemPut('ads', $a1);
$adsA1 = array_column(Db::rows("SELECT ad_id FROM mar_sa_meta_objet WHERE kind = 'ad' AND local_id = 'a1' AND ad_id IS NOT NULL"), 'ad_id');
$pausesA1 = static function () use (&$appels, $adsA1): int { return count(array_filter($appels, static fn ($a) => $a[0] === 'POST' && in_array($a[1], $adsA1, true) && ($a[2]['status'] ?? '') === 'PAUSED')); };
socPubReglesPut(['pauseActive' => true, 'seuils' => ['CHF' => ['cpcMax' => 1.0, 'depenseMin' => 20], 'PLN' => ['cpcMax' => 4, 'depenseMin' => 80]]]);
$appels = []; socAdsSync();
check('CPC sous le seuil : la pub tourne', socItem('ads', 'a1')['status'] === 'Active' && !isset(socItem('ads', 'a1')['autoPause']));
socPubReglesPut(['pauseActive' => true, 'seuils' => ['CHF' => ['cpcMax' => 0.5, 'depenseMin' => 20]]]);
$appels = []; socAdsSync();
$a1 = socItem('ads', 'a1');
check('CPC au-dessus du seuil après la dépense minimale : pause chez Meta (chaque pub), motif noté', $a1['status'] === 'En pause' && ($a1['autoPause']['cpc'] ?? null) === 0.68
    && $pausesA1() === 3 && count($adsA1) === 3 && str_contains((string) $a1['autoPause']['texte'], 'coût par clic'), json_encode($a1['autoPause'] ?? null));
$a1['autoPause'] = null; $a1['autoPauseLevee'] = false;  // l'écran ne peut ni effacer ni lever la trace de la pause
socStateSave(['changes' => ['ads' => ['upsert' => [array_merge($a1, ['status' => 'Active'])]]]]);
$a1 = socItem('ads', 'a1');
check('reprise à la main : la pause automatique est levée pour de bon (gardée par le serveur)', $a1['status'] === 'Active' && ($a1['autoPauseLevee'] ?? false) === true && isset($a1['autoPause']['cpc']));
$appels = []; socAdsSync();
check('pub reprise à la main : plus jamais repausée par la règle', socItem('ads', 'a1')['status'] === 'Active' && $pausesA1() === 0);
check('verdict : sans clic après la dépense minimale → pause ; autre devise sans seuil, campagne Meta, pub de notoriété → rien',
    array_key_exists('cpc', $vz = socPubPauseVerdict(['devise' => 'CHF'], 25.0, 0) ?? []) && $vz['cpc'] === null && str_contains($vz['texte'], 'aucun clic')
    && socPubPauseVerdict(['devise' => 'PLN'], 500.0, 1) === null && socPubPauseVerdict(['devise' => 'CHF', 'origin' => 'meta'], 500.0, 1) === null
    && socPubPauseVerdict(['devise' => 'CHF'], 10.0, 1) === null && socPubPauseVerdict(['devise' => 'CHF', 'spec' => ['objective' => 'OUTCOME_AWARENESS']], 500.0, 1) === null);
socPubReglesPut(['pauseActive' => false, 'seuils' => []]);

// Meilleurs posts de la semaine : la Page de Halle (interactions lues) et son Instagram.
$metaAvantB = Meta::$transport; $bAppels = [];
Meta::$transport = static function (string $m, string $url, array $p) use ($metaAvantB, &$bAppels): array {
    $path = preg_replace('#^https://graph\.facebook\.com/v[\d.]+/#', '', $url);
    $q = static fn (string $id, string $txt, int $r, int $c, int $sh, string $quand) => ['id' => $id, 'message' => $txt, 'created_time' => date('c', strtotime($quand)), 'permalink_url' => 'https://facebook.com/' . $id,
        'full_picture' => 'https://cdn.fb/' . $id . '.jpg', 'reactions' => ['summary' => ['total_count' => $r]], 'comments' => ['summary' => ['total_count' => $c]], 'shares' => ['count' => $sh]];
    if ($m === 'GET' && $path === '111/published_posts' && !str_contains((string) ($p['fields'] ?? ''), 'comments.limit(') && !str_contains((string) ($p['fields'] ?? ''), 'insights.metric(')) {
        return [200, ['data' => [$q('111_9101', 'La tarte du week-end est là', 80, 12, 8, '-2 days'), $q('111_9102', 'Horaires de la semaine', 10, 0, 0, '-3 days'), $q('111_9103', 'Nouveau pain', 14, 2, 1, '-4 days')]]];
    }
    if ($m === 'GET' && $path === '17841/media' && !str_contains((string) ($p['fields'] ?? ''), 'comments.limit(') && !str_contains((string) ($p['fields'] ?? ''), 'insights.metric(')) {
        return [200, ['data' => [['id' => 'm2', 'caption' => 'La brioche', 'media_type' => 'IMAGE', 'media_url' => 'https://cdn.ig/m2.jpg', 'permalink' => 'https://instagram.com/p/m2', 'timestamp' => date('c', strtotime('-1 day')), 'like_count' => 30, 'comments_count' => 2],
            ['id' => 'mst', 'media_type' => 'IMAGE', 'media_product_type' => 'STORY', 'timestamp' => date('c', strtotime('-1 day')), 'like_count' => 999]]]];
    }
    if ($m === 'GET' && $path === '111_9101') { $bAppels[] = [$m, $path, $p]; return [200, $q('111_9101', 'La tarte du week-end est là', 80, 12, 8, '-2 days')]; }
    if ($m === 'GET' && $path === '111_9103') { return [200, $q('111_9103', 'Nouveau pain', 14, 2, 1, '-4 days')]; }
    if ($m === 'GET' && $path === 'm2' && str_contains((string) ($p['fields'] ?? ''), 'caption')) { return [200, ['id' => 'm2', 'caption' => 'La brioche', 'media_type' => 'IMAGE', 'media_url' => 'https://cdn.ig/m2.jpg', 'permalink' => 'https://instagram.com/p/m2', 'timestamp' => date('c', strtotime('-1 day'))]]; }
    if ($m === 'POST' && preg_match('#^act_\d+/adcreatives$#', $path)) { $bAppels[] = [$m, $path, $p]; }
    return $metaAvantB($m, $url, $p);
};
socSettingPut('pub_meilleurs_cache', null, false);
[, $mb] = socRoute('GET', '/pub/meilleurs');
$mbs = array_column($mb['posts'], null, 'metaId');
check('meilleurs posts : le meilleur de la boutique (interactions), comparé à la médiane de sa Page ; pas de story', isset($mbs['111_9101']) && $mbs['111_9101']['interactions'] === 100
    && $mbs['111_9101']['shop'] === '4' && $mbs['111_9101']['indice'] === 5.9 && !isset($mbs['111_9102']) && !isset($mbs['mst']) && $mbs['111_9101']['boostee'] === null, json_encode($mb));
check('un seul post par boutique (le meilleur, Page et Instagram confondus)', count(array_filter($mb['posts'], static fn ($x) => $x['shop'] === '4')) === 1);

// Demande de boost d'une boutique.
sfSessionOuvrir(['4'], 'Gérant Halle', 'code');
[$cB0] = $fr('POST', '/franchise/boost', ['id' => 'mfb-222_7001', 'compte' => 'fb:222', 'message' => 'x']);
[$cB1] = $fr('POST', '/franchise/boost', ['id' => 'mfb-222_7001', 'compte' => 'fb:111']);
[$cB, $bL] = $fr('POST', '/franchise/boost', ['id' => 'mfb-111_9101', 'compte' => 'fb:111', 'message' => '  Très bons retours en boutique  ', 'titre' => 'TITRE INVENTÉ']);
[$cB2] = $fr('POST', '/franchise/boost', ['id' => 'mfb-111_9101', 'compte' => 'fb:111']);
$d0 = $bL['demandes'][0] ?? [];
check('franchisé : un post d’une autre boutique (ou sur une Page qui n’est pas la sienne) → 404 ; le sien → proposé, relu chez Meta (pas le titre du navigateur) ; deux fois → 409',
    $cB0 === 404 && $cB1 === 404 && $cB === 200 && ($d0['statut'] ?? '') === 'attente' && $d0['message'] === 'Très bons retours en boutique' && $d0['img'] === 'https://cdn.fb/111_9101.jpg'
    && str_starts_with($d0['titre'], 'La tarte') && $cB2 === 409 && count($bAppels) === 1 && ($bAppels[0][2]['access_token'] ?? '') === 'PT111', json_encode([$cB0, $cB1, $cB, $cB2, $d0]));
// Pas d'Instagram dans l'espace boutique (17/12/2026) : une publication Instagram n'est plus la sienne.
[$cBi] = $fr('POST', '/franchise/boost', ['id' => 'mig-m2', 'compte' => 'ig:17841']);
[$cBf2] = $fr('POST', '/franchise/boost', ['id' => 'mfb-111_9103', 'compte' => 'fb:111', 'message' => 'Le nouveau pain']);
[, $bL2] = $fr('GET', '/franchise/boost');
check('franchisé : pas son Instagram (404) ; une deuxième publication de sa Page ; la liste de ses demandes', $cBi === 404 && $cBf2 === 200 && $bL2['attente'] === 2 && $bL2['max'] === SOC_BOOST_ATTENTE_MAX
    && !in_array('Instagram', array_column($bL2['demandes'], 'canal'), true), json_encode([$cBi, $cBf2, $bL2['demandes'] ?? null]));
$regBo = sfRegles(); sfReglesPut(array_merge($regBo, ['proposerBoost' => false]));
[$cBf] = $fr('POST', '/franchise/boost', ['id' => 'mfb-111_9103', 'compte' => 'fb:111']);
sfReglesPut($regBo); unset($_COOKIE[SF_COOKIE]);
check('règle « proposer un boost » coupée par le réseau : 403', $cBf === 403);
[, $st] = socRoute('GET', '/state');
[, $dm] = socRoute('GET', '/pub/demandes');
check('marque : les demandes en attente (pastille du menu), avec le nom de la boutique', ($st['alertes']['boost'] ?? null) === 2 && $dm['attente'] === 2 && $dm['demandes'][0]['shopNom'] === 'Halle', json_encode($dm['demandes'][0] ?? null));
$idIg = (int) array_values(array_filter($dm['demandes'], static fn ($x) => $x['metaId'] === '111_9103'))[0]['id'];  // la deuxième demande, refusée
$idFb = (int) array_values(array_filter($dm['demandes'], static fn ($x) => $x['metaId'] === '111_9101'))[0]['id'];
[$cRf, $dm2] = $err('/pub/demandes/refuser', ['id' => $idIg, 'reponse' => 'Déjà en pub ce mois-ci']);
[$cRf2] = $err('/pub/demandes/refuser', ['id' => $idIg, 'reponse' => '']);
check('marque : refuser avec un mot ; deux fois → 409', $cRf === 200 && $dm2['attente'] === 1 && $cRf2 === 409);

// La marque booste : l'assistant envoie spec.boost (le post, son compte, la demande).
$specB = array_merge($spec, ['name' => 'Boost tarte', 'shops' => ['4'], 'post' => null, 'adName' => 'Boost tarte', 'variants' => [],
    'boost' => ['metaId' => '111_9101', 'compte' => 'fb:111', 'canal' => 'Facebook', 'shop' => '4', 'titre' => 'La tarte du week-end', 'demande' => $idFb]]);
$pubB = ['id' => 'ab1', 'name' => 'Boost tarte', 'shops' => ['4'], 'scope' => 'boutique', 'budgetType' => 'quotidien', 'budget' => 10, 'cap' => 0, 'spent' => 0, 'start' => $spec['start'], 'end' => $spec['end'],
    'status' => 'En revue', 'radius' => 8, 'post' => null, 'devise' => 'EUR', 'spec' => $specB];
$bAppels = [];
socStateSave(['changes' => ['ads' => ['upsert' => [$pubB]]]]);
$ab1 = socItem('ads', 'ab1');
$crB = array_column($bAppels, 2);
check('boost d’un post de la Page : créa object_story_id = le post, une par langue de la boutique', $ab1['status'] === 'En revue' && $crB && !array_filter($crB, static fn ($c) => ($c['object_story_id'] ?? '') !== '111_9101')
    && ($ab1['boost']['metaId'] ?? '') === '111_9101', json_encode([$ab1['status'], $ab1['reason'] ?? null, $crB]));
[, $dm3] = socRoute('GET', '/pub/demandes');
check('la demande passe « boostée » avec la pub ; la boutique le voit', array_column($dm3['demandes'], 'statut', 'id')[$idFb] === 'boostee' && array_column($dm3['demandes'], 'adId', 'id')[$idFb] === 'ab1');
[, $mb2] = socRoute('GET', '/pub/meilleurs');
check('meilleurs posts : déjà boosté (lu du cache, la pub en plus)', (array_column($mb2['posts'], 'boostee', 'metaId')['111_9101']['id'] ?? '') === 'ab1');
try { socBoostCrea(['metaId' => '111_9101', 'compte' => 'fb:111'], socShop('5')); $mAb = ''; } catch (MetaError $e) { $mAb = $e->getMessage(); }
try { socBoostCrea(['metaId' => '222_7001', 'compte' => 'fb:111'], socShop('4')); $mAb2 = ''; } catch (MetaError $e) { $mAb2 = $e->getMessage(); }
check('boost d’un post de Halle sur l’ad set de Wavre, ou d’un post d’une autre Page : refusé', str_contains($mAb, 'autre boutique') && str_contains($mAb2, 'pas sur la Page'), $mAb . ' | ' . $mAb2);
$bAppels = [];
socStateSave(['changes' => ['ads' => ['upsert' => [array_merge($pubB, ['id' => 'ab3', 'spec' => array_merge($specB, ['boost' => ['metaId' => 'm2', 'compte' => 'ig:17841', 'canal' => 'Instagram', 'shop' => '4', 'titre' => 'La brioche']])])]]]]);
$crI = $bAppels[0][2] ?? [];
check('boost d’un post Instagram : source_instagram_media_id, sous le compte Instagram et sa Page', socItem('ads', 'ab3')['status'] === 'En revue' && ($crI['source_instagram_media_id'] ?? '') === 'm2'
    && ($crI['instagram_user_id'] ?? '') === '17841' && ($crI['object_id'] ?? '') === '111', json_encode([$crI, socItem('ads', 'ab3')['reason'] ?? null]));
Meta::$transport = $metaAvantB;
foreach (['ab1', 'ab2', 'ab3'] as $x) { socItemDelete('ads', $x); Db::exec("DELETE FROM mar_sa_meta_objet WHERE kind = 'ad' AND local_id = ?", [$x]); }
Db::exec('DELETE FROM mar_sa_boost_demande'); socSettingPut('pub_meilleurs_cache', null, false); socSettingPut('pub_regles', null, false);

echo "Messages privés Instagram : la marque trie, répond, confie à une boutique ; la boutique répond\n";
$metaAvantM = Meta::$transport; $mEnvois = [];
Meta::$transport = static function (string $m, string $url, array $p) use ($metaAvantM, &$mEnvois): array {
    $path = preg_replace('#^https://graph\.facebook\.com/v[\d.]+/#', '', $url);
    $msg = static fn (string $id, string $de, string $user, string $txt, string $quand) => ['id' => $id, 'created_time' => date('c', strtotime($quand)), 'from' => ['id' => $de, 'username' => $user], 'message' => $txt];
    if ($m === 'GET' && $path === '111/conversations' && ($p['platform'] ?? '') === 'instagram') {
        if (!empty($GLOBALS['MSG_REFUS'])) { return [403, ['error' => ['code' => 10, 'message' => '(#10) This app does not have instagram_manage_messages']]]; }
        $cv1 = array_merge(!empty($GLOBALS['MSG_NOUVEAU']) ? [$msg('mid.4', 'igsid1', 'julie.d', 'Et samedi ?', '+1 minute')] : [],
            [$msg('mid.3', 'igsid1', 'julie.d', 'Vous êtes ouverts dimanche ?', '-1 hour'), $msg('mid.2', '17841', 'latelierby.halle', 'Bonjour Julie !', '-2 hours'), $msg('mid.1', 'igsid1', 'julie.d', 'Bonjour', '-3 hours')]);
        return [200, ['data' => [
            ['id' => 'cv1', 'updated_time' => date('c', strtotime('-1 minute')), 'participants' => ['data' => [['id' => '17841', 'username' => 'latelierby.halle'], ['id' => 'igsid1', 'username' => 'julie.d']]], 'messages' => ['data' => $cv1]],
            ['id' => 'cv2', 'updated_time' => date('c', strtotime('-30 hours')), 'participants' => ['data' => [['id' => 'igsid2', 'username' => 'marc_b'], ['id' => '17841', 'username' => 'latelierby.halle']]],
                'messages' => ['data' => [['id' => 'mid.9', 'created_time' => date('c', strtotime('-30 hours')), 'from' => ['id' => 'igsid2', 'username' => 'marc_b'], 'attachments' => ['data' => [['image_data' => ['url' => 'https://cdn.ig/photo.jpg']]]]]]]],
            ['id' => 'cv3', 'updated_time' => date('c', strtotime('-40 days')), 'participants' => ['data' => []], 'messages' => ['data' => [$msg('mid.0', 'igsid3', 'x', 'Vieux', '-40 days')]]]]]];
    }
    if ($m === 'POST' && $path === '111/messages') { $mEnvois[] = $p; return [200, ['recipient_id' => 'igsid1', 'message_id' => 'mid.envoi' . count($mEnvois)]]; }
    return $metaAvantM($m, $url, $p);
};
$syM = socMessagesSync();
check('relecture : conversations des 30 derniers jours (pas la vieille), messages gardés, pièces jointes', $syM['conversations'] === 2 && $syM['lus'] === 4 && !$syM['erreurs']
    && Db::row("SELECT pieces FROM mar_sa_message WHERE id = 'mid.9'")['pieces'] !== null && Db::row("SELECT COUNT(*) n FROM mar_sa_message WHERE conversation_id = 'cv3'")['n'] == 0, json_encode($syM));
[, $bxM] = socRoute('GET', '/messages');
$cvM = array_column($bxM['conversations'], null, 'id');
check('boîte de la marque : à répondre, client, fenêtre de 24 h ouverte (cv1) ou fermée (cv2)', count($bxM['conversations']) === 2 && $cvM['cv1']['client'] === 'julie.d' && $cvM['cv1']['aRepondre'] === true
    && $cvM['cv1']['fenetre'] === true && $cvM['cv2']['fenetre'] === false && $bxM['totaux']['afaire'] === 2 && $cvM['cv2']['dernierTexte'] === 'Photo ou vidéo'
    && is_bool($bxM['permissions']['instagram']) && $bxM['permissions']['messenger'] === false, json_encode([$bxM['conversations'], $bxM['totaux'], $bxM['permissions']]));
$_GET = ['id' => 'cv1']; [, $dM] = socRoute('GET', '/messages/conversation'); $_GET = [];
check('conversation : messages du plus ancien au plus récent, entrants et sortants', array_column($dM['messages'], 'id') === ['mid.1', 'mid.2', 'mid.3'] && $dM['messages'][1]['sens'] === 'out');
$errM = static function (string $route, array $b): array { $GLOBALS['SOC_BODY'] = $b; try { $r = socRoute('POST', $route); return [$r[0], $r[1]]; } catch (HttpError $e) { return [$e->status, $e->getMessage()]; } finally { unset($GLOBALS['SOC_BODY']); } };
[$cR, $rR] = $errM('/messages/repondre', ['id' => 'cv1', 'texte' => '  Oui, de 8 h à 13 h !  ']);
$envoi = $mEnvois[0] ?? [];
check('répondre : envoyé par la Page qui porte l’Instagram (son token), au client, puis traité', $cR === 200 && (json_decode((string) ($envoi['recipient'] ?? ''), true)['id'] ?? '') === 'igsid1'
    && (json_decode((string) ($envoi['message'] ?? ''), true)['text'] ?? '') === 'Oui, de 8 h à 13 h !' && ($envoi['access_token'] ?? '') === 'PT111'
    && $rR['conversation']['aRepondre'] === false && ($rR['messages'][count($rR['messages']) - 1]['sens'] ?? '') === 'out', json_encode([$cR, $rR['conversation'] ?? null, array_column($rR['messages'] ?? [], 'sens', 'id')]));
[$cR2, $mR2] = $errM('/messages/repondre', ['id' => 'cv2', 'texte' => 'Désolé']);
[$cR3] = $errM('/messages/repondre', ['id' => 'cv1', 'texte' => '   ']);
check('plus de 24 h depuis le dernier message du client : refusé avant Meta, dit pourquoi ; réponse vide : 422', $cR2 === 422 && str_contains((string) $mR2, '24 h') && count($mEnvois) === 1 && $cR3 === 422, (string) $mR2);
$GLOBALS['MSG_NOUVEAU'] = true; socMessagesSync(); unset($GLOBALS['MSG_NOUVEAU']);
[, $bxM2] = socRoute('GET', '/messages');
check('nouveau message du client après la réponse : la conversation se rouvre', array_column($bxM2['conversations'], 'aRepondre', 'id')['cv1'] === true);
// Attribution à une boutique, et l'espace franchisé.
[$cA, $rA] = $errM('/messages/attribuer', ['id' => 'cv2', 'shop' => '4', 'note' => 'Commande de Halle']);
[$cA0] = $errM('/messages/attribuer', ['id' => 'cv2', 'shop' => 'inconnue']);
[, $stM] = socRoute('GET', '/state');
check('confier à une boutique : notée, avec un mot ; boutique inconnue : 422', $cA === 200 && $rA['conversation']['shop'] === '4' && $rA['conversation']['attribue'] === true && $rA['conversation']['note'] === 'Commande de Halle' && $cA0 === 422);
// Les messages privés (Instagram du réseau) sont retirés de l'espace boutique (17/12/2026) : le siège y répond.
sfSessionOuvrir(['4'], 'Gérant Halle', 'code');
[$cF0] = $fr('GET', '/franchise/messages');
[$cF1] = $fr('GET', '/franchise/messages/conversation', [], ['id' => 'cv2']);
[$cF2] = $fr('POST', '/franchise/messages/repondre', ['id' => 'cv2', 'texte' => 'Bonjour Marc']);
[$cF3] = $fr('POST', '/franchise/messages/traiter', ['id' => 'cv2', 'traite' => true]);
check('franchisé : plus de messages privés dans l’espace boutique (403), même confiés à sa boutique', $cF0 === 403 && $cF1 === 403 && $cF2 === 403 && $cF3 === 403);
[$cF3] = $errM('/messages/traiter', ['id' => 'cv2', 'traite' => true]);
unset($_COOKIE[SF_COOKIE]);
$GLOBALS['MSG_REFUS'] = true; $syR = socMessagesSync(); unset($GLOBALS['MSG_REFUS']);
check('permission refusée par Meta : l’erreur nomme la permission et le réglage Instagram', str_contains(implode(' ', $syR['erreurs']), 'instagram_manage_messages') && str_contains(implode(' ', $syR['erreurs']), 'Autoriser l’accès aux messages'), json_encode($syR['erreurs']));
check('alertes : à répondre pour le réseau (non confiées) dans l’état', isset($stM['alertes']['messages']['aRepondre']));
// Plus d'écran côté marque : une conversation du compte du réseau va d'elle-même à la boutique que le client cite.
$cptIgReseau = ['id' => '9990', 'key' => 'ig:9990', 'page' => '111', 'shop' => 'marque', 'token' => 'PT111', 'name' => 'Réseau'];
$cvR = static fn (string $id, string $txt) => ['id' => $id, 'updated_time' => date('c'), 'participants' => ['data' => [['id' => '9990', 'username' => 'latelierby'], ['id' => 'ig_' . $id, 'username' => 'client_' . $id]]],
    'messages' => ['data' => [['id' => 'm_' . $id, 'created_time' => date('c', strtotime('-5 minutes')), 'from' => ['id' => 'ig_' . $id, 'username' => 'client_' . $id], 'message' => $txt]]]];
socMsgGarder($cvR('cvr1', 'Bonjour, ma commande à retirer à Wavre est-elle prête ?'), $cptIgReseau);
socMsgGarder($cvR('cvr2', 'Vous faites des gâteaux d’anniversaire ?'), $cptIgReseau);
$r1 = Db::row("SELECT attribue_shop, attribue_par, attribue_note FROM mar_sa_conversation WHERE id = 'cvr1'"); $r2 = Db::row("SELECT attribue_shop FROM mar_sa_conversation WHERE id = 'cvr2'");
$alM = socMessagesAlertes();
check('message privé du compte réseau : plus confié tout seul à une boutique (l’espace boutique n’a plus Instagram), compté pour le réseau', $r1['attribue_shop'] === null && $r2['attribue_shop'] === null
    && $alM['aRepondre'] >= 2, json_encode([$r1, $r2, $alM]));
Meta::$transport = $metaAvantM;
Db::exec("DELETE FROM mar_sa_message WHERE conversation_id IN ('cv1','cv2','cv3','cvr1','cvr2')"); Db::exec("DELETE FROM mar_sa_conversation WHERE id IN ('cv1','cv2','cv3','cvr1','cvr2')"); socSettingPut('messages_relus', null, false);

echo "Idées de posts : promotions sans post, opérations, gammes, heures creuses (BO)\n";
$auj = date('Y-m-d'); $j = static fn (int $n) => date('Y-m-d', strtotime($auj . ' ' . ($n >= 0 ? '+' : '') . $n . ' days'));
promosFixe(['le' => time(), 'items' => [
    ['id' => 901, 'type' => 'offre', 'nom' => 'Cookies 4+1', 'libelle' => '4+1 sur les cookies', 'court' => '4+1', 'du' => $j(-3), 'au' => $j(4), 'tous' => false, 'shops' => ['4'], 'produits' => [3200006], 'categories' => []],
    ['id' => 902, 'type' => 'remise', 'nom' => 'Déjà annoncée', 'libelle' => '−10 %', 'court' => '−10 %', 'du' => null, 'au' => null, 'tous' => true, 'shops' => [], 'produits' => [], 'categories' => []],
    ['id' => 903, 'type' => 'bundle', 'nom' => 'Noël', 'libelle' => 'Coffret', 'court' => '', 'du' => $j(40), 'au' => $j(60), 'tous' => true, 'shops' => [], 'produits' => [], 'categories' => []]]], false);
socStateSave(['changes' => ['posts' => ['upsert' => [['id' => 'pidee1', 'date' => $j(-2), 'time' => '08:00', 'type' => 'Promo', 'title' => 'Promo', 'shops' => ['4'], 'ch' => ['4' => ['fb' => true, 'ig' => false]],
    'fb' => true, 'ig' => false, 'status' => 'Brouillon', 'text' => 'x', 'offre' => ['genre' => 'promotion', 'id' => 902]]]]]]);
$GLOBALS['BO_CAMPAGNES'][] = ['id' => 3, 'name' => 'Saint-Nicolas', 'scope' => 'BOUTIQUES', 'status_code' => 'planned', 'starts_on' => $j(6), 'ends_on' => $j(12), 'budget_amount' => 0.0];
$GLOBALS['BO_CAMPAGNES'][] = ['id' => 4, 'name' => 'Pâques', 'scope' => 'RESEAU', 'status_code' => 'planned', 'starts_on' => $j(90), 'ends_on' => $j(100), 'budget_amount' => 0.0];
socOperations(true);
$caisse = socNavBoutiques()[0];
$navAvant = socSetting('tfb_cache_nav');
socSettingPut('tfb_cache_nav', ['v' => 1, 'shops' => [$caisse => ['le' => time(), 'data' => ['groupes' => [], 'categories' => [], 'produits' => [], 'gammes' => [
    ['id' => 77, 'name' => 'Hivernale', 'du' => date('d/m', strtotime($j(10))), 'au' => '28/02', 'n' => 12], ['id' => 78, 'name' => 'Printanière', 'du' => '21/03', 'au' => '20/06', 'n' => 9]]]]]], false);
$boAvant = BoMarketing::$transport; $creuxAppels = [];
BoMarketing::$transport = static function (string $url) use ($boAvant, &$creuxAppels, $caisse): array {
    if (!str_contains($url, '/api/cockpit/creux')) { return $boAvant($url); }
    $creuxAppels[] = $url;
    if (str_contains($url, 'shop=' . socReseau()[0]['id'] . '&')) { return [400, json_encode(['error' => 'magasin manquant ou inconnu'])]; }
    return [200, json_encode(['reseau' => [
        ['id' => '4', 'nom' => 'Atelier by - Halle', 'moyenne' => 153.1, 'bloc' => ['jours' => [1, 2, 3, 4, 5], 'heureDe' => 13, 'heureA' => 17, 'nom' => 'Lundi → vendredi, 13 – 18 h', 'caH' => 80.6, 'potentiel' => 2995]],
        ['id' => '5', 'nom' => 'Wavre', 'moyenne' => 100, 'bloc' => null], ['id' => '999', 'nom' => 'Inconnue', 'moyenne' => 90, 'bloc' => ['jours' => [2], 'heureDe' => 15, 'heureA' => 16, 'nom' => 'Mardi', 'caH' => 1, 'potentiel' => 10]]]])];
};
socSettingPut('creux_cache', null, false);
[$code, $b] = socRoute('GET', '/idees');
$id = array_column($b['idees'] ?? [], null, 'id');
check('promotion active sans post : idée préremplie (offre, boutiques, produit) ; déjà annoncée ou lointaine : non', $code === 200 && isset($id['promo-901']) && !isset($id['promo-902']) && !isset($id['promo-903'])
    && $id['promo-901']['prefill']['offre']['id'] === 901 && $id['promo-901']['prefill']['shops'] === ['4'] && $id['promo-901']['prefill']['catalogue'] === ['kind' => 'produit', 'id' => 3200006]
    && str_contains($id['promo-901']['detail'], 'plus que 4 jours'), json_encode($b));
check('opération du BO proche sans post : idée 2 jours avant son début, rattachée ; dans 3 mois ou sans date : non', isset($id['op-bo-3']) && $id['op-bo-3']['prefill']['campaign'] === 'bo-3'
    && $id['op-bo-3']['prefill']['date'] === $j(4) && !isset($id['op-bo-4']) && !isset($id['op-bo-2']), json_encode(array_keys($id)));
check('gamme qui commence dans 10 jours : idée à sa date, gamme choisie ; une gamme loin dans l’année : non', isset($id['gamme-77']) && $id['gamme-77']['prefill']['date'] === $j(10)
    && $id['gamme-77']['prefill']['catalogue'] === ['kind' => 'gamme', 'id' => 77] && (!isset($id['gamme-78']) || abs(strtotime('2026-03-21') - time()) < 86400 * 21));
$cx = $id['creux-4'] ?? [];
check('heures creuses (BO) : la boutique, un jour du creux, 2 h avant ; boutique inconnue du module ou sans creux : non ; boutique inconnue du BO : la suivante',
    ($cx['prefill']['shops'] ?? null) === ['4'] && $cx['prefill']['time'] === '11:00' && (int) date('N', strtotime($cx['prefill']['date'])) <= 5 && $cx['prefill']['date'] > $auj
    && str_contains($cx['detail'], '2 995 €') && !isset($id['creux-999']) && !isset($id['creux-5']) && count($creuxAppels) === 2 && str_contains($creuxAppels[1], '_cache=900'), json_encode([$cx, $creuxAppels]));
socRoute('GET', '/idees');
check('heures creuses gardées 6 h (pas de nouvel appel au BO)', count($creuxAppels) === 2 && $b['muettes'] === []);
socSettingPut('creux_cache', null, false); promosFixe(null);
BoMarketing::$transport = static fn (string $url) => str_contains($url, '/api/cockpit/creux') ? [401, '{"error":"auth"}'] : $boAvant($url);
$tfbAvant2 = Tfb::$transport; Tfb::$transport = static fn () => [503, ''];
[$code, $b] = socRoute('GET', '/idees');
check('sources muettes (TFBuddy, BO) : nommées, le reste suit', $code === 200 && in_array('promotions (TFBuddy)', $b['muettes'], true) && in_array('heures creuses (BO)', $b['muettes'], true)
    && isset(array_column($b['idees'], null, 'id')['op-bo-3']), json_encode($b['muettes']));
Tfb::$transport = $tfbAvant2;
BoMarketing::$transport = $boAvant; array_splice($GLOBALS['BO_CAMPAGNES'], 2); socOperations(true);
socSettingPut('tfb_cache_nav', $navAvant, false); socSettingPut('creux_cache', null, false);
socStateSave(['changes' => ['posts' => ['delete' => ['pidee1']]]]);

echo "Détourage des photos (remove.bg simulé)\n";
$png1 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';
$rbAppels = []; $rbMode = 'ok';
SocDetourage::$transport = static function (array $corps) use (&$rbAppels, &$rbMode, $png1): array {
    $rbAppels[] = $corps;
    return match ($rbMode) {
        'ok' => [200, json_encode(['data' => ['result_b64' => $png1]]), ['x-credits-charged' => '1']],
        'credits' => [402, json_encode(['errors' => [['title' => 'Insufficient credits']]]), []],
        default => [403, json_encode(['errors' => [['title' => 'Invalid API Key']]]), []],
    };
};
$detourer = static function (array $b): array { $GLOBALS['SOC_BODY'] = $b; try { return socRoute('POST', '/media/detourer'); } catch (HttpError $e) { return [$e->status, $e->getMessage()]; } finally { unset($GLOBALS['SOC_BODY']); } };
socSettingPut('removebg_api_key', null, true);
[$code, $msg] = $detourer(['image' => 'data:image/png;base64,' . $png1]);
check('sans clé : 409 avec la marche à suivre, rien envoyé', $code === 409 && str_contains((string) $msg, 'Paramètres') && $rbAppels === [] && socStateGet()['ia']['detourage'] === false);
socSettingPut('removebg_api_key', 'rb-test', true);
[$code, $r] = $detourer(['image' => 'data:image/png;base64,' . $png1]);
check('photo déposée : PNG détouré rendu en data:, crédits notés, image envoyée en base64', $code === 200 && str_starts_with($r['src'], 'data:image/png;base64,') && $r['credits'] === 1.0
    && ($rbAppels[0]['image_file_b64'] ?? '') === $png1 && ($rbAppels[0]['format'] ?? '') === 'png' && socStateGet()['ia']['detourage'] === true, json_encode([$code, $rbAppels[0] ?? null]));
check('clé secrète : jamais dans les paramètres ni dans l’état', socParams()['removebg_api_key'] === ['defini' => true] && !str_contains(json_encode(socStateGet()), 'rb-test'));
$n = count($rbAppels);
[$c1] = $detourer(['image' => 'https://evil.example/x.png']); [$c2] = $detourer(['image' => 'uploads/../../config.png']); [$c3] = $detourer(['image' => 'data:image/png;base64,' . base64_encode('pas une image')]);
check('hôte hors du webshop, chemin détourné, faux fichier : refusés (422), rien envoyé', $c1 === 422 && $c2 === 422 && $c3 === 422 && count($rbAppels) === $n, json_encode([$c1, $c2, $c3]));
$rbMode = 'credits'; [$c4, $m4] = $detourer(['image' => 'data:image/png;base64,' . $png1]);
$rbMode = 'cle'; [$c5, $m5] = $detourer(['image' => 'data:image/png;base64,' . $png1]);
check('crédits épuisés, clé refusée : 409 lisibles', $c4 === 409 && str_contains((string) $m4, 'crédits remove.bg épuisés') && $c5 === 409 && str_contains((string) $m5, 'clé remove.bg refusée'));
SocDetourage::$transport = null; socSettingPut('removebg_api_key', null, true);

echo "Publicités : verdict A/B des variantes (taux de clic)\n";
$ab = static fn (array ...$v) => socAbVerdict(array_map(static fn ($x) => ['variant' => $x[0], 'impressions' => $x[1], 'clicks' => $x[2]], $v));
$g = $ab(['A', 5000, 70], ['B', 5000, 110]);
check('B nettement devant (2,2 % contre 1,4 %) : gagnante, sûr à plus de 95 %', $g['statut'] === 'gagnante' && $g['variante'] === 'B' && $g['confiance'] > 0.99
    && str_contains($g['texte'], 'taux de clic 2,2 % contre 1,4 % pour A (+57 %)'), json_encode($g));
$t = $ab(['A', 3000, 60], ['B', 3000, 72], ['C', 3000, 50]);
check('écart modeste : tendance (80 à 95 %), comparée à la plus proche', $t['statut'] === 'tendance' && $t['variante'] === 'B' && $t['confiance'] >= 0.8 && $t['confiance'] < 0.95 && str_contains($t['texte'], 'pour A'), json_encode($t));
$e = $ab(['A', 4000, 80], ['B', 4000, 82]);
check('pas d’écart net', $e['statut'] === 'egalite' && $e['variante'] === null, json_encode($e));
$tt = $ab(['A', 2000, 40], ['B', 300, 9]);
check('trop tôt sous 500 impressions ou 20 clics par variante ; une seule variante : rien', $tt['statut'] === 'tot' && str_contains($tt['texte'], '300 impressions et 9 clics') && $ab(['A', 9000, 90]) === null, json_encode($tt));

echo "Générateur : modèles d'étiquette (textes posés sur le visuel)\n";
$GLOBALS['SOC_BODY'] = ['etiquettes_modeles' => [
    ['id' => 'm1', 'nom' => 'Promo cookies', 'forme' => 'pastille', 'police' => 'titre', 'couleur' => 'blanc', 'fond' => 'ruby', 'taille' => 999, 'rot' => -8, 'x' => 80, 'y' => 24, 'pirate' => '<script>'],
    ['id' => 'm2', 'nom' => '', 'forme' => 'etiquette'], ['id' => 'm<3>', 'nom' => 'Étiquette', 'forme' => 'inconnue', 'police' => 'comic', 'couleur' => '#ff00ff', 'fond' => 'abricot']]];
[$code, $b] = socRoute('POST', '/parametres'); unset($GLOBALS['SOC_BODY']);
$em = socSetting('etiquettes_modeles');
check('modèles enregistrés : champs connus, valeurs bornées, palette et polices de la marque seulement', $code === 200 && count($em) === 2 && $em[0]['taille'] === 220 && !isset($em[0]['pirate'])
    && $em[1]['id'] === 'm3' && $em[1]['forme'] === 'etiquette' && $em[1]['police'] === 'titre' && $em[1]['couleur'] === 'blanc' && $em[1]['fond'] === 'abricot' && ($b['params']['etiquettes_modeles'][0]['nom'] ?? '') === 'Promo cookies', json_encode($em));
socSettingPut('etiquettes_modeles', null, false);

echo "Générateur : modèles de visuel complets (style, format, fond, logo, illustration, textes posés)\n";
$GLOBALS['SOC_BODY'] = ['visuels_modeles' => [
    ['id' => 'v1', 'nom' => 'Story automne', 'v' => ['style' => 'pleinhaut', 'format' => 'story', 'fond' => 'abricot', 'logo' => 'clair', 'fondu' => 140, 'showLogo' => 0, 'phraseColor' => 'creme',
        'couleurs' => ['title' => 'abricot', 'price' => 'gris', 'site' => '#ff00ff', 'pirate' => 'ruby'], 'eyebrow' => 'Automne', 'title' => 'Ne doit pas suivre', 'price' => '9,99', 'photos' => ['https://x/y.jpg'],
        'illus' => ['src' => 'img/illus/croissant.png', 'x' => 120, 'taille' => 2, 'trait' => 'ruby'],
        'textes' => [['txt' => '4+1', 'sous' => 'la 5ᵉ offerte', 'forme' => 'pastille', 'police' => 'titre', 'couleur' => 'blanc', 'fond' => 'ruby', 'taille' => 999, 'x' => 80, 'y' => 20], 'pas un texte']]],
    ['id' => 'v2', 'nom' => 'Piégé', 'v' => ['style' => '<b>', 'format' => '16:9', 'fond' => '#ff00ff', 'logo' => 'neon', 'illus' => ['src' => 'https://evil.example/x.png'], 'textes' => [['txt' => 'x', 'police' => 'comic']]]],
    ['id' => 'v3', 'nom' => '', 'v' => ['style' => 'epure']], ['id' => 'v4', 'nom' => 'Sans réglages'],
    ['id' => 'v5', 'nom' => 'Chemin', 'v' => ['illus' => ['src' => 'img/illus/../../config.png']]]]];
[$code, $b] = socRoute('POST', '/parametres'); unset($GLOBALS['SOC_BODY']);
$vm = socSetting('visuels_modeles');
$v1 = $vm[0]['v'] ?? []; $v2 = $vm[1]['v'] ?? [];
check('modèle de visuel : réglages connus et bornés, sans le produit, le prix ni la photo du post', $code === 200 && count($vm) === 3 && $vm[0]['nom'] === 'Story automne'
    && $v1['style'] === 'pleinhaut' && $v1['format'] === 'story' && $v1['fond'] === 'abricot' && $v1['logo'] === 'clair' && $v1['fondu'] === 100 && $v1['showLogo'] === false && $v1['eyebrow'] === 'Automne'
    && !isset($v1['title']) && !isset($v1['price']) && !isset($v1['photos']) && $v1['phraseColor'] === 'creme' && $v1['couleurs'] === ['title' => 'abricot', 'price' => 'gris'] && $v1['illus']['x'] === 100 && $v1['illus']['taille'] === 5 && $v1['illus']['trait'] === 'ruby'
    && count($v1['textes']) === 1 && $v1['textes'][0]['txt'] === '4+1' && $v1['textes'][0]['taille'] === 220 && $v1['textes'][0]['forme'] === 'pastille'
    && ($b['params']['visuels_modeles'][0]['id'] ?? '') === 'v1', json_encode($vm));
check('modèle de visuel : style, format, fond, logo et illustration hors liste ramenés aux valeurs sûres', $v2['style'] === 'epure' && $v2['format'] === 'carre' && $v2['fond'] === null && $v2['logo'] === 'auto'
    && $v2['illus'] === null && $v2['textes'][0]['police'] === 'titre' && ($vm[2]['nom'] ?? '') === 'Chemin' && array_key_exists('illus', $vm[2]['v']) && $vm[2]['v']['illus'] === null, json_encode([$v2, $vm[2] ?? null]));
socSettingPut('visuels_modeles', null, false);

echo "Images du webshop servies par le module (le visuel composé s'exporte)\n";
$media = static function (string $u): array { $_GET = ['u' => $u]; try { return socRoute('GET', '/media/webshop'); } catch (HttpError $e) { return [$e->status, $e->getMessage()]; } finally { $_GET = []; } };
[$code, $f] = $media('https://cdn.r2.dev/webshop/p11.webp');
check('photo du catalogue (R2) rendue par le module, type lu dans ses octets', $code === 200 && $f instanceof SocFichier && $f->type === 'image/webp' && str_starts_with($f->octets, 'RIFF'));
check('hôte hors du webshop, http, ou adresse détournée : refusés (422)', $media('https://exemple.com/x.webp')[0] === 422 && $media('http://cdn.r2.dev/x.webp')[0] === 422
    && $media('https://cdn.r2.dev@exemple.com/x.webp')[0] === 422 && $media('file:///etc/passwd')[0] === 422 && $media('')[0] === 422);
check('réponse qui n’est pas une image, ou image absente : 502', $media('https://cdn.r2.dev/faux.webp')[0] === 502 && $media('https://cdn.r2.dev/absente.webp')[0] === 502);

echo "Espace franchisé : la photo du webshop d'un produit, le visuel personnalisable\n";
$fmedia = static function (string $u, array $q = []): array { $_GET = ['u' => $u] + $q; try { return socRoute('GET', '/franchise/media/webshop'); } catch (HttpError $e) { return [$e->status, $e->getMessage()]; } finally { $_GET = []; } };
unset($_COOKIE[SF_COOKIE]);
check('franchisé sans session : la photo du webshop est refusée (401)', $fmedia('https://cdn.r2.dev/webshop/p11.webp')[0] === 401);
sfSessionOuvrir(['4'], 'Test photo', 'code');
[$code, $f] = $fmedia('https://cdn.r2.dev/webshop/p11.webp');
check('franchisé : la photo du produit (R2) servie par le module ; autre hôte ou autre boutique refusés', $code === 200 && $f instanceof SocFichier && $f->type === 'image/webp'
    && $fmedia('https://exemple.com/x.webp')[0] === 422 && $fmedia('https://cdn.r2.dev/webshop/p11.webp', ['shop' => '5'])[0] === 403);
// La photo détourée (04/12/2026, « photo non détourée ») : remove.bg simulé, gardée sur le disque, payée une fois pour
// toutes les boutiques. Adresse propre à chaque passage : la suite passe deux fois sur la même base.
$fdet = static function (string $u, array $q = []): array { $_GET = ['u' => $u] + $q; try { return socRoute('GET', '/franchise/media/webshop/detouree'); } catch (HttpError $e) { return [$e->status, $e->getMessage()]; } finally { $_GET = []; } };
$rbAppels = [];
SocDetourage::$transport = static function (array $corps) use (&$rbAppels, $png1): array { $rbAppels[] = $corps; return [200, json_encode(['data' => ['result_b64' => $png1]]), ['x-credits-charged' => '1']]; };
socSettingPut('removebg_api_key', null, true);
$uDet = 'https://cdn.r2.dev/webshop/p11-' . bin2hex(random_bytes(4)) . '.webp';
check('photo détourée sans clé remove.bg : 409, rien envoyé (l’écran garde la photo avec son fond)', $fdet($uDet)[0] === 409 && $rbAppels === []);
socSettingPut('removebg_api_key', 'rb-test', true);
[$code, $f] = $fdet($uDet);
check('photo détourée : PNG rendu, la photo du webshop envoyée à remove.bg', $code === 200 && $f instanceof SocFichier && $f->type === 'image/png'
    && count($rbAppels) === 1 && ($rbAppels[0]['image_file_b64'] ?? '') === base64_encode("RIFF\x24\x00\x00\x00WEBPVP8 image"), json_encode([$code, count($rbAppels)]));
[$code2] = $fdet($uDet);
sfSessionOuvrir(['5'], 'Test photo', 'code');
[$code3] = $fdet($uDet, ['shop' => '5']);
check('la même photo une seconde fois, ou pour une autre boutique : gardée sur le disque, aucun crédit de plus', $code2 === 200 && $code3 === 200 && count($rbAppels) === 1
    && is_file(socUploadsDir() . '/detourees/' . sha1($uDet) . '.png'), json_encode([$code2, $code3, count($rbAppels)]));
check('photo détourée : hôte hors du webshop refusé (422), rien envoyé', $fdet('https://exemple.com/x.webp', ['shop' => '5'])[0] === 422 && count($rbAppels) === 1);
unset($_COOKIE[SF_COOKIE]);
check('photo détourée sans session : 401', $fdet($uDet)[0] === 401);
SocDetourage::$transport = null; socSettingPut('removebg_api_key', null, true);
sfSessionOuvrir(['4'], 'Test photo', 'code');
// Le catalogue du webshop de la boutique (en cache) donne la photo du produit 1 ; le catalogue de caisse, ses produits.
$navAvant = socSetting('tfb_cache_nav');
socSettingPut('tfb_cache_nav', ['v' => 1, 'shops' => ['4' => ['le' => time(), 'data' => ['groupes' => [], 'categories' => [], 'gammes' => [],
    'produits' => [['id' => 1, 'name' => 'Brioche croustillante', 'image' => 'https://cdn.r2.dev/webshop/p1.webp']]]]]], false);
socSettingPut('tfb_cache_catalogue_4', null, false);
$catF = array_column(sfCatalogue('4'), null, 'apiId');
check('catalogue de la boutique : chaque produit avec sa photo du webshop quand il en a une', ($catF[1]['photo'] ?? null) === 'https://cdn.r2.dev/webshop/p1.webp' && $catF[1]['img'] !== '', json_encode(array_values($catF)));
socSettingPut('tfb_cache_nav', $navAvant, false); socSettingPut('tfb_cache_catalogue_4', null, false);
unset($_COOKIE[SF_COOKIE]);
check('règle « personnaliser le visuel » (format, couleur des textes) : ouverte par défaut, le franchiseur peut la fermer', sfRegles()['persoVisuel'] === true
    && sfReglesPut(array_merge(sfRegles(), ['persoVisuel' => false]))['persoVisuel'] === false && sfRegles()['persoVisuel'] === false);
sfReglesPut(array_merge(sfRegles(), ['persoVisuel' => true]));

echo "Espace franchisé : promotions, bundles et formules liés au produit (Publier)\n";
$regAvant = sfRegles();
sfReglesPut(array_merge($regAvant, ['actif' => true, 'quotaSemaine' => 50, 'validation' => 'modele', 'jours' => [0, 1, 2, 3, 4, 5, 6], 'heureMin' => '07:00', 'heureMax' => '20:00']));
$jj = static fn (int $n) => date('Y-m-d', strtotime(($n >= 0 ? '+' : '') . $n . ' days'));
socSettingPut('tfb_cache_catalogue_4', null, false);
promosFixe(['le' => time(), 'items' => [
    ['id' => 950, 'type' => 'offre', 'nom' => 'Brioches 4+1', 'libelle' => '4 + 1 offert (Brioche croustillante)', 'court' => '4+1', 'du' => $jj(-1), 'au' => $jj(20), 'tous' => false, 'shops' => ['4', '5'], 'produits' => [1], 'categories' => []],
    ['id' => 951, 'type' => 'bundle', 'nom' => 'Duo brioche', 'libelle' => 'Bundle : 2 × Brioche croustillante = 9,90 €', 'court' => '9,90 €', 'du' => null, 'au' => null, 'tous' => true, 'shops' => [], 'produits' => [1], 'categories' => []],
    ['id' => 952, 'type' => 'offre', 'nom' => 'Wavre seulement', 'libelle' => '2+1 à Wavre', 'court' => '2+1', 'du' => null, 'au' => null, 'tous' => false, 'shops' => ['5'], 'produits' => [1], 'categories' => []],
    ['id' => 953, 'type' => 'offre', 'nom' => 'Autre produit', 'libelle' => 'Autre', 'court' => '1+1', 'du' => null, 'au' => null, 'tous' => true, 'shops' => [], 'produits' => [99], 'categories' => []],
    ['id' => 954, 'type' => 'remise', 'nom' => 'Plus tard', 'libelle' => '−10 % · Plus tard', 'court' => '−10 %', 'du' => $jj(25), 'au' => $jj(28), 'tous' => true, 'shops' => [], 'produits' => [1], 'categories' => []]]], false);
sfSessionOuvrir(['4'], 'Test offres', 'code');
[$code, $of] = $fr('GET', '/franchise/catalogue/offres', [], ['produit' => 'p1']);
$ofi = array_column($of['promotions'] ?? [], null, 'id');
check('offres du produit : les promotions et bundles qui le visent, valables dans la boutique (ni celles d’une autre boutique, ni d’un autre produit)', $code === 200
    && array_keys($ofi) === [950, 951, 954] && $ofi[950]['portee'] === 'Votre boutique et 1 autre' && $ofi[951]['portee'] === 'Toutes les boutiques', json_encode($of));
check('mention de l’offre tirée de l’API (dates, boutique), en français et en néerlandais', $ofi[950]['mention'] === 'Offre valable du ' . date('d/m/Y', strtotime($jj(-1))) . ' au ' . date('d/m/Y', strtotime($jj(20))) . ', à Halle.'
    && $ofi[951]['mention'] === 'Offre valable dans toutes les boutiques.' && $ofi[951]['mentionNl'] === 'Aanbod geldig in alle winkels.' && !str_contains(json_encode($of), '"shops"'), json_encode([$ofi[950]['mention'], $ofi[951]['mention']]));
$d3 = $jj(3);
[$code, $b] = $fr('POST', '/franchise/posts', ['template' => 'fp-produit', 'product' => 'p1', 'offre' => ['genre' => 'promotion', 'id' => 951], 'fb' => true, 'ig' => false, 'date' => $d3, 'time' => '10:00', 'visual' => $vis]);
$po = socItem('posts', (string) ($b['post']['id'] ?? ''));
check('produit du jour + bundle du réseau : libellé et mention dans le texte, offre gardée pour la vérification à la publication', $code === 200
    && str_contains($po['text'], "\nBundle : 2 × Brioche croustillante = 9,90 €.\nOffre valable dans toutes les boutiques.") && ($po['offre']['id'] ?? null) === 951 && ($po['offre']['genre'] ?? '') === 'promotion'
    && ($po['promo']['label'] ?? '') === '9,90 €' && str_contains($po['textNl'], 'Aanbod geldig in alle winkels.'), json_encode([$code, $b, $po['text'] ?? null]));
[$code, $b] = $fr('POST', '/franchise/posts', ['template' => 'fp-offre', 'product' => 'p1', 'offre' => ['genre' => 'promotion', 'id' => 950], 'from' => $jj(40), 'to' => $jj(41), 'fb' => true, 'date' => $d3, 'time' => '11:00', 'visual' => $vis]);
$po2 = socItem('posts', (string) ($b['post']['id'] ?? ''));
// La promotion a commencé hier (11/12/2026, maquette posts-texte-promo) : « jusqu’au … », et la mention ne répète pas les dates.
check('offre spéciale avec la promotion du réseau déjà commencée : {offre} = 4+1, « jusqu’au » sa fin (pas les dates saisies), sa mention sans dates', $code === 200
    && str_starts_with($po2['text'], '4+1 sur Brioche croustillante chez L’Atelier By {ville}, jusqu’au ' . date('d/m', strtotime($jj(20))) . ' !') && ($po2['promo']['to'] ?? '') === $jj(20)
    && str_contains($po2['text'], "\n4 + 1 offert (Brioche croustillante).\nOffre valable à Halle.") && !str_contains($po2['text'], 'Offre valable du ')
    && str_starts_with($po2['textNl'], '4+1 op Krokante brioche bij L’Atelier By {ville}, tot ' . date('d/m', strtotime($jj(20))) . '!')
    && str_contains($po2['textNl'], 'Aanbod geldig in Halle.') && ($po2['offre']['id'] ?? null) === 950, json_encode([$code, $b, $po2['text'] ?? null, $po2['textNl'] ?? null], JSON_UNESCAPED_UNICODE));
[$code, $b] = $fr('POST', '/franchise/posts', ['template' => 'fp-offre', 'product' => 'p1', 'offre' => ['genre' => 'promotion', 'id' => 951], 'fb' => true, 'date' => $d3, 'time' => '11:30', 'visual' => $vis]);
$po3 = socItem('posts', (string) ($b['post']['id'] ?? ''));
check('une promotion du réseau sans dates sur un modèle à période : aucune période inventée (ni au texte, ni gardée), la mention sans dates', $code === 200
    && str_starts_with((string) ($po3['text'] ?? ''), '9,90 € sur Brioche croustillante chez L’Atelier By {ville} !') && !str_contains((string) $po3['text'], ' au ')
    && str_starts_with((string) $po3['textNl'], '9,90 € op Krokante brioche bij L’Atelier By {ville}!') && array_key_exists('from', $po3['fields'] ?? []) && $po3['fields']['from'] === null && $po3['fields']['to'] === null
    && str_contains((string) $po3['text'], 'Offre valable dans toutes les boutiques.'), json_encode([$code, $b, $po3['text'] ?? null, $po3['textNl'] ?? null], JSON_UNESCAPED_UNICODE));
if ($po3) { socItemDelete('posts', (string) $po3['id']); socUnqueue((string) $po3['id']); }
check('à la publication : la promotion relue dans TFBuddy (encore valable : rien à redire)', socVerifierOffres($po2, '4') === []);
$offreRefus = static function (array $patch, string $attendu) use ($fr, $vis, $d3): bool {
    [$code, $b] = $fr('POST', '/franchise/posts', array_merge(['template' => 'fp-produit', 'product' => 'p1', 'fb' => true, 'date' => $d3, 'time' => '12:00', 'visual' => $vis], $patch));
    return $code === 422 && str_contains((string) ($b['error'] ?? ''), $attendu);
};
check('promotion d’une autre boutique (ou inconnue) : refusée', $offreRefus(['offre' => ['genre' => 'promotion', 'id' => 952]], 'plus valable dans votre boutique') && $offreRefus(['offre' => ['genre' => 'promotion', 'id' => 777]], 'plus valable'));
check('promotion qui commence après la publication : refusée', $offreRefus(['offre' => ['genre' => 'promotion', 'id' => 954]], 'ne commence que le'));
check('modèle à remise : garde la sienne (promotion du réseau refusée)', $offreRefus(['template' => 'fp-remise', 'discount' => 20, 'from' => $d3, 'to' => $jj(5), 'offre' => ['genre' => 'promotion', 'id' => 951]], 'sa propre remise'));
$cacheP = promosFixeLu(); $cacheP['items'] = array_values(array_filter($cacheP['items'], static fn ($x) => $x['id'] !== 950)); promosFixe($cacheP);
check('promotion arrêtée dans TFBuddy avant la publication : la publication s’arrête', (bool) array_filter(socVerifierOffres($po2, '4'), static fn ($e) => str_contains($e, 'n’est plus active')));
foreach ([$po, $po2] as $x) { if ($x) { socItemDelete('posts', (string) $x['id']); socUnqueue((string) $x['id']); } }
promosFixe(null); socSettingPut('tfb_cache_catalogue_4', null, false);
sfReglesPut($regAvant);
unset($_COOKIE[SF_COOKIE]);

echo "Espace franchisé : story seule, post + story, post récurrent\n";
$regAvant = sfRegles(); $igUniqueAvant = socSetting('instagram_unique');
socSettingPut('instagram_unique', false, false);
sfReglesPut(array_merge($regAvant, ['actif' => true, 'quotaSemaine' => 50, 'horizonJours' => 60, 'validation' => 'modele', 'jours' => [0, 1, 2, 3, 4, 5, 6], 'heureMin' => '07:00', 'heureMax' => '20:00', 'fb' => true, 'ig' => true, 'story' => true, 'recurrenceMax' => 8]));
$png = static function (int $w, int $h): string { $im = imagecreatetruecolor($w, $h); imagefill($im, 0, 0, imagecolorallocate($im, 141, 29, 44)); ob_start(); imagepng($im); return 'data:image/png;base64,' . base64_encode((string) ob_get_clean()); };
$visCarre = $png(108, 108); $visStory = $png(108, 192);
sfSessionOuvrir(['4'], 'Test stories', 'code');
$jj = static fn (int $n) => date('Y-m-d', strtotime(($n >= 0 ? '+' : '') . $n . ' days'));
$base = ['template' => 'fp-produit', 'product' => 'p1', 'fb' => true, 'ig' => true, 'date' => $jj(3), 'time' => '10:00'];
$lignes = static fn (string $id) => array_map(static fn ($r) => $r['shop_id'] . ':' . $r['canal'], Db::rows('SELECT shop_id, canal FROM mar_sa_publication WHERE content_id = ? ORDER BY canal', [$id]));
[$code, $b] = $fr('POST', '/franchise/posts', array_merge($base, ['format' => 'story', 'visual' => $visStory]));
$ps = socItem('posts', (string) ($b['post']['id'] ?? ''));
check('story seule : le visuel 9:16 part en story sur la Page (pas d’Instagram pour le magasin), pas dans le fil', $code === 200 && ($ps['story'] ?? null) === 'seule' && ($b['post']['story'] ?? null) === 'seule'
    && $lignes($ps['id']) === ['4:fb_story'], json_encode([$code, $b, $ps ? $lignes($ps['id']) : null]));
Db::exec("UPDATE mar_sa_publication SET prevue_le = NOW() - INTERVAL 1 MINUTE WHERE content_id = ?", [$ps['id']]);
$appels = [];
socRunQueue($ps['id']);
$photoStory = array_values(array_filter($appels, static fn ($a) => $a[0] === 'POST' && $a[1] === '111/photos'));
$fbStory = array_values(array_filter($appels, static fn ($a) => $a[0] === 'POST' && $a[1] === '111/photo_stories'));
$igStory = array_values(array_filter($appels, static fn ($a) => $a[0] === 'POST' && $a[1] === '17841/media'));
check('story Facebook : la photo non publiée, puis la story (photo_stories) ; rien sur Instagram',
    ($photoStory[0][2]['published'] ?? null) === 'false' && !empty($fbStory[0][2]['photo_id']) && $igStory === []
    && !array_filter($appels, static fn ($a) => str_starts_with((string) $a[1], '17841/')) && socItem('posts', $ps['id'])['status'] === 'Publié', json_encode(array_column($appels, 1)));
[$code, $b] = $fr('POST', '/franchise/posts', array_merge($base, ['format' => 'post_story', 'ig' => false, 'visual' => $visCarre, 'visualStory' => $visStory, 'time' => '11:00']));
$pps = socItem('posts', (string) ($b['post']['id'] ?? ''));
check('post + story : le post dans le fil, puis sa story (son propre visuel 9:16, écrit en fichier)', $code === 200 && ($pps['story'] ?? null) === 'aussi'
    && str_starts_with((string) $pps['storyImg'], 'uploads/') && $pps['storyImg'] !== $pps['img'] && $lignes($pps['id']) === ['4:fb', '4:fb_story'], json_encode([$code, $b]));
Db::exec("UPDATE mar_sa_publication SET prevue_le = NOW() - INTERVAL 1 MINUTE WHERE content_id = ?", [$pps['id']]);
$appels = [];
socRunQueue($pps['id']);
$ph = array_values(array_filter($appels, static fn ($a) => $a[0] === 'POST' && $a[1] === '111/photos'));
check('post + story : la photo du post (avec son texte), puis la photo de la story (9:16, non publiée)', count($ph) === 2 && isset($ph[0][2]['caption'])
    && str_ends_with((string) $ph[1][2]['url'], basename((string) $pps['storyImg'])) && ($ph[1][2]['published'] ?? null) === 'false', json_encode($ph));
$sfRefus = static function (array $patch, string $attendu) use ($fr, $base, $visStory): bool {
    [$code, $b] = $fr('POST', '/franchise/posts', array_merge($base + ['visual' => $visStory], $patch));
    return $code === 422 && str_contains((string) ($b['error'] ?? ''), $attendu);
};
check('story : un visuel qui n’est pas au format story (9:16) est refusé', $sfRefus(['format' => 'story', 'visual' => $visCarre], 'format story'));
sfReglesPut(array_merge(sfRegles(), ['story' => false]));
check('stories fermées par le réseau : refusées', $sfRefus(['format' => 'story'], 'n’ouvre pas les stories'));
sfReglesPut(array_merge(sfRegles(), ['story' => true]));

[$code, $b] = $fr('POST', '/franchise/posts', array_merge($base, ['format' => 'post', 'ig' => false, 'visual' => $visCarre, 'time' => '12:00', 'recurrence' => ['freq' => 'semaine', 'n' => 3]]));
$serie = array_values(array_filter(socItems('posts'), static fn ($x) => ($x['serie']['id'] ?? '') !== '' && ($x['serie']['id'] ?? '') === ($b['post']['serie']['id'] ?? '-')));
usort($serie, static fn ($a, $c) => strcmp($a['date'], $c['date']));
check('post récurrent : chaque semaine, 3 fois — un post par date, liés par leur série, chacun dans la file', $code === 200 && count($serie) === 3
    && array_column($serie, 'date') === [$jj(3), $jj(10), $jj(17)] && array_column(array_column($serie, 'serie'), 'rang') === [1, 2, 3]
    && !array_filter($serie, static fn ($x) => $lignes($x['id']) !== ['4:fb']), json_encode([$code, $b, array_column($serie, 'date')]));
check('dates d’une série : chaque mois, le même jour (borné à la fin du mois) ; toutes les 2 semaines', sfDatesSerie('2027-01-31', 'mois', 3) === ['2027-01-31', '2027-02-28', '2027-03-31']
    && sfDatesSerie('2027-01-04', '2semaines', 3) === ['2027-01-04', '2027-01-18', '2027-02-01'] && sfDatesSerie('2027-01-04', 'jour', 2) === ['2027-01-04', '2027-01-05']);
check('série au-delà de l’horizon du réseau : refusée', $sfRefus(['format' => 'post', 'visual' => $visCarre, 'time' => '13:00', 'recurrence' => ['freq' => 'semaine', 'n' => 10]], 'Répétez le post de 2 à 8 fois')
    && $sfRefus(['format' => 'post', 'visual' => $visCarre, 'time' => '13:00', 'recurrence' => ['freq' => 'mois', 'n' => 4]], 'au-delà de 60 jours'));
sfReglesPut(array_merge(sfRegles(), ['jours' => [1, 2, 3, 4, 5], 'quotaSemaine' => 50]));
$lundi = date('Y-m-d', strtotime('next monday', strtotime('+2 days')));
check('série sur un jour fermé (le week-end) : refusée avec la date', $sfRefus(['format' => 'post', 'visual' => $visCarre, 'date' => $lundi, 'time' => '13:00', 'recurrence' => ['freq' => 'jour', 'n' => 7]], '(sam.) n’est pas ouvert'));
sfReglesPut(array_merge(sfRegles(), ['jours' => [0, 1, 2, 3, 4, 5, 6], 'quotaSemaine' => 2]));
check('série qui dépasse le quota d’une semaine : refusée', $sfRefus(['format' => 'post', 'visual' => $visCarre, 'date' => $lundi, 'time' => '14:00', 'recurrence' => ['freq' => 'jour', 'n' => 3]], 'Quota atteint'));
sfReglesPut(array_merge(sfRegles(), ['quotaSemaine' => 50]));
check('une promotion datée ne se répète pas', $sfRefus(['template' => 'fp-remise', 'format' => 'post', 'visual' => $visCarre, 'discount' => 20, 'from' => $jj(3), 'to' => $jj(5), 'recurrence' => ['freq' => 'semaine', 'n' => 2]], 'ne se répète pas'));
sfReglesPut(array_merge(sfRegles(), ['recurrenceMax' => 0]));
check('posts récurrents fermés par le réseau : refusés', $sfRefus(['format' => 'post', 'visual' => $visCarre, 'recurrence' => ['freq' => 'semaine', 'n' => 2]], 'n’ouvre pas les posts récurrents'));
sfReglesPut(array_merge(sfRegles(), ['recurrenceMax' => 8]));
[$code, $an] = $fr('POST', '/franchise/posts/' . $serie[1]['id'] . '/annuler', ['shop' => '4']);
check('annuler une date de la série : celle-là seule', $code === 200 && $an['retires'] === 1 && socItem('posts', $serie[1]['id']) === null && socItem('posts', $serie[2]['id']) !== null);
[$code, $an] = $fr('POST', '/franchise/posts/' . $serie[0]['id'] . '/annuler', ['shop' => '4', 'serie' => true]);
check('annuler toute la série : les dates encore à venir', $code === 200 && $an['retires'] === 2 && socItem('posts', $serie[0]['id']) === null && socItem('posts', $serie[2]['id']) === null);
foreach ([$ps, $pps] as $x) { if ($x) { Db::exec('DELETE FROM mar_sa_publication WHERE content_id = ?', [$x['id']]); socItemDelete('posts', (string) $x['id']); } }
sfReglesPut($regAvant); socSettingPut('instagram_unique', $igUniqueAvant, false);
unset($_COOKIE[SF_COOKIE]);

echo "Trooper, le community manager, dans « Créer un post » : propositions, textes, lien partagé, publication\n";
// 04/12/2026, Sam : « Trooper par défaut, sources gammes, périodes, promotions… tous les visuels des gabarits acceptés, affiche A4
// en sortie possible, les posts peuvent être différents » ; puis « pouvoir lui partager des liens Instagram ou Facebook ».
$regT = sfRegles(); $igT = socSetting('instagram_unique'); $cleT = socSetting('anthropic_api_key'); $iaModT = socSetting('ia_modele');
$promosT = promosFixeLu(); $appIdT = socSetting('meta_app_id'); $appSecT = socSetting('meta_app_secret');
$tfbT = Tfb::$transport; $iaT = SocIa::$transport; $metaT = Meta::$transport;
$langsT = socShop('4')['langs'] ?? ['fr'];
socShopPut('4', ['langs' => ['nl', 'fr']]);
socSettingPut('instagram_unique', false, false);
sfReglesPut(array_merge($regT, ['actif' => true, 'quotaSemaine' => 50, 'horizonJours' => 60, 'validation' => 'modele', 'jours' => [0, 1, 2, 3, 4, 5, 6], 'heureMin' => '07:00', 'heureMax' => '20:00', 'fb' => true, 'ig' => true, 'story' => true, 'recurrenceMax' => 8]));
socSettingPut('anthropic_api_key', null, true);
foreach (['tfb_cache_catalogue_4', 'trooper_propositions_4', 'trooper_liens_4'] as $k) { socSettingPut($k, null, false); }
sfSessionOuvrir(['4'], 'Test Trooper', 'code');
$jT = static fn (int $n) => date('Y-m-d', strtotime(($n >= 0 ? '+' : '') . $n . ' days'));
$mdT = static fn (string $d) => (int) date('n', strtotime($d)) * 100 + (int) date('j', strtotime($d));
$moisT = date('Y-m', strtotime('first day of last month'));
// TF Buddy simulé pour Trooper : les périodes de vente des produits, la caisse du mois dernier ; le reste comme avant.
$tfbTr = [];
Tfb::$transport = static function (string $m, string $url, array $h, ?string $body) use ($tfbT, $mdT, $jT, &$tfbTr): array {
    $p = (string) parse_url($url, PHP_URL_PATH);
    if ($p === '/api/v1/shops/4/products/available' && str_contains($url, 'include=availability_periods')) {
        $tfbTr[] = $url;
        $per = static fn (int $id, string $nom, string $du, string $au, array $x = []) => $x + ['id' => $id, 'name' => $nom, 'description' => '', 'is_recurring' => true,
            'is_active' => 1, 'webshop_active' => 1, 'from_md' => $mdT($du), 'to_md' => $mdT($au)];
        return [200, json_encode([['id' => 1, 'name' => 'Brioche croustillante', 'is_active' => 1, 'category_name' => 'Viennoiseries', 'portion_price' => '4.20', 'availability_periods' => [
            $per(8, '🎄 Noël & Nouvel An', $jT(-20), $jT(5), ['description' => 'Bûches et galettes']),
            $per(14, 'Standard', date('Y') . '-01-01', date('Y') . '-12-31'),
            $per(5, 'test', $jT(-1), $jT(3)),
            $per(9, 'Pâques', $jT(40), $jT(60)),
            $per(10, 'Hors webshop', $jT(-1), $jT(3), ['webshop_active' => 0])]],
            ['id' => 404, 'name' => 'Pas chez Halle', 'is_active' => 1, 'availability_periods' => [$per(11, 'Ailleurs', $jT(-1), $jT(3))]]])];
    }
    if ($p === '/api/v1/shops/4/statistics/sales/product-category-groups') {
        $tfbTr[] = $url;
        return [200, json_encode([
            ['product_id' => 1, 'product_name' => 'Brioche croustillante', 'group_name' => 'Viennoiseries', 'product_portion_id' => null, 'sold_qty' => '1500.000'],
            ['product_id' => 1, 'product_name' => 'Brioche croustillante', 'group_name' => 'Viennoiseries', 'product_portion_id' => null, 'sold_qty' => '293'],
            ['product_id' => 77, 'product_name' => 'Tarte aux pommes', 'group_name' => 'Tartes', 'product_portion_id' => 5, 'sold_qty' => '9000'],
            ['product_id' => 78, 'product_name' => 'Pain gris', 'group_name' => 'Pains', 'product_portion_id' => null, 'sold_qty' => '400']])];
    }
    if ($p === '/api/v1/shops/4/statistics/sales/kpis') { return [200, json_encode(['tickets' => 5890])]; }
    return $tfbT($m, $url, $h, $body);
};
promosFixe(['le' => time(), 'items' => [
    ['id' => 901, 'type' => 'BUY_X_GET_Y', 'nom' => '2 brioches + 1', 'libelle' => '2 brioches achetées, la 3e offerte', 'court' => '2+1', 'du' => $jT(0), 'au' => $jT(12), 'tous' => true, 'shops' => [], 'produits' => [1], 'categories' => []],
    ['id' => 902, 'type' => 'BUY_X_GET_Y', 'nom' => 'Wavre seule', 'libelle' => 'x', 'court' => 'x', 'du' => null, 'au' => null, 'tous' => false, 'shops' => [5], 'produits' => [1], 'categories' => []],
    ['id' => 903, 'type' => 'BUY_X_GET_Y', 'nom' => 'Trop loin', 'libelle' => 'x', 'court' => 'x', 'du' => $jT(30), 'au' => $jT(40), 'tous' => true, 'shops' => [], 'produits' => [1], 'categories' => []],
    // La même que 901 sous un autre numéro, et deux « Café » sans offre lisible (65 chez Halle le 05/12/2026).
    ['id' => 906, 'type' => 'BUY_X_GET_Y', 'nom' => '2 brioches + 1', 'libelle' => '2 brioches achetées, la 3e offerte', 'court' => '2+1', 'du' => $jT(0), 'au' => $jT(12), 'tous' => true, 'shops' => [], 'produits' => [1], 'categories' => []],
    ['id' => 904, 'type' => 'quantite', 'nom' => 'Café', 'libelle' => 'Café ', 'court' => '', 'du' => null, 'au' => null, 'tous' => false, 'shops' => ['4', '5'], 'produits' => [1], 'categories' => []],
    ['id' => 905, 'type' => 'quantite', 'nom' => 'Café', 'libelle' => 'Café ', 'court' => '', 'du' => null, 'au' => null, 'tous' => false, 'shops' => ['5', '4'], 'produits' => [1], 'categories' => []]]], false);

[$code, $tp] = $fr('GET', '/franchise/trooper');
check('promotions : une seule des promotions identiques, aucune sans offre lisible (rien que son nom), et le compte le dit',
    !array_intersect(array_column($tp['propositions'] ?? [], 'id'), ['pr-904', 'pr-905', 'pr-906'])
    && str_contains(json_encode(array_column($tp['sources'] ?? [], 'detail', 'nom'), JSON_UNESCAPED_UNICODE), '1 valable chez vous · 1 sans remise lisible dans TF Buddy, écartée'),
    json_encode([array_column($tp['propositions'] ?? [], 'id'), $tp['sources'] ?? null], JSON_UNESCAPED_UNICODE));
$cleA = socPromoCle(['nom' => 'Café', 'libelle' => 'Café ', 'court' => '', 'shops' => ['4', '5'], 'produits' => [1]]);
check('promotions : la clé ignore l’ordre des boutiques et la casse du nom ; « 3 pour le prix de 2 » lu dans quantity_promotion',
    $cleA === socPromoCle(['nom' => 'café', 'libelle' => 'Café', 'court' => '', 'shops' => ['5', '4'], 'produits' => [1]])
    && (socPromotionNorm(['id' => 7, 'promotion_type' => 'QUANTITY', 'name' => 'Café', 'quantity_promotion' => ['mechanism_type' => 'BUY_X_GET_Y', 'bundle_quantity' => 3, 'free_quantity' => 1]])['court'] ?? '') === '3 pour 2',
    $cleA);
// Le texte des posts en promotion (11/12/2026, maquette consultant_BO panel/docs/maquettes/posts-texte-promo, Sam : « oui »,
// « bandeau jusqu’au », « Halle toujours tout en néerlandais »).
$pnCad = socPromotionNorm(['id' => 39, 'promotion_type' => 'BUY_X_GET_Y', 'name' => 'Sapin', 'trigger' => ['quantity' => 20, 'product_ids' => [10], 'products' => [['name' => 'Cougnou']]],
    'reward' => ['type' => 'FREE', 'quantity' => 1, 'product_ids' => [11], 'products' => [['name' => 'Sapin']]]]);
$pnMeme = socPromotionNorm(['id' => 24, 'promotion_type' => 'BUY_X_GET_Y', 'name' => 'Cougnou 4+1', 'trigger' => ['quantity' => 4, 'product_ids' => [10], 'products' => [['name' => 'Cougnou']]],
    'reward' => ['type' => 'FREE', 'quantity' => 1, 'product_ids' => [10], 'products' => [['name' => 'Cougnou']]]]);
check('promotion dont le cadeau est un autre produit : le cadeau retenu, « 1 gratis » et son libellé en néerlandais ; le même produit : pas de cadeau, « 4 + 1 gratis »',
    ($pnCad['cadeau']['produits'] ?? null) === [11] && $pnCad['court'] === '1 offert' && $pnCad['courtNl'] === '1 gratis' && $pnCad['libelleNl'] === '20 Cougnou gekocht = 1 Sapin gratis'
    && $pnMeme['cadeau'] === null && $pnMeme['courtNl'] === '4+1' && $pnMeme['libelleNl'] === '4 + 1 gratis (Cougnou)'
    && (socPromotionNorm(['id' => 7, 'promotion_type' => 'QUANTITY', 'name' => 'Café', 'quantity_promotion' => ['mechanism_type' => 'BUY_X_GET_Y', 'bundle_quantity' => 3, 'free_quantity' => 1]])['courtNl'] ?? '') === '3 voor 2',
    json_encode([$pnCad, $pnMeme], JSON_UNESCAPED_UNICODE));
$pdCad = ['tous' => true, 'shops' => []] + $pnCad;
// Le cadeau est un autre produit (12/12/2026, maquette consultant_BO panel/docs/maquettes/promo-cadeau-produit) : la
// promotion se dit aussi sur ce qu'on achète, le cadeau nommé (« +1 sapin offert »), jamais « 1 offert » seul.
$pdAchat = sfPromotionsDe('4', ['apiId' => 10, 'categoryId' => 0], [$pdCad])[0] ?? [];
$pdOffert = sfPromotionsDe('4', ['apiId' => 11, 'categoryId' => 0], [$pdCad])[0] ?? [];
check('promotion dont le cadeau est un autre produit : dite aussi sur ce qu’on achète, le cadeau nommé ; sur le cadeau, comme avant',
    ($pdAchat['court'] ?? '') === '+1 sapin offert' && ($pdAchat['courtNl'] ?? '') === '+1 sapin gratis' && ($pdAchat['cadeau']['produits'] ?? null) === [11]
    && ($pdAchat['cadeau']['phrase'] ?? '') === '+1 sapin offert pour 20 achetés' && ($pdAchat['cadeau']['conditionNl'] ?? '') === 'bij aankoop van 20'
    && ($pdOffert['court'] ?? '') === '1 offert' && array_key_exists('cadeau', $pdOffert) && $pdOffert['cadeau'] === null
    && socPromoNomCourt('Baguette Tradition 500 g.', 'fr') === 'baguette' && socPromoNomCourt('Traditioneel Stokbrood 500 g.', 'nl') === 'stokbrood'
    && socPromoFeminin('baguette') && !socPromoFeminin('sapin') && !socPromoFeminin('cake'),
    json_encode([$pdAchat, $pdOffert], JSON_UNESCAPED_UNICODE));
$pnBag = socPromotionNorm(['id' => 119, 'promotion_type' => 'BUY_X_GET_Y', 'name' => 'Cannellonis & Baguette', 'trigger' => ['quantity' => 2, 'product_ids' => [20, 21], 'products' => [['name' => 'Cannelloni A'], ['name' => 'Cannelloni B']]],
    'reward' => ['type' => 'FREE', 'quantity' => 1, 'product_ids' => [22], 'products' => [['name' => 'Baguette Tradition 500 g.']]]]);
$pdBag = sfPromotionsDe('4', ['apiId' => 20, 'categoryId' => 0], [['tous' => true, 'shops' => []] + $pnBag])[0] ?? [];
check('le cadeau au féminin : « +1 baguette offerte », et le libellé accordé',
    ($pdBag['court'] ?? '') === '+1 baguette offerte' && str_ends_with((string) ($pdBag['libelle'] ?? ''), '1 Baguette Tradition 500 g. offerte'),
    json_encode($pdBag, JSON_UNESCAPED_UNICODE));
check('promotion dont le cadeau est un autre produit : sur le cadeau aussi (sa mention), le même produit comme avant',
    count(sfPromotionsDe('4', ['apiId' => 11, 'categoryId' => 0], [$pdCad])) === 1
    && count(sfPromotionsDe('4', ['apiId' => 10, 'categoryId' => 0], [['tous' => true, 'shops' => []] + $pnMeme])) === 1
    && (sfPromotionsDe('4', ['apiId' => 11, 'categoryId' => 0], [$pdCad])[0]['mentionLieu'] ?? '') === 'Offre valable dans toutes les boutiques.');
// Quarts offerts et produits exclus (12/12/2026, Sam : « Corriger les deux ») : la règle de TF Buddy telle que la sonde l'a lue
// en ligne (#2 « 4 Quarts + 1 Gratuit », #40 quiches, #24 « Cougnou 4+1 » sans le Cougnou Nature).
$quart = static fn (int $cat, string $nomCat, string $nom) => socPromotionNorm(['id' => 2, 'promotion_type' => 'BUY_X_GET_Y', 'name' => $nom, 'shop_scope_type' => 'ALL_SHOPS',
    'trigger' => ['quantity' => 1, 'quantity_unit' => 'PIECE_FRACTION', 'category_ids' => [$cat], 'category_targets' => [['id_category' => $cat, 'portion_scope' => 'ANY']],
        'categories' => [['id' => $cat, 'name' => $nomCat, 'portion_scope' => 'ANY']], 'excluded_product_ids' => []],
    'reward' => ['type' => 'FREE', 'quantity' => 1, 'category_ids' => [$cat], 'category_targets' => [['id_category' => $cat, 'portion_scope' => 'ONE_QUARTER']],
        'categories' => [['id' => $cat, 'name' => $nomCat, 'portion_scope' => 'ONE_QUARTER']], 'excluded_product_ids' => []]]);
$pnTarte = $quart(81125, 'Tartes – Ø 28 cm', '4 Quarts  +  1 Gratuit');
$pnQuiche = $quart(14100, 'Quiches', '4/4 + 1/4 Gratuit - Quiches');
check('un quart offert pour une pièce entière achetée : « 4/4 + 1/4 », plus « 1+1 » (tartes, quiches ; en néerlandais aussi)',
    $pnTarte['court'] === '4/4 + 1/4' && $pnTarte['courtNl'] === '4/4 + 1/4' && $pnTarte['libelle'] === '1 tarte entière achetée = 1 quart offert (Tartes – Ø 28 cm)'
    && $pnTarte['libelleNl'] === '1 hele taart gekocht = 1 kwart gratis (Tartes – Ø 28 cm)'
    && $pnQuiche['libelle'] === '1 quiche entière achetée = 1 quart offert (Quiches)' && $pnQuiche['libelleNl'] === '1 hele quiche gekocht = 1 kwart gratis (Quiches)'
    && socPromoPart(['category_targets' => [['portion_scope' => 'ANY']]]) === null && $pnMeme['court'] === '4+1',
    json_encode([$pnTarte, $pnQuiche], JSON_UNESCAPED_UNICODE));
$pnExcl = socPromotionNorm(['id' => 24, 'promotion_type' => 'BUY_X_GET_Y', 'name' => 'Cougnou 4+1', 'shop_scope_type' => 'ALL_SHOPS',
    'trigger' => ['quantity' => 4, 'quantity_unit' => 'ITEM', 'category_ids' => [81126], 'categories' => [['id' => 81126, 'name' => 'Cougnou']], 'excluded_product_ids' => [6700139]],
    'reward' => ['type' => 'FREE', 'quantity' => 1, 'category_ids' => [81126], 'categories' => [['id' => 81126, 'name' => 'Cougnou']], 'excluded_product_ids' => [6700139]]]);
check('un produit que TF Buddy exclut d’une promotion : jamais proposé (Cougnou Nature), les autres de la catégorie si ; la clé le distingue',
    $pnExcl['exclus'] === [6700139] && $pnExcl['court'] === '4+1'
    && sfPromotionsDe('4', ['apiId' => 6700139, 'categoryId' => 81126], [['shops' => []] + $pnExcl]) === []
    && count(sfPromotionsDe('4', ['apiId' => 4100016, 'categoryId' => 81126], [['shops' => []] + $pnExcl])) === 1
    && socPromoCle($pnExcl) !== socPromoCle(['exclus' => []] + $pnExcl),
    json_encode($pnExcl, JSON_UNESCAPED_UNICODE));
$tFr = '{offre} sur {produit} chez L’Atelier By {ville}, du {du} au {au} !'; $tNl = '{offre} op {produit} bij L’Atelier By {ville}, van {du} tot {au}!';
check('la période d’un modèle au jour du post : à venir telle quelle ; commencée, « jusqu’au » ; sans fin, tue (français, néerlandais)',
    sfPeriodeTexte($tFr, '2026-12-14', '2026-12-20', '2026-12-14') === $tFr
    && sfPeriodeTexte($tFr, '2026-10-18', '2027-01-31', '2026-12-14') === '{offre} sur {produit} chez L’Atelier By {ville}, jusqu’au {au} !'
    && sfPeriodeTexte($tNl, '2026-10-18', '2027-01-31', '2026-12-14') === '{offre} op {produit} bij L’Atelier By {ville}, tot {au}!'
    && sfPeriodeTexte($tFr, null, null, '2026-12-14') === '{offre} sur {produit} chez L’Atelier By {ville} !'
    && sfPeriodeTexte($tNl, null, null, '2026-12-14') === '{offre} op {produit} bij L’Atelier By {ville}!'
    && sfPeriodeTexte($tFr, null, '2027-01-31', '2026-12-14') === '{offre} sur {produit} chez L’Atelier By {ville}, jusqu’au {au} !'
    && sfPoint('4 + 1 offert (Cougnou)') === '4 + 1 offert (Cougnou).' && sfPoint('Bundle !') === 'Bundle !');
check('le bandeau d’une promotion du réseau déjà commencée : « Jusqu’au … » ; à venir, « Du … au … » ; sans jour du post, comme avant',
    socVaPeriode('2026-10-18', '2027-01-31', 'fr', '2026-12-14') === 'Jusqu’au dimanche 31 janvier' && socVaPeriode('2026-10-18', '2027-01-31', 'nl', '2026-12-14') === 'Tot zondag 31 januari'
    && str_starts_with(socVaPeriode('2026-12-14', '2026-12-20', 'fr', '2026-12-14'), 'Du lundi 14') && str_starts_with(socVaPeriode('2026-10-18', '2027-01-31', 'fr'), 'Du dimanche 18 octobre')
    && socVaPeriode(null, null, 'fr', '2026-12-14') === '');
// Les créneaux d'une promotion (12/12/2026, maquette cm-promos-creneaux-mois) : `schedule` de TF Buddy, lu, dit, vérifié.
$crPisto = socPromotionNorm(['id' => 23, 'promotion_type' => 'PERCENTAGE_DISCOUNT', 'name' => 'Pistolekes', 'discount_value' => 10, 'shop_scope_type' => 'SELECTED_SHOPS', 'shop_ids' => [4],
    'valid_from' => '2026-10-18', 'valid_to' => '2027-10-18', 'trigger' => ['product_ids' => [1]],
    'schedule' => [['day_of_week' => 6, 'time_from' => '06:00:00', 'time_to' => '18:00:00'], ['day_of_week' => 7, 'time_from' => '06:00:00', 'time_to' => '18:00:00']]]);
check('les créneaux de TF Buddy : regroupés par heures ; les sept jours, toute la journée = sans créneau ; vide = tous les jours',
    ($crPisto['creneaux'] ?? null) === [['jours' => [6, 7], 'de' => '06:00', 'a' => '18:00']]
    && socPromoCreneaux([]) === [] && socPromoCreneaux(array_map(static fn ($j) => ['day_of_week' => $j, 'time_from' => '00:00:00', 'time_to' => '23:59:00'], range(1, 7))) === []
    && socPromoCreneaux([['day_of_week' => 1, 'time_from' => '06:00:00', 'time_to' => '08:00:00'], ['day_of_week' => 5, 'time_from' => '06:00:00', 'time_to' => '12:00:00']])
        === [['jours' => [1], 'de' => '06:00', 'a' => '08:00'], ['jours' => [5], 'de' => '06:00', 'a' => '12:00']]
    && socPromoJoursSemaine(['creneaux' => []]) === [1, 2, 3, 4, 5, 6, 7] && socPromoJoursSemaine($crPisto) === [6, 7], json_encode($crPisto['creneaux'] ?? null));
check('une promotion à créneau ne vaut que ses jours, dans ses dates ; le premier jour où elle vaut',
    socPromoVautLe($crPisto, '2026-12-19') && socPromoVautLe($crPisto, '2026-12-20') && !socPromoVautLe($crPisto, '2026-12-17')
    && !socPromoVautLe($crPisto, '2027-10-23') && socPromoPremierJour($crPisto, '2026-12-14', '2026-12-31') === '2026-12-19'
    && socPromoPremierJour($crPisto, '2026-12-14', '2026-12-18') === null && socPromoVautLe(['du' => null, 'au' => null, 'creneaux' => []], '2026-12-17'));
check('les créneaux en mots : jours et heures (fr, nl), « du lundi au vendredi », plusieurs créneaux',
    socPromoCreneauTexte($crPisto, 'fr') === 'samedi et dimanche, de 6 h à 18 h' && socPromoCreneauTexte($crPisto, 'nl') === 'elke zaterdag en zondag, van 6 tot 18 u'
    && socPromoCreneauTexte(['creneaux' => [['jours' => [1, 2, 3, 4, 5], 'de' => '06:30', 'a' => '11:00']]], 'fr') === 'du lundi au vendredi, de 6 h 30 à 11 h'
    && socPromoCreneauTexte(['creneaux' => [['jours' => [1, 2, 3, 4, 5], 'de' => '06:30', 'a' => '11:00']]], 'nl') === 'van maandag tot vrijdag, van 6.30 tot 11 u'
    && socPromoCreneauTexte(['creneaux' => []], 'fr') === 'tous les jours' && socPromoCreneauTexte($crPisto, 'fr', true) === 'samedi et dimanche'
    && socPromoCreneauTexte(['creneaux' => [['jours' => [1], 'de' => '06:00', 'a' => '08:00'], ['jours' => [5], 'de' => '06:00', 'a' => '12:00']]], 'fr') === 'lundi, de 6 h à 8 h ; vendredi, de 6 h à 12 h',
    socPromoCreneauTexte($crPisto, 'nl'));
check('la mention du texte dit les créneaux avant les dates',
    str_starts_with(sfMention($crPisto, 'Halle', 'fr'), 'Offre valable samedi et dimanche, de 6 h à 18 h, du ')
    && str_starts_with(sfMention($crPisto, 'Halle', 'nl'), 'Aanbod geldig elke zaterdag en zondag, van 6 tot 18 u, van '), sfMention($crPisto, 'Halle', 'nl'));
check('le bandeau d’une promotion à créneau : ses jours et ses heures, puis sa fin ; sans créneau, « Tous les jours · jusqu’au … » ; l’année au-delà de six mois',
    socVaPeriodePromo($crPisto, 'nl', '2026-12-19') === 'Elke zaterdag en zondag · van 6 tot 18 u · tot maandag 18 oktober 2027'
    && socVaPeriodePromo($crPisto, 'fr', '2026-12-19') === 'Chaque samedi et dimanche · de 6 h à 18 h · jusqu’au lundi 18 octobre 2027'
    && socVaPeriodePromo(['du' => '2026-10-18', 'au' => '2027-01-31', 'creneaux' => []], 'fr', '2026-12-14') === 'Tous les jours · jusqu’au dimanche 31 janvier'
    && socVaPeriodePromo(['du' => null, 'au' => null, 'creneaux' => []], 'fr', '2026-12-14') === '',
    socVaPeriodePromo($crPisto, 'fr', '2026-12-19'));
// Les noms lus dans TF Buddy, propres (12/12/2026) : « Cougnou - Sucre & Canelle » y porte quatre tabulations à la fin.
check('un nom de TF Buddy : tabulations, insécables et espaces répétés → un espace, rien d’autre ne change',
    socNomTfb("Cougnou - Sucre & Canelle\t\t\t\t") === 'Cougnou - Sucre & Canelle' && socNomTfb(" Pain\u{00A0}\u{00A0}gris \n") === 'Pain gris'
    && socNomTfb('Tartes – Ø 28 cm') === 'Tartes – Ø 28 cm' && socNomTfb(null) === '');
$cacheNoms = socSetting('tfb_cache_catalogue_4');
socSettingPut('tfb_cache_catalogue_4', ['v' => 5, 'le' => time(), 'items' => [['id' => 'p4100016', 'apiId' => 4100016, 'name' => "Cougnou - Sucre & Canelle\t\t\t\t",
    'nameNl' => "Cougnou - Suiker  & Kaneel\t", 'price' => '2,90', 'img' => 'img/illus/products/bread-1.png', 'photo' => null, 'gamme' => 'Cougnous']]], false);
$nomsLus = sfCatalogueBrut('4')[0] ?? [];
socSettingPut('tfb_cache_catalogue_4', $cacheNoms, false);
check('un catalogue gardé avant le nettoyage se lit propre (pas besoin d’attendre les 6 h)',
    ($nomsLus['name'] ?? '') === 'Cougnou - Sucre & Canelle' && ($nomsLus['nameNl'] ?? '') === 'Cougnou - Suiker & Kaneel' && ($nomsLus['price'] ?? '') === '2,90');
$ids = array_column($tp['propositions'] ?? [], 'id');
$parId = array_column($tp['propositions'] ?? [], null, 'id');
check('propositions : la gamme qui finit dans 5 jours d’abord, la promotion du réseau valable chez Halle, la caisse du mois dernier', $code === 200
    && ($ids[0] ?? '') === 'g-8' && in_array('pr-901', $ids, true) && in_array('ch-' . $moisT, $ids, true), json_encode($ids));
check('propositions : ni la gamme de toute l’année, ni « test », ni une période fermée au webshop ou trop lointaine, ni une promotion d’une autre boutique ou trop lointaine',
    !array_intersect($ids, ['g-14', 'g-5', 'g-9', 'g-10', 'g-11', 'pr-902', 'pr-903']) && !array_filter($tp['propositions'], static fn ($x) => isset($x['score'])), json_encode($ids));
$g8 = $parId['g-8'] ?? [];
check('gamme : son nom sans émoji, sa raison (plus que 6 jours), les produits de la boutique (photo, prix)', ($g8['titre'] ?? '') === 'Noël & Nouvel An'
    && str_contains((string) ($g8['pourquoi'] ?? ''), 'plus que 6 jours') && ($g8['au'] ?? '') === $jT(5) && ($g8['produits'][0]['id'] ?? '') === 'p1'
    && ($g8['produits'][0]['prix'] ?? '') === '4,20' && count($g8['produits']) === 1, json_encode($g8));
$pr = $parId['pr-901'] ?? [];
check('promotion : son libellé, ses dates, la mention ajoutée au post (fr et nl)', ($pr['offre']['id'] ?? 0) === 901 && str_contains((string) ($pr['offre']['mention'] ?? ''), 'toutes les boutiques')
    && str_contains((string) ($pr['offre']['mentionNl'] ?? ''), 'alle winkels') && ($pr['produits'][0]['id'] ?? '') === 'p1', json_encode($pr));
$ch = $parId['ch-' . $moisT] ?? [];
check('caisse : les pièces vendues le mois dernier (sans les portions), la moyenne par jour, les passages en caisse', ($ch['chiffre']['lignes'][0]['valeur'] ?? 0) === 1793
    && ($ch['chiffre']['lignes'][0]['nom'] ?? '') === 'Brioche croustillante' && ($ch['chiffre']['lignes'][1]['nom'] ?? '') === 'Pain gris' && count($ch['chiffre']['lignes'] ?? []) === 2
    && ($ch['chiffre']['lignes'][0]['parJour'] ?? 0) === (int) round(1793 / (int) date('t', strtotime($moisT . '-01'))) && ($ch['chiffre']['tickets'] ?? 0) === 5890
    && str_contains((string) ($ch['pourquoi'] ?? ''), '1 793'), json_encode($ch));
check('ce que Trooper a lu : gammes, promotions, opérations, caisse, calendrier', array_column($tp['sources'] ?? [], 'nom') === ['Vos gammes en vente', 'Promotions du réseau', 'Opérations du réseau', 'Votre caisse', 'Votre calendrier']
    && $tp['ia'] === false, json_encode($tp['sources'] ?? null));
$nTfb = count($tfbTr);
$fr('GET', '/franchise/trooper');
$gardees = count($tfbTr) === $nTfb;
$fr('GET', '/franchise/trooper', [], ['relire' => '1']);
check('propositions gardées dans la journée ; « Relire » relit TF Buddy', $gardees && count($tfbTr) > $nTfb);
// 05/12/2026, Sam : « code-le avec 3 promotions » (à Halle, 7 places sur 8 allaient aux promotions ; maquette
// docs/maquettes/trooper-limite-promotions/). Les numéros et les fins sont ceux de Halle ce jour-là.
$pT = static fn (string $id, string $type, int $score, ?string $au = null) => ['id' => $id, 'type' => $type, 'score' => $score, 'au' => $au];
$choixT = socTrChoisir([$pT('pr-2', 'promotion', 92), $pT('pr-8', 'promotion', 92), $pT('pr-23', 'promotion', 92, $jT(317)), $pT('pr-24', 'promotion', 92, $jT(57)),
    $pT('pr-85', 'promotion', 92, $jT(15)), $pT('pr-27', 'promotion', 99, $jT(1)), $pT('g-9', 'gamme', 95, $jT(5)), $pT('g-7', 'gamme', 72, $jT(58)),
    $pT('g-10', 'gamme', 50, $jT(41)), $pT('g-8', 'gamme', 50, $jT(41)), $pT('ch-1', 'chiffre', 60, $jT(-5))]);
check('propositions : 8, dont 3 promotions au plus (celles qui finissent le plus tôt), puis les gammes et la caisse ; par score, fin, numéro',
    array_column($choixT, 'id') === ['pr-27', 'g-9', 'pr-85', 'pr-24', 'g-7', 'ch-1', 'g-8', 'g-10'], json_encode(array_column($choixT, 'id')));
$seulesT = socTrChoisir(array_merge([$pT('g-1', 'gamme', 50)], array_map(static fn (int $i) => $pT('pr-' . $i, 'promotion', 92), range(1, 10))));
$peuT = socTrChoisir([$pT('pr-1', 'promotion', 92), $pT('pr-2', 'promotion', 92), $pT('g-1', 'gamme', 50)]);
check('propositions : sans assez d’autres idées, les promotions suivantes reprennent les places (jamais moins de 8 quand il y en a)',
    count($seulesT) === 8 && end($seulesT)['id'] === 'g-1' && count(array_filter($seulesT, static fn ($x) => $x['type'] === 'promotion')) === 7
    && array_column($peuT, 'id') === ['pr-1', 'pr-2', 'g-1'], json_encode([array_column($seulesT, 'id'), array_column($peuT, 'id')]));
$cachePromosT = promosFixeLu();
$promoT = static fn (int $id, ?string $du, ?string $au) => ['id' => $id, 'type' => 'BUY_X_GET_Y', 'nom' => 'Promo ' . $id, 'libelle' => 'offre ' . $id, 'court' => '1+1',
    'du' => $du, 'au' => $au, 'tous' => true, 'shops' => [], 'produits' => [1], 'categories' => []];
promosFixe(['le' => time(), 'items' => [$promoT(911, $jT(-2), $jT(3)), $promoT(912, null, null), $promoT(913, $jT(2), $jT(9)), $promoT(914, $jT(-1), $jT(11))]]);
[$prT] = socTrPromotionsBoutique('4', sfCatalogueBrut('4'), date('Y-m-d'), 'Halle');
promosFixe($cachePromosT);
check('promotion : celle qui finit dans 3 jours monte comme une gamme qui finit (97) ; dans 11 jours ou sans fin, 92 ; à venir, 74',
    array_column($prT, 'score', 'id') === ['pr-911' => 97, 'pr-912' => 92, 'pr-913' => 74, 'pr-914' => 92], json_encode(array_column($prT, 'score', 'id')));

// Les textes sans IA : écrits depuis les faits, dans les langues de la Page (nl d'abord), un par date d'une série.
[$code, $tx] = $fr('POST', '/franchise/trooper/textes', ['id' => 'g-8', 'produits' => ['p1'], 'gabarit' => 'produit-4x5']);
$tous = json_encode($tx['textes'] ?? []);
check('textes sans IA : trois par langue de la Page, ceux du visuel (nl puis fr), sans lien ni hashtag', $code === 200 && $tx['ia'] === false
    && count($tx['textes']['nl'] ?? []) === 3 && count($tx['textes']['fr'] ?? []) === 3 && array_keys($tx['visuel']) === ['nl', 'fr'] && $tx['serie'] === null
    && str_contains($tx['textes']['fr'][0], 'Brioche croustillante à 4,20 € chez L’Atelier By Halle') && !preg_match('#https?://|www\.|\#\w#', $tous), json_encode($tx));
[$code, $tx] = $fr('POST', '/franchise/trooper/textes', ['id' => 'ch-' . $moisT, 'n' => 3, 'dates' => [$jT(3), $jT(10), $jT(17)]]);
check('chiffre : le nombre écrit à la belge (1 793 / 1.793), en grand sur le visuel ; série : un texte par date', $code === 200
    && str_contains($tx['textes']['fr'][0], '1 793') && str_contains($tx['textes']['nl'][0], '1.793') && ($tx['visuel']['fr']['grand'] ?? '') === '1 793'
    && count($tx['serie']['nl'] ?? []) === 3 && count(array_unique($tx['serie']['fr'])) === 3, json_encode($tx));
// 04/12/2026, Sam : « il peut y avoir un visuel par post » ; « s'il demande 3 posts, l'assistant doit créer 3 posts différents ».
$lignesCh = array_column($ch['chiffre']['lignes'] ?? [], 'nom');
check('série : un post différent à chaque date, le visuel de chacun (la ligne de la caisse mise en avant tourne), ses produits', count($tx['serieVisuel']['fr'] ?? []) === 3
    && count($tx['serieVisuel']['nl'] ?? []) === 3 && count($tx['serieProduits'] ?? []) === 3 && ($tx['serieVisuel']['fr'][0]['grand'] ?? '') === '1 793'
    && count($lignesCh) >= 2 && count(array_unique(array_column($tx['serieVisuel']['fr'], 'titre'))) === min(3, count($lignesCh))
    && str_contains($tx['serie']['fr'][1], $lignesCh[1]), json_encode([$tx['serieVisuel'] ?? null, $tx['serie'] ?? null, $lignesCh]));
[$c1, $e1] = $fr('POST', '/franchise/trooper/textes', ['id' => 'g-999']);
[$c2, $e2] = $fr('POST', '/franchise/trooper/textes', ['id' => 'autre-annonce']);
[$c3, $e3] = $fr('POST', '/franchise/trooper/textes', ['id' => 'autre-annonce', 'phrase' => 'Dégustation samedi, voir www.exemple.be']);
[$c4, $tx4] = $fr('POST', '/franchise/trooper/textes', ['id' => 'autre-annonce', 'phrase' => 'Dégustation de bûches samedi à 11:00']);
check('proposition inconnue : 404 ; une annonce sans phrase ou avec un lien : 422 ; une annonce : ses textes', $c1 === 404 && $c2 === 422 && $c3 === 422
    && str_contains((string) $e3['error'], 'Pas de lien') && $c4 === 200 && str_contains($tx4['textes']['fr'][0], 'Dégustation de bûches samedi à 11:00 chez L’Atelier By Halle'), json_encode([$e1, $e2, $tx4]));

// Avec l'IA (simulée) : ses textes, nettoyés (un lien glissé est retiré), complétés par les textes simples s'il en manque.
socSettingPut('anthropic_api_key', 'sk-test-trooper', true); socSettingPut('ia_modele', 'claude-opus-9', false);
$iaTr = [];
SocIa::$transport = static function (string $m, string $url, array $h, ?string $body) use (&$iaTr): array {
    $req = $body !== null ? (array) json_decode($body, true) : [];
    $iaTr[] = $req;
    $props = $req['output_config']['format']['schema']['properties'] ?? [];
    if (isset($props['sujet'])) {
        $j = ['sujet' => 'brioche du dimanche', 'ton' => 'chaleureux', 'miseEnPage' => 'photo seule, texte court', 'idee' => 'Montrer votre brioche croustillante au réveil'];
    } else {
        $v = ['surtitre' => 'Fait maison', 'titre' => 'BRIOCHE', 'quand' => 'Ce week-end', 'grand' => '4,20 €', 'phrase' => 'Dorée au beurre', 'encadre' => 'En boutique', 'fin' => 'À bientôt'];
        $j = ['variantes' => ['nl' => ['Onze brioche wacht op u in Halle.', 'Krokant en zacht.', 'Tot zondag!'], 'fr' => ['Notre brioche vous attend à Halle, infos sur www.exemple.be', 'Croustillante et tendre.', 'À dimanche !']],
            'serie' => ['nl' => ['Week 1 in Halle.'], 'fr' => ['Semaine 1 à Halle.']], 'visuel' => ['nl' => $v, 'fr' => $v],
            'serieVisuel' => ['nl' => [['titre' => 'WEEK 1'] + $v], 'fr' => [['titre' => 'SEMAINE 1'] + $v]]];
    }
    return [200, json_encode(['stop_reason' => 'end_turn', 'content' => [['type' => 'text', 'text' => json_encode($j)]]])];
};
[$code, $tx] = $fr('POST', '/franchise/trooper/textes', ['id' => 'g-8', 'produits' => ['p1'], 'n' => 2, 'dates' => [$jT(3), $jT(10)]]);
$demande = (string) ($iaTr[0]['messages'][0]['content'] ?? '');
check('avec l’IA : ses trois textes par langue (le lien glissé retiré), la série complétée, les faits transmis viennent de TF Buddy', $code === 200 && $tx['ia'] === true
    && $tx['textes']['fr'][0] === 'Notre brioche vous attend à Halle, infos sur' && count($tx['serie']['fr']) === 2 && $tx['serie']['fr'][0] === 'Semaine 1 à Halle.'
    && ($tx['visuel']['nl']['grand'] ?? '') === '4,20 €' && str_contains($demande, 'Brioche croustillante') && str_contains($demande, '4,20'), json_encode([$tx, $demande]));
check('avec l’IA : le visuel de chaque date demandé (le produit mis en avant à chaque date), complété par les textes simples s’il en manque',
    in_array('serieVisuel', $iaTr[0]['output_config']['format']['schema']['required'] ?? [], true) && str_contains($demande, 'Un post différent à chaque date')
    && ($tx['serieVisuel']['fr'][0]['titre'] ?? '') === 'SEMAINE 1' && ($tx['serieVisuel']['nl'][0]['titre'] ?? '') === 'WEEK 1' && count($tx['serieVisuel']['fr']) === 2
    && ($tx['serieVisuel']['fr'][1]['titre'] ?? '') !== '' && ($tx['serieProduits'][1][0] ?? '') === 'p1', json_encode([$tx['serieVisuel'] ?? null, $tx['serieProduits'] ?? null]));
$iaTr = [];
$fr('POST', '/franchise/trooper/textes', ['id' => 'g-8', 'produits' => ['p1'], 'gabarit' => 'carrousel']);
$fr('POST', '/franchise/trooper/textes', ['id' => 'g-8', 'produits' => ['p1'], 'gabarit' => 'bilan:duo-produit']);
$fr('POST', '/franchise/trooper/textes', ['id' => 'g-8', 'produits' => ['p1'], 'gabarit' => 'bilan:inconnu']);
$vus = array_map(static fn ($r) => preg_match('/Visuel choisi : ([^\n]+)\./u', (string) ($r['messages'][0]['content'] ?? ''), $m) ? $m[1] : '', $iaTr);
check('avec l’IA : le visuel choisi lui est dit (un carrousel, un gabarit du carrousel bilan ; un nom inconnu, rien)', $vus === ['carrousel', 'bilan:duo-produit', ''], json_encode($vus));

// Un lien Instagram ou Facebook partagé : lu (oEmbed de Meta, sinon balises og:), analysé, une proposition « à sa manière ».
socSettingPut('meta_app_id', '4242', false); socSettingPut('meta_app_secret', 'secret-app', true);
$oembed = [];
Meta::$transport = static function (string $m, string $url, array $p) use ($metaT, &$oembed): array {
    if (str_contains($url, '/instagram_oembed')) {
        $oembed[] = $p;
        return [200, ['author_name' => 'boulangeriex', 'thumbnail_url' => 'https://scontent.cdninstagram.com/b.jpg',
            'html' => '<blockquote><p>Notre brioche croustillante du dimanche, dorée au beurre</p><p>A post shared by Boulangerie X (@boulangeriex)</p></blockquote>']];
    }
    if (str_contains($url, '/oembed_')) { return [400, ['error' => ['code' => 100, 'message' => 'Unsupported']]]; }
    return $metaT($m, $url, $p);
};
$webTr = [];
SocTrWeb::$transport = static function (string $url) use (&$webTr): array {
    $webTr[] = $url;
    if ($url === 'https://m.facebook.com/boulangeriex/posts/123?story_fbid=9') { return [302, '', '/boulangeriex/posts/pfbid02']; }
    if ($url === 'https://m.facebook.com/boulangeriex/posts/pfbid02') {
        return [200, '<html><head><meta property="og:title" content="Boulangerie X sur Facebook"><meta property="og:description" content="Nos galettes des rois arrivent samedi !">'
            . '<meta property="og:image" content="https://scontent.xx.fbcdn.net/g.jpg"></head></html>', null];
    }
    if (str_contains($url, '/prive')) { return [302, '', 'https://evil.example/login']; }
    return [404, '', null];
};
[$c0, $e0] = $fr('POST', '/franchise/trooper/lien', ['url' => 'https://www.exemple.com/p/ABC/']);
// L'espace boutique n'a plus Instagram (17/12/2026) : un lien Instagram y est refusé ; Troop le lit encore (/integration/liens).
[$cIg, $eIg] = $fr('POST', '/franchise/trooper/lien', ['url' => 'instagram.com/p/ABC123/?igsh=xyz']);
$_SERVER['HTTP_X_SERVICE_TOKEN'] = 'JETON-SERVICE-TEST';
[$code, $li] = $fr('GET', '/integration/liens', [], ['url' => 'instagram.com/p/ABC123/?igsh=xyz']);
unset($_SERVER['HTTP_X_SERVICE_TOKEN']);
check('lien : hors Instagram et Facebook refusé (422) ; Instagram refusé à la boutique (422) ; lu pour Troop par l’oEmbed de Meta (jeton de l’application), sans la formule d’intégration', $c0 === 422
    && str_contains((string) $e0['error'], 'pas un lien Instagram') && $cIg === 422 && str_contains((string) $eIg['error'], 'lien Facebook')
    && $code === 200 && $li['lien']['url'] === 'https://instagram.com/p/ABC123/' && $li['lien']['genre'] === 'post'
    && $li['lien']['lu'] === 'oembed' && $li['lien']['auteur'] === 'boulangeriex' && str_contains($li['lien']['texte'], 'Notre brioche croustillante') && !str_contains($li['lien']['texte'], 'A post shared')
    && ($oembed[0]['access_token'] ?? '') === '4242|secret-app' && $webTr === [], json_encode([$e0, $eIg, $li, $oembed]));
[$code, $li] = $fr('POST', '/franchise/trooper/lien', ['url' => 'https://m.facebook.com/boulangeriex/posts/123?ref=share&story_fbid=9']);
check('lien : analysé (sujet, ton, mise en page, idée) ; la proposition reprend l’idée et les produits de la boutique cités, jamais le texte', ($li['analyse']['sujet'] ?? '') === 'brioche du dimanche'
    && str_starts_with((string) ($li['proposition']['id'] ?? ''), 'l-') && $li['proposition']['type'] === 'lien' && $li['proposition']['titre'] === 'Brioche du dimanche'
    && ($li['proposition']['produits'][0]['id'] ?? '') === 'p1' && !isset($li['proposition']['le']), json_encode($li['proposition'] ?? null));
[$code, $txl] = $fr('POST', '/franchise/trooper/textes', ['id' => $li['proposition']['id']]);
check('lien : Trooper écrit à partir de la proposition gardée (7 jours)', $code === 200 && ($txl['proposition']['type'] ?? '') === 'lien', json_encode($txl));
socSettingPut('anthropic_api_key', null, true);
[$code, $lf] = $fr('POST', '/franchise/trooper/lien', ['url' => 'https://m.facebook.com/boulangeriex/posts/123?ref=share&story_fbid=9']);
check('lien Facebook : paramètres de suivi retirés ; oEmbed refusé, les balises og: lues (une redirection sur Facebook suivie) ; sans IA, lu mais pas analysé', $code === 200
    && $lf['lien']['url'] === 'https://m.facebook.com/boulangeriex/posts/123?story_fbid=9' && $lf['lien']['lu'] === 'og' && $lf['lien']['texte'] === 'Nos galettes des rois arrivent samedi !'
    && $lf['lien']['image'] === 'https://scontent.xx.fbcdn.net/g.jpg' && $lf['analyse'] === null && str_contains((string) $lf['erreur'], 'non configurée'), json_encode($lf));
[$c5, $e5] = $fr('POST', '/franchise/trooper/lien', ['url' => 'https://www.facebook.com/prive']);
[$c6, $l6] = $fr('POST', '/franchise/trooper/lien', ['url' => 'https://www.facebook.com/prive', 'note' => 'J’aime leur vitrine de Noël']);
check('lien illisible (redirection hors Facebook) : 502 et quoi faire ; avec ce que la boutique en dit, Trooper s’en sert', $c5 === 502 && str_contains((string) $e5['error'], 'dites en une phrase')
    && !in_array('https://evil.example/login', $webTr, true) && $c6 === 200 && $l6['lien']['lu'] === 'rien' && $l6['proposition']['note'] === 'J’aime leur vitrine de Noël', json_encode([$e5, $l6]));
unset($_SERVER['HTTP_X_SERVICE_TOKEN'], $_SERVER['HTTP_X_TROOPER_JETON']);
[$c7] = $fr('GET', '/integration/liens', [], ['url' => 'https://instagram.com/p/ABC123/']);
$_SERVER['HTTP_X_SERVICE_TOKEN'] = 'JETON-SERVICE-TEST';
[$c8, $l8] = $fr('GET', '/integration/liens', [], ['url' => 'https://instagram.com/p/ABC123/']);
unset($_SERVER['HTTP_X_SERVICE_TOKEN']);
check('Troop lit un lien par /integration/liens : sans jeton 401 ; au jeton de service, le lien lu', $c7 === 401 && $c8 === 200 && ($l8['lien']['auteur'] ?? '') === 'boulangeriex', json_encode($l8));

// Publier avec Trooper : le modèle « Avec Trooper », toutes les règles de l'espace, un texte par langue, un par date d'une série.
$baseT = ['template' => 'fp-trooper', 'product' => 'p1', 'fb' => true, 'ig' => false, 'date' => $jT(3), 'time' => '10:00', 'visual' => $visCarre,
    'texte' => 'Notre brioche croustillante vous attend à Halle.', 'texteNl' => 'Onze krokante brioche wacht op u in Halle.', 'titre' => 'Brioche', 'postType' => 'Produit',
    'trooper' => ['proposition' => 'pr-901', 'type' => 'promotion', 'gabarit' => 'reseau:abricot<script>']];
$refusT = static function (array $patch, string $attendu) use ($fr, $baseT): bool {
    [$code, $b] = $fr('POST', '/franchise/posts', array_merge($baseT, $patch));
    return $code === 422 && str_contains((string) ($b['error'] ?? ''), $attendu);
};
check('Trooper : le texte dans chaque langue de la Page, sans lien, @ ni hashtag, 700 caractères au plus ; un produit du catalogue',
    $refusT(['texte' => ''], 'Écrivez le texte en français') && $refusT(['texteNl' => ' '], 'en néerlandais') && $refusT(['texte' => 'Voir #brioche'], 'Pas de lien')
    && $refusT(['texteNl' => str_repeat('a', 701)], 'au plus 700') && $refusT(['product' => 'p999'], 'plus dans votre catalogue') && $refusT(['time' => '22:00'], 'entre 07:00 et 20:00'));
[$code, $b] = $fr('POST', '/franchise/posts', array_merge($baseT, ['offre' => ['genre' => 'promotion', 'id' => 901, 'nom' => '2 brioches + 1']]));
$pt = socItem('posts', (string) ($b['post']['id'] ?? ''));
check('Trooper : programmé (sans validation), ses textes et la mention de la promotion du réseau, son titre, son visuel, d’où il vient', $code === 200 && $pt['status'] === 'Programmé'
    && str_starts_with($pt['text'], 'Notre brioche croustillante vous attend à Halle.') && str_contains($pt['text'], 'Offre valable') && str_contains($pt['textNl'], 'Aanbod geldig')
    && $pt['title'] === 'Brioche' && $pt['type'] === 'Produit' && ($pt['media'][0]['name'] ?? '') === 'Visuel de Trooper' && str_starts_with((string) $pt['img'], 'uploads/')
    && $pt['trooper'] === ['proposition' => 'pr-901', 'type' => 'promotion', 'gabarit' => 'reseau:abricotscript'] && ($pt['promo']['label'] ?? '') === '2+1', json_encode([$code, $b, $pt]));
$textesSerie = [['texte' => 'Semaine 1 à Halle.', 'texteNl' => 'Week 1 in Halle.'], ['texte' => 'Semaine 2 à Halle.', 'texteNl' => 'Week 2 in Halle.'], ['texte' => 'Semaine 3 à Halle.', 'texteNl' => 'Week 3 in Halle.']];
check('Trooper : une série attend un texte par date', $refusT(['time' => '12:00', 'recurrence' => ['freq' => 'semaine', 'n' => 3], 'textes' => array_slice($textesSerie, 0, 2)], 'Un texte par date de la série : 3 attendus'));
[$code, $b] = $fr('POST', '/franchise/posts', array_merge($baseT, ['time' => '12:00', 'recurrence' => ['freq' => 'semaine', 'n' => 3], 'textes' => $textesSerie]));
$serieT = array_values(array_filter(socItems('posts'), static fn ($x) => ($x['serie']['id'] ?? '') !== '' && ($x['serie']['id'] ?? '') === ($b['post']['serie']['id'] ?? '-')));
usort($serieT, static fn ($a, $c) => strcmp($a['date'], $c['date']));
check('Trooper : une série où chaque date a son texte (fr et nl)', $code === 200 && count($serieT) === 3 && array_column($serieT, 'date') === [$jT(3), $jT(10), $jT(17)]
    && array_column($serieT, 'text') === ['Semaine 1 à Halle.', 'Semaine 2 à Halle.', 'Semaine 3 à Halle.'] && array_column($serieT, 'textNl') === ['Week 1 in Halle.', 'Week 2 in Halle.', 'Week 3 in Halle.'],
    json_encode([$code, $b, array_column($serieT, 'text')]));
$visT = [$png(108, 108), $png(110, 110), $png(112, 112)]; $stoT = [$png(108, 192), $png(110, 196), $png(112, 200)];
$serieAvec = static fn (array $patch) => array_merge($baseT, ['time' => '13:00', 'recurrence' => ['freq' => 'semaine', 'n' => 3], 'textes' => $textesSerie], $patch);
check('Trooper : une série attend un visuel, une story, un produit (ou aucun) par date ; un produit hors catalogue, ou un autre que celui de la promotion, refusé',
    $refusT($serieAvec(['visuels' => array_slice($visT, 0, 2)]), 'Un visuel par date de la série : 3 attendus')
    && $refusT($serieAvec(['visuels' => [$visT[0], 'data:text/html;base64,PGI+', $visT[2]]]), 'Un visuel de la série n’a pas pu')
    && $refusT($serieAvec(['format' => 'post_story', 'visualStory' => $stoT[0], 'visuels' => $visT, 'visuelsStory' => [$stoT[0], $visT[1], $stoT[2]]]), 'Une story de la série n’a pas pu')
    && $refusT($serieAvec(['produitsSerie' => ['p1', 'p999', '']]), 'Un produit de la série n’est plus dans votre catalogue')
    && $refusT($serieAvec(['produitsSerie' => ['p1', '']]), 'Un produit (ou aucun) par date de la série : 3 attendus')
    && $refusT($serieAvec(['offre' => ['genre' => 'promotion', 'id' => 901], 'produitsSerie' => ['p1', '', 'p1']]), 'Une promotion porte sur son produit')
    && $refusT(['visuels' => [$visT[0]]], 'Un visuel par date de la série : 1 attendus'));
$textesTitres = array_map(static fn ($x, $i) => $x + ['titre' => $i === 1 ? 'Brioche · sans produit' : ''], $textesSerie, array_keys($textesSerie));
[$code, $b] = $fr('POST', '/franchise/posts', $serieAvec(['format' => 'post_story', 'visualStory' => $stoT[0], 'textes' => $textesTitres,
    'visuels' => $visT, 'visuelsStory' => $stoT, 'produitsSerie' => ['p1', '', 'p1'], 'link' => 'produit']));
$serieV = array_values(array_filter(socItems('posts'), static fn ($x) => ($x['serie']['id'] ?? '') !== '' && ($x['serie']['id'] ?? '') === ($b['post']['serie']['id'] ?? '-')));
usort($serieV, static fn ($a, $c) => strcmp($a['date'], $c['date']));
check('Trooper : trois posts différents (texte, titre, visuel, story, produit et son lien), chacun le sien', $code === 200 && count($serieV) === 3
    && count(array_unique(array_column($serieV, 'img'))) === 3 && count(array_unique(array_column($serieV, 'storyImg'))) === 3
    && array_map(static fn ($x) => $x['media'][0]['src'] ?? '', $serieV) === array_column($serieV, 'img') && ($serieV[1]['media'][0]['name'] ?? '') === 'Visuel de Trooper'
    && array_column($serieV, 'product') === ['p1', null, 'p1'] && array_key_exists('product', $serieV[1]['fields'] ?? []) && $serieV[1]['fields']['product'] === null && ($serieV[1]['link'] ?? 'x') === '{webshop}'
    && array_column($serieV, 'title') === ['Brioche', 'Brioche · sans produit', 'Brioche'] && array_column($serieV, 'text') === ['Semaine 1 à Halle.', 'Semaine 2 à Halle.', 'Semaine 3 à Halle.'],
    json_encode([$code, $b, array_map(static fn ($x) => array_intersect_key($x, array_flip(['img', 'storyImg', 'product', 'link', 'title'])), $serieV)]));
// Le carrousel (le format de « HALLE OP REPEAT », DESIGN_SYSTEM §14) : de 2 à 10 images dans un seul post, le même à chaque date.
$carT = [$png(108, 135), $png(110, 137), $png(112, 140)];
check('Trooper : un carrousel compte de 2 à 10 images, part en post, est le même à chaque date ; une image illisible, refusé',
    $refusT(['carrousel' => [$carT[0]]], 'de 2 à 10 images') && $refusT(['carrousel' => array_fill(0, 11, $carT[0])], 'de 2 à 10 images')
    && $refusT(['carrousel' => $carT, 'format' => 'post_story', 'visualStory' => $stoT[0]], 'part en post, sans story')
    && $refusT(['carrousel' => [$carT[0], 'data:text/html;base64,PGI+']], 'Une image du carrousel')
    && $refusT($serieAvec(['carrousel' => $carT, 'visuels' => $visT]), 'le même à chaque date'));
[$code, $b] = $fr('POST', '/franchise/posts', array_merge($baseT, ['time' => '14:00', 'carrousel' => $carT, 'trooper' => ['proposition' => 'pr-901', 'type' => 'chiffre', 'gabarit' => 'carrousel']]));
$pc = socItem('posts', (string) ($b['post']['id'] ?? ''));
check('Trooper : un carrousel de 3 images, dans l’ordre, la première en visuel du post', $code === 200 && count($pc['media'] ?? []) === 3
    && array_column($pc['media'], 'name') === ['Carrousel de Trooper 1/3', 'Carrousel de Trooper 2/3', 'Carrousel de Trooper 3/3']
    && count(array_unique(array_column($pc['media'], 'src'))) === 3 && $pc['img'] === $pc['media'][0]['src'] && str_starts_with((string) $pc['img'], 'uploads/')
    && ($pc['trooper']['gabarit'] ?? '') === 'carrousel', json_encode([$code, $b, $pc['media'] ?? null]));
[$code, $b] = $fr('POST', '/franchise/posts', $serieAvec(['time' => '15:00', 'carrousel' => $carT]));
$serieC = array_values(array_filter(socItems('posts'), static fn ($x) => ($x['serie']['id'] ?? '') !== '' && ($x['serie']['id'] ?? '') === ($b['post']['serie']['id'] ?? '-')));
usort($serieC, static fn ($a, $c) => strcmp($a['date'], $c['date']));
check('Trooper : une série en carrousel, le même carrousel à chaque date, un texte par date', $code === 200 && count($serieC) === 3
    && array_map(static fn ($x) => count($x['media'] ?? []), $serieC) === [3, 3, 3] && count(array_unique(array_map(static fn ($x) => json_encode(array_column($x['media'], 'src')), $serieC))) === 1
    && array_column($serieC, 'text') === ['Semaine 1 à Halle.', 'Semaine 2 à Halle.', 'Semaine 3 à Halle.'], json_encode([$code, $b, array_column($serieC, 'media')]));
[, $kitT] = socRoute('GET', '/kit');
check('le kit du mois ne propose pas le modèle de Trooper', !in_array('fp-trooper', array_column($kitT['modeles'] ?? [], 'id'), true) && count($kitT['modeles'] ?? []) >= 1);
$tplT = socItem('ftemplates', 'fp-trooper');
socItemPut('ftemplates', array_merge($tplT, ['active' => false]));
[$c9] = $fr('GET', '/franchise/trooper');
check('Trooper fermé par le réseau : ses routes répondent 403, son modèle n’est plus ouvert', $c9 === 403 && $refusT(['time' => '15:00'], 'pas (ou plus) ouvert'));
socItemPut('ftemplates', $tplT);
// La pub des posts de « Avec Trooper » (src/pubposts.php). 04/12/2026, Sam : « A, montants calculés par Trooper, plafond 100 €, en euros,
// qui reprend les posts + les tokens de Trooper », puis « mettre le plafond à 500 euros par mois (en vrai à 100 euros par mois) ».
echo "  la pub des posts de Trooper\n";
$ppTroop = []; $ppReste = 100.0; $ppEngagees = []; $ppEpuise = false;
TroopCm::$transport = static function (array $c) use (&$ppTroop, &$ppReste, &$ppEngagees, &$ppEpuise): array {
    $ppTroop[] = $c;
    $budget = ['mois' => date('Y-m'), 'budget' => 500, 'depense' => round((100 - $ppReste) * 5, 2), 'pct' => (int) round(100 - $ppReste), 'epuise' => $ppEpuise];
    $jm = (int) ($c['jours_max'] ?? 7);
    switch ($c['op']) {
        case 'pub_budgets':
            return [200, ['options' => [['n' => 1, 'nom' => 'Sans pub', 'montre' => 0, 'reel' => 0, 'jours' => 0, 'rayon' => 0],
                ['n' => 2, 'nom' => 'Coup de pouce', 'montre' => 15, 'reel' => 3, 'jours' => min(3, $jm), 'rayon' => 8],
                ['n' => 3, 'nom' => 'Temps fort', 'montre' => 40, 'reel' => 8, 'jours' => min(7, $jm), 'rayon' => 15]], 'conseil' => 2, 'budget' => $budget,
                // 12/12/2026 : la grille des euros payés à Meta (montant par jour × durée), relayée telle quelle à l'écran
                'grille' => ['montants' => [1, 2, 3, 4, 5], 'durees' => [3, 5, 7], 'jours_max' => $jm, 'jour_max' => 5, 'rayon' => 8,
                    'conseil' => ['par_jour' => 3, 'jours' => 5], 'mois' => ['mois' => date('Y-m'), 'plafond' => 200, 'engage' => 35, 'reste' => 165, 'posts' => 3, 'rendu' => 0]]]];
        case 'pub_engager':
            if (isset($ppEngagees[$c['ref']])) { return [200, ['reel' => $ppEngagees[$c['ref']], 'deja' => true, 'budget' => $budget]]; }
            $reel = (float) $c['montre'] / 5;
            if ($reel > $ppReste) { return [402, ['erreur' => 'Le budget du mois de ta boutique ne couvre plus cette pub. Choisis un budget plus petit, ou publie sans pub.']]; }
            $ppReste -= $reel; $ppEngagees[$c['ref']] = $reel;
            return [200, ['reel' => $reel, 'deja' => false, 'budget' => $budget]];
        case 'pub_liberer':
            $rendu = isset($ppEngagees[$c['ref']]);
            if ($rendu) { $ppReste += $ppEngagees[$c['ref']]; unset($ppEngagees[$c['ref']]); }
            return [200, ['rendu' => $rendu, 'budget' => $budget]];
        case 'conso': case 'budget': return [200, ['budget' => $budget]];
    }
    return [500, ['erreur' => 'op ?']];
};
$actPP = socPpCompte();
$ppMeta = [];
$GLOBALS['PP_REFUS'] = false;
Meta::$transport = static function (string $m, string $url, array $p) use ($metaT, &$ppMeta, $actPP): array {
    $path = preg_replace('#^https://graph\.facebook\.com/v[\d.]+/#', '', $url);
    if ($actPP !== '' && str_starts_with($path, $actPP)) {
        $ppMeta[] = [$m, $path, $p];
        if ($m === 'GET' && $path === $actPP) { return [200, ['id' => $actPP, 'currency' => 'PLN']]; }
        if ($m === 'GET' && $path === $actPP . '/delivery_estimate') {
            return [200, ['data' => [['estimate_mau_upper_bound' => 9000, 'daily_outcomes_curve' => [['spend' => 0, 'reach' => 0, 'actions' => 0],
                ['spend' => 1000, 'reach' => 1000, 'actions' => 1000], ['spend' => 5000, 'reach' => 3000, 'actions' => 3000]]]]]];
        }
        if ($m === 'POST' && str_ends_with($path, '/adsets') && $GLOBALS['PP_REFUS']) { return [400, ['error' => ['code' => 100, 'message' => 'Budget trop faible pour cette durée']]]; }
        if ($m === 'POST' && preg_match('#/(campaigns|adsets|adcreatives|ads)$#', $path, $mm)) { return [200, ['id' => 'pp' . $mm[1] . count($ppMeta)]]; }
    }
    if ($m === 'GET' && str_starts_with($path, 'ppadcreatives')) { $ppMeta[] = [$m, $path, $p]; return [200, ['effective_object_story_id' => '111_777']]; }
    return $metaT($m, $url, $p);
};
SocPpBce::$transport = static fn (): string => "<gesmes:Envelope><Cube><Cube time='2026-12-04'><Cube currency='USD' rate='1.0512'/><Cube currency='PLN' rate='4.25'/></Cube></Cube></gesmes:Envelope>";
foreach (['taux_bce', 'pub_post_devise', 'pub_post_estimations'] as $k) { socSettingPut($k, null, false); }
check('pub : Meta configuré et compte publicitaire du réseau renseigné pour la recette', Meta::configured() && $actPP !== '', $actPP);

[$code, $po] = $fr('GET', '/franchise/trooper/pub', [], ['jours' => '5']);
$pb = $ppTroop[0] ?? [];
check('pub : trois budgets de Trooper (montrés), jours bornés par l’écran, rayon, conseil 2, budget du mois montré (500 €)', $code === 200
    && array_column($po['options'] ?? [], 'montant') === [0.0, 15.0, 40.0] && array_column($po['options'], 'jours') === [0, 3, 5] && array_column($po['options'], 'rayon') === [0, 8, 15]
    && $po['conseil'] === 2 && $po['ouvert'] === true && $po['raison'] === null && $po['budget']['montant'] == 500
    && ($pb['op'] ?? '') === 'pub_budgets' && ($pb['jours_max'] ?? 0) === 5 && ($pb['boutique']['id'] ?? '') === '4' && ($pb['client'] ?? '') === 'atelier-by', json_encode([$code, $po, $pb]));
check('pub : la grille de Troop (euros payés à Meta) relayée en camelCase : montants, durées, conseil, la pub du mois', ($po['grille']['montants'] ?? null) === [1.0, 2.0, 3.0, 4.0, 5.0]
    && ($po['grille']['durees'] ?? null) === [3, 5, 7] && ($po['grille']['joursMax'] ?? 0) === 5 && ($po['grille']['conseil']['parJour'] ?? 0) == 3
    && ($po['grille']['mois']['reste'] ?? 0) == 165 && ($po['grille']['mois']['plafond'] ?? 0) == 200 && array_key_exists('parJour', $po['options'][1] ?? []), json_encode($po['grille'] ?? null));
check('pub : la portée que Meta estime (courbe du compte du réseau, au montant converti en złotys au cours de la BCE, par jour), jamais le réel', 
    array_column($po['options'], 'portee') === [null, 1275, 3400] && !str_contains(json_encode($po), 'reel')
    && count(array_filter($ppMeta, static fn ($x) => str_ends_with($x[1], '/delivery_estimate') && ($x[2]['optimization_goal'] ?? '') === 'REACH')) === 2
    && (socSetting('taux_bce')['taux']['PLN'] ?? 0) == 4.25, json_encode([$po['options'], $ppMeta]));
$nEst = count($ppMeta);
$fr('GET', '/franchise/trooper/pub', [], ['jours' => '5']);
check('pub : l’estimation de Meta est gardée (6 h), la devise aussi', count($ppMeta) === $nEst, json_encode(array_slice($ppMeta, $nEst)));

sfSessionOuvrir(['4'], 'Gérant · Halle', 'libre');
[$code, $pl] = $fr('GET', '/franchise/trooper/pub');
[$c403, $e403] = $fr('POST', '/franchise/posts', array_merge($baseT, ['time' => '16:00', 'pub' => ['n' => 2, 'montant' => 15]]));
check('pub : espace ouvert sans l’ERP — budgets montrés, mais fermés (et pourquoi) ; programmer avec une pub : 403', $code === 200 && $pl['ouvert'] === false
    && str_contains((string) $pl['raison'], 'ERP') && $pl['conseil'] === 1 && array_column($pl['options'], 'portee') === [null, null, null]
    && $c403 === 403 && str_contains((string) $e403['error'], 'ERP'), json_encode([$pl, $e403]));
sfSessionOuvrir(['4'], 'Test Trooper', 'code');

$nPosts = count(socItems('posts'));
$nTroop = count($ppTroop);
check('pub : refusée pour une série, sans Facebook, en story seule ; un montant qui a changé : 409', 
    $refusT(['time' => '16:00', 'recurrence' => ['freq' => 'semaine', 'n' => 2], 'textes' => array_slice($textesSerie, 0, 2), 'pub' => ['n' => 2]], 'un seul post')
    && $refusT(['time' => '16:00', 'fb' => false, 'ig' => true, 'pub' => ['n' => 2]], 'cochez Facebook')
    && $refusT(['time' => '16:00', 'format' => 'story', 'visual' => $visStory, 'pub' => ['n' => 2]], 'story seule')
    && $fr('POST', '/franchise/posts', array_merge($baseT, ['time' => '16:00', 'pub' => ['n' => 2, 'montant' => 20]]))[0] === 409
    && count(socItems('posts')) === $nPosts && !array_filter(array_slice($ppTroop, $nTroop), static fn ($x) => $x['op'] === 'pub_engager'), json_encode(array_slice($ppTroop, $nTroop)));

[$code, $b] = $fr('POST', '/franchise/posts', array_merge($baseT, ['time' => '16:00', 'pub' => ['n' => 2, 'montant' => 15, 'jours' => 5]]));
$ppId = (string) ($b['post']['id'] ?? '');
$ppL = Db::row('SELECT * FROM mar_sa_pub_post WHERE post_id = ?', [$ppId]);
$eng = array_values(array_filter($ppTroop, static fn ($x) => $x['op'] === 'pub_engager'));
check('pub : programmée avec le post, engagée chez Troop (la référence du post, le montant montré), gardée ici (le réel du serveur) ; l’écran ne voit que le montré',
    $code === 200 && ($b['post']['pub']['nom'] ?? '') === 'Coup de pouce' && $b['post']['pub']['montant'] == 15 && $b['post']['pub']['statut'] === 'engagee'
    && !str_contains(json_encode($b), 'reel') && ($eng[0]['ref'] ?? '') === 'pub.' . $ppId && $eng[0]['montre'] == 15 && ($eng[0]['n'] ?? 0) === 2
    && $ppL !== null && (float) $ppL['reel'] === 3.0 && (int) $ppL['jours'] === 3 && (int) $ppL['rayon'] === 8 && $ppL['statut'] === 'engagee' && $ppReste == 97.0
    && (socItem('posts', $ppId)['pub']['montant'] ?? 0) == 15, json_encode([$code, $b['post']['pub'] ?? $b, $eng, $ppL]));
$ppReste = 2.0;
[$c402, $e402] = $fr('POST', '/franchise/posts', array_merge($baseT, ['time' => '16:30', 'pub' => ['n' => 3, 'montant' => 40]]));
check('pub : au-delà de ce qui reste du budget du mois, 402 (le message de Troop) et rien n’est programmé', $c402 === 402 && str_contains((string) $e402['error'], 'ne couvre plus')
    && count(socItems('posts')) === $nPosts + 1 && (int) Db::row('SELECT COUNT(*) n FROM mar_sa_pub_post WHERE shop_id = ?', ['4'])['n'] === 1, json_encode($e402));
$ppReste = 97.0;
[, $b2] = $fr('POST', '/franchise/posts', array_merge($baseT, ['time' => '16:30', 'pub' => ['n' => 3, 'montant' => 40]]));
$ppId2 = (string) ($b2['post']['id'] ?? '');
[$code] = $fr('POST', '/franchise/posts/' . $ppId2 . '/annuler');
$lib = array_values(array_filter($ppTroop, static fn ($x) => $x['op'] === 'pub_liberer'));
check('pub : le post annulé par la boutique, sa pub est rendue au budget', $code === 200 && ($lib[0]['ref'] ?? '') === 'pub.' . $ppId2 && $ppReste == 97.0
    && (Db::row('SELECT statut, erreur FROM mar_sa_pub_post WHERE post_id = ?', [$ppId2])['statut'] ?? '') === 'rendue', json_encode([$lib, $ppReste]));

// À la publication (cron) : la pub est créée chez Meta sur le post publié.
[, $b3] = $fr('POST', '/franchise/posts', array_merge($baseT, ['time' => '17:00', 'pub' => ['n' => 3, 'montant' => 40]]));
$ppId3 = (string) ($b3['post']['id'] ?? '');
[, $b4] = $fr('POST', '/franchise/posts', array_merge($baseT, ['time' => '17:30', 'pub' => ['n' => 2, 'montant' => 15]]));
$ppId4 = (string) ($b4['post']['id'] ?? '');
[, $b5] = $fr('POST', '/franchise/posts', array_merge($baseT, ['time' => '18:00', 'pub' => ['n' => 2, 'montant' => 15]]));
$ppId5 = (string) ($b5['post']['id'] ?? '');
$publier = static function (string $id, string $metaId): void {
    Db::exec("INSERT INTO mar_sa_publication (content_id, shop_id, canal, prevue_le, statut, meta_id, maj_le) VALUES (?, '4', 'fb', NOW(), 'publie', ?, NOW())
        ON DUPLICATE KEY UPDATE statut = 'publie', meta_id = VALUES(meta_id)", [$id, $metaId]);
    socItemPut('posts', array_merge(socItem('posts', $id), ['status' => 'Publié', 'publishedAt' => date('Y-m-d H:i:s')]));
};
$publier($ppId, '111_777');
socItemPut('posts', array_merge(socItem('posts', $ppId3), ['status' => 'Échec', 'error' => 'Page restreinte']));
socItemDelete('posts', $ppId4);
$ppMeta = [];
$suivi = socPubPostsSuivre();
$ppL = Db::row('SELECT * FROM mar_sa_pub_post WHERE post_id = ?', [$ppId]);
$adPP = socItem('ads', (string) ($ppL['ad_id'] ?? '-'));
$pm = static fn (string $fin) => array_values(array_filter($ppMeta, static fn ($x) => $x[0] === 'POST' && str_ends_with($x[1], $fin)))[0][2] ?? [];
$camp = $pm('/campaigns'); $as = $pm('/adsets'); $cr = $pm('/adcreatives'); $adm = $pm('/ads');
$tg = is_string($as['targeting'] ?? null) ? (array) json_decode($as['targeting'], true) : (array) ($as['targeting'] ?? []);
check('pub : publié, la pub part sur le compte du réseau — notoriété, couverture, ce post tel quel, active, le cercle de la boutique, Facebook', $suivi === ['lancees' => 1, 'rendues' => 2]
    && $ppL['statut'] === 'lancee' && ($camp['objective'] ?? '') === 'OUTCOME_AWARENESS' && ($camp['status'] ?? '') === 'ACTIVE' && ($as['optimization_goal'] ?? '') === 'REACH'
    && ($tg['geo_locations']['custom_locations'][0]['radius'] ?? 0) == 8 && ($tg['publisher_platforms'] ?? []) === ['facebook'] && !isset($tg['locales'])
    && ($cr['object_story_id'] ?? '') === '111_777' && ($adm['status'] ?? '') === 'ACTIVE', json_encode([$suivi, $ppL, $camp, $as, $cr, $adm]));
$duree = strtotime((string) ($as['end_time'] ?? '')) - strtotime((string) ($as['start_time'] ?? ''));
check('pub : le budget total est le réel converti au cours de la BCE (3 € × 4,25 = 12,75 PLN), pour ses jours (3) ; suivie dans les Publicités Meta',
    ($as['lifetime_budget'] ?? 0) === 1275 && abs($duree - 3 * 86400) < 120 && $ppL['devise'] === 'PLN' && (float) $ppL['montant_compte'] === 12.75 && (float) $ppL['taux'] === 4.25
    && ($adPP['status'] ?? '') === 'En revue' && ($adPP['budget'] ?? 0) == 12.75 && ($adPP['devise'] ?? '') === 'PLN' && ($adPP['post'] ?? '') === $ppId
    && ($adPP['spec']['trooper']['montre'] ?? 0) == 15, json_encode([$as, $ppL, $adPP]));
$r3 = Db::row('SELECT statut, erreur FROM mar_sa_pub_post WHERE post_id = ?', [$ppId3]); $r4 = Db::row('SELECT statut, erreur FROM mar_sa_pub_post WHERE post_id = ?', [$ppId4]);
check('pub : post en échec ou retiré du calendrier, sa pub est rendue (et pourquoi) ; le budget revient', $r3['statut'] === 'rendue' && str_contains((string) $r3['erreur'], 'pas pu être publié')
    && $r4['statut'] === 'rendue' && str_contains((string) $r4['erreur'], 'retiré du calendrier') && $ppReste == 97.0 - 3.0, json_encode([$r3, $r4, $ppReste]));
$vuePP = sfPostVue(socItem('posts', $ppId), '4');
check('pub : la boutique voit où en est sa pub (lancée), sans le réel', ($vuePP['pub']['statut'] ?? '') === 'lancee' && ($vuePP['pub']['montant'] ?? 0) == 15 && !str_contains(json_encode($vuePP['pub']), 'reel'), json_encode($vuePP['pub'] ?? null));
$GLOBALS['PP_REFUS'] = true;
$publier($ppId5, '111_778');
$suivi = socPubPostsSuivre();
$r5 = Db::row('SELECT statut, erreur FROM mar_sa_pub_post WHERE post_id = ?', [$ppId5]);
check('pub : refusée par Meta, elle est rendue au budget avec le motif de Meta', $suivi === ['lancees' => 0, 'rendues' => 1] && $r5['statut'] === 'rendue'
    && str_contains((string) $r5['erreur'], 'Budget trop faible') && $ppReste == 97.0, json_encode([$suivi, $r5, $ppReste]));
$GLOBALS['PP_REFUS'] = false;
check('pub : le suivi suivant ne relance rien', socPubPostsSuivre() === ['lancees' => 0, 'rendues' => 0]);

// Les posts prêts du community manager du dashboard (10/12/2026, maquette posts-variations, option A) : les produits de la
// gamme en cours et des campagnes du réseau, des variations (modèle × fond) sans IA, un aperçu par fond, puis post ou dark post.
echo "  les posts prêts du dashboard : gamme en cours, variations, fonds, dark post\n";
$_SERVER['HTTP_X_SERVICE_TOKEN'] = 'JETON-SERVICE-TEST';
[$code, $pv] = $fr('GET', '/integration/franchise/produits', [], ['shop' => '4']);
$pvGamme = array_values(array_filter($pv['sources'] ?? [], static fn ($x) => $x['type'] === 'gamme' && str_contains($x['titre'], 'Noël')))[0] ?? null;
check('posts prêts : les produits de la gamme en cours (périodes de TF Buddy), les fonds du visuel, le maximum de variations', $code === 200 && $pvGamme !== null
    && in_array('p1', array_column($pvGamme['produits'], 'id'), true) && array_column($pv['fonds'], 'id') === ['creme', 'ruby', 'abricot', 'noir'] && $pv['variationsMax'] === 3
    && !str_contains(json_encode($pv), '"img"'), json_encode([$code, $pv['sources'] ?? $pv, $pv['lus'] ?? null], JSON_UNESCAPED_UNICODE));
[$c1, $x1] = $fr('POST', '/integration/franchise/prets', ['shop' => '4', 'produits' => ['p999']]);
[$c2] = $fr('POST', '/integration/franchise/prets', ['shop' => '4', 'produits' => []]);
check('posts prêts : un produit hors de la gamme en cours, des campagnes et du webshop, ou aucun produit : 422', $c1 === 422 && str_contains((string) $x1['error'], 'gamme en cours') && $c2 === 422, json_encode([$c1, $x1, $c2]));
[$code, $pp1] = $fr('POST', '/integration/franchise/prets', ['shop' => '4', 'produits' => ['p1'], 'variations' => 2]);
$pr1 = $pp1['prets'] ?? [];
check('posts prêts : deux variations du produit, chacune un modèle, un fond et une mise en page différents, sans jour, avec son aperçu dessiné et le texte du modèle',
    $code === 200 && count($pr1) === 2 && array_column($pr1, 'jour') === [null, null]
    && !array_filter($pr1, static fn ($x) => (array_column(sfModeles(true), null, 'id')[$x['modele']]['promo']['kind'] ?? 'aucune') !== 'aucune') && array_column($pr1, 'remise') === [null, null] && array_column($pr1, 'offre') === [null, null]
    && count(array_unique(array_column($pr1, 'fond'))) === 2 && count(array_unique(array_column($pr1, 'mise'))) === 2 && array_column($pr1, 'produit') === ['p1', 'p1']
    && count(array_filter($pr1, static fn ($x) => preg_match('#^data:image/jpeg;base64,#', (string) $x['image']) === 1)) === 2
    && $pr1[0]['cle'] === $pr1[0]['modele'] . '|p1|' . $pr1[0]['fond'] . '|' . $pr1[0]['mise'] && str_contains((string) $pr1[0]['source'], 'Noël') && (string) $pr1[0]['texte'] !== '' && $pp1['reste'] >= 1,
    json_encode([$code, array_map(static fn ($x) => array_diff_key($x, ['image' => 1]), $pr1), $pp1['error'] ?? null], JSON_UNESCAPED_UNICODE));
[$code, $pp2] = $fr('POST', '/integration/franchise/prets', ['shop' => '4', 'produits' => ['p1'], 'variations' => 2, 'exclure' => array_column($pr1, 'cle')]);
check('« Plus de variations » : les clés déjà montrées sont écartées, deux autres viennent', $code === 200 && count($pp2['prets'] ?? []) === 2
    && !array_intersect(array_column($pp2['prets'], 'cle'), array_column($pr1, 'cle')), json_encode(array_column($pp2['prets'] ?? [], 'cle')));
// Les six mises en page (10/12/2026, Sam : « Coder les six » ; maquette consultant_BO panel/docs/maquettes/posts-gabarits).
check('les mises en page : une liste fermée (un autre nom est la Vitrine) ; les produits ne la voient qu’avec « La gamme » ouverte',
    array_keys(SOC_VA_MISES) === ['vitrine', 'plein', 'prix', 'deux-tons', 'gamme', 'etiquette', 'selection', 'promotion', 'mot', 'rdv'] && socVaMise('etiquette') === 'etiquette' && socVaMise('arche') === 'etiquette' && socVaMise('carre') === 'vitrine'
    && socVaMise(null) === 'vitrine' && socVaMise(['prix']) === 'vitrine' && array_column($pv['mises'] ?? [], 'id') === array_keys(SOC_VA_MISES), json_encode($pv['mises'] ?? null));
[$code, $ppm] = $fr('POST', '/integration/franchise/prets', ['shop' => '4', 'produits' => ['p1'], 'variations' => 3, 'mises' => ['prix', 'inconnue']]);
check('posts prêts : seules les mises en page cochées (« Le prix ») ; un nom inconnu est ignoré ; la clé dit la mise en page', $code === 200 && count($ppm['prets'] ?? []) === 3
    && array_unique(array_column($ppm['prets'], 'mise')) === ['prix'] && str_ends_with((string) $ppm['prets'][0]['cle'], '|prix'), json_encode(array_column($ppm['prets'] ?? [], 'cle')));
[$code, $ppP] = $fr('POST', '/integration/franchise/prets', ['shop' => '4', 'produits' => ['p1'], 'variations' => 3, 'mises' => ['promotion']]);
$tplsPp = array_column(sfModeles(true), null, 'id');
check('posts prêts : « La promotion » seule et aucune promotion de TF Buddy demandée : aucun post — jamais une remise ou une offre inventée (11/12/2026), ni un post redessiné en Vitrine',
    $code === 200 && ($ppP['prets'] ?? null) === [], json_encode(array_column($ppP['prets'] ?? [], 'cle')));
[$code, $ppP2] = $fr('POST', '/integration/franchise/prets', ['shop' => '4', 'produits' => ['p1'], 'variations' => 3, 'mises' => ['promotion'], 'promos' => true]);
check('posts prêts : « La promotion » avec les promotions de TF Buddy : le seul post est celui de la promotion en cours (2+1), en très grand',
    $code === 200 && count($ppP2['prets'] ?? []) === 1 && ($ppP2['prets'][0]['promotion']['id'] ?? 0) === 901 && $ppP2['prets'][0]['mise'] === 'promotion',
    json_encode(array_column($ppP2['prets'] ?? [], 'cle')));
[$code, $ppg] = $fr('POST', '/integration/franchise/prets', ['shop' => '4', 'produits' => ['p1'], 'variations' => 1, 'mises' => ['gamme']]);
check('posts prêts : « La gamme » seule et un seul produit coché : aucun post (il en faut deux d’une même gamme ou campagne)', $code === 200 && ($ppg['prets'] ?? null) === [], json_encode($ppg));
// Tout ce qui est lié au produit (12/12/2026, maquette consultant_BO panel/docs/maquettes/posts-tout-du-produit, « 1 oui 2 non
// 3 clic ») : ses illustrations lues au clic ; un clic en prend une pour les posts de ce produit, relue au dessin.
echo "  tout ce qui est lié au produit : les illustrations, le choix relu au dessin\n";
check('illustrations : une clé est webshop, dessin ou mtk:<n°> ; le reste ne passe pas',
    sfAbIllusCle('webshop') === 'webshop' && sfAbIllusCle('dessin') === 'dessin' && sfAbIllusCle('mtk:42') === 'mtk:42'
    && sfAbIllusCle('mtk:0') === null && sfAbIllusCle('mtk:x') === null && sfAbIllusCle('https://ailleurs/x.png') === null && sfAbIllusCle(['webshop']) === null && sfAbIllusCle(null) === null);
$ilProd = array_values(array_filter(sfCatalogue('4'), static fn ($p) => $p['id'] === 'p1'))[0] ?? [];
$ilGd = imagecreatetruecolor(60, 80); imagefill($ilGd, 0, 0, imagecolorallocate($ilGd, 90, 40, 20)); ob_start(); imagepng($ilGd); $ilPng = (string) ob_get_clean(); imagedestroy($ilGd);
$ilAppels = []; $ilAvant = Tfb::$transport;
$GLOBALS['SOC_MTK_LISTE'] = static fn (int $id): array => ['data' => ['items' => [
    ['id' => 71, 'product_id' => $id, 'mime_type' => 'image/png', 'shop_id' => null, 'cutout' => 1, 'usages' => ['social'], 'created_at' => '2026-12-01'],
    ['id' => 72, 'product_id' => $id, 'mime_type' => 'image/png', 'shop_id' => 4, 'cutout' => 0, 'created_at' => '2026-11-01'],
    ['id' => 73, 'product_id' => $id, 'mime_type' => 'image/png', 'shop_id' => 5, 'cutout' => 1],                 // celle d'une autre boutique
    ['id' => 74, 'product_id' => $id, 'mime_type' => 'image/png', 'valid_until' => '2020-01-01']]]];              // plus valable
Tfb::$transport = static function (string $m, string $url, array $h, ?string $body) use (&$ilAppels, $ilAvant, $ilPng): array {
    $p = (string) parse_url($url, PHP_URL_PATH);
    if (preg_match('#/media-library/(\d+)/preview$#', $p, $mm)) { $ilAppels[] = 'lien ' . $mm[1]; return [200, json_encode(['data' => ['url' => 'https://mtk.r2.dev/il' . $mm[1] . '.png']])]; }
    if (str_contains($url, 'mtk.r2.dev')) { $ilAppels[] = 'octets ' . basename($p); return [200, $ilPng]; }
    return $ilAvant($m, $url, $h, $body);
};
socMtkOublier();
[$code, $il] = $fr('GET', '/integration/franchise/illustrations', [], ['shop' => '4', 'produit' => 'p1']);
$ilCles = array_column($il['illustrations'] ?? [], 'cle');
check('illustrations : la Médiathèque de la boutique d’abord, puis celle du réseau ; jamais celle d’une autre boutique ni une périmée ; le choix d’office est dit ; liens https, aucun octet lu',
    $code === 200 && ($il['produit'] ?? '') === 'p1' && array_values(array_filter($ilCles, static fn ($c) => str_starts_with($c, 'mtk:'))) === ['mtk:72', 'mtk:71']
    && ($il['auto'] ?? '') === 'mtk:72' && ($il['mediathequeLue'] ?? null) === true
    && !array_filter($il['illustrations'], static fn ($x) => !preg_match('#^(https://|data:image/png;base64,)#', (string) $x['url']))
    && !array_filter($ilAppels, static fn ($a) => str_starts_with($a, 'octets')),
    json_encode([$code, array_map(static fn ($x) => array_diff_key($x, ['url' => 1]), $il['illustrations'] ?? []), $il['auto'] ?? null, $ilAppels, $il['error'] ?? null], JSON_UNESCAPED_UNICODE));
$ilWeb = in_array('webshop', $ilCles, true) === str_starts_with((string) ($ilProd['photo'] ?? ''), 'https://');
$ilDes = in_array('dessin', $ilCles, true) === (($ilProd['img'] ?? '') !== '' && ($ilProd['img'] ?? '') !== SF_AB_ILLUS_VIDE);
check('illustrations : la photo du webshop si elle est en https, le dessin du catalogue s’il dessine le produit (pas la bulle), en vignette PNG', $ilWeb && $ilDes
    && !array_filter($il['illustrations'] ?? [], static fn ($x) => $x['cle'] === 'dessin' && !str_starts_with((string) $x['url'], 'data:image/png')), json_encode([$ilCles, $ilProd['photo'] ?? null, $ilProd['img'] ?? null]));
[$c1] = $fr('GET', '/integration/franchise/illustrations', [], ['shop' => '4', 'produit' => 'p999']);
[$c2] = $fr('GET', '/integration/franchise/illustrations', [], ['shop' => '4', 'produit' => '../x']);
[$c3] = $fr('POST', '/integration/franchise/illustrations', ['shop' => '4', 'produit' => 'p1']);
check('illustrations : un produit hors du catalogue 404, un nom illisible 422, en lecture seulement (GET)', $c1 === 404 && $c2 === 422 && $c3 === 405, json_encode([$c1, $c2, $c3]));
$ilAppels = []; socMtkOublier();
[$code, $ilP] = $fr('POST', '/integration/franchise/prets', ['shop' => '4', 'produits' => ['p1'], 'variations' => 1, 'mises' => ['vitrine'], 'illus' => ['p1' => 'mtk:71', 'p999' => 'mtk:72']]);
check('illustrations : le choix part avec les posts prêts du produit et se dessine (l’image 71 lue, pas celle d’office)', $code === 200 && count($ilP['prets'] ?? []) === 1
    && ($ilP['prets'][0]['illus'] ?? null) === 'mtk:71' && in_array('octets il71.png', $ilAppels, true) && !in_array('octets il72.png', $ilAppels, true),
    json_encode([$code, $ilAppels, $ilP['error'] ?? null]));
$ilAppels = []; socMtkOublier();
[$code, $ilA] = $fr('POST', '/integration/franchise/apercus', ['shop' => '4', 'proposition' => array_intersect_key($ilP['prets'][0] ?? [], array_flip(['modele', 'produit', 'fond', 'mise'])) + ['illus' => 'mtk:73']]);
check('illustrations : une image d’une autre boutique n’est jamais dessinée — le choix d’office la remplace, sans erreur', $code === 200 && ($ilA['proposition']['illus'] ?? null) === 'mtk:73'
    && !in_array('octets il73.png', $ilAppels, true) && in_array('octets il72.png', $ilAppels, true) && ($ilA['proposition']['erreurs'] ?? null) === [], json_encode([$code, $ilAppels, $ilA['error'] ?? null]));
$ilAppels = []; socMtkOublier();
[$code, $ilA2] = $fr('POST', '/integration/franchise/apercus', ['shop' => '4', 'proposition' => array_intersect_key($ilP['prets'][0] ?? [], array_flip(['modele', 'produit', 'fond', 'mise'])) + ['illus' => 'https://ailleurs/x.png']]);
check('illustrations : une adresse venue de l’écran n’est pas une clé — ignorée', $code === 200 && array_key_exists('illus', $ilA2['proposition'] ?? []) && $ilA2['proposition']['illus'] === null && !array_filter($ilAppels, static fn ($a) => str_contains($a, 'ailleurs')), json_encode([$code, $ilAppels]));
Tfb::$transport = $ilAvant; $GLOBALS['SOC_MTK_LISTE'] = null; socMtkOublier();
$vaTpls = array_column(sfModeles(true), null, 'id');
$vaHalle = ['id' => '4', 'name' => 'Halle', 'address' => 'Basiliekstraat 12, 1500 Halle', 'phone' => '', 'hours' => 'de 7 h à 18 h', 'hoursNl' => 'van 7 u tot 18 u'];
$vaPh = ['img' => socVisImage('img/illus/products/cookies.png'), 'cut' => true];
$vaDims = []; $vaJpeg = [];
foreach (['vitrine', 'plein', 'prix', 'deux-tons', 'etiquette'] as $m) {
    $x = socVaPost($vaHalle, $vaTpls['fp-remise'], ['id' => 'p1', 'name' => 'Cookie chocolat', 'price' => '2,80'], ['remise' => 20, 'du' => '2026-12-14', 'au' => '2026-12-20'], 'fr', $vaPh, 'ruby', $m);
    $dim = getimagesizefromstring((string) base64_decode(substr($x, (int) strpos($x, ',') + 1)));
    $vaDims[$m] = $dim ? $dim[0] . '×' . $dim[1] : null; $vaJpeg[$m] = md5($x);
}
check('chaque mise en page se dessine (JPEG 1080 × 1350), et toutes diffèrent', array_unique($vaDims) === ['vitrine' => '1080×1350'] && count(array_unique($vaJpeg)) === 5, json_encode($vaDims));
$vaD = socVaDonnees($vaHalle, $vaTpls['fp-remise'], ['name' => 'Cookie chocolat', 'price' => '2,80'], ['remise' => 20, 'du' => '2026-12-14', 'au' => '2026-12-20'], 'fr');
$vaPrix = socVaSvg($vaD + ['produit' => $vaPh['img'], 'produitDetoure' => true, 'produitTrait' => true], socVaLogo('creme'), 'creme', 'prix');
$vaEt = socVaSvg($vaD + ['produit' => $vaPh['img'], 'produitDetoure' => true, 'produitTrait' => true], socVaLogo('creme'), 'creme', 'etiquette');
// L'étiquette remplace L'arche (11/12/2026, maquette posts-prix-promos, Sam : « B L'étiquette ») : l'étiquette de vitrine
// (deux rectangles arrondis), le nouveau prix en grand à droite, l'ancien barré ; sans prix, le nom seul, plus large.
$vaD0 = socVaDonnees($vaHalle, $vaTpls['fp-produit'], ['name' => 'Cookie chocolat', 'price' => ''], [], 'fr');
$vaEt0 = socVaSvg($vaD0 + ['produit' => $vaPh['img'], 'produitDetoure' => true, 'produitTrait' => true], socVaLogo('creme'), 'creme', 'etiquette');
check('« Le prix » : le nouveau prix en grand, l’ancien barré ; « L’étiquette » : l’étiquette, le prix en grand, l’ancien barré, sans prix le nom seul ; aucune variable laissée',
    $vaD['grand'] === '2,24 €' && $vaD['avant'] === '2,80 €' && str_contains($vaPrix, '2,24 €') && str_contains($vaPrix, '2,80 €')
    && str_contains($vaEt, 'x="80" y="936"') && str_contains($vaEt, '2,24 €') && str_contains($vaEt, '2,80 €') && !str_contains($vaEt, 'A360 360')
    && $vaD0['grand'] === '' && $vaD0['pastille'] === '' && str_contains($vaEt0, 'x="80" y="936"') && !str_contains($vaEt0, '€')
    && !preg_match('/\{[a-z_]+\}/', $vaPrix . $vaEt . $vaEt0), json_encode([$vaD['grand'], $vaD['avant'], $vaD0['grand']]));
// Le fond de film (01/01/2027, spec §9.2 : « l'image de cet instant devient le FOND du visuel »).
// Trois états, et pas un de plus : l'aplat seul, l'image d'un instant sous un voile de crème, et —
// pour une animation — l'aplat avec son voile CACHÉ, que src/anime.php échange quand la régie
// glisse le film dessous. Le produit reste par-dessus, en vraie photo (règle du 27/12/2026).
$vaFp = SOC_VA_FONDS['creme'];
$vaF0 = socVaFondSvg([], $vaFp, 1080, 1350);
$vaF1 = socVaFondSvg(['fondFilm' => ['data' => 'data:image/jpeg;base64,AAAA']], $vaFp, 1080, 1350);
$vaF2 = socVaFondSvg(['fondFilmVideo' => true], $vaFp, 1080, 1350);
check('le fond de film : aplat seul sans film ; l’image d’un instant sous un voile de crème ; une vidéo laisse l’aplat et cache le voile',
    substr_count($vaF0, '<rect') === 1 && !str_contains($vaF0, 'va-fond-film') && !str_contains($vaF0, 'va-voile')
    && str_contains($vaF1, 'class="va-fond-film"') && str_contains($vaF1, 'xMidYMid slice') && str_contains($vaF1, 'data:image/jpeg;base64,AAAA')
    && substr_count($vaF1, '<rect') === 2 && str_contains($vaF1, 'class="va-voile"') && str_contains($vaF1, 'opacity="' . SOC_VA_VOILE . '"')
    && !str_contains($vaF2, 'va-fond-film') && str_contains($vaF2, 'class="va-voile"') && str_contains($vaF2, 'style="display:none"')
    // Jamais de noir : le voile est de la couleur du fond de la charte, pas une ombre.
    && substr_count($vaF1, $vaFp['fond']) === 2 && stripos($vaF1, '#000') === false,
    json_encode([strlen($vaF0), strlen($vaF1), strlen($vaF2)]));

$vaG = socVaPost($vaHalle, sfModeleGamme(), null, [], 'fr', null, 'noir', 'gamme', ['titre' => 'Bûches et galettes', 'produits' => [
    [['name' => 'Cookie chocolat', 'price' => '2,80'], $vaPh], [['name' => 'Pain gris', 'price' => '3,10'], null], [['name' => 'Brioche', 'price' => '4,20'], $vaPh], [['name' => 'De trop', 'price' => '1'], null]]]);
$vaGd = getimagesizefromstring((string) base64_decode(substr($vaG, (int) strpos($vaG, ',') + 1)));
check('« La gamme » : un visuel pour trois produits au plus, au titre de la gamme', $vaGd !== false && $vaGd[0] === 1080 && $vaGd[1] === 1350
    && sfModeleGamme()['visual']['eyebrow'] === 'La sélection du moment' && sfModeleGamme()['product'] === 'aucun');
check('« La gamme » : ni Troop, ni le kit, ni l’espace boutique, ni les propositions de l’agent ne la proposent ; les posts prêts, si',
    !in_array('fp-gamme', array_column(sfCmModeles(), 'id'), true) && in_array('fp-gamme', array_column(sfCmModeles(true), 'id'), true)
    && !in_array('fp-gamme', array_column(socTroopModeles(), 'id'), true) && sfAbModeleGamme() !== null);
$sfG = sfAbGammeSource([['id' => 'g-1', 'type' => 'gamme', 'titre' => 'Fêtes', 'produits' => [['id' => 'p1'], ['id' => 'p2'], ['id' => 'p3']]],
    ['id' => 'c-2', 'type' => 'campagne', 'titre' => 'Saint-Nicolas', 'produits' => [['id' => 'p4'], ['id' => 'p2']]]], ['p2', 'p4']);
check('« La gamme » : la source qui porte tous les produits (la campagne ici) ; un seul produit ou deux sources différentes : aucune',
    ($sfG['titre'] ?? '') === 'Saint-Nicolas' && sfAbGammeSource([['type' => 'gamme', 'titre' => 'x', 'produits' => [['id' => 'p1'], ['id' => 'p2']]]], ['p1']) === null
    && sfAbGammeSource([['type' => 'gamme', 'titre' => 'x', 'produits' => [['id' => 'p1']]], ['type' => 'gamme', 'titre' => 'y', 'produits' => [['id' => 'p2']]]], ['p1', 'p2']) === null
    && sfAbCle(['modele' => 'fp-gamme', 'produits' => ['p1', 'p2'], 'fond' => 'noir', 'mise' => 'gamme']) === 'fp-gamme|p1+p2|noir|gamme');
[$code, $pag] = $fr('POST', '/integration/franchise/apercus', ['shop' => '4', 'proposition' => ['modele' => 'fp-gamme', 'produits' => ['p1'], 'fond' => 'creme']]);
check('aperçu de « La gamme » avec un seul produit : la raison est dite, pas de visuel', $code === 200 && ($pag['proposition']['mise'] ?? '') === 'gamme'
    && $pag['proposition']['image'] === null && str_contains(implode(' ', $pag['proposition']['erreurs'] ?? []), 'deux ou trois'), json_encode($pag));
$nPosts = count(socItems('posts'));
[$code, $pgk] = $fr('POST', '/integration/franchise/posts', ['shop' => '4', 'propositions' => [['jour' => $jT(4), 'heure' => '11:00', 'modele' => 'fp-gamme', 'produits' => ['p1', 'p404'], 'fond' => 'noir']]]);
check('programmer « La gamme » hors d’une même gamme ou campagne : refusé pour lui seul, rien n’est créé', $code === 200 && $pgk['programmes'] === 0
    && ($pgk['resultats'][0]['erreur'] ?? '') !== '' && count(socItems('posts')) === $nPosts, json_encode($pgk));
$nPosts = count(socItems('posts'));
$sfGx = null; try { sfPostCreer('4', ['template' => 'fp-gamme', 'fb' => true, 'date' => $jT(4), 'time' => '11:00', 'visual' => $vaG], ['shops' => ['4'], 'name' => 'Gérant', 'via' => 'hote']); } catch (HttpError $e) { $sfGx = $e; }
check('« La gamme » ne se crée pas depuis l’espace boutique (seulement par l’Assistant IA du dashboard)', $sfGx !== null && $sfGx->status === 422
    && str_contains($sfGx->getMessage(), 'Assistant IA') && count(socItems('posts')) === $nPosts);
// Un autre produit : le webshop de la boutique (12/12/2026, maquette consultant_BO panel/docs/maquettes/posts-autres-produits ;
// Sam : « si c'est en webshop, c'est dans la gamme »). Une source par groupe de catégorie, les plus vendus d'abord.
$wsCat = static fn (int $id, string $nom, string $groupe, bool $web = true) => ['id' => 'p' . $id, 'apiId' => $id, 'webshop' => $web, 'categoryId' => 1, 'name' => $nom,
    'nameNl' => $nom, 'price' => '3,10', 'img' => '', 'photo' => null, 'gamme' => $groupe, 'groupe' => $groupe];
socSettingPut('tfb_cache_catalogue_4', ['v' => 5, 'le' => time(), 'items' => [
    $wsCat(1, 'Brioche croustillante', 'Viennoiserie'), $wsCat(21, 'Pain gris', 'Boulangerie'), $wsCat(22, 'Baguette', 'Boulangerie'),
    $wsCat(23, 'Pain de seigle', 'Boulangerie'), $wsCat(31, 'Croissant', 'Viennoiserie'), $wsCat(41, 'Carton pro', 'B2B', false), $wsCat(12, 'Sandwich club', 'Viennoiserie')]], false);
socSettingPut('tfb_cache_menusweb_4', null, false);
socSettingPut('tfb_cache_ventes28_4', ['le' => time(), 'ventes' => [21 => 300.0, 22 => 200.0, 31 => 100.0, 1 => 50.0]], false);
[$code, $pw] = $fr('GET', '/integration/franchise/produits', [], ['shop' => '4']);
$pwW = array_values(array_filter($pw['sources'] ?? [], static fn ($x) => $x['type'] === 'webshop'));
check('un autre produit : le webshop en sources par catégorie, la plus vendue d’abord, ses produits rangés par ventes ; hors webshop : absent ; les meilleures ventes',
    $code === 200 && array_column($pwW, 'titre') === ['Boulangerie', 'Viennoiserie'] && array_column($pwW[0]['produits'], 'id') === ['p21', 'p22', 'p23']
    && array_column($pwW[0]['produits'], 'rang') === [1, 2, null] && $pwW[0]['nombre'] === 3 && ($pw['meilleures'] ?? null) === ['p21', 'p22', 'p31', 'p1']
    && !str_contains(json_encode($pwW), '"p41"') && str_starts_with((string) $pwW[0]['id'], 'w-') && in_array('Votre webshop', array_column($pw['lus'], 'nom'), true),
    json_encode([$code, $pwW, $pw['meilleures'] ?? null], JSON_UNESCAPED_UNICODE));
// Les promotions (bundles compris) et les menus des produits du webshop (12/12/2026, Sam : « pas été récupérer tous les
// bundles ou promotions liés au produit ») : dans la liste, comme ceux de la gamme ; les menus gardés par boutique.
$pwP = array_column(array_merge(...array_map(static fn ($x) => $x['produits'], $pwW)), null, 'id');
$pwM = socSetting('tfb_cache_menusweb_4');
check('un autre produit : un produit du webshop dit ses promotions du réseau (bundles compris) et ses menus de TF Buddy, les menus gardés par boutique',
    array_column($pwP['p1']['promotions'] ?? [], 'id') === [901, 903] && array_column($pwP['p12']['menus'] ?? [], 'id') === [4]
    && ($pwP['p21']['menus'] ?? null) === [] && is_array($pwM['p'][12]['m'] ?? null),
    json_encode([$pwP['p1'] ?? null, $pwP['p12'] ?? null, $pwM], JSON_UNESCAPED_UNICODE));
$pwG = $pwM; $pwG['p'][12]['m'] = [['id' => 77, 'nom' => 'Menu gardé', 'court' => '', 'detail' => '']];
socSettingPut('tfb_cache_menusweb_4', $pwG, false);
[, $pwB] = $fr('GET', '/integration/franchise/produits', [], ['shop' => '4']);
$pwB12 = array_column(array_merge(...array_map(static fn ($x) => $x['produits'], array_filter($pwB['sources'] ?? [], static fn ($x) => $x['type'] === 'webshop'))), null, 'id')['p12'] ?? [];
check('un autre produit : les menus gardés ne se relisent pas avant 6 h', array_column($pwB12['menus'] ?? [], 'id') === [77], json_encode($pwB12, JSON_UNESCAPED_UNICODE));
socSettingPut('tfb_cache_menusweb_4', null, false);
[$code, $pw1] = $fr('POST', '/integration/franchise/prets', ['shop' => '4', 'produits' => ['p21'], 'variations' => 1]);
[$c1, $x1] = $fr('POST', '/integration/franchise/prets', ['shop' => '4', 'produits' => ['p41']]);
check('un autre produit : un produit du webshop a ses posts prêts (« catégorie « Boulangerie » ») ; hors webshop : 422',
    $code === 200 && count($pw1['prets'] ?? []) === 1 && ($pw1['prets'][0]['source'] ?? '') === 'catégorie « Boulangerie »' && $c1 === 422
    && str_contains((string) $x1['error'], 'webshop'), json_encode([$code, array_map(static fn ($x) => array_diff_key($x, ['image' => 1]), $pw1['prets'] ?? []), $x1], JSON_UNESCAPED_UNICODE));
[$code, $pw2] = $fr('POST', '/integration/franchise/prets', ['shop' => '4', 'produits' => [], 'gammes' => [$pwW[0]['id'], $pwW[0]['id']], 'mises' => ['gamme']]);
[$c2, $x2] = $fr('POST', '/integration/franchise/prets', ['shop' => '4', 'gammes' => ['w-inconnue']]);
check('toute une catégorie : un post « La gamme » avec ses trois plus vendus, une seule fois ; une catégorie inconnue : 422',
    $code === 200 && count($pw2['prets'] ?? []) === 1 && ($pw2['prets'][0]['produits'] ?? null) === ['p21', 'p22', 'p23'] && $pw2['prets'][0]['mise'] === 'gamme'
    && $pw2['prets'][0]['source'] === 'catégorie « Boulangerie »' && $c2 === 422, json_encode([$code, array_map(static fn ($x) => array_diff_key($x, ['image' => 1]), $pw2['prets'] ?? []), $x2], JSON_UNESCAPED_UNICODE));
socSettingPut('tfb_cache_catalogue_4', null, false);
socSettingPut('tfb_cache_ventes28_4', null, false);
$pvJour = $jT(4);
[$code, $pa] = $fr('POST', '/integration/franchise/apercus', ['shop' => '4', 'proposition' => ['modele' => 'fp-remise', 'produit' => 'p1', 'remise' => 20, 'fond' => 'noir', 'jour' => $pvJour, 'heure' => '18:00']]);
[$c1] = $fr('POST', '/integration/franchise/apercus', ['shop' => '4', 'proposition' => ['modele' => 'fp-produit', 'produit' => 'p999', 'fond' => 'noir']]);
[$c2] = $fr('POST', '/integration/franchise/apercus', ['shop' => '4', 'proposition' => ['modele' => 'fp-trooper', 'fond' => 'noir']]);
check('aperçu : le post relu au jour choisi, fond Noir, redessiné ; « Promotion en % » sans promotion de TF Buddy passe au modèle sans promotion, la remise tapée (20 %) tombe ; un produit hors gamme ou un modèle fermé : 422',
    $code === 200 && ($pa['proposition']['cle'] ?? '') === 'fp-produit|p1|noir|vitrine' && $pa['proposition']['jour'] === $pvJour && $pa['proposition']['remise'] === null
    && $pa['proposition']['heure'] === '18:00' && preg_match('#^data:image/jpeg;base64,#', (string) $pa['proposition']['image']) === 1 && $c1 === 422 && $c2 === 422,
    json_encode([$code, isset($pa['proposition']) ? array_diff_key($pa['proposition'], ['image' => 1]) : $pa, $c1, $c2], JSON_UNESCAPED_UNICODE));
// Avec ou sans prix, et les promotions du réseau liées aux produits (11/12/2026, maquette consultant_BO
// panel/docs/maquettes/posts-prix-promos, Sam : « Coder avec tes choix »). Les promotions sont celles posées plus haut
// (901 : 2+1 en cours ; 903 : dans un mois ; 902 : Wavre seule ; 906 : la même que 901 ; 904, 905 : sans offre lisible).
$ppP1 = array_values(array_filter(array_merge(...array_map(static fn ($x) => $x['produits'], $pv['sources'] ?? [])), static fn ($p) => $p['id'] === 'p1'))[0] ?? [];
check('posts prêts : chaque produit dit ses promotions du réseau (celles de la boutique, en cours ou à venir, une seule des identiques, aucune sans offre), sans la mention ni les boutiques',
    array_column($ppP1['promotions'] ?? [], 'id') === [901, 903] && ($ppP1['promotions'][0]['court'] ?? '') === '2+1' && ($ppP1['promotions'][0]['au'] ?? '') === $jT(12)
    && !str_contains(json_encode($pv['sources'] ?? []), '"mention"') && !str_contains(json_encode($pv['sources'] ?? []), '"shops"')
    && in_array('Promotions du réseau', array_column($pv['lus'] ?? [], 'nom'), true), json_encode([$ppP1['promotions'] ?? null, $pv['lus'] ?? null], JSON_UNESCAPED_UNICODE));
$apx = static function (array $p) use ($fr, $pvJour): array {
    [$c, $r] = $fr('POST', '/integration/franchise/apercus', ['shop' => '4', 'proposition' => $p + ['produit' => 'p1', 'fond' => 'creme', 'jour' => $pvJour]]);
    return [$c, $r['proposition'] ?? $r];
};
[$code, $a0] = $apx(['modele' => 'fp-produit', 'mise' => 'prix', 'sansPrix' => true]);
check('aperçu sans prix : le texte sans le prix, « Le prix » devient la Vitrine (rien à écrire en grand), redessiné', $code === 200 && $a0['sansPrix'] === true
    && $a0['mise'] === 'vitrine' && !str_contains((string) $a0['texte'], '€') && str_starts_with((string) $a0['texte'], 'Krokante brioche bij L’Atelier By Halle')
    && preg_match('#^data:image/jpeg;base64,#', (string) $a0['image']) === 1, json_encode([$code, array_diff_key($a0, ['image' => 1])], JSON_UNESCAPED_UNICODE));
[$code, $a1] = $apx(['modele' => 'fp-produit', 'promotion' => 901]);
check('aperçu avec la promotion du réseau sur un modèle sans remise : le modèle reste, le libellé et la mention au texte, la promotion dite, la clé la porte',
    $code === 200 && $a1['modele'] === 'fp-produit' && ($a1['promotion']['id'] ?? 0) === 901 && ($a1['promotion']['court'] ?? '') === '2+1'
    && str_contains((string) $a1['texte'], '2 brioches achetées, la 3e offerte.') && str_contains((string) $a1['texte'], 'Aanbod geldig van ') && str_contains((string) $a1['texte'], '4,20 €')
    && str_ends_with((string) $a1['cle'], '|p901') && $a1['erreurs'] === [] && preg_match('#^data:image/jpeg;base64,#', (string) $a1['image']) === 1,
    json_encode([$code, array_diff_key($a1, ['image' => 1])], JSON_UNESCAPED_UNICODE));
[$code, $a2] = $apx(['modele' => 'fp-remise', 'remise' => 20, 'promotion' => 901, 'sansPrix' => true]);
check('promotion choisie sur « Promotion en % » : le post passe au modèle des promotions (Offre spéciale, {offre} = 2+1, les dates de la promotion), sans remise',
    $code === 200 && $a2['modele'] === 'fp-offre' && $a2['offre'] === '2+1' && $a2['remise'] === null && $a2['du'] === $jT(0) && $a2['au'] === $jT(12)
    && str_starts_with((string) $a2['texte'], '2+1 op Krokante brioche bij L’Atelier By Halle, tot ' . date('d/m', strtotime($jT(12))) . '!')
    && str_contains((string) $a2['texte'], "\nAanbod geldig in alle winkels.") && $a2['erreurs'] === [], json_encode([$code, array_diff_key($a2, ['image' => 1])], JSON_UNESCAPED_UNICODE));
[, $a3] = $apx(['modele' => 'fp-produit', 'promotion' => 903]);
[, $a4] = $apx(['modele' => 'fp-produit', 'promotion' => 902]);
check('une promotion qui ne commence qu’après le post, ou d’une autre boutique : dite, pas de visuel', str_contains(implode(' ', $a3['erreurs'] ?? []), 'ne commence que le')
    && $a3['image'] === null && str_contains(implode(' ', $a4['erreurs'] ?? []), 'ne vaut plus') && $a4['image'] === null, json_encode([$a3['erreurs'] ?? $a3, $a4['erreurs'] ?? $a4], JSON_UNESCAPED_UNICODE));
$vaDp = socVaDonnees($vaHalle, $vaTpls['fp-produit'], ['name' => 'Brioche', 'price' => '4,20'], ['promotion' => ['court' => '2+1', 'du' => '2026-12-14', 'au' => '2026-12-20']], 'fr');
$vaDp0 = socVaDonnees($vaHalle, $vaTpls['fp-produit'], ['name' => 'Brioche', 'price' => ''], ['promotion' => ['court' => '2+1']], 'fr');
check('le visuel d’une promotion du réseau : sa forme courte en pastille et en grand, le prix de la pièce dessous, ses dates au bandeau ; sans prix, la pastille seule',
    $vaDp['pastille'] === '2+1' && $vaDp['grand'] === '2+1' && str_contains($vaDp['sous'], '4,20') && str_contains($vaDp['bandeau'], '14')
    && $vaDp0['pastille'] === '2+1' && $vaDp0['sous'] === '', json_encode([$vaDp, $vaDp0], JSON_UNESCAPED_UNICODE));
[$code, $pp3] = $fr('POST', '/integration/franchise/prets', ['shop' => '4', 'produits' => ['p1'], 'variations' => 1, 'mises' => ['prix'], 'sansPrix' => true, 'promos' => true]);
$pr3 = $pp3['prets'] ?? [];
check('posts prêts sans prix et « un post avec la promotion » : la variation sans prix (« Le prix » retiré), plus un post à la promotion en cours (pas celle à venir)',
    $code === 200 && count($pr3) === 2 && !in_array('prix', array_column($pr3, 'mise'), true) && array_unique(array_column($pr3, 'sansPrix')) === [true]
    && ($pr3[0]['promotion'] ?? null) === null && ($pr3[1]['promotion']['id'] ?? 0) === 901 && $pr3[1]['modele'] === 'fp-offre' && $pr3[1]['jour'] === null
    && ($pp3['promotionsLues'] ?? null) === true && !str_contains((string) $pr3[0]['texte'], '€'),
    json_encode([$code, array_map(static fn ($x) => array_diff_key($x, ['image' => 1]), $pr3), $pp3['error'] ?? null], JSON_UNESCAPED_UNICODE));
[$code, $pp4] = $fr('POST', '/integration/franchise/prets', ['shop' => '4', 'produits' => ['p1'], 'variations' => 2, 'promos' => true]);
$pr4 = $pp4['prets'] ?? [];
$fm = static fn (array $x) => $x['fond'] . '|' . $x['mise'];
$var4 = array_values(array_filter($pr4, static fn ($x) => ($x['promotion'] ?? null) === null)); $pro4 = array_values(array_filter($pr4, static fn ($x) => ($x['promotion'] ?? null) !== null));
check('le post en promotion prend un fond et une mise que les variations du produit n’ont pas : choisir la promotion sur l’une d’elles ne retombe pas sur lui',
    $code === 200 && count($var4) === 2 && count($pro4) === 1 && !in_array($fm($pro4[0]), array_map($fm, $var4), true),
    json_encode([$code, array_map(static fn ($x) => $x['cle'] ?? null, $pr4)], JSON_UNESCAPED_UNICODE));
// Les posts du mois (12/12/2026, maquette consultant_BO panel/docs/maquettes/cm-promos-creneaux-mois, Sam : « Coder la
// maquette, rajouter nombre de posts sur le mois et la structure (max 12 posts) ») : src/agentmois.php.
echo "  les posts du mois : événement, rendez-vous, promotions à leurs jours, produits, 12 au plus\n";
$mDeb = sfAbMoisDebut();
$mEvJour = date('Y-m-d', strtotime($mDeb . ' +5 days'));
$mRdv = (int) date('N', strtotime($mDeb . ' +3 days'));
$mBrief = ['produits' => ['p1', 'p999'], 'promos' => [901], 'rdv' => ['jour' => $mRdv, 'promo' => 901],
    'evenement' => ['quoi' => 'Dégustation de bûches', 'jour' => $mEvJour, 'de' => '10:00', 'a' => '16:00', 'phrase' => 'Venez goûter https://exemple.be nos bûches #noel @atelier'], 'total' => 40];
[$code, $mo] = $fr('POST', '/integration/franchise/mois', ['shop' => '4', 'brief' => $mBrief, 'apercu' => false]);
$mp = $mo['propositions'] ?? [];
$mJours = array_column($mp, 'jour');
$mEv = array_values(array_filter($mp, static fn ($x) => $x['genre'] === 'evenement'))[0] ?? [];
$mParSem = array_count_values(array_map('sfLundi', $mJours));
$mPlaces = array_column($mo['semaines'] ?? [], 'places', 'lundi');
check('le mois : de lundi prochain, quatre semaines ; 12 posts au plus (40 demandés → 12) ; un post par jour, dans le quota de chaque semaine',
    $code === 200 && ($mo['debut'] ?? '') === $mDeb && ($mo['fin'] ?? '') === date('Y-m-d', strtotime($mDeb . ' +27 days')) && count($mo['calendrier'] ?? []) === 28
    && ($mo['demande'] ?? 0) === 12 && ($mo['max'] ?? 0) === 12 && count($mp) <= 12 && count($mp) >= 1 && count(array_unique($mJours)) === count($mJours)
    && min($mJours) >= $mDeb && max($mJours) <= $mo['fin'] && array_filter($mParSem, static fn ($n, $l) => $n > ($mPlaces[$l] ?? 0), ARRAY_FILTER_USE_BOTH) === []
    && ($mo['structure']['total'] ?? -1) === count($mp), json_encode([$code, $mo['error'] ?? null, $mJours, $mo['semaines'] ?? null, $mo['notes'] ?? null], JSON_UNESCAPED_UNICODE));
check('le mois : l’événement au modèle du community manager, sa phrase composée au serveur (le jour et les heures en néerlandais pour Halle, ni lien, ni # ni @)',
    ($mEv['modele'] ?? '') === 'fp-evenement-cm' && ($mEv['jour'] ?? '') <= $mEvJour && ($mEv['evenement']['quoi'] ?? '') === 'Dégustation de bûches'
    && str_contains((string) ($mEv['texte'] ?? ''), 'Dégustation de bûches, ' . socVaJour($mEvJour, 'nl') . ', van 10 tot 16 u.')
    && !preg_match('/https?:|#noel|@atelier/', (string) ($mEv['texte'] ?? '')) && ($mEv['erreurs'] ?? ['x']) === [] && ($mo['structure']['evenement'] ?? 0) === 1,
    json_encode($mEv, JSON_UNESCAPED_UNICODE));
$mPro = array_values(array_filter($mp, static fn ($x) => in_array($x['genre'], ['promotion', 'rdv'], true) && ($x['promotion']['id'] ?? 0) === 901));
check('le mois : la promotion choisie (901) seulement aux jours où elle vaut ; le rendez-vous de la semaine à son jour ; le produit sans photo ou inconnu est dit',
    $mPro !== [] && array_filter($mPro, static fn ($x) => $x['jour'] > $jT(12)) === []
    && array_filter($mp, static fn ($x) => $x['genre'] === 'rdv' && (int) date('N', strtotime($x['jour'])) !== $mRdv) === []
    && str_contains(implode(' ', $mo['notes'] ?? []), '« p999 »'), json_encode([array_map(static fn ($x) => [$x['jour'], $x['genre'], $x['libelle']], $mp), $mo['notes'] ?? null], JSON_UNESCAPED_UNICODE));
check('le mois : sans aperçu, rien n’est dessiné ; la structure compte chaque genre', array_filter($mp, static fn ($x) => $x['image'] !== null) === []
    && array_sum(array_intersect_key($mo['structure'] ?? [], array_flip(['evenement', 'rdv', 'promotion', 'produit']))) === count($mp));
[$code, $mo2] = $fr('POST', '/integration/franchise/mois', ['shop' => '4', 'brief' => ['evenement' => $mBrief['evenement'], 'total' => 1]]);
$mE2 = $mo2['propositions'][0] ?? [];
check('le mois : l’événement dessiné (la façade), puis programmé par le clic : validé par le réseau, son texte tel que relu',
    $code === 200 && count($mo2['propositions'] ?? []) === 1 && preg_match('#^data:image/jpeg;base64,#', (string) ($mE2['image'] ?? '')) === 1,
    json_encode([$code, $mo2['error'] ?? null, array_diff_key($mE2, ['image' => 1])], JSON_UNESCAPED_UNICODE));
[$code, $mPg] = $fr('POST', '/integration/franchise/posts', ['shop' => '4', 'propositions' => [array_intersect_key($mE2, array_flip(['jour', 'heure', 'modele', 'evenement', 'fond', 'mise']))]]);
$mPost = socItem('posts', (string) ($mPg['resultats'][0]['id'] ?? '-')) ?? [];
check('le mois : l’événement programmé (« Chez L’Atelier By Halle : Dégustation de bûches, … ») ; « Créer un post » ne le propose pas',
    $code === 200 && ($mPg['resultats'][0]['ok'] ?? false) === true && str_contains(json_encode($mPost, JSON_UNESCAPED_UNICODE), 'Dégustation de bûches')
    && !in_array('fp-evenement-cm', array_column(socTroopModeles(), 'id'), true), json_encode([$code, $mPg], JSON_UNESCAPED_UNICODE));
[$c1] = $fr('POST', '/integration/franchise/mois', ['shop' => '999', 'brief' => []]);
[$c2] = $fr('GET', '/integration/franchise/mois', [], ['shop' => '4']);
[$c3, $mo3] = $fr('POST', '/integration/franchise/mois', ['shop' => '4', 'brief' => ['total' => 3], 'apercu' => false]);
check('le mois : boutique inconnue 404, GET 405 ; sans produit ni promotion, rien de proposé et c’est dit', $c1 === 404 && $c2 === 405 && $c3 === 200 && ($mo3['propositions'] ?? null) === []
    && str_contains(implode(' ', $mo3['notes'] ?? []), 'Choisissez des produits'), json_encode([$c1, $c2, $c3, $mo3['notes'] ?? null], JSON_UNESCAPED_UNICODE));
// Un post par promotion et par bundle (12/12/2026, maquette consultant_BO panel/docs/maquettes/posts-chaque-promo, Sam :
// « si le produit a une ou des promotions ou des bundles, propose une visualisation de chaque ») : quatre au plus par
// produit, la plus proche d'abord, chacune son fond et sa mise en page.
$cacheCp = promosFixeLu();
$cp = $cacheCp; $cp['items'] = array_merge($cp['items'], [
    ['id' => 907, 'type' => 'BUNDLE', 'nom' => 'Brioche + 2 cafés', 'libelle' => 'Une brioche et deux cafés pour 9 €', 'court' => '9,00 €', 'du' => $jT(5), 'au' => $jT(12), 'tous' => true, 'shops' => [], 'produits' => [1], 'categories' => []],
    ['id' => 908, 'type' => 'SCHEDULED_DISCOUNT', 'nom' => 'Brioche le week-end', 'libelle' => '−15 % le week-end', 'court' => '−15 %', 'du' => $jT(2), 'au' => $jT(12), 'tous' => true, 'shops' => [], 'produits' => [1], 'categories' => []],
    ['id' => 909, 'type' => 'BUY_X_GET_Y', 'nom' => 'Brioches 5+1', 'libelle' => '5 brioches achetées, la 6e offerte', 'court' => '5+1', 'du' => $jT(8), 'au' => $jT(12), 'tous' => true, 'shops' => [], 'produits' => [1], 'categories' => []],
    ['id' => 910, 'type' => 'QUANTITY', 'nom' => 'Brioches 3 pour 2', 'libelle' => '3 brioches pour le prix de 2', 'court' => '3 pour 2', 'du' => $jT(10), 'au' => $jT(12), 'tous' => true, 'shops' => [], 'produits' => [1], 'categories' => []]]);
promosFixe($cp);
[$code, $pp5] = $fr('POST', '/integration/franchise/prets', ['shop' => '4', 'produits' => ['p1'], 'variations' => 1, 'promos' => true]);
$pr5 = $pp5['prets'] ?? [];
$pro5 = array_values(array_filter($pr5, static fn ($x) => ($x['promotion'] ?? null) !== null));
check('un post par promotion et par bundle du produit : quatre au plus, la plus proche d’abord (2+1, −15 %, le bundle, 5+1 ; « 3 pour 2 » reste dans « Promo ▾ »), chacun son fond et sa mise en page, la clé dit sa promotion, l’aperçu au premier jour où elle vaut',
    $code === 200 && array_map(static fn ($x) => (int) $x['promotion']['id'], $pro5) === [901, 908, 907, 909]
    && count(array_unique(array_map($fm, $pro5))) === 4 && !array_intersect(array_map($fm, $pro5), array_map($fm, array_filter($pr5, static fn ($x) => ($x['promotion'] ?? null) === null)))
    && str_ends_with((string) $pro5[2]['cle'], '|p907') && ($pro5[1]['jourApercu'] ?? '') === $jT(2) && ($pro5[3]['jourApercu'] ?? '') === $jT(8),
    json_encode([$code, array_map(static fn ($x) => [$x['cle'] ?? null, $x['jourApercu'] ?? null], $pr5), $pp5['error'] ?? null], JSON_UNESCAPED_UNICODE));
$excl5 = (string) $pro5[1]['cle'];
[$code, $pp6] = $fr('POST', '/integration/franchise/prets', ['shop' => '4', 'produits' => ['p1'], 'variations' => 1, 'promos' => true, 'exclure' => [$excl5]]);
$pro6 = array_values(array_filter($pp6['prets'] ?? [], static fn ($x) => ($x['promotion'] ?? null) !== null));
check('un post de promotion retiré n’est pas remplacé par la suivante, et les autres gardent leur fond et leur mise en page',
    $code === 200 && array_map(static fn ($x) => (int) $x['promotion']['id'], $pro6) === [901, 907, 909]
    && array_map(static fn ($x) => $x['cle'], $pro6) === array_values(array_filter(array_map(static fn ($x) => $x['cle'], $pro5), static fn ($c) => $c !== $excl5)),
    json_encode(array_map(static fn ($x) => $x['cle'] ?? null, $pp6['prets'] ?? [])));
promosFixe($cacheCp);
$nPosts = count(socItems('posts'));
[$code, $pkp] = $fr('POST', '/integration/franchise/posts', ['shop' => '4', 'propositions' => [['jour' => $jT(5), 'heure' => '15:30', 'ig' => false, 'modele' => 'fp-produit', 'produit' => 'p1',
    'fond' => 'abricot', 'mise' => 'etiquette', 'sansPrix' => true, 'promotion' => 901]]]);
$pkpP = socItem('posts', (string) ($pkp['resultats'][0]['id'] ?? '-'));
check('programmer sans prix avec la promotion du réseau : relue encore par la route des franchisés (gardée pour la publication), le texte sans prix avec son libellé',
    $code === 200 && $pkp['programmes'] === 1 && ($pkpP['offre']['id'] ?? 0) === 901 && ($pkpP['offre']['genre'] ?? '') === 'promotion' && !empty($pkpP['fields']['sansPrix'])
    && $pkpP['text'] === '' && str_contains((string) $pkpP['textNl'], '2 brioches achetées') && !str_contains((string) $pkpP['textNl'], '4,20') && count(socItems('posts')) === $nPosts + 1
    && socMessage($pkpP, socShop('4')) !== '' && !str_contains(socMessage($pkpP, socShop('4')), ' chez '),
    json_encode([$code, $pkp, $pkpP['text'] ?? null, $pkpP['textNl'] ?? null], JSON_UNESCAPED_UNICODE));
[$code, $pkp2] = $fr('POST', '/integration/franchise/posts', ['shop' => '4', 'propositions' => [['jour' => $jT(6), 'heure' => '12:00', 'modele' => 'fp-produit', 'produit' => 'p1', 'promotion' => 902]]]);
check('programmer avec une promotion d’une autre boutique : refusé pour lui seul, rien de créé', $code === 200 && $pkp2['programmes'] === 0
    && str_contains((string) $pkp2['resultats'][0]['erreur'], 'ne vaut plus') && count(socItems('posts')) === $nPosts + 1, json_encode($pkp2, JSON_UNESCAPED_UNICODE));
if ($pkpP) { socItemDelete('posts', (string) $pkpP['id']); socUnqueue((string) $pkpP['id']); }
// La phrase d'une sélection (12/12/2026, maquette consultant_BO panel/docs/maquettes/posts-phrase-produits) : une phrase du
// réseau (son accroche avec elle), sinon celle du franchisé, relue, qui fait passer le post « À valider ».
$phD = sfCmPhrase(null, 'nl', '2026-12-14'); $phR = sfCmPhrase('  warm en HUISGEMAAKT ', 'nl', '2026-12-14'); $phL = sfCmPhrase('Lekker warm deze winter', 'nl', '2026-12-14');
check('la phrase d’une sélection : la première du réseau d’office, une du réseau reconnue (casse, espaces) avec son accroche, celle du franchisé libre',
    $phD === ['Onze selectie', '', false, null] && $phR === ['Warm en huisgemaakt', 'Vandaag in de etalage', false, null] && $phL === ['Lekker warm deze winter', '', true, null]
    && sfCmPhrase('Chaud et fait maison', 'fr', '2026-12-14')[1] === 'Aujourd’hui en vitrine', json_encode([$phD, $phR, $phL], JSON_UNESCAPED_UNICODE));
check('la phrase du franchisé : ni prix, ni remise, ni date (chiffre, €, %), ni lien, ni @, 45 caractères au plus',
    sfCmPhrase('2 + 1 gratis', 'nl', '2026-12-14')[3] !== null && sfCmPhrase('Tout à 5 €', 'fr', '2026-12-14')[3] !== null && sfCmPhrase('-20 % sur tout', 'fr', '2026-12-14')[3] !== null
    && sfCmPhrase('Suivez @atelier', 'fr', '2026-12-14')[3] !== null && sfCmPhrase('voir www.x.be', 'fr', '2026-12-14')[3] !== null
    && sfCmPhrase(str_repeat('a', 46), 'fr', '2026-12-14')[3] !== null && sfCmPhrase(str_repeat('a', 45), 'fr', '2026-12-14')[3] === null);
check('les phrases de décembre ne valent qu’en décembre', in_array('buche', array_column(sfCmPhrases('fr', '2026-12-14'), 'id'), true)
    && !in_array('buche', array_column(sfCmPhrases('fr', '2027-01-10'), 'id'), true) && array_column(sfCmPhrases('nl', '2027-01-10'), 'texte')[0] === 'Onze selectie'
    && sfCmPhrases('fr', '2027-01-10')[1]['fr'] === '');
// Quatre produits avec une photo (le catalogue des essais n'a que p1 en photo) : trois copies de p1, le temps de ces essais.
$phBase = sfCatalogue('4')[0];
socSettingPut('tfb_cache_catalogue_4', ['v' => 5, 'le' => time(), 'items' => array_merge([$phBase], array_map(static fn ($k) => ['id' => 'p5' . $k, 'apiId' => 50 + $k, 'name' => 'Cookie ' . $k, 'nameNl' => 'Cookie ' . $k] + $phBase, [1, 2, 3]))], false);
$phIds = ['p51', 'p52', 'p53'];
[$code, $phPr] = $fr('GET', '/integration/franchise/produits', [], ['shop' => '4']);
check('les produits des posts prêts disent les phrases de la boutique (en néerlandais à Halle), leur longueur et les autres produits d’une sélection',
    $code === 200 && ($phPr['phrases'][0]['texte'] ?? '') === 'Onze selectie' && ($phPr['phrases'][1]['fr'] ?? '') === 'Chaud et fait maison' && ($phPr['phraseMax'] ?? 0) === 45 && ($phPr['autresMax'] ?? 0) === 3, json_encode([$code, $phPr['phrases'] ?? null], JSON_UNESCAPED_UNICODE));
$phProp = ['modele' => 'fp-produit', 'produit' => 'p1', 'fond' => 'creme', 'mise' => 'selection', 'autres' => array_slice($phIds, 0, 3), 'jour' => $jT(5), 'heure' => '11:00'];
[$code, $phA] = $fr('POST', '/integration/franchise/apercus', ['shop' => '4', 'proposition' => $phProp + ['phraseSelection' => 'Lekker warm deze winter']]);
$phN = $phA['proposition'] ?? [];
check('aperçu d’une sélection à phrase changée : la phrase relue ouvre le texte, « À valider » dit par phraseLibre, jusqu’à trois autres produits choisis',
    $code === 200 && ($phN['mise'] ?? '') === 'selection' && ($phN['phraseSelection'] ?? '') === 'Lekker warm deze winter' && ($phN['phraseLibre'] ?? null) === true
    && str_starts_with((string) ($phN['texte'] ?? ''), "Lekker warm deze winter\n") && count($phN['autres'] ?? []) === min(3, count($phIds)) && count($phIds) >= 1 && !empty($phN['image']),
    json_encode([$code, $phIds, array_diff_key($phN, ['image' => 1])], JSON_UNESCAPED_UNICODE));
// Le texte d'une sélection (16/12/2026, Sam : « Coder A avec les recos », maquette consultant_BO panel/docs/maquettes/posts-texte-selection) :
// tous ses produits, une ligne chacun, le prix au bout ; sans prix, les noms seuls ; le texte du réseau s'il en a un.
$phNomNl = ($phBase['nameNl'] ?? '') !== '' ? $phBase['nameNl'] : $phBase['name'];
$phLignes = implode("\n", array_map(static fn ($n) => '– ' . $n . ': ' . $phBase['price'] . ' €', [$phNomNl, 'Cookie 1', 'Cookie 2', 'Cookie 3']));
check('aperçu d’une sélection : la phrase, « Vandaag in de etalage bij L’Atelier By … : », une ligne par produit avec son prix, puis les horaires',
    preg_match('/^Lekker warm deze winter\nVandaag in de etalage bij L’Atelier By [^\n]+:\n' . preg_quote($phLignes, '/') . '\n(Open .+\.)?$/u', (string) ($phN['texte'] ?? '')) === 1,
    (string) ($phN['texte'] ?? ''));
[$code, $phS] = $fr('POST', '/integration/franchise/apercus', ['shop' => '4', 'proposition' => $phProp + ['sansPrix' => true]]);
$phSt = (string) ($phS['proposition']['texte'] ?? '');
check('aperçu d’une sélection sans prix : les quatre noms, aucun prix', $code === 200 && !str_contains($phSt, '€') && str_contains($phSt, "\n– Cookie 1\n– Cookie 2\n– Cookie 3")
    && str_contains($phSt, '– ' . $phNomNl . "\n"), $phSt);
[$code, $phV] = $fr('POST', '/integration/franchise/apercus', ['shop' => '4', 'proposition' => array_replace($phProp, ['mise' => 'vitrine'])]);
check('un post qui n’est pas une sélection garde le texte de son modèle (un produit)', $code === 200 && !str_contains((string) ($phV['proposition']['texte'] ?? ''), 'Cookie'),
    (string) ($phV['proposition']['texte'] ?? ''));
$phTpl = socItem('ftemplates', 'fp-produit');
socItemPut('ftemplates', array_replace($phTpl, ['textSelectionNl' => "Onze toppers in {ville}:\n{liste}"]));
[$code, $phR2] = $fr('POST', '/integration/franchise/apercus', ['shop' => '4', 'proposition' => $phProp]);
socItemPut('ftemplates', array_replace($phTpl, ['textSelectionNl' => '']));
[$code3, $phR3] = $fr('POST', '/integration/franchise/apercus', ['shop' => '4', 'proposition' => $phProp]);
socItemPut('ftemplates', $phTpl);
check('le réseau réécrit le texte d’une sélection au Marketing (textSelectionNl) ; vide, celui par défaut',
    $code === 200 && str_contains((string) ($phR2['proposition']['texte'] ?? ''), "Onze toppers in ") && str_contains((string) ($phR2['proposition']['texte'] ?? ''), "\n– Cookie 3: ")
    && $code3 === 200 && str_contains((string) ($phR3['proposition']['texte'] ?? ''), 'Vandaag in de etalage bij'),
    json_encode([$phR2['proposition']['texte'] ?? null, $phR3['proposition']['texte'] ?? null], JSON_UNESCAPED_UNICODE));
[$code, $phE] = $fr('POST', '/integration/franchise/apercus', ['shop' => '4', 'proposition' => $phProp + ['phraseSelection' => '3 + 1 gratis']]);
check('une phrase avec une remise tapée : dite sous le post, il ne part pas', $code === 200 && str_contains(implode(' ', $phE['proposition']['erreurs'] ?? []), 'TF Buddy'), json_encode([$code, $phE['proposition']['erreurs'] ?? null], JSON_UNESCAPED_UNICODE));
[$code, $ph2] = $fr('POST', '/integration/franchise/apercus', ['shop' => '4', 'proposition' => array_replace($phProp, ['autres' => ['p52']])]);
[$code0, $ph0] = $fr('POST', '/integration/franchise/apercus', ['shop' => '4', 'proposition' => array_replace($phProp, ['autres' => []])]);
check('une sélection de deux produits reste à deux (vu en ligne le 16/12/2026) ; sans autre produit choisi, le serveur en ajoute de la même gamme',
    $code === 200 && ($ph2['proposition']['autres'] ?? null) === ['p52'] && $code0 === 200 && count($ph0['proposition']['autres'] ?? []) === 2,
    json_encode([$code, $ph2['proposition']['autres'] ?? null, $code0, $ph0['proposition']['autres'] ?? null]));
$nPosts = count(socItems('posts'));
[$code, $phK] = $fr('POST', '/integration/franchise/posts', ['shop' => '4', 'propositions' => [$phProp + ['phraseSelection' => 'Lekker warm deze winter'],
    array_replace($phProp, ['jour' => $jT(6)]) + ['phraseSelection' => 'Warm en huisgemaakt']]]);
$phP1 = socItem('posts', (string) ($phK['resultats'][0]['id'] ?? '-')); $phP2 = socItem('posts', (string) ($phK['resultats'][1]['id'] ?? '-'));
check('programmer : la phrase changée fait passer le post « À valider », celle du réseau le laisse aux règles du modèle ; chacune ouvre le texte publié (néerlandais)',
    $code === 200 && $phK['programmes'] === 2 && ($phP1['status'] ?? '') === 'À valider' && ($phP2['status'] ?? '') === 'Programmé'
    && str_starts_with((string) ($phP1['textNl'] ?? ''), "Lekker warm deze winter\n") && str_starts_with((string) ($phP2['textNl'] ?? ''), "Warm en huisgemaakt\n") && count(socItems('posts')) === $nPosts + 2,
    json_encode([$code, $phK, $phP1['status'] ?? null, $phP2['status'] ?? null], JSON_UNESCAPED_UNICODE));
check('programmer une sélection : le texte publié cite ses quatre produits, le même que l’aperçu',
    str_contains((string) ($phP1['textNl'] ?? ''), "Vandaag in de etalage bij L’Atelier By {ville}:\n" . $phLignes . "\nOpen {horaires}.")
    && socFill((string) ($phP1['textNl'] ?? ''), socShop('4'), null, 'nl') === (string) ($phN['texte'] ?? ''),
    json_encode([$phP1['textNl'] ?? null, $phN['texte'] ?? null], JSON_UNESCAPED_UNICODE));
foreach ([$phP1, $phP2] as $x) { if ($x) { socItemDelete('posts', (string) $x['id']); socUnqueue((string) $x['id']); } }
$nPosts = count(socItems('posts'));
[$code, $phC] = $fr('POST', '/integration/franchise/posts', ['shop' => '4', 'propositions' => [['jour' => $jT(5), 'heure' => '11:00', 'modele' => 'fp-produit', 'produit' => 'p1', 'phraseSelection' => 'Lekker warm']]]);
$phPc = socItem('posts', (string) ($phC['resultats'][0]['id'] ?? '-'));
check('une phrase sur un post qui n’est pas une sélection : ignorée (ni texte, ni validation)', $code === 200 && $phC['programmes'] === 1
    && !str_contains((string) ($phPc['textNl'] ?? '') . ($phPc['text'] ?? ''), 'Lekker'), json_encode([$code, $phC], JSON_UNESCAPED_UNICODE));
if ($phPc) { socItemDelete('posts', (string) $phPc['id']); socUnqueue((string) $phPc['id']); }
$phFr = sfPostCreer('4', ['template' => 'fp-produit', 'product' => 'p1', 'date' => $jT(7), 'time' => '11:00', 'fb' => true, 'ig' => false, 'visual' => 'data:image/png;base64,iVBORw0KGgo=', 'phraseSelection' => 'Lekker warm', 'autres' => $phIds], []);
check('« Créer un post » ne prend ni phrase ni autres produits de sélection (seul l’Assistant IA les relit)', !str_contains((string) ($phFr['textNl'] ?? '') . ($phFr['text'] ?? ''), 'Lekker')
    && !str_contains((string) ($phFr['textNl'] ?? '') . ($phFr['text'] ?? ''), 'Cookie'));
if ($phFr) { socItemDelete('posts', (string) $phFr['id']); socUnqueue((string) $phFr['id']); }
socSettingPut('tfb_cache_catalogue_4', null, false);
[$code, $po] = $fr('GET', '/integration/franchise/pub-options', [], ['shop' => '4']);
check('les budgets d’un dark post : ceux de Troop, sans « Sans pub », sans le réel', $code === 200 && $po['ouvert'] === true && array_column($po['options'], 'n') === [2, 3]
    && array_column($po['options'], 'montant') === [15.0, 40.0] && !str_contains(json_encode($po), 'reel'), json_encode([$code, $po]));
$pvLot = static fn (array $x) => ['jour' => $pvJour, 'heure' => '18:00', 'modele' => 'fp-produit', 'produit' => 'p1', 'fond' => 'ruby'] + $x;
$nPub = (int) Db::row('SELECT COUNT(*) n FROM mar_sa_pub_post')['n'];
[$code, $pk0] = $fr('POST', '/integration/franchise/posts', ['shop' => '4', 'propositions' => [$pvLot(['type' => 'dark'])]]);
check('dark post sans budget : refusé pour lui seul (« choisissez son budget »), rien n’est engagé', $code === 200 && $pk0['programmes'] === 0
    && str_contains((string) $pk0['resultats'][0]['erreur'], 'budget') && (int) Db::row('SELECT COUNT(*) n FROM mar_sa_pub_post')['n'] === $nPub, json_encode($pk0));
$ppReste0 = $ppReste;
[$code, $pk] = $fr('POST', '/integration/franchise/posts', ['shop' => '4', 'propositions' => [$pvLot(['type' => 'dark', 'ig' => true, 'pub' => ['n' => 2, 'montant' => 15]])]]);
$pkId = (string) ($pk['resultats'][0]['id'] ?? '');
$pkP = socItem('posts', $pkId);
$pkL = Db::row('SELECT * FROM mar_sa_pub_post WHERE post_id = ?', [$pkId]);
check('dark post : programmé, une publicité seule (Facebook, jamais Instagram ni la file de publication), sa pub engagée chez Troop (15 € montrés)',
    $code === 200 && $pk['programmes'] === 1 && $pk['resultats'][0]['dark'] === true && $pk['resultats'][0]['pub'] == 15 && $pkP !== null && !empty($pkP['darkBoutique'])
    && $pkP['fb'] === true && empty($pkP['ig']) && $pkL !== null && $pkL['statut'] === 'engagee' && $ppReste == $ppReste0 - 3.0
    && (int) Db::row('SELECT COUNT(*) n FROM mar_sa_publication WHERE content_id = ?', [$pkId])['n'] === 0, json_encode([$code, $pk, $pkL]));
check('dark post : la boutique le voit marqué « dark » dans son calendrier', (sfPostVue($pkP, '4')['dark'] ?? null) === true);
[$code, $pk2] = $fr('POST', '/integration/franchise/posts', ['shop' => '4', 'propositions' => [$pvLot(['type' => 'dark', 'pub' => ['n' => 2, 'montant' => 15]])]]);
check('dark post rejoué : « déjà programmé », aucune pub de plus', $code === 200 && $pk2['resultats'][0]['deja'] === true && $pk2['resultats'][0]['dark'] === true
    && (int) Db::row('SELECT COUNT(*) n FROM mar_sa_pub_post WHERE post_id = ?', [$pkId])['n'] === 1, json_encode($pk2));
check('dark post pas encore à son heure : le suivi attend', socPubPostsSuivre() === ['lancees' => 0, 'rendues' => 0] && Db::row('SELECT statut FROM mar_sa_pub_post WHERE post_id = ?', [$pkId])['statut'] === 'engagee');
socItemPut('posts', array_merge(socItem('posts', $pkId), ['date' => date('Y-m-d', time() - 3600), 'time' => date('H:i', time() - 3600)]));
$ppMeta = [];
$suivi = socPubPostsSuivre();
$pkL = Db::row('SELECT * FROM mar_sa_pub_post WHERE post_id = ?', [$pkId]);
$pkAd = socItem('ads', (string) ($pkL['ad_id'] ?? '-'));
$pkCr = array_values(array_filter($ppMeta, static fn ($x) => $x[0] === 'POST' && str_ends_with($x[1], '/adcreatives')))[0][2] ?? [];
$pkSpec = is_string($pkCr['object_story_spec'] ?? null) ? (array) json_decode($pkCr['object_story_spec'], true) : (array) ($pkCr['object_story_spec'] ?? []);
check('dark post à son heure : sa pub part, une créa neuve (pas un post de la Page), le bouton vers le webshop ; le post devient « Dark post »',
    $suivi === ['lancees' => 1, 'rendues' => 0] && $pkL['statut'] === 'lancee' && str_starts_with((string) $pkL['ad_id'], 'adk') && ($pkAd['dark'] ?? null) === true
    && ($pkAd['origin'] ?? '') === 'dark_boutique' && !isset($pkCr['object_story_id']) && $pkSpec !== [] && (socItem('posts', $pkId)['status'] ?? '') === 'Dark post',
    json_encode([$suivi, $pkL, $pkCr, array_diff_key((array) $pkAd, ['spec' => 1])]));

// Les menus de TF Buddy (11/12/2026, maquette consultant_BO panel/docs/maquettes/posts-promos-tfb, Sam : « tu peux rajouter
// les menus si un des déclencheurs est dans le produit sélectionné ») : le sandwich (12) déclenche « Sandwich + boisson ».
echo "  les menus de TF Buddy sur les posts prêts\n";
$mnCat = socSetting('tfb_cache_catalogue_4');
socSettingPut('tfb_cache_catalogue_4', ['v' => 5, 'le' => time(), 'items' => [['id' => 'p12', 'apiId' => 12, 'webshop' => true, 'categoryId' => 23000, 'name' => 'Sandwich jambon',
    'nameNl' => 'Broodje ham', 'price' => '4,90', 'img' => 'img/illus/products/bread-1.png', 'photo' => null, 'gamme' => 'Traiteur'],
    ['id' => 'p11', 'apiId' => 11, 'webshop' => true, 'categoryId' => 32100, 'name' => 'Cookie chocolat', 'nameNl' => 'Chocoladekoek', 'price' => '2,80', 'img' => 'img/illus/products/cookies.png', 'photo' => null, 'gamme' => 'Biscuits']]], false);
$mn = sfAbMenus('4', 'p12');
check('menus : ceux que le produit déclenche, lus au webshop de la boutique (n°, nom, prix du menu entier, ce qu’il comprend) ; un produit sans menu : aucun',
    count($mn ?? []) === 1 && $mn[0]['id'] === 4 && $mn[0]['nom'] === 'Sandwich + boisson · Avec boisson' && $mn[0]['court'] === '6,40 €' && $mn[0]['detail'] === 'Boisson · Dessert'
    && sfAbMenus('4', 'p11') === [] && sfAbMenus('4', 'p999') === [], json_encode($mn, JSON_UNESCAPED_UNICODE));
[$mnE, $mnErr] = sfAbRelire('4', ['modele' => 'fp-remise', 'produit' => 'p12', 'remise' => 20, 'menu' => 4], $jT(4));
[, $mnErr2] = sfAbRelire('4', ['modele' => 'fp-produit', 'produit' => 'p12', 'menu' => 99], $jT(4));
check('menu choisi : relu par son n° (rien de l’écran), le post passe au modèle sans promotion, la remise tapée tombe ; un menu qui n’est pas ouvert pour ce produit : dit',
    $mnErr === null && $mnE['modele'] === 'fp-produit' && !isset($mnE['remise']) && ($mnE['_menu']['id'] ?? 0) === 4 && str_contains((string) $mnErr2, 'plus ouvert'), json_encode([$mnE, $mnErr, $mnErr2], JSON_UNESCAPED_UNICODE));
$mnN = sfCmNormaliser('4', [$mnE + ['mise' => 'promotion', 'fond' => 'ruby']], [$jT(4)], null, true)[0] ?? [];
$mnN0 = sfCmNormaliser('4', [['sans_prix' => true] + $mnE + ['mise' => 'promotion']], [$jT(4)], null, true)[0] ?? [];
check('post avec le menu : le menu dit (n°, nom, prix), « La promotion » permise, son libellé au texte avec le prix du menu ; sans prix, son nom seul',
    ($mnN['menu']['id'] ?? 0) === 4 && $mnN['mise'] === 'promotion' && $mnN['promotion'] === null && $mnN['erreurs'] === []
    && str_contains((string) $mnN['texte'], 'Sandwich + boisson · Avec boisson : 6,40 €') && str_contains((string) $mnN0['texte'], 'Sandwich + boisson · Avec boisson')
    && !str_contains((string) $mnN0['texte'], '€') && str_ends_with(sfAbCle($mnN), '|m4'), json_encode([$mnN['texte'] ?? $mnN, $mnN0['texte'] ?? $mnN0], JSON_UNESCAPED_UNICODE));
$mnD = socVaDonnees($vaHalle, $vaTpls['fp-produit'], ['name' => 'Sandwich jambon', 'price' => '4,90'], $mnN, 'fr');
$mnD0 = socVaDonnees($vaHalle, $vaTpls['fp-produit'], ['name' => 'Sandwich jambon', 'price' => '4,90'], ['sansPrix' => true] + $mnN, 'fr');
$mnSvg = socVaSvg($mnD + ['produit' => $vaPh['img'], 'produitDetoure' => true, 'produitTrait' => true], socVaLogo('ruby'), 'ruby', 'promotion');
check('le visuel du menu : son nom en accroche, son prix en pastille et en très grand, ce qu’il comprend dessous ; sans prix, son nom en très grand',
    $mnD['accroche'] === 'Sandwich + boisson · Avec boisson' && $mnD['pastille'] === '6,40 €' && $mnD['promoGrand'] === '6,40 €' && $mnD['sous'] === 'Boisson · Dessert'
    && $mnD0['pastille'] === '' && $mnD0['promoGrand'] !== '' && !str_contains($mnD0['promoGrand'], '€') && str_contains($mnSvg, '6,40 €'), json_encode([$mnD['accroche'], $mnD['pastille'], $mnD0['promoGrand']], JSON_UNESCAPED_UNICODE));
// Le cadeau d'une promotion, avec ou sans pastille (12/12/2026, panel/docs/maquettes/promo-cadeau-produit).
$cdN = ['promotion' => ['id' => 119, 'court' => '+1 baguette offerte', 'courtNl' => '+1 stokbrood gratis', 'cadeau' => ['nom' => 'Baguette', 'phrase' => '+1 baguette offerte pour 2 achetés',
    'phraseNl' => '+1 stokbrood gratis bij aankoop van 2', 'condition' => 'pour 2 achetés', 'conditionNl' => 'bij aankoop van 2']]];
$cdD = socVaDonnees($vaHalle, $vaTpls['fp-produit'], ['name' => 'Cannelloni', 'price' => '10,40'], $cdN, 'nl');
$cdD0 = socVaDonnees($vaHalle, $vaTpls['fp-produit'], ['name' => 'Cannelloni', 'price' => '10,40'], ['sansPastille' => true] + $cdN, 'nl');
$cdSvg = socVaSvg($cdD + ['produit' => $vaPh['img'], 'produitDetoure' => true, 'produitTrait' => true, 'cadeau' => ['img' => $vaPh['img'], 'detoure' => true, 'trait' => true]], socVaLogo('creme'), 'creme', 'vitrine');
check('promotion qui offre un autre produit : la pastille nomme le cadeau, la condition sous le titre ; sans pastille, le cadeau sous le titre ; la photo du cadeau à côté, inclinée',
    $cdD['pastille'] === '+1 stokbrood gratis' && str_starts_with($cdD['sous'], 'Bij aankoop van 2') && $cdD0['pastille'] === '' && $cdD0['sous'] === '+1 stokbrood gratis bij aankoop van 2'
    && str_contains($cdSvg, 'rotate(-16') && !str_contains(socVaSvg($cdD + ['produit' => $vaPh['img'], 'produitDetoure' => true], socVaLogo('creme'), 'creme', 'vitrine'), 'rotate(-16'), json_encode([$cdD['pastille'], $cdD['sous'], $cdD0['sous']], JSON_UNESCAPED_UNICODE));
// L'étiquette : un nom long s'arrête avant le prix en grand (11/12/2026).
$mnEt = socVaSvg(socVaDonnees($vaHalle, $vaTpls['fp-produit'], ['name' => 'Galette frangipane pur beurre des rois', 'price' => '24,50'], [], 'fr') + ['produit' => $vaPh['img'], 'produitDetoure' => true, 'produitTrait' => true], socVaLogo('creme'), 'creme', 'etiquette');
check('L’étiquette : le nom passe sur plusieurs lignes à gauche du prix, sans le recouvrir', str_contains($mnEt, '24,50 €') && substr_count($mnEt, 'GALETTE') === 1
    && (int) max(240, min(560, 950 - socVaLargeur('display', socVaTaille('display', '24,50 €', 132, 70, 330) ?? 70.0, '24,50 €') - 48 - 130)) < 520, substr_count($mnEt, 'GALETTE') . '');
$nPosts = count(socItems('posts'));
[$code, $mnP] = $fr('POST', '/integration/franchise/posts', ['shop' => '4', 'propositions' => [['jour' => $jT(7), 'heure' => '12:00', 'ig' => false, 'modele' => 'fp-produit', 'produit' => 'p12', 'menu' => 4, 'fond' => 'ruby', 'mise' => 'promotion']]]);
$mnPost = socItem('posts', (string) ($mnP['resultats'][0]['id'] ?? '-'));
check('programmer avec le menu : relu encore par la route des franchisés, gardé comme une formule de TF Buddy, son libellé au texte publié',
    $code === 200 && ($mnP['programmes'] ?? 0) === 1 && ($mnPost['offre']['genre'] ?? '') === 'formule' && ($mnPost['offre']['nom'] ?? '') === 'Avec boisson'
    && str_contains((string) ($mnPost['text'] ?: $mnPost['textNl']), 'Sandwich + boisson · Avec boisson : 6,40 €') && count(socItems('posts')) === $nPosts + 1, json_encode([$code, $mnP, $mnPost['text'] ?? null, $mnPost['textNl'] ?? null], JSON_UNESCAPED_UNICODE));
if ($mnPost) { socItemDelete('posts', (string) $mnPost['id']); socUnqueue((string) $mnPost['id']); }
socSettingPut('tfb_cache_catalogue_4', $mnCat, false);

// Le brief des posts (10/12/2026, maquette panel/docs/maquettes/assistant-cm-brief, « Code avec les recos », puis « Six
// modèles en 4:5 ») : le but, les produits de la gamme en cours, sans prix, la promotion, les modèles de dessin.
echo "  le brief des posts : but, produits, sans prix, promotion, modèles de dessin\n";
check('sans prix : « {prix} € » et ce qui l’introduit quittent le texte du modèle, le reste ne change pas',
    sfSansPrix('{produit} : {prix} € chez L’Atelier By {ville}. Ouvert {horaires}.') === '{produit} chez L’Atelier By {ville}. Ouvert {horaires}.'
    && sfSansPrix('{produit}: {prix} € bij L’Atelier By {ville}. Open {horaires}.') === '{produit} bij L’Atelier By {ville}. Open {horaires}.'
    && sfSansPrix('Ce matin à {ville} : {produit_du_jour}, {prix} €. Ouvert {horaires}.') === 'Ce matin à {ville} : {produit_du_jour}. Ouvert {horaires}.'
    && sfSansPrix('Notre {produit}, à {prix} € la pièce !') === 'Notre {produit} la pièce !'
    && sfSansPrix('-{remise} % sur {produit} chez L’Atelier By {ville}.') === '-{remise} % sur {produit} chez L’Atelier By {ville}.',
    json_encode([sfSansPrix('{produit} : {prix} € chez L’Atelier By {ville}. Ouvert {horaires}.'), sfSansPrix('Ce matin à {ville} : {produit_du_jour}, {prix} €. Ouvert {horaires}.'),
        sfSansPrix('Notre {produit}, à {prix} € la pièce !')], JSON_UNESCAPED_UNICODE));
[$code, $bc] = $fr('GET', '/integration/franchise/calendrier', [], ['shop' => '4']);
check('le calendrier dit les mises en page du brief (toutes sauf « La gamme », fond par défaut), les six buts (ouverts s’il y a un modèle de post pour eux) et les modèles de brief qui peuvent aboutir',
    $code === 200 && array_column($bc['styles'] ?? [], 'id') === ['vitrine', 'plein', 'prix', 'deux-tons', 'etiquette', 'selection', 'promotion', 'mot', 'rdv'] && array_column($bc['styles'], 'fond', 'id')['promotion'] === 'ruby' && array_column($bc['styles'], 'fond', 'id')['etiquette'] === 'creme'
    && array_column($bc['buts'] ?? [], 'id') === ['venir', 'vendre', 'promo', 'gamme', 'evenement', 'calme']
    && array_column($bc['buts'], 'ouvert') === array_map('sfCmButOuvert', array_column($bc['buts'], 'id'))
    && array_column($bc['briefs'] ?? [], 'id') === array_column(array_filter(sfCmBriefsReseau(), static fn ($x) => sfCmModelesBrief($x['brief']) !== []), 'id')
    && $bc['briefs'][0]['nom'] === 'Le week-end en magasin' && $bc['briefs'][0]['brief']['prix'] === false && $bc['briefs'][1]['nom'] === 'Les promos du réseau'
    && $bc['briefs'][1]['brief']['promo'] === 'reseau' && $bc['briefs'][1]['brief']['remise'] === null,
    json_encode([$code, $bc['buts'] ?? null, $bc['briefs'] ?? null], JSON_UNESCAPED_UNICODE));
socSettingPut('cm_briefs', [['id' => 'samedi', 'nom' => 'Pains du samedi', 'brief' => ['but' => 'venir', 'prix' => false, 'semaines' => 9, 'rythme' => 1, 'styles' => ['plein', 'inconnu']]],
    ['nom' => 'Sans but', 'brief' => ['but' => 'rien']]], false);
[, $bc2] = $fr('GET', '/integration/franchise/calendrier', [], ['shop' => '4']);
socSettingPut('cm_briefs', null, false);
check('les modèles de brief réglés par le réseau (`cm_briefs`), relus : bornés, un but inconnu écarté', count($bc2['briefs'] ?? []) === 1 && $bc2['briefs'][0]['nom'] === 'Pains du samedi'
    && $bc2['briefs'][0]['brief']['semaines'] === 3 && $bc2['briefs'][0]['brief']['styles'] === ['plein'], json_encode($bc2['briefs'] ?? null, JSON_UNESCAPED_UNICODE));
$bOuv = []; foreach (($bc['calendrier']['jours'] ?? []) as $j) { $l = sfLundi($j['jour']); if ($j['ouvert'] && !isset($bOuv[$l]) && ($bc['calendrier']['places'][$l] ?? 0) >= 1) { $bOuv[$l] = $j['jour']; } }
$bJours = array_slice(array_values($bOuv), 0, 2);
$bIds = array_values(array_slice(array_column($pvGamme['produits'] ?? [], 'id'), 0, 2));
$bAppels = [];
$troopAvantBrief = TroopCm::$transport;
TroopCm::$transport = static function (array $c) use (&$bAppels, $bJours, $troopAvantBrief): array {
    if (($c['op'] ?? '') !== 'proposer') { return $troopAvantBrief($c); }
    $bAppels[] = $c;
    // Troop prend deux fois le même produit et un modèle à remise : le serveur ramène tout au brief.
    return [200, ['phrase' => 'Voici vos posts.', 'propositions' => array_map(static fn ($j) => ['jour' => $j, 'heure' => '17:00', 'modele' => 'fp-remise', 'produit' => 'p1', 'remise' => 20], $bJours)]];
};
$bBrief = ['but' => 'venir', 'produits' => $bIds, 'prix' => false, 'promo' => 'non', 'styles' => []];
[$code, $bp] = $fr('POST', '/integration/franchise/propositions', ['shop' => '4', 'genre' => 'proposer', 'jours' => $bJours, 'brief' => $bBrief]);
$bPr = $bp['propositions'] ?? [];
$bCtx = $bAppels[0]['contexte'] ?? [];
check('brief : Troop le reçoit (but, sans prix, un produit par post) et ne voit que les modèles et les produits du brief',
    $code === 200 && ($bAppels[0]['demande']['brief']['but'] ?? '') === 'venir' && ($bAppels[0]['demande']['brief']['prix'] ?? null) === false
    && str_contains((string) ($bAppels[0]['demande']['idee'] ?? ''), 'sans prix') && array_column($bCtx['modeles'] ?? [], 'id') === ['fp-produit']
    && array_column($bCtx['catalogue'] ?? [], 'id') !== [] && !array_diff(array_column($bCtx['catalogue'] ?? [], 'id'), $bIds),
    json_encode([$code, $bp['error'] ?? null, $bAppels[0]['demande'] ?? null, array_column($bCtx['modeles'] ?? [], 'id'), array_column($bCtx['catalogue'] ?? [], 'id'), $bIds], JSON_UNESCAPED_UNICODE));
check('brief : chaque proposition relue — le modèle du brief (pas de remise), un produit du brief par post, sans prix (ni « € » dans le texte), « En vitrine » puis « Le rendez-vous »',
    count($bPr) === count($bJours) && count($bJours) === 2 && array_column($bPr, 'modele') === ['fp-produit', 'fp-produit'] && array_column($bPr, 'remise') === [null, null]
    && array_column($bPr, 'sansPrix') === [true, true] && !str_contains($bPr[0]['texte'] . $bPr[1]['texte'], '€') && str_contains($bPr[0]['texte'], 'bij L’Atelier By')
    && array_column($bPr, 'mise') === ['vitrine', 'rdv'] && array_column($bPr, 'fond') === ['creme', 'noir'] && in_array($bPr[0]['produit'], $bIds, true)
    && (count($bIds) < 2 || $bPr[0]['produit'] !== $bPr[1]['produit']) && preg_match('#^data:image/jpeg;base64,#', (string) $bPr[0]['image']) === 1 && $bPr[0]['erreurs'] === [],
    json_encode(array_map(static fn ($p) => array_diff_key($p, ['image' => 1]), $bPr), JSON_UNESCAPED_UNICODE));
[$c1, $x1] = $fr('POST', '/integration/franchise/propositions', ['shop' => '4', 'genre' => 'proposer', 'jours' => $bJours, 'brief' => ['but' => 'venir', 'produits' => ['p999']]]);
[$c2] = $fr('POST', '/integration/franchise/propositions', ['shop' => '4', 'genre' => 'proposer', 'jours' => $bJours, 'brief' => ['but' => 'inventer']]);
[$c3] = $fr('POST', '/integration/franchise/propositions', ['shop' => '4', 'genre' => 'proposer', 'jours' => $bJours, 'brief' => ['but' => 'venir', 'promo' => 'gratuit']]);
check('brief : un produit hors de la gamme en cours et des campagnes, un but ou une promotion inconnus : 422, Troop n’est pas appelé', $c1 === 422 && str_contains((string) $x1['error'], 'gamme en cours')
    && $c2 === 422 && $c3 === 422 && count($bAppels) === 1, json_encode([$c1, $x1, $c2, $c3, count($bAppels)]));
[$code, $bq] = $fr('POST', '/integration/franchise/propositions', ['shop' => '4', 'genre' => 'proposer', 'jours' => $bJours,
    'brief' => ['but' => 'promo', 'produits' => $bIds, 'prix' => true, 'promo' => 'remise', 'remise' => 15]]);
$bQr = $bq['propositions'] ?? [];
check('brief d’un onglet d’avant (« une remise de 15 % ») : plus de remise inventée — le modèle sans promotion, la promotion de TF Buddy qui vaut ce jour-là (2+1) ou rien, le prix gardé (11/12/2026)',
    $code === 200 && array_column($bQr, 'modele') === ['fp-produit', 'fp-produit'] && array_column($bQr, 'remise') === [null, null] && array_column($bQr, 'offre') === [null, null]
    && !array_filter($bQr, static fn ($p) => !in_array($p['promotion']['id'] ?? null, $p['produit'] === 'p1' && $p['jour'] <= $jT(12) ? [901] : [null], true))
    && array_column($bQr, 'sansPrix') === [false, false], json_encode(array_map(static fn ($p) => array_diff_key($p, ['image' => 1]), $bQr), JSON_UNESCAPED_UNICODE));
// La promotion d'un brief est celle de TF Buddy (11/12/2026, maquette posts-promos-tfb) : nommée par son n°, relue pour les
// produits du brief ; un n° qui n'y est pas : 422 ; « les promos du réseau » : celle qui vaut le jour de chaque post.
[$code, $bt] = $fr('POST', '/integration/franchise/propositions', ['shop' => '4', 'genre' => 'proposer', 'jours' => $bJours,
    'brief' => ['but' => 'promo', 'produits' => ['p1'], 'prix' => true, 'promo' => 'promotion', 'promoId' => 901]]);
$bTr = $bt['propositions'] ?? [];
[$c1, $x1] = $fr('POST', '/integration/franchise/propositions', ['shop' => '4', 'genre' => 'proposer', 'jours' => $bJours,
    'brief' => ['but' => 'promo', 'produits' => ['p1'], 'prix' => true, 'promo' => 'promotion', 'promoId' => 902]]);
[$c2] = $fr('POST', '/integration/franchise/propositions', ['shop' => '4', 'genre' => 'proposer', 'jours' => $bJours,
    'brief' => ['but' => 'promo', 'produits' => ['p1'], 'prix' => true, 'promo' => 'menu']]);
$bTrOk = array_values(array_filter($bTr, static fn ($p) => $p['jour'] <= $jT(12)));
check('brief « la promotion de TF Buddy » (2+1) : relue chez TF Buddy, sur le modèle sans promotion, en très grand (« La promotion »), avec son libellé ; une promotion d’une autre boutique ou un menu sans n° : 422',
    $code === 200 && $bTr !== [] && array_unique(array_column($bTr, 'modele')) === ['fp-produit'] && $bTrOk !== []
    && !array_filter($bTrOk, static fn ($p) => ($p['promotion']['id'] ?? 0) !== 901 || $p['mise'] !== 'promotion' || !str_contains((string) $p['texte'], '2 brioches achetées'))
    && $c1 === 422 && str_contains((string) $x1['error'], 'TF Buddy') && $c2 === 422,
    json_encode([$code, array_map(static fn ($p) => array_diff_key($p, ['image' => 1, 'texte' => 1]), $bTr), $c1, $x1['error'] ?? null, $c2], JSON_UNESCAPED_UNICODE));
[$code, $bs] = $fr('POST', '/integration/franchise/propositions', ['shop' => '4', 'genre' => 'proposer', 'jours' => $bJours,
    'brief' => ['but' => 'gamme', 'produits' => [], 'prix' => false, 'promo' => 'non', 'styles' => ['selection', 'mot']]]);
$bSr = $bs['propositions'] ?? [];
check('brief « la gamme du moment », styles choisis : la sélection quand la gamme a d’autres produits (deux au plus), sinon le mot du boulanger ; rien d’autre',
    $code === 200 && count($bSr) === 2 && !array_diff(array_column($bSr, 'mise'), ['selection', 'mot'])
    && array_filter($bSr, static fn ($p) => $p['mise'] === 'selection' && ($p['autres'] === [] || count($p['autres']) > 2 || in_array($p['produit'], $p['autres'], true))) === []
    && array_filter($bSr, static fn ($p) => $p['mise'] !== 'selection' && $p['autres'] !== []) === [],
    json_encode(array_map(static fn ($p) => array_diff_key($p, ['image' => 1, 'texte' => 1]), $bSr), JSON_UNESCAPED_UNICODE));
TroopCm::$transport = $troopAvantBrief;
// Programmés : le dessin et « sans prix » repartent avec la proposition et sont relus ; le post publié n'a pas de prix.
$bLot = array_map(static fn ($p) => array_intersect_key($p, array_flip(['jour', 'heure', 'modele', 'produit', 'remise', 'offre', 'du', 'au', 'fond', 'mise', 'autres', 'sansPrix'])), $bPr);
[$code, $bR] = $fr('POST', '/integration/franchise/posts', ['shop' => '4', 'propositions' => $bLot]);
$bNeuf = array_values(array_filter((array) ($bR['resultats'] ?? []), static fn ($x) => !empty($x['ok']) && empty($x['deja'])))[0] ?? [];
$bPost = socItem('posts', (string) ($bNeuf['id'] ?? '-'));
check('brief programmé : les posts partent sans prix (texte FR et NL, champ gardé), au quota comme les autres', $code === 200 && ($bR['programmes'] ?? 0) >= 1
    && count(array_filter((array) ($bR['resultats'] ?? []), static fn ($x) => !empty($x['ok']))) === count($bLot) && $bPost !== null
    && !str_contains((string) $bPost['text'] . (string) $bPost['textNl'], '€') && !str_contains((string) $bPost['text'], '{prix}') && ($bPost['fields']['sansPrix'] ?? null) === true
    && str_contains((string) $bPost['textNl'], 'bij L’Atelier By'), json_encode([$code, $bR, $bPost['text'] ?? null, $bPost['textNl'] ?? null], JSON_UNESCAPED_UNICODE));
foreach ((array) ($bR['resultats'] ?? []) as $x) { if (!empty($x['id']) && empty($x['deja'])) { Db::exec('DELETE FROM mar_sa_publication WHERE content_id = ?', [$x['id']]); socItemDelete('posts', (string) $x['id']); } }
unset($_SERVER['HTTP_X_SERVICE_TOKEN']);
$ppId6 = $pkId;

// Les textes de « Avec Trooper » sont payés par le même budget : comptés chez Troop ; budget épuisé, des textes simples.
socSettingPut('anthropic_api_key', 'sk-test-trooper', true);
$iaAvantPP = SocIa::$transport;
SocIa::$transport = static function (string $m, string $url, array $h, ?string $body) use ($iaAvantPP): array {
    [$c, $raw] = $iaAvantPP($m, $url, $h, $body);
    $j = (array) json_decode((string) $raw, true);
    return [$c, json_encode($j + ['model' => 'claude-opus-9', 'usage' => ['input_tokens' => 1200, 'output_tokens' => 300]])];
};
$nTroop = count($ppTroop); $nIa = count($iaTr);
[$code, $txp] = $fr('POST', '/franchise/trooper/textes', ['id' => 'g-8', 'produits' => ['p1'], 'gabarit' => 'produit-4x5']);
$ops = array_slice($ppTroop, $nTroop);
check('textes : écrits par l’IA, puis comptés par Troop dans le budget du mois de la boutique (modèle, usage)', $code === 200 && $txp['ia'] === true
    && array_column($ops, 'op') === ['budget', 'conso'] && ($ops[1]['usage']['input_tokens'] ?? 0) === 1200 && ($ops[1]['modele'] ?? '') === 'claude-opus-9'
    && str_starts_with((string) ($ops[1]['ref'] ?? ''), 'ia.') && ($ops[1]['boutique']['id'] ?? '') === '4', json_encode([$ops, $txp['motif'] ?? null]));
$ppEpuise = true; $nIa = count($iaTr);
[$code, $txe] = $fr('POST', '/franchise/trooper/textes', ['id' => 'g-8', 'produits' => ['p1'], 'gabarit' => 'produit-4x5']);
check('textes : budget du mois épuisé, des textes simples (sans appeler l’IA) et pourquoi', $code === 200 && $txe['ia'] === false && str_contains((string) $txe['motif'], 'épuisé')
    && count($iaTr) === $nIa, json_encode([$txe['motif'] ?? null]));
$ppEpuise = false;
SocIa::$transport = $iaAvantPP; socSettingPut('anthropic_api_key', null, true);
foreach ([$ppId, $ppId2, $ppId3, $ppId4, $ppId5, $ppId6] as $x) {
    Db::exec('DELETE FROM mar_sa_publication WHERE content_id = ?', [$x]); socItemDelete('posts', $x);
    $l = Db::row('SELECT ad_id FROM mar_sa_pub_post WHERE post_id = ?', [$x]);
    if ($l && $l['ad_id']) { socItemDelete('ads', (string) $l['ad_id']); Db::exec('DELETE FROM mar_sa_meta_objet WHERE local_id = ?', [(string) $l['ad_id']]); }
    foreach (['tr', 'dk'] as $pre) { $ad = 'a' . preg_replace('/\W/', '', $pre . $x); socItemDelete('ads', $ad); Db::exec('DELETE FROM mar_sa_meta_objet WHERE local_id = ?', [$ad]); }
    Db::exec('DELETE FROM mar_sa_pub_post WHERE post_id = ?', [$x]);
}
TroopCm::$transport = null; SocPpBce::$transport = null; Meta::$transport = $metaT;
foreach (['taux_bce', 'pub_post_devise', 'pub_post_estimations'] as $k) { socSettingPut($k, null, false); }
foreach (array_merge([$pt, $pc], $serieT, $serieV, $serieC) as $x) { if ($x) { Db::exec('DELETE FROM mar_sa_publication WHERE content_id = ?', [$x['id']]); socItemDelete('posts', (string) $x['id']); } }
Tfb::$transport = $tfbT; SocIa::$transport = $iaT; Meta::$transport = $metaT; SocTrWeb::$transport = null;
sfReglesPut($regT); socSettingPut('instagram_unique', $igT, false); socShopPut('4', ['langs' => $langsT]);
socSettingPut('anthropic_api_key', $cleT, true); socSettingPut('ia_modele', $iaModT, false); promosFixe($promosT);
socSettingPut('meta_app_id', $appIdT, false); socSettingPut('meta_app_secret', $appSecT, true);
foreach (['tfb_cache_catalogue_4', 'trooper_propositions_4', 'trooper_liens_4'] as $k) { socSettingPut($k, null, false); }
unset($_COOKIE[SF_COOKIE]);

echo "Google : connexion, comptes trouvés, rattachement par boutique\n";
$gAppels = []; $gQuota = true;
$gr = static function (string $m, string $p, array $b = []): array { $GLOBALS['SOC_BODY'] = $b; try { return socRoute($m, $p); } finally { unset($GLOBALS['SOC_BODY']); } };
GoogleApi::$sleep = static function (int $s): void {};
GoogleApi::$transport = static function (string $m, string $url, array $h, ?string $body) use (&$gAppels, &$gQuota): array {
    $gAppels[] = [$m, preg_replace('/\?.*/', '', $url), $h];
    if ($url === 'https://oauth2.googleapis.com/token') {
        parse_str((string) $body, $f);
        if (($f['refresh_token'] ?? '') !== 'REFRESH-G' || ($f['client_secret'] ?? '') !== 'CS-G') { return [400, ['error' => 'invalid_grant', 'error_description' => 'Bad Request']]; }
        return [200, ['access_token' => 'AT-' . count($gAppels), 'expires_in' => 3599]];
    }
    if (str_starts_with($url, 'https://oauth2.googleapis.com/tokeninfo')) { return [200, ['scope' => implode(' ', GoogleApi::SCOPES), 'email' => 'marketing@atelierby.test']]; }
    if (str_starts_with($url, 'https://oauth2.googleapis.com/revoke')) { return [200, []]; }
    if (!preg_grep('/^Authorization: Bearer AT-\d+$/', $h)) { return [401, ['error' => ['code' => 401, 'message' => 'Request had invalid authentication credentials.', 'status' => 'UNAUTHENTICATED']]]; }
    if (str_contains($url, 'mybusinessaccountmanagement.googleapis.com/v1/accounts')) {
        if ($gQuota) { return [429, ['error' => ['code' => 429, 'message' => "Quota exceeded for quota metric 'Requests' and limit 'Requests per minute'", 'status' => 'RESOURCE_EXHAUSTED']]]; }
        return [200, ['accounts' => [['name' => 'accounts/111', 'accountName' => 'L’Atelier By réseau']]]];
    }
    if (str_contains($url, 'mybusinessbusinessinformation.googleapis.com/v1/accounts/111/locations')) {
        return [200, ['locations' => [
            ['name' => 'locations/901', 'title' => 'Boulangerie du centre', 'storefrontAddress' => ['addressLines' => ['Basiliekstraat 12'], 'postalCode' => '1500', 'locality' => 'Halle'], 'metadata' => ['placeId' => 'P-HAL']],
            ['name' => 'locations/902', 'title' => "L'Atelier By Wavre", 'storefrontAddress' => ['addressLines' => ['Place Bosch 3'], 'postalCode' => '1300', 'locality' => 'Wavre'], 'metadata' => ['placeId' => 'AUTRE']]]]];
    }
    if (str_contains($url, 'customers:listAccessibleCustomers')) { return [200, ['resourceNames' => ['customers/1234567890', 'customers/9876543210']]]; }
    if (preg_match('#customers/(\d+)/googleAds:search#', $url, $mm)) {
        if ($mm[1] === '9876543210') {
            return [403, ['error' => ['code' => 403, 'message' => 'The caller does not have permission', 'status' => 'PERMISSION_DENIED',
                'details' => [['errors' => [['errorCode' => ['authorizationError' => 'CLOUD_PROJECT_NOT_APPROVED_FOR_PRODUCTION'], 'message' => 'Accès Test seulement.']]]]]]];
        }
        return [200, ['results' => [['customer' => ['id' => $mm[1], 'descriptiveName' => 'Atelier By Réseau', 'currencyCode' => 'EUR', 'manager' => false]]]]];
    }
    if (str_contains($url, 'analyticsadmin.googleapis.com/v1beta/accountSummaries')) {
        return [200, ['accountSummaries' => [['displayName' => 'Atelier By', 'propertySummaries' => [['property' => 'properties/4455667', 'displayName' => 'webshop.atelierby.be']]]]]];
    }
    return [404, ['error' => ['code' => 404, 'message' => 'inconnu', 'status' => 'NOT_FOUND']]];
};
[$code, $g] = $gr('GET', '/google/connexion');
check('Google pas encore connecté : rien de configuré, aucun appel', $code === 200 && !$g['statut']['configure'] && $gAppels === []);
$refus = (static function () use ($gr) { try { $gr('POST', '/parametres/google', ['clientId' => 'pas-un-client']); return null; } catch (HttpError $e) { return $e->status; } })();
check('identifiant de client OAuth mal formé : refusé (422)', $refus === 422);
[$code, $g] = $gr('POST', '/parametres/google', ['clientId' => '123456789012-abcdefghij.apps.googleusercontent.com', 'clientSecret' => 'CS-G', 'refreshToken' => 'REFRESH-G', 'mcc' => '111-222-3333']);
$v = $g['statut']['verification'];
check('clés enregistrées puis vérifiées : compte, trois autorisations', $code === 200 && $g['statut']['configure'] && $v['valide'] && $v['email'] === 'marketing@atelierby.test'
    && $v['autorisations'] === ['fiches' => true, 'ads' => true, 'ga4' => true], json_encode($v));
check('fiches pas encore accordées par Google (quota à 0) : dit, Ads et GA4 marchent', !$v['apis']['fiches']['ok'] && str_contains($v['apis']['fiches']['erreur'], 'formulaire Business Profile API')
    && $v['apis']['ads']['ok'] && $v['apis']['ga4']['ok'], json_encode($v['apis']));
check('aucun secret renvoyé à l’écran', !str_contains(json_encode($g), 'CS-G') && !str_contains(json_encode($g), 'REFRESH-G') && !str_contains(json_encode($g), 'AT-'));
$adsAppel = array_values(array_filter($gAppels, static fn ($a) => str_contains($a[1], 'googleads.')))[0] ?? null;
check('Google Ads : compte administrateur en en-tête, pas de jeton développeur', $adsAppel !== null && in_array('login-customer-id: 1112223333', $adsAppel[2], true)
    && !preg_grep('/developer-token/i', $adsAppel[2]));
$nJeton = count(array_filter($gAppels, static fn ($a) => $a[1] === 'https://oauth2.googleapis.com/token'));
GoogleApi::call('GET', 'https://analyticsadmin.googleapis.com/v1beta/accountSummaries');
check('jeton d’accès gardé tant qu’il vaut (pas redemandé à chaque appel)', count(array_filter($gAppels, static fn ($a) => $a[1] === 'https://oauth2.googleapis.com/token')) === $nJeton);
$gQuota = false;
[$code, $g] = $gr('POST', '/google/decouvrir');
check('comptes trouvés : 2 fiches, 2 comptes Ads (dont un en accès Test), 1 propriété GA4', $code === 200 && $g['trouves'] === ['fiches' => 2, 'ads' => 2, 'ga4' => 1]
    && $g['decouverte']['fiches'][0]['id'] === 'accounts/111/locations/901' && $g['decouverte']['ads'][0]['devise'] === 'EUR'
    && str_contains($g['decouverte']['ads'][1]['erreur'] ?? '', 'Explorer') && $g['decouverte']['ga4'][0]['id'] === '4455667', json_encode($g['decouverte']));
check('fiche proposée par boutique : Halle par son identifiant Google (Réputation du BO), Wavre par son nom',
    ($g['suggestions']['4'] ?? '') === 'accounts/111/locations/901' && ($g['suggestions']['5'] ?? '') === 'accounts/111/locations/902', json_encode($g['suggestions']));
[$code, $g] = $gr('POST', '/google/ids', ['boutiques' => ['4' => ['fiche' => 'accounts/111/locations/901', 'ads' => '123-456-7890'], '5' => ['fiche' => 'n’importe quoi'], '999' => ['ads' => '1234567890']],
    'reseau' => ['ads' => '1234567890', 'ga4' => '4455667']]);
check('rattachements bornés : formats vérifiés, boutique inconnue écartée', $code === 200 && $g['ids']['boutiques'] === ['4' => ['fiche' => 'accounts/111/locations/901', 'ads' => '1234567890']]
    && $g['ids']['reseau'] === ['ads' => '1234567890', 'ga4' => '4455667'], json_encode($g['ids']));
check('une fiche déjà rattachée n’est plus proposée', !isset($g['suggestions']['4']) && ($g['suggestions']['5'] ?? '') === 'accounts/111/locations/902', json_encode($g['suggestions']));
socSettingPut('google_access_token', json_encode(['t' => 'PERIME', 'exp' => time() + 3000, 'pour' => hash('sha256', 'REFRESH-G')]), true);
$r = GoogleApi::call('GET', 'https://analyticsadmin.googleapis.com/v1beta/accountSummaries');
check('jeton d’accès refusé (401) : redemandé une fois, l’appel passe', isset($r['accountSummaries']));
socSettingPut('google_refresh_token', 'REVOQUE', true); socSettingPut('google_access_token', '', true);
$e = (static function () { try { GoogleApi::call('GET', 'https://analyticsadmin.googleapis.com/v1beta/accountSummaries'); return ''; } catch (GoogleError $e) { return $e->getMessage(); } })();
check('jeton de rafraîchissement refusé : expliqué (mode Test, 7 jours)', str_contains($e, '7 jours'), $e);
socSettingPut('google_refresh_token', 'REFRESH-G', true);
[$code, $g] = $gr('POST', '/google/deconnecter');
check('déconnecter : Google révoque, le module oublie le jeton', $code === 200 && !$g['statut']['configure'] && !$g['statut']['jetonDefini']
    && in_array('https://oauth2.googleapis.com/revoke', array_column($gAppels, 1), true));
foreach (['google_client_id', 'google_ads_mcc', 'google_decouverte', 'google_ids', 'google_verification'] as $k) { socSettingPut($k, null, false); }
foreach (['google_client_secret', 'google_refresh_token', 'google_access_token'] as $k) { socSettingPut($k, '', true); }
GoogleApi::$transport = null;

echo "Avis Google : répondre depuis le module (fiches Business Profile, Google simulé)\n";
$ga = static function (string $m, string $p, array $b = []) { $GLOBALS['SOC_BODY'] = $b; try { return socRoute($m, $p); } catch (HttpError $e) { return [$e->status, ['error' => $e->getMessage()]]; } finally { unset($GLOBALS['SOC_BODY']); } };
Db::exec("DELETE FROM mar_sa_commentaire WHERE canal = 'gg'");
// L'avis tel que le BO (Google Places) l'a vu : même auteur, même note, même jour que chez Google.
$idPlaces = socGoogleAvisId('4', 'Marie Dupont', '2026-10-20 10:12:00', 2);
Db::exec("INSERT INTO mar_sa_commentaire (id, canal, objet_id, shop_id, auteur, message, cree_le, masque, maj_le, compte, compte_nom, note, couleur, vu_le) VALUES (?, 'gg', 'gg:4', '4', 'Marie Dupont', 'Pain rassis et accueil froid.', '2026-10-20 10:12:00', 0, NOW(), '4', 'Google · Halle', 2, 'orange', NOW())", [$idPlaces]);
$idNl = socGoogleAvisId('4', 'Jan Peeters', '2026-10-21 08:00:00', 5);
Db::exec("INSERT INTO mar_sa_commentaire (id, canal, objet_id, shop_id, auteur, message, cree_le, masque, maj_le, compte, compte_nom, note, couleur, vu_le) VALUES (?, 'gg', 'gg:4', '4', 'Jan Peeters', 'Heel lekker brood en altijd vriendelijk personeel!', '2026-10-21 08:00:00', 0, NOW(), '4', 'Google · Halle', 5, 'vert', NOW())", [$idNl]);
$etat0 = socGbpEtat('4');
check('pas connecté : la réponse directe n’est pas présentée comme branchée, la raison est dite', !$etat0['active'] && str_contains($etat0['raison'], 'pas connecté'), json_encode($etat0));
[$code, $r] = $ga('POST', '/commentaires/repondre', ['id' => $idPlaces, 'message' => 'Merci']);
check('pas connecté : publier sur Google refusé (409), avec la marche à suivre', $code === 409 && str_contains($r['error'], 'J’ai répondu sur la fiche'), json_encode($r));
[$code, $p] = $ga('POST', '/commentaires/proposer', ['id' => $idPlaces]);
check('réponse proposée sans Claude : modèle selon la note (2★ : excuses, message privé), prénom et boutique, en français',
    $code === 200 && $p['source'] === 'modele' && $p['langue'] === 'fr' && str_contains($p['reponse'], 'Marie') && str_contains($p['reponse'], 'Halle') && str_contains($p['reponse'], 'message privé'), json_encode($p));
[$code, $pn] = $ga('POST', '/commentaires/proposer', ['id' => $idNl]);
check('avis en néerlandais : réponse en néerlandais', $code === 200 && $pn['langue'] === 'nl' && str_contains(mb_strtolower($pn['reponse']), 'bedankt'), json_encode($pn));
[$code, $m] = $ga('POST', '/commentaires/repondu', ['id' => $idNl, 'message' => 'Hartelijk bedankt Jan!']);
[, $ecran] = $ga('GET', '/google');
$parId = array_column($ecran['avis'], null, 'id');
check('« J’ai répondu sur la fiche » : réponse gardée, notée à la main, avis traité',
    $code === 200 && $parId[$idNl]['reponseSource'] === 'manuel' && $parId[$idNl]['traite'] && $parId[$idNl]['reponseEnvoyee'] === 'Hartelijk bedankt Jan!'
        && !$parId[$idPlaces]['peutRepondre'] && $ecran['reponses']['active'] === false, json_encode([$parId[$idNl], $ecran['reponses']]));
check('refus : un commentaire Facebook ne se « répond sur la fiche » pas, réponse vide refusée, avis inconnu 404',
    $ga('POST', '/commentaires/repondu', ['id' => $idPlaces, 'message' => '  '])[0] === 422 && $ga('POST', '/commentaires/proposer', ['id' => 'inconnu'])[0] === 404);

// Connexion : client, jeton, vérification (fiches ouvertes par Google), fiche de Halle rattachée.
$gbpAppels = []; $gbpReponses = [];
GoogleApi::$sleep = static function (int $s): void {};
GoogleApi::$transport = static function (string $m, string $url, array $h, ?string $body) use (&$gbpAppels, &$gbpReponses): array {
    $gbpAppels[] = [$m, $url, $body];
    if ($url === 'https://oauth2.googleapis.com/token') { return [200, ['access_token' => 'AT-gbp', 'expires_in' => 3599]]; }
    if (!preg_grep('/^Authorization: Bearer AT-gbp$/', $h)) { return [401, ['error' => ['code' => 401, 'message' => 'invalid', 'status' => 'UNAUTHENTICATED']]]; }
    $base = 'https://mybusiness.googleapis.com/v4/accounts/111/locations/901/reviews';
    if ($m === 'GET' && str_starts_with($url, $base . '?')) {
        $rep = static fn (string $n) => isset($gbpReponses[$n]) ? ['reviewReply' => ['comment' => $gbpReponses[$n], 'updateTime' => '2026-11-05T08:00:00Z']] : [];
        if (!str_contains($url, 'pageToken=')) {
            return [200, ['reviews' => [
                ['name' => 'accounts/111/locations/901/reviews/R1', 'reviewId' => 'R1', 'reviewer' => ['displayName' => 'Marie Dupont'], 'starRating' => 'TWO',
                    'comment' => 'Pain rassis et accueil froid.', 'createTime' => '2026-10-20T09:12:00Z', 'updateTime' => '2026-10-20T09:12:00Z'] + $rep('R1'),
                ['name' => 'accounts/111/locations/901/reviews/R2', 'reviewId' => 'R2', 'reviewer' => ['displayName' => 'Paul Martin'], 'starRating' => 'FIVE',
                    'comment' => 'Les meilleurs croissants !', 'createTime' => '2026-11-01T07:00:00Z', 'updateTime' => '2026-11-01T07:00:00Z',
                    'reviewReply' => ['comment' => 'Merci Paul !', 'updateTime' => '2026-11-02T10:00:00Z']]],
                'nextPageToken' => 'P2']];
        }
        return [200, ['reviews' => [['name' => 'accounts/111/locations/901/reviews/R3', 'reviewId' => 'R3', 'reviewer' => ['isAnonymous' => true], 'starRating' => 'THREE',
            'createTime' => '2026-11-03T12:00:00Z', 'updateTime' => '2026-11-03T12:00:00Z'] + $rep('R3')]]];
    }
    if ($m === 'PUT' && preg_match('#^' . preg_quote($base, '#') . '/(R\d)/reply$#', $url, $mm)) {
        if ($mm[1] === 'R3') { return [404, ['error' => ['code' => 404, 'message' => 'Requested entity was not found.', 'status' => 'NOT_FOUND']]]; }
        $c = (string) (json_decode((string) $body, true)['comment'] ?? '');
        $gbpReponses[$mm[1]] = $c;
        return [200, ['comment' => $c, 'updateTime' => '2026-11-05T09:00:00Z']];
    }
    return [404, ['error' => ['code' => 404, 'message' => 'inconnu', 'status' => 'NOT_FOUND']]];
};
socSettingPut('google_client_id', '123456789012-abcdefghij.apps.googleusercontent.com', false);
socSettingPut('google_client_secret', 'CS-G', true); socSettingPut('google_refresh_token', 'REFRESH-G', true);
socSettingPut('google_verification', ['le' => date('Y-m-d H:i'), 'valide' => false, 'apis' => []], false);
check('connecté mais pas vérifié : toujours pas branché', !socGbpEtat('4')['active'] && str_contains(socGbpEtat('4')['raison'], 'vérifiée'));
socSettingPut('google_verification', ['le' => date('Y-m-d H:i'), 'valide' => true, 'autorisations' => ['fiches' => true], 'apis' => ['fiches' => ['ok' => false, 'erreur' => 'quota à 0']]], false);
check('vérifié mais fiches pas encore ouvertes par Google (quota à 0) : pas branché, dit pourquoi', !socGbpEtat('4')['active'] && str_contains(socGbpEtat('4')['raison'], 'Business Profile'));
socSettingPut('google_verification', ['le' => date('Y-m-d H:i'), 'valide' => true, 'autorisations' => ['fiches' => true], 'apis' => ['fiches' => ['ok' => true, 'erreur' => null]]], false);
check('fiches ouvertes, fiche pas rattachée : pas branché pour la boutique', !socGbpEtat('4')['active'] && str_contains(socGbpEtat('4')['raison'], 'rattachée'));
socSettingPut('google_ids', ['boutiques' => ['4' => ['fiche' => 'accounts/111/locations/901', 'ads' => '']], 'reseau' => ['ads' => '', 'ga4' => '']], false);
check('fiche rattachée : branché pour Halle, pas pour Wavre', socGbpEtat('4')['active'] && !socGbpEtat('5')['active']);
$sync = socGbpAvisSync();
$avisH = array_column(Db::rows("SELECT * FROM mar_sa_commentaire WHERE canal = 'gg' AND shop_id = '4'"), null, 'google_review');
check('relecture chez Google : tous les avis (deux pages), l’avis du BO retrouvé (pas de doublon), la réponse écrite ailleurs reprise',
    $sync['lus'] === 3 && $sync['nouveaux'] === 2 && $sync['repondus'] === 1 && $sync['erreurs'] === []
        && (int) Db::row("SELECT COUNT(*) n FROM mar_sa_commentaire WHERE canal = 'gg' AND shop_id = '4'")['n'] === 4
        && ($avisH['accounts/111/locations/901/reviews/R1']['id'] ?? '') === $idPlaces
        && ($avisH['accounts/111/locations/901/reviews/R2']['reponse_id'] ?? '') === 'fiche' && $avisH['accounts/111/locations/901/reviews/R2']['traite_le'] !== null
        && ($avisH['accounts/111/locations/901/reviews/R3']['auteur'] ?? 'x') === '' && (int) $avisH['accounts/111/locations/901/reviews/R3']['note'] === 3,
    json_encode([$sync, array_map(static fn ($a) => [$a['id'], $a['reponse_id']], $avisH)]));
[, $ecran] = $ga('GET', '/google');
$parId = array_column($ecran['avis'], null, 'id');
check('écran : réponse directe branchée, l’avis relu chez Google se répond depuis le module', $ecran['reponses']['active'] && $parId[$idPlaces]['peutRepondre'] && !$parId[$idNl]['peutRepondre']);
[$code, $pub] = $ga('POST', '/commentaires/repondre', ['id' => $idPlaces, 'message' => 'Bonjour Marie, nous sommes désolés…']);
$put = array_values(array_filter($gbpAppels, static fn ($a) => $a[0] === 'PUT'));
$apres = Db::row('SELECT * FROM mar_sa_commentaire WHERE id = ?', [$idPlaces]);
check('publier : la réponse part sur la fiche (PUT …/reviews/R1/reply), l’avis est traité, publiée par le module',
    $code === 200 && $pub['publieSur'] === 'google' && count($put) === 1 && str_ends_with($put[0][1], '/reviews/R1/reply')
        && json_decode((string) $put[0][2], true) === ['comment' => 'Bonjour Marie, nous sommes désolés…']
        && $apres['reponse_id'] === 'gbp' && $apres['traite_le'] !== null, json_encode([$code, $pub, $put]));
$r3 = Db::row("SELECT id FROM mar_sa_commentaire WHERE google_review = 'accounts/111/locations/901/reviews/R3'")['id'];
[$code, $err] = $ga('POST', '/commentaires/repondre', ['id' => $r3, 'message' => 'Merci !']);
check('avis disparu chez Google : refusé (409), expliqué', $code === 409 && str_contains($err['error'], 'supprimé'), json_encode($err));
socGbpAvisSync();
$apres2 = Db::row('SELECT reponse_id, reponse_par FROM mar_sa_commentaire WHERE id = ?', [$idPlaces]);
check('relu ensuite : la réponse publiée par le module le reste (pas « écrite ailleurs »)', $apres2['reponse_id'] === 'gbp' && $apres2['reponse_par'] !== 'sur la fiche Google', json_encode($apres2));
// Une réponse notée « à la main » mais absente de la fiche : la fiche fait foi, l'avis revient dans le suivi.
$idNlRelu = $idNl;
Db::exec("UPDATE mar_sa_commentaire SET google_review = 'accounts/111/locations/901/reviews/R3', reponse_id = 'manuel', reponse_envoyee = 'x', traite_le = NOW() WHERE id = ?", [$r3]);
socGbpAvisSync();
$r3b = Db::row('SELECT reponse_id, traite_le FROM mar_sa_commentaire WHERE id = ?', [$r3]);
check('réponse absente de la fiche : l’avis redevient à traiter', $r3b['reponse_id'] === null && $r3b['traite_le'] === null, json_encode($r3b));
// Espace franchisé : ses avis seulement ; publier si le réseau le permet.
sfSessionOuvrir(['4'], 'Gérant Halle', 'code');
[$code, $fg] = $fr('GET', '/franchise/google');
check('franchisé : la réponse directe est dite branchée, sans détail technique', $code === 200 && $fg['reponses']['active'] && !isset($fg['reponses']['fiches']), json_encode($fg['reponses'] ?? null));
$regAvant2 = sfRegles();
sfReglesPut(array_merge(sfRegles(), ['repondreCommentaires' => false]));
[$code] = $fr('POST', '/franchise/commentaires/repondre', ['id' => $r3, 'message' => 'Merci']);
check('franchisé : publier fermé par le réseau → refusé (403)', $code === 403);
sfReglesPut($regAvant2);
Db::exec("INSERT INTO mar_sa_commentaire (id, canal, objet_id, shop_id, auteur, message, cree_le, masque, maj_le, note, couleur) VALUES ('gg_wavre', 'gg', 'gg:5', '5', 'Y', 'Bof', NOW(), 0, NOW(), 3, 'orange')");
check('franchisé : l’avis d’une autre boutique ne se propose ni ne se note (404)', $fr('POST', '/franchise/commentaires/proposer', ['id' => 'gg_wavre'])[0] === 404
    && $fr('POST', '/franchise/commentaires/repondu', ['id' => 'gg_wavre', 'message' => 'x'])[0] === 404);
[$code, $pf] = $fr('POST', '/franchise/commentaires/proposer', ['id' => $r3]);
check('franchisé : réponse proposée pour son avis', $code === 200 && $pf['reponse'] !== '');
sfSessionFermer(); unset($_COOKIE[SF_COOKIE]);
Db::exec("DELETE FROM mar_sa_commentaire WHERE canal = 'gg'");
foreach (['google_client_id', 'google_ids', 'google_verification', 'google_gbp_relus'] as $k) { socSettingPut($k, null, false); }
foreach (['google_client_secret', 'google_refresh_token', 'google_access_token'] as $k) { socSettingPut($k, '', true); }
GoogleApi::$transport = null;

echo "Repost automatique : publications de la Page de la marque reprises par les Pages des boutiques\n";
$rpTransportAvant = Meta::$transport; $rpIgAvant = socSetting('instagram_unique'); $rpMarqueAvant = socBrand()['ids'];
$rpRegAvant = sfRegles();
socShopPut('marque', ['ids' => array_merge($rpMarqueAvant, ['page_id' => '999'])]);
socSettingPut('instagram_unique', true, false);
sfReglesPut(array_merge($rpRegAvant, ['actif' => true]));
$GLOBALS['RP_POSTS'] = []; $GLOBALS['RP_PROG'] = []; $GLOBALS['RP_PROG_ERR'] = false;
socSettingPut('repost_avenir', null, false);
$rpIso = static fn (int $minutes) => gmdate('Y-m-d\TH:i:s+0000', time() - 60 * $minutes);
$rpPost = static fn (string $id, int $avant, string $texte, string $type = 'PHOTO', array $extra = []) => array_merge(['id' => '999_' . $id, 'message' => $texte, 'created_time' => $rpIso($avant),
    'permalink_url' => 'https://www.facebook.com/999/posts/' . $id, 'full_picture' => 'https://scontent.fb/' . $id . '.jpg', 'status_type' => $type === 'VIDEO' ? 'added_video' : 'added_photos',
    'attachments' => ['data' => [['media_type' => $type, 'media' => ['image' => ['src' => 'https://scontent.fb/' . $id . '.jpg']]]]]], $extra);
Meta::$transport = static function (string $m, string $url, array $p) use (&$appels, $rpTransportAvant): array {
    $path = preg_replace('#^https://graph\.facebook\.com/v[\d.]+/#', '', $url);
    if ($m === 'GET' && $path === 'me/accounts') {
        [$code, $j] = ($rpTransportAvant)($m, $url, $p);
        $j['data'][] = ['id' => '999', 'name' => 'L\'Atelier By', 'access_token' => 'PT999'];
        return [$code, $j];
    }
    if ($m === 'GET' && $path === '999/published_posts') {
        $appels[] = [$m, $path, $p];
        if (($p['access_token'] ?? '') !== 'PT999') { return [400, ['error' => ['code' => 190, 'message' => 'mauvais token']]]; }
        return [200, ['data' => array_values(array_filter($GLOBALS['RP_POSTS'], static fn ($x) => strtotime($x['created_time']) >= (int) ($p['since'] ?? 0)))]];
    }
    if ($m === 'POST' && preg_match('#^999/(photos|feed)$#', $path, $mm)) {
        $appels[] = [$m, $path, $p];
        if (($p['access_token'] ?? '') !== 'PT999') { return [400, ['error' => ['code' => 190, 'message' => 'mauvais token']]]; }
        $GLOBALS['RP_PM'] = ($GLOBALS['RP_PM'] ?? 0) + 1;
        $pmId = '999_pm' . $GLOBALS['RP_PM'];
        return [200, $mm[1] === 'photos' ? ['id' => 'ph' . $GLOBALS['RP_PM'], 'post_id' => $pmId] : ['id' => $pmId]];
    }
    if ($m === 'GET' && $path === '999/scheduled_posts') {
        $appels[] = [$m, $path, $p];
        if (($p['access_token'] ?? '') !== 'PT999') { return [400, ['error' => ['code' => 190, 'message' => 'mauvais token']]]; }
        if ($GLOBALS['RP_PROG_ERR']) { return [400, ['error' => ['code' => 368, 'message' => 'Page restreinte']]]; }
        return [200, ['data' => $GLOBALS['RP_PROG']]];
    }
    return ($rpTransportAvant)($m, $url, $p);
};
Meta::reset();
$restreinte = [];

$c = socRepostConfig();
check('réglage par défaut : en pause, les boutiques du réseau en automatique, partage', !$c['actif'] && $c['mode'] === 'partage'
    && $c['boutiques'] === ['4' => ['on' => true, 'validation' => false], '5' => ['on' => true, 'validation' => false]], json_encode($c['boutiques']));
$appels = [];
$g = socRepostGuet(true);
check('en pause : la Page de la marque n’est pas lue', !empty($g['pause']) && !$appelsVers('#^999/#'));
$rpErr = static function (array $in) { try { socRepostConfigPut($in); return 0; } catch (HttpError $e) { return $e->status; } };
check('réglage contrôlé : mode, plage, Instagram unique', $rpErr(['mode' => 'tout']) === 400 && $rpErr(['de' => '22:00', 'a' => '08:00']) === 400 && $rpErr(['instagram' => true]) === 409);
socRepostConfigPut(['actif' => true, 'delaiMin' => 0, 'de' => '00:00', 'a' => '23:59', 'texte' => 'Chez nous à {ville}', 'boutiques' => ['5' => ['validation' => true]]]);
$c = socRepostConfig();
check('activé : seulement à partir de maintenant', $c['actif'] && abs(strtotime((string) $c['depuis']) - time()) < 5);
check('créneau : avant la plage, au début ; après, le lendemain', date('H:i', socRepostCreneau(strtotime('today 06:00'), ['de' => '07:00', 'a' => '21:00'])) === '07:00'
    && date('Y-m-d H:i', socRepostCreneau(strtotime('today 22:30'), ['de' => '07:00', 'a' => '21:00'])) === date('Y-m-d', strtotime('+1 day')) . ' 07:00');
socSettingPut('repost', array_replace(socSetting('repost'), ['depuis' => date('Y-m-d H:i:s', time() - 3600)]), false);
$GLOBALS['RP_POSTS'] = [
    $rpPost('p0', 120, 'Avant l’activation'),
    $rpPost('p1', 40, 'Brioche croustillante, la nouveauté d’automne #nouveauté'),
    $rpPost('p2', 30, 'Notre atelier RECRUTE un boulanger de nuit'),
    $rpPost('p3', 20, 'Pain au levain, 48 h', 'VIDEO'),
];
$appels = [];
$g = socRepostGuet(true);
check('guet : publications lues avec le token de la Page de la marque, depuis l’activation', $g['lus'] === 3 && $g['nouveaux'] === 3 && $g['exclus'] === 1 && $g['erreur'] === null, json_encode($g));
check('publication antérieure à l’activation : jamais reprise', socRepostLigne('999_p0') === null);
check('mot exclu (sans tenir compte des majuscules) : exclue, avec le motif', (socRepostLigne('999_p2')['statut'] ?? '') === 'exclu' && (socRepostLigne('999_p2')['motif'] ?? '') === 'contient « recrute »');
$f1 = $appelsVers('#^111/feed$#');
check('Halle (automatique) : partage = lien vers le post de la marque, texte de la boutique au-dessus', count($f1) === 2 && ($f1[0][2]['link'] ?? '') === 'https://www.facebook.com/999/posts/p1'
    && ($f1[0][2]['message'] ?? '') === 'Chez nous à Halle' && ($f1[0][2]['access_token'] ?? '') === 'PT111', json_encode($f1));
check('Wavre (validation) : rien de publié, deux reposts à valider', !$appelsVers('#^222/#') && (int) Db::row("SELECT COUNT(*) n FROM mar_sa_repost_cible WHERE shop_id = '5' AND etat = 'a_valider'")['n'] === 2);
$rp1 = socItem('posts', socRepostPostId('999_p1'));
check('le repost est un post du module (calendrier, file) : publié sur la seule Page de Halle', ($rp1['status'] ?? '') === 'Publié' && $rp1['shops'] === ['4'] && $rp1['type'] === 'Repost' && $rp1['ig'] === false, json_encode($rp1));
check('vidéo : partagée (elle ne se copie pas)', (socRepostLigne('999_p3')['mode'] ?? '') === 'partage' && (socRepostLigne('999_p3')['type'] ?? '') === 'Vidéo');
$appels = [];
$g = socRepostGuet(true);
check('deuxième passage : rien de nouveau, rien republié', $g['nouveaux'] === 0 && !$appelsVers('#/feed$#'));
$g2 = socRepostGuet();
check('pas deux lectures dans la même minute (cron et bouton)', ($g2['le'] ?? '') === $g['le'] && count($appelsVers('#^999/published_posts$#')) === 1);

sfSessionOuvrir(['5'], 'Julie (ERP)', 'code');
[$code, $fv] = $fr('GET', '/franchise/reposts', [], ['shop' => '5']);
check('espace franchisé : les deux publications à valider, texte de la boutique rempli', $code === 200 && count($fv['attente']) === 2 && $fv['attente'][0]['texteBoutique'] === 'Chez nous à Wavre'
    && $fv['attente'][0]['sansReponse'] === 'publier', json_encode($fv));
[$code] = $fr('GET', '/franchise/reposts', [], ['shop' => '4']);
check('espace franchisé : une autre boutique → 403', $code === 403);
$appels = [];
[$code, $fv] = $fr('POST', '/franchise/reposts/repondre', ['shop' => '5', 'source' => '999_p1', 'accepter' => true]);
check('Wavre valide : publié tout de suite sur sa Page, signé', $code === 200 && count($appelsVers('#^222/feed$#')) === 1 && count($fv['attente']) === 1
    && Db::row("SELECT etat, par FROM mar_sa_repost_cible WHERE source_id = '999_p1' AND shop_id = '5'") === ['etat' => 'valide', 'par' => 'Julie (ERP)']);
[$code, $fv] = $fr('POST', '/franchise/reposts/repondre', ['shop' => '5', 'source' => '999_p3', 'accepter' => false, 'motif' => 'Plus de levain ce week-end']);
check('Wavre refuse, avec son motif', $code === 200 && !$fv['attente'] && Db::row("SELECT etat, motif FROM mar_sa_repost_cible WHERE source_id = '999_p3' AND shop_id = '5'") === ['etat' => 'refuse', 'motif' => 'Plus de levain ce week-end']);
[$code] = $fr('POST', '/franchise/reposts/repondre', ['shop' => '5', 'source' => '999_p3', 'accepter' => true]);
check('déjà traité : 409', $code === 409);
unset($_COOKIE[SF_COOKIE]);

[$code, $v] = $fr('GET', '/repost', [], ['jours' => '7']);
$cases = array_column($v['lignes'], 'cases', 'source');
check('écran : chiffres de la période (3 publications, 1 exclue, 3 publiés, 1 refusé)', $code === 200 && $v['chiffres']['posts'] === 3 && $v['chiffres']['exclus'] === 1
    && $v['chiffres']['publies'] === 3 && $v['chiffres']['refuses'] === 1 && $v['chiffres']['attendus'] === 4, json_encode($v['chiffres']));
check('écran : une case par boutique (publié avec lien, refusé avec motif, exclu)', ($cases['999_p1']['5']['statut'] ?? '') === 'ok' && str_starts_with((string) ($cases['999_p1']['4']['lien'] ?? ''), 'https://www.facebook.com/111_')
    && ($cases['999_p3']['5']['statut'] ?? '') === 'ref' && ($cases['999_p3']['5']['motif'] ?? '') === 'Plus de levain ce week-end' && ($cases['999_p2']['4']['statut'] ?? '') === 'excl', json_encode($cases));
check('écran : taux de reprise par boutique, Wavre en validation', array_column($v['shops'], 'repris', 'id') === ['4' => 100, '5' => 50] && array_column($v['shops'], 'validation', 'id') === ['4' => false, '5' => true]);

// Les posts programmés de la marque : ce qui sera repris, à quelle heure, et par qui.
$rpProg = static fn (string $id, int $dans, string $texte) => $rpPost($id, -$dans, $texte, 'PHOTO', ['scheduled_publish_time' => time() + 60 * $dans]);
$GLOBALS['RP_PROG'] = [
    $rpProg('q2', 180, 'Nos bûches de Noël arrivent'),
    $rpProg('q1', 60, 'Le chausson aux pommes revient demain'),
    $rpProg('q3', 120, 'On recrute à Wavre : vendeuse le samedi'),
    $rpProg('q0', -10, 'Déjà sorti, pas encore relu'),
];
socSettingPut('repost_avenir', null, false);
$appels = [];
[$code, $v] = $fr('GET', '/repost', [], ['jours' => '7']);
$av = $v['aVenir'] ?? [];
$avCases = array_column($av['posts'] ?? [], 'cases', 'source');
$avPrevu = date('Y-m-d H:i:s', socRepostCreneau((int) $GLOBALS['RP_PROG'][1]['scheduled_publish_time'], socRepostConfig()));
check('à venir : les posts programmés de la marque, lus avec le token de sa Page, dans l’ordre, sans ceux déjà sortis', $code === 200 && $av['erreur'] === null
    && array_column($av['posts'] ?? [], 'source') === ['999_q1', '999_q3', '999_q2'] && count($appelsVers('#^999/scheduled_posts$#')) === 1, json_encode($av));
check('à venir : repris à l’heure prévue chez Halle (automatique), à valider chez Wavre', ($avCases['999_q1']['4'] ?? null) === ['statut' => 'prog', 'le' => $avPrevu]
    && ($avCases['999_q1']['5']['statut'] ?? '') === 'val' && ($av['posts'][0]['repostLe'] ?? '') === $avPrevu, json_encode($avCases));
check('à venir : un mot exclu est annoncé avant la sortie, avec le motif', ($av['posts'][1]['exclu'] ?? '') === 'contient « recrute »' && $av['posts'][1]['repostLe'] === null);
$appels = [];
$fr('GET', '/repost');
check('à venir : gardés 2 minutes, Meta pas relu à chaque geste', !$appelsVers('#^999/scheduled_posts$#'));
$fr('POST', '/repost/relire', []);
check('« Relire la Page de la marque » relit aussi les posts programmés', count($appelsVers('#^999/scheduled_posts$#')) === 1);
$GLOBALS['RP_PROG_ERR'] = true;
[$code, $v] = $fr('POST', '/repost/relire', []);
check('posts programmés illisibles : l’écran s’affiche quand même, avec le motif de Meta', $code === 200 && ($v['aVenir']['erreur'] ?? '') !== '' && ($v['aVenir']['posts'] ?? null) === []
    && count($v['lignes']) === 3, json_encode($v['aVenir'] ?? null));
$GLOBALS['RP_PROG_ERR'] = false; $GLOBALS['RP_PROG'] = [];
socSettingPut('repost_avenir', null, false);

// Meta ne donne pas à l'API les posts du planificateur de Business Suite : la marque programme dans le module
// (« Créer un post », Page de la marque cochée). Connu d'avance, publié sur sa Page à l'heure dite.
$pmQuand = time() + 7200;
$pm = ['id' => 'pm-marque', 'title' => 'Bûches de Noël', 'type' => 'Photo', 'date' => date('Y-m-d', $pmQuand), 'time' => date('H:i', $pmQuand), 'status' => 'Programmé',
    'shops' => [], 'marque' => true, 'ch' => ['marque' => ['fb' => true, 'ig' => false]], 'fb' => true, 'ig' => false,
    'text' => 'Nos bûches de Noël, en précommande', 'textNl' => 'Onze kerststronken, nu te bestellen', 'img' => 'uploads/buche.jpg', 'media' => [['src' => 'uploads/buche.jpg']]];
socPostHook(null, $pm);
$pmLigne = Db::row("SELECT shop_id, canal, prevue_le, statut FROM mar_sa_publication WHERE content_id = 'pm-marque'");
check('post de la marque programmé dans le module : une ligne de file pour sa Page Facebook, à l’heure dite',
    $pmLigne === ['shop_id' => 'marque', 'canal' => 'fb', 'prevue_le' => date('Y-m-d H:i:00', $pmQuand), 'statut' => 'attente'], json_encode($pmLigne));
$GLOBALS['RP_PROG_ERR'] = true;
[, $v] = $fr('POST', '/repost/relire', []);
$avm = $v['aVenir']['posts'][0] ?? [];
check('« À venir » : ce post, connu par la file même si Meta refuse la lecture, avec son texte (FR et NL) et le repost prévu', ($avm['source'] ?? '') === 'pm-marque' && ($avm['origine'] ?? '') === 'module'
    && ($avm['prevuLe'] ?? '') === date('Y-m-d H:i:00', $pmQuand) && str_contains((string) ($avm['texte'] ?? ''), 'Nos bûches de Noël') && str_contains((string) ($avm['texte'] ?? ''), 'Onze kerststronken')
    && ($avm['cases']['4']['statut'] ?? '') === 'prog' && ($avm['cases']['5']['statut'] ?? '') === 'val' && ($v['aVenir']['erreur'] ?? '') !== '', json_encode($v['aVenir']));
$GLOBALS['RP_PROG_ERR'] = false;
socSettingPut('repost_avenir', null, false);
Db::exec("UPDATE mar_sa_publication SET prevue_le = NOW() - INTERVAL 1 MINUTE WHERE content_id = 'pm-marque'");
$appels = [];
socRunQueue('pm-marque');
$pmPub = $appelsVers('#^999/photos$#');
check('à l’heure : publié sur la Page de la marque, avec son token, en français et en néerlandais', count($pmPub) === 1 && ($pmPub[0][2]['access_token'] ?? '') === 'PT999'
    && str_contains((string) ($pmPub[0][2]['caption'] ?? ''), 'Nos bûches') && str_contains((string) ($pmPub[0][2]['caption'] ?? ''), 'Onze kerststronken')
    && (socItem('posts', 'pm-marque')['status'] ?? '') === 'Publié' && !$appelsVers('#^(111|222)/#'), json_encode($pmPub));
[, $v] = $fr('GET', '/repost');
check('publié : il quitte « À venir » (le guet le reprendra à sa lecture de la Page)', !in_array('pm-marque', array_column($v['aVenir']['posts'], 'source'), true));
$pm2 = array_replace($pm, ['id' => 'pm-marque-2', 'shops' => ['4'], 'ch' => ['4' => ['fb' => true, 'ig' => true], 'marque' => ['fb' => true, 'ig' => true]]]);
socQueue($pm2);
$pmLignes = array_map(static fn ($r) => $r['shop_id'] . '|' . $r['canal'], Db::rows("SELECT shop_id, canal FROM mar_sa_publication WHERE content_id = 'pm-marque-2' ORDER BY shop_id, canal"));
check('marque et boutique ensemble : la Page de Halle, la Page de la marque, et une seule fois l’Instagram du réseau', $pmLignes === ['4|fb', 'marque|fb', 'marque|ig'], json_encode($pmLignes));
// Un post de la marque qui vise aussi Halle : Halle le reçoit du module ; le repost ne le lui republie pas.
$pm3 = array_replace($pm, ['id' => 'pm-marque-3', 'shops' => ['4'], 'ch' => ['4' => ['fb' => true, 'ig' => false], 'marque' => ['fb' => true, 'ig' => false]]]);
socPostHook(null, $pm3);
[, $v] = $fr('GET', '/repost');
$av3 = array_column($v['aVenir']['posts'], 'cases', 'source')['pm-marque-3'] ?? [];
check('à venir : Halle, visée par le post lui-même, n’attend pas de repost ; Wavre le validera', ($av3['4']['statut'] ?? '') === 'direct' && ($av3['5']['statut'] ?? '') === 'val', json_encode($av3));
Db::exec("UPDATE mar_sa_publication SET prevue_le = NOW() - INTERVAL 1 MINUTE WHERE content_id = 'pm-marque-3'");
socRunQueue('pm-marque-3');
$pm3Meta = (string) (Db::row("SELECT meta_id FROM mar_sa_publication WHERE content_id = 'pm-marque-3' AND shop_id = 'marque'")['meta_id'] ?? '');
$GLOBALS['RP_POSTS'][] = $rpPost(substr($pm3Meta, 4), 0, 'Nos bûches de Noël, en précommande');
$appels = [];
socRepostGuet(true);
check('à sa sortie, le guet le reprend : Wavre à valider, Halle pas repostée (elle l’a déjà)', $pm3Meta !== '' && (socRepostLigne($pm3Meta)['statut'] ?? '') === 'reposte'
    && array_column(Db::rows('SELECT shop_id FROM mar_sa_repost_cible WHERE source_id = ?', [$pm3Meta]), 'shop_id') === ['5'] && !$appelsVers('#^111/#'), $pm3Meta);
[, $v] = $fr('GET', '/repost');
$c3 = array_column($v['lignes'], 'cases', 'source')[$pm3Meta] ?? [];
check('écran : la case de Halle dit « par le post »', ($c3['4']['statut'] ?? '') === 'direct' && ($c3['5']['statut'] ?? '') === 'val', json_encode($c3));
$GLOBALS['RP_POSTS'] = array_values(array_filter($GLOBALS['RP_POSTS'], static fn ($x) => $x['id'] !== $pm3Meta));
$rp3 = socRepostLigne($pm3Meta);
Db::exec('DELETE FROM mar_sa_repost_cible WHERE source_id = ?', [$pm3Meta]); Db::exec('DELETE FROM mar_sa_repost WHERE source_id = ?', [$pm3Meta]);
if ($rp3 !== null) { Db::exec('DELETE FROM mar_sa_publication WHERE content_id = ?', [$rp3['content_id']]); socItemDelete('posts', (string) $rp3['content_id']); }
foreach (['pm-marque', 'pm-marque-2', 'pm-marque-3'] as $x) { Db::exec('DELETE FROM mar_sa_publication WHERE content_id = ?', [$x]); socItemDelete('posts', $x); }

// Échec chez Meta, alerte, relance.
$restreinte['111'] = true;
$GLOBALS['RP_POSTS'][] = $rpPost('p4', 5, 'Biscuits d’Halloween');
socRepostGuet(true);
[, $v] = $fr('GET', '/repost');
check('Page restreinte : échec, alerte par boutique avec le motif de Meta', $v['chiffres']['echecs'] === 1 && ($v['alertes'][0]['shop'] ?? '') === '4' && str_contains((string) ($v['alertes'][0]['motif'] ?? ''), '368'), json_encode($v['alertes']));
unset($restreinte['111']);
$appels = [];
[$code, $v] = $fr('POST', '/repost/relancer', []);
check('« Relancer » : les échecs repartent, publiés', $code === 200 && $v['relances'] === 1 && $v['chiffres']['echecs'] === 0 && count($appelsVers('#^111/feed$#')) === 1);

// Reposter malgré tout : un refus, une exclusion.
$appels = [];
[$code] = $fr('POST', '/repost/forcer', ['source' => '999_p3', 'shop' => '5']);
check('reposter malgré le refus : publié sur la Page de Wavre', $code === 200 && count($appelsVers('#^222/feed$#')) === 1
    && Db::row("SELECT etat FROM mar_sa_repost_cible WHERE source_id = '999_p3' AND shop_id = '5'")['etat'] === 'force');
[$code] = $fr('POST', '/repost/forcer', ['source' => '999_p3', 'shop' => '5']);
check('une boutique qui reprend déjà : 409', $code === 409);
$appels = [];
[$code] = $fr('POST', '/repost/forcer', ['source' => '999_p2']);
check('publication exclue reprise : Halle tout de suite, Wavre à valider', $code === 200 && (socRepostLigne('999_p2')['statut'] ?? '') === 'reposte'
    && count($appelsVers('#^111/feed$#')) === 1 && Db::row("SELECT etat FROM mar_sa_repost_cible WHERE source_id = '999_p2' AND shop_id = '5'")['etat'] === 'a_valider');

// Validation échue : publiée quand même (réglage du moment).
Db::exec("UPDATE mar_sa_repost_cible SET limite_le = NOW() - INTERVAL 1 MINUTE WHERE source_id = '999_p2' AND shop_id = '5'");
$appels = [];
socRepostGuet(true);
check('sans réponse dans le délai : publié quand même', Db::row("SELECT etat FROM mar_sa_repost_cible WHERE source_id = '999_p2' AND shop_id = '5'")['etat'] === 'sans_reponse'
    && count($appelsVers('#^222/feed$#')) === 1);

// Copie : le visuel et le texte de la marque, puis celui de la boutique.
socRepostConfigPut(['mode' => 'copie', 'boutiques' => ['5' => ['on' => false]]]);
$GLOBALS['RP_POSTS'][] = $rpPost('p5', 2, 'Tarte aux pommes du week-end');
$appels = [];
socRepostGuet(true);
$ph = $appelsVers('#^111/photos$#');
check('copie : la photo de la marque et son texte, puis celui de la boutique ; Wavre décochée ne reçoit rien', count($ph) === 1 && ($ph[0][2]['url'] ?? '') === 'https://scontent.fb/p5.jpg'
    && ($ph[0][2]['caption'] ?? '') === "Tarte aux pommes du week-end\n\nChez nous à Halle" && !$appelsVers('#^222/#'), json_encode($ph));

// Retirer des Pages des boutiques.
$appels = []; $GLOBALS['SUPPRIMES'] = [];
[$code, $v] = $fr('POST', '/repost/retirer', ['source' => '999_p5']);
check('retirer : supprimé de la Page de Halle et du calendrier', $code === 200 && ($v['retrait']['ok'] ?? false) && count($GLOBALS['SUPPRIMES']) === 1
    && socItem('posts', socRepostPostId('999_p5')) === null && (socRepostLigne('999_p5')['statut'] ?? '') === 'retire');
[$code, $v] = $fr('POST', '/repost/reglage', ['actif' => false]);
check('mise en pause depuis l’écran', $code === 200 && !$v['reglage']['actif']);
check('journal : chaque geste du repost tracé', (int) Db::row("SELECT COUNT(*) n FROM mar_sa_activite WHERE quoi = 'Repost'")['n'] >= 8);

// Remise en état pour la suite.
Meta::$transport = $rpTransportAvant; Meta::reset();
socShopPut('marque', ['ids' => $rpMarqueAvant]);
socSettingPut('instagram_unique', $rpIgAvant, false);
sfReglesPut($rpRegAvant);
foreach (Db::rows('SELECT content_id FROM mar_sa_repost') as $r) { Db::exec('DELETE FROM mar_sa_publication WHERE content_id = ?', [$r['content_id']]); socItemDelete('posts', (string) $r['content_id']); }
Db::exec('DELETE FROM mar_sa_repost'); Db::exec('DELETE FROM mar_sa_repost_cible');
socSettingPut('repost', null, false); socSettingPut('repost_guet', null, false); socSettingPut('repost_avenir', null, false);

echo "API HTTP (routeur)\n";
[$code, $b] = socRoute('GET', '/state');
check('GET /state', $code === 200 && $b['mode'] === 'live' && count($b['shops']) === 2);
check('GET /state ne contient aucune clé', !str_contains(json_encode($b), 'TOK-DB') && !str_contains(json_encode($b), 'SECRET'));
check('journal : activité tracée, miroir dans le journal du cockpit', count($b['activity']) > 3 && (int) Db::row("SELECT COUNT(*) n FROM ceo_journal_entry WHERE kind = 'Social & Ads'")['n'] > 3);
[$code, $b] = (static function () { try { return socRoute('GET', '/inconnue'); } catch (HttpError $e) { return [$e->status, null]; } })();
check('route inconnue → 404', $code === 404);

echo "Médiathèque commune (module Marketing, par le jeton de service)\n";
$mmAppels = [];
$mmReponse = static fn (int $code, array $j): array => [$code, (string) json_encode($j)];
MarketingMedia::$transport = static function (string $method, string $url, array $headers, ?string $body) use (&$mmAppels, $mmReponse): array {
    $mmAppels[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'body' => $body];
    $chemin = (string) parse_url($url, PHP_URL_PATH);
    if ($method === 'POST' && str_ends_with($chemin, '/media-assets')) {
        if ($body !== null && str_starts_with($body, '<?php')) {
            return $mmReponse(422, ['success' => false, 'error' => ['code' => 'VALIDATION_FAILED', 'message' => 'Dépôt refusé.', 'details' => [['field' => 'content', 'message' => 'Format non reconnu.']]]]);
        }
        return $mmReponse(201, ['success' => true, 'data' => ['id' => '7', 'kind' => str_contains(implode("\n", $headers), 'video/') ? 'video' : 'image', 'thumbnailUrl' => null, 'name' => 'Vitrine'], 'meta' => ['duplicate' => false]]);
    }
    if ($method === 'PUT' && str_ends_with($chemin, '/media-assets/7/thumbnail')) {
        return $mmReponse(200, ['success' => true, 'data' => ['id' => '7', 'kind' => 'video', 'thumbnailUrl' => 'https://h/marketing/uploads/media/x.thumb.jpg']]);
    }
    if ($method === 'GET' && str_ends_with($chemin, '/media-assets')) {
        return $mmReponse(200, ['success' => true, 'data' => [], 'meta' => ['pagination' => ['page' => 1, 'perPage' => 25, 'total' => 0, 'totalPages' => 0]]]);
    }
    return $mmReponse(404, ['success' => false, 'error' => ['code' => 'RESOURCE_NOT_FOUND', 'message' => 'Fichier introuvable dans la médiathèque.', 'details' => []]]);
};
$mmRoute = static function (string $method, string $path, array $b = [], array $get = []): array {
    $GLOBALS['SOC_BODY'] = $b; $_GET = $get;
    try { return socRoute($method, $path); } catch (HttpError $e) { return [$e->status, ['error' => $e->getMessage()]]; }
    finally { unset($GLOBALS['SOC_BODY']); $_GET = []; }
};
$mmJeton = $tmp . '/service-token';
socSettingPut('marketing_service_token_file', $mmJeton);
@unlink($mmJeton);
[$code, $r] = $mmRoute('GET', '/mediatheque');
check('médiathèque sans jeton de service : 503 dit, aucun appel', $code === 503 && str_contains((string) $r['error'], 'jeton') && $mmAppels === []);

file_put_contents($mmJeton, str_repeat('j', 40));
socSettingPut('url_publique', 'https://atelier.example.test/social/');
[$code, $r] = $mmRoute('GET', '/mediatheque', [], ['page' => '2', 'perPage' => '50', 'filter' => ['kind' => ['eq' => 'image']], 'jeton' => 'pirate']);
$appel = $mmAppels[0] ?? [];
parse_str((string) parse_url((string) ($appel['url'] ?? ''), PHP_URL_QUERY), $mmQuery);
check('liste : relayée au Marketing du serveur avec le jeton, filtres transmis, paramètres étrangers retenus',
    $code === 200 && str_starts_with((string) ($appel['url'] ?? ''), 'http://127.0.0.1/marketing/api/v1/marketing/media-assets?')
        && in_array('X-Marketing-Service: ' . str_repeat('j', 40), $appel['headers'] ?? [], true)
        && in_array('X-Forwarded-Host: atelier.example.test', $appel['headers'] ?? [], true) && in_array('X-Forwarded-Proto: https', $appel['headers'] ?? [], true)
        && ($mmQuery['filter']['kind']['eq'] ?? '') === 'image' && ($mmQuery['page'] ?? '') === '2' && !isset($mmQuery['jeton']),
    json_encode($appel['url'] ?? null));

$mmAppels = [];
$png = base64_encode("\x89PNG\r\n\x1a\nPAYLOAD");
[$code, $r] = $mmRoute('POST', '/mediatheque', ['content' => 'data:image/png;base64,' . $png, 'name' => 'Vitrine', 'category' => 'ambiance-boutique', 'cutout' => true, 'path' => '/etc']);
$appel = $mmAppels[0] ?? [];
parse_str((string) parse_url((string) ($appel['url'] ?? ''), PHP_URL_QUERY), $mmQuery);
check('dépôt : le fichier part en corps brut (sans base64), type image/png, classements en query, source social',
    $code === 201 && ($appel['method'] ?? '') === 'POST' && ($appel['body'] ?? '') === "\x89PNG\r\n\x1a\nPAYLOAD"
        && in_array('Content-Type: image/png', $appel['headers'] ?? [], true)
        && ($mmQuery['source'] ?? '') === 'social' && ($mmQuery['category'] ?? '') === 'ambiance-boutique' && ($mmQuery['cutout'] ?? '') === 'true' && !isset($mmQuery['path']),
    json_encode([$code, $mmQuery]));

$mmAppels = [];
[$code, $r] = $mmRoute('POST', '/mediatheque', ['content' => 'data:video/mp4;base64,' . base64_encode('ftypmp42....'), 'poster' => 'data:image/jpeg;base64,' . base64_encode("\xFF\xD8\xFFposter")]);
check('dépôt d\'une vidéo : sa couverture suit (PUT …/thumbnail, image en corps brut)',
    $code === 201 && count($mmAppels) === 2 && ($mmAppels[1]['method'] ?? '') === 'PUT' && ($mmAppels[1]['body'] ?? '') === "\xFF\xD8\xFFposter"
        && ($r['data']['thumbnailUrl'] ?? '') !== '');

$mmAppels = [];
$GLOBALS['SOC_RAW'] = "\xFF\xD8\xFForiginal-pleine-definition"; $GLOBALS['SOC_RAW_TYPE'] = 'image/jpeg';
[$code, $r] = $mmRoute('POST', '/mediatheque', [], ['name' => 'Bûche', 'season' => 'noel', 'jeton' => 'x']);
$appel = $mmAppels[0] ?? [];
parse_str((string) parse_url((string) ($appel['url'] ?? ''), PHP_URL_QUERY), $mmQuery);
check('dépôt en corps brut (l\'original, sans réduction) : relayé octet pour octet, classements de la query',
    $code === 201 && ($appel['body'] ?? '') === "\xFF\xD8\xFForiginal-pleine-definition" && in_array('Content-Type: image/jpeg', $appel['headers'] ?? [], true)
        && ($mmQuery['name'] ?? '') === 'Bûche' && ($mmQuery['season'] ?? '') === 'noel' && !isset($mmQuery['jeton']),
    json_encode([$code, $mmQuery]));
$mmAppels = [];
$GLOBALS['SOC_RAW'] = "\xFF\xD8\xFFposter"; $GLOBALS['SOC_RAW_TYPE'] = 'image/jpeg';
[$code] = $mmRoute('PUT', '/mediatheque/7/couverture');
$GLOBALS['SOC_RAW_TYPE'] = 'text/html';
[$codeRefus] = $mmRoute('PUT', '/mediatheque/7/couverture');
unset($GLOBALS['SOC_RAW'], $GLOBALS['SOC_RAW_TYPE']);
check('couverture d\'une vidéo en corps brut ; un autre type que JPEG, PNG ou WebP refusé (422)',
    $code === 200 && ($mmAppels[0]['method'] ?? '') === 'PUT' && ($mmAppels[0]['body'] ?? '') === "\xFF\xD8\xFFposter" && $codeRefus === 422);

[$code, $r] = $mmRoute('POST', '/mediatheque', ['content' => 'data:image/png;base64,' . base64_encode('<?php echo 1;')]);
check('un refus du Marketing remonte avec son statut et son explication', $code === 422 && str_contains((string) $r['error'], 'Format non reconnu'), json_encode([$code, $r]));
[$code] = $mmRoute('POST', '/mediatheque', ['content' => 'pas un fichier']);
check('dépôt sans data: refusé avant tout appel (422)', $code === 422);
[$code, $r] = $mmRoute('DELETE', '/mediatheque/999');
check('fichier inconnu : 404 remonté', $code === 404 && str_contains((string) $r['error'], 'introuvable'));
[$code] = $mmRoute('DELETE', '/mediatheque/../../etc');
check('identifiant hors forme : route inconnue (404), rien relayé', $code === 404);
MarketingMedia::$transport = null;
socSettingPut('url_publique', '');
@unlink($mmJeton);

echo "Troop, l'assistant du PDG : posts Facebook au jeton de service\n";
// 29/11/2026, Sam : « tu dois pouvoir me créer des posts Facebook, me montrer ce que ça donne, et quand je te demande de les
// poster, tu me les postes ». Brouillon d'abord (rien ne part), aperçu Page par Page, publication à la demande.
$_SERVER['HTTP_X_SERVICE_TOKEN'] = 'faux';
[$code] = $fr('GET', '/integration/pages');
check('Troop : sans le bon jeton de service, 401', $code === 401);
$_SERVER['HTTP_X_SERVICE_TOKEN'] = 'JETON-SERVICE-TEST';
[$code, $b] = $fr('GET', '/integration/pages');
$pgs = array_column($b['pages'] ?? [], null, 'id');
check('Troop : les Pages (la marque d’abord, puis les boutiques du réseau), Page Facebook reliée ou non', $code === 200 && ($b['pages'][0]['id'] ?? '') === 'marque'
    && ($pgs['4']['nom'] ?? '') === 'Halle' && ($pgs['4']['facebook'] ?? null) === true && !isset($pgs['old']), json_encode($b));
$appelsAvant = count($appels);
[$code, $b] = $fr('POST', '/integration/posts', ['texte' => '']);
check('Troop : un post sans texte est refusé (422)', $code === 422);
[$code, $b] = $fr('POST', '/integration/posts', ['texte' => 'x', 'pages' => ['999']]);
check('Troop : une Page inconnue est refusée (422)', $code === 422 && str_contains((string) $b['error'], 'inconnue'));
[$code, $b] = $fr('POST', '/integration/posts', ['texte' => 'x', 'image' => 'http://pas-https.example/a.jpg', 'pages' => ['4']]);
check('Troop : une image hors https est refusée (422)', $code === 422);
[$code, $b] = $fr('POST', '/integration/posts', ['texte' => "Nouvelle brioche à {ville} !", 'image' => 'https://cdn.example/brioche.jpg', 'pages' => ['4']]);
$tid = (string) ($b['post']['id'] ?? '');
check('Troop : brouillon créé, RIEN publié chez Meta, rien en file', $code === 201 && str_starts_with($tid, 'troop-') && $b['post']['statut'] === 'Brouillon'
    && count($appels) === $appelsAvant && !Db::rows("SELECT id FROM mar_sa_publication WHERE content_id = ?", [$tid]), json_encode($b));
check('Troop : l’aperçu dit le message tel que la Page le publiera (variables remplies) et l’image', ($b['apercu']['pages'][0]['nom'] ?? '') === 'Halle'
    && str_contains((string) ($b['apercu']['pages'][0]['message'] ?? ''), 'Nouvelle brioche à Halle') && ($b['apercu']['images'][0] ?? '') === 'https://cdn.example/brioche.jpg', json_encode($b['apercu'] ?? null));
$pc = socItem('posts', $tid);
check('Troop : le brouillon est dans le calendrier Social comme les autres (Facebook seul, sur Halle)', $pc !== null && $pc['shops'] === ['4'] && $pc['ch']['4'] === ['fb' => true, 'ig' => false] && empty($pc['marque']));
[$code, $b] = $fr('POST', "/integration/posts/$tid/publier");
$photos = array_values(array_filter(array_slice($appels, $appelsAvant), static fn ($a) => $a[0] === 'POST' && $a[1] === '111/photos'));
check('Troop : publié à la demande, sur la Page de Halle, avec la photo et le message', $code === 200 && $b['post']['statut'] === 'Publié' && $b['publiees'] === ['4']
    && count($photos) === 1 && ($photos[0][2]['url'] ?? '') === 'https://cdn.example/brioche.jpg' && str_contains((string) ($photos[0][2]['caption'] ?? ''), 'Nouvelle brioche à Halle'), json_encode([$b, $photos]));
$n1 = count($appels);
[$code, $b] = $fr('POST', "/integration/posts/$tid/publier");
check('Troop : publier deux fois ne republie pas', $code === 200 && $b['post']['statut'] === 'Publié' && count($appels) === $n1);
[$code, $b] = $fr('GET', "/integration/posts/$tid");
check('Troop : il relit où en est le post', $code === 200 && $b['post']['statut'] === 'Publié' && !empty($b['post']['publieLe']));
// Le visuel composé par Troop au design system, rendu en PNG : envoyé en data:, écrit sous uploads/ comme ceux du studio.
$png = imagecreatetruecolor(120, 150); imagefill($png, 0, 0, imagecolorallocate($png, 141, 29, 44)); ob_start(); imagepng($png); $pngBin = (string) ob_get_clean();
[$code, $b] = $fr('POST', '/integration/posts', ['texte' => 'Fermé lundi', 'image' => 'data:image/png;base64,' . base64_encode($pngBin), 'pages' => ['4']]);
$pv = socItem('posts', (string) ($b['post']['id'] ?? ''));
check('Troop : son visuel rendu (PNG data:) est écrit sous uploads/, le post garde le chemin', $code === 201 && str_starts_with((string) ($pv['img'] ?? ''), 'uploads/') && str_ends_with((string) $pv['img'], '.png')
    && is_file(getenv('SOCIAL_UPLOADS_DIR') . '/' . substr((string) $pv['img'], strlen('uploads/'))) && str_ends_with((string) ($b['apercu']['images'][0] ?? ''), '.png'), json_encode([$code, $b]));
[$code] = $fr('POST', '/integration/posts', ['texte' => 'x', 'image' => 'data:image/svg+xml;base64,' . base64_encode(str_repeat('<svg/>', 60)), 'pages' => ['4']]);
check('Troop : un visuel qui n’est ni PNG ni JPEG est refusé (422)', $code === 422);
socItemPut('posts', ['id' => 'autre-1', 'status' => 'Brouillon', 'title' => 'pas de Troop']);
[$code] = $fr('POST', '/integration/posts/autre-1/publier');
check('Troop : il ne publie que ses propres posts (troop-…)', $code === 404);
// 03/12/2026 (« ça doit être le Trooper ») : il programme, et il connaît la langue de chaque Page.
[$code, $b] = $fr('GET', '/integration/pages');
$pgs = array_column($b['pages'] ?? [], null, 'id');
check('Troop : chaque Page dit ses langues', $code === 200 && is_array($pgs['4']['langues'] ?? null) && $pgs['4']['langues'] !== [] && is_array($pgs['marque']['langues'] ?? null), json_encode($pgs['4'] ?? null));
[$code, $b] = $fr('POST', '/integration/posts', ['texte' => 'Fermé lundi 30', 'texteNl' => 'Gesloten maandag 30', 'pages' => ['4']]);
$pid = (string) ($b['post']['id'] ?? '');
$n2 = count($appels);
[$code] = $fr('POST', "/integration/posts/$pid/programmer", ['date' => date('Y-m-d', time() - 86400), 'heure' => '19:00']);
check('Troop : programmer dans le passé est refusé (422)', $code === 422);
[$code] = $fr('POST', "/integration/posts/$pid/programmer", ['date' => '2026-02-30', 'heure' => '19:00']);
check('Troop : une date qui n’existe pas est refusée (422)', $code === 422);
[$code] = $fr('POST', "/integration/posts/$pid/programmer", ['date' => date('Y-m-d', time() + 86400), 'heure' => '25:00']);
check('Troop : une heure hors forme est refusée (422)', $code === 422);
$demain = date('Y-m-d', time() + 86400);
[$code, $b] = $fr('POST', "/integration/posts/$pid/programmer", ['date' => $demain, 'heure' => '19:00']);
$file = Db::rows("SELECT shop_id, canal, prevue_le, statut FROM mar_sa_publication WHERE content_id = ?", [$pid]);
check('Troop : programmé à l’heure dite, en file (Halle, Facebook), RIEN publié maintenant', $code === 200 && $b['post']['statut'] === 'Programmé'
    && $b['post']['programmeLe'] === "$demain 19:00" && count($appels) === $n2
    && count($file) === 1 && $file[0]['shop_id'] === '4' && $file[0]['canal'] === 'fb' && $file[0]['prevue_le'] === "$demain 19:00:00" && $file[0]['statut'] === 'attente', json_encode([$code, $b, $file]));
[$code, $b] = $fr('POST', "/integration/posts/$pid/programmer", ['date' => $demain, 'heure' => '18:30']);
$file = Db::rows("SELECT prevue_le FROM mar_sa_publication WHERE content_id = ?", [$pid]);
check('Troop : reprogrammer change l’heure, une seule ligne en file', $code === 200 && count($file) === 1 && $file[0]['prevue_le'] === "$demain 18:30:00", json_encode($file));
[$code] = $fr('POST', "/integration/posts/$tid/programmer", ['date' => $demain, 'heure' => '19:00']);
check('Troop : un post déjà publié ne se programme plus (409)', $code === 409);
[$code] = $fr('POST', '/integration/posts/autre-1/programmer', ['date' => $demain, 'heure' => '19:00']);
check('Troop : il ne programme que ses propres posts (troop-…)', $code === 404);
echo "Troop : posts depuis les modèles de « Créer un post », visuel dessiné par le serveur (04/12/2026)\n";
// Sam : « l'agent community manager de Trooper peut-il créer des posts avec les modèles de “Créer un post” ? », puis
// « faire dessiner les styles des modèles par le serveur, en SVG » et « ajouter un champ modele à POST /integration/posts ».
// Le dessin du serveur (src/visuel.php) : les mêmes réglages et la même mise en page que le canevas de l'espace franchisé.
$tplsF = array_column(sfModelesDefaut(), null, 'id');
$vR = socVisReglages($tplsF['fp-remise'], ['product' => ['name' => 'Cookie chocolat', 'nameNl' => 'Chocoladekoek', 'price' => '2,80'], 'discount' => 20, 'from' => '2026-12-07', 'to' => '2026-12-13'], 'fr', null);
check('visuel serveur : les réglages du modèle « Promotion en % » (mention et période, titre, prix, remise, style figé)', $vR['style'] === 'ruby' && $vR['eyebrow'] === 'Promotion · du 07/12 au 13/12'
    && $vR['title'] === 'Cookie chocolat' && $vR['price'] === '2,80' && $vR['promo'] === '-20%' && $vR['promoSub'] === 'de remise' && $vR['unit'] === 'La pièce' && $vR['showPhrase'] === false, json_encode($vR));
$vNl = socVisReglages($tplsF['fp-offre'], ['product' => ['name' => 'Cookie chocolat', 'nameNl' => 'Chocoladekoek', 'price' => '2,80'], 'offer' => '4+1', 'from' => '2026-12-07', 'to' => '2026-12-13'], 'nl', null);
check('visuel serveur : en néerlandais pour une Page flamande (nom du produit, mention, unité, offre)', $vNl['title'] === 'Chocoladekoek' && $vNl['eyebrow'] === 'Speciale actie · van 07/12 tot 13/12'
    && $vNl['unit'] === 'Per stuk' && $vNl['promo'] === '4+1' && $vNl['promoSub'] === 'actie', json_encode($vNl));
$svgR = socVisSvg($vR, null, null);
$xR = @simplexml_load_string($svgR);
check('visuel serveur : un SVG bien formé au format carré, aux textes du modèle (capitales, prix en €, remise) et aux polices de la marque', $xR !== false
    && str_contains($svgR, 'viewBox="0 0 1080 1080"') && str_contains($svgR, '>COOKIE CHOCOLAT<') && str_contains($svgR, '>2,80 €<') && str_contains($svgR, '>-20%<')
    && str_contains($svgR, '>PROMOTION · DU 07/12 AU 13/12<') && str_contains($svgR, 'font-family="GC VANK"') && str_contains($svgR, 'font-family="Gotham Medium"') && str_contains($svgR, 'fill="#8D1D2C"'));
check('visuel serveur : la largeur d’un texte vient du fichier de police (plus de lettres, plus large ; espacement compté)', socVisLargeur('display', 84, 'COOK') > 0
    && socVisLargeur('display', 84, 'COOKIE') > socVisLargeur('display', 84, 'COOK') && abs(socVisLargeur('sans', 28, 'AB', 3) - socVisLargeur('sans', 28, 'AB') - 6) < 0.001);
$lgs = socVisLignes('display', 84, str_repeat('GALETTE FRANGIPANE ', 8), 952, 2);
check('visuel serveur : un titre trop long tient en 2 lignes, la dernière finie par « … »', count($lgs) === 2 && str_ends_with($lgs[1], '…') && socVisLargeur('display', 84, $lgs[1]) <= 952, json_encode($lgs));
$jpg = socVisModele($vR + [], socVisImage('img/illus/products/cookies.png'));
$dim = getimagesizefromstring((string) base64_decode(substr($jpg, (int) strpos($jpg, ',') + 1)));
check('visuel serveur : rendu en image (rsvg-convert) à la taille du format, en JPEG comme le canevas', str_starts_with($jpg, 'data:image/jpeg;base64,') && $dim !== false && $dim[0] === 1080 && $dim[1] === 1080, json_encode($dim));
foreach (['http://cdn.example/a.png', 'https://127.0.0.1/a.png', 'https://10.1.2.3/a.png', 'https://localhost/a.png', 'https://[::1]/a.png', 'img/../../src/api.php', 'file:///etc/passwd'] as $mauvaise) {
    $refus = null; try { socVisImage($mauvaise); } catch (HttpError $e) { $refus = $e->status; }
    check("visuel serveur : photo refusée ($mauvaise)", $refus === 422, (string) $refus);
}

echo "Les posts de l'Assistant IA au dessin de Trooper (4:5, src/visuel_affiche.php)\n";
$vaPng = static function (callable $peindre, int $w = 200, int $h = 150): string {
    $im = imagecreatetruecolor($w, $h); $peindre($im, $w, $h);
    ob_start(); imagepng($im); $b = (string) ob_get_clean(); imagedestroy($im); return $b;
};
$vaAlpha = static function (array $img, int $x, int $y): int {
    $im = imagecreatefromstring((string) base64_decode(substr($img['data'], (int) strpos($img['data'], ',') + 1)));
    return (imagecolorat($im, $x, $y) >> 24) & 127;
};
$vaUni = socVisImagePrete($vaPng(static function ($im, $w, $h) { imagefill($im, 0, 0, imagecolorallocate($im, 231, 231, 229)); imagefilledrectangle($im, 60, 40, 140, 110, imagecolorallocate($im, 120, 60, 30)); }));
$vaDet = socVaDetourer($vaUni);
check('détourage : le fond uni d’une photo du webshop devient transparent, le produit reste opaque (PNG)', $vaDet !== null && str_starts_with($vaDet['data'], 'data:image/png;base64,')
    && $vaAlpha($vaDet, 3, 3) === 127 && $vaAlpha($vaDet, 196, 146) === 127 && $vaAlpha($vaDet, 100, 75) === 0, json_encode($vaDet ? [$vaAlpha($vaDet, 3, 3), $vaAlpha($vaDet, 100, 75)] : null));
$vaDecor = socVisImagePrete($vaPng(static function ($im, $w, $h) { for ($x = 0; $x < $w; $x++) { imageline($im, $x, 0, $x, $h, imagecolorallocate($im, (int) ($x * 1.2), 90, 200 - (int) ($x * 0.8))); } }));
check('détourage : une photo sans fond uni (un décor) n’est pas détourée ; une image déjà transparente passe telle quelle', socVaDetourer($vaDecor) === null && socVaDetourer($vaDet) === $vaDet);
// Un produit dont une partie a presque la couleur du fond (la crème d'une bûche) : seule la part reliée aux bords part.
$vaTrou = socVisImagePrete($vaPng(static function ($im, $w, $h) { imagefill($im, 0, 0, imagecolorallocate($im, 231, 231, 229)); imagefilledrectangle($im, 50, 30, 150, 120, imagecolorallocate($im, 120, 60, 30)); imagefilledrectangle($im, 80, 55, 120, 95, imagecolorallocate($im, 236, 236, 232)); }));
$vaTrouD = socVaDetourer($vaTrou);
check('détourage : seul le fond relié aux bords devient transparent ; le clair d’un produit (proche du fond) reste opaque, il ne se voit pas percé sur Ruby ni Noir',
    $vaTrouD !== null && $vaAlpha($vaTrouD, 3, 3) === 127 && $vaAlpha($vaTrouD, 100, 75) === 0 && $vaAlpha($vaTrouD, 60, 40) === 0, json_encode($vaTrouD ? [$vaAlpha($vaTrouD, 3, 3), $vaAlpha($vaTrouD, 100, 75)] : null));
check('les quatre fonds d’un post : une liste fermée (un autre nom est le Crème)', array_keys(SOC_VA_FONDS) === ['creme', 'ruby', 'abricot', 'noir']
    && socVaFond('noir') === 'noir' && socVaFond('rouge') === 'creme' && socVaFond(null) === 'creme' && socVaFond(['ruby']) === 'creme');
check('l’heure qu’une phrase cite (deux au plus), jamais un prix ni une offre', socVaHeures('samedi dès 11 h, puis de 14h30 à 16 h') === ['11:00', '14:30']
    && socVaHeures('2,80 € la pièce, 4+1, -20 %') === [] && socVaHeures('Proeverij om 10u') === ['10:00'], json_encode(socVaHeures('samedi dès 11 h, puis de 14h30 à 16 h')));
check('la période en toutes lettres (le mois une fois dans un même mois) ; en néerlandais', socVaPeriode('2026-12-14', '2026-12-20', 'fr') === 'Du lundi 14 au dimanche 20 décembre'
    && socVaPeriode('2026-12-28', '2027-01-03', 'nl') === 'Van maandag 28 december tot zondag 3 januari' && socVaPeriode('2026-12-15', '2026-12-15', 'fr') === 'Le mardi 15 décembre' && socVaPeriode(null, '2026-12-15', 'fr') === '',
    socVaPeriode('2026-12-28', '2027-01-03', 'nl'));
$vaShop = ['id' => '4', 'name' => 'Halle', 'address' => 'Basiliekstraat 12, 1500 Halle', 'phone' => '02 356 00 00', 'hours' => '', 'hoursNl' => 'van 7 u tot 18 u', 'langs' => ['nl', 'fr']];
$vaCookie = ['id' => 'p1', 'name' => 'Cookie chocolat', 'nameNl' => 'Chocoladekoek', 'price' => '2,80'];
$vaR = socVaDonnees($vaShop, $tplsF['fp-remise'], $vaCookie, ['remise' => 20, 'du' => '2026-12-07', 'au' => '2026-12-13'], 'fr');
$vaO = socVaDonnees($vaShop, $tplsF['fp-offre'], $vaCookie, ['offre' => '1 acheté = 1 offert', 'du' => '2026-12-07', 'au' => '2026-12-13'], 'nl');
$vaP = socVaDonnees($vaShop, $tplsF['fp-produit'], $vaCookie, [], 'fr');
$vaPn = socVaDonnees($vaShop, $tplsF['fp-produit'], $vaCookie, [], 'nl');
check('ce que le post dit vient du serveur : la remise et son prix calculé, l’offre (dite en néerlandais en Flandre), le prix, la période, les horaires de la boutique',
    $vaR['pastille'] === '-20 %' && $vaR['sous'] === '2,24 € au lieu de 2,80 €' && $vaR['bandeau'] === 'Du lundi 7 au dimanche 13 décembre' && $vaR['titre'] === 'Cookie chocolat' && $vaR['accroche'] === 'Promotion'
    && $vaO['pastille'] === '1 gekocht = 1 gratis' && $vaO['sous'] === '2,80 € per stuk' && $vaO['titre'] === 'Chocoladekoek' && $vaO['accroche'] === 'Speciale actie'
    && $vaP['pastille'] === '2,80 €' && $vaP['bandeau'] === 'En vitrine' && $vaPn['bandeau'] === 'In de etalage · Open van 7 u tot 18 u', json_encode([$vaR, $vaO['pastille'], $vaP['bandeau'], $vaPn['bandeau']]));
$vaSvg = socVaSvg($vaR + ['produit' => socVisImage('img/illus/products/cookies.png'), 'produitDetoure' => true], socVisLogo('epure'));
check('le SVG : 1080 × 1350, cadre et pastille Ruby, titre en Vank, accroche manuscrite, pied à l’adresse de la boutique et son téléphone, aucune variable laissée',
    str_contains($vaSvg, 'viewBox="0 0 1080 1350"') && str_contains($vaSvg, 'stroke="#8D1D2C"') && str_contains($vaSvg, 'GC VANK') && str_contains($vaSvg, 'Playwrite DE VA Light')
    && str_contains($vaSvg, '>COOKIE CHOCOLAT<') && str_contains($vaSvg, '>-20 %<') && str_contains($vaSvg, 'Basiliekstraat 12 · 1500 Halle') && str_contains($vaSvg, '02 356 00 00')
    && str_contains($vaSvg, '>HALLE<') && !preg_match('/\{[a-z_]+\}/', $vaSvg));
$vaNoir = socVaSvg($vaR + ['produit' => socVisImage('img/illus/products/cookies.png'), 'produitDetoure' => true], socVaLogo('noir'), 'noir');
$vaRubyEv = socVaSvg(socVaDonnees($vaShop, $tplsF['fp-evenement'], null, ['phrase' => 'Dégustation samedi à 11 h'], 'fr') + ['decor' => socVisImage('img/illus/products/cookies.png')], socVaLogo('ruby'), 'ruby');
check('un fond Noir : le fond Encre, l’accent Abricot (cadre, titre, pastille), le bandeau Ruby ; Ruby : la façade d’un événement teintée Crème ; Crème sans filtre',
    str_contains($vaNoir, '<rect class="va-fond" width="1080" height="1350" fill="#232220"/>') && str_contains($vaNoir, 'stroke="#F2C9A0"') && !str_contains($vaNoir, 'stroke="#8D1D2C"')
    && str_contains($vaNoir, 'fill="#F2C9A0">COOKIE CHOCOLAT<') && str_contains($vaNoir, 'rx="10" fill="#8D1D2C"') && !str_contains($vaNoir, 'va-teinte')
    && str_contains($vaRubyEv, 'fill="#8D1D2C"/>') && str_contains($vaRubyEv, '<feFlood flood-color="#F5EFE4"/>') && str_contains($vaRubyEv, 'filter="url(#va-teinte)"')
    && !str_contains($vaSvg, 'va-teinte') && socVaLogo('ruby') !== null && socVaLogo('ruby') !== socVaLogo('creme'));
$vaTrait = socVaSvg($vaR + ['produit' => socVisImage('img/illus/products/cookies.png'), 'produitDetoure' => true, 'produitTrait' => true], socVaLogo('ruby'), 'ruby');
$vaPhotoRuby = socVaSvg($vaR + ['produit' => socVisImage('img/illus/products/cookies.png'), 'produitDetoure' => true, 'produitTrait' => false], socVaLogo('ruby'), 'ruby');
$vaTraitCreme = socVaSvg($vaR + ['produit' => socVisImage('img/illus/products/cookies.png'), 'produitDetoure' => true, 'produitTrait' => true], socVaLogo('creme'), 'creme');
check('une illustration du catalogue (au trait) prend la couleur claire d’un fond foncé ; une photo détourée garde ses couleurs ; sur Crème, pas de filtre',
    str_contains($vaTrait, 'filter="url(#va-teinte-p)"') && str_contains($vaTrait, '<filter id="va-teinte-p"><feFlood flood-color="#F5EFE4"/>')
    && !str_contains($vaPhotoRuby, 'va-teinte') && !str_contains($vaTraitCreme, 'va-teinte'));
// Les quatre mises en page ajoutées le 11/12/2026 (maquette posts-modeles, « Six modèles en 4:5 ») : chacune son dessin, et « En vitrine » quand les données
// ne le permettent pas ; sans prix, rien du prix (la remise reste, c'est la promotion).
$vaImg = socVisImage('img/illus/products/cookies.png');
$vaPx = socVaDonnees($vaShop, $tplsF['fp-produit'], $vaCookie, ['jour' => '2026-12-19'], 'fr');
$vaSp = socVaDonnees($vaShop, $tplsF['fp-produit'], $vaCookie, ['jour' => '2026-12-19', 'sansPrix' => true], 'fr');
$vaRsp = socVaDonnees($vaShop, $tplsF['fp-remise'], $vaCookie, ['remise' => 20, 'du' => '2026-12-07', 'au' => '2026-12-13', 'sansPrix' => true], 'fr');
$vaAvec = ['produit' => $vaImg, 'produitDetoure' => true];
$vaS = [
    'selection' => socVaSvg($vaPx + $vaAvec + ['selection' => [['titre' => 'Cookie chocolat', 'prix' => '2,80 €', 'img' => $vaImg, 'detoure' => true, 'trait' => false],
        ['titre' => 'Cookie noisette', 'prix' => '3,00 €', 'img' => $vaImg, 'detoure' => true, 'trait' => false]]], socVaLogo('creme'), 'creme', 'selection'),
    'promotion' => socVaSvg($vaR + $vaAvec, socVaLogo('ruby'), 'ruby', 'promotion'),
    'mot' => socVaSvg($vaSp + $vaAvec, socVaLogo('abricot'), 'abricot', 'mot'),
    'rdv' => socVaSvg(array_replace($vaSp, ['heuresBoutique' => ['07:00', '18:00']]) + $vaAvec, socVaLogo('noir'), 'noir', 'rdv'),
    'vitrine' => socVaSvg($vaSp + $vaAvec, socVaLogo('creme'), 'creme', 'vitrine'),
];
check('quatre mises en page de plus (11/12), chacune la sienne (1080 × 1350) : sélection (noms et prix), promotion en très grand, mot du boulanger, rendez-vous (le jour, les heures)',
    !array_filter($vaS, static fn ($x) => !str_contains($x, 'viewBox="0 0 1080 1350"')) && count(array_unique($vaS)) === 5
    && str_contains($vaS['selection'], '>NOTRE SÉLECTION<') && str_contains($vaS['selection'], '>Cookie noisette<') && str_contains($vaS['selection'], '>3,00 €<')
    && str_contains($vaS['promotion'], '>-20 %<') && str_contains($vaS['promotion'], '<rect class="va-fond" width="1080" height="1350" fill="#8D1D2C"/>')
    && str_contains($vaS['mot'], '« ') && str_contains($vaS['mot'], 'L’ÉQUIPE DE HALLE') && str_contains(mb_strtoupper($vaS['rdv']), 'SAMEDI 19 DÉCEMBRE') && str_contains($vaS['rdv'], '7:00 – 18:00')
    && str_contains($vaS['vitrine'], 'width="1020" height="1290"'), json_encode(array_map(static fn ($x) => strlen($x), $vaS)));
// La phrase de la sélection (12/12/2026, maquette posts-phrase-produits) : à la typo du titre, et la place des photos est
// toujours celle d'une phrase sur deux lignes (Sam : « les photos ont la même taille que s'il y avait deux lignes »).
$vaSel = static fn (string $ph, int $n) => socVaSvg($vaPx + $vaAvec + ['phraseSel' => $ph, 'accrocheSel' => 'Vandaag in de etalage', 'selection' => array_fill(0, $n, ['titre' => 'Cookie', 'prix' => '', 'img' => $vaImg, 'detoure' => true, 'trait' => false])],
    socVaLogo('creme'), 'creme', 'selection');
$vaImgs = static fn (string $svg) => preg_match_all('/<image x="([\d.]+)" y="([\d.]+)" width="([\d.]+)" height="([\d.]+)"/', $svg, $m) ? array_map(null, $m[1], $m[2], $m[3], $m[4]) : [];
$va1 = $vaSel('Warm', 3); $va2 = $vaSel('Bestel nu uw bûche voor de feestdagen', 3); $va4 = $vaSel('Warm', 4);
check('la sélection : la phrase en Vank sous son accroche ; les photos à la même taille et à la même place qu’elle tienne sur une ligne ou deux ; jusqu’à quatre produits',
    str_contains($va1, '>WARM<') && str_contains($va1, '>Vandaag in de etalage<') && str_contains($va2, '>FEESTDAGEN<') && !str_contains($va1, 'NOTRE SÉLECTION')
    && count($vaImgs($va1)) === 4 && $vaImgs($va1) === $vaImgs($va2) && count($vaImgs($va4)) === 5, json_encode([$vaImgs($va1), $vaImgs($va2)]));
// Le message d'un magasin (16/12/2026, maquette consultant_BO panel/docs/maquettes/cm-message-visuel) : la phrase de Trooper sur
// l'image, et la photo à la place d'une phrase sur deux lignes, qu'elle en tienne une ou deux (Vitrine, Rendez-vous).
$vaAn = static fn (string $ph, string $mise, string $fond) => socVaSvg(socVaAnnonce($vaPx + $vaAvec, ['titre' => $ph, 'bandeau' => 'Dès vendredi'], $vaCookie, $vaShop, 'fr', $mise),
    socVaLogo($fond), $fond, $mise);
$vaAnV1 = $vaAn('Warm', 'vitrine', 'creme'); $vaAnV2 = $vaAn('Nos cookies sont en magasin dès vendredi', 'vitrine', 'creme');
$vaAnR1 = $vaAn('Warm', 'rdv', 'noir'); $vaAnR2 = $vaAn('Nos cookies sont en magasin dès vendredi', 'rdv', 'noir');
$vaAnM = $vaAn('Nos cookies sont là', 'mot', 'abricot');
check('le message du magasin sur l’image : la phrase en titre (Vitrine, Rendez-vous), en grand (Le mot du boulanger), le bandeau ; la photo à la même place sur une ligne ou deux',
    str_contains($vaAnV1, '>WARM<') && str_contains($vaAnV2, '>NOS COOKIES SONT EN MAGASIN<') && str_contains(mb_strtoupper($vaAnV1), 'DÈS VENDREDI')
    && str_contains($vaAnR1, '>DÈS VENDREDI<') && str_contains($vaAnM, '« Nos cookies sont') && str_contains($vaAnM, 'là »')
    && $vaImgs($vaAnV1) === $vaImgs($vaAnV2) && $vaImgs($vaAnR1) === $vaImgs($vaAnR2) && count($vaImgs($vaAnV1)) >= 2,
    json_encode([$vaImgs($vaAnV1), $vaImgs($vaAnV2), $vaImgs($vaAnR1), $vaImgs($vaAnR2)]));
// Le jour ou la date du message (17/12/2026, Sam : « si le message donne une date ou un jour, il faut la garder » ; maquette
// consultant_BO panel/docs/maquettes/cm-message-visuel/date-gardee) : « Le mot du boulanger » écrit le bandeau sous la phrase.
$vaAnM2 = $vaAn('Dégustation de nos bûches le vendredi', 'mot', 'abricot');
$vaAnM0 = socVaSvg(socVaAnnonce($vaPx + $vaAvec, ['titre' => 'Nos cookies sont là', 'bandeau' => ''], $vaCookie, $vaShop, 'fr', 'mot'), socVaLogo('abricot'), 'abricot', 'mot');
check('le message du magasin, Le mot du boulanger : la date du bandeau sous la phrase, avant la signature ; sans bandeau, rien de plus',
    str_contains($vaAnM, '>DÈS VENDREDI<') && str_contains($vaAnM2, '>DÈS VENDREDI<') && !str_contains($vaAnM0, 'DÈS VENDREDI')
    && strpos($vaAnM, '>DÈS VENDREDI<') < strpos($vaAnM, 'L’ÉQUIPE DE'), substr_count($vaAnM, 'VENDREDI') . ' ' . (strpos($vaAnM, 'L’ÉQUIPE DE') === false ? 'sans signature' : ''));
check('sans prix : ni pastille ni « € » sur le dessin (vitrine, mot, rendez-vous) ; la remise reste, sans le prix barré',
    $vaSp['pastille'] === '' && $vaSp['sous'] === '' && $vaPx['pastille'] === '2,80 €' && $vaRsp['pastille'] === '-20 %' && $vaRsp['grand'] === '-20 %' && $vaRsp['sous'] === ''
    && !str_contains($vaS['vitrine'] . $vaS['mot'] . $vaS['rdv'], '€'), json_encode([$vaSp['pastille'], $vaRsp]));
check('une mise en page que les données ne permettent pas se dessine « En vitrine » : la sélection d’un seul produit, la promotion sans remise ; un nom inconnu aussi',
    socVaSvg($vaSp + $vaAvec, socVaLogo('creme'), 'creme', 'selection') === $vaS['vitrine'] && socVaSvg($vaSp + $vaAvec, socVaLogo('creme'), 'creme', 'promotion') === $vaS['vitrine']
    && socVaMise('carrousel') === 'vitrine' && socVaMiseFond('rdv') === 'noir' && socVaMiseFond('etiquette') === 'creme');
echo "  les photos des posts prises d’abord dans la Médiathèque de TF Buddy (src/mediateka.php)\n";
$mtk = static fn (int $id, array $x = []) => $x + ['id' => $id, 'mime_type' => 'image/png', 'product_id' => 12, 'product_ids' => [], 'shop_id' => null, 'cutout' => 0, 'usages' => [],
    'valid_until' => null, 'archived_at' => null, 'created_at' => '2026-12-01 10:00:00'];
$mtkL = [$mtk(1), $mtk(2, ['cutout' => 1]), $mtk(3, ['shop_id' => 5, 'cutout' => 1]), $mtk(4, ['valid_until' => '2026-12-01', 'cutout' => 1]), $mtk(5, ['archived_at' => '2026-12-02', 'cutout' => 1]),
    $mtk(6, ['mime_type' => 'video/mp4', 'cutout' => 1]), $mtk(7, ['product_id' => 99, 'cutout' => 1])];
check('Médiathèque : pour un dessin qui pose le produit seul, la photo détourée ; pour « Plein cadre », une vraie photo ; jamais un autre magasin, un média échu, archivé, une vidéo, un autre produit',
    socMtkChoisir($mtkL, 12, 4, 'vitrine', '2026-12-10') === ['id' => 2, 'cutout' => true] && socMtkChoisir($mtkL, 12, 4, 'plein', '2026-12-10') === ['id' => 1, 'cutout' => false]
    && socMtkChoisir(array_slice($mtkL, 2), 12, 4, 'vitrine', '2026-12-10') === null, json_encode([socMtkChoisir($mtkL, 12, 4, 'vitrine', '2026-12-10'), socMtkChoisir($mtkL, 12, 4, 'plein', '2026-12-10')]));
check('Médiathèque : la photo du magasin avant celle du réseau, l’usage « réseaux sociaux » avant un autre, le produit lié parmi d’autres (`product_ids`), la plus récente à égalité',
    socMtkChoisir([$mtk(1, ['cutout' => 1]), $mtk(3, ['shop_id' => 4])], 12, 4, 'vitrine', '2026-12-10')['id'] === 3
    && socMtkChoisir([$mtk(1, ['usages' => ['print']]), $mtk(2, ['usages' => ['social', 'print']])], 12, 4, 'plein', '2026-12-10')['id'] === 2
    && socMtkChoisir([$mtk(8, ['product_id' => 3, 'product_ids' => [3, 12]])], 12, 4, 'plein', '2026-12-10')['id'] === 8
    && socMtkChoisir([$mtk(1, ['created_at' => '2026-12-05']), $mtk(2, ['created_at' => '2026-11-01'])], 12, 4, 'plein', '2026-12-10')['id'] === 1);
$mtkPng = $vaPng(static function ($im) { imagefill($im, 0, 0, imagecolorallocate($im, 120, 60, 30)); }, 80, 100);
$mtkAppels = []; $mtkAvant = Tfb::$transport; $mtkWeb = true; $mtkPanne = false;
Tfb::$transport = static function (string $m, string $url, array $h, ?string $body) use (&$mtkAppels, &$mtkWeb, &$mtkPanne, $mtkAvant, $mtk, $mtkPng): array {
    $p = (string) parse_url($url, PHP_URL_PATH);
    if (str_contains($p, '/media-library') || str_contains($url, 'mtk.r2.dev')) { $mtkAppels[] = [$m, $url]; }
    if ($mtkPanne && str_contains($p, '/media-library')) { return [503, '{}']; }
    if ($p === '/api/v1/media-library') { return [200, json_encode(['data' => ['items' => [$mtk(41), $mtk(42, ['cutout' => 1]), $mtk(43, ['shop_id' => 5, 'cutout' => 1])], 'page' => 1, 'pages' => 1, 'total' => 3]])]; }
    if (preg_match('#^/api/v1/media-library/(\d+)/preview$#', $p, $mm)) {
        if (!$mtkWeb && str_contains($url, 'variant=web')) { return [404, '{"error":"variant"}']; }
        return [200, json_encode(['data' => ['url' => 'https://mtk.r2.dev/m' . $mm[1] . (str_contains($url, 'variant=web') ? '-web' : '') . '.png', 'mime_type' => 'image/png']])];
    }
    if (str_contains($url, 'mtk.r2.dev')) { return [200, $mtkPng]; }
    return $mtkAvant($m, $url, $h, $body);
};
socMtkOublier();
$mtkPh = socMtkPhoto(['id' => 'p12', 'apiId' => 12, 'name' => 'Cougnou'], '4', 'vitrine');
check('Médiathèque : un post « En vitrine » prend la photo détourée du produit (lien signé, version web), lue par son lien ; elle est posée sans second détourage',
    $mtkPh !== null && $mtkPh['mtk'] === 42 && $mtkPh['detoure'] === true && $mtkPh['img']['w'] === 80 && str_starts_with($mtkPh['img']['data'], 'data:image/png;base64,')
    && ($mtkAppels[0][1] ?? '') === Tfb::base() . '/media-library?product_id=12&kind=image' && str_contains($mtkAppels[1][1] ?? '', '/media-library/42/preview?variant=web')
    && str_contains($mtkAppels[2][1] ?? '', 'm42-web.png') && count(array_filter($mtkAppels, static fn ($a) => $a[0] !== 'GET')) === 0
    && socVaImageDe($mtkPh) === ['produit' => $mtkPh['img'], 'produitDetoure' => true, 'produitTrait' => false], json_encode([$mtkAppels, $mtkPh['mtk'] ?? null]));
$mtkAppels = []; $mtkWeb = false;
$mtkPh2 = socMtkPhoto(['id' => 'p12', 'apiId' => 12], '4', 'plein');
check('Médiathèque : la liste d’un produit est lue une fois par appel ; sans version web, l’original ; « Plein cadre » prend la vraie photo',
    $mtkPh2 !== null && $mtkPh2['mtk'] === 41 && $mtkPh2['detoure'] === false && count(array_filter($mtkAppels, static fn ($a) => str_contains($a[1], 'product_id='))) === 0
    && str_contains(end($mtkAppels)[1], 'm41.png'), json_encode($mtkAppels));
socMtkOublier(); $mtkPanne = true;
check('Médiathèque muette, ou une gamme (pas un produit) : rien — le post prend la photo du webshop', socMtkPhoto(['id' => 'p12', 'apiId' => 12], '4', 'vitrine') === null
    && socMtkPhoto(['id' => 'g3', 'apiId' => 3, 'kind' => 'gamme'], '4', 'vitrine') === null);
Tfb::$transport = $mtkAvant; socMtkOublier();
check('Médiathèque : en lecture seulement (jamais /admin/media-library depuis un post)', !str_contains((string) file_get_contents(__DIR__ . '/../src/mediateka.php'), "Tfb::get('/admin")
    && !preg_match('#(post|put|patch|delete)[^\n]*media-library#i', (string) preg_replace('#/\*.*?\*/#s', '', (string) file_get_contents(__DIR__ . '/../src/mediateka.php'))));
// Un produit sans photo (12/12/2026, maquette consultant_BO panel/docs/maquettes/posts-sans-photo, « Aussi liste et brief ») :
// ni photo du webshop, ni illustration qui le dessine (la bulle de repli ne compte pas), ni image de la Médiathèque.
echo "  un produit sans photo : ni webshop, ni illustration, ni Médiathèque\n";
$spAppels = []; $spPanne = false;
$GLOBALS['SOC_MTK_LISTE'] = static function (int $id) use (&$spAppels, &$spPanne): array {
    $spAppels[] = $id;
    if ($spPanne) { throw new RuntimeException('muette'); }
    return ['data' => ['items' => match ($id) {
        31 => [['id' => 501, 'product_id' => 31, 'mime_type' => 'image/jpeg', 'shop_id' => null]],
        32 => [['id' => 502, 'product_id' => 32, 'mime_type' => 'image/jpeg', 'shop_id' => 5]],          // celle d'une autre boutique
        33 => [['id' => 503, 'product_id' => 33, 'mime_type' => 'image/jpeg', 'valid_until' => '2020-01-01']], // plus valable
        default => [],
    }]];
};
socMtkOublier(); socSettingPut('tfb_cache_mtkphoto_77', null, false);
$spSrc = [['id' => 'w-x', 'type' => 'webshop', 'produits' => [
    ['id' => 'p30', 'apiId' => 30, 'photo' => 'https://r2.example/p30.webp', 'img' => SF_AB_ILLUS_VIDE],
    ['id' => 'p31', 'apiId' => 31, 'photo' => null, 'img' => SF_AB_ILLUS_VIDE],
    ['id' => 'p32', 'apiId' => 32, 'photo' => null, 'img' => SF_AB_ILLUS_VIDE],
    ['id' => 'p33', 'apiId' => 33, 'photo' => null, 'img' => SF_AB_ILLUS_VIDE],
    ['id' => 'p34', 'apiId' => 34, 'photo' => null, 'img' => 'img/illus/products/cookies.png'],
    ['id' => 'p35', 'apiId' => 35, 'photo' => null, 'img' => SF_AB_ILLUS_VIDE],
    ['id' => 'p36', 'apiId' => null, 'photo' => null, 'img' => SF_AB_ILLUS_VIDE]]]];
$sp = sfAbSansPhoto('77', $spSrc);
check('sans photo : la photo du webshop, l’illustration qui dessine le produit, l’image de la Médiathèque comptent ; pas la bulle, ni l’image d’une autre boutique, ni une périmée ; sans n° de TF Buddy : pas lu, pas retiré',
    array_keys($sp) === ['p32', 'p33', 'p35'] && $spAppels === [31, 32, 33, 35], json_encode([$sp, $spAppels]));
$spAppels = []; socMtkOublier();
$sp2 = sfAbSansPhoto('77', $spSrc);
check('sans photo : gardé par boutique (pas de seconde lecture tout de suite)', array_keys($sp2) === ['p32', 'p33', 'p35'] && $spAppels === [], json_encode([$sp2, $spAppels]));
$spG = socSetting('tfb_cache_mtkphoto_77');
$spG['p'][35]['le'] = time() - SF_AB_PHOTO_NON - 1; $spG['p'][31]['le'] = time() - SF_AB_PHOTO_NON - 1;
socSettingPut('tfb_cache_mtkphoto_77', $spG, false); socMtkOublier();
sfAbSansPhoto('77', $spSrc);
check('sans photo : relu après 5 min (une photo ajoutée se voit vite) ; une photo trouvée, gardée 6 h', $spAppels === [35], json_encode($spAppels));
socSettingPut('tfb_cache_mtkphoto_77', null, false); socMtkOublier(); $spPanne = true; $spAppels = [];
check('sans photo : la Médiathèque muette ne retire rien (pas lu n’est pas « aucune »)', sfAbSansPhoto('77', $spSrc) === [] && socMtkLue(31) === null && socMtkListe(31) === [], json_encode($spAppels));
$GLOBALS['SOC_MTK_LISTE'] = null; socMtkOublier(); socSettingPut('tfb_cache_mtkphoto_77', null, false);
$vaUrls = [];
$vaFacadePng = $vaPng(static function ($im, $w, $h) { imagefill($im, 0, 0, imagecolorallocate($im, 255, 255, 255)); imagerectangle($im, 30, 30, 170, 120, imagecolorallocate($im, 141, 29, 44)); });
SocVaLanding::$transport = static function (string $url) use (&$vaUrls, $vaFacadePng): array {
    $vaUrls[] = $url;
    if (str_ends_with($url, '/lp_api.php?r=shops')) { return [200, json_encode([['id' => 4, 'illus' => 'img/uploads/halle.png'], ['id' => 5, 'illus' => 'img/../../config.png'], ['id' => 6, 'illus' => 'https://ailleurs.test/x.png']])]; }
    return str_ends_with($url, '/img/uploads/halle.png') ? [200, $vaFacadePng] : [404, ''];
};
socSettingPut('landing_facades', null, false);
socSettingPut('landing_url', 'https://landing.test/landing/', false);
$vaF = socVaFacade('4');
$vaF2 = socVaFacade('4');
check('la façade d’une boutique : lue sur la landing du réglage `landing_url` (sa liste gardée un jour), détourée ; un chemin douteux ou une autre adresse ignorés',
    $vaF !== null && $vaAlpha($vaF, 2, 2) === 127 && $vaF2 !== null && $vaUrls === ['https://landing.test/landing/lp_api.php?r=shops', 'https://landing.test/landing/img/uploads/halle.png', 'https://landing.test/landing/img/uploads/halle.png']
    && socVaFacade('5') === null && socVaFacade('6') === null && socVaFacade('9') === null, json_encode($vaUrls));
SocVaLanding::$transport = static fn (string $url): array => [0, ''];
socSettingPut('landing_facades', null, false);
$vaEv = socVaPost($vaShop + ['name' => 'Halle'], $tplsF['fp-evenement'], null, ['phrase' => 'Proeverij van onze galettes, zaterdag om 11 u', 'jour' => '2027-01-06'], 'nl', null);
$vaEvDim = getimagesizefromstring((string) base64_decode(substr($vaEv, (int) strpos($vaEv, ',') + 1)));
$vaEvD = socVaDonnees($vaShop, $tplsF['fp-evenement'], null, ['phrase' => 'Proeverij van onze galettes, zaterdag om 11 u'], 'nl');
check('un événement : son titre rempli, la phrase, l’heure citée en grand ; landing muette : l’illustration de saison, le post se dessine (JPEG 1080 × 1350)',
    str_starts_with($vaEv, 'data:image/jpeg;base64,') && $vaEvDim !== false && $vaEvDim[0] === 1080 && $vaEvDim[1] === 1350 && $vaEvD['evenement'] === true && $vaEvD['titre'] === 'Événement à Halle'
    && $vaEvD['heures'] === ['11:00'] && $vaEvD['bandeau'] === 'Tot snel in de winkel' && socVaSaison('2027-01-06') !== null, json_encode([$vaEvDim, $vaEvD['titre'], $vaEvD['heures']]));
SocVaLanding::$transport = null;
socSettingPut('landing_url', null, false);
socSettingPut('landing_facades', null, false);
$GLOBALS['SOC_BODY'] = ['landing_url' => ' https://atelierby.test/landing '];
[$code] = socRoute('POST', '/parametres'); unset($GLOBALS['SOC_BODY']);
check('le réglage `landing_url` se change dans les Paramètres (où lire les façades)', $code === 200 && socSetting('landing_url') === 'https://atelierby.test/landing');
socSettingPut('landing_url', null, false);

$_SERVER['HTTP_X_SERVICE_TOKEN'] = 'JETON-SERVICE-TEST';
[$code, $b] = $fr('GET', '/integration/modeles');
$mods = array_column($b['modeles'] ?? [], null, 'id');
check('Troop : les modèles ouverts (sauf celui de Trooper), et ce que chacun demande (un modèle fait d’un post du réseau : sa phrase seulement)', $code === 200
    && count($mods) === count(array_filter(sfModeles(true), static fn ($m) => empty($m['trooper']) && !sfModeleDuDashboard($m))) && !isset($mods['fp-trooper']) && !isset($mods['fp-gamme']) && !isset($mods['fp-evenement-cm'])
    && ($mods['ftfixe']['champs'] ?? null) === ['pages', 'phrase'] && str_contains((string) ($mods['ftfixe']['visuel'] ?? ''), 'réseau') && $mods['fp-remise']['champs'] === ['pages', 'produit', 'remise', 'du', 'au', 'photo']
    && $mods['fp-remise']['remise'] === ['min' => 10, 'max' => 30] && $mods['fp-offre']['offres'] === ['4+1', '2+1', '1 acheté = 1 offert'] && $mods['fp-evenement']['phrase'] === 90
    && $mods['fp-remise']['periode'] === ['dureeMaxJours' => 14] && str_starts_with($mods['fp-vitrine']['photo'], 'obligatoire'), json_encode($mods['fp-remise'] ?? $b));
// Le catalogue de chaque boutique (TFBuddy, en cache ici) : la brioche à 4,20 € à Halle, 4,50 € à Wavre, avec sa photo du webshop.
$catAvant = [socSetting('tfb_cache_catalogue_4'), socSetting('tfb_cache_catalogue_5')];
$brioche = static fn (string $prix) => ['id' => 'p1', 'apiId' => 1, 'webshop' => true, 'categoryId' => 31000, 'name' => 'Brioche croustillante', 'nameNl' => 'Krokante brioche',
    'price' => $prix, 'img' => 'img/illus/products/croissant.png', 'photo' => 'https://cdn.r2.dev/webshop/vraie-brioche.png', 'gamme' => 'Viennoiseries'];
socSettingPut('tfb_cache_catalogue_4', ['v' => 5, 'le' => time(), 'items' => [$brioche('4,20'), ['id' => 'p9', 'apiId' => 9, 'name' => 'Pain gris', 'nameNl' => 'Grijs brood', 'price' => '3,10', 'img' => 'img/illus/products/bread-1.png', 'photo' => null, 'gamme' => 'Pains']]], false);
socSettingPut('tfb_cache_catalogue_5', ['v' => 5, 'le' => time(), 'items' => [$brioche('4,50')]], false);
// La photo du produit sur le webshop (R2) : une vraie image cette fois.
$tfbAvantM = Tfb::$transport;
$photoBrioche = imagecreatetruecolor(800, 600); imagefill($photoBrioche, 0, 0, imagecolorallocate($photoBrioche, 210, 160, 90)); ob_start(); imagepng($photoBrioche); $photoBriocheBin = (string) ob_get_clean();
Tfb::$transport = static fn (string $m, string $url, array $h, ?string $body) => str_contains($url, 'cdn.r2.dev/webshop/vraie-brioche.png') ? [200, $photoBriocheBin] : ($tfbAvantM)($m, $url, $h, $body);
[$code, $b] = $fr('GET', '/integration/catalogue', [], ['page' => '4', 'q' => 'brio']);
check('Troop : le catalogue d’une boutique, filtré par un bout de nom', $code === 200 && ($b['page']['nom'] ?? '') === 'Halle' && count($b['produits'] ?? []) === 1
    && $b['produits'][0] === ['id' => 'p1', 'nom' => 'Brioche croustillante', 'nomNl' => 'Krokante brioche', 'prix' => '4,20', 'gamme' => 'Viennoiseries', 'photoWebshop' => true], json_encode($b));
check('Troop : le catalogue de la Page de la marque n’existe pas (422)', $fr('GET', '/integration/catalogue', [], ['page' => 'marque'])[0] === 422);

$du = date('Y-m-d'); $au = date('Y-m-d', strtotime('+6 days'));
$remise = ['modele' => 'fp-remise', 'pages' => ['4', '5'], 'produit' => 'Brioche croustillante', 'remise' => 20, 'du' => $du, 'au' => $au];
$nPosts = count(socItems('posts')); $nMeta = count($appels);
[$code, $b] = $fr('POST', '/integration/posts', ['modele' => 'fp-inconnu', 'pages' => ['4']]);
check('Troop : un modèle inconnu ou fermé est refusé (422)', $code === 422 && str_contains((string) $b['error'], 'modèle inconnu'));
[$code, $b] = $fr('POST', '/integration/posts', array_replace($remise, ['remise' => 50, 'phrase' => 'Venez vite', 'lien' => 'https://ailleurs.example']));
check('Troop : les règles du modèle — remise hors bornes, champ que le modèle n’ouvre pas, lien libre — dites ensemble (422)', $code === 422
    && str_contains((string) $b['error'], 'entre 10 et 30 %') && str_contains((string) $b['error'], 'n’ouvre pas : phrase') && str_contains((string) $b['error'], 'lien libre'), json_encode($b));
[$code, $b] = $fr('POST', '/integration/posts', array_replace($remise, ['pages' => ['marque']]));
check('Troop : un modèle de boutique ne va pas sur la Page de la marque (422)', $code === 422 && str_contains((string) $b['error'], 'Page de la marque'));
[$code, $b] = $fr('POST', '/integration/posts', array_replace($remise, ['du' => $du, 'au' => date('Y-m-d', strtotime('+20 days'))]));
check('Troop : une promotion plus longue que le réseau ne l’ouvre (14 jours) est refusée (422)', $code === 422 && str_contains((string) $b['error'], '14 jours'));
[$code, $b] = $fr('POST', '/integration/posts', array_replace($remise, ['produit' => 'Croissant au beurre']));
check('Troop : un produit hors du catalogue de la boutique est refusé (422)', $code === 422 && str_contains((string) $b['error'], 'catalogue de Halle'), json_encode($b));
[$code, $b] = $fr('POST', '/integration/posts', array_replace($remise, ['produit' => 'p9']));
check('Troop : un produit vendu à Halle mais pas à Wavre est refusé (422)', $code === 422 && str_contains((string) $b['error'], 'Pain gris') && str_contains((string) $b['error'], 'Wavre'), json_encode($b));
[$code, $b] = $fr('POST', '/integration/posts', array_replace($remise, ['photo' => 'https://192.168.1.10/x.png']));
check('Troop : une photo du réseau interne est refusée (422)', $code === 422 && str_contains((string) $b['error'], 'réseau interne'), json_encode($b));
check('Troop : aucun refus n’a rien créé ni rien appelé chez Meta', count(socItems('posts')) === $nPosts && count($appels) === $nMeta);

[$code, $b] = $fr('POST', '/integration/posts', $remise + ['essai' => true]);
$pe = array_column($b['pages'] ?? [], null, 'id');
$imgE = static fn (string $d) => getimagesizefromstring((string) base64_decode(substr($d, (int) strpos($d, ',') + 1)));
// Le texte du modèle « Promotion en % » ne cite pas le prix : il est sur le visuel, un par prix (4,20 € à Halle, en néerlandais ; 4,50 € à Wavre).
check('Troop : l’essai rend l’aperçu Page par Page (texte du modèle dans les langues de la Page, un visuel par prix et langue) et ne crée RIEN', $code === 200 && ($b['essai'] ?? false) === true
    && str_contains((string) ($pe['4']['message'] ?? ''), '-20 % op Krokante brioche bij L’Atelier By Halle') && str_contains((string) ($pe['5']['message'] ?? ''), '-20 % sur Brioche croustillante chez L’Atelier By Wavre, du ' . sfDate($du) . ' au ' . sfDate($au))
    && ($b['visuels'] ?? 0) === 2 && str_starts_with((string) ($pe['4']['image'] ?? ''), 'data:image/jpeg;base64,') && ($imgE((string) $pe['5']['image'])[0] ?? 0) === 1080
    && $pe['4']['image'] !== $pe['5']['image'] && count(socItems('posts')) === $nPosts && count($appels) === $nMeta, json_encode(array_map(static fn ($p) => ['message' => $p['message'] ?? null], $pe)));

[$code, $b] = $fr('POST', '/integration/posts', $remise);
$mid = (string) ($b['post']['id'] ?? '');
$pm = socItem('posts', $mid) ?? [];
$pa = array_column($b['apercu']['pages'] ?? [], null, 'id');
check('Troop : brouillon fait du modèle (texte du modèle, un prix par boutique, un visuel par prix écrit sous uploads/), RIEN publié', $code === 201 && str_starts_with($mid, 'troop-')
    && ($b['modele'] ?? '') === 'fp-remise' && ($pm['template'] ?? '') === 'fp-remise' && $pm['status'] === 'Brouillon' && $pm['shops'] === ['4', '5']
    && ($pm['prixParBoutique'] ?? null) == ['4' => 4.2, '5' => 4.5] && ($pm['promo']['label'] ?? '') === '-20 %' && ($pm['promo']['to'] ?? '') === $au
    && str_starts_with((string) ($pm['parBoutique']['4']['img'] ?? ''), 'uploads/') && str_ends_with((string) $pm['parBoutique']['4']['img'], '.jpg')
    && ($pm['parBoutique']['4']['img'] ?? '') !== ($pm['parBoutique']['5']['img'] ?? '') && $pm['img'] === $pm['parBoutique']['4']['img']
    && str_contains((string) ($pa['5']['message'] ?? ''), '-20 % sur Brioche croustillante chez L’Atelier By Wavre')
    && str_ends_with((string) ($pa['5']['image'] ?? ''), (string) $pm['parBoutique']['5']['img']) && count($appels) === $nMeta, json_encode([$code, $b]));
[$code, $b] = $fr('POST', "/integration/posts/$mid/programmer", ['date' => date('Y-m-d', strtotime('+8 days')), 'heure' => '19:00']);
check('Troop : un post de promotion ne se programme pas après la fin de sa promotion (422)', $code === 422 && str_contains((string) $b['error'], 'promotion se termine'), json_encode($b));
[$code, $b] = $fr('POST', "/integration/posts/$mid/publier");
$photosM = array_column(array_map(static fn ($a) => [$a[1], (string) ($a[2]['url'] ?? '')], array_values(array_filter(array_slice($appels, $nMeta), static fn ($a) => $a[0] === 'POST' && str_ends_with($a[1], '/photos')))), 1, 0);
check('Troop : publié à la demande, chaque Page avec SON visuel (Halle 4,20 €, Wavre 4,50 €)', $code === 200 && $b['post']['statut'] === 'Publié' && count($photosM) === 2
    && str_ends_with((string) ($photosM['111/photos'] ?? ''), (string) $pm['parBoutique']['4']['img']) && str_ends_with((string) ($photosM['222/photos'] ?? ''), (string) $pm['parBoutique']['5']['img']), json_encode([$b, $photosM]));

// Un modèle à phrase et à photo obligatoire (« Événement en boutique ») ; {ville} du titre devient la boutique sur le visuel.
[$code, $b] = $fr('POST', '/integration/posts', ['modele' => 'Événement en boutique', 'pages' => ['4'], 'phrase' => 'Dégustation samedi, voir www.atelierby.be']);
check('Troop : le modèle se donne aussi par son nom ; sa photo est obligatoire, sa phrase sans lien (422)', $code === 422 && str_contains((string) $b['error'], 'vraie photo') && str_contains((string) $b['error'], 'pas de lien'), json_encode($b));
[$code, $b] = $fr('POST', '/integration/posts', ['modele' => 'fp-evenement', 'pages' => ['4'], 'phrase' => 'Dégustation de bûches samedi et dimanche !', 'photo' => 'data:image/png;base64,' . base64_encode($photoBriocheBin), 'essai' => true]);
check('Troop : modèle « Événement » à l’essai : la phrase dans le texte, la photo dans le visuel', $code === 200 && str_contains((string) ($b['pages'][0]['message'] ?? ''), 'Chez L’Atelier By Halle : Dégustation de bûches samedi et dimanche !')
    && str_starts_with((string) ($b['pages'][0]['image'] ?? ''), 'data:image/jpeg;base64,'), json_encode([$code, $b['pages'][0]['message'] ?? $b]));
$tEv = socVisReglages($tplsF['fp-evenement'], ['free' => 'x'], 'fr', null);
check('visuel serveur : le titre du modèle garde {ville} jusqu’au dessin par boutique (socFill le remplit)', $tEv['title'] === 'Événement à {ville}'
    && socFill($tEv['title'], socShop('4'), null, 'fr') === 'Événement à Halle');
// Le modèle « Produit du jour » : {prix} du texte est celui de chaque boutique à la publication.
[$code, $b] = $fr('POST', '/integration/posts', ['modele' => 'fp-produit', 'pages' => ['5', '4'], 'produit' => 'p1', 'photo' => 'illustration', 'essai' => true]);
$pp = array_column($b['pages'] ?? [], null, 'id');
check('Troop : « Produit du jour » à l’essai : le prix de chaque boutique dans son texte, l’illustration du catalogue à la place de la photo', $code === 200
    && str_contains((string) ($pp['5']['message'] ?? ''), 'Brioche croustillante : 4,50 € chez L’Atelier By Wavre') && str_contains((string) ($pp['4']['message'] ?? ''), 'Krokante brioche: 4,20 € bij L’Atelier By Halle'), json_encode($pp));
// Un modèle fait d'un post du réseau : son visuel tel quel, sa phrase.
[$code, $b] = $fr('POST', '/integration/posts', ['modele' => 'ftfixe', 'pages' => ['4'], 'phrase' => 'Dégustation samedi', 'remise' => 10]);
check('Troop : modèle à visuel du réseau : rien d’autre que sa phrase (422)', $code === 422 && str_contains((string) $b['error'], 'n’ouvre pas : remise'), json_encode($b));
[$code, $b] = $fr('POST', '/integration/posts', ['modele' => 'ftfixe', 'pages' => ['4'], 'phrase' => 'Dégustation samedi']);
$pfx = socItem('posts', (string) ($b['post']['id'] ?? '')) ?? [];
check('Troop : modèle à visuel du réseau : le post garde les visuels du réseau, la phrase dans le texte', $code === 201 && count($pfx['media'] ?? []) === 2
    && ($pfx['img'] ?? '') === $ftSaved['visual']['media'][0]['src'] && str_contains((string) ($b['apercu']['pages'][0]['message'] ?? ''), 'Dégustation samedi') && empty($pfx['parBoutique']), json_encode([$code, $b]));

echo "Créer un post du siège : Trooper pour tous les magasins, chacun dans sa langue (17/12/2026)\n";
// Les mêmes magasins que ci-dessus : Halle (4, néerlandais, brioche à 4,20 €, pain gris) et Wavre (5, français, brioche à 4,50 €).
unset($_SERVER['HTTP_X_SERVICE_TOKEN']);
$siAppels = []; $siRep = null;
$siHumeur = ['n' => 3, 'nom' => 'neutre', 'libelle' => 'neutre', 'ton' => 'Posé', 'mesure' => false, 'fichier' => 'x.svg'];
$siBudget = ['mois' => date('Y-m'), 'budget' => 500, 'depense' => 3, 'pct' => 1, 'epuise' => false];
$troopAvantSi = TroopCm::$transport;
TroopCm::$transport = static function (array $c) use (&$siAppels, &$siRep, $siHumeur, $siBudget): array {
    $siAppels[] = $c;
    if ($c['op'] === 'etat') { return [200, ['humeur' => $siHumeur, 'portrait' => '<svg xmlns="http://www.w3.org/2000/svg"></svg>', 'phrase' => 'Dis-moi combien et quels jours.', 'budget' => $siBudget, 'voix' => true]]; }
    return $siRep ?? [500, ['erreur' => 'op ?']];
};
[$code, $si] = $fr('GET', '/siege/assistant');
$siMag = array_column($si['magasins'] ?? [], null, 'id');
$siE0 = $siAppels[0] ?? [];
check('siège : GET /siege/assistant — son humeur, sa phrase, son budget, les magasins du réseau (langue de la Page, Page reliée), trois semaines dont aujourd’hui fermé',
    $code === 200 && $si['disponible'] === true && str_starts_with((string) $si['portrait'], 'data:image/svg+xml;base64,') && $si['budget']['budget'] == 500
    && ($siMag['4']['langue'] ?? '') === 'nl' && ($siMag['4']['nom'] ?? '') === 'Halle' && ($siMag['4']['facebook'] ?? false) === true && ($siMag['5']['langue'] ?? '') === 'fr'
    && count($si['calendrier']['jours']) === 22 && $si['calendrier']['jours'][0]['ouvert'] === false && $si['calendrier']['jours'][1]['ouvert'] === true && $si['postsMax'] === 9, json_encode([$code, $si['magasins'] ?? $si]));
check('siège : Troop le connaît comme la « boutique » siege (son budget à lui), sa semaine sans quota', ($siE0['boutique']['id'] ?? '') === 'siege'
    && str_contains((string) ($siE0['boutique']['nom'] ?? ''), 'tous les magasins') && ($siE0['semaine']['quota'] ?? null) === 0, json_encode($siE0));
$siJ1 = date('Y-m-d', strtotime('+1 day')); $siJ2 = date('Y-m-d', strtotime('+2 days'));
$siAppels = [];
$siRep = [200, ['humeur' => $siHumeur, 'phrase' => 'Demain la brioche, après-demain le pain gris.', 'budget' => $siBudget, 'propositions' => [
    ['jour' => $siJ1, 'heure' => '07:30', 'modele' => 'fp-produit', 'produit' => 'p1', 'idee' => 'La brioche'],
    ['jour' => $siJ2, 'heure' => '23:30', 'modele' => 'fp-produit', 'produit' => 'p9', 'idee' => 'Le pain gris'],
]]];
[$code, $sp] = $fr('POST', '/siege/assistant/propositions', ['genre' => 'proposer', 'jours' => [$siJ2, $siJ1], 'idee' => 'les viennoiseries', 'magasins' => ['4', '5']]);
$siE1 = $siAppels[0] ?? [];
$sp1 = $sp['propositions'][0] ?? []; $sp2 = $sp['propositions'][1] ?? [];
check('siège : la demande à Troop — les jours triés, l’idée et « tous les magasins, chacun dans sa langue », le catalogue COMMUN aux magasins choisis, ni quota ni délai',
    $code === 200 && ($siE1['demande']['jours'] ?? null) === [$siJ1, $siJ2] && str_contains((string) ($siE1['demande']['idee'] ?? ''), 'les viennoiseries')
    && str_contains((string) ($siE1['demande']['idee'] ?? ''), 'langue de sa Page') && array_column($siE1['contexte']['catalogue'] ?? [], 'id') === ['p1']
    && ($siE1['contexte']['regles']['quotaSemaine'] ?? null) === 0 && ($siE1['contexte']['regles']['delaiMinHeures'] ?? null) === 0, json_encode([$code, $sp['error'] ?? null, $siE1['demande'] ?? null, array_column($siE1['contexte']['catalogue'] ?? [], 'id')]));
check('siège : ses propositions relues ; l’heure de Troop gardée (07:30), une heure hors de la journée ramenée à 11:00 ; chacune dit les magasins qui peuvent la publier',
    count($sp['propositions'] ?? []) === 2 && $sp1['heure'] === '07:30' && $sp2['heure'] === '11:00' && $sp1['modele'] === 'fp-produit'
    && array_column($sp1['magasins'], 'ok', 'id') === ['4' => true, '5' => true] && array_column($sp2['magasins'], 'ok', 'id') === ['4' => true, '5' => false]
    && ($sp2['magasins'][1]['raison'] ?? '') === 'produit absent de son catalogue' && $sp['phrase'] === 'Demain la brioche, après-demain le pain gris.', json_encode($sp['propositions'] ?? $sp));
[$c1, $x1] = $fr('POST', '/siege/assistant/propositions', ['genre' => 'proposer', 'jours' => [date('Y-m-d')], 'magasins' => ['4']]);
[$c2, $x2] = $fr('POST', '/siege/assistant/propositions', ['genre' => 'proposer', 'jours' => [$siJ1], 'magasins' => ['999']]);
[$c3] = $fr('POST', '/siege/assistant/propositions', ['genre' => 'proposer', 'jours' => [date('Y-m-d', strtotime('+30 days'))], 'magasins' => ['4']]);
check('siège : refusés avant Troop — aujourd’hui, aucun magasin du réseau, au-delà de trois semaines', $c1 === 422 && str_contains((string) $x1['error'], 'pas ouvert')
    && $c2 === 422 && str_contains((string) $x2['error'], 'magasin') && $c3 === 422 && count($siAppels) === 1, json_encode([$c1, $c2, $c3]));
$siRep = [200, ['humeur' => $siHumeur, 'phrase' => 'Autre chose.', 'budget' => $siBudget, 'propositions' => [['jour' => $siJ2, 'heure' => '17:30', 'modele' => 'fp-produit', 'produit' => 'p1', 'idee' => 'autre']]]];
[$code, $sp3] = $fr('POST', '/siege/assistant/propositions', ['genre' => 'autre', 'jour' => $siJ2, 'propositions' => [$sp1, $sp2], 'magasins' => ['4', '5']]);
check('siège : « Autre idée » pour un jour, comme chez le franchisé', $code === 200 && count($sp3['propositions']) === 1 && $sp3['propositions'][0]['heure'] === '17:30'
    && ($siAppels[1]['demande']['jour'] ?? '') === $siJ2, json_encode($sp3));
$nPostsSi = count(socItems('posts')); $nMetaSi = count($appels);
// L'éditeur unique (17/12/2026, maquette docs/maquettes/editeur-unique) : chaque magasin relu et dessiné par le moteur du
// dashboard (sfAbPrete) ; seul le magasin regardé est dessiné ; un post par magasin à la programmation (sfPostCreer, via siege).
[$code, $ap] = $fr('POST', '/siege/assistant/apercu', ['proposition' => $sp1, 'magasins' => ['4', '5'], 'voir' => '4']);
[$code2, $ap2] = $fr('POST', '/siege/assistant/apercu', ['proposition' => $sp1, 'magasins' => ['4', '5'], 'voir' => '5']);
$apP = array_column($ap['pages'] ?? [], null, 'id');
check('siège : l’aperçu — chaque magasin relu par le moteur du dashboard (son texte, sa langue, son prix), le visuel du seul magasin regardé ; rien n’est créé',
    $code === 200 && ($ap['voir'] ?? '') === '4' && str_contains((string) ($apP['4']['texte'] ?? ''), 'Krokante brioche') && str_contains((string) ($apP['4']['texte'] ?? ''), '4,20')
    && str_contains((string) ($apP['5']['texte'] ?? ''), 'Brioche croustillante') && str_contains((string) ($apP['5']['texte'] ?? ''), '4,50')
    && ($apP['4']['ok'] ?? false) === true && ($apP['5']['ok'] ?? false) === true && str_starts_with((string) ($ap['image'] ?? ''), 'data:image/')
    && $code2 === 200 && ($ap2['voir'] ?? '') === '5' && $ap['image'] !== $ap2['image'] && !isset($apP['4']['image'])
    && count(socItems('posts')) === $nPostsSi && count($appels) === $nMetaSi, json_encode([$code, $ap['pages'] ?? $ap, $ap['voir'] ?? null, $code2]));
check('siège : l’aperçu rend la proposition telle que la carte la garde (mise en page, fond, prix) et ses options : fonds, mises en page sans « La gamme », phrases du réseau',
    ($ap['proposition']['modele'] ?? '') === 'fp-produit' && array_key_exists('mise', $ap['proposition'] ?? []) && array_key_exists('sansPrix', $ap['proposition'] ?? [])
    && count($ap['proposition']['magasins'] ?? []) === 2 && count($ap['options']['fonds'] ?? []) >= 4 && !in_array('gamme', array_column($ap['options']['mises'] ?? [], 'id'), true)
    && ($ap['options']['phrases'][0]['texte'] ?? '') === 'Notre sélection' && ($ap['options']['phraseMax'] ?? 0) === 45, json_encode([$ap['proposition'] ?? null, $ap['options'] ?? null]));
[$code, $apS] = $fr('POST', '/siege/assistant/apercu', ['proposition' => array_replace($sp1, ['sansPrix' => true, 'fond' => 'ruby', 'mise' => 'etiquette']), 'magasins' => ['4', '5'], 'voir' => '5']);
$apSP = array_column($apS['pages'] ?? [], null, 'id');
check('siège : sans prix, le fond et la mise en page changés — le texte de chaque magasin perd son prix, la carte garde ses choix',
    $code === 200 && ($apS['proposition']['sansPrix'] ?? false) === true && ($apS['proposition']['fond'] ?? '') === 'ruby' && ($apS['proposition']['mise'] ?? '') === 'etiquette'
    && !str_contains((string) ($apSP['5']['texte'] ?? ''), '4,50') && !str_contains((string) ($apSP['4']['texte'] ?? ''), '4,20'), json_encode([$code, $apS['proposition'] ?? $apS, $apSP]));
[$code, $apK] = $fr('POST', '/siege/assistant/apercu', ['proposition' => $sp2, 'magasins' => ['4', '5'], 'voir' => '5']);
check('siège : le magasin regardé ne peut pas la publier (produit absent) : un autre est dessiné, et le premier dit pourquoi',
    $code === 200 && ($apK['voir'] ?? '') === '4' && (array_column($apK['pages'] ?? [], 'raison', 'id')['5'] ?? '') === 'produit absent de son catalogue', json_encode([$code, $apK['pages'] ?? $apK, $apK['voir'] ?? null]));
// « La sélection » : les mêmes produits partout, la phrase du réseau dans la langue de chaque Page, une phrase du siège en néerlandais pour Halle.
$croissant = static fn (string $prix) => ['id' => 'p2', 'apiId' => 2, 'webshop' => true, 'categoryId' => 31000, 'name' => 'Croissant', 'nameNl' => 'Croissant',
    'price' => $prix, 'img' => 'img/illus/products/croissant.png', 'photo' => 'https://cdn.r2.dev/webshop/vraie-brioche.png', 'gamme' => 'Viennoiseries'];
$catSi = [socSetting('tfb_cache_catalogue_4'), socSetting('tfb_cache_catalogue_5')];
socSettingPut('tfb_cache_catalogue_4', ['items' => array_merge($catSi[0]['items'], [$croissant('1,40')])] + $catSi[0], false);
socSettingPut('tfb_cache_catalogue_5', ['items' => array_merge($catSi[1]['items'], [$croissant('1,50')])] + $catSi[1], false);
[$code, $pdS] = $fr('GET', '/siege/assistant/produits', [], ['magasins' => '4,5']);
check('siège : les produits que tous les magasins choisis vendent, avec leur catégorie (« Un produit », « Plusieurs d’une catégorie »)',
    $code === 200 && array_column($pdS['produits'] ?? [], 'id') === ['p1', 'p2'] && ($pdS['produits'][0]['categorie'] ?? '') === 'Viennoiseries' && ($pdS['produits'][0]['photo'] ?? false) === true
    && ($pdS['categories'] ?? []) === ['Viennoiseries'], json_encode([$code, $pdS]));
[$code, $ilS] = $fr('GET', '/siege/assistant/illustrations', [], ['produit' => 'p1', 'magasin' => '4']);
[$code2] = $fr('GET', '/siege/assistant/illustrations', [], ['produit' => 'p1', 'magasin' => '999']);
check('siège : les illustrations d’un produit chez le magasin regardé (la liste du franchisé) ; un magasin hors réseau, 422',
    $code === 200 && ($ilS['produit'] ?? '') === 'p1' && is_array($ilS['illustrations'] ?? null) && $code2 === 422, json_encode([$code, $ilS, $code2]));
$sel = array_replace($sp1, ['mise' => 'selection', 'autres' => ['p2'], 'phraseSelection' => 'Chaud et fait maison']);
[$code, $apL] = $fr('POST', '/siege/assistant/apercu', ['proposition' => $sel, 'magasins' => ['4', '5'], 'voir' => '4']);
$apLP = array_column($apL['pages'] ?? [], null, 'id');
check('siège : la sélection — la phrase du réseau part dans la langue de chaque Page (Warm en huisgemaakt à Halle), la carte la garde en français, les mêmes produits partout',
    $code === 200 && ($apL['proposition']['mise'] ?? '') === 'selection' && ($apL['proposition']['phraseSelection'] ?? '') === 'Chaud et fait maison' && ($apL['proposition']['phraseLibre'] ?? true) === false
    && ($apL['proposition']['autres'] ?? null) === ['p2'] && str_contains((string) ($apLP['4']['texte'] ?? ''), 'Warm en huisgemaakt') && str_contains((string) ($apLP['5']['texte'] ?? ''), 'Chaud et fait maison')
    && str_contains((string) ($apLP['5']['texte'] ?? ''), 'Croissant'), json_encode([$code, $apL['proposition'] ?? $apL, $apLP]));
[$code, $apF] = $fr('POST', '/siege/assistant/apercu', ['proposition' => array_replace($sel, ['phraseSelection' => 'Nos viennoiseries du matin']), 'magasins' => ['4', '5'], 'voir' => '5']);
$apFP = array_column($apF['pages'] ?? [], null, 'id');
[$code2, $apF2] = $fr('POST', '/siege/assistant/apercu', ['proposition' => array_replace($sel, ['phraseSelection' => 'Nos viennoiseries du matin', 'phraseSelectionNl' => 'Onze ochtendkoeken']), 'magasins' => ['4', '5'], 'voir' => '5']);
$apF2P = array_column($apF2['pages'] ?? [], null, 'id');
check('siège : une phrase à lui — telle quelle en français ; Halle attend sa phrase en néerlandais, puis la reçoit',
    $code === 200 && ($apF['proposition']['phraseLibre'] ?? false) === true && ($apFP['4']['ok'] ?? true) === false && str_contains((string) ($apFP['4']['raison'] ?? ''), 'néerlandais')
    && str_contains((string) ($apFP['5']['texte'] ?? ''), 'Nos viennoiseries du matin') && $code2 === 200 && ($apF2P['4']['ok'] ?? false) === true
    && str_contains((string) ($apF2P['4']['texte'] ?? ''), 'Onze ochtendkoeken') && ($apF2['proposition']['phraseSelectionNl'] ?? '') === 'Onze ochtendkoeken', json_encode([$apFP, $apF2P]));
$quota4 = sfQuotaUtilise('4', $siJ1);
[$code, $pr] = $fr('POST', '/siege/assistant/posts', ['propositions' => [$sp1, array_replace($sp2, ['magasins' => ['4', '5']]),
    ['jour' => date('Y-m-d'), 'heure' => '20:00', 'modele' => 'fp-produit', 'produit' => 'p1', 'magasins' => ['4']]]]);
$siIds = array_merge(...array_map(static fn ($x) => $x['ids'] ?? [], $pr['posts'] ?? [[]]));
$prA = array_values(array_filter(array_map(static fn ($id) => socItem('posts', $id), $pr['posts'][0]['ids'] ?? [])));
$prA4 = array_values(array_filter($prA, static fn ($x) => ($x['shops'] ?? []) === ['4']))[0] ?? [];
$prA5 = array_values(array_filter($prA, static fn ($x) => ($x['shops'] ?? []) === ['5']))[0] ?? [];
$prB = socItem('posts', (string) ($pr['posts'][1]['id'] ?? '')) ?? [];
check('siège : « Programmer » — UN post par magasin sur sa Page (origine siège, auteur Trooper du siège), au jour et à l’heure de la carte, dans la langue de sa Page et à son prix',
    $code === 201 && ($pr['programmes'] ?? 0) === 2 && ($pr['publications'] ?? 0) === 3 && count($prA) === 2 && ($prA4['origin'] ?? '') === 'siege' && ($prA5['origin'] ?? '') === 'siege'
    && ($prA4['status'] ?? '') === 'Programmé' && ($prA4['date'] ?? '') === $siJ1 && ($prA4['time'] ?? '') === '07:30' && ($prA4['template'] ?? '') === 'fp-produit'
    && str_contains((string) ($prA4['author'] ?? ''), 'Siège (Trooper)') && ($prA4['text'] ?? 'x') === '' && str_contains((string) ($prA4['textNl'] ?? ''), 'Krokante brioche')
    && str_contains((string) ($prA5['text'] ?? ''), '4,50') && (string) ($prA4['img'] ?? '') !== '' && ($prA4['img'] ?? '') !== ($prA5['img'] ?? ''), json_encode([$code, $pr, array_map(static fn ($x) => array_intersect_key($x, array_flip(['shops', 'origin', 'status', 'time', 'text', 'textNl', 'author'])) + ['img' => substr((string) ($x['img'] ?? ''), 0, 60)], $prA)]));
check('siège : un magasin qui ne peut pas la publier est dit, les autres partent ; aujourd’hui refusé ; ni quota du magasin ni validation du réseau',
    ($prB['shops'] ?? null) === ['4'] && ($prB['time'] ?? '') === '11:00' && str_contains((string) ($pr['posts'][1]['erreur'] ?? ''), 'Wavre') && str_contains((string) ($pr['posts'][1]['erreur'] ?? ''), 'catalogue')
    && str_contains((string) ($pr['posts'][2]['erreur'] ?? ''), 'pas ouvert') && sfQuotaUtilise('4', $siJ1) === $quota4, json_encode([$pr['posts'] ?? $pr, $quota4, sfQuotaUtilise('4', $siJ1)]));
check('siège : rien n’est publié chez Meta en programmant ; chaque post est en file à son heure, pour son magasin', count($appels) === $nMetaSi
    && count(Db::rows('SELECT 1 FROM mar_sa_publication WHERE content_id = ? AND shop_id = ?', [(string) ($prA4['id'] ?? ''), '4'])) === 1, json_encode(Db::rows('SELECT shop_id, canal, statut FROM mar_sa_publication WHERE content_id = ?', [(string) ($prA4['id'] ?? '')])));
$nPostsDeja = count(socItems('posts'));
[$code, $prD] = $fr('POST', '/siege/assistant/posts', ['propositions' => [$sp1]]);
check('siège : programmé deux fois, rien n’est refait (le post du même magasin, jour, modèle et produit est reconnu)', $code === 201 && count(socItems('posts')) === $nPostsDeja
    && ($prD['posts'][0]['ids'] ?? null) === ($pr['posts'][0]['ids'] ?? []), json_encode([$prD, $pr['posts'][0]['ids'] ?? null]));
[$code, $prL] = $fr('POST', '/siege/assistant/posts', ['propositions' => [array_replace($sel, ['jour' => $siJ2])]]);
$siIds = array_merge($siIds, $prL['posts'][0]['ids'] ?? []);
$prL4 = array_values(array_filter(array_map(static fn ($id) => socItem('posts', $id), $prL['posts'][0]['ids'] ?? []), static fn ($x) => ($x['shops'] ?? []) === ['4']))[0] ?? [];
check('siège : une sélection programmée — à Halle, la phrase du réseau en néerlandais ouvre le texte, qui cite les deux produits', $code === 201 && ($prL['programmes'] ?? 0) === 1
    && str_starts_with((string) ($prL4['textNl'] ?? ''), 'Warm en huisgemaakt') && str_contains((string) ($prL4['textNl'] ?? ''), 'Croissant') && ($prL4['status'] ?? '') === 'Programmé', json_encode([$prL, $prL4['textNl'] ?? null]));
// La carte du post (18/12/2026, maquette docs/maquettes/carte-post-textes-animation) : les textes du visuel, la place du
// texte (en haut, à gauche, en bas), photo ou animation.
$svgDe = static function (array $prop, string $voir = '4') use ($fr): array {
    [$code, $r] = $fr('POST', '/siege/assistant/apercu', ['proposition' => $prop, 'magasins' => ['4', '5'], 'voir' => $voir]);
    return [$code, $r, (string) SocVaTrace::$svg];
};
$photoDe = static fn (string $svg): string => preg_match('#<g class="va-photo"[^>]*>\s*<image ([^>]*?)xlink:href#', $svg, $m) ? $m[1] : '';
[$cH, $rH, $svgH] = $svgDe(array_replace($sp1, ['position' => 'haut']));
[$cG, $rG, $svgG] = $svgDe(array_replace($sp1, ['position' => 'gauche']));
[$cB, $rB, $svgB] = $svgDe(array_replace($sp1, ['position' => 'bas']));
[$cX, $rX, $svgX] = $svgDe(array_replace($sp1, ['position' => 'milieu']));
check('carte : la place du texte — en haut, à gauche, en bas donnent trois dessins ; la carte la garde ; une place inconnue redevient « en haut »',
    $cH === 200 && $cG === 200 && $cB === 200 && $svgH !== $svgG && $svgH !== $svgB && $svgG !== $svgB && ($rG['proposition']['position'] ?? '') === 'gauche'
    && ($rB['proposition']['position'] ?? '') === 'bas' && $cX === 200 && ($rX['proposition']['position'] ?? '') === 'haut' && $svgX === $svgH,
    json_encode([$cH, $cG, $cB, $cX, $rG['proposition']['position'] ?? null, $rX['proposition']['position'] ?? null]));
check('carte : la photo garde toute la largeur (920) aux trois places ; à gauche, sous le titre réservé sur deux lignes ; en bas, en tête', $photoDe($svgH) !== ''
    && str_contains($photoDe($svgG), 'width="920"') && str_contains($photoDe($svgB), 'width="920"') && preg_match('#y="(\d+)#', $photoDe($svgB), $yB) === 1 && (int) $yB[1] <= 230, json_encode([$photoDe($svgH), $photoDe($svgG), $photoDe($svgB)]));
check('carte : les textes de Trooper rendus (accroche, titre, bandeau, pied), et pas d’animation pour une photo',
    is_array($rH['textes'] ?? null) && ($rH['textes']['titre'] ?? '') !== '' && str_contains((string) ($rH['textes']['pied'] ?? ''), 'Basiliekstraat') && array_key_exists('anime', $rH) && $rH['anime'] === null
    && ($rH['options']['positions'] ?? null) === ['haut', 'gauche', 'bas'] && array_column($rH['options']['animations'] ?? [], 'id') === ['entree', 'zoom', 'prix', 'defile']
    && ($rH['options']['textesMax']['titre'] ?? 0) === 45, json_encode([$rH['textes'] ?? null, $rH['options']['animations'] ?? null]));
$txt = ['4' => ['titre' => 'Onze brioche https://pub.example #promo', 'bandeau' => 'Vandaag open tot 19u', 'pied' => 'Grote Markt 1, Halle'], '5' => ['titre' => 'Notre brioche du jour']];
[$c4, $r4, $svg4] = $svgDe(array_replace($sp1, ['textes' => $txt]), '4');
[$c5, $r5, $svg5] = $svgDe(array_replace($sp1, ['textes' => $txt]), '5');
check('carte : les textes changés, magasin par magasin, nettoyés (ni lien ni #) ; le pied remplace l’adresse ; chaque magasin garde les siens',
    $c4 === 200 && str_contains($svg4, 'ONZE BRIOCHE') && stripos($svg4, 'pub.example') === false && stripos($svg4, 'promo') === false && str_contains($svg4, 'VANDAAG OPEN TOT 19U')
    && str_contains($svg4, 'Grote Markt 1 · Halle') && !str_contains($svg4, 'Basiliekstraat') && $c5 === 200 && str_contains($svg5, 'NOTRE BRIOCHE DU JOUR') && stripos($svg5, 'onze brioche') === false
    && ($r4['proposition']['textes']['4']['titre'] ?? '') === 'Onze brioche' && ($r4['proposition']['textes']['5']['titre'] ?? '') === 'Notre brioche du jour',
    json_encode([$r4['proposition']['textes'] ?? null]));
[$cA, $rA] = $svgDe(array_replace($sp1, ['anime' => 'zoom', 'mise' => 'etiquette', 'style' => 'x']));
check('carte : une animation (zoom) — La vitrine imposée, le SVG animé (ses @keyframes, ses polices) et sa durée (7 s)', $cA === 200 && ($rA['proposition']['mise'] ?? '') === 'vitrine'
    && ($rA['proposition']['anime'] ?? '') === 'zoom' && ($rA['anime']['modele'] ?? '') === 'zoom' && (float) ($rA['anime']['duree'] ?? 0) === 7.0
    && str_contains((string) ($rA['anime']['svg'] ?? ''), '@keyframes') && str_contains((string) ($rA['anime']['svg'] ?? ''), '@font-face') && str_starts_with((string) ($rA['image'] ?? ''), 'data:image/'),
    json_encode([$cA, $rA['proposition']['mise'] ?? null, $rA['anime']['modele'] ?? null, $rA['anime']['duree'] ?? null, $rA['error'] ?? null]));
[$cI, $rI] = $svgDe(array_replace($sp1, ['anime' => 'feu-artifice']));
check('carte : une animation inconnue est ignorée (photo)', $cI === 200 && array_key_exists('anime', $rI) && $rI['anime'] === null && ($rI['proposition']['anime'] ?? null) === null, json_encode([$cI, $rI['anime'] ?? null]));
[$cD, $rD, $svgD] = $svgDe(array_replace($sel, ['anime' => 'defile']));
check('carte : « Les produits défilent » — deux produits l’un après l’autre (2,7 s chacun), sur la vitrine', $cD === 200 && ($rD['anime']['modele'] ?? '') === 'defile'
    && abs((float) ($rD['anime']['duree'] ?? 0) - 5.4) < 0.01 && str_contains($svgD, 'va-produit-0') && str_contains($svgD, 'va-produit-1'), json_encode([$cD, $rD['anime']['duree'] ?? null, $rD['error'] ?? null, $rD['pages'] ?? null]));
[$code, $prZ] = $fr('POST', '/siege/assistant/posts', ['propositions' => [array_replace($sp1, ['produit' => 'p2', 'anime' => 'zoom', 'heure' => '09:30', 'magasins' => ['4']])]]);
$animeId = (string) ($prZ['posts'][0]['ids'][0] ?? '');
$animePost = socItem('posts', $animeId) ?? [];
check('carte : programmé en animation — le post garde son SVG animé (uploads/anime/…svg), son modèle et sa durée ; son visuel reste la photo',
    $code === 201 && ($animePost['anime']['modele'] ?? '') === 'zoom' && preg_match('#^uploads/anime/[a-f0-9]{32}\.svg$#', (string) ($animePost['anime']['fichier'] ?? '')) === 1
    && is_file(socUploadsDir() . '/' . substr((string) $animePost['anime']['fichier'], 8)) && (float) $animePost['anime']['duree'] === 7.0 && (string) ($animePost['img'] ?? '') !== '',
    json_encode([$code, $prZ, $animePost['anime'] ?? null]));
$siNettoie = static function (array $ids): void { foreach (array_filter($ids) as $x) { socItemDelete('posts', (string) $x); socUnqueue((string) $x); } };
$siNettoie($siIds);
socSettingPut('tfb_cache_catalogue_4', $catSi[0], false); socSettingPut('tfb_cache_catalogue_5', $catSi[1], false);
// Instagram (17/12/2026, maquette docs/maquettes/trooper-siege-instagram) : Halle a un compte Instagram relié, Wavre non.
$igUniqueSi = socSetting('instagram_unique'); $ids4Si = (array) (socShop('4')['ids'] ?? []);
socSettingPut('instagram_unique', false, false);
socShopPut('4', ['ids' => array_merge($ids4Si, ['instagram_user_id' => '1784100004'])]);
$canauxSi = static fn (array $ids) => array_merge(...array_map(static fn ($id) => array_map(static fn ($r) => $r['shop_id'] . ':' . $r['canal'], Db::rows('SELECT shop_id, canal FROM mar_sa_publication WHERE content_id = ? ORDER BY shop_id, canal', [$id])), $ids ?: ['-']));
$idsDe = static fn (array $pr) => array_merge(...array_map(static fn ($x) => $x['ids'] ?? [], $pr['posts'] ?? [[]]));
[$code, $si] = $fr('GET', '/siege/assistant');
$siMag = array_column($si['magasins'] ?? [], null, 'id');
check('siège Instagram : l’état dit le compte Instagram de chaque magasin (Halle oui, Wavre non), pas d’Instagram unique',
    $code === 200 && ($siMag['4']['instagram'] ?? null) === true && ($siMag['5']['instagram'] ?? null) === false && ($si['instagramUnique'] ?? null) === false, json_encode([$siMag, $si['instagramUnique'] ?? null]));
$nMetaIg = count($appels);
[$code, $pr] = $fr('POST', '/siege/assistant/posts', ['propositions' => [array_replace($sp1, ['magasins' => ['4', '5']])], 'reseaux' => ['fb' => true, 'ig' => true]]);
$igIds = $idsDe($pr); $ig4 = array_values(array_filter(array_map(static fn ($id) => socItem('posts', $id), $igIds), static fn ($x) => ($x['shops'] ?? []) === ['4']))[0] ?? [];
check('siège Instagram : Facebook + Instagram — Halle sur les deux, Wavre (sans compte) sur Facebook seulement ; 3 publications en file, rien chez Meta',
    $code === 201 && ($pr['publications'] ?? 0) === 3 && ($pr['posts'][0]['publications'] ?? 0) === 3 && ($ig4['ig'] ?? false) === true
    && $canauxSi($igIds) === ['4:fb', '4:ig', '5:fb'] && count($appels) === $nMetaIg, json_encode([$code, $pr, $canauxSi($igIds)]));
// Des posts faits pour Instagram (17/12/2026, maquette docs/maquettes/siege-instagram-modeles) : Halle reçoit son propre
// post Instagram (modèle, images, texte) ; Facebook garde le visuel et le texte de la carte ; Wavre (sans compte) n'en a pas.
$ig5 = array_values(array_filter(array_map(static fn ($id) => socItem('posts', $id), $igIds), static fn ($x) => ($x['shops'] ?? []) === ['5']))[0] ?? [];
$igP = (array) ($ig4['igPost'] ?? []);
$igTxt = (string) ($igP['text'] ?? '');
check('siège Instagram à part : Halle a son post Instagram — un modèle conseillé (un produit seul : l’éditorial), son image en fichier, autre que le visuel Facebook',
    ($igP['modele'] ?? '') === 'edito' && count((array) ($igP['media'] ?? [])) === 1 && str_starts_with((string) ($igP['media'][0]['src'] ?? ''), 'uploads/')
    && ($igP['media'][0]['src'] ?? '') !== ($ig4['img'] ?? '') && !isset($ig5['igPost']) || ($ig5['igPost'] ?? null) === null, json_encode([$igP, $ig4['img'] ?? null]));
check('… son texte Instagram suit les règles : accroche de 125 signes au plus, pas de lien, cinq hashtags au plus dont #latelierby et #halle, le lieu ; le texte Facebook ne change pas',
    $igTxt !== '' && mb_strlen(explode("\n", $igTxt)[0]) <= 125 && !preg_match('#https?://|www\.#', $igTxt) && preg_match_all('/#\w+/u', $igTxt) <= 5
    && str_contains($igTxt, '#latelierby') && str_contains($igTxt, '#halle') && str_contains($igTxt, '📍 L’Atelier By Halle') && str_contains($igTxt, 'in de winkel')
    && $igTxt !== (string) ($ig4['textNl'] ?? '') && trim((string) ($igP['alt'] ?? '')) !== '' && !array_filter(socIgRegles($igTxt), static fn ($r) => !$r['ok']), $igTxt);
Db::exec("UPDATE mar_sa_publication SET prevue_le = NOW() - INTERVAL 1 MINUTE WHERE content_id = ?", [(string) ($ig4['id'] ?? '')]);
$appels = [];
socRunQueue((string) ($ig4['id'] ?? ''));
$igM = $appelsVers('#^1784100004/media$#');
check('… à la publication : Instagram reçoit SON image, son texte et son texte alternatif ; Facebook garde son visuel et son texte',
    count($igM) === 1 && ($igM[0][2]['image_url'] ?? '') === socPublicUrl((string) $igP['media'][0]['src']) && ($igM[0][2]['caption'] ?? '') === $igTxt
    && ($igM[0][2]['alt_text'] ?? '') === (string) $igP['alt'] && ($appelsVers('#^111/photos$#')[0][2]['caption'] ?? $appelsVers('#^111/photos$#')[0][2]['message'] ?? '') !== $igTxt,
    json_encode([$igM, array_map(static fn ($a) => $a[1], $appels)]));
$siNettoie($igIds);
// Les images des trois modèles, en grand, pour les regarder (SOCIAL_DUMP_IG=<dossier> ; les captures de la maquette).
if (($dumpIg = getenv('SOCIAL_DUMP_IG')) !== false && $dumpIg !== '') {
    $nIg = sfAbPrete('4', $sp1, (string) $sp1['jour'], sfAbModeles(), [], null, false);
    foreach (['edito', 'carrousel', 'annonce'] as $mIg) {
        foreach (socIgPost('4', sfAbModeles()[$nIg['modele']], $nIg, $mIg)['images'] as $kIg => $imIg) {
            file_put_contents("$dumpIg/ig-$mIg-" . ($kIg + 1) . '.jpg', base64_decode(substr($imIg, strpos($imIg, ',') + 1)));
        }
    }
}
// L'aperçu de la carte : le post Instagram du magasin regardé (Halle), dans le modèle choisi ; Wavre, sans compte, le dit.
[$code, $ap] = $fr('POST', '/siege/assistant/apercu', ['proposition' => $sp1 + ['ig' => ['modele' => 'carrousel']], 'magasins' => ['4', '5'], 'voir' => '4', 'instagram' => true]);
$apI = (array) ($ap['instagram'] ?? []);
check('siège Instagram, la carte : le carrousel du magasin regardé — l’accroche, la matière, le rendez-vous (3 images 1080 × 1350 réduites), son texte, ses règles vertes, les trois modèles',
    $code === 200 && ($apI['ok'] ?? false) === true && ($apI['modele'] ?? '') === 'carrousel' && ($apI['conseil'] ?? '') === 'edito' && count((array) ($apI['images'] ?? [])) === 3
    && str_starts_with((string) ($apI['images'][0] ?? ''), 'data:image/') && array_column((array) ($apI['modeles'] ?? []), 'id') === ['edito', 'carrousel', 'annonce']
    && count((array) ($apI['regles'] ?? [])) === 4 && !array_filter((array) ($apI['regles'] ?? []), static fn ($r) => !$r['ok']) && ($apI['langue'] ?? '') === 'nl'
    && ($ap['proposition']['ig']['modele'] ?? null) === 'carrousel', json_encode([$code, array_diff_key($apI, ['images' => 1]), $ap['error'] ?? null]));
[$code, $ap5] = $fr('POST', '/siege/assistant/apercu', ['proposition' => $sp1, 'magasins' => ['4', '5'], 'voir' => '5', 'instagram' => true]);
check('… Wavre regardé : pas de compte Instagram, dit ; sans « instagram » demandé, rien n’est dessiné pour Instagram',
    $code === 200 && ($ap5['instagram']['ok'] ?? null) === false && str_contains((string) ($ap5['instagram']['raison'] ?? ''), 'compte Instagram')
    && array_key_exists('instagram', $sansIg = $fr('POST', '/siege/assistant/apercu', ['proposition' => $sp1, 'magasins' => ['4'], 'voir' => '4'])[1]) && $sansIg['instagram'] === null, json_encode($ap5['instagram'] ?? $ap5));
[$code, $ap] = $fr('POST', '/siege/assistant/apercu', ['proposition' => $sp1 + ['ig' => ['modele' => 'annonce', 'textes' => ['4' => "Ma phrase\n\nhttps://latelierby.be #a #b #c #d #e #f"]]], 'magasins' => ['4'], 'voir' => '4', 'instagram' => true]);
$rg = array_column((array) ($ap['instagram']['regles'] ?? []), 'ok', 'cle');
check('… un texte réécrit dans la carte est gardé, et ses règles manquées dites (le lien, six hashtags)',
    $code === 200 && ($ap['instagram']['modele'] ?? '') === 'annonce' && count((array) ($ap['instagram']['images'] ?? [])) === 1 && str_starts_with((string) ($ap['instagram']['texte'] ?? ''), 'Ma phrase')
    && $rg === ['accroche' => true, 'hashtags' => false, 'lien' => false, 'longueur' => true], json_encode([$code, $rg]));
[$code, $pr] = $fr('POST', '/siege/assistant/posts', ['propositions' => [array_replace($sp1, ['magasins' => ['4', '5'], 'ig' => ['modele' => 'carrousel', 'textes' => ['4' => "Ma phrase\nhttps://latelierby.be"]]])], 'reseaux' => ['fb' => true, 'ig' => true]]);
$igIds = $idsDe($pr);
check('… programmé avec ce texte : Halle refusé (le lien), dit ; Wavre part sur Facebook', $code === 201 && ($pr['posts'][0]['magasins'] ?? null) === ['5']
    && str_contains((string) ($pr['posts'][0]['erreur'] ?? ''), 'lien'), json_encode([$code, $pr]));
$siNettoie($igIds);
[$code, $pr] = $fr('POST', '/siege/assistant/posts', ['propositions' => [array_replace($sp1, ['magasins' => ['4'], 'ig' => ['modele' => 'carrousel', 'textes' => ['4' => "Krokant en vers.\n#latelierby"]]])], 'reseaux' => ['fb' => true, 'ig' => true]]);
$igIds = $idsDe($pr); $igC = socItem('posts', (string) ($igIds[0] ?? '')) ?? [];
Db::exec("UPDATE mar_sa_publication SET prevue_le = NOW() - INTERVAL 1 MINUTE WHERE content_id = ?", [(string) ($igC['id'] ?? '')]);
$appels = [];
socRunQueue((string) ($igC['id'] ?? ''));
$igM = $appelsVers('#^1784100004/media$#');
check('… le carrousel programmé avec un texte réécrit : 3 éléments avec leur texte alternatif, un conteneur CAROUSEL avec ce texte',
    $code === 201 && ($igC['igPost']['modele'] ?? '') === 'carrousel' && ($igC['igPost']['text'] ?? '') === "Krokant en vers.\n#latelierby"
    && count(array_filter($igM, static fn ($a) => !empty($a[2]['is_carousel_item']) && ($a[2]['alt_text'] ?? '') !== '')) === 3
    && count(array_filter($igM, static fn ($a) => ($a[2]['media_type'] ?? '') === 'CAROUSEL' && ($a[2]['caption'] ?? '') === "Krokant en vers.\n#latelierby")) === 1, json_encode([$code, $pr, $igM]));
$siNettoie($igIds);
[$code, $pr] = $fr('POST', '/siege/assistant/posts', ['propositions' => [array_replace($sp1, ['magasins' => ['4', '5']]), array_replace($sp1, ['magasins' => ['5'], 'jour' => $siJ2])], 'reseaux' => ['fb' => false, 'ig' => true]]);
$igIds = $idsDe($pr);
check('siège Instagram : Instagram seul — seuls les magasins qui ont un compte reçoivent le post ; un post sans aucun compte est refusé, dit',
    $code === 201 && ($pr['programmes'] ?? 0) === 1 && ($pr['publications'] ?? 0) === 1 && ($pr['posts'][0]['magasins'] ?? null) === ['4']
    && $canauxSi($igIds) === ['4:ig'] && str_contains((string) ($pr['posts'][0]['erreur'] ?? ''), 'Instagram') && str_contains((string) ($pr['posts'][1]['erreur'] ?? ''), 'compte Instagram'), json_encode([$code, $pr, $canauxSi($igIds)]));
$siNettoie($igIds);
[$code, $x] = $fr('POST', '/siege/assistant/posts', ['propositions' => [$sp1], 'reseaux' => ['fb' => false, 'ig' => false]]);
check('siège Instagram : aucun réseau, 422', $code === 422 && str_contains((string) ($x['error'] ?? ''), 'au moins un réseau'), json_encode([$code, $x]));
socSettingPut('instagram_unique', true, false);
[$code, $si] = $fr('GET', '/siege/assistant');
[$code2, $pr] = $fr('POST', '/siege/assistant/posts', ['propositions' => [array_replace($sp1, ['magasins' => ['4', '5']])], 'reseaux' => ['fb' => true, 'ig' => true]]);
$igIds = $idsDe($pr);
[$code3, $x] = $fr('POST', '/siege/assistant/posts', ['propositions' => [$sp1], 'reseaux' => ['fb' => false, 'ig' => true]]);
check('siège Instagram unique : aucun magasin n’a « son » Instagram ; le post part sur Facebook seulement, rien sur le compte du réseau ; Instagram seul refusé',
    $code === 200 && ($si['instagramUnique'] ?? null) === true && (array_column($si['magasins'] ?? [], 'instagram', 'id')['4'] ?? null) === false
    && $code2 === 201 && ($pr['publications'] ?? 0) === 2 && $canauxSi($igIds) === ['4:fb', '5:fb']
    && $code3 === 422 && str_contains((string) ($x['error'] ?? ''), 'un seul compte'), json_encode([$code2, $pr, $canauxSi($igIds), $code3, $x]));
$siNettoie($igIds);
socSettingPut('instagram_unique', $igUniqueSi, false);
socShopPut('4', ['ids' => $ids4Si]);
$siRep = [402, ['erreur' => 'Le budget du mois du community manager est épuisé pour cette boutique.', 'type' => 'budget']];
[$code, $b402] = $fr('POST', '/siege/assistant/propositions', ['genre' => 'proposer', 'jours' => [$siJ1], 'magasins' => ['4']]);
check('siège : budget du mois épuisé, 402 dit tel quel', $code === 402 && str_contains((string) $b402['error'], 'budget du mois'), json_encode([$code, $b402]));
TroopCm::$transport = $troopAvantSi;
$_SERVER['HTTP_X_SERVICE_TOKEN'] = 'JETON-SERVICE-TEST';

Tfb::$transport = $tfbAvantM;
socSettingPut('tfb_cache_catalogue_4', $catAvant[0], false); socSettingPut('tfb_cache_catalogue_5', $catAvant[1], false);
unset($_SERVER['HTTP_X_SERVICE_TOKEN']);
// 04/12/2026 : le socle Trooper vit sur son propre serveur ; le jeton de service des portails ne sort pas de celui du
// cockpit, Trooper présente le sien (X-Trooper-Jeton = erp_cles.trooper_jeton_service, 32 caractères au moins).
$jetonTrooper = str_repeat('T', 48);
$pdo->exec("INSERT INTO erp_cles (cle, valeur, secret, portail, integration, maj_le) VALUES ('trooper_jeton_service', '$jetonTrooper', 1, 'commun', 'Trooper', NOW())
    ON DUPLICATE KEY UPDATE valeur = VALUES(valeur)");
$_SERVER['HTTP_X_TROOPER_JETON'] = 'faux';
[$code] = $fr('GET', '/integration/pages');
check('Trooper : un jeton de Trooper faux, 401', $code === 401);
$_SERVER['HTTP_X_SERVICE_TOKEN'] = 'JETON-SERVICE-TEST';
[$code] = $fr('GET', '/integration/pages');
check('Trooper : un jeton de Trooper faux ne retombe pas sur le jeton de service (401)', $code === 401);
unset($_SERVER['HTTP_X_SERVICE_TOKEN']);
$_SERVER['HTTP_X_TROOPER_JETON'] = $jetonTrooper;
[$code, $b] = $fr('GET', '/integration/pages');
check('Trooper : son jeton lit les Pages', $code === 200 && ($b['pages'][0]['id'] ?? '') === 'marque', json_encode([$code, $b]));
$n3 = count($appels);
[$code, $b] = $fr('POST', '/integration/posts', ['texte' => 'Brioche du jour', 'pages' => ['4']]);
check('Trooper : son jeton crée un brouillon de post (POST /integration/posts, 201), rien ne part chez Meta', $code === 201
    && str_starts_with((string) ($b['post']['id'] ?? ''), 'troop-') && ($b['post']['statut'] ?? '') === 'Brouillon' && count($appels) === $n3, json_encode([$code, $b]));
$_SERVER['REQUEST_URI'] = '/marketing/social/api/v1/social/integration/franchise/sessions';
[$c1] = $fr('POST', '/integration/franchise/sessions', ['shop' => '4', 'page' => 'publier']);
[$c2] = $fr('GET', '/integration/formulaires');
check('Trooper : son jeton n’ouvre ni l’espace d’une boutique (cockpit franchisé) ni la liste des formulaires du CRM (401)', $c1 === 401 && $c2 === 401, json_encode([$c1, $c2]));
$pdo->exec("UPDATE erp_cles SET valeur = 'court' WHERE cle = 'trooper_jeton_service'");
$_SERVER['HTTP_X_TROOPER_JETON'] = 'court';
[$code] = $fr('GET', '/integration/pages');
check('Trooper : un jeton de moins de 32 caractères ne vaut rien, même juste (401)', $code === 401);
$pdo->exec("UPDATE erp_cles SET valeur = '$jetonTrooper' WHERE cle = 'trooper_jeton_service'");
unset($_SERVER['HTTP_X_TROOPER_JETON']);

echo "Posts publiés hors module sur les Pages des boutiques (10/12/2026)\n";
$hmMarque = socBrand()['ids'];
socShopPut('marque', ['ids' => array_merge($hmMarque, ['page_id' => '999'])]);
socSettingPut('hors_module', ['actif' => false, 'depuis' => date('Y-m-d', strtotime('-5 days')), 'delaiH' => 24, 'instagram' => true, 'exclues' => []], false);
socSettingPut('hors_module_guet', null, false);
$hmPng = (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
SocHm::$telecharger = static fn (string $u) => str_starts_with($u, 'https://cdn.') ? ['image/png', $hmPng] : null;
$hmAvis = [];
SocHm::$cockpit = static function (array $c) use (&$hmAvis): array {
    $hmAvis[] = $c;
    if (!empty($GLOBALS['HM_COCKPIT_MUET'])) { return [502, []]; }
    return [200, ['ok' => true, 'entree' => count($hmAvis), 'email' => ['envoye' => true, 'a' => ['gerant@exemple.be'], 'copie' => ['pierre@exemple.be'],
        'sujet' => 'Votre publication a été retirée', 'html' => !empty($c['apercu']) ? '<html>aperçu</html>' : null, 'ia' => false, 'langue' => 'fr']]];
};
$hmModule = (string) (Db::row("SELECT meta_id FROM mar_sa_publication WHERE canal = 'fb' AND shop_id = '4' AND statut = 'publie' AND meta_id LIKE '111\_%' ORDER BY id LIMIT 1")['meta_id'] ?? '');
Db::exec("INSERT INTO mar_sa_meta_objet (kind, local_id, shop_id, created_at, story_id) VALUES ('ad', 'hm-pub', '4', ?, '111_7705')", [date('Y-m-d H:i:s')]);
$GLOBALS['META_PUBLIES'] = [
    ['id' => '111_7701', 'message' => "Promo -20 % sur toutes les tartes ce week-end !!", 'created_time' => date('c', strtotime('-2 hours')), 'permalink_url' => 'https://facebook.com/111_7701',
     'full_picture' => 'https://cdn.fb/7701.jpg', 'status_type' => 'added_photos', 'attachments' => ['data' => [['media_type' => 'photo']]]],
    ['id' => '111_7702', 'message' => 'On partage !', 'created_time' => date('c', strtotime('-3 hours')), 'status_type' => 'shared_story',
     'attachments' => ['data' => [['type' => 'share', 'target' => ['id' => '999_55'], 'url' => 'https://www.facebook.com/999/posts/55']]]],
    ['id' => '111_7703', 'message' => 'Juste après une publication du module', 'created_time' => date('c', strtotime('-5 minutes'))],
    ['id' => '111_7704', 'message' => 'Trop ancien', 'created_time' => date('c', strtotime('-10 days'))],
    ['id' => '111_7705', 'message' => 'Le post d’une pub du réseau', 'created_time' => date('c', strtotime('-4 hours'))],
] + ($hmModule !== '' ? [5 => ['id' => $hmModule, 'message' => 'Publié par le module', 'created_time' => date('c', strtotime('-3 hours'))]] : []);
$GLOBALS['META_PUBLIES'] = array_values($GLOBALS['META_PUBLIES']);
$GLOBALS['SUPPRIMES'] = [];
$g = socHmGuet(true);
$hm = static fn (string $mid) => Db::row('SELECT * FROM mar_sa_hors_module WHERE meta_id = ?', [$mid]);
$hmIds = array_column(Db::rows('SELECT meta_id FROM mar_sa_hors_module ORDER BY meta_id'), 'meta_id');
check('guet : la publication hors module, la Page de Wavre (repli /posts) et les deux médias Instagram sont rangés', $g['nouveaux'] === 4
    && $hmIds === ['111_7701', '111_7702', '222_7001', 'm1', 'm2'], json_encode([$g, $hmIds]));
check('jamais rangés : une publication du module, une à moins de 20 min du module, une d’avant la date de départ, le post d’une pub du réseau',
    $hmModule !== '' && $hm($hmModule) === null && $hm('111_7703') === null && $hm('111_7704') === null && $hm('111_7705') === null, $hmModule);
$h1 = $hm('111_7701');
check('la capture est gardée (image en base, texte) et le retrait prévu 24 h après la détection', str_starts_with((string) $h1['capture'], 'data:image/png;base64,')
    && $h1['texte'] === 'Promo -20 % sur toutes les tartes ce week-end !!' && $h1['shop_id'] === '4' && $h1['etat'] === 'attente'
    && abs(strtotime((string) $h1['retrait_le']) - strtotime((string) $h1['detecte_le']) - 86400) < 5, json_encode(array_diff_key($h1, ['capture' => 1])));
check('le partage d’une publication de la marque : gardé d’office (exception)', ($hm('111_7702')['etat'] ?? '') === 'garde' && ($hm('111_7702')['par'] ?? '') === 'automatique');
check('Wavre et Instagram : la bonne boutique, le bon canal', ($hm('222_7001')['shop_id'] ?? '') === '5' && ($hm('m2')['canal'] ?? '') === 'instagram' && ($hm('m2')['shop_id'] ?? '') === '4');
Db::exec("UPDATE mar_sa_hors_module SET retrait_le = ? WHERE etat = 'attente'", [date('Y-m-d H:i:s', time() - 60)]);
$r = socHmRetraits();
check('retrait automatique ÉTEINT d’office : délai échu, rien n’est supprimé ni envoyé', $r['retires'] === 0 && !$GLOBALS['SUPPRIMES'] && !$hmAvis, json_encode([$r, $GLOBALS['SUPPRIMES']]));
[$code, $v] = $fr('GET', '/hors-module');
check('écran : chiffres, lignes sans la capture (mais dites « avec capture »), boutiques', $code === 200 && $v['kpi']['aRetirer'] === 4 && $v['kpi']['gardes'] === 1
    && !array_key_exists('capture', $v['lignes'][0]) && (bool) array_filter($v['lignes'], static fn ($l) => $l['metaId'] === '111_7701' && $l['aCapture'] === true)
    && $v['reglage']['actif'] === false, json_encode($v['kpi']));
$idM1 = (int) $hm('m1')['id'];
[$code, $b] = $fr('POST', '/hors-module/' . $idM1 . '/garder', ['motif' => 'Photo de l’équipe, validée par le consultant']);
check('« Garder » : une exception, avec son motif et qui', $code === 200 && $b['publication']['etat'] === 'garde' && $b['publication']['motif'] === 'Photo de l’équipe, validée par le consultant');
[$code] = $fr('POST', '/hors-module/' . $idM1 . '/garder');
check('garder deux fois : refusé (409)', $code === 409);
[$code] = $fr('GET', '/hors-module/999999');
check('publication inconnue : 404', $code === 404);
[$code, $b] = $fr('POST', '/hors-module/reglage', ['delaiH' => 0]);
check('réglage : un délai de grâce hors bornes est refusé (422)', $code === 422);
[$code, $b] = $fr('POST', '/hors-module/reglage', ['depuis' => date('Y-m-d', strtotime('+2 days'))]);
check('réglage : une date de départ dans le futur est refusée (422)', $code === 422);
[$code, $b] = $fr('POST', '/hors-module/reglage', ['actif' => true]);
check('allumer : la date de départ reste celle réglée', $code === 200 && $b['reglage']['actif'] === true && $b['reglage']['depuis'] === date('Y-m-d', strtotime('-5 days')));
$GLOBALS['DEL_REFUS'] = ['m2'];
$r = socHmRetraits();
$sup = array_map(static fn ($x) => $x[0] . '|' . $x[1], $GLOBALS['SUPPRIMES']);
check('allumé : les publications échues sont supprimées chez Meta, avec le jeton de LEUR Page', $r['retires'] === 2 && $r['erreurs'] === 1
    && in_array('111_7701|PT111', $sup, true) && in_array('222_7001|PT222', $sup, true) && !in_array('m1|PT111', $sup, true) && !preg_grep('/^111_7702/', $sup), json_encode([$r, $sup]));
check('Instagram refusé par Meta : « Non retiré », avec le motif', ($hm('m2')['etat'] ?? '') === 'erreur' && (string) ($hm('m2')['motif'] ?? '') !== '');
$c0 = $hmAvis[0] ?? [];
check('le Cockpit est prévenu de chaque retrait : boutique, référence, capture, nombre de retraits de l’année', count($hmAvis) === 2 && ($c0['ref'] ?? '') === '111_7701' && ($c0['shop'] ?? '') === '4'
    && str_starts_with((string) ($c0['capture'] ?? ''), 'data:image/png') && ($c0['retraitsAnnee'] ?? 0) === 1 && empty($c0['apercu']) && ($c0['canal'] ?? '') === 'facebook',
    json_encode(array_diff_key($c0, ['capture' => 1])));
check('retiré : noté (fil et e-mail du Cockpit), par « automatique »', ($hm('111_7701')['etat'] ?? '') === 'retire' && ($hm('111_7701')['avis'] ?? '') === 'ok'
    && str_contains((string) $hm('111_7701')['avis_detail'], 'e-mail envoyé à gerant@exemple.be · copie : pierre@exemple.be') && ($hm('111_7701')['par'] ?? '') === 'automatique');
$nSup = count($GLOBALS['SUPPRIMES']); $nAvis = count($hmAvis);
socHmRetraits();
check('rejoué : rien n’est supprimé ni annoncé deux fois', count($GLOBALS['SUPPRIMES']) === $nSup && count($hmAvis) === $nAvis);
$g2 = socHmGuet(true);
check('relu après le retrait : rien de rangé deux fois', $g2['nouveaux'] === 0 && (int) Db::row('SELECT COUNT(*) n FROM mar_sa_hors_module')['n'] === 5, json_encode($g2));
unset($GLOBALS['DEL_REFUS']);
$GLOBALS['HM_COCKPIT_MUET'] = true;
$idM2 = (int) $hm('m2')['id'];
[$code, $b] = $fr('POST', '/hors-module/' . $idM2 . '/retirer');
check('« Réessayer » à la main : retiré ; le Cockpit muet, l’avis reste à refaire', $code === 200 && $b['publication']['etat'] === 'retire' && $b['publication']['avis'] === 'erreur', json_encode($b));
unset($GLOBALS['HM_COCKPIT_MUET']);
$r = socHmRetraits();
check('le passage suivant refait l’avis resté sans réponse', $r['avis'] === 1 && ($hm('m2')['avis'] ?? '') === 'ok', json_encode($r));
[$code, $b] = $fr('GET', '/hors-module/' . $idM2 . '/email');
check('« Voir l’e-mail de Trooper » : un aperçu du Cockpit (rien d’écrit ni d’envoyé)', $code === 200 && $b['html'] === '<html>aperçu</html>' && !empty(end($hmAvis)['apercu']));
[$code, $b] = $fr('POST', '/hors-module/' . $idM1 . '/reprendre');
check('« Reprendre » une exception : de nouveau à retirer, le délai de grâce repart', $code === 200 && $b['publication']['etat'] === 'attente'
    && strtotime($b['publication']['retraitLe']) > time() + 86000);
[$code] = $fr('POST', '/hors-module/' . (int) $hm('111_7701')['id'] . '/garder');
check('une publication déjà retirée ne se garde pas (409)', $code === 409);
[$code, $b] = $fr('GET', '/hors-module/' . (int) $hm('111_7701')['id']);
check('la fiche d’une publication rend sa capture', $code === 200 && str_starts_with((string) $b['publication']['capture'], 'data:image/png'));
socSettingPut('hors_module', array_merge(socHmConfig(), ['actif' => false, 'exclues' => ['5']]), false);
Db::exec("DELETE FROM mar_sa_hors_module WHERE meta_id = '222_7001'");
$g3 = socHmGuet(true);
check('une boutique exclue n’est pas relue', $hm('222_7001') === null && $g3['comptes'] === 2, json_encode($g3));
socSettingPut('hors_module', null, false);
socShopPut('marque', ['ids' => $hmMarque]);
SocHm::$telecharger = null; SocHm::$cockpit = null;
$GLOBALS['META_PUBLIES'] = []; $GLOBALS['SUPPRIMES'] = [];

echo "Connexion exigée (29/11/2026 : le module était ouvert à quiconque avait l'adresse)\n";
putenv('SOCIAL_SANS_CONNEXION');
putenv('MAR_SESSION_SECRET=' . str_repeat('s', 40));
unset($_COOKIE['mar_session'], $_COOKIE['cockpit_s'], $_SERVER['HTTP_X_SERVICE_TOKEN']);
$_SERVER['REQUEST_METHOD'] = 'GET';
[$code, $b] = $fr('GET', '/state');
check('sans connexion : 401, et le refus renvoie vers le Marketing', $code === 401 && str_contains((string) ($b['message'] ?? ''), 'Marketing') && ($b['login'] ?? '') === '/marketing/', json_encode($b));
[$code, $b] = $fr('GET', '/auth');
check('GET /auth : connexion exigée, pas connecté', $code === 200 && $b['enabled'] === true && $b['authed'] === false);
$scelle = static function (array $d, string $secret): string {
    $b64 = static fn (string $raw): string => rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    $charge = $b64((string) json_encode($d));
    return $charge . '.' . $b64(hash_hmac('sha256', $charge, $secret, true));
};
$_COOKIE['mar_session'] = $scelle(['u' => 7, 'r' => 'BRAND_ADMIN', 's' => [], 'l' => 'Sam', 'e' => time() + 3600], str_repeat('s', 40));
[$code] = $fr('GET', '/state');
check('connecté au Marketing (compte réseau) : le module s’ouvre, et le journal sait qui', $code === 200 && socUser() === 'Sam');
$_COOKIE['mar_session'] = $scelle(['u' => 7, 'r' => 'SHOP_OWNER', 's' => [4], 'l' => 'X', 'e' => time() + 3600], str_repeat('s', 40));
check('une session franchisé du Marketing n’ouvre pas le module réseau', !authOk());
$_COOKIE['mar_session'] = $scelle(['u' => 7, 'r' => 'BRAND_ADMIN', 's' => [], 'l' => 'Sam', 'e' => time() - 10], str_repeat('s', 40));
check('une session échue n’ouvre rien', !authOk());
$_COOKIE['mar_session'] = $scelle(['u' => 7, 'r' => 'BRAND_ADMIN', 's' => [], 'l' => 'Sam', 'e' => time() + 3600], str_repeat('x', 40));
check('une session signée d’un autre secret n’ouvre rien', !authOk());
// Session en lecture seule (10/12/2026, le robot des captures) : `o` = 1 dans le cookie signé.
$_COOKIE['mar_session'] = $scelle(['u' => 7, 'r' => 'BRAND_ADMIN', 's' => [], 'l' => 'Robot · lecture', 'e' => time() + 3600, 'o' => 1], str_repeat('s', 40));
[$code] = $fr('GET', '/state');
check('session du Marketing en lecture seule : le module se lit (GET /state 200)', $code === 200 && authOk(), (string) $code);
$lectureEcrit = [];
foreach (['POST', 'PUT', 'PATCH', 'DELETE'] as $methode) {
    $_SERVER['REQUEST_METHOD'] = $methode;
    $lectureEcrit[$methode] = authOk();
}
$_SERVER['REQUEST_METHOD'] = 'POST';
[$code] = $fr('POST', '/state', ['changes' => []]);
check('… mais n’écrit rien (POST, PUT, PATCH, DELETE refusés ; POST /state → 401)', !in_array(true, $lectureEcrit, true) && $code === 401, json_encode([$lectureEcrit, $code]));
$_COOKIE['mar_session'] = $scelle(['u' => 7, 'r' => 'BRAND_ADMIN', 's' => [], 'l' => 'Sam', 'e' => time() + 3600], str_repeat('s', 40));
check('une session réseau entière écrit toujours (POST)', authOk());
$_SERVER['REQUEST_METHOD'] = 'GET';
unset($_COOKIE['mar_session']);
$_SERVER['HTTP_X_SERVICE_TOKEN'] = 'JETON-SERVICE-TEST';
check('Troop (jeton de service) lit tout le module en GET', authOk());
$_SERVER['REQUEST_METHOD'] = 'POST';
check('… mais n’écrit rien par les routes des écrans (POST refusé)', !authOk());
$_SERVER['HTTP_X_SERVICE_TOKEN'] = 'faux'; $_SERVER['REQUEST_METHOD'] = 'GET';
check('un faux jeton de service n’ouvre rien', !authOk());
unset($_SERVER['HTTP_X_SERVICE_TOKEN']);
$_SERVER['HTTP_X_TROOPER_JETON'] = $jetonTrooper;
[$code] = $fr('GET', '/state');
check('le socle Trooper (son jeton) lit tout le module en GET : /state répond', $code === 200 && authOk(), (string) $code);
$_SERVER['REQUEST_METHOD'] = 'POST';
[$code] = $fr('POST', '/state', ['changes' => []]);
check('… mais n’écrit rien par les routes des écrans (POST /state refusé, 401)', $code === 401 && !authOk(), (string) $code);
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['HTTP_X_TROOPER_JETON'] = 'faux';
$_COOKIE['mar_session'] = $scelle(['u' => 7, 'r' => 'BRAND_ADMIN', 's' => [], 'l' => 'Sam', 'e' => time() + 3600], str_repeat('s', 40));
[$code] = $fr('GET', '/state');
check('un faux jeton de Trooper n’ouvre rien, même avec une session réseau du Marketing (pas de repli)', $code === 401 && !authOk(), (string) $code);
unset($_COOKIE['mar_session'], $_SERVER['HTTP_X_TROOPER_JETON']);
putenv('MAR_SESSION_SECRET'); putenv('SOCIAL_SANS_CONNEXION=1');

echo "Assistant « Nouvelle publicité »\n";
// Brouillon : un par personne, rendu tel qu'il a été enregistré (ordre des clés compris : colonne texte, pas JSON).
[$code, $b] = $fr('GET', '/pub/brouillon');
check('brouillon : aucun au départ', $code === 200 && $b['brouillon'] === null, json_encode($b));
$brouillon = ['zeta' => 1, 'name' => 'Cougnous', 'alpha' => ['b' => 2, 'a' => 1], 'shops' => ['5', '4']];
[$code, $b] = $fr('PUT', '/pub/brouillon', ['spec' => $brouillon, 'etape' => 3]);
[, $b2] = $fr('GET', '/pub/brouillon');
check('brouillon : enregistré et relu à l’identique (ordre des clés gardé), étape et heure', $code === 200 && json_encode($b2['brouillon']['spec']) === json_encode($brouillon)
    && $b2['brouillon']['etape'] === 3 && preg_match('/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/', (string) $b2['brouillon']['maj']) === 1, json_encode($b2));
[$code] = $fr('PUT', '/pub/brouillon', ['etape' => 2]);
check('brouillon sans description : refusé (400)', $code === 400);
$fr('DELETE', '/pub/brouillon');
check('brouillon fermé', $fr('GET', '/pub/brouillon')[1]['brouillon'] === null);

// Liens et UTM.
socStateSave(['meta' => ['ids' => ['4' => ['ad_account_id' => 'act_1001', 'pixel_id' => 'PX4'], '5' => ['ad_account_id' => '1002', 'pixel_id' => 'PX5']]]]);
[$code, $b] = $fr('POST', '/pub/liens', ['spec' => ['shops' => ['5', '4', 'inconnue'], 'lienMode' => 'webshop', 'utmAuto' => true, 'campaign' => 'bo-1']]);
check('lien « webshop de la boutique » : ?shop={n° de caisse}, une ligne par boutique, ordre des boutiques', $code === 200 && count($b['liens']) === 2
    && $b['liens'][0]['lien'] === 'https://webshop.atelierby.be/?shop=5' && $b['liens'][1]['lien'] === 'https://webshop.atelierby.be/?shop=4', json_encode($b));
check('UTM écrits d’après l’opération et la boutique', ($b['liens'][1]['urlTags'] ?? '') === 'utm_source=facebook&utm_medium=paid&utm_campaign=automne&utm_content=halle'
    && socPubSlug('Noël 2026 · Cougnous & bûches') === 'noel-2026-cougnous-buches',
    (string) ($b['liens'][1]['urlTags'] ?? ''));
check('UTM hors opération : « hors-operation » ; UTM saisis gardés quand le suivi auto est coupé',
    str_contains(socPubUrlTags(['utmAuto' => true], socShop('5')), 'utm_campaign=hors-operation&utm_content=wavre')
    && socPubUrlTags(['utmAuto' => false, 'urlTags' => 'utm_source=x'], socShop('5')) === 'utm_source=x');
$lp = socPubLien(['lienMode' => 'produit', 'lienProduit' => ['id' => 12, 'categoryId' => 23000]], socShop('4'));
check('lien « produit du webshop » : la fiche du produit dans le webshop de la boutique', str_contains($lp, '?shop=4') && str_contains($lp, 'product=12') && str_contains($lp, 'open=product'), $lp);
check('lien « adresse libre » : la même pour toutes', socPubLien(['lienMode' => 'libre', 'link' => 'https://www.latelierby.be/fetes'], socShop('5')) === 'https://www.latelierby.be/fetes');

// Répartition entre boutiques.
[$code, $b] = $fr('POST', '/pub/repartition', ['shops' => ['4', '5'], 'total' => 15, 'mode' => 'egal']);
check('répartition à parts égales : 7,50 + 7,50', $code === 200 && $b['parts'] === ['4' => 7.5, '5' => 7.5] && $b['mode'] === 'egal', json_encode($b));
check('répartition : les centimes tombent juste', array_sum(socPubRepartition(['4', '5'], 10.01, 'egal')['parts']) === 10.01);
$tfbAvant3 = Tfb::$transport; $ventesPanne = false;
Tfb::$transport = static function (string $m, string $url) use (&$ventesPanne): array {
    if (preg_match('#/shops/(4|5)/statistics/sales/product-category-groups#', $url, $mm)) {
        if ($ventesPanne && $mm[1] === '5') { return [500, '{"message":"Server Error"}']; }
        return [200, json_encode($mm[1] === '4' ? [['sales_value' => '200.00'], ['sales_value' => '100.00']] : [['sales_value' => '100.00']])];
    }
    return [404, '{}'];
};
socSettingPut('pub_ventes_28j', null, false);
[$code, $b] = $fr('POST', '/pub/repartition', ['shops' => ['4', '5'], 'total' => 20, 'mode' => 'ventes']);
check('répartition selon les ventes (CA de caisse sur 28 jours) : 300 € et 100 € → 15 € et 5 €', $b['mode'] === 'ventes' && $b['parts'] === ['4' => 15.0, '5' => 5.0]
    && $b['ca'] === ['4' => 300.0, '5' => 100.0] && $b['note'] === null, json_encode($b));
socSettingPut('pub_ventes_28j', null, false); $ventesPanne = true;
$b = socPubRepartition(['4', '5'], 20, 'ventes');
check('ventes illisibles : parts égales, et c’est dit', $b['mode'] === 'egal' && $b['parts'] === ['4' => 10.0, '5' => 10.0] && str_contains((string) $b['note'], 'parts égales') && $b['erreurs'], json_encode($b));
Tfb::$transport = $tfbAvant3; socSettingPut('pub_ventes_28j', null, false);

// Contrôles avant envoi.
$liensVus = [];
SocPubHttp::$transport = static function (string $u) use (&$liensVus): int { $liensVus[] = $u; return str_contains($u, 'cassee') ? 404 : 200; };
$demain = date('Y-m-d', strtotime('+1 day'));
$specPub = ['name' => 'Cougnous', 'adName' => 'Cougnous de Noël · site', 'campaign' => 'bo-1', 'objective' => 'OUTCOME_TRAFFIC', 'goal' => 'LINK_CLICKS', 'dest' => 'WEBSITE',
    'status' => 'PAUSED', 'adStatus' => 'PAUSED', 'special' => [], 'bid' => 'LOWEST_COST_WITHOUT_CAP', 'bidAmount' => 0, 'spendCap' => 0, 'budgetLevel' => 'adset',
    'budgetType' => 'daily', 'amount' => 15, 'budgets' => ['4' => 12, '5' => 3], 'account' => 'boutique', 'shops' => ['4', '5'], 'radius' => ['4' => 10, '5' => 8],
    'start' => $demain, 'end' => date('Y-m-d', strtotime('+16 days')), 'startTime' => '07:00', 'endTime' => '22:00', 'ageMin' => 25, 'ageMax' => 65, 'gender' => 'all',
    'interests' => [], 'platforms' => ['facebook', 'instagram'], 'advantage' => true, 'dsaB' => "L'Atelier By", 'dsaP' => "L'Atelier By", 'crea' => 'new', 'post' => null,
    'media' => ['kind' => 'image', 'items' => [['src' => 'img/illus/products/cake.png', 'w' => 1200, 'h' => 1200, 'name' => 'Cougnou']]],
    'message' => 'Le cougnou cuit chaque matin à {boutique}.', 'headline' => 'Cougnous de Noël à commander', 'description' => 'Retrait en boutique dès le 6/12',
    'messageNl' => '', 'headlineNl' => '', 'descriptionNl' => '', 'lang' => 'shop', 'lienMode' => 'webshop', 'utmAuto' => true, 'link' => '', 'cta' => 'ORDER_NOW',
    'urlTags' => '', 'leadForm' => '', 'pixel' => false, 'variants' => [], 'publics' => ['visiteurs' => 'exclure']];
[$code, $b] = $fr('POST', '/pub/controles', ['spec' => $specPub]);
$textes = array_column($b['controles'], 'texte');
$deErreur = array_values(array_filter($b['controles'], static fn ($x) => $x['niveau'] === 'erreur'));
check('contrôles : description de 31 caractères = erreur, avec l’étape à corriger (4)', (bool) array_filter($deErreur, static fn ($x) => str_contains($x['texte'], 'La description fait 31 caractères') && $x['etape'] === 4), json_encode($textes));
check('contrôles : Halle (bilingue) sans texte NL = erreur « version néerlandaise obligatoire »', (bool) array_filter($deErreur, static fn ($x) => str_contains($x['texte'], 'néerlandaise obligatoire pour Halle')), json_encode($textes));
check('contrôles : zones de Halle et Wavre qui se chevauchent = conseil, étape 2',
    (bool) array_filter($b['controles'], static fn ($x) => $x['niveau'] === 'conseil' && $x['etape'] === 2 && str_contains($x['texte'], 'se chevauchent'))
    === (socPubChevauchement(10, 8, socPubKm(socShop('4')['geo'], socShop('5')['geo'])) >= 0.5), json_encode($textes));
check('contrôles : liens vérifiés une fois chacun (code 200), ligne « ok »', count($liensVus) === 2 && str_contains((string) end($textes), 'Lien vérifié (200)')
    && str_contains((string) end($textes), 'image 1200 × 1200'), json_encode([$liensVus, end($textes)]));
check('contrôles : erreurs d’abord, conseils ensuite, ok en dernier', array_column($b['controles'], 'niveau') === array_merge(
    array_fill(0, $b['erreurs'], 'erreur'), array_fill(0, $b['conseils'], 'conseil'), ['ok']), json_encode(array_column($b['controles'], 'niveau')));
$specOk = array_merge($specPub, ['description' => 'Retrait dès le 6/12', 'messageNl' => 'De cougnou, elke ochtend gebakken in {boutique}.', 'radius' => ['4' => 5, '5' => 5]]);
check('contrôles : texte NL et description courte → plus aucune erreur', socPubControles($specOk)['erreurs'] === 0, json_encode(socPubControles($specOk)['controles']));
check('contrôles : lien qui répond 404 = erreur ; début passé = erreur', ($x = socPubControles(array_merge($specOk, ['lienMode' => 'libre', 'link' => 'https://www.latelierby.be/cassee', 'start' => '2020-01-01'])))['erreurs'] === 2
    && str_contains(json_encode($x['controles'], JSON_UNESCAPED_UNICODE), 'répond 404'), json_encode($x['controles'], JSON_UNESCAPED_UNICODE));
check('contrôles : image trop petite = erreur ; carrée sur Instagram = conseil story',
    ($x = socPubControles(array_merge($specOk, ['media' => ['kind' => 'image', 'items' => [['src' => 'img/x.png', 'w' => 500, 'h' => 500]]]])))['erreurs'] === 1
    && str_contains(json_encode($x['controles'], JSON_UNESCAPED_UNICODE), 'Story'), json_encode($x['controles'], JSON_UNESCAPED_UNICODE));

// Création chez Meta : budget par boutique, lien et UTM de chaque boutique, visuel de la médiathèque, publics.
$appels = [];
socStateSave(['changes' => ['ads' => ['upsert' => [['id' => 'apub', 'name' => 'Cougnous de Noël · site', 'campaign' => 'bo-1', 'objective' => 'Trafic', 'shops' => ['4', '5'],
    'scope' => 'boutique', 'budgetType' => 'quotidien', 'budget' => 15, 'cap' => 0, 'spent' => 0, 'start' => $specOk['start'], 'end' => $specOk['end'], 'status' => 'En pause',
    'radius' => 5, 'post' => null, 'dark' => true, 'spec' => $specOk]]]]]);
$apub = socItem('ads', 'apub');
$bud = static fn (string $act) => array_map(static fn ($a) => (int) ($a[2]['daily_budget'] ?? 0), $appelsVers('#^' . $act . '/adsets$#'));
check('nouvelle pub créée en pause', $apub['status'] === 'En pause', (string) ($apub['reason'] ?? ''));
check('budget par boutique : Halle 12 € (2 langues → 6 € chacune), Wavre 3 €', $bud('act_1001') === [600, 600] && $bud('act_1002') === [300], json_encode([$bud('act_1001'), $bud('act_1002')]));
$crea4 = $appelsVers('#^act_1001/adcreatives$#')[0][2] ?? []; $crea5 = $appelsVers('#^act_1002/adcreatives$#')[0][2] ?? [];
$spec4 = json_decode((string) ($crea4['object_story_spec'] ?? '{}'), true); $spec5 = json_decode((string) ($crea5['object_story_spec'] ?? '{}'), true);
check('lien de chaque boutique (son webshop) et ses UTM sur la créa', ($spec4['link_data']['link'] ?? '') === 'https://webshop.atelierby.be/?shop=4'
    && ($spec5['link_data']['link'] ?? '') === 'https://webshop.atelierby.be/?shop=5' && str_contains((string) ($crea5['url_tags'] ?? ''), 'utm_content=wavre'), json_encode([$spec4['link_data']['link'] ?? null, $crea5['url_tags'] ?? null]));
check('visuel de la médiathèque (sans post du module) : image envoyée, hash sur la créa', ($spec5['link_data']['image_hash'] ?? '') === 'HASH1');
check('{boutique} devient le nom de la boutique, version NL pour Halle', str_contains((string) ($spec5['link_data']['message'] ?? ''), 'à Wavre')
    && (bool) array_filter($appelsVers('#^act_1001/adcreatives$#'), static fn ($a) => str_contains((string) $a[2]['object_story_spec'], 'gebakken in Halle')));
$ca = $appelsVers('#^act_\d+/customaudiences$#');
$t5 = json_decode((string) ($appelsVers('#^act_1002/adsets$#')[0][2]['targeting'] ?? '{}'), true);
check('public « visiteurs du webshop » exclu : créé une fois par compte (pixel de la boutique), dans le ciblage', count($ca) === 2
    && str_contains((string) $ca[0][2]['rule'], '"type":"pixel"') && isset($t5['excluded_custom_audiences'][0]['id']), json_encode([count($ca), $t5['excluded_custom_audiences'] ?? null]));
check('heures de début et de fin de l’assistant', str_contains((string) ($appelsVers('#^act_1002/adsets$#')[0][2]['start_time'] ?? ''), 'T07:00:00'));
$appels = [];
socStateSave(['changes' => ['ads' => ['upsert' => [array_merge($apub, ['id' => 'apub2', 'spec' => array_merge($specOk, ['objective' => 'OUTCOME_ENGAGEMENT', 'goal' => 'CONVERSATIONS',
    'dest' => 'MESSENGER', 'cta' => 'MESSAGE_PAGE', 'shops' => ['5'], 'budgets' => ['5' => 5]])])]]]]);
$cta = json_decode((string) ($appelsVers('#^act_1002/adcreatives$#')[0][2]['object_story_spec'] ?? '{}'), true)['link_data']['call_to_action'] ?? [];
check('« Envoyer un message » : la conversation Messenger (app_destination), pas une adresse', ($cta['value']['app_destination'] ?? '') === 'MESSENGER', json_encode($cta));
check('publics : mémorisés (pas recréés à la pub suivante)', !$appelsVers('#^act_\d+/customaudiences$#'));
socStateSave(['changes' => ['ads' => ['delete' => ['apub', 'apub2']]]]);

// Estimation de Meta.
$GLOBALS['ESTIMATIONS'] = [];
[$code, $b] = $fr('POST', '/pub/estimation', ['spec' => $specOk]);
check('estimation de Meta (delivery_estimate) : public cumulé, courbe lue au budget de chaque boutique (12 € et 3 € par jour, interpolée)',
    $b['source'] === 'meta' && $b['audience'] === [18000, 34000] && $b['portee'] === (1100 + 350) * 16 && $b['resultats'] === (37 + 11) * 16
    && count($GLOBALS['ESTIMATIONS']) === 2 && isset($GLOBALS['ESTIMATIONS'][0]['geo_locations']), json_encode($b));

// Traduction NL proposée par l'IA, à relire ; une variable changée est écartée.
$iaAvant = SocIa::$transport; $cleAvant = socSetting('anthropic_api_key');
socSettingPut('anthropic_api_key', 'sk-test-pub', true); socSettingPut('ia_modele', 'claude-opus-9', false);
SocIa::$transport = static fn () => [200, json_encode(['stop_reason' => 'end_turn', 'content' => [['type' => 'text', 'text' => json_encode(
    ['message' => 'De cougnou, elke ochtend gebakken in Halle.', 'headline' => 'Kerstcougnous bestellen', 'description' => 'Afhalen vanaf 6/12'])]]])];
[$code, $b] = $fr('POST', '/pub/traduire', ['message' => 'Le cougnou, cuit chaque matin à {boutique}.', 'headline' => 'Cougnous de Noël à commander', 'description' => 'Retrait dès le 6/12']);
check('traduire en NL : titre et description proposés ; texte qui perd {boutique} écarté et dit', $code === 200 && $b['nl']['headline'] === 'Kerstcougnous bestellen'
    && $b['nl']['message'] === '' && count($b['remarques']) === 1, json_encode($b));
[$code] = $fr('POST', '/pub/traduire', []);
check('traduire sans texte : 400', $code === 400);
SocIa::$transport = $iaAvant; SocPubHttp::$transport = null;
socSettingPut('anthropic_api_key', $cleAvant, true); socSettingPut('ia_modele', null, false);
check('publics proposés : le CRM est indisponible tant que le consentement RGPD n’est pas confirmé', (bool) array_filter($fr('GET', '/pub/publics')[1]['publics'], static fn ($x) => $x['id'] === 'crm' && !empty($x['indisponible'])));

echo "Vérification des posts par le community manager de la marque (10/12/2026)\n";
// Sam, 08/12/2026 : « le community manager Trooper doit vérifier les posts, à chaque post émis et une fois par semaine » ;
// maquettes validées le 10/12/2026 : posts de Trooper et du siège, pas des franchisés ; il conseille, il ne bloque pas.
unset($_SERVER['HTTP_X_TROOPER_JETON']);
$_SERVER['HTTP_X_SERVICE_TOKEN'] = 'JETON-SERVICE-TEST';
$rg = socVerifReglages();
check('vérification : réglages par défaut — à chaque post, passe le lundi à 08:00, posts de Trooper et du siège, conseiller, 8 contrôles',
    $rg['emission'] && $rg['hebdo'] && $rg['jour'] === 1 && $rg['heure'] === '08:00' && $rg['portee'] === ['trooper' => true, 'siege' => true, 'franchise' => false]
    && $rg['mode'] === 'conseiller' && count(array_filter($rg['controles'])) === 8, json_encode($rg));
[$code] = $fr('PUT', '/verifications/reglages', ['heure' => '25:00']);
check('vérification : une heure illisible est refusée (422)', $code === 422);
[$code, $b] = $fr('PUT', '/verifications/reglages', ['portee' => ['franchise' => true], 'adresses' => 'siege@atelierby.be, pdg@atelierby.be', 'rapport' => true]);
check('vérification : les posts des franchisés restent hors de portée ; adresses du siège gardées', $code === 200 && $b['reglages']['portee']['franchise'] === false
    && $b['reglages']['adresses'] === ['siege@atelierby.be', 'pdg@atelierby.be'] && str_starts_with((string) $b['prochainePasse'], date('Y-m-d', strtotime('next monday'))) === (date('w') !== '1' || date('H:i') >= '08:00'), json_encode($b));
socStateSave(['shops' => [['id' => '4', 'langs' => ['nl']]]]);
$iaAvantV = SocIa::$transport; $cleAvantV = socSetting('anthropic_api_key');
socSettingPut('anthropic_api_key', '', true);
// À chaque post émis : une mission en attente, rien de plus dans la requête.
$jV = date('Y-m-d', strtotime('+3 days'));
[$code, $b] = $fr('POST', '/integration/posts', ['texte' => "Proeverij in onze winkel in Halle! Elke zaterdag kunt u onze brioche komen proeven, met -20% op alle brioches. Info: https://concurrent.example/promo @boulangerie", 'pages' => ['4']]);
$vid = (string) ($b['post']['id'] ?? '');
$att = Db::rows('SELECT etat, declencheur, source FROM mar_sa_verification WHERE post_id = ?', [$vid]);
check('vérification : un post émis par Trooper ouvre une mission en attente (source trooper), le brouillon est créé quand même', $code === 201 && count($att) === 1
    && $att[0]['etat'] === 'attente' && $att[0]['declencheur'] === 'emission' && $att[0]['source'] === 'trooper', json_encode($att));
$fr('POST', '/integration/posts/' . $vid . '/programmer', ['date' => $jV, 'heure' => '09:00']);
check('vérification : le même post programmé sans changer son contenu (date mise à part) ne double pas la mission en attente',
    (int) Db::row("SELECT COUNT(*) n FROM mar_sa_verification WHERE post_id = ? AND etat = 'attente'", [$vid])['n'] === 1);
$t = socVerifTraiter(200);
[$code, $b] = $fr('GET', '/verifications/posts/' . $vid);
$cv = array_column($b['verification']['controles'] ?? [], null, 'cle');
check('vérification : la mission est faite par le cron — 8 contrôles, à corriger', $t['faites'] >= 1 && $code === 200 && count($cv) === 8
    && $b['verification']['verdict'] === 'a_corriger' && $b['post']['aJour'] === true, json_encode($b));
check('vérification : « -20% » sans offre du réseau rattachée → prix à corriger (majeure)', ($cv['prix']['ok'] ?? null) === false && $cv['prix']['gravite'] === 'majeure'
    && str_contains($cv['prix']['detail'], 'Campagnes › Offres'), json_encode($cv['prix'] ?? null));
check('vérification : lien et mention externes → à corriger, le webshop seul est permis', ($cv['liens']['ok'] ?? null) === false
    && str_contains($cv['liens']['detail'], 'concurrent.example') && str_contains($cv['liens']['detail'], '@boulangerie'), json_encode($cv['liens'] ?? null));
check('vérification : Page de Halle en néerlandais, texte néerlandais → langue conforme', ($cv['langue']['ok'] ?? null) === true, json_encode($cv['langue'] ?? null));
check('vérification : sans l’IA, logo, typographies et orthographe ne sont jamais dits conformes (non vérifiés)', array_key_exists('ton', $cv) && $cv['ton']['ok'] === null
    && ($cv['logo']['ok'] ?? 1) === true && str_contains($b['verification']['resume'], 'points signalés, à votre appréciation'), json_encode([$cv['ton'] ?? null, $b['verification']['resume']], JSON_UNESCAPED_UNICODE));
check('vérification : sans l’IA, la correction proposée retire le lien et la mention externes, le reste mot pour mot', is_array($b['verification']['correction'])
    && !str_contains($b['verification']['correction']['texte'], 'concurrent.example') && str_contains($b['verification']['correction']['texte'], '-20% op alle brioches')
    && $b['verification']['correction']['avant']['texte'] === socItem('posts', $vid)['text'], json_encode($b['verification']['correction'] ?? null));
check('vérification : pour information — le post garde sa date et son statut, rien n’est retenu à la publication', socItem('posts', $vid)['status'] === 'Programmé'
    && socItem('posts', $vid)['date'] === $jV && !function_exists('socVerifRetenu')
    && !str_contains((string) file_get_contents(__DIR__ . '/../src/publish.php'), 'socVerifRetenu('));
// Pour information (17/12/2026, maquette docs/maquettes/verification-cm-information) : le mode « Bloquer » n'existe plus.
$rgAvantV = socSetting('verification_cm');
socSettingPut('verification_cm', array_replace(socVerifReglages(), ['mode' => 'bloquer']), false);
check('vérification : un « bloquer » enregistré avant le 17/12/2026 se lit « conseiller »', socVerifReglages()['mode'] === 'conseiller');
socSettingPut('verification_cm', $rgAvantV, false);
[$code, $b] = $fr('PUT', '/verifications/reglages', ['mode' => 'bloquer']);
check('vérification : un écran qui envoie encore « bloquer » garde « conseiller »', $code === 200 && $b['reglages']['mode'] === 'conseiller', json_encode($b['reglages'] ?? null));
// Appliquer la correction : le texte remplacé, le post repart en vérification.
[$code, $b] = $fr('POST', '/verifications/posts/' . $vid . '/suite', ['suite' => 'appliquer']);
$cv2 = array_column($b['verification']['controles'] ?? [], null, 'cle');
check('vérification : « Appliquer la correction » remplace le texte et revérifie — liens conformes, la remise reste à corriger', $code === 200
    && !str_contains(socItem('posts', $vid)['text'], 'concurrent') && ($cv2['liens']['ok'] ?? null) === true && ($cv2['prix']['ok'] ?? null) === false
    && $b['verification']['declencheur'] === 'manuel' && count($b['missions']) >= 2 && !$b['enCours'], json_encode($b));
[$code, $b] = $fr('POST', '/verifications/posts/' . $vid . '/suite', ['suite' => 'appliquer']);
check('vérification : rien à appliquer de plus (409)', $code === 409);
[$code, $b] = $fr('POST', '/verifications/posts/' . $vid . '/suite', ['suite' => 'garder']);
check('vérification : « Garder tel quel » est noté (qui, quand)', $code === 200 && $b['verification']['suite'] === 'gardee' && $b['verification']['suitePar'] !== null);
// Langue : un texte français sur la Page néerlandaise de Halle.
[$code, $b] = $fr('POST', '/integration/posts', ['texte' => 'Découvrez notre nouvelle brioche, cuite chaque matin dans la boutique pour vous et votre famille.', 'pages' => ['4']]);
$vid2 = (string) ($b['post']['id'] ?? '');
[$code, $b] = $fr('POST', '/verifications/posts/' . $vid2);
$cv3 = array_column($b['verification']['controles'] ?? [], null, 'cle');
check('vérification : un texte français sur la Page de Halle (néerlandais) → langue à corriger (majeure)', ($cv3['langue']['ok'] ?? null) === false
    && $cv3['langue']['gravite'] === 'majeure' && str_contains($cv3['langue']['detail'], 'néerlandais'), json_encode($cv3['langue'] ?? null));
// Dates : une date annoncée après la fin de la promotion.
$pP = socItem('posts', $vid2);
$pP['promo'] = ['kind' => 'remise', 'value' => 10, 'label' => '-10 %', 'from' => date('Y-m-d'), 'to' => date('Y-m-d', strtotime('+5 days'))];
$pP['textNl'] = 'Tot ' . date('j', strtotime('+20 days')) . ' ' . ['', 'januari', 'februari', 'maart', 'april', 'mei', 'juni', 'juli', 'augustus', 'september', 'oktober', 'november', 'december'][(int) date('n', strtotime('+20 days'))] . ', tot dan!';
socItemPut('posts', $pP);
$l = socVerifMaintenant(socItem('posts', $vid2), 'manuel');
$cv4 = array_column($l['controles'], null, 'cle');
check('vérification : « Tot … » après la fin de la promotion → dates à corriger', ($cv4['dates']['ok'] ?? null) === false && str_contains($cv4['dates']['detail'], 'promotion finit'), json_encode($cv4['dates'] ?? null));
check('vérification : Halle publie le texte néerlandais quand il existe → la langue redevient conforme', ($cv4['langue']['ok'] ?? null) === true, json_encode($cv4['langue'] ?? null));
// Les posts des franchisés et les reposts ne sont pas relus.
check('vérification : portée — Trooper, siège ; ni franchisé, ni repost, ni dark post', socVerifSource(['id' => 'troop-x']) === 'trooper' && socVerifSource(['id' => 'p1']) === 'siege'
    && !socVerifEnPortee(['id' => 'f1', 'origin' => 'franchise']) && socVerifSource(['id' => 'r1', 'origin' => 'repost']) === null && socVerifSource(['id' => 'd1', 'dark' => true]) === null);
$avantF = (int) Db::row('SELECT COUNT(*) n FROM mar_sa_verification')['n'];
socVerifSignaler(null, ['id' => 'fV1', 'origin' => 'franchise', 'status' => 'Programmé', 'text' => 'x', 'shops' => ['4']]);
check('vérification : un post de franchisé émis n’ouvre aucune mission', (int) Db::row('SELECT COUNT(*) n FROM mar_sa_verification')['n'] === $avantF);
// Un post du siège (éditeur, POST /state) : une mission aussi.
$pS = ['id' => 'pverif1', 'type' => 'Libre', 'title' => 'Nos fêtes en boutique', 'status' => 'Programmé', 'date' => $jV, 'time' => '12:00', 'text' => 'Nos fêtes en boutique : venez vous régaler !',
    'textNl' => '', 'shops' => ['5'], 'marque' => false, 'ch' => ['5' => ['fb' => true, 'ig' => false]], 'fb' => true, 'ig' => false, 'media' => []];
socStateSave(['changes' => ['posts' => ['upsert' => [$pS]]]]);
check('vérification : un post du siège enregistré dans l’éditeur ouvre une mission (source siège)', (string) (Db::row('SELECT source FROM mar_sa_verification WHERE post_id = ?', ['pverif1'])['source'] ?? '') === 'siege');
// L'IA : elle juge l'orthographe et propose la correction ; elle ne renverse pas un fait du serveur.
socSettingPut('anthropic_api_key', 'sk-test-verif', true); socSettingPut('ia_modele', 'claude-opus-9', false);
$iaCorps = null;
SocIa::$transport = static function (string $m, string $url, array $h, ?string $body) use (&$iaCorps): array {
    $iaCorps = json_decode((string) $body, true);
    return [200, json_encode(['stop_reason' => 'end_turn', 'model' => 'claude-opus-9', 'content' => [['type' => 'text', 'text' => json_encode([
        'logo' => ['ok' => true, 'gravite' => 'aucune', 'detail' => 'ok'], 'typo' => ['ok' => true, 'gravite' => 'aucune', 'detail' => 'ok'],
        'photo' => ['ok' => true, 'gravite' => 'aucune', 'detail' => 'ok'], 'ton' => ['ok' => false, 'gravite' => 'mineure', 'detail' => 'Une faute : « régalé ».'],
        'corrige' => true, 'texte' => 'Nos fêtes en boutique : venez vous régaler !!', 'texteNl' => 'IA invente un texte', 'raisons' => ['Orthographe.']])]]])];
};
[$code, $b] = $fr('POST', '/verifications/posts/pverif1');
$cv5 = array_column($b['verification']['controles'] ?? [], null, 'cle');
check('vérification : avec l’IA, l’orthographe est jugée et la correction proposée ; un texte vide reste vide', ($cv5['ton']['ok'] ?? null) === false
    && $b['verification']['ia'] === 'claude-opus-9' && ($b['verification']['correction']['texteNl'] ?? 'x') === '' && ($b['verification']['correction']['texte'] ?? '') === 'Nos fêtes en boutique : venez vous régaler !!', json_encode($b['verification']));
check('vérification : les faits du serveur partent avec la demande à l’IA', str_contains((string) json_encode($iaCorps, JSON_UNESCAPED_UNICODE), "Contrôles du serveur"));
$iaTexte = (string) json_encode($iaCorps, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
// La fiche du magasin (17/12/2026, le cas de Corbais) : l'adresse et les heures de la Page (Wavre, de l'API des boutiques) partent avec la demande.
check('vérification : la fiche du magasin (adresse, heures) part avec la demande à l’IA, dite source officielle', str_contains($iaTexte, '"adresse\\":\\"Place Bosch 3, 1300 Wavre')
    && str_contains($iaTexte, '"heures\\":\\"7h00–19h00') && str_contains($iaTexte, 'source officielle du magasin'), mb_substr($iaTexte, (int) mb_strpos($iaTexte, 'Post (JSON)'), 700));
check('vérification : un point de l’IA est « signalé, à votre appréciation »', str_contains($b['verification']['resume'], 'Un point signalé, à votre appréciation'), $b['verification']['resume']);

SocIa::$transport = static fn () => [200, json_encode(['stop_reason' => 'end_turn', 'content' => [['type' => 'text', 'text' => json_encode([
    'logo' => ['ok' => true, 'gravite' => 'aucune', 'detail' => ''], 'typo' => ['ok' => true, 'gravite' => 'aucune', 'detail' => ''], 'photo' => ['ok' => true, 'gravite' => 'aucune', 'detail' => ''],
    'ton' => ['ok' => true, 'gravite' => 'aucune', 'detail' => ''], 'corrige' => true, 'texte' => 'Nos fêtes à {ville} !', 'texteNl' => '', 'raisons' => []])]]])];
$l = socVerifMaintenant(socItem('posts', 'pverif1'), 'manuel');
check('vérification : une correction de l’IA qui ajoute une variable est écartée', $l['correction'] === null, json_encode($l['correction']));
// La passe de la semaine et son rapport.
SocIa::$transport = $iaAvantV; socSettingPut('anthropic_api_key', $cleAvantV ?? '', true); socSettingPut('ia_modele', null, false);
$mails = [];
SocVerifMail::$transport = static function (string $a, string $sujet, string $html) use (&$mails): bool { $mails[] = [$a, $sujet, $html]; return true; };
socSettingPut('verification_cm_passe', null, false);
$lundi8 = strtotime('monday this week 08:00');
check('vérification : avant l’heure de la passe, rien', socVerifPasseSiDue($lundi8 - 60) === null || date('w') === '1');
$passe = socVerifPasseSiDue($lundi8 + 120);
check('vérification : la passe du lundi relit les posts programmés des 14 jours (Trooper et siège) et envoie le rapport au siège', is_array($passe) && $passe['posts'] >= 2
    && count($mails) === 2 && $mails[0][0] === 'siege@atelierby.be' && str_contains($mails[0][1], 'Vérification des posts') && str_contains($mails[0][2], 'Nos fêtes en boutique'), json_encode([$passe, count($mails)]));
check('vérification : le rapport dit « signalé », plus « à corriger »', str_contains($mails[0][2], 'Signalé') && str_contains($mails[0][2], 'signalés :') && !str_contains($mails[0][2], 'orriger'), mb_substr($mails[0][2], 0, 400));
check('vérification : la passe ne se refait pas la même semaine', socVerifPasseSiDue($lundi8 + 600) === null);
check('vérification : une passe manquée de plus de 6 heures n’est pas rattrapée', (static function () use ($lundi8) { socSettingPut('verification_cm_passe', null, false); $r = socVerifPasseSiDue($lundi8 + 7 * 3600); return $r === null; })());
SocVerifMail::$transport = null;
[$code, $b] = $fr('GET', '/verifications/semaine', [], ['du' => date('Y-m-d')]);
$ls = array_column($b['lignes'] ?? [], null, 'postId');
check('vérification : rapport de la semaine — tuiles, une ligne par post relu (sa dernière vérification), source et motifs', $code === 200 && $b['tuiles']['relus'] === count($b['lignes'])
    && isset($ls[$vid], $ls['pverif1']) && $ls[$vid]['source'] === 'trooper' && $ls['pverif1']['source'] === 'siege' && $b['du'] === date('Y-m-d', strtotime('monday this week')), json_encode($b));
[$code, $b] = $fr('GET', '/verifications', [], ['depuis' => date('Y-m-d', strtotime('-1 day'))]);
check('vérification : Trooper lit ses missions (GET /verifications), chacune nommée « Mission Trooper »', $code === 200 && count($b['missions']) >= 5
    && str_starts_with($b['missions'][0]['mission'], 'Mission Trooper') && !isset($b['missions'][0]['correction']));
[$code] = $fr('GET', '/verifications/posts/inconnu-xyz');
[$code2] = $fr('POST', '/verifications/posts/inconnu-xyz');
check('vérification : un post inconnu — la vue répond vide, revérifier 404', $code === 200 && $code2 === 404);
socStateSave(['shops' => [['id' => '4', 'langs' => ['fr']]]]);

echo "Publication par le community manager\n";
// Les tables du 18/12/2026 (plan docs/superpowers/plans/2026-12-18-publication-fb-ig-agent-cm.md, tâche 1).
check('tables cm', Db::hasTable('mar_sa_cm_conversation', true) && Db::hasTable('mar_sa_validation', true) && Db::hasTable('mar_sa_releve', true));
// La conversation, une question à la fois (tâche 2) : ouverte depuis le calendrier au lundi qui vient ; le meilleur
// créneau est celui de « Ce qui marche » (réglage reco_cache, posé ici : lundi 11:30).
$cmLundi = date('Y-m-d', strtotime('next monday'));
$cmRecoAvant = socSetting('reco_cache');
socSettingPut('reco_cache', ['le' => time(), 'data' => ['conseil' => ['jour' => 'Lundi', 'creneau' => 'Midi (11 – 14 h)', 'date' => $cmLundi, 'heure' => '11:30']]], false);
$cmRep = static fn (string $id, string $cle, mixed $v) => $fr('POST', '/siege/publications/conversations/' . $id . '/reponses', ['cle' => $cle, 'valeur' => $v]);
[$code, $cv] = $fr('POST', '/siege/publications/conversations', ['origine' => 'calendrier', 'date' => $cmLundi]);
$q = $cv['question'] ?? [];
check('cm question 1', $code === 201 && ($q['cle'] ?? '') === 'type' && ($q['texte'] ?? '') === 'On publie quoi ?'
    && array_column($q['choix'], 'libelle', 'valeur') === ['post' => 'Post photo', 'story' => 'Story', 'reel' => 'Reel', 'carrousel' => 'Carrousel', 'evenement' => 'Événement'], json_encode($cv));
check('cm : le jour du calendrier est connu, pas redemandé (« Depuis le calendrier : lundi … »), étape 1 sur 3', str_starts_with((string) $cv['connu'], 'Depuis le calendrier : lundi ')
    && $cv['etape'] === 1 && ((array) $cv['contexte'])['date'] === $cmLundi, json_encode($cv));
$cmId = (string) $cv['id'];
$cmRep($cmId, 'type', 'story');
[, $cv] = $cmRep($cmId, 'source', 'video_ecran');
check('cm : après la source, le magasin (avant le film : la régie liste les vidéos écran d’un magasin)', ($cv['question']['cle'] ?? '') === 'magasin'
    && in_array('4', array_column($cv['question']['choix'], 'valeur'), true), json_encode($cv['question']));
[, $cv] = $cmRep($cmId, 'magasin', '4');
check('cm : « Laquelle ? » — la liste vient de la régie pour ce magasin (réponse libre)', ($cv['question']['cle'] ?? '') === 'film' && $cv['question']['libre'] === true
    && str_starts_with($cv['question']['texte'], 'Laquelle ?') && ($cv['question']['magasin'] ?? '') === '4', json_encode($cv['question']));
[$code] = $cmRep($cmId, 'film', ['filmId' => '../x', 'nom' => 'x']);
[$code2] = $cmRep($cmId, 'film', ['filmId' => 'f-buche', 'nom' => 'x', 'video' => 'javascript:alert(1)']);
check('cm : un film sans identifiant propre, ou une vidéo qui n’est pas https, est refusé (422)', $code === 422 && $code2 === 422);
[, $cv] = $cmRep($cmId, 'film', ['filmId' => 'f-buche', 'nom' => 'Bûche praliné', 'duree' => 7.5, 'video' => 'https://regie.test/media/buche-ecran.mp4']);
check('cm : après story, vidéo écran, magasin et film, la question des réseaux (Instagram relié : les trois choix), étape 2', ($cv['question']['cle'] ?? '') === 'reseaux'
    && array_column($cv['question']['choix'], 'valeur') === ['fb', 'ig', 'les_deux'] && $cv['etape'] === 2
    && str_contains((string) $cv['connu'], 'story · vidéo écran « Bûche praliné » · Halle'), json_encode($cv));
[, $cv] = $cmRep($cmId, 'reseaux', 'les_deux');
$q = $cv['question'] ?? [];
check('cm : « Quand ? » au jour du calendrier — le meilleur créneau (« Lundi … · 11:30 ») et une autre heure, pas « Maintenant »', ($q['cle'] ?? '') === 'quand'
    && array_column($q['choix'], 'valeur') === ['creneau', 'autre'] && preg_match('/^Lundi \d{1,2} \S+ · 11:30$/u', (string) $q['choix'][0]['libelle']) === 1, json_encode($q));
[$code, $b] = $cmRep($cmId, 'type', 'story');
check('cm : répondre à une question déjà passée (type, alors que la question est « Quand ? ») → 409', $code === 409 && str_contains((string) $b['error'], 'Quand'), json_encode([$code, $b]));
[$code] = $cmRep($cmId, 'quand', '2020-01-01 10:00');
check('cm : une heure passée est refusée (422)', $code === 422);
[, $cv] = $cmRep($cmId, 'quand', 'creneau');
check('cm : le meilleur créneau retenu — lundi 11:30', (((array) $cv['reponses'])['quand'] ?? '') === $cmLundi . ' 11:30' && ($cv['question']['cle'] ?? '') === 'boost', json_encode($cv));
[$code] = $cmRep($cmId, 'boost', 'abc');
[$code2] = $cmRep($cmId, 'boost', '50');
check('cm : boost « abc » → 422, et sous 1 € → 422', $code === 422 && $code2 === 422, json_encode([$code, $code2]));
[$code, $b] = $cmRep($cmId, 'boost', '2000');
check('cm : une story ne se booste pas encore (le module ne sait booster qu’un post du fil) → 422, et la question n’offre que « Non »', $code === 422
    && str_contains((string) ($b['error'] ?? ''), 'story'), json_encode([$code, $b]));
[$code, $cv] = $cmRep($cmId, 'boost', '0');
check('cm : tout est connu — plus de question, étape 3 (aperçu)', $code === 200 && $cv['question'] === null && $cv['etape'] === 3 && ((array) $cv['reponses'])['boost'] === 0, json_encode($cv));
// Depuis la régie (« Publier en story ») : type, source, film et magasin connus, il commence aux réseaux (a2).
[$code, $cr] = $fr('POST', '/siege/publications/conversations', ['origine' => 'regie', 'filmId' => 'f-buche', 'nom' => 'Bûche praliné', 'duree' => 7.5, 'magasin' => '4']);
check('cm : ouverte depuis la régie, la première question est celle des réseaux', $code === 201 && ($cr['question']['cle'] ?? '') === 'reseaux'
    && $cr['connu'] === 'Depuis l’affichage dynamique : story · vidéo écran « Bûche praliné » · Halle', json_encode($cr));
[$code] = $fr('POST', '/siege/publications/conversations', ['origine' => 'regie', 'filmId' => 'f-buche']);
check('cm : la régie sans magasin → 422', $code === 422);
$cmRegie = (string) $cr['id'];
$cmRep($cmRegie, 'reseaux', 'fb');
// Reprise sur un autre poste : la dernière conversation en cours, à sa dernière question, ce qui est répondu résumé en tête.
[$code, $ec] = $fr('GET', '/siege/publications/conversations/en-cours');
$ec = $ec['conversation'] ?? [];
check('cm : en-cours rend la même conversation avec ses réponses, à la dernière question (« On reprend … Quand ? »)', $code === 200 && ($ec['id'] ?? '') === $cmRegie
    && (((array) $ec['reponses'])['reseaux'] ?? '') === 'fb' && ($ec['question']['cle'] ?? '') === 'quand'
    && str_starts_with((string) $ec['question']['texte'], 'On reprend où on s’était arrêtés.') && str_starts_with((string) $ec['connu'], 'Commencée aujourd’hui à '), json_encode($ec));
[$code] = $cmRep($cmRegie, 'reseaux', 'les_deux');
check('cm : (reprise) une réponse à une question déjà répondue est refusée (409), rien n’est reposé', $code === 409
    && (((array) $fr('GET', '/siege/publications/conversations/' . $cmRegie)[1]['reponses'])['reseaux'] ?? '') === 'fb');
[$code, $cv] = $fr('POST', '/siege/publications/conversations', ['origine' => 'calendrier']);
check('cm : sans jour du calendrier, « Maintenant » est proposé à la question « Quand ? »', $code === 201);
[$code, $cp] = $cmRep((string) $cv['id'], 'type', 'post');
check('cm : type post → abandonnée, avec la phrase du lot 1 (gardée : relue, elle la redit)', $code === 200 && $cp['statut'] === 'abandonnee' && $cp['question'] === null
    && ($cp['message'] ?? '') === 'Pas encore : seule la story passe par moi pour l’instant. Utilisez Créer un post.'
    && ($fr('GET', '/siege/publications/conversations/' . $cv['id'])[1]['message'] ?? '') === $cp['message'], json_encode($cp));
[$code] = $cmRep((string) $cv['id'], 'source', 'video_ecran');
check('cm : une conversation close ne prend plus de réponse (409)', $code === 409);
[$code, $ca] = $fr('POST', '/siege/publications/conversations', ['origine' => 'calendrier', 'magasin' => '5']);
$cmRep((string) $ca['id'], 'type', 'story'); $cmRep((string) $ca['id'], 'source', 'animation');
[, $ca] = $cmRep((string) $ca['id'], 'film', 'creer');
check('cm : « Mon animation » — « Créer une animation » ouvre l’éditeur, la question attend', ($ca['ouvrir'] ?? '') === 'editeur' && ($ca['question']['cle'] ?? '') === 'film'
    && in_array('creer', array_column($ca['question']['choix'], 'valeur'), true), json_encode($ca));
$cmRep((string) $ca['id'], 'film', ['filmId' => 'anim-1', 'nom' => 'Mon animation', 'duree' => 5]);
[, $ca] = $fr('GET', '/siege/publications/conversations/' . $ca['id']);
check('cm : Wavre (sans Instagram) — Facebook seulement, et le magasin du contexte n’est pas redemandé', ($ca['question']['cle'] ?? '') === 'reseaux'
    && array_column($ca['question']['choix'], 'valeur') === ['fb'], json_encode($ca['question']));
[$code, $b] = $fr('POST', '/siege/publications/conversations/' . $ca['id'] . '/abandon');
check('cm : abandonner', $code === 200 && $b['statut'] === 'abandonnee');
// Soumettre au franchiseur (tâche 3) : la vidéo rendue par la régie est versée dans la médiathèque de TF Buddy
// (18/12/2026, Sam : « ovh n'existe pas, tout est via la médiathèque, api tfbuddy »), rien n'entre dans la file.
$cmSoum = static fn (string $id, array $b) => $fr('POST', '/siege/publications/conversations/' . $id . '/soumettre', $b);
// La régie simulée : ses stories rendues, sur ce serveur (http://127.0.0.1:8080/signage/stories/<rendu>.mp4|.jpg).
$cmRendu = str_repeat('a1', 12); $cmRenduNonMp4 = str_repeat('b2', 12); $cmRenduRefuse = str_repeat('c3', 12);
$cmRegieLus = [];
SocRegie::$transport = static function (string $url) use (&$cmRegieLus, $cmRendu, $cmRenduNonMp4, $cmRenduRefuse): array {
    $cmRegieLus[] = $url;
    if (!preg_match('#^http://127\.0\.0\.1:8080/signage/stories/([a-f0-9]{24})\.(mp4|jpg)$#', $url, $m)) { return [404, '']; }
    if (!in_array($m[1], [$cmRendu, $cmRenduNonMp4, $cmRenduRefuse], true)) { return [404, '404 — introuvable']; }
    if ($m[2] === 'jpg') { return [200, "\xFF\xD8\xFF\xE0" . str_repeat('j', 64)]; }
    return [200, $m[1] === $cmRenduNonMp4 ? '<html>pas une vidéo</html>' : "\x00\x00\x00\x18ftypisom" . str_repeat('v', 256)];
};
// TF Buddy simulé : la médiathèque (dépôt, liens signés), le reste à la recette générale.
$cmTfbAvant = Tfb::$transport; $cmTfbEnvois = []; $cmTfbProchain = 900;
Tfb::$transport = static function (string $m, string $url, array $h, ?string $body) use (&$cmTfbEnvois, &$cmTfbProchain, $cmTfbAvant, $cmRenduRefuse): array {
    $p = (string) parse_url($url, PHP_URL_PATH);
    if ($m === 'POST' && $p === '/api/v1/admin/media-library') {
        $d = json_decode((string) $body, true);
        $cmTfbEnvois[] = $d;
        if (str_contains(json_encode($d), $cmRenduRefuse)) { return [422, json_encode(['error' => ['code' => 'MEDIA_INVALID', 'message' => 'Media invalide']])]; }
        return [200, json_encode(['data' => ['id' => $cmTfbProchain++, 'duplicate' => false]])];
    }
    if ($m === 'GET' && preg_match('#^/api/v1/media-library/(\d+)/preview$#', $p, $mm)) {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
        return [200, json_encode(['data' => ['url' => 'https://cdn.tfbuddy.test/' . $mm[1] . (isset($q['variant']) ? '-' . $q['variant'] . '.jpg' : '.mp4') . '?sig=1']])];
    }
    return $cmTfbAvant($m, $url, $h, $body);
};
$cmVideoDe = static fn (string $rendu) => 'https://185.180.206.46/signage/stories/' . $rendu . '.mp4';
$cmVideo = $cmVideoDe($cmRendu);
[$code] = $cmSoum($cmId, ['video' => 'http://ailleurs/x.mp4']);
[$code2] = $cmSoum($cmId, ['video' => 'https://185.180.206.46/signage/stories/' . $cmRendu . '.mov']);
check('cm soumettre : une vidéo qui n’est pas une story de la régie (…/stories/<rendu>.mp4) → 422, pas un MP4 → 422', $code === 422 && $code2 === 422, json_encode([$code, $code2]));
[$code, $b] = $cmSoum($cmId, ['video' => $cmVideoDe(str_repeat('d4', 12))]);
check('cm soumettre : la régie ne rend pas ce rendu → 422, « relancez le rendu », rien de versé', $code === 422 && str_contains((string) $b['error'], 'relancez le rendu') && $cmTfbEnvois === [], json_encode($b));
[$code, $b] = $cmSoum($cmId, ['video' => $cmVideoDe($cmRenduNonMp4)]);
check('cm soumettre : le fichier de la régie n’est pas un MP4 → 422, rien de versé', $code === 422 && str_contains((string) $b['error'], 'MP4') && $cmTfbEnvois === [], json_encode($b));
$cmRegieLus = [];
[$code, $b] = $cmSoum($cmRegie, ['video' => $cmVideo]);
check('cm soumettre : une question reste (« Quand ? ») → 409, sans lire la régie ni rien verser', $code === 409 && str_contains((string) $b['error'], 'Quand')
    && $cmRegieLus === [] && $cmTfbEnvois === [], json_encode([$code, $b]));
[$code, $b] = $cmSoum($cmId, ['video' => $cmVideoDe($cmRenduRefuse)]);
[, $cvRef] = $fr('GET', '/siege/publications/conversations/' . $cmId);
check('cm soumettre : TF Buddy refuse le média → 502 avec sa raison, la conversation reste en cours', $code === 502 && str_contains((string) $b['error'], 'Media invalide')
    && $cvRef['statut'] === 'en_cours', json_encode([$code, $b]));
$cmTfbEnvois = [];
$cmApercu = 'https://185.180.206.46/signage/stories/' . $cmRendu . '.jpg';
[$code, $b] = $cmSoum($cmId, ['video' => $cmVideo, 'apercu' => $cmApercu]);
$cmContent = (string) ($b['contentId'] ?? '');
check('cm soumettre → 201 {contentId}', $code === 201 && $cmContent !== '', json_encode([$code, $b]));
$cmRow = Db::row('SELECT * FROM mar_sa_content WHERE id = ?', [$cmContent]) ?? [];
$cmData = json_decode((string) ($cmRow['data'] ?? '{}'), true) ?: [];
$cmEcranV = '/marketing/social/api/v1/social/siege/publications/medias/' . $cmContent . '/video';
$cmEcranA = '/marketing/social/api/v1/social/siege/publications/medias/' . $cmContent . '/apercu';
$cmEnvoi = $cmTfbEnvois[0] ?? [];
$cmChamps = array_column($cmEnvoi['champs'] ?? [], 1, 0);
check('cm soumettre : la story est versée dans la médiathèque de TF Buddy (un envoi : MP4 1080 × 1920 et son image, catégorie Stories, usage réseaux sociaux)',
    count($cmTfbEnvois) === 1 && ($cmChamps['title'] ?? '') === 'Story · Bûche praliné · Halle' && ($cmChamps['category'] ?? '') === 'Stories'
    && json_decode((string) ($cmChamps['profile'] ?? ''), true) === ['category' => 'Stories', 'usages' => ['social']]
    && ($cmChamps['video_width'] ?? '') === '1080' && ($cmChamps['video_height'] ?? '') === '1920' && str_contains((string) ($cmChamps['description'] ?? ''), $cmRendu)
    && ($cmEnvoi['fichiers']['file']['type'] ?? '') === 'video/mp4' && ($cmEnvoi['fichiers']['poster']['type'] ?? '') === 'image/jpeg', json_encode($cmTfbEnvois));
check('cm soumettre : le post est « À valider », Story, data.origine cm, story seule, le média de TF Buddy et ses liens pour les écrans', ($cmRow['statut'] ?? '') === 'À valider'
    && ($cmRow['type'] ?? '') === 'Story' && ($cmData['origine'] ?? '') === 'cm' && ($cmData['story'] ?? '') === 'seule' && ($cmData['storyVideo'] ?? '') === $cmEcranV
    && ($cmData['storyImg'] ?? '') === $cmEcranA && ($cmData['img'] ?? '') === $cmEcranA && (int) ($cmData['storyTfbId'] ?? 0) === 900
    && ($cmData['storyRendu'] ?? '') === $cmRendu && ($cmRow['boutiques'] ?? '') === '4' && (int) $cmRow['facebook'] === 1 && (int) $cmRow['instagram'] === 1
    && ($cmData['ch']['4'] ?? null) === ['fb' => true, 'ig' => true] && ($cmData['conversation'] ?? '') === $cmId && ($cmData['filmId'] ?? '') === 'f-buche'
    && (int) ($cmData['boost'] ?? -1) === 0 && ($cmData['source'] ?? '') === 'video_ecran' && ($cmData['filmNom'] ?? '') === 'Bûche praliné'
    && ($cmData['duree'] ?? null) === 7.5 && ($cmData['sourceVideo'] ?? '') === 'https://regie.test/media/buche-ecran.mp4', json_encode([$cmRow['statut'] ?? null, $cmData]));
$cmState = $fr('GET', '/state')[1];
check('cm : le calendrier du siège reçoit la story dans /state (origine, vidéo, aperçu, source, film, durée) ; params.cm_valideurs = []',
    count(array_filter($cmState['posts'], static fn ($p) => $p['id'] === $cmContent && ($p['origine'] ?? '') === 'cm' && ($p['storyVideo'] ?? '') === $cmEcranV
        && ($p['storyImg'] ?? '') === $cmEcranA && ($p['filmNom'] ?? '') === 'Bûche praliné')) === 1 && ($cmState['params']['cm_valideurs'] ?? null) === []);
$cmVal = Db::row('SELECT * FROM mar_sa_validation WHERE content_id = ?', [$cmContent]) ?? [];
check('cm soumettre : validation en attente, échéance = lundi 11:30, sans boost', ($cmVal['statut'] ?? '') === 'en_attente'
    && ($cmVal['echeance'] ?? '') === $cmLundi . ' 11:30:00' && (int) ($cmVal['boost_centimes'] ?? -1) === 0
    && ($cmRow['date_pub'] ?? '') === $cmLundi && ($cmRow['heure'] ?? '') === '11:30', json_encode($cmVal));
check('cm soumettre : rien dans la file de publication', (int) Db::row('SELECT COUNT(*) n FROM mar_sa_publication WHERE content_id = ?', [$cmContent])['n'] === 0);
[, $cv] = $fr('GET', '/siege/publications/conversations/' . $cmId);
[$code] = $cmSoum($cmId, ['video' => $cmVideo]);
check('cm soumettre : la conversation passe « soumise », avec son post ; la resoumettre → 409', $cv['statut'] === 'soumise' && $cv['contentId'] === $cmContent && $code === 409, json_encode($cv));
[$code, $rv] = $fr('GET', '/siege/publications/medias/' . $cmContent . '/video');
[$code2, $ra] = $fr('GET', '/siege/publications/medias/' . $cmContent . '/apercu');
[$code3] = $fr('GET', '/siege/publications/medias/inconnu/video');
check('cm : les écrans lisent la story par la route du Social, qui renvoie vers un lien frais de TF Buddy (vidéo : l’original ; aperçu : le poster) ; post inconnu → 404',
    $code === 302 && $rv instanceof SocRedirection && $rv->url === 'https://cdn.tfbuddy.test/900.mp4?sig=1'
    && $code2 === 302 && $ra instanceof SocRedirection && $ra->url === 'https://cdn.tfbuddy.test/900-poster.jpg?sig=1' && $code3 === 404,
    json_encode([$code, $rv instanceof SocRedirection ? $rv->url : $rv, $code2, $code3]));
$scelleCm = static function (array $d, string $secret): string {
    $b64 = static fn (string $raw): string => rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    $charge = $b64((string) json_encode($d));
    return $charge . '.' . $b64(hash_hmac('sha256', $charge, $secret, true));
};
// Valider, refuser, expirer (tâche 4 ; Review Focus 1 à 3). Troop simulé : la pub des posts (pub_engager), comptée.
$cmTroopAvant = TroopCm::$transport; $cmEngage = [];
TroopCm::$transport = static function (array $c) use (&$cmEngage): array {
    if ($c['op'] === 'pub_engager') { $cmEngage[] = $c; return [200, ['reel' => (float) $c['montre'], 'deja' => false]]; }
    if ($c['op'] === 'pub_liberer') { return [200, ['rendu' => true]]; }
    return [200, ['budget' => ['epuise' => false]]];
};
$cmMetaAvant = Meta::$transport; $cmMeta = [];
Meta::$transport = static function (string $m, string $url, array $p) use (&$cmMeta, $cmMetaAvant): array {
    $cmMeta[] = [$m, preg_replace('#^https://graph\.facebook\.com/v[\d.]+/#', '', $url), $p];
    return $cmMetaAvant($m, $url, $p);
};
$cmDec = static fn (string $cid, string $d, array $b = []) => $fr('POST', '/siege/publications/validations/' . $cid . '/' . $d, $b);
$cmFile = static fn (string $cid) => Db::rows('SELECT shop_id, canal, statut, meta_id, code_erreur, erreur FROM mar_sa_publication WHERE content_id = ? ORDER BY canal', [$cid]);
// Une story de la régie, prête et soumise : rend son contentId.
$cmPrete = static function (string $quand, string $reseaux = 'fb', string $boost = '0') use ($fr, $cmRep, $cmSoum, $cmVideo): string {
    [, $c] = $fr('POST', '/siege/publications/conversations', ['origine' => 'regie', 'filmId' => 'f-buche', 'nom' => 'Bûche praliné', 'duree' => 7.5, 'magasin' => '4']);
    $cmRep((string) $c['id'], 'reseaux', $reseaux); $cmRep((string) $c['id'], 'quand', $quand); $cmRep((string) $c['id'], 'boost', $boost);
    [, $b] = $cmSoum((string) $c['id'], ['video' => $cmVideo]);
    return (string) ($b['contentId'] ?? '');
};
$cmDemain = date('Y-m-d', strtotime('+1 day'));
[$code, $b] = $fr('GET', '/siege/publications/validations');
$cmLigne = array_values(array_filter(is_array($b) && array_is_list($b) ? $b : [], static fn ($v) => $v['contentId'] === $cmContent))[0] ?? [];
check('cm validations : la story attend, avec son magasin, ses réseaux, son heure (l’échéance) et son boost', $code === 200 && ($cmLigne['statut'] ?? '') === 'en_attente'
    && ($cmLigne['magasin']['nom'] ?? '') === 'Halle' && ($cmLigne['reseaux'] ?? []) === ['fb', 'ig'] && ($cmLigne['echeance'] ?? '') === $cmLundi . ' 11:30'
    && ($cmLigne['boost'] ?? -1) === 0 && ($cmLigne['storyVideo'] ?? '') === $cmEcranV, json_encode($b));
[$code] = $cmDec($cmContent, 'refuser');
[$code2] = $cmDec($cmContent, 'corriger', ['motif' => '  ']);
check('cm refuser ou corriger sans motif → 422', $code === 422 && $code2 === 422, json_encode([$code, $code2]));
// Les valideurs désignés (Paramètres & connexions › Droits) : une autre personne → 403.
putenv('MAR_SESSION_SECRET=' . str_repeat('s', 40));
[$code, $b] = $fr('POST', '/parametres', ['cm_valideurs' => ['42', ' ', 42, '42']]);
check('cm_valideurs s’enregistre par les paramètres (page Droits) : une liste d’identifiants en chaînes', $code === 200 && ($b['params']['cm_valideurs'] ?? null) === ['42'], json_encode($b['params']['cm_valideurs'] ?? null));
$_COOKIE['mar_session'] = $scelleCm(['u' => 7, 'r' => 'BRAND_ADMIN', 's' => [], 'l' => 'Sam', 'e' => time() + 3600], str_repeat('s', 40));
[$code, $b] = $cmDec($cmContent, 'approuver');
unset($_COOKIE['mar_session']);
[$code2] = $cmDec($cmContent, 'approuver');
check('cm valideurs = [42] : la personne 7 → 403, sans session → 403, rien n’est décidé', $code === 403 && $code2 === 403
    && Db::row('SELECT statut FROM mar_sa_validation WHERE content_id = ?', [$cmContent])['statut'] === 'en_attente', json_encode([$code, $b, $code2]));
$_COOKIE['mar_session'] = $scelleCm(['u' => 42, 'r' => 'BRAND_ADMIN', 's' => [], 'l' => 'Valideur', 'e' => time() + 3600], str_repeat('s', 40));
[$code, $b] = $cmDec($cmContent, 'approuver');
unset($_COOKIE['mar_session']);
socSettingDelete('cm_valideurs');
$cmRow = socItem('posts', $cmContent) ?? [];
check('cm approuver (valideur 42) → la story programmée : une ligne fb_story et une ig_story pour Halle, à lundi 11:30', $code === 200 && ($b['statut'] ?? '') === 'approuvee'
    && array_map(static fn ($r) => $r['shop_id'] . ':' . $r['canal'], $cmFile($cmContent)) === ['4:fb_story', '4:ig_story'] && ($cmRow['status'] ?? '') === 'Programmé'
    && Db::row('SELECT MIN(prevue_le) p FROM mar_sa_publication WHERE content_id = ?', [$cmContent])['p'] === $cmLundi . ' 11:30:00'
    && Db::row('SELECT decidee_par FROM mar_sa_validation WHERE content_id = ?', [$cmContent])['decidee_par'] === '42', json_encode([$code, $b, $cmFile($cmContent)]));
check('cm approuver : une story sans boost — rien n’est réservé chez Troop', count($cmEngage) === 0
    && (int) Db::row('SELECT COUNT(*) n FROM mar_sa_pub_post WHERE post_id = ?', [$cmContent])['n'] === 0, json_encode($cmEngage));
[$code, $b] = $cmDec($cmContent, 'approuver');
check('cm approuver une seconde fois (double clic, deux onglets) → 409 ; toujours 2 lignes, aucun boost', $code === 409 && count($cmFile($cmContent)) === 2 && count($cmEngage) === 0, json_encode([$code, $b]));
check('cm : chaque décision est au journal', (int) Db::row("SELECT COUNT(*) n FROM mar_sa_activite WHERE quoi = 'Community manager' AND detail LIKE ?", ['%approuvée%'])['n'] >= 1);
// Approuver après l'heure prévue (le cron d'expiration pas encore passé) : refusé, expirée, rien dans la file.
$cmTard = $cmPrete($cmDemain . ' 09:00');
Db::exec('UPDATE mar_sa_validation SET echeance = ? WHERE content_id = ?', [date('Y-m-d H:i:s', time() - 60), $cmTard]);
[$code, $b] = $cmDec($cmTard, 'approuver');
check('cm approuver après l’échéance → 409 « L’heure prévue est passée : rien n’est publié. », expirée, 0 ligne', $code === 409
    && $b['error'] === 'L’heure prévue est passée : rien n’est publié.' && Db::row('SELECT statut FROM mar_sa_validation WHERE content_id = ?', [$cmTard])['statut'] === 'expiree'
    && $cmFile($cmTard) === [] && (socItem('posts', $cmTard)['status'] ?? '') === 'Expiré', json_encode([$code, $b]));
// La file ne publie jamais un post du community manager qui n'est pas approuvé, même si une ligne y est.
$cmGarde = $cmPrete($cmDemain . ' 09:30');
Db::exec('INSERT INTO mar_sa_publication (content_id, shop_id, canal, prevue_le, statut, maj_le) VALUES (?,?,?,?,?,?)',
    [$cmGarde, '4', 'fb_story', date('Y-m-d H:i:s', time() - 60), 'attente', date('Y-m-d H:i:s')]);
$cmMeta = [];
socRunQueue($cmGarde);
check('cm : une ligne de file glissée à la main pour une story en attente → socRunQueue n’appelle pas Meta, la ligne est retirée', $cmMeta === [] && $cmFile($cmGarde) === []
    && (socItem('posts', $cmGarde)['status'] ?? '') === 'À valider', json_encode([$cmMeta, $cmFile($cmGarde)]));
// L'expiration au cron.
Db::exec('UPDATE mar_sa_validation SET echeance = ? WHERE content_id = ?', [date('Y-m-d H:i:s', time() - 60), $cmGarde]);
$n1 = socCmPubExpirer(); $n2 = socCmPubExpirer();
check('cm expirer : 1 story échue → expirée, le post « Expiré » ; relancé → 0', $n1 === 1 && $n2 === 0 && (socItem('posts', $cmGarde)['status'] ?? '') === 'Expiré'
    && Db::row('SELECT statut FROM mar_sa_validation WHERE content_id = ?', [$cmGarde])['statut'] === 'expiree', json_encode([$n1, $n2]));
// Corriger : la conversation se rouvre à « Quand ? » ; resoumise, la même story ; puis refusée.
$cmCorr = $cmPrete($cmDemain . ' 10:00', 'les_deux');
[$code, $b] = $cmDec($cmCorr, 'corriger', ['motif' => 'Plutôt l’après-midi.']);
$cmConvId = (string) (socItem('posts', $cmCorr)['conversation'] ?? '');
[, $cv] = $fr('GET', '/siege/publications/conversations/' . $cmConvId);
check('cm corriger → « à corriger », le post en brouillon, la conversation rouverte à « Quand ? »', $code === 200 && ($b['statut'] ?? '') === 'a_corriger'
    && (socItem('posts', $cmCorr)['status'] ?? '') === 'Brouillon' && $cv['statut'] === 'en_cours' && ($cv['question']['cle'] ?? '') === 'quand', json_encode([$b, $cv['question'] ?? null]));
$cmRep($cmConvId, 'quand', $cmDemain . ' 15:00');
[$code, $b] = $cmSoum($cmConvId, ['video' => $cmVideo]);
check('cm resoumise après correction : la même story, de nouveau en attente, à 15:00', $code === 201 && ($b['contentId'] ?? '') === $cmCorr
    && Db::row('SELECT statut, echeance, motif FROM mar_sa_validation WHERE content_id = ?', [$cmCorr]) === ['statut' => 'en_attente', 'echeance' => $cmDemain . ' 15:00:00', 'motif' => null], json_encode($b));
// Le franchisé le voit dans son calendrier, sans rien à faire.
$cmEtat = sfEtat('4', ['shops' => ['4'], 'name' => 'Franchisé']);
$cmVu = array_values(array_filter($cmEtat['posts'], static fn ($p) => $p['id'] === $cmCorr))[0] ?? [];
check('cm : le franchisé de Halle voit la story « À valider par le réseau » dans son calendrier', ($cmVu['status'] ?? '') === 'À valider par le réseau' && ($cmVu['cm'] ?? false) === true
    && ($cmVu['own'] ?? true) === false, json_encode($cmVu));
[$code, $b] = $cmDec($cmCorr, 'refuser', ['motif' => 'Pas cette semaine.']);
check('cm refuser (avec motif) → refusée, le post « Refusé », rien dans la file', $code === 200 && ($b['statut'] ?? '') === 'refusee' && ($b['motif'] ?? '') === 'Pas cette semaine.'
    && (socItem('posts', $cmCorr)['status'] ?? '') === 'Refusé' && $cmFile($cmCorr) === [], json_encode($b));
[$code] = $cmDec('cm0000000000000000', 'approuver');
[$code2] = $cmDec($cmCorr, 'publier');
check('cm : une publication inconnue → 404, une décision inconnue → 404', $code === 404 && $code2 === 404, json_encode([$code, $code2]));
[$code, $b] = $fr('GET', '/siege/publications/validations', [], ['statut' => 'refusee']);
check('cm validations ?statut=refusee : un tableau, la story refusée seule', $code === 200 && array_is_list($b) && array_column($b, 'contentId') === [$cmCorr], json_encode($b));
// Story Facebook en vidéo (tâche 5) : les trois temps de /{page}/video_stories ; la durée d'une story vidéo bornée (Meta).
$cmVs = 0;
Meta::$transport = static function (string $m, string $url, array $p) use (&$cmMeta, $cmMetaAvant, &$cmVs): array {
    $path = preg_replace('#^https://graph\.facebook\.com/v[\d.]+/#', '', $url);
    $cmMeta[] = [$m, $path, $p];
    if ($m === 'POST' && preg_match('#^(\d+)/video_stories$#', $path) && ($p['upload_phase'] ?? '') === 'start') {
        $cmVs++;
        return [200, ['video_id' => 'v' . $cmVs, 'upload_url' => 'https://rupload.facebook.com/video-upload/v24.0/v' . $cmVs]];
    }
    if ($m === 'POST' && str_starts_with($url, 'https://rupload.facebook.com/')) {
        return ($p['file_url'] ?? '') !== '' && ($p['access_token'] ?? '') !== '' ? [200, ['success' => true]] : [400, ['error' => ['code' => 100, 'message' => 'file_url ?']]];
    }
    if ($m === 'POST' && preg_match('#^(\d+)/video_stories$#', $path) && ($p['upload_phase'] ?? '') === 'finish') {
        return [200, ['success' => true, 'post_id' => 'st-' . ($p['video_id'] ?? '')]];
    }
    return $cmMetaAvant($m, $url, $p);
};
check('SOC_STORY_DUREE_MAX : 60 secondes (lu dans la documentation Graph, Page Stories API, « A video story can not exceed 60 seconds »)', SOC_STORY_DUREE_MAX === 60);
[, $c] = $fr('POST', '/siege/publications/conversations', ['origine' => 'regie', 'filmId' => 'f-long', 'nom' => 'Trop long', 'duree' => 75, 'magasin' => '4']);
$cmRep((string) $c['id'], 'reseaux', 'fb'); $cmRep((string) $c['id'], 'quand', $cmDemain . ' 11:00'); $cmRep((string) $c['id'], 'boost', '0');
[$code, $b] = $cmSoum((string) $c['id'], ['video' => $cmVideo]);
[$code2] = $cmSoum((string) $c['id'], ['video' => $cmVideo, 'duree' => 2]);
[$code3, $b3] = $cmSoum((string) $c['id'], ['video' => $cmVideo, 'duree' => 59.5]);
check('cm soumettre : une story vidéo de 75 s → 422 (« 60 secondes »), de 2 s → 422 ; la durée du MP4 rendu (59,5 s) prime', $code === 422 && str_contains((string) $b['error'], '60 secondes')
    && $code2 === 422 && $code3 === 201, json_encode([$code, $b, $code2, $code3, $b3]));
$cmVid = $cmPrete($cmDemain . ' 12:00', 'les_deux');
$cmDec($cmVid, 'approuver');
Db::exec('UPDATE mar_sa_publication SET prevue_le = ? WHERE content_id = ?', [date('Y-m-d H:i:s', time() - 60), $cmVid]);
$cmMeta = [];
socRunQueue($cmVid);
$cmVsAppels = array_values(array_filter($cmMeta, static fn ($a) => str_contains($a[1], 'video_stories') || str_contains($a[1], 'rupload')));
$cmFbS = array_values(array_filter($cmFile($cmVid), static fn ($r) => $r['canal'] === 'fb_story'))[0] ?? [];
$cmIgS = array_values(array_filter($cmFile($cmVid), static fn ($r) => $r['canal'] === 'ig_story'))[0] ?? [];
$cmIgMedia = array_values(array_filter($cmMeta, static fn ($a) => $a[1] === '17841/media'))[0][2] ?? [];
check('cm story vidéo approuvée et due : video_stories start, envoi par file_url (le lien signé de TF Buddy, demandé à l’instant), puis finish avec le même video_id', count($cmVsAppels) === 3
    && $cmVsAppels[0][1] === '111/video_stories' && $cmVsAppels[0][2]['upload_phase'] === 'start'
    && str_starts_with($cmVsAppels[1][1], 'https://rupload.facebook.com/') && preg_match('#^https://cdn\.tfbuddy\.test/\d+\.mp4\?sig=1$#', (string) $cmVsAppels[1][2]['file_url'])
    && $cmVsAppels[2][1] === '111/video_stories' && $cmVsAppels[2][2]['upload_phase'] === 'finish' && $cmVsAppels[2][2]['video_id'] === 'v' . $cmVs, json_encode($cmVsAppels));
check('cm story vidéo : la ligne fb_story publiée avec l’id de la story ; la story Instagram part en vidéo', ($cmFbS['statut'] ?? '') === 'publie' && ($cmFbS['meta_id'] ?? '') === 'st-v' . $cmVs
    && ($cmIgS['statut'] ?? '') === 'publie' && ($cmIgMedia['media_type'] ?? '') === 'STORIES' && preg_match('#^https://cdn\.tfbuddy\.test/\d+\.mp4\?sig=1$#', (string) ($cmIgMedia['video_url'] ?? ''))
    && !isset($cmIgMedia['image_url']), json_encode([$cmFile($cmVid), $cmIgMedia]));
// Suivi et relevés J+1 / J+7 (tâche 6). Une publication est datée par sa ligne de file publiée (maj_le).
$cmIl = static fn (int $secondes) => date('Y-m-d H:i:s', time() - $secondes);
Db::exec("UPDATE mar_sa_publication SET meta_id = '111_9001', maj_le = ? WHERE content_id = ? AND canal = 'fb_story'", [$cmIl(2 * 86400 + 60), $cmVid]);
Db::exec("UPDATE mar_sa_publication SET maj_le = ? WHERE content_id = ? AND canal = 'ig_story'", [$cmIl(60), $cmVid]);
$cmMeta = [];
$n1 = socCmPubReleves(); $n2 = socCmPubReleves();
$cmRel = Db::rows('SELECT r.* FROM mar_sa_releve r JOIN mar_sa_publication p ON p.id = r.publication_id WHERE p.content_id = ? ORDER BY r.jour', [$cmVid]);
check('cm relevés : publiée il y a 2 jours → 1 relevé (J+1) ; relancé → 0', $n1 === 1 && $n2 === 0 && count($cmRel) === 1 && (int) $cmRel[0]['jour'] === 1, json_encode([$n1, $n2, $cmRel]));
check('cm relevé J+1 : la portée lue chez Meta (personnes), sans motif', (int) ($cmRel[0]['portee'] ?? 0) === 980 && $cmRel[0]['motif'] === null
    && count(array_filter($cmMeta, static fn ($a) => $a[1] === '111_9001/insights')) >= 1, json_encode($cmRel));
Db::exec("UPDATE mar_sa_publication SET maj_le = ? WHERE content_id = ? AND canal = 'fb_story'", [$cmIl(8 * 86400 + 60), $cmVid]);
Db::exec('DELETE r FROM mar_sa_releve r JOIN mar_sa_publication p ON p.id = r.publication_id WHERE p.content_id = ?', [$cmVid]);
$n1 = socCmPubReleves();
$cmRel = Db::rows('SELECT r.jour FROM mar_sa_releve r JOIN mar_sa_publication p ON p.id = r.publication_id WHERE p.content_id = ? ORDER BY r.jour', [$cmVid]);
check('cm relevés : publiée il y a 8 jours → J+1 et J+7', $n1 === 2 && array_map('intval', array_column($cmRel, 'jour')) === [1, 7], json_encode([$n1, $cmRel]));
// Une story de Wavre (Page 222 : insights refusés) : le relevé est gardé, avec son motif.
[, $c] = $fr('POST', '/siege/publications/conversations', ['origine' => 'regie', 'filmId' => 'f-buche', 'nom' => 'Bûche praliné', 'duree' => 7.5, 'magasin' => '5']);
$cmRep((string) $c['id'], 'reseaux', 'fb'); $cmRep((string) $c['id'], 'quand', $cmDemain . ' 13:00'); $cmRep((string) $c['id'], 'boost', '0');
$cmWavre = (string) ($cmSoum((string) $c['id'], ['video' => $cmVideo])[1]['contentId'] ?? '');
$cmDec($cmWavre, 'approuver');
Db::exec("UPDATE mar_sa_publication SET statut = 'publie', meta_id = '222_9002', maj_le = ? WHERE content_id = ?", [$cmIl(86400 + 60), $cmWavre]);
socCmPubReleves();
$cmRelW = Db::row('SELECT r.* FROM mar_sa_releve r JOIN mar_sa_publication p ON p.id = r.publication_id WHERE p.content_id = ?', [$cmWavre]) ?? [];
check('cm relevé : insights refusés (Wavre) → une ligne avec son motif, sans chiffre inventé', (int) ($cmRelW['jour'] ?? 0) === 1 && trim((string) ($cmRelW['motif'] ?? '')) !== ''
    && $cmRelW['portee'] === null, json_encode($cmRelW));
// Le suivi : la story Instagram en échec, avec son code ; Facebook publiée, ses relevés.
$cmIgKo = Meta::$transport;
Meta::$transport = static function (string $m, string $url, array $p) use ($cmIgKo): array {
    if ($m === 'POST' && str_ends_with($url, '/17841/media')) { return [400, ['error' => ['code' => 9004, 'message' => 'Le média n’a pas pu être téléchargé']]]; }
    return $cmIgKo($m, $url, $p);
};
$cmKo = $cmPrete($cmDemain . ' 14:00', 'les_deux');
$cmDec($cmKo, 'approuver');
Db::exec('UPDATE mar_sa_publication SET prevue_le = ? WHERE content_id = ?', [$cmIl(60), $cmKo]);
socRunQueue($cmKo);
Meta::$transport = $cmIgKo;
[$code, $su] = $fr('GET', '/siege/publications/' . $cmKo . '/suivi');
$suIg = array_values(array_filter($su['canaux'] ?? [], static fn ($k) => $k['canal'] === 'ig_story'))[0] ?? [];
$suFb = array_values(array_filter($su['canaux'] ?? [], static fn ($k) => $k['canal'] === 'fb_story'))[0] ?? [];
check('cm suivi : la story Instagram en échec, avec son code d’erreur ; Facebook publiée', $code === 200 && ($suIg['statut'] ?? '') === 'echec' && ($suIg['code'] ?? 0) === 9004
    && str_contains((string) ($suIg['erreur'] ?? ''), '9004') && ($suFb['statut'] ?? '') === 'publie' && ($suFb['libelle'] ?? '') === 'Story Facebook · Halle'
    && ($su['validation']['statut'] ?? '') === 'approuvee' && $su['releves'] === ['j1' => null, 'j7' => null], json_encode($su));
[$code, $su] = $fr('GET', '/siege/publications/' . $cmVid . '/suivi');
check('cm suivi : les relevés J+1 et J+7 (portée, interactions, clics, dépense en centimes)', $code === 200 && ($su['releves']['j1']['portee'] ?? null) === 980
    && array_key_exists('depenseCentimes', (array) $su['releves']['j7']) && array_key_exists('interactions', (array) $su['releves']['j7']), json_encode($su));
[$code] = $fr('GET', '/siege/publications/cm0000000000000000/suivi');
check('cm suivi : une publication inconnue → 404', $code === 404);
// Le retour de la campagne : les relevés J+7 des stories rattachées s'ajoutent aux chiffres du magasin.
Db::exec("UPDATE mar_sa_content SET campagne_id = 'bo-cm-test' WHERE id = ?", [$cmVid]);
$cmCamp = socCmPubRelevesCampagne('bo-cm-test');
check('cm : les relevés J+7 d’une campagne, par magasin (socResultsSync les additionne)', ($cmCamp['4']['reach'] ?? null) === 980 && array_key_exists('spend', $cmCamp['4']), json_encode($cmCamp));
Db::exec('UPDATE mar_sa_content SET campagne_id = NULL WHERE id = ?', [$cmVid]);
// Ce que la section a changé, remis.
TroopCm::$transport = $cmTroopAvant; Meta::$transport = $cmMetaAvant; putenv('MAR_SESSION_SECRET'); unset($_COOKIE['mar_session']);
socSettingPut('reco_cache', $cmRecoAvant, false);
SocRegie::$transport = null; Tfb::$transport = $cmTfbAvant;

echo "Posts animés : la vidéo rendue par la régie, publiée sur Facebook\n";
// 18/12/2026, src/anime.php : le cron demande le rendu à la régie (/api/v1/rendus-svg), verse le MP4 dans la médiathèque
// de TF Buddy ; à l'heure, Facebook reçoit la vidéo (lien signé) ; sans vidéo, le post part en photo.
$anRegie = []; $anEtat = 'rendu'; $anRendu = str_repeat('e5', 12); $anTfb = []; $anTfbAvant = Tfb::$transport;
SocRegie::$transportJson = static function (string $m, string $url, ?array $json) use (&$anRegie, &$anEtat, $anRendu): array {
    $anRegie[] = [$m, $url, $json === null ? null : array_diff_key($json, ['svg' => 1]) + ['svgDebut' => substr((string) ($json['svg'] ?? ''), 0, 4)]];
    if ($m === 'POST' && $url === 'http://127.0.0.1:8080/signage/api/v1/rendus-svg') { return [202, ['id' => $anRendu, 'status' => 'attente']]; }
    if ($m === 'GET' && $url === 'http://127.0.0.1:8080/signage/api/v1/rendus-svg/' . $anRendu) { return [200, ['id' => $anRendu, 'status' => $anEtat] + ($anEtat === 'erreur' ? ['error' => 'Chromium absent'] : [])]; }
    return [404, ['error' => 'rendu inconnu']];
};
SocRegie::$transport = static fn (string $url): array => str_ends_with($url, '/stories/' . $anRendu . '.mp4') ? [200, "\x00\x00\x00\x18ftypisom" . str_repeat('v', 128)]
    : (str_ends_with($url, '.jpg') ? [200, "\xFF\xD8\xFF\xE0jpg"] : [404, '']);
Tfb::$transport = static function (string $m, string $url, array $h, ?string $body) use (&$anTfb, $anTfbAvant): array {
    $p = (string) parse_url($url, PHP_URL_PATH);
    if ($m === 'POST' && $p === '/api/v1/admin/media-library') { $anTfb[] = json_decode((string) $body, true); return [200, json_encode(['data' => ['id' => 4242]])]; }
    if ($m === 'GET' && $p === '/api/v1/media-library/4242/preview') { return [200, json_encode(['data' => ['url' => 'https://cdn.tfbuddy.test/4242.mp4?sig=1']])]; }
    return $anTfbAvant($m, $url, $h, $body);
};
$x1 = socAnimeCron();
$x2 = socAnimeCron();
$anP = socItem('posts', $animeId) ?? [];
check('animé : le cron demande le rendu (le SVG, 7 s, 1080 × 1350), puis le suit ; tant qu’il rend, rien n’est versé',
    $animeId !== '' && ($x1['touches'] ?? 0) >= 1 && ($anRegie[0][0] ?? '') === 'POST' && ($anRegie[0][2]['duree'] ?? 0) == 7 && ($anRegie[0][2]['largeur'] ?? 0) === 1080
    && ($anRegie[0][2]['hauteur'] ?? 0) === 1350 && in_array($anRegie[0][2]['svgDebut'] ?? '', ['<svg', '<?xm'], true) && ($anRegie[1][0] ?? '') === 'GET' && ($anP['anime']['rendu'] ?? '') === $anRendu
    && $anTfb === [] && ($x2['pretes'] ?? 1) === 0, json_encode([$x1, $x2, $anRegie, $anP['anime'] ?? null]));
$anEtat = 'pret';
$x3 = socAnimeCron();
$anP = socItem('posts', $animeId) ?? [];
check('animé : rendu prêt → le MP4 versé dans la médiathèque de TF Buddy (catégorie « Posts animés », 1080 × 1350), le post garde son numéro',
    ($x3['pretes'] ?? 0) === 1 && (int) ($anP['anime']['tfbId'] ?? 0) === 4242 && count($anTfb) === 1 && str_contains(json_encode($anTfb[0]), 'Posts anim')
    && str_contains(json_encode($anTfb[0]), '1350') && !isset($anP['anime']['erreur']), json_encode([$x3, $anP['anime'] ?? null]));
$nRegie = count($anRegie);
socAnimeCron();
check('animé : prêt, le cron ne le retouche plus', count($anRegie) === $nRegie && count($anTfb) === 1);
$nAp = count($appels);
$fbId = socPublishFb($anP, socShop('4') + ['ids' => ['page_id' => 'PAGE-HALLE-TEST']], 'Bonjour');
$anVid = array_values(array_filter(array_slice($appels, $nAp), static fn ($a) => str_ends_with((string) $a[1], '/videos')));
check('animé : publié sur la Page en vidéo — /videos avec le lien signé de TF Buddy et le texte du post, sans photo', $fbId !== '' && count($anVid) === 1
    && ($anVid[0][2]['file_url'] ?? '') === 'https://cdn.tfbuddy.test/4242.mp4?sig=1' && ($anVid[0][2]['description'] ?? '') === 'Bonjour'
    && array_filter(array_slice($appels, $nAp), static fn ($a) => str_ends_with((string) $a[1], '/photos')) === [], json_encode(array_slice($appels, $nAp)));
// Une vidéo manquée (la régie en erreur à chaque essai) : le post part en photo, la raison est gardée.
$anP2 = ['anime' => ['modele' => 'zoom', 'fichier' => $anP['anime']['fichier'], 'duree' => 7, 'essais' => 0]] + array_diff_key($anP, ['anime' => 1]);
$anP2['id'] = 'anime-photo-' . getmypid();
socItemPut('posts', $anP2);
$anEtat = 'erreur';
for ($i = 0; $i < 6; $i++) { socAnimePreparer($anP2['id']); }
$anP2 = socItem('posts', $anP2['id']) ?? [];
$nAp = count($appels);
socPublishFb($anP2, socShop('4') + ['ids' => ['page_id' => 'PAGE-HALLE-TEST']], 'Bonjour');
$anApres = array_slice($appels, $nAp);
check('animé : la régie rate trois rendus → plus d’essai, la raison gardée, le post part en photo (pas de /videos)', (int) ($anP2['anime']['essais'] ?? 0) === SOC_ANIME_ESSAIS
    && str_contains((string) ($anP2['anime']['erreur'] ?? ''), 'Chromium absent') && array_filter($anApres, static fn ($a) => str_ends_with((string) $a[1], '/videos')) === []
    && array_filter($anApres, static fn ($a) => str_ends_with((string) $a[1], '/photos')) !== [], json_encode([$anP2['anime'] ?? null, array_column($anApres, 1)]));
foreach ([$animeId, $anP2['id']] as $x) { socItemDelete('posts', (string) $x); socUnqueue((string) $x); }
SocRegie::$transportJson = null; SocRegie::$transport = null; Tfb::$transport = $anTfbAvant;



/**
 * Appelle une route des films comme le ferait api.php, en posant le corps (JSON ou brut) et la
 * requête là où le code les lit, et en rendant une erreur comme un couple [code, corps].
 *
 * @param array<string,mixed> $json  le corps JSON
 * @param array<string,string> $get  la requête
 * @return array{0:int,1:array<string,mixed>}
 */
function socFilmsRouteEssai(string $method, string $path, array $json = [], array $get = [], ?string $brut = null): array
{
    $getAvant = $_GET;
    $_GET = $get;
    $GLOBALS['SOC_BODY'] = $json;
    if ($brut !== null) { $GLOBALS['SOC_RAW'] = $brut; }
    try {
        $r = socFilmsRoute($method, $path);
        return $r === null ? [404, []] : [(int) $r[0], (array) $r[1]];
    } catch (HttpError $e) {
        return [$e->status, ['error' => $e->getMessage()]];
    } finally {
        $_GET = $getAvant;
        unset($GLOBALS['SOC_BODY'], $GLOBALS['SOC_RAW']);
    }
}

echo "Déposer un film, le morceler, le taguer, l’envoyer (§10)\n";
// Deux faux serveurs : la médiathèque du Marketing et la régie. Ils rendent ce que les vrais
// rendent, et retiennent ce qu'on leur a demandé : c'est la forme des appels qu'on vérifie ici.
$dfMedias = [
    '40' => ['id' => '40', 'kind' => 'video', 'name' => 'Vitrine de midi', 'durationMs' => 15000, 'width' => 1080,
        'height' => 1350, 'format' => 'portrait', 'bytes' => 4600000, 'thumbnailUrl' => null,
        'stableUrls' => ['original' => 'https://m.test/api/v1/public/marketing/media-files/aaa'],
        'tags' => ['movements' => [], 'products' => []]],
];
$dfAppels = [];
$dfProchain = 41;
// Le jeton de service, comme pour la médiathèque plus haut : un fichier de la recette, jamais un vrai.
$dfJeton = $tmp . '/service-token-films';
file_put_contents($dfJeton, str_repeat('t', 40));
socSettingPut('marketing_service_token_file', $dfJeton);
socSettingPut('marketing_media_api', 'http://marketing.test/api/v1/marketing');
socSettingPut('regie_interne', 'http://regie.test/signage');
MarketingMedia::$transport = static function (string $method, string $url, array $headers, ?string $body) use (&$dfMedias, &$dfAppels, &$dfProchain): array {
    $chemin = (string) parse_url($url, PHP_URL_PATH);
    parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
    $dfAppels[] = [$method, $chemin, $q, $body === null ? null : strlen($body)];
    $rep = static fn (int $c, array $j): array => [$c, (string) json_encode($j)];
    if ($method === 'POST' && str_ends_with($chemin, '/media-assets')) {
        $id = (string) $dfProchain++;
        $dfMedias[$id] = ['id' => $id, 'kind' => 'video', 'name' => (string) ($q['name'] ?? ''), 'durationMs' => 3000,
            'width' => 1080, 'height' => 1350, 'format' => 'portrait', 'bytes' => strlen((string) $body),
            'thumbnailUrl' => null, 'stableUrls' => ['original' => 'https://m.test/api/v1/public/marketing/media-files/' . $id],
            'tags' => ['movements' => array_values((array) ($q['movements'] ?? [])), 'products' => array_values((array) ($q['products'] ?? []))],
            'recu' => $q];
        return $rep(201, ['success' => true, 'data' => $dfMedias[$id], 'meta' => ['duplicate' => false]]);
    }
    if (preg_match('#/media-assets/(\d+)/tfbuddy$#', $chemin, $m)) {
        return $rep(200, ['success' => true, 'data' => ['ok' => true, 'tfbId' => 900 + (int) $m[1], 'message' => 'versé']]);
    }
    if (preg_match('#/media-assets/(\d+)$#', $chemin, $m)) {
        $x = $dfMedias[$m[1]] ?? null;
        return $x === null ? $rep(404, ['success' => false, 'error' => ['code' => 'NOT_FOUND', 'message' => 'inconnu']])
            : $rep(200, ['success' => true, 'data' => $x]);
    }
    return $rep(404, ['success' => false, 'error' => ['code' => 'NOT_FOUND', 'message' => $chemin]]);
};
$dfRegie = [];
// Le fichier du média, et les rendus de la régie : la recette les rend, aucune requête ne sort.
// Un MP4 commence par sa boîte `ftyp`, un JPEG par FFD8 : le code le vérifie, la recette le respecte.
$dfMp4 = "\x00\x00\x00\x18" . 'ftypmp42' . str_repeat('v', 512);
$dfJpg = "\xFF\xD8\xFF\xE0" . str_repeat('j', 256);
SocRegie::$transport = static function (string $url) use ($dfMp4, $dfJpg): array {
    return [200, str_ends_with($url, '.jpg') ? $dfJpg : $dfMp4];
};
SocFilmFichier::$transport = static fn (string $url): array => [200, str_repeat('F', 4096)];
SocRegie::$transportFichier = static function (string $chemin, string $octets, string $type) use (&$dfRegie): array {
    $dfRegie[] = ['POST', $chemin, strlen($octets)];
    return [201, ['id' => 'abc0000000000000000000ef']];
};
SocRegie::$transportJson = static function (string $methode, string $url, ?array $json) use (&$dfRegie): array {
    $dfRegie[] = [$methode, $url, $json];
    if (str_ends_with($url, '/films-trait/frises')) {
        $n = (int) ceil(((float) ($json['duree'] ?? 0)) / ((float) ($json['pas'] ?? 1)));
        $im = [];
        for ($i = 0; $i < $n; $i++) { $im[] = ['t' => $i * $json['pas'] + $json['pas'] / 2, 'largeur' => $json['largeur'] ?? 200, 'image' => 'data:image/jpeg;base64,/9j/x']; }
        return [200, ['images' => $im, 'pas' => $json['pas'], 'duree' => $json['duree']]];
    }
    if (str_ends_with($url, '/films-trait/morceaux')) { return [202, ['id' => str_pad(dechex(count($dfRegie)), 24, '0', STR_PAD_LEFT)]]; }
    if (preg_match('#/films-trait/[a-f0-9]{24}$#', $url)) {
        return [200, ['status' => 'pret', 'url' => 'http://regie.test/signage/stories/x.mp4', 'apercu' => 'http://regie.test/signage/stories/x.jpg']];
    }
    return [404, []];
};

// Le dépôt : le type est vérifié ICI, avant d'occuper le réseau avec un fichier qui ne passera pas.
$dfCorps = str_repeat('M', 2048);
[$c] = socFilmsRouteEssai('POST', '/siege/films/depots', [], ['type' => 'application/pdf']);
check('dépôt : un PDF annoncé comme tel → 422 sans toucher la médiathèque', $c === 422);
[$c] = socFilmsRouteEssai('POST', '/siege/films/depots', [], ['type' => 'video/mp4'], '');
check('dépôt : corps vide → 422', $c === 422);
$dfAppels = [];
[$c, $dep] = socFilmsRouteEssai('POST', '/siege/films/depots', [], ['type' => 'video/mp4', 'nom' => 'Vitrine de midi'], $dfCorps);
check('dépôt : 201, le film rangé dans la médiathèque et remis à la régie', $c === 201 && ($dep['media']['id'] ?? '') === '41'
    && ($dep['source'] ?? '') !== '' && array_key_exists('regie', $dep) && $dep['regie'] === null, json_encode([$c, $dep['media']['id'] ?? null, $dep['source'] ?? null, $dep['regie'] ?? null]));
check('dépôt : le film entier n’a PAS de mouvement — il n’est ni mini-film ni morceau',
    !array_key_exists('movements', (array) ($dfMedias['41']['recu'] ?? [])), json_encode($dfMedias['41']['recu'] ?? null));
check('dépôt : l’écran reçoit les bornes du découpage (pas, lot, durée d’un morceau)',
    ($dep['frisePas'] ?? 0) === SOC_FILM_FRISE_PAS && ($dep['lotMax'] ?? 0) === SOC_FILM_LOT_MAX && ($dep['morceauMaxS'] ?? 0) === SOC_FILM_MORCEAU_MAX_S);

// La régie refuse la source : le film reste rangé. On le DIT, on ne défait rien.
$regieAvant = SocRegie::$transportFichier;
SocRegie::$transportFichier = static fn (string $c, string $o, string $t): array => [503, ['error' => 'régie éteinte']];
$GLOBALS['SOC_FILM_OUBLIER'] = true;
[$c, $dep2] = socFilmsRouteEssai('POST', '/siege/films/depots', [], ['type' => 'video/mp4', 'nom' => 'Sans régie'], $dfCorps);
check('dépôt : régie absente → le film est quand même rangé, et l’écran sait pourquoi il ne pourra pas le couper',
    $c === 201 && ($dep2['media']['id'] ?? '') !== '' && ($dep2['source'] ?? 'x') === '' && is_string($dep2['regie'] ?? null), json_encode([$c, $dep2['regie'] ?? null]));
SocRegie::$transportFichier = $regieAvant;
$GLOBALS['SOC_FILM_OUBLIER'] = true;

// La frise : une image par seconde, prise au MILIEU de sa tranche.
[$c, $fr] = socFilmsRouteEssai('GET', '/siege/films/40/frise');
check('frise : 15 images pour 15 s, la première au milieu de sa tranche', $c === 200 && count($fr['images'] ?? []) === 15
    && abs(((float) ($fr['images'][0]['t'] ?? 0)) - 0.5) < 0.01 && ($fr['film']['nom'] ?? '') === 'Vitrine de midi', json_encode([$c, count($fr['images'] ?? [])]));
$dfMedias['42'] = ['id' => '42', 'kind' => 'video', 'name' => 'Durée inconnue', 'durationMs' => null, 'tags' => ['movements' => [], 'products' => []]];
[$c] = socFilmsRouteEssai('GET', '/siege/films/42/frise');
check('frise : sans durée lue dans le fichier → 422, au lieu d’une frise vide', $c === 422);

// Le lot : couper, taguer, ranger, envoyer — et un refus n'arrête pas les autres.
$dfAppels = [];
[$c, $lot] = socFilmsRouteEssai('POST', '/siege/films/lots', [
    'media' => '40',
    'morceaux' => [['de' => 0.5, 'a' => 2.0, 'nom' => 'Les mains'], ['de' => 2.5, 'a' => 5.5, 'nom' => 'La vitrine']],
    'commun' => ['usages' => ['ecrans', 'reseaux'], 'moments' => ['midi'], 'freeTags' => ['lunch']],
    'envoyer' => true,
]);
check('lot : deux morceaux coupés, rangés, envoyés', $c === 200 && ($lot['faits'] ?? 0) === 2 && ($lot['rates'] ?? 1) === 0
    && ($lot['morceaux'][0]['tfbuddy']['ok'] ?? false) === true, json_encode([$c, $lot['faits'] ?? null, $lot['morceaux'][0]['erreur'] ?? null]));
$versés = array_values(array_filter($dfAppels, static fn ($a) => $a[0] === 'POST' && str_ends_with($a[1], '/media-assets')));
check('lot : chaque morceau porte le mouvement « morceau », les étiquettes du lot, et d’où il sort',
    count($versés) === 2 && ($versés[0][2]['movements'] ?? []) === ['morceau'] && ($versés[0][2]['moments'] ?? []) === ['midi']
    && (int) ($versés[0][2]['originMediaId'] ?? 0) === 40 && (int) ($versés[0][2]['clipFromMs'] ?? 0) === 500
    && (int) ($versés[0][2]['clipToMs'] ?? 0) === 2000, json_encode($versés[0][2] ?? null));
[$c, $lot2] = socFilmsRouteEssai('POST', '/siege/films/lots', [
    'media' => '40', 'morceaux' => [['de' => 0, 'a' => 1, 'nom' => 'Bon'], ['de' => 9, 'a' => 3, 'nom' => 'Bornes à l’envers']], 'commun' => [], 'envoyer' => false,
]);
check('lot : un morceau refusé n’arrête pas les autres — chacun rend sa ligne',
    $c === 200 && ($lot2['faits'] ?? 0) === 1 && ($lot2['rates'] ?? 0) === 1
    && ($lot2['morceaux'][0]['ok'] ?? false) === true && ($lot2['morceaux'][1]['ok'] ?? true) === false
    && is_string($lot2['morceaux'][1]['erreur'] ?? null), json_encode([$lot2['faits'] ?? null, $lot2['rates'] ?? null, $lot2['morceaux'][1]['erreur'] ?? null]));
check('lot : sans « envoyer », rien ne part chez TF Buddy — la médiathèque range, elle ne publie pas',
    ($lot2['envoye'] ?? true) === false && array_key_exists('tfbuddy', $lot2['morceaux'][0]) && $lot2['morceaux'][0]['tfbuddy'] === null,
    json_encode([$lot2['envoye'] ?? null, $lot2['morceaux'][0]['tfbuddy'] ?? 'absent']));
[$c] = socFilmsRouteEssai('POST', '/siege/films/lots', ['media' => '40', 'morceaux' => [], 'commun' => []]);
check('lot : aucun morceau → 422', $c === 422);
[$c] = socFilmsRouteEssai('POST', '/siege/films/lots', ['media' => '40',
    'morceaux' => array_fill(0, SOC_FILM_LOT_MAX + 1, ['de' => 0, 'a' => 1]), 'commun' => []]);
check('lot : plus de ' . SOC_FILM_LOT_MAX . ' morceaux → 422', $c === 422);
MarketingMedia::$transport = null; SocRegie::$transport = null; SocRegie::$transportFichier = null; SocRegie::$transportJson = null; SocFilmFichier::$transport = null;
@unlink($dfJeton);

echo "Authentification partagée avec le cockpit\n";
Db::exec("INSERT INTO ceo_app_setting VALUES ('authSecret', ?), ('authPasswordHash', ?)", [json_encode('S3CR3T'), json_encode(password_hash('x', PASSWORD_DEFAULT))]);
$exp = (string) (time() + 3600);
$_COOKIE['cockpit_s'] = $exp . '.' . hash_hmac('sha256', $exp, 'S3CR3T');
check('cookie du cockpit valide accepté', socAuthCheck(true));
$_COOKIE['cockpit_s'] = $exp . '.faux';
check('cookie falsifié refusé', !socAuthCheck(true));
unset($_COOKIE['cockpit_s']);
check('sans cookie : refusé', !socAuthCheck(true));

echo "\n$ok ok, $ko échec(s)\n";
exec('rm -rf ' . escapeshellarg($tmp));
exit($ko === 0 ? 0 : 1);
