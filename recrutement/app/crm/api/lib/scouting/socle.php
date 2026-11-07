<?php
declare(strict_types=1);

/*
 * Scouting — le socle CRM du module recopié du BO consultant (oct. 2026).
 *
 * Le code recopié (osm.php, google_api.php, dossier.php, pdf.php, routes.php)
 * parle à `Db::`, à `sc_reglage()` (les réglages du Scouting restent dans
 * `ceo_app_setting`, la table du BO, base commune : les deux écrans voient
 * les mêmes zones, notes et hypothèses tant que le BO existe) et à
 * `journalAdd()`. Ce fichier les donne au CRM ; le reste ne change pas.
 * Seul ajout : le CA réel des magasins du réseau vient du Cockpit (l'API
 * déjà lue par les newsletters), là où le BO le lisait dans ses propres
 * écrans P&L.
 */

require_once __DIR__ . '/osm.php';
require_once __DIR__ . '/google_api.php';
require_once __DIR__ . '/pdf.php';
require_once __DIR__ . '/dossier.php';
require_once __DIR__ . '/routes.php';

/** La connexion du CRM, sous le nom que le code recopié attend. */
final class Db
{
    public static function pdo(): PDO { return db(); }

    public static function rows(string $sql, array $params = []): array
    {
        $st = db()->prepare($sql); $st->execute($params); return $st->fetchAll();
    }

    public static function row(string $sql, array $params = []): ?array
    {
        $st = db()->prepare($sql); $st->execute($params); $r = $st->fetch(); return $r === false ? null : $r;
    }

    public static function exec(string $sql, array $params = []): int
    {
        $st = db()->prepare($sql); $st->execute($params); return $st->rowCount();
    }
}

/** Un réglage du Scouting (JSON de `ceo_app_setting`), comme `setting()` du BO. */
function sc_reglage(string $key, mixed $default = null): mixed
{
    try { $r = Db::row('SELECT value FROM ceo_app_setting WHERE `key` = ?', [$key]); }
    catch (Throwable $e) { return $default; }
    return $r === null ? $default : json_decode((string) $r['value'], true);
}

/** Le journal du BO → l'audit du CRM (qui, quoi, sur quoi). */
function journalAdd(string $actor, string $kind, ?string $project, string $message, ?string $ts = null): void
{
    audit_log('scouting', 'scouting', mb_substr((string) ($project ?? '—'), 0, 190), $message);
}

/** Le nom d'un magasin du réseau (Cockpit, sinon les tables du panel), ou null. */
function magasinConnu(string $shopId): ?string
{
    foreach (sc_cockpit_magasins() as $m) { if ($m['id'] === $shopId) { return $m['nom']; } }
    foreach (['SELECT name FROM ceo_shop WHERE id = ?', 'SELECT name FROM shops WHERE id = ?'] as $q) {
        try { $r = Db::row($q, [$shopId]); if ($r !== null) { return (string) $r['name']; } } catch (Throwable $e) { /* table absente */ }
    }
    return null;
}

/** Les tables du Scouting (celles du BO) : créées si la base ne les a pas encore. */
function sc_schema(): void
{
    static $fait = false;
    if ($fait) { return; }
    $fait = true;
    if (setting('scouting_schema_v') === '1') { return; }
    Db::exec('CREATE TABLE IF NOT EXISTS ceo_app_setting (`key` VARCHAR(60) PRIMARY KEY, value MEDIUMTEXT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    Db::exec('CREATE TABLE IF NOT EXISTS ceo_scouting_tile (sector TINYINT UNSIGNED PRIMARY KEY, fetched_at DATETIME NOT NULL, payload MEDIUMTEXT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    Db::exec('CREATE TABLE IF NOT EXISTS ceo_scouting_competitor (osm_id VARCHAR(20) PRIMARY KEY,'
        . " name VARCHAR(200) NOT NULL DEFAULT '', commune VARCHAR(120) NOT NULL DEFAULT '', arrondissement VARCHAR(60) NOT NULL DEFAULT '',"
        . " rating DECIMAL(2,1) NULL, reviews INT UNSIGNED NULL, rating_source ENUM('google','manuel') NULL, comment VARCHAR(200) NULL,"
        . ' updated_at DATETIME NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    Db::exec('CREATE TABLE IF NOT EXISTS ceo_scouting_candidate (id BIGINT UNSIGNED PRIMARY KEY, name VARCHAR(200) NOT NULL,'
        . ' commune VARCHAR(120) NOT NULL, arrondissement VARCHAR(60) NOT NULL, province VARCHAR(60) NOT NULL,'
        . ' lat DECIMAL(9,6) NOT NULL, lng DECIMAL(9,6) NOT NULL, households INT UNSIGNED NOT NULL, market INT UNSIGNED NOT NULL,'
        . ' emprise DECIMAL(5,4) NOT NULL, revenue INT UNSIGNED NOT NULL, score TINYINT UNSIGNED NOT NULL, shops SMALLINT UNSIGNED NOT NULL,'
        . ' strong SMALLINT UNSIGNED NOT NULL, revenue_m2 INT UNSIGNED NOT NULL, zone_json TEXT NULL, hyp_json TEXT NULL,'
        . ' created_at DATETIME NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    foreach (['zone_json', 'hyp_json', 'terrain_json'] as $col) {
        try { Db::exec('ALTER TABLE ceo_scouting_candidate ADD COLUMN ' . $col . ' TEXT NULL'); } catch (Throwable $e) { /* déjà là */ }
    }
    foreach (['type VARCHAR(16) NULL', 'force_manuelle TINYINT UNSIGNED NULL', 'reference TINYINT(1) NOT NULL DEFAULT 0', 'visite_le DATE NULL',
              'terrain VARCHAR(500) NULL', 'lat DECIMAL(9,6) NULL', 'lng DECIMAL(9,6) NULL',
              'place_id VARCHAR(80) NULL', 'address VARCHAR(200) NULL', 'google_json MEDIUMTEXT NULL', 'google_at DATETIME NULL',
              'business_status VARCHAR(24) NULL', 'last_review_at DATE NULL'] as $col) {
        try { Db::exec('ALTER TABLE ceo_scouting_competitor ADD COLUMN ' . $col); } catch (Throwable $e) { /* déjà là */ }
    }
    Db::exec('CREATE TABLE IF NOT EXISTS ceo_scouting_etude (cle CHAR(32) PRIMARY KEY, lat DECIMAL(8,5) NOT NULL, lng DECIMAL(8,5) NOT NULL,'
        . ' r INT UNSIGNED NOT NULL, fetched_at DATETIME NOT NULL, payload MEDIUMTEXT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    Db::exec('CREATE TABLE IF NOT EXISTS ceo_scouting_population (ins CHAR(5) PRIMARY KEY, population INT UNSIGNED NOT NULL,'
        . ' imported_at DATETIME NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    setting_put('scouting_schema_v', '1');
}

/** Les magasins du Cockpit (id, nom, zone, ouvert le, statut), [] s'il est muet. */
function sc_cockpit_magasins(): array
{
    static $l = null;
    if ($l !== null) { return $l; }
    $err = null;
    $stores = nl_cockpit_get('/stores', $err);
    $l = [];
    foreach (is_array($stores) ? $stores : [] as $s) {
        if (!is_array($s) || !isset($s['id'])) { continue; }
        $l[] = ['id' => (string) $s['id'], 'nom' => (string) ($s['nom'] ?? ''), 'zone' => (string) ($s['zone'] ?? ''),
            'statut' => (string) ($s['status'] ?? ''), 'ouvert' => (string) ($s['opened'] ?? '')];
    }
    return $l;
}

/**
 * GET /scouting/reseau — les magasins du réseau, leur position et leur CA réel
 * (la matière du calage : le CA que le modèle prédit à l'emplacement d'un
 * magasin ouvert se compare au sien). Même réponse que le BO ; le CA vient du
 * Cockpit (`/stores/perf`, la source de l'écran P&L du BO), douze derniers
 * mois clos, annualisé s'il y en a moins. Position : celle pointée sur la
 * carte, sinon la fiche Google raccordée par la réputation du BO.
 */
function ep_scouting_reseau(): array
{
    $err = null;
    $shops = sc_cockpit_magasins();
    if ($shops === []) {
        try {
            foreach (Db::rows('SELECT id, name, city, zone, region, active, since_year FROM shops ORDER BY sort_order, id') as $r) {
                $shops[] = ['id' => (string) $r['id'], 'nom' => (string) $r['name'], 'zone' => (string) ($r['city'] ?: ($r['zone'] ?: ($r['region'] ?: ''))),
                    'statut' => (int) $r['active'] === 1 ? 'Ouvert' : '', 'ouvert' => !empty($r['since_year']) ? sprintf('%04d', (int) $r['since_year']) : ''];
            }
        } catch (Throwable $e) { /* ni Cockpit ni panel : liste vide, l'écran le dit */ }
    }
    $pos = sc_reglage('scoutingReseau');
    if (!is_array($pos)) { $pos = []; }
    $fiches = [];
    try {
        foreach (Db::rows('SELECT shop_id, place_id FROM ceo_shop_reputation') as $r) { $fiches[(string) $r['shop_id']] = (string) $r['place_id']; }
    } catch (Throwable $e) { /* réputation absente : positions à la main */ }
    $courant = (int) date('Y') * 12 + (int) date('n') - 1;   // le mois en cours est incomplet : exclu
    $cellules = [];
    $perf = nl_cockpit_get('/stores/perf', $err);
    foreach (is_array($perf) ? $perf : [] as $cell) {
        if (!is_array($cell) || (float) ($cell['ca'] ?? 0) <= 0 || !isset($cell['annee'], $cell['mois'])) { continue; }
        if ((int) $cell['annee'] * 12 + (int) $cell['mois'] - 1 >= $courant) { continue; }
        $cellules[(string) ($cell['storeId'] ?? '')][] = [(int) $cell['annee'], (int) $cell['mois'], (float) $cell['ca'], (int) ($cell['tickets'] ?? 0)];
    }
    foreach ($cellules as &$l) { usort($l, static fn ($a, $b) => ($b[0] * 12 + $b[1]) <=> ($a[0] * 12 + $a[1])); }
    unset($l);
    $saisies = sc_reglage('scoutingMagasins');
    if (!is_array($saisies)) { $saisies = []; }
    $modifie = false; $out = []; $panierCa = 0.0; $panierT = 0; $paniers = [];
    foreach ($shops as $sh) {
        $id = $sh['id'];
        $p = $pos[$id] ?? null;
        if (!is_array($p) && ($fiches[$id] ?? '') !== '' && GoogleApi::configured()) {
            $g = GoogleApi::position($fiches[$id]);
            if ($g !== null) { $p = ['lat' => $g['lat'], 'lng' => $g['lng'], 'source' => 'google', 'le' => date('Y-m-d')]; $pos[$id] = $p; $modifie = true; }
        }
        $ca = null; $mois = 0; $du = null; $au = null; $tot = 0.0;
        foreach ($cellules[$id] ?? [] as [$y, $m, $v, $t]) {
            if ($mois === 0 && $t > 0) { $paniers[$id] = round($v / $t, 2); $panierCa += $v; $panierT += $t; }
            if ($mois >= 12) { break; }
            $tot += $v; $mois++;
            if ($au === null) { $au = sprintf('%04d-%02d', $y, $m); }
            $du = sprintf('%04d-%02d', $y, $m);
        }
        if ($mois > 0) { $ca = $mois >= 12 ? $tot : $tot / $mois * 12; }
        $ouv = (string) ($sh['ouvert'] ?? '');
        $out[] = [
            'id' => $id, 'nom' => $sh['nom'], 'ville' => $sh['zone'],
            'ouvert' => !preg_match('/projet|ferm|bient/i', (string) $sh['statut']),
            'lat' => is_array($p) ? (float) $p['lat'] : null, 'lng' => is_array($p) ? (float) $p['lng'] : null,
            'position' => is_array($p) ? (string) ($p['source'] ?? 'google') : null,
            'caAnnuel' => $ca !== null ? (int) round($ca) : null, 'mois' => $mois, 'du' => $du, 'au' => $au,
            'annualise' => $mois > 0 && $mois < 12,
            'saisie' => is_array($saisies[$id] ?? null) ? $saisies[$id] : null,
            'ouvertLe' => preg_match('/^(\d{4})(-\d{2})?/', $ouv, $mm) ? $mm[0] : null,
        ];
    }
    if ($modifie) {
        Db::exec('INSERT INTO ceo_app_setting VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)',
            ['scoutingReseau', json_encode($pos, JSON_UNESCAPED_UNICODE)]);
    }
    $panier = $panierT > 0 ? ['mois' => '', 'periode' => 'mois', 'jusquau' => '', 'reseau' => round($panierCa / $panierT, 2),
        'tickets' => $panierT, 'magasins' => $paniers, 'le' => date('Y-m-d')] : null;
    return ['magasins' => $out, 'panier' => $panier, 'erreur' => $shops === [] ? ($err ?: 'Cockpit muet') : null,
        'source' => 'positions : pointées sur la carte ou fiche Google raccordée ; CA : Cockpit (P&L mensuel du réseau), douze derniers mois clos, annualisé s\'il y en a moins ; panier : dernier mois clos'];
}

/**
 * Le routeur du Scouting : les routes du BO, sous /scouting dans l'API du
 * CRM. null = route inconnue (le CRM répond 404 comme pour les autres).
 */
function scouting_route(string $method, string $path): ?array
{
    sc_schema();
    // La clé Google (Places) du Scouting : celle du CRM, sinon celle du BO consultant.
    // Jamais renvoyée — son empreinte et sa source seulement.
    if ($path === '/scouting/reglages') {
        if ($method === 'PUT') {
            $b = body();
            if (array_key_exists('googleKey', $b)) {
                $k = trim((string) $b['googleKey']);
                if ($k !== '' && !preg_match('/^[A-Za-z0-9_-]{20,80}$/', $k)) { http_response_code(422); return ['error' => 'cle', 'message' => 'Clé Google invalide.']; }
                setting_put('scouting_google_key', $k);
                audit_log('scouting_google_key', 'reglage', $k === '' ? 'retirée' : 'posée');
            }
        } elseif ($method !== 'GET') { return null; }
        $crm = trim((string) (setting('scouting_google_key') ?? ''));
        $bo = sc_reglage('google');
        $src = $crm !== '' ? 'crm' : ((is_array($bo) && trim((string) ($bo['cle'] ?? '')) !== '') ? 'bo' : (getenv('GOOGLE_API_KEY') ? 'env' : ''));
        $err = null;
        $tuiles = (int) (Db::row('SELECT COUNT(*) n FROM ceo_scouting_tile')['n'] ?? 0);
        return ['google' => GoogleApi::statut(), 'source' => $src, 'secteurs' => $tuiles,
            'zones' => (int) (Db::row('SELECT COUNT(*) n FROM ceo_scouting_candidate')['n'] ?? 0)];
    }
    if ($method === 'GET') {
        if ($path === '/scouting') { return ep_scouting(); }
        if ($path === '/scouting/reseau') { return ep_scouting_reseau(); }
        if ($path === '/scouting/etude') { return ep_scouting_etude(); }
        if ($path === '/scouting/demarchage') { return ep_scouting_demarchage(); }
        if (preg_match('#^/scouting/tiles/(\d{1,3})$#', $path, $m)) { return ep_scouting_tile((int) $m[1]); }
        return null;
    }
    if ($method === 'PUT' && preg_match('#^/scouting/tiles/(\d{1,3})$#', $path, $m)) { return wr_scouting_tile_put((int) $m[1]); }
    if ($method === 'PUT' && $path === '/scouting/competitors') { return wr_scouting_competitors_put(); }
    if ($method === 'POST' && $path === '/scouting/concurrents') { return wr_scouting_concurrent_post(); }
    if ($method === 'DELETE' && preg_match('#^/scouting/concurrents/(m\d{1,15})$#', $path, $m)) { return wr_scouting_concurrent_delete($m[1]); }
    if ($method === 'PUT' && preg_match('#^/scouting/candidates/(\d{1,15})/terrain$#', $path, $m)) { return wr_scouting_candidate_terrain((int) $m[1]); }
    if ($method === 'POST' && $path === '/scouting/notes') { return wr_scouting_notes(); }
    if ($method === 'POST' && $path === '/scouting/concurrents/google') { return wr_scouting_concurrents_google(); }
    if ($method === 'POST' && $path === '/scouting/concurrents/vie') { return wr_scouting_concurrents_vie(); }
    if ($method === 'POST' && preg_match('#^/scouting/refresh/(\d{1,3})$#', $path, $m)) { return wr_scouting_refresh((int) $m[1]); }
    if ($method === 'PUT' && preg_match('#^/scouting/reseau/(\d{1,10})$#', $path, $m)) { return wr_scouting_reseau_put($m[1]); }
    if ($method === 'PUT' && preg_match('#^/scouting/magasins/(\d{1,10})$#', $path, $m)) { return wr_scouting_magasin_put($m[1]); }
    if ($method === 'POST' && $path === '/scouting/candidates') { return wr_scouting_candidate_post(); }
    if ($method === 'POST' && $path === '/scouting/dossier.pdf') { return wr_scouting_dossier_pdf(); }
    if ($method === 'POST' && $path === '/scouting/plan.pdf') { return wr_scouting_plan_pdf(); }
    if ($method === 'DELETE' && preg_match('#^/scouting/candidates/(\d+)$#', $path, $m)) { return wr_scouting_candidate_delete((int) $m[1]); }
    if ($method === 'PUT' && $path === '/scouting/populations') { return wr_scouting_populations_put(); }
    if ($method === 'PUT' && $path === '/scouting/references') { return wr_scouting_references_put(); }
    if ($method === 'PUT' && $path === '/scouting/params') { return wr_scouting_params_put(); }
    return null;
}
